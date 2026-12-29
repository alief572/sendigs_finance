-- =====================================================================
-- FIX: kosongkan no_pr pada 20 baris detail milik 12 PR yang ditolak
-- Target DB : db_sendigs_ss
-- Dasar     : hasil dry-run 001 (2026-12-29)
-- Prasyarat : perbaikan Non_rutin.php sudah terpasang di server, agar reject baru tidak menambah baris.
-- Guard     : semua atau tidak sama sekali. Bila yang cocok bukan tepat 20 baris, tidak ada yang berubah.
-- Rollback  : 002_rollback_fix_no_pr_detail_reject.sql
-- =====================================================================

START TRANSACTION;

UPDATE rutin_non_planning_detail d
JOIN (
  SELECT x.id, COUNT(*) OVER () AS jumlah
  FROM rutin_non_planning_detail x
  JOIN rutin_non_planning_header h ON h.no_pengajuan = x.no_pengajuan
  WHERE x.id IN (113,153,154,155,297,414,531,571,589,590,775,807,808,809,810,811,812,813,814,815)
    AND x.no_pr <> '' AND x.sts_app = 'D'
    AND h.rejected = 1 AND COALESCE(h.no_pr, '') = ''
) t ON t.id = d.id AND t.jumlah = 20
SET d.no_pr = '';
SELECT ROW_COUNT() AS detail_updated; -- harus 20; bila 0, jalankan ulang dry-run 001

-- Harus 1 baris dengan total 10625000
SELECT COUNT(*) AS baris, SUM(qty * harga) AS total
FROM rutin_non_planning_detail WHERE no_pr = 'PRN26120020';

COMMIT;
