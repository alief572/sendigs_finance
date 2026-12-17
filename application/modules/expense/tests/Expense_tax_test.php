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

// Jurnal Expense Report seperti di controller: biaya + baris pajak + selisih - kasbon.
function balance($kasbon, $dpp, array $tax)
{
    $selisih = $kasbon - Expense_tax::total($dpp, $tax);
    $debit = $dpp + max($selisih, 0);
    $kredit = $kasbon + max(-$selisih, 0);
    foreach (Expense_tax::rows($tax) as $row) { $debit += $row['debit']; $kredit += $row['kredit']; }
    return [$selisih, round($debit - $kredit, 2)];
}

$none = Expense_tax::read([]);
ok(Expense_tax::rows($none) === [] && Expense_tax::total(500, $none) === 500.0, 'tanpa pajak sama seperti sekarang');

$potong = Expense_tax::read(['nilai_pph' => '40,000', 'pph_jenis' => '23']);
ok(balance(2000000, 2000000, $potong) === [0.0, 0.0], 'PPh dipotong: tidak ada lebih kasbon, balance');
ok(array_column(Expense_tax::rows($potong), 'coa') === ['2104-01-03', '2104-01-03'], 'COA PPh 23');

$ppn = Expense_tax::read(['nilai_ppn' => 220000, 'nilai_pph' => 40000, 'pph_jenis' => '21']);
ok(balance(2000000, 2000000, $ppn) === [-220000.0, 0.0], 'PPN jadi lebih expense, balance');
ok(balance(3000000, 2000000, $ppn) === [780000.0, 0.0], 'lebih kasbon, balance');
ok(balance(0, 2000000, $ppn) === [-2220000.0, 0.0], 'expense langsung diganti DPP + PPN');
ok(Expense_tax::rows($ppn)[1]['coa'] === '2104-01-02', 'COA PPh 21');

// Bentuk baris "ditanggung" tetap seimbang walau COA belum diisi.
$tanggung = ['ppn' => 0.0, 'pph' => 40000.0, 'jenis' => '23', 'mode' => 'tanggung'];
ok(balance(2000000, 2000000, $tanggung) === [-40000.0, 0.0], 'PPh ditanggung jadi lebih expense, balance');

foreach ([['nilai_ppn' => '-1'], ['nilai_pph' => 'abc'], ['nilai_pph' => 1, 'pph_mode' => 'tanggung']] as $bad) {
    if (isset($bad['pph_mode']) && Expense_tax::COA_BEBAN_PPH !== '') continue;
    try { Expense_tax::read($bad); ok(false, 'input buruk harus ditolak'); } catch (DomainException $e) { ok(true, 'ditolak'); }
}

$noColumn = new class { public function field_exists() { return false; } };
ok(Expense_tax::columns($none, $noColumn) === [], 'sebelum migration, simpan tanpa pajak tidak menyentuh kolom baru');
ok(count(Expense_tax::columns($potong, $noColumn)) === 4, 'ada pajak: kolom ikut disimpan');

echo "PASS $passed\n";
