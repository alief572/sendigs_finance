<div class="form-group row">
    <label class="col-sm-2" for="utilitas_per_hari">Utilitas per Hari (Tes)</label>
    <div class="col-sm-4">
        <input class="form-control" type="number" min="0" max="4294967295" required id="utilitas_per_hari" name="utilitas_per_hari" value="<?= (int)($asset['utilitas_per_hari'] ?? 0) ?>">
    </div>
    <label class="col-sm-2" for="hari_per_tahun">Hari per Tahun</label>
    <div class="col-sm-4">
        <input class="form-control" type="number" min="0" max="366" required id="hari_per_tahun" name="hari_per_tahun" value="<?= (int)($asset['hari_per_tahun'] ?? 250) ?>">
    </div>
</div>
<div class="form-group row">
    <label class="col-sm-2" for="disposal_persen">Disposal Value (%)</label>
    <div class="col-sm-4">
        <input class="form-control" type="number" min="0" max="100" step="0.01" required id="disposal_persen" name="disposal_persen" value="<?= (float)($asset['disposal_persen'] ?? 0) ?>">
    </div>
    <label class="col-sm-2" for="disposal_rp">Disposal Value (Rp)</label>
    <div class="col-sm-4">
        <input class="form-control" id="disposal_rp" readonly>
    </div>
</div>
<div class="form-group row">
    <label class="col-sm-2" for="target_utilitas">Target Utilitas Lifetime (Tes)</label>
    <div class="col-sm-4">
        <input class="form-control" id="target_utilitas" readonly>
    </div>
</div>
<div class="form-group row">
    <label class="col-sm-2" for="dasar_susut">Dasar Penyusutan (Rp)</label>
    <div class="col-sm-4"><input class="form-control" id="dasar_susut" readonly></div>
    <div class="col-sm-6 help-block">Per unit, dibulatkan ke rupiah penuh. Selisih pembulatan disesuaikan di akhir jadwal.</div>
</div>
<script>
(function () {
    function updateUsage() {
        var cost = Number($('#nilai_asset').val().replace(/,/g, '')) || 0;
        var percent = Number($('#disposal_persen').val());
        var target = $('#utilitas_per_hari').val() * $('#hari_per_tahun').val() * $('#depresiasi').val();
        var residual = Math.round(cost * Math.round(percent * 100) / 10000);
        var months = Number($('#depresiasi').val()) * 12 - <?= (int)($posted['months'] ?? 0) ?>;
        var remaining = cost - residual - <?= (int)($posted['amount'] ?? 0) ?>;
        $('#value').val(months > 0 && remaining >= 0 ? Math.round(remaining / months) : 0);
        $('#dasar_susut').val((cost - residual).toLocaleString('id-ID'));
        $('#disposal_rp').val(residual.toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
        $('#target_utilitas').val(target.toLocaleString('id-ID'));
    }
    $('#nilai_asset, #depresiasi, #disposal_persen, #utilitas_per_hari, #hari_per_tahun')
        .on('input change keyup', updateUsage);
    updateUsage();
})();
</script>
