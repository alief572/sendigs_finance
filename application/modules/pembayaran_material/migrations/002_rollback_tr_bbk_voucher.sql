-- Rollback 002_create_tr_bbk_voucher.sql
-- Setelah rollback, pembayaran yang diproses sejak Desember 2026 tidak punya nomor BBK
-- (cetak voucher menolak) sampai tabel dibuat ulang dan backfill dijalankan lagi.

DROP TABLE IF EXISTS `tr_bbk_voucher`;
