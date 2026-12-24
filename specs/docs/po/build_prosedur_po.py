# Prosedur Jalur PO (to-be), mulai dari Create PO; RFQ dipisah ke build_prosedur_rfq.py / prosedur-rfq.xlsx (PO-R-75) dengan format specs/input/Prosedur Non Operation.xlsx:
# A. Konsep, B. Langkah (PIC + jurnal yang terbentuk), C. Aturan Incoming beberapa PO / 1 RI = 1 Incoming / potong DP (PO-R-40, 46, 47), D. Urutan per jenis TOP,
# E. Jurnal per case E1–E5 (PO-R-79), masing-masing dengan input simulasi (rumus Excel) + kontrol saldo, semua di 1 sheet.
# PIC diisi user di prosedur-po.xlsx (PO-R-28): Create PO & Close PO = Purchasing, Approval PO = Dept Head Finance, Receive Invoice = Staff Finance.
# Isi dari keputusan PO-R-06..25 (specs/docs/po/README.md) dan mockup index.html. Yang belum pernah disebut = '(diisi user)'.
# Helper gaya dipakai dari specs/docs/prosedur-pengajuan-pembayaran/prosedur_xlsx.py.
# Jalankan: py specs/docs/po/build_prosedur_po.py
import os
import sys
from openpyxl import Workbook

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'prosedur-pengajuan-pembayaran'))
from prosedur_xlsx import ISI, setup, title, section, konsep, steps, table, inputs, journal_header, journal, note, cell  # noqa: E402

OUT = os.path.join(HERE, 'prosedur-po.xlsx')
NJ = 'Tidak Ada Jurnal'
BANK = 'COA bank (ms_bank)'
DEB = 'sesuai jalur PR'
DEBN = 'Biaya (PR Dept) ' + ISI + ' / Persediaan 1070-10-8 (PR Stok) / Aset ' + ISI + ' (PR Asset)'

wb = Workbook()
ws = wb.active
ws.title = 'Prosedur PO'
setup(ws)
title(ws, 1, 'PROSEDUR PEMBELIAN DENGAN PO (PO → INCOMING → RECEIVE INVOICE → PAYMENT)')

section(ws, 2, 'A. KONSEP')
r = konsep(ws, 3, [
    ('Tujuan', 'Mengatur pembelian barang / jasa lewat Purchase Order, dari PO dibuat, barang / jasa diterima (Incoming), tagihan supplier dicatat (Receive Invoice), sampai dibayar (Payment). Mayoritas pembelian PO adalah jasa subcont.'),
    ('Sebelum PO: RFQ', 'Pemilihan supplier (Metode Pembelian → RFQ → catat harga dari supplier → perbandingan → approval pemilihan oleh Management / Direktur) ada di Prosedur RFQ (specs/docs/rfq/prosedur-rfq.xlsx). Prosedur ini dimulai dari Create PO: dari RFQ yang disetujui (supplier, harga, TOP pemenang terisi otomatis), atau penunjukan langsung tanpa RFQ dengan alasan wajib.'),
    ('Master Supplier', 'Supplier PO wajib dari Master Supplier (Master Data → Master Supplier) dan berstatus aktif; tidak ada input supplier manual di PO. Rekening bisa lebih dari 1, dipilih di Create PO (default rekening utama). Penilaian supplier tampil di Create PO. Master Supplier dikelola Purchasing; detail Master Supplier dan penilaian: Prosedur RFQ.'),
    ('Spesifikasi & ongkir', 'Spesifikasi pemenang RFQ menjadi deskripsi item PO. Ongkos kirim diisi di Create PO (opsional) dan menjadi item Ongkos kirim di PO; jurnalnya ikut akun debit item (Biaya / Persediaan / Aset) dan PPN Masukan yang sama, tanpa COA tersendiri (PO-R-81). E-commerce lewat PO: TOP DP 100% dari hasil RFQ.'),
    ('Masuk dari', 'Prosedur Pengajuan PR: PR Dept / PR Asset / PR Stock yang sudah di-approve, lalu metode pembelian PO dipilih Purchasing di menu Metode Pembelian (PO-R-78). PR Kasbon / Direct Payment tidak masuk prosedur ini. Harga di PR ditarik ke PO dan boleh diedit hasil negosiasi.'),
    ('Jenis TOP', 'Hanya DP dan Progress (Retensi tidak dipakai). DP = dibayar SEBELUM Incoming, ditagih lewat Receive Invoice DP. Progress = dibayar SETELAH Incoming, ditagih lewat Receive Invoice Umum. Full sebelum Incoming = DP 100%, full setelah Incoming = Progress 100%. Total TOP harus 100%.'),
    ('Dokumen', 'RFQ (sebelum PO): RFQ-YYMM-NNN. PO: PO-NNN/MP/MM/YYYY. Incoming: TRS-…. Receive Invoice (DP / Umum): RI-YYYY-MM-NNNNNN, otomatis masuk Request Payment kategori PO. Pengajuan pembayaran: PGJ-…. Payment: BK-YYMM-NNNN.'),
    ('PPN dan PPh', 'PPN mengikuti status PKP supplier (dipilih di Create PO): PKP → PPN Masukan 11% diakui saat Receive Invoice (DP dan Umum) dan Nomor Faktur Pajak wajib; non-PKP → tanpa PPN dan tanpa faktur. Incoming tidak membentuk PPN. Di Request Payment PPN otomatis tercentang dan terkunci, jurnal Payment tanpa baris PPN. PPh 23 dinamis: dicentang Finance di Request Payment untuk setiap pembayaran (DP, progress, pelunasan), 2% × DPP pembayaran itu.'),
    ('Incoming & Receive Invoice beberapa PO', '1 Incoming boleh berisi beberapa PO (supplier sama, semuanya tanpa DP; PO ber-DP = 1 Incoming 1 PO). 1 Receive Invoice = tepat 1 Incoming: semua PO di dalamnya ditagih sekaligus, jurnal tetap per PO. Rincian dan contoh di bagian C.'),
    ('Potong DP', 'DP dipotong di Receive Invoice Umum, bukan di Incoming: Proporsional (default, % DP di TOP × nilai yang ditagih) atau Full (seluruh sisa DP), mengikuti invoice supplier. Tagihan terakhir PO otomatis Full supaya Uang Muka habis. Pengecualian: PO DP 100% dipotong habis saat Incoming dan tidak perlu Receive Invoice Umum.'),
    ('Close PO', 'Close PO (alasan wajib) DITOLAK selama PO masih punya sisa Uang Muka 1050-30-1 (DP sudah ditagih / dibayar tetapi belum terpotong habis). Selesaikan dulu Incoming + Receive Invoice Umum sampai DP habis (PO-R-79).'),
    ('Jurnal', 'PO1–PO5, dengan contoh per case E1–E5 di bagian E sheet ini. Semua jurnal masuk Jurnal All (card PO: Receive Invoice DP, Incoming, Receive Invoice Umum; Payment PO di card Pembayaran), belum posting, lalu diposting ke accounting. Biaya admin bank mengikuti Prosedur Pembayaran / Jurnal Pembayaran (variasi V1–V3).'),
])
r += 1

