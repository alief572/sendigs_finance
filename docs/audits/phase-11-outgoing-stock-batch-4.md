# Audit Trail Fase 11 batch 4 — outgoing_stok_atk penulis stok (18 Desember 2026)

4 endpoint: `request` (form dan simpan), `request_to_subgudang`, `add` (form dan simpan), `kurang_stock`. Fase 11: 29/29.

## Perubahan
- Satu event per request lewat recorder opt-in; sukses hanya setelah commit. Penolakan izin, input tidak sah, tidak ditemukan, stok kurang, kegagalan tulis, dan exception tercatat dengan alasan. Metadata hanya kode transaksi atau id numerik, jenis aksi, dan jumlah baris; tanpa qty, berat, PIC, atau keterangan.
- **Izin (sebelumnya tanpa pengecekan sama sekali pada keempatnya):** `request`, `request_to_subgudang`, `add` wajib `Outgoing_Stok_ATK.Add`; `kurang_stock` wajib `Outgoing_Stok_ATK.Manage`. View saja tidak cukup.
- **`request` (simpan):**
  - **SQL injection tersimpan ditutup.** `id` barang dari form disimpan ke detail lalu dibaca kembali dan disisipkan mentah ke tiga kueri (costbook dan total stok). Kini id divalidasi angka, barang harus ada dan aktif, dan seluruh kueri memakai binding.
  - Validasi baru: department harus ada di HRIS, tanggal sah, qty angka positif (maks. 4 desimal, baris qty kosong dilewati seperti sebelumnya), minimal satu baris terisi (sebelumnya request tanpa baris membalas "berhasil" tanpa menyimpan apa pun), panjang PIC dan keterangan dibatasi.
  - Stok kurang ditolak sebelum menulis apa pun; sebelumnya seluruh tabel ditulis lalu di-rollback.
  - Kegagalan insert tidak lagi mencetak `print_r` isi error database lalu `exit` di tengah transaksi (membocorkan struktur DB dan membiarkan transaksi menggantung); kini rollback, `status 0`, dan dicatat gagal.
  - Header, detail, costbook, price book, dan `move_warehouse_stok` satu transaksi seperti sebelumnya; kini hasil commit diperiksa dan nomor `TRM` diambil di dalam transaksi. Kegagalan insert price book kini terdeteksi (sebelumnya diabaikan).
- **`add`:** `id` baris detail harus milik SPK yang dimaksud (sebelumnya dipercaya dari form); kode material divalidasi; berat angka positif; SPK harus ada; transaksi memakai `trans_begin` dan hasil commit diperiksa (sebelumnya `trans_start/complete` lalu `trans_commit` tanpa pemeriksaan).
- **`request_to_subgudang`:** `id` divalidasi, SPK harus ada (404, sebelumnya error `Undefined array key`), kegagalan update dibalas 500. Respons sukses `{id, kode_det}` tidak berubah.
- **`kurang_stock`:** kode divalidasi, hanya transaksi kategori `outgoing stok`, baris stok dan barang harus ada (sebelumnya `Attempt to read property on null`), `print_r` dan `exit` dibuang, hasil commit diperiksa. Gudang tujuan kosong tidak lagi memicu error PHP; `kd_gudang_ke` menjadi `NULL`. **Respons tetap angka mentah `1`/`0`** (kontrak klien: `result == 1`).
- Tanpa migrasi; nama izin sudah ada.

## Pengujian (PHP 8.5.12)
- `outgoing_stok_atk/tests/Batch4_audit_test.php`: RED terhadap kode HEAD (0 event pada `request`), GREEN 441 pemeriksaan: izin per endpoint (tanpa izin, tiap izin yang cukup, View/Manage saja tidak cukup untuk `request`, View/Add saja tidak cukup untuk `kurang_stock`), writer audit gagal/exception tanpa mengubah hasil simpan, exception per endpoint dan di tengah transaksi (rollback, tanpa commit/riwayat), urutan `begin → insert → insert_batch → costbook ×2 → price book → pindah stok (transaksi masih terbuka) → commit → riwayat → audit`, kegagalan tiap titik tulis, stok kurang, 17 input `request` dan 11 input `add` tidak sah termasuk injeksi `id` barang, id baris milik SPK lain, binding SQL, metadata tanpa nominal, kontrak respons `1`/`0` dan `{id, kode_det}`.
- Tes ini langsung menemukan bahwa controller belum punya helper `auditId()` yang dipakai pada sukses `request`; ditambahkan sebelum tes dinyatakan hijau.
- Seluruh suite Fase 11 dan modul PASS (lihat laporan penutupan).
- Tidak dijalankan: DB asli, browser, `move_warehouse_stok` asli (dimock; kontrak urutan dan keadaan transaksi diuji, isi helper tidak diubah).

## Terbuka
- **`kurang_stock` tidak idempoten.** Tidak ada penanda bahwa stok sudah dikurangi; memanggilnya dua kali mengurangi dua kali. Tidak ada tombol di UI (daftar hanya membuat tombol `detail`), jadi hanya terjangkau lewat POST langsung; kini dibatasi `Manage`. Keputusan perlu dari pemilik proses: hapus endpoint, atau tambahkan penanda/riwayat pencegah duplikat.
- **Stok negatif tidak dicegah** pada `kurang_stock` (tanpa pengecekan saldo). `request` memeriksa saldo gudang 1, tetapi pemeriksaan di luar transaksi dan tanpa kunci baris sehingga dua request bersamaan bisa sama-sama lolos.
- **Gudang tidak konsisten (perilaku lama):** `request` memeriksa dan memotong stok gudang 1 lewat `move_warehouse_stok`, tetapi mencatat costbook dari gudang 21; `kurang_stock` memotong gudang 21 tetapi riwayatnya memakai `id_gudang_dari` header (1).
- **Gudang tujuan kosong:** `request` mengirim `id_gudang_ke = ''` (bukan `null`) ke `move_warehouse_stok`, sehingga cabang "penambahan gudang" tetap berjalan dan membuat atau menambah baris `warehouse_stock` dengan `id_gudang` kosong. Belum diverifikasi di database; perlu dicek apakah ada baris hantu.
- Nomor `TRM` dan id costbook memakai `MAX()+1` tanpa kunci.
- `print_spk`, `request_to_subgudang`, dan `add` memakai tabel `so_internal*` milik alur mixing; sepertinya sisa salinan modul dan tidak terhubung ke UI. Tidak dihapus.

## Sebelum deploy
Cek pemegang `Outgoing_Stok_ATK.Add` (kini wajib untuk form dan simpan request) dan `Outgoing_Stok_ATK.Manage` (wajib untuk `kurang_stock` dan simpan edit request).
