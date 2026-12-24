<?php
$h = !empty($header[0]) ? $header[0] : null;
$v = function ($k, $default = '') use ($h) { return $h && isset($h->$k) && $h->$k !== null ? (string) $h->$k : $default; };
$jenis = $v('jenis', 'vendor');
$pkp = $h ? $v('pkp') : '1';
$rows = $rekening ?: array(array('bank' => '', 'nomor' => $v('bank_account'), 'atas_nama' => '', 'utama' => 1));
$input = function ($name, $label, $class = '', $required = false, $max = 100) use ($v) {
	return '<div class="pf-f ' . $class . '"><label for="f_' . $name . '">' . $label . ($required ? ' <b class="text-red">*</b>' : '') . '</label><input class="form-control input-sm" id="f_' . $name . '" name="' . $name . '" maxlength="' . $max . '" value="' . html_escape($v($name)) . '"></div>';
};
$n = 0;
?>
<link rel="stylesheet" href="<?= base_url('assets/css/master-supplier.css?v=' . filemtime(FCPATH . 'assets/css/master-supplier.css')) ?>">
<div class="box box-primary">
	<div class="box-header">
		<span class="box-title"><?= $h ? 'Edit supplier ' . html_escape($v('kode_supplier')) : 'Tambah supplier' ?></span>
		<a class="btn btn-default btn-sm pull-right" href="<?= site_url('supplier') ?>"><i class="fa fa-arrow-left"></i> Kembali ke daftar</a>
	</div>
	<div class="box-body">
		<form id="data-form" method="post" novalidate>
			<input type="hidden" name="id" value="<?= html_escape($v('id')) ?>">

			<div class="pf-sec">
				<div class="pf-h"><span class="pf-n">1</span><b>Identitas</b></div>
				<div class="pf-grid">
					<?= $input('nama', 'Nama Supplier', 'span2', true, 255) ?>
					<div class="pf-f"><label>Kode</label><input class="form-control input-sm" value="<?= html_escape($v('kode_supplier', '(otomatis)')) ?>" readonly></div>
					<div class="pf-f"><label for="f_jenis">Jenis supplier <b class="text-red">*</b></label><select class="form-control input-sm" id="f_jenis" name="jenis">
						<?php foreach (Supplier_rules::JENIS as $k => $label) : ?><option value="<?= $k ?>" <?= $jenis === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></div>
					<div class="pf-f span4" id="ecomInfo" style="display:none"><div class="tamp-note">E-commerce cukup <b>1 supplier</b>. Harga tayang, link produk, dan screenshot dicatat saat input harga marketplace di RFQ.</div></div>
					<div class="pf-f"><label for="f_aktif">Status</label><select class="form-control input-sm" id="f_aktif" name="aktif"><option value="1">Aktif</option><option value="0" <?= $v('aktif', '1') === '0' ? 'selected' : '' ?>>Nonaktif</option></select></div>
					<?= $input('address', 'Alamat', 'span2', false, 5000) ?>
					<?= $input('telp', 'Telepon', '', false, 20) ?>
					<?= $input('contact_person', 'Contact person') ?>
				</div>
			</div>

			<div class="pf-sec">
				<div class="pf-h"><span class="pf-n">2</span><b>Pajak</b></div>
				<div class="pf-grid">
					<div class="pf-f"><label for="f_pkp">Status PKP <b class="text-red">*</b></label><select class="form-control input-sm" id="f_pkp" name="pkp">
						<option value="" <?= $pkp === '' ? 'selected' : '' ?>>- pilih -</option><option value="1" <?= $pkp === '1' ? 'selected' : '' ?>>PKP (PPN 11%)</option><option value="0" <?= $pkp === '0' ? 'selected' : '' ?>>Non-PKP (tanpa PPN)</option></select></div>
					<div class="pf-f"><label for="f_tax_number">NPWP <b class="text-red" id="npwpWajib">*</b></label><input class="form-control input-sm" id="f_tax_number" name="tax_number" maxlength="100" value="<?= html_escape($v('tax_number')) ?>"></div>
				</div>
			</div>

			<div class="pf-sec">
				<div class="pf-h"><span class="pf-n">3</span><b>Email</b><small>email 1 dipakai untuk kirim RFQ / PO, email 2&ndash;3 sebagai CC</small></div>
				<div class="pf-grid">
					<?= $input('email', 'Email 1', '', true) ?>
					<?= $input('email2', 'Email 2') ?>
					<?= $input('email3', 'Email 3', 'span2') ?>
					<?= $input('note', 'Catatan', 'span4', false, 5000) ?>
				</div>
			</div>

			<div class="pf-sec">
				<div class="pf-h"><span class="pf-n">4</span><b>Rekening bank</b><small>bisa lebih dari 1; pilih 1 rekening <b>utama</b> (default saat Create PO / Receive Invoice)</small></div>
				<div class="table-responsive"><table class="table table-bordered" id="rekTable">
					<thead><tr><th style="width:22%">Bank</th><th style="width:26%">No. Rekening</th><th>Atas Nama <small class="text-muted">(default: nama supplier)</small></th><th class="text-center" style="width:70px">Utama</th><th style="width:40px"></th></tr></thead>
					<tbody>
						<?php foreach ($rows as $i => $r) : ?>
							<tr><td><input class="form-control input-sm" name="rek[<?= $i ?>][bank]" maxlength="50" value="<?= html_escape($r['bank']) ?>" placeholder="mis. BCA" aria-label="Bank"></td>
								<td><input class="form-control input-sm" name="rek[<?= $i ?>][nomor]" maxlength="50" value="<?= html_escape($r['nomor']) ?>" aria-label="No. Rekening"></td>
								<td><input class="form-control input-sm" name="rek[<?= $i ?>][atas_nama]" maxlength="255" value="<?= html_escape($r['atas_nama']) ?>" aria-label="Atas Nama"></td>
								<td class="text-center"><input type="radio" name="rek_utama" value="<?= $i ?>" <?= $r['utama'] ? 'checked' : '' ?> aria-label="Rekening utama"></td>
								<td class="text-center"><button type="button" class="btn btn-default btn-xs rek-hapus" title="Hapus rekening">&times;</button></td></tr>
						<?php endforeach ?>
					</tbody>
				</table></div>
				<button type="button" class="btn btn-default btn-xs" id="rekTambah"><i class="fa fa-plus"></i> Tambah rekening</button>
			</div>

			<?php if ($h && $jenis !== 'ecom') : ?>
				<div class="pf-sec">
					<div class="pf-h"><span class="pf-n">5</span><b>Penilaian</b> <?php $this->load->view('supplier/_rata', array('penilaian' => $penilaian)) ?> <small>tambah penilaian lewat tombol Nilai di daftar supplier</small></div>
					<?php $this->load->view('supplier/_riwayat', array('penilaian' => $penilaian)) ?>
				</div>
			<?php endif ?>

			<details class="pf-sec">
				<summary><b>Data tambahan</b> <small class="text-muted">negara, provinsi, mata uang, telepon 2, fax, contact, alamat pajak</small></summary>
				<div class="pf-grid" style="margin-top:10px">
					<div class="pf-f"><label for="f_id_country">Negara</label><select class="form-control input-sm" id="f_id_country" name="id_country">
						<?php foreach ($country as $c) : ?><option value="<?= $c['iso3'] ?>" <?= $c['iso3'] == $v('id_country', 'IDN') ? 'selected' : '' ?>><?= html_escape(strtoupper($c['name'])) ?></option><?php endforeach ?></select></div>
					<div class="pf-f"><label for="f_id_provinsi">Provinsi</label><select class="form-control input-sm" id="f_id_provinsi" name="id_provinsi"><option value="0">-</option>
						<?php foreach ($provinsi as $p) : ?><option value="<?= $p['id_prov'] ?>" <?= $p['id_prov'] == $v('id_provinsi') ? 'selected' : '' ?>><?= html_escape(strtoupper($p['nama'])) ?></option><?php endforeach ?></select></div>
					<div class="pf-f span2"><label for="f_id_currency">Mata uang</label><select class="form-control input-sm" id="f_id_currency" name="id_currency">
						<?php foreach ($currency as $m) : ?><option value="<?= $m['kode'] ?>" <?= $m['kode'] == $v('id_currency', 'IDR') ? 'selected' : '' ?>><?= html_escape(strtoupper($m['kode'] . ' - ' . $m['mata_uang'])) ?></option><?php endforeach ?></select></div>
					<?= $input('telp2', 'Telepon 2', '', false, 20) ?>
					<?= $input('fax', 'Fax', '', false, 20) ?>
					<?= $input('contact', 'Contact', 'span2') ?>
					<?= $input('tax_address', 'Alamat pajak', 'span4', false, 5000) ?>
				</div>
			</details>

			<button type="submit" class="btn btn-primary btn-sm" id="save"><i class="fa fa-save"></i> Simpan Supplier</button>
		</form>
	</div>
