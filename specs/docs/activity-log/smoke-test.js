// Smoke test mockup Activity Log. Jalankan: node specs/docs/activity-log/smoke-test.js (set JSDOM_PATH bila jsdom tidak terpasang)
// Mengikuti test-case.md (TC-01..TC-12); dijalankan berurutan dari data awal.
const fs = require('fs'), path = require('path'), assert = require('assert');
const J = require(process.env.JSDOM_PATH || 'jsdom');
let checks = 0; const ok = (c, m) => { assert.ok(c, m); checks++; };
const errors = [];
const vc = new J.VirtualConsole().on('jsdomError', e => errors.push(e.message));
const dom = new J.JSDOM(fs.readFileSync(path.join(__dirname, 'index.html'), 'utf8'), {runScripts: 'dangerously', virtualConsole: vc});
const w = dom.window, d = w.document, $ = id => d.getElementById(id), q = s => d.querySelector(s), qa = s => [...d.querySelectorAll(s)];
const click = el => { assert.ok(el, 'elemen tidak ada'); el.dispatchEvent(new w.MouseEvent('click', {bubbles: true})); };
const set = (id, v) => { $(id).value = v; $(id).dispatchEvent(new w.Event('change')); };
const tick = id => { $(id).checked = !$(id).checked; $(id).dispatchEvent(new w.Event('change')); };
const enter = v => { $('fQ').value = v; $('fQ').dispatchEvent(new w.KeyboardEvent('keydown', {key: 'Enter', bubbles: true})); };
const total = () => +$('logInfo').textContent.match(/(\d+) aktivitas/)[1];
const rows = () => qa('#logT tbody tr[data-log]'), body = () => $('logT').tBodies[0].textContent;
const nav = g => click(q(`.sidebar [data-go="${g}"]`));
const act = (row, a) => click(q(`${row} [data-do="${a}"]`));
const OK = () => click($('dlgOk')), S = () => w.__S(), last = () => S().log[S().log.length - 1];

