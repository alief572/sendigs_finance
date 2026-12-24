<?php
$ENABLE_ADD = has_permission('Master_Supplier.Add');
?>
<link rel="stylesheet" href="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/master-supplier.css?v=' . filemtime(FCPATH . 'assets/css/master-supplier.css')) ?>">

<div class="box">
	<div class="box-header sup-head">
		<div class="text-muted" style="font-size:12.5px">Daftar supplier untuk <b>RFQ</b> dan <b>Create PO</b> (hanya yang aktif). Ditambah / diubah oleh <b>Purchasing</b>, tanpa pengecekan Finance.</div>
		<div>
			<a class="btn btn-warning btn-sm" href="<?= base_url('supplier/excel_report_all') ?>" target="_blank"><i class="fa fa-file-excel-o"></i>&nbsp;Download Excel</a>
			<?php if ($ENABLE_ADD) : ?><a class="btn btn-success btn-sm" href="<?= site_url('supplier/add') ?>"><i class="fa fa-plus"></i>&nbsp;Tambah supplier</a><?php endif ?>
		</div>
	</div>
	<div class="box-body">
		<div class="sup-filter">
			<div class="form-group"><label for="supStatus">Status</label>
				<select class="form-control input-sm" id="supStatus"><option value="aktif">Aktif</option><option value="non">Nonaktif</option><option value="">Semua</option></select></div>
			<div class="form-group"><label for="supCari">Cari</label>
				<input type="search" class="form-control input-sm" id="supCari" placeholder="nama, kode, email, NPWP, rekening"></div>
		</div>
		<div class="table-responsive">
			<table id="supTable" class="table table-bordered table-striped" style="width:100%">
				<thead><tr><th>Kode</th><th>Supplier</th><th>Penilaian</th><th>PKP / NPWP</th><th>Email</th><th>Contact</th><th>Rekening</th><th>Status</th><th class="text-center">Aksi</th></tr></thead>
				<tbody></tbody>
			</table>
		</div>
	</div>
</div>

<div class="modal fade" id="modalNilai" tabindex="-1" role="dialog" aria-labelledby="judulNilai">
	<div class="modal-dialog modal-lg" role="document"><div class="modal-content">
		<div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
			<h4 class="modal-title" id="judulNilai"><i class="fa fa-star text-yellow"></i> Penilaian supplier <span id="namaNilai"></span></h4></div>
		<div class="modal-body"></div>
		<div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
			<button type="button" class="btn btn-primary" id="simpanNilai"><i class="fa fa-save"></i> Simpan penilaian</button></div>
	</div></div>
</div>

<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>
<script>
	$(function() {
		var tabel = $('#supTable').DataTable({
			serverSide: true, processing: true, destroy: true, autoWidth: false, dom: 'rt<"sup-kaki"ip>', pageLength: 20,
			order: [[1, 'asc']], columnDefs: [{orderable: false, targets: [6, 8]}],
			ajax: {url: siteurl + 'supplier/get_json_supplier', type: 'post', data: function(d) { d.status = $('#supStatus').val(); d.search.value = $('#supCari').val(); }}
		});
		$('#modalNilai').appendTo('body');
		$('#supStatus').on('change', function() { tabel.ajax.reload(); });
		var tunda; $('#supCari').on('input', function() { clearTimeout(tunda); tunda = setTimeout(function() { tabel.ajax.reload(); }, 400); });

		function kirim(url, data, selesai, gagal) {
			$.ajax({url: siteurl + url, type: 'post', data: data, dataType: 'json'}).done(function(r) {
				if (r.status != 1) return gagal(r.pesan);
				selesai(r);
			}).fail(function() { gagal('Proses gagal; muat ulang halaman.'); });
		}
		function galat(msg) { swal('Gagal', msg, 'error'); }
		function sukses(msg) { swal('Sukses', msg, 'success'); tabel.ajax.reload(null, false); }

		$('#supTable').on('click', '.btn-status', function() {
			var b = $(this), aktif = b.data('aktif');
			swal({title: (aktif == 1 ? 'Aktifkan ' : 'Nonaktifkan ') + b.data('nama') + '?', type: 'warning', showCancelButton: true, confirmButtonText: 'Ya', cancelButtonText: 'Batal'}, function(ok) {
				if (ok) kirim('supplier/status', {id: b.data('id'), aktif: aktif}, function(r) { setTimeout(function() { sukses(r.pesan); }, 200); }, galat);
			});
		}).on('click', '.delete', function() {
			var id = $(this).data('id');
			swal({title: 'Anda Yakin?', text: 'Data supplier akan dihapus!', type: 'warning', showCancelButton: true, confirmButtonText: 'Ya, Hapus!', cancelButtonText: 'Batal'}, function(ok) {
				if (ok) kirim('supplier/hapus', {id: id}, function() { setTimeout(function() { sukses('Data berhasil dihapus.'); }, 200); }, galat);
			});
		}).on('click', '.btn-nilai', function() {
			var $isi = $('#modalNilai .modal-body').html('<div class="text-center text-muted">Memuat...</div>');
			$('#simpanNilai').prop('disabled', true);
			var nama = $(this).closest('tr').find('td:eq(1) b').text();
			$('#namaNilai').text(nama ? '· ' + nama : '');
			$('#modalNilai').modal('show');
			$isi.load(siteurl + 'supplier/nilai/' + $(this).data('id'), function(_, status) {
				if (status === 'error') return $isi.html('<div class="alert alert-danger">Penilaian tidak dapat dimuat.</div>');
				$('#simpanNilai').prop('disabled', false);
			});
		});

		$('#simpanNilai').on('click', function() {
			var btn = $(this), data = {id: $('#snId').val(), skor: $('#snSkor').val(), catatan: $.trim($('#snCat').val()), no_po: $('#snRef').val()};
			if (!data.skor) return galat('Pilih skor 1-5.');
			if (!data.catatan) return galat('Catatan penilaian wajib diisi.');
			btn.prop('disabled', true);
			kirim('supplier/simpan_nilai', data, function(r) { $('#modalNilai').modal('hide'); sukses(r.pesan); }, function(msg) { btn.prop('disabled', false); galat(msg); });
		});
	});
</script>
