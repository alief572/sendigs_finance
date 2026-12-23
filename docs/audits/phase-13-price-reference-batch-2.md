# Audit Trail Fase 13 batch 2: `price_ref_barang_stok` dan `price_sup_raw_material` (23 Desember 2026)

Status: selesai lokal, belum di-commit. 5 + 4 endpoint.

## Perubahan
- `process_approval`: hanya menerima `approve`/`reject`; header dikunci dalam transaksi sehingga approval ganda ditolak; setiap tulis diperiksa.
- Raw material `add` (simpan) selalu butuh `Manage`, apa pun id di URL.
- `update_kurs` wajib `Manage`, `excel_report` wajib `View`, `view`/`get_data` price reference wajib `View`.
- Nama file evidence memakai kode dari database (sebelumnya `code_lv4` dari POST, path traversal). Jenis file dibatasi.
- Output daftar dan form di-escape.

## Validasi
`Batch2_audit_test.php`: RED pada kode HEAD (0 event), GREEN 505 pemeriksaan (PHP 8.5.12). DB, browser, upload, dan isi Excel tidak diuji.
