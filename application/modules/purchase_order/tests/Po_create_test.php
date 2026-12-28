<?php
// Aturan item Create PO versi 2 (Po_pr::pilih) dan TOP. Jalankan: php Po_create_test.php
define('BASEPATH', __DIR__);
require __DIR__ . '/../libraries/Po_pr.php';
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
function ditolak(array $items, array $input, $mode)
{
    try {
        Po_pr::pilih($items, $input, $mode);
    } catch (InvalidArgumentException $e) {
        return true;
    }
    return false;
}

$items = array(
    array('id' => 1, 'nama' => 'A', 'sisa' => 0.0),
    array('id' => 2, 'nama' => 'B', 'sisa' => 22.0),
    array('id' => 3, 'nama' => 'C', 'sisa' => 5.0),
);
$baris = function ($qty, $harga = 100, $jenis = 'Barang') {
    return array('on' => '1', 'qty' => $qty, 'harga' => $harga, 'jenis' => $jenis);
};
$penuh = array(1 => $baris(3), 2 => $baris(22), 3 => $baris(5));
$ambil = Po_pr::pilih($items, $penuh, 'penuh');
check(array_column($ambil, 'id') === array(2, 3), 'item bersisa 0 tidak pernah diambil walau dikirim');
check(count(Po_pr::pilih($items, array(2 => $baris(10)), 'partial')) === 1, 'partial');
check(ditolak($items, $penuh, 'partial'), 'partial tetapi semua diambil');
check(ditolak($items, array(2 => $baris(22)), 'penuh'), 'penuh tetapi ada yang tidak dicentang');
check(ditolak($items, array(2 => $baris(23)), 'partial'), 'qty melebihi sisa');
check(ditolak($items, array(2 => $baris(0)), 'partial'), 'qty 0');
check(ditolak($items, array(2 => $baris(1, 0)), 'partial'), 'harga kosong');
check(ditolak($items, array(2 => $baris(1, 100, '')), 'partial'), 'jenis kosong');
check(ditolak($items, array(), 'partial'), 'tidak ada item');
check(ditolak($items, $penuh, ''), 'mode kosong');

$h = Po_v2::hitung(array(2 => array('qty' => 22, 'harga' => 333, 'diskon' => 0)), 1000, true);
check($h['gross'] == 8326 && $h['ppn'] == 916 && $h['total'] == 9242, 'total tanpa diskon dengan ongkir');
check(Po_journal::check_top(array(array('group_top' => 75, 'progress' => 50))) !== null, 'TOP bukan 100%');

echo "PASS $pass\n";
