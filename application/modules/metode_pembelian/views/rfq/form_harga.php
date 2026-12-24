<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
$ecom = $s['is_ecom'];
$top = $s['top'] ?: array(array('grp' => 'PROGRESS', 'pct' => 100, 'ket' => ''));
$pkp = $s['pkp'] === null || (int)$s['pkp'] === 1;
$val = function ($k) use ($s) { return html_escape((string)$s[$k]); };
?>
<form data-ajax method="post" enctype="multipart/form-data" action="<?= site_url('metode_pembelian/rfq_penawaran/save_quote/' . $rfq['id'] . '/' . $s['id']) ?>">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><?= $ecom ? 'Input harga marketplace' : 'Catat harga dari supplier · ' . html_escape($s['nama']) ?></h4></div>
    <div class="modal-body">
        <div class="rfq-note"><i class="fa fa-info-circle"></i> <?= $ecom ? 'E-commerce tidak mengirim penawaran. Catat <b>harga tayang</b> dari halaman produk beserta bukti (link + screenshot). Harga bisa berubah, cek lagi sebelum Create PO.' : 'Diisi <b>Purchasing</b>, bukan supplier: salin harga, TOP, lead time dari surat penawaran supplier (email / WA), lalu upload file penawarannya sebagai bukti.' ?></div>
        <div class="table-responsive"><table class="table table-bordered rfq-tbl">
            <thead><tr><th>Item &amp; spesifikasi diminta</th><th class="text-center">Qty</th><th class="text-right">Harga PR</th><th style="width:170px"><?= $ecom ? 'Harga tayang / unit' : 'Harga penawaran / unit' ?> <b class="text-red">*</b></th><th style="width:240px">Spesifikasi ditawarkan <small class="text-muted">(opsional)</small></th></tr></thead>
            <tbody>
            <?php foreach ($rfq['items'] as $it): $h = isset($s['harga'][$it['id']]) ? $s['harga'][$it['id']] : null; ?>
                <tr><td><?= html_escape($it['nm_item']) ?><span class="t-sub"><?= html_escape($it['spec_diminta']) ?></span></td>
                    <td class="text-center"><?= html_escape(rfq_nf($it['qty']) . ' ' . $it['unit']) ?></td><td class="text-right"><?= rfq_nf($it['harga_pr']) ?></td>
                    <td><input type="number" step="0.01" min="0.01" required class="form-control input-sm text-right" name="harga[<?= $it['id'] ?>]" data-qty="<?= (float)$it['qty'] ?>" value="<?= $h ? (float)$h['harga'] : '' ?>"></td>
                    <td><textarea class="form-control input-sm" rows="2" name="spec[<?= $it['id'] ?>]"><?= html_escape($h ? $h['spec_ditawarkan'] : '') ?></textarea></td></tr>
            <?php endforeach ?>
            </tbody>
        </table></div>
        <?php if ($ecom): ?>
            <div class="row">
                <div class="col-sm-3 form-group"><label>Ongkos kirim</label><input type="number" min="0" step="0.01" class="form-control input-sm text-right" name="ongkir" value="<?= (float)$s['ongkir'] ?: '' ?>"></div>
                <div class="col-sm-3 form-group"><label>Tanggal cek harga <b class="text-red">*</b></label><input type="date" class="form-control input-sm" name="tgl_cek" required value="<?= $val('tgl_cek') ?: date('Y-m-d') ?>"></div>
                <div class="col-sm-6 form-group"><label>Link produk <b class="text-red">*</b></label><input type="url" class="form-control input-sm" name="link" required value="<?= $val('link') ?>" placeholder="https://..."></div>
                <div class="col-sm-6 form-group"><label>Upload screenshot halaman produk (jpg / png / pdf) <b class="text-red">*</b></label><input type="file" class="form-control input-sm" name="file" accept=".jpg,.jpeg,.png,.pdf" <?= $s['file_path'] ? '' : 'required' ?>><?php if ($s['file_path']): ?><small class="text-muted"><i class="fa fa-paperclip"></i> <?= $val('file_nama') ?></small><?php endif ?></div>
                <div class="col-sm-3 form-group"><label>Estimasi pengiriman</label><input class="form-control input-sm" name="lead_time" maxlength="100" value="<?= $val('lead_time') ?>"></div>
                <div class="col-sm-3 form-group"><label>TOP</label><input class="form-control input-sm" value="DP 100% (bayar di muka)" readonly></div>
                <div class="col-sm-12 form-group"><label>Catatan</label><input class="form-control input-sm" name="catatan" value="<?= $val('catatan') ?>"></div>
            </div>
        <?php else: ?>
            <label>TOP yang ditawarkan <b class="text-red">*</b> <small class="text-muted">disalin ke PO kalau supplier ini dipilih</small></label>
            <table class="table table-bordered rfq-tbl" id="rfqTop" style="margin-bottom:6px">
                <thead><tr><th style="width:210px">Group</th><th style="width:90px">%</th><th class="text-right" style="width:140px">Nilai</th><th>Keterangan</th><th style="width:40px"></th></tr></thead>
                <tbody>
                <?php foreach ($top as $i => $t): ?>
                    <tr><td><select class="form-control input-sm" name="top[<?= $i ?>][grp]"><option value="DP" <?= $t['grp'] === 'DP' ? 'selected' : '' ?>>DP (sebelum Incoming)</option><option value="PROGRESS" <?= $t['grp'] === 'PROGRESS' ? 'selected' : '' ?>>Progress (setelah Incoming)</option></select></td>
                        <td><input type="number" step="0.01" min="0.01" class="form-control input-sm text-right" name="top[<?= $i ?>][pct]" data-pct value="<?= (float)$t['pct'] ?>"></td>
                        <td class="text-right" data-nilai></td>
                        <td><input class="form-control input-sm" name="top[<?= $i ?>][ket]" value="<?= html_escape($t['ket']) ?>"></td>
                        <td class="text-center"><a href="#" class="text-red" data-del><i class="fa fa-trash"></i></a></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
            <button type="button" class="btn btn-default btn-xs" data-add><i class="fa fa-plus"></i> Tambah termin</button> Isi cepat:
            <button type="button" class="btn btn-default btn-xs" data-cepat="DP">DP 100%</button> <button type="button" class="btn btn-default btn-xs" data-cepat="PROGRESS">Progress 100%</button> <span data-sum style="margin-left:8px"></span>
            <div class="row" style="margin-top:10px">
                <div class="col-sm-6 form-group"><label>Lead time <small class="text-muted">(opsional)</small></label><input class="form-control input-sm" name="lead_time" maxlength="100" value="<?= $val('lead_time') ?>" placeholder="mis. 7 hari kerja setelah PO"><small class="text-muted">Lama pengerjaan / pengiriman yang dijanjikan supplier sejak PO.</small></div>
                <div class="col-sm-6 form-group"><label>Penawaran berlaku s.d. <small class="text-muted">(opsional)</small></label><input type="date" class="form-control input-sm" name="berlaku_sd" value="<?= $val('berlaku_sd') ?>"><small class="text-muted">Masa berlaku harga; PO sebaiknya dibuat sebelum tanggal ini.</small></div>
                <div class="col-sm-6 form-group"><label>Upload file penawaran <small class="text-muted">(opsional, pdf / jpg / png)</small></label><input type="file" class="form-control input-sm" name="file" accept=".pdf,.jpg,.jpeg,.png"><?php if ($s['file_path']): ?><small class="text-muted"><i class="fa fa-paperclip"></i> <?= $val('file_nama') ?></small><?php endif ?></div>
                <div class="col-sm-6 form-group"><label>Catatan</label><input class="form-control input-sm" name="catatan" value="<?= $val('catatan') ?>"></div>
            </div>
        <?php endif ?>
    </div>
    <div class="modal-footer"><button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Simpan harga</button></div>
