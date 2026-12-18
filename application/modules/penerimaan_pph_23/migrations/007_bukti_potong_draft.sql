-- Run in the ERP database, setelah 001. Rollback: 008_rollback_bukti_potong_draft.sql.
-- Draft Input Bukti Potong: satu draft per detail penerimaan, semua isian boleh kosong. Aditif dan idempoten.
-- Draft dihapus otomatis saat bukti potong final disimpan (Proses). Tabel tr_pph_bukti_potong tidak diubah.
CREATE TABLE IF NOT EXISTS `tr_pph_bukti_potong_draft` (
  `id` int NOT NULL AUTO_INCREMENT,
  `id_detail_penerimaan` int NOT NULL,
  `no_bukti_potong` varchar(60) DEFAULT NULL,
  `tanggal` date DEFAULT NULL,
  `npwp` varchar(60) DEFAULT NULL,
  `nilai` varchar(32) DEFAULT NULL COMMENT 'apa adanya; belum tentu valid',
  `files` text COMMENT 'array JSON nama file di uploads/pph_bukti_potong/',
  `updated_by` varchar(100) DEFAULT NULL,
  `updated_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bupot_draft_detail` (`id_detail_penerimaan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
