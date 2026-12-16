<?php
// Audit Trail Fase 7 batch 7 (metode_pembelian, 4 endpoint baca): pr, server_side_progress_pr, modal_detail_pr, rfq.
// Controller, recorder, dan Metode_pembelian_model asli (bagian DataTables progress PR); DB, auth, input, template dan model halaman adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $d = $GLOBALS['scenario']['deny'] ?? null; return !$d || ($d !== true && $d !== $permission); }
function base_url($path = '') { return '/' . $path; }
function history($message = '') {}
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'calls' => $ci->db->calls);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {} #[\AllowDynamicProperties]
class BF_Model { public $db; function __construct() {} }
class MpDenied extends RuntimeException {}
class MpResult
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result_array() { return $this->rows; }
    function num_rows() { return count($this->rows); }
    function row() { return null; }
}
class MpDb
{
    public $calls = array(); public $where = array(); public $sqls = array();
    function __call($name, $args) { if ($name === 'where') $this->where[] = $args; return $this; }
    private function rows()
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return array();
        return array(array('no_pr' => 'PR<1>', 'tgl_pr' => '2026-12-01', 'departemen' => 'dept<b>', 'category' => 'pr material', 'by_name' => 'nama<i>', 'tgl_buat' => '2026-12-01 10:00:00',
            'metode_pembelian' => '1', 'nominal' => '1000', 'nama_material' => 'Mat', 'qty' => '2', 'tgl_dibutuhkan' => '2026-12-05'));
    }
    function get_where($table, $where = array()) { $this->calls[] = 'get_where:' . $table; $this->where[] = array($table, $where); return new MpResult($this->rows()); }
    function get($table = null) { $this->calls[] = 'get'; return new MpResult($this->rows()); }
    function query($sql, $binds = false) { $this->calls[] = 'query'; $this->sqls[] = $sql; return new MpResult($this->rows()); }
    function escape_like_str($s) { return str_replace(array('%', '_', "'"), array('\\%', '\\_', "\\'"), (string)$s); }
}
class MpAuth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new MpDenied('Denied'); } function user_id() { return 7; } }
class MpOutput { public $status = 200; function set_status_header($code) { $this->status = $code; return $this; } }
class MpInput { function post($key = null) { $p = $GLOBALS['scenario']['post'] ?? array(); return $key === null ? $p : ($p[$key] ?? null); } }
class MpLoad { function library($name, $config = null) {} function helper($name) {} function model($name) {} }
class MpTemplate { public $set = array(); function title($t) {} function set($k, $v = null) { $this->set[] = $k; return $this; } function render($view) { echo 'VIEW:' . $view; } }
class MpFakeModel
{
    private function guard()
    {
        if (!empty($GLOBALS['scenario']['model_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($GLOBALS['scenario']['model_undefined'])) throw new Error('Call to undefined function getAcccesmenu()');
    }
    function index_pr() { $this->guard(); echo 'PR_PAGE'; }
    function index_rfq() { $this->guard(); echo 'RFQ_PAGE'; }
    function get_data_json_progress_pr_new() { $this->guard(); echo json_encode(array('draw' => 1, 'data' => array(1, 2, 3))); return 3; }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('MP_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Metode_pembelian.php';
require getenv('MP_MODEL') ?: dirname(__DIR__) . '/models/Metode_pembelian_model.php';

function runMp($method, $options = array(), $request = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array(); $_REQUEST = $request;
    $ci = (new ReflectionClass('Metode_pembelian'))->newInstanceWithoutConstructor();
    $ci->db = new MpDb; $ci->auth = new MpAuth; $ci->load = new MpLoad; $ci->output = new MpOutput; $ci->input = new MpInput; $ci->template = new MpTemplate;
    $ci->Metode_pembelian_model = new MpFakeModel; $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $level = ob_get_level(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    check(ob_get_level() === $level, $method . ': output buffer level must be balanced');
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events) . ($error ? ' / ' . $error->getMessage() : ''));
    $event = $events[0]; check($event['context']['module'] === 'metode_pembelian' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event), 'PRIVATE') === false && empty($event['context']['sql']), $method . ': audit is clean');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

$dt = array('draw' => '1', 'start' => '0', 'length' => '10', 'order' => array(array('column' => '2', 'dir' => 'desc')), 'search' => array('value' => 'abc'), 'category' => '0');
$modal = array('no_pr_group' => 'PR1', 'tipe_pr' => 'pr material');
// [method, hasil view/keluaran, opsi, request]
$cases_r = array(
    array('pr', 'PR_PAGE', array(), array()), array('rfq', 'RFQ_PAGE', array(), array()),
    array('server_side_progress_pr', '{"draw":1', array(), $dt), array('modal_detail_pr', 'VIEW:modal_detail_pr', array('post' => $modal), array()),
);
foreach ($cases_r as $c) {
    list($method, $expected, $opts, $req) = $c;
    list($event, $out, $error, $ci) = runMp($method, $opts, $req);
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && strpos($out, $expected) === 0 && $error === null && $ci->output->status === 200 && $restricted === array('Metode_Pembelian.View'), $method . ' ok: ' . $out . ' / ' . ($error ? $error->getMessage() : '') . ' / ' . implode(',', $restricted));
    list($event, $out, $error, $ci) = runMp($method, $opts + array('deny' => true), $req);
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof MpDenied && $out === '' && $ci->db->calls === array(), $method . ' denied before any work');
    list($event, $out, $error) = runMp($method, $opts + array('model_error' => true, 'query_error' => true), $req);
    check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $out === '', $method . ' failure audited and rethrown');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, $opts + array($fault => true), $req); check($event['status'] === 1 && $out !== '' && $error === null, $method . ' survives ' . $fault); }
}
// Halaman yang bergantung pada helper menu lama (getAcccesmenu tidak ada di repo): Error dicatat sebagai exception.
foreach (array('pr', 'rfq') as $m) { list($event, $out, $error) = runMp($m, array('model_undefined' => true)); check($event['status'] === 0 && data($event)['reason'] === 'exception' && $error instanceof Error, $m . ' fails with an Error and is audited as exception'); }

