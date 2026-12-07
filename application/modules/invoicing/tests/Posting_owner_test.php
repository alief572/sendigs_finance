<?php
// Consulting_posting::invoice: company baris jurnal yang tertimpa pilihan kop cetak tidak memblokir posting;
// buku tujuan, kartu piutang, dan company jurnal mengikuti pemilik snapshot. Murni, tanpa DB.
// Jalankan: php application/modules/invoicing/tests/Posting_owner_test.php
define('BASEPATH', __DIR__);
if (!function_exists('has_permission')) { function has_permission($p) { return true; } }
require dirname(__DIR__) . '/libraries/Consulting_posting.php';

class Res { function __construct(private array $row) {} function row_array() { return $this->row; } }
class FakeDb {
    public $database = 'acc_fixture', $inserted = array(), $updated = array();
    function insert($table, $data) { $this->inserted[$table][] = $data; return true; }
    function update($table, $data, $where) { $this->updated[$table] = $data; return true; }
    function query($sql) { return new Res(array('server_id' => 1)); }
}
class OwnerService extends Invoice_consulting_service {
    public $invoice, $journal, $target;
    public function __construct() { $this->db = new FakeDb; $this->ci = (object) array('auth' => new class { function user_id() { return 1; } }); }
    public function transactional($tables) {}
    public function checked($result) { return $result; }
    public function accounting($owner) { $this->target = (string) $owner; return new FakeDb; }
    public function rows($sql, $params = array()) { return $this->journal; }
    public function one($sql, $params = array()) {
        if (strpos($sql, 'FROM tr_invoicing') !== false) return $this->invoice;
        if (strpos($sql, 'FROM tr_jurnal') !== false) return $this->journal[0];
        if (strpos($sql, '@@server_id') !== false) return array('server_id' => 1);
        if (strpos($sql, 'information_schema') !== false) return array('ENGINE' => 'InnoDB');
        return array('subcab' => 'A', 'nomorJC' => 4);
    }
    public function mutate($action, $callback, $module = 'invoicing') {
        try { return array('status' => 1) + (array) $callback(); }
        catch (RuntimeException $e) { return array('status' => 0, 'msg' => $e->getMessage()); }
    }
}
function ok($c, $m) { if (!$c) throw new RuntimeException('GAGAL: ' . $m); }

$role = array_keys(Invoice_consulting::non_consulting_revenues())[0];
$accounts = array();
foreach (array('receivable' => '1102', 'vat_domestic' => '2104', $role => '4101') as $key => $code) $accounts[$key] = array('code' => $code, 'name' => 'Akun ' . $code);
function service($accounts, $role) {
    $s = new OwnerService;
    $s->invoice = array('id' => 'INV-1', 'no_invoice' => '310/STM/2026', 'non_kons' => '1', 'consulting_version' => 3, 'id_penawaran' => 'Q1',
        'tax_treatment' => 'PKP', 'total_nominal' => '1000.00', 'total_akhir_jurnal' => '1110.00', 'tanggal_invoice' => '2026-12-04',
        'id_customer' => 'C1', 'nm_customer' => 'Cust',
        'consulting_snapshot' => json_encode(array('invoice_kind' => 'non_consulting', 'owner' => array('id' => '7', 'nm_company' => 'STM'), 'accounts' => $accounts, 'sales_role' => $role)));
    $lines = Invoice_consulting::journal(Invoice_consulting::totals('1000.00', 'PKP'), $accounts, $role, '310/STM/2026', 'Q1');
    $s->journal = array();
    foreach ($lines as $i => $l) $s->journal[] = array('id' => $i + 1, 'no_transaksi' => 'INV-1', 'sts' => '0', 'coa' => $l['coa'], 'id_company' => '1', 'nm_company' => 'STM-Vuca',
        'tgl_jurnal' => '2026-12-04', 'keterangan' => $l['description'], 'debit' => Invoice_calculation::decimal($l['debit']), 'kredit' => Invoice_calculation::decimal($l['credit']));
    return $s;
}
function post($s) {
    $posting = new Consulting_posting((object) array('db' => null));
    (new ReflectionProperty('Consulting_posting', 'service'))->setValue($posting, $s);
    return $posting->invoice(1);
}

$s = service($accounts, $role);
$r = post($s);
ok($r['save'] === 1, 'posting dengan company cetak harus berhasil: ' . json_encode($r));
ok($s->target === '7' && $r['accounting_numbers'][0]['company'] === '7', 'buku tujuan mengikuti pemilik snapshot');
ok($s->db->updated['tr_jurnal'] === array('sts' => '1', 'id_company' => '7', 'nm_company' => 'STM'), 'company jurnal dikembalikan ke pemilik');
ok($s->db->inserted['tr_kartu_piutang'][0]['id_company'] === '7', 'kartu piutang memakai pemilik');

$s = service($accounts, $role);
$s->journal[0]['debit'] = '1.00';
$r = post($s);
ok($r['save'] === 0 && empty($s->db->inserted) && empty($s->db->updated), 'nominal berbeda dari snapshot tetap ditolak');
echo "PASS: 5 cek pemilik posting invoice\n";
