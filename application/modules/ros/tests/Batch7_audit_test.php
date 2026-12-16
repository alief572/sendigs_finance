<?php
// Audit Trail Fase 7 batch 7 (ros, 6 endpoint): get_po_by_supplier (baca) serta add_custom_pembiayaan, del_custom_pib, save_ros, del_ros,
// req_payment_ros (tulis). Controller dan recorder asli; DB, auth, input, upload dan model adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission)
{
    $d = $GLOBALS['scenario']['deny'] ?? null;
    if (is_array($d)) return !in_array($permission, $d, true);
    return !$d || ($d !== true && $d !== $permission);
}
function base_url($path = '') { return '/' . $path; }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'calls' => $ci->db->calls);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {}
class RosDenied extends RuntimeException {}
class RosResult
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result_array() { return $this->rows; }
    function row_array() { return $this->rows[0] ?? array(); }
}
class RosDb
{
    public $calls = array(); public $writes = array(); public $where = array(); private $table = '';
    function __call($name, $args)
    {
        if ($name === 'from') $this->table = explode(' ', $args[0])[0];
        if ($name === 'where_in') $this->where[] = array('where_in', $args);
        return $this;
    }
    private function rows($table)
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return array();
        if (isset($scenario['tables'][$table])) return $scenario['tables'][$table];
        $defaults = array(
            'tr_ros' => array(array('id' => 'ROS-1', 'sts' => '0', 'link_doc' => 'uploads/ros/old.pdf', 'cost_bm' => '1000', 'cost_ppn' => '100', 'cost_pph' => '10', 'no_po' => 'PO-1,PO-2', 'no_pengajuan_pib' => 'PIB1', 'no_biling' => 'B1')),
            'tr_ros_custom_pib' => array(array('id' => 5, 'no_ros' => 'ROS-1', 'nm_item_pembiayaan' => 'Biaya', 'nilai_cost' => '500', 'ttl_custom_pib' => '500')),
            'new_supplier' => array(array('kode_supplier' => 'S1', 'nama' => 'Sup One')),
            'dt_trans_po' => array(array('id' => 1, 'no_po' => 'P1', 'idmaterial' => 'M1', 'namamaterial' => 'Mat', 'hargasatuan' => '100', 'qty' => '10')),
            'tr_purchase_order' => array(array('matauang' => 'USD', 'no_surat' => 'PO<1>', 'no_po' => 'P1')),
            'tr_ros_detail' => array(array('nilai_pengurang' => '2', 'qty_packing_list' => '4')),
            'users' => array(array('nm_lengkap' => 'Budi')),
        );
        return $defaults[$table] ?? array();
    }
    function get_where($table, $where = array()) { $this->calls[] = 'get_where:' . $table; $this->where[] = array($table, $where); return new RosResult($this->rows($table)); }
    function get($table = null) { $this->calls[] = 'get:' . $this->table; return new RosResult($this->rows($this->table)); }
    private function write($kind, $table, $data, $where = null)
    {
        $this->calls[] = $kind . ':' . $table; $this->writes[] = array($kind, $table, $data, $where);
        $f = $GLOBALS['scenario'][$kind . '_fail'] ?? null;
        return $f === null ? true : $f !== $table;
    }
    function insert($table, $data) { return $this->write('insert', $table, $data); }
    function insert_batch($table, $rows) { $r = $this->write('insert_batch', $table, $rows); return $r ? count($rows) : false; }
    function update($table, $set, $where = null) { return $this->write('update', $table, $set, $where); }
    function delete($table, $where = null) { return $this->write('delete', $table, null, $where); }
    function error($x = null) { return array('code' => 1, 'message' => 'PRIVATE SQL DETAIL'); }
    function trans_begin() { $this->calls[] = 'begin'; return empty($GLOBALS['scenario']['begin_fail']); }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { $this->calls[] = 'commit'; return empty($GLOBALS['scenario']['commit_fail']); }
    function trans_rollback() { $this->calls[] = 'rollback'; return true; }
}
class RosAuth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new RosDenied('Denied'); } function user_id() { return 7; } }
class RosOutput { public $status = 200; function set_status_header($code) { $this->status = $code; return $this; } }
class RosInput { function post($key = null) { $p = $GLOBALS['scenario']['post'] ?? array(); return $key === null ? $p : ($p[$key] ?? null); } }
class RosLoad { function library($name, $config = null) {} function helper($name) {} function model($name) {} }
class RosUpload { function initialize($c) {} function do_upload($f) { return !empty($GLOBALS['scenario']['upload']); } function data() { return array('file_name' => 'enc.pdf'); } }
class RosListModel { function generate_no_ros() { return 'ROS-12-26000002'; } }
class RosAllModel { public $called = 0; function GetAutoGenerate($f) { $this->called++; return 'EXP-1'; } }
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('ROS_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Ros.php';

function runRos($method, $options = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array();
    $ci = (new ReflectionClass('Ros'))->newInstanceWithoutConstructor();
    $ci->db = new RosDb; $ci->auth = new RosAuth; $ci->load = new RosLoad; $ci->output = new RosOutput; $ci->input = new RosInput; $ci->upload = new RosUpload;
    $ci->ros_model = new RosListModel; $ci->All_model = new RosAllModel; $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $level = ob_get_level(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    check(ob_get_level() === $level, $method . ': output buffer level must be balanced');
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events) . ($error ? ' / ' . $error->getMessage() : ''));
    $event = $events[0]; check($event['context']['module'] === 'ros' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event), 'PRIVATE') === false && empty($event['context']['sql']), $method . ': audit is clean');
    check(strpos($out, 'PRIVATE') === false, $method . ': response must not leak database errors');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }
