<?php
// Audit Trail Fase 7 batch 8 (metode_pembelian, 10 endpoint RFQ): server_side_rfq, add_rfq, server_side_list_pr, save_rfq, modal_detail_rfq,
// modal_edit_rfq, modal_edit_rfq_print, update_rfq, cancel_sebagian_rfq, print_rfq. Bagian 1: controller + recorder asli dengan model palsu.
// Bagian 2: Metode_pembelian_model asli dengan DB fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array(); $tmpRoot = sys_get_temp_dir() . '/mpb8_' . getmypid();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $d = $GLOBALS['scenario']['deny'] ?? null; return !$d || ($d !== true && $d !== $permission); }
function base_url($path = '') { return '/' . $path; }
function show_error($message, $status = 500) { throw new MpExit('show_error:' . $status); }
function history($message = '') { $GLOBALS['history'][] = $message; }
function getAcccesmenu($c) { return array('update' => '1', 'read' => '1'); }
function color_status_purchase($s) { return array('color' => '#000', 'status' => 'OPN<'); }
function akses_server_side() { return 'koneksi'; }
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
    public $calls = array(); public $writes = array(); public $binds = array(); public $sqls = array(); public $where = array(); private $table = '';
    function __call($name, $args)
    {
        if ($name === 'from') $this->table = explode(' ', $args[0])[0];
        if ($name === 'where_in') $this->where[] = array('where_in', $args);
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
            'tran_rfq_header' => array(array('no_rfq' => 'RFQ-1', 'nm_supplier' => 'Sup<b>', 'category' => 'asset', 'updated_by' => 'usr<i>', 'updated_date' => '2026-12-01 10:00:00', 'sts_ajuan' => 'OPN', 'sts_process' => 'N', 'id_supplier' => 'S1')),
            'tran_rfq_detail' => array(array('nm_barang' => 'mat<s>', 'qty' => '5', 'tgl_dibutuhkan' => '2026-12-05', 'id_barang' => 'B1', 'no_rfq' => 'RFQ-1', 'spec' => 'sp', 'category' => 'x', 'no_pr' => 'PR1', 'tgl_pr' => '2026-12-01')),
            'tran_pr_detail' => array(array('id' => 1, 'id_barang' => 'B1', 'nm_barang' => 'Barang', 'purchase' => '5', 'tgl_dibutuhkan' => '2026-12-05', 'spec' => 's', 'info' => 'i')),
            'supplier' => array(array('id_supplier' => 'S1', 'nm_supplier' => 'Sup One')),
            'new_supplier' => array(array('id_supplier' => 'S1', 'nm_supplier' => 'Sup One')),
            'groups' => array(array('id' => 1, 'name' => 'g')),
            'rutin_non_planning_header' => array(array('no_pr' => 'PR1', 'id' => 9, 'created_by' => 7, 'no_pengajuan' => 'N1', 'document' => '', 'created_date' => '2026-12-01')),
            'material_planning_base_on_produksi' => array(array('no_pr' => 'PR1', 'id' => 9, 'created_by' => 7, 'so_number' => 'SO1')),
            'tran_pr_header' => array(array('no_pr' => 'PR1', 'id' => 9, 'created_by' => 7)),
        );
        foreach ($d as $needle => $rows) { if (stripos($key, $needle) !== false) return $rows; }
        return array(array('no_pr' => 'PR<1>', 'tgl_pr' => '2026-12-01', 'category' => 'material', 'request_by' => 'by<u>', 'request_date' => '2026-12-01 10:00:00', 'so_number' => 'SO1'));
    }
    function query($sql, $binds = false) { $this->calls[] = 'query'; $this->sqls[] = $sql; if (is_array($binds)) $this->binds[] = $binds; return new MpResult($this->rows($sql)); }
    function get_where($table, $where = array()) { $this->calls[] = 'get_where:' . $table; $this->where[] = array($table, $where); return new MpResult($this->rows($table)); }
    function get($table = null) { $this->calls[] = 'get:' . $this->table; return new MpResult($this->rows($this->table)); }
    private function write($kind, $table, $data, $where = null)
    {
        $this->calls[] = $kind . ':' . $table; $this->writes[] = array($kind, $table, $data, $where);
        $f = $GLOBALS['scenario'][$kind . '_fail'] ?? null;
        return $f === null ? true : $f !== $table;
    }
    function insert($t, $d) { return $this->write('insert', $t, $d); }
    function insert_batch($t, $d) { $r = $this->write('insert_batch', $t, $d); return $r ? count($d) : false; }
    function update($t, $d, $w = null) { return $this->write('update', $t, $d, $w); }
    function delete($t, $w = null) { return $this->write('delete', $t, null, $w); }
    function trans_begin() { $this->calls[] = 'begin'; return empty($GLOBALS['scenario']['begin_fail']); }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { $this->calls[] = 'commit'; return empty($GLOBALS['scenario']['commit_fail']); }
    function trans_rollback() { $this->calls[] = 'rollback'; return true; }
    function trans_start() { $this->calls[] = 'trans_start'; }
    function trans_complete() { $this->calls[] = 'trans_complete'; }
    function escape($v) { return "'" . addslashes((string)$v) . "'"; }
    function escape_like_str($s) { return str_replace(array('%', '_', "'"), array('\\%', '\\_', "\\'"), (string)$s); }
}
class MpAuth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new MpDenied('Denied'); } function user_id() { return 7; } function user_name() { return 'tester'; } }
class MpOutput { public $status = 200; function set_status_header($code) { $this->status = $code; return $this; } }
class MpInput
{
    function post($key = null) { $p = $GLOBALS['scenario']['post'] ?? array(); if ($key === null) return $p ?: false; return $p[$key] ?? null; }
    function is_ajax_request() { return empty($GLOBALS['scenario']['not_ajax']); }
    function ip_address() { return '127.0.0.1'; }
}
class MpUri { function segment($n) { return $GLOBALS['scenario']['segments'][$n] ?? ($n === 1 ? 'metode_pembelian' : null); } }
class MpSession { public $userdata = array('ORI_User' => array('username' => 'tester')); function userdata($key = null) { return array('username' => 'tester'); } }
class MpLoad { function library($name, $config = null) {} function helper($name) {} function model($name) {} function view($v, $d = array()) { echo 'VIEW:' . $v; } }
class MpTemplate { function title($t) {} function set($k, $v = null) { return $this; } function render($view) { echo 'VIEW:' . $view; } }
class MpMaster { function getArray($table, $where, $k, $v) { return array(); } }
class MpFakeModel
{
    private function run($name, $echo)
    {
        global $scenario;
        if (!empty($scenario['model_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['model_undefined'])) throw new Error('Call to undefined function getAcccesmenu()');
        echo $echo;
        return $scenario['meta'] ?? array('row_count' => 3, 'id' => 'RFQ-1');
    }
    function get_data_json_rfq() { $m = $this->run('rfq', json_encode(array('draw' => 1))); return $m['row_count']; }
    function get_data_json_list_pr() { $m = $this->run('lpr', json_encode(array('draw' => 1))); return $m['row_count']; }
    function add_rfq() { return $this->run('add', 'ADD_RFQ'); }
    function save_rfq() { return $this->run('save', '{"status":1}'); }
    function modal_detail_rfq() { return $this->run('md', 'MODAL_DETAIL'); }
    function modal_edit_rfq() { return $this->run('me', 'MODAL_EDIT'); }
    function modal_edit_rfq_print() { return $this->run('mp', 'MODAL_PRINT'); }
    function update_rfq() { return $this->run('upd', '{"status":1}'); }
    function cancel_sebagian_rfq() { return $this->run('cancel', '{"status":1}'); }
    function print_rfq() { return $this->run('print', 'PRINTED'); }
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

$dtRfq = array('draw' => '1', 'start' => '0', 'length' => '10', 'order' => array(array('column' => '1', 'dir' => 'desc')), 'search' => array('value' => 'a'), 'category' => 'rutin');
$dtPr = array('category' => 'material') + $dtRfq;

// ===== Bagian 1: wrapper controller =====
// [method, izin, keluaran sukses, opsi, request, tipe]; tipe: dt (DataTables), page (show_error), ajax (modal), write (model merespons sendiri)
$cases_c = array(
    array('server_side_rfq', 'Metode_Pembelian.View', '{"draw":1}', array(), $dtRfq, 'dt'),
    array('add_rfq', 'Metode_pembelian.View', 'ADD_RFQ', array(), array(), 'page'),
    array('server_side_list_pr', 'Metode_Pembelian.View', '{"draw":1}', array(), $dtPr, 'dt'),
    array('save_rfq', 'Metode_Pembelian.Add', '{"status":1}', array('post' => array('check' => array('PR1'))), array(), 'write'),
    array('modal_detail_rfq', 'Metode_Pembelian.View', 'MODAL_DETAIL', array(), array(), 'ajax'),
    array('modal_edit_rfq', 'Metode_Pembelian.View', 'MODAL_EDIT', array(), array(), 'ajax'),
    array('modal_edit_rfq_print', 'Metode_Pembelian.View', 'MODAL_PRINT', array(), array(), 'ajax'),
    array('update_rfq', 'Metode_Pembelian.Manage', '{"status":1}', array('post' => array('no_rfq' => 'RFQ-1')), array(), 'write'),
    array('cancel_sebagian_rfq', 'Metode_Pembelian.Manage', '{"status":1}', array(), array(), 'write'),
    array('print_rfq', 'Metode_Pembelian.View', 'PRINTED', array(), array(), 'page'),
);
foreach ($cases_c as $c) {
    list($method, $perm, $expected, $opts, $req, $kind) = $c;
    $perm = str_replace('Metode_pembelian.', 'Metode_Pembelian.', $perm);
    list($event, $out, $error, $ci) = runMp($method, $opts, $req);
    check($event['status'] === 1 && $out === $expected && $error === null && $restricted === array($perm), $method . ' ok: ' . $out . ' / ' . ($error ? $error->getMessage() : '') . ' / needs ' . implode(',', $restricted));
    check(data($event)['outcome'] === ($kind === 'write' ? 'committed' : 'rendered'), $method . ' outcome ' . data($event)['outcome']);
    list($event, $out, $error, $ci) = runMp($method, $opts + array('deny' => true), $req);
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof MpDenied && $out === '' && count($ci->db->writes) === 0, $method . ' denied before any work');
    list($event, $out, $error) = runMp($method, $opts + array('model_error' => true), $req);
    check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $out === '', $method . ' failure audited and rethrown');
    list($event, $out, $error) = runMp($method, $opts + array('model_undefined' => true), $req);
    check($event['status'] === 0 && data($event)['reason'] === 'exception' && $error instanceof Error, $method . ' Error is audited as exception');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, $opts + array($fault => true), $req); check($event['status'] === 1 && $out === $expected && $error === null, $method . ' survives ' . $fault); }
    if ($kind === 'write') {
        list($event, $out, $error) = runMp($method, $opts + array('meta' => array('reason' => 'invalid_input')), $req);
        check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && data($event)['outcome'] === 'rejected' && $out === $expected, $method . ' rejected input is audited and the model response is not duplicated');
        list($event, $out, $error) = runMp($method, $opts + array('meta' => array('reason' => 'commit_failed')), $req);
        check($event['status'] === 0 && data($event)['reason'] === 'commit_failed' && data($event)['outcome'] === 'failed', $method . ' failed commit is audited as failed');
        list($event, $out, $error) = runMp($method, $opts + array('meta' => array('reason' => 'locked')), $req);
        check(data($event)['outcome'] === 'rejected' && data($event)['reason'] === 'locked', $method . ' locked is a rejection');
    } elseif ($kind !== 'dt') {
        list($event, $out, $error, $ci) = runMp($method, $opts + array('meta' => array('reason' => 'invalid_input')), $req);
        check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && data($event)['outcome'] === 'rejected' && ($kind === 'page' ? $error instanceof MpExit && $error->getMessage() === 'show_error:400' : $ci->output->status === 400), $method . ' invalid input is a 400');
        list($event, $out, $error, $ci) = runMp($method, $opts + array('meta' => array('reason' => 'not_found')), $req);
        check($event['status'] === 0 && data($event)['reason'] === 'not_found' && ($kind === 'page' ? $error instanceof MpExit && $error->getMessage() === 'show_error:404' : $ci->output->status === 404), $method . ' not found is a 404');
    }
}
list($event) = runMp('server_side_rfq', array(), $dtRfq); check(data($event)['row_count'] === 3, 'server_side_rfq reports row_count');
// modal_edit_rfq_print: POST = simpan (Manage), GET = tampil (View).
list($event, $out, $error) = runMp('modal_edit_rfq_print', array('post' => array('no_rfq' => 'RFQ-1', 'incoterms' => 'FOB')));
check($event['status'] === 1 && data($event)['outcome'] === 'committed' && $restricted === array('Metode_Pembelian.Manage') && $out === 'MODAL_PRINT', 'modal_edit_rfq_print POST saves and needs Manage');
list($event, $out, $error) = runMp('modal_edit_rfq_print', array('post' => array('no_rfq' => 'RFQ-1'), 'deny' => true)); check($event['status'] === 0 && $error instanceof MpDenied && $restricted === array('Metode_Pembelian.Manage'), 'modal_edit_rfq_print POST denied');

