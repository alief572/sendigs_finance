# Audit Trail Fase 8 batch 10 — simpan dan revisi PO (16 Desember 2026)

## Cakupan
`SaveNew`, `SaveEditPO`, `SaveEdit` (`purchase_order`).

## Implementasi
- `auditedWrite` + helper `validPoItems`, `failSave`, `endSave`. Sukses dicatat setelah commit; reason `invalid_input/not_found/qty_exceeded/begin_failed/write_failed/commit_failed/exception`.
- Izin `Purchase_Order.Add` dipertahankan. Perhitungan, penomoran, dan data yang disimpan tidak diubah.
- Ditolak sebelum menulis: item kosong/bukan array, tanggal kosong, PO kosong atau tidak ada (`SaveEditPO`, `SaveEdit`), `idpr`/`tipe_pr` berkutip (keduanya disambung ke SQL).
- Jalur lama `print_r` + `exit` di tengah transaksi kini rollback dan membalas JSON `status: 0` tanpa pesan database.
- Metadata: nomor PO dan jumlah item; tanpa nominal, supplier, atau catatan.

## Pengujian
- `Batch10_audit_test.php`: RED (0 event), lalu GREEN 49 skenario di PHP 8.5.12 dan 7.4.33; batch 1-9 PASS. Lint dan diff-check bersih.
- Data yang di-commit dan respons dibandingkan dengan controller lama untuk empat tipe PR (fixture sama): identik.
- DB dan model fixture; SQL asli, form, dan browser tidak diuji.

## Temuan lama (tidak diubah)
- PO tipe `project consultant` (dan `pr asset` pada revisi) dicek qty-nya ke tabel material planning; bila baris tidak ditemukan, simpan tampaknya ditolak dengan pesan qty melebihi PR.
- Nomor PO/surat dibuat dari `MAX` tanpa lock; dua simpan bersamaan bisa mendapat nomor sama.
- `SaveEdit` menghapus lalu menyisipkan ulang item; tidak punya pemanggil di view.
