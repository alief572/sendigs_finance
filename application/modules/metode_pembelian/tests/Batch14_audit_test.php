<?php
// Audit Trail Fase 7 batch 14 (metode_pembelian, 10 endpoint): request_payment, request_payment_save, print_request, close_po, save_close_po,
// approval_non_po, server_side_app_non_po, app_non_po (GET/POST), get_add_non_po, expense_non_po (GET/POST).
// Bagian 1a: wrapper endpoint model (model palsu). Bagian 1b: halaman/penulis di controller (controller + recorder asli, DB fixture). Bagian 2: model non PO asli.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBACC', 'acc_db');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array(); $history = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $d = $GLOBALS['scenario']['deny'] ?? null; return !$d || ($d !== true && $d !== $permission); }
function base_url($path = '') { return '/' . $path; }
function site_url($path = '') { return '/' . $path; }
function show_error($message, $status = 500) { throw new MpExit('show_error:' . $status); }
function history($message = '') { $GLOBALS['history'][] = $message; }
function getAcccesmenu($c) { return empty($GLOBALS['scenario']['no_read']) ? array('update' => '1', 'read' => '1', 'approve' => '1') : array('update' => '0', 'read' => '0', 'approve' => '0'); }
function redirect($uri = '') { throw new MpExit('redirect:' . $uri); }
function get_name($t, $f, $w, $v) { return 'Nm<' . $v . '>'; }
function color_status_purchase($s) { return array('color' => '#000', 'status' => 'AJU<'); }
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
class MpExit extends RuntimeException {}
class MpResult
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result_array() { return $this->rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function row() { return $this->rows ? (object)$this->rows[0] : null; }
    function row_array() { return $this->rows[0] ?? array(); }
    function num_rows() { return count($this->rows); }
}
class MpDb
{
    public $calls = array(); public $writes = array(); public $binds = array(); public $sqls = array(); public $where = array(); private $table = ''; private $pendingIn = null;
    function __call($name, $args)
    {
        if ($name === 'from') $this->table = explode(' ', $args[0])[0];
        if ($name === 'where_in') { $this->where[] = array('where_in', $args); if ($args[0] === 'id') $this->pendingIn = array_map('strval', $args[1]); }
        if ($name === 'where') $this->where[] = array('where', $args);
        return $this;
    }
    private function rows($key)
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        foreach (($scenario['tables'] ?? array()) as $needle => $rows) { if (stripos($key, $needle) !== false) return $rows; }
        if (!empty($scenario['missing'])) return array();
        $d = array(
            'tran_rfq_header' => array(array('id' => 1, 'no_rfq' => 'RFQ-1', 'nm_supplier' => 'Sup<b>', 'category' => 'asset', 'updated_by' => 'usr<i>', 'updated_date' => '2026-12-01 10:00:00', 'created_by' => 'cr<u>', 'created_date' => '2026-12-01', 'sts_ajuan' => 'OPN', 'sts_process' => 'N', 'id_supplier' => 'S1')),
            'tran_rfq_detail' => array(array('id' => 10, 'nm_barang' => 'mat<s>', 'qty' => '5', 'price_ref' => '100', 'price_ref_sup' => '90', 'tgl_dibutuhkan' => '2026-12-05', 'id_barang' => 'B1', 'no_rfq' => 'RFQ-1', 'no_pr' => 'PR<1>', 'id_supplier' => 'S1', 'nm_supplier' => 'Sup<b>')),
            'tran_pr_detail' => array(array('id' => 12, 'no_pr' => 'PR1', 'no_rfq' => 'RFQ-1')),
            'currency' => array(array('kode' => 'IDR')),
            'groups' => array(array('id' => 1, 'name' => 'g')), 'warehouse' => array(array('id' => 1)),
        );
        foreach ($d as $needle => $rows) { if (stripos($key, $needle) !== false) return $rows; }
        return array(array('x' => 1));
    }
    function query($sql, $binds = false) { $this->calls[] = 'query'; $this->sqls[] = $sql; if (is_array($binds)) $this->binds[] = $binds; return new MpResult($this->rows($sql)); }
    function get_where($table, $where = array()) { $this->calls[] = 'get_where:' . $table; $this->where[] = array($table, $where); return new MpResult($this->rows($table)); }
    function get($table = null)
    {
        $this->calls[] = 'get:' . $this->table; $rows = $this->rows($this->table);
        if ($this->pendingIn !== null) { $ids = $this->pendingIn; $rows = array_values(array_filter($rows, function ($r) use ($ids) { return isset($r['id']) && in_array((string)$r['id'], $ids, true); })); $this->pendingIn = null; }
        return new MpResult($rows);
    }
    private function write($kind, $table, $data, $where = null)
    {
        $this->calls[] = $kind . ':' . $table; $this->writes[] = array($kind, $table, $data, $where);
        $f = $GLOBALS['scenario'][$kind . '_fail'] ?? null;
        return $f === null ? true : $f !== $table;
    }
    function insert($t, $d) { return $this->write('insert', $t, $d); }
    function insert_batch($t, $d) { $r = $this->write('insert_batch', $t, $d); return $r ? count($d) : false; }
    function update($t, $d, $w = null) { return $this->write('update', $t, $d, $w); }
    function update_batch($t, $d, $k) { $r = $this->write('update_batch', $t, $d, $k); return $r ? count($d) : false; }
    function delete($t, $w = null) { return $this->write('delete', $t, null, $w); }
    function insert_id() { return 99; }
    function trans_begin() { $this->calls[] = 'begin'; return empty($GLOBALS['scenario']['begin_fail']); }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { $this->calls[] = 'commit'; return empty($GLOBALS['scenario']['commit_fail']); }
    function trans_rollback() { $this->calls[] = 'rollback'; return true; }
    function escape($v) { return "'" . addslashes((string)$v) . "'"; }
    function escape_like_str($s) { return str_replace(array('%', '_', "'"), array('\\%', '\\_', "\\'"), (string)$s); }
}
class MpAuth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new MpDenied('Denied'); } function user_id() { return 7; } function user_name() { return 'tester'; } }
class MpOutput { public $status = 200; function set_status_header($code) { $this->status = $code; return $this; } }
class MpInput
{
    function post($key = null) { $p = $GLOBALS['scenario']['post'] ?? array(); if ($key === null) return $p ?: false; return $p[$key] ?? null; }
    function ip_address() { return '127.0.0.1'; }
}
class MpUri { function segment($n) { return $GLOBALS['scenario']['segments'][$n] ?? ($n === 1 ? 'metode_pembelian' : ($n === 2 ? 'rfq' : null)); } }
class MpSession { public $userdata = array('ORI_User' => array('username' => 'tester')); function userdata($key = null) { return array('username' => 'tester'); } function set_flashdata($k, $v) {} }
class MpLoad { function library($name, $config = null) {} function helper($name) {} function model($name) {} function view($v, $d = array()) { echo 'VIEW:' . $v; } }
class MpTemplate { function title($t) {} function set($k, $v = null) { return $this; } function render($view) { echo 'VIEW:' . $view; } }
class MpJurnal { function get_Nomor_Jurnal_Sales($cabang = '', $tgl = '') { return 'JV-' . $cabang . '-0001'; } }
class MpAll
{
    function getpph() { return (object)array('info' => '2'); }
    function Getcomboparamcoa($t) { return array(); }
    function GetCoaCombo() { return array(); }
    function GenerateAutoNumber_YM($k) { return empty($GLOBALS['scenario']['no_number']) ? 'REQ-0001' : false; }
}
class MpMaster { function getArray($table, $where, $k, $v) { return array(); } }
class MpFakeModel
{
    private function run($echo)
    {
        global $scenario;
        if (!empty($scenario['model_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['model_undefined'])) throw new Error('Call to undefined function getAcccesmenu()');
        echo $echo;
        return $scenario['meta'] ?? array('row_count' => 3, 'id' => 'RFQ-1');
    }
    function approval_non_po() { return $this->run('PAGE_APPNONPO'); }
    function get_data_json_app_non_po() { $m = $this->run(json_encode(array('draw' => 1))); return $m['row_count']; }
    function app_non_po() { return $this->run('PAGE_APP'); }
    function app_non_po_save() { return $this->run('{"status":1}'); }
    function get_add_non_po() { return $this->run('ADD_NON_PO'); }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('MP_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Metode_pembelian.php';
require getenv('MP_MODEL') ?: dirname(__DIR__) . '/models/Metode_pembelian_model.php';

function runMp($method, $options = array(), $request = array())
{
    global $ci, $scenario, $events, $cases, $restricted, $history;
    $scenario = $options; $events = array(); $cases++; $restricted = array(); $_REQUEST = $request; $history = array();
    $ci = (new ReflectionClass('Metode_pembelian'))->newInstanceWithoutConstructor();
    $ci->db = new MpDb; $ci->auth = new MpAuth; $ci->load = new MpLoad; $ci->output = new MpOutput; $ci->input = new MpInput; $ci->template = new MpTemplate;
    $ci->uri = new MpUri; $ci->session = new MpSession; $ci->master_model = new MpMaster; $ci->Jurnal_model = new MpJurnal; $ci->All_model = new MpAll;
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
function jr($out) { return json_decode($out, true); }
function kinds($ci) { return array_map(function ($w) { return $w[0] . ':' . $w[1]; }, $ci->db->writes); }

$INJ = "x' OR '1'='1";
function jfail($out) { $j = jr($out); return isset($j['status']) ? $j['status'] === 0 : (isset($j['save']) && $j['save'] === false); }

// ===== Bagian 1a: wrapper endpoint yang dikerjakan model =====
$dt = array('draw' => '1', 'start' => '0', 'length' => '10', 'order' => array(array('column' => '1', 'dir' => 'desc')), 'search' => array('value' => 'a'), 'category' => 'rutin', 'tanda' => 'approval');
// [method, izin, keluaran, opsi, request, tipe]
$cases_m = array(
    array('approval_non_po', 'View', 'PAGE_APPNONPO', array(), array(), 'page'),
    array('server_side_app_non_po', 'View', '{"draw":1}', array(), $dt, 'dt'),
    array('app_non_po', 'View', 'PAGE_APP', array(), array(), 'page'),
    array('app_non_po', 'Manage', '{"status":1}', array('post' => array('a' => '1')), array(), 'write'),
    array('get_add_non_po', 'View', 'ADD_NON_PO', array(), array(), 'ajax'),
);
foreach ($cases_m as $c) {
    list($method, $perm, $expected, $opts, $req, $kind) = $c; $perm = 'Metode_Pembelian.' . $perm;
    list($event, $out, $error, $ci) = runMp($method, $opts, $req);
    check($event['status'] === 1 && $out === $expected && $error === null && $restricted === array($perm), $method . ' ok: ' . $out . ' / ' . ($error ? $error->getMessage() : '') . ' / needs ' . implode(',', $restricted));
    check(data($event)['outcome'] === ($kind === 'write' ? 'committed' : 'rendered'), $method . ' outcome');
    list($event, $out, $error, $ci) = runMp($method, $opts + array('deny' => true), $req); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof MpDenied && $out === '', $method . ' denied before any work');
    list($event, $out, $error) = runMp($method, $opts + array('model_error' => true), $req); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $out === '', $method . ' failure audited and rethrown');
    list($event, $out, $error) = runMp($method, $opts + array('model_undefined' => true), $req); check($event['status'] === 0 && data($event)['reason'] === 'exception' && $error instanceof Error, $method . ' Error audited as exception');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, $opts + array($fault => true), $req); check($event['status'] === 1 && $out === $expected && $error === null, $method . ' survives ' . $fault); }
    if ($kind === 'write') {
        foreach (array('invalid_input' => 'rejected', 'not_found' => 'rejected', 'locked' => 'rejected', 'commit_failed' => 'failed') as $reason => $outcome) {
            list($event, $out) = runMp($method, $opts + array('meta' => array('reason' => $reason)), $req); check($event['status'] === 0 && data($event)['reason'] === $reason && data($event)['outcome'] === $outcome && $out === $expected, $method . ' ' . $reason . ' is audited as ' . $outcome);
        }
    } elseif ($kind !== 'dt') {
        list($event, $out, $error, $ci) = runMp($method, $opts + array('meta' => array('reason' => 'invalid_input')), $req);
        check($event['status'] === 0 && ($kind === 'page' ? $error instanceof MpExit && $error->getMessage() === 'show_error:400' : $ci->output->status === 400), $method . ' invalid input is a 400');
        list($event, $out, $error, $ci) = runMp($method, $opts + array('meta' => array('reason' => 'not_found')), $req);
        check($event['status'] === 0 && ($kind === 'page' ? $error instanceof MpExit && $error->getMessage() === 'show_error:404' : $ci->output->status === 404), $method . ' not found is a 404');
    }
}
foreach (array('approval_non_po', 'app_non_po') as $m) {
    list($event, $out, $error) = runMp($m, array('meta' => array('reason' => 'access_denied')));
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && data($event)['outcome'] === 'denied' && $error instanceof MpExit && $error->getMessage() === 'redirect:/dashboard', $m . ' menu access denied is audited and redirected');
}
foreach (array('0', 'asset', 'rutin', 'non rutin') as $cat) { list($event) = runMp('server_side_app_non_po', array(), array('category' => $cat) + $dt); check($event['status'] === 1 && data($event)['row_count'] === 3, 'server_side_app_non_po accepts category ' . $cat); }
foreach (array('material', "x' OR '1'='1", 'stok', array('x')) as $badCat) { list($event, $out, $error, $ci) = runMp('server_side_app_non_po', array(), array('category' => $badCat) + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $out === '', 'server_side_app_non_po rejects category ' . json_encode($badCat)); }
foreach (array('approval', 'non_po', 'pengajuan') as $t) { list($event) = runMp('server_side_app_non_po', array(), array('tanda' => $t) + $dt); check($event['status'] === 1, 'server_side_app_non_po accepts tanda ' . $t); }
foreach (array("x' OR '1'='1", '', array('x'), str_repeat('a', 65)) as $badT) { list($event, $out, $error, $ci) = runMp('server_side_app_non_po', array(), array('tanda' => $badT) + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400, 'server_side_app_non_po rejects tanda ' . json_encode($badT)); }
foreach (array(array('order' => array(array('column' => '1', 'dir' => 'asc; DROP'))), array('start' => '0; DELETE'), array('length' => '10 UNION SELECT 1'), array('length' => '0'), array('draw' => 'x'), array('search' => 'x'), array('order' => 'x')) as $i => $override) { list($event, $out, $error, $ci) = runMp('server_side_app_non_po', array(), $override + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400, 'server_side_app_non_po invalid request #' . $i); }

// ===== Bagian 1b: halaman dan penulis di controller =====
$topRow = function ($over = array()) { return $over + array('id' => 5, 'no_po' => 'PO-1', 'group_top' => 'progress', 'proses_inv' => '0', 'invoice_no' => 'INV-1'); };
$poRow = function ($over = array()) { return $over + array('no_po' => 'PO-1', 'id_supplier' => 'S1', 'status' => 'WAITING IN', 'status1' => 'Y', 'status2' => 'Y', 'status_po' => '', 'tax' => '11', 'data_bank' => 'BCA', 'nm_supplier' => 'Sup'); };
$podRows = array(array('id' => 10, 'status_pay' => ''), array('id' => 11, 'status_pay' => null));
$reqRow = array(array('id' => 7, 'id_top' => 5, 'status' => '0', 'no_request' => 'REQ-OLD'));
$rpTables = function ($top = null, $po = null, $pod = null, $req = null) use ($topRow, $poRow, $podRows, $reqRow) {
    return array('billing_top' => array($top === null ? $topRow() : $top), 'tran_po_header' => array($po === null ? $poRow() : $po), 'tran_po_detail' => $pod === null ? $podRows : $pod, 'list_help' => array(array('data2' => 'x', 'name' => 'progress')), 'purchase_order_request_payment_nm' => $req === null ? $reqRow : $req);
};

// GET: [method, segmen, view, tipe, daftar nilai tidak valid]
$gets = array(
    array('request_payment', '5', 'VIEW:Metode_pembelian/form_request', array(null, '', 'x', '1;2', '1234567890123', $INJ)),
    array('print_request', '5', 'VIEW:Metode_pembelian/print_request', array(null, '', 'x', '1;2', '1234567890123', $INJ)),
    array('close_po', 'PO-1', 'VIEW:Metode_pembelian/close_po', array(null, '', $INJ, str_repeat('a', 65))),
);
foreach ($gets as $g) {
    list($method, $seg, $view, $bads) = $g; $sc = array('segments' => array(3 => $seg), 'tables' => $rpTables());
    list($event, $out, $error, $ci) = runMp($method, $sc);
    check($event['status'] === 1 && $out === $view && $error === null && $restricted === array('Metode_Pembelian.View') && data($event)['outcome'] === 'rendered' && data($event)['id'] === $seg && count($ci->db->writes) === 0, $method . ' renders and needs View: ' . $out . ' / ' . ($error ? $error->getMessage() : ''));
    check(in_array(array($seg), $ci->db->binds, true), $method . ' binds the key in its queries');
    foreach ($bads as $bad) { list($event, $out, $error, $ci) = runMp($method, array('segments' => array(3 => $bad), 'tables' => $rpTables())); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $error instanceof MpExit && $error->getMessage() === 'show_error:400' && $ci->db->calls === array() && $out === '', $method . ' rejects ' . json_encode($bad)); }
    list($event, $out, $error, $ci) = runMp($method, array('segments' => array(3 => $seg), 'tables' => array('billing_top' => array(), 'tran_po_header' => array(), 'purchase_order_request_payment_nm' => array()))); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $error instanceof MpExit && $error->getMessage() === 'show_error:404' && $out === '', $method . ' unknown row is a 404');
    list($event, $out, $error, $ci) = runMp($method, $sc + array('deny' => true)); check($event['status'] === 0 && $error instanceof MpDenied && $out === '' && $ci->db->calls === array(), $method . ' denied before any work');
    list($event, , $error) = runMp($method, $sc + array('query_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, $method . ' query failure');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, $sc + array($fault => true)); check($event['status'] === 1 && $out === $view && $error === null, $method . ' survives ' . $fault); }
}
list($event, $out, $error, $ci) = runMp('request_payment', array('segments' => array(3 => '5'), 'tables' => array('billing_top' => array($topRow()), 'tran_po_header' => array())));
check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $out === '', 'request_payment for a TOP row whose PO is missing is a 404');

