-- Rollback 001_create_tr_rfq.sql. MENGHAPUS seluruh data RFQ baru; tabel RFQ lama tidak disentuh.
DELETE FROM permissions WHERE nm_permission IN (
    'Rfq_Penawaran.View','Rfq_Penawaran.Add','Rfq_Penawaran.Manage',
    'Rfq_Perbandingan.View','Rfq_Perbandingan.Manage','Rfq_Approval.View','Rfq_Approval.Manage');
DELETE FROM menus WHERE link IN ('metode_pembelian/rfq_penawaran','metode_pembelian/rfq_banding','metode_pembelian/rfq_approval');
DROP TABLE IF EXISTS tr_rfq_approval_log;
DROP TABLE IF EXISTS tr_rfq_harga;
DROP TABLE IF EXISTS tr_rfq_supplier;
DROP TABLE IF EXISTS tr_rfq_item;
DROP TABLE IF EXISTS tr_rfq;
