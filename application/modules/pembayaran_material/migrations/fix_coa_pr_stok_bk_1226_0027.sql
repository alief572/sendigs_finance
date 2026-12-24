-- Koreksi COA jurnal BK--1226-0027 (DPM-2026-00139, PR Stok PR261200001), 24-12-2026.
-- Tiap UPDATE harus mengubah tepat 1 baris. Hanya berlaku selama stspos accounting masih 0.
UPDATE db_sendigs_ss.tr_jurnal
SET coa = '6201-01-03',
    nm_coa = 'Keperluan Kantor',
    keterangan = 'Materai Digital (Peruri) - DPM-2026-00139'
WHERE id = 12982
  AND no_transaksi = 'BK--1226-0027'
  AND coa = '1103-01-04';
SELECT ROW_COUNT() AS tr_jurnal_diubah;

UPDATE db_sendigs_ss_stm.jurnal
SET no_perkiraan = '6201-01-03',
    keterangan = 'Materai Digital (Peruri) - DPM-2026-00139'
WHERE id = 3750
  AND nomor = '101BK2600048'
  AND no_perkiraan = '1103-01-04'
  AND stspos = '0';
SELECT ROW_COUNT() AS jurnal_accounting_diubah;
