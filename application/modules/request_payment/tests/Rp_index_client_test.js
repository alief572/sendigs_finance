// Request Payment index: nomor KPPH/yyyy/mm/nnnn memuat "/" dan tidak boleh merusak selector jQuery;
// checkbox pajak pada baris Pengembalian PPh harus nonaktif. Menjalankan script asli rp_index.php di vm.
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const view = fs.readFileSync(path.join(__dirname, '../views/rp_index.php'), 'utf8');
const block = /<script>\s*var rpTable[\s\S]*?<\/script>/.exec(view);
assert(block, 'Script utama rp_index.php tidak ditemukan');
// Tag PHP di dalam script hanya menyisipkan URL; di sini cukup diganti literal.
const source = block[0].replace(/^<script>|<\/script>$/g, '').replace(/<\?=[\s\S]*?\?>/g, '0').replace(/<\?php[\s\S]*?\?>/g, '');

let checks = 0;
function test(ok, message) { assert(ok, message); checks++; }

const elements = {};
let config = null;
const document = {getElementById(id) { return elements[id] || (elements[id] = {textContent: ''}); }};

// Objek berantai: setiap pemanggilan atau properti mengembalikan objek berantai lagi.
function chain() {
    const fn = function () { return chain(); };
    return new Proxy(fn, {
        get(target, key) {
            if (key === 'DataTable') return options => { config = options; return chain(); };
            if (key === 'ready') return callback => { callback(); return chain(); };
            if (key === 'val' || key === 'text' || key === 'html') return () => '';
            if (key === Symbol.toPrimitive) return () => '';
            return chain();
        },
        apply() { return chain(); }
    });
}
function $(arg) {
    // Perilaku jQuery sebenarnya: "/" tidak valid di selector #id.
    if (typeof arg === 'string' && /^#[^\s,]*\//.test(arg)) throw new Error('Syntax error, unrecognized expression: ' + arg);
    return chain();
}
$.ajax = () => chain();
$.param = () => '';

const sandbox = {
    $, jQuery: $, document, window: {open() {}}, alert() {}, swal() {},
    CompanyMulti: {init() {}, val() { return ''; }, set() {}, toList() { return []; }}
};
vm.runInNewContext(source, sandbox);
test(config && Array.isArray(config.columns), 'DataTable harus terbentuk dari script asli');

const KPPH = 'KPPH/2026/12/0001';
function render(row, className) {
    const html = config.columns
        .map(column => column.render ? column.render(row[column.data], 'display', row, {row: 0, settings: {_iDisplayStart: 0}}) : '')
        .filter(cell => typeof cell === 'string' && cell.indexOf('class="' + className + '"') !== -1)[0];
    assert(html, 'Kolom dengan class ' + className + ' tidak ditemukan');
    return html;
}
const refund = {no_dokumen: KPPH, kategori: 'pengembalian_pph', dpp: 85668, request_by: 'Admin', company_nama: 'STM'};
const kasbon = {no_dokumen: 'KS-0001', kategori: 'Kasbon', dpp: 100000, request_by: 'Admin', company_nama: 'STM'};

// 1. Checkbox pajak: nonaktif untuk pengembalian, aktif untuk dokumen lain.
for (const cls of ['rp-ppn', 'rp-pph23', 'rp-pph21']) {
    test(/disabled/.test(render(refund, cls)), cls + ' pada KPPH harus disabled');
    test(!/disabled/.test(render(kasbon, cls)), cls + ' pada dokumen biasa tetap aktif');
}

// 2. Nomor ber-slash: render dan refresh baris tidak boleh melempar.
render(refund, 'rp-rowchk');
sandbox.rpState[KPPH].dpp = refund.dpp;
assert.doesNotThrow(() => sandbox.rpRefreshRow(KPPH), 'rpRefreshRow tidak boleh melempar untuk nomor KPPH');
test(elements['rp_dibayar_' + KPPH].textContent === '85.668', 'Nominal dibayarkan KPPH terisi tanpa pajak: ' + elements['rp_dibayar_' + KPPH].textContent);
test(elements['rp_ppn_amt_' + KPPH].textContent === '', 'Tanpa PPN pada KPPH');

// 3. Kontrol: selector ber-slash memang melempar (membuktikan fake meniru jQuery, tes bukan lolos kosong).
assert.throws(() => $('#rp_ppn_amt_' + KPPH), /Syntax error/);
checks++;

console.log('PASS Request Payment index KPPH: ' + checks + ' checks');
