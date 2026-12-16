<?php
// Audit Trail Fase 6 batch 2 (alokasi, 7 endpoint). Controller, recorder, dan parser rekening koran asli;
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
    function get_where($table, $where = array())
    {
        global $scenario;
        if ($table === 'tr_alokasi_detail' && isset($where['status_approval']) && !empty($scenario['not_pending'])) return new P6Result(array());
        if ($table === 'tr_kwitansi_deposit' && !empty($scenario['no_kwitansi'])) return new P6Result(array());
        return $this->resolve($table);
    }
    function query($sql, $binds = false)
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        $this->calls[] = 'query:' . (is_array($binds) ? 'bound' : 'raw');
        return new P6Result(array(array('id' => 9, 'tanggal_transaksi' => '2026-10-01', 'reference_no' => 'R1', 'keterangan' => 'PRIVATE KET',
            'nominal_kredit' => '10.00', 'nominal_debit' => '0', 'saldo' => '10.00')));
    }
    function field_exists($field, $table) { return true; }
    function where($key, $value = null) { if (substr((string)$key, -15) === 'status_approval') $this->calls[] = 'where:status_approval=' . $value; return $this; }
    function where_in($key, $values) { $this->calls[] = 'where_in:' . implode('|', $values); return $this; }
    function affected_rows() { return $GLOBALS['scenario']['affected'] ?? 1; }
    function count_all_results($table = '') { return $GLOBALS['scenario']['remaining'] ?? 0; }
    function delete($table, $where = '') { $this->calls[] = 'delete:' . $table; return true; }
    function update($table, $data, $where = null) { $this->calls[] = 'update:' . $table; return true; }
    private function resolve($table)
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return new P6Result(array());
        if ($table === 'ms_bank') return new P6Result(array(array('id' => 5, 'bank' => '22', 'rekening' => '999', 'nama' => 'PRIVATE', 'deleted' => '0')));
        if ($table === 'tr_alokasi_split') return !empty($scenario['no_split']) ? new P6Result(array()) : new P6Result(array(array('id' => 4, 'jenis_alokasi' => '1', 'nominal' => '10', 'no_kwitansi' => null, 'created_date' => '2026-10-01 00:00:00')));
        if ($table === 'tr_alokasi_detail') return new P6Result(array(array('id' => 1, 'sts' => '0', 'nama_bank' => 'PRIVATE', 'rekening' => '999', 'nama' => 'PRIVATE', 'tipe_bank' => '', 'jenis_bank' => '', 'tanggal_transaksi' => '2026-10-01',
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
    function save_split_alokasi($id, $splits, $user) { $GLOBALS['ci']->db->calls[] = 'model:save_split'; return empty($GLOBALS['scenario']['model_fail']); }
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
require getenv('ALOKASI_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Alokasi.php';

function runP6($method, $options = array(), $post = array(), $args = array())
{
    global $ci, $scenario, $events, $cases, $tmpFiles;
    $scenario = $options; $events = array(); $cases++;
    $ci = (new ReflectionClass('Alokasi'))->newInstanceWithoutConstructor();
    $ci->db = new P6Db; $ci->auth = new P6Auth; $ci->input = new P6Input; $ci->input->post = $post; $ci->load = new P6Load;
    $ci->session = new P6Session; $ci->template = new P6Template; $ci->upload = new P6Upload; $ci->Alokasi_model = new P6Model; $ci->Kwitansi_deposit_model = new Kwitansi_deposit_model;
    $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { call_user_func_array(array($ci, $method), $args); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events));
    $event = $events[0]; check($event['context']['module'] === 'alokasi' && $event['context']['methode'] === $method, 'Correct audit identity');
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

function eventOf($method, $options = array(), $post = array(), $args = array()) { return runP6($method, $options, $post, $args); }
function jsonOut($out) { return json_decode($out, true); }
function noWrites($ci) { foreach ($ci->db->calls as $c) if (preg_match('/^(update|delete|insert|begin|commit|model:)/', $c)) return false; return true; }

// 1. Baca: get_view_split_alokasi, review_upload, get_pending_alokasi.
$read = array('get_view_split_alokasi' => array('id' => '1'), 'review_upload' => array(), 'get_pending_alokasi' => array('id_header' => 'H1'));
foreach ($read as $method => $post) {
    $args = $method === 'review_upload' ? array('H1') : array();
    list($event, $out) = runP6($method, array(), $post, $args); check($event['status'] === 1 && $out !== '', 'Read succeeded ' . $method);
    list($event, , $error) = runP6($method, array('deny' => true), $post, $args); check($event['status'] === 0 && $event['context']['data']['reason'] === 'permission_denied' && $error instanceof P6Denied, 'Denied read ' . $method);
    if ($method !== 'review_upload') { list($event, , $error) = runP6($method, array('query_error' => true), $post, $args); check($event['status'] === 0 && $error !== null, 'Query failure ' . $method); }
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out) = runP6($method, array($fault => true), $post, $args); check($event['status'] === 1 && $out !== '', 'Read survives ' . $fault . ' ' . $method); }
}
list($event, $out) = runP6('get_view_split_alokasi', array(), array()); check($event['status'] === 0 && $event['context']['data']['reason'] === 'invalid_id' && jsonOut($out)['status'] === 0, 'View split invalid ID');
list($event) = runP6('get_view_split_alokasi', array(), array('id' => array('x'))); check($event['status'] === 0, 'View split array ID');
list($event, $out) = runP6('get_view_split_alokasi', array('missing' => true), array('id' => '1')); check($event['status'] === 0 && $event['context']['data']['reason'] === 'not_found', 'View split transaction missing');
list($event, $out) = runP6('get_view_split_alokasi', array('no_split' => true), array('id' => '1')); check($event['status'] === 0 && $event['context']['data']['reason'] === 'split_not_found', 'View split rows missing');
list($event, $out) = runP6('get_view_split_alokasi', array(), array('id' => '1')); check($event['context']['data']['row_count'] === 1, 'View split row_count');
list($event, $out) = runP6('get_pending_alokasi', array(), array()); check($event['status'] === 0 && $event['context']['data']['reason'] === 'invalid_id' && jsonOut($out) === array('data' => array()), 'Pending invalid header keeps JSON contract');
list($event, $out, , $ci) = runP6('get_pending_alokasi', array(), array('id_header' => 'H1')); check($event['context']['data']['row_count'] === 1 && in_array('where:status_approval=pending', $ci->db->calls, true), 'Pending list filters pending');

// 2. save_split_alokasi (Add).
$split = array('id' => '1', 'splits' => array(array('jenis_alokasi' => '1', 'nominal' => '10')));
list($event, $out, , $ci) = runP6('save_split_alokasi', array(), $split);
check($event['status'] === 1 && $event['context']['data']['outcome'] === 'committed' && $event['context']['data']['split_count'] === 1 && jsonOut($out)['status'] === 1 && in_array('model:save_split', $ci->db->calls, true), 'Split committed');
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out) = runP6('save_split_alokasi', array($fault => true), $split); check($event['status'] === 1 && jsonOut($out)['status'] === 1, 'Split survives ' . $fault); }
list($event, , $error) = runP6('save_split_alokasi', array('deny' => true), $split); check($event['status'] === 0 && $error instanceof P6Denied, 'Split denied');
$bad = array('empty_id' => array(array('splits' => $split['splits']), 'invalid_id'), 'array_id' => array(array('id' => array('x'), 'splits' => $split['splits']), 'invalid_id'),
    'no_splits' => array(array('id' => '1'), 'empty_splits'), 'string_splits' => array(array('id' => '1', 'splits' => 'x'), 'empty_splits'),
    'scalar_row' => array(array('id' => '1', 'splits' => array('x')), 'invalid_splits'),
    'bad_jenis' => array(array('id' => '1', 'splits' => array(array('jenis_alokasi' => '9', 'nominal' => '10'))), 'invalid_jenis'),
    'zero_nominal' => array(array('id' => '1', 'splits' => array(array('jenis_alokasi' => '1', 'nominal' => '0'))), 'invalid_nominal'),
    'mismatch' => array(array('id' => '1', 'splits' => array(array('jenis_alokasi' => '1', 'nominal' => '9'))), 'total_mismatch'),
    'dup_kwitansi' => array(array('id' => '1', 'splits' => array(array('jenis_alokasi' => '8', 'nominal' => '5', 'no_kwitansi' => 'K1'), array('jenis_alokasi' => '8', 'nominal' => '5', 'no_kwitansi' => 'K1'))), 'duplicate_kwitansi'));
