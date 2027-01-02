# Kasbon Expense Report mengikuti pembuat PR: selesai (23 Desember 2026)

- **Status**: selesai, di-push ke `development` dan `upgrade/php-8.5`, belum di-deploy. Tidak ada fase tersisa.
- **File**: `expense/controllers/Expense.php`, `expense/tests/Kasbon_selection_test.php`, `expense/tests/Batch2_audit_test.php` (mock `user_id`).
- **Keputusan**: pemilik = pembuat PR (permintaan user); PR/`tipe_pr` tidak dikenali disembunyikan dari user biasa.
- **Validasi**: `Kasbon_selection_test` 97 PASS; `php -l` PASS; `SELECT` read-only `.107`: 214 kasbon di modal semuanya punya pemilik. Tidak diuji lewat web.
- **Masalah lama (gagal sama di `HEAD`)**: `Company_flow`, `Query_state`, `Subtabs_expense`, `Upload_permission_failure`, `Upload_requests`, `Visibility`. Test MySQL/repair tidak dijalankan.
- **Terbuka**: daftar expense report masih per pembuat report; report buatan `finance` tidak terlihat oleh pembuat PR.

---

# Expense PPN & PPh (ER-R-01..10) — 17 Desember 2026

- **Status**: kode selesai lokal; migration 009 sudah dijalankan di dev 206.84.97.106 (production belum); belum dites di browser; belum di-commit. Rencana: bagian akhir `docs/implementation-plan.md`.
- **Selesai**: library pajak + tes, save/approve/preview/posting, footer `form_report` & `form`, cetakan, kolom No. Kasbon, nominal & rincian Request Payment, journal Payment.
- **Belum**: uji browser, kunci field PPN/PPh di UI Payment (server sudah menolak), COA beban PPh ditanggung (`Expense_tax::COA_BEBAN_PPH`).
- **File**: `expense/{libraries/Expense_tax.php,views/tax_rows.php,views/{form,form_report,index,expense_print}.php,controllers/Expense.php,migrations/009_*,tests/Expense_tax_test.php}`, `request_payment/{controllers,models}`, `pembayaran_material/models/Pembayaran_material_model.php`.
- **Keputusan**: `tr_expense.jumlah` tetap DPP (data lama tidak berubah); PPh satu jenis per laporan (ER-R-10); petty cash & consultant di luar cakupan; Payment Expense Langsung mendebit 9999-99-99 hanya bila jurnal Expense Report sudah ada.
- **Validasi**: `Expense_tax_test` PASS; Batch2 payment PASS; 7 tes expense gagal dengan pesan identik di `HEAD`; tes MySQL tidak bisa jalan (server lokal mati).
- **Langkah berikutnya**: uji alur di browser; jalankan 009 di server lain sebelum deploy.

---

# Urutan bawaan daftar Monitoring Piutang (15 Desember 2026)

- **Status**: kode + tes selesai, dipublikasikan ke `development` dan `upgrade/php-8.5`; deploy belum. Tidak ada perubahan database.
- **Keputusan**: daftar (tabel dan export Excel) diurutkan tanggal invoice terlama, lalu STM, Sustain, PT lain, lalu nomor urut No Invoice (`Piutang_aging::sort_invoice`). Menggantikan urutan umur terlama.
- **Validasi**: 5 tes PHP `monitoring_piutang/tests` lulus; tidak diuji di browser.

---

# Nomor BBK mengikuti bulan tanggal bayar (15 Desember 2026)

- **Keputusan user**: bulan/tahun BBK = `tgl_bayar`; urutan dalam bulan = urutan diproses. Menggantikan aturan "bulan = waktu proses".
- **Status**: kode + tes selesai, dipublikasikan ke `development` dan `upgrade/php-8.5` atas permintaan user; deploy belum.
- **Data (atas izin user)**: 17 baris `tr_bbk_voucher` di `db_sendigs_ss` dinomori ulang. Backup: tabel `bak_tr_bbk_voucher_renumber_20261215`. Rollback (tanpa pembayaran berjalan, hanya bila belum ada nomor baru): `START TRANSACTION; DELETE FROM tr_bbk_voucher; INSERT INTO tr_bbk_voucher SELECT * FROM bak_tr_bbk_voucher_renumber_20261215; COMMIT;`
- **Langkah berikutnya**: deploy kode; voucher bernomor lama perlu dicetak ulang. Selama kode lama terpasang, pembayaran baru masih dinomori menurut bulan proses.

---

# Audit Trail Fase 7 SELESAI (138/138) — batch 15 `metode_pembelian` approval PO, repeat PO, tracking PR (16 Desember 2026)

- **Status**: Fase 7 selesai lokal dan tervalidasi, 138/138 endpoint (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 72/72) dalam 15 batch; belum di-commit/push. Laporan penutupan: `docs/audits/phase-7-completion.md`; batch 15: `docs/audits/phase-7-metode-pembelian-batch-15.md`.
- **File diubah (batch 15)**: `metode_pembelian/controllers/Metode_pembelian.php` (8 endpoint; `renderApprovalPo`, `runModalApprovalPo`, `renderModalApprovalPo`, `renderServerSideRepeatPo`, `repeatPoQuery`, `runRepeatPoProcess`, `renderViewTrackingPr`; `validDataTablesRequest(null)` dan opsi `handled`/`access_denied` pada `auditedPage`), `metode_pembelian/models/Metode_pembelian_model.php` (daftar approval PO), tes baru `metode_pembelian/tests/Batch15_audit_test.php`, manifest, dua laporan.
- **Keputusan**: baca = View; approve/tolak PO = Manage, repeat PO = Add (terbuka untuk ditinjau); `query_data_json_repeat_po` (method publik dengan parameter URL ke SQL) kini hanya menolak 404; approval hanya PO yang menunggu pada tahapnya; repeat PO hanya dari PO induk yang valid dan hanya menyalin item hidup. Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi penutupan**: batch 15 RED (0 event) lalu GREEN 144; seluruh 17 tes Fase 7 PASS di PHP 8.5.12 dan 7.4.33; drift 138/138 OK (nama, baris, hook, SHA-256); `audit_trail` 7 suite, `alokasi`, `alokasi_kalibrasi` PASS; seluruh `*audit_test.php` lintas modul 45 PASS, 4 gagal baseline di luar Fase 7 (`request_mutasi` Batch1-3, `pengajuan_rutin` Batch1). Tidak diuji: `Integration_test` (MySQL), browser, DB live/akuntansi.
- **Terbuka (butuh keputusan)**: lihat `phase-7-completion.md`: `receive_invoice_top_save` tidak memposting baris jurnal akuntansi; `getAcccesmenu()` dan beberapa view tidak ada di repo; unggah file ROS tanpa batasan tipe; kebijakan grant `Metode_Pembelian.*`; nomor dokumen `MAX` tanpa lock; repeat PO tidak lagi menyalin item terhapus.
- **Langkah berikutnya**: Fase 8 (Purchase Order: `purchase_order`, `approval_po`, `purchase_order_payment`, `closed_po`) hanya bila diminta, dengan rencana per batch lebih dulu; commit/push atas permintaan, dipisah dari perubahan lain.

---

# Audit Trail Fase 7 batch 14 — `metode_pembelian` 10 endpoint request payment, close PO, non PO (16 Desember 2026)

- **Status**: batch 14 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 130/138 (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 64/72). Laporan: `docs/audits/phase-7-metode-pembelian-batch-14.md`.
- **File diubah**: `metode_pembelian/controllers/Metode_pembelian.php` (10 endpoint; penulis `runRequestPaymentSave`, `runSaveClosePo`, `runExpenseNonPo`; halaman `renderRequestPayment`, `renderPrintRequest`, `renderClosePo`, `renderExpenseNonPo`), `metode_pembelian/models/Metode_pembelian_model.php` (non PO: daftar, `app_non_po` dipecah menjadi halaman GET + `app_non_po_save`, `get_add_non_po`), tes baru `metode_pembelian/tests/Batch14_audit_test.php`, manifest, laporan batch 14.
- **Keputusan**: baca = View; request payment baru = Add, edit = Manage; close PO, simpan non PO (edit/approval) dan expense = Manage (terbuka untuk ditinjau); TOP `proses_inv=1` tidak bisa diajukan lagi; close PO hanya IN PARSIAL atau WAITING IN Y/Y; edit/approve non PO hanya app_status N, expense hanya Y; id item harus milik induknya; transaksi terperiksa. Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 260; Batch7-13, ros, PR Batch1-6 PASS; semua PASS juga di PHP 7.4.33; `php -l` bersih. Tidak diuji: `Integration_test` (MySQL), browser, DB live.
- **Terbuka**: nilai uang request payment dihitung browser dan dipercaya server; `GenerateAutoNumber_YM` tidak mengecek hasil tulis; view `Pembelian/approval_non_po` dan `Pembelian/app_non_po` tidak ada di repo; plus risiko batch sebelumnya.
- **Langkah berikutnya**: batch 15, penutup Fase 7 (`approval_po`, `server_side_purchase_order_approve`, `modal_approval_po`, `repeat_po`, `server_side_repeat_po`, `query_data_json_repeat_po`, `repeat_po_process`, `view_tracking_pr`) lalu `docs/audits/phase-7-completion.md`; hanya bila diminta.

---

# Audit Trail Fase 7 batch 13 — `metode_pembelian` 4 endpoint penerimaan invoice PO (16 Desember 2026)

- **Status**: batch 13 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 120/138 (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 54/72). Laporan: `docs/audits/phase-7-metode-pembelian-batch-13.md`.
- **File diubah**: `metode_pembelian/controllers/Metode_pembelian.php` (4 endpoint; penulis `runReceiveInvoice`, `runReceiveInvoiceTop`; helper `invoiceFields`, `incomingAvailable`, `invoiceJournalLines`, `postInvoiceJournal`), tes baru `metode_pembelian/tests/Batch13_audit_test.php`, manifest, laporan batch 13. Model tidak diubah.
- **Keputusan**: halaman = View; `receive_invoice_save` = Manage; `receive_invoice_top_save` = Add (terbuka untuk ditinjau); baris TOP `proses_inv=1` dan PO DELETED terkunci; id/nomor PO/incoming harus saling milik; jenis jurnal dari baris TOP; transaksi terperiksa; `id_invoice` kini diisi `insert_id()` (dulu `true`). Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 99 (controller asli, recorder asli, DB fixture); Batch7-12, ros, PR Batch1-6 PASS; semua PASS juga di PHP 7.4.33; `php -l` bersih. Tidak diuji: `Integration_test` (MySQL), browser, DB live/akuntansi.
- **Terbuka (butuh keputusan)**: `receive_invoice_top_save` tidak memposting baris jurnal DB akuntansi (hanya header `javh` jml 0; kode lama mengosongkan daftar baris) — dipertahankan; nomor JV tidak ikut rollback; tidak ada pencegahan posting ganda saat invoice disimpan ulang; data lama `id_invoice = 1`.
- **Langkah berikutnya**: batch 14 (`request_payment`, `request_payment_save`, `print_request`, `close_po`, `save_close_po`, `approval_non_po`, `server_side_app_non_po`, `app_non_po`, `get_add_non_po`, `expense_non_po`) hanya bila diminta.

---

# Audit Trail Fase 7 batch 12 — `metode_pembelian` 6 endpoint hapus PO dan TOP PO (16 Desember 2026)

- **Status**: batch 12 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 116/138 (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 50/72). Laporan: `docs/audits/phase-7-metode-pembelian-batch-12.md`.
- **Perubahan rencana**: batch 12 dipecah; empat endpoint penerimaan invoice pindah ke batch 13 (penulis besar yang memposting jurnal). Sisa: batch 13 = invoice (4), 14 = request payment/close PO/non-PO (10), 15 = approval PO/repeat PO (8, penutup fase). Manifest dan `implementation-plan.md` diperbarui.
- **File diubah**: `metode_pembelian/controllers/Metode_pembelian.php` (6 endpoint; penulis `runDeleteSebagianPoRepeat`), `metode_pembelian/models/Metode_pembelian_model.php` (tiga penghapus disatukan di `_delete_po_items($mode)`; `po_top`, `save_po_top` ditulis ulang; helper `_ids_list`, `_po_unapproved`), tes baru `metode_pembelian/tests/Batch12_audit_test.php`, manifest, laporan batch 12.
- **Keputusan**: penghapusan = Delete, simpan TOP = Manage (terbuka untuk ditinjau); hanya PO WAITING IN belum disetujui (N/N) dan item hidup milik PO itu; save_po_top hanya mengganti TOP yang belum ditagih dan menolak PO DELETED; transaksi terperiksa. Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 155; Batch7-11, ros, PR Batch1-6 PASS; semua PASS juga di PHP 7.4.33; `php -l` bersih. Tidak diuji: `Integration_test` (MySQL), browser, DB live.
- **Terbuka**: view `Pembelian/form_top` tidak ada di repo; nomor PR/RFQ `MAX` tanpa lock; qty_po RFQ tidak dikembalikan saat PO dihapus (perilaku lama); plus risiko batch sebelumnya.
- **Langkah berikutnya**: batch 13 (`invoice_receive`, `receive_invoice_save`, `invoice_receive_top`, `receive_invoice_top_save`) hanya bila diminta.

---

# Audit Trail Fase 7 batch 11 — `metode_pembelian` 10 endpoint PO: modal, cetak, buat PO, edit qty/TOP (16 Desember 2026)

- **Status**: batch 11 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 110/138 (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 44/72). Laporan: `docs/audits/phase-7-metode-pembelian-batch-11.md`.
- **File diubah**: `metode_pembelian/controllers/Metode_pembelian.php` (10 endpoint; penulis `runModalEditPo`, `runEditPoQty`; helper `renderPrintPo`, `poEditState`, `ownPoDetails`, `cleanDecimal`, `validDate`, `textField`), `metode_pembelian/models/Metode_pembelian_model.php` (`modal_po` dipecah menjadi modal GET + `modal_po_save`; daftar RFQ untuk PO, `get_add`, `get_kurs` diamankan), tes baru `metode_pembelian/tests/Batch11_audit_test.php`, manifest, laporan batch 11.
- **Keputusan**: baca/cetak = View; buat PO = Add; edit PO dan edit qty = Manage (terbuka untuk ditinjau); `edit_po_qty` hanya PO WAITING IN N/N, `modal_edit_purchase_order` N/N atau Y/Y, buat PO hanya baris RFQ SETUJU bersisa qty dari satu supplier; id item harus milik PO/RFQ itu; kegagalan JSON `modal_po` kini `status: 0`. Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event, sebelum edit diterapkan) lalu GREEN 254; Batch7-10, ros, PR Batch1-6 PASS; semua PASS juga di PHP 7.4.33; `php -l` bersih. Tidak diuji: `Integration_test` (MySQL), browser, DB live, cetak PDF.
- **Terbuka**: view `Print/print_po_*` dan `Pembelian/modal_po` tidak ada di repo; nomor PO `MAX` tanpa lock; qty PO belum dibatasi terhadap sisa RFQ; plus risiko batch sebelumnya (`getAcccesmenu()`, unggah ROS, grant `Metode_Pembelian.*`).
- **Langkah berikutnya**: batch 12 (`delete_sebagian_po`, `delete_sebagian_po_new`, `delete_sebagian_po_new_repeat`, `delete_semua_po`, `po_top`, `save_po_top`, `invoice_receive`, `receive_invoice_save`, `invoice_receive_top`, `receive_invoice_top_save`; dipecah 12a/12b bila terlalu besar) hanya bila diminta.

---

# Audit Trail Fase 7 batch 10 — `metode_pembelian` 10 endpoint pemilihan supplier, approval RFQ, daftar PO (15 Desember 2026)

- **Status**: batch 10 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 100/138 (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 34/72). Laporan: `docs/audits/phase-7-metode-pembelian-batch-10.md`. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.
- **File diubah**: `metode_pembelian/controllers/Metode_pembelian.php` (10 endpoint; `auditedPage` mendapat cabang `access_denied`; penulis `runModalPemilihan`, `runModalApprove`; helper `selectedIds`, `checkRfqSelection`, `renderRfqModal`, `renderApproval`), `metode_pembelian/models/Metode_pembelian_model.php` (approval/PO: bind/escape, whitelist `ORDER BY`, cast `LIMIT`; modal detail dan `print_hasil_pemilihan` divalidasi), tes baru `metode_pembelian/tests/Batch10_audit_test.php`, manifest, laporan batch 10.
- **Keputusan**: baca = View; `modal_pemilihan` dan `modal_approve` POST = Manage (terbuka untuk ditinjau); pemilihan hanya RFQ AJU/Y, approve hanya APV/Y, dan hanya baris milik RFQ itu; kegagalan JSON kini `status: 0` (dulu `2` yang tidak ditangani JS); akses menu ditolak dicatat `denied` lalu dialihkan ke dashboard. Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 202; Batch7/8/9, ros, PR Batch1-6 PASS; semua tes batch Fase 7 PASS juga di PHP 7.4.33; `php -l` (8.5 dan 7.4) bersih; manifest 100/138. Fondasi recorder tidak berubah, jadi suite audit_trail/alokasi tidak diulang. Tidak diuji: `Integration_test` (MySQL), browser, DB live, cetak PDF.
- **Terbuka**: `getAcccesmenu()` dan view `Pembelian/*` serta `Print/print_pemilihan_non_material` tidak ada di repo; unggah file ROS tanpa batasan tipe; `req_payment_ros` butuh Manage; `approval` PR hanya View; kebijakan grant `Metode_Pembelian.*` untuk rilis.
- **Langkah berikutnya**: batch 11 (`metode_pembelian`: `modal_detail_purchase_order`, `modal_edit_purchase_order`, `print_po`, `print_po2xxx`, `print_po2`, `get_add`, `get_kurs`, `modal_po`, `server_side_list_rfq`, `edit_po_qty`) hanya bila diminta; commit/push atas permintaan, dipisah dari perubahan lain.

---

# Audit Trail Fase 7 batch 9 — `metode_pembelian` 10 endpoint hapus RFQ, perbandingan, pengajuan (15 Desember 2026)

- **Status**: batch 9 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 90/138 (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 24/72). Laporan: `docs/audits/phase-7-metode-pembelian-batch-9.md`. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.
- **File diubah**: `metode_pembelian/controllers/Metode_pembelian.php` (10 endpoint; `auditedModelWrite` dengan `$local`; penulis `runSaveCheckedRfq`, `runChangeSpec`, `runAddPerbandingan` bertransaksi terperiksa; `renderAddPerbandingan`), `metode_pembelian/models/Metode_pembelian_model.php` (perbandingan/pengajuan: bind/escape, whitelist `ORDER BY`, cast `LIMIT`; `hapus_rfq`, `pengajuan_rfq`, `modal_detail_perbandingan_new` ditulis ulang), tes baru `metode_pembelian/tests/Batch9_audit_test.php`, manifest, laporan batch 9.
- **Keputusan**: baca = View; `save_checked_rfq` = Add; `changeSpec`, `add_perbandingan` POST, `pengajuan_rfq` = Manage; `hapus_rfq` = Delete (terbuka untuk ditinjau); `hapus_rfq` hanya RFQ OPN/N, `pengajuan_rfq` hanya PRS/Y, `add_perbandingan` hanya OPN/N atau PRS/Y dan hanya id milik RFQ itu; request DataTables dan kategori divalidasi. Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 191; Batch7/8, ros, PR Batch1-6 PASS; semua tes batch Fase 7 PASS juga di PHP 7.4.33; `audit_trail` 7 suite, `alokasi` Batch1 80, kalibrasi Batch3 37, Penampung_audit 44 PASS; `php -l` (8.5 dan 7.4) bersih; drift 72 method cocok. Tidak diuji: `Integration_test` (MySQL), browser, DB live.
- **Terbuka**: `getAcccesmenu()` tidak ditemukan di repo (halaman/daftar perbandingan dan pengajuan fatal bila tidak ada di server); unggah file ROS tanpa batasan tipe; `req_payment_ros` butuh Manage; `approval` PR hanya View; kebijakan grant `Metode_Pembelian.*` untuk rilis.
- **Langkah berikutnya**: batch 10 (`metode_pembelian`: `modal_detail_pengajuan`, `modal_pemilihan`, `modal_hasil_pengajuan`, `print_hasil_pemilihan`, `approval`, `server_side_approval`, `modal_detail_approve`, `modal_approve`, `purchase_order`, `server_side_purchase_order`) hanya bila diminta; commit/push atas permintaan, dipisah dari perubahan lain.

---

# Audit Trail Fase 7 batch 8 — `metode_pembelian` 10 endpoint RFQ (15 Desember 2026)

- **Status**: batch 8 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 80/138 (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 14/72). Laporan: `docs/audits/phase-7-metode-pembelian-batch-8.md`. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.
- **File diubah**: `metode_pembelian/controllers/Metode_pembelian.php` (10 endpoint via `auditedPage`/`auditedModelWrite`; `validDataTablesRequest` bersama), `metode_pembelian/models/Metode_pembelian_model.php` (RFQ: bind/escape, whitelist `ORDER BY`, cast `LIMIT`, penulis bertransaksi terperiksa dan mengembalikan ringkasan hasil, `include_once` cetak), tes baru `metode_pembelian/tests/Batch8_audit_test.php`, manifest, laporan batch 8.
- **Keputusan**: baca = View; `save_rfq` = Add; `update_rfq`, `cancel_sebagian_rfq`, simpan `modal_edit_rfq_print` = Manage (terbuka untuk ditinjau); `update_rfq` hanya untuk RFQ `OPN`/belum diproses dan memeriksa supplier/PR sebelum menghapus data lama; `save_rfq` mengecek commit sebelum tracking; kategori DataTables hanya dari dropdown; nomor RFQ/PR dari URL harus berpola kode. Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 187 (termasuk tes model asli); Batch7 53, ros Batch6/7, PR Batch1-6 PASS; semua tes batch Fase 7 PASS juga di PHP 7.4.33; `audit_trail` 7 suite, `alokasi` Batch1 80, kalibrasi Batch3 37, Penampung_audit 44 PASS; `php -l` (8.5 dan 7.4) bersih; drift 72 method cocok. Tidak diuji: jalur `exit` non-AJAX `save_rfq`, `Integration_test` (MySQL), browser, DB live, cetak PDF.
- **Terbuka**: `getAcccesmenu()` dan `application/views/Print/print_rfq_ast_rtn.php` tidak ditemukan di repo (daftar/halaman/cetak RFQ fatal bila memang tidak ada di server); unggah file ROS tanpa batasan tipe; `req_payment_ros` butuh Manage; `approval` PR hanya View; kebijakan grant `Metode_Pembelian.Add/Manage/Delete` untuk rilis.
- **Langkah berikutnya**: batch 9 (`metode_pembelian`: `hapus_rfq`, `save_checked_rfq`, `changeSpec`, `perbandingan`, `server_side_perbandingan`, `add_perbandingan`, `modal_detail_perbandingan`, `pengajuan_rfq`, `pengajuan`, `server_side_pengajuan`) hanya bila diminta; commit/push atas permintaan, dipisah dari perubahan lain.

---

# Audit Trail Fase 7 batch 7 — `ros` selesai 14/14 + `metode_pembelian` 4 endpoint baca (15 Desember 2026)

- **Status**: batch 7 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 70/138 (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 4/72). Laporan: `docs/audits/phase-7-ros-metode-batch-7.md`. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.
- **File diubah**: `ros/controllers/Ros.php` (`get_po_by_supplier` baca; lima endpoint tulis via `auditedWrite` + `run*`; `auditRestrict` menerima daftar izin), `metode_pembelian/controllers/Metode_pembelian.php` (`pr`, `server_side_progress_pr`, `modal_detail_pr`, `rfq` via helper audit), `metode_pembelian/models/Metode_pembelian_model.php` (`query_data_json_progress_pr_new` whitelist/cast, escape sel, return jumlah baris), tes baru `ros/tests/Batch7_audit_test.php` dan `metode_pembelian/tests/Batch7_audit_test.php`, manifest (pembagian batch 7-14 `metode_pembelian` diselaraskan), laporan batch 7.
- **Keputusan**: izin ROS: biaya PIB = Add atau Manage, `save_ros` baru = Add dan ubah = Manage, `del_ros` = Delete, `req_payment_ros` = Manage (jalur uang; terbuka untuk ditinjau); status draf (`sts = '0'`) kini ditegakkan di server untuk ubah/hapus/ajukan pembayaran (mencegah pengeluaran ganda); `req_payment_ros` tanpa `print_r`/`exit` (rollback bersih); `save_ros` memvalidasi masukan dan supplier sebelum transaksi; unggah file `allowed_types '*'` tidak diubah (risiko tinggi, keputusan bisnis); `metode_pembelian` `server_side_progress_pr` memvalidasi request DataTables dan kategori, model tidak lagi menyambung `order`/`dir`/`start`/`length` mentah. Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 103 (ros) dan 53 (metode_pembelian, termasuk tes model asli); Batch1-6 PR dan ros Batch6 PASS; semua tes batch Fase 7 PASS juga di PHP 7.4.33; `audit_trail` 7 suite, `alokasi` Batch1 80, kalibrasi Batch3 37, Penampung_audit 44 PASS; `php -l` (8.5 dan 7.4) bersih; drift 52/14/72 method cocok. Tidak diuji: `Integration_test` (MySQL), browser, DB live, unggah file, pembuatan pengeluaran end-to-end.
- **Terbuka**: unggah file ROS tanpa batasan tipe (`.php` bisa diunggah ke `uploads/ros`); `req_payment_ros` butuh Manage (periksa grup finance); `getAcccesmenu` (helper menu lama di `index_rfq` dan banyak method model) tidak ditemukan di `application/` atau `system/`; `approval` PR hanya View; kebijakan grant `Metode_Pembelian.Add/Manage/Delete` sebelum batch 8.
- **Langkah berikutnya**: batch 8 (`metode_pembelian` RFQ: `server_side_rfq`, `add_rfq`, `server_side_list_pr`, `save_rfq`, `modal_detail_rfq`, `modal_edit_rfq`, `modal_edit_rfq_print`, `update_rfq`, `cancel_sebagian_rfq`, `print_rfq`) hanya bila diminta; commit/push atas permintaan, dipisah dari perubahan lain.

---

# Audit Trail Fase 7 batch 6 — `purchase_request` selesai 52/52 + `ros` 8 endpoint baca (15 Desember 2026)

- **Status**: batch 6 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 60/138 (`purchase_request` 52/52, `ros` 8/14, `metode_pembelian` 0/72). Laporan: `docs/audits/phase-7-ros-batch-6.md`. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.
- **File diubah**: `purchase_request/controllers/Purchase_request.php` (`saveEditInventorylama`, `saveEditInventoryOld` via `auditedWrite`), `ros/controllers/Ros.php` (8 endpoint via helper audit + `auditedPage` + `render*`), `ros/models/Ros_model.php` (whitelist `ORDER BY`, cast `LIMIT`, escape sel, return jumlah baris), tes baru `purchase_request/tests/Batch6_audit_test.php` dan `ros/tests/Batch6_audit_test.php`, manifest (pembagian batch `ros` diselaraskan), laporan batch 6.
- **Keputusan**: dua endpoint PR hanya dibungkus (selalu fatal: `Pr_model::generate_id` tidak ada); `data_side_ros`, `get_no_po_detail`, `hitung_custom_pib`, `refresh_list_pib` diberi `ROS.View` (sebelumnya tanpa izin; `edit`/`view` tetap Manage); request DataTables divalidasi dan model tidak lagi menyambung `order`/`dir`/`start`/`length` mentah ke SQL; kolom 0 dan kolom tak terpetakan tidak lagi SQL error; header ROS kosong = 404; `kurs_pib` harus angka; keluaran di-escape. Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 8 (PR) dan 78 (ros, termasuk tes `Ros_model` asli); Batch1-5 PR PASS; seluruh tes batch Fase 7 PASS juga di PHP 7.4.33; `audit_trail` 7 suite, `alokasi` Batch1 80, kalibrasi Batch3 37, Penampung_audit 44 PASS; `php -l` (8.5 dan 7.4), `git diff --check` bersih; drift `purchase_request` 52 dan `ros` 14 cocok. Tidak diuji: `Integration_test` (MySQL), browser, DB live.
- **Terbuka**: urutan DataTables ROS (kolom 0 kini `created_date`) belum dilihat di browser; `edit`/`view` ROS butuh Manage (lama); sembilan endpoint `purchase_request` rusak sejak awal dan 17 endpoint tanpa pemanggil jadi kandidat hapus; keputusan `approval` View vs Manage masih terbuka.
- **Langkah berikutnya**: batch 7 (`ros` tulis: `get_po_by_supplier`, `add_custom_pembiayaan`, `del_custom_pib`, `save_ros`, `del_ros`, `req_payment_ros`; + `metode_pembelian`: `pr`, `server_side_progress_pr`, `modal_detail_pr`, `rfq`) hanya bila diminta; kebijakan grant izin ROS/Metode_Pembelian dikonfirmasi sebelum batch 7 dan 8; commit/push atas permintaan, dipisah dari perubahan lain.

---

# Audit Trail Fase 7 batch 5 — `purchase_request` 10 endpoint tulis (15 Desember 2026)

