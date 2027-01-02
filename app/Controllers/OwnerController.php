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

/**
 * Portal Pemilik Toko (/manage) — terpisah penuh dari Panel Admin (/admin).
 * Pemilik login dengan Kode Kartu atau Email + Password (tanpa WA/OTP)
 * untuk memantau statistik tap, mengatur mode Direct/Mini Hub, WiFi, & tautan miliknya sendiri.
 */
final class OwnerController
{
    public function showLogin(): void
    {
        if (Session::isOwner()) {
            Response::redirect('/manage');
        }
        Response::view('owner/login', [
            'title' => 'Login Pemilik Toko',
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/auth');
    }

    public function login(): void
    {
        if (!Security::verifyCsrf()) {
            Session::flash('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
            Response::redirect('/manage/login');
        }

        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($identifier === '' || $password === '') {
            Session::flash('error', 'Masukkan Kode Kartu / Email dan Password Anda.');
            Response::redirect('/manage/login');
        }

        $ipHash = Security::dailyIpHash();
        $ipKey = 'owner_login:ip:' . $ipHash;
        $idKey = 'owner_login:id:' . hash('sha256', strtolower($identifier));

        $ipCheck = Security::rateLimitCheck($ipKey, 5, 900);
        $idCheck = Security::rateLimitCheck($idKey, 5, 900);
        if (!$ipCheck['allowed'] || !$idCheck['allowed']) {
            $retry = max($ipCheck['retry_after'], $idCheck['retry_after']);
            $mins = max(1, (int) ceil($retry / 60));
            Session::flash('error', 'Terlalu banyak percobaan gagal. Coba lagi dalam sekitar ' . $mins . ' menit.');
            Response::redirect('/manage/login');
        }

        $pdo = Database::pdo();
        if (strpos($identifier, '@') !== false) {
            $stmt = $pdo->prepare('SELECT `id`, `code`, `business_name`, `status`, `owner_password_hash` FROM `cards` WHERE `owner_email` = :e ORDER BY `id` DESC LIMIT 5');
            $stmt->execute([':e' => strtolower($identifier)]);
        } else {
            $stmt = $pdo->prepare('SELECT `id`, `code`, `business_name`, `status`, `owner_password_hash` FROM `cards` WHERE `code` = :c LIMIT 1');
            $stmt->execute([':c' => strtoupper($identifier)]);
        }
        $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $matched = null;
        foreach ($candidates as $cand) {
            if (!empty($cand['owner_password_hash']) && Security::verifySecret($password, (string) $cand['owner_password_hash'])) {
                $matched = $cand;
                break;
            }
        }

        if (!$matched) {
            Security::rateLimitHit($ipKey, 5, 900, 900);
            Security::rateLimitHit($idKey, 5, 900, 900);
            Session::flash('error', 'Kode kartu / email atau password salah, atau akses portal belum diaktifkan admin.');
            Response::redirect('/manage/login');
        }

        if ((string) $matched['status'] === 'suspended') {
            Session::flash('error', 'Kartu Anda sedang dinonaktifkan sementara. Silakan hubungi admin.');
            Response::redirect('/manage/login');
        }

        Security::rateLimitReset($ipKey);
        Security::rateLimitReset($idKey);

        Session::regenerate();
        $_SESSION['owner_card'] = [
            'id' => (int) $matched['id'],
            'code' => (string) $matched['code'],
            'business_name' => (string) ($matched['business_name'] ?: $matched['code']),
        ];

        Response::redirect('/manage');
    }

    public function logout(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/manage');
        }
        // Hanya hapus sesi pemilik agar tidak memutus sesi admin bila sedang login di browser yang sama
        Session::clearOwner();
        Session::flash('success', 'Anda telah keluar dari Portal Pemilik.');
        Response::redirect('/manage/login');
    }

    public function dashboard(): void
    {
        $cardId = $this->requireOwnerCardId();
        $pdo = Database::pdo();

        $stmt = $pdo->prepare('SELECT * FROM `cards` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $cardId]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$card || (string) $card['status'] === 'unclaimed' || empty($card['owner_password_hash'])) {
            Session::clearOwner();
            Session::flash('error', 'Sesi kartu sudah tidak aktif. Silakan login ulang.');
            Response::redirect('/manage/login');
        }

        // Statistik khusus kartu milik pemilik ini
        $sStmt = $pdo->prepare(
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
        $sStmt->execute([':cid' => $cardId]);
        $s = $sStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $tapStats = [
            'total' => (int) ($s['total'] ?? 0),
            'today' => (int) ($s['today'] ?? 0),
            'last_7d' => (int) ($s['last_7d'] ?? 0),
            'last_30d' => (int) ($s['last_30d'] ?? 0),
            'nfc' => (int) ($s['nfc'] ?? 0),
            'qr' => (int) ($s['qr'] ?? 0),
            'android' => (int) ($s['android'] ?? $s['os_android'] ?? 0),
            'ios' => (int) ($s['ios'] ?? $s['os_ios'] ?? 0),
        ];

        $dailyStmt = $pdo->prepare(
            "SELECT DATE(tapped_at) AS d, COUNT(*) AS cnt
             FROM `card_taps`
             WHERE `card_id` = :cid AND `tapped_at` >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
             GROUP BY DATE(tapped_at)
             ORDER BY d ASC"
        );
        $dailyStmt->execute([':cid' => $cardId]);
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

        $linksStmt = $pdo->prepare('SELECT * FROM `card_links` WHERE `card_id` = :cid ORDER BY `sort_order` ASC, `id` ASC');
        $linksStmt->execute([':cid' => $cardId]);
        $links = $linksStmt->fetchAll(PDO::FETCH_ASSOC);

        // Masukan pelanggan (rating 1–3) yang dikirim lewat Mini Hub
        $fbStmt = $pdo->prepare(
            'SELECT `id`, `rating`, `customer_name`, `customer_contact`, `message`, `is_read`, `created_at`
             FROM `card_feedbacks`
             WHERE `card_id` = :cid
             ORDER BY `is_read` ASC, `created_at` DESC, `id` DESC
             LIMIT 50'
        );
        $fbStmt->execute([':cid' => $cardId]);
        $feedbacks = $fbStmt->fetchAll(PDO::FETCH_ASSOC);

        $fbCountStmt = $pdo->prepare(
            'SELECT COUNT(*) AS total, SUM(CASE WHEN `is_read` = 0 THEN 1 ELSE 0 END) AS unread
             FROM `card_feedbacks` WHERE `card_id` = :cid'
        );
        $fbCountStmt->execute([':cid' => $cardId]);
        $fbCount = $fbCountStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $feedbackStats = [
            'total' => (int) ($fbCount['total'] ?? 0),
            'unread' => (int) ($fbCount['unread'] ?? 0),
        ];

        Response::view('owner/dashboard', [
            'title' => 'Kelola Kartu — ' . ($card['business_name'] ?: $card['code']),
            'card' => $card,
            'tapStats' => $tapStats,
            'dailySeries' => $dailySeries,
            'links' => $links,
            'feedbacks' => $feedbacks,
            'feedbackStats' => $feedbackStats,
            'nfcUrl' => Config::nfcUrl((string) $card['code']),
            'qrUrl' => Config::qrUrl((string) $card['code']),
            'allowlist' => Security::googleDomainAllowlist(),
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/owner');
    }

    public function updateSettings(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/manage');
        }
        $cardId = $this->requireOwnerCardId();

        $mode = (string) ($_POST['mode'] ?? 'direct');
        if (!in_array($mode, ['direct', 'hub'], true)) {
            $mode = 'direct';
        }
        $theme = (string) ($_POST['hub_theme'] ?? 'light');
        if (!in_array($theme, ['light', 'dark', 'brand'], true)) {
            $theme = 'light';
        }
        $bio = trim((string) ($_POST['hub_bio'] ?? ''));
        $wifiSsid = trim((string) ($_POST['wifi_ssid'] ?? ''));
        $wifiPassword = trim((string) ($_POST['wifi_password'] ?? ''));
        $ownerWaRaw = trim((string) ($_POST['owner_wa'] ?? ''));
        $ownerWa = $ownerWaRaw !== '' ? Security::normalizeWa($ownerWaRaw) : '';
        $ownerEmail = strtolower(trim((string) ($_POST['owner_email'] ?? '')));
        $targetUrlInput = trim((string) ($_POST['target_url'] ?? ''));

        if ($ownerWa !== '' && !preg_match('/^[0-9]{9,15}$/', $ownerWa)) {
            Session::flash('error', 'Format nomor WhatsApp tidak valid. Contoh: 081234567890.');
            Response::redirect('/manage');
        }
        if ($ownerEmail !== '' && !filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Format email pemilik tidak valid.');
            Response::redirect('/manage');
        }

        $pdo = Database::pdo();
        $curStmt = $pdo->prepare('SELECT `target_url` FROM `cards` WHERE `id` = :id LIMIT 1');
        $curStmt->execute([':id' => $cardId]);
        $currentUrl = (string) ($curStmt->fetchColumn() ?: '');

        $targetUrl = $currentUrl;
        if ($targetUrlInput !== '' && $targetUrlInput !== $currentUrl) {
            $validated = Security::validateGoogleReviewUrl($targetUrlInput);
            if ($validated === null) {
                Session::flash('error', 'Link Google Review ditolak. Gunakan URL HTTPS dari domain resmi Google.');
                Response::redirect('/manage');
            }
            $targetUrl = $validated;
        }

        $pdo->prepare(
            'UPDATE `cards` SET
                `mode` = :mode,
                `hub_theme` = :theme,
                `hub_bio` = :bio,
                `wifi_ssid` = :wssid,
                `wifi_password` = :wpass,
                `owner_wa` = :owa,
                `owner_email` = :oemail,
                `target_url` = :turl
             WHERE `id` = :id'
        )->execute([
            ':mode' => $mode,
            ':theme' => $theme,
            ':bio' => $bio !== '' ? mb_substr($bio, 0, 300, 'UTF-8') : null,
            ':wssid' => $wifiSsid !== '' ? mb_substr($wifiSsid, 0, 100, 'UTF-8') : null,
            ':wpass' => $wifiPassword !== '' ? mb_substr($wifiPassword, 0, 120, 'UTF-8') : null,
            ':owa' => $ownerWa !== '' ? $ownerWa : null,
            ':oemail' => $ownerEmail !== '' ? substr($ownerEmail, 0, 150) : null,
            ':turl' => $targetUrl !== '' ? $targetUrl : null,
            ':id' => $cardId,
        ]);

        Session::flash('success', 'Pengaturan Mini Hub & mode kartu berhasil disimpan.');
        Response::redirect('/manage');
    }

    public function addLink(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/manage');
        }
        $cardId = $this->requireOwnerCardId();

        $type = (string) ($_POST['type'] ?? 'custom');
        $label = trim((string) ($_POST['label'] ?? ''));
        $rawUrl = trim((string) ($_POST['url'] ?? ''));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);

        if (!in_array($type, ['menu', 'instagram', 'tiktok', 'website', 'maps', 'custom'], true)) {
            $type = 'custom';
        }
        $safeUrl = Security::validateHubUrl($rawUrl);
        if ($label === '' || $safeUrl === null) {
            Session::flash('error', 'Isi label tombol dan URL valid (wajib https://, http://, tel:, atau mailto:).');
            Response::redirect('/manage');
        }

        Database::pdo()->prepare(
            'INSERT INTO `card_links` (`card_id`, `type`, `label`, `url`, `sort_order`, `is_active`)
             VALUES (:cid, :type, :label, :url, :sort, 1)'
        )->execute([
            ':cid' => $cardId,
            ':type' => $type,
            ':label' => mb_substr($label, 0, 100, 'UTF-8'),
            ':url' => $safeUrl,
            ':sort' => $sortOrder,
        ]);

        Session::flash('success', 'Tautan "' . $label . '" ditambahkan ke Mini Hub Anda.');
        Response::redirect('/manage');
    }

    public function toggleLink(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/manage');
        }
        $cardId = $this->requireOwnerCardId();
        $linkId = (int) ($_POST['link_id'] ?? 0);
        Database::pdo()->prepare('UPDATE `card_links` SET `is_active` = IF(`is_active` = 1, 0, 1) WHERE `id` = :lid AND `card_id` = :cid')
            ->execute([':lid' => $linkId, ':cid' => $cardId]);
        Session::flash('success', 'Status tautan diperbarui.');
        Response::redirect('/manage');
    }

    public function deleteLink(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/manage');
        }
        $cardId = $this->requireOwnerCardId();
        $linkId = (int) ($_POST['link_id'] ?? 0);
        Database::pdo()->prepare('DELETE FROM `card_links` WHERE `id` = :lid AND `card_id` = :cid')
            ->execute([':lid' => $linkId, ':cid' => $cardId]);
        Session::flash('success', 'Tautan dihapus.');
        Response::redirect('/manage');
    }