function jr($out) { return json_decode($out, true); }
function kinds($ci) { return array_map(function ($w) { return $w[0] . ':' . $w[1]; }, $ci->db->writes); }

$common = array('supplier_name' => 'S1', 'kurs_pib' => '15,000', 'cost_bm' => '1,000', 'cost_ppn' => '100', 'cost_pph' => '10', 'freight_cost_persen' => '0', 'awb_bl_date' => '2026-12-01',
    'awb_bl_number' => 'A1', 'eta_warehouse' => '2026-12-10', 'ata_pod' => '2026-12-11', 'no_pengajuan_pib' => 'PIB1', 'no_billing' => 'B1', 'keterangan' => 'k', 'qty_packing_list_1' => '3');
$new = array('no_ros' => 'new', 'no_po' => array('PO-1')) + $common;
$edit = array('no_ros' => 'ROS-1', 'no_po' => 'PO-1,PO-2') + $common;

// 1. get_po_by_supplier (baca, View): HTML opsi PO.
list($event, $out, $error, $ci) = runRos('get_po_by_supplier', array('post' => array('supplier' => 'S1')));
check($event['status'] === 1 && data($event)['row_count'] === 1 && $restricted === array('ROS.View') && strpos($out, '<tr>') !== false && strpos($out, '<script>') === false && strpos($out, 'PO&lt;1&gt;') !== false && strpos($out, 'name="no_po[]"') !== false, 'get_po_by_supplier ok and escaped: ' . $out);
list($event, $out, $error, $ci) = runRos('get_po_by_supplier', array('post' => array('supplier' => 'S1'), 'deny' => true)); check($event['status'] === 0 && $error instanceof RosDenied && $out === '' && $ci->db->calls === array(), 'get_po_by_supplier denied');
foreach (array(array(), array('supplier' => ''), array('supplier' => array('x')), array('supplier' => str_repeat('a', 65))) as $bad) { list($event, $out, $error, $ci) = runRos('get_po_by_supplier', array('post' => $bad)); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $out === '' && $ci->output->status === 400 && $ci->db->calls === array(), 'get_po_by_supplier invalid ' . json_encode($bad)); }
list($event, , $error) = runRos('get_po_by_supplier', array('post' => array('supplier' => 'S1'), 'query_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, 'get_po_by_supplier query failure');
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runRos('get_po_by_supplier', array('post' => array('supplier' => 'S1'), $fault => true)); check($event['status'] === 1 && $out !== '' && $error === null, 'get_po_by_supplier survives ' . $fault); }
list($event, $out) = runRos('get_po_by_supplier', array('post' => array('supplier' => 'S1'), 'tables' => array('tr_ros_detail' => array(array('qty_packing_list' => '10'))))); check($event['status'] === 1 && data($event)['row_count'] === 0 && $out === '', 'a fully used PO is not listed');

// 2. Pola umum endpoint tulis: [method, izin, post valid, [post tidak valid], skenario tabel hilang, hasil JSON].
function writeSuite($method, $perm, $post, $bads, $writesExpected, $okJson, $notFoundTables = array(), $lockedRow = null, $readsDb = true)
{
    global $restricted;
    list($event, $out, $error, $ci) = runRos($method, array('post' => $post));
    check($event['status'] === 1 && data($event)['outcome'] === 'committed' && $error === null, $method . ' ok: ' . $out . ' / ' . ($error ? $error->getMessage() : ''));
    check($out === $okJson || jr($out) === jr($okJson), $method . ' keeps its response contract: ' . $out);
    check(kinds($ci) === $writesExpected, $method . ' writes: ' . implode(',', kinds($ci)));
    $calls = $ci->db->calls; $b = array_search('begin', $calls, true); $c = array_search('commit', $calls, true);
    check($b !== false && $c !== false && $b < $c && (count($calls) - 1) === $c, $method . ' commits last and after begin: ' . implode(',', $calls));
    list($event, $out, $error, $ci) = runRos($method, array('post' => $post, 'deny' => true));
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof RosDenied && $out === '' && count($ci->db->writes) === 0 && $restricted === array($perm), $method . ' denied needs ' . $perm . ' (got ' . implode(',', $restricted) . ')');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runRos($method, array('post' => $post, $fault => true)); check($event['status'] === 1 && $error === null, $method . ' survives ' . $fault); }
    foreach ($bads as $bad) {
        list($event, $out, $error, $ci) = runRos($method, array('post' => $bad));
        check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $error === null && !in_array('begin', $ci->db->calls, true) && count($ci->db->writes) === 0, $method . ' invalid ' . json_encode($bad) . ' -> ' . $out);
    }
    foreach ($notFoundTables as $t) {
        list($event, $out, $error, $ci) = runRos($method, array('post' => $post, 'tables' => array($t => array())));
        check($event['status'] === 0 && in_array(data($event)['reason'], array('not_found', 'invalid_input'), true) && count($ci->db->writes) === 0 && !in_array('begin', $ci->db->calls, true), $method . ' without ' . $t . ' writes nothing: ' . data($event)['reason']);
    }
    if ($lockedRow !== null) {
        list($event, $out, $error, $ci) = runRos($method, array('post' => $post, 'tables' => array('tr_ros' => array($lockedRow))));
        check($event['status'] === 0 && data($event)['reason'] === 'locked' && count($ci->db->writes) === 0 && !in_array('begin', $ci->db->calls, true), $method . ' refuses a ROS that is no longer a draft');
    }
    foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
        list($event, $out, $error, $ci) = runRos($method, array('post' => $post, $fault => true));
        check($event['status'] === 0 && data($event)['reason'] === $reason && $error === null, $method . ' failure ' . $fault . ' -> ' . $out);
        if ($fault === 'begin_fail') check(count($ci->db->writes) === 0, $method . ' no write when begin fails'); else check(in_array('rollback', $ci->db->calls, true) && !in_array('commit', array_slice($ci->db->calls, -1), true) || $fault === 'commit_fail', $method . ' rolls back on ' . $fault);
    }
    if ($readsDb) { list($event, , $error) = runRos($method, array('post' => $post, 'query_error' => true)); check($event['status'] === 0 && $error !== null, $method . ' query failure is audited and rethrown'); }
}

