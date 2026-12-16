# Audit Trail Fase 8 batch 1 — `purchase_order` 10 halaman baca (16 Desember 2026)

## Cakupan
`index`, `add`, `edit`, `Lihat`, `add_pr`, `EditHeader`, `detail`, `editPenawaran`, `View`, `viewPenawaran`.

## Implementasi
- Helper `beginAudit/completeAudit/auditRestrict/auditedPage` (pola Fase 7) di `Purchase_order.php`; isi halaman dipindah ke method privat `render*` tanpa mengubah query dan view.
- Satu event per request: `rendered`, `denied`, `rejected` (`invalid_input`/`not_found`), atau `failed`. Metadata hanya `id`, `row_count`, `reason`, `outcome`.
- Izin `Purchase_Order.View`. Sembilan endpoint sudah memakainya; `edit` sebelumnya tanpa pengecekan izin.
- `edit`, `View`, `Lihat` menyambung ID URL ke SQL: ID berisi kutip/backslash atau lebih dari 64 karakter kini ditolak (400) sebelum query.
- Dokumen tidak ditemukan pada `edit`, `View`, `Lihat` (AJAX) kini 404.
- Tidak ada izin baru, sehingga tidak ada migrasi.

## Pengujian
- `purchase_order/tests/Batch1_audit_test.php`: RED (0 event) pada controller lama, lalu GREEN 58 skenario di PHP 8.5.12 dan 7.4.33. `php -l` dan `git diff --check` bersih.
- DB, auth, template, dan model adalah fixture: SQL halaman dan view asli tidak dijalankan. Browser tidak diuji.

## Temuan lama (tidak diperbaiki)
- `add`: query supplier memakai alias `b` yang tidak ada, sehingga halaman ini tampaknya selalu gagal di database.
- `detail`, `EditHeader`, `editPenawaran`, `viewPenawaran`: file view tidak ada di modul.
- `View` dan `Lihat` memanggil view `View`, sedangkan file di git bernama `view.php` (gagal di server Linux), dan view itu membaca variabel `get_po` yang tidak dikirim kedua endpoint.
- Bila view hilang, CodeIgniter menghentikan request dan event tercatat `interrupted`.
