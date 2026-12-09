-- =============================================================
-- Migrasi Metode Deposit Manual - SMM Panel
-- payment_methods.type = 'auto' (gateway otomatis) | 'manual' (cek manual admin)
-- account_info = instruksi pembayaran manual (rekening, dst)
-- =============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

ALTER TABLE `payment_methods`
  ADD COLUMN `type` VARCHAR(10) NOT NULL DEFAULT 'auto' AFTER `gateway`,
  ADD COLUMN `account_info` TEXT NULL AFTER `code`;

-- Metode manual bawaan contoh
INSERT INTO `payment_methods` (`gateway`, `type`, `name`, `code`, `account_info`, `fee`, `is_active`, `sort`)
VALUES ('manual', 'manual', 'Transfer Bank (Manual)', 'MANUAL',
        'Bank BCA\nNo. Rekening: 1234567890\na.n. Nama Pemilik\n\nSetelah transfer, laporkan ke admin untuk verifikasi.', 4000, 1, 10);

SET FOREIGN_KEY_CHECKS = 1;