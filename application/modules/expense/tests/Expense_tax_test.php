<?php
define('BASEPATH', __DIR__);
require __DIR__ . '/../libraries/Expense_tax.php';

$passed = 0;
function ok($condition, $label)
{
    global $passed;
    if (!$condition) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
    $passed++;
}

// Jurnal Expense Report seperti di controller (ER-R-11): selisih, bagian PPh, selisih debit-kredit.
function journal($kasbon, $realisasi, array $tax)
{
    $selisih = $kasbon - Expense_tax::total($realisasi, $tax);
    $pphPart = $kasbon > 0 ? Expense_tax::pphLebihKasbon($selisih, $tax) : 0.0;
    $biaya = Expense_tax::biaya($realisasi, $tax);
    $debit = $biaya + ($selisih > 0 && $kasbon > 0 ? $selisih - $pphPart : 0);
    $kredit = $kasbon > 0 ? $kasbon - $pphPart : 0;
    if ($selisih < 0) $kredit += -$selisih;
    foreach (Expense_tax::rows($tax) as $row) { $debit += $row['debit']; $kredit += $row['kredit']; }
    return [$selisih, $pphPart, round($debit - $kredit, 2), $biaya];
}

function throws($fn)
{
    try { $fn(); } catch (DomainException $e) { return true; }
    return false;
}

// Tanpa pajak: sama seperti sekarang.
$none = Expense_tax::read([]);
ok(Expense_tax::rows($none) === [] && Expense_tax::total(500, $none) === 500.0, 'tanpa pajak: total = realisasi');
ok(journal(600, 500, $none) === [100.0, 0.0, 0.0, 500.0], 'tanpa pajak: lebih kasbon biasa, balance');
ok(journal(0, 500, $none) === [-500.0, 0.0, 0.0, 500.0], 'tanpa pajak: expense langsung, balance');

// Contoh ER-R-11: kasbon 2.000.000, realisasi 1.960.000, PPh 23 40.000.
$pph = Expense_tax::read(['nilai_pph' => '40,000', 'pph_jenis' => '23']);
ok(journal(2000000, 1960000, $pph) === [40000.0, 40000.0, 0.0, 2000000.0], 'PPh: lebih kasbon 40rb seluruhnya dari PPh, biaya 2jt, balance');
ok(Expense_tax::rows($pph) === [['coa' => '2104-01-03', 'label' => 'PPh 23 (dipotong)', 'debit' => 0, 'kredit' => 40000.0]], 'hanya Cr Hutang PPh (tanpa Dr disetor karyawan)');

// Campuran: belanja lebih kecil dan ada PPh -> lebih kasbon 100rb, 40rb dari PPh.
ok(journal(2000000, 1900000, $pph) === [100000.0, 40000.0, 0.0, 1940000.0], 'campuran: bagian PPh 40rb, sisa 60rb ke piutang kelebihan kasbon, balance');
// Lebih kasbon lebih kecil dari PPh: bagian PPh dibatasi selisih.
ok(journal(1980000, 1960000, $pph) === [20000.0, 20000.0, 0.0, 2000000.0], 'bagian PPh = min(PPh, lebih kasbon)');

// PPN + PPh 21.
$ppn = Expense_tax::read(['nilai_ppn' => 220000, 'nilai_pph' => 40000, 'pph_jenis' => '21']);
ok(journal(2000000, 1960000, $ppn) === [-180000.0, 0.0, 0.0, 2000000.0], 'PPN jadi lebih expense, balance');
ok(journal(3000000, 1960000, $ppn) === [820000.0, 40000.0, 0.0, 2000000.0], 'PPN + PPh, lebih kasbon, balance');
ok(journal(0, 1960000, $ppn) === [-2180000.0, 0.0, 0.0, 2000000.0], 'expense langsung diganti = realisasi + PPN, balance');
ok(Expense_tax::rows($ppn)[1]['coa'] === '2104-01-02', 'COA PPh 21');
ok(Expense_tax::rows($ppn)[0]['coa'] === '1106-01-06' && Expense_tax::rows($ppn)[0]['debit'] === 220000.0, 'Dr PPN DN Disetor');

// PPN saja.
$onlyPpn = Expense_tax::read(['nilai_ppn' => 110000]);
ok(journal(1000000, 1000000, $onlyPpn) === [-110000.0, 0.0, 0.0, 1000000.0], 'PPN saja, balance');

// Alokasi PPh per item.
ok(Expense_tax::allocate([100, 300], [true, true], 40) === [10.0, 30.0], 'alokasi proporsional');
ok(Expense_tax::allocate([100, 300], [false, true], 40) === [0.0, 40.0], 'item tak dicentang tidak kena');
ok(Expense_tax::allocate([1, 1, 1], [true, true, true], 1) === [0.33, 0.33, 0.34], 'sisa pembulatan di item terakhir');
ok(array_sum(Expense_tax::allocate([700000, 260000, 1000000], [true, true, true], 40000)) == 40000, 'jumlah alokasi = PPh');
ok(Expense_tax::allocate([100], [false], 0) === [0.0], 'PPh 0 tanpa centang boleh');
ok(throws(function () { Expense_tax::allocate([100, 200], [false, false], 40); }), 'PPh > 0 tanpa item dicentang ditolak');
ok(throws(function () { Expense_tax::allocate([0, 0], [true, true], 40); }), 'item dicentang tanpa realisasi ditolak');

// Input.
foreach ([['nilai_ppn' => '-1'], ['nilai_pph' => 'abc']] as $bad) {
    ok(throws(function () use ($bad) { Expense_tax::read($bad); }), 'input buruk ditolak');
}
ok(throws(function () { Expense_tax::read(['nilai_pph' => 1, 'pph_mode' => 'tanggung']); }), 'dokumen lama "ditanggung" dengan PPh ditolak');
ok(Expense_tax::read(['pph_mode' => 'tanggung']) === $none, 'mode lama tanpa PPh diabaikan');

$noColumn = new class { public function field_exists() { return false; } };
ok(Expense_tax::columns($none, $noColumn) === [], 'sebelum migration, simpan tanpa pajak tidak menyentuh kolom baru');
ok(array_keys(Expense_tax::columns($pph, $noColumn)) === ['nilai_ppn', 'nilai_pph', 'pph_jenis'], 'ada pajak: kolom ikut disimpan (tanpa pph_mode)');

echo "PASS $passed\n";
