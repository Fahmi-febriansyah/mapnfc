<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Package;
use App\Core\PlacesService;
use App\Core\QrCode;
use App\Core\Response;
use App\Core\Security;
use App\Core\Session;
use PDO;

/**
 * Portal Reseller (/reseller) — 100% terpisah dari Panel Admin (/admin).
 * Model A: Kuota di muka (atomic SELECT ... FOR UPDATE saat membuat kartu baru).
 * Setiap query kartu WAJIB dikunci `reseller_id = :rid`.
 */
final class ResellerController
{
    public function showLogin(): void
    {
        if (Session::isReseller()) {
            Response::redirect('/reseller');
        }
        Response::view('reseller/login', [
            'title' => 'Login Reseller',
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/auth');
    }

    public function login(): void
    {
        if (!Security::verifyCsrf()) {
            Session::flash('error', 'Token keamanan tidak valid.');
            Response::redirect('/reseller/login');
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        if ($email === '' || $password === '') {
            Session::flash('error', 'Email dan password wajib diisi.');
            Response::redirect('/reseller/login');
        }

        $ipHash = Security::dailyIpHash();
        $ipKey = 'reseller_login:ip:' . $ipHash;
        $emKey = 'reseller_login:em:' . hash('sha256', $email);

        $ipCheck = Security::rateLimitCheck($ipKey, 5, 900);
        $emCheck = Security::rateLimitCheck($emKey, 5, 900);
        if (!$ipCheck['allowed'] || !$emCheck['allowed']) {
            $retry = max($ipCheck['retry_after'], $emCheck['retry_after']);
            Session::flash('error', 'Terlalu banyak percobaan login gagal. Coba lagi dalam sekitar ' . max(1, (int) ceil($retry / 60)) . ' menit.');
            Response::redirect('/reseller/login');
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT `id`, `name`, `email`, `password_hash`, `status` FROM `resellers` WHERE `email` = :e LIMIT 1');
        $stmt->execute([':e' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !Security::verifySecret($password, (string) $user['password_hash'])) {
            Security::rateLimitHit($ipKey, 5, 900, 900);
            Security::rateLimitHit($emKey, 5, 900, 900);
            Session::flash('error', 'Email atau password salah.');
            Response::redirect('/reseller/login');
        }

        if ((string) $user['status'] !== 'active') {
            Session::flash('error', 'Akun reseller Anda sedang dinonaktifkan. Hubungi admin.');
            Response::redirect('/reseller/login');
        }

        Security::rateLimitReset($ipKey);
        Security::rateLimitReset($emKey);

        Session::regenerate();
        $_SESSION['reseller_user'] = [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
        ];

        $pdo->prepare('UPDATE `resellers` SET `last_login_at` = NOW() WHERE `id` = :id')->execute([':id' => $user['id']]);
        Logger::info('Reseller login berhasil', ['reseller_id' => (int) $user['id']]);
        Response::redirect('/reseller');
    }

    public function logout(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/reseller');
        }
        Session::clearReseller();
        Session::flash('success', 'Anda telah keluar dari Portal Reseller.');
        Response::redirect('/reseller/login');
    }

    public function dashboard(): void
    {
        $reseller = $this->requireActiveReseller();
        $rid = (int) $reseller['id'];
        $pdo = Database::pdo();

        $cStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active,
                SUM(CASE WHEN mode = 'hub' THEN 1 ELSE 0 END) AS hub
             FROM `cards` WHERE `reseller_id` = :rid"
        );
        $cStmt->execute([':rid' => $rid]);
        $cRow = $cStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $tStmt = $pdo->prepare(
            "SELECT COUNT(t.id) FROM `card_taps` t
             INNER JOIN `cards` c ON c.id = t.card_id
             WHERE c.reseller_id = :rid AND t.tapped_at >= :ms"
        );
        $tStmt->execute([':rid' => $rid, ':ms' => date('Y-m-01 00:00:00')]);
        $tapMonth = (int) ($tStmt->fetchColumn() ?: 0);

        $rStmt = $pdo->prepare(
            'SELECT c.*, (SELECT COUNT(*) FROM `card_taps` t WHERE t.card_id = c.id) AS total_taps
             FROM `cards` c
             WHERE c.reseller_id = :rid
             ORDER BY c.id DESC
             LIMIT 6'
        );
        $rStmt->execute([':rid' => $rid]);
        $recentCards = $rStmt->fetchAll(PDO::FETCH_ASSOC);

        Response::view('reseller/dashboard', [
            'title' => 'Dashboard Reseller',
            'activeNav' => 'dashboard',
            'reseller' => $reseller,
            'stats' => [
                'quota' => (int) $reseller['card_quota'],
                'used' => (int) $reseller['used_cards'],
                'total' => (int) ($cRow['total'] ?? 0),
                'active' => (int) ($cRow['active'] ?? 0),
                'hub' => (int) ($cRow['hub'] ?? 0),
                'tap_month' => $tapMonth,
            ],
            'recentCards' => $recentCards,
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/reseller');
    }

    public function cards(): void
    {
        $reseller = $this->requireActiveReseller();
        $rid = (int) $reseller['id'];
        $pdo = Database::pdo();

        $q = trim((string) ($_GET['q'] ?? ''));
        $status = (string) ($_GET['status'] ?? '');
        $where = ['c.reseller_id = :rid'];
        $params = [':rid' => $rid];

        if ($q !== '') {
            $where[] = '(c.code LIKE :q OR c.business_name LIKE :q OR c.owner_name LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        if (in_array($status, ['unclaimed', 'active', 'suspended'], true)) {
            $where[] = 'c.status = :status';
            $params[':status'] = $status;
        }

        $sql = 'SELECT c.*, (SELECT COUNT(*) FROM `card_taps` t WHERE t.card_id = c.id) AS total_taps
                FROM `cards` c
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY c.id DESC
                LIMIT 100';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $cards = $stmt->fetchAll(PDO::FETCH_ASSOC);

        Response::view('reseller/cards', [
            'title' => 'Kartu Saya',
            'activeNav' => 'cards',
            'reseller' => $reseller,
            'cards' => $cards,
            'filters' => ['q' => $q, 'status' => $status],
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/reseller');
    }

    public function createForm(): void
    {
        $reseller = $this->requireActiveReseller();
        Response::view('reseller/card_create', [
            'title' => 'Tambah Kartu (1-by-1)',
            'activeNav' => 'create',
            'reseller' => $reseller,
            'placesStats' => PlacesService::usageStats(),
            'allowlist' => Security::googleDomainAllowlist(),
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/reseller');
    }

    public function storeCard(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/reseller/cards/create');
        }
        $reseller = $this->requireActiveReseller();
        $rid = (int) $reseller['id'];

        $cardType = (string) ($_POST['card_type'] ?? 'nfc_qr');
        if (!in_array($cardType, ['nfc_qr', 'nfc_only', 'qr_only'], true)) {
            $cardType = 'nfc_qr';
        }
        $plan = Package::normalize((string) ($_POST['plan'] ?? 'basic'));
        $mode = Package::enforceMode($plan, (string) ($_POST['mode'] ?? 'direct'));

        $businessName = trim((string) ($_POST['business_name'] ?? ''));
        $businessAddress = trim((string) ($_POST['business_address'] ?? ''));
        $placeId = trim((string) ($_POST['place_id'] ?? ''));
        $manualUrl = trim((string) ($_POST['target_url'] ?? ''));
        $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
        $ownerWaRaw = trim((string) ($_POST['owner_wa'] ?? ''));
        $ownerWa = $ownerWaRaw !== '' ? Security::normalizeWa($ownerWaRaw) : '';
        $ownerEmail = strtolower(trim((string) ($_POST['owner_email'] ?? '')));
        // Hanya Paket 3 (Pro) yang boleh punya password /manage
        $ownerPassword = Package::allowsManage($plan) ? (string) ($_POST['owner_password'] ?? '') : '';
        $wifiSsid = Package::allowsHub($plan) ? trim((string) ($_POST['wifi_ssid'] ?? '')) : '';
        $wifiPassword = Package::allowsHub($plan) ? trim((string) ($_POST['wifi_password'] ?? '')) : '';

        $targetUrl = null;
        if ($manualUrl !== '') {
            $targetUrl = Security::validateGoogleReviewUrl($manualUrl);
            if ($targetUrl === null) {
                Session::flash('error', 'Link Google Review wajib HTTPS dari domain resmi Google.');
                Response::redirect('/reseller/cards/create');
            }
        } elseif ($placeId !== '') {
            $targetUrl = Security::buildGoogleReviewUrl($placeId);
        }

        if ($businessName === '' || $targetUrl === null) {
            Session::flash('error', 'Nama toko dan link Google Review wajib diisi.');
            Response::redirect('/reseller/cards/create');
        }
        if ($ownerWa !== '' && !preg_match('/^[0-9]{9,15}$/', $ownerWa)) {
            Session::flash('error', 'Format nomor WhatsApp pemilik tidak valid.');
            Response::redirect('/reseller/cards/create');
        }
        if ($ownerEmail !== '' && !filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Format email pemilik tidak valid.');
            Response::redirect('/reseller/cards/create');
        }
        if ($ownerPassword !== '' && strlen($ownerPassword) < 6) {
            Session::flash('error', 'Password portal pemilik minimal 6 karakter.');
            Response::redirect('/reseller/cards/create');
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            // Kunci baris reseller agar tidak bisa race-condition double-spend kuota!
            $lock = $pdo->prepare('SELECT `card_quota` FROM `resellers` WHERE `id` = :rid AND `status` = \'active\' FOR UPDATE');
            $lock->execute([':rid' => $rid]);
            $quotaLeft = $lock->fetchColumn();
            if ($quotaLeft === false || (int) $quotaLeft < 1) {
                $pdo->rollBack();
                Session::flash('error', 'Kuota kartu Anda sudah habis. Hubungi admin untuk top-up kuota.');
                Response::redirect('/reseller/cards/create');
            }

            $batchId = $this->ensureResellerBatch($pdo, $rid, (string) $reseller['name']);
            $code = $this->generateUniqueCode($pdo, 7);
            $pinHash = Security::hashSecret(Security::generatePin());
            $ownerPassHash = $ownerPassword !== '' ? Security::hashSecret($ownerPassword) : null;

            $ins = $pdo->prepare(
                "INSERT INTO `cards` (
                    `batch_id`, `code`, `card_type`, `pin_hash`, `status`, `mode`,
                    `business_name`, `business_address`, `place_id`, `target_url`,
                    `wifi_ssid`, `wifi_password`, `owner_name`, `owner_wa`, `owner_email`,
                    `owner_password_hash`, `reseller_id`, `plan`, `activated_at`
                ) VALUES (
                    :bid, :code, :ctype, :ph, 'active', :mode,
                    :bname, :baddr, :pid, :turl,
                    :wssid, :wpass, :oname, :owa, :oemail,
                    :oph, :rid, :plan, NOW()
                )"
            );
            $ins->execute([
                ':bid' => $batchId,
                ':code' => $code,
                ':ctype' => $cardType,
                ':ph' => $pinHash,
                ':mode' => $mode,
                ':bname' => mb_substr($businessName, 0, 160, 'UTF-8'),
                ':baddr' => $businessAddress !== '' ? mb_substr($businessAddress, 0, 255, 'UTF-8') : null,
                ':pid' => $placeId !== '' ? substr($placeId, 0, 180) : null,
                ':turl' => $targetUrl,
                ':wssid' => $wifiSsid !== '' ? mb_substr($wifiSsid, 0, 100, 'UTF-8') : null,
                ':wpass' => $wifiPassword !== '' ? mb_substr($wifiPassword, 0, 120, 'UTF-8') : null,
                ':oname' => $ownerName !== '' ? mb_substr($ownerName, 0, 120, 'UTF-8') : null,
                ':owa' => $ownerWa !== '' ? $ownerWa : null,
                ':oemail' => $ownerEmail !== '' ? substr($ownerEmail, 0, 150) : null,
                ':oph' => $ownerPassHash,
                ':rid' => $rid,
                ':plan' => $plan,
            ]);
            $newId = (int) $pdo->lastInsertId();

            // Potong kuota secara atomik
            $pdo->prepare('UPDATE `resellers` SET `card_quota` = `card_quota` - 1, `used_cards` = `used_cards` + 1 WHERE `id` = :rid')
                ->execute([':rid' => $rid]);
            $pdo->prepare('UPDATE `batches` SET `quantity` = (SELECT COUNT(*) FROM `cards` WHERE `batch_id` = :bid) WHERE `id` = :bid2')
                ->execute([':bid' => $batchId, ':bid2' => $batchId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Reseller gagal buat kartu', ['reseller_id' => $rid, 'msg' => $e->getMessage()]);
            Session::flash('error', 'Gagal menyimpan kartu baru. Silakan coba lagi.');
            Response::redirect('/reseller/cards/create');
        }

        if ($ownerPassword !== '') {
            $_SESSION['reseller_owner_access_once'] = [
                'card_id' => $newId,
                'code' => $code,
                'password' => $ownerPassword,
            ];
        }

        Logger::info('Reseller aktifkan kartu baru', ['reseller_id' => $rid, 'card_id' => $newId, 'code' => $code]);
        Session::flash('success', 'Kartu ' . $code . ' berhasil diaktifkan! Sisa kuota otomatis berkurang 1.');
        Response::redirect('/reseller/cards/view?id=' . $newId);
    }

    public function showCard(): void
    {
        $reseller = $this->requireActiveReseller();
        $card = $this->requireOwnCard((int) ($_GET['id'] ?? 0), (int) $reseller['id']);
        $cid = (int) $card['id'];
        $pdo = Database::pdo();

        $sStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN tapped_at >= CURDATE() THEN 1 ELSE 0 END) AS today,
                SUM(CASE WHEN tapped_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS last_7d,
                SUM(CASE WHEN source = 'nfc' THEN 1 ELSE 0 END) AS nfc,
                SUM(CASE WHEN source = 'qr' THEN 1 ELSE 0 END) AS qr
             FROM `card_taps` WHERE `card_id` = :cid"
        );
        $sStmt->execute([':cid' => $cid]);
        $s = $sStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $lStmt = $pdo->prepare('SELECT * FROM `card_links` WHERE `card_id` = :cid ORDER BY `sort_order` ASC, `id` ASC');
        $lStmt->execute([':cid' => $cid]);
        $links = $lStmt->fetchAll(PDO::FETCH_ASSOC);

        $ownerAccessInfo = null;
        if (isset($_SESSION['reseller_owner_access_once']) && (int) ($_SESSION['reseller_owner_access_once']['card_id'] ?? 0) === $cid) {
            $ownerAccessInfo = $_SESSION['reseller_owner_access_once'];
            unset($_SESSION['reseller_owner_access_once']);
        }

        Response::view('reseller/card_view', [
            'title' => 'Kartu ' . $card['code'],
            'activeNav' => 'cards',
            'reseller' => $reseller,
            'card' => $card,
            'tapStats' => [
                'total' => (int) ($s['total'] ?? 0),
                'today' => (int) ($s['today'] ?? 0),
                'last_7d' => (int) ($s['last_7d'] ?? 0),
                'nfc' => (int) ($s['nfc'] ?? 0),
                'qr' => (int) ($s['qr'] ?? 0),
            ],
            'links' => $links,
            'qrSvg' => QrCode::svg(Config::qrUrl((string) $card['code']), 220, 4),
            'ownerAccessInfo' => $ownerAccessInfo,
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/reseller');
    }

    public function editCard(): void
    {
        $reseller = $this->requireActiveReseller();
        $card = $this->requireOwnCard((int) ($_GET['id'] ?? 0), (int) $reseller['id']);

        Response::view('reseller/card_edit', [
            'title' => 'Edit Kartu ' . $card['code'],
            'activeNav' => 'cards',
            'reseller' => $reseller,
            'card' => $card,
            'placesStats' => PlacesService::usageStats(),
            'allowlist' => Security::googleDomainAllowlist(),
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/reseller');
    }

    public function updateCard(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/reseller/cards');
        }
        $reseller = $this->requireActiveReseller();
        $card = $this->requireOwnCard((int) ($_POST['id'] ?? 0), (int) $reseller['id']);
        $cid = (int) $card['id'];

        $plan = Package::normalize((string) ($_POST['plan'] ?? $card['plan']));
        $mode = Package::enforceMode($plan, (string) ($_POST['mode'] ?? $card['mode']));
        $cardType = (string) ($_POST['card_type'] ?? $card['card_type']);
        if (!in_array($cardType, ['nfc_qr', 'nfc_only', 'qr_only'], true)) {
            $cardType = (string) $card['card_type'];
        }
        $businessName = trim((string) ($_POST['business_name'] ?? ''));
        $businessAddress = trim((string) ($_POST['business_address'] ?? ''));
        $placeId = trim((string) ($_POST['place_id'] ?? ''));
        $manualUrl = trim((string) ($_POST['target_url'] ?? ''));
        $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
        $ownerWaRaw = trim((string) ($_POST['owner_wa'] ?? ''));
        $ownerWa = $ownerWaRaw !== '' ? Security::normalizeWa($ownerWaRaw) : '';
        $ownerEmail = strtolower(trim((string) ($_POST['owner_email'] ?? '')));
        $hubBio = Package::allowsHub($plan) ? trim((string) ($_POST['hub_bio'] ?? '')) : '';
        $wifiSsid = Package::allowsHub($plan) ? trim((string) ($_POST['wifi_ssid'] ?? '')) : '';
        $wifiPassword = Package::allowsHub($plan) ? trim((string) ($_POST['wifi_password'] ?? '')) : '';
        $ownerPassHash = Package::allowsManage($plan) ? ($card['owner_password_hash'] ?? null) : null;

        $targetUrl = null;
        if ($manualUrl !== '') {
            $targetUrl = Security::validateGoogleReviewUrl($manualUrl);
            if ($targetUrl === null) {
                Session::flash('error', 'Link Google Review wajib HTTPS dari domain resmi Google.');
                Response::redirect('/reseller/cards/edit?id=' . $cid);
            }
        } elseif ($placeId !== '') {
            $targetUrl = Security::buildGoogleReviewUrl($placeId);
        }

        if ($businessName === '' || $targetUrl === null) {
            Session::flash('error', 'Nama toko dan link Google Review wajib valid.');
            Response::redirect('/reseller/cards/edit?id=' . $cid);
        }
        if ($ownerWa !== '' && !preg_match('/^[0-9]{9,15}$/', $ownerWa)) {
            Session::flash('error', 'Format nomor WhatsApp pemilik tidak valid.');
            Response::redirect('/reseller/cards/edit?id=' . $cid);
        }
        if ($ownerEmail !== '' && !filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Format email pemilik tidak valid.');
            Response::redirect('/reseller/cards/edit?id=' . $cid);
        }

        Database::pdo()->prepare(
            'UPDATE `cards` SET
                `card_type` = :ctype, `mode` = :mode, `plan` = :plan,
                `business_name` = :bname, `business_address` = :baddr,
                `place_id` = :pid, `target_url` = :turl,
                `hub_bio` = :hbio, `wifi_ssid` = :wssid, `wifi_password` = :wpass,
                `owner_name` = :oname, `owner_wa` = :owa, `owner_email` = :oemail,
                `owner_password_hash` = :oph
             WHERE `id` = :id AND `reseller_id` = :rid'
        )->execute([
            ':ctype' => $cardType,
            ':mode' => $mode,
            ':plan' => $plan,
            ':bname' => mb_substr($businessName, 0, 160, 'UTF-8'),
            ':baddr' => $businessAddress !== '' ? mb_substr($businessAddress, 0, 255, 'UTF-8') : null,
            ':pid' => $placeId !== '' ? substr($placeId, 0, 180) : null,
            ':turl' => $targetUrl,
            ':hbio' => $hubBio !== '' ? mb_substr($hubBio, 0, 300, 'UTF-8') : null,
            ':wssid' => $wifiSsid !== '' ? mb_substr($wifiSsid, 0, 100, 'UTF-8') : null,
            ':wpass' => $wifiPassword !== '' ? mb_substr($wifiPassword, 0, 120, 'UTF-8') : null,
            ':oname' => $ownerName !== '' ? mb_substr($ownerName, 0, 120, 'UTF-8') : null,
            ':owa' => $ownerWa !== '' ? $ownerWa : null,
            ':oemail' => $ownerEmail !== '' ? substr($ownerEmail, 0, 150) : null,
            ':oph' => $ownerPassHash,
            ':id' => $cid,
            ':rid' => (int) $reseller['id'],
        ]);

        Session::flash('success', 'Perubahan kartu berhasil disimpan.');
        Response::redirect('/reseller/cards/view?id=' . $cid);
    }

    public function qrSvg(): void
    {
        $reseller = $this->requireActiveReseller();
        $card = $this->requireOwnCard((int) ($_GET['id'] ?? 0), (int) $reseller['id']);
        $size = max(120, min(1200, (int) ($_GET['size'] ?? 480)));
        $download = (($_GET['download'] ?? '0') === '1');
        $svg = QrCode::svg(Config::qrUrl((string) $card['code']), $size, 4);
        header('Content-Type: image/svg+xml; charset=utf-8');
        if ($download) {
            $safeCode = preg_replace('/[^A-Z0-9]/', '', (string) $card['code']) ?: 'CARD';
            header('Content-Disposition: attachment; filename="QR-' . $safeCode . '.svg"');
        }
        header('Cache-Control: private, max-age=3600');
        echo $svg;
        exit;
    }

    public function printSingle(): void
    {
        $reseller = $this->requireActiveReseller();
        $card = $this->requireOwnCard((int) ($_GET['id'] ?? 0), (int) $reseller['id']);

        Response::view('admin/print_sheet', [
            'title' => 'Cetak Kartu — ' . ($card['business_name'] ?: $card['code']),
            'batch' => ['id' => 0, 'batch_code' => 'RESELLER'],
            'cards' => [$card],
            'cols' => 1,
            'isSingle' => true,
            'showPin' => false,
            'tempPins' => [],
            'printBaseUrl' => Config::url('/reseller/cards/print?id=' . (int) $card['id']),
            'backUrl' => Config::url('/reseller/cards/view?id=' . (int) $card['id']),
        ], null);
    }

    public function printA6(): void
    {
        $reseller = $this->requireActiveReseller();
        $card = $this->requireOwnCard((int) ($_GET['id'] ?? 0), (int) $reseller['id']);
        $cid = (int) $card['id'];

        $lStmt = Database::pdo()->prepare('SELECT `type`, `label` FROM `card_links` WHERE `card_id` = :cid AND `is_active` = 1 ORDER BY `sort_order` ASC, `id` ASC');
        $lStmt->execute([':cid' => $cid]);
        $activeLinks = $lStmt->fetchAll(PDO::FETCH_ASSOC);

        $hasOwnerAccess = !empty($card['owner_password_hash']);
        unset($card['owner_password_hash']);

        Response::view('admin/print_a6', [
            'title' => 'Print Stand A6 — ' . ($card['business_name'] ?: $card['code']),
            'card' => $card,
            'activeLinks' => $activeLinks,
            'hasOwnerAccess' => $hasOwnerAccess,
            'printBaseUrl' => Config::url('/reseller/cards/print-a6?id=' . $cid),
            'backUrl' => Config::url('/reseller/cards/view?id=' . $cid),
        ], null);
    }

    public function addLink(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/reseller/cards');
        }
        $reseller = $this->requireActiveReseller();
        $card = $this->requireOwnCard((int) ($_POST['card_id'] ?? 0), (int) $reseller['id']);
        if (!Package::allowsHub((string) ($card['plan'] ?? 'basic'))) {
            Session::flash('error', 'Paket Basic hanya mendukung Direct Redirect (tanpa tautan Mini Hub).');
            Response::redirect('/reseller/cards/view?id=' . (int) $card['id']);
        }

        $type = (string) ($_POST['type'] ?? 'custom');
        if (!in_array($type, ['menu', 'instagram', 'tiktok', 'website', 'maps', 'custom'], true)) {
            $type = 'custom';
        }
        $label = trim((string) ($_POST['label'] ?? ''));
        $safeUrl = Security::validateHubUrl((string) ($_POST['url'] ?? ''));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);

        if ($label === '' || $safeUrl === null) {
            Session::flash('error', 'Isi label dan URL valid (https://, http://, tel:, atau mailto:).');
            Response::redirect('/reseller/cards/view?id=' . (int) $card['id']);
        }

        Database::pdo()->prepare(
            'INSERT INTO `card_links` (`card_id`, `type`, `label`, `url`, `sort_order`, `is_active`)
             VALUES (:cid, :type, :label, :url, :sort, 1)'
        )->execute([
            ':cid' => (int) $card['id'],
            ':type' => $type,
            ':label' => mb_substr($label, 0, 100, 'UTF-8'),
            ':url' => $safeUrl,
            ':sort' => $sortOrder,
        ]);
        Session::flash('success', 'Tautan Mini Hub ditambahkan.');
        Response::redirect('/reseller/cards/view?id=' . (int) $card['id']);
    }

    public function toggleLink(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/reseller/cards');
        }
        $reseller = $this->requireActiveReseller();
        $card = $this->requireOwnCard((int) ($_POST['card_id'] ?? 0), (int) $reseller['id']);
        Database::pdo()->prepare('UPDATE `card_links` SET `is_active` = IF(`is_active` = 1, 0, 1) WHERE `id` = :lid AND `card_id` = :cid')
            ->execute([':lid' => (int) ($_POST['link_id'] ?? 0), ':cid' => (int) $card['id']]);
        Response::redirect('/reseller/cards/view?id=' . (int) $card['id']);
    }

    public function deleteLink(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/reseller/cards');
        }
        $reseller = $this->requireActiveReseller();
        $card = $this->requireOwnCard((int) ($_POST['card_id'] ?? 0), (int) $reseller['id']);
        Database::pdo()->prepare('DELETE FROM `card_links` WHERE `id` = :lid AND `card_id` = :cid')
            ->execute([':lid' => (int) ($_POST['link_id'] ?? 0), ':cid' => (int) $card['id']]);
        Response::redirect('/reseller/cards/view?id=' . (int) $card['id']);
    }

    public function setOwnerPassword(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/reseller/cards');
        }
        $reseller = $this->requireActiveReseller();
        $card = $this->requireOwnCard((int) ($_POST['card_id'] ?? 0), (int) $reseller['id']);
        if (!Package::allowsManage((string) ($card['plan'] ?? 'basic'))) {
            Session::flash('error', 'Akses Portal Pemilik (/manage) hanya tersedia untuk Paket 3 (Pro).');
            Response::redirect('/reseller/cards/view?id=' . (int) $card['id']);
        }
        $password = (string) ($_POST['owner_password'] ?? '');
        if (strlen($password) < 6) {
            Session::flash('error', 'Password portal pemilik minimal 6 karakter.');
            Response::redirect('/reseller/cards/view?id=' . (int) $card['id']);
        }

        Database::pdo()->prepare('UPDATE `cards` SET `owner_password_hash` = :h WHERE `id` = :id AND `reseller_id` = :rid')
            ->execute([':h' => Security::hashSecret($password), ':id' => (int) $card['id'], ':rid' => (int) $reseller['id']]);
        Logger::info('Reseller set/reset password pemilik', ['reseller_id' => (int) $reseller['id'], 'card_id' => (int) $card['id']]);
        $_SESSION['reseller_owner_access_once'] = [
            'card_id' => (int) $card['id'],
            'code' => (string) $card['code'],
            'password' => $password,
        ];
        Session::flash('success', 'Password Portal Pemilik (/manage) berhasil diperbarui.');
        Response::redirect('/reseller/cards/view?id=' . (int) $card['id']);
    }

    public function passwordForm(): void
    {
        $reseller = $this->requireActiveReseller();
        Response::view('reseller/password', [
            'title' => 'Ganti Password',
            'activeNav' => 'password',
            'reseller' => $reseller,
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/reseller');
    }

    public function changePassword(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/reseller/password');
        }
        $reseller = $this->requireActiveReseller();
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if (strlen($new) < 6 || $new !== $confirm) {
            Session::flash('error', 'Password baru minimal 6 karakter dan konfirmasi harus cocok.');
            Response::redirect('/reseller/password');
        }

        if (!Security::verifySecret($current, (string) $reseller['password_hash'])) {
            Session::flash('error', 'Password saat ini salah.');
            Response::redirect('/reseller/password');
        }

        Database::pdo()->prepare('UPDATE `resellers` SET `password_hash` = :h WHERE `id` = :id')
            ->execute([':h' => Security::hashSecret($new), ':id' => (int) $reseller['id']]);
        Session::regenerate();
        Logger::info('Reseller mengganti password', ['reseller_id' => (int) $reseller['id']]);
        Session::flash('success', 'Password akun reseller berhasil diganti.');
        Response::redirect('/reseller/password');
    }

    /**
     * @return array<string, mixed>
     */
    private function requireActiveReseller(): array
    {
        $sess = Session::reseller();
        if ($sess === null) {
            Response::redirect('/reseller/login');
        }

        $stmt = Database::pdo()->prepare('SELECT * FROM `resellers` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => (int) $sess['id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || (string) $row['status'] !== 'active') {
            Session::clearReseller();
            Session::flash('error', 'Akun reseller tidak aktif. Hubungi admin.');
            Response::redirect('/reseller/login');
        }
        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function requireOwnCard(int $cardId, int $resellerId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM `cards` WHERE `id` = :id AND `reseller_id` = :rid LIMIT 1');
        $stmt->execute([':id' => $cardId, ':rid' => $resellerId]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$card) {
            Session::flash('error', 'Kartu tidak ditemukan atau bukan milik akun Anda.');
            Response::redirect('/reseller/cards');
        }
        return $card;
    }

    private function ensureResellerBatch(PDO $pdo, int $rid, string $name): int
    {
        $code = 'RSL-' . $rid . '-' . date('Y');
        $stmt = $pdo->prepare('SELECT `id` FROM `batches` WHERE `batch_code` = :bc LIMIT 1');
        $stmt->execute([':bc' => $code]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int) $id;
        }
        $pdo->prepare('INSERT INTO `batches` (`batch_code`, `label`, `card_type`, `quantity`, `code_length`, `notes`) VALUES (:bc, :label, \'nfc_qr\', 0, 7, :notes)')
            ->execute([
                ':bc' => $code,
                ':label' => 'Reseller: ' . mb_substr($name, 0, 80, 'UTF-8') . ' (' . date('Y') . ')',
                ':notes' => 'Dibuat otomatis dari Portal Reseller.',
            ]);
        return (int) $pdo->lastInsertId();
    }

    private function generateUniqueCode(PDO $pdo, int $length): string
    {
        $check = $pdo->prepare('SELECT 1 FROM `cards` WHERE `code` = :c LIMIT 1');
        for ($i = 0; $i < 50; $i++) {
            $code = Security::generateCardCode($length);
            $check->execute([':c' => $code]);
            if (!$check->fetchColumn()) {
                return $code;
            }
        }
        throw new \RuntimeException('Gagal membuat kode unik.');
    }
}
