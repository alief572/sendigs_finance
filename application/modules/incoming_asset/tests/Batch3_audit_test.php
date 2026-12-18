<?php
// Audit Trail Fase 10 batch 3: incoming_asset (13 endpoint). Controller dan recorder asli; DB, auth, loader, dan template fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
chdir(dirname(__DIR__, 4));
$scenario = $events = $writes = $sql = array(); $cases = 0;
set_error_handler(function ($s, $m, $f, $l) { if (error_reporting() & $s) throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { $GLOBALS['cases']++; if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($l, $m) {}
function audit_log($message, $status = null, $context = array())
{
    $GLOBALS['events'][] = array('message' => $message, 'status' => $status, 'context' => $context);
    if (!empty($GLOBALS['scenario']['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($GLOBALS['scenario']['writer_failure']);
}
function history($m) { $GLOBALS['ci']->module_audit_recorder->defer($m); }
function has_permission($p) { return in_array($p, $GLOBALS['scenario']['perms'], true); }
function base_url($p = '') { return '/' . $p; }
function site_url($p = '') { return '/' . $p; }
function get_detail_user() { return array(); }
function get_name() { return 'DEPT'; }
function getAcccesmenu($c) { return array('read' => $GLOBALS['scenario']['legacy'] ?? '1'); }
function insert_jurnal_department() { $GLOBALS['writes'][] = 'jurnal'; }
function get_valid() { return true; }
class Denied extends RuntimeException {}
class NotFound extends RuntimeException {}
function show_error($m, $code = 500) { throw new NotFound((string) $code); }
function redirect($to) { throw new Denied('redirect ' . $to); }
class Auth { function restrict($p) { if (!has_permission($p)) throw new Denied($p); } function user_id() { return 7; } function user_name() { return 'tester'; } }
class Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row() { return $this->rows ? (object) $this->rows[0] : null; }
    function row_array() { return $this->rows ? $this->rows[0] : null; }
    function result() { return array_map(function ($r) { return (object) $r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function num_rows() { return count($this->rows); }
}
class Db
{
    private $table = null;
    private function check() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); }
    function __call($n, $a) { return $this; }
    function get_compiled_select() { return 'SELECT 1'; }
    function escape_like_str($v) { return addslashes((string) $v); }
    function escape($v) { return "'" . addslashes((string) $v) . "'"; }
    private function rows($table) { $this->check(); $key = trim(strtok((string) $table, ' ')); $rows = $GLOBALS['scenario']['tables'][$key] ?? array(); $this->table = null; return new Result($rows); }
    function from($t) { $this->table = $t; return $this; }
    function get($t = null) { return $this->rows($t ?: $this->table); }
    function get_where($t, $w = array()) { return $this->rows($t); }
    function query($sql, $bind = array())
    {
        $GLOBALS['sql'][] = array($sql, $bind); $this->check();
        if (stripos($sql, 'MAX(kode_trans)') !== false) return new Result(array(array('maxP' => null)));
        foreach (array('FROM warehouse_adjustment_detail' => 'warehouse_adjustment_detail', 'FROM warehouse_adjustment WHERE' => 'warehouse_adjustment') as $needle => $table) {
            if (stripos($sql, $needle) !== false) return new Result($GLOBALS['scenario']['tables'][$table] ?? array());
        }
        return new Result($GLOBALS['scenario']['tables']['query'] ?? array());
    }
    function trans_begin() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'begin'; }
    function trans_status() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'commit'; }
    function trans_rollback() { $GLOBALS['rollbacks'] = ($GLOBALS['rollbacks'] ?? 0) + 1; return true; }
    function insert($t, $d = null) { $GLOBALS['writes'][] = $t; return ($GLOBALS['scenario']['fail'] ?? '') !== 'insert:' . $t; }
    function insert_batch($t, $d = null) { $GLOBALS['writes'][] = $t; return ($GLOBALS['scenario']['fail'] ?? '') !== 'insert:' . $t; }
    function update_batch($t, $d = null, $k = null) { $GLOBALS['writes'][] = $t; return ($GLOBALS['scenario']['fail'] ?? '') !== 'insert:' . $t; }
}
class Loader { function library() {} function model() {} function view($v, $d = array(), $return = false) { if ($return) return '<p>x</p>'; echo '<p>view</p>'; } }
class Input { function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); } }
class Uri { function segment($i) { return $GLOBALS['scenario']['segments'][$i] ?? null; } }
class Session { public $userdata = array('app_session' => array('username' => 'tester'), 'ORI_User' => array('username' => 'tester')); function set_flashdata($k, $v) {} function userdata($k = null) { return array('username' => 'tester'); } }
class Tpl { function set($d) {} function title($t) {} function page_icon($i) {} function render($v, $d = array()) { echo '<p>view</p>'; } function load_view($v, $d = array()) { return '<p>x</p>'; } }
class mPDF { function __construct() {} function __call($n, $a) { return $this; } }
class MasterStub { function getArray() { return array(); } }
#[\AllowDynamicProperties]
class Admin_Controller {}
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require dirname(__DIR__) . '/controllers/Incoming_asset.php';

function run($method, $options = array(), $post = array())
{
    global $scenario, $events, $writes;
    $scenario = $options + array('perms' => array('Incoming_Departemen.View', 'Incoming_Departemen.Add', 'Incoming_Departemen.Manage', 'Incoming_Asset.View', 'Incoming_Asset.Add', 'Incoming_Asset.Manage'),
        'segments' => array(1 => 'incoming_asset', 3 => 'TRS26120001'), 'tables' => array(
            'warehouse_adjustment' => array(array('kode_trans' => 'TRS26120001', 'no_ipp' => 'PO1', 'checked' => 'Y', 'created_date' => '2026-12-01 10:00:00', 'tanggal' => '2026-12-01', 'category' => 'x')),
            'warehouse_adjustment_detail' => array(array('qty_in' => 0, 'kode_trans' => 'TRS26120001')), 'query' => array(), 'tran_po_detail' => array(array('qty_in' => 0, 'unit_price' => 100, 'id_barang' => 'B')), 'tran_non_po_detail' => array(), 'dt_trans_po' => array(array('unit_price' => 100, 'id_barang' => 'B'))));
    $events = $writes = $GLOBALS['sql'] = array(); $GLOBALS['rollbacks'] = 0; $_POST = $post; $_FILES = $options['files'] ?? array();
    $c = (new ReflectionClass('Incoming_asset'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $db = new Db;
    $c->db = $db; $c->auth = new Auth; $c->input = new Input; $c->uri = new Uri; $c->session = new Session; $c->load = new Loader; $c->template = new Tpl; $c->master_model = new MasterStub; $c->mpdf = new mPDF;
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $c->$method(); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > 0) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . ' ' . $error);
    check($events[0]['context']['module'] === 'incoming_asset' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], json_decode($out, true), $error, $out);
}
ob_start(); ob_start();
$_REQUEST = array('draw' => '1', 'start' => '0', 'length' => '10', 'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc')), 'no_po' => '', 'gudang' => '');
$row = array('id' => '5', 'qty_rev' => '10', 'qty_in' => '2', 'nm_barang' => 'PRIVATE barang', 'keterangan' => 'PRIVATE', 'spec' => 'x', 'status' => 'ok', 'pemeriksa' => 'PRIVATE');
$dept = array('no_po' => 'POX1', 'adjustment' => 'IN', 'inventory' => '1', 'id_dept' => '3', 'id_costcenter' => '1', 'pic' => 'PRIVATE pic', 'note' => 'PRIVATE', 'tanggal' => '2026-12-18', 'addInMat' => array($row));
$modalDept = array('inventory' => '1', 'no_po' => 'PO1', 'id_dept' => '3', 'id_costcenter' => '1', 'tanggal_trans' => '2026-12-18', 'pic' => 'PRIVATE', 'note' => 'PRIVATE');
$modalAsset = array('no_po' => 'S1', 'id_dept' => '3', 'id_costcenter' => '1', 'tanggal_trans' => '2026-12-18', 'pic' => 'PRIVATE', 'note' => 'PRIVATE');
$D = array('Incoming_Departemen.View', 'Incoming_Departemen.Add', 'Incoming_Departemen.Manage', 'Incoming_Asset.View', 'Incoming_Asset.Add', 'Incoming_Asset.Manage');
$tables = function ($category) { return array('warehouse_adjustment' => array(array('kode_trans' => 'TRS26120001', 'no_ipp' => 'PO1', 'checked' => 'Y', 'created_date' => '2026-12-01 10:00:00', 'tanggal' => '2026-12-01', 'category' => $category)),
    'warehouse_adjustment_detail' => array(array('qty_in' => 0, 'kode_trans' => 'TRS26120001')), 'query' => array(), 'tran_po_detail' => array(array('qty_in' => 0, 'unit_price' => 100, 'id_barang' => 'B')), 'tran_non_po_detail' => array(), 'dt_trans_po' => array(array('unit_price' => 100, 'id_barang' => 'B')), 'tran_po_header' => array(), 'ms_department' => array(), 'ms_costcenter' => array()); };

