// Generator studi-kasus-pph-kasbon-2jt.docx (konsep ER-R-11 / ER-R-12).
// Jalankan dari folder ini: node build_studi_kasus.js studi-kasus-pph-kasbon-2jt.docx (set DOCX_PATH ke folder paket npm docx bila belum terpasang)
const fs = require('fs');
const {
  Document, Packer, Paragraph, TextRun, Table, TableRow, TableCell, WidthType, ShadingType,
  AlignmentType, HeadingLevel, LevelFormat, BorderStyle, Footer, PageNumber
} = require(process.env.DOCX_PATH || 'docx');

const FONT = 'Arial';
const W = 9026; // lebar isi A4 dengan margin 1 inci (11906 - 2*1440)
const BLUE = 'DCE8F5', GREY = 'F2F2F2', GREEN = 'E8F5E9', YELLOW = 'FFF8E1', RED = 'FDECEA';

const run = (t, o = {}) => new TextRun({ text: t, font: FONT, size: o.size || 22, bold: o.b, italics: o.i, color: o.color });
// teks dengan **tebal** sederhana
const rich = (t, o = {}) => t.split(/(\*\*[^*]+\*\*)/).filter(Boolean).map(s => s.startsWith('**') ? run(s.slice(2, -2), { ...o, b: true }) : run(s, o));
const P = (t, o = {}) => new Paragraph({ children: rich(t, o), spacing: { after: o.after == null ? 120 : o.after }, alignment: o.align });
const H1 = t => new Paragraph({ heading: HeadingLevel.HEADING_1, children: [run(t, { size: 30, b: true, color: '1F3864' })] });
const H2 = t => new Paragraph({ heading: HeadingLevel.HEADING_2, children: [run(t, { size: 24, b: true, color: '2E5597' })] });
const B = (t, lvl = 0) => new Paragraph({ numbering: { reference: 'bul', level: lvl }, children: rich(t), spacing: { after: 60 } });
const N = (t, ref = 'num') => new Paragraph({ numbering: { reference: ref, level: 0 }, children: rich(t), spacing: { after: 60 } });

const border = { style: BorderStyle.SINGLE, size: 4, color: 'BFBFBF' };
const borders = { top: border, bottom: border, left: border, right: border };
function table(widths, rows, o = {}) {
  const total = widths.reduce((a, b) => a + b, 0);
  return new Table({
    width: { size: total, type: WidthType.DXA }, columnWidths: widths,
    rows: rows.map((r, ri) => new TableRow({
      tableHeader: ri === 0 && !o.noHead,
      children: r.map((c, ci) => {
        const head = ri === 0 && !o.noHead;
        const cell = typeof c === 'object' && c !== null && !Array.isArray(c) ? c : { t: c };
        const right = (o.right || []).includes(ci) && !head;
        const fill = head ? BLUE : cell.fill || (o.totalLast && ri === rows.length - 1 ? GREY : undefined);
        return new TableCell({
          width: { size: widths[ci], type: WidthType.DXA }, borders,
          shading: fill ? { type: ShadingType.CLEAR, color: 'auto', fill } : undefined,
          margins: { top: 60, bottom: 60, left: 100, right: 100 },
          children: String(cell.t).split('\n').map(line => new Paragraph({
            alignment: right ? AlignmentType.RIGHT : AlignmentType.LEFT,
            children: rich(line, { size: 20, b: head || cell.b || (o.totalLast && ri === rows.length - 1) })
          }))
        });
      })
    }))
  });
}
const gap = () => new Paragraph({ children: [run('')], spacing: { after: 60 } });
const note = (t, fill = YELLOW) => table([W], [[{ t, fill }]], { noHead: true });
// jurnal: [akun, debit, kredit]
const jurnal = (rows, tot) => table([5426, 1800, 1800], [['Akun', 'Debit', 'Kredit'], ...rows, ['Total', tot, tot]], { right: [1, 2], totalLast: true });

