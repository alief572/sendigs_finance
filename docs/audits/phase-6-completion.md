# Penutupan Audit Trail Fase 6 (Alokasi)

15 Desember 2026: implementasi dan verifikasi lokal Fase 6 selesai **32/32 endpoint**. Status ini bukan klaim seluruh repository hijau atau validasi production.

| Modul | Endpoint selesai | Batch | Bukti |
| --- | --- | --- | --- |
| alokasi | 17/17 | 1, 2 | Batch1 80 dan Batch2 98 skenario |
| alokasi_kalibrasi | 7/7 | 2, 3 | Batch2 20 dan Batch3 37 skenario |
| alokasi_pengembalian_kasbon | 2/2 | 3 | Penampung_audit_test (empat modul) 44 skenario |
| alokasi_mutasi | 2/2 | 3 | idem |
| alokasi_transaksi_bank | 2/2 | 4 | idem |
| alokasi_pembayaran | 2/2 | 4 | idem |

Cakupan akhir 32 endpoint, bukan 22 pada baseline manifest: `save_manual_alokasi` dan `get_open_kwitansi_deposit` pada `alokasi`, serta empat modul penampung (2 endpoint masing-masing) ditemukan 13 Desember 2026. Laporan batch: [1](phase-6-alokasi-batch-1.md), [2](phase-6-alokasi-batch-2.md), [3](phase-6-alokasi-batch-3.md), [4](phase-6-alokasi-batch-4.md). Sumber status: `active-menu-audit-2026-10-10.json` (`phase_6_completion_verification`).

## Hasil pemeriksaan

- **Drift**: 32 method publik controller cocok dengan manifest (nama dan posisi baris), `beginAudit` ada di setiap endpoint, SHA-256 keenam controller cocok dengan `controller_sha256_at_checkpoint`.
- **Suite Fase 6 PASS**: alokasi Batch1 80, Batch2 98, Parser, Manual_insert, View_contract, Penampung 97, `Penampung_client_test.js`; alokasi_kalibrasi Batch2 20, Batch3 37; `Penampung_audit_test.php` 44.
- **Regresi lintas fase**: Fase 4 (plan_tagih 41, actual_plan_tagih 66, approval_invoice_so 21, invoicing 169) PASS. Fase 5 dan `audit_trail` (Auth, Controller, Legacy, Logger, Menu, Query, Recorder) PASS pada run Batch 3, kode bersama tidak berubah sesudahnya. Seluruh tes `*audit_test.php` lintas modul: **33/37 PASS**.
- Recorder/logger bersama tidak diubah. Browser, DB live, dan migrasi tidak dijalankan.

## Kegagalan di luar Fase 6

Tes tidak dihapus, dilemahkan, atau ditandai lulus. Tidak ada file modul terkait yang diubah oleh Fase 6.

| Tes | Hasil aktual |
| --- | --- |
| request_mutasi/tests/Batch1, Batch2, Batch3_audit_test.php | `Creation of dynamic property MutasiModel::$db is deprecated` (PHP 8.5, fixture tes `Batch1_audit_test.php:88`); tiga tes memuat fixture yang sama. |
| pengajuan_rutin/tests/Batch1_audit_test.php | Skenario `create: sudah diajukan -> lock dengan nomor item` gagal (aturan bisnis pengajuan, modul tidak disentuh). |

Tidak dijalankan (butuh MySQL/container): `audit_trail/Integration_test.php`, `alokasi/Penampung_menu_test.php`, `alokasi/Unlocated_process_test.php`.

## Risiko dan langkah berikutnya

- Migrasi `alokasi/migrations/006_grant_alokasi_add_manage_delete.sql` belum dijalankan. Sampai dijalankan, non-admin tanpa `Alokasi.Add` ditolak di upload, split, `save_alokasi` (alokasi dan kalibrasi), dan `Alokasi.Manage`/`Alokasi.Delete` tidak diberikan otomatis ke siapa pun (halaman review upload hanya untuk admin).
- Parser upload kalibrasi tetap tanpa validasi per baris (keputusan user; task terpisah). `Alokasi_model::save_split_alokasi` hanya teruji lewat fixture controller, belum dengan DB nyata.
- Dua kegagalan baseline di atas perlu tindak lanjut terpisah (fixture PHP 8.5 `request_mutasi`; aturan lock `pengajuan_rutin`).
- Semua perubahan Fase 6 belum di-commit/push; saat commit, pisahkan dari perubahan lokal lain.
- Berikutnya Fase 7 (Purchasing Request dan RFQ: `purchase_request`, `metode_pembelian`, `ros`) hanya jika diminta.
