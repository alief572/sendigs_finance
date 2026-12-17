-- Jalankan di database ERP (db_sendigs_ss). Aman diulang. Rollback: 002_rollback_penghapusan_piutang.sql
CREATE TABLE IF NOT EXISTS tr_penghapusan_piutang (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    no_doc VARCHAR(40) NOT NULL,
    tgl_pengajuan DATE NOT NULL,
    id_company VARCHAR(10) NOT NULL COMMENT 'pemilik buku GL: 7 STM, 4 VUCA, 3 Sustain',
    id_customer VARCHAR(100) NOT NULL,
    nm_customer VARCHAR(255) NOT NULL,
    coa_biaya VARCHAR(20) NOT NULL,
    nm_coa_biaya VARCHAR(255) NOT NULL,
    keterangan TEXT NULL,
    total DECIMAL(20,2) NOT NULL,
    status VARCHAR(10) NOT NULL DEFAULT 'PENDING' COMMENT 'PENDING, REVISI, APPROVED',
    revision_note TEXT NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_by VARCHAR(100) NULL,
    updated_at DATETIME NULL,
    approved_by VARCHAR(100) NULL,
    approved_at DATETIME NULL,
    no_jurnal VARCHAR(40) NULL,
    request_token VARCHAR(64) NOT NULL,
    payload_hash CHAR(64) NOT NULL,
    UNIQUE KEY uq_pp_nodoc (no_doc),
    UNIQUE KEY uq_pp_token (request_token),
    KEY ix_pp_status (status, tgl_pengajuan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_penghapusan_piutang_detail (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_header INT NOT NULL,
    id_invoice VARCHAR(100) NOT NULL,
    no_invoice VARCHAR(100) NOT NULL,
    tgl_invoice DATE NULL,
    nilai_invoice DECIMAL(20,2) NOT NULL,
    saldo_before DECIMAL(20,2) NOT NULL,
    UNIQUE KEY uq_ppd (id_header, id_invoice),
    KEY ix_ppd_invoice (id_invoice)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_penghapusan_piutang_file (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_header INT NOT NULL,
    path VARCHAR(255) NOT NULL,
    nama VARCHAR(255) NOT NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY ix_ppf (id_header)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_penghapusan_piutang_log (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_header INT NOT NULL,
    aksi VARCHAR(30) NOT NULL,
    catatan TEXT NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY ix_ppl (id_header)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Menu: Finance (447) dan Approval (295).
INSERT INTO menus (title,link,icon,target,group_menu,parent_id,permission_id,status,`order`,created_on,pusat)
SELECT 'Penghapusan Piutang','penghapusan_piutang','fa fa-eraser','sametab',1,447,0,1,21,NOW(),0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM menus WHERE link='penghapusan_piutang');

INSERT INTO menus (title,link,icon,target,group_menu,parent_id,permission_id,status,`order`,created_on,pusat)
SELECT 'Approval Penghapusan Piutang','penghapusan_piutang/approval','fa fa-check-square-o','sametab',1,295,0,1,14,NOW(),0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM menus WHERE link='penghapusan_piutang/approval');

SET @pp = (SELECT id FROM menus WHERE link='penghapusan_piutang' ORDER BY id LIMIT 1);
SET @apv = (SELECT id FROM menus WHERE link='penghapusan_piutang/approval' ORDER BY id LIMIT 1);

INSERT INTO permissions (nm_permission,ket,id_menu,nm_menu,created_on,created_by)
SELECT v.nm, v.ket, v.id_menu, v.nm_menu, NOW(), '7' FROM (
    SELECT 'Penghapusan_Piutang.View' nm, 'View' ket, @pp id_menu, 'Penghapusan Piutang' nm_menu
    UNION ALL SELECT 'Penghapusan_Piutang.Add', 'Add', @pp, 'Penghapusan Piutang'
    UNION ALL SELECT 'Penghapusan_Piutang.Manage', 'Manage', @pp, 'Penghapusan Piutang'
    UNION ALL SELECT 'Approval_Penghapusan_Piutang.View', 'View', @apv, 'Approval Penghapusan Piutang'
    UNION ALL SELECT 'Approval_Penghapusan_Piutang.Manage', 'Manage', @apv, 'Approval Penghapusan Piutang'
) v WHERE NOT EXISTS (SELECT 1 FROM permissions p WHERE p.nm_permission = v.nm);

UPDATE menus SET permission_id=(SELECT MIN(id_permission) FROM permissions WHERE nm_permission='Penghapusan_Piutang.View') WHERE id=@pp;
UPDATE menus SET permission_id=(SELECT MIN(id_permission) FROM permissions WHERE nm_permission='Approval_Penghapusan_Piutang.View') WHERE id=@apv;
-- Hak akses user diatur lewat menu Users (grup admin sudah otomatis punya).
