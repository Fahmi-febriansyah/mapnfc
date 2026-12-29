<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Response;
use App\Core\Security;
use App\Core\Session;
use PDO;
use Throwable;

final class AdminBatchController
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $batches = $pdo->query(
            "SELECT b.*, a.name AS admin_name,
                    (SELECT COUNT(*) FROM `cards` c WHERE c.batch_id = b.id) AS total_cards,
                    (SELECT COUNT(*) FROM `cards` c WHERE c.batch_id = b.id AND c.status = 'unclaimed') AS unclaimed_count,
                    (SELECT COUNT(*) FROM `cards` c WHERE c.batch_id = b.id AND c.status = 'active') AS active_count,
                    (SELECT COUNT(*) FROM `cards` c WHERE c.batch_id = b.id AND c.status = 'suspended') AS suspended_count
             FROM `batches` b
             LEFT JOIN `admin_users` a ON a.id = b.created_by
             ORDER BY b.created_at DESC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $tempPins = $_SESSION['temp_batch_pins'] ?? null;
        if (!is_array($tempPins)) {
            $tempPins = null;
        }

        // Default kode batch otomatis (mis. B2026-01)
        $yearPrefix = 'B' . date('Y') . '-';
        $nextSeq = 1;
        $seqStmt = $pdo->prepare('SELECT `batch_code` FROM `batches` WHERE `batch_code` LIKE :p ORDER BY `id` DESC LIMIT 20');
        $seqStmt->execute([':p' => $yearPrefix . '%']);
        foreach ($seqStmt->fetchAll(PDO::FETCH_COLUMN) as $code) {
            if (preg_match('/^' . preg_quote($yearPrefix, '/') . '(\d+)$/', (string) $code, $m)) {
                $nextSeq = max($nextSeq, ((int) $m[1]) + 1);
            }
        }
        $suggestedCode = $yearPrefix . str_pad((string) $nextSeq, 2, '0', STR_PAD_LEFT);

        Response::view('admin/batches', [
            'title' => 'Batch Produksi Kartu',
            'activeNav' => 'batches',
            'batches' => $batches,
            'tempPins' => $tempPins,
            'suggestedCode' => $suggestedCode,
            'flashes' => Session::consumeFlashes(),
        ]);
    }

    public function create(): void
    {
        if (!Security::verifyCsrf()) {
            Session::flash('error', 'Token keamanan tidak valid.');
            Response::redirect('/admin/batches');
        }

        $batchCode = strtoupper(trim((string) ($_POST['batch_code'] ?? '')));
        $label = trim((string) ($_POST['label'] ?? ''));
        $cardType = (string) ($_POST['card_type'] ?? 'nfc_qr');
        $quantity = (int) ($_POST['quantity'] ?? 50);
        $codeLength = (int) ($_POST['code_length'] ?? 7);
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($batchCode === '' || !preg_match('/^[A-Z0-9_-]{3,32}$/', $batchCode)) {
            Session::flash('error', 'Kode batch wajib 3–32 karakter (huruf besar, angka, tanda - atau _).');
            Response::redirect('/admin/batches');
        }
        if ($label === '') {
            $label = 'Batch ' . $batchCode;
        }
        if (!in_array($cardType, ['nfc_qr', 'nfc_only', 'qr_only'], true)) {
            $cardType = 'nfc_qr';
        }
        if ($quantity < 1 || $quantity > 1000) {
            Session::flash('error', 'Jumlah kartu harus antara 1 sampai 1.000 per batch.');
            Response::redirect('/admin/batches');
        }
        $codeLength = max(6, min(8, $codeLength));

        // Cegah timeout saat bcrypt massal (mis. 500 kartu)
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        $pdo = Database::pdo();
        $dup = $pdo->prepare('SELECT `id` FROM `batches` WHERE `batch_code` = :bc LIMIT 1');
        $dup->execute([':bc' => $batchCode]);
        if ($dup->fetchColumn()) {
            Session::flash('error', 'Kode batch "' . $batchCode . '" sudah digunakan. Pilih kode lain.');
            Response::redirect('/admin/batches');
        }

        // Ambil kode eksisting agar dijamin 100% unik
        $existingCodes = [];
        $allCodesStmt = $pdo->query('SELECT `code` FROM `cards`');
        if ($allCodesStmt) {
            foreach ($allCodesStmt->fetchAll(PDO::FETCH_COLUMN) as $c) {
                $existingCodes[strtoupper((string) $c)] = true;
            }
        }

        $admin = Session::admin();
        $plainPins = [];
        $generatedRows = [];

        try {
            $pdo->beginTransaction();

            $bStmt = $pdo->prepare(
                'INSERT INTO `batches` (`batch_code`, `label`, `card_type`, `quantity`, `code_length`, `notes`, `created_by`)
                 VALUES (:bc, :label, :ctype, :qty, :clen, :notes, :by)'
            );
            $bStmt->execute([
                ':bc' => $batchCode,
                ':label' => mb_substr($label, 0, 120, 'UTF-8'),
                ':ctype' => $cardType,
                ':qty' => $quantity,
                ':clen' => $codeLength,
                ':notes' => $notes !== '' ? $notes : null,
                ':by' => $admin ? (int) $admin['id'] : null,
            ]);
            $batchId = (int) $pdo->lastInsertId();

            $cStmt = $pdo->prepare(
                'INSERT INTO `cards` (`batch_id`, `code`, `card_type`, `pin_hash`, `status`, `mode`)
                 VALUES (:bid, :code, :ctype, :phash, :status, :mode)'
            );

            for ($i = 0; $i < $quantity; $i++) {
                $attempts = 0;
                do {
                    $code = Security::generateCardCode($codeLength);
                    $attempts++;
                    if ($attempts > 50) {
                        throw new \RuntimeException('Gagal menghasilkan kode kartu unik.');
                    }
                } while (isset($existingCodes[$code]));
                $existingCodes[$code] = true;

                $pin = Security::generatePin();
                $pinHash = Security::hashSecret($pin);

                $cStmt->execute([
                    ':bid' => $batchId,
                    ':code' => $code,
                    ':ctype' => $cardType,
                    ':phash' => $pinHash,
                    ':status' => 'unclaimed',
                    ':mode' => 'direct',
                ]);

                $plainPins[$code] = $pin;
                $generatedRows[] = [
                    'code' => $code,
                    'pin' => $pin,
                    'nfc_url' => Config::nfcUrl($code),
                    'qr_url' => Config::qrUrl($code),
                ];
            }

            $pdo->commit();

            // Simpan PIN plaintext HANYA sementara di session agar bisa didownload CSV sekali!
            $_SESSION['temp_batch_pins'] = [
                'batch_id' => $batchId,
                'batch_code' => $batchCode,
                'card_type' => $cardType,
                'quantity' => $quantity,
                'created_at' => date('d M Y H:i') . ' WIB',
                'pins' => $plainPins,
                'preview' => array_slice($generatedRows, 0, 10),
            ];

            Logger::info('Batch baru dibuat', ['batch_code' => $batchCode, 'qty' => $quantity, 'type' => $cardType]);
            Session::flash('success', 'Batch ' . $batchCode . ' berhasil dibuat (' . $quantity . ' kartu ' . Config::cardTypeLabel($cardType) . '). Segera download CSV karena PIN tidak disimpan plaintext di database!');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Gagal membuat batch', ['msg' => $e->getMessage()]);
            Session::flash('error', 'Gagal membuat batch: ' . $e->getMessage());
        }

        Response::redirect('/admin/batches');
    }

    public function exportCsv(): void
    {
        $batchId = (int) ($_GET['id'] ?? 0);
        if ($batchId <= 0) {
            Session::flash('error', 'Batch tidak valid.');
            Response::redirect('/admin/batches');
        }

        $pdo = Database::pdo();
        $bStmt = $pdo->prepare('SELECT * FROM `batches` WHERE `id` = :id LIMIT 1');
        $bStmt->execute([':id' => $batchId]);
        $batch = $bStmt->fetch(PDO::FETCH_ASSOC);
        if (!$batch) {
            Session::flash('error', 'Batch tidak ditemukan.');
            Response::redirect('/admin/batches');
        }

        $cStmt = $pdo->prepare('SELECT `code`, `card_type`, `status`, `mode`, `business_name`, `created_at` FROM `cards` WHERE `batch_id` = :bid ORDER BY `id` ASC');
        $cStmt->execute([':bid' => $batchId]);
        $cards = $cStmt->fetchAll(PDO::FETCH_ASSOC);

        // Ambil PIN sementara bila masih ada di sesi pembuatan batch ini
        $tempPins = [];
        if (isset($_SESSION['temp_batch_pins']) && (int) ($_SESSION['temp_batch_pins']['batch_id'] ?? 0) === $batchId) {
            $tempPins = $_SESSION['temp_batch_pins']['pins'] ?? [];
        }

        $headers = [
            'batch_code',
            'code',
            'card_type',
            'nfc_url',
            'qr_url',
            'activation_pin',
            'status',
            'mode',
            'business_name',
            'created_at',
        ];

        $rows = [];
        foreach ($cards as $card) {
            $code = (string) $card['code'];
            $ctype = (string) $card['card_type'];
            $nfcUrl = ($ctype === 'qr_only') ? '' : Config::nfcUrl($code);
            $qrUrl = ($ctype === 'nfc_only') ? '' : Config::qrUrl($code);
            $pin = $tempPins[$code] ?? '(terenkripsi di DB)';

            $rows[] = [
                (string) $batch['batch_code'],
                $code,
                $ctype,
                $nfcUrl,
                $qrUrl,
                $pin,
                (string) $card['status'],
                (string) $card['mode'],
                (string) ($card['business_name'] ?? ''),
                (string) $card['created_at'],
            ];
        }

        $filename = 'produksi-' . $batch['batch_code'] . '-' . date('Ymd-His') . '.csv';
        Response::csv($filename, $headers, $rows);
    }

    public function printSheet(): void
    {
        $batchId = (int) ($_GET['id'] ?? 0);
        $cols = (int) ($_GET['cols'] ?? 3);
        if (!in_array($cols, [2, 3, 4], true)) {
            $cols = 3;
        }
        $pdo = Database::pdo();

        $bStmt = $pdo->prepare('SELECT * FROM `batches` WHERE `id` = :id LIMIT 1');
        $bStmt->execute([':id' => $batchId]);
        $batch = $bStmt->fetch(PDO::FETCH_ASSOC);
        if (!$batch) {
            Session::flash('error', 'Batch tidak ditemukan.');
            Response::redirect('/admin/batches');
        }

        $cStmt = $pdo->prepare('SELECT `id`, `code`, `card_type`, `status`, `business_name` FROM `cards` WHERE `batch_id` = :bid ORDER BY `id` ASC');
        $cStmt->execute([':bid' => $batchId]);
        $cards = $cStmt->fetchAll(PDO::FETCH_ASSOC);

        // Opsional tampilkan PIN pada lembar cetak jika masih ada di sesi sementara
        $showPin = (($_GET['pin'] ?? '0') === '1');
        $tempPins = [];
        if ($showPin && isset($_SESSION['temp_batch_pins']) && (int) ($_SESSION['temp_batch_pins']['batch_id'] ?? 0) === $batchId) {
            $tempPins = $_SESSION['temp_batch_pins']['pins'] ?? [];
        }

        Response::view('admin/print_sheet', [
            'title' => 'Print Sheet QR — ' . $batch['batch_code'],
            'batch' => $batch,
            'cards' => $cards,
            'cols' => $cols,
            'showPin' => $showPin && !empty($tempPins),
            'tempPins' => $tempPins,
        ], null);
    }

    public function clearTempPins(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/batches');
        }
        unset($_SESSION['temp_batch_pins']);
        Session::flash('success', 'PIN sementara berhasil dibersihkan dari sesi. Di database hanya tersimpan bcrypt hash.');
        Response::redirect('/admin/batches');
    }
}
