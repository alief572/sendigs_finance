## Kasbon Expense Report mengikuti pembuat PR (23 Desember 2026)

1. `Expense::kasbonOwnerSql`: kasbon ber-PR milik pembuat PR (`rutin_non_planning_header`, `material_planning_base_on_produksi`, `tran_pr_header` sesuai `tipe_pr`); tanpa PR milik pembuat kasbon.
2. Dipakai di `get_kasbon`, `create_report`, `ownsReportKasbonReferences`. Admin/`finance` dan item pengajuan rutin tidak berubah.
3. Di luar cakupan: daftar expense report, pengembalian, approval. Tanpa migrasi, commit, atau deploy.

## Keamanan PR Departemen `non_rutin` (16 Desember 2026)

1. Fase 0: petakan jalur approval dan pemanggil luar View/Print.
2. Fase 1: paging DataTables lama tersanitasi; endpoint `server_side_non_rutin` dihapus.
3. Fase 2: izin, kepemilikan, status, dan item per PR di server; edit mereset approval (bergantung fase 0).
4. Fase 3: escaping view/PDF/daftar approval, validasi `existing_docs`, hapus `search_by_depart`.
5. Fase 4: `non_rutin/tests/Security_test.php` dan `php -l`. Tanpa migrasi, tanpa uji web/DB.

Keputusan: PR closed/PO/kasbon/non-PO tidak bisa diubah atau diapprove; menyetujui PR sendiri dilarang (kecuali admin); approve cukup View tingkatnya.

## Urutan daftar Monitoring Piutang (15 Desember 2026)

1. `Piutang_aging::sort_invoice`: tanggal invoice, PT (STM, Sustain, lainnya), nomor urut.
2. Dipakai di `list_rows` (tabel dan export). Rekap, Follow Up, dashboard tidak diubah.

## Print lampiran PDF Periodik Full Halaman (A4) — 30 Oktober 2026

Tujuan: Di modul expense/periodik_print, jika attachment berupa PDF, tampilkan berkas PDF tersebut menjadi 1 halaman penuh (A4 utuh, proporsional, per halaman tanpa container iframe terpotong). Pola mengikuti arsitektur yang sudah terbukti pada transport_req_print.php dan assets/js/transport-print.js.

1. Fase 1: Analisis & Spesifikasi Pengujian (RED Test) - Buat unit test Node.js application/modules/expense/tests/Periodik_print_js_test.js.
2. Fase 2: Implementasi Script & View - Buat assets/js/periodik-print.js dan perbarui application/modules/expense/views/periodik_print.php.
3. Fase 3: Validasi & Regresi - Jalankan Periodik_print_js_test.js, Transport_print_js_test.js, PHP lint, Batch1_audit_test.php, dan git diff --check.

Status: Seluruh fase selesai. Kriteria keberhasilan terpenuhi 100%.

## Print lampiran PDF Transport — 26 Oktober 2026

Tujuan: setiap halaman PDF mendapat satu halaman cetak A4 tersendiri, utuh dan proporsional. Semua halaman dan urutan lampiran dipertahankan; tidak mengubah endpoint, database, atau audit.

1. Grounding dan RED: verifikasi route request_payment ke expense/transport_req_print, view iframe 600px, PDF.js lokal, serta regresi audit Batch4. Tambahkan tes Node untuk readiness, multipage, ukuran, urutan, dan failure.
2. Implementasi: render PDF.js lokal berurutan ke canvas; fit area A4 margin 10mm; tunggu PDF dan gambar; cetak otomatis hanya jika semuanya siap; tombol cetak ulang dan pesan/link file gagal.
3. Validasi: tes Node, syntax PHP bila tersedia, regresi audit Batch4, review diff/whitespace; perbarui checkpoint. Tanpa browser/web dan tanpa perubahan pekerjaan lain.

Kriteria selesai: tiap halaman PDF utuh pada halaman terpisah; landscape tidak terdistorsi; tidak mencetak otomatis saat lampiran gagal. Risiko: pengaturan dialog printer dapat mengubah skala/margin; hasil fisik tidak diverifikasi lewat web.

Status: seluruh fase selesai. Tes Node renderer dan syntax JS lulus; lint view PHP lulus; regresi Expense Batch4 lulus (51 fixture scenarios + 1 shutdown subprocess). Renderer memakai canvas 150 DPI dan tinggi area 276mm (sisa 1mm untuk pembulatan cetak). Bukti dan daftar file ada pada checkpoint Transport di docs/task-progress.md. Tidak ada pengujian browser atau cetak fisik.

# Export Excel Outgoing Stok ATK — 2026-10-26

- Fase 1: grounding index, query, PHPExcel dan fixture; tambah tes export (RED).
- Fase 2: generator data memakai query index per 150 transaksi, workbook XLSX dan endpoint berizin View, tombol mengikuti pencarian/sorting aktif.
- Fase 3: tes model/controller/workbook/client, regresi seluruh modul, lint dan whitespace; perbarui checkpoint.
- Kriteria: seluruh hasil lintas halaman, satu baris per barang, teks aman dari formula, qty numerik, fallback master/detail kosong, error aman tanpa file parsial. Tanpa migrasi/dependensi baru atau tes browser.
- Penyesuaian terverifikasi: dua kondisi `count(boolean)` pada writer AutoFilter PHPExcel diperbaiki menjadi `count(array) > 0`; diperlukan agar serialisasi XLSX tidak menghasilkan warning. Regresi writer dengan filter rule nyata dan export/import modul lain wajib lulus.
- Status akhir: seluruh fase selesai; bukti validasi dan batasan dicatat pada checkpoint task 2026-10-26.
- Publikasi diotorisasi pengguna: siapkan kandidat terisolasi dari tip terbaru development dan main, sertakan hanya file task export dan dependensi writer, jalankan regresi kandidat, commit lalu push fast-forward tanpa force; verifikasi hash remote kedua branch.

# Rencana Implementasi Audit Trail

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
- Penutupan: Fase 1–3 selesai; 167 assertions baru, regresi audit/Expense, lint/sintaks/whitespace, registrasi menu idempotent, dan query MySQL read-only PASS. Rincian: docs/jurnal-expense-2026-10-14.md. Tidak ada posting accounting live. Fase 4 selesai sesuai otorisasi user: commit 1f4338959efe405b068e7a788c1d397be7d72466 dipush hanya development memakai index terpisah; SHA remote/dependency diverifikasi, main dan pekerjaan lokal lain dipertahankan.

## Incoming Stok Cash: kode barang opsional — 2026-10-14

Tujuan: master stok valid dapat diterima ketika accessories.id_stock string kosong atau NULL, sesuai aturan bisnis user. Identitas tetap id_material; kode_produk cost book mempertahankan nilai sumber. Hanya model Incoming Cash, tes regresi dan dokumentasi yang berubah; tanpa perubahan Master Barang Stok, schema, helper bersama, data bisnis atau browser. Publikasi Git diotorisasi terpisah pada langkah4.

1. **Fase 1 — regresi RED:** grounding endpoint/query/model/helper dan fixture existing; tambahkan tes kosong/NULL, receipt campuran, master hilang/nama kosong dan rollback barang tanpa kode. Jalankan suite pada schema codex_incoming_test_* terpisah; buktikan kegagalan karena guard kode wajib.
2. **Fase 2 — perbaikan:** hapus hanya syarat empty(id_stock) dari guard model; pertahankan guard nama, nilai kode sumber, approval/outstanding/transaksi/commit/rollback. Selesai setelah seluruh suite Incoming lulus, termasuk konkurensi serta PO/kasbon existing.
3. **Fase 3 — penutupan:** review diff terbatas, PHP lint/whitespace dan perbarui laporan diagnosis/checkpoint. Catat batas verifikasi; tidak save dokumen bisnis aktual.

Dependensi 1 → 2 → 3. Status akhir: seluruh fase selesai; RED sebelum fix, GREEN 138 assertions, form state Node, lint dua file PHP, review diff dan whitespace lulus. Snapshot rollback tes memakai sorting data karena tabel histori harian tidak mempunyai kolom id. Tidak ada TODO implementasi; dokumen bisnis tidak disimpan ulang. Bukti: docs/incoming-stok-diagnosis-2026-10-14.md.

