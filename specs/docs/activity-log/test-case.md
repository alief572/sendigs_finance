# Test case: Activity Log

Dijalankan di mockup [`index.html`](index.html).

- Klik **Reset data** dulu, lalu jalankan **berurutan**.
- Ganti peran lewat **Login sebagai**: Administrator, Manajemen, atau Staf Finance.
- Hari ini di mockup: **25-12-2026**. Semua data hanya contoh.
- Versi otomatis: [`smoke-test.js`](smoke-test.js) (39 cek).
- TC-xx bisa diuji di mockup maupun di sistem (angka mengikuti data mockup). TI-xx hanya bisa diuji di sistem.

## Kasus fungsional

| ID | Langkah | Hasil yang diharapkan |
|---|---|---|
| TC-01 | Buka **Settings › Activity Log**. Klik halaman 2. | 13 aktivitas, 10 per halaman, terbaru di atas (24-12-2026 10:00). Login, aksi gagal, dan log lama tidak tampil. Halaman 2 berisi 3 baris. |
| TC-02 | Centang bergantian lalu lepas lagi: Login / logout, Aksi gagal, Log lama. | Jumlah menjadi 16, 15, 16. Aksi gagal bertanda **Gagal**. |
| TC-03 | Modul Expense; tambah Aksi Edit; Reset filter. Pengguna direktur; Reset. Tanggal 23-12-2026 sampai 23-12-2026; Reset. Ketik `0441` tanpa Enter, lalu Enter. Cari `tidakada`. | Berurutan: 6, 1, 3, 5. Tanpa Enter tidak menyaring; setelah Enter 4. Pencarian kosong menampilkan "Tidak ada aktivitas yang cocok". Reset mengembalikan 13. |
| TC-04 | Modul Expense, Aksi Edit, gear → **Detail**. Buka Info teknis. | Daftar menampilkan 2 perubahan dan "+2 perubahan lain". Detail menampilkan 4 perubahan: Jumlah 2,500,000 → 2,750,000, No. Rekening, Keperluan, dan Item 2 Harga 500,000 → 750,000. Info teknis berisi status Sukses, endpoint, IP, dan SQL. |
| TC-05 | Di Detail yang sama, lihat No. Rekening. | Hanya 4 digit terakhir (`******8890`). Nomor utuh tidak ada. |
| TC-06 | Menu **Expense**, gear ER-2026-00071 → **Lihat Riwayat**. Centang Aksi gagal. Klik **Tampilkan semua**. | Banner riwayat tampil, tanggal kosong, 6 aktivitas termasuk PGJ-0091 dan BK--1226-0009. Dengan aksi gagal menjadi 7. Tampilkan semua kembali ke 13. |
| TC-07 | Expense, gear ER-2026-00072 → **Edit**. Nama Rekening = `Budi H.`, Jumlah = 650000, Simpan. | Tercatat Edit dengan 2 perubahan saja: Nama Rekening dan Jumlah 600,000 → 650,000. |
| TC-08 | Edit lagi dan Simpan tanpa mengubah apa pun. Edit lagi, No. Rekening = `8880001234`, Simpan. | Yang pertama tidak menambah catatan. Yang kedua tercatat dengan tanda **(diubah)**, walau 4 digit akhirnya sama. |
| TC-09 | Gear ER-2026-00072 → **Setujui**. Invoicing, gear → **Cetak**. Buka Activity Log. | Setujui dan Cetak tercatat. Jumlah menjadi 17. Membuka halaman tidak menambah catatan. |
| TC-10 | Modul Invoicing → **Export CSV**. | Isi file 4 aktivitas sesuai filter. Export tercatat. |
| TC-11 | Reset filter, centang Log lama, modul `jurnal_all`, buka Detail. | Tertulis bahwa log lama tidak menyimpan nilai sebelum dan sesudah. |
| TC-12 | Login Manajemen, lalu Staf Finance. Buka Expense sebagai Staf. | Manajemen melihat Activity Log. Staf tidak melihat menu dan ditolak. Gear Staf tidak punya Lihat Riwayat. |

## Kasus khusus implementasi

| ID | Kasus | Hasil yang diharapkan |
|---|---|---|
| TI-01 | Buka `activity_log`, data, detail, dan export langsung lewat URL tanpa permission. | Semua ditolak di server (403). |
| TI-02 | Simpan gagal di tengah transaksi (rollback). | Tidak ada catatan sukses. Ada satu catatan gagal. |
| TI-03 | Penulis log tidak bisa menulis. | Transaksi keuangan tetap tersimpan dan log error aplikasi terisi tanpa data sensitif. |
| TI-04 | Dua user mengedit dokumen yang sama bergantian. | Nilai sebelum di catatan kedua sama dengan nilai sesudah di catatan pertama. |
| TI-05 | Ajukan 3 dokumen dalam 1 PGJ. | 1 baris `logs`, 4 baris `log_refs`. Riwayat setiap dokumen memuatnya. |
| TI-06 | Tambah, ubah, dan hapus baris item dalam satu simpan. | Setiap baris tampil terpisah di Detail. |
| TI-07 | Nilai 0 menjadi 0.00, atau hanya `modified_on` yang berubah. | Tidak dianggap perubahan. |
| TI-08 | Periksa isi `logs` setelah mengubah rekening dan password. | Tidak ada rekening utuh dan tidak ada password. |
| TI-09 | Buka halaman dan muat tabel di setiap modul tahap 1. | Jumlah baris `logs` tidak bertambah. |
| TI-10 | Simpan data di modul yang belum masuk tahap 1. | Tetap tercatat seperti sekarang. |
| TI-11 | Migrasi dijalankan dua kali. | Tidak ada kolom, indeks, menu, atau permission ganda. Log lama tidak berubah. |
| TI-12 | Keterangan berisi tag HTML; Export CSV berisi teks berawalan `=`. | HTML tampil sebagai teks. Sel CSV tidak dijalankan sebagai rumus. |

## Hasil uji penutupan Tahap 2 (26 Desember 2026, lokal)

- **TI-01** lulus: tanpa login semua endpoint diarahkan ke login; penolakan 403 tanpa permission diuji otomatis.
- **TI-03** lulus: tabel log dibuat tidak bisa ditulis; tiga penyimpanan master tetap berhasil dan log aplikasi tidak memuat data.
- **TI-08** lulus: tidak ada hash password, kunci 2FA, rekening utuh, email, atau HP user di `logs`.
- **TI-09** lulus: 102 halaman menu cakupan dibuka; halaman yang berhasil dimuat tidak menambah catatan. Halaman yang gagal dimuat karena skema lokal belum dimigrasi tercatat `Gagal`.
- **TI-11** lulus di database buangan (`Mysql_test`).
- **Alur pembelian**: PR Departemen sampai Request Payment tercatat dan tersambung. Pembayaran uji ditolak validasi jurnal (data lokal) dan tercatat `Bayar` gagal; posting Jurnal All tidak diulang di tahap ini.


## Regresi

- Tes audit yang ada di `application/modules/*/tests/*audit_test.php` untuk modul tahap 1, dengan harapan baru untuk aktivitas baca (FR-07).
- Respons dan alur simpan modul tahap 1 tidak berubah.
