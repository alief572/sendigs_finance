# Audit PR Stok

Seluruh 24 endpoint publik `Request_pr_stok` mencatat satu aktivitas melalui
`audit_log()` atau jembatan `history()` untuk alur yang sebelumnya menulis
riwayat lama. Modul log selalu `request_pr_stok`; `methode` adalah nama endpoint.

Cakupan: daftar dan tabel AJAX, form pengajuan, reorder, detail, form edit,
revisi, hitung usulan rutin, cetak, tambah/edit/hapus item, refresh detail,
validasi jumlah stok, hitung budget/pengajuan, form penutupan dan tutup PR.
Metadata mencakup nomor dokumen, kategori/item, jumlah, tanggal atau hasil
perhitungan yang relevan; navigasi tabel mencakup pencarian/sorting/pagination
jika dikirim ke endpoint. Request dan session lengkap tidak disalin.

Status sukses operasi tulis dicatat setelah transaksi selesai, termasuk hasil
commit. Riwayat lama tetap memakai pesan sebelumnya. Log audit tidak digandakan
oleh jembatan tersebut. Gagal insert/commit/rollback, pengajuan kosong dan dokumen
detail/cetak tidak ditemukan dicatat gagal. Request yang terhenti di endpoint
(redirect izin, exception, DB abort) memiliki fallback shutdown dengan hasil
`interrupted`, tanpa pesan exception atau SQL mentah. Fallback berlaku setelah
controller berhasil diinisialisasi dan bukan jaminan terhadap proses yang
dimatikan paksa, server crash, atau penulis audit yang tidak tersedia.

Pemeriksaan transaksi `edit_detail()` dibetulkan dari properti menjadi fungsi;
transaksi otomatis tidak lagi di-commit dua kali. Gagal insert mengembalikan
JSON gagal setelah rollback, menggantikan dump error/SQL mentah.

## Verifikasi

Jalankan dengan PHP 7.4+ dan mbstring:

```text
php application/modules/request_pr_stok/tests/Audit_test.php
```

Pengujian menjalankan controller asli dengan layanan bisnis fixture, tanpa
koneksi database aplikasi. Mencakup seluruh endpoint, transaksi/commit/insert
gagal, pengajuan kosong, dokumen tidak ditemukan, riwayat lama, deduplikasi,
allowlist metadata, kegagalan penulis dan fallback shutdown pada subprocess.
Daftar endpoint diuji dengan reflection agar penambahan endpoint memerlukan
pembaruan cakupan pengujian.

Aktivitas murni di browser (mengetik, membatalkan modal, sorting/pagination
tabel yang diproses di browser tanpa request) tidak mengirim event audit.
Endpoint approval yang berada di modul lain belum termasuk cakupan ini.
Tidak ada perubahan otomatis pada permission/validasi bisnis endpoint lama.
