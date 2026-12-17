<?php
/* Baris footer PPN & PPh, dipakai form_report.php dan form.php.
 * Butuh $label_span dan $value_span dari view pemanggil. */
$tax_row = isset($data) ? (array) $data : array();
$tax_ppn = (float) ($tax_row['nilai_ppn'] ?? 0);
$tax_pph = (float) ($tax_row['nilai_pph'] ?? 0);
$tax_jenis = (string) ($tax_row['pph_jenis'] ?? '23');
$tax_mode = (string) ($tax_row['pph_mode'] ?? 'potong');
$tanggung_ready = Expense_tax::COA_BEBAN_PPH !== '';
?>
<tr style="font-weight:bold;">
	<td colspan="<?= $label_span ?>" align="right">PPN</td>
	<td colspan="<?= $value_span ?>">
		<input type="text" class="form-control divide input-sm text-right tax-input" id="nilai_ppn" name="nilai_ppn" value="<?= $tax_ppn ?>">
	</td>
</tr>
<tr style="font-weight:bold;">
	<td colspan="<?= $label_span ?>" align="right">
		<div class="form-inline">
			PPh
			<select class="form-control input-sm tax-input" id="pph_jenis" name="pph_jenis">
				<option value="23" <?= $tax_jenis !== '21' ? 'selected' : '' ?>>PPh 23</option>
				<option value="21" <?= $tax_jenis === '21' ? 'selected' : '' ?>>PPh 21</option>
			</select>
			<select class="form-control input-sm tax-input" id="pph_mode" name="pph_mode">
				<option value="potong" <?= $tax_mode !== 'tanggung' ? 'selected' : '' ?>>Dipotong dari vendor</option>
				<option value="tanggung" <?= $tax_mode === 'tanggung' ? 'selected' : '' ?> <?= $tanggung_ready ? '' : 'disabled' ?>>Ditanggung perusahaan<?= $tanggung_ready ? '' : ' (COA belum diatur)' ?></option>
			</select>
		</div>
	</td>
	<td colspan="<?= $value_span ?>">
		<input type="text" class="form-control divide input-sm text-right tax-input" id="nilai_pph" name="nilai_pph" value="<?= $tax_pph ?>">
	</td>
</tr>
<tr style="font-weight:bold;">
	<td colspan="<?= $label_span ?>" align="right">TOTAL DIBAYAR KE VENDOR</td>
	<td colspan="<?= $value_span ?>" class="text-right" id="tax_vendor">0</td>
</tr>
<tr style="font-weight:bold;">
	<td colspan="<?= $label_span ?>" align="right">PPh DISETOR KARYAWAN</td>
	<td colspan="<?= $value_span ?>" class="text-right" id="tax_disetor">0</td>
</tr>