// Izin per endpoint.
$perm = array(
    'departemen' => array(array('Incoming_Departemen.View'), array()), 'server_side_incoming' => array(array('Incoming_Departemen.View'), array()),
    'modal_incoming' => array(array('Incoming_Departemen.Add', 'Incoming_Departemen.Manage'), $modalDept), 'process_incoming' => array(array('Incoming_Departemen.Add'), $dept),
    'modal_detail' => array(array('Incoming_Departemen.View', 'Incoming_Asset.View'), array()), 'print_incoming_dept' => array(array('Incoming_Departemen.View'), array()),
    'asset' => array(array('Incoming_Asset.View'), array()), 'server_side_incoming_asset' => array(array('Incoming_Asset.View'), array()),
    'modal_incoming_asset' => array(array('Incoming_Asset.Add', 'Incoming_Asset.Manage'), $modalAsset), 'process_incoming_asset' => array(array('Incoming_Asset.Add'), $dept),
    'print_incoming_assets' => array(array('Incoming_Asset.View'), array()),
);
foreach ($perm as $method => list($permissions, $post)) {
    $options = array('tables' => $tables($method === 'print_incoming_assets' ? 'incoming asset' : 'incoming non rutin'));
    $others = array_values(array_diff($D, $permissions));
    list($status, $data, , $error) = run($method, array('perms' => $others) + $options, $post);
    check($status === 0 && $error === 'denied' && !$writes && $data['reason'] === 'permission_denied', "$method tanpa izin: $error");
    foreach ($permissions as $permission) {
        list($status, $data, , $error) = run($method, array('perms' => array($permission)) + $options, $post);
        check($status === 1 && $error === null, "$method dengan $permission: $error " . json_encode($data));
    }
}

