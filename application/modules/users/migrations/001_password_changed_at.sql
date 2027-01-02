-- Masa berlaku password 3 bulan. NULL = user wajib ganti password, jadi semua user lama langsung terkena. Aman diulang.
-- Jalankan SEBELUM kode dipasang; kalau terbalik, semua user terkunci di halaman Ganti Password.
-- Rollback: 002_rollback_password_changed_at.sql
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'password_changed_at'),
    'SELECT 1', 'ALTER TABLE users ADD COLUMN password_changed_at DATETIME NULL DEFAULT NULL COMMENT ''kosong = wajib ganti password'' AFTER password');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;
