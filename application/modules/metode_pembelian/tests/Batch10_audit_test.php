<?php
// Audit Trail Fase 7 batch 10 (metode_pembelian, 10 endpoint): modal_detail_pengajuan, modal_pemilihan (GET/POST), modal_hasil_pengajuan, print_hasil_pemilihan,
// approval, server_side_approval, modal_detail_approve, modal_approve (GET/POST), purchase_order, server_side_purchase_order.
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
    function modal_detail_pengajuan() { return $this->run('MODAL_PENGAJUAN'); }
    function print_hasil_pemilihan() { return $this->run('PRINT_PEMILIHAN'); }
    function get_data_json_approval() { $m = $this->run(json_encode(array('draw' => 1))); return $m['row_count']; }
    function modal_detail_approve() { return $this->run('MODAL_DETAIL_APPROVE'); }
    function index_purchase_order() { return $this->run('PAGE_PO'); }
    function get_data_json_purchase_order() { $m = $this->run(json_encode(array('draw' => 1))); return $m['row_count']; }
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

$dt = array('draw' => '1', 'start' => '0', 'length' => '10', 'order' => array(array('column' => '1', 'dir' => 'desc')), 'search' => array('value' => 'a'), 'category' => 'rutin');
$INJ = "x' OR '1'='1";

// ===== Bagian 1a: wrapper endpoint yang dikerjakan model =====
// [method, izin, keluaran, opsi, request, tipe]
$cases_m = array(
    array('modal_detail_pengajuan', 'View', 'MODAL_PENGAJUAN', array(), array(), 'ajax'),
    array('print_hasil_pemilihan', 'View', 'PRINT_PEMILIHAN', array(), array(), 'page'),
    array('server_side_approval', 'View', '{"draw":1}', array(), $dt, 'dt'),
    array('modal_detail_approve', 'View', 'MODAL_DETAIL_APPROVE', array(), array(), 'ajax'),
    array('purchase_order', 'View', 'PAGE_PO', array(), array(), 'page'),
    array('server_side_purchase_order', 'View', '{"draw":1}', array(), $dt, 'dt'),
);
foreach ($cases_m as $c) {
    list($method, $perm, $expected, $opts, $req, $kind) = $c; $perm = 'Metode_Pembelian.' . $perm;
    list($event, $out, $error, $ci) = runMp($method, $opts, $req);
    check($event['status'] === 1 && $out === $expected && $error === null && $restricted === array($perm), $method . ' ok: ' . $out . ' / ' . ($error ? $error->getMessage() : '') . ' / needs ' . implode(',', $restricted));
    check(data($event)['outcome'] === 'rendered', $method . ' outcome');
    list($event, $out, $error, $ci) = runMp($method, $opts + array('deny' => true), $req); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof MpDenied && $out === '', $method . ' denied before any work');
    list($event, $out, $error) = runMp($method, $opts + array('model_error' => true), $req); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $out === '', $method . ' failure audited and rethrown');
    list($event, $out, $error) = runMp($method, $opts + array('model_undefined' => true), $req); check($event['status'] === 0 && data($event)['reason'] === 'exception' && $error instanceof Error, $method . ' Error audited as exception');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, $opts + array($fault => true), $req); check($event['status'] === 1 && $out === $expected && $error === null, $method . ' survives ' . $fault); }
    if ($kind !== 'dt') {
        list($event, $out, $error, $ci) = runMp($method, $opts + array('meta' => array('reason' => 'invalid_input')), $req);
        check($event['status'] === 0 && ($kind === 'page' ? $error instanceof MpExit && $error->getMessage() === 'show_error:400' : $ci->output->status === 400), $method . ' invalid input is a 400');
        list($event, $out, $error, $ci) = runMp($method, $opts + array('meta' => array('reason' => 'not_found')), $req);
        check($event['status'] === 0 && ($kind === 'page' ? $error instanceof MpExit && $error->getMessage() === 'show_error:404' : $ci->output->status === 404), $method . ' not found is a 404');
    }
}
// Halaman yang menolak akses menu (read != 1): dicatat sebagai ditolak, lalu diarahkan ke dashboard.
foreach (array('purchase_order') as $m) {
    list($event, $out, $error) = runMp($m, array('meta' => array('reason' => 'access_denied')));
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && data($event)['outcome'] === 'denied' && $error instanceof MpExit && $error->getMessage() === 'redirect:/dashboard', $m . ' menu access denied is audited and redirected');
}
foreach (array('server_side_approval', 'server_side_purchase_order') as $m) {
    foreach (array('0', 'asset', 'rutin', 'non rutin') as $cat) { list($event) = runMp($m, array(), array('category' => $cat) + $dt); check($event['status'] === 1 && data($event)['row_count'] === 3, $m . ' accepts category ' . $cat); }
    foreach (array('material', "x' OR '1'='1", 'stok', array('x')) as $badCat) { list($event, $out, $error, $ci) = runMp($m, array(), array('category' => $badCat) + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $out === '', $m . ' rejects category ' . json_encode($badCat)); }
    foreach (array(array('order' => array(array('column' => '1', 'dir' => 'asc; DROP'))), array('start' => '0; DELETE'), array('length' => '10 UNION SELECT 1'), array('length' => '0'), array('draw' => 'x'), array('search' => 'x'), array('order' => 'x')) as $i => $override) { list($event, $out, $error, $ci) = runMp($m, array(), $override + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400, $m . ' invalid request #' . $i); }
}

