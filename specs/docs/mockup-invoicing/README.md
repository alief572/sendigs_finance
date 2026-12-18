# Paket Invoicing + Penerimaan Piutang (UMKM Non-PKP): mockup, FR & NFR, ERD, serah terima

Satu paket mockup untuk perlakuan PPN **UMKM Non-PKP (Omzet ≤ Rp4,8 M, PPh Final 0,5%)**, dari invoice sampai penerimaan piutangnya.
Buka `index.html` langsung di browser; tidak butuh server atau backend (ikon Font Awesome dimuat dari cdnjs).
Kedua halaman saling terhubung lewat menu samping: **Finance › Invoicing** dan **Penerimaan › Penerimaan Piutang**.
FR & NFR: [`fr-nfr-umkm-non-pkp.md`](fr-nfr-umkm-non-pkp.md). ERD: [`erd-umkm-non-pkp.drawio`](erd-umkm-non-pkp.drawio). Pemasangan, test, dan UAT untuk IT: [`serah-terima-umkm-non-pkp.md`](serah-terima-umkm-non-pkp.md). Terpisah dari dokumen dan mockup Monitoring Piutang.

| File | Isi |
|---|---|
| `invoicing-saat-ini.html` | **Invoicing saat ini (as-is, INV-R-26)**: tiruan menu Invoicing yang berjalan di `origin/development`, tanpa perubahan. Lihat bagian "Mockup Invoicing saat ini" |
| `smoke-test-saat-ini.js` | Smoke test `invoicing-saat-ini.html` (77 pemeriksaan, termasuk Tanda Terima, Alamat Amplop, dan invoice non konsultasi di tab Invoiced): `node specs/docs/mockup-invoicing/smoke-test-saat-ini.js` |
| `index.html` | **Invoicing**: Daftar invoice (tab Konsultasi, Non Konsultasi, **Invoiced**) + Buat/Detail invoice konsultasi dengan perlakuan PPN UMKM Non-PKP |
| `penerimaan-piutang.html` | **Penerimaan Piutang**: form Proses Penerimaan + popup alokasi & jurnal untuk invoice UMKM (PPh Final 0,5%) |
| `smoke-test.js` | Smoke test Invoicing (jsdom, 66 cek); di akhir ikut menjalankan `smoke-test-penerimaan.js` (91 cek) |
| `smoke-test-penerimaan.js` | Smoke test Penerimaan Piutang: 5 kasus Excel × dipotong/setor sendiri, batch campuran, validasi, Proses |
| `fr-nfr-umkm-non-pkp.md` | **FR & NFR** UMKM Non-PKP dan tab Invoiced (UMKM-FR-01 s.d. 07, UMKM-NFR-01 s.d. 05) |
| `erd-umkm-non-pkp.drawio` | **ERD** tabel yang dipakai invoice dan penerimaan UMKM (buka dengan draw.io / app.diagrams.net) |
| `serah-terima-umkm-non-pkp.md` | **Serah terima ke IT**: aturan, data, konfigurasi COA, file yang berubah, pemasangan, test, use case, UAT |

> **Status per 10 Nov 2026**: mockup ini sudah disamakan dengan aplikasi (kolom Tanggal Invoice dan Tim, badge Journaled, filter Tahun Konsultasi berfungsi, Company jurnal mengikuti SPK, form memakai `<form>` dan `required`). Kode UMKM dan tab Invoiced sudah ada di `development`; lihat `fr-nfr-umkm-non-pkp.md` untuk status per fitur.

## Sumber

- **Invoicing**: tampilan mengikuti aplikasi saat ini sesuai video `specs/input/Invoicing/Invoice Eksisting.mp4`.
  CSS diambil dari `assets/css/invoicing.css`, struktur dari `application/modules/invoicing/views/index.php` dan `consulting_invoice.php`.
  Jurnal dari `specs/input/Invoicing/Prosedur Jurnal Invoicing.xlsx`, kolom O–P.
- **Penerimaan Piutang**: tampilan mengikuti `application/modules/penerimaan_uang/views/add.php` (form + modal), `views/consulting_process.php`
  (isi popup) dan `assets/css/mockup_ui.css`. Jurnal dari `specs/input/Invoicing/Prosedur Jurnal Invoicing & Penerimaan.xlsx`,
  sheet **"Jurnal Penerimaan"** (kolom I–J = PPh Final dipotong customer, K–L = PPh Final disetor sendiri).
  Logika hitung meniru `Penerimaan_calculation::tax_calc`, `Consulting_receipt::invoice_context` dan `Invoice_consulting::receipt_journal`.

