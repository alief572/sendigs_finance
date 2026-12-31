<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Receive Invoice PO (mockup specs/docs/po, rRi dan rRiInc). */
$rp = function ($n) { return number_format((float)$n, fmod((float)$n, 1) ? 2 : 0); };
$tgl = function ($d) { return $d ? date('d-M-Y', strtotime($d)) : '-'; };
$hitung = function ($b) { return Po_journal::ri_dp((float)$b['subtotal'] - (float)$b['total_ppn'], (float)$b['progress'], (float)$b['total_ppn'] > 0); };
$baris = function (array $lines, $surat) use ($nama_akun) {
    return array_map(function ($l) use ($surat, $nama_akun) { return $l + array('tgl' => '', 'nama' => $nama_akun[$l['coa']], 'ket' => $nama_akun[$l['coa']] . ' - ' . $surat); }, $lines);
};
$lunas = function ($s) { return (float)$s['total_invoice'] <= 0 || (string)$s['no_payment'] !== ''; };
$status = function ($s) use ($lunas) {
    return $lunas($s) ? '<span class="ri-tag ok">Lunas</span><span class="ri-sub">' . html_escape($s['no_payment'] ?: 'tertutup DP') . '</span>'
        : '<span class="ri-tag proses">Belum Lunas</span><span class="ri-sub">' . html_escape($s['tahap']) . '</span>';
};
$pisah = function (array $rows) use ($lunas) {
    $a = array_filter($rows, $lunas);
    return array(array_diff_key($rows, $a), $a);
};
$kartu = function (array $k) use ($rp) { ?>
    <div class="ri-kartu"><?php foreach ($k as $x): ?><div class="tepi" style="border-left-color:<?= $x[0] ?>"><small><?= $x[1] ?></small><b><?= $x[2] ?></b><small>Rp <?= $rp($x[3]) ?></small></div><?php endforeach ?></div>
<?php };
$langkah = function (array $l) { ?>
    <div class="ri-langkah"><?php foreach ($l as $i => $t): ?><span><b><?= $i + 1 ?></b><?= $t ?></span><?php endforeach ?></div>
<?php };
$filter = function (array $nama, $target, $status) { $nama = array_unique($nama); sort($nama); ?>
    <div class="row"><div class="col-sm-3 form-group"><label>Supplier</label><select class="form-control input-sm" data-filter="<?= $target ?>" data-attr="sup"><option value="">Semua supplier</option><?php foreach ($nama as $n): ?><option><?= html_escape($n) ?></option><?php endforeach ?></select></div>
        <?php if ($status): ?><div class="col-sm-3 form-group"><label>Status</label><select class="form-control input-sm" data-filter="<?= $target ?>" data-attr="sts"><option value="">Semua status</option><option value="rp">Belum lunas</option><option value="paid">Lunas</option></select></div><?php endif ?></div>
<?php };
list($dp_proses, $dp_lunas) = $pisah($sudah);
list($um_proses, $um_lunas) = $pisah($umum_sudah);
$jurnal_modal = array();
$this->load->view('purchase_order/_ri_css');
?>
<div class="box">
    <div class="box-body">
        <ul class="nav nav-pills" id="riJenis" style="margin-bottom:12px">
            <li class="active"><a href="#riDp" data-toggle="pill"><span class="ri-tag tunggu"><?= count($belum) ?> menunggu</span><b><i class="fa fa-hourglass-half"></i> Invoice DP</b><span class="ri-sub">Tagihan uang muka sesuai termin DP di TOP, sebelum barang / jasa diterima.</span></a></li>
            <li><a href="#riInc" data-toggle="pill"><span class="ri-tag tunggu"><?= count($umum_belum) ?> belum ditagih</span><b><i class="fa fa-check-square-o"></i> Invoice Umum (by Incoming)</b><span class="ri-sub">Tagihan setelah barang / jasa diterima: pilih dokumen Incoming yang ditagih supplier.</span></a></li>
        </ul>
        <div class="tab-content">
        <div class="tab-pane active" id="riDp">
            <?php $langkah(array('Terima invoice DP dari supplier', 'Request Payment &amp; Approval', 'Payment (lunas)', 'Incoming bisa dibuat'));
            $kartu(array(
                array('#f39c12', 'Menunggu invoice supplier', count($belum) . ' termin', array_sum(array_map(function ($b) use ($hitung) { return $hitung($b)['total']; }, $belum))),
                array('#3c8dbc', 'Proses pembayaran', count($dp_proses) . ' invoice', array_sum(array_column($dp_proses, 'total_invoice'))),
                array('#00a65a', 'Lunas', count($dp_lunas) . ' invoice', array_sum(array_column($dp_lunas, 'total_invoice'))),
            )) ?>
            <p class="ri-petunjuk">Receive Invoice DP <b>tidak ada Partial</b>: 1 baris = 1 termin DP di TOP, ditagih <b>penuh</b> sesuai % termin. DP bertahap dibuat sebagai beberapa termin DP saat Create PO.</p>
            <ul class="nav nav-tabs">
                <li class="active"><a href="#riBelum" data-toggle="tab"><i class="fa fa-inbox"></i> Belum ditagih <span class="badge"><?= count($belum) ?></span></a></li>
                <li><a href="#riSudah" data-toggle="tab"><i class="fa fa-check-circle-o"></i> Sudah ditagih <span class="badge"><?= count($sudah) ?></span></a></li>
            </ul>
            <div class="tab-content" style="padding-top:10px">
                <div class="tab-pane active" id="riBelum">
                    <p class="text-muted">Termin DP yang menunggu invoice dari supplier. Klik <b>Terima Invoice</b> saat invoice DP diterima.</p>
                    <?php $filter(array_column($belum, 'supplier'), '#riBelum', false) ?>
                    <div class="table-responsive"><table class="table table-bordered table-striped">
                        <thead class="bg-green"><tr><th class="text-center">No</th><th>PO &amp; Supplier</th><th>Termin DP</th><th class="text-right">Tagihan (DPP + PPN)</th><th>Invoice supplier</th><th>Status</th><th class="text-center">Aksi</th></tr></thead>
                        <tbody>
                        <?php foreach ($belum as $n => $b): $h = $hitung($b); $id = 'riPrev' . (int)$b['id_top']; ?>
                            <tr data-sup="<?= html_escape($b['supplier']) ?>"><td class="text-center"><?= $n + 1 ?></td>
                                <td><b><?= html_escape($b['no_surat']) ?></b><span class="ri-sub"><?= html_escape($b['supplier']) ?></span><span class="ri-sub"><?= html_escape($b['note']) ?></span></td>
                                <td><b>DP <?= $rp($b['progress']) ?>%</b><?php if ((string)$b['keterangan'] !== ''): ?><span class="ri-sub"><?= html_escape($b['keterangan']) ?></span><?php endif ?><?php if ($b['dp_n'] > 1): ?><span class="ri-sub">DP ke-<?= (int)$b['dp_ke'] ?> dari <?= (int)$b['dp_n'] ?></span><?php endif ?></td>
                                <td class="text-right"><b><?= $rp($h['total']) ?></b><span class="ri-sub">DPP <?= $rp($h['dpp']) ?> + PPN <?= $rp($h['ppn']) ?></span></td>
                                <td class="text-muted">-</td><td><span class="ri-tag tunggu">Menunggu invoice</span><span class="ri-sub">supplier belum menagih</span></td>
                                <td class="text-center"><?php if ($can_manage): ?><button type="button" class="btn btn-sm btn-primary" data-terima
                                    data-id="<?= (int)$b['id_top'] ?>" data-po="<?= html_escape($b['no_surat']) ?>" data-supplier="<?= html_escape($b['supplier']) ?>" data-pkp="<?= (float)$b['total_ppn'] > 0 ? 1 : 0 ?>"
                                    data-banyak="<?= $b['dp_n'] > 1 ? 1 : 0 ?>" data-termin="DP <?= $rp($b['progress']) ?>%<?= $b['dp_n'] > 1 ? ' (ke-' . (int)$b['dp_ke'] . ' dari ' . (int)$b['dp_n'] . ')' : '' ?>" data-dpp="<?= $rp($h['dpp']) ?>" data-ppn="<?= $rp($h['ppn']) ?>" data-total="<?= $rp($h['total']) ?>"
                                    data-bank="<?= html_escape($b['rek_bank']) ?>" data-rek="<?= html_escape($b['rek_nomor']) ?>" data-an="<?= html_escape($b['rek_nama']) ?>"><i class="fa fa-file-text-o"></i> Terima Invoice</button>
                                    <template id="<?= $id ?>"><?php $this->load->view('purchase_order/_jurnal', array('lines' => $baris($h['jurnal'], $b['no_surat']))) ?></template><?php endif ?></td></tr>
                        <?php endforeach ?>
                        <?php if (!$belum): ?><tr><td colspan="7" class="text-center text-muted">Tidak ada termin DP yang menunggu invoice.</td></tr><?php endif ?>
                        </tbody>
                    </table></div>
                </div>
                <div class="tab-pane" id="riSudah">
                    <p class="text-muted">Invoice DP yang sudah dicatat, beserta status pembayarannya di Request Payment.</p>
                    <?php $filter(array_column($sudah, 'nm_supplier'), '#riSudah', true) ?>
                    <div class="table-responsive"><table class="table table-bordered table-striped">
                        <thead class="bg-green"><tr><th class="text-center">No</th><th>PO &amp; Supplier</th><th>Termin DP</th><th class="text-right">Tagihan (DPP + PPN)</th><th>Invoice supplier</th><th>Status</th><th class="text-center">Aksi</th></tr></thead>
                        <tbody>
                        <?php foreach ($sudah as $n => $s): $jurnal_modal[$s['id']] = $s; ?>
                            <tr data-sup="<?= html_escape($s['nm_supplier']) ?>" data-sts="<?= $lunas($s) ? 'paid' : 'rp' ?>"><td class="text-center"><?= $n + 1 ?></td>
                                <td><b><?= html_escape($s['no_surat']) ?></b><span class="ri-sub"><?= html_escape($s['nm_supplier']) ?></span><span class="ri-sub"><?= html_escape($s['note']) ?></span></td>
                                <td><b>DP <?= $rp($s['persen_dp']) ?>%</b><?php if ((string)$s['keterangan'] !== ''): ?><span class="ri-sub"><?= html_escape($s['keterangan']) ?></span><?php endif ?><?php if ($s['dp_n'] > 1): ?><span class="ri-sub">DP ke-<?= (int)$s['dp_ke'] ?> dari <?= (int)$s['dp_n'] ?></span><?php endif ?></td>
                                <td class="text-right"><b><?= $rp($s['total_invoice']) ?></b><span class="ri-sub">DPP <?= $rp($s['total_invoice'] - $s['nilai_ppn']) ?> + PPN <?= $rp($s['nilai_ppn']) ?></span></td>
                                <td><b><?= html_escape($s['id']) ?></b><span class="ri-sub">Inv <?= html_escape($s['invoice_no']) ?> · <?= $tgl($s['invoice_date']) ?></span></td>
                                <td><?= $status($s) ?></td>
                                <td class="text-center"><button type="button" class="btn btn-sm btn-default" data-lihat="<?= html_escape($s['id']) ?>"><i class="fa fa-eye"></i> Lihat</button></td></tr>
                        <?php endforeach ?>
                        <?php if (!$sudah): ?><tr><td colspan="7" class="text-center text-muted">Belum ada invoice DP.</td></tr><?php endif ?>
                        </tbody>
                    </table></div>
                </div>
            </div>
        </div>
        <div class="tab-pane" id="riInc">
            <?php $langkah(array('Pilih 1 Incoming yang ditagih supplier', 'Pilih potong DP (proporsional / full) &amp; isi invoice', 'Masuk Request Payment', 'Payment'));
            $kartu(array(
                array('#f39c12', 'Belum ditagih', count($umum_belum) . ' Incoming', array_sum(array_column($umum_belum, 'nilai'))),
                array('#3c8dbc', 'Proses pembayaran', count($um_proses) . ' invoice', array_sum(array_column($um_proses, 'total_invoice'))),
                array('#00a65a', 'Lunas', count($um_lunas) . ' invoice', array_sum(array_column($um_lunas, 'total_invoice'))),
            )) ?>
            <ul class="nav nav-tabs">
                <li class="active"><a href="#riUmum" data-toggle="tab"><i class="fa fa-inbox"></i> Belum ditagih <span class="badge"><?= count($umum_belum) ?></span></a></li>
                <li><a href="#riUmumSudah" data-toggle="tab"><i class="fa fa-check-circle-o"></i> Sudah ditagih <span class="badge"><?= count($umum_sudah) ?></span></a></li>
            </ul>
            <div class="tab-content" style="padding-top:10px">
                <div class="tab-pane active" id="riUmum">
                    <p class="text-muted"><b>1 Receive Invoice = tepat 1 Incoming</b>: semua PO di dalam Incoming ditagih sekaligus (jurnal tetap per PO). Potong DP dipilih di form. PO DP 100% tidak muncul (sudah habis dipotong saat Incoming).</p>
                    <?php $filter(array_column($umum_belum, 'supplier'), '#riUmum', false) ?>
                    <div class="table-responsive"><table class="table table-bordered table-striped">
                        <thead class="bg-blue"><tr><th>No. Incoming</th><th>PO dalam Incoming</th><th>Penerimaan</th><th class="text-right">Nilai diterima</th><th class="text-right">Sisa DP PO</th><th class="text-right">Ditagih (Unbill)</th><th>Tanggal</th><th class="text-center">Aksi</th></tr></thead>
                        <tbody>
                        <?php foreach ($umum_belum as $u): $isi = $umum_po[$u['id']]; $sisa = array_sum(array_column($isi, 'sisa_dp')); ?>
                            <tr data-sup="<?= html_escape($u['supplier']) ?>"><td><b><?= html_escape($u['no_incoming']) ?></b><span class="ri-sub"><?= html_escape($u['supplier']) ?></span><span class="ri-sub"><?= count($isi) ?> PO dalam Incoming ini</span></td>
                                <td><?php foreach ($isi as $d): ?><div><b><?= html_escape($d['no_surat']) ?></b> <small class="text-muted"><?= html_escape($d['item']) ?></small> <span class="pull-right"><?= $rp($d['nilai']) ?></span></div><?php endforeach ?></td>
                                <td><?php foreach ($isi as $d): ?><div><span class="ri-tag <?= $d['mode'] === 'penuh' ? 'ok' : 'tunggu' ?>"><?= ucfirst($d['mode']) ?></span> ke-<?= (int)$d['ke'] ?></div><?php endforeach ?></td>
                                <td class="text-right"><?= $rp(array_sum(array_column($isi, 'nilai'))) ?></td><td class="text-right"><?= $sisa > 0 ? $rp($sisa) : '-' ?></td><td class="text-right"><b><?= $rp($u['nilai']) ?></b></td><td><?= $tgl($u['tanggal']) ?></td>
                                <td class="text-center"><?php if ($can_manage): ?><a class="btn btn-sm btn-success" href="<?= site_url('purchase_order_payment/po_invoice/umum/' . $u['id']) ?>"><i class="fa fa-file-text-o"></i> Terima Invoice</a><?php endif ?></td></tr>
                        <?php endforeach ?>
                        <?php if (!$umum_belum): ?><tr><td colspan="8" class="text-center text-muted">Tidak ada Incoming yang menunggu invoice.</td></tr><?php endif ?>
                        </tbody>
                    </table></div>
                </div>
                <div class="tab-pane" id="riUmumSudah">
                    <?php $filter(array_column($umum_sudah, 'nm_supplier'), '#riUmumSudah', true) ?>
                    <div class="table-responsive"><table class="table table-bordered table-striped">
                        <thead class="bg-blue"><tr><th>No. RI / Invoice</th><th>Incoming</th><th>PO</th><th>Supplier</th><th class="text-right">Total</th><th>Status</th><th class="text-center">Aksi</th></tr></thead>
                        <tbody>
                        <?php foreach ($umum_sudah as $s): $jurnal_modal[$s['id']] = $s; ?>
                            <tr data-sup="<?= html_escape($s['nm_supplier']) ?>" data-sts="<?= $lunas($s) ? 'paid' : 'rp' ?>"><td><b><?= html_escape($s['id']) ?></b><span class="ri-sub">Inv <?= html_escape($s['invoice_no']) ?> · <?= $tgl($s['invoice_date']) ?></span></td><td><?= html_escape($s['no_incoming']) ?></td><td><?= html_escape($s['po']) ?></td><td><?= html_escape($s['nm_supplier']) ?></td>
                                <td class="text-right"><b><?= $rp($s['total_invoice']) ?></b></td><td><?= $status($s) ?></td>
                                <td class="text-center"><button type="button" class="btn btn-sm btn-default" data-lihat="<?= html_escape($s['id']) ?>"><i class="fa fa-eye"></i> Lihat</button></td></tr>
                        <?php endforeach ?>
                        <?php if (!$umum_sudah): ?><tr><td colspan="7" class="text-center text-muted">Belum ada Receive Invoice Umum.</td></tr><?php endif ?>
                        </tbody>
                    </table></div>
                </div>
            </div>
        </div>
        </div>
    </div>