4. **Publikasi Git (diotorisasi user 2026-10-14):** commit/push origin/main hanya model/tes Incoming dan tiga dokumen task. Index terpisah memuat HEAD ditambah perubahan task; plan/checkpoint hanya menyisipkan bagian Incoming agar perubahan task lain tetap lokal. Verifikasi remote SHA sebelum/sesudah push, review staged diff dan pertahankan index/working tree pekerjaan lain. Tidak mengulang tes yang kode/dependensinya identik hasil lulus.

## Koreksi lokasi tab per transaksi — 2026-10-14

Plan user: kembalikan UI request_payment sebelum tab; pertahankan audit/backend existing. Tambah Per Transaksi (Approved) dalam record_request_payment di antara Batch (default) dan Histori Lama. Pakai endpoint snapshot record_items existing, pencarian/entries, View PGJ/Cetak Dokumen/Excel Pengajuan dengan mini-btn existing. Hapus pending-items endpoint dan return context Request yang khusus fitur keliru. Detail dari per-item kembali ke tab Record items; permission hanya Record View.

Fase 1 restore UI Request + cleanup rute/pindah tests; Fase 2 tab Record/items/navigation; Fase 3 validasi/refreshed manifests; Fase 4 scoped commit/push main dan sync tiga modul development via alternate index. Kriteria: Request source view identik baseline 406a0c5f; batch3approved=1row batch/3rows item, rejected/pending/legacy excluded; audit/permission/error/escaping/paging/print/export/navigation benar; regresi/lint/diff PASS; remote tree tiga modul identik. Tanpa migration/browser/DB live writes. Pekerjaan audit lain dan staging paralel dipertahankan.

**Status akhir:** Fase 1–4 selesai; code main d84a73f3, development 8960ab39 terkirim. Tiga tree modul identik/diff remote kosong. Request view sama persis baseline 406a0c5f; Record default Batch + Per Transaksi (Approved) + Legacy. 1.916 regresi, 131 assertions PHP fitur dan 72 checks JS PASS; lint/whitespace PASS. Tanpa browser/DB live/migration; pekerjaan lain dipertahankan.


## Task terpisah: tab Request Payment — 2026-10-14

**Publikasi selesai:** main code 27a11cf5 / development db0e9507 terkirim; seluruh tree tiga modul identik dan diff remote kosong. Commit penutupan hanya dokumentasi. Dependensi minimum ikut tersinkron; perubahan development di luar scope dan pekerjaan lokal lain dipertahankan.

**Publikasi Git (diminta user):** commit/push ke main hanya tiga modul beserta dependensi audit minimum (helper/library/autoload/bridge legacy), tes dan dokumentasi task; perubahan modul lain tetap lokal. Setelah main terkirim, samakan seluruh tree tiga modul pada development dengan main melalui commit terbatas path, termasuk dependensi minimum yang belum tersedia. Pertahankan file development di luar cakupan; tanpa force push. Verifikasi remote SHA dan kesamaan tree tiga modul sebelum selesai.

**Revisi UI tombol terbaru (selesai):** sesuai referensi user, ACTION tab Approval/Record memakai gaya `mini-btn` dari `record_request_payment/views/index.php` (putih, outline, ukuran kecil; View biru muted, Print/Excel slate). Scoped ke tabel baru; grup aksi inline-flex nowrap agar tidak bertumpuk. Fungsi/label/URL tetap; Approval hanya Print. PHP lint, 46 view assertions, 93 client checks, whitespace PASS. Tidak ada perubahan backend atau tes browser.

Rencana disetujui user: tambahkan Request Payment / Approval Request Payment / Record Request Payment dalam `request_payment/index`, tanpa mengubah styling atau komponen Request existing. Approval dan Record satu baris per dokumen; keputusan tetap per PGJ; rejected kembali ke Request dengan histori; legacy tetap di halaman Record lama. Tidak ada migrasi schema atau perubahan proses write.

**Revisi user 2026-10-14 (selesai):** ACTION pada tab Approval di Request Payment hanya Print dokumen sumber. Approve/reject dilakukan di modul Approval Request Payment terpisah. Pertahankan gaya tombol existing, data, permission, dan aksi tab Record. Tes RED sebelum revisi; GREEN client 93 checks, view 46 assertions, PHP/JS syntax serta whitespace PASS; tidak mengulang suite backend yang kode/dependensinya tidak berubah.

1. **Sumber data:** endpoint baru `approval_request_payment/get_data_pending_items` (detail + header pending non-deleted) dan `record_request_payment/get_data_record_items` (snapshot + header done non-deleted). Respons DataTables, pagination/search, permission View masing-masing, audit read aman. Selesai setelah tes status, pagination/search, query failure, permission, writer lulus.
2. **Tab:** tambah markup Bootstrap existing dan panel daftar baru; isi/CSS Request dipertahankan. Load lazy, refresh saat kembali, parameter tab allowlist. Selesai setelah render fixture, sintaks JS, dan perbandingan CSS/isi Request dengan baseline lulus.
3. **Integrasi:** tab Approval hanya Print; proses keputusan di modul terpisah. Detail Record memakai return context fixed internal; permission tombol keputusan di modul Approval sesuai `Approval_Request_Payment.Manage`; halaman lama/export tetap kompatibel. Selesai setelah navigasi/permission/regresi approval dan record lulus.
4. **Penutupan:** seluruh suite Request/Approval/Record dan fondasi audit terdampak, PHP lint, JS syntax, diff whitespace; perbarui checkpoint dan laporan. Tanpa browser, migration, DB bisnis writes, commit/push.

Dependensi berurutan 1 → 2 → 3 → 4. Task ini tidak melanjutkan atau mengubah status rollout audit Fase 2. Baseline perubahan existing disalin ke `scratch/request_payment_tabs_baseline/` untuk membedakan perubahan sesi ini.

**Status akhir 2026-10-14:** Fase 1–4 selesai. Tiga tab/per-doc/permission/navigasi terimplementasi; CSS/markup Request identik baseline. Tes task 142 + 46 + 15 assertions PHP dan 81 checks JS PASS; regresi Fase 1 1.916 skenario dan tujuh suite fondasi audit PASS; lint/diff PASS. Bukti dan keterbatasan: `docs/request-payment-tabs-2026-10-14.md`; manifest endpoint tambahan: `docs/request-payment-tabs-manifest.json`. Belum memverifikasi MySQL live/browser, tidak menjalankan migration/commit/push.

Sinkronisasi: 2026-10-11, WIB. Dokumen ini merekonstruksi rencana dari manifest, laporan implementasi, dan kode aktual; bukan klaim bahwa rencana ini sudah tersedia sebelum implementasi. Checkpoint utama: `docs/task-progress.md`.

## Tujuan dan batas cakupan

Menerapkan audit trail pada endpoint backend modul menu aktif, dengan aktor, aksi, objek, metadata terbatas, dan hasil operasi yang sesuai hasil bisnis. Kegagalan penulisan audit tidak boleh membatalkan transaksi bisnis. Pertahankan permission, respons, dan pola transaksi yang sudah ada; jangan melakukan refactoring di luar kebutuhan audit.

Manifest `docs/audits/active-menu-audit-2026-10-10.json` merupakan baseline historis: 72 controller, dengan Audit Trail viewer dikecualikan dari pencatatan dirinya sendiri dan PR Stok telah diimplementasikan secara terpisah. Jumlah endpoint fase di bawah berasal dari baseline, bukan inventaris live yang sudah diperbarui. Terdapat perbedaan hash dan metode yang perlu direkonsiliasi sebelum fase terkait dimulai.

Sumber verifikasi: kode aktual dan pengujian; checkpoint menyimpan kesimpulannya. Laporan historis dalam `docs/audits/` tetap dipertahankan. Ringkasan 10 Oktober yang menyebut 10/55 endpoint dan batch 2 sebagai pekerjaan berikutnya telah dilewati oleh implementasi batch 2 serta checkpoint 11 Oktober.

Sesi sinkronisasi dokumentasi telah selesai. Pengguna mengotorisasi Fase 1 batch 3 (10 endpoint), batch 4 (10 endpoint), serta 3 batch terakhir Fase 1 (batch 5 `Request_payment` 6 endpoint, `Approval_request_payment` 4 endpoint, dan `Record_request_payment` 5 endpoint). Seluruh **55/55 endpoint Fase 1** kini telah selesai dan terverifikasi pada 2026-10-11 WIB (`docs/audits/phase-1-request-payment-batch-5.md`). Pekerjaan berikutnya adalah **Fase 2** (`pembayaran_material`, `request_mutasi`, `pengajuan_rutin` — 51 endpoint baseline), yang belum dieksekusi dalam sesi ini.

