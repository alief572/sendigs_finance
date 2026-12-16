# Penutupan Audit Trail Fase 7 (Purchasing Request dan RFQ)

16 Desember 2026: implementasi dan verifikasi lokal Fase 7 selesai **138/138 endpoint** dalam 15 batch (rencana awal 14; batch 12 dipecah karena dua penulis invoice besar yang memposting jurnal). Status ini bukan klaim seluruh repository hijau atau validasi production.

| Modul | Endpoint selesai | Batch | Bukti |
| --- | --- | --- | --- |
| purchase_request | 52/52 | 1-6 | Batch1 58, Batch2 68, Batch3 98, Batch4 103, Batch5 142, Batch6 8 skenario |
| ros | 14/14 | 6, 7 | Batch6 78, Batch7 103 skenario |
| metode_pembelian | 72/72 | 7-15 | Batch7 53, Batch8 187, Batch9 191, Batch10 202, Batch11 254, Batch12 155, Batch13 99, Batch14 260, Batch15 144 skenario |

Laporan batch: [PR 1](phase-7-purchase-request-batch-1.md), [2](phase-7-purchase-request-batch-2.md), [3](phase-7-purchase-request-batch-3.md), [4](phase-7-purchase-request-batch-4.md), [5](phase-7-purchase-request-batch-5.md), [ROS 6](phase-7-ros-batch-6.md), [ROS + metode 7](phase-7-ros-metode-batch-7.md), [metode 8](phase-7-metode-pembelian-batch-8.md), [9](phase-7-metode-pembelian-batch-9.md), [10](phase-7-metode-pembelian-batch-10.md), [11](phase-7-metode-pembelian-batch-11.md), [12](phase-7-metode-pembelian-batch-12.md), [13](phase-7-metode-pembelian-batch-13.md), [14](phase-7-metode-pembelian-batch-14.md), [15](phase-7-metode-pembelian-batch-15.md).

## Hasil pemeriksaan

- **Drift** (skrip membaca controller dan manifest): 138 method routable (52 + 72 + 14, termasuk method tanpa modifier `public`) cocok dengan manifest (nama dan baris), setiap endpoint memanggil `auditedPage`/`auditedWrite`/`auditedModelWrite`/`beginAudit`, dan SHA-256 ketiga controller cocok dengan `controller_sha256_at_checkpoint`.
- **Seluruh suite Fase 7 (17 file) PASS** di PHP 8.5.12 dan di PHP 7.4.33 (`mbstring` dimuat eksplisit); `php -l` kedua versi bersih.
- **Regresi lintas fase:** `audit_trail` (Recorder, Logger, Legacy, Auth, Controller, Menu, Query) PASS; Fase 6 (`alokasi` Batch1 80 dan Batch2 98, `Penampung_audit_test` 44, `alokasi_kalibrasi` Batch2 20 dan Batch3 37) PASS. Seluruh `*audit_test.php` lintas modul: **45 PASS, 4 gagal di luar Fase 7**.
- Recorder/logger bersama tidak diubah di Fase 7; satu-satunya perubahan pada pola helper adalah helper privat per controller (mis. opsi `handled` dan cabang `access_denied` pada `auditedPage` di `metode_pembelian`).
- Browser, DB live, DB akuntansi, dan migrasi tidak dijalankan. `audit_trail/Integration_test.php` (butuh MySQL) tidak dijalankan.

## Kegagalan di luar Fase 7

Tes tidak dihapus, dilemahkan, atau ditandai lulus; keempatnya sama dengan baseline penutupan Fase 6 dan tidak disentuh Fase 7.

| Tes | Hasil aktual |
| --- | --- |
| request_mutasi/tests/Batch1, Batch2, Batch3_audit_test.php | `Creation of dynamic property MutasiModel::$db is deprecated` (PHP 8.5, fixture tes `Batch1_audit_test.php:88`). |
| pengajuan_rutin/tests/Batch1_audit_test.php | Skenario lock pengajuan gagal (aturan bisnis pengajuan). |

## Ringkasan perubahan perilaku (untuk rilis)

