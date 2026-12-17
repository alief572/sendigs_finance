// Smoke test mockup Penghapusan Piutang. Jalankan: node specs/docs/penghapusan-piutang/smoke-test.js (set JSDOM_PATH bila jsdom tidak terpasang)
// Mengikuti test-case.md (TC-01..TC-16); dijalankan berurutan dari data awal.
const fs = require('fs'), path = require('path'), assert = require('assert');
const J = require(process.env.JSDOM_PATH || 'jsdom');
let checks = 0; const ok = (c, m) => { assert.ok(c, m); checks++; };
const errors = [];
const vc = new J.VirtualConsole().on('jsdomError', e => { if (!/scrollTo/.test(e.message)) errors.push(e.message); });
const dom = new J.JSDOM(fs.readFileSync(path.join(__dirname, 'index.html'), 'utf8'), {runScripts: 'dangerously', virtualConsole: vc});
const w = dom.window, d = w.document, $ = id => d.getElementById(id), q = s => d.querySelector(s), qa = s => [...d.querySelectorAll(s)];
const click = el => { assert.ok(el, 'elemen tidak ada'); el.dispatchEvent(new w.MouseEvent('click', {bubbles: true})); };
const setVal = (el, v, ev = 'change') => { assert.ok(el, 'input tidak ada'); el.value = v; el.dispatchEvent(new w.Event(ev, {bubbles: true})); };
const key = (el, k) => el.dispatchEvent(new w.KeyboardEvent('keydown', {key: k, bubbles: true}));
const OK = () => click($('dlgOk')), S = () => w.__S(), txt = id => $(id).textContent;
const role = r => setVal($('role'), r);
const nav = g => click(q(`.sidebar [data-go="${g}"]`));
const wo = no => S().wo.find(x => x.no === no), inv = no => S().inv.find(x => x.no === no);
const invRows = () => qa('#invT tbody tr[data-inv]').filter(tr => !tr.classList.contains('row-lock'));
const lockRows = () => qa('#invT tbody tr.row-lock[data-inv]');