// DataTables: kategori per endpoint dan bentuk request divalidasi.
foreach (array('0', 'asset', 'rutin', 'non rutin') as $cat) { list($event) = runMp('server_side_rfq', array(), array('category' => $cat) + $dtRfq); check($event['status'] === 1, 'server_side_rfq accepts category ' . $cat); }
foreach (array('0', 'material', 'stok', 'departemen', 'asset') as $cat) { list($event) = runMp('server_side_list_pr', array(), array('category' => $cat) + $dtPr); check($event['status'] === 1, 'server_side_list_pr accepts category ' . $cat); }
foreach (array(array('server_side_rfq', $dtRfq, array('material', "x' OR '1'='1", 'stok', array('x'))), array('server_side_list_pr', $dtPr, array('rutin', "x' OR '1'='1", 'non rutin', array('x')))) as $c) {
    foreach ($c[2] as $badCat) { list($event, $out, $error, $ci) = runMp($c[0], array(), array('category' => $badCat) + $c[1]); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $out === '' && $ci->db->calls === array(), $c[0] . ' rejects category ' . json_encode($badCat)); }
    foreach (array(array('order' => array(array('column' => '1', 'dir' => 'asc; DROP'))), array('start' => '0; DELETE'), array('length' => '10 UNION SELECT 1'), array('length' => '0'), array('draw' => 'x'), array('search' => 'x'), array('order' => 'x')) as $i => $override) {
        list($event, $out, $error, $ci) = runMp($c[0], array(), $override + $c[1]); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400, $c[0] . ' invalid request #' . $i);
    }
}

