# Fase 7 batch 9 — metode_pembelian (10 endpoint: hapus RFQ, perbandingan, pengajuan)

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 90/138 endpoint (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 24/72). Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Endpoint | Jenis | Izin |
| --- | --- | --- |
| perbandingan, pengajuan | halaman | `Metode_Pembelian.View` (baru) |
| server_side_perbandingan, server_side_pengajuan | DataTables | `Metode_Pembelian.View` (baru) |
| modal_detail_perbandingan | modal baca (dirutekan ke `modal_detail_perbandingan_new`) | `Metode_Pembelian.View` (baru) |
| add_perbandingan | GET = halaman; POST = simpan tabel perbandingan | View / `Manage` (baru) |
| save_checked_rfq | tulis (checklist PR untuk RFQ) | `Metode_Pembelian.Add` (baru) |
| changeSpec | tulis (ubah spesifikasi) | `Metode_Pembelian.Manage` (baru) |
| pengajuan_rfq | tulis (ajukan perbandingan) | `Metode_Pembelian.Manage` (baru) |
| hapus_rfq | tulis (hapus RFQ) | `Metode_Pembelian.Delete` (baru) |

Tidak ada nama izin baru, jadi tidak ada migrasi. Pemanggil: `rfq.php`, `add_rfq.php`, `perbandingan.php`, `pengajuan.php` di modul yang sama.

## Perubahan dan keputusan

- Pola batch 8: `auditedPage` untuk halaman/modal/DataTables dan `auditedModelWrite` untuk penulis. `auditedModelWrite` kini punya parameter `$local` agar bisa membungkus penulis yang badannya ada di controller (`save_checked_rfq`, `changeSpec`, `add_perbandingan` POST). Model/controller mengembalikan ringkasan hasil (`reason`, `id`, `row_count`) yang dicatat; respons JSON lama dipertahankan.
- **Penulis di controller kini bertransaksi terperiksa** (`trans_begin`, setiap update dicek, `trans_status`, `trans_commit()` dicek, history sesudah commit); sebelumnya `trans_start/trans_complete` tanpa cek commit.
- **`add_perbandingan` (POST):** validasi menyeluruh sebelum menulis (kode RFQ, struktur `Header`/`Detail`, id angka, kurs dan angka detail numerik setelah koma dihapus); RFQ harus ada dan berstatus OPN/N (membuat tabel) atau PRS/Y (mengedit), sama dengan tautan di UI; **semua id header/detail yang diubah harus milik RFQ itu** (`update_batch` memakai `id` saja, jadi sebelumnya id RFQ lain bisa ikut ditimpa). Kontrak `{pesan, status}` (gagal = status 2) dipertahankan; GET menampilkan halaman dengan nomor RFQ divalidasi dan RFQ yang tidak ada = 404.
- **`hapus_rfq`:** RFQ harus ada dan masih OPN/N (UI hanya menawarkan hapus pada kondisi itu); dua update dalam satu transaksi dicek; history dan tracking hanya sesudah commit. Respons `{pesan, status, no_po}` dipertahankan.
- **`pengajuan_rfq`:** RFQ harus PRS/Y; pengajuan kedua atau RFQ yang belum dibandingkan ditolak (`locked`). Sebelumnya status RFQ apa pun bisa dipaksa menjadi AJU lewat URL.
- **`save_checked_rfq`/`changeSpec`:** `id` harus angka, flag `0`/`1`, kode PR/RFQ berpola kode, spesifikasi maks. 1000 karakter; baris harus ada; `changeSpec` tetap mengubah spesifikasi di `tran_pr_detail` untuk PR itu dan di `tran_rfq_detail` untuk pasangan PR/RFQ (perilaku lama).
- **Celah SQL (tinggi):** `query_data_json_perbandingan` dan `query_data_json_pengajuan` menyambung `category`, `order[0][dir]`, `start`, `length` dan nomor RFQ mentah ke SQL. Kini request DataTables divalidasi (kategori `0`/`asset`/`rutin`/`non rutin`), kategori di-escape di model, urutan di-whitelist dengan kolom 0 yang tidak ada di SELECT (`nomor`) diganti `no_rfq`, `LIMIT` di-cast, sub-kueri daftar memakai bind. `modal_detail_perbandingan_new` memakai bind dan nomor RFQ divalidasi.
- **XSS:** nama supplier/material, nomor PR/RFQ, `updated_by`/`created_by`, label status, dan atribut `data-*` di kedua daftar di-escape.
- **Keputusan izin yang saya ambil (terbuka untuk ditinjau):** `changeSpec`, `add_perbandingan` (POST) dan `pengajuan_rfq` = Manage; `hapus_rfq` = Delete; `save_checked_rfq` = Add. Di UI lama tombol "Ajukan" dan "Edit" tersembunyi lewat bit menu `approve`/`update` dari `getAcccesmenu()`; bit itu tidak saya ganti.
- Tidak diubah: fungsi lama `modal_detail_perbandingan` di model (bukan endpoint; controller memakai `_new`), tautan `pembelian/...` di daftar (rute modul lain; hanya di-`rawurlencode`).

