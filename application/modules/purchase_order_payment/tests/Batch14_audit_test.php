<?php
// Audit Trail Fase 8 batch 14 (purchase_order_payment): search_inc, search_dp, search_pro, search_ret, rec_invoice_btn,
// check_invoice, clear_checked_invoice. Controller dan recorder asli; DB transaksional, auth, dan template adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0;
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { return empty($GLOBALS['scenario']['deny']); }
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
class P8Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function row() { $r = $this->result(); return $r ? $r[0] : null; }
    function row_array() { return $this->rows ? $this->rows[0] : null; }
}
class P8Db
{
    public $reads = 0; public $sql = array(); public $pending = array(); public $committed = array(); public $log = array(); private $open = false; private $table = null;
    function __call($name, $args) { return $this; }
    private function rows($table = null)
    {
        global $scenario;
        $this->reads++;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return array();
        if ($table === 'tr_check_invoice' && empty($scenario['checked'])) return array();
        $row = ($scenario['row'] ?? array()) + array('id' => '1', 'kode_trans' => 'TR1', 'no_ipp' => 'PO1', 'no_po' => 'TR1', 'no_surat' => 'S/1', 'nm_supplier' => '<b>PT</b>',
            'nama' => 'PT', 'nm_lengkap' => '<i>U</i>', 'tanggal' => '2026-12-16', 'invoice_date' => '2026-12-16', 'keterangan_top' => '<u>K</u>', 'ttl_persen_dp' => 50, 'progress' => 50,
            'id_top' => '1', 'invoice_no' => '<s>INV</s>', 'num_po' => 0, 'total_invoice' => 0, 'total_ppn' => 11, 'uang_muka' => 0, 'uang_muka_idr' => 0, 'kurs_terima_barang' => 1,
            'matauang' => 'IDR', 'surat_no' => 'S/1', 'kode_supplier' => 'SP1', 'currency' => 'IDR', 'nilai_dp_material' => 0, 'nilai_dp_stok' => 0, 'qty_oke' => 2,
            'hargasatuan' => 100, 'persen_disc_item' => 0, 'persen_disc_po' => 0);
        return array($row);
    }
    function query($sql) { $this->sql[] = $sql; return new P8Result($this->rows()); }
    function from($table) { $this->table = explode(' ', $table)[0]; return $this; }
    function get($table = null) { $t = $table ?: $this->table; $this->table = null; return new P8Result($this->rows($t)); }
    function get_where($table, $where = array()) { $this->table = null; return new P8Result($this->rows($table)); }
    function trans_begin() { $this->log[] = 'begin'; if (($GLOBALS['scenario']['fail'] ?? '') === 'begin') return false; $this->open = true; return true; }
    function trans_start() { return $this->trans_begin(); }
    function trans_status() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { $this->log[] = 'commit'; if (($GLOBALS['scenario']['fail'] ?? '') === 'commit') return false; $this->committed = $this->pending; $this->open = false; return true; }
    function trans_rollback() { $this->log[] = 'rollback'; $this->pending = array(); $this->open = false; return true; }
    private function write($op)
    {
        $fail = $GLOBALS['scenario']['fail'] ?? '';
        if ($fail === 'throw') throw new RuntimeException('PRIVATE SQL');
        if ($fail === 'write') return false;
        if ($this->open) $this->pending[] = $op; else $this->committed[] = $op;
        return true;
    }
    function insert($table, $data) { return $this->write(array('insert', $table, $data)); }
    function delete($table, $where = array()) { return $this->write(array('delete', $table, $where)); }
}
class P8Auth { public $restricted = array(); function restrict($p) { $this->restricted[] = $p; if (!has_permission($p)) throw new P8Denied('Denied'); } function user_id() { return 7; } }
class P8Session { function userdata($key) { return array('username' => 'tester'); } }
class P8Load { function library($name, $config = null) {} }
class P8Output { public $status = null; function set_status_header($c) { $this->status = $c; } }
class P8Input { function post($key = null) { if ($key === null) return $_POST; return $_POST[$key] ?? null; } }
class P8Template { public $rendered = array(); public $vars = array(); function set($k, $v = null) { $this->vars[$k] = $v; return $this; } function __call($n, $a) { if ($n === 'render') $this->rendered[] = $a[0]; return $this; } }

