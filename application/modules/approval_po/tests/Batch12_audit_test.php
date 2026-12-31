<?php
// Audit Trail Fase 8 batch 12 (approval_po): seluruh 10 endpoint.
// Controller, model, dan recorder asli; DB transaksional, auth, dan template adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBCNL', 'consultant');
$events = array(); $scenario = array(); $ci = null; $cases = 0;
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $s = $GLOBALS['scenario']; return empty($s['deny']); }
function history($message) {}
function get_inventory_lv4() { return array(); }
function getStokMaterial($id) { return array(); }
function get_list_user() { return array(); }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'committed' => $ci->db->committed);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {}
#[\AllowDynamicProperties]
class BF_Model {}
class P8Denied extends RuntimeException {}
class P8Exit extends RuntimeException {}
function show_error($message, $status = 500) { throw new P8Exit('show_error:' . $status); }
class P8Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function row() { $r = $this->result(); return $r ? $r[0] : null; }
    function num_rows() { return count($this->rows); }
}
class P8Db
{
    public $pending = array(); public $committed = array(); public $log = array(); public $sql = array(); public $wheres = array(); private $open = false;
    function __call($name, $args) { return $this; }
    function where($key, $value = null) { $this->wheres[] = array($key, $value); return $this; }
    private function rows()
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return array();
        return array(($scenario['po'] ?? array()) + array('status' => '1', 'id' => '11', 'so_number' => 'SO1', 'no_po' => 'PO1', 'no_surat' => '<b>S</b>', 'nm_lengkap' => '<i>U</i>', 'tanggal' => '2026-12-16',
            'dibuat_tgl' => '16 December 2026', 'status_po' => 1, 'reject_reason' => null, 'id_dept' => '1', 'nama' => 'it', 'nm_department' => 'IT'));
    }
    function query($sql) { $this->sql[] = $sql; return new P8Result($this->rows()); }
    function get($table = null) { return new P8Result($this->rows()); }
    function get_where($table, $where = array()) { return new P8Result($this->rows()); }
    function escape_like_str($value) { return addslashes((string)$value); }
    function trans_begin() { $this->log[] = 'begin'; if (($GLOBALS['scenario']['fail'] ?? '') === 'begin') return false; $this->open = true; return true; }
    function trans_start() { return $this->trans_begin(); }
    function trans_complete() { return $this->trans_status() ? $this->trans_commit() : $this->trans_rollback(); }
    function trans_status() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { $this->log[] = 'commit'; if (($GLOBALS['scenario']['fail'] ?? '') === 'commit') return false; $this->committed = $this->pending; $this->open = false; return true; }
    function trans_rollback() { $this->log[] = 'rollback'; $this->pending = array(); $this->open = false; return true; }
    private function write($op, $ok)
    {
        $fail = $GLOBALS['scenario']['fail'] ?? '';
        if ($fail === 'throw') throw new RuntimeException('PRIVATE SQL');
        if ($fail === 'write') return false;
        if ($this->open) $this->pending[] = $op; else $this->committed[] = $op;
        return $ok;
    }
    function update($table, $data, $where = array()) { return $this->write(array($table, $data, $where), true); }
    // CI3 mengembalikan jumlah baris terdampak; 0 (data sama) bukan kegagalan.
    function update_batch($table, $data, $key) { return $this->write(array($table, $data, $key), 0); }
}
class P8Auth { function user_id() { return 7; } public $restricted = array(); function restrict($p) { $this->restricted[] = $p; if (!has_permission($p)) throw new P8Denied('Denied'); } }
class P8Session { function userdata($key) { return array('username' => 'tester'); } }
class P8Load { function library($name, $config = null) {} }
class P8Output { public $status = null; function set_status_header($c) { $this->status = $c; } }
class P8Input { function post($key = null) { if ($key === null) return $_POST; return $_POST[$key] ?? null; } }
class P8Template { public $rendered = array(); function __call($n, $a) { if ($n === 'render') $this->rendered[] = $a[0]; return $this; } }
class P8PrModel { function generate_code($date) { return 'P2600001'; } }