## Kontrak implementasi dan dependensi

- Fondasi: helper `audit_trail`, `Audit_logger`, dan `Module_audit_recorder`; recorder dipakai secara opt-in, bukan autoload untuk semua controller.
- Request Payment menggunakan scope per endpoint, penyelesaian eksplisit, deduplikasi, dan fallback shutdown. Penulisan audit menggunakan koneksi terpisah agar tidak ikut rollback bisnis.
- PR Stok mempertahankan mekanisme `recordAudit` sendiri dengan metadata constructor, deduplikasi, dan fallback shutdown. Jangan menggantinya hanya untuk menyeragamkan arsitektur.
- Pertahankan tujuan dan nilai balik logging legacy; ketika scope recorder aktif, bridge legacy tidak menghasilkan audit ganda.
- Metadata mengikuti allowlist, masking, dan batas ukuran recorder. Jangan memasukkan kredensial, payload bebas, isi unggahan, atau rincian pribadi yang tidak diperlukan.
- Keberhasilan write dicatat setelah transaksi berhasil commit. Penolakan, kegagalan query/transaksi/commit, serta kegagalan sebagian yang sudah dikenali harus tercermin dalam status audit.
- Sebelum setiap batch: baca controller, model terkait, permission, dan alur transaksi; verifikasi endpoint terhadap kode aktual. Maksimal 10 endpoint public per batch controller. Metode public belum otomatis dianggap route yang dapat diakses.
- Urutan rollout fase 1–19 mengikuti rencana yang sudah tercatat. Setiap fase memerlukan fondasi fase 0 dan penyelesaian fase rollout sebelumnya. Ini urutan pengerjaan; dependensi bisnis rinci tiap modul belum semuanya dianalisis dan harus diperiksa saat fasenya aktif.

## Fase, tujuan, dan kriteria keberhasilan

Untuk fase 1–19, kriteria **K**: inventaris endpoint telah diverifikasi; semua endpoint dalam cakupan memiliki audit sesuai hasil bisnis tanpa duplikasi; metadata aman; permission/respons/transaksi tetap sesuai perilaku sebelumnya; pengujian relevan, lint, regresi, dan checkpoint selesai. Keberadaan hook legacy saja tidak memenuhi K.

| Fase | Tujuan / modul | Endpoint baseline | Status saat sinkronisasi | Dependensi / kriteria |
| --- | --- | ---: | --- | --- |
| 0 | Fondasi recorder, logger/helper, bridge legacy; viewer, auth, menu sebagai fondasi pendukung | — | Selesai pada cakupan lokal yang teruji | Scope/dedup/fallback/masking/writer serta permission viewer dan auth teruji; validasi live terpisah |
| 1 | `request_payment`, `approval_request_payment`, `record_request_payment` | 55 | **Selesai: 55/55 endpoint teruji** | Fase 0 + K; seluruh 5 batch `Request_payment` (46), `Approval_request_payment` (4), dan `Record_request_payment` (5) selesai |
| 2 | Pembayaran/mutasi: `pembayaran_material`, `request_mutasi`, `pengajuan_rutin` | 51 | **38/51 selesai: pembayaran_material 18/18, request_mutasi 20/21; 13 pending** | Fase 1 + K; batas sesi terbaru Request Mutasi batch 2; batch 3 (1) & Pengajuan Rutin (12) pending |
| 3 | Expense/petty: `expense`, `expense_petty_cash`, `petty_cash_vuca_sustain`, `petty_cash_master` | 121 | Belum rollout | Fase 2 + K |
| 4 | Invoice: `plan_tagih`, `actual_plan_tagih`, `invoicing`, `approval_invoice_so` | 58 | Belum rollout | Fase 3 + K |
| 5 | Penerimaan: `penerimaan_uang`, `penerimaan_pph_23`, `unlocated_penerimaan`, `historical_alokasi` | 18 | Belum rollout | Fase 4 + K |
| 6 | `alokasi`, `alokasi_kalibrasi` | 22 | Belum rollout; 5 metode baseline tidak ditemukan | Fase 5 + inventaris ulang + K |
| 7 | `purchase_request`, `metode_pembelian`, `ros` | 138 | Belum rollout | Fase 6 + K |
| 8 | `purchase_order`, `approval_po`, `purchase_order_payment`, `closed_po` | 117 | Belum rollout | Fase 7 + K |
| 9 | `non_rutin`, `app_pr_stock`, `pr_asset`, `asset_planning`, `closed_pr` | 88 | Belum rollout | Fase 8 + K |
| 10 | `incoming_stok`, `incoming_departemen`, `incoming_asset` | 35 | Belum rollout | Fase 9 + K |
| 11 | `outgoing_stok_atk`, `adjustment_stock`, `stok_gudang_barang`, `costbook_stock` | 28 | Belum rollout | Fase 10 + K |
| 12 | `accessories`, `accessories_category`, `unit`, `unit_packing` | 15 | Belum rollout; ada kandidat metode tambahan | Fase 11 + klasifikasi route + K |
| 13 | `price_sup_barang_stok`, `price_ref_barang_stok`, `price_sup_raw_material` | 19 | Belum rollout; 12 metode baseline tidak ditemukan | Fase 12 + inventaris ulang + K |
| 14 | `departements`, `employees`, `master_customers`, `supplier`, `asset` | 63 | Belum rollout | Fase 13 + K |
| 15 | `users`, `menus`, `permissions`, `master_bank`, `coa_expense` | 34 | Rollout penuh belum; auth dasar sudah teruji | Fase 14 + K; jangan menganggap auth mencakup seluruh Users |
| 16 | `budget_coa`, `budget_rutin`, `budget_periodik` | 40 | Belum rollout | Fase 15 + K |
| 17 | `jurnal`, `jurnal_invoicing`, `jurnal_payment`, `jurnal_payment_petty_cash`, `jurnal_penerimaan` | 35 | Belum rollout | Fase 16 + K |
| 18 | `report_actual_plan_tagih`, `report_piutang_per_invoice`, `report_petty_cash` | 13 | Belum rollout | Fase 17 + K |
| 19 | `report_jurnal_invoicing`, `report_jurnal_payment`, `report_jurnal_penerimaan` | 13 | Belum rollout | Fase 18 + K |
| 20 | Verifikasi akhir lintas modul, termasuk regresi PR Stok dan viewer | — | Belum selesai | Fase 1–19 selesai, inventaris direkonsiliasi, integrasi dan keterbatasan deployment dicatat |

PR Stok merupakan implementasi pendahulu yang sudah ada: 24 endpoint terverifikasi. Status ini tidak membuat fase 20 selesai. Viewer memiliki 4 endpoint teruji dan sengaja tidak mencatat akses dirinya sendiri.

## Rekap Penyelesaian Fase 1

Seluruh 55 endpoint baseline Fase 1 telah selesai: `Request_payment` (46/46 endpoint), `Approval_request_payment` (4/4 endpoint), dan `Record_request_payment` (5/5 endpoint). Batch 3 lulus 282 skenario (`docs/audits/phase-1-request-payment-batch-3.md`), batch 4 lulus 810 skenario (`docs/audits/phase-1-request-payment-batch-4.md`), batch 5 lulus 371 skenario, `Approval_request_payment` lulus 60 skenario, dan `Record_request_payment` lulus 57 skenario (`docs/audits/phase-1-request-payment-batch-5.md`).

| Batch Fase 1 | Controller | Endpoint |
| --- | --- | --- |
| 3, selesai | `Request_payment` | `view_jurnal`, `edit_jurnal`, `jurnal_save`, `list_return`, `list_return_approval`, `reject_approval`, `approve_pengembalian_expense`, `reject_pengembalian_expense`, `search_payment_list`, `search_req_payment` |
| 4, selesai | `Request_payment` | `change_tab`, `excel_payment_list`, `view_receive_invoice`, `save_approval_checker_consultant`, `save_approval_consultant`, `get_data_req_payment`, `get_summary_cards`, `added_pilih_data`, `save_request_payment`, `reset_choosed_req_payment` |
| 5, selesai | `Request_payment` | `copy_to_payment`, `reject_req_payment`, `download_excel_request_payment`, `print_cash`, `print_direct_payment`, `print_kasbon` |
| Batch controller terpisah, selesai | `Approval_request_payment` | `index`, `get_data_pending`, `detail`, `save_decision` |
| Batch controller terpisah, selesai | `Record_request_payment` | `index`, `get_data_record`, `get_data_record_legacy`, `detail`, `export_excel` |

