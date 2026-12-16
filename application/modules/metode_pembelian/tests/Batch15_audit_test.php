<?php
// Audit Trail Fase 7 batch 15 (metode_pembelian, 8 endpoint, penutup Fase 7): approval_po, server_side_purchase_order_approve, modal_approval_po (GET/POST),
// repeat_po, server_side_repeat_po, query_data_json_repeat_po, repeat_po_process, view_tracking_pr.
// Bagian 1: endpoint di controller (controller + recorder asli, DB fixture; model palsu untuk daftar approval). Bagian 2: model asli (daftar approval PO).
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
    function get_data_json_purchase_order_approve() { $m = $this->run(json_encode(array('draw' => 1))); return $m['row_count']; }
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
$dtBase = array('draw' => '1', 'start' => '0', 'length' => '10', 'order' => array(array('column' => '1', 'dir' => 'desc')), 'search' => array('value' => 'a'));
$dtBadForms = array(array('order' => array(array('column' => '1', 'dir' => 'asc; DROP'))), array('start' => '0; DELETE'), array('length' => '10 UNION SELECT 1'), array('length' => '0'), array('draw' => 'x'), array('search' => 'x'), array('order' => 'x'));

// ===== Bagian 1a: wrapper endpoint yang dikerjakan model =====
$dt = $dtBase + array('id' => '1');
$method = 'server_side_purchase_order_approve'; $perm = 'Metode_Pembelian.View';
list($event, $out, $error, $ci) = runMp($method, array(), $dt);
check($event['status'] === 1 && $out === '{"draw":1}' && $error === null && $restricted === array($perm) && data($event)['outcome'] === 'rendered' && data($event)['row_count'] === 3, $method . ' ok: ' . $out);
list($event, $out, $error) = runMp($method, array('deny' => true), $dt); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof MpDenied && $out === '', $method . ' denied before any work');
list($event, $out, $error) = runMp($method, array('model_error' => true), $dt); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $out === '', $method . ' failure audited and rethrown');
list($event, $out, $error) = runMp($method, array('model_undefined' => true), $dt); check($event['status'] === 0 && data($event)['reason'] === 'exception' && $error instanceof Error, $method . ' Error audited as exception');
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, array($fault => true), $dt); check($event['status'] === 1 && $out === '{"draw":1}' && $error === null, $method . ' survives ' . $fault); }
foreach (array('1', '2', '') as $stage) { list($event) = runMp($method, array(), array('id' => $stage) + $dt); check($event['status'] === 1, $method . ' accepts stage ' . json_encode($stage)); }
foreach (array('3', 'x', "1' OR '1'='1", array('1'), '1; DROP') as $badId) { list($event, $out, $error, $ci) = runMp($method, array(), array('id' => $badId) + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $out === '', $method . ' rejects stage ' . json_encode($badId)); }
list($event, $out, $error, $ci) = runMp($method, array(), array_diff_key($dt, array('id' => 1))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input', $method . ' needs a stage');
foreach ($dtBadForms as $i => $override) { list($event, $out, $error, $ci) = runMp($method, array(), $override + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400, $method . ' invalid request #' . $i); }

// ===== Bagian 1b: halaman dan penulis di controller =====
$po = function ($over = array()) { return $over + array('no_po' => 'PO-1', 'status1' => 'N', 'status2' => 'N', 'total_price' => '1000', 'deleted' => 'N'); };
$tables = function ($over = array()) use ($po) { return array('tran_po_header' => array($po($over)), 'tran_po_detail' => array(array('id' => 1, 'total_price2' => '1000', 'nm_supplier' => 'S'))); };

// halaman: approval_po (segmen 3 = tahap), repeat_po.
foreach (array('1', '2', null) as $stage) {
    list($event, $out, $error, $ci) = runMp('approval_po', array('segments' => array(3 => $stage)));
    check($event['status'] === 1 && $out === 'VIEW:Metode_pembelian/approval_po' && $error === null && $restricted === array('Metode_Pembelian.View') && data($event)['outcome'] === 'rendered' && $GLOBALS['history'] === array('View approval po rutin ' . $stage), 'approval_po renders for stage ' . json_encode($stage) . ': ' . $out);
}
foreach (array('3', 'x', $INJ, '1;2') as $bad) { list($event, $out, $error, $ci) = runMp('approval_po', array('segments' => array(3 => $bad))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $error instanceof MpExit && $error->getMessage() === 'show_error:400' && $ci->db->calls === array() && $out === '', 'approval_po rejects stage ' . json_encode($bad)); }
list($event, $out, $error, $ci) = runMp('repeat_po');
check($event['status'] === 1 && $out === 'VIEW:Metode_pembelian/repeat_po' && $restricted === array('Metode_Pembelian.View') && $GLOBALS['history'] === array('View data repeat po non-material'), 'repeat_po renders: ' . $out);
foreach (array(array('approval_po', array(3 => '1')), array('repeat_po', array())) as $pg) {
    list($m, $segs) = $pg;
    list($event, $out, $error, $ci) = runMp($m, array('segments' => $segs, 'no_read' => true)); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && data($event)['outcome'] === 'denied' && $error instanceof MpExit && $error->getMessage() === 'redirect:/dashboard' && $out === '' && $GLOBALS['history'] === array(), $m . ' without menu read access is audited and redirected');
    list($event, $out, $error, $ci) = runMp($m, array('segments' => $segs, 'deny' => true)); check($event['status'] === 0 && $error instanceof MpDenied && $out === '', $m . ' denied before any work');
    list($event, , $error) = runMp($m, array('segments' => $segs, 'query_error' => true, 'master_error' => true)); check($event['status'] === 1 || ($event['status'] === 0 && $error !== null), $m . ' stays audited when a lookup fails');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($m, array('segments' => $segs, $fault => true)); check($event['status'] === 1 && $error === null, $m . ' survives ' . $fault); }
}

