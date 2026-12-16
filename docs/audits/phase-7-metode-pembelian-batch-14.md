# Fase 7 batch 14 — metode_pembelian (10 endpoint: request payment, close PO, non PO)

Tanggal: 16 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 130/138 endpoint (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 64/72). Sisa: batch 15 (8 endpoint approval PO/repeat PO, penutup fase).

| Endpoint | Jenis | Izin |
| --- | --- | --- |
| request_payment | halaman form request payment untuk satu baris TOP | `Metode_Pembelian.View` (baru) |
| request_payment_save | tulis: request baru atau ubah request (bila `id_req` terisi) | `Add` (baru) / `Manage` (edit) (baru) |
| print_request | halaman cetak request payment | `Metode_Pembelian.View` (baru) |
| close_po | halaman form close PO | `Metode_Pembelian.View` (baru) |
| save_close_po | tulis: tutup PO | `Metode_Pembelian.Manage` (baru) |
| approval_non_po | halaman daftar approval/list/pengajuan non PO | `Metode_Pembelian.View` (baru) |
| server_side_app_non_po | DataTables | `Metode_Pembelian.View` (baru) |
| app_non_po | GET = halaman edit/view/approve; POST = simpan edit atau approval | View / `Manage` (baru) |
| get_add_non_po | JSON baris detail | `Metode_Pembelian.View` (baru) |
| expense_non_po | GET = halaman expense report; POST = simpan expense report | View / `Manage` (baru) |

Tidak ada nama izin baru, jadi tidak ada migrasi. Pemanggil: `form_top.php`, `form_request.php`, `purchase_order.php`, `approval_non_po.php`, `app_non_po.php`, `expense_non_po.php`.

## Perubahan dan keputusan

- Enam endpoint (request payment, cetak, close PO, expense) ada di controller; empat (approval, daftar, app, get_add non PO) di model. Pola batch 8-13. Model non PO mendapat `app_non_po_save()` baru untuk penulisan (GET `app_non_po()` kini hanya halaman); keduanya hanya dipanggil controller ini.
- **`request_payment_save`:** izin dipilih menurut isi `id_req` (kosong = Add, terisi = Manage). Validasi: id TOP angka, nomor PO/supplier berpola kode, tanggal `YYYY-MM-DD`, 13 field angka (koma dihapus, kosong = 0), teks dibatasi panjang, `payfor` array angka. Nomor PO di form harus nomor PO baris TOP dan supplier harus supplier PO itu; PO `DELETED` ditolak. **Baris TOP yang sudah `proses_inv = 1` tidak bisa diajukan lagi** (dulu form dikirim ulang membuat request ganda); item yang dibayar harus item PO itu dan belum bernomor request. Pembuatan nomor memakai `All_model->GenerateAutoNumber_YM` di dalam transaksi; bila tidak menghasilkan nomor (`false`), tidak ada yang ditulis. Penulisan: header request, baris TOP, tiap item dibayar — semuanya dicek; `id_penagihan` kini diisi `insert_id()` (dulu hasil `DataSave`, sama nilainya). Edit hanya request berstatus `0` milik baris TOP yang sama (UI tidak pernah mengirim `id_req`, jalur ini hanya bisa dicapai lewat permintaan langsung).
- **`save_close_po`:** hanya PO `IN PARSIAL` atau `WAITING IN` yang sudah disetujui (Y/Y), sama dengan tombol Close PO di daftar; PO yang sudah `CLS` atau berstatus lain ditolak. Dulu PO apa pun (termasuk yang belum disetujui atau dihapus) bisa ditandai `COMPLETE`. Query berubah dari SQL mentah ke `update` ber-`where`; respons `{save: true/false}` dipertahankan. Blok jurnal yang sudah di-komentar dibuang bersama kode lama.
- **Non PO:** `app_non_po` POST (edit atau approval, `sts_app` hanya `Y`/`D`) hanya untuk pengajuan `app_status = 'N'`; `expense_non_po` POST hanya untuk `app_status = 'Y'`; id item harus milik nomor itu; angka/tanggal/teks divalidasi; `approve` hanya `''` atau `approve`. Transaksi terperiksa, history sesudah commit. Nomor non PO dan segmen `approve`/`non_po` pada halaman GET divalidasi (dulu nomor mentah disambung ke SQL dan HTML view); nomor tidak ada = 404 (dulu halaman terbuka dalam mode "Add").
- **Halaman:** akses menu `read` ditolak dicatat `denied` lalu dialihkan ke dashboard (pola batch 10) pada `approval_non_po`, `app_non_po` GET dan `expense_non_po` GET.
- **Celah SQL:** `query_data_json_app_non_po` menyambung `category`, `order[0][dir]`, `start`, `length` mentah; kini kategori di-escape, kolom/arah urut di-whitelist (kolom 0 `nomor`, selain itu `no_non_po`), `LIMIT` di-cast, `tanda` berpola kode. Query halaman request payment/close/print kini memakai bind.
- **XSS:** sel daftar non PO (nomor, departemen, barang, satuan) di-escape dan tautan memakai `rawurlencode`; `get_add_non_po` menerima nomor baris hanya angka.
- **Keputusan izin yang saya ambil (terbuka untuk ditinjau):** request payment baru = Add, edit = Manage; close PO, simpan non PO (edit/approval) dan expense = Manage. Bit menu `approve`/`update` dari `getAcccesmenu()` tetap hanya menyembunyikan tombol di UI.

