<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Sumber PO: nomor RFQ, Project Consultant (tidak lewat RFQ), atau alasan penunjukan langsung (FR-RFQ-12). $no_po = tr_purchase_order.no_po. */
$CI = &get_instance();
$sumber = $CI->db->query("SELECT p.tipe, p.alasan_tanpa_rfq, p.id_rfq, r.no_rfq, r.alasan_pilih, s.nama AS pemenang, rs.top_json, l.aksi, l.alasan AS alasan_approver, l.created_at AS disetujui,
        (SELECT COUNT(*) FROM tr_rfq_supplier q WHERE q.id_rfq = r.id AND q.status = 'dicatat') AS penawaran,
        (SELECT COUNT(*) FROM tr_rfq_item i WHERE i.id_rfq = r.id) AS total_item,
        (SELECT COUNT(*) FROM tr_rfq_item i WHERE i.id_rfq = r.id AND i.id_menang = rs.id) AS item
    FROM tr_purchase_order p LEFT JOIN tr_rfq r ON r.id = p.id_rfq
    LEFT JOIN tr_rfq_supplier rs ON rs.id_rfq = r.id AND rs.po_no = CONVERT(p.no_po USING utf8mb4) COLLATE utf8mb4_unicode_ci
    LEFT JOIN new_supplier s ON s.id = rs.id_supplier
    LEFT JOIN tr_rfq_approval_log l ON l.id = (SELECT MAX(x.id) FROM tr_rfq_approval_log x WHERE x.id_rfq = r.id AND x.aksi IN ('setuju','ubah'))
    WHERE p.no_po = ?", array($no_po))->row();
if ($sumber && $sumber->id_rfq) :
    $i = array('id_rfq' => $sumber->id_rfq, 'no_rfq' => $sumber->no_rfq, 'pemenang' => $sumber->pemenang, 'item' => $sumber->item, 'total_item' => $sumber->total_item,
        'penawaran' => $sumber->penawaran, 'top' => json_decode((string)$sumber->top_json, true) ?: array(), 'alasan' => $sumber->alasan_pilih,
        'disetujui' => $sumber->disetujui, 'ubah' => $sumber->aksi === 'ubah' ? $sumber->alasan_approver : '');
    include __DIR__ . '/_info_rfq.php'; ?>
<?php elseif ($sumber && $sumber->tipe === 'project consultant'): ?>
    <div class="callout callout-info">Sumber PO: <b>Project Consultant</b> (tidak melalui RFQ).<?php if ((string)$sumber->alasan_tanpa_rfq !== ''): ?> Alasan: <?= html_escape($sumber->alasan_tanpa_rfq) ?><?php endif ?></div>
<?php elseif ($sumber && (string)$sumber->alasan_tanpa_rfq !== ''): ?>
    <div class="callout callout-warning"><b>Penunjukan langsung (tanpa RFQ):</b> <?= html_escape($sumber->alasan_tanpa_rfq) ?></div>
<?php endif ?>
