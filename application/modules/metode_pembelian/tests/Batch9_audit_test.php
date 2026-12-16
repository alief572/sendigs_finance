<?php
// Audit Trail Fase 7 batch 9 (metode_pembelian, 10 endpoint): hapus_rfq, save_checked_rfq, changeSpec, perbandingan, server_side_perbandingan,
// add_perbandingan (GET/POST), modal_detail_perbandingan, pengajuan_rfq, pengajuan, server_side_pengajuan.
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
function getAcccesmenu($c) { return array('update' => '1', 'read' => '1', 'approve' => '1'); }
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
    function hapus_rfq() { return $this->run('{"status":1}'); }
    function index_perbandingan() { return $this->run('PAGE_PERBANDINGAN'); }
    function get_data_json_perbandingan() { $m = $this->run(json_encode(array('draw' => 1))); return $m['row_count']; }
    function modal_detail_perbandingan_new() { return $this->run('MODAL_PERBANDINGAN'); }
    function pengajuan_rfq() { return $this->run('{"status":1}'); }
    function index_pengajuan() { return $this->run('PAGE_PENGAJUAN'); }
    function get_data_json_pengajuan() { $m = $this->run(json_encode(array('draw' => 1))); return $m['row_count']; }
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
    $ci->uri = new MpUri; $ci->session = new MpSession;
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
    array('hapus_rfq', 'Delete', '{"status":1}', array(), array(), 'write'),
    array('perbandingan', 'View', 'PAGE_PERBANDINGAN', array(), array(), 'page'),
    array('server_side_perbandingan', 'View', '{"draw":1}', array(), $dt, 'dt'),
    array('modal_detail_perbandingan', 'View', 'MODAL_PERBANDINGAN', array(), array(), 'ajax'),
    array('pengajuan_rfq', 'Manage', '{"status":1}', array(), array(), 'write'),
    array('pengajuan', 'View', 'PAGE_PENGAJUAN', array(), array(), 'page'),
    array('server_side_pengajuan', 'View', '{"draw":1}', array(), $dt, 'dt'),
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
foreach (array('server_side_perbandingan', 'server_side_pengajuan') as $m) {
    foreach (array('0', 'asset', 'rutin', 'non rutin') as $cat) { list($event) = runMp($m, array(), array('category' => $cat) + $dt); check($event['status'] === 1 && data($event)['row_count'] === 3, $m . ' accepts category ' . $cat); }
    foreach (array('material', "x' OR '1'='1", 'stok', array('x')) as $badCat) { list($event, $out, $error, $ci) = runMp($m, array(), array('category' => $badCat) + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $out === '', $m . ' rejects category ' . json_encode($badCat)); }
    foreach (array(array('order' => array(array('column' => '1', 'dir' => 'asc; DROP'))), array('start' => '0; DELETE'), array('length' => '10 UNION SELECT 1'), array('length' => '0'), array('draw' => 'x'), array('search' => 'x'), array('order' => 'x')) as $i => $override) { list($event, $out, $error, $ci) = runMp($m, array(), $override + $dt); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400, $m . ' invalid request #' . $i); }
}

