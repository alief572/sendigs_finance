-- Rollback 005. Nama file tambahan ikut hilang (berkasnya tetap di uploads/pph_bukti_potong/).
ALTER TABLE `tr_pph_bukti_potong` DROP COLUMN `file_lain`;
