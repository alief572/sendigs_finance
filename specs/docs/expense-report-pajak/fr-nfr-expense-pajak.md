# FR & NFR — Expense: PPN & PPh

Cakupan: menu **Pengeluaran Non Pembelian → Expense** (modul `application/modules/expense`). Mencakup:
- Laporan Expense;
- Expense Report atas kasbon;
- Tambah Expense (Expense Langsung);
- approval;
- Pengembalian Kasbon dan Lebih Expense;
- jurnal di Jurnal All.

Expense Report Project (`expense_report_project`) dan Cash Advance tidak termasuk.

Terakhir diperbarui: 2026-12-18 (ER-R-11..13; kode lokal sudah mengikuti, uji browser belum).

**Sumber**
- Permintaan dan keputusan user ER-R-01 s/d ER-R-13 di [`requests.md`](../requests.md).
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
| Pelapor (karyawan) | Membuat Expense Report atas kasbonnya atau Expense Langsung. Mengisi PPN/PPh dan mengembalikan kelebihan kasbon (termasuk sisa uang karena PPh) serta mengunggah buktinya. |
| Dept Head Finance | Approver tahap 1. Memverifikasi bukti pengembalian kelebihan kasbon. |
| Direktur | Approver tahap 2 (final). Persetujuannya membentuk jurnal. |
| Finance / Accounting | Mengajukan lebih expense ke Request Payment, membayar di Payment, dan memposting jurnal di Jurnal All. |

## Istilah

| Istilah | Arti |
|---|---|
| Realisasi | Uang yang dibayar ke vendor per item (Qty × Harga), sebelum PPN dan sudah dipotong PPh (ER-R-11). |
| DPP / Biaya | Realisasi + PPh untuk item yang dicentang **Kena PPh**; item lain = realisasi. |
| Dibayar ke vendor | Realisasi + PPN (= DPP + PPN − PPh). |
| Hutang PPh | PPh yang dipotong dari pembayaran vendor. Dicatat Cr Hutang PPh dan **disetor perusahaan secara manual** (ER-R-11); karyawan tidak menyetor PPh. |
| Lebih kasbon / lebih expense | Kasbon − Dibayar ke vendor (> 0 lebih kasbon, < 0 lebih expense). |
| Lebih kasbon dari PPh | min(PPh, lebih kasbon). Tetap lebih kasbon dan dikembalikan karyawan, tetapi **jurnalnya ke Hutang PPh**: tidak masuk 1103-01-15, tetap di 1103-01-14 (ER-R-11). Sisanya (belanja lebih kecil) 1103-01-15 seperti sekarang. |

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
| FR-04 | Pelapor | Mengisi realisasi per item dan menandai item kena PPh. | Realisasi (Qty × Harga) diisi sebesar uang yang **dibayar ke vendor** (sebelum PPN, sudah dipotong PPh). Kolom BARU **Kena PPh** (checkbox) per item; kasbon 1 item otomatis tercentang. PPh ditambahkan ke biaya item yang dicentang, proporsional terhadap realisasinya bila lebih dari 1 (sisa pembulatan di item terakhir). Bila PPh > 0 tanpa item dicentang: peringatan dan Simpan ditolak. Form menampilkan petunjuk ini. | ER-R-04, ER-R-11 | **Sebagian**: kolom realisasi ada; Kena PPh dan petunjuk belum. |
| FR-05 | Pelapor | Mengisi PPN dan PPh yang terjadi. | Footer punya field nominal **PPN**, **PPh 21**, **PPh 23** (default 0). Tidak ada tarif dan tidak ada upload tambahan. Di view dan approval, field ini terkunci. | ER-R-03 | **Belum** |
| FR-05a | Pelapor | Memilih jenis PPh. | Footer hanya punya **satu baris PPh**: di sisi kiri dropdown jenis (PPh 21 / PPh 23, satu jenis per laporan, default PPh 23), di sisi kanan nominal (ER-R-10). Nilai PPh diisi manual. Tidak ada pilihan perlakuan (dipotong / ditanggung dihapus ER-R-11): PPh selalu dipotong dari pembayaran vendor. | ER-R-10, ER-R-11 | **Belum** |
| FR-06 | Sistem | Menghitung pembayaran dan selisih. | Footer menampilkan baris berikut, berurutan: TOTAL PENGAJUAN KASBON, TOTAL REALISASI (dibayar, sebelum PPN), PPN, PPh, **TOTAL BIAYA / DPP** = Realisasi + PPh, **TOTAL DIBAYAR KE VENDOR** = Realisasi + PPN, lalu LEBIH KASBON (dengan keterangan *Rp … dari PPh: jurnal ke Hutang PPh, bukan 1103-01-15*) atau LEBIH EXPENSE, dan **SELISIH KONTROL** = Kasbon − Dibayar ke vendor. Kalau PPN/PPh 0, hasilnya sama dengan perhitungan sekarang (ER-R-11). | ER-R-03, ER-R-04, ER-R-11 | **Belum**: sekarang selisih = Kasbon − Realisasi. |
| FR-07 | Pelapor | Melihat pratinjau jurnal sebelum menyimpan. | *Daftar Jurnal Expense & Pertanggungjawaban Kasbon* memuat baris jurnal sesuai FR-11 dan TOTAL BALANCING. | ER-R-04 | **Sebagian**: pratinjau ada; baris PPN/PPh belum. |

