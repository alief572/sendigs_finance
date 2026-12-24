-- Rollback 002_po_alur_v2.sql. MENGHAPUS data Incoming PO alur baru. Baris list_help 75 dibiarkan.
DROP TABLE IF EXISTS tr_po_coa_setting;
DROP TABLE IF EXISTS tr_po_invoice_detail;
DROP TABLE IF EXISTS tr_po_incoming_item;
DROP TABLE IF EXISTS tr_po_incoming_po;
DROP TABLE IF EXISTS tr_po_incoming;
DROP TABLE IF EXISTS tr_po_email;
DROP TABLE IF EXISTS tr_po_lampiran;
ALTER TABLE tr_invoice_po DROP KEY uq_invoice_po_incoming, DROP COLUMN id_incoming, DROP COLUMN jenis;
ALTER TABLE tr_purchase_order DROP COLUMN alur_versi, DROP COLUMN mode_pr, DROP COLUMN ongkir,
    DROP COLUMN rek_bank, DROP COLUMN rek_nomor, DROP COLUMN rek_nama;
DELETE FROM permissions WHERE nm_permission IN ('Po_Setting.View','Po_Setting.Manage');
DELETE FROM menus WHERE link='purchase_order/po_setting';
