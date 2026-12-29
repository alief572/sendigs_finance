<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div class="col-sm-12">
<?php if (!empty($consultant)): ?>
    <div class="form-group">
        <label for="alasan_tanpa_rfq">Alasan pemilihan supplier <small class="text-muted">opsional, PR Project Consultant tidak melalui RFQ</small></label>
        <textarea class="form-control" id="alasan_tanpa_rfq" name="alasan_tanpa_rfq" rows="2" maxlength="1000"></textarea>
    </div>
<?php elseif (empty($rfq_ctx)): ?>
    <div class="callout callout-warning" style="margin-bottom:12px">
        <label for="alasan_tanpa_rfq">Alasan penunjukan langsung (tanpa RFQ) <span class="text-red">*</span></label>
        <textarea class="form-control" id="alasan_tanpa_rfq" name="alasan_tanpa_rfq" rows="2" maxlength="1000" placeholder="Wajib diisi untuk PR Stok / Departemen / Asset yang tidak lewat RFQ"></textarea>
    </div>
<?php else: ?>
    <input type="hidden" name="id_rfq" value="<?= (int)$rfq_ctx['id'] ?>">
    <input type="hidden" name="id_rfq_sup" value="<?= (int)$rfq_ctx['sid'] ?>">
    <div class="callout callout-info" style="margin-bottom:12px">
        PO dari <b><?= html_escape($rfq_ctx['no_rfq']) ?></b> · pemenang <b><?= html_escape($rfq_ctx['nama_supplier']) ?></b> · <?= count($rfq_ctx['items']) ?> item.
        Supplier, harga, spesifikasi, ongkir, dan TOP diisi dari penawaran; cek lagi sebelum Simpan.
        <div id="rfqTopWarn" style="display:none"><b>Perhatian:</b> Group TOP dari penawaran belum ada di master (DP = 75, Progress = 76). Pilih Group TOP secara manual atau minta IT melengkapi master.</div>
    </div>
    <script>
    $(function() {
        var R = <?= json_encode($rfq_ctx, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        $('#supplier').val(R.kode_supplier).trigger('change').trigger('chosen:updated');
        $('input[name$="[idpr]"]').each(function() {
            var key = this.name.match(/^dt\[([^\]]+)\]/), it = R.items[this.value];
            if (!key || !it) return;
            var p = 'dt[' + key[1] + ']';
            $('[name="' + p + '[description]"]').val(it.deskripsi);
            $('[name="' + p + '[qty]"]').val(it.qty);
            $('[name="' + p + '[hargasatuan]"]').val(it.harga).trigger('keyup');
            $('[name="' + p + '[ppn]"]').val(R.pkp ? 'Y' : 'N').trigger('change');
        });
        if (R.ongkir) $('#kirim').val(R.ongkir).trigger('blur');
        // Baris TOP dibuat lewat tombol Add TOP yang sudah ada, satu per satu.
        var grup = {DP: '75', PROGRESS: '76'};
        (function baris(i) {
            if (i >= R.top.length) return;
            var lama = $('.list_tbody_top tr').length;
            $('.add_top').trigger('click');
            var tunggu = setInterval(function() {
                var tr = $('.list_tbody_top tr');
                if (tr.length <= lama) return;
                clearInterval(tunggu);
                var t = R.top[i], baru = tr.last();
                var pilih = baru.find('select[name^="group_top_"]');
                if (!pilih.find('option[value="' + grup[t.grp] + '"]').length) $('#rfqTopWarn').show();
                pilih.val(grup[t.grp]).trigger('chosen:updated');
                baru.find('[name^="progress_"]').val(t.pct).trigger('keyup').trigger('change');
                baru.find('[name^="keterangan_top_"]').val(t.ket || '');
                baris(i + 1);
            }, 100);
        })(0);
    });
    </script>
<?php endif ?>
</div>
