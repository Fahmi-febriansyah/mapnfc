<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\FeedbackUpload;
use App\Core\Logger;
use App\Core\Package;
use App\Core\PlacesService;
use App\Core\QrCode;
use App\Core\Response;
use App\Core\Security;
use App\Core\Session;
use PDO;

final class AdminCardController
{
    public function index(): void
    {
        $pdo = Database::pdo();

        $q = trim((string) ($_GET['q'] ?? ''));
        $batchId = (int) ($_GET['batch_id'] ?? 0);
        $resellerId = (int) ($_GET['reseller_id'] ?? 0);
        $status = (string) ($_GET['status'] ?? '');
        $mode = (string) ($_GET['mode'] ?? '');
        $cardType = (string) ($_GET['card_type'] ?? '');
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 25;

        $where = [];
        $params = [];

        if ($q !== '') {
            $where[] = '(c.code LIKE :q OR c.business_name LIKE :q OR c.owner_name LIKE :q OR c.owner_wa LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        if ($batchId > 0) {
            $where[] = 'c.batch_id = :bid';
            $params[':bid'] = $batchId;
        }
        if ($resellerId > 0) {
            $where[] = 'c.reseller_id = :rid';
            $params[':rid'] = $resellerId;
        }
        if (in_array($status, ['unclaimed', 'active', 'suspended'], true)) {
            $where[] = 'c.status = :status';
            $params[':status'] = $status;
        }
        if (in_array($mode, ['direct', 'hub'], true)) {
            $where[] = 'c.mode = :mode';
            $params[':mode'] = $mode;
        }
        if (in_array($cardType, ['nfc_qr', 'nfc_only', 'qr_only'], true)) {
            $where[] = 'c.card_type = :ctype';
            $params[':ctype'] = $cardType;
        }

        $whereSql = empty($where) ? '' : ('WHERE ' . implode(' AND ', $where));

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `cards` c {$whereSql}");
        $countStmt->execute($params);
        $totalRows = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT c.*, b.batch_code, r.name AS reseller_name,
                       (SELECT COUNT(*) FROM `card_taps` t WHERE t.card_id = c.id) AS total_taps
                FROM `cards` c
                INNER JOIN `batches` b ON b.id = c.batch_id
                LEFT JOIN `resellers` r ON r.id = c.reseller_id
                {$whereSql}
                ORDER BY c.id DESC
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $cards = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $batches = $pdo->query('SELECT `id`, `batch_code`, `label` FROM `batches` ORDER BY `id` DESC')->fetchAll(PDO::FETCH_ASSOC);

        $tempStockPins = null;
        if (!empty($_SESSION['temp_stock_pins']) && is_array($_SESSION['temp_stock_pins'])) {
            $tempStockPins = $_SESSION['temp_stock_pins'];
            unset($_SESSION['temp_stock_pins']);
        }

        Response::view('admin/cards', [
            'title' => 'Daftar Kartu',
            'activeNav' => 'cards',
            'cards' => $cards,
            'batches' => $batches,
            'tempStockPins' => $tempStockPins,
            'filters' => [
                'q' => $q,
                'batch_id' => $batchId,
                'reseller_id' => $resellerId,
                'status' => $status,
                'mode' => $mode,
                'card_type' => $cardType,
            ],
            'pagination' => [
                'page' => $page,
                'total_pages' => $totalPages,
                'total_rows' => $totalRows,
            ],
            'flashes' => Session::consumeFlashes(),
        ]);
    }

    /**
     * Form tambah kartu 1-per-1 (door-to-door) atau stok kecil (1-5 kartu).
     */
    public function create(): void
    {
        Response::view('admin/card_create', [
            'title' => 'Tambah Kartu Baru',
            'activeNav' => 'create_card',
            'placesStats' => PlacesService::usageStats(),
            'allowlist' => Security::googleDomainAllowlist(),
            'flashes' => Session::consumeFlashes(),
        ]);
    }

