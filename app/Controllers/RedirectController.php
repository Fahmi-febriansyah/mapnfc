<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\FeedbackUpload;
use App\Core\GowaService;
use App\Core\Logger;
use App\Core\Package;
use App\Core\Response;
use App\Core\Security;
use PDO;

/**
 * Redirect Engine (/r/{code}) & Mini Hub:
 *  - TIDAK memanggil Google API sama sekali (hanya baca DB lokal)
 *  - Filter bot/crawler preview agar analitik card_taps bersih
 *  - HTTP 302 (bukan 301) + Cache-Control: no-store
 *  - Tanpa review gating (kepatuhan kebijakan Google)
 */
final class RedirectController
{
    public function handle(string $rawCode): void
    {
        $code = strtoupper(trim($rawCode));
        $source = (strtolower((string) ($_GET['s'] ?? '')) === 'qr') ? 'qr' : 'nfc';
        $userAgent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $isBot = self::isBot($userAgent);

        if ($code === '' || !preg_match('/^[A-Z0-9]{4,12}$/', $code)) {
            $this->renderStatus(404, 'Kode Kartu Tidak Valid', 'Kode kartu yang Anda buka tidak ditemukan di sistem.', 'not_found');
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM `cards` WHERE `code` = :code LIMIT 1');
        $stmt->execute([':code' => $code]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$card) {
            $this->renderStatus(404, 'Kartu Tidak Ditemukan', 'Pastikan URL pada kartu NFC atau QR Code sudah benar.', 'not_found', $code);
        }

        $status = (string) $card['status'];
        $businessName = (string) ($card['business_name'] ?: Config::appName());

        // Untuk bot/crawler preview (WhatsApp, Telegram, Facebook, Slack, dll.):
        // JANGAN catat ke card_taps, cukup kirim meta Open Graph minimal!
        if ($isBot) {
            $desc = ($status === 'active')
                ? 'Tap atau scan untuk memberi ulasan Google untuk ' . $businessName . '.'
                : 'Kartu ' . Config::appName() . ' (' . $code . ').';
            $this->renderBotOg($businessName, $desc, Config::fullUrl('/r/' . $code));
        }

        if ($status === 'unclaimed') {
            $this->renderStatus(
                200,
                'Kartu Belum Diaktifkan',
                'Kartu ini belum terhubung ke toko mana pun. Silakan hubungi pemilik atau admin untuk aktivasi.',
                'unclaimed',
                $code
            );
        }

        if ($status === 'suspended') {
            $this->renderStatus(
                403,
                'Kartu Sedang Nonaktif',
                'Maaf, kartu ulasan untuk ' . $businessName . ' sedang dinonaktifkan sementara.',
                'suspended',
                $code
            );
        }

        // Validasi ulang tujuan Google Review (cegah open-redirect)
        $safeTarget = !empty($card['target_url'])
            ? Security::validateGoogleReviewUrl((string) $card['target_url'])
            : null;

        if ($safeTarget === null) {
            Logger::warning('Target URL kartu tidak valid saat redirect', ['card_id' => $card['id'], 'code' => $code]);
            $this->renderStatus(
                500,
                'Tujuan Ulasan Belum Tersedia',
                'Link Google Review untuk kartu ini belum dikonfigurasi dengan benar. Silakan beri tahu staf toko.',
                'error',
                $code
            );
        }

        // Catat analitik tap (kecuali bot yang sudah difilter di atas)
        $this->logTap($pdo, (int) $card['id'], $source, $userAgent);

        // Mode Mini Hub (strictly disallowed for Paket 1 / Basic!)
        $plan = Package::normalize((string) ($card['plan'] ?? 'basic'));
        $effectiveMode = Package::enforceMode($plan, (string) $card['mode']);

        if ($effectiveMode === 'hub') {
            $lStmt = $pdo->prepare(
                'SELECT `id`, `type`, `label`, `url`, `click_count`
                 FROM `card_links`
                 WHERE `card_id` = :cid AND `is_active` = 1
                 ORDER BY `sort_order` ASC, `id` ASC'
            );
            $lStmt->execute([':cid' => $card['id']]);
            $links = $lStmt->fetchAll(PDO::FETCH_ASSOC);

            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            Response::view('public/hub', [
                'card' => $card,
                'reviewUrl' => $safeTarget,
                'links' => $links,
                'code' => $code,
            ], null);
            exit;
        }

        // Mode Direct Redirect → WAJIB HTTP 302 (bukan 301) + no-cache
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Location: ' . $safeTarget, true, 302);
        exit;
    }

    /**
     * Redirect tautan tambahan di Mini Hub sambil menghitung click_count.
     */
    public function openHubLink(string $rawCode, int $linkId): void
    {
        $code = strtoupper(trim($rawCode));
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(
            "SELECT l.id, l.url
             FROM `card_links` l
             INNER JOIN `cards` c ON c.id = l.card_id
             WHERE c.code = :code AND c.status = 'active' AND l.id = :lid AND l.is_active = 1
             LIMIT 1"
        );
        $stmt->execute([':code' => $code, ':lid' => $linkId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $this->renderStatus(404, 'Tautan Tidak Ditemukan', 'Tautan yang Anda pilih sudah tidak tersedia.', 'not_found', $code);
        }

        $safeUrl = Security::validateHubUrl((string) $row['url']);
        if ($safeUrl === null) {
            $this->renderStatus(400, 'Tautan Tidak Valid', 'Format tautan tidak diizinkan.', 'error', $code);
        }

        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (!self::isBot($ua)) {
            $pdo->prepare('UPDATE `card_links` SET `click_count` = `click_count` + 1 WHERE `id` = :id')
                ->execute([':id' => $row['id']]);
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Location: ' . $safeUrl, true, 302);
        exit;
    }

    /**
     * Simpan masukan pelanggan (rating 1–3) ke tabel card_feedbacks.
     * Stateless (tanpa sesi) dengan proteksi Same-Origin, honeypot, dan rate-limit per IP harian.
     */
    public function submitFeedback(string $rawCode): void
    {
        $wantsJson = strpos(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json') !== false
            || strpos(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json') !== false;

        $respond = static function (bool $ok, string $message, int $http = 200) use ($wantsJson, $rawCode): void {
            if ($wantsJson) {
                Response::json(['ok' => $ok, 'message' => $message], $http);
            }
            $code = strtoupper(trim($rawCode));
            $safeCode = preg_match('/^[A-Z0-9]{4,12}$/', $code) ? $code : '';
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            Response::view('public/status', [
                'title' => $ok ? 'Masukan Diterima' : 'Gagal Mengirim',
                'heading' => $ok ? 'Terima Kasih atas Masukan Anda' : 'Masukan Belum Terkirim',
                'message' => $message,
                'kind' => $ok ? 'unclaimed' : 'error',
                'code' => $safeCode,
            ], null);
            exit;
        };

        // Same-Origin guard (cocokkan terhadap APP_URL host maupun HTTP_HOST saat ini)
        $appHost = strtolower((string) parse_url(Config::appUrl(), PHP_URL_HOST));
        $reqHost = strtolower((string) preg_replace('/:\d+$/', '', Config::safeHost()));
        $originHeader = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        if ($originHeader !== '') {
            $originHost = strtolower((string) parse_url($originHeader, PHP_URL_HOST));
            $allowedHosts = array_filter([$appHost, $reqHost]);
            if ($originHost === '' || (!empty($allowedHosts) && !in_array($originHost, $allowedHosts, true))) {
                $respond(false, 'Permintaan ditolak (origin tidak cocok).', 403);
            }
        }

        // Tolak early jika Content-Length melebihi batas upload + overhead form (~3.5 MB)
        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($contentLength > 3670016) {
            $respond(false, 'Ukuran data terlalu besar. Maksimal foto 2 MB.', 413);
        }

        // Ambil input dari JSON body atau form/multipart POST
        $input = $_POST;
        if (strpos(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json') !== false) {
            $rawBody = file_get_contents('php://input');
            $decoded = is_string($rawBody) ? json_decode($rawBody, true) : null;
            if (is_array($decoded)) {
                $input = $decoded;
            }
        }

        // Honeypot anti-bot: jika terisi, pura-pura sukses tanpa menyimpan
        if (trim((string) ($input['website_hp'] ?? '')) !== '') {
            $respond(true, 'Terima kasih atas masukan Anda.');
        }

        $code = strtoupper(trim($rawCode));
        if ($code === '' || !preg_match('/^[A-Z0-9]{4,12}$/', $code)) {
            $respond(false, 'Kode kartu tidak valid.', 404);
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare("SELECT `id`, `business_name`, `status`, `mode`, `plan`, `owner_wa` FROM `cards` WHERE `code` = :code LIMIT 1");
        $stmt->execute([':code' => $code]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$card || (string) $card['status'] !== 'active') {
            $respond(false, 'Kartu tidak aktif atau tidak ditemukan.', 404);
        }
        // Form masukan DB & upload foto strictly khusus Paket 3 (Pro / Full Service)
        if (!Package::allowsManage((string) ($card['plan'] ?? 'basic'))) {
            $respond(false, 'Fitur form masukan hanya tersedia untuk Paket 3 (Pro).', 403);
        }

        $cardId = (int) $card['id'];
        $ipHash = Security::dailyIpHash();
        $rlKey = 'feedback:' . $cardId . ':' . substr($ipHash, 0, 24);
        $rlCheck = Security::rateLimitCheck($rlKey, 5, 900);
        if (!$rlCheck['allowed']) {
            $respond(false, 'Terlalu banyak masukan dikirim dari perangkat ini. Coba lagi nanti.', 429);
        }

        $rating = (int) ($input['rating'] ?? 0);
        $message = trim((string) ($input['message'] ?? ''));
        $customerName = trim((string) ($input['customer_name'] ?? ''));
        $customerContact = trim((string) ($input['customer_contact'] ?? ''));

        if ($rating < 1 || $rating > 3) {
            $respond(false, 'Pilih rating 1 sampai 3 bintang untuk mengirim masukan.', 422);
        }
        $msgLen = mb_strlen($message, 'UTF-8');
        if ($msgLen < 5) {
            $respond(false, 'Tuliskan masukan minimal 5 karakter ya.', 422);
        }
        if ($msgLen > 1000) {
            $message = mb_substr($message, 0, 1000, 'UTF-8');
        }

        // Upload foto lampiran opsional (hardened validation)
        $attachmentFile = null;
        $attachmentMime = null;
        if (isset($_FILES['attachment']) && is_array($_FILES['attachment'])) {
            $fileErr = (int) ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($fileErr !== UPLOAD_ERR_NO_FILE) {
                $up = FeedbackUpload::save($_FILES['attachment']);
                if (!$up['ok']) {
                    $respond(false, (string) ($up['error'] ?? 'Foto tidak valid.'), 422);
                }
                $attachmentFile = (string) $up['filename'];
                $attachmentMime = (string) $up['mime'];
            }
        }

        try {
            $pdo->prepare(
                'INSERT INTO `card_feedbacks` (
                    `card_id`, `rating`, `customer_name`, `customer_contact`, `message`,
                    `attachment_file`, `attachment_mime`, `is_read`, `ip_hash`, `created_at`
                 ) VALUES (:cid, :rating, :cname, :ccontact, :msg, :afile, :amime, 0, :iph, NOW())'
            )->execute([
                ':cid' => $cardId,
                ':rating' => $rating,
                ':cname' => $customerName !== '' ? mb_substr($customerName, 0, 80, 'UTF-8') : null,
                ':ccontact' => $customerContact !== '' ? mb_substr($customerContact, 0, 120, 'UTF-8') : null,
                ':msg' => $message,
                ':afile' => $attachmentFile,
                ':amime' => $attachmentMime,
                ':iph' => $ipHash,
            ]);
        } catch (\Throwable $e) {
            FeedbackUpload::delete($attachmentFile);
            Logger::error('Gagal simpan masukan pelanggan', ['card_id' => $cardId, 'msg' => $e->getMessage()]);
            $respond(false, 'Masukan belum bisa disimpan saat ini. Silakan coba lagi sebentar lagi.', 500);
        }

        Security::rateLimitHit($rlKey, 5, 900, 900);

        // Kirim notifikasi WA otomatis ke owner via GoWA (non-fatal)
        $ownerWaTarget = trim((string) ($card['owner_wa'] ?? ''));
        if ($ownerWaTarget === '') {
            $waLinkStmt = $pdo->prepare('SELECT `url` FROM `card_links` WHERE `card_id` = :cid AND `is_active` = 1 ORDER BY `sort_order` ASC, `id` ASC');
            $waLinkStmt->execute([':cid' => $cardId]);
            foreach ($waLinkStmt->fetchAll(PDO::FETCH_COLUMN) as $u) {
                $parts = @parse_url((string) $u);
                $h = strtolower((string) ($parts['host'] ?? ''));
                $cand = '';
                if ($h === 'wa.me' || $h === 'www.wa.me') {
                    $cand = preg_replace('/[^0-9]/', '', (string) ($parts['path'] ?? '')) ?? '';
                } elseif ($h === 'api.whatsapp.com' || $h === 'web.whatsapp.com') {
                    parse_str((string) ($parts['query'] ?? ''), $qs);
                    $cand = preg_replace('/[^0-9]/', '', (string) ($qs['phone'] ?? '')) ?? '';
                }
                if ($cand !== '' && preg_match('/^[0-9]{9,15}$/', $cand)) {
                    $ownerWaTarget = $cand;
                    break;
                }
            }
        }
        if ($ownerWaTarget !== '') {
            GowaService::notifyOwnerFeedback([
                'owner_wa' => $ownerWaTarget,
                'business_name' => (string) ($card['business_name'] ?: $code),
                'rating' => $rating,
                'customer_name' => $customerName,
                'customer_contact' => $customerContact,
                'message' => $message,
                'has_photo' => ($attachmentFile !== null),
            ]);
        }

        $respond(true, 'Terima kasih! Masukan Anda sudah diterima oleh pemilik ' . ((string) ($card['business_name'] ?: 'toko')) . '.');
    }

    public static function isBot(string $userAgent): bool
    {
        if (trim($userAgent) === '') {
            return true;
        }
        return (bool) preg_match(
            '/(whatsapp|telegrambot|facebookexternalhit|facebot|slackbot|discordbot|twitterbot|linkedinbot|pinterest|preview|googlebot|bingbot|bot|crawler|spider|curl|wget|python-requests)/i',
            $userAgent
        );
    }

    public static function detectOs(string $userAgent): string
    {
        $ua = strtolower($userAgent);
        if (strpos($ua, 'android') !== false) {
            return 'android';
        }
        if (strpos($ua, 'iphone') !== false || strpos($ua, 'ipad') !== false || strpos($ua, 'ipod') !== false) {
            return 'ios';
        }
        if (strpos($ua, 'windows') !== false || strpos($ua, 'macintosh') !== false || strpos($ua, 'linux') !== false || strpos($ua, 'cros') !== false) {
            return 'desktop';
        }
        return 'other';
    }

    private function logTap(PDO $pdo, int $cardId, string $source, string $userAgent): void
    {
        try {
            $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
            $stmt = $pdo->prepare(
                'INSERT INTO `card_taps` (`card_id`, `source`, `device_os`, `ip_hash`, `user_agent`, `referer`, `tapped_at`)
                 VALUES (:cid, :src, :os, :iph, :ua, :ref, NOW())'
            );
            $stmt->execute([
                ':cid' => $cardId,
                ':src' => in_array($source, ['nfc', 'qr', 'direct'], true) ? $source : 'nfc',
                ':os' => self::detectOs($userAgent),
                ':iph' => Security::dailyIpHash(),
                ':ua' => mb_substr($userAgent, 0, 255, 'UTF-8'),
                ':ref' => $referer !== '' ? mb_substr($referer, 0, 255, 'UTF-8') : null,
            ]);
        } catch (\Throwable $e) {
            // Jangan gagalkan redirect pelanggan hanya karena log analitik bermasalah
            Logger::warning('logTap gagal', ['card_id' => $cardId, 'msg' => $e->getMessage()]);
        }
    }

    private function renderBotOg(string $title, string $description, string $url): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
            . '<title>' . Security::e($title) . '</title>'
            . '<meta property="og:type" content="website">'
            . '<meta property="og:title" content="' . Security::e($title) . '">'
            . '<meta property="og:description" content="' . Security::e($description) . '">'
            . '<meta property="og:url" content="' . Security::e($url) . '">'
            . '</head><body><p>' . Security::e($description) . '</p></body></html>';
        exit;
    }

    private function renderStatus(int $httpCode, string $heading, string $message, string $kind, string $code = ''): void
    {
        http_response_code($httpCode);
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        Response::view('public/status', [
            'title' => $heading,
            'heading' => $heading,
            'message' => $message,
            'kind' => $kind,
            'code' => $code,
        ], null);
        exit;
    }
}
