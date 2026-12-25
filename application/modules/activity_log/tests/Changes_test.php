<?php
define('BASEPATH', __DIR__);
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
require dirname(__DIR__, 3) . '/libraries/Audit_changes.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$changes = new Audit_changes();
$fields = array(
    'jumlah' => array('label' => 'Jumlah', 'type' => 'number'),
    'rek' => array('label' => 'No. Rekening', 'type' => 'account'),
    'kode' => array('label' => 'Kode'),
);
check($changes->diff(array('jumlah' => '0', 'rek' => '123', 'kode' => 'A', 'modified_on' => 'x'), array('jumlah' => '0.00', 'rek' => '123', 'kode' => 'A', 'modified_on' => 'y'), $fields) === array(), 'Format angka atau kolom tak terdaftar dianggap perubahan');
check($changes->diff(array('jumlah' => null), array('jumlah' => 0), $fields) === array(), 'NULL dan 0 pada nominal harus sama');
$r = $changes->diff(array('jumlah' => '2500000', 'kode' => '007'), array('jumlah' => '2750000.50', 'kode' => '7'), $fields);
check($r['old'] === array('Jumlah' => '2,500,000', 'Kode' => '007') && $r['new'] === array('Jumlah' => '2,750,000.50', 'Kode' => '7'), 'Nominal atau kode berawalan nol salah');
$r = $changes->diff(array('rek' => '1230004521'), array('rek' => '5550008890'), $fields);
check($r['old']['No. Rekening'] === '******4521' && $r['new']['No. Rekening'] === '******8890', 'Rekening tidak disamarkan');
$r = $changes->diff(array('rek' => '1110001234'), array('rek' => '8880001234'), $fields);
check($r['new']['No. Rekening'] === '******1234 (diubah)' && strpos(json_encode($r), '8880001234') === false, 'Rekening dengan akhiran sama hilang atau bocor');
check($changes->diff(array('rek' => '12'), array('rek' => '34'), $fields)['new']['No. Rekening'] === '** (diubah)', 'Rekening pendek bocor');
$item = function ($old, $new) use ($changes) {
    return $changes->diff(array(), array(), array(), array(array('old' => $old, 'new' => $new, 'key' => 'id',
        'label' => function ($row) { return 'Item: ' . $row['nama']; },
        'fields' => array('nama' => array('label' => 'Nama'), 'harga' => array('label' => 'Harga', 'type' => 'number')))));
};
$r = $item(array(array('id' => 1, 'nama' => 'Tiket', 'harga' => 500000), array('id' => 2, 'nama' => 'Hotel', 'harga' => 1)),
    array(array('id' => 1, 'nama' => 'Tiket', 'harga' => 750000), array('id' => '', 'nama' => 'Taksi', 'harga' => 2)));
$lines = array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['detail_changes']);
check($lines === array('Item: Tiket|Harga|500,000>750,000', 'Item: Hotel|Nama|Hotel>', 'Item: Hotel|Harga|1>', 'Item: Taksi|Nama|>Taksi', 'Item: Taksi|Harga|>2'), 'Baris ubah/hapus/tambah salah: ' . implode('; ', $lines));
$many = array();
for ($i = 1; $i <= 3000; $i++) { $many[] = array('id' => $i, 'nama' => str_repeat('n', 100), 'harga' => $i); }
$r = $item(array(), $many);
check(strlen(json_encode($r)) <= Audit_changes::MAX_BYTES && $r['omitted'] === 6000 - count($r['detail_changes']) && $r['omitted'] > 0, 'Pemotongan salah');
echo "PASS: perubahan field, nominal, rekening, baris detail, batas ukuran\n";
