<?php
// Audit Trail Fase 7 batch 12 (metode_pembelian, 6 endpoint): delete_sebagian_po, delete_sebagian_po_new, delete_sebagian_po_new_repeat, delete_semua_po, po_top, save_po_top.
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
    function delete_sebagian_po() { return $this->run('{"status":1}'); }
    function delete_sebagian_po_new() { return $this->run('{"status":1}'); }
    function delete_semua_po() { return $this->run('{"status":1}'); }
    function save_po_top() { return $this->run('{"status":1}'); }
    function po_top() { return $this->run('PO_TOP'); }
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

$INJ = "x' OR '1'='1";

// ===== Bagian 1a: wrapper endpoint yang dikerjakan model =====
// [method, izin, keluaran, opsi, tipe]
$cases_m = array(
    array('delete_sebagian_po', 'Delete', '{"status":1}', array('post' => array('a' => '1')), 'write'),
    array('delete_sebagian_po_new', 'Delete', '{"status":1}', array('post' => array('a' => '1')), 'write'),
    array('delete_semua_po', 'Delete', '{"status":1}', array('post' => array('a' => '1')), 'write'),
    array('save_po_top', 'Manage', '{"status":1}', array('post' => array('a' => '1')), 'write'),
    array('po_top', 'View', 'PO_TOP', array(), 'ajax'),
);
foreach ($cases_m as $c) {
    list($method, $perm, $expected, $opts, $kind) = $c; $perm = 'Metode_Pembelian.' . $perm;
    list($event, $out, $error, $ci) = runMp($method, $opts);
    check($event['status'] === 1 && $out === $expected && $error === null && $restricted === array($perm), $method . ' ok: ' . $out . ' / ' . ($error ? $error->getMessage() : '') . ' / needs ' . implode(',', $restricted));
    check(data($event)['outcome'] === ($kind === 'write' ? 'committed' : 'rendered'), $method . ' outcome');
    list($event, $out, $error, $ci) = runMp($method, $opts + array('deny' => true)); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof MpDenied && $out === '', $method . ' denied before any work');
    list($event, $out, $error) = runMp($method, $opts + array('model_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $out === '', $method . ' failure audited and rethrown');
    list($event, $out, $error) = runMp($method, $opts + array('model_undefined' => true)); check($event['status'] === 0 && data($event)['reason'] === 'exception' && $error instanceof Error, $method . ' Error audited as exception');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, $opts + array($fault => true)); check($event['status'] === 1 && $out === $expected && $error === null, $method . ' survives ' . $fault); }
    if ($kind === 'write') {
        foreach (array('invalid_input' => 'rejected', 'not_found' => 'rejected', 'locked' => 'rejected', 'commit_failed' => 'failed') as $reason => $outcome) {
            list($event, $out) = runMp($method, $opts + array('meta' => array('reason' => $reason))); check($event['status'] === 0 && data($event)['reason'] === $reason && data($event)['outcome'] === $outcome && $out === $expected, $method . ' ' . $reason . ' is audited as ' . $outcome);
        }
    } else {
        list($event, $out, $error, $ci) = runMp($method, $opts + array('meta' => array('reason' => 'invalid_input')));
        check($event['status'] === 0 && $ci->output->status === 400, $method . ' invalid input is a 400');
        list($event, $out, $error, $ci) = runMp($method, $opts + array('meta' => array('reason' => 'not_found')));
        check($event['status'] === 0 && $ci->output->status === 404, $method . ' not found is a 404');
    }
}

