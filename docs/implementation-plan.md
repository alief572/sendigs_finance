## Activity Log Tahap 2 (25 Desember 2026)

Status 26-12-2026: batch 0-10 selesai di `development`; hasil penutupan ada di `docs/task-progress.md`.

### Context
Tahap 0 dan 1 sudah ada di `development` (`e40f68ea`, `69ec042f`): halaman Activity Log, penulis log, dan pencatatan sebelum/sesudah untuk Expense, Request Payment, Pembayaran, Invoicing, dan Penerimaan. Modul lain masih mencatat dengan format lama (pilihan **Log lama**). Tahap 2 memindahkan modul sisanya.

Keputusan user (25-12-2026):
- Cakupan: modul **finance, pembelian, dan master** yang ada di menu. Modul ERP lama (produksi, BOM, gudang produksi/FG/WIP, sales, QC) tidak disentuh.
- **Berhenti tiap batch**: kode, tes, uji browser lokal, lapor. Commit dan push setelah disetujui.
- **Development saja**: tanpa port/deploy ke `upgrade/php-8.5`.

Hasil yang diinginkan: setiap aksi tulis di modul cakupan tercatat dengan pelaku, dokumen, nilai sebelum → sesudah, dan bisa dilihat lewat **Lihat Riwayat**; membuka halaman tidak menambah catatan.

### Temuan yang membentuk rencana
- Sebagian besar modul sudah punya titik pencatatan, dua gaya: trait `application/libraries/Audit_endpoint.php` (sudah punya kait `endpointContext()`) dan helper `beginAudit/completeAudit` di controller. Jadi pekerjaan utamanya **memberi isi**, bukan memasang kait baru.
- Belum punya kait (perlu dipasang): `penerimaan` (lama), `request_pr_stok`, `pr_rutin`, `pembayaran_rutin`, sebagian `metode_pembelian` dan `ros`. Hitungan ini perkiraan otomatis; tiap batch memeriksa ulang per method, termasuk tulis lewat model/service.
- Ukuran tidak rata: `purchase_order` (±6.000 baris), `metode_pembelian` (±3.200), `purchase_order_payment` (±3.000), `penerimaan` (±3.000). Sebagian bisa jadi sudah mati.

### Batch 0: fondasi bersama
Supaya tiap modul cukup berisi peta, bukan satu pustaka penuh seperti Tahap 1.
- `application/libraries/Document_activity.php` (baru): mesin generik mengikuti alur `Receipt_activity::finish()`, memakai `Audit_documents` (snapshot, diff, refs) dan `Audit_changes`.
- `application/libraries/Document_activity_hook.php` (baru): trait mengikuti `Receipt_activity_hook`, tersambung ke `endpointContext()` maupun `beginAudit/completeAudit`; koneksi baca terpisah dan lazy.
- Peta per modul di `modules/<m>/libraries/<M>_activity_map.php`: `method → aksi`, daftar baca, ekspor, spec tabel (kolom berlabel, peta kode → nama), dokumen utama.
- Label bersama (bank, departemen, company, COA) di satu tempat.
- Tes: skenario mesin (SQLite) dan **tes klasifikasi** yang gagal bila ada method berkait yang belum masuk tulis/baca/ekspor.
- Pustaka Tahap 1 **tidak** direfaktor.

### Batch modul (berurutan)
| Batch | Isi | Catatan |
|---|---|---|
| 1. Jurnal | `jurnal_all` (posting), `jurnal_expense`, `jurnal_invoicing`, `jurnal_payment`, `jurnal_payment_petty_cash`, `jurnal_penerimaan` | Menyambung riwayat dokumen Tahap 1 sampai pembukuan |
| 2. Penerimaan & piutang | `penerimaan_pph_23`, `alokasi_kalibrasi`, `kwitansi_deposit`, `penghapusan_piutang`, `follow_up_piutang`, `monitoring_piutang`, `deposit_customer`, `approval_invoice_so`, `penerimaan` | `historical_alokasi` hanya baca |
| 3. Kas & pengeluaran rutin | `expense_petty_cash`, `petty_cash_vuca_sustain`, `petty_cash_master`, `pengajuan_rutin`, `pembayaran_rutin`, `request_mutasi` | |
| 4. Plan tagih | `plan_tagih`, `actual_plan_tagih` | |
| 5. PR | `non_rutin`, `request_pr_stok`, `pr_asset`, `app_pr_stock`, `pr_rutin`, `closed_pr` | |
| 6. PO & invoice beli | `purchase_order`, `approval_po`, `purchase_order_payment`, `closed_po`, `purchase_request`, `ros`, `metode_pembelian` | Dipecah 6a (PO versi 2) dan 6b (jalur lama) |
| 7. Stok & asset | `incoming_stok`, `incoming_departemen`, `incoming_asset`, `outgoing_stok_atk`, `adjustment_stock`, `asset`, `asset_planning` | |
| 8. Budget | `budget_coa`, `budget_rutin`, `budget_periodik`, `approval_perubahan_budget` | |
| 9. Master & settings | `coa_expense`, `master_bank`, `master_customers`, `supplier`, `departements`, `employees`, `unit`, `unit_packing`, `accessories`, `accessories_category`, `users`, `permissions`, `menus` | Password, token, OTP tidak pernah dicatat; perubahan izin dicatat per permission |
| 10. Penutupan | Regresi semua modul, TI-09 lintas modul, teks banner halaman, dokumen dan test case | |

### Langkah tiap batch
1. **Cek hidup**: modul ada di menu, ada data/aktivitas terbaru. Yang tampak mati ditanyakan dulu, tidak dikerjakan diam-diam (terutama `penerimaan`, `metode_pembelian`, `ros`, `pr_rutin`, `pembayaran_rutin`).
2. **Petakan** semua method: tulis, baca, ekspor, cetak; cabang sukses/gagal/commit; tabel yang berubah.
3. **Implementasi**: peta modul, sambungkan kait, `activity_history_link()` (`helpers/audit_trail_helper.php`) di daftar modul.
4. **Tes**: skenario dan klasifikasi per modul; suite `activity_log`, `audit_trail`, dan tes modul yang sudah ada (bandingkan kegagalan dengan sebelum perubahan).
5. **Uji browser lokal**: backup database dulu; tiap aksi tulis dijalankan; buka halaman tidak menambah catatan; periksa isi Detail (tidak ada kode mentah atau id internal).
6. **Sebelum commit**: semua file yang dipakai sudah masuk git (termasuk `assets/`), tes dari salinan bersih `git archive`.
7. Perbarui `docs/task-progress.md`, lapor, tunggu persetujuan commit/push.

### Pelajaran Tahap 1 yang wajib diterapkan
- Periksa default kolom sebelum membandingkan (`decision` sudah `approved` sebelum diputuskan).
- Kode status harus diberi nama; waspada enum yang tidak cocok dengan nilai di kode.
- Aksi per baris harus menyertakan header supaya punya nomor dokumen.
- Id internal diganti nomor yang dikenal user.
- Penolakan izin dan aksi terhenti sudah ditangani terpusat (`Module_audit_recorder`, `Auth::restrict`).

### Dokumen
Batch 0 mencatat permintaan sebagai AL-R-06 di `specs/docs/requests.md`, menulis rencana ini ke `docs/implementation-plan.md`, dan menambah pemetaan aksi Tahap 2 di `specs/docs/activity-log/fr-nfr-activity-log.md`.

### Di luar cakupan
- Modul ERP lama di luar finance/pembelian/master.
- Port dan deploy ke server.
- Bug lama di luar pencatatan (termasuk edit Expense yang bisa menimpa baris dokumen lain; sudah ada saran sesi terpisah). Bug baru yang ditemukan saat uji dicatat dan dilaporkan, tidak diperbaiki tanpa izin.
- `constants.php`, `piutang.php`, dan perubahan lokal lain tetap tidak ikut commit.

### Verifikasi akhir (Batch 10)
- Semua method tulis modul cakupan terklasifikasi (tes klasifikasi hijau).
- TI-01, TI-03, TI-08, TI-09 diulang lintas modul; `Mysql_test` di database buangan.
- Uji browser satu alur penuh pembelian (PR → PO → Receive Invoice → Request Payment → bayar → Jurnal All) dengan riwayat tersambung.
- Daftar **Log lama** baru hanya berasal dari modul di luar cakupan.

## Activity Log Tahap 1: ganti menu (25 Desember 2026)

1. `activity_log/migrations/003_activity_log_menu.sql` dan rollback.
2. `Audit_trail::index` mengarahkan ke `activity_log`.
3. Verifikasi: tes, migrasi di DB lokal dan database buangan. Tanpa uji web, commit, atau deploy.

## Activity Log Tahap 1e: Penerimaan (25 Desember 2026)

1. `libraries/Receipt_activity.php` dan trait `Receipt_activity_hook.php` untuk `penerimaan_uang`, `alokasi`, `unlocated_penerimaan`.
2. `Audit_endpoint`: kait opsional `endpointContext`.
3. Lihat Riwayat di daftar ketiga modul.
4. Verifikasi: tes skenario, tes kait, suite terdampak dibandingkan `HEAD`. Tanpa uji web, commit, atau deploy.

## Activity Log Tahap 1d: Invoicing (25 Desember 2026)

1. `invoicing/libraries/Invoice_activity.php` di atas `Audit_documents`.
2. Kait di `beginAudit`/`completeAudit` dan `write_vuca`; `Invoice_writer::$savedId` untuk invoice Vuca baru.
3. Lihat Riwayat di daftar invoice.
4. Verifikasi: tes skenario, tes kait, suite terdampak dibandingkan `HEAD`. Tanpa uji web, commit, atau deploy.

## Activity Log Tahap 1c: Pembayaran (25 Desember 2026)

1. `pembayaran_material/libraries/Payment_activity.php` di atas `Audit_documents`; kait di `beginAudit`/`completeAudit`.
2. Aksi Bayar untuk jalur transfer dan jalur lama; alur PO lama hanya aksi dan nomor.
3. Lihat Riwayat di antrean transfer dan record Payment List.
4. Verifikasi: tes skenario, tes kait, suite terdampak dibandingkan `HEAD`. Tanpa uji web, commit, atau deploy.

## Activity Log Tahap 1b: Request Payment (25 Desember 2026)

1. `libraries/Audit_documents.php` (foto banyak dokumen, dipakai juga tahap berikutnya) dan `request_payment/libraries/Rp_activity.php`.
2. Kait di `beginAudit`/`completeAudit` kedua controller; foto lewat koneksi baca terpisah (juga diterapkan ke Expense).
3. Tombol Lihat Riwayat di daftar Request Payment, Approval, dan Record.
4. Verifikasi: tes skenario, tes kait, suite audit. Tanpa uji web, commit, atau deploy.

## Activity Log Tahap 1a: modul Expense (25 Desember 2026)

Cakupan: seluruh `expense/controllers/Expense.php` (kasbon, expense report, petty cash, transport, pengembalian): 23 method tulis, 69 method baca.

1. `expense/libraries/Expense_activity.php`: foto dokumen di `beginAudit`, pembanding di `completeAudit`; nama aksi, nilai sebelum/sesudah, dokumen terkait.
2. Baca yang sukses dan cetak: baca tidak disimpan (`read`), cetak dicatat sebagai `Cetak`.
3. "Akses ditolak" untuk self-approval, kasbon tidak dapat diakses, dan tanpa hak verifikasi.
4. Tombol Lihat Riwayat di daftar modul (hanya bila punya `Activity_Log.View`).
5. Verifikasi: tes baru, seluruh suite audit dibandingkan dengan hasil sebelumnya (115/117). Tanpa uji web, commit, atau deploy.

Tidak diubah: aturan izin dan alur simpan yang ada. Menu Audit Trail tetap sampai kelima modul selesai.

## Activity Log Tahap 0: fondasi (25 Desember 2026)

Konsep: `specs/docs/activity-log/` (AL-R-01..04). Modul bisnis belum diubah (Tahap 1). Menu Audit Trail diganti di akhir Tahap 1; Tahap 0 dibuka lewat URL `/activity_log`.

1. Fase 0: dokumentasi. Selesai bila keputusan menu tercatat.
2. Fase 1: skema di `activity_log/migrations/` (`logs` + `action`, `ref_no`, `changes`; tabel `log_refs`; permission `Activity_Log.View` tanpa menu). Selesai bila migrasi bisa diulang dan log lama tidak berubah.
3. Fase 2: `libraries/Audit_changes.php` (field terdaftar, nominal dinormalisasi, rekening disamarkan, baris detail, batas ukuran). Bergantung: tidak ada.
4. Fase 3: `Audit_logger` dan `Module_audit_recorder` menerima `action`, `ref_no`, `changes`, `refs`; kolom baru hanya ikut INSERT bila diisi; login/logout diberi aksi. Bergantung: Fase 1, 2.
5. Fase 4: modul `activity_log` (daftar, filter, Detail, Lihat Riwayat, Export CSV; `Activity_Log.View` di setiap endpoint). Bergantung: Fase 1, 3.
6. Verifikasi: tes baru, 7 tes `audit_trail`, migrasi di DB lokal. Tanpa uji web, commit, atau deploy.

Urutan deploy: migrasi dulu, baru kode.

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
3. Tes di `Piutang_aging_test`.

## Nomor voucher BBK tersimpan, urut waktu proses per company per bulan (9 Desember 2026)

> Diubah 15 Desember 2026: bulan BBK mengikuti tanggal bayar; urutan tetap mengikuti proses. Lihat `docs/task-progress.md`.

Rencana lengkap: `C:\Users\Febry\.claude\plans\1-waktu-pembayaran-di-mossy-sifakis-of-d6585fe5-584b-425b-aca2-89f842c6604f.md`. Keputusan user: urutan dan bulan/tahun BBK mengikuti waktu pembayaran diproses (`tr_payment_paid.created_on`), per company, nomor disimpan permanen, berlaku mulai Desember 2026, semua pembayaran ikut (transfer + jalur lama + Payment Hutang Petty Cash), nomor Desember lama boleh berubah, urut 2 digit.

1. Fase 1: migration `pembayaran_material/migrations/002_*` (`tr_bbk_voucher`) + library `Bbk_voucher` + unit test.
2. Fase 2: penulis nomor di `save_transfer_payment` dan `save_payment` (satu transaksi dengan `tr_payment_paid`, di bawah lock `Payment_reference`). Bergantung pada fase 1.
3. Fase 3: pembaca `Rp_transfer_record::voucherNo` (tersimpan dulu; diproses sebelum Desember 2026 = hitung lama) dan export Report Pembayaran. Bergantung pada fase 1.
4. Fase 4: CLI backfill `pembayaran_material/cli/backfill_bbk_2026_12.php` (dry-run default, `--apply`). Eksekusi ke DB nyata hanya dengan izin user.
5. Fase 5: dokumentasi/checkpoint.

Urutan deploy wajib: migration 002, backfill `--apply`, baru kode penulis.

## Upgrade development ke PHP 8.5.12, pendekatan patch (3 Desember 2026)

Rencana lengkap: `C:\Users\Febry\.claude\plans\lanjut-pakai-pendekatan-patch-snuggly-lightning.md`. Keputusan: patch per file dari `upgrade/php-8.5` (bukan merge), `vendor/` tetap dilacak, image `php:8.5.12-apache-trixie`.

1. Fase 0: worktree `scratch/worktrees/php85-dev`, branch `upgrade/php-8.5-dev`; baseline suite PHP 7.4.
2. Fase 1: fondasi runtime (Dockerfile, php.ini, composer, system/, adapter library, tools/php85) dan `vendor/` dari lockfile di image 8.5.12. Bergantung pada fase 0.
3. Fase 2: patch kompatibilitas kode aplikasi; file yang diubah `development` di-merge 3-arah dan konflik fitur memakai versi `development`; lint seluruh `application/`. Bergantung pada fase 1.
4. Fase 3: suite audit penuh (E_ALL) dibanding baseline 7.4, tes klien Node, cek akses `uploads/pph_*`. Bergantung pada fase 2.
5. Fase 4: `docs/php85-release.md`, checkpoint akhir, laporan. Bergantung pada fase 3.

## Record Request Payment: PDF dokumen pengajuan, RP-R-40..42 (30 November 2026)

Sumber: `specs/docs/request-payment`. Keputusan user: hasil berupa file `.pdf` terunduh; filter Kategori per dokumen; Cetak Dokumen per item memakai mesin yang sama.
Pendekatan: PDF dirakit di browser (`pdf-lib` menyalin PDF/gambar utuh; cetakan HTML difoto `html2canvas`, teksnya tidak bisa diseleksi).

1. Mesin PDF `assets/js/rp-document-pdf.js` + gerbang: user memeriksa hasil per kategori. Kriteria: bentuk sama dengan print per item, lampiran lengkap, kegagalan ditandai.
2. Data server: `Rp_transfer_record::documentList`, endpoint `document_package`, lampiran Refill Petty Cash.
3. UI: tombol detail, PDF per baris, modal export (Excel / PDF), Select all. Bergantung pada gerbang fase 1.
4. `print_transfer_document.php` memakai mesin yang sama. Bergantung pada gerbang fase 1.

## Alokasi Penerimaan: Unlocated → Penerimaan Piutang, AP-R-35..43 (30 November 2026)

Sumber: `specs/docs/alokasi-penerimaan` (origin/development 702e664b), hanya bagian "Siap dikerjakan" (AP-R-42). Bagian draft (Pengembalian Kasbon, Mutasi, Transaksi Bank, Pembayaran, Dashboard, Kalibrasi) tidak dikerjakan.

Fase (berurutan):
1. Skema + config: tabel `tr_unlocated_penerimaan` (migrasi `unlocated_penerimaan/migrations/001`), `$config['coa_penerimaan_belum_teridentifikasi']` di `config/piutang.php` (diisi user; kosong = Proses ditolak).
2. Tab Belum Diproses: Proses (pop-up Detail Transaksi Bank → Data Unlocated → Jurnal) membuat nomor `UNL-YYMMNNNNN` + jurnal `tr_jurnal` jenis `Unlocated Penerimaan` (Dr Bank / Cr Penerimaan Belum Teridentifikasi, tanggal = tanggal rekening koran, company dari pemilik rekening `Expense_company::bankCompanyId`). Rollback pilihan B: hanya split Unlocated; transaksi jadi "Sebagian", modal Alokasi mengisi sisa.
3. Tab Sudah Diproses: Pindahkan ke Invoice (jenis 2→1) / Kwitansi Deposit (2→8, 1 data, KD Menunggu Pembayaran). Draft Penerimaan Piutang menampilkan referensi UNL.
4. Jurnal Penerimaan Piutang: baris kas Dr Penerimaan Belum Teridentifikasi bila split berasal dari UNL (jalur baru `Consulting_receipt::preview` dan jalur invoice lama). Company invoice wajib sama dengan company UNL.
5. Jurnal All: kategori `Unlocated Penerimaan` di tab Penerimaan (RCV), posting BUM ke accounting company UNL lewat `jurnal_penerimaan/save_posting_jurnal`.
6. Tab Daftar UNL (status, dipakai di, link jurnal, card Belum diterima per company, cari dua arah) + nomor UNL di Status Alokasi dan pencarian Alokasi.

