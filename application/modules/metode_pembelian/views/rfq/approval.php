<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
$usul = Rfq_model::picks($rfq, 'id_usul');
$url = site_url('metode_pembelian/rfq_approval/decide/' . $rfq['id']);
?>
<?php $this->load->view('metode_pembelian/rfq/_assets') ?>
<div class="box box-primary">
    <div class="box-header"><h3 class="box-title"><?= html_escape($rfq['no_rfq']) ?> <?= rfq_badge($rfq['status']) ?></h3><a class="btn btn-default btn-sm pull-right" href="<?= site_url('metode_pembelian/rfq_approval') ?>"><i class="fa fa-arrow-left"></i> Kembali</a></div>
    <div class="box-body">
        <?php $this->load->view('metode_pembelian/rfq/_info', array('rfq' => $rfq)) ?>
        <?php $this->load->view('metode_pembelian/rfq/_compare', array('rfq' => $rfq, 'route' => 'metode_pembelian/rfq_approval')) ?>
        <div class="rfq-note"><b>Diusulkan (pemenang per item):</b><?php $this->load->view('metode_pembelian/rfq/_winners', array('rfq' => $rfq, 'picks' => $usul)) ?>
            <br><b>Alasan pemilihan:</b> <?= html_escape($rfq['alasan_pilih']) ?><br><b>PIC RFQ dan tabel perbandingan:</b> <?= html_escape($rfq['pic_rfq']) ?></div>
        <?php if ($can_decide && $self): ?>
            <div class="rfq-warn">Anda yang mengajukan pemilihan ini, jadi tidak bisa memutuskannya. Minta approver lain.</div>
        <?php elseif ($can_decide): ?>
            <button type="button" class="btn btn-success btn-sm" data-post="<?= $url ?>" data-body="aksi=setuju" data-confirm="Setujui usulan pemenang ini?"><i class="fa fa-check"></i> Approve</button>
            <button type="button" class="btn btn-default btn-sm" data-toggle="collapse" data-target="#rfqUbah"><i class="fa fa-exchange"></i> Pilih supplier lain</button>
            <button type="button" class="btn btn-danger btn-sm" data-toggle="collapse" data-target="#rfqTolak"><i class="fa fa-times"></i> Reject</button>
            <form class="collapse" id="rfqUbah" data-ajax data-confirm="Setujui dengan pemenang yang Anda pilih?" method="post" action="<?= $url ?>" style="margin-top:10px">
                <input type="hidden" name="aksi" value="ubah">
                <?php $this->load->view('metode_pembelian/rfq/_pick', array('rfq' => $rfq, 'picks' => $usul)) ?>
                <label>Alasan memilih supplier lain <b class="text-red">*</b></label><textarea class="form-control" name="alasan" rows="2" required></textarea>
                <button type="submit" class="btn btn-success btn-sm" style="margin-top:8px"><i class="fa fa-check"></i> Simpan pemenang &amp; setujui</button>
            </form>
            <form class="collapse" id="rfqTolak" data-ajax data-confirm="Tolak pemilihan ini?" method="post" action="<?= $url ?>" style="margin-top:10px">
                <input type="hidden" name="aksi" value="tolak">
                <label>Alasan penolakan <b class="text-red">*</b></label><textarea class="form-control" name="alasan" rows="2" required></textarea>
                <button type="submit" class="btn btn-danger btn-sm" style="margin-top:8px"><i class="fa fa-times"></i> Reject</button>
            </form>
        <?php endif ?>
        <div style="margin-top:12px"><?php $this->load->view('metode_pembelian/rfq/_logs', array('logs' => $logs)) ?></div>
    </div>
</div>