// ===== Bagian 1b: penulis di controller (hapus item PO repeat) =====
$poHeader = function ($status = 'WAITING IN', $s1 = 'N', $s2 = 'N') { return array(array('category' => 'asset', 'status' => $status, 'status1' => $s1, 'status2' => $s2, 'no_po' => 'PO-1')); };
$poOk = function ($s1 = 'N', $s2 = 'N', $status = 'WAITING IN') use ($poHeader) { return array('tran_po_header' => $poHeader($status, $s1, $s2), 'tran_po_detail' => array(array('id' => 10, 'no_po' => 'PO-1'))); };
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
$rp = array('id' => '10', 'no_po' => 'PO-1');
writeSuite('delete_sebagian_po_new_repeat', 'Metode_Pembelian.Delete', $rp,
    array(array(), array('no_po' => $INJ) + $rp, array('no_po' => '') + $rp, array('id' => 'x') + $rp, array('id' => '') + $rp, array('id' => array('10')) + $rp, array('id' => '1; DROP') + $rp),
    array('update_batch:tran_po_detail'), array('pesan' => 'Save data success. Thanks ...', 'status' => 1, 'no_po' => 'PO-1'), 'Delete sebagian PO Repeat : PO-1',
    array('tables' => $poOk()), 'tran_po_header', array($poOk('N', 'N', 'COMPLETE'), $poOk('Y', 'Y'), $poOk('Y', 'N'), $poOk('N', 'N', 'DELETED')));
list(, , , $ci) = runMp('delete_sebagian_po_new_repeat', array('post' => $rp, 'tables' => $poOk()));
check($ci->db->writes[0][3] === 'id' && $ci->db->writes[0][2][0]['id'] === 10 && $ci->db->writes[0][2][0]['deleted'] === 'Y' && $ci->db->writes[0][2][0]['deleted_by'] === 'tester' && in_array(array('where', array('no_po', 'PO-1')), $ci->db->where, true) && in_array(array('where', array('deleted', 'N')), $ci->db->where, true), 'delete_sebagian_po_new_repeat marks only that live item of that PO as deleted: ' . json_encode($ci->db->writes));
list($event, , , $ci) = runMp('delete_sebagian_po_new_repeat', array('post' => $rp, 'tables' => array('tran_po_header' => $poHeader(), 'tran_po_detail' => array()))); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && count($ci->db->writes) === 0, 'delete_sebagian_po_new_repeat refuses an item that is not a live item of the PO');
list($event, , , $ci) = runMp('delete_sebagian_po_new_repeat', array('post' => $rp, 'update_batch_fail' => 'tran_po_detail', 'tables' => $poOk())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true), 'delete_sebagian_po_new_repeat rolls back when the update fails');

// ===== Bagian 2: model asli =====
function model($options = array(), $post = array(), $segments = array())
{
    global $scenario, $cases, $history; $scenario = $options + array('post' => $post, 'segments' => $segments); $history = array(); $cases++;
    $m = new Metode_pembelian_model; $m->db = new MpDb; $m->input = new MpInput; $m->uri = new MpUri; $m->auth = new MpAuth; $m->session = new MpSession; $m->load = new MpLoad;
    $m->template = new MpTemplate; $m->master_model = new MpMaster;
    $GLOBALS['ci'] = $m;
    return $m;
}
function runW($m, $method) { ob_start(); $r = $m->$method(); $out = ob_get_clean(); return array($r, $out); }
function txCalls($m) { return implode(',', array_filter($m->db->calls, function ($c) { return preg_match('/^(begin|insert|update|delete|commit|rollback)/', $c); })); }

$ym = date('ym');
$hdrObj = array('category' => 'asset', 'id_supplier' => 'S1', 'nm_supplier' => 'Sup 1', 'status' => 'WAITING IN', 'status1' => 'N', 'status2' => 'N', 'no_po' => 'PO-1');
$items = array(
    array('id' => 10, 'no_po' => 'PO-1', 'id_barang' => 'B10', 'nm_barang' => 'Mat 10', 'qty_purchase' => '2', 'tgl_dibutuhkan' => '2026-12-05', 'moq' => '1'),
    array('id' => 11, 'no_po' => 'PO-1', 'id_barang' => 'B11', 'nm_barang' => 'Mat 11', 'qty_purchase' => '1', 'tgl_dibutuhkan' => '2026-12-06', 'moq' => '1'),
);
$dTables = function ($header = null, $rows = null) use ($hdrObj, $items, $ym) { return array('tran_po_header' => array($header === null ? $hdrObj : $header), 'tran_pr_header' => array(array('maxP' => 'PR' . $ym . '0005')), 'tran_rfq_header' => array(array('maxP' => 'RFQX' . $ym . '0002')), 'tran_po_detail' => $rows === null ? $items : $rows); };
$g = 'PR' . $ym . '0006'; $p1 = 'PR' . $ym . '0006'; $p2 = 'PR' . $ym . '0007'; $rfqNo = 'RFQX' . $ym . '0003';

