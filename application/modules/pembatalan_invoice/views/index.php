<?php
$R = 'Pembatalan_invoice_rules';
$warna = ['PENDING' => '#3c8dbc', 'REJECTED' => '#dd4b39', 'APPROVED' => '#00a65a'];
$ikon = ['PENDING' => 'fa-hourglass-half', 'REJECTED' => 'fa-times', 'APPROVED' => 'fa-check'];
$this->load->view('pembatalan_invoice/_css');
?>
<link rel="stylesheet" href="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.css') ?>">

<div class="pp-card pp-pad">
    <div class="pp-head">
        <h4 class="pp-title"><i class="fa fa-list-alt text-primary"></i> Daftar Pengajuan</h4>
        <?php if ($can_add): ?><a class="btn btn-success btn-sm" href="<?= site_url('pembatalan_invoice/add') ?>"><i class="fa fa-plus"></i>&nbsp; Ajukan Pembatalan</a><?php endif ?>
    </div>
    <p class="pp-intro">Batalkan invoice yang belum dibayar. Pengajuan berlaku setelah disetujui <b>Direktur</b>. Klik kartu status untuk menyaring daftar.</p>

    <div class="sum-cards">
        <?php foreach ($R::STATUS as $k => $label): ?>
            <a class="sum-c <?= $f['status'] === $k ? 'on' : '' ?>" style="border-left-color:<?= $warna[$k] ?>;color:<?= $warna[$k] ?>" title="Saring: <?= $label ?>"
               href="<?= site_url('pembatalan_invoice') . '?' . http_build_query(array_merge($f, ['status' => $f['status'] === $k ? '' : $k])) ?>">
                <span class="sc-ic" style="background:<?= $warna[$k] ?>"><i class="fa <?= $ikon[$k] ?>"></i></span>
                <span class="sc-body"><span class="sc-t"><?= $label ?></span><span class="sc-n"><?= $summary[$k]['n'] ?></span><span class="sc-v">Rp <?= $R::angka($summary[$k]['total']) ?></span></span>
            </a>
        <?php endforeach ?>
    </div>

    <form method="get" action="<?= site_url('pembatalan_invoice') ?>" class="flt-row" id="pbFilter">
        <label>Bulan Pengajuan<select name="bulan" class="form-control input-sm">
            <option value="">Semua Bulan</option>
            <?php foreach ($R::BULAN as $n => $b): ?><option value="<?= $n ?>" <?= (string) $f['bulan'] === (string) $n ? 'selected' : '' ?>><?= $b ?></option><?php endforeach ?>
        </select></label>
        <label>Company<select name="company" class="form-control input-sm">
            <option value="">Semua Company</option>
            <?php foreach ($companies as $id => $nm): ?><option value="<?= html_escape($id) ?>" <?= (string) $f['company'] === (string) $id ? 'selected' : '' ?>><?= html_escape($nm) ?></option><?php endforeach ?>
        </select></label>
        <label>Jenis Invoice<select name="jenis" class="form-control input-sm">
            <option value="">Semua Jenis</option>
            <option value="K" <?= $f['jenis'] === 'K' ? 'selected' : '' ?>>Konsultasi</option>
            <option value="N" <?= $f['jenis'] === 'N' ? 'selected' : '' ?>>Non Konsultasi</option>
        </select></label>
        <label>Status<select name="status" class="form-control input-sm">
            <option value="">Semua Status</option>
            <?php foreach ($R::STATUS as $k => $label): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach ?>
        </select></label>
        <label style="flex:1 1 220px">Cari<input type="search" name="cari" class="form-control input-sm" value="<?= html_escape($f['cari']) ?>" placeholder="No pengajuan, no invoice, customer&hellip; (Enter)"></label>
    </form>

    <div class="table-responsive pp-wrap">
        <table class="table table-bordered table-striped thead-blue" id="pbTable">
            <thead><tr><th width="30">#</th><th>No Pengajuan</th><th>Tgl Diajukan</th><th>No Invoice</th><th>Jenis</th><th>Customer</th><th>Company</th><th class="text-right">Nilai Piutang</th><th title="Tanggal jurnal retur dicatat">Tgl Dijurnal</th><th class="text-center">Status</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="11" class="empty-st"><i class="fa fa-inbox"></i>Belum ada pengajuan sesuai filter.</td></tr>
                <?php endif ?>
                <?php foreach ($rows as $i => $r): $jn = $r['non_kons'] === '1' ? 'N' : 'K'; ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><b><?= html_escape($r['no_doc']) ?></b></td>
                        <td data-order="<?= $r['tgl_pengajuan'] ?>"><?= date('d-m-Y', strtotime($r['tgl_pengajuan'])) ?></td>
                        <td><?= html_escape($r['no_invoice']) ?><?php if ($r['status'] === 'PENDING'): ?><br><span class="lock-tag"><i class="fa fa-lock"></i> Terkunci untuk penerimaan</span><?php endif ?></td>
                        <td><span class="jbdg jbdg-<?= $jn ?>"><?= $jn === 'N' ? 'Non Konsultasi' : 'Konsultasi' ?></span></td>
                        <td><?= html_escape($r['nm_customer']) ?></td>
                        <td><?= html_escape($r['nm_company']) ?></td>
                        <td class="text-right" data-order="<?= (float) $r['nilai_piutang'] ?>"><?= $R::angka($r['nilai_piutang']) ?></td>
                        <td data-order="<?= $r['tgl_jurnal_retur'] ?>"><?= date('d-m-Y', strtotime($r['tgl_jurnal_retur'])) ?></td>
                        <td class="text-center"><span class="bdg bdg-<?= $r['status'] ?>"><?= $R::STATUS[$r['status']] ?></span><?php if ($r['status'] === 'REJECTED'): ?><div class="lock-tag">bisa diajukan ulang</div><?php endif ?></td>
                        <td class="text-center">
                            <div class="dropdown pp-gear">
                                <button type="button" class="btn btn-default btn-sm" data-toggle="dropdown" title="Aksi" aria-label="Aksi <?= html_escape($r['no_doc']) ?>"><i class="fa fa-cog"></i> <i class="fa fa-caret-down"></i></button>
                                <ul class="dropdown-menu dropdown-menu-right">
                                    <li><a href="<?= site_url('pembatalan_invoice/view/' . $r['id']) ?>"><i class="fa fa-eye"></i> Lihat Detail</a></li>
                                    <?php if ($can_manage && $r['status'] === 'REJECTED'): ?><li><a href="<?= site_url('pembatalan_invoice/edit/' . $r['id']) ?>"><i class="fa fa-repeat"></i> Ajukan Ulang</a></li><?php endif ?>
                                    <?php if ($r['status'] === 'APPROVED'): ?><li><a href="#" data-jurnal="<?= site_url('pembatalan_invoice/jurnal/' . $r['id']) ?>"><i class="fa fa-book"></i> Lihat Jurnal Retur</a></li><?php endif ?>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </div>
</div>

<?php $this->load->view('pembatalan_invoice/_modal') ?>
<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>
<script>
    $(function() {
        <?php if (count($rows) > 25): ?>
        $('#pbTable').DataTable({dom: 't<"text-right"p>', pageLength: 25, order: [], autoWidth: false, columnDefs: [{orderable: false, targets: -1}]});
        <?php endif ?>
        $('#pbFilter select').on('change', function() { this.form.submit(); });
    });
</script>