// modal_approval_po (GET).
$gseg = array(3 => 'PO-1', 4 => '1');
list($event, $out, $error, $ci) = runMp('modal_approval_po', array('segments' => $gseg, 'tables' => $tables()));
check($event['status'] === 1 && $out === 'VIEW:Metode_pembelian/modal_approval_po' && $restricted === array('Metode_Pembelian.View') && data($event)['id'] === 'PO-1' && in_array(array('where', array('a.no_po', 'PO-1')), $ci->db->where, true) && count($ci->db->writes) === 0, 'modal_approval_po (GET) renders and binds the PO number: ' . $out);
foreach (array(array(3 => $INJ, 4 => '1'), array(3 => '', 4 => '1'), array(3 => 'PO-1', 4 => '3'), array(3 => 'PO-1', 4 => 'x'), array(3 => 'PO-1')) as $segs) { list($event, $out, $error, $ci) = runMp('modal_approval_po', array('segments' => $segs, 'tables' => $tables())); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $ci->db->calls === array() && $out === '', 'modal_approval_po (GET) rejects ' . json_encode($segs)); }
list($event, $out, $error, $ci) = runMp('modal_approval_po', array('segments' => $gseg, 'tables' => array('tran_po_detail' => array()))); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $ci->output->status === 404 && $out === '', 'modal_approval_po (GET) unknown PO is a 404');
list($event, $out, $error, $ci) = runMp('modal_approval_po', array('segments' => $gseg, 'deny' => true, 'tables' => $tables())); check($event['status'] === 0 && $error instanceof MpDenied && $ci->db->calls === array(), 'modal_approval_po (GET) denied before any work');
list($event, , $error) = runMp('modal_approval_po', array('segments' => $gseg, 'query_error' => true, 'tables' => $tables())); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, 'modal_approval_po (GET) query failure');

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

// modal_approval_po (POST, izin Manage).
$ap = array('id' => '1', 'no_po' => 'PO-1', 'status' => 'Y', 'approve_reason' => '', 'nilai_po' => '1000');
writeSuite('modal_approval_po', 'Metode_Pembelian.Manage', $ap,
    array(array(), array('id' => '3') + $ap, array('id' => '') + $ap, array('id' => array('1')) + $ap, array('no_po' => $INJ) + $ap, array('no_po' => '') + $ap, array('status' => 'x') + $ap, array('status' => '') + $ap, array('status' => '0') + $ap, array('status' => 'N', 'approve_reason' => '') + $ap, array('status' => 'N', 'approve_reason' => '  ') + $ap, array('approve_reason' => array('x')) + $ap, array('approve_reason' => str_repeat('a', 1001)) + $ap),
    array('update:tran_po_header'), array('pesan' => 'Process data success. Thanks ...', 'status' => 1, 'id' => '1'), 'Approval 1 / PO-1 / Y',
    array('tables' => $tables()), 'tran_po_header', array($tables(array('status1' => 'Y')), $tables(array('status1' => 'D')), $tables(array('deleted' => 'Y'))));
