# Audit Trail Fase 8 batch 3 — `purchase_order` cetak dan lookup form PO (16 Desember 2026)

## Cakupan
`PrintH2`, `PrintH3`, `CariKurs`, `AddMaterial`, `AddMaterial_Direct`, `LockMatrial`, `CariPrice`, `CariPPN`, `HitungHarga`, `UbahImport`.

## Implementasi
- Pola batch 1-2 (wrapper `auditedPage` + `render*`).
- Izin: cetak = `Purchase_Order.Manage` (`PrintH3` sebelumnya tanpa izin). Delapan lookup = `Purchase_Order.View` atau `Approval_PO.View`, karena `approval_po/views/approval_po.php` memakai lookup yang sama (penyesuaian dari rencana agar approver tidak terblokir).
- Nilai yang disambung ke SQL (`PrintH2`, `PrintH3`, `id_suplier`, `no_pr`, `dt_idmaterial`) menolak kutip/backslash (400).
- Nilai request yang dipantulkan ke HTML (`LockMatrial`, `UbahImport`) di-escape; id baris `LockMatrial`/`HitungHarga` harus angka karena dipakai di `onClick`.
- `PrintH2`/`PrintH3` tanpa header kini 404. Tidak ada migrasi.

## Pengujian
- `Batch3_audit_test.php`: RED (0 event), lalu GREEN 72 skenario di PHP 8.5.12 dan 7.4.33; batch 1-2 PASS. Lint dan diff-check bersih.
- Keluaran 10 endpoint dibandingkan dengan controller sebelum perubahan memakai fixture yang sama: identik, kecuali dua baris `LockMatrial` yang kini ter-escape.
- DB, view, PDF adalah fixture; browser tidak diuji.

## Temuan lama (tidak diperbaiki)
- Nilai dari database (nama material, keterangan) di `AddMaterial`/`AddMaterial_Direct` belum di-escape.
- `LockMatrial` membaca parameter `namaterial` (ejaan asli) dan `AddMaterial` memakai tabel lama `dt_trans_pr`.