Pekerjaan berikutnya adalah **Fase 2** (`pembayaran_material`, `request_mutasi`, `pengajuan_rutin` — 51 endpoint baseline). Baca ulang kode aktual sebelum memulai Fase 2.

## Validasi dan penutupan setiap batch

1. Cocokkan scope endpoint dengan manifest dan kode; klasifikasikan read/write, permission, dan hasil sukses/gagal.
2. Implementasikan hanya batch yang diotorisasi, memakai fondasi dan keputusan yang sudah terverifikasi.
3. Jalankan suite batch dan regresi fondasi, batch sebelumnya, serta PR Stok yang relevan; lakukan lint dan `git diff --check`.
4. Verifikasi status, metadata, deduplikasi, rollback/commit, dan kegagalan writer. Pengujian fixture tidak membuktikan kondisi DB live.
5. Catat file, keputusan, hasil tes, keterbatasan, dan sisa pekerjaan dalam checkpoint sebelum mengumumkan selesai atau berpindah fase.

Sebelum penutupan seluruh task, verifikasi integrasi nyata yang tersedia, inventaris akhir, permission/menu, dan regresi seluruh modul. Migration, backfill, retensi, dan deployment produksi tidak boleh dianggap sudah dilakukan dari kelulusan tes lokal.

## Ketidakpastian yang harus ditangani

- 14 controller berbeda hash dari manifest; 17 metode baseline tidak ditemukan; 6 metode public tambahan perlu diklasifikasikan. Rincian ada di checkpoint. Manifest historis tidak diubah saat sinkronisasi.
- Menu/DB live, visual browser, migration produksi, dan integrasi MariaDB tidak diuji ulang pada sesi ini. Temuan historis bukan bukti keadaan live sekarang.
- Sebagian besar modul fase 2–19 hanya diverifikasi keberadaan/inventarisnya; perilaku bisnis lengkap dan kesiapan instrumentation belum terverifikasi.
- Risiko legacy (SQL interpolation, mapping COA, concurrency ID, berkas upload setelah rollback) memerlukan evaluasi dampak pada fase terkait, bukan refactoring otomatis.
- Writer yang gagal atau proses yang dihentikan paksa tetap dapat kehilangan audit; batas schema IP/charset dan status legacy juga tetap perlu diperhatikan pada verifikasi akhir.

## Perbaikan minus penerimaan Vuca — 2026-10-12
Task ini terpisah dari rollout audit trail; status fase audit tetap dipertahankan.
1. Diagnosis: cocokkan screenshot 038/VSB/2026 dengan process_alokasi dan writer Vuca. Sukses bila jalur 0 - PPh terbukti. Selesai.
2. Regresi dan perbaikan: reproduksi controller tanpa DB/browser; gunakan saldo aktual, helper gross Vuca lama, snapshot gross konsisten, dan hilangkan gross nol saat pembuatan Vuca baru. Dependensi: diagnosis. Sukses bila saldo utuh/cicilan dan kedua pilihan PPh benar.
3. Validasi: jalankan tes fokus, regresi kalkulasi PHP/JS, lint dan diff; catat keterbatasan tanpa menyentuh data transaksi. Dependensi: implementasi.
Status 2026-10-12: seluruh tiga fase perbaikan minus penerimaan Vuca selesai melalui regresi fixture controller, kalkulasi PHP/JS, lint dan review diff. Validasi DB live dan modernisasi v2 berada di luar cakupan; rincian pada checkpoint.

## Pelunasan cicilan 189/STM/2026 — 2026-10-12
1. Diagnosis riwayat PPh dan sumber perhitungan: controller mengisi PPh penuh setiap preview; view menguranginya kembali setiap cicilan N. Audit DB read-only dicoba tetapi koneksi lokal tidak tersedia.
2. Implementasi dan regresi: hitung sisa penyesuaian PPh dari jurnal penerimaan terdahulu yang terpetakan persis ke invoice; gunakan pada preview/JS/save. Saldo dan jurnal uang dihitung server dari input penerimaan/admin, bukan hidden nominal.
3. Validasi: fixture history/controller, kalkulasi PHP/JS, lint dan diff. Jangan mengubah transaksi historis; catat keterbatasan DB dan konkurensi.
Status pelunasan 2026-10-12: fase diagnosis, perbaikan dan validasi selesai. Fixture membuktikan saldo akhir nol dan jurnal PPh tidak berulang; tes inline aktual dijalankan tanpa browser. Data DB live belum terverifikasi (koneksi gagal); tidak ada mutasi historis. Detail validasi dan TODO concurrency ada di docs/task-progress.md.

## Regresi preview tertutup karena jurnal historis kosong — 2026-10-12
1. Diagnosis aktual: akses read-only via Docker (DB hostname mysql hanya terjangkau dalam container). Invoice 00278-INV-VIII-26 / 189/STM/2026 saldo 2574990, net awal 25515810. Detail id 745, penerimaan 23409000, admin 0, sisa 2574990, pilihan N, nomor 00025/RKN-KRG/X/26; tr_jurnal untuk nomor ini kosong.
2. Perbaikan: bila seluruh jurnal transaksi kosong, rekonstruksi PPh dari rantai rincian saldo; validasi semua nominal, urutan detail, batas PPh dan saldo akhir aktual. Jurnal yang ada tetapi ambigu tetap ditolak. Jangan menulis/koreksi DB.
3. Validasi: reproduksi fixture actual history, regresi, lint, dan panggil model aktual pada snapshot DB read-only melalui adapter tanpa browser.
Status regresi pembukaan preview 2026-10-12: ketiga fase selesai. Perbaikan diverifikasi dengan fixture controller dan model aktual pada snapshot read-only DB lokal via Docker; sisa PPh0 dan saldo simulasi pelunasan0. Tidak ada perubahan data historis. Penyebab jurnal lama hilang dan backfill berada di luar scope.

## View penerimaan tidak menampilkan jurnal — 2026-10-12
1. Diagnosis kode/DB: view mencari tr_jurnal.no_transaksi dari ID invoice, tetapi save memakai no_surat penerimaan. Invoice110 punya 4 jurnal posted untuk 00046/RKN-KRG/VIII/26, debit/kredit44100000. Markup COA menaruh angka dalam atribut td.
2. Perbaikan: query berdasarkan no_surat dan jenis Penerimaan Piutang; perbaiki isi sel COA; regresi view dan pemisahan dua penerimaan invoice sama.
3. Validasi: fixture controller/render tanpa browser, lint/diff, audit DB read-only. Jangan membuat ulang/mengubah jurnal posted.
Status view jurnal 2026-10-12: semua fase selesai. Query nomor penerimaan dan rendering COA teruji; empat jurnal posted invoice110 diverifikasi read-only. Tidak ada mutasi database. Perubahan baru belum dipush.

## Download Format Excel dan Impor Massal Asset — 2026-10-12
Scope: template XLSX tiga sheet, preview tervalidasi, penyimpanan batch seluruhnya atau batal; tanpa saldo awal, jurnal, edit asset, push/deploy.
1. Validasi dan workbook: master bernama, dropdown, petunjuk, 5 MB/500 baris/1000 unit, tanggal/nominal/Qty/formula. Sukses: roundtrip XLSX PCLZip dan fixture valid/invalid lulus.
2. Persistence: migration preflight unique kd_asset dan batch token; preview server user/cabang TTL30 menit; transaksi/chunk jadwal/lock cabang/idempotensi. Sukses: DB uji terpisah membuktikan rollback, retry dan konkurensi.
3. Integrasi: endpoint Assets.Add, download/import modal/preview dengan token saja saat simpan. Sukses: permission, master berubah, kontrak JSON, PHP/JS lint dan regresi tambah manual.
4. Review dan dokumentasi rollout: migration harus terpasang sebelum fitur aktif; tidak koreksi duplikasi otomatis. Catat batas pengujian, risiko, dan instruksi migration.
Keputusan: Qty default1 (1–99), nominal per unit rupiah utuh, manfaat1–20; department/costcenter opsional; warehouse desc=costcenter sesuai form existing; master divalidasi lagi saat save.