list(, , , $ci) = runMp('modal_approval_po', array('post' => $ap, 'tables' => $tables())); $u = $ci->db->writes[0][2];
check($u['status1'] === 'Y' && $u['status2'] === 'Y' && $u['reason1'] === '' && $u['approval1_by'] === 'tester' && $u['approval2_by'] === 'tester' && in_array(array('where', array('no_po', 'PO-1')), $ci->db->where, true) && in_array(array('PO-1'), $ci->db->binds, true), 'modal_approval_po approves that PO only (both stages, as before): ' . json_encode($u));
list($event, , , $ci) = runMp('modal_approval_po', array('post' => array('status' => 'N', 'approve_reason' => 'Mahal') + $ap, 'tables' => $tables())); check($event['status'] === 1 && $ci->db->writes[0][2]['status1'] === 'N' && $ci->db->writes[0][2]['reason2'] === 'Mahal' && $GLOBALS['history'] === array('Approval 1 / PO-1 / N'), 'modal_approval_po records a rejection with its reason');
list($event, , , $ci) = runMp('modal_approval_po', array('post' => array('id' => '2') + $ap, 'tables' => $tables(array('total_price' => '5000000')))); check($event['status'] === 1, 'modal_approval_po stage 2 accepts a PO above the threshold');
list($event, , , $ci) = runMp('modal_approval_po', array('post' => array('id' => '2') + $ap, 'tables' => $tables(array('total_price' => '1000')))); check($event['status'] === 0 && data($event)['reason'] === 'locked' && count($ci->db->writes) === 0, 'modal_approval_po stage 2 refuses a PO below the threshold (not in the stage-2 list)');
list($event, , , $ci) = runMp('modal_approval_po', array('post' => array('id' => '2') + $ap, 'tables' => $tables(array('total_price' => '5000000', 'status2' => 'Y')))); check($event['status'] === 0 && data($event)['reason'] === 'locked', 'modal_approval_po stage 2 refuses a PO already decided at stage 2');
list($event, , , $ci) = runMp('modal_approval_po', array('post' => $ap, 'update_fail' => 'tran_po_header', 'tables' => $tables())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && $GLOBALS['history'] === array(), 'modal_approval_po rolls back when the update fails');

// server_side_repeat_po (di controller).
$rpo = array('no_po' => 'PO<1>', 'category' => 'asset', 'nm_supplier' => 'Sup<b>', 'status' => 'WAITING IN', 'status1' => 'Y', 'status2' => 'Y', 'deleted' => 'N', 'total_price' => '1000', 'created_by' => 'adm<in>', 'created_date' => '2026-12-01', 'updated_date' => '2026-12-02');
$rpoTables = array('tran_po_header a' => array($rpo), 'FROM tran_po_header WHERE' => array(array('nm_supplier' => 'Sup<b>')), 'FROM tran_po_detail WHERE' => array(array('nm_barang' => 'mat<s>', 'qty_purchase' => '2', 'price_ref' => '1', 'price_ref_sup' => '1', 'net_price' => '500')));
list($event, $out, $error, $ci) = runMp('server_side_repeat_po', array('tables' => $rpoTables), $dtBase); $j = jr($out); $cell = implode('', $j['data'][0]);
check($event['status'] === 1 && $restricted === array('Metode_Pembelian.View') && data($event)['row_count'] === 1 && $j['draw'] === 1 && strpos($cell, 'PO<1>') === false && strpos($cell, 'PO&lt;1&gt;') !== false && strpos($cell, 'Sup&lt;b&gt;') !== false && strpos($cell, 'MAT&lt;S&gt;') !== false && strpos($cell, 'Nm&lt;adm&lt;in&gt;&gt;') !== false && strpos($cell, 'purchase/print_po/PO%3C1%3E') !== false && strpos($cell, 'edit_po_qty') === false, 'server_side_repeat_po escapes, URL-encodes the print link and returns the row count: ' . $cell);
check(count(array_filter($ci->db->binds, function ($b) { return $b === array('PO<1>'); })) === 2, 'server_side_repeat_po binds the PO number in the detail queries');
list($event, $out, $error, $ci) = runMp('server_side_repeat_po', array('tables' => $rpoTables), array('search' => array('value' => "q'"), 'start' => '5', 'length' => '10', 'order' => array(array('column' => '2', 'dir' => 'asc'))) + $dtBase); $sql = preg_replace('/\s+/', ' ', $ci->db->sqls[2]);
check(strpos($sql, 'ORDER BY a.updated_date DESC, nm_supplier ASC') !== false && preg_match('/LIMIT 5 ?, ?10\s*$/', $sql) && strpos($sql, "q\\'") !== false, 'server_side_repeat_po whitelists the order column, casts the limit and escapes the search: ' . $sql);
list($event, $out, $error, $ci) = runMp('server_side_repeat_po', array('tables' => $rpoTables), array('order' => array(array('column' => '9', 'dir' => 'desc'))) + $dtBase); check(strpos(preg_replace('/\s+/', ' ', $ci->db->sqls[2]), 'ORDER BY a.updated_date DESC, no_po DESC') !== false, 'server_side_repeat_po falls back to no_po for an unknown order column');
foreach ($dtBadForms as $i => $override) { list($event, $out, $error, $ci) = runMp('server_side_repeat_po', array('tables' => $rpoTables), $override + $dtBase); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $out === '' && $ci->db->calls === array(), 'server_side_repeat_po invalid request #' . $i); }
list($event, $out, $error, $ci) = runMp('server_side_repeat_po', array('deny' => true), $dtBase); check($event['status'] === 0 && $error instanceof MpDenied && $out === '', 'server_side_repeat_po denied before any work');
list($event, , $error) = runMp('server_side_repeat_po', array('query_error' => true), $dtBase); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, 'server_side_repeat_po query failure');
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp('server_side_repeat_po', array('tables' => $rpoTables, $fault => true), $dtBase); check($event['status'] === 1 && $error === null, 'server_side_repeat_po survives ' . $fault); }

