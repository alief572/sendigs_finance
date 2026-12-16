<?php
// Audit Trail Fase 6 batch 3-4 (empat modul penampung, index + get_alokasi masing-masing). Satu tes data-driven:
// controller dan recorder asli; DB/auth/model/template/output adalah fixture. Batch 3 = kasbon + mutasi, batch 4 = transaksi_bank + pembayaran.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0;
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { return empty($GLOBALS['scenario']['deny']); }
function base_url($path = '') { return '/' . $path; }
function show_error($message, $status = 500) { throw new P6Exit('show_error:' . $status); }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {} #[\AllowDynamicProperties]
class P6Denied extends RuntimeException {}
class P6Exit extends RuntimeException {}
class P6Auth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new P6Denied('Denied'); } }
class P6Input { public $post; function post($key = null, $xss = null) { return $key === null ? $this->post : ($this->post[$key] ?? null); } }
class P6Load { function library($name, $config = null) {} function helper($name) {} function model($name) {} }
class P6Template { public $rendered = ''; function title($title) {} function render($view, $data = array()) { $this->rendered = $view; echo 'VIEW:' . $view; } }
class P6Output
{
    public $status = 200;
    function set_status_header($code) { $this->status = $code; return $this; }
    function set_content_type($type) { return $this; }
    function set_output($body) { echo $body; return $this; }
}
class P6Penampung
{
    public $jenis = null;
    function banks() { if (!empty($GLOBALS['scenario']['bank_error'])) throw new RuntimeException('PRIVATE SQL'); return array(array('id' => 5, 'nama_bank' => 'PRIVATE')); }
    function listing($jenis, $post)
    {
        $this->jenis = $jenis;
        if (!empty($GLOBALS['scenario']['invalid'])) throw new InvalidArgumentException('Parameter tidak valid');
        if (!empty($GLOBALS['scenario']['list_error'])) throw new RuntimeException('PRIVATE SQL');
        return array('draw' => 1, 'recordsTotal' => 2, 'recordsFiltered' => 2, 'data' => array(array('keterangan' => 'PRIVATE KET'), array('keterangan' => 'PRIVATE KET')));
    }
}
require APPPATH . 'libraries/Module_audit_recorder.php';

// [modul, kelas, izin view, kode jenis]
$modules = array(
    array('alokasi_pengembalian_kasbon', 'Alokasi_pengembalian_kasbon', 'Alokasi_Pengembalian_Kasbon.View', 3),
    array('alokasi_mutasi', 'Alokasi_mutasi', 'Alokasi_Mutasi.View', 4),
    array('alokasi_transaksi_bank', 'Alokasi_transaksi_bank', 'Alokasi_Transaksi_Bank.View', 5),
    array('alokasi_pembayaran', 'Alokasi_pembayaran', 'Alokasi_Pembayaran.View', 6),
);
foreach ($modules as $m) require dirname(__DIR__, 2) . '/' . $m[0] . '/controllers/' . $m[1] . '.php';

function runP6($module, $method, $options = array(), $post = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array();
    $ci = (new ReflectionClass($module[1]))->newInstanceWithoutConstructor();
    $ci->auth = new P6Auth; $ci->input = new P6Input; $ci->input->post = $post; $ci->load = new P6Load; $ci->template = new P6Template;
    $ci->output = new P6Output; $ci->Alokasi_penampung_model = new P6Penampung; $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $module[0] . '.' . $method . ': expected one audit event, got ' . count($events));
    $event = $events[0]; check($event['context']['module'] === $module[0] && $event['context']['methode'] === $method, 'Correct audit identity ' . $module[0]);
    $json = json_encode($event);
    foreach (array('PRIVATE') as $secret) check(strpos($json, $secret) === false, $method . ': audit leaks ' . $secret);
    check(empty($event['context']['sql']), 'No SQL in audit');
    check($restricted === array($module[2]), $module[0] . ' restricts ' . $module[2] . ', got ' . implode(',', $restricted));
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

foreach ($modules as $module) {
    $name = $module[0];
    // index
    list($event, $out, $error, $ci) = runP6($module, 'index'); check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && $ci->template->rendered === 'alokasi/penampung' && $error === null, $name . ' index rendered');
    list($event, , $error) = runP6($module, 'index', array('deny' => true)); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P6Denied, $name . ' index denied');
    list($event, , $error, $ci) = runP6($module, 'index', array('bank_error' => true));
    check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error instanceof P6Exit && $error->getMessage() === 'show_error:500' && $ci->template->rendered === '', $name . ' index bank failure audited before show_error');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runP6($module, 'index', array($fault => true)); check($event['status'] === 1 && $out === 'VIEW:alokasi/penampung' && $error === null, $name . ' index survives ' . $fault); }

    // get_alokasi
    list($event, $out, $error, $ci) = runP6($module, 'get_alokasi', array(), array('draw' => 1));
    check($event['status'] === 1 && data($event)['row_count'] === 2 && data($event)['outcome'] === 'rendered' && $ci->output->status === 200 && json_decode($out, true)['recordsTotal'] === 2, $name . ' list ok');
    check($ci->Alokasi_penampung_model->jenis === $module[3], $name . ' passes jenis ' . $module[3]);
    list($event, , $error, $ci) = runP6($module, 'get_alokasi', array('deny' => true)); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P6Denied, $name . ' list denied');
    list($event, $out, $error, $ci) = runP6($module, 'get_alokasi', array('invalid' => true)); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && json_decode($out, true)['error'] === 'Parameter tidak valid', $name . ' list 400');
    list($event, $out, $error, $ci) = runP6($module, 'get_alokasi', array('list_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $ci->output->status === 500 && json_decode($out, true)['error'] === 'Gagal memuat data alokasi.', $name . ' list 500');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error, $ci) = runP6($module, 'get_alokasi', array($fault => true)); check($event['status'] === 1 && $ci->output->status === 200 && json_decode($out, true)['recordsTotal'] === 2 && $error === null, $name . ' list survives ' . $fault); }
}

echo 'PASS penampung audit (' . count($modules) . ' modul): ' . $cases . " controller/recorder scenarios\n";
