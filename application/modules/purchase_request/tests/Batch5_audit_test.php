<?php
// Audit Trail Fase 7 batch 5 (purchase_request, 10 endpoint tulis): approval, delDetail, Approved, saveNewPenawaran, SaveNew, SaveEdit,
// SaveEditHeader, saveEditPenawaran, deletePenawaran, saveEditInventory. Controller dan recorder asli; DB, auth, input dan Pr_model adalah fixture.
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
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'calls' => $ci->db->calls);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {} #[\AllowDynamicProperties]
class P7Denied extends RuntimeException {}
class P7Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function row() { return $this->rows ? (object)$this->rows[0] : null; }
}
class P7Db
{
    public $calls = array(); public $binds = array(); public $writes = array();
    function __call($name, $args) { return $this; }
    function query($sql, $binds = false)
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        $this->calls[] = 'select:' . (is_array($binds) ? 'bound' : (strpos($sql, "OR '1'='1") !== false ? 'injected' : 'static'));
        if (is_array($binds)) $this->binds[] = $binds;
        if (!empty($scenario['missing'])) return new P7Result(array());
        if (!empty($scenario['material_missing']) && (stripos($sql, 'ms_inventory_category3') !== false || stripos($sql, 'new_inventory_4') !== false)) return new P7Result(array());
        if (stripos($sql, 'mata_uang') !== false) return new P7Result(array(array('kurs' => !empty($scenario['kurs_zero']) ? '0' : '15000')));
        if (stripos($sql, 'perubahan_kurs') !== false) return new P7Result(array(array('nominal' => !empty($scenario['kurs_zero']) ? null : '16000')));
        return new P7Result(array(array('nama' => 'Mat 1', 'code' => 'C-1', 'so_number' => 'SO1', 'no_pr' => 'PR1', 'id_dimensi' => 'D1')));
    }
    private function write($kind, $table, $data, $where = null)
    {
        $this->calls[] = $kind . ':' . $table; $this->writes[] = array($kind, $table, $data, $where);
        return ($GLOBALS['scenario'][$kind . '_fail'] ?? null) === null ? true : ($GLOBALS['scenario'][$kind . '_fail'] !== $table);
    }
    function insert($table, $data) { return $this->write('insert', $table, $data); }
    function update($table, $set, $where = null) { return $this->write('update', $table, $set, $where); }
    function delete($table, $where = null) { return $this->write('delete', $table, null, $where); }
    function trans_begin() { $this->calls[] = 'begin'; return empty($GLOBALS['scenario']['begin_fail']); }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { $this->calls[] = 'commit'; return empty($GLOBALS['scenario']['commit_fail']); }
    function trans_rollback() { $this->calls[] = 'rollback'; return true; }
}
class P7Auth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new P7Denied('Denied'); } function user_id() { return 7; } }
class P7Output { public $status = 200; function set_status_header($code) { $this->status = $code; return $this; } }
class P7Input { function post($key = null) { $p = $GLOBALS['scenario']['post'] ?? array(); return $key === null ? $p : ($p[$key] ?? null); } }
class P7Session { function userdata($key) { return array('username' => 'tester'); } }
class P7Load { function library($name, $config = null) {} function helper($name) {} function model($name) {} }
class P7PrModel
{
    function generate_code($tgl) { if (!empty($GLOBALS['scenario']['query_error'])) throw new RuntimeException('PRIVATE SQL'); return 'P2600001'; }
    function BuatNomor($tgl) { return 'PR202612-0001'; }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PR_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_request.php';

function runP7($method, $options = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array(); $_POST = $options['post'] ?? array();
    $ci = (new ReflectionClass('Purchase_request'))->newInstanceWithoutConstructor();
    $ci->db = new P7Db; $ci->auth = new P7Auth; $ci->session = new P7Session; $ci->load = new P7Load; $ci->output = new P7Output; $ci->input = new P7Input;
    $ci->Pr_model = new P7PrModel; $ci->module_audit_recorder = new Module_audit_recorder;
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
function json_of($out) { return json_decode($out, true); }

$row = array('idmaterial' => 'M1', 'qty' => '2', 'weight' => '1', 'totalweight' => '1,000', 'odameter' => '1,5', 'width' => '', 'length' => '', 'suplier' => '5',
    'tanggal' => '2026-12-20', 'keterangan' => 'k', 'bentuk' => 'B', 'idbentuk' => '7', 'kodeproduk' => 'K1');
$kurs = array('kurs_terpakai' => '10', 'harga_penawaran' => '16000000');
$pen = array('no_penawaran' => 'N1', 'id_category3' => 'K1', 'bentuk_material' => 'B', 'id_bentuk' => '7', 'thickness' => '2', 'density' => '7', 'lotno' => 'L', 'width' => '1', 'forecast' => '5',
    'inven1' => 'A', 'bottom' => '1', 'dasar_harga' => '1', 'komisi' => '1', 'profit' => '1', 'keterangan' => 'k') + $kurs;
$cases_w = array(
    // method, izin, post valid, [post tidak valid], urutan call sukses, key respons, ada pemeriksaan not_found
    array('approval', 'List_Outstanding_PR.View', array('so_number' => 'SO1'), array(array(), array('so_number' => ''), array('so_number' => array('x')), array('so_number' => str_repeat('a', 65))),
        array('select:bound', 'begin', 'update:material_planning_base_on_produksi', 'commit'), array('status'), true),
    array('delDetail', 'List_Outstanding_PR.Delete', array('id' => 'D1'), array(array(), array('id' => ''), array('id' => array('x'))),
        array('select:bound', 'begin', 'update:ms_dimensi', 'commit'), array('pesan', 'status'), true),
    array('Approved', 'List_Outstanding_PR.Delete', array('id' => 'PR1'), array(array(), array('id' => ''), array('id' => array('x'))),
        array('select:bound', 'begin', 'update:tr_purchase_request', 'commit'), array('pesan', 'status'), true),
    array('deletePenawaran', 'List_Outstanding_PR.Delete', array('id' => 'CP1'), array(array(), array('id' => '')),
        array('select:bound', 'begin', 'delete:child_penawaran', 'commit'), array('pesan', 'status'), true),
    array('SaveEditHeader', 'List_Outstanding_PR.Add', array('no_penawaran' => 'N1', 'no_surat' => 'S1', 'id_customer' => 'C1', 'exclude_vat' => 'Y'), array(array(), array('no_penawaran' => ''), array('no_surat' => 'S1')),
        array('select:bound', 'begin', 'update:tr_penawaran', 'commit'), array('pesan', 'code', 'status'), true),
    array('saveNewPenawaran', 'List_Outstanding_PR.Add', $pen, array(array(), array('no_penawaran' => 'N1') , array('harga_penawaran' => 'abc') + $pen, array('no_penawaran' => '') + $pen),
        array('select:bound', 'begin', 'insert:child_penawaran', 'commit'), array('pesan', 'code', 'status'), false),
    array('saveEditPenawaran', 'List_Outstanding_PR.Add', array('id_child_penawaran' => 'CP1', 'id_category3' => 'K1') + $kurs, array(array(), array('id_child_penawaran' => ''), array('harga_penawaran' => 'abc', 'id_child_penawaran' => 'CP1') + $kurs),
        array('select:bound', 'select:bound', 'begin', 'update:child_penawaran', 'commit'), array('pesan', 'code', 'status'), true),
    array('SaveNew', 'List_Outstanding_PR.Add', array('tanggal' => '2026-12-15', 'requestor' => 'Budi', 'dt' => array(1 => $row, 2 => array('idmaterial' => 'M2') + $row)),
        array(array(), array('tanggal' => '2026-12-15', 'requestor' => 'Budi'), array('tanggal' => '2026-13-45', 'requestor' => 'Budi', 'dt' => array(1 => $row)), array('tanggal' => '2026-12-15', 'requestor' => '', 'dt' => array(1 => $row)),
            array('tanggal' => '2026-12-15', 'requestor' => 'Budi', 'dt' => array()), array('tanggal' => '2026-12-15', 'requestor' => 'Budi', 'dt' => 'x'), array('tanggal' => '2026-12-15', 'requestor' => 'Budi', 'dt' => array(1 => array('qty' => '1')))),
        array('begin', 'insert:tr_purchase_request', 'select:bound', 'insert:dt_trans_pr', 'select:bound', 'insert:dt_trans_pr', 'commit'), array('pesan', 'code', 'status'), false),
    array('SaveEdit', 'List_Outstanding_PR.Add', array('no_pr' => 'PR1', 'no_surat' => 'S1', 'tanggal' => '2026-12-15', 'requestor' => 'Budi', 'dt' => array(1 => $row, 2 => array('idmaterial' => 'M2') + $row)),
        array(array(), array('no_pr' => ''), array('no_pr' => 'PR1', 'tanggal' => '2026-12-15', 'requestor' => 'Budi', 'dt' => array()), array('no_pr' => 'PR1', 'tanggal' => 'bukan', 'requestor' => 'Budi', 'dt' => array(1 => $row))),
        array('select:bound', 'select:bound', 'select:bound', 'begin', 'update:tr_purchase_request', 'delete:dt_trans_pr', 'insert:dt_trans_pr', 'insert:dt_trans_pr', 'commit'), array('pesan', 'code', 'status'), true),
);
$failures = array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed');
foreach ($cases_w as $c) {
    list($method, $perm, $post, $bads, $calls, $keys, $notFound) = $c;
    list($event, $out, $error, $ci) = runP7($method, array('post' => $post));
    check($event['status'] === 1 && data($event)['outcome'] === 'committed' && $error === null, $method . ' ok: ' . $out . ' / ' . ($error ? $error->getMessage() : ''));
    $resp = json_of($out); check($resp !== null && array_keys($resp) === $keys && $resp['status'] === 1, $method . ' keeps its JSON contract: ' . $out);
    check($ci->db->calls === $calls, $method . ' call order: ' . implode(',', $ci->db->calls));
    list($event, $out, $error, $ci) = runP7($method, array('post' => $post, 'deny' => true));
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P7Denied && $out === '' && $ci->db->calls === array() && $restricted === array($perm), $method . ' needs ' . $perm . ' and writes nothing when denied (got ' . implode(',', $restricted) . ')');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runP7($method, array('post' => $post, $fault => true)); check($event['status'] === 1 && json_of($out)['status'] === 1 && $error === null, $method . ' survives ' . $fault); }
    foreach ($bads as $bad) {
        list($event, $out, $error, $ci) = runP7($method, array('post' => $bad));
        check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && json_of($out)['status'] === 0 && $error === null && !in_array('begin', $ci->db->calls, true) && count($ci->db->writes) === 0, $method . ' invalid input ' . json_encode($bad) . ' -> ' . $out);
    }
    if ($notFound) {
        list($event, $out, $error, $ci) = runP7($method, array('post' => $post, 'missing' => true));
        check($event['status'] === 0 && data($event)['reason'] === 'not_found' && json_of($out)['status'] === 0 && !in_array('begin', $ci->db->calls, true) && count($ci->db->writes) === 0, $method . ' unknown record writes nothing: ' . $out);
    }
    foreach ($failures as $fault => $reason) {
        list($event, $out, $error, $ci) = runP7($method, array('post' => $post, $fault => true));
        check($event['status'] === 0 && data($event)['reason'] === $reason && json_of($out)['status'] === 0 && $error === null, $method . ' failure ' . $fault . ' -> ' . $out);
        if ($fault === 'begin_fail') check(count($ci->db->writes) === 0, $method . ' no write when begin fails');
        else check(in_array('rollback', $ci->db->calls, true), $method . ' rolls back on ' . $fault);
    }
    list($event, $out, $error, $ci) = runP7($method, array('post' => $post, 'insert_fail' => 'child_penawaran') + array('update_fail' => 'x'));
    if (in_array($method, array('saveNewPenawaran'), true)) check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true), $method . ' insert failure');
    list($event, , $error) = runP7($method, array('post' => $post, 'query_error' => true));
    check($event['status'] === 0 && $error !== null, $method . ' query failure is audited and rethrown');
}

