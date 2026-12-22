<?php
$detail = $mode === 'detail';
$editing = $mode === 'edit';
$back = site_url('asset') . '?period=' . $period;
$tabs = [
    'umum'=>['Informasi Umum','info-circle'],
    'spesifikasi'=>['Spesifikasi','list-ul'],
    'perawatan'=>['Perawatan','calendar-check-o'],
    'perbaikan'=>['Perbaikan','wrench'],
    'keuangan'=>['Informasi Keuangan','line-chart'],
    'dokumen'=>['Dokumen','folder-open-o']
];
?>
<style>
#asset-page {color:#243b53; overflow-wrap:anywhere}
#asset-page .box-header, #asset-page .box-footer {display:flex; align-items:center; flex-wrap:wrap; gap:10px; padding:16px}
#asset-page .asset-title {flex:1; min-width:180px}
#asset-page .asset-tabs {display:flex; flex-wrap:wrap; background:#f5f8fa}
#asset-page .asset-tabs a {color:#456; border-radius:0; border:0; padding:14px}
#asset-page .asset-tabs .active a {color:#1672a4; box-shadow:inset 0 -3px #3c8dbc; font-weight:bold}
#asset-page .asset-tabs i {margin-right:6px}
#asset-page .tab-content {padding:24px 18px}
#asset-page .asset-empty {text-align:center; padding:48px 0; color:#607789}
#asset-page .asset-empty i {display:block; margin-bottom:12px}
#asset-page .box-footer {justify-content:flex-end}
#asset-page dt {margin-bottom:5px}
@media(max-width:650px){#asset-page .asset-tabs li {width:50%} #asset-page .asset-tabs a {padding:10px 6px} #asset-page .form-control {margin-bottom:10px}}
</style>
<div class="box box-primary" id="asset-page">
    <div class="box-header with-border">
        <div class="asset-title">
            <h3 class="box-title"><?= $asset ? html_escape($asset['nm_asset']) : 'Aset Baru' ?></h3>
            <?php if ($asset): ?><div class="text-muted"><?= html_escape($asset['kd_asset']) ?></div><?php endif ?>
        </div>
        <a class="btn btn-default" id="asset-back" href="<?= html_escape($back) ?>"><i class="fa fa-arrow-left"></i> Kembali ke daftar</a>
        <?php if ($detail && has_permission('Assets.Manage')): ?>
            <a class="btn btn-primary" href="<?= html_escape(site_url('asset/update/'.$asset['id']).'?period='.$period) ?>"><i class="fa fa-pencil"></i> Edit Aset</a>
        <?php endif ?>
    </div>
    <ul class="nav nav-tabs asset-tabs" role="tablist">
        <?php foreach ($tabs as $key=>[$label,$icon]): ?>
        <li class="<?= $key === 'umum' ? 'active' : '' ?>" role="presentation">
            <a href="#<?= $key ?>" role="tab" data-toggle="tab"><i class="fa fa-<?= $icon ?>"></i><?= $label ?></a>
        </li>
        <?php endforeach ?>
    </ul>
    <?php if (!$detail): ?>
    <form id="asset-form" method="post" action="<?= site_url($editing ? 'asset/edit' : 'asset/saved') ?>" novalidate>
        <?php if ($editing): ?>
        <div class="box-header with-border">
            <input type="hidden" name="id" value="<?= (int)$asset['id'] ?>">
            <input type="hidden" name="helpa" value="N">
            <label><input type="checkbox" id="asset-group"> Ubah semua unit dalam grup ini</label>
            <span class="text-muted">Aktifkan untuk mengubah nama, kategori, jumlah, nilai aset, atau jangka waktu.</span>
        </div>
        <?php endif ?>
    <?php endif ?>
    <div class="tab-content">
        <?php require __DIR__.($detail ? '/modal_view.php' : '/asset_fields.php'); ?>
        <?php require __DIR__.'/asset_service_history.php'; ?>
        <section class="tab-pane" id="dokumen" role="tabpanel">
            <div class="asset-empty"><i class="fa fa-folder-open-o fa-2x"></i>Belum ada dokumen untuk aset ini.</div>
        </section>
    </div>
    <?php if (!$detail): ?>
        <div class="box-footer">
            <a href="<?= html_escape($back) ?>" class="btn btn-default">Batal</a>
            <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> <?= $editing ? 'Simpan Perubahan' : 'Simpan Aset' ?></button>
        </div>
    </form>
    <?php endif ?>
</div>
<script>
$(function () {
    var tabs = $('#asset-page .asset-tabs a');
    function showTab(hash) {
        tabs.filter(function () { return this.hash === hash; }).tab('show');
    }
    showTab(window.location.hash);
    var form = document.getElementById('asset-form');
    if (!form) return;
    $(form).find('select').select2({width:'100%'});
    var fields = $(form).find('[data-group]');
    $('#asset-group').on('change', function () {
        form.elements.helpa.value = this.checked ? 'Y' : 'N';
        fields.prop('disabled', !this.checked);
        if (!this.checked) {
            fields.each(function () { this.value = this.dataset.group; }).trigger('change');
        }
    }).trigger('change');

    $(form).on('submit', function (event) {
        event.preventDefault();
        var button = $(form).find(':submit');
        if (button.prop('disabled')) return;
        var invalid = form.querySelector(':invalid');
        if (invalid) {
            showTab('#' + $(invalid).closest('.tab-pane').attr('id'));
            if ($(invalid).hasClass('select2-hidden-accessible')) {
                $(invalid).select2('open');
            } else {
                invalid.reportValidity();
            }
            return;
        }
        var message = $('#asset-group').is(':checked') ? 'Simpan perubahan untuk semua unit dalam grup ini?' : 'Simpan data aset ini?';
        if (!window.confirm(message)) return;
        button.prop('disabled', true);
        $.post(form.action, $(form).serialize(), null, 'json').done(function (response) {
            if (response && response.status == 1) {
                window.location.assign(document.getElementById('asset-back').href);
                return;
            }
            button.prop('disabled', false);
            swal('Gagal menyimpan', (response && response.pesan) || 'Periksa kembali data aset.', 'warning');
        }).fail(function () {
            button.prop('disabled', false);
            swal('Gagal menyimpan', 'Periksa koneksi dan coba lagi.', 'error');
        });
    });
});
</script>
