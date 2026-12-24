# Prosedur RFQ (Request for Quotation), dipisah dari Prosedur PO (PO-R-75).
# Format sama dengan prosedur-po.xlsx (helper specs/docs/prosedur-pengajuan-pembayaran/prosedur_xlsx.py):
# A. Konsep, B. Langkah, C. Status RFQ, D. Arti istilah, sheet Pertanyaan Terbuka.
# Isi dari keputusan PO-R-48..78 (specs/docs/rfq/README.md, specs/docs/po/README.md) dan mockup ../po/index.html (menu Metode Pembelian, RFQ, Perbandingan Penawaran, Approval Pemilihan, Master Supplier).
# Dipindah dari specs/docs/po ke specs/docs/rfq (PO-R-78: dokumentasi RFQ dan PO dipisah).
# Yang belum pernah disebut user = '(diisi user)'.
# Jalankan: py specs/docs/rfq/build_prosedur_rfq.py
import os
import sys
from openpyxl import Workbook

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'prosedur-pengajuan-pembayaran'))
from prosedur_xlsx import ISI, setup, title, section, konsep, steps, table, note  # noqa: E402

OUT = os.path.join(HERE, 'prosedur-rfq.xlsx')
NJ = 'Tidak Ada Jurnal'

wb = Workbook()
ws = wb.active
ws.title = 'Prosedur RFQ'
setup(ws)
title(ws, 1, 'PROSEDUR RFQ (METODE PO → MINTA HARGA → CATAT HARGA SUPPLIER → BANDINGKAN → PILIH SUPPLIER)')

section(ws, 2, 'A. KONSEP')
r = konsep(ws, 3, [
    ('Tujuan', 'Mendapatkan harga terbaik dan supplier yang tepat sebelum PO dibuat, dengan bukti perbandingan yang bisa diperiksa. RFQ adalah proses pemilihan supplier (sourcing), terpisah dari proses PO (pemesanan, penerimaan, tagihan, pembayaran).'),
    ('Kapan dipakai', 'RFQ HANYA untuk PR dengan metode pembelian PO (PO-R-78). Setelah PR disetujui, Purchasing memilih metode pembelian di menu Metode Pembelian: PO, Kasbon, atau Direct Payment. PR metode PO wajib melalui RFQ sebelum Create PO, tanpa batas nominal. Pengecualian: penunjukan langsung (Create PO tanpa RFQ) dengan alasan wajib, tampil di Approval PO. PR Kasbon dan Direct Payment tidak lewat RFQ dan tidak lewat PO.'),
    ('Metode pembelian', 'Dipilih Purchasing di menu Metode Pembelian, sama dengan sistem sekarang (PO-R-82): PO, NON PO (= Kasbon), atau Cash / Direct Payment (badge Pembelian Cash). Satu kali Create bisa untuk beberapa PR satu category. Metode tidak bisa diubah setelah disimpan. Hanya PR metode PO yang muncul di Buat RFQ dan Create PO.'),
    ('RFQ dan penawaran', 'RFQ = surat permintaan harga dari perusahaan ke supplier. Penawaran = balasan supplier (harga, TOP, lead time) yang dikirim lewat email / WA, biasanya berupa PDF. Keduanya satu rangkaian: penawaran adalah jawaban atas RFQ, bukan dokumen yang dibuat terpisah di sistem.'),
    ('Siapa mengisi harga', 'Supplier TIDAK login ke sistem. Purchasing yang menyalin isi surat penawaran ke sistem (gear supplier → Catat harga dari supplier) dan meng-upload file penawarannya sebagai bukti. Tanpa langkah ini sistem tidak punya angka untuk dibandingkan (sama seperti Maintain Quotation di SAP atau mengisi harga RFQ di Odoo).'),
    ('Satu RFQ, banyak supplier', '1 RFQ (RFQ-YYMM-NNN, PO-R-78) berisi item PR terpilih (boleh dari beberapa PR satu jenis) dan beberapa supplier yang diundang. Supplier dipilih sekali untuk semua item. Tiap supplier mendapat sub nomor (-001, -002, …) untuk Print / Email RFQ. Tidak ada minimal jumlah supplier dan tidak ada batas tanggal penawaran.'),
    ('Pemenang per item', 'Pemenang dipilih per item dan boleh berbeda supplier (cross supplier). Purchasing MENGUSULKAN, approver (Management / Direktur) MEMUTUSKAN (pemisahan tugas): setuju, pilih supplier lain dengan alasan, atau tolak.'),
    ('Master Supplier', 'Supplier yang diundang wajib dari Master Supplier (Master Data → Master Supplier) dan berstatus aktif. Ditambah / diubah oleh Purchasing, tanpa pengecekan Finance (PO-R-78). Penilaian supplier: Purchasing menilai kapan saja, 1 skor 1–5 + catatan wajib, referensi PO opsional; rata-rata tampil saat mengundang, membandingkan, memilih, dan Create PO.'),
    ('E-commerce', 'Harga marketplace ikut RFQ tanpa surat penawaran: Purchasing mencatat harga tayang, ongkir, tanggal cek, link produk dan screenshot (wajib); TOP otomatis DP 100%. Cukup 1 supplier E-COMMERCE di Master Supplier; beberapa link dibandingkan sebagai E-commerce, E-commerce #2, dst.'),
    ('Spesifikasi', 'Spesifikasi diminta per item diisi di RFQ (default dari deskripsi PR, ikut tercetak di Print RFQ). Spesifikasi ditawarkan dicatat per item saat mencatat harga supplier (opsional). Keduanya tampil di tabel perbandingan; spesifikasi pemenang menjadi deskripsi item PO.'),
    ('Keluar ke', 'Prosedur PO: setelah pemilihan disetujui, Create PO dibuat per supplier pemenang dengan supplier, harga, spesifikasi, TOP, dan file penawaran terisi otomatis. RFQ berstatus PO Dibuat setelah semua pemenang punya PO.'),
    ('Jurnal', 'RFQ tidak membentuk jurnal. Jurnal baru terbentuk di Prosedur PO (Receive Invoice, Incoming, Payment).'),
])
r += 1

