# Penutupan Audit Trail Fase 14: Master operasional (23 Desember 2026)

Status: **selesai 65/65 endpoint** secara lokal (fixture), belum di-commit.

| Batch | Modul | Endpoint | Tes (PHP 8.5.12) |
|---|---|---|---|
| 1 | departements | 5 | Batch1: 206 |
| 2 | supplier | 7 | Batch2: 274 |
| 3-4 | employees | 13 | Batch3: 597 |
| 5-7 | master_customers | 23 | Batch5: 859 |
| 8-9 | asset | 17 | Batch8: 549 |

Semua tes RED pada kode HEAD (0 event) lalu GREEN. Harness bersama: `audit_trail/tests/phase14_harness.php`. Tes import asset lama (rules, excel, controller) lulus; `import_controller_test.php` diberi izin dan stub `trans_begin` karena `saved()` kini wajib `Add`.

## Perubahan perilaku
- Izin: baca `View`, tambah `Add`, edit `Manage`, hapus `Delete`; jurnal asset `Manage`.
- Wajib POST: hapus departemen dan karyawan, `InsertJurnal`, `saved_jurnal`, `hapus_category`.
- `saved_jurnal`/`InsertJurnal` menolak bila tidak ada data penyusutan (sebelumnya jurnal bulan berjalan tetap terhapus).
- Edit customer tidak lagi menimpa `created_on`/`created_by`; kode supplier tidak berubah saat edit.
- Simpan departemen hanya memakai kolom form.
- `saveNewcustomer` dan penyimpan lain tidak lagi error karena kunci tanpa kutip di PHP 8.

## Sudah rusak sebelum Fase 14 dan sengaja tidak dihidupkan
- `master_customers`: `Suplier_model`/`Inventory_2_model` tidak dimuat (`addInternational`, `saveNewInternational`, `viewInventory`, `saveNewinventoryold`).
- `asset`: `Jurnal_model` tidak dimuat, jadi `InsertJurnal` dan `saved_jurnal` gagal bila ada data.
- `departements`: daftar membaca `hr_sentral.departments`, tambah/hapus menulis `departments` di DB ERP (MyISAM di dev). View tambah memuat `include/side_menu` yang tidak ada.
- `employees`: tabel `family`/`educational` tidak ada di DB ERP dev, jadi simpan keluarga/pendidikan gagal. `listfamily` memuat view yang tidak ada.

## Sebelum deploy
- Cek pemegang `Master_Department.*`, `Master_Supplier.*`, `Master_Employee.*`, `Master_customers.*`, `Assets.*`.
- Uji manual di dev: daftar dan form kelima modul, simpan supplier, simpan customer, simpan dan edit asset, import asset, kategori asset.

## Terbuka
- `jurnal` dan `javh` MyISAM: rollback tidak berlaku pada jurnal asset.
- Dua database sisa di dev .106 dari `import_database_test.php`: `asset_import_test_2e059ba88c6c`, `asset_import_test_5575fec65582` (masing-masing 2 tabel kosong). Akun dev tidak punya hak DROP. Tes itu membaca `config/development/database.php`; jangan dijalankan di luar container disposable.
- Hapus permanen departemen/karyawan dipertahankan (perlu keputusan bisnis).

Berikutnya: Fase 15 (settings/keuangan) hanya bila diminta.
