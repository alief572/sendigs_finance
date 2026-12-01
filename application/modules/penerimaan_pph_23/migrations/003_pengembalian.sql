-- Run in the ERP database, setelah 001. Rollback: 004_rollback_pengembalian.sql.
-- Pengembalian PPh ke client lewat Request Payment (tahap 2). Aditif dan idempoten.
CREATE TABLE IF NOT EXISTS `tr_pph_pengembalian` (
  `id` int NOT NULL AUTO_INCREMENT,
  -- latin1 mengikuti request_payment.no_doc dan payment_approve.no_doc
  `no_dokumen` varchar(30) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL COMMENT 'KPPH/yyyy/mm/nnnn',
  `id_detail_penerimaan` int NOT NULL,
  `id_inv` varchar(100) DEFAULT NULL,
  `id_customer` varchar(100) DEFAULT NULL,
  `nm_customer` varchar(255) DEFAULT NULL,
  `nominal` decimal(20,2) NOT NULL,
  `coa_pph` varchar(20) NOT NULL,
  `id_company` varchar(20) NOT NULL,
  `nm_company` varchar(100) NOT NULL,
  `bank` varchar(100) NOT NULL,
  `no_rekening` varchar(50) NOT NULL,
  `nama_rekening` varchar(150) NOT NULL,
  `surat` varchar(255) NOT NULL,
  `keterangan` varchar(150) NOT NULL,
  `tanggal_request` date NOT NULL,
  `created_by` varchar(100) DEFAULT NULL,
  `created_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kpph_dokumen` (`no_dokumen`),
  UNIQUE KEY `uq_kpph_detail` (`id_detail_penerimaan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
