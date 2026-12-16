<?php
// Audit Trail Fase 6 batch 3 (alokasi_kalibrasi, 4 endpoint: get_alokasi_detail, save_alokasi, get_jenis_bank, get_alokasi).
// Controller dan recorder asli; DB, auth, dan model kalibrasi adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0;
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $d = $GLOBALS['scenario']['deny'] ?? null; return !$d || ($d !== true && $d !== $permission); }
function base_url($path = '') { return '/' . $path; }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'calls' => $ci->db->calls);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {} #[\AllowDynamicProperties]
class P6Denied extends RuntimeException {}
class P6Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row_array() { return $this->rows[0] ?? array(); }
    function result_array() { return $this->rows; }
}
class P6Db
{
    public $calls = array(); public $last = array(); private $table = '';
    function __call($name, $args) { return $this; }
    function from($table) { $this->table = explode(' ', $table)[0]; return $this; }
    function get($table = null) { return $this->resolve($table ?: $this->table); }
    function get_where($table, $where = array()) { $this->last = $where; return $this->resolve($table); }
    private function resolve($table)
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return new P6Result(array());
        if ($table === 'ms_bank') return new P6Result(array(array('id' => 5, 'bank' => '22', 'rekening' => '999', 'nama' => 'PRIVATE')));
        if ($table === 'tr_alokasi_detail') return new P6Result(array(array('id' => 1, 'sts' => '0', 'tanggal_transaksi' => '2026-10-01',
            'reference_no' => 'R1', 'keterangan' => 'PRIVATE KET', 'nominal_kredit' => '10.00', 'nominal_debit' => '0', 'saldo' => '10.00')));
        return new P6Result(array());
    }
    function update_batch($table, $rows, $key) { $this->calls[] = 'update_batch'; return empty($GLOBALS['scenario']['update_fail']) ? 1 : false; }
    function trans_begin() { $this->calls[] = 'begin'; return empty($GLOBALS['scenario']['begin_fail']); }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { $this->calls[] = 'commit'; return empty($GLOBALS['scenario']['commit_fail']); }
    function trans_rollback() { $this->calls[] = 'rollback'; return true; }
    function last_query() { return 'SQL'; }
}
class P6Auth { function restrict($permission) { if (!has_permission($permission)) throw new P6Denied('Denied'); } }
class P6Input { public $post; function post($key = null, $xss = null) { return $key === null ? $this->post : ($this->post[$key] ?? null); } }
class P6Load { function library($name, $config = null) {} function helper($name) {} function model($name) {} }
class P6Model
{
    function get_alokasi() { if (!empty($GLOBALS['scenario']['model_query_error'])) throw new RuntimeException('PRIVATE SQL'); echo json_encode(array('draw' => 1, 'data' => array())); return 3; }
    function update_alokasi_header($id) { $GLOBALS['ci']->db->calls[] = 'header'; }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('KALIBRASI_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Alokasi_kalibrasi.php';

function runP6($method, $options = array(), $post = array())
{
    global $ci, $scenario, $events, $cases;
    $scenario = $options; $events = array(); $cases++;
    $ci = (new ReflectionClass('Alokasi_kalibrasi'))->newInstanceWithoutConstructor();
    $ci->db = new P6Db; $ci->auth = new P6Auth; $ci->input = new P6Input; $ci->input->post = $post; $ci->load = new P6Load;
    $ci->Alokasi_kalibrasi_model = new P6Model; $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events));
    $event = $events[0]; check($event['context']['module'] === 'alokasi_kalibrasi' && $event['context']['methode'] === $method, 'Correct audit identity');
    $json = json_encode($event);
    foreach (array('PRIVATE', '999') as $secret) check(strpos($json, $secret) === false, $method . ': audit leaks ' . $secret);
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

// 1. Endpoint baca: sukses, izin View ditolak, query gagal, writer audit gagal/throw tidak mengubah hasil.
$read = array('get_alokasi_detail' => array('id' => '1'), 'get_jenis_bank' => array('bank' => '5'), 'get_alokasi' => array());
foreach ($read as $method => $post) {
    list($event, $out) = runP6($method, array(), $post); check($event['status'] === 1 && $out !== '', 'Read succeeded ' . $method);
    list($event, , $error) = runP6($method, array('deny' => true), $post); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P6Denied, 'Denied read ' . $method);
    list($event, , $error) = runP6($method, array('query_error' => true, 'model_query_error' => true), $post); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, 'Query failure ' . $method);
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out) = runP6($method, array($fault => true), $post); check($event['status'] === 1 && $out !== '', 'Read survives ' . $fault . ' ' . $method); }
}
list($event, $out) = runP6('get_alokasi_detail', array(), array('id' => '1')); check(data($event)['row_count'] === 1 && data($event)['id'] === '1' && json_decode($out, true)['id'] === '1', 'Detail row_count and id');
foreach (array(array(), array('id' => ''), array('id' => array('x'))) as $post) {
    list($event, $out) = runP6('get_alokasi_detail', array(), $post); check($event['status'] === 0 && data($event)['reason'] === 'invalid_id' && json_decode($out, true)['status'] === 0, 'Detail invalid ID');
}
list($event, $out) = runP6('get_alokasi_detail', array('missing' => true), array('id' => '1')); check($event['status'] === 1 && data($event)['row_count'] === 0, 'Detail with no rows');
list($event, $out) = runP6('get_jenis_bank', array('missing' => true), array('bank' => '9')); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && json_decode($out, true)['jenis_bank'] === null, 'Jenis bank missing');
list($event, $out) = runP6('get_jenis_bank', array(), array('bank' => '5')); check(json_decode($out, true)['jenis_bank'] === '22', 'Jenis bank result unchanged');
list($event) = runP6('get_alokasi'); check(data($event)['row_count'] === 3, 'List row_count from model');

