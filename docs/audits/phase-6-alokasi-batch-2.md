# Fase 6 batch 2 — alokasi (7) + alokasi_kalibrasi (3) = 10 endpoint

Tanggal: 13 Desember 2026. Status: selesai lokal. Kumulatif Fase 6: 20/32 endpoint (`alokasi` 17/17 selesai, `alokasi_kalibrasi` 3/7). Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-plan-soft-hamming-of-44716cc2-76aa-4a4c-b6ab-4e508d8cbff0.md`.

| Modul | Endpoint |
| --- | --- |
| alokasi | get_view_split_alokasi, save_split_alokasi, review_upload, get_pending_alokasi, approve_data, delete_pending_data, update_pending_data |
| alokasi_kalibrasi | index, upload_rekening_koran, get_bank_sesuai_alokasi |

## Perubahan dan keputusan

- Pola Batch 1: `Module_audit_recorder` opt-in, satu event per request, metadata dibatasi (`id`, `id_header`, `row_count`, `split_count`, `affected_count`, `deleted_header`, `reason`, `outcome`); tanpa keterangan, nominal, nomor kwitansi/rekening, nama file, SQL. Recorder/logger bersama tidak diubah.
- **Izin ditambahkan (keputusan user):** baca = `Alokasi.View`; `save_split_alokasi` dan `upload_rekening_koran` kalibrasi = `Alokasi.Add`; `approve_data`/`update_pending_data` = `Alokasi.Manage`; `delete_pending_data` = `Alokasi.Delete`. `Alokasi.Manage` dan `Alokasi.Delete` dibuat oleh migrasi 006 (Batch 1) tetapi **tidak diberikan otomatis** ke siapa pun; halaman review sudah tidak dialirkan dari upload, jadi hanya admin yang bisa memakainya sampai izin diberikan lewat halaman permission. Tidak ada migrasi baru.
- **Review upload dibatasi ke baris `status_approval='pending'` (keputusan user).** Sebelumnya `approve_data`, `delete_pending_data`, dan `update_pending_data` bisa mengubah/menghapus baris mana pun lewat ID (termasuk yang sudah approved atau di-split). Sekarang query selalu menyertakan `status_approval='pending'`; bila tidak ada baris pending yang terdampak, respons `status 0` (dulu selalu "berhasil") dan audit mencatat `not_pending_or_missing`. `update_pending_data` memvalidasi ID, keterangan wajib, nominal numerik tidak negatif; cek baris pending dilakukan lebih dulu karena UPDATE tanpa perubahan nilai melaporkan 0 baris. `ids` dinormalisasi dan dideduplikasi; bentuk input salah ditolak `invalid_input`. Kontrak JSON untuk `views/review_upload.php` (`status`, `msg`, `data`) tidak berubah.
- Sukses tulis mengikuti hasil commit: `trans_begin` dan `trans_commit()` diperiksa pada approve/delete/update; `Alokasi_model::save_split_alokasi` kini memakai `trans_begin` + `trans_commit()` yang diperiksa (sebelumnya `trans_start/trans_complete` yang tidak bisa membedakan commit gagal) dan baru memanggil `update_alokasi_header` setelah commit. Kontrak return boolean tidak berubah; pemanggil lain hanya `Unlocated_process_test.php`.
- `save_split_alokasi`: ID/array baris non-array kini ditolak (`invalid_id`, `invalid_splits`) alih-alih menghasilkan warning; semua cabang validasi lama dipertahankan dengan `reason` masing-masing.
- `alokasi_kalibrasi`: `get_bank_sesuai_alokasi` kini mem-bind nilai `bank` (sebelumnya digabung ke string SQL). Upload: file tanpa baris transaksi ditolak sebelum menulis (`empty_file`; dulu `insert_batch([])` error CI), `trans_begin`/commit diperiksa, event dicatat sebelum `exit`/`print_r` yang dipertahankan. **Parser CSV inline lama tidak diganti (keputusan user)**; hanya `str_getcsv` diberi `$escape` eksplisit (sama dengan default lama) karena pemanggilan tanpa argumen itu deprecated sejak PHP 8.4 dan project berjalan di PHP 8.5.

## Pengujian

PHP 8.5.12 XAMPP (`C:\xampp\php\php.exe`). Tanpa browser dan DB bisnis.

- `alokasi/tests/Batch2_audit_test.php`: **RED** terhadap controller HEAD (0 event), **GREEN 98 skenario**: baca (sukses/ditolak/query gagal/writer audit gagal-throw), split (semua cabang validasi, kwitansi duplikat/tidak tersedia, transaksi hilang, model gagal/exception, sukses), approve/delete dengan `ids` dan `id_header` (hanya pending, dalam transaksi, 0 baris bukan sukses, begin/status/commit gagal dengan rollback, input tidak valid tanpa tulisan, hapus header hanya bila kosong, normalisasi ID), update (baris non-pending ditolak tanpa tulis, nilai tidak berubah tetap sukses, input tidak valid, kegagalan transaksi).
- `alokasi_kalibrasi/tests/Batch2_audit_test.php`: **RED** 0 event terhadap controller HEAD, **GREEN 20 skenario** (baca, bind parameter, upload sukses/ditolak/tanpa file/tanpa baris/begin-status-commit gagal, upload dan insert gagal lewat subprocess exit).
- Regresi terarah PASS: `alokasi` Batch1 80, Parser, Manual_insert, View_contract, Penampung 97, `Penampung_client_test.js`; `audit_trail` 7 suite; `penerimaan_uang` Batch1 36/Batch2 62; `penerimaan_pph_23` Batch3 17/Transaction 30. `php -l` dan `git diff --check` bersih.
- Tidak dijalankan: `Unlocated_process_test.php` dan `Penampung_menu_test.php` (butuh MySQL lokal), browser, DB live. Perubahan transaksi di `Alokasi_model::save_split_alokasi` hanya teruji lewat fixture controller (model diganti stub); tidak ada tes model nyata untuk commit gagal.

## Risiko dan TODO

- User non-admin yang masih memakai halaman review (`approve/update/delete`) ditolak sampai `Alokasi.Manage`/`Alokasi.Delete` diberikan manual; `save_split_alokasi` dan upload kalibrasi butuh `Alokasi.Add` (migrasi 006 harus dijalankan, belum dijalankan).
- Parser kalibrasi lama tetap tanpa validasi per baris, nomor rekening/periode tanpa pengecekan, kolom `status_approval` mengikuti default tabel; penggantian ke `Rekening_koran_parser` perlu task terpisah.
- `get_alokasi_detail`, `save_alokasi`, `get_jenis_bank`, `get_alokasi` kalibrasi (batch 3) dan empat modul penampung (batch 3-4) belum diinstrumentasi/tanpa izin.
