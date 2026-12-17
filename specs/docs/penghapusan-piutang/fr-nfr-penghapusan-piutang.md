# FR & NFR — Penghapusan Piutang

Cakupan: menu **Finance › Penghapusan Piutang** dan **Approval › Approval Penghapusan Piutang**, sampai jurnal di Jurnal All. Termasuk kunci invoice di Penerimaan Piutang, Alokasi Penerimaan, dan Bukti Potong PPh.

Terakhir diperbarui: 2026-12-17.

**Sumber**
- Konsep SISCAL: `input/penghapusan piutang siscal/` (`plan.md`, `test-case.md`, `index.html`).
- Keputusan penyesuaian sendigs PH-R-01..03 di [`requests.md`](../requests.md).
- Mockup: [`index.html`](index.html). Test case: [`test-case.md`](test-case.md).
- Diagram: [`flow-penghapusan-piutang.drawio`](flow-penghapusan-piutang.drawio), [`erd-penghapusan-piutang.drawio`](erd-penghapusan-piutang.drawio).
- Kode `origin/development` yang dicek:
  - `invoicing` (`tr_invoicing.saldo_piutang`, akun 1102-01-01, nomor jurnal AJV);
  - `penerimaan_uang` (nomor `NNNNN/RKN-KRG/{romawi}/{yy}`);
  - `jurnal_all` (`Jurnal_all_model::SOURCES`, `jurnal-all.js`);
  - `follow_up_piutang` (bukti terima, close manual).

**Status:** semua FR di bawah berstatus **Belum** (modul baru), kecuali disebut lain.

## Aktor

| Aktor | Peran |
|---|---|
| Finance | Membuat, merevisi, dan mengajukan ulang pengajuan. Melihat daftar dan Export Excel. Close invoice manual di Follow Up Piutang. |
| Approver | **Belum ditentukan** (sama dengan SISCAL). Menyetujui pengajuan atau mengembalikannya untuk direvisi. Hak akses diatur di menu Approval. |
| Accounting | Memposting jurnal di Jurnal All. |

## Functional Requirements

| ID | Kebutuhan | Kriteria penerimaan | Sumber |
|---|---|---|---|
| FR-01 | Membuat pengajuan penghapusan piutang | Isian: Tanggal Pengajuan (default hari ini, bisa diubah), **Company**, Customer (hanya yang punya `saldo_piutang` > 0 di company itu), minimal 1 invoice, 1 COA biaya dari COA company tersebut. Keterangan opsional. Simpan membuat nomor `NNNNN/WO/{bulan romawi}/{yy}` (urut per bulan tanggal pengajuan) dengan status Menunggu Approval. Belum ada jurnal. | SISCAL, PH-R-02 (1, 7) |
| FR-02 | Satu company per pengajuan | Invoice dari company lain milik customer yang sama tidak tampil dan ditolak server. | PH-R-02 (1) |
| FR-03 | Nilai yang dihapus = seluruh sisa piutang | Nilai per invoice = `tr_invoicing.saldo_piutang` saat dipilih (disimpan sebagai `saldo_before`), tanpa input nominal. Tidak ada bank, PPN, atau PPh. | SISCAL, PH-R-02 (4) |
| FR-04 | Pemilih invoice yang mudah dipakai | Pencarian nomor invoice hanya jalan dengan Enter atau tombol Cari. Klik baris untuk memilih, ada Pilih semua, dan chip invoice terpilih yang bisa dihapus. Kolom: No Invoice, Tgl Invoice, Umur (berwarna lebih dari 180 / 365 hari), Nilai Invoice, Sudah Dibayar, Sisa Piutang. Urut dari yang tertua. Invoice terkunci tampil abu-abu di bawah beserta nomor dan status pengajuannya. | SISCAL, UX-R |
| FR-05 | Preview jurnal sebelum mengajukan | Dr COA biaya = total / Cr 1102-01-01 Piutang Usaha per invoice, bertanggal tanggal pengajuan, dengan TOTAL BALANCING. Tombol Ajukan aktif hanya bila company, customer, invoice, dan COA terisi. Stepper 4 langkah dan ringkasan total tetap terlihat di bawah layar. | SISCAL, UX-R |
| FR-06 | Lampiran | Opsional dan boleh lebih dari 1. PDF/JPG/PNG, maksimal 5 MB per file (sama dengan bukti terima). | PH-R-02 (9) |
| FR-07 | Kunci invoice | Selama pengajuan Menunggu Approval / Perlu Revisi, invoice tidak bisa dipilih di Penghapusan Piutang lain, Penerimaan Piutang, Alokasi Penerimaan, dan Bukti Potong PPh. Pesan: "Invoice X sedang diajukan penghapusan (…)". | SISCAL, PH-R-02 (6) |
| FR-08 | Revisi | Boleh saat Menunggu Approval (Simpan Revisi, status tetap) dan saat Perlu Revisi (Ajukan Ulang, status kembali Menunggu Approval). Tanggal, company, customer, dan nomor dikunci. Invoice, COA, keterangan, dan lampiran boleh diubah. Invoice yang dikeluarkan langsung bebas lagi. **Tidak ada pembatalan.** | SISCAL |
| FR-09 | Review oleh approver | **Approve**, atau **Kembalikan untuk Revisi** dengan alasan wajib (status jadi Perlu Revisi, invoice tetap terkunci). Pembuat pengajuan tidak bisa me-review pengajuannya sendiri. | SISCAL |
| FR-10 | Approve membentuk jurnal dan menghapus saldo | Sebelum Approve, sistem memeriksa ulang `saldo_piutang` = `saldo_before` untuk setiap invoice; kalau ada yang berubah, Approve ditolak dengan menyebut invoice-nya. Setelah lolos: jurnal masuk `tr_jurnal` dengan `sts` 0 (Pending), `jenis_transaksi` = **Penghapusan Piutang**, nomor `NNNNN-AJV-{romawi}-{yy}`, tanggal = tanggal pengajuan, di buku company pengajuan. `saldo_piutang` invoice jadi 0. Status pengajuan Disetujui (final). | SISCAL, PH-R-02 (3) |
| FR-11 | Status close tidak otomatis | Approve tidak mengubah `sts_close`. Invoice bersaldo 0 di-close manual oleh Finance di Follow Up Piutang. | PH-R-02 (5) |
| FR-12 | Daftar dan pemantauan | Filter Bulan, Tahun, Company, Status, dan Cari (Enter). Kartu per status (jumlah dan total) yang bisa diklik untuk menyaring. Kolom: No Pengajuan, Tanggal, Company, Customer, Invoice, Total, COA Biaya, Status, Aksi. **Setiap aksi lewat gear (⚙)**, juga di Approval. Badge menu: Perlu Revisi di Penghapusan Piutang, Menunggu Approval di Approval. | SISCAL, PH-R-03 (2) |
| FR-13 | Detail | Ringkasan (customer, total), timeline Diajukan → Approval → Disetujui, data pengajuan, lampiran, invoice, jurnal (atau preview), dan riwayat. | SISCAL, UX-R |
| FR-14 | Export Excel | Tombol Export Excel di daftar mengekspor pengajuan **Disetujui** sesuai filter Bulan / Tahun / Company / Cari, satu baris per invoice. Kolom: No Pengajuan, Tanggal Pengajuan, Company, Customer, No Invoice, Tgl Invoice, Nilai Invoice, Piutang Dihapus, COA Biaya, No Jurnal, Disetujui oleh, Tgl Disetujui, Keterangan. Kalau filter Status bukan Disetujui, hasilnya kosong. | PH-R-03 (3) |
| FR-15 | Jurnal All | Jurnal Penghapusan Piutang tampil di tab **Invoicing**. Tab ini diberi kolom dan filter **Kategori Transaksi** (Invoicing / Penghapusan Piutang). Posting lewat detail jurnal yang sudah ada. | PH-R-02 (3) |

