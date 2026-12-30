<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Incoming PO baru (mockup specs/docs/po, rIncForm). Ringkasan dan jurnal di layar hanya pratinjau; server menghitung ulang. */
$rp = function ($n) { return number_format((float)$n, fmod((float)$n, 1) ? 2 : 0); };
$dipilih = array_column($blok, 'no_po');
$this->load->view('purchase_order/_ri_css');
?>
<div class="ri-langkah"><span><b>1</b>Pilih supplier &amp; PO</span><span><b>2</b>Isi yang diterima (barang: qty, jasa: % atau Rp)</span><span><b>3</b>Cek ringkasan &amp; simpan</span><span><b>4</b>Tagihan supplier dicatat di Receive Invoice PO &rarr; Invoice Umum</span></div>
<div class="box box-primary">
    <div class="box-header"><h3 class="box-title">Incoming baru</h3><a class="btn btn-default btn-sm pull-right" href="<?= site_url('incoming_po') ?>"><i class="fa fa-arrow-left"></i> Kembali ke Daftar Incoming</a></div>
    <div class="box-body">
        <form method="get" action="<?= site_url('incoming_po/add') ?>" class="po-sec" id="inPilih">
            <div class="po-h"><span class="po-n">1</span><b>Pilih supplier &amp; PO</b><small class="text-muted">hanya PO yang sudah di-approve dan belum diterima penuh</small></div>
            <div class="po-b">
                <div class="row"><div class="col-sm-4 form-group"><label for="inSup">Supplier / Sumber</label>
                    <select id="inSup" class="form-control input-sm" name="supplier" onchange="location.href='<?= site_url('incoming_po/add') ?>?supplier=' + encodeURIComponent(this.value)">
                        <option value="">- Pilih supplier -</option>
                        <?php foreach ($suppliers as $kode => $nama): ?><option value="<?= html_escape($kode) ?>" <?= $supplier === (string)$kode ? 'selected' : '' ?>><?= html_escape($nama) ?></option><?php endforeach ?>
                    </select></div>
                    <?php if ($list): ?><div class="col-sm-3 form-group"><label for="inCari">Cari PO</label><input id="inCari" class="form-control input-sm" placeholder="No PO atau item"></div><?php endif ?></div>
                <?php if (!$suppliers): ?><p class="text-muted">Tidak ada PO Approved yang menunggu penerimaan.</p><?php endif ?>
                <?php if ($list): ?>
                    <p class="text-muted"><b>Centang satu atau beberapa PO</b> (supplier sama) untuk digabung dalam 1 Incoming. <b>PO yang ada DP</b> tidak bisa digabung (1 Incoming 1 PO) · <?= count($list) ?> PO terbuka · <b><span id="inJml">0</span> dipilih</b></p>
                    <div class="table-responsive"><table class="table table-bordered">
                        <thead><tr><th class="text-center" style="width:40px"><i class="fa fa-check"></i></th><th>No PO</th><th>Item</th><th class="text-right">Nilai PO (DPP)</th><th>Sudah diterima</th><th>Status DP</th></tr></thead>
                        <tbody>
                        <?php foreach ($list as $r): $pct = $r['qty'] > 0 ? round($r['qty_in'] / $r['qty'] * 100) : 0; ?>
                            <tr><td class="text-center"><input type="checkbox" name="po[]" value="<?= html_escape($r['no_po']) ?>" data-dp="<?= $r['dp_persen'] > 0 ? 1 : 0 ?>" aria-label="Pilih <?= html_escape($r['no_surat']) ?>" <?= in_array($r['no_po'], $dipilih, true) ? 'checked' : '' ?> <?= $r['dp_belum_ri'] ? 'disabled data-tutup' : '' ?>></td>
                                <td><b><?= html_escape($r['no_surat']) ?></b></td><td><?= html_escape($r['item']) ?></td><td class="text-right"><?= $rp($r['subtotal'] - $r['total_ppn']) ?></td>
                                <td><div class="progress progress-xs" style="margin-bottom:2px"><div class="progress-bar progress-bar-success" style="width:<?= min(100, $pct) ?>%"></div></div><?= $pct ?>%</td>
                                <td><?php if ($r['dp_belum_ri']): ?><span class="ri-tag tunggu">Receive Invoice DP dulu</span><?php elseif ($r['dp_persen'] > 0): ?><span class="ri-tag <?= $r['dp_belum_bayar'] ? 'tunggu' : 'ok' ?>"><?= $r['dp_belum_bayar'] ? 'DP belum dibayar' : 'DP lunas' ?></span> <small class="text-muted">DP <?= $rp($r['dp_persen']) ?>%</small><?php else: ?><span class="ri-tag">Tanpa DP</span><?php endif ?>
                                    <span class="ri-sub" data-kunci style="display:none"></span></td></tr>
                        <?php endforeach ?>
                        </tbody>
                    </table></div>
                    <div class="form-group"><button type="submit" class="btn btn-primary btn-sm" id="inIsi"><i class="fa fa-arrow-down"></i> Isi penerimaan</button></div>
                <?php endif ?>
            </div>
        </form>

        <?php if ($blok): $adaStok = false; ?>
        <form id="inForm" enctype="multipart/form-data">
            <input type="hidden" name="token" value="<?= $token ?>">
            <div class="po-sec">
                <div class="po-h"><span class="po-n">2</span><b>Isi penerimaan</b><small class="text-muted"><?= count($blok) ?> PO dalam 1 Incoming · dokumen penerimaan sekali, isian per PO di bawah</small></div>
                <div class="po-b">
                    <div class="row">
                        <div class="col-sm-3 form-group"><label>Tanggal diterima <span class="text-red">*</span></label><input type="date" class="form-control input-sm" name="tanggal" value="<?= date('Y-m-d') ?>" required></div>
                        <div class="col-sm-3 form-group"><label>PIC penerima <span class="text-red">*</span></label><input class="form-control input-sm" name="pic" required placeholder="nama penerima"></div>
                        <div class="col-sm-3 form-group"><label>Dokumen penerimaan (Surat Jalan / BAST)</label><input type="file" class="form-control input-sm" name="dokumen" accept=".pdf,.jpg,.jpeg,.png"></div>
                        <div class="col-sm-3 form-group"><label>Catatan</label><input class="form-control input-sm" name="catatan"></div>
                    </div>
                    <?php foreach ($blok as $n => $b): $id = html_escape($b['no_po']); ?>
                        <div class="po-sec" style="border-left:3px solid #f39c12" data-blok data-po="<?= html_escape($b['no_surat']) ?>" data-dp="<?= $b['dp_persen'] ?>" data-sisadp="<?= $b['sisa_dp'] ?>" data-bobot="<?= html_escape(json_encode(array_map(null, array_map('strval', array_keys($b['bobot'])), array_values($b['bobot'])))) ?>" data-nama="<?= html_escape(json_encode((object)$b['nama_coa'])) ?>">
                            <div class="po-h" style="flex-wrap:wrap"><span class="label label-primary">PO <?= $n + 1 ?> dari <?= count($blok) ?></span><b><?= html_escape($b['no_surat']) ?></b><span class="ri-tag tunggu" data-status>belum diisi</span>
                                <small class="text-muted">Nilai PO <?= $rp($b['subtotal'] - $b['total_ppn']) ?> · penerimaan ke-<?= (int)$b['ke'] ?> · <?= $b['dp_persen'] > 0 ? 'DP ' . $rp($b['dp_persen']) . '%' : 'tanpa DP' ?></small>
                                <span style="margin-left:auto">Jenis Penerimaan <span class="text-red">*</span>
                                    <?php foreach (array('penuh' => 'Penuh', 'partial' => 'Partial') as $m => $t): ?><label class="btn btn-default btn-sm" style="margin-left:6px"><input type="radio" name="po[<?= $id ?>][mode]" value="<?= $m ?>" data-mode> <?= $t ?></label><?php endforeach ?></span></div>
                            <div class="po-b">
                                <?php if ($b['dp_belum_bayar']): ?><p class="text-yellow"><i class="fa fa-warning"></i> DP belum dibayar. Incoming tetap bisa disimpan.</p><?php endif ?>
                                <?php if ($b['coa_error']): ?><p class="text-red"><i class="fa fa-warning"></i> <?= html_escape($b['coa_error']) ?> Incoming belum bisa disimpan.</p><?php endif ?>
                                <div class="table-responsive"><table class="table table-bordered">
                                    <thead><tr><th>Item</th><th class="text-center">Dipesan</th><th class="text-center">Sudah diterima</th><th class="text-center">Sisa</th><th>Diterima sekarang <small class="text-muted">(qty, % atau Rp, saling mengisi)</small></th></tr></thead>
                                    <tbody>
                                    <?php foreach ($b['items'] as $it): if ($it['sisa'] <= 0) continue; if ($it['is_stok']) $adaStok = true; ?>
                                        <tr data-qty="<?= (float)$it['qty'] ?>" data-harga="<?= $it['unit_price'] ?>" data-sisa="<?= (float)$it['sisa'] ?>" data-sisanilai="<?= $it['sisa_nilai'] ?>" data-coa="<?= html_escape($it['coa']) ?>" <?= $it['tipe'] === 'ongkir' ? 'data-ongkir' : '' ?>>
                                            <td><b><?= html_escape($it['namamaterial']) ?></b> <?php if ((string)$it['jenis_item'] !== '' || $it['is_stok']): ?><span class="label label-info"><?= html_escape($it['jenis_item'] ?: 'Stok') ?></span><?php endif ?><span class="ri-sub"><?= $rp($it['dpp']) ?></span></td>
                                            <td class="text-center"><?= $rp($it['qty']) ?></td><td class="text-center"><?= $it['qty'] > 0 ? round($it['qty_in'] / $it['qty'] * 100, 2) : 0 ?>%</td><td class="text-center"><b><?= $rp($it['sisa']) ?></b></td>
                                            <td><div style="display:flex;gap:6px;align-items:center;min-width:360px">
                                                <input type="number" step="any" min="0" class="form-control input-sm text-right" name="po[<?= $id ?>][qty][<?= (int)$it['id'] ?>]" data-q readonly aria-label="Qty diterima"> <span class="text-nowrap">qty =</span>
                                                <input type="number" step="any" min="0" class="form-control input-sm text-right" data-p readonly aria-label="Persen diterima"> <span class="text-nowrap">% = Rp</span>
                                                <input type="number" step="any" min="0" class="form-control input-sm text-right" data-r readonly aria-label="Rupiah diterima"></div></td></tr>
                                    <?php endforeach ?>
                                    </tbody>
                                </table></div>
                                <p class="text-muted" data-petunjuk>Pilih Jenis Penerimaan dulu untuk mengisi jumlah yang diterima.</p>
                                <div class="ri-kartu"><div><small>Nilai diterima (DPP)</small><b data-sub>0</b></div><div><small>Potong Uang Muka<?= $b['dp_persen'] > 0 ? '' : ' (tanpa DP)' ?></small><b data-potong>0</b><?php if ($b['dp_persen'] > 0 && $b['dp_persen'] < 100): ?><small>sisa DP <?= $rp($b['sisa_dp']) ?> dipotong di Receive Invoice</small><?php endif ?></div><div class="utama"><small>Akan ditagih supplier (Unbill)</small><b data-unbill>0</b></div></div>
                                <b>Preview jurnal <?= html_escape($b['no_surat']) ?></b>
                                <div class="table-responsive"><table class="table table-bordered table-condensed">
                                    <thead class="bg-blue"><tr><th>COA</th><th>Nama akun</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr></thead><tbody data-jurnal></tbody>
                                </table></div>
                            </div>
                        </div>
                    <?php endforeach ?>
                    <?php if ($adaStok): ?>
                        <div class="row"><div class="col-sm-4 form-group"><label>Gudang (barang stok) <span class="text-red">*</span></label><select class="form-control input-sm" name="id_gudang" required><option value="">- Pilih gudang -</option>
                            <?php foreach ($gudang as $g): ?><option value="<?= (int)$g['id'] ?>"><?= html_escape($g['nm_gudang']) ?></option><?php endforeach ?></select></div></div>
                    <?php endif ?>
                    <div class="well well-sm"><b>Total Incoming (<?= count($blok) ?> PO)</b> &nbsp; Diterima <b id="inTot">0</b> &nbsp; Potong DP <b id="inPot">0</b> &nbsp; Unbill <b id="inUb">0</b> &nbsp; <span id="inSts"></span><br><small class="text-muted">Jurnal dibuat per PO; di Receive Invoice Umum tiap PO jadi baris tagihan sendiri.</small></div>
                </div>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Simpan Incoming</button>
            <a class="btn btn-default" href="<?= site_url('incoming_po') ?>"><i class="fa fa-reply"></i> Batal</a>
        </form>
        <?php endif ?>
    </div>
