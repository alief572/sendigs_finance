<?php defined('BASEPATH') or exit('No direct script access allowed');
$rp = function ($n) { return number_format((float)$n, fmod((float)$n, 1) ? 2 : 0); };
$dipilih = array_column($blok, 'no_po');
?>
<div class="box box-primary">
    <div class="box-header"><h3 class="box-title">Incoming baru</h3><a class="btn btn-default btn-sm pull-right" href="<?= site_url('incoming_po') ?>"><i class="fa fa-arrow-left"></i> Kembali ke Daftar Incoming</a></div>
    <div class="box-body">
        <form method="get" action="<?= site_url('incoming_po/add') ?>">
            <div class="row"><div class="col-sm-5 form-group"><label>1. Supplier</label>
                <select class="form-control input-sm" name="supplier" onchange="location.href='<?= site_url('incoming_po/add') ?>?supplier=' + encodeURIComponent(this.value)">
                    <option value="">- pilih -</option>
                    <?php foreach ($suppliers as $kode => $nama): ?><option value="<?= html_escape($kode) ?>" <?= $supplier === $kode ? 'selected' : '' ?>><?= html_escape($nama) ?></option><?php endforeach ?>
                </select></div></div>
            <?php if (!$suppliers): ?><p class="text-muted">Tidak ada PO Approved yang menunggu penerimaan.</p><?php endif ?>
            <?php if ($list): ?>
                <label>2. Pilih PO</label> <small class="text-muted">beberapa PO boleh digabung hanya bila semuanya tanpa DP</small>
                <table class="table table-bordered">
                    <thead><tr><th class="text-center" style="width:40px"></th><th>No PO</th><th class="text-right">Nilai PO</th><th class="text-center">Sudah diterima</th><th>Status DP</th></tr></thead>
                    <tbody>
                    <?php foreach ($list as $r): ?>
                        <tr><td class="text-center"><input type="checkbox" name="po[]" value="<?= html_escape($r['no_po']) ?>" data-dp="<?= $r['dp_persen'] > 0 ? 1 : 0 ?>" <?= in_array($r['no_po'], $dipilih, true) ? 'checked' : '' ?> <?= $r['dp_belum_ri'] ? 'disabled' : '' ?>></td>
                            <td><b><?= html_escape($r['no_surat']) ?></b></td><td class="text-right"><?= $rp($r['subtotal']) ?></td>
                            <td class="text-center"><?= $r['qty'] > 0 ? round($r['qty_in'] / $r['qty'] * 100) : 0 ?>%</td>
                            <td><?php if ($r['dp_belum_ri']): ?><span class="text-red">Receive Invoice DP dulu</span><?php elseif ($r['dp_persen'] > 0): ?>DP <?= $rp($r['dp_persen']) ?>%<?= $r['dp_belum_bayar'] ? ' <span class="label label-warning">DP belum dibayar</span>' : '' ?> <small class="text-muted">(Incoming sendiri)</small><?php else: ?><span class="text-muted">Tanpa DP</span><?php endif ?></td></tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
                <button type="submit" class="btn btn-default btn-sm"><i class="fa fa-arrow-down"></i> Isi penerimaan</button>
            <?php endif ?>
        </form>

        <?php if ($blok): $adaStok = false; ?>
        <hr>
        <form id="inForm" enctype="multipart/form-data">
            <input type="hidden" name="token" value="<?= $token ?>">
            <div class="row">
                <div class="col-sm-3 form-group"><label>Tanggal terima <span class="text-red">*</span></label><input type="date" class="form-control input-sm" name="tanggal" value="<?= date('Y-m-d') ?>" required></div>
                <div class="col-sm-3 form-group"><label>PIC penerima <span class="text-red">*</span></label><input class="form-control input-sm" name="pic" required></div>
                <div class="col-sm-3 form-group"><label>Surat Jalan / BAST</label><input type="file" class="form-control input-sm" name="dokumen" accept=".pdf,.jpg,.jpeg,.png"></div>
                <div class="col-sm-3 form-group"><label>Catatan</label><input class="form-control input-sm" name="catatan"></div>
            </div>
            <?php foreach ($blok as $b): ?>
                <div class="box box-solid" style="border:1px solid #d2d6de" data-blok>
                    <div class="box-header"><b><?= html_escape($b['no_surat']) ?></b>
                        <span class="pull-right">Jenis Penerimaan
                            <select class="input-sm" name="po[<?= html_escape($b['no_po']) ?>][mode]" data-mode required><option value="">- pilih -</option><option value="penuh">Penuh</option><option value="partial">Partial</option></select></span></div>
                    <div class="box-body table-responsive">
                        <table class="table table-bordered">
                            <thead><tr><th>Item</th><th class="text-center">Dipesan</th><th class="text-center">Sudah diterima</th><th class="text-center">Sisa</th><th style="width:120px">Qty diterima</th><th style="width:100px">%</th><th style="width:150px">Rp</th></tr></thead>
                            <tbody>
                            <?php foreach ($b['items'] as $it): if ($it['sisa'] <= 0) continue; if ($it['is_stok']) $adaStok = true; ?>
                                <tr data-qty="<?= (float)$it['qty'] ?>" data-harga="<?= $it['unit_price'] ?>" data-sisa="<?= (float)$it['sisa'] ?>" data-sisanilai="<?= $it['sisa_nilai'] ?>">
                                    <td><?= html_escape($it['namamaterial']) ?><?= $it['is_stok'] ? ' <span class="label label-info">Stok</span>' : '' ?></td>
                                    <td class="text-center"><?= $rp($it['qty']) ?></td><td class="text-center"><?= $rp($it['qty_in']) ?></td><td class="text-center"><?= $rp($it['sisa']) ?></td>
                                    <td><input type="number" step="any" min="0" class="form-control input-sm text-right" name="po[<?= html_escape($b['no_po']) ?>][qty][<?= (int)$it['id'] ?>]" data-q></td>
                                    <td><input type="number" step="any" min="0" class="form-control input-sm text-right" data-p></td>
                                    <td><input type="number" step="any" min="0" class="form-control input-sm text-right" data-r></td></tr>
                            <?php endforeach ?>
                            </tbody>
                            <tfoot><tr><th colspan="6" class="text-right">Nilai diterima (tanpa PPN)</th><th class="text-right" data-sub>0</th></tr></tfoot>
                        </table>
                    </div>
                </div>
            <?php endforeach ?>
            <?php if ($adaStok): ?>
                <div class="row"><div class="col-sm-4 form-group"><label>Gudang (barang stok) <span class="text-red">*</span></label><select class="form-control input-sm" name="id_gudang" required><option value="">- pilih -</option>
                    <?php foreach ($gudang as $g): ?><option value="<?= (int)$g['id'] ?>"><?= html_escape($g['nm_gudang']) ?></option><?php endforeach ?></select></div></div>
            <?php endif ?>
            <button type="submit" class="btn btn-success btn-sm"><i class="fa fa-save"></i> Simpan Incoming</button>
        </form>
        <?php endif ?>
    </div>
