# Audit Trail Fase 9 batch 1 — `non_rutin` (16 Desember 2026)

## Cakupan (10 dari 17)
`index`, empat `server_side_non_rutin_approval_*`, `add`, `add_finance`, `get_add`, `approval_head`, `approval_cost_control`.
Manifest awal mencatat 19; `server_side_non_rutin` dan `search_by_depart` sudah dihapus oleh perbaikan keamanan (`c839c1aa`).

## Implementasi
- Wrapper `audited`: satu event; hasil dari JSON `status` yang dibalas; penolakan izin dicatat sebelum redirect.
- `add`/`add_finance`: aksi dicatat `create`/`update`/`approve` dan nomor pengajuan; tanpa nama barang, nominal, atau rekening.
- `trans_start` diganti `trans_begin` dan hasil commit diperiksa; sukses hanya setelah commit.
- **`get_add` sebelumnya tanpa izin**, kini perlu `PR_Departemen.Add` atau `.Manage`. Tidak ada nama izin baru.

## Pengujian
- `Batch1_audit_test.php`: RED (0 event), lalu GREEN 158; `Security_test.php` 71 PASS. PHP 8.5.12, fixture DB/auth.
- Database, browser, PDF, PHP 7.4.33 tidak diuji.

## Terbuka (bug lama, tidak diubah)
- Konstruktor menjalankan `ALTER TABLE` bila kolom `coa` belum ada.
- Nomor `PLN`/`PRN` dibuat dari `MAX` tanpa lock.
