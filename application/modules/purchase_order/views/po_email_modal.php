<?php defined('BASEPATH') or exit('No direct script access allowed');
$co_nama = !empty($co['nama']) ? $co['nama'] : '';
$isi = 'Yth. ' . (isset($sp['nama']) ? $sp['nama'] : '') . ",\n\nTerlampir Purchase Order " . $po['no_surat'] . ' tanggal ' . date('d M Y', strtotime($po['tanggal']))
    . ' senilai Rp ' . number_format($po['subtotal']) . " (termasuk PPN).\nMohon konfirmasi penerimaan PO ini dan cantumkan No. PO pada setiap invoice.\n\nTerima kasih,\nPurchasing " . $co_nama;
?>
<input type="hidden" name="no_po" value="<?= html_escape($po['no_po']) ?>">
<div class="form-group">
    <label>Kepada <span class="text-red">*</span></label>
    <input type="text" class="form-control input-sm" name="to" value="<?= html_escape(isset($sp['email']) ? $sp['email'] : '') ?>" required>
    <span class="help-block">Dari master supplier, bisa diubah. Pisahkan dengan koma untuk lebih dari satu.</span>
</div>
<div class="form-group">
    <label>CC</label>
    <input type="text" class="form-control input-sm" name="cc" value="">
</div>
<div class="form-group">
    <label>Subjek</label>
    <input type="text" class="form-control input-sm" name="subjek" value="<?= html_escape('Purchase Order ' . $po['no_surat'] . ($co_nama !== '' ? ' - ' . $co_nama : '')) ?>" required>
</div>
<div class="form-group">
    <label>Isi email</label>
    <textarea class="form-control" name="isi" rows="8" required><?= html_escape($isi) ?></textarea>
</div>
<div class="form-group">
    <label>Lampiran</label>
    <div>
        <span class="label label-default"><i class="fa fa-file-pdf-o"></i> <?= html_escape($file) ?></span>
        <a href="<?= site_url('purchase_order/po_dokumen/cetak/' . rawurlencode($po['no_po'])) ?>" target="_blank">lihat PO</a>
    </div>
</div>
<?php if ($riwayat) : ?>
    <div class="callout callout-info">Terakhir dikirim <?= date('d M Y H:i', strtotime($riwayat['created_at'])) ?> ke <?= html_escape($riwayat['tujuan']) ?>.</div>
<?php endif ?>
