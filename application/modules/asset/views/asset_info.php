<?php if ($asset): ?>
<div class="form-group row">
    <label class="col-sm-2">Kode Asset</label>
    <div class="col-sm-4 form-control-static"><?= html_escape($asset['kd_asset']) ?></div>
    <label class="col-sm-2">Tanggal Perolehan</label>
    <div class="col-sm-4 form-control-static"><?= html_escape($asset['tgl_perolehan'] ?: '-') ?></div>
</div>
<?php endif ?>
<?php foreach (array_chunk(Asset_details::TEXT_FIELDS, 2, true) as $pair): ?>
<div class="form-group row">
    <?php foreach ($pair as $key => $label):
        $limit = Asset_details::limit($key);
        $value = html_escape($asset[$key] ?? '');
    ?>
    <label class="col-sm-2" for="<?= $key ?>"><?= $label ?></label>
    <div class="col-sm-4">
        <?php if ($limit > 150): ?>
            <textarea class="form-control" rows="2" id="<?= $key ?>" name="<?= $key ?>" maxlength="<?= $limit ?>"><?= $value ?></textarea>
        <?php else: ?>
            <input class="form-control" id="<?= $key ?>" name="<?= $key ?>" maxlength="<?= $limit ?>" value="<?= $value ?>">
        <?php endif ?>
    </div>
    <?php endforeach ?>
</div>
<?php endforeach ?>
