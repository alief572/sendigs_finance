# Audit Trail Fase 8 batch 6 — `purchase_order` 10 lookup (16 Desember 2026)

## Cakupan
`CariMinDiskon`, `CariMinPajak`, `CariMinSum`, `HitungTwight`, `getsales`, `getpic`, `cari_thickness`, `cari_density`, `hitung_komisi`, `carimsprofit`.

## Implementasi
- Pola batch 1-5; semua sebelumnya tanpa pengecekan izin.
- `CariMin*` dipanggil view PO/approval/closed PO/incoming, sehingga memakai izin View gabungan. Tujuh lainnya tidak punya pemanggil di view: hanya `Purchase_Order.View`.
- `id_customer`, `id_category3`, `inven1`, `forecast` yang disambung ke SQL menolak kutip/backslash; id baris `HitungTwight` harus angka (400).
- Nilai database yang dipantulkan di-escape; data kosong menghasilkan isian kosong tanpa warning. Perhitungan tidak diubah. Tidak ada migrasi.

## Pengujian
- `Batch6_audit_test.php`: RED (0 event), lalu GREEN 93 skenario di PHP 8.5.12 dan 7.4.33; batch 1-5 PASS. Lint dan diff-check bersih.
- Keluaran identik dengan controller sebelum perubahan (fixture sama). DB fixture; browser tidak diuji.

## Temuan lama
- Tujuh endpoint tanpa pemanggil membaca tabel modul penawaran lama (`master_customers`, `child_inven_dimensi`, `ms_profit_material`, dll.).
