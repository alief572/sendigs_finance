# Bukti Potong PPh (pengganti menu Penerimaan PPH 23)

Folder spesifikasi menu **Bukti Potong PPh**. Nama menu ini dipakai sejak PPH-R-12; sebelumnya "PPh Invoice". Nama folder `pph-invoice` tidak diganti.

Asal konsepnya dari SISCAL (`specs/input/PPh Invoice/PPh Invoice.html`), lalu diadopsi ke sendigs. Tampilan, invoice, dan COA mengikuti sendigs (PPH-R-03). Konsep Titip Setor dari SISCAL **diganti** pengembalian PPh ke client lewat Request Payment (PPH-R-05).

**Cakupan (PPH-R-13): hanya menu Bukti Potong PPh.** **Penerimaan Piutang tidak diubah sama sekali.** Pilihan PPh, jurnal, dan tampilannya tetap seperti sistem sekarang, dan Penerimaan Piutang tidak dimockup di folder ini. Menu ini hanya memakai data penerimaan yang sudah tersimpan.

| File | Isi |
|---|---|
| `index.html` | Mockup to-be: Ringkasan Perubahan, menu baru **Bukti Potong PPh**, dan halaman bantu Jurnal (hanya jurnal Payment pengembalian). Isi menu: tab PPh Dipotong, PPh Tidak Dipotong, Bukti Potong Diterima, dan History; Process to Request Payment; Input Bukti Potong; View + Print record; Detail riwayat. Data contoh langsung tersedia sebagai penerimaan yang sudah ada di sistem |
| `request-payment.html` | Salinan mockup Request Payment terbaru (`specs/docs/request-payment`) + kategori **Pengembalian PPh**. Dokumen **KPPH/…** dari Process to Request Payment masuk otomatis, lalu Atur Pembayaran → Approval → Record → Payment. Tersambung dengan `index.html` lewat localStorage (PPH-R-11). Dibuat ulang bila mockup Request Payment berubah |
| `test-case-pph-invoice.md` | Test case to-be (PPH-01..) |
| `smoke-test.js` | Smoke test jsdom (74 pemeriksaan, termasuk alur lintas halaman Bukti Potong PPh → Request Payment → Bukti Potong PPh): `node specs/docs/pph-invoice/smoke-test.js` |
| `specs/input/PPh Invoice/` | Bahan dari user (`PPh Invoice.html`, mockup SISCAL) |

## Konsep (to-be)

Kewajiban setor PPh ada di **client**. Menu **Bukti Potong PPh** menggantikan menu **Penerimaan PPH 23**, dan tugasnya dua: menagih dan mencatat **bukti potong** PPh 23 / PPh Final 0,5% dari client. **Input bukti potong tanpa jurnal** (PPH-R-12).

Kalau client tidak memotong (bayar penuh), PPh **dikembalikan ke client** lewat Request Payment berdasarkan surat permintaan client. Setelah itu client mengirim bukti potong. Akun PPh hanya dua (PPH-R-06): **PPh 23 Disetor 1106-01-02** dan **PPh Final Disetor 1106-01-05** (0,5%, UMKM).

### Sumber data (Penerimaan Piutang, sistem sekarang, tidak diubah)

| Pilihan di Penerimaan Piutang (`tr_penerimaan_piutang.pph23_dipotong`) | Masuk ke |
|---|---|
| **Potong PPh 23** (Y) | tab **PPh Dipotong**, status Menunggu Bukti Potong |
| **Tidak potong PPh 23** (N) | tab **PPh Tidak Dipotong**, status Belum Diproses |

Kedua jenis penerimaan "Tidak potong PPh 23" tetap tampil di tab PPh Tidak Dipotong:
- client yang minta PPh-nya dikembalikan;
- client yang bukan pemotong atau tidak minta pengembalian.

Jenis kedua ditutup dengan aksi **Close** dan alasan wajib (PPH-R-17).

### Menu Bukti Potong PPh

