# FR / NFR: Jalur PO (Create PO s.d. Payment)

Lingkup: mulai dari **Create PO** (dari RFQ yang disetujui atau penunjukan langsung) sampai Approval PO, Receive Invoice DP / Umum, Incoming, Request Payment, Payment, Close PO, dan jurnalnya. Proses sebelumnya (Metode Pembelian, RFQ, Perbandingan, Approval Pemilihan, Master Supplier) ada di [`../rfq/fr-nfr-rfq.md`](../rfq/fr-nfr-rfq.md).

Sumber: keputusan user di [`README.md`](README.md) bagian 4 dan [`../requests.md`](../requests.md) (PO-R-02 s.d. PO-R-79), mockup [`index.html`](index.html) + [`request-payment.html`](request-payment.html), prosedur `prosedur-po.xlsx`. Prinsip PO-R-06: **ikuti sistem sekarang** (modul `purchase_order` → `approval_po` → `purchase_order_payment` → Request Payment), yang diperbaiki terutama **jurnal dan urutan alur**.

## Functional Requirements

### A. Create PO dan Approval PO

| ID | Kebutuhan | Rincian | Asal |
|---|---|---|---|
| FR-PO-01 | Sumber PO | Hanya PR dengan **metode pembelian PO** (FR-RFQ-03). Dua jalan: (a) **dari RFQ yang disetujui**, PO per supplier pemenang dengan supplier, harga, spesifikasi, TOP, file penawaran, ongkir terisi; (b) **penunjukan langsung** tanpa RFQ, alasan wajib (tampil di Approval PO dan View PO). PR yang sedang RFQ terkunci. | PO-R-48, PO-R-54, PO-R-78 |
| FR-PO-02 | Pilih PR | Langkah 1 Create PO = pilih PR (seperti `index_pr` sistem): boleh lebih dari 1 PR, **1 PO = 1 jenis PR** (Departemen / Stok / Asset), status PR Outstanding / Partial sebagai riwayat. Nomor PR mengikuti sistem: PR+yymm+5 (Stok), PRN+yymm+4 (Departemen), PRA+yy+4 (Asset). | PO-R-12, PO-R-31, PO-R-77 |
| FR-PO-03 | Pengambilan PR | Wajib pilih **Penuh / Partial**; PO Qty boleh sebagian dari sisa PR. | PO-R-12, PO-R-17 |
| FR-PO-04 | Supplier & rekening | Supplier dari Master Supplier aktif (tanpa input manual), rekening tujuan default rekening utama, bisa dipilih bila lebih dari 1. Penilaian supplier tampil. | PO-R-49, PO-R-70 |
| FR-PO-05 | Harga | Unit Price ditarik dari harga PR (atau harga penawaran pemenang), bisa diedit, selisih terhadap harga PR ditampilkan. | PO-R-24 |
| FR-PO-06 | PPN | Mengikuti status PKP supplier: PKP → PPN 11%; non-PKP → tanpa PPN. | PO-R-33 |
| FR-PO-07 | Ongkos kirim | Opsional, tidak boleh minus, menjadi item **Ongkos kirim** di PO (ikut Incoming, Receive Invoice, Print PO). Jurnal ikut akun debit item (Biaya / Persediaan / Aset, bagian harga perolehan) dan PPN Masukan 1050-40-6 yang sama, PPN ikut status PKP supplier; tanpa COA / akun PPN ongkir tersendiri. | PO-R-57, PO-R-81 |
| FR-PO-08 | TOP | Group hanya **DP** (dibayar sebelum Incoming) dan **Progress** (dibayar setelah Incoming); Retensi tidak dipakai. Total 100%. Full sebelum Incoming = DP 100%; full setelah = Progress 100%. DP bertahap = beberapa termin DP. | PO-R-08, PO-R-09, PO-R-18 |
| FR-PO-09 | Lampiran PO | Multi file png / jpg / pdf. Tanpa Local / Import, tanpa Delivery Date. | PO-R-14, PO-R-25 |
| FR-PO-10 | Approval PO | **Dept Head Finance**: Approve, atau Reject dengan alasan (PO bisa direvisi). Approval menampilkan sumber RFQ / alasan penunjukan langsung. | PO-R-28 |
| FR-PO-11 | Print & Email PO | Hanya PO Approved: Print PO (template, PDF) dan Kirim Email ke email master supplier dengan lampiran PDF; riwayat kirim tercatat. | PO-R-45 |
| FR-PO-12 | Daftar PO | Kolom No PR, No PO, Tgl PO, Nilai PO, Keterangan, Status pola progress PR (titik, tahap, badge Menunggu… / Ditolak / Lunas / Closed); tahap DP tidak digambar bila tanpa DP. Aksi lewat gear. | PO-R-14, PO-R-20 |