// ===== Bagian 1b: penulis yang ada di controller =====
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
    foreach ($bads as $bad) { list($event, $out, $error, $ci) = runMp($method, array('post' => $bad + array('zz' => 1)) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $error === null && !in_array('begin', $ci->db->calls, true) && count($ci->db->writes) === 0 && jr($out)['status'] !== 1, $method . ' invalid ' . json_encode($bad) . ' -> ' . $out); }
    if ($missingTable !== null) { list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'tables' => array($missingTable => array())) + $extraScenario); check($event['status'] === 0 && in_array(data($event)['reason'], array('not_found', 'invalid_input'), true) && count($ci->db->writes) === 0 && !in_array('begin', $ci->db->calls, true), $method . ' without ' . $missingTable . ' writes nothing'); }
    if ($lockedTables !== null) { list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'tables' => $lockedTables) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'locked' && count($ci->db->writes) === 0, $method . ' refuses a locked state'); }
    foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
        list($event, $out, $error, $ci) = runMp($method, array('post' => $post, $fault => true) + $extraScenario);
        check($event['status'] === 0 && data($event)['reason'] === $reason && $error === null && jr($out)['status'] !== 1 && $history === array(), $method . ' failure ' . $fault . ' -> ' . $out);
        if ($fault === 'begin_fail') check(count($ci->db->writes) === 0, $method . ' no write when begin fails'); else check(in_array('rollback', $ci->db->calls, true), $method . ' rolls back on ' . $fault);
    }
    list($event, , $error) = runMp($method, array('post' => $post, 'query_error' => true) + $extraScenario); check($event['status'] === 0 && $error !== null, $method . ' query failure is audited and rethrown');
}
writeSuite('save_checked_rfq', 'Metode_Pembelian.Add', array('id' => '12', 'flag' => '1'), array(array(), array('id' => '', 'flag' => '1'), array('id' => array('x'), 'flag' => '1'), array('id' => '12'), array('id' => '12', 'flag' => 'x')),
    array('update:tran_pr_detail'), array('pesan' => 'Save process success. Thanks ...', 'status' => 1), 'Check  PR for RFQ : 12', array(), 'tran_pr_detail');
list(, , , $ci) = runMp('save_checked_rfq', array('post' => array('id' => '12', 'flag' => '0'))); check($ci->db->writes[0][2] === array('checklist' => null, 'checklist_by' => 'tester') && in_array(array('where', array('id', '12')), $ci->db->where, true) && $GLOBALS['history'] === array('Uncheck  PR for RFQ : 12'), 'save_checked_rfq unchecks with NULL and scopes to that row');

writeSuite('changeSpec', 'Metode_Pembelian.Manage', array('no_pr' => 'PR1', 'no_rfq' => 'RFQ-1', 'spec' => 'Spek baru'), array(array(), array('no_pr' => $INJ, 'no_rfq' => 'RFQ-1', 'spec' => 's'), array('no_pr' => 'PR1', 'no_rfq' => '', 'spec' => 's'), array('no_pr' => 'PR1', 'no_rfq' => 'RFQ-1'), array('no_pr' => 'PR1', 'no_rfq' => 'RFQ-1', 'spec' => array('x')), array('no_pr' => 'PR1', 'no_rfq' => 'RFQ-1', 'spec' => str_repeat('a', 1001))),
    array('update:tran_pr_detail', 'update:tran_rfq_detail'), array('status' => 1), 'Change spec : PR1/RFQ-1', array(), 'tran_rfq_detail');
list(, , , $ci) = runMp('changeSpec', array('post' => array('no_pr' => 'PR1', 'no_rfq' => 'RFQ-1', 'spec' => 'S')));
check($ci->db->writes[0][2] === array('spec' => 'S') && $ci->db->writes[1][2] === array('spec' => 'S') && in_array(array('where', array('no_pr', 'PR1')), $ci->db->where, true) && in_array(array('where', array('no_rfq', 'RFQ-1')), $ci->db->where, true), 'changeSpec updates the PR detail and the RFQ detail of that PR/RFQ');
list($event, , , $ci) = runMp('changeSpec', array('post' => array('no_pr' => 'PR1', 'no_rfq' => 'RFQ-1', 'spec' => 'S'), 'update_fail' => 'tran_rfq_detail')); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true), 'changeSpec rolls back when the second update fails');

