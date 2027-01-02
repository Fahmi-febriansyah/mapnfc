<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Koneksi PDO singleton + auto-migrate berpenanda versi (zero DDL overhead pada hot-path /r/{code}).
 */
final class Database
{
    /** Naikkan nilai ini jika ada perubahan struktur di schema.sql */
    private const SCHEMA_VERSION = '2026-12-v6';

    private static ?PDO $pdo = null;
    private static bool $migrated = false;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $host = Env::get('DB_HOST', '127.0.0.1') ?: '127.0.0.1';
        $port = Env::int('DB_PORT', 3306);
        $name = Env::get('DB_NAME', 'google_review_card') ?: 'google_review_card';
        $user = Env::get('DB_USER', 'root') ?? 'root';
        $pass = Env::get('DB_PASS', '') ?? '';
        $rawCharset = Env::get('DB_CHARSET', 'utf8mb4') ?: 'utf8mb4';
        $charset = preg_match('/^[a-zA-Z0-9_]+$/', $rawCharset) ? $rawCharset : 'utf8mb4';

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$charset}, time_zone = '+07:00'",
        ];

        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";

        try {
            $pdo = new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            // Jika DB belum ada (error 1049), coba buat otomatis bila diizinkan server
            if ((int) ($e->errorInfo[1] ?? 0) === 1049) {
                try {
                    $serverDsn = "mysql:host={$host};port={$port};charset={$charset}";
                    $serverPdo = new PDO($serverDsn, $user, $pass, $options);
                    $safeDb = preg_replace('/[^a-zA-Z0-9_]/', '', $name) ?: 'google_review_card';
                    $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET {$charset} COLLATE {$charset}_unicode_ci");
                    $pdo = new PDO($dsn, $user, $pass, $options);
                } catch (PDOException $inner) {
                    Logger::error('Gagal membuat database otomatis', ['code' => (int) ($inner->errorInfo[1] ?? 0)]);
                    throw new RuntimeException('Database belum tersedia. Buat database di cPanel/MySQL lalu coba lagi.');
                }
            } else {
                Logger::error('Koneksi database gagal', ['code' => (int) ($e->errorInfo[1] ?? 0)]);
                throw new RuntimeException('Tidak dapat terhubung ke database MySQL.');
            }
        }

        self::$pdo = $pdo;

        if (!self::$migrated) {
            self::$migrated = true;
            self::migrateOnce($pdo);
        }

        return self::$pdo;
    }

    /**
     * Ping ringan untuk endpoint /health.
     */
    public static function ping(): bool
    {
        try {
            $val = self::pdo()->query('SELECT 1')->fetchColumn();
            return (int) $val === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Bersihkan data kedaluwarsa secara ringan (rate_limits & places_cache).
     */
    public static function pruneExpired(): void
    {
        try {
            $pdo = self::pdo();
            $pdo->exec('DELETE FROM `places_cache` WHERE `expires_at` <= NOW()');
            $pdo->exec('DELETE FROM `rate_limits` WHERE (`blocked_until` IS NULL OR `blocked_until` < NOW()) AND `window_start` < DATE_SUB(NOW(), INTERVAL 2 DAY)');
            $pdo->exec('DELETE FROM `otp_codes` WHERE `expires_at` < DATE_SUB(NOW(), INTERVAL 7 DAY)');
        } catch (PDOException $e) {
            Logger::warning('pruneExpired dilewati', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * Jalankan migrasi & seed admin hanya sekali per SCHEMA_VERSION.
     * Menjaga hot-path redirect /r/{code} bebas dari SHOW TABLES / SHOW COLUMNS di setiap tap!
     */
    private static function migrateOnce(PDO $pdo): void
    {
        $markerFile = APP_ROOT . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . '.migrated';
        if (is_file($markerFile) && trim((string) @file_get_contents($markerFile)) === self::SCHEMA_VERSION) {
            return;
        }

        $required = [
            'admin_users', 'batches', 'resellers', 'cards', 'card_links', 'card_taps',
            'otp_codes', 'rate_limits', 'places_cache', 'api_usage_daily',
            'support_tickets', 'support_messages', 'card_feedbacks',
        ];
        $existing = [];
        try {
            $stmt = $pdo->query('SHOW TABLES');
            $existing = $stmt ? array_map('strtolower', $stmt->fetchAll(PDO::FETCH_COLUMN)) : [];
        } catch (PDOException $e) {
            Logger::warning('SHOW TABLES gagal', ['msg' => $e->getMessage()]);
            return;
        }

        $allOk = true;
        $missing = array_diff($required, $existing);
        if (!empty($missing)) {
            $schemaFile = APP_ROOT . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql';
            if (is_file($schemaFile)) {
                $sql = file_get_contents($schemaFile);
                if ($sql !== false) {
                    $cleanLines = [];
                    foreach (explode("\n", $sql) as $line) {
                        $t = trim($line);
                        if ($t === '' || strpos($t, '--') === 0) {
                            continue;
                        }
                        $cleanLines[] = $line;
                    }
                    $statements = array_filter(array_map('trim', explode(';', implode("\n", $cleanLines))));
                    foreach ($statements as $statement) {
                        if ($statement !== '') {
                            try {
                                $pdo->exec($statement);
                            } catch (PDOException $e) {
                                $allOk = false;
                                Logger::error('Auto-migrate statement gagal', ['msg' => $e->getMessage()]);
                            }
                        }
                    }
                }
            }
        }

        // Pastikan kolom owner_password_hash ada pada DB lama
        try {
            $colCheck = $pdo->query("SHOW COLUMNS FROM `cards` LIKE 'owner_password_hash'");
            if ($colCheck && !$colCheck->fetch(PDO::FETCH_ASSOC)) {
                $pdo->exec('ALTER TABLE `cards` ADD COLUMN `owner_password_hash` VARCHAR(255) NULL AFTER `owner_email`');
                Logger::info('Auto-migrate: kolom owner_password_hash ditambahkan');
            }
        } catch (PDOException $e) {
            $allOk = false;
            Logger::warning('Cek kolom owner_password_hash gagal', ['msg' => $e->getMessage()]);
        }

        // Pastikan tabel resellers & kolom cards.reseller_id ada pada DB lama (v3)
        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `resellers` (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `name` VARCHAR(100) NOT NULL,
                    `email` VARCHAR(150) NOT NULL,
                    `password_hash` VARCHAR(255) NOT NULL,
                    `card_quota` INT UNSIGNED NOT NULL DEFAULT 0,
                    `used_cards` INT UNSIGNED NOT NULL DEFAULT 0,
                    `status` ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
                    `notes` VARCHAR(255) NULL,
                    `last_login_at` DATETIME NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uk_reseller_email` (`email`),
                    KEY `idx_reseller_status` (`status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $resCol = $pdo->query("SHOW COLUMNS FROM `cards` LIKE 'reseller_id'");
            if ($resCol && !$resCol->fetch(PDO::FETCH_ASSOC)) {
                $pdo->exec('ALTER TABLE `cards` ADD COLUMN `reseller_id` INT UNSIGNED NULL AFTER `owner_password_hash`');
                $pdo->exec('ALTER TABLE `cards` ADD INDEX `idx_cards_reseller` (`reseller_id`)');
                Logger::info('Auto-migrate: kolom reseller_id ditambahkan ke tabel cards');
            }
        } catch (PDOException $e) {
            $allOk = false;
            Logger::warning('Migrasi tabel resellers / reseller_id gagal', ['msg' => $e->getMessage()]);
        }

        // Pastikan tabel tiket bantuan tersedia pada DB lama (v4)
        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `support_tickets` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `ticket_code` VARCHAR(16) NOT NULL,
                    `sender_type` ENUM('owner', 'reseller') NOT NULL,
                    `card_id` BIGINT UNSIGNED NULL,
                    `reseller_id` INT UNSIGNED NULL,
                    `subject` VARCHAR(160) NOT NULL,
                    `category` ENUM('teknis', 'cetak', 'kuota', 'lainnya') NOT NULL DEFAULT 'teknis',
                    `status` ENUM('open', 'answered', 'closed') NOT NULL DEFAULT 'open',
                    `last_reply_by` ENUM('owner', 'reseller', 'admin') NOT NULL DEFAULT 'owner',
                    `last_reply_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uk_ticket_code` (`ticket_code`),
                    KEY `idx_tickets_status_time` (`status`, `last_reply_at`),
                    KEY `idx_tickets_card` (`card_id`),
                    KEY `idx_tickets_reseller` (`reseller_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `support_messages` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `ticket_id` BIGINT UNSIGNED NOT NULL,
                    `sender_type` ENUM('owner', 'reseller', 'admin') NOT NULL,
                    `sender_name` VARCHAR(100) NOT NULL,
                    `message` TEXT NOT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `idx_messages_ticket` (`ticket_id`, `id`),
                    CONSTRAINT `fk_messages_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `support_tickets` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (PDOException $e) {
            $allOk = false;
            Logger::warning('Migrasi tabel support_tickets gagal', ['msg' => $e->getMessage()]);
        }

        // Pastikan tabel card_feedbacks tersedia pada DB lama (v5)
        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `card_feedbacks` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `card_id` BIGINT UNSIGNED NOT NULL,
                    `rating` TINYINT UNSIGNED NOT NULL,
                    `customer_name` VARCHAR(80) NULL,
                    `customer_contact` VARCHAR(120) NULL,
                    `message` TEXT NOT NULL,
                    `attachment_file` VARCHAR(80) NULL,
                    `attachment_mime` VARCHAR(40) NULL,
                    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
                    `ip_hash` CHAR(64) NOT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `idx_feedbacks_card_read` (`card_id`, `is_read`, `created_at`),
                    CONSTRAINT `fk_feedbacks_card` FOREIGN KEY (`card_id`) REFERENCES `cards` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (PDOException $e) {
            $allOk = false;
            Logger::warning('Migrasi tabel card_feedbacks gagal', ['msg' => $e->getMessage()]);
        }

        // Migrasi v6: 3 paket tegas (basic, medium, pro) + kolom lampiran foto masukan
        try {
            $planCol = $pdo->query("SHOW COLUMNS FROM `cards` LIKE 'plan'")->fetch(PDO::FETCH_ASSOC);
            $planType = strtolower((string) ($planCol['Type'] ?? ''));
            if ($planType !== '' && strpos($planType, "'medium'") === false) {
                $pdo->exec("ALTER TABLE `cards` MODIFY COLUMN `plan` ENUM('basic', 'medium', 'pro') NOT NULL DEFAULT 'basic'");
                $pdo->exec("UPDATE `cards` SET `plan` = 'pro' WHERE `owner_password_hash` IS NOT NULL AND `owner_password_hash` <> ''");
                $pdo->exec("UPDATE `cards` SET `plan` = 'medium' WHERE `mode` = 'hub' AND (`owner_password_hash` IS NULL OR `owner_password_hash` = '')");
                $pdo->exec("UPDATE `cards` SET `mode` = 'direct', `owner_password_hash` = NULL WHERE `plan` = 'basic'");
                Logger::info('Auto-migrate v6: ENUM cards.plan diperbarui ke basic/medium/pro');
            }

            $attCol = $pdo->query("SHOW COLUMNS FROM `card_feedbacks` LIKE 'attachment_file'")->fetch(PDO::FETCH_ASSOC);
            if (!$attCol) {
                $pdo->exec('ALTER TABLE `card_feedbacks` ADD COLUMN `attachment_file` VARCHAR(80) NULL AFTER `message`');
                $pdo->exec('ALTER TABLE `card_feedbacks` ADD COLUMN `attachment_mime` VARCHAR(40) NULL AFTER `attachment_file`');
                Logger::info('Auto-migrate v6: kolom attachment pada card_feedbacks ditambahkan');
            }
        } catch (PDOException $e) {
            $allOk = false;
            Logger::warning('Migrasi v6 gagal', ['msg' => $e->getMessage()]);
        }

        // Seed admin awal jika tabel masih kosong
        try {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM `admin_users`')->fetchColumn();
            if ($count === 0) {
                $initName = Env::get('ADMIN_INIT_NAME', 'Super Admin') ?: 'Super Admin';
                $initEmail = strtolower(trim(Env::get('ADMIN_INIT_EMAIL', 'admin@tapreview.local') ?: 'admin@tapreview.local'));
                $initPass = Env::get('ADMIN_INIT_PASSWORD', 'ChangeMe123!') ?: 'ChangeMe123!';

                $stmt = $pdo->prepare(
                    'INSERT INTO `admin_users` (`name`, `email`, `password_hash`, `role`) VALUES (:name, :email, :hash, :role)'
                );
                $stmt->execute([
                    ':name' => $initName,
                    ':email' => $initEmail,
                    ':hash' => password_hash($initPass, PASSWORD_BCRYPT, ['cost' => 11]),
                    ':role' => 'superadmin',
                ]);
                Logger::info('Admin awal dibuat otomatis', ['email' => $initEmail]);
            }
        } catch (PDOException $e) {
            $allOk = false;
            Logger::warning('Seed admin awal gagal', ['msg' => $e->getMessage()]);
        }

        if ($allOk) {
            @file_put_contents($markerFile, self::SCHEMA_VERSION, LOCK_EX);
        }
    }
}
