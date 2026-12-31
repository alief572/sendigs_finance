<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php'; ?>
<link rel="stylesheet" href="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.css') ?>">
<?php $this->load->view('metode_pembelian/rfq/_assets') ?>
<div class="box">
    <div class="box-header"><div class="text-muted" style="font-size:12.5px">RFQ yang <b>penawarannya sudah ditutup</b> di menu RFQ. Buka untuk melihat <b>tabel perbandingan</b>, pilih pemenang per item, ajukan <b>Approval Pemilihan</b>, lalu <b>Create PO</b> setelah disetujui.</div></div>
    <div class="box-body table-responsive">
        <table class="table table-bordered table-striped" id="cmpT">
            <thead class="bg-blue"><tr><th class="text-center">No</th><th>No RFQ</th><th>PR</th><th>Item</th><th class="text-center">Penawaran masuk</th><th>Termurah</th><th>Pemenang</th><th>Status</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $i => $r):
                $quotes = array_filter($r['suppliers'], function ($s) { return $s['status'] === 'dicatat'; });
                uasort($quotes, function ($a, $b) { return $a['total']['total'] <=> $b['total']['total']; });
                $low = reset($quotes);
                $menang = Rfq_model::winners($r, Rfq_model::picks($r, 'id_menang') ?: Rfq_model::picks($r, 'id_usul')); ?>
                <tr>
                    <td class="text-center"><?= $i + 1 ?></td>
                    <td><b><?= html_escape($r['no_rfq']) ?></b><span class="t-sub">ditutup <?= rfq_tgl($r['closed_at']) ?></span></td>
                    <td><?= implode('<br>', array_map('html_escape', array_unique(array_column($r['items'], 'no_pr')))) ?></td>
                    <td><?= implode('<br>', array_map('html_escape', array_column($r['items'], 'nm_item'))) ?></td>
                    <td class="text-center"><?= count($quotes) ?> / <?= count($r['suppliers']) ?></td>
                    <td><?= $low ? html_escape($low['nama']) . '<span class="t-sub">' . rfq_nf($low['total']['total']) . '</span>' : '-' ?></td>
                    <td><?= $menang ? implode('<br>', array_map(function ($g) use ($menang) { return html_escape($g['supplier']['nama']) . (count($menang) > 1 ? ' (' . count($g['items']) . ' item)' : ''); }, $menang)) : '<span class="text-muted">-</span>' ?></td>
                    <td><?= rfq_badge($r['status']) ?><?php foreach ($r['suppliers'] as $s) if ($s['po_no']) echo '<span class="t-sub">' . rfq_po($s) . '</span>' ?></td>
                    <td class="text-center"><a class="btn btn-sm btn-primary" href="<?= site_url('metode_pembelian/rfq_banding/view/' . $r['id']) ?>"><i class="fa fa-balance-scale"></i> <?= in_array($r['status'], array('perbandingan', 'ditolak'), true) ? 'Bandingkan &amp; pilih' : ($r['status'] === 'disetujui' && has_permission('Purchase_Order.Add') ? 'Create PO' : 'Lihat') ?></a></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
</div>
<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>
<script>$(function() { $('#cmpT').DataTable({order: [], pageLength: 25, autoWidth: false, language: {emptyTable: 'Belum ada RFQ yang penawarannya ditutup.'}}); });</script>
