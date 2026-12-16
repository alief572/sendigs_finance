<?php
// Audit Trail Fase 8 batch 1 (purchase_order, 10 halaman baca): index, add, edit, Lihat, add_pr, EditHeader, detail,
// editPenawaran, View, viewPenawaran. Controller dan recorder asli; DB, auth, template, dan Pr_model adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBCNL', 'cnl');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { return empty($GLOBALS['scenario']['deny']); }
function show_error($message, $status = 500) { throw new P8Exit('show_error:' . $status); }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context);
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
    function row() { $r = $this->result(); return $r ? $r[0] : null; }
}
class P8Db
{
    public $calls = 0;
    function __call($name, $args) { return $this; }
    private function rows()
    {
        global $scenario;
        $this->calls++;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return array();
        $row = array('id' => 1, 'no_po' => 'PO1', 'no_pr' => 'PR1', 'id_dept' => '1', 'nama' => 'PRIVATE', 'kode_trans' => 'T1', 'nm_supplier' => 'PRIVATE');
        return array($row, array('no_po' => 'PO2') + $row);
    }
    function query($sql, $binds = false) { return new P8Result($this->rows()); }
    function get($table = null) { return new P8Result($this->rows()); }
    function get_where($table, $where = array()) { return new P8Result($this->rows()); }
}
class P8Auth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new P8Denied('Denied'); } }
class P8Session { function userdata($key) { return array('username' => 'tester'); } }
class P8Output { public $status = null; function set_status_header($c) { $this->status = $c; } }
class P8Uri { function segment($n) { return array_key_exists('segment', $GLOBALS['scenario']) ? $GLOBALS['scenario']['segment'] : 'PO1'; } }
class P8Load { function library($name, $config = null) {} }
class P8Template
{
    function title($t) {} function page_icon($i) {}
    function set($k, $v = null) { return $this; }
    function render($view) { echo 'VIEW:' . $view; }
}
class P8PrModel
{
    private function guard() { if (!empty($GLOBALS['scenario']['query_error'])) throw new RuntimeException('PRIVATE SQL'); }
    function get_data($table, $col = '', $val = '') { $this->guard(); return array(); }
    function get_where_in($field, $value, $table) { $this->guard(); return array(); }
    function getpenawaran($id) { $this->guard(); return array(); }
    function getHeaderPenawaran($id) { $this->guard(); return array(); }
    function get_data_category() { $this->guard(); return array(); }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PO_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_order.php';

function runP8($method, $options = array(), $args = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array();
    $class = new ReflectionClass('Purchase_order');
    $ci = $class->newInstanceWithoutConstructor();
    $ci->db = new P8Db; $ci->auth = new P8Auth; $ci->session = new P8Session; $ci->uri = new P8Uri; $ci->load = new P8Load;
    $ci->template = new P8Template; $ci->output = new P8Output; $ci->Pr_model = new P8PrModel; $ci->module_audit_recorder = new Module_audit_recorder;
    $hris = $class->getProperty('hris'); if (PHP_VERSION_ID < 80100) $hris->setAccessible(true); $hris->setValue($ci, new P8Db);
    ob_start(); $error = null;
    try { call_user_func_array(array($ci, $method), $args); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events));
    $event = $events[0]; check($event['context']['module'] === 'purchase_order' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event), 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }
// Lihat dipanggil lewat AJAX: hanya status HTTP; halaman biasa memakai show_error.
function rejected($ci, $error, $code)
{
    if ($ci->output->status !== null) return $ci->output->status === $code && $error === null;
    return $error instanceof P8Exit && $error->getMessage() === 'show_error:' . $code;
}

// [method, argumen, view yang dirender]
$pages = array(
    array('index', array(), 'index'), array('add', array(), 'Add'), array('edit', array('PO1'), 'Edit'), array('Lihat', array(), 'View'),
    array('add_pr', array(), 'Addpr'), array('EditHeader', array('N1'), 'EditHeader'), array('detail', array(), 'detail'),
    array('editPenawaran', array('7'), 'editPenawaran'), array('View', array('PR1'), 'View'), array('viewPenawaran', array('7'), 'viewPenawaran'),
);
foreach ($pages as $p) {
    list($method, $args, $view) = $p;
    list($event, $out, $error) = runP8($method, array(), $args);
    check($error === null, $method . ' error ' . ($error ? $error->getMessage() : ''));
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && $out === 'VIEW:' . $view, $method . ' rendered ' . $view . ' / ' . $out);
    list($event, $out, $error, $ci) = runP8($method, array('deny' => true), $args);
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P8Denied && $out === '', $method . ' denied');
    check($ci->db->calls === 0, $method . ' denied: no DB access');
    check($restricted === array('Purchase_Order.View'), $method . ' needs Purchase_Order.View, got ' . implode(',', $restricted));
    list($event, $out, $error) = runP8($method, array('query_error' => true), $args);
    check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $out === '', $method . ' query failure audited and rethrown');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list($event, $out, $error) = runP8($method, array($fault => true), $args);
        check($event['status'] === 1 && $out === 'VIEW:' . $view && $error === null, $method . ' survives ' . $fault);
    }
}
list($event) = runP8('index'); check(data($event)['row_count'] === 2, 'index reports row_count');
list($event) = runP8('edit', array(), array('PO1')); check(data($event)['id'] === 'PO1', 'edit carries id');

// Dokumen tidak ada: 404 setelah event.
foreach (array(array('edit', array('PO9')), array('Lihat', array()), array('View', array('PR9'))) as $c) {
    list($event, $out, $error, $ci) = runP8($c[0], array('missing' => true), $c[1]);
    check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $out === '' && rejected($ci, $error, 404), $c[0] . ' not found');
}
// Nilai berisi kutip tidak boleh sampai ke SQL yang digabung string.
foreach (array(array('edit', array("X' OR '1'='1"), array()), array('View', array('X\\'), array()), array('Lihat', array(), array('segment' => "X' OR '1'='1"))) as $c) {
    list($event, $out, $error, $ci) = runP8($c[0], $c[2], $c[1]);
    check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && rejected($ci, $error, 400), $c[0] . ' rejects quoted id');
    check($ci->db->calls === 0 && !isset(data($event)['id']), $c[0] . ' no SQL, id not logged');
}

echo 'PASS purchase_order batch 1: ' . $cases . " controller/recorder scenarios\n";
