-- =============================================================
-- Migrasi CMS Halaman Statis + Custom Sitemap - SMM Panel
-- pages: halaman konten (SNK, FAQ, Kebijakan Privasi, dll)
-- sitemap_urls: URL tambahan yang dikelola admin untuk sitemap XML
-- =============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `pages` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`       VARCHAR(255) NOT NULL,
  `slug`        VARCHAR(255) NOT NULL,
  `content`     LONGTEXT NULL,
  `meta_title`  VARCHAR(255) NULL,
  `meta_desc`   VARCHAR(255) NULL,
  `status`      TINYINT(1) NOT NULL DEFAULT 1,
  `sort`        INT NOT NULL DEFAULT 0,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pages_slug` (`slug`),
  KEY `idx_pages_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `sitemap_urls` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `label`      VARCHAR(150) NOT NULL,
  `url`        VARCHAR(500) NOT NULL,
  `priority`   DECIMAL(3,2) NOT NULL DEFAULT 0.5,
  `status`     TINYINT(1) NOT NULL DEFAULT 1,
  `sort`       INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;