const c = [];
// ---------------- judul ----------------
c.push(new Paragraph({ heading: HeadingLevel.TITLE, children: [run('Studi Kasus PPh & PPN di Expense Report', { size: 40, b: true, color: '1F3864' })] }));
c.push(P('Kasbon Rp 2.000.000 untuk jasa subcont, dengan PPh 23 dan PPN. Konsep terbaru: ER-R-11 (PPh) dan ER-R-12 (alur approval dan pengembalian mengikuti sistem).', { i: true }));
c.push(P('Menu: Pengeluaran Non Pembelian → Expense. Acuan: mockup specs/docs/expense-report-pajak/index.html. Diperbarui 18 Desember 2026; menggantikan versi sebelumnya (konsep "PPh disetor karyawan" dan pilihan "dipotong / ditanggung" sudah tidak berlaku).', { size: 20, color: '595959' }));

// ---------------- 1. ringkasan ----------------
c.push(H1('1. Konsep singkat'));
c.push(B('**Realisasi** diisi sebesar uang yang **dibayar ke vendor**, sebelum PPN. Kalau vendor dipotong PPh, realisasi sudah net (misal 1.960.000, bukan 2.000.000).'));
c.push(B('Item yang dipotong PPh dicentang **Kena PPh**. Sistem menambahkan PPh ke biaya item itu, jadi **biaya (DPP) = realisasi + PPh**.'));
c.push(B('**PPh** dicatat **Cr Hutang PPh** (2104-01-02 PPh 21 / 2104-01-03 PPh 23) dan **dibayar perusahaan secara manual**. Karyawan tidak menyetor PPh sendiri.'));
c.push(B('**PPN** diisi terpisah dan dicatat **Dr 1106-01-06 PPN DN Disetor**, tidak ditambahkan ke biaya.'));
c.push(B('Sisa uang kasbon yang terjadi karena PPh **tetap disebut lebih kasbon** dan dikembalikan karyawan ke rekening perusahaan. Bedanya hanya di jurnal: bagian itu masuk ke Hutang PPh, bukan ke 1103-01-15.'));
c.push(B('Approval di menu **Approval** (Expense Approval By Finance → By Management). Pengembalian diverifikasi di **Approval → Verifikasi Pengembalian Kasbon**.'));

// ---------------- 2. istilah ----------------
c.push(H1('2. Istilah dan rumus'));
c.push(table([2600, 6426], [
  ['Istilah', 'Arti / rumus'],
  ['Realisasi', 'Uang yang dibayar ke vendor per item (Qty × Harga), sebelum PPN, sudah dipotong PPh.'],
  ['Kena PPh', 'Centang per item. PPh ditambahkan ke biaya item yang dicentang (dibagi proporsional bila lebih dari 1 item). Kasbon berisi 1 item otomatis tercentang.'],
  ['Biaya / DPP', 'Realisasi + PPh. Angka ini yang dicatat sebagai biaya dan yang dipakai di bukti potong PPh.'],
  ['PPN', 'Pajak Pertambahan Nilai sesuai faktur pajak, biasanya 11% × DPP. Dicatat Dr 1106-01-06.'],
  ['PPh 23', 'Pajak atas jasa, 2% × DPP. Dicatat Cr Hutang PPh 23 (2104-01-03).'],
  ['Dibayar ke vendor', 'Realisasi + PPN (sama dengan DPP + PPN − PPh).'],
  ['Lebih kasbon', 'Kasbon − Dibayar ke vendor, bila hasilnya positif. Dikembalikan karyawan ke rekening perusahaan.'],
  ['Lebih kasbon dari PPh', 'Bagian lebih kasbon yang terjadi karena PPh = nilai terkecil antara PPh dan lebih kasbon. Di jurnal ER tidak memakai 1103-01-15; kasbon 1103-01-14 hanya dikredit Kasbon − bagian ini.'],
  ['Lebih expense', 'Kasbon − Dibayar ke vendor, bila hasilnya negatif. Diganti ke karyawan lewat Request Payment → Payment.'],
]));

