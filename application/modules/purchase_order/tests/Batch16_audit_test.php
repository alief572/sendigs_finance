<?php
// Audit Trail Fase 8 batch 16: 10 penulis purchase_order/controllers/Purchase_request.php.
// SaveNew dan tiga saveEditInventory* selalu fatal (generate_code() tanpa argumen wajib; generate_id() tidak ada) dan tetap demikian.
// Controller dan recorder asli; DB transaksional, auth, dan model adalah fixture.
// DUMP=1 mencetak operasi tulis tiap skenario sukses (untuk membandingkan dengan controller lain lewat PR_CONTROLLER).
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0;
set_error_handler(function ($s, $m, $f, $l) { if (getenv('DUMP')) return true; throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { return empty($GLOBALS['scenario']['deny']); }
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
class P8Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function row() { $r = $this->result(); return $r ? $r[0] : null; }
}
class P8Db
{
    public $reads = 0; public $pending = array(); public $committed = array(); public $log = array(); private $open = false; private $broken = false; private $where = array();
    private function rows()
    {
        global $scenario;
        $this->reads++;
        if (!empty($scenario['missing'])) return array();
        return array(array('kurs' => $scenario['rate'] ?? 15000, 'nominal' => $scenario['rate'] ?? 15000, 'id' => 'X'));
    }
    function query($sql) { return new P8Result($this->rows()); }
    function get_where($table, $where = array()) { return new P8Result($this->rows()); }
    function where($key, $value = null) { $this->where = array($key, $value); return $this; }
    function trans_begin() { $this->log[] = 'begin'; if (($GLOBALS['scenario']['fail'] ?? '') === 'begin') return false; $this->open = true; return true; }
    function trans_status() { return !$this->broken && ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { $this->log[] = 'commit'; if (($GLOBALS['scenario']['fail'] ?? '') === 'commit') return false; $this->committed = $this->pending; $this->open = false; return true; }
    function trans_rollback() { $this->log[] = 'rollback'; $this->pending = array(); $this->open = false; return true; }
    private function write($op)
    {
        global $scenario;
        if (($scenario['fail'] ?? '') === 'throw') throw new RuntimeException('PRIVATE SQL');
        if (($scenario['fail'] ?? '') === 'write') { $this->broken = true; return false; }
        if ($this->where) { $op[] = $this->where; $this->where = array(); }
        if ($this->open) $this->pending[] = $op; else $this->committed[] = $op;
        return true;
    }
    function insert($table, $data) { return $this->write(array('insert', $table, $data)); }
    function update($table, $data) { return $this->write(array('update', $table, $data)); }
    function delete($table, $where = array()) { return $this->write(array('delete', $table, $where)); }
}
class P8Auth { public $restricted = array(); function restrict($p) { $this->restricted[] = $p; if (!has_permission($p)) throw new P8Denied('Denied'); } function user_id() { return 7; } }
class P8Session { function userdata($key) { return array('username' => 'tester'); } }
class P8Load { function library($name, $config = null) {} }
class P8Output { public $status = null; function set_status_header($c) { $this->status = $c; } }
class P8Input { function post($key = null) { if ($key === null) return $_POST; return $_POST[$key] ?? null; } }
class P8PrModel { function generate_code($tgl) { return 'PR1'; } function BuatNomor($tgl) { return 'S1'; } }

require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PR_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_request.php';

$penawaran = array();
foreach (array('no_surat', 'id_customer', 'pic_customer', 'mata_uang', 'email_customer', 'valid_until', 'pengiriman', 'terms_payment', 'exclude_vat', 'note', 'id_sales', 'nama_sales',
    'id_category3', 'bentuk_material', 'id_bentuk', 'thickness', 'density', 'lotno', 'width', 'forecast', 'inven1', 'bottom', 'dasar_harga', 'komisi', 'profit', 'keterangan') as $k) $penawaran[$k] = 'PRIVATE';
$penawaran += array('no_penawaran' => 'N1', 'id_child_penawaran' => 'CH1', 'harga_penawaran' => '30000', 'kurs_terpakai' => 'spot');

// method => [izin, post, operasi, tabel]
$writes = array(
    'delDetail' => array('PR.Delete', array('id' => 'D1'), 'update', 'ms_dimensi'),
    'Approved' => array('PR.Delete', array('id' => 'PR1'), 'update', 'tr_purchase_request'),
    'saveNewPenawaran' => array('PR.Add', $penawaran, 'insert', 'child_penawaran'),
    'SaveEditHeader' => array('PR.Add', $penawaran, 'update', 'tr_penawaran'),
    'saveEditPenawaran' => array('PR.Add', $penawaran, 'update', 'child_penawaran'),
    'deletePenawaran' => array('PR.Delete', array('id' => 'CH1'), 'delete', 'child_penawaran'),
);

function runP8($method, $post, $options = array())
{
    global $ci, $scenario, $events, $cases;
    $scenario = $options; $events = array(); $cases++;
    $ci = (new ReflectionClass('Purchase_request'))->newInstanceWithoutConstructor();
    $ci->db = new P8Db; $ci->auth = new P8Auth; $ci->session = new P8Session; $ci->load = new P8Load;
    $ci->output = new P8Output; $ci->input = new P8Input; $ci->Pr_model = new P8PrModel; $ci->module_audit_recorder = new Module_audit_recorder;
    $_POST = $post;
    ob_start(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    if (getenv('DUMP')) return array(null, $out, $error, $ci);
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events) . ($error ? ' ' . $error->getMessage() : ''));
    $event = $events[0];
    check($event['context']['module'] === 'purchase_order/purchase_request' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event['context']), 'PRIVATE') === false && strpos($event['message'], 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

if (getenv('DUMP')) {
    $dump = array();
    foreach ($writes as $method => $w) {
        list(, $out, , $ci) = runP8($method, $w[1]);
        $dump[$method] = array(json_decode(preg_replace('/\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/', 'NOW', json_encode($ci->db->committed)), true), json_decode($out, true));
    }
    echo json_encode($dump);
    exit;
}

foreach ($writes as $method => $w) {
    list($permission, $post, $op, $table) = $w;
    list($event, $out, $error, $ci) = runP8($method, $post);
    check($error === null && $event['status'] === 1 && json_decode($out, true)['status'] === 1, $method . ' success ' . $out . ($error ? $error->getMessage() . ' @' . $error->getLine() : ''));
    check($ci->auth->restricted === array($permission), $method . ' needs ' . $permission);
    check($ci->db->log === array('begin', 'commit') && count($ci->db->committed) === 1 && $ci->db->committed[0][0] === $op && $ci->db->committed[0][1] === $table, $method . ' commits one ' . $op);
    check(count($event['committed']) === 1 && data($event)['id'] !== '', $method . ' logged after commit with id');

    list($event, $out, $error, $ci) = runP8($method, $post, array('deny' => true));
    check($error instanceof P8Denied && data($event)['reason'] === 'permission_denied' && $ci->db->reads === 0 && $ci->db->log === array() && $out === '', $method . ' denied');
    foreach (array('begin' => 'begin_failed', 'write' => 'write_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($event, $out, $error, $ci) = runP8($method, $post, array('fail' => $fail));
        check($error === null && $event['status'] === 0 && data($event)['reason'] === $reason && json_decode($out, true)['status'] === 0 && $ci->db->committed === array(), $method . ' ' . $fail . ': ' . $out);
    }
    list($event, , $error, $ci) = runP8($method, $post, array('fail' => 'throw'));
    check($error !== null && data($event)['reason'] === 'exception' && $ci->db->committed === array() && in_array('rollback', $ci->db->log, true), $method . ' rolled back');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list(, $out, $error, $ci) = runP8($method, $post, array($fault => true));
        check($error === null && json_decode($out, true)['status'] === 1 && count($ci->db->committed) === 1, $method . ' survives ' . $fault);
    }
    list($event, $out, $error, $ci) = runP8($method, $post, array('missing' => true));
    if ($method !== 'saveNewPenawaran') check($error === null && data($event)['reason'] === 'not_found' && json_decode($out, true)['status'] === 0 && $ci->db->committed === array(), $method . ' unknown record');
    list($event, $out, $error, $ci) = runP8($method, array());
    check($error === null && data($event)['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && $ci->db->log === array(), $method . ' rejects empty input');
}
// Kurs nol/tidak ada atau harga bukan angka: dulu error fatal, kini ditolak dan di-rollback.
foreach (array('saveNewPenawaran', 'saveEditPenawaran') as $method) {
    foreach (array(array($penawaran, array('rate' => 0)), array(array('kurs_terpakai' => 'x') + $penawaran, array()), array(array('harga_penawaran' => 'abc') + $penawaran, array())) as $c) {
        list($event, $out, $error, $ci) = runP8($method, $c[0], $c[1]);
        check($error === null && data($event)['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && $ci->db->committed === array(), $method . ' rejects bad rate/price');
    }
}

// Endpoint yang selalu fatal: tetap fatal, tercatat, tidak menulis.
$model = file_get_contents(APPPATH . 'modules/purchase_request/models/Pr_model.php');
check(preg_match('/function\s+generate_code\s*\(\s*\$tgl\s*\)/', $model) === 1 && !preg_match('/function\s+generate_id\s*\(/', $model), 'Pr_model changed: review batch 16');
foreach (array('SaveNew' => 'ArgumentCountError', 'saveEditInventory' => 'Error', 'saveEditInventorylama' => 'Error', 'saveEditInventoryOld' => 'Error') as $method => $type) {
    list($event, , $error, $ci) = runP8($method, array('tanggal' => '2026-12-16'));
    check($error instanceof $type && data($event)['reason'] === 'exception' && $ci->db->committed === array() && $ci->auth->restricted === array('PR.Add'), $method . ' stays fatal');
    list($event, , $error) = runP8($method, array(), array('deny' => true));
    check($error instanceof P8Denied && data($event)['reason'] === 'permission_denied', $method . ' denied');
}

echo 'PASS purchase_order/purchase_request batch 16: ' . $cases . " controller/recorder scenarios\n";