### Tambah Expense (Expense Langsung)

| ID | Aktor | Kebutuhan | Kriteria penerimaan | Sumber | Status |
|---|---|---|---|---|---|
| FR-08 | Pelapor | Mengisi PPN/PPh di Expense tanpa kasbon. | Form *Pengajuan Expense Langsung (Direct Expense)* punya field PPN, PPh 21, PPh 23 di bawah TOTAL PENGELUARAN EXPENSE (dibayar, sebelum PPN), dan kolom **Kena PPh** per baris (baris pertama tercentang). Form juga menampilkan TOTAL BIAYA / DPP, TOTAL DIBAYAR KE VENDOR, dan **TOTAL DIGANTI KE KARYAWAN** = dibayar ke vendor (Realisasi + PPN; ER-R-11). *Daftar Alokasi Akun Pembebanan* memuat baris PPN dan PPh (yang dipotong ditampilkan dalam kurung). | ER-R-03, ER-R-04, ER-R-11 | **Belum** |

### Approval dan jurnal

| ID | Aktor | Kebutuhan | Kriteria penerimaan | Sumber | Status |
|---|---|---|---|---|---|
| FR-09 | Dept Head Finance, Direktur | Menyetujui atau menolak laporan. | Urutannya Menunggu Approval Finance → Menunggu Approval Direktur → Disetujui atau Menunggu Pengembalian. Ditolak di tahap mana pun berstatus Ditolak. Pelapor tidak bisa menyetujui laporannya sendiri (Segregation of Duties). Halaman view menampilkan alur persetujuan 3 langkah. | ER-R-02 | **Ada** |
| FR-10 | Sistem | Membentuk jurnal saat persetujuan final. | Saat Direktur menyetujui, jurnal disimpan ke `tr_jurnal` dengan `sts` = 0 (Pending), `jenis_transaksi` = Expense Report, dan nomor `NNNNN-AJV-{bulan romawi}-{tahun}`. Jurnal ini muncul di Jurnal All. Approval Dept Head Finance tidak membentuk jurnal. | ER-R-06 | **Ada** |
| FR-11 | Sistem | Mencatat PPN dan PPh di jurnal Expense Report. | Baris jurnal: Dr COA item = realisasi + PPh (item Kena PPh); Dr **1106-01-06 PPN DN Disetor** (PPN); Cr **2104-01-02 / 2104-01-03 Hutang PPh 21 / 23** (tanpa baris Dr disetor karyawan, ER-R-11); Dr 1103-01-15 Piutang Kelebihan Kasbon (lebih kasbon − bagian PPh); Cr 1103-01-14 Piutang Lain-lain Konsultan sebesar Kasbon − lebih kasbon dari PPh; Cr 9999-99-99 Hutang Expense (bila lebih expense). Posisi PPN/PPh sama dengan Payment. Untuk Expense Langsung, kreditnya 9999-99-99 sebesar dibayar ke vendor. Contoh ER-R-11: kasbon 2,000,000, realisasi 1,960,000, PPh 40,000 → Dr Biaya 2,000,000 / Cr Hutang PPh 40,000 / Cr 1103-01-14 1,960,000 (lebih kasbon 40,000 dari PPh, tanpa 1103-01-15). | ER-R-03, ER-R-04, ER-R-11 | **Belum** (baris PPN/PPh). |

