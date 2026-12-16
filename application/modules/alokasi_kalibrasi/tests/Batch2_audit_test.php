<?php
// Audit Trail Fase 6 batch 2 (alokasi_kalibrasi, 3 endpoint). Controller dan recorder asli (parser CSV inline controller);
// DB, auth, upload, dan model alokasi adalah fixture. Jalur exit diuji lewat subprocess.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $child = ($argv[1] ?? '') === '--child'; $tmpFiles = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { return empty($GLOBALS['scenario']['deny']); }
function base_url($path = '') { return '/' . $path; }
function int_to_roman($month) { return 'XI'; }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci, $child;
    $event = array('message' => $message, 'status' => $status, 'context' => $context, 'calls' => $ci->db->calls);
    $events[] = $event;
    if ($child) echo 'AUDIT:' . json_encode($event) . "\n";
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {} #[\AllowDynamicProperties]
class P6Denied extends RuntimeException {}
class Kwitansi_deposit_model { public static function spk_number($row) { return 'SPK-1'; } }
class P6Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row_array() { return $this->rows[0] ?? array(); }
    function result_array() { return $this->rows; }
}
class P6Db
{
    public $calls = array(); private $table = ''; public $commits = 0;
    function __call($name, $args) { return $this; }
    function from($table) { $this->table = explode(' ', $table)[0]; return $this; }
    function get($table = null) { return $this->resolve($table ?: $this->table); }
    function get_where($table, $where = array()) { return $this->resolve($table); }
    function query($sql, $binds = false)
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        $this->calls[] = 'query:' . (is_array($binds) ? 'bound' : 'raw');
        return new P6Result(array(array('id' => 9, 'tanggal_transaksi' => '2026-10-01', 'reference_no' => 'R1', 'keterangan' => 'PRIVATE KET',
            'nominal_kredit' => '10.00', 'nominal_debit' => '0', 'saldo' => '10.00')));
    }
    function field_exists($field, $table) { return true; }
    private function resolve($table)
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return new P6Result(array());
        if ($table === 'ms_bank') return new P6Result(array(array('id' => 5, 'bank' => '22', 'rekening' => '999', 'nama' => 'PRIVATE', 'deleted' => '0')));
        if ($table === 'tr_alokasi_detail') return new P6Result(array(array('id' => 1, 'sts' => '0', 'tanggal_transaksi' => '2026-10-01',
            'reference_no' => 'R1', 'keterangan' => 'PRIVATE KET', 'nominal_kredit' => '10.00', 'nominal_debit' => '0', 'saldo' => '10.00')));
        if ($table === 'tr_kwitansi_deposit') return new P6Result(array(array('no_kwitansi' => 'K1', 'nm_customer' => 'PRIVATE', 'nilai_kwitansi' => '5', 'id_spk_penawaran' => 'S', 'po_customer' => '', 'spk_snapshot' => '')));
        return new P6Result(array());
    }
    function insert($table, $data)
    {
        $this->calls[] = 'insert:' . $table;
        $fail = $GLOBALS['scenario']['insert_fail'] ?? null;
        return $fail === null || $fail !== $table;
    }
    function insert_id() { return 1; }
    function insert_batch($table, $rows) { $this->calls[] = 'insert_batch'; $f = $GLOBALS['scenario']['insert_fail'] ?? null; return $f === null || $f !== 'insert_batch'; }
    function update_batch($table, $rows, $key) { $this->calls[] = 'update_batch'; return empty($GLOBALS['scenario']['update_fail']) ? 1 : false; }
    function error($arg = null) { return array('code' => 1, 'message' => 'PRIVATE SQL'); }
    function trans_begin() { $this->calls[] = 'begin'; return empty($GLOBALS['scenario']['begin_fail']); }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { $this->commits++; $this->calls[] = 'commit'; return empty($GLOBALS['scenario']['commit_fail']); }
    function trans_rollback() { $this->calls[] = 'rollback'; return true; }
    function last_query() { return 'SQL'; }
}
class P6Auth
{
    function user_id() { return 7; }
    function is_admin() { return empty($GLOBALS['scenario']['non_admin']); }
    function restrict($permission) { if (!has_permission($permission)) { if ($GLOBALS['child']) exit; throw new P6Denied('Denied'); } }
}
class P6Input { public $post; function post($key = null, $xss = null) { return $key === null ? $this->post : ($this->post[$key] ?? null); } }
class P6Session { function userdata($key) { return array('username' => 'tester', 'id_user' => 7); } }
class P6Load { function library($name, $config = null) {} function helper($name) {} function model($name) {} }
class P6Template { function title($title) {} function render($view, $data = array()) { echo 'VIEW:' . $view; } }
class P6Upload
{
    public $path = '';
    function initialize($config) {}
    function do_upload($field) { return empty($GLOBALS['scenario']['upload_fail']); }
    function data() { return array('full_path' => $this->path, 'file_name' => 'PRIVATE.csv'); }
    function display_errors() { return 'UPLOAD_ERROR'; }
}
class P6Model
{
    function generate_id() { return '00001/RKN-KRG/XI/26'; }
    function get_alokasi() { if (!empty($GLOBALS['scenario']['model_query_error'])) throw new RuntimeException('PRIVATE SQL'); echo json_encode(array('draw' => 1, 'data' => array())); return 3; }
    function get_transaction_for_split($id)
    {
        if (!empty($GLOBALS['scenario']['model_query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($GLOBALS['scenario']['missing'])) return false;
        return array('id' => 1, 'tanggal_transaksi' => '2026-10-01', 'keterangan' => 'PRIVATE KET', 'nominal_kredit' => '10', 'nominal_debit' => '0', 'saldo' => '10', 'sisa' => '10',
            'reference_no' => 'R1', 'tipe_bank' => 5, 'jenis_bank' => 22);
    }
    function update_alokasi_header($id) { $GLOBALS['ci']->db->calls[] = 'header'; }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('KALIBRASI_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Alokasi_kalibrasi.php';

function csvText($kind)
{
    $header = "No. rekening : 1234567890\nPeriode : 01/11/2026 - 30/11/2026\nSaldo Awal : 1,000.00\nMutasi Debet : 0\nMutasi Kredit : 0\nSaldo Akhir : 0\n\n";
    if ($kind === 'empty') return $header . "30/11/2026,PRIVATE,436,\"0.00 CR\",\"0.00\"\n";
    return $header . "30/11/2026,TRSF PRIVATE,436,\"1,500.00 CR\",\"2,500.00\"\n01/12/2026,BYR PRIVATE,206,\"100.00 DB\",\"2,400.00\"\n";
}
function runP6($method, $options = array(), $post = array(), $args = array())
{
    global $ci, $scenario, $events, $cases, $tmpFiles;
    $scenario = $options; $events = array(); $cases++;
    $ci = (new ReflectionClass('Alokasi_kalibrasi'))->newInstanceWithoutConstructor();
    $ci->db = new P6Db; $ci->auth = new P6Auth; $ci->input = new P6Input; $ci->input->post = $post; $ci->load = new P6Load;
    $ci->session = new P6Session; $ci->template = new P6Template; $ci->upload = new P6Upload; $ci->Alokasi_kalibrasi_model = new P6Model; $ci->Kwitansi_deposit_model = new Kwitansi_deposit_model;
    $ci->module_audit_recorder = new Module_audit_recorder;
    $_FILES = empty($options['no_file']) ? array('upload_csv' => array('name' => 'PRIVATE.csv')) : array();
    $tmp = tempnam(sys_get_temp_dir(), 'p6'); $tmpFiles[] = $tmp;
    file_put_contents($tmp, csvText($options['csv'] ?? 'valid')); $ci->upload->path = $tmp;
    ob_start(); $error = null;
    try { call_user_func_array(array($ci, $method), $args); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events));
    $event = $events[0]; check($event['context']['module'] === 'alokasi_kalibrasi' && $event['context']['methode'] === $method, 'Correct audit identity');
    $json = json_encode($event);
    foreach (array('PRIVATE', '1234567890', 'UPLOAD_ERROR', 'TRSF') as $secret) check(strpos($json, $secret) === false, $method . ': audit leaks ' . $secret);
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
if ($child) { $p = json_decode(base64_decode($argv[2]), true); runP6($p[0], $p[1], $p[2], $p[3] ?? array()); exit; }
function runChild($method, $options = array(), $post = array())
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --child ' . escapeshellarg(base64_encode(json_encode(array($method, $options, $post, array()))));
    exec($cmd . ' 2>&1', $lines, $code);
    $audits = array(); foreach ($lines as $l) if (strpos($l, 'AUDIT:') === 0) $audits[] = json_decode(substr($l, 6), true);
    check(count($audits) === 1, $method . ' child: expected one audit event, got ' . count($audits) . ' / ' . implode("\n", $lines));
    return array($audits[0], implode("\n", $lines));
}

function jsonOut($out) { return json_decode($out, true); }
$bank = array('bank' => '21', 'jenis_bank' => '7');
// index + get_bank_sesuai_alokasi
foreach (array('index' => array(), 'get_bank_sesuai_alokasi' => array('bank' => '5')) as $method => $post) {
    list($event, $out) = runP6($method, array(), $post); check($event['status'] === 1 && $out !== '', 'Read succeeded ' . $method);
    list($event, , $error) = runP6($method, array('deny' => true), $post); check($event['status'] === 0 && $event['context']['data']['reason'] === 'permission_denied' && $error instanceof P6Denied, 'Denied ' . $method);
    list($event, , $error) = runP6($method, array('query_error' => true), $post); check($event['status'] === 0 && $error !== null, 'Query failure ' . $method);
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out) = runP6($method, array($fault => true), $post); check($event['status'] === 1 && $out !== '', 'Read survives ' . $fault . ' ' . $method); }
}
list($event, , , $ci) = runP6('get_bank_sesuai_alokasi', array(), array('bank' => '5" OR 1=1 --'));
check(in_array('query:bound', $ci->db->calls, true) && !in_array('query:raw', $ci->db->calls, true) && $event['context']['data']['row_count'] === 1, 'Bank filter is bound, row_count reported');

// upload_rekening_koran (Add)
list($event, $out, , $ci) = runP6('upload_rekening_koran', array(), $bank);
check($event['status'] === 1 && $event['context']['data']['outcome'] === 'committed' && $event['context']['data']['row_count'] === 2 && jsonOut($out)['status'] === 1, 'Upload committed');
check($ci->db->calls === array('begin', 'insert:tr_alokasi', 'insert_batch', 'commit'), 'Upload write order: ' . implode(',', $ci->db->calls));
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out) = runP6('upload_rekening_koran', array($fault => true), $bank); check($event['status'] === 1 && jsonOut($out)['status'] === 1, 'Upload survives ' . $fault); }
list($event, , $error) = runP6('upload_rekening_koran', array('deny' => true), $bank); check($event['status'] === 0 && $error instanceof P6Denied, 'Upload denied (Add permission)');
list($event, $out, , $ci) = runP6('upload_rekening_koran', array('no_file' => true), $bank); check($event['status'] === 0 && $event['context']['data']['reason'] === 'no_file' && $ci->db->calls === array(), 'Upload without file');
list($event, $out, , $ci) = runP6('upload_rekening_koran', array('csv' => 'empty'), $bank); check($event['status'] === 0 && $event['context']['data']['reason'] === 'empty_file' && jsonOut($out)['status'] === 0 && !in_array('begin', $ci->db->calls, true), 'Upload without rows writes nothing');
foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'transaction_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
    list($event, $out, , $ci) = runP6('upload_rekening_koran', array($fault => true), $bank);
    check($event['status'] === 0 && $event['context']['data']['reason'] === $reason && jsonOut($out)['status'] === 0, 'Upload failure ' . $reason);
    check($fault === 'begin_fail' ? !in_array('insert:tr_alokasi', $ci->db->calls, true) : in_array('rollback', $ci->db->calls, true), 'Upload rollback on ' . $fault);
}
list($event, $out) = runChild('upload_rekening_koran', array('upload_fail' => true), $bank); check($event['status'] === 0 && $event['context']['data']['reason'] === 'upload_failed' && strpos($out, 'UPLOAD_ERROR') !== false, 'Upload failure exits once');
foreach (array('tr_alokasi', 'insert_batch') as $table) {
    list($event, $out) = runChild('upload_rekening_koran', array('insert_fail' => $table), $bank);
    check($event['status'] === 0 && $event['context']['data']['reason'] === 'write_failed' && in_array('rollback', $event['calls'], true) && !in_array('commit', $event['calls'], true), 'Upload insert failure ' . $table);
}
foreach ($tmpFiles as $f) { if (file_exists($f)) unlink($f); }
echo 'PASS alokasi_kalibrasi batch 2: ' . $cases . " controller/recorder scenarios\n";