| Bagian | Isi |
|---|---|
| Menu | **Bukti Potong PPh** menggantikan menu Penerimaan PPH 23; data menu lama ada di tab History |
| Tab **PPh Dipotong** | Daftar PPh yang menunggu bukti potong, termasuk yang sudah dikembalikan ke client (label "Dikembalikan KPPH/…"). Kolom: No, No. Invoice, Customer, Company, Penerimaan, Nominal PPh, Status (+ umur sejak penerimaan, merah > 30 hari), Bukti Potong, Action (gear) |
| Tab **PPh Tidak Dipotong** | Status Belum Diproses, lalu salah satu:<br>(a) **Process to Request Payment** → Proses Request Payment (tahap Request Payment ditampilkan) → setelah Payment pindah ke tab PPh Dipotong;<br>(b) **Close** → isi **Alasan Close (wajib)** → status **Closed** (tanpa jurnal, tidak bisa diproses lagi). Alasan tampil di kolom Status dan di Detail (tanggal, user, alasan).<br>Kolom Request Payment menggantikan kolom Bukti Potong. Filter Status: Belum Selesai / Selesai / **Closed** / Semua |
| **Process to Request Payment** (tab PPh Tidak Dipotong) | Isian: Tanggal Request, Nominal Pengembalian (= PPh, readonly), Bank Tujuan, No. Rekening (angka), Nama Rekening, **Surat Permintaan dari Client** (wajib), Keterangan. Membuat dokumen pengembalian di Request Payment (nomor usulan `KPPH/yyyy/mm/nnnn`). Di sini hanya **preview jurnal**: Dr PPh 23 Disetor (UMKM: PPh Final Disetor) / Cr Bank pembayar. Bank perusahaan **belum ditampilkan karena baru dipilih saat Payment** (PPH-R-08). Jurnal **terbentuk saat Payment** (tanggal Payment; biaya transfer mengikuti RP-R-36..39). Status berubah jadi Proses Request Payment |
| **Input Bukti Potong** (tab PPh Dipotong) | Isian: No Bukti Potong, Tanggal, NPWP/NITKU Pemotong (dari master customer), Nilai (harus = sistem), File PDF. **Tanpa Masa Pajak** (PPH-R-09). **Tanpa jurnal dan tanpa preview jurnal** (PPH-R-12), hanya dicatat sebagai dokumen. Nomor record `BPT/yyyy/mm/nnnn`. Status jadi Selesai |
| Tab **Bukti Potong Diterima** | Record perusahaan atas bukti potong yang sudah diterima. Kolom: No. Bukti Potong, Tanggal, Pemotong, NPWP/NITKU, No. Invoice, Company, Jenis (PPh 23 / PPh Final), Nilai PPh, total. Filter Company + Search. Action **View** dan **Print** (data bukti potong, invoice, dasar & tarif, penerimaan, pengembalian bila ada, file; tanpa tabel jurnal). **Print juga mencetak file bukti potong** (PPH-R-10) |
| Tab **History** | Data menu lama Penerimaan PPH 23 (`tr_penerimaan_pph_23`), read-only |
| **Detail** | Riwayat per invoice: Penerimaan (nomor, tanggal, pilihan PPh, bank; tanpa jurnal karena dari Penerimaan Piutang), Pengembalian ke Client (rekening, surat, tahap, jurnal Payment), Bukti Potong (tanpa jurnal) |

Aturan di mockup:
- Tidak ada pilih customer. Penerimaan Potong / Tidak potong PPh 23 langsung masuk tab masing-masing. Filter: Company, **Bulan**, **Tahun**, Status (Belum Selesai / Selesai / Semua), Search.
- Nomor penerimaan ditampilkan sesuai format sistem (`Penerimaan_uang_model::generate_id()`): `nnnnn/RKN-KRG/<bulan romawi>/<yy>`, contoh `00058/RKN-KRG/XI/26` (PPH-R-15).
- **Filter Bulan dan Tahun ada di setiap tab** (PPH-R-14), default Semua. Pilihan Tahun diambil dari tahun yang ada di data. Tanggal acuannya beda per tab, dan tertulis di bawah filter:
  - PPh Dipotong / PPh Tidak Dipotong: **tanggal penerimaan**;
  - Bukti Potong Diterima: **tanggal bukti potong**;
  - History: **tanggal setor**.
