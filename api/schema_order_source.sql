-- =============================================================
-- Migrasi Sumber Order - SMM Panel
-- source = 'web' (dibuat dari panel web) | 'api' (dibuat via REST API)
-- =============================================================

SET NAMES utf8mb4;

ALTER TABLE `orders`
  ADD COLUMN `source` VARCHAR(10) NOT NULL DEFAULT 'web' AFTER `remains`,
  ADD COLUMN `is_refunded` TINYINT(1) NOT NULL DEFAULT 0 AFTER `source`;