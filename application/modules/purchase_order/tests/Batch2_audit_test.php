<?php
// Audit Trail Fase 8 batch 2 (purchase_order, 10 endpoint baca): viewBentuk, addPenawaran, addPurchaseOrder, proses, view_po,
// add_top_po, close_po_modal, PrintHeader1, PrintHeader, PrintH. Controller dan recorder asli; DB, auth, view, model, PDF fixture.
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
        $row = array('id' => 1, 'tipe_pr' => '', 'no_po' => 'PO1', 'no_pr' => 'PR1', 'id_dept' => '1', 'nama' => 'PRIVATE', 'kode_trans' => 'T1', 'nm_supplier' => 'PRIVATE', 'no_surat' => 'PRIVATE', 'name' => 'PRIVATE');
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
class P8Load { function library($name, $config = null) {} function view($view, $data = array()) { echo 'VIEW:' . $view; } }
class P8Input { function post($key = null) { return array_key_exists('post', $GLOBALS['scenario']) ? $GLOBALS['scenario']['post'] : 'PO1'; } }
class P8Bentuk { function getDimensi($id) { return array(); } }
// Stub PDF: controller me-require berkas ini relatif terhadap working directory.
class HTML2PDF { public $pdf; function __construct() { $this->pdf = $this; } function SetDisplayMode($m) {} function WriteHTML($h) { $GLOBALS['html'] = $h; } function Output($n, $d) { echo 'PDF:' . $GLOBALS['html']; } }
$pdfRoot = sys_get_temp_dir() . '/p8b2_' . getmypid();
mkdir($pdfRoot . '/assets/html2pdf/html2pdf', 0777, true);
file_put_contents($pdfRoot . '/assets/html2pdf/html2pdf/html2pdf.class.php', '<?php');
chdir($pdfRoot);
register_shutdown_function(function () use ($pdfRoot) {
    chdir(sys_get_temp_dir());
    @unlink($pdfRoot . '/assets/html2pdf/html2pdf/html2pdf.class.php');
    foreach (array('/assets/html2pdf/html2pdf', '/assets/html2pdf', '/assets', '') as $d) @rmdir($pdfRoot . $d);
});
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
    function getHeaderPenawaran($id) { $this->guard(); return empty($GLOBALS['scenario']['missing']) ? array((object)array('no_penawaran' => 'N1')) : array(); }
    function PrintDetail($id) { $this->guard(); return array(); }
    function cariPurchaserequest($filter = null) { $this->guard(); return array((object)array(), (object)array(), (object)array()); }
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
    $ci->template = new P8Template; $ci->output = new P8Output; $ci->input = new P8Input;
    if (empty($options['no_bentuk'])) $ci->Bentuk_model = new P8Bentuk;
    $_GET = array(); if (!array_key_exists('param', $options)) $_GET['param'] = 'SO1;SO2'; elseif ($options['param'] !== null) $_GET['param'] = $options['param']; $ci->Pr_model = new P8PrModel; $ci->module_audit_recorder = new Module_audit_recorder;
    $hris = $class->getProperty('hris'); if (PHP_VERSION_ID < 80100) $hris->setAccessible(true); $hris->setValue($ci, new P8Db);
    $level = ob_get_level(); ob_start(); $error = null;
    try { call_user_func_array(array($ci, $method), $args); } catch (Throwable $e) { $error = $e; }
    check(ob_get_level() === $level + 1, $method . ': output buffer left open');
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

// [method, argumen, keluaran, izin, query_error memengaruhi, respons AJAX]
$v = 'Purchase_Order.View'; $m = 'Purchase_Order.Manage';
$json = '{"list_top_group":"<option value=\\"1\\">PRIVATE<\\/option><option value=\\"1\\">PRIVATE<\\/option>"}';
$pages = array(
    array('viewBentuk', array('1'), 'VIEW:view_bentuk', $v), array('addPenawaran', array('N1'), 'VIEW:AddPenawaran', $v),
    array('addPurchaseOrder', array(), 'VIEW:index_pr', $v), array('proses', array(), 'VIEW:add_purchaseorder', $v),
    array('view_po', array('PO1'), 'VIEW:view', $v), array('add_top_po', array(), $json, $v),
    array('close_po_modal', array(), 'VIEW:close_po_modal', $v), array('PrintHeader1', array('PO1'), 'VIEW:PrintHeader', $m),
    array('PrintHeader', array('PO1'), 'PDF:VIEW:PrintHeader', $m), array('PrintH', array(), 'PDF:VIEW:print', $m),
);
foreach ($pages as $p) {
    list($method, $args, $expected, $permission) = $p;
    list($event, $out, $error) = runP8($method, array(), $args);
    check($error === null, $method . ' error ' . ($error ? $error->getMessage() : ''));
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && $out === $expected, $method . ' output ' . $out);
    check($restricted === array($permission), $method . ' needs ' . $permission . ', got ' . implode(',', $restricted));
    list($event, $out, $error, $ci) = runP8($method, array('deny' => true), $args);
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P8Denied && $out === '', $method . ' denied');
    check($ci->db->calls === 0, $method . ' denied: no DB access');
    list($event, $out, $error) = runP8($method, array('query_error' => true), $args);
    check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $out === '', $method . ' query failure audited and rethrown');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list($event, $out, $error) = runP8($method, array($fault => true), $args);
        check($event['status'] === 1 && $out === $expected && $error === null, $method . ' survives ' . $fault);
    }
}
list($event) = runP8('addPurchaseOrder'); check(data($event)['row_count'] === 3, 'addPurchaseOrder row_count');
list($event) = runP8('proses'); check(data($event)['row_count'] === 2, 'proses row_count');
list($event) = runP8('view_po', array(), array('PO1')); check(data($event)['id'] === 'PO1', 'view_po carries id');

// Bentuk_model tidak dimuat controller (kondisi asli): gagal dan tercatat.
list($event, $out, $error) = runP8('viewBentuk', array('no_bentuk' => true), array('1'));
check($event['status'] === 0 && data($event)['outcome'] === 'failed' && $error !== null, 'viewBentuk without model is audited');

foreach (array(array('view_po', array('PO9')), array('close_po_modal', array()), array('PrintHeader1', array('X')), array('PrintHeader', array('X')), array('PrintH', array())) as $c) {
    list($event, $out, $error, $ci) = runP8($c[0], array('missing' => true), $c[1]);
    check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $out === '' && rejected($ci, $error, 404), $c[0] . ' not found');
}
$bad = "X' OR '1'='1";
foreach (array(array('view_po', array($bad), array()), array('PrintH', array(), array('segment' => $bad)), array('PrintHeader', array('X'), array('segment' => $bad)),
    array('PrintHeader1', array('X'), array('segment' => $bad)), array('proses', array(), array('param' => $bad)),
    array('proses', array(), array('param' => null)), array('proses', array(), array('param' => array('a')))) as $c) {
    list($event, $out, $error, $ci) = runP8($c[0], $c[2], $c[1]);
    check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && rejected($ci, $error, 400), $c[0] . ' rejects bad input');
    check($ci->db->calls === 0 && !isset(data($event)['id']), $c[0] . ' no SQL, id not logged');
}

echo 'PASS purchase_order batch 2: ' . $cases . " controller/recorder scenarios\n";