### Hasil implementasi asset — 2026-10-12
Fase1–4 selesai. Workbook, validator, persistence/transaksi, endpoint dan UI terintegrasi; migration additive telah diterapkan pada Docker lokal db_sendigs_ss. Readiness true,93asset sebelum/sesudah dengan total identik,0batch; tidak membuat/mengubah asset existing. Pengujian DB hanya membuat data pada database disposable (termasuk240000 jadwal), dibersihkan sesudah tes. Push GitHub/deployment lingkungan lain belum dilakukan, sesuai batas tahap ini.

## Penyesuaian Asset: keluarkan Cost Center — 2026-10-12
Scope: hapus pilihan Cost Center dari Tambah/Edit/View Asset serta template dan preview impor. Fase1: telusuri field, AJAX, dan DB; tentukan data historis tetap tersimpan saat edit. Fase2: ubah UI dan penulisan manual/impor, perbarui workbook 8 kolom. Fase3: regresi form, XLSX roundtrip, preview dan transaksi. Kriteria: user tidak melihat/mengisi Cost Center; asset baru menyimpan nilai kosong; edit asset lama tidak menghapus nilai historis; import tetap valid. Template lama 9 kolom perlu diunduh ulang karena header berubah.

## UI index Pelaporan Petty Cash — 2026-10-13
Scope: rapikan filter, tabel, badge status dan card kecil alasan reject; pertahankan endpoint/permission/alur detail-cetak-submit.
1. Analisis: gunakan gaya SENDIGS existing dan skill antislop-ui; alasan tetap escaped dan hanya pada reject.
2. Implementasi: CSS scoped halaman, toolbar filter fleksibel, tabel dengan lebar status terkendali, angka rata kanan, aksi berlabel, alasan dalam kotak kecil.
3. Validasi: PHP/JS syntax, renderer kondisi status/escaping/aksi, diff check; tanpa browser sesuai instruksi proyek.
Kriteria: alasan panjang membungkus tanpa memperbesar kolom status tanpa batas; filter dan aksi existing tetap bekerja; CSS tidak memengaruhi modul lain.

Status UI index Pelaporan Petty Cash: fase1–3 selesai. PHP/JS syntax, renderer/card/escaping/permission/URL/filter serta diff check lulus; stylesheet scoped dan responsive diperiksa statis. Tanpa browser/database runtime; belum commit/push/deploy.


## Multi-attachment kasbon PR Department — 2026-10-13
1. Dokumentasi + migration doc_file ke TEXT nullable, sebelum deployment.
2. Helper normalisasi, salin semua file PR dari DB, error eksplisit, edit mempertahankan lampiran.
3. Integrasi form/detail/approval/cetak + daftar attachment endpoint + fallback baca PR untuk data lama.
4. Regression standalone, PHP lint, JS syntax, diff check; tanpa browser/DB produksi.
Kriteria: seluruh lampiran tersalin ketika file pertama ada, setiap file dapat dibuka, data lama/satu file didukung, input path tidak dipercaya, perubahan lain dipertahankan.

Status multi-attachment kasbon: fase1–4 implementasi selesai dan validasi terfokus lulus. Tambahan minimum: guard kapasitas varchar untuk mencegah truncation sebelum migration, error tanpa auto-dismiss, dan guard response PR stale. Migration005 disiapkan, belum diterapkan. Tes Reject existing gagal identik terhadap HEAD; tidak diperbaiki di scope ini. Tidak commit/push/deploy.

Pengiriman kasbon: commit26440d6d berhasil push origin/main; migration005 tetap perlu diterapkan sebelum deployment. Dokumentasi gabungan tetap lokal.

## Fase 2 Audit Trail — execution 2026-10-13
User meminta melanjutkan seluruh Fase 2: pembayaran_material18, request_mutasi21, pengajuan_rutin12 (51 endpoint baseline). Urutan dan batas10 endpoint/controller tetap. Grounding, checklist, implementasi, fixture/lint, checkpoint per batch wajib. Batch aktif: pembayaran_material batch1; laporan docs/audits/phase-2-pembayaran-material-batch-1.md. Fondasi dan hasil Fase1 dipertahankan; tanpa schema/permission baru atau DB bisnis writes.

## Fase 2 Request Mutasi batch 1 — 2026-10-13
User mengotorisasi hanya10endpoint batch1 request_mutasi. Grounding/controller/model/transaksi lintas schema, checklist docs/audits/phase-2-request-mutasi-batch-1.md, fixture RED/GREEN, regresi/lint dan checkpoint. Batch2/3 serta pengajuan_rutin belum diotorisasi sesi ini. Status awal18/51; target28/51 setelah verifikasi. Permission/routing/jurnal existing dipertahankan. Kegagalan baseline JournalRoutingTest (counter simulator reset vs uniqueness lintas iterasi) didiagnosis sebelum kode berubah; tidak diperbaiki dalam scope.

### Penutupan Request Mutasi batch 1 — 2026-10-13
Sepuluh endpoint selesai dan terverifikasi: Fase2 28/51, RequestMutasi10/21. Batas sesi batch1 dipatuhi; batch2/3 dan PengajuanRutin pending. Suite baru394skenario+2shutdownPASS,17auditregressionPASS,5legacyMutasiPASS,lint4/diffPASS. Satu JournalRouting simulator failure identik baseline tetap dicatat, bukan disembunyikan. Detail phase-2-request-mutasi-batch-1.md; checkpoint utama task-progress.md. Berikutnya RequestMutasi batch2 hanya jika diminta.

### Keputusan efisiensi batch — 2026-10-13

Aturan pengerjaan berikutnya mengikuti bagian **Efisiensi Pengerjaan dan Pengujian per Batch** di `AGENTS.md`, ditambahkan atas permintaan user. Pengujian per batch dipilih berdasarkan endpoint aktif dan dependensi terdampak; seluruh suite fase dijalankan saat penutupan, dan suite audit yang terdampak saat fondasi/helper/kontrak berubah. Grounding, cabang berbeda, transaksi/commit, keamanan metadata, deduplikasi, kegagalan writer, dan checkpoint tetap wajib. Tidak mengubah cakupan atau status endpoint: Fase 2 tetap 28/51; Request Mutasi batch 2 berikutnya jika diminta. Bukti dan batas pengujian dicatat di `docs/task-progress.md` dan laporan batch, tanpa mengulang uraian panjang di semua dokumen.

## Fase 2 Request Mutasi batch 2 — 2026-10-13

User mengotorisasi implementasi Fase 2 Request Mutasi batch 2 (10 endpoint: `reject_mutasi`, `index_transaksi`, `create_transaksi`, `save_transaksi`, `save_jurnal_BUM`, `save_jurnal_BUK`, `printout`, `printout_mutasi`, `printout_transaksi`, `terbilang`). Grounding alur transaksi, pencegahan duplicate audit saat delegasi internal (`save_transaksi` -> `save_jurnal_BUK`/`save_jurnal_BUM`), penanganan input AJAX, parameter binding generator bukti, checklist `docs/audits/phase-2-request-mutasi-batch-2.md`, dan pembuatan test suite `Batch2_audit_test.php`.

### Penutupan Request Mutasi batch 2 — 2026-10-13

Sepuluh endpoint selesai dan terverifikasi penuh: Fase 2 **38/51 selesai**, `pembayaran_material` **18/18**, `request_mutasi` **20/21**; sisa 13 endpoint pending (1 `Request_mutasi` [`getMataUangByKode`], 12 `Pengajuan_rutin`). Suite baru `Batch2_audit_test.php` lulus 276 skenario + 2 shutdown subprocess; suite `Batch1_audit_test.php` lulus 392 skenario + 2 shutdown subprocess; seluruh 24 test suite audit dan legacy mutasi lulus (PASS). PHP lint 0 kesalahan dan `git diff --check` lulus tanpa whitespace issues. Checkpoint utama: `docs/task-progress.md`; laporan detail: `docs/audits/phase-2-request-mutasi-batch-2.md`.

## Record Request Payment: tombol Excel per transaksi — 2026-10-14

1. Grounding referensi dan query daftar approved (selesai): snapshot done/non-deleted, pencarian tabel, ekspor existing hanya satu PGJ.
2. Implementasi (selesai): tombol Cetak ke Excel pada toolbar, hapus Excel Pengajuan per baris, endpoint XLSX dengan query/filter yang sama tanpa pagination; permission dan audit setelah file terbentuk.
3. Validasi dan checkpoint (selesai): client RED/GREEN, workbook nyata, failure paths, regresi Record/fondasi audit, lint dan whitespace. Rincian/batas: docs/record-request-payment-excel-2026-10-14.md; endpoint: docs/request-payment-tabs-manifest.json.

