# Fase 7 batch 13 — metode_pembelian (4 endpoint: penerimaan invoice PO)

Tanggal: 16 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 120/138 endpoint (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 54/72). Sisa: batch 14 (10 endpoint request payment/close PO/non-PO) dan batch 15 (8 endpoint approval PO/repeat PO, penutup fase).

| Endpoint | Jenis | Izin |
| --- | --- | --- |
| invoice_receive | halaman form receive invoice untuk satu baris TOP | `Metode_Pembelian.View` (baru) |
| invoice_receive_top | halaman form invoice sesuai incoming untuk satu PO | `Metode_Pembelian.View` (baru) |
| receive_invoice_save | tulis: simpan invoice pada baris TOP + posting jurnal | `Metode_Pembelian.Manage` (baru) |
| receive_invoice_top_save | tulis: baris TOP baru dari invoice + posting jurnal | `Metode_Pembelian.Add` (baru) |

Tidak ada nama izin baru, jadi tidak ada migrasi. Seluruh kode ada di controller; model tidak diubah. Pemanggil: `form_top.php`, `form_receive_invoice.php`, `form_receive_invoice_top.php`.

## Perubahan dan keputusan

- **Dua penulis memposting jurnal**, jadi urutannya dibaca dan dipertahankan: update `warehouse_adjustment` → (bila total > 0) `jurnaltras` → baris `jurnal` + header `javh` di DB akuntansi (`DBACC`) → update/insert `billing_top`. Pembentukan baris jurnal (parameter 1-4) dipindah ke `invoiceJournalLines` dan posting ke `postInvoiceJournal`; isi baris sama dengan kode lama.
- **Transaksi terperiksa:** `trans_begin`, setiap tulis (termasuk tiap update `warehouse_adjustment`, `jurnaltras`, tiap baris `jurnal`, `javh`, `billing_top`) dicek, `trans_status` dan `trans_commit()` dicek, rollback bila gagal; history hanya sesudah commit. Sebelumnya `trans_start/trans_complete` tanpa cek commit dan `All_model->dataUpdate` yang tidak mendeteksi kegagalan.
- **Validasi:** id TOP angka, nomor PO berpola kode, total/PPN/potongan DP numerik tidak negatif (koma dihapus), tanggal terima `YYYY-MM-DD` valid, nomor invoice wajib (maks. 255), teks maks. 255, daftar `kode_trans` array maks. 1000 berisi kode ≤ 64 karakter.
- **Keterkaitan data:** `receive_invoice_save` menolak bila nomor PO di form berbeda dari nomor PO baris TOP (jurnal dulu bisa diposting atas PO lain); jenis jurnal (`group_top` = uang muka → `JV053`, selain itu `JV041`) kini dibaca dari baris TOP, bukan dari input form. Incoming (`kode_trans`) yang dicentang harus milik PO itu dan belum terpasang ke invoice lain (boleh yang terpasang ke invoice yang sama saat edit).
- **Status terkunci:** baris TOP yang sudah diajukan pembayarannya (`proses_inv = 1`, tombol Receive di form TOP dinonaktifkan) dan PO `DELETED` ditolak (`locked`); baris TOP/PO yang tidak ada = `not_found`.
- **Halaman:** akses menu `read` yang ditolak dicatat `denied` lalu diarahkan ke dashboard (pola batch 10); id/nomor tidak valid = 400, baris tidak ada = 404. Query memakai bind (dulu id dan nomor PO disambung mentah ke SQL).
- **Kontrak JSON** dipertahankan (`status` 1 sukses, `2` gagal, dengan `id`).
- **Perbaikan kecil yang saya ambil (mohon ditinjau):** `receive_invoice_top_save` dulu mengisi `warehouse_adjustment.id_invoice` dengan nilai kembalian `insert()` (`true`, tersimpan sebagai 1), bukan id baris TOP baru; kini memakai `insert_id()`. `invoice_receive` membaca `id_invoice` sebagai id baris TOP, sehingga kode lama jelas keliru. Data lama dengan `id_invoice = 1` tidak disentuh.
- **Kategori baris TOP baru** diambil dari header PO, bukan dari input form tersembunyi.
- **Keputusan izin yang saya ambil (terbuka untuk ditinjau):** simpan invoice pada baris yang ada = Manage; membuat baris invoice baru = Add.

## Temuan yang dipertahankan (butuh keputusan Anda)

- **`receive_invoice_top_save` tidak memposting baris jurnal ke DB akuntansi:** kode lama mengosongkan daftar baris (`$det_Jurnaltes1 = array();`) tepat sebelum loop `jurnal`, sehingga hanya `jurnaltras` dan header `javh` (jumlah 0, tanpa detail) yang tertulis, dan satu nomor JV terpakai. Terlihat seperti sisa nonaktifasi sementara. Perilaku ini dipertahankan dan diuji apa adanya; perlu keputusan apakah baris jurnal harus diposting seperti di `receive_invoice_save`.
- **Nomor JV tidak ikut rollback:** `Jurnal_model::get_Nomor_Jurnal_Sales` menaikkan urutan di koneksi akuntansi terpisah; transaksi yang dibatalkan meninggalkan celah nomor.
- **Tidak ada pencegahan posting ganda:** menyimpan ulang invoice yang sama (edit, atau kirim ganda) memposting jurnal lagi. UI memang mengizinkan edit invoice; belum diubah karena menyangkut kebijakan akuntansi.
- Nomor jurnal staging `jurnaltras` memakai `rand(100, 999)` (perilaku lama).

## Pengujian

PHP 8.5.12 XAMPP **dan PHP 7.4.33** (`mbstring` dimuat eksplisit). Tanpa browser, DB bisnis, maupun DB akuntansi.

- `metode_pembelian/tests/Batch13_audit_test.php`: **RED** (0 event pada kode lama), **GREEN 99 skenario** dengan controller asli, recorder asli, dan DB fixture. Halaman: render, nomor tidak valid, akses menu ditolak, tidak ada, izin, kegagalan, writer audit gagal, bind. Penulis: urutan transaksi dan penulisan, isi baris jurnal (debit 1000 / kredit 1100 / PPN 100), header `javh`, jenis jurnal dari baris TOP, total nol tanpa jurnal, 19 + 11 input tidak valid, status terkunci, PO/TOP tidak ada, PO tidak cocok, incoming bukan milik PO atau sudah terpasang, begin/status/commit gagal dengan rollback, kegagalan tiap penulisan, id baris TOP baru untuk `id_invoice`.
- Regresi PASS: `metode_pembelian` Batch7-12, `ros` Batch6/7, `purchase_request` Batch1-6; semua juga PASS di PHP 7.4.33. `php -l` bersih. Fondasi recorder tidak berubah, jadi suite `audit_trail`/`alokasi` tidak diulang.
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live. Tabel `master_oto_jurnal_detail`, `jurnal`, `javh` di DB akuntansi hanya disimulasikan; kolom `proses_inv`, `group_top`, `no_ipp`, `id_invoice` diasumsikan sesuai kode yang ada.

## Risiko dan TODO

- User dengan `View` saja tidak bisa lagi menyimpan invoice (butuh `Manage` atau `Add`).
- Edit invoice pada baris TOP yang sudah `proses_inv = 1` ditolak.
- Konfirmasi atau perbaiki temuan `receive_invoice_top_save` di atas sebelum rilis; periksa juga data `warehouse_adjustment.id_invoice = 1` dari penyimpanan lama.
- View `form_receive_invoice*` menampilkan nilai invoice tanpa escape (di luar cakupan batch ini).
- 18 endpoint `metode_pembelian` sisa (batch 14-15).
