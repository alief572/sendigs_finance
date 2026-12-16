# Fase 7 batch 10 — metode_pembelian (10 endpoint: pemilihan supplier, approval RFQ, daftar purchase order)

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 100/138 endpoint (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 34/72). Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Endpoint | Jenis | Izin |
| --- | --- | --- |
| modal_detail_pengajuan, modal_detail_approve | modal baca (model) | `Metode_Pembelian.View` (baru) |
| modal_hasil_pengajuan | modal baca (controller) | `Metode_Pembelian.View` (baru) |
| print_hasil_pemilihan | halaman cetak (model) | `Metode_Pembelian.View` (baru) |
| approval, purchase_order | halaman | `Metode_Pembelian.View` (baru) |
| server_side_approval, server_side_purchase_order | DataTables | `Metode_Pembelian.View` (baru) |
| modal_pemilihan | GET = modal; POST = simpan pemilihan supplier | View / `Manage` (baru) |
| modal_approve | GET = modal; POST = approve (tutup) RFQ | View / `Manage` (baru) |

Tidak ada nama izin baru, jadi tidak ada migrasi. Pemanggil: `pengajuan.php`, `approval.php`, `purchase_order.php` di modul yang sama.

## Perubahan dan keputusan

- Pola batch 8-9: `auditedPage` untuk halaman/modal/DataTables dan `auditedModelWrite(..., $local = true)` untuk dua penulis yang badannya di controller (`runModalPemilihan`, `runModalApprove`). `auditedPage` mendapat satu cabang baru: hasil `reason = access_denied` (akses menu `read` ditolak oleh `getAcccesmenu()`) dicatat sebagai `denied`/`permission_denied` lalu dialihkan ke dashboard seperti perilaku lama; dipakai `approval` dan `purchase_order`.
- **`modal_pemilihan` (POST):** `no_rfq` berpola kode, `check` harus array tidak kosong berisi angka, teks alasan/tim maks. 2000 karakter; RFQ harus ada dan **AJU/Y** (tombol "Pemilihan Supplier" hanya muncul di kondisi itu); **semua id yang dicentang harus baris RFQ itu** yang belum dihapus (`update_batch` memakai `id` saja, sehingga sebelumnya baris RFQ lain bisa ikut menjadi `SETUJU`). Transaksi terperiksa (begin, tiap update, status, commit); history sesudah commit.
- **`modal_approve` (POST):** sama, tetapi RFQ harus **APV/Y** (tombol Approve hanya di kondisi itu). Field `category` yang dulu dibaca tetapi tidak dipakai tidak lagi diwajibkan.
- **Kontrak JSON:** sukses tetap `{pesan, status: 1}` dengan pesan lama. Kegagalan dulu `status: 2` yang tidak ditangani JavaScript di `pengajuan.php`/`approval.php` (hanya `1` dan `0`), sehingga layar diam; kini semua kegagalan `status: 0` dengan pesan gagal yang sama, yang ditampilkan peringatan.
- **GET modal** (`modal_pemilihan`, `modal_hasil_pengajuan`, `modal_approve`): nomor RFQ divalidasi dan RFQ harus ada (sebelumnya `modal_approve` fatal pada `$header[0]` bila tidak ada, dan nomor mentah ditulis ke atribut HTML view). Kini 400 atau 404 tanpa isi untuk AJAX.
- **Model:** `modal_detail_pengajuan`/`modal_detail_approve` memakai bind dan nomor RFQ divalidasi; `print_hasil_pemilihan` memvalidasi nomor, memastikan RFQ ada sebelum mencatat history dan merender.
- **Celah SQL (tinggi):** `query_data_json_approval` dan `query_data_json_purchase_order` menyambung `category`, `order[0][dir]`, `start`, `length` mentah ke SQL, dan daftar PO juga menyambung `no_po` mentah di tiga sub-kueri. Kini request DataTables divalidasi (kategori `0`/`asset`/`rutin`/`non rutin`), kategori di-escape, kolom/arah urut di-whitelist (kolom 0 di approval dulu `nomor` yang tidak ada di SELECT, kini `no_rfq`), `LIMIT` di-cast, sub-kueri memakai bind. Dua kueri material daftar PO digabung menjadi satu yang dipilih menurut status (hasil sama, satu kueri lebih sedikit per baris).
- **XSS:** supplier, material, nomor PR/RFQ/PO, pembuat, nama lengkap, label kategori/status, dan atribut `data-*` di kedua daftar di-escape; tautan cetak PO memakai `rawurlencode`.
- **Keputusan izin yang saya ambil (terbuka untuk ditinjau):** dua penulis = Manage. UI lama membatasi tombol lewat bit menu `approve` dari `getAcccesmenu()`; bit itu tidak saya ganti dan tidak ditambahkan di server.
- Tidak diubah: tautan `pembelian/print_po2/...` di daftar PO (rute modul lain; hanya di-`rawurlencode`); `modal_detail_purchase_order` dan seterusnya (batch 11).

