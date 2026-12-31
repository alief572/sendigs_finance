<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Tabel jurnal PO. $lines = array(tgl, coa, nama, ket, debit, kredit); tgl kosong diisi JS lewat [data-tgl]. */
$d = array_sum(array_column($lines, 'debit'));
$k = array_sum(array_column($lines, 'kredit')); ?>
<table class="table table-bordered table-condensed">
	<thead><tr><th>Tanggal</th><th>COA</th><th>Nama akun</th><th>Deskripsi</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr></thead>
	<tbody>
		<?php foreach ($lines as $l) : ?>
			<tr><td class="text-nowrap" data-tgl><?= $l['tgl'] ? date('d-M-Y', strtotime($l['tgl'])) : '' ?></td><td class="text-nowrap"><?= html_escape($l['coa']) ?></td><td><?= html_escape($l['nama']) ?></td><td><?= html_escape($l['ket']) ?></td><td class="text-right"><?= number_format($l['debit']) ?></td><td class="text-right"><?= number_format($l['kredit']) ?></td></tr>
		<?php endforeach ?>
	</tbody>
	<tfoot><tr><th colspan="4" class="text-right">Balancing</th><th class="text-right"><?= number_format($d) ?></th><th class="text-right"><?= number_format($k) ?></th></tr></tfoot>
</table>
