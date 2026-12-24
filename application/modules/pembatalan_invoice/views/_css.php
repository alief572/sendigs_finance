<?php foreach (['penghapusan-piutang', 'pembatalan-invoice'] as $css): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $css . '.css?v=' . filemtime(FCPATH . 'assets/css/' . $css . '.css')) ?>">
<?php endforeach ?>