// 2. save_alokasi (Alokasi.Add).
$save = array('id' => '1', 'action_1' => '1');
list($event, $out, , $ci) = runP6('save_alokasi', array(), $save);
check($event['status'] === 1 && data($event)['outcome'] === 'committed' && data($event)['selected_count'] === 1 && json_decode($out, true)['status'] === 1
    && $ci->db->calls === array('begin', 'update_batch', 'commit', 'header'), 'Save committed: ' . implode(',', $ci->db->calls));
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out) = runP6('save_alokasi', array($fault => true), $save); check($event['status'] === 1 && json_decode($out, true)['status'] === 1, 'Save survives ' . $fault); }
list($event, $out, $error, $ci) = runP6('save_alokasi', array('deny' => 'Alokasi.Add'), $save); check($event['status'] === 0 && $error instanceof P6Denied && $ci->db->calls === array(), 'Save needs Alokasi.Add');
list($event, , $error) = runP6('save_alokasi', array('deny' => 'Alokasi.View'), $save); check($event['status'] === 1 && $error === null, 'Save does not need View');
list($event, $out, , $ci) = runP6('save_alokasi', array(), array('id' => '1', 'action_1' => '')); check($event['status'] === 1 && data($event)['outcome'] === 'no_change' && !in_array('update_batch', $ci->db->calls, true), 'Save without selection writes nothing');
foreach (array(array(), array('id' => ''), array('id' => array('x'))) as $post) { list($event, $out, , $ci) = runP6('save_alokasi', array(), $post); check($event['status'] === 0 && data($event)['reason'] === 'invalid_id' && json_decode($out, true)['status'] === 0 && $ci->db->calls === array(), 'Save invalid ID'); }
foreach (array('begin_fail' => 'begin_failed', 'update_fail' => 'write_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
    list($event, $out, , $ci) = runP6('save_alokasi', array($fault => true), $save);
    check($event['status'] === 0 && data($event)['reason'] === $reason && json_decode($out, true)['status'] === 0 && !in_array('header', $ci->db->calls, true), 'Save failure ' . $fault);
    check($fault === 'begin_fail' ? !in_array('update_batch', $ci->db->calls, true) : in_array('rollback', $ci->db->calls, true), 'Save rollback on ' . $fault);
}
list($event, , $error) = runP6('save_alokasi', array('query_error' => true), $save); check($event['status'] === 0 && $error !== null, 'Save query failure');

echo 'PASS alokasi_kalibrasi batch 3: ' . $cases . " controller/recorder scenarios\n";
