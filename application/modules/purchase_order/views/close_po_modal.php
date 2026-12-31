<?php if (!empty($sisa_dp) && $sisa_dp > 0.005) : ?>
    <div class="col-md-12">
        <div class="callout callout-danger" data-close-blocked>
            <b>Close PO ditolak.</b> <?= html_escape($no_surat) ?> masih punya sisa <b>Uang Muka (DP) <?= number_format($sisa_dp) ?></b> (1105-01-07).
            Selesaikan dulu Incoming dan Receive Invoice Umum sampai DP terpotong habis.
        </div>
    </div>
    <?php return; ?>
<?php endif ?>
<?php if (!empty($belum_ditagih)) : ?>
    <div class="col-md-12">
        <div class="callout callout-danger" data-close-blocked>
            <b>Close PO ditolak.</b> <?= html_escape($no_surat) ?> masih punya Incoming yang belum ditagih: <b><?= html_escape(implode(', ', $belum_ditagih)) ?></b>.
            Selesaikan Receive Invoice Umum dulu supaya hutangnya tidak menggantung.
        </div>
    </div>
    <?php return; ?>
<?php endif ?>
<div class="col-md-12">
    <input type="hidden" name="no_po" value="<?= $no_po ?>">
    <div class="form-group">
        <label for="">No. PO</label>
        <input type="text" name="" id="" class="form-control form-control-sm" value="<?= $no_surat ?>" readonly>
    </div>
    <div class="form-group">
        <label for="">Closing PO Reason</label>
        <textarea name="close_po_reason" id="" class="form-control form-control-sm" required></textarea>
    </div>
</div>