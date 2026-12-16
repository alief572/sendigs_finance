<?php
// Audit Trail Fase 7 batch 4 (purchase_request, 10 endpoint): lookup inventori cari_inven1, get_inven2, get_inven3, get_compotition_new,
// get_dimensi, get_compotition_old, get_dimensi_old, get_compotition, dan dua endpoint tulis update_dtpr, request_approval.
// Controller, recorder, dan Pr_model asli (bagian bind); DB, auth, dan input adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBACC', 'acc');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $d = $GLOBALS['scenario']['deny'] ?? null; return !$d || ($d !== true && $d !== $permission); }
function base_url($path = '') { return '/' . $path; }
function show_error($message, $status = 500) { throw new P7Exit('show_error:' . $status); }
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
class P7Denied extends RuntimeException {}
class P7Exit extends RuntimeException {}
class P7Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function row() { return $this->rows ? (object)$this->rows[0] : null; }
}
class P7Db
{
    public $calls = array(); public $binds = array(); public $updates = array(); private $n = 0;
    function __call($name, $args) { return $this; }
    function query($sql, $binds = false)
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        $trim = ltrim($sql);
        $this->calls[] = (stripos($trim, 'UPDATE') === 0 ? 'sql_update:' : 'select:') . (is_array($binds) ? 'bound' : (strpos($sql, "OR '1'='1") !== false ? 'injected' : 'static'));
        if (is_array($binds)) $this->binds[] = $binds;
        if (stripos($trim, 'UPDATE') === 0) return empty($scenario['update_fail']);
        if (stripos($trim, 'SELECT a.* FROM dt_trans_pr') === 0) return new P7Result(array(array('idmaterial' => 'M1'), array('idmaterial' => 'M2')));
        if (!empty($scenario['missing'])) return new P7Result(array());
        if (stripos($sql, 'ms_inventory_category3') !== false && !empty($scenario['category_missing'])) return new P7Result(array());
        return new P7Result(array(array('id_category1' => 'C1"<b>', 'kode_barang' => 'KB-1', 'so_number' => 'SO1')));
    }
    function update($table, $set, $where) { $this->calls[] = 'update'; $this->updates[] = array($table, $set, $where); return empty($GLOBALS['scenario']['update_fail']); }
    function trans_begin() { $this->calls[] = 'begin'; return empty($GLOBALS['scenario']['begin_fail']); }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { $this->calls[] = 'commit'; return empty($GLOBALS['scenario']['commit_fail']); }
    function trans_rollback() { $this->calls[] = 'rollback'; return true; }
}
class P7Auth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new P7Denied('Denied'); } }
class P7Output { public $status = 200; function set_status_header($code) { $this->status = $code; return $this; } }
class P7Input { function post($key = null) { $p = $GLOBALS['scenario']['post'] ?? array(); return $key === null ? $p : ($p[$key] ?? null); } }
class P7Load { function library($name, $config = null) {} function helper($name) {} function model($name) {} }
class P7PrModel
{
    private $with;
    function __construct($withEdit) { $this->with = $withEdit; }
    private function rows($rows) { if (!empty($GLOBALS['scenario']['query_error'])) throw new RuntimeException('PRIVATE SQL'); return empty($GLOBALS['scenario']['missing']) ? $rows : array(); }
    function level_2($id) { return $this->rows(array((object)array('id_category1' => 'L2"<b>', 'nama' => 'Nama<i>2'))); }
    function level_3($id) { return $this->rows(array((object)array('id_category2' => 'L3', 'nama' => 'Nama<i>3'))); }
    function compotition($id) { return $this->rows(array((object)array('id_compotition' => 'CP"1', 'name_compotition' => 'Comp<u>'))); }
    function bentuk($id) { return $this->rows(array((object)array('id_dimensi' => 'DM"1', 'nm_dimensi' => 'Dim<u>'))); }
    function __call($name, $args)
    {
        if ($this->with && $name === 'compotition_edit') return $this->compotition($args[0]);
        if ($this->with && $name === 'bentuk_edit') return $this->bentuk($args[0]);
        throw new Error('Call to undefined method Pr_model::' . $name . '()');
    }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PR_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_request.php';
require getenv('PR_MODEL') ?: dirname(__DIR__) . '/models/Pr_model.php';

function runP7($method, $options = array(), $get = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array(); $_GET = $get;
    $ci = (new ReflectionClass('Purchase_request'))->newInstanceWithoutConstructor();
    $ci->db = new P7Db; $ci->auth = new P7Auth; $ci->load = new P7Load; $ci->output = new P7Output; $ci->input = new P7Input;
    $ci->Pr_model = new P7PrModel(!empty($options['edit_model'])); $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $level = ob_get_level(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    check(ob_get_level() === $level, $method . ': output buffer level must be balanced');
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events) . ($error ? ' / ' . $error->getMessage() : ''));
    $event = $events[0]; check($event['context']['module'] === 'purchase_request' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event), 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }
