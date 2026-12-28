-- Jenis item (Barang / Jasa) di Create PO alur versi 2. Aman diulang. Jalankan SEBELUM kode po_create dipakai.
-- Rollback: 007_rollback_po_item_jenis.sql
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'dt_trans_po' AND column_name = 'jenis_item'),
    'SELECT 1', 'ALTER TABLE dt_trans_po ADD COLUMN jenis_item VARCHAR(6) NULL COMMENT ''Barang, Jasa (alur versi 2)''');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;