- **Izin:** semua endpoint kini memakai izin per endpoint (`List_Outstanding_PR.*` dan `ROS.*` yang sudah dideklarasikan controller; `Metode_Pembelian.View/Add/Manage/Delete`). Tidak ada nama izin baru dan tidak ada migrasi. Pengguna yang hanya memegang `View` tidak lagi bisa menulis; keputusan Add/Manage/Delete per endpoint ada di tiap laporan batch dan terbuka untuk ditinjau.
- **Status dikunci ke kondisi UI:** penulis menolak status di luar kondisi tombol di UI (mis. hapus RFQ hanya OPN/N, ajukan hanya PRS/Y, pemilihan supplier hanya AJU/Y, approve hanya APV/Y, edit PO hanya WAITING IN belum disetujui, close PO hanya IN PARSIAL atau sudah disetujui, pengajuan non PO hanya status N/Y menurut jenis).
- **Kepemilikan baris:** id yang dikirim klien divalidasi milik induknya sebelum `update_batch` (RFQ, PO, TOP, non PO, incoming).
- **Transaksi:** setiap penulis memakai `trans_begin`, cek tiap penulisan, `trans_status`, `trans_commit()` dicek, rollback; history/tracking hanya sesudah commit.
- **Keamanan:** puluhan titik penyambungan SQL mentah (kategori, urutan, arah, limit, nomor dokumen) diganti bind/escape/whitelist/cast; output daftar di-escape; method publik `query_data_json_repeat_po` yang menerima parameter URL dinonaktifkan.
- **Kontrak JSON** dipertahankan; kegagalan yang dulu `status: 2` dan tidak ditangani JavaScript diubah ke `status: 0` pada beberapa endpoint (dicatat per batch).

## Risiko terbuka dan keputusan yang menunggu Anda

- **Keputusan akuntansi (batch 13):** `receive_invoice_top_save` tidak memposting baris jurnal ke DB akuntansi (hanya `jurnaltras` dan header `javh` bernilai 0); kode lama mengosongkan daftar baris sebelum loop. Dipertahankan dan diuji apa adanya. Nomor JV tidak ikut rollback; penyimpanan ulang invoice memposting jurnal ganda. Data `warehouse_adjustment.id_invoice = 1` hasil bug lama perlu diperiksa.
- **`getAcccesmenu()`** dipakai luas tetapi tidak ditemukan di `application/` maupun `system/`; begitu juga beberapa view (`Pembelian/*`, `Print/print_*`, `application/views/Print/print_rfq_ast_rtn.php`). Konfirmasi keberadaannya di produksi.
- **Unggah file ROS** memakai `allowed_types '*'` dengan `encrypt_name` (file `.php` bisa diunggah); batasan tipe adalah keputusan bisnis, belum diubah. Risiko terbuka tertinggi.
- `req_payment_ros` kini butuh `ROS.Manage`; `approval` PR sementara hanya `View` (ketatkan ke Manage setelah grant approver dipastikan).
- Nilai uang pada request payment/invoice dihitung browser dan dipercaya server (hanya bentuknya divalidasi). `GenerateAutoNumber_YM` tidak mengecek hasil tulis.
- Nomor dokumen yang dibuat dengan `MAX` tanpa lock (PO, PR, RFQ, ROS) dapat bentrok saat dua proses bersamaan (perilaku lama).
- Repeat PO tidak lagi menyalin item yang sudah dihapus (perubahan perilaku yang disengaja; mohon dikonfirmasi).
- **Kebijakan grant** `Metode_Pembelian.Add/Manage/Delete` (dan `List_Outstanding_PR.*`, `ROS.*` untuk pengguna yang belum memegangnya) harus diputuskan sebelum rilis; tidak ada migrasi yang dibuat atau dijalankan.
- Endpoint tanpa pemanggil di view (±17 di `purchase_request`) dan endpoint yang rusak sejak awal (`viewBentuk`, `get_compotition_old`, `get_dimensi_old`, tiga `saveEditInventory*`) tetap ada dan diaudit; tidak dihapus karena di luar cakupan.
- Semua perubahan Fase 6 dan Fase 7 belum di-commit/push. Saat commit, pisahkan dari perubahan lokal lain (repo punya banyak perubahan terpisah yang tidak terkait). Berkas Fase 7: tiga controller, `Pr_model`, `Ros_model`, `Metode_pembelian_model`, 17 file tes, 15 laporan, manifest, dan tiga dokumen checkpoint.

## Langkah berikutnya

Fase 8 (Purchase Order: `purchase_order`, `approval_po`, `purchase_order_payment`, `closed_po`) hanya jika diminta, dengan rencana per batch yang dibuat lebih dulu seperti Fase 7.
