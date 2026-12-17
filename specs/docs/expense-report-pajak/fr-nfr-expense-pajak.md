# FR & NFR — Expense: PPN & PPh

Cakupan: menu **Pengeluaran Non Pembelian → Expense** (modul `application/modules/expense`). Mencakup:
- Laporan Expense;
- Expense Report atas kasbon;
- Tambah Expense (Expense Langsung);
- approval;
- Pengembalian Kasbon dan Lebih Expense;
- jurnal di Jurnal All.

Expense Report Project (`expense_report_project`) dan Cash Advance tidak termasuk.

Terakhir diperbarui: 2026-12-17.

**Sumber**
- Permintaan dan keputusan user ER-R-01 s/d ER-R-07 di [`requests.md`](../requests.md).
- Mockup: [`index.html`](index.html) (smoke test [`smoke-test.js`](smoke-test.js)).
- Alur proses: [`flow-expense-pajak.drawio`](flow-expense-pajak.drawio). Data: [`erd-expense-pajak.drawio`](erd-expense-pajak.drawio).
- Rekaman sistem: `input/Expense Report.mp4`.
- Kode di `origin/development`:
  - `expense/views/index.php`, `form_report.php`, `form.php`;
  - `expense/controllers/Expense.php` (`set_jurnal_expense`, `approve`, `_post_jurnal_expense_report`, `verifikasi_pengembalian_approve`, `_post_jurnal_pengembalian_kasbon`);
  - `pembayaran_material` (COA PPN/PPh di Payment);
  - `jurnal_all` (`workspace.php`, `preview.php`, `assets/js/jurnal-all.js`, `Jurnal_all_model::SOURCES`).

**Status implementasi** (dicek terhadap kode `origin/development` pada 2026-12-17):

| Status | Arti |
|---|---|
| **Ada** | Sudah ada di kode |
| **Sebagian** | Sebagian sudah ada, sisanya disebut di kolom status |
| **Belum** | Baru ada di mockup |

## Aktor

| Aktor | Peran |
|---|---|
| Pelapor (karyawan) | Membuat Expense Report atas kasbonnya atau Expense Langsung. Mengisi PPN/PPh, menyetor PPh sendiri, dan mengunggah bukti pengembalian kelebihan kasbon. |
| Dept Head Finance | Approver tahap 1. Memverifikasi bukti pengembalian kelebihan kasbon. |
| Direktur | Approver tahap 2 (final). Persetujuannya membentuk jurnal. |
| Finance / Accounting | Mengajukan lebih expense ke Request Payment, membayar di Payment, dan memposting jurnal di Jurnal All. |

## Istilah

| Istilah | Arti |
|---|---|
| DPP | Nilai nota sebelum PPN dan sebelum dipotong PPh. Diisi sebagai **Realisasi** (Qty × Harga) per item. |
| Dibayar ke vendor | DPP + PPN − PPh. |
| PPh disetor karyawan | PPh yang dipotong dari pembayaran vendor, lalu disetor sendiri oleh karyawan dari sisa uang kasbon. |
| Selisih | Kasbon − Dibayar − PPh disetor = **Kasbon − DPP − PPN**. Lebih dari 0 berarti lebih kasbon; kurang dari 0 berarti lebih expense. |

## Functional Requirements

### Laporan Expense (index)

| ID | Aktor | Kebutuhan | Kriteria penerimaan | Sumber | Status |
|---|---|---|---|---|---|
| FR-01 | Semua | Melihat daftar laporan dan menelusuri kasbon asalnya. | Tab **Laporan Expense** menampilkan kolom #, No Dokumen, **No. Kasbon**, Tanggal, Nama Pemohon, Total Realisasi, Approval, Approval Date, Keterangan, Status, Aksi. No. Kasbon berisi nomor kasbon (`tr_expense.id_kasbon`). Untuk Expense Langsung, kolom ini berisi "-". | ER-R-07 | **Sebagian**: tabel sudah ada; kolom No. Kasbon belum. |
| FR-02 | Semua | Memantau lebih kasbon dan lebih expense. | Tab **Pengembalian Kasbon** (Perlu Upload / Menunggu Verifikasi / Selesai) dan **Lebih Expense (Reimburse ke Karyawan)** (Menunggu Diajukan / Menunggu Approval / Disetujui) tetap seperti sekarang. Nominalnya memakai Selisih to-be (FR-06). | ER-R-02 | **Ada** (nominal ikut FR-06). |

