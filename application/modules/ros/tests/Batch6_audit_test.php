<?php
// Audit Trail Fase 7 batch 6 (ros, 8 endpoint baca): index, add, edit, view, data_side_ros, get_no_po_detail, hitung_custom_pib,
// refresh_list_pib. Controller, recorder, dan Ros_model asli (bagian DataTables); DB, auth, template dan model daftar adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $d = $GLOBALS['scenario']['deny'] ?? null; return !$d || ($d !== true && $d !== $permission); }
function base_url($path = '') { return '/' . $path; }
function get_list_user() { return array(); }
function show_error($message, $status = 500) { throw new RosExit('show_error:' . $status); }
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
class RosDenied extends RuntimeException {}
class RosExit extends RuntimeException {}
class RosResult
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result_array() { return $this->rows; }
    function row_array() { return $this->rows[0] ?? array(); }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function row() { return $this->rows ? (object)$this->rows[0] : null; }
    function num_rows() { return count($this->rows); }
}
class RosDb
{
    public $calls = array(); public $where = array(); public $sqls = array();
    function __call($name, $args) { if ($name === 'where_in') $this->where[] = array('where_in', $args); return $this; }
    private function rows()
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return array();
        return array(array('id' => 'ROS-12-26000001', 'kurs_pib' => '15000', 'no_po' => 'PO<1>', 'nm_supplier' => 'Sup<b>', 'no_pengajuan_pib' => 'PIB"1', 'sts' => '0',
            'cost_bm' => '1000', 'cost_ppn' => '100', 'cost_pph' => '10', 'matauang' => 'USD<', 'qty' => '10', 'nilai_pengurang' => '4', 'namamaterial' => 'Mat<script>x</script>',
            'unit_satuan' => 'pcs<i>', 'hargasatuan' => '100', 'nm_item_pembiayaan' => 'Biaya<u>', 'nilai_cost' => '5000', 'no_ros' => 'ROS-12-26000001', 'ttl_other_cost' => '0'));
    }
    function get_where($table, $where = array(), $limit = null, $offset = null) { $this->calls[] = 'get_where:' . $table; $this->where[] = array($table, $where); return new RosResult($this->rows()); }
    function get($table = null) { $this->calls[] = 'get'; return new RosResult($this->rows()); }
    function query($sql, $binds = false)
    {
        $this->sqls[] = $sql; $this->calls[] = 'query';
        if (!empty($GLOBALS['scenario']['query_error'])) throw new RuntimeException('PRIVATE SQL');
        return new RosResult($this->rows());
    }
    function escape_like_str($s) { return str_replace(array('%', '_', "'"), array('\\%', '\\_', "\\'"), (string)$s); }
}
class RosAuth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new RosDenied('Denied'); } function user_id() { return 7; } }
class RosOutput { public $status = 200; function set_status_header($code) { $this->status = $code; return $this; } }
class RosInput { function post($key = null) { $p = $GLOBALS['scenario']['post'] ?? array(); return $key === null ? $p : ($p[$key] ?? null); } }
class RosSession { function userdata($key) { return array('username' => 'tester'); } }
class RosLoad { function library($name, $config = null) {} function helper($name) {} function model($name) {} }
class RosTemplate { function title($t) {} function set($k, $v = null) { return $this; } function render($view) { echo 'VIEW:' . $view; } }
class RosListModel
{
    private function guard() { if (!empty($GLOBALS['scenario']['query_error'])) throw new RuntimeException('PRIVATE SQL'); }
    function list_po_no_ros() { $this->guard(); return array(); }
    function list_custom_pib($no) { $this->guard(); return array(); }
    function data_side_ros() { $this->guard(); echo json_encode(array('draw' => 1, 'data' => array(1, 2, 3))); return 3; }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('ROS_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Ros.php';
require getenv('ROS_MODEL') ?: dirname(__DIR__) . '/models/Ros_model.php';

function runRos($method, $options = array(), $args = array(), $request = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array(); $_REQUEST = $request;
    $ci = (new ReflectionClass('Ros'))->newInstanceWithoutConstructor();
    $ci->db = new RosDb; $ci->auth = new RosAuth; $ci->session = new RosSession; $ci->load = new RosLoad; $ci->output = new RosOutput; $ci->input = new RosInput;
    $ci->template = new RosTemplate; $ci->ros_model = new RosListModel; $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $level = ob_get_level(); $error = null;
    try { call_user_func_array(array($ci, $method), $args); } catch (Throwable $e) { $error = $e; }
    check(ob_get_level() === $level, $method . ': output buffer level must be balanced');
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events) . ($error ? ' / ' . $error->getMessage() : ''));
    $event = $events[0]; check($event['context']['module'] === 'ros' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event), 'PRIVATE') === false && empty($event['context']['sql']), $method . ': audit is clean');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