Kriteria: `test-case-unlocated.md` UNL-01..12, N1..N4, R1..R7 dan `test-case-penerimaan-piutang.md` PP-01/05/09/11 terpetakan ke tes otomatis; jurnal seimbang; sukses ditentukan setelah commit; tampilan Penerimaan Piutang tidak berubah selain referensi UNL.
Dependensi: kode `unlocated_penerimaan` lokal (audit recorder, belum commit) jadi dasar. DB lokal Docker (`database.php` development → `mysql`).

## Perbaikan keamanan request_payment: upload dan SQL injection (25 November 2026)

Fase: (1) whitelist upload + `.htaccess`; (2) escape/binding SQL; (3) blokir `request_payment_backup`; (4) test dan dokumentasi. Kriteria: input normal berperilaku sama, input berkutip tidak mengubah SQL, script tidak bisa diunggah atau diakses dari `assets/expense/`. Di luar cakupan: temuan audit lain dan modul lain yang memakai `allowed_types = '*'`.

## Request Payment → Payment: specs RP-R-36..39 + UI mockup (25 November 2026)

### Context
Spec `specs/docs/request-payment/` di-update di commit `e5cc29a9` (RP-R-36..39, 24–25 Nov 2026). Kode yang sudah ada (`2298698e`, flag `RP_TRANSFER_ENABLED`, migrasi 012/013) baru mencakup RP-R-01..35. Perubahan RP-R-36..39:
- RP-R-36/38: **Payment Bank = nominal transfer ke penerima** (bukan total keluar bank). Bank Charge = biaya yang dipotong bank. Jurnal **Cr Bank 2 baris (TRF + BIAYA TRANSFER)**. Administrasi Bank otomatis = Payment Bank + Bank Charge − Total Payment (Dr kalau ditanggung perusahaan, 0 kalau ditanggung penerima, Cr kalau Payment Bank diperkecil padahal bank tidak memotong). Gratis = transfer penuh, charge 0, tanpa baris admin. "Kontrol" dan "Isi otomatis" dihapus.
- RP-R-37/39: Record Payment mendapat tombol **Voucher** (Bukti Bank Keluar format "BBK (2)", Debit/Kredit, print → PDF) dan **Preview Jurnal** di View.
Ditambah atas permintaan user: **UI semua halaman disamakan dengan mockup** (selisih RP-R-01..35 hasil perbandingan view vs mockup).

Keputusan user (25-Nov-2026): cakupan UI semua halaman; voucher ikut mockup (logo + TTD Tati Rina / Fikri Darmawan A hanya STM, Sustain/Vuca nama company + TTD kosong); no voucher dihitung saat cetak (tanpa migrasi); catatan "Dipecah otomatis" tidak dibuat.

Yang sudah benar dan **tidak** diubah: `Rp_transfer::totals()` (`bank` = transfer + admin = total keluar bank) sudah sesuai RP-R-36 untuk Atur Pembayaran, Approval, Excel JUMLAH DIBAYARKAN BANK, ringkasan per company. Mode `free` sudah memberi transfer penuh + charge 0.

Langkah awal tiap sesi: catat rencana ini di `docs/implementation-plan.md` dan checkpoint di `docs/task-progress.md` (aturan AGENTS.md). File lain yang sedang dimodifikasi di workspace (voucher repair, piutang, dsb.) tidak disentuh dan tidak ikut commit.

### Fase 1 — Jurnal & Form Payment (RP-R-36/38)
`application/modules/pembayaran_material/libraries/Rp_transfer_payment.php`
- `actual()`: input `payment_bank` = transfer (default = transfer rencana sesuai mode aktual dari `Rp_transfer::totals()`), boleh diedit, wajib > 0. `bank` (total keluar) = payment_bank + charge; `adjustment` = payment_bank + charge − net (rumus sama dengan sekarang, jadi tidak ada perubahan skema). Hapus syarat kontrol `payment_bank === received + charge`. Pertahankan: mode `free` → charge harus 0. `difference` = mode beda ∨ charge ≠ default ∨ payment_bank ≠ transfer rencana. Kembalikan juga `transfer` = payment_bank.
- `journal()`: ganti 1 baris Cr Bank jadi 2: `"{bank} - TRF ke {nama}"` (kredit = payment_bank) dan `"{bank} - BIAYA TRANSFER ke {nama}"` (kredit = charge; dilewati bila 0 lewat `$add`). Label admin: "Biaya Transfer - {no dokumen}" (Dr) / "Admin dipotong dari transfer, bank tidak memotong biaya - {no dokumen}" (Cr).
- Penyimpanan tetap: `payment_approve.payment_bank` = total keluar bank (`actual['bank']`), sehingga Jurnal All, laporan lama dan `Rp_transfer_record::comparison()` (`received = payment_bank − charge`) tidak berubah.

`application/modules/pembayaran_material/views/transfer_payment.php`
- Payment Bank default = `planned['transfer']`, hint "nominal transfer ke penerima (baris TRF di jurnal)".
- Hapus baris Kontrol + tombol Isi otomatis. Tambah baris: Transfer ke penerima (= Payment Bank, tanda oranye bila beda dari pengajuan), Bank Charge (hint default sesuai mode), Total keluar bank (transfer + charge), Administrasi Bank (otomatis + keterangan Dr/0/Cr).
- JS `refresh()`: tidak lagi memblok pada kontrol; validasi Payment Bank > 0, keterangan wajib bila mode/charge/transfer beda. Saat ganti admin aktual: charge = default mode, payment_bank = transfer mode.

Tes: update `request_payment/tests/Rp_transfer_test.php` (baris 53–63, 116–123): kasus ditanggung penerima (2.000.000 − 2.500), ditanggung perusahaan, gratis, Payment Bank diperkecil → Cr admin, 2 baris Cr bank, balance.

### Fase 2 — Record Payment: Preview Jurnal + Voucher (RP-R-37/39)
`application/modules/record_request_payment/`
- `libraries/Rp_transfer_record.php`: fungsi `journalRows($db, $idPayment)` membaca `tr_jurnal WHERE no_transaksi = id_payment` (jurnal yang benar-benar disimpan, bukan dihitung ulang); fungsi `voucherNo($db, $group)` = `YYYY-{COMPANY}/BBK/{romawi}/{urut 2 digit}`, urut berdasarkan `id_payment` di antara transfer paid company + bulan `tgl_bayar` yang sama.
- `controllers/Record_request_payment.php`: `payment_detail` kirim jurnal; method baru `print_voucher($id)` (permission view yang sama, audit seperti `payment_detail`).
- `views/payment_detail.php`: samakan isi dengan modal mockup: tabel info (No. Pengajuan/Transfer/company, Tgl Bayar + bank, Transfer ke, Keterangan, Bukti bayar), tabel perbandingan (label "Bank charge (dipotong bank)", baris beda kuning), tabel dokumen (Dokumen, Kategori, Request By, Dibayarkan), **Preview Jurnal** (Company, COA, Nama Account, Keterangan, Debit, Kredit, Balancing; baris bank berlatar), tombol Voucher di bawah.
- `views/print_voucher.php` baru: HTML mandiri A4 portrait sesuai `vcHtml` mockup (min 7 baris, Total Debit/Kredit, Disetujui/Kasir), `window.print()` saat load. Logo STM: pakai `assets/images/logo_sentral.png` bila sama dengan logo di mockup, kalau tidak, simpan logo base64 mockup sebagai file di `assets/images/`. Nama TTD STM sebagai konstanta di view (shortcut: pindah ke config bila TTD berganti).
- `views/record_payment.php`: header jadi NO. PAYMENT, NO. PENGAJUAN, PENERIMA, DOKUMEN, REQUEST PAYMENT, PAYMENT, PERBEDAAN, KETERANGAN PEMBAYARAN, ACTION; baris beda diberi tanda; tombol View + Voucher; isi kolom Request Payment/Payment sesuai mockup ("sesuai pengajuan" / "tanpa admin").

### Fase 3 — UI halaman lain (RP-R-01..35, hasil perbandingan)
Hanya pada cabang transfer (`Rp_transfer::enabled()`), pakai komponen/kelas yang sudah dipakai view sekitarnya.
1. **Request Payment** `request_payment/views/rp_index.php`: catatan "Kolom ADMIN per dokumen dihapus… Dibayarkan = DPP + PPN − PPh".
2. **Atur Pembayaran** `atur_pembayaran.php` + `assets/js/request-payment-transfer.js`: hint asal rekening (otomatis dari dokumen / diubah / gabungan isi ulang), datalist bank (dari master bank yang sudah dipakai sistem), cek klien admin ditanggung penerima < dibayarkan + pesan "Rekening tujuan belum lengkap", judul "Penerima dokumen: …" bila nama kosong, kalimat intro, step admin 1.
3. **Approval** `approval_request_payment/views/detail.php` (+ controller bila perlu data asal rekening): kartu JUMLAH TRANSFER; Rincian Transfer 7 kolom (tambah DOKUMEN, TOTAL DIBAYARKAN) + badge jumlah + kalimat penjelasan; rekening tampil read-only dengan tombol **Edit rekening** → modal, catatan "diubah approver, dari: …" (data asal: rekening saat diajukan; cek apakah sudah tersimpan di `tr_rp_transfer`, kalau tidak, bandingkan dengan rekening dokumen); kolom TRANSFER ke posisi 2; kalimat footer.
4. **Record Request Payment**: `index.php` kolom JUMLAH TRANSFER, urutan tombol export; `items.php` kolom TANGGAL PENGAJUAN + APPROVER, badge "N lampiran tambahan", urutan kolom mockup; `detail.php` kartu JUMLAH TRANSFER, Rincian Transfer dengan DOKUMEN + TOTAL DIBAYARKAN, "STATUS BAYAR", catatan; `transfer_export.php` jadi modal di halaman Batch yang refresh saat filter berubah (endpoint data JSON dari logika filter yang ada), kolom Diputuskan, "Transfer ikut x dari y", Status PGJ, Dibayarkan, catatan; info Excel memuat status, kategori, daftar PGJ.
5. **List Request Payment** `pembayaran_material/views/list_request_payment.php`: transfer jadi baris tabel utama (bukan kotak kedua), kolom Tgl Approve + Currency, angka = Jumlah Transfer (`planned['transfer']`), checkbox di kolom terakhir dengan aturan 1 payment = 1 transfer, tombol header Back/Clear/Proses bekerja pada transfer, catatan beda PGJ lengkap.

Setiap sub-langkah = 1 batch kecil, update checkpoint setelah selesai.

### Verifikasi
- Lint: `docker exec -w /var/www/html sendigs_ss php -l <file>` untuk tiap PHP yang diubah; `node --check assets/js/request-payment-transfer.js`.
- Tes (container PHP, DB tes terisolasi), flag aktif dan tidak aktif: `request_payment/tests/Rp_transfer_test.php`, Batch1–5, Audit_test; `approval_request_payment/tests/Audit_test.php`; `record_request_payment` Audit, Tabs*, Items_export, `Tabs_client_test.js`; `pembayaran_material` Batch1–2, Selection, Payment_rounding*, Periodic_tax_settlement, View_payment_new, Journal_validator. Tambah tes untuk `journalRows`/`voucherNo` dan perhitungan Fase 1.
- Uji web tidak dilakukan (instruksi user); `node specs/docs/request-payment/smoke-test.js` hanya sebagai acuan perilaku mockup.

### Risiko / TODO
- Jurnal transfer yang sudah tersimpan dengan pola lama (1 baris Cr bank) tetap apa adanya; Preview Jurnal & Voucher menampilkan apa yang tersimpan.
- No voucher dihitung saat cetak: berubah bila ada payment transfer yang dihapus di bulan yang sama.
- Migrasi 012/013 + flag belum aktif di development/production (di luar cakupan, sama seperti rilis `2298698e`).
- Commit/push hanya bila diminta user; file workspace lain yang belum di-commit tidak ikut.

## Request Payment per transfer (specs `3dee415f`)

1. Siapkan migrasi SQL aditif dan pemeriksaan schema. Implementasikan Atur Pembayaran, grup, rekening, lampiran dan snapshot pajak dari sisi ERP.
2. Hubungkan Approval dan Record dengan transfer, pertahankan approval per dokumen dan akses saat ini. Validasi subtotal setelah reject, dan riwayat PGJ lama.
3. Catat Payment per transfer dan buat jurnal staging. Posting lewat Jurnal All. Pertahankan jalur khusus Hutang Petty Cash. Refill boleh digabung sesama Refill dalam satu transfer (keputusan 30 Nov 2026); Refill dicampur kategori lain tetap ditolak.
4. Lengkapi Plan Cash Flow, cetak lampiran, Record Payment, serta verifikasi lokal alur, migrasi dan workbook. Serahkan SQL dan langkah rilis manual.

### Rilis manual

1. Pilih schema ERP production dan buat backup. Jalankan `request_payment/migrations/012_check_rp_transfer.sql`. Periksa engine InnoDB, tipe PK detail/header INT, `bank_charge` bertanda, dan `admin_charge_bearer`. Jika tabel alias belum ada, jalankan `jurnal_all/migrations/008_payment_reference_aliases.sql` di schema ERP yang sama.
2. Jalankan `request_payment/migrations/012_create_rp_transfer.sql`, lalu ulangi preflight untuk memeriksa kedua tabel, kolom, dan indeks.
3. Deploy aplikasi dengan `RP_TRANSFER_ENABLED` belum diaktifkan. Jalankan `013_register_record_payment.sql` untuk sidebar. Skrip memakai permission `Record_Request_Payment.View` yang sudah ada. Output kosong berarti anchor atau permission perlu diperiksa. Verifikasi rekening bank aktif dan COA di tujuan accounting STM, Sustain, Vuca, serta akses Approval, Record dan Payment. Pastikan PHP `fileinfo` aktif dan batas upload PHP serta `max_allowed_packet` mendukung lampiran 5 MB. Maksimal 10 file per pengajuan atau payment, dibatasi juga oleh `post_max_size` di server.
4. Set `RP_TRANSFER_ENABLED=1` pada lingkungan proses PHP setelah verifikasi. Jika perlu menahan rilis, hapus flag untuk menutup pengajuan baru. Pertahankan kode dan schema untuk menyelesaikan PGJ per transfer yang sudah terbentuk. SQL tidak mengubah histori atau engine yang ada.

### Finalisasi & rilis ke development (disetujui 24 November 2026; F1–F5 selesai, commit `2298698e` di `origin/development`)

Kondisi awal: implementasi fase 1–4 ada di workspace, belum di-commit, dan bercampur dengan pekerjaan lain (voucher repair BK-1026-0002, normalisasi keterangan Payment, piutang/alokasi). Spec satu-satunya `3dee415f` (RP-R-01..35). Migrasi 012/013 baru dijalankan di Docker lokal. Flag `RP_TRANSFER_ENABLED` belum aktif.

Keputusan user (24-Nov-2026):
- Rilis **hanya ke branch `development`**: push kode saja. Migrasi 012/013 tidak dijalankan di DB development, flag tidak diaktifkan, tidak ada deployment aplikasi, dan tidak ada publikasi ke `main`. Jalur legacy tetap jalan karena dijaga oleh `Rp_transfer::enabled()` dan `Rp_transfer::installed()`.
- Nominal admin **bebas** (RP-R-31), sesuai kode sekarang. Tidak ada perubahan kode untuk ini.

| Fase | Tujuan | Dependensi | Selesai bila |
|---|---|---|---|
| F1 Gap check | Cocokkan kode dengan spec per menu | — | Daftar gap kosong atau sudah ditambal + tes |
| F2 Regresi | Suite terdampak, flag mati **dan** hidup | F1 | Semua lulus di kedua mode; `installed()=false` teruji |
| F3 E2E lokal | Satu PGJ lewat seluruh alur di Docker lokal | F2 | 1 BK per transfer, jurnal balance, data legacy tetap |
| F4 Paket terisolasi | Worktree dari `origin/development`, hanya file/hunk transfer | F3 | Diff hanya file transfer, suite F2 lulus di worktree |
| F5 Push development | 1 commit ke `origin/development` | F4 | Commit ada di `origin/development`, `origin/main` tidak berubah |
| F6 Dokumentasi | Rencana + checkpoint | F5 | Hash commit, file paket, hasil tes, TODO tercatat |

Di luar cakupan (TODO rilis berikutnya): migrasi 012/013 di DB development dan production, mapping bank/COA per company oleh IT, grant permission `Record_Request_Payment.View`, letak menu Payment List, aktivasi flag, uji Finance, merge ke `main`, dan file sumber `specs/input/Request Payment/` + `specs/docs/requests.md` yang tidak ada di repo.

**F1 Gap check (baca kode, tanpa rombak):** periksa per menu terhadap ringkasan spec (`specs/docs/request-payment/index.html` bagian "Ringkasan Perubahan"):
- Request Payment: kolom ADMIN per dokumen hilang hanya pada mode transfer; Atur Pembayaran (gabung/pisah, rekening otomatis untuk 1 dokumen dan kosong untuk gabungan, lampiran tambahan, keterangan finance RP-R-33).
- Approval: kolom Jumlah Transfer, Rincian Transfer, edit rekening saja dan terkunci setelah simpan, reject per dokumen menghitung ulang transfer, transfer batal bila semua dokumen ditolak.
- Record: Excel Print per PGJ dan Export beberapa PGJ (filter tanggal diputuskan wajib, status per transfer, kategori; urut STM, Sustain, Vuca; TOTAL per company dan GRAND TOTAL), status Belum/Sebagian/Sudah, Print Dokumen memuat lampiran tambahan.
- Payment: pilih per transfer, kolom form disamakan, PPh = DPP × tarif, Bank Charge default dari admin dan keterangan wajib bila beda, 1 BK per transfer (RP-R-35), Cr Bank 1x per transfer, baris 0 tidak diposting.
- Opsional: jalankan `node specs/docs/request-payment/smoke-test.js` (butuh jsdom) sebagai acuan perilaku mockup, bukan kode aplikasi.
Gap yang ditemukan ditambal sebagai batch kecil dengan tes; jangan ubah fase lain tanpa alasan.

**F2 Regresi (di container PHP, database tes terisolasi; `docker exec -w /var/www/html sendigs_ss php <test_path>`):** `request_payment` (Rp_transfer_test, Batch1–5, Audit_test), `approval_request_payment/Audit_test`, `record_request_payment` (Audit, Tabs*, Items_export, Tabs_client_test.js), `pembayaran_material` (Batch1–2, Selection, Payment_rounding*, Periodic_tax_settlement, View_payment_new, Journal_validator), resolver `jurnal_all`. Uji dengan flag aktif dan tidak aktif; PGJ legacy (admin per dokumen) harus tetap jalan.

**F3 Verifikasi lokal end-to-end (Docker lokal, flag aktif hanya di lokal):** buat 1 PGJ berisi transfer tunggal, transfer gabungan beda kategori, Refill Petty Cash (transfer tersendiri), dan 1 dokumen yang di-reject. Approve → Record (cek Excel) → Payment dengan Bank Charge beda dari admin → posting via Jurnal All. Cek: 1 BK per transfer, jurnal balance, COA sesuai mapping lokal, jumlah baris PGJ/detail/payment/jurnal legacy sama sebelum dan sesudah.

