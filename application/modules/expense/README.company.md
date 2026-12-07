# Company jurnal realisasi dan pengembalian kasbon

Jurnal `Expense Report` mengambil company dari seluruh kasbon header/detail/reverse ? project/quotation ? master company. Tidak ada fallback company pertama.

Khusus `Pengembalian Kasbon`, company berasal dari **bank tujuan yang tersimpan pada expense**, dengan ID bank sebagai prioritas. COA saja hanya dapat dipakai jika tepat satu bank aktif cocok. Pemilik rekening dipetakan secara exact (normalisasi kapital/spasi) ke master: PT. Sentral Tehnologi Managemen ? STM7; PT. VUCA STRATEGI BISNIS ? Vuca4; PT. SENTRAL SUSTAINABILITY CONSULTING ? Sustain3. Pemilik tidak dikenal, rekening/COA tidak cocok, bank tidak aktif, atau relasi kasbon tidak valid memblokir. Project tidak wajib untuk kasbon nonproject; jika project tersedia dan berbeda entitas dengan bank, proses diblokir untuk pemeriksaan antarcompany. Label company realisasi lama yang berasal dari fallback bukan bukti untuk mengganti bank tersimpan.

Preview dropdown memakai ID tersimpan saja; dua bank dengan COA sama tidak boleh sama-sama selected. Label company memakai mapping yang sama dengan backend, tanpa default STM untuk pemilik tidak dikenal. Ini memperbaiki tampilan Sustain palsu ketika bank18 STM dan bank21 Sustain sama-sama memakai1101-02-01.

Pembentukan jurnal/status memakai source row locks dan advisory lock, dengan tabel sumber/master/bank InnoDB pada server yang sama. Permintaan ulang/status berubah ditolak; sukses hanya setelah commit. `Expense Report Consultant` tetap mengikuti sumber jurnal existing; company seluruh baris dan nama master diverifikasi saat posting.

Routing Expense: ID1/4 → VUCA, ID3/6 → Sustain, ID7 → STM. COA, nomor, counter, header/detail memakai tujuan yang sama. Company kosong/tidak didukung/berbeda antarbaris atau tidak sesuai sumber memblokir posting. Jurnal bermasalah tetap terlihat di Jurnal All, dengan Detail dan alasan blokir. Preview menampilkan tujuan TRAS yang sudah diverifikasi. Endpoint posting langsung tetap memvalidasi ulang setelah lock, tanpa mempercayai company/nominal dari browser.

## Audit dan koreksi histori (CLI development)

Gunakan PHP7.4+ dengan mysqli/mbstring dari root project. CLI memakai `application/config/development/database.php`; tidak menerima kredensial lewat argumen dan tidak memilih production secara otomatis.

```powershell
php application/modules/expense/cli/company_repair.php --output=docs/expense-company-dry-run.json
php application/modules/expense/cli/company_repair.php --documents=ER-2026-00044 --output=docs/expense-company-one.json
php application/modules/expense/cli/company_repair.php --apply=docs/expense-company-dry-run.json --actor=finance.admin --audit=docs/expense-company-apply.jsonl
```

Dry-run memakai transaksi READ ONLY pada kelima koneksi. Manifest menyimpan ID baris, nilai sebelum koreksi, kandidat company, bukti relasi, fingerprint, dan alasan kelayakan/blokir. Snapshot sumber disimpan sebagai hash, tanpa menyalin data personal sumber.

Apply hanya mengubah `id_company` dan `nm_company` kelompok Pengembalian Kasbon pending yang seluruh company-nya kosong: dua baris, satu nomor/tanggal jurnal, balance, sumber tunggal, realisasi sesuai sumber, dan tidak ada metadata atau indikasi header/detail di ketiga accounting. Kolom lain, ledger accounting, dan histori posted tidak diubah. Seluruh kelompok dokumen dibaca ulang dalam lock/transaksi; perubahan sejak dry-run, manifest yang dimanipulasi, atau percobaan ulang diblokir. Company sumber/master, jurnal, dan metadata harus mendukung transaksi. Isolasi READ COMMITTED menjaga pembacaan dependensi lintas kelompok tetap segar.

Audit JSONL mencatat intent sebelum perubahan dan satu hasil committed sesudah commit. Intent tanpa committed harus direkonsiliasi terhadap database; jangan menganggap intent sebagai bukti sukses. Kegagalan intent membatalkan transaksi; kegagalan audit final setelah commit menghasilkan `audit_warning` tanpa menyatakan koreksi gagal atau mengulanginya. Setiap kelompok di-commit tersendiri; jika kelompok berikutnya gagal, kelompok sebelumnya yang sudah committed tetap berlaku.

Jurnal realisasi terisi tetapi sumbernya tidak sesuai, company bank ambigu, jurnal duplikat/parsial, dan pengembalian posted hanya dilaporkan. Perbaikan sumber harus berdasarkan bukti transaksi, bukan mengisi project/company supaya lolos validasi. Tidak ada backfill posted atau posting ulang otomatis.

## Tes

```powershell
php application/modules/expense/tests/Company_test.php
php application/modules/expense/tests/Company_flow_test.php
php application/modules/expense/tests/Company_repair_test.php
php application/modules/jurnal_expense/tests/Posting_test.php
php application/modules/jurnal_all/tests/Expense_company_test.php
```

`Company_mysql_test.php` memakai MariaDB disposable di **127.0.0.1:3391**, password fixture `expense_fixture_local`; override dengan `EXPENSE_COMPANY_TEST_PORT`/`EXPENSE_COMPANY_TEST_PASSWORD`. Runner membuat dan menghapus schema berprefiks `codex_exp_company_<PID>`, tidak membaca config database aplikasi. Mencakup worker serentak untuk approval/verifikasi/repair, generator nomor asli, source InnoDB serta accounting MyISAM, rollback/cleanup, dan kegagalan penulis audit. Tidak memerlukan browser.

Koreksi aktual lima pengembalian pada29 Oktober2026: lihat `../../../docs/expense-company-bank-fix-2026-10-29.md`. Semua memakai bank18 STM;10 baris diperbaiki tanpa mengubah nominal/status/realisasi/ledger.