- **Card ringkasan** di atas tab (Tidak dipotong belum diproses, Proses Request Payment, Menunggu bukti potong, Lebih dari 30 hari) **mengikuti filter Company, Bulan, dan Tahun**, dengan tanggal acuan tanggal penerimaan (PPH-R-17). Badge jumlah di tab tetap total.
- Bukti potong untuk PPh yang tidak dipotong baru bisa diinput **setelah uangnya dikembalikan** (Payment).
- Input bukti potong per invoice. Satu nomor bukti potong boleh dipakai beberapa invoice **dari customer yang sama**; kalau customernya lain, ditolak. Nilai harus sama dengan PPh di sistem.
- Langkah Atur Pembayaran / Approval / Payment pengembalian dijalankan di **Request Payment** (`request-payment.html`, menu Pengeluaran Non Pembelian di sidebar). Lihat bagian "Sambungan ke Request Payment".
- Satu-satunya jurnal dari menu ini adalah **jurnal Payment pengembalian** (dibuat di modul Request Payment).

## Sambungan ke Request Payment (PPH-R-11)

Konsep Request Payment → Payment (`../request-payment/README.md`) dipakai apa adanya; yang ditambah hanya kategori **Pengembalian PPh**.

| Langkah | Di mana | Yang terjadi |
|---|---|---|
| 1. Process to Request Payment | Bukti Potong PPh, tab PPh Tidak Dipotong | Dokumen **KPPH/yyyy/mm/nnnn** dibuat dengan isi: penerima = Nama Rekening client; rekening tujuan = Bank / No. Rekening / Nama Rekening yang diisi; lampiran = surat permintaan client; keperluan = Keterangan; nominal = PPh (tanpa PPN / PPh). Status PPh jadi Proses Request Payment, tahap "Di Request Payment" |
| 2. Request Payment | Request Payment | Dokumen muncul otomatis dengan kategori **Pengembalian PPh** (kartu dan filter Kategori). Centang → **Atur Pembayaran** (transfer, admin, rekening) → ajukan jadi PGJ. Tahap di Bukti Potong PPh: "Approval PGJ-…" |
| 3. Approval | Approval Request Payment | Direktur menyetujui PGJ. Tahap di Bukti Potong PPh: "Menunggu Payment (PGJ-…)" |
| 4. Payment | Payment List → Form Payment | **Bank pembayar dipilih di sini** (PPH-R-08), lalu upload bukti transfer. Jurnal Payment mengikuti aturan Request Payment (RP-R-36..39): **Dr PPh 23 Disetor 1106-01-02** (PPh Final: PPh Final Disetor 1106-01-05) / Cr Bank TRF (+ biaya transfer bila ada). No Payment BK-… |
| 5. Kembali ke Bukti Potong PPh | Bukti Potong PPh | Tanggal bayar, No Payment, dan jurnal Payment tercatat. PPh pindah ke tab **PPh Dipotong** (Menunggu Bukti Potong, label "Dikembalikan KPPH/…"), lalu Input Bukti Potong |

Di mockup kedua halaman tersambung lewat localStorage (kunci `sendigs_mock_pph23_v4` dan `sendigs-pph-rp-v1`). Reset data di Bukti Potong PPh juga menghapus data Request Payment.

## Print record bukti potong (PPH-R-10)

Print di tab **Bukti Potong Diterima** menghasilkan satu dokumen cetak:
1. **Halaman record**, berisi:
   - data bukti potong (No. Bukti Potong, Tanggal, Pemotong, NPWP/NITKU);
   - invoice, penjualan dan tarif, nilai PPh;
   - penerimaan, dan pengembalian ke client bila ada;
   - nama file;
   - "Dicetak <tanggal> · <user>".
2. **Lampiran: file bukti potong** yang diupload saat Input Bukti Potong. File ini **ikut tercetak** mulai halaman baru setelah halaman record. PDF beberapa halaman dicetak semua halamannya; file gambar dicetak satu halaman.

Catatan untuk developer: polanya sama dengan lampiran yang ikut tercetak di Print Dokumen Request Payment (lampiran di bawah form, lihat `../request-payment/README.md` bagian Konsep). Mockup tidak bisa menampilkan file, jadi diganti kotak penanda "Lampiran: File Bukti Potong" di halaman berikutnya.

## Keputusan terbuka

Tidak ada (semua dijawab di PPH-R-17). Yang **dibahas nanti** (PPH-R-04): bukti potong tidak pernah terbit, selisih kecil nilai bukti potong, bukti potong datang sebelum uang diterima, pembatalan.

## Keputusan user (PPH-R-17, 30-Nov-2026)