section(ws, r, 'B. LANGKAH PROSEDUR PO')
r = steps(ws, r + 1, [
    (1, 'Create PO (dari RFQ yang disetujui, atau penunjukan langsung)', 'Purchasing',
     'Dari RFQ yang disetujui: tombol Create PO di RFQ, atau centang PR-nya di Purchase Order → Create PO (tag hijau RFQ disetujui). Supplier pemenang, harga penawaran, spesifikasi, TOP penawaran, file penawaran, dan ongkir terisi otomatis; PO dibuat per supplier pemenang dan hanya berisi item yang dimenangkan supplier itu (RFQ selesai setelah semua pemenang punya PO). Penunjukan langsung: Create PO → pilih PR yang tidak sedang RFQ → isi Alasan penunjukan langsung (wajib). Lalu: pilih PR (bisa beberapa PR) → pilih supplier dari Master Supplier (rekening dari master) → Pengambilan PR Penuh / Partial → cek Unit Price (dari harga PR, bisa diedit, selisih tampil) → isi Ongkos kirim bila ada (opsional, jadi item PO) → isi TOP DP / Progress (total 100%) → upload Lampiran PO (png / jpg / pdf, boleh lebih dari 1) → Simpan.', NJ),
    (2, 'Approval PO', 'Dept Head Finance', 'Approve, atau Reject dengan alasan (PO bisa direvisi). Setelah Approved, Purchasing bisa Print PO (template PO, simpan PDF) dan Kirim Email PO ke supplier dari menu gear (tujuan dari email master supplier, lampiran PDF PO, riwayat kirim tercatat). PO yang belum di-approve tidak bisa diprint / diemail.', NJ),
    (3, 'Receive Invoice DP (jika TOP ada DP)', 'Staff Finance',
     'Receive Invoice → tab Invoice DP → Terima Invoice per termin DP. Ditagih penuh sesuai % termin (tidak ada Partial; DP bertahap = beberapa termin DP). Isi Nomor Invoice, Faktur Pajak, rekening tujuan. RI- otomatis ke Request Payment: "Pembayaran DP : PO-… (supplier)".', 'Jurnal PO1: Uang Muka + PPN Masukan (D) / Hutang Usaha (K)'),
    (4, 'Request payment DP', 'Staff Finance', 'Request Payment kategori PO → Atur Pembayaran & Ajukan. PPN dari Receive Invoice terkunci; PPh dipilih Finance.', NJ),
    (5, 'Approval request payment', 'Dept Head Finance', 'PIC melakukan approval terhadap pengajuan yang masuk. Ditolak → kembali ke Request Payment dengan alasan.', NJ),
    (6, 'Transaksi di internet banking', 'Direktur', 'Transfer DP ke supplier sesuai Record Request Payment.', NJ),
    (7, 'Input payment DP ke program', 'Staff Finance', 'Payment List → Payment setelah transfer berhasil. Receive Invoice DP berubah Lunas.', 'Jurnal PO2: Hutang Usaha (D) / Hutang PPh, Bank (K)'),
    (8, 'Incoming (barang / jasa diterima)', 'Purchasing',
     'Incoming baru → pilih supplier → centang satu atau beberapa PO (supplier sama, 1 nomor Incoming, jurnal per PO; PO yang ada DP hanya 1 Incoming 1 PO) → isi PIC, dokumen penerimaan (Surat Jalan / BAST) → semua PO terpilih tampil sekaligus, per PO pilih Jenis Penerimaan Penuh / Partial (cek preview jurnal per PO) → isi yang diterima (DP belum dipotong di sini, kecuali PO DP 100%) (barang: qty; jasa: qty, % atau Rp, saling mengisi). Syarat: semua termin DP sudah di-Receive Invoice (kalau belum, ditolak). DP belum dibayar = peringatan, tetap boleh. Sisa DP dipotong habis di Incoming ini.', 'Jurnal PO3: Biaya / Persediaan / Aset (D) / Hutang Belum Ditagih (K). PO DP 100%: Cr Uang Muka'),
    (9, 'Receive Invoice Umum (tagihan setelah Incoming)', 'Staff Finance',
     'Receive Invoice → tab Invoice Umum → sub-tab Belum ditagih → pilih 1 Incoming (1 Receive Invoice = tepat 1 Incoming; semua PO di dalamnya ikut ditagih) → Terima Invoice → per PO pilih potong DP Proporsional / Full sesuai invoice supplier (tagihan terakhir otomatis Full) → isi Nomor Invoice, Faktur Pajak → Simpan. Incoming PO DP 100% (Unbill 0) tidak perlu langkah ini. RI- otomatis ke Request Payment: "Pembayaran PO : PO-… (supplier)".', 'Jurnal PO4: Hutang Belum Ditagih + PPN Masukan (D) / Uang Muka, Hutang Usaha (K)'),
    (10, 'Request payment pelunasan', 'Staff Finance', 'Sama dengan langkah 4. PPh 23 / PPh 21 dicentang Finance kalau dipotong.', NJ),
    (11, 'Approval request payment', 'Dept Head Finance', 'Sama dengan langkah 5.', NJ),
    (12, 'Transaksi di internet banking', 'Direktur', 'Transfer pelunasan ke supplier.', NJ),
    (13, 'Input payment pelunasan ke program', 'Staff Finance', 'Payment List → Payment. Kalau satu RI menggabung beberapa PO, jurnal Payment dibagi per PO. Semua tahap lunas → status PO "Selesai · Lunas".', 'Jurnal PO5: Hutang Usaha (D) / Hutang PPh, Bank (K)'),
    (14, 'Close PO (jika tidak dilanjutkan)', 'Purchasing', 'Purchase Order → gear → Close PO, alasan wajib. Ditolak kalau masih ada sisa Uang Muka (DP belum terpotong habis).', NJ),
])
r += 1