// delete_sebagian_po (PR + RFQ baru).
$m = model(array('tables' => $dTables()), array('no_po' => 'PO-1', 'checked' => array('10', '11'))); list($r, $out) = runW($m, 'delete_sebagian_po');
check($r === array('id' => 'PO-1', 'row_count' => 2) && jr($out) === array('pesan' => 'Save data success. Thanks ...', 'status' => 1), 'delete_sebagian_po ok: ' . $out . ' / ' . json_encode($r));
check(txCalls($m) === 'begin,update_batch:tran_po_detail,insert_batch:tran_pr_detail,insert_batch:tran_pr_header,insert_batch:tran_rfq_detail,insert:tran_rfq_header,commit,insert_batch:tr_tracking_pembelian' && $history === array('Delete sebagian PO : PO-1'), 'delete_sebagian_po transaction order, history and tracking after commit: ' . txCalls($m));
$w = $m->db->writes;
check($w[0][2][0]['deleted'] === 'Y' && $w[0][2][1]['deleted_by'] === 'tester' && $w[1][2][0]['no_pr'] === $p1 && $w[1][2][1]['no_pr'] === $p2 && $w[1][2][0]['no_pr_group'] === $g && $w[1][2][0]['jenis_pembelian'] === 'po' && $w[1][2][0]['no_rfq'] === $rfqNo && !isset($w[1][2][0]['app_status']) && $w[1][2][0]['qty'] === '2' && $w[1][2][0]['category'] === 'asset', 'delete_sebagian_po returns the items as new PR rows linked to the new RFQ: ' . json_encode($w[1][2]));
check($w[2][2][0]['app_status'] === 'Y' && $w[3][2][0]['hub_rfq'] === $rfqNo . '-001' && $w[3][2][0]['id_supplier'] === 'S1' && $w[3][2][1]['qty'] === '1' && $w[4][2]['no_rfq'] === $rfqNo && $w[4][2]['total_request'] == 3 && $w[4][2]['nm_supplier'] === 'Sup 1', 'delete_sebagian_po creates the RFQ header/detail for that supplier: ' . json_encode($w[4][2]));
check(in_array(array('where', array('no_po', 'PO-1')), $m->db->where, true) && in_array(array('where', array('deleted', 'N')), $m->db->where, true), 'delete_sebagian_po only reads live items of that PO');
// delete_sebagian_po_new (satu item -> PR).
$m = model(array('tables' => $dTables(null, array($items[0]))), array('no_po' => 'PO-1', 'id' => '10')); list($r, $out) = runW($m, 'delete_sebagian_po_new');
check($r === array('id' => 'PO-1', 'row_count' => 1) && txCalls($m) === 'begin,update_batch:tran_po_detail,insert_batch:tran_pr_detail,insert_batch:tran_pr_header,commit,insert_batch:tr_tracking_pembelian' && $history === array('Delete sebagian PO : PO-1'), 'delete_sebagian_po_new ok: ' . txCalls($m));
$w = $m->db->writes; check($w[1][2][0]['no_pr'] === $p1 && $w[1][2][0]['app_status'] === 'Y' && !isset($w[1][2][0]['no_rfq']) && !isset($w[1][2][0]['jenis_pembelian']) && $w[2][2][0]['app_by'] === 'tester', 'delete_sebagian_po_new returns the item as an approved PR: ' . json_encode($w[1][2]));
// delete_semua_po.
$m = model(array('tables' => $dTables()), array('no_po' => 'PO-1')); list($r, $out) = runW($m, 'delete_semua_po');
check($r === array('id' => 'PO-1', 'row_count' => 2) && txCalls($m) === 'begin,update:tran_po_header,update_batch:tran_po_detail,insert_batch:tran_pr_detail,insert_batch:tran_pr_header,commit,insert_batch:tr_tracking_pembelian' && $history === array('Delete semua PO : PO-1 / ' . $g), 'delete_semua_po ok: ' . txCalls($m) . ' / ' . json_encode($history));
$w = $m->db->writes; check($w[0][2]['status'] === 'DELETED' && $w[0][2]['deleted'] === 'Y' && $w[0][2]['deleted_by'] === 'tester' && in_array(array('where', array('no_po', 'PO-1')), $m->db->where, true) && count($w[1][2]) === 2, 'delete_semua_po marks the PO header DELETED and returns every live item');
// penolakan umum.
foreach (array(array('delete_sebagian_po', array('checked' => array('10'))), array('delete_sebagian_po_new', array('id' => '10')), array('delete_semua_po', array())) as $mm) {
    list($fn, $extra) = $mm;
    $okPost = $extra + array('no_po' => 'PO-1');
    foreach (array(array('no_po' => $INJ) + $okPost, array('no_po' => '') + $okPost, array('no_po' => array('PO-1')) + $okPost) as $i => $bad) { $m = model(array('tables' => $dTables()), $bad); list($r, $out) = runW($m, $fn); check($r === array('reason' => 'invalid_input') && jr($out)['status'] === 0 && $m->db->calls === array() && $history === array(), $fn . ' rejects a bad PO number #' . $i); }
    $m = model(array('tables' => array('tran_po_header' => array())), $okPost); list($r, $out) = runW($m, $fn); check($r === array('reason' => 'not_found') && count($m->db->writes) === 0, $fn . ' unknown PO');
    foreach (array(array('status' => 'COMPLETE'), array('status1' => 'Y'), array('status2' => 'Y'), array('status' => 'DELETED')) as $over) { $m = model(array('tables' => $dTables($over + $hdrObj)), $okPost); list($r, $out) = runW($m, $fn); check($r === array('reason' => 'locked') && jr($out)['status'] === 0 && count($m->db->writes) === 0 && $history === array(), $fn . ' refuses a PO in state ' . json_encode($over)); }
    foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) { $m = model(array($fault => true, 'tables' => $dTables()), $okPost); list($r, $out) = runW($m, $fn); check($r === array('reason' => $reason) && jr($out)['status'] === 0 && $history === array() && !in_array('insert_batch:tr_tracking_pembelian', $m->db->calls, true), $fn . ' failure ' . $fault); if ($fault !== 'begin_fail') check(in_array('rollback', $m->db->calls, true), $fn . ' rolls back on ' . $fault); }
    foreach (array(array('update_batch_fail', 'tran_po_detail'), array('insert_batch_fail', 'tran_pr_detail'), array('insert_batch_fail', 'tran_pr_header')) as $f) { $m = model(array($f[0] => $f[1], 'tables' => $dTables()), $okPost); list($r, $out) = runW($m, $fn); check($r === array('reason' => 'write_failed') && in_array('rollback', $m->db->calls, true) && !in_array('commit', $m->db->calls, true) && $history === array(), $fn . ' rolls back when ' . $f[0] . ' ' . $f[1]); }
}
foreach (array(array('checked' => array()), array('checked' => 'x'), array('checked' => array('x')), array('checked' => array('1', array('2'))), array('checked' => 'abc'), array()) as $i => $bad) { $m = model(array('tables' => $dTables()), array('no_po' => 'PO-1') + $bad); list($r, $out) = runW($m, 'delete_sebagian_po'); check($r === array('reason' => 'invalid_input') && $m->db->calls === array(), 'delete_sebagian_po rejects checked ids #' . $i . ' ' . json_encode($bad)); }
foreach (array(array('id' => 'x'), array('id' => ''), array('id' => array('1')), array('id' => '1;2'), array()) as $i => $bad) { $m = model(array('tables' => $dTables()), array('no_po' => 'PO-1') + $bad); list($r, $out) = runW($m, 'delete_sebagian_po_new'); check($r === array('reason' => 'invalid_input') && $m->db->calls === array(), 'delete_sebagian_po_new rejects id #' . $i . ' ' . json_encode($bad)); }
$m = model(array('tables' => $dTables(null, array($items[0]))), array('no_po' => 'PO-1', 'checked' => array('10', '11'))); list($r) = runW($m, 'delete_sebagian_po'); check($r === array('reason' => 'invalid_input') && count($m->db->writes) === 0, 'delete_sebagian_po refuses ids that are not all live items of that PO');
$m = model(array('tables' => $dTables(null, array())), array('no_po' => 'PO-1', 'id' => '99')); list($r) = runW($m, 'delete_sebagian_po_new'); check($r === array('reason' => 'invalid_input') && count($m->db->writes) === 0, 'delete_sebagian_po_new refuses an id that is not a live item of that PO');
$m = model(array('tables' => $dTables(null, array())), array('no_po' => 'PO-1')); list($r, $out) = runW($m, 'delete_semua_po'); check($r === array('id' => 'PO-1', 'row_count' => 0) && txCalls($m) === 'begin,update:tran_po_header,commit,insert_batch:tr_tracking_pembelian', 'delete_semua_po with no live items still marks the PO deleted');

