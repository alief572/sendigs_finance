# Checkpoint rollout Audit Trail

## Terbaru: Fase 17 SELESAI (31/31) dan koreksi pencatatan, 23 Desember 2026

Event audit 68 controller sebelumnya tidak tercatat di aplikasi asli; diperbaiki lewat `Base_Controller::__isset`. [Penutupan Fase 17](phase-17-completion.md).

## Terbaru: Fase 16 SELESAI (41/41), 23 Desember 2026

`budget_rutin` 10, `budget_periodik` 7, `budget_coa` 24, plus approval perubahan budget 5. Berikutnya Fase 17 hanya jika diminta. [Penutupan Fase 16](phase-16-completion.md).

## Terbaru: Fase 15 SELESAI, 23 Desember 2026

`users` 6 + 2FA 4, `menus` 8, `permissions` 7, `coa_expense` 5, `master_bank` 6. Berikutnya Fase 16 hanya jika diminta. [Penutupan Fase 15](phase-15-completion.md).

## Terbaru: Fase 14 SELESAI (65/65 endpoint), 23 Desember 2026

`departements` 5, `supplier` 7, `employees` 13, `master_customers` 23, `asset` 17. Berikutnya Fase 15 hanya jika diminta. [Penutupan Fase 14](phase-14-completion.md).

## Terbaru: Fase 13 SELESAI (19/19 endpoint), 23 Desember 2026

`price_sup_barang_stok` 10/10, `price_ref_barang_stok` 5/5, `price_sup_raw_material` 4/4. Tes 506 dan 505 PASS. Berikutnya Fase 14 hanya jika diminta. [Penutupan Fase 13](phase-13-completion.md).

## Terbaru — Fase 10 SELESAI (35/35 endpoint), 18 Desember 2026

`incoming_asset` 13/13 (batch 3). `Batch3_audit_test.php` 558 PASS. Fase 0-10 selesai. Berikutnya Fase 11 hanya jika diminta. [Penutupan Fase 10](phase-10-completion.md), [laporan batch 3](phase-10-incoming-batch-3.md).

## Sebelumnya — Fase 10 batch 2 (22/35 endpoint), 18 Desember 2026

`incoming_departemen` 14/14. `Batch2_audit_test.php` 591 PASS; izin, validasi, transaksi, dan SQL injection ditutup. Berikutnya batch 3 (`incoming_asset`). [Laporan](phase-10-incoming-batch-2.md).

## Sebelumnya — Fase 10 batch 1 (8/35 endpoint), 18 Desember 2026

`incoming_stok` 8/8. `Batch1_audit_test.php` 346 PASS; izin, validasi, transaksi, dan SQL injection ditutup. Berikutnya batch 2 (`incoming_departemen`). [Laporan](phase-10-incoming-batch-1.md).

## Sebelumnya — Fase 9 SELESAI (86/86 endpoint), 18 Desember 2026

`asset_planning` 17/17. Batch 9 = 7 endpoint rencana pembelian asset dan approval; `Batch9_audit_test.php` 533 PASS. Fase 0-9 selesai. Berikutnya Fase 10 hanya jika diminta. [Penutupan Fase 9](phase-9-completion.md), [laporan batch 9](phase-9-pr-departemen-asset-batch-9.md).

## Sebelumnya — Fase 9 batch 8 (79/86 endpoint), 18 Desember 2026

`asset_planning` 10/17 (budget rutin dan `index_asset`). `Batch8_audit_test.php` 412 PASS; izin, validasi, dan SQL injection ditutup. Berikutnya batch 9 (penutup Fase 9). [Laporan](phase-9-pr-departemen-asset-batch-8.md).

## Sebelumnya — Fase 9 batch 7 (69/86 endpoint), 18 Desember 2026

`pr_asset` 40/40 selesai. `Batch7_audit_test.php` 401 PASS; izin, validasi, dan SQL injection ditutup. Berikutnya batch 8 (`asset_planning`). [Laporan](phase-9-pr-departemen-asset-batch-7.md).

## Sebelumnya — Fase 9 batch 6 (59/86 endpoint), 18 Desember 2026

`pr_asset` 30/40. `Batch6_audit_test.php` 340 PASS; izin, validasi, dan SQL injection ditutup. Berikutnya batch 7. [Laporan](phase-9-pr-departemen-asset-batch-6.md).

## Sebelumnya — Fase 9 batch 5 (49/86 endpoint), 18 Desember 2026

`pr_asset` 20/40. `Batch5_audit_test.php` 358 PASS; izin dan SQL injection 10 endpoint ditutup. Berikutnya batch 6. [Laporan](phase-9-pr-departemen-asset-batch-5.md).

## Sebelumnya — Fase 9 batch 4 (39/86 endpoint), 17 Desember 2026

`pr_asset` 10/40. `Batch4_audit_test.php` 380 PASS; izin dan SQL injection 10 endpoint ditutup. Berikutnya batch 5. [Laporan](phase-9-pr-departemen-asset-batch-4.md).

## Sebelumnya — Fase 9 batch 3 (29/86 endpoint), 17 Desember 2026

`app_pr_stock` 10/10. `Batch3_audit_test.php` 264 PASS. Berikutnya batch 4 (`pr_asset`). [Laporan](phase-9-pr-departemen-asset-batch-3.md).

## Sebelumnya — Fase 9 batch 2 (19/86 endpoint), 16 Desember 2026

`non_rutin` 17/17, `closed_pr` 2/2. `Batch2_audit_test.php` 132 PASS. Berikutnya batch 3 (`app_pr_stock`). [Laporan](phase-9-pr-departemen-asset-batch-2.md).

## Sebelumnya — Fase 9 batch 1 (10/86 endpoint), 16 Desember 2026

`non_rutin` 10/17. `Batch1_audit_test.php` 158 PASS. Berikutnya batch 2. [Laporan](phase-9-pr-departemen-asset-batch-1.md).

## Sebelumnya — Fase 8 SELESAI (127/127 endpoint), 16 Desember 2026

Fase 0-8 selesai. Batch 16 = 10 penulis `purchase_order/Purchase_request.php`. 16 tes Fase 8 PASS di PHP 8.5.12. Migrasi grant 001 belum dijalankan; belum di-commit. Berikutnya Fase 9 hanya jika diminta. [Penutupan Fase 8](phase-8-completion.md).

## Sebelumnya — Fase 8 batch 15 SELESAI (117/127 endpoint), 16 Desember 2026

`purchase_order_payment` 16/16. `save_invoice`: data tersimpan identik; `Batch15_audit_test.php` 80 PASS di PHP 8.5.12. Upload lampiran dibatasi jenisnya. Berikutnya batch 16 (penutup Fase 8) hanya jika diminta. [Laporan batch 15](phase-8-purchase-order-batch-15.md).

## Sebelumnya — Fase 8 batch 14 SELESAI (116/127 endpoint), 16 Desember 2026

`purchase_order_payment` 15/16. `Batch14_audit_test.php` 69 PASS di PHP 8.5.12; tanpa migrasi. Berikutnya batch 15 (`save_invoice`) hanya jika diminta. [Laporan batch 14](phase-8-purchase-order-batch-14.md).

## Sebelumnya — Fase 8 batch 13 SELESAI (109/127 endpoint), 16 Desember 2026

`closed_po` 2/2, `purchase_order_payment` 8/16 (baca, izin View). `Batch13_audit_test.php` 112 PASS di PHP 8.5.12; tanpa migrasi. Berikutnya batch 14 hanya jika diminta. [Laporan batch 13](phase-8-purchase-order-batch-13.md).

## Sebelumnya — Fase 8 batch 12 SELESAI (99/127 endpoint), 16 Desember 2026

`approval_po` 10/10. `Batch12_audit_test.php` 107 PASS di PHP 8.5.12; tanpa migrasi. Berikutnya batch 13 (`closed_po`, `purchase_order_payment`) hanya jika diminta. [Laporan batch 12](phase-8-purchase-order-batch-12.md).

## Sebelumnya — Fase 8 batch 11 SELESAI (89/127 endpoint), 16 Desember 2026

`purchase_order` 89/89 selesai. `saveEditInventory*` hanya dibungkus audit (tetap fatal). `Batch11_audit_test.php` 12 PASS, batch 1-10 PASS di PHP 8.5.12. Berikutnya batch 12 (`approval_po`) hanya jika diminta. [Laporan batch 11](phase-8-purchase-order-batch-11.md).

## Sebelumnya — Fase 8 batch 10 SELESAI (86/127 endpoint), 16 Desember 2026

`purchase_order` 86/89. Simpan/revisi PO; data tersimpan identik dengan sebelumnya. `Batch10_audit_test.php` 49 PASS, batch 1-9 PASS. Berikutnya batch 11 hanya jika diminta. [Laporan batch 10](phase-8-purchase-order-batch-10.md).

