<?php
define('BASEPATH', __DIR__);

require_once dirname(__DIR__, 2).'/record_request_payment/libraries/Rp_transfer_record.php';

function check($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $GLOBALS['checks']++;
}

function rejected(callable $call)
{
    try {
        $call();
    } catch (DomainException $e) {
        return true;
    }
    return false;
}

$checks = 0;
$transport = (object) ['kategori' => 'Transport'];
$expense = (object) ['kategori' => 'Expense'];
$refill = (object) ['kategori' => 'Refill Petty Cash'];
$debt = (object) ['kategori' => 'Petty Cash Hutang'];
$group = ['docs' => ['RQ-1','EXP-1'], 'bank' => 'BCA', 'no_rek' => '001.234-5', 'nama' => 'Vendor', 'admin' => '3500.50', 'bearer' => 'company'];
check(Rp_transfer::plan([$group], ['RQ-1' => $transport, 'EXP-1' => $expense, 'PHP-1' => $debt])[0] === [
    'bank' => 'BCA', 'no_rek' => '001.234-5', 'nama' => 'Vendor', 'docs' => ['RQ-1','EXP-1'], 'bearer' => 'company', 'admin' => '3500.50',
], 'Groups across categories, preserves account formatting and excludes legacy debt');
check(rejected(fn() => Rp_transfer::plan([$group, $group], ['RQ-1' => $transport, 'EXP-1' => $expense])), 'Duplicate grouping rejected');
check(rejected(fn() => Rp_transfer::plan([], ['RQ-1' => $transport])), 'Missing membership rejected');
check(rejected(fn() => Rp_transfer::plan([$group], ['RQ-1' => $refill, 'EXP-1' => $expense])), 'Refill cannot join other docs');
$refillGroup = ['docs' => ['RPC-1','RPC-2'], 'bank' => 'BCA', 'no_rek' => '001', 'nama' => 'Finance', 'admin' => '0', 'bearer' => 'company'];
check(Rp_transfer::plan([$refillGroup], ['RPC-1' => $refill, 'RPC-2' => (object) ['kategori' => 'refill_pettycash']])[0]['docs'] === ['RPC-1','RPC-2'], 'Refill can join another Refill');
check(rejected(fn() => Rp_transfer::plan([array_replace($refillGroup, ['docs' => ['RPC-1','PHP-1']])], ['RPC-1' => $refill, 'PHP-1' => $debt])), 'Refill cannot join Hutang Petty Cash');
check(Rp_transfer::isRefillTransfer(['Refill Pettycash', 'refill_pettycash']) === true && Rp_transfer::isRefillTransfer(['Transport', 'Expense']) === false, 'isRefillTransfer classifies pure groups');
check(rejected(fn() => Rp_transfer::isRefillTransfer(['Refill Pettycash', 'Transport'])), 'isRefillTransfer rejects mixed groups');
check(rejected(fn() => Rp_transfer::account(['bank' => 'BCA', 'no_rek' => 'abc', 'nama' => 'Vendor'])), 'Non-number account rejected');
check(rejected(fn() => Rp_transfer::uploadFiles(['name' => 'file.pdf'])), 'Malformed upload rejected');
check(Rp_transfer::taxes('27010000.01', true, false, true) === [
    'nilai_ppn' => '2971101.00', 'nilai_pph' => '540201.00', 'admin' => 0, 'dibayarkan' => '29440900.01',
], 'PPN and PPh23 use the unrounded source DPP and ceil per document');
check(Rp_transfer::taxes('5214499.00', false, true, false)['nilai_pph'] === '130363.00', 'PPh 21 calculation matches fixture');
check(rejected(fn() => Rp_transfer::totals(2000, 2001, 'recipient')), 'Partial reject cannot leave negative payment');

