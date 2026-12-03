'use strict';
// Modal Input Bukti Potong: pilih, seret, paste, hapus, validasi, dan isi FormData. Butuh jsdom (NODE_PATH).
const fs = require('fs'), path = require('path'), assert = require('assert');
const { JSDOM } = require('jsdom');
const root = path.resolve(__dirname, '../../../..');
let view = fs.readFileSync(path.join(__dirname, '../views/index.php'), 'utf8');
const markup = view.slice(view.indexOf('<div class="modal" id="bp-modal-input"'), view.indexOf('<div class="modal" id="bp-modal-refund"'));
let script = view.slice(view.indexOf("(function ($) {\r\n    'use strict';") >= 0 ? view.indexOf("(function ($) {\r\n    'use strict';") : view.indexOf("(function ($) {\n    'use strict';"), view.lastIndexOf('</script>'));
const row = { id: 5, tab: 'dipotong', status: 'menunggu', jenis: '23', nilai: 9000000, no_invoice: 'INV', customer: 'PT', company: 'STM', grup: 'STM', penerimaan: 'R', tanggal: '2026-11-03', id_customer: 'C1', npwp: '1', bisa_bukti: true, dipotong: true, bupot: null, umur: 1 };
script = script.replace(/var ROWS = <\?=[^\n]*\?>;/, 'var ROWS = ' + JSON.stringify([row]) + ';').replace(/var HISTORY = <\?=[^\n]*\?>;/, 'var HISTORY = [];')
    .replace(/<\?=\s*\$can_add[^\n]*?\?>/, 'true').replace(/<\?=\s*\$can_manage[^\n]*?\?>/, 'true').replace(/<\?=\s*!empty\(\$refund_installed\)[^\n]*?\?>/, 'false')
    .replace(/<\?=\s*\(int\)[^\n]*?\?>/g, '30').replace(/<\?=\s*json_encode\(date[^\n]*?\?>/g, '"2026-12-03"').replace(/<\?=\s*json_encode\([^\n]*?\?>/g, '"/x/"');
assert(script.indexOf('<?') === -1, 'semua tag PHP tergantikan');
const dom = new JSDOM('<!doctype html><body><table><tbody id="bp-body"></tbody></table>' + markup.replace(/<\?[\s\S]*?\?>/g, '') + '</body>', { runScripts: 'outside-only' });
const w = dom.window;
w.eval(fs.readFileSync(path.join(root, 'assets/js/jquery.min.js'), 'utf8'));
const $ = w.jQuery;
$.fn.modal = function () { return this; };
w.CompanyMulti = { init() {}, toList() { return []; } };
let sent = null;
$.ajax = o => { sent = o; return { done() { return this; }, fail() { return this; } }; };
w.eval(script);
const file = (name, size, type) => new w.File([new Uint8Array(size)], name, { type: type || 'application/pdf' });
const count = () => $('#bp-files li').length;
const fire = (type, prop, value, target) => { const e = new w.Event(type, { bubbles: true, cancelable: true }); Object.defineProperty(e, prop, { value }); (target || w.document.getElementById('bp-modal-input')).dispatchEvent(e); return e; };
$('#bp-body').append('<tr><td><button data-act="input" data-id="5"></button></td></tr>');
$('#bp-body [data-act="input"]').first().trigger('click');
$('[name="no_bukti_potong"]').val('BP1'); $('[name="nilai"]').val('90,000.00').trigger('change');
assert.strictEqual($('#bp-banner').text(), 'Upload file bukti potong.');
// pilih lewat input
Object.defineProperty(w.document.getElementById('bp-file'), 'files', { configurable: true, get: () => [file('a.pdf', 10), file('b.pdf', 20)] });
$('#bp-file').trigger('change');
assert.strictEqual(count(), 2);
$('#bp-file').trigger('change');
assert.strictEqual(count(), 2, 'duplikat diabaikan');
// seret
const over = fire('dragover', 'dataTransfer', { types: ['Files'] });
assert(over.defaultPrevented && $('#bp-drop').hasClass('over'));
fire('drop', 'dataTransfer', { types: ['Files'], files: [file('c.jpg', 30, 'image/jpeg')] });
assert(count() === 3 && !$('#bp-drop').hasClass('over'));
assert(!fire('drop', 'dataTransfer', { types: ['text/plain'], files: [] }).defaultPrevented, 'seret teks dibiarkan');
// paste screenshot dua kali
const clip = (f, text) => ({ items: [{ kind: 'file', getAsFile: () => f }], files: [f], getData: () => text || '' });
assert(fire('paste', 'clipboardData', clip(file('image.png', 40, 'image/png'))).defaultPrevented);
fire('paste', 'clipboardData', clip(file('image.png', 40, 'image/png')));
assert.strictEqual(count(), 5);
assert($('#bp-files').text().includes('paste-1.png') && $('#bp-files').text().includes('paste-2.png'));
// paste teks (dengan gambar) di kotak isian tidak diambil
assert(!fire('paste', 'clipboardData', clip(file('image.png', 41, 'image/png'), 'BP-9'), w.document.getElementById('bp-nomor')).defaultPrevented);
assert(!fire('paste', 'clipboardData', { items: [], files: [], getData: () => 'teks' }).defaultPrevented);
assert.strictEqual(count(), 5);
assert.strictEqual($('#bp-banner').hasClass('alert-success'), true, $('#bp-banner').text());
// FormData berisi semua file
$('#bp-form-input').trigger('submit');
assert.strictEqual(sent.url, '/x/save_bukti');
assert.deepStrictEqual(sent.data.getAll('file[]').map(f => f.name), ['a.pdf', 'b.pdf', 'c.jpg', 'paste-1.png', 'paste-2.png']);
// validasi dan hapus
fire('drop', 'dataTransfer', { types: ['Files'], files: [file('x.docx', 5)] });
assert($('#bp-banner').text().includes('x.docx'));
$('#bp-files [data-i="5"]').trigger('click');
assert(count() === 5 && $('#bp-banner').hasClass('alert-success'));
fire('drop', 'dataTransfer', { types: ['Files'], files: [file('big.pdf', 10 * 1048576 + 1)] });
assert($('#bp-banner').text().includes('melebihi 10 MB'));
$('#bp-files [data-i="5"]').trigger('click');
fire('drop', 'dataTransfer', { types: ['Files'], files: [1, 2, 3, 4, 5, 6].map(i => file('n' + i + '.pdf', i)) });
assert($('#bp-banner').text().includes('Maksimal 10'));
// buka ulang modal: daftar kosong
$('#bp-body').append('<tr><td><button data-act="input" data-id="5" id="again"></button></td></tr>');
$('#again').trigger('click');
assert.strictEqual(count(), 0);
console.log('PASS modal upload bukti potong (pilih, seret, paste, hapus, validasi, FormData)');
process.exit(0);
