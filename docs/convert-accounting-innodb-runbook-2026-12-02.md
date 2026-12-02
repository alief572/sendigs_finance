# Runbook: konversi tabel posting ke InnoDB (server 206.84.97.107)

Penyebab error "Tabel accounting jarh harus InnoDB untuk posting atomik" (mis. jurnal 00082/RKN-KRG/XI/26, Sustain): tabel akuntansi di server production masih MyISAM; syarat dari `docs/invoicing-local-posting-2026-10-18.md` baru dikerjakan di MySQL lokal. Skrip: `application/modules/invoicing/tools/convert_accounting_innodb.php`. **Belum pernah dijalankan.**

## Cakupan (13 tabel)
- `db_sendigs_ss_sustain`, `db_sendigs_ss_stm`, `db_sendigs_ss_vuca`: `javh`, `jarh`, `jurnal`, `pastibisa_tb_cabang`.
- `db_sendigs_ss`: `tr_kartu_piutang`.
- Pelebaran kolom (satu ALTER dengan konversi engine; nullability/default dipertahankan): `jurnal.debet/kredit` BIGINT -> DECIMAL(22,2); `jurnal.nm_perusahaan` -> VARCHAR(255); `jarh.customer` -> VARCHAR(255); `tr_kartu_piutang.keterangan` -> VARCHAR(350).
- Data saat dicek (2 Des 2026): ratusan sampai ribuan baris per tabel, 0 trigger, 0 FK/fulltext, MySQL 8.0.46, user `alief` punya ALTER.

## Prasyarat
1. Persetujuan Accounting/DBA tertulis. Cek bahwa tidak ada aplikasi lain di server itu yang bergantung pada MyISAM (mis. LOCK TABLES, FULLTEXT).
2. Jendela sepi: ALTER mengunci tabel selama penyalinan (detik untuk ukuran ini). Hentikan posting/penerimaan sementara.
3. `application/config/development/database.php` menunjuk nama DB production (sudah demikian saat ini). Skrip menolak jalan bila nama DB berbeda.

## Langkah
```powershell
docker exec sendigs_ss php /var/www/html/application/modules/invoicing/tools/convert_accounting_innodb.php
```
1. **Dry-run** (default, hanya SELECT): cetak engine, jumlah baris, rencana ALTER, dan pre-check (1 server, trigger/FK/fulltext). Berhenti dengan exit 1 bila ada masalah.
2. **Backup saja**: tambah `--backup-only --out=<folder>`. Menulis `<schema>.<tabel>.sql` (CREATE TABLE + INSERT) dan `manifest.json` (SHA-256 file, jumlah baris, hash data ternormalisasi). Salin folder ke luar server/container.
3. **Terapkan**: `--apply --confirm=KONVERSI-INNODB`. Urutan: backup -> ambil mutex `sendigs_invoice_write` + `sendigs_receipt_v2` -> ALTER per tabel -> verifikasi (engine InnoDB, jumlah baris sama, hash data sama dengan backup; angka dinormalisasi sehingga 5 = 5.00) -> lepas mutex.
4. Uji: ulang posting jurnal 00082/RKN-KRG/XI/26 di Jurnal All tab Penerimaan.

Catatan: container `sendigs_ss` tidak punya `mysqldump`; backup dibuat lewat PHP sehingga tidak butuh klien MySQL. Pastikan folder `--out` ada di path yang tersimpan (mount), bukan di dalam layer container sementara.

## Bila gagal / rollback
- ALTER adalah DDL (implicit commit); tidak ada rollback otomatis. Skrip berhenti di tabel yang gagal dan mencetak status; menjalankan ulang aman (tabel yang sudah selesai dilewati).
- Pemulihan tabel dari backup: `DROP TABLE` + jalankan file `.sql` tabel itu (file sudah memuat `DROP TABLE IF EXISTS`, `CREATE TABLE` MyISAM asli, dan seluruh baris). Verifikasi dengan jumlah baris di `manifest.json`.
- Setelah selesai, simpan backup minimal sampai posting beberapa hari berjalan normal.

## Risiko
- Penyalinan tabel menahan penulisan sesaat; aplikasi lain yang menulis ke tabel tersebut bisa timeout.
- Kolom yang dilebarkan tidak memengaruhi data lama; DECIMAL(22,2) menyimpan nilai BIGINT lama apa adanya.
- Skrip hanya meliput 13 tabel di atas; bila `Consulting_posting` kelak memakai tabel lain, daftar perlu diperbarui.