    public function markFeedbackRead(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/manage');
        }
        $cardId = $this->requireOwnerCardId();
        $feedbackId = (int) ($_POST['feedback_id'] ?? 0);
        $pdo = Database::pdo();
        if ($feedbackId > 0) {
            $pdo->prepare('UPDATE `card_feedbacks` SET `is_read` = 1 WHERE `id` = :fid AND `card_id` = :cid')
                ->execute([':fid' => $feedbackId, ':cid' => $cardId]);
            Session::flash('success', 'Masukan ditandai sudah dibaca.');
        } else {
            $pdo->prepare('UPDATE `card_feedbacks` SET `is_read` = 1 WHERE `card_id` = :cid AND `is_read` = 0')
                ->execute([':cid' => $cardId]);
            Session::flash('success', 'Semua masukan ditandai sudah dibaca.');
        }
        Response::redirect('/manage#feedbackBox');
    }

    public function deleteFeedback(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/manage');
        }
        $cardId = $this->requireOwnerCardId();
        $feedbackId = (int) ($_POST['feedback_id'] ?? 0);
        Database::pdo()->prepare('DELETE FROM `card_feedbacks` WHERE `id` = :fid AND `card_id` = :cid')
            ->execute([':fid' => $feedbackId, ':cid' => $cardId]);
        Session::flash('success', 'Masukan dihapus.');
        Response::redirect('/manage#feedbackBox');
    }

    public function changePassword(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/manage');
        }
        $cardId = $this->requireOwnerCardId();
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if (strlen($new) < 6) {
            Session::flash('error', 'Password baru minimal 6 karakter.');
            Response::redirect('/manage');
        }
        if ($new !== $confirm) {
            Session::flash('error', 'Konfirmasi password baru tidak cocok.');
            Response::redirect('/manage');
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT `owner_password_hash` FROM `cards` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $cardId]);
        $hash = (string) ($stmt->fetchColumn() ?: '');

        if (!Security::verifySecret($current, $hash)) {
            Session::flash('error', 'Password saat ini salah.');
            Response::redirect('/manage');
        }

        $pdo->prepare('UPDATE `cards` SET `owner_password_hash` = :h WHERE `id` = :id')
            ->execute([':h' => Security::hashSecret($new), ':id' => $cardId]);
        Session::regenerate();
        Session::flash('success', 'Password portal pemilik berhasil diganti.');
        Response::redirect('/manage');
    }

    private function requireOwnerCardId(): int
    {
        $owner = Session::owner();
        if ($owner === null) {
            Response::redirect('/manage/login');
        }
        return (int) $owner['id'];
    }
}