require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PAYMENT_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_order_payment.php';

function runP8($method, $options = array(), $post = array())
{
    global $ci, $scenario, $events, $cases;
    $scenario = $options; $events = array(); $cases++;
    $ci = (new ReflectionClass('Purchase_order_payment'))->newInstanceWithoutConstructor();
    $ci->db = new P8Db; $ci->auth = new P8Auth; $ci->session = new P8Session; $ci->load = new P8Load;
    $ci->output = new P8Output; $ci->input = new P8Input; $ci->template = new P8Template; $ci->module_audit_recorder = new Module_audit_recorder;
    $_POST = $post;
    ob_start(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events) . ($error ? ' ' . $error->getMessage() : ''));
    $event = $events[0];
    check($event['context']['module'] === 'purchase_order_payment' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event['context']), 'PRIVATE') === false && strpos($event['message'], 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

// Baca: method => post
$reads = array(
    'search_inc' => array('kode_supplier' => 'SP1'),
    'search_dp' => array('kode_supplier' => ''),
    'search_pro' => array('kode_supplier' => 'SP1'),
    'search_ret' => array('kode_supplier' => ''),
    'rec_invoice_btn' => array(),
);
foreach ($reads as $method => $post) {
    $base = $method === 'rec_invoice_btn' ? array('checked' => true) : array();
    list($event, $out, $error, $ci) = runP8($method, $base, $post);
    check($error === null && $event['status'] === 1, $method . ' success' . ($error ? ': ' . $error->getMessage() . ' @' . $error->getLine() : ''));
    check($ci->auth->restricted === array('Purchase_Order.View'), $method . ' needs View');
    check($ci->db->committed === array() && $ci->db->log === array(), $method . ' writes nothing');
    if ($method === 'rec_invoice_btn') {
        check($ci->template->rendered === array('add_inc'), 'rec_invoice_btn renders add_inc');
        check($ci->template->vars['results']['total_invoice'] == 200 && $ci->template->vars['results']['incoming_no'] === 'TR1', 'rec_invoice_btn totals unchanged');
    } else {
        check(strpos($out, '<table') !== false && strpos($out, '<b>PT</b>') === false && strpos($out, '&lt;b&gt;PT&lt;/b&gt;') !== false, $method . ' escapes supplier');
        check(strpos($out, '<i>U</i>') === false && strpos($out, '<u>K</u>') === false && strpos($out, '<s>INV</s>') === false, $method . ' escapes database values');
    }
    list($event, , $error, $ci) = runP8($method, $base + array('deny' => true), $post);
    check($error instanceof P8Denied && data($event)['reason'] === 'permission_denied' && $ci->db->reads === 0, $method . ' denied');
    list($event, , $error) = runP8($method, $base + array('query_error' => true), $post);
    check($error !== null && $event['status'] === 0, $method . ' query error logged and rethrown');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list(, , $error) = runP8($method, $base + array($fault => true), $post);
        check($error === null, $method . ' survives ' . $fault);
    }
}
foreach (array('search_inc', 'search_dp', 'search_pro', 'search_ret') as $method) {
    foreach (array(array(), array('kode_supplier' => array('a'))) as $bad) {
        list($event, , , $ci) = runP8($method, array(), $bad);
        check(data($event)['reason'] === 'invalid_input' && $ci->output->status === 400 && $ci->db->reads === 0, $method . ' rejects supplier');
    }
}
list($event, , , $ci) = runP8('search_inc', array('missing' => true), array('kode_supplier' => 'SP9'));
check(data($event)['reason'] === 'not_found' && $ci->output->status === 404, 'search_inc unknown supplier');
list($event, , , $ci) = runP8('rec_invoice_btn');
check(data($event)['reason'] === 'not_found' && $ci->template->rendered === array() && $ci->db->sql === array(), 'rec_invoice_btn without selection');
list($event, , , $ci) = runP8('rec_invoice_btn', array('checked' => true, 'row' => array('kode_trans' => "x') OR ('1")));
check(data($event)['reason'] === 'invalid_input' && $ci->db->sql === array(), 'stored quoted kode_trans never reaches SQL');