Kriteria: semua hasil pencarian approved diekspor, nominal snapshot konsisten, View/Cetak Dokumen tetap berfungsi, teks aman dari formula injection, audit tidak duplikat/berisi data sensitif, kegagalan writer tidak mencatat sukses. Tidak ada perubahan modul lain atau kebutuhan migration. Tidak browser/DB live.

# Publikasi pembatasan kelompok List Request Payment - 2026-10-20

- Validasi kelompok pada pilih, Proses, form dan simpan; kasbon/expense membedakan SQL NULL persis, string kosong bukan NULL. Checkbox kelompok berbeda disabled; clear/uncheck terakhir melepas kelompok.
- Metadata batch berdasarkan payment_approve.tipe dan no_doc ke tr_kasbon/tr_expense. Lock users.id_user menserialisasi perubahan pilihan/reset; validasi simpan dilakukan dalam transaksi sebelum upload dan penulisan bisnis.
- Publikasi dipisahkan dari pekerjaan audit lokal lain: kandidat dibangun dari dasar development/main masing-masing, hanya endpoint fitur dan helper audit yang diperlukan. Tidak merge antarbranch, migrasi atau perubahan konfigurasi.
- Pengujian kandidat: Selection_test.php (98 skenario) dan Selection_client_test.js (27 pemeriksaan), lint PHP/JS dan whitespace; tanpa browser/database operasional. Detail ada pada checkpoint task ini.

# Detail barang index Outgoing ATK Household - 2026-10-20

- Fase 1: tes RED lalu query header/count/search barang dengan EXISTS, whitelist sorting/pagination dan satu query batch detail halaman aktif. Sumber warehouse_adjustment_detail.qty_order, accessories.stock_name/id_stock dan ms_satuan.code via id_unit; transaksi tetap satu baris.
- Fase 2 (bergantung fase 1): kolom Detail Barang setelah Department, daftar nama - qty dua desimal - satuan dengan escaping dan fallback. Pertahankan Qty Unit total dan tombol detail; perbarui indeks DataTables, detail non-sortable, teks membungkus.
- Fase 3 (bergantung fase 2): tes PHP/Node.js untuk multi-item, pencarian nama/kode tanpa duplikasi, seluruh detail saat satu item cocok, pagination/count/sort, master hilang, XSS, render dan jumlah query batch. Lint/whitespace; tanpa browser atau perubahan database operasional.
- Batas: model/view outgoing_stok_atk dan tes/dokumentasi terkait; tidak mengubah stok, penyimpanan transaksi atau modul lain. Tidak migrasi/commit/push. Checkpoint utama docs/task-progress.md.
- Status akhir 2026-10-20: fase 1-3 selesai, 100 pemeriksaan PHP/Node PASS; daftar file, keputusan dan batas pengujian tercatat pada checkpoint task ini di docs/task-progress.md.
# Keterangan transaksi pada modal detail Outgoing - 2026-10-20

- Tambahkan keterangan utama dari warehouse_adjustment.note di bawah PIC pada modal_request_edit.php; pertahankan keterangan per barang sebagai kolom terpisah. Escape HTML, pertahankan baris baru, tampilkan '-' jika kosong/NULL/field historis belum tersedia.
- Tes render PHP untuk note utama, baris baru, HTML, nol literal, data historis dan keterangan per barang; lint dan whitespace. Tidak mengubah controller, query, penyimpanan, stok atau index. Tanpa browser/commit/push.
- Status keterangan modal: selesai; 11 tes detail dan 15 pemeriksaan regresi render/client PASS. Rincian ada di checkpoint task terkait.

# Publikasi perubahan Outgoing - validasi kandidat 2026-10-20

- Commit ini mencakup detail barang pada index dan keterangan transaksi pada modal Detail Request, beserta empat file tes dan dokumentasi. Tepat sembilan path; tidak mengikutkan perubahan lokal modul lain, konfigurasi atau database.
- Kandidat dibuat dari dasar masing-masing branch development/main, tanpa merge antarbranch. Masing-masing lulus 111 pemeriksaan (85 query, 7 render index, 11 render detail, 8 client), lint PHP/JS dan whitespace sebelum commit.
- Tanpa browser atau database operasional; SQL diuji SQLite in-memory dan client melalui Node VM. Publikasi memakai push atomik tanpa force dan verifikasi SHA remote; hasil akhirnya dicatat pada checkpoint workspace.


## Perapihan print invoice non-konsultasi — 2026-10-30

1. Grounding: endpoint print_invoice_non_kons memuat views/print_invoice_non_konsultasi.php; company 3/4/5 memaksa detail setinggi 200px.
2. Perbaikan: tinggi detail mengikuti isi, padding kecil, cegah pemisahan satu baris saat cetak; hapus spacer kosong setelah detail pada kedua cabang company. Pertahankan nominal, logo, dan footer.
3. Validasi: periksa markup aktif kedua cabang, CSS, whitespace dan diff; PHP lint bila runtime tersedia. Tanpa browser/database operasional.

Kriteria berhasil: tidak ada tinggi tetap/spacer pada detail, kedua cabang menggunakan gaya baris ringkas, dan ekspresi data/perhitungan tetap sama.


### Penyesuaian satu item — 2026-10-30

Permintaan lanjutan: khusus invoice dengan tepat satu detail, pertahankan ruang baris setinggi 200px. Tambahkan class tabel berdasarkan jumlah detail dan batasi aturan tinggi ke class tersebut; invoice kosong/banyak item tetap memakai tinggi otomatis. Berlaku untuk kedua cabang company. Validasi lokal tanpa browser/database; tidak mengubah perhitungan.


### Area detail minimum dengan sisa ruang pada item terakhir — 2026-10-30

1. Ganti aturan khusus satu item dengan pengukuran tinggi alami seluruh baris detail.
2. Pertahankan area detail minimum 200px; tambahkan kekurangan tinggi hanya pada sel item terakhir. Ukur ulang sebelum print agar mengikuti lebar cetak dan idempoten. Jangan mengecilkan konten panjang.
3. Tes Node VM untuk kosong/satu/banyak item, isi panjang, pengukuran ulang dan trigger print; tanpa browser/database.

Batas: minimum 200px bukan pemaksaan semua invoice menjadi satu halaman; jumlah halaman tergantung isi, footer dan pengaturan cetak.

## Pembulatan PPh per item — 16 November 2026

Menggantikan rancangan pembulatan bank. PPh 23 = ceil((request + PPN) × 2%); PPh 21 = ceil((request + PPN) × 2,5%), per item ke rupiah penuh. Hitung ulang dari jenis saat load, perubahan jenis/PPN, preview, dan simpan; PPh tetap readonly. Pilihan kosong = 0. Parser integer sen dipakai ulang agar batas rupiah tepat; komponen lain tidak dibulatkan.

1. Fondasi: helper hitung PPh integer dan total payment server, tes per jenis/pecahan/bulat/invalid. Selesai bila perhitungan tepat dan payload PPh berbeda ditolak; kompatibilitas kode legacy dan petty cash dijaga.
2. Integrasi: sinkronkan form/preview/writer/jurnal; hapus ceiling bank, baris Pembulatan, konfigurasi COA dan field respons khususnya. Pertahankan guard preview, normalisasi bank, deduplikasi bank/admin, balance, commit dan audit. Selesai bila preview sampai accounting memakai PPh/bank identik tanpa COA pembulatan.
3. Verifikasi: adaptasi tes pembulatan PHP/JS, regresi pembayaran/jurnal/selection dan kegagalan tulis/query/commit/audit, lint/whitespace. Perbarui checkpoint tiap fase. Tanpa browser, DB live, migrasi, perubahan historis, commit/push atau perubahan workspace lain.

Kriteria: request 1.000.028 + PPN 0, PPh 23 20.001, payment 980.027 sebelum admin. Multi-item dibulatkan per item. Payment masih bisa pecahan bila request/PPN/admin pecahan; kontrol tetap harus nol tanpa toleransi selisih.

Status: fase 1–3 selesai. PPh form/preview/simpan dan jurnal tersinkron; konfigurasi serta jurnal pembulatan bank dilepas. Tidak perlu pengisian COA pembulatan untuk memakai aturan PPh ini. Bukti tes dan keterbatasan: checkpoint bagian Pembulatan PPh per item.

