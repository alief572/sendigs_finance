# Audit Trail Fase 8 batch 4 — `purchase_order` 10 lookup form PO (16 Desember 2026)

## Cakupan
`TotalWeight`, `CariIdMaterial`, `HitungUP`, `Hitjumlah`, `CariNamaMaterial`, `CariDescripitionMaterial`, `CariPanjangMaterial`, `CariLebarMaterial`, `FormInputKurs`, `CariQtyMaterial`.

## Implementasi
- Pola batch 1-3. Semua endpoint sebelumnya tanpa pengecekan izin.
- Izin lookup (batch 3 dan 4): salah satu dari `Purchase_Order.View`, `Approval_PO.View`, `Closed_PO.View`, `Incoming.View`, karena halaman `approval_po`, `closed_po`, dan `incoming` memanggil lookup yang sama.
- `idpr` yang disambung ke SQL menolak kutip/backslash; id baris harus angka (400).
- Nilai database yang dipantulkan ke atribut HTML di-escape. Pilihan kosong tetap mengirim input kosong (tercatat `row_count` 0).
- Tidak ada izin baru, tidak ada migrasi.

## Pengujian
- `Batch4_audit_test.php`: RED (0 event), lalu GREEN 108 skenario di PHP 8.5.12 dan 7.4.33; batch 1-3 PASS. Lint dan diff-check bersih.
- Keluaran 10 endpoint identik dengan controller sebelum perubahan (fixture sama).
- DB fixture; browser dan halaman pemanggil tidak diuji.

## Catatan dan temuan lama
- `FormInputKurs` membaca variabel `$nomkurs` yang tidak ada (warning PHP); tidak diubah.
- `incoming/controllers/Purchase_request.php` (salinan lama, `PR.View`) juga merender view yang memuat lookup ini; pemegang `PR.View` saja tidak diterima.
