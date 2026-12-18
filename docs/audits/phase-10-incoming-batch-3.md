# Audit Trail Fase 10 batch 3 — `incoming_asset` (18 Desember 2026)

## Cakupan (13 dari 35; modul 13/13)
`departemen`, `server_side_incoming`, `query_data_json_incoming`, `modal_incoming`, `process_incoming`, `modal_detail`, `print_incoming_dept`, `asset`, `server_side_incoming_asset`, `query_data_json_incoming_asset`, `modal_incoming_asset`, `process_incoming_asset`, `print_incoming_assets`.

Batch ini 13 endpoint, melebihi batas 10 per batch, karena seluruhnya satu controller dengan penulis yang berbagi helper; tes dan laporan tetap satu.

## Implementasi
- Wrapper `audited` seperti batch 2; `process_incoming_asset` membalas angka mentah `1`/`0` sehingga `0` diperlakukan sebagai penolakan. Satu event per request; tanpa nama barang, keterangan, atau nominal.
- `process_incoming` dan `process_incoming_asset`: `trans_begin` dan hasil commit diperiksa; sukses hanya setelah commit. `asset_new` kini ditulis di dalam transaksi (sebelumnya di luar). Kegagalan insert tidak lagi mencetak error database lalu `exit` (sebelumnya meninggalkan transaksi tergantung).

## Perubahan perilaku (izin dan keamanan)
- Sebelumnya tanpa izin sama sekali. Kini sisi departemen memakai `Incoming_Departemen.View/Add/Manage` dan sisi asset `Incoming_Asset.View/Add/Manage`; `modal_detail` menerima View salah satunya.
- Input divalidasi (dokumen, tanggal, `adjustment` harus `IN`, qty angka tidak negatif dan minimal satu positif, id numerik); upload dibatasi jenisnya.
- SQL injection ditutup di daftar server-side, `modal_detail`, dan helper `query_data_json_*` (tidak lagi publik). Kode transaksi tidak ada kini 404; kode tidak sah ditolak sebelum cetak.

## Pengujian
- `Batch3_audit_test.php`: RED (0 event), lalu GREEN 558. Seluruh suite Fase 9-10 PASS. Database, browser, PHP 7.4.33 tidak diuji; mPDF dan jurnal memakai kelas tiruan.

## Sebelum deploy
Pemegang `Incoming_Departemen.*` dan `Incoming_Asset.*`. Izin di database belum diperiksa.

## Terbuka (bug lama, tidak diubah)
- Qty diterima tidak dibandingkan dengan outstanding PO.
- Controller ini adalah salinan lama dari `incoming_departemen` yang memakai tabel `tran_po_header` dan `tran_po_detail`; hanya menu `incoming_asset/asset` yang dipakai. Pertimbangkan menghapus bagian departemen.
- `print_incoming_assets` memakai pustaka mPDF lama dan `$this->mpdf` yang tidak konsisten; tidak diperbaiki.
