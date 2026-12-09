-- =============================================================
-- Migrasi price_unit - SMM Panel
-- Harga layanan dari provider (Mirai Pedia dll) adalah per 1000 unit.
-- Kolom price_unit = basis harga (1000 untuk layanan provider,
-- 1 untuk layanan manual/satuan). Semua kalkulasi harga dibagi price_unit.
-- =============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

ALTER TABLE `services`
  ADD COLUMN `price_unit` INT UNSIGNED NOT NULL DEFAULT 1000 AFTER `provider_price`;

-- Layanan hasil sync provider: harga per 1000 unit
UPDATE `services` SET `price_unit` = 1000
  WHERE `provider_id` IS NOT NULL AND `provider_service_id` <> '';

-- Layanan manual (mis. sewa website): harga satuan
UPDATE `services` SET `price_unit` = 1
  WHERE `provider_id` IS NULL OR `provider_service_id` = '';

SET FOREIGN_KEY_CHECKS = 1;
