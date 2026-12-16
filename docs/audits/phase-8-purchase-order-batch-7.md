# Audit Trail Fase 8 batch 7 — `purchase_order` 10 lookup terakhir (16 Desember 2026)

## Cakupan
`cari_inven1`, `get_inven2`, `get_inven3`, `get_compotition_new`, `get_dimensi`, `get_compotition_old`, `get_dimensi_old`, `get_compotition`, `CariLokasi`, `getDateExp`.

## Implementasi
- Pola batch 1-6; semua sebelumnya tanpa pengecekan izin.
- `CariLokasi` dan `getDateExp` dipanggil view, memakai izin View gabungan; delapan lainnya hanya `Purchase_Order.View`.
- Parameter yang masuk ke SQL (controller atau `Pr_model`) menolak kutip/backslash (400). Nilai database yang dipantulkan di-escape. Data kosong tidak memunculkan warning. Model tidak diubah.

## Pengujian
- `Batch7_audit_test.php`: RED (0 event), lalu GREEN 89 skenario di PHP 8.5.12 dan 7.4.33; batch 1-6 PASS. Lint dan diff-check bersih.
- Keluaran 8 endpoint yang berfungsi identik dengan controller sebelum perubahan (fixture sama). DB/model fixture; browser tidak diuji.

## Temuan lama (tidak diperbaiki)
- `get_compotition_old` dan `get_dimensi_old` memanggil method model yang tidak ada (`compotition_edit`, `bentuk_edit`): selalu gagal, kini tercatat `failed`.
- `getDateExp` membaca `$expect_tanggal` yang tidak pernah diisi; bila `display_errors` aktif, warning ikut masuk respons JSON.
- `get_inven2`/`get_inven3` menginterpolasi `$data->id_category*` di dalam string (warning, atribut `set_select` tidak berfungsi).