$first = [
    'dpp' => '894000.00', 'nilai_ppn' => '0.00', 'nilai_pph' => '0.00', 'flag_pph23' => 0, 'flag_pph21' => 0,
    'dibayarkan' => '894000.00', 'no_dokumen' => 'RQ-1', 'kategori' => 'Transport', 'request_by' => 'Staff', 'keperluan' => 'Asli', 'keterangan_finance' => '=12345',
];
$second = array_replace($first, ['no_dokumen' => 'EXP-1', 'kategori' => 'Expense', 'dpp' => '185000.00', 'dibayarkan' => '185000.00']);
$transfer = array_replace($group, [
    'company_id' => '7', 'company_nama' => 'STM', 'no_pengajuan' => 'PGJ-0001', 'urutan' => 1,
    'docs' => [$first, $second], 'admin' => '6500.00', 'bearer' => 'recipient',
]);
$actual = Rp_transfer_payment::actual($transfer, []);
check($actual['bank'] === 107900000 && $actual['transfer'] === 107250000 && $actual['adjustment'] === 0 && !$actual['difference'], 'Recipient covers admin once');
$actual = Rp_transfer_payment::actual($transfer, ['actual_bearer' => 'free']);
check($actual['charge'] === 0 && $actual['transfer'] === 107900000 && $actual['difference'], 'Fee waiver matches mockup');
$actual = Rp_transfer_payment::actual($transfer, ['actual_bearer' => 'company', 'bank_charge' => '3000.00']);
check($actual['bank'] === 108200000 && $actual['adjustment'] === 300000, 'Company fee debited once');
$actual = Rp_transfer_payment::actual($transfer, ['bank_charge' => '2500.00', 'payment_bank' => '1072500.00']);
check($actual['adjustment'] === -400000 && $actual['difference'], 'Recipient fee difference becomes admin credit');
check(rejected(fn() => Rp_transfer_payment::actual($transfer, ['payment_bank' => '0.00'])), 'Zero Payment Bank rejected');
check(rejected(fn() => Rp_transfer_payment::actual($transfer, ['bank_charge' => '-1.00'])), 'Negative bank charge rejected');
check(rejected(fn() => Rp_transfer_payment::actual($transfer, ['actual_bearer' => 'free', 'bank_charge' => '2500.00'])), 'Free admin cannot carry a bank charge');
// RP-R-36: Payment Bank = transfer; ditanggung penerima 2.000.000 admin 2.500 -> TRF 1.997.500 + BIAYA 2.500, tanpa admin.
$single = array_replace($transfer, ['docs' => [array_replace($first, ['dpp' => '2000000.00', 'dibayarkan' => '2000000.00'])], 'admin' => '2500.00']);
$actual = Rp_transfer_payment::actual($single, []);
check($actual['transfer'] === 199750000 && $actual['charge'] === 250000 && $actual['bank'] === 200000000 && $actual['adjustment'] === 0, 'Recipient bearer: transfer reduced by admin');
$actual = Rp_transfer_payment::actual($single, ['actual_bearer' => 'company']);
check($actual['transfer'] === 200000000 && $actual['bank'] === 200250000 && $actual['adjustment'] === 250000, 'Company bearer: full transfer, admin debited');
$actual = Rp_transfer_payment::actual($single, ['actual_bearer' => 'free']);
check($actual['transfer'] === 200000000 && $actual['charge'] === 0 && $actual['adjustment'] === 0, 'Free admin (RP-R-38): full transfer without admin');
$actual = Rp_transfer_payment::actual($single, ['bank_charge' => '0.00', 'payment_bank' => '1997500.00', 'keterangan_pembayaran' => 'Bank tidak memotong']);
check($actual['adjustment'] === -250000 && $actual['difference'], 'Reduced transfer without bank charge credits admin');
$actual = Rp_transfer_payment::actual($transfer, ['bank_charge' => '2500.00', 'payment_bank' => '1072500.00']);
check(rejected(fn() => Rp_transfer_record::filters(['from' => '2026-02-30'])), 'Malformed calendar date rejected');
$compare = Rp_transfer_record::comparison($transfer + ['bank_charge' => '0.00', 'payment_bank' => '1079000.00', 'actual_bearer' => 'free']);
check(count($compare['differences']) === 3 && $compare['actualBank'] === $actual['net'], 'History separates wire amount, fee amount and total bank');

