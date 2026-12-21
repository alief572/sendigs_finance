# FR / NFR: Pembatalan Invoice

Sumber: papan tulis `specs/input/Pembatalan Invoice.png` dan keputusan user di [`../requests.md`](../requests.md) PB-R-01..03. Baris bertanda **usulan** belum diputuskan user, dan ikut ditampilkan di mockup supaya bisa dikoreksi.

## Functional Requirements

| ID | Kebutuhan | Rincian | Asal |
|---|---|---|---|
| FR-01 | Dua menu | **Pengajuan Pembatalan Invoice** (grup Invoicing) dan **Approval Pembatalan Invoice** (grup Approval). | PB-R-01 |
| FR-02 | Invoice yang bisa dipilih | Dua jenis, keduanya `tr_invoicing`: **Konsultasi** (`non_kons` = 0) dan **Non Konsultasi** (`non_kons` = 1). Hanya invoice aktif yang **belum ada penerimaan sama sekali** (`saldo_piutang` = nilai piutang awal). Invoice yang sudah dibayar sebagian / lunas tidak tampil, dengan info jumlahnya. | PB-R-01, PB-R-03 (1) |
| FR-02a | Pilih customer dulu | Form tidak langsung menampilkan semua invoice. Pengaju memilih **customer** dulu (hanya customer yang punya invoice belum dibayar; tampil jumlah invoice yang bisa dipilih dan yang terkunci), lalu tampil invoice milik customer itu dengan filter jenis dan pencarian no invoice. Saat Ajukan Ulang, customer dan invoice terkunci. | PB-R-03 (2) |
| FR-03 | 1 pengajuan = 1 invoice, batal penuh | Pilih tepat 1 invoice. Nilai yang dibatalkan = seluruh nilai invoice; tidak ada pembatalan sebagian. | PB-R-01 |
| FR-04 | Isian wajib | Alasan pembatalan; lampiran **bukti komunikasi dengan client**; lampiran **faktur pajak pembatalan (retur)** — **masing-masing bisa lebih dari 1 file, minimal 1**; **tanggal dijurnal** = kapan jurnal retur dicatat (default hari ini, bisa diubah; berbeda dari **tanggal diajukan** yang otomatis, PB-R-06). Konsultasi juga wajib **pindah ke bulan**. Ajukan ditolak dengan daftar isian yang belum lengkap, dan field yang kurang ditandai merah. | PB-R-01, PB-R-02 (3), PB-R-03 (3) |
| FR-05 | Pindah ke bulan | Hanya untuk Konsultasi: bulan baru untuk Actual Plan Tagih TOP invoice tersebut. Non Konsultasi tidak punya plan tagih, jadi isian ini tidak tampil; form menampilkan bahwa invoice bisa dibuat lagi dari Penawaran Non Konsultasinya. | PB-R-01, PB-R-03 (1) |
| FR-06 | Preview | Sebelum Ajukan, tampil jurnal invoice asal berdampingan dengan jurnal retur, serta dampak setelah disetujui (status invoice, jurnal, tagihan). | PB-R-02 (UI/UX) |
| FR-07 | Penomoran | `PB-YYMM-NNN`, YYMM dari tanggal diajukan, urut per bulan. | PB-R-02 (6) |
| FR-08 | Kunci pengajuan ganda | Invoice yang sedang di pengajuan Menunggu Approval tidak bisa diajukan lagi. **Usulan:** invoice dengan pengajuan Ditolak juga tidak bisa dibuat pengajuan baru; pengaju diarahkan ke Ajukan Ulang. | usulan |
| FR-09 | Approval 1 level | **Direktur** membuka Review: **Approve**, atau **Tolak** dengan alasan wajib. | PB-R-01, PB-R-02 (1), PB-R-04 |
| FR-09a | Kunci invoice | Selama pengajuan **Menunggu Approval**, invoice **dikunci**: tidak bisa dipilih di Penerimaan Piutang / Alokasi Penerimaan. Tanda *Terkunci untuk penerimaan (PB-…)* tampil di daftar, approval, detail, dan Daftar Tagihan. Kunci lepas saat ditolak atau disetujui. | PB-R-04 |
| FR-09b | Nomor invoice hangus | Setelah disetujui, nomor invoice yang dibatalkan **hangus** (tidak dipakai lagi); penagihan ulang memakai **nomor invoice baru**. | PB-R-04 |
| FR-10 | Approve | Cek ulang invoice masih belum ada penerimaan; kalau sudah, Approve ditolak. Setelah lolos, dalam satu transaksi: (a) jurnal retur ke `tr_jurnal` status Pending, bertanggal tanggal dijurnal; (b) invoice berstatus Dibatalkan, sisa piutang 0; (c) Konsultasi: `kons_tr_plan_tagih_detail.tgl_aktual_plan_tagih` = bulan baru, `sts_invoice` kembali belum, riwayat dicatat di `kons_tr_actual_plan_tagih`; Non Konsultasi: **usulan** Penawaran Non Konsultasi tetap terbuka sehingga invoice bisa dibuat lagi; (d) status Disetujui. | PB-R-01 |
| FR-11 | Jurnal retur | Sama dengan kondisi jurnal invoice, dibalik, dan akun penjualan invoice (Konsultasi / In House Training / Public Training / HSE Pengujian) diganti Retur Penjualan. PKP: Dr Retur Penjualan / Dr Hutang PPN / Cr Piutang. WAPU: Dr Retur Penjualan / Dr Hutang PPN WAPU / Cr Piutang / Cr Uang Muka PPN WAPU. Non-PKP: Dr Retur Penjualan / Cr Piutang. COA Retur Penjualan menyusul (mockup: contoh). | PB-R-01, PB-R-02 (4, 5) |
| FR-12 | Ajukan ulang | Pengajuan Ditolak bisa diajukan ulang dari gear atau dari detail. Alasan penolakan tampil di atas form. Customer dan invoice tidak bisa diganti; alasan, lampiran (tambah / hapus file), bulan, dan tanggal jurnal bisa diubah. **Usulan:** nomor pengajuan tetap, status kembali Menunggu Approval, riwayat tercatat. | PB-R-02 (2), usulan |
| FR-13 | Daftar & detail | Kartu status (Menunggu / Ditolak / Disetujui, jumlah dan nilai) yang bisa diklik untuk menyaring. Filter Bulan, Company, Jenis Invoice, Status, Cari (Enter). **Setiap aksi di baris lewat gear**: Lihat Detail, Ajukan Ulang (Ditolak), Lihat Jurnal Retur (Disetujui), Review (approver). Detail: ringkasan, timeline, alasan, lampiran (pratinjau), penagihan ulang, jurnal asal vs retur, riwayat. | PB-R-02 (UI/UX, gear) |
| FR-14 | Jurnal All | **Usulan:** jurnal retur tampil di tab **Invoicing** dengan Kategori Transaksi *Pembatalan Invoice* (pola Penghapusan Piutang), lalu diposting Accounting. | usulan |