section(ws, r, 'C. ATURAN INCOMING BEBERAPA PO, RECEIVE INVOICE PER INCOMING, DAN POTONG DP')
r = konsep(ws, r + 1, [
    ('1 Incoming, beberapa PO', 'Saat Incoming, Purchasing boleh mencentang lebih dari 1 PO tanpa DP dari supplier yang sama, misalnya 1 BAST / Surat Jalan untuk beberapa PO. Hasilnya 1 nomor Incoming (TRS-…), tetapi isinya dicatat per PO: tiap PO punya Jenis Penerimaan (Penuh / Partial), nilai diterima, dan preview jurnal sendiri.'),
    ('PO dengan DP: 1 Incoming 1 PO', 'Penggabungan hanya untuk PO tanpa termin DP. PO yang punya termin DP dibuat Incoming sendiri (tidak bisa digabung dengan PO lain), supaya potongan DP-nya jelas per tagihan. Di sistem checkbox PO lain terkunci.'),
    ('Jurnal Incoming 1 jurnal per PO', 'Walau 1 nomor Incoming, jurnal Incoming dibuat per PO: Dr Biaya / Persediaan / Aset, Cr Hutang Belum Ditagih (Unbill) sebesar nilai diterima PO itu. Di Jurnal All tampil 1 transaksi per PO (No. Transaksi sama, No. Referensi = PO) dan diposting per PO.'),
    ('1 Receive Invoice = tepat 1 Incoming', 'Di Receive Invoice → Invoice Umum, satu baris = 1 Incoming, berisi daftar PO di dalamnya. Terima Invoice menagih SEMUA PO dalam Incoming itu sekaligus. Tidak bisa menagih sebagian PO dari 1 Incoming, dan tidak bisa menggabung beberapa Incoming dalam 1 Receive Invoice.'),
    ('Kalau supplier menagih sebagian PO', 'Karena 1 Receive Invoice = 1 Incoming, Purchasing memecah Incoming sejak awal sesuai cara supplier menagih (misalnya PO A + B di Incoming 1, PO C + D di Incoming 2).'),
    ('Potong DP di Receive Invoice', 'DP tidak dipotong saat Incoming. Saat Receive Invoice, per PO dipilih: Proporsional (default) = % DP di TOP × nilai yang ditagih, atau Full = seluruh sisa DP, mengikuti invoice supplier. Tagihan terakhir PO (PO sudah diterima penuh dan tidak ada Incoming lain yang belum ditagih) otomatis Full supaya Uang Muka habis. PPN pelunasan = 11% × (nilai − potong DP).'),
    ('Pengecualian DP 100%', 'PO dengan TOP DP 100% tetap lewat Receive Invoice DP dan Payment DP dulu. Saat Incoming, sisa DP langsung dipotong habis (Dr Biaya / Cr Uang Muka), Unbill 0, sehingga tidak perlu Receive Invoice Umum.'),
    ('Jurnal Receive Invoice dan Payment', 'Receive Invoice yang berisi beberapa PO tetap 1 nomor RI dengan baris jurnal per PO: Dr Unbill + Dr PPN / Cr Uang Muka (potong DP) / Cr Hutang. Payment-nya juga dicatat per PO. Di Jurnal All, Receive Invoice / Payment tampil 1 transaksi per dokumen berisi baris per PO.'),
])
r = note(ws, r, 'Contoh 1 (data di mockup): PT SINERGI AUDIT NUSANTARA, 4 PO jasa auditor tanpa DP, diterima dalam 2 Incoming sesuai cara supplier menagih.')
r = table(ws, r, [('A', 'A'), ('B', 'C'), ('D', 'E'), ('F', 'G'), ('H', 'I')], ['PO', 'Nilai diterima (DPP)', 'Incoming (jurnal per PO)', 'Receive Invoice (1 per Incoming)', 'Saldo Unbill PO'], [
    ('PO A (PO-004)', '4.000.000', 'TRS26110019: Dr Biaya / Cr Unbill 4.000.000', 'RI-2026-11-000090 (Unbill 4.000.000 + PPN 440.000)', '0'),
    ('PO B (PO-005)', '3.000.000', 'TRS26110019: Dr Biaya / Cr Unbill 3.000.000', 'RI-2026-11-000090 (Unbill 3.000.000 + PPN 330.000)', '0'),
    ('PO C (PO-006)', '2.000.000', 'TRS26110020: Dr Biaya / Cr Unbill 2.000.000', 'Belum ditagih (1 RI nanti untuk TRS26110020)', '2.000.000'),
    ('PO D (PO-007)', '4.000.000', 'TRS26110020: Dr Biaya / Cr Unbill 4.000.000', 'Belum ditagih (1 RI nanti untuk TRS26110020)', '4.000.000'),
])
r = note(ws, r + 1, 'TRS26110019 sudah ditagih seluruhnya (RI-…090 = 7.000.000 + PPN 770.000 = 7.770.000). TRS26110020 ditagih dengan 1 Receive Invoice untuk PO C + D: 6.000.000 + PPN 660.000 = 6.660.000.')
r = note(ws, r, 'Contoh 2 potong DP: PO-003 DPP 6.000.000, DP 30% = 1.800.000. Incoming 50% = 3.000.000 (Unbill 3.000.000). Receive Invoice: Proporsional 30% × 3.000.000 = 900.000 → DPP 2.100.000 + PPN 231.000 = 2.331.000; atau Full 1.800.000 → DPP 1.200.000 + PPN 132.000 = 1.332.000. Tagihan sisa 50% berikutnya otomatis Full memotong sisa DP.')
r += 1

