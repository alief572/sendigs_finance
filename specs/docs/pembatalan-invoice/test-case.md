# Test case: Pembatalan Invoice

Dijalankan di mockup [`index.html`](index.html).

Cara menjalankan:
- Klik **Reset data** dulu, lalu jalankan kasus **berurutan**, karena nomor pengajuan dan jurnal mengikuti urutan ini.
- Ganti peran lewat **Login sebagai**: Finance (pengaju) atau **Direktur** (approver).
- Hari ini di mockup: **17-12-2026**. COA di mockup hanya contoh.
- Versi otomatis: [`smoke-test.js`](smoke-test.js) (62 cek).
- TC-xx bisa diuji di mockup maupun di sistem. TI-xx hanya bisa diuji di sistem.

## Data awal (setelah Reset)

| Invoice | Jenis | Company / Customer | Pajak | DPP / PPN | Piutang | Keadaan |
|---|---|---|---|---|---|---|
| INV/STM/2026/0412 | Konsultasi | STM / PT Prima Karya Mandiri | PKP | 10.000.000 / 1.100.000 | 11.100.000 | bebas; SPK-2026-0088 Termin 2, Actual Plan Tagih 05-11-2026 |
| INV/STM/2026/0431 | Konsultasi | STM / PT Baja Nusantara | WAPU | 25.000.000 / 2.750.000 | 25.000.000 | bebas |
| INV/VSB/2026/0118 | Konsultasi | VUCA / PT Anugerah Metrologi | Non-PKP | 8.000.000 / 0 | 8.000.000 | bebas |
| INV/STM/2026/0407 | Non Konsultasi | STM / PT Sinar Kalibrasi Teknik | PKP | 12.000.000 / 1.320.000 | 13.320.000 | bebas; PNK-2026-0031 In House Training |
| INV/SSC/2026/0033 | Non Konsultasi | SUSTAIN / PT Cahaya Industri Mandiri | PKP | 6.500.000 / 715.000 | 7.215.000 | bebas; PNK-2026-0040 HSE Pengujian |
| INV/STM/2026/0420 | Konsultasi | STM / PT Global Inspeksi | PKP | 4.000.000 / 440.000 | 4.440.000 | terkunci PB-2612-001 (Menunggu) |
| INV/STM/2026/0399 | Non Konsultasi | STM / PT Baja Nusantara | PKP | 18.000.000 / 1.980.000 | 19.980.000 | terkunci PB-2612-002 (Ditolak); PNK-2026-0027 |
| INV/STM/2026/0398 | Konsultasi | STM / PT Cahaya Industri Mandiri | PKP | 15.000.000 / 1.650.000 | 16.650.000 | dibayar sebagian 5.000.000, tidak tampil |
| INV/STM/2026/0377 | Konsultasi | STM / PT Prima Karya Mandiri | PKP | 7.000.000 / 770.000 | 7.770.000 | lunas, tidak tampil |
| INV/VSB/2026/0102 | Konsultasi | VUCA / PT Mitra Uji Sejahtera | PKP | 9.000.000 / 990.000 | 9.990.000 | sudah dibatalkan (PB-2611-001) |

| Pengajuan | Invoice | Status |
|---|---|---|
| PB-2611-001 | INV/VSB/2026/0102 | Disetujui, jurnal 00181-AJV-XI-26 (sudah diposting), Actual Plan Tagih → 01-12-2026 |
| PB-2612-001 | INV/STM/2026/0420 | Menunggu Approval, pindah ke Januari 2027, tgl jurnal 15-12-2026 |
| PB-2612-002 | INV/STM/2026/0399 | Ditolak ("Faktur pajak yang dilampirkan masih faktur normal…") |

## Kasus fungsional

