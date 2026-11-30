<?php
// Daftar dokumen untuk PDF dokumen pengajuan (RP-R-40/41): urutan, dokumen tanpa transfer, filter status dan kategori.
define('BASEPATH', __DIR__);
require_once dirname(__DIR__) . '/libraries/Rp_transfer_record.php';

$checks = 0;
function check($ok, $message) { global $checks; $checks++; if (!$ok) { throw new RuntimeException($message); } }

class FixtureResult
{
    private $rows;
    public function __construct($rows) { $this->rows = array_values($rows); }
    public function result_array() { return $this->rows; }
}

// Meniru kondisi SQL yang relevan: company terurut oleh library, status dan tanggal disaring di sini.
class FixtureDb
{
    public $headers, $transfers, $loose;
    public function table_exists($table) { return true; }
    public function query($sql, $values)
    {
        if (strpos($sql, 'SELECT decided_at') === 0) {
            return new FixtureResult(array_intersect_key($this->headers, array_flip($values)));
        }
        if (strpos($sql, 'FROM payment_approve') !== false && strpos($sql, 'SELECT id, no_doc') !== false) {
            return new FixtureResult([]);
        }
        $between = function ($row) use ($sql, $values) {
            $from = strpos($sql, 'h.decided_at>=?') !== false ? $values[0] : null;
            return $from === null || (substr($row['decided_at'], 0, 10) >= $values[0] && substr($row['decided_at'], 0, 10) <= $values[1]);
        };
        if (strpos($sql, 'id_transfer IS NULL') !== false) {
            return new FixtureResult(array_filter($this->loose, $between));
        }
        $status = strpos($sql, 't.status=?') !== false ? end($values) : null;
        return new FixtureResult(array_filter($this->transfers, function ($row) use ($between, $status) {
            return $between($row) && ($status === null || $row['status'] === $status);
        }));
    }
}

function batch($id, $company, $name, $day)
{
    return ['id_pengajuan' => $id, 'company_id' => $company, 'company_nama' => $name, 'no_pengajuan' => 'PGJ-' . $id, 'decided_at' => "2026-11-$day 10:00:00"];
}
function transferDoc($batch, $transfer, $order, $detail, $number, $category, $status)
{
    return $batch + ['id' => $transfer, 'urutan' => $order, 'detail_id' => $detail, 'no_dokumen' => $number, 'kategori' => $category, 'status' => $status];
}

$stm = batch(1, '7', 'STM', '10');
$vuca = batch(2, '4', 'Vuca', '12');
$sustain = batch(3, '3', 'Sustain', '20');
$db = new FixtureDb();
$db->headers = [1 => $stm, 2 => $vuca, 3 => $sustain];
$db->transfers = [
    transferDoc($stm, 11, 1, 101, 'EXP-1', 'Expense', 'paid'),
    transferDoc($stm, 11, 1, 102, 'RQ-1', 'Transport', 'paid'),
    transferDoc($stm, 12, 2, 103, 'KS-1', 'Kasbon', 'approved'),
    transferDoc($vuca, 21, 1, 201, 'EXP-2', 'Expense', 'approved'),
];
$db->loose = [
    $stm + ['id' => 104, 'no_dokumen' => 'PHP-1', 'kategori' => 'Petty Cash Hutang', 'dibayarkan' => '10.00', 'admin' => '0', 'payment_approval_id' => null],
    $sustain + ['id' => 301, 'no_dokumen' => 'RPC-1', 'kategori' => 'refill_pettycash', 'dibayarkan' => '10.00', 'admin' => '0', 'payment_approval_id' => null],
];
$numbers = function (array $list) { return implode(',', array_column($list, 'no_dokumen')); };
$period = ['from' => '2026-11-01', 'to' => '2026-11-30', 'status' => '', 'category' => ''];

$one = Rp_transfer_record::documentList($db, ['1']);
check($numbers($one) === 'EXP-1,RQ-1,KS-1,PHP-1', 'One batch: transfers in order, then documents without transfer');
check(array_column($one, 'detail_id') === [101, 102, 103, 104], 'Detail ids point to approved detail rows, not transfer ids');
check($one[0]['no_pengajuan'] === 'PGJ-1' && $one[0]['company'] === 'STM' && $one[0]['id_pengajuan'] === 1, 'Batch identity is carried for the cover');

$all = Rp_transfer_record::documentList($db, [2, 3, 1], $period);
check($numbers($all) === 'EXP-1,RQ-1,KS-1,PHP-1,RPC-1,EXP-2', 'Multiple batches ordered STM, Sustain, Vuca regardless of selection order');
check($numbers(Rp_transfer_record::documentList($db, [2], $period)) === 'EXP-2', 'Only selected batches');
check($numbers(Rp_transfer_record::documentList($db, [1, 2, 3], ['category' => 'Expense'] + $period)) === 'EXP-1,EXP-2', 'Category filter keeps matching documents only, not the whole transfer');
check($numbers(Rp_transfer_record::documentList($db, [1, 2, 3], ['category' => 'Petty Cash'] + $period)) === 'RPC-1', 'Petty cash category matches the Excel export (refill only)');
check($numbers(Rp_transfer_record::documentList($db, [1], ['status' => 'paid'] + $period)) === 'EXP-1,RQ-1', 'Paid filter applies per transfer');
check($numbers(Rp_transfer_record::documentList($db, [1, 2], ['status' => 'unpaid'] + $period)) === 'KS-1,PHP-1,EXP-2', 'Unpaid filter applies per transfer and loose documents');
check(Rp_transfer_record::documentList($db, []) === [] && Rp_transfer_record::documentList($db, [99]) === [], 'Unknown or empty selection returns nothing');

echo "PASS Document package: $checks checks\n";
