# Test case: Jalur PO (mockup to-be)

Mulai dari Create PO. Metode Pembelian, RFQ, dan Master Supplier ada di [`../rfq/test-case-rfq.md`](../rfq/test-case-rfq.md) (PO-R-78).

Per 03-Dec-2026 (PO-R-07 s.d. PO-R-34). Semua data contoh adalah **PO jasa subcont** (PR Departemen), PO-R-23. Kolom **Hasil** diisi saat mencoba: ✓ kalau sesuai, atau tulis apa yang terlihat kalau tidak sesuai.

## Persiapan

1. Buka `specs/docs/po/index.html` di browser (Chrome / Edge).
2. Klik **Reset data** di bar atas supaya data kembali ke contoh awal.
3. Request Payment, Approval Request Payment, dan Payment List ada di halaman `request-payment.html`. Buka lewat menu **Pengeluaran Non Pembelian** di sidebar. Kedua halaman tersambung otomatis selama dibuka di browser yang sama.
4. Jalankan case **berurutan** tanpa Reset di tengah. Nomor PO / RI / BK di bawah mengikuti urutan ini. Kalau mau mengulang satu case saja, Reset dulu, lalu jalankan case yang disebut di "Butuh".

### Cara bayar (dipakai di banyak case)

Disebut **"Bayar RI"** di bawah:

1. **Request Payment** → filter Kategori **PO** → Filter → centang RI- yang dimaksud → **Atur Pembayaran & Ajukan** → cek rekening tujuan → **Ajukan untuk Approval**.
2. **Approval Request Payment** → buka PGJ yang baru → **Simpan Keputusan**.
3. **Payment List** → tombol **Payment** → Jenis **Pembayaran Non PR** → Proses → centang transfer PGJ tadi → **Proses** → Pilih Bank → upload bukti bayar (file apa saja) → **Submit**.

### Data awal

| No PO | Isi | TOP | Status awal |
|---|---|---|---|
| PO-014/MP/11/2026 | Jasa uji laboratorium sampel air 4 Sampel × 25.000 = 100.000, PT LABORATORIUM LINGKUNGAN NUSANTARA, angka contoh foto `PO 2.png` | DP 20% · Progress 80% | Approved |
| PO-013/MP/11/2026 | Jasa sampling & analisa air limbah 50 Titik × 55.000 = 2.750.000, PT LABORATORIUM LINGKUNGAN NUSANTARA | Progress 100% | Waiting Approval |
| PO-012/MP/11/2026 | Jasa subcont pengukuran kebisingan, pencahayaan & iklim kerja 10.000.000, PT HIGIENE INDUSTRI SOLUSI | DP 20% · Progress 30% · Progress 50% | Approved |
| PO-011/MP/11/2026 | Jasa konsultan subcont pendampingan ISO 9001 20.000.000, PT KONSULTAN MUTU INDONESIA | DP 10% · DP 20% · Progress 70% | Approved |
| PO-010/MP/11/2026 | Jasa trainer subcont In House Training K3 2 Orang × 7.500.000 = 15.000.000, CV MITRA TRAINING INDONESIA (**non-PKP**, tanpa PPN) | Progress 100% | Approved |
| PO-001 s.d. PO-003/MP/11/2026 | PT SINERGI AUDIT NUSANTARA: PO-001 3.500.000 & PO-002 2.500.000 tanpa DP (contoh gabung 1 Incoming), PO-003 6.000.000 DP 30% sudah ditagih & dibayar (contoh PO ber-DP: 1 Incoming 1 PO) | Progress 100% / DP 30% + Progress 70% | Approved, belum Incoming |
| PO-004 s.d. PO-007/MP/10/2026 | PO A–D: jasa auditor subcont 4.000.000 / 3.000.000 / 2.000.000 / 4.000.000, PT SINERGI AUDIT NUSANTARA. Incoming **TRS26110019** (PO-004 + PO-005) sudah ditagih RI-2026-11-000090 dan dibayar; Incoming **TRS26110020** (PO-006 + PO-007) belum ditagih (contoh 1 Receive Invoice = 1 Incoming berisi 2 PO) | Progress 100% | Incoming selesai |
| PO-008/MP/11/2026 | Jasa auditor subcont audit internal 10.000.000, PT KONSULTAN MUTU INDONESIA | DP 100% | Approved |

| No PR | Jenis | Item (sisa) | Status |
|---|---|---|---|
| PRN26110045 | Departemen (Consulting) | Jasa auditor subcont surveillance ISO 45001 1 Paket | Outstanding |
| PRN26110047 | Departemen (Training) | Jasa trainer subcont public training ISO 9001 1 Paket, Sewa ruang training 2 Hari | Outstanding |
| PRN26110051 | Departemen (Consulting) | Jasa penerjemah dokumen 3 Dokumen (dari 5, 2 sudah di-PO) | Partial |
| PRN26110053 | Departemen (HSE) | Jasa tenaga sampling lapangan 10 Hari | Outstanding |
| PRN26110054 | Departemen (HSE) | Jasa penyusunan dokumen UKL-UPL 1 Paket, Jasa kalibrasi alat ukur 2 Unit | Outstanding |
| PRN26110056 | Departemen (Consulting) | Jasa auditor subcont ISO 14001 1 Paket | Outstanding |

