# Audit Trail Fase 12 batch 1 — `accessories` (19 Desember 2026)

Cakupan: 6 endpoint modul `accessories` (Master Barang Stok): `index`, `data_side_accessories`, `add` (form dan simpan), `detail`, `hapus`, `download_excel`. Tidak ada pemakai lain controller atau model ini di modul lain (diperiksa dengan grep), jadi tidak ada regresi lintas modul yang perlu diuji.

## Temuan sebelum perubahan
- Hanya `index` yang memeriksa izin. `add`, `hapus`, `detail`, `data_side_accessories`, dan `download_excel` dapat dipanggil siapa saja yang login.
- Model daftar menyisipkan `id_category`, urutan kolom, arah urut, `start`, dan `length` mentah ke SQL (injeksi).
- `trade_name`, `brand`, `spec`, dan `nm_category` dicetak ke HTML tanpa escape.
- `add`/`hapus` memakai `trans_start/trans_complete`, tanpa validasi input, tanpa cek keberadaan baris, dan tetap mencatat riwayat bila id tidak ada.
- `min_order` dari autoNumeric ("1,200") disimpan mentah; kolom `decimal(20,2)` memotongnya menjadi 1. `konversi` sudah dibersihkan.

## Perubahan
- Controller: setiap endpoint dibungkus `audited()` (satu event per request; gagal bila exception, alasan penolakan, atau status 0). Metadata hanya id angka, aksi (`insert`/`update`/`delete`), dan alasan; nama barang, kode, dan nominal tidak dicatat.
- Izin: `index`, `data_side_accessories`, `detail`, `download_excel`, dan form mode lihat = `Master_Indirect.View`; simpan/form baru = `Add`; simpan/form edit = `Manage`; `hapus` = `Delete`. Izin ditolak dicatat (`permission_denied`) sebelum `auth->restrict`.
- Validasi `add`: id angka, kategori angka dan ada, nama wajib, panjang teks sesuai kolom (100/255), satuan angka atau kosong, `konversi` dan `min_order` numerik (koma ribuan dibuang), `status` 0/1, baris edit harus ada. Gagal validasi mengembalikan `{pesan,status:0}` dan alasan `invalid_input`/`category_not_found`/`not_found`.
- Tulis: `trans_begin`, sukses hanya setelah `trans_commit` true dan `trans_status` baik; selain itu rollback, `status:0`, tanpa `history`. Exception: rollback lalu dilempar ulang.
- `hapus`: id harus angka dan barang aktif ada; soft delete memakai `$this->id_user`.
- Model: filter kategori dan 8 kondisi LIKE memakai binding; kolom urut dari daftar putih (kolom di luar daftar, mis. kolom 8/9 di tabel, memakai urutan bawaan, bukan error), arah `ASC/DESC`, `LIMIT` integer; total difilter memakai satu query. Keluaran HTML di-escape.
- Kontrak klien tidak berubah: JSON `{pesan,status}`, parameter DataTables, nama field form.

## Pengujian (PHP 8.5.12)
- `application/modules/accessories/tests/Batch1_audit_test.php`: 611 pemeriksaan. RED: 0 event pada kode HEAD. GREEN: lulus.
- Cakupan: matriks izin tiap endpoint (tanpa izin, tiap izin cukup, izin yang salah), kegagalan dan exception penulis audit, exception bisnis, urutan transaksi (insert/update/hapus), kegagalan insert/commit/status, 21 input tidak sah di `add`, 5 di `hapus`, 11 di `data_side`, binding SQL, escape HTML, id form/detail tidak sah atau tidak ada.
- `php -l` controller, model, tes; `git diff --check`.
- Tidak diuji: DB nyata, browser, isi berkas Excel (PHPExcel dimock).

## Risiko dan TODO
- Sebelum deploy: cek pemegang `Master_Indirect.Add`, `.Manage`, `.Delete`; pengguna tanpa izin itu kini ditolak di endpoint yang tadinya terbuka.
- `hapus` tetap soft delete tanpa memeriksa pemakaian barang di stok, PR, atau costbook. Keputusan bisnis (tolak atau izinkan) belum diberikan; perilaku lama dipertahankan.
- Kode barang (`id_stock`) tidak dicek unik; tidak ada indeks unik di tabel. Dibiarkan karena di luar cakupan.
- `download_excel` menulis teks bebas ke sel; nilai berawalan `=` diperlakukan PHPExcel sebagai rumus (sudah ada sebelumnya).
- Edit hanya menerima kategori yang aktif; barang yang kategorinya sudah dihapus harus dipindah kategori saat disimpan.
