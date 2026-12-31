<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Manajemen sesi aman:
 *  - HttpOnly, SameSite=Lax, Secure otomatis saat HTTPS
 *  - Idle timeout otomatis (default 120 menit, configurable via SESSION_IDLE_MINUTES)
 *  - Pemisahan penuh antara sesi admin (`admin_user`) dan sesi pemilik (`owner_card`)
 */
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::enforceIdleTimeout();
            return;
        }

        $isHttps = Config::isHttps();

        session_name('TAPREVIEW_SID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        session_start();
        self::enforceIdleTimeout();
    }

    public static function regenerate(): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION['_last_activity'] = time();
    }

    public static function isAdmin(): bool
    {
        self::start();
        return !empty($_SESSION['admin_user']) && is_array($_SESSION['admin_user']) && !empty($_SESSION['admin_user']['id']);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function admin(): ?array
    {
        self::start();
        return self::isAdmin() ? $_SESSION['admin_user'] : null;
    }

    public static function isSuperAdmin(): bool
    {
        $admin = self::admin();
        return $admin !== null && ($admin['role'] ?? '') === 'superadmin';
    }

    public static function isOwner(): bool
    {
        self::start();
        return !empty($_SESSION['owner_card']) && is_array($_SESSION['owner_card']) && !empty($_SESSION['owner_card']['id']);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function owner(): ?array
    {
        self::start();
        return self::isOwner() ? $_SESSION['owner_card'] : null;
    }

    public static function clearOwner(): void
    {
        self::start();
        unset($_SESSION['owner_card']);
    }

    /**
     * Sesi terpisah untuk Portal Reseller (/reseller).
     */
    public static function isReseller(): bool
    {
        self::start();
        return !empty($_SESSION['reseller_user']) && is_array($_SESSION['reseller_user']) && !empty($_SESSION['reseller_user']['id']);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function reseller(): ?array
    {
        self::start();
        return self::isReseller() ? $_SESSION['reseller_user'] : null;
    }

    public static function clearReseller(): void
    {
        self::start();
        unset($_SESSION['reseller_user']);
    }

    public static function flash(string $type, string $message): void
    {
        self::start();
        $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
    }

    /**
     * @return array<int, array{type: string, message: string}>
     */
    public static function consumeFlashes(): array
    {
        self::start();
        $flashes = $_SESSION['_flashes'] ?? [];
        unset($_SESSION['_flashes']);
        return is_array($flashes) ? $flashes : [];
    }

    public static function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }
        session_destroy();
    }

    private static function enforceIdleTimeout(): void
    {
        $idleMinutes = max(10, Env::int('SESSION_IDLE_MINUTES', 120));
        $maxIdle = $idleMinutes * 60;
        $now = time();

        if (!empty($_SESSION['_last_activity']) && ($now - (int) $_SESSION['_last_activity']) > $maxIdle) {
            unset($_SESSION['admin_user'], $_SESSION['reseller_user'], $_SESSION['owner_card'], $_SESSION['_csrf_token']);
        }
        $_SESSION['_last_activity'] = $now;
    }
}
