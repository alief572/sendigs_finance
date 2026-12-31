<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Daftar PO sesuai mockup specs/docs/po (rPo). Dipakai saat sakelar po_alur_v2 aktif; PO lama memakai badge lama. */
$ENABLE_ADD     = has_permission('Purchase_Order.Add');
$ENABLE_MANAGE  = has_permission('Purchase_Order.Manage');
$ENABLE_VIEW    = has_permission('Purchase_Order.View');
$ENABLE_DELETE  = has_permission('Purchase_Order.Delete');

$pr_no = array();
$terkirim = array();
if (!empty($results)) {
	$nos = array_column(array_map('get_object_vars', $results), 'no_po');
	$rows = $this->db->query("
		SELECT p.no_po, b.no_pr FROM dt_trans_po p JOIN material_planning_base_on_produksi_detail a ON a.id = p.idpr JOIN material_planning_base_on_produksi b ON b.so_number = a.so_number
		 WHERE p.no_po IN ? AND (p.tipe IS NULL OR p.tipe = '')
		UNION SELECT p.no_po, b.no_pr FROM dt_trans_po p JOIN rutin_non_planning_detail a ON a.id = p.idpr JOIN rutin_non_planning_header b ON b.no_pengajuan = a.no_pengajuan
		 WHERE p.no_po IN ? AND p.tipe = 'pr depart'
		UNION SELECT p.no_po, a.no_pr FROM dt_trans_po p JOIN asset_planning a ON a.id = p.idpr WHERE p.no_po IN ? AND p.tipe = 'pr asset'
		UNION SELECT p.no_po, p.idpr FROM dt_trans_po p WHERE p.no_po IN ? AND p.tipe = 'project consultant'", array($nos, $nos, $nos, $nos))->result();
	$terkirim = array_flip(array_column($this->db->query('SELECT DISTINCT no_po FROM tr_po_email WHERE no_po IN ?', array($nos))->result_array(), 'no_po'));
	foreach ($rows as $r) {
		$pr_no[$r->no_po][$r->no_pr] = $r->no_pr;
	}
}
?>
<style>
	/* Di layar lebar overflow dibuka agar menu Aksi baris terbawah tidak terpotong. */
	@media (min-width:1200px){.po-list.table-responsive{overflow:visible}}
	#poTable thead th{text-align:center;vertical-align:middle}
	.progress-cell{min-width:160px;max-width:240px;white-space:normal}
	.progress-cell .steps{display:flex;align-items:center;margin-bottom:6px}
	.progress-cell .step-dot{width:10px;height:10px;border-radius:50%;background:#cbd2d9;flex:none;cursor:help}
	.progress-cell .step-dot.done{background:#1f7a45}
	.progress-cell .step-dot.active{background:#a1670d;box-shadow:0 0 0 3px rgba(161,103,13,.22)}
	.progress-cell .step-dot.reject{background:#b32b2b}
	.progress-cell .step-line{flex:1;height:2px;background:#cbd2d9;min-width:8px}
	.progress-cell .step-line.done{background:#1f7a45}
	.progress-cell .stage-label{font-size:12px;font-weight:700;margin-bottom:2px}
	.progress-cell .status-badge{display:inline-block;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600;margin-bottom:4px}
	.progress-cell .st-wait{background:#fdf1d9;color:#a1670d}
	.progress-cell .st-final{background:#e2f6ea;color:#1f7a45}
	.progress-cell .st-reject{background:#fbe4e4;color:#b32b2b}
	.progress-cell .doc-meta{font-size:11px;line-height:1.35}
	.progress-cell .doc-meta:not(.text-red){color:#777}
</style>
<link rel="stylesheet" href="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.css') ?>">

<div class="box">
	<div class="box-header text-right">
		<?php if ($ENABLE_ADD) : ?>
			<a class="btn btn-success btn-sm" href="<?= base_url('/purchase_order/addPurchaseorder/') ?>"><i class="fa fa-plus"></i>&nbsp;Create PO</a>
		<?php endif; ?>
	</div>
	<div class="box-body table-responsive po-list">
		<table id="poTable" class="table table-bordered table-striped">
			<thead>
				<tr>
					<th width="5">#</th>
					<th>No PR</th>
					<th>No PO</th>
					<th>Tanggal PO</th>
					<th>Nilai PO</th>
					<th>Keterangan</th>
					<th>Reject Reason<br><small class="text-muted">Revisi</small></th>
					<th>Status<br><small class="text-muted">posisi dokumen di alur PO</small></th>
					<th class="text-center">Action</th>
				</tr>
			</thead>
			<tbody>
				<?php $numb = 0;
				foreach ((array)$results as $record) :
					$v2 = !empty($record->alur_versi) && (int)$record->alur_versi === 2;
					$received = false;
					if ($v2) {
						$p = $progress[$record->no_po];
						$received = $p['incoming'] || array_filter(array_column($p['dp'], 'ri'));
						$total = $record->subtotal;
					} else {
						$total = $record->total_barang - $record->nilai_disc + $record->total_ppn + $record->taxtotal;
						$qty_in = (float)$this->db->query('SELECT COALESCE(SUM(qty_oke),0) AS n FROM tr_checked_incoming_detail WHERE no_ipp = ?', array($record->no_po))->row()->n;
						if ($qty_in < 1) {
							$qty_in = (float)$this->db->query('SELECT COALESCE(SUM(b.qty_oke),0) AS n FROM warehouse_adjustment a JOIN warehouse_adjustment_detail b ON b.kode_trans = a.kode_trans WHERE a.no_ipp = ?', array($record->no_po))->row()->n;
						}
						$received = $qty_in > 0;
					}
				?>
					<tr>
						<td><?= ++$numb ?></td>
						<td>
							<?= implode('<br>', array_map('html_escape', isset($pr_no[$record->no_po]) ? $pr_no[$record->no_po] : array())) ?>
							<?php if ($v2 && $record->mode_pr === 'partial') : ?><div class="small text-muted">PO Partial dari PR</div><?php endif ?>
						</td>
						<td><b><?= html_escape($record->no_surat) ?></b></td>
						<td><?= date('d-M-Y', strtotime($record->tanggal)) ?></td>
						<td class="text-right"><?= number_format($total) ?></td>
						<td><?= html_escape($record->note) ?></td>
						<td>
							<?= (string)$record->reject_reason !== '' ? '<span class="text-red">' . html_escape($record->reject_reason) . '</span>' : '<span class="text-muted">-</span>' ?>
							<div class="small text-muted">Revisi <?= (int)$record->revisi ?></div>
						</td>
						<td>
							<?php if ($v2) :
								echo Po_progress::cell($progress[$record->no_po]);
							else :
								if ($record->status == '1') {
									echo (string)$record->reject_reason !== '' ? '<span class="badge bg-red">Reject</span>' : '<span class="badge bg-blue">Waiting</span>';
								} else {
									echo $record->status == '2' ? '<span class="badge bg-green">Approved</span> ' : '<span class="badge bg-red">Closed</span> ';
									$qty_po = (float)$this->db->query('SELECT COALESCE(SUM(qty),0) AS n FROM dt_trans_po WHERE no_po = ?', array($record->no_po))->row()->n;
									echo !$received ? '<span class="badge bg-orange">Waiting In</span>' : ($qty_in >= $qty_po ? '<span class="badge bg-green">Complete</span>' : '<span class="badge bg-purple">Partial</span>');
								}
								if (!empty($list_no_incoming[$record->no_po])) echo '<div class="small text-muted">' . html_escape($list_no_incoming[$record->no_po]) . '</div>';
							endif ?>
						</td>
						<td class="text-center">
							<div class="btn-group">
								<button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown" title="Action"><i class="fa fa-cog"></i> <span class="caret"></span></button>
								<ul class="dropdown-menu dropdown-menu-right text-left">
									<?php if ($ENABLE_VIEW) : ?>
										<li><a href="<?= base_url('purchase_order/view_po/' . $record->no_po) ?>"><i class="fa fa-eye text-yellow"></i> View</a></li>
									<?php endif ?>
									<?php if (!$v2 && $ENABLE_VIEW) : ?>
										<li><a href="<?= base_url('purchase_order/PrintH2/' . $record->no_po) ?>" target="_blank"><i class="fa fa-print text-blue"></i> Print PO</a></li>
									<?php endif ?>
									<?php if ($v2 && $ENABLE_MANAGE && $record->status == '2') : ?>
										<li><a href="<?= base_url('purchase_order/po_dokumen/cetak/' . $record->no_po) ?>" target="_blank"><i class="fa fa-print text-blue"></i> Print PO</a></li>
										<li><a href="#" class="po-email" data-no_po="<?= html_escape($record->no_po) ?>"><i class="fa fa-envelope text-green"></i> <?= isset($terkirim[$record->no_po]) ? 'Kirim Ulang Email' : 'Kirim Email' ?></a></li>
									<?php endif ?>
									<?php if ($ENABLE_MANAGE && !$received) : ?>
										<li><a href="<?= base_url('purchase_order/edit/' . $record->no_po) ?>"><i class="fa fa-edit text-aqua"></i> Edit</a></li>
									<?php endif ?>
									<?php if ($ENABLE_DELETE) : ?>
										<li><a href="#" class="close_po_modal text-red" data-no_po="<?= html_escape($record->no_po) ?>"><i class="fa fa-close"></i> Close PO</a></li>
									<?php endif ?>
								</ul>
							</div>
						</td>
					</tr>
				<?php endforeach ?>
			</tbody>
		</table>
	</div>
</div>

<div class="modal fade" id="modalClose" tabindex="-1" role="dialog">
	<div class="modal-dialog">
		<form class="modal-content" id="formClose">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal">&times;</button>
				<h4 class="modal-title">Closing PO</h4>
			</div>
			<div class="modal-body clearfix"></div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
				<button type="submit" class="btn btn-danger">Close It!</button>
			</div>
		</form>
	</div>
</div>

<div class="modal fade" id="modalEmail" tabindex="-1" role="dialog">
	<div class="modal-dialog modal-lg">
		<form class="modal-content" id="formEmail">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal">&times;</button>
				<h4 class="modal-title"><i class="fa fa-envelope"></i> Kirim PO ke Supplier</h4>
			</div>
			<div class="modal-body"></div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
				<button type="submit" class="btn btn-success"><i class="fa fa-paper-plane"></i> Kirim</button>
			</div>
		</form>
	</div>
</div>

<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>
<script>
	$(function() {
		var url = '<?= base_url('purchase_order') ?>';
		$('#poTable').dataTable();

		$(document).off('.poIndex').on('click.poIndex', '.close_po_modal', function(e) {
			e.preventDefault();
			$.post(url + '/close_po_modal', {
				no_po: $(this).data('no_po')
			}).done(function(html) {
				$('#modalClose .modal-body').html(html);
				$('#modalClose [type=submit]').toggle($('#modalClose [data-close-blocked]').length === 0);
				$('#modalClose').modal('show');
			}).fail(function() {
				swal('Error', 'Please try again later !', 'error');
			});
		}).on('click.poIndex', '.po-email', function(e) {
			e.preventDefault();
			$.get(url + '/po_dokumen/email_form/' + encodeURIComponent($(this).data('no_po'))).done(function(html) {
				$('#modalEmail .modal-body').html(html);
				$('#modalEmail').modal('show');
			}).fail(function() {
				swal('Error', 'Form email tidak dapat dibuka.', 'error');
			});
		}).on('submit.poIndex', '#formClose', function(e) {
			e.preventDefault();
			$.ajax({
				type: 'post',
				url: url + '/close_po',
				data: $(this).serialize(),
				dataType: 'json'
			}).done(function(r) {
				if (r.status != 1) return swal('Failed !', r.msg || 'PO has not been closed', 'warning');
				swal({
					title: 'Success !',
					text: 'PO has been closed',
					type: 'success'
				}, function() {
					window.location.reload();
				});
			}).fail(function() {
				swal('Error', 'Please try again later !', 'error');
			});
		}).on('submit.poIndex', '#formEmail', function(e) {
			e.preventDefault();
			var btn = $(this).find('[type=submit]').prop('disabled', true);
			$.ajax({
				type: 'post',
				url: url + '/po_dokumen/kirim_email',
				data: $(this).serialize(),
				dataType: 'json'
			}).done(function(r) {
				if (r.status == 1) $('#modalEmail').modal('hide');
				swal(r.status == 1 ? 'Terkirim' : 'Gagal', r.msg, r.status == 1 ? 'success' : 'error');
			}).fail(function(x) {
				swal('Gagal', (x.responseJSON && x.responseJSON.msg) || 'Email gagal dikirim.', 'error');
			}).always(function() {
				btn.prop('disabled', false);
			});
		});
	});
</script>