// expense_non_po (GET).
$npHeader = array(array('no_non_po' => 'NP-1', 'app_status' => 'Y'));
$npDetail = array(array('id' => 30, 'no_non_po' => 'NP-1'), array('id' => 31, 'no_non_po' => 'NP-1'));
$npTables = function ($status = 'Y') use ($npDetail) { return array('tran_non_po_header' => array(array('no_non_po' => 'NP-1', 'app_status' => $status)), 'tran_non_po_detail' => $npDetail); };
list($event, $out, $error, $ci) = runMp('expense_non_po', array('segments' => array(3 => 'NP-1'), 'tables' => $npTables()));
check($event['status'] === 1 && $out === 'VIEW:Metode_pembelian/expense_non_po' && $restricted === array('Metode_Pembelian.View') && data($event)['id'] === 'NP-1' && data($event)['row_count'] === 2 && in_array(array('NP-1'), $ci->db->binds, true), 'expense_non_po (GET) renders and binds the number: ' . $out . ' / ' . ($error ? $error->getMessage() : ''));
list($event, $out) = runMp('expense_non_po', array('segments' => array(3 => 'NP-1', 4 => 'view', 5 => 'NP-1'), 'tables' => $npTables())); check($event['status'] === 1, 'expense_non_po (GET) accepts the view/approve segment');
foreach (array(array(3 => null), array(3 => ''), array(3 => $INJ), array(3 => 'NP-1', 4 => 'x'), array(3 => 'NP-1', 4 => 'view', 5 => $INJ)) as $segs) { list($event, $out, $error, $ci) = runMp('expense_non_po', array('segments' => $segs, 'tables' => $npTables())); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $error instanceof MpExit && $error->getMessage() === 'show_error:400' && $ci->db->calls === array(), 'expense_non_po (GET) rejects ' . json_encode($segs)); }
list($event, $out, $error, $ci) = runMp('expense_non_po', array('segments' => array(3 => 'NP-1'), 'no_read' => true, 'tables' => $npTables())); check($event['status'] === 0 && data($event)['outcome'] === 'denied' && $error instanceof MpExit && $error->getMessage() === 'redirect:/dashboard' && $ci->db->calls === array(), 'expense_non_po (GET) without menu read access is audited and redirected');
list($event, $out, $error) = runMp('expense_non_po', array('segments' => array(3 => 'NP-1'), 'tables' => array('tran_non_po_header' => array()))); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $error instanceof MpExit && $error->getMessage() === 'show_error:404', 'expense_non_po (GET) unknown number is a 404');
list($event, $out, $error, $ci) = runMp('expense_non_po', array('segments' => array(3 => 'NP-1'), 'deny' => true)); check($event['status'] === 0 && $error instanceof MpDenied && $ci->db->calls === array(), 'expense_non_po (GET) denied before any work');

