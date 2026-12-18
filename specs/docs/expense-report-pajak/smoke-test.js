// Smoke test mockup Expense (PPN & PPh). Jalankan: node specs/docs/expense-report-pajak/smoke-test.js (set JSDOM_PATH bila jsdom tidak terpasang)
const fs = require('fs'), path = require('path'), assert = require('assert');
const J = require(process.env.JSDOM_PATH || 'jsdom');
let checks = 0; const ok = (c, m) => { assert.ok(c, m); checks++; };
const errors = [];
const vc = new J.VirtualConsole().on('jsdomError', e => { if (!/scrollTo/.test(e.message)) errors.push(e.message); });
const dom = new J.JSDOM(fs.readFileSync(path.join(__dirname, 'index.html'), 'utf8'), {runScripts: 'dangerously', virtualConsole: vc});
const w = dom.window, d = w.document, $ = id => d.getElementById(id), q = s => d.querySelector(s), qa = s => [...d.querySelectorAll(s)];
const click = el => { assert.ok(el, 'elemen tidak ada'); el.dispatchEvent(new w.MouseEvent('click', {bubbles: true})); };
const setVal = (el, v, ev = 'input') => { assert.ok(el, 'input tidak ada'); el.value = v; el.dispatchEvent(new w.Event(ev, {bubbles: true})); };
const OK = () => click($('dlgOk')), S = () => w.__S();
const fld = (i, f) => q(`#fBody [data-i="${i}"][data-f="${f}"]`), val = id => $(id).value, txt = id => $(id).textContent;
const role = r => setVal($('role'), r, 'change');
const jr = () => qa('#jrT tbody tr').map(tr => [...tr.children].map(td => td.textContent.trim()));
const row = c => jr().find(r => r[1] === c);
const rowsOf = c => jr().filter(r => r[1] === c);
const setPph = (j, v) => { setVal($('fPphJenis'), j, 'change'); setVal($('fPph'), v); };
const nav = g => click(q(`.sidebar [data-go="${g}"]`));
// Approval lewat menu Approval (index_approval / index_approval_manage), seperti sistem
const apvFin = no => { role('fin'); nav('apvF'); click(q(`#apvTbl [data-apv="${no}"]`)); click($('fApv')); OK(); OK(); };
const apvDir = no => { role('dir'); nav('apvM'); click(q(`#apvTbl [data-apv="${no}"]`)); click($('fApv')); OK(); OK(); };
// Pengembalian: form_pengembalian (Upload Bukti) lalu menu Verifikasi Pengembalian Kasbon
const kirimBukti = no => { role('pelapor'); nav('list'); click(q('#tabs li[data-tab="pk"]')); click(q('#pkChips button[data-f="upload"]')); click(q(`#pkT [data-up="${no}"]`)); setVal($('pkBank'), '1', 'change'); click($('pkPick')); click($('pkSend')); OK(); OK(); };
const checkAll = () => ['chk_bukti', 'chk_mutasi', 'chk_nominal'].forEach(id => { $(id).checked = true; $(id).dispatchEvent(new w.Event('change', {bubbles: true})); });
const verifikasi = no => { role('fin'); nav('verif'); click(q(`#vfT [data-vfd="${no}"]`)); checkAll(); click($('vfOk')); OK(); OK(); };

ok(!errors.length, 'tanpa error: ' + errors.join('; '));
// list (index.php)
ok(qa('#tabs li').map(l => l.textContent.trim().replace(/\s*\d+$/, '')).join('|') === 'Laporan Expense|Pengembalian Kasbon|Lebih Expense (Reimburse ke Karyawan)', '3 tab seperti sistem');
ok(qa('#lapT thead th').map(t => t.textContent.replace(' BARU', '')).join('|') === '#|No Dokumen|No. Kasbon|Tanggal|Nama Pemohon|Total Realisasi|Approval|Approval Date|Keterangan|Status|Aksi', 'Kolom Laporan Expense seperti sistem + No. Kasbon');
ok(qa('#lapT tbody tr').length === 2 && /KS-2026-00180/.test(q('#lapT tr[data-row="ER-2026-00025"]').children[2].textContent), 'Seed 2 laporan, kolom No. Kasbon terisi');
click(q('#tabs li[data-tab="rb"]'));
ok(q('#rbT tr[data-row="ER-2026-00046"]') && /Menunggu Diajukan Finance/.test(txt('rbT')) && /17,532/.test(txt('rbT')), 'Tab Lebih Expense seperti rekaman');
click(q('#tabs li[data-tab="lap"]'));

