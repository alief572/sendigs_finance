# Test case: Bukti Potong PPh (to-be sendigs)

Buka `specs/docs/pph-invoice/index.html` dan klik **Reset data** dulu.

- Hari ini di mockup: 27-Nov-2026.
- **Penerimaan Piutang tidak diubah dan tidak ada di mockup** (PPH-R-13). Data di bawah dianggap penerimaan yang sudah tersimpan di sistem, dengan pilihan PPh apa adanya (**Potong PPh 23** / **Tidak potong PPh 23**).
- Input bukti potong **tanpa jurnal**.
- Satu-satunya jurnal dari alur ini adalah **Payment pengembalian ke client** (modul Request Payment): **PPh 23 Disetor 1106-01-02**, UMKM: **PPh Final Disetor 1106-01-05**.

## Data contoh (sudah ada di menu Bukti Potong PPh)

| No. Invoice | Customer | Company | Penerimaan (sistem) | Pilihan PPh | PPh | Tab / status awal |
|---|---|---|---|---|---|---|
| INV 281/STM/2026 | PT MADA WIKRI TUNGGAL | STM | 00058/RKN-KRG/XI/26 · 20-Nov-2026 | Potong PPh 23 | 300.000 | PPh Dipotong · Menunggu Bukti Potong |
| INV 297/VSB/2026 | PT KERETA API INDONESIA | VUCA | 00061/RKN-KRG/XI/26 · 26-Nov-2026 | Potong PPh 23 (UMKM, PPh Final 0,5%) | 40.000 | PPh Dipotong · Menunggu Bukti Potong |
| INV 245/SSC/2026 | PT INDO KORDSA TBK | SUSTAIN | 00055/RKN-KRG/XI/26 · 12-Nov-2026 | Potong PPh 23 | 400.000 | PPh Dipotong · Menunggu Bukti Potong |
| INV 198/STM/2026 | PT ASAHI DENSO INDONESIA | STM | 00049/RKN-KRG/X/26 · 15-Oct-2026 | Potong PPh 23 | 220.000 | PPh Dipotong · Menunggu Bukti Potong (> 30 hari) |
| INV 150/STM/2026 | PT MADA WIKRI TUNGGAL | STM | 00031/RKN-KRG/IX/26 · 02-Sep-2026 | Potong PPh 23 | 200.000 | Selesai (ada di Bukti Potong Diterima) |
| INV 284/STM/2026 | PT ARWANA CITRAMULIA TBK | STM | 00059/RKN-KRG/XI/26 · 21-Nov-2026 | Tidak potong PPh 23 (client minta dikembalikan) | 800.000 | PPh Tidak Dipotong · Belum Diproses |
| INV 233/STM/2026 | PT HEINZ ABC INDONESIA | STM | 00057/RKN-KRG/XI/26 · 14-Nov-2026 | Tidak potong PPh 23 | 600.000 | PPh Tidak Dipotong · Belum Diproses |
| INV 290/VSB/2026 | PT KERETA API INDONESIA | VUCA | 00060/RKN-KRG/XI/26 · 24-Nov-2026 | Tidak potong PPh 23 (client tidak minta pengembalian → Close) | 100.000 | PPh Tidak Dipotong · Belum Diproses |

## Case

