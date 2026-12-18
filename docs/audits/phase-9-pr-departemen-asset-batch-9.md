# Audit Trail Fase 9 batch 9 — `asset_planning` rencana pembelian asset dan approval (18 Desember 2026)

## Cakupan (7 dari 17; modul 17/17 selesai)
`index_asset_management`, `server_side_asset`, `server_side_asset_app_manage`, `add_asset`, `add_asset_manage`, `get_coa`, `hapus_asset`.

## Implementasi
- Wrapper `audited` (pola batch 8). Satu event per request; metadata kode rencana, aksi (create/update/approve/reject/delete), dan tingkat approval; tanpa nama asset, nominal, atau keterangan.
- `add_asset`, `add_asset_manage`, `hapus_asset`: `trans_begin` dan hasil commit diperiksa; sukses hanya setelah tersimpan.

## Perubahan perilaku (izin dan keamanan)
- Sebelumnya tanpa izin sama sekali. Penanda `approve` dari POST menentukan cabang approval, sehingga perencana dapat menyetujui rencananya sendiri.
- Kini: baru `Rencana_Pembelian_Asset.Add`; ubah `.Add` atau `.Manage`; approval finance `Approval_Pembelian_Asset.View`; versi Management memakai `Approval_Pembelian_Asset_Management.Add/Manage/View`; hapus `Rencana_Pembelian_Asset.Delete` atau `Approval_Pembelian_Asset_Management.Delete`; daftar `server_side_asset` perlu `Rencana_Pembelian_Asset.View`, atau `Approval_Pembelian_Asset.View` bila `tanda` diisi; `get_coa` salah satu izin form.
- Input POST divalidasi (angka, tahun, bulan, status Y/D) dan rencana yang diubah/disetujui/dihapus harus ada. SQL injection ditutup di form (`code_plan`) dan dua daftar server-side. `get_coa` untuk COA tidak ada membalas gagal (sebelumnya error).

## Pengujian
- `Batch9_audit_test.php`: RED (0 event), lalu GREEN 533. Seluruh suite Fase 9 (`non_rutin`, `app_pr_stock`, `pr_asset`, `asset_planning`) dan `request_pr_stok` serta `audit_trail` PASS kecuali `audit_trail/Integration_test.php` (butuh DB lokal disposable).
- Database, browser, PHP 7.4.33 tidak diuji.

## Sebelum deploy
Pemegang `Rencana_Pembelian_Asset.*`, `Approval_Pembelian_Asset.View`, dan `Approval_Pembelian_Asset_Management.*`. Izin di database belum diperiksa.

## Terbuka (bug lama, tidak diubah)
- Tidak ada aturan yang membatasi ubah/hapus rencana yang sudah diapprove; urutan approval (finance sebelum management) tidak ditegakkan.
- `history()` mencatat teks bebas dari input (`tanda`).
