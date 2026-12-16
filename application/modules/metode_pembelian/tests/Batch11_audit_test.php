<?php
// Audit Trail Fase 7 batch 11 (metode_pembelian, 10 endpoint): modal_detail_purchase_order, modal_edit_purchase_order (GET/POST), print_po, print_po2xxx, print_po2,
// get_add, get_kurs, modal_po (GET/POST), server_side_list_rfq, edit_po_qty (GET/POST).
// Bagian 1: controller + recorder asli (model palsu untuk endpoint yang dikerjakan model, DB fixture untuk yang ditulis di controller).
// Bagian 2: Metode_pembelian_model asli dengan DB fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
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
    function get_add() { return $this->run('GET_ADD'); }
    function get_kurs() { return $this->run('GET_KURS'); }
    function modal_po() { return $this->run('MODAL_PO'); }
    function modal_po_save() { return $this->run('{"status":1}'); }
    function get_data_json_list_rfq() { $m = $this->run(json_encode(array('draw' => 1))); return $m['row_count']; }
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
    $ci->uri = new MpUri; $ci->session = new MpSession; $ci->master_model = new MpMaster;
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

$dt = array('draw' => '1', 'start' => '0', 'length' => '10', 'order' => array(array('column' => '1', 'dir' => 'desc')), 'search' => array('value' => 'a'), 'category' => 'rutin', 'id_supplier' => 'SUP-1');
$INJ = "x' OR '1'='1";

