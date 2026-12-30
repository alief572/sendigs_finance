-- Rollback 008_incoming_item_coa.sql. MENGHAPUS isi kolom COA per item. Kembalikan kode Incoming PO lebih dulu.
ALTER TABLE tr_po_incoming_item DROP COLUMN coa;
