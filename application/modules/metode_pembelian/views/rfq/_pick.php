<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
/* Tabel item x supplier (radio per sel) + ringkasan pemenang. $rfq, $picks [id_item => id_supplier_rfq]. */
$quotes = array_filter($rfq['suppliers'], function ($s) { return $s['status'] === 'dicatat'; });
$termurah = Rfq_rules::cheapest(array_column($rfq['items'], 'id'), Rfq_model::price_matrix($rfq));
$info = array();
foreach ($quotes as $id => $s) $info[$id] = array('nama' => $s['nama'], 'ongkir' => (float)$s['ongkir'], 'ppn' => $s['pkp'] === null || (int)$s['pkp'] === 1);
?>
<div class="table-responsive"><table class="table table-bordered rfq-tbl" id="rfqPick">
    <thead><tr><th class="text-center" style="min-width:180px">Item</th>
    <?php foreach ($quotes as $s): ?><th class="text-center"><?= html_escape($s['nama']) ?><?= $s['is_ecom'] ? '' : '<br>' . rfq_nilai($s) ?><br><small class="text-muted">TOP <?= html_escape(Rfq_rules::top_text($s['top'])) ?><?= $s['lead_time'] ? ' · ' . html_escape($s['lead_time']) : '' ?></small></th><?php endforeach ?>
    </tr></thead>
    <tbody>
    <?php foreach ($rfq['items'] as $it): $minItem = $quotes[$termurah[$it['id']]]['harga'][$it['id']]['harga']; ?>
        <tr><td><b><?= html_escape($it['nm_item']) ?></b><span class="t-sub"><?= html_escape(rfq_nf($it['qty']) . ' ' . $it['unit']) ?></span></td>
        <?php foreach ($quotes as $id => $s): $h = $s['harga'][$it['id']]; $on = isset($picks[$it['id']]) && (int)$picks[$it['id']] === (int)$id; ?>
            <td class="text-center<?= $on ? ' win' : '' ?>"><label style="font-weight:normal;cursor:pointer;margin:0"><input type="radio" name="pick[<?= $it['id'] ?>]" value="<?= $id ?>" <?= $on ? 'checked' : '' ?> data-jumlah="<?= $h['harga'] * $it['qty'] ?>" data-nama="<?= html_escape($it['nm_item']) ?>" <?= $termurah[$it['id']] == $id ? 'data-min' : '' ?>> <?= rfq_nf($h['harga'] * $it['qty']) ?></label>
                <?= $h['harga'] == $minItem ? '<span class="label label-info">Termurah</span>' : '' ?></td>
        <?php endforeach ?></tr>
    <?php endforeach ?>
    </tbody>
</table></div>
<button type="button" class="btn btn-default btn-xs" id="rfqMin" style="margin:-6px 0 10px"><i class="fa fa-magic"></i> Pilih termurah per item</button>
<div class="rfq-note" id="rfqPickSum"></div>
<script>
$(function() {
    var S = <?= json_encode($info, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    function esc(s) { return $('<i>').text(s).html(); }
    function nf(n) { return n.toLocaleString('en-US', {maximumFractionDigits: 2}); }
    function ringkas() {
        var g = {}, total = 0, belum = [], html = '';
        $('#rfqPick td').removeClass('win');
        $('#rfqPick :radio:checked').each(function() {
            var id = this.value;
            $(this).closest('td').addClass('win');
            (g[id] = g[id] || {sub: 0, items: []}).sub += +$(this).data('jumlah');
            g[id].items.push($(this).data('nama'));
        });
        $('#rfqPick tbody tr').each(function() {
            var r = $(this).find(':radio');
            if (!r.filter(':checked').length) belum.push(r.first().data('nama'));
        });
        $.each(g, function(id, x) {
            var s = S[id], ppn = s.ppn ? Math.round((x.sub + s.ongkir) * <?= Rfq_rules::PPN_PERSEN ?> / 100) : 0, t = x.sub + s.ongkir + ppn;
            total += t;
            html += '<div><b>' + esc(s.nama) + '</b> · ' + esc(x.items.join(', ')) + ' · subtotal ' + nf(x.sub) + (ppn ? ' + PPN ' + nf(ppn) : '') + (s.ongkir ? ' + ongkir ' + nf(s.ongkir) : '') + ' = <b>' + nf(t) + '</b></div>';
        });
        var po = Object.keys(g).length;
        $('#rfqPickSum').html((po ? '<b>Pemenang:</b>' + html + '<b>Total semua: ' + nf(total) + '</b> · akan dibuat <b>' + po + ' PO</b> (1 PO per supplier pemenang)' : 'Belum ada pemenang dipilih.') +
            (belum.length ? '<div class="text-red">Belum dipilih: ' + esc(belum.join(', ')) + '</div>' : ''));
    }
    $(document).on('change', '#rfqPick :radio', ringkas);
    $('#rfqMin').on('click', function() { $('#rfqPick :radio[data-min]').prop('checked', true); ringkas(); });
    ringkas();
});
</script>