// ===== Bagian 2: model asli =====
@mkdir($tmpRoot . '/application/views/Print', 0777, true);
file_put_contents($tmpRoot . '/application/views/Print/print_rfq_ast_rtn.php', '<?php function print_rfq($n, $no, $k, $u) { echo "PRINT:" . $no . ":" . $u; }');
$_SERVER['DOCUMENT_ROOT'] = $tmpRoot;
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
$INJ = "x' OR '1'='1";

// query_data_json_rfq: kategori di-escape, ORDER/LIMIT whitelist.
$m = model(); $m->query_data_json_rfq($INJ, "q'", '1', 'desc; DROP TABLE x', '5; DELETE', '10 UNION SELECT 1');
$sql = sqlNorm($m); check(strpos($sql, "a.category='x\\' OR \\'1\\'=\\'1'") !== false && strpos($sql, "OR '1'='1") === false && strpos($sql, 'ORDER BY a.updated_date DESC, no_rfq DESC') !== false && preg_match('/LIMIT 5 ?, ?10\s*$/', $sql) && strpos($sql, 'DROP') === false && strpos($sql, 'UNION SELECT') === false, 'query_data_json_rfq escapes category and whitelists order/limit: ' . $sql);
foreach (array('0' => 'nomor', '2' => 'category', '7' => 'no_rfq') as $col => $exp) { $m = model(); $m->query_data_json_rfq('0', '', (string)$col, 'asc', '0', '10'); check(strpos(sqlNorm($m), 'ORDER BY a.updated_date DESC, ' . $exp . ' ASC') !== false, 'rfq sort column ' . $col); }
$m = model(); $m->query_data_json_list_pr('0', '', '0', 'desc', '5; DELETE', '10 UNION SELECT 1'); $sql = sqlNorm($m); check(preg_match('/LIMIT 5 ?, ?10\s*$/', $sql) && strpos($sql, 'UNION SELECT') === false, 'query_data_json_list_pr casts LIMIT: ' . $sql);