$header = array(1 => array('id' => '1', 'lokasi' => 'GUDANG', 'alamat' => 'Jl X', 'currency' => 'IDR', 'keterangan' => 'ket', 'kurs' => '15,000.50'));
$detail = array(1 => array('detail' => array(1 => array('id' => '10', 'price_ref_sup' => '1,000', 'qty' => '5', 'moq' => '1', 'lead_time' => '7', 'price_ref' => '900', 'harga_idr' => '1,000', 'total_harga' => '5,000', 'tgl_dibutuhkan' => '2026-12-05', 'top' => 'NET 30', 'keterangan' => 'KET'), 2 => array('id' => '11', 'price_ref_sup' => '2', 'qty' => '1', 'moq' => '1', 'lead_time' => '1', 'price_ref' => '2', 'harga_idr' => '2', 'total_harga' => '2', 'tgl_dibutuhkan' => '2026-12-05', 'top' => 't', 'keterangan' => 'k'))));
$perb = array('no_rfq' => 'RFQ-1', 'Header' => $header, 'Detail' => $detail);
$two = array('tran_rfq_detail' => array(array('id' => 10), array('id' => 11)));
writeSuite('add_perbandingan', 'Metode_Pembelian.Manage', $perb, array(array(), array('Header' => $header, 'Detail' => $detail), array('no_rfq' => 'RFQ-1', 'Detail' => $detail), array('no_rfq' => 'RFQ-1', 'Header' => $header), array('no_rfq' => $INJ, 'Header' => $header, 'Detail' => $detail),
    array('Header' => array(1 => array('kurs' => 'abc') + $header[1])) + $perb, array('Header' => array(1 => array('id' => '') + $header[1])) + $perb, array('Detail' => array(1 => array('detail' => array(1 => array('qty' => 'x') + $detail[1]['detail'][1])))) + $perb, array('Detail' => array(1 => array('detail' => 'x'))) + $perb),
    array('update_batch:tran_rfq_header', 'update_batch:tran_rfq_detail'), array('pesan' => 'Insert data success. Thanks ...', 'status' => 1), 'Create Table Perbandingan RFQ-1', array('tables' => $two), 'tran_rfq_header',
    array('tran_rfq_header' => array(array('id' => 1, 'sts_ajuan' => 'APV', 'sts_process' => 'Y')), 'tran_rfq_detail' => $two['tran_rfq_detail']));
list(, , , $ci) = runMp('add_perbandingan', array('post' => $perb, 'tables' => $two));
$h = $ci->db->writes[0][2][1]; $d = $ci->db->writes[1][2];
check($ci->db->writes[0][3] === 'id' && $h['kurs'] === '15000.50' && $h['alamat_supplier'] === 'Jl X' && $h['sts_ajuan'] === 'PRS' && $h['sts_process'] === 'Y' && $h['updated_by'] === 'tester' && count($ci->db->writes[0][2]) === 1
    && count($d) === 2 && $d['12']['price_ref_sup'] === '2' && reset($d)['price_ref_sup'] === '1000' && reset($d)['top'] === 'net 30' && reset($d)['keterangan'] === 'ket', 'add_perbandingan builds header/detail (commas removed, lowercase top/keterangan): ' . json_encode($d));
