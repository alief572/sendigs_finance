# Membuat specs/docs/po/alur-proses-po.xlsx: alur Jalur PO to-be per proses untuk dikonfirmasi user.
# Sumber: specs/docs/po/README.md (keputusan PO-R-06..20) dan mockup index.html / request-payment.html.
# Jalankan: py specs/docs/po/build_alur_xlsx.py
import os
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side
from openpyxl.worksheet.datavalidation import DataValidation
from openpyxl.formatting.rule import FormulaRule

OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'alur-proses-po.xlsx')
F = 'Arial'
NAVY, BLUE, GREY, YEL = '1F3864', '2E75B6', 'F2F2F2', 'FFF2CC'
thin = Side(style='thin', color='BFBFBF')
BD = Border(left=thin, right=thin, top=thin, bottom=thin)
ISI = '(diisi user)'


def fill(c):
    return PatternFill('solid', fgColor=c)


def sheet(wb, title, judul, cols, rows, first=False, konfirmasi=False):
    ws = wb.active if first else wb.create_sheet(title)
    ws.title = title
    if konfirmasi:
        cols = cols + [('Konfirmasi', 13), ('Catatan / Revisi', 38)]
    n = len(cols)
    last = chr(64 + n)
    ws.merge_cells(f'A1:{last}1')
    c = ws['A1']; c.value = judul
    c.font = Font(name=F, size=13, bold=True, color='FFFFFF'); c.fill = fill(NAVY)
    c.alignment = Alignment(horizontal='left', vertical='center', indent=1)
    ws.row_dimensions[1].height = 28
    for i, (t, w) in enumerate(cols):
        col = chr(65 + i)
        ws.column_dimensions[col].width = w
        h = ws[f'{col}2']; h.value = t
        h.font = Font(name=F, size=10, bold=True, color='FFFFFF'); h.fill = fill(BLUE); h.border = BD
        h.alignment = Alignment(horizontal='center', vertical='center', wrap_text=True)
    ws.row_dimensions[2].height = 30
    for r, row in enumerate(rows, 3):
        vals = list(row) + ([None, None] if konfirmasi else [])
        group = isinstance(row, tuple) and len(row) == 1
        if group:  # baris judul kelompok
            ws.merge_cells(f'A{r}:{last}{r}')
            g = ws[f'A{r}']; g.value = row[0]
            g.font = Font(name=F, size=10, bold=True, color=NAVY); g.fill = fill('DDEBF7')
            g.alignment = Alignment(vertical='center', indent=1)
            ws.row_dimensions[r].height = 20
            continue
        mx = 1
        for i, v in enumerate(vals):
            col = chr(65 + i)
            cell = ws[f'{col}{r}']; cell.value = v
            yellow = v == ISI or (isinstance(v, str) and ISI in v)
            cell.font = Font(name=F, size=10, bold=(i == 1))
            cell.fill = fill(YEL) if yellow or (konfirmasi and i >= len(row)) else fill(GREY if i < len(row) else 'FFFFFF')
            cell.border = BD
            cell.alignment = Alignment(vertical='top', wrap_text=True, horizontal='center' if cols[i][1] <= 8 else 'left')
            if v:
                w = cols[i][1]
                mx = max(mx, sum(max(1, -(-len(p) // max(int(w * 1.1), 1))) for p in str(v).split('\n')))
        ws.row_dimensions[r].height = 13.5 * mx + 6
    end = len(rows) + 2
    if konfirmasi:
        kc = chr(65 + n - 2)
        dv = DataValidation(type='list', formula1='"Sesuai,Revisi,Tanya"', allow_blank=True)
        ws.add_data_validation(dv); dv.add(f'{kc}3:{kc}{end}')
        for v, col in (('Sesuai', 'C6EFCE'), ('Revisi', 'FFC7CE'), ('Tanya', 'FFEB9C')):
            ws.conditional_formatting.add(f'{kc}3:{kc}{end}', FormulaRule(formula=[f'${kc}3="{v}"'], fill=fill(col)))
    ws.freeze_panes = 'C3'
    ws.sheet_view.zoomScale = 90
    ws.page_setup.orientation = 'landscape'; ws.page_setup.fitToWidth = 1; ws.page_setup.fitToHeight = 0
    ws.sheet_properties.pageSetUpPr.fitToPage = True
    ws.print_title_rows = '2:2'
    return ws


wb = Workbook()

# ---------------------------------------------------------------- 1. Alur per proses
alur_cols = [('No', 5), ('Proses', 20), ('Menu', 22), ('Dilakukan oleh', 14), ('Langkah', 46),
             ('Aturan / validasi', 50), ('Dokumen / nomor', 22), ('Jurnal', 44), ('Status PO sesudahnya', 26)]
alur = [
    ('A0. Metode Pembelian dan RFQ sebelum PO (RFQ hanya untuk metode PO; wajib, kecuali penunjukan langsung). Rincian: specs/docs/rfq',),
    ('R0', 'Pilih metode pembelian', 'Purchase → Metode Pembelian → Add', 'Purchasing', 'Seperti sistem: pilih Metode Pembelian (PO / NON PO / Cash / Direct Payment) + Category → centang PR yang belum punya metode → Create.', '• Hanya PR metode PO yang muncul di Buat RFQ dan Create PO.\n• NON PO (Kasbon) / Cash (Direct Payment) tidak lewat RFQ dan PO.\n• Metode tidak bisa diubah setelah disimpan (sama dengan sistem).', '-', '-', 'PR · metode PO'),
    ('M', 'Master Supplier', 'Master Data → Master Supplier', 'Purchasing', 'Tambah / Edit supplier: nama, jenis (Vendor / E-commerce), PKP + NPWP, email 1–3, alamat, telepon, contact person, rekening (bisa lebih dari 1, 1 utama), status aktif.', '• Dikelola Purchasing, tanpa pengecekan Finance (PO-R-78).\n• Nama unik; NPWP wajib bila PKP; email 1 wajib untuk vendor; baris rekening wajib lengkap (bank + nomor).\n• E-commerce cukup 1 supplier (E-COMMERCE).\n• Hanya supplier aktif yang muncul di RFQ dan Create PO.', 'Kode SUP-NNN (otomatis)', '-', 'Aktif / Nonaktif'),
    ('R1', 'Buat RFQ', 'Purchase → RFQ → Buat RFQ', 'Purchasing', 'Pop-up pilih item PR (hanya PR metode PO; beberapa PR satu jenis) → Pilih supplier sekali untuk semua item (urut penilaian) → keterangan → Buat RFQ (1 RFQ) → tab Penawaran: spesifikasi diminta per item → gear: Print / Email RFQ.', '• Supplier wajib dipilih (minimal 1); sisa item PR bisa dibuatkan RFQ lain.\n• PR yang sedang RFQ tidak bisa dibuat PO langsung.\n• E-commerce tanpa Print / Email RFQ.', 'RFQ-YYMM-NNN, sub -001 per supplier', '-', 'RFQ · Menunggu Penawaran'),
    ('R2', 'Catat harga dari supplier & tutup penawaran', 'RFQ → tab Penawaran → gear supplier', 'Purchasing', 'Catat harga dari supplier (disalin Purchasing dari surat penawaran; harga, spesifikasi ditawarkan, TOP terstruktur, lead time, berlaku s.d., upload file) atau Input harga marketplace (harga, ongkir, link, screenshot; tanpa platform / toko) atau Tidak menawar → Tutup penawaran.', '• Harga wajib; TOP total 100%; lead time / berlaku / file opsional.\n• E-commerce: link + screenshot wajib, TOP DP 100%.\n• Tutup penawaran hanya bila semua supplier berstatus dan ≥ 1 penawaran; setelah ditutup terkunci (buka kembali sebelum approval).', '-', '-', 'RFQ · Perbandingan'),
    ('R3', 'Perbandingan & pemilihan', 'Purchase → Perbandingan Penawaran', 'Purchasing', 'Bandingkan (harga, spesifikasi, ongkir, PPN, total, TOP, lead time, masa berlaku) → pilih pemenang per item (boleh beda supplier) → Alasan pemilihan → PIC RFQ dan tabel perbandingan → Ajukan Approval Pemilihan.', '• Pemenang per item (cross supplier); 1 supplier pemenang = 1 PO.\n• Semua item wajib punya pemenang.\n• Alasan dan PIC RFQ dan tabel perbandingan wajib.\n• Termurah, minta DP, dan lewat masa berlaku ditandai.', '-', '-', 'RFQ · Menunggu Approval'),
    ('R4', 'Approval pemilihan supplier', 'Purchase → Approval Pemilihan Supplier', 'Management / Direktur', 'Lihat tabel perbandingan dan usulan pemenang per item → Approve / Pilih supplier lain per item (alasan) / Reject (alasan).', '• Pilih supplier lain per item hanya dari penawaran yang masuk; alasan wajib; usulan Purchasing tetap tercatat dan tampil di RFQ, Approval PO.\n• Reject kembali ke Purchasing, bisa diperbaiki dan diajukan lagi.\n• Disetujui: Create PO per supplier pemenang di menu Perbandingan Penawaran.', '-', '-', 'RFQ · Disetujui → PO Dibuat'),
    ('A. PO dibuat dan disetujui',),
    (1, 'Pilih PR', 'Purchase → Purchase Order → Create PO', 'Purchasing',
     'Dari RFQ yang disetujui: Create PO di RFQ, atau centang PR ber-RFQ disetujui di Create PO (supplier, harga, spesifikasi, TOP, ongkir terisi). Penunjukan langsung: Create PO → centang PR yang tidak sedang RFQ → Proses PO → isi alasan penunjukan langsung.',
     '• PR yang sedang RFQ terkunci (tag nomor RFQ).\n• Tanpa RFQ wajib alasan penunjukan langsung (tampil di Approval PO / View PO).\n• Minimal 1 PR dicentang.\n• Status PR di daftar = riwayat (Outstanding: belum ada PO; Partial: sebagian sudah di-PO).\n• PR beda jenis (Stok / Departemen / Asset) dalam 1 PO: sementara ditolak ' + ISI + '.',
     'No PR: PR+yymm+5 (Stok), PRN+yymm+4 (Departemen), PRA+yy+4 (Asset)', '-', '-'),
    (2, 'Create PO', 'Purchase → Purchase Order → Create PO', 'Purchasing',
     '1. Pilih Supplier dari Master Supplier (hanya aktif; rekening dari master, tidak diedit di PO).\n2. Pilih Pengambilan PR: Penuh / Partial.\n3. Centang item, isi PO Qty (Partial). Unit Price otomatis terisi dari harga PR, ubah kalau harga hasil negosiasi berbeda.\n4. Isi TOP: Group TOP DP atau Progress, Progress %, Value (atau isi cepat DP 100% / Progress 100%).\n5. Ongkos kirim (opsional, jadi item Ongkos kirim di PO).\n6. Upload Lampiran PO (opsional, boleh lebih dari 1: png / jpg / pdf).\n7. Simpan PO.',
     '• Unit Price ditarik dari harga PR dan boleh diedit; selisih dari harga PR ditampilkan (PO-R-24).\n• Pengambilan PR wajib dipilih. Penuh = semua sisa PR, PO Qty terkunci. Partial = sebagian (1 PR bisa jadi beberapa PO), PO Qty ≤ sisa PR, tidak boleh mengambil semua sisa.\n• PPN 11%.\n• Group TOP hanya DP dan Progress (Retensi dihapus).\n• DP = dibayar SEBELUM Incoming; Progress = dibayar SETELAH Incoming. Full sebelum Incoming = DP 100%, full setelah Incoming = Progress 100%.\n• Total TOP harus 100%.\n• DP bertahap dibuat sebagai beberapa termin DP (contoh DP 10% + DP 20% + Progress 70%).',
     'PO-NNN/MP/MM/YYYY', '-', 'Approval PO · Menunggu Approval'),
    (3, 'Approval PO', 'Purchase → Approval PO', 'Dept Head Finance',
     'Buka PO → Approve, atau Reject dengan alasan.',
     '• Reject wajib isi alasan.\n• PO yang di-reject bisa direvisi (kolom Revisi bertambah).\n• Setelah Approved: gear → Print PO (template PO, simpan PDF) dan Kirim Email PO ke supplier (email master supplier, lampiran PDF, riwayat kirim). Belum di-approve: menu tidak muncul (PO-R-45).',
     '-', '-', 'Approve: lanjut ke Receive Invoice DP (kalau ada DP) atau Incoming (tanpa DP).\nReject: Approval PO · Ditolak + alasan'),
    ('B. Kalau TOP punya DP: tagihan DP dibayar dulu sebelum barang / jasa diterima',),
    (4, 'Receive Invoice DP', 'Purchase → Receive Invoice → Receive Invoice DP', 'Staff Finance',
     'Tab Invoice DP → sub-tab Belum ditagih → baris termin DP PO → Terima Invoice → isi Nomor Invoice, tanggal, Nomor / Tanggal Faktur Pajak, upload invoice → Simpan Invoice.',
     '• Sub-tab Belum ditagih (termin menunggu invoice) / Sudah ditagih (invoice DP + status bayar, filter Status) (PO-R-38).\n• 1 baris = 1 termin DP, ditagih penuh sesuai % termin. Tidak ada Partial.\n• Label "DP ke-n dari m" kalau DP bertahap.\n• Nomor Invoice wajib.\n• Nilai: DPP = DPP PO × % termin, PPN 11% dari DPP.\n• Otomatis masuk Request Payment kategori PO dengan keterangan "Pembayaran DP : PO-… (supplier)".',
     'RI-YYYY-MM-NNNNNN', 'Dr Uang Muka 1050-30-1 (DPP DP)\nDr PPN Masukan 1050-40-6 (PPN)\n   Cr Hutang Usaha 2010-10-0 (DPP + PPN)',
     'Payment DP · Menunggu Payment DP'),
    (5, 'Request Payment DP', 'Pengeluaran Non Pembelian → Request Payment', 'Staff Finance',
     'Filter Kategori PO → centang RI- → Atur Pembayaran & Ajukan → cek rekening tujuan → Ajukan untuk Approval.',
     '• PPN dari Receive Invoice otomatis tercentang dan terkunci (nilai = PPN Receive Invoice).\n• PPh 23 / PPh 21 dipilih Finance (centang), memotong nilai dibayarkan.',
     'PGJ-… (pengajuan)', '-', 'Payment DP · Menunggu Payment DP'),
    (6, 'Approval Request Payment', 'Pengeluaran Non Pembelian → Approval Request Payment', 'Dept Head Finance',
     'Buka PGJ → Simpan Keputusan.', 'Sesuai alur Request Payment yang baru.', '-', '-', 'Payment DP · Menunggu Payment DP'),
    (7, 'Payment DP', 'Pengeluaran Non Pembelian → Payment List', 'Staff Finance (transfer: Direktur)',
     'Payment → Jenis Pembayaran Non PR → centang transfer PGJ → Proses → pilih Bank → upload bukti bayar → Submit.',
     '• Tidak ada baris PPN lagi di jurnal Payment (PPN sudah diakui saat Receive Invoice).\n• Receive Invoice DP berubah Lunas + No. Payment.',
     'BK-YYMM-NNNN', 'Dr Hutang Usaha 2010-10-0 (DPP + PPN)\n   Cr Hutang PPh (kalau dicentang)\n   Cr Bank (sisanya)',
     'Incoming barang / jasa · Menunggu Incoming (Incoming sudah boleh sejak semua DP di-Receive Invoice, lihat langkah 8)'),
    ('C. Barang / jasa diterima',),
    (8, 'Incoming', 'Warehouse → Incoming → + Incoming', 'Purchasing',
     'Incoming baru (form terpisah dari Daftar Incoming) → pilih supplier → centang satu atau beberapa PO (supplier sama) → isi PIC, dokumen penerimaan (BAST / surat jalan) sekali → semua PO tampil sekaligus: per PO pilih Jenis Penerimaan (Penuh / Partial), isi yang diterima, cek subtotal dan preview jurnal PO itu → cek Total Incoming → Simpan Incoming (1 nomor TRS, 1 jurnal per PO).',
     '• DP TIDAK dipotong di Incoming (dipotong di Receive Invoice), kecuali PO DP 100% yang dipotong habis di sini (PO-R-46).\n• Beberapa PO dalam 1 Incoming hanya untuk PO TANPA DP. PO yang ada DP = 1 Incoming 1 PO (checkbox PO lain terkunci, PO-R-42).\n• Jurnal 1 per PO: di Jurnal All Incoming berisi n PO = n transaksi (No. Transaksi sama, No. Referensi = PO), diposting per PO (PO-R-43).\n• PO dengan DP: Incoming baru bisa dibuat setelah SEMUA termin DP di-Receive Invoice (diblok kalau belum).\n• DP sudah di-Receive Invoice tapi belum dibayar: Incoming tetap boleh, muncul peringatan "DP belum dibayar" (PO-R-22). Uang Muka sudah tercatat saat Receive Invoice DP; hutang DP tetap terbuka sampai dibayar.\n• Jenis Penerimaan wajib: Penuh (semua sisa, terkunci) atau Partial ke-n (sebagian, 1 PO bisa beberapa Incoming).\n• Barang: Qty. Jasa: Qty (satuan PO), % atau Rp, saling mengisi (PO-R-30).\n• Tidak boleh melebihi outstanding.\n• Nilai jurnal = nilai yang DITERIMA (bukan nilai PO penuh seperti sistem sekarang).',
     'TRS-… (No Incoming)', 'Dr Persediaan 1070-10-8 (Stok) / Biaya ' + ISI + ' (Departemen) / Aset ' + ISI + ' (Asset) = nilai diterima\n   Cr Hutang Belum Ditagih / Unbill 2010-10-2 (= nilai diterima)\nPO DP 100%: Cr Uang Muka 1050-30-1 (sisa DP), Unbill 0',
     'Partial: Incoming barang / jasa · Incoming Partial\nPenuh: Receive Invoice Umum · Menunggu Receive Invoice'),
    ('D. Tagihan setelah barang / jasa diterima (Progress) dan pelunasan',),
    (9, 'Receive Invoice Umum', 'Purchase → Receive Invoice → Receive Invoice Umum (by Incoming)', 'Staff Finance',
     'Tab Invoice Umum → sub-tab Belum ditagih → baris Incoming (berisi daftar PO) → Terima Invoice → per PO pilih potong DP Proporsional / Full (tagihan terakhir otomatis Full) → isi Nomor Invoice, Faktur Pajak, upload → Simpan Invoice.',
     '• 1 Receive Invoice = tepat 1 Incoming: semua PO dalam Incoming ditagih sekaligus; tidak bisa sebagian PO dan tidak bisa gabung beberapa Incoming (PO-R-47). Supplier menagih sebagian PO → Incoming dipecah sejak awal.\n• Potong DP: Proporsional (default) = % DP di TOP × nilai ditagih; Full = seluruh sisa DP; tagihan terakhir PO otomatis Full (PO-R-46).\n• PPN 11% dari DPP tagihan (nilai − potong DP).\n• Incoming PO DP 100% (Unbill 0) tidak perlu Receive Invoice dan tanpa tombol Terima Invoice.\n• Jurnal dibuat per PO. Invoice tersimpan pindah ke sub-tab Sudah ditagih.\n• Otomatis masuk Request Payment: "Pembayaran PO : PO-… (supplier)".',
     'RI-YYYY-MM-NNNNNN', 'Dr Hutang Belum Ditagih 2010-10-2 (nilai Incoming)\nDr PPN Masukan 1050-40-6 (11% × (nilai − potong DP))\n   Cr Uang Muka 1050-30-1 (potong DP)\n   Cr Hutang Usaha 2010-10-0 (sisanya)',
     'Payment pelunasan · Menunggu Payment'),
    (10, 'Request Payment pelunasan', 'Pengeluaran Non Pembelian → Request Payment', 'Staff Finance',
     'Sama dengan langkah 5.', 'Sama dengan langkah 5 (PPN terkunci, PPh dipilih Finance).', 'PGJ-…', '-', 'Payment pelunasan · Menunggu Payment'),
    (11, 'Approval Request Payment', 'Pengeluaran Non Pembelian → Approval Request Payment', 'Dept Head Finance',
     'Sama dengan langkah 6.', '-', '-', '-', 'Payment pelunasan · Menunggu Payment'),
    (12, 'Payment pelunasan', 'Pengeluaran Non Pembelian → Payment List', 'Staff Finance (transfer: Direktur)',
     'Sama dengan langkah 7.', 'Kalau RI menggabung beberapa PO, jurnal Payment dibagi per PO.\n• Semua jurnal PO (Receive Invoice DP, Incoming, Receive Invoice Umum) masuk Jurnal All card PO; Payment PO di card Pembayaran; belum posting → + Post → Posting (PO-R-37).', 'BK-YYMM-NNNN',
     'Dr Hutang Usaha 2010-10-0\n   Cr Hutang PPh (kalau dicentang)\n   Cr Bank', 'Semua tahap selesai: Selesai · Lunas'),
    ('E. Penutupan',),
    (13, 'Close PO', 'Purchase → Purchase Order → gear → Close PO', 'Purchasing',
     'Klik gear pada PO → Close PO → isi alasan → Close It!',
     '• Alasan wajib.\n• Ditolak kalau PO masih punya sisa Uang Muka 1050-30-1 (DP belum terpotong habis, PO-R-79).\n• Menu Edit hanya muncul sebelum ada Incoming; Close PO hilang setelah PO di-close.', '-', '-', 'Closed'),
]
sheet(wb, 'Alur per Proses', 'Jalur PO (to-be) — alur per proses', alur_cols, alur, first=True, konfirmasi=True)

# ---------------------------------------------------------------- 1b. Jalur per jenis TOP
t_cols = [('No', 5), ('Jenis TOP', 26), ('Urutan proses', 95), ('Catatan', 50)]
T = [
    (1, 'DP 100%', 'Create PO → Approval PO → Receive Invoice DP → Request Payment → Approval RP → Payment DP → Incoming → selesai',
     'Tidak perlu Receive Invoice Umum karena seluruh nilai tertutup DP (Unbill 0).'),
    (2, 'Progress 100% (tanpa DP)', 'Create PO → Approval PO → Incoming → Receive Invoice Umum → Request Payment → Approval RP → Payment → selesai', ''),
    (3, 'Campuran, mis. DP 20% + Progress 80%', 'Create PO → Approval PO → Receive Invoice DP → Request Payment → Approval RP → Payment DP → Incoming → Receive Invoice Umum (sisa) → Request Payment → Approval RP → Payment pelunasan → selesai',
     'Sisa DP dipotong habis di Incoming pertama.'),
    (4, 'DP bertahap, mis. DP 10% + DP 20% + Progress 70%', 'Receive Invoice DP ke-1 dan ke-2 (+ Payment masing-masing) → Incoming → Receive Invoice Umum → Payment pelunasan',
     'Incoming menunggu semua termin DP di-Receive Invoice.'),
    ('Aturan urutan DP (PO-R-22): Incoming diblok sampai semua termin DP di-Receive Invoice. Payment DP sebaiknya sebelum Incoming, tetapi kalau DP belum dibayar Incoming tetap boleh dengan peringatan, karena barang bisa datang lebih dulu dan Uang Muka sudah tercatat saat Receive Invoice DP.',),
]
sheet(wb, 'Jalur per TOP', 'Urutan proses per jenis TOP', t_cols, T, konfirmasi=True)

# ---------------------------------------------------------------- 2. Status PO
st_cols = [('No', 5), ('Tahap (nama di Status)', 28), ('Badge', 30), ('Baris keterangan', 52), ('Kapan pindah ke tahap berikutnya', 50)]
st = [
    (1, 'Create PO', '-', 'PO dibuat dd Mon yyyy', 'Langsung setelah PO disimpan'),
    (2, 'Approval PO', 'Menunggu Approval / Ditolak (merah) + alasan', 'PO dibuat …', 'PO di-approve'),
    (3, 'Receive Invoice DP', 'Menunggu Receive Invoice DP', 'DP x% dari TOP, atau "DP n dari m termin sudah ditagih"', 'Semua termin DP sudah di-Receive Invoice'),
    (4, 'Payment DP', 'Menunggu Payment DP', 'No RI DP', 'Semua RI DP sudah dibayar'),
    (5, 'Incoming barang / jasa', 'Menunggu Incoming / Incoming Partial', 'Diterima x% · No Incoming', 'Nilai diterima = nilai PO (Complete)'),
    (6, 'Receive Invoice Umum', 'Menunggu Receive Invoice', 'n dari m Incoming sudah ditagih', 'Semua Incoming yang punya Unbill sudah di-Receive Invoice'),
    (7, 'Payment pelunasan', 'Menunggu Payment', 'n dari m dibayar · No RI', 'Semua RI pelunasan dibayar → Selesai · Lunas'),
    ('Catatan: PO tanpa DP hanya 5 titik (tahap 3 dan 4 tidak digambar). Titik hijau = selesai, cokelat = posisi sekarang, merah = ditolak, abu-abu = belum. PO yang di-close: badge Closed.',),
]
sheet(wb, 'Status PO', 'Status PO di daftar Purchase Order (PO-R-20, pola progress PR di sistem)', st_cols, st, konfirmasi=True)

# ---------------------------------------------------------------- 3. Contoh jurnal
j_cols = [('No', 5), ('Langkah', 30), ('Akun', 40), ('Debit', 16), ('Kredit', 16), ('Keterangan', 44)]
J = []
J.append(('Contoh 1 — angka foto PO 2.png (PO-014): jasa uji laboratorium 4 sampel × 25.000 = 100.000, PPN 11%, TOP DP 20% · Progress 80%',))
J += [
    (1, 'Receive Invoice DP', 'Uang Muka 1050-30-1', 20000, None, 'DP 20% × 100.000'),
    ('', '', 'PPN Masukan 1050-40-6', 2200, None, '11% × 20.000'),
    ('', '', 'Hutang Usaha 2010-10-0', None, 22200, ''),
    (2, 'Payment DP', 'Hutang Usaha 2010-10-0', 22200, None, ''),
    ('', '', 'Bank', None, 22200, ''),
    (3, 'Incoming Penuh (100%)', 'Biaya ' + ISI, 100000, None, 'Nilai diterima (jasa)'),
    ('', '', 'Hutang Belum Ditagih (Unbill) 2010-10-2', None, 100000, 'DP tidak dipotong di Incoming'),
    (4, 'Receive Invoice Umum (tagihan terakhir: potong DP Full)', 'Hutang Belum Ditagih (Unbill) 2010-10-2', 100000, None, ''),
    ('', '', 'PPN Masukan 1050-40-6', 8800, None, '11% × (100.000 − 20.000)'),
    ('', '', 'Uang Muka 1050-30-1', None, 20000, 'Sisa DP dipotong habis'),
    ('', '', 'Hutang Usaha 2010-10-0', None, 88800, ''),
    (5, 'Payment pelunasan', 'Hutang Usaha 2010-10-0', 88800, None, ''),
    ('', '', 'Hutang PPh', None, None, 'Hanya kalau dicentang Finance di Request Payment (foto: PPh 2% = 2.000)'),
    ('', '', 'Bank', None, None, '88.800 dikurangi PPh'),
    ('', 'Saldo akhir', 'Uang Muka 0 · Unbill 0 · Hutang 0 · Biaya 100.000', None, None, ''),
]
J.append(('Contoh 2 — PO jasa 10.000.000 + PPN 11% (Departemen), TOP DP 20% · Progress 30% · Progress 50%',))
J += [
    (1, 'Receive Invoice DP', 'Uang Muka 1050-30-1', 2000000, None, ''),
    ('', '', 'PPN Masukan 1050-40-6', 220000, None, ''),
    ('', '', 'Hutang Usaha 2010-10-0', None, 2220000, ''),
    (2, 'Payment DP', 'Hutang Usaha 2010-10-0', 2220000, None, ''),
    ('', '', 'Bank', None, 2220000, ''),
    (3, 'Incoming jasa 50% (Partial ke-1)', 'Biaya ' + ISI, 5000000, None, ''),
    ('', '', 'Hutang Belum Ditagih 2010-10-2', None, 5000000, 'DP tidak dipotong di Incoming'),
    (4, 'Receive Invoice Umum (Incoming ke-1, Proporsional)', 'Hutang Belum Ditagih 2010-10-2', 5000000, None, ''),
    ('', '', 'PPN Masukan 1050-40-6', 440000, None, '11% × (5.000.000 − 1.000.000)'),
    ('', '', 'Uang Muka 1050-30-1', None, 1000000, 'Proporsional 20% × 5.000.000 (Full = 2.000.000)'),
    ('', '', 'Hutang Usaha 2010-10-0', None, 4440000, ''),
    (5, 'Incoming jasa 50% (Penuh ke-2)', 'Biaya ' + ISI, 5000000, None, ''),
    ('', '', 'Hutang Belum Ditagih 2010-10-2', None, 5000000, ''),
    (6, 'Receive Invoice Umum (Incoming ke-2, tagihan terakhir)', 'Hutang Belum Ditagih 2010-10-2', 5000000, None, ''),
    ('', '', 'PPN Masukan 1050-40-6', 440000, None, '11% × (5.000.000 − 1.000.000)'),
    ('', '', 'Uang Muka 1050-30-1', None, 1000000, 'Sisa DP otomatis dipotong habis (Full)'),
    ('', '', 'Hutang Usaha 2010-10-0', None, 4440000, ''),
    ('', 'Saldo akhir', 'Biaya 10.000.000 · Uang Muka 0 · Unbill 0 · Hutang dibayar lewat Request Payment', None, None, ''),
]
J.append(('Contoh 3 — foto po.png: PO 10.000.000, DP 100%',))
J += [
    (1, 'Receive Invoice DP + Payment', 'Uang Muka / Bank (lewat Hutang)', 10000000, 10000000, 'PPN ikut ditagih saat Receive Invoice DP'),
    (2, 'Incoming Penuh', 'Biaya ' + ISI, 10000000, None, ''),
    ('', '', 'Uang Muka 1050-30-1', None, 10000000, 'Unbill 0 → tidak perlu Receive Invoice Umum'),
]
ws = sheet(wb, 'Contoh Jurnal', 'Contoh jurnal per langkah', j_cols, J, konfirmasi=True)
for row in ws.iter_rows(min_row=3, min_col=4, max_col=5):
    for c in row:
        c.number_format = '#,##0'; c.alignment = Alignment(horizontal='right', vertical='top')

# ---------------------------------------------------------------- 4. Perbedaan dengan sistem sekarang
d_cols = [('No', 5), ('Hal', 26), ('Sistem sekarang', 55), ('To-be', 60)]
D = [
    (1, 'Nilai jurnal Incoming', 'Selalu nilai PO penuh, setiap kali Incoming (termasuk parsial)', 'Sebesar nilai yang diterima'),
    (2, 'Potongan DP', 'Saat Incoming: semua termin DP termasuk PPN', 'Saat Receive Invoice Umum: Proporsional (default) / Full, tanpa PPN; tagihan terakhir otomatis Full. PO DP 100%: dipotong habis saat Incoming'),
    (3, 'Kredit Unbill 2010-10-2', 'Semua termin non-DP termasuk PPN', 'Sebesar nilai diterima, tanpa PPN (PPN diakui di Receive Invoice)'),
    (4, 'Debit Incoming', 'Selalu 1070-10-8', 'Stok 1070-10-8; Departemen = Biaya; Asset = Aset (COA ' + ISI + ')'),
    (5, 'Urutan DP', 'Incoming bisa sebelum invoice DP', 'Receive Invoice DP dulu (wajib), baru Incoming. Payment DP idealnya sebelum Incoming; kalau belum dibayar hanya peringatan, tidak diblok'),
    (6, 'Group TOP', 'DP / Progress / Retensi', 'DP dan Progress saja'),
    (7, 'Jenis Receive Invoice', 'DP / Progress / Retensi per termin; by Incoming di-comment', 'Receive Invoice DP + Receive Invoice Umum (by Incoming diaktifkan lagi)'),
    (8, 'Jurnal Receive Invoice Umum', 'Belum ada', 'Dr Unbill + Dr PPN / Cr Uang Muka (potong DP) / Cr Hutang, per PO. 1 Receive Invoice = tepat 1 Incoming'),
    (13, 'Print / email PO', 'Print muncul untuk semua status, template kop perusahaan lain; email belum ada', 'Print PO + Kirim Email hanya untuk PO Approved, template baru, riwayat email'),
    (9, 'Jasa', 'Item hanya Qty', 'Item Barang / Jasa; Incoming jasa % atau Rp'),
    (10, 'PPN di Request Payment / Payment', 'Payment bisa ada baris PPN', 'PPN terkunci dari Receive Invoice; Payment tanpa baris PPN'),
    (11, 'Partial', 'Tidak dipilih eksplisit', 'Pengambilan PR (Penuh / Partial) di Create PO; Jenis Penerimaan (Penuh / Partial ke-n) di Incoming'),
    (12, 'Status PO', 'Progress PO + PO terpisah', 'Satu kolom Status pola progress PR (titik, tahap, badge, keterangan)'),
]
sheet(wb, 'Beda dgn Sistem', 'Yang berubah dibanding sistem sekarang', d_cols, D, konfirmasi=True)

# ---------------------------------------------------------------- 5. Pertanyaan terbuka
q_cols = [('No', 5), ('Pertanyaan', 70), ('Kondisi mockup sekarang', 45), ('Jawaban', 45)]
Q = [
    (1, 'COA debit Incoming untuk PO Departemen (Biaya) dan Asset (Aset)?', 'Ditulis "(diisi user)"; sistem sekarang selalu 1070-10-8', 'Disetting manual nanti (24-Dec-2026, PO-R-80).'),
    (2, 'Boleh menggabung PR beda jenis (Stok / Departemen / Asset) dalam 1 PO?', 'Ditolak, karena jenis PR menentukan akun debit Incoming', 'Tidak boleh, 1 PO = 1 jenis PR (07-Dec-2026, PO-R-31).'),
    (4, 'Biaya admin transfer ke supplier saat Payment PO?', 'Mengikuti Prosedur Pembayaran', 'Ikut Prosedur Pembayaran / Jurnal Pembayaran V1–V3 (07-Dec-2026, PO-R-31).'),
    (5, 'PPh 23 atas pembayaran DP: dipotong saat bayar DP atau seluruhnya saat pelunasan?', 'PPh dipilih Finance per pembayaran di Request Payment', 'Dinamis, dicentang Finance di setiap pembayaran (07-Dec-2026, PO-R-32).'),
    (7, 'Close PO yang masih punya sisa Uang Muka (DP sudah ditagih / dibayar)?', 'Close PO ditolak dengan pesan sisa Uang Muka', 'Ditolak sampai DP terpotong habis (24-Dec-2026, PO-R-79).'),
    (6, 'PPN kalau supplier non-PKP?', 'PPN dipilih di Create PO, otomatis dari status supplier', 'Ikut status PKP supplier; PKP wajib faktur pajak, non-PKP tanpa PPN (07-Dec-2026, PO-R-33).'),
    (3, 'Siapa yang melakukan Create PO, Approval PO, Receive Invoice DP / Umum, Approval Request Payment, dan Close PO?', 'Terjawab 03-Dec-2026 (PO-R-28)', 'Create PO & Close PO: Purchasing. Approval PO: Dept Head Finance. Receive Invoice DP / Umum: Staff Finance. Request Payment & Payment: Staff Finance, Approval RP: Dept Head Finance, transfer: Direktur (Prosedur Non Operation).'),
]
ws = sheet(wb, 'Pertanyaan Terbuka', 'Pertanyaan terbuka', q_cols, Q)
for r in range(3, 3 + len(Q)):
    ws[f'D{r}'].fill = fill(YEL)

wb.save(OUT)
print('saved', OUT)
