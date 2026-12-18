# Audit Trail Fase 11 batch 3 — outgoing_stok_atk baca, cetak, dan edit request (18 Desember 2026)

8 endpoint: `index`, `data_side_request_material`, `export_excel`, `server_side_request_produksi`, `data_side_spk_material`, `print_spk`, `print_spk_request`, `modal_request_edit` (detail dan simpan). Fase 11: 25/29. Sisa batch 4: `request`, `request_to_subgudang`, `add`, `kurang_stock` (penulis stok).

## Perubahan
- Satu event per request lewat recorder opt-in; sukses hanya dicatat setelah hasil akhir diketahui. Penolakan izin, input tidak sah, tidak ditemukan, dan exception tercatat dengan alasan. Metadata hanya kode transaksi (`TRMyymmNNNN`), jumlah baris, dan jenis aksi; tanpa qty, PIC, atau keterangan.
- **Daftar utama melaporkan kegagalan jujur:** model `data_side_request_material` menangkap error query dan membalas JSON `error` dengan HTTP 200. Sebelumnya itu terlihat sukses; kini dicatat `failed` (`query_failed`). Respons ke pengguna tidak berubah.
- **Ekspor:** berkas dibangun penuh sebelum sukses dicatat; kegagalan dicatat (`export_failed`) sebelum `show_error` mengakhiri request. Jumlah baris tercatat.
- **`modal_request_edit` simpan (POST) kini wajib `Outgoing_Stok_ATK.Manage`.** Sebelumnya tanpa izin sama sekali. Perbaikan lain pada jalur ini:
  - `update_batch ... by id` tidak dibatasi ke transaksi yang dimaksud, sehingga baris detail transaksi lain bisa diubah dengan mengirim `id` milik mereka. Kini setiap `id` harus milik `kode_trans` itu.
  - Barang (untuk konversi) diambil dari baris detail di database, bukan dari kiriman form.
  - Transaksi yang sudah dikonfirmasi (`checked = 'Y'`) ditolak (`locked`); form sudah menampilkannya read-only, tetapi server tidak menegakkannya.
  - Hanya transaksi kategori `outgoing stok` yang bisa diedit; sebelumnya transaksi kategori apa pun (termasuk adjustment) bisa.
  - Qty harus angka 0..12 digit (maks. 4 desimal), minimal satu baris qty > 0 (sebelumnya semua qty nol mengosongkan total header), keterangan teks maks. 500.
  - Transaksi memakai `trans_begin` dan sukses hanya setelah commit; sebelumnya `trans_start/complete` lalu `trans_commit` tambahan dan sukses dicatat tanpa memeriksa commit.
- `modal_request_edit` (detail), `print_spk_request`, `print_spk`: kode divalidasi (alfanumerik, `_`, `-`, maks. 64), tidak ditemukan dijawab 404 (sebelumnya error PHP `Undefined array key 0`), transaksi dibatasi ke kategori `outgoing stok`.
- **`data_side_spk_material`:** model modul ini tidak punya method itu (sisa salinan modul mixing; tabel Non-Mixing yang memakainya sudah di-comment di `index.php`), sehingga memanggilnya fatal error. Kini dijaga `method_exists` dan dijawab 404 (`not_available`) setelah cek izin View.
- **Izin:** semua endpoint wajib View; `server_side_request_produksi` menerima View atau Add (dipakai form request). Sebelumnya `data_side_request_material`, `server_side_request_produksi`, `data_side_spk_material`, `print_spk`, `print_spk_request`, dan `modal_request_edit` tanpa pengecekan izin.
- **SQL injection dan XSS:** `server_side_request_produksi` menyisipkan kolom urut, arah urut, dan `LIMIT` mentah dari request; kini dinormalkan (kolom di luar rentang jatuh ke `nomor`, `LIMIT` 1..1000). Nama barang, kode, satuan, dan kategori yang ditulis ke atribut `value='...'` dan sel HTML kini di-escape.
- Tanpa migrasi; nama izin sudah ada.

## Pengujian (PHP 8.5.12)
- `outgoing_stok_atk/tests/Batch3_audit_test.php`: RED terhadap kode HEAD (0 event pada `index`), GREEN 354 pemeriksaan: izin per endpoint (tanpa izin, tiap izin yang cukup, View saja tidak boleh menyimpan), writer audit gagal/exception, exception bisnis per endpoint, kegagalan commit/status/update/update_batch/exception tengah transaksi (rollback, tanpa riwayat, tanpa sukses), 13 input simpan tidak sah termasuk `id` detail milik transaksi lain, transaksi terkunci dan tidak ada, segmen URL berisi injeksi, binding `get_where`, order/limit aman, escape HTML, metadata tanpa nominal.
- `Export_controller_test.php` diberi stub `has_permission()` (mengembalikan `false` agar alur tetap melewati `auth->restrict()`); asersinya tidak diubah.
- Regresi: `Export_controller_test` 14, `Export_test` 103, `Index_test` 85, `Index_view_test` 9, `Detail_view_test` 11, `Index_client_test.js` 13, `stok_gudang_barang/Batch1_audit_test` 350, `adjustment_stock/Batch2_audit_test` 448, `incoming_asset/Batch3_audit_test` 558 — semua PASS. `Export_controller_test` dan `Export_test` perlu `php -d extension=zip` (ekstensi `zip` belum aktif di PHP CLI lokal; masalah lingkungan, bukan kode).
- Tidak dijalankan: DB asli, browser, berkas Excel dan tampilan cetak sungguhan (view dan PHPExcel dimock di tes batch ini; workbook asli diuji oleh tes ekspor lama).

## Terbuka
- Manifest lama tidak mencatat `export_excel`; kini ditambahkan (modul 12 endpoint).
- Edit request (`modal_request_edit` POST) hanya mengubah qty di dokumen, tidak menyentuh stok; stok berkurang di `kurang_stock` (batch 4). Jalur edit tidak dapat dicapai dari UI saat ini (daftar hanya menampilkan tombol `detail`), tetapi tetap rutable, sehingga diamankan.
- `print_spk` dan `request_to_subgudang` memakai tabel `so_internal*` milik alur mixing; tampaknya sisa salinan modul. Tidak diubah di luar pengamanan.
- N+1 query HRIS per baris daftar dan dua kueri hitung pada `query_data_request_produksi` dibiarkan.

## Sebelum deploy
Cek pemegang `Outgoing_Stok_ATK.Manage` (kini diperlukan untuk menyimpan edit request) dan pastikan pengguna daftar/cetak memegang `Outgoing_Stok_ATK.View`: endpoint daftar, cetak, dan modal sebelumnya terbuka tanpa izin.
