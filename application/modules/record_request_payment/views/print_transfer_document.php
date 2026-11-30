<?php
// Cetak Dokumen yang punya lampiran tambahan: form, lampiran dokumen, lampiran tambahan dirakit jadi satu PDF
// (mesin yang sama dengan PDF Dokumen per PGJ), lalu ditampilkan di viewer PDF browser untuk dicetak.
$document = [
	'no_dokumen' => $doc->no_dokumen,
	'print_url' => $original,
	'initial' => $initial,
	'additional' => array_map(static function ($file) {
		return ['name' => $file['nama'], 'url' => site_url('record_request_payment/transfer_file/' . $file['id'])];
	}, array_values($files)),
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="utf-8">
	<title><?= html_escape($doc->no_dokumen) ?></title>
	<style>
		html,body{height:100%;margin:0;font-family:Arial,sans-serif}
		body{display:flex;flex-direction:column}
		#status{padding:12px 16px;font-size:14px}
		#status ul{margin:6px 0 0}
		#viewer{flex:1;border:0;width:100%}
	</style>
</head>
<body>
	<div id="status" role="status" aria-live="polite">Menyiapkan dokumen...</div>
<script src="<?= base_url('assets/js/vendor/pdf-lib-1.17.1.min.js') ?>"></script>
<script src="<?= base_url('assets/js/vendor/html2canvas-1.4.1.min.js') ?>"></script>
<script src="<?= base_url('assets/js/pdfjs/pdf.min.js') ?>"></script>
<script src="<?= base_url('assets/js/rp-document-pdf.js') . '?v=' . @filemtime(FCPATH . 'assets/js/rp-document-pdf.js') ?>"></script>
<script>
(() => {
	const status = document.getElementById('status');
	if (window.pdfjsLib) {
		pdfjsLib.GlobalWorkerOptions.workerSrc = <?= json_encode(base_url('assets/js/pdfjs/pdf.worker.min.js')) ?>;
	}
	const data = <?= json_encode(['cover' => false, 'documents' => [$document]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR) ?>;
	function fail(error) {
		status.textContent = (error && error.message) || 'Gagal menyiapkan dokumen.';
	}
	if (!window.RpDocumentPdf || !window.PDFLib || !window.html2canvas) return fail(new Error('Library PDF gagal dimuat. Muat ulang halaman.'));
	RpDocumentPdf.build(data).then(result => {
		const viewer = document.createElement('iframe');
		viewer.id = 'viewer';
		viewer.title = 'Dokumen siap cetak';
		viewer.src = URL.createObjectURL(new Blob([result.bytes], {type: 'application/pdf'}));
		document.body.appendChild(viewer);
		if (!result.problems.length) {
			status.textContent = 'Dokumen siap. Cetak lewat tombol printer di tampilan PDF.';
			return;
		}
		status.textContent = result.problems.length + ' bagian tidak bisa dimuat (sudah ditandai di dalam PDF):';
		const list = document.createElement('ul');
		result.problems.forEach(problem => {
			const item = document.createElement('li');
			item.textContent = problem.file + ': ' + problem.message;
			list.appendChild(item);
		});
		status.appendChild(list);
	}).catch(fail);
})();
</script>
</body>
</html>