// ---------------- 3. kasus 1 ----------------
c.push(H1('3. Kasus 1 — PPh 23, tanpa PPN'));
c.push(H2('Ceritanya'));
c.push(P('Karyawan menerima kasbon **KS-2026-00342** sebesar 2.000.000 untuk jasa service laptop (subcont Arnindo), nota 2.000.000. Vendor dipotong PPh 23 2% = 40.000, jadi karyawan membayar vendor **1.960.000**. Sisa uang 40.000 masih dipegang karyawan.'));
c.push(H2('Yang diisi di form Expense Report'));
c.push(table([2600, 1800, 4626], [
  ['Field', 'Isi', 'Keterangan'],
  ['Harga realisasi', '1.960.000', 'Uang yang benar-benar dibayar ke vendor'],
  ['Kena PPh', '✓', 'Otomatis tercentang (kasbon 1 item)'],
  ['PPN', '0', 'Tidak ada faktur PPN'],
  ['Baris PPh: jenis', 'PPh 23', 'Dropdown di sisi kiri baris PPh'],
  ['Baris PPh: nominal', '40.000', 'PPh yang dipotong dari vendor'],
]));
c.push(H2('Hasil di footer'));
c.push(table([5426, 3600], [
  ['Baris', 'Nilai'],
  ['Total Pengajuan Kasbon', '2.000.000'],
  ['Total Realisasi (dibayar, sebelum PPN)', '1.960.000'],
  ['Total Biaya / DPP (realisasi + PPh)', '1.960.000 + 40.000 = 2.000.000'],
  ['Total Dibayar ke Vendor (realisasi + PPN)', '1.960.000'],
  ['Lebih Kasbon', '40.000 (Rp 40.000 dari PPh: jurnal ke Hutang PPh, bukan 1103-01-15)'],
  ['Selisih Kontrol (kasbon − dibayar)', '40.000'],
], { right: [1] }));
c.push(H2('Jurnal saat Direktur menyetujui (Expense Report, nomor AJV)'));
c.push(jurnal([
  ['5107-01-05 Biaya (realisasi 1.960.000 + PPh 40.000)', '2.000.000', ''],
  ['2104-01-03 Hutang PPh 23', '', '40.000'],
  ['1103-01-14 Piutang Lain-lain Konsultan (kasbon − 40.000)', '', '1.960.000'],
], '2.000.000'));
c.push(gap());
c.push(H2('Jurnal saat pengembalian 40.000 diverifikasi (Jurnal 2, nomor BUM)'));
c.push(jurnal([
  ['1101-02-09 Bank BCA STM', '40.000', ''],
  ['1103-01-14 Piutang Lain-lain Konsultan', '', '40.000'],
], '40.000'));
c.push(gap());
c.push(P('Lalu perusahaan menyetor PPh 23 secara manual (di luar menu Expense): **Dr 2104-01-03 Hutang PPh 23 40.000 / Cr Bank 40.000**.'));
c.push(H2('Cek alur uang'));
c.push(table([5426, 3600], [
  ['Kejadian', 'Uang perusahaan'],
  ['Kasbon diberikan ke karyawan', '− 2.000.000'],
  ['Karyawan mengembalikan sisa 40.000', '+ 40.000'],
  ['Perusahaan setor PPh 23 ke negara', '− 40.000'],
  ['Total keluar = biaya', '2.000.000'],
], { right: [1], totalLast: true }));
c.push(P('Semua akun selesai di nol: kasbon 1103-01-14 lunas (1.960.000 + 40.000), Hutang PPh lunas setelah disetor, dan biaya tercatat bruto 2.000.000.', { after: 160 }));

