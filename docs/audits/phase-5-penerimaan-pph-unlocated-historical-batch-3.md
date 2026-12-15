# Fase 5 batch 3 — PPh, unlocated, historical

Tanggal: 23 November 2026. Status: selesai lokal, 10/10 endpoint. Bersama penerimaan_uang batch 1–2: Fase 5 lengkap 28/28.

| Modul | Endpoint |
| --- | --- |
| penerimaan_pph_23 | index, add, save_penerimaan_pph_23, get_alokasi_penerimaan_pph23 |
| unlocated_penerimaan | index, get_unlocated_penerimaan, rollback |
| historical_alokasi | index, get_historical_alokasi, get_timeline |

## Perubahan dan keputusan

- Tiga controller memakai Module_audit_recorder yang sudah ada. Scope dimulai sebelum izin; hasil render/query/ditolak/upload/write/commit dicatat eksplisit. Shutdown recorder tetap menangani request terputus. Recorder dan logger bersama tidak diubah.
- Metadata batch baru dibatasi ke ID, jumlah pilihan/baris, flag commit, reason dan outcome. Nama, nominal, form mentah, jalur upload dan SQL tidak dikirim ke audit. Kegagalan writer tidak mengubah hasil bisnis; satu event per request.
- Read AJAX memerlukan View, simpan PPh Add, rollback Delete. Model daftar tetap mencetak kontrak JSON semula, lalu mengembalikan jumlah baris halaman untuk audit.
- PPh memvalidasi sumber detail/invoice cocok, field wajib scalar, belum diproses, serta guard invoice/penerimaan snapshot. Penerimaan versi baru sudah mengakui PPh pada jurnal penerimaan sehingga tidak boleh dijurnal ulang.
- Dua transaksi PPh lama dipertahankan. create_jurnal sekarang mengembalikan boolean hasil insert/status/commit. Sukses hanya setelah kedua commit; jika receipt sudah commit dan jurnal gagal: status 0, outcome partial, receipt_committed=true, journal_committed=false. Respons meminta pemeriksaan sebelum simpan ulang; retry detail yang sudah diproses ditolak. Tidak merancang pemulihan jurnal otomatis.
- Rollback unlocated memeriksa begin, setiap write, status dan commit. Kegagalan memulihkan transaksi; pilihan seluruhnya hilang tidak diklaim sukses. ID dinormalisasi/dideduplikasi. Histori domain tetap satu per parent walau dua sibling dipilih.
- Cakupan rollback lama tetap seluruh split satu parent, termasuk jenis alokasi lain. Histori domain tetap berisi rincian nominal seperti sebelumnya; metadata audit umum tidak memuat rincian tersebut. Timeline fallback UPLOAD_REKENING tetap hanya baca.

## Bukti pengujian

Runtime PHP: scratch/runtime/php74/php.exe. Tanpa browser atau DB bisnis.

```powershell
.\scratch\runtime\php74\php.exe application/modules/penerimaan_pph_23/tests/Batch3_audit_test.php
.\scratch\runtime\php74\php.exe application/modules/penerimaan_pph_23/tests/Transaction_test.php
```

- RED awal: index PPh menghasilkan 0 event sebelum instrumentasi.
- GREEN akhir Batch3: 73 skenario controller/recorder asli, ditambah subprocess upload/insert/update yang exit. Meliputi izin, legacy SPK/nonkonsultasi, fallback tarif PPh, missing/mismatch, modern guard, begin/status/dua commit, query gagal, partial dan writer false/throw. Setiap skenario memeriksa deduplikasi serta metadata.
- Transaction: 153 checks memakai driver CI PDO SQLite, controller/model/recorder asli. Dua routing COA PPh, jurnal seimbang, kedua commit, partial/retry, atomic rollback semua tabel, history sibling, writer gagal, list tiga modul dan timeline kosong/fallback/query gagal. YEAR untuk query PPh disediakan sebagai fungsi SQLite uji; ini bukan bukti kompatibilitas semua SQL MySQL.
- Integrasi lintas modul MariaDB: Consulting_integration_test.php --non-consulting PASS 1.050 checks, termasuk inti konsultasi, Vuca/nonkonsultasi, receipt/PPh/rollback dan audit writer. Database fixture acak di loopback, dibersihkan oleh suite.
- Fondasi MariaDB: audit_trail/tests/Integration_test.php --isolated-local-db PASS pada daemon sementara khusus port 33318, database audit_trail_test. Migrasi hanya dijalankan pada fixture tersebut; tidak pada aplikasi.
- Audit fase 0–5 + PR Stok: 43/45 suite PASS; dua kegagalan fixture fase 1 dirinci pada laporan penutupan. Batch baru yang diperluas dijalankan ulang secara terarah; fondasi tidak berubah.

File runtime: controller + model masing-masing tiga modul. Tes baru: Batch3_audit_test.php dan Transaction_test.php pada penerimaan_pph_23/tests. Manifest dan checkpoint diperbarui pada penutupan.

## Batas

Upload allowed_types='*', cleanup file gagal, nomor berbasis MAX, konkurensi submit legacy, dan pemulihan partial PPh tetap batas alur lama. Audit tidak menyelesaikan masalah bisnis tersebut. Tidak ada migrasi aplikasi, commit, push atau deployment. Lihat [penutupan fase](phase-5-completion.md) untuk kegagalan baseline dan TODO.
