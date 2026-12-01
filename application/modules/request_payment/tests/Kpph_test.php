<?php
// Pengembalian PPh (KPPH/yyyy/mm/nnnn) di Request Payment: company, print URL, grup kategori,
// copy_to_payment tidak boleh melewati approval PGJ, dan PPN/PPh tidak boleh dipakai pada pengembalian.
define('AUDIT_FIXTURE_ONLY', true);
define('DBACC', 'fixture_accounting');
require __DIR__ . '/Audit_test.php';
function has_permission($permission) { return true; }
function base_url($path = '') { return '/fixture/' . $path; }
if (!function_exists('site_url')) { function site_url($path = '') { return '/fixture/index.php/' . $path; } }
class BF_Model {
    public function __get($key) { $ci =& get_instance(); return $ci->$key ?? null; }
}
require dirname(__DIR__) . '/models/Request_payment_model.php';

const KPPH_DOC = 'KPPH/2026/12/0001';
$checks = 0;
function ok($condition, $message) { global $checks; check($condition, $message); $checks++; }

// ---- Model: fake query builder yang menerapkan filter tipe ----
class Kpph_res {
    private $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function result_array() { return $this->rows; }
    public function result() { return array_map(function ($r) { return (object) $r; }, $this->rows); }
    public function row() { return $this->rows ? (object) $this->rows[0] : null; }
    public function num_rows() { return count($this->rows); }
}
class Kpph_db {
    public $tables = array(); public $lastRows = null;
    private $table = ''; private $excludeTipe = array();
    public function select($f) { return $this; }
    public function from($t) { $this->table = explode(' ', $t)[0]; $this->excludeTipe = array(); return $this; }
    public function join() { return $this; }
    public function where($key, $value = null) {
        if (in_array($key, array('a.tipe !=', 'a.tipe <>'), true)) { $this->excludeTipe[] = $value; }
        return $this;
    }
    public function where_not_in($key, $values) {
        if ($key === 'a.tipe') { $this->excludeTipe = array_merge($this->excludeTipe, $values); }
        return $this;
    }
    public function get() {
        $rows = array_values(array_filter($this->tables[$this->table] ?? array(), function ($r) { return !in_array($r['tipe'] ?? '', $this->excludeTipe, true); }));
        $this->lastRows = $rows;
        return new Kpph_res($rows);
    }
    public function get_where($table, $where) {
        $hit = array_values(array_filter($this->tables[$table] ?? array(), function ($r) use ($where) {
            foreach ($where as $k => $v) { if (($r[$k] ?? null) !== $v) { return false; } }
            return true;
        }));
        return new Kpph_res($hit);
    }
    public function error() { return array('code' => 0, 'message' => ''); }
}
class Kpph_model extends Request_payment_model {
    public $db; public $consultant;
    public function __construct() { $this->db = new Kpph_db(); $this->consultant = new Kpph_db(); }
    public function get_company_names_lookup() { return array('3' => 'Sustain', '4' => 'Vuca', '7' => 'STM'); }
    public function resolve_consultant_company($r) { return array('company_id' => null, 'company_nama' => ''); }
}

$refund = array('no_dokumen' => KPPH_DOC, 'id_detail_penerimaan' => '805', 'id_company' => '7', 'nm_company' => 'STM');

// 1. Company mengikuti dokumen pengembalian, bukan departemen pembuat.
$m = new Kpph_model(); $m->db->tables['tr_pph_pengembalian'] = array($refund);
$row = (object) array('no_dokumen' => KPPH_DOC, 'kategori' => 'pengembalian_pph', 'request_by' => 'Admin', 'hris_company_id' => 'COM006', 'department_id' => 1);
ok($m->resolve_row_company($row) === array('company_id' => '7', 'company_nama' => 'STM'), 'Company KPPH harus dari tr_pph_pengembalian');
$m->db->tables['tr_pph_pengembalian'] = array(array_replace($refund, array('id_company' => '3', 'nm_company' => 'Sustain')));
ok($m->resolve_row_company($row)['company_id'] === '3', 'Company KPPH mengikuti baris pengembalian');

