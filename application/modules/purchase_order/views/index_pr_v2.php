<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Pilih PR (mockup specs/docs/po, rPrPick). $rows dari Po_pr::daftar, $rfq_aktif, $menang[id_rfq] = pemenang tanpa PO. */
$label = Po_pr::TIPE;
require_once dirname(__DIR__, 2) . '/metode_pembelian/libraries/Rfq_rules.php';
?>
<style>#pfPr tbody tr.pf-on>td{background:#eaf4fb}</style>
<div class="box">
	<div class="box-header">
		<div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
		<div>
			<h3 class="box-title">Purchase Order · Pilih PR</h3>
			<div class="text-muted">Centang PR yang mau dibuatkan PO (boleh lebih dari satu), lalu <b>Proses PO</b>.</div>
		</div>
		<div style="display:flex;gap:6px;align-items:center">
			<select class="form-control input-sm" id="pfSts" aria-label="Filter Status PR" style="width:170px">
				<option value="">- Filter Status PR -</option>
				<option>Outstanding</option>
				<option>Partial</option>
			</select>
			<button type="button" class="btn btn-danger btn-sm" id="pfClr">Clear Checked PR</button>
			<button type="button" class="btn btn-primary btn-sm" id="pfGo">Proses PO</button>
			<a class="btn btn-default btn-sm" href="<?= site_url('purchase_order') ?>"><i class="fa fa-reply"></i> Kembali</a>
		</div>
		</div>
	</div>
	<div class="box-body table-responsive">
		<table class="table table-bordered table-striped" id="pfPr">
			<thead>
				<tr>
					<th class="text-center">#</th>
					<th class="text-center">No PR</th>
					<th class="text-center">Tgl PR</th>
					<th class="text-center">Requestor</th>
					<th class="text-center">Jenis PR</th>
					<th class="text-center">Item (sisa)</th>
					<th class="text-center">Status PR<br><small class="text-muted">riwayat PO sebelumnya</small></th>
					<th class="text-center">Action</th>
				</tr>
			</thead>
			<tbody>
				<?php $n = 0;
				foreach ($rows as $r) :
					$rfq = null;
					$kunci = false;
					foreach ($r['items'] as $it) {
						if (!isset($it['id']) || !isset($rfq_aktif[$r['tipe'] . '|' . $it['id']])) continue;
						$q = $rfq_aktif[$r['tipe'] . '|' . $it['id']];
						if ($q['status'] !== 'disetujui') $kunci = true;
						if (!$rfq || $q['status'] !== 'disetujui') $rfq = $q;
					}
					$status = $r['partial'] ? 'Partial' : 'Outstanding'; ?>
					<tr data-status="<?= $status ?>">
						<td class="text-center"><?= ++$n ?></td>
						<td class="text-center"><b><?= html_escape($r['no_pr']) ?></b></td>
						<td class="text-center"><?= html_escape($r['tgl']) ?></td>
						<td class="text-center"><?= html_escape($r['requestor']) ?><?php if ($r['dept'] !== '') : ?><div class="text-muted"><small><?= html_escape(isset($departments[$r['dept']]) ? $departments[$r['dept']] : $r['dept']) ?></small></div><?php endif ?></td>
						<td class="text-center"><?= html_escape(strtoupper($label[$r['tipe']])) ?></td>
						<td>
							<?php $banyak = count($r['items']);
							foreach ($r['items'] as $i => $it) : ?>
								<?php if ($i === 5 && $banyak > 6) : ?><div class="pf-lain" style="display:none"><?php endif ?>
								<div style="display:flex;justify-content:space-between;gap:12px"><span><?= html_escape($it['nama']) ?></span><span class="text-nowrap"><?= (float)$it['sisa'] ?> <?= html_escape($it['unit']) ?></span></div>
							<?php endforeach ?>
							<?php if ($banyak > 6) : ?></div><button type="button" class="btn btn-link btn-xs pf-buka" style="padding-left:0" aria-expanded="false" data-teks="<?= $banyak - 5 ?> item lainnya"><?= $banyak - 5 ?> item lainnya</button><?php endif ?>
						</td>
						<td class="text-center">
							<span class="badge <?= $r['partial'] ? 'bg-yellow' : 'bg-red' ?>"><?= $status ?></span>
							<div class="text-muted"><small><?= $r['partial'] ? 'sebagian sudah di-PO' : 'belum ada PO' ?></small></div>
						</td>
						<td class="text-center">
							<input type="checkbox" class="pf-chk" aria-label="Pilih PR <?= html_escape($r['no_pr']) ?>"
								value="<?= html_escape($r['param']) ?>" data-tipe="<?= html_escape($r['tipe']) ?>"
								data-rfq="<?= $rfq && !$kunci ? (int)$rfq['id'] : '' ?>" <?= $kunci ? 'disabled' : '' ?>>
							<?php if ($rfq) : ?>
								<div><small class="<?= $kunci ? 'text-yellow' : 'text-green' ?>"><?= html_escape($rfq['no_rfq']) ?><br><?= $kunci ? html_escape(Rfq_rules::status_label($rfq['status'])) : 'Disetujui · PO dari hasil RFQ' ?></small></div>
							<?php endif ?>
						</td>
					</tr>
				<?php endforeach ?>
				<?php if (!$rows) : ?><tr><td colspan="8" class="text-center text-muted">Tidak ada PR outstanding.</td></tr><?php endif ?>
			</tbody>
		</table>
		<p class="text-muted"><b>Outstanding</b> = PR belum pernah dibuatkan PO; <b>Partial</b> = sebagian qty sudah jadi PO, sisanya masih bisa dibuatkan PO. PO dibuat <b>Penuh</b> atau <b>Partial</b> dipilih nanti di form, bagian <b>Pengambilan PR</b>. PR yang dicentang harus satu jenis.</p>
	</div>
