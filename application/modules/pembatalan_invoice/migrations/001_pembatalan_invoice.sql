-- Jalankan di database ERP (db_sendigs_ss). Aman diulang (kecuali ALTER: lewati bila kolom sudah ada).
-- Rollback: 002_rollback_pembatalan_invoice.sql
CREATE TABLE IF NOT EXISTS tr_pembatalan_invoice (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    no_doc VARCHAR(20) NOT NULL,
    tgl_pengajuan DATE NOT NULL,
    non_kons VARCHAR(1) NOT NULL DEFAULT '0',
    id_invoice VARCHAR(100) NOT NULL,
    no_invoice VARCHAR(100) NOT NULL,
    id_company VARCHAR(10) NOT NULL,
    nm_company VARCHAR(255) NOT NULL,
    id_customer VARCHAR(100) NOT NULL,
    nm_customer VARCHAR(255) NOT NULL,
    tax_treatment VARCHAR(8) NOT NULL DEFAULT '',
    nilai_dpp DECIMAL(20,2) NOT NULL,
    nilai_ppn DECIMAL(20,2) NOT NULL,
    nilai_piutang DECIMAL(20,2) NOT NULL,
    alasan TEXT NOT NULL,
    pindah_bulan CHAR(7) NULL,
    tgl_jurnal_retur DATE NOT NULL,
    status VARCHAR(10) NOT NULL DEFAULT 'PENDING' COMMENT 'PENDING, REJECTED, APPROVED',
    reject_note TEXT NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_by VARCHAR(100) NULL,
    updated_at DATETIME NULL,
    approved_by VARCHAR(100) NULL,
    approved_at DATETIME NULL,
    no_jurnal VARCHAR(40) NULL,
    tgl_plan_tagih_lama DATE NULL,
    penawaran_dibuka TINYINT NOT NULL DEFAULT 0,
    request_token VARCHAR(64) NOT NULL,
    payload_hash CHAR(64) NOT NULL,
    UNIQUE KEY uq_pb_nodoc (no_doc),
    UNIQUE KEY uq_pb_token (request_token),
    KEY ix_pb_status (status, tgl_pengajuan),
    KEY ix_pb_invoice (id_invoice)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_pembatalan_invoice_file (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_header INT NOT NULL,
    jenis VARCHAR(20) NOT NULL COMMENT 'BUKTI_KOMUNIKASI, FAKTUR_PEMBATALAN',
    path VARCHAR(255) NOT NULL,
    nama VARCHAR(255) NOT NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY ix_pbf (id_header)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_pembatalan_invoice_log (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_header INT NOT NULL,
    aksi VARCHAR(30) NOT NULL,
    catatan TEXT NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY ix_pbl (id_header)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tr_invoicing
    ADD COLUMN sts_batal TINYINT NOT NULL DEFAULT 0,
    ADD COLUMN id_pembatalan INT NULL;

-- Menu: Finance (447) dan Approval (295).
INSERT INTO menus (title,link,icon,target,group_menu,parent_id,permission_id,status,`order`,created_on,pusat)
SELECT 'Pembatalan Invoice','pembatalan_invoice','fa fa-ban','sametab',1,447,0,1,4,NOW(),0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM menus WHERE link='pembatalan_invoice');

INSERT INTO menus (title,link,icon,target,group_menu,parent_id,permission_id,status,`order`,created_on,pusat)
SELECT 'Approval Pembatalan Invoice','pembatalan_invoice/approval','fa fa-check-square-o','sametab',1,295,0,1,15,NOW(),0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM menus WHERE link='pembatalan_invoice/approval');

SET @pb = (SELECT id FROM menus WHERE link='pembatalan_invoice' ORDER BY id LIMIT 1);
SET @apv = (SELECT id FROM menus WHERE link='pembatalan_invoice/approval' ORDER BY id LIMIT 1);

INSERT INTO permissions (nm_permission,ket,id_menu,nm_menu,created_on,created_by)
SELECT v.nm, v.ket, v.id_menu, v.nm_menu, NOW(), '7' FROM (
    SELECT 'Pembatalan_Invoice.View' nm, 'View' ket, @pb id_menu, 'Pembatalan Invoice' nm_menu
    UNION ALL SELECT 'Pembatalan_Invoice.Add', 'Add', @pb, 'Pembatalan Invoice'
    UNION ALL SELECT 'Pembatalan_Invoice.Manage', 'Manage', @pb, 'Pembatalan Invoice'
    UNION ALL SELECT 'Approval_Pembatalan_Invoice.View', 'View', @apv, 'Approval Pembatalan Invoice'
    UNION ALL SELECT 'Approval_Pembatalan_Invoice.Manage', 'Manage', @apv, 'Approval Pembatalan Invoice'
) v WHERE NOT EXISTS (SELECT 1 FROM permissions p WHERE p.nm_permission = v.nm);

UPDATE menus SET permission_id=(SELECT MIN(id_permission) FROM permissions WHERE nm_permission='Pembatalan_Invoice.View') WHERE id=@pb;
UPDATE menus SET permission_id=(SELECT MIN(id_permission) FROM permissions WHERE nm_permission='Approval_Pembatalan_Invoice.View') WHERE id=@apv;