section(ws, r, 'D. URUTAN PROSES PER JENIS TOP')
r = table(ws, r + 1, [('A', 'B'), ('C', 'G'), ('H', 'I')], ['Jenis TOP', 'Urutan langkah (nomor di bagian B)', 'Jurnal'], [
    ('Semua jenis TOP', 'Diawali Prosedur RFQ (R1–R7, prosedur-rfq.xlsx) lalu langkah 1, kecuali penunjukan langsung (langsung 1 dengan alasan)', '-'),
    ('DP 100%', '1 → 2 → 3 → 4 → 5 → 6 → 7 → 8 → selesai (Unbill 0, tidak perlu Receive Invoice Umum)', 'PO1, PO2, PO3 · case E2'),
    ('Progress 100% (tanpa DP)', '1 → 2 → 8 → 9 → 10 → 11 → 12 → 13', 'PO3, PO4, PO5 · case E1'),
    ('DP + Progress (mis. DP 20% · Progress 30% · Progress 50%)', '1 → 2 → 3–7 (DP) → 8 → 9–13 (tagihan ke-1) → 8 → 9–13 (tagihan ke-2)', 'PO1–PO5 (PO3–PO5 berulang per Incoming) · case E3 (potong Proporsional) / E4 (potong Full)'),
    ('DP bertahap (mis. DP 10% + DP 20% + Progress 70%)', '3–7 dilakukan per termin DP; Incoming (8) baru bisa setelah semua termin DP di-Receive Invoice', 'PO1 & PO2 per termin DP · case E5'),
])
r += 1

section(ws, r, 'E. JURNAL JALUR PO PER CASE (E1–E5)')
r = note(ws, r + 1, 'Setiap case punya input simulasi sendiri (angka kuning, ubah untuk mencoba) dan jurnal yang terbentuk di tiap langkah (nomor langkah = bagian B). Contoh memakai PO jasa subcont dari PR Departemen (debit Incoming = Biaya). PR Stok / Asset sama, hanya akun debit Incoming yang berbeda (lihat kolom COA). Admin bank mengikuti Prosedur Pembayaran (V1–V3), tidak ditulis di sini.')
r = table(ws, r, [('A', 'A'), ('B', 'D'), ('E', 'G'), ('H', 'I')], ['Case', 'TOP', 'Ciri', 'Jurnal'], [
    ('E1', 'Progress 100% (tanpa DP)', '1 Incoming penuh, 1 Receive Invoice Umum, 1 Payment. Bentuk paling sederhana.', 'PO3 → PO4 → PO5'),
    ('E2', 'DP 100% (contoh e-commerce)', 'Bayar penuh sebelum Incoming. Incoming langsung memotong Uang Muka; tidak ada Receive Invoice Umum.', 'PO1 → PO2 → PO3'),
    ('E3', 'DP 20% · Progress 30% · Progress 50%', '2 Incoming (50% + 50%), potong DP di RI ke-1 Proporsional; RI ke-2 tagihan terakhir otomatis Full.', 'PO1 → PO2 → (PO3 → PO4 → PO5) × 2'),
    ('E4', 'DP 20% · Progress 30% · Progress 50%', 'Sama dengan E3, tetapi RI ke-1 memotong DP Full (seluruh DP); RI ke-2 tanpa potong DP.', 'PO1 → PO2 → (PO3 → PO4 → PO5) × 2'),
    ('E5', 'DP 10% + DP 20% + Progress 70%', 'DP bertahap: 2 termin DP masing-masing ditagih & dibayar. Incoming baru bisa setelah semua termin DP di-Receive Invoice.', '(PO1 → PO2) × 2 → PO3 → PO4 → PO5'),
])

