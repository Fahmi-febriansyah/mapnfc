<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

/**
 * Helper keamanan: CSRF, XSS escaping, CSPRNG code/PIN, allowlist URL, normalisasi WA, rate-limit DB.
 */
final class Security
{
    /** Alfabet Base32 ambigu-free (tanpa 0, O, 1, I, l) */
    private const CODE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /** Allowlist domain resmi Google Review / Maps */
    private const GOOGLE_DOMAIN_ALLOWLIST = [
        'search.google.com',
        'g.page',
        'maps.app.goo.gl',
        'goo.gl',
        'www.google.com',
        'google.com',
        'maps.google.com',
    ];

    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function csrfToken(): string
    {
        Session::start();
        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::e(self::csrfToken()) . '">';
    }

    public static function verifyCsrf(?string $token = null): bool
    {
        Session::start();
        $expected = $_SESSION['_csrf_token'] ?? '';
        if (!is_string($expected) || $expected === '') {
            return false;
        }
        if ($token === null) {
            $token = (string) ($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        }
        return $token !== '' && hash_equals($expected, $token);
    }

    /**
     * Cek same-origin sederhana untuk endpoint AJAX/API.
     */
    public static function isSameOrigin(): bool
    {
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($origin === '') {
            $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
            if ($referer === '') {
                return true; // request non-browser/same-origin tanpa header Origin
            }
            $refHost = strtolower((string) parse_url($referer, PHP_URL_HOST));
            $refPort = parse_url($referer, PHP_URL_PORT);
            $refFull = $refPort ? $refHost . ':' . $refPort : $refHost;
            return $refHost === $host || $refFull === $host;
        }
        $origHost = strtolower((string) parse_url($origin, PHP_URL_HOST));
        $origPort = parse_url($origin, PHP_URL_PORT);
        $origFull = $origPort ? $origHost . ':' . $origPort : $origHost;
        return $origHost === $host || $origFull === $host;
    }

    /**
     * Generate kode kartu acak Base32 ambigu-free menggunakan CSPRNG (random_bytes).
     */
    public static function generateCardCode(int $length = 7): string
    {
        $length = max(6, min(8, $length));
        $alphabet = self::CODE_ALPHABET;
        $max = strlen($alphabet) - 1;
        $bytes = random_bytes($length);
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[ord($bytes[$i]) & $max];
        }
        return $code;
    }

    /**
     * Generate PIN aktivasi 6 digit menggunakan CSPRNG (random_int).
     */
    public static function generatePin(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    public static function hashSecret(string $secret): string
    {
        return password_hash($secret, PASSWORD_BCRYPT, ['cost' => 10]);
    }

    public static function verifySecret(string $secret, string $hash): bool
    {
        return $hash !== '' && password_verify($secret, $hash);
    }

    /**
     * Validasi URL Google Review tujuan akhir (wajib https:// dan domain resmi Google).
     */
    public static function validateGoogleReviewUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        if (strlen($url) > 500) {
            return null;
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);
        if (!$parts || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return null;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($host, self::GOOGLE_DOMAIN_ALLOWLIST, true)) {
            return null;
        }
        return $url;
    }

    /**
     * Rakit URL resmi Google Review dari place_id.
     */
    public static function buildGoogleReviewUrl(string $placeId): ?string
    {
        $placeId = trim($placeId);
        if ($placeId === '' || !preg_match('/^[A-Za-z0-9_-]{8,180}$/', $placeId)) {
            return null;
        }
        return 'https://search.google.com/local/writereview?placeid=' . rawurlencode($placeId);
    }