// add_custom_pembiayaan: Add atau Manage; 'new' = ID user.
writeSuite('add_custom_pembiayaan', 'ROS.Add', array('no_ros' => 'new', 'biaya_name' => 'Ongkos', 'cost_biaya' => '2500'),
    array(array(), array('no_ros' => 'new', 'biaya_name' => '', 'cost_biaya' => '1'), array('no_ros' => 'new', 'biaya_name' => 'x', 'cost_biaya' => 'abc'), array('no_ros' => '', 'biaya_name' => 'x', 'cost_biaya' => '1'), array('no_ros' => 'new', 'biaya_name' => str_repeat('a', 256), 'cost_biaya' => '1')),
    array('insert:tr_ros_custom_pib'), '{"status":1}', array(), null, false);
list(, , , $ci) = runRos('add_custom_pembiayaan', array('post' => array('no_ros' => 'new', 'biaya_name' => 'Ongkos', 'cost_biaya' => '2500'))); check($ci->db->writes[0][2]['no_ros'] === 7 && $ci->db->writes[0][2]['nilai_cost'] === '2500' && $ci->db->writes[0][2]['created_by'] === 7, 'a draft cost is keyed by the user id');
list($event, , $error, $ci) = runRos('add_custom_pembiayaan', array('post' => array('no_ros' => 'new', 'biaya_name' => 'O', 'cost_biaya' => '1'), 'deny' => array('ROS.Add'))); check($event['status'] === 1 && $restricted === array('ROS.Manage'), 'add_custom_pembiayaan is allowed with Manage alone');
list($event, , $error, $ci) = runRos('add_custom_pembiayaan', array('post' => array('no_ros' => 'ROS-1', 'biaya_name' => 'O', 'cost_biaya' => '1')));
check($event['status'] === 1 && $ci->db->writes[0][2]['no_ros'] === 'ROS-1' && $ci->db->calls[0] === 'get_where:tr_ros', 'a cost for an existing ROS checks that the ROS exists');
list($event, , , $ci) = runRos('add_custom_pembiayaan', array('post' => array('no_ros' => 'ROS-1', 'biaya_name' => 'O', 'cost_biaya' => '1'), 'tables' => array('tr_ros' => array())));
check($event['status'] === 0 && data($event)['reason'] === 'not_found' && count($ci->db->writes) === 0, 'a cost for an unknown ROS is refused');
list($event, , , $ci) = runRos('add_custom_pembiayaan', array('post' => array('no_ros' => 'ROS-1', 'biaya_name' => 'O', 'cost_biaya' => '1'), 'tables' => array('tr_ros' => array(array('id' => 'ROS-1', 'sts' => '1')))));
check($event['status'] === 0 && data($event)['reason'] === 'locked' && count($ci->db->writes) === 0, 'a cost cannot be added to a ROS already sent for payment');

