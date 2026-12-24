-- Sumber PO (specs/docs/rfq FR-RFQ-12/26). Jalankan sekali di db_sendigs_ss. Rollback: 004_rollback_po_sumber_rfq.sql
ALTER TABLE tr_purchase_order
    ADD COLUMN id_rfq INT NULL COMMENT 'tr_rfq.id sumber PO',
    ADD COLUMN alasan_tanpa_rfq TEXT NULL COMMENT 'alasan penunjukan langsung';
