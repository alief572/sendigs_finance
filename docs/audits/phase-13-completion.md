# Penutupan Audit Trail Fase 13: Harga referensi (23 Desember 2026)

Status: **selesai 19/19 endpoint** secara lokal (fixture). Laporan: `phase-13-price-reference-batch-1.md`, `phase-13-price-reference-batch-2.md`.

Tidak ada helper bersama atau recorder yang berubah, jadi suite fase sebelumnya tidak dijalankan ulang. Tanpa migrasi.

## Sebelum deploy
- Cek pemegang `Price_Supplier_Barang_Stok.*`, `Price_Ref_Barang_Stok.*`, `Price_Supplier_Raw_Material.*`. Pemegang `Add` saja tidak lagi bisa menyimpan harga raw material.
- Uji manual di dev: ajukan dengan lampiran, approve, reject, simpan raw material, update kurs, unduh Excel.

## Terbuka
- Harga "before" pada pengajuan masih dikirim klien dan masuk ke riwayat.
- Approval menyentuh `modified_on` semua `budget_rutin_header` (perilaku lama).
- Folder `assets/files/` tidak punya `.htaccess`; file yang sudah terunggah sebelumnya perlu diperiksa apakah ada `.php`.
- Kredensial dan konfigurasi lokal tidak termasuk perubahan fase ini.

Berikutnya: Fase 14 (master operasional) hanya bila diminta.
