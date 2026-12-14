<?php
// Urutan dokumen: jenis transaksi (seperti kartu ringkasan), lalu nomor terkecil ke terbesar.
require dirname(__DIR__) . '/libraries/Rp_sort.php';

$checks = 0;
function check($ok, $message)
{
    global $checks;
    if (!$ok) {
        fwrite(STDERR, "FAIL: $message\n");
        exit(1);
    }
    $checks++;
}

$docs = [
    ['BUK', 'BUK-1'],
    ['Direct Payment', 'DPM-2026-00001'],
    ['pengembalian_pph', 'KPPH/2026/12/0001'],
    ['refill_pettycash', 'RPC-2026-0001'],
    ['Petty Cash Hutang', 'PHP-2026-0002'],
    ['Transportasi', 'RQ-2026-00002'],
    ['Transport', 'RQ-2026-00001'],
    ['Periodik', 'PI-2026-01-000001'],
    ['Periodik', 'PERIODIK-2026-00009'],
    ['Expense', 'EXP-2026-00001'],
    ['Kasbon', 'KS-2026-00002'],
    ['Kasbon', 'KS-2025-00010'],
    ['Cash', 'DPM-2026-00005'],
];
$rows = array_map(static function ($doc) { return ['kategori' => $doc[0], 'no_dokumen' => $doc[1]]; }, $docs);
$expected = ['DPM-2026-00005', 'KS-2025-00010', 'KS-2026-00002', 'EXP-2026-00001', 'PERIODIK-2026-00009', 'PI-2026-01-000001',
    'RQ-2026-00001', 'RQ-2026-00002', 'PHP-2026-0002', 'RPC-2026-0001', 'KPPH/2026/12/0001', 'DPM-2026-00001', 'BUK-1'];
check(array_column(Rp_sort::sort($rows), 'no_dokumen') === $expected, 'urutan array');

$objects = array_map(static function ($row) { return (object) $row; }, $rows);
$sorted = Rp_sort::sort($objects);
check(is_object($sorted[0]) && $sorted[0]->no_dokumen === $expected[0], 'baris object tetap object');

// Ejaan tipe lama di payment_approve harus masuk jenis yang sama.
foreach (['cash' => 0, 'kasbon' => 1, 'expense' => 2, 'periodik' => 3, 'transport' => 4, 'petty_cash_hutang' => 5, 'direct_payment' => 7] as $tipe => $rank) {
    check(Rp_sort::rank($tipe) === $rank, "rank tipe $tipe");
}
check(Rp_sort::rank(null) === 8 && Rp_sort::rank('') === 8, 'jenis kosong paling bawah');

// Versi SQL harus memberi peringkat yang sama dengan versi PHP.
$db = new PDO('sqlite::memory:');
$query = $db->prepare('SELECT ' . Rp_sort::sql('?1'));
foreach (array_merge(array_column($docs, 0), ['petty_cash_hutang', 'direct_payment', '']) as $kategori) {
    $query->execute([$kategori]);
    check((int) $query->fetchColumn() === Rp_sort::rank($kategori), "rank SQL $kategori");
}

// Sort dari header tabel; $list sudah dalam urutan default.
$list = [
    ['no_dokumen' => 'A', 'request_by' => 'budi', 'dpp' => 900.0],
    ['no_dokumen' => 'B', 'request_by' => 'Andi', 'dpp' => 1000.0],
    ['no_dokumen' => 'C', 'request_by' => 'andi', 'dpp' => 50.0],
];
$order = static function ($field, $dir) use ($list) {
    return implode('', array_column(Rp_sort::byColumn($list, $field, $dir), 'no_dokumen'));
};
check($order('dpp', 'asc') === 'CAB' && $order('dpp', 'desc') === 'BAC', 'DPP diurutkan sebagai angka');
check($order('request_by', 'asc') === 'BCA', 'teks tanpa beda huruf besar, nilai sama ikut urutan default');
check($order('request_by', 'desc') === 'ABC', 'descending tetap menjaga urutan default untuk nilai sama');
check($order(null, 'asc') === 'ABC' && $order(null, 'desc') === 'CBA', 'kolom No. Dokumen');

echo "PASS urutan Request Payment: $checks checks\n";