**F4 Paket terisolasi (pola rilis non-consulting 23-Nov):** buat worktree dari `origin/development` (HEAD `0209c580`), misalnya `scratch/publish-rp-transfer-development-<tanggal>`. File transfer murni (termasuk `assets/js/request-payment-transfer.js`) (untracked) masuk utuh: `request_payment/libraries/`, `atur_pembayaran.php`, `transfer_tutorial.php`, migrasi 012/013, `Rp_transfer_test.php`, `record_request_payment/libraries/` dan view `payment_detail`, `print_transfer_document`, `record_payment`, `transfer_export`, `pembayaran_material/libraries/Rp_transfer_payment.php`, `views/transfer_payment.php`. File yang tercampur (controller/model/view Approval, Record, Request_payment, Pembayaran_material, `list_request_payment.php`, `index_payment_new.php`) dipilah per hunk; file tanpa perubahan transfer (`constants.php`, `piutang.php`, `Payment_voucher_repair.php`, `print_cash.php`, `detail_approve*.php`, tes Batch1–2 dan `Selection_fixture` Payment, file voucher-repair/remote, `docs/` bersama, `config/development/database.php`) tidak ikut paket ini. Jalankan ulang suite F2 di worktree untuk memastikan paket berdiri sendiri.

**F5 Push development:** satu commit `feat(request_payment): transfer per PGJ (RP-R-01..35)` ke `origin/development`; `main` tidak disentuh. Setelah itu sinkronkan branch lokal `development` tanpa menimpa perubahan lokal yang belum di-commit. Runbook "Rilis manual" di atas (migrasi, flag, production) **tidak** dijalankan pada rilis ini.

Risiko: pemilahan hunk bisa menyeret atau meninggalkan hunk (dimitigasi dengan tes di worktree); kode berjalan di development tanpa tabel transfer, sehingga jalur legacy bergantung pada `installed()` yang mengembalikan false (wajib teruji di F2); format Excel/jurnal belum dicocokkan dengan file sumber asli.

## Perbaikan lock posting Payment STM (24 November 2026)

1. Perbaiki pembacaan counter di koneksi accounting pemegang lock. Pertahankan routing pemanggil lama dan uji model asli dengan fixture InnoDB/MyISAM dan batas waktu lock.
2. Rilis patch terisolasi ke main dan development. Verifikasi versi aplikasi yang melayani posting.
3. Rekonsiliasi BK--1126-0041 secara baca-saja. Jika deployment terverifikasi, request lama berakhir, fingerprint cocok, staging pending dan accounting kosong, ubah satu registry menjadi `failed_safe` dengan advisory lock dan verifikasi commit. User melakukan posting ulang.

## Normalisasi no_transaksi Payment: ID approval -> voucher — 24 November 2026

Status: rencana, belum dieksekusi. Data dari DB remote db_sendigs_ss (206.84.97.107), read-only. Payment Hutang Petty Cash dikecualikan (6 grup).

### Context
45 grup jurnal Payment di tr_jurnal masih memakai ID approval (payment_approve.id) sebagai no_transaksi, bukan voucher (id_payment): 44 pending, 1 posted; 44 bertanggal Juli-Desember 2025, 1 bertanggal 2026-09. Karena nomor approval dan voucher berbagi pola BK--MMYY-NNNN, kunci ini bertabrakan dengan voucher transaksi lain: pencarian salah sasaran, Payment_reference::inspect memblokir posting ('collision'/'ambiguous'). Tujuan: setiap grup Payment dikunci voucher, nomor lama tercatat di tr_jurnal_payment_reference_aliases, tanpa mengubah nominal/COA/tanggal dan tanpa menulis accounting.

### Alat yang dipakai ulang (tanpa kode baru untuk Batch 1-2)
- Payment_normalization (libraries/Payment_normalization.php) via controllers/Payment_reference_cli.php `normalize dry-run|apply|verify|rollback`, manifest + backup di luar document root (PAYMENT_MANIFEST).
- inventory() hanya menandai eligible bila nomor voucher tujuan kosong (baris 105), jadi rantai diurai dengan menjalankan ulang putaran: tiap apply membebaskan nomor untuk putaran berikutnya. Penggabungan beberapa grup ke satu voucher hanya bila company dan tanggal sama (baris 110). run() commit per item dengan cek fingerprint, alias, verifikasi relasi, rollback per item.
- Prasyarat remote sudah ada: tabel aliases (InnoDB, 1945 alias aktif), tr_jurnal_postings, kolom tgl_posting/posted_by.

### Pembagian 45 grup
| Batch | Grup | Isi | Syarat |
|---|---|---|---|
| 1 | 4 | Tujuan kosong: BK--1125-0035->BK--1125-0019, BK--1025-0025->BK--1225-0001, BK--0926-0123,...->BK--0926-0017 (eligible sekarang); BK--1025-0037->BK--1025-0025 (putaran ke-2) | Tidak ada |
| 2 | 31 | 7 grup pending yang tujuannya grup POSTED dengan approval & nominal sama (BK--0825-0015, BK--0925-0002, -0003, -0004, -0011, -0023, -0024) + 24 grup rantai yang berujung di ketujuh grup itu (termasuk gabungan BK--0925-0024 <- 4 grup dan BK--0925-0026 <- 2 grup) | Keputusan finance per kasus (user: "tentukan per kasus") |
| 3 | 10 | Voucher BK-1020111-0725-0031 (4 pending + posted BK--0825-0001 yang dikunci ID approval, isinya KS-2025-00202 yang juga ada di posted BK--0825-0002) + rantai BK--0825-0033; voucher BK-1020112-0725-0001 (2 grup, tanggal & company beda); pasangan BK--0925-0031/BK--0925-0001 (keduanya RQ-2025-00078 Rp500.000, kemungkinan duplikat) + rantai BK--0925-0044 | Keputusan finance; dobel VUCA 101BK2600003/101BK2600005 dicatat saja (keputusan user) |

### Langkah
0. Persiapan: folder bukti C:/web_dev/backups/payment-normalization-20261124/; pastikan tidak ada posting Payment berjalan (lock payment_reference:write bebas), attempt semua failed_safe/committed.
1. Batch 1 (tanpa keputusan): normalize dry-run -> periksa manifest (harus 3 eligible) -> apply -> verify. Ulangi dry-run: BK--1025-0037 harus eligible -> apply -> verify. Hasil: 4 grup berkunci voucher.
2. Batch 2: siapkan lembar keputusan 7 pasangan pending vs posted (dokumen, nominal, company, COA, nomor accounting posted, entri ledger lama) untuk finance.
   - Bila posted benar: grup pending duplikat dikeluarkan dari staging (arsip + hapus, perlu alat kecil baru dengan backup/rollback; dirancang setelah keputusan). Lalu normalize berulang sampai 24 grup rantai berkunci voucher (rantai terpanjang 9 lompatan, perkiraan 9 putaran).
   - Bila pending benar: posting lama harus dikoreksi di ledger perusahaan (MyISAM) - rencana terpisah per kasus, tidak dikerjakan dalam batch ini.
3. Batch 3: lembar keputusan untuk 3 kasus di atas; eksekusi mengikuti keputusan (gabung/split/arsip), lalu normalize.
4. Penutupan: jalankan ulang klasifikasi (skrip keytype read-only) -> target 0 grup Payment pending berkunci ID approval di luar yang ditahan keputusan; inspectForPosting tidak memunculkan blokir baru; pencarian Jurnal All untuk nomor yang dinormalisasi hanya menampilkan transaksi pemiliknya.

### Verifikasi tiap putaran
- verify CLI normalisasi (fingerprint & alias sesuai manifest), hitung ulang klasifikasi, inspectForPosting untuk grup yang disentuh, cek tidak ada baris posted (sts=1) yang berubah.
- Tes lokal yang relevan bila ada perubahan kode: tests/Payment_normalization_test.php, Payment_reference_test.php, Payment_identity_repair_test.php.

### Risiko
- run() commit per item: kegagalan di tengah meninggalkan sebagian item applied (tercatat di manifest, bisa rollback per item).
- Data 2025: konfirmasi finance apakah masih akan diposting; normalisasi tetap memperbaiki relasi walau tidak diposting.
- Refill Pettycash (2 grup berkunci ID approval) belum termasuk; resolver Payment tidak berlaku untuk jenis itu.

## Hotfix performa Jurnal All Batch 2 — 24 November 2026

Status: selesai dan teruji lokal; migration 009 dan deploy menunggu keputusan user. Bukti pada docs/task-progress.md.

1. Prefilter periode di WHERE (HAVING dipertahankan), migration index tr_jurnal(jenis_transaksi,tgl_jurnal), batching fallback javh LIKE dan peta nomor menggantikan loop bersarang.
2. Ditunda: summary ringan (butuh refactor eligible/enrich), index no_reff di tabel accounting MyISAM (ALTER mengunci; tunggu slow log production).

## Hotfix performa Jurnal All — 24 November 2026

Status: Batch 1 selesai dan teruji lokal; Batch 2 menunggu data production. Rencana lengkap: C:/Users/Febry/.claude/plans/ya-susun-rencana-graceful-dawn.md; bukti pada docs/task-progress.md.

1. Batch 1 (hotfix): lewati lookup GL pada list pending, lepas lock session di endpoint baca, cache get_filters dan perlambat debounce cari.
2. Batch 2 (setelah slow log, SHOW INDEX/EXPLAIN production): prefilter periode di WHERE dengan HAVING dipertahankan, migration index hanya bila belum ada, batasi fallback javh LIKE di Report, evaluasi summary ringan.

## Reset Follow Up Piutang 018/VSB/2025 — 23 November 2026

Status akhir: seluruh fase selesai. Produksi verified belum_kirim, saldo121.390.000 tetap, satu log reset ID284. Backup/hasil tes pada docs/task-progress.md; tanpa perubahan aplikasi.

1. Cocokkan produksi: invoice00117-INV-V-26/PT Jiaze Material Indonesia/saldo121.390.000, status diterima, tanpa close atau FU/bukti tambahan. Aturan tab memakai Piutang_aging::ar_status.
2. Backup privat di luar document root; kosongkan hanya field proses AR untuk kembali belum_kirim, pertahankan invoice/saldo/file fisik dan log lama. Tambahkan satu log reset dengan before/after; update+log satu transaksi, fingerprint preview wajib sama.
3. Jalankan self-check, lint, apply terbatas dan verifikasi exact sesudah commit. Tanpa browser, perubahan aplikasi, push/deployment atau pemisahan batch periodik lanjutan.

## Pemecahan PERIODIK-2026-00234 produksi — 23 November 2026

Status akhir: fase1–3 selesai. Enam no_item PI-2026-00006 sampai PI-2026-00011 diterapkan dan diverifikasi READ ONLY sesudah commit. Hanya no_item detail301–306 serta counter PI2026 (5 menjadi11) berubah; tanpa perubahan aplikasi/view/status. Bukti permanen di C:/web_dev/backups/periodik-00234-20261123-141512; hasil tes dan fingerprint pada docs/task-progress.md.

1. Grounding read-only: verifikasi enam item/total 7.279.535, approval, PGJ, pembayaran, jurnal, view aktif dan engine tabel. Hentikan bila ada transaksi aktif atau sudah dibayar.
2. Buat alat CLI khusus batch, preview, backup di luar document root, counter PI melalui helper existing, transaksi atomik dan pemeriksaan eksekusi ulang. Pertahankan batch, ID detail dan histori; tanpa PGJ otomatis.
3. Uji sukses/gagal/rollback/commit/idempotensi pada fixture terisolasi. Apply produksi hanya setelah preview layak, lalu verifikasi exact dan kesiapan Request Payment. Catat bukti serta keterbatasan; tanpa browser, push atau deployment.

## Publikasi pencarian voucher ke development dan main — 18 November 2026

Status akhir: fase 1–3 selesai. Push atomik fast-forward terverifikasi: developmentf80018df9392c49e3d21fcb223cc6e25110ca24e dan main0702733d221358071210c63f33c00c8137928f9d, masing-masing tujuh file. Development lokal sejajar remote, 35 fingerprint file terjaga, dua checkout sementara bersih dihapus. Batas tes main dan bukti hasil pada docs/task-progress.md; runtime/deployment belum diverifikasi.

1. Grounding tip remote, fingerprint workspace, dan siapkan dua checkout detached terisolasi. Paket enam PHP dari diff task dan satu catatan khusus; docs kerja gabungan tidak dipublikasikan. Perbedaan model main di luar filter pencarian dipertahankan.
2. Jalankan seluruh 14 file tes scoped, lint enam PHP, whitespace, review lima aspek dan tes mutasi dengan pemulihan hash pada masing-masing checkout. Commit hanya tujuh file setelah semua pemeriksaan lulus.
3. Push kedua commit fast-forward secara atomik, verifikasi ls-remote; selaraskan development lokal tanpa mengubah isi workspace dengan guard fingerprint/index kosong, bersihkan checkout sementara yang bersih dan tutup checkpoint. Tanpa DB bisnis, browser atau deployment manual.

## Pencarian voucher Report Jurnal All — 18 November 2026

Status akhir: fase 1–3 selesai lokal. Filter enam baris, regresi report/list/export dan seluruh fixture query terkait PASS lewat PHP Docker; lint enam PHP dan whitespace PASS. Fixture divisi periodik lama diselaraskan dengan kolom no_item yang sudah dibaca model. Tanpa perubahan DB bisnis, browser, commit/push atau deployment.

1. Grounding selesai: report memakai listing/groups/export pada Jurnal_all_model; pencarian umum mencakup ID approval tersembunyi. READ ONLY membuktikan approval BK--1126-0007 milik voucher posted BK--1126-0015, sedangkan voucher BK--1126-0007 masih pending.
2. Tambahkan regresi benturan ID/voucher, lalu batasi query nomor BK lengkap pada report tab PAY ke token voucher yang tampil (termasuk daftar voucher legacy). Abaikan kapitalisasi dan spasi tepi; pencarian teks/parsial, tab lain, pending, dan resolver tidak berubah. Nomor dengan kode bank mengikuti format generator BK-{kode_bank}-{my}-{urutan minimal empat digit}.
3. Selesai: verifikasi tabel, total dan ekspor, histori legacy, tipe pembayaran/refill/hutang, serta regresi query/controller melalui PHP Docker dengan fixture terisolasi. Hasil dan batas akhir tercatat pada bagian task ini di docs/task-progress.md.

## Keterangan jurnal Payment berakhiran voucher + alias — 18 November 2026

- Rencana lengkap: C:/Users/Febry/.claude/plans/tolong-dibuatkan-plan-perbaikan-tingly-lemon.md. Fase A writer (selesai, alias saat simpan), B parametrisasi alat koreksi, C dry-run READ ONLY (rekonsiliasi 288 vs 280 kelompok, gerbang persetujuan), D apply bertahap pending lalu posted+accounting, E verifikasi akhir. Perubahan keputusan: akhiran voucher hanya aman bila alias ditulis (bukti: `jurnal_all/tests/Payment_voucher_suffix_test.php`). Status dan bukti: docs/task-progress.md.

## Pemeriksaan lanjutan kasus serupa Payment — 18 November 2026

Status: selesai, analisis baca-saja. Tidak mengotorisasi koreksi kelompok tambahan.

1. Inventory seluruh Payment dengan resolver aktual; pisahkan nomor legacy, suffix approval lama, dan unresolved. Selesai: 413 kelompok/2.273 baris.
2. Validasi pending, cocokkan accounting company kelompok posted terpetakan, periksa ulang batch22; tanpa posting. Selesai: 364 kelompok ketidakkonsistenan identitas tanpa pengulangan,15 unresolved terpisah; batch22 tetap bersih dan10 pending ready.
3. Catat hasil/batas dan checkpoint. Selesai: docs/payment-similar-cases-2026-11-18.md. Perbaikan tambahan dan verifikasi deployment belum diminta.

## Koreksi identitas Payment 10 pending dan 12 posted terkait — 18 November 2026

Status akhir: fase1–4 selesai. Database dikoreksi dan exact verify PASS:71 keterangan staging,15 accounting,80 alias;10 tetap pending siap posting,12 tetap posted. Push atomik development7e94dd8d dan main3e402e13 terverifikasi. Main juga mendapat delegasi native Payment yang merupakan dependensi layanan terlindungi. Runtime/deployment server belum diverifikasi; tidak ada posting dijalankan.

Otorisasi: implementasi koreksi data sesuai plan; tanpa posting/reset/normalisasi kelompok lain. Ganti hanya suffix approval pada keterangan dengan voucher terverifikasi; no_transaksi yang sudah canonical tidak ditulis ulang. Dokumen sumber/rekening/nominal/status/counter tetap.

1. Inventory read-only 22 kelompok, rekonsiliasi rincian accounting, baseline dan backup di luar document root. Sukses: manifest tepat 10 pending + 12 posted, mapping/nominal/anggota valid; baseline perkiraan 70 keterangan staging, 15 accounting.
2. Alat CLI dry-run/apply/verify/rollback dengan alias lengkap, precondition hash, update berdasarkan ID+nilai lama, transaksi source dan kompensasi MyISAM. Sukses: fixture kegagalan/ulang/rollback lulus, tidak ada pemanggilan posting.
3. Terapkan manifest tervalidasi per kelompok; setelah accounting berubah, commit source+alias. Commit tidak pasti menghentikan batch untuk rekonsiliasi. Sukses: verifikasi exact before/after, 10 tetap pending dan 12 tetap posted; seluruh kolom selain keterangan/alias tetap.
4. Sinkronkan filter benturan referensi existing ke main secara terisolasi, regresi dan verifikasi hash remote. Sukses kode: paket terbatas tanpa perubahan workspace lain; verifikasi deployment dipisahkan dari publikasi Git.

## Publikasi perbaikan PPh periodik — 18 November 2026

Status akhir: fase1–3 selesai. Push atomik diverifikasi pada development0d07e248 dan main6640ed65; development lokal diselaraskan, 27 fingerprint file tetap identik. Bukti/cek: scratch/periodic-tax-publication-20261118.json dan scratch/periodic-tax-publication-checks-20261118.json.

1. Grounding tip remote dan paket empat file pada checkout terisolasi development/main; pertahankan seluruh workspace lainnya.
2. Tes pembayaran/audit dan lint per branch; review lima aspek dan mutation check dengan pemulihan hash file.
3. Commit paket tepat empat file dan push atomik fast-forward kedua branch tanpa force; verifikasi hash remote dan fingerprint workspace, lalu tutup checkpoint. Tanpa perubahan DB atau deployment manual.

## Perbaikan validasi pelunasan PPh periodik — 18 November 2026

Status akhir: fase1–3 selesai lokal, seluruh regresi fixture terdampak PASS. Bukti dan batas tes DB: `docs/diagnosis-bk-1126-0005-2026-11-18.md`; checkpoint `docs/task-progress.md`.

