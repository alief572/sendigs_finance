# Penutupan Audit Trail Fase 10 — Incoming (18 Desember 2026)

## Hasil
Fase 10 selesai: **35/35 endpoint** dalam 3 batch.

| Modul | Endpoint | Batch | Laporan |
|---|---|---|---|
| `incoming_stok` | 8 | 1 | [batch 1](phase-10-incoming-batch-1.md) |
| `incoming_departemen` | 14 | 2 | [batch 2](phase-10-incoming-batch-2.md) |
| `incoming_asset` | 13 | 3 | [batch 3](phase-10-incoming-batch-3.md) |

Rencana awal 4 batch (maks. 10 per batch); batch 2 dan 3 masing-masing satu controller utuh (14 dan 13 endpoint) karena penulis departemen dan asset berbagi helper transaksi, sehingga tidak dipecah.

Setiap endpoint kini menghasilkan tepat satu catatan Audit Trail: sukses hanya setelah commit, penolakan izin dan input tidak sah tercatat dengan alasan, exit atau fatal tercatat `interrupted`, dan kegagalan penulis audit tidak mengubah hasil bisnis. Metadata hanya kode transaksi, aksi, dan jumlah baris; tanpa nama barang, keterangan, atau nominal.

## Perubahan perilaku yang perlu diketahui
- Ketiga modul sebelumnya hampir tanpa izin (hanya `index` incoming stok). Kini: `Incoming_Stok.View/Add/Manage`, `Incoming_Departemen.View/Add/Manage`, dan `Incoming_Asset.View/Add/Manage`, memakai nama izin yang sudah ada.
- Integritas data: penerimaan stok jalur legacy dan penerimaan asset menulis costbook, price book, dan `asset_new` di luar transaksi sehingga tersisa bila penyimpanan gagal; kini seluruhnya dalam satu transaksi. Kegagalan insert tidak lagi mencetak error database lalu `exit`.
- Input: `adjustment` selain `IN` sebelumnya membalas sukses tanpa menulis; penyimpanan tanpa qty positif sebelumnya sukses; kini ditolak. Upload dokumen dibatasi jenisnya.
- SQL injection ditutup di daftar server-side, detail, dan form; helper `query_data_json_*` tidak lagi dapat dipanggil dari URL.

## Pengujian
- `incoming_stok` Batch1 346, `incoming_departemen` Batch2 591, `incoming_asset` Batch3 558; tiap batch diawali RED (0 event). Seluruh suite Fase 9 dan audit PASS di PHP 8.5.12 kecuali `audit_trail/Integration_test.php` (butuh DB lokal disposable).
- Tidak dijalankan: `incoming_stok/tests/cash_receipt_test.php` dan `schema_check.php` (butuh MySQL lokal; jalur cash tidak diubah), database asli, browser, PHP 7.4.33. mPDF dan jurnal memakai kelas tiruan.

## Sebelum deploy
1. Pemegang `Incoming_Stok.*`, `Incoming_Departemen.*`, dan `Incoming_Asset.*`; data izin di database belum diperiksa.
2. Tidak ada migrasi baru pada Fase 10.

## Terbuka (bug lama, tidak diubah)
- Qty diterima tidak dibandingkan dengan outstanding PO pada jalur legacy dan departemen/asset (jalur cash memeriksanya).
- `move_warehouse_stok` dan jurnal berjalan setelah commit; kegagalannya tidak membatalkan penerimaan.
- `incoming_asset` adalah salinan lama dari `incoming_departemen`; sebagian besar kodenya tidak terhubung ke menu. Pertimbangkan menghapusnya.
- `print_incoming_assets` pada kedua controller memuat view/pustaka yang tidak konsisten.

## Berikutnya
Fase 11 (Outgoing dan stock: `outgoing_stok_atk`, `adjustment_stock`, `stok_gudang_barang`, `costbook_stock`, 28 endpoint) hanya bila diminta.
