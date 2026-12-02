-- =====================================================================
-- Migration: Pengajuan Periodik, master boleh diajukan lebih dari sekali per periode
-- Target DB : DBERP (db_sendigs_ss)
-- Date      : 2026-12-02
-- Prasyarat : 002_periodik_numbering_revisi_tutup.sql sudah dijalankan.
--
-- Isi:
--   1. ms_budget_rutin.boleh_ulang_periode : 1 = item master ini tidak terkunci
--      walau periode (YYYY-MM) yang sama sudah punya pengajuan. Default 0
--      (perilaku lama untuk semua master).
--   2. Diset 1 hanya untuk "Member Parkir MTH Square" (id 77), yang biasa
--      diajukan di akhir bulan sebelumnya sehingga bisa diajukan lagi di
--      periode yang sama (mis. 31 Desember untuk bayar 3 Januari).
--
-- Catatan: dijalankan manual (tidak ada migration runner). ALTER TABLE hanya
-- sekali; UPDATE aman diulang. Kode aplikasi memakai ?? 0 sehingga kode lama/
-- baru tidak error sebelum kolom ada.
-- =====================================================================

ALTER TABLE `ms_budget_rutin`
  ADD COLUMN `boleh_ulang_periode` TINYINT(1) NOT NULL DEFAULT 0
  COMMENT '1 = boleh diajukan lebih dari sekali dalam satu periode';

UPDATE `ms_budget_rutin`
   SET `boleh_ulang_periode` = 1
 WHERE `id` = 77 AND `nama` = 'Member Parkir MTH Square';
