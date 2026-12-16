<?php
// Audit Trail Fase 8 batch 8 (purchase_order): getPR, process_do (baca); po_input_notes, add_checked_pr, del_checked_pr,
// clear_checked_pr, close_po (tulis). Controller dan recorder asli; DB transaksional dan auth adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $s = $GLOBALS['scenario']; if (!empty($s['deny'])) return false; return !isset($s['only']) || $s['only'] === $permission; }
function show_error($message, $status = 500) { throw new P8Exit('show_error:' . $status); }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'committed' => $ci->db->committed);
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
    function result_array() { return $this->rows; }
    function row() { $r = $this->result(); return $r ? $r[0] : null; }
}
class P8Db
{
    public $calls = 0; public $pending = array(); public $committed = array(); public $log = array(); private $open = false;
    function __call($name, $args) { return $this; }
    private function rows($table = null)
    {
        global $scenario;
        $this->calls++;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing']) || ($table === 'tr_po_checked_pr' && empty($scenario['checked']))) return array();
        $row = ($scenario['row'] ?? array()) + array('no_po' => 'PO1', 'no_pr' => 'PR1', 'no_surat' => 'PRIVATE', 'tipe_pr' => 'pr depart', 'code_plan' => 'PL1');
        return array($row, $row);
    }
    function query($sql) { return new P8Result($this->rows()); }
    function get($table = null) { return new P8Result($this->rows()); }
    function get_where($table, $where = array()) { return new P8Result($this->rows($table)); }
    function trans_begin() { $this->log[] = 'begin'; if (($GLOBALS['scenario']['fail'] ?? '') === 'begin') return false; $this->open = true; return true; }
    function trans_status() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { $this->log[] = 'commit'; if (($GLOBALS['scenario']['fail'] ?? '') === 'commit') return false; $this->committed = $this->pending; $this->open = false; return true; }
    function trans_rollback() { $this->log[] = 'rollback'; $this->pending = array(); $this->open = false; return true; }
    private function write($op)
    {
        $this->calls++;
        $fail = $GLOBALS['scenario']['fail'] ?? '';
        if ($fail === 'throw') throw new RuntimeException('PRIVATE SQL');
        if ($fail === 'write') return false;
        if (!$this->open) { $this->committed[] = $op; return true; }
        $this->pending[] = $op; return true;
    }
    function insert($table, $data) { return $this->write(array('insert', $table, $data)); }
    function update($table, $data, $where = array()) { return $this->write(array('update', $table, $data, $where)); }
    function delete($table, $where = array()) { return $this->write(array('delete', $table, $where)); }
    function affected_rows() { return 2; }
}
class P8Auth { function restrict($p) { $GLOBALS['restricted'][] = $p; if (!has_permission($p)) throw new P8Denied('Denied'); } function user_id() { return 7; } }
class P8Session { function userdata($key) { return array('username' => 'tester'); } }
class P8Load { function library($name, $config = null) {} }
class P8Output { public $status = null; function set_status_header($c) { $this->status = $c; } }
class P8Input
{
    function post($key = null)
    {
        $post = ($GLOBALS['scenario']['post'] ?? array()) + array('no_po' => 'PO1', 'notes' => 'PRIVATE note', 'no_pr' => 'PR1', 'tipe_pr' => 'pr depart', 'close_po_reason' => 'PRIVATE reason', 'id_suplier' => 'S1');
        if ($key === null) return $post;
        return isset($post[$key]) ? $post[$key] : null;
    }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PO_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_order.php';

function runP8($method, $options = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array();
    $ci = (new ReflectionClass('Purchase_order'))->newInstanceWithoutConstructor();
    $ci->db = new P8Db; $ci->auth = new P8Auth; $ci->session = new P8Session; $ci->load = new P8Load;
    $ci->output = new P8Output; $ci->input = new P8Input; $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events));
    $event = $events[0]; check($event['context']['module'] === 'purchase_order' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event['context']), 'PRIVATE') === false && strpos($event['message'], 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

// Baca: getPR (lookup bersama), process_do.
list($event, $out, $error) = runP8('getPR');
check($error === null && $event['status'] === 1 && strpos($out, 'Pilih PR') !== false && data($event)['row_count'] === 2 && $restricted === array('Purchase_Order.View'), 'getPR ' . $out);
foreach (array('Approval_PO.View', 'Closed_PO.View', 'Incoming.View') as $only) {
    list($event) = runP8('getPR', array('only' => $only)); check($event['status'] === 1, 'getPR allows ' . $only);
}
list($event, $out, $error, $ci) = runP8('getPR', array('post' => array('id_suplier' => "X' OR '1'='1")));
check(data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $out === '' && $ci->db->calls === 0, 'getPR rejects quoted supplier');
list(, $out) = runP8('getPR', array('row' => array('no_surat' => "'><script>"))); check(strpos($out, '<script>') === false, 'getPR escapes');

list($event, $out, $error) = runP8('process_do', array('checked' => true));
check($error === null && $event['status'] === 1 && $out === '{"list_id":"PR1;PR1"}', 'process_do list ' . $out);
list(, $asset) = runP8('process_do', array('checked' => true, 'row' => array('tipe_pr' => 'pr asset'))); check($asset === '{"list_id":"PL1;PL1"}', 'process_do asset ' . $asset);
list($event) = runP8('process_do', array('checked' => true));
check(data($event)['row_count'] === 2 && $restricted === array('Purchase_Order.View'), 'process_do metadata');
list($event, $out) = runP8('process_do'); check($out === '{"list_id":0}' && data($event)['row_count'] === 0, 'process_do empty ' . $out);
foreach (array('getPR', 'process_do') as $method) {
    list($event, , $error) = runP8($method, array('query_error' => true)); check(data($event)['reason'] === 'query_failed' && $error !== null, $method . ' query failure');
    list($event, , $error) = runP8($method, array('deny' => true)); check(data($event)['reason'] === 'permission_denied' && $error instanceof P8Denied, $method . ' denied');
}

// Tulis: method => [izin, operasi, keluaran sukses, keluaran gagal]
$writes = array(
    'po_input_notes' => array('Purchase_Order.Manage', 'update', '', ''),
    'add_checked_pr' => array('Purchase_Order.Manage', 'insert', '', ''),
    'del_checked_pr' => array('Purchase_Order.Manage', 'delete', '', ''),
    'clear_checked_pr' => array('Purchase_Order.Manage', 'delete', '{"status":1,"pesan":"Checked PR has been removed !"}', '{"status":0,"pesan":"Checked PR has not been removed !"}'),
    'close_po' => array('Purchase_Order.Delete', 'update', '{"status":1}', '{"status":0}'),
);
foreach ($writes as $method => $w) {
    list($permission, $op, $okOut, $failOut) = $w;
    list($event, $out, $error, $ci) = runP8($method);
    check($error === null && $event['status'] === 1 && data($event)['outcome'] === 'success' && $out === $okOut, $method . ' success ' . $out);
    check($restricted === array($permission), $method . ' needs ' . $permission . ', got ' . implode(',', $restricted));
    check($ci->db->log === array('begin', 'commit') && count($ci->db->committed) === 1 && $ci->db->committed[0][0] === $op, $method . ' commits one ' . $op);
    check(count($event['committed']) === 1, $method . ' logged only after commit');

    list($event, $out, $error, $ci) = runP8($method, array('deny' => true));
    check(data($event)['reason'] === 'permission_denied' && $error instanceof P8Denied && $ci->db->calls === 0 && $out === '', $method . ' denied');

    foreach (array('begin' => 'begin_failed', 'write' => 'write_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($event, $out, $error, $ci) = runP8($method, array('fail' => $fail));
        check($error === null && $event['status'] === 0 && data($event)['reason'] === $reason && $out === $failOut, $method . ' ' . $fail . ': ' . $out);
        check($ci->db->committed === array(), $method . ' ' . $fail . ': nothing committed');
        if ($fail !== 'begin') check(in_array('rollback', $ci->db->log, true), $method . ' ' . $fail . ': rolled back');
    }
    list($event, $out, $error, $ci) = runP8($method, array('fail' => 'throw'));
    check($event['status'] === 0 && data($event)['reason'] === 'exception' && $error !== null && in_array('rollback', $ci->db->log, true) && $ci->db->committed === array(), $method . ' exception rolled back');

    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list($event, $out, $error, $ci) = runP8($method, array($fault => true));
        check($error === null && $out === $okOut && count($ci->db->committed) === 1, $method . ' survives ' . $fault);
    }
}
list($event) = runP8('close_po'); check(data($event)['id'] === 'PO1', 'close_po carries id');
list($event) = runP8('del_checked_pr'); check(data($event)['id'] === 'PR1' && data($event)['row_count'] === 2, 'del_checked_pr metadata');
list($event, $out, $error, $ci) = runP8('add_checked_pr', array('checked' => true));
check($event['status'] === 1 && data($event)['outcome'] === 'unchanged' && $ci->db->committed === array(), 'add_checked_pr duplicate writes nothing');

// Input tidak valid / dokumen tidak ada: tidak menulis.
$invalid = array('po_input_notes' => array('no_po' => ''), 'add_checked_pr' => array('no_pr' => array('a')), 'del_checked_pr' => array('no_pr' => ''),
    'close_po' => array('close_po_reason' => '  '));
foreach ($invalid as $method => $post) {
    list($event, $out, $error, $ci) = runP8($method, array('post' => $post));
    check($error === null && data($event)['reason'] === 'invalid_input' && $ci->db->log === array() && $ci->db->committed === array(), $method . ' rejects invalid input');
    check($method === 'close_po' ? $out === '{"status":0}' : $ci->output->status === 400, $method . ' invalid response ' . $out);
}
list($event, $out, $error, $ci) = runP8('po_input_notes', array('missing' => true));
check(data($event)['reason'] === 'not_found' && $ci->output->status === 404 && $ci->db->committed === array(), 'po_input_notes unknown PO');
list($event, $out, $error, $ci) = runP8('close_po', array('missing' => true));
check(data($event)['reason'] === 'not_found' && $out === '{"status":0}' && $ci->db->committed === array(), 'close_po unknown PO');

echo 'PASS purchase_order batch 8: ' . $cases . " controller/recorder scenarios\n";
