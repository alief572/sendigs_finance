<?php $R = 'Penghapusan_piutang_rules'; ?>
<link rel="stylesheet" href="<?= base_url('assets/css/penghapusan-piutang.css?v=' . filemtime(FCPATH . 'assets/css/penghapusan-piutang.css')) ?>">
<div class="pp-card pp-pad">
    <ul class="nav nav-tabs" style="margin-bottom:12px">
        <li class="<?= $tab === 'menunggu' ? 'active' : '' ?>"><a href="<?= site_url('penghapusan_piutang/approval') ?>">Menunggu Approval <?php if ($menunggu): ?><span class="label label-warning"><?= $menunggu ?></span><?php endif ?></a></li>
        <li class="<?= $tab === 'riwayat' ? 'active' : '' ?>"><a href="<?= site_url('penghapusan_piutang/approval?tab=riwayat') ?>">Riwayat</a></li>
    </ul>
    <div class="table-responsive pp-wrap">
        <table class="table table-bordered table-striped thead-blue">
            <thead><tr><th width="30">#</th><th>No Pengajuan</th><th>Tanggal</th><th>Company</th><th>Customer</th><th class="text-center">Invoice</th><th class="text-right">Total</th><th>Diajukan oleh</th><th class="text-center">Status</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="10" class="empty-st"><i class="fa fa-check-circle"></i>Tidak ada pengajuan di sini.</td></tr>
                <?php endif ?>
                <?php foreach ($rows as $i => $r): $url = site_url('penghapusan_piutang/view/' . $r['id'] . '?dari=approval'); ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><b><?= html_escape($r['no_doc']) ?></b></td>
                        <td><?= date('d-m-Y', strtotime($r['tgl_pengajuan'])) ?></td>
                        <td><?= $R::NAMA_BUKU[$r['id_company']] ?? '-' ?></td>
                        <td><?= html_escape($r['nm_customer']) ?></td>
                        <td class="text-center"><?= (int) $r['jml_invoice'] ?></td>
                        <td class="text-right"><?= $R::angka($r['total']) ?></td>
                        <td><?= html_escape($r['created_by']) ?></td>
                        <td class="text-center"><span class="bdg bdg-<?= $r['status'] ?>"><?= $R::STATUS[$r['status']] ?></span></td>
                        <td class="text-center">
                            <div class="dropdown pp-gear" style="display:inline-block">
                                <button type="button" class="btn btn-default btn-sm" data-toggle="dropdown" title="Aksi" aria-label="Aksi <?= html_escape($r['no_doc']) ?>"><i class="fa fa-cog"></i> <i class="fa fa-caret-down"></i></button>
                                <ul class="dropdown-menu dropdown-menu-right">
                                    <?php if ($r['status'] === 'PENDING'): ?><li><a href="<?= $url ?>"><i class="fa fa-gavel"></i> Review (Approve / Kembalikan)</a></li><?php endif ?>
                                    <li><a href="<?= $url . '&amp;mode=view' ?>"><i class="fa fa-eye"></i> View</a></li>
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
