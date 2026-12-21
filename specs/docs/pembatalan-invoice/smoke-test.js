// Smoke test mockup Pembatalan Invoice. Jalankan: node specs/docs/pembatalan-invoice/smoke-test.js (set JSDOM_PATH bila jsdom tidak terpasang)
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
const OK = () => click($('dlgOk')), S = () => w.__S(), txt = id => $(id).textContent, dlg = () => $('dlg').classList.contains('on') ? txt('dlgB') : '';
const role = r => setVal($('role'), r);
const nav = g => click(q(`.sidebar [data-go="${g}"]`));
const pb = no => S().pb.find(x => x.no === no), inv = no => S().inv.find(x => x.no === no);
const pickRows = () => qa('#invT tbody tr[data-inv]').filter(tr => !tr.classList.contains('row-lock'));
const lockRows = () => qa('#invT tbody tr.row-lock[data-inv]');
const pick = id => click(q(`#invT tr[data-inv="${id}"]`));
const rows = id => qa(`#${id} tbody tr`).map(tr => [...tr.children].map(c => c.textContent.trim()));
const cust = c => setVal($('fCu'), c);
const fill = () => { setVal($('fAls'), 'Client minta termin digeser', 'input'); click(q('[data-addf="f1"]')); click(q('[data-addf="f2"]')); };