Publikasi atas permintaan user: siapkan commit terisolasi dari tip terbaru development dan main, sertakan hanya kode/tes/dokumen PPh dan fixture yang dibutuhkan; jangan ikutkan konfigurasi DB lokal atau perubahan task lain. Verifikasi paket masing-masing branch, lalu push fast-forward tanpa force dan cek hash remote.

## PHP 8.5.12 di atas main (2026-11-27)

Tujuan: `upgrade/php-8.5` = `main` + kompatibilitas PHP 8.5.12, tanpa fitur `development`. Fase: backup dan basis `main`; port three-way (basis `93e8ee16`); build 8.5.12 dan lint; tes dibanding `main` PHP 7.4; runbook; push hanya ke `upgrade/php-8.5`. Kriteria: tidak ada kegagalan tes baru, `constants.php` identik dengan `main`.

Rencana lengkap: `C:\Users\Febry\.claude\plans\nah-jadi-di-folder-squishy-flurry.md`. Cakupan A penuh + B terbatas. Status dan bukti: `docs/task-progress.md` bagian "Petty Cash PC-R".

1. Fase 0-1: grounding, COA Petty Cash di master (`petty_cash_master`), jurnal memakai COA master (selesai).
2. Fase 2: Saldo Petty Cash, selisih, peringatan di Pelaporan/Approval (selesai).
3. Fase 3: jurnal pencatatan dibuat saat Approve, idempoten terhadap jurnal lama (selesai).
4. Fase 4: Preview Jurnal di Approval dan Konfirmasi, paritas dengan jurnal nyata (selesai).
5. Fase 5: Payment Hutang: COA Hutang ke STM/Piutang per company, bank pembayar dan Bank STM penerima dipilih saat Payment (selesai).
6. Fase 6 (tampilan template Jurnal All) tidak dikerjakan; penyamaan Payment dengan RP-R-36..39 ditunda sesuai spec.
- Tahap 2 pengamanan (1 Desember 2026): alur KPPH Request Payment -> Approval -> Payment kini punya tes lintas modul (`Kpph_test` di request_payment, approval_request_payment, pembayaran_material; `Refund_status_test`; `Rp_index_client_test.js`). Keputusan: `copy_to_payment` mengecualikan `pengembalian_pph` (hanya lewat approval PGJ); PPN/PPh dipaksa 0 untuk KPPH di server dan dinonaktifkan di UI. Celah lain dicatat sebagai TODO di `docs/task-progress.md`.

# Audit Trail Fase 6 (Alokasi) — dimulai 13 Desember 2026

Rencana lengkap: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-plan-soft-hamming-of-44716cc2-76aa-4a4c-b6ab-4e508d8cbff0.md`. Tujuan: instrumentasi Audit Trail (recorder opt-in, pola Fase 5) untuk 32 endpoint, bukan 22 seperti baseline manifest: `alokasi` 17, `alokasi_kalibrasi` 7, dan empat modul penampung baru (`alokasi_pengembalian_kasbon`, `alokasi_mutasi`, `alokasi_transaksi_bank`, `alokasi_pembayaran`, 2 endpoint masing-masing).

1. Batch 1 (selesai): `alokasi` 10 endpoint (index, upload_rekening_koran, save_manual_alokasi, get_bank_sesuai_alokasi, get_alokasi_detail, save_alokasi, get_jenis_bank, get_alokasi, get_alokasi_split_detail, get_open_kwitansi_deposit).
2. Batch 2: `alokasi` 7 sisa + `alokasi_kalibrasi` 3 pertama. Batch 3: `alokasi_kalibrasi` 4 sisa + dua penampung. Batch 4: dua penampung sisa + `phase-6-completion.md`.
3. Keputusan user: kerjakan semua 32; tambah izin per endpoint (View/Add/Manage/Delete) disertai migrasi grant idempotent `alokasi/migrations/006_*` yang dijalankan manual.

Kriteria tiap batch: RED (0 event) lalu GREEN; sukses tulis hanya setelah commit; satu event per request; metadata tanpa PII/SQL/nominal/jalur file; kegagalan writer audit tidak mengubah hasil bisnis; regresi terarah; manifest, laporan batch, dan `task-progress.md` diperbarui. Status: batch 1 (10), batch 2 (10), dan batch 3 (8: `alokasi_kalibrasi` 4 sisa + `alokasi_pengembalian_kasbon` 2 + `alokasi_mutasi` 2, 15 Desember 2026) selesai (lihat `docs/audits/phase-6-alokasi-batch-1.md`, `-batch-2.md`, `-batch-3.md`). Batch 4 (`alokasi_transaksi_bank` 2 + `alokasi_pembayaran` 2) selesai 15 Desember 2026: **Fase 6 selesai 32/32**, penutupan di `docs/audits/phase-6-completion.md`. Berikutnya Fase 7 hanya jika diminta. Batch 2 menambah keputusan: review upload dibatasi ke baris pending dengan izin Manage/Delete tanpa grant otomatis; parser upload kalibrasi tidak diganti.

# Audit Trail Fase 7 (Purchasing Request dan RFQ) — dimulai 15 Desember 2026

Rencana lengkap: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`. Cakupan 138 endpoint (hitung method rutable termasuk `function X()` tanpa `public`): `purchase_request` 52, `metode_pembelian` 72, `ros` 14. Pola dan kriteria batch sama dengan Fase 5–6 (recorder opt-in, RED lalu GREEN, sukses tulis setelah commit, satu event per request, metadata aman).

Keputusan user: izin per endpoint (baca = View, tulis = Add/Manage/Delete) memakai izin yang sudah dideklarasikan controller (`List_Outstanding_PR.*`, `Metode_Pembelian.*`, `ROS.*`); sekitar 105 endpoint sebelumnya tanpa pengecekan izin. Migrasi grant idempotent hanya dibuat saat ada nama izin baru dan dijalankan manual user; kebijakan grant (diusulkan: warisi pemegang View) dikonfirmasi sebelum migrasi pertama.

| Batch | Cakupan |
| --- | --- |
| 1 (selesai) | purchase_request halaman baca: index, add, edit, add_pr, EditHeader, detail, editPenawaran, View, view_asset, View_depart |
| 2 (selesai) | purchase_request: PrintHeader1, PrintHeader, PrintH2, viewPenawaran, viewBentuk, addPenawaran, index_approval, AddMaterial, CariBentuk, CariIdBentuk |
| 3 (selesai) | purchase_request lookup: CariSupplier, getemail, HitungTwight, getsales, getpic, cari_thickness, cari_density, hitung_komisi, CariKodeproduk, carimsprofit |
| 4 (selesai) | purchase_request: cari_inven1, get_inven2, get_inven3, get_compotition_new, get_dimensi, get_compotition_old, get_dimensi_old, get_compotition, update_dtpr, request_approval |
| 5 (selesai) | purchase_request tulis: approval, delDetail, Approved, saveNewPenawaran, SaveNew, SaveEdit, SaveEditHeader, saveEditPenawaran, deletePenawaran, saveEditInventory |
| 6 (selesai) | purchase_request: saveEditInventorylama, saveEditInventoryOld (modul selesai 52/52); ros baca: index, add, edit, view, data_side_ros, get_no_po_detail, hitung_custom_pib, refresh_list_pib |
| 7 (selesai) | ros: get_po_by_supplier, add_custom_pembiayaan, del_custom_pib, save_ros, del_ros, req_payment_ros (modul selesai 14/14); metode_pembelian: pr, server_side_progress_pr, modal_detail_pr, rfq |
| 8 (selesai) | metode_pembelian RFQ: server_side_rfq, add_rfq, server_side_list_pr, save_rfq, modal_detail_rfq, modal_edit_rfq, modal_edit_rfq_print, update_rfq, cancel_sebagian_rfq, print_rfq |
| 9 (selesai) | metode_pembelian: hapus_rfq, save_checked_rfq, changeSpec, perbandingan, server_side_perbandingan, add_perbandingan, modal_detail_perbandingan, pengajuan_rfq, pengajuan, server_side_pengajuan |
| 10 (selesai) | metode_pembelian: modal_detail_pengajuan, modal_pemilihan, modal_hasil_pengajuan, print_hasil_pemilihan, approval, server_side_approval, modal_detail_approve, modal_approve, purchase_order, server_side_purchase_order |
| 11 (selesai) | metode_pembelian: modal_detail_purchase_order, modal_edit_purchase_order, print_po, print_po2xxx, print_po2, get_add, get_kurs, modal_po, server_side_list_rfq, edit_po_qty |
| 12 (selesai) | metode_pembelian: delete_sebagian_po, delete_sebagian_po_new, delete_sebagian_po_new_repeat, delete_semua_po, po_top, save_po_top |
| 13 (selesai) | metode_pembelian penerimaan invoice: invoice_receive, receive_invoice_save, invoice_receive_top, receive_invoice_top_save (dipecah dari batch 12 karena dua penulis besar memposting jurnal) |
| 14 (selesai) | metode_pembelian: request_payment, request_payment_save, print_request, close_po, save_close_po, approval_non_po, server_side_app_non_po, app_non_po, get_add_non_po, expense_non_po |
| 15 (selesai) | metode_pembelian: approval_po, server_side_purchase_order_approve, modal_approval_po, repeat_po, server_side_repeat_po, query_data_json_repeat_po, repeat_po_process, view_tracking_pr; batch 15 menutup fase dengan `phase-7-completion.md` |

