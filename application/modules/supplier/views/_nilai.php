<input type="hidden" id="snId" value="<?= (int) $supplier->id ?>">
<div class="sumgrid">
	<div><small>Kode</small><b><?= html_escape($supplier->kode_supplier) ?></b></div>
	<div><small>Rata-rata saat ini</small><?php $this->load->view('supplier/_rata', array('penilaian' => $penilaian)) ?></div>
</div>
<div class="pf-grid">
	<div class="pf-f"><label for="snSkor">Skor <b class="text-red">*</b></label><select class="form-control input-sm" id="snSkor"><option value="">- pilih -</option>
		<?php foreach (Supplier_rules::SKOR as $v => $label) : ?><option value="<?= $v ?>"><?= str_repeat('&#9733;', $v) . str_repeat('&#9734;', 5 - $v) . ' ' . $label ?></option><?php endforeach ?>
	</select></div>
	<div class="pf-f"><label for="snRef">Referensi PO <small class="text-muted">(opsional)</small></label><select class="form-control input-sm" id="snRef"><option value="">- tanpa PO -</option>
		<?php foreach ($po as $no) : ?><option><?= html_escape($no) ?></option><?php endforeach ?>
	</select></div>
	<div class="pf-f span2"><label for="snCat">Catatan <b class="text-red">*</b></label><textarea class="form-control input-sm" rows="2" id="snCat" maxlength="2000" placeholder="mis. ketepatan waktu, kualitas hasil, kelengkapan dokumen, harga"></textarea></div>
</div>
<div class="tamp-note" style="margin:10px 0">Dinilai <b>Purchasing</b> kapan saja: 1 skor 1&ndash;5 + catatan wajib, referensi PO opsional.</div>
<b style="font-size:13px">Riwayat penilaian</b>
<?php $this->load->view('supplier/_riwayat', array('penilaian' => $penilaian)) ?>
