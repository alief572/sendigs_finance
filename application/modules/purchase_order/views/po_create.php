<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Create dan Edit PO alur versi 2 (mockup specs/docs/po, rPoForm). $edit = null, atau array(po, top, lampiran) saat Edit.
   Angka di layar hanya pratinjau; server menghitung ulang. */
$edit = isset($edit) ? $edit : null;
$po = $edit ? $edit['po'] : null;
$jenis_pr = Po_pr::TIPE[$tipe];
$sup_awal = $edit ? $po['id_suplier'] : ($rfq ? $rfq['kode_supplier'] : '');
$sup_kunci = $rfq || ($edit && !empty($po['id_rfq']));
$dept_teks = array();
foreach ($dept_pr as $d) $dept_teks[] = isset($departments[$d]) ? $departments[$d] : $d;
// Qty RFQ bisa lebih kecil dari sisa PR; "Penuh" tidak boleh terpilih otomatis dan menimpanya.
$mode_rfq = $edit ? $po['mode_pr'] : '';
if ($rfq) {
    $mode_rfq = 'penuh';
    foreach ($items as $it) if ((float)$rfq['items'][$it['id']]['qty'] < $it['sisa']) $mode_rfq = 'partial';
}
?>
<style>
	#poNew .po-sec { border: 1px solid #d2d6de; border-radius: 3px; margin-bottom: 15px; }
	#poNew .po-h { padding: 8px 12px; background: #f4f4f4; border-bottom: 1px solid #d2d6de; display: flex; gap: 8px; align-items: center; }
	#poNew .po-n { background: #3c8dbc; color: #fff; border-radius: 50%; width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; }
	#poNew .po-b { padding: 12px 12px 0; }
	#poNew td.angka { text-align: right; white-space: nowrap; }
	#poNew .po-bawah { position: sticky; bottom: 0; background: #f9fafb; border: 1px solid #d2d6de; padding: 10px 12px; z-index: 5; }
	#poNew .po-bar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
	#poNew .po-tot span { display: inline-block; margin-right: 24px; color: #777; }
	#poNew .po-tot b { display: block; color: #333; font-size: 16px; }
	#poNew .po-kotak { background: #f7f9fb; border: 1px solid #e3e7eb; border-radius: 3px; padding: 10px 12px 0; margin-bottom: 12px; }
	#poNew .po-aturan { background: #f4f8fb; border: 1px solid #d6e4ef; border-radius: 3px; padding: 8px 12px; color: #31708f; }
	#poNew tr.po-off > td { opacity: .55; }
	#poNew .po-file { display: inline-block; background: #f4f6f8; border: 1px solid #e3e7eb; border-radius: 14px; padding: 2px 4px 2px 10px; margin: 6px 6px 0 0; font-size: 12px; }
	#poNew .po-file button { border: 0; background: none; color: #b32b2b; font-weight: 700; padding: 0 6px; }
	#poNew .po-tot #poTTot { color: #3c8dbc; font-size: 20px; }
