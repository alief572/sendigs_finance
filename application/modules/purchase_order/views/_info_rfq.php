<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Ringkasan RFQ sumber PO, dipakai Create PO dan View PO. $i = Rfq_model::po_context()['info'] atau baris query _info_sumber_rfq. */
require_once dirname(__DIR__, 2) . '/metode_pembelian/libraries/Rfq_rules.php'; ?>
<div style="background:#f4f8fb;border:1px solid #d6e4ef;border-radius:3px;padding:8px 12px;margin-bottom:15px;color:#31708f">
    <i class="fa fa-balance-scale"></i> Dari <b><?= html_escape($i['no_rfq']) ?></b>
    <?php if ((string)$i['pemenang'] !== '') : ?> · pemenang <b><?= html_escape($i['pemenang']) ?></b><?= $i['item'] < $i['total_item'] ? ' untuk ' . (int)$i['item'] . ' dari ' . (int)$i['total_item'] . ' item' : '' ?><?php endif ?>
    <?php if ($i['penawaran']) : ?> dari <?= (int)$i['penawaran'] ?> penawaran<?php endif ?>
    <?php if ($i['top']) : ?> · TOP penawaran: <?= html_escape(Rfq_rules::top_text($i['top'])) ?><?php endif ?>
    · <?= (string)$i['ubah'] !== '' ? 'alasan usulan Purchasing' : 'alasan pemilihan' ?>: <?= html_escape($i['alasan'] ?: '-') ?>
    <?php if ($i['disetujui']) : ?> · disetujui <?= date('d-M-Y', strtotime($i['disetujui'])) ?><?php endif ?>
    <?php if ((string)$i['ubah'] !== '') : ?> · <b>pemenang dipilih approver</b> (alasan: <?= html_escape($i['ubah']) ?>)<?php endif ?>
    · <a href="<?= site_url('metode_pembelian/rfq_banding/view/' . (int)$i['id_rfq']) ?>" target="_blank">lihat perbandingan</a>
</div>
