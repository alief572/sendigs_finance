# Fase 5 Audit Trail — `penerimaan_uang` batch 2

Tanggal: 10 November 2026. Status: **selesai pada cakupan fixture CLI** (tanpa DB live dan browser). 8 endpoint; `penerimaan_uang` kini **18/18**, Fase 5 **18/28**. Batch 3 (`penerimaan_pph_23`, `unlocated_penerimaan`, `historical_alokasi`, 10 endpoint) belum dikerjakan.

## Endpoint batch 2
Tulis: `save_kwitansi_deposit`, `save_penerimaan_piutang`, `rollback_penerimaan`. Baca: `detail`, `view`, `view_surat`, `draft_rows`, `get_alokasi_penerimaan`.

## Pola
Helper dari batch 1 dipakai ulang. Tambahan di `Penerimaan_uang.php`:
- `$auditCtx`: konteks (mode, jumlah invoice, id alokasi, deposit/Lebih Bayar) yang diisi begitu endpoint mengetahuinya, lalu otomatis ikut ke setiap `completeAudit()`. Dipakai karena `save_penerimaan_piutang` punya belasan jalur keluar di dalam `save_legacy_penerimaan_piutang()`.
- `auditReceiptResult()`: hasil jalur konsultasi v3. Status 1 hanya bila `Consulting_receipt::save/rollback` mengembalikan `status` 1, yang berasal dari commit di `Invoice_consulting_service::mutate()`.
- `auditOpen()`: bila `serialized()` gagal (lock tidak didapat atau error tak terduga) ia sudah menjawab JSON gagal tetapi scope masih terbuka; controller menutupnya sebagai gagal (`serialized_failed`).
- `legacy_fail($message, $reason)`: setiap penolakan validasi invoice lama kini membawa alasan.

## Keputusan hasil
| Endpoint | Sukses (status 1) | Gagal (status 0), `reason` |
|---|---|---|
| `save_penerimaan_piutang` invoice lama | setelah `trans_commit` mengembalikan true (`committed`, `no_surat`) | `invalid_invoice_count`, `allocation_guard`, `serialized_failed`, `invalid_input`, `invalid_deposit_amount`, `deposit_total_mismatch`, `deposit_with_lebih`, `lebih_scope_invalid`, `lebih_sum_mismatch`, `deposit_schema_missing`, `deposit_consume_failed`, `lebih_voucher_failed`, `insert_header_failed`, `insert_detail_failed`, `insert_journal_failed`, `update_invoice_failed`, `update_allocation_failed`, `update_split_failed`, `transaction_failed`, `commit_failed`, `permission_denied` |
| `save_penerimaan_piutang` konsultasi, `save_kwitansi_deposit` | `Consulting_receipt::save` mengembalikan `status` 1 | `save_rejected`, `permission_denied` |
| `rollback_penerimaan` invoice lama | setelah commit (`rolled_back`) | `invalid_id`, `not_found`, `allocation_guard`, `later_receipt_exists`, `journal_posted`, `deposit_used`, `deposit_restore_failed`, `serialized_failed`, `transaction_failed`, `commit_failed`, `permission_denied` |
| `rollback_penerimaan` konsultasi | `Consulting_receipt::rollback` status 1 | `rollback_rejected` |
| `detail`, `view`, `view_surat`, `draft_rows`, `get_alokasi_penerimaan` | dirender, dikirim, atau redirect berhasil | `not_found`, `permission_denied` |

Jalur `print_r` + `exit` di `save_legacy_penerimaan_piutang` (enam titik) dipertahankan apa adanya; hasil dicatat sebelum keluar.

## Dua event dihindari
`Invoice_consulting_service::mutate()` punya recorder sendiri. Controller membuka scope lebih dulu, jadi `begin()` di `mutate()` ditolak dan hanya controller yang menulis event. Dibuktikan dengan `mutate()` asli di tes (commit sukses dan commit gagal): 0 event dari `mutate()`, tepat 1 event atas nama `penerimaan_uang`.

## Perubahan perilaku (sukses ditentukan setelah commit)
Di CodeIgniter 3, kegagalan commit hanya terlihat dari nilai balik `trans_commit()`. Dulu diabaikan; kini diperiksa:
- `save_legacy_penerimaan_piutang`: commit gagal sekarang `trans_rollback()` lalu `status: 0` (dulu tetap `status: 1`, "Save penerimaan berhasil").
- `rollback_legacy_penerimaan`: sama; commit gagal sekarang `status: 0` (dulu tetap "Rollback penerimaan berhasil dilakukan").
- `rollback_legacy_penerimaan` kini memakai `auditRestrict()` agar `denied` tercatat; alur `restrict()` tidak berubah.