// ===== Bagian 1a: wrapper endpoint yang dikerjakan model =====
// [method, izin, keluaran, opsi, request, tipe]
$cases_m = array(
    array('get_add', 'View', 'GET_ADD', array(), array(), 'ajax'),
    array('get_kurs', 'View', 'GET_KURS', array(), array(), 'ajax'),
    array('modal_po', 'View', 'MODAL_PO', array(), array(), 'ajax'),
    array('modal_po', 'Add', '{"status":1}', array('post' => array('a' => '1')), array(), 'write'),
    array('server_side_list_rfq', 'View', '{"draw":1}', array(), $dt, 'dt'),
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
        check($event['status'] === 0 && $ci->output->status === 400, $method . ' invalid input is a 400');
        list($event, $out, $error, $ci) = runMp($method, $opts + array('meta' => array('reason' => 'not_found')), $req);
        check($event['status'] === 0 && $ci->output->status === 404, $method . ' not found is a 404');
    }
}
foreach (array('0', 'asset', 'rutin', 'non rutin') as $cat) { list($event) = runMp('server_side_list_rfq', array(), array('category' => $cat) + $dt); check($event['status'] === 1 && data($event)['row_count'] === 3, 'server_side_list_rfq accepts category ' . $cat); }
foreach (array('material', "x' OR '1'='1", 'stok', array('x')) as $badCat) { list($event, $out, $error, $ci) = runMp('server_side_list_rfq', array(), array('category' => $badCat) + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $out === '', 'server_side_list_rfq rejects category ' . json_encode($badCat)); }
foreach (array('0', 'SUP-1', 'S_01') as $sup) { list($event) = runMp('server_side_list_rfq', array(), array('id_supplier' => $sup) + $dt); check($event['status'] === 1, 'server_side_list_rfq accepts supplier ' . $sup); }
foreach (array("x' OR '1'='1", '', array('x'), str_repeat('a', 65)) as $badSup) { list($event, $out, $error, $ci) = runMp('server_side_list_rfq', array(), array('id_supplier' => $badSup) + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $out === '', 'server_side_list_rfq rejects supplier ' . json_encode($badSup)); }
list($event, $out, $error, $ci) = runMp('server_side_list_rfq', array(), array('id_supplier' => null) + array_diff_key($dt, array('id_supplier' => 1))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input', 'server_side_list_rfq needs a supplier');
foreach (array(array('order' => array(array('column' => '1', 'dir' => 'asc; DROP'))), array('start' => '0; DELETE'), array('length' => '10 UNION SELECT 1'), array('length' => '0'), array('draw' => 'x'), array('search' => 'x'), array('order' => 'x')) as $i => $override) { list($event, $out, $error, $ci) = runMp('server_side_list_rfq', array(), $override + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400, 'server_side_list_rfq invalid request #' . $i); }

// ===== Bagian 1b: halaman/modal dan penulis di controller =====
$poHeader = function ($status = 'WAITING IN', $s1 = 'N', $s2 = 'N') { return array(array('category' => 'asset', 'status' => $status, 'status1' => $s1, 'status2' => $s2, 'no_po' => 'PO-1')); };
$poTop = array(array('no_po' => 'PO-1', 'category' => 'asset', 'term' => 1, 'progress' => '100', 'value_usd' => '0', 'value_idr' => '100', 'keterangan' => 'k', 'jatuh_tempo' => '2026-12-31', 'syarat' => 's', 'created_by' => 'u', 'created_date' => '2026-12-01'));
$poOk = function ($s1 = 'N', $s2 = 'N', $status = 'WAITING IN') use ($poHeader, $poTop) { return array('tran_po_header' => $poHeader($status, $s1, $s2), 'tran_po_detail' => array(array('id' => 10), array('id' => 11)), 'billing_top' => $poTop); };

// GET modal / cetak: [method, view, tipe(ajax|page)]
$gets = array(
    array('modal_detail_purchase_order', 'VIEW:Metode_pembelian/modal_detail_purchase_order', 'ajax'),
    array('modal_edit_purchase_order', 'VIEW:Metode_pembelian/modal_edit_purchase_order', 'ajax'),
    array('edit_po_qty', 'VIEW:Metode_pembelian/edit_po_qty', 'ajax'),
    array('print_po', 'VIEW:Print/print_po_non_material', 'page'),
    array('print_po2xxx', 'VIEW:Print/print_po_non_material_new', 'page'),
    array('print_po2', 'VIEW:Print/print_po_dotmatrik_non_material', 'page'),
);
foreach ($gets as $g) {
    list($method, $view, $kind) = $g; $seg = array('segments' => array(3 => 'PO-1'), 'tables' => $poOk());
    list($event, $out, $error, $ci) = runMp($method, $seg);
    check($event['status'] === 1 && $out === $view && $error === null && $restricted === array('Metode_Pembelian.View') && data($event)['outcome'] === 'rendered' && data($event)['id'] === 'PO-1' && count($ci->db->writes) === 0, $method . ' (GET) renders and needs View: ' . $out . ' / ' . ($error ? $error->getMessage() : ''));
    if ($kind === 'page') check($GLOBALS['history'] === array('Print Purchase Order PO-1') && in_array(array('PO-1'), $ci->db->binds, true), $method . ' logs the print and binds the PO number');
    foreach (array(null, '', $INJ, str_repeat('a', 65), '<script>') as $bad) {
        list($event, $out, $error, $ci) = runMp($method, array('segments' => array(3 => $bad), 'tables' => $poOk()));
        check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->db->calls === array() && $out === '' && $GLOBALS['history'] === array() && ($kind === 'page' ? $error instanceof MpExit && $error->getMessage() === 'show_error:400' : $ci->output->status === 400), $method . ' (GET) rejects ' . json_encode($bad));
    }
    list($event, $out, $error, $ci) = runMp($method, array('segments' => array(3 => 'PO-1'), 'tables' => array('tran_po_header' => array())));
    check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $out === '' && $GLOBALS['history'] === array() && ($kind === 'page' ? $error instanceof MpExit && $error->getMessage() === 'show_error:404' : $ci->output->status === 404), $method . ' (GET) unknown PO is a 404');
    list($event, $out, $error, $ci) = runMp($method, $seg + array('deny' => true)); check($event['status'] === 0 && $error instanceof MpDenied && $out === '' && $ci->db->calls === array(), $method . ' (GET) denied before any work');
    list($event, , $error) = runMp($method, $seg + array('query_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, $method . ' (GET) query failure');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, $seg + array($fault => true)); check($event['status'] === 1 && $out === $view && $error === null, $method . ' (GET) survives ' . $fault); }
}
foreach (array('modal_detail_purchase_order', 'edit_po_qty') as $m) {
    list(, , , $ci) = runMp($m, array('segments' => array(3 => 'PO-1'), 'tables' => $poOk()));
    check(in_array(array('tran_po_header', array('no_po' => 'PO-1')), $ci->db->where, true) && in_array(array('tran_po_detail a', array('a.no_po' => 'PO-1', 'a.deleted' => 'N')), $ci->db->where, true), $m . ' (GET) filters deleted rows of a live PO');
    list(, , , $ci) = runMp($m, array('segments' => array(3 => 'PO-1'), 'tables' => $poOk('N', 'N', 'DELETED')));
    check(in_array(array('tran_po_detail a', array('a.no_po' => 'PO-1')), $ci->db->where, true), $m . ' (GET) shows all rows of a DELETED PO');
}
list(, , , $ci) = runMp('modal_edit_purchase_order', array('segments' => array(3 => 'PO-1'), 'tables' => $poOk()));
check(count(array_filter($ci->db->binds, function ($b) { return $b === array('PO-1'); })) === 2, 'modal_edit_purchase_order (GET) binds the PO number in the detail and TOP queries');

// POST modal_edit_purchase_order (Manage).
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
    foreach ($bads as $i => $bad) { list($event, $out, $error, $ci) = runMp($method, array('post' => $bad + array('zz' => 1)) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $error === null && !in_array('begin', $ci->db->calls, true) && count($ci->db->writes) === 0 && jr($out)['status'] === 0, $method . ' invalid #' . $i . ' ' . json_encode($bad) . ' -> ' . $out); }
    if ($missingTable !== null) { list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'tables' => array($missingTable => array())) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && count($ci->db->writes) === 0 && !in_array('begin', $ci->db->calls, true), $method . ' without ' . $missingTable . ' writes nothing'); }
    if ($lockedTables !== null) { foreach ($lockedTables as $i => $locked) { list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'tables' => $locked) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'locked' && count($ci->db->writes) === 0 && jr($out)['status'] === 0, $method . ' refuses a locked state #' . $i); } }
    foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
        list($event, $out, $error, $ci) = runMp($method, array('post' => $post, $fault => true) + $extraScenario);
        check($event['status'] === 0 && data($event)['reason'] === $reason && $error === null && jr($out)['status'] === 0 && $history === array(), $method . ' failure ' . $fault . ' -> ' . $out);
        if ($fault === 'begin_fail') check(count($ci->db->writes) === 0, $method . ' no write when begin fails'); else check(in_array('rollback', $ci->db->calls, true), $method . ' rolls back on ' . $fault);
    }
    list($event, , $error) = runMp($method, array('post' => $post, 'query_error' => true) + $extraScenario); check($event['status'] === 0 && $error !== null, $method . ' query failure is audited and rethrown');
}
$ep = array('no_po' => 'PO-1', 'category' => 'asset', 'incoterms' => 'FOB', 'request_date' => '2026-12-20', 'tax' => '1,100', 'pph' => '0', 'remarks' => 'R', 'buyer' => 'B', 'top' => 'NET 30', 'current' => 'IDR', 'amount_words' => 'seribu',
    'detail' => array(1 => array('id' => '10', 'nm_barang' => 'Mat A'), 2 => array('id' => '11', 'nm_barang' => 'Mat B')),
    'detail_po' => array(1 => array('group_top' => 'dp', 'progress' => '50', 'value_usd' => '0', 'value_idr' => '1,000', 'keterangan' => 'K', 'jatuh_tempo' => '2026-12-31', 'syarat' => 'S'), 2 => array('progress' => '')));