### Expense Report (atas kasbon)

| ID | Aktor | Kebutuhan | Kriteria penerimaan | Sumber | Status |
|---|---|---|---|---|---|
| FR-03 | Pelapor | Membuat Expense Report dari kasbon. | **Tambah Expense Report** membuka modal *Pilih Kasbon Sendigs untuk Dibuatkan Expense Report*. Kasbon yang sudah dilaporkan tidak muncul. **Proses Report** membuka form *Pertanggungjawaban Kasbon*. | ER-R-02 | **Ada** |
| FR-04 | Pelapor | Mengisi realisasi per item sebesar DPP. | Kolom Rincian Kasbon vs Realisasi tidak berubah. Realisasi (Qty × Harga) diisi sebesar **DPP**, yaitu nilai nota sebelum dipotong PPh, tidak dikurangi duluan. Form menampilkan petunjuk ini. | ER-R-04 | **Sebagian**: kolom ada; petunjuk belum. |
| FR-05 | Pelapor | Mengisi PPN dan PPh yang terjadi. | Footer punya field nominal **PPN**, **PPh 21**, **PPh 23** (default 0). Tidak ada tarif dan tidak ada upload tambahan. Di view dan approval, field ini terkunci. | ER-R-03 | **Belum** |
| FR-05a | Pelapor | Memilih jenis dan perlakuan PPh. | Footer hanya punya **satu baris PPh**: di sisi kiri dropdown jenis (PPh 21 / PPh 23, satu jenis per laporan, default PPh 23) dan dropdown perlakuan, di sisi kanan nominal (ER-R-10). Perlakuan: *Dipotong dari vendor* (default) atau *Ditanggung perusahaan*. Bila ditanggung, vendor menerima DPP + PPN penuh dan PPh ditalangi karyawan, sehingga TOTAL DIBAYAR KE VENDOR = DPP + PPN dan selisih = Kasbon − DPP − PPN − PPh (lebih expense). Nilai PPh diisi manual. | ER-R-09, ER-R-10 | **Belum** |
| FR-06 | Sistem | Menghitung pembayaran dan selisih. | Footer menampilkan baris berikut, berurutan: TOTAL PENGAJUAN KASBON, TOTAL REALISASI (DPP), PPN, PPh 21, PPh 23, **TOTAL DIBAYAR KE VENDOR** = DPP + PPN − PPh, **PPh DISETOR KARYAWAN** = PPh 21 + PPh 23, lalu LEBIH KASBON atau LEBIH EXPENSE, dan **SELISIH KONTROL** = Kasbon − DPP − PPN. Kalau PPN/PPh 0, hasilnya sama dengan perhitungan sekarang. PPh tidak pernah menimbulkan lebih kasbon. | ER-R-03, ER-R-04 | **Belum**: sekarang selisih = Kasbon − Realisasi. |
| FR-07 | Pelapor | Melihat pratinjau jurnal sebelum menyimpan. | *Daftar Jurnal Expense & Pertanggungjawaban Kasbon* memuat baris jurnal sesuai FR-11 dan TOTAL BALANCING. | ER-R-04 | **Sebagian**: pratinjau ada; baris PPN/PPh belum. |

### Tambah Expense (Expense Langsung)