PPN 11% untuk supplier PKP (semua kecuali CV MITRA TRAINING INDONESIA yang non-PKP, PO-R-33). Semua nilai di bawah dalam Rupiah.

---

## Case 1: Create PO dari 1 PR, Pengambilan PR **Penuh**, supplier lama

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 1.1 | **Purchase → Purchase Order** | Kolom: # · No PR · No PO · Tanggal PO · Nilai PO · Keterangan · Reject Reason (Revisi) · Status (stepper) · Action (gear) | |
| 1.2 | Klik **Create PO** | Halaman **Pilih PR**: 6 PR di atas. Kolom **Status PR** = riwayat (Outstanding "belum ada PO" / Partial "sebagian sudah di-PO"), PRN26110051 Partial dengan sisa penerjemah 3 Dokumen. Catatan: Penuh / Partial untuk PO ini dipilih di form (Pengambilan PR) | |
| 1.3 | Klik **Proses PO** tanpa centang | Ditolak: "Centang minimal satu PR" | |
| 1.4 | Centang **PRN26110045** → Proses PO | Form PO, bagian 1 menampilkan PR PRN26110045, Department "Consulting · DEPARTEMEN" | |
| 1.5 | Ketik Nama Supplier `PT HIGIENE INDUSTRI SOLUSI` | Muncul "Supplier lama, rekening terisi otomatis". Bank BCA, No. Rekening, Atas Nama terisi | |
| 1.6 | Pengambilan PR: **Penuh** | Centang item dan PO Qty terkunci (tidak bisa diubah) | |
| 1.7 | Lihat kolom Unit Price | Sudah terisi dari **harga PR** (4.000.000), di bawahnya "Harga PR 4,000,000". Nilai 4.000.000, PPN 440.000, Total 4.440.000. Bar bawah: Total Order **4.440.000** | |
| 1.7a | Ubah Unit Price jadi `3800000` (hasil negosiasi), lalu kembalikan ke `4000000` | Bisa diubah; muncul selisih "-200,000 (-5%)" hijau. Setelah dikembalikan, selisih hilang | |
| 1.8 | TOP: **Tambah Termin** | Baris 1 Group TOP DP, Progress 100, Value 4.440.000. Pilihan Group TOP hanya DP dan Progress | |
| 1.9 | Ubah Progress baris 1 jadi `30` | Value 1.332.000. Baris total: "Kurang 70%" | |
| 1.10 | **Tambah Termin** lagi | Baris 2 otomatis Group TOP **Progress** 70% (sisa). Baris total: "✓ Total 100%" | |
| 1.11 | Ubah baris 2 jadi `90` → **Simpan PO** | Ditolak: "Total TOP tidak boleh lebih dari 100%". Baris total: "Lebih 20%" | |
| 1.10a | Bagian Detail PO → field **PPN** | Default **PPN 11% (supplier PKP)**. Ketik supplier `CV MITRA TRAINING INDONESIA` → otomatis **Tanpa PPN (supplier non-PKP)**, kolom PPN item jadi 0. Kembalikan ke `PT HIGIENE INDUSTRI SOLUSI` → PPN 11% | |
| 1.11a | Bagian Detail PO: cek field, lalu **Lampiran PO** pilih 3 file: `Penawaran.pdf`, `Foto lokasi.jpg`, `rekap.xlsx` | Tidak ada field Local / Import. `rekap.xlsx` ditolak ("hanya png, jpg, atau pdf"); 2 file lain tampil sebagai chip dan bisa dihapus dengan × | |
| 1.12 | Kembalikan baris 2 ke `70` → **Simpan PO** | PO-015/MP/11/2026 tersimpan, Waiting Approval. Stepper: Dibuat ✓, posisi **Approval** | |
| 1.12a | Gear PO-015 → **View** | Baris "Lampiran PO" menampilkan nama file yang diunggah | |
| 1.13 | Create PO lagi | PRN26110045 sudah tidak ada di daftar (habis) | |

