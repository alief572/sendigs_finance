<?php
// php application/modules/purchase_order/tests/Po_journal_test.php  (angka: prosedur-po.xlsx bagian E)
define('BASEPATH', __DIR__);
require __DIR__ . '/../libraries/Po_journal.php';

$pass = 0;
$fail = 0;
function check($label, $actual, $expected)
{
    global $pass, $fail;
    if ($actual === $expected) {
        $pass++;
        return;
    }
    $fail++;
    echo "FAIL $label: " . var_export($actual, true) . ' != ' . var_export($expected, true) . "\n";
}
/** Saldo debit - kredit per akun setelah semua jurnal; payment menutup hutang sebesar total tagihan. */
function saldo(array $docs, $coa_debit = '6000')
{
    $s = array(Po_journal::COA_UANG_MUKA => 0, Po_journal::COA_UNBILL => 0, Po_journal::COA_HUTANG => 0, Po_journal::COA_PPN_MASUKAN => 0, $coa_debit => 0);
    foreach ($docs as $d) {
        foreach ($d['jurnal'] as $l) $s[$l['coa']] += $l['debit'] - $l['kredit'];
        if (isset($d['total'])) $s[Po_journal::COA_HUTANG] += $d['total'];
    }
    return array((float)$s[Po_journal::COA_UANG_MUKA], (float)$s[Po_journal::COA_UNBILL], (float)$s[Po_journal::COA_HUTANG], (float)$s[$coa_debit], (float)$s[Po_journal::COA_PPN_MASUKAN]);
}
function top(array $pairs)
{
    return array_map(function ($p) { return array('group_top' => $p[0], 'progress' => $p[1]); }, $pairs);
}

check('top ok', Po_journal::check_top(top(array(array(75, 20), array(76, 80)))), null);
check('top retensi', Po_journal::check_top(top(array(array(98, 100)))) !== null, true);
check('top kurang', Po_journal::check_top(top(array(array(76, 90)))) !== null, true);
check('dp persen bertahap', (float)Po_journal::dp_persen(top(array(array(75, 10), array(75, 20), array(76, 70)))), 30.0);

// E1 Progress 100%
$in = Po_journal::incoming(array('6000' => 10000000), 0, 0);
$ri = Po_journal::ri_umum(10000000, Po_journal::potong_dp(10000000, 0, 0, 'proporsional', true), true);
check('E1 ppn/total', array($ri['ppn'], $ri['total']), array(1100000.0, 11100000.0));
check('E1 saldo', saldo(array($in, $ri)), array(0.0, 0.0, 0.0, 10000000.0, 1100000.0));

// E2 DP 100% non-PKP: Incoming memotong Uang Muka habis
$dp = Po_journal::ri_dp(2500000, 100, false);
$in = Po_journal::incoming(array('6000' => 2500000), 100, $dp['dpp']);
check('E2 unbill nol', $in['unbill'], 0.0);
check('E2 tanpa baris ppn', count($dp['jurnal']), 2);
check('E2 saldo', saldo(array($dp, $in)), array(0.0, 0.0, 0.0, 2500000.0, 0.0));

// E3 DP 20% proporsional, 2 Incoming
$dp = Po_journal::ri_dp(10000000, 20, true);
check('E3 dp', array($dp['dpp'], $dp['ppn']), array(2000000.0, 220000.0));
$in1 = Po_journal::incoming(array('6000' => 5000000), 20, 2000000);
check('E3 incoming tanpa potong', $in1['potong_dp'], 0.0);
$p1 = Po_journal::potong_dp(5000000, 20, 2000000, 'proporsional', false);
$ri1 = Po_journal::ri_umum(5000000, $p1, true);
check('E3 ri1', array($p1, $ri1['dpp'], $ri1['ppn'], $ri1['total']), array(1000000.0, 4000000.0, 440000.0, 4440000.0));
$p2 = Po_journal::potong_dp(5000000, 20, 2000000 - $p1, 'proporsional', true);
$ri2 = Po_journal::ri_umum(5000000, $p2, true);
check('E3 ri2', array($p2, $ri2['total']), array(1000000.0, 4440000.0));
check('E3 saldo', saldo(array($dp, $in1, $ri1, Po_journal::incoming(array('6000' => 5000000), 20, 2000000), $ri2)), array(0.0, 0.0, 0.0, 10000000.0, 1100000.0));

// E4 potong Full di tagihan pertama
$p1 = Po_journal::potong_dp(5000000, 20, 2000000, 'full', false);
$p2 = Po_journal::potong_dp(5000000, 20, 2000000 - $p1, 'proporsional', true);
check('E4 potong', array($p1, $p2), array(2000000.0, 0.0));
$a = Po_journal::ri_umum(5000000, $p1, true);
$b = Po_journal::ri_umum(5000000, $p2, true);
check('E4 total', array($a['total'], $b['total']), array(3330000.0, 5550000.0));
check('E4 saldo', saldo(array($dp, $in1, $a, $in1, $b)), array(0.0, 0.0, 0.0, 10000000.0, 1100000.0));

// E5 DP bertahap 10% + 20%
$d1 = Po_journal::ri_dp(10000000, 10, true);
$d2 = Po_journal::ri_dp(10000000, 20, true);
$in = Po_journal::incoming(array('6000' => 10000000), 30, 3000000);
$ri = Po_journal::ri_umum(10000000, Po_journal::potong_dp(10000000, 30, 3000000, 'proporsional', true), true);
check('E5 saldo', saldo(array($d1, $d2, $in, $ri)), array(0.0, 0.0, 0.0, 10000000.0, 1100000.0));

check('potong tidak melebihi nilai', Po_journal::potong_dp(500000, 20, 2000000, 'full', false), 500000.0);
try {
    Po_journal::incoming(array('' => 1000), 0, 0);
    check('coa kosong ditolak', false, true);
} catch (InvalidArgumentException $e) {
    check('coa kosong ditolak', true, true);
}

// Beberapa COA dalam satu PO (PR Departemen) dan pembagian ongkir
$ongkir = Po_journal::bagi_ongkir(100000, array('X' => 3000000, 'Y' => 1000000));
check('ongkir dibagi', $ongkir, array('X' => 75000.0, 'Y' => 25000.0));
$in = Po_journal::incoming(array('X' => 3000000 + $ongkir['X'], 'Y' => 1000000 + $ongkir['Y']), 0, 0);
check('dua COA', $in['jurnal'], array(
    array('coa' => 'X', 'debit' => 3075000.0, 'kredit' => 0.0),
    array('coa' => 'Y', 'debit' => 1025000.0, 'kredit' => 0.0),
    array('coa' => Po_journal::COA_UNBILL, 'debit' => 0.0, 'kredit' => 4100000.0),
));
check('ongkir sisa ke COA terakhir', Po_journal::bagi_ongkir(100, array('X' => 1, 'Y' => 1, 'Z' => 1)), array('X' => 33.0, 'Y' => 33.0, 'Z' => 34.0));
check('ongkir satu COA', Po_journal::bagi_ongkir(99999, array('X' => 7)), array('X' => 99999.0));
check('ongkir kecil tidak minus', min(Po_journal::bagi_ongkir(2, array('W' => 1, 'X' => 1, 'Y' => 1, 'Z' => 1))) >= 0, true);
$in = Po_journal::incoming(array('X' => 600, 'Y' => 400), 100, 1000);
check('DP 100% dua COA', array($in['potong_dp'], $in['unbill'], count($in['jurnal'])), array(1000.0, 0.0, 3));

echo "$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
