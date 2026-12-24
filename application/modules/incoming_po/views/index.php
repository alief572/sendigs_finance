<?php defined('BASEPATH') or exit('No direct script access allowed');
$rp = function ($n) { return number_format((float)$n, fmod((float)$n, 1) ? 2 : 0); };
?>
<ol class="breadcrumb">
    <li>1. Pilih supplier &amp; PO</li><li>2. Isi yang diterima</li><li>3. Cek ringkasan &amp; simpan</li><li>4. Tagihan supplier dicatat di Receive Invoice PO &rarr; Invoice Umum</li>
</ol>
<div class="box">
    <div class="box-header"><span class="text-muted">Penerimaan barang / jasa untuk PO alur baru. 1 nomor Incoming, jurnal per PO.</span>
        <?php if ($can_add): ?><a class="btn btn-success btn-sm pull-right" href="<?= site_url('incoming_po/add') ?>"><i class="fa fa-plus"></i> Incoming baru</a><?php endif ?></div>
    <div class="box-body table-responsive">
        <table class="table table-bordered table-striped">
            <thead class="bg-blue"><tr><th>No Incoming</th><th>Tanggal</th><th>Supplier</th><th>PO · penerimaan</th><th>Diterima</th><th class="text-right">Nilai diterima</th><th>PIC</th><th>Status tagihan</th><th class="text-center">Dokumen</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $dp100 = array_sum(array_column($r['po'], 'potong_dp')) >= array_sum(array_column($r['po'], 'nilai')); ?>
                <tr><td><b><?= html_escape($r['no_incoming']) ?></b></td><td><?= date('d-M-Y', strtotime($r['tanggal'])) ?></td><td><?= html_escape($r['supplier']) ?></td>
                    <td><?php foreach ($r['po'] as $p): ?><?= html_escape($p['no_surat']) ?> <small class="text-muted"><?= ($p['mode'] === 'penuh' ? 'Penuh' : 'Partial') . ' ke-' . (int)$p['ke'] ?></small><br><?php endforeach ?></td>
                    <td><?php foreach (isset($items[$r['id']]) ? $items[$r['id']] : array() as $it): ?><?= html_escape($it['namamaterial']) ?>: <b><?= $it['qty_po'] > 0 ? round($it['qty'] / $it['qty_po'] * 100, 2) : 0 ?>%</b><br><?php endforeach ?></td>
                    <td class="text-right"><?php foreach ($r['po'] as $p): ?><?= $rp($p['nilai']) ?><br><?php endforeach ?></td><td><?= html_escape($r['pic']) ?></td>
                    <td><?php if ($dp100): ?><span class="label label-default">Tidak perlu (DP 100%)</span><?php elseif ($r['ditagih']): ?><span class="label label-success">Sudah ditagih</span><?php else: ?><span class="label label-warning">Belum ditagih</span><?php endif ?></td>
                    <td class="text-center"><?php if ($r['dokumen_path']): ?><a href="<?= site_url('incoming_po/file/' . $r['id']) ?>" target="_blank"><i class="fa fa-paperclip"></i></a><?php else: ?>-<?php endif ?></td>
                    <td class="text-center"><button type="button" class="btn btn-default btn-xs" data-jurnal="<?= (int)$r['id'] ?>"><i class="fa fa-book"></i> Jurnal</button></td></tr>
            <?php endforeach ?>
            <?php if (!$rows): ?><tr><td colspan="10" class="text-center text-muted">Belum ada Incoming.</td></tr><?php endif ?>
            </tbody>
        </table>
    </div>
</div>

<?php foreach ($rows as $r): ?>
<div class="modal fade inc-jurnal" id="incJurnal<?= (int)$r['id'] ?>" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg"><div class="modal-content">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Jurnal <?= html_escape($r['no_incoming']) ?></h4></div>
    <div class="modal-body table-responsive"><table class="table table-bordered table-condensed">
        <thead><tr><th>Transaksi</th><th>COA</th><th>Nama akun</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr></thead>
        <tbody><?php foreach (isset($jurnal[$r['id']]) ? $jurnal[$r['id']] : array() as $j): ?>
            <tr><td><?= html_escape(str_replace('#', ' · ', $j['no_transaksi'])) ?></td><td><?= html_escape($j['coa']) ?></td><td><?= html_escape($j['nm_coa']) ?></td><td class="text-right"><?= $rp($j['debit']) ?></td><td class="text-right"><?= $rp($j['kredit']) ?></td></tr>
        <?php endforeach ?></tbody>
    </table></div>
</div></div></div>
<?php endforeach ?>
<script>
$(function() {
    $('.inc-jurnal').appendTo('body');
    $(document).off('.incJurnal').on('click.incJurnal', '[data-jurnal]', function() {
        $('#incJurnal' + $(this).data('jurnal')).modal('show');
    });
});
</script>