// ===== Bagian 1b: halaman/modal yang dirender di controller =====
// approval (halaman).
list($event, $out, $error, $ci) = runMp('approval');
check($event['status'] === 1 && $out === 'VIEW:Metode_pembelian/approval' && $restricted === array('Metode_Pembelian.View') && data($event)['outcome'] === 'rendered' && data($event)['row_count'] === 1 && $GLOBALS['history'] === array('View approval pemilihan supplier final non material'), 'approval renders and needs View: ' . $out);
list($event, $out, $error, $ci) = runMp('approval', array('deny' => true)); check($event['status'] === 0 && $error instanceof MpDenied && $out === '' && $ci->db->calls === array(), 'approval denied before any work');
list($event, $out, $error, $ci) = runMp('approval', array('no_read' => true)); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && data($event)['outcome'] === 'denied' && $error instanceof MpExit && $error->getMessage() === 'redirect:/dashboard' && $out === '' && $GLOBALS['history'] === array(), 'approval without menu read access is audited and redirected');
list($event, , $error) = runMp('approval', array('query_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, 'approval query failure is audited');
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp('approval', array($fault => true)); check($event['status'] === 1 && $out === 'VIEW:Metode_pembelian/approval' && $error === null, 'approval survives ' . $fault); }

// modal GET: [method, view]
$modals = array(
    array('modal_pemilihan', 'VIEW:Metode_pembelian/modal_pemilihan'),
    array('modal_hasil_pengajuan', 'VIEW:Metode_pembelian/modal_hasil_pengajuan'),
    array('modal_approve', 'VIEW:Metode_pembelian/modal_approve'),
);
foreach ($modals as $mm) {
    list($method, $view) = $mm; $seg = array('segments' => array(3 => 'RFQ-1'));
    list($event, $out, $error, $ci) = runMp($method, $seg);
    check($event['status'] === 1 && $out === $view && $error === null && $restricted === array('Metode_Pembelian.View') && data($event)['outcome'] === 'rendered' && data($event)['id'] === 'RFQ-1' && count($ci->db->writes) === 0, $method . ' (GET) renders and needs View: ' . $out . ' / ' . ($error ? $error->getMessage() : ''));
    check(in_array(array('tran_rfq_header', array('no_rfq' => 'RFQ-1')), $ci->db->where, true) && in_array(array('tran_rfq_detail a', array('a.no_rfq' => 'RFQ-1', 'a.deleted' => 'N')), $ci->db->where, true), $method . ' (GET) passes the RFQ number as a bound value');
    foreach (array(null, '', $INJ, str_repeat('a', 65), '<script>') as $bad) { list($event, $out, $error, $ci) = runMp($method, array('segments' => array(3 => $bad))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $out === '' && $ci->db->calls === array(), $method . ' (GET) rejects ' . json_encode($bad)); }
    list($event, $out, $error, $ci) = runMp($method, $seg + array('tables' => array('tran_rfq_header' => array()))); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $ci->output->status === 404 && $out === '', $method . ' (GET) unknown RFQ is a 404');
    list($event, $out, $error, $ci) = runMp($method, $seg + array('deny' => true)); check($event['status'] === 0 && $error instanceof MpDenied && $out === '' && $ci->db->calls === array(), $method . ' (GET) denied before any work');
    list($event, , $error) = runMp($method, $seg + array('query_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, $method . ' (GET) query failure');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, $seg + array($fault => true)); check($event['status'] === 1 && $out === $view && $error === null, $method . ' (GET) survives ' . $fault); }
}

// modal_pemilihan / modal_approve (POST, izin Manage): tulis di controller.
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
    foreach ($bads as $bad) { list($event, $out, $error, $ci) = runMp($method, array('post' => $bad + array('zz' => 1)) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $error === null && !in_array('begin', $ci->db->calls, true) && count($ci->db->writes) === 0 && jr($out)['status'] === 0, $method . ' invalid ' . json_encode($bad) . ' -> ' . $out); }
    if ($missingTable !== null) { list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'tables' => array($missingTable => array())) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && count($ci->db->writes) === 0 && !in_array('begin', $ci->db->calls, true), $method . ' without ' . $missingTable . ' writes nothing'); }
    if ($lockedTables !== null) { foreach ($lockedTables as $locked) { list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'tables' => $locked) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'locked' && count($ci->db->writes) === 0 && jr($out)['status'] === 0, $method . ' refuses a locked state ' . json_encode($locked['tran_rfq_header'])); } }
    foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
        list($event, $out, $error, $ci) = runMp($method, array('post' => $post, $fault => true) + $extraScenario);
        check($event['status'] === 0 && data($event)['reason'] === $reason && $error === null && jr($out)['status'] === 0 && $history === array(), $method . ' failure ' . $fault . ' -> ' . $out);
        if ($fault === 'begin_fail') check(count($ci->db->writes) === 0, $method . ' no write when begin fails'); else check(in_array('rollback', $ci->db->calls, true), $method . ' rolls back on ' . $fault);
    }
    list($event, , $error) = runMp($method, array('post' => $post, 'query_error' => true) + $extraScenario); check($event['status'] === 0 && $error !== null, $method . ' query failure is audited and rethrown');
}
$two = array('tran_rfq_detail' => array(array('id' => 10), array('id' => 11)));
$hdr = function ($ajuan, $proses = 'Y') use ($two) { return array('tran_rfq_header' => array(array('id' => 1, 'sts_ajuan' => $ajuan, 'sts_process' => $proses)), 'tran_rfq_detail' => $two['tran_rfq_detail']); };
$pem = array('no_rfq' => 'RFQ-1', 'alasan_pemilihan' => 'Termurah', 'team_seleksi' => 'A, B', 'check' => array(10 => '10', 11 => '11'));
writeSuite('modal_pemilihan', 'Metode_Pembelian.Manage', $pem,
    array(array(), array('check' => $pem['check']), array('no_rfq' => $INJ) + $pem, array('no_rfq' => '') + $pem, array('check' => array()) + $pem, array('check' => 'x') + $pem, array('check' => array(1 => 'x')) + $pem, array('check' => array(1 => array('9'))) + $pem,
        array('alasan_pemilihan' => array('x')) + $pem, array('alasan_pemilihan' => str_repeat('a', 2001)) + $pem, array('team_seleksi' => array('x')) + $pem, array('team_seleksi' => str_repeat('a', 2001)) + $pem),
    array('update_batch:tran_rfq_detail', 'update:tran_rfq_header'), array('pesan' => 'Insert purchase order data success. Thanks ...', 'status' => 1), 'Create Pemilihan Supplier RFQ-1',
    array('tables' => $hdr('AJU')), 'tran_rfq_header', array($hdr('OPN', 'N'), $hdr('PRS'), $hdr('APV'), $hdr('CLS'), $hdr('AJU', 'N')));
