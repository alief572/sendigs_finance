# Expense: PPN & PPh (to-be, ER-R-01..11)

Menu **Pengeluaran Non Pembelian → Expense** (modul `application/modules/expense`). Usulannya: di **Expense Report** (atas kasbon) dan **Tambah Expense** (Expense Langsung tanpa kasbon) ada field **PPN**, **PPh 21**, dan **PPh 23**. **ER-R-11:** Realisasi = uang yang dibayar ke vendor (sebelum PPN, sudah dipotong PPh); pelapor mencentang **Kena PPh** per item, biaya item itu = realisasi + PPh. PPh dicatat Cr Hutang PPh dan dibayar perusahaan manual. Sisa uang kasbon sebesar PPh **tetap lebih kasbon** (dikembalikan ke kantor), bedanya **jurnalnya ke Hutang PPh**, bukan 1103-01-15: kasbon dikredit 1103-01-14 sebesar Kasbon − lebih kasbon dari PPh, pengembaliannya Dr Bank / Cr 1103-01-14.

Mockup ini **terpisah dari Cash Advance** (`../cash-advance/`). Expense Report Project (`expense_report_project`) adalah menu lain.

Sumber:
- rekaman `specs/input/Expense Report.mp4`;
- kode `application/modules/expense` versi `origin/development` (`views/index.php`, `views/form_report.php`, `views/form.php`, `controllers/Expense.php`: `set_jurnal_expense`, `approve`, `verifikasi_pengembalian_approve`);
- COA pajak dari Payment (`pembayaran_material`).

Permintaan dan keputusan: `../requests.md` ER-R-01..11.

## Isi folder

| File | Isi |
|---|---|
| `index.html` | Mockup tampilan menu Expense: tab Laporan Expense / Pengembalian Kasbon / Lebih Expense, modal *Pilih Kasbon*, form *Pertanggungjawaban Kasbon*, form *Expense Langsung (Direct Expense)*, menu **Approval** (Expense Approval By Finance / By Management, Verifikasi Pengembalian Kasbon dengan checklist dan Preview Jurnal 2), form **Pengembalian Kasbon** (upload bukti + Daftar Jurnal Pengembalian draft), alur persetujuan (Pelapor → Dept Head Finance → Direktur, ganti peran di **Login sebagai**), upload bukti dan verifikasi pengembalian, serta menu **Jurnal All** dan **Report Jurnal All** (Accounting). Tampilan Jurnal All mengikuti sistem (`jurnal_all/views/workspace.php`, `preview.php`, `assets/js/jurnal-all.js`; CSS dan pola dari `../po/index.html`): kartu per sumber, tab, filter, tabel, dan detail jurnal + Posting. Perubahan bergaris putus oranye / BARU. Ringkasan dan keputusan ada di *Ringkasan perubahan*. Kerangka CSS disalin dari `../petty-cash/index.html` |
| `studi-kasus-pph-kasbon-2jt.docx` | Penjelasan untuk user (konsep ER-R-11/12): konsep singkat, istilah & rumus, 5 kasus (PPh tanpa PPN, PPh + PPN, PPN → lebih expense, lebih kasbon campuran, Expense Langsung) lengkap dengan isian form, footer dan jurnal, catatan khusus PPN, alur menu sampai Jurnal 2, kesalahan input, pertanyaan terbuka |
| `build_studi_kasus.js` | Generator docx di atas (`node build_studi_kasus.js studi-kasus-pph-kasbon-2jt.docx`, set `DOCX_PATH` bila paket npm `docx` belum terpasang). Ubah di sini lalu jalankan ulang |
| `fr-nfr-expense-pajak.md` | Functional & Non-Functional Requirements (FR-01..14, NFR-01..06), status implementasi terhadap kode, usulan perubahan data, catatan kepatuhan |
| `erd-expense-pajak.drawio` | ERD: tr_kasbon, tr_expense (+ kolom BARU nilai_ppn / nilai_pph21 / nilai_pph23), tr_expense_detail, tr_expense_detail_file, tr_jurnal, coa_master, lanjutan Request Payment |
| `flow-expense-pajak.drawio` | Flow proses (lane Pelapor, Sistem, Dept Head Finance, Direktur, Finance/Accounting): pengisian → approval → jurnal ke Jurnal All → lanjutan selisih (lebih kasbon / 0 / lebih expense) → posting |
| `build_diagrams.py` | Generator kedua diagram (`py build_diagrams.py`). Ubah di sini, lalu jalankan ulang |
| `smoke-test.js` | Smoke test jsdom (73 pemeriksaan). `node specs/docs/expense-report-pajak/smoke-test.js` (set `JSDOM_PATH` bila jsdom tidak terpasang) |

## As-is