// 1. Halaman: [method, argumen, izin, view].
$pages = array(
    array('index', array(), 'ROS.View', 'index', null), array('add', array(), 'ROS.Add', 'add', null),
    array('edit', array('ROS-12-26000001'), 'ROS.Manage', 'add', 'ROS-12-26000001'), array('view', array('ROS-12-26000001'), 'ROS.Manage', 'view', 'ROS-12-26000001'),
);
foreach ($pages as $p) {
    list($method, $args, $perm, $view, $id) = $p;
    list($event, $out, $error) = runRos($method, array(), $args);
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && $out === 'VIEW:' . $view && $error === null && (data($event)['id'] ?? null) === $id, $method . ' rendered: ' . $out . ' / ' . ($error ? $error->getMessage() : ''));
    list($event, $out, $error, $ci) = runRos($method, array('deny' => true), $args);
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof RosDenied && $out === '' && $ci->db->calls === array() && $restricted === array($perm), $method . ' needs ' . $perm . ' and touches nothing when denied (got ' . implode(',', $restricted) . ')');
    list($event, $out, $error) = runRos($method, array('query_error' => true), $args);
    if ($method !== 'index') check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $out === '', $method . ' query failure audited and rethrown');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runRos($method, array($fault => true), $args); check($event['status'] === 1 && $out === 'VIEW:' . $view && $error === null, $method . ' survives ' . $fault); }
}
foreach (array('edit', 'view') as $method) {
    list($event, $out, $error) = runRos($method, array('missing' => true), array('ROS-NOPE'));
    check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $error instanceof RosExit && $error->getMessage() === 'show_error:404' && $out === '', $method . ' unknown ROS is a 404 after the event');
    list(, , , $ci) = runRos($method, array(), array("X' OR '1'='1"));
    check($ci->db->where[0][1] === array('id' => "X' OR '1'='1"), $method . ' passes the id to the query builder as a value');
}

// 2. data_side_ros (POST DataTables), izin View.
$dt = array('draw' => '1', 'start' => '0', 'length' => '10', 'order' => array(array('column' => '1', 'dir' => 'desc')), 'search' => array('value' => 'abc'), 'product' => '', 'costcenter' => '');
list($event, $out, $error, $ci) = runRos('data_side_ros', array(), array(), $dt);
check($event['status'] === 1 && data($event)['row_count'] === 3 && json_decode($out, true)['draw'] === 1 && $restricted === array('ROS.View') && $ci->output->status === 200, 'data_side_ros ok: ' . $out);
list($event, $out, $error, $ci) = runRos('data_side_ros', array('deny' => true), array(), $dt); check($event['status'] === 0 && $error instanceof RosDenied && $out === '', 'data_side_ros denied');
list($event, $out, $error) = runRos('data_side_ros', array('query_error' => true), array(), $dt); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, 'data_side_ros query failure');
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runRos('data_side_ros', array($fault => true), array(), $dt); check($event['status'] === 1 && $out !== '' && $error === null, 'data_side_ros survives ' . $fault); }
$bad = array(
    array('order' => array(array('column' => '1', 'dir' => 'desc; DROP TABLE x')) + $dt['order']), array('order' => array(array('column' => '1', 'dir' => 'sideways'))), array('order' => array(array('column' => 'x', 'dir' => 'asc'))),
    array('order' => 'x'), array('start' => '0; DELETE'), array('start' => '-1'), array('length' => '10 UNION SELECT 1'), array('length' => '0'), array('length' => '-1'), array('draw' => 'x'), array('search' => 'x'),
    array('search' => array('value' => str_repeat('a', 201))),
);
foreach ($bad as $i => $override) {
    list($event, $out, $error, $ci) = runRos('data_side_ros', array(), array(), $override + $dt);
    check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $out === '' && $error === null && $ci->output->status === 400 && $ci->db->calls === array(), 'data_side_ros invalid request #' . $i . ' ' . json_encode($override));
}

