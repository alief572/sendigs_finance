<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Edit PO alur versi 2. Angka di layar hanya pratinjau; server menghitung ulang. */
?>
<div class="box">
	<form id="poEdit" class="box-body" enctype="multipart/form-data" novalidate>
		<input type="hidden" name="no_po" value="<?= html_escape($po['no_po']) ?>">
		<?php if ((string)$po['reject_reason'] !== '') : ?>
			<div class="callout callout-danger">Ditolak: <?= html_escape($po['reject_reason']) ?></div>
		<?php endif ?>
		<div class="row">
			<div class="col-sm-3 form-group"><label>No PO</label><input class="form-control input-sm" value="<?= html_escape($po['no_surat']) ?>" readonly></div>
			<div class="col-sm-2 form-group"><label>Tanggal PO</label><input type="date" class="form-control input-sm" name="tanggal" value="<?= html_escape(substr($po['tanggal'], 0, 10)) ?>"></div>
			<div class="col-sm-4 form-group"><label>Supplier</label>
				<select class="form-control input-sm" name="supplier" <?= !empty($po['id_rfq']) ? 'disabled' : '' ?>>
					<?php foreach ($supplier as $kode => $s) : ?>
						<option value="<?= html_escape($kode) ?>" <?= (string)$kode === (string)$po['id_suplier'] ? 'selected' : '' ?>><?= html_escape($s['nama']) ?></option>
					<?php endforeach ?>
				</select>
				<?php if (!empty($po['id_rfq'])) : ?><small class="text-muted">PO dari RFQ: supplier tidak bisa diganti.</small><?php endif ?>
			</div>
			<div class="col-sm-3 form-group"><label>Pengambilan PR</label>
				<select class="form-control input-sm" name="mode_pr">
					<option value="penuh" <?= $po['mode_pr'] === 'penuh' ? 'selected' : '' ?>>Penuh (semua sisa PR)</option>
					<option value="partial" <?= $po['mode_pr'] === 'partial' ? 'selected' : '' ?>>Partial</option>
				</select>
			</div>
		</div>

		<div class="table-responsive">
			<table class="table table-bordered table-striped" id="peItems">
				<thead>
					<tr class="bg-blue">
						<th>Item</th>
						<th>Deskripsi</th>
						<th width="9%">Sisa PR</th>
						<th width="10%">PO Qty</th>
						<th width="14%">Harga Satuan</th>
						<th width="12%">Diskon (Rp)</th>
						<th width="12%" class="text-right">Nilai</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($items as $it) : $n = 'item[' . (int)$it['id'] . ']'; ?>
						<tr>
							<td><?= html_escape($it['namamaterial']) ?></td>
							<td><input class="form-control input-sm" name="<?= $n ?>[description]" value="<?= html_escape($it['description']) ?>"></td>
							<td class="text-center"><?= $it['sisa_pr'] === null ? '-' : (float)$it['sisa_pr'] ?></td>
							<td><input type="number" min="0" step="any" class="form-control input-sm text-right pe-qty" name="<?= $n ?>[qty]" value="<?= (float)$it['qty'] ?>"></td>
							<td><input type="number" min="0" step="any" class="form-control input-sm text-right pe-harga" name="<?= $n ?>[harga]" value="<?= (float)$it['hargasatuan'] ?>"></td>
							<td><input type="number" min="0" step="any" class="form-control input-sm text-right pe-diskon" name="<?= $n ?>[diskon]" value="<?= (float)$it['nilai_disc'] ?>"></td>
							<td class="text-right pe-nilai"></td>
						</tr>
					<?php endforeach ?>
				</tbody>
			</table>
		</div>

		<div class="row">
			<div class="col-sm-6">
				<div class="form-group"><label>Termin pembayaran (TOP)</label>
					<table class="table table-bordered table-condensed" id="peTop">
						<thead><tr><th width="25%">Group</th><th width="18%">%</th><th>Keterangan</th><th width="6%"></th></tr></thead>
						<tbody></tbody>
					</table>
					<button type="button" class="btn btn-default btn-sm" id="peAddTop"><i class="fa fa-plus"></i> Termin</button>
					<span id="peTopTotal" class="text-muted"></span>
				</div>
				<div class="form-group"><label>Keterangan</label><textarea class="form-control" name="note" rows="3"><?= html_escape($po['note']) ?></textarea></div>
			</div>
			<div class="col-sm-6">
				<div class="form-group"><label>Rekening tujuan</label><select class="form-control input-sm" name="rek_v2"></select></div>
				<div class="form-group"><label>Ongkos kirim</label><input type="number" min="0" step="any" class="form-control input-sm text-right" name="ongkir_v2" value="<?= $ongkir ?: '' ?>"></div>
				<div class="form-group"><label>Lampiran PO</label>
					<?php foreach ($lampiran as $f) : ?>
						<div class="checkbox"><label><input type="checkbox" name="hapus_lampiran[]" value="<?= (int)$f['id'] ?>"> Hapus <?= html_escape($f['nama']) ?></label></div>
					<?php endforeach ?>
					<input type="file" class="form-control input-sm" name="po_lampiran[]" multiple accept=".png,.jpg,.jpeg,.pdf">
				</div>
				<table class="table table-condensed">
					<tr><td>Sub Total (termasuk ongkir)</td><td class="text-right" id="peSub"></td></tr>
					<tr><td>Diskon</td><td class="text-right" id="peDisc"></td></tr>
					<tr><td>PPN</td><td class="text-right" id="pePpn"></td></tr>
					<tr><th>Total Order</th><th class="text-right" id="peTotal"></th></tr>
				</table>
			</div>
		</div>
		<p class="text-muted">Menyimpan perubahan mengembalikan PO ke Waiting Approval.</p>
		<a class="btn btn-default" href="<?= site_url('purchase_order') ?>"><i class="fa fa-arrow-left"></i> Kembali</a>
		<button type="submit" class="btn btn-success pull-right"><i class="fa fa-save"></i> Simpan PO</button>
	</form>