// po_top.
$topTables = array('tran_po_header' => array(array('status' => 'WAITING IN', 'no_po' => 'PO-1')), 'billing_top' => array(array('no_po' => 'PO-1')));
$m = model(array('tables' => $topTables), array(), array(3 => 'PO-1')); list($r, $out) = runW($m, 'po_top');
check($out === 'VIEW:Pembelian/form_top' && $r === array('row_count' => 1) && $m->db->binds === array(array('PO-1')) && strpos($m->db->sqls[0], "a.deleted='N'") !== false, 'po_top renders and binds the PO number: ' . $out);
$m = model(array('tables' => array('tran_po_header' => array(array('status' => 'DELETED', 'no_po' => 'PO-1')))), array(), array(3 => 'PO-1')); list($r, $out) = runW($m, 'po_top'); check($out === 'VIEW:Pembelian/form_top' && strpos($m->db->sqls[0], "a.deleted") === false, 'po_top shows every row of a DELETED PO');
foreach (array(null, '', $INJ, str_repeat('a', 65)) as $bad) { $m = model(array('tables' => $topTables), array(), array(3 => $bad)); list($r, $out) = runW($m, 'po_top'); check($r === array('reason' => 'invalid_input') && $out === '' && $m->db->calls === array(), 'po_top rejects ' . json_encode($bad)); }
$m = model(array('tables' => array('tran_po_header' => array())), array(), array(3 => 'PO-1')); list($r, $out) = runW($m, 'po_top'); check($r === array('reason' => 'not_found') && $out === '', 'po_top unknown PO');

