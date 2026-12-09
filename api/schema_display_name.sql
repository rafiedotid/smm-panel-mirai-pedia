-- Migration: display name untuk users (keamanan - username tidak pernah ditampilkan)
ALTER TABLE `users`
  ADD COLUMN `name` VARCHAR(255) NULL AFTER `username`;

-- Backfill: isi name dari username untuk data lama.
UPDATE `users` SET `name` = `username` WHERE `name` IS NULL OR `name` = '';