$epBads = array(array(), array('no_po' => $INJ) + $ep, array('no_po' => '') + $ep, array('detail' => null) + $ep, array('detail' => array()) + $ep, array('detail' => array(1 => array('id' => 'x', 'nm_barang' => 'a'))) + $ep, array('detail' => array(1 => 'x')) + $ep,
    array('detail' => array(1 => array('id' => '10', 'nm_barang' => array('a')))) + $ep, array('tax' => 'abc') + $ep, array('pph' => array('1')) + $ep, array('incoterms' => array('x')) + $ep, array('remarks' => str_repeat('a', 2001)) + $ep, array('request_date' => 'not a date') + $ep,
    array('detail_po' => 'x') + $ep, array('detail_po' => array(1 => 'x')) + $ep, array('detail_po' => array(1 => array('progress' => 'x'))) + $ep, array('detail_po' => array(1 => array('progress' => '5', 'jatuh_tempo' => array('x')))) + $ep);
writeSuite('modal_edit_purchase_order', 'Metode_Pembelian.Manage', $ep, $epBads,
    array('update:tran_po_header', 'update_batch:tran_po_detail', 'delete:billing_top', 'insert_batch:billing_top', 'insert_batch:hist_billing_top'), array('pesan' => 'Save data success. Thanks ...', 'status' => 1), 'Edit po custom and insert top : PO-1',
    array('tables' => $poOk()), 'tran_po_header', array($poOk('N', 'N', 'COMPLETE'), $poOk('Y', 'N'), $poOk('N', 'Y'), $poOk('N', 'N', 'DELETED')));
