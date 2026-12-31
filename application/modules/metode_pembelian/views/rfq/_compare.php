<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
/* Tabel perbandingan. $rfq, $route (untuk unduh file). */
$quotes = array_filter($rfq['suppliers'], function ($s) { return $s['status'] === 'dicatat'; });
$min = $quotes ? min(array_map(function ($s) { return $s['total']['total']; }, $quotes)) : 0;
$menang = Rfq_model::picks($rfq, 'id_menang') ?: Rfq_model::picks($rfq, 'id_usul');
$cell = function ($s, $html, $class = '', $item = null) use ($menang) {
    return '<td class="' . $class . ($item && isset($menang[$item]) && (int)$menang[$item] === (int)$s['id'] ? ' win' : '') . '">' . $html . '</td>';
};
$row = function ($label, $fn, $class = '', $tr = '') use ($quotes, $cell) {
    echo '<tr class="' . $tr . '"><td>' . $label . '</td>';
    foreach ($quotes as $s) echo $cell($s, $fn($s), $class);
    echo '</tr>';
};
?>
<div class="table-responsive"><table class="table table-bordered rfq-tbl">
    <thead><tr><th class="text-center" style="min-width:200px">Item / kriteria</th>
    <?php foreach ($quotes as $id => $s): $n = count(array_keys($menang, $id)); ?>
        <th class="text-center"><?= html_escape($s['nama']) ?><?= $s['is_ecom'] ? ' <span class="label label-warning">E-commerce</span>' : '<br>' . rfq_nilai($s) ?>
            <?php if ($n): ?><br><span class="label label-success">Dipilih <?= $n === count($rfq['items']) ? 'semua item' : $n . ' item' ?></span><?php endif ?>
            <?php if ($s['total']['total'] == $min): ?> <span class="label label-info">Termurah</span><?php endif ?></th>
    <?php endforeach ?>
    </tr></thead>
    <tbody>
    <?php foreach ($rfq['items'] as $it): ?>
        <tr><td><b><?= html_escape($it['nm_item']) ?></b><span class="t-sub"><?= html_escape(rfq_nf($it['qty']) . ' ' . $it['unit']) ?> · harga PR <?= rfq_nf($it['harga_pr']) ?></span>
            <?php if ($it['spec_diminta']): ?><small><b>Spesifikasi diminta:</b> <?= html_escape($it['spec_diminta']) ?></small><?php endif ?></td>
        <?php foreach ($quotes as $s): $h = $s['harga'][$it['id']];
            echo $cell($s, rfq_nf($h['harga']) . ' <small class="text-muted">/ ' . html_escape($it['unit']) . '</small><br><b>' . rfq_nf($h['harga'] * $it['qty']) . '</b>'
                . ($h['spec_ditawarkan'] ? '<small class="rfq-spec">' . html_escape($h['spec_ditawarkan']) . '</small>' : ''), 'text-right', $it['id']);
        endforeach ?></tr>
    <?php endforeach ?>
    <?php
    $row('Subtotal', function ($s) { return rfq_nf($s['total']['sub']); }, 'text-right');
    if (array_filter(array_column($quotes, 'ongkir'), 'floatval')) $row('Ongkos kirim', function ($s) { return (float)$s['ongkir'] ? rfq_nf($s['ongkir']) : '-'; }, 'text-right');
    $row('PPN 11% <small class="text-muted">(ikut status PKP)</small>', function ($s) { return $s['pkp'] !== null && !(int)$s['pkp'] ? '0 <small>(non-PKP)</small>' : rfq_nf($s['total']['ppn']); }, 'text-right');
    $row('<b>Total</b>', function ($s) { return '<b>' . rfq_nf($s['total']['total']) . '</b>'; }, 'text-right', 'tot');
    $row('TOP ditawarkan', function ($s) {
        $dp = in_array('DP', array_column($s['top'], 'grp'), true);
        return html_escape(Rfq_rules::top_text($s['top'])) . ($dp ? ' <span class="label label-warning">minta DP</span>' : '');
    });
    $row('Lead time', function ($s) { return html_escape($s['lead_time'] ?: '-'); });
    $row('Penawaran berlaku s.d.', function ($s) {
        if ($s['is_ecom']) return '<span class="text-muted">Harga tayang per ' . rfq_tgl($s['tgl_cek']) . ', bisa berubah</span>';
        if (!$s['berlaku_sd']) return '-';
        return rfq_tgl($s['berlaku_sd']) . ($s['berlaku_sd'] < date('Y-m-d') ? ' <span class="label label-danger">lewat masa berlaku</span>' : '');
    });
    $row('Catatan', function ($s) { return html_escape($s['catatan'] ?: '-'); });
    $row('File penawaran / bukti harga', function ($s) use ($rfq, $route) {
        $out = $s['is_ecom'] && preg_match('#^https?://#i', (string)$s['link']) ? '<a href="' . html_escape($s['link']) . '" target="_blank" rel="noopener noreferrer"><i class="fa fa-link"></i> Link produk</a><br>' : '';
        return $out . ($s['file_path'] ? '<a href="' . site_url($route . '/file/' . $rfq['id'] . '/' . $s['id']) . '" target="_blank"><i class="fa ' . (preg_match('/\.pdf$/i', $s['file_nama']) ? 'fa-file-pdf-o text-red' : 'fa-file-image-o') . '"></i> ' . html_escape($s['file_nama']) . '</a>' : '-');
    });
    ?>
    </tbody>
</table></div>
<?php $lain = array_filter($rfq['suppliers'], function ($s) { return $s['status'] !== 'dicatat'; }); if ($lain): ?>
    <p class="text-muted" style="font-size:12px">Tidak menawar: <?= html_escape(implode(', ', array_map(function ($s) { return $s['nama'] . ' (' . $s['alasan_tidak'] . ')'; }, $lain))) ?></p>
<?php endif ?>