| No | Pertanyaan | Jawaban user | Diterapkan |
|---|---|---|---|
| 1 | Penerimaan Tidak potong PPh 23 yang tidak minta pengembalian (contoh INV 290) | "ada action closed aja, wajib isi alasan" | Aksi **Close** di tab PPh Tidak Dipotong (status Belum Diproses). Alasan wajib, status **Closed**, tanpa jurnal; filter Status bertambah opsi Closed |
| 2 | Angka ringkasan ikut filter? | "di card maksudnya? kalo iya di card.. bener ikutin filter ya" | Card ringkasan mengikuti filter Company, Bulan, Tahun (tanggal penerimaan); badge tab tetap total |
| 3 | Format nomor dokumen pengembalian di Request Payment | "gapapa formatnya begitu" | `KPPH/yyyy/mm/nnnn`, kategori **Pengembalian PPh** |
| 4 | Kode PPh Final Disetor | "iyaa" | **1106-01-05** |
| 5 | Tanggal berlaku | "iya nanti itu dari IT aku yang setting" | Diatur oleh IT; tidak dibahas di spesifikasi. Teks "menunggu konfirmasi Finance & Accounting" dihapus dari mockup |

## Keputusan user (PPH-R-14, 30-Nov-2026)

"terkait bukti potong sudah oke, tapi tolong tambahkan di setiap tab nya ada filter bulan dan tahun". Filter **Bulan** dan **Tahun** ditambahkan di tab PPh Dipotong, PPh Tidak Dipotong, Bukti Potong Diterima, dan History. Tanggal acuan: tanggal penerimaan / tanggal bukti potong / tanggal setor.

## Keputusan user (PPH-R-13, 30-Nov-2026)

| No | Permintaan | Diterapkan |
|---|---|---|
| 1 | "penerimaan piutang jangan diapa-apain ya, apa adanya seperti yang di sistem sekarang, bahkan kalo bisa di mock up gausah ada di data docs ini ga ada. kita fokus ke bukti potong pph aja ya" | Halaman Penerimaan Piutang dihapus dari mockup; di sidebar hanya tersisa nama menunya, tanpa isi. Semua usulan perubahan Penerimaan Piutang dicabut: 3 pilihan PPh, jurnal penerimaan, PPh Final Disetor di penerimaan UMKM, Unlocated, dan penyaringan invoice. Docs dan test case hanya membahas menu Bukti Potong PPh. Label pilihan PPh memakai label sistem: **Potong PPh 23 / Tidak potong PPh 23** |
| 2 | Sumber tab PPh Tidak Dipotong: "tetap ada keduanya, kamu buatkan saja test case nya supaya sudah ada di index" | Data contoh langsung ada di `index.html`, tanpa langkah penerimaan. PPh Dipotong: INV 281, 297 (UMKM), 245, 198, serta INV 150 (Selesai). PPh Tidak Dipotong: INV 284 (minta pengembalian), INV 233, dan INV 290 (contoh client yang tidak minta pengembalian) |

## Keputusan user (PPH-R-12, 30-Nov-2026)

| No | Permintaan | Diterapkan |
|---|---|---|
| 1 | Nama menu "PPh Invoice" aneh; dipilih **Bukti Potong PPh** | Diganti di label sidebar, judul halaman, Detail, tautan dari `request-payment.html`, dan dokumen. Nama folder `pph-invoice` tetap |
| 2 | "yang PPh dipotong, itu gausah nampilin jurnal lagi ya, soalnya kan sudah terjurnal di penerimaan piutang" | Input Bukti Potong **tanpa jurnal dan tanpa preview jurnal**. View/Print/Detail tanpa tabel jurnal bukti potong. Pengembalian via Request Payment tetap Dr PPh 23 Disetor / Cr Bank saat Payment. Bagian Penerimaan Piutang dari permintaan ini digantikan PPH-R-13 |

## Keputusan user (PPH-R-06, 27-Nov-2026)

"COA di PPh itu hanya PPh 23 Disetor dan yang 0,5% maka PPh Final Disetor". Sejak PPH-R-13 aturan ini hanya berlaku untuk jurnal yang dibuat alur menu ini, yaitu **Payment pengembalian ke client**: Dr PPh 23 Disetor / Cr Bank (UMKM: Dr PPh Final Disetor / Cr Bank). Akun usulan "Hutang Pengembalian PPh ke Client" dihapus.