| ID | Aktor | Kebutuhan | Kriteria penerimaan | Sumber | Status |
|---|---|---|---|---|---|
| FR-08 | Pelapor | Mengisi PPN/PPh di Expense tanpa kasbon. | Form *Pengajuan Expense Langsung (Direct Expense)* punya field PPN, PPh 21, PPh 23 di bawah TOTAL PENGELUARAN EXPENSE (DPP). Form juga menampilkan TOTAL DIBAYAR KE VENDOR, PPh DISETOR KARYAWAN, dan **TOTAL EXPENSE (DPP + PPN)**, yaitu nominal yang diganti ke karyawan. *Daftar Alokasi Akun Pembebanan* memuat baris PPN dan PPh (yang dipotong ditampilkan dalam kurung). | ER-R-03, ER-R-04 | **Belum** |

### Approval dan jurnal

| ID | Aktor | Kebutuhan | Kriteria penerimaan | Sumber | Status |
|---|---|---|---|---|---|
| FR-09 | Dept Head Finance, Direktur | Menyetujui atau menolak laporan. | Urutannya Menunggu Approval Finance → Menunggu Approval Direktur → Disetujui atau Menunggu Pengembalian. Ditolak di tahap mana pun berstatus Ditolak. Pelapor tidak bisa menyetujui laporannya sendiri (Segregation of Duties). Halaman view menampilkan alur persetujuan 3 langkah. | ER-R-02 | **Ada** |
| FR-10 | Sistem | Membentuk jurnal saat persetujuan final. | Saat Direktur menyetujui, jurnal disimpan ke `tr_jurnal` dengan `sts` = 0 (Pending), `jenis_transaksi` = Expense Report, dan nomor `NNNNN-AJV-{bulan romawi}-{tahun}`. Jurnal ini muncul di Jurnal All. Approval Dept Head Finance tidak membentuk jurnal. | ER-R-06 | **Ada** |
| FR-11 | Sistem | Mencatat PPN dan PPh di jurnal Expense Report. | Baris jurnal: Dr COA item (DPP); Dr **1106-01-06 PPN DN Disetor** (PPN); Cr **2104-01-02 / 2104-01-03 Hutang PPh 21 / 23** (dipotong); Dr akun yang sama (disetor karyawan); Dr 1103-01-15 Piutang Kelebihan Kasbon (bila lebih kasbon); Cr 1103-01-14 Piutang Lain-lain Konsultan (kasbon); Cr 9999-99-99 Hutang Expense (bila lebih expense). Posisi PPN/PPh sama dengan Payment. Untuk Expense Langsung, kreditnya 9999-99-99 sebesar DPP + PPN (+ PPh bila ditanggung). Bila PPh ditanggung perusahaan: tambah Dr *Beban PPh ditanggung perusahaan* (COA diisi user) sebesar PPh. | ER-R-03, ER-R-04 | **Belum** (baris PPN/PPh). |

### Lanjutan lebih kasbon / lebih expense

| ID | Aktor | Kebutuhan | Kriteria penerimaan | Sumber | Status |
|---|---|---|---|---|---|
| FR-12 | Pelapor, Dept Head Finance | Menyelesaikan lebih kasbon. | Pelapor mengunggah bukti transfer di tab Pengembalian Kasbon, sehingga status jadi Menunggu Verifikasi. Dept Head Finance memverifikasi, lalu terbentuk Jurnal 2 Dr Bank / Cr 1103-01-15 (jenis Pengembalian Kasbon, nomor `NNNNN-BUM-…`) dan status jadi Selesai. **Tidak ada baris PPN/PPh.** | ER-R-05 | **Ada** |
| FR-13 | Finance | Membayar lebih expense ke karyawan. | Lebih expense diajukan dari tab Lebih Expense ke Request Payment, lalu dibayar di Payment dengan jurnal Dr 9999-99-99 / Cr Bank. Untuk dokumen dari Expense, **field PPN/PPh di Payment dikosongkan** karena sudah dicatat di Expense Report. | ER-R-05 | **Sebagian**: alur ada; Payment Hutang Expense masih menampilkan field PPN/PPh (`Pembayaran_material_model`). |

