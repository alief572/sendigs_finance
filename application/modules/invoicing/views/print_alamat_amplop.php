<?php
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Alamat Amplop <?= $e($invoice->no_invoice) ?></title>
<style>
@page{size:A4 portrait;margin:15mm}*{box-sizing:border-box}body{margin:0;color:#000}
.env{width:180mm;margin:0 auto;border:2.5px solid #4f81bd;border-radius:6mm;padding:1mm}.in{border:1px solid #4f81bd;border-radius:5mm;padding:6mm 8mm 7mm}
.yth{text-align:center;font-family:'Script MT Bold','Brush Script MT',cursive;font-size:20pt;font-weight:700;font-style:italic}
.pt{text-align:center;font-family:'Bell MT',Georgia,serif;font-size:17pt;font-weight:700;margin:4mm 0}
.ad{text-align:center;font-family:'Californian FB',Georgia,serif;font-size:12.5pt;line-height:1.35;margin:0 6mm}
.attn{text-align:center;font-family:'Bell MT',Georgia,serif;font-size:15pt;font-weight:700;margin:5mm 0 7mm}
.from{font-family:Garamond,Georgia,serif;font-weight:700}.from .n{font-size:10.5pt}.from .l{font-size:7.5pt;line-height:1.6}.from u{font-size:7.5pt}
@media screen{body{background:#eee;padding:10mm 0}.env{background:#fff}}
</style>
</head>
<body>
<div class="env"><div class="in">
    <div class="yth">Kepada Yth. :</div>
    <div class="pt"><?= $e(mb_strtoupper((string) $invoice->nm_customer, 'UTF-8')) ?></div>
    <div class="ad"><?= nl2br($e($alamat)) ?></div>
    <div class="attn">Attn : <?= $e($attn) ?></div>
    <div class="from">
        <div class="n"><?= $e($kop['pengirim']) ?></div>
        <div class="l">MTH Square Floor 3A No. 2 Jl. MT. Haryono Kav. 10 Jakarta Timur 13330<br>Phone: (021) 29067201-3, Fax: 29067204</div>
        <u>www.sentral-sistem.com</u> <span class="l">,</span> <u>sspm@sentral-sistem.com</u>
    </div>
</div></div>
<script>window.onload = function () { setTimeout(function () { window.print(); }, 300); };</script>
</body>
</html>