</div>

<div class="modal fade" id="pfAlasanModal" tabindex="-1" role="dialog">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
				<h4 class="modal-title"><i class="fa fa-exclamation-triangle text-yellow"></i> Penunjukan langsung (tanpa RFQ)</h4>
			</div>
			<div class="modal-body">
				<p>Setiap PR dengan metode pembelian PO wajib melalui <b>RFQ</b> sebelum PO. Lanjut Create PO tanpa RFQ hanya untuk <b>penunjukan langsung</b> (misalnya supplier tunggal, supplier langganan dengan harga kontrak, atau kebutuhan urgent).</p>
				<label for="pfAlasan">Alasan penunjukan langsung <span class="text-red">*</span></label>
				<textarea class="form-control" id="pfAlasan" rows="3" maxlength="1000"></textarea>
				<small class="text-muted">Alasan tampil di Approval PO dan View PO. Kalau perlu pembanding harga, batalkan lalu buat RFQ dari menu <b>RFQ</b>.</small>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
				<button type="button" class="btn btn-warning" id="pfLanjut">Lanjut Create PO</button>
			</div>
		</div>
	</div>
</div>

<div class="modal fade" id="pfSupModal" tabindex="-1" role="dialog">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
				<h4 class="modal-title">Pilih supplier pemenang (1 PO per supplier)</h4>
			</div>
			<div class="modal-body" id="pfSupList"></div>
		</div>
	</div>
</div>

<script>
$(function() {
	var MENANG = <?= json_encode($menang, JSON_HEX_TAG | JSON_HEX_AMP) ?>,
		PROSES = '<?= site_url('purchase_order/proses') ?>';

	function buka(query) {
		window.location.href = PROSES + '?' + $.param(query);
	}

	$('#pfSts').on('change', function() {
		var s = this.value;
		$('#pfPr tbody tr[data-status]').each(function() {
			$(this).toggle(!s || $(this).data('status') === s);
		});
	});
	$('.pf-buka').on('click', function() {
		var buka = $(this).attr('aria-expanded') !== 'true';
		$(this).attr('aria-expanded', buka).text(buka ? 'Sembunyikan' : $(this).data('teks')).prev('.pf-lain').toggle(buka);
	});
	$('#pfClr').on('click', function() {
		$('.pf-chk').prop('checked', false).trigger('change');
	});
	$('.pf-chk').on('change', function() {
		$(this).closest('tr').toggleClass('pf-on', this.checked);
	});
	$('#pfGo').on('click', function() {
		var c = $('.pf-chk:checked');
		if (!c.length) return swal('Warning', 'Centang minimal satu PR.', 'error');
		var rfq = c.map(function() {
				return $(this).data('rfq') || '';
			}).get(),
			tipe = c.map(function() {
				return String($(this).data('tipe'));
			}).get(),
			param = c.map(function() {
				return this.value;
			}).get();
		var ids = $.grep(rfq, function(v) {
			return v !== '';
		});
		if (ids.length) {
			if (ids.length !== rfq.length || $.unique(ids.slice().sort()).length > 1) {
				return swal('Warning', 'PR dari RFQ yang sudah disetujui dibuat PO sendiri. Centang hanya PR milik satu RFQ.', 'error');
			}
			var w = MENANG[ids[0]] || [];
			if (!w.length) return swal('Warning', 'Semua PO untuk RFQ ini sudah dibuat.', 'error');
			if (w.length === 1) return buka({param: w[0].param, rfq: ids[0], sup: w[0].sup});
			$('#pfSupList').empty();
			$.each(w, function(i, s) {
				$('<button type="button" class="btn btn-success btn-block">').text(s.nama + ' (' + s.jumlah + ' item)')
					.on('click', function() {
						buka({param: s.param, rfq: ids[0], sup: s.sup});
					}).appendTo('#pfSupList');
			});
			return $('#pfSupModal').modal();
		}
		if ($.grep(tipe, function(t) {
				return t !== tipe[0];
			}).length) return swal('Warning', 'PR yang dicentang beda jenis. Pilih PR dengan jenis yang sama.', 'error');
		if (tipe[0] !== '' && tipe[0] !== 'pr depart') return buka({param: param.join(';')});
		$('#pfAlasanModal').data('param', param.join(';')).modal();
	});
	$('#pfLanjut').on('click', function() {
		var a = $.trim($('#pfAlasan').val());
		if (!a) return $('#pfAlasan').focus();
		sessionStorage.setItem('po_alasan', a);
		buka({param: $('#pfAlasanModal').data('param')});
	});
});
</script>
