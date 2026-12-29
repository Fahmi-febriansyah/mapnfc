<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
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

        // Mode Mini Hub
        if ((string) $card['mode'] === 'hub') {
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