class JournalResult
{
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function result_array() { return $this->rows; }
    public function row() { return $this->rows ? (object) $this->rows[0] : null; }
}
class JournalFixtureDb
{
    private $table;
    public function select($fields) { return $this; }
    public function where($field, $value)
    {
        if ($field === 'a.deleted') {
            check($value === '0', "ms_bank.deleted is ENUM('0','1'): integer 0 matches no row");
        }
        return $this;
    }
    public function from($table) { $this->table = $table; return $this; }
    public function join($table, $on, $kind) { return $this; }
    public function order_by($field) { return $this; }
    public function where_in($field, $values) { return $this; }
    public function get($table = null)
    {
        if (($table ?? $this->table) === 'ms_bank a') {
            return new JournalResult([['id' => '5', 'nama' => 'PT. SENTRAL TEHNOLOGI MANAGEMEN', 'rekening' => '001', 'coa_bank' => '1101-02-09', 'nama_bank' => 'BCA']]);
        }
        return new JournalResult(array_map(static function ($coa) { return ['no_perkiraan' => $coa, 'nama' => 'COA ' . $coa]; },
            ['1101-02-09', '7201-01-04', '6202-01-05']));
    }
}
$finance = (object) [
    'db' => new JournalFixtureDb(),
    'load' => new class {
        public function database($target, $connect)
        {
            check($target === 'accounting_stm' && $connect, 'Company-specific ledger COA resolved');
            return new JournalFixtureDb();
        }
    },
    'Pembayaran_material_model' => new class {
        public function set_jurnal(&$summary, $post)
        {
            check($post['id_payment'] === 'RPA-1,RPA-2' && $post['item_ppn'] === ['RPA-1' => '0', 'RPA-2' => '0'], 'Legacy source composer supplies principal only');
            $base = ['id_divisi' => '1', 'nm_divisi' => 'Finance', 'coa' => '6202-01-05', 'keterangan' => 'Biaya', 'kredit' => 0];
            return [$base + ['reference' => 'RPA-1', 'debit' => 894000], $base + ['reference' => 'RPA-2', 'debit' => 185000]];
        }
    },
];
$transfer['docs'][0] += ['payment_status' => '1', 'payment_approval_id' => 'RPA-1', 'voucher' => null];
$transfer['docs'][1] += ['payment_status' => '1', 'payment_approval_id' => 'RPA-2', 'voucher' => null];
$journal = Rp_transfer_payment::journal($finance, $transfer, ['tgl_bayar' => '2026-11-24', 'bank' => '5', 'bank_charge' => '2500.00']);
$byCoa = array_column($journal['rows'], null, 'coa');
$bankRows = array_values(array_filter($journal['rows'], static function ($row) { return $row['coa'] === '1101-02-09'; }));
check(count($journal['rows']) === 5 && count($bankRows) === 2, 'Combined transfer credits bank twice (TRF + BIAYA TRANSFER)');
check($bankRows[0]['kredit'] === '1072500.00' && strpos($bankRows[0]['keterangan'], 'TRF ke') !== false, 'TRF row = Payment Bank');
check($bankRows[1]['kredit'] === '2500.00' && strpos($bankRows[1]['keterangan'], 'BIAYA TRANSFER') !== false, 'BIAYA TRANSFER row = Bank Charge');
check($byCoa['7201-01-04']['kredit'] === '4000.00', 'Negative admin variance appears on the credit side');
$free = Rp_transfer_payment::journal($finance, $transfer, ['tgl_bayar' => '2026-11-24', 'bank' => '5', 'actual_bearer' => 'free']);
check(count($free['rows']) === 3 && !in_array('7201-01-04', array_column($free['rows'], 'coa'), true), 'Free admin journal has no admin or fee row');
check($journal['rows'][0]['keterangan'] === 'Biaya - RQ-1' && $journal['rows'][1]['keterangan'] === 'Biaya - EXP-1', 'Journal description uses real document numbers');
Payment_journal_validator::validate(array_map(static function ($row) { return $row + ['no_transaksi' => 'BK--1126-0001']; }, $journal['rows']));
// Dua Refill digabung: satu jurnal 'Refill Pettycash' company STM, tetap seimbang; campuran dengan kategori lain ditolak.
$refillTransfer = $transfer;
foreach ($refillTransfer['docs'] as &$refillDoc) {
    $refillDoc['kategori'] = 'refill_pettycash';
}
unset($refillDoc);
$refillJournal = Rp_transfer_payment::journal($finance, $refillTransfer, ['tgl_bayar' => '2026-11-24', 'bank' => '5', 'bank_charge' => '2500.00']);
check($refillJournal['refill'] === true && count(array_unique(array_column($refillJournal['rows'], 'jenis_transaksi'))) === 1
    && $refillJournal['rows'][0]['jenis_transaksi'] === 'Refill Pettycash' && $refillJournal['rows'][0]['nm_company'] === 'STM', 'Merged Refill journal is one Refill Pettycash journal for STM');