// query_data_json_repeat_po: rute yang dulu menyambung parameter URL ke SQL kini hanya menolak.
list($event, $out, $error, $ci) = runMp('query_data_json_repeat_po');
check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $ci->output->status === 404 && $out === '' && $ci->db->calls === array() && $restricted === array('Metode_Pembelian.View'), 'query_data_json_repeat_po only rejects (404) and runs no SQL');
list($event, $out, $error, $ci) = runMp('query_data_json_repeat_po', array('deny' => true)); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof MpDenied, 'query_data_json_repeat_po denied before any work');
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error, $ci) = runMp('query_data_json_repeat_po', array($fault => true)); check($event['status'] === 0 && $ci->output->status === 404 && $error === null, 'query_data_json_repeat_po survives ' . $fault); }

// repeat_po_process (izin Add).
$ym = date('ym');
$src = array('no_po' => 'PO-1', 'status' => 'WAITING IN', 'repeat_po' => null, 'valid_date' => date('Y-m-d', strtotime('+30 days')), 'id_supplier' => 'S1', 'category' => 'asset', 'nm_supplier' => 'Sup', 'total_material' => '3', 'total_price' => '1000', 'tax' => '100', 'total_po' => '900', 'discount' => '0', 'net_price' => '900', 'net_plus_tax' => '1000', 'delivery_cost' => '0', 'tgl_dibutuhkan' => '2026-12-30', 'mata_uang' => 'IDR');
$srcDetail = array(array('id' => 10, 'id_barang' => 'B10', 'nm_barang' => 'Mat 10', 'qty_purchase' => '2', 'price_ref' => '1', 'price_ref_sup' => '1', 'moq' => '1', 'satuan' => '21', 'tgl_dibutuhkan' => '2026-12-05', 'lead_time' => '3', 'net_price' => '450', 'total_price' => '900'), array('id' => 11, 'id_barang' => 'B11', 'nm_barang' => 'Mat 11', 'qty_purchase' => '1', 'price_ref' => '1', 'price_ref_sup' => '1', 'moq' => '1', 'satuan' => '21', 'tgl_dibutuhkan' => '2026-12-06', 'lead_time' => '3', 'net_price' => '100', 'total_price' => '100'));
$rtables = function ($over = array(), $detail = null) use ($src, $srcDetail, $ym) { return array('MAX(no_po)' => array(array('maxP' => 'POX' . $ym . '0004')), 'tran_po_header' => array($over + $src), 'tran_po_detail' => $detail === null ? $srcDetail : $detail); };
writeSuite('repeat_po_process', 'Metode_Pembelian.Add', array('no_po' => 'PO-1'), array(array(), array('no_po' => ''), array('no_po' => $INJ), array('no_po' => array('PO-1')), array('no_po' => str_repeat('a', 65))),
    array('insert:tran_po_header', 'insert_batch:tran_po_detail'), array('pesan' => 'Process data success. Thanks ...', 'status' => 1), 'Repeat PO Non-material PO-1, new po number POX' . $ym . '0005',
    array('tables' => $rtables()), 'tran_po_header', array($rtables(array('valid_date' => date('Y-m-d', strtotime('-1 day')))), $rtables(array('valid_date' => '')), $rtables(array('valid_date' => null)), $rtables(array('repeat_po' => 'PO-0')), $rtables(array('status' => 'DELETED'))));
