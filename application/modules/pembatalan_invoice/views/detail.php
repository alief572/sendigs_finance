<?php
$R = 'Pembatalan_invoice_rules';
$this->load->view('pembatalan_invoice/_css');
$jn = $h['non_kons'] === '1' ? 'N' : 'K';
$tgl = function ($s) { return $s ? date('d-m-Y', strtotime($s)) : '-'; };
$back = site_url('pembatalan_invoice' . ($dari_approval ? '/approval' : ''));
$langkah = [
    ['fa-paper-plane', 'Diajukan', $h['created_by'], 'ok'],
    ['fa-gavel', 'Approval', $h['status'] === 'PENDING' ? 'Menunggu' : ($h['status'] === 'REJECTED' ? 'Ditolak' : $h['approved_by']), $h['status'] === 'PENDING' ? 'cur' : ($h['status'] === 'REJECTED' ? 'bad' : 'ok')],
    ['fa-check', 'Invoice dibatalkan', $h['status'] === 'APPROVED' ? $h['no_jurnal'] : '-', $h['status'] === 'APPROVED' ? 'ok' : ''],
];
?>
<div class="pp-card">
    <div class="pp-head line">
        <h4 class="pp-title"><?= $can_review ? 'Review' : 'Detail' ?> <?= html_escape($h['no_doc']) ?> <span class="bdg bdg-<?= $h['status'] ?>"><?= $R::STATUS[$h['status']] ?></span></h4>
        <a class="btn btn-default btn-sm" href="<?= $back ?>"><i class="fa fa-reply"></i> Kembali</a>
    </div>
    <div class="pp-pad">
        <div class="hero">
            <div class="h-l"><span class="jbdg jbdg-<?= $jn ?>"><?= $jn === 'N' ? 'Non Konsultasi' : 'Konsultasi' ?></span> &nbsp;<?= html_escape($h['nm_company']) ?><?= $h['tax_treatment'] !== '' ? ' &middot; ' . html_escape($h['tax_treatment']) : '' ?>
                <b><?= html_escape($h['no_invoice']) ?> &middot; <?= html_escape($h['nm_customer']) ?></b></div>
            <div class="h-r">Nilai dibatalkan<b>Rp <?= $R::angka($h['nilai_piutang']) ?></b></div>
        </div>
        <div class="tl">
            <?php foreach ($langkah as $t): ?><div class="t <?= $t[3] ?>"><div class="d"><i class="fa <?= $t[0] ?>"></i></div><b><?= $t[1] ?></b><?= html_escape($t[2]) ?></div><?php endforeach ?>
        </div>
        <?php if ($h['status'] === 'REJECTED'): ?>
            <div class="alert alert-danger"><i class="fa fa-times-circle"></i> <b>Ditolak:</b> <?= html_escape($h['reject_note']) ?>
                <?php if ($can_manage): ?>&nbsp;<a class="btn btn-default btn-xs" style="color:#333" href="<?= site_url('pembatalan_invoice/edit/' . $h['id']) ?>"><i class="fa fa-repeat"></i> Ajukan Ulang</a><?php endif ?></div>
        <?php endif ?>
        <?php if ($can_review && $ada_penerimaan): ?>
            <div class="alert alert-danger"><i class="fa fa-exclamation-triangle"></i> Invoice ini sudah berubah sejak diajukan (ada penerimaan atau sudah ditutup). Pengajuan tidak bisa disetujui; tolak pengajuan ini.</div>
        <?php endif ?>

        <dl class="pp-meta">
            <div><dt>No Pengajuan</dt><dd><?= html_escape($h['no_doc']) ?></dd></div>
            <div><dt>Tgl Diajukan</dt><dd><?= $tgl($h['tgl_pengajuan']) ?></dd></div>
            <div><dt>Diajukan oleh</dt><dd><?= html_escape($h['created_by']) ?></dd></div>
            <div><dt>Tgl Dijurnal (jurnal retur)</dt><dd><?= $tgl($h['tgl_jurnal_retur']) ?></dd></div>
            <?php if ($h['status'] === 'PENDING'): ?><div style="grid-column:1/-1"><dd class="lock-tag"><i class="fa fa-lock"></i> Terkunci untuk penerimaan sampai pengajuan diputuskan</dd></div><?php endif ?>
            <div style="grid-column:1/-1"><dt>Alasan pembatalan</dt><dd style="font-weight:400;white-space:pre-line"><?= html_escape($h['alasan']) ?></dd></div>
            <div style="grid-column:1/-1"><dt>Lampiran (<?= count($files) ?> file)</dt><dd class="att-list">
                <?php foreach ($files as $f): ?><a href="#" data-pratinjau="<?= site_url('pembatalan_invoice/file/' . $f['id']) ?>" data-nama="<?= html_escape($f['nama']) ?>"><i class="fa <?= $f['jenis'] === 'BUKTI_KOMUNIKASI' ? 'fa-comments-o' : 'fa-file-pdf-o' ?>"></i> <?= $R::FILE_JENIS[$f['jenis']] ?>: <?= html_escape($f['nama']) ?></a><?php endforeach ?>
            </dd></div>
        </dl>

        <div class="pnl" style="margin-bottom:14px">
            <div class="pnl-h"><i class="fa fa-calendar text-primary"></i> Penagihan ulang</div>
            <div class="pnl-b">
                <?php if ($jn === 'K'): ?>
                    <?php if ($h['pindah_bulan']): ?>
                        Actual Plan Tagih <b><?= html_escape($sumber['spk'] . ' · ' . $sumber['termin']) ?></b>: <s><?= $tgl($h['status'] === 'APPROVED' ? $h['tgl_plan_tagih_lama'] : $sumber['tgl']) ?></s> &rarr; bulan <b><?= $R::bulan($h['pindah_bulan']) ?></b><?= $h['status'] === 'APPROVED' ? ' &middot; <span class="text-green">sudah dipindah, status Uninvoiced</span>' : '' ?>
                    <?php else: ?>
                        Invoice ini tidak tertaut ke plan tagih, jadi tidak ada tanggal yang dipindah.
                    <?php endif ?>
                <?php else: ?>
                    Penawaran Non Konsultasi <b><?= html_escape($sumber['no']) ?></b><?= $sumber['ket'] !== '' ? ' &middot; ' . html_escape($sumber['ket']) : '' ?> bisa dibuatkan invoice lagi (nomor baru)<?= $sumber['close'] && $h['status'] !== 'APPROVED' ? '; penawaran <b>Close</b> akan <b>dibuka lagi otomatis</b> saat disetujui' : '' ?><?= $h['penawaran_dibuka'] ? '; <span class="text-green">penawaran sudah dibuka lagi</span>' : '' ?>.
                <?php endif ?>
            </div>
        </div>

        <div class="jgrid" id="jurnalRetur">
            <div><h5><i class="fa fa-file-text-o"></i> Jurnal invoice asal</h5><?php $this->load->view('pembatalan_invoice/_jurnal', ['lines' => $asal, 'tanggal' => $h['tgl_jurnal_retur'], 'company' => $h['nm_company']]) ?></div>
            <div><h5><i class="fa fa-undo"></i> <?= $h['status'] === 'APPROVED' ? 'Jurnal retur ' . html_escape($h['no_jurnal']) . ' <small class="text-green">(' . ($posted ? 'sudah diposting' : 'Pending di Jurnal All') . ')</small>' : 'Jurnal retur <small class="text-muted">(dibentuk saat disetujui)</small>' ?></h5><?php $this->load->view('pembatalan_invoice/_jurnal', ['lines' => $retur, 'tanggal' => $h['tgl_jurnal_retur'], 'company' => $h['nm_company']]) ?></div>
        </div>

        <h4 class="pp-h4">Riwayat</h4>
        <table class="table table-bordered" style="font-size:12.5px">
            <thead><tr><th>Waktu</th><th>User</th><th>Aktivitas</th></tr></thead>
            <tbody><?php foreach ($logs as $l): ?><tr><td style="white-space:nowrap"><?= date('d-m-Y H:i', strtotime($l['created_at'])) ?></td><td><?= html_escape($l['created_by']) ?></td><td><?= html_escape($l['aksi'] . ($l['catatan'] ? ': ' . $l['catatan'] : '')) ?></td></tr><?php endforeach ?></tbody>
        </table>

        <?php if ($can_review): ?>
            <div class="sticky-sum" style="display:block">
                <?php if ($self_block): ?>
                    <div class="pp-note">Anda yang membuat pengajuan ini, jadi tidak bisa me-review sendiri.</div>
                <?php else: ?>
                    <label for="rjNote">Alasan penolakan <small class="text-muted">(wajib bila Tolak)</small></label>
                    <textarea class="form-control input-sm" id="rjNote" rows="2" placeholder="Contoh: lampirkan faktur pajak pembatalan, bukan faktur normal."></textarea>
                    <div class="text-right" style="margin-top:10px">
                        <button class="btn btn-danger" type="button" id="bRej"><i class="fa fa-times"></i> Tolak</button>
                        <button class="btn btn-success" type="button" id="bApv"><i class="fa fa-check"></i> Approve</button>
                    </div>
                <?php endif ?>
            </div>
        <?php endif ?>
    </div>
