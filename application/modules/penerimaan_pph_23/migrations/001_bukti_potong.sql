-- Run in the ERP database. Rollback: 002_rollback_bukti_potong.sql.
-- Bukti Potong PPh tahap 1. Aditif dan idempoten.
CREATE TABLE IF NOT EXISTS `tr_pph_bukti_potong` (
  `id` int NOT NULL AUTO_INCREMENT,
  `no_record` varchar(30) NOT NULL COMMENT 'BPT/yyyy/mm/nnnn',
  `id_detail_penerimaan` int NOT NULL,
  `id_inv` varchar(100) DEFAULT NULL,
  `id_customer` varchar(100) DEFAULT NULL,
  `no_bukti_potong` varchar(60) NOT NULL,
  `tanggal` date NOT NULL,
  `npwp` varchar(60) DEFAULT NULL,
  `nilai_pph` decimal(20,2) NOT NULL,
  `file` varchar(255) NOT NULL,
  `created_by` varchar(100) DEFAULT NULL,
  `created_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bupot_record` (`no_record`),
  UNIQUE KEY `uq_bupot_detail` (`id_detail_penerimaan`),
  KEY `ix_bupot_nomor` (`no_bukti_potong`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tr_pph_tindak` (
  `id` int NOT NULL AUTO_INCREMENT,
  `id_detail_penerimaan` int NOT NULL,
  `status` varchar(20) NOT NULL COMMENT 'closed (tahap 2: refund_*)',
  `alasan` varchar(500) NOT NULL,
  `created_by` varchar(100) DEFAULT NULL,
  `created_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tindak_detail` (`id_detail_penerimaan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Menu lama dipakai ulang (link dan permission tetap).
UPDATE `menus` SET `title` = 'Bukti Potong PPh' WHERE `link` = 'penerimaan_pph_23';
