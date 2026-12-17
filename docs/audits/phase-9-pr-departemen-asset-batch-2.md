# Audit Trail Fase 9 batch 2 — `non_rutin` sisa dan `closed_pr` (16 Desember 2026)

## Cakupan (9)
`non_rutin`: `approval_management`, `print_pengajuan_non_rutin`, `edit_detail`, `close_pr_modal`, `close_pr`, `app_pr_dept_finance`, `get_data_non_rutin` (modul 17/17). `closed_pr`: `index`, `view_barang_pr` (2/2).

## Perubahan perilaku
- `view_barang_pr` sebelumnya tanpa izin: kini `Closed_PR.View`; input tidak valid 400.
- `edit_detail`/`close_pr` memeriksa begin dan commit; sukses hanya setelah tersimpan.
- Daftar PR Departemen tidak lagi mengirim pesan SQL dan query ke browser (kini dicatat di log server).
- View `closed_pr` meng-escape nilai database.

## Pengujian
- `Batch2_audit_test.php`: RED (0 event), lalu GREEN 132, termasuk PDF dari mPDF asli; batch 1 158 dan Security 71 PASS. PHP 8.5.12, fixture DB/auth. Database, browser, PHP 7.4.33 tidak diuji.
