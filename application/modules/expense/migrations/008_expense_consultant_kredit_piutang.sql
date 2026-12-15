-- Isi sisi kredit Piutang (1103-01-14) pada jurnal "Expense Report Consultant" kelebihan kasbon yang BELUM POSTING.
-- Sebab: approval consultant_new menyimpan baris piutang sebagai 1103-01-04 dengan debit 0 dan kredit 0 (sudah diperbaiki di kode).
-- Idempoten: dijalankan ulang tidak mengubah apa pun. Jurnal yang sudah posting tidak disentuh.
-- Jalankan di schema utama (yang berisi tr_jurnal), dalam SATU sesi. Ganti db_consultant_new bila nama database Consultant berbeda.
-- Baca hasil bagian A dulu sebelum menjalankan bagian B. Syarat: tabel tr_jurnal_postings ada (migrasi jurnal_all 003).

-- ===== A. PRA-CEK (hanya baca) =====
-- Target hanya baris yang kreditnya bisa dipastikan: total debit kelompok sama dengan total kasbon di laporan Consultant.
DROP TEMPORARY TABLE IF EXISTS tmp_er_piutang_target;
CREATE TEMPORARY TABLE tmp_er_piutang_target (id INT PRIMARY KEY) AS
SELECT j.id, h.total_kasbon, h.id_header
FROM tr_jurnal j
JOIN db_consultant_new.kons_tr_expense_report_project_header h
  ON CONVERT(h.id USING utf8mb4) = CONVERT(j.no_transaksi USING utf8mb4)
JOIN (SELECT no_transaksi, id_company, SUM(debit) AS debit, SUM(kredit) AS kredit,
             SUM(CASE WHEN coa = '1103-01-04' AND debit = 0 AND kredit = 0 THEN 1 ELSE 0 END) AS baris_kosong
      FROM tr_jurnal WHERE jenis_transaksi = 'Expense Report Consultant'
      GROUP BY no_transaksi, id_company) g
  ON g.no_transaksi = j.no_transaksi AND g.id_company <=> j.id_company
WHERE j.jenis_transaksi = 'Expense Report Consultant'
  AND j.coa = '1103-01-04' AND j.debit = 0 AND j.kredit = 0
  AND g.baris_kosong = 1 AND g.kredit = 0 AND g.debit = h.total_kasbon AND h.total_kasbon > 0
  AND (j.sts IS NULL OR j.sts IN ('', '0')) AND j.tgl_posting IS NULL
  AND NOT EXISTS (SELECT 1 FROM tr_jurnal x
                  WHERE x.no_transaksi = j.no_transaksi AND x.jenis_transaksi = j.jenis_transaksi
                    AND x.id_company <=> j.id_company AND (x.sts = '1' OR x.tgl_posting IS NOT NULL))
  AND NOT EXISTS (SELECT 1 FROM tr_jurnal_postings p
                  WHERE p.no_transaksi = j.no_transaksi AND p.jenis_transaksi = j.jenis_transaksi);

-- A1. Baris yang AKAN diubah (ER-2026-00030 harus muncul dengan kredit_baru 6780000):
SELECT j.id, j.no_transaksi, j.id_company, j.coa, j.kredit, t.total_kasbon AS kredit_baru
FROM tr_jurnal j JOIN tmp_er_piutang_target t ON t.id = j.id ORDER BY j.no_transaksi;

-- A2. Jurnal belum posting yang tidak seimbang dan TIDAK tercakup A1 (periksa manual, jangan diabaikan):
SELECT j.no_transaksi, j.id_company, SUM(j.debit) AS debit, SUM(j.kredit) AS kredit
FROM tr_jurnal j
WHERE j.jenis_transaksi = 'Expense Report Consultant' AND (j.sts IS NULL OR j.sts IN ('', '0'))
  AND j.no_transaksi NOT IN (SELECT x.no_transaksi FROM tr_jurnal x JOIN tmp_er_piutang_target t ON t.id = x.id)
GROUP BY j.no_transaksi, j.id_company HAVING SUM(j.debit) <> SUM(j.kredit);

-- ===== B. APPLY =====
CREATE TABLE IF NOT EXISTS tr_jurnal_bak_er_piutang_20261207 LIKE tr_jurnal;

START TRANSACTION;
INSERT IGNORE INTO tr_jurnal_bak_er_piutang_20261207 SELECT j.* FROM tr_jurnal j JOIN tmp_er_piutang_target t ON t.id = j.id;
UPDATE tr_jurnal j JOIN tmp_er_piutang_target t ON t.id = j.id
SET j.coa = '1103-01-14',
    j.nm_coa = 'Piutang Lain-lain Konsultan',
    j.kredit = t.total_kasbon,
    j.keterangan = CONCAT('Piutang Lain-lain Konsultan - ', j.no_transaksi, ' - ', t.id_header);
COMMIT;

-- ===== C. VERIFIKASI =====
-- Debit harus sama dengan kredit untuk setiap transaksi yang diperbaiki.
SELECT no_transaksi, id_company, SUM(debit) AS debit, SUM(kredit) AS kredit
FROM tr_jurnal WHERE jenis_transaksi = 'Expense Report Consultant'
  AND no_transaksi IN (SELECT no_transaksi FROM tr_jurnal_bak_er_piutang_20261207)
GROUP BY no_transaksi, id_company;

-- Rollback (jika perlu, hanya selama belum diposting):
-- UPDATE tr_jurnal j JOIN tr_jurnal_bak_er_piutang_20261207 b ON b.id = j.id
-- SET j.coa = b.coa, j.nm_coa = b.nm_coa, j.kredit = b.kredit, j.keterangan = b.keterangan;