ok(!errors.length, 'tanpa error: ' + errors.join('; '));
// TC-01 daftar
ok(qa('#woT tbody tr').length === 3, 'TC-01: 3 pengajuan');
ok(qa('#fSts option').slice(1).map(o => o.textContent).join('|') === 'Menunggu Approval|Perlu Revisi|Disetujui', 'TC-01: filter status 3 pilihan');
ok(txt('c_apv') === '1' && txt('c_rev') === '1', 'TC-01: badge Approval 1, Perlu Revisi 1');
ok(/7,215,000/.test(qa('#sumCards .sum-c')[0].textContent) && /1,260,000/.test(qa('#sumCards .sum-c')[1].textContent) && /7,770,000/.test(qa('#sumCards .sum-c')[2].textContent), 'TC-01: kartu per status');
ok(qa('.sidebar .sub a').some(a => /Penghapusan Piutang/.test(a.textContent) && a.closest('.item').textContent.includes('Finance')) && qa('.sidebar .sub a').some(a => /Approval Penghapusan Piutang/.test(a.textContent) && a.closest('.item').textContent.includes('Approval')), 'Menu di Finance dan Approval');
// TC-02 form baru
click($('btnNew'));
ok($('fTgl').value === '2026-12-17' && !$('fTgl').disabled && $('fCu').disabled && $('fCoa').disabled, 'TC-02: tanggal default hari ini, customer & COA menunggu company');
ok(/Pilih company dan customer dulu/.test(txt('invT')) && $('fQi').disabled, 'TC-02: tabel invoice menunggu customer, pencarian nonaktif');
setVal($('fCoSel'), '7');
ok(qa('#fCu option').length - 1 === 2 && qa('#fCoa option').length - 1 === 3, 'TC-02: company STM → 2 customer bersisa, 3 COA biaya STM');
// TC-03 cari / pilih
setVal($('fCu'), 'PT Prima Karya Mandiri');
ok(invRows().length === 4 && !invRows().some(tr => /VSB/.test(tr.textContent)), 'TC-03: 4 invoice STM, invoice VUCA customer yang sama tidak muncul (validasi company)');
setVal($('fQi'), '18', 'input');
ok(invRows().length === 4, 'TC-03: ketik tanpa Enter tidak memfilter');
click($('fCari'));
ok(invRows().length === 1 && /188\/STM\/2025/.test(invRows()[0].textContent), 'TC-03: Cari → 188/STM/2025');
click(invRows()[0]);
ok(txt('nSel') === '1' && qa('#chips .inv-chip').length === 1, 'TC-03: klik baris → terpilih, chip muncul');
setVal($('fQi'), '', 'input'); key($('fQi'), 'Enter');
ok(invRows().length === 4 && /101\/STM\/2025/.test(invRows()[0].textContent), 'TC-03: kosong + Enter → 4 invoice, tertua di atas');
ok(/10,000,000/.test(q('#invT tr[data-inv="2"]').textContent), 'TC-03: Sudah Dibayar 145/STM/2025 = 10,000,000');
click(q('#chips [data-rmi]'));
ok(txt('nSel') === '0', 'TC-03: × chip → terpilih 0');
// TC-04 kunci
setVal($('fCu'), 'PT Baja Nusantara');
ok(lockRows().length === 2 && /00002\/WO\/XII\/26/.test(txt('invT')) && lockRows().every(tr => q(`[data-ck="${tr.dataset.inv}"]`).disabled), 'TC-04: Baja Nusantara terkunci 00002/WO/XII/26');
setVal($('fCoSel'), '3'); setVal($('fCu'), 'PT Cahaya Industri Mandiri');
ok(lockRows().length === 2 && /00001\/WO\/XI\/26/.test(txt('invT')) && /Perlu Revisi/.test(txt('invT')), 'TC-04: Cahaya terkunci 00001/WO/XI/26 (Perlu Revisi)');
setVal($('fCoSel'), '4');
ok(!qa('#fCu option').some(o => o.textContent === 'PT Baja Nusantara'), 'TC-04: customer hanya dari company terpilih');
setVal($('fCu'), 'PT Anugerah Metrologi');
ok(invRows().length === 1 && /036\/VSB\/2025/.test(txt('invT')) && !/033\/VSB/.test(txt('invT')), 'TC-04: Anugerah hanya 036 (033 sisa 0)');
// TC-05 total & preview
setVal($('fCoSel'), '7'); setVal($('fCu'), 'PT Prima Karya Mandiri');
click(q('#invT tr[data-inv="1"]')); click(q('#invT tr[data-inv="2"]'));
ok($('fSave').disabled && /Pilih COA biaya/.test(txt('fWarn')), 'TC-05: tanpa COA tombol Ajukan nonaktif');
setVal($('fCoa'), '6101-99-01'); setVal($('fTgl'), '2026-12-10');
ok(!$('fSave').disabled && txt('nSel') === '2' && txt('fTot') === '7,760,000', 'TC-05: COA dipilih, total 7,760,000, keterangan/lampiran opsional');
const pj = qa('#jrT tbody tr').map(tr => [...tr.children].map(c => c.textContent.trim()));
ok(pj[0][0] === '10 Desember 2026' && pj[0][1] === '6101-99-01' && pj[0][5] === '7,760,000' && pj[1][1] === '1102-01-01' && pj[1][6] === '5,550,000' && pj[2][6] === '2,210,000' && txt('jrD') === txt('jrC'), 'TC-05: preview Dr COA biaya / Cr 1102-01-01 per invoice, balance');
// TC-06 lampiran + ajukan
click($('fAddFile')); click($('fAddFile')); click(q('#fFiles [data-rmf]'));
ok(qa('#fFiles .file-chip').length === 1, 'TC-06: 2 lampiran ditambah, 1 dihapus');
click($('fSave')); OK();
ok(wo('00003/WO/XII/26') && wo('00003/WO/XII/26').sts === 'PENDING' && !S().jur.some(j => j.no === '00003/WO/XII/26') && inv('101/STM/2025').saldo === 5550000, 'TC-06: 00003/WO/XII/26 Menunggu Approval, tanpa jurnal, saldo tetap');
// TC-07 terkunci
click($('btnNew')); setVal($('fCoSel'), '7'); setVal($('fCu'), 'PT Prima Karya Mandiri');
ok(lockRows().length === 2 && /00003\/WO\/XII\/26/.test(txt('invT')), 'TC-07: 101 & 145 terkunci oleh 00003/WO/XII/26');
// TC-08 revisi saat menunggu
nav('list'); click(q('#woT [data-rv="00003/WO/XII/26"]'));
ok($('fTgl').disabled && $('fCoSel').disabled && $('fCu').disabled && $('fTgl').value === '2026-12-10' && /Simpan Revisi/.test($('fSave').textContent) && txt('nSel') === '2', 'TC-08: revisi, tanggal/company/customer terkunci');
click(q('#chips [data-rmi="2"]')); click($('fSave')); OK();
ok(wo('00003/WO/XII/26').sts === 'PENDING' && wo('00003/WO/XII/26').det.length === 1, 'TC-08: Simpan Revisi → tetap Menunggu, 1 invoice');
click($('btnNew')); setVal($('fCoSel'), '7'); setVal($('fCu'), 'PT Prima Karya Mandiri');
ok(!q('#invT tr[data-inv="2"]').classList.contains('row-lock'), 'TC-08: 145 bisa dipilih lagi');
// TC-09 tidak bisa approve sendiri
nav('apv'); click(q('#apvT [data-rw="00003/WO/XII/26"]'));
ok($('ownWarn') && $('bApv').disabled && $('bRet').disabled, 'TC-09: pengaju tidak bisa approve / kembalikan');
// TC-10 kembalikan untuk revisi
role('apv'); nav('apv'); click(q('#apvT [data-rw="00002/WO/XII/26"]'));
click($('bRet'));
ok($('rjNote').classList.contains('err') && wo('00002/WO/XII/26').sts === 'PENDING', 'TC-10: tanpa alasan ditolak');
setVal($('rjNote'), 'Lampirkan bukti penagihan terbaru', 'input'); click($('bRet')); OK();
ok(wo('00002/WO/XII/26').sts === 'REVISI' && !q('#apvT tr[data-row="00002/WO/XII/26"]'), 'TC-10: Perlu Revisi, hilang dari antrean');
role('fin'); nav('list'); click($('btnNew')); setVal($('fCoSel'), '7'); setVal($('fCu'), 'PT Baja Nusantara');
ok(lockRows().length === 2, 'TC-10: invoice tetap dikunci saat Perlu Revisi');
// TC-11 ajukan ulang
nav('list'); click(q('#woT [data-rv="00001/WO/XI/26"]'));
ok($('revBanner') && /015\/SSC\/2025 masih bisa ditagih/.test(txt('revBanner')) && /Ajukan Ulang/.test($('fSave').textContent), 'TC-11: banner alasan + Ajukan Ulang');
click(q('#chips [data-rmi="9"]')); click($('fSave')); OK();
ok(wo('00001/WO/XI/26').sts === 'PENDING' && wo('00001/WO/XI/26').det.length === 1 && wo('00001/WO/XI/26').log.some(l => /diajukan ulang/.test(l[2])), 'TC-11: Menunggu, 1 invoice 150,000, riwayat');
// TC-12 approve
role('apv'); nav('apv'); click(q('#apvT [data-rw="00003/WO/XII/26"]')); click($('bApv')); OK(); OK();
const w3 = wo('00003/WO/XII/26'), j3 = S().jur.find(j => j.no === '00003/WO/XII/26');
ok(w3.sts === 'APPROVED' && w3.apvBy === 'approver' && /^\d{5}-AJV-XII-26$/.test(w3.jurNo), 'TC-12: Disetujui, nomor jurnal AJV');
ok(j3.jenis === 'Penghapusan Piutang' && j3.tgl === '2026-12-10' && j3.sts === 'pending' && j3.lines[0].coa === '6101-99-01' && j3.lines[0].d === 5550000 && j3.lines[1].coa === '1102-01-01' && j3.lines[1].c === 5550000, 'TC-12: jurnal Dr COA biaya / Cr 1102-01-01 5,550,000 tgl pengajuan, Pending');
ok(inv('101/STM/2025').saldo === 0, 'TC-12: saldo_piutang 101/STM/2025 = 0');
role('fin'); nav('list'); click($('btnNew')); setVal($('fCoSel'), '7'); setVal($('fCu'), 'PT Prima Karya Mandiri');
ok(!q('#invT tr[data-inv="1"]'), 'TC-12: 101 tidak muncul lagi');
// TC-13 tidak bisa revisi setelah disetujui
nav('list');
ok(!q('#woT [data-rv="00003/WO/XII/26"]') && q('#woT [data-vw="00003/WO/XII/26"]'), 'TC-13: aksi hanya View');
w.__go('list'); w.eval('openRevisi("00003/WO/XII/26")');
ok(/tidak bisa direvisi/.test(txt('dlgB')) && !$('pg-list').classList.contains('hidden'), 'TC-13: revisi langsung ditolak'); OK();
// TC-14 view + filter
click(q('#woT [data-vw="00003/WO/XII/26"]'));
ok(/Riwayat/.test(txt('dBody')) && qa('#detInv tbody tr').length === 1 && q('#detJ') && /close manual di Follow Up Piutang/.test(txt('dBody')), 'TC-14: detail invoice, jurnal, riwayat, catatan close manual');
nav('list'); setVal($('fBln'), '10');
ok(qa('#woT tbody tr').length === 1 && q('#woT tr[data-row="00001/WO/X/26"]') && /7,770,000/.test(qa('#sumCards .sum-c')[2].textContent), 'TC-14: filter Oktober');
setVal($('fBln'), ''); setVal($('fCo'), '3');
ok(qa('#woT tbody tr').length === 1 && q('#woT tr[data-row="00001/WO/XI/26"]'), 'TC-14: filter company SUSTAIN');
setVal($('fCo'), '');
// TC-15 Jurnal All tab Invoicing + filter kategori
nav('jur');
ok(q('#jaTabs .ja-tab.active').dataset.jt === 'INV' && qa('#jaT thead th').some(t => t.textContent === 'Kategori Transaksi'), 'TC-15: Jurnal All tab Invoicing + kolom Kategori');
ok(qa('#jaT tbody tr').length === 2, 'TC-15: 2 pending (invoice + penghapusan)');
setVal($('jaCat'), 'Penghapusan Piutang'); click($('jaApply'));
ok(qa('#jaT tbody tr').length === 1 && /00003\/WO\/XII\/26/.test(txt('jaT')), 'TC-15: filter Penghapusan Piutang');
click(q('#jaT [data-jdet]'));
ok(/Penghapusan Piutang/.test(txt('jmB')) && txt('jaLinesD') === txt('jaLinesC'), 'TC-15: detail jurnal balance');
click($('jmPost')); OK();
nav('jrep');
ok(qa('#jaT tbody tr').length === 2, 'TC-15: Report Jurnal All memuat jurnal yang sudah diposting');
// TC-16 kunci di Penerimaan Piutang
nav('rcv'); setVal($('rCo'), '7'); setVal($('rCu'), 'PT Baja Nusantara');
ok(qa('#rcvT tbody tr.row-lock').length === 2 && /sedang diajukan penghapusan \(00002\/WO\/XII\/26\)/.test(txt('rcvT')), 'TC-16: Penerimaan Piutang menolak invoice terkunci');
setVal($('rCu'), 'PT Prima Karya Mandiri');
ok(!q('#rcvT tbody tr.row-lock') && !/101\/STM/.test(txt('rcvT')), 'TC-16: invoice bebas bisa dipilih, 101 (sudah dihapus) tidak muncul');
// UX: gear, export excel, pilih semua, stepper
nav('list');
const g = q('#woT tr[data-row="00001/WO/XI/26"] [data-gear]');
click(g); ok(g.parentNode.classList.contains('on') && /Revisi/.test(g.parentNode.textContent), 'Gear: menu aksi terbuka (View, Revisi)');
click(d.body); ok(!g.parentNode.classList.contains('on'), 'Gear: tertutup saat klik di luar');
ok(qa('#woT tbody tr').every(tr => tr.querySelector('[data-gear]') && !tr.querySelector('td:last-child > .btn-info')), 'Semua aksi daftar memakai gear');
click($('btnXls'));
let X = w.__lastExport;
ok(X && X.rows.length === 2 && X.rows.every(r => /WO/.test(r[0])) && X.head[7] === 'Piutang Dihapus' && /diekspor/.test(txt('dlgB')), 'Export Excel: 2 baris invoice dari pengajuan Disetujui'); OK();
setVal($('fBln'), '10'); click($('btnXls')); X = w.__lastExport;
ok(X.rows.length === 1 && X.rows[0][0] === '00001/WO/X/26' && X.rows[0][7] === 7770000, 'Export Excel mengikuti filter (Oktober)'); OK();
setVal($('fBln'), ''); setVal($('fSts'), 'PENDING'); click($('btnXls'));
ok(w.__lastExport.rows.length === 0 && /Tidak ada pengajuan/.test(txt('dlgB')), 'Export Excel: filter Menunggu Approval → tidak ada data'); OK();
setVal($('fSts'), '');
click($('btnNew'));
ok(q('#fSteps .st.cur') && q('#fSteps .st.cur').textContent.startsWith('Company'), 'Stepper: langkah 1 aktif');
setVal($('fCoSel'), '7'); setVal($('fCu'), 'PT Prima Karya Mandiri');
click($('ckAll'));
ok(txt('nSel') === '3' && q('#fSteps .st.cur').textContent.startsWith('COA'), 'Pilih semua: 3 invoice bebas terpilih, stepper ke COA');
click($('ckAll')); ok(txt('nSel') === '0', 'Pilih semua lagi: batal pilih');
nav('apv');
ok(qa('#apvT tbody tr').every(tr => tr.querySelector('[data-gear]')) && q('#apvT [data-rw]'), 'Approval: aksi lewat gear');
// ringkasan & reset
click($('navSum')); ok(qa('#sumQ li').length === 9 && qa('#sumQ2 li').length === 3, 'Ringkasan: 9 keputusan, 3 konfirmasi');
click($('btnReset')); ok(S().wo.length === 3 && inv('101/STM/2025').saldo === 5550000, 'Reset data');
ok(!errors.length, 'tanpa error akhir: ' + errors.join('; '));
console.log('OK — ' + checks + ' pemeriksaan lulus.');