list($event, , , $ci) = runMp('repeat_po_process', array('post' => array('no_po' => 'PO-1'), 'tables' => $rtables())); $w = $ci->db->writes;
check($w[0][2]['no_po'] === 'POX' . $ym . '0005' && $w[0][2]['repeat_po'] === 'PO-1' && $w[0][2]['id_supplier'] === 'S1' && $w[0][2]['total_price'] === '1000' && $w[0][2]['created_by'] === 'tester' && $w[0][2]['npwp'] === '01.081.598.3-431.000' && count($w[1][2]) === 2 && $w[1][2][0]['no_po'] === 'POX' . $ym . '0005' && $w[1][2][0]['id_header'] === 10 && $w[1][2][1]['qty_purchase'] === '1' && in_array(array('tran_po_detail', array('no_po' => 'PO-1', 'deleted' => 'N')), $ci->db->where, true), 'repeat_po_process copies the header and only the live items of that PO: ' . json_encode($w[0][2]));
list($event, , , $ci) = runMp('repeat_po_process', array('post' => array('no_po' => 'PO-1'), 'tables' => $rtables(array(), array()))); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && count($ci->db->writes) === 0, 'repeat_po_process refuses a PO without live items');
foreach (array(array('insert_fail', 'tran_po_header'), array('insert_batch_fail', 'tran_po_detail')) as $f) { list($event, , , $ci) = runMp('repeat_po_process', array('post' => array('no_po' => 'PO-1'), $f[0] => $f[1], 'tables' => $rtables())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true) && $GLOBALS['history'] === array(), 'repeat_po_process rolls back when ' . $f[0] . ' ' . $f[1]); }