// del_custom_pib: balasan mentah "1"/"0" dipertahankan; baris milik ROS terkunci tidak bisa dihapus.
list($event, $out, , $ci) = runRos('del_custom_pib', array('post' => array('id' => '5'), 'tables' => array('tr_ros_custom_pib' => array(array('id' => 5, 'no_ros' => 7)), 'tr_ros' => array())));
check($event['status'] === 1 && $out === '1' && kinds($ci) === array('delete:tr_ros_custom_pib') && $ci->db->writes[0][3] === array('id' => '5') && $restricted === array('ROS.Add'), 'del_custom_pib removes a draft cost and answers 1: ' . $out);
list($event, $out, , $ci) = runRos('del_custom_pib', array('post' => array('id' => '5'), 'tables' => array('tr_ros_custom_pib' => array(array('id' => 5, 'no_ros' => 'ROS-1')), 'tr_ros' => array(array('id' => 'ROS-1', 'sts' => '1')))));
check($event['status'] === 0 && data($event)['reason'] === 'locked' && $out === '0' && count($ci->db->writes) === 0, 'del_custom_pib refuses a cost of a locked ROS and answers 0');
list($event, $out, , $ci) = runRos('del_custom_pib', array('post' => array('id' => '5'), 'tables' => array('tr_ros_custom_pib' => array())));
check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $out === '0' && count($ci->db->writes) === 0, 'del_custom_pib unknown id');
list($event, $out, $error, $ci) = runRos('del_custom_pib', array('post' => array('id' => '5'), 'tables' => array('tr_ros_custom_pib' => array(array('id' => 5, 'no_ros' => 7)), 'tr_ros' => array()), 'deny' => true)); check($event['status'] === 0 && $error instanceof RosDenied && $out === '' && count($ci->db->writes) === 0, 'del_custom_pib denied');
foreach (array(array(), array('id' => ''), array('id' => array('x'))) as $bad) { list($event, $out, , $ci) = runRos('del_custom_pib', array('post' => $bad)); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $out === '0' && count($ci->db->writes) === 0, 'del_custom_pib invalid'); }
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out) = runRos('del_custom_pib', array('post' => array('id' => '5'), 'tables' => array('tr_ros_custom_pib' => array(array('id' => 5, 'no_ros' => 7)), 'tr_ros' => array()), $fault => true)); check($event['status'] === 1 && $out === '1', 'del_custom_pib survives ' . $fault); }
foreach (array('begin_fail', 'status_fail', 'commit_fail') as $fault) { list($event, $out, , $ci) = runRos('del_custom_pib', array('post' => array('id' => '5'), 'tables' => array('tr_ros_custom_pib' => array(array('id' => 5, 'no_ros' => 7)), 'tr_ros' => array()), $fault => true)); check($event['status'] === 0 && $out === '0' && ($fault === 'begin_fail' || in_array('rollback', $ci->db->calls, true)), 'del_custom_pib failure ' . $fault); }

