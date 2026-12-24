'use strict';
// Smoke test mockup Jalur PO (index.html, alur sistem purchase_order / approval_po / purchase_order_payment / incoming)
// + Request Payment terbaru (request-payment.html), tersambung lewat localStorage.
// Jalankan: node specs/docs/po/smoke-test.js   (jsdom dari node_modules atau env JSDOM_PATH)
const fs = require('fs'), path = require('path'), assert = require('assert');
let JSDOM;
try { ({JSDOM} = require(process.env.JSDOM_PATH || 'jsdom')); }
catch (e) { console.error('jsdom tidak ditemukan. Pasang: npm i jsdom, atau set JSDOM_PATH.'); process.exit(2); }
const read = f => fs.readFileSync(path.join(__dirname, f), 'utf8').replace(/<script src=[^>]*><\/script>/g, '').replace(/<link [^>]*>/g, '');
const HTML_PO = read('index.html'), HTML_RP = read('request-payment.html');
const errors = []; let store = {}, W, doc;
function open(html, file) {
  const dom = new JSDOM(html, {url: 'http://localhost/' + file, runScripts: 'dangerously', pretendToBeVisual: true,
    beforeParse(w) { w.scrollTo = () => {}; w.addEventListener('error', e => errors.push(file + ': ' + e.message)); Object.entries(store).forEach(([k, v]) => w.localStorage.setItem(k, v)); }});
  W = dom.window; doc = W.document; }
const keep = () => { store = {}; for (let i = 0; i < W.localStorage.length; i++) { const k = W.localStorage.key(i); store[k] = W.localStorage.getItem(k); } };
const $ = id => doc.getElementById(id), q = s => doc.querySelector(s), qa = s => [...doc.querySelectorAll(s)];
const click = el => { assert.ok(el, 'elemen tidak ada'); el.dispatchEvent(new W.MouseEvent('click', {bubbles: true})); };
const setVal = (el, v, ev = 'input') => { assert.ok(el, 'input tidak ada'); el.value = v; el.dispatchEvent(new W.Event(ev, {bubbles: true})); };
const check = (el, v = true) => { assert.ok(el, 'checkbox tidak ada'); el.checked = v; el.dispatchEvent(new W.Event('change', {bubbles: true})); };
const ok_ = () => click($('dlgOk'));
const flush = () => new Promise(r => setTimeout(r, 0));
const nav = g => click(q(`.sidebar [data-go="${g}"]`));
const S = () => W.eval('S');
const sal = (no, k) => W.eval(`(()=>{const p=po('${no}');return {dp:dpSaldo(p),ub:ubSaldo(p),hut:hutSaldo(p),deb:sal(p,debOf(p.tipe))}['${k}'];})()`);
const riTab = t => { nav('ri'); check(q(`[name="riTipe"][value="${t}"]`)); if (t === 'dp' && q('[data-ridp="open"]')) click(q('[data-ridp="open"]')); };
const dpTab = k => click(q(`[data-ridp="${k}"]`));
const riBtn = (surat, id) => q(`#riT [data-ri="${W.eval(`S.po.find(p=>p.surat==='${surat}').no`)}|${id}"]`);
const fp_ = () => { if ($('fiFp')) setVal($('fiFp'), '010.000-26.00000001'); };
const riSave = async (t, surat, id, inv) => { riTab(t); click(riBtn(surat, id)); setVal($('fiNo'), inv); fp_(); ok_(); await flush(); ok_(); };
const lastInc = () => W.eval('S.inc[S.inc.length-1].no');
const prGo = () => { click($('pfPrGo')); if ($('pdR')) { setVal($('pdR'), 'Supplier langganan, harga kontrak'); ok_(); } };
const riRow = n => q(`#riIT tr[data-row="${n}"]`);
const riOpen = n => { riTab('inc'); click(q(`#riIT [data-riinc="${n}"]`)); };
const riUmum = async (n, inv, mode) => { riOpen(n); if (mode) check(q(`#fiPoT [data-dpm="${mode}"]`)); setVal($('fiNo'), inv); fp_(); ok_(); await flush(); ok_(); };
const incOpen = (sup, pno) => { nav('inc'); click($('incAdd')); assert.ok($('incListBox').classList.contains('hidden'), 'Daftar Incoming harus tersembunyi saat form Incoming baru terbuka'); setVal($('ifSup'), sup, 'change'); click(q(`#ifDocs [data-ifpo="${pno}"]`)); };
const QT = sel => q('#ifP-' + W.eval('U.inc.po') + ' ' + sel); // blok PO aktif di form Incoming (PO-R-43)
const incFill = (vals, mode = 'partial') => { check(QT(`[data-mode="${mode}"]`)); setVal($('ifPic'), 'Budi'); setVal($('ifBukti'), 'BAST.pdf'); if (mode === 'partial') Object.entries(vals).forEach(([id, v]) => setVal(QT(`.ifT [data-q="${id}"]`), v)); };
const incSave = async () => { click($('ifSave')); await flush(); ok_(); };
let checks = 0; const ok = (c, m) => { assert.ok(c, m); checks++; };

