# Audit Trail Fase 10 batch 2 — `incoming_departemen` (18 Desember 2026)

## Cakupan (14 dari 35; modul 14/14)
Sisi departemen: `index`, `server_side_incoming`, `query_data_json_incoming`, `modal_incoming`, `process_incoming`, `modal_detail`, `print_incoming_dept`, `get_list_po_depart`. Sisi asset: `asset`, `server_side_incoming_asset`, `query_data_json_incoming_asset`, `modal_incoming_asset`, `process_incoming_asset`, `print_incoming_assets`.

Batch ini 14 endpoint, melebihi batas 10 per batch, karena seluruhnya satu controller dan penulis departemen dan asset berbagi helper transaksi; tes dan laporan tetap satu.

## Implementasi
- Wrapper `audited`: satu event per request; metadata kode transaksi, aksi, dan jumlah baris; tanpa nama barang, keterangan, atau nominal. Pemeriksaan menu lama (`getAcccesmenu`) dipindah supaya penolakannya tercatat sebelum redirect.
- `process_incoming` dan `process_incoming_asset`: `trans_begin` dan hasil commit diperiksa; sukses hanya setelah commit. Pada jalur asset, `asset_new` sebelumnya ditulis di luar transaksi dan tertinggal bila penyimpanan gagal; kini di dalam transaksi. Jurnal asset tetap dibuat setelah commit.

## Perubahan perilaku (izin dan keamanan)
- Sebelumnya tanpa izin sama sekali. Kini sisi departemen: `Incoming_Departemen.View` (daftar, detail, cetak), `.Add` (simpan), `.Add` atau `.Manage` (form dan daftar dokumen); sisi asset memakai `Incoming_Asset.*` dengan pola yang sama; `modal_detail` menerima View salah satunya.
- Input divalidasi: dokumen, tanggal, `adjustment` harus `IN` (sebelumnya nilai lain membalas sukses tanpa menulis), qty angka tidak negatif dan minimal satu positif, id numerik.
- Upload dokumen dibatasi jenisnya (pdf, office, gambar, zip); sebelumnya semua jenis.
- SQL injection ditutup di daftar server-side (`no_po`, `gudang`, urutan, halaman), `modal_detail`, dan `get_list_po_depart`. `query_data_json_incoming` dan `query_data_json_incoming_asset` tidak lagi dapat dipanggil dari URL.
- Kode transaksi tidak ada kini 404 (sebelumnya error); kegagalan insert tidak lagi mencetak error database lalu `exit`.

## Pengujian
- `Batch2_audit_test.php`: RED (0 event), lalu GREEN 591, termasuk kegagalan begin, status, commit, dan tiap insert. Database, browser, PHP 7.4.33 tidak diuji; mPDF dan jurnal memakai kelas tiruan.

## Sebelum deploy
Pemegang `Incoming_Departemen.*` dan `Incoming_Asset.*`. Izin di database belum diperiksa.

## Terbuka (bug lama, tidak diubah)
- Qty diterima tidak dibandingkan dengan outstanding PO; penerimaan berulang dapat melebihi pesanan.
- Pada penerimaan departemen, status header PO tidak diperbarui (sudah dimatikan di kode lama).
- `print_incoming_assets` memuat view `Print/print_incoming_assets` yang tidak ada di modul ini.
- Nama pengguna diambil dari kunci sesi `ORI_User` yang sudah tidak dipakai di tempat lain.
