<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Terima Invoice Umum: 1 Incoming, semua PO di dalamnya (mockup specs/docs/po). Angka di layar pratinjau; server menghitung ulang. */
$rp = function ($n) { return number_format((float)$n, fmod((float)$n, 1) ? 2 : 0); };
$pkp = (bool)array_filter(array_column($rows, 'pkp'));
$tagih = array_values(array_filter($rows, function ($r) { return $r['nilai'] > 0; }));
$po1 = $rows ? $rows[0]['po'] : array('rek_bank' => '', 'rek_nomor' => '', 'rek_nama' => '');
$this->load->view('purchase_order/_ri_css');
?>
<form class="box box-primary" id="riUmumForm" enctype="multipart/form-data">
    <div class="box-header"><h3 class="box-title"><i class="fa fa-file-text-o"></i> Terima Invoice Umum · <?= html_escape($incoming['no_incoming']) ?></h3>
        <a class="btn btn-default btn-sm pull-right" href="<?= site_url('purchase_order_payment/po_invoice') ?>#riInc"><i class="fa fa-arrow-left"></i> Kembali</a></div>
    <div class="box-body">
        <input type="hidden" name="id_incoming" value="<?= (int)$incoming['id'] ?>">
        <div class="po-sec"><div class="po-h"><span class="po-n">1</span><b>Yang ditagih</b><small class="text-muted"><?= html_escape($supplier['nama']) ?> · Incoming <?= html_escape($incoming['no_incoming']) ?> · <?= count($tagih) ?> PO</small></div><div class="po-b">
            <div class="ri-kartu"><div><small>Nilai Incoming (Unbill)</small><b data-k="nilai"></b></div><div><small>Potong DP</small><b data-k="potong"></b></div><div><small>DPP tagihan + PPN</small><b data-k="dpp"></b></div><div class="utama"><small>Total ke Request Payment</small><b data-total></b></div></div>
            <div class="table-responsive"><table class="table table-bordered">
                <thead><tr><th>PO</th><th>Item diterima</th><th class="text-right">Nilai (Unbill)</th><th class="text-right">Sisa DP</th><th style="min-width:150px">Cara potong DP</th><th class="text-right">Potong DP</th><th class="text-right">DPP tagihan</th><th class="text-right">PPN</th><th class="text-right">Total</th></tr></thead>
                <tbody>
                <?php foreach ($tagih as $r):
                    $prop = Po_journal::potong_dp($r['nilai'], $r['dp_persen'], $r['sisa_dp'], 'proporsional', $r['terakhir']);
                    $full = Po_journal::potong_dp($r['nilai'], $r['dp_persen'], $r['sisa_dp'], 'full', $r['terakhir']); ?>
                    <tr data-baris data-po="<?= html_escape($r['po']['no_surat']) ?>" data-nilai="<?= $r['nilai'] ?>" data-pkp="<?= $r['pkp'] ? 1 : 0 ?>" data-proporsional="<?= $prop ?>" data-full="<?= $full ?>">
                        <td><b><?= html_escape($r['po']['no_surat']) ?></b><?= $r['dp_persen'] > 0 ? '<span class="ri-sub">DP ' . $rp($r['dp_persen']) . '%</span>' : '' ?></td>
                        <td><?= implode('<br>', array_map('html_escape', $r['item'])) ?></td><td class="text-right"><?= $rp($r['nilai']) ?></td><td class="text-right"><?= $rp($r['sisa_dp']) ?></td>
                        <td><?php if ($r['sisa_dp'] <= 0): ?><span class="text-muted"><?= $r['dp_persen'] > 0 ? 'DP sudah habis' : 'Tanpa DP' ?></span><?php elseif ($r['terakhir']): ?><span class="ri-tag ok">Full</span><span class="ri-sub">Tagihan terakhir: sisa DP <?= $rp($r['sisa_dp']) ?> wajib dipotong habis</span><?php else: ?>
                            <select class="form-control input-sm" name="mode[<?= html_escape($r['po']['no_po']) ?>]" data-mode aria-label="Cara potong DP"><option value="proporsional">Proporsional (<?= $rp($r['dp_persen']) ?>% × <?= $rp($r['nilai']) ?> = <?= $rp($prop) ?>)</option><option value="full">Full (sisa DP: <?= $rp($full) ?>)</option></select><?php endif ?></td>
                        <td class="text-right" data-potong></td><td class="text-right" data-dpp></td><td class="text-right" data-ppn></td><td class="text-right"><b data-hutang></b></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table></div>
            <p class="text-muted">Potong DP: <b>Proporsional</b> = % DP di TOP × nilai yang ditagih (default); <b>Full</b> = potong seluruh sisa DP. Ikuti invoice supplier. Tagihan terakhir PO otomatis Full supaya Uang Muka habis. PPN dihitung dari DPP tagihan (nilai − potong DP).</p>
        </div></div>
        <?php $this->load->view('purchase_order_payment/_invoice_supplier', array('pkp' => $pkp, 'rek' => array($po1['rek_bank'], $po1['rek_nomor'], $po1['rek_nama']))) ?>
        <b>Jurnal Receive Invoice Umum</b> <small class="text-muted">per PO</small>
        <div class="table-responsive"><table class="table table-bordered table-condensed">
            <thead><tr><th>Tanggal</th><th>COA</th><th>Nama akun</th><th>Deskripsi</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr></thead>
            <tbody id="riUmumJurnal"></tbody>
            <tfoot><tr><th colspan="4" class="text-right">Balancing</th><th class="text-right" data-jd></th><th class="text-right" data-jk></th></tr></tfoot>
        </table></div>
        <div class="ri-petunjuk" data-lanjut></div>
        <div class="text-right"><button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Simpan Invoice</button></div>
    </div>
