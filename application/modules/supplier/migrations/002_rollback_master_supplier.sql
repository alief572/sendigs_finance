-- PERHATIAN: menghapus seluruh rekening tambahan dan penilaian supplier. new_supplier.bank_account tetap ada.
DROP TABLE IF EXISTS supplier_penilaian;
DROP TABLE IF EXISTS supplier_rekening;
ALTER TABLE new_supplier DROP INDEX uq_new_supplier_kode, DROP COLUMN jenis, DROP COLUMN pkp, DROP COLUMN aktif;
