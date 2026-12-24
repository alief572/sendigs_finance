-- PERHATIAN: menghapus seluruh data pengajuan pembatalan. Jurnal retur di tr_jurnal dan saldo invoice
-- yang sudah dibatalkan TIDAK dikembalikan; jalankan hanya bila belum ada pengajuan disetujui.
DELETE FROM permissions WHERE nm_permission LIKE 'Pembatalan\_Invoice.%' OR nm_permission LIKE 'Approval\_Pembatalan\_Invoice.%';
DELETE FROM menus WHERE link IN ('pembatalan_invoice','pembatalan_invoice/approval');
ALTER TABLE tr_invoicing DROP COLUMN sts_batal, DROP COLUMN id_pembatalan;
DROP TABLE IF EXISTS tr_pembatalan_invoice_log;
DROP TABLE IF EXISTS tr_pembatalan_invoice_file;
DROP TABLE IF EXISTS tr_pembatalan_invoice;
