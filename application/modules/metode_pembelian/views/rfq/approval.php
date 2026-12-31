<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
$usul = Rfq_model::picks($rfq, 'id_usul');
$grup = Rfq_model::winners($rfq, $usul);
$usulan = rfq_pemenang($grup, ', ');
$masuk = count(array_filter($rfq['suppliers'], function ($s) { return $s['status'] === 'dicatat'; }));
$putusan = null;
if ($rfq['status'] !== 'approval') foreach ($logs as $l) if (in_array($l['aksi'], array('setuju', 'ubah', 'tolak'), true)) $putusan = $l;
$url = site_url('metode_pembelian/rfq_approval/decide/' . $rfq['id']);
?>
<?php $this->load->view('metode_pembelian/rfq/_assets') ?>
<div class="box box-primary">
    <div class="box-header"><h3 class="box-title"><?= html_escape($rfq['no_rfq']) ?> <?= rfq_badge($rfq['status']) ?></h3><a class="btn btn-default btn-sm pull-right" href="<?= site_url('metode_pembelian/rfq_approval') ?>"><i class="fa fa-arrow-left"></i> Kembali</a></div>
    <div class="box-body">
        <?php $this->load->view('metode_pembelian/rfq/_info', array('rfq' => $rfq)) ?>
        <?php $this->load->view('metode_pembelian/rfq/_compare', array('rfq' => $rfq, 'route' => 'metode_pembelian/rfq_approval')) ?>
        <div class="rfq-note"><b>Diusulkan (pemenang per item):</b><?php $this->load->view('metode_pembelian/rfq/_winners', array('rfq' => $rfq, 'picks' => $usul)) ?>
            <br><b>Alasan pemilihan:</b> <?= html_escape($rfq['alasan_pilih']) ?><br><b>PIC RFQ dan tabel perbandingan:</b> <?= html_escape($rfq['pic_rfq']) ?>
            <?php if ($putusan && $putusan['aksi'] === 'setuju'): ?><br><b>Disetujui:</b> <?= rfq_tgl($putusan['created_at']) ?> oleh <?= html_escape($putusan['nama']) ?><?php endif ?></div>
        <?php if ($putusan && $putusan['aksi'] === 'ubah'): ?>
            <div class="rfq-note"><b>Pemenang akhir, dipilih approver (berbeda dari usulan Purchasing):</b><?php $this->load->view('metode_pembelian/rfq/_winners', array('rfq' => $rfq, 'picks' => Rfq_model::picks($rfq, 'id_menang'))) ?>
                <br><b>Alasan approver:</b> <?= html_escape($putusan['alasan']) ?><br><b>Disetujui:</b> <?= rfq_tgl($putusan['created_at']) ?> oleh <?= html_escape($putusan['nama']) ?></div>
        <?php elseif ($putusan && $putusan['aksi'] === 'tolak'): ?>
            <div class="rfq-warn"><b>Ditolak</b> <?= rfq_tgl($putusan['created_at']) ?> oleh <?= html_escape($putusan['nama']) ?>: <?= html_escape($putusan['alasan']) ?></div>
        <?php endif ?>
        <?php if ($can_decide && $self): ?>
            <div class="rfq-warn">Anda yang mengajukan pemilihan ini, jadi tidak bisa memutuskannya. Minta approver lain.</div>
        <?php elseif ($can_decide): ?>
            <button type="button" class="btn btn-success btn-sm" data-post="<?= $url ?>" data-body="aksi=setuju" data-confirm="Pemilihan <?= $usulan ?> untuk <?= html_escape($rfq['no_rfq']) ?> akan disetujui."><i class="fa fa-check"></i> Approve</button>
            <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#rfqUbah" <?= $masuk > 1 ? '' : 'disabled title="Hanya 1 penawaran"' ?>><i class="fa fa-exchange"></i> Pilih supplier lain</button>
            <button type="button" class="btn btn-danger btn-sm" data-toggle="modal" data-target="#rfqTolak"><i class="fa fa-times"></i> Reject</button>
        <?php endif ?>
        <div style="margin-top:12px"><?php $this->load->view('metode_pembelian/rfq/_logs', array('logs' => $logs)) ?></div>
    </div>
</div>

<?php if ($can_decide && !$self): ?>
<div class="modal fade rfq-pop" id="rfqUbah" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg"><form class="modal-content" data-ajax data-confirm="Setujui dengan pemenang yang Anda pilih?" method="post" action="<?= $url ?>">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Pilih supplier lain · <?= html_escape($rfq['no_rfq']) ?></h4></div>
    <div class="modal-body">
        <input type="hidden" name="aksi" value="ubah">
        <p>Usulan Purchasing: <?= $usulan ?> (<?= rfq_nf(array_sum(array_map(function ($g) { return $g['total']['total']; }, $grup))) ?>). Ubah pemenang per item dari tabel di bawah; usulan Purchasing tetap tercatat.</p>
        <?php $this->load->view('metode_pembelian/rfq/_pick', array('rfq' => $rfq, 'picks' => $usul)) ?>
        <label for="rfqUbahAlasan">Alasan memilih supplier lain <b class="text-red">*</b></label><textarea class="form-control" id="rfqUbahAlasan" name="alasan" rows="2" required></textarea>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Batal</button><button type="submit" class="btn btn-warning"><i class="fa fa-check"></i> Setujui pemenang ini</button></div>
</form></div></div>
<div class="modal fade rfq-pop" id="rfqTolak" tabindex="-1" role="dialog"><div class="modal-dialog"><form class="modal-content" data-ajax method="post" action="<?= $url ?>">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Reject pemilihan · <?= html_escape($rfq['no_rfq']) ?></h4></div>
    <div class="modal-body">
        <input type="hidden" name="aksi" value="tolak">
        <label for="rfqTolakAlasan">Alasan penolakan <b class="text-red">*</b></label><textarea class="form-control" id="rfqTolakAlasan" name="alasan" rows="2" required></textarea>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger"><i class="fa fa-times"></i> Reject</button></div>
</form></div></div>
<?php endif ?>