function writeSuite($method, $perm, $post, $bads, $expectedWrites, $okJson, $okHistory, $extraScenario = array(), $missingTable = null, $lockedTables = null)
{
    global $restricted, $history;
    list($event, $out, $error, $ci) = runMp($method, array('post' => $post) + $extraScenario);
    check($event['status'] === 1 && data($event)['outcome'] === 'committed' && $error === null && jr($out) === $okJson, $method . ' ok: ' . $out . ' / ' . ($error ? $error->getMessage() : ''));
    check(kinds($ci) === $expectedWrites && $restricted === array($perm) && $history === array($okHistory), $method . ' writes ' . implode(',', kinds($ci)) . ' / history ' . json_encode($history));
    $calls = $ci->db->calls; $b = array_search('begin', $calls, true); $c = array_search('commit', $calls, true);
    check($b !== false && $c !== false && $b < $c && (count($calls) - 1) === $c, $method . ' commits last: ' . implode(',', $calls));
    list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'deny' => true) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof MpDenied && $out === '' && count($ci->db->writes) === 0 && $restricted === array($perm), $method . ' denied needs ' . $perm);
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, array('post' => $post, $fault => true) + $extraScenario); check($event['status'] === 1 && $error === null, $method . ' survives ' . $fault); }
    foreach ($bads as $i => $bad) { list($event, $out, $error, $ci) = runMp($method, array('post' => $bad + array('zz' => 1)) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $error === null && !in_array('begin', $ci->db->calls, true) && count($ci->db->writes) === 0 && jfail($out), $method . ' invalid #' . $i . ' ' . json_encode($bad) . ' -> ' . $out); }
    if ($missingTable !== null) { list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'tables' => array($missingTable => array())) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && count($ci->db->writes) === 0 && !in_array('begin', $ci->db->calls, true), $method . ' without ' . $missingTable . ' writes nothing'); }
    if ($lockedTables !== null) { foreach ($lockedTables as $i => $locked) { list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'tables' => $locked) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'locked' && count($ci->db->writes) === 0 && jfail($out), $method . ' refuses a locked state #' . $i); } }
    foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
        list($event, $out, $error, $ci) = runMp($method, array('post' => $post, $fault => true) + $extraScenario);
        check($event['status'] === 0 && data($event)['reason'] === $reason && $error === null && jfail($out) && $history === array(), $method . ' failure ' . $fault . ' -> ' . $out);
        if ($fault === 'begin_fail') check(count($ci->db->writes) === 0, $method . ' no write when begin fails'); else check(in_array('rollback', $ci->db->calls, true), $method . ' rolls back on ' . $fault);
    }
    list($event, , $error) = runMp($method, array('post' => $post, 'query_error' => true) + $extraScenario); check($event['status'] === 0 && $error !== null, $method . ' query failure is audited and rethrown');
}

