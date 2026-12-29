# Verifikasi UI Jalur PO sampai jurnal (29 Desember 2026)

Dilakukan di browser pada aplikasi lokal (`localhost`, database XAMPP), dibandingkan dengan mockup `specs/docs/po/index.html` dan `request-payment.html`. Akun: Admin.

## Ringkasan

- E1–E5 selesai dari Create PO sampai posting ke accounting. Nilai sama dengan `prosedur-po.xlsx` bagian E.
- Saldo Uang Muka, Hutang Belum Ditagih, dan Hutang Usaha = 0 untuk semua PO yang selesai.
- 23 jurnal PO dan 5 jurnal Payment terposting ke buku STM, Vuca, dan Sustain; semua seimbang, tidak ada yang ganda.
- Database lokal dikembalikan ke kondisi sebelum uji.

## Hasil skenario

| Skenario | PO uji | Buku | Tagihan (Rp) | Transfer (Rp) | Hasil |
|---|---|---|---|---|---|
| E1 Progress 100%, PPh 23 | PO-004 | STM | 11.100.000 | 10.900.000 | Lulus |
| E2 DP 100%, non-PKP | PO-006 | Sustain | 2.500.000 | 2.500.000 | Lulus, Unbill 0, tanpa RI Umum |
| E3 DP 20%, proporsional | PO-007 | Vuca | 2.220.000 + 4.440.000 + 4.440.000 | 11.100.000 | Lulus |
| E4 DP 20%, full | PO-008 | STM | 2.220.000 + 3.330.000 + 5.550.000 | 11.100.000 | Lulus |
| E5 DP 10% + 20%, PPh 23 | PO-009 | Sustain | 2.220.000 + 4.440.000 + 15.540.000 | 21.920.000 | Lulus |
| 2 PO dalam 1 Incoming | PO-010, PO-011 | STM | 6.660.000 | 6.660.000 | Lulus, jurnal per PO |
| PR Stok + ongkos kirim | PO-014 | STM | 22.200 | 22.200 | Lulus, stok dan costbook tercatat |
| PR Stok, departemen COM005 | PO-013 | - | - | - | Incoming tersimpan, posting diblokir (lihat Keputusan 1) |

## Hasil per case (`test-case-po.md`)

| Case | Hasil | Catatan |
|---|---|---|
| 1, 2 Create PO | Lulus | Semua penolakan diuji. Supplier baru diketik manual tidak ada lagi (PO-R-49) |
| 3 Approval | Lulus | Reject tanpa alasan sebelumnya diterima, sudah diperbaiki |
| 4, 5, 6, 6b, 7, 8 | Lulus | Termasuk Incoming sebelum RI DP, melebihi sisa, tagih dua kali |
| 6c | Tertutup oleh 6b | Data contoh khusus mockup |
| 6d Jurnal All | Lulus | No. jurnal memakai format accounting (`101-AJV…`), bukan `JV-TRS…` |
| 9 PPh | Lulus | PPN terkunci |
| 10 Daftar PO | Lulus, beda 1 | PO Closed pindah ke menu Closed PO, di mockup tetap tampil dengan badge |
| 11 Print dan Email | Sebagian | PDF dan validasi email lulus. Kirim sungguhan tidak diuji (SMTP belum disetel) |
| 12 Potong DP | Lulus | Lewat E3 dan E4 |
| 16 Ongkos kirim | Lulus | |
| 20 Close PO | Lulus | Ditolak dengan sisa DP 1.500.000; PO tanpa sisa DP bisa ditutup |

Request bersamaan: 3 request Incoming menghasilkan 1 dokumen, 3 request RI menghasilkan 1 dokumen. Klik ganda Simpan PO, RI DP, Payment, dan Posting juga hanya menghasilkan satu.

## Bug yang diperbaiki

| Bug | Akibat | File |
|---|---|---|
| Status bayar dibaca dari `tr_expense.status` | RI yang sudah dibayar tetap "Belum Lunas", Incoming menampilkan "DP belum dibayar" | `Po_post.php`, `Po_invoice.php`, `Incoming_po.php` |
| Nomor TRS tidak melihat `warehouse_adjustment` | Nomor Incoming PO bisa sama dengan incoming lama | `Incoming_po.php` |
| Reject tanpa alasan diterima | Melanggar FR-PO-10 | `Approval_po.php` |

## Selisih tampilan yang diperbaiki

- **Edit PO** memakai form yang sama dengan Create (`po_create.php`); `po_edit.php` dihapus. Diskon PO lama dipertahankan.
- **View / Approval:** Jenis, Diterima, RI dan Payment per termin, RI Umum, riwayat email; tanpa Local/Import dan Term.
- **Receive Invoice DP / Umum:** kartu ringkasan, filter supplier dan status, DP ke-n, form 3 bagian, pratinjau jurnal, tombol Lihat, No. Payment.
- **Incoming:** cari PO, status DP, kunci PO ber-DP, ringkasan dan pratinjau jurnal per PO, total Incoming.
- **Request Payment:** kategori, kartu, dan label **PO** (kategori mentah tetap Expense).
- **Jurnal All / Report:** kategori **Payment PO** di tab Pembayaran.
- Daftar PO, Pilih PR, Create PO: judul kolom, departemen pemohon, teks bantuan, format angka, bar total.

## Selisih yang disengaja

- Nomor akun mengikuti keputusan 24 Desember 2026, bukan nomor di mockup.
- PO dipilih lalu klik **Isi penerimaan** di Incoming (mockup membuka langsung), supaya isian tidak hilang saat pilihan berubah.
- View PO berupa halaman, di mockup pop-up.

## Perlu keputusan

1. Departemen COM004 dan COM005 tidak punya buku jurnal. PO tetap bisa dibuat dan diterima, tetapi jurnalnya tidak bisa diposting.
2. Mockup mewajibkan dokumen penerimaan di Incoming; aplikasi tidak.
3. Mockup punya **Tanggal Terima Invoice** (dipakai sebagai tanggal jurnal) dan Notes; aplikasi memakai Tanggal Invoice sebagai tanggal jurnal.
4. Pengambilan PR, rekening, ongkos kirim, dan lampiran pada PO Asset / consultant bisa diisi tetapi tidak tersimpan (terbukti pada PO-016).
5. PO Closed tetap tampil di daftar PO atau hanya di menu Closed PO.

## Tidak diuji

- Akun non-admin (hanya login Admin yang tersedia).
- Approval oleh user kedua sungguhan: pembuat PO uji diganti ke ID fiktif di database lokal. Penolakan approve oleh pembuat sendiri sudah terbukti.
- PO dari RFQ, PO Asset, pengiriman email.
- Dialog `confirm` bawaan browser di Request Payment dan Payment dijawab otomatis di tab uji.

## Tes otomatis

118 tes di 10 modul: 107 lulus, 11 gagal. Kesebelasnya juga gagal di kode yang sudah di-commit (butuh MySQL terpisah, atau kegagalan lama).

## Bukti

`C:\Users\Febry\db_backups\uji_po_20261229\`: backup sebelum uji, dan `sesudah_uji\` berisi database lengkap dengan data uji. Screenshot hanya dilihat selama sesi, tidak disimpan sebagai file.

## Tambahan 29 Desember 2026: Payment List

RI yang sudah dibayar ternyata tampil di tab PR dan Non PR sekaligus; terlewat pada verifikasi di atas. Sudah diperbaiki: RI dipilih dari **Pembayaran PR** dan hanya tampil di tab PR. Ini berbeda dari mockup dan `test-case-po.md`, yang masih menulis "Pembayaran Non PR".