> Catatan: keputusan PPH-R-04 dan PPH-R-05 di bawah dicatat apa adanya. Bagian yang menyangkut Penerimaan Piutang (pilihan PPh, jurnal penerimaan, Unlocated, UMKM setor sendiri, biaya admin) **tidak berlaku lagi** sejak PPH-R-13.

## Keputusan user (PPH-R-05, 27-Nov-2026)

| No | Permintaan | Diterapkan |
|---|---|---|
| 1 | Kewajiban setor PPh ada di client; yang tidak dipotong diganti **Process to Request Payment** dengan lampiran surat request client, jurnal terbentuk saat Payment, di proses ini ada preview jurnal | Titip Setor (Setor Titipan, kode billing, NTPN) dihapus. Pilihan "Tidak Dipotong Client"; tab PPh Tidak Dipotong dengan aksi Process to Request Payment + preview jurnal |
| 2 | Setelah uang dikembalikan ke client baru masuk tab PPh Dipotong untuk upload bukti potong | Setelah Payment, status Menunggu Bukti Potong di tab PPh Dipotong |
| 3 | Satu tab khusus record perusahaan untuk PPh 23 yang sudah diterima bukti potongnya, bisa view dan print | Tab **Bukti Potong Diterima** dengan View dan Print |

## Keputusan user (PPH-R-04, 27-Nov-2026)

| No | Pertanyaan | Jawaban |
|---|---|---|
| 1 | COA Hutang PPh 23 Titipan | **COA menyusul** (sejak PPH-R-06 tidak ada akun titipan/pengembalian; akun PPh hanya PPh 23 Disetor dan PPh Final Disetor). Yang masih COA menyusul: Beban PPh Final, Hutang PPh Final, Penerimaan Belum Teridentifikasi; di kode `Consulting_receipt` COA PPh Final memang masih kosong) |
| 2 | Tanggal berlaku | Dikonfirmasi user ke **Finance & Accounting** dulu. Mockup memakai contoh 01-Nov-2026 |
| 3 | PPh Final UMKM 0,5% | **Ikut pola yang sama**: dipotong customer → Dr **PPh Final Disetor 1106-01-05** saat penerimaan (PPH-R-06, PPH-R-12); bukti potong tanpa jurnal. UMKM + Tidak Ada PPh tetap seperti sekarang (setor sendiri: Dr Beban PPh Final / Cr Hutang PPh Final) |
| 4 | Penerimaan dari Unlocated | **Ikut pola yang sama**; baris kas Dr Penerimaan Belum Teridentifikasi menggantikan Dr Bank |
| 5 | Biaya admin ("kok ada admin?") | Bukan tambahan baru: kolom **Biaya Admin** (maks Rp 10.000, Dr 7201-01-04) sudah ada di Penerimaan Piutang sendigs (`Penerimaan_calculation::MAX_ADMIN_CENTS`, `consulting_process.php`). Tidak berubah, tidak terkait PPh |
| 6 | Data lama menu Penerimaan PPH 23 | Dibuat **tab History** di Bukti Potong PPh (read-only: No. Invoice, Customer, Company, Project, Keterangan, Nilai PPh, Nilai Setor, Tanggal Setor, Bukti Setor). Menu lama dihapus dari sidebar |
| 7 | Hal yang masih dibahas dari SISCAL (bukti potong tidak terbit, selisih kecil, bukti potong sebelum uang masuk, pembatalan) | **Nanti dulu** |

## Sumber: konsep SISCAL dari input (`specs/input/PPh Invoice/PPh Invoice.html`, PPH-R-02)

Mockup dari user berjudul **"SISCAL | PPh 23 Invoice (Mockup)"** (style `side_menu.php (siscal)`, `deposit.css (php85)`; COA dan nomor invoice SISCAL, mis. `0115/STM/XI/26`). Isi konsepnya:

**Intinya.** Piutang tetap Penjualan + PPN; jurnal pembentukan invoice tidak berubah. Bagian **PPh 23 dari piutang baru dianggap lunas saat bukti potong diterima** (bukti potong = "alat bayar" client). Baris jurnal PPh 23 yang sekarang dibuat saat penerimaan **dipindah ke saat bukti potong diterima**.