list(, , , $ci) = runMp('modal_pemilihan', array('post' => $pem, 'tables' => $hdr('AJU')));
$d = $ci->db->writes[0][2]; $h = $ci->db->writes[1][2];
check($ci->db->writes[0][3] === 'id' && count($d) === 2 && $d['10'] === array('id' => '10', 'status' => 'SETUJU', 'setuju_by' => 'tester', 'setuju_date' => $d['10']['setuju_date']) && $h === array('sts_ajuan' => 'APV', 'alasan_pemilihan' => 'Termurah', 'team_seleksi' => 'A, B') && in_array(array('where', array('no_rfq', 'RFQ-1')), $ci->db->where, true), 'modal_pemilihan marks the picked rows SETUJU and moves the RFQ to APV: ' . json_encode($ci->db->writes));
list($event, , , $ci) = runMp('modal_pemilihan', array('post' => $pem, 'tables' => array('tran_rfq_header' => $hdr('AJU')['tran_rfq_header'], 'tran_rfq_detail' => array(array('id' => 10))))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'modal_pemilihan refuses detail ids that do not all belong to that RFQ');
list($event, , , $ci) = runMp('modal_pemilihan', array('post' => $pem, 'update_fail' => 'tran_rfq_header', 'tables' => $hdr('AJU'))); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true), 'modal_pemilihan rolls back when the header update fails');
list($event, , , $ci) = runMp('modal_pemilihan', array('post' => $pem, 'update_batch_fail' => 'tran_rfq_detail', 'tables' => $hdr('AJU'))); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('update:tran_rfq_header', kinds($ci), true), 'modal_pemilihan stops when the detail update fails');
$noText = $pem; unset($noText['alasan_pemilihan'], $noText['team_seleksi']);
list($event, , , $ci) = runMp('modal_pemilihan', array('post' => $noText, 'tables' => $hdr('AJU'))); check($event['status'] === 1 && $ci->db->writes[1][2] === array('sts_ajuan' => 'APV', 'alasan_pemilihan' => '', 'team_seleksi' => ''), 'modal_pemilihan treats missing free text as empty');

