<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php'; ?>
<link rel="stylesheet" href="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.css') ?>">
<?php $this->load->view('metode_pembelian/rfq/_assets') ?>
<div class="box">
    <div class="box-header">
        <div class="pull-left text-muted" style="max-width:80%;font-size:12.5px">PR dengan <b>metode pembelian PO</b> wajib lewat RFQ sebelum PO. Di menu ini: buat RFQ → kirim ke supplier → <b>catat harga yang dibalas supplier</b> → <b>tutup penawaran</b>. Perbandingan dan pemilihan lanjut di menu <b>Perbandingan Penawaran</b>.</div>
        <?php if ($can_add): ?><a class="btn btn-success btn-sm pull-right" href="<?= site_url('metode_pembelian/rfq_penawaran/add') ?>"><i class="fa fa-plus"></i> Buat RFQ</a><?php endif ?>
    </div>
    <div class="box-body table-responsive">
        <table class="table table-bordered table-striped" id="rfqT">
            <thead class="bg-blue"><tr><th class="text-center">No</th><th>No RFQ</th><th>Tanggal</th><th>PR</th><th>Item</th><th class="text-center">Supplier diundang</th><th class="text-center">Penawaran masuk</th><th>Pemenang</th><th>Status</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $i => $r):
                $masuk = count(array_filter($r['suppliers'], function ($s) { return $s['status'] === 'dicatat'; }));
                $tidak = count(array_filter($r['suppliers'], function ($s) { return $s['status'] === 'tidak'; }));
                $menang = Rfq_model::winners($r, Rfq_model::picks($r, 'id_menang') ?: Rfq_model::picks($r, 'id_usul')); ?>
                <tr>
                    <td class="text-center"><?= $i + 1 ?></td>
                    <td><b><?= html_escape($r['no_rfq']) ?></b></td>
                    <td data-order="<?= $r['tanggal'] ?>"><?= rfq_tgl($r['tanggal']) ?></td>
                    <td><?= implode('<br>', array_map('html_escape', array_unique(array_column($r['items'], 'no_pr')))) ?></td>
                    <td><?= implode('<br>', array_map('html_escape', array_column($r['items'], 'nm_item'))) ?></td>
                    <td class="text-center"><?= count($r['suppliers']) ?></td>
                    <td class="text-center"><?= $masuk ?> / <?= count($r['suppliers']) ?><?php if ($tidak): ?><span class="t-sub"><?= $tidak ?> tidak menawar</span><?php endif ?></td>
                    <td><?= $menang ? implode('<br>', array_map(function ($g) { return html_escape($g['supplier']['nama']); }, $menang)) : '<span class="text-muted">-</span>' ?></td>
                    <td><?= rfq_badge($r['status']) ?></td>
                    <td class="text-center"><a class="btn btn-sm btn-primary" href="<?= site_url('metode_pembelian/rfq_penawaran/view/' . $r['id']) ?>"><i class="fa fa-folder-open-o"></i> Buka</a></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
</div>
<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>
<script>$(function() { $('#rfqT').DataTable({order: [], pageLength: 25, autoWidth: false, language: {emptyTable: 'Belum ada RFQ.'}}); });</script>