// Penulis: sukses hanya setelah commit.
foreach (array('process_incoming' => $dept, 'process_incoming_asset' => $dept) as $method => $post) {
    $raw = $method === 'process_incoming_asset';
    list($status, $data, $json, $error, $out) = run($method, array(), $post);
    check($status === 1 && $error === null && ($raw ? trim($out) === '1' : $json['status'] === 1) && $writes && $data['action'] === 'create' && $data['id'] === 'TRS' . date('ym') . '0001' && $data['row_count'] === 1, "$method sukses $error $out " . json_encode($data));
    check(in_array('warehouse_adjustment', $writes, true) && in_array('warehouse_adjustment_detail', $writes, true), "$method menulis penerimaan");
    $failures = array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed', 'insert:warehouse_adjustment' => 'write_failed', 'insert:warehouse_adjustment_detail' => 'write_failed');
    if ($raw) { $failures['insert:asset_new'] = 'write_failed'; $failures['insert:warehouse_adjustment_check'] = 'write_failed'; $failures['insert:dt_trans_po'] = 'write_failed'; }
    foreach ($failures as $fail => $reason) {
        list($status, $data, $json, $error, $out) = run($method, array('fail' => $fail), $post);
        check($status === 0 && $error === null && ($raw ? trim($out) === '0' : $json['status'] === 0) && $data['reason'] === $reason, "$method $fail $error $out " . json_encode($data));
        check($fail === 'begin' ? !$writes : $GLOBALS['rollbacks'] === 1, "$method $fail: dibatalkan, bukan tertulis sebagian");
        check(!in_array('jurnal', $writes, true), "$method $fail: jurnal tidak dibuat");
    }
    list(, , $json, $error, $out) = run($method, array('writer_exception' => true), $post);
    check($error === null && ($raw ? trim($out) === '1' : $json['status'] === 1), "$method tahan writer gagal");
    $bads = array(array('no_po' => array('PO1')), array('no_po' => ''), array('adjustment' => 'OUT'), array('tanggal' => 'bukan tanggal'), array('addInMat' => 'x'), array('addInMat' => array()),
        array('addInMat' => array(array('qty_in' => '-1', 'qty_rev' => '-1') + $row)), array('addInMat' => array(array('qty_in' => 'abc', 'qty_rev' => 'abc') + $row)), array('addInMat' => array(array('qty_in' => '0', 'qty_rev' => '0') + $row)),
        array('addInMat' => array(array('id' => "5' OR '1") + $row)), array('addInMat' => array(array('nm_barang' => array('x')) + $row)), array('pic' => array('x')));
    foreach ($bads as $bad) {
        list($status, $data, $json, $error, $out) = run($method, array(), $bad + $post);
        check($status === 0 && ($raw ? trim($out) === '0' : $json['status'] === 0) && !$writes && $data['reason'] === 'invalid_input', "$method input " . json_encode($bad));
    }
    list($status, $data) = run($method, array('files' => array('upload_doc' => array('name' => 'x.php', 'tmp_name' => 'y'))), $post);
    check($status === 0 && !$writes && $data['reason'] === 'invalid_input', "$method menolak jenis file berbahaya");
}