// request_payment_save.
$rq = array('id_req' => '', 'id_top' => '5', 'no_po' => 'PO-1', 'id_supplier' => 'S1', 'request_date' => '2026-12-10', 'nilai_po' => '1,000', 'nilai_ppn' => '100', 'nilai_total' => '1,100', 'total_bayar' => '0', 'po_belum_dibayar' => '1000', 'sisa_dp' => '0', 'tipe' => 'progress', 'curs_header' => 'IDR', 'no_invoice' => 'INV-1', 'nilai_invoice' => '1,100', 'keterangan' => 'k',
    'potongan_dp' => '0', 'potongan_claim' => '0', 'keterangan_potongan' => '', 'request_payment' => '1,100', 'invoice_ppn' => '100', 'nilai_po_invoice' => '1,000', 'nilai_pph_invoice' => '0', 'coa_pph' => '', 'bank_transfer' => 'BCA 123', 'payfor' => array('10', '11'));
$rqBads = array(array(), array('id_top' => '') + $rq, array('id_top' => 'x') + $rq, array('no_po' => $INJ) + $rq, array('no_po' => '') + $rq, array('id_supplier' => $INJ) + $rq, array('request_date' => 'bad') + $rq, array('request_date' => '2026-13-45') + $rq, array('nilai_po' => 'abc') + $rq, array('request_payment' => array('1')) + $rq,
    array('curs_header' => array('IDR')) + $rq, array('keterangan' => str_repeat('a', 1001)) + $rq, array('payfor' => 'x') + $rq, array('payfor' => array('x')) + $rq, array('payfor' => array(array('1'))) + $rq, array('id_req' => 'x') + $rq);