// 3. get_no_po_detail: izin View, kurs numerik, HTML di-escape.
$po = array('no_po' => 'PO-1,PO-2', 'kurs_pib' => '15000');
list($event, $out, $error, $ci) = runRos('get_no_po_detail', array('post' => $po));
$j = json_decode($out, true);
check($event['status'] === 1 && data($event)['row_count'] === 1 && $restricted === array('ROS.View') && array_keys($j) === array('list_detail_pr', 'ttl_price_detail') && $j['ttl_price_detail'] === 0, 'get_no_po_detail ok: ' . $out);
check(strpos($j['list_detail_pr'], '<script>') === false && strpos($j['list_detail_pr'], 'Mat&lt;script&gt;x&lt;/script&gt;') !== false && strpos($j['list_detail_pr'], 'Pcs&lt;i&gt;') !== false && strpos($j['list_detail_pr'], 'USD&lt;') !== false
    && strpos($j['list_detail_pr'], '1,500,000') !== false && strpos($j['list_detail_pr'], 'name="qty_packing_list_') !== false, 'get_no_po_detail escapes names and keeps the markup and the price conversion: ' . $j['list_detail_pr']);
check($ci->db->where[0] === array('where_in', array('a.no_surat', array('PO-1', 'PO-2'))) && $ci->db->where[1][1][0] === 'b.no_surat', 'get_no_po_detail filters on the posted PO numbers as bound values');
list($event, $out) = runRos('get_no_po_detail', array('post' => $po, 'missing' => true)); $j = json_decode($out, true); check($event['status'] === 1 && data($event)['row_count'] === 0 && $j['list_detail_pr'] === '', 'get_no_po_detail without detail rows is an empty result, not an error');
list($event, $out, $error, $ci) = runRos('get_no_po_detail', array('post' => $po, 'deny' => true)); check($event['status'] === 0 && $error instanceof RosDenied && $out === '' && $ci->db->calls === array(), 'get_no_po_detail denied');
list($event, , $error) = runRos('get_no_po_detail', array('post' => $po, 'query_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, 'get_no_po_detail query failure');
foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runRos('get_no_po_detail', array('post' => $po, $fault => true)); check($event['status'] === 1 && $out !== '' && $error === null, 'get_no_po_detail survives ' . $fault); }
foreach (array(array(), array('no_po' => '', 'kurs_pib' => '1'), array('no_po' => array('x'), 'kurs_pib' => '1'), array('no_po' => 'PO-1'), array('no_po' => 'PO-1', 'kurs_pib' => 'abc'), array('no_po' => 'PO-1', 'kurs_pib' => ''), array('no_po' => str_repeat('a,', 1100), 'kurs_pib' => '1')) as $badPost) {
    list($event, $out, $error, $ci) = runRos('get_no_po_detail', array('post' => $badPost));
    check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $out === '' && $error === null && $ci->output->status === 400 && $ci->db->calls === array(), 'get_no_po_detail invalid ' . json_encode($badPost));
}

