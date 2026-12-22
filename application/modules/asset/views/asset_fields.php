<?php
$groupField = function ($key) use ($asset) {
    return $asset ? 'disabled data-group="'.html_escape((string)$asset[$key]).'"' : '';
};
$options = function ($items, $selected, $placeholder) {
    echo '<option value="">'.html_escape($placeholder).'</option>';
    if ($selected && !isset($items[$selected])) $items[$selected] = $selected;
    foreach ($items as $id=>$name) {
        $active = (string)$id === (string)$selected ? ' selected' : '';
        echo '<option value="'.html_escape((string)$id).'"'.$active.'>'.html_escape((string)$name).'</option>';
    }
};
$departments = [];
foreach ($list_dept as $dept) {
    $departments[$dept['id']] = $dept['nm_dept'].' - '.$dept['nm_comp'];
}
$years = [];
for ($year=1; $year<=20; $year++) $years[$year] = $year.' Tahun';
?>
<section id="umum" class="tab-pane active" role="tabpanel">
    <div class="row">
        <div class="form-group col-sm-6">
            <label for="nm_asset">Nama Aset *</label>
            <input class="form-control" name="nm_asset" id="nm_asset" required pattern=".*\S.*" value="<?= html_escape($asset['nm_asset'] ?? '') ?>" <?= $groupField('nm_asset') ?>>
        </div>
        <div class="form-group col-sm-6">
            <label for="category">Kategori *</label>
            <select class="form-control" name="category" id="category" required <?= $groupField('category') ?>>
                <?php $options(array_column($list_catg,'nm_category','id'), $asset['category'] ?? '', 'Pilih kategori'); ?>
            </select>
        </div>
    </div>
    <div class="row">
        <div class="form-group col-sm-6">
            <label for="company_asset">Perusahaan *</label>
            <select class="form-control" name="company_asset" id="company_asset" required>
                <?php $options(array_column($list_company,'nm_company','id'), $asset['id_company'] ?? '', 'Pilih perusahaan'); ?>
            </select>
        </div>
        <div class="form-group col-sm-6">
            <label for="lokasi_asset">Departemen</label>
            <select class="form-control" name="lokasi_asset" id="lokasi_asset">
                <?php $options($departments, $asset['lokasi_asset'] ?? '', 'Pilih departemen'); ?>
            </select>
        </div>
    </div>
    <div class="row">
        <div class="form-group col-sm-6">
            <label for="qty">Jumlah Unit *</label>
            <input class="form-control" type="number" min="1" max="99" id="qty" name="qty" required value="<?= (int)($asset['qty'] ?? 1) ?>" <?= $groupField('qty') ?>>
        </div>
        <div class="form-group col-sm-6">
            <label for="tanggal">Tanggal Perolehan *</label>
            <input class="form-control" type="date" id="tanggal" name="tanggal" value="<?= html_escape($asset['tgl_perolehan'] ?? '') ?>" <?= $editing ? 'readonly' : 'required' ?>>
        </div>
    </div>
</section>
<section id="spesifikasi" class="tab-pane" role="tabpanel">
    <?php require __DIR__.'/asset_info.php'; ?>
</section>
<section id="keuangan" class="tab-pane" role="tabpanel">
    <div class="form-group row">
        <label class="col-sm-2" for="nilai_asset">Nilai Aset per Unit (Rp) *</label>
        <div class="col-sm-4">
            <input class="form-control" type="number" min="1" max="999999999999" id="nilai_asset" name="nilai_asset" required value="<?= html_escape($asset['nilai_asset'] ?? '') ?>" <?= $groupField('nilai_asset') ?>>
        </div>
        <label class="col-sm-2" for="depresiasi">Jangka Waktu *</label>
        <div class="col-sm-4">
            <select class="form-control" name="depresiasi" id="depresiasi" required <?= $groupField('depresiasi') ?>>
                <?php $options($years, $asset['depresiasi'] ?? '', 'Pilih jangka waktu'); ?>
            </select>
        </div>
    </div>
    <div class="form-group row">
        <label class="col-sm-2" for="value">Depresiasi per Bulan (Rp)</label>
        <div class="col-sm-4"><input class="form-control" id="value" readonly></div>
    </div>
    <?php require __DIR__.'/asset_usage.php'; ?>
</section>
