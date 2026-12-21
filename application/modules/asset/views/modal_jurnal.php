<div class="form-inline">
    <label for="asset-period">Periode</label>
    <input id="asset-period" class="form-control" type="month" value="<?= html_escape($period) ?>">
</div>
<?php if (!$rows): ?>
    <p class="help-block">Tidak ada penyusutan yang belum dijurnal pada bulan ini.</p>
<?php else: ?>
    <p class="help-block">Pilih pasangan akun untuk setiap kategori. Jurnal hanya disimpan di database lokal.</p>
    <input type="hidden" name="journal_nonce" value="<?= html_escape($nonce) ?>">
    <table class="table table-bordered">
        <thead><tr><th>Kategori</th><th>Akun beban (debit) / akumulasi (kredit)</th><th>Debit (Rp)</th><th>Kredit (Rp)</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $id => $row): ?>
            <tr>
                <td><?= html_escape($row['name']) ?></td>
                <td><select class="form-control" name="accounts[<?= (int)$id ?>]" required>
                    <option value="">Pilih akun</option>
                    <?php foreach (Asset_journal::ACCOUNTS as $key => $account): ?>
                        <option value="<?= $key ?>"><?= html_escape(implode(' / ', $account)) ?></option>
                    <?php endforeach ?>
                </select></td>
                <td><?= number_format($row['amount'], 0, ',', '.') ?></td>
                <td><?= number_format($row['amount'], 0, ',', '.') ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <button type="button" class="btn btn-primary" id="simpan-jurnal">Simpan Jurnal Lokal</button>
<?php endif ?>
<script>
$('#asset-period').on('change', function () {
    if (this.value) $('#view').load(siteurl + 'asset/modal_jurnal?period=' + encodeURIComponent(this.value));
});
$('#simpan-jurnal').on('click', function () {
    var form = document.getElementById('form_proses_bro');
    if (!form.reportValidity() || !confirm('Simpan jurnal penyusutan lokal untuk periode <?= html_escape($period) ?>?')) return;
    var button = $(this).prop('disabled', true);
    $.post(siteurl + 'asset/saved_jurnal', $(form).serialize(), function (data) {
        if (data.status === 1) window.location.reload();
        else swal('Jurnal belum tersimpan', data.pesan, 'warning');
    }, 'json').fail(function () {
        swal('Jurnal belum tersimpan', 'Periksa koneksi dan buka ulang pratinjau.', 'warning');
    }).always(function () { button.prop('disabled', false); });
});
</script>
