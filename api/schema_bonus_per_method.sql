-- =============================================================
-- Migrasi Bonus Deposit per Metode - SMM Panel
-- bonus_levels = JSON bertingkat per payment_methods
-- (sebelumnya global di site_settings.deposit_bonus_levels)
-- =============================================================

SET NAMES utf8mb4;

ALTER TABLE `payment_methods`
  ADD COLUMN `min_amount` DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER `fee`,
  ADD COLUMN `bonus_levels` TEXT NULL AFTER `min_amount`;

-- Opsional: salin konfigurasi global ke semua metode auto (edit sesuai kebutuhan)
-- UPDATE payment_methods SET bonus_levels = (SELECT svalue FROM site_settings WHERE skey = 'deposit_bonus_levels') WHERE type = 'auto';
-- DELETE FROM site_settings WHERE skey = 'deposit_bonus_levels';