list(, , , $ci) = runMp('modal_edit_purchase_order', array('post' => $ep, 'tables' => $poOk()));
$w = $ci->db->writes;
check($w[0][2]['incoterms'] === 'fob' && $w[0][2]['tax'] === '1100' && $w[0][2]['pph'] === '0' && $w[0][2]['tgl_dibutuhkan'] === '2026-12-20' && $w[0][2]['mata_uang'] === 'IDR' && $w[0][2]['top'] === 'NET 30' && $w[0][2]['updated_by'] === 'tester' && in_array(array('where', array('no_po', 'PO-1')), $ci->db->where, true), 'modal_edit_purchase_order updates the PO header: ' . json_encode($w[0]));
check($w[1][3] === 'id' && count($w[1][2]) === 2 && $w[1][2][1] === array('id' => '10', 'nm_barang' => 'Mat A') && $w[2][0] === 'delete' && $w[2][1] === 'billing_top', 'modal_edit_purchase_order updates the item names by id and then clears the old TOP rows');
check(count($w[3][2]) === 1 && $w[3][2][1]['term'] === 1 && $w[3][2][1]['category'] === 'asset' && $w[3][2][1]['value_idr'] === '1000' && $w[3][2][1]['keterangan'] === 'k' && $w[3][2][1]['syarat'] === 's' && $w[3][2][1]['progress'] === '50' && $w[3][2][1]['created_by'] === 'tester', 'modal_edit_purchase_order rebuilds the TOP rows (category from the PO, not the form): ' . json_encode($w[3][2]));
check(count($w[4][2]) === 1 && $w[4][2][0]['hist_by'] === 'tester' && $w[4][2][0]['progress'] === '100', 'modal_edit_purchase_order archives the replaced TOP rows');
list($event, , , $ci) = runMp('modal_edit_purchase_order', array('post' => $ep, 'tables' => $poOk('Y', 'Y'))); check($event['status'] === 1, 'modal_edit_purchase_order also edits an approved PO (Edit Print PO)');
list($event, , , $ci) = runMp('modal_edit_purchase_order', array('post' => $ep, 'tables' => array('tran_po_header' => $poHeader(), 'tran_po_detail' => array(array('id' => 10)), 'billing_top' => $poTop))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'modal_edit_purchase_order refuses item ids that do not all belong to that PO');
list($event, , , $ci) = runMp('modal_edit_purchase_order', array('post' => array('detail_po' => array()) + $ep, 'tables' => array('billing_top' => array()) + $poOk())); check($event['status'] === 1 && kinds($ci) === array('update:tran_po_header', 'update_batch:tran_po_detail', 'delete:billing_top'), 'modal_edit_purchase_order without TOP rows only clears the old ones');
foreach (array(array('update_fail', 'tran_po_header'), array('update_batch_fail', 'tran_po_detail'), array('delete_fail', 'billing_top'), array('insert_batch_fail', 'billing_top'), array('insert_batch_fail', 'hist_billing_top')) as $f) {
    list($event, , , $ci) = runMp('modal_edit_purchase_order', array('post' => $ep, $f[0] => $f[1], 'tables' => $poOk())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true) && $GLOBALS['history'] === array(), 'modal_edit_purchase_order rolls back when ' . $f[0] . ' ' . $f[1]);
}

