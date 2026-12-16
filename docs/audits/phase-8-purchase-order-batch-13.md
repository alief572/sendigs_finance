# Audit Trail Fase 8 batch 13 — `closed_po` dan `purchase_order_payment` baca (16 Desember 2026)

## Cakupan
- `closed_po` (2/2): `index`, `view_po` — `Closed_PO.View`.
- `purchase_order_payment` (8/16): `index`, `checkbx`, `req_app`, `req_inc_app`, `view`, `view_inc`, `check_list_inc`, `checkCheckedInv` — `Purchase_Order.View` (izin yang dideklarasikan controller).

Semua endpoint baca. Tidak ada migrasi.

## Perubahan perilaku
- `view_po` dan 7 endpoint payment selain `index` sebelumnya tanpa pengecekan izin.
- `view_po` dan `req_inc_app` menyambung input ke SQL; input berkutip/backslash kini 400.
- Input wajib yang hilang/tidak dikenal 400; PO/TOP/invoice/incoming tidak ada 404 (endpoint AJAX tanpa body).
- `view_po` tanpa `?param` tidak lagi memunculkan warning.
- Metadata hanya nomor dokumen/id.

## Pengujian
- `purchase_order_payment/tests/Batch13_audit_test.php`: RED (0 event), lalu GREEN 112 skenario di PHP 8.5.12. Lint dan diff-check bersih.
- DB, auth, template fixture; view tidak dirender. PHP 7.4.33, SQL asli, dan browser tidak diuji.

## Temuan lama (tidak diubah)
- **`req_app`:** `if ($id_comp = 'COM003')` memakai `=` sehingga jurnal usulan DP/PRO selalu memakai company id 1.
- `check_list_inc`: membaca `$item['category']` yang tidak dikembalikan query, sehingga total incoming yang belum ditagih selalu 0.
- Halaman `closed_po/index` memanggil `close_po_modal`/`close_po` yang tidak ada di controller `closed_po`.
