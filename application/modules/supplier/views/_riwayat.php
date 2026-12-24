<?php if (!$penilaian) : ?>
	<div class="text-muted" style="font-size:12.5px">Belum ada penilaian.</div>
<?php else : ?>
	<div class="table-responsive"><table class="table table-bordered" style="margin:0;font-size:12.5px">
		<thead><tr><th>Tanggal</th><th>Penilai</th><th class="text-center">Skor</th><th>Catatan</th><th>Ref PO</th></tr></thead>
		<tbody><?php foreach ($penilaian as $n) : ?>
			<tr><td><?= date('d-m-Y', strtotime($n['created_at'])) ?></td><td><?= html_escape($n['created_by']) ?></td>
				<td class="text-center"><span class="rate-s"><?= str_repeat('&#9733;', (int) $n['skor']) . str_repeat('&#9734;', 5 - (int) $n['skor']) ?></span></td>
				<td style="white-space:pre-line"><?= html_escape($n['catatan']) ?></td><td><?= html_escape($n['no_po'] ?: '-') ?></td></tr>
		<?php endforeach ?></tbody>
	</table></div>
<?php endif ?>