check($refillJournal['rows'][0]['keterangan'] === 'Biaya - RQ-1' && $refillJournal['rows'][1]['keterangan'] === 'Biaya - EXP-1', 'Merged Refill journal keeps one line per document number');
check(array_sum(array_column($refillJournal['rows'], 'debit')) === array_sum(array_column($refillJournal['rows'], 'kredit')), 'Merged Refill journal balances');
$mixedTransfer = $transfer;
$mixedTransfer['docs'][0]['kategori'] = 'refill_pettycash';
check(rejected(fn() => Rp_transfer_payment::journal($finance, $mixedTransfer, ['tgl_bayar' => '2026-11-24', 'bank' => '5'])), 'Mixed Refill and other category cannot be journaled');
$transfer['docs'][0]['payment_status'] = '2';
check(rejected(fn() => Rp_transfer_payment::journal($finance, $transfer, ['tgl_bayar' => '2026-11-24', 'bank' => '5'])), 'Paid document blocks retry');

require_once dirname(__DIR__, 3).'/libraries/PHPExcel.php';
$book = new PHPExcel();
$sheet = $book->getActiveSheet();
Rp_transfer_record::exportPlan($sheet, [$transfer], 'Pengajuan Pembayaran', 'STM');
check($sheet->getCell('M3')->getValue() === 'JUMLAH DIBAYARKAN BANK', 'Plan Cash Flow header');
check((float) $sheet->getCell('M4')->getValue() === 1079000.0 && isset($sheet->getMergeCells()['M4:M5']), 'Merged cash figure counted once');
check($sheet->getCell('F4')->getDataType() === PHPExcel_Cell_DataType::TYPE_STRING, 'User text cannot become a spreadsheet formula');
check($sheet->getCell('R4')->getValue() === 'Penerima (Rp 6.500 dipotong dari transfer)', 'Admin bearer shows amount like mockup');
check($sheet->getCell('S4')->getValue() === 'Pengajuan Transport + Expense. Digabung jadi 1 payment: 2 dokumen (RQ-1, EXP-1), 1x transfer ke Vendor', 'Merged transfer note matches mockup');
$notes = array_filter(range(1, $sheet->getHighestRow()), static function ($r) use ($sheet) { return strpos((string) $sheet->getCell('A' . $r)->getValue(), 'Catatan: semua angka positif') === 0; });
check(count($notes) === 1, 'Excel note row present once');
$refillSheet = (new PHPExcel())->getActiveSheet();
$refillTransfer = array_replace($transfer, ['admin' => '0.00', 'docs' => [array_replace($first, ['kategori' => 'refill_pettycash'])]]);
Rp_transfer_record::exportPlan($refillSheet, [$refillTransfer], 'Pengajuan Pembayaran', 'STM');
check($refillSheet->getCell('C4')->getValue() === 'Refill Pettycash' && strpos($refillSheet->getCell('S4')->getValue(), 'Pengajuan Refill Pettycash.') === 0, 'Refill category label matches mockup');
$last = $sheet->getHighestRow();
check($sheet->getCell('I' . ($last - 3))->getDataType() === PHPExcel_Cell_DataType::TYPE_FORMULA, 'Saldo formula exists');
$file = tempnam(sys_get_temp_dir(), 'rp-test-');
try {
    PHPExcel_IOFactory::createWriter($book, 'Excel2007')->save($file);
    $xlsx = new ZipArchive();
    check($xlsx->open($file) === true && strpos($xlsx->getFromName('xl/worksheets/sheet1.xml'), 'M4:M5') !== false, 'Actual XLSX contains merged cells');
    $xlsx->close();
} finally {
    unlink($file);
}