    /**
     * Validasi URL tautan Mini Hub (https://, http://, tel:, mailto:).
     */
    public static function validateHubUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 500 || preg_match('/[\r\n\x00-\x1F\x7F]/', $url)) {
            return null;
        }
        if (stripos($url, 'tel:') === 0) {
            return preg_match('/^tel:\+?[0-9\-\s()]{5,25}$/i', $url) ? $url : null;
        }
        if (stripos($url, 'mailto:') === 0) {
            $emailPart = substr($url, 7);
            $qPos = strpos($emailPart, '?');
            $addr = ($qPos !== false) ? substr($emailPart, 0, $qPos) : $emailPart;
            return filter_var($addr, FILTER_VALIDATE_EMAIL) ? $url : null;
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['https', 'http'], true)) {
            return null;
        }
        return $url;
    }

    /**
     * Normalisasi nomor WhatsApp Indonesia (08... / +628... -> 628...).
     */
    public static function normalizeWa(?string $raw): string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if ($digits === null || $digits === '') {
            return '';
        }
        if (strpos($digits, '0') === 0) {
            return '62' . substr($digits, 1);
        }
        if (strpos($digits, '8') === 0) {
            return '62' . $digits;
        }
        return $digits;
    }

    public static function clientIp(): string
    {
        if (Env::bool('TRUSTED_PROXY', false)) {
            $cfIp = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
            if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP)) {
                return $cfIp;
            }
            $xff = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
            if ($xff !== '') {
                $first = trim(explode(',', $xff)[0]);
                if ($first !== '' && filter_var($first, FILTER_VALIDATE_IP)) {
                    return $first;
                }
            }
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    /**
     * Hash IP dengan salt harian sehingga IP mentah tidak pernah tersimpan di DB.
     */
    public static function dailyIpHash(?string $ip = null): string
    {
        $ip = $ip ?? self::clientIp();
        $secret = Env::get('APP_SECRET', 'tapreview-default-secret') ?: 'tapreview-default-secret';
        return hash('sha256', date('Y-m-d') . '|' . $secret . '|' . $ip);
    }

    /**
     * Cek apakah rate_key sedang diblokir atau melebihi batas dalam jendela waktu.
     * Return ['allowed' => bool, 'remaining' => int, 'retry_after' => int].
     */
    public static function rateLimitCheck(string $rateKey, int $maxHits, int $windowSeconds): array
    {
        $pdo = Database::pdo();
        $key = substr($rateKey, 0, 180);
        $now = time();

        try {
            $stmt = $pdo->prepare('SELECT `hits`, `window_start`, `blocked_until` FROM `rate_limits` WHERE `rate_key` = :k LIMIT 1');
            $stmt->execute([':k' => $key]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return ['allowed' => true, 'remaining' => $maxHits, 'retry_after' => 0];
            }

            if (!empty($row['blocked_until'])) {
                $blockedTs = strtotime((string) $row['blocked_until']);
                if ($blockedTs !== false && $blockedTs > $now) {
                    return ['allowed' => false, 'remaining' => 0, 'retry_after' => $blockedTs - $now];
                }
            }

            $windowTs = strtotime((string) $row['window_start']);
            if ($windowTs === false || ($now - $windowTs) >= $windowSeconds) {
                return ['allowed' => true, 'remaining' => $maxHits, 'retry_after' => 0];
            }

            $hits = (int) $row['hits'];
            if ($hits >= $maxHits) {
                $retry = max(1, $windowSeconds - ($now - $windowTs));
                return ['allowed' => false, 'remaining' => 0, 'retry_after' => $retry];
            }

            return ['allowed' => true, 'remaining' => $maxHits - $hits, 'retry_after' => 0];
        } catch (PDOException $e) {
            Logger::warning('rateLimitCheck gagal', ['msg' => $e->getMessage()]);
            return ['allowed' => true, 'remaining' => $maxHits, 'retry_after' => 0];
        }
    }

    /**
     * Catat satu hit rate limit. Jika mencapai $maxHits, set blocked_until jika $blockSeconds > 0.
     */
    public static function rateLimitHit(string $rateKey, int $maxHits, int $windowSeconds, int $blockSeconds = 0): void
    {
        $pdo = Database::pdo();
        $key = substr($rateKey, 0, 180);
        $nowStr = date('Y-m-d H:i:s');
        $now = time();

        try {
            $stmt = $pdo->prepare('SELECT `id`, `hits`, `window_start` FROM `rate_limits` WHERE `rate_key` = :k LIMIT 1');
            $stmt->execute([':k' => $key]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                $blockedUntil = ($maxHits <= 1 && $blockSeconds > 0) ? date('Y-m-d H:i:s', $now + $blockSeconds) : null;
                $ins = $pdo->prepare('INSERT INTO `rate_limits` (`rate_key`, `hits`, `window_start`, `blocked_until`) VALUES (:k, 1, :ws, :bu)');
                $ins->execute([':k' => $key, ':ws' => $nowStr, ':bu' => $blockedUntil]);
                return;
            }

            $windowTs = strtotime((string) $row['window_start']);
            if ($windowTs === false || ($now - $windowTs) >= $windowSeconds) {
                $upd = $pdo->prepare('UPDATE `rate_limits` SET `hits` = 1, `window_start` = :ws, `blocked_until` = NULL WHERE `id` = :id');
                $upd->execute([':ws' => $nowStr, ':id' => $row['id']]);
                return;
            }

            $newHits = (int) $row['hits'] + 1;
            $blockedUntil = ($newHits >= $maxHits && $blockSeconds > 0) ? date('Y-m-d H:i:s', $now + $blockSeconds) : null;
            $upd = $pdo->prepare('UPDATE `rate_limits` SET `hits` = :hits, `blocked_until` = :bu WHERE `id` = :id');
            $upd->execute([':hits' => $newHits, ':bu' => $blockedUntil, ':id' => $row['id']]);
        } catch (PDOException $e) {
            Logger::warning('rateLimitHit gagal', ['msg' => $e->getMessage()]);
        }
    }

    public static function rateLimitReset(string $rateKey): void
    {
        try {
            $stmt = Database::pdo()->prepare('DELETE FROM `rate_limits` WHERE `rate_key` = :k');
            $stmt->execute([':k' => substr($rateKey, 0, 180)]);
        } catch (PDOException $e) {
            Logger::warning('rateLimitReset gagal', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * Bersihkan karakter formula CSV (mencegah CSV injection di Excel/Sheets).
     */
    public static function csvSafe(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }

    /**
     * @return array<int, string>
     */
    public static function googleDomainAllowlist(): array
    {
        return self::GOOGLE_DOMAIN_ALLOWLIST;
    }
}