</div>

<?php foreach ($jurnal_modal as $id => $s): ?>
    <template data-isi="<?= html_escape($id) ?>">
        <div class="ri-kartu"><div><small>Supplier</small><b><?= html_escape($s['nm_supplier']) ?></b></div><div><small><?= isset($s['no_incoming']) ? 'Incoming' : 'PO' ?></small><b><?= html_escape(isset($s['no_incoming']) ? $s['no_incoming'] : $s['no_surat']) ?></b><?php if (isset($s['no_incoming'])): ?><small><?= html_escape($s['po']) ?></small><?php endif ?></div>
            <div><small>No. Invoice supplier</small><b><?= html_escape($s['invoice_no']) ?></b><small>tgl <?= $tgl($s['invoice_date_real']) ?> · terima <?= $tgl($s['invoice_date']) ?></small></div><div><small>Faktur Pajak</small><b><?= html_escape($s['no_faktur_pajak'] ?: '-') ?></b></div><div class="utama"><small>Total</small><b><?= $rp($s['total_invoice']) ?></b></div></div>
        <?php if ((string)$s['notes'] !== ''): ?><p><b>Notes:</b> <?= html_escape($s['notes']) ?></p><?php endif ?>
        <?php if ($s['link_doc']): ?><p><a href="<?= site_url('purchase_order_payment/po_invoice/file/' . $id) ?>" target="_blank"><i class="fa fa-paperclip"></i> File invoice</a></p><?php endif ?>
        <?php $this->load->view('purchase_order/_jurnal', array('lines' => isset($jurnal[$id]) ? $jurnal[$id] : array())) ?>
    </template>