1. Tes regresi preview/save BK--1126-0005 yang gagal pada kode lama; sertakan manipulasi sumber, nominal, COA, referensi dan duplikasi. Sukses: kegagalan awal membuktikan bug, bukan kegagalan fixture.
2. Validator membaca dan mengunci detail periodik dari pilihan server; pisahkan debit pokok Hutang PPh21/23 dari kredit potongan tambahan, dengan nominal per payment/COA wajib tepat. Bergantung fase1; sukses: kasus asli lolos tanpa bypass validasi, perubahan sumber/input tetap ditolak sebelum business writes.
3. Regresi pembayaran/audit, kegagalan query/write/commit/writer audit, lint, review diff dan dokumentasi. Bergantung fase2; sukses: seluruh suite terdampak lulus, checkpoint akhir diperbarui. Tanpa browser, transaksi DB live, migrasi, commit/push atau deployment.

## Investigasi save BK--1126-0005 — 18 November 2026

Ruang lingkup: diagnosis saja, tanpa perubahan kode produksi atau data bisnis.

1. Telusuri form, preview, validasi pajak dan transaksi save. Selesai bila kondisi pemicu pesan teridentifikasi.
2. Periksa payment dan sumber jurnal dengan transaksi DB READ ONLY; reproduksi validator lokal. Bergantung fase 1; sukses bila data/skenario menjelaskan penolakan meski kontrol nol.
3. Catat bukti, batas verifikasi dan rekomendasi. Bergantung fase 2; perbarui checkpoint tanpa memperbaiki di luar permintaan.

## UMKM Non-PKP + card/ekspor tab Invoiced (INV-R-12 s.d. INV-R-25) — 10 November 2026

Acuan: `specs/docs/mockup-invoicing/` (FR UMKM-FR-01..07, NFR-01..05, mockup, ERD, serah-terima). Temuan awal: docs menyatakan UMKM-FR-01..06 "Ada", tetapi tidak ada kode UMKM di `development` (tidak ada `tax_treatments()`, `pph_final_self`, `PPH_FINAL_*_COA`, `Umkm_receipt_journal_test.php`; `Invoice_consulting::totals()` menolak selain PKP/WAPU/KB). Angka PKP/WAPU/KB mockup = kode asli (615.000 dicek), tidak ada regresi hitung.

Keputusan default (berlaku sampai user mengubah): COA Beban/Hutang PPh Final dikosongkan dan posting ditolak; setor sendiri + kurang bayar mencatat Hutang PPh Final penuh di penerimaan pertama (Excel kasus 4); Kawasan Berikat tidak berubah; baris PPN 0.00 tetap tampil di cetakan UMKM; faktur UMKM tetap wajib; tanpa migrasi (`tr_invoicing.tax_treatment` VARCHAR(8) sudah ada).

- Fase 0, dokumen kerja: rencana ini, checkpoint, status FR/serah-terima dikoreksi ke "Belum".
- Fase 1, invoice UMKM: `Invoice_consulting` (`tax_treatments`, `tax_suffix`, `totals`, `journal`), `consulting.js` (parity), `consulting_invoice.php`, `consulting-form.js`, `invoicing.css`, `consulting_print.php`.
- Fase 2, penerimaan hitung PPh Final 0,5%: `Penerimaan_calculation::tax_calc`, `Consulting_receipt::invoice_context`.
- Fase 3, jurnal PPh Final: konstanta COA kosong, `pph_final_self` di snapshot v4, `Invoice_consulting::receipt_journal`, `Consulting_posting::receipt` menolak baris tanpa COA, `Umkm_receipt_journal_test.php` (10 skenario Excel).
- Fase 4, UI/label Penerimaan: `add.php`, `consulting_process.php`, `detail.php`, daftar invoice, helper/CSS badge.
- Fase 5, tab Invoiced: card agregat, filter Bulan invoice/Perlakuan PPN/Semua tahun, ekspor `.xlsx` via `Xlsx_export`; fitur yang sudah ada (kolom Tanggal/Tim, badge Journaled, aksi Vuca) dipertahankan.
- Fase 6, mockup disesuaikan ke aplikasi; FR, README, serah-terima diperbarui sesuai hasil test.
- Fase 7, README modul, suite terdampak, checkpoint akhir.

Urutan ketat: 1 -> 2 -> 3 -> 4; Fase 5 independen dari 2-4. Detail dan bukti uji per fase: `docs/task-progress.md`. Rencana lengkap: `C:\Users\Febry\.claude\plans\sequential-percolating-coral.md`.

## Invoicing: tab Invoiced (INV-R-01, INV-FR-01/02) — 10 November 2026

Mengikuti `specs/input/Monitoring Piutang/Invoicing Tab Invoiced.html`. Daftar invoicing kini 3 tab: **Konsultasi** (hanya tagihan belum di-invoice, dropdown "Status tagihan" dihapus), **Non Konsultasi** (tetap), **Invoiced** (baru: filter Tahun, Bulan, Company; kolom Tanggal Invoice; ekspor Excel mengikuti filter; terbaru dulu).

- Fase 1, tampilan: `views/index.php` (tab, panel, `DataTablesInvoiced()`, ekspor), CSS tab membungkus di layar sempit.
- Fase 2, backend: `Invoicing_model::get_data_spk` (filter bulan dan company, kolom tanggal, urutan), `Invoicing::download_excel` (filter tahun/bulan/company, company mengikuti fallback daftar, kolom Tanggal Invoice).
- Fase 3, tes: `Ui_list_client_test.js` (acuan, tidak diubah), `Ui_render_test.php` (kontrak 3 tab), `List_filter_test.php` (baru), `Batch1_audit_test.php` (+2 skenario).

Detail, bukti uji, dan keterbatasan: `docs/task-progress.md`. Tidak ada migrasi.

## Rollout Audit Trail — Fase 5 batch 2 selesai (`penerimaan_uang` 18/18; Fase 5 18/28) — 10 November 2026

Batch 2 (`save_kwitansi_deposit`, `save_penerimaan_piutang`, `rollback_penerimaan`, `detail`, `view`, `view_surat`, `draft_rows`, `get_alokasi_penerimaan`) selesai; sukses simpan dan rollback invoice lama kini mengikuti hasil commit. Detail dan bukti uji: `docs/audits/phase-5-penerimaan-uang-batch-2.md`. Batch 3 (`penerimaan_pph_23`, `unlocated_penerimaan`, `historical_alokasi`) belum dikerjakan; mulai hanya jika diminta.

## Rollout Audit Trail — Fase 5 batch 1 selesai, cakupan direvisi — 10 November 2026

Fase 5 (Penerimaan dan riwayat) kini 28 endpoint, bukan 18 seperti baseline manifest 10 Oktober: `penerimaan_uang` bertambah dari 8 ke 18 (penyelarasan Penerimaan Piutang dan Deposit, 30 Oktober). Pembagian batch: 1 `penerimaan_uang` 10 endpoint baca/preview (selesai), 2 `penerimaan_uang` 8 endpoint termasuk semua jalur tulis, 3 `penerimaan_pph_23` + `unlocated_penerimaan` + `historical_alokasi` (10 endpoint). Detail dan bukti uji: `docs/audits/phase-5-penerimaan-uang-batch-1.md`. Manifest: `docs/audits/active-menu-audit-2026-10-10.json`. Batch 2 belum dikerjakan; mulai hanya jika diminta.

## Rollout Audit Trail — Fase 4 selesai, cakupan direvisi — 9 November 2026

Fase 4 (Penagihan dan invoice) selesai: 60/60 endpoint, bukan 58 seperti baseline manifest 10 Oktober; `invoicing` bertambah `coa_settings` dan `save_coa_mapping`. Urutan eksekusi: `plan_tagih` → `actual_plan_tagih` → `approval_invoice_so` → `invoicing` (urutan manifest lama menaruh `approval_invoice_so` terakhir). Detail, bukti uji, perubahan perilaku (sukses tulis mengikuti hasil commit), temuan di luar cakupan, dan baseline gagal: `docs/audits/phase-4-completion.md`. Manifest: `docs/audits/active-menu-audit-2026-10-10.json`. Fase 5 belum dikerjakan; mulai hanya jika diminta.

## Rollout Audit Trail — Fase 3 selesai, cakupan direvisi — 9 November 2026

Fase 3 (Expense dan petty cash) selesai: 130/130 endpoint, bukan 121 seperti baseline manifest 10 Oktober; 9 endpoint pengembalian/verifikasi Expense ditemukan belakangan dan ditambahkan. Pembagian batch berubah dari rencana awal (batch 8–9 Expense, petty cash 1–3) menjadi batch 8–14. Detail, bukti uji, perubahan perilaku (sukses tulis mengikuti hasil commit), temuan di luar cakupan, dan 4 kegagalan baseline: `docs/audits/phase-3-completion.md`. Manifest: `docs/audits/active-menu-audit-2026-10-10.json`. Fase 4 belum dikerjakan; mulai hanya jika diminta.

## Penyelarasan Penerimaan Piutang, Kwitansi Deposit, dan Monitoring Deposit ke mockup to-be — 30 Oktober 2026

Acuan: mockup `Penerimaan Piutang + Deposit Consultant.html` (UI/alur) dan `Deposit - SSC.xlsx` (jurnal Kwitansi Deposit: Piutang Dagang Usaha D / Deposit Customer K). Keputusan pengguna: saldo Monitoring Deposit = total masuk - total keluar per customer tanpa dimensi company; Kwitansi tetap terikat 1 SPK.

1. Fase 1: deposit_customer menjadi ledger baca-saja per customer (sumber tunggal `get_ledger_rows`, KPI dan tabel dari sumber sama, label sumber, detail 6 field + export).
2. Fase 2: kwitansi_deposit: kolom Saldo Piutang dihapus (10 kolom), urutan filter, export 9 kolom (Company, status berlabel, ikut search).
3. Fase 3: penerimaan_uang: label "Kwitansi Deposit"/"Deposit" di Report, header Nomor Invoice / Kwitansi, urutan kolom export, README. Mesin FIFO voucher, jurnal, jenis alokasi (id 8) tidak diubah.
4. Fase 4: regresi seluruh suite lokal + Consulting_integration_test (MariaDB disposable) + update dokumen.

Status: seluruh fase selesai (lihat docs/task-progress.md).

## Print lampiran PDF Periodik Full Halaman (A4) — 30 Oktober 2026

Tujuan: Di modul expense/periodik_print, jika attachment berupa PDF, tampilkan berkas PDF tersebut menjadi 1 halaman penuh (A4 utuh, proporsional, per halaman tanpa container iframe terpotong). Pola mengikuti arsitektur yang sudah terbukti pada transport_req_print.php dan assets/js/transport-print.js.

1. Fase 1: Analisis & Spesifikasi Pengujian (RED Test) - Buat unit test Node.js application/modules/expense/tests/Periodik_print_js_test.js.
2. Fase 2: Implementasi Script & View - Buat assets/js/periodik-print.js dan perbarui application/modules/expense/views/periodik_print.php.
3. Fase 3: Validasi & Regresi - Jalankan Periodik_print_js_test.js, Transport_print_js_test.js, PHP lint, Batch1_audit_test.php, dan git diff --check.

Status: Seluruh fase selesai. Kriteria keberhasilan terpenuhi 100%.

# Implementation Plan: Penyelarasan Jalur Posting Tab Pembayaran Jurnal All Mengikuti Entitas Jurnal Payment (VUCA)

Dokumen perencanaan teknis ini disusun untuk menyelaraskan jalur posting transaksi pada modul **Jurnal All (Tab Pembayaran)** agar mengikuti aturan entitas perusahaan yang benar sebagaimana diakui pada modul **Jurnal Payment**.

---

## 1. Analisis Kebutuhan & Hasil Investigasi

### Keputusan User
- Jalur yang benar adalah aturan entitas pada modul `jurnal_payment`, di mana company `STM-Vuca` diakui sebagai entitas **VUCA**.
- Jalur posting pada modul `jurnal_all` di tab Pembayaran harus diselaraskan 100% mengikuti aturan tersebut sehingga data `STM-Vuca` masuk ke **`db_sendigs_ss_vuca_dev` (`accounting_vuca`)**.

### Pemetaan Lengkap Multi-Entity
1. **ID 1 (`STM-Vuca`) & ID 4 (`Vuca`)** $\rightarrow$ Entitas **VUCA** $\rightarrow$ Database: `db_sendigs_ss_vuca_dev` (`accounting_vuca`).
2. **ID 6 (`STM-Sustain`) & ID 3 (`Sustain`)** $\rightarrow$ Entitas **Sustain** $\rightarrow$ Database: `db_sendigs_ss_sustain_dev` (`accounting_sustain`).
3. **ID 7 (`STM`)** $\rightarrow$ Entitas **STM** $\rightarrow$ Database: `db_sendigs_ss_stm_dev` (`accounting_stm`).

---

## 2. Rincian Perubahan Kode

### Modul Jurnal All
1. `application/modules/jurnal_all/libraries/Payment_reference.php`:
   - `target($company)`: petakan `['1', '4']` ke `accounting_vuca`, `['3', '6']` ke `accounting_sustain`, `['7']` ke `accounting_stm`.
2. `application/modules/jurnal_all/models/Jurnal_all_model.php`:
   - `getGlDb($companyId)` & `resolveGlMetadata(&$rows)`: selaraskan penentuan database accounting dan GL connection selector.

### Modul Jurnal Payment
1. `application/modules/jurnal_payment/models/Jurnal_payment_nomor_model.php`:
   - `get_no_buk()` & `get_Nomor_Jurnal_Sales()`: ambil counter BUK/JC dari database VUCA bila `$id_company == '4' || $id_company == '1'`.
2. `application/modules/jurnal_payment/controllers/Jurnal_payment.php`:
   - `_get_acc_db()`: arahkan `$id_company == '1' || $id_company == '4'` ke `accounting_vuca` (`DBACC_VUCA`).

### Rangkaian Pengujian & Test Fixtures
1. `application/modules/jurnal_all/tests/Payment_reference_test.php`:
   - Perbarui loop company target agar menguji ID 1 ke `accounting_vuca` dan ID 6 ke `accounting_sustain`.
2. Konfigurasi verifikasi histori dan read-only checks diselaraskan.

---

## 4. Status Implementasi: SELESAI (29 Oktober 2026)
- Seluruh perubahan pada `Payment_reference.php`, `Jurnal_all_model.php`, `Jurnal_payment_nomor_model.php`, `Jurnal_payment.php`, `Payment_reference_test.php`, dan `Legacy_posting_test.php` telah diimplementasikan secara komprehensif.
- Seluruh 15 test suite unit dan regresi telah dijalankan via container Docker `sendigs_ss` dengan status 100% PASS tanpa error.
- Checkpoint dan dokumentasi kemajuan pekerjaan telah dicatat di `docs/task-progress.md`.

## Deposit untuk invoice lama (2 November 2026)
Invoice lama tanpa histori penerimaan boleh memakai deposit customer (company pemilik jurnal, FIFO, jurnal debit 2102-01-02, snapshot `dep`, rollback memulihkan). Rencana lengkap dan pemetaan file: lihat `docs/task-progress.md` (bagian "Deposit untuk invoice lama") dan rencana sesi.

---

# Implementation Plan: Pembayaran Periodik per Item (mengikuti `specs/input/Periodik.html`) — 5 November 2026

Acuan UI: `specs/input/Periodik.html` (persis mockup). Requirement: `specs/docs/fr-nfr.md` (FR-01..12, NFR-01..06). Rencana lengkap disetujui pengguna; ringkasannya:

Keputusan pengguna: (1) 4 fase berurutan; (2) prefix item tetap `PI-YYYY-NNNNN`, lookup lama diperbaiki; (3) "Tidak diajukan ulang": dialog tetap terbuka bila alasan kosong dan item ditutup hilang dari form periode itu; (4) Alokasi COA dan tombol Proses `budget_periodik` dipertahankan tanpa perubahan.

Temuan teknis yang memengaruhi desain:
- `PI-` sudah dipakai invoice PO (`PI-YYYY-MM-NNNNNN`, `purchase_order_payment/models/Pr_model.php`). Nomor item periodik berbentuk `PI-YYYY-NNNNN` (5 digit setelah tahun), jadi dibedakan lewat pola `PI-____-__-%` (invoice) vs `^PI-\d{4}-\d{5}$` (item). Filter `%PI-%` di `Pembayaran_material_model.php` harus dipersempit ke pola invoice.
- `ms_budget_rutin.id` dipakai `pengajuan_rutin`, `pembayaran_rutin`, `jurnal_all`: persetujuan BG wajib update/insert berdasarkan id.
- Modul hilir (request_payment, approval/record RP, jurnal_all, audit_jurnal_payment, pembayaran_material) mengaitkan dokumen periodik lewat `no_doc` header. Dibuat helper tunggal `application/helpers/periodik_helper.php` untuk menerjemahkan `no_dokumen` (nomor item `PI-...` atau nomor batch lama) ke baris detail/header.

## Fase
1. **Fondasi**: migrasi (`pengajuan_rutin/migrations/002_*`, `budget_periodik/migrations/001_*`), penomoran atomik BP/BG/PI (tabel `ms_periodik_counter`, library `Periodik_numbering`), `periodik_helper`, adaptasi pembaca hilir. Kriteria: kedua cabang (item baru vs batch lama `no_item NULL`) terbaca di semua modul hilir; tes penomoran lulus.
2. **Pengajuan + Approval Pengajuan per item** (`p-list`, `p-form`, `p-appr`, stepper, revisi, tutup item).
3. **Budget Pembayaran Periodik** (`m-list`, `m-master`, Masa berlaku, tanpa baseline, perubahan lewat BG).
4. **Approval Perubahan Budget** (modul baru `approval_perubahan_budget`, menu + permission).

Migrasi SQL dijalankan manual oleh pengguna (DB dev remote); kode tidak mengasumsikan akses DB hidup.

# Modul Monitoring Piutang, Follow Up Piutang, Dashboard Plan Bayar — 6 November 2026

Acuan: `specs/docs/review-monitoring-piutang/` (fr-nfr.md, use-case.md, mockup, ERD). Keadaan awal: hanya migrasi `monitoring_piutang/migrations/001-018` yang ada; semua kode PHP dibangun dari nol. Rencana rinci: `C:\Users\Febry\.claude\plans\full-memoized-kurzweil.md`.

1. Fase 0: config `application/config/piutang.php`, cocokkan skema migrasi dengan spec, dokumen checkpoint.
2. Fase 1: library `Piutang_aging` (satu sumber aturan) + model + menu Follow Up Piutang + cek lunas di `Invoicing::save_close_invoice`.
3. Fase 2: menu Monitoring Piutang (card, list, rekap, detail, Excel).
4. Fase 3: Dashboard Plan Bayar (plan vs realisasi, Excel).
5. Fase 4: Surat Konfirmasi (profil STM), regresi, dokumentasi.

Di luar cakupan: write-off, invoice internal, profil surat non-STM, notifikasi, tab Invoiced di Invoicing (INV-FR-02: saat ini hanya tab Konsultasi + Non Konsultasi dengan filter status).

## Pembulatan Payment Bank ke atas — 16 November 2026 (digantikan pendekatan PPh)

