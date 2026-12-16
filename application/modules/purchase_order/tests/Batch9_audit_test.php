<?php
// Audit Trail Fase 8 batch 9 (purchase_order): delDetail, Approved, saveNewPenawaran, SaveEditHeader, saveEditPenawaran,
// deletePenawaran (tulis). Controller dan recorder asli; DB transaksional dan auth adalah fixture.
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
        $row = ($scenario['row'] ?? array()) + array('no_po' => 'PO1', 'no_pr' => 'PR1', 'no_surat' => 'PRIVATE', 'tipe_pr' => 'pr depart', 'code_plan' => 'PL1', 'kurs' => 15000, 'nominal' => 15000);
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
        $fields = array('id', 'no_penawaran', 'no_surat', 'id_customer', 'pic_customer', 'mata_uang', 'email_customer', 'valid_until', 'pengiriman', 'terms_payment',
            'exclude_vat', 'note', 'id_sales', 'nama_sales', 'id_category3', 'bentuk_material', 'id_bentuk', 'thickness', 'density', 'lotno', 'width', 'forecast',
            'inven1', 'bottom', 'dasar_harga', 'komisi', 'profit', 'keterangan', 'id_child_penawaran');
        $post = ($GLOBALS['scenario']['post'] ?? array()) + array_fill_keys($fields, 'PRIVATE') + array('harga_penawaran' => '30000', 'kurs_terpakai' => 'spot');
        foreach (array('id' => 'ID1', 'no_penawaran' => 'N1', 'id_child_penawaran' => 'CH1') as $k => $v) if ($post[$k] === 'PRIVATE') $post[$k] = $v;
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

// method => [izin, operasi, tabel, kolom id POST]
$writes = array(
    'delDetail' => array('Purchase_Order.Delete', 'update', 'ms_dimensi', 'id'),
    'Approved' => array('Purchase_Order.Delete', 'update', 'tr_purchase_order', 'id'),
    'saveNewPenawaran' => array('Purchase_Order.Add', 'insert', 'child_penawaran', 'no_penawaran'),
    'SaveEditHeader' => array('Purchase_Order.Add', 'update', 'tr_penawaran', 'no_penawaran'),
    'saveEditPenawaran' => array('Purchase_Order.Add', 'update', 'child_penawaran', 'id_child_penawaran'),
    'deletePenawaran' => array('Purchase_Order.Delete', 'delete', 'child_penawaran', 'id'),
);
foreach ($writes as $method => $w) {
    list($permission, $op, $table, $key) = $w;
    list($event, $out, $error, $ci) = runP8($method);
    $json = json_decode($out, true);
    check($error === null && $event['status'] === 1 && data($event)['outcome'] === 'success' && $json['status'] === 1, $method . ' success ' . $out . ($error ? $error->getMessage() : ''));
    check($restricted === array($permission), $method . ' needs ' . $permission . ', got ' . implode(',', $restricted));
    check($ci->db->log === array('begin', 'commit') && count($ci->db->committed) === 1 && $ci->db->committed[0][0] === $op && $ci->db->committed[0][1] === $table, $method . ' commits one ' . $op);
    check(count($event['committed']) === 1, $method . ' logged only after commit');
    check(data($event)['id'] !== '' && data($event)['id'] !== 'PRIVATE', $method . ' carries id');

    list($event, $out, $error, $ci) = runP8($method, array('deny' => true));
    check(data($event)['reason'] === 'permission_denied' && $error instanceof P8Denied && $ci->db->calls === 0 && $out === '', $method . ' denied');

    foreach (array('begin' => 'begin_failed', 'write' => 'write_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($event, $out, $error, $ci) = runP8($method, array('fail' => $fail));
        $json = json_decode($out, true);
        check($error === null && $event['status'] === 0 && data($event)['reason'] === $reason && $json['status'] === 0 && $ci->db->committed === array(), $method . ' ' . $fail . ': ' . $out);
        if ($fail !== 'begin') check(in_array('rollback', $ci->db->log, true), $method . ' ' . $fail . ': rolled back');
    }
    list($event, $out, $error, $ci) = runP8($method, array('fail' => 'throw'));
    check($event['status'] === 0 && data($event)['reason'] === 'exception' && $error !== null && $ci->db->committed === array(), $method . ' exception rolled back');

    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list($event, $out, $error, $ci) = runP8($method, array($fault => true));
        check($error === null && json_decode($out, true)['status'] === 1 && count($ci->db->committed) === 1, $method . ' survives ' . $fault);
    }
    list($event, $out, $error, $ci) = runP8($method, array('post' => array($key => '')));
    check($error === null && data($event)['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && $ci->db->log === array(), $method . ' rejects empty ' . $key);
    if ($method !== 'saveNewPenawaran') {
        list($event, $out, $error, $ci) = runP8($method, array('missing' => true));
        check($error === null && data($event)['reason'] === 'not_found' && json_decode($out, true)['status'] === 0 && $ci->db->committed === array(), $method . ' unknown record');
    }
}
// Harga dolar: kurs terpakai dihitung seperti sebelumnya; kurs kosong/nol atau harga bukan angka ditolak tanpa menulis.
foreach (array('saveNewPenawaran', 'saveEditPenawaran') as $method) {
    list(, , , $ci) = runP8($method);
    check($ci->db->committed[0][2]['harga_dolar'] == 2, $method . ' spot rate');
    foreach (array('10', '30') as $rate) {
        list($event, , , $ci) = runP8($method, array('post' => array('kurs_terpakai' => $rate)));
        check($event['status'] === 1 && $ci->db->committed[0][2]['harga_dolar'] == 2, $method . ' average rate ' . $rate);
    }
    foreach (array(array('row' => array('kurs' => 0)), array('post' => array('harga_penawaran' => 'abc'))) as $case) {
        list($event, $out, $error, $ci) = runP8($method, $case);
        check($error === null && data($event)['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && $ci->db->log === array(), $method . ' rejects bad rate/price');
    }
}
list(, , , $ci) = runP8('saveNewPenawaran', array('post' => array('kurs_terpakai' => '')));
check($ci->db->committed[0][2]['harga_dolar'] == 30000, 'saveNewPenawaran without rate uses 1');
list($event, $out, $error, $ci) = runP8('saveEditPenawaran', array('post' => array('kurs_terpakai' => '')));
check($error === null && data($event)['reason'] === 'invalid_input' && $ci->db->log === array(), 'saveEditPenawaran without rate is rejected');

echo 'PASS purchase_order batch 9: ' . $cases . " controller/recorder scenarios\n";