// POST edit_po_qty (Manage).
$eq = array('no_po' => 'PO-1', 'tanggal_dibutuhkan' => '2026-12-20', 'total_po' => '1,000', 'discount' => '0', 'net_price' => '1,000', 'tax' => '110', 'net_plus_tax' => '1,110', 'delivery_cost' => '0', 'grand_total' => '1,110',
    'detail' => array(1 => array('id' => '10', 'nm_barang' => 'Mat A', 'qty_purchase' => '2.5', 'total_price' => '500'), 2 => array('id' => '11', 'nm_barang' => 'Mat B', 'qty_purchase' => '1,000', 'total_price' => '500')));
writeSuite('edit_po_qty', 'Metode_Pembelian.Manage', $eq,
    array(array(), array('no_po' => $INJ) + $eq, array('no_po' => '') + $eq, array('detail' => null) + $eq, array('detail' => array()) + $eq, array('tanggal_dibutuhkan' => 'not a date') + $eq, array('tanggal_dibutuhkan' => array('x')) + $eq,
        array('total_po' => 'abc') + $eq, array('grand_total' => array('1')) + $eq, array('detail' => array(1 => array('id' => 'x', 'nm_barang' => 'a', 'qty_purchase' => '1', 'total_price' => '1'))) + $eq,
        array('detail' => array(1 => array('id' => '10', 'nm_barang' => 'a', 'qty_purchase' => 'abc', 'total_price' => '1'))) + $eq, array('detail' => array(1 => array('id' => '10', 'nm_barang' => 'a', 'qty_purchase' => '1', 'total_price' => 'abc'))) + $eq, array('detail' => array(1 => 'x')) + $eq),
    array('update_batch:tran_po_detail', 'update:tran_po_header'), array('pesan' => 'Save data success. Thanks ...', 'status' => 1), 'Edit qty PO : PO-1',
    array('tables' => $poOk()), 'tran_po_header', array($poOk('N', 'N', 'COMPLETE'), $poOk('Y', 'Y'), $poOk('Y', 'N'), $poOk('N', 'N', 'DELETED')));
list(, , , $ci) = runMp('edit_po_qty', array('post' => $eq, 'tables' => $poOk()));
$w = $ci->db->writes;
check($w[0][3] === 'id' && count($w[0][2]) === 2 && $w[0][2][1]['id'] === '10' && $w[0][2][1]['qty_purchase'] === '2.5' && $w[0][2][1]['qty_po'] === '2.5' && $w[0][2][2]['qty_purchase'] === '1000' && $w[0][2][1]['created_by'] === 'tester', 'edit_po_qty updates the quantities of the posted items: ' . json_encode($w[0][2]));
check($w[1][2]['total_material'] == 1002.5 && $w[1][2]['total_price'] === '1110' && $w[1][2]['tax'] === '110' && $w[1][2]['net_price'] === '1000' && $w[1][2]['tgl_dibutuhkan'] === '2026-12-20' && $w[1][2]['updated_by'] === 'tester' && in_array(array('where', array('no_po', 'PO-1')), $ci->db->where, true), 'edit_po_qty updates the PO totals of that PO: ' . json_encode($w[1][2]));
list($event, , , $ci) = runMp('edit_po_qty', array('post' => $eq, 'tables' => array('tran_po_header' => $poHeader(), 'tran_po_detail' => array(array('id' => 10))))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'edit_po_qty refuses item ids that do not all belong to that PO');
list($event, , , $ci) = runMp('edit_po_qty', array('post' => array('discount' => '') + $eq, 'tables' => $poOk())); check($event['status'] === 1 && $ci->db->writes[1][2]['discount'] === '0', 'edit_po_qty treats an empty amount as 0');
list($event, , , $ci) = runMp('edit_po_qty', array('post' => $eq, 'update_fail' => 'tran_po_header', 'tables' => $poOk())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true), 'edit_po_qty rolls back when the header update fails');
list($event, , , $ci) = runMp('edit_po_qty', array('post' => $eq, 'update_batch_fail' => 'tran_po_detail', 'tables' => $poOk())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && !in_array('update:tran_po_header', kinds($ci), true), 'edit_po_qty stops when the item update fails');