// ===== Expense Report (ER-R-11): kasbon 2,000,000, realisasi 1,960,000, PPh 23 40,000 → lebih kasbon 40,000 dari PPh, jurnal ke Hutang PPh =====
click($('btnEr'));
ok($('mk').classList.contains('on') && /1,194,000/.test(q('#mkT tr[data-row="KS-2026-00354"]').textContent) && !q('#mkT tr[data-row="KS-2026-00180"]'), 'Modal Pilih Kasbon (kasbon terpakai tidak muncul)');
click(q('#mkT [data-pk="KS-2026-00342"]'));
ok(/Form Pertanggungjawaban Kasbon/.test(txt('fTitle')), 'Form Pertanggungjawaban Kasbon');
ok(qa('#itT thead tr')[0].children.length === 9 && qa('#itT thead tr')[1].children.length === 6 && /Kena PPh/.test(qa('#itT thead tr')[0].children[7].textContent), 'Kolom rincian sistem + kolom BARU Kena PPh');
ok(q('#fBody [data-kp="0"]').checked, 'Kasbon 1 item: Kena PPh otomatis tercentang');
ok($('fPpn') && $('fPph') && !$('fP21') && !$('fP23') && !$('fPphMode'), 'Footer: PPN + 1 baris PPh, tanpa pilihan perlakuan');
ok($('r_pph').firstElementChild.contains($('fPphJenis')) && [...$('fPphJenis').options].map(o => o.text).join('|') === 'PPh 21|PPh 23' && $('fPphJenis').value === '23', 'Baris PPh: jenis (default PPh 23) di kiri, nominal di kanan');
setVal(fld(0, 'harga'), '1960000');
ok($('r_lk').style.display === '' && val('v_r_lk') === '40,000' && txt('lkPph') === '' && !$('r_pphs') && row('1103-01-15')[5] === '40,000', 'Realisasi 1,960,000 tanpa PPh → lebih kasbon 40,000 (as-is, 1103-01-15)');
setPph('23', '40000');
ok($('r_lk').style.display === '' && val('v_r_lk') === '40,000' && /40,000 dari PPh: jurnal ke Hutang PPh/.test(txt('lkPph')) && $('r_le').style.display === 'none' && val('v_r_sel') === '40,000', 'Dengan PPh 40,000 → tetap LEBIH KASBON 40,000, keterangan dari PPh (jurnal ke Hutang PPh)');
ok(val('v_r_dpp') === '2,000,000' && val('v_r_by') === '1,960,000', 'Biaya (DPP) 2,000,000; dibayar ke vendor 1,960,000');
ok(q('[data-pa="0"]').textContent === '+ 40,000', 'Kolom Kena PPh: + 40,000');
ok($('pnlLebih').style.display === '' && /dari PPh/.test(txt('infoLebihJ')) && !/1103-01-15/.test(txt('infoLebihJ')), 'Panel Pengembalian Kelebihan Kasbon: dari PPh (Cr 1103-01-14)');
ok(row('5107-01-05')[5] === '2,000,000' && rowsOf('2104-01-03').length === 1 && row('2104-01-03')[6] === '40,000' && row('1103-01-14')[6] === '1,960,000' && !row('1103-01-15') && txt('jrD') === '2,000,000' && txt('jrC') === '2,000,000', 'Jurnal: Dr Biaya 2,000,000 / Cr Hutang PPh 23 40,000 / Cr 1103-01-14 1,960,000');
click($('fSave')); ok(/Keterangan wajib/.test(txt('dlgB')), 'Keterangan wajib'); OK();
setVal($('fInfo'), 'Service laptop kantor via subcont Arnindo'); click($('fSave')); OK(); OK();
const e1 = S().er.find(e => e.ks === 'KS-2026-00342');
ok(e1 && e1.status === '0' && e1.p23 === '40000', 'Simpan → Menunggu Approval Finance');
click(q(`#lapT [data-vw="${e1.no}"]`));
ok($('flowBox') && !$('fApv') && $('fPph').disabled && $('fPph').value === '40,000' && $('fPphJenis').disabled && q('#fBody [data-kp="0"]').disabled, 'View dari menu Expense: alur persetujuan, tanpa tombol approve, field terkunci');
nav('apvF'); ok(!$('pg-apv').classList.contains('hidden') && /Expense Approval By Finance/.test(txt('apvH')) && q(`#apvTbl tr[data-row="${e1.no}"]`) && qa('#apvTbl thead th').map(t => t.textContent).join('|') === '#|No Dokumen|Tanggal|Nama Pemohon|Keterangan|Nominal|Status|Aksi', 'Menu Approval → Expense Approval By Finance: daftar seperti sistem');
click(q(`#apvTbl [data-apv="${e1.no}"]`)); ok(/Segregation of Duties/.test(txt('fBody')) && !$('fApv'), 'Form approval: pelapor tidak bisa approve (SoD)');
role('fin'); click($('fApv')); OK(); OK();
ok(!$('pg-apv').classList.contains('hidden') && !q(`#apvTbl tr[data-row="${e1.no}"]`), 'Setelah approve kembali ke daftar Approval Finance');
ok(e1.status === '1', 'Dept Head Finance → Menunggu Approval Direktur');
nav('apvM'); ok(q(`#apvTbl tr[data-row="${e1.no}"]`), 'Masuk daftar Expense Approval By Management');
apvDir(e1.no);
ok(e1.status === '3' && !e1.rb && S().jur.some(j => j.no === e1.no && j.lines.some(l => l.coa === '2104-01-03' && l.c === 40000)), 'Direktur → Menunggu Pengembalian 40,000, jurnal tersimpan');

