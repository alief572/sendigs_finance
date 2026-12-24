# FR / NFR: Metode Pembelian, RFQ, Master Supplier

Lingkup: dari PR yang sudah disetujui sampai supplier pemenang diputuskan dan diteruskan ke Create PO. Proses sesudahnya (PO, Incoming, Receive Invoice, Payment, jurnal) ada di [`../po/fr-nfr-po.md`](../po/fr-nfr-po.md).

Sumber: keputusan user di [`../requests.md`](../requests.md) dan [`../po/README.md`](../po/README.md) (PO-R-48 s.d. PO-R-78), mockup [`../po/index.html`](../po/index.html). Kode **Asal** merujuk ke nomor permintaan itu. RFQ **tidak membentuk jurnal**.

## Functional Requirements

### A. Metode Pembelian

| ID | Kebutuhan | Rincian | Asal |
|---|---|---|---|
| FR-RFQ-01 | Daftar Metode Pembelian (ikut sistem) | Tampilan sama dengan menu **Metode Pembelian** di sistem (`metode_pembelian/pr`, `pr_new.php`): judul *Pembelian Non-Material & Jasa >> Metode Pembelian*, tombol **Add**, filter Category (All Category / Material / Stok / Departemen), tabel PR yang **sudah** punya metode: #, No PR, Tgl PR, Departemen, Category (badge), Nominal, Metode Pembelian (badge **PO** / **NON PO** / **Pembelian Cash**), By, Date, tombol detail (mata → Name Barang, Qty, Tgl Dibutuhkan). | PO-R-82 |
| FR-RFQ-02 | Form Add (ikut sistem) | Seperti `add_rfq.php` + `save_rfq`: pilih **Metode Pembelian** (Select Type / PO / NON PO / Cash / Direct Payment) dan **Category** (Material / Stok / Departemen / Asset), lalu centang satu atau beberapa PR yang **belum** punya metode (kolom No PR, Tanggal PR, Material Name, Category, Nominal, Dibutuhkan, Request By, Request Date, Document) → **Create** → konfirmasi *Are you sure?* → *PO PR Grouping Success!* / *Non PO PR Grouping Success!*. Validasi: *Jenis Pembelian Not Select*, *Category Not Select*, *Checklist Minimal One Component*. Dilakukan **Purchasing**. Kode sistem: PO = 1, NON PO (Kasbon) = 2, Cash / Direct Payment = 3 (otomatis masuk `tr_pr_non_po`). | PO-R-78, PO-R-82 |
| FR-RFQ-03 | RFQ hanya untuk metode PO | Hanya PR dengan metode **PO** yang muncul di Buat RFQ dan Create PO (sistem sudah memfilter `metode_pembelian = 1` di Create PO). PR NON PO (Kasbon) / Cash (Direct Payment) diproses di menunya masing-masing dan **tidak** lewat RFQ maupun PO. PR yang metodenya belum dipilih tidak muncul di mana pun. | PO-R-78 |
| FR-RFQ-04 | Metode tidak bisa diubah | Seperti sistem: setelah disimpan, PR hilang dari daftar Add sehingga metodenya tidak bisa diubah lagi (aturan "bisa diubah sebelum RFQ" dari PO-R-78 dibatalkan karena mengikuti sistem). | PO-R-82 |
| FR-RFQ-04a | Badge menu | Badge di menu = jumlah PR yang sudah disetujui tetapi belum punya metode (usulan mockup; sistem tidak punya badge). | PO-R-82 (usulan) |

### B. Master Supplier dan penilaian

