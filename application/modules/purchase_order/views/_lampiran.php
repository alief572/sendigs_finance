<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Lampiran PO (FR-PO-09). $no_po = tr_purchase_order.no_po. */
$CI = &get_instance();
$lampiran = $CI->db->query('SELECT id, nama FROM tr_po_lampiran WHERE no_po = ? ORDER BY id', array($no_po))->result_array();
if ($lampiran): ?>
    <div id="po-lampiran" style="background:#f4f8fb;border:1px solid #d6e4ef;border-radius:3px;padding:8px 12px;margin-bottom:15px">
        <b>Lampiran PO</b>
        <?php foreach ($lampiran as $f) : ?>
            <div><i class="fa fa-paperclip"></i> <a href="<?= site_url('purchase_order/po_dokumen/lampiran/' . (int)$f['id']) ?>" target="_blank"><?= html_escape($f['nama']) ?></a></div>
        <?php endforeach ?>
    </div>
<?php endif ?>