## Yang berubah (garis putus-putus ungu; toggle "Tandai perubahan" di header)

### Invoicing

1. **Perlakuan PPN** punya opsi baru **UMKM Non-PKP**. PPN tidak ditagihkan: DPP tetap dihitung (11/12), PPN 0, Total tagihan = Piutang awal = penjualan (termasuk di cetakan invoice). Jurnal hanya
   **Piutang Dagang Usaha (D)** dan **COA Penjualan (K)**, tanpa baris PPN. Deskripsi berakhiran `- UMKM Non-PKP`.
2. **Tab baru "Invoiced"** berisi record invoice yang sudah terbit:
   - kolom Dokumen (no. invoice, tanggal, SPK, PO), Customer & Project (+ TOP), Company, Perlakuan PPN, Nilai (Penjualan, PPN, Total tagihan, Saldo piutang), Status, Aksi;
   - **card Total Invoiced** di paling atas (Total Invoiced + jumlah invoice, Penjualan, PPN, Saldo piutang) yang mengikuti filter dan pencarian (UMKM-FR-07);
   - filter Tahun, Bulan invoice, **Company** (STM, Vuca, Sustain; Vuca belum punya data contoh), Perlakuan PPN; pencarian;
   - **Ekspor Excel** mengunduh file `.xlsx` sungguhan berisi invoice yang tampil, dengan baris Total (rumus SUM). Format sama dengan aplikasi: Persen TOP teks, baris filter `Tahun: … | Bulan: … | Company: … | Perlakuan PPN: …`, nama file `Invoiced_<tahun>_<bulan>_<COMPANY>_<PPN>.xlsx` (`Semua` bila tidak difilter). Pencarian mencakup no. invoice, SPK, customer, project, no. PO, dan no. faktur; Dibuat di browser dengan SheetJS dari cdnjs, jadi butuh internet saat mockup dibuka;
   - Aksi: Lihat invoice (detail read-only beserta jurnal), Cetak invoice, Cetak kwitansi.
3. **Tab Konsultasi** hanya menampilkan TOP yang **belum ditagihkan** (filter Status tagihan dihapus).
   Setelah **Simpan invoice**, baris pindah ke tab Invoiced.

### Penerimaan Piutang

1. Invoice UMKM: DPP tetap dihitung, PPN 0. Batas PPh = **PPh Final 0,5% × penjualan**, bukan PPh 23 2%. Kolom PPh berjudul "PPH 23 / PPh Final".
2. Label pilihan potong/tidak potong diganti dari "PPH23 Dipotong" menjadi **"PPh 23/PPh Final Disetor"**. **Dipotong PPh**: PPh Final yang dipotong customer dijurnal ke **Beban PPh Final (D)**, bukan PPh 23 Disetor.
3. **Tidak Dipotong PPh** (setor sendiri): bank menerima penuh, jurnal ditambah **Beban PPh Final (D) / Hutang PPh Final (K)**.
   Keterangan "PPh Final 0,5% setor sendiri: X" tampil di baris invoice.
4. COA Beban/Hutang PPh Final **dikosongkan** (belum ada di master). Di bawah jurnal muncul catatan bahwa posting ke accounting ditolak sampai COA diisi.
5. Deskripsi jurnal berakhiran `- UMKM Non-PKP`. Invoice PKP di batch yang sama tetap memakai PPh 23 2% (kasus 6).

Data PT JTEKT di Invoicing diambil dari video; data lain dummy. Company data contoh: STM dan Sustain (Vuca belum ada contoh). Kedua halaman memakai data dummy masing-masing (invoice yang disimpan di
halaman Invoicing tidak otomatis muncul di Penerimaan Piutang). Nominal Penerimaan Bank di mockup bisa diubah; di aplikasi nilainya dari
Alokasi Penerimaan Bank.

## Pertanyaan terbuka

