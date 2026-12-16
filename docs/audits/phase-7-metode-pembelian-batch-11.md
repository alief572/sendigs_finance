# Fase 7 batch 11 — metode_pembelian (10 endpoint: PO — modal, cetak, buat PO, edit qty/TOP)

Tanggal: 16 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 110/138 endpoint (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 44/72). Rencana: `docs/implementation-plan.md` (bagian Fase 7) dan rencana sisa batch 11-14.

| Endpoint | Jenis | Izin |
| --- | --- | --- |
| modal_detail_purchase_order | modal baca | `Metode_Pembelian.View` (baru) |
| print_po, print_po2xxx, print_po2 | halaman cetak | `Metode_Pembelian.View` (baru) |
| get_add, get_kurs | JSON bantu | `Metode_Pembelian.View` (baru) |
| server_side_list_rfq | DataTables | `Metode_Pembelian.View` (baru) |
| modal_po | GET = modal; POST = buat PO | View / `Metode_Pembelian.Add` (baru) |
| modal_edit_purchase_order | GET = modal; POST = simpan edit cetak PO + TOP | View / `Manage` (baru) |
| edit_po_qty | GET = modal; POST = simpan qty/total PO | View / `Manage` (baru) |

Tidak ada nama izin baru, jadi tidak ada migrasi. Pemanggil: `purchase_order.php`, `repeat_po.php`, `form_top.php`, `modal_edit_purchase_order.php`.

## Perubahan dan keputusan

- Pola batch 8-10 (`auditedPage`, `auditedModelWrite`). `modal_po` di model dipecah: `modal_po()` kini hanya modal (GET) dan penulisnya menjadi `modal_po_save()`; satu-satunya pemanggil adalah controller ini.
- **`modal_po_save` (buat PO):** kategori harus `asset`/`rutin`/`non rutin`, id yang dicentang berupa angka, angka (koma dihapus, kosong = 0) dan tanggal valid. Semua id harus baris `tran_rfq_detail` yang ada, berstatus `SETUJU` dengan sisa qty (`qty_po < qty`), dan **dari satu supplier** (header PO memakai supplier baris terakhir, sehingga dulu supplier campuran menghasilkan PO bersupplier salah). Transaksi terperiksa; history dan tracking sesudah commit. Nomor PO tetap dibuat dengan `MAX` tanpa lock (perilaku lama, dicatat sebagai risiko).
- **`modal_edit_purchase_order` (POST):** PO harus ada dan `WAITING IN` pada salah satu kondisi tombol di daftar (belum disetujui N/N, atau sudah disetujui Y/Y untuk Edit Print); id item harus milik PO itu (sebelumnya `update_batch` memakai `id` saja sehingga item PO lain bisa diganti namanya). Kategori baris TOP kini diambil dari PO, bukan dari form. Lima penulisan (header, item, hapus TOP, TOP baru, arsip TOP) dalam satu transaksi dengan cek tiap langkah; sebelumnya `trans_start/trans_complete` tanpa cek commit.
- **`edit_po_qty` (POST):** hanya PO `WAITING IN` yang belum disetujui (N/N, sama dengan tombol Edit PO); id item harus milik PO itu; semua angka dan tanggal divalidasi.
- **Kontrak JSON:** sukses tetap sama; kegagalan `modal_po` dulu `status: 2` (tidak ditangani JavaScript), kini `status: 0` seperti dua penulis lain.
- **GET modal/cetak:** nomor PO divalidasi dan PO harus ada (dulu `$get_status[0]` / `$result[0]` fatal bila tidak ada; nomor mentah disambung ke SQL di `modal_edit_purchase_order`). Cetak PO mencatat history hanya bila PO ada.
- **Celah SQL:** `query_data_json_list_rfq` menyambung `id_supplier`, `category`, `order[0][dir]`, `start`, `length` mentah; `get_kurs` menyambung kode mata uang mentah; `get_add` menulis `id` mentah ke HTML. Kini request DataTables divalidasi (kategori, supplier berpola kode), supplier/kategori di-escape, urutan di-whitelist, `LIMIT` di-cast, kode mata uang di-bind dan `id` harus angka.
- **XSS:** sel daftar RFQ (no RFQ, material, pembuat, mata uang, atribut `value`/`name`) dan nama TOP di `get_add` di-escape.
- **Keputusan izin yang saya ambil (terbuka untuk ditinjau):** buat PO = Add; dua penulis lain = Manage.
- Tidak diubah: `print_po`/`print_po2` di model (tidak lagi dipanggil controller), batas qty `purchase_<id>` terhadap sisa RFQ (UI mengisi default `qty`, sehingga baris yang sebagian sudah di-PO bisa melebihi sisa; membatasinya mengubah alur), `get_name()` yang menyambung id supplier dari DB.

## Pengujian

PHP 8.5.12 XAMPP **dan PHP 7.4.33** (`mbstring` dimuat eksplisit). Tanpa browser dan DB bisnis.

- `metode_pembelian/tests/Batch11_audit_test.php`: **RED** (0 event pada kode lama, dijalankan sebelum edit diterapkan), **GREEN 254 skenario**. Bagian 1a: lima wrapper model (sukses, izin, ditolak, kegagalan, `Error`, writer audit gagal, 400/404, kategori/supplier/permintaan DataTables tidak valid). Bagian 1b: enam GET modal/cetak (valid, lima nomor tidak valid, tidak ada, DELETED menampilkan semua baris, bind), dua penulis POST di controller dengan DB fixture (urutan transaksi, izin, 17 + 13 input tidak valid, tidak ada, status terkunci, begin/status/commit gagal dengan rollback, kegagalan tiap penulisan, id milik PO lain, TOP kosong). Bagian 2: model asli (`query_data_json_list_rfq`, daftar RFQ, `modal_po`, `get_add`, `get_kurs`, `modal_po_save`: urutan transaksi, tracking sesudah commit, 16 input tidak valid, status/qty/supplier campuran, kegagalan tiap penulisan).
- Regresi PASS: `metode_pembelian` Batch7-10, `ros` Batch6/7, `purchase_request` Batch1-6; semua juga PASS di PHP 7.4.33. `php -l` (8.5 dan 7.4) bersih. Fondasi recorder tidak berubah, jadi suite `audit_trail`/`alokasi` tidak diulang.
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live, cetak PDF. Kolom `status`/`status1`/`status2`/`status_apv`/`qty_po`/`deleted` diasumsikan sesuai kode yang ada.

## Risiko dan TODO

- View `Print/print_po_non_material`, `Print/print_po_non_material_new`, `Print/print_po_dotmatrik_non_material` dan `Pembelian/modal_po` tidak ada di repo (sama seperti batch 10); konfirmasi ke produksi.
- User dengan `View` saja tidak bisa lagi membuat PO (butuh `Add`) atau mengedit PO/qty (butuh `Manage`).
- PO yang berstatus lain (sebagian disetujui, selesai, dihapus) tidak lagi bisa diedit lewat permintaan langsung.
- Nomor PO (`MAX`) tanpa lock: dua pembuatan PO bersamaan bisa menghasilkan nomor sama.
- Qty PO belum dibatasi terhadap sisa qty RFQ.
- 28 endpoint `metode_pembelian` sisa (batch 12-14), termasuk penerimaan invoice dan request payment yang terbesar.