## Sebelumnya — Fase 8 batch 9 SELESAI (83/127 endpoint), 16 Desember 2026

`purchase_order` 83/89. Batch 9 = 6 penulis; izin lama dipertahankan. `Batch9_audit_test.php` 77 PASS, batch 1-8 PASS. Berikutnya batch 10 (`SaveNew`, `SaveEditPO`, `SaveEdit`) hanya jika diminta. [Laporan batch 9](phase-8-purchase-order-batch-9.md).

## Sebelumnya — Fase 8 batch 8 SELESAI (77/127 endpoint), 16 Desember 2026

`purchase_order` 77/89. Penulis pertama: izin mengikuti tombol UI, transaksi terperiksa, migrasi grant 001 belum dijalankan. `Batch8_audit_test.php` 68 PASS, batch 1-7 PASS. Berikutnya batch 9 hanya jika diminta. [Laporan batch 8](phase-8-purchase-order-batch-8.md).

## Sebelumnya — Fase 8 batch 7 SELESAI (70/127 endpoint), 16 Desember 2026

`purchase_order` 70/89; seluruh endpoint bacanya selesai. `Batch7_audit_test.php` 89 PASS, batch 1-6 PASS di PHP 8.5.12/7.4.33. Berikutnya batch 8 (penulis pertama + migrasi grant) hanya jika diminta. [Laporan batch 7](phase-8-purchase-order-batch-7.md).

## Sebelumnya — Fase 8 batch 6 SELESAI (60/127 endpoint), 16 Desember 2026

`purchase_order` 60/89. Batch 6 = 10 lookup; `CariMin*` izin View gabungan, lainnya `Purchase_Order.View`. `Batch6_audit_test.php` 93 PASS, batch 1-5 PASS di PHP 8.5.12/7.4.33. Berikutnya batch 7 hanya jika diminta. [Laporan batch 6](phase-8-purchase-order-batch-6.md).

## Sebelumnya — Fase 8 batch 5 SELESAI (50/127 endpoint), 16 Desember 2026

`purchase_order` 50/89. Batch 5 = 10 lookup; izin View gabungan, `CariIdBentuk`/`CariSupplier` hanya `Purchase_Order.View`. `Batch5_audit_test.php` 92 PASS, batch 1-4 PASS di PHP 8.5.12/7.4.33. Berikutnya batch 6 hanya jika diminta. [Laporan batch 5](phase-8-purchase-order-batch-5.md).

## Sebelumnya — Fase 8 batch 4 SELESAI (40/127 endpoint), 16 Desember 2026

`purchase_order` 40/89. Batch 4 = 10 lookup form PO; izin View dari Purchase_Order/Approval_PO/Closed_PO/Incoming (juga batch 3). `Batch4_audit_test.php` 108 PASS, batch 1-3 PASS di PHP 8.5.12/7.4.33. Berikutnya batch 5 hanya jika diminta. [Laporan batch 4](phase-8-purchase-order-batch-4.md).

## Sebelumnya — Fase 8 batch 3 SELESAI (30/127 endpoint), 16 Desember 2026

`purchase_order` 30/89. Batch 3 = cetak `PrintH2`/`PrintH3` (Manage) dan 8 lookup form PO (`Purchase_Order.View` atau `Approval_PO.View`); kutip 400; nilai pantulan di-escape. `Batch3_audit_test.php` 72 PASS, batch 1-2 PASS di PHP 8.5.12/7.4.33. Berikutnya batch 4 hanya jika diminta. [Laporan batch 3](phase-8-purchase-order-batch-3.md).

## Sebelumnya — Fase 8 batch 2 SELESAI (20/127 endpoint), 16 Desember 2026

`purchase_order` 20/89. Batch 2 = 10 endpoint baca/cetak; View/Manage; nilai berkutip 400; data tidak ada 404. `Batch2_audit_test.php` 66 PASS dan batch 1 58 PASS di PHP 8.5.12/7.4.33. Berikutnya batch 3 hanya jika diminta. [Laporan batch 2](phase-8-purchase-order-batch-2.md).

## Sebelumnya — Fase 8 batch 1 SELESAI (10/127 endpoint), 16 Desember 2026

Fase 0-7 selesai. Fase 8 (127 endpoint, 16 batch): `purchase_order` 10/89 (halaman baca, izin View; `edit` baru berizin; ID berkutip 400, data tidak ada 404). `Batch1_audit_test.php` 58 skenario PASS di PHP 8.5.12 dan 7.4.33. Berikutnya batch 2 hanya jika diminta. [Laporan batch 1](phase-8-purchase-order-batch-1.md).

## Sebelumnya — Fase 7 SELESAI (138/138 endpoint), batch 15, 16 Desember 2026