// ===== 2 item, PPh 21 di item honor; lebih expense; tanpa pajak; campuran =====
role('pelapor'); click(q('[data-back]')); click($('btnEr')); click(q('#mkT [data-pk="KS-2026-00350"]'));
ok(!q('#fBody [data-kp="0"]').checked && !q('#fBody [data-kp="1"]').checked, 'Kasbon 2 item: Kena PPh belum dicentang');
setVal(fld(0, 'harga'), '975000'); setPph('21', '25000');
ok($('r_kpw').style.display === '' && txt('jrD') === txt('jrC'), 'PPh diisi tanpa item dicentang → peringatan, pratinjau tetap balance');
setVal($('fInfo'), 'MSA'); click($('fSave')); ok(/Kena PPh/.test(txt('dlgB')), 'Simpan ditolak sampai Kena PPh dicentang'); OK();
const kp0 = q('#fBody [data-kp="0"]'); kp0.checked = true; kp0.dispatchEvent(new w.Event('change', {bubbles: true}));
ok($('r_kpw').style.display === 'none' && q('[data-pa="0"]').textContent === '+ 25,000' && q('[data-pa="1"]').textContent === '', 'Centang honor → PPh 25,000 ditambahkan ke biaya honor saja');
ok(jr()[0][5] === '1,000,000' && jr()[1][5] === '383,796' && val('v_r_lk') === '25,000' && /dari PPh/.test(txt('lkPph')) && row('1103-01-14')[6] === '1,358,796' && !row('1103-01-15'), 'Jurnal: honor 975,000 + PPh 25,000 = 1,000,000; lebih kasbon 25,000 dari PPh; Cr Kasbon 1,358,796');
setVal($('fPpn'), '50000');
ok($('r_le').style.display === '' && val('v_r_le') === '25,000' && $('r_lk').style.display === 'none' && row('9999-99-99')[6] === '25,000' && row('1106-01-06')[5] === '50,000' && row('1103-01-14')[6] === '1,383,796', 'PPN 50,000 → lebih expense 25,000 (Cr 9999), tanpa lebih kasbon, Cr Kasbon penuh');
ok(txt('jrD') === txt('jrC'), 'Jurnal balance');
setVal($('fPpn'), '0'); setPph('21', '0'); setVal(fld(0, 'harga'), '900000');
ok(val('v_r_lk') === '100,000' && row('1103-01-15')[5] === '100,000' && txt('lkPph') === '', 'Tanpa PPN/PPh → lebih kasbon 100,000 (as-is)');
setVal(fld(0, 'harga'), '875000'); setPph('21', '25000');
ok(val('v_r_lk') === '125,000' && /25,000 dari PPh/.test(txt('lkPph')) && row('1103-01-15')[5] === '100,000' && row('1103-01-14')[6] === '1,358,796' && txt('jrD') === txt('jrC'), 'Campuran: lebih kasbon 125,000 = 25,000 dari PPh (1103-01-14) + 100,000 (1103-01-15)');
click($('fSave')); OK(); OK();
const e2 = S().er.find(e => e.ks === 'KS-2026-00350');
apvFin(e2.no); apvDir(e2.no);
ok(e2.status === '3', 'Lebih kasbon (PPh + belanja) → Menunggu Pengembalian');
role('pelapor'); nav('list'); click(q('#tabs li[data-tab="pk"]'));
ok(/125,000Lebih kasbon \(PPh\) 25,000 · Lebih kasbon 100,000/.test(q(`#pkT tr[data-row="${e2.no}"]`).textContent) && /40,000Lebih kasbon \(PPh\) 40,000/.test(q(`#pkT tr[data-row="${e1.no}"]`).textContent), 'Tab Pengembalian Kasbon: lebih kasbon dengan rincian bagian PPh');
// --- form_pengembalian: upload bukti + Daftar Jurnal Pengembalian (draft) ---
click(q(`#pkT [data-up="${e1.no}"]`));
ok(!$('pg-pkf').classList.contains('hidden') && /Pengembalian Kasbon ER-/.test(txt('pkfBody')) && txt('pkHarus') === '40,000' && $('pkNom').value === '40,000', 'Upload Bukti membuka form Pengembalian Kasbon (Harus Dikembalikan 40,000)');
ok(/Daftar Jurnal Pengembalian Kasbon/.test(txt('pkfBody')) && /Draft: jurnal diposting setelah verifikasi Finance/.test(txt('pkfBody')) && txt('pkJTD') === '40,000' && txt('pkJTC') === '40,000' && /1103-01-14/.test(txt('pkJT')), 'Draft jurnal tampil saat upload: Dr Bank / Cr 1103-01-14 40,000');
click($('pkSend')); ok(/Bank Tujuan Transfer/.test(txt('dlgB')), 'Bank wajib dipilih'); OK();
setVal($('pkBank'), '1', 'change'); ok(/1101-02-09/.test(txt('pkJT')) && /Bank BCA STM/.test(txt('pkJT')), 'Pilih bank → baris debit jurnal draft ikut COA bank');
click($('pkSend')); ok(/wajib diunggah/.test(txt('dlgB')), 'Bukti transfer wajib diunggah'); OK();
click($('pkPick')); ok(/bukti-transfer-1\.jpg/.test(txt('pkFiles')), 'Pilih Bukti Transfer menambah file');
click($('pkSend')); OK(); OK();
ok(e1.status === '4' && !S().jur.some(j => j.no === e1.no && j.ke === 2), 'Kirim Bukti → Menunggu Verifikasi; jurnal belum dibukukan (masih draft)');
nav('verif'); ok(qa('#vfT thead th').map(t => t.textContent).join('|') === '#|No. Dokumen|No. Kasbon|Tanggal|Nama Pelapor|Keperluan / Keterangan|Lebih Kasbon (Rp)|Bank Tujuan Transfer|Tgl Transfer|Status|Aksi' && q(`#vfT tr[data-row="${e1.no}"]`), 'Menu Approval → Verifikasi Pengembalian Kasbon: antrian seperti sistem');
click(q(`#vfT [data-vfd="${e1.no}"]`));
ok(/Preview JURNAL 2/.test(txt('vfdBody')) && txt('vfJTD') === '40,000' && /Sesuai Nilai Kelebihan/.test(txt('vfdBody')) && $('vfOk').disabled, 'Detail verifikasi: Preview Jurnal 2, nominal sesuai, tombol terkunci sebelum checklist');
click($('vfRej')); OK(); ok(/Alasan penolakan wajib/.test(txt('dlgB')), 'Tolak wajib alasan'); OK();
checkAll(); ok(!$('vfOk').disabled, '3 checklist dicentang → tombol Verifikasi aktif');
click($('vfOk')); ok(/Segregation of Duties/.test(txt('dlgB')), 'Pelapor tidak bisa memverifikasi (SoD)'); OK();
role('fin'); click($('vfOk')); OK(); OK();
const j1b = S().jur.find(j => j.no === e1.no && j.ke === 2);
ok(e1.status === '2' && j1b && j1b.lines.length === 2 && j1b.lines[0].coa === '1101-02-09' && j1b.lines[0].d === 40000 && j1b.lines[1].coa === '1103-01-14' && j1b.lines[1].c === 40000, 'Verifikasi Selesai → Jurnal 2 Dr Bank / Cr 1103-01-14 40,000 dibukukan');
kirimBukti(e2.no); verifikasi(e2.no);
const j2 = S().jur.find(j => j.no === e2.no && j.ke === 2);
ok(e2.status === '2' && j2 && j2.lines.length === 2 && j2.lines[0].d === 125000 && j2.lines[1].coa === '1103-01-14' && j2.lines[1].c === 125000, 'Campuran: Jurnal 2 Dr Bank / Cr 1103-01-14 125,000 (seperti sistem: kredit selalu 1103-01-14)');