## Pengujian

PHP 8.5.12 XAMPP **dan PHP 7.4.33** (`mbstring` dimuat eksplisit). Tanpa browser dan DB bisnis.

- `metode_pembelian/tests/Batch9_audit_test.php`: **RED** (0 event), **GREEN 191 skenario**. Bagian 1a: tujuh endpoint yang dikerjakan model (sukses dan izin, ditolak, kegagalan, `Error` = `exception`, writer audit gagal, penolakan input/404/`locked`, kategori dan 14 bentuk request DataTables tidak valid). Bagian 1b: tiga penulis di controller dengan DB fixture (urutan transaksi, izin, input tidak valid, tidak ada, terkunci, begin/status/commit gagal dengan rollback, update kedua gagal, id milik RFQ lain, edit RFQ PRS/Y, halaman GET). Fixture DB menyaring `where_in('id')` seperti DB asli. Bagian 2: `Metode_pembelian_model` asli: kategori di-escape, whitelist `ORDER BY`, cast `LIMIT`, escape sel, bind, `hapus_rfq`/`pengajuan_rfq` (urutan, status terkunci, gagal, tracking setelah commit), `modal_detail_perbandingan_new`.
- Regresi PASS: `metode_pembelian` Batch7 (53) dan Batch8 (187), `ros` Batch6/7, `purchase_request` Batch1-6, `audit_trail` 7 suite, `alokasi` Batch1 80, `alokasi_kalibrasi` Batch3 37, `Penampung_audit_test` 44. Semua tes batch Fase 7 PASS juga di PHP 7.4.33. `php -l` (8.5 dan 7.4) bersih. Drift manifest: 72 method rutable cocok.
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live. Model dan penulis controller hanya teruji dengan DB fixture; kolom `sts_ajuan`/`sts_process`/`deleted`/`checklist` diasumsikan sesuai kode yang ada.

## Risiko dan TODO

- `getAcccesmenu()` dipakai `index_perbandingan`, `index_pengajuan`, dan kedua DataTables tetapi tidak ditemukan di repo; bila tidak ada di server, halaman dan daftar itu fatal (kini tercatat `exception`). Tombol Ajukan/Edit di daftar bergantung pada bit menu dari helper yang sama.
- User dengan `View`/`Add` saja tidak bisa lagi mengajukan, mengedit tabel perbandingan, atau mengubah spesifikasi (butuh `Manage`); hapus RFQ butuh `Delete`.
- `hapus_rfq`/`pengajuan_rfq`/`add_perbandingan` menolak status di luar kondisi UI; alur yang memanfaatkan status lain lewat permintaan langsung akan berhenti.
- Tracking tetap ditulis sesudah commit di luar transaksi (perilaku lama).
- 48 endpoint `metode_pembelian` sisa (batch 10-14), termasuk penulis PO/invoice/request payment terbesar.
