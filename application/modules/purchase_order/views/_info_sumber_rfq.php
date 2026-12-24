<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Sumber PO: nomor RFQ atau alasan penunjukan langsung (FR-RFQ-12). $no_po = tr_purchase_order.no_po. */
$CI = &get_instance();
$sumber = $CI->db->query('SELECT p.alasan_tanpa_rfq, p.id_rfq, r.no_rfq, r.alasan_pilih FROM tr_purchase_order p LEFT JOIN tr_rfq r ON r.id = p.id_rfq WHERE p.no_po = ?', array($no_po))->row();
if ($sumber && $sumber->id_rfq): ?>
    <div class="callout callout-info">Sumber PO: <b><a href="<?= site_url('metode_pembelian/rfq_banding/view/' . (int)$sumber->id_rfq) ?>" target="_blank"><?= html_escape($sumber->no_rfq) ?></a></b>. Alasan pemilihan: <?= html_escape($sumber->alasan_pilih) ?></div>
<?php elseif ($sumber && (string)$sumber->alasan_tanpa_rfq !== ''): ?>
    <div class="callout callout-warning"><b>Penunjukan langsung (tanpa RFQ):</b> <?= html_escape($sumber->alasan_tanpa_rfq) ?></div>
<?php endif ?>
