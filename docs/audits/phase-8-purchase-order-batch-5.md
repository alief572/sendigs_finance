# Audit Trail Fase 8 batch 5 — `purchase_order` 10 lookup (16 Desember 2026)

## Cakupan
`CariweightMaterial`, `CariTweightMaterial`, `CariWidthMaterial`, `CariIdBentuk`, `CariSupplier`, `CariTHarga`, `CariTDiskon`, `CariTPajak`, `CariTSum`, `CariMinHarga`.

## Implementasi
- Pola batch 1-4; semua sebelumnya tanpa pengecekan izin.
- Delapan lookup yang dipanggil view memakai izin View dari Purchase_Order/Approval_PO/Closed_PO/Incoming. `CariIdBentuk` dan `CariSupplier` tidak punya pemanggil di view, sehingga hanya `Purchase_Order.View`.
- Nilai yang disambung ke SQL menolak kutip/backslash; id baris harus angka (400). Nilai database yang dipantulkan di-escape.
- Endpoint hitung total tidak diubah perhitungannya. Tidak ada migrasi.

## Pengujian
- `Batch5_audit_test.php`: RED (0 event), lalu GREEN 92 skenario di PHP 8.5.12 dan 7.4.33; batch 1-4 PASS. Lint dan diff-check bersih.
- Keluaran identik dengan controller sebelum perubahan (fixture sama). DB fixture; browser tidak diuji.

## Temuan lama (tidak diperbaiki)
- `CariWidthMaterial` dan `CariweightMaterial` isinya sama (keduanya membaca `width`).
- `CariSupplier` membaca tabel lama `master_supplier`.