</div>

<script>
	$(function() {
		var urut = $('#rekTable tbody tr').length, sibuk = false;
		function baris(i) {
			return '<tr><td><input class="form-control input-sm" name="rek[' + i + '][bank]" maxlength="50" placeholder="mis. BCA" aria-label="Bank"></td><td><input class="form-control input-sm" name="rek[' + i + '][nomor]" maxlength="50" aria-label="No. Rekening"></td>' +
				'<td><input class="form-control input-sm" name="rek[' + i + '][atas_nama]" maxlength="255" aria-label="Atas Nama"></td><td class="text-center"><input type="radio" name="rek_utama" value="' + i + '" aria-label="Rekening utama"></td>' +
				'<td class="text-center"><button type="button" class="btn btn-default btn-xs rek-hapus" title="Hapus rekening">&times;</button></td></tr>';
		}
		function utamaAda() { if (!$('[name=rek_utama]:checked').length) $('[name=rek_utama]').first().prop('checked', true); }
		$('#rekTambah').on('click', function() { $('#rekTable tbody').append(baris(urut++)); utamaAda(); });
		$('#rekTable').on('click', '.rek-hapus', function() {
			$(this).closest('tr').remove();
			if (!$('#rekTable tbody tr').length) $('#rekTable tbody').append(baris(urut++));
			utamaAda();
		});
		function pajak() {
			$('#npwpWajib').toggle($('#f_pkp').val() === '1');
			$('#ecomInfo').toggle($('#f_jenis').val() === 'ecom');
		}
		$('#f_pkp').on('change', pajak);
		$('#f_jenis').on('change', function() { if ($(this).val() === 'ecom') $('#f_pkp').val('0'); pajak(); });
		pajak();

		$('#data-form').on('submit', function(e) {
			e.preventDefault();
			if (sibuk) return;
			sibuk = true;
			$('#save').prop('disabled', true);
			var gagal = function(msg) { sibuk = false; $('#save').prop('disabled', false); swal('Gagal', msg, 'error'); };
			$.ajax({url: siteurl + 'supplier/add', type: 'post', data: $(this).serialize(), dataType: 'json'}).done(function(r) {
				if (r.status != 1) return gagal(r.pesan);
				swal({title: 'Sukses', text: r.pesan, type: 'success'}, function() { location.href = siteurl + 'supplier'; });
			}).fail(function() { gagal('Proses gagal; muat ulang halaman.'); });
		});
	});
</script>
