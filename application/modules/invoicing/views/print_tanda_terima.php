<?php
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Tanda Terima <?= $e($invoice->no_invoice) ?></title>
<style>
@page{size:A4 portrait;margin:6mm 12mm 12mm}*{box-sizing:border-box}body{font-family:Cambria,Georgia,serif;font-size:11pt;margin:0;color:#000}
.wrap{width:186mm;margin:0 auto}.kop{width:100%;border-collapse:collapse}.kop td{vertical-align:top}.kop .lg{width:52mm}.kop .lg img{width:50mm}
.kop .ad{font-family:Calibri,Arial,sans-serif;font-size:7.5pt;line-height:1.15;width:62mm}
.to{border:1px solid #000;border-radius:4mm;padding:3mm 4mm;font-family:'Times New Roman',serif;font-size:9pt;min-height:20mm}
.banner{width:100%;display:block}.boxrow{display:flex;justify-content:flex-end;margin-top:1mm}.boxrow .to{width:85mm}
.kopsus{display:flex;align-items:center;gap:8mm}.kopsus .banner{flex:1;min-width:0}.kopsus .to{flex:none;width:74mm;text-align:center}
.title{display:flex;align-items:baseline;margin-top:1mm;line-height:1.15}.title h1{flex:1;text-align:center;font-size:14pt;margin:0}
table.l{width:100%;border-collapse:collapse;margin-top:1mm;font-family:'Times New Roman',serif;font-size:10pt}
table.l th{border:1px solid #000;font-family:Cambria,serif;font-weight:400;font-size:11pt;padding:.5mm}
table.l td{border-left:1px solid #000;border-right:1px solid #000;padding:0 2mm;vertical-align:top}
table.l td.c{text-align:center}table.l tr.fill td{height:<?= max(12, 52 - count($lampiran) * 5) ?>mm;border-bottom:1px solid #000}
.sig{display:flex;justify-content:space-between;margin-top:1mm}.sig div{width:48%}.sig .r{text-align:center}
.nm{display:flex;justify-content:space-between;margin-top:26mm;font-weight:700}.nm span{width:48%}.nm .r{text-align:center}
.nb{font-family:Calibri,Arial,sans-serif;font-size:8pt;margin-top:3mm}
@media screen{body{background:#eee}.wrap{background:#fff;padding:5mm 10mm 10mm;margin:8mm auto;box-shadow:0 0 6px #aaa;width:210mm}}
</style>
</head>
<body>
<div class="wrap">
<?php ob_start(); ?>
<div class="to"><b><?= $e(mb_strtoupper((string) $invoice->nm_customer, 'UTF-8')) ?></b><br><br><b>Attn : <?= $e($attn) ?></b></div>
<?php $box = ob_get_clean(); ?>
<?php if ($kop['key'] === 'stm') : ?>
    <table class="kop"><tr>
        <td class="lg"><img src="<?= base_url($kop['logo']) ?>" alt="Sentral Sistem Consulting"></td>
        <td class="ad">MT. Haryono Square 3A Floor No. 2<br>Jl. MT. Haryono Kav. 10, Jakarta Timur 13330<br>Telp &nbsp;&nbsp;: (021) 29067201-3,<br>&nbsp;Fax &nbsp;&nbsp;: (021) 29067204.<br>Email &nbsp;: <u>sspm@sentral-sistem.com</u></td>
        <td><?= $box ?></td>
    </tr></table>
<?php elseif ($kop['key'] === 'sustain') : ?>
    <div class="kopsus"><img class="banner" src="<?= base_url($kop['logo']) ?>" alt="<?= $e($kop['nama']) ?>"><?= $box ?></div>
<?php else : ?>
    <img class="banner" src="<?= base_url($kop['logo']) ?>" alt="<?= $e($kop['nama']) ?>">
    <div class="boxrow"><?= $box ?></div>
<?php endif; ?>
    <div class="title"><h1>Tanda Terima</h1><span>No. : .........................................</span></div>
    <table class="l">
        <thead><tr><th style="width:16mm">No</th><th>Keterangan</th><th style="width:44mm">Jumlah</th></tr></thead>
        <tbody>
        <?php foreach ($lampiran as $i => $row) : ?>
            <tr><td class="c"><?= $i + 1 ?>.</td><td><?= $e($row['keterangan']) ?></td><td class="c"><?= (int) $row['jumlah'] ?></td></tr>
        <?php endforeach; ?>
            <tr class="fill"><td></td><td></td><td></td></tr>
        </tbody>
    </table>
    <div>Tanggal : <?= $e($tanggal) ?></div>
    <div class="sig"><div><?= $e($kop['nama']) ?></div><div class="r">Penerima</div></div>
    <div class="nm"><span>(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<?= $e($ttd) ?>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</span><span class="r">(<?= str_repeat('&nbsp;', 48) ?>)</span></div>
    <div class="nb">NB : Apabila dokumen sudah diterima mohon untuk tanda terima ini di Email : Finance@sentralsistem.com</div>
</div>
<script>window.onload = function () { setTimeout(function () { window.print(); }, 300); };</script>
</body>
</html>