foreach ($bad as $name => $c) { list($event, $out, , $ci) = runP6('save_split_alokasi', array(), $c[0]); check($event['status'] === 0 && $event['context']['data']['reason'] === $c[1] && jsonOut($out)['status'] === 0 && noWrites($ci), 'Split rejected ' . $name); }
list($event, $out, , $ci) = runP6('save_split_alokasi', array('no_kwitansi' => true), array('id' => '1', 'splits' => array(array('jenis_alokasi' => '8', 'nominal' => '10', 'no_kwitansi' => 'K9')))); check($event['status'] === 0 && $event['context']['data']['reason'] === 'kwitansi_unavailable' && noWrites($ci), 'Split kwitansi unavailable');
list($event, $out, , $ci) = runP6('save_split_alokasi', array('missing' => true), $split); check($event['status'] === 0 && $event['context']['data']['reason'] === 'not_found' && noWrites($ci), 'Split transaction missing');
list($event, $out) = runP6('save_split_alokasi', array('model_fail' => true), $split); check($event['status'] === 0 && $event['context']['data']['reason'] === 'save_failed' && jsonOut($out)['status'] === 0, 'Split model failure');
list($event, , $error) = runP6('save_split_alokasi', array('model_query_error' => true), $split); check($event['status'] === 0 && $error !== null, 'Split model exception');
list($event) = runP6('save_split_alokasi', array('query_error' => true), $split); check($event['status'] === 0, 'Split query failure');