## Pengujian

PHP 8.5.12 XAMPP **dan PHP 7.4.33** (`mbstring` dimuat eksplisit). Tanpa browser dan DB bisnis.

- `metode_pembelian/tests/Batch10_audit_test.php`: **RED** (0 event), **GREEN 202 skenario**. Bagian 1a: enam endpoint yang dikerjakan model (sukses dan izin, ditolak, kegagalan, `Error` = `exception`, writer audit gagal, 400/404, akses menu ditolak, kategori dan 7 bentuk request DataTables tidak valid). Bagian 1b: `approval`; tiga modal GET (valid, lima nomor tidak valid, tidak ada, ditolak, kegagalan, writer gagal); dua penulis POST dengan DB fixture (urutan transaksi, izin Manage, 12 + 7 input tidak valid, tidak ada, lima status terkunci tiap penulis, begin/status/commit gagal dengan rollback, update header atau detail gagal, id milik RFQ lain, teks kosong). Bagian 2: `Metode_pembelian_model` asli: escape kategori, whitelist `ORDER BY`, cast `LIMIT`, escape sel, bind, tombol per status, `index_purchase_order` (termasuk akses menu ditolak), dua modal detail, `print_hasil_pemilihan`.
- Regresi PASS: `metode_pembelian` Batch7 (53), Batch8 (187), Batch9 (191); `ros` Batch6/7; `purchase_request` Batch1-6; semua tes batch Fase 7 juga PASS di PHP 7.4.33. `php -l` (8.5 dan 7.4) bersih. Fondasi recorder/logger tidak diubah, sehingga suite `audit_trail`, `alokasi` dan `alokasi_kalibrasi` tidak dijalankan ulang (hasil batch 9 masih berlaku).
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live, cetak PDF. Model dan penulis hanya teruji dengan DB fixture; kolom `sts_ajuan`/`sts_process`/`deleted`/`status` diasumsikan sesuai kode yang ada.

## Risiko dan TODO

- `getAcccesmenu()` dipakai `approval`, `purchase_order` dan kedua DataTables tetapi tidak ditemukan di repo (sama seperti batch 9). View `Pembelian/pengajuan`, `Pembelian/modal_detail_pengajuan`, `Pembelian/modal_detail_approve`, `Pembelian/purchase_order` dan `Print/print_pemilihan_non_material` juga tidak ada di repo (ada di server produksi atau tidak, perlu dikonfirmasi); bila tidak ada, halaman terkait gagal dan tercatat sebagai kegagalan.
- User dengan `View` saja tidak bisa lagi menyimpan pemilihan supplier atau approve RFQ (butuh `Manage`).
- `modal_pemilihan`/`modal_approve` menolak status di luar kondisi UI; alur yang memakai status lain lewat permintaan langsung akan berhenti.
- `get_name('users', ...)` di daftar PO menyambung `created_by` ke SQL (nilai dari DB, bukan request); tidak diubah.
- 38 endpoint `metode_pembelian` sisa (batch 11-14), termasuk penulis PO, invoice, dan request payment terbesar.