Fase 0-7 selesai (494 endpoint). Fase 7: `purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 72/72 dalam 15 batch. Batch 15 = 8 endpoint penutup (`approval_po`, `server_side_purchase_order_approve`, `modal_approval_po`, `repeat_po`, `server_side_repeat_po`, `query_data_json_repeat_po`, `repeat_po_process`, `view_tracking_pr`). Berikutnya Fase 8 (Purchase Order) hanya jika diminta.

Verifikasi penutupan: `Batch15_audit_test.php` 144 skenario (RED 0 event lalu GREEN); seluruh 17 tes Fase 7 PASS di PHP 8.5.12 dan 7.4.33; drift 138/138 OK (nama, baris, hook, SHA-256); `audit_trail` 7 suite, `alokasi`, `alokasi_kalibrasi` PASS; 45 dari 49 `*audit_test.php` lintas modul PASS, 4 gagal baseline di luar Fase 7. Perubahan perilaku batch 15: endpoint berizin (View/Manage/Add); approval hanya PO yang menunggu pada tahap itu; repeat PO hanya PO induk valid dan hanya item hidup; `query_data_json_repeat_po` (dulu menyambung parameter URL ke SQL) kini 404; daftar approval/repeat PO tanpa SQL mentah. Tidak ada migrasi. Menu/DB live/akuntansi dan browser tidak diperiksa. [Laporan penutupan Fase 7](phase-7-completion.md), [laporan batch 15](phase-7-metode-pembelian-batch-15.md).

## Sebelumnya — Fase 7 batch 14 SELESAI (130/138 endpoint), 16 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 64/72. Batch 14 = 10 endpoint (`request_payment`, `request_payment_save`, `print_request`, `close_po`, `save_close_po`, `approval_non_po`, `server_side_app_non_po`, `app_non_po`, `get_add_non_po`, `expense_non_po`); berikutnya batch 15 (8 endpoint, penutup fase) hanya jika diminta.

Verifikasi: `metode_pembelian/tests/Batch14_audit_test.php` 260 skenario (RED 0 event, lalu GREEN; controller, model non PO, recorder asli, DB fixture); Batch7-13, ros, PR Batch1-6 PASS; semua PASS juga di PHP 7.4.33. Perubahan perilaku: endpoint berizin (View/Add/Manage); TOP `proses_inv=1` tidak bisa diajukan lagi; close PO hanya IN PARSIAL atau WAITING IN Y/Y; edit/approve non PO hanya app_status N, expense hanya Y; id item harus milik induknya; transaksi terperiksa; model non PO tidak lagi menyambung input mentah ke SQL. Terbuka: nilai uang request payment dihitung browser; `GenerateAutoNumber_YM` tidak mengecek hasil tulis; view `Pembelian/approval_non_po`/`app_non_po` tidak ditemukan di repo. Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 14](phase-7-metode-pembelian-batch-14.md).

## Sebelumnya — Fase 7 batch 13 SELESAI (120/138 endpoint), 16 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 54/72. Batch 13 = 4 endpoint penerimaan invoice PO (`invoice_receive`, `receive_invoice_save`, `invoice_receive_top`, `receive_invoice_top_save`); berikutnya batch 14 hanya jika diminta.

Verifikasi: `metode_pembelian/tests/Batch13_audit_test.php` 99 skenario (RED 0 event, lalu GREEN; controller + recorder asli, DB fixture); Batch7-12, ros, PR Batch1-6 PASS; semua PASS juga di PHP 7.4.33. Perubahan perilaku: endpoint berizin (View/Manage/Add); TOP `proses_inv=1` dan PO DELETED terkunci; id/nomor PO/incoming harus saling milik; jenis jurnal dari baris TOP; transaksi terperiksa; `id_invoice` memakai `insert_id()`. Terbuka: `receive_invoice_top_save` tidak memposting baris jurnal DB akuntansi (hanya header javh jml 0, dipertahankan); nomor JV tidak ikut rollback; tanpa pencegahan posting ganda. Tidak ada migrasi. Menu/DB live/akuntansi dan browser tidak diperiksa. [Laporan batch 13](phase-7-metode-pembelian-batch-13.md).

## Sebelumnya — Fase 7 batch 12 SELESAI (116/138 endpoint), 16 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 50/72. Batch 12 = 6 endpoint (`delete_sebagian_po`, `delete_sebagian_po_new`, `delete_sebagian_po_new_repeat`, `delete_semua_po`, `po_top`, `save_po_top`); batch dipecah, empat endpoint penerimaan invoice menjadi batch 13, sehingga fase kini 15 batch. Berikutnya batch 13 hanya jika diminta.

Verifikasi: `metode_pembelian/tests/Batch12_audit_test.php` 155 skenario (RED 0 event, lalu GREEN; termasuk model asli); Batch7-11, ros, PR Batch1-6 PASS; semua PASS juga di PHP 7.4.33; fondasi recorder tidak berubah. Perubahan perilaku: penghapus = Delete dan hanya PO belum disetujui (WAITING IN, N/N) dengan item hidup milik PO itu; save_po_top = Manage, hanya mengganti TOP yang belum ditagih dan menolak PO DELETED; transaksi terperiksa; model tidak lagi menyambung input mentah ke SQL. Terbuka: view `Pembelian/form_top` tidak ditemukan di repo; nomor PR/RFQ `MAX` tanpa lock. Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 12](phase-7-metode-pembelian-batch-12.md).

## Sebelumnya — Fase 7 batch 11 SELESAI (110/138 endpoint), 16 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 44/72. Batch 11 = 10 endpoint PO (`modal_detail_purchase_order`, `modal_edit_purchase_order`, `print_po`, `print_po2xxx`, `print_po2`, `get_add`, `get_kurs`, `modal_po`, `server_side_list_rfq`, `edit_po_qty`); berikutnya batch 12 hanya jika diminta.

Verifikasi: `metode_pembelian/tests/Batch11_audit_test.php` 254 skenario (RED 0 event sebelum edit, lalu GREEN; termasuk model asli); Batch7-10, ros, PR Batch1-6 PASS; semua PASS juga di PHP 7.4.33; fondasi recorder tidak berubah. Perubahan perilaku: endpoint berizin (View/Add/Manage); buat PO hanya baris RFQ SETUJU bersisa qty dari satu supplier; edit qty hanya PO belum disetujui; id item harus milik PO/RFQ itu; transaksi terperiksa; model daftar RFQ/`get_kurs`/`get_add` tidak lagi menyambung input mentah ke SQL/HTML. Terbuka: view `Print/print_po_*` dan `Pembelian/modal_po` tidak ditemukan di repo; nomor PO `MAX` tanpa lock. Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 11](phase-7-metode-pembelian-batch-11.md).

## Sebelumnya — Fase 7 batch 10 SELESAI (100/138 endpoint), 15 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 34/72. Batch 10 = 10 endpoint (`modal_detail_pengajuan`, `modal_pemilihan`, `modal_hasil_pengajuan`, `print_hasil_pemilihan`, `approval`, `server_side_approval`, `modal_detail_approve`, `modal_approve`, `purchase_order`, `server_side_purchase_order`); berikutnya batch 11 hanya jika diminta.

Verifikasi: `metode_pembelian/tests/Batch10_audit_test.php` 202 skenario (RED 0 event, lalu GREEN; termasuk model asli); Batch7/8/9, ros, PR Batch1-6 PASS; semua tes batch Fase 7 PASS juga di PHP 7.4.33; fondasi recorder tidak berubah. Perubahan perilaku: endpoint berizin (View/Manage); pemilihan supplier hanya RFQ AJU/Y dan approve hanya APV/Y, hanya untuk baris milik RFQ itu; transaksi terperiksa; kegagalan JSON `status: 0`; akses menu ditolak dicatat lalu dialihkan ke dashboard; model approval/PO tidak lagi menyambung `category`/`order`/`dir`/`start`/`length`/nomor RFQ/PO mentah ke SQL dan meng-escape keluaran. Terbuka: `getAcccesmenu()` dan view `Pembelian/*`/`Print/print_pemilihan_non_material` tidak ditemukan di repo. Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 10](phase-7-metode-pembelian-batch-10.md).

## Sebelumnya — Fase 7 batch 9 SELESAI (90/138 endpoint), 15 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 24/72. Batch 9 = 10 endpoint (`hapus_rfq`, `save_checked_rfq`, `changeSpec`, `perbandingan`, `server_side_perbandingan`, `add_perbandingan`, `modal_detail_perbandingan`, `pengajuan_rfq`, `pengajuan`, `server_side_pengajuan`); berikutnya batch 10 hanya jika diminta.

Verifikasi: `metode_pembelian/tests/Batch9_audit_test.php` 191 skenario (RED 0 event, lalu GREEN; termasuk model asli); Batch7/8, ros, PR Batch1-6 PASS; semua tes batch Fase 7 PASS juga di PHP 7.4.33; regresi `audit_trail`, `alokasi`, `alokasi_kalibrasi`, penampung PASS; drift 72 method cocok. Perubahan perilaku: endpoint berizin (View/Add/Manage/Delete) dan bertransaksi terperiksa; `hapus_rfq` hanya RFQ OPN/N, `pengajuan_rfq` hanya PRS/Y, `add_perbandingan` hanya OPN/N atau PRS/Y dan hanya baris milik RFQ itu; model perbandingan/pengajuan tidak lagi menyambung `category`/`order`/`dir`/`start`/`length`/nomor RFQ mentah ke SQL dan meng-escape keluaran. Terbuka: `getAcccesmenu()` tidak ditemukan di repo. Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 9](phase-7-metode-pembelian-batch-9.md).

## Sebelumnya — Fase 7 batch 8 SELESAI (80/138 endpoint), 15 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 14/72. Batch 8 = 10 endpoint RFQ (`server_side_rfq`, `add_rfq`, `server_side_list_pr`, `save_rfq`, `modal_detail_rfq`, `modal_edit_rfq`, `modal_edit_rfq_print`, `update_rfq`, `cancel_sebagian_rfq`, `print_rfq`); berikutnya batch 9 hanya jika diminta.

Verifikasi: `metode_pembelian/tests/Batch8_audit_test.php` 187 skenario (RED 0 event, lalu GREEN; termasuk model asli); Batch7 53, ros Batch6/7, PR Batch1-6 PASS; semua tes batch Fase 7 PASS juga di PHP 7.4.33; regresi `audit_trail`, `alokasi`, `alokasi_kalibrasi`, penampung PASS; drift 72 method cocok. Perubahan perilaku: endpoint RFQ kini berizin (View/Add/Manage); model RFQ tidak lagi menyambung `category`/`order`/`dir`/`start`/`length`/nomor RFQ mentah ke SQL dan meng-escape keluaran; penulis bertransaksi terperiksa, tracking setelah commit; `update_rfq` hanya untuk RFQ terbuka dan memeriksa supplier/PR sebelum menghapus data lama; `print_rfq` memakai `include_once`. Terbuka: `getAcccesmenu()` dan berkas cetak RFQ tidak ditemukan di repo. Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 8](phase-7-metode-pembelian-batch-8.md).

## Sebelumnya — Fase 7 batch 7 SELESAI (70/138 endpoint), 15 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 52/52 dan **`ros` 14/14 selesai**, `metode_pembelian` 4/72. Batch 7 = 6 endpoint ROS (`get_po_by_supplier`, `add_custom_pembiayaan`, `del_custom_pib`, `save_ros`, `del_ros`, `req_payment_ros`) + 4 endpoint baca `metode_pembelian` (`pr`, `server_side_progress_pr`, `modal_detail_pr`, `rfq`); berikutnya batch 8 hanya jika diminta.

Verifikasi: `ros/tests/Batch7_audit_test.php` 103 dan `metode_pembelian/tests/Batch7_audit_test.php` 53 skenario (RED 0 event, lalu GREEN); Batch1-6 PR dan ros Batch6 PASS; semua tes batch Fase 7 PASS juga di PHP 7.4.33; regresi `audit_trail`, `alokasi`, `alokasi_kalibrasi`, penampung PASS; drift 52/14/72 cocok. Perubahan perilaku: endpoint tulis ROS kini berizin (Add/Manage/Delete) dan bertransaksi terperiksa; ubah/hapus/ajukan pembayaran hanya untuk ROS draf; `req_payment_ros` tidak lagi `print_r`/`exit`; `Metode_pembelian_model::query_data_json_progress_pr_new` tidak lagi menyambung `order`/`dir`/`start`/`length` mentah ke SQL. Risiko tinggi terbuka: unggah file ROS tanpa batasan tipe. Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 7](phase-7-ros-metode-batch-7.md).

## Sebelumnya — Fase 7 batch 6 SELESAI (60/138 endpoint), 15 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: **`purchase_request` selesai 52/52**, `ros` 8/14, `metode_pembelian` 0/72. Batch 6 = 2 endpoint tulis PR terakhir (`saveEditInventorylama`, `saveEditInventoryOld`) + 8 endpoint baca `ros` (`index`, `add`, `edit`, `view`, `data_side_ros`, `get_no_po_detail`, `hitung_custom_pib`, `refresh_list_pib`); berikutnya batch 7 hanya jika diminta.

Verifikasi: `purchase_request/tests/Batch6_audit_test.php` 8 dan `ros/tests/Batch6_audit_test.php` 78 skenario (RED 0 event, lalu GREEN); Batch1-5 PR PASS; seluruh tes batch Fase 7 PASS juga di PHP 7.4.33; regresi `audit_trail`, `alokasi`, `alokasi_kalibrasi`, penampung PASS; drift `purchase_request` 52 dan `ros` 14 cocok. Perubahan perilaku: empat endpoint ROS butuh `ROS.View` (sebelumnya tanpa izin); `Ros_model` tidak lagi menyambung `order`/`dir`/`start`/`length` mentah ke SQL dan kolom urut tak terpetakan tidak lagi SQL error; ROS tidak ada = 404; keluaran di-escape; kedua endpoint PR tetap fatal (`Pr_model::generate_id` tidak ada). Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 6](phase-7-ros-batch-6.md).

## Sebelumnya — Fase 7 batch 5 SELESAI (50/138 endpoint), 15 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 50/52 (batch 1-5), `metode_pembelian` 0/72, `ros` 0/14. Batch 5 = 10 endpoint tulis (`approval`, `SaveNew`, `SaveEdit`, `Approved`, `delDetail`, `deletePenawaran`, `saveNewPenawaran`, `saveEditPenawaran`, `SaveEditHeader`, `saveEditInventory`); berikutnya batch 6 hanya jika diminta.

Verifikasi: `purchase_request/tests/Batch5_audit_test.php` 142 skenario (RED 0 event, lalu GREEN); Batch1-4 PASS; kelima tes batch juga PASS di PHP 7.4.33; regresi `audit_trail`, `alokasi`, `alokasi_kalibrasi`, penampung PASS; drift 52 method cocok. Perubahan perilaku: `approval` butuh `List_Outstanding_PR.View`; ubah/hapus untuk record yang tidak ada kini gagal (dulu dilaporkan sukses); transaksi dan commit diperiksa; kunci array tanpa kutip di `SaveNew`/`SaveEdit` tidak lagi melempar Error di PHP 8; kurs nol/tidak ada ditolak; `saveEditInventory` tetap fatal (`Pr_model::generate_id` tidak ada). Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 5](phase-7-purchase-request-batch-5.md).

## Sebelumnya — Fase 7 batch 4 SELESAI (40/138 endpoint), 15 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 40/52 (batch 1-4), `metode_pembelian` 0/72, `ros` 0/14. Batch 4 = 8 lookup inventori + 2 endpoint tulis (`request_approval`, `update_dtpr`); berikutnya batch 5 (semuanya tulis) hanya jika diminta.

Verifikasi: `purchase_request/tests/Batch4_audit_test.php` 103 skenario (RED 0 event, lalu GREEN; termasuk 4 tes `Pr_model` asli); regresi Batch1 58, Batch2 68, Batch3 98, `audit_trail`, `alokasi`, `alokasi_kalibrasi`, penampung PASS; drift 52 method cocok. Perubahan perilaku: lookup butuh `List_Outstanding_PR.View`; `request_approval` butuh Add dan kini gagal untuk PR yang tidak ada; `update_dtpr` butuh Manage, atomik, dan tidak menimpa `kode_barang` kosong; `Pr_model::level_2/level_3/compotition/bentuk` di-bind (dipakai juga `incoming`, `purchase_order`). Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 4](phase-7-purchase-request-batch-4.md).

## Sebelumnya — Fase 7 batch 3 SELESAI (30/138 endpoint), 15 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 30/52 (batch 1-3), `metode_pembelian` 0/72, `ros` 0/14. Batch 3 = 10 lookup AJAX; berikutnya batch 4 hanya jika diminta.

Verifikasi: `purchase_request/tests/Batch3_audit_test.php` 98 skenario (RED 0 event, lalu GREEN); regresi Batch1 58, Batch2 68, `audit_trail`, `alokasi`, `alokasi_kalibrasi`, penampung PASS; drift 52 method cocok. Perubahan perilaku: kesepuluh lookup butuh `List_Outstanding_PR.View`; input tidak valid 400 dan data tidak ada 404 tanpa body; SQL di-bind dan keluaran di-escape; `carimsprofit` tidak lagi melempar Error di PHP 8. Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 3](phase-7-purchase-request-batch-3.md).

## Sebelumnya — Fase 7 batch 2 SELESAI (20/138 endpoint), 15 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 sedang dikerjakan: `purchase_request` 20/52 (batch 1-2), `metode_pembelian` 0/72, `ros` 0/14. Batch 2 = 10 endpoint cetak, penawaran, dan lookup AJAX; berikutnya batch 3 hanya jika diminta.

Verifikasi: `purchase_request/tests/Batch2_audit_test.php` 68 skenario (RED 0 event, lalu GREEN); regresi Batch1 58, `audit_trail`, `alokasi`, `alokasi_kalibrasi`, penampung PASS; drift 52 method cocok. Perubahan perilaku: `PrintH2`, `AddMaterial`, `CariBentuk`, `CariIdBentuk` butuh `List_Outstanding_PR.View`; input lookup tidak valid = 400 dan data tidak ada = 404 tanpa body; ID di-bind dan keluaran di-escape; `viewBentuk` tetap gagal (`Bentuk_model` tidak ada). Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 2](phase-7-purchase-request-batch-2.md).

## Sebelumnya — Fase 7 batch 1 SELESAI (10/138 endpoint), 15 Desember 2026

Fase 0-6 selesai (356 endpoint). Fase 7 (Purchasing Request dan RFQ: `purchase_request` 52, `metode_pembelian` 72, `ros` 14 = 138 endpoint, 14 batch) sedang dikerjakan. Batch 1 = 10 endpoint halaman baca `purchase_request` selesai; berikutnya batch 2 hanya jika diminta.

Verifikasi: `purchase_request/tests/Batch1_audit_test.php` 58 skenario (RED 0 event, lalu GREEN); regresi `audit_trail`, `alokasi`, `alokasi_kalibrasi`, penampung PASS; drift 52 method cocok. Perubahan perilaku: `View_depart` butuh `List_Outstanding_PR.View`; PR yang tidak ada pada `View`/`view_asset` kini 404; ID di-bind. Tidak ada migrasi. Menu/DB live dan browser tidak diperiksa. [Laporan batch 1](phase-7-purchase-request-batch-1.md). Checkpoint di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Sebelumnya — Fase 6 SELESAI (32/32 endpoint), 15 Desember 2026

Fase 0-6 selesai (356 endpoint). Batch 4 menutup `alokasi_transaksi_bank` 2/2 dan `alokasi_pembayaran` 2/2; seluruh scope cocok dengan 32 method publik (nama, baris, `beginAudit`, SHA-256 controller). Fase 7 belum dimulai.

PASS: `Penampung_audit_test.php` 44 skenario (RED 0 event, lalu GREEN), seluruh suite Fase 6, suite audit Fase 4. Seluruh tes `*audit_test.php` lintas modul 33/37 PASS; empat gagal di luar Fase 6 (`request_mutasi` Batch1-3 dan `pengajuan_rutin` Batch1) dicatat terbuka, bukan dianggap lulus. Tanpa browser, DB bisnis, migrasi, commit/push. [Laporan penutupan](phase-6-completion.md), [batch 4](phase-6-alokasi-batch-4.md). Checkpoint di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Sebelumnya — Fase 6 batch 3 SELESAI (28/32 endpoint), 15 Desember 2026

Fase 0-5 selesai (324 endpoint). Fase 6 sedang dikerjakan: `alokasi` 17/17 dan `alokasi_kalibrasi` 7/7 selesai, `alokasi_pengembalian_kasbon` 2/2 dan `alokasi_mutasi` 2/2 selesai; sisa `alokasi_transaksi_bank` dan `alokasi_pembayaran` (4 endpoint, batch 4) lalu `phase-6-completion.md`.

Verifikasi: `alokasi_kalibrasi/tests/Batch3_audit_test.php` 37 dan `alokasi/tests/Penampung_audit_test.php` 22 skenario (RED 0 event, lalu GREEN); regresi `alokasi`, `alokasi_kalibrasi`, `audit_trail`, `penerimaan_uang`, `penerimaan_pph_23` PASS. Perubahan perilaku: `save_alokasi` kalibrasi butuh `Alokasi.Add`, tanpa pilihan baru tidak menulis, sukses hanya setelah commit; `get_jenis_bank` bank hilang tidak lagi error. Tes yang butuh MySQL, menu/DB live dan browser tidak diperiksa. [Laporan batch 3](phase-6-alokasi-batch-3.md).

## Sebelumnya — Fase 6 batch 2 SELESAI (20/32 endpoint), 13 Desember 2026

Fase 0-5 selesai (324 endpoint). Fase 6 sedang dikerjakan: `alokasi` 17/17 selesai, `alokasi_kalibrasi` 3/7, empat modul penampung 0/8. Batch 2 = `alokasi` 7 (split, review upload, approve/delete/update pending) + `alokasi_kalibrasi` 3 (index, upload, bank terakhir). Berikutnya batch 3 (`alokasi_kalibrasi` 4 + dua penampung) hanya jika diminta.

Verifikasi: `alokasi/tests/Batch2_audit_test.php` 98 dan `alokasi_kalibrasi/tests/Batch2_audit_test.php` 20 skenario (RED 0 event, lalu GREEN); regresi `alokasi`, `audit_trail`, `penerimaan_uang`, `penerimaan_pph_23` PASS. Perubahan perilaku: approve/update/delete review upload kini hanya menyentuh baris pending dan memakai izin Manage/Delete (tanpa grant otomatis); 0 baris terdampak bukan lagi sukses. Menu/DB live dan browser tidak diperiksa. [Laporan batch 2](phase-6-alokasi-batch-2.md).

## Terbaru — Fase 6 batch 1 `alokasi` SELESAI (10/32 endpoint), 13 Desember 2026

Fase 0-5 selesai (324 endpoint). Fase 6 sedang dikerjakan: cakupan direvisi dari 22 menjadi 32 endpoint (`alokasi` 17, `alokasi_kalibrasi` 7, empat modul penampung baru 8). Batch 1 = 10 endpoint `alokasi` (7 baca, 3 tulis) selesai; berikutnya batch 2 (`alokasi` 7 + `alokasi_kalibrasi` 3) hanya jika diminta.

Verifikasi: `Batch1_audit_test.php` 80 skenario (RED 0 event, lalu GREEN); regresi `audit_trail`, `penerimaan_uang`, `penerimaan_pph_23`, dan tes `alokasi` PASS. Perubahan perilaku: izin `Alokasi.Add` kini wajib pada upload/simpan; migrasi `006_grant_alokasi_add_manage_delete.sql` belum dijalankan. Menu/DB live dan browser tidak diperiksa. [Laporan batch 1](phase-6-alokasi-batch-1.md).

## Terbaru — Fase 5 SELESAI (28/28 endpoint), 23 November 2026

Penerimaan_uang 18/18 dipertahankan; batch 3 menutup penerimaan_pph_23 4/4, unlocated_penerimaan 3/3 dan historical_alokasi 3/3. Seluruh scope audit cocok dengan 28 method publik; posisi dan hash controller diperbarui pada manifest. Fase 6 belum dimulai.

PASS: audit Fase 5 36/61/73 skenario + 153 native checks; integrasi invoice/receipt MariaDB 1.050 checks; fondasi audit MariaDB terisolasi; delapan lint PHP dan whitespace scoped. Regresi audit gabungan 43/45 PASS (dua fixture fase 1 tanpa jenis_pr). Regresi penerimaan tambahan 22/28 PASS; kegagalan historis dan satu tes khusus container dicatat terbuka, bukan dianggap lulus. Recorder/logger bersama tidak berubah.

PPh dua transaksi dapat menghasilkan partial dan kini dilaporkan akurat; rollback unlocated mempertahankan pembatalan seluruh sibling satu parent. Tanpa browser, DB bisnis, migrasi aplikasi, commit/push atau deployment. [Laporan penutupan](phase-5-completion.md), [batch 3](phase-5-penerimaan-pph-unlocated-historical-batch-3.md). Checkpoint di bawah bersifat historis; acuan utama docs/task-progress.md.

## Terbaru — Fase 5 batch 2 `penerimaan_uang` SELESAI (18/28 endpoint), 10 November 2026

Fase 0-4 selesai. Fase 5 sedang dikerjakan: `penerimaan_uang` 18/18 (batch 1 dan 2), sisa batch 3 (`penerimaan_pph_23`, `unlocated_penerimaan`, `historical_alokasi`, 10 endpoint) hanya jika diminta.

Verifikasi: `Batch2_audit_test.php` 61 skenario (RED 0 event, lalu GREEN); `Batch1_audit_test.php` 36; regresi `penerimaan_uang`, `audit_trail`, dan Fase 4 PASS. Menu/DB live dan browser tidak diperiksa. Tidak ada commit.

[Laporan batch 2](C:/web_dev/sendigs_finance/docs/audits/phase-5-penerimaan-uang-batch-2.md). Checkpoint di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Terbaru — Fase 5 batch 1 `penerimaan_uang` SELESAI (10/28 endpoint), 10 November 2026

Fase 0-4 selesai. Fase 5 sedang dikerjakan: `penerimaan_uang` batch 1 (10 endpoint baca/preview) selesai; `penerimaan_uang` kini 18 endpoint (baseline 8) sehingga Fase 5 = 28 endpoint. Berikutnya batch 2 (8 endpoint, jalur tulis) hanya jika diminta.

Verifikasi: `Batch1_audit_test.php` 36 skenario (RED 0 event, lalu GREEN); regresi `penerimaan_uang`, `audit_trail`, dan Fase 4 PASS; empat tes gagal di luar perubahan dicatat di laporan. Menu/DB live dan browser tidak diperiksa. Tidak ada commit.

[Laporan batch 1](C:/web_dev/sendigs_finance/docs/audits/phase-5-penerimaan-uang-batch-1.md). Checkpoint di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Terbaru — Fase 4 SELESAI (60/60 endpoint), 9 November 2026

Fase 0–4 selesai. Fase 4: `plan_tagih` 8/8, `actual_plan_tagih` 11/11, `approval_invoice_so` 3/3, `invoicing` 38/38 (baseline 58; `invoicing` +2). Berikutnya Fase 5 (`penerimaan_uang` batch 1) hanya jika diminta.

Verifikasi: skrip drift terhadap kode 60/60; RED terkonfirmasi untuk keempat modul; seluruh suite Fase 0–3 dan PR Stok PASS segar; baseline gagal tidak bertambah di luar dua tes `invoicing` yang tidak terkait (`Ui_list_client_test.js`, `Wapu_repair_test.php`). Menu/DB live dan browser tidak diperiksa. Tidak ada commit.

[Laporan penutupan](C:/web_dev/sendigs_finance/docs/audits/phase-4-completion.md). Checkpoint di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Terbaru — Fase 3 SELESAI (130/130 endpoint), 9 November 2026

Fase 0, 1, 2, dan 3 selesai. Fase 3: `expense` 92/92, `petty_cash_master` 7/7, `expense_petty_cash` 25/25, `petty_cash_vuca_sustain` 6/6. Berikutnya Fase 4 (Penagihan dan invoice, modul pertama `plan_tagih`) hanya jika diminta.

Verifikasi: skrip drift terhadap kode 130/130; seluruh suite Fase 0–3 dan PR Stok PASS pada eksekusi segar kecuali 4 kegagalan baseline yang bukan akibat Fase 3 (`audit_trail/Integration_test`, `expense/Query_state_test`, `expense/Visibility_test`, `petty_cash_vuca_sustain/paid_status_test`). Menu/DB live dan browser tidak diperiksa. Tidak ada commit.

[Laporan penutupan](C:/web_dev/sendigs_finance/docs/audits/phase-3-completion.md). Checkpoint di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Terbaru — Expense batch 7 (Kasbon Non-PO Detail Delete, Kasbon PR Fetch, Ganti Expense Detail Add, Refresh Kasbon Non-PR, Refresh Expense Kembalian, Kembalian Expense Detail Delete, Copy PR Doc, Transport Input List, Transport Req Finance List, Transport Req Approval List 10/10 endpoint selesai), 15 Oktober 2026

Modul **Expense 70/83 endpoint (Batch 1, 2, 3, 4, 5, 6, & 7 selesai)**. **Fase 3 sedang dikerjakan (70/121 endpoint selesai)**:
- Expense: 70/83 endpoint (Batch 1, 2, 3, 4, 5, 6, & 7 selesai; Batch 8–9 pending: 13 endpoint)
- Expense Petty Cash: 0/25 endpoint (Batch 1–3 pending)
- Petty Cash Master: 0/7 endpoint pending
- Petty Cash VUCA Sustain: 0/6 endpoint pending

Fase 0 (fondasi), Fase 1 (55/55), dan Fase 2 (51/51) telah selesai 100% dan terverifikasi.

PASS: 48 skenario + 1 subprocess baru pada `Batch7_audit_test.php`; 50 skenario + 1 subprocess pada `Batch6_audit_test.php`; 57 skenario + 1 subprocess pada `Batch5_audit_test.php`; 51 skenario + 1 subprocess pada `Batch4_audit_test.php`; 59 skenario + 1 subprocess pada `Batch3_audit_test.php`; 54 skenario + 1 subprocess pada `Batch2_audit_test.php`; 36 skenario + 1 subprocess pada `Batch1_audit_test.php`; seluruh suite audit regresi Fase 1 dan Fase 2 PASS. Tanpa browser/migration/DB bisnis writes/commit.

[Laporan batch 7](C:/web_dev/sendigs_finance/docs/audits/phase-3-expense-batch-7.md). Checkpoint sebelumnya di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Sebelumnya — Expense batch 6 (Petty Cash Create/Edit/View, Get COA Budget, Reject, Reject Manage, Review, Return Confirm, Get PR Non-PO, Del Detail 10/10 endpoint selesai), 15 Oktober 2026

Modul **Expense 60/83 endpoint (Batch 1, 2, 3, 4, 5, & 6 selesai)**. **Fase 3 sedang dikerjakan (60/121 endpoint selesai)**:
- Expense: 60/83 endpoint (Batch 1, 2, 3, 4, 5, & 6 selesai; Batch 7–9 pending: 23 endpoint)
- Expense Petty Cash: 0/25 endpoint (Batch 1–3 pending)
- Petty Cash Master: 0/7 endpoint pending
- Petty Cash VUCA Sustain: 0/6 endpoint pending

Fase 0 (fondasi), Fase 1 (55/55), dan Fase 2 (51/51) telah selesai 100% dan terverifikasi.

PASS: 50 skenario + 1 subprocess baru pada `Batch6_audit_test.php`; 57 skenario + 1 subprocess pada `Batch5_audit_test.php`; 51 skenario + 1 subprocess pada `Batch4_audit_test.php`; 59 skenario + 1 subprocess pada `Batch3_audit_test.php`; 54 skenario + 1 subprocess pada `Batch2_audit_test.php`; 36 skenario + 1 subprocess pada `Batch1_audit_test.php`; seluruh suite audit regresi Fase 1 dan Fase 2 PASS. Tanpa browser/migration/DB bisnis writes/commit.

[Laporan batch 6](C:/web_dev/sendigs_finance/docs/audits/phase-3-expense-batch-6.md). Checkpoint sebelumnya di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Sebelumnya — Expense batch 5 (Transport Save, List Req Transport, Get Transport, Transport Edit, Transport View, Transport Req Approve, Transport Approve, Transport Delete, Transport Req Delete, Petty Cash 10/10 endpoint selesai), 15 Oktober 2026

## Sebelumnya — Expense batch 4 (Transport Request Finance, All, List, Create, Save, Edit, Print, View, Transport List, Create 10/10 endpoint selesai), 15 Oktober 2026

Modul **Expense 40/83 endpoint (Batch 1, 2, 3, & 4 selesai)**. **Fase 3 sedang dikerjakan (40/121 endpoint selesai)**:
- Expense: 40/83 endpoint (Batch 1, 2, 3, & 4 selesai; Batch 5–9 pending: 43 endpoint)
- Expense Petty Cash: 0/25 endpoint (Batch 1–3 pending)
- Petty Cash Master: 0/7 endpoint pending
- Petty Cash VUCA Sustain: 0/6 endpoint pending

Fase 0 (fondasi), Fase 1 (55/55), dan Fase 2 (51/51) telah selesai 100% dan terverifikasi.

PASS: 51 skenario + 1 subprocess baru pada `Batch4_audit_test.php`; 59 skenario + 1 subprocess pada `Batch3_audit_test.php`; 54 skenario + 1 subprocess pada `Batch2_audit_test.php`; 36 skenario + 1 subprocess pada `Batch1_audit_test.php`; seluruh suite audit regresi Fase 1 dan Fase 2 PASS. Tanpa browser/migration/DB bisnis writes/commit.

[Laporan batch 4](C:/web_dev/sendigs_finance/docs/audits/phase-3-expense-batch-4.md). Checkpoint sebelumnya di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Sebelumnya — Expense batch 3 (Petty Cash Print, Approvals, Expense Save/Delete, Budget Check, Transport Mgmt 10/10 endpoint selesai), 15 Oktober 2026

Modul **Expense 30/83 endpoint (Batch 1, 2, & 3 selesai)**. **Fase 3 sedang dikerjakan (30/121 endpoint selesai)**:
- Expense: 30/83 endpoint (Batch 1, 2, & 3 selesai; Batch 4–9 pending: 53 endpoint)
- Expense Petty Cash: 0/25 endpoint (Batch 1–3 pending)
- Petty Cash Master: 0/7 endpoint pending
- Petty Cash VUCA Sustain: 0/6 endpoint pending

Fase 0 (fondasi), Fase 1 (55/55), dan Fase 2 (51/51) telah selesai 100% dan terverifikasi.

PASS: 59 skenario + 1 subprocess baru pada `Batch3_audit_test.php`; 54 skenario + 1 subprocess pada `Batch2_audit_test.php`; 36 skenario + 1 subprocess pada `Batch1_audit_test.php`; seluruh suite audit regresi Fase 1 dan Fase 2 PASS. Tanpa browser/migration/DB bisnis writes/commit.

[Laporan batch 3](C:/web_dev/sendigs_finance/docs/audits/phase-3-expense-batch-3.md). Checkpoint sebelumnya di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Sebelumnya — Expense batch 2 (Approval/Delete Kasbon & Expense Views 10/10 endpoint selesai), 15 Oktober 2026

## Sebelumnya — Expense batch 1 (Kasbon Dasar 10/10 endpoint selesai), 14 Oktober 2026

Modul **Expense 10/83 endpoint (Batch 1 selesai)**. **Fase 3 sedang dikerjakan (10/121 endpoint selesai)**:
- Expense: 10/83 endpoint (Batch 1 selesai; Batch 2–9 pending: 73 endpoint)
- Expense Petty Cash: 0/25 endpoint (Batch 1–3 pending)
- Petty Cash Master: 0/7 endpoint pending
- Petty Cash VUCA Sustain: 0/6 endpoint pending

Fase 0 (fondasi), Fase 1 (55/55), dan Fase 2 (51/51) telah selesai 100% dan terverifikasi.

PASS: 37 skenario + 1 subprocess baru pada `Batch1_audit_test.php`; `Kasbon_attachments_test.php` PASS; seluruh suite audit regresi Fase 1 dan Fase 2 PASS. Tanpa browser/migration/DB bisnis writes/commit.

[Laporan batch 1](C:/web_dev/sendigs_finance/docs/audits/phase-3-expense-batch-1.md). Checkpoint sebelumnya di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Sebelumnya — Pengajuan Rutin batch 2 & Penutupan Fase 2 (51/51 endpoint), 14 Oktober 2026

Modul **Pengajuan Rutin 12/12 endpoint (100% tuntas)**. **Fase 2 resmi 51/51 endpoint selesai (100% tuntas)**:
- Pembayaran Material: 18/18 endpoint
- Request Mutasi: 21/21 endpoint
- Pengajuan Rutin: 12/12 endpoint

Seluruh Fase 0, Fase 1, dan Fase 2 telah selesai dan terverifikasi. Sisa 0 endpoint pending di Fase 2.

PASS: 13 skenario + satu subprocess baru pada `Batch2_audit_test.php`; 58 skenario + satu subprocess pada `Batch1_audit_test.php`; seluruh suite audit regresi Fase 1 dan Fase 2 PASS. `JournalRoutingTest` memiliki 1 failure simulator baseline yang tidak berubah (13 PASS / 1 FAIL). Menu/DB live belum dicek karena Docker API permission denied. Tanpa browser/migration/DB bisnis writes/commit.

[Laporan batch 2](C:/web_dev/sendigs_finance/docs/audits/phase-2-pengajuan-rutin-batch-2.md). Checkpoint sebelumnya di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Terbaru — Pengajuan Rutin batch 1 selesai, 14 Oktober 2026

Modul **Pengajuan Rutin 10/12 endpoint (Batch 1 selesai)**. Fase 2 **49/51 selesai**: Pembayaran Material 18/18, Request Mutasi 21/21, Pengajuan Rutin 10/12. Sisa 2 endpoint pending untuk Batch 2 (`reject`, `get_pengajuan_periodik`). Fase 0/1 tetap selesai.

PASS: 60 skenario + satu subprocess baru pada `Batch1_audit_test.php`; seluruh suite audit regresi Fase 1 dan Fase 2 (Mutasi B1-B3, Material B1-B2, Payment B1-B5, Approval, Record) PASS. `JournalRoutingTest` memiliki 1 failure simulator baseline yang tidak berubah (13 PASS / 1 FAIL). Menu/DB live belum dicek karena Docker API permission denied. Tanpa browser/migration/DB bisnis writes/commit.

[Laporan batch 1](C:/web_dev/sendigs_finance/docs/audits/phase-2-pengajuan-rutin-batch-1.md). Checkpoint sebelumnya di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Terbaru — Request Mutasi batch 3 selesai, 14 Oktober 2026

Modul **Request Mutasi 21/21 endpoint (100% tuntas)**. Fase 2 **39/51 selesai**: Pembayaran Material 18/18, Request Mutasi 21/21. Sisa 12 endpoint pending (seluruhnya di modul Pengajuan Rutin). Fase 0/1 tetap selesai.

PASS: 10 skenario + satu subprocess baru pada `Batch3_audit_test.php`; 391 skenario + dua subprocess pada `Batch1_audit_test.php`; 275 skenario + dua subprocess pada `Batch2_audit_test.php`; seluruh suite audit dan legacy Request Mutasi PASS. `JournalRoutingTest` memiliki 1 failure simulator baseline yang tidak berubah (13 PASS / 1 FAIL). Menu/DB live belum dicek karena Docker API permission denied. Tanpa browser/migration/DB bisnis writes/commit.

[Laporan batch 3](C:/web_dev/sendigs_finance/docs/audits/phase-2-request-mutasi-batch-3.md). Checkpoint sebelumnya di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Terbaru — Request Mutasi batch 2 selesai, 13 Oktober 2026

Fase 2 **38/51 selesai**: Pembayaran Material 18/18, Request Mutasi 20/21. Sisa 13 endpoint pending (1 Request Mutasi `getMataUangByKode`, 12 Pengajuan Rutin). Fase 0/1 tetap selesai.

PASS: 276 skenario + dua subprocess baru pada `Batch2_audit_test.php`; 392 skenario + dua subprocess pada `Batch1_audit_test.php`; seluruh 24 suite audit dan legacy Request Mutasi PASS; lint PHP, diff check dan pemeriksaan satu metode pending. `JournalRoutingTest` memiliki 1 failure simulator baseline yang tidak berubah (13 PASS / 1 FAIL); tidak diperbaiki/dilemahkan dalam task ini. Menu/DB live belum dicek karena Docker API permission denied. Tanpa browser/migration/DB bisnis writes/commit.

[Laporan batch 2](C:/web_dev/sendigs_finance/docs/audits/phase-2-request-mutasi-batch-2.md). Checkpoint sebelumnya di bawah bersifat historis; acuan utama `docs/task-progress.md`.

## Terbaru — Request Mutasi batch 1 selesai, 13 Oktober 2026

Fase 2 **28/51 selesai**: Pembayaran Material 18/18, Request Mutasi 10/21. Berhenti setelah Request Mutasi batch 1 sesuai user; sebelas Request Mutasi dan dua belas Pengajuan Rutin pending. Berikutnya Request Mutasi batch 2 jika diminta. Fase 0/1 tetap selesai.

PASS: 394 skenario + dua subprocess baru; 17 suite audit regresi; lima suite legacy Request Mutasi; lint empat PHP, diff check dan pemeriksaan sebelas metode pending. JournalRoutingTest memiliki satu failure simulator yang identik dengan baseline sebelum perubahan (13PASS/1FAIL); tidak diperbaiki/dilemahkan dalam task ini. Menu/DB live belum dicek karena Docker permission denied. Tanpa browser/migration/DB bisnis writes/commit.

[Laporan batch](C:/web_dev/sendigs_finance/docs/audits/phase-2-request-mutasi-batch-1.md). Checkpoint sebelumnya di bawah bersifat historis; acuan utama docs/task-progress.md.

## Checkpoint terbaru — 13 Oktober 2026, pembayaran_material selesai

Fase 2 **18/51 endpoint selesai**: pembayaran_material batch 1 (10) dan batch 2 (8) terverifikasi. Fase 0/1 tetap selesai. User membatasi sesi sampai batch 2; request_mutasi (21) dan pengajuan_rutin (12) belum dimulai. Berikutnya request_mutasi batch 1 hanya jika diminta.

PASS: batch 1 246 skenario, batch 2 551 skenario, tiga subprocess shutdown, seluruh 15 suite regresi existing, lint empat PHP dan diff check. Manifest SHA/line/status diperbarui. Menu/DB live belum diperiksa karena Docker API permission denied; tanpa browser, migration, penulisan DB bisnis atau commit. [Laporan batch 2](C:/web_dev/sendigs_finance/docs/audits/phase-2-pembayaran-material-batch-2.md); checkpoint utama tetap docs/task-progress.md.

Bagian Fase 1 di bawah adalah checkpoint historis sebelum implementasi Fase 2.

> Checkpoint utama sekarang `docs/task-progress.md`; rencana utama `docs/implementation-plan.md`. Pembaruan penyelesaian Fase 1 (2026-10-11 WIB) di bawah menggantikan status batch 2/3/4 historis pada bagian lama dokumen ini.

## Pembaruan terbaru — Fase 1 selesai (55/55 endpoint)

Fase 1 kini **55/55 endpoint selesai (100%)**. Seluruh 5 batch `Request_payment` (46/46 endpoint), `Approval_request_payment` (4/4 endpoint), dan `Record_request_payment` (5/5 endpoint) telah terinstrumentasi dan lulus verifikasi. Fase 2–20 belum selesai rollout/verifikasi akhir. PR Stok 24 endpoint tetap lulus regresi.

Pekerjaan berikutnya **Fase 2** (`pembayaran_material`, `request_mutasi`, `pengajuan_rutin` — 51 endpoint baseline).

Validasi: batch 5 `Request_payment` 371 skenario, `Approval_request_payment` 60 skenario, `Record_request_payment` 57 skenario, batch 4 810, batch 3 282, batch 2 242, batch 1 94, tujuh suite Audit Trail, PR Stok 24 endpoint; **15 suite PASS**, lint 13 file PHP PASS, diff whitespace PASS. Tidak ada browser, live business DB writes, atau migration. Lihat `phase-1-request-payment-batch-5.md`. Hash terbaru: `Request_payment.php` (`956b4a03c006af1d2076f395da9e118ad3112770c3b0f8c24e2b4df72fed5409`), `Approval_request_payment.php` (`20512fa49e8037846b3cb7525804074452c83d0736066af36f09f9d8c57a849f`), `Record_request_payment.php` (`3e7d9e5ae5e6cdd4cba142710f1433b346863b766e8889a043643b51094922c8`); manifest status/line/hash ketiga modul Fase 1 diperbarui tanpa merebaseline modul lain.

Bagian setelah garis ini merupakan checkpoint historis batch 2; jangan gunakan daftar "Batch berikutnya" lama sebagai instruksi eksekusi terbaru.

---

Diperbarui (WIB): 2026-10-11T00:12:19+07:00

## Workspace terverifikasi

Branch **main**. Reset dan pergantian branch sempat menghilangkan integrasi tracked. Integrasi fondasi, autentikasi, menu, PR Stok dan Request Payment batch 1 sudah dipulihkan pada kode main dan semua sembilan suite kembali PASS. Lihat `audit-recheck-main-2026-10-10.md`. Jangan menggunakan SHA/checkpoint development sebagai bukti kode main telah terverifikasi.

## Workspace terverifikasi

Branch **main**. Reset/checkout sempat menghilangkan integrasi tracked. Fondasi, autentikasi, menu, PR Stok dan Request Payment batch 1 dipulihkan pada kode main; semua sembilan suite PASS. Lihat `audit-recheck-main-2026-10-10.md`. Hash historis development tidak menjadi bukti verifikasi kode main.

## Status saat ini

**Fase 0 selesai; Fase 1 sedang dikerjakan.** Batch 1–2 request_payment selesai (20 endpoint). Batch 3–5 dan approval_request_payment/record_request_payment belum dikerjakan. Fase 2–20 belum dikerjakan. PR Stok tetap lolos regresi.

Baseline, fase, batch dan status setiap endpoint tersimpan dalam `active-menu-audit-2026-10-10.json`. Klasifikasi audit awal tetap dipertahankan; `rollout_status` adalah status implementasi yang terpisah.

## Hasil Fase 0

- Library opt-in `Module_audit_recorder`: begin/complete, hasil akhir eksplisit, identitas snapshot, satu scope per request, fallback shutdown.
- Jembatan `history()` dan `simpan_aktifitas()` tetap menulis histories/log_aktifitas serta mempertahankan return. Saat scope aktif, audit didefer sampai complete; helper terlambat setelah complete tidak membuat duplikat.
- Tidak ada autoload recorder, perubahan schema/migrasi, atau instrumentasi controller bisnis pada fase ini.
- Pengujian recorder menggunakan helper/model/logger asli dengan persist fixture; subprocess memverifikasi shutdown nyata tanpa database.

## Urutan fase

| Fase | Nama | Status |
|---|---|---|
| 0 | Fondasi pencatatan | selesai |
| 1 | Request Payment | sedang dikerjakan (20/55 endpoint) |
| 2 | Pembayaran dan mutasi | belum dikerjakan |
| 3 | Expense dan petty cash | belum dikerjakan |
| 4 | Penagihan dan invoice | belum dikerjakan |
| 5 | Penerimaan dan riwayat | belum dikerjakan |
| 6 | Alokasi | belum dikerjakan |
| 7 | Purchasing Request dan RFQ | belum dikerjakan |
| 8 | Purchase Order | belum dikerjakan |
| 9 | PR Departemen dan Asset | belum dikerjakan |
| 10 | Incoming | belum dikerjakan |
| 11 | Outgoing dan stock | belum dikerjakan |
| 12 | Master inventory | belum dikerjakan |
| 13 | Harga referensi | belum dikerjakan |
| 14 | Master operasional | belum dikerjakan |
| 15 | Settings dan master keuangan | belum dikerjakan |
| 16 | Budget | belum dikerjakan |
| 17 | Jurnal | belum dikerjakan |
| 18 | Laporan operasional | belum dikerjakan |
| 19 | Laporan jurnal | belum dikerjakan |
| 20 | Verifikasi akhir | belum dikerjakan |

## Batch berikutnya

**Fase 1 / request_payment / batch 3:**

- `view_jurnal`
- `edit_jurnal`
- `jurnal_save`
- `list_return`
- `list_return_approval`
- `reject_approval`
- `approve_pengembalian_expense`
- `reject_pengembalian_expense`
- `search_payment_list`
- `search_req_payment`

Baca kode/model terbaru, cocokkan SHA manifest, periksa menu secara read-only,
dan tulis checklist cabang/metadata sebelum instrumentasi. Batch 2 selesai;
Fase 1 masih 20/55 dan tersisa 35 endpoint. Lihat phase-1-request-payment-batch-2.md.

## Kontrak penggunaan recorder

`begin($module, $methode, $context = array(), $dataKeys = array())` mengembalikan boolean penerimaan scope. `complete($message, $status = null, $context = array())` mengembalikan boolean keberhasilan penulis, bukan hasil bisnis. Konteks begin/complete hanya menerima `data` dan `sql`. Identitas berasal dari snapshot session; metadata default penulis lainnya tetap otomatis.

Contoh untuk fase selanjutnya (belum dipasang ke controller bisnis):

```php
$this->load->library('Module_audit_recorder');
// Hanya pada endpoint yang sudah diinstrumentasi; jangan aktifkan seluruh controller.
$this->module_audit_recorder->begin('request_payment', 'save_request',
    array('data' => array('no_dokumen' => $no_dokumen)),
    array('no_dokumen', 'amount', 'processed_count', 'failed_count'));
// Validasi dan proses bisnis tetap mengikuti implementasi endpoint.
$sql = $this->db->last_query(); // Query bisnis yang relevan, sebelum helper riwayat.
$saved = $this->db->trans_complete();
$this->module_audit_recorder->complete('Menyimpan pengajuan pembayaran', $saved ? 1 : 0,
    array('data' => array('amount' => $amount), 'sql' => $sql));
```

- Endpoint tetap menentukan hasil dari validasi/transaksi nyata; recorder tidak mengurai respons JSON atau mengasumsikan HTTP 200 sukses.
- Allowlist hanya data bisnis: scalar/null atau daftar scalar maksimum 100 item; objek/nested record ditolak. Maksimum 50 key, string 512 karakter, payload JSON 24 KiB. Key sensitif/PII tidak boleh masuk allowlist. Unknown key dibuang.
- Metadata explicit complete mengalahkan metadata helper lama dan begin. Status helper lama tidak menentukan hasil akhir. `legacy_event_count` menyatakan jumlah helper sebelum complete.
- SQL yang diberikan helper terakhir dapat dipakai; SQL explicit complete (termasuk null) mengalahkannya. Penulis existing menyamarkan literal. Fallback tidak menyimpan buffered SQL.
- Invalid begin tidak mengaktifkan fallback. Invalid complete mengembalikan false dan scope tetap aktif untuk koreksi; jika tidak diperbaiki, shutdown mencatat interrupted.
- Setelah complete valid, scope ditutup sebelum penulisan. Kegagalan penulis tidak di-retry sebagai kegagalan bisnis. Library tidak mengubah transaksi/last_query/insert_id.
- Pemanggilan `audit_log()` langsung tetap menulis langsung; di endpoint berscope baru, ganti pemanggilan audit langsung tersebut dengan complete agar satu aktivitas tidak menjadi dua log.
- Recorder tidak boleh menjadi endpoint publik controller; muat sebagai library. Scope tidak bersarang atau berganti modul di satu request. Panggilan model/HMVC turunannya adalah bagian dari scope luar.

## Pemeriksaan

PASS: Recorder, Logger, Legacy, Auth, Controller, Query, Menu, dan regresi PR Stok. Jalankan lagi setelah perubahan baru. PHP lint seluruh file PHP Fase 0 dan git diff --check wajib lolos. Tidak ada pengujian browser atau koneksi database bisnis.

## Risiko / TODO

- Fase 1 mencakup batch 1–2 request_payment. Masih 35 endpoint Fase 1 yang belum selesai; Fase 2–20 belum selesai. Rollout ini tidak berarti 70 modul sudah diinstrumentasi.
- Setter begin/complete harus dipasang pada semua jalur relevan endpoint yang dipilih saat fase bisnis; library tidak dapat menebak hasil commit.
- Metadata legacy yang tidak sesuai allowlist dibuang dan error generik dicatat tanpa payload.
- Hilangnya koneksi audit, crash server, SIGKILL/OOM dapat menyebabkan log tidak tersimpan.
- Riwayat lama tetap menulis melalui koneksi bisnis seperti sebelumnya; isolasi audit hanya berlaku pada insert logs.
- Tidak ada backfill, retensi otomatis, perubahan permission atau aturan bisnis.

## Hasil Fase 1 / batch 1

10 endpoint selesai. PASS 90 skenario fixture/subprocess controller asli, lint, tujuh suite Audit Trail dan regresi 24 endpoint PR Stok. Pengujian RED awal gagal karena belum ada event index; setelah implementasi GREEN. Recorder hanya dimulai pada endpoint batch 1. Detail perubahan/checklist ada di `phase-1-request-payment.md`. Tidak ada penulisan data bisnis atau pengujian browser.

## Pemeriksaan ulang dan pemulihan pada main

2026-10-10T23:35:59+07:00: seluruh 9 suite PASS; Request Payment batch 1 sekarang 94 skenario (empat tambahan untuk resolusi konsultan main). PR Stok 24 endpoint PASS. Lint 13 file PHP dan git diff --check PASS. Hash controller Request Payment dan PR Stok diperbarui dengan hash sebelumnya disimpan di manifest. Batch 2 tetap belum diimplementasikan. Pemeriksaan ini tidak menyelesaikan Fase 1 (tetap 10/55). Tidak ada database bisnis yang ditulis atau browser test.

## Pemulihan main

2026-10-10T23:36:46+07:00: 9 suite PASS; Request Payment 94 skenario, PR Stok 24 endpoint. Lint 13 file PHP dan diff check PASS. SHA kedua controller diperbarui; SHA lama dipertahankan. Batch 2 belum diimplementasikan, Fase 1 tetap 10/55. Tidak ada database bisnis yang ditulis atau browser test.

## Fase 1 / batch 2 selesai

2026-10-11T00:12:19+07:00: 10 endpoint batch 2 terverifikasi; total Fase 1 20/55. PASS batch 2 242 skenario, batch 1 94 skenario, seluruh 10 suite, lint, diff check, mutation test dan pemeriksaan drift per fungsi. Menu lokal dibaca tanpa perubahan; schema accounting lokal belum tersedia. Tidak ada migration, DB bisnis ditulis, commit, atau browser test. Catatan pemulihan main di atas tetap historis. Hash terbaru dan batch berikutnya tersimpan dalam manifest.
