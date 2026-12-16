# Audit Trail Fase 8 batch 9 — `purchase_order` 6 penulis (16 Desember 2026)

## Cakupan
`delDetail`, `Approved`, `saveNewPenawaran`, `SaveEditHeader`, `saveEditPenawaran`, `deletePenawaran`.

## Implementasi
- Pola batch 8 (`auditedWrite` + `transact`); helper baru `writeTarget`.
- Izin yang sudah ada dipertahankan: `Delete` (`delDetail`, `Approved`, `deletePenawaran`), `Add` (tiga penyimpan penawaran). Tidak ada migrasi baru.
- Id kosong atau baris tidak ada ditolak sebelum menulis (respons JSON `status: 0`). Sebelumnya update/delete pada id yang tidak ada dilaporkan sukses.
- Harga dolar: kurs kosong/nol atau harga bukan angka ditolak. Pesan dan bentuk JSON tetap.
- `saveEditPenawaran` mengirim `code: null` (sebelumnya variabel tidak terdefinisi, nilai sama).

## Pengujian
- `Batch9_audit_test.php`: RED (0 event), lalu GREEN 77 skenario di PHP 8.5.12 dan 7.4.33; batch 1-8 PASS. Lint dan diff-check bersih.
- DB fixture; SQL asli dan browser tidak diuji.

## Temuan lama
- `saveEditPenawaran` menulis `$noinal = '1'` (salah ketik `$nominal`): pilihan kurs di luar spot/10/30 tidak pernah berhasil di PHP 8. Perilaku dipertahankan sebagai penolakan; perbaikan menunggu keputusan.
- `delDetail`, `saveNewPenawaran`, `SaveEditHeader`, `saveEditPenawaran`, `deletePenawaran` tidak punya pemanggil di view.
- `Approved` mengubah status PO menjadi disetujui (dipanggil dari `purchase_order`, `approval_po`, `closed_po`, `incoming`) dengan izin `Purchase_Order.Delete`.
