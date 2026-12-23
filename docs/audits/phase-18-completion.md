# Penutupan Audit Trail Fase 18: Laporan operasional (23 Desember 2026)

Status: **selesai 13/13 endpoint** secara lokal, belum di-commit.

- `report_actual_plan_tagih` (7), `report_piutang_per_invoice` (3), `report_petty_cash` (3).
- Metadata: filter saja (tanggal, tahun, company, client, id SPK, tab). Teks pencarian dan isi laporan tidak dicatat; nilai yang bukan kode pendek diabaikan.
- Validasi input yang gagal dicatat `rejected`; penolakan izin `denied`; export Excel dicatat sukses sebelum `exit`.
- `get_data_report_apt_backup` (tidak dipanggil view) dimatikan: dicatat lalu 404.
- Query, angka, dan tampilan laporan tidak diubah.

Tes (PHP 8.5.12): `Phase18_audit_test.php` 92 PASS, termasuk tiga export Excel asli di proses terpisah; gagal di kode lama. Tujuh tes `report_piutang_per_invoice` PASS. DB nyata, tabel audit, dan browser belum diuji.

## Terbuka
- **Report Actual Plan Tagih tidak punya cek izin**: semua user yang login dapat melihat dan mengunduh nilai kontrak. Keputusan user (23-12-2026): tidak ditambahkan sekarang. Izin menunya `Report_Actual_Plan_Tagih.View`, sedangkan view-nya memeriksa `Report_Jurnal_Penerimaan.View`.
- Konstruktor modul itu menjalankan `CREATE OR REPLACE VIEW` di setiap request (tidak diubah).
- `upgrade/php-8.5` belum memuat Fase 17 dan 18.
