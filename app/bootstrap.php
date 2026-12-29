<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

// Autoloader PSR-4 ringan untuk namespace App\
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = APP_ROOT . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

\App\Core\Env::load(APP_ROOT . '/.env');

$tz = \App\Core\Env::get('APP_TIMEZONE', 'Asia/Jakarta') ?: 'Asia/Jakarta';
date_default_timezone_set($tz);

// Sembunyikan versi PHP & pasang security headers di level PHP (melindungi Apache maupun Nginx)
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    @header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('X-Request-Id: ' . \App\Core\Logger::requestId());
    if (\App\Core\Config::isHttps()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

error_reporting(E_ALL);
ini_set('display_errors', \App\Core\Config::isDebug() ? '1' : '0');
ini_set('log_errors', '0');

// Konversi error PHP non-suppressed menjadi log terstruktur
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    \App\Core\Logger::warning('PHP runtime error', [
        'severity' => $severity,
        'msg' => $message,
        'file' => basename($file),
        'line' => $line,
    ]);
    return false;
});

// Fallback handler untuk exception tak tertangani di luar try/catch utama
set_exception_handler(static function (\Throwable $e): void {
    \App\Core\Logger::error('Uncaught exception', [
        'type' => get_class($e),
        'msg' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine(),
    ]);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo \App\Core\Config::isDebug()
        ? '<h1>Error</h1><pre>' . \App\Core\Security::e($e->getMessage()) . '</pre>'
        : '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Gangguan Sistem</title></head><body style="font-family:sans-serif;text-align:center;padding:48px;"><h1>Terjadi Gangguan Sementara</h1><p>Silakan coba lagi beberapa saat lagi. Kode referensi: ' . \App\Core\Security::e(\App\Core\Logger::requestId()) . '</p></body></html>';
    exit(1);
});

/**
 * Helper global singkat untuk view.
 */
if (!function_exists('e')) {
    function e(?string $value): string
    {
        return \App\Core\Security::e($value);
    }
}
if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        return \App\Core\Config::url($path);
    }
}
if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return \App\Core\Security::csrfField();
    }
}
if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return \App\Core\Security::csrfToken();
    }
}