(async () => {
open(HTML_PO, 'index.html');
// ===== Purchase Order (seperti sistem) =====
ok(qa('#poT thead th').map(t => t.childNodes[0].textContent.trim()).join('|') === '#|No PR|No PO|Tanggal PO|Nilai PO|Keterangan|Reject Reason|Status|Action', 'Kolom Purchase Order: urutan baru, Reject Reason + Revisi 1 kolom, Status stepper');
click(q('#poT tr[data-row="PO-012/MP/11/2026"] [data-gear]')); ok(q('#poT tr[data-row="PO-012/MP/11/2026"] .gear').classList.contains('on') && /View/.test(q('#poT tr[data-row="PO-012/MP/11/2026"] .gear-m').textContent) && /Close PO/.test(q('#poT tr[data-row="PO-012/MP/11/2026"] .gear-m').textContent), 'Action lewat gear: View / Print / Edit / Close PO'); click(q('.content-wrapper h1') || doc.body); ok(!q('.gear.on'), 'Klik di luar menutup menu gear');
ok(qa('#poT tbody tr').every(tr => tr.querySelector('.progress-cell .stage-label') && tr.querySelector('.progress-cell .status-badge') && (tr.querySelector('.progress-cell .doc-meta') || tr.querySelector('.progress-cell .reject-reason'))), 'Status: titik + nama tahap + badge + 1 baris dokumen (pola progress PR sistem)');
ok(qa('#poT tbody tr').every(tr => /^Tahap 1: Create PO/.test(tr.querySelector('.step-dot').title)), 'Detail tiap tahap ada di tooltip titik');
ok(W.eval("S.inc.filter(x=>x.no==='TRS26110019').length") === 2 && W.eval("S.inc.filter(x=>x.no==='TRS26110019'&&x.ri==='RI-2026-11-000090').length") === 2 && W.eval("S.inc.filter(x=>x.no==='TRS26110020'&&!x.ri).length") === 2 && W.eval("[['TRS26110019','P2600004'],['TRS26110019','P2600005'],['TRS26110020','P2600006'],['TRS26110020','P2600007']].every(([d,n])=>S.jur.some(j=>j.no===d&&j.po===n))"), 'Contoh PO A-D: Incoming TRS26110019 (A+B) sudah ditagih, TRS26110020 (C+D) belum; jurnal per PO');
ok(W.eval("[ubSaldo(po('P2600004')),ubSaldo(po('P2600005')),ubSaldo(po('P2600006')),ubSaldo(po('P2600007'))].join()") === '0,0,2000000,4000000' && W.eval("hutSaldo(po('P2600004'))") === 0, 'Saldo Unbill per PO: A 0, B 0, C 2 jt, D 4 jt; Hutang A lunas');
ok(W.eval("S.po.every(p=>p.tipe==='pr depart'&&p.items.every(i=>i.jenis==='Jasa'))"), 'Data contoh: semua PO jasa (PR Departemen)');
ok(W.eval("['','pr depart','pr asset'].every(t=>S.pr.some(r=>r.tipe===t))&&S.pr.find(r=>r.no==='PR261100031').tipe===''&&S.pr.find(r=>r.no==='PRA260045').tipe==='pr asset'&&['SAF','PRK','KOM','ALT'].every(k=>SUP[k].aktif&&/^SUP-0[0-6]/.test(SUP[k].kode))"), 'PO-R-77: contoh PR Stok + PR Asset dan supplier barang (SAF, PRK, KOM, ALT)');
ok(W.eval("S.pr.find(r=>r.no==='PRN26110064').items.every(i=>i.jenis==='Barang')&&(r=>r.items.some(i=>i.jenis==='Barang')&&r.items.some(i=>i.jenis==='Jasa'))(S.pr.find(r=>r.no==='PRN26110063'))"), 'PO-R-76: contoh PR barang (PRN26110064) dan campuran barang + jasa (PRN26110063)');
ok(qa('#poT tr[data-row="PO-010/MP/11/2026"] .step-dot').length === 5 && qa('#poT tr[data-row="PO-012/MP/11/2026"] .step-dot').length === 7 && /Incoming/.test(q('#poT tr[data-row="PO-010/MP/11/2026"] .stage-label').textContent), 'PO tanpa DP: 5 titik (tahap DP tidak digambar), posisi Incoming');
click($('poAdd')); check(q('[data-prchk="PRN26110045"]')); prGo(); ok(!$('pfDel') && qa('#pfItems thead th').some(t => t.textContent.trim() === 'Nilai'), 'Create PO: tanpa Delivery Date, kolom Nilai'); click($('pfBack'));
ok(qa('#poT tr[data-row="PO-012/MP/11/2026"] .step-dot')[1].classList.contains('done') && q('#poT tr[data-row="PO-012/MP/11/2026"] .step-dot.active') === qa('#poT tr[data-row="PO-012/MP/11/2026"] .step-dot')[2] && q('#poT tr[data-row="PO-012/MP/11/2026"] .stage-label').textContent === 'Receive Invoice DP' && q('#poT tr[data-row="PO-012/MP/11/2026"] .status-badge').textContent === 'Menunggu Receive Invoice DP', 'PO-012 Approved, posisi Receive Invoice DP');
ok(q('#poT tr[data-row="PO-013/MP/11/2026"] .status-badge').textContent === 'Menunggu Approval', 'PO-013 Menunggu Approval');
ok(!q('#poT [title="Request Payment"]'), 'Tidak ada tombol Request Payment di Purchase Order');
// Create PO
click($('poAdd')); ok(qa('#poPrT thead th').map(t => t.textContent.replace('BARU', '').trim()).join('|') === '#|No PR|Tgl PR|Requestor|Jenis PR|Item (sisa)|Status PRriwayat PO sebelumnya|Action', 'Pilih PR: kolom seperti sistem (+ Jenis, Item)'); ok(/riwayat/.test($('prStsNote').textContent) && /Pengambilan PR/.test($('prStsNote').textContent) && /sebagian sudah di-PO/.test(q('#poPrT tr[data-row="PRN26110051"]').textContent), 'Status PR dijelaskan sebagai riwayat, pilihan Partial di form');
ok(/Partial/.test(q('#poPrT tr[data-row="PRN26110051"]').textContent) && /3 Dokumen/.test(q('#poPrT tr[data-row="PRN26110051"]').textContent), 'PR Partial: sisa 3 dari 5');
click($('pfPrGo')); ok(/minimal satu PR/.test($('dlgB').textContent), 'Proses PO tanpa PR ditolak'); ok_();
W.eval("S.pr.find(r=>r.no==='PRN26110053').tipe=''"); check(q('[data-prchk="PRN26110045"]')); check(q('[data-prchk="PRN26110053"]')); click($('pfPrGo')); ok(/beda jenis/.test($('dlgB').textContent), 'PR beda jenis ditolak (validasi tetap ada)'); ok_(); W.eval("S.pr.find(r=>r.no==='PRN26110053').tipe='pr depart'");
click($('pfPrClr')); ok(!qa('#poPrT [data-prchk]').some(c => c.checked), 'Clear Checked PR');
setVal($('pfPrSts'), 'Partial', 'change'); ok(qa('#poPrT tbody tr').length === 1, 'Filter status Partial'); setVal($('pfPrSts'), '', 'change');
check(q('[data-prchk="PRN26110045"]')); check(q('[data-prchk="PRN26110047"]')); prGo();
ok(qa('.pf-sec').length === 3 && $('pfSup').tagName === 'INPUT', 'Create PO: 3 bagian, supplier input manual');
ok(!/Local \/ Import/.test($('poFormBody').textContent), 'Create PO: tanpa Local / Import');
{ const fi = $('pfFiles'); ok(fi.multiple && /\.pdf/.test(fi.accept), 'Lampiran PO: multiple, png/jpg/pdf');
  Object.defineProperty(fi, 'files', {value: [{name: 'Penawaran HIS.pdf'}, {name: 'Foto lokasi.jpg'}, {name: 'rekap.xlsx'}], configurable: true}); fi.dispatchEvent(new W.Event('change'));
  ok(/png, jpg, atau pdf/.test($('dlgB').textContent) && /rekap\.xlsx/.test($('dlgB').textContent), 'Lampiran selain png/jpg/pdf ditolak'); ok_();
  ok(qa('#pfFileList span').length === 2, 'Dua lampiran (pdf + jpg) masuk'); click(q('#pfFileList [data-fdel="1"]')); ok(qa('#pfFileList span').length === 1, 'Lampiran bisa dihapus'); }
ok(/PRN26110045/.test($('pfPrList').textContent) && /PRN26110047/.test($('pfPrList').textContent) && qa('#pfItems tbody tr').length === 3, 'Item dari 2 PR (3 item)');
setVal($('pfMode'), 'full', 'change'); ok(qa('#pfItems [data-fi="on"]').every(c => c.checked && c.disabled) && qa('#pfItems [data-fi="qty"]').every(c => c.disabled), 'Pengambilan PR Penuh: semua item & qty terkunci');
setVal($('pfMode'), 'partial', 'change');
ok($('pfPpnSel').value === '11', 'Create PO: PPN default 11%');
setVal($('pfSup'), 'CV MITRA TRAINING INDONESIA'); await flush(); ok($('pfPpnSel').value === '0' && /PPN 0%/.test($('pfItems').textContent), 'Supplier non-PKP: PPN otomatis Tanpa PPN');
setVal($('pfSup'), 'PT HIGIENE INDUSTRI SOLUSI'); await flush(); ok($('pfPpnSel').value === '11', 'Supplier PKP: PPN 11%'); ok($('pfBank').value === 'BCA' && /Terdaftar di Master Supplier/.test($('pfSupHint').textContent), 'Supplier lama: rekening terisi otomatis');
check(q('#pfItems [data-fi="on"][data-i="1"]'), false); check(q('#pfItems [data-fi="on"][data-i="2"]'), false);
ok(/1 dari 3 item/.test($('pfCnt').textContent) && q('#pfItems tbody tr:nth-child(2)').classList.contains('pf-off'), 'Item tidak dicentang tidak ikut PO');
ok(qa('#pfItems [data-fi="price"]').map(i => i.value).join('|') === '4000000|1500000|2500000' && /Harga PR 4,000,000/.test($('pfD0').textContent), 'Unit Price ditarik dari harga PR');
setVal(q('#pfItems [data-fi="price"]'), '3800000'); ok(/-200,000 \(-5%\)/.test($('pfD0').textContent), 'Unit Price bisa diedit, selisih dari harga PR tampil');
setVal(q('#pfItems [data-fi="price"]'), '4000000'); ok(!/\(/.test($('pfD0').textContent), 'Harga sama dengan PR: tanpa selisih');
ok($('pfTot').textContent === '4,440,000', 'Total Order termasuk PPN 11%');
click($('pfTopAdd')); ok(qa('#pfTop [data-ft="grp"] option').map(o => o.value).join('|') === 'DP|PROGRESS', 'Group TOP hanya DP dan Progress (Retensi dihapus)'); ok(/sebelum Incoming/.test($('pfTopRule').textContent) && /DP 100%/.test($('pfTopRule').textContent) && /Progress 100%/.test($('pfTopRule').textContent), 'Aturan Group TOP tampil di Create PO'); setVal(q('#pfTop [data-ft="pct"]'), '30', 'change');
ok($('pfTv0').value === '1,332,000', 'TOP: Progress % → Value');
setVal(q('#pfTop [data-ft="val"]'), '4440000', 'change'); ok(q('#pfTop [data-ft="pct"]').value === '100', 'TOP: Value → Progress %');
click($('pfTopAdd')); setVal(qa('#pfTop [data-ft="pct"]')[1], '20', 'change');
click($('pfSave')); ok(/tidak boleh lebih dari 100%/.test($('dlgB').textContent), 'Total TOP > 100% ditolak'); ok_();
ok(/Lebih 20%/.test($('pfTopSts').textContent), 'Status TOP: Lebih 20%');
click(qa('#pfTop [data-ftdel]')[1]); ok(/Total 100%/.test($('pfTopSts').textContent), 'Status TOP: Total 100%'); click($('pfSave')); ok(/PO-015\/MP\/11\/2026/.test($('dlgB').textContent), 'PO-015 tersimpan'); ok_();
ok(W.eval("po('P2600015').items[0].pricePr") === 4000000, 'Harga PR ikut tersimpan di item PO');
ok(W.eval("po('P2600015').files.join()") === 'Penawaran HIS.pdf', 'Lampiran PO tersimpan');
nav('po'); click(q('#poT [data-pv="P2600015"]')); ok(/Penawaran HIS\.pdf/.test($('pvFiles').textContent), 'View PO menampilkan lampiran'); W.closeDlg();
ok(W.eval("po('P2600015').sup") === 'HIS', 'Supplier lama dipakai lagi (tidak dobel)');
// supplier baru diketik manual + isi cepat TOP
// PO-R-49: supplier wajib dari Master Supplier
click($('poAdd')); check(q('[data-prchk="PRN26110053"]')); prGo(); setVal($('pfSup'), 'CV Maju Jaya'); ok(/Belum terdaftar di Master Supplier/.test($('pfSupHint').textContent), 'Create PO: supplier belum terdaftar terdeteksi');
setVal(q('#pfItems [data-fi="price"]'), '50000'); click(q('[data-preset="DP"]')); click($('pfSave')); ok(/belum terdaftar di <b>Master Supplier/.test($('dlgB').innerHTML), 'Supplier di luar Master Supplier ditolak saat simpan PO'); ok_(); click($('pfBack'));
nav('sup'); ok(qa('#supT tbody tr[data-row]').length === 11 && /E-commerce/.test(q('#supT tr[data-row="ECO"]').textContent) && !q('#supT tr[data-row="OLD"]') && !/Bidang/.test(q('#supT thead').textContent) && /Mandiri 123\.00\.0556677\.8/.test(q('#supT tr[data-row="HIS"]').textContent) && /utama/.test(q('#supT tr[data-row="HIS"]').textContent) && /Non-PKP/.test(q('#supT tr[data-row="TRN"]').textContent), 'Master Supplier: 7 supplier aktif, tanpa kolom bidang (PO-R-70), rekening lebih dari 1 (HIS: BCA utama + Mandiri), PKP / Non-PKP');
setVal($('supSt'), 'non', 'change'); ok(q('#supT tr[data-row="OLD"]') && qa('#supT tbody tr[data-row]').length === 1, 'Filter status Nonaktif'); setVal($('supSt'), 'aktif', 'change');
ok(!$('supBid'), 'PO-R-70: filter bidang dihapus'); setVal($('supQ'), '0556677', 'change'); ok(qa('#supT tbody tr[data-row]').length === 1 && q('#supT tr[data-row="HIS"]'), 'Cari supplier lewat nomor rekening'); setVal($('supQ'), '', 'change');
click($('supAdd')); click($('sfSave')); ok(/Nama Supplier wajib/.test($('dlgB').textContent), 'Nama wajib'); ok_();
setVal($('sfNama'), 'pt higiene industri solusi'); click($('sfSave')); ok(/sudah terdaftar/.test($('dlgB').textContent), 'Nama supplier ganda ditolak'); ok_();
setVal($('sfNama'), 'CV Maju Jaya'); click($('sfSave')); ok(/NPWP wajib/.test($('dlgB').textContent), 'PKP wajib NPWP'); ok_();
setVal($('sfNpwp'), '07.000.111.2-016.000'); ok(!$('sfBid') && !q('[data-sfbid]') && $('sfRekT') && qa('#sfRekT tbody tr').length === 1, 'PO-R-70: form tanpa bidang jasa; rekening berupa tabel'); click($('sfSave')); ok(/Email 1 wajib/.test($('dlgB').textContent), 'Email wajib'); ok_();
setVal($('sfMail'), 'majujaya'); click($('sfSave')); ok(/tidak valid/.test($('dlgB').textContent), 'Format email dicek'); ok_();
setVal($('sfMail'), 'admin@majujaya.co.id'); setVal(q('#sfRekT [data-rk="bank"]'), 'Mandiri'); setVal(q('#sfRekT [data-rk="no"]'), '123.000.999');
click($('sfRekAdd')); ok(qa('#sfRekT tbody tr').length === 2 && qa('#sfRekT [name="sfRekU"]')[0].checked, 'Tambah rekening: baris kedua, baris pertama utama'); setVal(qa('#sfRekT [data-rk="bank"]')[1], 'BCA');
click($('sfSave')); ok(/Lengkapi/.test($('dlgB').textContent), 'Rekening wajib lengkap (bank + nomor)'); ok_(); setVal(qa('#sfRekT [data-rk="no"]')[1], '888.777.666'); click($('sfSave')); await flush(); ok_();
ok(q('#supT tbody tr') && /CV Maju Jaya/.test($('supT').textContent) && /SUP-071/.test($('supT').textContent) && W.eval("SUP[supByNama('CV Maju Jaya')].rek.an") === 'CV Maju Jaya' && W.eval("SUP[supByNama('CV Maju Jaya')].reks.length") === 2 && W.eval("SUP[supByNama('CV Maju Jaya')].rek.bank") === 'Mandiri' && W.eval("SUP[supByNama('CV Maju Jaya')].reks[1].an") === 'CV Maju Jaya', 'Supplier baru tersimpan: kode otomatis, 2 rekening (utama Mandiri), atas nama default nama supplier');
click(q('#supT [data-supa="TRN"]')); await flush(); ok_(); ok(W.eval("SUP.TRN.aktif") === false && !W.eval("supAktif().includes('TRN')"), 'Nonaktifkan supplier');
nav('rfq'); click($('rfqAdd')); ok($('dlg').classList.contains('on') && /Pilih item PR untuk RFQ/.test($('dlgT').textContent) && $('rnItQ') && q('#rnItT tr[data-prh="PRN26110056"]'), 'PO-R-70: Buat RFQ → pop-up pilih item PR (per PR)');
ok_(); ok(/minimal satu item/.test($('dlgErr').textContent), 'Pop-up: Lanjut tanpa item ditolak'); check(q('[data-rnprall="PRN26110056"]')); ok(/1 item/.test($('rnPickHint').textContent), 'Centang judul PR = semua item PR'); ok_();
{ ok(q('#rnFT tr[data-row^="PRN26110056|"]') && !q('[data-rnisup]') && $('rnSupBtn') && !q('#rnSupSel [data-supchip]'), 'PO-R-71: form = item terpilih + supplier dipilih sekali (bukan per item)');
  click($('rnSupBtn')); ok($('dlg').classList.contains('on') && /Pilih supplier/.test($('dlgT').textContent) && !q('#rsT [data-rnsupk="TRN"]') && q('#rsT [data-rnsupk="HIS"]') && q('#rsT [data-rnsupk="SAN"]') && !/Bidang/.test(q('#rsT thead').textContent), 'Pilih supplier: supplier aktif (nonaktif tidak muncul), tanpa kolom bidang');
  { const rows = qa('#rsT tbody tr[data-row]').map(tr => tr.dataset.row).filter(k => k !== 'ECO'); ok(rows.every((k, j) => !j || W.eval(`nilaiAvg('${rows[j - 1]}')>=nilaiAvg('${k}')`)), 'Supplier diurutkan dari penilaian tertinggi'); }
  ok(/4\.5/.test(q('#rsT tr[data-row="SAN"]').textContent) && /Belum dinilai/.test(q('#rsT tr[data-row="UJI"]').textContent), 'PO-R-65: penilaian supplier tampil saat memilih supplier');
  setVal($('rsQ'), 'konsultanmutu'); ok(qa('#rsT tbody tr[data-q]').filter(tr => tr.style.display !== 'none').length === 1, 'Cari supplier menyaring tabel'); setVal($('rsQ'), '');
  ok_(); ok(/minimal satu supplier/.test($('dlgErr').textContent), 'Minimal 1 supplier');
  check(q('#rsT [data-rnsupk="KMI"]')); ok(/1 supplier dipilih/.test($('rsHint').textContent) && q('#rsT tr[data-row="KMI"]').classList.contains('po-sel'), 'Supplier dicentang: baris disorot, jumlah dipilih'); ok_();
  ok(q('#rnSupSel [data-supchip="KMI"]') && /Akan dibuat 1 RFQ/.test($('rnSum').textContent), 'Supplier tampil sebagai tag; ringkasan 1 RFQ'); click(q('[data-rnsupx="KMI"]')); ok(!q('#rnSupSel [data-supchip]'), 'Tag supplier bisa dihapus (×)'); click($('rnBack')); }
nav('sup'); setVal($('supSt'), 'non', 'change'); click(q('#supT [data-supa="TRN"]')); await flush(); ok_(); ok(W.eval("SUP.TRN.aktif") === true, 'Aktifkan lagi'); setVal($('supSt'), 'aktif', 'change');
click(q('#supT [data-supe="LAB"]')); ok($('sfNama').value === 'PT LABORATORIUM LINGKUNGAN NUSANTARA' && $('sfPkp').value === '1', 'Edit supplier terisi'); click($('sfBack'));
nav('po'); click($('poAdd')); check(q('[data-prchk="PRN26110053"]')); prGo(); setVal($('pfSup'), 'CV Maju Jaya');
setVal(q('#pfItems [data-fi="price"]'), '50000'); click(q('[data-preset="DP"]')); click($('pfSave')); ok(/Pengambilan PR/.test($('dlgB').textContent), 'Pengambilan PR wajib dipilih'); ok_();
setVal($('pfMode'), 'partial', 'change'); click($('pfSave')); ok(/pilih <b>Penuh<\/b>/i.test($('dlgB').innerHTML), 'Partial tapi semua sisa PR diambil ditolak'); ok_();
setVal($('pfSup'), 'CV Maju Jaya'); await flush(); ok(/Terdaftar di Master Supplier/.test($('pfSupHint').textContent) && $('pfBank').value === 'Mandiri' && $('pfBank').readOnly && $('pfRekSel') && qa('#pfRekSel option').length === 2, 'Supplier dari master: rekening utama terisi, tidak diedit di PO; supplier dengan 2 rekening → pilih Rekening tujuan (PO-R-70)');
setVal($('pfRekSel'), '1', 'change'); ok($('pfBank').value === 'BCA' && $('pfNoRek').value === '888.777.666', 'Ganti rekening tujuan → bank & nomor ikut'); setVal($('pfRekSel'), '0', 'change');
setVal($('pfBank'), 'Mandiri'); setVal($('pfNoRek'), '123.000.999'); setVal(q('#pfItems [data-fi="price"]'), '50000');
setVal(q('#pfItems [data-fi="qty"]'), '12'); click($('pfSave')); ok(/melebihi Qty PR/.test($('dlgB').textContent), 'PO Qty > Qty PR ditolak'); ok_(); setVal(q('#pfItems [data-fi="qty"]'), '6');
click(q('[data-preset="PROGRESS"]')); ok(qa('#pfTop tbody tr').length === 1 && q('#pfTop [data-ft="grp"]').value === 'PROGRESS' && q('#pfTop [data-ft="pct"]').value === '100', 'Isi cepat: Progress 100%');
click(q('[data-preset="DP"]')); ok(q('#pfTop [data-ft="grp"]').value === 'DP', 'Isi cepat: DP 100%');
click($('pfSave')); ok(/PO-016/.test($('dlgB').textContent), 'PO-016 supplier manual tersimpan'); ok_();
ok(W.eval("(()=>{const p=po('P2600016');return SUP[p.sup].nama==='CV Maju Jaya'&&SUP[p.sup].rek.bank==='Mandiri'&&SUP[p.sup].rek.an==='CV Maju Jaya'&&S.supM[p.sup];})()"), 'PO memakai supplier Master Supplier (nama, rekening, a.n.)');
ok(W.eval("po('P2600015').pr") === 'PRN26110045' && W.eval("po('P2600016').pr") === 'PRN26110053', 'No PR tercatat di PO'); ok(W.eval("po('P2600016').prMode") === 'partial' && /PO Partial dari PR/.test(q('#poT tr[data-row="PO-016/MP/11/2026"]').textContent), 'PO Partial dari PR tercatat & tampil');
click($('poAdd')); ok(!q('#poPrT tr[data-row="PRN26110045"]') && /Partial/.test(q('#poPrT tr[data-row="PRN26110047"]').textContent) === false && /Outstanding/.test(q('#poPrT tr[data-row="PRN26110047"]').textContent) && /Partial/.test(q('#poPrT tr[data-row="PRN26110053"]').textContent) && /4 Hari/.test(q('#poPrT tr[data-row="PRN26110053"]').textContent), 'Setelah PO: PR habis hilang, item tidak dipilih tetap Outstanding, PO sebagian jadi Partial (sisa 4)'); click($('pfPrBack'));
ok(/Menunggu Approval/.test(q('#poT tr[data-row="PO-015/MP/11/2026"] .status-badge').textContent), 'PO baru Waiting Approval'); ok(/Menunggu Approval/.test(q('#poT tr[data-row="PO-016/MP/11/2026"] .status-badge').textContent), 'PO supplier manual Waiting Approval');
// Approval PO
nav('apv'); ok(qa('#apvT tbody tr').length === 3, 'Approval PO: 3 menunggu');
click(q('#apvT tr[data-row="PO-013/MP/11/2026"] [data-ap]')); click($('apOk')); ok_(); await flush(); ok_();
click(q('#apvT tr[data-row="PO-015/MP/11/2026"] [data-ap]')); click($('apRej')); ok_(); ok(/alasan/.test($('dlgErr').textContent), 'Reject wajib alasan');
setVal($('apR'), 'Harga terlalu tinggi'); ok_();
nav('po'); ok(qa('#poT tr[data-row="PO-013/MP/11/2026"] .step-dot')[1].classList.contains('done') && q('#poT tr[data-row="PO-015/MP/11/2026"] .step-dot.reject') && q('#poT tr[data-row="PO-015/MP/11/2026"] .status-badge.st-reject').textContent === 'Ditolak' && /Alasan:/.test(q('#poT tr[data-row="PO-015/MP/11/2026"] .reject-reason').textContent), 'Approve & Reject tercermin di status (Ditolak + alasan)');

// ===== PO-012 jasa subcont: DP 20 / Progress 30 / Progress 50 =====
incOpen('HIS', 'P2600012'); ok(/Receive Invoice DP dulu/.test($('dlgB').textContent), 'Incoming ditolak sebelum Receive Invoice DP'); ok_();
nav('ri'); ok(qa('[name="riTipe"]').map(r => r.value).join('|') === 'dp|inc', 'Receive Invoice: pilihan DP dan Umum saja (Progress / Retensi dihapus)');
riTab('dp'); ok(!q('#riT tr[data-row="PO-012/MP/11/2026|2"]') && q('#riT tr[data-row="PO-014/MP/11/2026|1"]'), 'Receive Invoice DP hanya termin DP');
nav('inc'); click($('incAdd')); ok($('incListBox').classList.contains('hidden') && !!$('ifClose'), 'Incoming baru: Daftar Incoming tidak tampil di bawah form, ada tombol Kembali'); click($('ifClose')); ok(!$('incListBox').classList.contains('hidden') && !$('ifClose'), 'Kembali: Daftar Incoming tampil lagi (halaman index)');
nav('inc'); ok(/Sudah ditagih/.test(q('#incT tr[data-row="TRS26110019"]').textContent) && /Belum ditagih/.test(q('#incT tr[data-row="TRS26110020"]').textContent) && /2 PO dalam 1 Incoming/.test(q('#incT tr[data-row="TRS26110020"]').textContent), 'Contoh: TRS26110019 Sudah ditagih, TRS26110020 (2 PO) Belum ditagih');
riTab('inc'); ok(riRow('TRS26110020') && !riRow('TRS26110019') && /2 PO dalam Incoming ini/.test(riRow('TRS26110020').textContent) && /PO-006/.test(riRow('TRS26110020').textContent) && /PO-007/.test(riRow('TRS26110020').textContent) && qa('#riIT [data-riinc]').length === qa('#riIT tr[data-row]').length, 'Invoice Umum: 1 baris = 1 Incoming berisi daftar PO-nya, 1 tombol Terima Invoice per Incoming');
riTab('inc'); ok(qa('#riIT thead th').map(t => t.textContent.trim()).join('|') === 'No. Incoming|PO dalam Incoming|Penerimaan|Nilai diterima|Sisa DP PO|Ditagih (Unbill)|Tanggal|Aksi' && !$('riSel') && !q('#riIT [type=checkbox]'), 'Invoice Umum: kolom per Incoming, tanpa centang per PO');
ok(qa('.kpis .kpi').length === 3 && /1 Incoming/.test(q('.kpis').textContent), 'Invoice Umum: ringkasan per Incoming');
nav('po'); ok(!q('#poT tr[data-row="PO-015/MP/11/2026"] [data-pprint]') && !q('#poT tr[data-row="PO-016/MP/11/2026"] [data-pmail]') && q('#poT tr[data-row="PO-012/MP/11/2026"] [data-pprint]') && q('#poT tr[data-row="PO-012/MP/11/2026"] [data-pmail]'), 'Print PO & Kirim Email hanya untuk PO Approved');
click(q('#poT tr[data-row="PO-012/MP/11/2026"] [data-pprint]')); ok(/PURCHASE ORDER/.test($('dlgB').textContent) && /PO-012\/MP\/11\/2026/.test($('poDoc').textContent) && /PT HIGIENE INDUSTRI SOLUSI/.test($('poDoc').textContent) && /DP 20%/.test($('poDoc').textContent) && /Dept Head Finance/.test($('poDoc').textContent) && /11,100,000/.test($('poDoc').textContent), 'Template Print PO: kop, supplier, item, PPN, total, TOP, tanda tangan'); W.closeDlg();
click(q('#poT tr[data-row="PO-012/MP/11/2026"] [data-pmail]')); ok($('pmTo').value === 'finance@higieneindustri.co.id' && /PO-012-MP-11-2026\.pdf/.test($('pmAtt').textContent) && /PO-012\/MP\/11\/2026/.test($('pmSub').value), 'Email PO: tujuan dari master supplier, lampiran PDF PO');
setVal($('pmTo'), 'bukan-email'); ok_(); ok(/email tujuan yang valid/.test($('dlgErr').textContent), 'Email tujuan tidak valid ditolak'); setVal($('pmTo'), 'finance@higieneindustri.co.id'); ok_(); await flush(); ok_();
ok(W.eval("po('P2600012').mails.length") === 1 && /Kirim Ulang Email/.test(q('#poT tr[data-row="PO-012/MP/11/2026"] [data-pmail]').textContent), 'Email terkirim tercatat; menu jadi Kirim Ulang Email');
click(q('#poT [data-pv="P2600012"]')); ok(/finance@higieneindustri\.co\.id/.test($('pvMail').textContent), 'View PO: riwayat email'); W.closeDlg();
riOpen('TRS26110020'); ok(qa('#fiPoT tbody tr').length === 2 && /TRS26110020/.test($('fiInc').textContent) && $('fiRp').textContent === '6,660,000', 'Contoh: 1 Receive Invoice untuk TRS26110020 menagih 2 PO sekaligus (6 jt + PPN)'); W.closeDlg();
riTab('dp');
ok(qa('#riT thead th').map(t => t.textContent.trim()).join('|') === 'No|PO & Supplier|Termin DP|Tagihan (DPP + PPN)|Invoice supplier|Status|Aksi', 'Invoice DP: kolom ringkas dan informatif');
ok(qa('[data-ritab]').length === 2 && /menunggu/.test($('riCntDp').textContent) && qa('.kpis .kpi').length === 3, 'Receive Invoice: 2 tab dengan jumlah + ringkasan');
ok(/Menunggu invoice/.test(q('#riT tr[data-row="PO-012/MP/11/2026|1"]').textContent) && /DPP 2,000,000 \+ PPN 220,000/.test(q('#riT tr[data-row="PO-012/MP/11/2026|1"]').textContent), 'Baris DP: status + rincian DPP/PPN');
ok(qa('#riDpSub [data-ridp]').length === 2 && !$('riSts') && qa('#riT tbody tr[data-row]').every(tr => /Menunggu invoice/.test(tr.textContent)), 'Invoice DP: sub-tab Belum ditagih (default) hanya termin menunggu invoice, tanpa filter status');
dpTab('done'); setVal($('riSts'), 'paid', 'change'); ok(qa('#riT tbody tr[data-row]').length === 1 && q('#riT tr[data-row="PO-003/MP/11/2026|1"]') && /BK-2611-0091/.test($('riT').textContent), 'Sub-tab Sudah ditagih + filter Lunas: contoh DP PO-003 lunas'); dpTab('open');
click(riBtn('PO-012/MP/11/2026', 1));
ok(/Terima Invoice DP/.test($('dlgT').textContent) && !/Kurs/.test($('dlgB').textContent) && /1050-30-1/.test($('dlgB').textContent) && /1050-40-6/.test($('dlgB').textContent) && /2010-10-0/.test($('dlgB').textContent), 'Form Invoice DP per bagian, tanpa Kurs, jurnal tetap');
ok(/2,220,000/.test($('dlgB').textContent), 'Value DP 2.220.000 (DPP 2 jt + PPN 220 rb)');
ok_(); ok(/Nomor Invoice wajib/.test($('dlgErr').textContent), 'Nomor Invoice wajib');
setVal($('fiNo'), 'INV/HIS/DP/001'); ok_(); ok(/Faktur Pajak wajib/.test($('dlgErr').textContent), 'Supplier PKP: Nomor Faktur Pajak wajib'); fp_(); ok_(); await flush(); ok(/RI-2026-11-000001/.test($('dlgB').textContent), 'RI-2026-11-000001 tersimpan'); ok_();
ok(!q('#riT tr[data-row="PO-012/MP/11/2026|1"]'), 'Setelah Terima Invoice, termin pindah dari Belum ditagih'); dpTab('done'); ok(/Belum Lunas/.test(q('#riT tr[data-row="PO-012/MP/11/2026|1"]').textContent), 'Sub-tab Sudah ditagih: Status Belum Lunas'); dpTab('open');
ok(sal('P2600012', 'dp') === 2000000 && sal('P2600012', 'hut') === 2220000, 'Saldo Uang Muka 2 jt, Hutang 2,22 jt');
ok(W.eval("S.rq.find(r=>r.no==='RI-2026-11-000001').kep") === 'Pembayaran DP : PO-012/MP/11/2026 (PT HIGIENE INDUSTRI SOLUSI)', 'Keterangan request seperti sistem');
keep();

// ===== Request Payment terbaru =====
open(HTML_RP, 'request-payment.html');
ok(W.eval("(()=>{const d=doc('RI-2026-11-000001');return d&&d.kat==='PO'&&d.dpp===2000000&&tax(d).ppn===220000&&tax(d).net===2220000;})()"), 'Dokumen RI- otomatis di Request Payment, kategori PO, DPP 2.000.000 + PPN 220.000');
ok(/PPN otomatis tercentang/.test($('rpPoPpnNote').textContent), 'Catatan PPN PO tampil');
setVal($('fKat'), 'PO', 'change'); click($('rpFilter')); ok(qa('#table_rp tbody tr').length === 1, 'Filter kategori PO');
{ const cb = q('#table_rp [data-no="RI-2026-11-000001"][data-f="ppn"]'); ok(cb && cb.checked && cb.disabled, 'PPN dari Receive Invoice otomatis tercentang dan terkunci'); }
check(q('[data-sel="RI-2026-11-000001"]')); click($('rpAtur')); click($('aturOk')); ok_(); await flush(); ok_();
const pgj = W.eval("S.pgjs.find(p=>p.transfers.some(t=>t.items.includes('RI-2026-11-000001'))).no");
keep(); open(HTML_PO, 'index.html#ri'); dpTab('done'); ok(new RegExp('Approval ' + pgj).test(q('#riT tr[data-row="PO-012/MP/11/2026|1"]').textContent), 'Receive Invoice membaca tahap Approval ' + pgj);
keep(); open(HTML_RP, 'request-payment.html#apv');
click(q(`[data-open="${pgj}"]`)); click($('adSave')); ok_(); await flush(); ok_();
click(q('.sidebar [data-go="pay"]')); click($('payChoose')); setVal($('jenisPay'), '2'); ok_(); await flush();
check(qa('#plT .check_payment').find(c => c.value === pgj + '/T1')); click($('plProses'));
setVal($('pfBank'), 'BCA', 'change');
Object.defineProperty($('pfFile'), 'files', {value: [{name: 'bukti.pdf'}], configurable: true}); $('pfFile').dispatchEvent(new W.Event('change'));
ok(/2010-10-0/.test($('pfJ').textContent) && /2,220,000/.test($('pfJ').textContent) && !/PPN DN/.test($('pfJ').textContent), 'Jurnal payment: Dr Hutang 2010-10-0 penuh 2.220.000 / Cr Bank, tanpa PPN lagi');
const bk = W.eval('U.pay.form.bk'); click($('pfSave')); ok_(); await flush(); ok_();
keep();

// ===== Kembali: Incoming + Progress =====
open(HTML_PO, 'index.html#ri');
dpTab('done'); ok(/Lunas/.test(q('#riT tr[data-row="PO-012/MP/11/2026|1"]').textContent) && new RegExp(bk).test(q('#riT tr[data-row="PO-012/MP/11/2026|1"]').textContent) && sal('P2600012', 'hut') === 0, 'DP Lunas, No. Payment ' + bk + ', Hutang 0');
incOpen('HIS', 'P2600012'); ok(!$('ifDpWarn'), 'DP PO-012 sudah dibayar: Incoming tanpa peringatan'); incFill({});
setVal(QT('.ifT [data-rp="1"]'), '5000000'); ok(QT('.ifT [data-q="1"]').value === '50', 'Jasa: isi Rp → % otomatis');
setVal(QT('.ifT [data-q="1"]'), '40'); ok(QT('.ifT [data-rp="1"]').value === '4000000' && QT('.ifT [data-qq="1"]').value === '0.4', 'Jasa: isi % → Rp dan Qty otomatis');
setVal(QT('.ifT [data-q="1"]'), '150'); click($('ifSave')); ok(/melebihi outstanding/.test($('dlgB').textContent), 'Melebihi outstanding ditolak'); ok_();
setVal(QT('.ifT [data-q="1"]'), '100'); click($('ifSave')); ok(/pilih <b>Penuh<\/b>/i.test($('dlgB').innerHTML), 'Partial tapi semua sisa diterima ditolak'); ok_();
incOpen('HIS', 'P2600012'); ok(QT('.ifT [data-q="1"]').disabled && /Pilih Jenis Penerimaan dulu/.test($('incForm').textContent), 'Sebelum memilih Jenis Penerimaan, isian terkunci');
setVal($('ifPic'), 'Budi'); setVal($('ifBukti'), 'BAST.pdf'); click($('ifSave')); ok(/Jenis Penerimaan/.test($('dlgB').textContent), 'Jenis Penerimaan wajib dipilih'); ok_();
check(QT('[data-mode="partial"]')); ok(QT('.mode-card.on') && /Partial/.test(QT('.mode-card.on').textContent), 'Jenis Penerimaan berupa kartu pilihan'); setVal($('ifPic'), 'Budi'); setVal($('ifBukti'), 'BAST.pdf'); setVal(QT('.ifT [data-q="1"]'), '50');
ok(QT('[data-f="V"]').textContent === '5,000,000' && QT('[data-f="pot"]').textContent === '0' && QT('[data-f="ub"]').textContent === '5,000,000' && /dipotong di Receive Invoice/.test($('ifP-P2600012').textContent), 'Incoming 50% PO ber-DP 20%: DP tidak dipotong di Incoming, Unbill 5 jt');
ok(/Invoice Umum/.test(QT('[data-f="next"]').textContent) && /5,000,000/.test(QT('[data-f="next"]').textContent), 'Ringkasan Incoming: langkah berikutnya dijelaskan');
ok(q('#ifDocs tr.po-sel') && /DP lunas/.test(q('#ifDocs tr.po-sel').textContent) && q('#ifDocs tr.po-sel [data-ifck]').checked && q('#ifDocs tbody tr') === q('#ifDocs tr.po-sel'), 'Pilih PO berupa tabel dengan checkbox; PO terpilih tercentang dan di paling atas');
ok($('ifDocQ') && /1 dipilih/.test($('ifDocHint').textContent) && !$('ifDocAll'), 'Daftar PO tidak menyusut: pencarian tetap ada, info jumlah dipilih'); setVal($('ifDocQ'), 'zzz'); ok(qa('#ifDocs tbody tr[data-q]').every(tr => tr.style.display === 'none'), 'Pencarian PO menyaring baris'); setVal($('ifDocQ'), '');
ok(/1070-10-8/.test(QT('[data-f="jv"]').textContent) === false && /Biaya/.test(QT('[data-f="jv"]').textContent) && /2010-10-2/.test(QT('[data-f="jv"]').textContent), 'Jurnal incoming PO Departemen: Dr Biaya / Cr 2010-10-2');
await incSave(); ok(/TRS26110031/.test(q('#incT').textContent) && /Partial/.test(q('#incT tbody tr').textContent) && /ke-1/.test(q('#incT tbody tr').textContent) && /Belum ditagih/.test(q('#incT tbody tr').textContent), 'Incoming TRS26110031 tersimpan, Partial ke-1, status tagihan Belum ditagih');
nav('po'); ok(/Partial/.test(q('#poT tr[data-row="PO-012/MP/11/2026"]').textContent) && /TRS26110031/.test(q('#poT tr[data-row="PO-012/MP/11/2026"]').textContent), 'PO Partial, No Incoming tampil');
riTab('inc'); ok(/5,000,000/.test(riRow('TRS26110031').textContent) && /2,000,000/.test(riRow('TRS26110031').textContent), 'Invoice Umum: Unbill 5 jt, sisa DP PO 2 jt');
riOpen('TRS26110031'); ok(/Terima Invoice Umum/.test($('dlgT').textContent) && !/Kurs/.test($('dlgB').textContent) && q('#fiPoT [data-dpm="prop"]').checked && $('fiPot').textContent === '1,000,000' && $('fiRp').textContent === '4,440,000', 'Potong DP default Proporsional: 20% × 5 jt = 1 jt; DPP 4 jt + PPN 440.000 = 4.440.000');
setVal($('fiNo'), 'INV/HIS/P1'); check(q('#fiPoT [data-dpm="full"]')); ok($('fiPot').textContent === '2,000,000' && $('fiRp').textContent === '3,330,000' && $('fiNo').value === 'INV/HIS/P1', 'Pilih Full: potong sisa DP 2 jt, total 3.330.000; isian invoice tetap');
check(q('#fiPoT [data-dpm="prop"]')); ok(/1050-30-1/.test($('dlgB').textContent) && /2010-10-2/.test($('dlgB').textContent) && $('fiRp').textContent === '4,440,000', 'Jurnal RI: Dr Unbill + Dr PPN / Cr Uang Muka / Cr Hutang');
fp_(); ok_(); await flush(); ok_();
ok(sal('P2600012', 'ub') === 0 && sal('P2600012', 'dp') === 1000000, 'Setelah RI proporsional: Unbill 0, sisa Uang Muka 1 jt');
ok(!riRow('TRS26110031') && /TRS26110031/.test(q('#riDT').textContent), 'Incoming yang sudah ditagih pindah ke Sudah ditagih');
riTab('inc'); ok(qa('#riSub [data-risub]').length === 2 && !$('riPanOpen').classList.contains('hidden') && $('riPanDone').classList.contains('hidden'), 'Invoice Umum: sub-tab Belum ditagih (default) / Sudah ditagih');
click(q('[data-risub="done"]')); ok($('riPanOpen').classList.contains('hidden') && !$('riPanDone').classList.contains('hidden') && /TRS26110031/.test($('riPanDone').textContent), 'Sub-tab Sudah ditagih: daftar Invoice Umum');
click(q('[data-risub="open"]'));
incOpen('HIS', 'P2600012'); incFill({}, 'full'); ok(QT('[data-f="pot"]').textContent === '0' && QT('[data-f="ub"]').textContent === '5,000,000', 'Incoming 50% berikutnya: tanpa potongan, Unbill 5 jt'); await incSave();
riOpen(lastInc()); ok(q('#fiPoT [data-dplast]') && !q('#fiPoT [data-dpm]') && $('fiPot').textContent === '1,000,000' && $('fiRp').textContent === '4,440,000', 'Tagihan terakhir PO: sisa DP 1 jt wajib dipotong habis (Full otomatis)'); W.closeDlg();
await riUmum(lastInc(), 'INV/HIS/P2'); ok(sal('P2600012', 'dp') === 0, 'Uang Muka PO-012 habis');
ok(sal('P2600012', 'ub') === 0 && sal('P2600012', 'deb') === 10000000, 'Akhir: Unbill 0, Biaya 10 jt');
nav('po'); { const d = qa('#poT tr[data-row="PO-012/MP/11/2026"] .step-dot'); ok(d[4].classList.contains('done') && d[5].classList.contains('done') && d[6].classList.contains('active') && q('#poT tr[data-row="PO-012/MP/11/2026"] .status-badge').textContent === 'Menunggu Payment', 'PO-012: Incoming Complete, RI Umum selesai, posisi Payment pelunasan'); }

// ===== PO-010 trainer subcont tanpa DP, PO-013 sampling air limbah, PO-008 DP 100% =====
incOpen('TRN', 'P2600010'); incFill({}, 'full'); ok(QT('[data-f="ub"]').textContent === '15,000,000' && /Biaya/.test(QT('[data-f="jv"]').textContent) && !/1070-10-8/.test(QT('[data-f="jv"]').textContent), 'Jasa tanpa DP: Dr Biaya / Cr Unbill 15 jt'); await incSave();
const inc10 = lastInc();
incOpen('LAB', 'P2600013'); incFill({}); setVal(QT('.ifT [data-qq="1"]'), '20'); ok(QT('.ifT [data-q="1"]').value === '40' && QT('.ifT [data-rp="1"]').value === '1100000', 'Jasa bisa diisi Qty: 20 Titik → 40% → Rp 1.100.000'); setVal(QT('.ifT [data-q="1"]'), '50'); ok(QT('.ifT [data-qq="1"]').value === '25', 'Isi % → Qty ikut (25 Titik)'); incFill({1: 40}); ok(/Biaya/.test(QT('[data-f="jv"]').textContent) && QT('[data-f="V"]').textContent === '1,100,000', 'Jasa parsial 40%: Dr Biaya 1,1 jt (sebesar yang diterima, bukan nilai PO penuh)'); await incSave();
const inc13a = lastInc();
riOpen(inc10); ok(!$('fiFp') && $('fiNonPkp') && /non-PKP/.test($('fiNonPkp').textContent) && $('fiRp').textContent === '15,000,000', 'Supplier non-PKP: tanpa faktur pajak, PPN 0, total 15.000.000'); W.closeDlg();
await riUmum(inc10, 'INV/TRN/1'); ok(sal('P2600010', 'ub') === 0, 'PO-010 tanpa DP: Incoming → Receive Invoice Umum, Unbill 0');

// ===== PO-014 contoh foto "PO 2": 100.000, DP 20% =====
await riSave('dp', 'PO-014/MP/11/2026', 1, 'INV/LAB/DP');
ok(sal('P2600014', 'dp') === 20000 && W.eval("sal(po('P2600014'),'ppn')") === 2200 && sal('P2600014', 'hut') === 22200, 'Foto: DP Uang Muka 20.000 + PPN 2.200 / Hutang 22.200');
incOpen('LAB', 'P2600014'); ok(!!$('ifDpWarn'), 'PO-014 DP belum dibayar: peringatan tampil'); incFill({}, 'full'); ok(QT('[data-f="V"]').textContent === '100,000' && QT('[data-f="pot"]').textContent === '0' && QT('[data-f="ub"]').textContent === '100,000' && /Biaya/.test(QT('[data-f="jv"]').textContent), 'Incoming PO-014: Biaya 100.000 / Unbill 100.000 (DP dipotong di Receive Invoice)');
// PO-R-42: PO ber-DP = 1 Incoming 1 PO. PO-014 (DP) dipilih → PO-013 terkunci, tidak bisa digabung
ok(q('#ifDocs [data-ifck="P2600013"]').disabled && q('#ifDocs [data-ifpo="P2600013"]').disabled && /Incoming sendiri/.test(q('#ifDocs tr[data-row="PO-013/MP/11/2026"]').textContent), 'PO-014 (ada DP) dipilih: PO-013 terkunci, tidak bisa digabung');
W.eval("document.querySelector('#ifDocs [data-ifpo=\"P2600013\"]').disabled=false"); click(q('#ifDocs [data-ifpo="P2600013"]')); ok(/Tidak bisa digabung/.test($('dlgB').textContent) && /1 Incoming untuk 1 PO/.test($('dlgB').textContent), 'Paksa gabung PO ber-DP: ditolak dengan pesan'); ok_(); ok(W.eval('U.inc.sel.length') === 1, 'Tetap 1 PO dipilih');
await incSave(); const incM = lastInc();
ok(W.eval(`S.inc.filter(x=>x.no==='${incM}').length`) === 1, 'Incoming PO-014 (DP) berdiri sendiri: 1 Incoming 1 PO');
incOpen('LAB', 'P2600013'); incFill({}, 'full'); ok(QT('.ifT [data-q="1"]').value === '60' && QT('.ifT [data-q="1"]').disabled, 'PO-013 Penuh: sisa 60%, terkunci');
await incSave(); const inc13b = lastInc();
riTab('inc'); ok(riRow(incM) && riRow(inc13b) && riRow(inc13a), 'Receive Invoice Umum: tiap Incoming 1 baris');
riOpen(incM); ok(q('#fiPoT [data-dplast]') && $('fiPot').textContent === '20,000' && $('fiRp').textContent === '88,800' && /80,000/.test($('dlgB').textContent) && /8,800/.test($('dlgB').textContent), 'Foto: tagihan terakhir PO-014 potong DP 20.000 (Full); DPP 80.000 + PPN 8.800 = 88.800');
W.closeDlg();
await riUmum(incM, 'INV/LAB/0098');
riTab('inc'); ok(!riRow(incM) && riRow(inc13b), 'Hanya Incoming PO-014 yang ditagih');
await riUmum(inc13a, 'INV/LAB/0097'); await riUmum(inc13b, 'INV/LAB/0099');
riTab('inc'); ok(!riRow(inc13a) && !riRow(inc13b), 'PO-013: 2 Incoming = 2 Receive Invoice (1 RI = 1 Incoming)');
// PO-R-34 / PO-R-42: contoh gabung 1 Incoming 2 PO tanpa DP (PT SINERGI AUDIT NUSANTARA PO-001 + PO-002), PO-003 (DP) terkunci
incOpen('SAN', 'P2600001'); ok(!q('#ifDocs [data-ifck="P2600002"]').disabled && q('#ifDocs [data-ifck="P2600003"]').disabled && /Ada DP: Incoming sendiri/.test(q('#ifDocs tr[data-row="PO-003/MP/11/2026"]').textContent), 'PO-001 dipilih: PO-002 (tanpa DP) bisa dicentang, PO-003 (DP) terkunci');
incFill({}, 'full');
{ const c = q('#ifDocs [data-ifck="P2600002"]'); c.checked = true; c.dispatchEvent(new W.Event('change', {bubbles: true})); }
ok(/2 dipilih/.test($('ifDocHint').textContent) && qa('#ifDocs [data-ifck]:checked').length === 2, 'Centang PO kedua: 2 PO dipilih dalam 1 Incoming');
ok(!q('#ifTabs') && $('ifP-P2600001') && $('ifP-P2600002') && /PO 1 dari 2/.test($('ifP-P2600001').textContent) && /sudah diisi/.test($('ifP-P2600001').textContent) && /belum diisi/.test($('ifP-P2600002').textContent) && /1 PO belum diisi/.test($('ifTot').textContent), '2 PO dalam 1 Incoming: semua PO tampil sekaligus (bukan tab), status isi per PO');
ok(qa('#ifP-P2600001 [data-f="jv"] tbody tr').length >= 2 && /3,500,000/.test(q('#ifP-P2600001 [data-f="jv"]').textContent) && /Preview jurnal PO-001/.test($('ifP-P2600001').textContent), 'Preview jurnal per PO: PO-001 punya jurnal sendiri');
click($('ifSave')); ok(/PO-002\/MP\/11\/2026: Pilih <b>Jenis Penerimaan/.test($('dlgB').innerHTML), 'Simpan menyebut PO yang belum diisi'); ok_();
incFill({}, 'full'); ok(/2,500,000/.test(q('#ifP-P2600002 [data-f="jv"]').textContent) && q('#ifP-P2600001 [data-mode="full"]').checked && $('ifP-P2600001').querySelector('[data-f="V"]').textContent === '3,500,000', 'Isi PO-002: isian PO-001 tetap, jurnal PO-002 sendiri');
ok(q('#ifTot [data-t="V"]').textContent === '6,000,000' && q('#ifTot [data-t="ub"]').textContent === '6,000,000' && /Semua PO sudah diisi/.test($('ifTot').textContent), 'Total Incoming 2 PO: 6.000.000');
await incSave(); const incS = lastInc(); const k1 = incS + '|P2600001', k2 = incS + '|P2600002';
ok(W.eval(`S.inc.filter(x=>x.no==='${incS}').length`) === 2 && W.eval(`S.jur.filter(j=>j.no==='${incS}').length`) === 2, '1 nomor Incoming, 2 baris PO, jurnal per PO');
nav('inc'); ok(/2 PO dalam 1 Incoming/.test(q(`#incT tr[data-row="${incS}"]`).textContent), 'Daftar Incoming: 1 baris dokumen berisi 2 PO');
incOpen('SAN', 'P2600003'); ok(!q('#ifDocs [data-ifck="P2600003"]').disabled && W.eval('U.inc.sel.join()') === 'P2600003', 'PO-003 (DP) bisa dibuat Incoming sendiri'); click($('ifClose'));
riTab('inc'); ok(riRow(incS) && /2 PO dalam Incoming ini/.test(riRow(incS).textContent), 'Receive Invoice Umum: Incoming 2 PO tampil 1 baris');
riOpen(incS); ok(qa('#fiPoT tbody tr').length === 2 && $('fiRp').textContent === '6,660,000', 'Form RI: 2 PO ditagih sekaligus, 6 jt + PPN 660.000'); W.closeDlg();
await riUmum(incS, 'INV/SAN/1201');
nav('inc'); ok(/Sudah ditagih/.test(q(`#incT tr[data-row="${incS}"]`).textContent), 'Incoming 2 PO: Sudah ditagih dalam 1 Receive Invoice');
ok(W.eval("S.rq.find(r=>r.inv==='INV/SAN/1201').alloc.length") === 2 && W.eval(`S.jur.filter(j=>j.jenis==='Receive Invoice Umum'&&j.ref==='INV/SAN/1201').length`) === 2, 'RI 1 Incoming 2 PO: jurnal tetap per PO');
const rq14 = W.eval(`S.rq.find(r=>r.inv==='INV/LAB/0099')`);
ok(rq14.tot === 1831500 && rq14.alloc.length === 1 && rq14.inc.join() === inc13b && rq14.kep === 'Pembayaran PO : PO-013/MP/11/2026 (PT LABORATORIUM LINGKUNGAN NUSANTARA)', 'RI Incoming PO-013 sisa 60%: 1.650.000 + PPN = 1.831.500');
ok(sal('P2600014', 'ub') === 0 && sal('P2600014', 'dp') === 0 && sal('P2600013', 'ub') === 0, 'PO-014 & PO-013: Unbill 0, Uang Muka 0');
nav('po'); click(q('#poT [data-pv="P2600014"]')); ok(/INV\/LAB\/0098/.test($('dlgB').textContent) && /88,800/.test($('dlgB').textContent), 'View PO: Receive Invoice Umum tampil'); W.closeDlg();
keep(); open(HTML_RP, 'request-payment.html');
ok(W.eval(`(()=>{const d=doc('${rq14.no}');return d&&d.kat==='PO'&&d.ppnLock&&d.dpp===${rq14.tot - rq14.ppn}&&tax(d).net===${rq14.tot};})()`), 'RI Receive Invoice Umum masuk Request Payment, PPN terkunci');
W.eval(`doc('${rq14.no}').pph23=true`); ok(W.eval(`tax(doc('${rq14.no}')).net`) === rq14.tot - Math.ceil((rq14.tot - rq14.ppn) * .02), 'PPh 23 tetap bisa dipilih Finance (dasar DPP)'); W.eval(`doc('${rq14.no}').pph23=false`);
keep(); open(HTML_PO, 'index.html');
await riSave('dp', 'PO-008/MP/11/2026', 1, 'INV/KMI/DP');
incOpen('KMI', 'P2600008'); incFill({}, 'full'); ok(QT('[data-f="pot"]').textContent === '10,000,000' && QT('[data-f="ub"]').textContent === '0', 'Contoh foto: Dr Biaya 10 jt / Cr Uang Muka 10 jt, Unbill 0'); await incSave();

// ===== PO-011 DP bertahap: DP 10% + DP 20% + Progress 70% (Receive Invoice DP tanpa Partial) =====
riTab('dp'); ok(/tidak ada Partial/.test($('riDpNote').textContent), 'Catatan: Receive Invoice DP tidak ada Partial');
ok(/DP ke-1 dari 2/.test(q('#riT tr[data-row="PO-011/MP/11/2026|1"]').textContent) && /DP ke-2 dari 2/.test(q('#riT tr[data-row="PO-011/MP/11/2026|2"]').textContent), 'DP bertahap: 2 termin DP, label DP ke-n dari 2');
click(riBtn('PO-011/MP/11/2026', 1)); ok(/2,220,000/.test($('dlgB').textContent) && /DP ke-1 dari 2/.test($('fiDpNote').textContent) && /penuh/.test($('fiDpNote').textContent), 'Form DP ke-1: nilai penuh termin 10% (2 jt + PPN), tanpa isian Partial'); W.closeDlg();
await riSave('dp', 'PO-011/MP/11/2026', 1, 'INV/KMI/DP1');
incOpen('KMI', 'P2600011'); ok(/Receive Invoice DP dulu/.test($('dlgB').textContent) && /20%/.test($('dlgB').textContent), 'Incoming ditolak: DP ke-2 (20%) belum di-Receive Invoice'); ok_();
await riSave('dp', 'PO-011/MP/11/2026', 2, 'INV/KMI/DP2');
ok(W.eval("sal(po('P2600011'),'dp')") === 6000000, 'Uang Muka PO-011 = 2 jt + 4 jt');
incOpen('KMI', 'P2600011'); ok(!!QT('[data-mode]'), 'Setelah semua termin DP di-Receive Invoice, Incoming bisa dibuat'); ok(!!$('ifDpWarn') && /DP belum dibayar/.test($('ifDpWarn').textContent) && /DP 10%/.test($('ifDpWarn').textContent) && /DP 20%/.test($('ifDpWarn').textContent), 'DP sudah Receive Invoice tapi belum dibayar: Incoming boleh dengan peringatan'); nav('po');

// ===== PO-R-48: RFQ → perbandingan → pemilihan → approval pemilihan → Create PO; penunjukan langsung =====
nav('rfq'); ok(qa('#rfqT tbody tr[data-row]').length === 3 && /Menunggu Approval/.test(q('#rfqT tr[data-row="RFQ-2611-001"]').textContent) && /Menunggu Penawaran/.test(q('#rfqT tr[data-row="RFQ-2611-002"]').textContent) && /1 \/ 2/.test(q('#rfqT tr[data-row="RFQ-2611-002"]').textContent) && /Disetujui/.test(q('#rfqT tr[data-row="RFQ-2611-003"]').textContent), 'Daftar RFQ contoh: Menunggu Approval / Menunggu Penawaran (1 dari 2 penawaran) / Disetujui');
nav('po'); click($('poAdd')); { const c = q('[data-prchk="PRN26110060"]'); ok(c.disabled && /RFQ-2611-001/.test(c.closest('tr').textContent), 'Create PO: PR yang sedang RFQ tidak bisa dicentang (tag nomor RFQ)'); }
check(q('[data-prchk="PRN26110056"]')); click($('pfPrGo')); ok($('pdR') && /Penunjukan langsung/.test($('dlgT').textContent), 'PR tanpa RFQ: wajib alasan penunjukan langsung'); ok_(); ok(/alasan penunjukan langsung/.test($('dlgErr').textContent), 'Alasan penunjukan langsung wajib'); W.closeDlg(); click($('pfPrBack'));
nav('rfq'); click($('rfqAdd')); ok(!q('#rnItT tr[data-prh="PRN26110060"]') && q('#rnItT tr[data-prh="PRN26110056"]'), 'Pop-up item: item PR yang sudah RFQ tidak muncul');
check(q('[data-rnprall="PRN26110056"]')); ok_(); click($('rnSave')); ok(/Supplier belum dipilih/.test($('dlgB').textContent), 'Supplier wajib dipilih'); ok_();
click($('rnSupBtn')); check(q('[data-rnsupk="HIS"]')); check(q('[data-rnsupk="KMI"]')); ok_(); click($('rnSave')); await flush(); ok_();
const rfqN = 'RFQ-2611-004'; ok(W.eval(`rfqOf('${rfqN}').sup.length`) === 2 && /Menunggu Penawaran/.test($('rfqBody').textContent) && $('rfqFlow') && qa('#rdSupT tbody tr').length === 2 && /RFQ-2611-004-002/.test($('rdSupT').textContent), 'RFQ baru: 2 supplier, sub nomor -001 / -002, status Menunggu Penawaran');
ok($('rdHowTo') && /Supplier tidak login ke sistem/.test($('rdHowTo').textContent) && /Purchasing menyalin isi surat penawaran/.test($('rdHowTo').textContent) && /Harga dari supplier/.test(q('#rdSupT thead').textContent) && /Menunggu balasan/.test(q('#rdSupT').textContent), 'PO-R-75: panduan cara mengisi + kolom Harga dari supplier');
ok(qa('#rdSupT .gear').length === 2 && !q('#rdSupT button[data-rfqq]'), 'Aksi supplier di RFQ pakai gear'); click(q('#rdSupT tr[data-row="HIS"] [data-gear]')); ok(q('#rdSupT tr[data-row="HIS"] .gear').classList.contains('on') && /Catat harga dari supplier/.test(q('#rdSupT tr[data-row="HIS"] .gear-m').textContent) && /Tidak menawar/.test(q('#rdSupT tr[data-row="HIS"] .gear-m').textContent), 'Gear: Input penawaran, Tidak menawar, Print, Email');
click(q('#rdSupT [data-rfqpr="HIS"]')); ok(/REQUEST FOR QUOTATION/.test($('rfqDoc').textContent) && /RFQ-2611-004-001/.test($('rfqDoc').textContent) && !/Batas penawaran/.test($('rfqDoc').textContent), 'Print RFQ: dokumen permintaan penawaran per supplier'); W.closeDlg();
click(q('#rdSupT [data-rfqml="KMI"]')); ok($('rmTo').value === 'tagihan@konsultanmutu.co.id' && /RFQ-2611-004-002\.pdf/.test($('rmAtt').textContent), 'Email RFQ ke supplier'); ok_(); await flush(); ok_(); ok(/terkirim 1x/.test(q('#rdSupT tr[data-row="KMI"]').textContent), 'RFQ terkirim tercatat');
click(q('#rdSupT [data-rfqq="HIS"]')); ok(/Catat harga dari supplier/.test($('dlg').textContent) && /Diisi Purchasing, bukan supplier/.test($('dlg').textContent), 'PO-R-75: form Catat harga dari supplier diisi Purchasing'); ok_(); ok(/harga penawaran/.test($('dlgErr').textContent), 'Harga penawaran wajib'); setVal(q('[data-rqp="1"]'), '6200000'); ok(qa('#rqTopT tbody tr').length === 1 && q('[data-rtg="0"]').value === 'PROGRESS' && q('[data-rtpct="0"]').value === '100' && /Total 100%/.test($('rqTopSum').textContent) && q('[data-rtv="0"]').textContent === '6,882,000', 'Input penawaran: TOP terstruktur seperti PO, default Progress 100%, nilai dari total penawaran'); ok($('rqFileF') && $('rqFileF').type === 'file' && !/\*/.test($('rqLead').closest('.pf-f').querySelector('label').textContent) && /opsional/.test($('rqValid').closest('.pf-f').textContent) && /opsional/.test($('rqFileF').closest('.pf-f').textContent), 'Lead time, berlaku s.d., upload file penawaran: opsional, file berupa upload'); setVal($('rqFile'), 'penawaran.docx'); ok_(); ok(/pdf, jpg, atau png/.test($('dlgErr').textContent), 'File penawaran hanya pdf / jpg / png'); setVal($('rqFile'), 'Penawaran-HIS.pdf'); ok_(); ok($('rdClose').disabled && /1 supplier belum ada harga/.test($('rdCloseTxt').textContent), 'Tutup penawaran terkunci selama ada supplier belum ada penawaran'); ok(!$('rdTabs') && $('rdPick').classList.contains('hidden') && !$('rdAjukan') && /tutup penawaran untuk lanjut ke Perbandingan Penawaran/.test($('rdMenuNote').textContent), 'PO-R-68: menu RFQ tanpa sub-tab; pemilihan baru di menu Perbandingan Penawaran setelah penawaran ditutup');
click(q('#rdSupT [data-rfqq="KMI"]')); setVal(q('[data-rqp="1"]'), '5900000'); setVal($('rqLead'), '3 hari');
setVal(q('[data-rtpct="0"]'), '30'); ok_(); ok(/Total TOP harus 100%/.test($('dlgErr').textContent), 'TOP penawaran harus total 100%');
setVal(q('[data-rtg="0"]'), 'DP', 'change'); setVal(q('[data-rtket="0"]'), 'Sebelum mulai'); click($('rqTopAdd')); ok(qa('#rqTopT tbody tr').length === 2 && q('[data-rtpct="1"]').value === '70' && q('[data-rtg="1"]').value === 'PROGRESS', 'Tambah termin: sisa 70% Progress'); setVal(q('[data-rtket="1"]'), 'Setelah laporan'); ok_();
ok(!$('rdClose').disabled && /Semua supplier sudah ada status/.test($('rdCloseTxt').textContent), 'Semua supplier sudah penawaran: Tutup penawaran aktif'); click($('rdClose')); ok_(); await flush(); ok(W.eval(`rfqOf('RFQ-2611-004').closed`) === true && !$('pg-cmp').classList.contains('hidden') && $('pg-rfq').classList.contains('hidden') && /menu Perbandingan Penawaran/.test($('dlgB').textContent) && !q('#rdTabs'), 'PO-R-68: tutup penawaran → pindah ke menu Perbandingan Penawaran (tanpa sub-tab)'); ok_();
ok(q('.sidebar [data-go="cmp"]').classList.contains('active') && /Menu Perbandingan Penawaran/.test($('rdMenuNote').textContent) && !$('rfqBody').innerHTML, 'Menu Perbandingan Penawaran aktif; halaman RFQ dikosongkan');
nav('rfq'); ok(/Perbandingan Penawaran/.test(q('#rfqBody .box-header').textContent), 'Daftar RFQ: perbandingan dilanjutkan di menu Perbandingan Penawaran'); click(q(`#rfqT [data-rfqd="RFQ-2611-004"]`)); ok($('rdToCmp') && $('rdPick').classList.contains('hidden') && $('rdClosedNote'), 'Menu RFQ: RFQ yang sudah ditutup hanya menampilkan penawaran + tombol Buka perbandingan'); click($('rdToCmp')); ok(!$('pg-cmp').classList.contains('hidden') && q('#rdPickT'), 'Buka perbandingan → menu Perbandingan Penawaran');
nav('cmp'); ok(q('#cmpT tr[data-row="RFQ-2611-004"]') && /Bandingkan/.test(q('#cmpT tr[data-row="RFQ-2611-004"]').textContent) && !q('#cmpT tr[data-row="RFQ-2611-002"]') && /PT KONSULTAN MUTU INDONESIA/.test(q('#cmpT tr[data-row="RFQ-2611-004"]').textContent), 'Daftar Perbandingan: hanya RFQ yang penawarannya ditutup, kolom termurah'); click(q('#cmpT [data-cmpd="RFQ-2611-004"]'));
ok(W.eval(`JSON.stringify(rfqOf('RFQ-2611-004').sup.find(x=>x.k==='KMI').q.top.map(t=>t.grp+t.pct))`) === '["DP30","PROGRESS70"]' && /DP 30% \(Sebelum mulai\) · Progress 70%/.test($('rfqCmp').textContent) && /minta DP/.test($('rfqCmp').textContent), 'TOP penawaran tersimpan terstruktur, tampil di perbandingan + tanda minta DP');
ok(/Perbandingan/.test($('cmpBody').textContent) && q('#rfqCmp') && /Termurah/.test(qa('#rfqCmp thead th')[2].textContent) && /6,882,000/.test($('rfqCmp').textContent) && /6,549,000/.test($('rfqCmp').textContent), 'Tabel perbandingan: total + PPN per supplier, termurah ditandai');
ok(q('#rdPickT') && qa('#rdPickT tbody tr').length === 1 && /Termurah/.test(q('#rdPickT [data-rdpick="KMI"]').closest('td').textContent) && $('rdPickMin') && /Belum ada pemenang/.test($('rdPickSum').textContent), 'PO-R-73: pemilihan per item (baris = item, kolom = supplier + TOP / lead time, termurah ditandai)'); click($('rdAjukan')); ok(/Pilih supplier/.test($('dlgB').textContent), 'Pemenang wajib dipilih'); ok_();
check(q('[data-rdpick="KMI"]')); setVal($('rdAls'), 'Harga terendah dan jadwal 3 hari'); click($('rdAjukan')); ok(/PIC RFQ dan tabel perbandingan/.test($('dlgB').textContent), 'PIC RFQ dan tabel perbandingan wajib'); ok_();
check(q('[data-rdpick="KMI"]')); setVal($('rdAls'), 'Harga terendah dan jadwal 3 hari'); setVal($('rdTim'), 'Fikri (Consulting), Budi (Purchasing)'); click($('rdAjukan')); await flush(); ok_();
ok(W.eval(`rfqSt(rfqOf('${rfqN}'))`) === 'Menunggu Approval' && /Pemenang/.test($('rdPickInfo').textContent), 'Pemilihan diajukan: Menunggu Approval');
nav('rfqa'); ok(q(`#rfqaT tr[data-row="${rfqN}"]`) && q('#rfqaT tr[data-row="RFQ-2611-001"]'), 'Approval Pemilihan Supplier: daftar menunggu');
click(q(`#rfqaT [data-rfqa="${rfqN}"]`)); ok(q('#rfqaCmp') && /Harga terendah/.test($('rfqaPick').textContent), 'Approval: tabel perbandingan + alasan pemilihan');
click($('raRej')); ok_(); ok(/alasan reject/.test($('dlgErr').textContent), 'Reject pemilihan wajib alasan'); setVal($('raR'), 'Minta penawaran ulang HIS'); ok_();
ok(W.eval(`rfqSt(rfqOf('${rfqN}'))`) === 'Ditolak', 'Pemilihan ditolak kembali ke Purchasing');
nav('cmp'); click(q(`#cmpT [data-cmpd="${rfqN}"]`)); ok(/Minta penawaran ulang/.test($('rdRej').textContent) && $('rdAjukan'), 'Detail RFQ: alasan tolak tampil, bisa ajukan lagi'); click($('rdAjukan')); await flush(); ok_();
nav('rfqa'); click(q(`#rfqaT [data-rfqa="${rfqN}"]`)); click($('raOk')); ok_(); await flush(); ok_(); ok(W.eval(`rfqSt(rfqOf('${rfqN}'))`) === 'Disetujui', 'Pemilihan disetujui');
nav('cmp'); click(q(`#cmpT [data-cmpd="${rfqN}"]`)); click($('rdPo')); await flush();
ok($('pfSup').value === 'PT KONSULTAN MUTU INDONESIA' && q('#pfItems [data-fi="price"]').value === '5900000' && /Dari RFQ-2611-004/.test($('pfSrc').textContent), 'Create PO dari RFQ: supplier pemenang, harga penawaran, sumber RFQ tampil');
ok(qa('#pfTop tbody tr').length === 2 && q('#pfTop [data-ft="grp"]').value === 'DP' && qa('#pfTop [data-ft="pct"]')[1].value === '70', 'Create PO dari RFQ: TOP penawaran pemenang disalin (DP 30% + Progress 70%)'); click($('pfSave')); ok_();
{ const pn = W.eval(`rfqOf('${rfqN}').po`); ok(pn && W.eval(`po('${pn}').rfq`) === rfqN && W.eval(`rfqSt(rfqOf('${rfqN}'))`) === 'PO Dibuat', 'PO tersimpan dengan sumber RFQ; status RFQ PO Dibuat');
  nav('apv'); click(q(`#apvT tr[data-row="${W.eval(`po('${pn}').surat`)}"] [data-ap]`)); ok(/Dari RFQ-2611-004/.test($('apSrc').textContent) && /Harga terendah/.test($('apSrc').textContent), 'Approval PO: sumber RFQ + alasan pemilihan tampil'); click($('apBack')); }
{ const p15 = W.eval("S.po.find(p=>p.direct)"); ok(p15 && /Supplier langganan/.test(p15.direct), 'PO tanpa RFQ menyimpan alasan penunjukan langsung'); }
nav('cmp'); click(q('#cmpT [data-cmpd="RFQ-2611-003"]')); click($('rdPo')); await flush(); ok(/PT MITRA|CV MITRA TRAINING INDONESIA/.test($('pfSup').value) && q('#pfItems [data-fi="price"]').value === '4800000' && q('#pfTop [data-ft="grp"]').value === 'PROGRESS', 'Contoh RFQ-0003 disetujui: Create PO terisi TRN 4.800.000 + TOP Progress 100%'); click($('pfBack'));

// PO-R-52: tidak menawar
nav('rfq'); click(q('#rfqT [data-rfqd="RFQ-2611-002"]')); ok($('rdClose').disabled, 'RFQ-0002: SAN belum ada penawaran, belum bisa ditutup');
click(q('#rdSupT [data-rfqno="SAN"]')); ok_(); ok(/Pilih alasan/.test($('dlgErr').textContent), 'Tidak menawar wajib alasan'); setVal($('rnoSel'), 'Tidak membalas'); ok_();
ok(/Tidak menawar/.test(q('#rdSupT tr[data-row="SAN"]').textContent) && !$('rdClose').disabled && /1 tidak menawar/.test($('rdCloseTxt').textContent), 'Supplier tidak menawar: penawaran bisa ditutup');
click($('rdClose')); ok_(); await flush(); ok_(); ok(/tidak menawar: PT SINERGI AUDIT NUSANTARA/.test($('rdPick').textContent) && qa('#rdPickT tbody tr').length === 1, 'Perbandingan hanya penawaran masuk; supplier tidak menawar dicatat');
nav('rfq'); click(q('#rfqT [data-rfqd="RFQ-2611-002"]')); click($('rdReopen')); ok(W.eval("rfqOf('RFQ-2611-002').closed") === false && q('[data-rfqyes="SAN"]'), 'Buka kembali penawaran (sebelum diajukan approval)');

// PO-R-54: PR dengan RFQ disetujui bisa dipilih di Create PO → otomatis pakai hasil RFQ
nav('po'); click($('poAdd')); { const c = q('[data-prchk="PRN26110062"]'); ok(!c.disabled && /Disetujui · PO dari hasil RFQ/.test(c.closest('tr').textContent), 'Create PO: PR dengan RFQ disetujui bisa dicentang (tag hijau)'); }
check(q('[data-prchk="PRN26110062"]')); check(q('[data-prchk="PRN26110054"]')); click($('pfPrGo')); ok(/PO dari hasil RFQ/.test($('dlgB').textContent), 'PR RFQ disetujui tidak dicampur PR lain'); ok_(); check(q('[data-prchk="PRN26110054"]'), false);
click($('pfPrGo')); await flush(); ok(!$('pdR') && $('pfSup').value === 'CV MITRA TRAINING INDONESIA' && q('#pfItems [data-fi="price"]').value === '4800000' && /Dari RFQ-2611-003/.test($('pfSrc').textContent), 'Proses PO dari PR ber-RFQ disetujui: tanpa penunjukan langsung, terisi hasil RFQ'); click($('pfBack'));

// PO-R-55 / PO-R-56 / PO-R-63: e-commerce cukup 1 supplier; tanpa platform / nama toko
nav('sup'); ok(/E-COMMERCE/.test(q('#supT tr[data-row="ECO"]').textContent) && /harga tayang & link dicatat per RFQ/.test(q('#supT tr[data-row="ECO"]').textContent), 'Master Supplier: 1 supplier E-COMMERCE generik');
click($('supAdd')); setVal($('sfNama'), 'SHOPEE · TOKO ATK MAKMUR'); setVal($('sfJenis'), 'ecom', 'change'); click($('sfSave')); ok(/sudah ada/.test($('dlgB').textContent) && /Cukup 1/.test($('dlgB').textContent), 'Supplier e-commerce kedua ditolak (cukup 1)'); ok_(); click($('sfBack'));
nav('rfq'); click($('rfqAdd')); check(q('[data-rnprall="PRN26110053"]')); ok_(); click($('rnSupBtn')); check(q('[data-rnsupk="ECO"]')); check(q('[data-rnsupk="HIS"]')); ok_(); click($('rnSave')); await flush(); ok_();
{ const rn = W.eval("S.rfq[S.rfq.length-1].no"); click($('rdAddEco')); ok(qa('#rdSupT tr[data-row^="ECO"]').length === 2 && q('#rdSupT tr[data-row="ECO-2"]'), 'Tambah toko e-commerce: baris kedua (supplier tetap E-COMMERCE)');
  click(q('#rdSupT tr[data-row="ECO"] [data-gear]')); const m = q('#rdSupT tr[data-row="ECO"] .gear-m').textContent; ok(/Input harga marketplace/.test(m) && !/Print RFQ/.test(m) && !/Email RFQ/.test(m), 'E-commerce di RFQ: tanpa Print / Email, Input harga marketplace');
  click(q('#rdSupT [data-rfqq="ECO"]')); setVal(q('#reT [data-rqp="1"]'), '400000'); ok(!$('rePlat') && !$('reToko') && /platform dan nama toko tidak perlu diisi/.test($('dlgB').textContent), 'PO-R-63: Input harga marketplace tanpa platform / nama toko');
  ok_(); ok(/Link produk wajib/.test($('dlgErr').textContent), 'Link produk wajib'); setVal($('reLink'), 'tokopedia.com/samplingjaya/1'); ok_(); ok(/Screenshot halaman produk wajib/.test($('dlgErr').textContent), 'Screenshot wajib'); setVal($('reFile'), 'ss-produk.png'); setVal($('reOngkir'), '25000'); ok($('reTop').value === 'DP 100% (bayar di muka)', 'TOP e-commerce otomatis DP 100%'); ok_();
  ok(/E-commerce/.test(q('#rdSupT tr[data-row="ECO"]').textContent) && !/Tokopedia|toko belum/.test(q('#rdSupT tr[data-row="ECO"]').textContent) && /Harga dicatat/.test(q('#rdSupT tr[data-row="ECO"]').textContent), 'Baris e-commerce: tanpa platform / nama toko');
  click(q('#rdSupT [data-rfqq="ECO-2"]')); setVal(q('#reT [data-rqp="1"]'), '420000'); setVal($('reLink'), 'shopee.co.id/labsupply/9'); setVal($('reFile'), 'ss-2.png'); ok_();
  click(q('#rdSupT [data-rfqq="HIS"]')); setVal(q('[data-rqp="1"]'), '450000'); ok_(); click($('rdClose')); ok_(); await flush();
  ok(qa('#rfqCmp thead th').length === 4 && /Ongkos kirim/.test($('rfqCmp').textContent) && /1,625,000/.test($('rfqCmp').textContent) && /Harga tayang per/.test($('rfqCmp').textContent) && /ss-produk\.png/.test($('rfqCmp').textContent) && /E-commerce/.test(qa('#rfqCmp thead th')[1].textContent) && /E-commerce #2/.test(qa('#rfqCmp thead th')[3].textContent) && /4\.5|3\.5/.test(qa('#rfqCmp thead th')[2].textContent), 'Perbandingan: 2 harga e-commerce + vendor (dengan penilaian), ongkir, harga tayang, bukti');
  check(q('[data-rdpick="ECO"]')); setVal($('rdAls'), 'Termurah'); setVal($('rdTim'), 'Purchasing'); click($('rdAjukan')); await flush(); ok_();
  nav('rfqa'); ok(/E-commerce/.test(q(`#rfqaT tr[data-row="${rn}"]`).textContent), 'Approval: pemenang e-commerce tampil'); click(q(`#rfqaT [data-rfqa="${rn}"]`)); click($('raOk')); ok_(); await flush(); ok_();
  nav('rfq'); click(q(`#rfqT [data-rfqd="${rn}"]`)); click($('rdPo')); await flush(); ok($('pfSup').value === 'E-COMMERCE' && q('#pfTop [data-ft="grp"]').value === 'DP' && q('#pfTop [data-ft="pct"]').value === '100' && /E-commerce · tokopedia\.com\/samplingjaya\/1/.test(W.eval('U.f.note')), 'Create PO dari e-commerce: supplier E-COMMERCE, TOP DP 100%, link produk di keterangan PO');
  ok($('pfOngkir').value === '25000' && $('pfOng').textContent === '25,000' && $('pfTot').textContent === '1,625,000', 'PO: field Ongkos kirim terisi dari penawaran, masuk total');
  setVal($('pfOngkir'), '-5'); click($('pfSave')); ok(/tidak boleh minus/.test($('dlgB').textContent), 'Ongkir minus ditolak'); ok_(); setVal($('pfOngkir'), '30000'); ok($('pfTot').textContent === '1,630,000', 'Ubah ongkir: total ikut');
  click($('pfSave')); ok_(); const pe = W.eval(`rfqOf('${rn}').po`); ok(W.eval(`po('${pe}').items.some(it=>it.ongkir&&it.price===30000&&it.nm==='Ongkos kirim')`) && W.eval(`totOf(po('${pe}'))`) === 1630000, 'PO tersimpan: ongkir jadi item Ongkos kirim (ikut Incoming / Receive Invoice)'); }

// PO-R-58: penawaran tanpa lead time / berlaku / file tetap bisa disimpan; tanda lewat masa berlaku
{ W.eval("(()=>{const r=rfqOf('RFQ-2611-001');r.sup.find(x=>x.k==='HIS').q.valid='2026-11-20';})()"); nav('rfq'); click(q('#rfqT [data-rfqd="RFQ-2611-001"]')); ok(/lewat masa berlaku/.test($('rfqCmp').textContent), 'Perbandingan: penawaran lewat masa berlaku ditandai'); }

// PO-R-59: spesifikasi detail (diminta di RFQ, ditawarkan supplier, terbawa ke PO)
nav('rfq'); click(q('#rfqT [data-rfqd="RFQ-2611-002"]')); ok(q('#rdItT textarea[data-rdspec="1"]') && /GRI Standards/.test(q('#rdItT [data-rdspec="1"]').value), 'Tab Penawaran: spesifikasi diminta per item, default dari deskripsi PR');
setVal(q('#rdItT [data-rdspec="1"]'), 'GRI 2021, termasuk assurance limited, 2 bahasa', 'change'); click(q('#rdSupT tr[data-row="KMI"] [data-gear]')); click(q('#rdSupT [data-rfqpr="KMI"]')); ok(/Spesifikasi: GRI 2021, termasuk assurance limited/.test($('rfqDoc').textContent), 'Print RFQ memuat spesifikasi diminta'); W.closeDlg();
click(q('#rdSupT [data-rfqq="KMI"]')); ok(/GRI 2021/.test($('rqT').textContent) && q('#rqT [data-rqs="1"]'), 'Input penawaran: spesifikasi diminta tampil + kolom spesifikasi ditawarkan'); setVal(q('#rqT [data-rqs="1"]'), 'GRI 2021, assurance oleh mitra, bahasa Indonesia saja'); ok_();
click($('rdClose')); ok_(); await flush(); ok(/Spesifikasi diminta: GRI 2021/.test($('rfqCmp').textContent) && /assurance oleh mitra, bahasa Indonesia saja/.test($('rfqCmp').textContent), 'Perbandingan: spesifikasi diminta vs ditawarkan');
ok(W.eval("rfqOf('RFQ-2611-002').sup.find(x=>x.k==='KMI').q.spec[1]") === 'GRI 2021, assurance oleh mitra, bahasa Indonesia saja', 'Spesifikasi ditawarkan tersimpan (opsional)');

// PO-R-60: approver pilih supplier lain (RFQ-0001: usulan LAB, approver pilih HIS)
nav('rfqa'); click(q('#rfqaT [data-rfqa="RFQ-2611-001"]')); ok($('raOther') && !$('raOther').disabled, 'Approval: tombol Pilih supplier lain');
click($('raOther')); ok(qa('#raOT tbody tr').length === 1 && q('#raOT [data-rao="LAB"]').checked && q('#raOT [data-rao="HIS"]'), 'PO-R-73: Pilih supplier lain per item; usulan Purchasing tercentang'); ok_(); ok(/berbeda dari usulan/.test($('dlgErr').textContent), 'Pemenang harus berbeda dari usulan');
check(q('#raOT [data-rao="HIS"]')); ok_(); ok(/Isi alasan memilih supplier lain/.test($('dlgErr').textContent), 'Alasan approver wajib'); setVal($('raOA'), 'Harga terendah, DP 30% bisa diterima'); ok_(); await flush(); ok_();
{ const r = W.eval("rfqOf('RFQ-2611-001')"); ok(r.st === 'Disetujui' && r.pick.items[1] === 'HIS' && r.apv.ovr.dari[1] === 'LAB' && r.pick.alasan.startsWith('Terakreditasi KAN'), 'Disetujui untuk supplier pilihan approver; usulan & alasan Purchasing tetap tercatat'); }
ok(/pemenang diubah approver: PT HIGIENE INDUSTRI SOLUSI/.test($('rfqaBody').textContent), 'Riwayat keputusan mencatat pilihan approver');
nav('rfq'); click(q('#rfqT [data-rfqd="RFQ-2611-001"]')); ok(/Dipilih approver \(berbeda dari usulan Purchasing\)/.test($('rdPickInfo').textContent) && /PT LABORATORIUM LINGKUNGAN NUSANTARA → PT HIGIENE INDUSTRI SOLUSI/.test($('rdPickInfo').textContent), 'Detail RFQ: keputusan approver vs usulan Purchasing');
click($('rdPo')); await flush(); ok($('pfSup').value === 'PT HIGIENE INDUSTRI SOLUSI' && /pilihan approver/.test($('pfSrc').textContent), 'Create PO memakai supplier pilihan approver; banner menyebut pilihan approver'); click($('pfBack'));

// ===== Jurnal, ringkasan, reset, tutorial =====
nav('jur'); ok(S().jur.every(j => j.lines.reduce((a, l) => a + l.d - l.c, 0) === 0), 'Semua jurnal balance');
ok(S().jur.some(j => j.no === bk && j.jenis === 'Payment'), 'Jurnal payment dari Request Payment masuk');
ok(q('#salT tr[data-row="PO-008/MP/11/2026"] [data-s="dp"]').textContent === '0', 'Saldo per PO');
ok(q('#jaCards [data-jcard="PO"]') && q('.ja-tab.active').dataset.jt === 'PO' && /Receive Invoice DP/.test($('jaT').textContent) && /Incoming/.test($('jaT').textContent) && /Receive Invoice Umum/.test($('jaT').textContent), 'Jurnal All: card PO berisi Receive Invoice DP, Incoming, Receive Invoice Umum');
ok([['TRS26110019', 'P2600004'], ['TRS26110019', 'P2600005'], ['TRS26110020', 'P2600006'], ['TRS26110020', 'P2600007']].every(([d, n]) => q(`#jaT tr[data-row="${d}|${n}|PO"]`)), 'Incoming per PO di Jurnal All (1 jurnal per PO)');
{ const row = q('#jaT tr[data-row="TRS26110020|P2600006|PO"]'); ok(/PO-006/.test(row.textContent) && !/PO-007/.test(row.textContent), 'Transaksi Incoming per PO: No. Referensi PO itu saja'); click(row.querySelector('[data-jdet]'));
  ok(qa('#jaLines tbody tr').length === 2 && /PO-006\/MP\/10\/2026/.test($('jaLines').textContent) && /2,000,000/.test($('jaLines').textContent) && /Debit dan kredit seimbang/.test($('dlgB').textContent), 'Detail jurnal Incoming PO-006: 2 baris, seimbang'); ok_(); await flush(); ok_(); }
ok(!q('#jaT tr[data-row="TRS26110020|P2600006|PO"]') && q('#jaT tr[data-row="TRS26110020|P2600007|PO"]'), 'Posting per PO: PO-006 keluar, PO-007 masih belum posting'); nav('jrep'); click(q('#jaTabs [data-jt="PO"]')); ok(q('#jaT tr[data-row="TRS26110020|P2600006|PO"]') && /JV-TRS26110020-PO-006/.test($('jaT').textContent), 'Report Jurnal All: No. Jurnal Accounting per PO'); nav('jur');
click(q('#jaCards [data-jcard="PAY"]')); ok(/Payment PO/.test($('jaT').textContent) && new RegExp(bk).test($('jaT').textContent), 'Card Pembayaran: jurnal Payment PO');
setVal($('jaCat'), 'Payment PO', 'change'); click($('jaApply')); ok(qa('#jaT tbody tr').every(tr => /Payment PO/.test(tr.textContent)), 'Filter Kategori Transaksi'); click(q('#jaCards [data-jcard="PO"]'));
click($('navSum')); ok(qa('#sumQ li').length === 1 && $('sumQNone') && $('sumRfqKel'), 'Ringkasan: tidak ada pertanyaan terbuka (PO-R-80/81); kelompok dihapus (PO-R-67)');
// PO-R-61/70/71: pop-up pilih item beberapa PR → supplier dipilih sekali → 1 RFQ; sisa item PR bisa RFQ lain
{ nav('rfq'); click($('rfqAdd')); const n0 = S().rfq.length;
  setVal($('rnItQ'), 'PRN26110047'); ok(q('#rnItT tr[data-prh="PRN26110047"]').style.display === '' && q('#rnItT tr[data-prh="PRN26110054"]').style.display === 'none', 'Pop-up: kotak cari menyaring item per PR'); setVal($('rnItQ'), '');
  check(q('[data-rnprall="PRN26110047"]')); check(q('[data-rnit="PRN26110054|1"]')); ok(q('[data-rnprall="PRN26110054"]').indeterminate, 'Judul PR bertanda sebagian bila hanya sebagian item dicentang'); check(q('[data-rnit="PRN26110054|2"]'));
  ok(/4 item/.test($('rnPickHint').textContent) && /dari 2 PR/.test($('rnPickHint').textContent) && q('[data-rnprall="PRN26110054"]').checked, 'Pop-up: centang item dari beberapa PR (4 item dari 2 PR)');
  { const other = W.eval("(rnAvail().find(x=>x.pr.tipe!==S.pr.find(p=>p.no==='PRN26110047').tipe)||{pr:{}}).pr.no"); if (other) { check(q(`[data-rnprall="${other}"]`)); ok(/satu jenis/.test($('dlgErr').textContent), 'Item dari PR beda jenis ditolak'); } }
  ok_();
  ok(!$('dlg').classList.contains('on') && qa('#rnFT tr.rn-prh').length === 2 && qa('#rnFT tbody tr[data-row]').length === 4 && /4 item dari 2 PR/.test($('rnPrHint').textContent), 'Lanjut → form: item terpilih per PR');
  click($('rnItEdit')); ok($('dlg').classList.contains('on') && qa('#rnItT [data-rnit]:checked').length === 4, 'Ubah / tambah item: pop-up dengan item terpilih tetap tercentang'); ok_();
  click($('rnSave')); ok(/Supplier belum dipilih/.test($('dlgB').textContent), 'Simpan ditolak sebelum supplier dipilih'); ok_();
  click($('rnItEdit')); check(q('[data-rnit="PRN26110054|2"]'), false); ok_(); ok(qa('#rnFT tbody tr[data-row]').length === 3, 'Ubah item: kalibrasi dilepas, sisa 3 item');
  click($('rnSupBtn')); check(q('[data-rnsupk="KMI"]')); check(q('[data-rnsupk="TRN"]')); ok_(); ok(/Akan dibuat 1 RFQ/.test($('rnSum').textContent) && /3 item dari 2 PR/.test($('rnSum').textContent) && /2 supplier/.test($('rnSum').textContent), 'Supplier dipilih sekali untuk semua item: 1 RFQ, 3 item dari 2 PR, 2 supplier');
  click($('rnSave')); await flush(); ok(/3 item untuk 2 supplier/.test($('dlgB').textContent), 'Buat RFQ: 1 RFQ tersimpan'); ok_();
  let R = S().rfq.slice(n0);
  ok(R.length === 1 && R[0].items.length === 3 && R[0].prs.join() === 'PRN26110047,PRN26110054' && R[0].sup.map(x => x.k).join() === 'KMI,TRN' && !('due' in R[0]), '1 RFQ: 3 item dari 2 PR, supplier KMI + TRN');
  nav('rfq'); click($('rfqAdd')); ok(!q('[data-rnit^="PRN26110047|"]') && !q('[data-rnit="PRN26110054|1"]') && q('[data-rnit="PRN26110054|2"]'), 'Item yang sudah RFQ tidak muncul; sisa item PR (kalibrasi) tetap bisa dibuatkan RFQ lain');
  check(q('[data-rnit="PRN26110054|2"]')); ok_(); click($('rnSupBtn')); check(q('[data-rnsupk="LAB"]')); check(q('[data-rnsupk="UJI"]')); ok_(); click($('rnSave')); await flush(); ok_();
  R = S().rfq.slice(n0);
  ok(R.length === 2 && R[1].items.length === 1 && R[1].items[0].kode === 'JS-KAL' && R[1].sup.map(x => x.k).join() === 'LAB,UJI', 'RFQ kedua untuk sisa item PR ke supplier lain');
  nav('rfq'); ok(qa('#rfqT tbody tr[data-row]').length === n0 + 2 && !/Kelompok/.test(q('#rfqT thead').textContent), 'Daftar RFQ: tanpa kolom Kelompok');
  // PO-R-73: pemenang per item (cross supplier) → PO per supplier pemenang
  W.eval(`(()=>{const r=rfqOf('${R[0].no}');r.sup[0].q={pr:{1:1600000,2:2600000,3:24000000},top:[T_('PROGRESS',100,'')],tgl:TODAY};r.sup[1].q={pr:{1:1400000,2:2400000,3:26000000},top:[T_('PROGRESS',100,'')],tgl:TODAY};r.closed=true;r.closedAt=TODAY;})()`);
  nav('cmp'); click(q(`#cmpT [data-cmpd="${R[0].no}"]`)); ok(qa('#rdPickT tbody tr').length === 3 && qa('#rdPickT thead th').length === 3, 'Pemilihan per item: 3 item × 2 supplier');
  click($('rdPickMin')); ok(q('#rdPickT [name="rdPick-1"][data-rdpick="TRN"]').checked && q('#rdPickT [name="rdPick-3"][data-rdpick="KMI"]').checked && /akan dibuat <b>2 PO<\/b>/.test($('rdPickSum').innerHTML), 'Pilih termurah per item: trainer & sewa → TRN, UKL-UPL → KMI; ringkasan 2 PO');
  check(q('#rdPickT [name="rdPick-2"][data-rdpick="KMI"]')); ok(/KMI|KONSULTAN MUTU/.test(q('#rdPickSum [data-win="KMI"]').textContent) && /Sewa ruang/.test(q('#rdPickSum [data-win="KMI"]').textContent), 'Ubah pemenang item 2 → KMI (cross supplier)'); check(q('#rdPickT [name="rdPick-2"][data-rdpick="TRN"]'));
  setVal($('rdAls'), 'Termurah per item'); setVal($('rdTim'), 'Budi (Purchasing)'); click($('rdAjukan')); await flush(); ok_();
  { const r = W.eval(`rfqOf('${R[0].no}')`); ok(r.st === 'Menunggu Approval' && r.pick.items[1] === 'TRN' && r.pick.items[2] === 'TRN' && r.pick.items[3] === 'KMI', 'Pemilihan per item tersimpan'); }
  nav('rfqa'); ok(/CV MITRA TRAINING INDONESIA \(2 item\), PT KONSULTAN MUTU INDONESIA \(1 item\)/.test(q(`#rfqaT tr[data-row="${R[0].no}"]`).textContent), 'Approval Pemilihan: pemenang per supplier + jumlah item'); click(q(`#rfqaT [data-rfqa="${R[0].no}"]`)); click($('raOk')); ok_(); await flush(); ok_();
  nav('cmp'); click(q(`#cmpT [data-cmpd="${R[0].no}"]`)); ok(qa('#rdPoBox [data-rdpo]').length === 2, 'Disetujui: tombol Create PO per supplier pemenang');
  click(q('#rdPoBox [data-rdpo="KMI"]')); await flush();
  ok(W.eval('U.f.items.length') === 1 && W.eval('U.f.items[0].kode') === 'JS-UKL' && W.eval('U.f.items[0].price') === '24000000' && $('pfSup').value === 'PT KONSULTAN MUTU INDONESIA', 'PO KMI: hanya item yang dimenangkan KMI (kalibrasi di RFQ lain tidak ikut)');
  click($('pfSave')); ok_(); ok(W.eval(`rfqSt(rfqOf('${R[0].no}'))`) === 'Disetujui' && W.eval(`!!rfqOf('${R[0].no}').pos.KMI`), 'Setelah PO pertama: RFQ masih Disetujui (pemenang lain belum PO)');
  nav('cmp'); click(q(`#cmpT [data-cmpd="${R[0].no}"]`)); ok(qa('#rdPoBox [data-rdpo]').length === 1 && /PO <b>PT KONSULTAN MUTU INDONESIA<\/b>/.test($('rdPoBox').innerHTML), 'PO KMI tercatat; sisa tombol Create PO TRN');
  click($('rdPo')); await flush(); ok(W.eval('U.f.items.length') === 2 && $('pfSup').value === 'CV MITRA TRAINING INDONESIA' && /untuk 2 dari 3 item/.test($('pfSrc').textContent), 'PO TRN: 2 item; banner menyebut pemenang per item');
  click($('pfSave')); ok_(); ok(W.eval(`rfqSt(rfqOf('${R[0].no}'))`) === 'PO Dibuat' && W.eval(`Object.keys(rfqOf('${R[0].no}').pos).length`) === 2, 'Semua pemenang sudah PO → RFQ PO Dibuat'); nav('rfq'); }
// PO-R-64/65: penilaian supplier
{ nav('sup'); ok(/4\.5/.test(q('#supT tr[data-row="LAB"]').textContent) && /Belum dinilai/.test(q('#supT tr[data-row="UJI"]').textContent) && !q('#supT [data-supn="ECO"]'), 'Master Supplier: kolom Penilaian (rata-rata + jumlah), e-commerce tanpa penilaian');
  click(q('#supT [data-supn="UJI"]')); ok(/Belum ada penilaian/.test($('snHist').textContent) && $('snSkor') && $('snRef'), 'Form penilaian: skor, referensi PO, riwayat');
  ok_(); ok(/skor/.test($('dlgErr').textContent), 'Skor wajib'); setVal($('snSkor'), '4', 'change'); ok_(); ok(/Catatan penilaian wajib/.test($('dlgErr').textContent), 'Catatan wajib');
  setVal($('snCat'), 'Hasil uji cepat'); ok_(); await flush(); ok_();
  ok(W.eval("nilaiOf('UJI').length") === 1 && /4\.0/.test(q('#supT tr[data-row="UJI"]').textContent), 'Penilaian tersimpan, rata-rata tampil di daftar');
  click(q('#supT [data-supn="LAB"]')); setVal($('snSkor'), '1', 'change'); setVal($('snCat'), 'Terlambat'); ok_(); await flush(); ok_();
  ok(W.eval("nilaiAvg('LAB')") === 3.3 && W.eval("nilaiOf('LAB')[0].skor") === 1, 'Rata-rata dihitung ulang (5, 4, 1 → 3.3)');
  click(q('#supT [data-supe="LAB"]')); ok(/Penilaian/.test($('supBody').textContent) && qa('#snHist tbody tr').length === 3, 'Edit supplier: riwayat penilaian'); click($('sfBack'));
  nav('po'); click($('poAdd')); check(q('[data-prchk="PRN26110051"]')); click($('pfPrGo')); if ($('pdR')) { setVal($('pdR'), 'uji penilaian'); ok_(); }
  setVal($('pfSup'), 'PT UJI MUTU LABORATORIA'); await flush(); ok(/Penilaian ★ 4\.0 \(1 penilaian\)/.test($('pfSupHint').textContent) && /4\.0/.test(q('#pfSupList option[value="PT UJI MUTU LABORATORIA"]').label), 'Create PO: penilaian supplier tampil saat pilih supplier'); }
// PO-R-78: Metode Pembelian dipilih Purchasing; hanya PR metode PO yang masuk RFQ / Create PO; RFQ-YYMM-NNN; approver Management / Direktur
{ click($('btnReset')); ok_(); await flush();
  nav('metode'); ok(/Pembelian Non-Material & Jasa >> Metode Pembelian/.test(q('#metodeBody .box-title').textContent) && qa('#mtT thead th').map(t => t.textContent).join('|') === '#|No PR|Tgl PR|Departemen|Category|Nominal|Metode Pembelian|By|Date|#', 'PO-R-82: daftar Metode Pembelian kolomnya sama dengan sistem (pr_new.php)');
  ok(!q('#mtT tr[data-row="PRN26110066"]') && q('#mtT tr[data-row="PRN26110060"]') && $('c_metode').textContent === '2', 'Daftar hanya PR yang sudah punya metode; 2 PR belum dipilih (badge menu)');
  ok(/NON PO/.test(q('#mtT tr[data-row="PRN26110068"]').textContent) && /Pembelian Cash/.test(q('#mtT tr[data-row="PRN26110069"]').textContent) && /^PO$/.test(q('#mtT [data-mtb="PRN26110060"]').textContent), 'Badge sistem: PO / NON PO / Pembelian Cash');
  setVal($('mtF'), 'departemen', 'change'); ok(qa('#mtT tbody tr[data-row]').every(tr => /DEPARTEMEN/.test(tr.textContent)) && !q('#mtT tr[data-row="PRA260045"]'), 'Filter Category');
  setVal($('mtF'), '0', 'change');
  click(q('#mtT [data-mtd="PRN26110047"]')); ok(/DETAIL/.test($('dlgT').textContent) && /JASA TRAINER SUBCONT/.test($('mtDT').textContent) && /Tgl Dibutuhkan/.test($('mtDT').textContent), 'Tombol detail (mata): Name Barang, Qty, Tgl Dibutuhkan'); ok_();
  nav('rfq'); click($('rfqAdd')); ok(!q('[data-rnit^="PRN26110066|"]') && !q('[data-rnit^="PRN26110068|"]') && !q('[data-rnit^="PRN26110069|"]') && q('[data-rnit^="PRN26110047|"]'), 'Buat RFQ: PR belum dipilih / NON PO / Cash tidak muncul'); click($('dlgNo'));
  nav('po'); click($('poAdd')); ok(!q('[data-prchk="PRN26110066"]') && !q('[data-prchk="PRN26110068"]') && q('[data-prchk="PRN26110047"]'), 'Create PO: hanya PR metode PO'); click($('pfPrBack'));
  nav('metode'); click($('mtAdd')); ok($('mtJp') && $('mtCat') && /Material Name/.test(q('#mtAT thead').textContent) && qa('#mtAT [data-mtck]').length === 2, 'Form Add: Metode Pembelian + Category + daftar PR yang belum punya metode (seperti add_rfq.php)');
  ok([...$('mtJp').options].map(o => o.textContent).join('|') === 'Select Type|PO|NON PO|Cash / Direct Payment', 'Pilihan metode sama dengan sistem');
  click($('mtSave')); ok(/Jenis Pembelian Not Select/.test($('dlgB').textContent), 'Create tanpa metode ditolak'); ok_();
  setVal($('mtJp'), 'po', 'change'); click($('mtSave')); ok(/Category Not Select/.test($('dlgB').textContent), 'Create tanpa category ditolak'); ok_();
  setVal($('mtCat'), 'departemen', 'change'); click($('mtSave')); ok(/Checklist Minimal One Component/.test($('dlgB').textContent), 'Create tanpa centang PR ditolak'); ok_();
  check(q('[data-mtck="PRN26110066"]')); click($('mtSave')); ok(/Are you sure/.test($('dlgT').textContent), 'Konfirmasi Are you sure?'); ok_(); await flush(); ok(/PO PR Grouping Success!/.test($('dlgB').textContent), 'Simpan: PO PR Grouping Success!'); ok_();
  ok(W.eval("S.pr.find(r=>r.no==='PRN26110066').metode") === 'po' && q('#mtT tr[data-row="PRN26110066"]') && $('c_metode').textContent === '1', 'Metode tersimpan, PR pindah ke daftar, badge berkurang');
  click($('mtAdd')); setVal($('mtJp'), 'kasbon', 'change'); setVal($('mtCat'), 'departemen', 'change'); ok(!q('[data-mtck="PRN26110066"]'), 'PR yang sudah punya metode tidak muncul lagi di Add (tidak bisa diubah)');
  check(q('[data-mtck="PRN26110067"]')); click($('mtSave')); ok_(); await flush(); ok(/Non PO PR Grouping Success!/.test($('dlgB').textContent), 'NON PO: Non PO PR Grouping Success!'); ok_();
  nav('rfq'); click($('rfqAdd')); ok(q('[data-rnit^="PRN26110066|"]') && !q('[data-rnit^="PRN26110067|"]'), 'Setelah dipilih PO, PR muncul di Buat RFQ; PR NON PO tidak');
  check(q('[data-rnprall="PRN26110066"]')); ok_(); click($('rnSupBtn')); check(q('[data-rnsupk="KMI"]')); ok_(); click($('rnSave')); await flush(); ok_();
  const rn = S().rfq[S().rfq.length - 1].no; ok(/^RFQ-2611-\d{3}$/.test(rn), 'Nomor RFQ format RFQ-YYMM-NNN: ' + rn);
  nav('rfqa'); ok(/Management \/ Direktur/.test($('rfqaBody').textContent), 'Approver Pemilihan: Management / Direktur');
  nav('rfq'); ok(/metode pembelian PO/.test($('rfqBody').textContent), 'Daftar RFQ: hanya PR metode PO'); }
// PO-R-79: Close PO ditolak selama masih ada sisa Uang Muka
{ const n3 = W.eval("S.po.find(p=>p.surat.startsWith('PO-003/')).no"), n1 = W.eval("S.po.find(p=>p.surat.startsWith('PO-001/')).no");
  nav('po'); ok(sal(n3, 'dp') > 0, 'PO-003 punya sisa Uang Muka'); click(q(`#poT [data-pc="${n3}"]`)); ok(/Close PO ditolak/.test($('dlgT').textContent) && /Uang Muka/.test($('dlgB').textContent) && !W.eval(`po('${n3}').closed`), 'Close PO ditolak: sisa Uang Muka'); ok_();
  click(q(`#poT [data-pc="${n1}"]`)); ok($('cpR'), 'PO tanpa DP: form Close PO terbuka'); setVal($('cpR'), 'Tidak dilanjutkan'); ok_(); ok(W.eval(`po('${n1}').closed`) === true, 'PO tanpa sisa DP bisa di-Close'); }
click($('btnReset')); ok_(); await flush(); ok(S().jur.length === 10 && S().jur.every(j => ['TRS26110019', 'TRS26110020', 'RI-2026-11-000090', 'BK-2611-0090', 'RI-2026-11-000091', 'BK-2611-0091'].includes(j.no)) && S().ver === 18 && !W.localStorage.getItem('sendigs-po-rp-v2'), 'Reset');
{ const TC = W.eval('TOUR_CFG'); const miss = [];
  const hid = el => !el || el.closest('.hidden,[hidden]') || (el.closest('#dlg') && !el.closest('#dlg').classList.contains('on'));
  for (const f of TC.flows()) { f.steps.forEach((s, i) => { if (s.go) s.go(); if (hid(q(s.el))) miss.push(f.title + ' #' + (i + 1) + ' ' + s.el); }); TC.cleanup(); }
  ok(!miss.length, 'Tutorial: semua langkah tampil ' + miss.join('; '));
  for (const p of ['metode', 'rfq', 'rfqa', 'po', 'apv', 'ri', 'inc', 'jur', 'jrep']) { nav(p); ok(W.tourDef()[p].every(s => q(s.element)), 'Tutorial halaman ' + p); } }
ok(!errors.length, 'Tidak ada error JS: ' + errors.join('; '));
console.log(`OK — ${checks} pemeriksaan lulus.`);
})().catch(e => { console.error(e); process.exit(1); });