**Tiga pilihan PPh 23 di Penerimaan Uang** (sekarang Ya / Tidak):

| Pilihan | Kapan | Uang masuk | Status PPh setelah penerimaan |
|---|---|---|---|
| Dipotong Client | client memotong dan menyetor sendiri | Tagihan − PPh 23 | Menunggu Bukti Potong |
| Titip Setor | client bayar penuh, menitipkan PPh 23 untuk kita setorkan | Tagihan penuh | Titipan Belum Disetor |
| Tidak Ada PPh | client bukan pemotong | Tagihan penuh | tidak dilacak |

**Jurnal** (contoh Penjualan 10 jt, PPN 1,1 jt, PPh 23 2% = 200 rb):

| Tahap | Dipotong Client | Titip Setor |
|---|---|---|
| Penerimaan | Dr Bank 10.900.000 / Cr Piutang 10.900.000 (sisa piutang 200.000) | Dr Bank 11.100.000 / Cr Piutang 10.900.000 / Cr Hutang Titipan PPh 23 200.000 |
| Setor titipan | – | Dr Hutang Titipan PPh 23 / Cr Bank (kode billing, NTPN) |
| Bukti potong diterima | Dr PPh 23 / Cr Piutang 200.000 | sama |
| Sekarang (pembanding) | Dr Bank + Dr PPh 23 / Cr Piutang langsung saat penerimaan | Dr Bank / Cr Piutang, titipan tidak tercatat |

**Menu baru PPh 23 Invoice**: tanpa pilih customer; invoice yang diterima dengan Dipotong Client / Titip Setor langsung masuk, tab **PPh 23 Dipotong** dan **PPh 23 Tidak Dipotong (Titip Setor)**; kolom No, No. Invoice, Customer, Penerimaan, Nominal PPh 23, Status (+ umur sejak penerimaan), Setoran (NTPN), Bukti Potong, Action; filter Status (Belum Selesai / Selesai / Semua) + Search; detail per invoice berisi riwayat dan jurnal per tahap.
- **Setor Titipan** (per invoice): Tanggal Setor, Bank Pembayar, Masa Pajak, Kode Billing (15 digit), NTPN (16 karakter, boleh dipakai beberapa invoice customer yang sama), Bukti Setor. Nomor `STP/yyyy/mm/nnnn`, jurnal `JUR-STP-…`, tanggal jurnal = tanggal setor.
- **Bukti Potong** (per invoice; titipan harus sudah disetor): No Bukti Potong (boleh untuk beberapa invoice customer yang sama), Tanggal (= tanggal jurnal), Masa Pajak, NPWP / NITKU Pemotong (dari master customer), Nilai PPh 23 (harus sama dengan sistem, selisih ditolak), File PDF. Nomor `BPT/yyyy/mm/nnnn`, jurnal `JUR-BPT-…`.
- Penerimaan Uang: invoice yang sisa piutangnya tinggal PPh 23 tidak muncul lagi (pelunasan lewat PPh 23 Invoice).
- Penerimaan sebelum **tanggal berlaku** (contoh 01-11-2026) sudah menjurnal PPh saat penerimaan, jadi input bukti potongnya administratif tanpa jurnal.
- Menu lama **Kontrol PPh23 Dipotong / Update PPh23 Tidak Dipotong** dimatikan setelah modul berjalan.
- COA di mockup SISCAL: PPh 23 `1050-40-20`, Piutang `1030-10-10`, Admin `9010-10-40`, Hutang Titipan PPh 23 `2010302` (asumsi, menunggu Accounting).
- Masih dibahas (dari mockup): bukti potong tidak pernah terbit (beban atau tagih ulang?), selisih kecil nilai bukti potong, bukti potong datang sebelum uang diterima, pembatalan setoran / bukti potong salah input.

## Kondisi sistem sendigs saat ini (dari kode)

### Di mana PPh invoice muncul sekarang

