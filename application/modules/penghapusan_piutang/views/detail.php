<?php
$R = 'Penghapusan_piutang_rules';
$back = site_url($dari_approval ? 'penghapusan_piutang/approval' : 'penghapusan_piutang');
$bln = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$tglPanjang = function ($d) use ($bln) { $t = strtotime($d); return date('d', $t) . ' ' . $bln[(int) date('n', $t)] . ' ' . date('Y', $t); };
$company = $R::NAMA_BUKU[$h['id_company']] ?? '-';
$ok = $h['status'] === 'APPROVED';
$timeline = [
    ['fa-paper-plane', 'Diajukan', $h['created_by'], 'ok'],
    ['fa-gavel', 'Approval', $h['status'] === 'PENDING' ? 'Menunggu' : ($h['status'] === 'REVISI' ? 'Dikembalikan' : $h['approved_by']), $h['status'] === 'PENDING' ? 'cur' : ($h['status'] === 'REVISI' ? 'bad' : 'ok')],
    ['fa-check', 'Disetujui', $ok ? $h['no_jurnal'] : '-', $ok ? 'ok' : ''],
];
$totalD = $totalK = 0;
?>
<link rel="stylesheet" href="<?= base_url('assets/css/penghapusan-piutang.css?v=' . filemtime(FCPATH . 'assets/css/penghapusan-piutang.css')) ?>">
<div class="pp-card">
    <div class="pp-head line">
        <h4 class="pp-title"><i class="fa <?= $review ? 'fa-check' : 'fa-eraser' ?> text-primary"></i> <?= $review ? 'Review' : 'Detail' ?> <?= html_escape($h['no_doc']) ?> <span class="bdg bdg-<?= $h['status'] ?>"><?= $R::STATUS[$h['status']] ?></span></h4>
        <a class="btn btn-default btn-sm" href="<?= $back ?>"><i class="fa fa-reply"></i> Kembali</a>
    </div>
    <div style="padding:20px">
        <div class="hero">
            <div class="h-l"><?= $company ?> &middot; <?= $tglPanjang($h['tgl_pengajuan']) ?><b><?= html_escape($h['nm_customer']) ?></b><?= count($details) ?> invoice &middot; COA <?= html_escape($h['coa_biaya']) ?></div>
            <div class="h-r">Total penghapusan<b>Rp <?= $R::angka($h['total']) ?></b></div>
        </div>
        <div class="tl">
            <?php foreach ($timeline as $t): ?><div class="t <?= $t[3] ?>"><div class="d"><i class="fa <?= $t[0] ?>"></i></div><b><?= $t[1] ?></b><?= html_escape($t[2]) ?></div><?php endforeach ?>
        </div>
        <?php if ($h['status'] === 'REVISI'): ?><div class="alert alert-warning"><i class="fa fa-reply"></i> <b>Dikembalikan approver:</b> <?= nl2br(html_escape($h['revision_note'])) ?></div><?php endif ?>

        <dl class="pp-meta">
            <div><dt>No Pengajuan</dt><dd><?= html_escape($h['no_doc']) ?></dd></div>
            <div><dt>Tanggal Pengajuan</dt><dd><?= $tglPanjang($h['tgl_pengajuan']) ?></dd></div>
            <div><dt>Company</dt><dd><?= $company ?></dd></div>
            <div><dt>Customer</dt><dd><?= html_escape($h['nm_customer']) ?></dd></div>
            <div><dt>COA Biaya</dt><dd><?= html_escape($h['coa_biaya'] . ' - ' . $h['nm_coa_biaya']) ?></dd></div>
            <div><dt>Total</dt><dd>Rp <?= $R::angka($h['total']) ?></dd></div>
            <div><dt>Diajukan oleh</dt><dd><?= html_escape($h['created_by']) ?></dd></div>
            <div><dt>Status</dt><dd><?= $R::STATUS[$h['status']] ?><?php if ($h['approved_by']): ?> &middot; <?= html_escape($h['approved_by']) ?> <?= date('d-m-Y H:i', strtotime($h['approved_at'])) ?><?php endif ?></dd></div>
            <div class="span2"><dt>Keterangan</dt><dd><?= $h['keterangan'] === null ? '-' : nl2br(html_escape($h['keterangan'])) ?></dd></div>
            <div class="span2"><dt>Lampiran</dt><dd>
                <?php if (!$files): ?>-<?php endif ?>
                <?php foreach ($files as $file): ?><a class="file-chip" href="<?= site_url('penghapusan_piutang/file/' . $file['id']) ?>"><i class="fa fa-file-o"></i> <?= html_escape($file['nama']) ?></a><?php endforeach ?>
            </dd></div>
        </dl>

        <h4 class="pp-h4">Invoice</h4>
        <div class="table-responsive">
            <table class="table table-bordered thead-blue">
                <thead><tr><th>No Invoice</th><th>Tgl Invoice</th><th class="text-right">Nilai Invoice</th><th class="text-right">Sisa Piutang saat diajukan</th><?php if ($ok): ?><th class="text-right">Sisa sekarang</th><?php endif ?></tr></thead>
                <tbody><?php foreach ($details as $d): ?>
                    <tr><td><?= html_escape($d['no_invoice']) ?></td><td><?= $d['tgl_invoice'] ? date('d-m-Y', strtotime($d['tgl_invoice'])) : '-' ?></td>
                        <td class="text-right"><?= $R::angka($d['nilai_invoice']) ?></td><td class="text-right"><?= $R::angka($d['saldo_before']) ?></td>
                        <?php if ($ok): ?><td class="text-right"><?= $R::angka($d['saldo_sekarang']) ?></td><?php endif ?></tr>
                <?php endforeach ?></tbody>
            </table>
        </div>

        <div class="pnl">
            <div class="pnl-h"><i class="fa fa-book text-primary"></i>
                <?php if ($ok): ?>Jurnal <?= html_escape($h['no_jurnal']) ?> <small class="text-green">(<?= $posted ? 'sudah diposting' : 'Pending di Jurnal All' ?>)</small>
                <?php else: ?>Preview Jurnal <small class="text-muted">(dibentuk saat Approve)</small><?php endif ?>
            </div>
            <div class="pnl-b table-responsive">
                <table class="table table-bordered table-striped jr-tbl">
                    <thead><tr><th class="text-center">Tanggal Jurnal</th><th class="text-center">COA</th><th class="text-center">Company</th><th>Nama Account</th><th>Keterangan</th><th class="text-right">Debit (Rp)</th><th class="text-right">Kredit (Rp)</th></tr></thead>
                    <tbody><?php foreach ($jurnal as $j): $totalD += $R::cents($j['debit']); $totalK += $R::cents($j['kredit']); ?>
                        <tr><td class="text-center"><?= $tglPanjang($h['tgl_pengajuan']) ?></td><td class="text-center"><?= html_escape($j['coa']) ?></td><td class="text-center"><?= $company ?></td>
                            <td><?= html_escape($j['nm_coa']) ?></td><td><?= html_escape($j['keterangan']) ?></td>
                            <td class="text-right"><?= $R::angka($j['debit']) ?></td><td class="text-right"><?= $R::angka($j['kredit']) ?></td></tr>
                    <?php endforeach ?></tbody>
                    <tfoot><tr><td colspan="5" class="text-center">TOTAL BALANCING</td><td class="text-right"><?= $R::angka($totalD / 100) ?></td><td class="text-right"><?= $R::angka($totalK / 100) ?></td></tr></tfoot>
                </table>
            </div>
        </div>
        <?php if ($ok): ?><p class="pp-note">Sisa piutang invoice sudah 0. Status close invoice <b>tidak diubah otomatis</b>: Finance close manual di Follow Up Piutang.</p><?php endif ?>

        <h4 class="pp-h4">Riwayat</h4>
        <table class="table table-bordered" style="font-size:12.5px">
            <thead><tr><th>Waktu</th><th>User</th><th>Aktivitas</th></tr></thead>
            <tbody><?php foreach ($logs as $l): ?>
                <tr><td><?= date('d-m-Y H:i', strtotime($l['created_at'])) ?></td><td><?= html_escape($l['created_by']) ?></td><td><?= html_escape($l['aksi']) ?><?= $l['catatan'] ? ': ' . html_escape($l['catatan']) : '' ?></td></tr>
            <?php endforeach ?></tbody>
        </table>

        <?php if ($can_review): ?>
            <div class="pnl"><div class="pnl-b" style="padding:15px">
                <?php if ($self_block): ?><div class="alert alert-warning" style="margin-bottom:10px"><i class="fa fa-exclamation-triangle"></i> Pengaju tidak boleh meng-approve pengajuannya sendiri.</div><?php endif ?>
                <div class="form-group">
                    <label for="ppAlasan">Alasan dikembalikan (wajib bila Kembalikan untuk Revisi)</label>
                    <textarea id="ppAlasan" class="form-control input-sm" rows="2" maxlength="2000" <?= $self_block ? 'disabled' : '' ?>></textarea>
                </div>
                <div class="text-right">
                    <button type="button" class="btn btn-warning btn-sm" data-act="kembalikan" <?= $self_block ? 'disabled' : '' ?>><i class="fa fa-reply"></i> Kembalikan untuk Revisi</button>
                    <button type="button" class="btn btn-success btn-sm" data-act="approve" <?= $self_block ? 'disabled' : '' ?>><i class="fa fa-check"></i> Approve</button>
                </div>
            </div></div>
        <?php endif ?>
    </div>