ok(!errors.length, 'tanpa error: ' + errors.join('; '));
// TC-01 daftar default
ok(total() === 13 && rows().length === 10, 'TC-01: 13 aktivitas, 10 per halaman');
ok(!/Login|Gagal|Log lama/.test(body()), 'TC-01: login, gagal, log lama tersembunyi');
ok(/24-12-2026 10:00/.test(rows()[0].textContent), 'TC-01: terbaru di atas, DD-MM-YYYY HH:mm');
click(q('[data-pg="2"]')); ok(rows().length === 3, 'TC-01: halaman 2 berisi 3');
// TC-02 pilihan tambahan
tick('kL'); ok(total() === 16, 'TC-02: + login = 16'); tick('kL');
tick('kG'); ok(total() === 15 && /Akses ditolak/.test(body()), 'TC-02: + gagal = 15'); tick('kG');
tick('kO'); ok(total() === 16, 'TC-02: + log lama = 16'); tick('kO');
// TC-03 filter
set('fM', 'Expense'); ok(total() === 6, 'TC-03: modul Expense = 6');
set('fA', 'Edit'); ok(total() === 1, 'TC-03: + aksi Edit = 1');
click($('btnClr')); set('fU', 'direktur'); ok(total() === 3, 'TC-03: pengguna direktur = 3');
click($('btnClr')); set('fD1', '2026-12-23'); set('fD2', '2026-12-23'); ok(total() === 5, 'TC-03: tanggal 23-12 = 5');
click($('btnClr')); $('fQ').value = '0441'; ok(total() === 13, 'TC-03: ketik tanpa Enter tidak memfilter');
enter('0441'); ok(total() === 4, 'TC-03: cari 0441 = 4');
enter('tidakada'); ok(total() === 0 && /Tidak ada aktivitas/.test(body()), 'TC-03: kosong');
click($('btnClr')); ok(total() === 13 && $('fD1').value === '2026-12-01', 'TC-03: Reset filter');
// TC-04 ringkas & detail
set('fA', 'Edit'); set('fM', 'Expense');
ok(/\+2 perubahan lain/.test(body()), 'TC-04: 2 perubahan + sisanya');
act('#logT tbody tr', 'det');
ok($('dt').classList.contains('on') && qa('#dtB .diff tbody tr:not(.grp)').length === 4, 'TC-04: 4 baris perubahan');
ok(/Item 2: Tiket kereta/.test(q('#dtB .grp').textContent) && q('#dtB .bf').textContent === '2,500,000' && q('#dtB .af').textContent === '2,750,000', 'TC-04: sebelum/sesudah dan baris detail');
ok(/Sukses/.test(q('.tech').textContent) && /UPDATE tr_expense/.test(q('.tech pre').textContent), 'TC-04: status dan SQL di Info teknis');
// TC-05 rekening
ok(/\*{6}8890/.test($('dtB').textContent) && !/5550008890/.test($('dtB').textContent), 'TC-05: rekening disamarkan');
click($('dtC'));
// TC-06 riwayat lintas dokumen
nav('expense'); act('[data-doc="ER-2026-00071"]', 'rw');
ok(!$('rwBar').classList.contains('hidden') && $('rwNo').textContent === 'ER-2026-00071' && $('fD1').value === '', 'TC-06: banner riwayat, tanpa batas tanggal');
ok(total() === 6 && /PGJ-0091/.test(body()) && /BK--1226-0009/.test(body()), 'TC-06: 6 aktivitas termasuk PGJ dan BK');
tick('kG'); ok(total() === 7, 'TC-06: + gagal = 7');
click($('rwAll')); ok(total() === 13 && $('rwBar').classList.contains('hidden'), 'TC-06: Tampilkan semua');
// TC-07 edit
nav('expense'); act('[data-doc="ER-2026-00072"]', 'edit');
$('eJ').value = '650000'; $('eN').value = 'Budi H.'; click($('edS')); OK();
ok(last().a === 'Edit' && last().ch.length === 2 && last().ch[1].join('|') === 'Jumlah|600,000|650,000', 'TC-07: hanya field yang berubah');
// TC-08 tanpa perubahan & rekening 4 digit akhir sama
let n = S().log.length; act('[data-doc="ER-2026-00072"]', 'edit'); click($('edS')); OK();
ok(S().log.length === n, 'TC-08: simpan tanpa perubahan tidak dicatat');
act('[data-doc="ER-2026-00072"]', 'edit'); $('eR').value = '8880001234'; click($('edS')); OK();
ok(last().ch.length === 1 && /\(diubah\)/.test(last().ch[0][2]) && !/8880001234/.test(JSON.stringify(last())), 'TC-08: rekening berbeda dengan 4 digit akhir sama tetap tercatat');
// TC-09 setujui & cetak
act('[data-doc="ER-2026-00072"]', 'apv'); OK(); ok(last().a === 'Setujui' && last().ch[0][2] === 'Disetujui', 'TC-09: Setujui');
nav('inv'); act('[data-doc="INV/STM/2026/0441"]', 'cetak'); OK(); ok(last().a === 'Cetak' && last().m === 'Invoicing', 'TC-09: Cetak');
nav('log'); ok(total() === 17, 'TC-09: 4 catatan baru; membuka halaman tidak dicatat');
// TC-10 export
set('fM', 'Invoicing'); click($('btnCsv')); OK();
ok(w.__csv.split('\n').length === 5 && last().a === 'Export' && last().m === 'Activity Log', 'TC-10: CSV sesuai filter (4 baris + judul), export dicatat');
// TC-11 log lama
click($('btnClr')); tick('kO'); set('fM', 'jurnal_all'); act('#logT tbody tr', 'det');
ok(/Log lama tidak menyimpan/.test($('dtB').textContent), 'TC-11: log lama tanpa sebelum/sesudah'); click($('dtC'));
// TC-12 hak akses
set('role', 'mgt'); ok(!$('mLog').classList.contains('hidden'), 'TC-12: Manajemen melihat menu');
set('role', 'stf'); ok($('mLog').classList.contains('hidden') && !$('pg-deny').classList.contains('hidden'), 'TC-12: Staf ditolak');
nav('expense'); ok(!q('#docT [data-do="rw"]') && q('#docT [data-do="edit"]'), 'TC-12: Staf tanpa Lihat Riwayat');
click($('btnReset')); ok(total() === 13, 'Reset data');
ok(qa('#sumK li').length === 6 && qa('#sumQ li').length === 1, 'Ringkasan: 6 keputusan, 1 ditunda');
ok(!errors.length, 'tanpa error akhir: ' + errors.join('; '));
console.log(`OK ${checks} cek`);