| ID | Langkah | Hasil yang diharapkan |
|---|---|---|
| TC-01 | Login Finance, buka **Invoicing › Pengajuan Pembatalan Invoice**. Klik gear baris PB-2612-002. Klik kartu Ditolak. Filter Jenis = Non Konsultasi. | 3 pengajuan. Kartu Menunggu / Ditolak / Disetujui = 1 / 1 / 1. Badge Approval = 1, badge menu Pengajuan = 1. Setiap baris punya gear. Gear PB-2612-002 berisi **Ajukan Ulang**; gear PB-2612-001 tidak. Kartu Ditolak menyaring ke 1 baris. Filter Non Konsultasi → 1. |
| TC-02 | **Ajukan Pembatalan**. Pilih customer bergantian: Prima Karya Mandiri, Baja Nusantara, Global Inspeksi. | Sebelum customer dipilih, daftar invoice **belum tampil**. Pilihan customer = 6 (Mitra Uji tidak ada karena invoicenya sudah batal), dengan jumlah invoice, mis. "PT Baja Nusantara (1 invoice, 1 terkunci)". Prima: hanya 0412; 0377 (lunas) disembunyikan dengan info "1 invoice customer ini tidak tampil…". Baja: 0431 + 0399 abu-abu "Pernah ditolak di PB-2612-002 … Ajukan Ulang". Global: hanya 0420 abu-abu "Sedang diajukan di PB-2612-001". |
| TC-03 | Customer Baja Nusantara: chip **Non Konsultasi**, lalu **Semua**. Ketik `0431` tanpa Enter, lalu tekan Enter. | Non Konsultasi: hanya 0399 (terkunci). Tanpa Enter: daftar tidak berubah. Setelah Enter: hanya 0431. |
| TC-04 | Customer Prima Karya Mandiri, pilih INV/STM/2026/0412, langsung klik **Ajukan**. | Kartu invoice tampil (SPK-2026-0088 Termin 2, piutang 11.100.000). Ditolak "Belum lengkap", sebutkan Alasan, Bukti komunikasi, Faktur pajak, Pindah ke bulan; field ditandai merah. |
| TC-05 | Isi alasan, pilih file di kedua lampiran, lalu **Tambah file** di keduanya (masing-masing 2 file). Pindah ke **Januari 2027**, tanggal dijurnal 16-12-2026. Hapus kedua faktur, lalu tambah 1 faktur lagi. | Setiap lampiran bisa berisi lebih dari 1 file. Info Actual Plan Tagih 05-11-2026 → 01-01-2027. Jurnal retur 16-12-2026: Dr 4103-01-01 Retur Penjualan 10.000.000; Dr 2104-01-07 Hutang PPN DN 1.100.000; Cr 1102-01-01 Piutang Dagang Usaha 11.100.000; balance. Jurnal asal Cr 4101-01-01 Penjualan Konsultasi. Semua faktur dihapus → kembali belum lengkap. |
| TC-06 | **Ajukan** → konfirmasi. | Nomor **PB-2612-003**, Menunggu Approval, 2 bukti komunikasi + 1 faktur tersimpan. Invoice belum berubah, belum ada jurnal. Badge Approval = 2. |
| TC-07 | Ajukan baru, customer Prima (cek 0412), lalu customer Baja pilih INV/STM/2026/0431 (WAPU). | 0412 terkunci oleh PB-2612-003. Jurnal retur: Dr Retur Penjualan 25.000.000; Dr 2104-01-09 Hutang PPN WAPU 2.750.000; Cr Piutang 25.000.000; Cr 1105-02-01 Uang Muka PPN WAPU 2.750.000. |
| TC-08 | Customer Anugerah Metrologi, pilih INV/VSB/2026/0118 (Non-PKP). | Jurnal retur 2 baris: Dr Retur Penjualan 8.000.000; Cr Piutang 8.000.000. |
| TC-09 | Customer Sinar Kalibrasi Teknik, pilih INV/STM/2026/0407 (Non Konsultasi), isi alasan + lampiran, lalu **Batal**. | Kartu menampilkan penawaran PNK-2026-0031 In House Training. Isian Pindah ke bulan diganti info "Tidak berlaku untuk Non Konsultasi … penawaran PNK-2026-0031". Siap diajukan tanpa bulan. Jurnal asal Cr 4101-02-01 Penjualan In House Training → Retur Penjualan. Batal: tidak tersimpan. |
| TC-10 | Login Direktur. Gear PB-2612-003 → **Review**. Buka lampiran. Klik **Tolak** tanpa alasan. Lalu **Approve**. Buka Daftar Tagihan. | 2 pengajuan menunggu, aksi lewat gear. Review: 3 lampiran, jurnal retur, pindah 05-11-2026 → 01-01-2027 (Januari 2027), pratinjau lampiran. Tolak tanpa alasan ditolak. Approve: invoice **Dibatalkan**, Actual Plan Tagih 01-01-2027 **Uninvoiced**, jurnal **00212-AJV-XII-26** tanggal 16-12-2026 Pending di Jurnal All. Daftar Tagihan SPK-2026-0088 Termin 2: Uninvoiced, 01-01-2027, catatan PB-2612-003. |
| TC-11 | Direktur: Review PB-2612-001 → Tolak dengan alasan. Login Finance: gear PB-2612-001 → **Ajukan Ulang**, tambah 1 bukti komunikasi, Ajukan Ulang. | Status Ditolak dengan alasan. Form Ajukan Ulang: banner alasan, customer dan invoice 0420 tetap (tanpa pilihan customer / daftar invoice), 2 lampiran lama ikut. Setelah diajukan: nomor tetap PB-2612-001, 3 bukti komunikasi, Menunggu Approval, riwayat "Diajukan ulang", tidak ada pengajuan baru. |
| TC-12 | (Simulasi) invoice 0420 menerima pembayaran. Direktur Review PB-2612-001 → Approve. | Peringatan "sudah ada penerimaan sejak diajukan". Approve ditolak; pengajuan tetap Menunggu, invoice tetap aktif. |
| TC-13 | Finance: Lihat Detail PB-2612-002 → **Ajukan Ulang**, ganti faktur, Ajukan Ulang. Direktur: Approve. Buka Daftar Tagihan tab Non Konsultasi. | Detail Ditolak punya tombol Ajukan Ulang. Setelah approve: INV/STM/2026/0399 Dibatalkan, penawaran PNK-2026-0027 **Uninvoiced** (bisa dibuatkan invoice lagi), tanpa pindah bulan. |
| TC-14 | Approval tab **Riwayat**; gear PB-2612-003 → **Lihat Jurnal Retur**. | Riwayat 3 pengajuan tanpa aksi Review. Modal jurnal 3 baris, debit = kredit. |
| TC-15 | **Jurnal All** tab Invoicing, Kategori Transaksi = Pembatalan Invoice. Post 00212-AJV-XII-26. Buka **Report Jurnal All**. | Jurnal retur tampil dengan kategori Pembatalan Invoice; filter → 2 jurnal pending. Setelah posting, Report memuat 00212-AJV-XII-26 dan 00181-AJV-XI-26. |
| TC-16 | **Ringkasan perubahan**, lalu **Reset data**. | Keputusan user (termasuk PB-YYMM-NNN, pilih customer dulu, lampiran banyak) dan 7 pertanyaan terbuka. Reset: kembali 3 pengajuan, 0412 aktif. |

