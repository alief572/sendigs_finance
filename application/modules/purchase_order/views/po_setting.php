<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div class="box box-primary">
    <form class="box-body" id="coaForm">
        <p class="text-muted">Akun debit jurnal Incoming PO menurut jenis PR. Incoming ditolak bila akun jenisnya belum diisi. PR Departemen tidak diatur di sini: akunnya mengikuti COA tiap item di PR.</p>
        <?php foreach ($jenis as $key => $label): ?>
            <div class="form-group"><label><?= $label ?></label>
                <select class="form-control select2" name="coa[<?= $key ?>]" style="width:100%" <?= $can_manage ? '' : 'disabled' ?>>
                    <option value="">- belum diisi -</option>
                    <?php $ada = (string)($setting[$key] ?? ''); if ($ada !== '' && !isset($coa[$ada])): ?><option value="<?= html_escape($ada) ?>" selected><?= html_escape($ada) ?> (tidak ada di master COA)</option><?php endif ?>
                    <?php foreach ($coa as $no => $nama): ?><option value="<?= html_escape($no) ?>" <?= (string)($setting[$key] ?? '') === (string)$no ? 'selected' : '' ?>><?= html_escape($no . ' · ' . $nama) ?></option><?php endforeach ?>
                </select></div>
        <?php endforeach ?>
        <?php if ($can_manage): ?><button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-save"></i> Simpan</button><?php endif ?>
    </form>
</div>
<script>
$(function() {
    if ($.fn.select2) $('#coaForm .select2').select2();
    $('#coaForm').on('submit', function(e) {
        e.preventDefault();
        $.post('<?= site_url('purchase_order/po_setting/save') ?>', $(this).serialize(), null, 'json')
            .done(function(r) { swal('Sukses', r.msg, 'success'); })
            .fail(function(x) { swal('Warning', (x.responseJSON && x.responseJSON.msg) || 'Proses gagal.', 'error'); });
    });
});
</script>
