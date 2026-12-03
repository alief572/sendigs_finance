<?php
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$bupot = $row['bupot'];
// Folder upload diblokir; berkas dibuka lewat controller (butuh login) berdasarkan id baris.
$file = site_url('penerimaan_pph_23/berkas/bupot/' . rawurlencode((string) $row['id']));
$files = !empty($bupot['files']) ? $bupot['files'] : array($bupot['file']);
$lampiran = array();
foreach ($files as $i => $name) {
    $lampiran[] = array('url' => $file . ($i ? '/' . $i : ''), 'pdf' => strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'pdf');
}
$adaPdf = in_array(true, array_column($lampiran, 'pdf'), true);
$rows = array(
    'No. Record' => $bupot['no_record'], 'No. Bukti Potong' => $bupot['nomor'], 'Tanggal Bukti Potong' => date('d/m/Y', strtotime($bupot['tanggal'])),
    'Pemotong' => $row['customer'], 'NPWP / NITKU' => $bupot['npwp'] ?: '-', 'No. Invoice' => $row['no_invoice'], 'Company' => $row['company'],
    'Jenis' => $row['jenis'] === 'final' ? 'PPh Final 0,5%' : 'PPh 23', 'Nilai PPh' => number_format($bupot['nilai'] / 100, 2),
    'Penerimaan' => $row['penerimaan'] . ' (' . date('d/m/Y', strtotime($row['tanggal'])) . ', ' . ($row['dipotong'] ? 'Dipotong PPh' : 'Tidak Dipotong PPh') . ')',
    'Nama File' => implode(', ', $files),
);
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Bukti Potong <?= $e($bupot['no_record']) ?></title>
<style>
@page{size:A4 portrait;margin:15mm}body{font-family:Arial,sans-serif;font-size:10.5pt;margin:0;color:#000}
h1{font-size:14pt;margin:0 0 6mm}table{width:100%;border-collapse:collapse}td{border:1px solid #000;padding:2mm 3mm;vertical-align:top}td.l{width:48mm;font-weight:700}
.foot{margin-top:6mm;font-size:9pt;color:#444}.lampiran{page-break-before:always}.lampiran img,.lampiran canvas{width:100%;height:auto;display:block}
.page+.page,.att+.att{page-break-before:always}
</style>
</head>
<body>
<h1>Record Bukti Potong PPh</h1>
<table>
<?php foreach ($rows as $label => $value) : ?>
    <tr><td class="l"><?= $e($label) ?></td><td><?= $e($value) ?></td></tr>
<?php endforeach; ?>
</table>
<div class="foot">Dicetak <?= date('d/m/Y H:i') ?> · <?= $e($dicetak_oleh) ?></div>

<div class="lampiran" id="lampiran">
    <h1>Lampiran: File Bukti Potong</h1>
<?php foreach ($lampiran as $l) : ?>
<?php if ($l['pdf']) : ?>
    <div class="att pdf" data-url="<?= $e($l['url']) ?>"></div>
<?php else : ?>
    <div class="att"><img src="<?= $e($l['url']) ?>" alt="File bukti potong"></div>
<?php endif; ?>
<?php endforeach; ?>
</div>
<?php if ($adaPdf) : ?>
<script src="<?= base_url('assets/js/pdfjs/pdf.min.js') ?>"></script>
<script>
// Semua halaman PDF digambar sebagai canvas supaya ikut tercetak (pola Print Dokumen Request Payment).
(async function () {
    var box = document.getElementById('lampiran');
    try {
        pdfjsLib.GlobalWorkerOptions.workerSrc = <?= json_encode(base_url('assets/js/pdfjs/pdf.worker.min.js'), JSON_HEX_TAG) ?>;
        var targets = box.querySelectorAll('.att.pdf');
        for (var i = 0; i < targets.length; i++) {
            var pdf = await pdfjsLib.getDocument({url: targets[i].getAttribute('data-url'), withCredentials: true}).promise;
            for (var n = 1; n <= pdf.numPages; n++) {
                var page = await pdf.getPage(n), view = page.getViewport({scale: 2}), canvas = document.createElement('canvas');
                canvas.width = view.width; canvas.height = view.height; canvas.className = 'page';
                targets[i].appendChild(canvas);
                await page.render({canvasContext: canvas.getContext('2d'), viewport: view}).promise;
            }
        }
        // Gambar lampiran lain harus selesai dimuat sebelum dicetak.
        if (document.readyState !== 'complete') await new Promise(function (ok) { window.addEventListener('load', ok); });
        window.print();
    } catch (err) {
        box.insertAdjacentHTML('beforeend', '<p><b>File PDF tidak dapat ditampilkan. Cetak file lampiran secara terpisah.</b></p>');
    }
}());
</script>
<?php else : ?>
<script>window.onload = function () { window.print(); };</script>
<?php endif; ?>
</body>
</html>
