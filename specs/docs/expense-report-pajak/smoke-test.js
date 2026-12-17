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

ok(!errors.length, 'tanpa error: ' + errors.join('; '));
// list (index.php)
ok(qa('#tabs li').map(l => l.textContent.trim().replace(/\s*\d+$/, '')).join('|') === 'Laporan Expense|Pengembalian Kasbon|Lebih Expense (Reimburse ke Karyawan)', '3 tab seperti sistem');
ok(qa('#lapT thead th').map(t => t.textContent.replace(' BARU', '')).join('|') === '#|No Dokumen|No. Kasbon|Tanggal|Nama Pemohon|Total Realisasi|Approval|Approval Date|Keterangan|Status|Aksi', 'Kolom Laporan Expense seperti sistem + No. Kasbon');
ok(qa('#lapT tbody tr').length === 2 && /KS-2026-00180/.test(q('#lapT tr[data-row="ER-2026-00025"]').children[2].textContent), 'Seed 2 laporan, kolom No. Kasbon terisi');
click(q('#tabs li[data-tab="rb"]'));
ok(q('#rbT tr[data-row="ER-2026-00046"]') && /Menunggu Diajukan Finance/.test(txt('rbT')) && /17,532/.test(txt('rbT')), 'Tab Lebih Expense seperti rekaman');
click(q('#tabs li[data-tab="lap"]'));

// ===== Expense Report: aktual = kasbon, selisih karena PPh =====
click($('btnEr'));
ok($('mk').classList.contains('on') && /1,194,000/.test(q('#mkT tr[data-row="KS-2026-00354"]').textContent) && !q('#mkT tr[data-row="KS-2026-00180"]'), 'Modal Pilih Kasbon (kasbon terpakai tidak muncul)');
click(q('#mkT [data-pk="KS-2026-00342"]'));
ok(/Form Pertanggungjawaban Kasbon/.test(txt('fTitle')), 'Form Pertanggungjawaban Kasbon');
ok(qa('#itT thead tr')[0].children.length === 8 && qa('#itT thead tr')[1].children.length === 6 && !q('#itT tr.tax-row'), 'Kolom rincian sama dengan sistem (tanpa kolom/baris pajak)');
ok($('fPpn') && $('fPph') && !$('fP21') && !$('fP23') && !$('r_mode'), 'Footer: PPN + 1 baris PPh (tidak menumpuk)');
ok($('r_pph').firstElementChild.contains($('fPphJenis')) && $('r_pph').firstElementChild.contains($('fPphMode')) && [...$('fPphJenis').options].map(o => o.text).join('|') === 'PPh 21|PPh 23' && $('fPphJenis').value === '23', 'Baris PPh: jenis (default PPh 23) + perlakuan di sisi kiri, nominal di kanan');
setVal(fld(0, 'harga'), '1960000');
ok($('r_lk').style.display === '' && val('v_r_lk') === '40,000', 'Nota 1,960,000 tanpa PPh → lebih kasbon 40,000');
setVal(fld(0, 'harga'), '2000000'); setPph('23', '40000');
ok(val('v_r_by') === '1,960,000' && val('v_r_pphs') === '40,000', 'DPP 2,000,000 + PPh 23 40,000 → dibayar ke vendor 1,960,000 (DPP + PPN − PPh), PPh disetor 40,000');
ok($('r_lk').style.display === 'none' && $('r_le').style.display === 'none' && val('v_r_sel') === '0', 'Sisa uang untuk PPh → tidak ada lebih kasbon');
ok($('pnlLebih').style.display === 'none', 'Panel pengembalian tidak tampil');
const p23 = rowsOf('2104-01-03');
ok(row('5107-01-05')[5] === '2,000,000' && p23.length === 2 && p23.some(r => r[6] === '40,000' && /dipotong/.test(r[4])) && p23.some(r => r[5] === '40,000' && /disetor karyawan/.test(r[4])), 'Jurnal: Dr Biaya DPP, Cr Hutang PPh 23 (dipotong) + Dr Hutang PPh 23 (disetor karyawan)');
ok(row('1103-01-14')[6] === '2,000,000' && !row('1103-01-15') && txt('jrD') === '2,040,000' && txt('jrC') === '2,040,000', 'Cr Kasbon 2,000,000, tanpa Piutang Kelebihan, balance 2,040,000');
click($('fSave')); ok(/Keterangan wajib/.test(txt('dlgB')), 'Keterangan wajib'); OK();
setVal($('fInfo'), 'Service laptop kantor via subcont Arnindo'); click($('fSave')); OK(); OK();
const e1 = S().er.find(e => e.ks === 'KS-2026-00342');
ok(e1 && e1.status === '0' && e1.p23 === '40000', 'Simpan → Menunggu Approval Finance');
click(q(`#lapT [data-vw="${e1.no}"]`));
ok($('flowBox') && /Segregation of Duties/.test(txt('fBody')) && $('fPph').disabled && $('fPph').value === '40,000' && $('fPphJenis').disabled && $('fPphJenis').value === '23', 'View: alur persetujuan, SoD, field pajak terkunci');
role('fin'); click($('fApv')); OK(); OK();
ok(e1.status === '1', 'Dept Head Finance → Menunggu Approval Direktur');
role('dir'); click($('fApv')); OK(); OK();
ok(e1.status === '2' && !e1.rb && S().jur.some(j => j.no === e1.no && j.lines.some(l => l.coa === '2104-01-03' && l.c === 40000)), 'Direktur → Disetujui (tanpa pengembalian), jurnal tersimpan');

