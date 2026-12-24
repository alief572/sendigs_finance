# Test case: RFQ, Metode Pembelian, Master Supplier (mockup to-be)

Dipisah dari `specs/docs/po/test-case-po.md` (PO-R-78). Mockup yang dipakai tetap satu: [`../po/index.html`](../po/index.html), supaya alur Metode Pembelian → RFQ → PO bisa dicoba utuh. Kolom **Hasil** diisi saat mencoba: ✓ kalau sesuai, atau tulis apa yang terlihat kalau tidak sesuai.

## Persiapan

1. Buka `specs/docs/po/index.html` di browser (Chrome / Edge).
2. Klik **Reset data** di bar atas.
3. Data contoh RFQ: **RFQ-2611-001** (kalibrasi, 3 penawaran, ditutup, Menunggu Approval), **RFQ-2611-002** (ESG, KMI masuk, SAN belum → Menunggu Penawaran), **RFQ-2611-003** (trainer ISO 37001, Disetujui).
4. Lanjutan setelah Create PO (Approval PO, Receive Invoice, Incoming, Payment) ada di `specs/docs/po/test-case-po.md`.

## Case RFQ-1: Metode Pembelian seperti sistem, RFQ hanya untuk PR metode PO (PO-R-78, PO-R-82)

Langsung setelah Reset data. Tampilan dan proses sama dengan menu Metode Pembelian di sistem (`pr_new.php`, `add_rfq.php`).

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| R1.1 | **Purchase → Metode Pembelian** | Judul *Pembelian Non-Material & Jasa >> Metode Pembelian*, tombol **Add**, filter **All Category**. Tabel PR yang sudah punya metode: #, No PR, Tgl PR, Departemen, Category, Nominal, Metode Pembelian, By, Date, tombol mata. Badge menu = **2** (PR yang belum punya metode) | |
| R1.2 | Lihat badge | PR lain **PO** (merah), PRN26110068 **NON PO** (biru, = Kasbon), PRN26110069 **Pembelian Cash** (hijau, = Direct Payment). PRN26110066 / 67 tidak ada di daftar | |
| R1.3 | Filter **Departemen**; klik tombol mata PRN26110047 | Hanya category DEPARTEMEN. Pop-up **DETAIL**: Name Barang, Qty, Tgl Dibutuhkan | |
| R1.4 | **RFQ → Buat RFQ**; **Purchase Order → Create PO** | PRN26110066 / 67 (belum dipilih), PRN26110068 (NON PO), PRN26110069 (Cash) **tidak** muncul | |
| R1.5 | Metode Pembelian → **Add** | Form: Metode Pembelian (Select Type / PO / NON PO / Cash / Direct Payment), Category (MATERIAL / STOK / DEPARTEMEN / ASSET), tombol Create + Back, tabel PR yang belum punya metode (No PR, Tanggal PR, Material Name, Category, Nominal, Dibutuhkan, Request By, Request Date, Document) | |
| R1.6 | **Create** tanpa isi apa pun; lalu pilih PO saja; lalu pilih Category DEPARTEMEN tanpa centang | Berturut-turut ditolak: *Jenis Pembelian Not Select*, *Category Not Select*, *Checklist Minimal One Component* | |
| R1.7 | Centang PRN26110066 → Create → **Yes, Process it!** | *PO PR Grouping Success!*; kembali ke daftar, PRN26110066 badge **PO**, badge menu jadi 1 | |
| R1.8 | Add → NON PO → DEPARTEMEN | PRN26110066 sudah tidak ada (metode tidak bisa diubah). Centang PRN26110067 → Create → *Non PO PR Grouping Success!* | |
| R1.9 | Buat RFQ | PRN26110066 muncul, PRN26110067 tidak. Buat RFQ (supplier KMI) | Nomor **RFQ-2611-004** (format RFQ-YYMM-NNN) |
| R1.10 | **Approval Pemilihan** | Teks approver: **Management / Direktur** | |

## Case RFQ-2: RFQ, penawaran, tutup penawaran, perbandingan, pemilihan, approval, Create PO (PO-R-48, 50–54, 58, 59) (dulu Case 13 di test-case-po.md)

