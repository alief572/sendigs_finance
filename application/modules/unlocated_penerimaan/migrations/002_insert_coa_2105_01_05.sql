-- =============================================================================
-- Migration: COA 2105-01-05 "Penerimaan Belum Teridentifikasi" di coa_master
-- Description: Akun ini dibaca Unlocated_journal::account() dari
--              config/piutang.php (coa_penerimaan_belum_teridentifikasi) dan
--              harus ada TEPAT SATU baris per accounting company. Di DB dev
--              remote akun belum ada; migration ini menambahkannya.
-- Target (jalankan sebagai satu file, nama DB eksplisit):
--   db_sendigs_gl_ss_dev, db_sendigs_ss_stm_dev,
--   db_sendigs_ss_sustain_dev, db_sendigs_ss_vuca_dev
-- Aman dijalankan ulang: baris hanya dibuat bila no_perkiraan belum ada.
-- Catatan desain:
--   * coa_master MyISAM (tanpa transaksi); guard NOT EXISTS memakai no_perkiraan
--     saja, bukan unique key penuh (no_perkiraan,kdcab,bln,thn,level), agar tidak
--     pernah terbentuk baris kedua yang membuat validasi "ambigu".
--   * id tidak diisi (AUTO_INCREMENT); id lokal 643 tidak dipakai di remote.
--   * kdcab/bln/thn/tmp/tipe/level/grup/faktor disalin dari akun saudara
--     2105-01-04 di DB yang sama; kolom mata_uang (GL) / kode_bank (lainnya)
--     dibiarkan NULL. Daftar kolom eksplisit karena skema GL berbeda.
--   * Bila 2105-01-04 tidak ada di suatu DB, tidak ada baris yang dibuat
--     (0 row affected) dan harus diperiksa manual.
-- Rollback: DELETE FROM <db>.coa_master WHERE no_perkiraan = '2105-01-05';
-- =============================================================================

INSERT INTO `db_sendigs_gl_ss_dev`.`coa_master`
    (`no_perkiraan`, `nama`, `kdcab`, `saldoawal`, `bln`, `thn`, `debet`, `kredit`, `tmp`, `tipe`, `level`, `grup`, `faktor`)
SELECT '2105-01-05', 'Penerimaan Belum Teridentifikasi', s.`kdcab`, 0, s.`bln`, s.`thn`, 0, 0, s.`tmp`, s.`tipe`, s.`level`, s.`grup`, s.`faktor`
FROM `db_sendigs_gl_ss_dev`.`coa_master` s
WHERE s.`no_perkiraan` = '2105-01-04'
  AND NOT EXISTS (SELECT 1 FROM `db_sendigs_gl_ss_dev`.`coa_master` x WHERE x.`no_perkiraan` = '2105-01-05')
LIMIT 1;

INSERT INTO `db_sendigs_ss_stm_dev`.`coa_master`
    (`no_perkiraan`, `nama`, `kdcab`, `saldoawal`, `bln`, `thn`, `debet`, `kredit`, `tmp`, `tipe`, `level`, `grup`, `faktor`)
SELECT '2105-01-05', 'Penerimaan Belum Teridentifikasi', s.`kdcab`, 0, s.`bln`, s.`thn`, 0, 0, s.`tmp`, s.`tipe`, s.`level`, s.`grup`, s.`faktor`
FROM `db_sendigs_ss_stm_dev`.`coa_master` s
WHERE s.`no_perkiraan` = '2105-01-04'
  AND NOT EXISTS (SELECT 1 FROM `db_sendigs_ss_stm_dev`.`coa_master` x WHERE x.`no_perkiraan` = '2105-01-05')
LIMIT 1;

INSERT INTO `db_sendigs_ss_sustain_dev`.`coa_master`
    (`no_perkiraan`, `nama`, `kdcab`, `saldoawal`, `bln`, `thn`, `debet`, `kredit`, `tmp`, `tipe`, `level`, `grup`, `faktor`)
SELECT '2105-01-05', 'Penerimaan Belum Teridentifikasi', s.`kdcab`, 0, s.`bln`, s.`thn`, 0, 0, s.`tmp`, s.`tipe`, s.`level`, s.`grup`, s.`faktor`
FROM `db_sendigs_ss_sustain_dev`.`coa_master` s
WHERE s.`no_perkiraan` = '2105-01-04'
  AND NOT EXISTS (SELECT 1 FROM `db_sendigs_ss_sustain_dev`.`coa_master` x WHERE x.`no_perkiraan` = '2105-01-05')
LIMIT 1;

INSERT INTO `db_sendigs_ss_vuca_dev`.`coa_master`
    (`no_perkiraan`, `nama`, `kdcab`, `saldoawal`, `bln`, `thn`, `debet`, `kredit`, `tmp`, `tipe`, `level`, `grup`, `faktor`)
SELECT '2105-01-05', 'Penerimaan Belum Teridentifikasi', s.`kdcab`, 0, s.`bln`, s.`thn`, 0, 0, s.`tmp`, s.`tipe`, s.`level`, s.`grup`, s.`faktor`
FROM `db_sendigs_ss_vuca_dev`.`coa_master` s
WHERE s.`no_perkiraan` = '2105-01-04'
  AND NOT EXISTS (SELECT 1 FROM `db_sendigs_ss_vuca_dev`.`coa_master` x WHERE x.`no_perkiraan` = '2105-01-05')
LIMIT 1;