| ID | Kebutuhan | Rincian | Asal |
|---|---|---|---|
| FR-RFQ-05 | Pemilik data | Master Supplier ditambah / diubah oleh **Purchasing**, tanpa pengecekan Finance. | PO-R-78 |
| FR-RFQ-06 | Field | Kode otomatis **SUP-NNN** (terbesar + 1, PO-R-80), nama (unik), jenis (Vendor / E-commerce), status PKP + NPWP (wajib bila PKP), email 1 (wajib untuk vendor, format valid) s.d. 3, alamat, telepon, contact person, status aktif. Tanpa field bidang. | PO-R-49, PO-R-70 |
| FR-RFQ-07 | Rekening lebih dari 1 | Tabel rekening (bank, nomor, atas nama default nama supplier), tepat 1 **utama**, baris wajib lengkap. Cari supplier juga lewat nomor rekening. Create PO memakai rekening utama dan menampilkan pilihan Rekening tujuan bila lebih dari 1. | PO-R-70 |
| FR-RFQ-08 | Supplier aktif | Hanya supplier aktif yang muncul di Buat RFQ dan Create PO. Supplier wajib dari master (tidak ada input manual di RFQ / PO). | PO-R-49 |
| FR-RFQ-09 | E-commerce | Cukup **1** supplier jenis E-commerce (E-COMMERCE); supplier E-commerce kedua ditolak. E-commerce tidak dinilai dan tidak dikirimi RFQ. | PO-R-55, PO-R-56 |
| FR-RFQ-10 | Penilaian supplier | Tombol **Nilai** di Master Supplier: **Purchasing** menilai kapan saja, skor 1–5 (wajib), catatan (wajib), referensi PO (opsional). Daftar menampilkan rata-rata, jumlah penilaian, tanggal terakhir; riwayat tampil di form Nilai dan Edit supplier. | PO-R-64, PO-R-78 |
| FR-RFQ-11 | Penilaian dipakai saat memilih | Rata-rata penilaian tampil (dan dipakai mengurutkan) di pop-up undang supplier, Tambah supplier di RFQ, tabel perbandingan, tabel pemilihan, Pilih supplier lain di approval, dan Create PO. | PO-R-65 |

### C. Buat dan kirim RFQ

| ID | Kebutuhan | Rincian | Asal |
|---|---|---|---|
| FR-RFQ-12 | Wajib RFQ | Setiap PR metode PO wajib RFQ sebelum PO, **tanpa batas nominal**. Pengecualian: **penunjukan langsung** di Create PO dengan alasan wajib (tampil di Approval PO dan View PO). PR yang sedang RFQ terkunci di Create PO. | PO-R-48, PO-R-78 |
| FR-RFQ-13 | Pilih item PR | Buat RFQ → pop-up **Pilih item PR**: item dikelompokkan per PR, centang per item atau judul PR (semua item), tanda sebagian, kotak cari. Boleh dari beberapa PR, tetapi **1 RFQ = 1 jenis PR** (beda jenis ditolak). Item yang sudah di RFQ aktif tidak muncul; sisa item PR bisa dibuatkan RFQ lain. | PO-R-61, PO-R-70, PO-R-71 |
| FR-RFQ-14 | Supplier dipilih sekali | Form Buat RFQ: 1) item terpilih (Ubah / tambah item), 2) supplier yang diundang dipilih **sekali** untuk semua item (minimal 1, urut penilaian), 3) keterangan. Tanpa batas tanggal penawaran dan tanpa minimal jumlah supplier. Simpan = **1 RFQ**. | PO-R-71, PO-R-72 |
| FR-RFQ-15 | Nomor | **RFQ-YYMM-NNN** (urut per bulan). Tiap supplier mendapat sub nomor **-001, -002, …** sesuai urutan dipilih, dipakai di Print / Email RFQ. | PO-R-78 |
| FR-RFQ-16 | Spesifikasi diminta | Per item, default dari deskripsi PR, bisa dilengkapi selama penawaran terbuka, ikut tercetak di Print RFQ. | PO-R-59 |
| FR-RFQ-17 | Print / Email RFQ | Gear per supplier: Print RFQ (dokumen REQUEST FOR QUOTATION, simpan PDF) dan Email RFQ (tujuan email master, lampiran PDF bernama sub nomor, riwayat kirim tercatat). | PO-R-53 |

### D. Catat harga dari supplier dan tutup penawaran