ok(!errors.length, 'tanpa error: ' + errors.join('; '));
// TC-01 daftar
ok(qa('#pbT tbody tr').length === 3, 'TC-01: 3 pengajuan');
ok(qa('#sumCards .sum-c').map(c => c.querySelector('.sc-n').textContent).join('|') === '1|1|1', 'TC-01: kartu Menunggu/Ditolak/Disetujui = 1/1/1');
ok(txt('c_apv') === '1' && txt('c_rej') === '1', 'TC-01: badge Approval 1, Ditolak 1');
ok(qa('.sidebar .sub a').some(a => /Pengajuan Pembatalan Invoice/.test(a.textContent)) && qa('.sidebar .sub a').some(a => /Approval Pembatalan Invoice/.test(a.textContent)), 'TC-01: 2 menu baru');
ok(qa('#pbT tbody tr').every(tr => tr.querySelector('[data-gear]')), 'TC-01: setiap baris aksi lewat gear');
click(q('#pbT tr[data-row="PB-2612-002"] [data-gear]'));
ok(q('#pbT tr[data-row="PB-2612-002"] .gear').classList.contains('on') && q('#pbT tr[data-row="PB-2612-002"] [data-re]') && !q('#pbT tr[data-row="PB-2612-001"] [data-re]'), 'TC-01: gear Ditolak berisi Ajukan Ulang, Menunggu tidak');
click(q('#sumCards [data-sc="REJECTED"]'));
ok(qa('#pbT tbody tr').length === 1 && /PB-2612-002/.test(txt('pbT')), 'TC-01: klik kartu Ditolak menyaring');
click(q('#sumCards [data-sc="REJECTED"]'));
setVal($('fJn'), 'N');
ok(qa('#pbT tbody tr').length === 1, 'TC-01: filter jenis Non Konsultasi → 1');
setVal($('fJn'), '');
// TC-02 pilih customer dulu
click($('btnNew'));
ok(!$('invT') && $('cuEmpty'), 'TC-02: daftar invoice belum tampil sebelum customer dipilih');
ok(qa('#fCu option').length - 1 === 6 && !qa('#fCu option').some(o => /Mitra Uji/.test(o.textContent)), 'TC-02: 6 customer punya invoice belum dibayar (Mitra Uji tidak)');
ok(/PT Baja Nusantara \(1 invoice, 1 terkunci\)/.test(txt('fCu')) && /PT Global Inspeksi \(0 invoice, 1 terkunci\)/.test(txt('fCu')), 'TC-02: jumlah invoice & terkunci per customer');
cust('PT Prima Karya Mandiri');
ok(pickRows().length === 1 && lockRows().length === 0 && !/0377/.test(txt('invT')) && /1 invoice customer ini tidak tampil/.test(txt('paidNote')), 'TC-02: Prima → 0412 saja, 0377 (lunas) disembunyikan');
cust('PT Baja Nusantara');
ok(pickRows().length === 1 && lockRows().length === 1 && /Pernah ditolak di PB-2612-002/.test(txt('invT')), 'TC-02: Baja → 0431 + 0399 terkunci (pernah ditolak)');
cust('PT Global Inspeksi');
ok(pickRows().length === 0 && /Sedang diajukan di PB-2612-001/.test(txt('invT')), 'TC-02: Global → hanya invoice terkunci');
// TC-03 filter & cari dalam customer
cust('PT Baja Nusantara');
click(q('#jnChips [data-jn="N"]'));
ok(pickRows().length === 0 && lockRows().length === 1, 'TC-03: chip Non Konsultasi → 0399 terkunci saja');
click(q('#jnChips [data-jn=""]'));
setVal($('fQi'), '0431', 'input');
ok(lockRows().length === 1, 'TC-03: ketik tanpa Enter tidak memfilter');
key($('fQi'), 'Enter');
ok(pickRows().length === 1 && lockRows().length === 0, 'TC-03: cari 0431 + Enter → 1 invoice');
// TC-04 validasi wajib
cust('PT Prima Karya Mandiri');
pick(1);
ok($('invCard') && /INV\/STM\/2026\/0412/.test(txt('invCard')) && /11,100,000/.test(txt('invCard')) && /SPK-2026-0088/.test(txt('invCard')), 'TC-04: kartu invoice + SPK/termin');
ok(/Alasan pembatalan/.test(txt('fMiss')) && /Bukti komunikasi/.test(txt('fMiss')) && /Faktur pajak/.test(txt('fMiss')) && /Pindah ke bulan/.test(txt('fMiss')), 'TC-04: daftar belum lengkap');
click($('fSave'));
ok(/Belum lengkap/.test(dlg()) && $('fAls').classList.contains('err') && $('up_f1').classList.contains('err') && $('fBulan').classList.contains('err'), 'TC-04: Ajukan tanpa isi → ditolak, field merah');
OK();
// TC-05 isi + preview PKP
fill(); setVal($('fBulan'), '2027-01');
ok(/Siap diajukan/.test(txt('fMiss')) && $('fTglJ').value === '2026-12-17', 'TC-05: lengkap, tanggal jurnal default hari ini');
ok(/05-11-2026/.test(txt('fBody')) && /bulan Januari 2027/.test(txt('fBody')) && !/01-01-2027/.test(txt('fBody')), 'TC-05 (PB-R-04): actual plan tagih 05-11-2026 → bulan Januari 2027 (tanpa tanggal)');
ok(/terkunci/.test(txt('impact')) && /hangus/.test(txt('impact')) && /nomor invoice baru/.test(txt('impact')), 'PB-R-04: dampak: invoice dikunci selama menunggu approval, nomor hangus, penagihan ulang nomor baru');
setVal($('fTglJ'), '2026-12-16');
let r = rows('jrT');
ok(r.length === 3 && r[0][1] === '(COA belum ada)' && r[0][2] === 'Retur Penjualan' && r[0][4] === '10,000,000' && r[1][1] === '2104-01-07' && r[1][4] === '1,100,000' && r[2][1] === '1102-01-01' && r[2][5] === '11,100,000' && r[0][0] === '16-12-2026', 'TC-05: jurnal retur PKP Dr Retur / Dr Hutang PPN / Cr Piutang, tgl jurnal');
ok(txt('jrTD') === txt('jrTC') && rows('jiT').length === 3 && rows('jiT')[2][1] === '4101-01-01', 'TC-05: balance; jurnal asal penjualan 4101-01-01');
click(q('[data-addf="f1"]')); click(q('[data-addf="f2"]'));
ok(qa('#fl_f1 .fn').length === 2 && qa('#fl_f2 .fn').length === 2, 'TC-05: tiap lampiran bisa lebih dari 1 file');
click(q('[data-rmf="f2:1"]')); click(q('[data-rmf="f2:0"]'));
ok(/Faktur pajak/.test(txt('fMiss')) && qa('#fl_f2 .fn').length === 0, 'TC-05: hapus semua faktur → belum lengkap lagi');
click(q('[data-addf="f2"]'));
// TC-06 ajukan
click($('fSave'));
ok(/Ajukan pembatalan invoice/.test(dlg()), 'TC-06: konfirmasi sebelum kirim');
OK();
ok(pb('PB-2612-003') && pb('PB-2612-003').sts === 'PENDING' && pb('PB-2612-003').bulan === '2027-01' && pb('PB-2612-003').f1.length === 2 && pb('PB-2612-003').f2.length === 1 && inv('INV/STM/2026/0412').sts === 'AKTIF' && !S().jur.some(j => j.no === 'PB-2612-003'), 'TC-06: PB-2612-003 Menunggu, invoice belum berubah, tanpa jurnal');
OK();
ok(txt('c_apv') === '2', 'TC-06: badge approval 2');
// TC-07 WAPU, TC-08 Non-PKP, TC-09 Produk
click($('btnNew')); cust('PT Prima Karya Mandiri');
ok(lockRows().some(tr => tr.dataset.inv === '1'), 'TC-07: 0412 terkunci oleh PB-2612-003');
cust('PT Baja Nusantara'); pick(2); r = rows('jrT');
ok(r.length === 4 && r[0][1] === '(COA belum ada)' && r[0][4] === '25,000,000' && r[1][1] === '2104-01-09' && r[1][4] === '2,750,000' && r[2][1] === '1102-01-01' && r[2][5] === '25,000,000' && r[3][1] === '1105-02-01' && r[3][5] === '2,750,000', 'TC-07: WAPU Dr Retur / Dr Hutang PPN WAPU / Cr Piutang / Cr Uang Muka PPN WAPU');
cust('PT Anugerah Metrologi'); pick(3); r = rows('jrT');
ok(r.length === 2 && r[0][4] === '8,000,000' && r[1][1] === '1102-01-01' && r[1][5] === '8,000,000', 'TC-08: Non-PKP Dr Retur / Cr Piutang');
cust('PT Sinar Kalibrasi Teknik'); pick(5);
ok($('fBulanNa') && !$('fBulan') && /PNK-2026-0031/.test(txt('fBulanNa')) && /In House Training/.test(txt('invCard')), 'TC-09: Non Konsultasi → pindah bulan tidak berlaku, info penawaran');
fill();
ok(/Siap diajukan/.test(txt('fMiss')) && rows('jrT')[0][1] === '(COA belum ada)' && rows('jiT')[2][1] === '4101-02-01', 'TC-09: non konsultasi lengkap tanpa bulan; penjualan In House Training 4101-02-01 → retur');
click(q('#fBody [data-back]'));
ok(!pb('PB-2612-004'), 'TC-09: Batal → tidak tersimpan');
// TC-10 approve
role('apv');
ok(q('#pg-apv:not(.hidden)') && qa('#apvT tbody tr').length === 2 && qa('#apvT tbody tr').every(tr => tr.querySelector('[data-gear]')), 'TC-10: Direktur → 2 menunggu, aksi gear');
ok(/Direktur/.test(q('#role option[value="apv"]').textContent) && qa('#apvT tbody tr').every(tr => /Terkunci untuk penerimaan/.test(tr.textContent)), 'PB-R-04: approver = Direktur; invoice yang menunggu approval bertanda terkunci untuk penerimaan');
click(q('#apvT [data-rw="PB-2612-003"]'));
ok(/Review PB-2612-003/.test(txt('dTitle')) && rows('detJ').length === 3 && /05-11-2026/.test(txt('detMove')) && /Januari 2027/.test(txt('detMove')), 'TC-10: review tampil jurnal & pindah bulan');
ok(qa('#detAtt [data-pv]').length === 3, 'TC-10: 3 lampiran tampil');
click(qa('#detAtt [data-pv]')[1]);
ok($('pv').classList.contains('on') && /bukti|faktur/.test(txt('pvN')), 'TC-10: pratinjau lampiran');
click($('pvClose'));
click($('bRej'));
ok(/Alasan wajib/.test(dlg()) && $('rjNote').classList.contains('err') && pb('PB-2612-003').sts === 'PENDING', 'TC-10: Tolak tanpa alasan ditolak');
OK();
click($('bApv')); OK();
const i1 = inv('INV/STM/2026/0412'), p1 = S().plan.find(x => x.id === 1), j1 = S().jur.find(j => j.no === 'PB-2612-003');
ok(i1.sts === 'BATAL' && p1.inv === null && p1.tgl === '2027-01-01' && pb('PB-2612-003').sts === 'APPROVED', 'TC-10: invoice batal, plan tagih bulan Januari 2027 Uninvoiced');
ok(j1 && j1.noJ === '00212-AJV-XII-26' && j1.tgl === '2026-12-16' && j1.sts === 'pending' && j1.jenis === 'Pembatalan Invoice', 'TC-10: jurnal 00212-AJV-XII-26 Pending, tanggal jurnal retur');
OK();
nav('tagih');
ok(/Uninvoiced/.test(q('#tgT tr[data-row="SPK-2026-0088|Termin 2 (40%)"]').textContent) && /Bulan Januari 2027/.test(q('#tgT tr[data-row="SPK-2026-0088|Termin 2 (40%)"]').textContent) && /PB-2612-003/.test(q('#tgT tr[data-row="SPK-2026-0088|Termin 2 (40%)"]').textContent) && /hangus/.test(q('#tgT tr[data-row="SPK-2026-0088|Termin 2 (40%)"]').textContent), 'TC-10: Daftar Tagihan → Uninvoiced, bulan Januari 2027 (tanpa tanggal), catatan PB + nomor hangus');
// TC-11 tolak lalu ajukan ulang
nav('apv'); click(q('#apvT [data-rw="PB-2612-001"]'));
setVal($('rjNote'), 'Bukti komunikasi belum ada persetujuan client', 'input'); click($('bRej')); OK(); OK();
ok(pb('PB-2612-001').sts === 'REJECTED' && /persetujuan client/.test(pb('PB-2612-001').note), 'TC-11: ditolak dengan alasan');
role('fin');
click(q('#pbT [data-re="PB-2612-001"]'));
ok($('rejBanner') && /persetujuan client/.test(txt('rejBanner')) && !$('invT') && !$('fCu') && /INV\/STM\/2026\/0420/.test(txt('invCard')) && /Ajukan Ulang/.test($('fSave').textContent), 'TC-11: form Ajukan Ulang, banner, invoice tetap');
ok(qa('#fl_f1 .fn').length === 2, 'TC-11: lampiran lama ikut');
click(q('[data-addf="f1"]')); click($('fSave')); OK(); OK();
ok(pb('PB-2612-001').sts === 'PENDING' && pb('PB-2612-001').f1.length === 3 && pb('PB-2612-001').note === '' && /Diajukan ulang/.test(pb('PB-2612-001').log.slice(-1)[0][2]) && S().pb.length === 4, 'TC-11: nomor sama, Menunggu lagi, riwayat tercatat');
// TC-12 approve diblok bila invoice sudah ada penerimaan
S().inv.find(x => x.id === 9).bayar = 1000000;
role('apv'); click(q('#apvT [data-rw="PB-2612-001"]'));
ok($('paidWarn'), 'TC-12: peringatan sudah ada penerimaan');
click($('bApv'));
ok(/Approve ditolak/.test(dlg()) && pb('PB-2612-001').sts === 'PENDING' && inv('INV/STM/2026/0420').sts === 'AKTIF', 'TC-12: approve ditolak, data tidak berubah');
OK(); S().inv.find(x => x.id === 9).bayar = 0;
// TC-13 non konsultasi: ajukan ulang PB-2612-002 lalu approve → penawaran bisa diinvoice lagi
role('fin'); nav('list'); click(q('#pbT [data-vw="PB-2612-002"]'));
ok(/Ditolak/.test(txt('dBody')) && $('dUlang') && /dibuka lagi otomatis/.test(txt('detMove')), 'TC-13: detail Ditolak ada tombol Ajukan Ulang; penawaran Close akan dibuka lagi otomatis (PB-R-05)');
click($('dUlang')); click(q('[data-rmf="f2:0"]')); click(q('[data-addf="f2"]')); click($('fSave')); OK(); OK();
role('apv'); click(q('#apvT [data-rw="PB-2612-002"]')); click($('bApv')); OK(); OK();
ok(inv('INV/STM/2026/0399').sts === 'BATAL' && S().pnw.find(x => x.id === 3).inv === null && pb('PB-2612-002').bulan === '', 'TC-13: non konsultasi batal, penawaran bisa diinvoice lagi, tanpa pindah bulan');
ok(S().pnw.find(x => x.id === 3).close === 0 && /dibuka lagi otomatis/.test(S().pnw.find(x => x.id === 3).hist.slice(-1)[0][1]), 'PB-R-05: penawaran PNK-2026-0027 yang sudah Close dibuka lagi otomatis saat pembatalan disetujui');
nav('tagih'); click(q('#tgTabs li[data-t="N"]'));
ok(/Uninvoiced/.test(q('#tgT tr[data-row="PNK-2026-0027"]').textContent) && !/Close/.test(q('#tgT tr[data-row="PNK-2026-0027"] td:nth-child(6)').textContent), 'TC-13: tab Non Konsultasi → Uninvoiced, tidak Close lagi');
// TC-14 riwayat approval
nav('apv'); click(q('#apvTabs li[data-t="done"]'));
ok(qa('#apvT tbody tr').length === 3 && !q('#apvT [data-rw]'), 'TC-14: Riwayat 3, tanpa Review');
click(q('#apvT [data-jv="PB-2612-003"]'));
ok($('jm').classList.contains('on') && rows('jaLines').length === 3 && txt('jaLinesD') === txt('jaLinesC'), 'TC-14: gear Lihat Jurnal Retur → modal jurnal');
ok(rows('jaLines')[0][2] === '(COA belum ada)' && /Retur Penjualan/.test(rows('jaLines')[0][3]), 'PB-R-04: Jurnal All: COA Retur Penjualan ditandai (COA belum ada)');
click($('jmClose'));
// TC-15 Jurnal All
nav('jur');
ok(/Pembatalan Invoice/.test(txt('jaT')), 'TC-15: jurnal retur ada di tab Invoicing');
setVal($('jaCat'), 'Pembatalan Invoice'); click($('jaApply'));
ok(qa('#jaT tbody tr').length === 2 && qa('#jaT tbody tr').every(tr => /Pembatalan Invoice/.test(tr.textContent)), 'TC-15: filter Kategori → 2 jurnal pembatalan pending');
click(q('#jaT [data-jdet="00212-AJV-XII-26"]')); click($('jmPost')); OK();
ok(S().jur.find(j => j.noJ === '00212-AJV-XII-26').sts === 'posted', 'TC-15: posting jurnal retur');
nav('jrep');
ok(/00212-AJV-XII-26/.test(txt('jaT')) && /00181-AJV-XI-26/.test(txt('jaT')), 'TC-15: Report Jurnal All memuat jurnal yang diposting');
ok(/PB-R-06/.test(d.body.innerHTML) && qa('#pbT thead th').map(t => t.textContent).join('|').includes('Tgl Diajukan') && qa('#pbT thead th').map(t => t.textContent).join('|').includes('Tgl Dijurnal') && !/Tgl Pengajuan/.test(d.body.innerHTML), 'PB-R-06: label Tgl Diajukan (otomatis) dan Tgl Dijurnal (dipilih di form)');
// TC-16 reset & ringkasan
click($('navSum'));
ok(qa('#sumQ li').length === 0 && $('sumQnone') && /PB-YYMM-NNN/.test(txt('sumK')) && /PB-R-04/.test(txt('sumK')), 'TC-16: ringkasan keputusan (+PB-R-04/05), tidak ada pertanyaan terbuka');
click($('btnReset'));
ok(S().pb.length === 3 && inv('INV/STM/2026/0412').sts === 'AKTIF', 'TC-16: reset data');
ok(!errors.length, 'tanpa error akhir: ' + errors.join('; '));
console.log('OK ' + checks + ' cek');
