-- Migration: unread tracking for tickets
-- Menambah flag is_read per pesan untuk sisi user dan admin.
ALTER TABLE `ticket_messages`
  ADD COLUMN `user_read`  TINYINT(1) NOT NULL DEFAULT 0 AFTER `message`,
  ADD COLUMN `admin_read` TINYINT(1) NOT NULL DEFAULT 0 AFTER `user_read`;

-- Backfill: semua pesan lama dianggap sudah dibaca kedua pihak.
UPDATE `ticket_messages` SET `user_read` = 1, `admin_read` = 1;
