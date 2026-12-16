# Audit Trail Fase 8 (Purchase Order) — penutupan, 16 Desember 2026

## Hasil: 127/127 endpoint dalam 16 batch
| Modul | Endpoint | Batch |
|---|---|---|
| `purchase_order` | 89 | 1-11 |
| `approval_po` | 10 | 12 |
| `closed_po` | 2 | 13 |
| `purchase_order_payment` | 16 | 13-15 |
| `purchase_order/Purchase_request.php` (penulis) | 10 | 16 |

## Verifikasi penutupan (PHP 8.5.12)
- 16 tes Fase 8 PASS; lint dan diff-check bersih; nama, baris, hash 117 endpoint manifest cocok.
- Seluruh `*audit_test.php` lintas modul: 66 PASS, 4 gagal baseline sejak Fase 6 (`pengajuan_rutin` Batch1, `request_mutasi` Batch1-3).
- `audit_trail`: 7 suite PASS; `Integration_test.php` tidak dijalankan (butuh MySQL lokal sekali pakai).
- Tidak diuji: PHP 7.4.33 untuk batch 11-16, database asli, form, browser, PDF.

## Sebelum deploy
1. Migrasi `purchase_order/migrations/001_grant_purchase_order_add_manage_delete.sql` belum dijalankan.
2. Endpoint yang sebelumnya terbuka kini berizin. Pastikan:
   - approver PO memegang `Approval_PO.Add`;
   - user Receive Invoice memegang `Purchase_Order.View`, `.Manage` (pilih incoming), dan `.Add` (simpan invoice);
   - pemakai lookup/jurnal incoming memegang View yang sesuai (lihat batch 4).
3. Coba simpan invoice DP dan incoming sekali di salinan database.

## Terbuka (bug lama, tidak diubah)
- `req_app`: `$id_comp = 'COM003'` (assignment) membuat jurnal usulan selalu company 1.
- `group_top` tombol Cari (76/77/78) berbeda dari daftar awal (75/76/98).
- `save_invoice`: tanpa pencegahan simpan ganda; nominal tidak dihitung ulang di server.
- `approval_po`: `app_by`/`app_date` NULL; approve/reject tidak memeriksa status.
- Nomor PO/invoice/jurnal dari `MAX` tanpa lock.
- Upload di modul lain belum diperiksa; `uploads/` di server belum dicek untuk file `.php` lama.