// ---------------- 4. kasus 2 ----------------
c.push(H1('4. Kasus 2 — PPh 23 + PPN, kasbon cukup'));
c.push(H2('Ceritanya'));
c.push(P('Kasbon 2.250.000. Vendor PKP menerbitkan faktur pajak atas nama perusahaan: DPP 2.000.000, PPN 11% = 220.000, dipotong PPh 23 = 40.000. Karyawan membayar vendor **2.180.000** (2.000.000 + 220.000 − 40.000).'));
c.push(H2('Yang diisi dan hasilnya'));
c.push(table([5426, 3600], [
  ['Baris', 'Nilai'],
  ['Harga realisasi (dibayar, sebelum PPN)', '1.960.000'],
  ['PPN (dari faktur pajak)', '220.000'],
  ['PPh 23 (Kena PPh ✓)', '40.000'],
  ['Total Biaya / DPP', '2.000.000'],
  ['Total Dibayar ke Vendor (realisasi + PPN)', '2.180.000'],
  ['Lebih Kasbon (2.250.000 − 2.180.000)', '70.000 (40.000 dari PPh + 30.000 sisa belanja)'],
], { right: [1] }));
c.push(H2('Jurnal saat Direktur menyetujui'));
c.push(jurnal([
  ['5107-01-05 Biaya', '2.000.000', ''],
  ['1106-01-06 PPN DN Disetor', '220.000', ''],
  ['1103-01-15 Piutang Kelebihan Kasbon (sisa belanja)', '30.000', ''],
  ['2104-01-03 Hutang PPh 23', '', '40.000'],
  ['1103-01-14 Piutang Lain-lain Konsultan (kasbon − 40.000)', '', '2.210.000'],
], '2.250.000'));
c.push(gap());
c.push(P('Pengembalian 70.000 diverifikasi: **Dr Bank 70.000 / Cr 1103-01-14 70.000** (sistem sekarang selalu mengkredit 1103-01-14 saat pengembalian; lihat bagian 11).'));

// ---------------- 5. kasus 3 ----------------
c.push(H1('5. Kasus 3 — PPN membuat lebih expense'));
c.push(P('Kasbon hanya 2.000.000, padahal tagihan vendor DPP 2.000.000 + PPN 220.000 − PPh 40.000 = **2.180.000**. Karyawan menalangi kekurangan 180.000 dari uang pribadi.'));
c.push(table([5426, 3600], [
  ['Baris', 'Nilai'],
  ['Harga realisasi', '1.960.000'],
  ['PPN', '220.000'],
  ['PPh 23 (Kena PPh ✓)', '40.000'],
  ['Total Dibayar ke Vendor', '2.180.000'],
  ['Lebih Expense (2.000.000 − 2.180.000)', '180.000 (diganti ke karyawan)'],
], { right: [1] }));
c.push(H2('Jurnal saat Direktur menyetujui'));
c.push(jurnal([
  ['5107-01-05 Biaya', '2.000.000', ''],
  ['1106-01-06 PPN DN Disetor', '220.000', ''],
  ['2104-01-03 Hutang PPh 23', '', '40.000'],
  ['1103-01-14 Piutang Lain-lain Konsultan (kasbon penuh)', '', '2.000.000'],
  ['9999-99-99 Hutang Expense / Reimburse Karyawan', '', '180.000'],
], '2.220.000'));
c.push(gap());
c.push(P('Lebih expense masuk tab **Lebih Expense** → Request Payment → Payment: **Dr 9999-99-99 / Cr Bank 180.000**. Field PPN/PPh di Payment dikosongkan karena pajaknya sudah dicatat di Expense Report. Karena tidak ada sisa uang, tidak ada lebih kasbon dari PPh; PPh 40.000 tetap disetor perusahaan manual.'));

// ---------------- 6. kasus 4 ----------------
c.push(H1('6. Kasus 4 — Lebih kasbon campuran (PPh + belanja lebih kecil)'));
c.push(P('Kasbon 2.000.000, tetapi jasa yang dipakai hanya DPP 1.900.000. PPh 23 2% = 38.000, jadi realisasi (dibayar) 1.862.000. Sisa uang 138.000 = **38.000 dari PPh** + **100.000 karena belanja lebih kecil**.'));
c.push(jurnal([
  ['5107-01-05 Biaya (1.862.000 + 38.000)', '1.900.000', ''],
  ['1103-01-15 Piutang Kelebihan Kasbon (belanja lebih kecil)', '100.000', ''],
  ['2104-01-03 Hutang PPh 23', '', '38.000'],
  ['1103-01-14 Piutang Lain-lain Konsultan (kasbon − 38.000)', '', '1.962.000'],
], '2.000.000'));
c.push(gap());
c.push(P('Di footer tampil satu baris **Lebih Kasbon 138.000** dengan keterangan "38.000 dari PPh". Karyawan mengembalikan 138.000 sekali, Jurnal 2: **Dr Bank 138.000 / Cr 1103-01-14 138.000** (mengikuti sistem).'));