// ===== PPh 21, PPN → lebih expense, tanpa pajak → lebih kasbon =====
role('pelapor'); click(q('[data-back]')); click($('btnEr')); click(q('#mkT [data-pk="KS-2026-00350"]'));
setPph('21', '25000');
ok(val('v_r_sel') === '0' && val('v_r_by') === '1,358,796' && rowsOf('2104-01-02').length === 2, 'Honor DPP 1,000,000 + PPh 21 25,000 → dibayar 1,358,796, selisih 0');
setVal($('fPpn'), '10000');
ok($('r_le').style.display === '' && val('v_r_le') === '10,000' && row('9999-99-99')[6] === '10,000' && row('1106-01-06')[5] === '10,000', 'PPN 10,000 → lebih expense 10,000 (Cr 9999-99-99), Dr PPN');
ok(txt('jrD') === txt('jrC'), 'Jurnal balance');
setVal($('fPpn'), '0'); setPph('21', '0'); setVal(fld(0, 'harga'), '900000');
ok(val('v_r_lk') === '100,000' && row('1103-01-15')[5] === '100,000', 'Tanpa PPN/PPh → tetap lebih kasbon (as-is)');
setVal($('fInfo'), 'MSA'); click($('fSave')); OK(); OK();
const e2 = S().er.find(e => e.ks === 'KS-2026-00350');
role('fin'); click(q(`#lapT [data-vw="${e2.no}"]`)); click($('fApv')); OK(); OK(); role('dir'); click($('fApv')); OK(); OK();
ok(e2.status === '3', 'Lebih kasbon → Menunggu Pengembalian');
click(q('[data-back]')); click(q('#tabs li[data-tab="pk"]'));
role('pelapor'); click(q(`#pkT [data-up="${e2.no}"]`)); OK(); OK(); role('fin'); click(q(`#pkT [data-vf="${e2.no}"]`)); OK(); OK();
const j2 = S().jur.find(j => j.no === e2.no && j.ke === 2);
ok(e2.status === '2' && j2 && j2.lines[1].coa === '1103-01-15' && j2.lines[1].c === 100000, 'Pengembalian diverifikasi → Jurnal 2');