Tujuan: payment normal IDR di `pembayaran_material/form_payment_new` dibulatkan sekali per voucher ke rupiah berikutnya (14.000,56 menjadi 14.001,00; beban pembulatan 0,44). Pajak dan nilai dokumen tidak diubah untuk menyerap pembulatan. Tanpa migrasi atau perubahan data historis; selisih dan COA tersimpan dalam jurnal.

1. Fondasi: perhitungan bersama pada model memakai integer sen dan parser validator yang ada; konfigurasi `PAYMENT_ROUNDING_COA` kosong sampai accounting menetapkan akun. Dasar bank = total payment + admin bila ditanggung company; recipient tidak menambah admin. Hutang petty cash dan refill dikecualikan.
2. Form/preview/simpan: tampilkan Pembulatan, kontrol mengikuti bank hasil ceiling, guard preview terbaru/COA; hitung ulang total dari dokumen dan detail tervalidasi di server sebelum menulis; satu debit pembulatan dengan identitas baris bank pada staging dan jurnal accounting. Validasi kredit bank, deduplikasi pembulatan, jurnal balance, transaksi dan audit dipertahankan.
3. Verifikasi: tes PHP/JS untuk pecahan/bulat, multi-item, kedua bearer, COA kosong/invalid/valid, manipulasi payload, kegagalan tulis/commit/audit, regresi selection/jurnal/petty cash. PHP lint dan whitespace; tanpa browser atau DB bisnis live.

Kriteria selesai: preview/simpan memakai nominal sama; pembulatan 0,00–0,99; payment berselisih diblokir bila COA belum valid; payment bulat tetap dapat diproses. Checkpoint: `docs/task-progress.md`. Tidak commit/push atau membuat COA otomatis.

Status: ketiga fase selesai terverifikasi dengan fixture PHP/JS lokal. Jurnal accounting normal mengambil baris Payment staging tervalidasi agar pajak/bank/pembulatan identik; baris bank/admin per-item dideduplikasi pada preview. Aktivasi payment pecahan menunggu pengisian COA tetap oleh accounting. Bukti dan keterbatasan pengujian pada checkpoint.

## Pembulatan PPh per item — 16 November 2026

Menggantikan pembulatan bank di atas. PPh 23 = ceil(request × 2%); PPh 21 = ceil(request × 2,5%), per item ke rupiah penuh (koreksi pengguna 17 November 2026: PPN tidak masuk dasar kedua PPh). Hitung ulang dari jenis saat load, perubahan jenis/PPN, preview, dan simpan; PPh tetap readonly. Pilihan kosong = 0. Parser integer sen dipakai ulang agar batas rupiah tepat; komponen lain tidak dibulatkan.

1. Fondasi: helper hitung PPh integer dan total payment server, tes per jenis/pecahan/bulat/invalid. Selesai bila perhitungan tepat dan payload PPh berbeda ditolak; kompatibilitas kode legacy dan petty cash dijaga.
2. Integrasi: sinkronkan form/preview/writer/jurnal; hapus ceiling bank, baris Pembulatan, konfigurasi COA dan field respons khususnya. Pertahankan guard preview, normalisasi bank, deduplikasi bank/admin, balance, commit dan audit. Selesai bila preview sampai accounting memakai PPh/bank identik tanpa COA pembulatan.
3. Verifikasi: adaptasi tes pembulatan PHP/JS, regresi pembayaran/jurnal/selection dan kegagalan tulis/query/commit/audit, lint/whitespace. Perbarui checkpoint tiap fase. Tanpa browser, DB live, migrasi, perubahan historis, commit/push atau perubahan workspace lain.

Kriteria: request 1.000.028 + PPN 0, PPh 23 20.001, payment 980.027 sebelum admin. Multi-item dibulatkan per item. Payment masih bisa pecahan bila request/PPN/admin pecahan; kontrol tetap harus nol tanpa toleransi selisih.

Status: fase 1–3 selesai. PPh form/preview/simpan dan jurnal tersinkron; konfigurasi serta jurnal pembulatan bank dilepas. Tidak perlu pengisian COA pembulatan untuk memakai aturan PPh ini. Bukti tes dan keterbatasan: checkpoint bagian Pembulatan PPh per item.

Publikasi atas permintaan user: siapkan commit terisolasi dari tip terbaru development dan main, sertakan hanya kode/tes/dokumen PPh dan fixture yang dibutuhkan; jangan ikutkan konfigurasi DB lokal atau perubahan task lain. Verifikasi paket masing-masing branch, lalu push fast-forward tanpa force dan cek hash remote.

Publikasi koreksi dasar PPh 21/23 (17 November 2026): enam file model/form/tes yang berubah dan catatan khusus `docs/pph-payment-base-2026-11-17.md`; validasi checkout development/main, review mutasi rumus, commit terpisah per branch lalu push atomik fast-forward. Bukti hasil dan hash akhir disimpan di checkpoint.

# Pengecualian 20 invoice Follow Up Piutang ? 19 November 2026

Status: fase 1?4 selesai lokal. Verifikasi database baca-saja dan regresi lulus. Tujuh nomor belum diinput oleh pengguna; bukan kegagalan filter dan tidak dibuat otomatis. Belum commit/push/deployment.

1. Grounding dan verifikasi aktual selesai: 13 nomor tersedia dalam 19 baris; tujuh belum diinput. Pengguna mengonfirmasi semua enam baris 228/STM/2026 dan dua baris 230/STM/2026 valid, sehingga syarat awal satu nomor/satu baris diganti pemrosesan per ID. Semua baris ditemukan belum close.
2. Pengecualian tanggal selesai: daftar tepat 20 nomor dan satu helper dipakai Follow Up/Monitoring; pilihan tahun invoice sejak 2023 dan seluruh bulan dibuka. Invoice lama lain tetap tersaring; aturan Monitoring belum diterima/bersisa tetap.
3. Histori selesai: periode sebelum Oktober 2026 hanya untuk target, konsisten pada kartu/tabel/ekspor. Tahun awal mengikuti plan/penerimaan target. Tidak membuat plan/FU, membuka close, atau mengubah saldo/jurnal/writer audit.
4. Validasi selesai: tes target/controller 76, aging 264, ekspor 15, surat 27 asersi; lint sembilan PHP dan sintaks JavaScript tiga view. Query model produksi diverifikasi READ ONLY: 19 baris Follow Up/basis Monitoring, 18 belum diterima + satu lunas belum close, plan dan penerimaan 2026 nol. Matriks/bukti: docs/invoice-follow-up-targets-2026-11-19.json; checkpoint docs/task-progress.md. Tanpa browser.

TODO pengguna: input tujuh nomor yang belum tersedia melalui alur invoice; nomor persis otomatis memenuhi pengecualian. Invoice muncul pada Plan Bayar setelah tanggal plan tersimpan. Publikasi kode belum diminta.

# Actual Plan Tagih: pertahankan tab dan pencarian (21 November 2026)

1. Grounding: telusuri view, endpoint daftar/proses dan filter model. Berhasil bila penyebab reset dan seluruh pemanggil refresh teridentifikasi.
2. Perbaikan: gunakan satu instance DataTables, pertahankan pencarian/paging saat refresh dan simpan state selama sesi; benahi aktivasi tab macet. Bergantung fase 1; tidak mengubah query atau writer bisnis/audit.
3. Validasi: tes Node tanpa browser untuk perpindahan tab, refresh proses, filter, pemulihan sesi dan storage gagal; lint PHP, regresi audit modul dan whitespace. Perbarui checkpoint.
Status: fase 1-3 selesai lokal. Tes client, regresi audit 66 skenario, lint PHP dan whitespace lulus. Tidak ada perubahan backend, browser/DB live, commit/push atau deployment.

Publikasi diminta pengguna ke development dan main. Siapkan tiga file terisolasi dari tip terbaru tiap branch: view, tes client, catatan khusus docs/actual-plan-tagih-state-2026-11-21.md. Pertahankan backend/audit masing-masing branch dan perubahan workspace lain. Validasi paket, commit terpisah, push atomik fast-forward tanpa force, lalu verifikasi hash remote.
Status publikasi: selesai dan hash remote terverifikasi; development 56499a05, main b13d9aa4. Bukti dan keterbatasan tercatat di docs/task-progress.md; tanpa fase tertunda.


# Publikasi urutan modal pembayaran Jurnal All (21 November 2026)

1. Grounding: ambil tip origin/development dan origin/main; bandingkan view serta pastikan paket hanya mencakup pengurutan modal.
2. Paket: gunakan dua worktree detached bersih pada tip remote; salin view, tes khusus dan catatan task. Pertahankan backend masing-masing branch dan konfigurasi lokal.
3. Validasi/publikasi: jalankan tes urutan, controller/view, referensi pembayaran, lint dan whitespace pada kedua paket; review diff, commit terpisah lalu push atomik fast-forward tanpa force; verifikasi hash remote dan checkpoint.
Status: fase 1 selesai; fase 2 aktif. Publikasi diotorisasi pengguna untuk kedua branch.

Status akhir publikasi urutan modal pembayaran: fase 1-3 selesai; kedua commit tiga file dipush atomik dan hash remote terverifikasi. Bukti tes, kegagalan baseline main dan hash lengkap tercatat pada docs/task-progress.md.

## Empat modul penampung alokasi — 21 November 2026

Otorisasi: implementasi empat halaman daftar dan sidebar sesuai rencana; tanpa rollback, jurnal, commit/push, deployment, atau perubahan data bisnis.

1. Fondasi: verifikasi Alokasi Kalibrasi, sumber split, sidebar/permission dan runtime. Buat tes daftar/guard dengan fixture terisolasi. Sukses: tes membuktikan modul belum tersedia.
2. Modul: empat controller HMVC memakai satu model dan view bersama di modul alokasi (empat konsumen nyata, tanpa menduplikasi query/view). Mapping tetap 3 Pengembalian Kasbon, 4 Mutasi, 5 Transaksi Bank, 6 Pembayaran; route berawalan alokasi_. Tabel/filter mengikuti referensi; nominal split dua desimal. Guard View pada halaman dan endpoint, validasi filter/paging, output teks aman. Tidak mengubah alur penyimpanan.
3. Sidebar: migrasi idempoten menu dan View permission, setelah menu referensi berdasarkan route. Pertahankan akses efektif referensi; tidak hardcode ID. Uji migrasi pertama/ulang dan anchor hilang pada DB fixture. Terapkan pada DB project hanya bila target terkonfigurasi dapat diverifikasi.
4. Penutupan: tes seluruh cakupan baru + regresi daftar alokasi/permission, PHP lint, JS syntax/client checks, whitespace. Catat bukti, keterbatasan akses DB dan checkpoint akhir. Tanpa browser sesuai instruksi pengguna.

Status akhir task penampung alokasi (21 November 2026): fase 1–4 selesai. Empat route + model/view bersama + migrasi dan tiga tes tersedia; migrasi sudah commit dan diverifikasi di DB development lokal. Bukti dan daftar pemeriksaan pada docs/alokasi-penampung-2026-11-21.md dan checkpoint akhir docs/task-progress.md. Tidak ada fase implementasi tertunda; browser/deployment server lain tidak termasuk pekerjaan ini.

## Perbaikan UI empat modul penampung alokasi — 21 November 2026

1. Grounding/baseline: baca view bersama, DESIGN.md, tes dan checkpoint. Skill antislop-ui/core mode during dipilih pengguna. Baseline 84 cek PHP dan tes JS PASS. Gunakan halaman kerja finance berfokus tabel, ENERGY 2 / RHYTHM 1 / MOTION 1; slate/navy dan aksen biru dari identitas project, font diwarisi.
2. UI: perbaiki view bersama + satu stylesheet scoped untuk empat modul. Filter responsif tanggal/bank, tombol Terapkan filter/Reset, tabel rapi dengan angka tabular, label Bahasa Indonesia, jumlah hasil nyata, status loading/kosong/error dan fokus keyboard. Pertahankan endpoint, permission, DB, split amount dan route. Perluas tes perilaku klien/render untuk fitur UI, tanpa browser.
3. Validasi/penutupan: tes RED/GREEN interaksi UI, render empat route, regresi 84 cek backend, lint/sintaks, contrast numerik, scoping CSS/responsif dan whitespace. Periksa hash backend/migrasi tidak berubah. Catat Delivery Gate dengan batas validasi CLI, tanpa klaim inspeksi browser, perbarui checkpoint.

Status akhir perbaikan UI penampung (21 November 2026): fase 1–3 selesai. View bersama + stylesheet scoped berlaku untuk empat modul; laporan Delivery Gate CLI dan bukti tes di docs/alokasi-penampung-2026-11-21.md. Backend/DB/permission tidak berubah. Validasi visual browser dan deployment tidak termasuk cakupan pengguna.

## Publikasi empat modul penampung ke development dan main — 22 November 2026

Otorisasi: push empat modul, UI bersama, SQL sidebar production dan tes/dokumen task ke kedua branch. Paket tepat 12 file; docs/implementation-plan.md dan docs/task-progress.md merupakan catatan gabungan lokal, tidak dipublikasikan. Tidak menjalankan SQL production atau deploy manual.

1. Grounding: fetch origin/development dan origin/main, manifest 12 sumber, fingerprint perubahan tracked task lain, indeks dan HEAD root. Siapkan checkout detached terisolasi dari tip remote terbaru. Root development divergen (satu commit lokal ekuivalen fix petty cash, remote punya dua commit); jangan menyelaraskan/rewrite branch root dalam task ini.
2. Salin hanya paket 12 file, review lima aspek dan kompatibilitas loader/aset/permission, jalankan tes scoped serta lint/whitespace pada kedua checkout. Pertahankan perbedaan Alokasi lama antar-branch. Buat commit dari paket terverifikasi masing-masing, tanpa commit gabungan task lain.
3. Push atomik fast-forward kedua commit, verifikasi ls-remote dan isi commit. Jika remote berubah, rebase paket di checkout terisolasi dan ulangi pemeriksaan terdampak; tanpa force push. Periksa fingerprint/HEAD/index root, bersihkan hanya checkout baru yang bersih dan tutup checkpoint.

Status akhir publikasi penampung (22 November 2026): fase 1–3 selesai. Push atomik fast-forward dan ls-remote terverifikasi: development aae9fbfb4dad698fae04cef2a0050e2438e53346; main 40116190af0eaf579bbb4668f0f9aa7385586d2b. Masing-masing 12 file identik, development18/main16 pemeriksaan PASS. Dua checkout baru sudah dihapus setelah guard path/HEAD/clean status. HEAD/index root, 34 perubahan tracked task lain dan 12 isi sumber tetap; docs gabungan hanya append. Branch root lokal tidak diselaraskan karena riwayat divergen; remote yang diminta sudah selesai. SQL production dan browser/deployment manual tidak dijalankan. Bukti lengkap pada scratch/alokasi-publication-20261122.json dan kedua laporan checks.


# Invoice Non Konsultasi versi 3 ? 23 November 2026

Keputusan: alur lengkap mengikuti konsultasi terbaru, empat sales_role konsultasi, hanya invoice baru; invoice lama tidak dikonversi. Item/qty/harga dan batas grand_total penawaran tetap, biaya kirim mengikuti sumber.

1. Fondasi: snapshot invoice_kind=non_consulting + consulting_version=3, pengenal bersama tanpa mengubah is_new konsultasi; simpan atomik header/detail/jurnal/sequence dengan fingerprint, lock, validasi customer/mapping/outstanding, audit sesudah commit. consulting_top_key NULL.
2. Form: gunakan layout dan kalkulator konsultasi, rincian item mengganti TOP, routing tambah/edit/detail/cetak berdasar versi tersimpan, legacy tetap. PO/faktur wajib, owner dari snapshot, cetak item dan referensi penawaran.
3. Integrasi: penerimaan, rollback, PPh, posting, company daftar/laporan; legacy terpisah, batch modern mengikuti customer/company sama.
4. Validasi: kalkulasi PHP/JS; integration DB lokal acak untuk empat pajak/empat sales_role, owner, outstanding, edit guard, tamper, konkurensi/sequence, atomic failure/audit, penerimaan/posting/rollback dan regresi legacy/konsultasi/Vuca. Tanpa browser atau perubahan DB bisnis.

Kriteria selesai: seluruh jalur konsisten, tes terkait lulus, checkpoint diperbarui. Cakupan tidak termasuk koreksi invoice 228/STM/2026 atau 138 id_customer legacy kosong. Database sumber screenshot sudah habis outstanding; gunakan fixture terisolasi. Tidak ada schema baru; rilis lintas modul harus bersama.

Status akhir task Non Konsultasi v3: fase 1?3 dan validasi selesai lokal. Suite fokus gabungan konsultasi/Vuca/non konsultasi PASS 1.050 checks, termasuk SQL company asli. Rincian endpoint/runtime pada docs/invoicing-consulting-manifest.json; hasil dan batas pengujian pada docs/invoice-non-consulting-v3-2026-11-23.md. Tiga kegagalan suite/fixture historis dicatat terpisah; tidak ada migrasi atau perubahan database bisnis.

Publikasi Non Konsultasi v3 selesai ke development saja: 395e204c, 29 file task; main tidak berubah. Verifikasi paket native 1.050 checks dan fingerprint file lokal lulus. Bukti akhir pada checkpoint task-progress.


# Penutupan Audit Trail Fase 5 - 23 November 2026

Tujuan: Fase 5 lengkap 28/28 endpoint, tetap mempertahankan pekerjaan lokal lain. Tanpa browser, DB bisnis, migration, commit/push atau fase bisnis berikutnya.

1. Grounding/rebaseline: cocokkan empat controller + model/delegasi dengan manifest; 18 endpoint penerimaan_uang yang sudah selesai tidak diulang implementasinya. Sisa PPh 4, unlocated 3, historical 3. Drift Pengajuan Rutin/Record dicatat sebagai konteks regresi, bukan perluasan implementasi fase 5.
2. Batch 3a PPh: recorder opt-in lokal sesuai pola project, izin/hasil semua cabang dan metadata aman. Periksa commit penerimaan dan commit create_jurnal terpisah, return boolean model, catat partial bila penerimaan sudah commit tetapi jurnal gagal. Sukses hanya setelah kedua commit. Tes RED/GREEN controller+recorder asli, upload/exit/commit/writer failure serta tipe invoice berbeda.
3. Batch 3b/c: instrumentasi unlocated dan historical, izin dan input AJAX; model read mengembalikan jumlah baris tanpa mengganti JSON; rollback unlocated mengembalikan hasil commit yang diperiksa. Tes cabang valid/invalid/missing/query/write/commit/denied dan isolasi audit writer.
4. Penutupan: tes nyata model/transaksi terisolasi, seluruh suite fase 5 serta seluruh suite audit fase 0-4 dan PR Stok; pisahkan baseline/fixture drift dari regresi, jangan melemahkan tes. Manifest endpoint/batch/hash, laporan batch dan phase-5-completion, checkpoint utama diperbarui.

Kriteria selesai: 28 endpoint sesuai kode; satu event per request; tidak mencatat PII/form/upload path/SQL/nominal; denied/exit/interrupted akurat; audit writer gagal tidak mengubah bisnis; commit gagal/partial bukan sukses. Tidak menyatakan jalur gagal/terhambat sebagai lulus.