// 3. approve_data (Manage), delete_pending_data (Delete), update_pending_data (Manage).
$mut = array('approve_data' => array('Manage', 'update'), 'delete_pending_data' => array('Delete', 'delete'));
foreach ($mut as $method => $info) {
    foreach (array('ids' => array('ids' => array('1', '2')), 'header' => array('id_header' => 'H1')) as $label => $post) {
        list($event, $out, , $ci) = runP6($method, array('affected' => 2), $post);
        check($event['status'] === 1 && $event['context']['data']['affected_count'] === 2 && $event['context']['data']['outcome'] === 'committed' && jsonOut($out)['status'] === 1, $method . ' ' . $label . ' committed');
        check(in_array('where:status_approval=pending', $ci->db->calls, true) && in_array($info[1] . ':tr_alokasi_detail', $ci->db->calls, true) && end($ci->db->calls) === 'commit', $method . ' ' . $label . ' only touches pending rows inside a transaction: ' . implode(',', $ci->db->calls));
        foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out) = runP6($method, array($fault => true), $post); check($event['status'] === 1 && jsonOut($out)['status'] === 1, $method . ' survives ' . $fault); }
        list($event, $out, , $ci) = runP6($method, array('affected' => 0), $post); check($event['status'] === 0 && $event['context']['data']['reason'] === 'not_pending_or_missing' && jsonOut($out)['status'] === 0, $method . ' ' . $label . ' no pending rows is not success');
        foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
            list($event, $out, , $ci) = runP6($method, array($fault => true), $post);
            check($event['status'] === 0 && $event['context']['data']['reason'] === $reason && jsonOut($out)['status'] === 0, $method . ' failure ' . $fault);
            if ($fault === 'begin_fail') check(!in_array($info[1] . ':tr_alokasi_detail', $ci->db->calls, true), $method . ' writes nothing when begin fails');
            else check(in_array('rollback', $ci->db->calls, true) && ($fault === 'commit_fail' || !in_array('commit', $ci->db->calls, true)), $method . ' rollback on ' . $fault);
        }
    }
    list($event, , $error) = runP6($method, array('deny' => true), array('ids' => array('1'))); check($event['status'] === 0 && $error instanceof P6Denied, $method . ' denied (' . $info[0] . ')');
    foreach (array(array(), array('ids' => 'x'), array('ids' => array(array('a'))), array('ids' => array('')), array('id_header' => array('x'))) as $post) {
        list($event, $out, , $ci) = runP6($method, array(), $post); check($event['status'] === 0 && $event['context']['data']['reason'] === 'invalid_input' && jsonOut($out)['status'] === 0 && noWrites($ci), $method . ' invalid input ' . json_encode($post));
    }
}
list($event, $out, , $ci) = runP6('delete_pending_data', array('affected' => 3, 'remaining' => 0), array('id_header' => 'H1'));
check($event['context']['data']['deleted_header'] === true && in_array('delete:tr_alokasi', $ci->db->calls, true), 'Delete removes empty header');
list($event, $out, , $ci) = runP6('delete_pending_data', array('affected' => 3, 'remaining' => 2), array('id_header' => 'H1'));
check($event['context']['data']['deleted_header'] === false && !in_array('delete:tr_alokasi', $ci->db->calls, true), 'Delete keeps header with remaining details');
list($event, $out, , $ci) = runP6('delete_pending_data', array('affected' => 1), array('ids' => array('1', '1', '2')));
check(in_array('where_in:1|2', $ci->db->calls, true), 'IDs are normalized and de-duplicated');

