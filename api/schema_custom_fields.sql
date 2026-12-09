-- Simpan data custom order (komentar/username) di tabel orders
ALTER TABLE `orders`
    ADD COLUMN `comments` TEXT NULL AFTER `target`,
    ADD COLUMN `username` VARCHAR(255) NULL AFTER `comments`;
