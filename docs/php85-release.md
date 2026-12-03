# PHP 8.5.12 pada branch development: build, verifikasi, dan rollback

Branch kerja `upgrade/php-8.5-dev` berbasis `development` `f7bdd8b2`. Runtime dipin ke PHP 8.5.12 (`php:8.5.12-apache-trixie`). Deployment server mengikuti web server dan SAPI yang sudah dipakai, setelah kompatibilitasnya diverifikasi. Direktori `vendor/` dilacak di git dan dibuat dari `composer.lock` di dalam image PHP 8.5.12; jangan mengedit isinya dengan tangan.

## Perubahan yang dibawa

- Runtime: `Dockerfile`, `php.ini` (`display_errors=Off`, `log_errors=On`), `.dockerignore`, `composer.json` (`php ~8.5.0`), `composer.lock` (mpdf 8.3.1, PhpSpreadsheet 5.12.0, html2pdf 5.3.3), `tools/php85/` (smoke test dan fixture).
- Framework: 10 file di `system/` (Controller, Exceptions, Router, URI, DB_driver, DB_query_builder, Encryption, Session, Xmlrpcs) dan `application/config/config.php`.
- Adapter PDF/XLSX: `application/libraries/{Mpdf,PHPExcel,Libexcel,Xlsx_export,Asset_import_excel,ssp.class,PHPGangsta_GoogleAuthenticator}.php`.
- Kode aplikasi: perbaikan kompatibilitas satu atau dua baris di ±200 file (akses indeks tanpa guard, `include` mPDF lama diganti adapter, nilai `null` ke fungsi string). Cacat yang ditemukan suite: `jurnal_all/libraries/Jurnal_pembayaran_xlsx.php` (indeks kolom 0 di PhpSpreadsheet 5) dan `record_request_payment/libraries/Rp_transfer_record.php` (`null` sebagai kunci array).
- Tidak berubah: `.htaccess` (rule yang memblokir `uploads/pph_bukti_potong`, `pph_pengembalian`, `penerimaan_pph_23`, `bukti_terima_invoice` tetap ada) dan seluruh fitur `development`.

## Cakupan yang disengaja

Library lama `MPDF57`, `MPDF574`, dan `MPDF572` tidak bisa di-parse PHP 8.5 dan dikecualikan dari image. Modul yang masih meng-`include`-nya dikonfirmasi tidak dipakai lagi (konfirmasi pemilik, 3 Desember 2026): `gudang/plusPurchaseOrder`, `outgoing_stok`, `outgoing_stok_hrga`, `pr_product`, `produksi_200901`, `produksi_request_list_assembly`, `request_pr_material/print_new`, `sales/plusPrint`, `pr_selection`. Cetakan di modul itu akan fatal bila ada yang membukanya.

## Build dan smoke test lokal

Jalankan dari worktree. Nama container dikhususkan untuk pengujian ini. MySQL memakai tmpfs dan jaringan tanpa akses keluar.

```powershell
docker build -t sendigs-php85-dev:8.5.12 .
docker run --rm --network none sendigs-php85-dev:8.5.12 php -v
docker run --rm --network none sendigs-php85-dev:8.5.12 composer validate --no-check-publish
docker run --rm --network none sendigs-php85-dev:8.5.12 composer check-platform-reqs --no-dev

docker run --rm -d --name sendigs-php85-fixture --network none --tmpfs /var/lib/mysql -e MYSQL_ALLOW_EMPTY_PASSWORD=yes mysql:8.0
# Tunggu sampai mysqld menerima koneksi pada port 3306.
Get-Content -Raw tools/php85/schema.sql | docker exec -i sendigs-php85-fixture mysql -uroot
docker run --rm --network container:sendigs-php85-fixture -e SENDIGS_DISPOSABLE_FIXTURE=1 -v "${PWD}/tools/php85:/fixture:ro" sendigs-php85-dev:8.5.12 sh /fixture/smoke.sh
docker run --rm --network none -v "${PWD}/tools/php85:/var/www/html/tools/php85:ro" sendigs-php85-dev:8.5.12 php tools/php85/document_test.php
docker stop sendigs-php85-fixture
```

`tools/php85/smoke.sh` harus berakhiran baris LF. `.gitattributes` sudah menetapkannya; jika skrip gagal dengan `set: Illegal option -`, normalkan dengan `sed -i 's/\r$//' tools/php85/smoke.sh`.

