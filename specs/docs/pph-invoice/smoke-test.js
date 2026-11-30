'use strict';
// Smoke test mockup to-be Bukti Potong PPh (PPH-R-03..13) + Request Payment (request-payment.html), tersambung lewat localStorage.
// Jalankan: node specs/docs/pph-invoice/smoke-test.js   (jsdom dari node_modules biasa, atau dari folder di env JSDOM_PATH)
const fs = require('fs'), path = require('path'), assert = require('assert');
let JSDOM;
try { ({JSDOM} = require(process.env.JSDOM_PATH || 'jsdom')); }
catch (e) { console.error('jsdom tidak ditemukan. Pasang: npm i jsdom, atau set JSDOM_PATH.'); process.exit(2); }
const read = f => fs.readFileSync(path.join(__dirname, f), 'utf8').replace(/<script src=[^>]*><\/script>/g, '').replace(/<link [^>]*>/g, '');
const HTML_PPH = read('index.html'), HTML_RP = read('request-payment.html');
const errors = []; let store = {}, W, doc;
// Buka halaman dengan isi localStorage dari halaman sebelumnya (dua mockup tersambung lewat localStorage).
function open(html, file) {
  const dom = new JSDOM(html, {url: 'http://localhost/' + file, runScripts: 'dangerously', pretendToBeVisual: true,
    beforeParse(w) { w.addEventListener('error', e => errors.push(file + ': ' + e.message)); w.print = () => { w.__printed = (w.__printed || 0) + 1; }; w.scrollTo = () => {}; Object.entries(store).forEach(([k, v]) => w.localStorage.setItem(k, v)); }});
  W = dom.window; doc = W.document; }
const keep = () => { store = {}; for (let i = 0; i < W.localStorage.length; i++) { const k = W.localStorage.key(i); store[k] = W.localStorage.getItem(k); } };
open(HTML_PPH, 'index.html');
const $ = id => doc.getElementById(id), q = s => doc.querySelector(s), qa = s => [...doc.querySelectorAll(s)];
const click = el => { assert.ok(el, 'elemen tidak ada'); el.dispatchEvent(new W.MouseEvent('click', {bubbles: true})); };
const setVal = (el, v, ev = 'input') => { assert.ok(el, 'input tidak ada'); el.value = v; el.dispatchEvent(new W.Event(ev, {bubbles: true})); };
const setFile = (el, name) => { Object.defineProperty(el, 'files', {value: [{name}], configurable: true}); el.dispatchEvent(new W.Event('change', {bubbles: true})); };
const flush = () => new Promise(r => setTimeout(r, 5));
let n = 0; const ok = (c, m) => { assert.ok(c, m); n++; };
const nav = p => click(q(`.sidebar [data-go="${p}"]`));
const dlgOn = () => $('dlg').classList.contains('on');
const closeDlg = async () => { click($('dlgOk')); await flush(); };
const pphRow = inv => qa('#pphT tbody tr').find(tr => tr.dataset.inv === inv);
const tab = t => click(q(`[data-ptab="${t}"]`));
const page = () => qa('.page').find(s => !s.classList.contains('hidden')).id.slice(3);

