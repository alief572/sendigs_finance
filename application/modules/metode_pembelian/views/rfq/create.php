<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
$jenis = Rfq_model::JENIS;
$perPr = array();
foreach ($items as $key => $it) $perPr[$it['jenis'] . '|' . $it['so_number']][$key] = $it;
?>
<?php $this->load->view('metode_pembelian/rfq/_assets') ?>
<form class="box box-primary" id="rfqForm" style="display:none" data-ajax action="<?= site_url('metode_pembelian/rfq_penawaran/save') ?>" method="post">
    <div class="box-header"><h3 class="box-title">Buat RFQ</h3><a class="btn btn-default btn-sm pull-right" href="<?= site_url('metode_pembelian/rfq_penawaran') ?>"><i class="fa fa-arrow-left"></i> Kembali ke daftar RFQ</a></div>
    <div class="box-body">
        <input type="hidden" name="token" value="<?= $token ?>">
        <div id="rfqHidden"></div>
        <div class="rfq-sec">
            <div class="rfq-h"><span class="rfq-n">1</span><b>Item PR terpilih</b><small>dari pop-up pilih item PR</small><button type="button" class="btn btn-primary btn-xs" data-toggle="modal" data-target="#rfqItemPop" style="margin-left:auto"><i class="fa fa-list-alt"></i> Pilih / ubah item</button></div>
            <table class="table table-bordered rfq-tbl" style="margin-bottom:0">
                <thead><tr><th class="text-center" style="width:34px">No</th><th>Item</th><th class="text-center">Qty</th><th class="text-right">Harga PR</th><th class="text-right">Estimasi</th></tr></thead>
                <tbody id="rfqSel"><tr><td colspan="5" class="text-center text-muted">Belum ada item dipilih.</td></tr></tbody>
                <tfoot><tr><td colspan="4" class="text-right"><b>Total estimasi</b></td><td class="text-right"><b id="rfqEst">0</b></td></tr></tfoot>
            </table>
        </div>
        <div class="rfq-sec">
            <div class="rfq-h"><span class="rfq-n">2</span><b>Supplier yang diundang</b><small>dipilih <b>sekali</b> untuk semua item di atas; semua supplier menerima RFQ yang sama</small></div>
            <span id="rfqChips"></span><button type="button" class="btn btn-default btn-sm" data-toggle="modal" data-target="#rfqSupPop"><i class="fa fa-plus"></i> Pilih supplier</button>
        </div>
        <div class="rfq-sec"><div class="rfq-h"><span class="rfq-n">3</span><b>Info RFQ</b></div><label>Keterangan / lingkup pekerjaan</label><input class="form-control input-sm" name="keterangan" maxlength="1000"></div>
        <div class="rfq-bar"><span id="rfqSum" class="text-muted">Pilih item dan supplier untuk membuat RFQ.</span><button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-save"></i> Buat RFQ</button></div>
    </div>
</form>