| Tempat | Yang terjadi | Sumber kode |
|---|---|---|
| **Invoicing** | Nilai PPh invoice disimpan di `tr_invoicing.pph_jurnal`. Invoice tipe `1` memakai tarif 0,5%, lainnya 2% (dipakai sebagai cadangan bila `pph_jurnal` kosong) | `penerimaan_pph_23` controller `add()` |
| **Penerimaan Piutang** (`penerimaan_uang`) | Saat proses penerimaan dipilih **PPh 23/PPh Final Disetor: Dipotong / Tidak Dipotong** (`tr_penerimaan_piutang.pph23_dipotong` Y/N). Untuk invoice konsultasi versi baru (snapshot v3/v4) PPh **langsung dijurnal di jurnal penerimaan** (Debit PPh 23 Disetor; UMKM: Beban PPh Final) | `Consulting_receipt`, `Invoice_consulting` |
| **Penerimaan PPH 23** (`penerimaan_pph_23`) | Menu terpisah untuk mencatat **bukti setor PPh 23** dari customer atas penerimaan yang PPh-nya dipotong, lalu membuat jurnal pengakuan PPh | modul `penerimaan_pph_23` |

### Alur menu Penerimaan PPH 23 (as-is)

1. **Daftar**: semua detail Penerimaan Piutang (`tr_penerimaan_piutang_detail`) yang header-nya `pph23_dipotong = 'Y'`. Kolom: No., No. Invoice, Customer, Company, Project, Keterangan Invoice, Nilai PPh, Status, Action. Filter: Company (multi), Tahun, Status (Lunas / Belum Lunas).
2. **Status**: *Lunas* bila sudah ada baris di `tr_penerimaan_pph_23` untuk detail itu (action = lihat bukti setor); *Belum Lunas* (action = Setor PPH 23).
3. **Form Setor PPH 23** (`views/add.php`): No. Invoice, Customer Name, Project Name, Keterangan Invoice, Nilai PPH (readonly), **Nilai Setor** (wajib, default = Nilai PPH), **Upload Bukti Setor** (wajib; tipe file bebas), preview **Jurnal Penerimaan PPH 23**, Back / Save.
4. **Save** (`save_penerimaan_pph_23`): insert `tr_penerimaan_pph_23` (id, id_detail_penerimaan, id_inv, customer, project, keterangan, nilai_pph, nilai_setor, upload_bukti_setor), update `tr_penerimaan_piutang_detail.sts_pph_23 = 1`, lalu buat jurnal.
5. **Jurnal** (`Penerimaan_pph_23_model::create_jurnal`): **Debit** `1106-01-02` (tipe invoice 1: `1106-01-05`) / **Kredit** `1102-01-01` Piutang Dagang Usaha sebesar **Nilai Setor**; tanggal jurnal = tanggal simpan; keterangan `Penerimaan Piutang PPh 23 - <COA> - <ID>`; jenis transaksi `Penerimaan Piutang PPH 23`.
6. **Penolakan**: penerimaan invoice konsultasi v3 / invoice snapshot ditolak ("PPh aktual sudah dicatat pada jurnal penerimaan; jurnal pengakuan kedua tidak diperbolehkan").

Nama akun dibaca dari `coa_master` (tidak ada di repo). Di mockup: 1106-01-02 = PPh 23 Disetor (dari fixture tes `penerimaan_uang`), 1106-01-05 = (nama dari master COA).

### Catatan dari kode

- Ada dua kode COA PPh 23 Disetor di fixture tes sistem (`1106-01-02` dan `1108-01-01`). Perlu dicek di master COA.
- Upload bukti setor tidak membatasi tipe file (`allowed_types = '*'`).
- Jurnal memakai tanggal simpan, bukan tanggal bukti setor / bukti potong.

## Riwayat

