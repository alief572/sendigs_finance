<?php
// Audit Trail Fase 8 batch 13: closed_po (index, view_po) dan 8 endpoint baca purchase_order_payment.
// Controller dan recorder asli; DB, auth, dan template adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0;
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { return empty($GLOBALS['scenario']['deny']); }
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
function show_error($message, $status = 500) { throw new P8Exit('show_error:' . $status); }
class P8Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function row() { $r = $this->result(); return $r ? $r[0] : null; }
    function row_array() { return $this->rows ? $this->rows[0] : null; }
}
class P8Db
{
    public $reads = 0; public $writes = array(); private $table = null;
    function __call($name, $args)
    {
        if (in_array($name, array('insert', 'update', 'delete', 'update_batch', 'insert_batch', 'trans_begin', 'trans_start'), true)) $this->writes[] = $name;
        return $this;
    }
    private function rows($table = null)
    {
        global $scenario;
        $this->reads++;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return array();
        if (!empty($scenario['no_invoice']) && $table === 'tr_invoice_po') return array();
        $row = ($scenario['row'] ?? array()) + array('id' => 'COM003', 'no_po' => 'PO1', 'no_surat' => 'S/1', 'id_suplier' => 'SP1', 'tipe' => '', 'hargatotal' => 100, 'total_ppn' => 11,
            'subtotal' => 100, 'nilai_disc' => 0, 'nilai_ppn' => 11, 'id_top' => '1', 'progress' => 50, 'nilai' => 50, 'created_by' => 7, 'department_id' => '1', 'id_div' => '2',
            'name' => 'PRIVATE', 'nm_company' => 'PRIVATE', 'no_coa' => '1050-30-1', 'nm_coa' => 'PRIVATE', 'kode_trans' => 'TR1', 'no_ipp' => 'PO1', 'qty_incoming' => 2,
            'hargasatuan' => 10, 'value_dp' => 5, 'total_invoice' => 20, 'ttl_harga' => 30, 'id_dept' => '1', 'nama' => 'PRIVATE', 'tipe_incoming' => 'incoming stok');
        return array($row);
    }
    function query($sql) { return new P8Result($this->rows()); }
    function from($table) { $this->table = explode(' ', $table)[0]; return $this; }
    function get($table = null) { $t = $table ?: $this->table; $this->table = null; return new P8Result($this->rows($t)); }
    function get_where($table, $where = array()) { $this->table = null; return new P8Result($this->rows($table)); }
}
class P8Auth { public $restricted = array(); function restrict($p) { $this->restricted[] = $p; if (!has_permission($p)) throw new P8Denied('Denied'); } function user_id() { return 7; } }
class P8Session { function userdata($key) { return array('username' => 'tester'); } }
class P8Load { function library($name, $config = null) {} function database($name, $return = false) { return new P8Db; } }
class P8Output { public $status = null; function set_status_header($c) { $this->status = $c; } }
class P8Input { function post($key = null) { if ($key === null) return $_POST; return $_POST[$key] ?? null; } }
class P8Template { public $rendered = array(); function __call($n, $a) { if ($n === 'render') $this->rendered[] = $a[0]; return $this; } }