## Non-Functional Requirements

| ID | Kategori | Kebutuhan |
|---|---|---|
| NFR-01 | Atomik | Ajukan, Ajukan Ulang, Tolak, dan Approve masing-masing satu transaksi DB. Approve me-rollback jurnal, status invoice, plan tagih / penawaran, dan status pengajuan bila salah satu gagal. |
| NFR-02 | Konsistensi | Approve membaca ulang invoice dengan lock baris (`FOR UPDATE`), lock yang sama dengan Penerimaan Piutang / Penerimaan, supaya penerimaan dan pembatalan atas invoice yang sama tidak lolos bersamaan. |
| NFR-03 | Idempoten | Simpan dan Approve memakai token request; klik ganda tidak membuat 2 pengajuan atau 2 jurnal. |
| NFR-04 | Keamanan | Hak akses read / create / approve per menu. Endpoint ubah data hanya POST dengan CSRF. |
| NFR-05 | Jurnal balance | Debit = kredit sebelum disimpan. Baris jurnal retur diturunkan dari baris jurnal invoice asal (bukan dihitung ulang dari input user). |
| NFR-06 | Lampiran | Setiap jenis lampiran minimal 1 file, boleh banyak. Divalidasi di server per file (ekstensi PDF/JPG/PNG, maks 5 MB), disimpan dengan nama acak, diunduh lewat controller berhak akses. |
| NFR-07 | Tampilan | Mengikuti tampilan sistem (AdminLTE, gear, number-divider). Form bertahap dengan stepper dan daftar isian yang belum lengkap. Responsif di laptop. |
| NFR-08 | Jejak | Setiap aksi (Diajukan, Ditolak, Diajukan ulang, Disetujui) tercatat dengan user dan waktu. |

## Perubahan data (usulan)

Lihat [`erd-pembatalan-invoice.drawio`](erd-pembatalan-invoice.drawio). Nama tabel masih usulan.

| Tabel | Isi |
|---|---|
| `tr_pembatalan_invoice` (baru) | no_doc (PB-YYMM-NNN), tgl_pengajuan, non_kons (0 Konsultasi / 1 Non Konsultasi), id_invoice, no_invoice, id_company, nm_customer, nilai_dpp, nilai_ppn, nilai_piutang, tipe_pajak, alasan, pindah_bulan (YYYY-MM, Konsultasi), tgl_jurnal_retur, status (PENDING / REJECTED / APPROVED), reject_note, created/approved by/at, no_jurnal, tgl_plan_tagih_lama, request_token |
| `tr_pembatalan_invoice_file` (baru) | id_header, jenis (BUKTI_KOMUNIKASI / FAKTUR_PEMBATALAN), file_name, file_path, uploaded_by/at — banyak file per jenis |
| `tr_pembatalan_invoice_log` (baru) | id_header, aksi, catatan, user, created_at |
| `tr_invoicing` (ubah) | Penanda batal (mis. `sts_batal`, `id_pembatalan`); `saldo_piutang` = 0 saat Approve |
| `kons_tr_plan_tagih_detail` (ada) | `tgl_aktual_plan_tagih` = bulan baru, `sts_invoice` kembali belum |
| `kons_tr_actual_plan_tagih` (ada) | Baris riwayat perpindahan tanggal (sumber: pembatalan invoice) |
| `kons_tr_penawaran_non_konsultasi` (ada) | Non Konsultasi (PB-R-05): saat Approve, bila `sts_close` = 1 diubah otomatis menjadi 0 (dibuka lagi) agar invoice baru bisa dibuat; perhitungan nilai sudah diinvoice (`SUM(tr_invoicing.total_nominal)` per `id_penawaran`, `Invoice_consulting_service::non_consulting_source`) mengecualikan invoice yang dibatalkan. |
| `tr_jurnal` (ada) | Jurnal retur, jenis transaksi *Pembatalan Invoice* |

## Perlu dikonfirmasi

Sudah dijawab (PB-R-04): approver Direktur; COA Retur Penjualan belum ada (ditandai); invoice dikunci selama Menunggu Approval; tanggal jurnal retur tanpa batas; Actual Plan Tagih baru cukup bulan; nomor invoice baru, nomor lama hangus.

Sudah dijawab (PB-R-05): penawaran Non Konsultasi yang sudah di-close dibuka lagi otomatis saat pembatalan disetujui. Tidak ada pertanyaan terbuka.