// Tulis: method => [post, operasi]
$writes = array(
    'check_invoice select' => array('check_invoice', array('kode_trans' => 'TR1', 'tipe' => '1'), 'insert'),
    'check_invoice unselect' => array('check_invoice', array('kode_trans' => 'TR1', 'tipe' => '0'), 'delete'),
    'clear_checked_invoice' => array('clear_checked_invoice', array(), 'delete'),
);
foreach ($writes as $label => $w) {
    list($method, $post, $op) = $w;
    list($event, $out, $error, $ci) = runP8($method, array(), $post);
    check($error === null && $event['status'] === 1 && json_decode($out, true)['status'] === 1, $label . ' success ' . $out . ($error ? $error->getMessage() : ''));
    check($ci->auth->restricted === array('Purchase_Order.Manage'), $label . ' needs Manage');
    check($ci->db->log === array('begin', 'commit') && count($ci->db->committed) === 1 && $ci->db->committed[0][0] === $op && $ci->db->committed[0][1] === 'tr_check_invoice', $label . ' commits');
    check(($ci->db->committed[0][2]['id_user'] ?? null) === 7, $label . ' only touches own selection');
    check(count($event['committed']) === 1, $label . ' logged after commit');

    list($event, $out, $error, $ci) = runP8($method, array('deny' => true), $post);
    check($error instanceof P8Denied && data($event)['reason'] === 'permission_denied' && $ci->db->log === array() && $out === '', $label . ' denied');
    foreach (array('begin' => 'begin_failed', 'write' => 'write_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($event, $out, $error, $ci) = runP8($method, array('fail' => $fail), $post);
        check($error === null && $event['status'] === 0 && data($event)['reason'] === $reason && json_decode($out, true)['status'] === 0 && $ci->db->committed === array(), $label . ' ' . $fail . ': ' . $out);
    }
    list($event, , $error, $ci) = runP8($method, array('fail' => 'throw'), $post);
    check($error !== null && data($event)['reason'] === 'exception' && $ci->db->committed === array() && in_array('rollback', $ci->db->log, true), $label . ' rolled back');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list(, $out, $error, $ci) = runP8($method, array($fault => true), $post);
        check($error === null && json_decode($out, true)['status'] === 1 && count($ci->db->committed) === 1, $label . ' survives ' . $fault);
    }
}
// Sudah terpilih: sukses tanpa insert ganda.
list($event, , , $ci) = runP8('check_invoice', array('checked' => true), array('kode_trans' => 'TR1', 'tipe' => '1'));
check($event['status'] === 1 && $ci->db->committed === array(), 'no duplicate selection');
list($event, $out, , $ci) = runP8('check_invoice', array('missing' => true), array('kode_trans' => 'TR9', 'tipe' => '1'));
check(data($event)['reason'] === 'not_found' && json_decode($out, true)['status'] === 0 && $ci->db->log === array(), 'unknown incoming');
foreach (array(array('tipe' => '1'), array('kode_trans' => "a'b", 'tipe' => '1'), array('kode_trans' => 'TR1'), array('kode_trans' => 'TR1', 'tipe' => '2')) as $bad) {
    list($event, $out, , $ci) = runP8('check_invoice', array(), $bad);
    check(data($event)['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && $ci->db->log === array(), 'check_invoice rejects input');
}

echo 'PASS purchase_order_payment batch 14: ' . $cases . " controller/recorder scenarios\n";
