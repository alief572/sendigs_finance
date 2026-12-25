<?php defined('BASEPATH') || exit('No direct script access allowed');
$h = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }; ?>
<link rel="stylesheet" href="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/activity-log.css') ?>">
<div class="activity-log" id="activity-log" data-url="<?= $h(site_url('activity_log')) ?>"
     data-from="<?= $h($date_from) ?>" data-to="<?= $h($date_to) ?>" data-ref="<?= $h($ref) ?>">
    <div class="alert alert-info">Catatan lama Audit Trail, dan modul yang belum pindah ke Activity Log, ada di pilihan <b>Log lama</b>.</div>
    <div id="al-error" class="alert alert-danger" role="alert" hidden></div>
    <div class="box box-primary"><div class="box-body">
        <div class="al-ref" id="al-ref" hidden><span>Riwayat dokumen <b id="al-ref-no"></b>, termasuk dokumen lain yang memuatnya.</span><button type="button" class="btn btn-default btn-sm" id="al-ref-all">Tampilkan semua</button></div>
        <div class="al-filters">
            <?php foreach (array('module' => array('Modul', 'Semua modul', $modules), 'action' => array('Aksi', 'Semua aksi', $actions), 'user' => array('Pengguna', 'Semua pengguna', $users)) as $name => $select): ?>
                <label><?= $select[0] ?><select class="form-control input-sm" id="al-<?= $name ?>"><option value=""><?= $select[1] ?></option>
                    <?php foreach ($select[2] as $value): ?><option value="<?= $h($value) ?>"><?= $h($name === 'module' ? Activity_log_model::module_label($value) : $value) ?></option><?php endforeach; ?>
                </select></label>
            <?php endforeach; ?>
            <label>Dari<input type="date" class="form-control input-sm" id="al-from" value="<?= $h($date_from) ?>"></label>
            <label>Sampai<input type="date" class="form-control input-sm" id="al-to" value="<?= $h($date_to) ?>"></label>
        </div>
        <div class="al-bar">
            <input type="search" class="form-control input-sm al-search" id="al-search" maxlength="200" aria-label="Cari" placeholder="Cari nomor dokumen, keterangan, atau pengguna (Enter)">
            <label class="al-check"><input type="checkbox" id="al-login"> Login / logout</label>
            <label class="al-check"><input type="checkbox" id="al-failed"> Aksi gagal</label>
            <label class="al-check"><input type="checkbox" id="al-legacy"> Log lama</label>
            <button type="button" class="btn btn-default btn-sm" id="al-reset">Reset filter</button>
            <button type="button" class="btn btn-success btn-sm" id="al-export"><i class="fa fa-download"></i> Export CSV</button>
        </div>
        <div class="al-table"><table id="al-table" class="table table-bordered table-striped" width="100%">
            <thead><tr><th>No</th><th>Waktu</th><th>Pengguna</th><th>Modul</th><th>Aksi</th><th>Dokumen</th><th>Perubahan</th><th>Action</th></tr></thead>
        </table></div>
    </div></div>
</div>
<div class="modal fade activity-log-detail" id="al-detail" tabindex="-1" role="dialog" aria-labelledby="al-detail-title">
    <div class="modal-dialog modal-lg" role="document"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button><h4 class="modal-title" id="al-detail-title">Detail aktivitas</h4></div>
        <div class="modal-body"><p id="al-detail-state" role="status">Memuat detail...</p><div id="al-detail-content" hidden>
            <dl class="al-meta">
                <?php foreach (array('created_at' => 'Waktu (WIB)', 'username' => 'Pengguna', 'module_label' => 'Modul', 'action' => 'Aksi') as $field => $label): ?>
                    <div><dt><?= $label ?></dt><dd data-field="<?= $field ?>"></dd></div>
                <?php endforeach; ?>
            </dl>
            <p data-field="message"></p>
            <div id="al-docs" hidden><b>Dokumen terkait</b><br></div>
            <p class="text-muted" id="al-nochange" hidden></p>
            <table class="table table-bordered al-diff" id="al-diff" hidden><thead><tr><th>Field</th><th>Sebelum</th><th>Sesudah</th></tr></thead><tbody></tbody></table>
            <details class="al-tech"><summary>Info teknis</summary>
                <dl class="al-meta">
                    <?php foreach (array('status_label' => 'Status', 'methode' => 'Endpoint', 'ip_address' => 'Alamat IP', 'platform' => 'Platform') as $field => $label): ?>
                        <div><dt><?= $label ?></dt><dd data-field="<?= $field ?>"></dd></div>
                    <?php endforeach; ?>
                </dl>
                <?php foreach (array('data' => 'Data', 'sql' => 'SQL', 'agent' => 'User Agent') as $field => $label): ?>
                    <h5><?= $label ?></h5><pre data-field="<?= $field ?>"></pre>
                <?php endforeach; ?>
            </details>
        </div></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Tutup</button></div>
    </div></div>
</div>
<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>
<script src="<?= base_url('assets/js/activity-log.js') ?>"></script>