// ===== PPh ditanggung perusahaan (kasbon 688,000 = DPP, PPh ditalangi karyawan) =====
role('pelapor'); click(q('#tabs li[data-tab="lap"]')); click($('btnEr')); click(q('#mkT [data-pk="KS-2026-00268"]'));
setPph('23', '13760');
ok(val('v_r_by') === '674,240' && val('v_r_sel') === '0', 'Default dipotong dari vendor: dibayar 674,240, selisih 0');
setVal($('fPphMode'), 'tanggung', 'change');
ok($('fPphMode').value === 'tanggung' && val('v_r_by') === '688,000' && val('v_r_pphs') === '13,760' && $('r_le').style.display === '' && val('v_r_le') === '13,760', 'Ditanggung perusahaan: vendor terima 688,000 penuh, lebih expense 13,760');
ok($('r_by').textContent.includes('(DPP + PPN)') && /DITALANGI/.test($('r_pphs').textContent), 'Label footer menyesuaikan perlakuan PPh');
R = jr(); const bp = R.find(r => /Beban PPh ditanggung/.test(r[3]));
ok(bp && bp[1] === '(diisi user)' && bp[5] === '13,760' && R.find(r => r[1] === '9999-99-99')[6] === '13,760' && rowsOf('2104-01-03').length === 2, 'Jurnal: Dr Beban PPh ditanggung (COA diisi user), Cr/Dr Hutang PPh 23, Cr 9999 13,760');
ok(txt('jrD') === txt('jrC') && txt('jrD') === '715,520', 'Jurnal balance 715,520');
setVal($('fPphMode'), 'potong', 'change'); ok(val('v_r_sel') === '0', 'Kembali ke dipotong: selisih 0');
click(q('[data-back]'));

// ===== Tambah Expense (Expense Langsung) =====
role('pelapor'); click(q('#tabs li[data-tab="lap"]')); click($('btnExp'));
ok(/Expense Langsung \(Direct Expense\)/.test(txt('fTitle')) && $('addRow') && $('fPpn') && $('fPph') && $('fPphJenis'), 'Tambah Expense: form Direct Expense + field PPN/PPh');
ok(qa('#itT thead th').map(t => t.textContent).join('|') === '#|Tipe|Akun COA / Jenis|Tanggal|Barang / Jasa|Spesifikasi|Qty|Harga Satuan|Total Nominal|Bon / Bukti|Aksi', 'Kolom Direct Expense seperti sistem');
setVal(fld(0, 'nm'), 'jasa fotografer'); setVal(fld(0, 'harga'), '500000'); setPph('23', '10000'); setVal($('fPpn'), '55000');
ok(val('v_r_te') === '500,000' && val('v_r_by') === '545,000' && val('v_r_pphs') === '10,000' && val('v_r_use') === '555,000', 'DPP 500,000: dibayar vendor 545,000, PPh disetor 10,000, total expense (DPP + PPN) 555,000');
ok(/Nominal Alokasi/.test(txt('fJur')) && row('1106-01-06')[5] === '55,000' && rowsOf('2104-01-03').length === 2 && txt('jrD') === '555,000', 'Daftar Alokasi: + PPN & PPh 23 (dipotong/disetor), total 555,000');
click($('addRow')); ok(qa('#itT tbody tr').length === 2, 'Tambah Baris Pengeluaran');
setVal($('fInfo'), 'Dokumentasi event'); click($('fSave')); OK(); OK();
const e3 = S().er.find(e => e.direct);
ok(e3 && e3.status === '0' && q(`#lapT tr[data-row="${e3.no}"]`), 'Direct Expense tersimpan di Laporan Expense');
ok(q(`#lapT tr[data-row="${e3.no}"]`).children[2].textContent.trim() === '-' && /KS-2026-00342/.test(q(`#lapT tr[data-row="${e1.no}"]`).children[2].textContent), 'No. Kasbon: ER kasbon terisi, Expense Langsung "-"');
ok(!S().jur.some(j => j.no === e3.no), 'Simpan belum membuat jurnal (masuk Jurnal All saat Direktur approve)');
role('fin'); click(q(`#lapT [data-vw="${e3.no}"]`)); click($('fApv')); OK(); OK(); role('dir'); click($('fApv')); OK(); OK();
const j3 = S().jur.find(j => j.no === e3.no);
ok(j3 && j3.jenis === 'Expense Report' && j3.lines.some(l => l.coa === '9999-99-99' && l.c === 555000) && j3.lines.reduce((a, l) => a + l.d - l.c, 0) === 0, 'Direct Expense approve → jurnal Cr 9999-99-99 555,000, balance');

