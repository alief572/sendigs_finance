-- Jalankan di database ERP (db_sendigs_ss). Lewati ALTER bila kolom sudah ada. Rollback: 002_rollback_master_supplier.sql
ALTER TABLE new_supplier
    ADD COLUMN jenis VARCHAR(10) NOT NULL DEFAULT 'vendor' COMMENT 'vendor, ecom',
    ADD COLUMN pkp TINYINT NULL COMMENT '1 PKP, 0 Non-PKP, NULL belum diisi',
    ADD COLUMN aktif TINYINT NOT NULL DEFAULT 1,
    ADD UNIQUE KEY uq_new_supplier_kode (kode_supplier);

CREATE TABLE IF NOT EXISTS supplier_rekening (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_supplier INT NOT NULL,
    bank VARCHAR(50) NOT NULL DEFAULT '',
    nomor VARCHAR(50) NOT NULL,
    atas_nama VARCHAR(255) NOT NULL DEFAULT '',
    utama TINYINT NOT NULL DEFAULT 0,
    KEY ix_supplier_rekening (id_supplier)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS supplier_penilaian (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_supplier INT NOT NULL,
    skor TINYINT NOT NULL,
    catatan TEXT NOT NULL,
    no_po VARCHAR(100) NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY ix_supplier_penilaian (id_supplier)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rekening lama (teks bebas) disalin apa adanya sebagai rekening utama; Bank dilengkapi saat supplier diedit.
INSERT INTO supplier_rekening (id_supplier, bank, nomor, atas_nama, utama)
SELECT s.id, '', TRIM(s.bank_account), COALESCE(s.nama, ''), 1 FROM new_supplier s
WHERE TRIM(COALESCE(s.bank_account, '')) <> '' AND NOT EXISTS (SELECT 1 FROM supplier_rekening r WHERE r.id_supplier = s.id);