// ===== Kasbon 688,000: realisasi 674,240 + PPh 23 13,760 =====
role('pelapor'); click(q('#tabs li[data-tab="lap"]')); click($('btnEr')); click(q('#mkT [data-pk="KS-2026-00268"]'));
setVal(fld(0, 'harga'), '674240'); setPph('23', '13760');
ok(val('v_r_lk') === '13,760' && /dari PPh/.test(txt('lkPph')) && val('v_r_dpp') === '688,000' && row('1103-01-14')[6] === '674,240' && txt('jrD') === '688,000' && txt('jrC') === '688,000', 'Lebih kasbon 13,760 dari PPh, biaya 688,000, Cr Kasbon 674,240');
ok(!jr().some(r => /ditanggung/i.test(r[3] + r[4])), 'Tidak ada Beban PPh ditanggung');
click(q('[data-back]'));

// ===== Tambah Expense (Expense Langsung) =====
role('pelapor'); click(q('#tabs li[data-tab="lap"]')); click($('btnExp'));
ok(/Expense Langsung \(Direct Expense\)/.test(txt('fTitle')) && $('addRow') && $('fPpn') && $('fPph') && $('fPphJenis'), 'Tambah Expense: form Direct Expense + field PPN/PPh');
ok(qa('#itT thead th').map(t => t.textContent).join('|') === '#|Tipe|Akun COA / Jenis|Tanggal|Barang / Jasa|Spesifikasi|Qty|Harga Satuan|Total Nominal|Kena PPh BARU|Bon / Bukti|Aksi', 'Kolom Direct Expense sistem + Kena PPh');
setVal(fld(0, 'nm'), 'jasa fotografer'); setVal(fld(0, 'harga'), '490000'); setPph('23', '10000'); setVal($('fPpn'), '55000');
ok(val('v_r_te') === '490,000' && val('v_r_dpp') === '500,000' && val('v_r_by') === '545,000' && val('v_r_use') === '545,000' && !$('r_pphs'), 'Realisasi 490,000 + PPh 10,000 = biaya 500,000; dibayar & diganti ke karyawan 545,000');
ok(/Nominal Alokasi/.test(txt('fJur')) && row('5107-01-05')[5] === '500,000' && row('1106-01-06')[5] === '55,000' && rowsOf('2104-01-03').length === 1 && txt('jrD') === '545,000', 'Daftar Alokasi: biaya 500,000 + PPN − Hutang PPh 23, total 545,000');
click($('addRow')); ok(qa('#itT tbody tr').length === 2 && !q('#fBody [data-kp="1"]').checked, 'Tambah Baris Pengeluaran (Kena PPh belum dicentang)');
setVal($('fInfo'), 'Dokumentasi event'); click($('fSave')); OK(); OK();
const e3 = S().er.find(e => e.direct);
ok(e3 && e3.status === '0' && q(`#lapT tr[data-row="${e3.no}"]`), 'Direct Expense tersimpan di Laporan Expense');
ok(q(`#lapT tr[data-row="${e3.no}"]`).children[2].textContent.trim() === '-' && /KS-2026-00342/.test(q(`#lapT tr[data-row="${e1.no}"]`).children[2].textContent), 'No. Kasbon: ER kasbon terisi, Expense Langsung "-"');
ok(!S().jur.some(j => j.no === e3.no), 'Simpan belum membuat jurnal (masuk Jurnal All saat Direktur approve)');
apvFin(e3.no); apvDir(e3.no);
const j3 = S().jur.find(j => j.no === e3.no);
ok(j3 && j3.jenis === 'Expense Report' && j3.lines.some(l => l.coa === '9999-99-99' && l.c === 545000) && j3.lines.reduce((a, l) => a + l.d - l.c, 0) === 0, 'Direct Expense approve → jurnal Cr 9999-99-99 545,000, balance');

