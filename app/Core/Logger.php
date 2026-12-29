<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Logger terstruktur ke logs/app.log dengan:
 *  - Request ID untuk korelasi antar log dalam 1 request
 *  - Redaksi otomatis kunci rahasia & pola API key (AIza...)
 *  - Rotasi otomatis file log (maks 5 MB, simpan 2 arsip)
 */
final class Logger
{
    private const MAX_BYTES = 5 * 1024 * 1024; // 5 MB
    private const MAX_BACKUPS = 2;
    private const SENSITIVE_KEYS = [
        'password', 'pass', 'pin', 'secret', 'token', 'csrf',
        'api_key', 'apikey', 'key', 'authorization', 'cookie', 'hash',
    ];

    private static ?string $requestId = null;

    public static function requestId(): string
    {
        if (self::$requestId === null) {
            try {
                self::$requestId = substr(bin2hex(random_bytes(6)), 0, 12);
            } catch (\Throwable $e) {
                self::$requestId = substr(md5((string) microtime(true)), 0, 12);
            }
        }
        return self::$requestId;
    }

    public static function log(string $level, string $message, array $context = []): void
    {
        $dir = APP_ROOT . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $file = $dir . DIRECTORY_SEPARATOR . 'app.log';
        self::rotateIfNeeded($file);

        $safeMessage = self::redactString($message);
        $safeContext = '';
        if (!empty($context)) {
            $sanitized = self::redactArray($context);
            $json = json_encode($sanitized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== false) {
                $safeContext = ' ' . $json;
            }
        }

        $line = sprintf(
            "[%s] [%s] [req:%s] %s%s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            self::requestId(),
            $safeMessage,
            $safeContext
        );

        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }

    public static function info(string $message, array $context = []): void
    {
        self::log('INFO', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::log('WARN', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::log('ERROR', $message, $context);
    }

    /**
     * Rotasi app.log -> app.log.1 -> app.log.2 agar disk tidak penuh.
     */
    private static function rotateIfNeeded(string $file): void
    {
        clearstatcache(true, $file);
        if (!is_file($file) || (int) @filesize($file) < self::MAX_BYTES) {
            return;
        }

        for ($i = self::MAX_BACKUPS; $i >= 1; $i--) {
            $src = ($i === 1) ? $file : ($file . '.' . ($i - 1));
            $dst = $file . '.' . $i;
            if (is_file($src)) {
                @rename($src, $dst);
            }
        }
    }

    private static function redactString(string $text): string
    {
        // Redact Google API keys (AIza...) dan Bearer tokens bila tidak sengaja masuk error message
        $text = preg_replace('/AIza[0-9A-Za-z_\-]{20,}/', '[REDACTED_API_KEY]', $text) ?? $text;
        $text = preg_replace('/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i', 'Bearer [REDACTED]', $text) ?? $text;
        return $text;
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    private static function redactArray(array $data): array
    {
        $clean = [];
        foreach ($data as $k => $v) {
            $keyStr = strtolower((string) $k);
            $isSensitive = false;
            foreach (self::SENSITIVE_KEYS as $needle) {
                if (strpos($keyStr, $needle) !== false) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $clean[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $clean[$k] = self::redactArray($v);
            } elseif (is_string($v)) {
                $clean[$k] = self::redactString($v);
            } else {
                $clean[$k] = $v;
            }
        }
        return $clean;
    }
}