writeSuite('request_payment_save', 'Metode_Pembelian.Add', $rq, $rqBads, array('insert:purchase_order_request_payment_nm', 'update:billing_top', 'update:tran_po_detail', 'update:tran_po_detail'),
    array('pesan' => 'Save data success. Thanks ...', 'status' => 1, 'id_request' => 'REQ-0001'), 'Add Request payment PO : PO-1',
    array('tables' => $rpTables()), 'billing_top', array($rpTables($topRow(array('proses_inv' => '1'))), $rpTables(null, $poRow(array('status' => 'DELETED')))));
list(, , , $ci) = runMp('request_payment_save', array('post' => $rq, 'tables' => $rpTables()));
$w = $ci->db->writes; $h = $w[0][2];
check($h['no_request'] === 'REQ-0001' && $h['id_top'] === '5' && $h['no_po'] === 'PO-1' && $h['id_supplier'] === 'S1' && $h['status'] === '0' && $h['nilai_po'] === '1000' && $h['request_payment'] === '1100' && $h['no_invoice'] === 'INV-1' && $h['bank_transfer'] === 'BCA 123' && $h['created_by'] === 'tester' && $h['request_date'] === '2026-12-10', 'request_payment_save inserts the request header (numbers cleaned): ' . json_encode($h));
check($w[1][2] === array('proses_inv' => '1', 'id_penagihan' => 99) && in_array(array('where', array('id', '5')), $ci->db->where, true) && $w[2][2] === array('status_pay' => 'REQ-0001') && in_array(array('where', array('id', '10')), $ci->db->where, true) && in_array(array('where', array('id', '11')), $ci->db->where, true), 'request_payment_save marks the TOP row as requested and the paid items with the request number');
list($event, , , $ci) = runMp('request_payment_save', array('post' => array('payfor' => array()) + $rq, 'tables' => $rpTables())); check($event['status'] === 1 && kinds($ci) === array('insert:purchase_order_request_payment_nm', 'update:billing_top'), 'request_payment_save without paid items only requests the TOP row');
list($event, , , $ci) = runMp('request_payment_save', array('post' => array('payfor' => array('10', '')) + $rq, 'tables' => $rpTables())); check($event['status'] === 1 && count(array_filter(kinds($ci), function ($k) { return $k === 'update:tran_po_detail'; })) === 1, 'request_payment_save ignores empty paid-item entries');
list($event, , , $ci) = runMp('request_payment_save', array('post' => $rq, 'no_number' => true, 'tables' => $rpTables())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && count($ci->db->writes) === 0 && $GLOBALS['history'] === array(), 'request_payment_save fails without writing when no request number can be generated');
list($event, , , $ci) = runMp('request_payment_save', array('post' => array('no_po' => 'PO-2') + $rq, 'tables' => $rpTables())); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'request_payment_save refuses a PO number that is not the one of the TOP row');
list($event, , , $ci) = runMp('request_payment_save', array('post' => array('id_supplier' => 'S9') + $rq, 'tables' => $rpTables())); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'request_payment_save refuses a supplier that is not the one of the PO');
list($event, , , $ci) = runMp('request_payment_save', array('post' => $rq, 'tables' => $rpTables(null, null, array($podRows[0])))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'request_payment_save refuses paid items that do not all belong to the PO');
list($event, , , $ci) = runMp('request_payment_save', array('post' => $rq, 'tables' => $rpTables(null, null, array($podRows[0], array('id' => 11, 'status_pay' => 'REQ-OLD'))))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'request_payment_save refuses items already paid by another request');
foreach (array(array('insert_fail', 'purchase_order_request_payment_nm'), array('update_fail', 'billing_top'), array('update_fail', 'tran_po_detail')) as $f) { list($event, , , $ci) = runMp('request_payment_save', array('post' => $rq, $f[0] => $f[1], 'tables' => $rpTables())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true) && $GLOBALS['history'] === array(), 'request_payment_save rolls back when ' . $f[0] . ' ' . $f[1]); }
// edit (id_req terisi, izin Manage).
$rqe = array('id_req' => '7') + $rq;
list($event, $out, $error, $ci) = runMp('request_payment_save', array('post' => $rqe, 'tables' => $rpTables()));
check($event['status'] === 1 && $restricted === array('Metode_Pembelian.Manage') && kinds($ci) === array('update:purchase_order_request_payment_nm') && $ci->db->writes[0][2]['modified_by'] === 'tester' && !isset($ci->db->writes[0][2]['no_request']) && in_array(array('where', array('id', '7')), $ci->db->where, true) && $GLOBALS['history'] === array('Add Request payment PO : PO-1'), 'request_payment_save (edit) updates that request and needs Manage: ' . json_encode($ci->db->writes));
list($event, $out, $error, $ci) = runMp('request_payment_save', array('post' => $rqe, 'deny' => true, 'tables' => $rpTables())); check($event['status'] === 0 && $error instanceof MpDenied && $restricted === array('Metode_Pembelian.Manage') && count($ci->db->writes) === 0, 'request_payment_save (edit) denied needs Manage');
foreach (array(array('status' => '1'), array('status' => '2')) as $over) { list($event, , , $ci) = runMp('request_payment_save', array('post' => $rqe, 'tables' => $rpTables(null, null, null, array(array('id' => 7, 'id_top' => 5) + $over)))); check($event['status'] === 0 && data($event)['reason'] === 'locked' && count($ci->db->writes) === 0, 'request_payment_save (edit) refuses a request in state ' . json_encode($over)); }
list($event, , , $ci) = runMp('request_payment_save', array('post' => $rqe, 'tables' => $rpTables(null, null, null, array()))); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && count($ci->db->writes) === 0, 'request_payment_save (edit) unknown request');
list($event, , , $ci) = runMp('request_payment_save', array('post' => $rqe, 'tables' => $rpTables(null, null, null, array(array('id' => 7, 'id_top' => 8, 'status' => '0'))))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'request_payment_save (edit) refuses a request of another TOP row');
list($event, , , $ci) = runMp('request_payment_save', array('post' => $rqe, 'update_fail' => 'purchase_order_request_payment_nm', 'tables' => $rpTables())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true), 'request_payment_save (edit) rolls back when the update fails');