Status: **Fase 7 selesai** 16 Desember 2026 (138/138; `purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 72/72) dalam 15 batch. Laporan penutupan: `docs/audits/phase-7-completion.md`. Fase 8 hanya bila diminta, dengan rencana per batch lebih dulu. Lihat `docs/audits/phase-7-purchase-request-batch-1.md` sampai `-batch-5.md`, `phase-7-ros-batch-6.md`, `phase-7-ros-metode-batch-7.md`, `phase-7-metode-pembelian-batch-8.md`, `-batch-9.md`, `-batch-10.md`, `-batch-11.md`, `-batch-12.md`, `-batch-13.md`, `-batch-14.md`, `-batch-15.md`, dan `phase-7-completion.md`. Terbuka: unggah file ROS tanpa batasan tipe; `req_payment_ros` butuh `ROS.Manage`. Keputusan terbuka: `approval` sementara hanya View; ketatkan ke Manage setelah grant approver dipastikan. Kebijakan grant migrasi `ros` dikonfirmasi sebelum batch 7 (penulis ROS).
# Rencana (17 Desember 2026): PPN & PPh di Expense (ER-R-01..10)

## Kondisi sekarang (dari baca kode, belum dites jalan)
- Belum ada field atau kolom PPN/PPh. Selisih = Kasbon − Realisasi (`Expense.php`: save, approve).
- Jurnal ditulis dua kali di kode: preview (`set_jurnal_expense`) dan posting (`_post_jurnal_expense_report`).
- Request Payment membayar `kurang_bayar`, atau `jumlah` untuk Expense Langsung. `jumlah` hanya DPP.
- Detail Request Payment (`Request_payment_model` ±1340) disusun dari realisasi − kasbon, tanpa pajak.

## Temuan yang perlu diputuskan dulu
1. **Expense Langsung berisiko dobel biaya:** approval menjurnal Dr Biaya / Cr 9999-99-99, lalu Payment (`Pembayaran_material_model` ±1590) mendebit Biaya lagi. Mockup meminta Dr 9999-99-99 / Cr Bank. Usul: verifikasi di data dev, lalu perbaiki sekalian.
2. **PPh satu baris:** FR-05/06/08 masih menyebut field 21 dan 23 terpisah. Usul: ikut ER-R-10 (`pph_jenis` + `nilai_pph`).
3. **COA Beban PPh ditanggung perusahaan** belum ada. Tanpa nomor ini, opsi "Ditanggung" belum bisa dijurnal.
4. **Petty cash (`form_pc`) dan Expense Consultant:** usul di luar cakupan.

## Rumus yang dipakai
- Dipotong: selisih = Kasbon − DPP − PPN.
- Ditanggung: selisih = Kasbon − DPP − PPN − PPh.
- Expense Langsung: diganti ke karyawan = DPP + PPN (+ PPh bila ditanggung).

## Tahapan
1. Salin rencana ke `docs/implementation-plan.md` dan checkpoint ke `docs/task-progress.md`.
2. Migration 009 + rollback: `nilai_ppn`, `nilai_pph`, `pph_jenis`, `pph_mode` di `tr_expense`. Dijalankan di dev hanya setelah kamu izinkan.
3. Satu helper hitung pajak dan baris jurnal, dipakai preview dan posting, dengan tes unit.
4. Backend: validasi server, save (insert dan edit), `lebih_bayar`/`kurang_bayar`, status saat approve.
5. Form: footer `form_report.php` dan `form.php`, mode view/approval terkunci, cetakan `expense_print.php`.
6. Hilir: nominal Request Payment, detail pembayaran, PPN/PPh di Payment dikunci 0 untuk dokumen Expense.
7. Kolom No. Kasbon di daftar Expense.
8. Tes: kasus tanpa pajak (hasil harus sama seperti sekarang), dipotong, ditanggung, PPN, lebih kasbon, lebih expense, jurnal balance.

## Selesai jika
- Data lama tampil dan terhitung sama; jurnal balance; nominal yang dibayar sama dengan jurnal; pajak tercatat satu kali.
# Rencana (18 Desember 2026): Expense konsep PPh baru (ER-R-11..13)

Sumber: `specs/docs/expense-report-pajak/` (README, FR/NFR) dan `specs/docs/requests.md` ER-R-11..13. Menggantikan sebagian rencana ER-R-01..10 di atas (perlakuan PPh, rumus, jurnal PPh).

## Kondisi sekarang (diverifikasi)
- `Expense_tax` (ER-R-01..10): realisasi = DPP; `pph_mode` potong/tanggung; jurnal Cr Hutang PPh + Dr PPh "disetor karyawan"; opsi tanggung aktif (COA 7201-01-06).
- DB lokal `db_sendigs_ss`: migration 009 sudah jalan; 61 expense, semua `pph_mode = potong`, 3 berpajak (semua status 2). Tidak ada data `tanggung`.
- Rumus potong lama (DPP + PPN) sama dengan rumus baru (Realisasi + PPN): selisih dokumen lama tidak berubah; yang berubah hanya bentuk jurnal dokumen baru.

## Keputusan (default sambil menunggu konfirmasi Accounting)
1. Kasus campuran: bagian PPh Cr 1103-01-14, sisa belanja lebih kecil Dr 1103-01-15 (mengikuti spec/mockup).
2. Jurnal 2 pengembalian tetap Dr Bank / Cr 1103-01-14 (seperti sistem). Ketidaksesuaian saldo 1103-01-15 untuk lebih kasbon biasa dicatat sebagai risiko, tidak diubah.
3. NFR-05 spec (tidak menambah kolom Rincian) usang; FR-04 menambah kolom Kena PPh, dan itu yang diikuti.
4. Dokumen lama berpajak tanpa flag Kena PPh: alokasi jatuh ke semua item secara proporsional (hanya dipakai bila jurnal belum terbentuk).
5. Kolom `pph_mode` tidak di-drop (tak terpakai, default `potong`); dokumen `tanggung` dengan PPh > 0 ditolak dengan pesan jelas.

## Fase
1. Fondasi `Expense_tax`: total = Realisasi + PPN; biaya = Realisasi + PPh; baris jurnal hanya Dr PPN / Cr Hutang PPh; `pphLebihKasbon` = min(PPh, selisih); `allocate` PPh per item. Tes unit.
2. Data: migration 010 + rollback (`tr_expense_detail.kena_pph`, `nilai_pph`).
3. Form: kolom Kena PPh, footer baru, hapus dropdown perlakuan (`form_report.php`, `form.php`, `tax_rows.php`, `expense_print.php`).
4. Controller: simpan flag + alokasi, validasi PPh tanpa centang, selisih, preview dan posting jurnal (Cr 1103-01-14 = Kasbon − bagian PPh).
5. Request Payment: hapus baris PPh ditanggung; cek Payment.
6. Pengujian: tes unit/modul, lalu browser di lokal.
7. Penutupan: checkpoint, FR/NFR spec.

## Jurnal DPM dari PR Stok per barang (2026-12-24)

Cabang `pr stok` di `Pembayaran_material_model::set_jurnal`: satu debet per barang, COA `accessories.no_coa`, porsi `propose_purchase x price_ref` atas `payment_approve.jumlah` (`libraries/Stock_dpm_journal.php`). COA kosong/tidak terdaftar menolak preview. Cabang PR Departemen dan PR Asset tidak diubah.