// ===== Bagian 2: model asli =====
function model($options = array(), $post = array(), $segments = array())
{
    global $scenario, $cases, $history; $scenario = $options + array('post' => $post, 'segments' => $segments); $history = array(); $cases++;
    $m = new Metode_pembelian_model; $m->db = new MpDb; $m->input = new MpInput; $m->uri = new MpUri; $m->auth = new MpAuth; $m->session = new MpSession; $m->load = new MpLoad;
    $m->template = new MpTemplate; $m->master_model = new MpMaster;
    $GLOBALS['ci'] = $m;
    return $m;
}
function call($m, $method) { ob_start(); $r = $m->$method(); $out = ob_get_clean(); return array($r, $out); }
function sqlNorm($m) { return preg_replace('/\s+/', ' ', end($m->db->sqls)); }

// query_data_json_list_rfq.
$m = model(); $m->query_data_json_list_rfq($INJ, $INJ, "q'", '1', 'desc; DROP TABLE x', '5; DELETE', '10 UNION SELECT 1'); $sql = sqlNorm($m);
check(strpos($sql, "a.id_supplier = 'x\\' OR \\'1\\'=\\'1'") !== false && strpos($sql, "b.category='x\\' OR \\'1\\'=\\'1'") !== false && strpos($sql, "OR '1'='1") === false && strpos($sql, 'ORDER BY no_rfq DESC') !== false && preg_match('/LIMIT 5 ?, ?10\s*$/', $sql) && strpos($sql, 'DROP') === false && strpos($sql, 'UNION SELECT') === false, 'query_data_json_list_rfq escapes supplier and category, whitelists order and casts limit: ' . $sql);
foreach (array('0' => 'nomor', '1' => 'no_rfq', '2' => 'close_date', '3' => 'nm_barang', '9' => 'no_rfq') as $col => $exp) { $m = model(); $m->query_data_json_list_rfq('0', '0', '', (string)$col, 'asc', '0', '10'); check(strpos(sqlNorm($m), 'ORDER BY ' . $exp . ' ASC') !== false && strpos(sqlNorm($m), 'a.id_supplier') === false, 'query_data_json_list_rfq sort column ' . $col . ' -> ' . $exp); }
$rfq = array(array('id' => 10, 'no_rfq' => 'RFQ<1>', 'nm_barang' => 'mat<s>', 'qty' => '5', 'qty_po' => '1', 'tgl_dibutuhkan' => '2026-12-05', 'created_by' => 'cr<u>', 'created_date' => '2026-12-01', 'harga_idr' => '100', 'total_harga' => '500', 'currency' => 'ID<R'));
$m = model(array('tables' => array('tran_rfq_detail a' => $rfq))); $_REQUEST = $dt; list($count, $out) = call($m, 'get_data_json_list_rfq'); $j = jr($out); $cell = implode('', $j['data'][0]);
check($count === 1 && $j['draw'] === 1 && strpos($cell, 'RFQ<1>') === false && strpos($cell, 'RFQ&lt;1&gt;') !== false && strpos($cell, 'MAT&lt;S&gt;') !== false && strpos($cell, 'cr&lt;u&gt;') !== false && strpos($cell, 'ID&lt;R') !== false && strpos($cell, "value='10'") !== false && strpos($cell, "name='purchase_10'") !== false, 'get_data_json_list_rfq escapes and returns the row count: ' . $cell);

