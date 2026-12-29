-- Rollback 002: kembalikan no_pr lama. Hanya menyentuh baris yang masih kosong dan masih ditolak.
START TRANSACTION;

UPDATE rutin_non_planning_detail
SET no_pr = CASE
  WHEN id = 113 THEN 'PRN25090002'
  WHEN id IN (153,154,155) THEN 'PRN25090011'
  WHEN id = 297 THEN 'PRN25120009'
  WHEN id = 414 THEN 'PRN26040002'
  WHEN id = 531 THEN 'PRN26060007'
  WHEN id = 571 THEN 'PRN26080006'
  WHEN id IN (589,590) THEN 'PRN26100020'
  ELSE 'PRN26120020'
END
WHERE id IN (113,153,154,155,297,414,531,571,589,590,775,807,808,809,810,811,812,813,814,815)
  AND no_pr = '' AND sts_app = 'D';
SELECT ROW_COUNT() AS detail_restored; -- harus 20

COMMIT;