</div>
<script>
$(function() {
    function bulat(n, d) { var f = Math.pow(10, d); return Math.round(n * f) / f; }
    function hitung(blok) {
        var total = 0;
        blok.find('tbody tr').each(function() {
            var tr = $(this), q = +tr.find('[data-q]').val() || 0;
            total += q >= tr.data('sisa') ? +tr.data('sisanilai') : Math.round(q * tr.data('harga'));
        });
        blok.find('[data-sub]').text(total.toLocaleString('en-US'));
    }
    // Qty, %, dan Rp saling mengisi; yang dikirim ke server hanya qty.
    $('#inForm').on('input', '[data-q],[data-p],[data-r]', function() {
        var el = $(this), tr = el.closest('tr'), q, penuh = tr.data('qty'), harga = tr.data('harga');
        if (el.is('[data-q]')) q = +el.val() || 0;
        else if (el.is('[data-p]')) q = (+el.val() || 0) * penuh / 100;
        else q = harga ? (+el.val() || 0) / harga : 0;
        q = bulat(q, 4);
        if (!el.is('[data-q]')) tr.find('[data-q]').val(el.val() === '' ? '' : q);
        if (!el.is('[data-p]')) tr.find('[data-p]').val(el.val() === '' ? '' : bulat(penuh ? q / penuh * 100 : 0, 2));
        if (!el.is('[data-r]')) tr.find('[data-r]').val(el.val() === '' ? '' : Math.round(q * harga));
        hitung(tr.closest('[data-blok]'));
    });
    $('#inForm').on('change', '[data-mode]', function() {
        var penuh = this.value === 'penuh', blok = $(this).closest('[data-blok]');
        blok.find('tbody tr').each(function() {
            var tr = $(this);
            tr.find('[data-q]').val(penuh ? tr.data('sisa') : '').trigger('input');
            tr.find('input').prop('readonly', penuh);
        });
    });
    $('#inForm').on('submit', function(e) {
        e.preventDefault();
        var f = this, btn = $(f).find('[type=submit]');
        swal({title: 'Konfirmasi', text: 'Simpan Incoming? Jurnal per PO langsung masuk Jurnal All.', type: 'warning', showCancelButton: true, confirmButtonText: 'Ya', cancelButtonText: 'Batal'}, function(ya) {
            if (!ya) return;
            btn.prop('disabled', true);
            $.ajax({url: '<?= site_url('incoming_po/save') ?>', type: 'POST', data: new FormData(f), processData: false, contentType: false, dataType: 'json'})
                .done(function(r) { setTimeout(function() { swal({title: 'Sukses', text: r.msg, type: 'success'}, function() { location.href = r.url; }); }, 200); })
                .fail(function(x) { btn.prop('disabled', false); setTimeout(function() { swal('Warning', (x.responseJSON && x.responseJSON.msg) || 'Proses gagal; muat ulang halaman.', 'error'); }, 200); });
        });
    });
});
</script>
