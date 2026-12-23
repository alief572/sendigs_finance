<?php
$editing = !empty($asset);
$back = site_url('asset').'?period='.$period;
$titleForm = $editing ? 'Edit Aset' : 'Tambah Aset';
$valueOf = function ($key, $default = '') use ($asset) {
    return html_escape((string)($asset[$key] ?? $default));
};
$options = function ($items, $selected) {
    echo '<option value="">Pilih opsi</option>';
    foreach ($items as $key => $label) {
        echo '<option value="'.html_escape((string)$key).'" '.((string)$key === (string)$selected ? 'selected' : '').'>'.html_escape($label).'</option>';
    }
};
$locations = [];
foreach ($departments as $dept) $locations[$dept['id']] = $dept['nm_dept'].' - '.$dept['nm_comp'];
$years = [];
for ($y = 1; $y <= 20; $y++) $years[$y] = $y.' tahun';
?>
<link rel="stylesheet" href="<?= base_url('assets/css/asset-form.css') ?>">
<form id="asset-form" method="post" action="<?= site_url($editing ? 'asset/edit' : 'asset/saved') ?>"
    data-back="<?= html_escape($back) ?>" data-months="<?= (int)($posted['months'] ?? 0) ?>" data-posted="<?= (int)($posted['amount'] ?? 0) ?>">
    <nav><a href="<?= html_escape($back) ?>">Daftar Aset</a> &nbsp; › &nbsp; <?= $titleForm ?></nav>
    <h2><?= $titleForm ?></h2>
    <?php if ($editing): ?>
        <input type="hidden" name="id" value="<?= (int)$asset['id'] ?>">
        <input type="hidden" name="helpa" value="N">
        <div class="af-group">
            <label><input type="checkbox" id="af-group"> Ubah semua unit dalam grup</label>
            <small>Aktifkan untuk mengubah nama, kategori, jumlah unit, nilai aset, atau jangka waktu. Semua data form akan diterapkan ke setiap unit.</small>
        </div>
    <?php endif ?>
    <div class="af-pair">
        <section>
            <header>Informasi Dasar<small>Identitas dan lokasi aset</small></header>
            <div class="af-fields">
                <label>Nama Aset <b>*</b><input name="nm_asset" data-group required pattern=".*\S.*" value="<?= $valueOf('nm_asset') ?>"></label>
                <label>Kode Aset<input readonly value="<?= $valueOf('kd_asset', 'Otomatis saat disimpan') ?>"></label>
                <?php foreach (['merk','no_seri','rentang_ukur','resolusi','lokasi_fisik'] as $key): ?>
                    <label><?= Asset_details::TEXT_FIELDS[$key] ?>
                        <?php if (in_array($key, ['rentang_ukur','resolusi'], true)): ?>
                            <textarea rows="2" name="<?= $key ?>" maxlength="<?= Asset_details::limit($key) ?>"><?= $valueOf($key) ?></textarea>
                        <?php else: ?>
                            <input name="<?= $key ?>" maxlength="150" value="<?= $valueOf($key) ?>">
                        <?php endif ?>
                    </label>
                <?php endforeach ?>
                <label>Tanggal Perolehan <b>*</b><input type="date" name="tanggal" value="<?= $valueOf('tgl_perolehan') ?>" <?= $editing ? 'readonly' : 'required' ?>></label>
                <label>Analis Default / Operator<input name="operator_default" maxlength="150" value="<?= $valueOf('operator_default') ?>"></label>
                <label>Kategori <b>*</b><select name="category" required data-group><?php $options(array_column($categories,'nm_category','id'), $asset['category'] ?? '') ?></select></label>
                <label>Perusahaan <b>*</b><select name="company_asset" required><?php $options(array_column($companies,'nm_company','id'), $asset['id_company'] ?? '') ?></select></label>
                <label>Departemen<select name="lokasi_asset"><?php $options($locations, $asset['lokasi_asset'] ?? '') ?></select></label>
                <label>Jumlah Unit <b>*</b><input type="number" data-group name="qty" min="1" max="99" required value="<?= $valueOf('qty',1) ?>"></label>
                <?php foreach (['deskripsi_alat','keterangan'] as $key): ?>
                    <label class="af-wide"><?= Asset_details::TEXT_FIELDS[$key] ?>
                        <textarea rows="2" name="<?= $key ?>" maxlength="<?= Asset_details::limit($key) ?>"><?= $valueOf($key) ?></textarea>
                    </label>
                <?php endforeach ?>
            </div>
        </section>
        <section>
            <header>Depresiasi &amp; Nilai Aset<small>Nilai buku dan penyusutan per unit</small></header>
            <div class="af-fields">
                <label>Nilai Aset <b>*</b><span class="af-money"><input name="nilai_asset" inputmode="numeric" data-money data-group required value="<?= $editing ? (int)$asset['nilai_asset'] : '' ?>"></span></label>
                <label>Jangka Waktu Penyusutan <b>*</b><select name="depresiasi" data-group required><?php $options($years, $asset['depresiasi'] ?? '') ?></select></label>
                <label>Disposal Value (%)<input type="number" name="disposal_persen" min="0" max="100" step="0.01" required value="<?= $valueOf('disposal_persen',0) ?>"></label>
                <label>Disposal Value (Rp)<span class="af-money"><input readonly id="af-residual"></span></label>
                <label>Dasar Penyusutan<span class="af-money"><input readonly id="af-base"></span></label>
                <label>Penyusutan per Bulan<span class="af-money"><input readonly id="af-monthly"></span></label>
            </div>
        </section>
    </div>
    <?php if ($hasPlan): ?>
        <input type="hidden" name="rencana_operasional" value="<?= $valueOf('rencana_operasional') ?>">
    <?php else: ?>
        <div class="alert alert-warning">Jadwal dan bahan belum aktif. Terapkan migrasi asset_operational_plan.sql terlebih dahulu.</div>
    <?php endif ?>
    <?php foreach (['perawatan'=>'Jadwal Perawatan','kalibrasi'=>'Jadwal Rekalibrasi','bahan'=>'Consumables &amp; APD'] as $key=>$heading): ?>
        <details open data-section="<?= $key ?>">
            <summary><?= $heading ?></summary>
            <fieldset <?= $hasPlan ? '' : 'disabled' ?>>
                <div class="af-scroll">
                    <table>
                        <thead><tr>
                            <?php foreach (Asset_details::PLAN_FIELDS[$key] as $field): ?>
                                <th><?= ucfirst($field).($field === 'jenis' ? ' '.ucfirst($key) : '') ?><?= $field === 'fungsi' ? '' : ' <b>*</b>' ?></th>
                            <?php endforeach ?>
                            <th></th>
                        </tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
                <template>
                    <tr>
                        <?php foreach (Asset_details::PLAN_FIELDS[$key] as $field): ?>
                            <td>
                            <?php if ($field === 'tipe'): ?>
                                <select data-key="tipe" aria-label="Tipe" required><option value="">Pilih tipe</option><option>Consumable</option><option>APD</option></select>
                            <?php else: ?>
                                <?php if ($field === 'biaya'): ?><span class="af-money"><?php endif ?>
                                <input data-key="<?= $field ?>" aria-label="<?= ucfirst($field) ?>" maxlength="150" <?= $field === 'fungsi' ? '' : 'required' ?>
                                    <?= $field === 'tahun' ? 'type="number" min="1000" max="9999"' : '' ?>
                                    <?= $field === 'tanggal' ? 'type="date" min="1000-01-01" max="9999-12-31"' : '' ?>
                                    <?= $field === 'biaya' ? 'data-money inputmode="numeric"' : '' ?>>
                                <?php if ($field === 'biaya'): ?></span><?php endif ?>
                            <?php endif ?>
                            </td>
                        <?php endforeach ?>
                        <td><button type="button" class="af-remove" aria-label="Hapus baris"><i class="fa fa-trash-o"></i></button></td>
                    </tr>
                </template>
                <button type="button" class="af-add">+ Tambah <?= $key === 'bahan' ? 'bahan terkait' : $key ?></button>
            </fieldset>
        </details>
    <?php endforeach ?>
    <div class="af-pair">
        <section>
            <header>Target Utilitas<small>Target pemakaian alat selama masa manfaat</small></header>
            <div class="af-fields">
                <label>Utilitas per Hari (Tes)<input type="number" min="0" max="4294967295" required name="utilitas_per_hari" value="<?= $valueOf('utilitas_per_hari',1) ?>"></label>
                <label>Hari Kerja per Tahun<input type="number" min="0" max="366" required name="hari_per_tahun" value="<?= $valueOf('hari_per_tahun',250) ?>"></label>
                <label class="af-wide">Total Target Tes<input readonly id="af-target"><small>Tes per hari × hari kerja per tahun × masa manfaat</small></label>
            </div>
        </section>
        <section>
            <header>Ringkasan Biaya</header>
            <div class="af-fields">
                <label class="af-wide">Estimasi Biaya per Tes<span class="af-money"><input readonly id="af-estimate"></span>
                    <small>Dasar penyusutan ditambah biaya perawatan dan kalibrasi, dibagi total target tes.</small>
                </label>
            </div>
        </section>
    </div>
    <footer>
        <button type="submit" class="af-save"><?= $editing ? 'Simpan perubahan' : 'Simpan' ?></button>
        <?php if (!$editing): ?><button type="submit" id="af-again">Simpan &amp; tambah lagi</button><?php endif ?>
        <a href="<?= html_escape($back) ?>">Batal</a>
        <span role="alert" id="af-error"></span>
    </footer>
</form>
<script src="<?= base_url('assets/js/asset/form.js') ?>"></script>