## Case 2: Create PO dari 2 PR, Pengambilan PR **Partial**, supplier baru

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 2.1 | (Tidak bisa diuji dengan data contoh: semua PR jasa / Departemen.) Kalau ada PR beda jenis (Stok / Asset) dicentang bersama PR Departemen → Proses PO | Ditolak: PR beda jenis | |
| 2.2 | **Clear Checked PR** | Semua centang hilang | |
| 2.3 | Filter Status **Partial** | Hanya PRN26110051 | |
| 2.4 | Filter dikosongkan, centang **PRN26110047** → Proses PO | 2 item: Jasa trainer subcont (1 Paket) dan Sewa ruang training (2 Hari) | |
| 2.5 | Ketik supplier `CV Maju Jaya`, Bank `Mandiri`, No. Rekening `123.000.999` | Muncul "Supplier baru, disimpan saat PO disimpan" | |
| 2.6 | Unit Price trainer dan sewa ruang sudah terisi dari harga PR (1.500.000 dan 2.500.000). TOP isi cepat **Progress 100%** → Simpan PO | Ditolak: "Pilih Pengambilan PR" | |
| 2.7 | Pengambilan PR **Partial** → Simpan PO | Ditolak: semua sisa PR diambil, pilih Penuh atau kurangi | |
| 2.8 | Hilangkan centang item **Sewa ruang training** | Baris sewa ruang abu-abu, total "(1 dari 2 item)", Total Order 1.665.000 | |
| 2.9 | Simpan PO | PO-016 tersimpan. Di daftar PO, di bawah No PR ada tanda **"PO Partial dari PR"** | |
| 2.10 | Create PO lagi | PRN26110047 tetap tampil, sisa Sewa ruang training 2 Hari | |
| 2.11 | Centang **PRN26110051** → Proses PO. Isi supplier, Pengambilan PR Partial, Unit Price `750000`, PO Qty penerjemah `5`, TOP isi cepat Progress 100% → Simpan | Ditolak: PO Qty melebihi Qty PR (sisa 3) | |
| 2.12 | Klik **Kembali** | Kembali ke daftar PO tanpa menyimpan | |

## Case 3: Approval PO

Butuh: Case 1 dan 2.

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 3.1 | **Purchase → Approval PO** | 3 PO menunggu: PO-013, PO-015, PO-016 | |
| 3.2 | PO-013 → **Approve** | PO-013 Approved. Di daftar PO, stepper lanjut ke posisi **Incoming** (Invoice DP dan Bayar DP dicoret karena tanpa DP) | |
| 3.3 | PO-015 → **Reject** tanpa alasan | Ditolak, alasan wajib | |
| 3.4 | Isi alasan `Harga terlalu tinggi` → Reject | Daftar PO: Reject Reason terisi, titik Approval merah, "Ditolak: Approval PO · Reject: Harga terlalu tinggi" | |

