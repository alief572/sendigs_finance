<?php defined('BASEPATH') or exit('No direct script access allowed');
$label = array('tutup' => 'Penawaran ditutup', 'buka' => 'Penawaran dibuka kembali', 'ajukan' => 'Diajukan', 'setuju' => 'Disetujui', 'ubah' => 'Disetujui, pemenang diubah approver', 'tolak' => 'Ditolak');
if ($logs): ?>
<b>Riwayat</b>
<ul style="font-size:12.5px">
    <?php foreach ($logs as $l): ?>
        <li><?= date('d-m-Y H:i', strtotime($l['created_at'])) ?> · <b><?= html_escape($label[$l['aksi']]) ?></b> oleh <?= html_escape($l['nama']) ?><?= $l['alasan'] ? ' · ' . html_escape($l['alasan']) : '' ?><?= $l['detail'] ? '<span class="t-sub">' . html_escape($l['detail']) . '</span>' : '' ?></li>
    <?php endforeach ?>
</ul>
<?php endif ?>