Langsung setelah Reset data. Contoh: RFQ-2611-001 (kalibrasi, 3 penawaran, ditutup, Menunggu Approval), RFQ-2611-002 (ESG, KMI masuk, SAN belum → Menunggu Penawaran), RFQ-2611-003 (trainer ISO 37001, Disetujui).

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| R2.1 | **Purchase → RFQ** (menu terpisah dari **Perbandingan Penawaran**, PO-R-68) | 3 RFQ contoh; kolom penawaran masuk x / y | |
| R2.2 | **Purchase Order → Create PO** | PR PRN26110060 / 61 terkunci (tag nomor RFQ + status); PRN26110062 bisa dicentang (tag hijau "Disetujui · PO dari hasil RFQ") | |
| R2.3 | Centang PRN26110056 → Proses PO | **Penunjukan langsung (tanpa RFQ)**; tanpa alasan ditolak | |
| R2.4 | Centang PRN26110062 → Proses PO | Langsung form PO terisi hasil RFQ-2611-003 (CV MITRA TRAINING INDONESIA, 4.800.000, TOP Progress 100%, banner "Dari RFQ-2611-003"); dicampur PR lain ditolak (1 RFQ = 1 PO) | |
| R2.5 | RFQ → **Buat RFQ** → pop-up: centang PR PRN26110056 → Lanjut → **Pilih supplier** HIS + KMI → **Buat RFQ** (tanpa batas penawaran, PO-R-72) | RFQ baru, sub nomor -001 / -002, status Menunggu Penawaran. Tanpa PR / supplier / batas ditolak | |
| R2.6 | Tab **Penawaran**: lengkapi **spesifikasi diminta**; gear supplier → **Print RFQ** / **Email RFQ** | Print REQUEST FOR QUOTATION memuat spesifikasi; email ke alamat master, lampiran PDF; tercatat "terkirim" | |
| R2.7 | Gear → **Catat harga dari supplier** HIS (form berketerangan *Diisi Purchasing, bukan supplier*; detail RFQ punya kotak *Cara mengisi*) 6.200.000 | Harga wajib; **TOP terstruktur** (default Progress 100%, nilai dari total); lead time, berlaku s.d., **upload file** opsional (format pdf / jpg / png). Tab Perbandingan & Pemilihan masih terkunci; **Tutup penawaran** terkunci ("1 supplier belum ada penawaran") | |
| R2.8 | Catat harga dari supplier KMI 5.900.000, spesifikasi ditawarkan, TOP DP 30% + Progress 70% | TOP harus total 100%. Setelah semua supplier berstatus, **Tutup penawaran** aktif | |
| R2.9 | **Tutup penawaran** | Pindah otomatis ke menu **Perbandingan Penawaran** (tanpa sub-tab); penawaran terkunci; di menu RFQ hanya tampil penawaran + tombol *Buka perbandingan*. Perbandingan: total HIS 6.882.000, KMI 6.549.000 (**Termurah**), spesifikasi diminta vs ditawarkan, TOP + label **minta DP** | |
| R2.10 | Pilih KMI (tabel radio), alasan, PIC RFQ dan tabel perbandingan → **Ajukan Approval** | Pemenang, alasan, tim wajib; status Menunggu Approval | |
| R2.11 | **Approval Pemilihan** → Reject (alasan) → ajukan lagi → **Approve** | Reject wajib alasan; status Ditolak lalu Disetujui | |
| R2.11a | RFQ-2611-001 (usulan LAB) → Approval Pemilihan → **Pilih supplier lain** → pilih HIS + alasan | Pilihan hanya penawaran lain; supplier & alasan wajib. Status Disetujui untuk HIS; detail RFQ, riwayat, dan banner PO menampilkan "pilihan approver" + usulan Purchasing (LAB) + alasan (PO-R-60) | |
| R2.12 | **Create PO dari RFQ** | Supplier KMI, harga 5.900.000, deskripsi item = spesifikasi ditawarkan, **TOP DP 30% + Progress 70% tersalin**; Approval PO menampilkan sumber RFQ + alasan | |
| R2.13 | RFQ-2611-002 → gear SAN → **Tidak menawar** (alasan) → Tutup penawaran | Alasan wajib; perbandingan hanya penawaran masuk, SAN tercatat tidak menawar. **Buka kembali penawaran** bisa sebelum diajukan approval | |
| R2.14 | Penawaran dengan berlaku s.d. sudah lewat | Perbandingan menandai **lewat masa berlaku** | |

