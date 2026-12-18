# Audit Trail Fase 9 batch 7 — `pr_asset` unduhan, jurnal ERP, depresiasi, COA asset, dan edit asset planning (18 Desember 2026)

## Cakupan (10 dari 40; modul 40/40 selesai)
`download_excel_all`, `download_excel_all_default`, `saved_jurnal_erp`, `depreciation`, `data_side_depreciation`, `asset_coa`, `data_side_asset_coa`, `add_asset_coa`, `hapus_asset_coa`, `edit_asset`.

## Implementasi
- Wrapper `audited` (mode streaming untuk Excel). Satu event per request; tanpa nama, nominal, atau keterangan.
- `add_asset_coa`, `hapus_asset_coa`, `saved_jurnal_erp`, `edit_asset`: `trans_begin` dan hasil commit diperiksa; sukses hanya setelah tersimpan. Penolakan menu lama (`getAcccesmenu`) dicatat sebelum redirect.

## Perubahan perilaku (izin dan keamanan)
- Sebelumnya tanpa izin: unduhan Excel, `saved_jurnal_erp`, `data_side_*`, penulis COA asset, dan `edit_asset`.
- Kini: `Assets.View` (unduhan, daftar depresiasi, daftar COA), `Assets.Add` (COA baru), `Assets.Manage` (ubah COA, `saved_jurnal_erp`), `Assets.Delete` (hapus COA); `edit_asset` perlu `PR_Asset.Manage` atau `PR_Asset.Add`.
- SQL injection ditutup di unduhan (kategori divalidasi), `data_side_depreciation` (kdcab, kategori, bulan, tahun, urutan, halaman), `data_side_asset_coa`, dan form COA.
- `edit_asset` memvalidasi input dan keberadaan PR, memakai transaksi, dan membalas JSON saat query gagal (sebelumnya `print_r` lalu `exit`). `saved_jurnal_erp` tanpa data membalas gagal (sebelumnya error variabel tidak terdefinisi).

## Pengujian
- `Batch7_audit_test.php`: RED (0 event), lalu GREEN 401. Batch 4-6 dan dua tes injeksi tetap PASS. Regresi `non_rutin`, `app_pr_stock`, `request_pr_stok`, `audit_trail` PASS kecuali `Integration_test.php` (butuh DB lokal disposable). PHPExcel memakai kelas tiruan, jadi isi berkas tidak diverifikasi.
- Database, browser, PHP 7.4.33 tidak diuji.

## Sebelum deploy
Pemegang `Assets.*` dan `PR_Asset.Add/Manage`. Izin di database belum diperiksa.

## Terbuka (bug lama, tidak diubah)
- Halaman `depreciation` dan `asset_coa` memuat view `Asset/*` yang tidak ada.
- Tidak ada aturan bisnis yang mencegah `edit_asset` mengubah PR yang sudah diapprove.
