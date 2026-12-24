<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
$sub = Rfq_rules::sub_number($rfq['no_rfq'], $s['sub_no']);
$co = 'PT Sentral Tehnologi Managemen';
$dept = implode(', ', array_unique(array_filter(array_column($rfq['items'], 'dept'))));
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><title><?= html_escape($sub) ?></title>
<style>
body{font:13px Arial,sans-serif;color:#222;margin:24px}
.kop{display:flex;justify-content:space-between;gap:16px;border-bottom:2px solid #222;padding-bottom:10px;margin-bottom:14px}
.ttl{font-size:18px;font-weight:700;text-align:right}
table{width:100%;border-collapse:collapse;margin-bottom:14px}
.items th,.items td{border:1px solid #555;padding:5px 7px;vertical-align:top}
.c{text-align:center}
.sign{margin-top:30px;text-align:right}
@media print{.noprint{display:none}body{margin:0}}
</style></head><body>
<button class="noprint" onclick="window.print()">Cetak / Simpan PDF</button>
<div class="kop"><div><b style="font-size:16px"><?= $co ?></b><div>Jl. MT. Haryono Kav. 10, Jakarta Timur 13330</div></div><div class="ttl">REQUEST FOR QUOTATION<div style="font-size:13px"><?= html_escape($sub) ?></div></div></div>
<table><tr><td style="width:55%;vertical-align:top"><b>Kepada</b><br><?= html_escape($s['nama']) ?><br><?= nl2br(html_escape($s['address'] ?: '-')) ?><br>Email: <?= html_escape($s['email'] ?: '-') ?></td>
    <td style="vertical-align:top">No. RFQ : <?= html_escape($sub) ?><br>Tanggal : <?= rfq_tgl($rfq['tanggal']) ?><?= $dept ? '<br>Departemen : ' . html_escape($dept) : '' ?></td></tr></table>
<p>Mohon kirimkan penawaran harga untuk pekerjaan / barang berikut<?= $rfq['keterangan'] ? ' (' . html_escape($rfq['keterangan']) . ')' : '' ?>:</p>
<table class="items"><thead><tr><th>No</th><th>Kode</th><th>Deskripsi</th><th>Qty</th><th>Satuan</th><th>Harga Satuan</th><th>Jumlah</th></tr></thead><tbody>
<?php foreach ($rfq['items'] as $i => $it): ?>
    <tr><td class="c"><?= $i + 1 ?></td><td><?= html_escape($it['kode']) ?></td><td><b><?= html_escape($it['nm_item']) ?></b><?= $it['spec_diminta'] ? '<br><small><b>Spesifikasi:</b> ' . nl2br(html_escape($it['spec_diminta'])) . '</small>' : '' ?></td><td class="c"><?= rfq_nf($it['qty']) ?></td><td class="c"><?= html_escape($it['unit']) ?></td><td style="width:110px"></td><td style="width:110px"></td></tr>
<?php endforeach ?>
</tbody></table>
<b>Mohon dicantumkan</b>
<ol><li>Harga satuan dan total (pisahkan PPN bila PKP).</li><li>Spesifikasi yang ditawarkan (merk / tipe / detail) bila berbeda.</li><li>Termin pembayaran (TOP) yang diminta.</li><li>Jadwal / lead time pekerjaan.</li><li>Masa berlaku penawaran.</li></ol>
<div class="sign">Hormat kami<br><br><br><br><b>Purchasing</b><br><?= $co ?></div>
</body></html>