Status akhir 23 November 2026: tahap 1–4 selesai lokal, Fase 5 28/28 endpoint. Audit fase ini PASS 36/61/73 skenario dan 153 native checks; integrasi MariaDB lintas invoice/receipt 1.050 checks dan fondasi audit terisolasi PASS. Regresi gabungan 43/45 serta regresi penerimaan tambahan 22/28, kegagalan historis dirinci pada docs/audits/phase-5-completion.md. Manifest/hash, laporan batch dan checkpoint diperbarui. Fase 6 belum dimulai; tidak ada commit/push atau perubahan DB bisnis.

## Penyelarasan Follow Up / Monitoring / Plan Bayar dengan specs (MP-R-15..33) — 23 November 2026

Rencana lengkap: `C:\Users\Febry\.claude\plans\full-tolong-di-check-bubbly-yao.md`. Keputusan user: bertahap; tetap DataTables (AG Grid ditunda); go-live 2026-11-01; tombol Close di Invoicing dihapus.
- Fase 1 fondasi server (status FU, INVOICE BERMASALAH, no faktur, kunci pengiriman, PIC opsional, go-live): selesai kode + tes.
- Fase 2 tab/card/kolom per tab + export; Fase 3 filter periode, Dashboard Plan Bayar, hapus Close Invoicing; Fase 4 font, skeleton, bukti Ctrl+V/seret, form bertahap: selesai kode + tes (lihat checkpoint).

### Lanjutan: sisa gap mockup (25 November 2026)
Rencana lengkap: `C:\Users\Febry\.claude\plans\minta-tolong-di-check-parsed-dream-of-6a90ef21-08db-4ab7-8179-a43d868fa079.md`. Specs tidak berubah sejak `ebb52559`; gap dari pembandingan ulang mockup vs kode workspace.
Keputusan user: tutorial driver.js masuk (fase terakhir); bukti terima tetap wajib (hanya bug invoice lama diperbaiki); card Total Monitoring = Lancar+Potensi+Macet; tanggal mulai disatukan ke config `tanggal_mulai_follow_up` = 2026-11-01.
- Fase 5 aturan server + bug: bukti invoice lama, tanggal mulai tunggal, card Total, cari banyak kata + haystack, card Closed per periode, filter "Belum ada FU", daftar customer, label Baru, rekap customer, nama kategori Excel, total Realisasi.
- Fase 6 interaksi: usulan jadwal FU berikutnya, peringatan bermasalah, FU tambahan batal/hapus, no faktur tahap 3, PIC, pesan simpan, navigasi tab, deep link Follow Up (Monitoring/Invoicing), klik baris/urut/periode Monitoring, dropdown Bulan + klik baris Dashboard.
- Fase 7 tampilan + Excel mengikuti mockup (header berkelompok, total tab Semua, hint, riwayat, format, Excel Monitoring/Follow Up/Dashboard).
- Fase 8 tutorial driver.js (Follow Up 19, Monitoring 7, Dashboard 5 langkah).
- Kriteria tiap fase: tes modul monitoring_piutang + Bukti_client_test lulus, `php -l`, `node --check` JS view; tanpa tes browser.
- Status 25 Nov 2026: Fase 5-8 selesai kode + tes (lihat checkpoint). Perubahan keputusan saat eksekusi: batas daftar TETAP 2026-10-01 (cek DB: 34 invoice Oktober sudah berjalan), disatukan di config `tanggal_mulai_daftar`.

## Geser kolom Monitoring Piutang (25 November 2026)

- Acuan: mockup `specs/docs/monitoring-piutang/mockup-monitoring-piutang.html` (`gridInv`, `gridCust`) dan MP-NFR-11.
- Cakupan: seret judul kolom di List per Invoice (No, No Invoice terkunci kiri) dan Rekap per Customer (Customer terkunci kiri). Modal detail tetap tabel biasa. Urutan tidak disimpan (mockup tidak menyimpan).
- Keputusan: tetap DataTables 1.10.7 + ColReorder 1.1.3 lokal (keputusan lama: AG Grid ditunda).
- Di luar cakupan (fitur AG Grid lain): filter per kolom, lebarkan kolom; geser kolom di Follow Up dan Dashboard Plan Bayar.
- Kriteria: `Kolom_client_test.js` dan tes modul lulus, tanpa tes browser.

## Geser kolom Follow Up Piutang dan Dashboard Plan Bayar (25 November 2026)

- Acuan: mockup `specs/docs/monitoring-piutang/mockup-monitoring-piutang.html` (`gridFU`, `gridVC`, `gridPB`) dan MP-NFR-11.
- Cakupan: seret judul kolom di Follow Up semua tab (No dan Invoice terkunci kiri) dan di Dashboard rincian plan serta realisasi (tanpa kolom terkunci, sama dengan mockup). Urutan tidak disimpan.
- Keputusan: DataTables 1.10.7 + ColReorder 1.1.3 lokal. ColReorder tidak mendukung header bertingkat, jadi DataTables hanya memegang satu baris judul (`data-grp`) dan baris grup digambar `assets/js/piutang-kolom.js` di thead terpisah; grup terbelah bila anaknya dipindah keluar (perilaku AG Grid). tfoot satu sel per kolom.
- Susulan (permintaan user): ubah lebar kolom seperti mockup (semua kolom kecuali No, minimal 70px) di `piutang-kolom.js` (`PiutangKolom.init`); lebar ikut kolom saat digeser, tidak disimpan.
- Di luar cakupan: menyeret judul grup sekaligus, filter per kolom, urut lewat klik judul (urutan baris tetap dari server).
- Susulan (disetujui user): ubah lebar juga dipasang di Monitoring Piutang (List per Invoice dan Rekap); klik setelah seretan ditahan supaya tidak ikut mengurutkan.
- Kriteria: `follow_up_piutang/tests/Kolom_client_test.js` dan tes modul terkait lulus, tanpa tes browser.

## Reset data approval pembayaran (dev), 2026-11-26

- Fase 0: konstanta DB `_dev`. Fase 1: hapus 5 approval belum dibayar. Fase 2: batalkan payment `BK--0826-0030` (refill) lalu hapus approval RPC-2026-0013/0014. Fase 3: verifikasi.
- Hapus hanya dengan ID eksplisit; format id approval dan id payment sama, jadi dilarang memakai pencarian `LIKE`.

## Keamanan Monitoring Piutang: XSS, batas data, bukti terima (26 November 2026)

Fase: (1) `esc()` piutang meng-escape kutip; (2) `detail`/`surat` mengikuti batas daftar + validasi parameter GET; (3) bukti terima lewat `monitoring_piutang/bukti` (izin Monitoring atau Follow Up), akses folder langsung ditolak di `.htaccess` root (tracked; `uploads/` di-gitignore); (4) cookie/CSRF global: terpisah, belum disetujui dikerjakan.
Kriteria: tampilan normal sama, nilai berkutip tidak keluar dari atribut, invoice di luar daftar 404, bukti tidak bisa dibuka tanpa login.

## Keamanan Follow Up Piutang: batas data, CSRF simpan/close, parameter (26 November 2026)

Fase: (1) `Piutang_aging::in_scope` dipakai Monitoring dan Follow Up (`form`, `history`, `save`, `close`), `no_faktur` maks 100 bila berubah; (2) `save`/`close` wajib AJAX; (3) `Piutang_aging::param` untuk parameter request, cari maks 100.
Keputusan: invoice di luar batas ditolak (tautan dari Invoicing menampilkan pesan); invoice close tetap bisa dibaca. CSRF global tidak dinyalakan.
Kriteria: alur normal sama; ditolak sebelum ada tulis data atau file.

## Filter Bank di Report Jurnal tab Pembayaran (26 November 2026)

Satu fase: model + view + JS bersama Jurnal All, aktif hanya di `report_jurnal_all`; filter saja tanpa kolom Bank (keputusan user).
Keputusan: cocok bila ada baris kredit `tr_jurnal` pada `coa_bank` terpilih (per `no_transaksi`); pilihan dari `ms_bank` aktif, digabung per COA. Tanpa migrasi.
Kriteria: daftar, total, dan Excel tersaring sama; Jurnal All dan tab lain tidak berubah.

## Keamanan: tutup endpoint modul jurnal lama (26 November 2026)

Fase: (1) hapus `fix_company` di `jurnal`, `jurnal_invoicing`, `jurnal_penerimaan`, `jurnal_payment`; (2) `show_404()` di constructor `report_jurnal_invoicing|penerimaan|payment`; (3) `show_404()` per method baca di `jurnal_invoicing|penerimaan|payment`.
Keputusan: method tulis `jurnal_*` dipertahankan karena dipanggil `Jurnal_all_dispatcher`; view/model lama tidak dihapus karena dibaca tes lain.
Kriteria: endpoint lama 404, posting/revisi lewat Jurnal All tidak berubah.

## Rilis Invoice Non Konsultasi ke main (26 November 2026)

Rencana lengkap: `docs/rencana-rilis-non-konsultasi-ke-main-2026-11-26.md`. Belum dieksekusi; menunggu keputusan pemilik (izin posting di main, cek outstanding, hasil query prasyarat).

## Audit keamanan Jurnal All (26 November 2026)

1. Petakan route aktif, permission, migrasi grant, dan dependensi baca/tulis. Kriteria fase ini adalah inventaris permukaan dan batas akses yang dapat ditelusuri ke source.
2. Tinjau kandidat dari inventaris, cek kontrol penghalang, lalu verifikasi bukti secara independen. Fase ini memakai source lokal dan bergantung pada inventaris fase 1.
3. Validasi skema laporan dan ledger, catat cakupan serta kebutuhan validasi, lalu simpan laporan di folder eksternal. Fase ini bergantung pada hasil verifikasi fase 2.

## Petty Cash PC-R-01..10: implementasi spec (27 November 2026)

Rencana lengkap: `C:\Users\Febry\.claude\plans\nah-jadi-di-folder-squishy-flurry.md`. Cakupan A penuh + B terbatas. Status dan bukti: `docs/task-progress.md` bagian "Petty Cash PC-R".

1. Fase 0-1: grounding, COA Petty Cash di master (`petty_cash_master`), jurnal memakai COA master (selesai).
2. Fase 2: Saldo Petty Cash, selisih, peringatan di Pelaporan/Approval (selesai).
3. Fase 3: jurnal pencatatan dibuat saat Approve, idempoten terhadap jurnal lama (selesai).
4. Fase 4: Preview Jurnal di Approval dan Konfirmasi, paritas dengan jurnal nyata (selesai).
5. Fase 5: Payment Hutang: COA Hutang ke STM/Piutang per company, bank pembayar dan Bank STM penerima dipilih saat Payment (selesai).
6. Fase 6 (tampilan template Jurnal All) tidak dikerjakan; penyamaan Payment dengan RP-R-36..39 ditunda sesuai spec.

## Invoicing INV-R-27..29: tanda terima, alamat amplop, non konsultasi di Invoiced (1 Desember 2026)

Spec: `specs/docs/mockup-invoicing/README.md`. Target `development` saja; tanpa tabel/migrasi dan jurnal.

1. Satu sumber data tab Invoiced (`Invoicing_model::invoiced_rows`) untuk tabel, card, badge, ekspor; konsultasi + non konsultasi.
2. Baris non konsultasi (label, penawaran, PIC, aksi tanpa Edit); invoice lama tanpa angka jurnal tampil "-" dan tidak dijumlahkan; ekspor: penawaran di kolom No. SPK, PIC di kolom Sales.
3. Cetak Tanda Terima dan Alamat Amplop (POST, tidak disimpan, izin Invoicing.View, audit tanpa isi); alamat hanya bisa diketik bila data kosong; layout mengikuti mockup (.docx asli tidak ada di repo).
4. Tes dan verifikasi jumlah di database lokal. Rilis ke main/upgrade tahap terpisah.

## Print Kwitansi Deposit (1 Desember 2026)

1. Pakai template cetak kwitansi Invoicing (opsi `$label_nomor`, `$tanpa_ppn`; default tidak mengubah Invoicing).
2. `Kwitansi_deposit::print_kwitansi` (POST, izin View): simpan hanya `print_keterangan` dan `no_po` baris DEP; nilai dari `tr_kwitansi_deposit`; tidak mengubah jurnal/company/saldo.
3. Tombol Print + popup di daftar dan detail. Target `development` dulu.

## Follow Up Piutang: satu daftar status FU (1 Desember 2026)
- Permintaan user: daftar status sama untuk semua FU (SUDAH/BELUM DI TERIMA DI KEUANGAN, SEDANG DALAM PROSES, BELUM PLAN BAYAR, PLAN BAYAR, MASIH MENUNGGU JAWABAN, REVISI INVOICE, BATAL, BERMASALAH).
- REVISI INVOICE, BATAL, BERMASALAH: follow up berhenti, plan bayar dan close ditolak (menggantikan MP-R-25). PLAN BAYAR mewajibkan tanggal plan bayar. INVOICE BERMASALAH lama tetap diterima. Tanpa migrasi.

## Bukti Potong PPh (pengganti Penerimaan PPH 23), disetujui 1 Desember 2026
Spec: `specs/docs/pph-invoice/`.
- Fase 0: baseline tes; perubahan audit trail `penerimaan_pph_23` yang belum di-commit diputuskan user lebih dulu.
- Tahap 1: tabel `tr_pph_bukti_potong`, `tr_pph_tindak`; menu "Bukti Potong PPh" (link dan permission lama); 4 tab, input bukti potong, Close, record, History; guard rollback penerimaan. Tanpa jurnal.
- Tahap 2: pengembalian lewat `request_payment` (`tipe='pengembalian_pph'`) sampai Payment; syarat status RP_TRANSFER_ENABLED production.
- Keputusan: UMKM tidak potong tidak ditampilkan; pengembalian proporsional per penerimaan; semua data tampil; tanpa jurnal juga untuk data lama (risiko: piutang PPh lama tidak tertutup otomatis, perlu disampaikan ke accounting).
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

## Request Payment → Record: urutan jenis transaksi + nomor (14 Desember 2026)

- Keputusan user: jenis mengikuti kartu ringkasan lalu nomor dokumen naik; berlaku di index Request Payment, Atur Pembayaran, Approval, dan seluruh daftar/export Record.
- Keberhasilan: semua layar memakai `Rp_sort`; paging SQL tetap benar; tidak ada perubahan data.
- Di luar cakupan: menu `record_payment`.

## Takeout PPh jurnal invoicing Oktober–Desember 2026 (2026-12-15)

Keputusan user: edit jurnal asli langsung (periode sudah tutup, finance mengizinkan); PPh 23 dan PPh Final di-takeout; keterangan diseragamkan ke `nama akun - no invoice - no SPK/penawaran`; baris PPN nol dibiarkan.

1. Analisis baca-saja dan daftar sebelum/sesudah 52 invoice (selesai).
2. Persetujuan daftar oleh user.
3. Script CLI dry-run + backup + rollback: `tr_jurnal`, GL per company (`javh`, `jurnal`), `tr_kartu_piutang`, `tr_invoicing`; jurnal penerimaan untuk invoice yang dibayar neto.
4. Uji di salinan database, jalankan di server, verifikasi balance, baris PPh habis, saldo piutang.

## Audit Trail Fase 8 — Purchase Order (disetujui 16 Desember 2026)

Cakupan 127 endpoint: 117 di manifest (`purchase_order` 89, `approval_po` 10, `purchase_order_payment` 16, `closed_po` 2) dan 10 penulis `purchase_order/controllers/Purchase_request.php`. Izin per endpoint (baca = View, tulis = Add/Manage/Delete); `approve_po_process` = `Approval_PO.Add`. Lookup form PO yang juga dipakai halaman approval PO menerima `Purchase_Order.View`, `Approval_PO.View`, `Closed_PO.View`, atau `Incoming.View`. Migrasi grant idempotent dibuat pada batch pertama yang menambah izin tulis dan dijalankan manual oleh user. Kriteria selesai sama dengan Fase 7; maksimum 10 endpoint per batch.

| Batch | Endpoint |
|---|---|
| 1 (selesai) | purchase_order: index, add, edit, Lihat, add_pr, EditHeader, detail, editPenawaran, View, viewPenawaran |
| 2 (selesai) | purchase_order: viewBentuk, addPenawaran, addPurchaseOrder, proses, view_po, add_top_po, close_po_modal, PrintHeader1, PrintHeader, PrintH |
| 3 (selesai) | purchase_order: PrintH2, PrintH3, CariKurs, AddMaterial, AddMaterial_Direct, LockMatrial, CariPrice, CariPPN, HitungHarga, UbahImport |
| 4 (selesai) | purchase_order: TotalWeight, CariIdMaterial, HitungUP, Hitjumlah, CariNamaMaterial, CariDescripitionMaterial, CariPanjangMaterial, CariLebarMaterial, FormInputKurs, CariQtyMaterial |
| 5 (selesai) | purchase_order: CariweightMaterial, CariTweightMaterial, CariWidthMaterial, CariIdBentuk, CariSupplier, CariTHarga, CariTDiskon, CariTPajak, CariTSum, CariMinHarga |
| 6 (selesai) | purchase_order: CariMinDiskon, CariMinPajak, CariMinSum, HitungTwight, getsales, getpic, cari_thickness, cari_density, hitung_komisi, carimsprofit |
| 7 (selesai) | purchase_order: cari_inven1, get_inven2, get_inven3, get_compotition_new, get_dimensi, get_compotition_old, get_dimensi_old, get_compotition, CariLokasi, getDateExp |
| 8 (selesai) | purchase_order: getPR, process_do, po_input_notes, add_checked_pr, del_checked_pr, clear_checked_pr, close_po |
| 9 (selesai) | purchase_order: delDetail, Approved, saveNewPenawaran, SaveEditHeader, saveEditPenawaran, deletePenawaran |
| 10 (selesai) | purchase_order: SaveNew, SaveEditPO, SaveEdit |
| 11 (selesai) | purchase_order: saveEditInventory, saveEditInventorylama, saveEditInventoryOld |
| 12 (selesai) | approval_po: seluruh 10 endpoint |
| 13 (selesai) | closed_po: index, view_po; purchase_order_payment: index, checkbx, req_app, req_inc_app, view, view_inc, check_list_inc, checkCheckedInv |
| 14 (selesai) | purchase_order_payment: search_inc, search_dp, search_pro, search_ret, rec_invoice_btn, check_invoice, clear_checked_invoice |
| 15 (selesai) | purchase_order_payment: save_invoice |
| 16 (selesai) | purchase_order/Purchase_request.php: delDetail, Approved, saveNewPenawaran, SaveNew, SaveEditHeader, saveEditPenawaran, deletePenawaran, saveEditInventory, saveEditInventorylama, saveEditInventoryOld; penutupan fase |

Status: **Fase 8 selesai** 16 Desember 2026 (127/127). Penutupan: `docs/audits/phase-8-completion.md`. Fase 9 hanya bila diminta.

## Perbaikan keamanan PR Stok (disetujui 16 Desember 2026)

Sumber: review keamanan `request_pr_stok`. Fase: (1) izin approval `app_pr_stock`, (2) izin dan cakupan dokumen, (3) SQL injection, (4) reset approval dan kunci PR yang sudah diproses, (5) XSS dan cookie HttpOnly, (6) budget server dan POST-only. Status: keenam fase selesai. Urutan level approval tidak ditegakkan (keputusan user). CSRF global di luar cakupan.

