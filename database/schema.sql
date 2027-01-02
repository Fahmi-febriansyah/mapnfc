-- =====================================================================
-- Schema Database Platform Forwarding & Aktivasi Kartu NFC/QR Google Review
-- Engine: MySQL 5.7+ / MariaDB 10.3+ (UTF8MB4)
-- Timezone aplikasi: Asia/Jakarta (WIB)
-- =====================================================================

CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('superadmin', 'staff') NOT NULL DEFAULT 'superadmin',
    `last_login_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_admin_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `batches` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_code` VARCHAR(32) NOT NULL,
    `label` VARCHAR(120) NOT NULL,
    `card_type` ENUM('nfc_qr', 'nfc_only', 'qr_only') NOT NULL DEFAULT 'nfc_qr',
    `quantity` INT UNSIGNED NOT NULL DEFAULT 0,
    `code_length` TINYINT UNSIGNED NOT NULL DEFAULT 7,
    `notes` TEXT NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_batch_code` (`batch_code`),
    KEY `idx_batches_created_by` (`created_by`),
    CONSTRAINT `fk_batches_admin` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `resellers` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cards` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` INT UNSIGNED NOT NULL,
    `code` VARCHAR(12) NOT NULL,
    `card_type` ENUM('nfc_qr', 'nfc_only', 'qr_only') NOT NULL DEFAULT 'nfc_qr',
    `pin_hash` VARCHAR(255) NOT NULL,
    `status` ENUM('unclaimed', 'active', 'suspended') NOT NULL DEFAULT 'unclaimed',
    `mode` ENUM('direct', 'hub') NOT NULL DEFAULT 'direct',
    `business_name` VARCHAR(160) NULL,
    `business_address` VARCHAR(255) NULL,
    `place_id` VARCHAR(180) NULL,
    `target_url` VARCHAR(500) NULL,
    `hub_theme` ENUM('light', 'dark', 'brand') NOT NULL DEFAULT 'light',
    `hub_bio` VARCHAR(300) NULL,
    `hub_logo_url` VARCHAR(500) NULL,
    `wifi_ssid` VARCHAR(100) NULL,
    `wifi_password` VARCHAR(120) NULL,
    `owner_name` VARCHAR(120) NULL,
    `owner_wa` VARCHAR(24) NULL,
    `owner_email` VARCHAR(150) NULL,
    `owner_password_hash` VARCHAR(255) NULL,
    `reseller_id` INT UNSIGNED NULL,
    `plan` ENUM('basic', 'medium', 'pro') NOT NULL DEFAULT 'basic',
    `activated_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_cards_code` (`code`),
    KEY `idx_cards_batch` (`batch_id`),
    KEY `idx_cards_status` (`status`),
    KEY `idx_cards_mode` (`mode`),
    KEY `idx_cards_owner_wa` (`owner_wa`),
    KEY `idx_cards_reseller` (`reseller_id`),
    CONSTRAINT `fk_cards_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cards_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `card_links` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `card_id` BIGINT UNSIGNED NOT NULL,
    `type` ENUM('google_review', 'whatsapp', 'instagram', 'tiktok', 'website', 'menu', 'maps', 'custom') NOT NULL DEFAULT 'custom',
    `label` VARCHAR(100) NOT NULL,
    `url` VARCHAR(500) NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `click_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_card_links_card` (`card_id`, `sort_order`),
    CONSTRAINT `fk_card_links_card` FOREIGN KEY (`card_id`) REFERENCES `cards` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `card_taps` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `card_id` BIGINT UNSIGNED NOT NULL,
    `source` ENUM('nfc', 'qr', 'direct') NOT NULL DEFAULT 'nfc',
    `device_os` ENUM('android', 'ios', 'desktop', 'other') NOT NULL DEFAULT 'other',
    `ip_hash` CHAR(64) NOT NULL,
    `user_agent` VARCHAR(255) NULL,
    `referer` VARCHAR(255) NULL,
    `tapped_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_card_taps_card_time` (`card_id`, `tapped_at`),
    KEY `idx_card_taps_card_source` (`card_id`, `source`),
    KEY `idx_card_taps_time` (`tapped_at`),
    CONSTRAINT `fk_card_taps_card` FOREIGN KEY (`card_id`) REFERENCES `cards` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `otp_codes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `card_id` BIGINT UNSIGNED NULL,
    `target` VARCHAR(150) NOT NULL,
    `code_hash` VARCHAR(255) NOT NULL,
    `purpose` ENUM('activate', 'login', 'reset') NOT NULL DEFAULT 'login',
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_otp_target_purpose` (`target`, `purpose`),
    KEY `idx_otp_card` (`card_id`),
    CONSTRAINT `fk_otp_card` FOREIGN KEY (`card_id`) REFERENCES `cards` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `rate_key` VARCHAR(180) NOT NULL,
    `hits` INT UNSIGNED NOT NULL DEFAULT 1,
    `window_start` DATETIME NOT NULL,
    `blocked_until` DATETIME NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rate_key` (`rate_key`),
    KEY `idx_rate_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `places_cache` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `query_hash` CHAR(64) NOT NULL,
    `query_text` VARCHAR(160) NOT NULL,
    `region_codes` VARCHAR(40) NOT NULL DEFAULT 'id',
    `results_json` MEDIUMTEXT NOT NULL,
    `hit_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `expires_at` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_places_query` (`query_hash`),
    KEY `idx_places_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_usage_daily` (
    `usage_date` DATE NOT NULL,
    `service` VARCHAR(32) NOT NULL,
    `calls` INT UNSIGNED NOT NULL DEFAULT 0,
    `cache_hits` INT UNSIGNED NOT NULL DEFAULT 0,
    `blocked_hits` INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`usage_date`, `service`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `support_tickets` (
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
    KEY `idx_tickets_reseller` (`reseller_id`),
    CONSTRAINT `fk_tickets_card` FOREIGN KEY (`card_id`) REFERENCES `cards` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tickets_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `support_messages` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ticket_id` BIGINT UNSIGNED NOT NULL,
    `sender_type` ENUM('owner', 'reseller', 'admin') NOT NULL,
    `sender_name` VARCHAR(100) NOT NULL,
    `message` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_messages_ticket` (`ticket_id`, `id`),
    CONSTRAINT `fk_messages_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `support_tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `card_feedbacks` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
