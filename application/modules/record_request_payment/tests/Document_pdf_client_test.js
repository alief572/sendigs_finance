// Mesin PDF dokumen pengajuan: fungsi murni, pembuangan blok lampiran (jsdom) dan perakitan dengan pdf-lib asli.
const assert = require('assert');
const path = require('path');
const {JSDOM} = require(process.env.JSDOM_PATH || 'jsdom');
const root = path.join(__dirname, '../../../..');
const PDFLib = require(path.join(root, 'assets/js/vendor/pdf-lib-1.17.1.min.js'));
const engine = require(path.join(root, 'assets/js/rp-document-pdf.js'));

let checks = 0;
const check = (ok, message) => { checks++; assert.ok(ok, message); };

check(engine.fileKind([0x25, 0x50, 0x44, 0x46]) === 'pdf', 'PDF by signature');
check(engine.fileKind([0xFF, 0xD8, 0xFF]) === 'image' && engine.fileKind([0x89, 0x50, 0x4E, 0x47]) === 'image', 'Images by signature');
check(engine.fileKind([0x50, 0x4B, 3, 4]) === 'other', 'Office files are not printable');

const rest = engine.remainingAttachments(
	[{name: 'b foto.jpg', url: 'http://h/app/assets/expense/b%20foto.jpg'}, {name: 'hilang.pdf', url: null}, {name: 'c.docx', url: 'http://h/app/assets/expense/c.docx'}],
	['http://h/app/assets/expense/b foto.jpg'], 'http://h/app/x');
check(rest.map(f => f.name).join() === 'hilang.pdf,c.docx', 'Only attachments the print page does not show are appended');

check(JSON.stringify(engine.pageSlices(90, 100, [], [], [])) === '[[0,90]]', 'Short form is one page');
check(JSON.stringify(engine.pageSlices(250, 100, [40, 95, 130, 190], [], [])) === '[[0,95],[95,190],[190,250]]', 'Cut at the last element bottom that fits');
check(JSON.stringify(engine.pageSlices(150, 100, [80, 95], [[85, 110]], [])) === '[[0,80],[80,150]]', 'Never cut through a table row');
check(JSON.stringify(engine.pageSlices(150, 100, [90], [], [50])) === '[[0,50],[50,150]]', 'CSS page break is honoured');
check(JSON.stringify(engine.pageSlices(220, 100, [], [], [])) === '[[0,100],[100,200],[200,220]]', 'Hard cut when nothing fits');
check(engine.ansi('A – “b” 漢') === 'A - "b" ?', 'Cover text limited to the PDF font');

const dom = html => new JSDOM(html).window.document;
const base = 'http://h/app/expense/expense_print/1';
let doc = dom('<table><tr><td><img src="/app/assets/ttd.png"></td></tr></table><div class="pagebreak"><h3>Lampiran Bukti</h3><div class="attachment-item"><div>1. Bon bensin</div>'
	+ '<div class="pdf-render-container" data-pdf-url="/app/assets/expense/a.pdf"></div></div><div class="attachment-item"><img class="attachment-img" src="/app/assets/expense/b.jpg"></div></div>');
let urls = engine.markAttachments(doc, base);
check(urls.join() === 'http://h/app/assets/expense/a.pdf,http://h/app/assets/expense/b.jpg', 'Expense attachments recognised');
check(!!doc.querySelector('.pagebreak h3') && doc.querySelectorAll('.attachment-item').length === 2 && /Bon bensin/.test(doc.body.textContent), 'Original headings and labels stay in place');

doc = dom(`<div class="evidence-item"><div id="pdf-container-7"></div><script>var pdfUrl = '/app/assets/expense_petty_cash/e.pdf'; var containerId = 'pdf-container-7';</script></div><iframe src="/app/assets/expense/k.pdf#toolbar=0"></iframe>`);
urls = engine.markAttachments(doc, base);
check(urls.join() === 'http://h/app/assets/expense_petty_cash/e.pdf,http://h/app/assets/expense/k.pdf', 'Script-driven and iframe attachments recognised');
check(!doc.querySelector('iframe') && !!doc.querySelector('.rp-iframe-attachment[data-pdf-url]'), 'Iframe replaced by a render target');

const rendered = (html, selector) => {
	const d = dom(html), canvas = d.createElement('canvas');
	canvas.toDataURL = () => 'data:image/jpeg;base64,AA==';
	return engine.attachmentPage(d, d.querySelector(selector), canvas, {width: 595, height: 842});
};
check(rendered('<div class="pdf-render-container"></div>', 'div').className === 'pdf-page-box', 'Expense page box');
check(rendered('<div class="pdf-attachment-wrapper"></div>', 'div').className === 'pdf-page-container pagebreak', 'Cash page container');
const transport = rendered('<div class="transport-pdf-attachment"></div>', 'div');
check(transport.className === 'transport-pdf-page' && /mm$/.test(transport.firstChild.style.width), 'Transport page sized in mm');
check(rendered('<div class="kasbon-attachment"><div class="pdf-render-container"></div></div>', '.pdf-render-container').tagName === 'CANVAS', 'Cash advance canvas directly');