- **Status**: batch 5 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 50/138 (`purchase_request` 50/52). Laporan: `docs/audits/phase-7-purchase-request-batch-5.md`. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.
- **File diubah**: `purchase_request/controllers/Purchase_request.php` (10 endpoint tulis via `auditedWrite` + `run*`; helper `writeResult`, `finishWrite`, `singleRecordWrite`, `resolveKurs`, validator), tes baru `purchase_request/tests/Batch5_audit_test.php`, manifest, laporan batch 5.
- **Keputusan**: kontrak JSON lama dipertahankan; izin `approval` = View (sementara, agar alur approval tidak terkunci; ketatkan ke Manage setelah grant dipastikan), `Approved`/`delDetail`/`deletePenawaran` tetap Delete, penulis lain Add; input divalidasi sebelum transaksi; ubah/hapus butuh record ada (`not_found`, dulu dilaporkan sukses); kunci array tanpa kutip di `SaveNew`/`SaveEdit` diperbaiki (Error di PHP 8); kurs salah ketik `$noinal` dan pembagian nol dibetulkan; `SaveEdit` menolak material tidak dikenal sebelum menghapus detail lama; `SaveNew` tetap memakai `ms_inventory_category3` (perilaku lama); `saveEditInventory` hanya dibungkus (selalu fatal: `Pr_model::generate_id` tidak ada). Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 142 skenario; Batch1-4 PASS; semua lima tes batch juga PASS di PHP 7.4.33; `audit_trail` 7 suite, `alokasi` Batch1 80, kalibrasi Batch3 37, Penampung_audit 44 PASS; `php -l` (8.5 dan 7.4), `git diff --check` (satu peringatan lama di string HTML `AddMaterial`); drift 52 method cocok. Tidak diuji: `Integration_test` (MySQL), browser, DB live.
- **Terbuka**: `approval` hanya View; `generate_code` tanpa kunci (nomor ganda bila simpan bersamaan); `SaveNew` bisa menyimpan `nama_material` kosong (lookup ke tabel lama); tujuh endpoint tanpa pemanggil (kandidat hapus); `saveEditInventorylama`/`saveEditInventoryOld` pola sama dengan `saveEditInventory`.
- **Langkah berikutnya**: batch 6 (`saveEditInventorylama`, `saveEditInventoryOld` + 8 endpoint `ros` baca: `index`, `add`, `edit`, `view`, `data_side_ros`, `get_no_po_detail`, `hitung_custom_pib`, `refresh_list_pib`) hanya bila diminta; kebijakan grant migrasi `ros` dikonfirmasi sebelum batch 7; commit/push atas permintaan, dipisah dari perubahan lain.

---

# Audit Trail Fase 7 batch 4 — `purchase_request` 8 lookup inventori + 2 endpoint tulis (15 Desember 2026)

- **Status**: batch 4 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 40/138 (`purchase_request` 40/52). Laporan: `docs/audits/phase-7-purchase-request-batch-4.md`. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.
- **File diubah**: `purchase_request/controllers/Purchase_request.php` (8 lookup via `auditedPage`; `update_dtpr`/`request_approval` via `auditedWrite` baru + `run*`), `purchase_request/models/Pr_model.php` (`level_2`, `level_3`, `compotition`, `bentuk` di-bind), tes baru `purchase_request/tests/Batch4_audit_test.php`, manifest, laporan batch 4.
- **Keputusan**: lookup butuh `List_Outstanding_PR.View`; `request_approval` Add, `update_dtpr` Manage; keduanya transaksi terperiksa dan rollback; `request_approval` kini `status 0` untuk PR yang tidak ada (dulu selalu 1); `update_dtpr` melewati baris tanpa kategori (dulu menimpa `kode_barang` kosong di PHP 7 atau berhenti di tengah di PHP 8); `get_inven2/3` tanpa teks `set_select` mentah; `get_dimensi_old` memakai `$ensi`. `get_compotition_old`/`get_dimensi_old` gagal sejak awal (`Pr_model` tanpa `*_edit`), dicatat saja. Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 103 skenario (termasuk 4 tes `Pr_model` asli); Batch1 58, Batch2 68, Batch3 98, `audit_trail` 7 suite, `alokasi` Batch1 80, kalibrasi Batch3 37, Penampung_audit 44 PASS; `php -l`, `git diff --check` bersih; drift 52 method cocok. Tidak diuji: `Integration_test` (MySQL), browser, DB live.
- **Terbuka**: kesepuluh endpoint tanpa pemanggil di view (kandidat hapus, `update_dtpr` sebaiknya dipindah ke CLI); `viewBentuk`, `get_compotition_old`, `get_dimensi_old` rusak sejak awal; `Pr_model` dipakai juga oleh `incoming` dan `purchase_order`; 12 endpoint `purchase_request` sisa.
- **Langkah berikutnya**: batch 5 (`approval`, `delDetail`, `Approved`, `saveNewPenawaran`, `SaveNew`, `SaveEdit`, `SaveEditHeader`, `saveEditPenawaran`, `deletePenawaran`, `saveEditInventory`; semuanya tulis) hanya bila diminta; keputusan izin `approval`/`Approved` dan kebijakan grant migrasi dikonfirmasi sebelum batch 5; commit/push atas permintaan, dipisah dari perubahan lain.

---

# Audit Trail Fase 7 batch 3 — `purchase_request` 10 lookup AJAX (15 Desember 2026)

- **Status**: batch 3 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 30/138 (`purchase_request` 30/52). Laporan: `docs/audits/phase-7-purchase-request-batch-3.md`. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.
- **File diubah**: `purchase_request/controllers/Purchase_request.php` (10 lookup jadi wrapper `auditedPage` ajax + `render*`; helper `paramDigits/paramKey/paramNumber/esc`), tes baru `purchase_request/tests/Batch3_audit_test.php`, manifest, laporan batch 3.
- **Keputusan**: semua 10 endpoint butuh `List_Outstanding_PR.View` (sebelumnya tanpa izin); input tidak valid 400 dan data tidak ada 404 tanpa body; tujuh endpoint SQL di-bind, keluaran di-escape; `carimsprofit` kehilangan dua baris mati `$aaa = huhu/hihi` (Error di PHP 8); angka kosong = 0 pada `HitungTwight`/`hitung_komisi` (perilaku PHP 7). Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 98 skenario; Batch1 58, Batch2 68, `audit_trail` 7 suite, `alokasi` Batch1 80, kalibrasi Batch3 37, Penampung_audit 44 PASS; `php -l`, `git diff --check` bersih; drift 52 method cocok. Tidak diuji: `Integration_test` (MySQL), browser, DB live.
- **Terbuka**: tujuh endpoint tanpa pemanggil (kandidat hapus, task terpisah); pengguna `approval_po`/`approval_non_po`/`purchase_order`/`incoming` butuh `List_Outstanding_PR.View`; 22 endpoint `purchase_request` sisa; `viewBentuk` perlu keputusan terpisah.
- **Langkah berikutnya**: batch 4 (`cari_inven1`, `get_inven2`, `get_inven3`, `get_compotition_new`, `get_dimensi`, `get_compotition_old`, `get_dimensi_old`, `get_compotition`, `update_dtpr`, `request_approval`; dua terakhir menulis) hanya bila diminta; commit/push atas permintaan, dipisah dari perubahan lain.

---

# Audit Trail Fase 7 batch 2 — `purchase_request` 10 endpoint cetak/penawaran/lookup (15 Desember 2026)

- **Status**: batch 2 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 20/138 (`purchase_request` 20/52). Laporan: `docs/audits/phase-7-purchase-request-batch-2.md`. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.
- **File diubah**: `purchase_request/controllers/Purchase_request.php` (10 endpoint wrapper `auditedPage` + `render*`; `auditedPage` diberi opsi izin/ajax dan penutupan buffer), tes baru `purchase_request/tests/Batch2_audit_test.php`, manifest, laporan batch 2.
- **Keputusan**: `PrintH2` dan tiga lookup AJAX (`AddMaterial`, `CariBentuk`, `CariIdBentuk`) diberi `List_Outstanding_PR.View`; input lookup divalidasi (400/404 tanpa body agar tidak ter-append ke tabel), `idmaterial`/`id` PrintH2 di-bind, keluaran HTML di-escape; header kosong pada cetak = 404; `viewBentuk` rusak sejak awal (`Bentuk_model` tidak ada) dan hanya dicatat gagal. Tidak ada nama izin baru → tidak ada migrasi.
- **Validasi**: RED (0 event) lalu GREEN 68 skenario; Batch1 58, `audit_trail` 7 suite, `alokasi` Batch1 80, kalibrasi Batch3 37, Penampung_audit 44 PASS; `php -l`, `git diff --check` bersih; drift 52 method cocok. Tidak diuji: `Integration_test` (MySQL), browser, DB live, PDF nyata.
- **Terbuka**: halaman `approval_po`/`approval_non_po`/`purchase_order`/`incoming` memanggil `AddMaterial`/`Cari*` sehingga penggunanya kini butuh `List_Outstanding_PR.View` (periksa grup sebelum rilis); 32 endpoint `purchase_request` sisa; `viewBentuk` perlu keputusan terpisah.
- **Langkah berikutnya**: batch 3 (`CariSupplier`, `getemail`, `HitungTwight`, `getsales`, `getpic`, `cari_thickness`, `cari_density`, `hitung_komisi`, `CariKodeproduk`, `carimsprofit`) hanya bila diminta; commit/push atas permintaan, dipisah dari perubahan lain.

---

# Audit Trail Fase 7 batch 1 — `purchase_request` 10 endpoint halaman baca (15 Desember 2026)

