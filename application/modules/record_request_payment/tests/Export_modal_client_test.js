// Modal Export Beberapa PGJ: Select all, dua aksi (Excel / PDF) dan tombol PDF Dokumen. Script asli dari views/index.php.
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const {JSDOM} = require(process.env.JSDOM_PATH || 'jsdom');

const root = path.join(__dirname, '../../../..');
const view = fs.readFileSync(path.join(__dirname, '../views/index.php'), 'utf8');
const jquery = fs.readFileSync(path.join(root, 'assets/AdminLTE/plugins/jQuery/jquery-2.2.3.min.js'), 'utf8');
const script = view.match(/<script>\s*\$\(function \(\) \{\s*var endpoint[\s\S]*?<\/script>/)[0]
	.replace(/<\/?script>/g, '').replace(/<\?= json_encode\(site_url\('record_request_payment\/export_transfer_batches'\)\); \?>|<\?= json_encode\(site_url\('record_request_payment\/export_transfer_batches'\)\) \?>/, '"/batches"');

let checks = 0;
const check = (ok, message) => { checks++; assert.ok(ok, message); };

const dom = new JSDOM('<form id="rp-export-form"><div id="rp-export-modal"></div><select id="rp-export-status"><option value="unpaid">u</option></select>'
	+ '<input id="rp-export-from" type="date" value="2026-11-01"><input id="rp-export-to" type="date" value="2026-11-30"><select id="rp-export-category"><option value="Expense">e</option></select>'
	+ '<div id="rp-export-list"></div><div id="rp-export-error"></div><button type="submit" class="rp-export-action">x</button><button type="button" class="rp-export-action" id="rp-export-pdf">p</button></form>',
	{runScripts: 'outside-only'});
const win = dom.window;
win.eval(jquery);
const $ = win.jQuery;
const batches = [1, 2, 3].map(id => ({id, no: 'PGJ-' + id, company: 'STM', decided_at: '2026-11-02', count: 1, all: 1, paid: 0, net: 100}));
$.getJSON = () => ({done(cb) { cb({batches}); return this; }, fail() { return this; }});
// Modal Bootstrap: cukup memicu event tutup.
$.fn.modal = function (action) { if (action === 'hide') this.trigger('hidden.bs.modal'); return this; };
const downloads = [];
win.recDownloadPdf = (request, options) => downloads.push({request, options});
win.eval(script);

(async () => {
	await new Promise(resolve => setTimeout(resolve, 20));
	$('#rp-export-modal').trigger('show.bs.modal');
	const all = () => $('#rp-export-all')[0];
	const actions = () => $('.rp-export-action').toArray().map(b => b.disabled);
	const label = () => $('#rp-export-list label').text();
	check(all().checked && !all().indeterminate && /3 dari 3 PGJ dipilih/.test(label()), 'Everything selected after loading');
	check(actions().join() === 'false,false', 'Both actions enabled');

	$('[data-batch="2"]').prop('checked', false).trigger('change');
	check(!all().checked && all().indeterminate && /2 dari 3 PGJ dipilih/.test(label()), 'Partial selection is indeterminate');

	$('#rp-export-all').prop('checked', false).trigger('change');
	check(/0 dari 3/.test(label()) && actions().join() === 'true,true', 'Unselect all blocks both actions');
	$('#rp-export-pdf').triggerHandler('click');
	check(downloads.length === 0 && /minimal satu/.test($('#rp-export-error').text()), 'PDF without selection is rejected');

	$('#rp-export-all').prop('checked', true).trigger('change');
	check($('[data-batch]:checked').length === 3, 'Select all checks every batch');

	$('[data-batch="1"]').prop('checked', false).trigger('change');
	$('#rp-export-pdf').trigger('click');
	check(downloads.length === 1 && downloads[0].request.batches.join() === '2,3', 'PDF sends checked batches only');
	check(downloads[0].request.category === 'Expense' && downloads[0].request.status === 'unpaid' && downloads[0].request.from === '2026-11-01', 'PDF sends the modal filter');
	check(downloads[0].options.filename === 'Dokumen_Pengajuan_2026-11-01_sd_2026-11-30.pdf', 'File name carries the period');
	check(view.includes('rec-batch-pdf') && view.includes("$this->load->view('pdf_progress')"), 'Row button and progress modal are wired');

	console.log('PASS Export modal client: ' + checks + ' checks');
})().catch(error => { console.error(error); process.exit(1); });