$upd = array('id' => '1', 'keterangan' => 'PRIVATE KET', 'nominal_debit' => '1,500.50', 'nominal_kredit' => '', 'reference_no' => 'R1');
list($event, $out, , $ci) = runP6('update_pending_data', array(), $upd);
check($event['status'] === 1 && $event['context']['data']['outcome'] === 'committed' && jsonOut($out)['status'] === 1 && in_array('where:status_approval=pending', $ci->db->calls, true) && end($ci->db->calls) === 'commit', 'Update committed: ' . implode(',', $ci->db->calls));
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out) = runP6('update_pending_data', array($fault => true), $upd); check($event['status'] === 1 && jsonOut($out)['status'] === 1, 'Update survives ' . $fault); }
list($event, , $error) = runP6('update_pending_data', array('deny' => true), $upd); check($event['status'] === 0 && $error instanceof P6Denied, 'Update denied');
list($event, $out, , $ci) = runP6('update_pending_data', array('not_pending' => true), $upd); check($event['status'] === 0 && $event['context']['data']['reason'] === 'not_pending_or_missing' && !in_array('update:tr_alokasi_detail', $ci->db->calls, true), 'Update refuses non-pending row');
list($event, $out, , $ci) = runP6('update_pending_data', array('affected' => 0), $upd); check($event['status'] === 1, 'Update with unchanged values still succeeds');
foreach (array(array('keterangan' => '  ') + $upd, array('nominal_debit' => 'abc') + $upd, array('nominal_kredit' => '-5') + $upd, array('id' => '') + $upd, array('id' => array('x')) + $upd, array('keterangan' => array('x')) + $upd) as $post) {
    list($event, $out, , $ci) = runP6('update_pending_data', array(), $post); check($event['status'] === 0 && $event['context']['data']['reason'] === 'invalid_input' && jsonOut($out)['status'] === 0 && noWrites($ci), 'Update invalid input');
}
foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
    list($event, $out, , $ci) = runP6('update_pending_data', array($fault => true), $upd); check($event['status'] === 0 && $event['context']['data']['reason'] === $reason && jsonOut($out)['status'] === 0, 'Update failure ' . $reason);
}
list($event, , $error) = runP6('update_pending_data', array('query_error' => true), $upd); check($event['status'] === 0 && $error !== null, 'Update query failure');

echo 'PASS alokasi batch 2: ' . $cases . " controller/recorder scenarios\n";
