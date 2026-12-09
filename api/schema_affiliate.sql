-- =============================================================
-- Migrasi komisi afiliasi - SMM Panel
-- Menambahkan kolom clicks & commission_paid ke tabel affiliates,
-- membuat tabel affiliate_withdrawals, dan default settings.
-- =============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

ALTER TABLE `affiliates`
  ADD COLUMN `clicks` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `referred_by`,
  ADD COLUMN `commission_paid` DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER `commission_earned`;

CREATE TABLE IF NOT EXISTS `affiliate_withdrawals` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `amount`     DECIMAL(15,2) NOT NULL,
  `status`     ENUM('pending','paid','rejected') NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aff_wd_user` (`user_id`),
  CONSTRAINT `fk_aff_wd_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `site_settings` (`skey`, `svalue`) VALUES
  ('affiliate_commission_percent', '10'),
  ('affiliate_min_withdrawal', '50000');

SET FOREIGN_KEY_CHECKS = 1;
