# Penutupan Audit Trail Fase 16: Budget (23 Desember 2026)

Status: **selesai** secara lokal (fixture), belum di-commit. `budget_rutin` 10, `budget_periodik` 7, `budget_coa` 24 (41/41), ditambah `approval_perubahan_budget` 5. Controller lama `budget_coa/budget` (7) dimatikan.

Tes (PHP 8.5.12, RED pada kode HEAD lalu GREEN): rutin+periodik+approval 545, budget_coa 698. Tes lama `Budget_logic` dan `Model_bg` (40) lulus. `Controller_test.php` (80) gagal di baris 281 sebelum maupun sesudah perubahan karena regex view mengharapkan LF sedangkan file CRLF; lulus penuh pada salinan sementara yang dinormalkan.

## Perubahan perilaku
- `budget_rutin` dan `budget_coa` kini berizin. Approve, revisi, simpan, dan hitung ulang budget butuh `Budget.Manage`; hapus `Budget.Delete`.
- Hitung ulang, approve, revisi, dan hapus wajib POST (halaman sudah POST).
- `budget_coa/save_data`: tiap baris memakai nilainya sendiri (dulu baris kedua dan seterusnya salah).
- `budget_rutin/save_data` menolak kiriman tanpa daftar barang, supaya rincian tidak terhapus semua.
- `proses_budget_umum` dibatalkan seluruhnya bila acuan VARIABLE tidak ditemukan.

## Sebelum deploy
- Cek pemegang `Budget.*`, `Budget_Rutin.*`, `Pembayaran_Periodik.*`, `Approval_Perubahan_Budget.*`.
- Uji di dev: simpan budget tahunan lebih dari satu baris, budget umum dan kategori, approve/revisi, hitung ulang umum dan periodik, budget stock, ajukan dan putuskan perubahan periodik.
- Periksa `ms_budget` yang pernah disimpan lewat form tahunan lebih dari satu baris; kolom info, definisi, dan finance pada baris kedua dan seterusnya mungkin salah.

## Terbuka
- `proses_budget_periodik` tipe bulan menulis `total = nilai x 12`, bukan menambahkan; bila beberapa item berbagi satu COA, total hanya mencerminkan item terakhir. Tidak diubah karena mengubah angka budget.
- `print_budget_umum` dan `print_budget_category` memakai `mpdf` yang tidak dimuat.
- Halaman daftar budget belum semuanya meng-escape teks dari database.

Berikutnya: Fase 17 (jurnal) hanya bila diminta.
