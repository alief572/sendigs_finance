<?php
$R = 'Pembatalan_invoice_rules';
$this->load->view('pembatalan_invoice/_css');
?>
<div class="pp-card pp-pad">
    <ul class="nav nav-tabs" style="margin-bottom:14px">
        <li class="<?= $tab === 'menunggu' ? 'active' : '' ?>"><a href="<?= site_url('pembatalan_invoice/approval') ?>">Menunggu Approval <span class="badge"><?= $menunggu ?></span></a></li>
        <li class="<?= $tab === 'riwayat' ? 'active' : '' ?>"><a href="<?= site_url('pembatalan_invoice/approval?tab=riwayat') ?>">Riwayat</a></li>
    </ul>
    <div class="table-responsive pp-wrap">
        <table class="table table-bordered table-striped thead-blue">
            <thead><tr><th width="30">#</th><th>No Pengajuan</th><th>Tgl Diajukan</th><th>No Invoice</th><th>Jenis</th><th>Customer</th><th class="text-right">Nilai Piutang</th><th>Diajukan oleh</th><th class="text-center">Status</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
                <?php if (!$rows): ?><tr><td colspan="10" class="empty-st"><i class="fa fa-check-circle"></i>Tidak ada pengajuan di sini.</td></tr><?php endif ?>
                <?php foreach ($rows as $i => $r): $jn = $r['non_kons'] === '1' ? 'N' : 'K'; ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><b><?= html_escape($r['no_doc']) ?></b></td>
                        <td><?= date('d-m-Y', strtotime($r['tgl_pengajuan'])) ?></td>
                        <td><?= html_escape($r['no_invoice']) ?><?php if ($r['status'] === 'PENDING'): ?><br><span class="lock-tag"><i class="fa fa-lock"></i> Terkunci untuk penerimaan</span><?php endif ?></td>
                        <td><span class="jbdg jbdg-<?= $jn ?>"><?= $jn === 'N' ? 'Non Konsultasi' : 'Konsultasi' ?></span></td>
                        <td><?= html_escape($r['nm_customer']) ?></td>
                        <td class="text-right"><?= $R::angka($r['nilai_piutang']) ?></td>
                        <td><?= html_escape($r['created_by']) ?></td>
                        <td class="text-center"><span class="bdg bdg-<?= $r['status'] ?>"><?= $R::STATUS[$r['status']] ?></span></td>
                        <td class="text-center">
                            <div class="dropdown pp-gear">
                                <button type="button" class="btn btn-default btn-sm" data-toggle="dropdown" title="Aksi" aria-label="Aksi <?= html_escape($r['no_doc']) ?>"><i class="fa fa-cog"></i> <i class="fa fa-caret-down"></i></button>
                                <ul class="dropdown-menu dropdown-menu-right">
                                    <?php if ($r['status'] === 'PENDING'): ?><li><a href="<?= site_url('pembatalan_invoice/view/' . $r['id'] . '?dari=approval') ?>"><i class="fa fa-gavel"></i> Review (Approve / Tolak)</a></li><?php endif ?>
                                    <li><a href="<?= site_url('pembatalan_invoice/view/' . $r['id'] . '?dari=approval&mode=view') ?>"><i class="fa fa-eye"></i> Lihat Detail</a></li>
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
