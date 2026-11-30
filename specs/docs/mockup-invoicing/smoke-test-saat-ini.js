'use strict';
// Smoke test mockup Invoicing as-is (invoicing-saat-ini.html, INV-R-26) + Tanda Terima / Alamat Amplop (INV-R-27) + Invoiced berisi non konsultasi (INV-R-28).
// Jalankan: node specs/docs/mockup-invoicing/smoke-test-saat-ini.js   (jsdom dari node_modules biasa, atau dari folder di env JSDOM_PATH)
const fs = require('fs'), path = require('path'), assert = require('assert');
let JSDOM;
try { ({JSDOM} = require(process.env.JSDOM_PATH || 'jsdom')); }
catch (e) { console.error('jsdom tidak ditemukan. Pasang: npm i jsdom, atau set JSDOM_PATH.'); process.exit(2); }
const html = fs.readFileSync(path.join(__dirname, 'invoicing-saat-ini.html'), 'utf8').replace(/<link [^>]*>/g, '');
const errors = [], OPENED = [];
const dom = new JSDOM(html, {url: 'http://localhost/invoicing-saat-ini.html', runScripts: 'dangerously', pretendToBeVisual: true,
  beforeParse(w) { w.addEventListener('error', e => errors.push(e.message)); w.scrollTo = () => {}; w.open = () => { const x = {html: '', document: {open() {}, write(h) { x.html += h; }, close() {}}}; OPENED.push(x); return x; }; }});
const W = dom.window, doc = W.document;
const $ = id => doc.getElementById(id), q = s => doc.querySelector(s), qa = s => [...doc.querySelectorAll(s)];
const click = el => { assert.ok(el, 'elemen tidak ada'); el.dispatchEvent(new W.MouseEvent('click', {bubbles: true})); };
const setVal = (el, v, ev = 'change') => { assert.ok(el, 'input tidak ada'); el.value = v; el.dispatchEvent(new W.Event(ev, {bubbles: true})); };
const sleep = ms => new Promise(r => setTimeout(r, ms));
const go = async h => { W.location.hash = h; await sleep(30); };
let n = 0; const ok = (c, m) => { assert.ok(c, m); n++; };
const rows = id => qa('#' + id + ' tbody tr').filter(tr => !tr.querySelector('.dt-empty'));
const tab = no => click(q('.tab_' + no));
const menuOf = tr => { const b = tr.querySelector('.invoice-action-toggle'); click(b); return qa('.invoice-action-menu:not([hidden]) [role=menuitem]'); };
const labels = items => items.map(a => a.textContent.replace(/BARU$/, '')).join('|');
const swalOk = () => click($('swalOk'));