- Kawasan Berikat masih menampilkan DPP/PPN dan Total tagihan termasuk PPN (perilaku lama). Perlu ikut dibuat PPN 0 seperti UMKM?
- Cetakan invoice UMKM: baris PPN 0.00 ditampilkan atau disembunyikan?
- Label "PPh 23" di daftar dan detail Penerimaan (mis. "Potong PPh 23", "Total PPh 23") ikut diganti "PPh 23/PPh Final"?
- Card Total Invoiced + Ekspor Excel `.xlsx` (UMKM-FR-07) sudah sesuai? Bila ya, dibuat di aplikasi.
- Apakah invoice Vuca dan invoice lama juga ikut tampil di tab Invoiced?
- Nomor COA Beban PPh Final dan Hutang PPh Final.
- Kurang bayar dengan setor sendiri: Hutang PPh Final dicatat penuh (10.000) di penerimaan pertama, mengikuti Excel. Benar begitu, atau proporsional terhadap nilai yang diterima?

## Smoke test

```
node specs/docs/mockup-invoicing/smoke-test.js
```

Menjalankan kedua halaman. Butuh paket `jsdom` (dari `node_modules`, atau arahkan dengan env `JSDOM_PATH`).

## Mockup Invoicing saat ini (as-is, INV-R-26, 30-Nov-2026)

`invoicing-saat-ini.html` meniru menu **Finance › Invoicing** apa adanya, sebagai dasar sebelum ada perubahan. Sumber: kode di `origin/development` (bukan working copy lokal, yang berbeda):
- CSS `assets/css/invoicing.css` dan JS `assets/js/invoicing/consulting.js`, `consulting-form.js`, `non-consulting-form.js`, `save-feedback.js`, `vuca-form.js`, `action-menu.js` **disalin utuh** ke halaman (perhitungan, jurnal, validasi simpan, dan dropdown Aksi sama persis).
- Markup dari `views/index.php`, `consulting_invoice.php`, `non_consulting_items.php`, `add_invoice_vuca.php`, `view_invoice_vuca.php`, `list_penawaran_non_kons.php`. Isi baris dan aksi dari `Invoicing_model::get_data_spk`, `Invoicing::get_data_quotation_non_konsultasi`, `_render_status_invoice_non_kons`, `_render_action_invoice_non_kons`.

Isi:

| Halaman | Isi |
|---|---|
| Daftar invoice, tab **Konsultasi** | TOP plan tagih yang **belum ditagihkan** (filter Tahun dari tanggal aktual plan tagih), badge jumlah. Aksi **Buat Invoice** / **Buat Invoice Vuca** (company Vuca). Ekspor Excel |
| Tab **Non Konsultasi** | Invoice non konsultasi: No. Invoice, Kepada, Company, No. Penawaran, Penjualan, PIC, Revisi, Status (Invoice Created / Closed). Aksi Lihat, Edit, Cetak invoice, Cetak kwitansi (Closed: hanya cetak). Tombol **Buat invoice** → List Penawaran Non Konsultasi. Catatan: filter Tahun di tab ini tidak dipakai oleh server (`get_data_quotation_non_konsultasi` tidak membaca `filter_tahun`), di mockup juga begitu |
| Tab **Invoiced** | Card Total Invoiced / Penjualan / PPN / Saldo piutang (ikut filter + pencarian), filter Tahun (ada Semua tahun), Bulan invoice, Company (multi, STM/VUCA/SUSTAIN), Perlakuan PPN. Kolom Nilai (Penjualan, PPN, Total tagihan, Saldo piutang); nomor invoice link ke Follow Up Piutang. Badge Invoiced, Journaled, Close |
| Dropdown **Aksi** | Lebih dari 1 aksi digabung jadi tombol "Aksi" (`action-menu.js`): Lihat invoice / Lihat invoice Vuca, Cetak invoice, Cetak kwitansi |
| Modal cetak | Print Invoice / Print Kwitansi (Company wajib + Keterangan Print), Print Invoice Vuca / Kwitansi Vuca (Keterangan saja), Print Invoice Non Konsultasi (Company) |
| **Buat / Detail invoice konsultasi** | Customer & dokumen, Tanggal, Nomor (preview), Nomor PO*, Nomor faktur*, Perlakuan PPN (PKP / WAPU / Kawasan Berikat / UMKM Non-PKP), Rincian TOP, COA penjualan (4 pilihan), Ringkasan tagihan, Jurnal invoice live, Simpan (SweetAlert) |
| **Buat / Detail invoice Vuca** | Tanpa PPN, PPh Final 0,5% mengurangi piutang; jurnal Piutang + PPh Final Disetor / Penjualan |
| **List Penawaran Non Konsultasi** + **Buat / Edit / Detail invoice non konsultasi** | Penawaran (Draft / Invoice Created), Buat invoice, Tutup penawaran (konfirmasi). Form non konsultasi: rincian item (tambah/hapus), biaya kirim, COA penjualan + Penjualan Lain-lain |