<?php endforeach ?>
<div class="modal fade" id="riLihat" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg"><div class="modal-content">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button><h4 class="modal-title"></h4></div><div class="modal-body table-responsive"></div>
</div></div></div>

<div class="modal fade" id="riModal" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg"><form class="modal-content" id="riForm" enctype="multipart/form-data">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button><h4 class="modal-title"><i class="fa fa-file-text-o"></i> Terima Invoice DP · <span id="riJudul"></span></h4></div>
    <div class="modal-body">
        <input type="hidden" name="id_top">
        <div class="po-sec"><div class="po-h"><span class="po-n">1</span><b>Yang ditagih</b><small class="text-muted" id="riSupplier"></small></div><div class="po-b">
            <div class="ri-kartu"><div><small>Termin</small><b id="riTermin"></b></div><div><small>DPP</small><b id="riDpp"></b></div><div><small>PPN</small><b id="riPpn"></b></div><div class="utama"><small>Total DP ke Request Payment</small><b id="riTotal"></b></div></div>
            <p class="text-muted">Nilai terisi dari termin TOP dan ditagih <b>penuh</b>, tidak ada Partial.<span id="riLain"> Termin DP lain ditagih dengan Receive Invoice DP sendiri.</span></p>
        </div></div>
        <?php $this->load->view('purchase_order_payment/_invoice_supplier', array('pkp' => null, 'rek' => array('', '', ''))) ?>
        <b>Jurnal Receive Invoice DP</b>
        <div class="table-responsive" id="riJurnal"></div>
        <div class="ri-petunjuk">Setelah disimpan, dokumen <b>RI-…</b> otomatis masuk <b>Request Payment</b> dengan keterangan "Pembayaran DP : <span id="riKet"></span>". Setelah semua termin DP di-Receive Invoice, PO ini bisa dibuat Incoming.</div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button><button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Simpan Invoice</button></div>