### B. Receive Invoice dan Incoming

| ID | Kebutuhan | Rincian | Asal |
|---|---|---|---|
| FR-PO-13 | Receive Invoice DP | Tab Invoice DP, per termin DP, ditagih **penuh** sesuai % termin (tanpa Partial). Isi nomor invoice, Faktur Pajak (wajib bila PKP), rekening. Nomor **RI-YYYY-MM-NNNNNN**. Otomatis masuk Request Payment kategori PO ("Pembayaran DP : PO-… (supplier)"). Sub-tab Belum ditagih / Sudah ditagih. | PO-R-07, PO-R-18, PO-R-27, PO-R-38 |
| FR-PO-14 | Syarat Incoming | Incoming baru bisa setelah **semua termin DP** di-Receive Invoice. DP belum dibayar hanya peringatan. | PO-R-22 |
| FR-PO-15 | Incoming | Diinput **Purchasing**: pilih supplier → centang satu atau beberapa PO (supplier sama, **tanpa DP**; PO ber-DP = 1 Incoming 1 PO) → PIC, dokumen penerimaan (Surat Jalan / BAST) → per PO pilih **Penuh / Partial ke-n** → isi diterima (barang: qty; jasa: qty = % = Rp saling mengisi). 1 nomor Incoming, jurnal **per PO**. | PO-R-10, PO-R-17, PO-R-30, PO-R-34, PO-R-42, PO-R-43 |
| FR-PO-16 | Receive Invoice Umum | Tab Invoice Umum: **1 Receive Invoice = tepat 1 Incoming**, semua PO di dalamnya ditagih sekaligus, jurnal per PO. Per PO pilih potong DP **Proporsional** (default, % DP × nilai ditagih) atau **Full** (seluruh sisa DP); tagihan terakhir otomatis Full. Tanpa kurs. Sub-tab Belum ditagih / Sudah ditagih. | PO-R-07, PO-R-36, PO-R-46, PO-R-47 |
| FR-PO-17 | DP 100% | Incoming langsung memotong Uang Muka habis (Unbill 0), tidak perlu Receive Invoice Umum. | PO-R-47 |

### C. Pembayaran, Close PO, jurnal

| ID | Kebutuhan | Rincian | Asal |
|---|---|---|---|
| FR-PO-18 | Request Payment PO | RI- masuk Request Payment kategori PO (konsep Request Payment baru) → Approval Request Payment (Dept Head Finance) → transfer (Direktur) → Payment List. PPN dari Receive Invoice tercentang otomatis dan **terkunci**; **PPh 23 dinamis** dicentang Finance tiap pembayaran (2% × DPP pembayaran itu). Admin bank mengikuti Prosedur Pembayaran (V1–V3). | PO-R-05, PO-R-10, PO-R-31, PO-R-32 |
| FR-PO-19 | Close PO | Purchasing, alasan wajib. **Ditolak selama PO masih punya sisa Uang Muka 1050-30-1** (DP sudah ditagih / dibayar tetapi belum terpotong habis); pesan menampilkan sisa DP. | PO-R-28, PO-R-79 |
| FR-PO-20 | Jurnal | PO1 RI DP: Dr Uang Muka 1050-30-1 + Dr PPN 1050-40-6 / Cr Hutang 2010-10-0. PO2 Payment DP: Dr Hutang / Cr Hutang PPh, Bank. PO3 Incoming: Dr Biaya (PR Dept) / Persediaan 1070-10-8 (PR Stok) / Aset (PR Asset) / Cr Hutang Belum Ditagih 2010-10-2 sebesar **nilai diterima** (DP 100%: Cr Uang Muka). PO4 RI Umum: Dr Unbill + Dr PPN / Cr Uang Muka (potong DP) / Cr Hutang. PO5 Payment: Dr Hutang / Cr Hutang PPh, Bank (tanpa baris PPN). Contoh per case E1–E5 di `prosedur-po.xlsx`. | PO-R-06, PO-R-07, PO-R-79 |
| FR-PO-21 | Jurnal All | Jurnal masuk Jurnal All card **PO** (RI DP, Incoming, RI Umum; Payment PO di card Pembayaran), 1 transaksi per PO untuk Incoming, status belum posting → posting ke accounting; Report Jurnal All. | PO-R-37, PO-R-43 |