### Lanjutan lebih kasbon / lebih expense

| ID | Aktor | Kebutuhan | Kriteria penerimaan | Sumber | Status |
|---|---|---|---|---|---|
| FR-12 | Pelapor, Dept Head Finance | Menyelesaikan lebih kasbon. | Laporan lebih kasbon berstatus Menunggu Pengembalian; bila ada bagian dari PPh, tab Pengembalian Kasbon menampilkan rinciannya (Lebih kasbon (PPh) · Lebih kasbon). Di tab Pengembalian Kasbon, *Upload Bukti* membuka form Pengembalian Kasbon (bank tujuan wajib, tanggal, nominal, bukti transfer minimal 1 file) yang menampilkan **Daftar Jurnal Pengembalian Kasbon (draft)**; Kirim Bukti Transfer → Menunggu Verifikasi (belum ada jurnal). Dept Head Finance memverifikasi di menu Approval → *Verifikasi Pengembalian Kasbon* (3 checklist wajib, Preview Jurnal 2, bisa Tolak dengan alasan), lalu terbentuk Jurnal 2 Dr Bank / **Cr 1103-01-14** sebesar nominal transfer (seperti sistem, termasuk bagian dari PPh; ER-R-11), jenis Pengembalian Kasbon, nomor `NNNNN-BUM-…`; status jadi Selesai. **Tidak ada baris PPN/PPh.** | ER-R-05, ER-R-11 | **Ada** |
| FR-13 | Finance | Membayar lebih expense ke karyawan. | Lebih expense diajukan dari tab Lebih Expense ke Request Payment, lalu dibayar di Payment dengan jurnal Dr 9999-99-99 / Cr Bank. Untuk dokumen dari Expense, **field PPN/PPh di Payment dikosongkan** karena sudah dicatat di Expense Report. | ER-R-05 | **Sebagian**: alur ada; Payment Hutang Expense masih menampilkan field PPN/PPh (`Pembayaran_material_model`). |

### Jurnal All

| ID | Aktor | Kebutuhan | Kriteria penerimaan | Sumber | Status |
|---|---|---|---|---|---|
| FR-14 | Accounting | Memeriksa dan memposting jurnal Expense. | Jurnal Expense Report dan Pengembalian Kasbon tampil di kartu dan tab **Expense Report**, dengan kolom No., Tgl Jurnal, No. Transaksi, No. Referensi (no kasbon), Keterangan (Realisasi Kasbon / Pengembalian Kasbon - nama), Company, Debit, Kredit, Aksi. Detail jurnal (`preview.php`) menampilkan baris PPN/PPh. Setelah Posting, jurnal pindah ke Report Jurnal All. | ER-R-06, ER-R-07 | **Ada** (baris PPN/PPh ikut FR-11). |

## Non-Functional Requirements

