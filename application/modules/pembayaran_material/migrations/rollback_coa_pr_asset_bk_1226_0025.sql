-- Rollback koreksi COA jurnal BK--1226-0025 (DPM-2026-00142, PR Asset PRA260005), 22-12-2026.
-- Hanya berlaku selama jurnal belum diposting.
UPDATE tr_jurnal
SET coa = '1103-01-04',
    nm_coa = 'Piutang Karyawan Konsultan',
    keterangan = 'Piutang Karyawan Konsultan - DPM-2026-00142'
WHERE id = 12969
  AND no_transaksi = 'BK--1226-0025'
  AND coa = '1304-01-01'
  AND COALESCE(sts, '') <> '1';
