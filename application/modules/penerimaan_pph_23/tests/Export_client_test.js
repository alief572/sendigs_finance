'use strict';
// Tombol Export Excel: id yang dikirim tiap tab harus sama dengan daftar di layar untuk filter yang sama. Butuh jsdom (NODE_PATH).
const fs = require('fs'), path = require('path'), assert = require('assert');
const { JSDOM } = require('jsdom');
const root = path.resolve(__dirname, '../../../..');
const view = fs.readFileSync(path.join(__dirname, '../views/index.php'), 'utf8').replace(/\r\n/g, '\n');
const markup = view.slice(view.indexOf('<div class="box"><div class="box-body">'), view.indexOf('<div class="modal" id="bp-modal-input"'))
    .replace(/<\?php foreach \(array\(([^)]*)\) as \$name\)[^\n]*/, (m, names) => names.split(',').map(n => '<input type="hidden" name="' + n.trim().replace(/'/g, '') + '">').join(''))
    .replace(/<\?=[\s\S]*?\?>/g, '/export');
assert(!markup.includes('<?'), 'markup tanpa PHP');
let id = 0;
const row = (tab, status, tanggal, grup, more) => Object.assign({ id: ++id, tab, status, tanggal, grup, company: grup, jenis: '23', nilai: 100, umur: 1, no_invoice: 'INV-' + id, customer: 'PT ' + id, penerimaan: 'R' + id, tgl_invoice: tanggal, bupot: null, draft: null, refund: null, close: { alasan: '' } }, more);
const bupot = tanggal => ({ bupot: { nomor: 'BP', no_record: 'REC', tanggal, npwp: '', nilai: 100 } });
const rows = [];
for (let i = 0; i < 30; i++) rows.push(row('dipotong', 'menunggu', '2026-11-03', i % 2 ? 'STM' : 'VUCA')); // lebih dari satu halaman
rows.push(row('dipotong', 'selesai', '2026-10-03', 'STM', bupot('2026-11-09')), row('dipotong', 'closed', '2025-11-03', 'SUSTAIN'),
    row('tidak', 'belum', '2026-11-03', 'STM'), row('tidak', 'closed', '2026-10-03', 'VUCA'));
const history = [{ id: '00001/PNR-PPH-23/II/26', tanggal: '2026-11-10', grup: 'STM', company: 'STM' }, { id: '00002/PNR-PPH-23/II/26', tanggal: '2025-02-10', grup: 'VUCA', company: 'VUCA' }];
let script = view.slice(view.indexOf("(function ($) {\n    'use strict';"), view.lastIndexOf('</script>'))
    .replace(/var ROWS = <\?=[^\n]*\?>;/, () => 'var ROWS = ' + JSON.stringify(rows) + ';').replace(/var HISTORY = <\?=[^\n]*\?>;/, () => 'var HISTORY = ' + JSON.stringify(history) + ';')
    .replace(/<\?= \$can_\w+[^\n]*?\?>/g, 'true').replace(/<\?= !empty[^\n]*?\?>/, 'true').replace(/<\?= \(int\)[^\n]*?\?>/g, '30').replace(/<\?= json_encode\([^\n]*?\?>/g, '"/x/"');
assert(!script.includes('<?'), 'script tanpa PHP');
const w = new JSDOM('<!doctype html><body>' + markup + '</body>', { runScripts: 'outside-only' }).window;
w.eval(fs.readFileSync(path.join(root, 'assets/js/jquery.min.js'), 'utf8'));
w.eval(fs.readFileSync(path.join(root, 'assets/js/company-multi.js'), 'utf8'));
const $ = w.jQuery;
$.fn.modal = function () { return this; };
let submits = 0;
w.HTMLFormElement.prototype.submit = function () { submits++; };
w.eval(script);
const tabs = ['dipotong', 'tidak', 'diterima', 'history'];
const val = name => $('#bp-form-export [name="' + name + '"]').val();
const ids = name => val(name) ? val(name).split(',') : [];
// Semua id di layar, dikumpulkan dengan membuka tiap halaman tabel.
const onScreen = tab => {
    $('#bp-tabs a[data-tab="' + tab + '"]').trigger('click');
    const out = [];
    for (;;) {
        $('#bp-body tr').each(function () {
            const cell = $(this).find('td');
            if (cell.length < 2) return;
            out.push(tab === 'history' ? cell.eq(7).text() + cell.eq(3).text() : String($(this).find('[data-act="detail"]').data('id')));
        });
        if ($('#bp-next').prop('disabled')) return out;
        $('#bp-next').trigger('click');
    }
};
const check = label => {
    for (const from of tabs) { // hasil tidak boleh bergantung pada tab yang sedang dibuka
        $('#bp-tabs a[data-tab="' + from + '"]').trigger('click'); $('#bp-export').trigger('click');
        const sent = Object.fromEntries(tabs.map(t => [t, ids(t)]));
        assert.strictEqual($('#bp-tabs li.active a').data('tab'), from, 'export tidak memindahkan tab');
        for (const t of tabs) assert.strictEqual(sent[t].length, onScreen(t).length, label + ': jumlah ' + t);
        for (const t of tabs.slice(0, 3)) assert.deepStrictEqual(sent[t], onScreen(t), label + ': id ' + t);
    }
};
check('bawaan');
assert.strictEqual(ids('dipotong').length, 30, 'semua halaman ikut, bukan 25 baris');
assert.deepStrictEqual(ids('history'), history.map(x => x.id));
assert.strictEqual(val('status'), 'Belum Selesai');
assert.strictEqual(val('filter'), 'Company: Semua | Bulan: Semua Bulan | Tahun: Semua Tahun');
$('#bp-status').val('').trigger('change'); check('semua status');
assert.strictEqual(ids('dipotong').length, 32);
$('#bp-bulan').val('11').trigger('change'); $('#bp-tahun').val('2026').trigger('change'); check('periode');
assert(ids('diterima').length === 1 && !ids('dipotong').includes(ids('diterima')[0]), 'tiap tab memakai tanggal acuannya sendiri');
$('#bp-company').val(['STM', 'SUSTAIN']).trigger('change'); check('company');
$('#bp-cari').val('INV-2').trigger('input'); check('cari');
assert(/^Company: STM, SUSTAIN \| Bulan: \S+ \| Tahun: 2026 \| Cari: INV-2$/.test(val('filter')), val('filter'));
$('#bp-cari').val('tidak ada').trigger('input'); check('kosong');
assert(tabs.every(t => val(t) === '') && submits === 24, 'hasil kosong tetap terkirim');
console.log('PASS export client: id per tab = daftar di layar');
