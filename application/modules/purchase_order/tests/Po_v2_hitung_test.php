<?php
// Total PO dihitung server saat Edit PO. Jalankan: php Po_v2_hitung_test.php
define('BASEPATH', __DIR__);
require __DIR__ . '/../libraries/Po_v2.php';

$pass = 0;
function check($ok, $label)
{
    global $pass;
    if (!$ok) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
    $pass++;
}
function gagal(array $items, $ongkir)
{
    try {
        Po_v2::hitung($items, $ongkir, true);
    } catch (InvalidArgumentException $e) {
        return true;
    }
    return false;
}

$h = Po_v2::hitung(array(1 => array('qty' => 2, 'harga' => 500000, 'diskon' => 100000)), 50000, true);
check($h['gross'] == 1050000 && $h['diskon'] == 100000, 'nilai dan diskon');
check($h['ppn'] == 104500 && $h['total'] == 1054500, 'PPN dan total dengan ongkir');
check($h['items'][1]['total'] == 999000, 'total baris');
$h = Po_v2::hitung(array(1 => array('qty' => 1, 'harga' => 1000, 'diskon' => 0)), 0, false);
check($h['ppn'] == 0 && $h['total'] == 1000, 'non-PKP');
check(gagal(array(1 => array('qty' => 0, 'harga' => 1, 'diskon' => 0)), 0), 'qty 0 ditolak');
check(gagal(array(1 => array('qty' => 1, 'harga' => 10, 'diskon' => 11)), 0), 'diskon melebihi nilai ditolak');
check(gagal(array(1 => array('qty' => 1, 'harga' => 10, 'diskon' => 0)), -1), 'ongkir minus ditolak');

echo "PASS $pass\n";
