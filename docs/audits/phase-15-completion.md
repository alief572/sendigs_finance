# Penutupan Audit Trail Fase 15: Settings dan keuangan (23 Desember 2026)

Status: **selesai** secara lokal (fixture), belum di-commit. 34 endpoint manifest: 32 tercatat, 2 dihapus (`users/setting/getArray`, `default_select`). Ditambah 4 endpoint 2FA.

Tes (PHP 8.5.12, RED pada kode HEAD lalu GREEN): users 372, menus+permissions 441, coa_expense+master_bank 408. Tes lama users (izin PHP 20, JS 31), master_bank (3), dan audit_trail (Auth, Menu, Controller, Legacy, Logger, Recorder, Query) lulus. `Integration_test.php` tidak dijalankan (butuh DB). Tes lama `Permission_menu_test`, `Bank_coa_test`, `Search_test` hanya ditambah stub fungsi global.

## Celah yang ditutup
- `users/setting/update_user_permission` dimatikan (404, percobaan dicatat) dan method modelnya dihapus. Sebelumnya user login mana pun bisa menimpa izin semua user dengan izin user 7.
- `menus/save_data_Menus` memeriksa izin sebelum menulis permission.
- `coa_expense` dan `master_bank` kini berizin.
- 2FA: `reset_2fa`/`setup_2fa` butuh penanda sekali pakai (5 menit) dari konfirmasi password; konfirmasi hanya menerima password user yang login.
- Hapus user tidak lagi error `count()` di PHP 8.

## Perubahan perilaku
- Hapus menu, permission, dan COA wajib POST (halaman sudah POST).
- Hapus menu tidak menghapus permission bila ada menu lain berjudul sama.
- Setup 2FA yang dibuka langsung diarahkan ke konfirmasi password.

## Sebelum deploy
- Cek pemegang `Users.*`, `Menus.*`, `Permissions.*`, `Master_Bank.*`, `Coa_expense.*`. `Coa_expense` sebelumnya tidak memeriksa izin sama sekali.
- Uji di dev: tambah/ubah user, atur izin, hapus user, simpan menu, COA expense, bank, serta setup dan reset 2FA.
- Periksa data `user_permissions` apakah endpoint penyalin izin pernah dipanggil (izin banyak user identik dengan user 7).

## Terbuka
- Pemegang `Users.Manage` bisa memberi izin apa pun, termasuk ke dirinya (kecuali user ID 1). Perlu keputusan bisnis.
- Reset 2FA masih cukup dengan password, juga saat 2FA belum diverifikasi; tidak ada batas percobaan.
- `menus`/`permissions` `print_request` dan `downloadExcel` memakai model yang tidak ada.
- Penomoran `id_permission` dari `SHOW TABLE STATUS` dapat basi di MySQL 8; bila bentrok, simpan menu gagal dan di-rollback.

Berikutnya: Fase 16 (budget) hanya bila diminta.
