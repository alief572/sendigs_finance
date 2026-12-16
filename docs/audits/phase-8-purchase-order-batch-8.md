# Audit Trail Fase 8 batch 8 — `purchase_order` penulis pertama (16 Desember 2026)

## Cakupan
`getPR`, `process_do` (baca); `po_input_notes`, `add_checked_pr`, `del_checked_pr`, `clear_checked_pr`, `close_po` (tulis).

## Implementasi
- Helper baru `auditedWrite`, `transact`, `postText`, `rejectWrite`. Sukses dicatat hanya setelah commit; reason `begin_failed/write_failed/commit_failed/invalid_input/not_found/exception`.
- Izin mengikuti tombol di halaman PO: catatan dan pilihan PR = `Purchase_Order.Manage`, `close_po` = `Purchase_Order.Delete`; `getPR` = View gabungan (lookup bersama); `process_do` = View. Semuanya sebelumnya tanpa pengecekan.
- Validasi input sebelum menulis; `po_input_notes` dan `close_po` menolak PO yang tidak ada; `add_checked_pr` yang sudah ada dicatat `unchanged`; `clear_checked_pr` kini bertransaksi.
- `getPR`: `id_suplier` berkutip ditolak, opsi di-escape. Metadata tanpa catatan atau alasan penutupan.
- Bentuk respons tidak berubah; `po_input_notes`/pilihan PR yang tidak valid kini 400/404.

## Migrasi (belum dijalankan)
`purchase_order/migrations/001_grant_purchase_order_add_manage_delete.sql`: membuat izin yang belum ada. Secara bawaan hanya mewariskan dari View izin yang belum punya pemegang sama sekali; `@warisi_semua = 1` mewariskan ketiganya ke semua pemegang View. Jalankan query "PERIKSA DULU" lebih dulu.

## Pengujian
- `Batch8_audit_test.php`: RED (0 event), lalu GREEN 68 skenario di PHP 8.5.12 dan 7.4.33; batch 1-7 PASS; `audit_trail` Recorder/Logger/Legacy PASS. Lint dan diff-check bersih.
- DB fixture transaksional; SQL, migrasi, dan browser tidak diuji.

## Catatan
- `po_input_notes` tidak punya pemanggil di view.
- `close_po` masih bisa menimpa alasan PO yang sudah ditutup (perilaku lama).