$originalFlag = getenv('RP_TRANSFER_ENABLED');
putenv('RP_TRANSFER_ENABLED');
check(!function_exists('config_item') && !Rp_transfer::enabled(), 'Transfer mode off without env or CodeIgniter config');
putenv('RP_TRANSFER_ENABLED=1');
check(Rp_transfer::enabled(), 'Env flag enables transfer mode');
putenv('RP_TRANSFER_ENABLED');
$rpConfig = null;
if (!function_exists('config_item')) { // conditional so it is not hoisted before the no-config check above
    function config_item($item) { return $item === 'rp_transfer_enabled' ? $GLOBALS['rpConfig'] : null; }
}
foreach ([[null, false], [false, false], ['0', false], ['yes', false], [true, true], [1, true], ['1', true]] as [$value, $expected]) {
    $rpConfig = $value;
    check(Rp_transfer::enabled() === $expected, 'Server config rp_transfer_enabled=' . var_export($value, true));
}
$originalFlag === false ? putenv('RP_TRANSFER_ENABLED') : putenv('RP_TRANSFER_ENABLED=' . $originalFlag);

// RP-R-37/39: voucher BBK dan Preview Jurnal membaca jurnal tersimpan.
// Sejak Desember 2026 nomor BBK tersimpan (tr_bbk_voucher); pembayaran yang diproses sebelumnya memakai nomor hitung lama.
$voucherDb = new class {
    public $calls = [];
    public $stored = ['BK--1226-0002' => '2026-STM/BBK/XII/01'];
    public $processed = ['BK--1126-0007' => '2026-11-24 10:00:00', 'BK--1226-0002' => '2026-12-02 09:00:00', 'BK--1226-0009' => '2026-12-03 09:00:00'];
    public function query($sql, $values)
    {
        $this->calls[] = [$sql, $values];
        if (strpos($sql, 'tr_bbk_voucher') !== false) {
            $rows = [];
            foreach ($values[0] as $id) { if (isset($this->stored[$id])) { $rows[] = ['id_payment' => $id, 'no_bbk' => $this->stored[$id]]; } }
            return new JournalResult($rows);
        }
        if (strpos($sql, 'tr_payment_paid') !== false && strpos($sql, 'tr_rp_transfer') === false) {
            return new JournalResult(isset($this->processed[$values[0]]) ? [['created_on' => $this->processed[$values[0]]]] : []);
        }
        $rows = strpos($sql, 'tr_jurnal') !== false
            ? [['nm_company' => 'STM', 'coa' => '1101-02-09', 'nm_coa' => 'Bank', 'keterangan' => 'TRF', 'debit' => '0.00', 'kredit' => '10.00']]
            : [['id_payment' => 'BK--1126-0003'], ['id_payment' => 'BK--1126-0007'], ['id_payment' => 'BK--1126-0011']];
        return new JournalResult($rows);
    }
};
$paidGroup = ['id_payment' => 'BK--1126-0007', 'tgl_bayar' => '2026-11-24', 'company_id' => '7', 'company_nama' => 'Stm'];
check(Rp_transfer_record::voucherNo($voucherDb, $paidGroup) === '2026-STM/BBK/XI/02', 'Voucher number counts per company per month');
$legacyCall = array_values(array_filter($voucherDb->calls, fn($call) => strpos($call[0], 'tr_rp_transfer') !== false));
check($legacyCall[0][1] === ['7', '2026-11-01', '2026-11-01', Bbk_voucher::START], 'Voucher sequence scoped by company and payment month');
check(rejected(fn() => Rp_transfer_record::voucherNo($voucherDb, ['id_payment' => 'BK--1126-0099'] + $paidGroup)), 'Unknown payment has no voucher number');
$voucherDb->calls = [];
check(Rp_transfer_record::voucherNo($voucherDb, ['id_payment' => 'BK--1226-0002', 'tgl_bayar' => '2026-11-30'] + $paidGroup) === '2026-STM/BBK/XII/01', 'Stored BBK number wins over the legacy recount');
check(!array_filter($voucherDb->calls, fn($call) => strpos($call[0], 'tr_rp_transfer') !== false), 'Stored number skips the legacy recount');
check(rejected(fn() => Rp_transfer_record::voucherNo($voucherDb, ['id_payment' => 'BK--1226-0009', 'tgl_bayar' => '2026-12-03'] + $paidGroup)), 'Payment processed since December without stored number is rejected');
check(Rp_transfer_record::journalRows($voucherDb, 'BK--1126-0007')[0]['keterangan'] === 'TRF' && end($voucherDb->calls)[1] === ['BK--1126-0007'], 'Preview journal reads stored rows by payment number');