// get_data_json_rfq / get_data_json_list_pr: keluaran di-escape, jumlah baris dikembalikan.
$m = model(); $_REQUEST = $dtRfq; list($count, $out) = call($m, 'get_data_json_rfq'); $j = json_decode($out, true); $cell = implode('', $j['data'][0]);
check($count === 1 && strpos($cell, 'Sup<b>') === false && strpos($cell, 'Sup&lt;b&gt;') !== false && strpos($cell, 'MAT&lt;S&gt;') !== false && strpos($cell, 'usr&lt;i&gt;') !== false && strpos($cell, "data-no_rfq='RFQ-1'") !== false && strpos($cell, 'OPN&lt;') !== false, 'get_data_json_rfq escapes and returns the row count: ' . $cell);
check(count(array_filter($m->db->binds, function ($b) { return $b === array('RFQ-1'); })) === 2, 'get_data_json_rfq binds the RFQ number in both detail queries');
$m = model(array('tables' => array('rutin_non_planning_detail' => array(array('nm_barang' => 'Brg<x>', 'qty' => '3')), 'rutin_non_planning_header' => array(array('no_pr' => 'PR<1>', 'tgl_pr' => '2026-12-01', 'category' => 'departemen', 'request_by' => 'by<u>', 'request_date' => '2026-12-01 10:00:00', 'so_number' => 'SO1', 'document' => ''))))); $_REQUEST = array('category' => 'departemen') + $dtPr; list($count, $out) = call($m, 'get_data_json_list_pr'); $j = json_decode($out, true); $cell = implode('', $j['data'][0]);
check($count === 1 && strpos($cell, 'PR<1>') === false && strpos($cell, 'PR&lt;1&gt;') !== false && strpos($cell, 'BY&lt;U&gt;') !== false && strpos($cell, 'Brg&lt;x&gt;') !== false, 'get_data_json_list_pr escapes and returns the row count: ' . $cell);

