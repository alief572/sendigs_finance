# Audit Trail Fase 20: verifikasi akhir (23 Desember 2026)

Status: **verifikasi dijalankan, rollout belum dapat dinyatakan selesai** karena temuan di bawah.

## Terbukti
- **Penulisan ke tabel `logs` berjalan** di database dev `.106` dengan framework asli (sesi uji user id 7, username `uji_fase20`): halaman dan data baca-saja tercatat dengan module, methode, user, status, dan metadata yang benar. Sebanyak 34 baris uji tertinggal di `logs`, sebagian berstatus "terhenti" akibat probe yang belum meniru routing (bukan bug aplikasi). Aksi tulis tidak diuji ujung ke ujung.
- Tes audit tanpa MySQL: `development` 97/99, `upgrade/php-8.5` 81/85.

## Tes gagal (bukan akibat instrumentasi)
- `metode_pembelian/tests/Batch8_audit_test`: lulus di commit auditnya (`a52afa80`); data tiruan kurang `no_pr` setelah fitur `1c0b3daa`.
- `pengajuan_rutin/tests/Batch1_audit_test`: sudah gagal pada commit 3 Desember (`632f79b4`, `71253ae3`).
- `expense/tests/Batch2_audit_test` (php-8.5): sudah gagal di `ca5c39f1`.
- `jurnal_all/tests/Audit_test` (php-8.5): sudah gagal sebelum port Fase 17.

## Temuan 1: penampil Audit Trail tidak ada di server
`upgrade/php-8.5` dan `main` tidak memuat `application/modules/audit_trail` (controller, model, view, migrasi). Yang ada hanya helper dan library pencatat. Log di server hanya bisa dibaca lewat database.

## Temuan 2: Fase 3 dan 4 tidak pernah dibawa ke upgrade/php-8.5
Method publik tanpa pencatatan (84): `expense_petty_cash` 25, `expense` 19, `actual_plan_tagih` 11, `plan_tagih` 8, `petty_cash_master` 7, `petty_cash_vuca_sustain` 6, `unlocated_penerimaan` 5, `approval_invoice_so` 3.

## Temuan 3: modul di luar rencana fase (development)
Method publik tanpa pencatatan (47): `kwitansi_deposit` 10, `penghapusan_piutang` 9, `monitoring_piutang` 8, `follow_up_piutang` 7, `unlocated_penerimaan` 5, `Plan_bayar` 5, `deposit_customer` 3. Termasuk aksi tulis (simpan/posting kwitansi, simpan/close follow up, proses unlocated).

## Cara cek dan batasannya
Analisis statis: tiap method publik harus mencapai pemanggilan pencatat, langsung atau lewat method kelasnya. `expense` (5) dan `invoicing` (2) memakai pemanggilan dinamis dan sudah diperiksa manual. Ini tidak membuktikan setiap cabang di dalam method. Modul di luar manifest pada `upgrade/php-8.5` belum diperiksa. Browser belum diuji.

## Tindak lanjut Tahap 3 (development, 23 Desember 2026)
Temuan 3 ditutup: 47 method kini tercatat lewat trait `Audit_endpoint`. `save` dan `post_journal` kwitansi serta `proses_save` dan `pindahkan` unlocated sebelumnya sudah tercatat lewat `Invoice_consulting_service::mutate`; kini satu event dengan nama endpoint.

**Celah izin lama (belum diperbaiki):** `if (isset($this->auth)) $this->auth->restrict(...)` di `kwitansi_deposit` (index, add, export_excel) dan `deposit_customer` (index, detail, export_excel) tidak pernah dijalankan.