(async () => {
  const kb = $('konsepBody').textContent;
  ok(/Ringkasan Perubahan/.test(q('#pg-konsep h1').textContent) && /Penerimaan Piutang tidak diubah/.test(kb) && /dikembalikan ke client/.test(kb) && /Process to Request Payment/.test(kb) && !/Titip|Dipotong Client|Tidak Ada PPh|Bandingkan/.test(kb), 'Ringkasan: hanya menu Bukti Potong PPh, Penerimaan Piutang tidak diubah');
  ok(!$('pg-pp') && !q('.sidebar [data-go="pp"]') && /Penerimaan Piutang/.test(q('.sidebar').textContent), 'Tidak ada halaman Penerimaan Piutang di mockup (hanya nama menu di sidebar)');
  ok(!/Penerimaan Belum Teridentifikasi|Beban PPh Final|Piutang Dagang/.test(doc.body.textContent), 'Tidak ada jurnal penerimaan di mockup');

  // Data contoh: penerimaan yang sudah ada di sistem
  nav('pph'); ok(q('[data-ptab="POTONG"]').parentNode.classList.contains('active') && ['INV 281/STM/2026','INV 297/VSB/2026','INV 245/SSC/2026','INV 198/STM/2026'].every(pphRow) && qa('#pphT tbody tr[data-inv]').length === 4, 'Tab PPh Dipotong: 4 data contoh Menunggu Bukti Potong (Potong PPh 23)');
  ok(/PPh Final 0,5%/.test(pphRow('INV 297/VSB/2026').textContent), 'INV 297 UMKM berlabel PPh Final 0,5%');
  ok(/00058\/RKN-KRG\/XI\/26/.test(pphRow('INV 281/STM/2026').textContent) && !/\/PU\//.test(doc.body.innerHTML), 'Nomor penerimaan format sistem: nnnnn/RKN-KRG/<bulan romawi>/<yy>');
  // Filter Bulan + Tahun di setiap tab (PPH-R-14)
  const per = (m, y) => { setVal($('pThn'), y, 'change'); setVal($('pBln'), m, 'change'); };
  const nRows = sel => qa('#pphT tbody tr' + sel).length;
  ok([...$('pThn').options].map(o => o.value).join() === ',2026,2025' && $('pBln').options.length === 13, 'Filter Tahun (dari data) dan Bulan (12 bulan + Semua)');
  ok($('kBelum').textContent === '1,500,000.00' && $('kBp').textContent === '960,000.00' && /^1 invoice/.test($('kOld').textContent), 'Card tanpa filter: total semua');
  per('11', '2026'); ok(nRows('[data-inv]') === 3 && !pphRow('INV 198/STM/2026') && /Tanggal Penerimaan/.test($('pPerLbl').textContent), 'PPh Dipotong: November 2026 = 3 (berdasarkan tanggal penerimaan)');
  ok($('kBp').textContent === '740,000.00' && $('kBelum').textContent === '1,500,000.00' && /^0 invoice/.test($('kOld').textContent) && $('cnt_pot').textContent === '4', 'Card ikut filter November 2026 (badge tab tetap total)');
  per('10', '2026'); ok(nRows('[data-inv]') === 1 && pphRow('INV 198/STM/2026'), 'PPh Dipotong: Oktober 2026 = INV 198');
  ok($('kBp').textContent === '220,000.00' && $('kBelum').textContent === '0.00' && /^1 invoice/.test($('kOld').textContent), 'Card ikut filter Oktober 2026');
  per('', ''); setVal($('pCo'), 'VUCA', 'change'); ok($('kBp').textContent === '40,000.00' && $('kBelum').textContent === '100,000.00', 'Card ikut filter Company'); setVal($('pCo'), '', 'change'); per('10', '2026');
  tab('TIDAK'); ok(!$('pBln').closest('.hidden') && nRows('[data-inv]') === 0, 'PPh Tidak Dipotong: filter ada, Oktober 2026 kosong');
  per('11', '2026'); ok(nRows('[data-inv]') === 3, 'PPh Tidak Dipotong: November 2026 = 3');
  tab('REC'); per('10', '2026'); ok(nRows('[data-rec]') === 1 && /Tanggal Bukti Potong/.test($('pPerLbl').textContent), 'Bukti Potong Diterima: Oktober 2026 = 1 (tanggal bukti potong)');
  per('11', '2026'); ok(nRows('[data-rec]') === 0, 'Bukti Potong Diterima: November 2026 kosong');
  tab('HIST'); per('', '2025'); ok(nRows('[data-inv]') === 1 && !$('pBln').closest('.hidden') && /Tanggal Setor/.test($('pPerLbl').textContent), 'History: tahun 2025 = 1 (tanggal setor)');
  per('', ''); ok(nRows('[data-inv]') === 3, 'History: semua = 3');
  tab('POTONG'); ok(nRows('[data-inv]') === 4, 'Kosongkan filter: semua data kembali');
  tab('TIDAK'); ok(['INV 284/STM/2026','INV 290/VSB/2026','INV 233/STM/2026'].every(i => /Belum Diproses/.test(pphRow(i).textContent)), 'Tab PPh Tidak Dipotong: 3 data contoh Belum Diproses (Tidak potong PPh 23)');
  ok(/Request Payment/.test($('pphH').textContent), 'Tab PPh Tidak Dipotong: kolom Request Payment');
  ok(!pphRow('INV 284/STM/2026').querySelector('[data-bp]') && pphRow('INV 284/STM/2026').querySelector('[data-rp]'), 'Belum dikembalikan: aksi Process to Request Payment, belum ada Input Bukti Potong');
  click(pphRow('INV 284/STM/2026').querySelector('[data-rp]'));
  ok(/Process to Request Payment/.test($('dlgT').textContent) && $('kAmt').value === '800,000.00' && /Tidak potong PPh 23/.test($('dlgB').textContent), 'Modal Process to Request Payment, nominal = PPh, penerimaan Tidak potong PPh 23');
  let jv = $('kJvT').textContent;
  ok(/\(tanggal Payment\)/.test(jv) && /1106-01-02/.test(jv) && /dipilih saat Payment/.test(jv) && !/1101-02|Bank BCA|Bank OCBC/.test(jv), 'Preview jurnal (terbentuk saat Payment): Dr PPh 23 Disetor / Cr Bank pembayar (dipilih saat Payment)');
  setVal($('kBank'), 'BCA'); setVal($('kRek'), '12ab');
  ok(/harus angka/.test($('kBan').textContent), 'No. rekening harus angka');
  setVal($('kRek'), '5260123456'); ok(/surat permintaan/.test($('kBan').textContent), 'Surat permintaan client wajib');
  click($('dlgOk')); ok(dlgOn() && /surat permintaan/.test($('dlgErr').textContent), 'Tidak bisa diproses tanpa surat');
  setFile($('kFile'), 'surat-request-arwana.pdf');
  click($('dlgOk')); await flush(); ok(/KPPH\/2026\/11\/0001/.test($('dlgB').textContent) && /Request Payment/.test($('dlgB').textContent), 'Dokumen pengembalian KPPH/2026/11/0001 masuk Request Payment'); await closeDlg();
  ok(/Proses Request Payment/.test(pphRow('INV 284/STM/2026').textContent) && /KPPH\/2026\/11\/0001/.test(pphRow('INV 284/STM/2026').textContent) && !pphRow('INV 284/STM/2026').querySelector('[data-bp]'), 'Status Proses Request Payment, belum bisa input bukti potong');
  ok(/Di Request Payment/.test(q('#pphT [data-stage]').textContent) && q('#pphT [data-rplink]').getAttribute('href') === 'request-payment.html#req', 'Tahap: Di Request Payment, aksi Buka Request Payment');
  nav('jur'); ok(!/KPPH/.test($('jurT').textContent), 'Belum ada jurnal sebelum Payment');
  keep();

  // ===== Request Payment (salinan mockup Request Payment terbaru + kategori Pengembalian PPh) =====
  open(HTML_RP, 'request-payment.html');
  ok(W.eval("(()=>{const d=doc('KPPH/2026/11/0001');return d&&d.kat==='Pengembalian PPh'&&d.dpp===800000&&d.coa==='1106-01-02'&&tax(d).net===800000&&d.supp==='PT ARWANA CITRAMULIA TBK';})()"), 'KPPH/2026/11/0001 otomatis di Request Payment: kategori Pengembalian PPh, 800.000, tanpa PPN/PPh');
  ok(W.eval("docRek(doc('KPPH/2026/11/0001')).no") === '5260123456' && /surat-request-arwana\.pdf/.test(W.eval("doc('KPPH/2026/11/0001').lamp.join()")), 'Rekening tujuan dari isian rekening client, lampiran surat permintaan');
  ok(/Pengembalian PPh/.test($('pphLegend').textContent), 'Catatan kategori Pengembalian PPh tampil');
  setVal($('fKat'), 'Pengembalian PPh', 'change'); click($('rpFilter')); ok(qa('#table_rp tbody tr').length === 1, 'Filter kategori Pengembalian PPh');
  { const c = q('[data-sel="KPPH/2026/11/0001"]'); c.checked = true; c.dispatchEvent(new W.Event('change', {bubbles: true})); }
  click($('rpAtur')); click($('aturOk')); click($('dlgOk')); await flush(); click($('dlgOk'));
  const pgj = W.eval("S.pgjs.find(p=>p.transfers.some(t=>t.items.includes('KPPH/2026/11/0001'))).no");
  keep(); open(HTML_PPH, 'index.html#pph-tidak');
  ok(new RegExp('Approval ' + pgj).test(pphRow('INV 284/STM/2026').textContent), 'Bukti Potong PPh membaca tahap Approval ' + pgj);
  keep(); open(HTML_RP, 'request-payment.html#apv');
  click(q(`[data-open="${pgj}"]`)); click($('adSave')); click($('dlgOk')); await flush(); click($('dlgOk'));
  click(q('.sidebar [data-go="pay"]')); click($('payChoose')); setVal($('jenisPay'), '2'); click($('dlgOk')); await flush();
  { const c = qa('#plT .check_payment').find(c => c.value === pgj + '/T1'); c.checked = true; c.dispatchEvent(new W.Event('change', {bubbles: true})); }
  click($('plProses'));
  ok(/\(pilih bank\)/.test($('pfJ').textContent), 'Form Payment: bank pembayar baru dipilih di sini');
  setVal($('pfBank'), 'BCA', 'change');
  Object.defineProperty($('pfFile'), 'files', {value: [{name: 'bukti-trf-arwana.pdf'}], configurable: true}); $('pfFile').dispatchEvent(new W.Event('change'));
  ok(/1106-01-02/.test($('pfJ').textContent) && /PPh 23 Disetor/.test($('pfJ').textContent) && /1101-02-09/.test($('pfJ').textContent) && /800,000/.test($('pfJ').textContent), 'Jurnal Payment: Dr PPh 23 Disetor 1106-01-02 800.000 / Cr Bank STM 1101-02-09');
  const bk = W.eval('U.pay.form.bk'); click($('pfSave')); click($('dlgOk')); await flush(); click($('dlgOk'));
  keep();

  // ===== Kembali ke Bukti Potong PPh =====
  open(HTML_PPH, 'index.html#pph-tidak');
  ok(!pphRow('INV 284/STM/2026'), 'Setelah Payment: keluar dari tab Tidak Dipotong');
  tab('POTONG'); ok(/Menunggu Bukti Potong/.test(pphRow('INV 284/STM/2026').textContent) && /Dikembalikan KPPH/.test(pphRow('INV 284/STM/2026').textContent) && pphRow('INV 284/STM/2026').querySelector('[data-bp]'), 'Masuk tab PPh Dipotong: Menunggu Bukti Potong, label Dikembalikan');
  nav('jur'); ok(new RegExp(bk).test($('jurT').textContent) && /Payment \(pengembalian PPh\)/.test($('jurT').textContent), 'Jurnal Payment ' + bk + ' dari Request Payment masuk Jurnal PPh'); nav('pph'); tab('POTONG');

  // Bukti potong (tanpa jurnal)
  click(pphRow('INV 284/STM/2026').querySelector('[data-bp]'));
  ok($('bNpwp').value === '0013.3456.7890.0510' && !$('bMasa') && !/Masa Pajak/.test($('dlgB').textContent), 'Input Bukti Potong tanpa Masa Pajak; NPWP terisi dari master customer');
  setVal($('bNo'), '2600211001'); setVal($('bTgl'), '2026-11-26'); setVal($('bVal'), '750000');
  ok(/berbeda/.test($('bBan').textContent) && $('bBan').classList.contains('alert-danger'), 'Nilai bukti potong beda dari sistem: ditolak');
  setVal($('bVal'), '800000'); setFile($('bFile'), 'bupot-arwana.pdf');
  ok(!$('bJvT') && !q('#dlgB .ja-lines') && /Tanpa jurnal/.test($('bNoJv').textContent), 'Input bukti potong tanpa preview jurnal');
  click($('dlgOk')); await flush(); ok(/BPT\/2026\/11\/0002/.test($('dlgB').textContent), 'Bukti potong tersimpan'); await closeDlg();
  ok(!pphRow('INV 284/STM/2026'), 'Selesai: hilang dari filter Belum Selesai');
  click(pphRow('INV 281/STM/2026').querySelector('[data-bp]'));
  setVal($('bNo'), '2600211001'); ok(/customer lain/.test($('bBan').textContent), 'No bukti potong customer lain ditolak'); click($('dlgNo'));
  ok(/age-old/.test(pphRow('INV 198/STM/2026').innerHTML), 'Umur > 30 hari merah');
  click(pphRow('INV 198/STM/2026').querySelector('[data-bp]'));
  setVal($('bNo'), '2600199001'); setVal($('bVal'), '220000'); setFile($('bFile'), 'bupot-asahi.pdf');
  click($('dlgOk')); await flush(); await closeDlg();

  // Record Bukti Potong Diterima: view + print
  tab('REC');
  ok(!/Masa Pajak/.test($('pphH').textContent), 'Bukti Potong Diterima tanpa kolom Masa Pajak');
  ok(qa('#pphT tbody tr[data-rec]').length === 3 && /No\. Bukti Potong/.test($('pphH').textContent) && $('recTot').textContent === '1,220,000.00', 'Tab Bukti Potong Diterima: 3 record, total 1.220.000');
  const r284 = qa('#pphT tbody tr[data-rec]').find(tr => /INV 284/.test(tr.textContent));
  click(r284.querySelector('[data-rv]'));
  ok(/Record Bukti Potong PPh 23/.test($('dlgB').textContent) && /2600211001/.test($('dlgB').textContent) && /Pengembalian ke client/.test($('dlgB').textContent) && !q('#dlgB .ja-lines'), 'View: detail bukti potong + pengembalian, tanpa tabel jurnal'); click($('dlgOk'));
  click(r284.querySelector('[data-rpr]'));
  ok(W.__printed === 1 && /2600211001/.test($('printArea').textContent) && /Dicetak/.test($('printArea').textContent), 'Print: isi record dicetak');
  ok(/Lampiran: File Bukti Potong/.test($('printAtt').textContent) && /bupot-arwana\.pdf/.test($('printAtt').textContent) && /page-break-before/.test($('printAtt').getAttribute('style')), 'Print: file bukti potong ikut dicetak (halaman lampiran setelah record)');
  setVal($('pQ'), 'asahi'); ok(qa('#pphT tbody tr[data-rec]').length === 1, 'Search di record'); setVal($('pQ'), '');

  // Filter company + detail
  tab('POTONG'); setVal($('pCo'), 'SUSTAIN', 'change'); ok(qa('#pphT tbody tr[data-inv]').length === 1 && pphRow('INV 245/SSC/2026'), 'Filter company'); setVal($('pCo'), '', 'change');
  setVal($('pSt'), 'SELESAI', 'change'); click(pphRow('INV 284/STM/2026').querySelector('[data-det]'));
  ok(/Penerimaan 00059/.test($('detBody').textContent) && /tidak diubah/.test($('detBody').textContent) && /Pengembalian ke Client KPPH/.test($('detBody').textContent) && /Bukti Potong BPT/.test($('detBody').textContent) && qa('#detBody .ja-lines').length === 1, 'Detail: penerimaan (tanpa jurnal), pengembalian (jurnal Payment), bukti potong (tanpa jurnal)');
  click($('detBack')); setVal($('pSt'), 'OPEN', 'change');

  // PPh Final UMKM
  click(pphRow('INV 297/VSB/2026').querySelector('[data-bp]'));
  ok(/PPh Final 0,5%/.test($('dlgT').textContent), 'Input Bukti Potong PPh Final 0,5%');
  setVal($('bNo'), '2600300777'); setVal($('bVal'), '40000'); setFile($('bFile'), 'bupot-kai.pdf');
  ok(!$('bJvT') && /Siap diproses/.test($('bBan').textContent), 'Bukti potong UMKM tanpa jurnal');
  click($('dlgOk')); await flush(); await closeDlg();

  // Penerimaan Tidak potong yang client-nya tidak minta pengembalian tetap Belum Diproses
  // Close (alasan wajib) untuk Tidak potong PPh 23 yang tidak diproses pengembalian
  tab('TIDAK'); ok(pphRow('INV 290/VSB/2026').querySelector('[data-close]') && pphRow('INV 290/VSB/2026').querySelector('[data-rp]'), 'Belum Diproses: aksi Close dan Process to Request Payment');
  click(pphRow('INV 290/VSB/2026').querySelector('[data-close]'));
  ok(/Close/.test($('dlgT').textContent) && $('cAlasan'), 'Modal Close dengan isian Alasan');
  click($('dlgOk')); ok(dlgOn() && /alasan/i.test($('dlgErr').textContent), 'Close tanpa alasan ditolak');
  setVal($('cAlasan'), 'Client bukan pemotong PPh 23, tidak ada permintaan pengembalian');
  click($('dlgOk')); await flush(); ok(/Closed/.test($('dlgB').textContent), 'Close tersimpan'); await closeDlg();
  ok(!pphRow('INV 290/VSB/2026') && $('cnt_tid').textContent === '1' && $('kBelum').textContent === '600,000.00', 'Closed hilang dari Belum Selesai; badge dan card berkurang');
  setVal($('pSt'), 'CLOSED', 'change');
  ok(qa('#pphT tbody tr[data-inv]').length === 1 && /Closed/.test(pphRow('INV 290/VSB/2026').textContent) && /bukan pemotong/.test(q('#pphT [data-reason]').textContent) && !pphRow('INV 290/VSB/2026').querySelector('[data-rp],[data-close]'), 'Filter Closed: alasan tampil, tanpa aksi Process / Close');
  click(pphRow('INV 290/VSB/2026').querySelector('[data-det]'));
  ok(/Closed/.test($('detBody').textContent) && /Alasan: Client bukan pemotong/.test($('detBody').textContent) && !q('#detBody .ja-lines'), 'Detail Closed: tanggal, user, alasan, tanpa jurnal');
  click($('detBack')); setVal($('pSt'), 'OPEN', 'change');
  ok(/Belum Diproses/.test(pphRow('INV 233/STM/2026').textContent), 'INV 233 (HEINZ) tetap Belum Diproses');

  // History
  tab('HIST');
  ok(qa('#pphT tbody tr').length === 3 && /Nilai Setor/.test($('pphH').textContent) && $('pStWrap').classList.contains('hidden'), 'Tab History: 3 data menu lama, read-only');
  ok(!q('.sidebar [data-go="old"]'), 'Menu lama Penerimaan PPH 23 tidak ada lagi di sidebar');

  ok(!/PPh 23 Invoice|PPh 23 Dipotong|PPh 23 Tidak Dipotong/.test(doc.body.textContent) && /Bukti Potong PPh/.test(q('.sidebar').textContent) && !/PPh Invoice/.test(doc.body.textContent) && doc.title === 'Bukti Potong PPh', 'Menu bernama Bukti Potong PPh (bukan PPh Invoice / PPh 23)');
  ok(!/Hutang Pengembalian|Titipan|Simulasi Payment/.test(doc.body.innerHTML), 'Tidak ada akun Hutang Pengembalian / Titipan');
  nav('jur'); ok(qa('#jurT tbody tr').length === 1 && /Payment \(pengembalian PPh\)/.test($('jurT').textContent), 'Jurnal: hanya 1 jurnal Payment pengembalian (bukti potong tanpa jurnal)');
  click($('btnReset')); click($('dlgOk')); await flush(); nav('pph'); ok($('cnt_pot').textContent === '4' && $('cnt_tid').textContent === '3', 'Reset data');
  ok(!errors.length, 'Tidak ada error JS: ' + errors.join('; '));
  console.log(`OK — ${n} pemeriksaan lulus.`);
})().catch(e => { console.error('GAGAL:', e.message); process.exit(1); });