UM, PPN, HUT, UB, PPH = ('1050-30-1', 'Uang Muka (DP) Pembelian'), ('1050-40-6', 'PPN Masukan'), ('2010-10-0', 'Hutang Usaha'), ('2010-10-2', 'Hutang Belum Ditagih (Unbill)'), ('2104-01-03', 'Hutang PPh 23')
T = lambda x: f'ROUND({x}*{{ppn}},0)'          # PPN dari DPP x


def kontrol(ws, r, ref, rows):
    """Tabel kontrol saldo akhir: (akun, rumus saldo, seharusnya)."""
    cell(ws, r, 'B', 'D', 'Kontrol saldo setelah semua langkah', bold=True, border=False)
    r += 1
    for col, h, c2 in (('B', 'Akun', 'D'), ('E', 'Saldo akhir (rumus)', 'F'), ('G', 'Seharusnya', 'I')):
        cell(ws, r, col, c2, h, bold=True)
    r += 1
    for acc, f, want in rows:
        cell(ws, r, 'B', 'D', acc)
        cell(ws, r, 'E', 'F', '=' + f.format(**ref), num=True)
        cell(ws, r, 'G', 'I', want)
        r += 1
    return r


def case(ws, r, code, judul, ket, inp, jurnal, ktrl):
    section(ws, r, f'{code}. {judul}')
    r = note(ws, r + 1, ket)
    r, ref = inputs(ws, r, inp)
    r = journal_header(ws, r + 1)
    for jr in jurnal:
        r = journal(ws, r, *jr, ref=ref)
    r = kontrol(ws, r + 1, ref, ktrl)
    return r + 1


r += 1
# ---- E1 Progress 100%
r = case(ws, r, 'E1', 'PROGRESS 100% (TANPA DP)', 'Contoh: PO jasa auditor subcont DPP 10.000.000, supplier PKP, TOP Progress 100%. Diterima penuh dalam 1 Incoming, ditagih 1 Receive Invoice Umum, dibayar 1 kali dengan PPh 23 dicentang Finance.',
         [('dpp', 'Nilai PO (DPP)', 10000000), ('ppn', 'Tarif PPN (0 = supplier non-PKP)', 0.11), ('pph', 'PPh 23 dipotong saat payment (0 = tidak)', 0.02)], [
    ('E1-PO3', 'Incoming (Penuh)', 8, 'Purchasing', 'Jasa diterima 100%. Belum ada tagihan → Hutang Belum Ditagih.\nContoh: 10.000.000.',
     [(DEB, DEBN, '{dpp}', None), (*UB, None, '{dpp}')]),
    ('E1-PO4', 'Receive Invoice Umum', 9, 'Staff Finance', 'Invoice supplier diterima: Unbill ditutup, PPN Masukan diakui, jadi Hutang Usaha.\nContoh: 10.000.000 + PPN 1.100.000 = 11.100.000.',
     [(*UB, '{dpp}', None), (*PPN, T('{dpp}'), None), (*HUT, None, '{dpp}+' + T('{dpp}'))]),
    ('E1-PO5', 'Payment', 13, 'Staff Finance', 'Hutang dibayar. PPh 23 = 2% × DPP kalau dicentang Finance. Tanpa baris PPN.\nContoh: 11.100.000, PPh 200.000, transfer 10.900.000.',
     [(*HUT, '{dpp}+' + T('{dpp}'), None), (*PPH, None, 'ROUND({dpp}*{pph},0)'), (BANK, 'Bank', None, '{dpp}+' + T('{dpp}') + '-ROUND({dpp}*{pph},0)')]),
], [('Hutang Belum Ditagih 2010-10-2', '{dpp}-{dpp}', '0'), ('Hutang Usaha 2010-10-0', '({dpp}+' + T('{dpp}') + ')-({dpp}+' + T('{dpp}') + ')', '0'),
    ('Biaya / Persediaan / Aset', '{dpp}', '= nilai PO (DPP)'), ('PPN Masukan 1050-40-6', T('{dpp}'), '= PPN PO')])