// Modal Export Excel Beberapa PGJ: transfer ikut x dari y, status per transfer, dibayarkan per PGJ.
$batchRow = static function ($transfer, $batch, $status, $amount) use ($first) {
    return array_replace($first, ['id' => $transfer, 'id_pengajuan' => $batch, 'no_pengajuan' => 'PGJ-' . $batch, 'company_id' => '7', 'company_nama' => 'STM', 'bank' => 'BCA', 'no_rek' => '001', 'nama' => 'Vendor', 'urutan' => $transfer,
        'decided_at' => '2026-11-20 10:00:00', 'status' => $status, 'admin' => '0.00', 'bearer' => 'recipient', 'dibayarkan' => $amount]);
};
$exportDb = new class([$batchRow(1, 9, 'paid', '100.00'), $batchRow(2, 9, 'approved', '50.00'), $batchRow(3, 9, 'approved', '25.00')]) {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function table_exists($table) { return true; }
    public function query($sql, $values) { return new JournalResult(strpos($sql, 'id_transfer IS NULL') !== false ? [] : $this->rows); }
};
$unpaid = Rp_transfer_record::groups($exportDb, null, ['from' => '2026-11-01', 'to' => '2026-11-30']);
unset($unpaid[1]);
$batches = Rp_transfer_record::exportBatches($exportDb, ['from' => '2026-11-01', 'to' => '2026-11-30'], $unpaid);
check(count($batches) === 1 && $batches[0]['count'] === 2 && $batches[0]['all'] === 3 && $batches[0]['paid'] === 1, 'Export list counts filtered transfers of all live transfers');
check($batches[0]['net'] === 7500, 'Export list sums DIBAYARKAN of included transfers only');

