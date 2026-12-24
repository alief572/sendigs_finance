<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Tambahan Create PO alur versi 2: sembunyikan field lama, tambah Pengambilan PR, rekening, ongkir, lampiran. */
$CI = &get_instance();
$sup = array();
foreach ($CI->db->query('SELECT s.kode_supplier, s.pkp, r.id, r.bank, r.nomor, r.atas_nama, r.utama FROM new_supplier s LEFT JOIN supplier_rekening r ON r.id_supplier = s.id WHERE s.deleted_by IS NULL ORDER BY r.utama DESC, r.id')->result() as $r) {
    if (!isset($sup[$r->kode_supplier])) $sup[$r->kode_supplier] = array('pkp' => $r->pkp === null || (int)$r->pkp === 1, 'rek' => array());
    if ($r->id) $sup[$r->kode_supplier]['rek'][] = array('id' => (int)$r->id, 'teks' => trim($r->bank . ' · ' . $r->nomor . ' a.n. ' . $r->atas_nama, ' ·'));
}
?>
<div class="col-sm-12" id="poV2">
    <div class="row">
        <div class="col-sm-3 form-group"><label>Pengambilan PR <span class="text-red">*</span></label>
            <select class="form-control input-sm" name="mode_pr"><option value="">- pilih -</option><option value="penuh">Penuh (semua sisa PR)</option><option value="partial">Partial</option></select></div>
        <div class="col-sm-4 form-group"><label>Rekening tujuan</label><select class="form-control input-sm" name="rek_v2"><option value="">-</option></select></div>
        <div class="col-sm-2 form-group"><label>Ongkos kirim</label><input type="number" min="0" step="0.01" class="form-control input-sm text-right" name="ongkir_v2"><small class="text-muted">PPN ikut status PKP</small></div>
        <div class="col-sm-3 form-group"><label>Lampiran PO</label><input type="file" class="form-control input-sm" name="po_lampiran[]" multiple accept=".png,.jpg,.jpeg,.pdf"><small class="text-muted">png / jpg / pdf, boleh lebih dari 1</small></div>
    </div>
</div>
<script>
$(function() {
    var SUP = <?= json_encode($sup, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    // Alur baru tanpa Local / Import, Delivery Date, dan field ongkir lama; nilainya tetap dikirim agar simpan lama jalan.
    $('#loi').val('Lokal').removeAttr('required').closest('.form-group').hide();
    $('#expect_tanggal').removeAttr('required').closest('.form-group').hide();
    $('#kirim').val('0').closest('.form-group').hide();
    $('#tanggal').on('change keyup', function() { $('#expect_tanggal').val(this.value); });
    $('#supplier').on('change', function() {
        var s = SUP[this.value], pilih = $('[name=rek_v2]').empty();
        if (!s || !s.rek.length) return pilih.append('<option value="">Belum ada rekening</option>');
        $.each(s.rek, function(i, r) { pilih.append($('<option>').val(r.id).text(r.teks)); });
        $('select[name$="[ppn]"]').val(s.pkp ? 'Y' : 'N').trigger('change');
    });
});
</script>
