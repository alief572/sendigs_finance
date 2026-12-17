# Expense: PPN & PPh (to-be, ER-R-01..10)

Menu **Pengeluaran Non Pembelian → Expense** (modul `application/modules/expense`). Usulannya: di **Expense Report** (atas kasbon) dan **Tambah Expense** (Expense Langsung tanpa kasbon) ada field **PPN**, **PPh 21**, dan **PPh 23**. Realisasi = DPP, dibayar ke vendor = DPP + PPN − PPh. PPh yang dipotong disetor sendiri oleh karyawan dari sisa uang kasbon, jadi tidak dikembalikan ke kantor.

Mockup ini **terpisah dari Cash Advance** (`../cash-advance/`). Expense Report Project (`expense_report_project`) adalah menu lain.

Sumber:
- rekaman `specs/input/Expense Report.mp4`;
- kode `application/modules/expense` versi `origin/development` (`views/index.php`, `views/form_report.php`, `views/form.php`, `controllers/Expense.php`: `set_jurnal_expense`, `approve`, `verifikasi_pengembalian_approve`);
- COA pajak dari Payment (`pembayaran_material`).

Permintaan dan keputusan: `../requests.md` ER-R-01..07.

## Isi folder

| File | Isi |
|---|---|
| `index.html` | Mockup tampilan menu Expense: tab Laporan Expense / Pengembalian Kasbon / Lebih Expense, modal *Pilih Kasbon*, form *Pertanggungjawaban Kasbon*, form *Expense Langsung (Direct Expense)*, alur persetujuan (Pelapor → Dept Head Finance → Direktur, ganti peran di **Login sebagai**), upload bukti dan verifikasi pengembalian, serta menu **Jurnal All** dan **Report Jurnal All** (Accounting). Tampilan Jurnal All mengikuti sistem (`jurnal_all/views/workspace.php`, `preview.php`, `assets/js/jurnal-all.js`; CSS dan pola dari `../po/index.html`): kartu per sumber, tab, filter, tabel, dan detail jurnal + Posting. Perubahan bergaris putus oranye / BARU. Ringkasan dan keputusan ada di *Ringkasan perubahan*. Kerangka CSS disalin dari `../petty-cash/index.html` |
| `studi-kasus-pph-kasbon-2jt.docx` | Penjelasan untuk user: kasbon 2 juta dengan PPh 23 dipotong dari vendor vs ditanggung perusahaan (cara isi, hasil footer, jurnal, alasan, kesalahan input) |
| `fr-nfr-expense-pajak.md` | Functional & Non-Functional Requirements (FR-01..14, NFR-01..06), status implementasi terhadap kode, usulan perubahan data, catatan kepatuhan |
| `erd-expense-pajak.drawio` | ERD: tr_kasbon, tr_expense (+ kolom BARU nilai_ppn / nilai_pph21 / nilai_pph23), tr_expense_detail, tr_expense_detail_file, tr_jurnal, coa_master, lanjutan Request Payment |
| `flow-expense-pajak.drawio` | Flow proses (lane Pelapor, Sistem, Dept Head Finance, Direktur, Finance/Accounting): pengisian → approval → jurnal ke Jurnal All → lanjutan selisih (lebih kasbon / 0 / lebih expense) → posting |
| `build_diagrams.py` | Generator kedua diagram (`py build_diagrams.py`). Ubah di sini, lalu jalankan ulang |
| `smoke-test.js` | Smoke test jsdom (53 pemeriksaan). `node specs/docs/expense-report-pajak/smoke-test.js` (set `JSDOM_PATH` bila jsdom tidak terpasang) |

## As-is

- **Expense Report**: pilih kasbon, lalu isi Rincian Kasbon vs Realisasi per item. Tidak ada PPN/PPh.
  - Jurnal saat Direktur menyetujui: Dr COA item / Cr 1103-01-14.
  - Lebih kasbon → Dr 1103-01-15 Piutang Kelebihan Kasbon, lalu tab Pengembalian Kasbon (upload bukti → verifikasi Finance → Jurnal 2 Dr Bank / Cr 1103-01-15).
  - Lebih expense → Cr 9999-99-99, lalu tab Lebih Expense.
- **Tambah Expense** (Direct Expense): baris pengeluaran (Tipe, Akun COA, Qty × Harga), TOTAL PENGELUARAN EXPENSE, dan Daftar Alokasi Akun Pembebanan (COA).
- PPN/PPh per baris hanya ada di **Payment**: Dr 1106-01-06 PPN DN Disetor, Cr 2104-01-02 / 2104-01-03.

## To-be