// 4. hitung_custom_pib, refresh_list_pib: 'new' = ID user; input divalidasi; keluaran di-escape.
foreach (array('hitung_custom_pib', 'refresh_list_pib') as $method) {
    list($event, $out, $error, $ci) = runRos($method, array('post' => array('no_ros' => 'new')));
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && data($event)['row_count'] === 1 && $restricted === array('ROS.View') && $ci->db->where[0] === array('tr_ros_custom_pib', array('no_ros' => 7)), $method . ' "new" uses the user id: ' . $out);
    list(, , , $ci) = runRos($method, array('post' => array('no_ros' => 'ROS-12-26000001'))); check($ci->db->where[0][1] === array('no_ros' => 'ROS-12-26000001'), $method . ' uses the posted ROS number');
    list($event, $out, $error, $ci) = runRos($method, array('post' => array('no_ros' => 'new'), 'deny' => true)); check($event['status'] === 0 && $error instanceof RosDenied && $out === '' && $ci->db->calls === array(), $method . ' denied');
    list($event, , $error) = runRos($method, array('post' => array('no_ros' => 'new'), 'query_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, $method . ' query failure');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runRos($method, array('post' => array('no_ros' => 'new'), $fault => true)); check($event['status'] === 1 && $out !== '' && $error === null, $method . ' survives ' . $fault); }
    foreach (array(array(), array('no_ros' => ''), array('no_ros' => array('x')), array('no_ros' => str_repeat('a', 65))) as $badPost) {
        list($event, $out, $error, $ci) = runRos($method, array('post' => $badPost));
        check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $out === '' && $error === null && $ci->output->status === 400 && $ci->db->calls === array(), $method . ' invalid ' . json_encode($badPost));
    }
}
list(, $out) = runRos('hitung_custom_pib', array('post' => array('no_ros' => 'new'))); check(json_decode($out, true) === array('ttl_custom_pib' => 5000), 'hitung_custom_pib total and JSON contract: ' . $out);
list(, $out) = runRos('refresh_list_pib', array('post' => array('no_ros' => 'new'))); $h = json_decode($out, true)['hasil'];
check(array_keys(json_decode($out, true)) === array('hasil') && strpos($h, '<u>') === false && strpos($h, 'Biaya&lt;u&gt;') !== false && strpos($h, 'data-id="ROS-12-26000001"') !== false && strpos($h, 'value="5000"') !== false && strpos($h, '<td class="text-center">4</td>') !== false, 'refresh_list_pib escapes the item name and keeps the markup: ' . $h);

// 5. Ros_model asli: ORDER BY/LIMIT tidak lagi menerima teks mentah; sel tabel di-escape; jumlah baris dikembalikan.
$model = new Ros_model; $model->db = new RosDb;
$cases++;
$r = $model->get_query_ros('', '', "x'", '1', 'desc; DROP TABLE x', '5; DELETE', '10 UNION SELECT 1');
$sql = preg_replace('/\s+/', ' ', end($model->db->sqls));
check(strpos($sql, 'ORDER BY a.created_date DESC, a.id DESC') !== false && preg_match('/LIMIT 5 ?, ?10\s*$/', $sql) && strpos($sql, 'DROP') === false && strpos($sql, 'UNION') === false && strpos($sql, "x\\'") !== false, 'get_query_ros whitelists order column/direction and casts LIMIT: ' . $sql);
$model->get_query_ros('', '', '', '0', 'asc', '0', '10'); check(strpos(preg_replace('/\s+/', ' ', end($model->db->sqls)), 'ORDER BY a.created_date DESC, a.created_date ASC') !== false, 'column 0 no longer sorts on a non-existent column (nomor)');
$model->get_query_ros('', '', '', '99', 'asc', '0', '10'); check(strpos(preg_replace('/\s+/', ' ', end($model->db->sqls)), 'a.id ASC') !== false, 'an unsupported sort column falls back to id instead of a SQL error');
$cases++;
$_REQUEST = array('draw' => '2', 'start' => '0', 'length' => '10', 'order' => array(array('column' => '1', 'dir' => 'desc')), 'search' => array('value' => ''), 'product' => '', 'costcenter' => '');
ob_start(); $count = $model->data_side_ros(); $out = ob_get_clean(); $j = json_decode($out, true);
check($count === 1 && count($j['data']) === 1 && $j['draw'] === 2 && strpos($out, '<b>') === false && strpos($out, 'Sup&lt;b&gt;') !== false && strpos($out, 'PO&lt;1&gt;') !== false && strpos($out, 'PIB&quot;1') !== false, 'data_side_ros returns the row count and escapes the table cells: ' . $out);

echo 'PASS ros batch 6: ' . $cases . " controller/recorder scenarios\n";