require APPPATH . 'libraries/Module_audit_recorder.php';
require dirname(__DIR__) . '/models/Approval_po_model.php';
require getenv('APPROVAL_PO_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Approval_po.php';
class P8Model extends Approval_po_model { function __construct($db) { $this->db = $db; } }

$requests = array(
    'data_side_approval_pr_material' => array('product' => '0', 'costcenter' => '0', 'search' => array('value' => 'PRIVATE'), 'order' => array(array('column' => '1', 'dir' => 'desc')), 'start' => '0', 'length' => '10', 'draw' => '1'),
);
$posts = array(
    'approval_planning' => array('so_number' => 'SO1', 'tgl_dibutuhkan' => '2026-12-20', 'detail' => array(array('id' => '11', 'use_stock' => '1,000', 'propose' => '2', 'stock_free' => '0', 'min_stok' => '0', 'max_stok' => '0'))),
    'process_approval_satuan' => array('id' => '11', 'action' => 'approve', 'so_number' => 'SO1', 'pr_rev' => '5'),
    'process_approval_all' => array('so_number' => 'SO1', 'check' => array('11' => '11'), 'pr_rev_11' => '1,500'),
    'approve_po_process' => array('no_po' => 'PO1', 'tanggal' => '2026-12-16'),
    'reject_po_process' => array('no_po' => 'PO1', 'tanggal' => '2026-12-16', 'reject_reason' => 'PRIVATE'),
);

function runP8($method, $options = array(), $args = array(), $post = array())
{
    global $ci, $scenario, $events, $cases, $requests;
    $scenario = $options; $events = array(); $cases++;
    $ci = (new ReflectionClass('Approval_po'))->newInstanceWithoutConstructor();
    $ci->db = new P8Db; $hris = new ReflectionProperty('Approval_po', 'hris'); $hris->setValue($ci, new P8Db); $ci->auth = new P8Auth; $ci->session = new P8Session; $ci->load = new P8Load;
    $ci->output = new P8Output; $ci->input = new P8Input; $ci->template = new P8Template; $ci->Pr_model = new P8PrModel;
    $ci->Approval_po_model = new P8Model($ci->db); $ci->module_audit_recorder = new Module_audit_recorder;
    $_POST = $post; $_REQUEST = $options['request'] ?? ($requests[$method] ?? array());
    ob_start(); $error = null;
    try { $ci->$method(...$args); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events) . ($error ? ' ' . $error->getMessage() : ''));
    $event = $events[0];
    check($event['context']['module'] === 'approval_po' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event['context']), 'PRIVATE') === false && strpos($event['message'], 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

// Halaman baca: method => [argumen, view]
$reads = array(
    'index' => array(array(), 'index'),
    'data_side_approval_pr_material' => array(array(), null),
    'approval_planning' => array(array('SO1'), 'approval_planning'),
    'detail_planning' => array(array('SO1'), 'detail_planning'),
    'View' => array(array('SO1'), 'View'),
    'po_approval' => array(array('PO1'), 'approval_po'),
);
foreach ($reads as $method => $r) {
    list($args, $view) = $r;
    list($event, $out, $error, $ci) = runP8($method, array(), $args);
    check($error === null && $event['status'] === 1, $method . ' success' . ($error ? ': ' . $error->getMessage() : ''));
    check($ci->auth->restricted === array('Approval_PO.View'), $method . ' needs View');
    check($view === null || $ci->template->rendered === array($view), $method . ' renders ' . $view);
    check($ci->db->committed === array(), $method . ' writes nothing');

    list($event, , $error, $ci) = runP8($method, array('deny' => true), $args);
    check($error instanceof P8Denied && data($event)['reason'] === 'permission_denied' && $ci->db->sql === array(), $method . ' denied');
    list(, , $error) = runP8($method, array('writer_exception' => true), $args);
    check($error === null, $method . ' survives writer exception');
    if ($method !== 'index') {
        list($event, , $error) = runP8($method, array('query_error' => true), $args);
        check($error !== null && $event['status'] === 0, $method . ' query error logged and rethrown');
    }
}
foreach (array('approval_planning', 'detail_planning', 'View', 'po_approval') as $method) {
    list($event, , $error) = runP8($method, array('missing' => true), array('SO1'));
    check($error instanceof P8Exit && $error->getMessage() === 'show_error:404' && data($event)['reason'] === 'not_found', $method . ' 404');
    list($event, , $error, $ci) = runP8($method, array(), array("x' OR '1'='1"));
    check($error instanceof P8Exit && $error->getMessage() === 'show_error:400' && $ci->db->sql === array(), $method . ' rejects quoted id');
}
// Daftar: parameter DataTables tidak boleh sampai ke SQL; keluaran di-escape.
list(, $out) = runP8('data_side_approval_pr_material');
$cells = implode('|', json_decode($out, true)['data'][0]);
check(strpos($cells, '<b>S</b>') === false && strpos($cells, '&lt;b&gt;S&lt;/b&gt;') !== false && strpos($cells, '<i>U</i>') === false, 'list escapes values');
foreach (array(array('start' => '0;DROP'), array('length' => '1 UNION'), array('length' => '-1'), array('search' => array('value' => array())), array('order' => array())) as $bad) {
    list($event, , $error, $ci) = runP8('data_side_approval_pr_material', array('request' => $bad + $requests['data_side_approval_pr_material']));
    check($error === null && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $ci->db->sql === array(), 'list rejects bad request');
}

// Penulis: method => [izin, argumen, jumlah update]
$writes = array(
    'approval_planning' => array('Approval_PO.Manage', array('SO1'), 2),
    'process_approval_satuan' => array('Approval_PO.Manage', array(), 1),
    'process_approval_all' => array('Approval_PO.Manage', array(), 1),
    'approve_po_process' => array('Approval_PO.Add', array(), 1),
    'reject_po_process' => array('Approval_PO.Add', array(), 1),
);
foreach ($writes as $method => $w) {
    list($permission, $args, $count) = $w; $post = $posts[$method];
    list($event, $out, $error, $ci) = runP8($method, array(), $args, $post);
    check($error === null && $event['status'] === 1 && json_decode($out, true)['status'] === 1, $method . ' success ' . $out . ($error ? $error->getMessage() : ''));
    check($ci->auth->restricted === array($permission), $method . ' needs ' . $permission);
    check($ci->db->log === array('begin', 'commit') && count($ci->db->committed) === $count && count($event['committed']) === $count, $method . ' logged after commit');

    list($event, $out, $error, $ci) = runP8($method, array('deny' => true), $args, $post);
    check($error instanceof P8Denied && data($event)['reason'] === 'permission_denied' && $ci->db->log === array() && $out === '', $method . ' denied');

    foreach (array('begin' => 'begin_failed', 'write' => 'write_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($event, $out, $error, $ci) = runP8($method, array('fail' => $fail), $args, $post);
        check($error === null && $event['status'] === 0 && data($event)['reason'] === $reason && json_decode($out, true)['status'] === 0 && $ci->db->committed === array(), $method . ' ' . $fail . ': ' . $out);
    }
    list($event, , $error, $ci) = runP8($method, array('fail' => 'throw'), $args, $post);
    check($error !== null && data($event)['reason'] === 'exception' && $ci->db->committed === array() && in_array('rollback', $ci->db->log, true), $method . ' exception rolled back');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list(, $out, $error, $ci) = runP8($method, array($fault => true), $args, $post);
        check($error === null && json_decode($out, true)['status'] === 1 && count($ci->db->committed) === $count, $method . ' survives ' . $fault);
    }
    list($event, $out, $error, $ci) = runP8($method, array('missing' => true), $args, $post);
    check($error === null && data($event)['reason'] === 'not_found' && json_decode($out, true)['status'] === 0 && $ci->db->log === array(), $method . ' unknown record');
}
// Data yang disimpan sama dengan sebelumnya (app_by/app_date tetap NULL: properti tidak pernah diisi).
list(, , , $ci) = runP8('process_approval_all', array(), array(), $posts['process_approval_all']);
check($ci->db->committed[0][1] === array('11' => array('id' => '11', 'propose_rev' => '1500', 'status_app' => 'Y', 'app_by' => null, 'app_date' => null)), 'approve all data unchanged');
list(, , , $ci) = runP8('process_approval_satuan', array(), array(), array('action' => 'reject') + $posts['process_approval_satuan']);
check($ci->db->committed[0][1] === array('propose_rev' => null, 'status_app' => 'D', 'app_by' => null, 'app_date' => null), 'reject item data unchanged');
list(, , , $ci) = runP8('approval_planning', array(), array('SO1'), $posts['approval_planning']);
check($ci->db->committed[0][1]['qty_use_stok'] == 1000 && $ci->db->committed[0][1]['tgl_dibutuhkan'] === '2026-12-20' && $ci->db->committed[1][1][0]['use_stock'] === '1000', 'planning data unchanged');

$invalid = array(
    'approval_planning' => array(array('so_number' => ''), array('detail' => 'x'), array('detail' => array(array('id' => '99') + $posts['approval_planning']['detail'][0])), array('detail' => array(array('id' => '11')))),
    'process_approval_satuan' => array(array('id' => ''), array('id' => '99'), array('action' => 'hapus'), array('pr_rev' => 'abc')),
    'process_approval_all' => array(array('check' => array()), array('check' => array('99' => '99')), array('pr_rev_11' => 'abc'), array('so_number' => '')),
    'approve_po_process' => array(array('no_po' => ''), array('tanggal' => ''), array('no_po' => array('PO1'))),
    'reject_po_process' => array(array('no_po' => ''), array('reject_reason' => array())),
);
foreach ($invalid as $method => $variants) {
    foreach ($variants as $i => $bad) {
        list($event, $out, $error, $ci) = runP8($method, array(), $writes[$method][1], $bad + $posts[$method]);
        check($error === null && in_array(data($event)['reason'], array('invalid_input', 'not_found'), true) && json_decode($out, true)['status'] === 0 && $ci->db->log === array(), $method . ' rejects variant ' . $i);
    }
}

// PO yang sudah diputuskan, Closed, atau buatan sendiri tidak bisa diputuskan lagi.
$terkunci = array('disetujui' => array('status' => '2'), 'ditolak' => array('reject_reason' => 'mahal'), 'closed' => array('close_po' => '1'), 'buatan sendiri' => array('alur_versi' => 2, 'created_by' => '7'));
foreach (array('approve_po_process', 'reject_po_process') as $method) {
    foreach ($terkunci as $nama => $po) {
        list($event, $out, $error, $ci) = runP8($method, array('po' => $po), array(), $posts[$method]);
        check($error === null && data($event)['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && $ci->db->log === array(), $method . ' menolak PO ' . $nama);
    }
}

echo 'PASS approval_po batch 12: ' . $cases . " controller/recorder scenarios\n";
