-- Rollback fix_coa_pr_stok_bk_1226_0027.sql. Hanya berlaku selama stspos accounting masih 0.
UPDATE db_sendigs_ss.tr_jurnal
SET coa = '1103-01-04',
    nm_coa = 'Piutang Karyawan Konsultan',
    keterangan = 'Piutang Karyawan Konsultan - DPM-2026-00139'
WHERE id = 12982
  AND no_transaksi = 'BK--1226-0027'
  AND coa = '6201-01-03';

UPDATE db_sendigs_ss_stm.jurnal
SET no_perkiraan = '1103-01-04',
    keterangan = 'Piutang Karyawan Konsultan - DPM-2026-00139'
WHERE id = 3750
  AND nomor = '101BK2600048'
  AND no_perkiraan = '6201-01-03'
  AND stspos = '0';
