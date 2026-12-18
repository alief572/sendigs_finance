# Penutupan Audit Trail Fase 9 — PR Departemen dan Asset (18 Desember 2026)

## Hasil
Fase 9 selesai: **86/86 endpoint** dalam 9 batch (maks. 10 per batch).

| Modul | Endpoint | Batch | Laporan |
|---|---|---|---|
| `non_rutin` | 17 | 1-2 | [batch 1](phase-9-pr-departemen-asset-batch-1.md), [batch 2](phase-9-pr-departemen-asset-batch-2.md) |
| `closed_pr` | 2 | 2 | batch 2 |
| `app_pr_stock` | 10 | 3 | [batch 3](phase-9-pr-departemen-asset-batch-3.md) |
| `pr_asset` | 40 | 4-7 | [4](phase-9-pr-departemen-asset-batch-4.md), [5](phase-9-pr-departemen-asset-batch-5.md), [6](phase-9-pr-departemen-asset-batch-6.md), [7](phase-9-pr-departemen-asset-batch-7.md) |
| `asset_planning` | 17 | 8-9 | [8](phase-9-pr-departemen-asset-batch-8.md), [9](phase-9-pr-departemen-asset-batch-9.md) |

Setiap endpoint kini menghasilkan tepat satu catatan Audit Trail: sukses hanya setelah commit, penolakan izin dan input tidak sah tercatat dengan alasan, exit atau fatal tercatat `interrupted`, dan kegagalan penulis audit tidak mengubah hasil bisnis. Metadata hanya id dokumen dan aksi; tanpa nama, nominal, keterangan, atau jalur file.

## Perubahan perilaku yang perlu diketahui
Kesepuluh batch menemukan endpoint tulis tanpa izin sama sekali. Izin ditambahkan memakai nama yang sudah ada:
- `non_rutin`: `PR_Departemen.*` dan View approval (sesuai perbaikan keamanan sebelumnya); `closed_pr`: `Closed_PR.View`.
- `app_pr_stock`: View approval Head/Cost Control/Management; data tabel kini berizin.
- `pr_asset`: register asset dan kategori `Assets.*`; PR Asset `PR_Asset.Add/View` dan View approval; `edit_asset` `PR_Asset.Manage` atau `.Add`.
- `asset_planning`: budget rutin lama `Budget_Rutin.*`; rencana pembelian `Rencana_Pembelian_Asset.*`; approval `Approval_Pembelian_Asset.View` dan `Approval_Pembelian_Asset_Management.*`. Aksi approve tidak lagi bisa dipicu dengan izin perencana.
- Celah lain yang ditutup: SQL injection di daftar server-side, form, cetak, unduhan, dan `approve_pr` (nama kolom dari input); hapus PR milik orang lain lewat `reset_pr_asset`/`upload_dokumen_pendukung`; unggahan tanpa batas jenis file; XSS pada HTML yang dibentuk dari segmen URL.
- Upload dokumen PR Asset yang gagal kini membalas gagal (sebelumnya mengaku sukses).

## Pengujian
- Suite Fase 9: `non_rutin` (Batch1 158, Batch2 132, Security 71), `app_pr_stock` (Batch3 264, Query 27, Security 34), `pr_asset` (Batch4 380, Batch5 358, Batch6 340, Batch7 401, tiga tes injeksi), `asset_planning` (Batch8 412, Batch9 533). Semua PASS di PHP 8.5.12; tiap batch diawali RED (0 event).
- Regresi: `request_pr_stok` dan `audit_trail` PASS kecuali `audit_trail/Integration_test.php` (butuh DB lokal disposable, tidak dijalankan).
- Tidak diuji: database asli, browser, PHP 7.4.33. PHPExcel dan HTML2PDF memakai kelas tiruan, jadi isi berkas Excel/PDF tidak diverifikasi.

## Sebelum deploy
1. Pastikan pemegang izin di atas, terutama `Assets.*`, `PR_Asset.*`, `Budget_Rutin.*`, `Rencana_Pembelian_Asset.*`, dan `Approval_Pembelian_Asset*`; data izin di database belum diperiksa.
2. Tidak ada migrasi baru pada Fase 9.

## Terbuka (bug lama, tidak diubah)
- Banyak halaman memuat view `Asset/*` dan `Budget_rutin/*` yang tidak ada di repo; `saved_jurnal` memakai model yang tidak dimuat; `generate_asset_manual` berisi kode asset yang ditanam di kode.
- Bagian budget rutin di `asset_planning` tidak terhubung ke menu dan sudah digantikan modul `budget_rutin`.
- CSRF global, urutan approval (finance sebelum management) tidak ditegakkan, dan tidak ada pembatas ubah/hapus setelah approval.
- Pola `$_REQUEST` DataTables yang sama masih ada di modul di luar Fase 9.

## Berikutnya
Fase 10 (Incoming: `incoming_stok`, `incoming_departemen`, `incoming_asset`, 35 endpoint) hanya bila diminta.