// add_rfq, modal_detail_rfq, modal_edit_rfq.
$m = model(); list($r, $out) = call($m, 'add_rfq'); check($out === 'VIEW:add_rfq' && $r['row_count'] === 1, 'add_rfq renders and reports a count');
$m = model(array(), array(), array(3 => 'RFQ-1')); list($r, $out) = call($m, 'modal_detail_rfq'); check($out === 'VIEW:Pembelian/modal_detail_rfq' && $r['row_count'] === 1 && count($m->db->binds) === 2 && $m->db->binds[0] === array('RFQ-1'), 'modal_detail_rfq binds the RFQ number');
foreach (array('modal_detail_rfq', 'modal_edit_rfq') as $fn) { foreach (array(null, '', $INJ, str_repeat('a', 65)) as $bad) { $m = model(array(), array(), array(3 => $bad)); list($r, $out) = call($m, $fn); check($r === array('reason' => 'invalid_input') && $out === '' && $m->db->calls === array(), $fn . ' rejects the segment ' . json_encode($bad)); } }
$m = model(array(), array(), array(3 => 'RFQ-1')); list($r, $out) = call($m, 'modal_edit_rfq'); check($out === 'VIEW:Pembelian/modal_edit_rfq' && $r['row_count'] >= 0, 'modal_edit_rfq renders');