## Case 4: PO dengan DP sampai lunas (contoh foto, PO-014)

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 4.1 | **Warehouse → Incoming** → **+ Incoming** → supplier PT LABORATORIUM LINGKUNGAN NUSANTARA → PO-014 **Pilih** | Ditolak: "Receive Invoice DP dulu" | |
| 4.2 | **Purchase → Receive Invoice** | Dua tab: **Invoice DP** ("n menunggu") dan **Invoice Umum (by Incoming)**. Di tab DP: alur 4 langkah, 3 ringkasan (Menunggu invoice / Proses pembayaran / Lunas), catatan "tidak ada Partial", filter Supplier dan Status. Tiap baris: PO & supplier, termin, tagihan DPP + PPN, status | |
| 4.3 | Tab Invoice DP → baris PO-014 → **Terima Invoice** | Form 3 bagian (Yang ditagih · Data invoice supplier · Rekening tujuan), tanpa Kurs: DPP 20.000, PPN 2.200, Total DP 22.200. Jurnal Dr Uang Muka 1050-30-1 20.000 + Dr PPN Masukan 1050-40-6 2.200 / Cr Hutang Usaha 2010-10-0 22.200 | |
| 4.4 | Save tanpa Nomor Invoice, lalu isi Nomor Invoice tanpa Nomor Faktur Pajak | Ditolak dua kali: Nomor Invoice wajib, lalu **Nomor Faktur Pajak wajib (supplier PKP)** | |
| 4.5 | Nomor Invoice `INV/LAB/DP/001` → Save | RI-… tersimpan; termin hilang dari sub-tab **Belum ditagih** dan muncul di sub-tab **Sudah ditagih** dengan status **Belum Lunas** (PO-R-38) | |
| 4.6 | **Request Payment** → kategori PO | RI tadi: "Pembayaran DP : PO-014/MP/11/2026 (PT LABORATORIUM LINGKUNGAN NUSANTARA)", DPP 20.000, **PPN 2.200 tercentang dan terkunci** ("dari RI"), Dibayarkan 22.200 | |
| 4.7 | **Bayar RI** (lihat Persiapan) | Form Payment: jurnal Dr Hutang Usaha 2010-10-0 22.200 / Cr Bank 22.200, **tanpa baris PPN** | |
| 4.8 | Kembali ke **Receive Invoice DP** | PO-014 **Lunas** + No. Payment BK-… | |
| 4.9 | **Incoming** → **Incoming baru** → supplier → tabel PO (bisa dicari) → baris PO-014 **centang** (atau + Pilih). Isi PIC, Dokumen penerimaan | Tiap baris PO menampilkan item, nilai, % sudah diterima, status DP. PO terpilih tercentang dan naik ke atas; daftar tidak menyusut, PO lain tetap bisa dicentang. Muncul pilihan **Jenis Penerimaan** (kartu Penuh / Partial, wajib); sebelum dipilih, isian jumlah terkunci | |
| 4.9a | (Opsional, dijalankan sebelum 4.7) **Incoming** → PO-014 → Pilih saat DP sudah di-Receive Invoice tapi belum dibayar | Form tetap terbuka, muncul peringatan kuning **"DP belum dibayar (RI-… · DP 20%)"**. Incoming tetap bisa disimpan (PO-R-22) | |
| 4.10 | Save tanpa memilih Jenis Penerimaan | Ditolak: "Pilih Jenis Penerimaan" | |
| 4.11 | Jenis Penerimaan **Penuh** | % Diterima otomatis 100 dan terkunci. Nilai 100.000, **potong Uang Muka 0** (keterangan "sisa DP 20.000 dipotong di Receive Invoice"), Unbill 100.000. Jurnal Dr Biaya (diisi user) 100.000 / Cr Unbill 2010-10-2 100.000 (PO-R-46) | |
| 4.12 | Save | TRS… tersimpan, kolom Penerimaan "**Penuh** ke-1" | |
| 4.13 | **Receive Invoice** → tab **Invoice Umum** → baris Incoming tadi (1 baris = 1 Incoming) → **Terima Invoice** | Ini tagihan terakhir PO-014 (sudah diterima penuh), jadi potong DP otomatis **Full**: "sisa DP 20.000 wajib dipotong habis". Nilai Incoming 100.000, Potong DP 20.000, DPP tagihan 80.000 + PPN 8.800 = **88.800**. Jurnal Dr Unbill 100.000 + Dr PPN 8.800 / Cr Uang Muka 20.000 / Cr Hutang 88.800 | |
| 4.14 | Nomor Invoice `INV/LAB/0100` → Save | Baris Incoming hilang dari sub-tab **Belum ditagih** dan muncul di sub-tab **Sudah ditagih**. RI- baru "Pembayaran PO : PO-014/MP/11/2026 (PT LABORATORIUM LINGKUNGAN NUSANTARA)" | |
| 4.15 | **Bayar RI** pelunasan | DPP 80.000 + PPN 8.800 terkunci = 88.800. Jurnal Dr Hutang 88.800 / Cr Bank | |
| 4.16 | **Purchase Order** | Stepper PO-014 semua hijau: **"Selesai · semua tahap lunas"** | |
| 4.17 | **Accounting → Jurnal All · tab PO** (tabel Saldo per PO) | PO-014: Uang Muka 0, Unbill 0, Hutang 0, Biaya 100.000. 5 jurnal: Receive Invoice DP, Payment, Incoming, Receive Invoice Umum, Payment | |

## Case 5: Incoming **Partial** untuk jasa (PO-012)

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 5.1 | Receive Invoice DP PO-012 (Nomor Invoice `INV/HIS/DP/001`) → **Bayar RI** | DP 2.000.000 + PPN 220.000 = 2.220.000 lunas | |
| 5.2 | Incoming → supplier PT HIGIENE INDUSTRI SOLUSI → PO-012 → Jenis Penerimaan **Partial** | Kolom Diterima sekarang bisa diisi Qty (satuan PO), % atau Rp; ketiganya saling mengisi | |
| 5.3 | Isi Rp `5000000` | Kolom % otomatis 50. Nilai 5.000.000, **potong Uang Muka 0** (DP dipotong di Receive Invoice), Unbill **5.000.000**. Jurnal Dr Biaya / Cr Unbill | |
| 5.4 | Ganti % jadi `100` → Save | Ditolak: semua sisa diterima, pilih Penuh | |
| 5.5 | Ganti % jadi `150` → Save | Ditolak: melebihi outstanding | |
| 5.6 | Kembali ke `50` → Save | TRS… "**Partial** ke-1". Stepper PO-012: posisi **Incoming · Partial** | |
| 5.7 | Receive Invoice Umum → baris Incoming tadi → **Terima Invoice** | Potong DP default **Proporsional**: 20% × 5.000.000 = **1.000.000**. DPP tagihan 4.000.000 + PPN 440.000 = **4.440.000**. Pilih **Full** → potong 2.000.000, total 3.330.000 (isian invoice tidak hilang). Kembali ke Proporsional → Save. Sisa Uang Muka PO-012 = 1.000.000 (PO-R-46) | |
| 5.8 | Incoming PO-012 lagi → Jenis Penerimaan **Penuh** | % otomatis 50 (sisa) dan terkunci. Tanpa potongan DP, Unbill 5.000.000. Teks "Penerimaan ke-2 untuk PO-012" | |
| 5.9 | Save, lalu Receive Invoice Umum untuk Incoming ke-2 | Tagihan terakhir PO: potong DP otomatis **Full** = sisa 1.000.000 (tidak bisa pilih). DPP 4.000.000 + PPN 440.000 = **4.440.000**. Uang Muka PO-012 jadi 0 | |
| 5.10 | Purchase Order | Stepper PO-012: Incoming ✓, Invoice ✓, posisi **Bayar** (2 RI belum dibayar) | |