</div>
<?php if ($can_review && !$self_block): ?>
<script>
    $(function() {
        var busy = false, back = <?= json_encode($back) ?>;
        function kirim(url, data) {
            if (busy) return;
            busy = true;
            $('#bRej,#bApv').prop('disabled', true);
            $.ajax({url: url, type: 'post', data: data, dataType: 'json'}).done(function(r) {
                if (r.status !== 1) return gagal(r.msg);
                swal({title: 'Berhasil', text: r.msg, type: 'success'}, function() { location.href = back; });
            }).fail(function(x) { gagal(x.responseJSON && x.responseJSON.msg); });
        }
        function gagal(msg) {
            busy = false;
            $('#bRej,#bApv').prop('disabled', false);
            swal('Gagal', msg || 'Proses gagal; muat ulang halaman.', 'error');
        }
        function tanya(title, text, lanjut) {
            swal({title: title, text: text, type: 'warning', showCancelButton: true, confirmButtonText: 'Ya', cancelButtonText: 'Batal'}, function(ok) { if (ok) setTimeout(lanjut, 200); });
        }
        $('#bApv').on('click', function() {
            tanya('Approve pembatalan?', <?= json_encode('Invoice ' . $h['no_invoice'] . ' dibatalkan dan jurnal retur Rp ' . $R::angka($h['nilai_piutang']) . ' bertanggal ' . $tgl($h['tgl_jurnal_retur']) . ' dibentuk.') ?>, function() {
                kirim(<?= json_encode(site_url('pembatalan_invoice/approve')) ?>, {id: <?= (int) $h['id'] ?>});
            });
        });
        $('#bRej').on('click', function() {
            var note = $.trim($('#rjNote').val());
            if (!note) { $('#rjNote').addClass('err').focus(); return swal('Alasan wajib', 'Isi alasan penolakan agar pengaju tahu apa yang harus diperbaiki.', 'error'); }
            tanya('Tolak pengajuan?', 'Pengajuan dikembalikan ke pengaju dan bisa diajukan ulang.', function() {
                kirim(<?= json_encode(site_url('pembatalan_invoice/tolak')) ?>, {id: <?= (int) $h['id'] ?>, alasan: note});
            });
        });
    });
</script>
<?php endif ?>
<?php $this->load->view('pembatalan_invoice/_modal') ?>