// modal_po (GET) dan get_add / get_kurs.
$m = model(array('tables' => array('tran_rfq_detail' => array(array('id_supplier' => 'S1', 'nm_supplier' => 'S<1>'))))); list($r, $out) = call($m, 'modal_po'); check($out === 'VIEW:Pembelian/modal_po' && $r === array('row_count' => 1), 'modal_po (GET) renders the supplier list: ' . $out);
$m = model(array('tables' => array('list_help' => array(array('name' => 'dp<x>')))), array(), array(3 => '7')); list($r, $out) = call($m, 'get_add'); $j = jr($out);
check($r === array('row_count' => 1) && strpos($j['header'], 'dp<x>') === false && strpos($j['header'], 'dp&lt;x&gt;') !== false && strpos($j['header'], "detail_po[7][group_top]") !== false && strpos($j['header'], "id='add_7'") !== false, 'get_add escapes the TOP names and keeps the row markup: ' . $out);
foreach (array(null, '', 'x', '1;2', "7'", '1234567') as $bad) { $m = model(array(), array(), array(3 => $bad)); list($r, $out) = call($m, 'get_add'); check($r === array('reason' => 'invalid_input') && $out === '' && $m->db->calls === array(), 'get_add rejects ' . json_encode($bad)); }
$m = model(array(), array(), array(3 => 'USD')); list($r, $out) = call($m, 'get_kurs'); check(jr($out) === array('kurs' => 1) && $m->db->binds === array(array('USD')) && $r === array('row_count' => 1), 'get_kurs binds the currency code: ' . $out);
foreach (array(null, '', $INJ, str_repeat('a', 65)) as $bad) { $m = model(array(), array(), array(3 => $bad)); list($r, $out) = call($m, 'get_kurs'); check($r === array('reason' => 'invalid_input') && $out === '' && $m->db->calls === array(), 'get_kurs rejects ' . json_encode($bad)); }

// modal_po_save.
$ym = date('ym'); $rfqRow = function ($id, $over = array()) { return $over + array('id' => $id, 'hub_rfq' => 'H1', 'id_supplier' => 'S1', 'status_apv' => 'SETUJU', 'qty' => '5', 'qty_po' => '0', 'id_barang' => 'B' . $id, 'nm_barang' => 'Mat ' . $id, 'price_ref' => '1', 'price_ref_sup' => '1', 'moq' => '1', 'tgl_dibutuhkan' => '2026-12-05', 'lead_time' => '3', 'top' => 'net', 'satuan' => ''); };
$mpTables = function ($rows = null) use ($rfqRow, $ym) { return array('tran_po_header' => array(array('maxP' => 'POX' . $ym . '0003')), 'tran_rfq_header' => array(array('currency' => 'IDR')), 'tran_rfq_detail' => $rows === null ? array($rfqRow(10), $rfqRow(11)) : $rows); };
$mp = array('category2' => 'asset', 'tanggal_dibutuhkan' => '2026-12-20', 'valid_date' => '', 'total_po' => '1,000', 'discount' => '0', 'net_price' => '1,000', 'tax' => '110', 'net_plus_tax' => '1,110', 'delivery_cost' => '0', 'grand_total' => '1,110',
    'check' => array(10 => '10', 11 => '11'), 'purchase_10' => '2', 'harga_idr_10' => '100', 'total_harga_10' => '200', 'purchase_11' => '1,000', 'harga_idr_11' => '1', 'total_harga_11' => '1,000');
$noPo = 'POX' . $ym . '0004';
$m = model(array('tables' => $mpTables()), $mp); ob_start(); $r = $m->modal_po_save(); $out = ob_get_clean();
check($r === array('id' => $noPo, 'row_count' => 2) && jr($out) === array('pesan' => 'Insert data success. Thanks ...', 'status' => 1), 'modal_po_save creates the PO: ' . $out . ' / ' . json_encode($r));
check(implode(',', array_filter($m->db->calls, function ($c) { return preg_match('/^(begin|insert|update|commit)/', $c); })) === 'begin,insert:tran_po_header,insert_batch:tran_po_detail,update_batch:tran_rfq_detail,commit,insert_batch:tr_tracking_pembelian' && $history === array('Create PO ' . $noPo . '/H1/11'), 'modal_po_save transaction order, history and tracking after commit: ' . implode(',', $m->db->calls) . ' / ' . json_encode($history));
$w = $m->db->writes; $h = $w[0][2];
check($h['no_po'] === $noPo && $h['category'] === 'asset' && $h['id_supplier'] === 'S1' && $h['nm_supplier'] === 'Nm<S1>' && $h['total_material'] == 1002 && $h['total_price'] === '1110' && $h['mata_uang'] === 'IDR' && $h['valid_date'] === null && $h['tgl_dibutuhkan'] === '2026-12-20' && $h['created_by'] === 'tester', 'modal_po_save header: ' . json_encode($h));
check(count($w[1][2]) === 2 && $w[1][2][1]['qty_purchase'] === '1000' && $w[1][2][0]['satuan'] === '21' && $w[1][2][0]['net_price'] === '100' && $w[1][2][0]['total_price'] === '200' && $w[2][3] === 'id' && $w[2][2][1]['qty_po'] == 1000 && $w[2][2][0]['no_po'] === $noPo, 'modal_po_save detail rows and RFQ qty_po update: ' . json_encode($w[2][2]));
$m = model(array('tables' => $mpTables()), array('valid_date' => '2026-12-31') + $mp); ob_start(); $m->modal_po_save(); ob_get_clean(); check($m->db->writes[0][2]['valid_date'] === '2026-12-31', 'modal_po_save keeps the repeat-PO valid date');
$mpBads = array(array(), array('category2' => '0') + $mp, array('category2' => 'x') + $mp, array('category2' => array('asset')) + $mp, array('check' => array()) + $mp, array('check' => 'x') + $mp, array('check' => array(1 => 'x')) + $mp, array('check' => array(1 => array('9'))) + $mp,
    array('tanggal_dibutuhkan' => 'not a date') + $mp, array('tanggal_dibutuhkan' => '') + $mp, array('valid_date' => 'not a date') + $mp, array('total_po' => 'abc') + $mp, array('grand_total' => array('1')) + $mp, array('purchase_10' => 'abc') + $mp, array('harga_idr_11' => 'x') + $mp, array('total_harga_10' => array('1')) + $mp);