(async () => {
  await sleep(50);
  ok(!errors.length, 'Halaman terbuka tanpa error');
  ok(/Daftar invoice/.test(q('#pg-list h2').textContent) && qa('.invoice-tabs [role=tab]').map(t => t.textContent.replace(/\s*\d+$/, '').trim()).join('|') === 'Konsultasi|Non Konsultasi|Invoiced', 'Tiga tab: Konsultasi, Non Konsultasi, Invoiced');
  ok($('count-consulting').textContent === '5' && $('count-invoiced').textContent === '9', 'Badge: Konsultasi = TOP belum ditagihkan tahun ini (5), Invoiced = semua invoice termasuk non konsultasi (7 + 2)');

  // Tab Konsultasi: hanya uninvoiced, filter Tahun
  ok(rows('table_penawaran').length === 5 && rows('table_penawaran').every(tr => /Uninvoiced/.test(tr.textContent) && /Belum ada invoice/.test(tr.textContent)), 'Tab Konsultasi: hanya TOP Uninvoiced');
  ok(qa('#table_penawaran thead th').map(t => t.textContent).join('|') === 'No.|Dokumen|Customer & Project|Company|Tim|Status|Aksi', 'Kolom tab Konsultasi sama dengan index.php');
  const kai = rows('table_penawaran').find(tr => /Kereta Api/.test(tr.textContent));
  ok(/Buat Invoice Vuca/.test(kai.textContent) && /Buat Invoice/.test(rows('table_penawaran')[0].textContent) && !kai.querySelector('.invoice-action-toggle'), 'Company Vuca: tombol Buat Invoice Vuca (1 aksi, tanpa dropdown)');
  setVal($('filter_tahun'), '2025'); click(q('.btn_filter'));
  ok(rows('table_penawaran').length === 1 && /RNP/.test(rows('table_penawaran')[0].textContent) && $('count-consulting').textContent === '1', 'Filter Tahun 2025');
  setVal($('filter_tahun'), '2026'); click(q('.btn_filter'));
  setVal($('table_penawaran_filter_q'), 'resonac', 'input');
  ok(rows('table_penawaran').length === 1 && $('count-consulting').textContent === '5', 'Pencarian tidak mengubah badge');
  setVal($('table_penawaran_filter_q'), '', 'input');
  ok(/1–5 dari 5 baris/.test(q('#dt_table_penawaran .dt-info').textContent), 'Info DataTables bahasa Indonesia');

  // Tab Invoiced: card + filter
  tab(3);
  ok(q('.col_3').style.display === '' && q('.col_1').style.display === 'none' && $('invoice-tab-invoiced').getAttribute('aria-selected') === 'true', 'Pindah ke tab Invoiced');
  ok(rows('table_invoiced').length === 8 && /8 invoice/.test(q('[data-sum="count"]').textContent) && /2026 · Semua bulan · Semua company · Semua perlakuan/.test(q('[data-sum="filter"]').textContent), 'Invoiced 2026: 8 invoice (6 konsultasi/Vuca + 2 non konsultasi), card dengan keterangan filter');
  const sumGross = W.eval("invoicedRows('').reduce((a,r)=>a+r.nilai.gross,0)");
  ok(q('[data-sum="gross"]').textContent === (sumGross / 100).toLocaleString('en-US', {minimumFractionDigits: 2}), 'Card Total Invoiced = jumlah total tagihan baris');
  setVal($('filter_tahun_inv'), 'all'); click(q('.btn_filter_invoiced'));
  ok(rows('table_invoiced').length === 9, 'Semua tahun: 9 invoice');
  setVal($('filter_ppn_inv'), 'UMKM'); click(q('.btn_filter_invoiced'));
  ok(rows('table_invoiced').length === 1 && /UMKM Non-PKP/.test(rows('table_invoiced')[0].textContent), 'Filter Perlakuan PPN UMKM');
  setVal($('filter_ppn_inv'), ''); click(q('#filter_company_inv .s2-sel')); click(q('#filter_company_inv [data-v="VUCA"]')); click(q('.btn_filter_invoiced'));
  ok(rows('table_invoiced').length === 1 && /Kereta Api/.test(rows('table_invoiced')[0].textContent) && /VUCA/.test(q('[data-sum="filter"]').textContent), 'Filter Company (Select2 multiple) VUCA');
  click(q('#filter_company_inv .s2-clear')); setVal($('filter_tahun_inv'), '2026'); click(q('.btn_filter_invoiced'));
  const r262 = rows('table_invoiced').find(tr => /262\/STM\/2026/.test(tr.textContent));
  ok(r262.querySelector('a[title="Buka di Follow Up Piutang"]') && /Penjualan.*PPN.*Total tagihan.*Saldo piutang/.test(r262.textContent.replace(/\s+/g, ' ')), 'Nomor invoice link ke Follow Up Piutang; kolom Nilai 4 baris');
  // BARU INV-R-28: invoice non konsultasi di tab Invoiced
  const rN = rows('table_invoiced').find(tr => /257\/STM\/2026/.test(tr.textContent));
  ok(rN && /Non Konsultasi/.test(rN.textContent) && /Penawaran:\s*NK-2610-0012/.test(rN.textContent) && /PIC\s*Rina Oktaviani/.test(rN.textContent) && /PKP/.test(rN.textContent) && /Total tagihan/.test(rN.textContent), 'Invoice non konsultasi tampil: label Non Konsultasi, Penawaran, PIC, Perlakuan PPN, Nilai');
  ok(labels(menuOf(rN)) === 'Lihat invoice|Cetak invoice|Cetak kwitansi|Cetak tanda terima|Cetak alamat amplop', 'Aksi non konsultasi di Invoiced: Lihat, Cetak, Kwitansi, Tanda terima, Amplop'); W.InvoiceActionMenu.close();
  const rNc = rows('table_invoiced').find(tr => /034\/SSC\/2026/.test(tr.textContent));
  ok(/Close/.test(rNc.textContent) && labels(menuOf(rNc)) === 'Cetak invoice|Cetak kwitansi|Cetak tanda terima|Cetak alamat amplop', 'Non konsultasi Closed: tanpa Lihat'); W.InvoiceActionMenu.close();
  setVal($('table_invoiced_filter_q'), 'NK-2610', 'input'); ok(rows('table_invoiced').length === 1 && /257\/STM/.test(rows('table_invoiced')[0].textContent) && /1 invoice/.test(q('[data-sum="count"]').textContent), 'Cari nomor penawaran: tabel dan card ikut');
  setVal($('table_invoiced_filter_q'), '', 'input');
  const rJ = rows('table_invoiced').find(tr => /258\/STM\/2026/.test(tr.textContent));
  ok(/Journaled/.test(rJ.textContent), 'Badge Journaled untuk jurnal yang sudah diposting');
  const items = menuOf(r262);
  ok(labels(items) === 'Lihat invoice|Cetak invoice|Cetak kwitansi|Cetak tanda terima|Cetak alamat amplop', 'Dropdown Aksi: Lihat, Cetak invoice, Cetak kwitansi + BARU Cetak tanda terima, Cetak alamat amplop');
  ok(items.slice(3).every(a => a.classList.contains('chg') && a.querySelector('.newtag')) && items.slice(0, 3).every(a => !a.querySelector('.newtag')), 'Hanya dua aksi baru yang bertanda BARU');
  click(items[1]); ok($('modal_print').style.display === 'block' && q('.id_inv').value === 'I101', 'Cetak invoice membuka modal Print Invoice');
  click(q('.confirm_jenis_header')); ok(!$('swal').hidden && /Company cannot be empty/.test($('swalText').textContent), 'Company kosong ditolak (SweetAlert Warning)');
  swalOk(); setVal(q('.company'), '1'); setVal($('keterangan_print'), 'Pembayaran Termin 1'); click(q('.confirm_jenis_header'));
  ok(/print_invoicing\/I101\/1/.test($('toast').textContent), 'Proses: membuka print_invoicing/{id}/{company}');
  click(q('#modal_print [data-dismiss="modal"]'));
  const rV = rows('table_invoiced').find(tr => /021\/VSB/.test(tr.textContent));
  ok(labels(menuOf(rV)) === 'Lihat invoice Vuca|Cetak invoice|Cetak kwitansi|Cetak tanda terima|Cetak alamat amplop', 'Invoice Vuca: Lihat invoice Vuca + cetak Vuca + tanda terima + amplop');
  W.InvoiceActionMenu.close();

  // BARU INV-R-27: Print Tanda Terima
  click(menuOf(r262).find(a => /tanda terima/.test(a.textContent)));
  ok($('modal_print_tt').style.display === 'block' && q('.company_tt').value === '1' && $('tt_tanggal').value === '5 November 2026', 'Tanda Terima: modal, company default invoice (STM), tanggal = tanggal invoice');
  ok(qa('#tt_items [data-tt]').map(tr => tr.querySelector('[data-tt-ket]').value + '=' + tr.querySelector('[data-tt-qty]').value).join('|') === 'Invoice : 262/STM/2026=1|Faktur Pajak=2|Form PPh 23=1' && $('tt_ttd').value === 'Aas Khoerunnisa', 'Default lampiran sesuai format + penanda tangan Aas Khoerunnisa');
  ok($('tt_attn').value === 'Finance Dept', 'Attn tanda terima default Finance Dept, bisa diedit');
  setVal($('tt_attn'), '', 'input'); click(q('.confirm_tt')); ok(/Attn cannot be empty/.test($('swalText').textContent), 'Attn tanda terima wajib'); swalOk();
  setVal($('tt_attn'), 'Finance Dept. / Bapak Hadi', 'input');
  click($('tt_add')); setVal(qa('#tt_items [data-tt-ket]').pop(), 'Copy PO', 'input');
  click(qa('#tt_items [data-tt-del]')[2]);
  ok(qa('#tt_items [data-tt]').length === 3 && qa('#tt_items [data-tt]')[2].cells[0].textContent === '3.', 'Lampiran bisa ditambah / dihapus, nomor urut ulang');
  setVal(qa('#tt_items [data-tt-qty]')[1], '0', 'input'); click(q('.confirm_tt'));
  ok(!$('swal').hidden && /jumlah minimal 1/.test($('swalText').textContent), 'Jumlah lampiran minimal 1'); swalOk();
  setVal(qa('#tt_items [data-tt-qty]')[1], '1', 'input'); setVal($('tt_ttd'), 'Dewi Lestari', 'input'); setVal(q('.company_tt'), '');
  click(q('.confirm_tt')); ok(/Company cannot be empty/.test($('swalText').textContent), 'Company wajib'); swalOk();
  setVal(q('.company_tt'), '1'); click(q('.confirm_tt'));
  let ph = OPENED[OPENED.length - 1].html;
  ok(/<h1>Tanda Terima<\/h1>/.test(ph) && /No\. : \.{5,}/.test(ph) && /PT JTEKT INDONESIA SALES/.test(ph) && /Attn : Finance Dept\. \/ Bapak Hadi/.test(ph) && /Tanggal : 5 November 2026/.test(ph) && /PT\. Sentral Tehnologi Managemen/.test(ph), 'Cetak Tanda Terima STM: kop STM, kepada, tanggal invoice, No. kosong');
  ok(/Invoice : 262\/STM\/2026/.test(ph) && /Copy PO/.test(ph) && !/Form PPh 23/.test(ph) && /Dewi Lestari/.test(ph) && /data:image\/jpeg;base64/.test(ph) && /window\.print/.test(ph), 'Lampiran hasil edit + penanda tangan + logo STM');
  ok(/print_tanda_terima\/I101\/1/.test($('toast').textContent), 'Di sistem: print_tanda_terima/{id}/{company}');
  click(q('#modal_print_tt [data-dismiss="modal"]'));
  click(menuOf(r262).find(a => /tanda terima/.test(a.textContent)));
  ok(!/Copy PO/.test(qa('#tt_items [data-tt-ket]').map(x => x.value).join()) && qa('#tt_items [data-tt]').length === 3 && $('tt_ttd').value === 'Aas Khoerunnisa' && $('tt_attn').value === 'Finance Dept' && q('.company_tt').value === '1', 'Cetak ulang: isian tidak disimpan, kembali ke default (INV-R-29)');
  setVal(q('.company_tt'), '3'); click(q('.confirm_tt')); ph = OPENED[OPENED.length - 1].html;
  ok(/PT\. Sentral Sustainability Consulting/.test(ph) && /class="banner"/.test(ph) && /data:image\/png;base64/.test(ph), 'Company Sustain: kop Sustain');
  setVal(q('.company_tt'), '4'); click(q('.confirm_tt')); ph = OPENED[OPENED.length - 1].html;
  ok(/PT\. Vuca Strategi Bisnis/.test(ph) && /Kop Vuca final menunggu dari IT/.test(ph), 'Company Vuca: kop Vuca (final dari IT)');
  click(q('#modal_print_tt [data-dismiss="modal"]'));
  // tanda terima invoice non konsultasi
  click(menuOf(rows('table_invoiced').find(tr => /257\/STM\/2026/.test(tr.textContent))).find(a => /tanda terima/.test(a.textContent)));
  ok(q('.company_tt').value === '1' && $('tt_tanggal').value === '25 Oktober 2026' && $('tt_kepada').textContent === 'PT HEINZ ABC INDONESIA' && /Invoice : 257\/STM\/2026/.test(qa('#tt_items [data-tt-ket]')[0].value), 'Tanda terima non konsultasi: company, tanggal invoice, kepada, lampiran default');
  click(q('.confirm_tt')); ok(/PT HEINZ ABC INDONESIA/.test(OPENED[OPENED.length - 1].html) && /print_tanda_terima\/N021\/1/.test($('toast').textContent), 'Cetak tanda terima non konsultasi');
  click(q('#modal_print_tt [data-dismiss="modal"]'));
  click(menuOf(rows('table_invoiced').find(tr => /034\/SSC\/2026/.test(tr.textContent))).find(a => /amplop/.test(a.textContent)));
  ok(q('.company_amplop').value === '3' && /Pulogadung/.test($('amp_alamat').textContent), 'Amplop non konsultasi: company Sustain, alamat customer');
  click(q('#modal_print_amplop [data-dismiss="modal"]'));

  // BARU INV-R-27: Print Alamat Amplop
  const rS = rows('table_invoiced').find(tr => /036\/SSC/.test(tr.textContent));
  click(menuOf(rS).find(a => /amplop/.test(a.textContent)));
  ok($('modal_print_amplop').style.display === 'block' && q('.company_amplop').value === '3' && $('amp_kepada').textContent === 'PT KARYA MANDIRI SEJAHTERA' && /Jakarta Timur/.test($('amp_alamat').textContent) && $('amp_attn').value === 'Finance Dept.', 'Amplop: company default Sustain, kepada + alamat customer, Up/Attn default Finance Dept.');
  setVal($('amp_attn'), '', 'input'); click(q('.confirm_amplop')); ok(/Up \/ Attn cannot be empty/.test($('swalText').textContent), 'Up/Attn wajib'); swalOk();
  setVal($('amp_attn'), 'Finance Dept. / Ibu Maharani', 'input'); click(q('.confirm_amplop')); ph = OPENED[OPENED.length - 1].html;
  ok(/Kepada Yth\. :/.test(ph) && /PT KARYA MANDIRI SEJAHTERA/.test(ph) && /Attn : Finance Dept\. \/ Ibu Maharani/.test(ph) && /PT\. SENTRAL SUSTAINABILITY CONSULTING/.test(ph) && /MTH Square Floor 3A/.test(ph), 'Cetak Amplop: Kepada Yth., nama PT, alamat, Attn hasil edit, pengirim Sustain');
  setVal(q('.company_amplop'), '1'); click(q('.confirm_amplop')); ph = OPENED[OPENED.length - 1].html;
  ok(/SENTRAL SISTEM CONSULTING/.test(ph) && /print_alamat_amplop\/I100\/1/.test($('toast').textContent), 'Pengirim STM: SENTRAL SISTEM CONSULTING');
  click(q('#modal_print_amplop [data-dismiss="modal"]'));
  click(menuOf(rS).find(a => /amplop/.test(a.textContent)));
  ok($('amp_attn').value === 'Finance Dept.' && q('.company_amplop').value === '3', 'Cetak ulang amplop: kembali ke default (INV-R-29)'); click(q('#modal_print_amplop [data-dismiss="modal"]'));

  // Buat invoice konsultasi
  tab(1); await go('#form/add/P210');
  ok(!q('#pg-form').classList.contains('hidden') && /Buat invoice konsultasi/.test(q('#pg-form h2').textContent) && /263\/STM\/2026 · SPK 114\/STM\/MKT-SPK\/IX\/26/.test(q('#pg-form .invoice-heading p').textContent), 'Form Buat invoice konsultasi + nomor preview');
  ok([...$('consulting-tax').options].map(o => o.textContent).join('|') === 'Pilih perlakuan PPN|PKP|WAPU|Kawasan Berikat|UMKM Non-PKP', 'Pilihan Perlakuan PPN');
  ok([...$('consulting-sales').options].length === 5 && /4101-01-01 - Penjualan Konsultasi/.test($('consulting-sales').textContent), 'COA penjualan 4 pilihan');
  ok(/Pilih perlakuan PPN dan COA penjualan/.test($('consulting-journals').textContent) && q('[data-total="sales"]').textContent === '50,900,000.02', 'Jurnal kosong sebelum memilih; Penjualan = nominal TOP');
  setVal($('consulting-tax'), 'UMKM'); ok(!q('[data-umkm-note]').hidden && q('[data-total="ppn"]').textContent === '0.00', 'UMKM: catatan muncul, PPN 0');
  setVal($('consulting-tax'), 'PKP'); setVal($('consulting-sales'), 'sales_consulting');
  ok(qa('#consulting-journals tr').length === 3 && $('consulting-debit').textContent === $('consulting-credit').textContent && $('consulting-debit').textContent === q('[data-total="gross"]').textContent, 'PKP: jurnal Piutang / Hutang PPN DN / Penjualan, balance');
  click($('consulting-save')); await sleep(30);
  ok($('swal').hidden && !W.location.hash.startsWith('#list'), 'Nomor PO & faktur wajib (validasi form)');
  setVal($('consulting-po'), 'PO-JTK-2612', 'input'); setVal($('consulting-faktur'), '010.000-26.00019999', 'input');
  click($('consulting-save')); await sleep(400);
  ok(!$('swal').hidden && /Berhasil disimpan/.test($('swalTitle').textContent), 'Simpan: SweetAlert Berhasil disimpan');
  swalOk(); await sleep(60);
  ok(W.location.hash === '#list' && $('count-consulting').textContent === '4' && $('count-invoiced').textContent === '10', 'Kembali ke daftar: Konsultasi 4, Invoiced 10');
  tab(3); ok(rows('table_invoiced').some(tr => /263\/STM\/2026/.test(tr.textContent) && /PKP/.test(tr.textContent)), 'Invoice baru muncul di tab Invoiced');

  // Detail invoice konsultasi
  await go('#form/view/I101');
  ok(/Detail invoice konsultasi/.test(q('#pg-form h2').textContent) && $('consulting-po').readOnly && $('consulting-tax').disabled && !$('consulting-save') && qa('#consulting-journals tr').length === 3, 'Detail invoice: read-only + jurnal tersimpan');

  // Buat invoice Vuca
  await go('#vuca/add/P207');
  ok(/Buat invoice Vuca/.test(q('#pg-vuca h2').textContent) && q('[data-total="pph"]').textContent === '- 75,000.00' && q('[data-total="net"]').textContent === '14,925,000.00', 'Form Vuca: PPh Final 0,5%, total akhir');
  ok($('vuca-journals').hidden && !$('vuca-journal-empty').hidden, 'Jurnal Vuca tampil setelah pilih COA');
  setVal($('vuca-sales'), 'sales_consulting');
  ok(!$('vuca-journals').hidden && $('vuca-debit').textContent === '15,000,000.00' && q('[data-vuca-sales-code]').textContent === '4101-01-01', 'Jurnal Vuca: Piutang + PPh Final Disetor / Penjualan');
  setVal($('vuca-po'), 'PO-KAI-1130', 'input'); setVal($('vuca-faktur'), '-', 'input'); click($('vuca-save')); await sleep(400); swalOk(); await sleep(60);
  ok($('count-consulting').textContent === '3' && W.eval("Object.values(S.INV).some(i=>i.no==='022/VSB/2026')"), 'Invoice Vuca tersimpan 022/VSB/2026');

  // Non Konsultasi
  tab(2);
  ok(qa('#table_penawaran_non_konsultasi thead th').map(t => t.textContent).join('|') === 'No.|No. Invoice|Kepada|Company|No. Penawaran|Penjualan|PIC|Revisi|Status|Aksi', 'Kolom tab Non Konsultasi');
  const nClosed = rows('table_penawaran_non_konsultasi').find(tr => /Closed/.test(tr.textContent));
  ok(labels(menuOf(nClosed)) === 'Cetak invoice|Cetak kwitansi', 'Invoice Closed: hanya Cetak invoice + Cetak kwitansi (tab Non Konsultasi tidak berubah)');
  W.InvoiceActionMenu.close();
  const nOpen = rows('table_penawaran_non_konsultasi').find(tr => /Invoice Created/.test(tr.textContent));
  ok(labels(menuOf(nOpen)) === 'Lihat invoice|Edit invoice|Cetak invoice|Cetak kwitansi', 'Invoice non konsultasi: Lihat, Edit, Cetak, Kwitansi');
  W.InvoiceActionMenu.close();
  click($('btnListNonKons')); await sleep(30);
  ok(/List Penawaran Non Konsultasi/.test(q('#pg-nk h2').textContent) && rows('table_list_penawaran_non_kons').length === 3, 'List Penawaran Non Konsultasi: 3 penawaran');
  const q7 = rows('table_list_penawaran_non_kons').find(tr => /NK-2611-0007/.test(tr.textContent));
  ok(/Draft/.test(q7.textContent) && !q7.querySelector('.invoice-action-toggle') && q7.querySelector('a[title="Buat Invoice"]'), 'Penawaran tanpa invoice: Draft, hanya Buat invoice');
  click(q7.querySelector('a[title="Buat Invoice"]')); await sleep(30);
  ok(/Buat invoice non konsultasi/.test(q('#pg-form h2').textContent) && qa('[data-item]').length === 2 && /Biaya kirim: 150,000.00/.test(q('#pg-form').textContent), 'Form non konsultasi: rincian item + biaya kirim');
  ok(/4101-01-07 - Penjualan Lain-lain/.test($('consulting-sales').textContent) && q('[data-total="sales"]').textContent === '7,750,000.00', 'COA Penjualan Lain-lain; penjualan = item + biaya kirim');
  setVal($('consulting-tax'), 'PKP'); setVal($('consulting-sales'), 'sales_other'); setVal($('consulting-po'), 'PO-ADM-1130', 'input'); setVal($('consulting-faktur'), '010.000-26.00020001', 'input');
  click($('consulting-save')); await sleep(400); swalOk(); await sleep(60);
  ok(W.location.hash === '#list/2' && rows('table_penawaran_non_konsultasi').some(tr => /PT Astra Daihatsu Motor/.test(tr.textContent)), 'Invoice non konsultasi tersimpan, kembali ke tab Non Konsultasi');
  tab(3); ok(rows('table_invoiced').some(tr => /PT Astra Daihatsu Motor/.test(tr.textContent) && /Non Konsultasi/.test(tr.textContent)) && $('count-invoiced').textContent === '12', 'Invoice non konsultasi baru ikut tampil di tab Invoiced'); tab(2);
  click($('btnListNonKons')); await sleep(30);
  const q7b = rows('table_list_penawaran_non_kons').find(tr => /NK-2611-0007/.test(tr.textContent));
  ok(/Invoice Created/.test(q7b.textContent) && q7b.cells[5].textContent === '1', 'Penawaran: Invoice Created, jumlah invoice 1');
  click(menuOf(q7b).find(a => /Tutup penawaran/.test(a.textContent))); ok(/Konfirmasi Penutupan/.test($('swalTitle').textContent), 'Tutup penawaran: konfirmasi');
  swalOk(); await sleep(30); swalOk();
  ok(!rows('table_list_penawaran_non_kons').some(tr => /NK-2611-0007/.test(tr.textContent)), 'Penawaran ditutup hilang dari list');

  click($('btnReset')); swalOk(); await sleep(60);
  ok($('count-consulting').textContent === '5' && $('count-invoiced').textContent === '9', 'Reset data');
  ok(!errors.length, 'Tidak ada error JS: ' + errors.join('; '));
  console.log(`OK — ${n} pemeriksaan lulus.`);
})().catch(e => { console.error('GAGAL:', e.message); process.exit(1); });