| No | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| PPH-01 | Sidebar | Menu **Bukti Potong PPh** (BARU) di bawah Penerimaan; Penerimaan Piutang hanya nama menu (tidak dimockup); menu lama Penerimaan PPH 23 tidak ada | |
| PPH-02 | Bukti Potong PPh → tab **PPh Dipotong** | 4 baris Menunggu Bukti Potong: INV 281, 297 (label PPh Final 0,5%), 245, 198 (umur merah > 30 hari). Kolom Penerimaan = nomor & tanggal penerimaan dari sistem | |
| PPH-03 | Tab **PPh Tidak Dipotong** | 3 baris **Belum Diproses**: INV 284, 290, 233. Kolom Request Payment "Belum"; aksi **Process to Request Payment** dan **Close**, tidak ada Input Bukti Potong. Filter Status: Belum Selesai / Selesai / Closed / Semua | |
| PPH-04 | Gear INV 284 → **Process to Request Payment** | Info penerimaan "Tidak potong PPh 23". Nominal Pengembalian 800.000 (readonly). Preview jurnal tanggal "(tanggal Payment)": Dr PPh 23 Disetor 1106-01-02 / Cr **Bank pembayar (dipilih saat Payment)**; belum tampil bank apa | |
| PPH-05 | Isi Bank `BCA`, No. Rekening `12ab` | Ditolak: no. rekening harus angka | |
| PPH-06 | No. Rekening `5260123456`, tanpa surat → klik Process to Request Payment | Ditolak: upload surat permintaan dari client | |
| PPH-07 | Upload surat → Process | "Dokumen pengembalian **KPPH/2026/11/0001** masuk Request Payment". Status **Proses Request Payment**, tahap "Di Request Payment"; belum ada jurnal di Accounting → Jurnal | |
| PPH-08 | Gear INV 284 → **Buka Request Payment** | Halaman Request Payment: KPPH/2026/11/0001 kategori **Pengembalian PPh**, 800.000, penerima PT ARWANA CITRAMULIA TBK, rekening BCA 5260123456, lampiran surat permintaan; filter Kategori Pengembalian PPh = 1 baris | |
| PPH-09 | Request Payment: centang KPPH → **Atur Pembayaran** → ajukan | Terbentuk PGJ. Di Bukti Potong PPh tahap "Approval PGJ-…" | |
| PPH-10 | Approval Request Payment: buka PGJ → Simpan Keputusan (setuju) | Di Bukti Potong PPh tahap "Menunggu Payment (PGJ-…)" | |
| PPH-11 | Payment List → pilih transfer → Proses → Form Payment | Jurnal baris bank "(pilih bank)" sampai Bank dipilih. Pilih BCA + upload bukti: Dr **PPh 23 Disetor 1106-01-02** 800.000 / Cr Bank STM 1101-02-09. Submit | |
| PPH-12 | Kembali ke Bukti Potong PPh → tab **PPh Dipotong** | INV 284 keluar dari tab Tidak Dipotong, sekarang **Menunggu Bukti Potong**, label "Dikembalikan KPPH/2026/11/0001", ada aksi Input Bukti Potong. Accounting → Jurnal: 1 jurnal Payment (pengembalian PPh) BK-… | |
| PPH-13 | INV 284 → Input Bukti Potong: nilai `750000` | NPWP terisi dari master customer; tidak ada field Masa Pajak. Nilai beda dengan sistem (800.000) ditolak | |
| PPH-14 | No `2600211001`, tanggal 26-Nov-2026, nilai 800.000, file → Proses | **Tidak ada preview jurnal**, hanya catatan "Tanpa jurnal: bukti potong hanya dicatat sebagai dokumen". Tersimpan BPT/2026/11/0002, status **Selesai**, tidak ada jurnal baru | |
| PPH-15 | INV 281 → Input Bukti Potong dengan No `2600211001` | Ditolak: nomor sudah dipakai customer lain | |
| PPH-16 | INV 198 → Input Bukti Potong No `2600199001`, nilai 220.000, file → Proses | Tersimpan Selesai, tanpa jurnal | |
| PPH-17 | Tab **Bukti Potong Diterima** | 3 record (INV 150, 284, 198), total 1.220.000. Kolom No. Bukti Potong, Tanggal, Pemotong, NPWP/NITKU, No. Invoice, Company, Jenis, Nilai PPh; tanpa Masa Pajak | |
| PPH-18 | Gear INV 284 → **View** | Record: data bukti potong, invoice, penjualan & tarif 2%, penerimaan 00059 (Tidak potong PPh 23), **pengembalian ke client KPPH/…**, file; tidak ada tabel jurnal | |
| PPH-19 | Gear INV 284 → **Print** | Dialog print berisi record yang sama + "Dicetak 27 November 2026", lalu halaman berikutnya **Lampiran: File Bukti Potong** (bupot-arwana.pdf). Di sistem: isi file PDF/gambar ikut tercetak; di mockup hanya kotak penanda | |
| PPH-20 | Search `asahi` di Bukti Potong Diterima; filter Company **SUSTAIN** di PPh Dipotong | 1 baris / 1 baris (INV 245) | |
| PPH-21 | Filter Status Selesai → gear INV 284 → **Detail** | Riwayat: Penerimaan 00059 (dari Penerimaan Piutang, tanpa jurnal), Pengembalian ke Client KPPH (rekening, surat, tanggal bayar, jurnal Payment), Bukti Potong (tanpa jurnal) | |
| PPH-22 | INV 297 (UMKM) → Input Bukti Potong nilai 40.000 | Judul "Input Bukti Potong PPh Final 0,5%"; tanpa jurnal; tersimpan Selesai | |
| PPH-23 | Tab PPh Tidak Dipotong → gear INV 290 (KAI) → **Close**: klik Close tanpa alasan, lalu isi alasan "Client bukan pemotong PPh 23, tidak ada permintaan pengembalian" → Close | Tanpa alasan ditolak. Setelah diisi: status **Closed**, hilang dari Belum Selesai, badge tab dan card "Tidak dipotong, belum diproses" berkurang 100.000. Filter Status **Closed**: INV 290 dengan alasan, tanpa aksi Process / Close. Detail: Closed (tanggal, user, alasan), tanpa jurnal. INV 233 tetap Belum Diproses | |
| PPH-24 | Tab **History (Penerimaan PPH 23 lama)** | 3 data lama read-only (Nilai PPh, Nilai Setor, Tanggal Setor, Bukti Setor) | |
| PPH-25 | Accounting → **Jurnal** setelah PPH-04..22 | Hanya 1 jurnal: Payment pengembalian (No Payment BK-… dari Request Payment); tidak ada jurnal bukti potong dan tidak ada jurnal penerimaan | |
| PPH-26 | Reset data → tab PPh Dipotong: Tahun **2026**, Bulan **November** | Filter Bulan (Semua + 12 bulan) dan Tahun (Semua, 2026, 2025) ada; catatan "berdasarkan Tanggal Penerimaan". 3 baris (INV 281, 297, 245). Bulan **Oktober** → 1 baris (INV 198) | |
| PPH-27 | Tab PPh Tidak Dipotong: Oktober 2026, lalu November 2026 | Oktober kosong; November 3 baris (INV 284, 290, 233) | |
| PPH-28 | Tab Bukti Potong Diterima: Oktober 2026, lalu November 2026 | Catatan "berdasarkan Tanggal Bukti Potong". Oktober 1 record (INV 150, bukti potong 05-Oct-2026); November kosong | |
| PPH-29 | Tab History: Bulan Semua, Tahun 2025, lalu Tahun Semua | Catatan "berdasarkan Tanggal Setor". 2025 = 1 baris (INV 198/STM/2025); Semua = 3 baris | |
| PPH-30 | Reset data → tab PPh Dipotong: lihat card, lalu filter November 2026, Oktober 2026, dan Company VUCA (bulan/tahun Semua) | Tanpa filter: belum diproses 1.500.000, menunggu bukti potong 960.000, > 30 hari 1 invoice. November 2026: menunggu bukti potong 740.000, > 30 hari 0 (badge PPh Dipotong tetap 4). Oktober 2026: 220.000, belum diproses 0, > 30 hari 1. VUCA: menunggu 40.000, belum diproses 100.000 | |