// ===== Jurnal All =====
nav('jur');
ok(!$('pg-jur').classList.contains('hidden') && qa('#jaCards .ja-card').length === 5 && qa('#jaTabs .ja-tab').map(t => t.textContent.replace(/\d+$/, '')).join('|') === 'Invoicing|Penerimaan|Pembayaran|Expense Report|Pencatatan Petty Cash', 'Jurnal All: card & tab seperti sistem');
ok(q('#jaTabs .ja-tab.active').dataset.jt === 'EXP' && qa('#jaT tbody tr').length === 5, 'Tab Expense Report: 5 transaksi (3 Expense Report + 2 Pengembalian Kasbon)');
ok(qa('#jaT thead th').map(t => t.textContent).join('|') === 'No.|Tgl Jurnal|No. Transaksi|No. Referensi|Keterangan|Company|Debit|Kredit|Aksi', 'Kolom Jurnal All seperti jurnal-all.js');
const ajv = S().jur.find(j => j.no === e1.no), r1 = q(`#jaT tr[data-row="${ajv.noJ}"]`);
ok(/^\d{5}-AJV-XII-26$/.test(ajv.noJ) && r1.children[3].textContent === 'KS-2026-00342' && /Realisasi Kasbon/.test(r1.children[4].textContent) && /PPN\/PPh/.test(r1.textContent), 'Baris ER: No. Referensi = kasbon, Keterangan Realisasi Kasbon, tanda PPN/PPh');
ok(/^\d{5}-BUM-XII-26$/.test(j2.noJ) && /Pengembalian Kasbon/.test(q(`#jaT tr[data-row="${j2.noJ}"]`).textContent), 'Pengembalian Kasbon di tab Expense Report (nomor BUM)');
click(q(`#jaT [data-jdet="${ajv.noJ}"]`));
ok($('jm').classList.contains('on') && /Kategori Transaksi/.test(txt('jmB')) && qa('#jaLines tbody tr').filter(tr => tr.children[2].textContent === '2104-01-03').length === 1 && txt('jaLinesD') === txt('jaLinesC'), 'Detail jurnal (preview.php): meta + baris Hutang PPh 23, balance');
click($('jmPost')); OK();
ok(ajv.sts === 'posted' && !q(`#jaT tr[data-row="${ajv.noJ}"]`) && txt('c_jur') === '4', 'Posting → hilang dari antrean, counter 4');
click(q('.sidebar [data-go="jrep"]'));
ok(q(`#jaT tr[data-row="${ajv.noJ}"]`) && qa('#jaT thead th')[1].textContent === 'No. Jurnal Accounting', 'Report Jurnal All: jurnal yang sudah diposting');

// ringkasan & reset
click($('navSum')); ok(qa('#sumQ li').length === 10 && qa('#sumQ2 li').length === 2 && qa('#sumAsis li').length === 4, 'Ringkasan: 10 keputusan (+ER-R-11), 2 konfirmasi (kasus campuran, 1103-01-15 vs 1103-01-14)');
click($('btnReset')); ok(S().er.length === 2 && !S().jur.length, 'Reset data');
ok(!errors.length, 'tanpa error akhir: ' + errors.join('; '));
console.log('OK — ' + checks + ' pemeriksaan lulus.');
