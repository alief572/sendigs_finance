# Fase 7 batch 8 — metode_pembelian (10 endpoint RFQ)

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 80/138 endpoint (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 14/72). Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Endpoint | Jenis | Izin |
| --- | --- | --- |
| server_side_rfq, server_side_list_pr | DataTables | `Metode_Pembelian.View` (baru) |
| add_rfq, print_rfq | halaman, cetak | `Metode_Pembelian.View` (baru) |
| modal_detail_rfq, modal_edit_rfq | modal baca | `Metode_Pembelian.View` (baru) |
| modal_edit_rfq_print | GET = modal (View); POST = simpan cetak (Manage) | View / `Manage` (baru) |
| save_rfq | tulis (pengelompokan PR) | `Metode_Pembelian.Add` (baru) |
| update_rfq | tulis (ganti header/detail RFQ) | `Metode_Pembelian.Manage` (baru) |
| cancel_sebagian_rfq | tulis (batalkan sebagian) | `Metode_Pembelian.Manage` (baru) |

Tidak ada nama izin baru, jadi tidak ada migrasi. Sebelumnya hanya `pr` yang memanggil `auth->restrict`; sebagian method model juga memanggil helper menu lama `getAcccesmenu()` (lihat risiko). Pemanggil semua endpoint ini adalah halaman `rfq.php`/`add_rfq.php` di modul yang sama (menu `Metode_Pembelian.View`). Model RFQ tidak dipanggil dari modul lain.

## Perubahan dan keputusan

- **Struktur:** controller memakai `auditedPage` untuk halaman/modal/DataTables dan `auditedModelWrite` baru untuk penulis yang dikerjakan model. Model tetap merespons (echo JSON/view) seperti dulu dan kini **mengembalikan** ringkasan hasil (`reason`, `id`, `row_count`) yang dicatat controller. Metadata: `id`, `row_count`, `reason`, `outcome`. Recorder/logger bersama tidak diubah.
- **Celah SQL (tinggi):** `query_data_json_rfq` menyambung `category`, `order[0][dir]`, `start`, dan `length` mentah ke SQL (`AND a.category='" . $category . "'`), `query_data_json_list_pr` menyambung `start`/`length`, dan beberapa fungsi menyambung `no_rfq` dari URL/DB ke SQL. Kini: request DataTables divalidasi di controller (kategori dari dropdown masing-masing, kolom/arah/start/length/draw/pencarian), model meng-escape kategori dengan `db->escape()`, whitelist kolom/arah urut, cast `LIMIT`; `modal_detail_rfq`, `modal_edit_rfq_print` (GET), `modal_edit_rfq`, `cancel_sebagian_rfq`, `update_rfq`, dan sub-kueri daftar RFQ memakai bind atau `where_in`. Nomor RFQ/PR dari URL harus berpola kode (`A-Za-z0-9_-./`, maks. 64).
- **XSS:** nama supplier, material, `updated_by`, nomor RFQ/PR, label status, dan atribut `data-*` di daftar RFQ dan daftar PR di-escape (nama material di-uppercase dulu baru di-escape).
- **Penulis, semuanya bertransaksi terperiksa:**
  - `save_rfq` (pengelompokan PR ke PO/Non-PO/Cash): `check` wajib array tidak kosong berisi kode valid, `trans_begin`, update per PR dicek, `trans_status`, `trans_commit()` dicek, baru kemudian tracking per PR ditulis (sebelumnya `trans_start/trans_complete` tanpa cek commit dan status sukses dilaporkan bahkan untuk pilihan kosong). Kategori non-skalar dilewati, bukan `TypeError`. Kontrak `{pesan, status}` (gagal = status 2) dipertahankan.
  - `modal_edit_rfq_print` (POST): `no_rfq` valid dan ada; kolom teks maks. 1000 karakter; update ter-scope ke RFQ itu; history hanya setelah commit.
  - `update_rfq`: validasi lengkap sebelum menulis, RFQ harus ada dan **masih terbuka** (`sts_ajuan = OPN` dan `sts_process = N`, sama dengan kondisi tombol edit di UI); supplier dan detail PR diperiksa sebelum header/detail lama dihapus (dulu supplier atau PR tidak dikenal menyebabkan penghapusan lalu `insert_batch` kosong/Error); daftar PR memakai `where_in` (sebelumnya `IN ('..')` disambung dari input).
  - `cancel_sebagian_rfq`: ketiga parameter URL valid, item RFQ harus ada, dua update dalam satu transaksi dicek.
