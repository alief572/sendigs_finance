# Audit Trail Fase 10 batch 1 — `incoming_stok` (18 Desember 2026)

## Cakupan (8 dari 35; modul 8/8)
`index`, `data_side_request_material`, `request_stok`, `print_incoming_stok`, `detail`, `detail_purchasing_order`, `pilih_supplier`, `set_jurnal`.

## Implementasi
- Wrapper `audited`: satu event per request; metadata kode transaksi dan aksi; tanpa nama barang, nominal, atau keterangan. Jalur cash memakai hasil `Incoming_cash_model::receive`.
- Jalur legacy `request_stok`: transaksi dimulai sebelum costbook dan price book ditulis (sebelumnya keduanya tersimpan di luar transaksi sehingga tersisa bila penyimpanan gagal); sukses hanya setelah commit; kegagalan menulis costbook/price book membatalkan semuanya. `move_warehouse_stok` tetap dijalankan setelah commit.
- `print_incoming_stok` tidak lagi memanggil `exit`, supaya hasil akhir tercatat.

## Perubahan perilaku (izin dan keamanan)
- Sebelumnya hanya `index` yang berizin. Kini `Incoming_Stok.View` untuk daftar, detail, dan cetak; `Incoming_Stok.Add` untuk simpan; `Incoming_Stok.Add` atau `.Manage` untuk `detail_purchasing_order`, `pilih_supplier`, dan `set_jurnal`.
- Input legacy divalidasi (dokumen, gudang, tanggal, qty angka tidak negatif, minimal satu qty positif); sebelumnya penyimpanan tanpa qty tetap membalas sukses.
- SQL injection ditutup di `detail_purchasing_order` (daftar dokumen), penjumlahan stok per gudang, dan tabel daftar; data tidak ada kini 404 (sebelumnya error).

## Pengujian
- `Batch1_audit_test.php`: RED (0 event), lalu GREEN 346, termasuk kegagalan begin, status, commit, dan insert costbook/price book. `cash_receipt_test.php` dan `schema_check.php` butuh MySQL lokal dan tidak dijalankan; jalur cash tidak diubah.
- Database, browser, PHP 7.4.33 tidak diuji; mPDF memakai kelas tiruan.

## Sebelum deploy
Pemegang `Incoming_Stok.Add`/`.Manage`. Izin di database belum diperiksa.

## Terbuka (bug lama, tidak diubah)
- Jalur legacy tidak memeriksa qty diterima terhadap outstanding PO (jalur cash memeriksanya).
- `move_warehouse_stok` berjalan setelah commit dan kegagalannya tidak membatalkan penerimaan.
- Jurnal dari form diterima apa adanya pada jalur legacy.
