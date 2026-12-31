<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
$nama = function ($id) use ($names) { return isset($names[$id]) ? $names[$id] : '-'; };
?>
<?php $this->load->view('metode_pembelian/rfq/_assets') ?>
<div class="box"><div class="box-body">
    <p class="text-muted" style="font-size:12.5px">Approval hasil pemilihan supplier sebelum PO dibuat. Approver: <b>Management / Direktur</b>.</p>
    <div class="table-responsive"><table class="table table-bordered table-striped">
        <thead class="bg-blue"><tr><th class="text-center">#</th><th>No RFQ</th><th>PR</th><th>Pemenang</th><th class="text-right">Total</th><th class="text-center">Penawaran</th><th>Diajukan</th><th class="text-center">Aksi</th></tr></thead>
        <tbody>
        <?php $n = 0; foreach ($rows as $r): if ($r['status'] !== 'approval') continue; $g = Rfq_model::winners($r, Rfq_model::picks($r, 'id_usul')); ?>
            <tr><td class="text-center"><?= ++$n ?></td><td><b><?= html_escape($r['no_rfq']) ?></b></td><td><?= html_escape(implode(', ', array_unique(array_column($r['items'], 'no_pr')))) ?></td>
                <td><?= rfq_pemenang($g) ?></td>
                <td class="text-right"><?= rfq_nf(array_sum(array_map(function ($x) { return $x['total']['total']; }, $g))) ?></td>
                <td class="text-center"><?= count(array_filter($r['suppliers'], function ($s) { return $s['status'] === 'dicatat'; })) ?></td>
                <td><?= rfq_tgl($r['diajukan_at']) ?><span class="t-sub"><?= html_escape($nama($r['diajukan_by'])) ?></span></td>
                <td class="text-center"><a class="btn btn-sm btn-primary" href="<?= site_url('metode_pembelian/rfq_approval/view/' . $r['id']) ?>"><i class="fa fa-check-square-o"></i> Proses</a></td></tr>
        <?php endforeach ?>
        <?php if (!$n): ?><tr><td colspan="8" class="text-center text-muted">Tidak ada pemilihan yang menunggu approval.</td></tr><?php endif ?>
        </tbody>
    </table></div>
    <?php $riwayat = array_filter($rows, function ($r) { return $r['status'] !== 'approval'; }); if ($riwayat): ?>
        <b>Riwayat keputusan</b>
        <ul style="font-size:12.5px">
            <?php foreach ($riwayat as $r): $menang = Rfq_model::picks($r, 'id_menang');
                $ubah = $r['status'] !== 'ditolak' && Rfq_rules::changed(Rfq_model::picks($r, 'id_usul'), $menang); ?><li><a href="<?= site_url('metode_pembelian/rfq_approval/view/' . $r['id']) ?>"><?= html_escape($r['no_rfq']) ?></a> · <?= $r['status'] === 'ditolak' ? 'Ditolak' : 'Disetujui' ?> <?= rfq_tgl($r['diputus_at']) ?> oleh <?= html_escape($nama($r['diputus_by'])) ?><?php
                if ($r['status'] === 'ditolak' && !empty($alasan[$r['id']])) echo ': ' . html_escape($alasan[$r['id']]);
                if ($ubah) echo ' · pemenang diubah approver: ' . rfq_pemenang(Rfq_model::winners($r, $menang), ', '); ?></li><?php endforeach ?>
        </ul>
    <?php endif ?>
</div></div>
