-- RFQ to-be (specs/docs/rfq). Jalankan di database ERP (db_sendigs_ss). Aman diulang. Rollback: 002_rollback_tr_rfq.sql
-- Tabel lama tran_rfq_header / tran_rfq_detail tidak diubah.
CREATE TABLE IF NOT EXISTS tr_rfq (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    no_rfq VARCHAR(20) NOT NULL,
    tanggal DATE NOT NULL,
    jenis_pr VARCHAR(10) NOT NULL COMMENT 'stok, departemen, asset',
    keterangan TEXT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'penawaran' COMMENT 'penawaran, perbandingan, approval, ditolak, disetujui, po',
    closed_by VARCHAR(100) NULL,
    closed_at DATETIME NULL,
    alasan_pilih TEXT NULL,
    pic_rfq VARCHAR(255) NULL COMMENT 'PIC RFQ dan tabel perbandingan',
    diajukan_by VARCHAR(100) NULL,
    diajukan_at DATETIME NULL,
    diputus_by VARCHAR(100) NULL,
    diputus_at DATETIME NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_by VARCHAR(100) NULL,
    updated_at DATETIME NULL,
    request_token VARCHAR(64) NOT NULL,
    UNIQUE KEY uq_tr_rfq_no (no_rfq),
    UNIQUE KEY uq_tr_rfq_token (request_token),
    KEY ix_tr_rfq_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_rfq_item (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_rfq INT NOT NULL,
    id_pr_detail VARCHAR(40) NOT NULL COMMENT 'id baris detail PR sesuai jenis_pr; dipakai sebagai dt_trans_po.idpr',
    so_number VARCHAR(100) NOT NULL COMMENT 'kunci header PR yang dipakai Create PO',
    no_pr VARCHAR(100) NOT NULL,
    kode VARCHAR(100) NOT NULL DEFAULT '',
    nm_item VARCHAR(500) NOT NULL,
    dept VARCHAR(150) NOT NULL DEFAULT '',
    spec_diminta TEXT NULL,
    qty DECIMAL(20,4) NOT NULL,
    unit VARCHAR(50) NOT NULL DEFAULT '',
    harga_pr DECIMAL(20,2) NOT NULL DEFAULT 0,
    id_usul INT NULL COMMENT 'tr_rfq_supplier.id usulan Purchasing',
    id_menang INT NULL COMMENT 'tr_rfq_supplier.id pemenang final',
    KEY ix_tr_rfq_item_rfq (id_rfq),
    KEY ix_tr_rfq_item_pr (id_pr_detail, so_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_rfq_supplier (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_rfq INT NOT NULL,
    id_supplier INT NOT NULL COMMENT 'new_supplier.id',
    sub_no SMALLINT NOT NULL,
    status VARCHAR(10) NOT NULL DEFAULT 'menunggu' COMMENT 'menunggu, dicatat, tidak (tidak menawar)',
    alasan_tidak TEXT NULL,
    top_json TEXT NULL,
    lead_time VARCHAR(100) NULL,
    berlaku_sd DATE NULL,
    file_path VARCHAR(255) NULL,
    file_nama VARCHAR(255) NULL,
    ongkir DECIMAL(20,2) NOT NULL DEFAULT 0,
    link VARCHAR(1000) NULL,
    tgl_cek DATE NULL,
    catatan TEXT NULL,
    email_log TEXT NULL,
    dicatat_at DATETIME NULL,
    po_no VARCHAR(100) NULL COMMENT 'tr_purchase_order.no_po untuk supplier pemenang',
    KEY ix_tr_rfq_supplier_rfq (id_rfq),
    UNIQUE KEY uq_tr_rfq_supplier_sub (id_rfq, sub_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_rfq_harga (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_rfq_supplier INT NOT NULL,
    id_rfq_item INT NOT NULL,
    harga DECIMAL(20,2) NOT NULL,
    spec_ditawarkan TEXT NULL,
    UNIQUE KEY uq_tr_rfq_harga (id_rfq_supplier, id_rfq_item)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_rfq_approval_log (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_rfq INT NOT NULL,
    aksi VARCHAR(20) NOT NULL COMMENT 'tutup, buka, ajukan, setuju, ubah, tolak',
    alasan TEXT NULL,
    detail TEXT NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY ix_tr_rfq_log_rfq (id_rfq)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Menu di grup Purchase (parent 161). Hak akses user diatur lewat menu Users (grup admin otomatis).
INSERT INTO menus (title,link,icon,target,group_menu,parent_id,permission_id,status,`order`,created_on,pusat)
SELECT 'RFQ','metode_pembelian/rfq_penawaran','fa fa-angle-right','sametab',1,161,0,1,2,NOW(),0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM menus WHERE link='metode_pembelian/rfq_penawaran');

INSERT INTO menus (title,link,icon,target,group_menu,parent_id,permission_id,status,`order`,created_on,pusat)
SELECT 'Perbandingan Penawaran','metode_pembelian/rfq_banding','fa fa-angle-right','sametab',1,161,0,1,2,NOW(),0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM menus WHERE link='metode_pembelian/rfq_banding');

INSERT INTO menus (title,link,icon,target,group_menu,parent_id,permission_id,status,`order`,created_on,pusat)
SELECT 'Approval Pemilihan','metode_pembelian/rfq_approval','fa fa-angle-right','sametab',1,161,0,1,2,NOW(),0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM menus WHERE link='metode_pembelian/rfq_approval');

SET @r = (SELECT id FROM menus WHERE link='metode_pembelian/rfq_penawaran' ORDER BY id LIMIT 1);
SET @b = (SELECT id FROM menus WHERE link='metode_pembelian/rfq_banding' ORDER BY id LIMIT 1);
SET @a = (SELECT id FROM menus WHERE link='metode_pembelian/rfq_approval' ORDER BY id LIMIT 1);

INSERT INTO permissions (nm_permission,ket,id_menu,nm_menu,created_on,created_by)
SELECT v.nm, v.ket, v.id_menu, v.nm_menu, NOW(), '7' FROM (
    SELECT 'Rfq_Penawaran.View' nm, 'View' ket, @r id_menu, 'RFQ' nm_menu
    UNION ALL SELECT 'Rfq_Penawaran.Add', 'Add', @r, 'RFQ'
    UNION ALL SELECT 'Rfq_Penawaran.Manage', 'Manage', @r, 'RFQ'
    UNION ALL SELECT 'Rfq_Perbandingan.View', 'View', @b, 'Perbandingan Penawaran'
    UNION ALL SELECT 'Rfq_Perbandingan.Manage', 'Manage', @b, 'Perbandingan Penawaran'
    UNION ALL SELECT 'Rfq_Approval.View', 'View', @a, 'Approval Pemilihan'
    UNION ALL SELECT 'Rfq_Approval.Manage', 'Manage', @a, 'Approval Pemilihan'
) v WHERE NOT EXISTS (SELECT 1 FROM permissions p WHERE p.nm_permission = v.nm);

UPDATE menus SET permission_id=(SELECT MIN(id_permission) FROM permissions WHERE nm_permission='Rfq_Penawaran.View') WHERE id=@r;
UPDATE menus SET permission_id=(SELECT MIN(id_permission) FROM permissions WHERE nm_permission='Rfq_Perbandingan.View') WHERE id=@b;
UPDATE menus SET permission_id=(SELECT MIN(id_permission) FROM permissions WHERE nm_permission='Rfq_Approval.View') WHERE id=@a;