Tidak dimockup (di mockup muncul catatan): isi cetakan PDF invoice / kwitansi, file Ekspor Excel, Pengaturan COA, halaman Follow Up Piutang. Data contoh dummy; nomor COA PPN WAPU contoh. Data tersimpan di localStorage browser; **Reset data** mengembalikan data contoh.

## Perubahan: Cetak Tanda Terima dan Alamat Amplop (INV-R-27, 30-Nov-2026)

Ditandai garis putus oranye / BARU di `invoicing-saat-ini.html` (toggle "Tandai perubahan" di header). Format dari user: `specs/input/Invoicing/Tanda Terima.docx` dan `specs/input/Invoicing/NAMA PT DAN ALAMAT AMPLOP.docx`.

**Di mana:** tab **Invoiced**, menu **Aksi** per invoice, bertambah dua aksi setelah Cetak kwitansi: **Cetak tanda terima** dan **Cetak alamat amplop**. Berlaku untuk invoice konsultasi, Vuca, dan **non konsultasi** (INV-R-28). Tab Konsultasi dan Non Konsultasi tidak berubah.

### Print Tanda Terima

| Isian modal | Aturan |
|---|---|
| Company (kop) * | Pilihan Company seperti Print Invoice/Kwitansi; **default company invoice**, bisa diganti. Kop mengikuti pilihan: STM, Sustain, Vuca |
| Tanggal | **Mengikuti tanggal invoice** (read-only), format "5 November 2026" |
| Kepada | Nama customer (huruf besar), read-only |
| Attn * | **Bisa diedit** (INV-R-28). Default "Finance Dept" sesuai format; tercetak di kotak tujuan |
| List lampiran * | **Bisa diedit**: Keterangan + Jumlah per baris, tambah / hapus baris, nomor urut otomatis. Default sesuai format: `Invoice : <no invoice>` 1, `Faktur Pajak` 2, `Form PPh 23` 1. Minimal 1 baris, keterangan wajib, jumlah bilangan bulat ≥ 1 |
| Nama penanda tangan (pengirim) * | Default **Aas Khoerunnisa**, bisa diubah |

Hasil cetak (A4, Save as PDF): kop company + kotak tujuan di kanan, judul **Tanda Terima** dan **No. : ......... (dikosongkan, diisi tangan)**, tabel No / Keterangan / Jumlah, "Tanggal : <tanggal invoice>", nama company pengirim + kolom Penerima, tanda tangan "( <penanda tangan> )" dan "(            )", NB email Finance@sentralsistem.com.

### Print Alamat Amplop

| Isian modal | Aturan |
|---|---|
| Company (pengirim) * | Default company invoice, bisa diganti; blok pengirim mengikuti pilihan |
| Kepada Yth. | Nama customer (huruf besar), read-only |
| Alamat | Alamat customer dari SPK / penawaran, read-only |
| Up / Attn * | **Bisa diedit** (PIC kadang berbeda dengan penerima invoice). Default "Finance Dept." |

Hasil cetak: bingkai biru membulat, "Kepada Yth. :", nama PT, alamat, "Attn : <isian>", blok pengirim (nama company, alamat MTH Square, telp/fax, website, email).

### Kop per company

| Company (id kons_tr_company) | Kop Tanda Terima | Blok pengirim amplop |
|---|---|---|
| STM (selain 3/4/5) | Logo Sentral Sistem Consulting (gambar dari Tanda Terima.docx) + alamat MT. Haryono Square, telp, fax, email | SENTRAL SISTEM CONSULTING + alamat |
| Sustain (3) | `assets/images/sentral_sustain.png` (kop yang sudah dipakai cetakan lain) | PT. SENTRAL SUSTAINABILITY CONSULTING + alamat |
| Vuca (4/5) | Sementara `assets/images/logo_vuca.png`; **kop final dari IT** (keputusan user) | PT VUCA STRATEGI BISNIS + alamat; final mengikuti kop dari IT |

Nama company di bawah tanggal tanda terima: PT. Sentral Tehnologi Managemen / PT. Sentral Sustainability Consulting / PT. Vuca Strategi Bisnis (sama dengan kwitansi).

### Catatan untuk developer