## Non-Functional Requirements

| ID | Kategori | Kebutuhan |
|---|---|---|
| NFR-PO-01 | Jurnal balance | Debit = kredit sebelum disimpan. Kontrol: setelah semua langkah, Uang Muka, Hutang Belum Ditagih, dan Hutang Usaha per PO = 0. |
| NFR-PO-02 | Atomik | Simpan PO, Incoming (semua PO di dalamnya + jurnal per PO), Receive Invoice (+ dokumen Request Payment + jurnal), dan Payment masing-masing satu transaksi DB. |
| NFR-PO-03 | Konsistensi | Server mengecek ulang sisa qty PR, sisa nilai PO yang belum diterima, termin DP sudah di-RI sebelum Incoming, Incoming belum ditagih sebelum RI Umum, dan sisa Uang Muka sebelum Close PO (lock baris PO). |
| NFR-PO-04 | Idempoten | Token request untuk Simpan PO / Incoming / Receive Invoice / Payment, supaya klik ganda tidak membuat nomor atau jurnal ganda. |
| NFR-PO-05 | Pemisahan tugas | Pembuat PO tidak meng-approve PO-nya sendiri; Receive Invoice oleh Staff Finance, bukan Purchasing. |
| NFR-PO-06 | Lampiran | Lampiran PO, dokumen penerimaan, dan faktur divalidasi di server (pdf / jpg / png), disimpan dengan nama acak, diunduh lewat controller berhak akses. |
| NFR-PO-07 | Keamanan & tampilan | Hak akses per menu, POST + CSRF untuk ubah data. Tampilan mengikuti sistem (AdminLTE, gear per baris). |

## Perubahan data (usulan)

Lihat [`erd-po.drawio`](erd-po.drawio). Kolom / tabel bertanda BARU masih usulan, ditentukan IT.

| Tabel | Perubahan |
|---|---|
| `tran_po_header` (ada) | + id_rfq, alasan penunjukan langsung, rekening tujuan, ppn ikut PKP, ongkir (atau item ongkir di detail), lampiran (tabel file), mode pengambilan PR (Penuh / Partial), riwayat email |
| `tr_top_po` (ada) | Group hanya DP (75) dan Progress (76); Retensi (98) tidak dipakai untuk PO baru |
| Incoming (`incoming_departemen` / `incoming_stok` / `incoming_asset`, ada) | Boleh beberapa PO per nomor Incoming (baris per PO), jenis penerimaan Penuh / Partial ke-n, nilai diterima, jurnal per PO sebesar nilai diterima (memperbaiki jurnal nilai PO penuh) |
| Receive Invoice (`purchase_order_payment`, ada) | Nomor RI-YYYY-MM-NNNNNN; jenis DP / Umum; RI Umum terikat tepat 1 Incoming; per PO: mode potong DP (Proporsional / Full), nilai potong DP, PPN, faktur |
| `tr_jurnal` (ada) | Jurnal PO1–PO5, jenis transaksi PO (card PO di Jurnal All) |

## Perlu dikonfirmasi

Sudah dijawab: PIC (PO-R-28), PPh 23 dinamis (PO-R-32), PPN ikut PKP (PO-R-33), PR beda jenis tidak boleh digabung & admin bank ikut Prosedur Pembayaran (PO-R-31), Close PO ditolak bila masih ada sisa Uang Muka (PO-R-79).

COA debit Incoming untuk PR Departemen (Biaya) dan PR Asset (Aset) **disetting manual** nanti (PO-R-80); sistem sekarang selalu 1070-10-8. Ongkos kirim ikut akun debit item (Biaya / Persediaan / Aset, bagian harga perolehan) dan PPN Masukan 1050-40-6 yang sama, PPN ikut status PKP supplier; tanpa COA / akun PPN ongkir tersendiri (PO-R-81). Tidak ada pertanyaan terbuka.