- **`print_rfq`:** memakai `include_once` (sebelumnya `include`, yang menyebabkan "Cannot redeclare print_rfq" bila dipanggil dua kali dalam satu proses). Berkas cetak `application/views/Print/print_rfq_ast_rtn.php` **tidak ada di repo**, sehingga endpoint ini gagal sebagaimana adanya; kegagalannya tercatat `exception`.
- **Keputusan izin yang saya ambil (terbuka untuk ditinjau):** `update_rfq`, `cancel_sebagian_rfq`, dan `modal_edit_rfq_print` (simpan) = Manage (operasi ubah); `hapus_rfq` di batch 9 akan = Delete. User yang hanya punya `Add` atau `View` tetapi memakai tombol edit di daftar RFQ akan ditolak.
- Tidak diubah: `exit()` pada jalur non-AJAX `save_rfq` (recorder mencatatnya sebagai kejadian terputus), logika generate nomor non-PO (`generate_no_pr_non_po`), tautan cetak lama `pembelian/print_rfq/` di daftar (rute modul lain; hanya di-`rawurlencode`).

## Pengujian

PHP 8.5.12 XAMPP **dan PHP 7.4.33** (`mbstring` dimuat eksplisit). Tanpa browser dan DB bisnis.

- `metode_pembelian/tests/Batch8_audit_test.php`: **RED** (0 event), **GREEN 187 skenario**.
  - Bagian 1 (controller + recorder asli, model palsu): tiap endpoint sukses dan izin yang tepat, ditolak sebelum kerja apa pun, kegagalan model diaudit dan diteruskan, `Error` (helper hilang) tercatat `exception`, writer audit gagal tidak mengubah respons, penolakan input/404 untuk halaman (400/404) vs penulis (`rejected`, tanpa menggandakan respons model), POST/GET `modal_edit_rfq_print`, kategori yang diterima/ditolak per DataTables, 14 bentuk request tidak valid.
  - Bagian 2 (`Metode_pembelian_model` asli, DB fixture): kategori di-escape dan whitelist `ORDER BY`/cast `LIMIT`; sel di-escape; jumlah baris; bind nomor RFQ; `save_rfq` (urutan begin/update/commit lalu tracking, 6 input tidak valid, 4 jalur gagal dengan rollback tanpa tracking, kategori array); `modal_edit_rfq_print` (simpan huruf kecil, history, validasi, tidak ada, gagal); `update_rfq` (urutan transaksi, scope hapus, `where_in`, history/tracking sesudah commit, 7 input tidak valid, RFQ tidak ada/terkunci/sudah diproses, supplier atau PR tidak dikenal tanpa menghapus apa pun, kegagalan dengan rollback); `cancel_sebagian_rfq` (dua update ter-scope, validasi, tidak ada, kegagalan); `print_rfq` (dua kali dalam satu proses, validasi).
- Regresi PASS: `metode_pembelian` Batch7 (53) setelah refaktor validator DataTables, `ros` Batch6/7, `purchase_request` Batch1-6, `audit_trail` 7 suite, `alokasi` Batch1 80, `alokasi_kalibrasi` Batch3 37, `Penampung_audit_test` 44. Semua tes batch Fase 7 PASS juga di PHP 7.4.33. `php -l` (8.5 dan 7.4) bersih. Drift manifest: 72 method rutable cocok (nama, baris, SHA-256).
- Tidak dijalankan: jalur `exit` non-AJAX `save_rfq`, `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live, cetak PDF nyata. Model hanya teruji dengan DB fixture; kolom `sts_ajuan`/`sts_process`, `deleted`, dan tabel tracking diasumsikan sesuai kode yang ada.

## Risiko dan TODO

- **`getAcccesmenu()` dan berkas cetak tidak ditemukan di repo.** `get_data_json_rfq` dan `index_rfq` memanggil `getAcccesmenu()`; `print_rfq` memuat `Print/print_rfq_ast_rtn.php`. Bila keduanya memang tidak ada di server, daftar RFQ, halaman RFQ, dan cetak RFQ fatal sebelum perubahan ini maupun sesudahnya; kegagalan kini tercatat sebagai `exception`. Perlu dikonfirmasi apakah keduanya ada di lingkungan produksi.
- `update_rfq` kini menolak RFQ yang bukan `OPN`/`N`; bila ada alur yang mengedit RFQ non-terbuka lewat permintaan langsung, alur itu berhenti.
- User yang memakai tombol edit/simpan cetak/batal sebagian hanya dengan `View` atau `Add` ditolak (butuh `Manage`).
- Tracking (`insert_tracking_pr`) tetap ditulis setelah commit dan di luar transaksi; kegagalannya tidak membatalkan hasil bisnis (perilaku lama).
- 58 endpoint `metode_pembelian` sisa belum diinstrumentasi (batch 9-14), termasuk penulis PO/invoice/request payment yang besar.
