# Audit Trail Fase 13 batch 1: `price_sup_barang_stok` (23 Desember 2026)

Status: selesai lokal, belum di-commit. 10/10 endpoint: `index`, `get_data`, `add`, `edit`, `view`, `save_data`, `delete_data`, `history`, `get_history_data`, `get_evidence_modal`.

## Perubahan
- Satu event per request; sukses hanya setelah commit.
- Izin: baca `View`, form baru `Add`, edit `Manage`, hapus `Delete`. `view`, `get_evidence_modal`, `history`, `get_history_data` menerima View supplier atau View price reference (dipakai halaman approval).
- `save_data`: `type=add` ditolak bila `no_doc` sudah ada; kategori, barang, angka, dan masa berlaku divalidasi.
- Upload dibatasi JPG, PNG, PDF, XLS/XLSX, DOC/DOCX; nama file diberi sufiks acak; file lama dihapus sesudah commit, file baru dibuang bila gagal.
- `delete_data` dan edit mengunci baris header (`FOR UPDATE`).
- Output daftar, detail, dan riwayat di-escape.

## Validasi
`Batch1_audit_test.php`: RED pada kode HEAD (0 event), GREEN 506 pemeriksaan (PHP 8.5.12). Tes menemukan link Edit yang belum di-escape; sudah diperbaiki. DB, browser, dan upload nyata tidak diuji.
