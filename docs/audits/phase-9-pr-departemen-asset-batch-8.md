# Audit Trail Fase 9 batch 8 — `asset_planning` budget rutin dan index asset (18 Desember 2026)

## Cakupan (10 dari 17)
`index_rutin`, `server_side_rutin`, `detail_rutin`, `add_rutin`, `get_add`, `get_spec`, `kompilasi`, `excel_kompilasi`, `delete`, `index_asset`.

## Implementasi
- Wrapper `audited` (pola `pr_asset`); model `Budget_rutin_model` melaporkan alasan dan id ke controller. Satu event per request; tanpa nama atau nominal.
- `add_rutin` dan `delete`: `trans_begin` dan hasil commit diperiksa; sukses hanya setelah tersimpan. Pemeriksaan menu lama (`getAcccesmenu`) dipindah ke controller supaya penolakannya tercatat sebelum redirect.

## Perubahan perilaku (izin dan keamanan)
- Sebelumnya hanya pemeriksaan menu lama pada sebagian endpoint; `server_side_rutin`, `get_add`, `get_spec`, `excel_kompilasi`, `delete`, dan simpan `add_rutin` tidak memeriksa izin; `index_asset` tidak memeriksa izin.
- Kini: `Budget_Rutin.View` (daftar, detail, kompilasi, unduhan), `Budget_Rutin.Add` (baru), `Budget_Rutin.Manage` (ubah), `Budget_Rutin.Delete` (hapus); `get_add` dan `get_spec` salah satu View/Add/Manage; `index_asset` perlu `Rencana_Pembelian_Asset.View`, atau `Approval_Pembelian_Asset.View` bila lewat rute `approve`.
- SQL injection ditutup di `detail_rutin`, form `add_rutin`, `get_spec`, kompilasi (kategori divalidasi), dan tabel `server_side_rutin`. `get_add` menolak segmen tidak sah (sebelumnya masuk ke HTML). `add_rutin` memvalidasi bentuk input; `get_spec` untuk data tidak ada membalas gagal (sebelumnya error).

## Pengujian
- `Batch8_audit_test.php`: RED (0 event), lalu GREEN 412. Suite `pr_asset` tetap PASS. PHPExcel memakai kelas tiruan, jadi isi berkas tidak diverifikasi.
- Database, browser, PHP 7.4.33 tidak diuji.

## Sebelum deploy
Pemegang `Budget_Rutin.*`, `Rencana_Pembelian_Asset.View`, dan `Approval_Pembelian_Asset.View`. Izin di database belum diperiksa.

## Terbuka (bug lama, tidak diubah)
- Bagian budget rutin di modul ini tidak terhubung ke menu mana pun dan memuat view `Budget_rutin/*` yang tidak ada di repo; modul `budget_rutin` terpisah sudah menggantikannya. Pertimbangkan menghapusnya.
- `excel_kompilasi` masih menyusun SQL dari nilai tabel sendiri (tidak dari input pengguna).
