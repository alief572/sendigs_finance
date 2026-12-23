<?php
$ENABLE_ADD = has_permission('Assets.Add');
$ENABLE_MANAGE = has_permission('Assets.Manage');
$ENABLE_VIEW = has_permission('Assets.View');
$ENABLE_DELETE = has_permission('Assets.Delete');
?>
<style>
/* Follow the available width when the sidebar opens or closes. */
#asset-report {container:assets / inline-size;min-width:0;padding:18px;color:#243b53}
.asset-heading,.asset-tools,.asset-table-head,.asset-table-foot {display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.asset-heading h3 {font-size:18px;font-weight:600;margin:0 0 4px}
.asset-summary,.asset-filters {display:grid;gap:12px;margin:16px 0}
.asset-summary {grid-template-columns:repeat(4,minmax(0,1fr))}
.asset-summary>div {border:1px solid #dbe5ed;padding:13px;border-radius:7px;background:#f8fbfd}
.asset-summary span {font-size:13px;color:#486581}
.asset-summary i {color:#12759c;margin-right:5px}
.asset-summary strong {display:block;font-size:clamp(15px,1.35vw,23px);margin-top:6px;overflow-wrap:anywhere}
.asset-summary>div:last-child {background:#165474;border-color:#165474;color:white}
.asset-summary>div:last-child span,.asset-summary>div:last-child i {color:#ddf5ff}
.asset-note {font-size:13px;background:#edf6fb;border-left:3px solid #4089b5;padding:10px 12px}
.asset-filters {grid-template-columns:repeat(7,minmax(0,1fr)) auto;align-items:end}
.asset-filters label {margin:0;font-size:13px;min-width:0}
.asset-filters .form-control {margin-top:5px;font-weight:400}
.asset-scroll {overflow-x:auto;max-width:100%}
#asset-report #example1 {width:100%!important;min-width:1540px;font-size:13px;margin:0!important;font-variant-numeric:tabular-nums}
#example1 thead th {background-color:#1e5473;color:white;vertical-align:middle}
#example1 td,#example1 tfoot th {vertical-align:middle;padding:11px 9px}
#example1 tfoot th {background:#edf4f8}
#example1 td:first-child,#example1 td:nth-child(6),#example1 td.text-right {white-space:nowrap}
#example1 td:nth-child(2),#example1 td:nth-child(4) {min-width:130px;max-width:230px;overflow-wrap:anywhere}
#example1 td:nth-child(11) {color:#10547e}
#example1 small {display:block;color:#536b7f;font-size:12px;margin-top:4px}
/* Keep the separator attached to the frozen column when the table scrolls. */
#example1 tr > :last-child:not(:only-child) {
	position:sticky;
	right:0;
	z-index:2;
	box-shadow:inset 1px 0 #c8d7e0, -3px 0 5px -3px rgba(18,58,82,.16);
}
#example1 thead tr > th:last-child {
	text-align:center;
	box-shadow:inset 1px 0 rgba(255,255,255,.28), -3px 0 5px -3px rgba(18,58,82,.16);
}
#example1 tbody td:last-child {background:white;padding-left:13px}
#example1 tbody tr:hover td:last-child {background:#f5f5f5}
.asset-actions {display:flex;gap:4px;justify-content:flex-end}
.asset-actions button {color:#17608a}
.asset-track {height:5px;border-radius:3px;background:#dde8ef;margin-top:5px;overflow:hidden}
.asset-track span {display:block;height:100%;background:#18829d}
.asset-tag {display:inline-block;padding:3px 8px;font-size:12px;border-radius:12px;white-space:nowrap;font-weight:600}
.asset-tag.green {color:#146548;background:#def5eb}
.asset-tag.amber {color:#8b5206;background:#fff0c7}
.asset-tag.blue {color:#14578a;background:#dfedff}
.asset-tag.gray {color:#435565;background:#eaf0f4}
.asset-tag.red {color:#a23131;background:#ffe6e6}
.asset-table-foot {padding-top:10px}
#asset-report .asset-tools {justify-content:flex-start}
#asset-report .asset-tools button,#asset-report .asset-tools a {max-width:100%;white-space:normal}
#asset-report .asset-table-foot>* {white-space:normal}
#asset-report .pagination {display:flex;flex-wrap:wrap;white-space:normal}
#asset-report .asset-table-head>* {max-width:100%}
#asset-report .asset-table-head label {white-space:normal}
#asset-report .dataTables_filter input {width:175px;max-width:100%;margin-left:0}
@container assets (max-width:1250px){
	.asset-filters {grid-template-columns:repeat(4,minmax(0,1fr))}
	.asset-summary {grid-template-columns:repeat(2,minmax(0,1fr))}
}
@container assets (max-width:680px){
	.asset-filters {grid-template-columns:repeat(2,minmax(0,1fr))}
	.asset-summary {grid-template-columns:1fr}
}
@container assets (max-width:350px){
	.asset-filters {grid-template-columns:1fr}
}
@media(max-width:680px){#asset-report{padding:10px}#ModalView .modal-dialog{width:96%!important}}</style>
<link rel="stylesheet" href="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.css'); ?>">
<form action="#" method="POST" id="form_proses_bro" enctype="multipart/form-data">
	<section id="asset-report" class="box box-primary">
		<div class="asset-heading">
			<div><h3>Ringkasan Aset</h3><span class="text-muted">Posisi akhir bulan &middot; <span id="asset-as-of"></span></span></div>
			<div class="asset-tools">
				<?php if ($ENABLE_MANAGE && ENVIRONMENT === 'development' && in_array($this->db->hostname, ['localhost','127.0.0.1','::1'], true)): ?>
					<button type="button" id="jurnal" class="btn btn-info">Jurnal Penyusutan Lokal</button>
				<?php endif; ?>

				<?php if ($ENABLE_ADD) : ?>
					<?php if ($import_ready) : ?>
						<a class="btn btn-primary" href="<?= site_url('asset/download_import_template'); ?>"><i class="fa fa-download" aria-hidden="true"></i> Download Format Excel</a>
						<button type="button" class="btn btn-info" data-toggle="modal" data-target="#AssetImportModal"><i class="fa fa-upload" aria-hidden="true"></i> Import Excel</button>
					<?php endif; ?>
					<button type='button' id='add' class="btn btn-success" title="Tambah Asset"><i class="fa fa-plus">&nbsp;</i>Tambah Asset</button>
				<?php endif; ?>

			</div>
		</div>
		<div class="asset-summary">
			<?php foreach ([
				'recordsFiltered'=>['Total aset','cubes'],
				'recordsAset'=>['Nilai perolehan','tags'],
				'recordsAkumulasi'=>['Akumulasi terjurnal','book'],
				'recordsSisa'=>['Nilai buku terjurnal','balance-scale']
			] as $key=>$item): ?>
			<div><span><i class="fa fa-<?= $item[1] ?>"></i> <?= $item[0] ?></span>
				<strong data-total="<?= $key ?>">&mdash;</strong></div>
			<?php endforeach ?>
		</div>
		<div class="asset-note" role="status">
			<i class="fa fa-info-circle"></i> Penyusutan belum dijurnal hingga akhir periode
			<b data-total="recordsPending">&mdash;</b>. Nilai buku mengikuti jurnal lokal. Aset yang belum dimulai dihitung sebagai unit dengan nilai Rp0.
		</div>
		<div class="asset-filters">
			<label>Periode laporan
				<input type="month" class="form-control input-sm" id="asset-month" value="<?= html_escape($period) ?>">
			</label>
			<?php foreach (['kategori'=>'Kategori', 'company'=>'Company', 'department'=>'Department', 'location'=>'Lokasi', 'status'=>'Status penyusutan', 'journal'=>'Status jurnal'] as $key=>$label): ?>
			<label><?= $label ?>
				<select class="form-control input-sm" data-filter="<?= $key ?>">
					<option value="">Semua</option>
					<?php foreach ($filters[$key] as $id=>$name): ?>
					<option value="<?= html_escape((string)$id) ?>"><?= html_escape((string)$name) ?></option>
					<?php endforeach ?>
				</select>
			</label>
			<?php endforeach ?>
			<button type="button" class="btn btn-sm btn-default" id="asset-reset"><i class="fa fa-undo"></i> Reset</button>
		</div>
		<div class="alert alert-danger" hidden id="asset-error">Data gagal dimuat. Coba muat ulang halaman.</div>
		<table id="example1" class="table table-hover" width="100%">
			<thead><tr>
				<th>Kode aset</th><th>Nama / merk</th><th>Kategori</th><th>Lokasi / dept.</th>
				<th>Tgl. perolehan</th><th>Masa manfaat</th><th>Perolehan</th><th>Residu</th>
				<th>Penyusutan<br>periode ini</th><th>Akumulasi<br>terjurnal</th><th>Nilai buku<br>terjurnal</th><th>Penyusutan / jurnal</th><th>Aksi</th>
			</tr></thead>
			<tbody></tbody>
			<tfoot><tr><th colspan="6">Total hasil pencarian (Rp)</th>
				<?php foreach (['recordsAset','recordsResidu','recordsSusut','recordsAkumulasi','recordsSisa'] as $key): ?>
				<th class="text-right" data-amount="<?= $key ?>"></th>
				<?php endforeach ?>
				<th></th><th></th>
			</tr></tfoot>
		</table>
	</section>

	<!-- modal -->
	<div class="modal fade" id="ModalView">
		<div class="modal-dialog" style='width:80%; '>
			<div class="modal-content">
				<div class="modal-header">
					<button type="button" class="close" data-dismiss="modal" aria-label="Close">
						<span aria-hidden="true">&times;</span></button>
					<h4 class="modal-title" id="head_title"></h4>
				</div>
				<div class="modal-body" id="view">
				</div>
			</div>
		</div>
	</div>
	<!-- modal -->

	<!-- modal alert -->
	<div class="modal fade" id="myModal" role="dialog">
		<div class="modal-dialog">
			<div class="modal-content" style='margin-top: 150px;'>
				<div class="modal-header">
					<button type="button" class="close" data-dismiss="modal">&times;</button>
					<h4 class="modal-title"><b>Pemberitahuan</b></h4>
				</div>
				<div class="modal-body">
					<p id="error"></p>
				</div>
			</div>
		</div>
	</div>
	<!-- modal alert -->

</form>
<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js'); ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js'); ?>"></script>
<script src="<?= base_url('assets/js/jquery.maskMoney.js') ?>"></script>
<script src="<?= base_url('assets/js/autoNumeric.js') ?>"></script>

<script>
$(function () {
	var report = $('#asset-report');
	var period = $('#asset-month');
	var filters = report.find('[data-filter]');
	var currentMonth = period.val();
	var shownMonth = currentMonth;
	function number(value) { return Number(value).toLocaleString('id-ID'); }

	var table = $('#example1').DataTable({
		serverSide: true,
		processing: true,
		autoWidth: false,
		order: [[0, 'asc']],
		lengthMenu: [10, 20, 50, 100, 150],
		dom: '<"asset-table-head"lf>r<"asset-scroll"t><"asset-table-foot"ip>',
		language: {
			search: 'Cari aset', lengthMenu: '_MENU_ baris', processing: 'Memuat data...',
			info: '_START_&ndash;_END_ dari _TOTAL_ aset', infoEmpty: '0 aset',
			infoFiltered: '(dari _MAX_ aset)', zeroRecords: 'Tidak ada aset yang sesuai dengan filter.',
			emptyTable: 'Belum ada aset.', paginate: {previous:'Sebelumnya', next:'Berikutnya'}
		},
		columnDefs: [{targets:12,orderable:false},{targets:[6,7,8,9,10],className:'text-right'}],
		ajax: {
			url: siteurl + 'asset/data_side',
			type: 'POST',
			data: function(d) {
				d.tgl = period.val() || currentMonth;
				filters.each(function () { d[this.dataset.filter] = this.value; });
			},
			error: function() {
				$('#asset-error').removeAttr('hidden');
				$('#example1_processing').hide();
			}
		},
		drawCallback: function(settings) {
			var data = settings.json;
			if (!data || !data.period) return;
			$('#asset-error').attr('hidden',true);
			shownMonth = data.period;
			$('#asset-as-of').text(new Date(shownMonth + '-01T12:00:00').toLocaleDateString('id-ID', {month:'long',year:'numeric'}));
			report.find('[data-total]').each(function () {
				var key = this.dataset.total;
				$(this).text(key === 'recordsFiltered' ? number(data[key])+' unit' : 'Rp '+number(data[key]));
			});
			report.find('[data-amount]').each(function () { $(this).text(number(data[this.dataset.amount])); });
		}
	});
	filters.add(period).on('change', function () {
		if (!period.val()) period.val(currentMonth);
		table.ajax.reload(null, true);
	});
	$('#asset-reset').on('click', function () {
		period.val(currentMonth);
		filters.val('');
		table.search('').order([0,'asc']).draw();
	});

	function openAsset(title, path) {
		$('#head_title').text(title);
		$('#view').text('Memuat data...').load(siteurl + 'asset/' + path);
		$('#ModalView').modal();
	}
	$('#add').on('click', function(){ location.href = siteurl + 'asset/create?period=' + shownMonth; });
	$('#jurnal').on('click', function(){ openAsset('Jurnal Penyusutan Lokal','modal_jurnal?period='+shownMonth); });
	$('#example1').on('click','[data-asset-action]',function () {
		var action = this.dataset.assetAction, id = this.dataset.id;
		if (action === 'edit') return location.href = siteurl + 'asset/update/' + id + '?period=' + shownMonth;
		var history = action === 'history';
		openAsset(history ? 'Riwayat Penyusutan' : 'Detail Aset',
			'modal_view/'+id+'?period='+shownMonth+'&history='+(history ? 1 : 0));
	});
});
</script>
<?php $this->load->view('import', ['ENABLE_ADD' => $ENABLE_ADD, 'import_ready' => $import_ready, 'import_nonce' => $import_nonce]); ?>
