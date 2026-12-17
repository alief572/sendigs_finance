# Audit Trail Fase 9 batch 4 — `pr_asset` (17 Desember 2026)

## Cakupan (10 dari 40)
`index`, `data_side`, `modal_view`, `add`, `edit`, `view`, `edited`, `move_asset`, `delete_asset`, `list_center`.

## Implementasi
- Wrapper `audited`: satu event; gagal bila JSON `status` bukan 1, data tidak ditemukan, atau exception. Exit/fatal tercatat `interrupted`.
- Metadata: nomor/id asset dan aksi; tanpa nama asset, nama user, atau nominal.
- `add`, `edited`, `move_asset`, `delete_asset`: `trans_begin` dan hasil commit diperiksa.

## Pengujian
- `Batch4_audit_test.php`: RED pada kode HEAD (0 event), lalu GREEN 216. Regresi `non_rutin`, `app_pr_stock`, `request_pr_stok`, `audit_trail` PASS kecuali `Integration_test.php` (butuh DB lokal disposable).
- Database, browser, PHP 7.4.33 tidak diuji.

## Perbaikan keamanan (disetujui user)
- Izin: `index`, `data_side`, `modal_view` perlu `Assets.View`; `list_center` salah satu `Assets.View/Add/Manage`; `add` `Assets.Add` (form juga `Assets.Manage`); `edited`, `move_asset` `Assets.Manage`; `delete_asset` `Assets.Delete`; `edit`, `view` salah satu `PR_Asset.View` atau View approval Head/Cost Control/Management.
- SQL injection ditutup di `data_side` (model), `modal_view`, `list_center`, dan `add` (`branch`, `category`, `category_pajak` divalidasi).
- Tes: RED lalu GREEN; `Batch4_audit_test.php` 380, `Query_injection_test.php` 27.

## Sebelum deploy
Pastikan pemegang hak: user register asset memegang `Assets.*`; pembuat dan approver PR Asset memegang salah satu izin view di atas. Data izin di database belum diperiksa.

## Terbuka (bug lama, tidak diubah)
- `index`, `modal_view`, dan form `add` memuat view `Asset/*` yang tidak ada; simpan `add` memakai group DB `instalasi` yang tidak dikonfigurasi di development.
- `add` menulis ke dua database tanpa transaksi bersama; `list_center` tidak meng-escape nama cost center.
- Endpoint batch 5-7 belum diperiksa izin dan injeksinya.