| Bagian | Perubahan |
|---|---|
| Expense Report: footer | Realisasi diisi sebesar **DPP**. + field **PPN**, **PPh 21**, **PPh 23** (nominal, diisi pelapor), **TOTAL DIBAYAR KE VENDOR** = DPP + PPN − PPh, dan **PPh DISETOR KARYAWAN** (dari sisa uang kasbon). **Selisih Kontrol = Kasbon − Dibayar − PPh disetor = Kasbon − DPP − PPN**. Kolom rincian item tidak berubah |
| Lebih kasbon / lebih expense | Sisa uang karena PPh dipakai karyawan untuk menyetor PPh, jadi tidak jadi lebih kasbon. Kalau PPN/PPh tidak diisi, hasilnya sama dengan sekarang |
| Tambah Expense | Field yang sama. TOTAL DIBAYAR KE VENDOR, PPh DISETOR KARYAWAN, dan TOTAL EXPENSE (DPP + PPN) = yang diganti ke karyawan. Di Daftar Alokasi, baris kredit ditampilkan dalam kurung |
| Jurnal / alokasi | Posisi PPN/PPh sama dengan Payment: + Dr 1106-01-06 PPN DN Disetor, + Cr 2104-01-02 / 2104-01-03 Hutang PPh (dipotong). Karena PPh disetor karyawan: + Dr 2104-01-02 / 2104-01-03 Hutang PPh (disetor karyawan) |
| Jurnal All | Jurnal Expense Report (termasuk baris PPN / PPh) masuk **Jurnal All** (`tr_jurnal`, Pending, nomor `NNNNN-AJV-{bulan}-{tahun}`) saat **Direktur menyetujui**, sama seperti sekarang. Muncul di tab **Expense Report** (No. Referensi = no kasbon, Keterangan "Realisasi Kasbon - nama"), lalu setelah Posting pindah ke Report Jurnal All. Expense Langsung dikredit 9999-99-99. Pengembalian kasbon masuk saat diverifikasi (nomor `NNNNN-BUM-…`, jenis Pengembalian Kasbon) |
| Laporan Expense (index) | + kolom **No. Kasbon** setelah No Dokumen, untuk menelusuri Expense berasal dari kasbon mana. Expense Langsung tampil "-" |
| Baris PPh | Satu baris: di sisi kiri dropdown **jenis PPh** (PPh 21 / PPh 23, satu jenis per laporan) dan **perlakuan**, di sisi kanan nominal (ER-R-10) |
| Perlakuan PPh | Pilihan per laporan: **Dipotong dari vendor** (default; dibayar = DPP + PPN − PPh) atau **Ditanggung perusahaan** (vendor terima DPP + PPN penuh; PPh ditalangi karyawan, dijurnal Dr *Beban PPh ditanggung perusahaan (COA diisi user)*, dan ikut jadi lebih expense). Nilai PPh diisi manual. PPN tidak perlu pilihan karena selalu di atas DPP |
| Upload | Tidak ada upload tambahan untuk PPN/PPh |

Contoh KS-2026-00342 (kasbon 2,000,000): DPP 2,000,000, PPh 23 2% 40,000. Dibayar ke vendor 1,960,000, lalu sisa uang 40,000 disetor karyawan sebagai PPh 23. Tidak ada lebih kasbon.

| Akun | Debit | Kredit |
|---|---|---|
| 5107-01-05 Biaya (DPP) | 2,000,000 | |
| 2104-01-03 Hutang PPh 23 (dipotong) | | 40,000 |
| 2104-01-03 Hutang PPh 23 (disetor karyawan) | 40,000 | |
| 1103-01-14 Piutang Lain-lain Konsultan | | 2,000,000 |

Kalau ada PPN, tambah Dr 1106-01-06. Lebih kasbon / lebih expense tetap memakai 1103-01-15 / 9999-99-99.

## Keputusan user (2026-12-17)

1. PPh disetor karyawan langsung, tidak dikembalikan ke kantor. Kalau PPN/PPh tidak diisi, selisih tetap jadi lebih kasbon / lebih expense.
2. Kasus utama: aktual = kasbon, dan selisih karena PPh dialokasikan ke PPh, bukan ke lebih kasbon.
3. Ada field PPN dan PPh untuk diisi.
4. Tidak ada upload file tambahan.
5. Tambah Expense juga diberi field PPN/PPh.
6. COA dan posisi debit/kredit PPN/PPh sama dengan Payment: 1106-01-06 (Dr), 2104-01-02 / 2104-01-03 (Cr).
7. Rumus dibayar = DPP + PPN − PPh. PPh yang disetor karyawan dicatat Dr Hutang PPh (opsi A), supaya jurnal balance tanpa lebih kasbon.
8. Jurnal lanjutan tidak ada PPN/PPh lagi. Lebih expense → Request Payment → Payment: Dr 9999-99-99 / Cr Bank (field PPN/PPh di Payment dikosongkan, karena sudah dicatat di Expense Report). Lebih kasbon → verifikasi pengembalian: Dr Bank / Cr 1103-01-15 Piutang Kelebihan Kasbon.
9. PPh bisa **ditanggung perusahaan** (vendor menerima penuh, PPh ditalangi karyawan → lebih expense). Usulan: pilihan Perlakuan PPh; nilai PPh manual; COA beban diisi user.

**Perlu dikonfirmasi:** No COA Beban PPh ditanggung perusahaan.

Data kasbon, nomor dokumen, dan bank hanya contoh. Kasbon KS-2026-00354 diambil dari rekaman.