// del_ros: izin Delete, hanya draft.
writeSuite('del_ros', 'ROS.Delete', array('no_ros' => 'ROS-1'), array(array(), array('no_ros' => ''), array('no_ros' => array('x'))),
    array('delete:tr_ros', 'delete:tr_ros_detail', 'delete:tr_ros_custom_pib'), '{"status":1}', array('tr_ros'), array('id' => 'ROS-1', 'sts' => '1'));
list(, , , $ci) = runRos('del_ros', array('post' => array('no_ros' => 'ROS-1'))); check($ci->db->writes[0][3] === array('id' => 'ROS-1') && $ci->db->writes[1][3] === array('no_ros' => 'ROS-1') && $ci->db->writes[2][3] === array('no_ros' => 'ROS-1'), 'del_ros scopes all three deletes to that ROS');
list($event, , , $ci) = runRos('del_ros', array('post' => array('no_ros' => 'ROS-1'), 'delete_fail' => 'tr_ros_detail')); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('delete:tr_ros_custom_pib', $ci->db->calls, true), 'del_ros stops and rolls back when a delete fails');

// req_payment_ros: izin Manage, hanya draft, tanpa print_r/exit.
writeSuite('req_payment_ros', 'ROS.Manage', array('no_ros' => 'ROS-1'), array(array(), array('no_ros' => ''), array('no_ros' => array('x'))),
    array('insert:tr_expense', 'insert_batch:tr_expense_detail', 'update:tr_ros'), '{"status":1}', array('tr_ros', 'users'), array('id' => 'ROS-1', 'sts' => '1', 'cost_bm' => '1', 'cost_ppn' => '1', 'cost_pph' => '1'));
list(, , , $ci) = runRos('req_payment_ros', array('post' => array('no_ros' => 'ROS-1')));
check($ci->db->writes[0][2]['jumlah'] == 1610 && $ci->db->writes[0][2]['no_doc'] === 'ROS-1' && $ci->db->writes[0][2]['nama'] === 'Budi' && count($ci->db->writes[1][2]) === 4 && $ci->db->writes[2][2] === array('sts' => 1) && $ci->db->writes[2][3] === array('id' => 'ROS-1') && $ci->All_model->called === 1, 'req_payment_ros builds the expense (1000+100+10+500), 4 detail rows, marks the ROS as requested');
foreach (array('tr_expense', 'tr_expense_detail', 'tr_ros') as $t) {
    foreach (array('insert_fail', 'insert_batch_fail', 'update_fail') as $k) {
        $kind = array('insert_fail' => 'tr_expense', 'insert_batch_fail' => 'tr_expense_detail', 'update_fail' => 'tr_ros');
        if ($kind[$k] !== $t) continue;
        list($event, $out, $error, $ci) = runRos('req_payment_ros', array('post' => array('no_ros' => 'ROS-1'), $k => $t));
        check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && $error === null && jr($out) === array('status' => 0) && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true), 'req_payment_ros ' . $k . ' rolls back and answers a clean JSON (no print_r, no exit): ' . $out);
    }
}

// save_ros: baru = Add, ubah = Manage; kontrak {status,msg}.
$okMsg = '{"status":1,"msg":""}';
writeSuite('save_ros', 'ROS.Add', $new,
    array(array(), array('no_ros' => 'new') , array('no_po' => array()) + $new, array('no_po' => 'PO-1') + $new, array('supplier_name' => '') + $new, array('kurs_pib' => 'abc') + $new, array('cost_bm' => 'x') + $new, array('qty_packing_list_1' => 'abc') + $new),
    array('insert:tr_ros', 'insert:tr_ros_detail', 'update:tr_ros_custom_pib'), $okMsg, array('new_supplier'));
list($event, $out, , $ci) = runRos('save_ros', array('post' => $new));
$h = $ci->db->writes[0][2]; $d = $ci->db->writes[1][2];
check($h['id'] === 'ROS-12-26000002' && $h['no_po'] === 'PO-1' && $h['nm_supplier'] === 'Sup One' && $h['kurs_pib'] === '15000' && $h['cost_bm'] === '1000' && $h['link_doc'] === '' && $h['created_by'] === 7
    && $d['no_ros'] === 'ROS-12-26000002' && $d['qty_packing_list'] === '3' && $d['id_po_detail'] === 1 && $d['currency'] === 'USD'
    && $ci->db->writes[2][2] === array('no_ros' => 'ROS-12-26000002') && $ci->db->writes[2][3] === array('no_ros' => 7) && data($event)['id'] === 'ROS-12-26000002', 'save_ros new: header, detail and the move of the draft costs to the new ROS number');