## Case 6: PO tanpa DP, Incoming bertahap (1 Receive Invoice per Incoming)

Butuh: Case 3 (PO-013 Approved). **1 Receive Invoice = tepat 1 Incoming** (PO-R-47).

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 6.0 | **Warehouse → Incoming** → klik **Incoming baru**, lalu **Kembali ke Daftar Incoming** | Saat form terbuka hanya form yang tampil (Daftar Incoming tidak ada di bawahnya). Setelah Kembali, halaman index Daftar Incoming tampil lagi (PO-R-39) | |
| 6.1 | Incoming PO-010 (CV MITRA TRAINING INDONESIA) → **Penuh** | 100% terkunci. Jurnal Dr **Biaya** 15.000.000 / Cr Unbill 15.000.000, tanpa potong DP | |
| 6.2 | Incoming PO-013 (PT LABORATORIUM LINGKUNGAN NUSANTARA) → **Partial**, isi Qty `20` Titik | % otomatis 40, Rp 1.100.000. Dr Biaya **1.100.000**, sebesar yang diterima, bukan nilai PO penuh | |
| 6.3 | Receive Invoice Umum | Tiap Incoming tampil **1 baris** dengan 1 tombol **Terima Invoice**; tidak ada centang untuk menggabung beberapa Incoming | |
| 6.4 | Incoming PO-013 lagi → **Penuh** | Sisa 60% otomatis dan terkunci | |
| 6.5 | Receive Invoice Umum: **Terima Invoice** Incoming PO-013 ke-1, lalu Incoming PO-013 ke-2 | 2 RI terpisah (1 RI = 1 Incoming): 1.100.000 + PPN 121.000 = 1.221.000 dan 1.650.000 + PPN 181.500 = 1.831.500. Keterangan "Pembayaran PO : PO-013/MP/11/2026 (PT LABORATORIUM LINGKUNGAN NUSANTARA)" | |
| 6.6 | **Bayar RI** tersebut | Jurnal Payment per PO (lihat Jurnal All · card Pembayaran) | |
| 6.7 | Receive Invoice Umum: Incoming PO-010 saja → Terima Invoice | Supplier non-PKP: **PPN 0**, isian Faktur Pajak diganti keterangan "Supplier non-PKP". Total 15.000.000. Simpan → Unbill PO-010 kembali 0 | |

## Case 6b: Incoming beberapa PO, dan PO ber-DP harus 1 Incoming 1 PO (PO-R-34, PO-R-41, PO-R-42)

Langsung setelah Reset data. Data contoh: PT SINERGI AUDIT NUSANTARA **PO-001** (3.500.000, tanpa DP), **PO-002** (2.500.000, tanpa DP), **PO-003** (6.000.000, DP 30% sudah Receive Invoice DP RI-2026-11-000091 dan dibayar BK-2611-0091).