list($event, , , $ci) = runMp('add_perbandingan', array('post' => $perb, 'tables' => array('tran_rfq_detail' => array(array('id' => 10))))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'add_perbandingan refuses detail ids that do not all belong to that RFQ');
list($event, , , $ci) = runMp('add_perbandingan', array('post' => $perb, 'tables' => array('tran_rfq_header' => array(array('id' => 99, 'sts_ajuan' => 'OPN', 'sts_process' => 'N')), 'tran_rfq_detail' => $two['tran_rfq_detail']))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'add_perbandingan refuses header ids of another RFQ');
list($event, , , $ci) = runMp('add_perbandingan', array('post' => $perb, 'tables' => array('tran_rfq_header' => array(array('id' => 1, 'sts_ajuan' => 'PRS', 'sts_process' => 'Y')), 'tran_rfq_detail' => $two['tran_rfq_detail']))); check($event['status'] === 1, 'add_perbandingan may also edit an RFQ that is already PRS/Y (the edit link)');
list($event, , , $ci) = runMp('add_perbandingan', array('post' => $perb, 'tables' => $two, 'update_batch_fail' => 'tran_rfq_detail')); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && jr($ci->db instanceof MpDb ? '{"status":2}' : '') !== null, 'add_perbandingan rolls back when the detail update fails');
// GET: halaman (View).
list($event, $out, $error, $ci) = runMp('add_perbandingan', array('segments' => array(3 => 'RFQ-1')));
check($event['status'] === 1 && $out === 'VIEW:Metode_pembelian/add_perbandingan' && $restricted === array('Metode_Pembelian.View') && data($event)['outcome'] === 'rendered' && data($event)['id'] === 'RFQ-1', 'add_perbandingan (GET) renders and needs View: ' . $out);
list($event, $out, $error, $ci) = runMp('add_perbandingan', array('segments' => array(3 => $INJ))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $error instanceof MpExit && $ci->db->calls === array(), 'add_perbandingan (GET) rejects a malformed RFQ number');
list($event, $out, $error, $ci) = runMp('add_perbandingan', array('segments' => array(3 => 'RFQ-1'), 'tables' => array('tran_rfq_header' => array()))); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $error instanceof MpExit && $error->getMessage() === 'show_error:404', 'add_perbandingan (GET) for an unknown RFQ is a 404');
list($event, , $error, $ci) = runMp('add_perbandingan', array('segments' => array(3 => 'RFQ-1'), 'deny' => true)); check($event['status'] === 0 && $error instanceof MpDenied && $ci->db->calls === array(), 'add_perbandingan (GET) denied');
list($event, , $error) = runMp('add_perbandingan', array('segments' => array(3 => 'RFQ-1'), 'query_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, 'add_perbandingan (GET) query failure');
list(, , , $ci) = runMp('add_perbandingan', array('segments' => array(3 => 'RFQ-1'))); check($ci->db->where[0] === array('tran_rfq_header', array('no_rfq' => 'RFQ-1')), 'add_perbandingan (GET) passes the RFQ number as a bound value');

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

foreach (array('query_data_json_perbandingan' => 'no_rfq', 'query_data_json_pengajuan' => 'no_rfq') as $fn => $fallback) {
    $m = model(); $m->$fn($INJ, "q'", '1', 'desc; DROP TABLE x', '5; DELETE', '10 UNION SELECT 1'); $sql = sqlNorm($m);
    check(strpos($sql, "a.category='x\\' OR \\'1\\'=\\'1'") !== false && strpos($sql, "OR '1'='1") === false && strpos($sql, 'ORDER BY a.updated_date DESC, no_rfq DESC') !== false && preg_match('/LIMIT 5 ?, ?10\s*$/', $sql) && strpos($sql, 'DROP') === false && strpos($sql, 'UNION SELECT') === false, $fn . ' escapes category, whitelists order and casts limit: ' . $sql);
    foreach (array('0' => 'no_rfq', '2' => 'nm_supplier', '9' => 'no_rfq') as $col => $exp) { $m = model(); $m->$fn('0', '', (string)$col, 'asc', '0', '10'); check(strpos(sqlNorm($m), 'ORDER BY a.updated_date DESC, ' . $exp . ' ASC') !== false, $fn . ' sort column ' . $col . ' -> ' . $exp); }
}
foreach (array('get_data_json_perbandingan', 'get_data_json_pengajuan') as $fn) {
    $m = model(); $_REQUEST = $dt; list($count, $out) = call($m, $fn); $j = jr($out); $cell = implode('', $j['data'][0]);
    check($count === 1 && strpos($cell, 'Sup<b>') === false && strpos($cell, 'Sup&lt;b&gt;') !== false && strpos($cell, 'AJU&lt;') !== false && strpos($cell, "data-no_rfq='RFQ-1'") !== false, $fn . ' escapes and returns the row count: ' . $cell);
    check(count(array_filter($m->db->binds, function ($b) { return $b === array('RFQ-1'); })) === 2, $fn . ' binds the RFQ number in both detail queries');
}
$m = model(); $_REQUEST = $dt; list($count, $out) = call($m, 'get_data_json_perbandingan'); $cell = implode('', jr($out)['data'][0]); check(strpos($cell, 'PR&lt;1&gt;') !== false && strpos($cell, 'MAT&lt;S&gt;') === false && strpos($cell, 'mat&lt;s&gt;') !== false, 'perbandingan escapes the PR number and the material name');
$m = model(array('tables' => array('tran_rfq_header' => array(array('id' => 1, 'no_rfq' => 'RFQ-1', 'nm_supplier' => 's', 'category' => 'rutin', 'updated_by' => 'u', 'created_by' => 'u', 'updated_date' => '2026-12-01', 'created_date' => '2026-12-01', 'sts_ajuan' => 'PRS', 'sts_process' => 'Y')))));
$_REQUEST = $dt; list($count, $out) = call($m, 'get_data_json_perbandingan'); $cell = implode('', jr($out)['data'][0]); check(strpos($cell, "href='/pembelian/add_perbandingan/RFQ-1'") !== false && strpos($cell, "class='btn btn-sm btn-primary ajukan'") !== false, 'perbandingan keeps the edit and submit buttons for a PRS/Y RFQ');
foreach (array('index_perbandingan' => 'VIEW:Pembelian/perbandingan', 'index_pengajuan' => 'VIEW:Pembelian/pengajuan') as $fn => $view) { $m = model(); list($r, $out) = call($m, $fn); check($out === $view && is_array($r) && $r['row_count'] === 1 && $history !== array(), $fn . ' renders and returns a count: ' . $out); }

// modal_detail_perbandingan_new.
$m = model(array(), array(), array(3 => 'RFQ-1')); list($r, $out) = call($m, 'modal_detail_perbandingan_new');
check($out === 'VIEW:Pembelian/modal_detail_perbandingan_by_material' && $r['row_count'] === 1 && count($m->db->binds) === 2 && $m->db->binds[0] === array('RFQ-1') && $m->db->binds[1] === array('RFQ-1'), 'modal_detail_perbandingan_new binds the RFQ number in both queries');
foreach (array(null, '', $INJ, str_repeat('a', 65)) as $bad) { $m = model(array(), array(), array(3 => $bad)); list($r, $out) = call($m, 'modal_detail_perbandingan_new'); check($r === array('reason' => 'invalid_input') && $out === '' && $m->db->calls === array(), 'modal_detail_perbandingan_new rejects ' . json_encode($bad)); }

// hapus_rfq: hanya RFQ terbuka; transaksi terperiksa; history + tracking setelah commit.
$seg = array(3 => 'RFQ-1');
$m = model(array(), array(), $seg); list($r, $out) = call($m, 'hapus_rfq');
check($r === array('id' => 'RFQ-1', 'row_count' => 1) && jr($out) === array('pesan' => 'Save process success. Thanks ...', 'status' => 1, 'no_po' => 'RFQ-1'), 'hapus_rfq ok: ' . $out . ' / ' . json_encode($r));
check(implode(',', array_filter($m->db->calls, function ($c) { return preg_match('/^(begin|update|commit|insert)/', $c); })) === 'begin,update:tran_pr_detail,update:tran_rfq_header,commit,insert_batch:tr_tracking_pembelian', 'hapus_rfq transaction order and tracking after commit: ' . implode(',', $m->db->calls));
check($m->db->writes[0][2] === array('no_rfq' => null, 'jenis_pembelian' => null, 'checklist' => null, 'checklist_by' => null) && $m->db->writes[1][2]['deleted'] === 'Y' && $m->db->writes[1][2]['deleted_by'] === 'tester' && in_array(array('where', array('no_rfq', 'RFQ-1')), $m->db->where, true) && $history === array('Delete RFQ RFQ-1'), 'hapus_rfq soft-deletes that RFQ and frees its PR rows');
foreach (array(null, '', $INJ, str_repeat('a', 65)) as $bad) { $m = model(array(), array(), array(3 => $bad)); list($r, $out) = call($m, 'hapus_rfq'); check($r['reason'] === 'invalid_input' && jr($out)['status'] === 0 && count($m->db->writes) === 0, 'hapus_rfq rejects ' . json_encode($bad)); }
$m = model(array('tables' => array('tran_rfq_header' => array())), array(), $seg); list($r) = call($m, 'hapus_rfq'); check($r['reason'] === 'not_found' && count($m->db->writes) === 0, 'hapus_rfq unknown RFQ');
foreach (array(array('APV', 'Y'), array('PRS', 'Y'), array('OPN', 'Y')) as $st) { $m = model(array('tables' => array('tran_rfq_header' => array(array('no_rfq' => 'RFQ-1', 'sts_ajuan' => $st[0], 'sts_process' => $st[1])))), array(), $seg); list($r, $out) = call($m, 'hapus_rfq'); check($r['reason'] === 'locked' && count($m->db->writes) === 0 && jr($out)['status'] === 0, 'hapus_rfq refuses an RFQ in state ' . implode('/', $st) . ' (the UI only offers delete for OPN/N)'); }
foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) { $m = model(array($fault => true), array(), $seg); list($r, $out) = call($m, 'hapus_rfq'); check($r['reason'] === $reason && jr($out)['status'] === 0 && $history === array() && !in_array('insert_batch:tr_tracking_pembelian', $m->db->calls, true), 'hapus_rfq failure ' . $fault); if ($fault !== 'begin_fail') check(in_array('rollback', $m->db->calls, true), 'hapus_rfq rolls back on ' . $fault); }
$m = model(array('update_fail' => 'tran_rfq_header'), array(), $seg); list($r) = call($m, 'hapus_rfq'); check($r['reason'] === 'write_failed' && in_array('rollback', $m->db->calls, true) && !in_array('commit', $m->db->calls, true), 'hapus_rfq rolls back when the header update fails');

// pengajuan_rfq: RFQ harus PRS/Y.
$m = model(array('tables' => array('tran_rfq_header' => array(array('no_rfq' => 'RFQ-1', 'sts_ajuan' => 'PRS', 'sts_process' => 'Y')))), array(), $seg); list($r, $out) = call($m, 'pengajuan_rfq');
check($r === array('id' => 'RFQ-1', 'row_count' => 1) && jr($out) === array('pesan' => 'Save process success. Thanks ...', 'status' => 1) && $m->db->writes[0][2]['sts_ajuan'] === 'AJU' && $m->db->writes[0][2]['updated_by'] === 'tester' && in_array(array('where', array('no_rfq', 'RFQ-1')), $m->db->where, true) && $history === array('Pengajuan Purchasing RFQ RFQ-1'), 'pengajuan_rfq submits a PRS/Y RFQ: ' . $out);
check(implode(',', array_filter($m->db->calls, function ($c) { return preg_match('/^(begin|update|commit|insert)/', $c); })) === 'begin,update:tran_rfq_header,commit,insert_batch:tr_tracking_pembelian', 'pengajuan_rfq transaction order: ' . implode(',', $m->db->calls));
foreach (array(null, '', $INJ) as $bad) { $m = model(array(), array(), array(3 => $bad)); list($r, $out) = call($m, 'pengajuan_rfq'); check($r['reason'] === 'invalid_input' && jr($out)['status'] === 0 && count($m->db->writes) === 0, 'pengajuan_rfq rejects ' . json_encode($bad)); }
$m = model(array('tables' => array('tran_rfq_header' => array())), array(), $seg); list($r) = call($m, 'pengajuan_rfq'); check($r['reason'] === 'not_found' && count($m->db->writes) === 0, 'pengajuan_rfq unknown RFQ');
foreach (array(array('OPN', 'N'), array('AJU', 'Y'), array('APV', 'Y')) as $st) { $m = model(array('tables' => array('tran_rfq_header' => array(array('no_rfq' => 'RFQ-1', 'sts_ajuan' => $st[0], 'sts_process' => $st[1])))), array(), $seg); list($r) = call($m, 'pengajuan_rfq'); check($r['reason'] === 'locked' && count($m->db->writes) === 0, 'pengajuan_rfq refuses an RFQ in state ' . implode('/', $st) . ' (submitted twice or not yet compared)'); }
foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) { $m = model(array($fault => true, 'tables' => array('tran_rfq_header' => array(array('no_rfq' => 'RFQ-1', 'sts_ajuan' => 'PRS', 'sts_process' => 'Y')))), array(), $seg); list($r, $out) = call($m, 'pengajuan_rfq'); check($r['reason'] === $reason && jr($out)['status'] === 0 && $history === array(), 'pengajuan_rfq failure ' . $fault); }

echo 'PASS metode_pembelian batch 9: ' . $cases . " controller/model scenarios\n";
