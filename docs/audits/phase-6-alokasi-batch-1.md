# Fase 6 batch 1 — alokasi (10/32 endpoint)

Tanggal: 13 Desember 2026. Status: selesai lokal. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-plan-soft-hamming-of-44716cc2-76aa-4a4c-b6ab-4e508d8cbff0.md`.

## Cakupan direvisi

Manifest 10 Oktober 2026 mencatat Fase 6 = `alokasi` 15 + `alokasi_kalibrasi` 7 = 22 endpoint. Kode aktual 32 endpoint: `alokasi` 17 (+`save_manual_alokasi`, +`get_open_kwitansi_deposit`), `alokasi_kalibrasi` 7, dan empat modul penampung baru (`alokasi_pengembalian_kasbon`, `alokasi_mutasi`, `alokasi_transaksi_bank`, `alokasi_pembayaran`; masing-masing `index` + `get_alokasi`). Pembagian: batch 1 `alokasi` 10, batch 2 `alokasi` 7 + `alokasi_kalibrasi` 3, batch 3 `alokasi_kalibrasi` 4 + dua penampung, batch 4 dua penampung + penutupan. Manifest dan `rollout.phases[6]` diperbarui.

| Batch 1 | Endpoint |
| --- | --- |
| Baca | index, get_bank_sesuai_alokasi, get_alokasi_detail, get_jenis_bank, get_alokasi, get_alokasi_split_detail, get_open_kwitansi_deposit |
| Tulis | upload_rekening_koran, save_manual_alokasi, save_alokasi |

## Perubahan dan keputusan

- `Alokasi.php` memakai `Module_audit_recorder` opt-in (helper `beginAudit/completeAudit/auditRestrict`, pola Fase 5). Scope dimulai sebelum izin; satu event per request; metadata dibatasi ke `id`, `id_header`, `row_count`, `selected_count`, `reason`, `outcome`. Tidak ada nama file, nomor rekening, keterangan, nominal, SQL, atau pesan DB di audit. Recorder/logger bersama tidak diubah.
- **Perubahan perilaku (disetujui user): izin ditambahkan.** Sebelumnya hanya `index` yang dicek. Sekarang baca = `Alokasi.View`; `upload_rekening_koran`, `save_manual_alokasi`, `save_alokasi` = `Alokasi.Add` (manual tetap admin-only). Migrasi `006_grant_alokasi_add_manage_delete.sql` memberi `Alokasi.Add` kepada semua user/grup yang sudah punya `Alokasi.View` agar pengguna aktif tidak terkunci; **belum dijalankan dan belum diuji di DB mana pun**. Jalankan sebelum kode ini dipakai di lingkungan yang punya pengguna non-admin.
- Sukses tulis mengikuti hasil commit: `trans_begin` dicek, `trans_commit() === false` dianggap gagal (rollback + status 0) pada upload, alokasi manual, dan `save_alokasi`. `save_alokasi` sebelumnya memanggil `trans_commit` tanpa `trans_begin` dan hanya melihat `trans_status`; kini memakai transaksi sebenarnya dan memeriksa hasil `update_batch`. `update_alokasi_header` tetap dipanggil hanya setelah commit sukses.
- `save_alokasi` tanpa pilihan aksi tidak memanggil `update_batch` (CI error pada set kosong) dan membalas "Save Success !" seperti tampilan sebelumnya; audit mencatat `outcome=no_change`.
- `get_bank_sesuai_alokasi`: nilai `bank` kini di-bind (`?`), sebelumnya digabung ke string SQL (SQL injection oleh user ber-View). Hasil untuk nilai normal identik.
- ID kosong/non-scalar pada `get_alokasi_detail` dan `save_alokasi` kini ditolak dengan JSON status 0 (sebelumnya warning index tidak terdefinisi).
- `Alokasi_model::get_alokasi` mengembalikan jumlah baris (JSON tidak berubah) untuk audit.
- Cabang `exit` (upload gagal, insert header/detail/log gagal) mencatat event sebelum `print_r`/`exit` dan rollback; perilaku keluaran lama dipertahankan.

## Pengujian

Runtime: XAMPP PHP 8.5.12 (`C:\xampp\php\php.exe`); runtime `scratch/runtime/php74` tidak bisa memuat ekstensi di path ini. Tanpa browser dan DB bisnis.

- `alokasi/tests/Batch1_audit_test.php`: **RED** terhadap controller HEAD (`index` 0 event), **GREEN** 80 skenario controller+recorder+parser asli (+ subprocess untuk 4 jalur exit): sukses/ditolak/query gagal/writer audit gagal/throw untuk 7 endpoint baca; upload preview, commit, file tidak valid/kosong/tanpa file, begin/status/commit gagal, insert header/detail/log gagal; manual non-admin/bank hilang/input salah/begin/status/commit/insert gagal; save sukses/tanpa pilihan/ID tidak valid/begin/update/status/commit gagal. Memeriksa urutan tulis, rollback tanpa commit, satu event per request, metadata tanpa data sensitif.
- Regresi terarah PASS: `audit_trail` Logger/Recorder/Legacy/Auth/Controller/Query/Menu; `penerimaan_uang` Batch1 36 dan Batch2 62; `penerimaan_pph_23` Batch3 17 dan Transaction 30; `alokasi` Parser, Manual_insert, View_contract, Penampung 97, `Penampung_client_test.js`. `php -l` dan `git diff --check` bersih.
- Tidak dijalankan: `alokasi/tests/Penampung_menu_test.php` (butuh MySQL lokal 3307; migrasi 005 tidak berubah), `unlocated_penerimaan/tests/Unlocated_process_test.php` (butuh DB; hanya memakai `Alokasi_model`, perubahan model hanya `return`).
- Catatan: angka suite Fase 5 yang dijalankan sekarang (Batch3 17, Transaction 30) lebih kecil dari yang dilaporkan 23 November (73/153) karena berkas tes itu sudah berubah sejak pivot Bukti Potong PPh; tidak diselidiki di sini.

## Risiko dan TODO

- Migrasi 006 harus dijalankan manual sebelum rilis; tanpanya user non-admin tanpa `Alokasi.Add` ditolak di upload/simpan.
- `upload_rekening_koran`: `allowed_types='*'`, `exit` + `print_r` pada error, nama upload tidak dibersihkan bila exit; tidak didesain ulang (di luar cakupan).
- `save_alokasi`: `update_alokasi_header($post['id'])` memakai id detail untuk query `id_header`; keanehan lama, tidak diubah.
- Endpoint batch 2–4 (22) belum diinstrumentasi dan tetap tanpa pengecekan izin sampai batch masing-masing.
