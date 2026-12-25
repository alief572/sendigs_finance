<?php
$R = 'Penghapusan_piutang_rules';
$warna = ['PENDING' => '#3c8dbc', 'REVISI' => '#f39c12', 'APPROVED' => '#00a65a'];
$ikon = ['PENDING' => 'fa-hourglass-half', 'REVISI' => 'fa-reply', 'APPROVED' => 'fa-check'];
$bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
?>
<link rel="stylesheet" href="<?= base_url('assets/css/penghapusan-piutang.css?v=' . filemtime(FCPATH . 'assets/css/penghapusan-piutang.css')) ?>">
<link rel="stylesheet" href="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.css') ?>">

<div class="pp-card pp-pad">
    <div class="pp-head">
        <h4 class="pp-title"><i class="fa fa-file-text-o text-primary"></i> Daftar Pengajuan Penghapusan Piutang</h4>
        <div>
            <a class="btn btn-default btn-sm" href="<?= site_url('penghapusan_piutang/export') . '?' . http_build_query($f) ?>" title="Export pengajuan Disetujui sesuai filter"><i class="fa fa-file-excel-o" style="color:#1d6f42"></i>&nbsp; Export Excel</a>
            <?php if ($can_add): ?><a class="btn btn-success btn-sm" href="<?= site_url('penghapusan_piutang/add') ?>"><i class="fa fa-plus"></i>&nbsp; Pengajuan Baru</a><?php endif ?>
        </div>
    </div>
    <p class="pp-intro">Hapus seluruh sisa piutang invoice yang tidak tertagih. Klik kartu status untuk menyaring daftar. Export Excel memuat pengajuan <b>Disetujui</b> sesuai filter.</p>

    <div class="sum-cards">
        <?php foreach ($R::STATUS as $k => $label): ?>
            <a class="sum-c <?= $f['status'] === $k ? 'on' : '' ?>" style="border-left-color:<?= $warna[$k] ?>;color:<?= $warna[$k] ?>" title="Saring: <?= $label ?>"
               href="<?= site_url('penghapusan_piutang') . '?' . http_build_query(array_merge($f, ['status' => $f['status'] === $k ? '' : $k])) ?>">
                <span class="sc-ic" style="background:<?= $warna[$k] ?>"><i class="fa <?= $ikon[$k] ?>"></i></span>
                <span class="sc-body"><span class="sc-t"><?= $label ?></span><span class="sc-n"><?= $summary[$k]['n'] ?></span><span class="sc-v">Rp <?= $R::angka($summary[$k]['total']) ?></span></span>
            </a>
        <?php endforeach ?>
    </div>

    <form method="get" action="<?= site_url('penghapusan_piutang') ?>" class="flt-row" id="ppFilter">
        <label>Bulan<select name="bulan" class="form-control input-sm">
            <option value="">Semua Bulan</option>
            <?php foreach ($bulan as $n => $b): ?><option value="<?= $n ?>" <?= (string) $f['bulan'] === (string) $n ? 'selected' : '' ?>><?= $b ?></option><?php endforeach ?>
        </select></label>
        <label>Tahun<select name="tahun" class="form-control input-sm">
            <option value="">Semua Tahun</option>
            <?php for ($y = (int) date('Y') + 1; $y >= (int) date('Y') - 4; $y--): ?><option <?= (string) $f['tahun'] === (string) $y ? 'selected' : '' ?>><?= $y ?></option><?php endfor ?>
        </select></label>
        <label>Company<select name="company" class="form-control input-sm">
            <option value="">Semua Company</option>
            <?php foreach ($R::NAMA_BUKU as $id => $nm): ?><option value="<?= $id ?>" <?= (string) $f['company'] === (string) $id ? 'selected' : '' ?>><?= $nm ?></option><?php endforeach ?>
        </select></label>
        <label>Status<select name="status" class="form-control input-sm">
            <option value="">Semua Status</option>
            <?php foreach ($R::STATUS as $k => $label): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach ?>
        </select></label>
        <label style="flex:1 1 220px">Cari<input type="search" name="cari" class="form-control input-sm" value="<?= html_escape($f['cari']) ?>" placeholder="No pengajuan, customer, invoice&hellip; (Enter)"></label>
    </form>

    <div class="table-responsive pp-wrap">
        <table class="table table-bordered table-striped thead-blue" id="ppTable">
            <thead><tr><th width="30">#</th><th>No Pengajuan</th><th>Tanggal</th><th>Company</th><th>Customer</th><th class="text-center">Invoice</th><th class="text-right">Total</th><th>COA Biaya</th><th class="text-center">Status</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="10" class="empty-st"><i class="fa fa-inbox"></i>Belum ada pengajuan sesuai filter.</td></tr>
                <?php endif ?>
                <?php foreach ($rows as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><b><?= html_escape($r['no_doc']) ?></b></td>
                        <td data-order="<?= $r['tgl_pengajuan'] ?>"><?= date('d-m-Y', strtotime($r['tgl_pengajuan'])) ?></td>
                        <td><?= $R::NAMA_BUKU[$r['id_company']] ?? '-' ?></td>
                        <td><?= html_escape($r['nm_customer']) ?></td>
                        <td class="text-center"><?= (int) $r['jml_invoice'] ?></td>
                        <td class="text-right" data-order="<?= (float) $r['total'] ?>"><?= $R::angka($r['total']) ?></td>
                        <td><?= html_escape($r['coa_biaya']) ?> <small class="text-muted"><?= html_escape($r['nm_coa_biaya']) ?></small></td>
                        <td class="text-center"><span class="bdg bdg-<?= $r['status'] ?>"><?= $R::STATUS[$r['status']] ?></span></td>
                        <td class="text-center">
                            <div class="dropdown pp-gear" style="display:inline-block">
                                <button type="button" class="btn btn-default btn-sm" data-toggle="dropdown" title="Aksi" aria-label="Aksi <?= html_escape($r['no_doc']) ?>"><i class="fa fa-cog"></i> <i class="fa fa-caret-down"></i></button>
                                <ul class="dropdown-menu dropdown-menu-right">
                                    <li><a href="<?= site_url('penghapusan_piutang/view/' . $r['id']) ?>"><i class="fa fa-eye"></i> View</a></li>
                                    <?php if ($can_manage && $r['status'] !== 'APPROVED'): ?>
                                        <li><a href="<?= site_url('penghapusan_piutang/edit/' . $r['id']) ?>"><i class="fa fa-pencil"></i> <?= $r['status'] === 'REVISI' ? 'Revisi &amp; Ajukan Ulang' : 'Revisi' ?></a></li>
                                    <?php endif ?>
                                </ul>
                            </div>
                            <?= function_exists('activity_history_link') ? activity_history_link($r['no_doc']) : '' ?>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </div>
</div>

<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>
<script>
    $(function() {
        <?php if (count($rows) > 25): ?>
        $('#ppTable').DataTable({dom: 't<"text-right"p>', pageLength: 25, order: [], autoWidth: false, columnDefs: [{orderable: false, targets: -1}]});
        <?php endif ?>
        $('#ppFilter select').on('change', function() { this.form.submit(); });
    });
</script>
