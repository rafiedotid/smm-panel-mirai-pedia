-- =============================================================
-- REST API schema - SMM Panel
-- Tambahan tabel untuk modul api/ (auth key + rate limit).
-- Asumsi: tabel users, services, providers, orders, refills,
-- custom_prices, user_groups, accounting_ledgers sudah dibuat
-- oleh instalasi utama panel.
-- =============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Tabel API key untuk autentikasi REST API
CREATE TABLE IF NOT EXISTS `api_keys` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`       INT UNSIGNED NOT NULL,
  `name`          VARCHAR(100) DEFAULT NULL,
  `api_key`       VARCHAR(64)  NOT NULL,
  `status`        ENUM('active','disabled') NOT NULL DEFAULT 'active',
  `last_used_at`  DATETIME DEFAULT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_api_key` (`api_key`),
  KEY `idx_api_keys_user` (`user_id`),
  CONSTRAINT `fk_api_keys_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabel log request untuk rate limiting
CREATE TABLE IF NOT EXISTS `api_requests` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `api_key_id`  INT UNSIGNED NOT NULL,
  `ip_address`  VARCHAR(45)  NOT NULL DEFAULT '',
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_api_requests_key` (`api_key_id`, `created_at`),
  CONSTRAINT `fk_api_requests_key` FOREIGN KEY (`api_key_id`) REFERENCES `api_keys` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================
-- Contoh generate API key (jalankan sekali per user):
--
-- INSERT INTO api_keys (user_id, name, api_key, status)
-- VALUES (1, 'Website Mitra', SHA2(UUID(), 256), 'active');
--
-- Kolom users.balance bertipe DECIMAL(15,2), users.status
-- berisi 1 untuk aktif. Sesuaikan bila skema instalasi utama
-- menggunakan nilai berbeda.
-- =============================================================
