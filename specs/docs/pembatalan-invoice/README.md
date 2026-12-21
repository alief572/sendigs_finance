# Pembatalan Invoice (to-be, PB-R-01..03)

Finance memilih **customer**, lalu mengajukan pembatalan **1 invoice yang belum ada penerimaan sama sekali**. Jenis invoice di sistem hanya dua, keduanya di `tr_invoicing`: **Konsultasi** (`non_kons` = 0, dari plan tagih SPK) dan **Non Konsultasi** (`non_kons` = 1, dari Penawaran Non Konsultasi). Pembatalan selalu penuh. Approver menyetujui atau menolak. Pengajuan yang ditolak bisa diajukan ulang. Saat disetujui:

- Terbentuk **jurnal retur**: sama dengan jurnal invoicenya tapi dibalik, dan akun penjualan diganti **Retur Penjualan**.
- Invoice berstatus **Dibatalkan**, sisa piutangnya 0.
- Tagihannya kembali **Uninvoiced**:
  - Konsultasi: tanggal di **Actual Plan Tagih** pindah ke bulan yang dipilih.
  - Non Konsultasi: tidak punya plan tagih, jadi tanpa pindah bulan; invoice bisa dibuat lagi dari **Penawaran Non Konsultasi**.

Konsep dari papan tulis [`specs/input/Pembatalan Invoice.png`](../../input/Pembatalan%20Invoice.png). Keputusan user ada di [`../requests.md`](../requests.md) PB-R-01..03.

## Isi folder

| File | Isi |
|---|---|
| `index.html` | Mockup dengan tampilan sistem (CSS dari `../penghapusan-piutang/index.html`). Halaman: Invoicing › **Pengajuan Pembatalan Invoice** (kartu status, filter, daftar, aksi lewat **gear**), form 4 langkah (pilih **customer dulu** lalu invoicenya, alasan & 2 jenis lampiran yang masing-masing **bisa lebih dari 1 file**, pindah bulan & tanggal jurnal, preview jurnal asal vs retur + dampak), detail, Approval › **Approval Pembatalan Invoice** (review, Approve / Tolak), Invoicing › Daftar Tagihan (cek dampak ke Actual Plan Tagih / Penawaran Non Konsultasi), Jurnal All / Report Jurnal All (tab Invoicing, Kategori Transaksi). Ganti peran di **Login sebagai**. Keputusan dan pertanyaan terbuka ada di *Ringkasan perubahan* |
| `smoke-test.js` | Smoke test jsdom (67 cek). `node specs/docs/pembatalan-invoice/smoke-test.js` (set `JSDOM_PATH` bila jsdom tidak terpasang) |
| `test-case.md` | TC-01..16 (mockup dan sistem), TI-01..10 (khusus implementasi) |
| `fr-nfr-pembatalan-invoice.md` | FR-01..15, NFR-01..08, usulan perubahan data, hal yang perlu dikonfirmasi |
| `erd-pembatalan-invoice.drawio` | ERD: tabel baru `tr_pembatalan_invoice` (+ `_file`, `_log`) dan relasinya ke `tr_invoicing`, `kons_tr_plan_tagih_detail`, `kons_tr_actual_plan_tagih`, `kons_tr_penawaran_non_konsultasi`, `tr_jurnal` |
| `flow-pembatalan-invoice.drawio` | Flow proses: Finance, Sistem, Direktur (approver), Accounting |
| `build_diagrams.py` | Generator kedua diagram (`py build_diagrams.py`). Memakai helper dari `../expense-report-pajak/build_diagrams.py` |

## Jurnal retur

Jurnal invoice asal mengikuti `Invoice_consulting::journal()`. Akun penjualan mengikuti invoicenya (Penjualan Konsultasi, In House Training, Public Training & Seminar, HSE Pengujian). Jurnal retur adalah kebalikannya, dengan akun penjualan diganti Retur Penjualan:

| Pajak invoice | Jurnal invoice (ada) | Jurnal retur (baru) |
|---|---|---|
| PKP | Dr Piutang / Cr Hutang PPN / Cr Penjualan | Dr **Retur Penjualan** (DPP) / Dr Hutang PPN (PPN) / Cr Piutang (DPP + PPN) |
| WAPU | Dr Uang Muka PPN WAPU / Dr Piutang / Cr Hutang PPN WAPU / Cr Penjualan | Dr **Retur Penjualan** (DPP) / Dr Hutang PPN WAPU (PPN) / Cr Piutang (DPP) / Cr Uang Muka PPN WAPU (PPN) |
| Non-PKP | Dr Piutang / Cr Penjualan | Dr **Retur Penjualan** (DPP) / Cr Piutang (DPP) |

**Tgl Diajukan** = kapan pengajuan dikirim (otomatis). **Tgl Dijurnal** = kapan jurnal retur dicatat, dipilih di form (default hari ini, tanpa batas; PB-R-04, PB-R-06); jurnal dibentuk saat Direktur approve tetapi bertanggal Tgl Dijurnal. COA **Retur Penjualan** belum dibuat Finance: nama akunnya Retur Penjualan, nomornya ditandai **(COA belum ada)** di mockup. Kode COA lain di mockup hanya contoh.

## "Belum dibayar"

| Jenis | Sumber | Syarat bisa dibatalkan |
|---|---|---|
| Konsultasi | `tr_invoicing` (`non_kons` = 0) | `saldo_piutang` = nilai piutang awal (`total_akhir_jurnal`), tidak ada penerimaan / alokasi |
| Non Konsultasi | `tr_invoicing` (`non_kons` = 1) | sama |

Syarat ini dicek saat memilih invoice dan dicek ulang saat Approve.

## Keputusan PB-R-04 (2026-12-18)

| Pertanyaan | Jawaban user |
|---|---|
| Approver | **Direktur** (Finance mengajukan, Direktur menyetujui / menolak) |
| COA Retur Penjualan | Belum ada dari Finance. Nama akun **Retur Penjualan**, nomor ditandai *(COA belum ada)* |
| Invoice selama Menunggu Approval | **Dikunci**: tidak bisa penerimaan (Penerimaan Piutang / Alokasi Penerimaan). Di mockup bertanda *Terkunci untuk penerimaan* di daftar, approval, detail, dan Daftar Tagihan |
| Batas tanggal jurnal retur | **Tidak ada batas** |
| Actual Plan Tagih baru (Konsultasi) | **Cukup bulan**, tanpa tanggal |
| Nomor invoice saat ditagih ulang | **Nomor baru**; nomor invoice yang dibatalkan **hangus** |

## Perlu dikonfirmasi (diisi user)

Tidak ada lagi. **PB-R-05 (18-12):** Non Konsultasi: saat pembatalan disetujui, Penawaran Non Konsultasi yang sudah ditutup (`sts_close` = 1) **dibuka lagi otomatis** (`sts_close` = 0) supaya bisa ditagih ulang dengan nomor baru; nilai "sudah diinvoice" penawaran (`SUM(tr_invoicing.total_nominal)` per `id_penawaran`) harus **mengecualikan invoice yang dibatalkan**. Contoh di mockup: PNK-2026-0027.

Smoke test 67 cek. Tanggal hari ini di mockup: 17-Dec-2026. Data invoice, customer, dan COA hanya contoh.
