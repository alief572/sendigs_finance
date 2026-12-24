# RFQ (Request for Quotation) dan Metode Pembelian

Folder untuk proses **sebelum PO**: PR yang sudah disetujui → **Metode Pembelian** (dipilih Purchasing) → **RFQ** (khusus metode PO) → **Perbandingan Penawaran** → **Approval Pemilihan** (Management / Direktur) → Create PO. Termasuk **Master Supplier** dan **penilaian supplier**.

Dipisah dari `specs/docs/po` pada 24-Dec-2026 (PO-R-78) supaya prosedur, FR / NFR, dan dokumentasi RFQ dan PO jelas batasnya. Proses sesudah Create PO (Approval PO, Receive Invoice, Incoming, Payment, jurnal) ada di [`../po/`](../po/README.md).

## Isi folder

| File | Isi |
|---|---|
| [`fr-nfr-rfq.md`](fr-nfr-rfq.md) | Functional & non-functional requirements: Metode Pembelian, Master Supplier & penilaian, Buat / kirim RFQ, catat harga, tutup penawaran, perbandingan, approval pemilihan, ke Create PO; usulan perubahan data |
| `prosedur-rfq.xlsx` (generator [`build_prosedur_rfq.py`](build_prosedur_rfq.py)) | Prosedur RFQ: A. Konsep, B. Langkah **R0** (pilih metode) – **R7** (Create PO), C. Status RFQ, D. Arti istilah, sheet Pertanyaan Terbuka. `py specs/docs/rfq/build_prosedur_rfq.py` |
| [`test-case-rfq.md`](test-case-rfq.md) | Test case step by step: Case RFQ-1 (Metode Pembelian) s.d. RFQ-7 (pemenang per item) |
| `erd-rfq.drawio`, `flow-rfq.drawio` (generator [`build_diagrams.py`](build_diagrams.py)) | ERD to-be (tabel RFQ, supplier, rekening, penilaian, kolom metode di PR) dan flow swimlane Purchasing / Supplier / Sistem / Management. `py specs/docs/rfq/build_diagrams.py` |
| Mockup | **Satu mockup bersama** dengan PO: [`../po/index.html`](../po/index.html), menu Purchase → Metode Pembelian, RFQ, Perbandingan Penawaran, Approval Pemilihan, dan Master Data → Master Supplier. Smoke test: `node specs/docs/po/smoke-test.js` |

## Aturan utama

1. **RFQ hanya untuk PR dengan metode pembelian PO.** Metode dipilih **Purchasing** di menu **Metode Pembelian** yang tampilan dan prosesnya **sama dengan sistem** (daftar + form Add: pilih PO / NON PO / Cash / Direct Payment + Category, centang PR, Create; PO-R-82). NON PO = Kasbon, Pembelian Cash = Direct Payment; keduanya tidak lewat RFQ. Metode tidak bisa diubah setelah disimpan.
2. **Wajib RFQ** untuk semua PR metode PO, tanpa batas nominal. Pengecualian: **penunjukan langsung** di Create PO dengan alasan wajib.
3. **1 RFQ** = item dari satu atau beberapa PR **satu jenis**, supplier dipilih **sekali** untuk semua item. Nomor **RFQ-YYMM-NNN**, sub nomor -001, -002 per supplier.
4. Supplier tidak login. **Purchasing mencatat harga dari supplier** (surat penawaran email / WA) dan meng-upload filenya.
5. Pemenang dipilih **per item** (boleh beda supplier). Purchasing mengusulkan, **Management / Direktur** memutuskan (Approve / Pilih supplier lain dengan alasan / Reject).
6. Create PO **per supplier pemenang**; RFQ selesai (PO Dibuat) setelah semua pemenang punya PO.
7. Master Supplier dikelola **Purchasing** tanpa pengecekan Finance; penilaian supplier oleh Purchasing kapan saja (1 skor 1–5 + catatan).
8. RFQ tidak membentuk jurnal.

