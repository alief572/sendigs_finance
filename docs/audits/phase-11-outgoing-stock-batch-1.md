# Audit Trail Fase 11 batch 1 — stok_gudang_barang dan costbook_stock (18 Desember 2026)

10 endpoint: `stok_gudang_barang` 5 (index, data_side_stock, modal_history, download_excel, download_excel_history) dan `costbook_stock` 5 (per_item, neraca_gudang, change_warehouse, view_per_item, get_costbook_data).

## Perubahan
- Satu event per request lewat recorder opt-in; sukses setelah output selesai, penolakan izin dan input tidak sah tercatat dengan alasan, exception tercatat `failed`. Metadata hanya id angka dan jumlah baris.
- Izin: semua endpoint kini wajib View. `StockGudangBarang.View` untuk stok; `Costbook_Stock_Per_Item.View` untuk per_item, change_warehouse, view_per_item. `neraca_gudang` dan `get_costbook_data` menerima `Costbook_Stock_Neraca_Gudang.View` atau Per Item (sebelumnya neraca_gudang hanya Per Item; tiga endpoint costbook dan lima endpoint stok selain index tanpa izin sama sekali).
- SQL injection ditutup: id gudang/kategori/material, tanggal, periode, urutan dan LIMIT daftar kini divalidasi atau memakai binding. Input tidak sah dijawab 400.
- Model daftar stok: penomoran memakai `start` mentah sehingga nilai non-angka memicu error PHP 8; kini dinormalkan.
- Blok query builder mati di `get_costbook_data` (tidak pernah dieksekusi) dibuang.
- Tanpa migrasi; nama izin sudah ada.

## Pengujian (PHP 8.5.12)
- `stok_gudang_barang/tests/Batch1_audit_test.php`: RED terhadap kode HEAD (event 0 pada `index`), GREEN 350 pemeriksaan: izin per endpoint, writer audit gagal/exception, exception bisnis, 16 input injeksi, daftar server-side, binding SQL, metadata.
- Regresi Fase 10 batch 1-3: 346, 591, 558 PASS.
- Tidak dijalankan: DB asli, browser, file Excel sungguhan (PHPExcel dan helper gaya diganti kelas tiruan).

## Sebelum deploy
Pemegang `StockGudangBarang.View` dan `Costbook_Stock_*` belum diperiksa di database; pengguna tanpa izin itu kini ditolak di endpoint yang sebelumnya terbuka (daftar, history, unduh, filter costbook).