foreach ($mpBads as $i => $bad) { $m = model(array('tables' => $mpTables()), $bad); ob_start(); $r = $m->modal_po_save(); $out = ob_get_clean(); check($r === array('reason' => 'invalid_input') && jr($out)['status'] === 0 && !in_array('begin', $m->db->calls, true) && count($m->db->writes) === 0 && $history === array(), 'modal_po_save rejects invalid input #' . $i . ' ' . json_encode($bad)); }
$m = model(array('tables' => $mpTables(array($rfqRow(10)))), $mp); ob_start(); $r = $m->modal_po_save(); ob_get_clean(); check($r === array('reason' => 'invalid_input') && count($m->db->writes) === 0, 'modal_po_save refuses ids that are not RFQ rows');
foreach (array(array('status_apv' => 'CLOSE'), array('status_apv' => ''), array('qty_po' => '5'), array('qty_po' => '6')) as $over) { $m = model(array('tables' => $mpTables(array($rfqRow(10, $over), $rfqRow(11)))), $mp); ob_start(); $r = $m->modal_po_save(); $out = ob_get_clean(); check($r === array('reason' => 'locked') && jr($out)['status'] === 0 && count($m->db->writes) === 0, 'modal_po_save refuses an RFQ row in state ' . json_encode($over)); }
$m = model(array('tables' => $mpTables(array($rfqRow(10), $rfqRow(11, array('id_supplier' => 'S2'))))), $mp); ob_start(); $r = $m->modal_po_save(); ob_get_clean(); check($r === array('reason' => 'invalid_input') && count($m->db->writes) === 0, 'modal_po_save refuses rows of two suppliers in one PO');
foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) { $m = model(array($fault => true, 'tables' => $mpTables()), $mp); ob_start(); $r = $m->modal_po_save(); $out = ob_get_clean(); check($r === array('reason' => $reason) && jr($out)['status'] === 0 && $history === array() && !in_array('insert_batch:tr_tracking_pembelian', $m->db->calls, true), 'modal_po_save failure ' . $fault); if ($fault !== 'begin_fail') check(in_array('rollback', $m->db->calls, true), 'modal_po_save rolls back on ' . $fault); }
foreach (array(array('insert_fail', 'tran_po_header'), array('insert_batch_fail', 'tran_po_detail'), array('update_batch_fail', 'tran_rfq_detail')) as $f) { $m = model(array($f[0] => $f[1], 'tables' => $mpTables()), $mp); ob_start(); $r = $m->modal_po_save(); $out = ob_get_clean(); check($r === array('reason' => 'write_failed') && in_array('rollback', $m->db->calls, true) && !in_array('commit', $m->db->calls, true) && $history === array(), 'modal_po_save rolls back when ' . $f[0] . ' ' . $f[1]); }

echo 'PASS metode_pembelian batch 11: ' . $cases . " controller/model scenarios\n";