// 2. Print URL memakai id penerimaan, nomor dokumen ber-slash tidak masuk URL.
$m->db->tables['tr_pph_pengembalian'] = array($refund);
$url = $m->build_print_url((object) array('no_dokumen' => KPPH_DOC, 'kategori' => 'pengembalian_pph', 'id' => 1127));
ok($url === site_url('penerimaan_pph_23/berkas/surat/805'), 'Print URL KPPH: ' . $url);
ok(strpos($url, '2026/12') === false, 'Nomor KPPH tidak boleh masuk path URL');
$m->db->tables['tr_pph_pengembalian'] = array();
ok($m->build_print_url((object) array('no_dokumen' => KPPH_DOC, 'kategori' => 'pengembalian_pph', 'id' => 1)) === '', 'Tanpa baris pengembalian tidak ada link');

// 3. Grup kategori untuk filter dan kartu.
ok(Request_payment_model::kategori_group_map()['Pengembalian PPh'] === array('pengembalian_pph'), 'Grup filter Pengembalian PPh');

// 4. copy_to_payment (alur lama) tidak boleh menyalin KPPH ke payment tanpa approval PGJ.
$m = new Kpph_model();
$m->db->tables['request_payment'] = array(
    array('no_doc' => KPPH_DOC, 'tipe' => 'pengembalian_pph', 'status' => 1),
    array('no_doc' => 'RPC-1', 'tipe' => 'refill_pettycash', 'status' => 1),
);
try { $m->copy_to_payment($summary); } catch (Throwable $e) { /* pemrosesan baris lain di luar cakupan fixture ini */ }
$ids = array_column($m->db->lastRows ?? array(), 'no_doc');
ok(!in_array(KPPH_DOC, $ids, true), 'copy_to_payment menyalin KPPH tanpa approval PGJ: ' . json_encode($ids));
ok(in_array('RPC-1', $ids, true), 'copy_to_payment tidak boleh membuang tipe lain: ' . json_encode($ids));

// ---- Controller: submit_for_approval pada KPPH ----
class Kpph_submit_db extends FixtureDb {
    public $batches = array();
    public function __call($name, $args) {
        if ($name === 'insert_batch') { $this->batches[] = $args; }
        return parent::__call($name, $args);
    }
}
class Kpph_submit_model extends FixtureModel {
    public $taxCalls = array();
    public function __call($name, $args) {
        if ($name === 'calc_tax') { $this->taxCalls[] = $args; return array('nilai_ppn' => 0, 'nilai_pph' => 0, 'admin' => 0, 'dibayarkan' => $args[0]); }
        return parent::__call($name, $args);
    }
}
function submit_item($kategori, $doc, array $item) {
    global $scenario, $events;
    $scenario = array('source_document' => $doc, 'source_category' => $kategori); $events = array();
    $controller = new Request_payment();
    $controller->db = new Kpph_submit_db(); $controller->Request_payment_model = new Kpph_submit_model();
    $controller->input->values = array('items' => array(array('no_dokumen' => $doc) + $item));
    ob_start(); $controller->submit_for_approval(); $output = ob_get_clean();
    return array(json_decode($output, true), $controller);
}
function detail_row($controller) {
    foreach ($controller->db->batches as $batch) { if ($batch[0] === 'tr_rp_pengajuan_d') { return $batch[1][0]; } }
    return null;
}

list($out, $c) = submit_item('Kasbon', 'KS-TEST', array('ppn' => 1, 'pph23' => 1));
$d = detail_row($c);
ok($out['status'] === 1 && $d && $d['flag_ppn'] === 1 && $d['flag_pph23'] === 1, 'Kontrol: dokumen biasa tetap boleh memakai PPN/PPh23');

list($out, $c) = submit_item('pengembalian_pph', KPPH_DOC, array('ppn' => 1, 'pph23' => 1, 'pph21' => 1));
$d = detail_row($c);
ok($out['status'] === 1 && $d !== null, 'Submit KPPH tetap berhasil: ' . json_encode($out));
ok($d['flag_ppn'] === 0 && $d['flag_pph23'] === 0 && $d['flag_pph21'] === 0, 'KPPH tersimpan dengan flag pajak: ' . json_encode(array($d['flag_ppn'], $d['flag_pph23'], $d['flag_pph21'])));
$tax = $c->Request_payment_model->taxCalls[0] ?? null;
ok($tax !== null && $tax[1] === 0 && $tax[2] === 0 && $tax[3] === 0, 'Perhitungan pajak KPPH harus nol: ' . json_encode($tax));

echo "PASS Pengembalian PPh di Request Payment: $checks checks\n";
