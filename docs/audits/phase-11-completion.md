# Penutupan Audit Trail Fase 11 — Outgoing dan Stock (18 Desember 2026)

## Hasil
Fase 11 selesai: **29/29 endpoint** dalam 4 batch.

| Modul | Endpoint | Batch | Laporan |
|---|---|---|---|
| `stok_gudang_barang` | 5 | 1 | [batch 1](phase-11-outgoing-stock-batch-1.md) |
| `costbook_stock` | 5 | 1 | [batch 1](phase-11-outgoing-stock-batch-1.md) |
| `adjustment_stock` | 7 | 2 | [batch 2](phase-11-outgoing-stock-batch-2.md) |
| `outgoing_stok_atk` | 8 (baca/cetak/edit request) | 3 | [batch 3](phase-11-outgoing-stock-batch-3.md) |
| `outgoing_stok_atk` | 4 (penulis stok) | 4 | [batch 4](phase-11-outgoing-stock-batch-4.md) |

Rencana awal 28 endpoint; `outgoing_stok_atk` ternyata 12 (bukan 11) karena `export_excel` belum tercatat di manifest, sehingga totalnya 29. Manifest `active-menu-audit-2026-10-10.json` kini mencatat seluruhnya "selesai".

Setiap endpoint kini menghasilkan tepat satu catatan Audit Trail: sukses hanya setelah commit atau berkas selesai dibangun, penolakan izin dan input tidak sah tercatat dengan alasan, exit atau fatal tercatat `interrupted`, dan kegagalan penulis audit tidak mengubah hasil bisnis. Metadata hanya kode transaksi atau id, aksi, dan jumlah baris; tanpa nominal, qty, nama, PIC, atau keterangan.

## Perubahan perilaku yang perlu diketahui
- **Izin.** Hampir seluruh endpoint modul ini sebelumnya terbuka bagi pengguna yang sudah login, termasuk empat yang mengubah stok. Kini memakai izin yang sudah ada tanpa migrasi: `StockGudangBarang.View`; `Costbook_Stock_Per_Item.View` dan `Costbook_Stock_Neraca_Gudang.View`; `Adjustment_Stock.View/Add`; `Outgoing_Stok_ATK.View/Add/Manage`.
- **Integritas data.** `adjustment_stock` memindahkan stok setelah commit dan di luar transaksi (header bisa tersimpan tanpa stok bergerak, tetap dilaporkan sukses); kini satu transaksi. Edit request dan simpan SPK kini memeriksa hasil commit. Kegagalan insert tidak lagi mencetak isi error database lalu `exit` di tengah transaksi (`request`, `kurang_stock`).
- **Pengamanan data.** Edit request hanya boleh mengubah detail milik transaksinya, hanya transaksi kategori `outgoing stok`, dan hanya yang belum terkunci. Baris detail SPK harus milik SPK-nya. Tipe, qty, kode, dan gudang divalidasi di server.
- **SQL injection ditutup** di: `get_stock`, `list_gudang_ke`, daftar adjustment, daftar request produksi, filter stok gudang dan costbook, serta tiga kueri costbook di `request` (id barang tersimpan lalu disisipkan mentah).
- **XSS tersimpan ditutup** pada daftar dan dropdown adjustment serta atribut daftar barang request.
- **Endpoint rusak.** `data_side_spk_material` memanggil method model yang tidak ada (fatal); kini dijawab 404.

## Pengujian
- Tes batch (tiap batch diawali RED terhadap kode HEAD): batch 1 350, batch 2 448, batch 3 354, batch 4 441.
- Regresi modul `outgoing_stok_atk`: `Export_controller_test` 14, `Export_test` 103, `Index_test` 85, `Index_view_test` 9, `Detail_view_test` 11, `Index_client_test.js` 13.
- Suite audit Fase 9 dan 10 yang memakai recorder yang sama dijalankan ulang saat penutupan: seluruhnya PASS (PHP 8.5.12), termasuk `incoming_stok` 346, `incoming_departemen` 591, `incoming_asset` 558, `pr_asset` batch 4-7, `asset_planning` batch 8-9, `non_rutin` batch 1-2, `app_pr_stock` batch 3. Pustaka recorder dan helper bersama tidak diubah pada Fase 11.
- Cara menjalankan: dari root repo, `php -d extension=zip <tes>` untuk tes ekspor (ekstensi `zip` PHP CLI lokal nonaktif; masalah lingkungan). Beberapa tes memakai path relatif sehingga harus dijalankan dari root repo.
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh DB lokal disposable), database asli, browser, tampilan cetak dan berkas Excel asli, `move_warehouse_stok` dan `move_warehouse_stok_adjustment` asli (dimock).

## Sebelum deploy
1. Pemegang izin di atas; data izin di database belum diperiksa. Yang paling berdampak: `Adjustment_Stock.Add`, `Outgoing_Stok_ATK.Add`, `Outgoing_Stok_ATK.Manage`.
2. Tidak ada migrasi baru pada Fase 11.
3. Batch 1-4 baru di `development`; server `apps.sendigs.com` memakai `upgrade/php-8.5`.

## Terbuka (bug lama, tidak diubah)
- `kurang_stock` tidak idempoten dan tanpa tombol di UI; keputusan hapus atau amankan ada di pemilik proses.
- Stok negatif tidak dicegah pada adjustment `minus`/`mutasi` dan `kurang_stock`; pemeriksaan saldo `request` tidak atomik.
- `request` memakai gudang 1 untuk stok dan gudang 21 untuk costbook; `id_gudang_ke` kosong membuat helper stok menulis baris dengan `id_gudang` kosong (belum diverifikasi di database).
- Nomor `TRA`, `TRM`, dan id costbook memakai `MAX()+1` tanpa kunci.
- `print_spk`, `request_to_subgudang`, dan `add` pada `outgoing_stok_atk` adalah sisa alur mixing; pertimbangkan menghapusnya.

## Berikutnya
Fase 12 hanya bila diminta; belum ada rencana. Jalankan `audit_trail/Integration_test.php` bila ada DB lokal disposable.