// view_tracking_pr (POST ajax, JSON).
$trk = array(array('tipe_dokumen' => 'po<', 'aksi' => 'Create<', 'created_at' => '2026-12-01 10:00:00', 'created_by' => 'u<', 'no_dokumen' => 'PO<1>', 'keterangan' => 'k<b>'));
list($event, $out, $error, $ci) = runMp('view_tracking_pr', array('post' => array('no_pr' => 'PR2612001'), 'tables' => array('tr_tracking_pembelian' => $trk)));
$j = jr($out);
check($event['status'] === 1 && $restricted === array('Metode_Pembelian.View') && data($event)['row_count'] === 1 && $j['status'] === 1 && strpos($j['html'], 'po<') === false && strpos($j['html'], 'PO&lt;') !== false && strpos($j['html'], 'k&lt;b&gt;') !== false && strpos($j['html'], 'u&lt;') !== false && in_array(array('where', array('no_pr', 'PR2612001')), $ci->db->where, true), 'view_tracking_pr escapes the history and filters by that PR: ' . $out);
list($event, $out) = runMp('view_tracking_pr', array('post' => array('no_pr' => 'PR2612001'), 'tables' => array('tr_tracking_pembelian' => array()))); check($event['status'] === 1 && strpos(jr($out)['html'], 'Belum ada riwayat') !== false, 'view_tracking_pr shows the empty-history message');
foreach (array(array(), array('no_pr' => ''), array('no_pr' => $INJ), array('no_pr' => array('PR1')), array('no_pr' => str_repeat('a', 65))) as $bad) { list($event, $out, $error, $ci) = runMp('view_tracking_pr', array('post' => $bad + array('zz' => 1))); $j = jr($out); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && data($event)['outcome'] === 'rejected' && $j['status'] === 0 && strpos($j['html'], 'No PR provided') !== false && $ci->output->status === 200 && $ci->db->calls === array(), 'view_tracking_pr keeps the old JSON answer for ' . json_encode($bad)); }
list($event, $out, $error, $ci) = runMp('view_tracking_pr', array('post' => array('no_pr' => 'PR1'), 'deny' => true)); check($event['status'] === 0 && $error instanceof MpDenied && $out === '' && $ci->db->calls === array(), 'view_tracking_pr denied before any work');
list($event, , $error) = runMp('view_tracking_pr', array('post' => array('no_pr' => 'PR1'), 'query_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, 'view_tracking_pr query failure');
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp('view_tracking_pr', array('post' => array('no_pr' => 'PR1'), $fault => true, 'tables' => array('tr_tracking_pembelian' => $trk))); check($event['status'] === 1 && $error === null && jr($out)['status'] === 1, 'view_tracking_pr survives ' . $fault); }

// ===== Bagian 2: model asli (daftar approval PO) =====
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
foreach (array('1' => 'status1', '2' => 'status2') as $stage => $col) {
    $stage = (string)$stage;
    $m = model(); $m->query_data_json_purchase_order_apporve($stage, "q'", '1', 'desc; DROP TABLE x', '5; DELETE', '10 UNION SELECT 1'); $sql = sqlNorm($m);
    check(strpos($sql, "AND " . $col . " = 'N'") !== false && ($stage === '2') === (strpos($sql, '50000000') !== false) && strpos($sql, 'ORDER BY no_po DESC') !== false && preg_match('/LIMIT 5 ?, ?10\s*$/', $sql) && strpos($sql, 'DROP') === false && strpos($sql, 'UNION SELECT') === false, 'query_data_json_purchase_order_apporve stage ' . $stage . ': ' . $sql);
}
foreach (array('', "1; DROP TABLE x", "1' OR '1'='1", null, '3') as $badStage) { $m = model(); $m->query_data_json_purchase_order_apporve($badStage, '', '1', 'asc', '0', '10'); $sql = sqlNorm($m); check(strpos($sql, 'AND 1 = 0') !== false && strpos($sql, 'DROP') === false && strpos($sql, "OR '1'='1") === false, 'query_data_json_purchase_order_apporve gives an empty list for stage ' . json_encode($badStage)); }
foreach (array('0' => 'no_po', '2' => 'nm_supplier', '9' => 'no_po') as $col => $exp) { $m = model(); $m->query_data_json_purchase_order_apporve('1', '', (string)$col, 'asc', '0', '10'); check(strpos(sqlNorm($m), 'ORDER BY ' . $exp . ' ASC') !== false, 'query_data_json_purchase_order_apporve sort column ' . $col . ' -> ' . $exp); }
$apRow = array('no_po' => 'PO<1>', 'status' => 'WAITING IN', 'total_price' => '1000');
$apTables = array('tran_po_header a' => array($apRow), 'FROM tran_po_header WHERE' => array(array('nm_supplier' => 'Sup<b>')), 'FROM tran_po_detail WHERE' => array(array('nm_barang' => 'mat<s>', 'qty_purchase' => '2', 'net_price' => '500', 'total_price' => '1000')));
$m = model(array('tables' => $apTables)); $_REQUEST = $dtBase + array('id' => '2'); list($count, $out) = runW($m, 'get_data_json_purchase_order_approve'); $j = jr($out); $cell = implode('', $j['data'][0]);
check($count === 1 && $j['draw'] === 1 && strpos($cell, 'PO<1>') === false && strpos($cell, 'PO&lt;1&gt;') !== false && strpos($cell, 'Sup&lt;b&gt;') !== false && strpos($cell, 'MAT&lt;S&gt;') !== false && strpos($cell, "data-id='2'") !== false && strpos($cell, "data-no_po='PO&lt;1&gt;'") !== false && count(array_filter($m->db->binds, function ($b) { return $b === array('PO<1>'); })) === 2, 'get_data_json_purchase_order_approve escapes, binds and returns the row count: ' . $cell);
$m = model(array('tables' => array('tran_po_header a' => array(array('status' => 'DELETED') + $apRow)) + $apTables)); $_REQUEST = $dtBase + array('id' => '1'); runW($m, 'get_data_json_purchase_order_approve'); check(strpos(implode(' ', $m->db->sqls), "AND deleted='N' GROUP BY") === false, 'get_data_json_purchase_order_approve shows every item of a DELETED PO');

echo 'PASS metode_pembelian batch 15: ' . $cases . " controller/model scenarios\n";