</div>
<script>
$(function() {
    var NAMA = <?= json_encode(Po_journal::NAMA) ?>, UM = '<?= Po_journal::COA_UANG_MUKA ?>', UB = '<?= Po_journal::COA_UNBILL ?>';
    function bulat(n, d) { var f = Math.pow(10, d); return Math.round(n * f) / f; }
    function nf(n) { return n.toLocaleString('en-US', {maximumFractionDigits: 2}); }

    // PO ber-DP: 1 Incoming 1 PO, jadi pilihan lain dikunci.
    function kunci() {
        var c = $('#inPilih [name="po[]"]'), on = c.filter(':checked'), adaDp = on.filter('[data-dp=1]').length > 0;
        $('#inJml').text(on.length);
        $('#inIsi').prop('disabled', !on.length);
        c.not('[data-tutup]').each(function() {
            var pesan = this.checked || !on.length ? '' : adaDp ? 'PO terpilih ada DP: Incoming sendiri' : $(this).data('dp') == 1 ? 'Ada DP: Incoming sendiri' : '';
            $(this).prop('disabled', pesan !== '').closest('tr').find('[data-kunci]').text(pesan).toggle(pesan !== '');
        });
    }
    $('#inPilih').on('change', '[name="po[]"]', kunci);
    $('#inCari').on('input', function() {
        var q = this.value.toLowerCase();
        $('#inPilih tbody tr').each(function() { $(this).toggle($(this).text().toLowerCase().indexOf(q) > -1); });
    });
    kunci();

    // Sama dengan Po_journal::bagi_ongkir: dibulatkan ke bawah, sisa ke COA terakhir.
    function bagiOngkir(nilai, bobot) {
        var total = 0, sisa = nilai;
        $.each(bobot, function(i, b) { total += b[1]; });
        return $.map(bobot, function(b, i) {
            var n = i === bobot.length - 1 ? sisa : Math.floor(nilai * b[1] / total);
            sisa -= n;
            return {coa: b[0], n: n};
        });
    }

    function hitung() {
        var t = {n: 0, p: 0, belum: 0};
        $('#inForm [data-blok]').each(function() {
            var blok = $(this), nilai = 0, debit = {}, nama = blok.data('nama');
            blok.find('tr[data-qty]').each(function() {
                var tr = $(this), q = +tr.find('[data-q]').val() || 0;
                var n = q >= tr.data('sisa') ? +tr.data('sisanilai') : Math.round(q * tr.data('harga'));
                if (!n) return;
                nilai += n;
                $.each(tr.is('[data-ongkir]') ? bagiOngkir(n, blok.data('bobot')) : [{coa: String(tr.data('coa')), n: n}], function(i, b) { debit[b.coa] = (debit[b.coa] || 0) + b.n; });
            });
            var potong = Math.abs(blok.data('dp') - 100) < 0.001 ? Math.min(+blok.data('sisadp'), nilai) : 0;
            blok.find('[data-sub]').text(nf(nilai)); blok.find('[data-potong]').text(nf(potong)); blok.find('[data-unbill]').text(nf(nilai - potong));
            blok.find('[data-status]').text(nilai ? 'sudah diisi' : 'belum diisi').toggleClass('ok', nilai > 0).toggleClass('tunggu', !nilai);
            var j = blok.find('[data-jurnal]').empty(), baris = $.map(debit, function(n, coa) { return [[coa || '(COA belum ada)', nama[coa] || '', n, 0]]; });
            if (!nilai) j.append('<tr><td colspan="4" class="text-center text-muted">Isi Qty Diterima.</td></tr>');
            else $.each(baris.concat([[UM, NAMA[UM], 0, potong], [UB, NAMA[UB], 0, nilai - potong]]), function(i, l) {
                if (l[2] || l[3]) $('<tr>').append($('<td>').text(l[0]), $('<td>').text(l[1]), $('<td class="text-right">').text(nf(l[2])), $('<td class="text-right">').text(nf(l[3]))).appendTo(j);
            });
            t.n += nilai; t.p += potong; if (!nilai) t.belum++;
        });
        $('#inTot').text(nf(t.n)); $('#inPot').text(nf(t.p)); $('#inUb').text(nf(t.n - t.p));
        $('#inSts').attr('class', t.belum ? 'text-red' : 'text-green').text(t.belum ? t.belum + ' PO belum diisi' : 'Semua PO sudah diisi');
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
        hitung();
    }).on('change', '[data-mode]', function() {
        var penuh = this.value === 'penuh', blok = $(this).closest('[data-blok]');
        blok.find('[data-petunjuk]').text(penuh ? 'Semua sisa PO diterima sekaligus.' : 'Isi jumlah yang diterima; sisanya untuk Incoming berikutnya.');
        blok.find('tr[data-qty]').each(function() {
            var tr = $(this);
            tr.find('[data-q]').val(penuh ? tr.data('sisa') : '').trigger('input');
            tr.find('input').prop('readonly', penuh);
        });
    }).on('submit', function(e) {
        e.preventDefault();
        var f = this, btn = $(f).find('[type=submit]'), kosong = $('#inForm [data-blok]').filter(function() { return !$(this).find('[data-mode]:checked').length; }).first();
        if (kosong.length) return swal('Warning', kosong.data('po') + ': Pilih Jenis Penerimaan.', 'error');
        swal({title: 'Konfirmasi', text: 'Simpan Incoming? Jurnal per PO langsung masuk Jurnal All.', type: 'warning', showCancelButton: true, confirmButtonText: 'Ya', cancelButtonText: 'Batal'}, function(ya) {
            if (!ya) return;
            btn.prop('disabled', true);
            $.ajax({url: '<?= site_url('incoming_po/save') ?>', type: 'POST', data: new FormData(f), processData: false, contentType: false, dataType: 'json'})
                .done(function(r) { setTimeout(function() { swal({title: 'Sukses', text: r.msg, type: 'success'}, function() { location.href = r.url; }); }, 200); })
                .fail(function(x) { btn.prop('disabled', false); setTimeout(function() { swal('Warning', (x.responseJSON && x.responseJSON.msg) || 'Proses gagal; muat ulang halaman.', 'error'); }, 200); });
        });
    });
    if ($('#inForm').length) hitung();
});
</script>
