-- Migration: nomor voucher BBK tersimpan
-- Module: Pembayaran Material
-- Date: 2026-12-09
-- Description: Nomor BBK (YYYY-COMPANY/BBK/romawi/NN) diberikan sekali saat pembayaran diproses,
--              urut per company per bulan waktu proses (tr_payment_paid.created_on), mulai Desember 2026.
-- Aman dijalankan ulang. Rollback: 002_rollback_tr_bbk_voucher.sql

CREATE TABLE IF NOT EXISTS `tr_bbk_voucher` (
  `id_payment` VARCHAR(40) NOT NULL COMMENT 'tr_payment_paid.id (nomor BK)',
  `company_id` VARCHAR(10) NOT NULL,
  `company_kode` VARCHAR(20) NOT NULL,
  `periode` CHAR(7) NOT NULL COMMENT 'YYYY-MM waktu proses pembayaran',
  `urut` INT NOT NULL,
  `no_bbk` VARCHAR(60) NOT NULL,
  `processed_at` DATETIME NOT NULL COMMENT 'sama dengan tr_payment_paid.created_on',
  `created_on` DATETIME NOT NULL,
  PRIMARY KEY (`id_payment`),
  UNIQUE KEY `uq_bbk_no` (`no_bbk`),
  UNIQUE KEY `uq_bbk_company_periode_urut` (`company_id`, `periode`, `urut`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
