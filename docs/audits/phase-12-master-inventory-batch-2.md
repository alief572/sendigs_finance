# Audit Trail Fase 12 batch 2 — `accessories_category`, `unit`, `unit_packing` (19 Desember 2026)

Cakupan: 11 endpoint. `accessories_category` (`index`, `add`, `delete`), `unit` dan `unit_packing` (masing-masing `index`, `add` form/simpan, `hapus`, `get_detail`). `unit` dan `unit_packing` adalah salinan yang berbeda hanya pada kategori `ms_satuan` (`unit` / `packing`) dan awalan izin, sehingga memakai satu rancangan dan satu tes. Tidak ada modul lain yang memanggil endpoint ini (grep).

## Temuan sebelum perubahan
- `accessories_category`: `add` memeriksa izin berdasarkan id di URL, padahal modal di halaman daftar mengirim id lewat body POST. Akibatnya penyimpan edit hanya butuh `Add`, dan pemegang `Manage` saja tidak bisa mengedit dari modal.
- `unit` / `unit_packing`: hanya `index` yang berizin. `add` (form dan simpan), `hapus`, dan `get_detail` terbuka untuk siapa saja yang login.
- `add`/`hapus` tidak memvalidasi input, tidak memeriksa baris ada, dan `where id` tidak dibatasi kategori: endpoint `unit` bisa mengedit atau menghapus baris `packing` dan sebaliknya, termasuk baris yang sudah dihapus. `get_detail` menampilkan baris kategori mana pun.
- Semua tulisan memakai `trans_start/trans_complete` dan mencatat riwayat tanpa memeriksa hasil commit.

## Perubahan
- Setiap endpoint dibungkus `audited()` (satu event per request). Metadata hanya id angka dan aksi; nama kategori/satuan tidak dicatat. Penolakan izin, validasi, `not_found`, `write_failed`, `commit_failed`, dan exception tercatat sebagai gagal.
- Izin: View untuk `index` dan `get_detail`; Add untuk form/simpan baru; Manage untuk form/simpan edit (ditentukan dari id di body POST); Delete untuk hapus.
- Validasi: id angka; kategori `nm_category` wajib dan maks 100 karakter, deskripsi maks 5000; satuan `code` dan `nama` wajib dan maks 20 karakter (sesuai `varchar(20)`). Baris edit/hapus/detail harus aktif; untuk satuan harus berkategori sesuai modul. Form dengan id tidak ada memberi 404, id tidak sah 400.
- Tulis: `trans_begin`, sukses hanya setelah `trans_commit` true dan `trans_status` baik; selain itu rollback, `status:0`, tanpa riwayat. Update satuan dibatasi `id` dan `category`.
- Kontrak klien tidak berubah: JSON `{pesan,status}` dengan teks yang sama, respons `get_detail` `{status,id,code,nama}`.
- `unit`: pengguna tercatat memakai `auth->user_id()` (sebelumnya `session['id_user']`; nilainya sama).

## Pengujian (PHP 8.5.12)
- `accessories_category/tests/Batch2_audit_test.php`: 336 pemeriksaan. `unit/tests/Batch2_audit_test.php`: 792 pemeriksaan (kedua controller dalam satu tes). RED: 0 event pada kode HEAD. GREEN: lulus.
- Cakupan: matriks izin per endpoint (tanpa izin, tiap izin cukup, izin yang salah), `Add` saja tidak bisa mengedit lewat POST dan `Manage` saja tidak bisa menambah, kegagalan dan exception penulis audit, exception bisnis, urutan transaksi, kegagalan insert/commit/status, input tidak sah, id tidak ada, pembatasan kategori pada `where`.
- Fase 12 ditutup: Batch 1 `accessories` (611) tetap lulus bersama kedua tes di atas. `php -l` dan `git diff --check` bersih.
- Tidak diuji: DB nyata dan browser.

## Risiko dan TODO
- Sebelum deploy: cek pemegang `Category_Stok.Add/Manage/Delete`, `Master_Unit.*`, `Master_Unit_Packing.*`. Pengguna yang hanya memegang `Add` tidak lagi bisa mengedit; pengguna tanpa izin ditolak di endpoint yang tadinya terbuka.
- Penghapusan kategori, satuan, dan satuan packing tetap soft delete tanpa memeriksa pemakaian oleh `accessories`/`ms_material`. Keputusan bisnis (tolak atau izinkan) belum ada; perilaku lama dipertahankan.
- Kode satuan tidak dicek unik.
- `Unit::__construct` masih memuat `Material/material_model` yang tidak dipakai; dibiarkan agar tidak mengubah perilaku.