$INJ = "1' OR '1'='1";

// 1. Lookup inventori (GET): [method, GET valid, [GET tidak valid], 404 bila tidak ada, opsi]. Daftar kosong adalah hasil sah (bukan 404).
$lookups = array(
    array('cari_inven1', array('id_category3' => 'K1'), array(array(), array('id_category3' => array('a')), array('id_category3' => '')), true, array()),
    array('get_inven2', array('inventory_1' => 'T1'), array(array(), array('inventory_1' => '')), false, array()),
    array('get_inven3', array('inventory_2' => 'T2'), array(array(), array('inventory_2' => array('x'))), false, array()),
    array('get_compotition_new', array('inventory_2' => 'T2'), array(array(), array('inventory_2' => '')), false, array()),
    array('get_compotition', array('inventory_2' => 'T2'), array(array(), array('inventory_2' => '')), false, array()),
    array('get_dimensi', array('id_bentuk' => 'B1'), array(array(), array('id_bentuk' => array('x'))), false, array()),
    array('get_compotition_old', array('inventory_2' => 'T2'), array(array(), array('inventory_2' => '')), false, array('edit_model' => true)),
    array('get_dimensi_old', array('id_bentuk' => 'B1'), array(array(), array('id_bentuk' => '')), false, array('edit_model' => true)),
);
foreach ($lookups as $l) {
    list($method, $good, $bads, $notFound, $extra) = $l;
    list($event, $out, $error, $ci) = runP7($method, $extra, $good);
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && $out !== '' && $error === null && $ci->output->status === 200, $method . ' ok / ' . ($error ? $error->getMessage() : $out));
    list($event, $out, $error, $ci) = runP7($method, $extra + array('deny' => true), $good);
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P7Denied && $out === '' && $ci->db->calls === array(), $method . ' denied before any query');
    check($restricted === array('List_Outstanding_PR.View'), $method . ' needs View, got ' . implode(',', $restricted));
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runP7($method, $extra + array($fault => true), $good); check($event['status'] === 1 && $out !== '' && $error === null, $method . ' survives ' . $fault); }
    foreach ($bads as $bad) {
        list($event, $out, $error, $ci) = runP7($method, $extra, $bad);
        check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $out === '' && $error === null && $ci->output->status === 400 && $ci->db->calls === array(), $method . ' invalid ' . json_encode($bad));
    }
    list($event, $out, $error) = runP7($method, $extra + array('query_error' => true), $good);
    check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $out === '', $method . ' query failure audited and rethrown');
    list($event, $out, $error, $ci) = runP7($method, $extra + array('missing' => true), $good);
    if ($notFound) check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $out === '' && $ci->output->status === 404 && $error === null, $method . ' missing is a 404 without body');
    else check($event['status'] === 1 && data($event)['row_count'] === 0 && $error === null, $method . ' empty list is a valid result');
}
list(, $out, , $ci) = runP7('cari_inven1', array(), array('id_category3' => $INJ)); check(in_array('select:bound', $ci->db->calls, true) && !in_array('select:injected', $ci->db->calls, true) && $ci->db->binds[0] === array($INJ), 'cari_inven1 binds the id');
list(, $out) = runP7('cari_inven1', array(), array('id_category3' => 'K1')); check(strpos($out, '<b>') === false && strpos($out, 'C1&quot;&lt;b&gt;') !== false, 'cari_inven1 escapes the value');
list($event, $out) = runP7('get_inven2', array(), array('inventory_1' => 'T1'));
check(data($event)['row_count'] === 1 && strpos($out, "<option value='L2&quot;&lt;b&gt;'>Nama&lt;i&gt;2</option>") !== false && strpos($out, 'set_select') === false && strpos($out, '</select>') !== false, 'get_inven2 escapes and drops the stray set_select text: ' . $out);
list(, $out) = runP7('get_inven3', array(), array('inventory_2' => 'T2')); check(strpos($out, "<option value='L3'>Nama&lt;i&gt;3</option>") !== false, 'get_inven3 option markup');
foreach (array('get_compotition_new', 'get_compotition') as $m) { list(, $out) = runP7($m, array(), array('inventory_2' => 'T2')); check(strpos($out, "name='compo[1][id_compotition]'") !== false && strpos($out, "value='CP&quot;1'") !== false && strpos($out, 'Comp&lt;u&gt;') !== false && strpos($out, '<u>') === false, $m . ' rows escaped'); }
list(, $out) = runP7('get_dimensi', array(), array('id_bentuk' => 'B1')); check(strpos($out, "name='dimens[1][id_dimensi]'") !== false && strpos($out, "value='DM&quot;1'") !== false && strpos($out, 'Dim&lt;u&gt;') !== false, 'get_dimensi rows escaped');
list($event, $out) = runP7('get_dimensi_old', array('edit_model' => true), array('id_bentuk' => 'B1')); check($event['status'] === 1 && strpos($out, "value='DM&quot;1'") !== false, 'get_dimensi_old reads the dimension id from the row (was an undefined variable)');
// Pr_model tidak punya compotition_edit/bentuk_edit: kedua endpoint *_old gagal dan kegagalan dicatat.
foreach (array(array('get_compotition_old', array('inventory_2' => 'T2')), array('get_dimensi_old', array('id_bentuk' => 'B1'))) as $c) {
    list($event, $out, $error) = runP7($c[0], array(), $c[1]);
    check($event['status'] === 0 && data($event)['reason'] === 'exception' && $error instanceof Error && $out === '', $c[0] . ' fails because Pr_model lacks the *_edit method, and is audited');
}