**Aturan:** PO tanpa DP boleh digabung beberapa PO dalam 1 Incoming (supplier sama). **PO yang ada termin DP hanya 1 Incoming untuk 1 PO**, tidak bisa digabung dengan PO lain (baik PO lain itu ber-DP atau tidak), supaya potongan Uang Muka jelas per Incoming.

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 6b.1 | **Warehouse → Incoming → Incoming baru** → supplier PT SINERGI AUDIT NUSANTARA | Tabel 3 PO terbuka dengan checkbox: PO-001 & PO-002 "Tanpa DP", PO-003 "DP lunas". Info "Centang satu atau beberapa PO … PO yang ada DP tidak bisa digabung" | |
| 6b.2 | **Centang** PO-001 | PO-001 tercentang dan naik ke atas, "1 dipilih". PO-002 tetap bisa dicentang. **PO-003 terkunci** (checkbox & + Pilih nonaktif) dengan keterangan "Ada DP: Incoming sendiri" | |
| 6b.3 | **Centang** juga PO-002 | "2 dipilih". Di bagian Isi penerimaan muncul **2 blok PO sekaligus** (bukan tab): "PO 1 dari 2 · PO-001" dan "PO 2 dari 2 · PO-002", masing-masing berstatus "belum diisi"; di bawah ada **Total Incoming (2 PO)** (PO-R-43) | |
| 6b.4 | Isi PIC, dokumen BAST (satu kali untuk semua PO). Blok PO-001: Jenis Penerimaan **Penuh**. Klik **Simpan** sebelum PO-002 diisi | Ditolak: "PO-002/MP/11/2026: Pilih Jenis Penerimaan" (pesan menyebut PO yang belum diisi) | |
| 6b.5 | Blok PO-002: **Penuh**. Lihat tiap blok | Tiap PO punya subtotal (Diterima / Potong DP / Unbill) dan **Preview jurnal PO itu sendiri**: PO-001 Dr Biaya / Cr Unbill 3.500.000, PO-002 2.500.000. Total Incoming 6.000.000, "Semua PO sudah diisi" | |
| 6b.6 | **Simpan Incoming** | 1 nomor TRS-…, jurnal **per PO** (2 jurnal). Daftar Incoming: 1 baris dokumen "2 PO dalam 1 Incoming" | |
| 6b.7 | **Incoming baru** → supplier SINERGI → centang **PO-003** | Bisa: PO-003 dibuat Incoming sendiri. Setelah PO-003 dipilih, PO lain terkunci ("PO terpilih ada DP: Incoming sendiri"). Kembali tanpa simpan | |
| 6b.8 | **Receive Invoice → Invoice Umum** | Incoming 6b.6 tampil **1 baris**: "2 PO dalam Incoming ini", daftar PO-001 (3.500.000) dan PO-002 (2.500.000), 1 tombol **Terima Invoice** (PO-R-47) | |
| 6b.9 | **Terima Invoice** → isi Nomor Invoice + Faktur Pajak → Simpan | Form berisi 2 baris PO; total 6.000.000 + PPN 660.000 = **6.660.000**. Satu RI untuk kedua PO, jurnal tetap **per PO** (2 jurnal Receive Invoice Umum) | |
| 6b.10 | Kembali ke Incoming | Status dokumen Incoming **"Sudah ditagih"** (tidak ada lagi "Sebagian ditagih") | |
| 6b.11 | (PO lama dengan DP) Incoming baru → supplier PT LABORATORIUM LINGKUNGAN NUSANTARA → centang PO-014 (DP 20%, setelah Case 4.3–4.5) | PO-013 terkunci, tidak bisa digabung. PO-014 dan PO-013 dibuat Incoming masing-masing | |
| 6b.12 | Kalau supplier hanya menagih sebagian PO | Tidak bisa dari Incoming gabungan: Purchasing memecah Incoming sesuai cara supplier menagih (prosedur PO bagian C) | |

## Case 6c: Contoh siap pakai, PO A–D dalam 2 Incoming (PO-R-35, PO-R-47)

Langsung setelah Reset data (tidak butuh case lain).

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 6c.1 | **Warehouse → Incoming** | **TRS26110019** (PO-004 + PO-005) status **Sudah ditagih** (RI-2026-11-000090); **TRS26110020** (PO-006 + PO-007) "2 PO dalam 1 Incoming", status **Belum ditagih** | |
| 6c.2 | Klik **Jurnal** pada TRS26110020 | 2 jurnal, satu per PO: Dr Biaya / Cr Hutang Belum Ditagih sebesar nilai PO masing-masing | |
| 6c.3 | **Receive Invoice → Invoice Umum** | Sub-tab **Belum ditagih (1)** dan **Sudah ditagih (1)**. Belum ditagih: 1 baris TRS26110020 berisi PO-006 (2.000.000) dan PO-007 (4.000.000). Sudah ditagih: RI-2026-11-000090 (TRS26110019, 7.770.000, Lunas) | |
| 6c.4 | **Accounting → Jurnal All · tab PO** (tabel Saldo per PO) | Saldo Hutang Belum Ditagih: PO-004 0, PO-005 0, PO-006 2.000.000, PO-007 4.000.000. Hutang PO-004 & PO-005 0 (sudah dibayar) | |
| 6c.5 | Invoice Umum: **Terima Invoice** TRS26110020 → isi Nomor Invoice + Faktur Pajak → Simpan | 1 RI untuk 2 PO: 6.000.000 + PPN 660.000 = **6.660.000**, jurnal per PO | |
| 6c.6 | Kembali ke Incoming | TRS26110020 **"Sudah ditagih"**; semua Unbill PO-004 s.d. PO-007 = 0 | |

## Case 6d: Jurnal All · card PO (PO-R-37)