section(ws, r, 'B. LANGKAH PROSEDUR RFQ')
r = steps(ws, r + 1, [
    ('R0', 'Pilih metode pembelian', 'Purchasing',
     'Menu Metode Pembelian → Add → pilih Metode Pembelian (PO / NON PO / Cash / Direct Payment) dan Category (Material / Stok / Departemen / Asset) → centang PR yang belum punya metode → Create → Yes, Process it!. PR pindah ke daftar Metode Pembelian dengan badge PO / NON PO / Pembelian Cash. PO lanjut ke R1; NON PO (Kasbon) / Cash (Direct Payment) diproses di menunya masing-masing (di luar prosedur ini). Metode tidak bisa diubah setelah disimpan.', NJ),
    ('R1', 'Buat RFQ', 'Purchasing',
     'Menu RFQ → Buat RFQ → pop-up Pilih item PR (hanya PR metode PO; cari, centang item dari satu atau beberapa PR satu jenis) → Lanjut → form: 1) Item PR terpilih (bisa Ubah / tambah item), 2) Supplier yang diundang (dipilih sekali untuk semua item, urut penilaian tertinggi), 3) Keterangan → Buat RFQ. Lengkapi Spesifikasi diminta per item bila perlu. Sisa item PR bisa dibuatkan RFQ lain.', NJ),
    ('R2', 'Kirim RFQ ke supplier', 'Purchasing',
     'Detail RFQ → gear per supplier → Print RFQ (simpan PDF) atau Email RFQ (tujuan dari email Master Supplier, lampiran PDF RFQ; riwayat kirim tercatat). E-commerce tidak dikirim.', NJ),
    ('R3', 'Catat harga dari supplier', 'Purchasing',
     'Saat supplier membalas (email / WA): gear supplier → Catat harga dari supplier → salin dari surat penawaran: harga per item (wajib), spesifikasi ditawarkan, TOP (Group DP / Progress, %, total 100%), lead time, berlaku s.d., upload file penawaran (pdf / jpg / png). E-commerce: Input harga marketplace. Supplier yang menolak / tidak membalas: gear → Tidak menawar (alasan wajib). Status kolom Harga dari supplier: Menunggu balasan → Harga dicatat / Tidak menawar.', NJ),
    ('R4', 'Tutup penawaran', 'Purchasing',
     'Setelah semua supplier ada status (minimal 1 harga dicatat) → Tutup penawaran. Angka terkunci dan RFQ pindah ke menu Perbandingan Penawaran. Bisa dibuka kembali selama belum diajukan approval.', NJ),
    ('R5', 'Bandingkan dan usulkan pemenang', 'Purchasing',
     'Menu Perbandingan Penawaran → tabel perbandingan (harga, spesifikasi diminta vs ditawarkan, subtotal, ongkir, PPN, total, TOP, lead time, masa berlaku, file) → pilih pemenang per item (radio item × supplier; tombol Pilih termurah per item) → isi Alasan pemilihan dan PIC RFQ dan tabel perbandingan (wajib) → Ajukan Approval Pemilihan.', NJ),
    ('R6', 'Approval pemilihan supplier', 'Management / Direktur',
     'Menu Approval Pemilihan → lihat tabel perbandingan, usulan dan alasan Purchasing → (a) Approve usulan, (b) Pilih supplier lain dari penawaran yang masuk dengan alasan wajib (langsung disetujui; usulan Purchasing tetap tercatat), atau (c) Reject dengan alasan (kembali ke Purchasing di Perbandingan Penawaran).', NJ),
    ('R7', 'Lanjut Create PO', 'Purchasing',
     'Detail RFQ Disetujui → Create PO per supplier pemenang (atau Purchase Order → Create PO, PR bertag hijau "Disetujui · PO dari hasil RFQ"). Lanjut ke Prosedur PO langkah 1.', NJ),
])
r += 1