// server_side_progress_pr: bentuk request DataTables divalidasi; kategori hanya yang ada di dropdown.
check(true, 'dt');
list($event) = runMp('server_side_progress_pr', array(), $dt); check(data($event)['row_count'] === 3, 'server_side_progress_pr reports row_count from the model');
foreach (array('0', 'material', 'stok', 'departemen') as $cat) { list($event) = runMp('server_side_progress_pr', array(), array('category' => $cat) + $dt); check($event['status'] === 1, 'category ' . $cat . ' accepted'); }
$bad = array(
    array('category' => "x' OR '1'='1"), array('category' => 'asset'), array('category' => array('x')), array('order' => array(array('column' => '1', 'dir' => 'desc; DROP TABLE x'))), array('order' => array(array('column' => 'x', 'dir' => 'asc'))),
    array('order' => 'x'), array('start' => '0; DELETE'), array('start' => '-1'), array('length' => '10 UNION SELECT 1'), array('length' => '0'), array('length' => '-1'), array('draw' => 'x'), array('search' => 'x'), array('search' => array('value' => str_repeat('a', 201))),
);
foreach ($bad as $i => $override) {
    list($event, $out, $error, $ci) = runMp('server_side_progress_pr', array(), $override + $dt);
    check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $out === '' && $error === null && $ci->output->status === 400 && $ci->db->calls === array(), 'server_side_progress_pr invalid #' . $i . ' ' . json_encode($override));
}

