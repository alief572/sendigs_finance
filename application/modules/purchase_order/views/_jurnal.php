<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Tabel jurnal PO. $lines = array(coa, nama, ket, debit, kredit). */
$d = array_sum(array_column($lines, 'debit'));
$k = array_sum(array_column($lines, 'kredit')); ?>
<table class="table table-bordered table-condensed">
	<thead><tr><th>COA</th><th>Nama akun</th><th>Deskripsi</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr></thead>
	<tbody>
		<?php foreach ($lines as $l) : ?>
			<tr><td><?= html_escape($l['coa']) ?></td><td><?= html_escape($l['nama']) ?></td><td><?= html_escape($l['ket']) ?></td><td class="text-right"><?= number_format($l['debit']) ?></td><td class="text-right"><?= number_format($l['kredit']) ?></td></tr>
		<?php endforeach ?>
	</tbody>
	<tfoot><tr><th colspan="3" class="text-right">Balancing</th><th class="text-right"><?= number_format($d) ?></th><th class="text-right"><?= number_format($k) ?></th></tr></tfoot>
</table>
