<?php
$ENABLE_ADD     = has_permission('Purchase_Request.Add');
$ENABLE_MANAGE  = has_permission('Purchase_Request.Manage');
$ENABLE_VIEW    = has_permission('Purchase_Request.View');
$ENABLE_DELETE  = has_permission('Purchase_Request.Delete');
?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/chosen/1.8.7/chosen.min.css" integrity="sha512-yVvxUQV0QESBt1SyZbNJMAwyKvFTLMyXSyBHDO4BG5t7k/Lw34tyqlSDlKIrIENIzCl+RVUNjmCPG+V/GMesRw==" crossorigin="anonymous" referrerpolicy="no-referrer" />
<?php $this->load->view('purchase_order/_form_css'); ?>
<div class="box box-primary">
	<div class="box-body">
		<form id="data-form" method="post">
			<input type="hidden" name="so_number" value="<?= html_escape(implode(',', $results['param'])) ?>">
			<input type="hidden" id="no_surat" name="no_surat">
			<h3 style="margin:0 0 12px">Purchase Order</h3>
			<div class="input_fields_wrap2">
				<div class="po-sec">
					<div class="po-h"><span class="po-n">1</span><b>Data PO</b></div>
					<div class="po-b">
						<div class="row">
							<div class="col-sm-4 form-group">
								<label for="no_po">No. PO</label>
								<input type="text" class="form-control input-sm" id="no_po" name="no_po" readonly placeholder="Otomatis saat disimpan">
							</div>
							<div class="col-sm-4 form-group">
								<label for="tanggal">Tanggal PO <span class="text-red">*</span></label>
								<input type="text" class="form-control input-sm" id="tanggal" name="tanggal" required autocomplete="off" placeholder="yyyy-mm-dd">
							</div>
							<div class="col-sm-4 form-group">
								<label for="select_curr">Currency <span class="text-red">*</span></label>
								<select id="select_curr" name="matauang" class="form-control input-sm" required>
									<option value="">- Currency -</option>
									<?php foreach ($results['mata_uang'] as $mata_uang) : ?>
										<option value="<?= html_escape($mata_uang->kode) ?>"><?= html_escape(strtoupper($mata_uang->kode)) ?></option>
									<?php endforeach ?>
								</select>
							</div>
						</div>
						<div class="row">
							<div class="col-sm-4 form-group">
								<label for="supplier">Supplier <span class="text-red">*</span></label>
								<select id="supplier" name="supplier" class="form-control input-sm" required>
									<option value="">- Supplier -</option>
									<?php foreach ($results['list_supplier'] as $supplier) : ?>
										<option value="<?= html_escape($supplier->kode_supplier) ?>"><?= html_escape(strtoupper($supplier->nama)) ?></option>
									<?php endforeach ?>
								</select>
							</div>
							<div class="col-sm-4 form-group">
								<label for="select_department">Department <span class="text-red">*</span></label>
								<select id="select_department" name="dept[]" class="form-control input-sm" multiple required data-placeholder="- Department -">
									<?php foreach ($results['list_department'] as $item) : ?>
										<option value="<?= html_escape($item->id) ?>"><?= html_escape(strtoupper($item->nm_dept . ' - ' . $item->nm_comp)) ?></option>
									<?php endforeach ?>
								</select>
							</div>
							<div class="col-sm-4 form-group">
								<label for="term">Payment Term</label>
								<input type="text" class="form-control input-sm" id="term" name="term" required>
							</div>
							<div class="col-sm-4 form-group" id="ubahloi">
								<label for="loi">Local / Import <span class="text-red">*</span></label>
								<select id="loi" name="loi" class="form-control input-sm select" onchange="get_kurs()" required>
									<option value="">--Pilih--</option>
									<option value="Import">Import</option>
									<option value="Lokal">Lokal</option>
								</select>
							</div>
						</div>
						<div hidden>
							<select id="no_pr" name="no_pr"><option value="0">List Empty</option></select>
							<select id="cif" name="cif">
								<option value="">--Pilih--</option>
								<option value="CIF">CIF</option>
								<option value="FOB">FOB</option>
								<option value="LOCO">LOCO</option>
								<option value="DDU">DDU</option>
								<option value="FRANCO">FRANCO</option>
							</select>
							<div class="form-group"><input type="text" id="expect_tanggal" name="expect_tanggal" readonly></div>
							<input type="text" id="note_ket" name="note_ket">
						</div>
						<div class="row">
							<?php require_once dirname(__DIR__) . '/libraries/Po_v2.php'; if (Po_v2::active()) $this->load->view('purchase_order/_po_v2'); ?>
							<?php $this->load->view('purchase_order/_sumber_rfq', array(
								'rfq_ctx' => isset($results['rfq_ctx']) ? $results['rfq_ctx'] : null,
								'consultant' => $results['getitemso'] && !array_diff(array_column($results['getitemso'], 'tipe_pr'), array('project consultant')),
							)); ?>
						</div>
					</div>
				</div>

				<div class="po-sec">
					<div class="po-h"><span class="po-n">2</span><b>Item</b></div>
					<div class="po-b">
						<input type="hidden" class="count_all_prod" value="<?= count($results['getitemso']) ?>">
						<div class="table-responsive">
							<table class="table table-bordered table-striped" id="poLamaItems">
								<thead>
									<tr class="bg-blue">
										<th class="text-center" style="width:36px"><input type="checkbox" id="select_all" checked aria-label="Centang semua item"></th>
										<th>Item</th>
										<th class="text-right" style="width:70px">Qty PR</th>
										<th class="text-right" style="width:80px">PO Qty</th>
										<th class="text-center" style="width:80px">Satuan</th>
										<th class="text-right" style="width:130px">Unit Price<br><small>belum termasuk PPN</small></th>
										<th class="text-right" style="width:130px">Nilai Barang</th>
										<th style="width:150px">Discount</th>
										<th style="width:150px">PPN</th>
										<th class="text-right" style="width:130px">Total + PPN</th>
										<th style="width:130px">Note</th>
									</tr>
								</thead>
								<tbody>
									<?php
									$key = 0;
									foreach ($results['getitemso'] as $value) :
										// Sisa = qty PR dikurangi yang sudah di-PO; tipe disaring karena idpr tabel PR berbeda bisa sama.
										$sisa = $value->propose_purchase - $this->db->query("SELECT COALESCE(SUM(qty), 0) AS q FROM dt_trans_po WHERE idpr = ? AND COALESCE(tipe, '') = ?", array($value->id, $value->tipe_pr))->row()->q;
										if ($sisa <= 0) continue;
										$key++;

										$harga = 0;
										$total = 0;
										$readonly = '';
										if ($value->tipe_pr == 'project consultant') {
											$sumber = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header a', ['id' => $value->id])->row();
											$harga = $sumber ? $sumber->grand_total : 0;
											$total = $harga;
											$readonly = 'readonly';
										} elseif ($value->tipe_pr == 'pr depart') {
											$sumber = $this->db->get_where('rutin_non_planning_detail', ['id' => $value->id])->row();
											$harga = $sumber ? $sumber->harga : 0;
											$total = $harga * $sisa;
											$readonly = 'readonly';
										} elseif ($value->tipe_pr == '') {
											$sumber = $this->db->get_where('material_planning_base_on_produksi_detail', ['id' => $value->id])->row();
											$harga = $sumber ? $sumber->price_ref : 0;
											$total = $harga * $sisa;
											$readonly = 'readonly';
										}

										$n = 'dt[' . $key . ']';
										$kode = $value->code . $value->code1;
										$satuan = array_unique(array_filter(array(ucfirst((string)$value->unit_measure), ucfirst($value->packing_unit . $value->packing_unit2)))); ?>
										<tr>
											<td class="text-center"><input type="checkbox" name="<?= $n ?>[checked_point]" class="checked_point" data-no="<?= $key ?>" value="<?= $key ?>" checked aria-label="Ambil item <?= $key ?>"></td>
											<td>
												<b><?= html_escape($value->nm_material) ?></b>
												<?php if ($kode !== '' && $kode !== (string)$value->nm_material) : ?><div class="text-muted"><small><?= html_escape($kode) ?></small></div><?php endif ?>
												<input type="text" class="form-control input-sm" style="margin-top:4px" name="<?= $n ?>[description]" id="dt_description_<?= $key ?>" value="<?= html_escape($value->catatan ?? '') ?>" maxlength="255" placeholder="Description" aria-label="Description">
												<input type="hidden" id="dt_idpr_<?= $key ?>" name="<?= $n ?>[idpr]" value="<?= html_escape($value->id) ?>">
												<input type="hidden" id="dt_tipe_pr_<?= $key ?>" name="<?= $n ?>[tipe_pr]" value="<?= html_escape($value->tipe_pr) ?>">
												<input type="hidden" id="dt_no_pr_<?= $key ?>" name="<?= $n ?>[no_pr]" value="">
												<input type="hidden" id="dt_idmaterial_<?= $key ?>" name="<?= $n ?>[idmaterial]" value="<?= html_escape($value->id_material) ?>">
												<input type="hidden" id="dt_namamaterial_<?= $key ?>" name="<?= $n ?>[namamaterial]" value="<?= html_escape($value->nm_material) ?>">
												<input type="hidden" id="dt_kode_barang_<?= $key ?>" name="<?= $n ?>[kode_barang]" value="<?= html_escape($kode) ?>">
												<input type="hidden" id="dt_panjang_<?= $key ?>" name="<?= $n ?>[panjang]">
												<input type="hidden" id="dt_lebar_<?= $key ?>" name="<?= $n ?>[lebar]">
												<input type="hidden" id="dt_width_<?= $key ?>" name="<?= $n ?>[width]" value="0">
												<input type="hidden" id="dt_length_<?= $key ?>" name="<?= $n ?>[length]" value="0">
												<input type="hidden" id="dt_totalweight_<?= $key ?>" name="<?= $n ?>[totalweight]" value="0">
												<input type="hidden" id="dt_ratelme_<?= $key ?>" name="<?= $n ?>[ratelme]" value="">
												<input type="hidden" id="dt_alloyprice_<?= $key ?>" name="<?= $n ?>[alloyprice]">
												<input type="hidden" id="dt_fabcost_<?= $key ?>" name="<?= $n ?>[fabcost]">
												<input type="hidden" class="pajak" id="dt_pajak_<?= $key ?>" name="<?= $n ?>[pajak]">
												<input type="hidden" id="dt_diskon_<?= $key ?>" name="<?= $n ?>[diskon]">
												<input type="hidden" class="ch_diskon" id="dt_ch_diskon_<?= $key ?>">
												<input type="hidden" class="ch_pajak" id="dt_ch_pajak_<?= $key ?>">
												<input type="hidden" class="ch_jumlah" id="dt_ch_jumlah_<?= $key ?>">
												<input type="hidden" class="ch_ppn" id="dt_ch_ppn_<?= $key ?>">
											</td>
											<td><input type="text" class="form-control input-sm text-right" id="dt_pr_<?= $key ?>" name="<?= $n ?>[pr]" value="<?= $sisa ?>" readonly aria-label="Qty PR"></td>
											<td><input type="text" class="form-control input-sm text-right" id="dt_qty_<?= $key ?>" name="<?= $n ?>[qty]" value="<?= $sisa ?>" onkeyup="HitAmmount(<?= $key ?>)" aria-label="PO Qty"></td>
											<td class="text-center"><?= html_escape(implode(' / ', $satuan)) ?></td>
											<td><input type="text" class="form-control input-sm text-right autoNumeric3" id="dt_hargasatuan_<?= $key ?>" name="<?= $n ?>[hargasatuan]" onkeyup="HitAmmount(<?= $key ?>)" value="<?= number_format($harga, 2) ?>" <?= $readonly ?> aria-label="Unit Price"></td>
											<td><input type="text" class="form-control input-sm text-right ch_jumlah_ex" id="dt_jumlahharga_<?= $key ?>" name="<?= $n ?>[jumlahharga]" value="<?= number_format($total, 2) ?>" readonly aria-label="Nilai Barang"></td>
											<td>
												<div class="input-group input-group-sm"><span class="input-group-addon">%</span><input type="text" class="form-control text-right auto_num disc_persen" id="disc_persen_<?= $key ?>" name="<?= $n ?>[disc_persen]" data-key="<?= $key ?>" aria-label="Discount persen"></div>
												<div class="input-group input-group-sm"><span class="input-group-addon">Nilai</span><input type="text" class="form-control text-right auto_num disc_num" id="disc_num_<?= $key ?>" name="<?= $n ?>[disc_num]" data-key="<?= $key ?>" aria-label="Nilai discount"></div>
											</td>
											<td>
												<select class="form-control input-sm" id="dt_ppn_<?= $key ?>" name="<?= $n ?>[ppn]" onchange="CariPPN(<?= $key ?>)" aria-label="PPN">
													<option value="">- Pilih -</option>
													<option value="Y">Ya</option>
													<option value="N">Tidak</option>
												</select>
												<div class="input-group input-group-sm"><span class="input-group-addon">%</span><input type="text" class="form-control text-right ch_per_ppn cng_persen_ppn" id="dt_persen_ppn_<?= $key ?>" name="<?= $n ?>[persen_ppn]" data-key="<?= $key ?>" readonly aria-label="PPN persen"></div>
												<div class="input-group input-group-sm"><span class="input-group-addon">Nilai</span><input type="text" class="form-control text-right auto_num ch_ppn cng_nilai_ppn" id="dt_nilai_ppn_<?= $key ?>" name="<?= $n ?>[nilai_ppn]" data-key="<?= $key ?>" readonly aria-label="Nilai PPN"></div>
											</td>
											<td><input type="text" class="form-control input-sm text-right ch_jumlah_ex2" id="dt_totalharga_<?= $key ?>" name="<?= $n ?>[totalharga]" value="<?= number_format($total, 2) ?>" readonly aria-label="Total + PPN"></td>
											<td><input type="text" class="form-control input-sm" id="dt_note_<?= $key ?>" name="<?= $n ?>[note]" aria-label="Note"></td>
										</tr>
									<?php endforeach ?>
									<?php if (!$key) : ?><tr><td colspan="11" class="text-center text-muted">Tidak ada sisa item pada PR ini.</td></tr><?php endif ?>
								</tbody>
							</table>
						</div>
						<div class="row">
							<div class="col-sm-6 form-group">
								<label for="poLamaNote">Keterangan</label>
								<textarea id="poLamaNote" name="note" class="form-control" rows="5"></textarea>
							</div>
							<div class="col-sm-6" id="poLamaTotal">
								<div class="form-group row">
									<label class="col-sm-4" for="hargatotal">Sub Total<br><small class="text-muted">sebelum discount &amp; PPN</small></label>
									<div class="col-sm-8" id="ForHarga"><input type="text" class="form-control input-sm text-right" id="hargatotal" name="hargatotal" readonly required></div>
								</div>
								<div class="form-group row">
									<label class="col-sm-4" for="totaldisc">Total Discount</label>
									<div class="col-sm-3"><div class="input-group input-group-sm"><span class="input-group-addon">%</span><input type="text" class="form-control text-right auto_num" id="persendisc" name="persendisc" onblur="cariTotal()" required aria-label="Total discount persen"></div></div>
									<div class="col-sm-5"><div class="input-group input-group-sm"><span class="input-group-addon">Nilai</span><input type="text" class="form-control text-right auto_num" id="totaldisc" name="totaldisc" onblur="cariTotal()" required></div></div>
								</div>
								<div class="form-group row">
									<label class="col-sm-4" for="totalppn">Total PPN</label>
									<div class="col-sm-3"><div class="input-group input-group-sm"><span class="input-group-addon">%</span><input type="text" class="form-control text-right auto_num" id="persenppn" name="persenppn" onblur="cariTotal()" required aria-label="Total PPN persen"></div></div>
									<div class="col-sm-5"><div class="input-group input-group-sm"><span class="input-group-addon">Nilai</span><input type="text" class="form-control text-right auto_num" id="totalppn" name="totalppn" onblur="cariTotal()" required></div></div>
								</div>
								<div id="ForDiskon" hidden><input type="text" id="diskontotal" name="diskontotal" readonly></div>
								<div class="form-group row">
									<label class="col-sm-4" for="kirim">Biaya Kirim</label>
									<div class="col-sm-8" id="ForTax">
										<input type="hidden" id="taxtotal" name="taxtotal">
										<input type="text" class="form-control input-sm text-right" id="kirim" name="kirim" onblur="cariTotal()" required>
									</div>
								</div>
								<div class="form-group row">
									<label class="col-sm-4" for="subtotal">Total Order</label>
									<div class="col-sm-8" id="ForSum"><input type="text" class="form-control text-right" style="font-weight:700" id="subtotal" name="subtotal" readonly required></div>
								</div>
							</div>
						</div>
					</div>
				</div>

				<div class="po-sec">
					<div class="po-h"><span class="po-n">3</span><b>Term of Payment (TOP)</b>
						<button type="button" class="btn btn-sm btn-primary add_top" style="margin-left:auto"><i class="fa fa-plus"></i> Add TOP</button>
					</div>
					<div class="po-b">
						<input type="hidden" name="num_top" class="num_top">
						<table class="table table-bordered">
							<thead class="bg-blue">
								<tr>
									<th style="width:25%">Group TOP</th>
									<th class="text-right" style="width:15%">Progress (%)</th>
									<th class="text-right" style="width:20%">Value</th>
									<th>Keterangan</th>
									<th class="text-center" style="width:80px">Action</th>
								</tr>
							</thead>
							<tbody class="list_tbody_top"></tbody>
						</table>
					</div>
				</div>

				<div class="text-right">
					<a class="btn btn-default" href="<?= site_url('purchase_order/addPurchaseOrder') ?>"><i class="fa fa-reply"></i> Kembali</a>
					<button type="submit" class="btn btn-success" name="save" id="simpan-com"><i class="fa fa-save"></i> Simpan</button>
				</div>
			</div>
		</form>
	</div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/chosen/1.8.7/chosen.jquery.min.js" integrity="sha512-rMGGF4wg1R73ehtnxXBt5mbUfN9JUJwbk21KMlnLZDJh7BkPmeovBuddZCENJddHYYMkCh9hPFnPmS9sspki8g==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script type="text/javascript">
	//$('#input-kendaraan').hide();
	var base_url = '<?php echo base_url(); ?>';
	var active_controller = '<?php echo ($this->uri->segment(1)); ?>';
	var num_top = getNum($('.num_top').val());
	$(document).ready(function() {

		TotalSemua()


		$('.auto_num').autoNumeric('init');

		var max_fields2 = 10; //maximum input boxes allowed
		var wrapper2 = $(".input_fields_wrap2"); //Fields wrapper
		var add_button2 = $(".add_field_button2"); //Add button ID	

		$('.datepicker').datepicker({
			dateFormat: 'yy-mm-dd',
			changeMonth: true,
			changeYear: true,
		});

		$(document).on('click', '.checked_point', function() {
			var no = $(this).data('no');

			if ($(this).prop('checked') === true) {
				$('input[name="dt[' + no + '][description]"]').prop('readonly', false);
				$('input[name="dt[' + no + '][description]"]').val('');

				$('input[name="dt[' + no + '][qty]"]').prop('readonly', false);
				$('input[name="dt[' + no + '][qty]"]').val('');

				$('input[name="dt[' + no + '][hargasatuan]"]').prop('readonly', false);
				$('input[name="dt[' + no + '][hargasatuan]"]').val('');

				$('input[name="dt[' + no + '][ppn]"]').prop('disabled', false);
				$('input[name="dt[' + no + '][ppn]"]').val('');

				$('input[name="dt[' + no + '][jumlahharga]"]').val('0');

				$('input[name="dt[' + no + '][disc_persen]"]').prop('readonly', false);
				$('input[name="dt[' + no + '][disc_persen]"]').val('0');

				$('input[name="dt[' + no + '][disc_num]"]').prop('readonly', false);
				$('input[name="dt[' + no + '][disc_num]"]').val('0');

				$('input[name="dt[' + no + '][nilai_ppn]"]').val('0');

				$('input[name="dt[' + no + '][persen_ppn]"]').val('0');

				$('input[name="dt[' + no + '][totalharga]"]').val('0');

				$('input[name="dt[' + no + '][note]"]').prop('readonly', false);
				$('input[name="dt[' + no + '][note]"]').val('');
			} else {
				$('input[name="dt[' + no + '][description]"]').prop('readonly', true);
				$('input[name="dt[' + no + '][description]"]').val('');

				$('input[name="dt[' + no + '][qty]"]').prop('readonly', true);
				$('input[name="dt[' + no + '][qty]"]').val('');

				$('input[name="dt[' + no + '][hargasatuan]"]').prop('readonly', true);
				$('input[name="dt[' + no + '][hargasatuan]"]').val('');

				$('input[name="dt[' + no + '][ppn]"]').prop('disabled', true);
				$('input[name="dt[' + no + '][ppn]"]').val('');

				$('input[name="dt[' + no + '][jumlahharga]"]').val('0');

				$('input[name="dt[' + no + '][disc_persen]"]').prop('readonly', true);
				$('input[name="dt[' + no + '][disc_persen]"]').val('0');

				$('input[name="dt[' + no + '][disc_num]"]').prop('readonly', true);
				$('input[name="dt[' + no + '][disc_num]"]').val('0');

				$('input[name="dt[' + no + '][nilai_ppn]"]').val('0');

				$('input[name="dt[' + no + '][persen_ppn]"]').val('0');

				$('input[name="dt[' + no + '][totalharga]"]').val('0');

				$('input[name="dt[' + no + '][note]"]').prop('readonly', true);
				$('input[name="dt[' + no + '][note]"]').val('');
			}

			TotalSemua()
		});

		$('#select_all').change(function() {
			var count_all_prod = $('.count_all_prod').val();
			// If the checkbox being changed is checked
			if ($(this).prop('checked')) {
				// Set all checkboxes to checked
				$('input[type="checkbox"]').prop('checked', true);
				for (var i = 1; i <= count_all_prod; i++) {
					$('input[name="dt[' + i + '][description]"]').prop('readonly', false);
					$('input[name="dt[' + i + '][description]"]').val('');

					$('input[name="dt[' + i + '][qty]"]').prop('readonly', false);
					$('input[name="dt[' + i + '][qty]"]').val('');

					$('input[name="dt[' + i + '][hargasatuan]"]').prop('readonly', false);
					$('input[name="dt[' + i + '][hargasatuan]"]').val('');

					$('input[name="dt[' + i + '][ppn]"]').prop('disabled', false);
					$('input[name="dt[' + i + '][ppn]"]').val('');

					$('input[name="dt[' + i + '][jumlahharga]"]').val('0');

					$('input[name="dt[' + i + '][disc_persen]"]').prop('readonly', false);
					$('input[name="dt[' + i + '][disc_persen]"]').val('0');

					$('input[name="dt[' + i + '][disc_num]"]').prop('readonly', false);
					$('input[name="dt[' + i + '][disc_num]"]').val('0');

					$('input[name="dt[' + i + '][nilai_ppn]"]').val('0');

					$('input[name="dt[' + i + '][persen_ppn]"]').val('0');

					$('input[name="dt[' + i + '][totalharga]"]').val('0');

					$('input[name="dt[' + i + '][note]"]').prop('readonly', false);
					$('input[name="dt[' + i + '][note]"]').val('');
				}
			} else {
				// If the checkbox being changed is unchecked, uncheck all checkboxes
				$('input[type="checkbox"]').prop('checked', false);
				for (var i = 1; i <= count_all_prod; i++) {
					$('input[name="dt[' + i + '][description]"]').prop('readonly', true);
					$('input[name="dt[' + i + '][description]"]').val('');

					$('input[name="dt[' + i + '][qty]"]').prop('readonly', true);
					$('input[name="dt[' + i + '][qty]"]').val('');

					$('input[name="dt[' + i + '][hargasatuan]"]').prop('readonly', true);
					$('input[name="dt[' + i + '][hargasatuan]"]').val('');

					$('input[name="dt[' + i + '][ppn]"]').prop('disabled', true);
					$('input[name="dt[' + i + '][ppn]"]').val('');

					$('input[name="dt[' + i + '][jumlahharga]"]').val('0');

					$('input[name="dt[' + i + '][disc_persen]"]').prop('readonly', true);
					$('input[name="dt[' + i + '][disc_persen]"]').val('0');

					$('input[name="dt[' + i + '][disc_num]"]').prop('readonly', true);
					$('input[name="dt[' + i + '][disc_num]"]').val('0');

					$('input[name="dt[' + i + '][nilai_ppn]"]').val('0');

					$('input[name="dt[' + i + '][persen_ppn]"]').val('0');

					$('input[name="dt[' + i + '][totalharga]"]').val('0');

					$('input[name="dt[' + i + '][note]"]').prop('readonly', true);
					$('input[name="dt[' + i + '][note]"]').val('');
				}
			}
		});

		$(document).on('change', '#id_suplier', function() {
			let id_suplier = $('#id_suplier').val();
			$.ajax({
				type: "POST",
				url: siteurl + 'purchase_order/getPR',
				data: {
					'id_suplier': id_suplier
				},
				cache: false,
				dataType: 'json',
				success: function(data) {
					$('#no_pr').html(data.option).trigger("chosen:updated");
				}
			});
		});

		$(document).on('change', '#no_pr', function() {
			let loi = $('#loi').val();
			let no_pr = $(this).val();
			$.ajax({
				type: "POST",
				url: siteurl + 'purchase_order/AddMaterial_Direct',
				data: {
					'loi': loi,
					'no_pr': no_pr
				},
				cache: false,
				dataType: 'json',
				success: function(data) {
					$('#data_request').html(data.list_mat);
					$(".bilangan-desimal").maskMoney();
					$('.autoNumeric3').autoNumeric('init', {
						vMin: 0
					});
					$('.autoNumeric').autoNumeric();
					$('#expect_tanggal').val(data.min_date);
				}
			});
		});

		$(document).on('click', '.hapus_baris', function() {
			$(this).parent().parent().remove();
			SumDel();
		});

		$('#simpan-com').click(function(e) {
			e.preventDefault();
			var deskripsi = $('#deskripsi').val();
			var tanggal = $('#tanggal').val();
			var loi = $('#loi').val();
			var term = $('#term').val();
			var cif = $('#cif').val();
			var pajak = $('.pajak').val();
			var supplier = $('#supplier').val();
			var department = $('#select_department').val();
			var delivery_date = $('.delivery_date').val()
			var currency = $('#select_curr').val()

			var ttl_persen_top = 0;
			$('.input_progress').each(function() {
				var progress = $(this).val();
				if (progress !== '') {
					progress = progress.split(',').join('');
					progress = parseFloat(progress);

					ttl_persen_top += progress;
				}
			});


			var data, xhr;
			if (loi == '' || loi == null) {
				swal("Warning", "Form Tidak Boleh Kosong :)", "error");
				return false;
			} else if (tanggal == '' || tanggal == null) {
				swal("Warning", "Tanggal Tidak Boleh Kosong :)", "error");
				return false;
			} else if (supplier == '' || supplier == null) {
				swal("Warning", "Supplier tidak boleh kosong  :)", "error");
				return false;
			} else if (select_department == '' || select_department == null) {
				swal("Warning", "Department tidak boleh kosong  :)", "error");
				return false;
			} else if (currency == '' || currency == null) {
				swal("Warning", "Currency tidak boleh kosong  :)", "error");
				return false;
			} else if (ttl_persen_top > 100) {
				swal("Warning", "Total TOP tidak boleh lebih dari 100%", "error");
				return false;
			} else {
				swal({
						title: "Are you sure?",
						text: "You will not be able to process again this data!",
						type: "warning",
						showCancelButton: true,
						confirmButtonClass: "btn-danger",
						confirmButtonText: "Yes, Process it!",
						cancelButtonText: "No, cancel process!",
						closeOnConfirm: true,
						closeOnCancel: false
					},
					function(isConfirm) {
						if (isConfirm) {

							var formData = new FormData($('#data-form')[0]);
							var baseurl = siteurl + 'purchase_order/SaveNew';
							$.ajax({
								url: baseurl,
								type: "POST",
								data: formData,
								cache: false,
								dataType: 'json',
								processData: false,
								contentType: false,
								success: function(data) {
									if (data.status == 1) {
										swal({
											title: "Save Success!",
											text: data.pesan,
											type: "success",
											timer: 5000,
											showCancelButton: false,
											showConfirmButton: false,
											allowOutsideClick: false
										});
										window.location.href = base_url + active_controller;
									} else {

										if (data.status == 2) {
											swal({
												title: "Save Failed!",
												text: data.pesan,
												type: "warning",
												timer: 5000,
												showCancelButton: false,
												showConfirmButton: false,
												allowOutsideClick: false
											});
										} else {
											swal({
												title: "Save Failed!",
												text: data.pesan,
												type: "warning",
												timer: 5000,
												showCancelButton: false,
												showConfirmButton: false,
												allowOutsideClick: false
											});
										}

									}
								},
								error: function() {

									swal({
										title: "Error Message !",
										text: 'An Error Occured During Process. Please try again..',
										type: "warning",
										timer: 5000,
										showCancelButton: false,
										showConfirmButton: false,
										allowOutsideClick: false
									});
								}
							});
						} else {
							swal("Cancelled", "Data can be process again :)", "error");
							return false;
						}
					});
			}
		});

	});

	$(document).on('change', '.cng_nilai_ppn', function() {
		var key = $(this).data('key');
		var nilai = $("#dt_nilai_ppn_" + key).val();
		var nilai = nilai.split(',').join('');
		var nilai = parseFloat(nilai);
		var nilai = nilai.toFixed(2);

		var hargasatuan = $("#dt_hargasatuan_" + key).val();
		var hargasatuan = hargasatuan.split(',').join('');
		var hargasatuan = parseFloat(hargasatuan);

		var qty = $("#dt_qty_" + key).val();
		var qty = qty.split(',').join('');
		var qty = parseFloat(qty);

		if (qty <= 0 || hargasatuan <= 0) {
			var nilai_persen = 0;
		} else {
			var nilai_persen = parseFloat(nilai / (hargasatuan * qty) * 100);
		}

		$("#dt_persen_ppn_" + key).val(nilai_persen);

		HitAmmount(key);
	});

	$(document).on('change', '.cng_persen_ppn', function() {
		var key = $(this).data('key');

		var persen = $("#dt_persen_ppn_" + key).val();
		persen = persen.split(',').join('');
		persen = parseFloat(persen);

		var hargasatuan = $("#dt_hargasatuan_" + key).val();
		hargasatuan = hargasatuan.split(',').join('');
		hargasatuan = parseFloat(hargasatuan);

		var qty = $("#dt_qty_" + key).val();
		qty = qty.split(',').join('');
		qty = parseFloat(qty);

		var nilai_ppn = parseFloat((hargasatuan * qty) * persen / 100);

		$("#dt_nilai_ppn_" + key).autoNumeric('set', nilai_ppn.toFixed(2));


		HitAmmount(key);
	});

	$(document).on('change', '.disc_persen', function() {
		var key = $(this).data('key');
		var disc_persen = getNum($(this).val().split(',').join(''));
		var hargasatuan = getNum($('#dt_hargasatuan_' + key).val().split(',').join(''));
		var qty = getNum($('#dt_qty_' + key).val().split(',').join(''));

		var disc_num = ((hargasatuan * qty) * disc_persen / 100);
		$('#disc_num_' + key).val(number_format(disc_num, 2));

		HitAmmount(key);
	});

	$(document).on('change', '.disc_num', function() {
		var key = $(this).data('key');
		var disc_num = getNum($(this).val().split(',').join(''));
		var hargasatuan = getNum($('#dt_hargasatuan_' + key).val().split(',').join(''));
		var qty = getNum($('#dt_qty_' + key).val().split(',').join(''));

		var disc_persen = parseFloat(disc_num / (hargasatuan * qty) * 100);
		$('#disc_persen_' + key).val(disc_persen);

		HitAmmount(key);
	});

	$(document).on('keyup', '#persendisc', function() {
		var total = getNum($("#hargatotal").val().split(",").join(""));
		var persen_disc = getNum($(this).val().split(",").join(""));

		var disc = (total * persen_disc / 100);

		$("#totaldisc").val(number_format(disc, 2));
		cariTotal();
	});

	$(document).on('keyup', '#totaldisc', function() {
		var total = getNum($("#hargatotal").val().split(",").join(""));
		var disc = getNum($("#totaldisc").val().split(",").join(""));

		var persen_disc = (disc / total * 100);
		$("#persendisc").val(number_format(persen_disc, 2));

		cariTotal();
	});

	$(document).on('click', '.add_top', function() {
		$.ajax({
			type: "POST",
			url: siteurl + active_controller + '/add_top_po',
			cache: false,
			dataType: 'JSON',
			success: function(result) {
				num_top++;
				var Rows = '<tr class="top_' + num_top + '">';

				Rows += '<td class="">';
				Rows += '<select class="form-control chosen-select" name="group_top_' + num_top + '">';
				Rows += result.list_top_group;
				Rows += '</select>';
				Rows += '</td>';

				Rows += '<td class="">';
				Rows += '<input type="text" class="form-control form-control-sm input_progress progress_' + num_top + ' auto_num" name="progress_' + num_top + '" data-no="' + num_top + '">';
				Rows += '</select>';
				Rows += '</td>';

				Rows += '<td class="text-right">';
				Rows += '<input type="text" class="form-control form-control-sm nilai_top nilai_top_' + num_top + ' auto_num" name="nilai_top_' + num_top + '" data-no="' + num_top + '">';
				Rows += '</td>';

				Rows += '<td class="">';
				Rows += '<textarea name="keterangan_top_' + num_top + '" class="form-control form-control-sm"></textarea>';
				Rows += '</td>';

				Rows += '<td class="text-center">';
				Rows += '<button type="button" class="btn btn-sm btn-danger del_top" data-top_no="' + num_top + '"><i class="fa fa-trash"></i></button>';
				Rows += '</td>';

				Rows += '</tr>';




				$('.num_top').val(num_top);
				$('.list_tbody_top').append(Rows);

				$('.chosen-select').chosen({
					width: "100%"
				});
			},
			error: function(result) {
				swal({
					title: 'Error !',
					text: 'Please try again later !',
					type: 'error'
				});
			}
		});
	});

	$(document).on('change', '.input_progress', function() {
		var no = $(this).data('no');
		var subtotal = $('#subtotal').val();
		if (subtotal == '' || subtotal == null) {
			subtotal = 0;
		} else {
			subtotal = subtotal.split(',').join('');
			subtotal = parseFloat(subtotal);
		}

		var progress = $(this).val();
		if (progress == '' || progress == null) {
			progress = 0;
		} else {
			progress = progress.split(',').join('');
			progress = parseFloat(progress);
		}

		var nilai_top = (subtotal * progress / 100);

		$('.nilai_top_' + no).val(nilai_top.toLocaleString('en-US', {
			maximumFractionDigits: 2
		}));
	});

	$(document).on('change', '.nilai_top', function() {
		var no = $(this).data('no');

		var subtotal = $('#subtotal').val();
		if (subtotal == '' || subtotal == null) {
			subtotal = 0;
		} else {
			subtotal = subtotal.split(',').join('');
			subtotal = parseFloat(subtotal);
		}

		var nilai_top = $(this).val();
		if (nilai_top == '' || nilai_top == null) {
			nilai_top = 0;
		} else {
			nilai_top = nilai_top.split(',').join('');
			nilai_top = parseFloat(nilai_top);
		}

		var progress = (nilai_top / subtotal * 100);

		$(this).val(nilai_top.toLocaleString('en-US', {
			maximumFractionDigits: 2
		}));
		$('.progress_' + no).val(progress.toLocaleString('en-US', {
			maximumFractionDigits: 2
		}));
	});

	$(document).on('click', '.del_top', function() {
		var top_no = $(this).data('top_no');

		$('.top_' + top_no).remove();
	});


	function addmaterial() {
		var jumlah = $('#data_request').find('tr').length;
		var id_suplier = $("#id_suplier").val();
		var loi = $("#loi").val();
		var angka = jumlah + 1;
		if (id_suplier == '' || id_suplier == null || loi == '' || loi == null) {
			swal("Warning", "Silahkan Pilih Supplier Terlebih Dahulu :)", "error");
			return false;
		} else {
			$.ajax({
				type: "GET",
				url: siteurl + 'purchase_order/AddMaterial',
				data: "jumlah=" + jumlah + "&id_suplier=" + id_suplier + "&loi=" + loi,
				success: function(html) {
					$("#data_request").append(html);
					$(".bilangan-desimal").maskMoney();
					$(".chosen-select").chosen();
					$('.autoNumeric3').autoNumeric('init', {
						vMin: 0
					});
				}
			});
			$.ajax({
				type: "GET",
				url: siteurl + 'purchase_order/UbahImport',
				data: "loi=" + loi,
				success: function(html) {
					$("ubahloi").html(html);
				}
			});
		}
	}

	function HitungHarga(id) {
		var dt_qty = $("#dt_qty_" + id).val();
		var dt_width = $("#dt_width_" + id).val();
		var dt_hargasatuan = $("#dt_hargasatuan_" + id).val();
		// $.ajax({
		// type:"GET",
		// url:siteurl+'purchase_order/HitungHarga',
		// data:"dt_hargasatuan="+dt_hargasatuan+"&dt_qty="+dt_qty+"&id="+id,
		// success:function(html){
		// $("#jumlahharga_"+id).html(html);
		// }
		// });
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/TotalWeight',
			data: "dt_width=" + dt_width + "&dt_qty=" + dt_qty + "&id=" + id,
			success: function(html) {
				$("#totalwidth_" + id).html(html);
			}
		});
	}

	function CariPrice(id) {
		var dt_ratelme = $("#dt_ratelme_" + id).val();
		var dt_idmaterial = $("#dt_idmaterial_" + id).val();
		if (dt_idmaterial == '' || dt_idmaterial == null) {
			swal("Warning", "Silahkan Pilih Material Terlebih Dahulu :)", "error");
			return false;
		} else {
			$.ajax({
				type: "GET",
				url: siteurl + 'purchase_order/CariPrice',
				data: "dt_ratelme=" + dt_ratelme + "&dt_idmaterial=" + dt_idmaterial + "&id=" + id,
				success: function(html) {
					$("#dt_alloyprice_" + id).val(html);
				}
			});
		}
	}

	function CariPPN(id) {
		var ppn = $("#dt_ppn_" + id).val();

		// console.log(ppn)

		var harga = getNum($("#dt_jumlahharga_" + id).val().split(",").join(""));
		var disc_persen = getNum($("#disc_persen_" + id).val().split(",").join(""));
		var disc_num = getNum($("#disc_num_" + id).val().split(",").join(""));
		if (disc_num == '' || disc_num == 0) {
			disc_num = (harga * disc_persen / 100);
		}

		harga = (harga - disc_num);
		var dt_idmaterial = $("#dt_idmaterial_" + id).val();


		// if (dt_idmaterial == '' || dt_idmaterial == null) {
		// 	swal("Warning", "Silahkan Pilih Material Terlebih Dahulu :)", "error");
		// 	return false;
		// } else {


		// }
		if (ppn == '' || ppn == 'N') {
			$("#dt_nilai_ppn_" + id).attr('readonly', true);
			$("#dt_persen_ppn_" + id).attr('readonly', true);

			$("#dt_nilai_ppn_" + id).val('0');
			$("#dt_persen_ppn_" + id).val('0');
			HitAmmount(id);
		} else {
			$.ajax({
				type: "GET",
				url: siteurl + 'purchase_order/CariPPN',
				data: "harga=" + harga + "&id=" + id,
				success: function(html) {
					$("#dt_nilai_ppn_" + id).attr('readonly', false);
					$("#dt_persen_ppn_" + id).attr('readonly', false);

					$("#dt_nilai_ppn_" + id).val(html);
					$("#dt_persen_ppn_" + id).val(11);
					HitAmmount(id);
				}
			});
		}
	}

	function get_kurs() {
		// var loi = $("#loi").val();
		// $.ajax({
		// 	type: "GET",
		// 	url: siteurl + 'purchase_order/FormInputKurs',
		// 	data: "loi=" + loi,
		// 	success: function(html) {
		// 		$("#input_kurs").html(html);
		// 	}
		// });
	}


	function HitungUP(id) {
		var alloyprice = $("#dt_alloyprice_" + id).val();
		var fabcost = $("#dt_fabcost_" + id).val();
		var diskon = $("#dt_diskon_" + id).val();
		var pajak = $("#dt_pajak_" + id).val();
		var qty = $("#dt_qty_" + id).val();
		var hargasatuan = $("#dt_hargasatuan_" + id).val();
		var dt_width = $("#dt_totalwidth_" + id).val();

		var loi = $("#loi").val();
		// console.log(dt_width)
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/HitungUP',
			data: "fabcost=" + fabcost + "&alloyprice=" + alloyprice + "&hargasatuan=" + hargasatuan + "&loi=" + loi,
			success: function(html) {
				// $("#dt_hargasatuan_"+id).val(html); 
				HitAmmount(id)
			}
		});
		// $.ajax({
		// type:"GET",
		// url:siteurl+'purchase_order/Hitjumlah',
		// data:"fabcost="+fabcost+"&alloyprice="+alloyprice+"&pajak="+pajak+"&diskon="+diskon+"&qty="+qty+"&hargasatuan="+hargasatuan+"&loi="+loi+"&dt_width="+dt_width,
		// success:function(html){
		// $("#dt_jumlahharga_"+id).val(html); 
		// }
		// });		
	}

	function HitungUPIm(id) {
		var alloyprice = $("#dt_alloyprice_" + id).val();
		var fabcost = $("#dt_fabcost_" + id).val();
		var diskon = $("#dt_diskon_" + id).val();
		var pajak = $("#dt_pajak_" + id).val();
		var qty = $("#dt_qty_" + id).val();
		var hargasatuan = $("#dt_hargasatuan_" + id).val();
		var dt_width = $("#dt_totalwidth_" + id).val();

		var loi = $("#loi").val();
		// console.log(dt_width)
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/HitungUP',
			data: "fabcost=" + fabcost + "&alloyprice=" + alloyprice + "&hargasatuan=" + hargasatuan + "&loi=" + loi,
			success: function(html) {
				// $("#dt_hargasatuan_"+id).val(html); 
				$('.autoNumeric3').autoNumeric('init', {
					vMin: 0
				});
				HitAmmount(id)
			}
		});
		// $.ajax({
		// type:"GET",
		// url:siteurl+'purchase_order/Hitjumlah',
		// data:"fabcost="+fabcost+"&alloyprice="+alloyprice+"&pajak="+pajak+"&diskon="+diskon+"&qty="+qty+"&hargasatuan="+hargasatuan+"&loi="+loi+"&dt_width="+dt_width,
		// success:function(html){
		// $("#dt_jumlahharga_"+id).val(html); 
		// }
		// });		
	}

	function CariProperties(id) {
		var idpr = $("#dt_idpr_" + id).val();
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariIdMaterial',
			data: "idpr=" + idpr + "&id=" + id,
			success: function(html) {
				$("#idmaterial_" + id).html(html);
			}
		});
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariNamaMaterial',
			data: "idpr=" + idpr + "&id=" + id,
			success: function(html) {
				$("#namaterial_" + id).html(html);
			}
		});
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariPanjangMaterial',
			data: "idpr=" + idpr + "&id=" + id,
			success: function(html) {
				$("#panjang_" + id).html(html);
			}
		});
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariLebarMaterial',
			data: "idpr=" + idpr + "&id=" + id,
			success: function(html) {
				$("#lebar_" + id).html(html);
			}
		});
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariDescripitionMaterial',
			data: "idpr=" + idpr + "&id=" + id,
			success: function(html) {
				$("#description_" + id).html(html);
			}
		});
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariQtyMaterial',
			data: "idpr=" + idpr + "&id=" + id,
			success: function(html) {
				$("#qty_" + id).html(html);
			}
		});
		// $.ajax({
		// type:"GET",
		// url:siteurl+'purchase_order/CariweightMaterial',
		// data:"idpr="+idpr+"&id="+id,
		// success:function(html){
		// $("#width_"+id).html(html);
		// }
		// });
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariTweightMaterial',
			data: "idpr=" + idpr + "&id=" + id,
			success: function(html) {
				$("#totalwidth_" + id).html(html);
			}
		});

		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariWidthMaterial',
			data: "idpr=" + idpr + "&id=" + id,
			success: function(html) {
				$("#width_" + id).html(html);
			}
		});

		var a;
		var ArrList = [];
		for (a = 1; a <= 100; a++) {
			var dataid = $('#dt_idpr_' + a).val();
			ArrList.push(dataid);
		}
		$.ajax({
			type: "POST",
			url: siteurl + 'purchase_order/getDateExp',
			data: {
				'id_pr': ArrList
			},
			dataType: 'json',
			success: function(data) {
				$('#expect_tanggal').val(data.minimal)
			}
		});
	}

	function LockMaterial(id) {
		var idpr = $("#dt_idpr_" + id).val();
		var idmaterial = $("#dt_idmaterial_" + id).val();
		var namaterial = $("#dt_namamaterial_" + id).val();
		var description = $("#dt_description_" + id).val();
		var qty = $("#dt_qty_" + id).val();
		var width = $("#dt_width_" + id).val();
		var totalwidth = $("#dt_totalweight_" + id).val();
		var hargasatuan = $("#dt_hargasatuan_" + id).val();
		var diskon = $("#dt_diskon_" + id).val();
		var pajak = $("#dt_pajak_" + id).val();
		var ratelme = $("#dt_ratelme_" + id).val();
		var alloyprice = $("#dt_alloyprice_" + id).val();
		var fabcost = $("#dt_fabcost_" + id).val();
		var panjang = $("#dt_panjang_" + id).val();
		var lebar = $("#dt_lebar_" + id).val();
		var jumlahharga = $("#dt_jumlahharga_" + id).val();
		var note = $("#dt_note_" + id).val();
		var subtotal = $("#subtotal").val();
		var hargatotal = $("#hargatotal").val();
		var diskontotal = $("#diskontotal").val();
		var taxtotal = $("#taxtotal").val();
		if (qty == '' || qty == null || hargasatuan == '' || hargasatuan == null) {
			swal("Warning", "Form Tidak Boleh Kosong :)", "error");
			return false;
		} else {
			$.ajax({
				type: "GET",
				url: siteurl + 'purchase_order/LockMatrial',
				data: "idpr=" + idpr + "&id=" + id + "&idmaterial=" + idmaterial + "&width=" + width + "&ratelme=" + ratelme + "&alloyprice=" + alloyprice + "&fabcost=" + fabcost + "&panjang=" + panjang + "&lebar=" + lebar + "&totalwidth=" + totalwidth + "&namaterial=" + namaterial + "&description=" + description + "&qty=" + qty + "&hargasatuan=" + hargasatuan + "&diskon=" + diskon + "&pajak=" + pajak + "&jumlahharga=" + jumlahharga + "&note=" + note,
				success: function(html) {
					$("#trmaterial_" + id).html(html);
				}
			});
			$.ajax({
				type: "GET",
				url: siteurl + 'purchase_order/CariTHarga',
				data: "idpr=" + idpr + "&id=" + id + "&hargatotal=" + hargatotal + "&idmaterial=" + idmaterial + "&namaterial=" + namaterial + "&description=" + description + "&qty=" + qty + "&hargasatuan=" + hargasatuan + "&diskon=" + diskon + "&pajak=" + pajak + "&jumlahharga=" + jumlahharga + "&note=" + note,
				success: function(html) {
					$("#ForHarga").html(html);
				}
			});
			$.ajax({
				type: "GET",
				url: siteurl + 'purchase_order/CariTDiskon',
				data: "idpr=" + idpr + "&id=" + id + "&diskontotal=" + diskontotal + "&idmaterial=" + idmaterial + "&namaterial=" + namaterial + "&description=" + description + "&qty=" + qty + "&hargasatuan=" + hargasatuan + "&diskon=" + diskon + "&pajak=" + pajak + "&jumlahharga=" + jumlahharga + "&note=" + note,
				success: function(html) {
					$("#ForDiskon").html(html);
				}
			});
			$.ajax({
				type: "GET",
				url: siteurl + 'purchase_order/CariTPajak',
				data: "idpr=" + idpr + "&id=" + id + "&taxtotal=" + taxtotal + "&idmaterial=" + idmaterial + "&namaterial=" + namaterial + "&description=" + description + "&qty=" + qty + "&hargasatuan=" + hargasatuan + "&diskon=" + diskon + "&pajak=" + pajak + "&jumlahharga=" + jumlahharga + "&note=" + note,
				success: function(html) {
					$("#ForTax").html(html);
				}
			});
			$.ajax({
				type: "GET",
				url: siteurl + 'purchase_order/CariTSum',
				data: "idpr=" + idpr + "&id=" + id + "&hargatotal=" + hargatotal + "&diskontotal=" + diskontotal + "&taxtotal=" + taxtotal + "&idmaterial=" + idmaterial + "&namaterial=" + namaterial + "&description=" + description + "&qty=" + qty + "&hargasatuan=" + hargasatuan + "&diskon=" + diskon + "&pajak=" + pajak + "&jumlahharga=" + jumlahharga + "&note=" + note,
				success: function(html) {
					$("#ForSum").html(html);
				}
			});
		}
	}

	function CancelItem(id) {
		var idpr = $("#dt_idpr_" + id).val();
		var idmaterial = $("#dt_idmaterial_" + id).val();
		var namaterial = $("#dt_namamaterial_" + id).val();
		var description = $("#dt_description_" + id).val();
		var qty = $("#dt_qty_" + id).val();
		var hargasatuan = $("#dt_hargasatuan_" + id).val();
		var diskon = $("#dt_diskon_" + id).val();
		var pajak = $("#dt_pajak_" + id).val();
		var jumlahharga = $("#dt_jumlahharga_" + id).val();
		var note = $("#dt_note_" + id).val();
		var subtotal = $("#subtotal").val();
		var hargatotal = $("#hargatotal").val();
		var diskontotal = $("#diskontotal").val();
		var taxtotal = $("#taxtotal").val();
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariMinHarga',
			data: "idpr=" + idpr + "&id=" + id + "&hargatotal=" + hargatotal + "&idmaterial=" + idmaterial + "&namaterial=" + namaterial + "&description=" + description + "&qty=" + qty + "&hargasatuan=" + hargasatuan + "&diskon=" + diskon + "&pajak=" + pajak + "&jumlahharga=" + jumlahharga + "&note=" + note,
			success: function(html) {
				$("#ForHarga").html(html);
			}
		});
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariMinDiskon',
			data: "idpr=" + idpr + "&id=" + id + "&diskontotal=" + diskontotal + "&idmaterial=" + idmaterial + "&namaterial=" + namaterial + "&description=" + description + "&qty=" + qty + "&hargasatuan=" + hargasatuan + "&diskon=" + diskon + "&pajak=" + pajak + "&jumlahharga=" + jumlahharga + "&note=" + note,
			success: function(html) {
				$("#ForDiskon").html(html);
			}
		});
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariMinPajak',
			data: "idpr=" + idpr + "&id=" + id + "&taxtotal=" + taxtotal + "&idmaterial=" + idmaterial + "&namaterial=" + namaterial + "&description=" + description + "&qty=" + qty + "&hargasatuan=" + hargasatuan + "&diskon=" + diskon + "&pajak=" + pajak + "&jumlahharga=" + jumlahharga + "&note=" + note,
			success: function(html) {
				$("#ForTax").html(html);
			}
		});
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariMinSum',
			data: "idpr=" + idpr + "&id=" + id + "&hargatotal=" + hargatotal + "&diskontotal=" + diskontotal + "&taxtotal=" + taxtotal + "&idmaterial=" + idmaterial + "&namaterial=" + namaterial + "&description=" + description + "&qty=" + qty + "&hargasatuan=" + hargasatuan + "&diskon=" + diskon + "&pajak=" + pajak + "&jumlahharga=" + jumlahharga + "&note=" + note,
			success: function(html) {
				$("#ForSum").html(html);
			}
		});
		$('#data_request #trmaterial_' + id).remove();
	}

	function HapusItem(id) {

	}

	function HitungHarga2(id) {
		var dt_qty = $("#dt_qty_" + id).val();
		var dt_width = $("#dt_totalwidth_" + id).val();
		var dt_hargasatuan = $("#dt_hargasatuan_" + id).val();
		console.log(dt_width);
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/HitungHarga',
			data: "dt_hargasatuan=" + dt_hargasatuan + "&dt_qty=" + dt_qty + "&id=" + id + "&dt_width=" + dt_width,
			success: function(html) {
				$("#jumlahharga_" + id).html(html);
			}
		});

	}

	function get_lokasi() {
		var supplier = $("#id_suplier").val();
		$.ajax({
			type: "GET",
			url: siteurl + 'purchase_order/CariLokasi',
			data: "supplier=" + supplier,
			success: function(html) {
				$("#loi").html(html);
				get_kurs();
			}

		});


	}

	function HitAmmount(id) {
		var alloyprice = getNum($("#dt_alloyprice_" + id).val().split(",").join(""));
		var fabcost = getNum($("#dt_fabcost_" + id).val().split(",").join(""));
		var diskon = getNum($("#dt_diskon_" + id).val().split(",").join(""));
		var pajak = getNum($("#dt_pajak_" + id).val().split(",").join(""));
		var qty = getNum($("#dt_qty_" + id).val().split(",").join(""));
		var hargasatuan = getNum($("#dt_hargasatuan_" + id).val().split(",").join(""));
		var ppn = getNum($("#dt_nilai_ppn_" + id).val().split(",").join(""));
		var persen_ppn = getNum($("#dt_persen_ppn_" + id).val().split(",").join(""));
		var dt_width = getNum($("#dt_totalweight_" + id).val().split(",").join(""));
		var disc_persen = getNum($('#disc_persen_' + id).val().split(',').join(''));
		var disc_num = getNum($('#disc_num_' + id).val().split(',').join(''));
		var loi = $("#loi").val();

		// if(loi == 'Import'){
		// 	var total 	= Number(alloyprice) + Number(fabcost);
		// 	var jumlah 	= total * dt_width;	

		// 	$("#dt_hargasatuan_"+id).val(number_format(total,2));
		// }
		//else{

		// if (disc_num !== ((hargasatuan * qty) * disc_persen / 100)) {
		// 	disc_num = ((hargasatuan * qty) * disc_persen / 100);
		// }


		var total = hargasatuan;
		var jumlah = hargasatuan * qty;
		var jumlah_w_disc = (jumlah - (jumlah * disc_persen / 100));
		var ppn = (jumlah_w_disc * persen_ppn / 100);
		var totalharga = (jumlah_w_disc + ppn);
		// console.log(totalharga);

		// alert(jumlah);
		//}

		var tot_pajak = pajak;
		var tot_diskon = diskon / 100 * jumlah;
		var tot_jumlah = totalharga - tot_diskon + tot_pajak;

		var nilai_ppn = parseFloat(((hargasatuan - (hargasatuan * disc_persen / 100)) * qty) * persen_ppn / 100);
		$("#dt_nilai_ppn_" + id).val(number_format(nilai_ppn, 2));



		$("#dt_jumlahharga_" + id).val(number_format(jumlah, 2));
		$("#dt_totalharga_" + id).val(number_format(totalharga, 2));

		$("#dt_ch_pajak_" + id).val(tot_pajak);
		$("#dt_ch_diskon_" + id).val(tot_diskon);
		$("#dt_ch_jumlah_" + id).val(tot_jumlah);

		$("#disc_persen_" + id).val(number_format(disc_persen, 2));
		$("#disc_num_" + id).val(number_format(disc_num, 2));

		var SUM_JML = 0
		var SUM_DIS = 0
		var SUM_PJK = 0
		var SUM_JMX = 0
		var SUM_PPN = 0
		var SUM_DISC = 0

		$(".ch_diskon").each(function() {
			SUM_DIS += Number($(this).val());
		});

		$(".ch_pajak").each(function() {
			SUM_PJK += Number($(this).val());
		});

		$(".ch_jumlah").each(function() {
			SUM_JML += Number($(this).val());
		});

		$(".ch_jumlah_ex").each(function() {
			SUM_JMX += Number($(this).val().split(",").join(""));
		});
		$(".ch_ppn").each(function() {
			SUM_PPN += Number($(this).val().split(",").join(""));
		});
		$(".disc_num").each(function() {
			SUM_DISC += Number($(this).val().split(",").join(""));
		});

		$("#hargatotal").val(number_format(SUM_JMX, 2));
		$("#totalppn").val(number_format(SUM_PPN, 2));
		$("#totaldisc").val(number_format(SUM_DISC, 2));
		$("#diskontotal").val(number_format(SUM_DIS));
		$("#taxtotal").val(number_format(SUM_PJK));
		$("#subtotal").val(number_format(SUM_JML, 2));

	}


	function cariTotal() {
		var kirim = getNum($("#kirim").val().split(",").join(""));
		var total = getNum($("#hargatotal").val().split(",").join(""));
		var persen_disc = getNum($("#persendisc").val().split(",").join(""));
		var disc = getNum($("#totaldisc").val().split(",").join(""));
		var persen_ppn = getNum($("#persenppn").val().split(",").join(""));
		var ppn = getNum($("#totalppn").val().split(",").join(""));

		// if (persen_disc > 0 && persen_disc !== null) {	
		// 	var disc = parseFloat(total * persen_disc / 100);
		// 	$("#totaldisc").val(number_format(disc, 2));
		// }

		if (persen_ppn > 0 && persen_ppn !== null) {
			var ppn = parseFloat((total - disc) * persen_ppn / 100);
			$("#totalppn").val(number_format(ppn, 2));
		}

		var grandtotal = kirim + total - disc + ppn;
		$("#kirim").val(number_format(kirim, 2));
		$("#subtotal").val(number_format(grandtotal, 2));

	}

	function SumDel() {
		var SUM_JML = 0
		var SUM_DIS = 0
		var SUM_PJK = 0
		var SUM_JMX = 0

		$(".ch_diskon").each(function() {
			SUM_DIS += Number($(this).val());
		});

		$(".ch_pajak").each(function() {
			SUM_PJK += Number($(this).val());
		});

		$(".ch_jumlah").each(function() {
			SUM_JML += Number($(this).val());
		});

		$(".ch_jumlah_ex").each(function() {
			SUM_JMX += Number($(this).val().split(",").join(""));
		});

		$("#hargatotal").val(number_format(SUM_JMX, 2));
		$("#diskontotal").val(number_format(SUM_DIS, 2));
		$("#taxtotal").val(number_format(SUM_PJK, 2));
		$("#subtotal").val(number_format(SUM_JML, 2));

	}

	function TotalSemua() {
		var SUM_JML = 0
		var SUM_DIS = 0
		var SUM_PJK = 0
		var SUM_JMX = 0

		$(".ch_diskon").each(function() {
			SUM_DIS += Number($(this).val());
		});

		$(".ch_pajak").each(function() {
			SUM_PJK += Number($(this).val());
		});

		$(".ch_jumlah").each(function() {
			SUM_JML += Number($(this).val());
		});

		$(".ch_jumlah_ex2").each(function() {
			SUM_JMX += Number($(this).val().split(",").join(""));
		});

		$("#hargatotal").val(number_format(SUM_JMX, 2));
		$("#diskontotal").val(number_format(SUM_DIS, 2));
		$("#taxtotal").val(number_format(SUM_PJK, 2));
		$("#subtotal").val(number_format(SUM_JMX, 2));

	}

	function number_format(number, decimals, dec_point, thousands_sep) {
		// Strip all characters but numerical ones.
		number = (number + '').replace(/[^0-9+\-Ee.]/g, '');
		var n = !isFinite(+number) ? 0 : +number,
			prec = !isFinite(+decimals) ? 0 : Math.abs(decimals),
			sep = (typeof thousands_sep === 'undefined') ? ',' : thousands_sep,
			dec = (typeof dec_point === 'undefined') ? '.' : dec_point,
			s = '',
			toFixedFix = function(n, prec) {
				var k = Math.pow(10, prec);
				return '' + Math.round(n * k) / k;
			};
		// Fix for IE parseFloat(0.55).toFixed(0) = 0;
		s = (prec ? toFixedFix(n, prec) : '' + Math.round(n)).split('.');
		if (s[0].length > 3) {
			s[0] = s[0].replace(/\B(?=(?:\d{3})+(?!\d))/g, sep);
		}
		if ((s[1] || '').length < prec) {
			s[1] = s[1] || '';
			s[1] += new Array(prec - s[1].length + 1).join('0');
		}
		return s.join(dec);
	}

	function getNum(val) {
		if (isNaN(val) || val == '') {
			return 0;
		}
		return parseFloat(val);
	}
</script>
<script src="<?= base_url('assets/js/jquery.maskMoney.js') ?>"></script>
<script src="<?= base_url('assets/js/autoNumeric.js') ?>"></script>
<script>
	$(function() {
		$('#select_department').chosen();
		$('#select_curr').chosen();
		$('#supplier').chosen();
		$('.select').chosen();
		$('#tanggal').datepicker({
			dateFormat: 'yy-mm-dd',
			changeMonth: true,
			changeYear: true,
		});
	});
</script>