    /**
     * Simpan 1 kartu langsung aktif untuk toko, atau simpan 1-5 kartu sebagai stok kosong.
     */
    public function store(): void
    {
        if (!Security::verifyCsrf()) {
            Session::flash('error', 'Token keamanan tidak valid.');
            Response::redirect('/admin/cards/create');
        }

        $actionType = (string) ($_POST['action_type'] ?? 'activate_now'); // 'activate_now' | 'stock'
        $cardType = (string) ($_POST['card_type'] ?? 'nfc_qr');
        if (!in_array($cardType, ['nfc_qr', 'nfc_only', 'qr_only'], true)) {
            $cardType = 'nfc_qr';
        }
        $codeLength = max(6, min(8, (int) ($_POST['code_length'] ?? 7)));

        $pdo = Database::pdo();
        $batchId = $this->ensureDefaultStockBatch($pdo);

        // Mode 1: Simpan sebagai stok kosong (default 1, maks 10 per klik)
        if ($actionType === 'stock') {
            $qty = max(1, min(10, (int) ($_POST['stock_qty'] ?? 1)));
            $created = [];

            $pdo->beginTransaction();
            try {
                $existing = $this->existingCodeMap($pdo);
                $ins = $pdo->prepare(
                    'INSERT INTO `cards` (`batch_id`, `code`, `card_type`, `pin_hash`, `status`, `mode`)
                     VALUES (:bid, :code, :ctype, :ph, :status, :mode)'
                );
                for ($i = 0; $i < $qty; $i++) {
                    $code = $this->uniqueCode($existing, $codeLength);
                    $pin = Security::generatePin();
                    $ins->execute([
                        ':bid' => $batchId,
                        ':code' => $code,
                        ':ctype' => $cardType,
                        ':ph' => Security::hashSecret($pin),
                        ':status' => 'unclaimed',
                        ':mode' => 'direct',
                    ]);
                    $created[] = [
                        'id' => (int) $pdo->lastInsertId(),
                        'code' => $code,
                        'pin' => $pin,
                    ];
                }
                $pdo->prepare('UPDATE `batches` SET `quantity` = (SELECT COUNT(*) FROM `cards` WHERE `batch_id` = :bid) WHERE `id` = :bid2')
                    ->execute([':bid' => $batchId, ':bid2' => $batchId]);
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                Logger::error('Tambah stok kartu gagal', ['msg' => $e->getMessage()]);
                Session::flash('error', 'Gagal menambah stok kartu.');
                Response::redirect('/admin/cards/create');
            }

            if ($qty === 1) {
                Session::flash('success', '1 kartu stok (' . $created[0]['code'] . ') berhasil dibuat. URL NFC & QR siap dipakai!');
                Response::redirect('/admin/cards/view?id=' . $created[0]['id']);
            }

            Session::flash('success', $qty . ' kartu stok berhasil ditambahkan.');
            Response::redirect('/admin/cards?status=unclaimed');
        }

        // Mode 2: Buat 1 kartu & langsung aktifkan untuk toko (door-to-door)
        $plan = Package::normalize((string) ($_POST['plan'] ?? 'basic'));
        $mode = Package::enforceMode($plan, (string) ($_POST['mode'] ?? 'direct'));
        $businessName = trim((string) ($_POST['business_name'] ?? ''));
        $businessAddress = trim((string) ($_POST['business_address'] ?? ''));
        $placeId = trim((string) ($_POST['place_id'] ?? ''));
        $manualUrl = trim((string) ($_POST['target_url'] ?? ''));
        $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
        $ownerWa = Security::normalizeWa((string) ($_POST['owner_wa'] ?? ''));
        $ownerEmail = strtolower(trim((string) ($_POST['owner_email'] ?? '')));
        // Hanya Paket 3 (Pro) yang boleh punya password portal /manage
        $ownerPassword = Package::allowsManage($plan) ? (string) ($_POST['owner_password'] ?? '') : '';
        $wifiSsid = Package::allowsHub($plan) ? trim((string) ($_POST['wifi_ssid'] ?? '')) : '';
        $wifiPassword = Package::allowsHub($plan) ? trim((string) ($_POST['wifi_password'] ?? '')) : '';

        if ($ownerPassword !== '' && strlen($ownerPassword) < 6) {
            Session::flash('error', 'Password Portal Pemilik minimal 6 karakter (atau kosongkan jika belum perlu).');
            Response::redirect('/admin/cards/create');
        }

        $targetUrl = null;
        if ($manualUrl !== '') {
            $targetUrl = Security::validateGoogleReviewUrl($manualUrl);
            if ($targetUrl === null) {
                Session::flash('error', 'URL Google Review ditolak. Wajib HTTPS dan domain resmi Google.');
                Response::redirect('/admin/cards/create');
            }
        } elseif ($placeId !== '') {
            $targetUrl = Security::buildGoogleReviewUrl($placeId);
            if ($targetUrl === null) {
                Session::flash('error', 'Format Place ID tidak valid.');
                Response::redirect('/admin/cards/create');
            }
        }

        if ($businessName === '') {
            Session::flash('error', 'Nama toko/bisnis wajib diisi.');
            Response::redirect('/admin/cards/create');
        }
        if ($targetUrl === null) {
            Session::flash('error', 'Pilih lokasi toko lewat pencarian Google atau tempel link Google Review manual.');
            Response::redirect('/admin/cards/create');
        }
        if ($ownerEmail !== '' && !filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Format email pemilik tidak valid.');
            Response::redirect('/admin/cards/create');
        }

        $pdo->beginTransaction();
        try {
            $existing = $this->existingCodeMap($pdo);
            $code = $this->uniqueCode($existing, $codeLength);
            $pin = Security::generatePin();

            $ownerPassHash = $ownerPassword !== '' ? Security::hashSecret($ownerPassword) : null;

            $ins = $pdo->prepare(
                "INSERT INTO `cards` (
                    `batch_id`, `code`, `card_type`, `pin_hash`, `status`, `mode`,
                    `business_name`, `business_address`, `place_id`, `target_url`,
                    `wifi_ssid`, `wifi_password`, `owner_name`, `owner_wa`, `owner_email`,
                    `owner_password_hash`, `plan`, `activated_at`
                ) VALUES (
                    :bid, :code, :ctype, :ph, 'active', :mode,
                    :bname, :baddr, :pid, :turl,
                    :wssid, :wpass, :oname, :owa, :oemail,
                    :oph, :plan, NOW()
                )"
            );
            $ins->execute([
                ':bid' => $batchId,
                ':code' => $code,
                ':ctype' => $cardType,
                ':ph' => Security::hashSecret($pin),
                ':mode' => $mode,
                ':bname' => mb_substr($businessName, 0, 160, 'UTF-8'),
                ':baddr' => $businessAddress !== '' ? mb_substr($businessAddress, 0, 255, 'UTF-8') : null,
                ':pid' => $placeId !== '' ? substr($placeId, 0, 180) : null,
                ':turl' => $targetUrl,
                ':wssid' => $wifiSsid !== '' ? mb_substr($wifiSsid, 0, 100, 'UTF-8') : null,
                ':wpass' => $wifiPassword !== '' ? mb_substr($wifiPassword, 0, 120, 'UTF-8') : null,
                ':oname' => $ownerName !== '' ? mb_substr($ownerName, 0, 120, 'UTF-8') : null,
                ':owa' => $ownerWa !== '' ? substr($ownerWa, 0, 24) : null,
                ':oemail' => $ownerEmail !== '' ? substr($ownerEmail, 0, 150) : null,
                ':oph' => $ownerPassHash,
                ':plan' => $plan,
            ]);
            $newId = (int) $pdo->lastInsertId();

            $pdo->prepare('UPDATE `batches` SET `quantity` = (SELECT COUNT(*) FROM `cards` WHERE `batch_id` = :bid) WHERE `id` = :bid2')
                ->execute([':bid' => $batchId, ':bid2' => $batchId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Gagal membuat & aktivasi 1 kartu', ['msg' => $e->getMessage()]);
            Session::flash('error', 'Gagal menyimpan kartu baru.');
            Response::redirect('/admin/cards/create');
        }

        // TIDAK tampilkan kotak PIN yang membingungkan di alur door-to-door 1-by-1!
        if ($ownerPassword !== '') {
            $_SESSION['owner_access_once'] = [
                'card_id' => $newId,
                'code' => $code,
                'email' => $ownerEmail,
                'password' => $ownerPassword,
            ];
        }
        Logger::info('Kartu baru dibuat & langsung aktif', ['card_id' => $newId, 'code' => $code, 'store' => $businessName]);
        Session::flash('success', 'Kartu ' . $code . ' untuk "' . $businessName . '" langsung aktif! Salin URL NFC atau download QR Code di bawah.');
        Response::redirect('/admin/cards/view?id=' . $newId);
    }

    private function ensureDefaultStockBatch(PDO $pdo): int
    {
        $batchCode = 'SATUAN-' . date('Y');
        $stmt = $pdo->prepare('SELECT `id` FROM `batches` WHERE `batch_code` = :bc LIMIT 1');
        $stmt->execute([':bc' => $batchCode]);
        $existingId = $stmt->fetchColumn();
        if ($existingId) {
            return (int) $existingId;
        }

        $admin = Session::admin();
        $ins = $pdo->prepare(
            'INSERT INTO `batches` (`batch_code`, `label`, `card_type`, `quantity`, `code_length`, `notes`, `created_by`)
             VALUES (:bc, :label, :ctype, 0, 7, :notes, :by)'
        );
        $ins->execute([
            ':bc' => $batchCode,
            ':label' => 'Kartu Satuan / Door-to-Door ' . date('Y'),
            ':ctype' => 'nfc_qr',
            ':notes' => 'Dibuat otomatis untuk input kartu 1-per-1 atau stok kecil.',
            ':by' => $admin ? (int) $admin['id'] : null,
        ]);
        return (int) $pdo->lastInsertId();
    }

    /**
     * @return array<string, bool>
     */
    private function existingCodeMap(PDO $pdo): array
    {
        $map = [];
        $stmt = $pdo->query('SELECT `code` FROM `cards`');
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $c) {
                $map[strtoupper((string) $c)] = true;
            }
        }
        return $map;
    }

    /**
     * @param array<string, bool> $existing
     */
    private function uniqueCode(array &$existing, int $length): string
    {
        for ($i = 0; $i < 50; $i++) {
            $code = Security::generateCardCode($length);
            if (!isset($existing[$code])) {
                $existing[$code] = true;
                return $code;
            }
        }
        throw new \RuntimeException('Gagal menghasilkan kode kartu unik.');
    }

    public function show(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(
            'SELECT c.*, b.batch_code, b.label AS batch_label
             FROM `cards` c
             INNER JOIN `batches` b ON b.id = c.batch_id
             WHERE c.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$card) {
            Session::flash('error', 'Kartu tidak ditemukan.');
            Response::redirect('/admin/cards');
        }

        // Statistik tap
        $statsStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN tapped_at >= CURDATE() THEN 1 ELSE 0 END) AS today,
                SUM(CASE WHEN tapped_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS last_7d,
                SUM(CASE WHEN tapped_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS last_30d,
                SUM(CASE WHEN source = 'nfc' THEN 1 ELSE 0 END) AS nfc,
                SUM(CASE WHEN source = 'qr' THEN 1 ELSE 0 END) AS qr,
                SUM(CASE WHEN device_os = 'android' THEN 1 ELSE 0 END) AS os_android,
                SUM(CASE WHEN device_os = 'ios' THEN 1 ELSE 0 END) AS os_ios
             FROM `card_taps`
             WHERE `card_id` = :cid"
        );
        $statsStmt->execute([':cid' => $id]);
        $s = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $tapStats = [
            'total' => (int) ($s['total'] ?? 0),
            'today' => (int) ($s['today'] ?? 0),
            'last_7d' => (int) ($s['last_7d'] ?? 0),
            'last_30d' => (int) ($s['last_30d'] ?? 0),
            'nfc' => (int) ($s['nfc'] ?? 0),
            'qr' => (int) ($s['qr'] ?? 0),
            'android' => (int) ($s['os_android'] ?? 0),
            'ios' => (int) ($s['os_ios'] ?? 0),
        ];

        // Grafik harian 14 hari terakhir
        $dailyStmt = $pdo->prepare(
            "SELECT DATE(tapped_at) AS d, COUNT(*) AS cnt
             FROM `card_taps`
             WHERE `card_id` = :cid AND `tapped_at` >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
             GROUP BY DATE(tapped_at)
             ORDER BY d ASC"
        );
        $dailyStmt->execute([':cid' => $id]);
        $dailyMap = [];
        foreach ($dailyStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $dailyMap[(string) $row['d']] = (int) $row['cnt'];
        }
        $dailySeries = [];
        for ($i = 13; $i >= 0; $i--) {
            $dateKey = date('Y-m-d', strtotime("-{$i} days"));
            $dailySeries[] = [
                'date' => $dateKey,
                'label' => date('d/m', strtotime($dateKey)),
                'count' => $dailyMap[$dateKey] ?? 0,
            ];
        }

        // Link Mini Hub
        $linksStmt = $pdo->prepare('SELECT * FROM `card_links` WHERE `card_id` = :cid ORDER BY `sort_order` ASC, `id` ASC');
        $linksStmt->execute([':cid' => $id]);
        $links = $linksStmt->fetchAll(PDO::FETCH_ASSOC);

        // Masukan pelanggan (rating 1–3)
        $fbStmt = $pdo->prepare(
            'SELECT `id`, `rating`, `customer_name`, `customer_contact`, `message`, `attachment_file`, `attachment_mime`, `is_read`, `created_at`
             FROM `card_feedbacks`
             WHERE `card_id` = :cid
             ORDER BY `created_at` DESC, `id` DESC
             LIMIT 20'
        );
        $fbStmt->execute([':cid' => $id]);
        $feedbacks = $fbStmt->fetchAll(PDO::FETCH_ASSOC);

        // Info akses portal pemilik sekali tampil (jika baru dibuat/reset admin)
        $ownerAccessInfo = null;
        if (isset($_SESSION['owner_access_once']) && (int) ($_SESSION['owner_access_once']['card_id'] ?? 0) === $id) {
            $ownerAccessInfo = $_SESSION['owner_access_once'];
            unset($_SESSION['owner_access_once']);
        }

        // PIN reset info (hanya jika admin menekan Reset Kartu ke stok kosong)
        $resetPinInfo = null;
        if (isset($_SESSION['reset_pin_once']) && (int) ($_SESSION['reset_pin_once']['card_id'] ?? 0) === $id) {
            $resetPinInfo = $_SESSION['reset_pin_once'];
            unset($_SESSION['reset_pin_once']);
        }

        $qrSvg = QrCode::svg(Config::qrUrl((string) $card['code']), 220, 4);

        Response::view('admin/card_view', [
            'title' => 'Detail Kartu ' . $card['code'],
            'activeNav' => 'cards',
            'card' => $card,
            'tapStats' => $tapStats,
            'dailySeries' => $dailySeries,
            'links' => $links,
            'feedbacks' => $feedbacks,
            'qrSvg' => $qrSvg,
            'ownerAccessInfo' => $ownerAccessInfo,
            'resetPinInfo' => $resetPinInfo,
            'flashes' => Session::consumeFlashes(),
        ]);
    }

    public function edit(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT c.*, b.batch_code FROM `cards` c INNER JOIN `batches` b ON b.id = c.batch_id WHERE c.id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$card) {
            Session::flash('error', 'Kartu tidak ditemukan.');
            Response::redirect('/admin/cards');
        }

        Response::view('admin/card_edit', [
            'title' => 'Edit Kartu ' . $card['code'],
            'activeNav' => 'cards',
            'card' => $card,
            'placesStats' => PlacesService::usageStats(),
            'allowlist' => Security::googleDomainAllowlist(),
            'flashes' => Session::consumeFlashes(),
        ]);
    }

    public function update(): void
    {
        if (!Security::verifyCsrf()) {
            Session::flash('error', 'Token keamanan tidak valid.');
            Response::redirect('/admin/cards');
        }

        $id = (int) ($_POST['id'] ?? 0);
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM `cards` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$card) {
            Session::flash('error', 'Kartu tidak ditemukan.');
            Response::redirect('/admin/cards');
        }

        $status = (string) ($_POST['status'] ?? $card['status']);
        if (!in_array($status, ['unclaimed', 'active', 'suspended'], true)) {
            $status = (string) $card['status'];
        }
        $plan = Package::normalize((string) ($_POST['plan'] ?? $card['plan']));
        $mode = Package::enforceMode($plan, (string) ($_POST['mode'] ?? $card['mode']));
        $cardType = (string) ($_POST['card_type'] ?? $card['card_type']);
        if (!in_array($cardType, ['nfc_qr', 'nfc_only', 'qr_only'], true)) {
            $cardType = (string) $card['card_type'];
        }
        $hubTheme = (string) ($_POST['hub_theme'] ?? $card['hub_theme']);
        if (!in_array($hubTheme, ['light', 'dark', 'brand'], true)) {
            $hubTheme = 'light';
        }

        $businessName = trim((string) ($_POST['business_name'] ?? ''));
        $businessAddress = trim((string) ($_POST['business_address'] ?? ''));
        $placeId = trim((string) ($_POST['place_id'] ?? ''));
        $manualUrl = trim((string) ($_POST['target_url'] ?? ''));
        $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
        $ownerWa = Security::normalizeWa((string) ($_POST['owner_wa'] ?? ''));
        $ownerEmail = strtolower(trim((string) ($_POST['owner_email'] ?? '')));
        $hubBio = Package::allowsHub($plan) ? trim((string) ($_POST['hub_bio'] ?? '')) : '';
        $wifiSsid = Package::allowsHub($plan) ? trim((string) ($_POST['wifi_ssid'] ?? '')) : '';
        $wifiPassword = Package::allowsHub($plan) ? trim((string) ($_POST['wifi_password'] ?? '')) : '';
        // Jika turun paket dari Pro → Basic/Medium, otomatis cabut akses /manage!
        $ownerPassHash = Package::allowsManage($plan) ? ($card['owner_password_hash'] ?? null) : null;

        // Validasi URL Google Review tujuan akhir (prioritaskan rakit dari place_id jika valid)
        $targetUrl = null;
        if ($manualUrl !== '') {
            $validated = Security::validateGoogleReviewUrl($manualUrl);
            if ($validated === null) {
                Session::flash('error', 'URL Google Review ditolak. Wajib memakai HTTPS dan domain resmi Google (search.google.com, g.page, maps.app.goo.gl, google.com, maps.google.com).');
                Response::redirect('/admin/cards/edit?id=' . $id);
            }
            $targetUrl = $validated;
        } elseif ($placeId !== '') {
            $built = Security::buildGoogleReviewUrl($placeId);
            if ($built === null) {
                Session::flash('error', 'Format place_id tidak valid.');
                Response::redirect('/admin/cards/edit?id=' . $id);
            }
            $targetUrl = $built;
        }

        if ($status === 'active' && $targetUrl === null) {
            Session::flash('error', 'Kartu berstatus Aktif wajib memiliki link Google Review atau place_id yang valid.');
            Response::redirect('/admin/cards/edit?id=' . $id);
        }

        if ($ownerEmail !== '' && !filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Format email pemilik tidak valid.');
            Response::redirect('/admin/cards/edit?id=' . $id);
        }

        $activatedAt = $card['activated_at'];
        if ($status === 'active' && empty($activatedAt)) {
            $activatedAt = date('Y-m-d H:i:s');
        }

        $upd = $pdo->prepare(
            'UPDATE `cards` SET
                `card_type` = :ctype,
                `status` = :status,
                `mode` = :mode,
                `business_name` = :bname,
                `business_address` = :baddr,
                `place_id` = :pid,
                `target_url` = :turl,
                `hub_theme` = :htheme,
                `hub_bio` = :hbio,
                `wifi_ssid` = :wssid,
                `wifi_password` = :wpass,
                `owner_name` = :oname,
                `owner_wa` = :owa,
                `owner_email` = :oemail,
                `owner_password_hash` = :oph,
                `plan` = :plan,
                `activated_at` = :act
             WHERE `id` = :id'
        );
        $upd->execute([
            ':ctype' => $cardType,
            ':status' => $status,
            ':mode' => $mode,
            ':bname' => $businessName !== '' ? mb_substr($businessName, 0, 160, 'UTF-8') : null,
            ':baddr' => $businessAddress !== '' ? mb_substr($businessAddress, 0, 255, 'UTF-8') : null,
            ':pid' => $placeId !== '' ? substr($placeId, 0, 180) : null,
            ':turl' => $targetUrl,
            ':htheme' => $hubTheme,
            ':hbio' => $hubBio !== '' ? mb_substr($hubBio, 0, 300, 'UTF-8') : null,
            ':wssid' => $wifiSsid !== '' ? mb_substr($wifiSsid, 0, 100, 'UTF-8') : null,
            ':wpass' => $wifiPassword !== '' ? mb_substr($wifiPassword, 0, 120, 'UTF-8') : null,
            ':oname' => $ownerName !== '' ? mb_substr($ownerName, 0, 120, 'UTF-8') : null,
            ':owa' => $ownerWa !== '' ? substr($ownerWa, 0, 24) : null,
            ':oemail' => $ownerEmail !== '' ? substr($ownerEmail, 0, 150) : null,
            ':oph' => $ownerPassHash,
            ':plan' => $plan,
            ':act' => $activatedAt,
            ':id' => $id,
        ]);

        Logger::info('Admin memperbarui kartu', ['card_id' => $id, 'code' => $card['code']]);
        Session::flash('success', 'Data kartu ' . $card['code'] . ' berhasil diperbarui.');
        Response::redirect('/admin/cards/view?id=' . $id);
    }

    public function toggleStatus(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/cards');
        }

        $id = (int) ($_POST['id'] ?? 0);
        $target = (string) ($_POST['target_status'] ?? 'suspended');
        if (!in_array($target, ['active', 'suspended'], true)) {
            $target = 'suspended';
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT `code`, `target_url` FROM `cards` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$card) {
            Session::flash('error', 'Kartu tidak ditemukan.');
            Response::redirect('/admin/cards');
        }

        if ($target === 'active' && empty($card['target_url'])) {
            Session::flash('error', 'Tidak bisa mengaktifkan kartu sebelum link Google Review diisi.');
            Response::redirect('/admin/cards/view?id=' . $id);
        }

        $pdo->prepare('UPDATE `cards` SET `status` = :s WHERE `id` = :id')->execute([':s' => $target, ':id' => $id]);
        Logger::info('Admin ubah status kartu', ['card_id' => $id, 'status' => $target]);
        Session::flash('success', 'Status kartu ' . $card['code'] . ' diubah menjadi ' . Config::statusLabel($target) . '.');
        Response::redirect('/admin/cards/view?id=' . $id);
    }

    /**
     * Reset kartu ke unclaimed: hapus seluruh data pemilik/bisnis/link Mini Hub & buat PIN 6 digit baru.
     */
    public function reset(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/cards');
        }

        $id = (int) ($_POST['id'] ?? 0);
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT `id`, `code` FROM `cards` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$card) {
            Session::flash('error', 'Kartu tidak ditemukan.');
            Response::redirect('/admin/cards');
        }

        $newPin = Security::generatePin();
        $newPinHash = Security::hashSecret($newPin);

        // Kumpulkan lampiran foto masukan agar file fisik ikut terhapus saat reset
        $attStmt = $pdo->prepare('SELECT `attachment_file` FROM `card_feedbacks` WHERE `card_id` = :id AND `attachment_file` IS NOT NULL');
        $attStmt->execute([':id' => $id]);
        $attFiles = $attStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                "UPDATE `cards` SET
                    `pin_hash` = :ph,
                    `status` = 'unclaimed',
                    `mode` = 'direct',
                    `business_name` = NULL,
                    `business_address` = NULL,
                    `place_id` = NULL,
                    `target_url` = NULL,
                    `hub_bio` = NULL,
                    `hub_logo_url` = NULL,
                    `wifi_ssid` = NULL,
                    `wifi_password` = NULL,
                    `owner_name` = NULL,
                    `owner_wa` = NULL,
                    `owner_email` = NULL,
                    `owner_password_hash` = NULL,
                    `plan` = 'basic',
                    `activated_at` = NULL
                 WHERE `id` = :id"
            )->execute([':ph' => $newPinHash, ':id' => $id]);

            $pdo->prepare('DELETE FROM `card_links` WHERE `card_id` = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM `card_feedbacks` WHERE `card_id` = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM `otp_codes` WHERE `card_id` = :id')->execute([':id' => $id]);
            $pdo->commit();
            foreach ($attFiles as $af) {
                FeedbackUpload::delete((string) $af);
            }
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Reset kartu gagal', ['msg' => $e->getMessage()]);
            Session::flash('error', 'Gagal mereset kartu.');
            Response::redirect('/admin/cards/view?id=' . $id);
        }

        $_SESSION['reset_pin_once'] = [
            'card_id' => $id,
            'code' => (string) $card['code'],
            'pin' => $newPin,
        ];

        Logger::info('Admin reset kartu ke unclaimed', ['card_id' => $id, 'code' => $card['code']]);
        Session::flash('success', 'Kartu ' . $card['code'] . ' berhasil direset ke Belum Aktif dengan PIN aktivasi baru. Catat PIN di bawah sekarang!');
        Response::redirect('/admin/cards/view?id=' . $id);
    }

    public function qrSvg(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $size = max(120, min(1200, (int) ($_GET['size'] ?? 480)));
        $download = (($_GET['download'] ?? '0') === '1');

        $stmt = Database::pdo()->prepare('SELECT `code` FROM `cards` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $code = $stmt->fetchColumn();
        if (!$code) {
            http_response_code(404);
            exit;
        }

        $svg = QrCode::svg(Config::qrUrl((string) $code), $size, 4);
        header('Content-Type: image/svg+xml; charset=utf-8');
        if ($download) {
            header('Content-Disposition: attachment; filename="QR-' . preg_replace('/[^A-Z0-9]/', '', (string) $code) . '.svg"');
        }
        header('Cache-Control: private, max-age=3600');
        echo $svg;
        exit;
    }

    public function printSingle(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = Database::pdo()->prepare(
            'SELECT c.`id`, c.`code`, c.`card_type`, c.`status`, c.`business_name`, b.`batch_code`
             FROM `cards` c
             INNER JOIN `batches` b ON b.id = c.batch_id
             WHERE c.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$card) {
            Session::flash('error', 'Kartu tidak ditemukan.');
            Response::redirect('/admin/cards');
        }

        Response::view('admin/print_sheet', [
            'title' => 'Cetak Kartu — ' . ($card['business_name'] ?: $card['code']),
            'batch' => ['id' => 0, 'batch_code' => $card['batch_code']],
            'cards' => [$card],
            'cols' => 1,
            'isSingle' => true,
            'showPin' => false,
            'tempPins' => [],
        ], null);
    }

    /**
     * Cetak Stand Meja / Table Tent ukuran A6 asli (105mm x 148mm).
     */
    public function printA6(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT `id`, `code`, `card_type`, `status`, `mode`, `business_name`, `business_address`,
                    `hub_bio`, `wifi_ssid`, `wifi_password`, `owner_password_hash`
             FROM `cards`
             WHERE `id` = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$card) {
            Session::flash('error', 'Kartu tidak ditemukan.');
            Response::redirect('/admin/cards');
        }

        // Ambil tautan aktif milik kartu ini agar desain A6 otomatis menyesuaikan fitur nyata
        $lStmt = $pdo->prepare(
            'SELECT `type`, `label`
             FROM `card_links`
             WHERE `card_id` = :cid AND `is_active` = 1
             ORDER BY `sort_order` ASC, `id` ASC'
        );
        $lStmt->execute([':cid' => $id]);
        $activeLinks = $lStmt->fetchAll(PDO::FETCH_ASSOC);

        $hasOwnerAccess = !empty($card['owner_password_hash']);
        unset($card['owner_password_hash']);

        Response::view('admin/print_a6', [
            'title' => 'Print Stand A6 — ' . ($card['business_name'] ?: $card['code']),
            'card' => $card,
            'activeLinks' => $activeLinks,
            'hasOwnerAccess' => $hasOwnerAccess,
        ], null);
    }

    public function addLink(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/cards');
        }

        $cardId = (int) ($_POST['card_id'] ?? 0);
        $type = (string) ($_POST['type'] ?? 'custom');
        $label = trim((string) ($_POST['label'] ?? ''));
        $rawUrl = trim((string) ($_POST['url'] ?? ''));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);

        $allowedTypes = ['menu', 'instagram', 'tiktok', 'website', 'maps', 'custom'];
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'custom';
        }

        $safeUrl = Security::validateHubUrl($rawUrl);
        if ($cardId <= 0 || $label === '' || $safeUrl === null) {
            Session::flash('error', 'Isi label dan URL valid (wajib https://, http://, tel:, atau mailto:).');
            Response::redirect('/admin/cards/view?id=' . $cardId);
        }

        $pdo = Database::pdo();
        $exists = $pdo->prepare('SELECT `id`, `plan` FROM `cards` WHERE `id` = :id LIMIT 1');
        $exists->execute([':id' => $cardId]);
        $cRow = $exists->fetch(PDO::FETCH_ASSOC);
        if (!$cRow) {
            Session::flash('error', 'Kartu tidak ditemukan.');
            Response::redirect('/admin/cards');
        }
        if (!Package::allowsHub((string) ($cRow['plan'] ?? 'basic'))) {
            Session::flash('error', 'Paket Basic hanya mendukung Direct Redirect (tanpa tautan Mini Hub). Upgrade ke Medium/Pro terlebih dahulu.');
            Response::redirect('/admin/cards/view?id=' . $cardId);
        }

        $pdo->prepare(
            'INSERT INTO `card_links` (`card_id`, `type`, `label`, `url`, `sort_order`, `is_active`)
             VALUES (:cid, :type, :label, :url, :sort, 1)'
        )->execute([
            ':cid' => $cardId,
            ':type' => $type,
            ':label' => mb_substr($label, 0, 100, 'UTF-8'),
            ':url' => $safeUrl,
            ':sort' => $sortOrder,
        ]);

        Session::flash('success', 'Tautan Mini Hub "' . $label . '" berhasil ditambahkan.');
        Response::redirect('/admin/cards/view?id=' . $cardId);
    }

    public function toggleLink(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/cards');
        }
        $cardId = (int) ($_POST['card_id'] ?? 0);
        $linkId = (int) ($_POST['link_id'] ?? 0);
        Database::pdo()->prepare('UPDATE `card_links` SET `is_active` = IF(`is_active` = 1, 0, 1) WHERE `id` = :lid AND `card_id` = :cid')
            ->execute([':lid' => $linkId, ':cid' => $cardId]);
        Session::flash('success', 'Status tautan diperbarui.');
        Response::redirect('/admin/cards/view?id=' . $cardId);
    }

    public function deleteLink(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/cards');
        }
        $cardId = (int) ($_POST['card_id'] ?? 0);
        $linkId = (int) ($_POST['link_id'] ?? 0);
        Database::pdo()->prepare('DELETE FROM `card_links` WHERE `id` = :lid AND `card_id` = :cid')
            ->execute([':lid' => $linkId, ':cid' => $cardId]);
        Session::flash('success', 'Tautan Mini Hub dihapus.');
        Response::redirect('/admin/cards/view?id=' . $cardId);
    }

    public function setOwnerPassword(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/cards');
        }

        $cardId = (int) ($_POST['card_id'] ?? 0);
        $password = (string) ($_POST['owner_password'] ?? '');
        if ($cardId <= 0 || strlen($password) < 6) {
            Session::flash('error', 'Password portal pemilik minimal 6 karakter.');
            Response::redirect('/admin/cards/view?id=' . $cardId);
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT `code`, `owner_email`, `plan` FROM `cards` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $cardId]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$card) {
            Session::flash('error', 'Kartu tidak ditemukan.');
            Response::redirect('/admin/cards');
        }
        if (!Package::allowsManage((string) ($card['plan'] ?? 'basic'))) {
            Session::flash('error', 'Akses Portal Pemilik (/manage) hanya tersedia untuk Paket 3 (Pro). Ubah paket kartu ke Pro terlebih dahulu.');
            Response::redirect('/admin/cards/view?id=' . $cardId);
        }

        $pdo->prepare('UPDATE `cards` SET `owner_password_hash` = :h WHERE `id` = :id')
            ->execute([':h' => Security::hashSecret($password), ':id' => $cardId]);

        $_SESSION['owner_access_once'] = [
            'card_id' => $cardId,
            'code' => (string) $card['code'],
            'email' => (string) ($card['owner_email'] ?? ''),
            'password' => $password,
        ];

        Logger::info('Admin set/reset password portal pemilik', ['card_id' => $cardId]);
        Session::flash('success', 'Password Portal Pemilik (/manage) berhasil diperbarui.');
        Response::redirect('/admin/cards/view?id=' . $cardId);
    }

    public function feedbackAttachment(): void
    {
        $fid = (int) ($_GET['id'] ?? 0);
        if ($fid <= 0) {
            http_response_code(404);
            exit;
        }
        $stmt = Database::pdo()->prepare('SELECT `attachment_file`, `attachment_mime` FROM `card_feedbacks` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $fid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['attachment_file']) || empty($row['attachment_mime'])) {
            http_response_code(404);
            exit;
        }
        FeedbackUpload::serve((string) $row['attachment_file'], (string) $row['attachment_mime']);
    }
}
