# Audit Trail Fase 8 batch 12 — `approval_po` (16 Desember 2026)

## Cakupan (10/10)
| Endpoint | Izin `Approval_PO` |
|---|---|
| `index`, `data_side_approval_pr_material`, `View`, `detail_planning`, `po_approval`, `approval_planning` (GET) | View |
| `approval_planning` (POST), `process_approval_satuan`, `process_approval_all` | Manage |
| `approve_po_process` (sebelumnya tanpa izin), `reject_po_process` | Add |

Keempat nama izin sudah ada di tabel `permissions` (menurut `backup_sendigs.sql`); tidak ada migrasi.

## Perubahan perilaku
- `detail_planning`, `po_approval`, tiga endpoint proses, dan `approve_po_process` sebelumnya tanpa pengecekan izin.
- ID berkutip 400, data tidak ada 404. `View`/`po_approval` sebelumnya menyambung parameter URL ke SQL.
- Item planning harus milik SO yang dikirim; `action` hanya `approve`/`reject`; angka harus numerik.
- Approve/reject PO untuk nomor yang tidak ada kini gagal (dulu dilaporkan sukses).
- Transaksi terperiksa; event sukses setelah commit; metadata hanya id dan jumlah item.
- Model daftar: `LIMIT` di-cast, keluaran di-escape.

## Pengujian
- `Batch12_audit_test.php`: RED (0 event pada controller lama), lalu GREEN 107 skenario di PHP 8.5.12. Lint dan diff-check bersih.
- DB, auth, template fixture. PHP 7.4.33, SQL asli, form, dan browser tidak diuji.

## Temuan lama (tidak diubah)
- `app_by`, `app_date`, `updated_by`, `updated_date` tersimpan NULL: `$this->id_user`/`$this->datetime` tidak pernah diisi.
- Approve/reject PO tidak memeriksa status saat ini; PO yang sudah disetujui bisa di-reject kembali ke status 1.
- `approval_planning`, `detail_planning`, `View`, dan dua proses PR tidak ditautkan dari daftar `approval_po`; alur serupa ada di `app_pr_material`.
- View `approval_non_po/views/approval_po.php` juga mengirim ke `approval_po/approve_po_process`; pemanggil view itu tidak ditemukan.
