<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Bagian 2 dan 3 form Receive Invoice (DP dan Umum). $pkp: true / false, null = diatur JS. $rek = [bank, nomor, atas nama]. */ ?>
<div class="po-sec"><div class="po-h"><span class="po-n">2</span><b>Data invoice supplier</b></div><div class="po-b"><div class="row">
    <div class="col-sm-4 form-group"><label>Nomor Invoice <span class="text-red">*</span></label><input class="form-control input-sm" name="nomor_invoice" required placeholder="sesuai invoice supplier"></div>
    <div class="col-sm-4 form-group"><label>Tanggal Invoice <span class="text-red">*</span></label><input type="date" class="form-control input-sm" name="invoice_date" required value="<?= date('Y-m-d') ?>"></div>
    <div class="col-sm-4 form-group"><label>Upload Invoice <small class="text-muted">pdf / jpg / png</small></label><input type="file" class="form-control input-sm" name="file" accept=".pdf,.jpg,.jpeg,.png"></div>
    <?php if ($pkp !== false): ?>
        <div class="col-sm-4 form-group ri-pkp"><label>Nomor Faktur Pajak <span class="text-red">*</span></label><input class="form-control input-sm" name="nomor_faktur" <?= $pkp ? 'required' : '' ?>></div>
        <div class="col-sm-4 form-group ri-pkp"><label>Tanggal Faktur Pajak <span class="text-red">*</span></label><input type="date" class="form-control input-sm" name="tanggal_faktur" <?= $pkp ? 'required' : '' ?>></div>
    <?php endif ?>
    <?php if (!$pkp): ?><div class="col-sm-8 ri-nonpkp"><p class="text-muted">Supplier non-PKP: tanpa PPN dan Faktur Pajak.</p></div><?php endif ?>
</div></div></div>
<div class="po-sec"><div class="po-h"><span class="po-n">3</span><b>Rekening tujuan</b><small class="text-muted">terisi dari data supplier, bisa diubah</small></div><div class="po-b"><div class="row">
    <div class="col-sm-4 form-group"><label>Bank <span class="text-red">*</span></label><input class="form-control input-sm" name="bank" required value="<?= html_escape($rek[0]) ?>"></div>
    <div class="col-sm-4 form-group"><label>No. Rekening <span class="text-red">*</span></label><input class="form-control input-sm" name="no_bank" required value="<?= html_escape($rek[1]) ?>"></div>
    <div class="col-sm-4 form-group"><label>Atas Nama <span class="text-red">*</span></label><input class="form-control input-sm" name="nm_acc_bank" required value="<?= html_escape($rek[2]) ?>"></div>
</div></div></div>
