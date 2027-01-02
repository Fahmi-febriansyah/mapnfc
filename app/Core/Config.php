<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Helper konfigurasi, sanitasi host/proxy, base path (aman untuk subfolder berspasi), dan URL.
 */
final class Config
{
    private static ?string $basePathCache = null;

    public static function appName(): string
    {
        return Env::get('APP_NAME', 'TapReview') ?: 'TapReview';
    }

    public static function appEnv(): string
    {
        return strtolower(trim((string) Env::get('APP_ENV', 'production'))) ?: 'production';
    }

    public static function isProduction(): bool
    {
        return self::appEnv() === 'production';
    }

    public static function isDebug(): bool
    {
        // Paksa debug OFF bila APP_ENV=production kecuali benar-benar dibutuhkan di non-prod
        if (self::isProduction()) {
            return false;
        }
        return Env::bool('APP_DEBUG', false);
    }

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        // Hanya percaya header proxy jika explicitly diaktifkan di .env
        if (Env::bool('TRUSTED_PROXY', false)) {
            $proto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
            if ($proto === 'https') {
                return true;
            }
        }
        return false;
    }

    /**
     * Base path aplikasi relatif terhadap DocumentRoot (mis. "" atau "/desadroid/google riview card").
     */
    public static function basePath(): string
    {
        if (self::$basePathCache !== null) {
            return self::$basePathCache;
        }

        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $dir = dirname($scriptName);
        if (basename($dir) === 'api') {
            $dir = dirname($dir);
        }

        $dir = rtrim($dir, '/');
        if ($dir === '.' || $dir === '\\') {
            $dir = '';
        }

        self::$basePathCache = $dir;
        return $dir;
    }

    /**
     * Sanitasi HTTP Host header untuk mencegah Host Header Injection.
     */
    public static function safeHost(): string
    {
        $raw = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($raw !== '' && preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $raw)) {
            return $raw;
        }
        return 'localhost';
    }

    /**
     * Base URL lengkap tanpa trailing slash.
     */
    public static function appUrl(): string
    {
        $configured = rtrim((string) Env::get('APP_URL', ''), '/');
        if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_URL)) {
            return $configured;
        }

        $scheme = self::isHttps() ? 'https' : 'http';
        $host = self::safeHost();
        $base = self::basePath();

        if ($base !== '') {
            $segments = array_map('rawurlencode', explode('/', ltrim($base, '/')));
            $base = '/' . implode('/', $segments);
        }

        return $scheme . '://' . $host . $base;
    }

    /**
     * Bangun path internal (untuk href/redirect/form action).
     */
    public static function url(string $path = '/'): string
    {
        $path = '/' . ltrim($path, '/');
        $base = self::basePath();
        if ($base !== '') {
            $segments = array_map('rawurlencode', explode('/', ltrim($base, '/')));
            $base = '/' . implode('/', $segments);
        }
        return $base . ($path === '/' ? '/' : $path);
    }

    /**
     * Bangun URL aset statis dengan cache-busting otomatis (?v=filemtime)
     * agar browser HP selalu memuat CSS/JS terbaru setelah deploy.
     */
    public static function asset(string $path): string
    {
        $cleanPath = '/' . ltrim($path, '/');
        $url = self::url($cleanPath);
        $disk = APP_ROOT . str_replace('/', DIRECTORY_SEPARATOR, $cleanPath);
        if (is_file($disk)) {
            $mtime = @filemtime($disk);
            if ($mtime !== false) {
                return $url . '?v=' . $mtime;
            }
        }
        return $url;
    }

    /**
     * Bangun URL absolut lengkap (untuk NFC, QR Code, CSV).
     */
    public static function fullUrl(string $path = '/'): string
    {
        $path = '/' . ltrim($path, '/');
        return self::appUrl() . ($path === '/' ? '' : $path);
    }

    public static function nfcUrl(string $code): string
    {
        return self::fullUrl('/r/' . strtoupper($code));
    }

    public static function qrUrl(string $code): string
    {
        return self::fullUrl('/r/' . strtoupper($code) . '?s=qr');
    }

    public static function cardTypeLabel(string $type): string
    {
        switch ($type) {
            case 'nfc_only':
                return 'NFC Saja';
            case 'qr_only':
                return 'QR Saja';
            default:
                return 'NFC + QR';
        }
    }

    public static function statusLabel(string $status): string
    {
        switch ($status) {
            case 'active':
                return 'Aktif';
            case 'suspended':
                return 'Nonaktif';
            default:
                return 'Belum Aktif';
        }
    }

    public static function modeLabel(string $mode): string
    {
        return $mode === 'hub' ? 'Mini Hub' : 'Direct Redirect';
    }
}
