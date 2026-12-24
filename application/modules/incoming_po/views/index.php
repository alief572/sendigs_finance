<?php defined('BASEPATH') or exit('No direct script access allowed');
$rp = function ($n) { return number_format((float)$n, fmod((float)$n, 1) ? 2 : 0); };
?>
<div class="box">
    <div class="box-header"><span class="text-muted">Penerimaan barang / jasa untuk PO alur baru. 1 nomor Incoming, jurnal per PO.</span>
        <?php if ($can_add): ?><a class="btn btn-success btn-sm pull-right" href="<?= site_url('incoming_po/add') ?>"><i class="fa fa-plus"></i> Incoming baru</a><?php endif ?></div>
    <div class="box-body table-responsive">
        <table class="table table-bordered table-striped">
            <thead class="bg-blue"><tr><th>No Incoming</th><th>Tanggal</th><th>Supplier</th><th>PO · penerimaan</th><th class="text-right">Nilai diterima</th><th>PIC</th><th>Status tagihan</th><th class="text-center">Dokumen</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $dp100 = array_sum(array_column($r['po'], 'potong_dp')) >= array_sum(array_column($r['po'], 'nilai')); ?>
                <tr><td><b><?= html_escape($r['no_incoming']) ?></b></td><td><?= date('d-M-Y', strtotime($r['tanggal'])) ?></td><td><?= html_escape($r['supplier']) ?></td>
                    <td><?php foreach ($r['po'] as $p): ?><?= html_escape($p['no_surat']) ?> <small class="text-muted"><?= $p['mode'] === 'penuh' ? 'Penuh' : 'Partial ke-' . (int)$p['ke'] ?></small><br><?php endforeach ?></td>
                    <td class="text-right"><?php foreach ($r['po'] as $p): ?><?= $rp($p['nilai']) ?><br><?php endforeach ?></td><td><?= html_escape($r['pic']) ?></td>
                    <td><?php if ($dp100): ?><span class="label label-default">Tidak perlu (DP 100%)</span><?php elseif ($r['ditagih']): ?><span class="label label-success">Sudah ditagih</span><?php else: ?><span class="label label-warning">Belum ditagih</span><?php endif ?></td>
                    <td class="text-center"><?php if ($r['dokumen_path']): ?><a href="<?= site_url('incoming_po/file/' . $r['id']) ?>" target="_blank"><i class="fa fa-paperclip"></i></a><?php else: ?>-<?php endif ?></td></tr>
            <?php endforeach ?>
            <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted">Belum ada Incoming.</td></tr><?php endif ?>
            </tbody>
        </table>
    </div>
</div>