- **Status**: batch 1 selesai lokal dan tervalidasi; belum di-commit/push. Kumulatif Fase 7: 10/138 (`purchase_request` 10/52). Laporan: `docs/audits/phase-7-purchase-request-batch-1.md`. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md` (14 batch; ringkasan di `docs/implementation-plan.md`).
- **File diubah**: `application/modules/purchase_request/controllers/Purchase_request.php` (10 endpoint jadi wrapper `auditedPage` + `render*` privat), tes baru `purchase_request/tests/Batch1_audit_test.php`, manifest (pembagian batch `purchase_request` diselaraskan ke rencana, hash/baris diperbarui), laporan batch 1.
- **Keputusan**: `View_depart` diberi `List_Outstanding_PR.View` (sebelumnya tanpa izin); ID pada `edit/View/view_asset/View_depart` di-bind; `View`/`view_asset` 404 untuk PR tidak ada. Tidak ada nama izin baru → tidak ada migrasi di batch 1. Perhitungan endpoint memakai `function` tanpa modifier juga (24 di `purchase_request`, 3 di `metode_pembelian`).
- **Validasi**: RED (0 event) lalu GREEN 58 skenario; regresi `audit_trail` 7 suite, `alokasi` Batch1 80, kalibrasi Batch3 37, Penampung_audit 44 PASS; `php -l`, `git diff --check` bersih; drift 52 method cocok. Tidak diuji: `Integration_test` (MySQL), browser, DB live.
- **Terbuka**: 42 endpoint `purchase_request` sisa (24 lookup tanpa izin); migrasi izin hanya bila ada nama izin baru; keputusan kebijakan grant (inherit pemegang View) dikonfirmasi sebelum migrasi pertama.
- **Langkah berikutnya**: batch 2 (`PrintHeader1`, `PrintHeader`, `PrintH2`, `viewPenawaran`, `viewBentuk`, `addPenawaran`, `index_approval`, `AddMaterial`, `CariBentuk`, `CariIdBentuk`) hanya bila diminta; commit/push Fase 6-7 atas permintaan, dipisah dari perubahan lain.

---

# Audit Trail Fase 6 SELESAI — batch 4 `alokasi_transaksi_bank` 2 + `alokasi_pembayaran` 2, 32/32 (15 Desember 2026)

- **Status**: Fase 6 selesai lokal dan tervalidasi 32/32; belum di-commit/push. Laporan: `docs/audits/phase-6-alokasi-batch-4.md`, penutupan `docs/audits/phase-6-completion.md`. Manifest: `phase_6_completion_verification`, `next_phase` 7 (`purchase_request`).
- **File diubah**: `alokasi_transaksi_bank/controllers/Alokasi_transaksi_bank.php`, `alokasi_pembayaran/controllers/Alokasi_pembayaran.php` (pola penampung Batch 3), `alokasi/tests/Penampung_audit_test.php` (kini empat modul), manifest, laporan batch 4, penutupan Fase 6.
- **Validasi**: RED (0 event pada `alokasi_transaksi_bank.index`) lalu GREEN 44 skenario (empat modul); drift 32/32 (method publik, baris, `beginAudit`, SHA-256) cocok; seluruh suite Fase 6 PASS; Fase 4 Batch1 (41/66/21/169) PASS; seluruh `*audit_test.php` lintas modul 33/37 PASS.
- **Terbuka**: 4 tes gagal di luar Fase 6 (`request_mutasi` Batch1-3: deprecation PHP 8.5 `MutasiModel::$db` di fixture; `pengajuan_rutin` Batch1: skenario lock "sudah diajukan") — dicatat, tidak diubah; migrasi 006 belum dijalankan; parser kalibrasi tanpa validasi per baris; tes yang butuh MySQL, browser, dan DB live tidak diperiksa.
- **Langkah berikutnya**: Fase 7 (Purchasing Request dan RFQ) hanya bila diminta; commit/push Fase 6 atas permintaan, dipisah dari perubahan lokal lain.

---

# Audit Trail Fase 6 batch 3 — `alokasi_kalibrasi` 4 + penampung kasbon/mutasi 4 (15 Desember 2026)

- **Status**: batch 3 selesai lokal dan tervalidasi; belum di-commit/push (Batch 1-2 juga belum). Kumulatif Fase 6: 28/32 (`alokasi` 17/17, `alokasi_kalibrasi` 7/7, `alokasi_pengembalian_kasbon` 2/2, `alokasi_mutasi` 2/2). Laporan: `docs/audits/phase-6-alokasi-batch-3.md`. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.
- **File diubah**: `alokasi_kalibrasi/controllers/Alokasi_kalibrasi.php` (4 endpoint), `alokasi_kalibrasi/models/Alokasi_kalibrasi_model.php` (`get_alokasi` mengembalikan jumlah baris), `alokasi_pengembalian_kasbon/controllers/*.php` dan `alokasi_mutasi/controllers/*.php` (audit index + get_alokasi), tes baru `alokasi_kalibrasi/tests/Batch3_audit_test.php` dan `alokasi/tests/Penampung_audit_test.php` (data-driven, empat modul), fixture `alokasi/tests/Penampung_test.php` diberi `has_permission()`, manifest, laporan batch 3.
- **Keputusan**: kalibrasi meniru perilaku `alokasi` Batch 1 (validasi `id`, `save_alokasi` butuh `Alokasi.Add` + transaksi/commit terperiksa + header hanya setelah commit, `get_jenis_bank` bank hilang = `not_found`); penampung hanya baca dengan izin View yang sudah ada (migrasi 005), audit `index` dicatat sebelum `show_error`, HTTP 400/500 dipertahankan; helper audit disalin per controller, recorder/logger bersama tidak berubah.
- **Validasi**: RED (0 event) lalu GREEN 37 (kalibrasi) dan 22 (penampung, 2 modul); regresi alokasi Batch1 80/Batch2 98/Parser/Manual_insert/View_contract/Penampung 97/JS, kalibrasi Batch2 20, audit_trail 7 suite, penerimaan_uang 36/62, penerimaan_pph_23 17/30 PASS; `php -l` dan `git diff --check` bersih. Tidak diuji: tes yang butuh MySQL (`Integration_test`, `Penampung_menu_test`, `Unlocated_process_test`), browser, DB live.
- **Terbuka**: migrasi 006 belum dijalankan (non-admin tanpa `Alokasi.Add` ditolak di `save_alokasi` kalibrasi); parser kalibrasi tanpa validasi per baris; 4 endpoint sisa (transaksi_bank, pembayaran) belum diinstrumentasi.
- **Langkah berikutnya**: batch 4 (`alokasi_transaksi_bank`, `alokasi_pembayaran`) + `phase-6-completion.md`; commit/push atas permintaan tanpa membawa perubahan lokal lain.

---

# Audit Trail Fase 6 batch 2 — `alokasi` 7 + `alokasi_kalibrasi` 3 (13 Desember 2026)

- **Status**: batch 2 selesai lokal dan tervalidasi; belum di-commit/push (Batch 1 juga belum). Kumulatif Fase 6: 20/32. Laporan: `docs/audits/phase-6-alokasi-batch-2.md`.
- **File diubah**: `application/modules/alokasi/controllers/Alokasi.php` (7 endpoint), `models/Alokasi_model.php` (`save_split_alokasi`: `trans_begin` + commit terperiksa), `application/modules/alokasi_kalibrasi/controllers/Alokasi_kalibrasi.php` (3 endpoint), tes baru `alokasi/tests/Batch2_audit_test.php` dan `alokasi_kalibrasi/tests/Batch2_audit_test.php`, manifest `active-menu-audit-2026-10-10.json`, `audit-rollout-checkpoint.md`, laporan batch 2.
- **Keputusan** (user): review upload diberi izin per endpoint dan dibatasi ke baris `status_approval='pending'` (sebelumnya bisa mengubah/menghapus baris mana pun; 0 baris terdampak kini status 0); upload kalibrasi hanya audit + izin, parser lama tidak diganti. `Alokasi.Manage`/`Alokasi.Delete` tidak diberikan otomatis (halaman review tidak lagi dialirkan). `get_bank_sesuai_alokasi` kalibrasi memakai bind parameter; `str_getcsv` kalibrasi diberi `$escape` eksplisit (deprecated PHP 8.4+).
- **Validasi**: RED (0 event) lalu GREEN 98 (alokasi) dan 20 (kalibrasi); regresi alokasi Batch1 80/Parser/Manual_insert/View_contract/Penampung 97/JS, audit_trail 7 suite, penerimaan_uang 36/62, penerimaan_pph_23 17/30 PASS; `php -l`, `git diff --check` bersih. PHP 8.5.12 XAMPP. Tidak diuji: `Unlocated_process_test`/`Penampung_menu_test` (butuh MySQL), model `save_split_alokasi` dengan DB nyata, browser, DB live.
- **Terbuka**: migrasi 006 belum dijalankan (non-admin tanpa `Alokasi.Add` ditolak di upload/split/save); parser kalibrasi tanpa validasi; 12 endpoint sisa (kalibrasi 4 + penampung 8) belum diinstrumentasi.
- **Langkah berikutnya**: batch 3 hanya bila diminta; commit/push Batch 1-2 atas permintaan, tanpa membawa perubahan lokal lain.

---

# Audit Trail Fase 6 batch 1 — `alokasi` 10/32 endpoint (13 Desember 2026)

- **Status**: batch 1 selesai lokal dan tervalidasi; belum di-commit/push. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-plan-soft-hamming-of-44716cc2-76aa-4a4c-b6ab-4e508d8cbff0.md`. Laporan: `docs/audits/phase-6-alokasi-batch-1.md`.
- **Cakupan direvisi**: 22 → 32 endpoint (`alokasi` 17, `alokasi_kalibrasi` 7, empat modul penampung 2 masing-masing). Batch 2: `alokasi` 7 + `alokasi_kalibrasi` 3; batch 3: `alokasi_kalibrasi` 4 + `alokasi_pengembalian_kasbon`, `alokasi_mutasi`; batch 4: `alokasi_transaksi_bank`, `alokasi_pembayaran` + penutupan fase.
- **File diubah**: `application/modules/alokasi/controllers/Alokasi.php`, `models/Alokasi_model.php` (`get_alokasi` mengembalikan jumlah baris), tes baru `tests/Batch1_audit_test.php`, migrasi baru `migrations/006_grant_alokasi_add_manage_delete.sql` (belum dijalankan), manifest `docs/audits/active-menu-audit-2026-10-10.json`, `audit-rollout-checkpoint.md`, laporan batch 1.
- **Keputusan** (user): kerjakan semua 32 endpoint; tambah `auth->restrict` per izin (View baca, Add untuk upload/manual/save). Sukses tulis mengikuti hasil commit; `get_bank_sesuai_alokasi` memakai bind parameter (sebelumnya SQL digabung string); `save_alokasi` kini memakai `trans_begin` sungguhan.
- **Validasi**: RED terhadap controller HEAD (0 event) lalu GREEN 80 skenario; regresi `audit_trail` 7 suite, `penerimaan_uang` Batch1 36/Batch2 62, `penerimaan_pph_23` Batch3 17/Transaction 30, `alokasi` Parser/Manual_insert/View_contract/Penampung 97/JS PASS; `php -l`, `git diff --check` bersih. PHP 8.5.12 XAMPP (runtime `scratch/runtime/php74` rusak di path ini). Tidak diuji: `Penampung_menu_test` (butuh MySQL 3307), browser, DB live.
- **Terbuka**: migrasi 006 harus dijalankan manual sebelum rilis (tanpanya non-admin tanpa `Alokasi.Add` ditolak); upload `allowed_types='*'`/`exit`+`print_r`; keanehan `update_alokasi_header($post['id'])`; 22 endpoint sisa belum diinstrumentasi/tanpa izin.
- **Langkah berikutnya**: batch 2 hanya bila diminta; commit/push atas permintaan (hindari membawa perubahan lokal lain).

---

# Invoicing: edit invoice non konsultasi lama memakai form v3 (9 Desember 2026)

- **Status**: selesai dan tervalidasi di disposable MariaDB; belum diuji di data remote; tidak ada commit.
- **Masalah**: `edit_invoice_non_kons` membuka form lama untuk invoice yang dibuat sebelum alur v3 (23/11/2026), misalnya 00463-INV-XI-26, karena `consulting_version` kosong.
- **Keputusan**: konversi penuh ke v3 **saat disimpan** (membuka form tidak mengubah data). Hanya invoice lama yang layak: jurnal Invoicing ada dan semuanya sts 0/9, tanpa penerimaan, `sts_close!=1`, `saldo_piutang == total_akhir_jurnal`. Yang tidak layak tetap memakai halaman lama. Snapshot dibangun dari `mapping(company penawaran)`; perlakuan PPN dan COA penjualan wajib dipilih ulang (tanpa default). PPh 2% lama tidak lagi mengurangi piutang awal, jurnal diganti; nomor invoice tetap.
- **File diubah** (`application/modules/invoicing/`): `libraries/Invoice_consulting.php` (`is_legacy_non_consulting`), `libraries/Invoice_consulting_service.php` (`legacy_upgradable`, cabang legacy di `save_non_consulting` edit), `controllers/Invoicing.php` (`edit_invoice_non_kons`, `non_consulting_form`, `update_invoice_non_konsultasi`), `views/consulting_invoice.php` (notice format lama), `tests/Non_consulting_integration_cases.php` (kasus konversi dan kelayakan).
- **Validasi**: `Consulting_integration_test.php --non-consulting` 1068 PASS (pada salinan sementara, lihat Terbuka); `Batch1_audit_test.php` 169, `Non_consulting_render_test.php`/`Ui_render_test.php` 385, `Consulting_calculation_test.php` 128, `Non_consulting_client_test.js`, `calculation_test.js`, `Consulting_calculation_test.js` PASS; `php -l` bersih.
- **Terbuka**: harness integrasi sudah usang di empat titik (bukan dari perubahan ini): `save_penerimaan_pph_23` tidak ada lagi di `Penerimaan_pph_23` (baris 367 `Consulting_integration_test.php`); `$nonRequest` di `Non_consulting_integration_cases.php` menghitung fingerprint tanpa `with_other()` (sejak 80778d89); asersi "Over outstanding rejected"/"Exhausted quote rejected" (cek outstanding sedang TEMP nonaktif); asersi aksi daftar "Modern list print skips mutable company modal". Saya hanya melewatinya di salinan sementara (dihapus). Skrip tes juga tidak menyalakan MariaDB sendiri di PHP 8.5 (mysqli melempar exception); perlu server di port 33319. Perilaku jurnal: owner jurnal hasil konversi mengikuti mapping, bisa berbeda dari company jurnal lama.
- **Langkah berikutnya**: user mencoba edit invoice 00463-INV-XI-26 di dev; pastikan Pengaturan COA company sumber terisi.
- **Tambahan (9 Des 2026)**: invoice 00463-INV-XI-26 tidak layak dikonversi (jurnal sudah diposting/ada penerimaan), jadi tetap di halaman lama. Keputusan user: **hanya rombak tampilan** halaman lama. `legacy_block_reason()` menampilkan alasan di banner. `views/edit_invoice_non_konsultasi.php` dirombak memakai kelas `invoicing.css` yang sama dengan form v3 (heading, section, grid dokumen, tabel item, kartu ringkasan, tabel jurnal, tombol aksi). Logika, perhitungan PPh 2%, JS, endpoint `update_invoice_non_konsultasi`/`hitung_jurnal`, serta semua id/name/kelas yang dipakai JS tidak berubah; blok tersembunyi "Detail Penawaran" dan komentar mati dihapus. Validasi: `php -l`, render dengan data contoh (tag seimbang, semua id/name ada), `Ui_render_test` 385, `Non_consulting_render_test`, `Batch1_audit_test` 169, `calculation_test.js` PASS. Belum dicek visual di browser (pane tidak bisa screenshot file lokal).

---

# Referensi detail Report Jurnal All (24 November 2026)

- Selesai. `jurnal_all/views/preview.php` memakai label No. Referensi dan nilai ringkasan di kedua modal tab Pembayaran, termasuk laporan setelah posting. Urutan baris dan mode baca laporan mengikuti perilaku sebelumnya.
- `jurnal_all/tests/Report_payment_mapping_test.php` memeriksa dua baris laporan dengan beberapa dokumen sumber, voucher di ringkasan, dan keterangan yang hanya bisa dibaca. PHP lint dan tes CLI terkait lulus di workspace. Validasi browser tidak dijalankan.

# Referensi detail Jurnal Pembayaran (24 November 2026)

- Selesai. `jurnal_all/views/preview.php` memakai No. Referensi dari ringkasan sebagai label dan nilai kolom referensi pada detail Jurnal Pembayaran sebelum posting. Perubahan sebatas tampilan modal untuk sumber PAY.
- `jurnal_all/tests/Payment_reference_test.php` memverifikasi referensi kedua baris dan nomor voucher di ringkasan. PHP lint dan enam tes CLI terkait lulus. Validasi browser tidak dijalankan. Tidak ada tindak lanjut implementasi.

# Print lampiran PDF Periodik Full Halaman (A4) — 30 Oktober 2026

- **Status Akhir**: SELESAI 100% (Seluruh fase analisis, RED test, implementasi script klien renderer, perbaruan view cetak, dan validasi regresi tuntas).
- **Fase Selesai**:
  1. Fase 1: Analisis kebutuhan dan penulisan tes automated RED application/modules/expense/tests/Periodik_print_js_test.js.
  2. Fase 2: Implementasi script client-side PDF renderer assets/js/periodik-print.js dan update view application/modules/expense/views/periodik_print.php menggantikan fixed iframe 600px dengan kontainer PDF.js canvas berbasis A4.
  3. Fase 3: Pengujian validasi Periodik_print_js_test.js (PASS), regresi Transport_print_js_test.js (PASS), syntax check JS (PASS), lint PHP view (PASS), dan audit test batch 1 Expense Batch1_audit_test.php (PASS).
- **Fase Sedang / Belum Dikerjakan**: Tidak ada (seluruh fase selesai).
- **File Dimodifikasi / Dibuat**:
  - Dibuat: assets/js/periodik-print.js
  - Dibuat: application/modules/expense/tests/Periodik_print_js_test.js
  - Dimodifikasi: application/modules/expense/views/periodik_print.php
  - Dimodifikasi: docs/implementation-plan.md
  - Dimodifikasi: docs/task-progress.md
- **Keputusan Teknis**:
  - Mengikuti pola referensi arsitektur yang telah diimplementasikan pada transport_req_print.php dan assets/js/transport-print.js: elemen <iframe> dengan tinggi statis 600px diganti dengan rendering canvas PDF.js lokal (assets/js/pdfjs/pdf.min.js).
  - Mengatur ukuran canvas proporsional A4 pada area cetak 190mm x 276mm (dengan margin cetak 10mm pada @page { size: A4 portrait; margin: 10mm; }) dengan resolusi 150 DPI agar tajam dan tidak pecah maupun terpotong.
  - Setiap halaman PDF ditempatkan pada halaman cetak tersendiri via break-before: page; page-break-before: always; break-inside: avoid; page-break-inside: avoid;.
  - Mengintegrasikan status bar dan tombol Cetak ulang di layar (tersembunyi saat cetak via @media print) serta automatic print trigger window.print() yang menunggu seluruh dokumen, canvas PDF, dan file gambar selesai dimuat.
  - Tidak mengubah controller, model, query database, atau audit trail.
- **Masalah yang Belum Terselesaikan**: Tidak ada.
- **Hasil Pengujian & Validasi**:
  - Periodik_print_js_test.js: PASS.
  - Transport_print_js_test.js: PASS.
  - node --check assets/js/periodik-print.js: PASS.
  - scratch/runtime/php74/php.exe -l application/modules/expense/views/periodik_print.php: PASS.
  - scratch/runtime/php74/php.exe application/modules/expense/tests/Batch1_audit_test.php: PASS.
  - git diff --check: PASS.
- **Langkah Berikutnya**: Modul siap digunakan oleh pengguna. Tidak ada migrasi database atau konfigurasi server tambahan yang diperlukan.

## Print lampiran PDF Transport — 26 Oktober 2026

- Status: seluruh fase selesai; tidak ada fase aktif atau tertunda.
- Selesai: grounding route request_payment → expense/transport_req_print, dependensi PDF.js lokal dan audit Batch4; RED gagal pada iframe existing, implementasi, regresi dan review lokal selesai. Kebutuhan semua halaman PDF dikonfirmasi pengguna.
- File produksi: application/modules/expense/views/transport_req_print.php (iframe diganti container, CSS A4/page break, URL escaped, controls); assets/js/transport-print.js (renderer PDF.js canvas, readiness PDF/gambar, failure link, cetak ulang).
- File tes: application/modules/expense/tests/Transport_print_js_test.js. Dokumentasi: docs/implementation-plan.md dan docs/task-progress.md; catatan pekerjaan lain dipertahankan.
- Keputusan: A4 portrait margin 10mm; setiap halaman PDF fit proporsional pada area 190 × 276mm tanpa crop, sisa 1mm untuk pembulatan; landscape tetap utuh. Canvas 150 DPI, render berurutan dan release PDF sesudah selesai untuk membatasi beban memori. Tidak mengubah controller, database, atau audit.
- Validasi PASS: node application/modules/expense/tests/Transport_print_js_test.js (multipage, portrait/landscape, urutan, fit, readiness, tanpa lampiran, cetak ulang, PDF rusak/password/missing library/render error, gambar load/error/cache); node --check renderer dan test; scratch/runtime/php74/php.exe -l view; Expense Batch4_audit_test.php (51 fixture scenarios + 1 shutdown subprocess). PDF.js dan DOM dimock pada tes Node; review diff dan whitespace lokal selesai.
- Batas/risiko: tanpa pengujian web atau cetak fisik; skala/margin/header/footer dialog printer dapat memengaruhi hasil. PDF panjang memerlukan memori canvas sesuai jumlah halaman; semua halaman dipertahankan untuk cetak. Tidak ada masalah implementasi tersisa yang ditemukan pada pemeriksaan lokal.
- Langkah berikutnya: gunakan print Transport; verifikasi hasil fisik bila diperlukan. Tidak ada migration atau deployment dilakukan.

# Checkpoint Utama Audit Trail

## Publikasi dua modul Expense — 2026-10-15

- Otorisasi: push jurnal_expense dan report_jurnal_expense ke main serta development; isi dua modul wajib identik. Tidak menyertakan ringkas kolom Record atau perubahan lokal modul lain.
- Fase 1 selesai: fetch main09857821/development39167ea6; dependency Jurnal Payment/Report Payment/recorder/logger/helper/constants identik. Regresi260 assertions/checks (Jurnal167 + Report93), audit recorder/logger/legacy PASS; 17 PHP lint dan JS PASS.
- Fase 2 selesai: index terpisah per branch dengan parent remote masing-masing, stage dua modul dan dokumen task saja, preserve HEAD/index/checksum pekerjaan existing. Tidak merge seluruh branch dan tidak force push.
- Fase 3 selesai: push atomik main c89b84fbd965903b9ab56220dd3809dd527cd50e dan development 402be62bb69beb5022c52fe8e4e89f98c0842f1a, ls-remote sesuai. Tree dua modul identik (3fc211d5f1a248da8b2fd12d03320bcd77af9ea8, b54d9cfad0eab1c81082edf2fac106012ee3e0b7), seluruh blob lokal cocok, dependencies/di luar scope tidak berubah. Tidak ada TODO push tersisa. Bukti docs/expense-modules-publication-2026-10-15.md. Migrasi menu hanya disertakan sebagai SQL; tidak menjalankan database remote atau posting accounting.


## Report Jurnal Expense — 2026-10-14

- Fase 1: model posted Expense Report/Expense Report Consultant, grouping transaksi/jenis/company; daftar, pencarian, filter/dropdown dan detail berdasarkan ID representative.
- Fase 2: controller lima endpoint (index/get_data_jurnal/view_jurnal/export_excel/export_jurnal), seluruhnya Report_Jurnal_Expense.View, audit sekali per request; tiga view mengikuti Report Jurnal Payment, detail cents read-only, export daftar.
- Fase 3: migrasi menu idempotent tepat setelah Report Jurnal Payment dan grant View ekuivalen, verifikasi lokal, regresi/lint/JS/whitespace serta manifest/laporan.
- Default disepakati: seluruh histori sts=1 termasuk jalur lama; tidak rekonsiliasi ledger, ubah posting/mapping, perubahan schema jurnal, browser test, atau Git push. Task ringkas kolom Record diselesaikan terpisah; lihat checkpoint ringkas kolom di atas.
- Status: Fase 1–3 selesai; 27 query, 42 controller, 12 view, 12 client checks PASS. Regresi Jurnal Expense167 + recorder/logger/legacy PASS; 8 PHP lint. Menu482/order16 setelah report payment477/order15, View1850, grant ekuivalen lengkap; dua run migration idempotent. MySQL read-only report kosong (source88 sts0 +8 NULL), tanpa posting live. File: modul report_jurnal_expense baru + manifest/laporan/README; plan/checkpoint diperbarui, source existing tidak diubah. Tidak ada fase implementasi aktif; tidak push. Batas: status source, bukan rekonsiliasi ledger/snapshot. Next: tidak ada TODO report; migration environment lain saat pemasangan. Bukti: docs/report-jurnal-expense-2026-10-14.md.

## Modul Jurnal Expense — 2026-10-14

- Fase 1: model daftar/filter/ekspor hanya Expense Report (generator modul Expense) dan Expense Report Consultant dengan sts 0, kosong, atau NULL; grouping per no_transaksi + jenis + company.
- Fase 2: tampilan identik Jurnal Payment, preview dan posting JV ke javh/jurnal/nomorJC dengan mapping company existing (4 Vuca; 1/6/7 STM; lainnya Sustain), validasi server, deduplikasi, audit.
- Fase 3: registrasi menu tepat setelah Jurnal Payment; permission Jurnal_Expense.*, akses awal mengikuti grant ekuivalen Jurnal_Payment.*. Uji/lint/dokumentasi dan verifikasi registrasi lokal.
- Kriteria: posted/jenis lain tidak bisa dilihat atau diposting via ID; NULL ikut; source nominal tidak dari payload; satu dokumen satu aksi; gagal tulis/commit bukan sukses. Tidak melakukan posting accounting live, redesign, mengubah jurnal_payment, migrasi engine, atau publish Git tanpa permintaan task baru.
- Temuan: tujuan javh/jurnal/pastibisa_tb_cabang lokal MyISAM. Gunakan cleanup khusus nomor yang dibuat request saat gagal; advisory lock + source row lock; catat keterbatasan crash/cross-module concurrency.

Status: Fase 1–3 selesai dan terverifikasi. Tidak ada fase implementasi aktif/TODO fitur tersisa; audit lain dipertahankan.

- File: modul jurnal_expense baru (controller, 2 model, 3 view, migration, README, 3 tes), docs/jurnal-expense-manifest.json dan docs/jurnal-expense-2026-10-14.md baru; plan/checkpoint diperbarui dengan mempertahankan isi sebelumnya. jurnal_payment dan sumber Expense tidak diubah.
- Validasi: 24 query + 108 posting + 35 controller/view assertions PASS; recorder/logger/legacy dan Expense Batch1 (37 scenarios + shutdown) PASS; 14 PHP lint, JavaScript syntax, JSON, whitespace PASS. MySQL read-only: 25 transaksi pending; ER-2026-00031 satu group/enam row, balance Rp8.800.000.
- Menu lokal481/order8 tepat setelah Jurnal Payment/order7; permission1843–1846, grant ekuivalen existing lengkap. Migration dua kali idempotent.
- Keputusan: read/export View, preview/post Manage; nominal dari source, bukan browser; cents dipertahankan; posting JV dan mapping accounting canonical. Detail Consultant tidak bergantung tr_expense lokal. Audit per endpoint sesudah hasil/commit, metadata aman dan writer resilient.
- Risiko: MyISAM crash/commit ambigu atau legacy parallel posting belum atomik; cleanup kegagalan biasa sudah diuji. Tidak browser/live accounting posting/engine migration. Fase 4 publikasi selesai: commit 1f4338959efe405b068e7a788c1d397be7d72466 dipush development dan SHA remote diverifikasi. Index terpisah hanya 15 file modul/dokumen task; checkout main dan index existing dipertahankan. Dependency Jurnal Payment/recorder/logger identik dan main remote tetap ee7f1e276c3c57a9390563f457b5394d955a834b. Next: tidak ada TODO push; migration perlu diterapkan pada database deployment (push tidak menjalankan SQL). Bukti lengkap di docs/jurnal-expense-2026-10-14.md.

## Implementasi Incoming Stok Cash: kode barang opsional — 2026-10-14

- Fase 1–3 selesai: RED mereproduksi guard kode kosong; fix dan GREEN 138 assertions lulus; review/dokumentasi ditutup. Tidak ada fase implementasi aktif atau TODO kode tersisa.
- Keputusan: id_stock opsional; hapus hanya syarat kode pada guard Incoming, pertahankan validasi nama dan nilai kode produk sumber (kosong/NULL). Helper stok menggunakan id_material; schema cost book nullable, 1.376 row berkode kosong/NULL pada pemeriksaan read-only sebelumnya.
- File diubah: application/modules/incoming_stok/models/Incoming_cash_model.php (satu guard), tests/cash_receipt_test.php (regresi), docs/implementation-plan.md, docs/task-progress.md dan docs/incoming-stok-diagnosis-2026-10-14.md. Tidak mengubah Master Barang Stok, schema/helper/UI/data bisnis atau browser. Publikasi Git diotorisasi terpisah di bawah.
- Validasi: RED kemudian GREEN138 assertions melalui PHP7.4/MySQL localhost3307 pada schema codex_incoming_test_* disposable, dibersihkan finally. Kosong/NULL/campuran, fresh-connection read-after-commit dan rollback tujuh tabel lulus; approval/outstanding/konkurensi/PO/kasbon existing lulus. Form state Node PASS; lint dua file PHP dan scoped whitespace PASS. Snapshot tes disesuaikan dengan warehouse_stock_per_day yang tidak mempunyai kolom id; kode aplikasi tidak terdampak.
- Review final: diff produksi hanya menghapus empty(id_stock); mapping kode produk, query, transaksi dan helper tetap. Tes memakai schema disposable dan tidak melemahkan regresi existing. Dokumentasi konsisten dan whitespace lulus; suite tidak diulang setelah perubahan dokumentasi saja.
- Risiko/batas: belum save ulang DPM-2026-00080 atau verifikasi browser sesuai scope; proses lengkap dibuktikan pada fixture MySQL. Berikutnya user dapat refresh Incoming dan proses kembali tanpa mengisi kode master66; tidak ada migration yang diperlukan. Publikasi Git mengikuti otorisasi user berikutnya.
- Publikasi diotorisasi user pada 2026-10-14: commit/push ke origin/main hanya dua file Incoming dan tiga dokumen task. HEAD awal dan remote sama 7c35e4db; index utama kosong. Gunakan index terpisah dan bagian Incoming saja dari plan/checkpoint gabungan agar pekerjaan modul lain tetap lokal. Kode/tes identik hasil GREEN; tidak mengulang suite setelah perubahan dokumentasi saja. Verifikasi remote SHA dan cakupan commit sebelum menutup publikasi.

## Diagnosis Incoming Stok Cash — 2026-10-14

- Selesai: penelusuran endpoint/model/form/log dan verifikasi database aktual read-only; diagnosis ditutup. Tidak ada fase implementasi aktif; perbaikan data/kode belum dikerjakan karena user meminta cek penyebab dahulu.
- Temuan: DPM-2026-00080 / PR260900002, detail224 mengacu master accessories66 Materai Fisik 10000 yang ada/aktif tetapi id_stock string kosong. Detail225/master71 Materai Digital mempunyai kode. Guard Incoming_cash_model.php:134 menolak nama/kode kosong pada qty positif sebelum insert receipt. Form/controller Master Barang Stok membolehkan kode kosong; pesan error master tidak ada kurang tepat.
- File: docs/incoming-stok-diagnosis-2026-10-14.md baru dan tambahan checkpoint ini; kode aplikasi/data bisnis tidak diubah, pekerjaan existing dipertahankan.
- Validasi: log16:17:10 cocok screenshot; SELECT melalui container sendigs_ss dalam transaksi READ ONLY memverifikasi master/PR dan nol receipt Cash untuk dokumen. Evaluasi predicate PHP7.4: master66 REJECT, master71 PASS guard master. Pemeriksaan isi/whitespace dokumentasi; tanpa browser/save ulang/suite aplikasi karena diagnosis dan dokumentasi saja.
- Keputusan saat diagnosis: mempertahankan guard sampai aturan bisnis dikonfirmasi; tidak membuat master/kode otomatis. User kemudian menegaskan id_stock opsional; implementasi selesai pada bagian checkpoint di atas. Master66 tidak perlu diisi kode agar lolos Incoming. Rincian/bukti di laporan diagnosis.

## Koreksi lokasi tab per transaksi — 2026-10-14

- Selesai: seluruh Fase 1–4 koreksi, validasi dan publikasi. Main code d84a73f3 serta development 8960ab39 dipush. Tiga modul remote identik, diff kosong; audit dan pekerjaan lain dipertahankan.
- Berjalan: tidak ada fase koreksi tersisa.
- Keputusan: default Batch; tab baru Per Transaksi (Approved); Histori Lama tetap; View/Cetak Dokumen/Excel Pengajuan existing, export per PGJ. Request tanpa tab; audit tidak dibatalkan. Rute pending-items dan origin Request dihapus.
- File: Request view restored/partial deleted; Approval controller/model pending-items dan origin Request dihapus; Record index/detail/controller route diubah + items partial baru. Empat tes Tabs dipindah ke Record; manifest/rencana/laporan koreksi disinkronkan. Source audit/write tidak diubah.
- Validasi: RED view sebelum Record tab ada; GREEN 71 backend assertions, 46 view, 14 real SQL, 72 client checks. Regresi tiga modul 1.916 skenario PASS; 11 PHP lint, Node syntax, whitespace PASS. Request view identik baseline 406a0c5f. Tanpa browser/DB live writes. Verifikasi remote Request d43ab781, Approval a89067f6, Record db78979c identik. Bukti: docs/record-request-payment-items-2026-10-14.md.
- Risiko/batas: tidak ada migrasi/browser/DB live writes; validasi MySQL live dan browser belum dilakukan. Catatan penutupan dipublikasi via alternate index; progres audit paralel tetap lokal.


## Task terpisah: tab Request Payment — 2026-10-14

- **Publikasi Git selesai:** main code commit 27a11cf5 dan development db0e9507 sudah dipush dan diverifikasi remote. Tree Request bbb8a9bd, Approval e7042d91, Record 0811a8d4 identik; diff ketiga direktori kosong. Dependensi audit minimum dan tiga tes fondasi ikut dikirim; file development di luar scope dipertahankan. Tanpa force push.
- **Penutupan publikasi:** 1.916 skenario regresi modul, 203 assertions Tabs PHP, 93 checks client dan Logger/Recorder/Legacy PASS. Satu spasi akhir query print legacy dinormalisasi; PHP lint dan Batch5 371 skenario PASS sesudahnya. Commit 93714dcb sempat menyertakan staging paralel pengajuan_rutin/checkpoint; 27a11cf5 mengembalikan keduanya pada main dan mempertahankan isi lokal. Index terpisah dipakai untuk sinkronisasi/penutupan. Manifest audit global dan pekerjaan modul lain tetap lokal. Tidak ada pekerjaan publikasi tersisa.

- **Baseline publikasi sebelum push:** user meminta push main dan menyamakan tiga modul pada development. Fetch sukses; main/development lokal sama dengan remote masing-masing sebelum perubahan. Index kosong; ada pekerjaan lokal lain yang akan dipertahankan. Dependensi audit belum ada di kedua remote, sehingga helper/library/autoload/bridge minimum ikut dipublikasikan.
- **Validasi pra-push:** tujuh suite Request/Approval/Record (1.916 skenario), tiga suite Tabs PHP (203 assertions), client 93 checks, serta Logger/Recorder/Legacy PASS. Backend/config tidak diubah pada langkah publikasi; tidak melakukan browser/DB bisnis writes. Langkah baseline tersebut kini selesai; hasil akhir tercatat di atas.

- **Revisi UI tombol terbaru selesai:** `rp_items.php` memakai `mini-btn view/print` dengan nilai styling yang sama dengan modul `record_request_payment`, scoped pada tabel Approval/Record. Grup inline-flex/nowrap merapikan tiga aksi Record dalam satu baris. Approval tetap hanya Print; label, tujuan, dan validasi URL tidak berubah.
- **File/validasi UI:** partial, bagian rencana/checkpoint/laporan dan latest_revision manifest diperbarui. PHP lint partial, 46 view assertions, 93 client checks, whitespace PASS. Backend/dependensi tidak berubah, regresi backend sebelumnya tetap berlaku; tidak diuji di browser. Tidak ada implementasi revisi tersisa.

- **Revisi terbaru selesai:** user meminta ACTION tab Approval di Request Payment hanya Print. `rp_items.php` mengganti link Approve/detail dengan Print dokumen sumber di tab baru, gaya btn-primary existing. URL tidak tersedia/unsafe menampilkan `-`. Modul Approval terpisah dan aksi Record tidak berubah.
- **Validasi revisi:** RED tes Print-only sebelum perubahan; GREEN `Tabs_client_test.js` 93 checks (Print-only/tanpa link approval/URL aman/Record tetap), `Tabs_view_test.php` 46 assertions (termasuk CSS/markup Request identik), PHP lint partial, JS syntax, whitespace PASS. Backend/DB/controller/model tidak berubah; memakai hasil regresi sebelumnya tanpa pengulangan. Rencana/laporan/manifest fitur disinkronkan. Tidak ada implementasi revisi tersisa; tanpa browser/DB live.

- **Selesai:** seluruh Fase 1–4 task tab. Dua endpoint per dokumen, tab gabungan, return navigation, permission, audit, validasi, manifest dan laporan selesai. Baseline/regresi memakai `C:/xampp74/php/php.exe`.
- **Berjalan:** tidak ada fase task tab aktif.
- **Pending:** tidak ada implementasi task tab tersisa; schema/data MySQL live dan browser belum diverifikasi.
- **File:** view rp_index/detail Approval/detail Record, controller/model Approval dan Record; rp_items baru; empat tes Tabs baru. Rencana/checkpoint/laporan `docs/request-payment-tabs-2026-10-14.md`, manifest fitur dan manifest audit diperbarui. Snapshot pembanding lokal di `scratch/request_payment_tabs_baseline/`. Daftar rinci di laporan.
- **Keputusan:** pertahankan CSS/isi Request; tab Approval hanya Print, keputusan dilakukan di modul Approval terpisah dengan unit PGJ; Record hanya snapshot approved, bukan legacy; endpoint baru menjaga kontrak endpoint lama.
- **Masalah:** DB live belum diverifikasi; tidak mengulang akses Docker yang sudah terhambat. Working tree memiliki perubahan audit existing, dipertahankan.
- **Validasi:** RED sebelum endpoint/tab tersedia; GREEN Tabs_test 142 assertions, Tabs_view_test 46, Tabs_query_test 15 (real CodeIgniter/SQLite), Tabs_client_test 81. CSS/markup Request identik hash baseline; seluruh method model existing identik; controller existing hanya detail return route berubah, save_decision/export tidak berubah. Tujuh suite Fase 1 1.916 skenario dan tujuh suite fondasi audit PASS; 11 PHP lint, JS syntax, diff whitespace PASS. Tanpa DB live/browser.
- **Keputusan validasi:** test adapter menyetarakan PDO SQLSTATE success 00000 dengan numeric mysqli 0; tidak mengubah fondasi production. Missing-table count Error ditangkap endpoint sebagai failure generik.
- **Langkah berikutnya:** task tab selesai; jika kelak diperlukan, verifikasi schema/data live. Progres rollout audit Fase 2 tetap 38/51 dan tidak dilanjutkan oleh task ini.

## Penutupan Request Mutasi batch 2 — 2026-10-13

> **Checkpoint terbaru — Request Mutasi batch 2, 13 Oktober 2026:** Fase 2 **38/51 selesai**; Pembayaran Material 18/18 dan Request Mutasi 20/21. Sisa 13 endpoint pending (1 Request Mutasi `getMataUangByKode`, 12 Pengajuan Rutin). Fase 0/1 tetap selesai. [Laporan batch 2](C:/web_dev/sendigs_finance/docs/audits/phase-2-request-mutasi-batch-2.md). Bagian berikut menyimpan checkpoint historis dan task terpisah.

1. **Selesai:** reject_mutasi, index_transaksi, create_transaksi, save_transaksi, save_jurnal_BUM, save_jurnal_BUK, printout, printout_mutasi, printout_transaksi, terbilang. Fase 2 total 38/51, Request Mutasi 20/21; Fase 0/1 dan Pembayaran Material 18/18 tetap terverifikasi.
2. **Berjalan:** Fase 2 belum selesai total. Tidak ada batch aktif sesudah penutupan ini; menunggu otorisasi user berikutnya.
3. **Pending:** Request Mutasi batch 3 (1 endpoint: `getMataUangByKode`); Pengajuan Rutin 12 endpoint (`index`, `add_pengajuan`, `save_pengajuan`, `edit_pengajuan`, `update_pengajuan`, `view_pengajuan`, `approval`, `save_approval`, `print_pengajuan`, `get_data_pengajuan`, `get_data_approval`, `get_coa_pengajuan`). Fase 3–20 belum selesai rollout/verifikasi akhir.
4. **File:**
   - Diubah: `application/modules/request_mutasi/controllers/Request_mutasi.php` (instrumentasi 10 endpoint batch 2, helper `auditRequestData` diperluas dengan `transaksi` amount & `transaction_type`), `application/modules/request_mutasi/models/Request_mutasi_model.php` (`generate_notr` & `generate_nokm` dengan `$auditQueriesOk` opsional & parameter binding), `application/modules/request_mutasi/tests/Batch1_audit_test.php` (guard `MUTASI_FIXTURE_ONLY` & kelengkapan fixture row `MutasiResult`).
   - Dibuat: `application/modules/request_mutasi/tests/Batch2_audit_test.php`, `docs/audits/phase-2-request-mutasi-batch-2.md`.
   - Manifest & Dokumentasi: `docs/audits/active-menu-audit-2026-10-10.json`, `docs/implementation-plan.md`, `docs/task-progress.md`, `docs/audits/audit-rollout-checkpoint.md`.
   - Tidak mengubah 1 endpoint pending batch 3 (`getMataUangByKode`) di luar batch ini.
5. **Keputusan teknis:**
   - Recorder opt-in per endpoint dengan status sukses hanya setelah commit transaksi berhasil.
   - Penanganan delegasi vs pemanggilan mandiri pada `save_jurnal_BUK` dan `save_jurnal_BUM`: method menggunakan `$startedAudit = $this->beginAudit(...)`. Jika dipanggil mandiri (direct request), audit scope dibuat dan diselesaikan di method tersebut. Jika didelegasikan oleh `save_transaksi`, `beginAudit` mengembalikan false (parent scope aktif), sehingga audit transaksi utuh dicatat oleh `save_transaksi` tanpa scope ganda atau premature completion.
   - Kompatibilitas `FixtureAuth`: pengecekan fleksibel `method_exists($this->auth, 'user_id') ? $this->auth->user_id() : 1` agar kompatibel dengan lingkungan riil maupun test double fixture payment.
   - Pengambilan input pada AJAX `terbilang`: membaca langsung `$_GET['nilai'] ?? ''` dan `$_GET['matauang'] ?? ''` agar aman dari notice saat diuji dengan mock input tanpa method `get()`.
   - Generator nomor bukti bank: generator `generate_notr` dan `generate_nokm` diperbarui dengan parameter opsional `&$auditQueriesOk = null` dan parameter binding untuk query LIKE, menjaga backward compatibility tanpa memutus pemanggilan eksisting.
   - Metadata typed/allowlist: membatasi metadata pada `transaksi_id`, `nobuk`, `bank_asal`, `bank_tujuan`, `amount`, `transaction_type`, `keterangan_len`, tanpa raw SQL, password, atau PII.
6. **Masalah & Blocker yang tersisa:**
   - Docker daemon / MariaDB container permission denied di lingkungan Windows host, sehingga validasi live DB/menu belum bisa dilakukan. Validasi sepenuhnya menggunakan fixture terisolasi.
   - `JournalRoutingTest` (simulator routing legacy): memiliki 1 failure baseline yang tidak berubah sejak sebelum modifikasi (13 PASS / 1 FAIL; terkait reset counter simulator vs uniqueness lintas iterasi). Tetap dicatat sebagai baseline constraint, bukan regresi baru.
7. **Hasil Pengujian & Validasi:**
   - `Batch2_audit_test.php`: **PASS 276 skenario + 2 shutdown subprocess**.
   - `Batch1_audit_test.php`: **PASS 392 skenario + 2 shutdown subprocess**.
   - Seluruh 24 test suite audit dan legacy mutasi dijalankan dan berstatus **PASS**:
     - 7 fondasi audit trail (`Recorder_test`, `Logger_test`, `Legacy_test`, `Auth_test`, `Controller_test`, `Query_test`, `Menu_test`).
     - 1 PR Stok (`Request_pr_stok Audit_test`).
     - 5 batch Request Payment (`Batch1_test` - `Batch5_test`).
     - `Approval_request_payment Audit_test`.
     - `Record_request_payment Audit_test`.
     - 2 batch Pembayaran Material (`Batch1_test`, `Batch2_test`).
     - 2 batch Request Mutasi (`Batch1_audit_test`, `Batch2_audit_test`).
     - 5 legacy mutasi test suites (`ApprovalMutasiTest`, `CreateTransaksiTest`, `IndexTest`, `ModelIsolationTest`, `SaveTransaksiTest`).
   - PHP lint pada semua file yang dimodifikasi: **0 syntax error**.
   - `git diff --check`: **PASS (0 whitespace error)**.
8. **Langkah Berikutnya:**
   - Menunggu instruksi user untuk melanjutkan ke:
     - Opsi A: Request Mutasi Batch 3 (1 endpoint tersisa: `getMataUangByKode`).
     - Opsi B: Modul Pengajuan Rutin (12 endpoint baseline).

---

## Pembaruan aturan efisiensi — 2026-10-13

- **Selesai:** aturan efisiensi batch ditambahkan ke `AGENTS.md` atas permintaan user. Tidak ada endpoint baru; progres tetap Fase 2 **28/51**, Pembayaran Material **18/18**, Request Mutasi **10/21**; Fase 0/1 selesai.
- **Sedang/pending:** tidak ada batch aktif. Request Mutasi batch 2 (10) dan batch 3 (1), Pengajuan Rutin (12), serta Fase 3–20 masih pending sesuai checkpoint implementasi di bawah.
- **File berubah:** `AGENTS.md`, checkpoint ini, dan `docs/implementation-plan.md` untuk referensi keputusan pengujian terbaru. Manifest endpoint tidak berubah karena status implementasi tidak berubah.
- **Keputusan/alasan:** tes batch aktif dan regresi dependensi terdampak per batch; seluruh suite fase saat penutupan dan suite audit terdampak saat fondasi/helper/kontrak berubah. Kurangi kombinasi jalur identik, pembacaan ulang tanpa drift, duplikasi dokumentasi, dan percobaan akses terhambat tanpa perubahan kondisi. Cabang berbeda, transaksi/commit, deduplikasi, metadata aman, kegagalan writer, dan checkpoint tetap wajib.
- **Validasi:** isi aturan dibaca kembali dan konsistensi progres diperiksa terhadap checkpoint penutupan batch 1. Pemeriksaan whitespace dokumen dilakukan; tes aplikasi tidak diulang karena kode/dependensi tidak berubah. Hasil tes implementasi sebelumnya tetap bukti historis, bukan pengujian ulang sesi ini.
- **Risiko/TODO:** kegagalan baseline simulator JournalRouting dan keterbatasan akses Docker/DB live tetap tercatat; belum diselesaikan oleh perubahan dokumentasi ini.
- **Berikutnya:** Request Mutasi batch 2 hanya jika diminta, dengan pemilihan regresi berdasarkan dependensi aktual dan aturan efisiensi `AGENTS.md`.

> **Checkpoint terbaru — Request Mutasi batch 1, 13 Oktober 2026:** Fase 2 **28/51 selesai**; Pembayaran Material 18/18 dan Request Mutasi 10/21. Berhenti setelah batch 1 sesuai user; sisa 23 endpoint pending. Fase 0/1 tetap selesai. [Laporan batch](C:/web_dev/sendigs_finance/docs/audits/phase-2-request-mutasi-batch-1.md). Bagian berikut menyimpan checkpoint historis dan task terpisah.

## Penutupan Request Mutasi batch 1 — 2026-10-13

1. **Selesai:** index, create, save, mutasi, approval_mutasi, add_mutasi, save_mutasi, get_coa_by_target, approval, save_approval. Fase 2 total 28/51, Request Mutasi 10/21; Fase 0/1 dan Pembayaran Material tetap terverifikasi.
2. **Berjalan:** Fase 2 belum selesai. Tidak ada batch aktif sesudah penutupan; batas sesi user hanya Request Mutasi batch 1.
3. **Pending:** Request Mutasi batch 2 (10) dan batch 3 (1); Pengajuan Rutin 12. Fase 3–20 belum selesai rollout/verifikasi akhir.
4. **File:** controller/model Request Mutasi dan shared Jurnal_nomor model diubah; Batch1_audit_test.php/laporan batch/snapshot scratch baru. Manifest, implementation-plan, task-progress dan audit-rollout-checkpoint diperbarui. Tidak mengubah sebelas body endpoint pending.
5. **Keputusan:** recorder opt-in; hasil mengikuti query/write/commit; target jurnal aktual mengikuti parent; header/detail/counter/reference diperiksa; status query generator/COA opsional mempertahankan pemanggilan lama; lookup ID dibinding; metadata typed/allowlist, SQL null, pesan kegagalan generik. Tidak menambah permission/policy approval.
6. **Masalah:** JournalRoutingTest sudah 13PASS/1FAIL sebelum perubahan dan identik sesudahnya; reset counter simulator bertentangan dengan uniqueness lintas iterasi. Tidak diubah karena task terpisah. Docker API permission denied; schema/menu/atomicity DB live belum diverifikasi. Risiko concurrency generator, policy existing dan kehilangan log tetap berlaku.
7. **Validasi:** suite baru 394 skenario + dua shutdown subprocess PASS; 17 suite audit regresi PASS; lima suite legacy Request Mutasi PASS; empat PHP lint/diff check PASS. Sebelas metode pending tidak berubah/tanpa scope; sepuluh scope eksplisit dan SHA/line manifest diperbarui. Tanpa browser, DB bisnis writes, migration, commit/push; JS tidak berubah.
8. **Berikutnya jika diminta:** Request Mutasi batch 2; grounding model/akses/transaksi/cetak lalu checklist maksimum sepuluh endpoint. Jangan menganggap seluruh Fase 2 selesai atau memakai checkpoint 18/51 sebagai progres terbaru.

---

> **Checkpoint implementasi terbaru — 13 Oktober 2026:** Fase 2 **18/51 endpoint selesai**, `pembayaran_material` **18/18** melalui batch 1 dan 2. Berhenti setelah batch 2 sesuai permintaan user; Request Mutasi/Pengajuan Rutin belum dimulai. Fase 0/1 tetap selesai. Laporan: [batch 2](C:/web_dev/sendigs_finance/docs/audits/phase-2-pembayaran-material-batch-2.md). Catatan pemeriksaan dan fase di bagian berikut adalah snapshot sebelumnya atau task terpisah.

## Penutupan sesi Fase 2 pembayaran_material — 2026-10-13

1. **Selesai:** pembayaran_material batch 1 (10 endpoint) dan batch 2 (8 endpoint), total 18/18; manifest/status/line/SHA disinkronkan. Fase 0/1 dan regresi PR Stok tetap lulus.
2. **Berjalan:** Fase 2 belum selesai, progres 18/51. Tidak ada batch implementasi aktif setelah penutupan ini; batas sesi user hanya sampai batch 2 pembayaran_material.
3. **Belum dikerjakan:** request_mutasi 21 dan pengajuan_rutin 12 endpoint baseline; Fase 3–20 belum selesai rollout/verifikasi akhir. Kedua controller pending tidak berubah dan tidak diaktifkan recorder oleh sesi ini.
4. **File:** controller/model pembayaran_material diubah; Batch1_test.php dan Batch2_test.php dibuat, dengan fixture bersama diperluas pada batch 2. Laporan batch 1/2 baru; manifest, rencana, checkpoint ini, dan audit-rollout-checkpoint diperbarui. Artefak scratch/phase2_* hanya alat/snapshot lokal.
5. **Keputusan:** recorder opt-in per endpoint; hasil sukses mengikuti commit nyata; error query pertama lintas koneksi dipertahankan; preview bukan posting; sumber hilang gagal; tabel kosong sukses; upload opsional gagal tetap menjaga respons bisnis tetapi audit menyatakan parsial. Metadata allowlist, bounded IDs, SQL null dan pesan failure generik; debug payload jurnal lengkap dihapus.
6. **Masalah/TODO:** menu/DB live belum dapat dicek karena Docker API permission denied; validasi tetap fixture. Risiko SQL interpolasi, concurrency ID, file tersisa setelah rollback dan kehilangan log karena writer/proses tetap berlaku. Working tree belum commit; pekerjaan lain tidak disentuh.
7. **Validasi:** Batch 1 246 skenario + subprocess shutdown PASS; Batch 2 551 skenario + dua subprocess shutdown PASS; 15 suite existing PASS, termasuk PR Stok 24 endpoint; lint empat PHP dan diff check PASS. Delapan belas metode publik cocok manifest dan punya scope eksplisit. Tanpa browser/DB bisnis/migration/commit/push; JavaScript tidak berubah.
8. **Berikutnya jika diminta:** Fase 2 request_mutasi batch 1, maksimal sepuluh endpoint dari manifest. Baca ulang model/controller/perizinan/transaksi, periksa akses menu live jika tersedia, susun checklist sebelum aktivasi. Jangan langsung menandai seluruh Fase 2 selesai.

---

> **Verifikasi audit terbaru: 13 Oktober 2026.** Fase 0 dan Fase 1 (55/55) terverifikasi kembali; berikutnya Fase 2 (0/51 endpoint baseline), belum dimulai. Branch main, HEAD `406a0c5fe40bb4ab28d92a62989f59d7d85cb7f8`. Seluruh 15 suite PASS, 87 file PHP lint PASS, diff check PASS. Detail: [laporan pemeriksaan ulang](C:/web_dev/sendigs_finance/docs/audits/audit-progress-recheck-2026-10-13.md). Catatan dan HEAD di bagian lama dokumen merupakan snapshot historis.

## Pemeriksaan ulang progres audit — 2026-10-13

- Selesai: fondasi, viewer/auth/menu dasar, PR Stok 24 endpoint; Fase 1 Request Payment 46/46, Approval Request Payment 4/4, Record Request Payment 5/5.
- Fase implementasi aktif: tidak ada batch baru yang dikerjakan pada pemeriksaan ini. Fase 2 berikutnya; Fase 3–20 belum selesai rollout/verifikasi akhir.
- Bukti aktual: 46/4/5 pemanggilan beginAudit pada controller Fase 1, status 55 endpoint manifest selesai, dan hash ketiga controller cocok. Hash PR Stok/viewer juga cocok.
- Pengujian: 15 suite exit 0; tujuh suite Fase 1 melaporkan 1.916 skenario. Regresi PR Stok 24 endpoint PASS. Lint 87 PHP PASS; git diff --check PASS. Tanpa browser, DB bisnis live, migration atau integrasi MariaDB disposable.
- Drift: 72 controller baseline ditemukan, 57 hash cocok dan 15 berbeda. Modul berbeda: accessories, alokasi, app_pr_stock, asset, expense, incoming_stok, invoicing, pembayaran_material, penerimaan_pph_23, penerimaan_uang, price_ref_barang_stok, price_sup_barang_stok, unit, unit_packing, users. Tidak merebaseline atau menyimpulkan regresi dari hash saja. Inventaris metode global tidak diulang.
- Keputusan: pertahankan laporan lama sebagai historis, tandai summary 10 Oktober agar 10/55 tidak dibaca sebagai status sekarang; jangan melanjutkan implementasi pada permintaan pemeriksaan progres.
- File dokumentasi sesi ini: laporan audit-progress-recheck-2026-10-13.md baru, task-progress.md diperbarui, penanda historis summary-audit-trail-2026-10-10.md. Tidak mengubah kode/test/manifest/DB atau membuat commit.
- Masalah/TODO: rollout 70 modul belum lengkap, baseline/live menu perlu rekonsiliasi, integrasi belum commit, batas kegagalan writer/shutdown/schema tetap berlaku.
- Berikutnya: grounding Fase 2 pembayaran_material (18), request_mutasi (21), pengajuan_rutin (12); cocokkan endpoint/model/transaksi aktual, terutama drift pembayaran_material, lalu batch maksimal sepuluh endpoint per controller.

---

Sinkronisasi awal: **2026-10-11 00:26 WIB**. Pembaruan batch 3: **2026-10-11 00:45 WIB**. Pembaruan batch 4: **2026-10-11 01:25 WIB**. Pembaruan penyelesaian Fase 1 (batch 5 + `Approval_request_payment` + `Record_request_payment`): **2026-10-11 02:27 WIB**. Branch: `main`. HEAD: `8de0779d615cb187168fb2d12536e31ddbaee84c`.

## Status dan batas sesi

**Fase aktif: Fase 1 SELESAI (55/55 endpoint, 100%).** Pengguna mengotorisasi eksekusi 3 batch tersisa di Fase 1 sekaligus: batch 5 `Request_payment` (6 endpoint: `copy_to_payment`, `reject_req_payment`, `download_excel_request_payment`, `print_cash`, `print_direct_payment`, `print_kasbon`), controller `Approval_request_payment` (4 endpoint: `index`, `get_data_pending`, `detail`, `save_decision`), dan controller `Record_request_payment` (5 endpoint: `index`, `get_data_record`, `get_data_record_legacy`, `detail`, `export_excel`). Seluruh 15 endpoint tersebut beserta pengujian dan dokumentasinya telah selesai dan terverifikasi. Pekerjaan berikutnya adalah **Fase 2** (`pembayaran_material`, `request_mutasi`, `pengajuan_rutin` — 51 endpoint baseline), yang belum dimulai.

Dasar rekonstruksi: `AGENTS.md`, kode aktual, manifest `docs/audits/active-menu-audit-2026-10-10.json`, checkpoint historis `docs/audits/audit-rollout-checkpoint.md`, laporan batch 1/2/3/4/5, serta pengujian ulang lokal. Rencana fase lengkap ada di `docs/implementation-plan.md`.

## 1. Pekerjaan selesai dan bukti aktual

| Pekerjaan | Bukti kode dan validasi sinkronisasi | Batas kesimpulan |
| --- | --- | --- |
| Fase 0 / fondasi | Helper/logger/recorder tersedia; scope opt-in, dedup, allowlist/masking, shutdown fallback, dan bridge legacy lulus suite terkait | Tidak membuktikan deployment atau DB live |
| Viewer Audit Trail | 4 endpoint tersedia, permission `Audit_Trail.View`, filter/query/detail/CSV; suite controller/query/menu lulus | Viewer sengaja dikecualikan dari audit dirinya; tampilan browser belum diverifikasi |
| Auth dan menu dasar | Hook login/password/OTP/logout dan visibility menu tersedia; suite Auth/Menu/Legacy lulus | Tidak mencakup rollout penuh fase 15 |
| PR Stok, implementasi pendahulu | 24 endpoint memakai `recordAudit`; suite 24 endpoint lulus | Mekanisme sendiri, bukan `Module_audit_recorder`; bukan bukti fase 20 selesai |
| Fase 1 batch 1 | 10 endpoint Request Payment memiliki scope; suite 94 skenario lulus | Cakupan batch 1 |
| Fase 1 batch 2 | 10 endpoint tambahan memiliki scope; suite 242 skenario lulus | Cakupan batch 2 |
| Fase 1 batch 3 | 10 endpoint tambahan memiliki scope; suite 282 skenario lulus dengan controller/recorder dan model pencarian asli | Cakupan batch 3; DB bisnis tetap fixture |
| Fase 1 batch 4 | 10 endpoint tambahan memiliki scope; suite 810 skenario lulus dengan controller/recorder dan model asli | Cakupan batch 4; DB bisnis tetap fixture |
| Fase 1 batch 5 (`Request_payment`) | 6 endpoint terakhir memiliki scope (total 46/46); suite 371 skenario lulus dengan controller/recorder dan model asli | Seluruh `Request_payment` selesai; DB bisnis tetap fixture |
| Fase 1 `Approval_request_payment` | 4 endpoint memiliki scope (4/4); suite 60 skenario lulus dengan controller/recorder dan model asli | Seluruh `Approval_request_payment` selesai; DB bisnis tetap fixture |
| Fase 1 `Record_request_payment` | 5 endpoint memiliki scope (5/5); suite 57 skenario lulus dengan controller/recorder dan model asli | Seluruh `Record_request_payment` selesai; DB bisnis tetap fixture |

Setelah penyelesaian Fase 1, `Request_payment.php` memiliki **46 scope endpoint**, `Approval_request_payment.php` memiliki **4 scope endpoint**, dan `Record_request_payment.php` memiliki **5 scope endpoint** (total **55/55 endpoint Fase 1**). Pemeriksaan per metode terhadap snapshot pra-batch 5 (`pre_batch5_methods.json`) membuktikan hanya 6 metode endpoint batch 5, helper `_get_spk_penawaran_data`, dan helper `auditDbStatus` yang berubah pada `Request_payment.php`, sementara 52 metode lainnya tidak berubah. Hook legacy pada modul lain tidak dijadikan dasar menganggap rollout modul selesai.

## 2. Fase berjalan dan belum dikerjakan

- **Fase 1 (Selesai — 55/55 endpoint):**
  - `request_payment`: 46/46 selesai (batch 1–5).
  - `approval_request_payment`: 4/4 selesai (`index`, `get_data_pending`, `detail`, `save_decision`).
  - `record_request_payment`: 5/5 selesai (`index`, `get_data_record`, `get_data_record_legacy`, `detail`, `export_excel`).
- **Fase 2 (Pekerjaan berikutnya — 0/51 endpoint baseline):** `pembayaran_material`, `request_mutasi`, `pengajuan_rutin`. Belum dimulai; wajib baca ulang kode aktual dan rekonsiliasi hash sebelum eksekusi.
- **Fase 3–19:** rollout audit belum dikerjakan berdasarkan cakupan recorder/manifest yang diverifikasi. Analisis perilaku bisnis lengkap setiap fase belum terverifikasi.
- **Fase 20:** verifikasi akhir belum selesai; sebagian regresi fondasi/PR Stok sudah tersedia, tetapi seluruh rollout belum selesai.

## 3. File dan kondisi working tree

**Dibuat dalam sesi sinkronisasi ini:**

- `docs/implementation-plan.md`: rencana hasil rekonstruksi, urutan fase, dependensi, kriteria selesai, sisa batch, serta ketidakpastian.
- `docs/task-progress.md`: checkpoint utama berbasis kondisi kode dan hasil pemeriksaan, menggantikan kebutuhan mengandalkan ingatan percakapan.

**File sesi implementasi Fase 1 (batch 3, batch 4, batch 5, `Approval_request_payment`, `Record_request_payment`) setelah sinkronisasi:**

- Diubah: `application/modules/request_payment/controllers/Request_payment.php`, `application/modules/request_payment/models/Request_payment_model.php`, `application/modules/request_payment/tests/Batch2_test.php`, `application/modules/approval_request_payment/controllers/Approval_request_payment.php`, `application/modules/approval_request_payment/models/Approval_request_payment_model.php`, `application/modules/record_request_payment/controllers/Record_request_payment.php`, `application/modules/record_request_payment/models/Record_request_payment_model.php`.
- Dibuat: `application/modules/request_payment/tests/Batch3_test.php`, `application/modules/request_payment/tests/Batch4_test.php`, `application/modules/request_payment/tests/Batch5_test.php`, `application/modules/approval_request_payment/tests/Audit_test.php`, `application/modules/record_request_payment/tests/Audit_test.php`, `docs/audits/phase-1-request-payment-batch-3.md`, `docs/audits/phase-1-request-payment-batch-4.md`, `docs/audits/phase-1-request-payment-batch-5.md`.
- Diperbarui untuk kontinuitas: `docs/implementation-plan.md`, `docs/task-progress.md`, `docs/audits/active-menu-audit-2026-10-10.json`, `docs/audits/audit-rollout-checkpoint.md`. Rollout metadata ketiga modul Fase 1 diperbarui; discrepancy baseline modul lain tidak direbaseline.
- Tidak melakukan commit, operasi yang membuang perubahan, migration, penulisan DB bisnis, atau pengujian browser. Working tree tetap belum commit.

**Delapan file tracked sudah termodifikasi sebelum sinkronisasi**, masih belum commit:

- `application/config/autoload.php`
- `application/helpers/app_helper.php`
- `application/libraries/Menu_generator.php`
- `application/modules/aktifitas/models/Aktifitas_model.php`
- `application/modules/request_payment/controllers/Request_payment.php`
- `application/modules/request_pr_stok/controllers/Request_pr_stok.php`
- `application/modules/users/controllers/Users.php`
- `application/modules/users/libraries/Auth.php`

**File audit pendukung sudah tersedia sebelum sinkronisasi:** `AGENTS.md`; `application/helpers/audit_trail_helper.php`; `application/libraries/Audit_logger.php`; `application/libraries/Module_audit_recorder.php`; modul `application/modules/audit_trail/` (controller, model, view, README, dua migration SQL, delapan suite termasuk Integration); `application/modules/request_payment/tests/Audit_test.php` dan `Batch2_test.php`; `application/modules/request_pr_stok/tests/Audit_test.php`; asset viewer audit; serta laporan/manifest dalam `docs/audits/`.

Ada banyak file untracked lain di working tree. Asal, pemilik, dan progres pekerjaan yang tidak terkait audit **belum terverifikasi**; jangan mengatribusikannya ke rollout ini atau membuangnya.

## 4. Keputusan teknis yang dipertahankan

- **Recorder opt-in per endpoint:** menghindari pencatatan otomatis modul yang belum dianalisis dan menjaga cakupan batch. Helper audit global tersedia; recorder tidak diautoload.
- **Writer terpisah dari transaksi bisnis:** penulisan audit tidak ikut rollback dan kegagalan audit tidak menggagalkan bisnis. Logger menangani kegagalan secara nonblocking.
- **Satu penyelesaian audit per scope:** explicit completion dan dedup mencegah duplikasi; shutdown fallback mencatat request yang terputus ketika masih memungkinkan.
- **Logging legacy dipertahankan:** tujuan/nilai balik history dan aktifitas tetap dipertahankan; bridge menunda pencatatan ketika scope recorder memiliki request yang sama.
- **Metadata terbatas:** recorder membatasi allowlist 50 key, list 100 item, string 512 karakter, dan payload 24 KiB; masking melindungi data sensitif. Hindari alasan bebas, isi upload, dan rincian pribadi.
- **Write mengikuti hasil transaksi:** Request Payment dan Approval Request Payment memeriksa begin/query/transaction/commit, mencatat keberhasilan sesudah commit, dan memakai pesan kegagalan generik. Query error dikumpulkan; approval ganda ditangani untuk menghindari detail yatim.
- **Perilaku bisnis yang sudah ada dipertahankan:** read kosong tetap sukses; no-op checker/payment dicatat dengan jumlah 0; kegagalan sebagian upload opsional dapat menghasilkan audit gagal tanpa mengubah respons bisnis lama. Item petty cash berbasis dokumen tetap diizinkan; ID sumber diperlukan untuk item periodic.
- **PR Stok tetap memakai `recordAudit`:** implementasi yang sudah teruji menjadi dasar berikutnya, bukan sasaran refactoring sinkronisasi.
- **Manifest lama dipertahankan sebagai baseline historis:** discrepancy dicatat di sini supaya inventaris tidak diam-diam dianggap mutakhir. Dokumen utama baru memisahkan bukti terkini dari laporan lama.
- **Batch 3:** enam read mencatat jumlah baris (pencarian request menghitung baris yang benar-benar lolos filter), empat write mencatat sukses setelah commit terkonfirmasi. Query/write gagal tetap diingat meskipun operasi berikutnya berhasil.
- **Hasil generator jurnal pengembalian dibuat eksplisit:** sumber hilang/error/insert gagal membatalkan approval; jurnal existing tetap dilewati tanpa duplikasi; nilai nol tetap memakai skip existing. Rumus debit/kredit, mapping COA, staging `tr_jurnal`, serta fallback enrichment company dipertahankan.
- **Pencarian payment dan model Fase 1 mengembalikan statistik melalui argumen referensi opsional:** digunakan pada `search_payment_list`, `excel_payment_list`, `get_data_req_payment`, `get_summary_cards`, `copy_to_payment`, `list_added_req_payment`, `list_all_request_payment`, `Approval_request_payment_model::get_data_pending`, `Record_request_payment_model::get_data_record`, dan `Record_request_payment_model::get_data_record_legacy` (beserta helper internal `trackAuditDbError`) untuk mempertahankan bukti error query pertama lintas koneksi (`db`, `consultant`, `hris`) sebelum query berikutnya menghapusnya.
- **Format failure dipertahankan:** `jurnal_save.save` boolean, penolakan `.save` angka, pengembalian dan write batch 4/5/`save_decision` `.status` angka. Scope tidak menyalin alasan penolakan (`reject_reason`, `alasan`), nilai pencarian bebas (`search[value]`), nama/rekening, supplier/bank bebas, atau keterangan jurnal.
- **Batch 4 write dan seleksi kosong:** `save_approval_checker_consultant` dan `save_approval_consultant` memvalidasi dokumen sumber consultant serta memeriksa `trans_begin`, setiap `update`/`insert`/`delete`, `trans_status`, dan `trans_commit`. `added_pilih_data` dan `reset_choosed_req_payment` menggantikan `trans_complete()` implisit dengan pemeriksaan eksplisit. `save_request_payment` mempertahankan perilaku no-op saat `tr_added_req_payment` kosong (`outcome => 'empty_selection'`, `processed_count => 0`), memvalidasi dokumen sumber tiap cabang tipe, membatasi `document_ids` maksimal 100 item, dan mencatat audit gagal apabila `copy_to_payment()` gagal.
- **Batch 5, `Approval_request_payment`, dan `Record_request_payment`:**
  - `copy_to_payment` dan `reject_req_payment` memvalidasi keberadaan dokumen sumber pada setiap cabang tipe sebelum transaksi dan memverifikasi `trans_begin`/`trans_status`/`trans_commit`.
  - Delegasi timbal-balik `print_cash` ↔ `print_direct_payment` berbagi union allowlist key (`document_id`, `jenis_pr`, `tipe`, `delegated_to`) sehingga satu scope aktif diselesaikan secara akurat oleh metode tujuan tanpa duplikasi event.
  - `auditDbStatus` dan `trackAuditDbError` memeriksa `is_object($conn)` (bukan `method_exists($conn, 'error')`) agar kompatibel dengan test double berbasis `__call()`.
  - `Approval_request_payment::save_decision` memvalidasi permission `Approval_Request_Payment.Manage`, status header `pending`, daftar `decisions`, alasan wajib untuk item `rejected`, serta memverifikasi seluruh `update`/`insert`/`insert_batch` dan `trans_commit()` sebelum mencatat audit sukses dengan `approved_count`, `rejected_count`, `document_ids` (dibatasi 100), dan `payment_ids` (dibatasi 100).
  - `Record_request_payment` melacak error query pada seluruh cabang resolusi rekening bank (`resolve_bank_info`) dan pembuat (`resolve_request_by`) pada `detail` serta `export_excel`, dan menyelesaikan audit `export_excel` sebelum `save('php://output')` / `exit` tanpa menghasilkan event ganda saat proses berhenti normal.
  - Karena seluruh 46 endpoint `Request_payment` kini telah terinstrumentasi, pemeriksaan batas opt-in pada `Batch2_test.php`, `Batch4_test.php`, `Batch5_test.php`, `approval_request_payment/tests/Audit_test.php`, dan `record_request_payment/tests/Audit_test.php` memverifikasi bahwa instansiasi controller (`new Controller()`) tidak mengaktifkan scope audit secara otomatis.

## 5. Ketidaksesuaian inventaris dan masalah tersisa

Semua 72 file controller baseline ditemukan. **58 hash cocok dan 14 berbeda** saat sinkronisasi awal. Penyebab/waktu perubahan tidak seluruhnya terverifikasi; perbedaan ini bukan klaim bahwa file diubah dalam sesi sinkronisasi.

Controller berbeda hash saat sinkronisasi awal: `accessories`, `alokasi`, `app_pr_stock`, `approval_request_payment`, `expense`, `incoming_stok`, `pembayaran_material`, `penerimaan_pph_23`, `price_ref_barang_stok`, `price_sup_barang_stok`, `record_request_payment`, `unit`, `unit_packing`, `users`.

Hash SHA-256 aktual untuk cakupan utama setelah penyelesaian Fase 1:

| Controller | SHA-256 | Hubungan dengan manifest |
| --- | --- | --- |
| `request_payment` | `956b4a03c006af1d2076f395da9e118ad3112770c3b0f8c24e2b4df72fed5409` | Hash setelah batch 5; 46/46 metode selesai; rollout manifest diperbarui |
| `request_pr_stok` | `3f61a0ceb9c9f93f180054adccbfa2912d959987c8454b7f0d29718c86aafac4` | Cocok; 24 metode tersedia, nomor baris manifest sudah tidak sesuai |
| `audit_trail` | `3a5e2b18ddff5b3a9d05ca8d84094d3c9ad35ea3b02058cf81fccd4080534c1b` | Cocok; 4 metode tersedia, dikecualikan dari self-audit |
| `approval_request_payment` | `20512fa49e8037846b3cb7525804074452c83d0736066af36f09f9d8c57a849f` | Hash setelah instrumentasi Fase 1; 4/4 metode selesai; rollout manifest diperbarui |
| `record_request_payment` | `3e7d9e5ae5e6cdd4cba142710f1433b346863b766e8889a043643b51094922c8` | Hash setelah instrumentasi Fase 1; 5/5 metode selesai; rollout manifest diperbarui |

**17 metode baseline tidak ditemukan sebagai deklarasi metode pada controller aktual:**

| Controller | Metode |
| --- | --- |
| `alokasi` | `review_upload`, `get_pending_alokasi`, `approve_data`, `delete_pending_data`, `update_pending_data` |
| `price_ref_barang_stok` | `get_data`, `approval`, `process_approval`, `view` |
| `price_sup_barang_stok` | `get_data`, `edit`, `view`, `save_data`, `delete_data`, `history`, `get_history_data`, `get_evidence_modal` |

**6 metode public tidak tercantum pada baseline:** `invoicing::_render_status_invoice_non_kons`, `invoicing::_render_action_invoice_non_kons`, `price_ref_barang_stok::add`, `price_sup_barang_stok::update_kurs`, `unit::get_detail`, `unit_packing::get_detail`. Klasifikasi helper/route belum terverifikasi; jangan langsung menambahnya sebagai endpoint rollout.

Reinventarisasi wajib sebelum fase 6/13 dan sebelum controller dengan hash berbeda diimplementasikan. Ketidaksesuaian ini tidak membatalkan bukti 55 endpoint Fase 1 yang teruji, tetapi jumlah global endpoint baseline tidak boleh dianggap cakupan aktual final. Hitungan 58/14 di atas merupakan hasil sinkronisasi awal.

Keterbatasan dan risiko lain:

- Kondisi DB/menu live tidak diperiksa pada sesi ini. Catatan historis tentang schema `db_sendigs_gl_ss` yang tidak tersedia serta parent checker/management 276 dan `payment_jurnal_list` yang tidak aktif **belum diverifikasi ulang**.
- Migration idempotency dan isolasi writer MariaDB memiliki laporan pengujian historis; tidak dijalankan ulang saat sinkronisasi. Deployment/migration produksi tidak dapat dinyatakan selesai.
- SQL interpolation, mapping COA, dan concurrency penentuan ID legacy belum dinilai tuntas; upload dapat meninggalkan file setelah rollback. Jangan menganggap risiko ini telah diperbaiki hanya karena suite audit lulus.
- Kegagalan writer/proses yang dihentikan paksa dapat kehilangan audit. Batas schema IP `varchar(15)`/charset `utf8mb3` dan status legacy yang tidak eksplisit tetap perlu evaluasi.
- Aksi UI yang tidak mengirim request backend tidak terjangkau scope endpoint. Backfill, retensi, dan before/after seluruh data belum diimplementasikan dalam cakupan yang terverifikasi.

## 6. Pengujian dan validasi sinkronisasi

Runtime: `C:/xampp74/php/php.exe`. **10 suite lulus saat sinkronisasi awal, exit code 0:**

| Suite | Hasil / cakupan |
| --- | --- |
| Audit Trail `Logger_test.php` | PASS: metadata, masking, status, isolated writer |
| Audit Trail `Recorder_test.php` | PASS: scope, defer, dedup, allowlist, aktor, real shutdown |
| Audit Trail `Legacy_test.php` | PASS: tujuan legacy dan return |
| Audit Trail `Auth_test.php` | PASS: login/password/OTP/logout dan dedup |
| Audit Trail `Controller_test.php` | PASS: permission, detail hilang, CSV, rendering backend |
| Audit Trail `Query_test.php` | PASS: query CodeIgniter dengan SQLite in-memory |
| Audit Trail `Menu_test.php` | PASS: visibility berbasis permission |
| Request Payment `Audit_test.php` | PASS: 94 skenario batch 1 |
| Request Payment `Batch2_test.php` | PASS: 242 skenario batch 2 |
| PR Stok `Audit_test.php` | PASS: 24 endpoint |

Lint PHP **25 file relevan lulus**. `git -c core.fsmonitor=false diff --check` lulus. Tokenisasi metode/scope dan pemeriksaan SHA-256 membandingkan semua 72 controller baseline.

Tidak ada pengujian browser, DB live, migration, maupun `Integration_test.php` MariaDB pada sesi ini. Mutation test dari laporan batch 2 tidak diulang karena akan memodifikasi kode. Full PHPUnit repository tidak dijalankan; README mencatat kendala kode PHP 8 union type terhadap runtime PHP 7.4, tetapi kegagalan tersebut tidak direproduksi pada sesi ini.

Snapshot SHA-256 107 file relevan dibandingkan sebelum dan sesudah kedua dokumen dibuat: **seluruh hash tidak berubah**. Cakupan mencakup controller baseline, delapan file tracked termodifikasi, AGENTS, fondasi audit, asset viewer, modul viewer, suite Request Payment/PR Stok, dan laporan audit lama. Pemeriksaan akhir `git diff --check` kembali lulus; hanya dua dokumen utama baru yang ditulis dalam sesi sinkronisasi.

## 7. Langkah selanjutnya

1. Seluruh Fase 1 (**55/55 endpoint**) telah selesai (`Request_payment` 46/46, `Approval_request_payment` 4/4, `Record_request_payment` 5/5) dan checkpoint diperbarui.
2. Saat melanjutkan rollout, baca `AGENTS.md`, `docs/implementation-plan.md`, `docs/task-progress.md`, dan kondisi working tree; pekerjaan berikutnya adalah **Fase 2** (`pembayaran_material`, `request_mutasi`, `pengajuan_rutin` — 51 endpoint baseline).
3. Sebelum mengimplementasikan Fase 2, baca ulang controller dan model aktual ketiga modul Fase 2 (khususnya `pembayaran_material` yang tercatat berbeda hash dari manifest baseline), cocokkan daftar endpoint dan alur transaksi, lalu pecah menjadi batch maksimal 10 endpoint per batch controller.
4. Perbarui checkpoint setelah setiap batch selesai atau bila ditemukan keputusan/blocker penting. Jangan mengulang Fase 1 tanpa bukti masalah.

## 8. Validasi batch 3, batch 4, dan penyelesaian Fase 1 (setelah sinkronisasi awal)

**Batch 3:** 11 suite lulus (tujuh suite Audit Trail, Request Payment batch 1 **94**, batch 2 **242**, batch 3 **282** skenario, PR Stok **24** endpoint). Hash controller setelah batch 3: `3f1e5cab12f489729f3b19a896f65a98d03c672bb08f83e6ac9c257af2217ed4`. Hash model setelah batch 3: `e64ee09fee8526c1c25107a1392b0cb1d6b990033deccb75ee4e3e7dd1261bf7`. Lihat `docs/audits/phase-1-request-payment-batch-3.md`.

**Batch 4:** **12 suite lulus:** tujuh suite Audit Trail (Logger/Recorder/Legacy/Auth/Controller/Query/Menu), Request Payment batch 1 **94**, batch 2 **242**, batch 3 **282**, batch 4 **810** skenario, serta PR Stok **24** endpoint. Seluruh proses exit 0. Lint lima file PHP yang dibuat/diubah (`Request_payment.php`, `Request_payment_model.php`, `Batch2_test.php`, `Batch3_test.php`, `Batch4_test.php`) lulus; `git -c core.fsmonitor=false diff --check` lulus. Hash controller setelah batch 4: `f1e2b140976bab1bf052808fa94d6814d339d27847e6ae73df99f3716b714ccf`. Hash model setelah batch 4: `ee5783f459bfd59c2cc445c54129fd85994291ccdd0d698536b183bd8dd9dbcc`. Lihat `docs/audits/phase-1-request-payment-batch-4.md`.

**Penyelesaian Fase 1 (Batch 5 `Request_payment` + `Approval_request_payment` + `Record_request_payment`):** **15 suite lulus (exit 0):** tujuh suite Audit Trail, Request Payment batch 1 **94**, batch 2 **242**, batch 3 **282**, batch 4 **810**, batch 5 **371** skenario, `Approval_request_payment` **60** skenario, `Record_request_payment` **57** skenario, serta PR Stok **24** endpoint. Lint 13 file PHP yang dibuat/diubah lulus; `git -c core.fsmonitor=false diff --check` lulus.

Pemeriksaan metode terhadap snapshot pra-batch 5 (`pre_batch5_methods.json`) membuktikan tepat 8 metode berubah/ditambah pada `Request_payment.php` (`copy_to_payment`, `reject_req_payment`, `download_excel_request_payment`, `print_cash`, `print_direct_payment`, `print_kasbon`, `_get_spk_penawaran_data`, `auditDbStatus`) sementara 52 metode lainnya tidak berubah. Jumlah pemanggilan `$this->beginAudit(` kini **46** pada `Request_payment.php`, **4** pada `Approval_request_payment.php`, dan **5** pada `Record_request_payment.php` (total **55/55 endpoint Fase 1**).

Hash akhir Fase 1:
- `Request_payment.php`: `956b4a03c006af1d2076f395da9e118ad3112770c3b0f8c24e2b4df72fed5409`
- `Request_payment_model.php`: `ae5aa79469322d92fd5240b8b3555ad8a349c68069587271f971bc642ffcb928`
- `Approval_request_payment.php`: `20512fa49e8037846b3cb7525804074452c83d0736066af36f09f9d8c57a849f`
- `Approval_request_payment_model.php`: `881d97deff4be5578121428e701f953aea9853aed3956d41e17068ac44090593`
- `Record_request_payment.php`: `3e7d9e5ae5e6cdd4cba142710f1433b346863b766e8889a043643b51094922c8`
- `Record_request_payment_model.php`: `9828b4888f25c5ab3e6b86cc5f3635f4340bd1a35edae2fa196374eff84302b5`

Lihat rincian lengkap dalam `docs/audits/phase-1-request-payment-batch-5.md`.


## Task aktif terpisah: minus penerimaan Vuca — 2026-10-12
- Selesai: diagnosis kode. process_alokasi menimpa saldo utuh dengan gross - PPh; writer Vuca menyimpan gross 0. Screenshot menunjukkan 0 - 75000 = -75000.
- Aktif: tes regresi controller lalu perbaikan terbatas.
- Belum: lint, regresi dan review diff.
- File: docs/implementation-plan.md, docs/task-progress.md.
- Keputusan: saldo aktual adalah sumber piutang; fallback gross hanya untuk Vuca legacy melalui helper existing. Tidak melakukan koreksi database/jurnal historis.
- Masalah: README dan integration_test v2 tidak sesuai controller aktual (preview_token/locking v2 tidak ada); jangan menganggap dokumentasi lama sebagai bukti implementasi.
- Validasi: penelusuran statis screenshot → process_alokasi → save_invoice_vuca.
- Berikutnya: reproduksi dengan fixture controller tanpa DB, implementasi, verifikasi.

### Hasil task minus penerimaan Vuca — 2026-10-12
- Fase 1 diagnosis, fase 2 implementasi dan fase 3 validasi selesai; tidak mengubah status rollout audit trail.
- File: application/modules/penerimaan_uang/controllers/Penerimaan_uang.php; application/modules/invoicing/controllers/Invoicing.php; application/modules/penerimaan_uang/tests/legacy_vuca_preview_test.php; application/modules/penerimaan_uang/README.md; docs/implementation-plan.md; docs/task-progress.md.
- Perubahan: saldo preview dari saldo aktual, gross fallback Vuca lama pada daftar/preview/snapshot, writer Vuca baru menyimpan DPP sebagai gross. Tidak mengubah saldo/jurnal/database historis.
- Bukti RED: tes controller sebelum fix gagal pada saldo 14925000 pilihan Y. GREEN: tes controller lulus untuk Y/N, saldo utuh/cicilan/selisih <10, gross reguler/Vuca nonzero, daftar, snapshot dan creation.
- Validasi: calculation_test.php dan calculation_test.js modul penerimaan_uang/invoicing lulus; lint 3 file PHP lulus; git diff --check lulus; review diff sesuai scope.
- Keterbatasan: tidak menguji browser atau database live; suite integration v2 tidak dijalankan karena fixture menargetkan preview_token/locking yang tidak ada di controller aktif. Dokumentasi README diberi catatan aktual.
- Risiko existing di luar scope: save masih percaya nominal/saldo/jurnal POST, aturan PPh pembayaran bertahap existing, dan jalur edit invoice Vuca masih bisa menyimpan gross nol (fallback penerimaan menangani gross nol).
- Belum dikerjakan dalam task ini: tidak ada fase implementasi tersisa. Tindak lanjut terpisah bila dibutuhkan: verifikasi data live invoice 038, rekonsiliasi saldo bila sudah tersimpan salah, serta hardening server-side/locking.

## Aktif: pelunasan cicilan 189/STM/2026 — 2026-10-12
- Diagnosis kode selesai: PPh invoice penuh 468180 dimasukkan kembali, menyebabkan 2574990 - (2574990 - 468180) = 468180.
- Audit DB read-only gagal koneksi (READ_ONLY_DB_UNAVAILABLE); data live belum dikonfirmasi.
- Aktif: regresi lalu integrasi sisa PPh pada preview/view/save. Belum: validasi final.
- Keputusan: riwayat jurnal aktual menjadi bukti PPh yang sudah dikreditkan; tidak menganggap semua invoice pernah dibayar otomatis sudah memakai seluruh PPh. Pemetaan ambigu/tidak lengkap ditolak.
- File sejauh ini: docs/implementation-plan.md, docs/task-progress.md, scratch/diagnose_receipt_189.php (read-only).
- Langkah berikutnya: tes gagal kasus pelunasan lalu implementasi terbatas.

### Checkpoint implementasi pelunasan — 2026-10-12
- Fase diagnosis dan implementasi selesai. Fase validasi: suite fokus dan regresi PHP/JS, lint serta diff lulus.
- File berubah: controller Penerimaan_uang.php, model Penerimaan_uang_model.php, view process.php, tests/legacy_vuca_preview_test.php, tests/installment_view_test.js, README.md, docs/implementation-plan.md, docs/task-progress.md.
- Script audit scratch sementara dihapus setelah percobaan read-only gagal koneksi; tidak ada DB mutation.
- Keputusan: gunakan kredit PPh jurnal per invoice/nomor penerimaan, termasuk jurnal belum posted karena transaksi sudah mengurangi saldo. Tolak riwayat ambigu/tidak lengkap, PPh berlebih, atau pilihan PPh berubah. Sisa penyesuaian dibatasi penerimaan pada cicilan kecil.
- Save menghitung nominal sen di server untuk saldo/jurnal/header; hidden saldo, debit bank, kredit piutang/PPh tidak dipercaya. Frontend dan server mempertahankan sen untuk saldo.
- Bukti RED: fixture MINARTA terakhir gagal sebelum fix karena tidak ada remaining_pph=0. GREEN: sisa 0, kredit piutang 2574990 dan PPh 0, debit bank 2574990 meski hidden lama dimanipulasi. Overpayment ditolak sebelum write; desimal terjaga.
- Tes history: PPh sebagian, COA Vuca, Y, invoice lain diabaikan, jurnal hilang/ganda/berlebih, perubahan pilihan ditolak.
- Tes inline view aktual: pelunasan, cicilan pertama/sebagian/kecil, ketik ulang, Vuca, Y dengan admin/desimal. Tidak memakai browser.
- Keterbatasan: tidak membuktikan riwayat DB live invoice 189 karena koneksi tidak tersedia. Save existing belum row lock/revalidasi untuk transaksi paralel; rollback existing belum dimodernisasi. Suite integrasi v2 tidak dijalankan karena kontraknya berbeda dari controller aktual.
- Langkah berikutnya: review final dan penutupan; verifikasi DB/rekonsiliasi historis serta concurrency memerlukan task terpisah bila dibutuhkan.

### Status akhir pelunasan — 2026-10-12
- Ketiga fase task pelunasan selesai dan terverifikasi pada fixture; tidak ada fase implementasi tersisa dalam scope.
- Review final: preview/list memakai saldo aktual; view dan save memakai sisa penyesuaian PPh dari riwayat yang sama; server membentuk nominal jurnal yang seimbang, mengabaikan hidden nominal lama. Total bank dijumlahkan dalam integer sen. Total/kontrol view mempertahankan sen.
- Pengujian final setelah edit terakhir: legacy_vuca_preview_test.php, installment_view_test.js dan calculation_test.js lulus; lint model/view dan git diff --check lulus. Kalkulasi PHP kedua modul, JavaScript invoice, dan lint controller/test lulus pada verifikasi sebelumnya.
- Tidak mengubah database atau jurnal existing. DB live belum terverifikasi karena koneksi tidak tersedia; concurrency/row locking dan rollback existing tetap TODO di luar task ini.
- Langkah berikutnya bila tersedia: cek riwayat invoice 189 pada DB yang terhubung, lalu rekonsiliasi terpisah bila saldo/PPh historis sudah salah.

## Aktif: regresi pembukaan preview — 2026-10-12
- Diagnosis DB read-only selesai via docker exec sendigs_ss; koneksi Windows sebelumnya gagal karena hostname mysql milik jaringan Docker.
- Fase aktif: tes regresi rincian penerimaan nyata tanpa jurnal, lalu fallback rekonstruksi rantai saldo. Belum: validasi akhir model aktual terhadap DB.
- File: docs/implementation-plan.md, docs/task-progress.md; tools/diagnose_receipt.php dibuat (CLI, transaksi READ ONLY, hanya SELECT).
- Keputusan: jurnal kosong seluruh transaksi berbeda dari jurnal sebagian/ambigu; hanya kasus kosong mendapat fallback jika seluruh rantai saldo membuktikan pemakaian PPh.
- Data: invoice189 saldo2574990; detail745/00025-RKN-KRG-X-26 receipt23409000/admin0/sisa2574990; PPh implied468180. Tidak ada mutasi DB.
- Berikutnya: fixture RED, implementasi, tes model pada read-only DB dan checkpoint.

### Status akhir regresi pembukaan preview — 2026-10-12
- Fase diagnosis aktual, perbaikan dan validasi selesai. Tidak ada fase implementasi tersisa dalam scope.
- File berubah: application/modules/penerimaan_uang/models/Penerimaan_uang_model.php; tests/legacy_vuca_preview_test.php; tools/diagnose_receipt.php (baru); README.md; docs/implementation-plan.md; docs/task-progress.md.
- Fix: fallback hanya jika SEMUA jurnal nomor transaksi kosong, bukan sekadar PPh tidak cocok. Rekonstruksi seluruh rantai saldo dari net awal sampai saldo aktual; validasi batas nominal, ID, saldo dan konsistensi bukti jurnal pada transaksi lain dalam rantai.
- Bukti RED: fixture rincian actual tanpa jurnal sebelumnya throws dan menutup preview. GREEN: model sisa PPh0, preview render, save fixture saldo0; nominal lama di form diabaikan.
- Regresi: saldo aktual tidak cocok, snapshot tidak lengkap, nominal negatif, penyesuaian >PPh, dan jurnal sebagian tetap ditolak; rantai beberapa cicilan tanpa jurnal dan urutan ID diacak lulus.
- Validasi akhir: tes legacy controller/history, kalkulasi PHP, inline view JS aktual, kalkulasi/syntax JS lulus; lint model/tool dan git diff --check lulus.
- Validasi DB aktual: docker exec menjalankan model aktual pada READ ONLY consistent snapshot; invoice189 id00278-INV-VIII-26, PPh468180, net25515810, saldo2574990, detail745/00025-RKN-KRG-X-26 receipt23409000/admin0/sisa2574990, jurnal nomor tersebut kosong. Output model: remaining_pph0, adjustment0, reduction2574990, remaining0. Tidak melakukan write.
- Koreksi informasi sebelumnya: DB lokal tersedia melalui container; kegagalan sebelumnya berasal dari hostname mysql yang hanya tersedia di jaringan Docker. PPh lama terbukti melalui rincian saldo, bukan jurnal yang tidak ada.
- Risiko/TODO: penyebab hilangnya jurnal historis belum ditelusuri/backfill; fallback tidak membuat ulang jurnal. Concurrency/locking serta rollback existing tetap di luar scope. Tidak memakai browser atau menyimpan transaksi live.
- Langkah pengguna: tutup modal error lalu buka Process ulang untuk memuat preview baru; riwayat valid invoice189 sekarang diterima model.

### Publikasi GitHub — 2026-10-12
- Permintaan user: push perbaikan pada main. Selesai: commit69621f783b0cb473aa1e337920c80ccdba28ec0e dan push origin/main; ls-remote mengonfirmasi hash identik.
- Delapan file di commit: Invoicing.php, Penerimaan_uang.php, Penerimaan_uang_model.php, process.php, README penerimaan, legacy_vuca_preview_test.php, installment_view_test.js, diagnose_receipt.php. Dokumen checkpoint/rencana gabungan audit dan perubahan modul lain tetap lokal untuk menjaga scope commit.
- Validasi sebelum commit: fixture controller/history dan inline view aktual lulus; lint PHP kedua controller dan model lulus; diff/cached diff --check lulus. Index kosong setelah commit.
- Tidak melakukan deployment/backfill jurnal atau perubahan database.

## Aktif: view jurnal penerimaan kosong — 2026-10-12
- Diagnosis selesai: invoice110 id00104-INV-V-26; detail661; receipt00046/RKN-KRG/VIII/26 punya empat jurnal posted, debit/kredit44100000. Query detail salah memakai ID invoice. COA td markup salah.
- Aktif: regresi controller/render; belum: fix dan validasi akhir.
- File: tools/diagnose_receipt.php diubah agar pilihan PPh mengikuti riwayat atau argumen (tidak selalu N); docs rencana/progress.
- Keputusan: lookup jurnal dengan nomor penerimaan yang sedang dibuka, bukan ID invoice; tidak mencampur cicilan berbeda. Tidak mengubah jurnal/data DB.
- Validasi awal: docker audit read-only berhasil untuk110 dengan pilihanY. Langkah berikutnya: tes RED, perbaikan controller/view dan GREEN.

### Status akhir view jurnal penerimaan — 2026-10-12
- Fase diagnosis, implementasi dan validasi selesai. File: Penerimaan_uang.php (detail lookup), views/detail.php (COA), tests/detail_journal_test.php (baru), tools/diagnose_receipt.php (pilihan PPh riwayat), README.md, docs/implementation-plan.md, docs/task-progress.md.
- Penyebab: detail memakai arr_id_inv untuk tr_jurnal.no_transaksi; writer menyimpan no_surat. COA salah berada di atribut HTML.
- Fix: lookup no_surat + jenis Penerimaan Piutang, termasuk posted; COA menjadi escaped cell text. Tidak menggabungkan jurnal dua penerimaan invoice sama.
- RED: tes controller menemukan list_jurnal kosong pada fixture empat jurnal valid. GREEN: empat jurnal muncul, COA tampil, debit/kredit44100000, receipt lain/type lain tidak masuk, receipt kedua terisolasi, dan data jurnal kosong tidak difabrikasi.
- Validasi: detail_journal_test.php, legacy_vuca_preview_test.php, installment_view_test.js, calculation_test.js lulus; lint controller/view/tool lulus; diff --check lulus; diff scope direview.
- Bukti DB read-only via Docker: invoice110 id00104-INV-V-26, detail661, nomor00046/RKN-KRG/VIII/26, empat jurnal sts1, debit bank44100000 dan kredit piutang44100000; PPh/admin0. PilihanY dari header. Tidak ada write/backfill/jurnal ulang.
- Batas: tidak melakukan browser test/deployment; perubahan baru belum di-commit/push. Risiko riwayat tanpa jurnal tetap ditangani sesuai task sebelumnya; query view tidak membuat jurnal pengganti.
- Langkah berikutnya: buka ulang modal view untuk memuat query baru; push perubahan baru bila diminta.

### Publikasi perbaikan view jurnal — 2026-10-12
- Commit9588cb36fb887334c0ffc3dae26cedb2a131f746 berhasil dipush ke origin/main; ls-remote membuktikan hash remote sama dengan HEAD lokal.
- Lima file scope task: README penerimaan, controller Penerimaan_uang.php, view detail.php, detail_journal_test.php, tool diagnose_receipt.php. Perubahan modul lain tidak ikut commit.
- Verifikasi sebelum push: tes detail/render, legacy receipt, inline view; lint controller/detail/tool; staged diff --check lulus. Index kosong setelah commit.
- Tidak melakukan deployment atau mutasi DB; checkpoint gabungan tetap lokal.

## Aktif: Excel dan impor massal asset — 2026-10-12
- Analisis struktur existing selesai. Sedang: fase1 validator/workbook. Belum: persistence/migration, endpoint/UI, validasi akhir.
- File awal: docs/implementation-plan.md dan docs/task-progress.md.
- Runtime: PHP7.4 Docker tanpa ZipArchive; PHPExcel PCLZip tersedia. Asset/asset_generate InnoDB; audit kode duplikat0, belum memodifikasi DB live.
- Keputusan: kode existing AST-cabangYYYYMM-category-sequenceunit; bulanan mulai bulan perolehan, round rupiah server; master department HRIS/company consultant/costcenter warehouse.
- Pengujian berikut: fixture validator dan XLSX roundtrip, kemudian disposable DB. Tidak browser/push/deploy.

### Fase1 selesai; fase2 persistence — 2026-10-12
- Validator dan workbook dibuat: Asset_import.php, Asset_import_excel.php; tests/import_rules_test.php dan import_excel_test.php.
- Validasi: rules fixture Windows PHP7.4 lulus; Docker XLSX PCLZip roundtrip lulus tanpa warning setelah tidak menggunakan listWorksheetInfo(zip://) dan autofilter legacy.
- Template: tiga sheet, aktif Data Asset, referensi tersembunyi, dropdown bernama, warna/komentar/header freeze, contoh terpisah. Upload preflight ZIP30MB/200entries, XML entity/link eksternal ditolak.
- Fase2 dimulai: Asset_import_store.php dan migration/import_schema.php; token payload disimpan DB (bukan browser/session besar), expiry30menit, GET_LOCK per database/cabang, unique kd_asset, chunk500 jadwal. Belum diuji integrasi DB.
- Batas tambahan: maksimal 10000 baris fisik untuk mencegah workbook sparse berlebihan; nominal per unit maksimal999999999999; nomor grup bulan/kategori maksimal999 sesuai kode existing.

### Fase2 selesai; fase3 integrasi — 2026-10-12
- DB uji disposable dengan struktur asset existing: migration idempotent/duplikasi preflight, ownership user/cabang, expiry, master berubah, nilai per unit/kode/jadwal, trigger gagal jadwal, konflik unique, retry dan dua worker paralel lulus. Database uji dibersihkan; DB live tidak dimutasi.
- Fase3 file: controllers/Asset.php (3 endpoint Add-only, POST nonce, master dari DB), views/index.php, views/import.php, assets/js/asset/import.js.
- UI import hanya diaktifkan bila tabel batch/unique index/InnoDB tersedia. Preview mengirim daftar dan error; save mengirim token+nonce tanpa nominal/baris.
- PHP lint controller/index/import dan JS syntax lulus. Tes controller untuk permission/method/nonce serta eksekusi saved() manual dengan adapter sedang divalidasi.
- Belum: review akhir, variasi XLSX/limits, dokumentasi rollout. Tidak push/deploy/browser.

### Fase3 selesai; review akhir — 2026-10-12
- Permission ketiga endpoint Assets.Add, method/nonce invalid ditolak sebelum DB; tes real saved() existing dengan adapter in-memory lulus untuk Qty2, kode grup berikutnya, nilai/unit dan96 jadwal.
- DB uji batas penuh500 baris/1000 unit/20 tahun menghasilkan240000 jadwal; rollback/conflict/replay/master/ownership/expiry/concurrency tetap lulus, database uji dihapus.
- Query master aktual READ ONLY lulus: kategori3, company7, department27, costcenter0. Template aktual41049 byte; data kosong0baris. Costcenter kosong opsional diterima.
- XLSX roundtrip/native1900+1904/formula/header/5MB/30MB expanded/XMLentity lulus. Guard inflate bounded+checksum juga menolak forged metadata tanpa mengubah library global.
- Mutation test batas1000 unit sengaja dilonggarkan: fixture gagal unit cap; kondisi dikembalikan dan suite lulus.
- Review skill code-review-and-quality dipakai; nilai/formula/master/token/lock/charset ditinjau. Warning konversi DB menggagalkan batch; readDataOnly menghindari pemuatan drawing/style saat upload.
- File dokumentasi baru: application/modules/asset/README-import.md. Belum: penerapan schema lokal setelah semua cek final, verifikasi readiness dan checkpoint akhir. Tidak push/deploy/browser; tidak menyimpan batch asset pada DB lokal utama.

### Status akhir fitur Excel asset — 2026-10-12
- Fase1 validator/workbook, fase2 persistence/migration, fase3 API/UI dan fase4 review/rollout lokal selesai. Tidak ada pekerjaan implementasi scope yang tersisa.
- File: application/libraries/{Asset_import.php,Asset_import_excel.php,Asset_import_store.php}; application/modules/asset/controllers/Asset.php; views/{index.php,import.php}; assets/js/asset/import.js; asset/migrations/import_schema.php; asset/tests/{import_rules_test.php,import_excel_test.php,import_database_test.php,import_controller_test.php}; asset/README-import.md; docs/{implementation-plan.md,task-progress.md}.
- Migration additive lokal db_sendigs_ss berhasil: unique kd_asset dan asset_import_batches; ready=true; assetcount93 sebelum/sesudah,total nilai identik,batch0. Tidak membuat asset/jurnal atau mengubah field data existing.
- Semua fixture lulus: valid/invalid/limit/missingoptional/date/duplicate labels/masterchanged; XLSX active/hidden/dropdown/native1900+1904/formula/header/file5MB/expanded30MB/DTD/forgedsize/checksum/malformedXML; output E_ALL bersih dan error_reporting/errorhandler dipulihkan.
- DB uji disposable: duplicates preflight/idempotent migration, owner/branch/expiry/master recheck, retry, actual trigger schedule failure and unique conflict rollback, two worker parallel different/same tokens, nomor999exhaustion,500rows/1000units/20years menghasilkan240000jadwal. Test dapat diulang setelah schema lokal aktif; disposable clones saja mendapat mutasi dan telah dibersihkan.
- Regresi: saved() real manual via adapter Qty2,96jadwal,kode dan nilai lulus. Ketiga endpoint menuntut Assets.Add; invalid method/nonce ditolak sebelum DB. Lint PHP seluruh15file relevan (PHP10), syntax JS dan tracked diff check lulus; mutation batasunit terdeteksi tes.
- Batas/Risiko: tanpa browser/MSExcel GUI (dropdown diverifikasi struktur XLSX); source asset latin1, warning conversion/truncation rollback; kapasitas kode existing/category/sequence dijelaskan README; timeout dan charset server tujuan perlu disesuaikan bila diperlukan. Master costcenter lokal kosong sesuai sumber form, kolom tetap opsional.
- Berikutnya pengguna: refresh List Assets untuk melihat dua tombol dengan Assets.Add. Rollout lingkungan lain perlu migration CLI sebelum enable; belum commit/push/deploy. Perubahan modul lain tetap dipertahankan.
- Koreksi jumlah lint:11file PHP (3libraries,controller,2views,migration,4tests),1JS dan3docs dalam15file scope. CLI migration membaca config dasar + override environment (CI_ENV) seperti aplikasi, sehingga rollout tanpa config environment khusus juga didukung.
- CLI migration --apply db_sendigs_ss diverifikasi ulang secara idempotent setelah perbaikan fallback config optional; berhasil. Repo ini hanya mempunyai config/development/database.php (tanpa config/database.php dasar). Environment tanpa config berhenti dengan pesan jelas, tidak mencoba DDL.

### Perbaikan download format Excel — 2026-10-12
- Gejala: GET asset/download_import_template menampilkan JSON status0, pesan format gagal dibuat. Log 16:09 hanya pesan exception umum.
- Penyebab terverifikasi: /tmp/sendigs_asset_template.lock dibuat CLI root dengan mode baca saja bagi Apache; fopen mode c pada proses www-data gagal di baris116. Reproduksi generator memakai seluruh master aktual sebagai www-data gagal pada file lock.
- Fix: coba mode c untuk membuat/membuka lock; bila file telah ada dan tidak dapat ditulis, buka mode r lalu ambil flock exclusive. ErrorException sekarang menyimpan pesan PHP asli hanya di log; user tetap menerima pesan umum.
- Verifikasi: script read-only master aktual sebagai www-data berhasil menghasilkan XLSX 41048 byte, readback Data Asset0baris; tidak menulis asset. PHP lint, suite XLSX dan regresi controller menyusul. Tidak push/deploy.
- Validasi akhir perbaikan: PHP lint Asset_import_excel.php lulus; import_excel_test.php roundtrip/formula/limits/malformed XLSX lulus di Docker; import_controller_test.php lulus; git diff --check scoped asset lulus. Uji generator+readback sebagai www-data dengan master aktual lulus, termasuk ketika lock milik root. User cukup refresh dan klik Download Format Excel kembali.

## Aktif: keluarkan Cost Center dari modul Asset — 2026-10-12
- Analisis selesai: field ada di modal tambah/edit/view; tambah memuat warehouse, edit/view memuat ms_costcenter; AJAX list_center hanya dipakai modal tambah; saved/edit membaca cost_center dari POST. Impor XLSX memiliki kolom/dropdown Cost Center dan preview token server.
- Keputusan: hilangkan input/lookup dan kolom workbook; asset baru mengisi cost_center kosong, edit biasa tidak menyentuh nilai historis. Preview lama dalam TTL tetap dapat disimpan tanpa Cost Center. Schema tidak diubah.
- Sedang fase2; belum validasi. File yang akan disentuh: Asset.php, tiga modal, library impor, view/JS impor, tests, README, docs.

## Selesai: keluarkan Cost Center dari modul Asset — 2026-10-12
- Fase1–3 selesai. Modal Tambah/Edit/View tidak menampilkan Cost Center; endpoint/lookup Cost Center khusus modal dihapus. Saved dan edit penggantian unit baru menulis `cost_center=''`; edit biasa tidak mengirim kolom itu ke UPDATE agar nilai historis tetap ada.
- XLSX dan preview impor memakai delapan kolom A–H tanpa Cost Center. Referensi/dropdown dan validasi master Cost Center dihapus. Writer impor menulis kolom DB kosong, termasuk saat menyimpan token preview lama; workbook lama sembilan kolom ditolak sehingga pengguna perlu download ulang.
- File diubah: `application/modules/asset/controllers/Asset.php`, `views/modal.php`, `views/modal_edit.php`, `views/modal_view.php`, `views/import.php`, `application/libraries/Asset_import.php`, `Asset_import_excel.php`, `Asset_import_store.php`, `assets/js/asset/import.js`, empat tes `application/modules/asset/tests/import_*_test.php`, `application/modules/asset/README-import.md`, dan dua dokumen progres/rencana.
- Validasi: 12 file PHP lint lulus di Docker; `node --check assets/js/asset/import.js` lulus; rules, controller nyata dengan adapter in-memory, XLSX roundtrip/PCLZip, dan DB disposable (migration, transaksi, rollback, konflik, idempotensi, konkurensi) lulus. Test memeriksa field baru kosong, edit tidak mengubah kolom historis, serta file sembilan kolom ditolak. Tidak memakai browser, sesuai instruksi proyek.
- Risiko/TODO: file Excel lama harus diunduh ulang; Cost Center historis masih tersimpan di DB namun tidak ditampilkan pada modal. Tidak ada migration baru atau push GitHub untuk penyesuaian ini. Perubahan lain dalam working tree dibiarkan utuh.
- Pengiriman: commit `b9c21dd8` berisi 16 file implementasi/tes/dokumentasi modul Asset dan berhasil di-push ke `origin/main` pada 2026-10-12. `origin/main` diverifikasi sejajar sebelum push. File modul lain dan dokumen checkpoint gabungan ini tetap lokal, tidak masuk commit. Rollout database tujuan tetap perlu migration yang tercantum di README sebelum fitur impor aktif.

## Alasan reject daftar Pelaporan Petty Cash — 2026-10-13
- Status: analisis, implementasi, dan validasi selesai; tidak ada fase aktif atau tertunda.
- File diubah: application/modules/expense_petty_cash/models/Expense_petty_cash_pelaporan_model.php; application/modules/expense_petty_cash/views/pelaporan/index.php; assets/js/modules/expense_petty_cash/pelaporan.js; docs/task-progress.md.
- Model mengambil alasan_reject existing dan menyertakannya pada data daftar. Renderer hanya menampilkan alasan untuk status reject pada display, di bawah badge, dengan escaping melalui jQuery.text(). CSS terbatas pada tabel pelaporan; mendukung multiline dan pemenggalan teks panjang.
- Validasi: PHP7.4 lint model/view, node --check, git diff --check lulus. Eksekusi renderer dengan stub jQuery/DataTables lulus untuk posisi alasan, escaping HTML, multiline, status lain, alasan kosong/null/missing, serta sort tanpa alasan.
- Batas: tidak menguji browser atau database runtime. Tidak perlu migration; alasan kosong tidak ditampilkan. Tidak commit/push/deploy.
- Berikutnya: refresh daftar pelaporan untuk melihat alasan pada data reject yang telah terisi.

## UI index Pelaporan Petty Cash — 2026-10-13
- Fase analisis, implementasi, validasi selesai; tidak ada fase aktif/tertunda.
- File: views/pelaporan/index.php, assets/css/petty-cash-pelaporan.css (baru), assets/js/modules/expense_petty_cash/pelaporan.js, docs/implementation-plan.md, docs/task-progress.md. Model dari task sebelumnya tetap menyediakan alasan_reject.
- Keputusan: CSS seluruhnya scoped .petty-cash-pelaporan; palet SENDIGS biru/netral dengan warna status semantik. Alasan reject memakai card kecil merah lembut, max-width340px, multiline dan wrapping; bukan badge satu baris agar alasan panjang terbaca.
- Filter fleksibel, tabel angka rata kanan/tabular, status soft badges, Detail/Cetak berlabel, locale Indonesia, empty/loading/error jelas. Perubahan filter reset pagination ke halaman1 untuk menghindari hasil kosong pada halaman lama. URL dan permission submit tetap sama; alasan/status di-escape sebagai teks.
- Validasi lulus: PHP7.4 lint index/model; node --check; diff --check; runtime renderer via adapter jQuery/DataTables untuk card/escaping/multiline/status/kosong, URL detail/cetak, izin Ajukan, reset halaman filter; CSS brace/wrapping check.
- Batas: tanpa browser atau runtime database; tampilan breakpoint/keyboard hanya diperiksa dari markup/CSS. Tidak menambah dependency, migration, commit/push/deploy.
- Berikutnya: refresh halaman pelaporan; tidak ada TODO implementasi yang diketahui.
- Pengiriman UI Pelaporan Petty Cash: commit 07452e84 (4 file implementasi: model/view/CSS/JS) berhasil push origin/main pada 2026-10-13. Remote HEAD diverifikasi sama dengan lokal dan index kosong. Checkpoint/rencana gabungan serta perubahan modul lain tidak ikut commit. PHP/JS lint dan staged diff check lulus. GitHub melaporkan6kerentanan dependency pada default branch (4high,2moderate); belum ditinjau karena di luar scope task ini.


## Multi-attachment kasbon PR Department — 2026-10-13
Fase1 selesai: migration005 dibuat, belum dieksekusi. Fase2 aktif: helper normalisasi/copy sudah lulus test awal (RED helper belum tersedia, GREEN semua file tersalin). Fase3/4 belum selesai.
File: helper kasbon_attachment, migration005, tests/Kasbon_attachments_test.php, kedua dokumen checkpoint.
Keputusan: source PR dibaca DB, JSON multi-file, TEXT nullable; fallback hanya baca, tidak repair massal. File salinan yang sudah tersedia tidak ditimpa untuk menjaga snapshot.
Validasi awal: PHP7.4 standalone normalisasi/copy lulus. Berikutnya: controller dan views, tes integrasi.

Fase2 dan fase3 selesai: Expense controller membaca sumber PR dari DB, salin semua nama valid, guard kapasitas kolom, rollback dengan pesan file, edit tetap snapshot. Helper render digunakan form/detail/approval management/cetak umum/cetak PRDept; endpoint memberi attachments sambil mempertahankan field lama; JS selection mengabaikan response PR lama.
Keputusan tambahan: upload manual tetap dipakai jika PR tanpa dokumen. Migration wajib sebelum deploy; guard menolak JSON yang melampaui varchar lama. Fallback baca PR tanpa update/copy massal.
File tambahan/modifikasi: Expense.php; kasbon_form.php, kasbon_form_detail.php, app_kasbon_manage.php, kasbon_print.php, kasbon_pr_dept_print.php; assets/js/kasbon-attachments.js; tests/Kasbon_attachments_js_test.js.
Fase4 aktif: regression PHP berhasil mencakup save/edit/fallback/normalisasi/copy/render/endpoint; lint PHP dan JS inline berhasil. Reject_test.php existing gagal kasus pertama; kegagalan identik diverifikasi terhadap controller HEAD. Tidak mengubah reject di luar scope. Berikutnya: validasi akhir dan checkpoint final.

### Checkpoint akhir multi-attachment kasbon — 2026-10-13
- Fase selesai:1 dokumentasi/migration,2 helper/simpan,3 seluruh tampilan kasbon PRDept,4 verifikasi terfokus. Tidak ada fase implementasi aktif/tertunda.
- File dibuat: application/helpers/kasbon_attachment_helper.php; application/modules/expense/migrations/005_expand_kasbon_doc_file.sql; application/modules/expense/tests/Kasbon_attachments_test.php; application/modules/expense/tests/Kasbon_attachments_js_test.js; assets/js/kasbon-attachments.js.
- File dimodifikasi: application/modules/expense/controllers/Expense.php; views kasbon_form.php, kasbon_form_detail.php, app_kasbon_manage.php, kasbon_print.php, kasbon_pr_dept_print.php; docs/implementation-plan.md; docs/task-progress.md.
- Perubahan: sumber PRDept dari DB, JSON daftar lengkap, seluruh file disalin, kegagalan rollback JSON message, snapshot edit tetap, manual upload tetap ketika PR tanpa dokumen; satu helper untuk tautan/preview/fallback/escaping; field endpoint lama dipertahankan + attachments; stale AJAX diabaikan.
- Keputusan: TEXT nullable tanpa migrasi massal data lama. Guard metadata menolak JSON melebihi varchar lama. File expense valid diutamakan dan tidak ditimpa; fallback membaca PR hanya saat primary rusak/kosong/hilang. Nama file divalidasi dan realpath dibatasi ke direktori sumber/tujuan; file baru pada kegagalan copy dibersihkan.
- Validasi final: PHP7.4 regression standalone dan node regression renderer lulus;8 file PHP lint lulus; JS asset + inline form/detail/approval syntax lulus; scoped git diff --check lulus. Kasus: first-file-present multi-copy, single/empty/duplicate/invalid/truncated JSON, path traversal, copy destination collision/rollback, forged hidden paths, legacy varchar guard, save/edit/manual upload, endpoint kompatibilitas, fallback tanpa mutasi, missing-file message, image/PDF/other type dan escaping.
- Masalah existing: Reject_test.php gagal transport without audit columns: unexpected JSON result; baseline controller HEAD menghasilkan kegagalan yang sama. Tidak disentuh karena di luar scope.
- Batas: tidak menguji browser/DB live; migration SQL belum dieksekusi. Fallback bisa mengikuti lampiran PR terbaru sehingga bukan pemulihan snapshot historis. File berhasil disalin sebelum kegagalan DB lain dapat tersisa seperti alur sebelumnya; tidak menghapus file milik kasbon lain. Tidak commit/push/deploy.
- Berikutnya: terapkan migration005 pada DB target sebelum deployment, lalu gunakan kode ini. Pemeriksaan live schema/data dan perbaikan Reject existing terpisah.

- Pengiriman multi-attachment kasbon: commit 26440d6d (11 file implementasi/migration/tests/JS) berhasil push origin/main pada 2026-10-13. Remote main diverifikasi sama dengan HEAD lokal; index kosong. Tes regresi PHP/JS dan staged diff check lulus sebelum commit. Dokumen gabungan serta perubahan modul lain tidak ikut commit. Migration005 belum diterapkan ke database. GitHub melaporkan6kerentanan default branch(4high,2moderate), di luar scope task ini.

## Fase 2 Audit Trail dimulai — 2026-10-13
Fase0/1 selesai terverifikasi; Fase2 aktif atas permintaan user. Pembayaran_material18 endpoint sesuai baseline dengan drift bisnis dipertahankan. Batch1 (10 endpoint) sedang grounding/implementasi; batch2 dan request_mutasi/pengajuan_rutin pending. Checklist di phase-2-pembayaran-material-batch-1.md. Pemeriksaan sebelum implementasi15suitePASS/87lintPASS. Tidak commit/migration/DB bisnis/browser. Berikutnya fixture RED untuk batch1, instrumentasi opt-in eksplisit, GREEN dan checkpoint sebelum batch2.

### Fase2 pembayaran_material batch1 selesai — 2026-10-13
10/51 endpoint Fase2 selesai (pembayaran_material10/18). Fixture246skenario + shutdown subprocess PASS;15regression suites PASS;3PHP lint/diffPASS. Controller/model/test/manifest/laporan batch1 serta rencana/checkpoint diperbarui. Recorder opt-in, hasilcommit eksplisit dan query error tidak hilang; rumus/admincharge dipertahankan. Batch2 aktif berikutnya8endpoint; request_mutasi/pengajuan_rutin pending. TanpaDB bisnis/browser/migration/commit.

## Request Mutasi batch1 mulai — 2026-10-13
Aktif:10endpoint batch1 saja, user request. Pembayaran_material18/18 dan Fase0/1 selesai. RequestMutasi SHA cocok baseline; journalaktual ditulis pada koneksi bisnis ke schema target. Checklist dibuat. Baseline5suite lamaPASS, JournalRoutingTest13pass/1fail sebelum perubahan akibat counter simulator direset sementara daftar uniqueness dipertahankan. Tidak mengubah tes lama; tidak DB bisnis/browser. Berikutnya fixture controller/model asli RED lalu hasil audit eksplisit dan verifikasi. Sisa11endpoint request_mutasi dan12pengajuan_rutin pending.

### Penutupan terbaru Request Mutasi batch 1 — 2026-10-13
Batch1 telah selesai (bukan lagi RED/implementasi aktif):394skenario+2shutdownPASS,17suiteauditregresiPASS,5legacyMutasiPASS,4lint/diffPASS. Satu failure simulator JournalRouting identik baseline. Fase2 28/51, sisa23pending; berikutnya RequestMutasi batch2 jika diminta. SHA/line/status manifest diperbarui;11metodepending tidak berubah. Detail lengkap pada checkpoint penutupan di awal dokumen dan laporan phase-2-request-mutasi-batch-1.md. TanpaDB bisnis/browser/migration/commit.

## Pemeriksaan card Sisa Budget petty cash — 2026-10-13
- Selesai: telusuri create/form, get_budget_info/get_budget_terpakai, integrasi pelaporan ke request_payment, dan penyimpanan pembayaran. Tidak ada fase implementasi aktif atau tertunda.
- Temuan: sisa = ms_petty_cash.total_budget - SUM grand_total pencatatan non-reject yang belum terkait pelaporan dengan payment_approve.no_doc = no_pelaporan dan tgl_bayar IS NOT NULL. Tidak ada filter periode bulanan pada rumus.
- Pemicu: pembayaran menyimpan tgl_bayar/status2 pada payment_approve; data baru berlaku setelah commit berhasil. Approval pelaporan membuat request refill, belum membebaskan budget.
- File diubah: docs/task-progress.md saja (checkpoint pemeriksaan); kode aplikasi tidak diubah.
- Validasi: pembacaan kode model/controller/view/JS; graphify-out/graph.json tidak tersedia. Tidak menguji browser, menjalankan suite aplikasi, atau membaca DB live karena scope berupa penjelasan perilaku kode.
- Batas/TODO: rumus mengecek keberadaan tanggal bayar, bukan nominal pelunasan; refill penuh bergantung semua pencatatan terkait memiliki payment pada nomor pelaporan yang sesuai. Kondisi data petty_cash_id9 belum diverifikasi langsung. Berikutnya: tidak ada implementasi yang diminta.

## Pengajuan Rutin: urutan form tambah — 2026-10-14

- Selesai: item yang masih dapat diajukan tampil lebih dahulu; item is_submitted=1 (badge merah/terkunci) di paling bawah, khusus form_type add. Tidak ada fase aktif/pending.
- File diubah: application/modules/pengajuan_rutin/views/input_form.php; checkpoint ini ditambahkan sebagai task terpisah, tidak mengubah status task lain.
- Keputusan: stable partition sebelum rendering memakai status existing, menjaga urutan tiap kelompok dan pasangan nomor baris/input/upload. Berlaku juga setelah tanggal/departemen diganti karena memakai add_detail existing. Form edit, styling, badge, readonly, validasi, controller/model, dan penyimpanan tidak diubah.
- Validasi: Node VM menjalankan add_detail asli dengan callback AJAX fixture: data campuran/status numeric-string, urutan stabil, input/file numbering, badge/disabled, form edit tidak berubah, seluruh available/submitted/kosong dan alert existing PASS. PHP lint dan diff whitespace PASS. Tanpa browser/DB live; tidak membuat tes permanen baru untuk perubahan tampilan terbatas.
- Risiko/TODO: hasil visual belum diverifikasi melalui browser sesuai instruksi project; tidak ada implementasi tersisa. User kemudian mengotorisasi publikasi perbaikan ini ke GitHub; commit ditujukan ke origin/main dengan hanya file form dan checkpoint task ini. Tidak melakukan sinkronisasi branch lain dalam task ini.

### Tambahan urutan jadwal pembayaran Pengajuan Rutin — 2026-10-14

- Selesai: kelompok item available pada form add kini diurutkan menurut jadwal pembayaran paling awal; item submitted tetap di bawah dengan urutan existing. Tidak ada fase aktif/pending.
- File: application/modules/pengajuan_rutin/views/input_form.php dan checkpoint ini. User mengotorisasi commit/push tambahan urutan jadwal ke origin/main pada 2026-10-14, hanya dua file task ini.
- Keputusan: tanggal bulanan memakai bulan periode + hari; tahunan memakai bulan-hari yang ditampilkan. Bandingkan angka bulan/hari (bukan string/tanggal browser) agar hari 1 berada sebelum 10. Tanggal sama mempertahankan urutan awal, jadwal kosong/tidak terbaca di akhir kelompok available. Sorting dilakukan sebelum rendering sehingga nomor baris dan field/upload tetap cocok.
- Validasi: tes runtime Node VM add_detail asli RED sebelum perubahan, GREEN untuk jadwal angka/string, campuran bulanan-tahunan, tanggal sama, jadwal kosong, perubahan bulan periode, item submitted tetap bawah, urutan edit tidak berubah, field/file numbering, kosong/semua submitted. PHP lint dan diff whitespace PASS. Tidak browser/DB live; controller/model/penyimpanan/CSS tidak berubah.
- Berikutnya/TODO: implementasi selesai; hasil visual belum diverifikasi melalui browser sesuai instruksi project. Publikasi tambahan ke origin/main diotorisasi user; tidak ada sinkronisasi branch lain dalam task ini.

## Record Request Payment: Cetak ke Excel — 2026-10-14

- Selesai: grounding, implementasi toolbar dan endpoint ekspor per transaksi, penghapusan Excel Pengajuan dari Action, verifikasi dan dokumentasi. Tidak ada fase aktif/belum dikerjakan.
- File: controller/model Record_request_payment; views/items.php dan index.php; tests/Items_export_test.php (baru), Tabs_client_test.js, Tabs_query_test.php, Tabs_test.php; docs/record-request-payment-excel-2026-10-14.md (baru), request-payment-tabs-manifest.json, implementation-plan.md dan checkpoint ini.
- Keputusan: ekspor semua hasil pencarian memakai query snapshot approved yang sama (length=-1), bukan hanya halaman/PGJ tertentu; TYPE_STRING menjaga teks/leading zeros; audit sukses setelah save writer selesai; partial output dibuang saat exception. Metadata audit hanya format/search_present/row_count/outcome/reason. Endpoint read-only, tidak ada commit/mutasi DB.
- Validasi: client RED kemudian GREEN 75 checks; ekspor XLSX nyata 412 assertions kumulatif + mode save failure PASS; Tabs backend 71, query SQLite nyata16, views46; regresi Record audit57 skenario; Recorder/Logger/Legacy PASS. PHP7.4; tes XLSX memakai upload_tmp_dir scratch karena batas rename ZIP virtual temp Windows sandbox. Bukti/batas bootstrap library legacy dalam laporan; library bersama tidak diubah.
- Pemeriksaan penutupan: lint7 file PHP, Node syntax, parsing manifest JSON, scoped git diff --check dan whitespace kedua file baru PASS. Suite yang sudah lulus tidak diulang karena setelahnya hanya dokumentasi yang berubah.
- Risiko: belum browser/MySQL live; memori ekspor mengikuti jumlah hasil. Tidak ada TODO implementasi, migration/dependency baru, commit/push/deploy. Berikutnya: gunakan tombol toolbar pada tab Per Transaksi (Approved); hasil visual dapat diperiksa user setelah refresh.
- Publikasi diotorisasi user pada 2026-10-14: tujuan origin/main, HEAD awal ee7f1e27 sama dengan remote; index terpisah dan snapshot HEAD+bagian task dipakai untuk menjaga perubahan modul/checkpoint lain tetap lokal. Review kode task dan hasil tes sebelumnya diperiksa; tidak mengulang tes aplikasi karena kode tidak berubah.

# Pembatasan kelompok List Request Payment - kandidat publikasi 2026-10-20

- Selesai: validasi server, checkbox/client, pengujian kandidat dan pemilahan task dari pekerjaan lokal lain. Tahap publikasi dilaksanakan melalui commit terpisah pada dasar masing-masing branch development dan main, tanpa merge branch atau force push.
- Kode: controller/model pembayaran_material, view list_request_payment.php, assets/js/pembayaran_material/payment_selection.js. Tes mandiri: Selection_fixture.php, Selection_test.php dan Selection_client_test.js pada modul pembayaran_material; dokumentasi plan/checkpoint ini.
- Keputusan: tipe sama dan status NULL consultant sama; string kosong termasuk bukan NULL, nomor consultant tidak perlu sama. Data diambil dari database, tidak mempercayai browser. Lock pengguna sebelum perubahan pilihan/reset; audit satu hasil setelah commit berhasil. Validasi simpan sebelum upload/penulisan bisnis. Kegagalan penulis audit tidak mengubah hasil bisnis.
- Pemilahan: hanya helper audit yang diperlukan endpoint fitur disertakan. Instrumentasi lama pada endpoint lain serta Batch1/Batch2 lokal tidak disertakan. Guard simpan disesuaikan terhadap implementasi asli branch; perilaku bisnis lainnya dipertahankan.
- Validasi kandidat development/main: masing-masing PHP Selection 98 skenario PASS, Node Selection_client 27 pemeriksaan PASS; lint dan whitespace diperiksa sebelum commit. Meliputi endpoint langsung, sumber hilang, NULL/kosong, batch query, pagination, pemulihan pilihan, error query/transaksi/commit, save sukses, dan audit writer gagal.
- Batas: tanpa browser/DB operasional; konkurensi database nyata belum diuji. Tidak ada migrasi/konfigurasi/data operasional. Tidak ada TODO kode fitur ini. Verifikasi remote SHA dicatat pada checkpoint publikasi workspace setelah push.

# Detail barang index Outgoing ATK Household - selesai 2026-10-20

- Fase selesai: (1) tes/query model, (2) kolom index dan render/client, (3) review, validasi akhir dan dokumentasi. Tidak ada fase aktif/pending atau blocker implementasi.
- File diubah: application/modules/outgoing_stok_atk/models/Outgoing_stok_atk_model.php, application/modules/outgoing_stok_atk/views/index.php, docs/implementation-plan.md, docs/task-progress.md.
- File baru: application/modules/outgoing_stok_atk/tests/Index_test.php, Index_view_test.php dan Index_client_test.js dalam direktori tests yang sama.
- Perilaku: satu transaksi per baris, kolom Detail Barang sesudah Department; seluruh baris detail nama barang - qty_order dua desimal Indonesia - satuan unit tampil tanpa pemotongan. Qty Unit header dan tombol modal detail dipertahankan. CSS pembungkus terbatas pada #example2, overflow horizontal disediakan.
- Sumber detail: warehouse_adjustment_detail dengan accessories.stock_name/id_stock dan ms_satuan.code via id_unit. Satu query batch untuk seluruh transaksi halaman aktif, tidak ada query detail per transaksi. Baris berulang tidak digabung. Referensi barang hilang memakai ID; satuan hilang/deleted memakai '-'; detail kosong memiliki pesan sendiri. HTML di-escape.
- Pencarian nama/kode barang menggunakan EXISTS dan parameter binding; seluruh detail transaksi tetap terlihat walau hanya satu barang cocok. Count total/filtered dihitung terpisah dan memakai transaksi distinct. Wildcard %, _ dan ! dicari literal. Pagination pada header, maksimum 150 sesuai pilihan menu.
- Sorting whitelist sesuai sepuluh indeks tabel baru; Detail/Option tidak sortable dan permintaan indeks tidak valid memakai fallback No Trans. Department/By memakai id_dept/created_by karena label berasal dari HRIS/helper; tidak menambah join lintas database. Penomoran baris mengikuti offset halaman.
- Endpoint read-only gagal dengan JSON error aman ketika query gagal; tidak menampilkan detail kosong palsu. Error transport menarget tbody dan processing #example2 dengan colspan 10. Tidak ada penulis audit baru, mutasi stok, perubahan penyimpanan, atau commit transaksi pada task ini.
- RED terbukti: tes model awal gagal karena fungsi batch belum ada; tes render gagal pada sembilan header lama dan tes client gagal pada handler error grid lama. GREEN akhir: Index_test.php 85 pemeriksaan menggunakan SQLite in-memory, Index_view_test.php 7 pemeriksaan, Index_client_test.js 8 pemeriksaan melalui Node VM/PHP render. Total 100 pemeriksaan PASS.
- Verifikasi tambahan: lint empat file PHP dan satu file JS PASS; syntax semua script inline diperiksa Node; scoped git diff --check dan whitespace file tes baru PASS. Controller dan prefix model (alur/form pemilihan barang) identik dengan sebelum task.
- Cakupan tes: satu/banyak/duplikasi barang, qty pecahan/nol, sumber/satuan hilang atau deleted, XSS, pencarian nama/kode dan karakter khusus, count/pagination, sort/injeksi input, error setiap query, halaman kosong, header duplikat dan batch halaman 150 transaksi.
- Batas verifikasi: tanpa browser atau database operasional/MySQL; query bisnis diuji nyata pada SQLite in-memory, koneksi HRIS/helper user memakai fixture. Tidak ada migrasi/commit/push/deploy atau perubahan modul lain. Tidak ada TODO kode; berikutnya refresh index untuk memakai tampilan baru.
# Keterangan modal detail Outgoing - selesai 2026-10-20

- Selesai: grounding sumber, tes RED, perubahan view, tes GREEN dan validasi. Tidak ada fase aktif/pending atau blocker.
- File diubah: application/modules/outgoing_stok_atk/views/modal_request_edit.php; docs/implementation-plan.md; docs/task-progress.md. File baru: application/modules/outgoing_stok_atk/tests/Detail_view_test.php.
- Keterangan utama berasal dari warehouse_adjustment.note, yang sudah disimpan dari textarea request dan sudah tersedia pada getData modal. Ditampilkan di bawah PIC dengan label Keterangan; catatan per barang tetap berasal dari detail.keterangan.
- HTML di-escape dan newline dipertahankan untuk note utama maupun per barang. Note utama kosong, whitespace, NULL atau field historis tidak tersedia ditampilkan '-'; literal '0' tetap ditampilkan. Teks panjang dapat membungkus.
- Verifikasi: tes RED awal gagal karena note utama tidak muncul; Detail_view_test.php 11 pemeriksaan PASS. Regresi Index_view_test.php 7 dan Index_client_test.js 8 PASS. Lint kedua file PHP dan scoped whitespace PASS. Hasil 85 pemeriksaan query index sebelumnya dipakai kembali karena model/query/dependensinya tidak berubah.
- Tidak mengubah controller, penyimpanan, database, stok atau index. Tidak browser/database operasional/commit/push. Perubahan detail barang index dari task sebelumnya dipertahankan. Tidak ada TODO; refresh halaman lalu buka ulang modal untuk melihat keterangan.

# Publikasi perubahan Outgoing - validasi kandidat 2026-10-20

- Commit ini mencakup detail barang pada index dan keterangan transaksi pada modal Detail Request, beserta empat file tes dan dokumentasi. Tepat sembilan path; tidak mengikutkan perubahan lokal modul lain, konfigurasi atau database.
- Kandidat dibuat dari dasar masing-masing branch development/main, tanpa merge antarbranch. Masing-masing lulus 111 pemeriksaan (85 query, 7 render index, 11 render detail, 8 client), lint PHP/JS dan whitespace sebelum commit.
- Tanpa browser atau database operasional; SQL diuji SQLite in-memory dan client melalui Node VM. Publikasi memakai push atomik tanpa force dan verifikasi SHA remote; hasil akhirnya dicatat pada checkpoint workspace.

# Export Excel Outgoing Stok ATK — 2026-10-26

- Status: fase 1 grounding/tes RED, fase 2 implementasi, fase 3 regresi/review selesai. Tidak ada fase aktif atau tertunda.
- RED model/controller membuktikan method export belum tersedia. GREEN: generator mengambil header/detail per 150 transaksi menggunakan query index yang sama; cache department per export; izin View di endpoint dan tombol di sebelah Add Outgoing.
- Workbook: satu baris per barang, qty numerik, teks eksplisit, header/filter/freeze pane, fallback detail/master, file kosong berheader. Serialisasi ke file sementara selesai sebelum attachment dikirim; file dibersihkan saat sukses/gagal. DB debug kedua koneksi dinonaktifkan sementara dan dipulihkan agar SQL tidak bocor saat gagal.
- Keputusan: export mengikuti pencarian/sorting aktif, seluruh halaman, satu baris per barang; gunakan query index yang sama secara batch 150 transaksi.
- File: controller/model/view index outgoing_stok_atk; tests/Export_test.php dan Export_controller_test.php baru; Index_client_test.js dan Index_view_test.php diperluas; dua kondisi count() di application/libraries/PHPExcel/Writer/Excel2007/Worksheet.php; docs/implementation-plan.md dan checkpoint ini. Dokumentasi lama, specs/AGENTS.md dan pekerjaan lokal lain dipertahankan.
- Validasi modul PASS: Export_test 103 checks termasuk Index_test 85; Export_controller_test 14 (XLSX roundtrip nyata dan filter rule tanpa warning); Detail_view_test 11; Index_view_test 9 dan tanpa View 8; Index_client_test 13. Cakupan: lintas batch, sibling item, wildcard literal/SQL injection, fallback, urutan, kuantitas, formula teks, izin, hasil kosong, kegagalan query/HRIS setelah baris awal, pemulihan db_debug, tidak ada attachment parsial.
- Regresi writer/dependensi PASS: Record_request_payment Items_export_test 412 cumulative assertions real XLSX roundtrip; Audit_test 57 scenarios; Request_payment Batch5_test 371 scenarios; Asset import rules dan Excel PCLZip roundtrip. Tidak ada tes browser/DB layanan eksternal.
- Validasi akhir PASS: lint seluruh PHP yang diubah/ditambah (7 file), Node syntax dan git diff --check scoped. Setelah penyesuaian posisi tombol, render dengan/tanpa View dan client dijalankan ulang dan PASS. Git hanya memberi pemberitahuan normalisasi LF/CRLF. Tidak ada blocker. Batasan: workbook PHPExcel tetap memakai memori sebanding total baris, dan pembacaan batch tidak menyediakan snapshot transaksi saat data berubah bersamaan. Belum commit/push. Langkah berikutnya: siap ditinjau pengguna.
- Publikasi diotorisasi pengguna ke development dan main. Fetch berhasil; tip development 7bab9eef dan main 4685b337. Modul outgoing dan PHPExcel identik antarkedua tip. Kandidat terisolasi: scratch/publish-outgoing-excel-20261026; workspace utama tetap pada development dan perubahan lokal lain dipertahankan. Aktif: validasi kandidat, commit terbatas task, push fast-forward dan verifikasi remote.
- Kandidat main dari 4685b337 tervalidasi: 158 pemeriksaan modul dan regresi Record export412/Audit57, Request Payment371, Asset roundtrip lulus. Kode outgoing dan writer sama dengan kandidat development c58efb4c; dokumentasi main sebelumnya dipertahankan.


## Perapihan print invoice non-konsultasi — selesai 2026-10-30

- Fase selesai: grounding, perbaikan template, validasi lokal. Tidak ada fase aktif atau tertunda.
- Penyebab: company 3/4/5 menetapkan tinggi 200px pada setiap sel detail; cabang lainnya mempunyai spacer kosong 165px.
- File diubah: application/modules/invoicing/views/print_invoice_non_konsultasi.php; docs/implementation-plan.md; docs/task-progress.md.
- Detail kedua cabang memakai tinggi mengikuti isi, padding 5px, line-height 1.3 dan pembungkusan teks panjang; cegah pemisahan satu baris antarhalaman. Spacer kosong setelah detail dihapus. Logo, footer, ekspresi data, format angka dan trigger print dipertahankan.
- Validasi: reproduksi statis sebelum perbaikan membuktikan tinggi 200px; pemeriksaan markup aktif setelah perbaikan PASS untuk kedua cabang, tanpa tinggi tetap/spacer; seluruh urutan variabel/ekspresi data dan number_format identik dengan HEAD. Logo dan window.print tetap sama. Scoped git diff --check PASS.
- Batas: PHP CLI tidak tersedia di PATH/lokasi lokal yang diperiksa, sehingga lint/render PHP belum dijalankan. Tanpa browser/database operasional, tidak ada pengukuran jumlah halaman aktual.
- Branch main; stash development 97736147 tidak disentuh. Konfigurasi database lokal dari permintaan sebelumnya tetap dipertahankan dan tidak masuk commit.
- Langkah berikutnya: pengguna membuka ulang halaman print untuk menilai hasil pada pengaturan kertas/printer yang dipakai; tidak ada TODO kode yang diketahui.

- Publikasi ke main diotorisasi pengguna: commit terbatas pada template print dan dua dokumen task ini, kemudian push fast-forward tanpa force. Review diff dan whitespace PASS; hasil validasi lokal sebelumnya dipakai kembali karena kode tidak berubah. Hasil sinkronisasi remote dan integritas stash diverifikasi setelah push dan dilaporkan pada respons akhir.


### Print invoice satu item — selesai 2026-10-30

- Selesai: penyesuaian template dan validasi statis; tidak ada fase tertunda.
- File: views/print_invoice_non_konsultasi.php pada modul invoicing; docs/implementation-plan.md; docs/task-progress.md.
- Tepat satu detail menambahkan class single-item pada tabel; hanya sel detail pada tabel tersebut mendapat height 200px. Item tetap rata atas sehingga ruang kosong berada di bawahnya. Banyak item tetap ringkas dengan padding 5px dan tinggi otomatis; tanpa spacer tambahan.
- Validasi statis PASS: kondisi jumlah tepat satu, selector tinggi terbatas single-item, dua cabang company memakai class invoice-item, dan ekspresi number_format sama dengan HEAD. Scoped git diff --check PASS.
- Batas: tanpa browser/database; PHP CLI belum tersedia sehingga lint/render belum dijalankan. Tinggi dapat bertambah jika isi satu item melebihi 200px.
- Perubahan masih lokal, belum commit/push. Stash development 97736147 tetap dipertahankan. Langkah berikutnya: tinjau hasil print; tidak ada TODO kode.


### Ruang bawah pada item terakhir — selesai 2026-10-30

- Menggantikan aturan single-item pada penyesuaian sebelumnya: ukur tinggi alami semua baris detail, lalu tambahkan kekurangan menuju area minimum 200px hanya pada sel baris terakhir. Baris awal tetap ringkas; konten yang melebihi minimum tidak dikecilkan.
- File: application/modules/invoicing/views/print_invoice_non_konsultasi.php; application/modules/invoicing/tests/Non_consulting_print_test.js (baru); docs/implementation-plan.md; docs/task-progress.md.
- Pengukuran setelah load menunggu aset; beforeprint mengulang pengukuran mengikuti lebar cetak. Reset tinggi sebelum ukur mencegah akumulasi pada cetak berulang. box-sizing border-box memasukkan padding dalam tinggi sel.
- Fase grounding, implementasi dan validasi selesai; tidak ada fase aktif/pending atau blocker kode.
- Validasi: tes Node VM RED sebelum implementasi, GREEN sesudahnya; cakupan kosong/satu/banyak item, konten melebihi minimum, print berulang, pembungkusan berubah, dan halaman sudah selesai load. Node syntax dan scoped git diff --check PASS; variabel PHP, ekspresi number_format dan kedua cabang detail tetap sama dengan HEAD.
- Batas: tanpa browser/database; hasil pagination visual belum diukur, PHP CLI belum tersedia. Minimum area detail 200px tidak menjamin satu halaman untuk semua isi/pengaturan kertas.
- Masih lokal di main, belum commit/push; stash development 97736147 tetap sama. Langkah berikutnya: tinjau print pada pengaturan pengguna; tidak ada TODO kode yang diketahui.

- Publikasi penyesuaian item terakhir diotorisasi pengguna ke main: commit hanya template print, Non_consulting_print_test.js dan dua dokumen task. Review diff dan whitespace PASS; hasil tes Node VM/syntax sebelumnya dipakai kembali karena kode dan lingkungan tidak berubah. Push tanpa force; sinkronisasi HEAD/origin/main dan ID stash diperiksa setelah publikasi.

## Follow Up Piutang: modal per tahap + No Resi pindah ke tahap 2 (2026-11-11)
- Permintaan: modal Update hanya menampilkan bagian sesuai tahap/tab invoice; input No resi pindah dari bagian 1 ke bagian 2 (Konfirmasi Diterima).
- Keputusan user: tab Semua/FU Terlambat/Close ikut status invoice; resi wajib untuk JNE saat tanggal terima pertama kali disimpan (Driver boleh kosong); tab 3 = Follow Up + Plan Bayar; bagian tahap sebelumnya tetap tampil terkunci (view-only), bukan ringkasan 1 baris (revisi 2026-11-11).
- File: `follow_up_piutang/views/index.php` (`buildForm` render per `STAGE[status]`: belum_kirim=1, dikirim=2, diterima/plan_bayar/close=3; hapus handler rebuild bertahap dan `#resi-req`; cek klien resi JNE di `#btn-save`; hint tab 2), `monitoring_piutang/libraries/Piutang_aging.php` (`validate_ar`: resi wajib JNE hanya saat `tgl_terima` baru tersimpan, data lama tidak diblokir; `lock_saved`: resi terkunci bila terima + resi tersimpan, tidak lagi menunggu FU1), `follow_up_piutang/controllers/Follow_up_piutang.php` (`locks.resi`), `monitoring_piutang/tests/Piutang_aging_test.php` (asersi tahap 1/2 dan kunci resi).
- Keputusan: tahap diturunkan dari status baris (sumber kebenaran sama dengan filter tab di server), bukan dari `f.tab`, sehingga tab Semua/Late konsisten. `save_ar` hanya menimpa kolom yang ada di POST, jadi bagian tak dirender tidak menghapus data.
- Verifikasi (container `sendigs_ss`): `php -l` OK; `Piutang_aging_test` PASS 212; `Piutang_export_test` PASS 15; `node --check` JS view (tag PHP di-stub) OK. Browser belum diuji; belum commit.
- Risiko: invoice JNE di tab 2 yang dulu tanpa resi kini wajib resi saat simpan tanggal terima. Resi yang sudah terisi + terima kini langsung terkunci (sebelumnya setelah FU1).
- Revisi (2026-11-11): FU yang tanggal dilakukannya sudah tersimpan langsung terkunci, tidak bisa dikoreksi (sebelumnya FU terakhir masih bisa dikoreksi). File: `Piutang_aging.php` (`lock_saved` bagian FU 1-4 dan FU tambahan), `Follow_up_piutang.php` (`locks.fu`), `index.php` (badge "terkunci", tanpa "bisa dikoreksi"), `Piutang_aging_test.php` (asersi dibalik/ditambah). Verifikasi: `Piutang_aging_test` PASS 214, `Piutang_export_test` PASS 15, `php -l` OK, `node --check` JS OK. Browser belum diuji. Risiko: salah isi tanggal/keterangan FU tidak bisa diperbaiki dari UI. PIC (nama/telp) tetap bisa dikoreksi sampai plan bayar.

## Report Jurnal tab Pembayaran: No. Transaksi mengikuti `payment_approve.id` (2026-11-11)
- Masalah: di `report_jurnal_all` (Okt 2026, STM) 2 baris Refill Petty Cash menampilkan `id_payment` (BK--1026-0003 / 0002) padahal jurnal menyimpan `id` approval (BK--1026-0074 / BK--1026-0039); jurnal Payment gabungan 6 ID (`BK--1026-0040,0006,0008,0039,0041,0042`) tampil `-` karena report hanya mencocokkan ke `id_payment`.
- File: `jurnal_all/models/Jurnal_all_model.php` (`resolvePayments()` param `$idFallback`: mode report coba `id_payment` dulu, lalu `id` hanya untuk kunci jurnal apa adanya, bukan kunci hasil `report_payment_history.php`; `enrich()`: Refill memakai `id` approval yang ada di token jurnal, voucher masuk `extra_search` agar tetap bisa dicari). Tes: `Query_test.php` (ekspektasi refill + fixture kolom `id_spk_penawaran` yang kurang), `Mixed_payment_metadata_test.php`, `Report_payment_history_test.php`, `Report_payment_mapping_test.php`. Dokumen: `report_jurnal_all/README.md`, `jurnal_all/README.md`.
- Keputusan user: baris Payment gabungan tampil voucher BK--1026-0002; berlaku untuk Report dan tab Pembayaran Jurnal All (satu fungsi `enrich()`).
- Verifikasi: `Query_test` 152, `Mixed_payment_metadata_test` 23, `Report_payment_history_test` 49, `Report_payment_mapping_test` 35, `Payment_mapping_test` 47, `Debt_group_test` 26, `Payment_normalization_test`/`Payment_reference_test` 679+464, `Controller_test` 90, `Dispatcher_test` 46, `Audit_test`, `Legacy_posting_test`, `Petty_posting_test`, `Refill_division_test` PASS. Cek read-only DB development (container, `START TRANSACTION READ ONLY`): 3 baris Okt 2026 = BK--1026-0039 (RPC-2026-0029), BK--1026-0002 (5 dokumen, Cash, Periodik), BK--1026-0074 (RPC-2026-0033); 3 histori ber-mapping dan grup collision tidak berubah.
- Sudah gagal di HEAD (bukan akibat perubahan ini): `Challenger_stress_test` (Expense company 1 -> DBACC_STM), `Invoice_coa_test` (status kelompok), `Periodic_division_test` (fixture tabel), `Mysql_test`/`Debt_posting_test`/`Payment_reference_mysql_test`/`Report_payment_history_readonly` (butuh MySQL, akses root host ditolak), `Challenger_concurrency_tampering_test` (tanpa output).
- Data: COA `6206-*` ditambahkan ke `coa_master` STM (7), VUCA (10), SUSTAIN (10) dari `db_sendigs_gl_ss` agar posting `BK--0926-0005` tidak diblokir "COA Payment tidak tersedia".
- Belum: browser belum diuji; belum commit; format `tr_jurnal.no_transaksi` hulu (daftar ID vs voucher) tidak diubah.

## Report Jurnal tab Pembayaran: No. Jurnal Accounting kosong (2026-11-11)
- Masalah: 3 baris Okt 2026 (dan 2 Refill 24/25 Sep) kolom No. Jurnal Accounting `-`. `tr_jurnal_postings` kosong (0 baris), jadi report jatuh ke `resolveGlMetadata()` yang mencari `japh.no_reff` di DB accounting. Nomor sebenarnya ada di `db_sendigs_ss_stm.japh`, tetapi `no_reff` varchar(25) memotong daftar ID panjang (`BK--1026-0040,BK--1026-00`) sehingga tidak cocok dengan `tr_jurnal.no_transaksi`. Payment (`101BK2600013`, jenis_ap `V`) dan Refill (`101BKA2600008`, jenis_ap kosong) memakai `no_reff` terpotong yang sama; Refill tunggal ditulis dengan nomor RPC (`RPC-2026-0033`, `RPC-2026-0019`).
- File: `jurnal_all/models/Jurnal_all_model.php` `resolveGlMetadata()` bagian 3 (Payment) dan 5 (PCS/Refill): kunci tambahan `substr(no_transaksi,0,25)` bila lebih dari 25 karakter, pemisahan header kembar lewat `jenis_ap` ('V' = Payment, selain itu = Refill), Refill juga dicocokkan lewat nomor `RPC-*` dari `no_referensi`. Tes baru: `tests/Report_accounting_number_test.php` (6 assertion, termasuk Payment tidak meminjam nomor Refill).
- Keputusan user: perbaiki pencocokan di report (bukan backfill `tr_jurnal_postings`, bukan tulis data).
- Verifikasi: cek read-only DB development (container): 15 baris report PAY 2026, nomor terisi untuk 14; `BK--0726-0040` (histori ber-mapping) tetap `-`. Regresi PASS: Metadata 20, Expense_company, Pengembalian_kasbon 21, Report_payment_mapping 35, Report_payment_history 49, Mixed_payment_metadata 23, Payment_mapping 47, Debt_group 26, Debt_division 17, Controller 90, Dispatcher 46, Audit 10, Legacy_posting 198, Petty_posting 113, Refill_division 9, Payment_normalization 464, Expense_division 12.
- Belum: browser belum diuji; belum commit. `BK--0726-0040` tetap `-` (japh STM tidak punya header untuk voucher itu, jurnal Vuca; di luar cakupan).

## Payment List: tampilkan Refill dan Hutang Petty Cash (2026-11-11)
- Masalah: `request_payment/payment_list` search `RPC-2026-0033` kosong. Daftar dibangun dari UNION 6 tabel dokumen (transport, kasbon, expense, periodik, direct payment, non-PO); `payment_approve` hanya LEFT JOIN. RPC-* (sumber `tr_pelaporan_petty_cash`) dan PHP-* (sumber `tr_petty_cash_vuca_sustain`) tidak ada di UNION, jadi 32 refill + 16 hutang di `payment_approve` tidak pernah tampil. Excel memakai UNION yang sama.
- File: `request_payment/models/Request_payment_model.php` (helper privat `payment_list_petty_union()` ditempel ke subquery layar dan Excel; `payment_list_tipe_label()` publik, dipakai layar dan view Excel), `views/payment_list.php` (opsi filter Refill Petty Cash / Payment Hutang Petty Cash), `views/excel_payment_list.php` (label tipe).
- Keputusan user: hanya Refill dan Hutang Petty Cash. RPC hanya status `approved` (reject/draft tidak ikut), tgl_doc = `DATE(approved_on)`; PHP semua status.
- Verifikasi: `php -l` 3 file OK (container). Cek read-only DB development (`START TRANSACTION READ ONLY`, SQL diambil dari file model): total 1263 -> 1320 (+33 RPC approved +24 PHP); search RPC-2026-0033 = 1 baris (Finance, 506250, BK--1026-0003, bayar 2026-10-15); filter tipe refill 33 / hutang 24; jumlah tipe lama tidak berubah; 48 dari 48 baris `payment_approve` RPC/PHP kini terlihat tanpa duplikat (57 baris = 48 ber-voucher + 9 belum diajukan/Open). Tes `request_payment` Audit 94, Batch2 242, Batch3 282, Batch4 815, Batch5 374 PASS.
- Belum: browser belum diuji; belum commit. Dokumen tipe `Cash` (PCH-*, DPM-*; 80 baris di `payment_approve`) masih tidak tampil, sumbernya belum jelas (mis. DPM-2026-00081 tidak ada di `tr_direct_payment`).
- Revisi (2026-11-11): sumber tipe `Cash` ternyata `tr_pr_non_po` (kolom `no_non_po` = `payment_approve.no_doc`; PCH-* dan DPM-*). Cabang ketiga ditambahkan di helper yang sama (diganti nama jadi `payment_list_extra_union()`): `FROM tr_pr_non_po c WHERE c.sts IN ('1','2')` (sts 0 = NON-* belum jadi dokumen bayar, 66 baris, 0 ada di `payment_approve`); `tipe='cash'`, nama `nm_pic`, jumlah `total_pr`, tgl_doc dan keperluan diambil dari `payment_approve` bila ada (fallback `created_date` / "PR Cash - no_pr - jenis_pr"), karena tgl_doc di `payment_approve` memakai tanggal dokumen DPM, bukan tanggal buat PR (31 dari 80 berbeda). Filter tipe `Cash` ditambah di `views/payment_list.php`. Jumlah `payment_approve` = `total_pr` untuk ke-80 baris.
- Verifikasi revisi (read-only DB development): total 1263 -> 1320 -> 1403 (+83 cash); refill 33 / hutang 24 / 6 tipe lama tidak berubah; 80 dari 80 `payment_approve` tipe Cash terlihat, 83 baris = 83 `no_doc` unik (tanpa duplikat), 3 DPM (sts 1) belum diajukan tampil Open; DPM-2026-00081 = Nendi, Rp 200.000, voucher BK--1026-0002, bayar 2026-10-05. `php -l` OK; tes `request_payment` Audit/Batch2-5 diulang.
- Sisa: tidak ada dokumen `payment_approve` yang tak terlihat lagi (RPC 32/32, PHP 16/16, Cash 80/80). Belum diuji di browser; belum commit.

## Report Jurnal: No. Jurnal Accounting histori salah routing (2026-11-11)
- Masalah: baris `DPM-2026-00001` (voucher BK--0126-0001, jurnal `BK--0726-0040`, company 1, Jan 2026) tetap `-`. Aturan routing saat ini mengirim company 1 ke ledger VUCA, tetapi header `japh` jurnal itu ada di `db_sendigs_ss_stm` (`101BK2600001`). Skrip pemeriksaan semua Payment sts=1 menemukan 4 voucher serupa: `BK--0726-0040`, `BK--0925-0018`, `BK--0925-0019` (company 1, tersimpan di STM) dan `BK--0825-0002` (company STM/kosong, tersimpan di VUCA). Sisanya cocok dengan routing.
- File: `jurnal_all/models/Jurnal_all_model.php`: logika Payment dipindah ke `fillPaymentNumbers()`; `resolveGlMetadata()` mencatat bucket utama tiap baris, lalu setelah semua bucket diproses mencoba ulang baris PAY yang masih kosong di ledger lain. Hanya baris yang belum punya nomor yang dicoba ulang, jadi baris yang sudah cocok tidak berubah. Tes: `tests/Report_accounting_number_test.php` (8 assertion; fixture dibuat per ledger, tambah kasus header di ledger lain dan kasus tanpa header di mana pun).
- Verifikasi: `php -l` OK; cek read-only DB development: Jan 2026 = `101BK2600001`; 2025: `BK--0825-0002`=`101BK2600003`, `BK--0925-0018`=`101BK2600003`, `BK--0925-0019`=`101BK2600002`; 14/15 baris 2026 terisi (hanya histori tanpa header). Regresi PASS (Metadata 20, Expense_company, Report_payment_mapping 35, Report_payment_history 49, Mixed_payment_metadata 23, Payment_mapping 47, Debt_group 26, Dispatcher 46, Legacy_posting 198, Petty_posting 113).
- Risiko: nomor dari ledger lain bisa salah bila `no_reff` yang sama dipakai dua ledger. Pada data development tidak ada voucher yang ditemukan di dua ledger sekaligus. Belum diuji di browser; belum commit.

## Perbaikan jurnal Payment posted: alat dan dry-run (2026-11-11)
- Tujuan: `tr_jurnal.no_transaksi` posted yang masih berbentuk `payment_approve.id` diganti `id_payment`, berikut `japh`/`jurnal` accounting. Cakupan disetujui: lima kelompok bersih (`BK--0426-0045`, `0626-0019`, `0626-0061`, `0726-0040`, `0826-0075`); `BK--0825-0001` dan kelompok gabungan `BK--1026-0040,...` ditunda. `jurnaltras` tidak diubah (konvensi `no_reff`=id, `no_request`=voucher sudah sesuai).
- File: `jurnal_all/libraries/Payment_posted_repair.php` (baru), `controllers/Payment_reference_cli.php` (mode `repair_posted`), `tests/Payment_posted_repair_test.php` (118 assertion), `docs/payment-posted-repair.md`.
- Keputusan: accounting (`japh`, `jurnal`) berengine MyISAM sehingga tidak ada rollback transaksi; apply memeriksa jumlah baris tiap UPDATE, memulihkan dari backup bila gagal, dan memeriksa ulang semua kelompok sebelum menulis apa pun. `japh` tidak punya kolom `id` (diurutkan memakai `nomor`).
- Temuan saat dry-run pertama ke DB: query `ORDER BY id` pada `japh` gagal di MySQL (kolom `id` tidak ada), sedangkan SQLite diam-diam menerimanya sehingga tes lolos. Diperbaiki, dan tes kini memeriksa SQL yang dikirim ke `japh`; terbukti menangkap bug lama.
- Hasil dry-run (read-only, `db_sendigs_ss`): 5 eligible, 0 skipped. tr_jurnal 47, jurnal 34, japh 5, japh.note 5; digest backup cocok; DB tidak berubah (alias baru 0, tr_jurnal kunci lama masih 47). Manifest dan backup ada di container `/tmp/pr/posted-repair-20261111.json` (sementara, perlu disalin ke lokasi tetap di luar webroot sebelum apply).
- Tes: Payment_posted_repair 118, Payment_normalization 464, Payment_reference 679, Report_accounting_number 8, Report_payment_history 49, Report_payment_mapping 35, Mixed_payment_metadata 23, Payment_mapping 47, Debt_group 26, Metadata 20, Dispatcher 46, Controller 90, Legacy_posting 198, Petty_posting 113 PASS.
- BELUM dilakukan: apply, verify, rollback. Menunggu persetujuan akuntansi, `mysqldump`, dan konfirmasi DB target. Belum di-commit.

### Hasil APPLY perbaikan jurnal Payment posted (2026-11-11)
- Dijalankan atas persetujuan user (akuntansi sudah menyetujui; target `db_sendigs_ss` dikonfirmasi). Backup `mysqldump` sebelum apply di `C:/Users/Febry/.claude/payment-posted-repair/20261111/` (`db_sendigs_ss.sql` untuk tr_jurnal + alias, `db_sendigs_ss_stm.sql` dan `db_sendigs_ss_vuca.sql` untuk japh + jurnal), beserta `posted-repair.json` dan `.backup.json` (manifest, before-image).
- Hasil: 5 kelompok `applied`, 0 skipped. `verify` terhadap backup lulus (groups 5, tr_jurnal 47, japh 5, jurnal 34).
- Pemeriksaan langsung DB: tr_jurnal kunci lama 0, kunci baru 47 (semua sts=1); alias aktif 47; STM japh 4 / jurnal 32 dan VUCA japh 1 / jurnal 2 memakai voucher; japh.note ikut `Payment <voucher>`; jurnaltras tetap 15; tidak ada header japh yatim. Report PAY: 5 baris tampil voucher baru dan No. Jurnal Accounting tetap terisi.
- Rollback bila perlu: `repair_posted rollback` dengan manifest yang sama (mengembalikan dari before-image), atau restore dari dump. Dua kelompok ditunda tetap berbentuk id (`BK--0825-0001`, `BK--1026-0040,...`). Belum di-commit.

### Perbaikan sisa jurnal Refill berbentuk id: kode dan dry-run (2026-11-11)
- Cakupan sesuai plan yang disetujui: tahap 1 Refill posted bersih, tahap 2 Refill pending (hanya `tr_jurnal`). Tahap 3 (dua kelompok gabungan `BK--1026-0040,...` dan `BK--0926-0123,...`, serta `BK--0825-0001`) dan tahap 4 (penulis Refill `Pembayaran_material.php:1852`) tidak dikerjakan; menunggu keputusan.
- File: `jurnal_all/libraries/Payment_posted_repair.php` (tiga batch: `payment`, `refill_posted`, `refill_pending`; guard tambahan: kunci tidak boleh dipakai jenis jurnal lain, voucher harus persis memuat approval di kunci, semua approval bertipe `refill_pettycash`, accounting yang tidak dikelola harus kosong), `controllers/Payment_reference_cli.php` (env `PAYMENT_BATCH`), `tests/Payment_posted_repair_test.php` (257 assertion).
- Keputusan: accounting Refill hanya diubah bila `no_reff`-nya berbentuk daftar id (101BKA2600015, terpotong 25 karakter). Refill tunggal yang di accounting memakai nomor RPC (101BKA2600014 `RPC-2026-0019`, 101BKA2600007 `RPC-2026-0033`) tidak diubah. Refill pending tidak menyentuh accounting sama sekali dan dilewati bila ada catatan accounting.
- Koreksi guard saat dry-run: versi awal menolak semua 8 kelompok karena voucher target kebetulan sama dengan `payment_approve.id` approval lain yang bertipe periodik/transport. `Jurnal_all_model::resolvePayments()` memfilter `tipe=refill_pettycash`, jadi tabrakan itu tidak berbahaya; guard dipersempit menjadi hanya approval Refill. Ada tes untuk kedua arah.
- Hasil dry-run (read-only, `db_sendigs_ss`): `refill_posted` 3 eligible (tr_jurnal 8, jurnal 4, japh 1); `refill_pending` 4 eligible (tr_jurnal 26) dan 1 dilewati (`BK--0826-0046`: voucher `BK--0826-0014` sama dengan id approval Refill lain, RPC-2026-0003, yang sendiri dipakai kelompok `BK--0826-0048,...`). DB tidak berubah (alias baru 0).
- Tes: Payment_posted_repair 257, Payment_normalization 464, Payment_reference 679, Report_accounting_number 8, Report_payment_history 49, Report_payment_mapping 35, Mixed_payment_metadata 23, Payment_mapping 47, Debt_group 26, Metadata 20, Dispatcher 46, Controller 90, Legacy_posting 198, Petty_posting 113, Refill_division 9 PASS.
- BELUM dilakukan: apply kedua batch, backup mysqldump batch ini, penulis Refill. Belum di-commit.

### Rencana tab Pembayaran: Langkah 1-3 selesai, apply belum (2026-11-11)
- Cakupan sesuai plan yang disetujui: tab Pembayaran di Report Jurnal (posted) dan Jurnal All (pending). Payment pending (~67 kelompok), Payment Hutang Petty Cash, `BK--0825-0001`, `BK--0926-0123,...` dan `BK--0826-0046` tidak diubah (alasan di plan).
- Langkah 1, `jurnal_all/models/Jurnal_all_model.php`: fungsi baru `japhByRef()` menggantikan dua filter `jenis_ap` yang berlawanan arah (Payment dan Refill). Payment hanya memakai header `jenis_ap='V'`, Refill hanya yang bukan `V`; header jenis lain tidak dipinjam dan `no_reff` yang punya header tidak jatuh ke tebakan dari tabel `jurnal`. Diverifikasi terhadap seluruh header `japh` STM, VUCA, SUSTAIN: 22 header yang cocok ke jurnal posted tab Pembayaran, hanya 2 (kunci bersama) yang melintasi jenis. Tes `Report_accounting_number_test` 12 assertion.
- Langkah 2, `jurnal_all/libraries/Payment_posted_repair.php`: batch baru `shared` (kunci `BK--1026-0040,...`, Payment 10 baris dan Refill 2 baris, voucher `BK--1026-0002`, 2 header `japh`). Alias dibuat per jenis: baris Payment memuat 5 approval non-refill, baris Refill memuat `BK--1026-0039`, supaya `Payment_reference::resolveAliases()` tidak mencampur approval Refill ke Payment. Guard: tepat satu approval Refill, kunci tidak dipakai jenis lain, jumlah header `japh` per jenis cocok, voucher belum dipakai di mana pun, `jenis_ap` harus satu Payment dan satu Refill. Tes `Payment_posted_repair_test` 405 assertion; dua mutasi (alias tidak dipisah, rollback hanya satu header) terbukti membuat tes gagal.
- Langkah 3, dry-run read-only ke `db_sendigs_ss`: `refill_posted` 3 eligible (tr_jurnal 8, jurnal 4, japh 1), `shared` 1 eligible (tr_jurnal 12, jurnal 8, japh 2), `refill_pending` 4 eligible (tr_jurnal 26) dan 1 dilewati (`BK--0826-0046`). Total yang akan berubah: tr_jurnal 46, jurnal 12, japh 3, alias 46. Digest backup cocok, tidak ada alias untuk kunci-kunci itu, DB tidak berubah.
- Tes: Payment_posted_repair 405, Report_accounting_number 12, Payment_normalization 464, Payment_reference 679, Report_payment_history 49, Report_payment_mapping 35, Mixed_payment_metadata 23, Payment_mapping 47, Debt_group 26, Debt_division 17, Metadata 20, Dispatcher 46, Controller 90, Legacy_posting 198, Petty_posting 113, Refill_division 9, Expense_division 12, Audit 10 PASS.
- BELUM: Langkah 4 (backup dan apply), pemeriksaan halaman Petty Cash setelah apply, Langkah 5 (penulis Refill `Pembayaran_material.php:1852`), commit.

### APPLY tab Pembayaran: refill_posted, shared, refill_pending (2026-11-11)
- Commit `9f3cf9c2` (development, push) dan `8a55f003` (main, cherry-pick) berisi `japhByRef`, `Payment_posted_repair` batch refill/shared, CLI, tes, dokumen. Dijalankan atas instruksi user ("commit dan push ... baru backup dan apply").
- Backup `mysqldump` sebelum apply: `C:/Users/Febry/.claude/payment-posted-repair/20261111b/` (`db_sendigs_ss.sql` = tr_jurnal + alias, `db_sendigs_ss_stm.sql` = japh + jurnal) beserta manifest + `.backup.json` per batch (`*.applied.json` = status setelah apply).
- Apply (container `sendigs_ss`, `PAYMENT_BATCH`, manifest `/tmp/pr4/<batch>.json`): refill_posted applied 3 (tr_jurnal 8, japh 1, jurnal 4); shared applied 1 (12/2/8); refill_pending applied 4, skipped 1 (`BK--0826-0046`, voucher = id approval Refill lain; tetap `id`). `verify` ketiganya cocok dengan dry-run.
- Cek langsung DB: japh `101BK2600013` (V) dan `101BKA2600008` bersama `no_reff=BK--1026-0002`; `101BKA2600015` no_reff `BK--0926-0018`; jurnal 8 dan 4 baris; alias aktif per voucher; join Petty Cash masih menemukan 5 kelompok Refill pending (BK--0826-0029/0030/0031/0032 + 0046).
- Cek model `groups(['tab'=>'PAY'])` (skrip sementara di container, sudah dihapus): posted 15 kelompok, semua Refill yang diperbaiki dan Payment tampil dengan voucher + nomor accounting terisi; pending 151 baris, total tidak berubah.
- Belum: Langkah 5 (penulis Refill `Pembayaran_material.php:1852`), C1/C2 Payment pending, `BK--0825-0001`, `BK--0926-0123,...`, `BK--0826-0046`, Hutang Petty Cash. Rollback: `repair_posted rollback` per batch (urutan terbalik) atau restore dari dump.

### Langkah 5: penulis Refill memakai id_payment (2026-11-11)
- `pembayaran_material/controllers/Pembayaran_material.php:1852`: `no_transaksi` jurnal `Refill Pettycash` kini `$id_payment_paid` (voucher, sama dengan Payment di baris 1814), bukan daftar `payment_approve.id`. `$id_payment_paid` sudah dibuat dan ditulis ke `payment_approve.id_payment` sebelum blok jurnal. `no_request`/`no_reff` accounting (jurnaltras) tidak diubah. `Payment Hutang Petty Cash` (baris 1742/1774) tidak diubah (keputusan terpisah).
- Tes: `pembayaran_material/tests/Batch2_test.php` ditambah assertion (baris Refill di `tr_jurnal` memakai voucher, bukan `PAY-1`, 2 baris tetap tertulis). Mutasi sementara (mengembalikan baris 1852) membuat tes gagal di assertion itu; file dipulihkan.
- Regresi hijau: pembayaran_material Batch1 248, Batch2 581, Journal_validator 43, Journal_validation, Reconciliation 24, Payment_list_grouping, Selection 98; jurnal_all Payment_reference 679, Payment_posted_repair 405, Report_accounting_number 12, Petty_posting 113, Refill_division 9, Payment_mapping 47, Mixed_payment_metadata 23, Controller 90, Legacy_posting 198, Payment_normalization 464.
- Temuan (tidak diubah): `Jurnal_payment_petty_cash_model::_build_base_query` untuk kunci voucher memakai `GROUP BY id_payment` + `SUM(jumlah)` semua approval voucher. Untuk voucher campuran (Refill + non-Refill, mis. BK--1026-0002 atau BK--0926-0017) kolom total halaman Petty Cash akan melebihi nominal Refill. Hanya tampilan; baris jurnal dan posting tidak terpengaruh (posting memfilter no_transaksi + jenis_transaksi). Saat ini kedua voucher itu tidak pending di Petty Cash. Perlu keputusan terpisah.
- Belum: C1 (laporan read-only Payment pending), push commit.

### C1: laporan read-only Payment pending berkunci id (2026-11-11)
- Hanya SELECT (tr_jurnal, payment_approve, tr_payment_paid, alias) dari db_sendigs_ss, dianalisis offline. Tidak ada penulisan DB. Laporan: `C:/Users/Febry/.claude/payment-posted-repair/20261111b/c1-report.md` (+ skrip di `c1/`).
- 43 kelompok pending berkunci id; 0 lolos guard sekarang. 18 hanya terhalang "voucher sudah jadi kunci kelompok pending"; kunci pemegang itu ternyata id approval lain (cocok nominal 16/18). Setelah mengikuti rantai: 9 berujung voucher bebas, dan hanya 6 yang nominal jurnal = nominal approval dan company 7 (BK--0326-0015,..., BK--0426-0044, BK--0426-0054, BK--0426-0072, BK--0626-0029, BK--0626-0023). 2 dengan selisih nominal (BK--0426-0067, BK--0825-0033) butuh bukti; BK--0926-0123,... dikeluarkan.
- Sisanya (company kosong/beda 15, voucher memuat approval lain 6, kunci posted 2, dst.) butuh keputusan data, tidak diperbaiki otomatis.
- Belum: C2 (batch `pending_payment`); tafsiran memakai nominal, wajib dikonfirmasi lewat `Payment_normalization::inventory()`/dry-run. Push commit belum.

### Fix preview Penerimaan Piutang: COA Deposit Customer opsional (2026-11-12)
- Gejala: invoice `151/STM/2026` (WAPU, konsultasi v3, owner STM id 7, alokasi split 5139, bank `1101-02-01`) menampilkan "COA bank/admin tidak tersedia atau ambigu pada accounting tujuan." saat Proses.
- Akar masalah (SELECT read-only ke DB dev remote): `Consulting_receipt::preview()` memanggil `account()` strict untuk `1101-02-01` (ada), `7201-01-04` (ada), `2102-01-02` Deposit Customer (TIDAK ada di `coa_master` STM/Sustain/Vuca/gl_ss). Satu pesan generik menutupi COA mana yang hilang.
- Perubahan: `penerimaan_uang/libraries/Consulting_receipt.php` `account($owner,$code,$fallbackName=null)`: bila COA tidak ada dan fallback diberikan, kembalikan kode + nama bawaan (sama dengan `Kwitansi_deposit_service.php:29-33` dan `Penerimaan_uang.php:1972`); ambigu tetap ditolak; pesan kini menyebut kode COA. Hanya akun deposit memakai fallback; bank/admin tetap wajib.
- Tes: `tests/Account_fallback_test.php` (baru) PASS; `Consulting_receipt_tobe_test`, `Concept_contract_test`, `Deposit_fifo_test`, `Umkm_receipt_journal_test` PASS; `php -l` bersih. Tidak ada tes lain memakai pesan lama.
- Tidak diubah: data `coa_master`. Jurnal deposit hanya terbentuk bila ada deposit dipakai/lebih bayar; bila itu terjadi sementara COA belum ada, posting GL bisa gagal. Opsi data: tambah `2102-01-02 Deposit Customer` ke `coa_master` tiap accounting (keputusan user).

### Feat: List Piutang per Invoice Monitoring Piutang pakai DataTables server-side (2026-11-13)
- Permintaan: tabel di index `monitoring_piutang` pakai DataTables server-side.
- Desain: `Monitoring_piutang::list_data` (GET) memakai `filters()/base()/list_rows()` yang sama dengan `data()` dan Excel, lalu `Piutang_aging::page_rows()` mengurutkan (daftar putih `PAGE_SORT_KEYS`, stabil, natural untuk no invoice) dan memotong halaman (maks 500). Respons: `draw/recordsTotal/recordsFiltered/data/totals`. Pencarian bawaan DataTables dimatikan; kotak Cari, Company, Customer, kartu kategori tetap jadi filter server. `data()` tidak lagi mengirim `rows` (card, rekap, opsi company tetap). Baris TOTAL di `tfoot` = seluruh hasil filter, bukan halaman.
- Batasan: basis tetap dihitung di PHP dari seluruh invoice belum close (umur/kategori/FU bukan kolom SQL), jadi yang berpindah ke server hanya paging/urut/render, bukan SQL LIMIT. Ceiling: pindah ke SQL bila data sangat besar.
- File: `controllers/Monitoring_piutang.php`, `libraries/Piutang_aging.php`, `views/index.php`, `tests/Piutang_aging_test.php`, `README.md`.
- Tes: `Piutang_aging_test` 228 assertion PASS (+7 `page_rows`), `Piutang_export_test` 15 PASS, `php -l` 3 file OK, `node --check` JS view OK. Tidak diuji di browser.
- Belum: uji manual (urut kolom, ganti halaman, filter, klik Detail di baris DataTables); tidak ada konsumen lain dari `data().rows` yang ditemukan di modul ini (follow_up_piutang tidak dicek).

### Fix: Monitoring Piutang ikut batas mulai Follow Up 2026-10-01 (2026-11-13)
- Gejala: total Monitoring (Rp 4.448.090.768,75; 36 diterima + 102 belum diterima) beda dengan Follow Up (41 invoice).
- Akar masalah (SELECT read-only DB dev): `Follow_up_piutang::filtered()` membuang `tgl_invoice < Piutang_aging::TANGGAL_MULAI_FOLLOW_UP`; Monitoring tidak. 98 invoice lama (Rp 2,99 miliar, belum ada tanggal terima) ikut kartu Belum Diterima dan total keseluruhan. Selisih 36 vs 41 sisanya sah: Follow Up memuat 4 belum diterima + 1 lunas belum close, Monitoring hanya invoice bersisa.
- Keputusan user: opsi A (Monitoring memakai batas yang sama).
- Kode: `libraries/Piutang_aging.php` `monitoring_base()` melewati invoice dengan tanggal tidak valid atau `< TANGGAL_MULAI_FOLLOW_UP`; satu tempat, kartu/list/rekap/Excel ikut. `views/index.php`: teks total keseluruhan menyebut batas (bukan lagi "dicocokkan dengan buku besar").
- Tes: `Piutang_aging_test` 231 PASS (+3: batas 09-30 keluar / 10-01 masuk, tanggal kosong keluar, summary tanpa invoice lama); `Piutang_export_test` 15, `Surat_konfirmasi_test` 27 PASS; `php -l` OK. Mutasi (syarat dimatikan) membuat tes baru gagal; dipulihkan.
- Cek DB dev (SELECT): diterima 36 invoice Rp 1.360.182.685,01; belum diterima 4 invoice Rp 98.315.550,00; total Rp 1.458.498.235,01.
- Belum: uji di browser. Invoice lama bersisa (98) tidak lagi terlihat di Monitoring/Excel; bila perlu dipantau, keputusan terpisah (kartu tersendiri).
- Lanjutan (2026-11-13): isian card Total Piutang disamakan dengan Follow Up (keputusan user: 41). `monitoring_base()` tidak lagi membuang invoice lunas belum close; `summary()` menambah `semua` (diterima + belum diterima + lunas belum close; count 41, nominal Rp 1.458.498.235,01) dan `lunas.count`. Persen Lancar/Potensi/Macet kini terhadap `semua`. View memakai `s.semua` untuk card Total. List, rekap, Excel tetap memakai `is_aged` (36 baris), kartu Belum Diterima tetap 4. Tes: `Piutang_aging_test` 235 PASS (ekspektasi basis/pct/company disesuaikan, +assertion `semua`/`lunas`), export 15, surat 27 PASS. Belum diuji di browser.

### Feat: Rekap per Customer Monitoring Piutang pakai DataTables server-side (2026-11-13)
- Permintaan: tab Rekap per Customer belum server-side.
- Desain: `Monitoring_piutang::rekap_data` (GET) memakai `filters()/base()` yang sama, lalu `Piutang_aging::rekap_customer()` + `page_rows()` (parameter baru `$allowed`, daftar putih `REKAP_SORT_KEYS`: customer, count, lancar, potensi, macet, total). Helper `dt_json()/dt_error()` di controller dipakai bersama `list_data`. `data()` tidak lagi mengirim `rekap`; diganti `customers` (nama saja) untuk datalist filter. View: `#mp-rekap` dibuat saat tab pertama dibuka (lebar kolom DataTables butuh tabel terlihat), ikut `load()` saat filter/kartu berubah, klik nama customer tetap mengisi filter dan pindah ke tab list.
- Batasan sama dengan list: basis tetap dihitung di PHP (umur/kategori bukan kolom SQL), yang pindah ke server hanya urut dan paging.
- Tes: `Piutang_aging_test` 238 PASS (+3 `page_rows` rekap: urut total desc, urut invoice + paging, kunci list tidak berlaku); mutasi (`REKAP_SORT_KEYS` dikosongkan) membuat tes gagal, dipulihkan. `Piutang_export_test` 15, `Surat_konfirmasi_test` 27 PASS; `php -l` 3 file OK; `node --check` JS view OK. Tidak diuji di browser.
### Fix: Print kwitansi invoicing tanpa desimal (2026-11-16)
- Selesai: `Invoicing::print_kwitansi` memakai view `print_kwitansi.php`; hapus pengecualian dua desimal consulting versi 3 pada Harga, DPP, PPN, Total Harga, dan kotak Rp. Semua memakai `number_format()` tanpa desimal, mengikuti kwitansi legacy dan VUCA; nilai database tetap.
- File: `application/modules/invoicing/views/print_kwitansi.php`, `application/modules/invoicing/tests/Ui_render_test.php`, `docs/task-progress.md`.
- Tes render diperbarui untuk pembulatan 1000.55 menjadi 1,001; 917.17 menjadi 917; 110.06 menjadi 110; total 1110.61 menjadi 1,111 di dua lokasi. `git diff --check` lulus.
- Validasi publikasi: runtime `scratch/runtime/php74/php.exe` ditemukan; lint kedua file PHP lulus dan `Ui_render_test.php` PASS 385 checks. `git diff --check` lulus. Tidak diuji melalui web sesuai instruksi user.
- Publikasi: user meminta push ke `development` dan `main`; hanya tiga file task ini yang disertakan. File PHP terkait identik pada kedua remote branch sebelum perubahan; workspace lain dipertahankan. Pembulatan tiap komponen dan total dilakukan terpisah mengikuti format lama.

## Pembulatan PPh per item — 16 November 2026

- Grounding selesai: view readonly memakai PPh tersimpan saat load, selector menghitung desimal, perubahan PPN belum menghitung ulang PPh; model/controller masih ceiling bank dan COA selisih. Pendekatan lama digantikan, bukan ditambah aturan kedua.
- Keputusan user: hitung ulang PPh dari jenis saat form dibuka, walaupun berbeda dari nominal bawaan. Rumus/tarif existing tetap; ceiling rupiah per item. Tanpa jenis = 0; PPN/request/admin tidak dibulatkan. Petty cash dan kode legacy dijaga.
- Fase aktif: 1, fondasi hitung integer + tes. Belum: 2 integrasi form/preview/writer dan pelepasan pembulatan bank; 3 regresi/lint/dokumentasi akhir.
- File diubah awal: docs/implementation-plan.md dan docs/task-progress.md. Perubahan workspace lain dipertahankan.
- Validasi awal: pemeriksaan kode dan checkpoint sebelumnya; belum menjalankan tes untuk pendekatan baru. Tanpa browser/DB live.
- Langkah berikut: implementasi helper PPh dan total tervalidasi, lalu tes fondasi. Risiko: payment tetap pecahan bila sumber selain PPh pecahan; kontrol tetap ketat.
- Fase 1 selesai: payment_pph_type/payment_pph/payment_totals pada model memakai integer sen, hitung ulang jenis 21/23 (legacy 1 = 23), normalisasi detail dan tolak PPh berbeda. Legacy 2/PPh 22 mempertahankan nominal tervalidasi karena tarifnya di luar cakupan. Petty cash/refill tetap jalur khusus.
- Validasi fase 1: Payment_rounding_test.php diadaptasi ke PPh dan PASS pada PHP 7.4; lint model PASS. Mencakup batas .01/.99, tepat bulat, PPN, nilai pengajuan berbeda, kosong, multi-item, input invalid dan pecahan non-PPh. File: model dan tes hitung. Fase aktif 2; belum fase 3. Helper pembulatan bank lama sementara masih ada sampai integrasi selesai.
- Fase 2 selesai terverifikasi: form menghitung seluruh item sekali saat ready dan saat jenis/PPN berubah; totals/preview/simpan memakai PPh integer yang sama. Server memeriksa nominal PPh, COA/referensi/nominal jurnal pajak dan total kredit bank sebelum tulis. Baris staging tervalidasi tetap sumber accounting. Konfigurasi PAYMENT_ROUNDING_COA, ceiling bank, baris dan respons pembulatan dihapus; preview_error menggantikan error khusus pembulatan.
- Validasi fase 2: integrasi PPh 70 skenario PASS, tes JS PPh PASS (load/jenis/PPN/multi-item, kontrol ketat, stale preview, invalid input, petty/refill). Batch1 248, Batch2 595, Selection 98, Journal_validator 43, Journal_validation, Selection_client 27 PASS. Fixture diselaraskan agar tipe kosong eksplisit dan contoh PPh legacy 1 memakai rumus 23; cabang audit/rollback/refill tetap diuji. File: constants, controller/model/view, tiga tes pembulatan, Batch1/Batch2/Selection_fixture. Fase aktif 3: review diff, regresi terkait, lint dan checkpoint akhir; belum ada commit/push/browser/DB live.
- Fase 3 selesai: review diff terhadap salinan awal task memastikan hanya pembulatan bank yang diganti; konfigurasi lain, perubahan jurnal sebelumnya dan workspace lain dipertahankan. Tambah integrasi sumber kasbon/transport/periodik/direct payment dengan COA fixture sesuai cabang; mapping PPh transport existing (1106-01-01) dipertahankan. Tes manipulasi mencakup jurnal tetap balance dan bank benar tetapi nominal PPh salah.
- Validasi akhir: tes hitung PPh PASS; integrasi 79 skenario PASS; tes JS PPh PASS; Batch1 248, Batch2 595, Selection 98, Journal_validator 43, Journal_validation, Selection_client 27 PASS; Reconciliation 24, Voucher_repair 19, Coa_completion 17 asersi PASS. Lint sembilan PHP, sintaks JS, dan whitespace PASS. Hasil tes yang dependensinya tidak berubah digunakan ulang; tanpa tes browser/DB live.
- Status akhir: fase 1–3 selesai, tidak ada fase aktif/tertunda. File akhir: application/config/constants.php; controller/model/view pembayaran_material; Payment_rounding_test.php, Payment_rounding_integration_test.php, Payment_rounding_client_test.js; fixture Batch1_test.php, Batch2_test.php, Selection_fixture.php; docs/implementation-plan.md dan docs/task-progress.md. Tidak ada migrasi, perubahan pembayaran selesai, commit/push atau kebutuhan konfigurasi COA pembulatan.
- Keterbatasan: fixture lokal belum membuktikan integrasi schema/data live. Request/PPN/admin pecahan tetap bisa menghasilkan payment pecahan; kontrol tetap harus tepat nol. PPh bawaan 21/23 dihitung ulang saat load sesuai keputusan user, sehingga bisa berbeda dari nilai pengajuan. Tidak ada TODO implementasi tersisa dalam cakupan ini.
- Publikasi diminta user ke development dan main. Grounding remote setelah fetch: development 38b88a8d, main 6bd8881e; tiga file produksi PPh identik di kedua tip. Konfigurasi DB lokal pada constants.php tidak terkait dan tidak disertakan. Perbedaan Payment_reference milik branch dipertahankan. Index awal kosong; paket publikasi akan memakai worktree terisolasi dan dokumen tambahan khusus PPh agar perubahan workspace lain tidak ikut.
- Validasi paket publikasi development dan main PASS: hitung PPh, integrasi 79, Batch1 248, Batch2 595, Selection 98, Journal_validation, Journal_validator 43, Reconciliation 24, Voucher_repair 19, Coa_completion 17, kedua tes JS (Selection 27), lint PHP/JS dan whitespace. Mutasi ceiling PPh di checkout development terdeteksi tes lalu file asli dipulihkan identik. Paket masing-masing 12 file: tiga produksi, tujuh tes/fixture, dua dokumen; constants dan perubahan task lain tidak ikut. Kedua kandidat siap commit/push fast-forward tanpa force; tanpa browser/DB live.

## Filter Company: dropdown grup STM/VUCA/SUSTAIN, aturan tetap per modul (2026-11-17, direvisi)
- Koreksi user: aturan filter mengikuti masing-masing modul, tidak disamakan. Hanya tampilan dropdown yang digrupkan. Invoicing dikembalikan ke versi asli (COMPANY_GROUPS sendiri). Follow Up/Monitoring Piutang tidak berubah (STM 7/6/1).
- Helper di monitoring_piutang/libraries/Piutang_aging.php: ALIAS_GROUPS (STM 7, VUCA 4+1, SUSTAIN 3+6) + COMPANY_NAMES untuk jurnal_expense, report_jurnal_expense, jurnal_payment, request_payment; EXACT_GROUPS (7/4/3, id persis) untuk modul lain. company_ids($v,$rule), apply_company_filter($db,$idCol,$v,$nameCol,$rule). Id lama 7/4/3 dibaca sebagai grupnya.
- Mode exact: report_jurnal_payment, jurnal_/report_jurnal_invoicing, jurnal_/report_jurnal_penerimaan, penerimaan_pph_23, report_actual_plan_tagih, jurnal_payment_petty_cash, jurnal_all (companyMatches). Label request_payment Semua Entitas -> Semua Company.
- Tes PASS: Piutang_aging 250; jurnal_expense dan report_jurnal_expense Query (versi asli), jurnal_all Query/Controller/Mixed/History, request_payment Batch2/5, invoicing Batch1. Tes gagal sebelum perubahan: invoicing List_filter_test, jurnal_all Challenger_stress_test dan Periodic_division_test.
- jurnal_payment_petty_cash dan jurnal_all: grup juga dicocokkan lewat nama company (UPPER nm_company = STM/VUCA/SUSTAIN) karena jurnal petty cash memakai id 5/4/6. Baris bernama STM-Vuca/STM-Sustain tidak cocok grup mana pun di jurnal_all (muncul hanya pada Semua Company).

## Filter Company multi-pilih (2026-11-17)
- Permintaan user: filter Company bisa memilih lebih dari satu (Select2 multiple, kosong = Semua Company, gabungan ATAU). Belum di-push (user minta tunggu). Cakupan: semua modul kecuali petty_cash_vuca_sustain.
- Nilai dikirim sebagai string dipisah koma ("STM,VUCA"); nilai tunggal lama tetap valid. Helper klien: assets/js/company-multi.js (CompanyMulti.init/val/set). Helper server: Piutang_aging::company_list/company_ids/company_values/apply_company_filter/company_match menerima daftar (aturan alias/exact/COMPANY_GROUPS per modul tidak berubah).
- Diubah: follow_up_piutang (index, plan_bayar), monitoring_piutang, invoicing (Invoicing_model::company_ids, controller, view), jurnal_expense/payment, report_jurnal_expense/payment, jurnal_/report_jurnal_invoicing, jurnal_/report_jurnal_penerimaan, report_actual_plan_tagih (2 dropdown + label Excel), penerimaan_pph_23, jurnal_all (JS state + companyMatches), jurnal_payment_petty_cash, request_payment (_apply_company_filter, label export, 2 view), penerimaan_uang laporan (model, view, Xlsx_export label), expense_petty_cash pelaporan (model/controller/view/JS).
- Tes ditambah/diubah: Piutang_aging 264 assertion, jurnal_all Client_test (57; jalur multiple), invoicing List_filter_test dan Ui_render_test (opsi tanpa nilai kosong, IN), Batch1_audit_test (stub company_ids). Cek ad hoc: company_ids invoicing, company_wanted penerimaan_uang.
- Gagal sebelum perubahan (bukan regresi): invoicing integration_test dan List_filter_test (total_nominal_jurnal), jurnal_all Challenger_stress_test dan Periodic_division_test, penerimaan_uang Lookup_bootstrap/Report_penerimaan_serverside/Xlsx_export/integration test. invoicing Consulting_integration_test gagal karena mk_tax_badge (view penerimaan_uang lokal), tidak terkait filter company.
- Belum diuji: tampilan Select2 di browser dan DB nyata; modul tanpa tes otomatis hanya di-lint.

## PHP 8.5.12 di atas main (2026-11-27)

- Selesai: seluruh fase di docs/implementation-plan.md bagian yang sama. Keputusan: dibangun ulang dari `origin/main` 0a4c1800 agar riwayat development tidak ikut ke main; push hanya ke `upgrade/php-8.5`.
- Hasil, file inti, keterbatasan, runbook, dan rollback: docs/php85-release.md.
- Berikutnya (user): siapkan server PHP 8.5.12, UAT, lalu putuskan merge ke `main`.
- 2026-11-28: uji di localhost:8085 menemukan bug yang lolos verifikasi sebelumnya (b87e69ef): `Creation of dynamic property CI_DB_mysqli_driver::$failover` tercetak sebelum header sehingga sesi gagal. Diperbaiki dengan `#[AllowDynamicProperties]` di `system/database/DB_driver.php`; fixture `tools/php85/database.php` dilengkapi kunci konfigurasi asli (smoke gagal tanpa perbaikan, lulus dengan perbaikan). Di-commit dan di-push ke `upgrade/php-8.5`. Login dan alur transaksi belum diuji.
- localhost:8085: compose di `scratch/php85-8085/docker-compose.yml` (checkout utama), override lokal di `application/config/development/` worktree (diabaikan Git).

## Checkpoint 2026-12-18 — Invoicing: alamat amplop tersimpan ke tr_invoicing.address (cherry-pick dari development b3a2e9f7)

- Alamat yang diketik di modal Print Alamat Amplop disimpan otomatis saat Cetak ke `tr_invoicing.address` bila tidak kosong dan berbeda dari yang tersimpan; semua user dengan izin View. Kegagalan simpan tidak membatalkan cetakan; audit hanya mencatat penanda `amplop_tersimpan`.
- Dokumen spesifikasi (INV-R-30, README mockup invoicing) hanya ada di `development`; branch ini tidak memilikinya, jadi tidak ikut.

## Checkpoint 2026-12-18 — Follow Up Piutang: kolom Alamat dan filter Dikirim Via (cherry-pick dari development 2842ad02)

- Kolom Alamat setelah Customer di semua tab dan di Excel (sumber `tr_invoicing.address`, cadangan alamat SPK lalu penawaran non-konsultasi); filter Dikirim Via (Semua / JNE / Driver / Belum dikirim) untuk daftar, hitungan tab, dan Excel (`kirim`, `Piutang_aging::KIRIM_FILTERS`).
- Query `Monitoring_piutang_model::base_sql` branch ini tidak memuat `dihapus` (fitur Penghapusan Piutang hanya di `development`); hanya field `alamat` yang ditambahkan.
## Checkpoint 2026-12-18 — Expense konsep PPh baru ER-R-11..13 (lokal, belum commit/deploy)

- Rencana: `docs/implementation-plan.md` bagian "Expense konsep PPh baru". Fase 1-5 selesai di kode; Fase 6 (uji browser) berjalan.
- Fase 1: `Expense_tax` ditulis ulang (total = Realisasi + PPN, `biaya`, `pphLebihKasbon`, `allocate`; tanpa `pph_mode`/COA beban). Tes `Expense_tax_test.php` 26 PASS.
- Fase 2: migration `010_add_expense_detail_kena_pph.sql` (+ rollback) dijalankan di DB lokal `db_sendigs_ss` saja. Server dev/prod belum.
- Fase 3: kolom Kena PPh di `form_report.php` dan `form.php`; footer baru di `tax_rows.php`; teks cetak di `expense_print.php`.
- Fase 4: `Expense.php`: validasi Kena PPh (`kenaPphValidation`), simpan flag (`setKenaPph`), alokasi (`allocateExpensePph`), jurnal preview dan posting (biaya per item = expense + PPh, Dr 1103-01-15 = selisih − bagian PPh, Cr 1103-01-14 = kasbon − bagian PPh), label lebih kasbon dari PPh di daftar pengembalian.
- Fase 5: `Request_payment_model` tidak lagi menambah baris PPh ditanggung. Payment tidak berubah (guard PPN/PPh ganda sudah ada).
- Keputusan: dokumen lama berpajak tanpa flag Kena PPh dialokasikan ke semua item (hanya berlaku saat jurnal dibuat); `pph_mode` tak dihapus; `tanggung` + PPh ditolak.
- Tes: seluruh tes PHP modul expense dan request_payment dijalankan. Gagal sama di HEAD bersih (baseline, worktree): Query_state, Company_flow, Company_mysql, Rp_transfer. Lainnya PASS (Batch1-10, Expense_report_updated, dst.).
- Uji browser: dilewati atas keputusan user (2026-12-18). Tidak ada tool browser di sesi ini; alur approve, posting Jurnal All, dan tampilan form belum diuji end-to-end.
- FR/NFR spec sudah dirapikan (tanggal, NFR-05). Fase 7 selesai.
- Berikutnya: jalankan migration 010 di dev/produksi sebelum deploy; cek dokumen berpajak yang belum dijurnal; konfirmasi Accounting soal 1103-01-15 vs 1103-01-14; commit hanya bila diminta.

## Checkpoint 2026-12-24 — Jurnal DPM dari PR Stok

- Masalah: `DPM-2026-00139` terjurnal ke `1103-01-04` karena PR Stok jatuh ke fallback PR Departemen.
- Kode: `Stock_dpm_journal.php` (baru), cabang `pr stok` di `Pembayaran_material_model.php`, `tests/Stock_dpm_journal_test.php` (baru).
- Tes: Stock_dpm_journal 10, Batch2 635, Kpph 45, Payment_rounding_integration 91 PASS; `php -l` bersih. Web tidak dites.
- Data production (.107): `tr_jurnal` 12982 dan `db_sendigs_ss_stm.jurnal` 3750 -> `6201-01-03` (SQL fix + rollback di `migrations/*pr_stok_bk_1226_0027.sql`).
- Sudah di `development` dan `upgrade/php-8.5`. Belum: `DPM-2026-00080`: barang Materai Fisik ber-COA `4101-01-08` (pendapatan), perbaiki master sebelum dibayar.

## Checkpoint 2027-01-02: Wajib ganti password setiap 3 bulan (port dari development a82134bc)

- Semua user wajib ganti password begitu fitur naik, lalu setiap lewat 3 bulan. Penjaga di `Admin_Controller` setelah login dan OTP, halaman `users/ganti_password`, aturan `password_kuat` berlaku juga di form Users.
- Beda dengan `development`: form Users memakai layout lama; peta Activity Log tidak dibawa karena belum ada di branch ini, jadi yang tercatat hanya event audit trail tanpa isi password.
- Tes: `Password_expiry_test` dan `Phase15_audit_test` lulus. Belum diuji di browser.
- **Pasang: jalankan `users/migrations/001_password_changed_at.sql` dulu, baru `git pull`.** Kalau terbalik, semua user terkunci di halaman Ganti Password. Migrasi ini belum dijalankan di dev `.106` dan production.
