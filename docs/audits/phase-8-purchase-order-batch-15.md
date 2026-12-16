# Audit Trail Fase 8 batch 15 — `save_invoice` (16 Desember 2026)

## Cakupan
`purchase_order_payment/save_invoice` (modul 16/16).

## Implementasi
- Izin `Purchase_Order.Add` (sebelumnya tanpa pengecekan izin). Tanpa nama izin baru; tanpa migrasi.
- Divalidasi sebelum upload dan transaksi: `tipe_req` `dp`/`inc`, field form wajib, angka, baris jurnal, `nomor_po`/`no_po` tanpa kutip (disambung ke SQL), PO/supplier/TOP/incoming harus ada dan TOP milik PO itu.
- 14 jalur `print_r`/`exit` diganti rollback dan JSON `{status: 0}`; `begin`/`commit` diperiksa; sukses dicatat setelah commit.
- Metadata: nomor invoice saja.
- Lampiran `upload_invoice` (disetujui user): hanya `pdf|jpg|jpeg|png|gif|webp|doc|docx|xls|xlsx`; file yang ditolak membatalkan simpan. Diperiksa dengan `CI_Upload` asli: `.php/.phtml/.phar/.html/.svg/.htaccess` dan PHP berekstensi gambar ditolak. `uploads/invoice` masih tanpa `.htaccess`; file lama di server belum diperiksa.

## Pengujian
- `Batch15_audit_test.php`: RED (0 event), lalu GREEN 80 skenario di PHP 8.5.12, termasuk kegagalan di setiap titik tulis.
- Operasi tulis dan respons dibandingkan dengan controller lama (6 varian: DP 75/76/98/lain, IDR, incoming): identik.
- Batch 13-14 PASS. DB, upload asli, form, browser, PHP 7.4.33 tidak diuji.

## Temuan lama (tidak diubah)
- Tidak ada pencegahan simpan ganda: incoming/TOP yang sudah ditagih bisa disimpan lagi dan membuat expense baru.
- Nominal dihitung browser dan tidak dihitung ulang di server.
- Nomor invoice dan jurnal dibuat dari `MAX` tanpa lock.
- File yang sudah terunggah tidak dihapus bila transaksi gagal.
- Cabang retensi (98) tidak memperbarui uang muka PO; detail expense-nya memeriksa variabel header.