$apv = array('no_rfq' => 'RFQ-1', 'category' => 'asset', 'check' => array(10 => '10', 11 => '11'));
writeSuite('modal_approve', 'Metode_Pembelian.Manage', $apv,
    array(array(), array('check' => $apv['check']), array('no_rfq' => $INJ) + $apv, array('no_rfq' => '') + $apv, array('check' => array()) + $apv, array('check' => 'x') + $apv, array('check' => array(1 => 'x')) + $apv),
    array('update_batch:tran_rfq_detail', 'update:tran_rfq_header'), array('pesan' => 'Insert data success. Thanks ...', 'status' => 1), 'Close RFQ RFQ-1',
    array('tables' => $hdr('APV')), 'tran_rfq_header', array($hdr('OPN', 'N'), $hdr('PRS'), $hdr('AJU'), $hdr('CLS'), $hdr('APV', 'N')));
list(, , , $ci) = runMp('modal_approve', array('post' => $apv, 'tables' => $hdr('APV')));
$d = $ci->db->writes[0][2]; $h = $ci->db->writes[1][2];
check($ci->db->writes[0][3] === 'id' && count($d) === 2 && $d['11']['status_apv'] === 'SETUJU' && $d['11']['close_by'] === 'tester' && $d['11']['id'] === '11' && $h === array('sts_ajuan' => 'CLS') && in_array(array('where', array('no_rfq', 'RFQ-1')), $ci->db->where, true), 'modal_approve closes the picked rows and the RFQ: ' . json_encode($ci->db->writes));
list($event, , , $ci) = runMp('modal_approve', array('post' => $apv, 'tables' => array('tran_rfq_header' => $hdr('APV')['tran_rfq_header'], 'tran_rfq_detail' => array(array('id' => 10))))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'modal_approve refuses detail ids that do not all belong to that RFQ');
list($event, , , $ci) = runMp('modal_approve', array('post' => $apv, 'update_fail' => 'tran_rfq_header', 'tables' => $hdr('APV'))); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true), 'modal_approve rolls back when the header update fails');
list($event, , , $ci) = runMp('modal_approve', array('post' => array('no_rfq' => 'RFQ-1', 'check' => $apv['check']), 'tables' => $hdr('APV'))); check($event['status'] === 1, 'modal_approve does not need the category field (it is not used)');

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