# ---- E2 DP 100%
r = case(ws, r, 'E2', 'DP 100% (CONTOH E-COMMERCE)', 'Contoh: pembelian marketplace lewat supplier E-COMMERCE (non-PKP, PPN 0) DPP 2.500.000 termasuk ongkir, TOP DP 100% (otomatis dari RFQ e-commerce). Dibayar dulu, lalu barang diterima. Incoming memotong Uang Muka habis, Unbill 0, tidak perlu Receive Invoice Umum. Untuk supplier PKP dengan DP 100%, isi tarif PPN 11%.',
         [('dpp', 'Nilai PO (DPP)', 2500000), ('ppn', 'Tarif PPN (0 = non-PKP / e-commerce)', 0), ('pph', 'PPh 23 dipotong saat payment DP (0 = tidak)', 0)], [
    ('E2-PO1', 'Receive Invoice DP (100%)', 3, 'Staff Finance', 'Tagihan DP 100% dicatat sebelum barang diterima.\nContoh: 2.500.000 (tanpa PPN).',
     [(*UM, '{dpp}', None), (*PPN, T('{dpp}'), None), (*HUT, None, '{dpp}+' + T('{dpp}'))]),
    ('E2-PO2', 'Payment DP', 7, 'Staff Finance', 'DP dibayar penuh.\nContoh: transfer 2.500.000.',
     [(*HUT, '{dpp}+' + T('{dpp}'), None), (*PPH, None, 'ROUND({dpp}*{pph},0)'), (BANK, 'Bank', None, '{dpp}+' + T('{dpp}') + '-ROUND({dpp}*{pph},0)')]),
    ('E2-PO3', 'Incoming (Penuh, DP 100%)', 8, 'Purchasing', 'Barang diterima. Uang Muka langsung dipotong habis (pengecualian DP 100%), Unbill 0, selesai tanpa Receive Invoice Umum.\nContoh: 2.500.000.',
     [(DEB, DEBN, '{dpp}', None), (*UM, None, '{dpp}')]),
], [('Uang Muka 1050-30-1', '{dpp}-{dpp}', '0 (PO boleh di-Close / selesai)'), ('Hutang Usaha 2010-10-0', '0', '0'), ('Biaya / Persediaan / Aset', '{dpp}', '= nilai PO')])


# ---- E3 / E4: DP 20% + Progress, 2 Incoming
def case_dp(ws, r, code, judul, prop):
    D = 'ROUND({dpp}*{dp},0)'
    V1, V2 = 'ROUND({dpp}*{i1},0)', 'ROUND({dpp}*{i2},0)'
    P1 = f'MIN({D},ROUND({V1}*{{dp}},0))' if prop else f'MIN({D},{V1})'
    P2 = f'MIN({V2},{D}-{P1})'
    U1, U2 = f'({V1}-{P1})', f'({V2}-{P2})'
    pilih = 'Proporsional (% DP × nilai yang ditagih)' if prop else 'Full (seluruh DP dipotong di tagihan pertama)'
    contoh1 = ('Contoh: potong DP 20% × 5.000.000 = 1.000.000; DPP 4.000.000 + PPN 440.000 = 4.440.000.' if prop
               else 'Contoh: potong DP penuh 2.000.000; DPP 3.000.000 + PPN 330.000 = 3.330.000.')
    contoh2 = ('Contoh: sisa DP 1.000.000 dipotong habis; DPP 4.000.000 + PPN 440.000 = 4.440.000.' if prop
               else 'Contoh: DP sudah habis, potong 0; DPP 5.000.000 + PPN 550.000 = 5.550.000.')
    pay1 = 'Contoh: 4.440.000, PPh 80.000, transfer 4.360.000.' if prop else 'Contoh: 3.330.000, PPh 60.000, transfer 3.270.000.'
    pay2 = 'Contoh: 4.440.000, PPh 80.000, transfer 4.360.000.' if prop else 'Contoh: 5.550.000, PPh 100.000, transfer 5.450.000.'
    return case(ws, r, code, judul, f'Contoh: PO jasa subcont (PR Dept) DPP 10.000.000, PPN 11%, TOP DP 20% · Progress 30% · Progress 50%. DP ditagih & dibayar dulu, lalu jasa diterima dalam 2 Incoming (50% + 50%), masing-masing 1 Receive Invoice Umum. Potong DP di RI ke-1: {pilih}. RI ke-2 = tagihan terakhir, sisa DP otomatis dipotong habis (Full).',
                [('dpp', 'Nilai PO (DPP)', 10000000), ('dp', 'Termin DP (%)', 0.2), ('i1', 'Incoming ke-1 (% dari PO)', 0.5), ('i2', 'Incoming ke-2 (% dari PO)', 0.5),
                 ('ppn', 'Tarif PPN', 0.11), ('pphdp', 'PPh 23 dipotong di payment DP (0 = tidak)', 0.0), ('pph', 'PPh 23 dipotong di payment pelunasan', 0.02)], [
        (f'{code}-PO1', 'Receive Invoice DP', 3, 'Staff Finance', 'Tagihan DP diterima, sebelum jasa diterima.\nContoh: DP 20% = 2.000.000 + PPN 220.000.',
         [(*UM, D, None), (*PPN, T(D), None), (*HUT, None, f'{D}+{T(D)}')]),
        (f'{code}-PO2', 'Payment DP', 7, 'Staff Finance', 'DP dibayar. PPh hanya kalau dicentang Finance.\nContoh: transfer 2.220.000.',
         [(*HUT, f'{D}+{T(D)}', None), (*PPH, None, f'ROUND({D}*{{pphdp}},0)'), (BANK, 'Bank', None, f'{D}+{T(D)}-ROUND({D}*{{pphdp}},0)')]),
        (f'{code}-PO3a', 'Incoming ke-1 (Partial 50%)', 8, 'Purchasing', 'Jurnal sebesar yang diterima. DP TIDAK dipotong di Incoming.\nContoh: 5.000.000.',
         [(DEB, DEBN, V1, None), (*UB, None, V1)]),
        (f'{code}-PO4a', 'Receive Invoice Umum ke-1', 9, 'Staff Finance', f'Unbill Incoming ke-1 ditutup, DP dipotong {"Proporsional" if prop else "Full"}, PPN dari DPP tagihan.\n{contoh1}',
         [(*UB, V1, None), (*PPN, T(U1), None), (*UM, None, P1), (*HUT, None, f'{U1}+{T(U1)}')]),
        (f'{code}-PO5a', 'Payment RI ke-1', 13, 'Staff Finance', f'PPh 23 = 2% × DPP tagihan kalau dicentang.\n{pay1}',
         [(*HUT, f'{U1}+{T(U1)}', None), (*PPH, None, f'ROUND({U1}*{{pph}},0)'), (BANK, 'Bank', None, f'{U1}+{T(U1)}-ROUND({U1}*{{pph}},0)')]),
        (f'{code}-PO3b', 'Incoming ke-2 (Penuh, sisa 50%)', 8, 'Purchasing', 'Sisa jasa diterima.\nContoh: 5.000.000.',
         [(DEB, DEBN, V2, None), (*UB, None, V2)]),
        (f'{code}-PO4b', 'Receive Invoice Umum ke-2 (tagihan terakhir)', 9, 'Staff Finance', f'Tagihan terakhir: sisa DP otomatis Full.\n{contoh2}',
         [(*UB, V2, None), (*PPN, T(U2), None), (*UM, None, P2), (*HUT, None, f'{U2}+{T(U2)}')]),
        (f'{code}-PO5b', 'Payment RI ke-2', 13, 'Staff Finance', pay2,
         [(*HUT, f'{U2}+{T(U2)}', None), (*PPH, None, f'ROUND({U2}*{{pph}},0)'), (BANK, 'Bank', None, f'{U2}+{T(U2)}-ROUND({U2}*{{pph}},0)')]),
    ], [('Uang Muka 1050-30-1', f'{D}-{P1}-{P2}', '0'), ('Hutang Belum Ditagih 2010-10-2', f'{V1}+{V2}-{V1}-{V2}', '0'),
        ('Biaya / Persediaan / Aset', f'{V1}+{V2}', '= nilai PO (DPP)'), ('PPN Masukan 1050-40-6', f'{T(D)}+{T(U1)}+{T(U2)}', '≈ PPN PO (selisih pembulatan maks. beberapa rupiah)')])


