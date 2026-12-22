<?php
$company = array_column($list_company, 'nm_company', 'id');
$basic = [
    'Nama Asset' => $asset['nm_asset'], 'Kode' => $asset['kd_asset'],
    'Kategori' => $asset['nm_category'], 'Qty' => $asset['qty'],
    'Department' => $department, 'Company' => $company[$asset['id_company']] ?? $asset['nm_company'],
    'Tanggal Perolehan' => $asset['tgl_perolehan']
];
$specifications = [];
foreach (Asset_details::TEXT_FIELDS as $key => $label) {
    $specifications[$label] = $asset[$key] ?? '';
}
$money = function ($amount) {
    return 'Rp ' . number_format((float)$amount, 2, ',', '.');
};
$tests = (int)($asset['utilitas_per_hari'] ?? 0);
$days = (int)($asset['hari_per_tahun'] ?? 250);
$years = (int)$asset['depresiasi'];
$percent = (float)($asset['disposal_persen'] ?? 0);
$residual = Asset_depreciation::residual($asset['nilai_asset'], $percent);
$usage = [
    'Nilai Asset' => $money($asset['nilai_asset']),
    'Jangka Waktu' => $years . ' Tahun',
    'Utilitas per Hari' => $tests . ' Tes',
    'Hari per Tahun' => $days . ' Hari',
    'Disposal Value (%)' => number_format($percent, 2, ',', '.') . '%',
    'Disposal Value (Rp)' => $money($residual),
    'Dasar Penyusutan' => $money($asset['nilai_asset'] - $residual),
    'Target Utilitas Lifetime' => number_format($tests * $days * $years, 0, ',', '.') . ' Tes',
    'Depresiasi per Bulan' => $money($asset['value'])
];
?>
<?php foreach (['umum'=>$basic, 'spesifikasi'=>$specifications, 'keuangan'=>$usage] as $tab=>$fields): ?>
<section class="tab-pane <?= $tab === 'umum' ? 'active' : '' ?>" id="<?= $tab ?>" role="tabpanel">
    <?php foreach (array_chunk($fields, 2, true) as $pair): ?>
    <div class="row">
        <?php foreach ($pair as $label => $value): ?>
        <dl class="col-sm-6">
            <dt class="text-muted"><?= html_escape($label) ?></dt>
            <dd><?= trim((string)$value) === '' ? '-' : nl2br(html_escape((string)$value)) ?></dd>
        </dl>
        <?php endforeach ?>
    </div>
    <?php endforeach ?>
    <?php if ($tab === 'keuangan' && isset($report)) require __DIR__.'/asset_history.php'; ?>
</section>
<?php endforeach ?>