## Keputusan user

Riwayat lengkap keputusan RFQ (PO-R-48 s.d. PO-R-75) ada di tabel keputusan [`../po/README.md`](../po/README.md) bagian 4, karena dulu RFQ dibahas di folder PO. Ringkasan per topik:

| Topik | Keputusan | Asal |
|---|---|---|
| RFQ sebelum PO | Wajib + pengecualian penunjukan langsung, per RFQ, approval pemilihan terpisah dari Approval PO, tanpa minimal supplier | PO-R-48 |
| Master Supplier | Supplier wajib dari master, field PKP / NPWP / aktif / jenis; tanpa bidang; rekening lebih dari 1 | PO-R-49, PO-R-70 |
| TOP penawaran | Terstruktur (DP / Progress + %), disalin ke PO | PO-R-51 |
| Tab RFQ, tidak menawar, tutup / buka kembali | Detail RFQ: Penawaran & Pemilihan; tidak menawar beralasan; buka kembali sebelum approval | PO-R-52 |
| E-commerce | 1 supplier E-COMMERCE, harga tayang + link + screenshot, TOP DP 100%, tanpa platform / toko | PO-R-55, 56, 63 |
| Ongkir, lead time, berlaku s.d., file, spesifikasi | Dicatat per penawaran, ikut ke perbandingan / PO | PO-R-57, 58, 59 |
| Purchasing usul, approver putuskan | Approver boleh Pilih supplier lain dengan alasan | PO-R-60 |
| Buat RFQ | Pop-up pilih item PR (multi PR satu jenis) → supplier dipilih sekali → 1 RFQ; tanpa batas penawaran | PO-R-61, 70, 71, 72 |
| Penilaian supplier | Skor 1–5 + catatan, tampil saat memilih supplier | PO-R-64, 65 |
| Menu terpisah | RFQ dan Perbandingan Penawaran jadi menu terpisah | PO-R-68 |
| Pemenang per item | Cross supplier, Create PO per supplier pemenang | PO-R-73 |
| Istilah | "PIC RFQ dan tabel perbandingan"; "Catat harga dari supplier"; prosedur RFQ terpisah | PO-R-74, 75 |
| PIC RFQ & kode supplier (24-Dec-2026) | PIC RFQ dan tabel perbandingan teks bebas; kode supplier SUP-NNN | PO-R-80 |
| Metode Pembelian ikut sistem (24-Dec-2026) | Tampilan dan proses menu Metode Pembelian disamakan dengan sistem (`pr_new.php`, `add_rfq.php`, `save_rfq`); metode tidak bisa diubah setelah disimpan | PO-R-82 |
| **Metode Pembelian & lingkup RFQ** (24-Dec-2026) | RFQ hanya untuk metode PO; metode dipilih Purchasing (menu Metode Pembelian di mockup); wajib RFQ tanpa batas nominal; approver Management / Direktur; nomor RFQ-YYMM-NNN; Master Supplier oleh Purchasing tanpa cek Finance; penilaian bebas oleh Purchasing; dokumentasi RFQ dipisah ke folder ini | PO-R-78 |

## Sistem sekarang (as-is)

Modul `metode_pembelian` (origin/development): PR dicentang untuk RFQ (`tran_pr_detail.checklist`), RFQ di `tran_rfq_header` / `tran_rfq_detail`, lalu perbandingan dan pengajuan sebelum `tran_po_header`. Metode non PO masuk `tran_non_po_header`. Supplier di `new_supplier`. Jalur PO yang dipakai sehari-hari sekarang adalah modul `purchase_order` (lihat `../po/README.md` bagian 2).

## Pertanyaan terbuka (diisi user)

Tidak ada. Sudah dijawab (24-Dec-2026, PO-R-80): PIC RFQ dan tabel perbandingan = **teks bebas**; kode supplier = **SUP-NNN**.
