-- COA debit per item Incoming PO (PR Departemen memakai COA item PR). Aman diulang. Jalankan SEBELUM kode Incoming PO dipasang.
-- NULL = data sebelum kolom ini ada, atau ongkir yang dibagi ke beberapa COA (rinciannya di tr_jurnal).
-- Rollback: 009_rollback_incoming_item_coa.sql
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'tr_po_incoming_item' AND column_name = 'coa'),
    'SELECT 1', 'ALTER TABLE tr_po_incoming_item ADD COLUMN coa VARCHAR(30) NULL COMMENT ''akun debit item''');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;