// Export gabungan: dokumen tanpa transfer (alur lama) ikut sebagai 1 baris per dokumen.
$oldDoc = static function ($id, $company, $name, $no, $kategori, $dibayarkan, $admin) use ($first) {
    return array_replace($first, ['id' => $id, 'id_pengajuan' => $id, 'company_id' => $company, 'company_nama' => $name,
        'no_pengajuan' => 'PGJ-' . $id, 'decided_at' => '2026-11-20 10:00:00', 'no_dokumen' => $no, 'kategori' => $kategori,
        'keterangan_finance' => null, 'dibayarkan' => $dibayarkan, 'admin' => $admin, 'payment_approval_id' => null]);
};
$mixedDb = new class([
    'old' => [$oldDoc(20, null, null, 'RFL-1', 'refill_pettycash', '300.00', '0'), $oldDoc(21, '7', 'STM', 'KS-1', 'Kasbon', '93500.00', '6500')],
    'paid' => [['id' => 'PA-1', 'no_doc' => 'KS-1', 'id_payment' => 'BK-1', 'tgl_bayar' => '2026-11-21']],
    'transfer' => [$batchRow(1, 9, 'approved', '50.00')],
]) {
    private $data;
    public function __construct($data) { $this->data = $data; }
    public function table_exists($table) { return true; }
    public function query($sql, $values)
    {
        $key = strpos($sql, 'FROM payment_approve') !== false ? 'paid' : (strpos($sql, 'id_transfer IS NULL') !== false ? 'old' : 'transfer');
        return new JournalResult($this->data[$key]);
    }
};
$period = ['from' => '2026-11-01', 'to' => '2026-11-30'];
$old = Rp_transfer_record::documentGroups($mixedDb, $period);
check(count($old) === 2 && $old[0]['status'] === 'approved' && $old[1]['status'] === 'paid' && $old[1]['id_payment'] === 'BK-1', 'Old documents take payment status from payment_approve');
check(Rp_transfer_payment::planned($old[1]) === ['net' => 10000000, 'transfer' => 9350000, 'bank' => 10000000], 'Old document admin is borne by recipient and not deducted twice');
check(array_column(Rp_transfer_record::documentGroups($mixedDb, $period + ['status' => 'paid']), 'no_dokumen') === ['KS-1'], 'Paid filter keeps paid old documents only');
check(array_column(Rp_transfer_record::documentGroups($mixedDb, $period + ['status' => 'unpaid']), 'no_dokumen') === ['RFL-1'], 'Unpaid filter keeps unpaid old documents only');
check(array_column(Rp_transfer_record::documentGroups($mixedDb, $period + ['category' => 'Petty Cash']), 'no_dokumen') === ['RFL-1'], 'Category filter applies to old documents');
$combined = Rp_transfer_record::exportGroups($mixedDb, $period);
check(array_column($combined, 'no_pengajuan') === ['PGJ-21', 'PGJ-9', 'PGJ-20'], 'Combined export keeps batches without company last');
$modal = Rp_transfer_record::exportBatches($mixedDb, $period, $combined);
check(count($modal) === 3 && array_sum(array_column($modal, 'paid')) === 1 && array_sum(array_column($modal, 'all')) === 3, 'Modal lists old and transfer batches');
$oldSheet = (new PHPExcel())->getActiveSheet();
Rp_transfer_record::exportPlan($oldSheet, $combined, 'Pengajuan Pembayaran', 'Gabungan');
$cells = $oldSheet->toArray(null, false, false, true);
$find = static function ($column, $value) use ($cells) {
    foreach ($cells as $cell) {
        if ($cell[$column] === $value) { return $cell; }
    }
    return null;
};
$paidRow = $find('B', 'KS-1');
check($paidRow && (float) $paidRow['L'] === 100000.0 && (float) $paidRow['M'] === 100000.0 && (string) $paidRow['Q'] === '', 'Old document row has gross paid amount and no transfer number');
check($paidRow && $paidRow['S'] === 'Tanpa transfer. Sudah dibayar: BK-1 tgl 2026-11-21.', 'Old document row states payment status');
$blank = $find('B', 'RFL-1');
check($blank && substr($blank['D'], -3) !== ' - ' && $find('F', 'TOTAL TANPA COMPANY') !== null, 'Batch without company has its own total');
$other = $find('F', 'Lainnya / Tanpa Company');
check($other && (float) $other['G'] === 300.0, 'Company summary includes batches without company');

echo "PASS Request Payment transfer: {$checks} checks\n";