## Case RFQ-3: Master Supplier (PO-R-49) (dulu Case 14 di test-case-po.md)

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| R3.1 | **Master Data → Master Supplier** | 7 supplier aktif (termasuk E-COMMERCE), tanpa kolom / filter bidang (PO-R-70); HIS punya 2 rekening (BCA utama + Mandiri); filter Status Nonaktif menampilkan PT AUDIT PRIMA LAMA; cari nomor rekening 0556677 → HIS | |
| R3.2 | Tambah supplier tanpa nama / nama sudah ada / PKP tanpa NPWP / tanpa email / email salah format / baris rekening tidak lengkap | Masing-masing ditolak; form tanpa field bidang | |
| R3.2a | Isi rekening Mandiri, **+ Tambah rekening** BCA, Simpan; Create PO pilih supplier tersebut | 2 rekening (utama Mandiri, atas nama default nama supplier); Create PO menampilkan **Rekening tujuan** (2 pilihan), ganti → bank & nomor ikut | |
| R3.3 | Lengkapi → Simpan | Kode otomatis, atas nama rekening default nama supplier | |
| R3.4 | Nonaktifkan CV MITRA TRAINING INDONESIA | Tidak muncul di Buat RFQ dan Create PO; aktifkan lagi kembali muncul | |
| R3.5 | Create PO dengan nama supplier yang tidak terdaftar | Ditolak: belum terdaftar di Master Supplier; rekening di PO read-only dari master | |