list(, , , $ci) = runRos('save_ros', array('post' => $new, 'upload' => true)); check($ci->db->writes[0][2]['link_doc'] === 'uploads/ros/enc.pdf', 'save_ros stores the uploaded file path');
list($event, $out, , $ci) = runRos('save_ros', array('post' => array('qty_packing_list_1' => '9') + $new));
check($event['status'] === 0 && data($event)['reason'] === 'qty_exceeds' && jr($out) === array('status' => 0, 'msg' => 'Sorry, your qty packing list is greater than the remaining PO Qty !') && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true), 'save_ros refuses a quantity above the remaining PO quantity and keeps the old message: ' . $out);
list($event, $out, , $ci) = runRos('save_ros', array('post' => $new, 'insert_fail' => 'tr_ros'));
check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && jr($out) === array('status' => 0, 'msg' => 'Sorry, ROS not been saved !') && !in_array('insert:tr_ros_detail', $ci->db->calls, true), 'save_ros stops when the header insert fails');
list($event, $out, , $ci) = runRos('save_ros', array('post' => $new, 'insert_fail' => 'tr_ros_detail')); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true), 'save_ros rolls back when a detail insert fails');
list($event, $out, , $ci) = runRos('save_ros', array('post' => array('qty_packing_list_1' => '') + $new)); check($event['status'] === 1 && kinds($ci) === array('insert:tr_ros', 'update:tr_ros_custom_pib'), 'save_ros skips an empty quantity');
// ubah
list($event, $out, $error, $ci) = runRos('save_ros', array('post' => $edit));
check($event['status'] === 1 && $restricted === array('ROS.Manage') && kinds($ci) === array('update:tr_ros', 'delete:tr_ros_detail', 'insert:tr_ros_detail') && $ci->db->writes[0][3] === array('id' => 'ROS-1') && $ci->db->writes[1][3] === array('no_ros' => 'ROS-1')
    && $ci->db->writes[0][2]['link_doc'] === 'uploads/ros/old.pdf' && $ci->db->writes[0][2]['no_po'] === 'PO-1,PO-2' && $ci->db->writes[2][2]['qty_packing_list'] === '3', 'save_ros edit keeps the old file, scopes to that ROS, and rewrites the details: ' . implode(',', kinds($ci)));
list(, , , $ci) = runRos('save_ros', array('post' => $edit, 'upload' => true)); check($ci->db->writes[0][2]['link_doc'] === 'uploads/ros/enc.pdf', 'save_ros edit replaces the file when a new one is uploaded');
list($event, , $error, $ci) = runRos('save_ros', array('post' => $edit, 'deny' => true)); check($event['status'] === 0 && $error instanceof RosDenied && $restricted === array('ROS.Manage') && count($ci->db->writes) === 0, 'save_ros edit needs Manage');
list($event, , , $ci) = runRos('save_ros', array('post' => $edit, 'tables' => array('tr_ros' => array()))); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && count($ci->db->writes) === 0, 'save_ros edit of an unknown ROS writes nothing');
list($event, , , $ci) = runRos('save_ros', array('post' => $edit, 'tables' => array('tr_ros' => array(array('id' => 'ROS-1', 'sts' => '1', 'link_doc' => 'x'))))); check($event['status'] === 0 && data($event)['reason'] === 'locked' && count($ci->db->writes) === 0, 'save_ros edit refuses a ROS already sent for payment');
list($event, , , $ci) = runRos('save_ros', array('post' => array('no_po' => '') + $edit)); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'save_ros edit needs the PO list');
list($event, , , $ci) = runRos('save_ros', array('post' => $edit, 'delete_fail' => 'tr_ros_detail')); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && !in_array('insert:tr_ros_detail', $ci->db->calls, true) && in_array('rollback', $ci->db->calls, true), 'save_ros edit rolls back when clearing the old details fails');
list($event, , , $ci) = runRos('save_ros', array('post' => array('qty_packing_list_1' => '0') + $edit)); check($event['status'] === 1 && kinds($ci) === array('update:tr_ros', 'delete:tr_ros_detail'), 'save_ros edit skips zero quantities (as before)');

echo 'PASS ros batch 7: ' . $cases . " controller/recorder scenarios\n";