### Jurnal All

| ID | Aktor | Kebutuhan | Kriteria penerimaan | Sumber | Status |
|---|---|---|---|---|---|
| FR-14 | Accounting | Memeriksa dan memposting jurnal Expense. | Jurnal Expense Report dan Pengembalian Kasbon tampil di kartu dan tab **Expense Report**, dengan kolom No., Tgl Jurnal, No. Transaksi, No. Referensi (no kasbon), Keterangan (Realisasi Kasbon / Pengembalian Kasbon - nama), Company, Debit, Kredit, Aksi. Detail jurnal (`preview.php`) menampilkan baris PPN/PPh. Setelah Posting, jurnal pindah ke Report Jurnal All. | ER-R-06, ER-R-07 | **Ada** (baris PPN/PPh ikut FR-11). |

## Non-Functional Requirements

| ID | Kategori | Kebutuhan | Kriteria penerimaan | Status |
|---|---|---|---|---|
| NFR-01 | Integritas data | Jurnal selalu balance. | Penyimpanan jurnal menolak jika total debit ≠ total kredit (`insertExpenseJournal`). Baris PPh dipotong dan PPh disetor saling menutup, jadi balance tetap terjaga. | **Ada** (validasi). |
| NFR-02 | Integritas data | Pajak dicatat satu kali. | PPN/PPh dari satu Expense hanya dicatat di jurnal Expense Report. Payment pencairan kasbon dan Payment Hutang Expense untuk dokumen tersebut tidak mencatat PPN/PPh lagi. | **Belum** |
| NFR-03 | Konsistensi | COA pajak sama dengan Payment. | PPN memakai 1106-01-06, PPh 21 memakai 2104-01-02, PPh 23 memakai 2104-01-03. Nama akun diambil dari `coa_master` company terkait. | **Belum** |
| NFR-04 | Kompatibilitas | Data lama tidak berubah. | Expense yang sudah ada (tanpa PPN/PPh) tampil dan terhitung sama seperti sekarang (nilai PPN/PPh = 0). Jurnal yang sudah tersimpan tidak dihitung ulang (mode view membaca `tr_jurnal`). | **Belum** (kolom baru). |
| NFR-05 | Tampilan | Mengikuti tampilan yang berjalan. | Tidak menambah kolom pada tabel Rincian. Field baru ditempatkan di footer, dengan format angka number-divider seperti field lain. | **Belum** |
| NFR-06 | Jejak audit | Perubahan tercatat. | Simpan, approval, dan verifikasi tetap tercatat di audit trail yang sudah ada (`beginAudit` / `completeAudit`), termasuk nilai PPN/PPh. | **Sebagian**: audit ada; nilai PPN/PPh belum. |

## Perubahan data (usulan)

| Tabel | Perubahan |
|---|---|
| `tr_expense` | Kolom baru `nilai_ppn`, `nilai_pph` (DECIMAL(15,2), default 0), `pph_jenis` (`21` / `23`) dan `pph_mode` (`potong` default / `tanggung`). Dipakai Expense Report dan Expense Langsung. |
| `tr_jurnal` | Tidak ada kolom baru. Baris PPN/PPh disimpan sebagai baris jurnal biasa dengan `jenis_transaksi` = Expense Report. |

Lihat [`erd-expense-pajak.drawio`](erd-expense-pajak.drawio).

## Perlu dikonfirmasi (diisi user)

1. No COA **Beban PPh ditanggung perusahaan**.

## Catatan kepatuhan (bukan perubahan sistem)

- PPN hanya masuk 1106-01-06 kalau ada faktur pajak sah atas nama perusahaan. Kalau tidak ada, PPN ikut ke biaya.
- PPh yang disetor karyawan tetap kewajiban perusahaan sebagai pemotong. Bukti setor (billing/NTPN) perlu dikumpulkan untuk bukti potong dan SPT Masa. Expense tidak menyediakan upload untuk ini (keputusan ER-R-03 butir 4).
