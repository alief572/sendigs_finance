-- Rollback 006_po_item_jenis.sql. MENGHAPUS isi kolom Jenis.
ALTER TABLE dt_trans_po DROP COLUMN jenis_item;
