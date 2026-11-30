/*
 * Satu file PDF dokumen pengajuan (RP-R-40..42): sampul, lalu per dokumen form, lampiran dokumen, lampiran tambahan.
 * Cetakan HTML difoto dengan html2canvas; lampirannya tetap di tempat dan tampil seperti print asli (judul, keterangan, ukuran).
 * Cetakan mPDF, lampiran yang tidak ditampilkan halaman cetak, dan lampiran tambahan disalin utuh dengan pdf-lib.
 * Apa pun yang gagal dimuat mendapat halaman penanda dan masuk daftar masalah; tidak ada yang dilewati diam-diam.
 */
(function (root, factory) {
	if (typeof module === 'object' && module.exports) module.exports = factory(root);
	else root.RpDocumentPdf = factory(root);
}(typeof self !== 'undefined' ? self : this, function (root) {
	'use strict';

	var A4 = [595.28, 841.89];
	var MARGIN = 28; // ~10mm
	var FORM_WIDTH = 718; // 190mm pada 96dpi
	var SCALE = 2;

	function fileKind(bytes) {
		var b = bytes || [];
		if (b[0] === 0x25 && b[1] === 0x50 && b[2] === 0x44 && b[3] === 0x46) return 'pdf';
		if ((b[0] === 0xFF && b[1] === 0xD8) || (b[0] === 0x89 && b[1] === 0x50) || (b[0] === 0x47 && b[1] === 0x49)
			|| (b[0] === 0x42 && b[1] === 0x4D) || (b[8] === 0x57 && b[9] === 0x45 && b[10] === 0x42)) return 'image';
		return 'other';
	}

	function urlKey(url, base) {
		var parsed = new URL(url, base || 'http://local/');
		try { return decodeURIComponent(parsed.pathname); } catch (e) { return parsed.pathname; }
	}

	function baseName(url) {
		return urlKey(url).split('/').pop();
	}

	/** Lampiran dari server yang belum ditampilkan di dalam form; sisanya ditambahkan sebagai halaman sendiri. */
	function remainingAttachments(fromServer, shown, base) {
		var seen = {};
		(shown || []).forEach(function (url) { seen[urlKey(url, base)] = true; });
		return (fromServer || []).filter(function (item) {
			var key = item.url ? urlKey(item.url, base) : 'missing:' + item.name;
			if (seen[key]) return false;
			seen[key] = true;
			return true;
		});
	}

	/**
	 * Potongan halaman [awal, akhir] untuk gambar form setinggi total.
	 * candidates = posisi boleh dipotong; blocked = [atas, bawah] yang tidak boleh terbelah; forced = pemisah halaman dari CSS.
	 */
	function pageSlices(total, pageHeight, candidates, blocked, forced) {
		var safe = candidates.filter(function (y) {
			return !blocked.some(function (range) { return y > range[0] + 1 && y < range[1] - 1; });
		}).sort(function (a, b) { return a - b; });
		var breaks = forced.filter(function (y) { return y > 0 && y < total; }).sort(function (a, b) { return a - b; });
		var slices = [], start = 0;
		while (total - start > 1) {
			var limit = Math.min(start + pageHeight, total);
			var end = breaks.find(function (y) { return y > start + 1 && y <= limit; });
			if (end === undefined) {
				end = limit;
				if (limit < total) {
					var fit = safe.filter(function (y) { return y > start + pageHeight * 0.3 && y <= limit; }).pop();
					if (fit !== undefined) end = fit;
				}
			}
			slices.push([start, end]);
			start = end;
		}
		return slices;
	}

	// Font bawaan PDF hanya mengenal WinAnsi.
	function ansi(text) {
		return String(text == null ? '' : text).replace(/[–—]/g, '-').replace(/[‘’]/g, "'").replace(/[“”]/g, '"')
			.replace(/[^\x20-\x7E\xA0-\xFF]/g, '?');
	}

	function wrap(text, font, size, width) {
		var lines = [], line = '';
		ansi(text).split(/\s+/).forEach(function (word) {
			var next = line ? line + ' ' + word : word;
			if (line && font.widthOfTextAtSize(next, size) > width) { lines.push(line); line = word; }
			else line = next;
		});
		lines.push(line);
		return lines;
	}

	function writer(pdf, fonts) {
		var page = null, y = 0;
		function add() { page = pdf.addPage(A4); y = A4[1] - MARGIN; }
		add();
		return function (text, size, bold, gap) {
			var font = bold ? fonts.bold : fonts.regular;
			wrap(text, font, size, A4[0] - 2 * MARGIN).forEach(function (line) {
				if (y - size < MARGIN) add();
				y -= size * 1.35;
				page.drawText(line, {x: MARGIN, y: y, size: size, font: font});
			});
			y -= gap || 0;
		};
	}

	function cover(pdf, fonts, data) {
		var write = writer(pdf, fonts);
		write(data.title, 15, true, 6);
		write(data.subtitle, 9, false, 12);
		data.batches.forEach(function (batch) {
			write(batch.no_pengajuan + ' (' + batch.company + ')', 11, true, 2);
			write(batch.documents.join(', '), 9, false, 9);
		});
	}

	function notice(pdf, fonts, heading, message) {
		var write = writer(pdf, fonts);
		write(heading, 12, true, 8);
		write(message, 10, false);
	}

	/** Gambar (sudah JPEG) dipaskan ke satu halaman A4, orientasi mengikuti gambar. */
	async function imagePage(pdf, jpeg, width, height, top) {
		var size = !top && width > height ? [A4[1], A4[0]] : A4;
		var scale = Math.min((size[0] - 2 * MARGIN) / width, (size[1] - 2 * MARGIN) / height);
		if (top) scale = (size[0] - 2 * MARGIN) / width;
		var image = await pdf.embedJpg(jpeg);
		var w = width * scale, h = height * scale;
		pdf.addPage(size).drawImage(image, {x: (size[0] - w) / 2, y: top ? size[1] - MARGIN - h : (size[1] - h) / 2, width: w, height: h});
	}

	async function copyPdf(pdf, bytes, env) {
		try {
			var source = await env.PDFLib.PDFDocument.load(bytes);
			var pages = await pdf.copyPages(source, source.getPageIndices());
			pages.forEach(function (page) { pdf.addPage(page); });
			return;
		} catch (error) {
			// PDF terenkripsi atau rusak ringan: coba tampilkan sebagai gambar.
			var images = await env.rasterPdf(bytes);
			for (var i = 0; i < images.length; i++) await imagePage(pdf, images[i].jpeg, images[i].width, images[i].height);
		}
	}

	async function load(env, url) {
		var response = await env.fetch(url, {credentials: 'same-origin'});
		if (!response.ok) throw new Error('Tidak bisa dimuat (HTTP ' + response.status + ').');
		if (response.redirected && urlKey(response.url, url) !== urlKey(url, response.url)) {
			throw new Error('Dialihkan ke halaman lain; sesi habis atau tidak ada hak akses.');
		}
		return {bytes: new Uint8Array(await response.arrayBuffer()), type: response.headers.get('content-type') || ''};
	}

	async function appendFile(pdf, env, bytes) {
		var kind = fileKind(bytes);
		if (kind === 'pdf') return copyPdf(pdf, bytes, env);
		if (kind === 'image') {
			var image = await env.rasterImage(bytes);
			return imagePage(pdf, image.jpeg, image.width, image.height);
		}
		throw new Error('Jenis file ini tidak bisa dicetak ke PDF. Buka lampirannya secara terpisah.');
	}

	/**
	 * data: {title, subtitle, cover: bool, batches: [{no_pengajuan, company, documents: []}],
	 *        documents: [{no_dokumen, no_pengajuan, print_url, initial: [{name,url}], additional: [{name,url}]}]}
	 * options: {onProgress(done, total, no), cancelled(), env}
	 */
	async function build(data, options) {
		options = options || {};
		var env = Object.assign(browserEnv(), options.env || {});
		var pdf = await env.PDFLib.PDFDocument.create();
		var fonts = {
			regular: await pdf.embedFont(env.PDFLib.StandardFonts.Helvetica),
			bold: await pdf.embedFont(env.PDFLib.StandardFonts.HelveticaBold)
		};
		var problems = [];
		function fail(doc, file, error) {
			var message = (error && error.message) || 'Gagal dimuat.';
			problems.push({no_dokumen: doc.no_dokumen, file: file, message: message});
			notice(pdf, fonts, doc.no_dokumen + ' - ' + file, message);
		}
		if (data.cover) cover(pdf, fonts, data);

		for (var i = 0; i < data.documents.length; i++) {
			if (options.cancelled && options.cancelled()) return null;
			var doc = data.documents[i];
			if (options.onProgress) options.onProgress(i, data.documents.length, doc.no_dokumen);
			var shown = [];
			// (a) form, termasuk lampiran dokumen yang memang ditampilkan halaman cetaknya
			try {
				if (!doc.print_url) throw new Error('Tidak ada cetakan untuk tipe dokumen ini.');
				var form = await load(env, doc.print_url);
				if (fileKind(form.bytes) === 'pdf') {
					await copyPdf(pdf, form.bytes, env);
				} else {
					if (form.type.indexOf('text/html') === -1) throw new Error('Cetakan dokumen tidak dikenali.');
					var rendered = await env.renderForm(new TextDecoder().decode(form.bytes), doc.print_url);
					shown = rendered.shown || [];
					(rendered.problems || []).forEach(function (problem) {
						problems.push({no_dokumen: doc.no_dokumen, file: problem.file, message: problem.message});
					});
					for (var p = 0; p < rendered.pages.length; p++) {
						await imagePage(pdf, rendered.pages[p].jpeg, rendered.pages[p].width, rendered.pages[p].height, true);
					}
				}
			} catch (error) {
				fail(doc, 'Form dokumen', error);
			}
			// (b) lampiran dokumen, lalu (c) lampiran tambahan dari Atur Pembayaran
			var files = remainingAttachments(doc.initial, shown, doc.print_url).concat(doc.additional || []);
			for (var f = 0; f < files.length; f++) {
				try {
					if (!files[f].url) throw new Error('File tercatat tetapi tidak ada di server.');
					await appendFile(pdf, env, (await load(env, files[f].url)).bytes);
				} catch (error) {
					fail(doc, files[f].name, error);
				}
			}
		}
		if (options.onProgress) options.onProgress(data.documents.length, data.documents.length, '');
		return {bytes: await pdf.save(), problems: problems, pages: pdf.getPageCount()};
	}

	// ---- bagian yang butuh DOM browser ----

	/**
	 * Tandai lampiran di halaman cetak tanpa memindahkannya: setiap wadah PDF diberi data-pdf-url.
	 * Petty cash menaruh URL di dalam script; kasbon departemen/stok memakai iframe.
	 */
	function markAttachments(doc, base) {
		var absolute = function (raw) { return new URL(raw.split('#')[0], base).href; };
		doc.querySelectorAll('script').forEach(function (script) {
			var url = /pdfUrl\s*=\s*'([^']+)'/.exec(script.textContent), id = /containerId\s*=\s*'([^']+)'/.exec(script.textContent);
			var container = url && id && doc.getElementById(id[1]);
			if (container) container.setAttribute('data-pdf-url', url[1]);
		});
		doc.querySelectorAll('iframe[src*="assets/"]').forEach(function (frame) {
			if (frame.closest('[data-pdf-url]')) return;
			var holder = doc.createElement('div');
			holder.className = 'rp-iframe-attachment';
			holder.setAttribute('data-pdf-url', frame.getAttribute('src').split('#')[0]);
			frame.replaceWith(holder);
		});
		var urls = [];
		doc.querySelectorAll('[data-pdf-url]').forEach(function (el) {
			el.setAttribute('data-pdf-url', absolute(el.getAttribute('data-pdf-url')));
			urls.push(el.getAttribute('data-pdf-url'));
		});
		doc.querySelectorAll('img.attachment-img, .evidence-item img').forEach(function (img) {
			var raw = img.getAttribute('src');
			if (!raw || raw.indexOf('data:') === 0) return;
			img.setAttribute('data-attachment', '1');
			urls.push(absolute(raw));
		});
		return urls;
	}

	/** HTML cetakan tanpa script dan dengan aturan @media print aktif, supaya tampil seperti hasil print. */
	function prepareHtml(html, base) {
		var doc = new DOMParser().parseFromString(html, 'text/html');
		var shown = markAttachments(doc, base);
		// Status "memuat" milik script halaman cetak tidak ikut; lampirannya dirender di sini.
		doc.querySelectorAll('script, iframe, object, embed, meta[http-equiv], .no-print, base, .transport-pdf-notice, .periodik-pdf-notice')
			.forEach(function (el) { el.remove(); });
		doc.querySelectorAll('*').forEach(function (el) {
			Array.from(el.attributes).forEach(function (attr) {
				if (/^on/i.test(attr.name) || /^\s*javascript:/i.test(attr.value)) el.removeAttribute(attr.name);
			});
		});
		doc.querySelectorAll('style').forEach(function (style) {
			style.textContent = style.textContent.replace(/@media\s+screen\b/gi, '@media not all').replace(/@media\s+print\b/gi, '@media all');
		});
		doc.querySelectorAll('link[media="print"]').forEach(function (link) { link.media = 'all'; });
		var baseEl = doc.createElement('base');
		baseEl.href = base;
		var policy = doc.createElement('meta');
		policy.httpEquiv = 'Content-Security-Policy';
		policy.content = "script-src 'none'";
		var reset = doc.createElement('style');
		reset.textContent = 'html,body{margin:0!important;background:#fff!important}';
		doc.head.prepend(policy, baseEl);
		doc.head.appendChild(reset);
		return {html: '<!DOCTYPE html>' + doc.documentElement.outerHTML, shown: shown};
	}

	function toJpeg(canvas) {
		var data = canvas.toDataURL('image/jpeg', 0.88).split(',')[1];
		return Uint8Array.from(atob(data), function (c) { return c.charCodeAt(0); });
	}

	function isBlank(canvas) {
		var probe = document.createElement('canvas');
		probe.width = 80;
		probe.height = 110;
		var ctx = probe.getContext('2d');
		ctx.drawImage(canvas, 0, 0, probe.width, probe.height);
		var data = ctx.getImageData(0, 0, probe.width, probe.height).data;
		for (var i = 0; i < data.length; i += 4) if (data[i] < 245 || data[i + 1] < 245 || data[i + 2] < 245) return false;
		return true;
	}

	function withTimeout(promise, ms, message) {
		return Promise.race([promise, new Promise(function (resolve, reject) { setTimeout(function () { reject(new Error(message)); }, ms); })]);
	}

	/** Struktur dan ukuran halaman lampiran PDF mengikuti script halaman cetak masing-masing, supaya CSS aslinya berlaku. */
	function attachmentPage(doc, container, canvas, size) {
		var kind = ['transport', 'periodik'].filter(function (name) { return container.classList.contains(name + '-pdf-attachment'); })[0];
		var wrap = function (className, child) {
			var el = doc.createElement('div');
			el.className = className;
			el.appendChild(child);
			return el;
		};
		if (kind) {
			var mm = 25.4 / 72, fit = Math.min(190 / (size.width * mm), 276 / (size.height * mm));
			canvas.style.width = size.width * mm * fit + 'mm';
			canvas.style.height = size.height * mm * fit + 'mm';
			return wrap(kind + '-pdf-page', canvas);
		}
		if (container.classList.contains('pdf-attachment-wrapper')) {
			var img = doc.createElement('img');
			img.className = 'pdf-page-image';
			img.src = canvas.toDataURL('image/jpeg', 0.9);
			return wrap('pdf-page-container pagebreak', img);
		}
		canvas.className = 'pdf-page-canvas';
		if (container.classList.contains('pdf-pages-container')) {
			canvas.style.width = '550px';
			return canvas;
		}
		if (container.classList.contains('rp-iframe-attachment')) {
			canvas.style.cssText = 'display:block;width:100%;height:auto';
			return canvas;
		}
		if (container.closest('.kasbon-attachment')) {
			canvas.style.cssText = 'display:block;max-width:100%;height:auto';
			return canvas;
		}
		return wrap('pdf-page-box', canvas);
	}

	function fileMessage(doc, text) {
		var el = doc.createElement('p');
		el.style.cssText = 'color:#a94442;border:1px solid #ebccd1;padding:6px;font-size:11px';
		el.textContent = text;
		return el;
	}

	async function renderInlineAttachments(doc, problems) {
		var containers = Array.from(doc.querySelectorAll('[data-pdf-url]'));
		for (var i = 0; i < containers.length; i++) {
			var container = containers[i], url = container.getAttribute('data-pdf-url'), source = null;
			container.textContent = '';
			try {
				if (!root.pdfjsLib) throw new Error('Pembaca PDF tidak tersedia.');
				var file = await load(browserEnv(), url);
				if (fileKind(file.bytes) !== 'pdf') throw new Error('Isi file bukan PDF.');
				source = await root.pdfjsLib.getDocument({data: file.bytes}).promise;
				for (var n = 1; n <= source.numPages; n++) {
					var page = await source.getPage(n);
					var size = page.getViewport({scale: 1});
					var viewport = page.getViewport({scale: 1400 / Math.max(size.width, size.height)});
					// pdf.js memuat font ke dokumen utama, jadi digambar di sini lalu disalin ke dalam form.
					var drawn = document.createElement('canvas');
					drawn.width = Math.ceil(viewport.width);
					drawn.height = Math.ceil(viewport.height);
					await page.render({canvasContext: drawn.getContext('2d'), viewport: viewport, intent: 'print'}).promise;
					var canvas = doc.createElement('canvas');
					canvas.width = drawn.width;
					canvas.height = drawn.height;
					canvas.getContext('2d').drawImage(drawn, 0, 0);
					container.appendChild(attachmentPage(doc, container, canvas, size));
				}
			} catch (error) {
				var message = (error && error.message) || 'Gagal dimuat.';
				problems.push({file: baseName(url), message: message});
				container.textContent = '';
				container.appendChild(fileMessage(doc, 'Lampiran ' + baseName(url) + ' tidak bisa dimuat: ' + message));
			} finally {
				if (source) await source.destroy();
			}
		}
		await Promise.all(Array.from(doc.images, function (img) {
			return img.decode().catch(function () {
				if (!img.hasAttribute('data-attachment')) return;
				var name = baseName(img.src);
				problems.push({file: name, message: 'Gambar tidak bisa dimuat.'});
				img.replaceWith(fileMessage(doc, 'Lampiran ' + name + ' tidak bisa dimuat.'));
			});
		}));
	}

	async function renderForm(source, base) {
		var prepared = prepareHtml(source, new URL(base, root.location.href).href);
		var frame = document.createElement('iframe');
		frame.setAttribute('aria-hidden', 'true');
		frame.style.cssText = 'position:fixed;left:-20000px;top:0;border:0;width:' + FORM_WIDTH + 'px;height:1000px';
		try {
			await withTimeout(new Promise(function (resolve) {
				frame.onload = resolve;
				frame.srcdoc = prepared.html;
				document.body.appendChild(frame);
			}), 30000, 'Cetakan dokumen terlalu lama dimuat.');
			var doc = frame.contentDocument, body = doc.body;
			var problems = [];
			await renderInlineAttachments(doc, problems);
			if (doc.fonts) await doc.fonts.ready;
			var width = Math.max(FORM_WIDTH, body.scrollWidth);
			var pageHeight = width * (A4[1] - 2 * MARGIN) / (A4[0] - 2 * MARGIN);
			// Tinggi jendela = satu halaman, supaya ukuran relatif (vh) berlaku seperti saat print.
			frame.style.width = width + 'px';
			frame.style.height = Math.floor(pageHeight) + 'px';
			doc.querySelectorAll('img, canvas').forEach(function (el) {
				var rect = el.getBoundingClientRect();
				if (rect.height <= pageHeight - 40) return;
				el.style.setProperty('width', Math.floor(rect.width * (pageHeight - 40) / rect.height) + 'px', 'important');
				el.style.setProperty('height', Math.floor(pageHeight - 40) + 'px', 'important');
			});
			var height = Math.ceil(Math.max(body.scrollHeight, body.getBoundingClientRect().height));

			var top = body.getBoundingClientRect().top, candidates = [], blocked = [], forced = [];
			body.querySelectorAll('*').forEach(function (el) {
				var rect = el.getBoundingClientRect();
				var css = frame.contentWindow.getComputedStyle(el);
				// Pemisah halaman sering berupa elemen kosong, jadi diperiksa sebelum tinggi.
				if (css.breakBefore === 'page' || css.pageBreakBefore === 'always') forced.push(rect.top - top);
				if (css.breakAfter === 'page' || css.pageBreakAfter === 'always') forced.push(rect.bottom - top);
				if (!rect.height) return;
				candidates.push(rect.bottom - top, rect.top - top);
				var keep = css.breakInside === 'avoid' || css.pageBreakInside === 'avoid';
				if (/^(TR|IMG|CANVAS|P|LI|H[1-6])$/.test(el.tagName) || (keep && rect.height <= pageHeight)) {
					blocked.push([rect.top - top, rect.bottom - top]);
				}
			});

			var full = await root.html2canvas(body, {scale: SCALE, backgroundColor: '#ffffff', useCORS: true, logging: false,
				width: width, height: height, windowWidth: width, windowHeight: Math.floor(pageHeight)});
			var pages = [];
			pageSlices(height, pageHeight, candidates, blocked, forced).forEach(function (slice) {
				var canvas = document.createElement('canvas');
				canvas.width = full.width;
				canvas.height = Math.max(1, Math.round((slice[1] - slice[0]) * SCALE));
				var ctx = canvas.getContext('2d');
				ctx.fillStyle = '#fff';
				ctx.fillRect(0, 0, canvas.width, canvas.height);
				ctx.drawImage(full, 0, Math.round(slice[0] * SCALE), full.width, canvas.height, 0, 0, canvas.width, canvas.height);
				if (!isBlank(canvas)) pages.push({jpeg: toJpeg(canvas), width: canvas.width, height: canvas.height});
			});
			if (!pages.length) throw new Error('Cetakan dokumen kosong.');
			return {pages: pages, shown: prepared.shown, problems: problems};
		} finally {
			frame.remove();
		}
	}

	/** Lewat bitmap supaya rotasi EXIF foto ponsel ikut diterapkan; sisi terpanjang dibatasi. */
	async function rasterImage(bytes) {
		var bitmap = await createImageBitmap(new Blob([bytes]));
		var scale = Math.min(1, 2200 / Math.max(bitmap.width, bitmap.height));
		var canvas = document.createElement('canvas');
		canvas.width = Math.max(1, Math.round(bitmap.width * scale));
		canvas.height = Math.max(1, Math.round(bitmap.height * scale));
		var ctx = canvas.getContext('2d');
		ctx.fillStyle = '#fff';
		ctx.fillRect(0, 0, canvas.width, canvas.height);
		ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
		bitmap.close();
		return {jpeg: toJpeg(canvas), width: canvas.width, height: canvas.height};
	}

	async function rasterPdf(bytes) {
		if (!root.pdfjsLib) throw new Error('Pembaca PDF tidak tersedia.');
		var source = await root.pdfjsLib.getDocument({data: bytes.slice()}).promise;
		var images = [];
		try {
			for (var n = 1; n <= source.numPages; n++) {
				var page = await source.getPage(n);
				var viewport = page.getViewport({scale: 2});
				var canvas = document.createElement('canvas');
				canvas.width = viewport.width;
				canvas.height = viewport.height;
				await page.render({canvasContext: canvas.getContext('2d'), viewport: viewport, intent: 'print'}).promise;
				images.push({jpeg: toJpeg(canvas), width: canvas.width, height: canvas.height});
			}
		} finally {
			await source.destroy();
		}
		return images;
	}

	function browserEnv() {
		return {PDFLib: root.PDFLib, fetch: root.fetch && root.fetch.bind(root), renderForm: renderForm, rasterImage: rasterImage, rasterPdf: rasterPdf};
	}

	return {build: build, fileKind: fileKind, remainingAttachments: remainingAttachments, pageSlices: pageSlices,
		markAttachments: markAttachments, attachmentPage: attachmentPage, ansi: ansi};
}));