// ---------------- 7. expense langsung ----------------
c.push(H1('7. Kasus 5 — Expense Langsung (tanpa kasbon)'));
c.push(P('Karyawan memakai uang pribadi untuk jasa fotografer: DPP 500.000, PPN 55.000, PPh 23 10.000, dibayar ke vendor 545.000. Di form Tambah Expense: Harga 490.000, Kena PPh ✓, PPN 55.000, PPh 23 10.000.'));
c.push(jurnal([
  ['5107-01-05 Biaya (490.000 + 10.000)', '500.000', ''],
  ['1106-01-06 PPN DN Disetor', '55.000', ''],
  ['2104-01-03 Hutang PPh 23', '', '10.000'],
  ['9999-99-99 Hutang Expense / Reimburse Karyawan (diganti ke karyawan)', '', '545.000'],
], '555.000'));
c.push(gap());
c.push(P('Yang diganti ke karyawan = dibayar ke vendor = realisasi + PPN = 545.000.'));

// ---------------- 8. PPN ----------------
c.push(H1('8. Catatan khusus PPN'));
c.push(B('Konsep PPN **tidak berubah**: diisi terpisah dari realisasi, dicatat Dr 1106-01-06, dan ikut dihitung di "Dibayar ke vendor".'));
c.push(B('PPN **hanya boleh** dicatat ke 1106-01-06 kalau ada **faktur pajak yang sah atas nama perusahaan** (dari vendor PKP).'));
c.push(B('Kalau tidak ada faktur pajak (misal nota toko biasa), PPN **ikut jadi biaya**: masukkan seluruh nilai nota ke realisasi dan **kosongkan** field PPN.'));
c.push(B('Jangan memasukkan PPN ke realisasi **dan** mengisi field PPN sekaligus; PPN akan tercatat dua kali.'));
c.push(B('PPN tidak perlu centang per item seperti Kena PPh, karena PPN tidak dibebankan ke biaya item mana pun.'));

// ---------------- 9. alur ----------------
c.push(H1('9. Alur di sistem (urutan menu)'));
c.push(N('**Pelapor** — Expense → Tambah Expense Report → pilih kasbon → isi realisasi, Kena PPh, PPN, PPh → Simpan. Status: Menunggu Approval Finance.'));
c.push(N('**Dept Head Finance** — Approval → **Expense Approval By Finance** → tombol ✔ → Setujui. Status: Menunggu Approval Direktur.'));
c.push(N('**Direktur** — Approval → **Expense Approval By Management** → tombol ✔ → Setujui. Jurnal Expense Report (AJV) masuk Jurnal All (Pending). Bila ada lebih kasbon: status Menunggu Pengembalian; bila lebih expense: masuk tab Lebih Expense.'));
c.push(N('**Pelapor** — Expense → tab **Pengembalian Kasbon** → Upload Bukti → pilih bank tujuan, tanggal, nominal, unggah bukti transfer. Form menampilkan **Daftar Jurnal Pengembalian Kasbon (draft)**. Kirim Bukti Transfer → Menunggu Verifikasi (jurnal belum dibukukan).'));
c.push(N('**Dept Head Finance** — Approval → **Verifikasi Pengembalian Kasbon** → Verifikasi → periksa Preview Jurnal 2 → centang 3 checklist (bukti valid, mutasi cocok, nominal sesuai) → Verifikasi Selesai & Posting Jurnal 2 (BUM). Bisa Tolak dengan alasan.'));
c.push(N('**Accounting** — Accounting → Jurnal All → tab Expense Report → periksa dan Posting → Report Jurnal All.'));
c.push(N('**Finance** — setor PPh ke negara secara manual dari saldo Hutang PPh, simpan billing/NTPN untuk bukti potong dan SPT Masa.'));

