# Audit Trail Fase 9 batch 3 — `app_pr_stock` (17 Desember 2026)

## Cakupan (10)
`index`, `approval_head`, `approval_cost_control`, `approval_management`, `data_side_approval_pr_material`, `approval_planning`, `detail_planning`, `process_approval_satuan`, `process_approval_all`, `process_reject_all` (modul 10/10).

## Implementasi
- Wrapper `audited`: satu event; hasil dari JSON `status`; penolakan izin, level salah, dan dokumen tidak ada dicatat sebelum request berakhir.
- Metadata: nomor dokumen, id item, level, aksi, jumlah item; tanpa nominal, keterangan, atau alasan reject.
- Empat penulis: `trans_start`/`trans_complete` diganti `trans_begin` dan hasil commit diperiksa; sukses hanya setelah commit.

## Perubahan perilaku
- `data_side_approval_pr_material` **sebelumnya tanpa izin**, kini perlu salah satu izin View approval PR Stock (View, Head, Cost Control, Management). Tidak ada nama izin baru.

## Pengujian
- `Batch3_audit_test.php`: RED (0 event), lalu GREEN 264; `app_pr_stock/Security_test.php` 34 PASS.
- Regresi: tes `non_rutin`, `request_pr_stok`, dan `audit_trail` PASS, kecuali `audit_trail/Integration_test.php` yang tidak dijalankan (butuh DB lokal disposable).
- Database, browser, PHP 7.4.33 tidak diuji.

## Perbaikan SQL injection (diminta user setelah batch)
- `App_pr_stock_model`: `order[0][dir]` hanya `asc`/`desc`, kolom urut dari daftar tetap, `start`/`length` jadi angka; `length=-1` tanpa `LIMIT`.
- `Query_injection_test.php`: RED, lalu GREEN 27; Batch3 264 dan Security 34 PASS.