## Membangun ulang vendor

Selalu di dalam image PHP 8.5.12, dari lockfile, dengan paket dev (sama seperti `vendor/` yang selama ini dilacak):

```powershell
docker run --rm -v "${PWD}:/var/www/html" sendigs-php85-dev-runtime:8.5.12 sh -c "rm -rf vendor && composer install --no-interaction --prefer-dist && composer check-platform-reqs"
git add -A -f vendor
git rm -r -q --cached vendor/bin
```

`/vendor` ada di `.gitignore`, jadi penambahan paket baru memerlukan `git add -f`. `vendor/bin` tidak dilacak. Image tetap memasang `--no-dev` dari lockfile saat build dan `vendor` ada di `.dockerignore`.

## Verifikasi regresi

Suite audit di `application/modules/*/tests` (220 skrip PHP) dijalankan dengan `error_reporting=-1`, source read-only, tanpa jaringan, pada dua runtime: PHP 7.4.33 dengan kode `development` HEAD (`git archive`) sebagai baseline, dan PHP 8.5.12 dengan worktree ini. Direktori `scratch/` harus bisa ditulis karena beberapa tes menulis ke sana. Hasil 3 Desember 2026: 0 skrip memburuk, 0 warning, 0 notice, 24 skrip gagal yang semuanya juga gagal di baseline (butuh DB, `node`, atau `database.php`, atau asersi data lama). Tes DB yang dijalankan pada MySQL sementara: `jurnal_all/Debt_posting_test` (142 asersi), `incoming_stok/cash_receipt_test`, `invoicing/Wapu_repair_test`. Rincian dan alasan ada di `docs/task-progress.md`.

Cek akses setelah image berjalan: `uploads/pph_bukti_potong/x`, `uploads/pph_pengembalian/x`, `uploads/penerimaan_pph_23/x`, dan `uploads/bukti_terima_invoice/x` harus mengembalikan 403; `assets/css/jurnal-all.css` harus 200.

## Pemeriksaan sebelum deploy ke server existing

1. Catat SHA yang terpasang, versi PHP CLI dan web, SAPI, file INI aktif, ekstensi, timezone, OPcache, dan PHP executable yang dipakai tiap cron. Bandingkan diff SHA itu dengan kandidat.
2. Pasang dari lockfile dengan executable PHP 8.5.12 (`composer check-platform-reqs`). Ekstensi web harus sama dengan CLI: mysqli, gd, mbstring, zip, intl, bcmath, fileinfo, xml, openssl.
3. Konfigurasi per lingkungan (`application/config/<env>/database.php`, `config.php`) dipasang di luar artefak. Cek semua grup database aktif, aturan rewrite, batas upload, lokasi sesi, izin `application/cache`, `application/logs`, dan direktori upload. Jika server memakai Nginx/FPM, terapkan aturan blokir `uploads/` yang setara dengan `.htaccess`.
4. Jika ada staging dengan salinan data yang sudah disanitasi: uji login dan izin, request → approval → payment → jurnal, laporan invoicing/piutang, upload/unduh, serta contoh PDF dan XLSX (terutama ekspor Jurnal Pembayaran) di kedua runtime. Bandingkan nominal dan format, lalu periksa error log, sesi yang sudah ada, dan job terjadwal.

## Rilis dan pemulihan

- Siapkan rilis lama sebagai pasangan artefak, lockfile terpasang, runtime, dan konfigurasi web/cron. Siapkan backup database sesuai titik cutover. Upgrade runtime sendiri tidak memerlukan migrasi skema.
- Aktifkan kandidat dalam jendela perubahan. Jalankan pemeriksaan HTTP, login, sesi, pembayaran, jurnal, serta PDF/XLSX. Pantau log PHP, HTTP 5xx, kegagalan transaksi, dan cron.
- Jika gagal, arahkan web dan cron kembali ke rilis dan runtime sebelumnya, reload layanan, dan verifikasi PHP web serta CLI. Periksa sesi lama, transaksi terakhir, keseimbangan jurnal, dan audit sebelum membuka akses normal.

Belum ada staging. Perubahan server, merge, dan deploy produksi menunggu pemeriksaan tim rilis.