## Audit Trail Fase 12 — Master inventory (dimulai 19 Desember 2026)

17 endpoint: `accessories` 6, `accessories_category` 3, `unit` 4, `unit_packing` 4. Batch: (1, selesai 19 Desember 2026) `accessories` 6, laporan `docs/audits/phase-12-master-inventory-batch-1.md`; (2, selesai 19 Desember 2026) `accessories_category` 3, `unit` 4, `unit_packing` 4, laporan `docs/audits/phase-12-master-inventory-batch-2.md`; Fase 12 selesai 17/17, penutupan `docs/audits/phase-12-completion.md`. Keputusan terbuka: apakah penghapusan master yang masih dipakai harus ditolak (saat ini perilaku lama dipertahankan).

## Audit Trail Fase 11 — Outgoing dan Stock (dimulai 18 Desember 2026)

29 endpoint (bukan 28; `export_excel` belum ada di manifest): `stok_gudang_barang` 5, `costbook_stock` 5, `adjustment_stock` 7, `outgoing_stok_atk` 12. Batch: (1, selesai) `stok_gudang_barang` + `costbook_stock` 10; (2, selesai 18 Desember 2026) `adjustment_stock` 7, laporan `docs/audits/phase-11-outgoing-stock-batch-2.md`; (3, selesai 18 Desember 2026) `outgoing_stok_atk` 8 endpoint baca/cetak/edit request (`index`, `data_side_request_material`, `export_excel`, `server_side_request_produksi`, `data_side_spk_material`, `print_spk`, `print_spk_request`, `modal_request_edit`), laporan `docs/audits/phase-11-outgoing-stock-batch-3.md`; (4, selesai 18 Desember 2026) `outgoing_stok_atk` penulis (request, add, request_to_subgudang, kurang_stock), laporan `docs/audits/phase-11-outgoing-stock-batch-4.md`, dan penutupan `docs/audits/phase-11-completion.md`. **Fase 11 selesai 29/29.**; batch 3-4 boleh digabung bila berbagi helper transaksi. Pola, kriteria, dan keputusan sama dengan Fase 9-10 (izin yang sudah ada, tanpa migrasi, bug ditutup dan dilaporkan).

## Audit Trail Fase 10 — Incoming (dimulai 18 Desember 2026)

35 endpoint, 4 batch (maks. 10): (1, selesai) `incoming_stok` 8; (2, selesai) `incoming_departemen` 14 (satu controller utuh; dua penulis berbagi helper sehingga tidak dipecah); (3, selesai) `incoming_asset` 13. **Fase 10 selesai** 18 Desember 2026 (35/35); penutupan: `docs/audits/phase-10-completion.md`. Fase 11 hanya bila diminta. Pola dan kriteria sama dengan Fase 9. Izin memakai nama yang sudah ada; tanpa migrasi.

## Audit Trail Fase 9 — PR Departemen dan Asset (disetujui 16 Desember 2026)

86 endpoint, 9 batch (maks. 10): (1, selesai) `non_rutin` 10; (2, selesai) `non_rutin` 7 + `closed_pr` 2; (3, selesai) `app_pr_stock` 10; (4-7, selesai) `pr_asset` 40; (8-9, selesai) `asset_planning` 17 dan penutupan. **Fase 9 selesai** 18 Desember 2026 (86/86); penutupan: `docs/audits/phase-9-completion.md`. Fase 10 hanya bila diminta. Kriteria batch sama dengan Fase 7-8. Izin baru dan migrasi grant dikonfirmasi ke user lebih dulu.

---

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

## Modul Penghapusan Piutang (disetujui 2026-12-17)

Konsep: `specs/docs/penghapusan-piutang/`. Keputusan user: COA dari `coa_master` `db_sendigs_ss_stm` (level 5, awalan 6 / 72); approver = pemegang hak akses, pembuat/perevisi dilarang approve kecuali username `admin`; "1 company" = buku GL (STM 1/6/7, VUCA 4, Sustain 3/5; company jurnal 7/4/3); invoice lama hanya bila jurnal debit 1102-01-01 = `total_akhir_jurnal` (toleransi Rp1); close tetap manual; laporan disesuaikan. Asumsi: DEP dikecualikan, customer = `id_customer`, tanpa pembatalan.

| Fase | Isi | Selesai bila |
|---|---|---|
| 1 | Migrasi tabel, menu, permission (`penghapusan_piutang/migrations`) | Terpasang di DB lokal, aman diulang |
| 2 | Modul pengajuan + approval | Tes CLI aturan + integrasi lolos |
| 3 | Jurnal All: tampil, filter kategori, posting GL | Posting menulis javh/jurnal + kredit kartu piutang |
| 4 | Kunci di Penerimaan Piutang, guard rollback, close di Follow Up | Invoice terkunci ditolak; invoice dihapus bisa di-close |
| 5 | Monitoring Piutang + Report Piutang Per Invoice | Invoice dihapus bukan piutang dan bukan pembayaran |

Beda dari konsep: tidak ada kunci di Alokasi/Bukti Potong PPh (tidak memilih invoice / tidak mengubah saldo). Uji browser diizinkan user (XAMPP lokal).

---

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

## Audit Trail Fase 13 — Harga referensi (dimulai 23 Desember 2026)

Tujuan: 19 endpoint mencatat satu event per request; izin, validasi, dan upload di endpoint tersebut ditutup. Branch `development`, tanpa migrasi.

- Batch 1: `price_sup_barang_stok` (10). Batch 2: `price_ref_barang_stok` (5) dan `price_sup_raw_material` (4). Lalu laporan, manifest, checkpoint.
- `view`, `get_evidence_modal`, `history`, `get_history_data` menerima View supplier atau View price reference karena dipakai kedua modul.
- Upload dibatasi PDF, gambar, Excel, Word. File lama dihapus sesudah commit.
- Dipertahankan: dokumen Approved bisa diedit dan kembali Waiting Approval; approval menyentuh `modified_on` semua `budget_rutin_header`.
- Kriteria per batch: tes fixture RED pada kode lama lalu GREEN, sukses hanya setelah commit, lint dan `git diff --check` bersih.

## Audit Trail Fase 14 — Master operasional (selesai 23 Desember 2026)

65 endpoint: `departements` (5), `supplier` (7), `employees` (13), `master_customers` (23), `asset` (17). Tanpa migrasi.
Izin View/Add/Manage/Delete per modul; jurnal asset Manage; endpoint perusak tanpa pemanggil GET wajib POST.
Fitur yang sudah rusak sebelumnya (model tidak dimuat) tidak dihidupkan. Rincian: `docs/audits/phase-14-completion.md`.

## Audit Trail Fase 15 — Settings dan keuangan (selesai 23 Desember 2026)

`users`, `menus`, `permissions`, `master_bank`, `coa_expense`, dan 4 endpoint 2FA. Tanpa migrasi.
Penyalin izin massal dimatikan; 2FA butuh konfirmasi password milik sendiri. Rincian: `docs/audits/phase-15-completion.md`.

## Audit Trail Fase 16 — Budget (selesai 23 Desember 2026)

41 endpoint `budget_rutin`, `budget_periodik`, `budget_coa`, ditambah `approval_perubahan_budget`. Tanpa migrasi.
Controller lama `budget_coa/budget` dimatikan; bug loop simpan budget tahunan diperbaiki. Rincian: `docs/audits/phase-16-completion.md`.

## Audit Trail Fase 17 — Jurnal (selesai 23 Desember 2026)

31 endpoint lima modul jurnal. Controller hanya menutup event yang ia buka sendiri (aman saat dipanggil Jurnal All).
Keputusan teknis: `Base_Controller::__isset` dibatasi pada `module_audit_recorder`; tanpa itu wrapper audit tidak aktif.

## Audit Trail Fase 18 — Laporan operasional (selesai 23 Desember 2026)

13 endpoint tiga modul laporan. Satu event per request, metadata hanya filter; export menutup event sebelum file dikirim.
Izin tidak diubah (keputusan user). Penutupan: `docs/audits/phase-18-completion.md`.

## Audit Trail Fase 19 — Laporan jurnal (selesai 23 Desember 2026)

13 endpoint tiga modul yang sudah ditutup: percobaan akses dicatat di konstruktor, lalu tetap 404. Di `upgrade/php-8.5` modul masih hidup: audit saja.
Penutupan: `docs/audits/phase-19-completion.md`.

## Jurnal DPM dari PR Stok per barang (2026-12-24)

Cabang `pr stok` di `Pembayaran_material_model::set_jurnal`: satu debet per barang, COA `accessories.no_coa`, porsi `propose_purchase x price_ref` atas `payment_approve.jumlah` (`libraries/Stock_dpm_journal.php`). COA kosong/tidak terdaftar menolak preview. Cabang PR Departemen dan PR Asset tidak diubah.


# Rencana: Modul Pembatalan Invoice

Acuan: `specs/docs/pembatalan-invoice/` (mockup `index.html`, FR-01..14, NFR-01..08, TC-01..23, TI-01..10).
Pola yang ditiru: modul `penghapusan_piutang`. Branch `development`, DB dev `.106`, tanpa commit dan push.

## Perlu kamu putuskan (ada usulan default)

- **COA Retur Penjualan belum ada.** Usulan: disimpan di config, Approve ditolak selama kosong. Untuk uji di dev saya perlu satu nomor akun sementara dari kamu.
- **Approver = Direktur.** Usulan: diatur lewat permission `Approval_Pembatalan_Invoice.Manage`; pengaju tidak bisa approve sendiri (kecuali `admin`).
- **Ditolak:** hanya bisa Ajukan Ulang, nomor tetap, invoice tidak bisa dibuatkan pengajuan baru.
- **Migrasi di dev `.106`:** 3 tabel baru, 1 kolom penanda batal di `tr_invoicing`, menu dan permission. Disertai file rollback.

## Tahapan

1. Salin rencana ke `docs/implementation-plan.md`, cek struktur dan data invoice di dev (baca saja).
2. Migrasi dan library aturan: invoice yang boleh dibatalkan, nomor `PB-YYMM-NNN`, jurnal retur dibalik dari baris `tr_jurnal` asli. Tes unit.
3. Pengajuan: daftar, filter, gear, form 4 langkah (customer dulu, lampiran banyak), detail, Ajukan Ulang.
4. Approval: Tolak (alasan wajib) dan Approve dalam satu transaksi: jurnal, saldo 0, plan tagih pindah bulan atau penawaran dibuka lagi.
5. Kunci dua arah: Penerimaan Piutang, Alokasi Penerimaan, Bukti Potong PPh, Penghapusan Piutang.
6. Dampak ke modul lain: Jurnal All (tab Invoicing), hitungan "sudah diinvoice", Daftar Tagihan, Monitoring dan Report Piutang.
7. Audit trail di setiap endpoint, `php -l`, tes modul ini dan regresi modul yang disentuh.

## Uji browser di Brave (tahap akhir)

- Brave dijalankan lewat Playwright (`brave.exe` sudah ada), aplikasi lokal XAMPP. Kamu login sendiri di jendela itu (Finance, lalu approver).
- Jalankan TC-01..23 yang relevan dengan data dev, plus klik ganda dan file tidak valid.
- Tampilan dibandingkan dengan mockup lewat screenshot berdampingan per halaman; selisih diperbaiki lalu diuji ulang.
- Data uji tertulis di dev `.106` dan tidak saya hapus tanpa izin; nomornya saya laporkan.

## Selesai jika

- Alur ajukan, tolak, ajukan ulang, dan approve lolos di Brave, jurnal balance, dan hasil tes dicatat di `docs/task-progress.md`.
- Di luar cakupan: porting ke `upgrade/php-8.5` dan migrasi production.


# Rencana: Master Supplier dan Penilaian

Acuan: `specs/docs/rfq/` (FR-RFQ-05..11, test case RFQ-3 dan RFQ-6), mockup `specs/docs/po/index.html` menu Master Supplier.
DB dev `.106`, branch `development`, tanpa commit sampai kamu minta.

## Perlu kamu putuskan (ada usulan default)

- **Modul:** kembangkan `supplier` (tabel `new_supplier`). Ada 2 menu "Master Supplier" (`supplier` dan `master_supplier`); usulan: `master_supplier` dibiarkan.
- **Kode:** supplier baru `SUP-001`, dst. Tiga kode lama (`SUP2300001..3`) tidak diubah karena sudah dirujuk transaksi.
- **Data lama:** status PKP, email, dan NPWP kosong dibiarkan; wajib dilengkapi saat diedit berikutnya.
- **Penilaian:** siapa pun yang punya permission Manage Supplier (Purchasing) boleh menilai; tidak bisa diedit atau dihapus.

## Tahapan

1. Cek pemakai `new_supplier` (PO, Receive Invoice, Incoming, Payment, RFQ lama) dan field form sekarang.
2. Migrasi + rollback: kolom jenis, PKP, aktif; tabel `supplier_rekening` dan `supplier_penilaian`; salin `bank_account` lama.
3. Aturan dan tes unit: nama unik, NPWP wajib bila PKP, email, rekening lengkap, satu utama, maksimal 1 E-commerce.
4. Daftar: filter status, cari (termasuk no rekening), kolom penilaian dan PKP, Aktifkan / Nonaktifkan.
5. Form 5 bagian seperti mockup (Identitas, Pajak, Email, Rekening, Penilaian), tanpa field bidang.
6. Modal Nilai: skor 1-5 dan catatan wajib, referensi PO opsional, riwayat.
7. Supplier nonaktif tidak muncul di Create PO dan RFQ; rekening utama tetap ditulis ke `bank_account` agar modul lama jalan.
8. Audit trail, `php -l`, tes modul ini dan regresi modul yang disentuh.

Di luar cakupan: rekening tujuan di Create PO, undang supplier dan penilaian di layar RFQ (ikut fase PO / RFQ).

## Uji browser (Brave) di akhir

- Jalankan R3.1-R3.4 dan R6.1-R6.4, plus klik ganda dan request langsung tanpa hak akses.
- Screenshot daftar, form, dan modal Nilai dibandingkan dengan mockup; selisih diperbaiki lalu diuji ulang.
- Kamu login sendiri bila sesi sudah habis. Data uji di dev diberi awalan "UJI" dan nomornya saya laporkan.

## Selesai jika

- Semua skenario lolos, tampilan sesuai mockup, supplier lama tetap bisa dipakai di PO, dan hasil tercatat di `docs/task-progress.md`.


# Rencana Pengerjaan: RFQ lalu Jalur PO

## Context

Folder `specs` (commit `eb4252c2`, 24 Des) berisi spek to-be **RFQ** (`specs/docs/rfq/`) dan **Jalur PO** (`specs/docs/po/`). Master Supplier sebagai prasyarat sudah selesai. Tujuannya: PR metode PO wajib lewat penawaran dan approval pemilihan, lalu jurnal dan urutan alur PO (DP, Incoming, Receive Invoice) menjadi benar.

Mockup acuan: `specs/docs/po/index.html`. Kebutuhan: `fr-nfr-rfq.md`, `fr-nfr-po.md`. Skenario uji: `test-case-rfq.md`, `test-case-po.md`, `prosedur-po.xlsx` (case E1-E5).

## Keputusan yang sudah diambil

1. **Metode Pembelian tidak dibuat modul baru** karena dipakai meneruskan data PR. `pr`, `add_rfq`, `save_rfq` tidak diubah (sudah sesuai FR-RFQ-01..04).
2. RFQ, Perbandingan, dan Approval Pemilihan ditaruh **di dalam modul `metode_pembelian`** sebagai controller baru dengan tabel baru (tafsiran dari jawaban nomor 1).
3. **RFQ dirilis dulu**, baru PO.
4. **PO lama selesai dengan alur dan jurnal lama** (`alur_versi = 1`); aturan baru hanya untuk PO baru (`2`).
5. COA debit Incoming lewat **halaman setting COA** per jenis PR.

## Temuan dari kode yang mengubah spek

| Temuan | Dampak |
|---|---|
| Jalur PO aktif memakai `tr_purchase_order` / `dt_trans_po`, bukan `tran_po_header` seperti di tabel "perubahan data" spek | Kolom `id_rfq`, alasan penunjukan langsung, dll. ditambah ke `tr_purchase_order` |
| Create PO juga menerima PR **project consultant** (kasbon) dan `pr material` (stok) | Project consultant dikecualikan dari wajib RFQ dan tidak diubah |
| Jurnal hanya ada di `incoming_stok`; `incoming_departemen` / `incoming_asset` tidak menjurnal | Incoming PO baru harus membuat jurnal untuk ketiga jenis |
| `jenis_transaksi` PO (`Receive Invoice`, `Incoming`) tidak ada di `Jurnal_all_model::SOURCES` | Perlu card/tab PO baru |
| Request Payment menghitung PPN = ceil(DPP x 11%) | Untuk PO, PPN diambil dari Receive Invoice dan dikunci |
| Company jurnal hanya dipetakan untuk departemen COM003/006/012 | Company lain menghasilkan company kosong; pemetaan dibuat satu helper dan dikonfirmasi ke Accounting |

## Bagian A: RFQ

Lokasi: `application/modules/metode_pembelian/`. Nama controller baru tidak boleh bentrok dengan method lama (`rfq`, `perbandingan`, `approval`): `Rfq_penawaran.php`, `Rfq_banding.php`, `Rfq_approval.php`, plus `models/Rfq_model.php` dan `libraries/Rfq_rules.php`.

| Fase | Isi | Selesai bila |
|---|---|---|
| A0 | Salin rencana ini ke `docs/implementation-plan.md`; buat checkpoint. Cek host DB lokal. Grep pemakai `tran_rfq_*` dan `metode_pembelian/*` | Dependensi tercatat |
| A1 | Migrasi + rollback: `tr_rfq`, `tr_rfq_item`, `tr_rfq_supplier`, `tr_rfq_harga`, `tr_rfq_approval_log`; daftar menu + permission (pola `request_payment/migrations/011_register_menu_rp.sql`) | Migrasi dan rollback jalan di DB dev |
| A2 | `Rfq_rules` + tes unit: nomor RFQ-YYMM-NNN, 1 jenis PR, status, TOP 100%, pemenang per item, total + PPN + ongkir | Tes lulus |
| A3 | Menu RFQ: pop-up pilih item PR (hanya `metode_pembelian = 1`, sudah disetujui, belum di RFQ/PO), supplier sekali pilih (aktif, urut penilaian), Print/Email RFQ | Case RFQ-2, RFQ-3 |
| A4 | Catat harga (TOP terstruktur, lead time, file), tidak menawar, e-commerce, tutup / buka kembali | Case RFQ-4, RFQ-5 |
| A5 | Perbandingan, pemenang per item, ajukan approval; Approval Pemilihan (Approve / Pilih supplier lain / Reject). Pengaju tidak bisa approve sendiri | Case RFQ-7 |
| A6 | Create PO (`purchase_order`): isi otomatis per supplier pemenang; penunjukan langsung dengan alasan wajib; PR yang sedang RFQ terkunci; tampil di Approval PO dan View. RFQ jadi "PO Dibuat" setelah semua pemenang punya PO | PO dari RFQ tersimpan, server menolak pelanggaran |
| A7 | Regresi Metode Pembelian dan Create PO, uji browser, sembunyikan menu RFQ/Perbandingan lama | Siap rilis |