foreach (array('query_data_json_approval' => 'no_rfq', 'query_data_json_purchase_order' => 'no_po') as $fn => $fallback) {
    $m = model(); $m->$fn($INJ, "q'", '1', 'desc; DROP TABLE x', '5; DELETE', '10 UNION SELECT 1'); $sql = sqlNorm($m);
    check(strpos($sql, "a.category='x\\' OR \\'1\\'=\\'1'") !== false && strpos($sql, "OR '1'='1") === false && strpos($sql, 'ORDER BY a.updated_date DESC, ' . $fallback . ' DESC') !== false && preg_match('/LIMIT 5 ?, ?10\s*$/', $sql) && strpos($sql, 'DROP') === false && strpos($sql, 'UNION SELECT') === false, $fn . ' escapes category, whitelists order and casts limit: ' . $sql);
}
foreach (array('0' => 'no_rfq', '2' => 'nm_supplier', '9' => 'no_rfq') as $col => $exp) { $m = model(); $m->query_data_json_approval('0', '', (string)$col, 'asc', '0', '10'); check(strpos(sqlNorm($m), 'ORDER BY a.updated_date DESC, ' . $exp . ' ASC') !== false, 'query_data_json_approval sort column ' . $col . ' -> ' . $exp); }
foreach (array('0' => 'nomor', '2' => 'category', '3' => 'nm_supplier', '9' => 'no_po') as $col => $exp) { $m = model(); $m->query_data_json_purchase_order('0', '', (string)$col, 'asc', '0', '10'); check(strpos(sqlNorm($m), 'ORDER BY a.updated_date DESC, ' . $exp . ' ASC') !== false, 'query_data_json_purchase_order sort column ' . $col . ' -> ' . $exp); }

// DataTables approval.
$m = model(array('tables' => array('tran_rfq_header' => array(array('id' => 1, 'no_rfq' => 'RFQ-1', 'nm_supplier' => 'Sup<b>', 'category' => 'asset', 'updated_by' => 'u', 'created_by' => 'cr<u>', 'updated_date' => '2026-12-01', 'created_date' => '2026-12-01', 'sts_ajuan' => 'APV', 'sts_process' => 'Y')))));
$_REQUEST = $dt; list($count, $out) = call($m, 'get_data_json_approval'); $j = jr($out); $cell = implode('', $j['data'][0]);
check($count === 1 && $j['draw'] === 1 && strpos($cell, 'Sup<b>') === false && strpos($cell, 'Sup&lt;b&gt;') !== false && strpos($cell, 'cr&lt;u&gt;') !== false && strpos($cell, 'AJU&lt;') !== false && strpos($cell, "data-no_rfq='RFQ-1'") !== false && strpos($cell, 'approved') !== false && strpos($cell, 'MAT<S>') === false && strpos($cell, 'MAT&lt;S&gt;') !== false, 'get_data_json_approval escapes and returns the row count: ' . $cell);
check(count(array_filter($m->db->binds, function ($b) { return $b === array('RFQ-1'); })) === 2, 'get_data_json_approval binds the RFQ number in both detail queries');
$m = model(); $_REQUEST = $dt; list($count, $out) = call($m, 'get_data_json_approval'); $cell = implode('', jr($out)['data'][0]); check(strpos($cell, 'approved') === false && strpos($cell, 'detailMat') !== false, 'get_data_json_approval hides the approve button unless the RFQ is APV/Y');

// DataTables purchase order.
$po = array('id' => 1, 'no_po' => 'PO-1', 'category' => 'asset', 'nm_supplier' => 'Sup<b>', 'status' => 'WAITING IN', 'status_po' => '', 'status1' => 'N', 'status2' => 'N', 'deleted' => 'N', 'total_price' => '1000', 'created_by' => 'adm<in>', 'created_date' => '2026-12-01', 'updated_date' => '2026-12-02', 'valid_date' => '');
$poTables = array('tran_po_detail b' => array($po), 'FROM tran_po_header WHERE' => array(array('nm_supplier' => 'Sup<b>')), 'FROM tran_po_detail WHERE' => array(array('nm_barang' => 'mat<s>', 'qty_purchase' => '2', 'price_ref' => '1', 'price_ref_sup' => '1', 'net_price' => '500')), 'tran_rfq_detail' => array(array('no_pr' => 'PR<1>')));
$m = model(array('tables' => $poTables)); $_REQUEST = $dt; list($count, $out) = call($m, 'get_data_json_purchase_order'); $j = jr($out); $cell = implode('', $j['data'][0]);
check($count === 1 && $j['draw'] === 1 && strpos($cell, 'Sup<b>') === false && strpos($cell, 'Sup&lt;b&gt;') !== false && strpos($cell, 'MAT&lt;S&gt;') !== false && strpos($cell, 'PR&lt;1&gt;') !== false && strpos($cell, 'Nm&lt;adm&lt;in&gt;&gt;') !== false && strpos($cell, "data-no_po='PO-1'") !== false && strpos($cell, 'delete_po') !== false && strpos($cell, 'edit_po_qty') !== false, 'get_data_json_purchase_order escapes and returns the row count: ' . $cell);
check(count(array_filter($m->db->binds, function ($b) { return $b === array('PO-1'); })) === 2 && in_array(array('tran_rfq_detail', array('no_po' => 'PO-1')), $m->db->where, true), 'get_data_json_purchase_order binds the PO number in the detail queries');
$m = model(array('tables' => array('tran_po_detail b' => array(array('status1' => 'Y', 'status2' => 'Y') + $po)) + $poTables)); $_REQUEST = $dt; list($count, $out) = call($m, 'get_data_json_purchase_order'); $cell = implode('', jr($out)['data'][0]); check(strpos($cell, 'edit_po_qty') === false && strpos($cell, 'delete_po') === false && strpos($cell, '/pembelian/print_po2/PO-1') !== false && strpos($cell, 'close_po') !== false, 'get_data_json_purchase_order keeps the buttons of an approved PO');

