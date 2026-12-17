# Validasi jurnal pembayaran

`save_payment()` tetap memvalidasi pilihan satu tipe/kelompok consultant. Setelah seluruh `$arr_jurnal` dibentuk, sebelum insert `tr_jurnal`, `Payment_journal_validator` memeriksa setiap pasangan native `no_transaksi`/`jenis_transaksi`: debit positif harus sama dengan kredit, menggunakan integer cents dengan overflow guard. Nominal negatif/tidak valid, jurnal kosong dan COA kosong pada baris bernominal ditolak; baris pajak nol diperbolehkan. Validator tidak membuat baris penyeimbang.

Kegagalan mengembalikan JSON existing `status: 0`/`pesan`, rollback, dan satu audit alasan `invalid_journal`. Sukses tetap dicatat hanya sesudah commit. Writer/counter accounting, biaya admin, format voucher dan schema tidak diubah. Upload file terjadi sebelum guard sesuai alur existing; rollback database tidak menjamin penghapusan file upload di filesystem.

Tes: `tests/Journal_validator_test.php`, `tests/Journal_validation_test.php`, `tests/Reconciliation_test.php`, suite Selection/Batch1/Batch2 dan Selection_client. Fixture sukses kini memiliki debit/kredit seimbang; fault injection tetap berjalan.

## Dry-run BK--1026-0002

Jalankan dari repository dengan PHP 7.4 lokal:

```powershell
& scratch/runtime/php74/php.exe application/modules/pembayaran_material/cli/reconcile_bk_1026_0002.php
```

CLI khusus snapshot voucher ini: menggunakan kredensial konfigurasi development, koneksi lokal 127.0.0.1:3307, pemeriksaan lintas schema terkonfigurasi pada host yang sama, transaksi REPEATABLE READ/READ ONLY dan rollback. Output JSON berisi bukti, fingerprint, blocker dan usulan baris kredit. Tidak ada argumen maupun mode apply; `--apply` ditolak sebelum koneksi. Exit 0 berarti pemeriksaan selesai, bukan izin menerapkan koreksi; baca `correction_status`/`apply_ready`. Exit 2 berarti pemeriksaan tidak lengkap atau argumen ditolak. Jangan mengunggah konfigurasi/kredensial bersama laporan.

Usulan saat ini **belum layak diterapkan**: company baris Cash kosong, jurnaltras terkait sudah berisi kredit penuh voucher, dan owner bank belum memiliki relasi master eksplisit. Identitas company/nomor jurnal usulan tetap null. Lihat `docs/payment-journal-reconciliation-2026-10-21.md`. Perubahan data, posting, dan koreksi accounting memerlukan pekerjaan terpisah.
# Koreksi khusus BK--1026-0002

CLI `cli/repair_bk_1026_0002.php` menyiapkan koreksi company tiga baris Cash dan kredit bank Payment. Default dry-run; `--apply` hanya tersedia bersama `--review=...` dan preflight lengkap. Script memakai source snapshot, lock, backup sebelum write, transaksi, serta marker untuk mencegah kredit ganda. Tidak menulis accounting, counter, jurnaltras, approval atau status pembayaran; CLI rekonsiliasi lama tetap tanpa mode apply.

Penerapan lokal selesai pada2026-10-21 setelah otorisasi pengguna: company tiga row Cash menjadi STM dan kredit bank8713202 ditambahkan; Payment/refill balance dan tetap pending. Master dua COA Periodik beserta dua parent dilengkapi melalui CLI `complete_bk_1026_0002_coa.php`, tanpa menyalin saldo/mutasi atau mengubah level. Rerun kedua script tidak menambah data. Accounting/counter/coa bulanan/approval/paid/jurnaltras tetap. Lihat `docs/bk-1026-0002-source-repair-2026-10-21.md` dan berkas review untuk bukti/backup. CLI rekonsiliasi lama mempertahankan baseline historis sebelas row; kondisi sesudah koreksi diperiksa melalui marker/backup repair dan model Jurnal All.

## Koreksi remote dev

Gunakan `cli/repair_bk_1026_0002_remote_dev.php`, bukan runner lokal hardcoded3307. Default `--phase=inspect` membaca profil dev terkonfigurasi dalam READ ONLY. Phase `complete-coa` dan `repair` hanya menulis bersama `--apply --expected-profile=...` yang cocok fingerprint inspect/review. `--phase=verify` memeriksa kondisi sesudah koreksi; backup remote terpisah menurut hash profil. Tidak ada fallback ke database production/lokal.

Pada remote dev dua dokumen Cash adalah milik SUSTAIN (konfirmasi pengguna), sehingga hasilnya berbeda dari koreksi lokal: Payment STM8713202, Payment SUSTAIN1637000 dan refillSTM207000 masing-masing balance/pending. Dua native row SUSTAIN dipisah ke approval key tersendiri agar handler existing merutekan ke accounting_sustain; tidak ada perubahan handler posting. Piutang/hutang1637000 bukan pembayaran tambahan; bank tetap8920202. Jurnal TEST100000 yang berbagi nomor voucher dipertahankan melalui fingerprint exact yang direview pengguna, bukan dihapus/diabaikan dari kesamaan nomor saja. Bukti dan batas: `docs/bk-1026-0002-remote-dev-repair-2026-10-21.md`.

# Nomor voucher BBK tersimpan

Sejak Desember 2026 nomor BBK (`YYYY-COMPANY/BBK/romawi/NN`) diberi sekali saat pembayaran diproses dan disimpan di `tr_bbk_voucher`. Sejak 15 Desember 2026: bulan/tahun mengikuti tanggal bayar (`payment_approve.tgl_bayar`), urutan mengikuti urutan pembayaran diproses (nomor yang sudah terbit tidak bergeser) dan melanjutkan setelah nomor hitung lama pada bulan yang sama, per company (STM/SUSTAIN/VUCA), maksimal 99 per company per bulan. Nomor yang tersimpan sebelum perubahan ini (bulan = waktu proses) belum disusun ulang. Berlaku untuk `save_transfer_payment` dan `save_payment` (termasuk Payment Hutang Petty Cash), di transaksi dan lock pembayaran yang sama; gagal memberi nomor = pembayaran di-rollback. Pembayaran yang diproses sebelum Desember 2026 tetap memakai nomor hitung lama di `Rp_transfer_record::voucherNo`. Library: `libraries/Bbk_voucher.php`; tes: `tests/Bbk_voucher_test.php`.

Company jalur lama: company Payment Hutang, lalu baris kredit COA bank di jurnal, lalu company semua dokumen; bila tidak satu company yang dikenali, pembayaran ditolak.

Deploy (berurutan):

1. `migrations/002_create_tr_bbk_voucher.sql` (rollback: `002_rollback_tr_bbk_voucher.sql`).
2. `php application/modules/pembayaran_material/cli/backfill_bbk_2026_12.php` (dry-run, menampilkan daftar per company), lalu ulangi dengan `--apply`. Opsi `--host/--port/--database/--user` (password dari env `BBK_DB_PASSWORD`); tanpa opsi memakai group `default` config development. Dry-run tetap bisa dijalankan saat tabel sudah terisi dan menampilkan nomor lama di samping nomor baru; `--apply` menolak bila tabel sudah berisi nomor atau ada company/tanggal bayar yang tidak dapat ditentukan.
3. Deploy kode penulis nomor.