r = case_dp(ws, r, 'E3', 'DP 20% + PROGRESS, 2 INCOMING, POTONG DP PROPORSIONAL', True)
r = case_dp(ws, r, 'E4', 'DP 20% + PROGRESS, 2 INCOMING, POTONG DP FULL', False)

# ---- E5 DP bertahap
D1, D2 = 'ROUND({dpp}*{dp1},0)', 'ROUND({dpp}*{dp2},0)'
U = '({dpp}-' + D1 + '-' + D2 + ')'
r = case(ws, r, 'E5', 'DP BERTAHAP: DP 10% + DP 20% + PROGRESS 70%', 'Contoh: PO jasa konsultan subcont pendampingan ISO 9001 DPP 20.000.000 (seperti PO-011 di mockup), PPN 11%. Setiap termin DP ditagih penuh (tanpa Partial) dan dibayar. Incoming baru bisa setelah SEMUA termin DP di-Receive Invoice. Diterima penuh 1 Incoming; RI Umum = tagihan terakhir, seluruh DP (30%) dipotong.',
         [('dpp', 'Nilai PO (DPP)', 20000000), ('dp1', 'Termin DP ke-1 (%)', 0.1), ('dp2', 'Termin DP ke-2 (%)', 0.2), ('ppn', 'Tarif PPN', 0.11), ('pph', 'PPh 23 dipotong di payment pelunasan', 0.02)], [
    ('E5-PO1a', 'Receive Invoice DP ke-1 (10%)', 3, 'Staff Finance', 'Contoh: 2.000.000 + PPN 220.000.', [(*UM, D1, None), (*PPN, T(D1), None), (*HUT, None, f'{D1}+{T(D1)}')]),
    ('E5-PO2a', 'Payment DP ke-1', 7, 'Staff Finance', 'Contoh: transfer 2.220.000.', [(*HUT, f'{D1}+{T(D1)}', None), (BANK, 'Bank', None, f'{D1}+{T(D1)}')]),
    ('E5-PO1b', 'Receive Invoice DP ke-2 (20%)', 3, 'Staff Finance', 'Contoh: 4.000.000 + PPN 440.000.', [(*UM, D2, None), (*PPN, T(D2), None), (*HUT, None, f'{D2}+{T(D2)}')]),
    ('E5-PO2b', 'Payment DP ke-2', 7, 'Staff Finance', 'Contoh: transfer 4.440.000.', [(*HUT, f'{D2}+{T(D2)}', None), (BANK, 'Bank', None, f'{D2}+{T(D2)}')]),
    ('E5-PO3', 'Incoming (Penuh)', 8, 'Purchasing', 'Boleh setelah kedua termin DP di-Receive Invoice (DP belum dibayar hanya peringatan).\nContoh: 20.000.000.', [(DEB, DEBN, '{dpp}', None), (*UB, None, '{dpp}')]),
    ('E5-PO4', 'Receive Invoice Umum (tagihan terakhir)', 9, 'Staff Finance', 'Seluruh DP 6.000.000 dipotong (Full otomatis).\nContoh: DPP 14.000.000 + PPN 1.540.000 = 15.540.000.',
     [(*UB, '{dpp}', None), (*PPN, T(U), None), (*UM, None, f'{D1}+{D2}'), (*HUT, None, f'{U}+{T(U)}')]),
    ('E5-PO5', 'Payment pelunasan', 13, 'Staff Finance', 'Contoh: 15.540.000, PPh 280.000, transfer 15.260.000.',
     [(*HUT, f'{U}+{T(U)}', None), (*PPH, None, f'ROUND({U}*{{pph}},0)'), (BANK, 'Bank', None, f'{U}+{T(U)}-ROUND({U}*{{pph}},0)')]),
], [('Uang Muka 1050-30-1', f'{D1}+{D2}-({D1}+{D2})', '0'), ('Hutang Belum Ditagih 2010-10-2', '{dpp}-{dpp}', '0'),
    ('Biaya / Persediaan / Aset', '{dpp}', '= nilai PO'), ('PPN Masukan 1050-40-6', f'{T(D1)}+{T(D2)}+{T(U)}', '= PPN PO')])

