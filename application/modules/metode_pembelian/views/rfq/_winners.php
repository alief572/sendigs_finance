<?php defined('BASEPATH') or exit('No direct script access allowed'); include __DIR__ . '/_helpers.php';
$groups = Rfq_model::winners($rfq, $picks);
$total = 0;
foreach ($groups as $g): $t = $g['total']; $total += $t['total']; ?>
    <div><b><?= html_escape($g['supplier']['nama']) ?></b> · <?= html_escape(implode(', ', array_column($g['items'], 'nm_item'))) ?> · subtotal <?= rfq_nf($t['sub']) ?><?= $t['ppn'] ? ' + PPN ' . rfq_nf($t['ppn']) : '' ?><?= $t['ongkir'] ? ' + ongkir ' . rfq_nf($t['ongkir']) : '' ?> = <b><?= rfq_nf($t['total']) ?></b></div>
<?php endforeach ?>
<b>Total semua: <?= rfq_nf($total) ?></b> · <?= count($groups) ?> PO
