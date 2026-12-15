# Penutupan Audit Trail Fase 5

23 November 2026: implementasi dan verifikasi lokal Fase 5 selesai **28/28 endpoint**. Seluruh suite audit Fase 5 lulus. Suite historis lain masih memiliki kegagalan di bawah; status ini bukan klaim seluruh repository hijau atau validasi production.

| Modul | Endpoint selesai | Bukti |
| --- | --- | --- |
| penerimaan_uang | 18/18 | Batch1 36 dan Batch2 61 skenario |
| penerimaan_pph_23 | 4/4 | Batch3 73 skenario lintas tiga modul + 153 native checks |
| unlocated_penerimaan | 3/3 | Batch3 + native checks, commit/rollback dan deduplikasi history |
| historical_alokasi | 3/3 | Batch3 + native checks, list/timeline/fallback/query gagal |

Sumber status: active-menu-audit-2026-10-10.json. Nama method publik aktual, posisi endpoint dan SHA-256 controller dicocokkan saat penutupan. Field analisis hook awal pada manifest tetap snapshot baseline; rollout mencatat instrumentasi terbaru. Perubahan kode rinci dan keputusan dua transaksi PPh ada pada [laporan batch 3](phase-5-penerimaan-pph-unlocated-historical-batch-3.md).

## Hasil pemeriksaan

- Suite audit fase 0–5 dan PR Stok: **43/45 PASS**. Bukti mentah scratch/phase5-audit-regression-20261123.json. Dua suite batch baru diperluas setelah run gabungan, lalu lulus ulang 73 skenario dan 153 checks. Batch1/2 penerimaan tetap 36/61 PASS.
- Fondasi audit MariaDB terisolasi PASS: migrasi idempoten, persistensi log, koneksi transaksi terpisah, writer gagal dan export pagination. Shared recorder/logger tidak berubah.
- Regresi penerimaan dan integrasi tambahan: **22/28 PASS**, enam gagal di bawah. Bukti scratch/phase5-full-checks-20261123.json. Di antaranya integrasi invoice/receipt MariaDB PASS **1.050 checks** dengan --non-consulting, menguji inti konsultasi juga.
- Lint PHP untuk enam runtime dan dua tes baru, whitespace scoped, pencocokan manifest dengan 28 method publik serta hash controller diperiksa pada penutupan. Browser tidak dijalankan sesuai instruksi project.

## Kegagalan di luar perubahan batch 3

Tes tidak dihapus, dilemahkan atau ditandai lulus. Enam runtime batch 3 tidak dimuat oleh suite gagal berikut, kecuali integrasi invoice yang lulus. Penerimaan_uang batch 1/2 yang sudah ada dipertahankan tanpa perubahan dalam pengerjaan batch 3.

| Tes | Hasil aktual dan dampak |
| --- | --- |
| approval_request_payment/tests/Audit_test.php | Undefined property stdClass::$jenis_pr pada model:151; fixture Cash tidak menyediakan kolom yang dibaca model saat ini. Verifikasi ulang seluruh fase 1 belum hijau. |
| record_request_payment/tests/Audit_test.php | Undefined property stdClass::$jenis_pr pada model:225; masalah fixture Cash serupa. Kedua model tidak berubah dalam task ini. |
| penerimaan_uang/tests/company_context_test.js | Nilai N versus ekspektasi Y. Kontrak lama tidak selaras; perlu grounding bisnis terpisah. |
| penerimaan_uang/tests/consulting_view_test.js | 217997500.00 versus ekspektasi 218330833.33; ekspektasi kalkulasi lama belum diselaraskan. |
| penerimaan_uang/tests/installment_view_test.js | Stub jQuery tidak menyediakan empty(). |
| penerimaan_uang/tests/Lookup_bootstrap_test.php | Unscoped lookup; sudah tercatat pada batch 1. |
| penerimaan_uang/tests/Xlsx_export_test.php | Ledger filename; library ekspor tidak berubah dalam task ini. |
| penerimaan_uang/tests/integration_test.php | Salinan scratch diarahkan ke daemon fixture 33318, berhenti pada method require_v2_schema() yang sudah tidak tersedia. Tidak menjalankan versi asli terhadap port 3306 atau database aplikasi. |

Report_penerimaan_serverside_test.php tidak dijalankan: khusus container dengan path /var/www/html dan membaca DB aplikasi. Tidak ada bukti perubahan lingkungan untuk mengulangi hambatan lama. Suite default Consulting_integration_test.php juga tidak diulang karena checkpoint sebelumnya sudah mencatat ketidaksesuaian deposit per company/customer; suite --non-consulting 1.050 checks yang relevan lulus segar.

## Risiko dan langkah berikutnya

- Partial PPh tetap mungkin karena dua transaksi lama terpisah; sekarang terdeteksi dan tidak diklaim sukses. Perbaikan jurnal yang gagal perlu task terpisah, bukan submit ulang penerimaan.
- Rollback unlocated tetap membatalkan seluruh sibling split parent, sesuai perilaku sebelumnya. Perubahan cakupan rollback membutuhkan keputusan bisnis dan rekonsiliasi modul terkait.
- Upload dan nomor MAX legacy belum didesain ulang. Pemeriksaan live permission/menu, database production dan browser belum dilakukan. Tidak ada data bisnis atau schema aplikasi yang diubah; daemon fixture dihentikan setelah tes.
- Drift historis Pengajuan Rutin dan endpoint baru Record Request Payment tetap dicatat di luar cakupan. Tidak mengubah klaim/status fase sebelumnya menjadi terverifikasi ulang penuh.
- Berikutnya Fase 6 (alokasi), mulai grounding batch 1 bila diminta. Fase 6 belum dikerjakan. Belum ada commit/push untuk Fase 5.