// index_purchase_order.
$m = model(); list($r, $out) = call($m, 'index_purchase_order'); check($out === 'VIEW:Pembelian/purchase_order' && $r === array() && $history === array('View purchase order non material'), 'index_purchase_order renders and returns a count: ' . $out);
$m = model(array('no_read' => true)); list($r, $out) = call($m, 'index_purchase_order'); check($r === array('reason' => 'access_denied') && $out === '' && $history === array() && $m->db->calls === array(), 'index_purchase_order without menu read access renders nothing');

// modal_detail_pengajuan / modal_detail_approve.
foreach (array('modal_detail_pengajuan' => 'VIEW:Pembelian/modal_detail_pengajuan', 'modal_detail_approve' => 'VIEW:Pembelian/modal_detail_approve') as $fn => $view) {
    $m = model(array(), array(), array(3 => 'RFQ-1')); list($r, $out) = call($m, $fn);
    check($out === $view && $r['row_count'] === 1 && count($m->db->binds) === 2 && $m->db->binds[0] === array('RFQ-1') && $m->db->binds[1] === array('RFQ-1'), $fn . ' binds the RFQ number in both queries: ' . $out);
    foreach (array(null, '', $INJ, str_repeat('a', 65)) as $bad) { $m = model(array(), array(), array(3 => $bad)); list($r, $out) = call($m, $fn); check($r === array('reason' => 'invalid_input') && $out === '' && $m->db->calls === array(), $fn . ' rejects ' . json_encode($bad)); }
}
$m = model(array(), array(), array(3 => 'RFQ-1')); call($m, 'modal_detail_approve'); check(strpos($m->db->sqls[0], "(b.sts_ajuan = 'APV' OR b.sts_ajuan = 'CLS')") !== false && strpos($m->db->sqls[0], "(a.status='SETUJU' OR a.status='CLOSE')") !== false, 'modal_detail_approve keeps its status filters');

// print_hasil_pemilihan.
$m = model(array(), array(), array(3 => 'RFQ-1')); list($r, $out) = call($m, 'print_hasil_pemilihan');
check($r === array('id' => 'RFQ-1', 'row_count' => 1) && $out === 'VIEW:Print/print_pemilihan_non_material' && $history === array('Print Hasil Pemilihan RFQ RFQ-1') && $m->db->binds === array(array('RFQ-1')), 'print_hasil_pemilihan renders the print view and logs: ' . $out);
foreach (array(null, '', $INJ, str_repeat('a', 65)) as $bad) { $m = model(array(), array(), array(3 => $bad)); list($r, $out) = call($m, 'print_hasil_pemilihan'); check($r === array('reason' => 'invalid_input') && $out === '' && $history === array() && $m->db->calls === array(), 'print_hasil_pemilihan rejects ' . json_encode($bad)); }
$m = model(array('tables' => array('tran_rfq_header' => array())), array(), array(3 => 'RFQ-1')); list($r, $out) = call($m, 'print_hasil_pemilihan'); check($r === array('reason' => 'not_found') && $out === '' && $history === array(), 'print_hasil_pemilihan for an unknown RFQ prints nothing');

echo 'PASS metode_pembelian batch 10: ' . $cases . " controller/model scenarios\n";
