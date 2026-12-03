-- Run in the ERP database, setelah 001. Rollback: 006_rollback_bukti_potong_file_lain.sql.
-- Bukti potong boleh lebih dari satu file: file pertama tetap di kolom `file`, sisanya array JSON nama file. Aditif dan idempoten.
SET @ada := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'tr_pph_bukti_potong' AND column_name = 'file_lain');
SET @sql := IF(@ada = 0, 'ALTER TABLE `tr_pph_bukti_potong` ADD COLUMN `file_lain` TEXT NULL AFTER `file`', 'SELECT 1');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