## Non-Functional Requirements

| ID | Kategori | Kebutuhan |
|---|---|---|
| NFR-01 | Atomik | Simpan, revisi, dan Approve masing-masing dijalankan dalam satu transaksi. Kegagalan di tengah jalan me-rollback header, detail, jurnal, `saldo_piutang`, dan status. |
| NFR-02 | Konsistensi saldo | Approve membaca ulang `saldo_piutang` dengan lock baris (`FOR UPDATE`). Update saldo memakai syarat `saldo_piutang = saldo_before` dan wajib mengenai tepat 1 baris. |
| NFR-03 | Konkurensi | Pengajuan dan Penerimaan Piutang / Alokasi atas invoice yang sama tidak bisa lolos bersamaan. Pakai lock yang sama dengan Penerimaan Piutang. |
| NFR-04 | Idempoten | Simpan memakai token request + hash isi. Token yang sama dengan isi sama tidak membuat duplikat; dengan isi berbeda ditolak. |
| NFR-05 | Keamanan | Hak akses read / create / update / approve / export per menu. Endpoint ubah data hanya menerima POST dengan CSRF. Server menolak self-approve. |
| NFR-06 | Jurnal balance | Total debit = total kredit sebelum disimpan, mengikuti validasi `tr_jurnal` yang ada. |
| NFR-07 | Lampiran | Ekstensi dan ukuran divalidasi di server. File disimpan dengan nama acak dan hanya bisa diunduh lewat controller berhak akses. |
| NFR-08 | Tampilan | Mengikuti tampilan sistem (AdminLTE, DataTables, gear). Responsif di layar laptop. Angka memakai format number-divider. |
| NFR-09 | Kompatibilitas | Pemeriksaan kunci di modul lain dibungkus pengecekan tabel ada, supaya modul tetap jalan sebelum migrasi. |

## Perubahan data (usulan)

Lihat [`erd-penghapusan-piutang.drawio`](erd-penghapusan-piutang.drawio). Nama tabel masih usulan dan mengikuti gaya `tr_*`.

| Tabel | Isi |
|---|---|
| `tr_penghapusan_piutang` (baru) | Header: no_doc, tgl_pengajuan, id_company, customer, coa_biaya, keterangan, total, status (PENDING / REVISI / APPROVED), revision_note, created/approved by/at, no_jurnal, request_token, payload_hash |
| `tr_penghapusan_piutang_detail` (baru) | id_header, id_invoice (`tr_invoicing.id`), no_invoice, saldo_before |
| `tr_penghapusan_piutang_file` (baru) | Lampiran |
| `tr_penghapusan_piutang_log` (baru) | Riwayat aksi |
| `tr_invoicing` | Tidak ada kolom baru. `saldo_piutang` di-update jadi 0 saat Approve. |
| `tr_jurnal` | Tidak ada kolom baru. `jenis_transaksi` baru: Penghapusan Piutang. |
| `Jurnal_all_model::SOURCES` | `INV` ditambah `Penghapusan Piutang`. `categoryTabs` ditambah `INV`. |

## Perlu dikonfirmasi (diisi user)

1. Daftar COA biaya yang boleh dipilih (di mockup masih contoh).
2. Aktor approver dan hak aksesnya.
3. Apakah user yang terakhir merevisi juga dilarang meng-approve?
4. Kunci customer di `tr_invoicing`: `nm_customer`, atau ada id customer yang lebih tepat (dicek saat implementasi)?
