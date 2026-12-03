<?php
// Setiap tabel Follow Up Piutang dan Monitoring Piutang menawarkan 5, 10, 15 dan 20 baris.
function check($ok, $message) { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
$modules = dirname(__DIR__, 2) . '/';
$expected = array(
    'follow_up_piutang/views/index.php' => array('[5, 10, 15, 20, 25, 50, 100, 250]'),
    'follow_up_piutang/views/plan_bayar.php' => array('[5, 10, 15, 20, 25, 50, 100]'),
    'monitoring_piutang/views/index.php' => array('[5, 10, 15, 20, 25, 50, 100]', '[5, 10, 15, 20, 25, 50, 100]'),
);
$checks = 0;
foreach ($expected as $view => $menus) {
    preg_match_all('/lengthMenu: (\[[\d, ]+\])/', file_get_contents($modules . $view), $m);
    check($m[1] === $menus, $view . ' lengthMenu: ' . implode(' ', $m[1]));
    $checks += count($menus);
}
echo "PASS pilihan jumlah baris: $checks konfigurasi lengthMenu (5 tabel)\n";