## Metadata
Hanya scalar: `mode`, `invoice_count`, `receipt_kind`, `id_alokasi`, `id_penerimaan`, `no_surat`, `deposit_used`, `lebih_used`, `row_count`, `reason`, `outcome`. `no_surat` hanya dicatat untuk penerimaan yang berhasil disimpan; nomor surat yang dicari lewat `view_surat` tidak dicatat. Tidak dicatat: nominal, nama customer, nomor invoice, isi form. Tes menegaskan tidak ada `PRIVATE` bocor, termasuk di keluaran jalur `exit`.

## Verifikasi
1. **RED**: `Batch2_audit_test.php` dijalankan sebelum instrumentasi: `save_penerimaan_piutang: harus tepat satu event, dapat 0`.
2. **GREEN**: `penerimaan_uang/tests/Batch2_audit_test.php` PASS **61 skenario**; `Batch1_audit_test.php` tetap PASS 36. Fixture memakai controller dan `Module_audit_recorder` asli, persistensi in-memory, subprocess untuk jalur `exit` dan `denied`.
3. **Regresi PASS (PHP 7.4)**: `Permission_test`, `legacy_vuca_preview_test`, `Detail_page_test`, `Add_template_contract_test`, `detail_journal_test`, `Invoice_list_date_test`, `Deposit_company_test`, `Deposit_fifo_test`, `Consulting_receipt_tobe_test`; `audit_trail` Auth/Controller/Legacy/Logger/Menu/Query/Recorder; Fase 4 `approval_invoice_so` (21), `plan_tagih` (41), `invoicing` (155).
4. `php -l` dan `git diff --check` bersih.
5. **Gagal di luar perubahan ini**: `Lookup_bootstrap_test.php` (gagal sama "Unscoped lookup" pada salinan HEAD murni; dicek di batch 1). Baseline lain tidak dijalankan ulang di batch ini: `Report_penerimaan_serverside_test` (path Docker), `Xlsx_export_test`, `audit_trail/Integration_test`.

## Temuan di luar cakupan (tidak diubah)
1. `save_legacy_penerimaan_piutang` membaca `$get_inv['non_kons']` dan `$get_spk_penawaran['id_penawaran']` tanpa memeriksa kosong; invoice atau SPK yang hilang menimbulkan notice PHP dan bisa berujung data setengah jadi sebelum transaksi dibuka.
2. Enam jalur kegagalan tulis di save legacy masih `print_r` + `exit` (dibiarkan agar perilaku lama utuh); klien menerima teks SQL mentah, bukan JSON.
3. `rollback_legacy_penerimaan` memanggil `$this->db->update('tr_invoicing')` dan `delete` tanpa memeriksa nilai balik tiap langkah; kegagalan di tengah hanya terdeteksi lewat `trans_status()`.
4. `rollback_penerimaan` memanggil `auth->restrict(deletePermission)` setelah `serialized()` mengambil dua lock; penolakan izin terjadi di dalam lock.
5. `get_alokasi_penerimaan` dan model-nya mencetak JSON langsung dari model; sukses dicatat setelah model kembali, jadi kegagalan query di dalam model tidak terlihat sebagai gagal (hanya `interrupted` bila melempar).

## Keterbatasan
- Menu/DB live dan browser tidak diperiksa; template, model, dan `Xlsx_export` dimock.
- Jalur sukses `Consulting_receipt::save/rollback` (konsultasi v3) tidak dijalankan penuh di sini: yang diuji adalah penolakan, invarian satu event dengan `mutate()` asli, dan penghentian saat scope sudah terbuka. Cakupan penuh transaksi ada di `Consulting_receipt_tobe_test`, `Deposit_fifo_test` (lulus) dan `invoicing/tests/Consulting_integration_test.php` (butuh MariaDB; tidak dijalankan).
- Tidak ada commit, push, atau migration. `Penerimaan_uang.php`, `Batch1_audit_test.php`, dan `Batch2_audit_test.php` belum di-commit.

## Langkah berikutnya
Batch 3 (10 endpoint): `penerimaan_pph_23` (`index`, `add`, `save_penerimaan_pph_23`, `get_alokasi_penerimaan_pph23`), `unlocated_penerimaan` (`index`, `get_unlocated_penerimaan`, `rollback`), `historical_alokasi` (`index`, `get_historical_alokasi`, `get_timeline`). Titik risiko: `save_penerimaan_pph_23` (upload, `print_r`+`exit`, `create_jurnal` terpisah setelah commit). Mulai hanya jika diminta.
