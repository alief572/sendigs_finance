<?php defined('BASEPATH') or exit('No direct script access allowed');
$po = $results['header_po']; ?>
<?php $this->load->view('purchase_order/_form_css'); ?>
<div class="box box-primary">
	<div class="box-body">
		<h3 style="margin:0 0 12px">Approval Purchase Order</h3>
		<?php $this->load->view('purchase_order/_po_baca', array('po' => $po, 'results' => $results)); ?>
		<?php if ($kunci !== null) : ?>
			<div class="callout callout-warning" style="margin-bottom:12px"><?= html_escape($kunci) ?></div>
		<?php endif ?>
		<div class="text-right">
			<a href="<?= site_url('approval_po') ?>" class="btn btn-default"><i class="fa fa-reply"></i> Kembali</a>
			<?php if ($kunci === null && has_permission('Approval_PO.Add')) : ?>
				<button type="button" class="btn btn-danger" data-toggle="modal" data-target="#rejectModal"><i class="fa fa-times"></i> Reject</button>
				<button type="button" class="btn btn-success" id="approvePo"><i class="fa fa-check"></i> Approve</button>
			<?php endif ?>
		</div>
	</div>
</div>

<?php if ($kunci === null && has_permission('Approval_PO.Add')) : ?>
	<div class="modal fade" id="rejectModal" tabindex="-1" role="dialog">
		<div class="modal-dialog">
			<form class="modal-content" id="rejectForm">
				<div class="modal-header">
					<button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
					<h4 class="modal-title">Reject PO · <?= html_escape($po->no_surat) ?></h4>
				</div>
				<div class="modal-body">
					<label for="rejectReason">Alasan reject <b class="text-red">*</b></label>
					<textarea class="form-control" id="rejectReason" rows="3" required></textarea>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
					<button type="submit" class="btn btn-danger"><i class="fa fa-times"></i> Reject</button>
				</div>
			</form>
		</div>
	</div>
	<script>
		$(function() {
			var PO = <?= json_encode(array('no_po' => $po->no_po, 'tanggal' => $po->tanggal), JSON_HEX_TAG | JSON_HEX_AMP) ?>,
				SURAT = <?= json_encode($po->no_surat, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
			// Di dalam kartu, modal bisa tertutup latar gelapnya sendiri.
			$('#rejectModal').appendTo('body');

			function kirim(aksi, data, tombol) {
				tombol.prop('disabled', true);
				$.ajax({
					url: siteurl + 'approval_po/' + aksi,
					type: 'POST',
					data: $.extend({}, PO, data),
					dataType: 'json'
				}).done(function(r) {
					if (r.status == 1) {
						var sukses = function() {
							swal({ title: 'Sukses', text: r.pesan, type: 'success' }, function() {
								window.location.href = siteurl + 'approval_po';
							});
						};
						// Pesan menunggu pop-up tertutup supaya fokus (Enter) tidak direbut kembali.
						if (!$('#rejectModal').is(':visible')) return sukses();
						return $('#rejectModal').one('hidden.bs.modal', sukses).modal('hide');
					}
					tombol.prop('disabled', false);
					swal('Gagal', r.pesan, 'error');
				}).fail(function(x) {
					tombol.prop('disabled', false);
					swal('Gagal', (x.responseJSON && x.responseJSON.pesan) || 'Proses gagal; muat ulang halaman.', 'error');
				});
			}
			$('#approvePo').on('click', function() {
				var tombol = $(this);
				swal({
					title: 'Anda yakin?',
					text: SURAT + ' akan di-approve.',
					type: 'warning',
					showCancelButton: true,
					confirmButtonText: 'Ya, approve',
					cancelButtonText: 'Batal'
				}, function(ya) {
					if (ya) setTimeout(function() { kirim('approve_po_process', {}, tombol); }, 200);
				});
			});
			$('#rejectForm').on('submit', function(e) {
				e.preventDefault();
				var alasan = $.trim($('#rejectReason').val());
				if (!alasan) return $('#rejectReason').val('').focus();
				kirim('reject_po_process', { reject_reason: alasan }, $(this).find('[type=submit]'));
			});
		});
	</script>
<?php endif ?>
