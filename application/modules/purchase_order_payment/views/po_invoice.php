<?php defined('BASEPATH') or exit('No direct script access allowed');
$rp = function ($n) { return number_format((float)$n, fmod((float)$n, 1) ? 2 : 0); };
$tgl = function ($d) { return $d ? date('d-M-Y', strtotime($d)) : '-'; };
?>
<div class="box">
    <div class="box-body">
        <ul class="nav nav-tabs">
            <li class="active"><a href="#riBelum" data-toggle="tab">Invoice DP · Belum ditagih <span class="badge"><?= count($belum) ?></span></a></li>
            <li><a href="#riSudah" data-toggle="tab">Invoice DP · Sudah ditagih <span class="badge"><?= count($sudah) ?></span></a></li>
            <li><a href="#riUmum" data-toggle="tab">Invoice Umum · Belum ditagih <span class="badge"><?= count($umum_belum) ?></span></a></li>
            <li><a href="#riUmumSudah" data-toggle="tab">Invoice Umum · Sudah ditagih <span class="badge"><?= count($umum_sudah) ?></span></a></li>
        </ul>
        <div class="tab-content" style="padding-top:10px">
            <div class="tab-pane active table-responsive" id="riBelum">
                <p class="text-muted">Termin DP dari PO yang sudah Approved. Ditagih penuh sesuai % termin. Incoming baru bisa dibuat setelah semua termin DP di-Receive Invoice.</p>
                <table class="table table-bordered table-striped">
                    <thead class="bg-blue"><tr><th>No PO</th><th>Supplier</th><th>Termin</th><th class="text-right">Nilai PO</th><th class="text-right">Nilai DP (incl. PPN)</th><th class="text-center">Aksi</th></tr></thead>
                    <tbody>
                    <?php foreach ($belum as $b): $dpp = (float)$b['subtotal'] - (float)$b['total_ppn']; $hitung = Po_journal::ri_dp($dpp, (float)$b['progress'], (float)$b['total_ppn'] > 0); ?>
                        <tr><td><b><?= html_escape($b['no_surat']) ?></b><br><small class="text-muted"><?= $tgl($b['tanggal']) ?></small></td><td><?= html_escape($b['supplier']) ?></td><td>DP <?= $rp($b['progress']) ?>%</td>
                            <td class="text-right"><?= $rp($b['subtotal']) ?></td><td class="text-right"><?= $rp($hitung['total']) ?></td>
                            <td class="text-center"><?php if ($can_manage): ?><button type="button" class="btn btn-sm btn-primary" data-terima
                                data-id="<?= (int)$b['id_top'] ?>" data-judul="<?= html_escape($b['no_surat'] . ' · DP ' . $rp($b['progress']) . '%') ?>" data-pkp="<?= (float)$b['total_ppn'] > 0 ? 1 : 0 ?>"
                                data-nilai="<?= html_escape('DPP ' . $rp($hitung['dpp']) . ' + PPN ' . $rp($hitung['ppn']) . ' = ' . $rp($hitung['total'])) ?>"
                                data-bank="<?= html_escape($b['rek_bank']) ?>" data-rek="<?= html_escape($b['rek_nomor']) ?>" data-an="<?= html_escape($b['rek_nama']) ?>"><i class="fa fa-check"></i> Terima Invoice</button><?php endif ?></td></tr>
                    <?php endforeach ?>
                    <?php if (!$belum): ?><tr><td colspan="6" class="text-center text-muted">Tidak ada termin DP yang menunggu invoice.</td></tr><?php endif ?>
                    </tbody>
                </table>
            </div>
            <div class="tab-pane table-responsive" id="riSudah">
                <table class="table table-bordered table-striped">
                    <thead class="bg-blue"><tr><th>No Receive Invoice</th><th>No PO</th><th>Supplier</th><th>No Invoice</th><th>Tanggal</th><th class="text-right">Total</th><th>Status</th><th class="text-center">File</th></tr></thead>
                    <tbody>
                    <?php foreach ($sudah as $s): ?>
                        <tr><td><b><?= html_escape($s['id']) ?></b></td><td><?= html_escape($s['no_surat']) ?></td><td><?= html_escape($s['nm_supplier']) ?></td><td><?= html_escape($s['invoice_no']) ?></td><td><?= $tgl($s['invoice_date']) ?></td>
                            <td class="text-right"><?= $rp($s['total_invoice']) ?></td><td><?= (string)$s['status_bayar'] === '2' ? '<span class="label label-success">Lunas</span>' : '<span class="label label-warning">Belum Lunas</span>' ?></td>
                            <td class="text-center"><?php if ($s['link_doc']): ?><a href="<?= site_url('purchase_order_payment/po_invoice/file/' . $s['id']) ?>" target="_blank"><i class="fa fa-paperclip"></i></a><?php else: ?>-<?php endif ?></td></tr>
                    <?php endforeach ?>
                    <?php if (!$sudah): ?><tr><td colspan="8" class="text-center text-muted">Belum ada Receive Invoice DP.</td></tr><?php endif ?>
                    </tbody>
                </table>
            </div>
            <div class="tab-pane table-responsive" id="riUmum">
                <p class="text-muted">1 baris = 1 Incoming. Terima Invoice menagih <b>semua PO</b> di dalamnya sekaligus. PO DP 100% tidak muncul (sudah habis dipotong saat Incoming).</p>
                <table class="table table-bordered table-striped">
                    <thead class="bg-blue"><tr><th>No Incoming</th><th>Tanggal</th><th>Supplier</th><th>PO</th><th class="text-right">Nilai diterima (tanpa PPN)</th><th class="text-center">Aksi</th></tr></thead>
                    <tbody>
                    <?php foreach ($umum_belum as $u): ?>
                        <tr><td><b><?= html_escape($u['no_incoming']) ?></b></td><td><?= $tgl($u['tanggal']) ?></td><td><?= html_escape($u['supplier']) ?></td><td><?= html_escape($u['po']) ?></td><td class="text-right"><?= $rp($u['nilai']) ?></td>
                            <td class="text-center"><?php if ($can_manage): ?><a class="btn btn-sm btn-primary" href="<?= site_url('purchase_order_payment/po_invoice/umum/' . $u['id']) ?>"><i class="fa fa-check"></i> Terima Invoice</a><?php endif ?></td></tr>
                    <?php endforeach ?>
                    <?php if (!$umum_belum): ?><tr><td colspan="6" class="text-center text-muted">Tidak ada Incoming yang menunggu invoice.</td></tr><?php endif ?>
                    </tbody>
                </table>
            </div>
            <div class="tab-pane table-responsive" id="riUmumSudah">
                <table class="table table-bordered table-striped">
                    <thead class="bg-blue"><tr><th>No Receive Invoice</th><th>No Incoming</th><th>PO</th><th>Supplier</th><th>No Invoice</th><th>Tanggal</th><th class="text-right">Total</th><th>Status</th><th class="text-center">File</th></tr></thead>
                    <tbody>
                    <?php foreach ($umum_sudah as $s): ?>
                        <tr><td><b><?= html_escape($s['id']) ?></b></td><td><?= html_escape($s['no_incoming']) ?></td><td><?= html_escape($s['po']) ?></td><td><?= html_escape($s['nm_supplier']) ?></td><td><?= html_escape($s['invoice_no']) ?></td><td><?= $tgl($s['invoice_date']) ?></td>
                            <td class="text-right"><?= $rp($s['total_invoice']) ?></td><td><?= (float)$s['total_invoice'] <= 0 || (string)$s['status_bayar'] === '2' ? '<span class="label label-success">Lunas</span>' : '<span class="label label-warning">Belum Lunas</span>' ?></td>
                            <td class="text-center"><?php if ($s['link_doc']): ?><a href="<?= site_url('purchase_order_payment/po_invoice/file/' . $s['id']) ?>" target="_blank"><i class="fa fa-paperclip"></i></a><?php else: ?>-<?php endif ?></td></tr>
                    <?php endforeach ?>
                    <?php if (!$umum_sudah): ?><tr><td colspan="9" class="text-center text-muted">Belum ada Receive Invoice Umum.</td></tr><?php endif ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="riModal" tabindex="-1" role="dialog"><div class="modal-dialog"><form class="modal-content" id="riForm" enctype="multipart/form-data">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Terima Invoice DP</h4></div>
    <div class="modal-body">
        <input type="hidden" name="id_top">
        <p><b id="riJudul"></b><br><span id="riNilai" class="text-muted"></span></p>
        <div class="row">
            <div class="col-sm-6 form-group"><label>Nomor invoice <span class="text-red">*</span></label><input class="form-control input-sm" name="nomor_invoice" required></div>
            <div class="col-sm-6 form-group"><label>Tanggal invoice <span class="text-red">*</span></label><input type="date" class="form-control input-sm" name="invoice_date" required value="<?= date('Y-m-d') ?>"></div>
            <div class="col-sm-6 form-group ri-pkp"><label>Nomor Faktur Pajak <span class="text-red">*</span></label><input class="form-control input-sm" name="nomor_faktur"></div>
            <div class="col-sm-6 form-group ri-pkp"><label>Tanggal Faktur Pajak <span class="text-red">*</span></label><input type="date" class="form-control input-sm" name="tanggal_faktur"></div>
            <div class="col-sm-4 form-group"><label>Bank <span class="text-red">*</span></label><input class="form-control input-sm" name="bank" required></div>
            <div class="col-sm-4 form-group"><label>No. Rekening <span class="text-red">*</span></label><input class="form-control input-sm" name="no_bank" required></div>
            <div class="col-sm-4 form-group"><label>Atas nama <span class="text-red">*</span></label><input class="form-control input-sm" name="nm_acc_bank" required></div>
            <div class="col-sm-12 form-group"><label>File invoice (pdf / jpg / png)</label><input type="file" class="form-control input-sm" name="file" accept=".pdf,.jpg,.jpeg,.png"></div>
        </div>
    </div>
    <div class="modal-footer"><button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Simpan</button></div>
