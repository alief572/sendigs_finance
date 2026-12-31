<?php defined('BASEPATH') or exit('No direct script access allowed');
$rp = function ($n) { return number_format((float)$n, fmod((float)$n, 1) ? 2 : 0); };
// Barang: qty + satuan. Jasa: persen, qty di dalam kurung.
$terima = function ($it) {
    $qty = (float)$it['qty'] . ' ' . $it['satuan'];
    if ($it['is_stok'] || $it['jenis_item'] === 'Barang') return '<b>' . html_escape(trim($qty)) . '</b>';
    return '<b>' . ($it['qty_po'] > 0 ? round($it['qty'] / $it['qty_po'] * 100, 2) : 0) . '%</b>' . ($it['qty_po'] > 1 ? ' <small class="text-muted">(' . html_escape(trim($qty)) . ')</small>' : '');
};
?>
<link rel="stylesheet" href="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.css') ?>">
<?php $this->load->view('purchase_order/_ri_css') ?>
<div class="ri-langkah"><span><b>1</b>Pilih supplier &amp; PO</span><span><b>2</b>Isi yang diterima (barang: qty, jasa: % atau Rp)</span><span><b>3</b>Cek ringkasan &amp; simpan</span><span><b>4</b>Tagihan supplier dicatat di Receive Invoice PO &rarr; Invoice Umum</span></div>
<div class="box">
    <div class="box-header"><h3 class="box-title">Daftar Incoming</h3>
        <?php if ($can_add): ?><a class="btn btn-success btn-sm pull-right" href="<?= site_url('incoming_po/add') ?>"><i class="fa fa-plus"></i> Incoming baru</a><?php endif ?></div>
    <div class="box-body table-responsive">
        <table class="table table-bordered table-striped" id="incT">
            <thead><tr><th class="text-center">#</th><th>No Incoming</th><th>Tanggal</th><th>Supplier</th><th>PO</th><th>Item diterima</th><th class="text-right">Nilai diterima</th><th>Penerimaan</th><th>Tagihan</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
            <?php $n = 0; foreach ($rows as $r): $dp100 = array_sum(array_column($r['po'], 'potong_dp')) >= array_sum(array_column($r['po'], 'nilai')); ?>
                <tr><td class="text-center"><?= ++$n ?></td><td><b><?= html_escape($r['no_incoming']) ?></b><span class="ri-sub">PIC <?= html_escape($r['pic']) ?></span><?php if (count($r['po']) > 1): ?><span class="ri-sub"><?= count($r['po']) ?> PO dalam 1 Incoming</span><?php endif ?></td>
                    <td data-order="<?= html_escape($r['tanggal']) ?>"><?= date('d-M-Y', strtotime($r['tanggal'])) ?></td><td><?= html_escape($r['supplier']) ?></td>
                    <td><?php foreach ($r['po'] as $p): ?><div><b><?= html_escape($p['no_surat']) ?></b></div><?php endforeach ?></td>
                    <td><?php foreach (isset($items[$r['id']]) ? $items[$r['id']] : array() as $it): ?><div><?= html_escape($it['namamaterial']) ?> · <?= $terima($it) ?></div><?php endforeach ?></td>
                    <td class="text-right"><?php foreach ($r['po'] as $p): ?><div><?= $rp($p['nilai']) ?></div><?php endforeach ?></td>
                    <td><?php foreach ($r['po'] as $p): ?><div><span class="ri-tag <?= $p['mode'] === 'penuh' ? 'ok' : 'tunggu' ?>"><?= ucfirst($p['mode']) ?></span> ke-<?= (int)$p['ke'] ?></div><?php endforeach ?></td>
                    <td><?php if ($dp100): ?><span class="ri-tag">Tertutup DP 100%</span><span class="ri-sub">tidak perlu invoice</span><?php elseif ($r['ditagih']): ?><span class="ri-tag ok">Sudah ditagih</span><span class="ri-sub"><?= html_escape($r['ditagih']) ?></span><?php else: ?><span class="ri-tag tunggu">Belum ditagih</span><?php endif ?></td>
                    <td class="text-center text-nowrap"><button type="button" class="btn btn-default btn-xs" data-jurnal="<?= (int)$r['id'] ?>"><i class="fa fa-book"></i> Jurnal</button>
                        <?php if ($r['dokumen_path']): ?><a class="btn btn-default btn-xs" href="<?= site_url('incoming_po/file/' . $r['id']) ?>" target="_blank" title="Dokumen penerimaan"><i class="fa fa-paperclip"></i></a><?php endif ?></td></tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
</div>

<?php foreach ($rows as $r): ?>
<div class="modal fade inc-jurnal" id="incJurnal<?= (int)$r['id'] ?>" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg"><div class="modal-content">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Jurnal <?= html_escape($r['no_incoming']) ?></h4></div>
    <div class="modal-body">
        <?php $per_po = array(); foreach (isset($jurnal[$r['id']]) ? $jurnal[$r['id']] : array() as $j) $per_po[$j['no_transaksi']][] = $j; ?>
        <?php foreach ($r['po'] as $p): $baris = isset($per_po[$r['no_incoming'] . '#' . $p['no_po']]) ? $per_po[$r['no_incoming'] . '#' . $p['no_po']] : array(); ?>
            <b><?= html_escape($p['no_surat']) ?></b>
            <div class="table-responsive"><table class="table table-bordered table-condensed">
                <thead><tr><th>Tanggal</th><th>COA</th><th>Nama akun</th><th>Deskripsi</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr></thead>
                <tbody><?php foreach ($baris as $j): ?>
                    <tr><td class="text-nowrap"><?= date('d-M-Y', strtotime($j['tgl_jurnal'])) ?></td><td><?= html_escape($j['coa']) ?></td><td><?= html_escape($j['nm_coa']) ?></td><td><?= html_escape($j['keterangan']) ?></td><td class="text-right"><?= $rp($j['debit']) ?></td><td class="text-right"><?= $rp($j['kredit']) ?></td></tr>
                <?php endforeach ?></tbody>
                <tfoot><tr><th colspan="4" class="text-right">Total</th><th class="text-right"><?= $rp(array_sum(array_column($baris, 'debit'))) ?></th><th class="text-right"><?= $rp(array_sum(array_column($baris, 'kredit'))) ?></th></tr></tfoot>
            </table></div>
        <?php endforeach ?>
    </div>
</div></div></div>
<?php endforeach ?>
<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>
<script>
$(function() {
    $('#incT').DataTable({order: [], pageLength: 25, autoWidth: false, language: {emptyTable: 'Belum ada Incoming.'}});
    $('.inc-jurnal').appendTo('body');
    $(document).off('.incJurnal').on('click.incJurnal', '[data-jurnal]', function() {
        $('#incJurnal' + $(this).data('jurnal')).modal('show');
    });
});
</script>