// save_rfq (pengelompokan PR; model merespons sendiri).
$grp = array('jenis_pembelian' => 'po', 'check' => array('PR1', 'PR2'), 'category_PR1' => 'departemen', 'category_PR2' => 'stok');
$m = model(array(), $grp); list($r, $out) = call($m, 'save_rfq'); $j = json_decode($out, true);
check($r === array('row_count' => 2, 'id' => null) || ($r['row_count'] === 2 && empty($r['reason'])), 'save_rfq ok meta: ' . json_encode($r));
check($j === array('pesan' => 'PO PR Grouping Success!', 'status' => 1) && $m->db->calls === array('begin', 'update:rutin_non_planning_header', 'update:material_planning_base_on_produksi', 'commit', 'insert:tr_tracking_pembelian') || strpos(implode(',', $m->db->calls), 'begin,update:rutin_non_planning_header,update:material_planning_base_on_produksi,commit') !== false, 'save_rfq writes, commits, then tracks: ' . implode(',', $m->db->calls) . ' / ' . $out);
check($m->db->writes[0][3] === null && in_array(array('where', array('no_pr', 'PR1')), $m->db->where, true), 'save_rfq scopes each update to its PR');
$tr = 0; foreach ($m->db->calls as $i => $cl) { if (strpos($cl, 'insert') === 0) $tr = $i; } check($tr > array_search('commit', $m->db->calls, true), 'tracking rows are written only after the commit');
foreach (array(array(), array('jenis_pembelian' => 'po'), array('check' => array()) + $grp, array('check' => 'PR1') + $grp, array('check' => array(array('x'))) + $grp, array('check' => array(str_repeat('a', 65))) + $grp) as $bad) {
    $m = model(array(), $bad); list($r, $out) = call($m, 'save_rfq'); check(($r['reason'] ?? '') === 'invalid_input' && json_decode($out, true)['status'] === 2 && count($m->db->writes) === 0 && !in_array('begin', $m->db->calls, true), 'save_rfq invalid ' . json_encode($bad));
}
foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed', 'update_fail' => 'write_failed') as $fault => $reason) {
    $m = model(array($fault => $fault === 'update_fail' ? 'rutin_non_planning_header' : true), $grp); list($r, $out) = call($m, 'save_rfq');
    check($r['reason'] === $reason && json_decode($out, true) === array('pesan' => 'PO PR Grouping failed!', 'status' => 2), 'save_rfq failure ' . $fault . ' -> ' . $out);
    check(!in_array('insert:tr_tracking_pembelian', $m->db->calls, true) && ($fault === 'begin_fail' || in_array('rollback', $m->db->calls, true)), 'save_rfq neither tracks nor commits on ' . $fault);
}
$m = model(array(), array('check' => array('PR1'), 'category_PR1' => array('x'), 'jenis_pembelian' => 'po')); list($r, $out) = call($m, 'save_rfq'); check(empty($r['reason']) && !in_array('update:rutin_non_planning_header', $m->db->calls, true) && !in_array('update:tran_pr_header', $m->db->calls, true) && !in_array('update:material_planning_base_on_produksi', $m->db->calls, true), 'an array category is skipped (no source update), not a TypeError');
// Jalur non-AJAX memanggil exit() (tidak bisa diuji dalam proses yang sama); perilakunya tidak diubah dan recorder mencatatnya sebagai kejadian terputus.