// save_close_po.
$po1 = function ($over = array()) use ($poRow) { return array('tran_po_header' => array($poRow($over))); };
$scp = array('no_po' => 'PO-1');
writeSuite('save_close_po', 'Metode_Pembelian.Manage', $scp, array(array(), array('no_po' => '') + $scp, array('no_po' => $INJ), array('no_po' => array('PO-1'))), array('update:tran_po_header'), array('save' => true), 'Close PO : PO-1',
    array('tables' => $po1(array('status' => 'IN PARSIAL', 'status1' => 'N', 'status2' => 'N'))), 'tran_po_header', array($po1(array('status' => 'COMPLETE')), $po1(array('status' => 'WAITING IN', 'status1' => 'N', 'status2' => 'N')), $po1(array('status' => 'IN PARSIAL', 'status_po' => 'CLS')), $po1(array('status' => 'DELETED'))));
list($event, , , $ci) = runMp('save_close_po', array('post' => $scp, 'tables' => $po1())); check($event['status'] === 1 && $ci->db->writes[0][2] === array('status_po' => 'CLS', 'status' => 'COMPLETE') && in_array(array('where', array('no_po', 'PO-1')), $ci->db->where, true), 'save_close_po also closes an approved WAITING IN PO and only that PO');
list($event, , , $ci) = runMp('save_close_po', array('post' => $scp, 'update_fail' => 'tran_po_header', 'tables' => $po1())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && $GLOBALS['history'] === array(), 'save_close_po rolls back when the update fails');

// expense_non_po (POST).
$ex = array('id' => 'NP-1', 'coa_lain' => '6101', 'coa_bank' => '1101', 'biaya_lain' => '1,000', 'keterangan_lain' => 'Lain', 'selisih' => '0', 'total_real' => '5,000',
    'detail' => array(1 => array('id' => '30', 'price_unit_real' => '2,500', 'total_harga_real' => '5,000', 'keterangan_real' => 'OK'), 2 => array('id' => '31', 'price_unit_real' => '0', 'total_harga_real' => '0', 'keterangan_real' => '')));
$exBads = array(array(), array('id' => $INJ) + $ex, array('id' => '') + $ex, array('detail' => null) + $ex, array('detail' => array()) + $ex, array('detail' => array(1 => 'x')) + $ex, array('detail' => array(1 => array('id' => 'x', 'price_unit_real' => '1', 'total_harga_real' => '1', 'keterangan_real' => ''))) + $ex,
    array('detail' => array(1 => array('id' => '30', 'price_unit_real' => 'abc', 'total_harga_real' => '1', 'keterangan_real' => ''))) + $ex, array('biaya_lain' => 'abc') + $ex, array('total_real' => array('1')) + $ex, array('coa_lain' => array('x')) + $ex, array('keterangan_lain' => str_repeat('a', 501)) + $ex);
writeSuite('expense_non_po', 'Metode_Pembelian.Manage', $ex, $exBads, array('update:tran_non_po_header', 'update_batch:tran_non_po_detail'), array('pesan' => 'Process data success. Thanks ...', 'status' => 1), 'Expense report po non rutin NP-1',
    array('tables' => $npTables()), 'tran_non_po_header', array($npTables('N'), $npTables('D')));
list(, , , $ci) = runMp('expense_non_po', array('post' => $ex, 'tables' => $npTables()));
$w = $ci->db->writes;
check($w[0][2]['coa_lain'] === '6101' && $w[0][2]['coa_bank'] === '1101' && $w[0][2]['biaya_lain'] === '1000' && $w[0][2]['nilai_real'] === '5000' && $w[0][2]['nilai_selisih'] === '0' && $w[0][2]['keterangan_lain'] === 'lain' && $w[0][2]['expense_by'] === 'tester' && in_array(array('where', array(array('no_non_po' => 'NP-1'))), $ci->db->where, true)
    && $w[1][3] === 'id' && count($w[1][2]) === 2 && $w[1][2][1] === array('id' => '30', 'price_pay_unit' => '2500', 'price_pay_total' => '5000', 'keterangan_real' => 'ok'), 'expense_non_po updates the header and the item payments of that number: ' . json_encode($w));
list($event, , , $ci) = runMp('expense_non_po', array('post' => $ex, 'tables' => array('tran_non_po_header' => $npTables()['tran_non_po_header'], 'tran_non_po_detail' => array($npDetail[0])))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'expense_non_po refuses item ids that do not all belong to that number');
foreach (array(array('update_fail', 'tran_non_po_header'), array('update_batch_fail', 'tran_non_po_detail')) as $f) { list($event, , , $ci) = runMp('expense_non_po', array('post' => $ex, $f[0] => $f[1], 'tables' => $npTables())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true) && $GLOBALS['history'] === array(), 'expense_non_po rolls back when ' . $f[0] . ' ' . $f[1]); }

// ===== Bagian 2: model asli (non PO) =====
function model($options = array(), $post = array(), $segments = array())
{
    global $scenario, $cases, $history; $scenario = $options + array('post' => $post, 'segments' => $segments); $history = array(); $cases++;
    $m = new Metode_pembelian_model; $m->db = new MpDb; $m->input = new MpInput; $m->uri = new MpUri; $m->auth = new MpAuth; $m->session = new MpSession; $m->load = new MpLoad;
    $m->template = new MpTemplate; $m->master_model = new MpMaster;
    $GLOBALS['ci'] = $m;
    return $m;
}
function runW($m, $method) { ob_start(); $r = $m->$method(); $out = ob_get_clean(); return array($r, $out); }
function sqlNorm($m) { return preg_replace('/\s+/', ' ', end($m->db->sqls)); }
function txCalls($m) { return implode(',', array_filter($m->db->calls, function ($c) { return preg_match('/^(begin|insert|update|delete|commit|rollback)/', $c); })); }