| ID | Kategori | Kebutuhan | Kriteria penerimaan | Status |
|---|---|---|---|---|
| NFR-01 | Integritas data | Jurnal selalu balance. | Penyimpanan jurnal menolak jika total debit ≠ total kredit (`insertExpenseJournal`). Debit = DPP + PPN (+ Beban PPh) + 1103-01-15; kredit = Hutang PPh + 1103-01-14 + 9999-99-99, jadi balance. | **Ada** (validasi). |
| NFR-02 | Integritas data | Pajak dicatat satu kali. | PPN/PPh dari satu Expense hanya dicatat di jurnal Expense Report. Payment pencairan kasbon dan Payment Hutang Expense untuk dokumen tersebut tidak mencatat PPN/PPh lagi. | **Belum** |
| NFR-03 | Konsistensi | COA pajak sama dengan Payment. | PPN memakai 1106-01-06, PPh 21 memakai 2104-01-02, PPh 23 memakai 2104-01-03. Nama akun diambil dari `coa_master` company terkait. | **Belum** |
| NFR-04 | Kompatibilitas | Data lama tidak berubah. | Expense yang sudah ada (tanpa PPN/PPh) tampil dan terhitung sama seperti sekarang (nilai PPN/PPh = 0). Jurnal yang sudah tersimpan tidak dihitung ulang (mode view membaca `tr_jurnal`). | **Belum** (kolom baru). |
| NFR-05 | Tampilan | Mengikuti tampilan yang berjalan. | Satu-satunya kolom baru pada tabel Rincian adalah **Kena PPh** (FR-04, ER-R-11). Field PPN/PPh ditempatkan di footer, dengan format angka number-divider seperti field lain. | **Ada** (kode lokal) |
| NFR-06 | Jejak audit | Perubahan tercatat. | Simpan, approval, dan verifikasi tetap tercatat di audit trail yang sudah ada (`beginAudit` / `completeAudit`), termasuk nilai PPN/PPh. | **Sebagian**: audit ada; nilai PPN/PPh belum. |

## Perubahan data (usulan)

| Tabel | Perubahan |
|---|---|
| `tr_expense` | Kolom baru `nilai_ppn`, `nilai_pph` (DECIMAL(15,2), default 0), dan `pph_jenis` (`21` / `23`). `tr_expense_detail`: kolom baru `kena_pph` (TINYINT, default 0) dan `nilai_pph` (DECIMAL(15,2), alokasi PPh per item; biaya jurnal = expense + nilai_pph). Dipakai Expense Report dan Expense Langsung. |
| `tr_jurnal` | Tidak ada kolom baru. Baris PPN/PPh disimpan sebagai baris jurnal biasa dengan `jenis_transaksi` = Expense Report. |

Lihat [`erd-expense-pajak.drawio`](erd-expense-pajak.drawio).

## Perlu dikonfirmasi (diisi user)

1. Kasus campuran ER-R-11 (belanja lebih kecil dari kasbon **dan** ada PPh): mockup lebih kasbon = bagian PPh (Cr 1103-01-14) + bagian belanja lebih kecil (1103-01-15) dikembalikan sekali, Jurnal 2 Dr Bank / Cr 1103-01-14 sebesar total (seperti sistem). Sudah sesuai?
2. Sistem sekarang: jurnal ER mendebit lebih kasbon ke 1103-01-15, tetapi Jurnal 2 pengembalian (migrasi 007) mengkredit 1103-01-14, sehingga untuk lebih kasbon biasa saldo 1103-01-15 tertinggal. Mockup mengikuti sistem. Mau diseragamkan? Perlu konfirmasi Accounting.

## Catatan kepatuhan (bukan perubahan sistem)

- PPN hanya masuk 1106-01-06 kalau ada faktur pajak sah atas nama perusahaan. Kalau tidak ada, PPN ikut ke biaya.
- PPh disetor perusahaan secara manual (ER-R-11) dari saldo Hutang PPh 2104-01-02 / 2104-01-03: Dr Hutang PPh / Cr Bank di luar menu Expense. Bukti setor (billing/NTPN) dikumpulkan untuk bukti potong dan SPT Masa.