</style>
<div class="box box-primary">
	<form id="poNew" class="box-body" enctype="multipart/form-data" novalidate>
		<?php if ($edit) : ?><input type="hidden" name="no_po" value="<?= html_escape($po['no_po']) ?>"><?php else : ?><input type="hidden" name="param" value="<?= html_escape($param) ?>"><?php endif ?>
		<?php if ($rfq) : ?>
			<input type="hidden" name="id_rfq" value="<?= (int)$rfq['id'] ?>">
			<input type="hidden" name="id_rfq_sup" value="<?= (int)$rfq['sid'] ?>">
		<?php endif ?>
		<div class="po-bar" style="margin-bottom:12px">
			<div>
				<h3 style="margin:0">Purchase Order</h3><small class="text-muted"><?= $edit ? 'Menyimpan perubahan mengembalikan PO ke Approval PO.' : 'Lengkapi 3 bagian di bawah, lalu Simpan. PO masuk Approval PO.' ?></small>
			</div>
			<div class="text-right"><small class="text-muted">NO. PO<?= $edit ? '' : ' (otomatis)' ?></small><br><b><?= html_escape($no_surat) ?></b></div>
		</div>
		<?php if ($rfq) : ?>
			<?php $i = $rfq['info']; include __DIR__ . '/_info_rfq.php'; ?>
		<?php endif ?>

		<div class="po-sec">
			<div class="po-h"><span class="po-n">1</span><b>Supplier &amp; PR</b></div>
			<div class="po-b">
				<div class="row">
					<div class="col-sm-4 form-group"><label for="poSup">Nama Supplier <span class="text-red">*</span></label>
						<?php if ($sup_kunci) : ?><input type="hidden" name="supplier" value="<?= html_escape($sup_awal) ?>"><?php endif ?>
						<select id="poSup" class="form-control input-sm" <?= $sup_kunci ? 'disabled' : 'name="supplier"' ?>>
							<option value="">- Pilih dari Master Supplier -</option>
							<?php foreach ($supplier as $kode => $s) : ?>
								<option value="<?= html_escape($kode) ?>" <?= (string)$kode === (string)$sup_awal ? 'selected' : '' ?>><?= html_escape($s['nama'] . ($s['nilai'] !== '' ? ' · ' . $s['nilai'] : '')) ?></option>
							<?php endforeach ?>
						</select>
						<small class="text-muted" id="poSupHint">Hanya supplier aktif.</small>
					</div>
					<div class="col-sm-4 form-group"><label>PR</label>
						<div>
							<?php foreach (array_column($items, 'no_pr', 'so') as $so => $no_pr) : ?><span class="label label-default"><?= html_escape($no_pr ?: $so) ?></span> <?php endforeach ?>
							<?php if (!$edit) : ?><a class="btn btn-default btn-xs" href="<?= site_url('purchase_order/addPurchaseOrder') ?>"><i class="fa fa-pencil"></i> Ganti PR</a><?php endif ?>
						</div>
					</div>
					<div class="col-sm-4 form-group"><label for="poDept">Department / Jenis PR <?php if ($tipe === '' && !$edit) : ?><span class="text-red">*</span><?php endif ?></label>
						<?php if ($tipe === '' && !$edit) : ?>
							<select id="poDept" name="dept" class="form-control input-sm">
								<option value="">- Pilih Department (PR <?= $jenis_pr ?>) -</option>
								<?php foreach ($departments as $id => $nama) : ?><option value="<?= html_escape($id) ?>"><?= html_escape($nama) ?></option><?php endforeach ?>
							</select>
						<?php else : ?>
							<input id="poDept" class="form-control input-sm" value="<?= html_escape(implode(', ', $dept_teks) . ' · ' . $jenis_pr) ?>" readonly>
						<?php endif ?>
					</div>
				</div>
				<div class="row">
					<div class="col-sm-12 form-group" id="poRekWrap" style="display:none"><label for="poRek">Rekening tujuan</label><select id="poRek" name="rek_v2" class="form-control input-sm"></select></div>
					<div class="col-sm-3 form-group"><label for="poBank">Bank</label><input id="poBank" class="form-control input-sm" readonly></div>
					<div class="col-sm-3 form-group"><label for="poNorek">No. Rekening</label><input id="poNorek" class="form-control input-sm" readonly></div>
					<div class="col-sm-6 form-group"><label for="poAn">Atas Nama</label><input id="poAn" class="form-control input-sm" readonly></div>
				</div>
				<p class="text-muted">Rekening diambil dari Master Supplier (ubah di master); dipakai sebagai default di Receive Invoice dan bisa diubah di sana.</p>
				<?php if (!$rfq && !$edit) : ?>
					<div class="form-group"><label for="poAlasan">Alasan penunjukan langsung (tanpa RFQ) <span class="text-red">*</span></label>
						<textarea id="poAlasan" name="alasan_tanpa_rfq" class="form-control" rows="2" maxlength="1000"></textarea>
					</div>
				<?php endif ?>
			</div>
		</div>

		<div class="po-sec">
			<div class="po-h"><span class="po-n">2</span><b>Detail PO</b></div>
			<div class="po-b">
				<div class="row">
					<div class="col-sm-3 form-group"><label for="poTgl">Tanggal PO</label><input id="poTgl" type="date" name="tanggal" class="form-control input-sm" value="<?= $edit ? html_escape($po['tanggal']) : date('Y-m-d') ?>"></div>
					<div class="col-sm-2 form-group"><label for="poCur">Currency</label><input id="poCur" class="form-control input-sm" value="IDR" readonly></div>
					<div class="col-sm-7 form-group"><label for="poNote">Keterangan</label><input id="poNote" name="note" class="form-control input-sm" maxlength="1000" value="<?= html_escape($edit ? $po['note'] : ($rfq ? trim($rfq['keterangan'] . ' (dari ' . $rfq['no_rfq'] . ')') : '')) ?>"></div>
				</div>
				<div class="row">
					<div class="col-sm-3 form-group"><label for="poPpn">PPN <span class="text-red">*</span></label>
						<select id="poPpn" name="ppn" class="form-control input-sm">
							<option value="11">PPN 11% (supplier PKP)</option>
							<option value="0">Tanpa PPN (supplier non-PKP)</option>
						</select>
						<small class="text-muted" id="poPpnHint"></small>
					</div>
					<div class="col-sm-3 form-group"><label for="poOngkir">Ongkos kirim</label>
						<input id="poOngkir" type="number" min="0" step="any" name="ongkir_v2" class="form-control input-sm text-right" placeholder="0" value="<?= $edit ? ((float)$po['ongkir'] ?: '') : ($rfq && $rfq['ongkir'] ? (float)$rfq['ongkir'] : '') ?>">
						<small class="text-muted">Opsional. Masuk PO sebagai item <b>Ongkos kirim</b> (ikut Incoming &amp; Receive Invoice; PPN ikut status PKP supplier).</small>
					</div>
					<div class="col-sm-6 form-group"><label for="poFile">Lampiran PO <small class="text-muted">png / jpg / pdf, boleh lebih dari 1</small></label>
						<?php foreach ($edit ? $edit['lampiran'] : array() as $l) : ?>
							<div class="checkbox" style="margin-top:0"><label><input type="checkbox" name="hapus_lampiran[]" value="<?= (int)$l['id'] ?>"> Hapus <?= html_escape($l['nama']) ?></label></div>
						<?php endforeach ?>
						<?php if ($rfq && $rfq['file_nama'] !== '') : ?>
							<div class="checkbox" style="margin-top:0"><label><input type="checkbox" name="lampiran_rfq" value="1" checked> Sertakan file penawaran <a href="<?= site_url('metode_pembelian/rfq_banding/file/' . (int)$rfq['id'] . '/' . (int)$rfq['sid']) ?>" target="_blank"><?= html_escape($rfq['file_nama']) ?></a></label></div>
						<?php endif ?>
						<input id="poFile" type="file" name="po_lampiran[]" class="form-control input-sm" multiple accept=".png,.jpg,.jpeg,.pdf">
						<div id="poFileList"></div>
					</div>
				</div>
				<div class="row po-kotak" style="margin-left:0;margin-right:0">
					<div class="col-sm-5 form-group"><label for="poMode">Pengambilan PR <span class="text-red">*</span></label>
						<select id="poMode" name="mode_pr" class="form-control input-sm">
							<option value="">- Pilih -</option>
							<option value="penuh" <?= $mode_rfq === 'penuh' ? 'selected' : '' ?>>Penuh · semua sisa PR dibuat di PO ini</option>
							<option value="partial" <?= $mode_rfq === 'partial' ? 'selected' : '' ?>>Partial · sebagian PR, sisanya untuk PO berikutnya</option>
						</select>
					</div>
					<div class="col-sm-7 form-group"><label>&nbsp;</label>
						<p class="text-muted" id="poModeHint">Wajib dipilih: PR dibuat PO sekaligus atau bertahap.</p>
					</div>
				</div>
				<div class="table-responsive">
					<table class="table table-bordered" id="poItems">
						<thead>
							<tr class="bg-blue">
								<th class="text-center" style="width:36px"><input type="checkbox" id="poAll" checked aria-label="Centang semua item"></th>
								<th>Item</th>
								<th style="width:110px">Jenis</th>
								<th class="text-right" style="width:90px">Qty PR</th>
								<th style="width:130px">PO Qty</th>
								<th class="text-right" style="width:150px">Unit Price<br><small>dari harga PR, bisa diedit</small></th>
								<th class="text-right" style="width:120px">Nilai</th>
								<th class="text-right" style="width:110px">PPN <span id="poPpnTh"></span></th>
								<th class="text-right" style="width:120px">Total</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($items as $it) :
								$n = 'item[' . (int)$it['id'] . ']';
								$dari = $rfq ? $rfq['items'][$it['id']] : null;
								$qty = $edit ? $it['qty'] : ($dari ? min((float)$dari['qty'], $it['sisa']) : $it['sisa']);
								$harga = $edit ? $it['harga'] : ($dari ? (float)$dari['harga'] : $it['harga_pr']);
								$diskon = $edit ? $it['diskon'] : 0; ?>
								<tr data-sisa="<?= $it['sisa'] ?>" data-diskon="<?= $diskon ?>" data-hargapr="<?= $it['harga_pr'] ?>">
									<td class="text-center"><input type="checkbox" class="po-on" name="<?= $n ?>[on]" value="1" checked <?= $edit ? 'onclick="return false"' : '' ?> aria-label="Ambil <?= html_escape($it['nama']) ?>"></td>
									<td><b><?= html_escape($it['nama']) ?></b>
										<div class="text-muted"><small><?= html_escape(implode(' · ', array_filter(array($it['no_pr'] ?: $it['so'], $it['kode'], $dari ? $dari['deskripsi'] : $it['spec'])))) ?></small><?php if ($diskon > 0) : ?><br><small>Diskon <?= number_format($diskon) ?></small><?php endif ?></div>
									</td>
									<td><select class="form-control input-sm po-jenis" name="<?= $n ?>[jenis]" aria-label="Jenis">
											<option value="">- Pilih -</option>
											<?php foreach (Po_pr::JENIS_ITEM as $j) : ?><option <?= $edit && $it['jenis'] === $j ? 'selected' : '' ?>><?= $j ?></option><?php endforeach ?>
										</select></td>
									<td class="angka"><?= (float)$it['sisa'] ?> <?= html_escape($it['unit']) ?></td>
									<td>
										<div class="input-group input-group-sm"><input type="number" min="0" step="any" class="form-control text-right po-qty" name="<?= $n ?>[qty]" value="<?= $qty ?>" aria-label="PO Qty"><span class="input-group-addon"><?= html_escape($it['unit']) ?></span></div>
									</td>
									<td><input type="number" min="0" step="any" class="form-control input-sm text-right po-harga" name="<?= $n ?>[harga]" value="<?= $harga ?: '' ?>" aria-label="Unit Price"><small class="po-selisih text-muted"></small></td>
									<td class="angka po-nilai"></td>
									<td class="angka po-ppn"></td>
									<td class="angka po-total"></td>
								</tr>
							<?php endforeach ?>
						</tbody>
						<tfoot>
							<tr>
								<th colspan="6" class="text-right">Total <small class="text-muted" id="poCnt"></small></th>
								<th class="text-right" id="poFNilai"></th>
								<th class="text-right" id="poFPpn"></th>
								<th class="text-right" id="poFTotal"></th>
							</tr>
						</tfoot>
					</table>
				</div>
			</div>
		</div>

		<div class="po-sec">
			<div class="po-h"><span class="po-n">3</span><b>Termin Pembayaran (TOP)</b><small class="text-muted">Total harus 100%</small></div>
			<div class="po-b">
				<p class="po-aturan"><b>DP</b> = dibayar <b>sebelum Incoming</b> (full payment sebelum Incoming = DP 100%). <b>Progress</b> = dibayar <b>setelah Incoming</b> (full payment setelah Incoming = Progress 100%). DP bertahap = tambah beberapa baris DP (mis. DP 10% + DP 20% + Progress 70%); tiap termin DP ditagih penuh di Receive Invoice DP.</p>
				<p>Isi cepat:
					<button type="button" class="btn btn-default btn-sm po-preset" data-grp="75">DP 100%</button>
					<button type="button" class="btn btn-default btn-sm po-preset" data-grp="76">Progress 100%</button>
				</p>
				<div class="table-responsive">
					<table class="table table-bordered" id="poTop">
						<thead>
							<tr class="bg-blue">
								<th style="width:36px">#</th>
								<th style="width:280px">Group TOP</th>
								<th class="text-right" style="width:120px">Progress (%)</th>
								<th class="text-right" style="width:160px">Value</th>
								<th>Keterangan</th>
								<th style="width:48px"></th>
							</tr>
						</thead>
						<tbody></tbody>
						<tfoot>
							<tr>
								<td colspan="2"><button type="button" class="btn btn-primary btn-sm" id="poAddTop"><i class="fa fa-plus"></i> Tambah Termin</button></td>
								<td class="text-right"><b id="poTopPct"></b></td>
								<td class="text-right" id="poTopVal"></td>
								<td colspan="2" id="poTopSts"></td>
							</tr>
						</tfoot>
					</table>
				</div>
			</div>
		</div>

		<div class="po-bar po-bawah">
			<div class="po-tot"><span>Ongkir<b id="poTOng"></b></span><span>Sub Total<b id="poTSub"></b></span><span>PPN<b id="poTPpn"></b></span><span>Total Order<b id="poTTot"></b></span></div>
			<div>
				<a class="btn btn-default btn-sm" href="<?= site_url('purchase_order') ?>"><i class="fa fa-reply"></i> Kembali</a>
				<button type="submit" class="btn btn-success"><i class="fa fa-save"></i> Simpan PO</button>
			</div>
		</div>
	</form>