Langsung setelah Reset data.

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 6d.1 | **Accounting → Jurnal All** | Ada card **PO** (BARU) di samping Invoicing / Penerimaan / Pembayaran / Expense Report / Pencatatan Petty Cash, berisi jumlah belum posting, total debit, tanggal tertua. Tab PO aktif | |
| 6d.2 | Lihat tabel tab PO | Incoming tampil **1 transaksi per PO**: TRS26110019 · PO-004, TRS26110019 · PO-005, TRS26110020 · PO-006, TRS26110020 · PO-007 (No. Referensi = PO), plus Receive Invoice Umum **RI-2026-11-000090**; kolom Kategori Transaksi (PO-R-43) | |
| 6d.3 | Klik **+ Post** pada baris TRS26110020 · PO-006 | Detail jurnal: kotak info (No. Transaksi, No. Referensi PO-006, Company, Divisi, Tgl Jurnal, Status Belum posting, Kategori Incoming) + 2 baris (Dr Biaya / Cr Unbill 2.000.000), seimbang | |
| 6d.4 | Klik **Posting** | Hanya transaksi PO-006 keluar dari Jurnal All (PO lain masih belum posting); muncul di **Report Jurnal All** dengan No. Jurnal Accounting **JV-TRS26110020-PO-006** + Tgl Posting | |
| 6d.5 | Klik card **Pembayaran** | Jurnal Payment PO (BK-2611-0090, Dr Hutang / Cr Bank); filter Kategori Transaksi = Payment PO | |
| 6d.6 | Buat Receive Invoice DP / Incoming / Receive Invoice Umum baru | Jurnalnya langsung masuk tab PO (belum posting) dengan kategori sesuai | |

## Case 7: DP 100% (contoh foto, PO-008)

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 7.1 | Receive Invoice DP PO-008 → Save → **Bayar RI** | DP 10.000.000 + PPN 1.100.000 = 11.100.000 | |
| 7.2 | Incoming PO-008 → **Penuh** | Dr Biaya 10.000.000 / Cr Uang Muka 10.000.000, **Unbill 0** | |
| 7.3 | Receive Invoice Umum | Incoming PO-008 tampil "Tertutup DP 100%, tidak perlu invoice" tanpa tombol Terima Invoice. Hanya PO DP 100% yang dipotong DP saat Incoming (PO-R-46) | |
| 7.4 | Purchase Order | Stepper PO-008 **Selesai** tanpa Receive Invoice Umum | |

## Case 8: DP bertahap tanpa Partial (PO-011)

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 8.1 | Receive Invoice DP | PO-011 tampil 2 baris: DP tahap 1 (10%) "**DP ke-1 dari 2**" dan DP tahap 2 (20%) "**DP ke-2 dari 2**" | |
| 8.2 | **Terima Invoice** DP ke-1 | Value DP 2.220.000 (2.000.000 + PPN), tidak bisa diubah. Catatan "ditagih penuh, tidak ada Partial. Ini DP ke-1 dari 2" | |
| 8.3 | Save DP ke-1 → coba Incoming PO-011 | Ditolak: termin DP 20% belum di-Receive Invoice | |
| 8.4 | Save DP ke-2 (4.440.000) | Stepper PO-011: Invoice DP ✓, posisi **Bayar DP** ("Menunggu Request Payment / Payment DP") | |
| 8.5 | Incoming PO-011 (DP belum dibayar) | Bisa dibuat, dengan peringatan **"DP belum dibayar"** (DP 10% dan DP 20%). Penuh → potong Uang Muka 6.000.000, Unbill 14.000.000 | |

## Case 9: PPh dipilih Finance di Request Payment

Butuh: ada RI- yang belum dibayar (misalnya dari Case 5.7 atau 6.7).

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 9.1 | Request Payment → kategori PO | Kolom PPN tercentang dan terkunci ("dari RI"). PPh 23 / PPh 21 bisa dicentang | |
| 9.2 | Centang **PPh 23** pada RI dari Case 5.7 (DPP 4.000.000) | PPh 23 = 80.000. Dibayarkan 4.440.000 − 80.000 = **4.360.000** | |
| 9.3 | Coba hilangkan centang PPN | Tidak bisa (terkunci) | |
| 9.4 | **Bayar RI** | Jurnal: Dr Hutang 4.440.000 / Cr PPh 80.000 / Cr Bank 4.360.000. Tidak ada baris PPN | |

## Case 10: Daftar PO, stepper, dan menu gear

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 10.1 | Purchase Order | Semua stepper punya 7 langkah tetap: Dibuat · Approval · Invoice DP · Bayar DP · Incoming · Invoice · Bayar | |
| 10.2 | Arahkan kursor ke titik stepper | Tooltip nama lengkap + keterangan (misal "Receive Invoice DP: 1 dari 1 termin DP di-Receive Invoice") | |
| 10.3 | Cek warna | Hijau = selesai, oranye = posisi sekarang, merah = ditolak, coret = dilewati (PO tanpa DP), abu-abu = belum | |
| 10.4 | Klik **gear** pada satu PO | Menu View / Edit / Close PO; **Print PO** dan **Kirim Email** hanya muncul kalau PO sudah Approved (PO-R-45). Klik di luar menu → menu tertutup | |
| 10.5 | Gear → **View** | Detail PO: item, TOP + status Receive Invoice / Payment, daftar Receive Invoice Umum | |
| 10.6 | Gear PO yang sudah ada Incoming | Menu **Edit** tidak muncul | |
| 10.7 | Gear → **Close PO** → isi alasan → Close It! | Badge **Closed** di bawah stepper. Menu Close PO hilang dari gear PO tersebut | |