require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('CLOSED_CONTROLLER') ?: APPPATH . 'modules/closed_po/controllers/Closed_po.php';
require getenv('PAYMENT_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_order_payment.php';

function runP8($class, $method, $options = array(), $post = array(), $args = array())
{
    global $ci, $scenario, $events, $cases;
    $scenario = $options; $events = array(); $cases++;
    $ci = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $ci->db = new P8Db; $ci->auth = new P8Auth; $ci->session = new P8Session; $ci->load = new P8Load;
    $ci->output = new P8Output; $ci->input = new P8Input; $ci->template = new P8Template; $ci->module_audit_recorder = new Module_audit_recorder;
    if ($class === 'Purchase_order_payment') {
        foreach (array('dbhris', 'consultant', 'gl') as $name) (new ReflectionProperty($class, $name))->setValue($ci, new P8Db);
    }
    $_POST = $post; $_GET = array();
    ob_start(); $error = null;
    try { $ci->$method(...$args); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    $label = $class . '::' . $method;
    check(count($events) === 1, $label . ': expected one audit event, got ' . count($events) . ($error ? ' ' . $error->getMessage() : ''));
    $event = $events[0];
    check($event['context']['module'] === strtolower($class) && $event['context']['methode'] === $method, 'Correct audit identity ' . $label);
    check(strpos(json_encode($event['context']), 'PRIVATE') === false && strpos($event['message'], 'PRIVATE') === false, $label . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    check($ci->db->writes === array(), $label . ' writes nothing');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

$po = 'Purchase_order_payment';
// label => [class, method, post, args, view, row]
$cases_ = array(
    'closed index' => array('Closed_po', 'index', array(), array(), 'index'),
    'closed view_po' => array('Closed_po', 'view_po', array(), array('PO1'), 'view_po'),
    'payment index' => array($po, 'index', array(), array(), 'index_incoming'),
    'checkbx dp' => array($po, 'checkbx', array('checkbx' => 'dp'), array(), 'list_dp'),
    'checkbx pro' => array($po, 'checkbx', array('checkbx' => 'pro'), array(), 'list_pro'),
    'checkbx ret' => array($po, 'checkbx', array('checkbx' => 'ret'), array(), 'list_ret'),
    'checkbx inc' => array($po, 'checkbx', array('checkbx' => 'inc'), array(), 'list_inc'),
    'req_app dp material' => array($po, 'req_app', array('no_po' => 'S/1', 'id_top' => '1', 'tipe' => 'dp'), array(), 'add'),
    'req_app dp depart' => array($po, 'req_app', array('no_po' => 'S/1', 'id_top' => '1', 'tipe' => 'dp'), array(), 'add', array('tipe' => 'pr depart')),
    'req_app pro asset' => array($po, 'req_app', array('no_po' => 'S/1', 'id_top' => '1', 'tipe' => 'pro'), array(), 'add_pro', array('tipe' => 'pr asset')),
    'req_app ret' => array($po, 'req_app', array('no_po' => 'S/1', 'id_top' => '1', 'tipe' => 'ret'), array(), 'add_ret'),
    'req_inc material' => array($po, 'req_inc_app', array('no_po' => 'TR1', 'tipe_incoming' => 'incoming material'), array(), 'add_inc'),
    'req_inc stok' => array($po, 'req_inc_app', array('no_po' => 'TR1', 'tipe_incoming' => 'incoming stok'), array(), 'add_inc'),
    'view dp' => array($po, 'view', array('id' => '1', 'tipe' => 'dp'), array(), 'view'),
    'view pro' => array($po, 'view', array('id' => '1', 'tipe' => 'pro'), array(), 'view_pro'),
    'view ret' => array($po, 'view', array('id' => '1', 'tipe' => 'ret'), array(), 'view_ret'),
    'view_inc' => array($po, 'view_inc', array('id' => '1'), array(), 'view_inc'),
    'check_list_inc' => array($po, 'check_list_inc', array(), array(), 'check_list_inc'),
    'checkCheckedInv' => array($po, 'checkCheckedInv', array(), array(), null),
);
foreach ($cases_ as $label => $c) {
    list($class, $method, $post, $args, $view) = $c;
    $options = array('row' => $c[5] ?? array());
    list($event, $out, $error, $ci) = runP8($class, $method, $options, $post, $args);
    check($error === null && $event['status'] === 1, $label . ' success' . ($error ? ': ' . $error->getMessage() . ' @' . $error->getLine() : ''));
    check($ci->auth->restricted === array($class === 'Closed_po' ? 'Closed_PO.View' : 'Purchase_Order.View'), $label . ' needs View');
    check($view === null ? $out === '1' : $ci->template->rendered === array($view), $label . ' renders ' . $view);

    list($event, , $error, $ci) = runP8($class, $method, array('deny' => true), $post, $args);
    check($error instanceof P8Denied && data($event)['reason'] === 'permission_denied' && $ci->db->reads === 0, $label . ' denied');
    list($event, , $error) = runP8($class, $method, array('query_error' => true), $post, $args);
    check($error !== null && $event['status'] === 0, $label . ' query error logged and rethrown');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list(, , $error) = runP8($class, $method, $options + array($fault => true), $post, $args);
        check($error === null, $label . ' survives ' . $fault);
    }
}
// check_list_inc tanpa invoice tersimpan: cabang hitung ulang tetap jalan.
list($event, , $error) = runP8($po, 'check_list_inc', array('no_invoice' => true));
check($error === null && $event['status'] === 1, 'check_list_inc without invoice');

// Data tidak ada = 404.
foreach (array('closed view_po', 'req_app dp material', 'req_inc material', 'req_inc stok', 'view dp', 'view_inc') as $label) {
    list($class, $method, $post, $args) = $cases_[$label];
    list($event, , , $ci) = runP8($class, $method, array('missing' => true), $post, $args);
    check(data($event)['reason'] === 'not_found' && $ci->template->rendered === array(), $label . ' not found');
}
// Input tidak valid = 400 tanpa query.
$bad = array(
    array('Closed_po', 'view_po', array(), array("x' OR '1")),
    array($po, 'checkbx', array(), array()),
    array($po, 'req_app', array('no_po' => 'S/1', 'id_top' => '1', 'tipe' => 'zz'), array()),
    array($po, 'req_app', array('no_po' => array('a'), 'id_top' => '1', 'tipe' => 'dp'), array()),
    array($po, 'req_inc_app', array('no_po' => 'x" OR "1', 'tipe_incoming' => 'incoming material'), array()),
    array($po, 'req_inc_app', array('no_po' => "x' OR '1", 'tipe_incoming' => 'incoming stok'), array()),
    array($po, 'req_inc_app', array('no_po' => 'TR1'), array()),
    array($po, 'view', array('id' => '', 'tipe' => 'dp'), array()),
    array($po, 'view', array('id' => '1', 'tipe' => 'zz'), array()),
    array($po, 'view_inc', array(), array()),
);
foreach ($bad as $i => $b) {
    list($event, , , $ci) = runP8($b[0], $b[1], array(), $b[2], $b[3]);
    check(data($event)['reason'] === 'invalid_input' && $ci->db->reads === 0, $b[1] . ' rejects variant ' . $i);
}

echo 'PASS batch 13 (closed_po + purchase_order_payment): ' . $cases . " controller/recorder scenarios\n";