// ===== Jurnal All =====
click(q('.sidebar [data-go="jur"]'));
ok(!$('pg-jur').classList.contains('hidden') && qa('#jaCards .ja-card').length === 5 && qa('#jaTabs .ja-tab').map(t => t.textContent.replace(/\d+$/, '')).join('|') === 'Invoicing|Penerimaan|Pembayaran|Expense Report|Pencatatan Petty Cash', 'Jurnal All: card & tab seperti sistem');
ok(q('#jaTabs .ja-tab.active').dataset.jt === 'EXP' && qa('#jaT tbody tr').length === 4, 'Tab Expense Report: 4 transaksi (3 Expense Report + 1 Pengembalian Kasbon)');
ok(qa('#jaT thead th').map(t => t.textContent).join('|') === 'No.|Tgl Jurnal|No. Transaksi|No. Referensi|Keterangan|Company|Debit|Kredit|Aksi', 'Kolom Jurnal All seperti jurnal-all.js');
const ajv = S().jur.find(j => j.no === e1.no), r1 = q(`#jaT tr[data-row="${ajv.noJ}"]`);
ok(/^\d{5}-AJV-XII-26$/.test(ajv.noJ) && r1.children[3].textContent === 'KS-2026-00342' && /Realisasi Kasbon/.test(r1.children[4].textContent) && /PPN\/PPh/.test(r1.textContent), 'Baris ER: No. Referensi = kasbon, Keterangan Realisasi Kasbon, tanda PPN/PPh');
ok(/^\d{5}-BUM-XII-26$/.test(j2.noJ) && /Pengembalian Kasbon/.test(q(`#jaT tr[data-row="${j2.noJ}"]`).textContent), 'Pengembalian Kasbon di tab Expense Report (nomor BUM)');
click(q(`#jaT [data-jdet="${ajv.noJ}"]`));
ok($('jm').classList.contains('on') && /Kategori Transaksi/.test(txt('jmB')) && qa('#jaLines tbody tr').filter(tr => tr.children[2].textContent === '2104-01-03').length === 2 && txt('jaLinesD') === txt('jaLinesC'), 'Detail jurnal (preview.php): meta + baris Hutang PPh 23 dipotong & disetor, balance');
click($('jmPost')); OK();
ok(ajv.sts === 'posted' && !q(`#jaT tr[data-row="${ajv.noJ}"]`) && txt('c_jur') === '3', 'Posting → hilang dari antrean, counter 3');
click(q('.sidebar [data-go="jrep"]'));
ok(q(`#jaT tr[data-row="${ajv.noJ}"]`) && qa('#jaT thead th')[1].textContent === 'No. Jurnal Accounting', 'Report Jurnal All: jurnal yang sudah diposting');

// ringkasan & reset
click($('navSum')); ok(qa('#sumQ li').length === 9 && qa('#sumQ2 li').length === 1 && qa('#sumAsis li').length === 4, 'Ringkasan: 9 keputusan, 1 konfirmasi (COA beban PPh)');
click($('btnReset')); ok(S().er.length === 2 && !S().jur.length, 'Reset data');
ok(!errors.length, 'tanpa error akhir: ' + errors.join('; '));
console.log('OK — ' + checks + ' pemeriksaan lulus.');
