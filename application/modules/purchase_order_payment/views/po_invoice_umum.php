<?php defined('BASEPATH') or exit('No direct script access allowed');
$rp = function ($n) { return number_format((float)$n, fmod((float)$n, 1) ? 2 : 0); };
$pkp = (bool)array_filter(array_column($rows, 'pkp'));
$po1 = $rows ? $rows[0]['po'] : array('rek_bank' => '', 'rek_nomor' => '', 'rek_nama' => '');
?>
<form class="box box-primary" id="riUmumForm" enctype="multipart/form-data">
    <div class="box-header"><h3 class="box-title">Invoice Umum · <?= html_escape($incoming['no_incoming']) ?> · <?= html_escape($supplier['nama']) ?></h3>
        <a class="btn btn-default btn-sm pull-right" href="<?= site_url('purchase_order_payment/po_invoice') ?>"><i class="fa fa-arrow-left"></i> Kembali</a></div>
    <div class="box-body">
        <input type="hidden" name="id_incoming" value="<?= (int)$incoming['id'] ?>">
        <div class="table-responsive"><table class="table table-bordered">
            <thead class="bg-blue"><tr><th>No PO</th><th class="text-right">Nilai diterima</th><th class="text-right">Sisa Uang Muka</th><th style="min-width:140px">Potong DP</th><th class="text-right">Dipotong</th><th class="text-right">PPN</th><th class="text-right">Hutang</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): if ($r['nilai'] <= 0) continue;
                $prop = Po_journal::potong_dp($r['nilai'], $r['dp_persen'], $r['sisa_dp'], 'proporsional', $r['terakhir']);
                $full = Po_journal::potong_dp($r['nilai'], $r['dp_persen'], $r['sisa_dp'], 'full', $r['terakhir']); ?>
                <tr data-baris data-nilai="<?= $r['nilai'] ?>" data-pkp="<?= $r['pkp'] ? 1 : 0 ?>" data-proporsional="<?= $prop ?>" data-full="<?= $full ?>">
                    <td><b><?= html_escape($r['po']['no_surat']) ?></b><?= $r['dp_persen'] > 0 ? '<br><small class="text-muted">DP ' . $rp($r['dp_persen']) . '%</small>' : '' ?></td>
                    <td class="text-right"><?= $rp($r['nilai']) ?></td><td class="text-right"><?= $rp($r['sisa_dp']) ?></td>
                    <td><?php if ($r['sisa_dp'] <= 0): ?><span class="text-muted">Tidak ada DP</span><?php elseif ($r['terakhir']): ?><span class="label label-info">Full (tagihan terakhir)</span><?php else: ?>
                        <select class="form-control input-sm" style="min-width:130px" name="mode[<?= html_escape($r['po']['no_po']) ?>]" data-mode><option value="proporsional">Proporsional</option><option value="full">Full (seluruh sisa DP)</option></select><?php endif ?></td>
                    <td class="text-right" data-potong></td><td class="text-right" data-ppn></td><td class="text-right" data-hutang></td>
                </tr>
            <?php endforeach ?>
            </tbody>
            <tfoot><tr><th colspan="6" class="text-right">Total tagihan</th><th class="text-right" data-total></th></tr></tfoot>
        </table></div>
        <div class="row">
            <div class="col-sm-6 form-group"><label>Nomor invoice <span class="text-red">*</span></label><input class="form-control input-sm" name="nomor_invoice" required></div>
            <div class="col-sm-6 form-group"><label>Tanggal invoice <span class="text-red">*</span></label><input type="date" class="form-control input-sm" name="invoice_date" required value="<?= date('Y-m-d') ?>"></div>
            <?php if ($pkp): ?>
                <div class="col-sm-6 form-group"><label>Nomor Faktur Pajak <span class="text-red">*</span></label><input class="form-control input-sm" name="nomor_faktur" required></div>
                <div class="col-sm-6 form-group"><label>Tanggal Faktur Pajak <span class="text-red">*</span></label><input type="date" class="form-control input-sm" name="tanggal_faktur" required></div>
            <?php else: ?><div class="col-sm-12"><p class="text-muted">Supplier non-PKP: tanpa PPN dan Faktur Pajak.</p></div><?php endif ?>
            <div class="col-sm-4 form-group"><label>Bank <span class="text-red">*</span></label><input class="form-control input-sm" name="bank" required value="<?= html_escape($po1['rek_bank']) ?>"></div>
            <div class="col-sm-4 form-group"><label>No. Rekening <span class="text-red">*</span></label><input class="form-control input-sm" name="no_bank" required value="<?= html_escape($po1['rek_nomor']) ?>"></div>
            <div class="col-sm-4 form-group"><label>Atas nama <span class="text-red">*</span></label><input class="form-control input-sm" name="nm_acc_bank" required value="<?= html_escape($po1['rek_nama']) ?>"></div>
            <div class="col-sm-12 form-group"><label>File invoice (pdf / jpg / png)</label><input type="file" class="form-control input-sm" name="file" accept=".pdf,.jpg,.jpeg,.png"></div>
        </div>
        <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-save"></i> Simpan</button>
    </div>
</form>
<script>
$(function() {
    function nf(n) { return n.toLocaleString('en-US', {maximumFractionDigits: 2}); }
    function hitung() {
        var total = 0;
        $('#riUmumForm [data-baris]').each(function() {
            var tr = $(this), potong = +tr.data(tr.find('[data-mode]').val() || 'proporsional'), dpp = tr.data('nilai') - potong;
            var ppn = tr.data('pkp') == 1 ? Math.round(dpp * <?= Po_journal::PPN ?>) : 0;
            total += dpp + ppn;
            tr.find('[data-potong]').text(nf(potong)); tr.find('[data-ppn]').text(nf(ppn)); tr.find('[data-hutang]').text(nf(dpp + ppn));
        });
        $('#riUmumForm [data-total]').text(nf(total));
    }
    $('#riUmumForm').on('change', '[data-mode]', hitung).on('submit', function(e) {
        e.preventDefault();
        var btn = $(this).find('[type=submit]').prop('disabled', true);
        $.ajax({url: '<?= site_url('purchase_order_payment/po_invoice/save_umum') ?>', type: 'POST', data: new FormData(this), processData: false, contentType: false, dataType: 'json'})
            .done(function(r) { swal({title: 'Sukses', text: r.msg, type: 'success'}, function() { location.href = r.url; }); })
            .fail(function(x) { btn.prop('disabled', false); swal('Warning', (x.responseJSON && x.responseJSON.msg) || 'Proses gagal; muat ulang halaman.', 'error'); });
    });
    hitung();
});
</script>
