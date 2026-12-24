-- Jalur PO alur versi 2 (specs/docs/po). Jalankan sekali di db_sendigs_ss setelah metode_pembelian/migrations/003.
-- Rollback: 003_rollback_po_alur_v2.sql. PO yang sudah ada tetap alur_versi = 1 (jurnal lama).
ALTER TABLE tr_purchase_order
    ADD COLUMN alur_versi TINYINT NOT NULL DEFAULT 1 COMMENT '1 alur lama, 2 alur baru',
    ADD COLUMN mode_pr VARCHAR(8) NULL COMMENT 'penuh, partial',
    ADD COLUMN ongkir DECIMAL(20,2) NOT NULL DEFAULT 0,
    ADD COLUMN rek_bank VARCHAR(50) NULL,
    ADD COLUMN rek_nomor VARCHAR(50) NULL,
    ADD COLUMN rek_nama VARCHAR(255) NULL;

ALTER TABLE tr_invoice_po
    ADD COLUMN jenis VARCHAR(5) NULL COMMENT 'dp, umum (alur versi 2)',
    ADD COLUMN id_incoming INT NULL COMMENT 'tr_po_incoming.id untuk jenis umum',
    ADD UNIQUE KEY uq_invoice_po_incoming (id_incoming);

CREATE TABLE IF NOT EXISTS tr_po_lampiran (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    no_po VARCHAR(100) NOT NULL,
    path VARCHAR(255) NOT NULL,
    nama VARCHAR(255) NOT NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY ix_po_lampiran (no_po)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_po_email (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    no_po VARCHAR(100) NOT NULL,
    tujuan VARCHAR(500) NOT NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY ix_po_email (no_po)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_po_incoming (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    no_incoming VARCHAR(100) NOT NULL,
    tanggal DATE NOT NULL,
    kode_supplier VARCHAR(50) NOT NULL,
    pic VARCHAR(150) NOT NULL,
    dokumen_path VARCHAR(255) NULL,
    dokumen_nama VARCHAR(255) NULL,
    catatan TEXT NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    request_token VARCHAR(64) NOT NULL,
    UNIQUE KEY uq_po_incoming_no (no_incoming),
    UNIQUE KEY uq_po_incoming_token (request_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_po_incoming_po (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_incoming INT NOT NULL,
    no_po VARCHAR(100) NOT NULL,
    mode VARCHAR(8) NOT NULL COMMENT 'penuh, partial',
    ke SMALLINT NOT NULL COMMENT 'penerimaan ke- untuk PO ini',
    nilai DECIMAL(20,2) NOT NULL COMMENT 'nilai diterima (DPP)',
    potong_dp DECIMAL(20,2) NOT NULL DEFAULT 0 COMMENT 'hanya PO DP 100%',
    coa_debit VARCHAR(30) NOT NULL,
    KEY ix_po_incoming_po (id_incoming),
    KEY ix_po_incoming_po_no (no_po)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_po_incoming_item (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_incoming_po INT NOT NULL,
    id_dt_po INT NOT NULL COMMENT 'dt_trans_po.id',
    qty DECIMAL(20,4) NOT NULL,
    nilai DECIMAL(20,2) NOT NULL,
    KEY ix_po_incoming_item (id_incoming_po),
    KEY ix_po_incoming_item_po (id_dt_po)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tr_po_invoice_detail (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_invoice VARCHAR(100) NOT NULL COMMENT 'tr_invoice_po.id',
    no_po VARCHAR(100) NOT NULL,
    nilai DECIMAL(20,2) NOT NULL COMMENT 'DPP sebelum potong DP',
    mode_potong VARCHAR(12) NULL COMMENT 'proporsional, full',
    potong_dp DECIMAL(20,2) NOT NULL DEFAULT 0,
    ppn DECIMAL(20,2) NOT NULL DEFAULT 0,
    total DECIMAL(20,2) NOT NULL,
    KEY ix_po_invoice_detail (id_invoice),
    KEY ix_po_invoice_detail_po (no_po)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- COA debit Incoming per jenis PR (diisi Accounting lewat halaman setting; Stok mengikuti sistem sekarang).
CREATE TABLE IF NOT EXISTS tr_po_coa_setting (
    jenis_pr VARCHAR(12) NOT NULL PRIMARY KEY COMMENT 'stok, departemen, asset',
    coa VARCHAR(30) NOT NULL DEFAULT '',
    updated_by VARCHAR(100) NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO tr_po_coa_setting (jenis_pr, coa) VALUES ('stok', '1104-01-01'), ('departemen', ''), ('asset', '');

-- Group TOP DP (75) dipakai kode Receive Invoice; tambahkan bila master belum punya.
INSERT INTO list_help (id, group_by, name, data1, data2, sts, urut)
SELECT 75, 'top', 'Down Payment', 'down payment', NULL, 'Y', 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM list_help WHERE id = 75);

-- Menu Setting COA PO (grup Purchase). Hak akses user diatur lewat menu Users.
INSERT INTO menus (title,link,icon,target,group_menu,parent_id,permission_id,status,`order`,created_on,pusat)
SELECT 'Setting COA PO','purchase_order/po_setting','fa fa-angle-right','sametab',1,161,0,1,9,NOW(),0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM menus WHERE link='purchase_order/po_setting');
SET @s = (SELECT id FROM menus WHERE link='purchase_order/po_setting' ORDER BY id LIMIT 1);
INSERT INTO permissions (nm_permission,ket,id_menu,nm_menu,created_on,created_by)
SELECT v.nm, v.ket, @s, 'Setting COA PO', NOW(), '7' FROM (
    SELECT 'Po_Setting.View' nm, 'View' ket UNION ALL SELECT 'Po_Setting.Manage', 'Manage'
) v WHERE NOT EXISTS (SELECT 1 FROM permissions p WHERE p.nm_permission = v.nm);
UPDATE menus SET permission_id=(SELECT MIN(id_permission) FROM permissions WHERE nm_permission='Po_Setting.View') WHERE id=@s;
