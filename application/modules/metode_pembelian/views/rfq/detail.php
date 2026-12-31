<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
$base = 'metode_pembelian/rfq_penawaran/';
$open = $rfq['status'] === 'penawaran';
$aksi = $open && $can_manage;
$dicatat = count(array_filter($rfq['suppliers'], function ($s) { return $s['status'] === 'dicatat'; }));
$tidak = count(array_filter($rfq['suppliers'], function ($s) { return $s['status'] === 'tidak'; }));
$menunggu = array_filter($rfq['suppliers'], function ($s) { return $s['status'] === 'menunggu'; });
$siap = Rfq_rules::check_close($rfq['suppliers']) === null;
$diundang = array_column($rfq['suppliers'], 'id_supplier');
$ecom = current(array_filter($suppliers, function ($x) { return $x['jenis'] === 'ecom'; }));
?>
<?php $this->load->view('metode_pembelian/rfq/_assets') ?>
<div class="box box-primary">
    <div class="box-header"><h3 class="box-title"><?= html_escape($rfq['no_rfq']) ?> <?= rfq_badge($rfq['status']) ?></h3><a class="btn btn-default btn-sm pull-right" href="<?= site_url('metode_pembelian/rfq_penawaran') ?>"><i class="fa fa-arrow-left"></i> Kembali ke daftar RFQ</a></div>
    <div class="box-body">
        <?php $this->load->view('metode_pembelian/rfq/_info', array('rfq' => $rfq)) ?>
        <div class="rfq-note"><i class="fa fa-inbox"></i> Menu <b>RFQ</b>: penawaran <?= $dicatat ?> / <?= count($rfq['suppliers']) ?> supplier.
            <?php if ($open): ?> Setelah semua supplier ada status, tutup penawaran untuk lanjut ke <b>Perbandingan Penawaran</b>.
            <?php else: ?> Penawaran sudah ditutup <?= rfq_tgl($rfq['closed_at']) ?>; angka penawaran terkunci. <a class="btn btn-primary btn-xs" href="<?= site_url('metode_pembelian/rfq_banding/view/' . $rfq['id']) ?>"><i class="fa fa-balance-scale"></i> Buka perbandingan</a>
                <?php if ($can_manage && in_array($rfq['status'], array('perbandingan', 'ditolak'), true)): ?><a href="#" data-post="<?= site_url($base . 'reopen/' . $rfq['id']) ?>" data-confirm="Buka kembali penawaran? Pemilihan yang sudah diisi direset.">Buka kembali penawaran</a><?php endif ?>
            <?php endif ?>
        </div>

        <form data-ajax action="<?= site_url($base . 'save_spec/' . $rfq['id']) ?>" method="post" style="margin-bottom:12px">
            <b>Item &amp; spesifikasi diminta</b> <small class="text-muted">ikut tercetak di Print RFQ; default dari deskripsi PR<?= $aksi ? ', bisa dilengkapi' : '' ?></small>
            <table class="table table-bordered rfq-tbl" style="margin:4px 0 6px">
                <thead><tr><th class="text-center" style="width:32%">Item</th><th class="text-center" style="width:90px">Qty</th><th class="text-center">Spesifikasi diminta <small class="text-muted">(opsional)</small></th></tr></thead>
                <tbody>
                <?php foreach ($rfq['items'] as $it): ?>
                    <tr><td><b><?= html_escape($it['nm_item']) ?></b><span class="t-sub"><?= html_escape($it['no_pr']) ?></span></td><td class="text-center"><?= html_escape(rfq_nf($it['qty']) . ' ' . $it['unit']) ?></td>
                        <td><?php if ($aksi): ?><textarea class="form-control input-sm" rows="2" name="spec[<?= $it['id'] ?>]"><?= html_escape($it['spec_diminta']) ?></textarea><?php else: ?><?= nl2br(html_escape($it['spec_diminta'] ?: '-')) ?><?php endif ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
            <?php if ($aksi): ?><button type="submit" class="btn btn-default btn-xs"><i class="fa fa-save"></i> Simpan spesifikasi</button><?php endif ?>
        </form>

        <div class="rfq-note"><b><i class="fa fa-info-circle"></i> Cara mengisi</b><br><b>1. Kirim RFQ</b>: gear → Print RFQ ke tiap supplier. <b>2. Tunggu balasan</b>: supplier mengirim surat penawaran (harga, TOP, lead time) lewat email / WA. Supplier <u>tidak</u> login ke sistem. <b>3. Catat harga dari supplier</b>: Purchasing menyalin isi surat penawaran ke sistem (gear → Catat harga dari supplier) dan meng-upload filenya. Supplier yang menolak / tidak membalas ditandai <b>Tidak menawar</b>. <b>4. Tutup penawaran</b> setelah semua supplier ada status, lalu bandingkan di menu Perbandingan Penawaran.</div>
        <div class="table-responsive rfq-menu"><table class="table table-bordered rfq-tbl">
            <thead><tr><th class="text-center">Sub No RFQ</th><th class="text-center">Supplier</th><th class="text-center">Harga dari supplier</th><th class="text-right">Total penawaran</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($rfq['suppliers'] as $s): ?>
                <tr>
                    <td><?= html_escape(Rfq_rules::sub_number($rfq['no_rfq'], $s['sub_no'])) ?></td>
                    <td><b><?= html_escape($s['nama']) ?></b> <?= $s['is_ecom'] ? '<span class="label label-warning">E-commerce</span>' : rfq_nilai($s) ?>
                        <span class="t-sub"><?= $s['is_ecom'] ? 'tanpa surat penawaran' : ($s['pkp'] === '0' ? 'Non-PKP' : 'PKP') . ' · ' . html_escape($s['email'] ?: '-') ?></span></td>
                    <td><?php if ($s['status'] === 'dicatat'): ?><span class="rfq-st rfq-st-o">Harga dicatat <?= rfq_tgl($s['dicatat_at']) ?></span><?php if ($s['file_path']): ?><span class="t-sub"><a href="<?= site_url($base . 'file/' . $rfq['id'] . '/' . $s['id']) ?>" target="_blank"><i class="fa fa-paperclip"></i> <?= html_escape($s['file_nama']) ?></a></span><?php endif ?>
                        <?php elseif ($s['status'] === 'tidak'): ?><span class="rfq-st rfq-st-n">Tidak menawar</span><span class="t-sub"><?= html_escape($s['alasan_tidak']) ?></span>
                        <?php else: ?><span class="rfq-st rfq-st-w">Menunggu balasan</span><?php endif ?></td>
                    <td class="text-right"><?= $s['total'] ? rfq_nf($s['total']['total']) : '-' ?></td>
                    <td class="text-center">
                        <?php if ($aksi || !$s['is_ecom']): ?>
                        <div class="dropdown">
                            <button type="button" class="btn btn-default btn-sm" data-toggle="dropdown" title="Action"><i class="fa fa-cog"></i> <i class="fa fa-caret-down"></i></button>
                            <ul class="dropdown-menu dropdown-menu-right">
                                <?php if ($aksi && $s['status'] !== 'tidak'): ?><li><a href="#" data-load="<?= site_url($base . 'form_harga/' . $rfq['id'] . '/' . $s['id']) ?>"><i class="fa fa-pencil text-blue"></i> <?= $s['is_ecom'] ? ($s['status'] === 'dicatat' ? 'Ubah harga marketplace' : 'Input harga marketplace') : ($s['status'] === 'dicatat' ? 'Ubah harga dari supplier' : 'Catat harga dari supplier') ?></a></li><?php endif ?>
                                <?php if ($aksi && $s['status'] === 'menunggu'): ?><li><a href="#" data-tidak="<?= site_url($base . 'no_quote/' . $rfq['id'] . '/' . $s['id']) ?>" data-nama="<?= html_escape($s['nama']) ?>"><i class="fa fa-ban text-red"></i> Tidak menawar</a></li><?php endif ?>
                                <?php if ($aksi && $s['status'] === 'tidak'): ?><li><a href="#" data-post="<?= site_url($base . 'no_quote/' . $rfq['id'] . '/' . $s['id']) ?>" data-body="batal=1"><i class="fa fa-undo text-yellow"></i> Batal tidak menawar</a></li><?php endif ?>
                                <?php if (!$s['is_ecom']): ?><li><a href="<?= site_url($base . 'cetak/' . $rfq['id'] . '/' . $s['id']) ?>" target="_blank"><i class="fa fa-print text-blue"></i> Print RFQ</a></li><?php endif ?>
                            </ul>
                        </div>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table></div>

        <?php if ($aksi): ?>
            <div class="rfq-add">
                <form data-ajax action="<?= site_url($base . 'add_supplier/' . $rfq['id']) ?>" method="post">
                    <div><label for="rfqAddSup">Tambah supplier</label>
                    <select class="form-control input-sm" id="rfqAddSup" name="id_supplier" required>
                        <option value="">- pilih -</option>
                        <?php foreach ($suppliers as $x): if ($x['jenis'] === 'ecom' || in_array($x['id'], $diundang)) continue; ?>
                            <option value="<?= (int)$x['id'] ?>"><?= html_escape($x['nama'] . ' · ' . ($x['jumlah'] ? '★ ' . number_format($x['rata'], 1) . ' (' . (int)$x['jumlah'] . ' penilaian)' : 'belum dinilai')) ?></option>
                        <?php endforeach ?>
                    </select></div>
                    <button type="submit" class="btn btn-default btn-sm"><i class="fa fa-plus"></i> Tambah</button>
                </form>
                <button type="button" class="btn btn-default btn-sm" <?= $ecom ? 'data-post="' . site_url($base . 'add_supplier/' . $rfq['id']) . '" data-body="id_supplier=' . (int)$ecom['id'] . '"' : 'disabled' ?>><i class="fa fa-shopping-cart"></i> + Tambah harga e-commerce lain</button>
                <?php if (!$ecom): ?><small class="text-muted">Belum ada supplier jenis E-commerce yang aktif di Master Supplier.</small><?php endif ?>
            </div>
            <div class="rfq-bar rfq-close<?= $siap ? '' : ' empty' ?>">
                <span><?php if ($siap): ?><b>Semua supplier sudah ada status</b> (<?= $dicatat ?> penawaran masuk<?= $tidak ? ', ' . $tidak . ' tidak menawar' : '' ?>). Tutup penawaran untuk mulai membandingkan dan memilih.
                    <?php elseif ($menunggu): ?><b><?= count($menunggu) ?> supplier belum ada harga</b> (<?= html_escape(implode(', ', array_column($menunggu, 'nama'))) ?>). Catat harganya (gear → Catat harga dari supplier) atau tandai Tidak menawar.
                    <?php else: ?>Minimal 1 penawaran masuk.<?php endif ?></span>
                <button type="button" class="btn btn-sm btn-warning" <?= $siap ? '' : 'disabled' ?> data-post="<?= site_url($base . 'close/' . $rfq['id']) ?>" data-confirm="Tutup penawaran? Harga dari supplier dikunci dan tidak bisa diubah kecuali dibuka kembali sebelum diajukan approval."><i class="fa fa-lock"></i> Tutup penawaran &amp; lanjut perbandingan</button>
            </div>
        <?php endif ?>
    </div>
</div>

<div class="modal fade rfq-pop" id="rfqNo" tabindex="-1" role="dialog"><div class="modal-dialog"><form class="modal-content" data-ajax method="post">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"></h4></div>
    <div class="modal-body">
        <label>Alasan <b class="text-red">*</b></label>
        <select class="form-control input-sm" name="alasan" required><option value="">- pilih -</option><option>Supplier menolak / tidak sanggup</option><option>Tidak membalas</option><option>Penawaran tidak sesuai lingkup</option><option>Lainnya</option></select>
        <input class="form-control input-sm" name="keterangan" placeholder="keterangan (opsional)" style="margin-top:6px" maxlength="300">
    </div>
    <div class="modal-footer"><button type="submit" class="btn btn-primary">Simpan</button></div>
</form></div></div>
<script>
$(function() {
    $(document).on('click', '[data-tidak]', function(e) {
        e.preventDefault();
        $('#rfqNo form').attr('action', $(this).data('tidak'))[0].reset();
        $('#rfqNo .modal-title').text('Tidak menawar · ' + $(this).data('nama'));
        $('#rfqNo').modal('show');
    });
});
</script>
