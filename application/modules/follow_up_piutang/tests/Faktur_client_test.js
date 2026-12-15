// Jalankan: node application/modules/follow_up_piutang/tests/Faktur_client_test.js
// Cek "No faktur wajib" di tombol Simpan (MP-FR-18) harus sama dengan server (Piutang_aging::validate_ar): invoice yang
// tanggal terimanya sudah tersimpan tanpa faktur (terkunci setelah FU 1, mis. 297/STM/2026) tidak boleh menahan FU berikutnya.
// Fungsi diekstrak dari view lalu dijalankan; tidak butuh jsdom.
const fs = require('fs'), path = require('path'), assert = require('assert');
const view = fs.readFileSync(path.join(__dirname, '../views/index.php'), 'utf8').split('\r\n').join('\n'); // view bisa CRLF di Windows

const m = view.match(/function fakturWajib\(tglTerima, faktur, old\) \{[\s\S]*?\n    \}\n/);
assert(m, 'fungsi fakturWajib ada');
const wajib = new Function(m[0] + '; return fakturWajib;')();

const baru = {tgl_terima: null, no_faktur: ''};                     // tanggal terima belum pernah disimpan
const lamaTanpaFaktur = {tgl_terima: '2026-11-19', no_faktur: ''};   // kasus 297/STM/2026: terima tersimpan, faktur kosong di Invoicing
const lamaBerFaktur = {tgl_terima: '2026-11-19', no_faktur: '010.000-26.00000001'};

// tanggal terima baru pertama kali disimpan
assert.strictEqual(wajib('2026-11-19', '', baru), true, 'terima baru tanpa faktur ditolak');
assert.strictEqual(wajib('2026-11-19', '   ', baru), true, 'spasi saja dianggap kosong');
assert.strictEqual(wajib('2026-11-19', '010.000-26.1', baru), false, 'terima baru dengan faktur diterima');
// faktur yang sudah tersimpan tidak boleh dikosongkan
assert.strictEqual(wajib('2026-11-19', '', lamaBerFaktur), true, 'faktur tersimpan dikosongkan ditolak');
assert.strictEqual(wajib('2026-11-19', '010.000-26.00000001', lamaBerFaktur), false, 'faktur tersimpan tidak berubah diterima');
// kasus 297/STM/2026: FU 2 dst. tidak ditahan oleh faktur kosong yang terkunci
assert.strictEqual(wajib('2026-11-19', '', lamaTanpaFaktur), false, 'terima tersimpan + faktur lama kosong tidak menahan simpan');
assert.strictEqual(wajib('2026-11-19', null, lamaTanpaFaktur), false, 'nilai null sama dengan kosong');
assert.strictEqual(wajib('2026-11-19', 'F-1', lamaTanpaFaktur), false, 'faktur boleh dilengkapi bila diisi');
// tanpa tanggal terima tidak ada kewajiban faktur
assert.strictEqual(wajib('', '', baru), false, 'tanpa tanggal terima tidak diwajibkan');
assert.strictEqual(wajib(undefined, undefined, baru), false, 'undefined aman');

// handler Simpan memakai fungsi itu, pesan tetap sama, cek inline lama sudah hilang
assert(view.includes("if (fakturWajib($('[name=tgl_terima]').val(), $('[name=no_faktur]').val(), cur.row)) { mfail('No faktur wajib diisi.'); return; }"), 'Simpan memanggil fakturWajib dengan baris aktif');
assert(!view.includes("!$.trim($('[name=no_faktur]').val())) { mfail("), 'cek inline lama (abaikan status simpan) sudah diganti');
// kolom terkunci dan kosong: tanpa tanda wajib, ada catatan
assert(view.includes("(L.faktur && !$.trim(r.no_faktur) ? '' : ' <b class=\"req\">*</b>')"), 'tanda * tidak tampil untuk faktur kosong terkunci');
assert(view.includes('No faktur kosong di Invoicing dan terkunci karena FU 1 sudah disimpan; follow up tetap bisa dilanjutkan.'), 'catatan faktur kosong terkunci');
console.log('Faktur client PASS');