// save_po_top.
$stp = array('no_po' => 'PO-1', 'detail_po' => array(1 => array('group_top' => 'dp', 'progress' => '50', 'value_usd' => '0', 'value_idr' => '1,000', 'keterangan' => 'K', 'jatuh_tempo' => '2026-12-31', 'syarat' => 'S'), 2 => array('progress' => '')));
$stTables = array('tran_po_header' => array(array('status' => 'WAITING IN')), 'billing_top' => array(array('no_po' => 'PO-1', 'category' => 'x', 'term' => 1, 'progress' => '100', 'value_usd' => '0', 'value_idr' => '100', 'keterangan' => 'k', 'jatuh_tempo' => '2026-12-31', 'syarat' => 's', 'created_by' => 'u', 'created_date' => '2026-12-01')));
$m = model(array('tables' => $stTables), $stp); list($r, $out) = runW($m, 'save_po_top');
check($r === array('id' => 'PO-1', 'row_count' => 1) && jr($out) === array('pesan' => 'Save data success. Thanks ...', 'status' => 1) && txCalls($m) === 'begin,delete:billing_top,insert_batch:billing_top,insert_batch:hist_billing_top,commit' && $history === array('Edit PO custom TOP : PO-1'), 'save_po_top ok: ' . $out . ' / ' . txCalls($m));
$w = $m->db->writes;
check(in_array(array('where', array('no_po', 'PO-1')), $m->db->where, true) && in_array(array('where', array('proses_inv', '0')), $m->db->where, true) && in_array(array('where', array('invoice_total', '0')), $m->db->where, true) && count($w[1][2]) === 1 && $w[1][2][1]['term'] === 1 && $w[1][2][1]['category'] === 'pembelian material' && $w[1][2][1]['value_idr'] === '1000' && $w[1][2][1]['keterangan'] === 'k' && $w[1][2][1]['created_by'] === 'tester' && $w[2][2][0]['hist_by'] === 'tester' && $m->db->binds === array(array('PO-1'), array('PO-1')), 'save_po_top only replaces TOP rows that are not invoiced, and archives the old ones: ' . json_encode($w[1][2]));
$stBads = array(array(), array('no_po' => $INJ) + $stp, array('no_po' => '') + $stp, array('detail_po' => 'x') + $stp, array('detail_po' => array(1 => 'x')) + $stp, array('detail_po' => array(1 => array('progress' => 'abc'))) + $stp, array('detail_po' => array(1 => array('progress' => '5', 'value_idr' => 'x'))) + $stp, array('detail_po' => array(1 => array('progress' => '5', 'syarat' => array('x')))) + $stp);
foreach ($stBads as $i => $bad) { $m = model(array('tables' => $stTables), $bad); list($r, $out) = runW($m, 'save_po_top'); check($r === array('reason' => 'invalid_input') && jr($out)['status'] === 0 && !in_array('begin', $m->db->calls, true) && count($m->db->writes) === 0 && $history === array(), 'save_po_top rejects invalid input #' . $i); }
$m = model(array('tables' => array('tran_po_header' => array())), $stp); list($r) = runW($m, 'save_po_top'); check($r === array('reason' => 'not_found') && count($m->db->writes) === 0, 'save_po_top unknown PO');
$m = model(array('tables' => array('tran_po_header' => array(array('status' => 'DELETED'))) + $stTables), $stp); list($r) = runW($m, 'save_po_top'); check($r === array('reason' => 'locked') && count($m->db->writes) === 0, 'save_po_top refuses a DELETED PO');
$m = model(array('tables' => $stTables), array('detail_po' => array()) + $stp); list($r) = runW($m, 'save_po_top'); check($r['row_count'] === 0 && txCalls($m) === 'begin,delete:billing_top,insert_batch:hist_billing_top,commit', 'save_po_top without rows only clears the open TOP rows');
foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) { $m = model(array($fault => true, 'tables' => $stTables), $stp); list($r, $out) = runW($m, 'save_po_top'); check($r === array('reason' => $reason) && jr($out)['status'] === 0 && $history === array(), 'save_po_top failure ' . $fault); if ($fault !== 'begin_fail') check(in_array('rollback', $m->db->calls, true), 'save_po_top rolls back on ' . $fault); }
foreach (array(array('delete_fail', 'billing_top'), array('insert_batch_fail', 'billing_top'), array('insert_batch_fail', 'hist_billing_top')) as $f) { $m = model(array($f[0] => $f[1], 'tables' => $stTables), $stp); list($r) = runW($m, 'save_po_top'); check($r === array('reason' => 'write_failed') && in_array('rollback', $m->db->calls, true) && !in_array('commit', $m->db->calls, true) && $history === array(), 'save_po_top rolls back when ' . $f[0] . ' ' . $f[1]); }

echo 'PASS metode_pembelian batch 12: ' . $cases . " controller/model scenarios\n";
