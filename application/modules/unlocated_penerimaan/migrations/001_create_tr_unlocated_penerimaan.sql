-- Unlocated Penerimaan: record nomor UNL (AP-R-35, AP-R-41).
-- Jalankan sekali di DBERP (db_sendigs_ss) dengan klien yang berhenti saat error, tanpa --force.
-- Satu baris per split Unlocated yang sudah diproses. Baris tetap ada setelah split dipindahkan ke
-- Penerimaan Piutang (jenis 2 -> 1/8) supaya Daftar UNL dan jurnal penerimaan bisa menelusuri asalnya.

CREATE TABLE IF NOT EXISTS tr_unlocated_penerimaan (
    id INT NOT NULL AUTO_INCREMENT,
    no_unlocated VARCHAR(20) NOT NULL,
    id_alokasi_split INT NOT NULL,
    id_alokasi_detail VARCHAR(50) NOT NULL,
    id_company VARCHAR(10) NOT NULL,
    nm_company VARCHAR(255) NOT NULL,
    tgl_jurnal DATE NOT NULL,
    nominal DECIMAL(15,2) NOT NULL,
    keterangan TEXT NULL,
    coa_bank VARCHAR(20) NOT NULL,
    coa_unlocated VARCHAR(20) NOT NULL,
    status ENUM('processed','moved') NOT NULL DEFAULT 'processed',
    moved_to_jenis TINYINT NULL,
    moved_by VARCHAR(50) NULL,
    moved_date DATETIME NULL,
    created_by VARCHAR(50) NOT NULL,
    created_date DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_unlocated_no (no_unlocated),
    UNIQUE KEY uq_unlocated_split (id_alokasi_split),
    KEY idx_unlocated_detail (id_alokasi_detail),
    KEY idx_unlocated_status (status, id_company)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
