// Jalankan: node application/modules/follow_up_piutang/tests/Fu_aktual_client_test.js
// Cek "Tanggal dilakukan FU wajib" di tombol Simpan harus sama dengan server (Piutang_aging::validate_ar, MP-FR-10).
// Fungsi diekstrak dari view lalu dijalankan; tidak butuh jsdom.
const fs = require('fs'), path = require('path'), assert = require('assert');
const view = fs.readFileSync(path.join(__dirname, '../views/index.php'), 'utf8').split('\r\n').join('\n');

const m = view.match(/function fuAktualWajib\(stage, planBayar, aktualVals\) \{[\s\S]*?\n    \}\n/);
assert(m, 'fungsi fuAktualWajib ada');
const wajib = new Function(m[0] + '; return fuAktualWajib;')();

assert.strictEqual(wajib(3, '', ['']), true, 'FU berjalan tanpa tanggal dilakukan ditolak');
assert.strictEqual(wajib(3, '', ['   ']), true, 'spasi dianggap kosong');
assert.strictEqual(wajib(3, '', [null]), true, 'null dianggap kosong');
assert.strictEqual(wajib(3, '', ['2026-12-02']), false, 'tanggal dilakukan terisi diterima');
assert.strictEqual(wajib(3, '2026-12-20', ['']), false, 'plan bayar menggantikan tanggal dilakukan');
assert.strictEqual(wajib(2, '', ['']), false, 'tahap 2 (diterima customer) tidak terkena');
assert.strictEqual(wajib(1, '', []), false, 'tahap 1 tidak terkena');
assert.strictEqual(wajib(3, '', []), false, 'tidak ada FU berjalan (semua FU sudah dilakukan)');
assert.strictEqual(wajib(3, '', ['', '2026-12-02']), false, 'minimal satu tanggal dilakukan terisi cukup');
assert.strictEqual(wajib(3, '', ['', '']), true, 'FU berjalan + FU tambahan baru sama-sama kosong ditolak');

// handler Simpan memakai fungsi itu hanya untuk input FU berjalan yang aktif, dan tidak untuk invoice bermasalah
assert(view.includes("fuAktualWajib(cur.stage, $('[name=plan_bayar]').val(), fuAkt)) { mfail('Tanggal dilakukan FU wajib diisi.'); return; }"), 'Simpan memanggil fuAktualWajib');
assert(view.includes("!cur.row.bermasalah && fuAktualWajib("), 'invoice bermasalah tidak terkena');
assert(view.includes("#fu-form .fuact input[name$=\"_aktual\"]:not(:disabled)"), 'hanya input FU berjalan yang aktif');
// penanda wajib hanya pada FU yang bisa diisi
assert(view.includes("'<label>Tanggal dilakukan' + (lkf ? '' : ' <b class=\"req\">*</b>')"), 'tanda * pada FU berjalan');
assert(view.includes("'<label>Tanggal dilakukan <b class=\"req\">*</b><span class=\"ingrp\">' + inp(n('aktual')"), 'tanda * pada FU tambahan baru');
console.log('Fu aktual client PASS');