</form>
<?php if (!$ecom): ?>
<script>
(function() {
    var f = $('#rfqModal form'), body = f.find('#rfqTop tbody'), next = body.children().length;
    function hitung() {
        var total = 0, pct = 0;
        f.find('[name^="harga["]').each(function() { total += (+this.value || 0) * $(this).data('qty'); });
        total += <?= $pkp ? 'Math.round(total * ' . Rfq_rules::PPN_PERSEN . ' / 100)' : '0' ?>;
        body.children().each(function() {
            var p = +$(this).find('[data-pct]').val() || 0;
            pct += p;
            $(this).find('[data-nilai]').text(Math.round(total * p / 100).toLocaleString('en-US'));
        });
        var ok = Math.round(pct * 100) === 10000;
        f.find('[data-sum]').html(ok ? '<b class="text-green"><i class="fa fa-check"></i> Total 100%</b>' : '<b class="text-red">Total ' + Math.round(pct * 100) / 100 + '%</b>');
        body.find('[data-del]').toggle(body.children().length > 1);
    }
    function tambah(grp, pct, ket) {
        var tr = body.children().first().clone();
        tr.find('[name]').each(function() { this.name = this.name.replace(/top\[\d+\]/, 'top[' + next + ']'); });
        tr.find('select').val(grp); tr.find('[data-pct]').val(pct); tr.find('input').last().val(ket);
        next++; body.append(tr); hitung();
    }
    f.on('input change', 'input,select', hitung);
    f.on('click', '[data-add]', function() {
        var sisa = 100;
        body.find('[data-pct]').each(function() { sisa -= +this.value || 0; });
        tambah('PROGRESS', sisa > 0 ? Math.round(sisa * 100) / 100 : '', '');
    });
    f.on('click', '[data-del]', function(e) { e.preventDefault(); $(this).closest('tr').remove(); hitung(); });
    f.on('click', '[data-cepat]', function() {
        var grp = $(this).data('cepat');
        body.children().slice(1).remove();
        body.find('select').val(grp); body.find('[data-pct]').val(100);
        body.find('input').last().val(grp === 'DP' ? 'Full payment sebelum Incoming' : 'Full payment setelah Incoming');
        hitung();
    });
    hitung();
})();
</script>
<?php endif ?>