// modal_edit_rfq_print: POST simpan / GET tampil.
$post = array('no_rfq' => 'RFQ-1', 'incoterms' => 'FOB', 'top' => 'Net 30', 'remarks' => 'Ok');
$m = model(array(), $post); list($r, $out) = call($m, 'modal_edit_rfq_print');
check($r['id'] === 'RFQ-1' && json_decode($out, true) === array('pesan' => 'Save data success. Thanks ...', 'status' => 1) && $m->db->writes[0][1] === 'tran_rfq_header' && $m->db->writes[0][2]['incoterms'] === 'fob' && $m->db->writes[0][3] === array('no_rfq' => 'RFQ-1') || in_array(array('where', array('no_rfq', 'RFQ-1')), $m->db->where, true), 'modal_edit_rfq_print saves lowercase fields for that RFQ: ' . $out . ' / ' . implode(',', $m->db->calls));
check($history === array('Edit RFQ print custom : RFQ-1'), 'modal_edit_rfq_print keeps its history entry');
foreach (array(array('incoterms' => 'FOB'), array('no_rfq' => '') + $post, array('no_rfq' => $INJ) + $post, array('remarks' => array('x')) + $post) as $bad) { $m = model(array(), $bad + array('x' => 1)); list($r, $out) = call($m, 'modal_edit_rfq_print'); check($r['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && count($m->db->writes) === 0, 'modal_edit_rfq_print invalid ' . json_encode($bad)); }
$m = model(array('tables' => array('tran_rfq_header' => array())), $post); list($r, $out) = call($m, 'modal_edit_rfq_print'); check($r['reason'] === 'not_found' && count($m->db->writes) === 0, 'modal_edit_rfq_print unknown RFQ writes nothing');
foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) { $m = model(array($fault => true), $post); list($r, $out) = call($m, 'modal_edit_rfq_print'); check($r['reason'] === $reason && json_decode($out, true)['status'] === 0 && $history === array(), 'modal_edit_rfq_print failure ' . $fault); }
$m = model(array(), array(), array(3 => 'RFQ-1')); list($r, $out) = call($m, 'modal_edit_rfq_print'); check($out === 'VIEW:Pembelian/modal_edit_rfq_print' && $r['row_count'] === 1 && $m->db->binds[0] === array('RFQ-1'), 'modal_edit_rfq_print (GET) shows the modal with a bound RFQ number');
$m = model(array(), array(), array(3 => $INJ)); list($r, $out) = call($m, 'modal_edit_rfq_print'); check($r['reason'] === 'invalid_input' && $out === '', 'modal_edit_rfq_print (GET) rejects a malformed RFQ number');

// update_rfq.
$upd = array('no_rfq' => 'RFQ-1', 'category' => 'asset', 'id_supplier' => array('S1'), 'check' => array('PR1'));
$m = model(array(), $upd); list($r, $out) = call($m, 'update_rfq');
check($r['id'] === 'RFQ-1' && json_decode($out, true) === array('pesan' => 'Save process success. Thanks ...', 'status' => 1) && implode(',', array_filter($m->db->calls, function ($c) { return preg_match('/^(begin|delete|insert_batch|commit)/', $c); })) === 'begin,delete:tran_rfq_header,delete:tran_rfq_detail,insert_batch:tran_rfq_header,insert_batch:tran_rfq_detail,commit,insert_batch:tr_tracking_pembelian', 'update_rfq rewrites header and detail in one transaction and tracks after the commit: ' . implode(',', $m->db->calls));
check($m->db->writes[0][3] === array('no_rfq' => 'RFQ-1') && $m->db->writes[2][2][0]['nm_supplier'] === 'Sup One' && reset($m->db->writes[3][2])['qty'] === '5' && $m->db->writes[2][2][0]['created_by'] === 'tester' && in_array(array('where_in', array('no_pr', array('PR1'))), $m->db->where, true), 'update_rfq scopes deletes, reads the PRs with a bound IN list and builds header/detail');
check(in_array('Update RFQ RFQ-1', $history, true), 'update_rfq keeps its history entry');
foreach (array(array(), array('id_supplier' => array()) + $upd, array('check' => array()) + $upd, array('no_rfq' => $INJ) + $upd, array('check' => array($INJ . str_repeat('a', 70))) + $upd, array('id_supplier' => 'S1') + $upd, array('category' => array('x')) + $upd) as $bad) {
    $m = model(array(), $bad); list($r, $out) = call($m, 'update_rfq'); check(($r['reason'] ?? '') === 'invalid_input' && json_decode($out, true)['status'] === 0 && count($m->db->writes) === 0 && !in_array('begin', $m->db->calls, true), 'update_rfq invalid ' . json_encode($bad));
}
$m = model(array('tables' => array('tran_rfq_header' => array())), $upd); list($r, $out) = call($m, 'update_rfq'); check($r['reason'] === 'not_found' && count($m->db->writes) === 0, 'update_rfq unknown RFQ');
$m = model(array('tables' => array('tran_rfq_header' => array(array('no_rfq' => 'RFQ-1', 'sts_ajuan' => 'APP', 'sts_process' => 'N')))), $upd); list($r, $out) = call($m, 'update_rfq'); check($r['reason'] === 'locked' && count($m->db->writes) === 0 && json_decode($out, true)['status'] === 0, 'update_rfq refuses an RFQ that is no longer open (the UI hides the edit button)');
$m = model(array('tables' => array('tran_rfq_header' => array(array('no_rfq' => 'RFQ-1', 'sts_ajuan' => 'OPN', 'sts_process' => 'Y')))), $upd); list($r) = call($m, 'update_rfq'); check($r['reason'] === 'locked', 'update_rfq refuses an RFQ already in process');
$m = model(array('tables' => array('supplier' => array())), $upd); list($r) = call($m, 'update_rfq'); check($r['reason'] === 'invalid_input' && count($m->db->writes) === 0, 'update_rfq rejects an unknown supplier before deleting anything');
$m = model(array('tables' => array('tran_pr_detail' => array())), $upd); list($r) = call($m, 'update_rfq'); check($r['reason'] === 'invalid_input' && count($m->db->writes) === 0, 'update_rfq rejects PRs without detail rows before deleting anything');
foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) { $m = model(array($fault => true), $upd); list($r, $out) = call($m, 'update_rfq'); check($r['reason'] === $reason && json_decode($out, true)['status'] === 0 && !in_array('Update RFQ RFQ-1', $history, true), 'update_rfq failure ' . $fault); if ($fault !== 'begin_fail') check(in_array('rollback', $m->db->calls, true), 'update_rfq rolls back on ' . $fault); }
$m = model(array('delete_fail' => 'tran_rfq_detail'), $upd); list($r) = call($m, 'update_rfq'); check($r['reason'] === 'write_failed' && !in_array('insert_batch:tran_rfq_header', $m->db->calls, true) && in_array('rollback', $m->db->calls, true), 'update_rfq stops when clearing the old rows fails');
$m = model(array('insert_batch_fail' => 'tran_rfq_detail'), $upd); list($r) = call($m, 'update_rfq'); check($r['reason'] === 'write_failed' && in_array('rollback', $m->db->calls, true) && !in_array('commit', $m->db->calls, true), 'update_rfq rolls back when an insert fails');

// cancel_sebagian_rfq (segmen: no_pr / id_barang / no_rfq).
$seg = array(3 => 'PR1', 4 => 'B1', 5 => 'RFQ-1');
$m = model(array(), array(), $seg); list($r, $out) = call($m, 'cancel_sebagian_rfq');
check($r['id'] === 'RFQ-1' && json_decode($out, true) === array('pesan' => 'Save process success. Thanks ...', 'status' => 1, 'no_po' => 'RFQ-1') && implode(',', array_filter($m->db->calls, function ($c) { return preg_match('/^(begin|update|commit)/', $c); })) === 'begin,update:tran_rfq_detail,update:tran_pr_detail,commit', 'cancel_sebagian_rfq: two updates in one transaction: ' . implode(',', $m->db->calls));
check($m->db->writes[0][2]['deleted'] === 'Y' && $m->db->writes[0][2]['deleted_by'] === 'tester' && $m->db->writes[1][2] === array('no_rfq' => null, 'jenis_pembelian' => null) && in_array(array('where', array('id_barang', 'B1')), $m->db->where, true) && in_array(array('where', array('no_pr', 'PR1')), $m->db->where, true) && in_array('Cancel Sebagian RFQ RFQ-1/B1/PR1', $history, true), 'cancel_sebagian_rfq scopes both updates and keeps its history entry');
foreach (array(array(3 => 'PR1', 4 => 'B1'), array(3 => $INJ, 4 => 'B1', 5 => 'RFQ-1'), array(3 => 'PR1', 4 => '', 5 => 'RFQ-1'), array(3 => 'PR1', 4 => 'B1', 5 => str_repeat('a', 65))) as $bad) { $m = model(array(), array(), $bad); list($r, $out) = call($m, 'cancel_sebagian_rfq'); check($r['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && count($m->db->writes) === 0, 'cancel_sebagian_rfq invalid ' . json_encode($bad)); }
$m = model(array('tables' => array('tran_rfq_detail' => array())), array(), $seg); list($r) = call($m, 'cancel_sebagian_rfq'); check($r['reason'] === 'not_found' && count($m->db->writes) === 0, 'cancel_sebagian_rfq unknown item writes nothing');
foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) { $m = model(array($fault => true), array(), $seg); list($r, $out) = call($m, 'cancel_sebagian_rfq'); check($r['reason'] === $reason && json_decode($out, true)['status'] === 0 && $history === array(), 'cancel_sebagian_rfq failure ' . $fault); }
$m = model(array('update_fail' => 'tran_pr_detail'), array(), $seg); list($r) = call($m, 'cancel_sebagian_rfq'); check($r['reason'] === 'write_failed' && in_array('rollback', $m->db->calls, true) && !in_array('commit', $m->db->calls, true), 'cancel_sebagian_rfq rolls back when the second update fails');

// print_rfq: berkas cetak dimuat sekali (include_once) dan nomor RFQ divalidasi.
$m = model(array(), array(), array(3 => 'RFQ-1')); list($r, $out) = call($m, 'print_rfq'); check($out === 'PRINT:RFQ-1:tester' && $r === array('row_count' => 1) && $history === array('Print Request From Quotation RFQ-1'), 'print_rfq prints once: ' . $out);
$m = model(array(), array(), array(3 => 'RFQ-1')); list($r, $out) = call($m, 'print_rfq'); check($out === 'PRINT:RFQ-1:tester', 'print_rfq can run twice in one process (include_once)');
foreach (array(null, '', $INJ) as $bad) { $m = model(array(), array(), array(3 => $bad)); list($r, $out) = call($m, 'print_rfq'); check($r === array('reason' => 'invalid_input') && $out === '' && $history === array(), 'print_rfq rejects ' . json_encode($bad)); }

echo 'PASS metode_pembelian batch 8: ' . $cases . " controller/model scenarios\n";
