# Fase 5 Audit Trail — `penerimaan_uang` batch 1

Tanggal: 10 November 2026. Status: **selesai pada cakupan fixture CLI** (tanpa DB live dan browser). 10 dari 18 endpoint `penerimaan_uang`; Fase 5 total 28 endpoint (10/28 selesai).

## Cakupan fase direvisi
Baseline 10 Oktober mencatat 18 endpoint untuk Fase 5 (`penerimaan_uang` 8). Kode 10 November punya `penerimaan_uang` 18 endpoint publik (penyelarasan Penerimaan Piutang dan Deposit, 30 Oktober), jadi Fase 5 = 28: `penerimaan_uang` 18, `penerimaan_pph_23` 4, `unlocated_penerimaan` 3, `historical_alokasi` 3. Tiga modul terakhir sama dengan manifest. Manifest sudah di-rebaseline.

## Endpoint batch 1
`index`, `get_report_penerimaan`, `export_excel`, `add_penerimaan_uang`, `get_receipt_companies`, `get_customer_deposit`, `get_customer_deposit_ledger`, `get_inv_by_cust`, `process_alokasi`, `process_kwitansi_deposit`. Semuanya baca atau preview; tidak ada penulisan data bisnis. Batch 2 (8 endpoint, termasuk `save_*` dan `rollback_penerimaan`) belum dikerjakan.

## Pola
Pola Fase 4 dipakai ulang di `Penerimaan_uang.php`: `beginAudit`, `completeAudit`, `auditSafeData`, `auditRestrict`. Tambahan khusus modul ini:
- `deny_without()` (jalur AJAX, jawab 403) kini mencatat `denied` sebelum menjawab. `auditRestrict()` dipakai untuk endpoint yang memakai `auth->restrict()`.
- `auditRestrict()` memeriksa `function_exists('has_permission')` karena beberapa tes lama memuat controller tanpa helper itu; di aplikasi nyata helper selalu ada.
- `auditPreviewRejected()` mencatat tujuh jalur penolakan preview invoice lama di `process_alokasi`.
- `export_excel`: `complete` dicatat sebelum `Xlsx_export::download()` karena download langsung mengirim file lalu `exit`.

## Keputusan hasil per endpoint
| Endpoint | Sukses (status 1) | Gagal (status 0) |
|---|---|---|
| `index` | halaman dirender | akses ditolak; error model dicatat `interrupted` oleh fallback |
| `get_report_penerimaan` | daftar dikirim (`row_count`) | akses ditolak |
| `export_excel` | dicatat sebelum unduhan | akses ditolak |
| `add_penerimaan_uang` | form dirender (`receipt_kind`) | alokasi tidak ada (`not_found`), akses ditolak |
| `get_receipt_companies` | daftar company | customer tidak valid, gagal memuat |
| `get_customer_deposit` | saldo dimuat (`scope` customer/company) | konteks atau skema deposit tidak tersedia |
| `get_customer_deposit_ledger` | daftar mutasi dikirim | konteks tidak valid |
| `get_inv_by_cust` | daftar dikirim (`row_count`, boleh 0) | customer tidak valid |
| `process_alokasi` | preview dirender (`mode` consulting/legacy) | preview ditolak (`reason`), akses ditolak |
| `process_kwitansi_deposit` | preview dirender | preview ditolak, akses ditolak |

`get_customer_deposit_ledger` tetap dicatat **sukses** saat saldo aktif gagal dibaca: perilaku lama menjawab `status: 1` dengan daftar mutasi dan teks "Perlu rekonsiliasi". Audit mengikuti respons yang dikirim ke pengguna, bukan menilai ulang.

## Metadata
Hanya scalar: `row_count`, `invoice_count`, `receipt_kind`, `scope`, `mode`, `deposit_used`, `id_alokasi`, `id_customer`, `id_company`, `reason`, `outcome`. ID dibuang bila bentuknya tidak wajar. Tidak dicatat: nama customer, nominal, isi form, nomor invoice, catatan bank. Tes menegaskan tidak ada `PRIVATE` yang bocor.

## Verifikasi
1. **RED**: `Batch1_audit_test.php` dijalankan sebelum endpoint diinstrumentasi (helper sudah ada, belum dipakai): `index: harus tepat satu event, dapat 0`.
2. **GREEN**: `penerimaan_uang/tests/Batch1_audit_test.php` PASS **36 skenario** (fixture in-memory, controller dan `Module_audit_recorder` asli, subprocess untuk `exit`/`denied`/shutdown).
3. **Regresi PASS (PHP 7.4)**: `Permission_test`, `legacy_vuca_preview_test`, `Detail_page_test`, `Add_template_contract_test`, `detail_journal_test`, `Invoice_list_date_test`, `Deposit_company_test`, `Consulting_receipt_tobe_test`; `audit_trail` Auth/Controller/Legacy/Logger/Menu/Query/Recorder; Fase 4 `approval_invoice_so` (21), `plan_tagih` (41), `invoicing` (155).
4. `php -l` dan `git diff --check` bersih.
5. **Tes yang gagal di luar perubahan ini**:
   - `Lookup_bootstrap_test.php`: gagal dengan pesan sama ("Unscoped lookup") pada salinan HEAD murni (`git archive`), jadi bukan akibat batch ini.
   - `Report_penerimaan_serverside_test.php`: path keras `/var/www/html` (butuh container Docker). Tidak dijalankan terhadap HEAD.
   - `Xlsx_export_test.php`: gagal di `Ledger filename`; tes ini tidak memuat controller maupun `Xlsx_export.php` yang berubah (`git diff` kosong untuk library itu). Tidak dijalankan terhadap HEAD.
   - `audit_trail/Integration_test.php`: baseline lama Fase 3.
   Tidak ada yang diperbaiki atau dilemahkan.

## Perubahan perilaku
Tidak ada perubahan alur bisnis atau respons. Satu-satunya perubahan di luar pencatatan: `deny_without()` memanggil `completeAudit` sebelum `http_response_code(403)`.

## Temuan di luar cakupan (tidak diubah)
1. `process_alokasi` jalur invoice lama mengakses `$get_bank['coa_bank']` dan beberapa kunci array tanpa pengecekan kosong; alokasi tidak ditemukan bisa menimbulkan notice PHP.
2. `get_customer_deposit` untuk konteks per customer tidak memeriksa hak akses per company; hanya `Penerimaan_Uang.View`.
3. Controller dipakai langsung oleh tes lain tanpa helper `has_permission` (`Add_template_contract_test`, `Lookup_bootstrap_test`); itu sebabnya `auditRestrict` memakai `function_exists`.

## Keterbatasan
- Menu/DB live dan browser tidak diperiksa; template, model, `Consulting_receipt::preview`, dan `Xlsx_export` dimock atau di-stub.
- Jalur sukses preview konsultasi (`Consulting_receipt::preview` penuh) tidak diuji di sini; yang diuji penolakan dan pencatatan hasil. Cakupan preview penuh ada di `Consulting_receipt_tobe_test` dan `integration_test` (butuh MariaDB).
- Tidak ada commit, push, atau migration. `Penerimaan_uang.php` dan `Batch1_audit_test.php` belum di-commit.

## Langkah berikutnya
Batch 2 `penerimaan_uang` (8 endpoint): `save_kwitansi_deposit`, `save_penerimaan_piutang`, `detail`, `view`, `view_surat`, `draft_rows`, `get_alokasi_penerimaan`, `rollback_penerimaan`. Mulai hanya jika diminta. Batch 3: `penerimaan_pph_23`, `unlocated_penerimaan`, `historical_alokasi` (10 endpoint).
