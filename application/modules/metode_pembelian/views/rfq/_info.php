<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
$tahap = array('penawaran' => 0, 'perbandingan' => 2, 'ditolak' => 2, 'approval' => 3, 'disetujui' => 4, 'po' => 5);
$cur = $tahap[$rfq['status']];
if ($rfq['status'] === 'penawaran' && Rfq_rules::check_close($rfq['suppliers']) === null) $cur = 1;
$dept = implode(', ', array_unique(array_filter(array_column($rfq['items'], 'dept'))));
?>
<div style="margin-bottom:12px">
    <?php foreach (array('Undang supplier &amp; kumpulkan penawaran', 'Tutup penawaran', 'Perbandingan &amp; pilih supplier', 'Approval pemilihan', 'Create PO') as $i => $label): ?>
        <span class="rfq-step <?= $i < $cur ? 'done' : ($i === $cur ? 'cur' : '') ?>"><span><?= $i < $cur ? '<i class="fa fa-check"></i>' : $i + 1 ?></span> <?= $label ?></span><?= $i < 4 ? '<i class="fa fa-angle-right text-muted"></i>' : '' ?>
    <?php endforeach ?>
</div>
<div class="rfq-grid">
    <div><small>PR</small><b><?= html_escape(implode(', ', array_unique(array_column($rfq['items'], 'no_pr')))) ?></b></div>
    <div><small>Departemen · jenis</small><b><?= html_escape(($dept ? $dept . ' · ' : '') . Rfq_model::JENIS[$rfq['jenis_pr']]) ?></b></div>
    <div><small>Tanggal RFQ</small><b><?= rfq_tgl($rfq['tanggal']) ?></b></div>
    <div><small>Keterangan</small><b><?= html_escape($rfq['keterangan'] ?: '-') ?></b></div>
</div>
