<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
$pickable = in_array($rfq['status'], array('perbandingan', 'ditolak'), true);
$picks = Rfq_model::picks($rfq, 'id_menang') ?: Rfq_model::picks($rfq, 'id_usul');
$tolak = '';
$setuju = null;
foreach ($logs as $l) {
    if ($l['aksi'] === 'tolak') $tolak = $l['alasan'];
    if (in_array($l['aksi'], array('setuju', 'ubah'), true)) $setuju = $l;
}
$masuk = count(array_filter($rfq['suppliers'], function ($s) { return $s['status'] === 'dicatat'; }));
$tidak = array_column(array_filter($rfq['suppliers'], function ($s) { return $s['status'] === 'tidak'; }), 'nama');
$disetujui = in_array($rfq['status'], array('disetujui', 'po'), true);
?>
<?php $this->load->view('metode_pembelian/rfq/_assets') ?>
<div class="box box-primary">
    <div class="box-header"><h3 class="box-title"><?= html_escape($rfq['no_rfq']) ?> <?= rfq_badge($rfq['status']) ?></h3><a class="btn btn-default btn-sm pull-right" href="<?= site_url('metode_pembelian/rfq_banding') ?>"><i class="fa fa-arrow-left"></i> Kembali ke daftar perbandingan</a></div>
    <div class="box-body">
        <?php $this->load->view('metode_pembelian/rfq/_info', array('rfq' => $rfq)) ?>
        <div class="rfq-note"><i class="fa fa-balance-scale"></i> Menu <b>Perbandingan Penawaran</b>: <?= $masuk ?> penawaran dari <?= count($rfq['suppliers']) ?> supplier. Penawaran dicatat di menu <b>RFQ</b>.
            <?php if ($pickable && $can_reopen): ?> <a href="#" data-post="<?= site_url('metode_pembelian/rfq_penawaran/reopen/' . $rfq['id']) ?>" data-confirm="Buka kembali penawaran? Pemilihan yang sudah diisi direset.">Buka kembali penawaran</a><?php endif ?></div>
        <div class="rfq-sec"><div class="rfq-h"><span class="rfq-n">1</span><b>Tabel perbandingan</b><small><?= $masuk ?> penawaran<?= $tidak ? ' · tidak menawar: ' . html_escape(implode(', ', $tidak)) : '' ?></small></div><?php $this->load->view('metode_pembelian/rfq/_compare', array('rfq' => $rfq, 'route' => 'metode_pembelian/rfq_banding')) ?></div>
        <div class="rfq-sec">
            <div class="rfq-h"><span class="rfq-n">2</span><b>Pemilihan supplier per item</b><small>tiap item boleh dimenangkan supplier yang berbeda (cross supplier); 1 supplier pemenang = 1 PO</small></div>
            <?php if ($rfq['status'] === 'ditolak'): ?><div class="rfq-warn"><b>Pemilihan ditolak:</b> <?= html_escape($tolak) ?>. Perbaiki pemilihan lalu ajukan lagi.</div><?php endif ?>
            <?php if ($pickable && $can_manage): ?>
                <form data-ajax method="post" action="<?= site_url('metode_pembelian/rfq_banding/submit/' . $rfq['id']) ?>">
                    <?php $this->load->view('metode_pembelian/rfq/_pick', array('rfq' => $rfq, 'picks' => $picks)) ?>
                    <div class="row">
                        <div class="col-sm-6 form-group"><label>Alasan pemilihan <b class="text-red">*</b></label><textarea class="form-control" name="alasan" rows="2" required><?= html_escape($rfq['alasan_pilih']) ?></textarea></div>
                        <div class="col-sm-6 form-group"><label>PIC RFQ dan tabel perbandingan <b class="text-red">*</b></label><input class="form-control input-sm" name="pic" maxlength="255" required value="<?= html_escape($rfq['pic_rfq']) ?>"></div>
                    </div>
                    <button type="submit" class="btn btn-warning btn-sm"><i class="fa fa-paper-plane"></i> Ajukan Approval Pemilihan</button>
                </form>
            <?php elseif ($picks): ?>
                <div class="rfq-note"><b>Pemenang per item:</b><?php $this->load->view('metode_pembelian/rfq/_winners', array('rfq' => $rfq, 'picks' => $picks)) ?>
                    <br><b>Alasan:</b> <?= html_escape($rfq['alasan_pilih']) ?><br><b>PIC RFQ dan tabel perbandingan:</b> <?= html_escape($rfq['pic_rfq']) ?>
                    <?php if ($disetujui && $setuju): ?><br><b>Disetujui:</b> <?= rfq_tgl($setuju['created_at']) ?> oleh <?= html_escape($setuju['nama']) ?><?= $setuju['aksi'] === 'ubah' ? ' · <b>pemenang diubah approver</b> (alasan: ' . html_escape($setuju['alasan']) . ')' : '' ?><?php endif ?></div>
                <?php if ($disetujui): ?>
                    <?php foreach (Rfq_model::winners($rfq, $picks) as $sid => $g): ?>
                        <?php if ($g['supplier']['po_no']): ?>
                            <p>PO <b><?= html_escape($g['supplier']['nama']) ?></b>: <b><?= rfq_po($g['supplier']) ?></b><?= rfq_po_status($g['supplier']) ? ' (' . rfq_po_status($g['supplier']) . ')' : '' ?></p>
                        <?php elseif (has_permission('Purchase_Order.Add')): ?>
                            <a class="btn btn-success btn-sm" style="margin:0 6px 6px 0" href="<?= site_url('purchase_order/proses') . '?' . http_build_query(array('param' => implode(';', array_unique(array_column($g['items'], 'so_number'))), 'rfq' => $rfq['id'], 'sup' => $sid)) ?>"><i class="fa fa-plus"></i> Create PO · <?= html_escape($g['supplier']['nama']) ?> (<?= count($g['items']) ?> item)</a>
                        <?php endif ?>
                    <?php endforeach ?>
                <?php endif ?>
                <?php if ($rfq['status'] === 'approval'): ?><p class="text-muted">Menunggu <b>Approval Pemilihan</b>.</p><?php endif ?>
            <?php endif ?>
        </div>
        <?php $this->load->view('metode_pembelian/rfq/_logs', array('logs' => $logs)) ?>
    </div>
</div>