## Pengujian

PHP 8.5.12 XAMPP **dan PHP 7.4.33** (`mbstring` dimuat eksplisit). Tanpa browser dan DB bisnis.

- `metode_pembelian/tests/Batch14_audit_test.php`: **RED** (0 event pada kode lama), **GREEN 260 skenario**. Bagian 1a: lima wrapper model (sukses, izin, ditolak, kegagalan, `Error`, writer audit gagal, 400/404, akses menu ditolak, kategori/`tanda`/permintaan DataTables tidak valid). Bagian 1b: halaman GET (render, bind, nomor tidak valid, tidak ada, akses menu, izin, kegagalan), `request_payment_save` baru dan edit (urutan penulisan, isi header, 16 input tidak valid, tidak ada, terkunci, PO/supplier tidak cocok, item bukan milik PO atau sudah dibayar, tanpa nomor, kegagalan tiap penulisan dengan rollback), `save_close_po` (empat status terkunci, kegagalan), `expense_non_po` (12 input tidak valid, terkunci, id item). Bagian 2: model non PO asli (urutan transaksi, isi header/detail untuk edit dan approve, `Y`/`D`, 20 input tidak valid, terkunci, id item, kegagalan, escape sel, tautan).
- Regresi PASS: `metode_pembelian` Batch7-13, `ros` Batch6/7, `purchase_request` Batch1-6; semua juga PASS di PHP 7.4.33. `php -l` (8.5 dan 7.4) bersih. Fondasi recorder tidak berubah, jadi suite `audit_trail`/`alokasi` tidak diulang.
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live. Kolom `proses_inv`, `status_pay`, `app_status`, `status_po` dan tabel `purchase_order_request_payment_nm` diasumsikan sesuai kode yang ada; `GenerateAutoNumber_YM` disimulasikan.

## Risiko dan TODO

- Nilai uang pada request payment (`nilai_po`, `nilai_total`, `request_payment`, dst.) dihitung di browser dan dipercaya server; hanya bentuknya (angka) yang divalidasi, tidak dihitung ulang. Menghitung ulang butuh aturan bisnis yang belum didefinisikan.
- User dengan `View` saja tidak bisa lagi membuat request payment atau mengubah/menyetujui non PO (butuh `Add`/`Manage`).
- PO yang belum disetujui atau berstatus lain tidak lagi bisa ditutup lewat permintaan langsung; request payment untuk baris TOP yang sudah diajukan ditolak.
- `GenerateAutoNumber_YM` memperbarui `ms_generate` tanpa cek hasil (kode `All_model` tidak diubah); kegagalan penulisan itu tidak terdeteksi.
- Segmen `tanda` pada `approval_non_po` hanya dibatasi karakter, nilai tak dikenal tetap diperlakukan sebagai "Pengajuan" (perilaku lama).
- View `Pembelian/approval_non_po`, `Pembelian/app_non_po` tidak ada di repo (konfirmasi ke produksi); view `form_request`, `expense_non_po` menampilkan beberapa nilai tanpa escape (di luar cakupan).
- 8 endpoint `metode_pembelian` sisa (batch 15), lalu penutupan Fase 7.