## Khusus implementasi

| ID | Skenario | Hasil yang diharapkan |
|---|---|---|
| TI-01 | Penerimaan Piutang atas invoice dan Approve pembatalan dijalankan bersamaan. | Hanya satu yang lolos; yang lain ditolak karena invoice sudah berubah. |
| TI-02 | Klik Ajukan / Approve dua kali cepat. | Tidak ada pengajuan atau jurnal ganda. |
| TI-03 | Gagal menulis `tr_jurnal` di tengah Approve. | Rollback: invoice tetap aktif, plan tagih / penawaran tidak berubah, status tetap Menunggu. |
| TI-04 | Invoice Konsultasi v3 PKP, WAPU, UMKM Non-PKP, dan invoice Non Konsultasi. | Baris jurnal retur sama dengan jurnal invoice asal di `tr_jurnal`, dibalik, akun penjualan → Retur Penjualan. |
| TI-05 | Approve invoice Konsultasi. | `kons_tr_plan_tagih_detail.tgl_aktual_plan_tagih` = bulan baru (cukup bulan; tanggal tidak dipakai, PB-R-04), `sts_invoice` kembali belum, ada baris riwayat di `kons_tr_actual_plan_tagih`; TOP muncul di Invoicing sebagai Uninvoiced. |
| TI-06 | Approve invoice Non Konsultasi. | Penawaran muncul lagi di List Penawaran Non Konsultasi dan bisa dibuatkan invoice baru. |
| TI-07 | Setelah Approve, buka Monitoring Piutang / Report Piutang. | Invoice yang dibatalkan tidak muncul sebagai piutang (sisa 0 / status Dibatalkan). |
| TI-08 | Upload beberapa file sekaligus, salah satunya .exe atau > 5 MB; Ajukan tanpa lampiran lewat request langsung. | File yang tidak valid ditolak server dengan nama filenya; tanpa lampiran ditolak. |
| TI-09 | Approve lewat request langsung tanpa hak approve / tanpa CSRF. | Ditolak. |
| TI-10 | Nomor PB di pergantian bulan (31-12 → 01-01). | PB-2612-NNN berlanjut; Januari mulai PB-2701-001. |

## Tambahan PB-R-04

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| TC-17 | Lihat daftar pengajuan / Approval Direktur / Daftar Tagihan untuk invoice yang Menunggu Approval | Bertanda **Terkunci untuk penerimaan (PB-…)**; di sistem invoice tidak bisa dipilih di Penerimaan Piutang / Alokasi Penerimaan | |
| TC-18 | Preview jurnal retur dan Jurnal All | Akun **Retur Penjualan** dengan nomor COA ditandai **(COA belum ada)** | |
| TC-19 | Konsultasi: pilih pindah ke bulan | Ditampilkan sebagai **bulan** saja (mis. "bulan Januari 2027"), tanpa tanggal; Daftar Tagihan menampilkan "Bulan Januari 2027" | |
| TC-20 | Approve pembatalan | Pesan dan riwayat menyebut **nomor invoice hangus**; penagihan ulang memakai nomor baru | |
| TC-21 | Isi tanggal dijurnal sebelum tanggal invoice / di bulan lalu | Diterima (tidak ada batas tanggal) | |
| TC-22 | Non Konsultasi: PB-2612-002 (penawaran PNK-2026-0027 berstatus **Close**) → Ajukan Ulang → Direktur Approve | Detail menyebut penawaran Close akan dibuka lagi otomatis; setelah Approve penawaran tidak Close lagi, status Uninvoiced, riwayat "dibuka lagi otomatis"; di sistem invoice batal tidak dihitung sebagai sudah diinvoice | |
| TC-23 | Lihat daftar, detail, dan form pengajuan | Kolom / label **Tgl Diajukan** (otomatis, kapan dikirim) dan **Tgl Dijurnal** (dipilih di form, kapan jurnal retur dicatat); jurnal retur bertanggal Tgl Dijurnal (PB-R-06) | |
