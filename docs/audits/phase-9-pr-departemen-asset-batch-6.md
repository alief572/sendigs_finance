# Audit Trail Fase 9 batch 6 — `pr_asset` PR Asset, jurnal, dan unduhan (18 Desember 2026)

## Cakupan (10 dari 40; modul 30/40)
`add_pr`, `upload_dokumen_pendukung`, `server_side_add_pr_asset`, `approve_pr`, `reset_pr_asset`, `print_pr_asset`, `generate_asset_manual`, `modal_jurnal`, `saved_jurnal`, `download_excel`.

## Implementasi
- Wrapper `audited` (batch 4) dengan mode streaming untuk PDF dan Excel; model melaporkan alasan dan id ke controller. Satu event per request; tanpa nominal atau nama.
- Penulis memakai `trans_begin` dan hasil commit; sukses hanya setelah tersimpan.

## Perubahan perilaku (izin dan keamanan)
- Sebelumnya tanpa izin: `approve_pr`, `add_pr`, `upload_dokumen_pendukung`, `reset_pr_asset`, `print_pr_asset`, `generate_asset_manual`, `saved_jurnal`, `download_excel`, `modal_jurnal`, `server_side_add_pr_asset`.
- Kini: `PR_Asset.Add` (buat PR, upload, reset, data asset planning); `approve_pr` perlu View approval sesuai level (Head/Cost Control/Management) dan level hanya 1/2/3 (sebelumnya nama kolom SQL berasal dari input); `print_pr_asset` izin view PR Asset/approval; `generate_asset_manual` dan `saved_jurnal` `Assets.Manage`; `modal_jurnal` dan `download_excel` `Assets.View`.
- `upload_dokumen_pendukung` dan `reset_pr_asset` hanya untuk PR draft milik user sendiri yang belum diproses (sebelumnya bisa menghapus PR siapa pun); jenis file dibatasi (pdf, office, gambar, zip). Upload gagal kini membalas status 0 (sebelumnya mengaku sukses).
- SQL injection ditutup di `add_pr`, `print_pr_asset`, `download_excel` (kategori, bulan, tahun divalidasi), `saved_jurnal` (periode divalidasi), dan tabel `server_side_add_pr_asset`.
- `print_pr_asset` untuk PR yang tidak ada kini 404; `generate_asset_manual` memakai transaksi.

## Pengujian
- `Batch6_audit_test.php`: RED (0 event), lalu GREEN 340. Batch 4 (380), batch 5 (358), dan dua tes injeksi tetap PASS. PHPExcel dan HTML2PDF memakai kelas tiruan, jadi isi berkas tidak diverifikasi.
- Database, browser, PHP 7.4.33 tidak diuji.

## Sebelum deploy
Pemegang `PR_Asset.Add`, View approval PR Asset, dan `Assets.*`. Izin di database belum diperiksa.

## Terbuka (bug lama, tidak diubah)
- `saved_jurnal` memakai `Asset_model` dan `Jurnal_model` yang tidak dimuat controller ini (fatal bila dipanggil); `modal_jurnal` memuat view yang tidak ada.
- `generate_asset_manual` berisi kode asset dan tanggal yang ditanam di kode.
- Endpoint batch 7 belum diperiksa.
