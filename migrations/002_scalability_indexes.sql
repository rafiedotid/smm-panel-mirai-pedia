-- =============================================================
-- Migration 002: index untuk skalabilitas jutaan baris
-- =============================================================
-- Kenapa perlu ini:
-- Tabel `orders` dan `deposits` SEBELUMNYA tidak punya index di
-- `created_at` sama sekali, padahal kolom ini dipakai terus-menerus
-- di dashboard admin, laporan, dan filter tanggal. Tanpa index,
-- setiap query itu full table scan -> makin lambat seiring jumlah
-- baris bertambah (ribuan masih terasa cepat, jutaan mulai berat,
-- puluhan juta bisa timeout).
--
-- Cara pakai:
-- - Instalasi baru: tabel sudah otomatis punya index ini
--   (lihat database.sql yang sudah diperbarui).
-- - Database yang sudah jalan/production: jalankan file ini SEKALI
--   lewat phpMyAdmin atau `mysql -u user -p dbname < migrations/002_scalability_indexes.sql`.
--   Aman dijalankan di jam sibuk untuk tabel yang belum sangat besar;
--   kalau tabel `orders`/`deposits` sudah di atas beberapa juta baris,
--   jalankan di luar jam ramai karena ALTER TABLE akan mengunci/menyalin
--   tabel sebentar (tergantung versi & storage engine MySQL/MariaDB).
-- =============================================================

-- orders: filter & agregasi berdasarkan tanggal (dashboard, laporan,
-- filter rentang tanggal admin) + kombinasi status+tanggal
ALTER TABLE `orders`
  ADD INDEX `idx_orders_created` (`created_at`),
  ADD INDEX `idx_orders_status_created` (`status`, `created_at`);

-- deposits: sama seperti orders, dashboard & laporan deposit harian
ALTER TABLE `deposits`
  ADD INDEX `idx_deposits_created` (`created_at`),
  ADD INDEX `idx_deposits_status_created` (`status`, `created_at`);

-- refills: cron job memfilter status='pending' terus-menerus,
-- tanpa index ini jadi full scan begitu tabel refills membesar
ALTER TABLE `refills`
  ADD INDEX `idx_refills_status` (`status`);

-- provider_sync_logs: berguna kalau nanti perlu filter log by date
ALTER TABLE `provider_sync_logs`
  ADD INDEX `idx_psl_created` (`created_at`);
