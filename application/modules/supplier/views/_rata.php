<?php if (!$penilaian) : ?>
	<span class="rate-0">Belum dinilai</span>
<?php else : $rata = array_sum(array_column($penilaian, 'skor')) / count($penilaian); $bulat = (int) round($rata); ?>
	<span class="rate"><span class="rate-s"><?= str_repeat('&#9733;', $bulat) . str_repeat('&#9734;', 5 - $bulat) ?></span> <b><?= number_format($rata, 1) ?></b> <small>(<?= count($penilaian) ?>)</small></span>
<?php endif ?>