</div>

<script>
$(function() {
    $('[data-act]').on('click', function() {
        var act = $(this).data('act'), alasan = $.trim($('#ppAlasan').val());
        if (act === 'kembalikan' && !alasan) {
            $('#ppAlasan').focus().closest('.form-group').addClass('has-error');
            return;
        }
        swal({title: act === 'approve' ? 'Approve penghapusan piutang?' : 'Kembalikan untuk revisi?',
            text: act === 'approve' ? <?= json_encode('Jurnal Dr ' . $h['coa_biaya'] . ' / Cr ' . $R::COA_PIUTANG . ' Rp ' . $R::angka($h['total']) . ' dibentuk bertanggal ' . $tglPanjang($h['tgl_pengajuan']) . ', dan sisa piutang ' . count($details) . ' invoice menjadi 0. Tidak bisa dibatalkan.') ?> : alasan,
            type: 'warning', showCancelButton: true, confirmButtonText: 'Ya', cancelButtonText: 'Batal', closeOnConfirm: false, showLoaderOnConfirm: true}, function(yes) {
            if (!yes) return;
            $.post('<?= site_url('penghapusan_piutang') ?>/' + act, {id: <?= (int) $h['id'] ?>, alasan: alasan}, null, 'json').done(function(res) {
                swal({title: 'Berhasil', text: res.msg, type: 'success'}, function() { window.location = '<?= $back ?>'; });
            }).fail(function(xhr) {
                swal('Gagal', (xhr.responseJSON && xhr.responseJSON.msg) || 'Proses gagal.', 'error');
            });
        });
    });
});
</script>
