-- =====================================================================
-- DRY-RUN (READ-ONLY, hanya SELECT): nomor PR tertinggal di detail PR yang ditolak
-- Target DB : db_sendigs_ss
-- Kasus     : DPM-2026-00157 (PRN26120020) tercetak 11 baris, seharusnya 1.
-- Sebab     : reject management menulis no_pr ke detail, lalu nomor itu dipakai PR berikutnya.
-- Lanjut ke 002_fix hanya bila query 1 = 20 baris dan query 2 = 0.
-- =====================================================================

-- 1. Baris target (harus 20 baris dengan id yang sama seperti di 002_fix)
SELECT d.id, d.no_pengajuan, d.no_pr, d.sts_app, h.rejected, h.no_pr AS no_pr_header, d.nm_barang, d.qty * d.harga AS subtotal
FROM rutin_non_planning_detail d
LEFT JOIN rutin_non_planning_header h ON h.no_pengajuan = d.no_pengajuan
WHERE d.no_pr <> '' AND NOT (d.no_pr <=> h.no_pr)
ORDER BY d.id;

-- 2. Target yang sudah dipakai kasbon atau PO (harus 0)
SELECT
  (SELECT COUNT(*) FROM tr_pr_detail_kasbon k WHERE k.tipe_pr = 'pr departemen'
     AND k.id_detail IN (113,153,154,155,297,414,531,571,589,590,775,807,808,809,810,811,812,813,814,815)) AS kasbon,
  (SELECT COUNT(*) FROM dt_trans_po p WHERE p.tipe = 'pr depart'
     AND p.idpr IN (113,153,154,155,297,414,531,571,589,590,775,807,808,809,810,811,812,813,814,815)) AS po;

-- 3. Total per nomor PR: sekarang vs setelah fix
SELECT d.no_pr,
       COUNT(*) AS baris_sekarang,
       SUM(d.qty * d.harga) AS total_sekarang,
       SUM(d.no_pr <=> h.no_pr) AS baris_setelah,
       SUM(IF(d.no_pr <=> h.no_pr, d.qty * d.harga, 0)) AS total_setelah
FROM rutin_non_planning_detail d
LEFT JOIN rutin_non_planning_header h ON h.no_pengajuan = d.no_pengajuan
WHERE d.no_pr IN ('PRN25090002','PRN25090011','PRN25120009','PRN26040002','PRN26060007','PRN26080006','PRN26100020','PRN26120020')
GROUP BY d.no_pr
ORDER BY d.no_pr;