// query_data_json_app_non_po.
$m = model(); $m->query_data_json_app_non_po('approval', $INJ, "q'", '1', 'desc; DROP TABLE x', '5; DELETE', '10 UNION SELECT 1'); $sql = sqlNorm($m);
check(strpos($sql, "a.category='x\\' OR \\'1\\'=\\'1'") !== false && strpos($sql, "OR '1'='1") === false && strpos($sql, "a.app_status = 'N'") !== false && strpos($sql, 'ORDER BY no_non_po DESC') !== false && preg_match('/LIMIT 5 ?, ?10\s*$/', $sql) && strpos($sql, 'DROP') === false && strpos($sql, 'UNION SELECT') === false, 'query_data_json_app_non_po escapes category, whitelists order and casts limit: ' . $sql);
foreach (array('0' => 'nomor', '1' => 'no_non_po', '9' => 'no_non_po') as $col => $exp) { $m = model(); $m->query_data_json_app_non_po('non_po', '0', '', (string)$col, 'asc', '0', '10'); check(strpos(sqlNorm($m), 'ORDER BY ' . $exp . ' ASC') !== false && strpos(sqlNorm($m), "a.app_status = 'Y'") !== false, 'query_data_json_app_non_po sort column ' . $col . ' -> ' . $exp); }
$npRow = array('no_non_po' => 'NP<1>', 'category' => 'non rutin', 'nm_dept' => 'IT<x>', 'app_status' => 'N', 'expense_date' => '', 'pic' => 'p');
$dtTables = array('tran_non_po_header a' => array($npRow), 'tran_non_po_detail' => array(array('nm_barang' => 'mat<s>', 'qty' => '2', 'satuan' => '3', 'tgl_dibutuhkan' => '2026-12-05')), 'raw_pieces' => array(array('kode_satuan' => 'PC<S')));
$m = model(array('tables' => $dtTables)); $_REQUEST = $dt; list($count, $out) = runW($m, 'get_data_json_app_non_po'); $j = jr($out); $cell = implode('', $j['data'][0]);
check($count === 1 && $j['draw'] === 1 && strpos($cell, 'NP<1>') === false && strpos($cell, 'NP&lt;1&gt;') !== false && strpos($cell, 'IT&lt;X&gt;') !== false && strpos($cell, 'MAT&lt;S&gt;') !== false && strpos($cell, 'pc&lt;s') !== false && strpos($cell, "pembelian/app_non_po/NP%3C1%3E/approve") !== false, 'get_data_json_app_non_po (approval) escapes, URL-encodes the link and returns the row count: ' . $cell);
$m = model(array('tables' => $dtTables)); $_REQUEST = array('tanda' => 'non_po') + $dt; list($count, $out) = runW($m, 'get_data_json_app_non_po'); $cell = implode('', jr($out)['data'][0]); check(strpos($cell, 'approve') === false && strpos($cell, 'Edit') !== false, 'get_data_json_app_non_po (list) shows Edit for a waiting pengajuan and no approve link');
$m = model(array('tables' => array('tran_non_po_header a' => array(array('app_status' => 'Y') + $npRow)) + $dtTables)); $_REQUEST = array('tanda' => 'non_po') + $dt; list($count, $out) = runW($m, 'get_data_json_app_non_po'); $cell = implode('', jr($out)['data'][0]); check(strpos($cell, 'expense_non_po/NP%3C1%3E') !== false, 'get_data_json_app_non_po (list) shows Expense for an approved pengajuan');

// approval_non_po.
$m = model(array(), array(), array(3 => 'approval')); list($r, $out) = runW($m, 'approval_non_po'); check($r === array() && $out === 'VIEW:Pembelian/approval_non_po' && $history === array('View Data Approval Pengajuan Non PO'), 'approval_non_po renders: ' . $out);
$m = model(array('no_read' => true), array(), array(3 => 'approval')); list($r, $out) = runW($m, 'approval_non_po'); check($r === array('reason' => 'access_denied') && $out === '' && $history === array() && $m->db->calls === array(), 'approval_non_po without menu read access renders nothing');
foreach (array($INJ, str_repeat('a', 65)) as $bad) { $m = model(array(), array(), array(3 => $bad)); list($r, $out) = runW($m, 'approval_non_po'); check($r === array('reason' => 'invalid_input') && $out === '' && $history === array(), 'approval_non_po rejects ' . json_encode($bad)); }
$m = model(array(), array(), array()); list($r, $out) = runW($m, 'approval_non_po'); check($r === array() && $out === 'VIEW:Pembelian/approval_non_po', 'approval_non_po without a tanda segment still renders (Pengajuan)');

// app_non_po (GET).
$apTables = function ($status = 'N') use ($npDetail) { return array('tran_non_po_header' => array(array('no_non_po' => 'NP-1', 'app_status' => $status)), 'tran_non_po_detail' => $npDetail); };
$m = model(array('tables' => $apTables()), array(), array(3 => 'NP-1', 4 => 'approve')); list($r, $out) = runW($m, 'app_non_po');
check($r === array('id' => 'NP-1', 'row_count' => 2) && $out === 'VIEW:Pembelian/app_non_po' && in_array(array('NP-1'), $m->db->binds, true), 'app_non_po (GET) renders and binds the number: ' . $out);
foreach (array(array(3 => null), array(3 => $INJ), array(3 => 'NP-1', 4 => 'x'), array(3 => 'NP-1', 4 => 'view', 5 => $INJ)) as $segs) { $m = model(array('tables' => $apTables()), array(), $segs); list($r, $out) = runW($m, 'app_non_po'); check($r === array('reason' => 'invalid_input') && $out === '' && $m->db->calls === array(), 'app_non_po (GET) rejects ' . json_encode($segs)); }
$m = model(array('no_read' => true, 'tables' => $apTables()), array(), array(3 => 'NP-1')); list($r, $out) = runW($m, 'app_non_po'); check($r === array('reason' => 'access_denied') && $out === '' && $m->db->calls === array(), 'app_non_po (GET) without menu read access renders nothing');
$m = model(array('tables' => array('tran_non_po_header' => array())), array(), array(3 => 'NP-1')); list($r, $out) = runW($m, 'app_non_po'); check($r === array('reason' => 'not_found') && $out === '', 'app_non_po (GET) unknown number');

