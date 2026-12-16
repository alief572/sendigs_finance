<?php
// Audit Trail Fase 7 batch 1 (purchase_request, 10 endpoint baca/halaman): index, add, edit, add_pr, EditHeader, detail,
// editPenawaran, View, view_asset, View_depart. Controller dan recorder asli; DB, auth, template, dan Pr_model adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBACC', 'acc');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $d = $GLOBALS['scenario']['deny'] ?? null; return !$d || ($d !== true && $d !== $permission); }
function base_url($path = '') { return '/' . $path; }
function show_error($message, $status = 500) { throw new P7Exit('show_error:' . $status); }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'calls' => $ci->db->calls);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {} #[\AllowDynamicProperties]
class P7Denied extends RuntimeException {}
class P7Exit extends RuntimeException {}
class P7Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function row_array() { return $this->rows[0] ?? array(); }
}
class P7Db
{
    public $calls = array();
    function __call($name, $args) { return $this; }
    private function rows()
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return array();
        return array(array('so_number' => 'SO1', 'no_pr' => 'PR1', 'nm_customer' => 'PRIVATE', 'id' => 1), array('so_number' => 'SO2', 'no_pr' => 'PR2', 'nm_customer' => 'PRIVATE', 'id' => 2));
    }
    function query($sql, $binds = false) { $this->calls[] = is_array($binds) ? 'query:bound' : (strpos($sql, "OR '1'='1") !== false ? 'query:injected' : 'query:static'); return new P7Result($this->rows()); }
    function get($table = null) { return new P7Result($this->rows()); }
    function get_where($table, $where = array()) { return new P7Result($this->rows()); }
}
class P7Auth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new P7Denied('Denied'); } }
class P7Session { function userdata($key) { return array('username' => 'tester'); } }
class P7Uri { function segment($n) { return $GLOBALS['scenario']['segment'] ?? 'PR1'; } }
class P7Load { function library($name, $config = null) {} function helper($name) {} function model($name) {} }
class P7Template
{
    function title($t) {} function page_icon($i) {}
    function set($k, $v = null) { return $this; }
    function render($view) { echo 'VIEW:' . $view; }
}
class P7PrModel
{
    private function guard() { if (!empty($GLOBALS['scenario']['query_error'])) throw new RuntimeException('PRIVATE SQL'); }
    function get_data($table, $col = '', $val = '') { $this->guard(); return array((object)array('no_penawaran' => 'N1')); }
    function getpenawaran($id) { $this->guard(); return array(); }
    function getHeaderPenawaran($id) { $this->guard(); return array(); }
    function get_data_category() { $this->guard(); return array(); }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PR_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_request.php';

function runP7($method, $options = array(), $args = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array();
    $ci = (new ReflectionClass('Purchase_request'))->newInstanceWithoutConstructor();
    $ci->db = new P7Db; $ci->auth = new P7Auth; $ci->session = new P7Session; $ci->uri = new P7Uri; $ci->load = new P7Load;
    $ci->template = new P7Template; $ci->Pr_model = new P7PrModel; $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { call_user_func_array(array($ci, $method), $args); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events));
    $event = $events[0]; check($event['context']['module'] === 'purchase_request' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    $json = json_encode($event);
    check(strpos($json, 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

// [method, argumen, view yang dirender]
$pages = array(
    array('index', array(), 'index'), array('add', array(), 'Add'), array('edit', array(), 'Edit'), array('add_pr', array(), 'Addpr'),
    array('EditHeader', array('N1'), 'EditHeader'), array('detail', array(), 'detail'), array('editPenawaran', array('7'), 'editPenawaran'),
    array('View', array('PR1'), 'View'), array('view_asset', array('PR1'), 'view_asset'), array('View_depart', array('PR1'), 'view_depart'),
);
foreach ($pages as $p) {
    list($method, $args, $view) = $p;
    list($event, $out, $error) = runP7($method, array(), $args);
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && $out === 'VIEW:' . $view && $error === null, $method . ' rendered ' . $view . ' / ' . $out);
    list($event, $out, $error, $ci) = runP7($method, array('deny' => true), $args);
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P7Denied && $out === '', $method . ' denied before any query');
    check($ci->db->calls === array(), $method . ' denied: no DB access');
    check($restricted === array('List_Outstanding_PR.View'), $method . ' needs List_Outstanding_PR.View, got ' . implode(',', $restricted));
    list($event, $out, $error) = runP7($method, array('query_error' => true), $args);
    check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $out === '', $method . ' query failure audited and rethrown');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list($event, $out, $error) = runP7($method, array($fault => true), $args);
        check($event['status'] === 1 && $out === 'VIEW:' . $view && $error === null, $method . ' survives ' . $fault);
    }
}
list($event) = runP7('index'); check(data($event)['row_count'] === 2, 'index reports row_count');

// View, view_asset: PR tidak ada -> 404 setelah event; tidak ada notice/fatal.
foreach (array('View', 'view_asset') as $method) {
    list($event, $out, $error) = runP7($method, array('missing' => true), array('PRX'));
    check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $error instanceof P7Exit && $error->getMessage() === 'show_error:404' && $out === '', $method . ' missing PR');
}
// View_depart: ID tidak lagi digabung ke SQL; edit/View/view_asset juga memakai bind.
foreach (array(array('View', array("X' OR '1'='1")), array('view_asset', array("X' OR '1'='1")), array('View_depart', array("X' OR '1'='1")), array('edit', array())) as $c) {
    list($event, , $error, $ci) = runP7($c[0], array('segment' => "X' OR '1'='1"), $c[1]);
    check($error === null && in_array('query:bound', $ci->db->calls, true) && !in_array('query:injected', $ci->db->calls, true), $c[0] . ' binds the id: ' . implode(',', $ci->db->calls));
}
// Identitas yang dicatat hanya id sederhana.
list($event) = runP7('View', array(), array('PR1')); check(data($event)['id'] === 'PR1', 'View audit carries id');

echo 'PASS purchase_request batch 1: ' . $cases . " controller/recorder scenarios\n";