| ID | Kebutuhan | Rincian | Asal |
|---|---|---|---|
| FR-RFQ-18 | Catat harga dari supplier | Supplier tidak login. **Purchasing** menyalin isi surat penawaran (email / WA): harga per item (wajib), spesifikasi ditawarkan (opsional), **TOP terstruktur** (baris Group DP / Progress + %, total 100%), lead time, berlaku s.d., upload file penawaran pdf / jpg / png (tiga terakhir opsional). Status kolom *Harga dari supplier*: Menunggu balasan → Harga dicatat. | PO-R-51, PO-R-58, PO-R-75 |
| FR-RFQ-19 | Tidak menawar | Gear → Tidak menawar (alasan wajib) / Batal tidak menawar, hanya selama penawaran terbuka. | PO-R-52 |
| FR-RFQ-20 | E-commerce | Input harga marketplace tanpa platform / nama toko: harga tayang, spesifikasi, ongkir, tanggal cek, link produk + screenshot (wajib); TOP otomatis DP 100%. Boleh beberapa harga e-commerce (E-commerce, E-commerce #2, …). | PO-R-55, PO-R-63 |
| FR-RFQ-21 | Tutup penawaran | Aktif bila semua supplier sudah berstatus dan minimal 1 harga dicatat. Setelah ditutup harga terkunci dan RFQ pindah ke menu **Perbandingan Penawaran**. **Buka kembali** bisa selama belum diajukan approval. | PO-R-52, PO-R-68 |

### E. Perbandingan, pemilihan, approval

| ID | Kebutuhan | Rincian | Asal |
|---|---|---|---|
| FR-RFQ-22 | Tabel perbandingan | Per supplier: harga per item, spesifikasi diminta vs ditawarkan, subtotal, ongkir, PPN (ikut PKP), total, TOP (label *minta DP*), lead time, masa berlaku (tanda *lewat masa berlaku*), file penawaran. Termurah ditandai (dibandingkan sebelum PPN). | PO-R-52, PO-R-58, PO-R-59 |
| FR-RFQ-23 | Pemenang per item | Tabel **item × supplier** (radio per sel), tombol *Pilih termurah per item*, ringkasan pemenang per supplier + jumlah PO yang akan dibuat. Semua item wajib punya pemenang. | PO-R-73 |
| FR-RFQ-24 | Ajukan approval | Alasan pemilihan dan **PIC RFQ dan tabel perbandingan** (teks bebas, PO-R-80) wajib. Status Menunggu Approval. | PO-R-50, PO-R-74 |
| FR-RFQ-25 | Approval Pemilihan | Menu terpisah dari Approval PO. Approver **Management / Direktur**: (a) Approve usulan; (b) **Pilih supplier lain** per item dari penawaran yang masuk, harus berbeda dari usulan, alasan wajib, langsung disetujui, perubahan "item: A → B" dan usulan Purchasing tercatat; (c) Reject dengan alasan → kembali ke Perbandingan. | PO-R-60, PO-R-73, PO-R-78 |
| FR-RFQ-26 | Ke Create PO | RFQ Disetujui → tombol **Create PO per supplier pemenang**: PO berisi hanya item yang dimenangkan supplier itu; supplier, harga, spesifikasi ditawarkan (jadi deskripsi item), TOP, file penawaran, ongkir terisi. RFQ berstatus **PO Dibuat** setelah semua pemenang punya PO. | PO-R-54, PO-R-57, PO-R-73 |
| FR-RFQ-27 | Status RFQ | Menunggu Penawaran → Perbandingan → Menunggu Approval → (Ditolak → Perbandingan) → Disetujui → PO Dibuat. Counter menu: RFQ = Menunggu Penawaran; Perbandingan = Perbandingan / Ditolak / Disetujui; Approval Pemilihan = Menunggu Approval. | PO-R-68 |

## Non-Functional Requirements

| ID | Kategori | Kebutuhan |
|---|---|---|
| NFR-RFQ-01 | Pemisahan tugas | Purchasing mengusulkan, Management / Direktur memutuskan. User yang mengajukan pemilihan tidak bisa meng-approve pemilihan yang sama. |
| NFR-RFQ-02 | Jejak | Pilih metode (tracking PR seperti `insert_tracking_pr` sistem), kirim RFQ, catat / ubah harga, tidak menawar, tutup / buka kembali, ajukan, approve / ubah pemenang / reject tercatat dengan user dan waktu. Harga yang sudah ditutup tidak bisa diubah tanpa buka kembali. |
| NFR-RFQ-03 | Konsistensi | Simpan metode, Buat RFQ, dan Create PO mengecek ulang di server bahwa PR masih bermetode PO, item belum masuk RFQ / PO lain, dan supplier masih aktif (lock baris PR saat menyimpan). |
| NFR-RFQ-04 | Atomik & idempoten | Buat RFQ (header + item + supplier), approval, dan Create PO dari RFQ masing-masing satu transaksi DB, dengan token request supaya klik ganda tidak membuat nomor ganda. |
| NFR-RFQ-05 | Lampiran | File penawaran dan screenshot e-commerce divalidasi di server (pdf / jpg / png, ukuran maks ditentukan IT), disimpan dengan nama acak, diunduh lewat controller berhak akses. |
| NFR-RFQ-06 | Keamanan | Hak akses per menu (Metode Pembelian, RFQ, Perbandingan, Approval Pemilihan, Master Supplier). Endpoint ubah data hanya POST dengan CSRF. |
| NFR-RFQ-07 | Tampilan | Mengikuti tampilan sistem (AdminLTE, gear per baris, pop-up). Responsif di laptop. |

## Perubahan data (usulan)

Lihat [`erd-rfq.drawio`](erd-rfq.drawio) dan [`flow-rfq.drawio`](flow-rfq.drawio). Nama tabel masih usulan; sistem sekarang memakai `tran_rfq_header` / `tran_rfq_detail` di modul `metode_pembelian`, yang bisa diperluas.

| Tabel | Isi |
|---|---|
| PR (`rutin_non_planning_header`, `material_planning_base_on_produksi`, `tran_pr_header`) | Kolom `metode_pembelian` sudah ada (1 PO / 2 NON PO / 3 Cash, kosong = belum dipilih); tidak ada perubahan, tracking di `tr_tracking_pembelian` |
| `tr_rfq` (baru / perluasan `tran_rfq_header`) | no_rfq RFQ-YYMM-NNN, tanggal, keterangan, jenis PR, status, closed / closed_at, alasan pilih, PIC RFQ dan tabel perbandingan |
| `tr_rfq_item` | id_rfq, item PR, qty, unit, harga PR, spesifikasi diminta, supplier pemenang per item |
| `tr_rfq_supplier` | id_rfq, id_supplier, sub nomor, status (Menunggu / Dicatat / Tidak menawar), alasan, TOP, lead time, berlaku s.d., file, ongkir, link + screenshot (e-commerce), riwayat email |
| `tr_rfq_harga` | id_rfq_supplier, id_rfq_item, harga satuan, spesifikasi ditawarkan |
| `tr_rfq_approval_log` | aksi, pemenang awal (usulan Purchasing), alasan, user, waktu |
| `new_supplier` (ada) | + jenis (vendor / ecom), pkp, npwp, aktif |
| `supplier_rekening` (baru) | id_supplier, bank, nomor, atas nama, utama |
| `supplier_penilaian` (baru) | id_supplier, skor 1–5, catatan, no_po (opsional), user, waktu |
| `tran_po_header` (ada) | + id_rfq (sumber RFQ), alasan penunjukan langsung |

## Perlu dikonfirmasi

Sudah dijawab (PO-R-78, 24-Dec-2026): RFQ hanya untuk metode PO; metode dipilih Purchasing lewat menu Metode Pembelian seperti sistem (PO-R-82); wajib RFQ tanpa batas nominal kecuali penunjukan langsung; approver Management / Direktur; nomor RFQ-YYMM-NNN; Master Supplier dikelola Purchasing tanpa cek Finance; penilaian bebas oleh Purchasing (1 skor).

Sudah dijawab (PO-R-80, 24-Dec-2026): **PIC RFQ dan tabel perbandingan** cukup **teks bebas** (wajib diisi); kode supplier **SUP-NNN** (otomatis, nomor berikutnya = terbesar + 1). Tidak ada pertanyaan terbuka.