- **Expense Report**: pilih kasbon, lalu isi Rincian Kasbon vs Realisasi per item. Tidak ada PPN/PPh.
  - Jurnal saat Direktur menyetujui: Dr COA item / Cr 1103-01-14.
  - Approval di menu **Approval**: *Expense Approval By Finance* (`list_expense_approval`) lalu *Expense Approval By Management* (`list_expense_approval_manage`); Approve membuka `approval/{id}` (form laporan mode approval).
  - Lebih kasbon → Dr 1103-01-15 Piutang Kelebihan Kasbon, lalu tab Pengembalian Kasbon → *Upload Bukti* membuka `form_pengembalian` (bank tujuan, tanggal, nominal, bukti transfer, **Daftar Jurnal Pengembalian Kasbon** draft) → menu Approval → *Verifikasi Pengembalian Kasbon* (`verifikasi_pengembalian`, checklist 3 butir, Preview Jurnal 2) → Jurnal 2 Dr Bank / **Cr 1103-01-14** (sejak migrasi 007; dulu 1103-01-15).
  - Lebih expense → Cr 9999-99-99, lalu tab Lebih Expense.
- **Tambah Expense** (Direct Expense): baris pengeluaran (Tipe, Akun COA, Qty × Harga), TOTAL PENGELUARAN EXPENSE, dan Daftar Alokasi Akun Pembebanan (COA).
- PPN/PPh per baris hanya ada di **Payment**: Dr 1106-01-06 PPN DN Disetor, Cr 2104-01-02 / 2104-01-03.

## To-be

| Bagian | Perubahan |
|---|---|
| Expense Report: rincian | + kolom **Kena PPh** (checkbox per item, BARU). Kasbon 1 item otomatis tercentang. PPh ditambahkan ke biaya item yang dicentang (proporsional bila lebih dari 1). Kalau PPh diisi tanpa item dicentang, muncul peringatan dan Simpan ditolak |
| Expense Report: footer | Realisasi = uang yang **dibayar ke vendor** (sebelum PPN). + field **PPN**, baris **PPh** (jenis + nominal), **TOTAL BIAYA / DPP** = Realisasi + PPh, **TOTAL DIBAYAR KE VENDOR** = Realisasi + PPN, **LEBIH KASBON** (dengan keterangan *Rp … dari PPh: jurnal ke Hutang PPh, bukan 1103-01-15*) / **LEBIH EXPENSE**, **Selisih Kontrol = Kasbon − Dibayar ke vendor** |
| Lebih kasbon | **ER-R-11:** lebih kasbon = Kasbon − Dibayar. Bagian dari PPh (= min(PPh, lebih kasbon)) tetap lebih kasbon dan dikembalikan lewat tab Pengembalian Kasbon (tampil "Lebih kasbon (PPh)"), tetapi jurnalnya ke Hutang PPh: Jurnal ER mengkredit 1103-01-14 sebesar Kasbon − bagian PPh (tanpa 1103-01-15), Jurnal 2 Dr Bank / Cr 1103-01-14. Bagian karena belanja lebih kecil tetap Dr 1103-01-15 di jurnal ER; Jurnal 2 pengembalian selalu Cr 1103-01-14 seperti sistem (lihat Perlu dikonfirmasi no. 2). Kalau PPN/PPh tidak diisi, hasilnya sama dengan sekarang |
| Tambah Expense | Field dan kolom Kena PPh yang sama. TOTAL BIAYA / DPP, TOTAL DIBAYAR KE VENDOR, TOTAL DIGANTI KE KARYAWAN = dibayar ke vendor (Realisasi + PPN). Di Daftar Alokasi, baris kredit ditampilkan dalam kurung |
| Jurnal / alokasi | Posisi PPN/PPh sama dengan Payment: + Dr 1106-01-06 PPN DN Disetor, + Cr 2104-01-02 / 2104-01-03 Hutang PPh. Tidak ada baris Dr "disetor karyawan" (ER-R-11); PPh dibayar perusahaan manual |
| Jurnal All | Jurnal Expense Report (termasuk baris PPN / PPh) masuk **Jurnal All** (`tr_jurnal`, Pending, nomor `NNNNN-AJV-{bulan}-{tahun}`) saat **Direktur menyetujui**, sama seperti sekarang. Muncul di tab **Expense Report** (No. Referensi = no kasbon, Keterangan "Realisasi Kasbon - nama"), lalu setelah Posting pindah ke Report Jurnal All. Expense Langsung dikredit 9999-99-99. Pengembalian kasbon masuk saat diverifikasi (nomor `NNNNN-BUM-…`, jenis Pengembalian Kasbon) |
| Laporan Expense (index) | + kolom **No. Kasbon** setelah No Dokumen, untuk menelusuri Expense berasal dari kasbon mana. Expense Langsung tampil "-" |
| Baris PPh | Satu baris: di sisi kiri dropdown **jenis PPh** (PPh 21 / PPh 23, satu jenis per laporan), di sisi kanan nominal (ER-R-10). Nilai PPh diisi manual |
| Upload | Tidak ada upload tambahan untuk PPN/PPh |