section(ws, r, 'C. STATUS RFQ')
r = table(ws, r + 1, [('A', 'B'), ('C', 'F'), ('G', 'I')], ['Status', 'Arti', 'Langkah berikutnya'], [
    ('Menunggu Penawaran', 'RFQ sudah dibuat, harga supplier sedang dikumpulkan.', 'R2 kirim RFQ, R3 catat harga, R4 tutup penawaran (menu RFQ)'),
    ('Perbandingan', 'Penawaran ditutup, pemenang belum diajukan. Juga setelah ditolak approver.', 'R5 di menu Perbandingan Penawaran'),
    ('Menunggu Approval', 'Usulan pemenang menunggu keputusan approver.', 'R6 di menu Approval Pemilihan'),
    ('Ditolak', 'Usulan ditolak approver dengan alasan.', 'R5 ulang (pilih ulang / buka kembali penawaran)'),
    ('Disetujui', 'Pemenang sudah diputuskan.', 'R7 Create PO per supplier pemenang'),
    ('PO Dibuat', 'Semua supplier pemenang sudah punya PO. RFQ selesai.', 'Lanjut Prosedur PO'),
])
r += 1

section(ws, r, 'D. ARTI ISTILAH DI LAYAR')
r = table(ws, r + 1, [('A', 'B'), ('C', 'I')], ['Istilah', 'Arti'], [
    ('Metode Pembelian', 'Menu Purchasing (sama dengan sistem) untuk menentukan PR yang sudah disetujui dibeli lewat PO, NON PO (Kasbon), atau Cash / Direct Payment (Pembelian Cash). Hanya PO yang lanjut ke RFQ.'),
    ('RFQ', 'Request for Quotation: surat permintaan harga ke supplier. Dibuat di menu RFQ. Nomor RFQ-YYMM-NNN, sub nomor -001, -002 per supplier.'),
    ('Penawaran / surat penawaran', 'Balasan supplier atas RFQ (harga, TOP, lead time), dikirim lewat email / WA. Bukan menu tersendiri.'),
    ('Catat harga dari supplier', 'Purchasing menyalin isi surat penawaran ke sistem (dulu bernama "Input penawaran").'),
    ('Tidak menawar', 'Supplier menolak atau tidak membalas. Alasan wajib.'),
    ('Tutup penawaran', 'Mengunci harga yang sudah dicatat supaya bisa dibandingkan secara adil.'),
    ('Perbandingan Penawaran', 'Menu untuk membandingkan harga semua supplier dan mengusulkan pemenang per item.'),
    ('Approval Pemilihan', 'Menu approver untuk memutuskan pemenang. Terpisah dari Approval PO.'),
    ('Penunjukan langsung', 'Create PO tanpa RFQ, alasan wajib. Diputuskan di Approval PO.'),
])
note(ws, r + 1, 'Prosedur sesudahnya (Create PO, Approval PO, Receive Invoice, Incoming, Payment, jurnal) ada di prosedur-po.xlsx.')