</div>
<script>
$(function() {
	var SUP = <?= json_encode($supplier, JSON_HEX_TAG | JSON_HEX_AMP) ?>,
		TOP = <?= json_encode($top, JSON_HEX_TAG | JSON_HEX_AMP) ?>,
		REK = <?= json_encode(array('bank' => $po['rek_bank'], 'nomor' => $po['rek_nomor']), JSON_HEX_TAG | JSON_HEX_AMP) ?>,
		n = 0;

	function rupiah(v) {
		return Math.round(v).toLocaleString('en-US');
	}

	function addTop(t) {
		var i = n++,
			tr = $('<tr>');
		tr.append($('<td>').append($('<select class="form-control input-sm">').attr('name', 'top[' + i + '][group]')
			.append('<option value="75">DP</option><option value="76">Progress</option>').val(String(t.group_top || 76))));
		tr.append($('<td>').append($('<input type="number" min="0" step="any" class="form-control input-sm text-right pe-persen">').attr('name', 'top[' + i + '][progress]').val(t.progress ? +t.progress : '')));
		tr.append($('<td>').append($('<input class="form-control input-sm">').attr('name', 'top[' + i + '][keterangan]').val(t.keterangan || '')));
		tr.append('<td><button type="button" class="btn btn-danger btn-xs pe-del"><i class="fa fa-trash"></i></button></td>');
		$('#peTop tbody').append(tr);
	}

	function rekening() {
		var s = SUP[$('[name=supplier]').val()],
			sel = $('[name=rek_v2]').empty();
		if (!s || !s.rek.length) return sel.append('<option value="">Belum ada rekening</option>');
		$.each(s.rek, function(i, r) {
			sel.append($('<option>').val(r.id).text([r.bank, r.nomor].join(' · ') + ' a.n. ' + r.nama)
				.prop('selected', r.bank === REK.bank && r.nomor === REK.nomor));
		});
	}

	function hitung() {
		var s = SUP[$('[name=supplier]').val()],
			pkp = !s || s.pkp,
			sub = 0, disc = 0, ppn = 0, persen = 0;
		$('#peItems tbody tr').each(function() {
			var g = (+$(this).find('.pe-qty').val() || 0) * (+$(this).find('.pe-harga').val() || 0),
				d = +$(this).find('.pe-diskon').val() || 0;
			sub += g;
			disc += d;
			ppn += pkp ? Math.round((g - d) * 0.11) : 0;
			$(this).find('.pe-nilai').text(rupiah(g - d));
		});
		var ongkir = +$('[name=ongkir_v2]').val() || 0;
		sub += ongkir;
		ppn += pkp ? Math.round(ongkir * 0.11) : 0;
		$('#peSub').text(rupiah(sub));
		$('#peDisc').text(rupiah(disc));
		$('#pePpn').text(rupiah(ppn) + (pkp ? '' : ' (non-PKP)'));
		$('#peTotal').text(rupiah(sub - disc + ppn));
		$('.pe-persen').each(function() {
			persen += +this.value || 0;
		});
		$('#peTopTotal').text('Total ' + persen + '%' + (persen === 100 ? ' ✓' : ''));
	}

	$.each(TOP, function(i, t) {
		addTop(t);
	});
	rekening();
	hitung();
	$('#peAddTop').on('click', function() {
		addTop({});
		hitung();
	});
	$('#peTop').on('click', '.pe-del', function() {
		$(this).closest('tr').remove();
		hitung();
	});
	$('#poEdit').on('input change', 'input', hitung).on('change', '[name=supplier]', function() {
		rekening();
		hitung();
	}).on('submit', function(e) {
		e.preventDefault();
		var btn = $(this).find('[type=submit]').prop('disabled', true);
		$.ajax({
			type: 'post',
			url: '<?= site_url('purchase_order/po_edit/save') ?>',
			data: new FormData(this),
			processData: false,
			contentType: false,
			dataType: 'json'
		}).done(function(r) {
			swal({ title: 'Tersimpan', text: r.msg, type: 'success' }, function() {
				window.location.href = '<?= site_url('purchase_order') ?>';
			});
		}).fail(function(x) {
			btn.prop('disabled', false);
			swal('Gagal', (x.responseJSON && x.responseJSON.msg) || 'Proses gagal.', 'error');
		});
	});
});
</script>