(async () => {
	const source = await PDFLib.PDFDocument.create();
	source.addPage([200, 200]);
	source.addPage([200, 200]);
	const pdfBytes = await source.save();
	const jpeg = new Uint8Array(Buffer.from('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==', 'base64'));
	const files = {
		'http://h/form-pdf': pdfBytes, 'http://h/form-html': Buffer.from('<html></html>'), 'http://h/a.pdf': pdfBytes,
		'http://h/b.jpg': Buffer.from([0xFF, 0xD8, 1]), 'http://h/c.docx': Buffer.from([0x50, 0x4B, 3, 4])
	};
	const requested = [];
	const env = {
		PDFLib,
		fetch: async url => {
			requested.push(url);
			const body = files[url];
			return {ok: !!body, status: body ? 200 : 404, url: url === 'http://h/login-redirect' ? 'http://h/login' : url,
				redirected: false, headers: {get: () => url.includes('html') ? 'text/html; charset=UTF-8' : 'application/octet-stream'},
				arrayBuffer: async () => new Uint8Array(body).buffer};
		},
		renderForm: async () => ({pages: [{jpeg, width: 1, height: 1}], shown: ['http://h/b.jpg'], problems: [{file: 'rusak.pdf', message: 'x'}]}),
		rasterImage: async () => ({jpeg, width: 1, height: 1}),
		rasterPdf: async () => []
	};
	const data = {cover: true, title: 'Dokumen Pengajuan PGJ-1', subtitle: '3 dokumen', batches: [{no_pengajuan: 'PGJ-1', company: 'STM', documents: ['DPM-1', 'EXP-1', 'X-1']}],
		documents: [
			{no_dokumen: 'DPM-1', print_url: 'http://h/form-pdf', initial: [], additional: [{name: 'c.docx', url: 'http://h/c.docx'}]},
			{no_dokumen: 'EXP-1', print_url: 'http://h/form-html', initial: [{name: 'b.jpg', url: 'http://h/b.jpg'}, {name: 'a.pdf', url: 'http://h/a.pdf'}, {name: 'hilang.pdf', url: null}], additional: [{name: 'tambahan.pdf', url: 'http://h/a.pdf'}]},
			{no_dokumen: 'X-1', print_url: '', initial: [{name: 'tidakada.pdf', url: 'http://h/tidakada.pdf'}], additional: []}
		]};
	const progress = [];
	const result = await engine.build(data, {env, onProgress: done => progress.push(done)});
	// sampul 1 | DPM: form 2 + penanda docx 1 | EXP: form 1 (b.jpg sudah di dalam form) + a.pdf 2 + penanda hilang 1 + tambahan 2 | X: penanda form 1 + penanda 404 1
	check(result.pages === 12, 'Every part is in the PDF, got ' + result.pages);
	check((await PDFLib.PDFDocument.load(result.bytes)).getPageCount() === 12, 'Output is a readable PDF');
	check(requested.join() === ['form-pdf', 'c.docx', 'form-html', 'a.pdf', 'a.pdf', 'tidakada.pdf'].map(n => 'http://h/' + n).join(),
		'Order per document: form, document attachments, then additional: ' + requested.join());
	check(result.problems.map(p => p.no_dokumen + ':' + p.file).join() === 'DPM-1:c.docx,EXP-1:rusak.pdf,EXP-1:hilang.pdf,X-1:Form dokumen,X-1:tidakada.pdf', 'Failures are reported, not skipped');
	check(progress.join() === '0,1,2,3', 'Progress reported per document');
	check(await engine.build(data, {env, cancelled: () => true}) === null, 'Cancel stops without output');
	const redirected = await engine.build({documents: [{no_dokumen: 'R', print_url: 'http://h/login-redirect', initial: []}]},
		{env: Object.assign({}, env, {fetch: async () => ({ok: true, status: 200, redirected: true, url: 'http://h/login', headers: {get: () => 'text/html'}, arrayBuffer: async () => new ArrayBuffer(0)})})});
	check(redirected.problems.length === 1 && /hak akses/.test(redirected.problems[0].message), 'Login redirect is not printed as a document');
	console.log('PASS Document PDF client: ' + checks + ' checks');
})().catch(error => { console.error(error); process.exit(1); });