<div class="modal fade rfq-pop" id="rfqItemPop" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg"><div class="modal-content">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><i class="fa fa-list-alt"></i> Pilih item PR untuk RFQ</h4></div>
    <div class="modal-body">
        <p class="text-muted" style="font-size:12.5px">Centang item yang dimintakan penawaran. Item ditampilkan per PR; centang judul PR untuk memilih semua itemnya. Item dalam 1 RFQ harus dari <b>PR satu jenis</b>.</p>
        <input class="form-control input-sm" data-cari="#rfqItemT" placeholder="Cari no PR / requestor / departemen / item" style="margin-bottom:8px">
        <div class="rfq-scroll"><table class="table table-bordered rfq-tbl" id="rfqItemT">
            <thead><tr><th class="text-center" style="width:34px"><i class="fa fa-check"></i></th><th>Item</th><th class="text-center">Qty</th><th class="text-right">Harga PR</th><th class="text-right">Estimasi</th></tr></thead>
            <?php $n = 0; foreach ($perPr as $group): $n++; $h = reset($group); $judul = trim($h['no_pr'] . ' · ' . $h['requestor'] . ($h['dept'] ? ' · ' . $h['dept'] : '') . ' · ' . $jenis[$h['jenis']]); ?>
                <tbody data-q="<?= html_escape(mb_strtolower($judul . ' ' . implode(' ', array_column($group, 'nm_item')))) ?>">
                    <tr class="rfq-prh"><td class="text-center"><input type="checkbox" data-prall="<?= $n ?>" title="Pilih semua item PR ini"></td><td colspan="4"><i class="fa fa-file-text-o"></i> <b><?= html_escape($judul) ?></b></td></tr>
                    <?php foreach ($group as $key => $it): ?>
                        <tr>
                            <td class="text-center"><input type="checkbox" data-item="<?= html_escape($key) ?>" data-pr="<?= $n ?>" data-jenis="<?= $it['jenis'] ?>" data-judul="<?= html_escape($judul) ?>"
                                data-nama="<?= html_escape($it['nm_item']) ?>" data-qty="<?= html_escape(rfq_nf($it['qty']) . ' ' . $it['unit']) ?>" data-harga="<?= $it['harga'] ?>" data-est="<?= $it['qty'] * $it['harga'] ?>"></td>
                            <td><b><?= html_escape($it['nm_item']) ?></b><span class="t-sub"><?= html_escape(trim($it['kode'] . ($it['spec'] ? ' · ' . $it['spec'] : ''), ' ·')) ?></span></td>
                            <td class="text-center"><?= html_escape(rfq_nf($it['qty']) . ' ' . $it['unit']) ?></td>
                            <td class="text-right"><?= rfq_nf($it['harga']) ?></td>
                            <td class="text-right"><?= rfq_nf($it['qty'] * $it['harga']) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            <?php endforeach ?>
            <?php if (!$perPr): ?><tbody><tr><td colspan="5" class="text-center text-muted">Tidak ada item PR yang bisa dibuatkan RFQ.</td></tr></tbody><?php endif ?>
        </table></div>
        <small class="text-muted" id="rfqPickHint">Belum ada item dipilih.</small>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-primary" id="rfqLanjut"><i class="fa fa-arrow-right"></i> Lanjut</button></div>
</div></div></div>

<div class="modal fade rfq-pop" id="rfqSupPop" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg"><div class="modal-content">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><i class="fa fa-users"></i> Pilih supplier yang diundang</h4></div>
    <div class="modal-body">
        <p class="text-muted" style="font-size:12.5px">Centang satu atau beberapa supplier (urut dari penilaian tertinggi). Semua supplier menerima RFQ yang sama untuk semua item terpilih.</p>
        <input class="form-control input-sm" data-cari="#rfqSupT" placeholder="Cari nama / email" style="margin-bottom:8px">
        <div class="rfq-scroll"><table class="table table-bordered table-hover rfq-tbl" id="rfqSupT">
            <thead><tr><th class="text-center" style="width:34px"><i class="fa fa-check"></i></th><th>Supplier</th><th>Penilaian</th><th>PKP</th><th>Email</th></tr></thead>
            <tbody>
            <?php foreach ($suppliers as $s): $ecom = $s['jenis'] === 'ecom'; ?>
                <tr data-q="<?= html_escape(mb_strtolower($s['nama'] . ' ' . $s['email'])) ?>">
                    <td class="text-center"><input type="checkbox" data-sup="<?= (int)$s['id'] ?>" data-nama="<?= html_escape($s['nama']) ?>"></td>
                    <td><b><?= html_escape($s['nama']) ?></b><span class="t-sub"><?= html_escape($s['kode_supplier']) ?></span></td>
                    <td><?= $ecom ? '<span class="text-muted">-</span>' : rfq_nilai($s) ?></td>
                    <td><?= $ecom ? '<span class="label label-warning">E-commerce</span>' : ($s['pkp'] === '0' ? 'Non-PKP' : 'PKP') ?></td>
                    <td><?= $ecom ? 'harga dicatat per RFQ' : html_escape($s['email'] ?: '-') ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table></div>
        <small class="text-muted" id="rfqSupHint">0 supplier dipilih</small>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-primary" data-dismiss="modal"><i class="fa fa-check"></i> Simpan pilihan</button></div>
</div></div></div>