</form>
<script>
$(function() {
    var NAMA = <?= json_encode($nama_akun) ?>, AKUN = <?= json_encode(array('ub' => Po_journal::COA_UNBILL, 'ppn' => Po_journal::COA_PPN_MASUKAN, 'dp' => Po_journal::COA_UANG_MUKA, 'hut' => Po_journal::COA_HUTANG)) ?>, f = $('#riUmumForm'),
        KET = <?= json_encode('Setelah disimpan, dokumen RI-… otomatis masuk Request Payment dengan keterangan "Pembayaran PO : ' . implode(', ', array_map(function ($r) { return $r['po']['no_surat']; }, $tagih)) . ' (' . $supplier['nama'] . ')".', JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    function nf(n) { return n.toLocaleString('en-US', {maximumFractionDigits: 2}); }
    function hitung() {
        var t = {nilai: 0, potong: 0, dpp: 0, ppn: 0, d: 0, k: 0}, jurnal = $('#riUmumJurnal').empty();
        f.find('[data-baris]').each(function() {
            var tr = $(this), nilai = +tr.data('nilai'), potong = +tr.data(tr.find('[data-mode]').val() || 'proporsional'), dpp = nilai - potong;
            var ppn = tr.data('pkp') == 1 ? Math.round(dpp * <?= Po_journal::PPN ?>) : 0;
            t.nilai += nilai; t.potong += potong; t.dpp += dpp; t.ppn += ppn;
            tr.find('[data-potong]').text(nf(potong)); tr.find('[data-dpp]').text(nf(dpp)); tr.find('[data-ppn]').text(nf(ppn)); tr.find('[data-hutang]').text(nf(dpp + ppn));
            $.each([['ub', nilai, 0], ['ppn', ppn, 0], ['dp', 0, potong], ['hut', 0, dpp + ppn]], function(i, l) {
                if (!l[1] && !l[2]) return;
                t.d += l[1]; t.k += l[2];
                $('<tr>').append($('<td class="text-nowrap" data-tgl>'), $('<td>').text(AKUN[l[0]]), $('<td>').text(NAMA[AKUN[l[0]]]), $('<td>').text(NAMA[AKUN[l[0]]] + ' - ' + tr.data('po')), $('<td class="text-right">').text(nf(l[1])), $('<td class="text-right">').text(nf(l[2]))).appendTo(jurnal);
            });
        });
        f.find('[data-k=nilai]').text(nf(t.nilai)); f.find('[data-k=potong]').text(nf(t.potong)); f.find('[data-k=dpp]').text(nf(t.dpp) + ' + ' + nf(t.ppn));
        f.find('[data-total]').text(nf(t.dpp + t.ppn)); f.find('[data-jd]').text(nf(t.d)); f.find('[data-jk]').text(nf(t.k));
        f.find('[data-lanjut]').text(t.dpp + t.ppn > 0 ? KET : 'Seluruh nilai tertutup DP: tidak ada yang masuk Request Payment.');
        riTanggal(f);
    }
    f.on('change', '[data-mode]', hitung).on('submit', function(e) {
        e.preventDefault();
        var btn = $(this).find('[type=submit]').prop('disabled', true);
        $.ajax({url: '<?= site_url('purchase_order_payment/po_invoice/save_umum') ?>', type: 'POST', data: new FormData(this), processData: false, contentType: false, dataType: 'json'})
            .done(function(r) { swal({title: 'Sukses', text: r.msg, type: 'success'}, function() { location.href = r.url; }); })
            .fail(function(x) { btn.prop('disabled', false); swal('Warning', (x.responseJSON && x.responseJSON.msg) || 'Proses gagal; muat ulang halaman.', 'error'); });
    });
    hitung();
});
</script>