PR yang RFQ lamanya sedang berjalan saat go-live diselesaikan di menu lama, lalu menunya baru disembunyikan.

## Bagian B: Jalur PO

| Fase | Isi | File utama | Selesai bila |
|---|---|---|---|
| B0 | Grounding: tipe PR, `Pr_model`, `Purchase_order::runSaveNew`, stok gudang di `Incoming_stok`, alur `tr_expense.exp_inv_po` ke Payment | baca saja | Peta dampak tercatat |
| B1 | Migrasi + rollback: `alur_versi`, `id_rfq`, alasan, rekening tujuan, mode Penuh/Partial, ongkir, lampiran PO, riwayat email; tabel Incoming PO; kolom RI (jenis, mode potong DP); setting COA | `purchase_order/migrations/` | Jalan dan bisa di-rollback |
| B2 | `Po_journal` (PO1, PO3, PO4) dan aturan: DP sebelum Incoming, potong DP proporsional/full, DP 100%, sisa Uang Muka. Tes memakai angka E1-E5 | library baru, pola `unlocated_penerimaan/libraries/Unlocated_journal.php` | Saldo Uang Muka / Unbill / Hutang = 0 di semua case |
| B3 | Create PO dan Approval PO: TOP hanya DP/Progress total 100%, Penuh/Partial, PPN ikut PKP, rekening, ongkir, lampiran; tanpa Local/Import dan Delivery Date; pembuat tidak approve sendiri | `purchase_order`, `approval_po` | Test case 1.x, 2.x |
| B4 | Receive Invoice DP: nomor `RI-YYYY-MM-NNNNNN`, faktur wajib bila PKP, masuk Request Payment | `purchase_order_payment` | Jurnal PO1 balance |
| B5 | Incoming PO baru: multi PO tanpa DP, PO ber-DP 1 Incoming 1 PO, barang qty, jasa qty/%/Rp, jurnal per PO; update stok memakai ulang logika `Incoming_stok_model` | modul baru `incoming_po`; menu incoming lama tetap untuk non-PO, kasbon, dan PO versi 1 | Case 6, 6b; stok sama dengan cara lama |
| B6 | Receive Invoice Umum: 1 RI = 1 Incoming, jurnal per PO, potong DP | `purchase_order_payment` | Case 6c, E3-E5 |
| B7 | Request Payment + Payment: PPN terkunci dari RI, PPh 23 dipilih Finance, jurnal PO2/PO5 | `Rp_transfer.php`, `Request_payment_model.php`, `Pembayaran_material_model.php` | Transfer balance; kategori lain tidak berubah |
| B8 | Jurnal All card PO (1 transaksi per PO untuk Incoming), posting, Report Jurnal All | `jurnal_all/models/Jurnal_all_model.php` | Case 6d; tab lain tidak berubah |
| B9 | Close PO ditolak bila ada sisa Uang Muka; daftar PO dengan status progress; Print dan Email PO (hanya Approved) | `purchase_order` | Case 11, 20 |
| B10 | Regresi penuh, uji browser end-to-end E1-E5, matikan jalur lama untuk PO baru | | Siap rilis |

Catatan: modul `incoming_po` di B5 adalah modul baru. Ini tidak menyentuh `metode_pembelian`, tetapi akan saya konfirmasi sebelum B5 bila kamu lebih suka mengubah menu incoming lama.

## Aturan di setiap fase

- Simpan dokumen + jurnal dalam satu transaksi DB, token anti klik ganda, validasi ulang di server dengan lock baris.
- POST + CSRF, permission per menu, upload divalidasi (pdf/jpg/png) dengan nama acak.
- Semua endpoint tercatat di Audit Trail (`module_audit_recorder`, pola yang sudah ada).
- Pakai ulang: `supplier/libraries/Supplier_rules.php`, query penilaian di `Supplier_model`, `Pr_model` untuk daftar PR.

## Verifikasi

- Per fase: `php -l`, tes CLI modul aktif, regresi modul yang disentuh (`metode_pembelian`, `purchase_order`, `purchase_order_payment`, `request_payment`, `jurnal_all`). `metode_pembelian` Batch8 sudah gagal sejak sebelum pekerjaan ini.
- Akhir bagian: jalankan skenario test case di browser pada data berawalan "UJI", termasuk akun non-admin, klik ganda, dan request langsung tanpa hak akses.
- Acuan jurnal: `prosedur-po.xlsx` bagian E.

## Tahap akhir: uji browser, UI dibandingkan mockup (wajib)

Dijalankan di akhir Bagian A (bagian dari A7) dan akhir Bagian B (bagian dari B10), ditambah satu kali uji alur penuh Metode Pembelian → RFQ → PO → Payment setelah keduanya selesai.

1. Buka mockup `specs/docs/po/index.html` (dan `request-payment.html`) berdampingan dengan aplikasi di browser, menu demi menu.
2. Screenshot keduanya untuk tiap daftar, form, pop-up, dan tab: Metode Pembelian, RFQ, Perbandingan, Approval Pemilihan, Create PO, Approval PO, Receive Invoice DP / Umum, Incoming, Request Payment, Jurnal All, Close PO, Print PO / RFQ.
3. Cocokkan susunan kolom, label, urutan field, badge / status, aksi gear, pesan validasi, dan tampilan di lebar laptop.
4. Selisih diperbaiki lalu diuji ulang. Selisih yang disengaja (mengikuti tampilan sistem) dicatat beserta alasannya.
5. Cek console dan request yang gagal di tiap halaman.

Selesai bila semua skenario lolos, tampilan sesuai mockup, dan hasil (screenshot, selisih, data uji "UJI") tercatat di `docs/task-progress.md`. Bila sesi login habis, kamu yang login.

## Perlu disiapkan / risiko

- Master Supplier masih **belum di-commit**; sebaiknya di-commit sebelum A1 agar diff tidak tercampur (menunggu perintahmu).
- Nomor COA debit Incoming Biaya dan Aset dari Accounting (dibutuhkan saat B5).
- Daftar user/grup approver pemilihan (Management / Direktur).
- Pengaturan SMTP untuk Email RFQ / PO belum saya cek; diperiksa di A3, bila belum ada maka Print PDF jalan dulu.
- Ukuran maksimal lampiran belum ditentukan; default 10 MB.
- Belum termasuk: deploy ke production dan porting ke `upgrade/php-8.5` (dilakukan per rilis bila kamu minta).


---

# Rencana: Samakan Create PO dengan mockup, dan perbaiki bug total

## Context
Di browser lokal, Pilih PR dan Create PO masih tampilan lama. Field versi 2 hanya ditempel di bawah form lama (`views/_po_v2.php`), tidak sesuai mockup `specs/docs/po/index.html` (`rPrPick` baris 1333, `rPoForm` baris 1373).

Ada juga bug: item yang qty-nya sudah habis di-PO masih ikut dijumlahkan (PR261200001 tampil 105.326, seharusnya 7.326). Penyebabnya di `views/add_purchaseorder.php`: kolom qty memakai sisa (baris 325 dan 330), tetapi nilai memakai qty PR penuh (sekitar baris 270). Query "sudah di-PO" juga tidak menyaring `tipe`, sehingga `idpr` dari tabel PR berbeda bisa bertabrakan.

Keputusan user: **tanpa diskon** (persis mockup), dan **kolom Jenis (Barang/Jasa) disimpan ke database**.

Path di bawah relatif ke `application/modules/purchase_order/`.

## Fase 1: Bug total di form lama
Form lama tetap dipakai PR Asset, project consultant, dan saat sakelar mati, jadi tetap diperbaiki.
- `views/add_purchaseorder.php`: hitung nilai dari sisa qty; query sisa menyaring `tipe` (stok = `NULL`/`''`); baris bersisa ≤ 0 tidak ditampilkan.
- Cek read-only apakah ada PO tersimpan yang totalnya ikut salah. Hanya dilaporkan, data tidak diubah.

**Selesai bila:** PR261200001 tampil 7.326.

## Fase 2: Halaman Pilih PR (saat sakelar aktif)
- View baru `views/index_pr_v2.php`; `renderAddPurchaseOrder` memilihnya bila `Po_v2::active()`, `index_pr.php` tidak diubah.
- Sesuai mockup: judul dan petunjuk, filter status, tombol Kembali, kolom Jenis PR, Item (sisa), Status beserta keterangannya, dan tag RFQ (belum disetujui = terkunci; disetujui = "PO dari hasil RFQ").
- Data item sisa dan status RFQ disiapkan di controller/library (bukan query di view). Dipakai ulang oleh Fase 3.
- "Proses PO": wajib satu jenis PR; PR dengan RFQ disetujui harus sendirian lalu membuka form dari RFQ; tanpa RFQ muncul pop-up alasan penunjukan langsung.

**Selesai bila:** tampilan sama dengan mockup dan ketiga aturan di atas jalan.

## Fase 3: Form Create PO baru (PR Stok dan Departemen)
- Controller baru `controllers/Po_create.php` + `views/po_create.php`, mengikuti pola `Po_edit` (total **dihitung server**). `proses` mengarahkan ke sini bila sakelar aktif dan PR Stok/Departemen; Asset dan consultant tetap ke form lama.
- Alasan tidak menambal `SaveNew`: ia mempercayai total dari browser.
- Tiga bagian bernomor:
  1. **Supplier & PR:** supplier aktif dari Master Supplier, rekening terisi otomatis, Department (dari PR; PR Stok tidak punya sehingga dipilih, wajib, karena menentukan company jurnal).
  2. **Detail PO:** tanggal, currency IDR, keterangan, satu pilihan PPN 11% / tanpa PPN, ongkir, lampiran, Pengambilan PR, tabel item 9 kolom (centang, Item, Jenis, Qty PR, PO Qty, Unit Price + selisih harga PR, Nilai, PPN, Total).
  3. **TOP:** DP/Progress, tombol isi cepat, penanda total 100%, Value dan % saling mengisi.
- Label "BARU" dan catatan oranye mockup tidak disalin.
- Simpan, dalam `Po_post::write` (lock + transaksi): kunci baris PR, cek ulang sisa qty (menolak klik ganda / PO bersamaan), tulis header, item, baris ongkir, TOP, lampiran, `po_number` di header PR.
- Dipakai ulang: `Po_v2::hitung` (diskon 0), `Po_v2::check_files` / `store_files`, `Po_journal::check_top`, `Rfq_model::po_context` / `po_check` / `po_link`, `Pr_model::generate_code` / `BuatNomor`, `Supplier_rules::where_aktif`.
- Tambahkan aksi baru ke `libraries/Purchase_order_activity_map.php` dan `Po_specs.php` (Activity Log), izin `Purchase_Order.Add`.
- Migrasi `migrations/006_po_item_jenis.sql` (+ `007_rollback_…`): `dt_trans_po.jenis_item VARCHAR(6) NULL`. Dijalankan di lokal. `.106` hanya setelah diminta, dan **harus sebelum** kodenya di-deploy.

**Selesai bila:** PO dari ketiga jalur (RFQ, penunjukan langsung, partial) tersimpan dengan angka benar dan bisa di-approve.

## Fase 4: Verifikasi
- Test baru `tests/Po_create_test.php`: total (PPN/non-PKP/ongkir), tolak qty melebihi sisa, TOP bukan 100%, Penuh vs Partial.
- Jalankan ulang test `tests/` di `purchase_order` dan RFQ; bandingkan dengan kegagalan yang sudah ada sebelum perubahan.
- Browser (localhost), berdampingan dengan mockup: Pilih PR → form → simpan → Approval PO → View PO → Edit PO. PO uji dihapus setelahnya, setelah backup database lokal.
- Salin rencana ke `docs/implementation-plan.md`, perbarui `docs/task-progress.md` tiap fase. Tanpa commit/push kecuali diminta.

## Di luar cakupan
- Tampilan View PO, Approval PO, Receive Invoice, Incoming.
- Edit PO masih punya kolom diskon (PO baru nilainya 0). Perlu diselaraskan belakangan kalau mau konsisten.
- `config/po.php` tetap tidak di-commit dalam keadaan `true`.

## 29 Desember 2026: Pembayaran invoice PO (RI) pindah ke Pembayaran PR

- Tujuan: transfer yang memuat invoice PO (`tr_expense.exp_inv_po = 1`) dipilih dari Pembayaran PR dan tampil hanya di tab PR. Transfer campuran ikut PR secara utuh. Proses bayar dan jurnal tidak berubah.
- Fase 1: antrean, Payment List, Back/redirect. Fase 2: tes otomatis. Fase 3: uji browser di DB lokal lalu restore. Ketiganya selesai.
- Di luar cakupan: DPM tetap seperti sebelumnya; `specs` tidak diubah.

## 30 Desember 2026: COA debit Incoming PO dari item PR Departemen (selesai di lokal, di-commit ke `development`)

**Tujuan:** debit jurnal Incoming untuk PO dari PR Departemen memakai `rutin_non_planning_detail.coa` per item, sama dengan jurnal pembayaran Non-PO. PR Stok tetap memakai Setting COA PO (Persediaan).

### Keputusan (disetujui user)

- **Sumber COA:** `dt_trans_po.idpr` ke `rutin_non_planning_detail.id`, dibaca server saat Incoming. COA tidak diterima dari form.
- **COA kosong atau tidak ada di `coa_master`:** ditolak di Create PO, karena setelah menjadi PO, PR tidak bisa diedit lagi (`Non_rutin::editError`). Incoming memeriksa ulang sebagai pengaman. Tidak ada akun default.
- **Ongkir:** dibagi menurut DPP item per COA dari seluruh PO, bukan hanya item yang diterima saat itu. Aturannya tetap sama untuk Partial dan saat Incoming hanya berisi ongkir. Dibulatkan ke bawah per rupiah, sisa ke COA terakhir. PO-R-81 belum mengatur COA campuran.
- **Jurnal:** satu baris debit per COA (item ber-COA sama dijumlahkan). Kredit Unbill / Uang Muka, potong DP, dan 1 jurnal per PO tidak berubah.

Contoh tanpa DP: item A 3.000.000 (COA X), item B 1.000.000 (COA Y), ongkir 100.000. Dr X 3.075.000, Dr Y 1.025.000, Cr Unbill 4.100.000.

### Fase 1: Perhitungan jurnal

- `purchase_order/libraries/Po_journal.php`: `incoming()` menerima `[coa => nilai]` menggantikan satu nilai dan satu COA; fungsi baru untuk membagi ongkir. Pemanggilnya hanya `Incoming_po` dan `Po_journal_test`.
- Tes: satu COA (hasil lama tetap), dua COA, ongkir campuran dengan pembulatan, DP 100%, COA kosong ditolak, selalu balance.

### Fase 2: Data

- Migrasi `purchase_order/migrations/008_incoming_item_coa.sql` dan rollback `009`: kolom `coa VARCHAR(30) NULL` di `tr_po_incoming_item`, aman diulang.
- `tr_po_incoming_item.coa` diisi COA item; ongkir campuran NULL (rinciannya ada di `tr_jurnal`).
- `tr_po_incoming_po.coa_debit` tetap: diisi bila PO hanya punya satu COA, string kosong bila campuran. Pembacanya hanya Activity Log, yang juga sudah mencatat baris jurnal per COA.
- Tanpa pengisian data lama; Incoming dan jurnal yang sudah ada tidak diubah.

### Fase 3: Create PO, Incoming, dan layar

- `Po_pr::items()` dan `Po_create::simpan()`: ikutkan COA PR Departemen, tolak item yang dicentang bila COA-nya tidak sah, sebut nama itemnya.
- `Incoming_po` (`items`, `runAdd`, `simpan`): COA per item, kelompokkan debit, simpan COA item.
- `incoming_po/views/form.php`: preview jurnal per COA dengan nama akun; hitungannya sama dengan server.
- `Po_setting`: baris PR Departemen dihapus dari halaman karena tidak dipakai lagi (baris tabel dibiarkan); teks halaman disesuaikan. Baris Asset dibiarkan.

### Fase 4: Verifikasi

- `Po_journal_test`, `Po_create_test`, tes `purchase_order`, `Po_posting_test`, dan `Po_v2_activity_map_test`; bandingkan dengan kegagalan yang sudah ada.
- Uji di DB lokal setelah backup: satu COA, COA campuran + ongkir, Partial dua kali, DP 100%, PR Stok, COA kosong. Lanjutkan sampai Receive Invoice; Unbill dan Uang Muka harus nol.

### Fase 5: Uji browser di akhir (permintaan user)

- Create PO, Approval, Incoming, Receive Invoice, dan posting Jurnal All di localhost. Hasil di `docs/task-progress.md`.

### Kriteria berhasil

- Total debit per COA sama dengan DPP item ditambah bagian ongkirnya, termasuk setelah beberapa Partial.
- Preview sama dengan jurnal tersimpan. Jurnal PR Stok tidak berubah.

### Risiko dan urutan pasang

- Migrasi 008 dijalankan sebelum kode.
- 6 COA PR Departemen belum ada di buku VUCA, STM, dan Sustain (DB lokal): `5110-01-01`, `5111-01-01`, `6201-01-03`, `6205-01-01`, `6207-01-01`, `6210-01-01`. Jurnal terbentuk, posting ditolak `Po_posting` sampai COA ditambahkan.
- `1000-00-00` (ASSETS) masih bisa dipilih di PR Departemen lewat master `coa_expense`. Accounting perlu memutuskan apakah dikeluarkan.
- Di DB lokal tidak ada sisa PR Departemen bermetode PO yang COA-nya kosong; cek ulang di production sebelum pasang.

### Di luar cakupan

- COA per barang PR Stok, PO Asset / Project Consultant (masih alur lama), jurnal barang keluar, penambahan COA di buku company.
- `specs` tidak diubah; beri tahu pemiliknya soal COA per item dan pembagian ongkir.

## Wajib ganti password setiap 3 bulan (2 Januari 2027)

Status: selesai dan di-commit ke `development`. Acuan: `consultant_new` commit `eea2fdb4`.

- Keputusan user: begitu fitur naik, semua user termasuk admin langsung wajib ganti password, lalu setiap lewat 3 bulan. Tidak ada tombol menunda.
- Urutan: login, OTP bila 2FA aktif, lalu `users/ganti_password`. Penjaganya di `Admin_Controller`, jadi berlaku juga untuk session yang sedang berjalan.
- Aturan isi: minimal 8 karakter, huruf besar, huruf kecil, angka, simbol, maksimal 72 byte (batas bcrypt), beda dari password yang sedang dipakai. Berlaku juga di form Users.
- Langkah: kolom `users.password_changed_at` (NULL = wajib ganti), aturan di `MY_Form_validation`, masa berlaku di `Users_model`, penjaga, halaman, form Users, Activity Log, tes.
- Di luar cakupan: port ke `upgrade/php-8.5`, `Jurnal_nomor` dan `Jurnal_fn` (tidak memakai `Admin_Controller`), email pengingat, riwayat password.