Contoh ER-R-11, KS-2026-00342 (kasbon 2,000,000): realisasi 1,960,000, PPh 23 40,000 (item dicentang Kena PPh). **Lebih kasbon 40,000 dari PPh**: tampil sebagai lebih kasbon, jurnalnya ke Hutang PPh (bukan 1103-01-15).

Saat Direktur menyetujui:

| Akun | Debit | Kredit |
|---|---|---|
| 5107-01-05 Biaya (realisasi 1,960,000 + PPh 40,000) | 2,000,000 | |
| 2104-01-03 Hutang PPh 23 | | 40,000 |
| 1103-01-14 Piutang Lain-lain Konsultan (kasbon) | | 1,960,000 |

Saat pengembalian 40,000 diverifikasi: Dr Bank 40,000 / Cr 1103-01-14 40,000. PPh 40,000 dibayar perusahaan manual (Dr Hutang PPh / Cr Bank, di luar menu Expense).

Kalau ada PPN, tambah Dr 1106-01-06. Lebih kasbon sungguhan tetap memakai 1103-01-15; lebih expense 9999-99-99.

## Keputusan user (2026-12-17)

1. ~~PPh disetor karyawan langsung, tidak dikembalikan ke kantor.~~ Diganti ER-R-11 (butir 10). Kalau PPN/PPh tidak diisi, selisih tetap jadi lebih kasbon / lebih expense.
2. Kasus utama: aktual = kasbon, selisih karena PPh dialokasikan ke PPh, (ER-R-11: tetap dikembalikan sebagai lebih kasbon, tetapi jurnalnya ke Hutang PPh, bukan 1103-01-15).
3. Ada field PPN dan PPh untuk diisi.
4. Tidak ada upload file tambahan.
5. Tambah Expense juga diberi field PPN/PPh.
6. COA dan posisi debit/kredit PPN/PPh sama dengan Payment: 1106-01-06 (Dr), 2104-01-02 / 2104-01-03 (Cr).
7. Rumus dibayar = DPP + PPN − PPh. ~~PPh yang disetor karyawan dicatat Dr Hutang PPh (opsi A).~~ Diganti ER-R-11: hanya Cr Hutang PPh.
8. Jurnal lanjutan tidak ada PPN/PPh lagi. Lebih expense → Request Payment → Payment: Dr 9999-99-99 / Cr Bank (field PPN/PPh di Payment dikosongkan, karena sudah dicatat di Expense Report). Lebih kasbon (termasuk dari PPh) → verifikasi pengembalian: Dr Bank / Cr 1103-01-14 (seperti sistem).
9. ~~PPh bisa ditanggung perusahaan (pilihan Perlakuan PPh dipotong / ditanggung).~~ Dihapus ER-R-11: PPh selalu dipotong dari vendor, tidak ada pilihan perlakuan dan tidak ada Beban PPh ditanggung.

10. **ER-R-11 (2026-12-18):** kasbon 2 jt, realisasi 1.960.000, PPh 40.000 → lebih kasbon 40,000 (dari PPh) tetapi jurnalnya ke PPh: Dr Biaya 2,000,000 / Cr Hutang PPh 40,000 / Cr 1103-01-14 1,960,000 (tanpa 1103-01-15). Uang 40,000 dikembalikan lewat tab Pengembalian Kasbon (Dr Bank / Cr 1103-01-14), PPh dibayar perusahaan manual. Realisasi = dibayar ke vendor; item kena PPh dipilih pelapor (centang).

**Perlu dikonfirmasi (diisi user):**
1. Kasus campuran (belanja lebih kecil dari kasbon **dan** ada PPh): mockup lebih kasbon = bagian PPh (Cr 1103-01-14) + bagian belanja lebih kecil (1103-01-15), dikembalikan sekali, Jurnal 2 Dr Bank / Cr 1103-01-14 sebesar total (seperti sistem). Sudah sesuai?
2. Sistem sekarang: jurnal ER mendebit lebih kasbon ke 1103-01-15, tetapi Jurnal 2 pengembalian (migrasi 007) mengkredit 1103-01-14, sehingga untuk lebih kasbon biasa saldo 1103-01-15 tertinggal. Mockup mengikuti sistem. Mau diseragamkan (ER tanpa 1103-01-15, atau Jurnal 2 kembali ke 1103-01-15)? Perlu konfirmasi Accounting.

Data kasbon, nomor dokumen, dan bank hanya contoh. Kasbon KS-2026-00354 diambil dari rekaman.
