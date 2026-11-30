<?php // Progres dan unduhan PDF dokumen pengajuan (RP-R-40..42). Dipakai daftar dan detail Record. ?>
<div class="modal fade" id="rec-pdf-modal" tabindex="-1" role="dialog" aria-labelledby="rec-pdf-title" data-backdrop="static" data-keyboard="false">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header"><h4 class="modal-title" id="rec-pdf-title"><i class="fa fa-file-pdf-o"></i> PDF Dokumen Pengajuan</h4></div>
			<div class="modal-body">
				<div id="rec-pdf-status" role="status" aria-live="polite"></div>
				<div class="progress" style="margin:10px 0 0"><div class="progress-bar" id="rec-pdf-bar" style="width:0"></div></div>
				<div id="rec-pdf-problems" style="margin-top:10px;max-height:220px;overflow:auto"></div>
			</div>
			<div class="modal-footer"><button type="button" class="btn btn-default" id="rec-pdf-close">Batal</button></div>
		</div>
	</div>
</div>
<script>
// Hanya didefinisikan di sini; library PDF dimuat saat pertama dipakai.
(function () {
	var scripts = <?= json_encode([
		base_url('assets/js/vendor/pdf-lib-1.17.1.min.js'),
		base_url('assets/js/vendor/html2canvas-1.4.1.min.js'),
		base_url('assets/js/pdfjs/pdf.min.js'),
		base_url('assets/js/rp-document-pdf.js') . '?v=' . @filemtime(FCPATH . 'assets/js/rp-document-pdf.js'),
	]) ?>;
	var worker = <?= json_encode(base_url('assets/js/pdfjs/pdf.worker.min.js')) ?>;
	var endpoint = <?= json_encode(site_url('record_request_payment/document_package')) ?>;
	var LIMIT = 50, loading = null, run = 0;

	function libraries() {
		loading = loading || scripts.reduce(function (chain, src) {
			return chain.then(function () {
				return new Promise(function (resolve, reject) {
					var el = document.createElement('script');
					el.src = src;
					el.onload = resolve;
					el.onerror = function () { loading = null; reject(new Error('Library PDF gagal dimuat.')); };
					document.head.appendChild(el);
				});
			});
		}, Promise.resolve()).then(function () { window.pdfjsLib.GlobalWorkerOptions.workerSrc = worker; });
		return loading;
	}

	function esc(value) { return $('<div>').text(value == null ? '' : String(value)).html(); }

	/** request: {batches: [...], from?, to?, status?, category?}; options: {title, filename} */
	window.recDownloadPdf = function (request, options) {
		var token = ++run, status = $('#rec-pdf-status'), bar = $('#rec-pdf-bar'), problems = $('#rec-pdf-problems'), close = $('#rec-pdf-close');
		status.text('Mengumpulkan dokumen...');
		problems.empty();
		bar.css('width', '0');
		close.text('Batal');
		$('#rec-pdf-modal').modal('show');

		Promise.all([libraries(), Promise.resolve($.post(endpoint, request, null, 'json'))]).then(function (results) {
			var res = results[1];
			if (token !== run) return;
			if (!res || res.status !== 1) throw new Error((res && res.msg) || 'Gagal menyiapkan dokumen.');
			var total = res.documents.length;
			if (total > LIMIT && !window.confirm(total + ' dokumen akan digabung. Proses bisa lama dan filenya besar. Lanjutkan?')) {
				$('#rec-pdf-modal').modal('hide');
				return;
			}
			return window.RpDocumentPdf.build({
				cover: true,
				title: options.title,
				subtitle: total + ' dokumen, ' + res.batches.length + ' PGJ. Dicetak pada: ' + res.printed_at,
				batches: res.batches,
				documents: res.documents
			}, {
				cancelled: function () { return token !== run; },
				onProgress: function (done, count, no) {
					status.text(done < count ? 'Dokumen ' + (done + 1) + ' dari ' + count + ': ' + no : 'Menyusun file PDF...');
					bar.css('width', Math.round(done / count * 100) + '%');
				}
			}).then(function (result) {
				if (!result || token !== run) return;
				var link = document.createElement('a');
				link.href = URL.createObjectURL(new Blob([result.bytes], {type: 'application/pdf'}));
				link.download = options.filename.replace(/[^A-Za-z0-9_.-]/g, '_');
				document.body.appendChild(link);
				link.click();
				link.remove();
				setTimeout(function () { URL.revokeObjectURL(link.href); }, 60000);
				bar.css('width', '100%');
				close.text('Tutup');
				status.html('<b>Selesai.</b> ' + esc(link.download) + ' (' + result.pages + ' halaman) terunduh.');
				if (result.problems.length) {
					problems.html('<div class="alert alert-warning" style="margin:0"><b>' + result.problems.length +
						' bagian tidak bisa dimuat</b> (sudah ditandai di dalam PDF):<ul>' + result.problems.map(function (p) {
							return '<li>' + esc(p.no_dokumen) + ' - ' + esc(p.file) + ': ' + esc(p.message) + '</li>';
						}).join('') + '</ul></div>');
				}
			});
		}).catch(function (error) {
			if (token !== run) return;
			close.text('Tutup');
			status.html('<span class="text-danger">' + esc((error && error.message) || 'Gagal membuat PDF.') + '</span>');
		});
	};

	$(function () {
		$('#rec-pdf-close').on('click', function () { run++; $('#rec-pdf-modal').modal('hide'); });
	});
})();
</script>