// app_non_po_save.
$ap = array('id' => 'NP-1', 'tanda' => 'Edit', 'approve' => '', 'pic' => 'Budi', 'keterangan' => 'Ket', 'detail' => array(1 => array('id' => '30', 'nm_barang' => 'Mat A', 'qty' => '2', 'price_unit' => '1,000', 'keterangan' => 'K', 'tanggal' => '2026-12-20', 'satuan' => '3'), 2 => array('id' => '31', 'nm_barang' => 'Mat B', 'qty' => '1', 'price_unit' => '500', 'keterangan' => '', 'tanggal' => '2026-12-21', 'satuan' => '3')));
$m = model(array('tables' => $apTables()), $ap); list($r, $out) = runW($m, 'app_non_po_save');
check($r === array('id' => 'NP-1', 'row_count' => 2) && jr($out) === array('pesan' => 'Process data success. Thanks ...', 'status' => 1, 'approve' => '') && txCalls($m) === 'begin,update:tran_non_po_header,update_batch:tran_non_po_detail,commit' && $history === array('Edit pengajuan budget non rutin NP-1'), 'app_non_po_save (edit) ok: ' . $out . ' / ' . txCalls($m));
$w = $m->db->writes; check($w[0][2]['pic'] === 'budi' && $w[0][2]['qty'] == 3 && $w[0][2]['nilai_request'] == 2500 && $w[0][2]['updated_by'] === 'tester' && !isset($w[0][2]['app_status']) && in_array(array('where', array(array('no_non_po' => 'NP-1'))), $m->db->where, true) && $w[1][3] === 'id' && $w[1][2][1] === array('id' => '30', 'nm_barang' => 'mat a', 'qty' => '2', 'price_unit' => '1000', 'keterangan' => 'k', 'tgl_dibutuhkan' => '2026-12-20', 'created_by' => 'tester', 'created_date' => $w[1][2][1]['created_date']), 'app_non_po_save (edit) updates the header totals and the item rows: ' . json_encode($w[0][2]));
$apv = array('tanda' => 'Approve', 'approve' => 'approve', 'sts_app' => 'Y', 'reason' => 'Oke') + $ap;
$m = model(array('tables' => $apTables()), $apv); list($r, $out) = runW($m, 'app_non_po_save'); $w = $m->db->writes;
check($r === array('id' => 'NP-1', 'row_count' => 2) && jr($out)['approve'] === 'approve' && $w[0][2]['app_status'] === 'Y' && $w[0][2]['app_by'] === 'tester' && $w[0][2]['qty_rev'] == 3 && $w[0][2]['nilai_rev'] == 2500 && $w[0][2]['app_reason'] === 'oke' && $w[1][2][1]['qty_rev'] === '2' && $w[1][2][1]['app_status'] === 'Y' && $w[1][2][1]['satuan'] === '3' && !isset($w[1][2][1]['qty']) && $history === array('Approve pengajuan budget non rutin NP-1'), 'app_non_po_save (approve) writes the revised quantities and the decision: ' . json_encode($w[0][2]));
$m = model(array('tables' => $apTables()), array('sts_app' => 'D') + $apv); list($r) = runW($m, 'app_non_po_save'); check($r['row_count'] === 2 && $m->db->writes[0][2]['app_status'] === 'D', 'app_non_po_save accepts a rejection (D)');
$apBads = array(array(), array('id' => $INJ) + $ap, array('id' => '') + $ap, array('approve' => 'view') + $ap, array('approve' => 'x') + $ap, array('sts_app' => '0') + $apv, array('sts_app' => 'x') + $apv, array('sts_app' => '') + $apv, array('tanda' => str_repeat('a', 51)) + $ap, array('pic' => array('x')) + $ap, array('pic' => str_repeat('a', 256)) + $ap, array('keterangan' => str_repeat('a', 2001)) + $ap,
    array('reason' => str_repeat('a', 1001)) + $apv, array('detail' => null) + $ap, array('detail' => array()) + $ap, array('detail' => array(1 => 'x')) + $ap, array('detail' => array(1 => array('id' => 'x', 'qty' => '1', 'price_unit' => '1'))) + $ap, array('detail' => array(1 => array('id' => '30', 'qty' => 'abc', 'price_unit' => '1'))) + $ap, array('detail' => array(1 => array('id' => '30', 'qty' => '1', 'price_unit' => array('1')))) + $ap, array('detail' => array(1 => array('id' => '30', 'qty' => '1', 'price_unit' => '1', 'nm_barang' => array('x')))) + $ap);
foreach ($apBads as $i => $bad) { $m = model(array('tables' => $apTables()), $bad); list($r, $out) = runW($m, 'app_non_po_save'); check($r === array('reason' => 'invalid_input') && jr($out)['status'] === 0 && $m->db->calls === array() && $history === array(), 'app_non_po_save rejects invalid input #' . $i . ' ' . json_encode($bad)); }
$m = model(array('tables' => array('tran_non_po_header' => array())), $ap); list($r) = runW($m, 'app_non_po_save'); check($r === array('reason' => 'not_found') && count($m->db->writes) === 0, 'app_non_po_save unknown number');
foreach (array('Y', 'D') as $st) { foreach (array($ap, $apv) as $post) { $m = model(array('tables' => $apTables($st)), $post); list($r, $out) = runW($m, 'app_non_po_save'); check($r === array('reason' => 'locked') && jr($out)['status'] === 0 && count($m->db->writes) === 0 && $history === array(), 'app_non_po_save refuses a pengajuan already ' . $st); } }
$m = model(array('tables' => array('tran_non_po_header' => $apTables()['tran_non_po_header'], 'tran_non_po_detail' => array($npDetail[0]))), $ap); list($r) = runW($m, 'app_non_po_save'); check($r === array('reason' => 'invalid_input') && count($m->db->writes) === 0, 'app_non_po_save refuses item ids that do not all belong to that number');
foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) { $m = model(array($fault => true, 'tables' => $apTables()), $ap); list($r, $out) = runW($m, 'app_non_po_save'); check($r === array('reason' => $reason) && jr($out)['status'] === 0 && $history === array(), 'app_non_po_save failure ' . $fault); if ($fault !== 'begin_fail') check(in_array('rollback', $m->db->calls, true), 'app_non_po_save rolls back on ' . $fault); }
foreach (array(array('update_fail', 'tran_non_po_header'), array('update_batch_fail', 'tran_non_po_detail')) as $f) { $m = model(array($f[0] => $f[1], 'tables' => $apTables()), $ap); list($r) = runW($m, 'app_non_po_save'); check($r === array('reason' => 'write_failed') && in_array('rollback', $m->db->calls, true) && !in_array('commit', $m->db->calls, true) && $history === array(), 'app_non_po_save rolls back when ' . $f[0] . ' ' . $f[1]); }

// get_add_non_po.
$m = model(array(), array(), array(3 => '4')); list($r, $out) = runW($m, 'get_add_non_po'); $j = jr($out);
check($r === array('row_count' => 1) && strpos($j['header'], 'detail[4][nm_barang]') !== false && strpos($j['header'], "id='add_4'") !== false && strpos($j['header'], 'delPart') !== false, 'get_add_non_po keeps the row markup: ' . $out);
foreach (array(null, '', 'x', '1;2', "4'", '1234567') as $bad) { $m = model(array(), array(), array(3 => $bad)); list($r, $out) = runW($m, 'get_add_non_po'); check($r === array('reason' => 'invalid_input') && $out === '' && $m->db->calls === array(), 'get_add_non_po rejects ' . json_encode($bad)); }

echo 'PASS metode_pembelian batch 14: ' . $cases . " controller/model scenarios\n";