// modal_detail_pr: input divalidasi; PR departemen vs material; query builder mengikat nilai.
foreach (array(array(), array('no_pr_group' => '', 'tipe_pr' => 'x'), array('no_pr_group' => array('x'), 'tipe_pr' => 'x'), array('no_pr_group' => str_repeat('a', 65), 'tipe_pr' => 'x'), array('no_pr_group' => 'PR1'), array('no_pr_group' => 'PR1', 'tipe_pr' => array('x')), array('no_pr_group' => 'PR1', 'tipe_pr' => str_repeat('a', 65))) as $badPost) {
    list($event, $out, $error, $ci) = runMp('modal_detail_pr', array('post' => $badPost));
    check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $out === '' && $error === null && $ci->output->status === 400 && $ci->db->calls === array(), 'modal_detail_pr invalid ' . json_encode($badPost));
}
list($event, $out, , $ci) = runMp('modal_detail_pr', array('post' => array('no_pr_group' => "X' OR '1'='1", 'tipe_pr' => 'Department')));
check($event['status'] === 1 && data($event)['row_count'] === 1 && $ci->db->where[1] === array('a.no_pr', "X' OR '1'='1"), 'modal_detail_pr (Department) passes the PR number as a bound value');
list($event, $out, , $ci) = runMp('modal_detail_pr', array('post' => $modal)); check($event['status'] === 1 && $ci->db->where[1] === array('d.no_pr', 'PR1'), 'modal_detail_pr (material) filters on the PR header');
list($event, $out) = runMp('modal_detail_pr', array('post' => $modal, 'missing' => true)); check($event['status'] === 1 && data($event)['row_count'] === 0 && $out === 'VIEW:modal_detail_pr', 'a PR without detail rows is an empty modal, not an error');

// Metode_pembelian_model asli: ORDER BY/LIMIT, escape sel, jumlah baris.
$scenario = array();
$model = new Metode_pembelian_model; $model->db = new MpDb;
$cases++;
$model->query_data_json_progress_pr_new('departemen', "x'", '2', 'desc; DROP TABLE x', '5; DELETE', '10 UNION SELECT 1');
$sql = preg_replace('/\s+/', ' ', end($model->db->sqls));
check(strpos($sql, 'ORDER BY tgl_pr DESC') !== false && preg_match('/LIMIT 5 ?, ?10\s*$/', $sql) && strpos($sql, 'DROP') === false && strpos($sql, 'UNION SELECT') === false && strpos($sql, "x\\'") !== false, 'query_data_json_progress_pr_new whitelists ORDER BY and casts LIMIT: ' . $sql);
foreach (array('0' => 'tgl_pr', '1' => 'no_pr', '3' => 'category', '5' => 'nominal', '4' => 'tgl_pr', '99' => 'tgl_pr') as $col => $expectedCol) {
    $model->query_data_json_progress_pr_new('stok', '', (string)$col, 'asc', '0', '10');
    check(strpos(preg_replace('/\s+/', ' ', end($model->db->sqls)), 'ORDER BY ' . $expectedCol . ' ASC') !== false, 'sort column ' . $col . ' -> ' . $expectedCol);
}
$cases++;
$_REQUEST = array('draw' => '2', 'start' => '0', 'length' => '10', 'order' => array(array('column' => '2', 'dir' => 'desc')), 'search' => array('value' => ''), 'category' => 'departemen');
ob_start(); $count = $model->get_data_json_progress_pr_new(); $out = ob_get_clean(); $j = json_decode($out, true);
$cell = implode('', $j['data'][0]);
check($count === 1 && $j['draw'] === 2 && strpos($cell, 'PR<1>') === false && strpos($cell, 'PR&lt;1&gt;') !== false && strpos($cell, 'DEPT&lt;B&gt;') !== false && strpos($cell, 'NAMA&lt;I&gt;') !== false
    && strpos($cell, "data-no_pr_group='PR&lt;1&gt;'") !== false && strpos($cell, "data-tipe_pr='pr material'") !== false, 'get_data_json_progress_pr_new returns the row count and escapes the cells: ' . $cell);

echo 'PASS metode_pembelian batch 7: ' . $cases . " controller/recorder scenarios\n";