</form></div></div>
<script>
$(function() {
    $('#riModal, #riLihat').appendTo('body');
    // Dari Invoice Umum kembali ke tab yang sama.
    if (location.hash === '#riInc') $('#riJenis a[href="#riInc"]').tab('show');
    $('[data-filter]').on('change', function() {
        var kotak = $($(this).data('filter')), f = kotak.find('[data-filter]');
        kotak.find('tbody tr[data-sup]').each(function() {
            var tr = $(this);
            tr.toggle(f.toArray().every(function(s) { return !s.value || String(tr.data($(s).data('attr'))) === s.value; }));
        });
    });
    $(document).off('.riPo').on('click.riPo', '[data-terima]', function() {
        var d = $(this).data(), f = $('#riForm');
        f[0].reset();
        f.find('[name=id_top]').val(d.id);
        $('#riJudul').text(d.po); $('#riSupplier').text(d.supplier + ' · ' + d.termin); $('#riTermin').text(d.termin);
        $('#riDpp').text(d.dpp); $('#riPpn').text(d.ppn); $('#riTotal').text(d.total);
        $('#riJurnal').html($('#riPrev' + d.id).html());
        $('#riLain').toggle(d.banyak == 1);
        $('#riKet').text(d.po + ' (' + d.supplier + ')');
        riTanggal(f);
        f.find('.ri-pkp').toggle(d.pkp == 1).find('input').prop('required', d.pkp == 1);
        f.find('.ri-nonpkp').toggle(d.pkp != 1);
        f.find('[name=bank]').val(d.bank); f.find('[name=no_bank]').val(d.rek); f.find('[name=nm_acc_bank]').val(d.an);
        $('#riModal').modal('show');
    }).on('click.riPo', '[data-lihat]', function() {
        var id = $(this).data('lihat');
        $('#riLihat .modal-title').text('Receive Invoice ' + id);
        $('#riLihat .modal-body').html($('template[data-isi="' + id + '"]').html());
        $('#riLihat').modal('show');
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
