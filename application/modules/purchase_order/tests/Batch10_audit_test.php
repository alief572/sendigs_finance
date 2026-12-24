<?php
// Audit Trail Fase 8 batch 10 (purchase_order): SaveNew, SaveEditPO, SaveEdit. Controller dan recorder asli; DB transaksional,
// auth, dan Pr_model adalah fixture. P8_DUMP=1 mencetak data yang di-commit untuk dibandingkan dengan controller lama.
define('DBCNL', 'cnl');
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $s = $GLOBALS['scenario']; if (!empty($s['deny'])) return false; return !isset($s['only']) || $s['only'] === $permission; }
function show_error($message, $status = 500) { throw new P8Exit('show_error:' . $status); }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'committed' => $ci->db->committed);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {}
class P8Denied extends RuntimeException {}
class P8Exit extends RuntimeException {}
class P8Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function row() { $r = $this->result(); return $r ? $r[0] : null; }
    function row_array() { return $this->rows[0] ?? null; }
}
class P8Db
{
    public $calls = 0; public $pending = array(); public $committed = array(); public $log = array(); private $open = false;
    function __call($name, $args) { return $this; }
    private function rows($table = null)
    {
        global $scenario;
        $this->calls++;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing']) || ($table === 'tr_po_checked_pr' && empty($scenario['checked']))) return array();
        $row = ($scenario['row'] ?? array()) + array('no_po' => 'PO1', 'no_pr' => 'PR1', 'no_surat' => 'PRIVATE', 'tipe_pr' => 'pr depart', 'code_plan' => 'PL1', 'other_qty' => 2, 'qty_pr' => 10, 'revisi' => 1, 'code_lv4' => 'M1', 'nama' => 'PRIVATE');
        return array($row, $row);
    }
    function query($sql) { return new P8Result($this->rows()); }
    function get($table = null) { return new P8Result($this->rows()); }
    function get_where($table, $where = array()) { return new P8Result($this->rows($table)); }
    function trans_begin() { $this->log[] = 'begin'; if (($GLOBALS['scenario']['fail'] ?? '') === 'begin') return false; $this->open = true; return true; }
    function trans_start() { return $this->trans_begin(); }
    function error() { return array('message' => 'PRIVATE SQL'); }
    function trans_status() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { $this->log[] = 'commit'; if (($GLOBALS['scenario']['fail'] ?? '') === 'commit') return false; $this->committed = $this->pending; $this->open = false; return true; }
    function trans_rollback() { $this->log[] = 'rollback'; $this->pending = array(); $this->open = false; return true; }
    private function write($op)
    {
        $this->calls++;
        $fail = $GLOBALS['scenario']['fail'] ?? '';
        if ($fail === 'table:' . $op[1]) return false;
        if ($fail === 'throw') throw new RuntimeException('PRIVATE SQL');
        if ($fail === 'write') return false;
        if (!$this->open) { $this->committed[] = $op; return true; }
        $this->pending[] = $op; return true;
    }
    function insert($table, $data) { return $this->write(array('insert', $table, $data)); }
    function update($table, $data, $where = array()) { return $this->write(array('update', $table, $data, $where)); }
    function delete($table, $where = array()) { return $this->write(array('delete', $table, $where)); }
    function affected_rows() { return 2; }
}
class P8Auth { function restrict($p) { $GLOBALS['restricted'][] = $p; if (!has_permission($p)) throw new P8Denied('Denied'); } function user_id() { return 7; } }
class P8Session { function userdata($key) { return array('username' => 'tester'); } }
class P8Load
{
    function library($name, $config = null) {}
    function model($name, $alias = '') { $GLOBALS['ci']->$alias = new P8RfqGate; }
}
// Gerbang RFQ (diuji terpisah): di sini hanya lolos atau menolak sesuai skenario.
class P8RfqGate
{
    function po_check() { return $GLOBALS['scenario']['rfq_error'] ?? null; }
    function po_link() {}
}
class P8Output { public $status = null; function set_status_header($c) { $this->status = $c; } }
class P8Input
{
    function post($key = null) { if ($key === null) return $_POST; return isset($_POST[$key]) ? $_POST[$key] : null; }
}
class P8PrModel
{
    function generate_code($t) { if (!empty($GLOBALS['scenario']['query_error'])) throw new RuntimeException('PRIVATE SQL'); return 'P2600002'; }
    function BuatNomor($t) { return 'PO-002/MP/12/2026'; }
}
function item($extra = array())
{
    $keys = array('idpr', 'idmaterial', 'namamaterial', 'description', 'qty', 'width', 'ratelme', 'fabcost', 'alloyprice', 'totalweight', 'hargasatuan', 'lebar', 'length',
        'diskon', 'pajak', 'jumlahharga', 'nilai_ppn', 'persen_ppn', 'disc_persen', 'disc_num', 'totalharga', 'note', 'kode_barang');
    return $extra + array('qty' => '5') + array_fill_keys($keys, 'PRIVATE') + array('id' => '11', 'tipe_pr' => '', 'checked_point' => '1');
}
function form()
{
    $keys = array('supplier', 'id_suplier', 'loi', 'term', 'cif', 'note_ket', 'no_pr', 'matauang', 'hargatotal', 'diskontotal', 'kirim', 'taxtotal', 'subtotal', 'totalppn',
        'persenppn', 'persendisc', 'totaldisc', 'note', 'no_surat', 'keterangan_top_1', 'progress_1', 'nilai_top_1');
    return array_fill_keys($keys, 'PRIVATE') + array('no_po' => 'P2600001', 'tanggal' => '2026-12-16', 'expect_tanggal' => '2026-12-20', 'dept' => array('1', '2'),
        'so_number' => 'SO1,SO2', 'num_top' => '1', 'group_top_1' => '3',
        'dt' => array(1 => item(array('idpr' => '5')), 2 => item(array('idpr' => '6', 'id' => '12'))));
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PO_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_order.php';

function runP8($method, $options = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array();
    $ci = (new ReflectionClass('Purchase_order'))->newInstanceWithoutConstructor();
    $ci->db = new P8Db; $ci->auth = new P8Auth; $ci->session = new P8Session; $ci->load = new P8Load;
    $ci->output = new P8Output; $ci->input = new P8Input; $ci->Pr_model = new P8PrModel;
    $_POST = ($options['post'] ?? array()) + form(); $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    if (getenv('P8_DUMP')) return array(null, $out, $error, $ci);
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events));
    $event = $events[0]; check($event['context']['module'] === 'purchase_order' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event['context']), 'PRIVATE') === false && strpos($event['message'], 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

function norm($ops) { return json_decode(preg_replace('/"(created_on|po_date)":"[^"]*"/', '"$1":"T"', json_encode($ops)), true); }
$methods = array('SaveNew' => 'P2600002', 'SaveEditPO' => 'P2600001', 'SaveEdit' => 'P2600001');
$variants = array('material' => array(), 'depart' => array('dt' => array(1 => item(array('idpr' => '5', 'tipe_pr' => 'pr depart')))),
    'asset' => array('dt' => array(1 => item(array('idpr' => '5', 'tipe_pr' => 'pr asset')))), 'consultant' => array('dt' => array(1 => item(array('idpr' => '5', 'tipe_pr' => 'project consultant')))));
if (getenv('P8_DUMP')) {
    $dump = array();
    foreach ($methods as $m => $id) foreach ($variants as $v => $post) { $r = runP8($m, array('post' => $post)); $dump[$m . '/' . $v] = array(norm($r[3]->db->committed), $r[1], $r[2] ? $r[2]->getMessage() : ''); }
    echo json_encode($dump); exit;
}
$fail_msg = 'Gagal Save Item. Thanks ...';
foreach ($methods as $method => $id) {
    list($event, $out, $error, $ci) = runP8($method);
    check($error === null && $event['status'] === 1 && data($event)['outcome'] === 'success' && json_decode($out, true)['status'] === 1, $method . ' success ' . $out . ($error ? $error->getMessage() : ''));
    check($restricted === array('Purchase_Order.Add'), $method . ' permission');
    check(data($event)['id'] === $id && data($event)['row_count'] === 2, $method . ' metadata ' . json_encode(data($event)));
    check($ci->db->log === array('begin', 'commit') && count($event['committed']) === count($ci->db->committed) && count($ci->db->committed) >= 3, $method . ' one transaction, logged after commit');
    $expected = count($ci->db->committed);

    list($event, $out, $error, $ci) = runP8($method, array('deny' => true));
    check(data($event)['reason'] === 'permission_denied' && $error instanceof P8Denied && $ci->db->calls === 0 && $out === '', $method . ' denied');

    foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($event, $out, $error, $ci) = runP8($method, array('fail' => $fail));
        check($error === null && $event['status'] === 0 && data($event)['reason'] === $reason && json_decode($out, true)['status'] === 0 && $ci->db->committed === array(), $method . ' ' . $fail . ': ' . $out);
    }
    if ($method === 'SaveNew') {
        list($event, $out, $error, $ci) = runP8($method, array('rfq_error' => 'Isi alasan.'));
        check($error === null && $event['status'] === 0 && data($event)['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && $ci->db->committed === array(), 'SaveNew ditolak gerbang RFQ ' . $out);
    }
    list($event, $out, $error, $ci) = runP8($method, array('fail' => 'throw'));
    check($event['status'] === 0 && data($event)['reason'] === 'exception' && $error !== null && in_array('rollback', $ci->db->log, true) && $ci->db->committed === array(), $method . ' exception rolled back');

    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list($event, $out, $error, $ci) = runP8($method, array($fault => true));
        check($error === null && json_decode($out, true)['status'] === 1 && count($ci->db->committed) === $expected, $method . ' survives ' . $fault);
    }
    $bad = array('no dt' => array('dt' => array()), 'scalar dt' => array('dt' => 'x'), 'scalar item' => array('dt' => array('x')), 'no date' => array('tanggal' => ''));
    if ($method !== 'SaveEdit') $bad += array('quoted idpr' => array('dt' => array(item(array('idpr' => "1' OR '1'='1")))), 'quoted type' => array('dt' => array(item(array('tipe_pr' => "x'")))));
    if ($method !== 'SaveNew') $bad += array('no po' => array('no_po' => ''));
    foreach ($bad as $label => $post) {
        list($event, $out, $error, $ci) = runP8($method, array('post' => $post));
        check($error === null && data($event)['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && $ci->db->log === array() && $ci->db->committed === array(), $method . ' rejects ' . $label . ' ' . $out);
    }
    if ($method !== 'SaveNew') {
        list($event, $out, $error, $ci) = runP8($method, array('missing' => true));
        check($error === null && data($event)['reason'] === 'not_found' && json_decode($out, true)['status'] === 0 && $ci->db->committed === array(), $method . ' unknown PO');
    }
}
// Qty PO melebihi PR: pesan lama, tidak ada yang tersimpan.
foreach (array('SaveNew' => array('other_qty' => 99), 'SaveEditPO' => array('qty_pr' => 0)) as $method => $row) {
    list($event, $out, $error, $ci) = runP8($method, array('row' => $row, 'post' => array('dt' => array(1 => item(array('idpr' => '5', 'qty' => '5'))))));
    check(data($event)['reason'] === 'qty_exceeded' && data($event)['outcome'] === 'rejected' && strpos($out, 'melebihi') !== false && $ci->db->committed === array(), $method . ' qty exceeded ' . $out);
}
// Jalur yang dulu print_r + exit di tengah transaksi: sekarang rollback, JSON gagal, tanpa SQL.
foreach (array('SaveNew' => array('rutin_non_planning_header', 'tr_top_po'), 'SaveEditPO' => array('tr_top_po')) as $method => $tables) {
    foreach ($tables as $table) {
        list($event, $out, $error, $ci) = runP8($method, array('fail' => 'table:' . $table));
        check($error === null && data($event)['reason'] === 'write_failed' && json_decode($out, true) !== null && json_decode($out, true)['status'] === 0 && strpos($out, 'PRIVATE') === false && $ci->db->committed === array(), $method . ' ' . $table . ' failure ' . $out);
    }
}

echo 'PASS purchase_order batch 10: ' . $cases . " controller/recorder scenarios\n";