</form></div></div>
<script>
$(function() {
    $('#riModal').appendTo('body');
    $(document).on('click', '[data-terima]', function() {
        var d = $(this).data(), f = $('#riForm');
        f[0].reset();
        f.find('[name=id_top]').val(d.id);
        $('#riJudul').text(d.judul); $('#riNilai').text(d.nilai);
        f.find('.ri-pkp').toggle(d.pkp == 1).find('input').prop('required', d.pkp == 1);
        f.find('[name=bank]').val(d.bank); f.find('[name=no_bank]').val(d.rek); f.find('[name=nm_acc_bank]').val(d.an);
        $('#riModal').modal('show');
    });
    $('#riForm').on('submit', function(e) {
        e.preventDefault();
        var btn = $(this).find('[type=submit]').prop('disabled', true);
        $.ajax({url: '<?= site_url('purchase_order_payment/po_invoice/save_dp') ?>', type: 'POST', data: new FormData(this), processData: false, contentType: false, dataType: 'json'})
            .done(function(r) { swal({title: 'Sukses', text: r.msg, type: 'success'}, function() { location.reload(); }); })
            .fail(function(x) { btn.prop('disabled', false); swal('Warning', (x.responseJSON && x.responseJSON.msg) || 'Proses gagal; muat ulang halaman.', 'error'); });
    });
});
</script>
