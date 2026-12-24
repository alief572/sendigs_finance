<?php
require dirname(__DIR__) . '/libraries/Stock_dpm_journal.php';

$checks = 0;
function ok($condition, $label)
{
    global $checks;
    $checks++;
    if (!$condition) { fwrite(STDERR, "FAIL $label\n"); exit(1); }
}
function item($name, $qty, $price, $coa)
{
    return (object) ['id_material' => 1, 'stock_name' => $name, 'propose_purchase' => $qty, 'price_ref' => $price, 'no_coa' => $coa];
}
function fails($items, $needle, $label, $names = [])
{
    try {
        Stock_dpm_journal::lines('DPM-X', $items, $names, 1000);
    } catch (DomainException $e) {
        ok(strpos($e->getMessage(), $needle) !== false, $label . ': ' . $e->getMessage());
        return;
    }
    ok(false, $label . ' harus gagal');
}
$names = ['6201-01-03' => 'Keperluan Kantor', '6201-01-01' => 'ATK dan Percetakan'];

$one = Stock_dpm_journal::lines('DPM-X', [item('Materai', '150.00000', '10000.00', '6201-01-03')], $names, '1500000.00');
ok($one === [['coa' => '6201-01-03', 'nm_coa' => 'Keperluan Kantor', 'keterangan' => 'Materai', 'debit' => '1500000.00']], 'satu barang');

$many = Stock_dpm_journal::lines('DPM-X', [
    item('Materai', 150, 10000, '6201-01-03'),
    item('Kertas', 6, 50000, '6201-01-01'),
    item('Pulpen', 100, 2000, '6201-01-01'),
    item('Batal', 0, 9999, ''),
], $names, 2000000);
ok(array_column($many, 'debit') === ['1500000.00', '300000.00', '200000.00'], 'per barang, qty 0 dilewati');
ok(array_column($many, 'keterangan') === ['Materai', 'Kertas', 'Pulpen'], 'COA sama tidak digabung');

$thirds = Stock_dpm_journal::lines('DPM-X', [item('A', 1, 1, '6201-01-01'), item('B', 1, 1, '6201-01-01'), item('C', 1, 1, '6201-01-01')], $names, 100);
ok(array_column($thirds, 'debit') === ['33.33', '33.33', '33.34'], 'sisa sen di baris terakhir');

$actual = Stock_dpm_journal::lines('DPM-X', [item('A', 1, 300, '6201-01-01'), item('B', 1, 100, '6201-01-03')], $names, 1000);
ok(array_column($actual, 'debit') === ['750.00', '250.00'], 'nominal bayar beda dari harga referensi');

fails([item('Spidol', 1, 100, '')], 'Spidol', 'tanpa COA', $names);
fails([item('Spidol', 1, 100, null)], 'belum diisi', 'COA null', $names);
fails([item('Spidol', 1, 100, '9999-00-00')], 'tidak terdaftar', 'COA tidak terdaftar', $names);
fails([], 'tidak ditemukan', 'tanpa barang');
fails([item('A', 0, 100, '6201-01-01')], 'nilainya nol', 'semua qty 0', $names);

echo "PASS Stock DPM journal: $checks checks\n";
