<?php
/** php application/modules/supplier/tests/Supplier_rules_test.php */
define('BASEPATH', 'test');
require dirname(__DIR__) . '/libraries/Supplier_rules.php';
$n = 0;
function ok($c, $label) { global $n; $n++; if (!$c) { fwrite(STDERR, "FAIL: $label\n"); exit(1); } }
$R = 'Supplier_rules';

ok($R::kode_berikutnya([]) === 'SUP-001', 'kode pertama');
ok($R::kode_berikutnya(['SUP2300003', 'SUP-002', 'SUP-010', null]) === 'SUP-011', 'kode lama diabaikan');
ok($R::kode_berikutnya(['SUP-999']) === 'SUP-1000', 'lewat 3 digit');

list($rows, $err) = $R::rekening([['bank' => 'BCA', 'nomor' => '1'], ['bank' => '', 'nomor' => '', 'atas_nama' => ''], ['bank' => 'Mandiri', 'nomor' => '2', 'atas_nama' => 'X', 'utama' => '1']], 'PT A');
ok($err === null && count($rows) === 2 && $rows[0]['atas_nama'] === 'PT A' && $rows[0]['utama'] === 0 && $rows[1]['utama'] === 1, 'rekening');
list($rows) = $R::rekening([['bank' => 'A', 'nomor' => '1'], ['bank' => 'B', 'nomor' => '2']], 'PT');
ok($rows[0]['utama'] === 1 && $rows[1]['utama'] === 0, 'utama default baris pertama');
list($rows) = $R::rekening([['bank' => 'A', 'nomor' => '1', 'utama' => 1], ['bank' => 'B', 'nomor' => '2', 'utama' => 1]], 'PT');
ok($rows[0]['utama'] === 1 && $rows[1]['utama'] === 0, 'hanya 1 utama');
list(, $err) = $R::rekening([['bank' => 'BCA', 'nomor' => '']], 'PT');
ok($err !== null, 'baris tidak lengkap');
ok($R::teks_rekening([['bank' => 'BCA', 'nomor' => str_repeat('9', 60), 'utama' => 1]]) === substr('BCA ' . str_repeat('9', 60), 0, 50) && $R::teks_rekening([]) === '', 'teks bank_account');

$d = ['nama' => 'PT Baru', 'jenis' => 'vendor', 'pkp' => '1', 'tax_number' => '01', 'email' => 'a@b.com'];
ok($R::periksa($d, []) === null, 'valid');
foreach (['nama' => '', 'jenis' => 'x', 'pkp' => '', 'tax_number' => '', 'email' => '', 'email2' => 'salah', 'email3' => 'a@b'] as $k => $v) {
    ok($R::periksa([$k => $v] + $d, []) !== null, "ditolak: $k");
}
ok($R::periksa($d, [['nama' => ' pt baru ', 'jenis' => 'vendor']]) !== null, 'nama kembar');
ok($R::periksa(['pkp' => '0', 'tax_number' => ''] + $d, []) === null, 'non PKP tanpa NPWP');
$e = ['nama' => 'E-COMMERCE', 'jenis' => 'ecom', 'pkp' => '0'];
ok($R::periksa($e, []) === null, 'ecom tanpa email');
ok($R::periksa($e, [['nama' => 'Toko', 'jenis' => 'ecom']]) !== null, 'ecom kedua ditolak');
echo "OK $n cek\n";
