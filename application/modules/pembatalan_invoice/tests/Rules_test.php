<?php
/** php application/modules/pembatalan_invoice/tests/Rules_test.php */
define('BASEPATH', 'test');
require dirname(__DIR__) . '/libraries/Pembatalan_invoice_rules.php';
$R = 'Pembatalan_invoice_rules';
$n = 0;
function ok($cond, $label) { global $n; $n++; if (!$cond) { fwrite(STDERR, "FAIL: $label\n"); exit(1); } }
function row($coa, $d, $k) { return ['coa' => $coa, 'nm_coa' => 'N' . $coa, 'debit' => $d, 'kredit' => $k]; }
function shape($lines) { return array_map(function ($l) { return [$l['coa'], (float) $l['debit'], (float) $l['kredit']]; }, $lines); }

$pkp = $R::jurnal_retur([row('1102-01-01', '11100000.00', 0), row('2104-01-07', 0, '1100000.00'), row('4101-01-01', 0, '10000000.00')], '4999-01-01', 'Retur Penjualan', 'INV/1', 'PT A');
ok(shape($pkp) === [['2104-01-07', 1100000.0, 0.0], ['4999-01-01', 10000000.0, 0.0], ['1102-01-01', 0.0, 11100000.0]], 'PKP dibalik, penjualan jadi retur');
$wapu = $R::jurnal_retur([row('1106-01-08', 2750000, 0), row('1102-01-01', 25000000, 0), row('2104-01-09', 0, 2750000), row('4101-01-01', 0, 25000000)], '', 'Retur Penjualan', 'INV/2', 'PT B');
ok(shape($wapu) === [['2104-01-09', 2750000.0, 0.0], ['', 25000000.0, 0.0], ['1106-01-08', 0.0, 2750000.0], ['1102-01-01', 0.0, 25000000.0]], 'WAPU');
$umkm = $R::jurnal_retur([row('1102-01-01', '20360000.01', 0), row('4101-01-01', 0, '20360000.01')], 'X', 'Retur', 'INV/3', 'PT C');
ok(shape($umkm) === [['X', 20360000.01, 0.0], ['1102-01-01', 0.0, 20360000.01]], 'Non-PKP dengan sen');
$lama = $R::jurnal_retur([row('1102-01-01', 352015500, 0), row('1106-01-02', 6459000, 0), row('2104-01-07', 0, 35524500), row('4101-01-01', 0, 322950000)], 'X', 'Retur', 'INV/4', 'PT D');
ok(count($lama) === 4 && $lama[0]['coa'] === '2104-01-07', 'invoice lama dengan PPh dibayar dimuka');
foreach ([[row('1102-01-01', 100, 0), row('2104-01-07', 0, 100)], [row('1102-01-01', 100, 0), row('4101-01-01', 0, 90)]] as $bad) {
    try { $R::jurnal_retur($bad, 'X', 'R', 'INV', 'C'); ok(false, 'jurnal tidak valid harus ditolak'); } catch (RuntimeException $e) { ok(true, 'ditolak'); }
}

$inv = ['id' => '1', 'tax_treatment' => 'PKP', 'sts_batal' => 0, 'sts_close' => null, 'non_kons' => '0', 'penerimaan' => 0,
    'saldo_piutang' => '100.00', 'total_akhir_jurnal' => '100.00', 'jurnal_debit' => '100.00'];
ok($R::block_reason($inv) === null, 'invoice bebas');
foreach (['penerimaan' => 1, 'saldo_piutang' => '50.00', 'sts_batal' => 1, 'sts_close' => '1', 'tax_treatment' => 'DEP', 'jurnal_debit' => null] as $k => $v) {
    ok($R::block_reason([$k => $v] + $inv) !== null, "diblok: $k");
}
ok($R::block_reason(['jurnal_debit' => '90.00'] + $inv) !== null, 'jurnal beda nilai');
ok($R::block_reason(['sts_close' => '1', 'non_kons' => '1'] + $inv) !== null, 'non konsultasi close juga diblok');
ok($R::nomor('2026-12-31', 3) === 'PB-2612-003' && $R::nomor('2027-01-01', 1) === 'PB-2701-001', 'nomor');
ok($R::bulan('2027-01') === 'Januari 2027' && $R::bulan('') === '-', 'bulan');
ok(!$R::boleh_review(['created_by' => 'Fin'], 'fin') && !$R::boleh_review(['created_by' => 'a', 'updated_by' => 'b'], 'b') && $R::boleh_review(['created_by' => 'fin'], 'dir') && $R::boleh_review(['created_by' => 'admin'], 'admin'), 'self review');
echo "OK $n cek\n";