- Pola sama dengan Print Invoice / Kwitansi: modal → buka cetakan di tab baru. Endpoint usulan: `print_tanda_terima/{id}/{company}` dan `print_alamat_amplop/{id}/{company}`, isian modal dikirim bersama permintaan cetak (tidak disimpan).
- **Isian tidak disimpan** (INV-R-29): setiap kali modal dibuka, company, list lampiran, Attn, penanda tangan, dan Up/Attn amplop kembali ke default. **Pengecualian (INV-R-30, 18-Des-2026): alamat amplop** disimpan ke `tr_invoicing.address` saat Cetak dan terisi otomatis di cetakan berikutnya. Tidak perlu kolom / tabel baru; endpoint cukup `print_tanda_terima` dan `print_alamat_amplop` yang menerima isian dari modal.
- `assets/js/invoicing/action-menu.js`: tambah label `Print Tanda Terima` → "Cetak tanda terima" (fa-file-text-o) dan `Print Alamat Amplop` → "Cetak alamat amplop" (fa-envelope-o).
- Tidak ada jurnal dan tidak mengubah data invoice.

### Keputusan user (30-Nov-2026)

| Pertanyaan | Jawaban |
|---|---|
| Kop ditentukan bagaimana | Pilih Company, default company invoice |
| No. Tanda Terima | Dikosongkan, diisi tangan |
| Nama penanda tangan | Bisa diedit, default Aas Khoerunnisa |
| Default list lampiran (30-Nov-2026) | "pakai default yang di format aja, yang penting masih bisa diedit": Invoice 1, Faktur Pajak 2, Form PPh 23 1 untuk semua jenis invoice |
| Attn di Tanda Terima | Bisa diedit |
| Invoice non konsultasi | "boleh tuh yang Invoiced termasuk yang non konsultasi, jangan yang konsultasi aja" → lihat bagian INV-R-28 |
| Alamat pengirim amplop Sustain / Vuca | Sama dengan STM (MTH Square), "karena memang sama" |
| Isian disimpan per invoice | "yang b aja ya": **tidak disimpan**, setiap cetak kembali ke default (INV-R-29) |
| Alamat / kop Vuca | "nanti kop dari IT aku aja" |

## Perubahan: tab Invoiced juga berisi invoice non konsultasi (INV-R-28, 30-Nov-2026)

Sekarang tab Invoiced hanya berisi invoice konsultasi dan Vuca (`get_data_spk` dari plan tagih). Usulan: ikut menampilkan invoice **non konsultasi** (`tr_invoicing.non_kons = 1`), supaya tanda terima dan amplop semua invoice bisa dicetak dari satu tempat. Tab Non Konsultasi tetap seperti sekarang.

| Kolom tab Invoiced | Invoice non konsultasi |
|---|---|
| Dokumen | Nomor invoice + label **Non Konsultasi**; baris kedua "Penawaran: <no. penawaran>" (bukan SPK). Tanpa link Follow Up Piutang (Follow Up saat ini hanya invoice konsultasi) |
| Tanggal Invoice | Tanggal invoice |
| Customer & Project | Customer; "Project" = keterangan penawaran (kolom Penjualan di tab Non Konsultasi) |
| Company | Company invoice |
| Tim | **PIC** penawaran (tidak ada Project Leader / Sales) |
| Perlakuan PPN | Perlakuan PPN invoice |
| Nilai (Rp) | Penjualan, PPN, Total tagihan, Saldo piutang dari `tr_invoicing` |
| Status | Invoiced (+ Close bila invoice di-close) |
| Aksi | Sama dengan tab Non Konsultasi (Lihat invoice, Cetak invoice non konsultasi, Cetak kwitansi; tanpa Lihat bila Closed) + **Cetak tanda terima** + **Cetak alamat amplop**. Edit tetap dari tab Non Konsultasi |

- Filter Tahun / Bulan (tanggal invoice), Company, Perlakuan PPN, dan pencarian (termasuk nomor penawaran dan PIC) berlaku untuk keduanya. Card Total Invoiced, badge jumlah tab, dan **Ekspor Excel tab Invoiced ikut menghitung** invoice non konsultasi.
- Urutan: tanggal invoice terbaru dulu, konsultasi dan non konsultasi bercampur.
- Untuk developer: `invoiced_rows` / `get_data_spk(filter_status=invoiced)` / `invoiced_summary` / `download_invoiced` perlu menggabungkan invoice non konsultasi (UNION atau query kedua), dengan mapping kolom di atas.