## Case RFQ-4: E-commerce (PO-R-55, 56, 63) (dulu Case 15 di test-case-po.md)

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| R4.1 | Master Supplier → tambah supplier jenis E-commerce kedua | Ditolak: cukup 1 (E-COMMERCE) | |
| R4.2 | Buat RFQ (PRN26110053) undang E-COMMERCE + HIS → **+ Tambah harga e-commerce lain** | 2 baris E-commerce (E-commerce, E-commerce #2); gear e-commerce tanpa Print / Email, ada **Input harga marketplace** | |
| R4.3 | Input harga marketplace | **Tanpa platform / nama toko** (PO-R-63); link produk, screenshot wajib; ongkir opsional; TOP DP 100% otomatis; baris tampil "E-commerce" | |
| R4.4 | Tutup penawaran → perbandingan | Baris Ongkos kirim, "harga tayang per tgl, bisa berubah", bukti link + screenshot | |
| R4.5 | Pilih e-commerce → approval → Create PO | Supplier E-COMMERCE, TOP DP 100%, link produk / ongkir di keterangan PO, ongkir terisi | |

## Case RFQ-5: Buat RFQ: pop-up item PR, supplier dipilih sekali (PO-R-61, 70, 71) (dulu Case 17 di test-case-po.md)

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| R5.1 | RFQ → **Buat RFQ** → Lanjut tanpa centang | Muncul pop-up **Pilih item PR untuk RFQ** (item per PR, kotak cari); ditolak "Centang minimal satu item PR" | |
| R5.2 | Ketik PRN26110047 di kotak cari, lalu kosongkan; centang judul **PRN26110047** + item **UKL-UPL** dan **Kalibrasi** dari PRN26110054 | Cari menyaring; judul PR yang baru sebagian dicentang bertanda sebagian; ringkasan 4 item dari 2 PR | |
| R5.3 | Centang item PR jenis lain; **Lanjut** | Beda jenis ditolak; form menampilkan item terpilih per PR + total estimasi; bagian **Supplier yang diundang** kosong | |
| R5.4 | Klik **Buat RFQ** sebelum memilih supplier | Ditolak: "Supplier belum dipilih"; Info RFQ hanya Keterangan (tanpa batas penawaran) | |
| R5.5 | **Ubah / tambah item** → lepas **Kalibrasi** → Lanjut | Form tinggal 3 item | |
| R5.6 | **Pilih supplier** → KMI + CV MITRA TRAINING (cari, urut penilaian) → Simpan pilihan | Supplier tampil sebagai tag (bisa dihapus ×); ringkasan "Akan dibuat 1 RFQ: 3 item dari 2 PR · dikirim ke 2 supplier" | |
| R5.7 | **Buat RFQ** | 1 RFQ: 3 item, supplier KMI + MITRA (sub nomor -001, -002 sesuai urutan centang) | |
| R5.8 | Buat RFQ lagi | Item yang sudah RFQ tidak muncul; dari PRN26110054 hanya sisa **Kalibrasi**; bisa dibuatkan RFQ lain (mis. LAB + UJI) | |
| R5.9 | RFQ pertama disetujui → **Create PO dari RFQ** (menu Perbandingan Penawaran) | PO berisi 3 item RFQ itu; kalibrasi (RFQ lain) tidak ikut | |

## Case RFQ-6: Penilaian supplier (PO-R-64, 65) (dulu Case 18 di test-case-po.md)

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| R6.1 | **Master Supplier** | Kolom Penilaian: bintang + rata-rata + jumlah + tanggal terakhir (LAB 4.5 (2), HIS 3.5 (2), UJI "Belum dinilai"); E-COMMERCE tanpa penilaian / tombol Nilai | |
| R6.2 | Tombol **Nilai** di UJI → Simpan tanpa skor / tanpa catatan | Ditolak: skor wajib, catatan wajib; referensi PO opsional; riwayat "Belum ada penilaian" | |
| R6.3 | Skor 4 + catatan → Simpan | Tersimpan; daftar menampilkan 4.0 (1) | |
| R6.4 | Nilai LAB skor 1 | Rata-rata dihitung ulang 3.3 (5, 4, 1); Edit supplier menampilkan riwayat 3 penilaian | |
| R6.5 | Buat RFQ → undang supplier | Kolom Penilaian di tabel undang supplier | |
| R6.6 | RFQ → Tambah supplier; menu Perbandingan Penawaran; tabel pemilihan; Approval Pemilihan → Pilih supplier lain | Penilaian tampil di pilihan / header / kolom | |
| R6.7 | Create PO → pilih supplier PT UJI MUTU LABORATORIA | Petunjuk supplier memuat "Penilaian ★ 4.0 (1 penilaian)"; daftar pilihan supplier memuat penilaian | |

## Case RFQ-7: Pemenang per item / cross supplier (PO-R-73) (dulu Case 19 di test-case-po.md)

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| R7.1 | RFQ 3 item (trainer, sewa ruang, UKL-UPL) dengan penawaran KMI dan CV MITRA TRAINING, penawaran ditutup → menu **Perbandingan Penawaran** → buka | Tabel pemilihan **item × supplier** (radio per sel, TOP & lead time di judul kolom, Termurah per item) | |
| R7.2 | **Pilih termurah per item** | Trainer & sewa → MITRA, UKL-UPL → KMI; ringkasan pemenang per supplier + "akan dibuat 2 PO" | |
| R7.3 | Ajukan tanpa memilih semua item | Ditolak: "Pilih pemenang untuk item ..." | |
| R7.4 | Isi alasan + tim → Ajukan → Approval Pemilihan | Daftar menampilkan "CV MITRA TRAINING INDONESIA (2 item), PT KONSULTAN MUTU INDONESIA (1 item)"; Approve | |
| R7.5 | (Alternatif) Approver **Pilih supplier lain** | Tabel per item, usulan Purchasing tercentang; harus ada perubahan + alasan; tercatat "item: A → B" | |
| R7.6 | Perbandingan → tombol **Create PO · PT KONSULTAN MUTU INDONESIA** → Simpan | PO hanya item UKL-UPL; RFQ masih Disetujui (pemenang lain belum PO) | |
| R7.7 | Tombol **Create PO · CV MITRA TRAINING INDONESIA** → Simpan | PO 2 item; banner "untuk 2 dari 3 item"; RFQ jadi **PO Dibuat** | |

## Belum bisa diuji

- Tidak ada. PIC RFQ dan tabel perbandingan = teks bebas, kode supplier = SUP-NNN (PO-R-80).