// Baca.
foreach (array('departemen', 'server_side_incoming', 'asset', 'server_side_incoming_asset', 'modal_detail', 'modal_incoming', 'modal_incoming_asset') as $method) {
    $post = array('modal_incoming' => $modalDept, 'modal_incoming_asset' => $modalAsset)[$method] ?? array();
    $options = array('tables' => $tables('incoming asset'));
    list($status, $data, , $error) = run($method, $options, $post);
    check($status === 1 && $error === null, "$method sukses $error " . json_encode($data));
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list(, , , $error) = run($method, array($writer => true) + $options, $post);
        check($error === null, "$method tahan $writer $error");
    }
    list($status, $data, , $error) = run($method, array('exception' => true) + $options, $post);
    check($status === 0 && $data['reason'] === 'exception', "$method exception diteruskan");
}
foreach (array('departemen') as $method) {
    list($status, $data, , $error) = run($method, array('legacy' => '0'));
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied', "$method ditolak menu lama");
}
foreach (array('modal_incoming' => array(array('no_po' => array('x')), array('pic' => array('x'))), 'modal_incoming_asset' => array(array('no_po' => array('x')), array('pic' => array('x')))) as $method => $bads) {
    $good = array('modal_incoming' => $modalDept, 'modal_incoming_asset' => $modalAsset)[$method];
    foreach ($bads as $bad) {
        list($status, $data, $json) = run($method, array(), $bad + $good);
        check($status === 0 && $json['status'] === 0 && $data['reason'] === 'invalid_input', "$method input " . json_encode($bad));
    }
}
$evil = "S1' OR '1'='1";
foreach (array('modal_detail' => 'incoming non rutin', 'print_incoming_dept' => 'incoming non rutin', 'print_incoming_assets' => 'incoming asset') as $method => $category) {
    $none = array('tables' => array('warehouse_adjustment' => array(), 'warehouse_adjustment_detail' => array(), 'query' => array()), 'segments' => array(3 => 'TRS26120001'));
    list($status, $data, , $error) = run($method, $none);
    check($status === 0 && $error === '404' && $data['reason'] === 'not_found', "$method data tidak ada");
    foreach (array("TRS' OR '1'='1", '', null) as $kode) {
        list($status, $data, , $error) = run($method, array('segments' => array(3 => $kode)));
        check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input', "$method kode tidak valid");
    }
}
run('modal_detail', array('segments' => array(3 => "TRS26120001")));
check($sql && strpos($sql[0][0], 'TRS26120001') === false && $sql[0][1] === array('TRS26120001'), 'modal_detail memakai binding');
$base = $_REQUEST;
foreach (array('server_side_incoming', 'server_side_incoming_asset') as $method) {
    foreach (array(array('start' => $evil), array('length' => $evil), array('start' => '-5'), array('no_po' => array('x')), array('order' => array(array('column' => $evil, 'dir' => $evil))),
        array('order' => 'x'), array('order' => array(array('column' => '99', 'dir' => 'asc, SLEEP(5)'))), array('no_po' => $evil), array('gudang' => $evil)) as $bad) {
        $_REQUEST = array_replace($base, $bad);
        run($method);
        $all = implode(' ; ', array_column($sql, 0));
        check($sql && !preg_match("/[^\\\\]'1'='1|DROP|SLEEP|-5/", str_replace("\\'", '', $all)) && preg_match('/ORDER BY created_date DESC, \S+ (asc|desc) LIMIT \d+ ,\d+\s*$/i', preg_replace('/\s+/', ' ', end($sql)[0])), "$method injeksi lolos: " . json_encode($bad));
    }
}
$_REQUEST = $base;
foreach (array('query_data_json_incoming', 'query_data_json_incoming_asset') as $internal) {
    check(!(new ReflectionMethod('Incoming_asset', $internal))->isPublic(), "$internal tidak lagi menjadi endpoint publik");
}
while (ob_get_level() > 0) ob_end_clean();
echo "PASS Fase 10 batch 3: $cases pemeriksaan\n";
