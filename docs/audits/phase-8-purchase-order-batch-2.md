# Audit Trail Fase 8 batch 2 — `purchase_order` 10 endpoint baca/cetak (16 Desember 2026)

## Cakupan
`viewBentuk`, `addPenawaran`, `addPurchaseOrder`, `proses`, `view_po`, `add_top_po`, `close_po_modal`, `PrintHeader1`, `PrintHeader`, `PrintH`.

## Implementasi
- Pola batch 1: wrapper `auditedPage` + method privat `render*`; query dan view tidak diubah.
- Izin `Purchase_Order.View`; tiga endpoint cetak tetap `Purchase_Order.Manage`. `proses`, `view_po`, `add_top_po`, `close_po_modal` sebelumnya tanpa pengecekan izin.
- `proses` (`?param=`), `view_po`, `PrintH`, `PrintHeader`, `PrintHeader1` menolak (400) nilai berisi kutip/backslash; `proses` juga menolak param kosong atau bukan string.
- Data tidak ditemukan (`view_po`, `close_po_modal`, ketiga cetak) kini 404 (status saja untuk AJAX).
- Tidak ada izin baru, sehingga tidak ada migrasi.

## Pengujian
- `Batch2_audit_test.php`: RED (0 event), lalu GREEN 66 skenario di PHP 8.5.12 dan 7.4.33; batch 1 tetap 58 PASS. Lint dan diff-check bersih.
- DB, view, model, dan PDF adalah fixture. SQL, view asli, html2pdf, dan browser tidak diuji.

## Catatan dan temuan lama
- `proses` dipanggil juga dari `incoming/views/index_jurnal_incoming.php`; pemakai halaman itu butuh `Purchase_Order.View`.
- `viewBentuk` memakai `Bentuk_model` yang tidak dimuat, sehingga gagal (tercatat `failed`); view `view_bentuk`, `AddPenawaran`, `PrintHeader` tidak ada di modul.
- `PrintH` membaca tabel lama `master_supplier`.