## Case 11: Print PO dan Kirim Email (PO-R-45)

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 11.1 | Gear PO yang masih Waiting Approval / Rejected | Tidak ada menu Print PO dan Kirim Email | |
| 11.2 | Gear PO-012 (Approved) → **Print PO** | Template PURCHASE ORDER: kop company (alamat / NPWP "(diisi user)"), Kepada (PT HIGIENE INDUSTRI SOLUSI, alamat, email, Supplier PKP), No. PO / Tanggal / No. PR / Departemen, tabel item, Subtotal 10.000.000 + PPN 11% 1.100.000 = **11.100.000**, Termin (DP 20%, Progress 30%, Progress 50%), Ketentuan, tanda tangan Purchasing · Dept Head Finance · Supplier | |
| 11.3 | Klik **Cetak / Simpan PDF** | Jendela cetak browser terbuka (simpan sebagai PDF) | |
| 11.4 | Gear PO-012 → **Kirim Email** | Kepada terisi **finance@higieneindustri.co.id** dari master supplier, CC, Subjek "Purchase Order PO-012/MP/11/2026 - PT Sentral Tehnologi Managemen", isi email, lampiran **PO-012-MP-11-2026.pdf** | |
| 11.5 | Ganti Kepada jadi `bukan-email` → Kirim | Ditolak: "Isi email tujuan yang valid" | |
| 11.6 | Kembalikan email → Kirim | Sukses. Menu gear berubah jadi **Kirim Ulang Email**; **View** PO menampilkan Riwayat email (tanggal, tujuan, pengirim) | |

## Case 12: Potong DP proporsional / full di Receive Invoice (PO-R-46)

Butuh: PO-003 (DP 30% sudah ditagih dan dibayar, data contoh). DPP 6.000.000, DP 1.800.000.

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 12.1 | Incoming PO-003 → **Partial** 50% | Nilai 3.000.000, potong Uang Muka 0, Unbill 3.000.000 | |
| 12.2 | Receive Invoice Umum → Terima Invoice Incoming tadi | Pilihan potong DP: **Proporsional** (default) 30% × 3.000.000 = **900.000** / **Full** sisa DP 1.800.000. Proporsional: DPP 2.100.000 + PPN 231.000 = **2.331.000**. Jurnal Dr Unbill 3.000.000 + Dr PPN 231.000 / Cr Uang Muka 900.000 / Cr Hutang 2.331.000 | |
| 12.3 | Pilih **Full** | Potong 1.800.000, DPP 1.200.000 + PPN 132.000 = 1.332.000 | |
| 12.4 | Save dengan Proporsional, lalu Incoming sisa 50% (Penuh) → Terima Invoice | Tagihan terakhir: potong DP otomatis **Full** = sisa 900.000 (tidak bisa dipilih). Uang Muka PO-003 jadi 0 | |

## Case 13–15, 17–19: dipindah ke test case RFQ

RFQ, perbandingan, approval pemilihan, Master Supplier, e-commerce, Buat RFQ, penilaian supplier, dan pemenang per item sekarang di [`../rfq/test-case-rfq.md`](../rfq/test-case-rfq.md) (Case RFQ-1 s.d. RFQ-7, PO-R-78). Case 16 (Ongkos kirim di PO) tetap di sini.

## Case 16: Ongkos kirim di PO (PO-R-57)

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 16.1 | Create PO → isi Ongkos kirim 30.000 | Bar total menampilkan Ongkir; Sub Total, PPN (bila PKP), Total, nilai TOP ikut | |
| 16.2 | Ongkos kirim minus → Simpan | Ditolak | |
| 16.3 | Simpan | PO punya item **Ongkos kirim**; ikut Incoming, Receive Invoice, Print PO | |

## Case 20: Close PO ditolak selama masih ada sisa Uang Muka (PO-R-79)

Langsung setelah Reset data.

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| 20.1 | Purchase Order → gear **PO-003** (DP 30% sudah ditagih dan dibayar, belum Incoming) → **Close PO** | Ditolak: "Close PO ditolak", sisa **Uang Muka (DP) 1.800.000** (1050-30-1); PO tetap aktif | |
| 20.2 | Gear **PO-001** (tanpa DP) → Close PO → isi alasan → Close It! | PO ter-close | |
| 20.3 | PO-003: Incoming penuh → Receive Invoice Umum (DP otomatis dipotong habis) → Close PO | Uang Muka 0, Close PO bisa | |

## Belum bisa diuji

- COA debit Incoming untuk PO Departemen (Biaya) dan Asset (Aset). Mockup memakai "(diisi user)"; **disetting manual** nanti (PO-R-80).
- Ada tidaknya data PO / PR berstatus Partial di sistem sekarang (cek database).