<script>
$(function() {
    var urut = [];
    function esc(s) { return $('<i>').text(s == null ? '' : s).html().replace(/"/g, '&quot;'); }
    function nf(n) { return (+n || 0).toLocaleString('en-US', {maximumFractionDigits: 2}); }
    function gambar() {
        var sel = $('[data-item]:checked'), html = '', hidden = '', total = 0, judul = null, no = 0, prs = {};
        sel.each(function() {
            var d = $(this).data();
            if (d.judul !== judul) { judul = d.judul; no = 0; html += '<tr class="rfq-prh"><td colspan="5"><i class="fa fa-file-text-o"></i> <b>' + esc(judul) + '</b></td></tr>'; }
            prs[d.pr] = 1; total += +d.est;
            html += '<tr><td class="text-center">' + (++no) + '</td><td><b>' + esc(d.nama) + '</b></td><td class="text-center">' + esc(d.qty) + '</td><td class="text-right">' + nf(d.harga) + '</td><td class="text-right">' + nf(d.est) + '</td></tr>';
            hidden += '<input type="hidden" name="items[]" value="' + esc($(this).attr('data-item')) + '">';
        });
        var chips = '';
        urut.forEach(function(id) {
            var el = $('[data-sup="' + id + '"]');
            chips += '<span class="rfq-chip">' + esc(el.data('nama')) + ' <b data-hapus="' + id + '" title="Hapus">&times;</b></span>';
            hidden += '<input type="hidden" name="supplier[]" value="' + id + '">';
        });
        $('#rfqSel').html(html || '<tr><td colspan="5" class="text-center text-muted">Belum ada item dipilih.</td></tr>');
        $('#rfqEst').text(nf(total));
        $('#rfqChips').html(chips);
        $('#rfqHidden').html(hidden);
        var nPr = Object.keys(prs).length;
        $('#rfqPickHint').text(sel.length ? sel.length + ' item dari ' + nPr + ' PR dipilih' : 'Belum ada item dipilih.');
        $('#rfqSupHint').text(urut.length + ' supplier dipilih');
        $('#rfqSum').html(sel.length && urut.length ? 'Akan dibuat <b>1 RFQ</b>: ' + sel.length + ' item dari ' + nPr + ' PR · dikirim ke ' + urut.length + ' supplier' : 'Pilih item dan supplier untuk membuat RFQ.');
        $('[data-prall]').each(function() {
            var semua = $('[data-item][data-pr="' + $(this).data('prall') + '"]'), on = semua.filter(':checked').length;
            this.checked = on === semua.length; this.indeterminate = on > 0 && on < semua.length;
        });
    }
    // 1 RFQ = 1 jenis PR: tolak centang yang berbeda jenis dengan pilihan sebelumnya.
    function bolehJenis(el) {
        var lain = $('[data-item]:checked').not(el).first();
        if (lain.length && lain.data('jenis') !== $(el).data('jenis')) {
            swal('Warning', 'Item dalam 1 RFQ harus dari PR satu jenis (Stok / Departemen / Asset).', 'error');
            return false;
        }
        return true;
    }
    $(document).on('change', '[data-item]', function() { if (this.checked && !bolehJenis(this)) this.checked = false; gambar(); });
    $(document).on('change', '[data-prall]', function() {
        var semua = $('[data-item][data-pr="' + $(this).data('prall') + '"]');
        if (this.checked && !bolehJenis(semua[0])) this.checked = false;
        semua.prop('checked', this.checked); gambar();
    });
    $(document).on('change', '[data-sup]', function() {
        var id = $(this).data('sup');
        urut = urut.filter(function(x) { return x !== id; });
        if (this.checked) urut.push(id);
        gambar();
    });
    $(document).on('click', '[data-hapus]', function() { $('[data-sup="' + $(this).data('hapus') + '"]').prop('checked', false).trigger('change'); });

    // Item PR dipilih dulu di pop-up; form baru tampil setelah Lanjut. Menutup pop-up sebelum itu = batal.
    $('#rfqLanjut').on('click', function() {
        if (!$('[data-item]:checked').length) return swal('Warning', 'Centang minimal satu item PR.', 'error');
        $('#rfqForm').show();
        $('#rfqItemPop').modal('hide');
    });
    $('#rfqItemPop').on('hidden.bs.modal', function() {
        if (!$('#rfqForm').is(':visible')) location.href = <?= json_encode(site_url('metode_pembelian/rfq_penawaran')) ?>;
    }).modal({backdrop: 'static'});
});
</script>