// 2. request_approval: izin Add; ID PR divalidasi dan harus ada; transaksi terperiksa; status JSON dipertahankan.
$ra = array('post' => array('so_number' => 'SO1'));
list($event, $out, $error, $ci) = runP7('request_approval', $ra);
check($event['status'] === 1 && data($event)['outcome'] === 'committed' && data($event)['id'] === 'SO1' && json_decode($out, true) === array('status' => 1) && $error === null, 'request_approval ok: ' . $out);
check($ci->db->calls === array('select:bound', 'begin', 'update', 'commit') && $ci->db->updates[0] === array('material_planning_base_on_produksi', array('sts_req_app' => 1), array('so_number' => 'SO1')), 'request_approval write order: ' . implode(',', $ci->db->calls));
list($event, $out, $error, $ci) = runP7('request_approval', $ra + array('deny' => true));
check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P7Denied && $out === '' && $ci->db->calls === array() && $restricted === array('List_Outstanding_PR.Add'), 'request_approval needs Add and writes nothing when denied');
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out) = runP7('request_approval', $ra + array($fault => true)); check($event['status'] === 1 && json_decode($out, true) === array('status' => 1), 'request_approval survives ' . $fault); }
foreach (array(array(), array('so_number' => ''), array('so_number' => array('x')), array('so_number' => str_repeat('a', 65))) as $post) {
    list($event, $out, $error, $ci) = runP7('request_approval', array('post' => $post));
    check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && json_decode($out, true) === array('status' => 0) && $ci->db->calls === array(), 'request_approval invalid ' . json_encode($post));
}
list($event, $out, , $ci) = runP7('request_approval', $ra + array('missing' => true));
check($event['status'] === 0 && data($event)['reason'] === 'not_found' && json_decode($out, true) === array('status' => 0) && !in_array('begin', $ci->db->calls, true) && !in_array('update', $ci->db->calls, true), 'request_approval unknown PR is not a success and writes nothing');
foreach (array('begin_fail' => 'begin_failed', 'update_fail' => 'write_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
    list($event, $out, , $ci) = runP7('request_approval', $ra + array($fault => true));
    check($event['status'] === 0 && data($event)['reason'] === $reason && json_decode($out, true) === array('status' => 0), 'request_approval failure ' . $fault);
    check($fault === 'begin_fail' ? !in_array('update', $ci->db->calls, true) : in_array('rollback', $ci->db->calls, true), 'request_approval rollback on ' . $fault);
}
list($event, , $error) = runP7('request_approval', $ra + array('query_error' => true)); check($event['status'] === 0 && $error !== null, 'request_approval query failure is audited and rethrown');

// 3. update_dtpr: izin Manage; atomik; baris tanpa kategori dilewati (tidak ditimpa kosong).
list($event, $out, $error, $ci) = runP7('update_dtpr');
check($event['status'] === 1 && data($event)['row_count'] === 2 && data($event)['skipped_count'] === 0 && $out === '' && $error === null && $ci->output->status === 200, 'update_dtpr ok');
check($ci->db->calls === array('select:static', 'begin', 'select:bound', 'sql_update:bound', 'select:bound', 'sql_update:bound', 'commit'), 'update_dtpr order: ' . implode(',', $ci->db->calls));
check($ci->db->binds[0] === array('M1') && $ci->db->binds[1] === array('KB-1', 'M1') && $ci->db->binds[3] === array('KB-1', 'M2'), 'update_dtpr binds category and update values');
list($event, $out, $error, $ci) = runP7('update_dtpr', array('deny' => true));
check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P7Denied && $ci->db->calls === array() && $restricted === array('List_Outstanding_PR.Manage'), 'update_dtpr needs Manage and writes nothing when denied');
list($event, $out, $error, $ci) = runP7('update_dtpr', array('category_missing' => true));
check($event['status'] === 1 && data($event)['row_count'] === 0 && data($event)['skipped_count'] === 2 && !in_array('sql_update:bound', $ci->db->calls, true) && in_array('commit', $ci->db->calls, true), 'update_dtpr skips rows without a category instead of blanking kode_barang');
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error, $ci) = runP7('update_dtpr', array($fault => true)); check($event['status'] === 1 && $error === null && $ci->output->status === 200, 'update_dtpr survives ' . $fault); }
foreach (array('begin_fail' => 'begin_failed', 'update_fail' => 'write_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
    list($event, $out, $error, $ci) = runP7('update_dtpr', array($fault => true));
    check($event['status'] === 0 && data($event)['reason'] === $reason && $ci->output->status === 500 && $error === null, 'update_dtpr failure ' . $fault);
    if ($fault === 'begin_fail') check(!in_array('sql_update:bound', $ci->db->calls, true), 'update_dtpr writes nothing when begin fails');
    else check(in_array('rollback', $ci->db->calls, true), 'update_dtpr rolls back on ' . $fault);
}
list($event, , $error, $ci) = runP7('update_dtpr', array('query_error' => true)); check($event['status'] === 0 && $error !== null, 'update_dtpr query failure is audited and rethrown');

// 4. Pr_model asli: level_2, level_3, compotition, bentuk tidak lagi menggabungkan input ke SQL (dipakai juga oleh incoming dan purchase_order).
class P7ModelDb
{
    public $where = array();
    function __call($name, $args) { if ($name === 'where') $this->where[] = $args; return $this; }
    function get() { return new P7Result(array()); }
}
foreach (array('level_2', 'level_3', 'compotition', 'bentuk') as $fn) {
    $cases++;
    $model = new Pr_model; $model->db = new P7ModelDb; $model->$fn($INJ);
    $w = $model->db->where[0][0] ?? null;
    check(is_array($w) && in_array($INJ, $w, true) && $w['deleted'] === '0', 'Pr_model::' . $fn . ' passes the input as a bound value: ' . json_encode($model->db->where));
}

echo 'PASS purchase_request batch 4: ' . $cases . " controller/recorder scenarios\n";