</div>

<script>
$(function() {
	var SUP = <?= json_encode($supplier, JSON_HEX_TAG | JSON_HEX_AMP) ?>,
		TOP_AWAL = <?= json_encode($edit ? $edit['top'] : ($rfq ? $rfq['top'] : array()), JSON_HEX_TAG | JSON_HEX_AMP) ?>,
		EDIT = <?= json_encode($edit ? array('rek' => (string)$po['rek_nomor'], 'ppn' => (float)$po['total_ppn_persen'] > 0 ? '11' : '0') : null, JSON_HEX_TAG | JSON_HEX_AMP) ?>,
		total = 0,
		nomor = 0,
		f = $('#poNew');

	function rp(v) {
		return Math.round(v).toLocaleString('en-US');
	}

	function rekening() {
		var s = SUP[$('#poSup').val()],
			rek = s ? s.rek : [],
			pilih = $('#poRek').empty();
		$.each(rek, function(i, r) {
			pilih.append($('<option>').val(r.id).text(r.bank + ' · ' + r.nomor + ' a.n. ' + r.nama));
		});
		$('#poRekWrap').toggle(rek.length > 1);
		isiRek();
		$('#poSupHint').text(!s ? 'Pilih dari Master Supplier (hanya supplier aktif).' : (s.nilai ? 'Penilaian ' + s.nilai + ' · ' : '') + (s.pkp ? 'PKP' : 'Non-PKP') + (rek.length ? ', rekening dari master.' : ', belum ada rekening di master.'));
		if (s) $('#poPpn').val(s.pkp ? '11' : '0');
		$('#poPpn option[value="11"]').prop('disabled', !!s && !s.pkp);
	}

	function isiRek() {
		var s = SUP[$('#poSup').val()],
			id = +$('#poRek').val(),
			r = s ? $.grep(s.rek, function(x) {
				return x.id === id;
			})[0] : null;
		$('#poBank').val(r ? r.bank : '');
		$('#poNorek').val(r ? r.nomor : '');
		$('#poAn').val(r ? r.nama : '');
	}

	function hitung() {
		var pkp = $('#poPpn').val() === '11',
			nilai = 0,
			ppn = 0,
			diskon = 0,
			dipilih = 0,
			baris = $('#poItems tbody tr');
		baris.each(function() {
			var tr = $(this),
				on = tr.find('.po-on').prop('checked'),
				harga = +tr.find('.po-harga').val() || 0,
				v = on ? (+tr.find('.po-qty').val() || 0) * harga : 0,
				potong = on ? +tr.data('diskon') || 0 : 0,
				p = pkp ? Math.round((v - potong) * 0.11) : 0,
				pr = +tr.data('hargapr'),
				d = harga - pr;
			tr.toggleClass('po-off', !on).find('.po-qty, .po-harga, .po-jenis').prop('disabled', !on);
			tr.find('.po-nilai').text(on ? rp(v) : '-');
			tr.find('.po-ppn').text(on ? rp(p) : '-');
			tr.find('.po-total').text(on ? rp(v - potong + p) : '-');
			var tanda = d > 0 ? '+' : '';
			tr.find('.po-selisih').text(!pr ? 'Harga PR: -' : 'Harga PR ' + rp(pr) + ' ');
			if (pr && harga && d) tr.find('.po-selisih').append($('<b>').addClass(d > 0 ? 'text-red' : 'text-green').text(tanda + rp(d) + ' (' + tanda + Math.round(d / pr * 1000) / 10 + '%)'));
			nilai += v;
			ppn += p;
			diskon += potong;
			if (on) dipilih++;
		});
		$('#poPpnTh').text(pkp ? '11%' : '0%');
		$('#poPpnHint').text(pkp ? 'PPN 11%; Nomor Faktur Pajak wajib di Receive Invoice.' : 'Tanpa PPN; Faktur Pajak tidak diperlukan.');
		var ongkir = +$('#poOngkir').val() || 0,
			ppnOngkir = pkp ? Math.round(ongkir * 0.11) : 0;
		nilai += ongkir;
		ppn += ppnOngkir;
		total = nilai - diskon + ppn;
		$('#poCnt').text('(' + dipilih + ' dari ' + baris.length + ' item)');
		$('#poFNilai, #poTSub').text(rp(nilai));
		$('#poFPpn, #poTPpn').text(rp(ppn));
		$('#poFTotal, #poTTot').text(rp(total));
		$('#poTOng').text(rp(ongkir));
		hitungTop();
	}

	function hitungTop() {
		var persen = 0;
		$('#poTop tbody tr').each(function(i) {
			var p = +$(this).find('.po-pct').val() || 0;
			persen += p;
			$(this).find('.po-no').text(i + 1);
			var v = $(this).find('.po-val');
			if (document.activeElement !== v[0]) v.val(Math.round(total * p / 100));
		});
		persen = Math.round(persen * 100) / 100;
		$('#poTopPct').text(persen + '%');
		$('#poTopVal').text(rp(total * persen / 100));
		var ada = $('#poTop tbody tr').length;
		$('#poTopSts').attr('class', persen === 100 ? 'text-green' : 'text-red')
			.text(!ada ? 'Belum ada termin. Pakai Isi cepat atau Tambah Termin.' : persen === 100 ? 'Total 100%' : persen < 100 ? 'Kurang ' + Math.round((100 - persen) * 100) / 100 + '%' : 'Lebih ' + Math.round((persen - 100) * 100) / 100 + '%');
	}

	function termin(grp, pct, ket) {
		var n = 'top[' + (nomor++) + ']';
		var tr = $('<tr><td class="po-no"></td>' +
			'<td><select class="form-control input-sm" aria-label="Group TOP" name="' + n + '[group]"><option value="75">DP · dibayar sebelum Incoming</option><option value="76">Progress · dibayar setelah Incoming</option></select></td>' +
			'<td><input type="number" min="0" max="100" step="any" class="form-control input-sm text-right po-pct" aria-label="Progress persen" name="' + n + '[progress]"></td>' +
			'<td><input type="number" min="0" step="any" class="form-control input-sm text-right po-val" aria-label="Value"></td>' +
			'<td><input class="form-control input-sm" maxlength="500" aria-label="Keterangan" name="' + n + '[keterangan]" placeholder="opsional"></td>' +
			'<td class="text-center"><button type="button" class="btn btn-danger btn-xs po-del" title="Hapus termin"><i class="fa fa-trash"></i></button></td></tr>');
		tr.find('select').val(String(grp));
		tr.find('.po-pct').val(pct);
		tr.find('[name$="[keterangan]"]').val(ket || '');
		$('#poTop tbody').append(tr);
	}

	$('.po-preset').on('click', function() {
		var grp = $(this).data('grp');
		$('#poTop tbody').empty();
		termin(grp, 100, grp === 75 ? 'Full payment sebelum Incoming' : 'Full payment setelah Incoming');
		hitungTop();
	});
	$('#poAddTop').on('click', function() {
		var sisa = 100;
		$('#poTop .po-pct').each(function() {
			sisa -= +this.value || 0;
		});
		termin($('#poTop tbody tr').length ? 76 : 75, Math.max(0, Math.round(sisa * 100) / 100), '');
		hitungTop();
	});
	$('#poTop').on('click', '.po-del', function() {
		$(this).closest('tr').remove();
		hitungTop();
	}).on('input', '.po-pct', hitungTop).on('change', '.po-val', function() {
		$(this).closest('tr').find('.po-pct').val(total ? Math.round(this.value / total * 10000) / 100 : 0);
		this.blur();
		hitungTop();
	});

	$('#poMode').on('change', function() {
		var penuh = this.value === 'penuh';
		if (penuh) {
			$('#poItems .po-on').prop('checked', true);
			$('#poItems tbody tr').each(function() {
				$(this).find('.po-qty').val($(this).data('sisa'));
			});
		}
		$('#poAll, #poItems .po-on').prop('disabled', false);
		$('#poItems .po-qty').prop('readonly', penuh);
		$('#poItems .po-on, #poAll').off('click.kunci').on('click.kunci', function(e) {
			if (penuh) e.preventDefault();
		});
		$('#poModeHint').text(penuh ? 'Semua item dan qty sisa PR masuk PO ini.' : this.value === 'partial' ? 'Pilih item / kurangi PO Qty. Sisanya tetap tampil sebagai Partial di Pilih PR.' : 'Wajib dipilih: PR dibuat PO sekaligus atau bertahap.');
		hitung();
	});
	$('#poAll').on('change', function() {
		$('#poItems .po-on').prop('checked', this.checked);
		hitung();
	});
	$('#poItems').on('input change', '.po-on, .po-qty, .po-harga', hitung);
	$('#poOngkir').on('input', hitung);
	$('#poPpn').on('change', hitung);
	$('#poSup').on('change', function() {
		rekening();
		hitung();
	});
	$('#poRek').on('change', isiRek);

	// File terpilih ditampilkan satu per satu; memilih lagi menambah, bukan mengganti.
	var berkas = new DataTransfer();
	function gambarBerkas() {
		$('#poFile')[0].files = berkas.files;
		$('#poFileList').empty();
		$.each(berkas.files, function(i, b) {
			$('<span class="po-file">').append($('<i class="fa">').addClass(/\.pdf$/i.test(b.name) ? 'fa-file-pdf-o text-red' : 'fa-file-image-o text-blue'), ' ', document.createTextNode(b.name),
				$('<button type="button">').attr({'data-i': i, 'aria-label': 'Hapus ' + b.name, title: 'Hapus'}).html('&times;')).appendTo('#poFileList');
		});
	}
	$('#poFile').on('change', function() {
		var tolak = [];
		$.each($.makeArray(this.files), function(i, b) {
			if (!/\.(png|jpe?g|pdf)$/i.test(b.name)) return tolak.push(b.name);
			var ada = $.grep($.makeArray(berkas.files), function(x) { return x.name === b.name && x.size === b.size; }).length;
			if (!ada) berkas.items.add(b);
		});
		gambarBerkas();
		if (tolak.length) swal('Format tidak didukung', 'Lampiran PO hanya png, jpg, atau pdf. Ditolak: ' + tolak.join(', '), 'error');
	});
	$('#poFileList').on('click', 'button', function() {
		berkas.items.remove(+$(this).data('i'));
		gambarBerkas();
	});

	f.on('submit', function(e) {
		e.preventDefault();
		var btn = f.find('[type=submit]').prop('disabled', true);
		$.ajax({
			type: 'post',
			url: '<?= site_url('purchase_order/' . ($edit ? 'po_edit' : 'po_create') . '/save') ?>',
			data: new FormData(this),
			processData: false,
			contentType: false,
			dataType: 'json'
		}).done(function(r) {
			sessionStorage.removeItem('po_alasan');
			swal({ title: 'Tersimpan', text: r.msg, type: 'success' }, function() {
				window.location.href = '<?= site_url('purchase_order') ?>';
			});
		}).fail(function(x) {
			btn.prop('disabled', false);
			swal('Gagal', (x.responseJSON && x.responseJSON.msg) || 'Proses gagal.', 'error');
		});
	});

	$('#poAlasan').val(sessionStorage.getItem('po_alasan') || '');
	$.each(TOP_AWAL, function(i, t) {
		termin(t.grp === 'DP' ? 75 : 76, t.pct, t.ket);
	});
	rekening();
	if (EDIT) {
		$('#poRek option').filter(function() {
			return this.text.split(' · ')[1].split(' a.n. ')[0] === EDIT.rek;
		}).prop('selected', true);
		isiRek();
		$('#poPpn').val(EDIT.ppn);
	}
	$('#poMode').trigger('change');
});
</script>