note(ws, r, 'Sistem sekarang: jurnal Incoming selalu sebesar nilai PO penuh setiap kali Incoming, dan Receive Invoice by Incoming belum membuat jurnal. PO3 dan PO4 di atas adalah perbaikannya (PO-R-06, PO-R-07, potong DP di Receive Invoice PO-R-46). Close PO ditolak selama kontrol Uang Muka belum 0 (PO-R-79).')

# ---------------- Pertanyaan terbuka ----------------
ws = wb.create_sheet('Pertanyaan Terbuka')
setup(ws)
section(ws, 1, 'PERTANYAAN TERBUKA')
table(ws, 2, [('A', 'B'), ('C', 'F'), ('G', 'G'), ('H', 'I')], ['Topik', 'Pertanyaan', 'Status', 'Jawaban'], [(*q[:3], q[3] if len(q) > 3 else ISI) for q in [
    ('PIC', 'Siapa yang melakukan Create PO, Approval PO, Receive Invoice DP / Umum, dan Close PO? (Incoming = Purchasing, PPh dipilih Finance sudah dijawab.)', 'Terjawab', 'Create PO & Close PO: Purchasing. Approval PO: Dept Head Finance. Receive Invoice DP / Umum: Staff Finance (03-Dec-2026).'),
    ('COA debit Incoming', 'COA Biaya untuk PO dari PR Dept dan COA Aset untuk PO dari PR Asset. Sistem sekarang selalu 1070-10-8.', 'Terjawab', 'Disetting manual nanti (24-Dec-2026, PO-R-80).'),
    ('PPh di DP', 'Apakah PPh 23 dipotong saat pembayaran DP, atau seluruhnya saat pelunasan?', 'Terjawab', 'Dinamis: dicentang / tidak oleh Finance di Request Payment untuk setiap pembayaran (DP, progress, pelunasan), 2% × DPP pembayaran itu (07-Dec-2026, PO-R-32).'),
    ('PPN supplier non-PKP', 'Bagaimana PPN kalau supplier jasa subcont non-PKP?', 'Terjawab', 'Ikut status PKP supplier: PKP → PPN 11% di Receive Invoice + Nomor Faktur Pajak wajib; non-PKP → tanpa PPN dan tanpa faktur (07-Dec-2026, PO-R-33).'),
    ('COA dan PPN ongkos kirim', 'Mockup: ongkos kirim memakai akun debit yang sama dengan item (Biaya / Persediaan / Aset) dan PPN Masukan 1050-40-6 (PPN ikut status PKP supplier). Perlu COA ongkos kirim tersendiri?', 'Terjawab', 'Ikut akun debit item dan PPN Masukan 1050-40-6, tanpa COA tersendiri (24-Dec-2026, PO-R-81).'),
    ('Gabung PR beda jenis', 'Boleh menggabung PR beda jenis (Stok / Dept / Asset) dalam 1 PO? Mockup sementara menolak.', 'Terjawab', 'Tidak boleh: 1 PO = 1 jenis PR (07-Dec-2026, PO-R-31).'),
    ('Admin bank', 'Biaya admin transfer ke supplier mengikuti Prosedur Pembayaran (ditanggung penerima / jurnal aktual)?', 'Terjawab', 'Ya, ikut Prosedur Pembayaran (Jurnal Pembayaran V1–V3); jurnal PO tanpa baris admin (07-Dec-2026, PO-R-31).'),
    ('Close PO dengan sisa DP', 'Bagaimana kalau PO yang DP-nya sudah ditagih / dibayar di-Close sebelum semua barang / jasa diterima (masih ada sisa Uang Muka)?', 'Terjawab', 'Close PO ditolak selama masih ada sisa Uang Muka 1050-30-1; selesaikan Incoming + Receive Invoice Umum dulu (24-Dec-2026, PO-R-79).'),
]])
wb.save(OUT)
print('saved', OUT)
