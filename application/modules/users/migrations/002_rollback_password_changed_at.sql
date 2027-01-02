-- Rollback 001. Kembalikan kode lama DULU, baru jalankan ini. Tanggal ganti password semua user ikut hilang.
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'password_changed_at'),
    'ALTER TABLE users DROP COLUMN password_changed_at', 'SELECT 1');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;
