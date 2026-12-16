# Audit Trail Fase 8 batch 11 — `saveEditInventory*` (16 Desember 2026)

## Cakupan
`saveEditInventory`, `saveEditInventorylama`, `saveEditInventoryOld` (`purchase_order`). Menutup modul ini: 89/89.

## Implementasi
- Ketiganya memakai `auditedWrite` (izin `Purchase_Order.Add` dipertahankan); badan lama dipindah ke method `run*` tanpa diubah selain `return`.
- Ketiganya tetap fatal karena `Pr_model::generate_id()` tidak ada. Event: `status 0`, `reason exception`; Error dilempar ulang. Izin ditolak: `permission_denied`.
- Sengaja tidak diperbaiki: memperbaikinya mengaktifkan penulisan master inventori yang selama ini tidak pernah berjalan. Sama dengan Fase 7 untuk `purchase_request`.

## Pengujian
- `Batch11_audit_test.php`: RED (0 event), lalu GREEN 12 skenario di PHP 8.5.12; batch 1-10 PASS. Lint dan diff-check bersih.
- PHP 7.4.33 tidak diuji (binary tidak ditemukan). Browser dan database tidak diuji. Tidak ada migrasi.

## Temuan lama (tidak diubah)
- Tidak ada view yang memanggil `purchase_order/saveEditInventory*`; kandidat penghapusan.
- `lama` dan `Old` memakai `$data` yang tidak terdefinisi saat update `ms_inventory_category3`.