| Tanggal | ID | Isi |
|---|---|---|
| 27-Nov-2026 | PPH-R-01 | Folder input, docs, dan mockup dibuat. Mockup = as-is Penerimaan PPH 23; kebutuhan modul baru menunggu user |
| 27-Nov-2026 | PPH-R-02 | Konsep dari `PPh Invoice.html` (SISCAL) dipelajari dan diringkas di atas; target sistem dan pemetaan ke sendigs menunggu konfirmasi user |
| 27-Nov-2026 | PPH-R-03 | Konsep SISCAL diadopsi ke sendigs: mockup diganti jadi to-be (Penerimaan Piutang 3 pilihan PPh 23, menu PPh 23 Invoice, Setor Titipan, Bukti Potong), test case to-be, smoke 40 |
| 27-Nov-2026 | PPH-R-04 | Jawaban user: COA menyusul, tanggal berlaku ke F&A, UMKM dan Unlocated ikut pola, admin tetap (sudah ada di sendigs), tab History data lama; kode pajak contoh diperbaiki ke kode sendigs (WAPU, bukan Non PKP); smoke 47 |
| 27-Nov-2026 | PPH-R-05 | Titip Setor diganti pengembalian PPh ke client lewat Request Payment (surat permintaan client, preview jurnal, jurnal saat Payment); setelah Payment pindah ke tab PPh 23 Dipotong; tab baru Bukti Potong Diterima (view + print); smoke 53 |
| 27-Nov-2026 | PPH-R-06 | Akun PPh hanya PPh 23 Disetor 1106-01-02 dan PPh Final Disetor 1106-01-05: dipakai di penerimaan tidak dipotong, Payment pengembalian, dan bukti potong; akun Hutang Pengembalian dan Beban PPh Final (bukti potong) dihapus; smoke 54 |
| 27-Nov-2026 | PPH-R-07 | Label menu dan tab tanpa "23": menu **PPh Invoice**, tab **PPh Dipotong** / **PPh Tidak Dipotong**, pilihan Penerimaan Piutang "PPh"; nama akun PPh 23 Disetor dan jenis PPh per invoice tetap; smoke 55 |
| 27-Nov-2026 | PPH-R-08 | Preview jurnal pengembalian tidak menampilkan bank perusahaan (baris Cr "Bank pembayar (dipilih saat Payment)"); bank dipilih di Payment (Simulasi Payment wajib pilih Bank Pembayar); smoke 57 |
| 27-Nov-2026 | PPH-R-09 | Masa Pajak dihapus dari Input Bukti Potong, tab Bukti Potong Diterima, View/Print, dan Detail; smoke 58 |
| 27-Nov-2026 | PPH-R-10 | Print di Bukti Potong Diterima ikut mencetak file bukti potong (lampiran di halaman berikutnya); mockup memakai penanda; dicatat di bagian "Print record bukti potong"; smoke 59 |
| 27-Nov-2026 | PPH-R-11 | Konsep Request Payment → Payment disambungkan: `request-payment.html` (salinan mockup Request Payment terbaru + kategori Pengembalian PPh), KPPH masuk otomatis, tahap tampil di PPh Invoice, setelah Payment kembali ke tab PPh Dipotong; Simulasi Payment dihapus; smoke 65 |
| 30-Nov-2026 | PPH-R-12 | Menu diganti nama **Bukti Potong PPh**. Jurnal Penerimaan Piutang dikembalikan seperti sistem (PPh dipotong langsung Dr PPh 23 Disetor; Tidak Dipotong Dr Bank / Cr Piutang penuh; UMKM dipotong Dr PPh Final Disetor); Input Bukti Potong tanpa jurnal / preview jurnal; label Sebelum berlaku dan pembanding jurnal dihapus; smoke 64 |
| 30-Nov-2026 | PPH-R-13 | Penerimaan Piutang dikeluarkan dari mockup dan docs (tidak diubah, apa adanya seperti sistem); semua usulan perubahan Penerimaan Piutang dicabut. Data contoh langsung ada di menu Bukti Potong PPh (label pilihan sistem: Potong PPh 23 / Tidak potong PPh 23), termasuk penerimaan Tidak potong yang client-nya tidak minta pengembalian. Test case ditulis ulang PPH-01..25; smoke 52 |
| 30-Nov-2026 | PPH-R-14 | Filter Bulan + Tahun di setiap tab (tanggal penerimaan / bukti potong / setor); test case PPH-26..29; smoke 62 |
| 30-Nov-2026 | PPH-R-15 | Nomor penerimaan di data contoh disamakan dengan format sistem `nnnnn/RKN-KRG/<romawi>/<yy>` (sebelumnya `/PU/`); smoke 63 |
| 30-Nov-2026 | PPH-R-16 | Label "PPh Final 0,5%" di daftar PPh diganti dari abu-abu ke warna terang (teal `#39cccc`, teks putih) |
| 30-Nov-2026 | PPH-R-17 | Aksi Close (alasan wajib, status Closed) di tab PPh Tidak Dipotong; card ringkasan ikut filter Company/Bulan/Tahun; KPPH dan 1106-01-05 dikonfirmasi; tanggal berlaku diatur IT; test case PPH-23 diganti + PPH-30; smoke 74 |