// Kontrak dan isi tulisan.
list(, $out, , $ci) = runP7('SaveNew', array('post' => $cases_w[7][2]));
check(json_of($out)['code'] === 'P2600001', 'SaveNew returns the generated PR number');
$hdr = $ci->db->writes[0][2]; check($hdr['no_pr'] === 'P2600001' && $hdr['no_surat'] === 'PR202612-0001' && $hdr['created_by'] === 7 && $hdr['status'] === '1', 'SaveNew header values');
$d1 = $ci->db->writes[1][2]; check($d1['id_dt_pr'] === 'P2600001-1' && $d1['odameter'] === '15' && $d1['totalweight'] === '1000' && $d1['nama_material'] === 'Mat 1' && $d1['idameter'] === null && $ci->db->binds[0] === array('M1'), 'SaveNew detail values: optional keys are null (no PHP 8 undefined constant), commas removed, material bound');
list($event, $out, , $ci) = runP7('SaveNew', array('post' => $cases_w[7][2], 'material_missing' => true));
check($event['status'] === 1 && $ci->db->writes[1][2]['nama_material'] === null, 'SaveNew keeps its old tolerance when the material is not in ms_inventory_category3');
list($event, $out, , $ci) = runP7('SaveNew', array('post' => $cases_w[7][2], 'insert_fail' => 'dt_trans_pr'));
check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true) && json_of($out)['status'] === 0, 'SaveNew rolls back when a detail insert fails');
list($event, $out, , $ci) = runP7('SaveNew', array('post' => $cases_w[7][2], 'insert_fail' => 'tr_purchase_request'));
check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && !in_array('insert:dt_trans_pr', $ci->db->calls, true), 'SaveNew stops when the header insert fails');
list($event) = runP7('SaveEdit', array('post' => array('tanggal' => '2026-12-15 00:00:00') + $cases_w[8][2])); check($event['status'] === 1, 'SaveEdit accepts a datetime posted back from the database');
list($event) = runP7('SaveNew', array('post' => array('tanggal' => '2026-02-30') + $cases_w[7][2])); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input', 'SaveNew rejects an impossible date');
list($event, $out, , $ci) = runP7('SaveEdit', array('post' => $cases_w[8][2], 'material_missing' => true));
check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0 && !in_array('begin', $ci->db->calls, true), 'SaveEdit rejects an unknown material before deleting the old details');
list($event, $out, , $ci) = runP7('SaveEdit', array('post' => $cases_w[8][2], 'delete_fail' => 'dt_trans_pr'));
check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('insert:dt_trans_pr', $ci->db->calls, true), 'SaveEdit stops and rolls back when deleting the old details fails');
list(, , , $ci) = runP7('SaveEdit', array('post' => $cases_w[8][2]));
check($ci->db->writes[0][3] === array('no_pr' => 'PR1') && $ci->db->writes[1][3] === array('no_pr' => 'PR1') && $ci->db->writes[2][2]['kode_barang'] === 'C-1' && $ci->db->writes[2][2]['nama_material'] === 'Mat 1', 'SaveEdit scopes update/delete to the PR and reads material from new_inventory_4');
foreach (array('saveNewPenawaran' => 1, 'saveEditPenawaran' => 1) as $m => $_) {
    list($event, $out, , $ci) = runP7($m, array('post' => $m === 'saveNewPenawaran' ? $pen : array('id_child_penawaran' => 'CP1', 'id_category3' => 'K1') + $kurs));
    $w = $ci->db->writes[0][2]; check($w['harga_dolar'] == 1000 && $w['created_by'] === 7, $m . ' converts the price with the average rate (16000000 / 16000 = 1000)');
    list($event, $out, , $ci) = runP7($m, array('post' => $m === 'saveNewPenawaran' ? $pen : array('id_child_penawaran' => 'CP1', 'id_category3' => 'K1') + $kurs, 'kurs_zero' => true));
    check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, $m . ' rejects a missing/zero rate instead of dividing by zero');
}
foreach (array('spot', '30') as $k) { list(, , , $ci) = runP7('saveNewPenawaran', array('post' => array('kurs_terpakai' => $k) + $pen)); check($ci->db->writes[0][2]['harga_dolar'] == ($k === 'spot' ? 1066.6666666666667 : 1000) || abs($ci->db->writes[0][2]['harga_dolar'] - 16000000 / ($k === 'spot' ? 15000 : 16000)) < 0.0001, 'kurs ' . $k); }
list($event, , , $ci) = runP7('saveNewPenawaran', array('post' => array('kurs_terpakai' => 'lain') + $pen)); check($event['status'] === 1 && $ci->db->writes[0][2]['harga_dolar'] == 16000000, 'an unrecognised rate type uses rate 1 (the old code mistyped the variable and divided by nothing)');
list($event, , , $ci) = runP7('Approved', array('post' => array('id' => 'PR1'))); check($ci->db->writes[0][2] === array('status' => '2') && $ci->db->writes[0][3] === array('no_pr' => 'PR1'), 'Approved sets status 2 for that PR only');
list($event, , , $ci) = runP7('delDetail', array('post' => array('id' => 'D1'))); check($ci->db->writes[0][2] === array('deleted' => '1', 'deleted_by' => 7) && $ci->db->writes[0][3] === array('id_dimensi' => 'D1'), 'delDetail soft-deletes that dimension only');
list($event, , , $ci) = runP7('approval', array('post' => array('so_number' => 'SO1'))); check($ci->db->writes[0][2] === array('sts_req_app' => 1, 'app_req' => 1) && $ci->db->writes[0][3] === array('so_number' => 'SO1'), 'approval sets both flags for that PR only');

// saveEditInventory: Pr_model::generate_id tidak ada di repo, endpoint selalu fatal sebelum menulis; hanya dibungkus.
$inv = array('hd1' => array('1' => array('id_category3' => 'K1', 'id_bentuk' => 'B1')));
list($event, $out, $error, $ci) = runP7('saveEditInventory', array('post' => $inv));
check($event['status'] === 0 && data($event)['reason'] === 'exception' && $error instanceof Error && count($ci->db->writes) === 0 && in_array('rollback', $ci->db->calls, true), 'saveEditInventory still fails without Pr_model::generate_id, is audited, and writes nothing');
list($event, , $error, $ci) = runP7('saveEditInventory', array('post' => $inv, 'deny' => true));
check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P7Denied && $restricted === array('List_Outstanding_PR.Add'), 'saveEditInventory needs Add');

echo 'PASS purchase_request batch 5: ' . $cases . " controller/recorder scenarios\n";