// ---------------- 10. kesalahan ----------------
c.push(H1('10. Kesalahan input yang sering terjadi'));
c.push(table([3300, 5726], [
  ['Kesalahan', 'Akibat / yang benar'],
  ['Realisasi diisi 2.000.000 padahal yang dibayar 1.960.000', 'Biaya jadi 2.040.000 (kebesaran) dan lebih kasbon salah. Isi uang yang benar-benar dibayar ke vendor.'],
  ['PPh diisi tapi Kena PPh tidak dicentang', 'Muncul peringatan dan laporan tidak bisa disimpan. Centang item yang dipotong PPh.'],
  ['PPN diisi tanpa faktur pajak sah', 'PPN masukan tidak bisa dikreditkan. Masukkan PPN ke realisasi dan kosongkan field PPN.'],
  ['PPN dimasukkan ke realisasi dan juga diisi di field PPN', 'PPN tercatat dua kali; dibayar ke vendor kebesaran.'],
  ['Karyawan menyetor PPh sendiri dari sisa kasbon', 'Tidak sesuai konsep. Sisa uang dikembalikan ke kantor; PPh disetor perusahaan.'],
  ['Nominal transfer pengembalian berbeda dari lebih kasbon', 'Finance tidak boleh mencentang "Nominal Sesuai"; pengembalian ditolak dan diminta kirim ulang.'],
]));

// ---------------- 11. terbuka ----------------
c.push(H1('11. Yang masih perlu dikonfirmasi'));
c.push(N('Sistem sekarang: jurnal Expense Report mendebit lebih kasbon (bagian belanja) ke **1103-01-15**, tetapi Jurnal 2 pengembalian sejak migrasi 007 selalu mengkredit **1103-01-14**. Untuk lebih kasbon biasa, saldo 1103-01-15 jadi tertinggal. Perlu diseragamkan bersama Accounting (Kasus 2 dan 4 terpengaruh).', 'num2'));
c.push(N('Kasus campuran (Kasus 4): lebih kasbon dari PPh dan dari belanja dikembalikan sekali dalam satu transfer. Sudah sesuai?', 'num2'));

const doc = new Document({
  creator: 'Finance Improvement', title: 'Studi Kasus PPh & PPN di Expense Report',
  styles: {
    default: { document: { run: { font: FONT, size: 22 } } },
    paragraphStyles: [
      { id: 'Title', name: 'Title', basedOn: 'Normal', run: { font: FONT, size: 40, bold: true }, paragraph: { spacing: { before: 0, after: 120 }, keepNext: true } },
      { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 30, bold: true }, paragraph: { spacing: { before: 280, after: 120 }, keepNext: true, outlineLevel: 0 } },
      { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 24, bold: true }, paragraph: { spacing: { before: 180, after: 80 }, keepNext: true, outlineLevel: 1 } },
    ]
  },
  numbering: { config: [
    { reference: 'bul', levels: [{ level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 270 } } } }] },
    { reference: 'num', levels: [{ level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 360 } } } }] },
    { reference: 'num2', levels: [{ level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 360 } } } }] },
  ] },
  sections: [{
    properties: { page: { margin: { top: 1440, bottom: 1440, left: 1440, right: 1440 } } },
    footers: { default: new Footer({ children: [new Paragraph({ alignment: AlignmentType.RIGHT, children: [run('Studi Kasus PPh & PPN Expense · hal. ', { size: 16, color: '808080' }), new TextRun({ children: [PageNumber.CURRENT], font: FONT, size: 16, color: '808080' })] })] }) },
    children: c
  }]
});
Packer.toBuffer(doc).then(b => { fs.writeFileSync(process.argv[2], b); console.log('ok', process.argv[2]); });