# ---------------- Pertanyaan terbuka ----------------
ws = wb.create_sheet('Pertanyaan Terbuka')
setup(ws)
section(ws, 1, 'PERTANYAAN TERBUKA')
table(ws, 2, [('A', 'B'), ('C', 'F'), ('G', 'G'), ('H', 'I')], ['Topik', 'Pertanyaan', 'Status', 'Jawaban'], [
    ('RFQ di luar PO', 'Apakah metode pembelian lain (Kasbon / Direct Payment) juga perlu RFQ?', 'Terjawab', 'Tidak. RFQ hanya untuk PR dengan metode pembelian PO (24-Dec-2026, PO-R-78).'),
    ('Pemilih metode pembelian', 'Siapa yang memilih metode pembelian PR yang sudah disetujui?', 'Terjawab', 'Purchasing, di menu Metode Pembelian (24-Dec-2026, PO-R-78).'),
    ('Batas nominal RFQ', 'Apakah RFQ wajib untuk semua PR PO, atau hanya di atas nominal tertentu?', 'Terjawab', 'Wajib untuk semua PR metode PO tanpa batas nominal; pengecualian penunjukan langsung dengan alasan wajib (24-Dec-2026, PO-R-78).'),
    ('Approver pemilihan supplier', 'Siapa yang meng-approve hasil pemilihan supplier di RFQ?', 'Terjawab', 'Management / Direktur (24-Dec-2026, PO-R-78).'),
    ('Format nomor RFQ', 'Format nomor RFQ yang dipakai?', 'Terjawab', 'RFQ-YYMM-NNN, sub nomor -001, -002 per supplier untuk Print / Email (24-Dec-2026, PO-R-78).'),
    ('Pemilik Master Supplier', 'Siapa yang boleh menambah / mengubah Master Supplier, perlu tidaknya pengecekan Finance?', 'Terjawab', 'Purchasing saja, tanpa pengecekan Finance (24-Dec-2026, PO-R-78).'),
    ('Kriteria penilaian supplier', 'Kriteria, penilai, dan waktu penilaian supplier?', 'Terjawab', 'Purchasing menilai kapan saja: 1 skor 1–5 + catatan wajib, referensi PO opsional (24-Dec-2026, PO-R-78).'),
    ('PIC RFQ dan tabel perbandingan', 'PIC RFQ dan tabel perbandingan cukup teks bebas, atau dipilih dari daftar user?', 'Terjawab', 'Teks bebas, wajib diisi (24-Dec-2026, PO-R-80).'),
    ('Kode supplier', 'Format kode supplier?', 'Terjawab', 'SUP-NNN otomatis, nomor berikutnya = terbesar + 1 (24-Dec-2026, PO-R-80).'),
])
wb.save(OUT)
print('saved', OUT)
