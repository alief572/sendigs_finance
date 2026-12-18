<?php
// Audit Trail Fase 9 batch 9: asset_planning rencana pembelian asset, approval, dan penghapusan (7 endpoint). Controller, model, dan recorder asli; DB, auth, loader fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('DBACC', 'acc');
define('DBHRIS', 'hris');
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
function getColsChar($n) { return 'A'; }
function getAcccesmenu($c) { return array('read' => $GLOBALS['scenario']['legacy'] ?? '1', 'create' => $GLOBALS['scenario']['legacy'] ?? '1', 'update' => '1', 'delete' => '1'); }
function get_name() { return '3'; }
function site_url($p = '') { return '/' . $p; }
function redirect($to) { throw new Denied('redirect ' . $to); }
function get_valueDepresiasi() { return 0; }
function history($m) { $GLOBALS['ci']->module_audit_recorder->defer($m); }
function has_permission($p) { return in_array($p, $GLOBALS['scenario']['perms'], true); }
class Denied extends RuntimeException {}
class NotFound extends RuntimeException {}
function show_error($m, $code = 500) { throw new NotFound((string) $code); }
class Auth { function restrict($p) { if (!has_permission($p)) throw new Denied($p); } function user_id() { return 7; } }
const ALL = array('Rencana_Pembelian_Asset.View', 'Rencana_Pembelian_Asset.Add', 'Rencana_Pembelian_Asset.Manage', 'Rencana_Pembelian_Asset.Delete', 'Approval_Pembelian_Asset.View', 'Approval_Pembelian_Asset_Management.View', 'Approval_Pembelian_Asset_Management.Add', 'Approval_Pembelian_Asset_Management.Manage', 'Approval_Pembelian_Asset_Management.Delete');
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
    function __call($n, $a) { return $this; }
    function escape_like_str($v) { return addslashes((string) $v); }
    private function check() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); }
    function get_where($table, $where = array())
    {
        $this->check();
        $key = strtok($table, ' ');
        $rows = $GLOBALS['scenario']['tables'][$key] ?? array();
        return new Result(array_values(array_filter($rows, function ($r) use ($where) {
            foreach ($where as $k => $v) { if (array_key_exists($k, $r) && $r[$k] != $v) return false; }
            return true;
        })));
    }
    function query($sql, $bind = array())
    {
        $GLOBALS['sql'][] = array($sql, $bind); $this->check();
        if (stripos($sql, 'MAX(') !== false) return new Result(array(array('maxP' => null)));
        if (stripos($sql, 'con_nonmat_new') !== false) return new Result(empty($GLOBALS['scenario']['missing_spec']) ? array(array('spec' => 'x', 'satuan' => 1)) : array());
        if (stripos($sql, 'raw_pieces') !== false) return new Result(array(array('id_satuan' => 1, 'kode_satuan' => 'x')));
        if (stripos($sql, 'FROM asset_planning') !== false && stripos($sql, 'a.id LIKE') === false) return new Result($GLOBALS['scenario']['tables']['asset_planning'] ?? array());
        return new Result($GLOBALS['scenario']['tables']['query'] ?? array());
    }
    function select($s) { return $this; }
    function from($t) { return $this; }
    function trans_begin() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'begin'; }
    function trans_status() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'commit'; }
    function trans_rollback() { return true; }
    function insert($t, $d = null) { $GLOBALS['writes'][] = $t; return true; }
    function insert_batch($t, $d = null) { $GLOBALS['writes'][] = $t; return 1; }
    function update($t, $d = null, $w = null) { $GLOBALS['writes'][] = $t; return true; }
    function delete($t, $w = null) { $GLOBALS['writes'][] = $t; return true; }
}
class Loader { function model() {} function library() {} function view($v, $d = array()) { echo '<p>view</p>'; } }
class Input
{
    function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); }
    function get_post($k) { return $_REQUEST[$k] ?? null; }
}
class Uri { function segment($i) { return $GLOBALS['scenario']['segments'][$i] ?? null; } }
class Session { public $userdata = array('app_session' => array('username' => 'tester'), 'ORI_User' => array('username' => 'tester')); function set_flashdata($k, $v) {} function userdata($k) { return array('username' => 'tester', 'id_user' => 7, 'kdcab' => '101'); } }
class Upload
{
    function initialize($c) {} function do_upload($f) { return !empty($GLOBALS['scenario']['upload_ok']); }
    function data() { return array('file_name' => 'x.pdf'); }
}
class BF_Model { public $db, $auth, $input, $load, $upload, $template, $uri, $session; }
class AssetModelStub { function getList($t) { return array(array('category' => 1, 'sisa_nilai' => 10, 'kdcab' => '101')); } }
class JurnalModelStub { function get_Nomor_Jurnal_Memorial($a, $b) { return 'JM1'; } function update_Nomor_Jurnal($a, $b) {} }
class MasterModelStub { function getArray() { return array(); } }
class AllModelStub { function GetCoaCombo() { return array(); } }
class AnyTemplate { function set($d) {} function render($v) { echo '<p>view</p>'; } }
#[\AllowDynamicProperties]
class Admin_Controller {}
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require dirname(__DIR__) . '/models/Budget_rutin_model.php';
require dirname(__DIR__) . '/models/Budget_asset_model.php';
require dirname(__DIR__) . '/controllers/Asset_planning.php';
// PHPExcel/HTML2PDF tidak tersedia di fixture: kelas tiruan dibuat dari referensi di controller.
$source = file_get_contents(dirname(__DIR__) . '/models/Budget_rutin_model.php');
$stubs = array();
preg_match_all('/\b(PHPExcel[A-Za-z_]*)::(\w+)(\()?/', $source, $m, PREG_SET_ORDER);
foreach ($m as $hit) { $stubs[$hit[1]][$hit[2]] = !empty($hit[3]); }
$stubs['PHPExcel'] = $stubs['PHPExcel'] ?? array();
foreach ($stubs as $class => $members) {
    $code = "class $class { function __call(\$n, \$a) { return \$this; } static function __callStatic(\$n, \$a) { return new PHPExcel(); } ";
    foreach ($members as $name => $isCall) { if (!$isCall) $code .= "const $name = 'x'; "; }
    eval($code . '}');
}
eval('class HTML2PDF { public $pdf; function __construct() { $this->pdf = new PHPExcel(); } function WriteHTML($h) {} function Output($n, $m) { echo "%PDF"; } }');
@mkdir(dirname(__DIR__, 4) . '/assets/html2pdf/html2pdf', 0777, true);

function run($method, $options = array(), $post = array(), $args = array())
{
    global $scenario, $events, $writes;
    $row = array('id' => 1, 'code_plan' => 'PLA2612001', 'deleted' => 'N', 'status' => 'N', 'sts_finance' => '0', 'id_dept' => '1', 'rev_keterangan' => '', 'keterangan' => 'k', 'nama_asset' => 'laptop', 'qty' => 1, 'budget' => 100, 'budget_pr' => 0, 'budget_po' => 0, 'tahun' => '2026', 'bulan' => '12', 'nm_lengkap' => 'u', 'created_date' => '2026-12-01 10:00:00');
    $scenario = $options + array('perms' => ALL, 'segments' => array(3 => 'PLA2612001'), 'tables' => array('asset_planning' => array($row), 'acc.coa_master' => array(array('no_perkiraan' => '1301', 'nama' => 'coa')), 'query' => array()));
    $events = $writes = $GLOBALS['sql'] = array(); $_POST = $post;
    $c = (new ReflectionClass('Asset_planning'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $db = new Db; $auth = new Auth; $input = new Input; $load = new Loader; $uri = new Uri; $session = new Session;
    $h = new ReflectionProperty($c, 'hris'); $h->setValue($c, $db);
    $c->db = $db; $c->load = $load; $c->input = $input; $c->uri = $uri; $c->session = $session; $c->auth = $auth;
    $c->template = new AnyTemplate; $c->master_model = new MasterModelStub; $c->All_model = new AllModelStub;
    foreach (array('Budget_rutin_model' => 'budget_rutin_model', 'Budget_asset_model' => 'budget_asset_model') as $class => $prop) {
        $m = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $m->db = $db; $m->auth = $auth; $m->input = $input; $m->load = $load; $m->template = $c->template; $m->uri = $uri; $m->session = $session;
        if ($class === 'Budget_asset_model') { $hp = new ReflectionProperty($m, 'hris'); $hp->setValue($m, $db); }
        $c->$prop = $m;
    }
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $c->$method(...$args); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > 0) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . ' ' . $error);
    check($events[0]['context']['module'] === 'asset_planning' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], json_decode($out, true), $error, $out);
}
ob_start(); ob_start();
$_REQUEST = array('draw' => '1', 'start' => '0', 'length' => '10', 'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc')), 'tanda' => '');
$_GET = array();
$new = array('id' => '', 'tanda' => 'Add', 'approve' => '', 'nama_asset' => 'PRIVATE laptop', 'tahun' => '2026', 'bulan' => '12', 'budget' => '1,000', 'qty' => '2', 'keterangan' => 'PRIVATE', 'coa' => '1301', 'nm_coa' => 'x', 'id_dept' => '1', 'id_costcenter' => '1', 'coa_akum' => '2');
$edit = array('id' => 'PLA2612001') + $new;
$approve = array('approve' => '1', 'status' => 'Y', 'budget_pr' => '1,000', 'budget_po' => '1,000', 'reason' => 'PRIVATE') + $edit;
$reject = array('status' => 'D') + $approve;
$none = array('tables' => array('asset_planning' => array(), 'acc.coa_master' => array(), 'query' => array()));

// Izin per aksi.
$matrix = array(
    array('add_asset', $new, array('Rencana_Pembelian_Asset.Add')), array('add_asset', $edit, array('Rencana_Pembelian_Asset.Add', 'Rencana_Pembelian_Asset.Manage')),
    array('add_asset', $approve, array('Approval_Pembelian_Asset.View')),
    array('add_asset_manage', $new, array('Approval_Pembelian_Asset_Management.Add')), array('add_asset_manage', $edit, array('Approval_Pembelian_Asset_Management.Add', 'Approval_Pembelian_Asset_Management.Manage')),
    array('add_asset_manage', $approve, array('Approval_Pembelian_Asset_Management.View')),
);
foreach ($matrix as list($method, $post, $permissions)) {
    $others = array_values(array_diff(ALL, $permissions));
    list($status, $data, , $error) = run($method, array('perms' => $others), $post);
    check($status === 0 && $error === 'denied' && !$writes && $data['reason'] === 'permission_denied', "$method " . ($post['approve'] ? 'approve' : ($post['id'] ? 'ubah' : 'baru')) . " tanpa izin: $error");
    foreach ($permissions as $permission) {
        list($status, $data, $json, $error) = run($method, array('perms' => array($permission)), $post);
        check($status === 1 && $json['status'] === 1 && $writes && $error === null, "$method dengan $permission: $error " . json_encode($data));
    }
}
list($status, $data, , $error) = run('add_asset', array('perms' => array('Rencana_Pembelian_Asset.Add', 'Rencana_Pembelian_Asset.Manage')), $approve);
check($error === 'denied' && !$writes, 'perencana tidak bisa menyetujui sendiri');
$read = array(
    'index_asset_management' => array(array('Approval_Pembelian_Asset_Management.View'), array()), 'server_side_asset_app_manage' => array(array('Approval_Pembelian_Asset_Management.View'), array()),
    'server_side_asset' => array(array('Rencana_Pembelian_Asset.View'), array()), 'hapus_asset' => array(array('Rencana_Pembelian_Asset.Delete', 'Approval_Pembelian_Asset_Management.Delete'), array()),
    'get_coa' => array(array('Rencana_Pembelian_Asset.View', 'Rencana_Pembelian_Asset.Add', 'Rencana_Pembelian_Asset.Manage', 'Approval_Pembelian_Asset.View', 'Approval_Pembelian_Asset_Management.View', 'Approval_Pembelian_Asset_Management.Add', 'Approval_Pembelian_Asset_Management.Manage'), array('coa' => '1301')),
);
foreach ($read as $method => list($permissions, $post)) {
    $others = array_values(array_diff(ALL, $permissions));
    list($status, $data, , $error) = run($method, array('perms' => $others), $post);
    check($status === 0 && $error === 'denied' && !$writes && $data['reason'] === 'permission_denied', "$method tanpa izin: $error");
    foreach ($permissions as $permission) {
        list($status, $data, , $error) = run($method, array('perms' => array($permission)), $post);
        check($status === 1 && $error === null, "$method dengan $permission: $error " . json_encode($data));
    }
}
$_REQUEST['tanda'] = 'approve';
list($status, $data, , $error) = run('server_side_asset', array('perms' => array('Rencana_Pembelian_Asset.View')));
check($error === 'denied', 'daftar approval finance butuh Approval_Pembelian_Asset.View');
list($status, , , $error) = run('server_side_asset', array('perms' => array('Approval_Pembelian_Asset.View')));
check($status === 1 && $error === null, 'daftar approval finance dengan izinnya');
$_REQUEST['tanda'] = '';
foreach (array('add_asset', 'add_asset_manage') as $method) {
    list($status, $data, , $error) = run($method, array('perms' => array('Approval_PR_Asset.View')), array());
    check($status === 0 && $error === 'denied', "$method form tanpa izin");
    list($status, $data, , $error) = run($method, array(), array());
    check($status === 1 && $error === null, "form $method $error");
    $evil = "1' OR '1'='1";
    run($method, array('segments' => array(3 => $evil)), array());
    check($sql && strpos($sql[0][0], $evil) === false && in_array($evil, $sql[0][1], true), "form $method memakai binding");
}

// Penulis: sukses hanya setelah commit.
$writers = array('add_asset:create' => array('add_asset', $new, 'create'), 'add_asset:update' => array('add_asset', $edit, 'update'), 'add_asset:approve' => array('add_asset', $approve, 'approve'),
    'add_asset:reject' => array('add_asset', $reject, 'reject'), 'add_asset_manage:create' => array('add_asset_manage', $new, 'create'), 'add_asset_manage:approve' => array('add_asset_manage', $approve, 'approve'),
    'hapus_asset' => array('hapus_asset', array(), 'delete'));
foreach ($writers as $label => list($method, $post, $action)) {
    list($status, $data, $json, $error, $out) = run($method, array(), $post);
    check($status === 1 && $error === null && $json['status'] === 1 && $writes && $data['action'] === $action, "$label sukses $error $out " . json_encode($data));
    foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($status, $data, $json, $error) = run($method, array('fail' => $fail), $post);
        check($status === 0 && $error === null && $json['status'] === 0 && $data['reason'] === $reason, "$label $fail $error " . json_encode($data));
        check($fail !== 'begin' || !$writes, "$label tidak menulis bila begin gagal");
    }
    list(, , $json, $error) = run($method, array('writer_exception' => true), $post);
    check($error === null && $json['status'] === 1, "$label tahan writer gagal");
}

// Input tidak sah dan data tidak ada.
$bads = array(array('qty' => 'abc'), array('budget' => '1; DROP'), array('tahun' => '26'), array('bulan' => '13'), array('nama_asset' => array('x')), array('id' => array('x')),
    array('coa' => array('x')), array('budget_pr' => 'x'), array('status' => 'Z') );
foreach (array('add_asset', 'add_asset_manage') as $method) {
    foreach ($bads as $bad) {
        $base = isset($bad['status']) || isset($bad['budget_pr']) ? $approve : $new;
        list($status, $data, $json) = run($method, array(), $bad + $base);
        check($status === 0 && $json['status'] === 0 && !$writes && $data['reason'] === 'invalid_input', "$method input " . json_encode($bad));
    }
    list($status, $data, $json) = run($method, $none, $edit);
    check($status === 0 && !$writes && $data['reason'] === 'not_found', "$method data tidak ada");
    list($status, $data, $json) = run($method, $none, $approve);
    check($status === 0 && !$writes && $data['reason'] === 'not_found', "$method approve data tidak ada");
}
list($status, $data) = run('hapus_asset', $none);
check($status === 0 && !$writes && $data['reason'] === 'not_found', 'hapus data tidak ada');
list($status, $data) = run('hapus_asset', array('segments' => array(3 => "1' OR '1'='1")));
check($status === 0 && !$writes && !$sql && $data['reason'] === 'invalid_input', 'hapus id tidak valid ' . json_encode($data) . count($sql) . count($writes));
list($status, $data, $json) = run('get_coa', $none, array('coa' => '9999'));
check($status === 0 && $data['reason'] === 'not_found', 'COA tidak ada');
list($status, $data, $json) = run('get_coa', array(), array('coa' => array('x')));
check($status === 0 && $data['reason'] === 'not_found', 'COA tidak valid');

// Baca: sukses, exception, injeksi daftar.
foreach (array('index_asset_management', 'server_side_asset', 'server_side_asset_app_manage', 'get_coa') as $method) {
    $post = $method === 'get_coa' ? array('coa' => '1301') : array();
    list($status, $data, , $error) = run($method, array(), $post);
    check($status === 1 && $error === null, "$method sukses $error");
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list(, , , $error) = run($method, array($writer => true), $post);
        check($error === null, "$method tahan $writer $error");
    }
    if ($method !== 'index_asset_management') {
        list($status, $data, , $error) = run($method, array('exception' => true), $post);
        check($status === 0 && $data['reason'] === 'exception', "$method exception diteruskan");
    }
}
$evil = "1' OR '1'='1";
$base = $_REQUEST;
foreach (array('server_side_asset', 'server_side_asset_app_manage') as $method) {
    foreach (array(array('start' => $evil), array('length' => $evil), array('start' => '-5'), array('order' => array(array('column' => $evil, 'dir' => $evil))), array('order' => 'x'), array('order' => array(array('column' => '99', 'dir' => 'asc, SLEEP(5)')))) as $bad) {
        $_REQUEST = array_replace($base, $bad);
        run($method);
        $all = implode(' ; ', array_column($sql, 0));
        check($sql && !preg_match("/OR '1'='1|DROP|SLEEP|-5/", $all) && preg_match('/ORDER BY \S+ (asc|desc) LIMIT \d+ ,\d+\s*$/i', preg_replace('/\s+/', ' ', end($sql)[0])), "$method injeksi lolos: " . json_encode($bad));
    }
}
$_REQUEST = $base;
while (ob_get_level() > 0) ob_end_clean();
echo "PASS Fase 9 batch 9: $cases pemeriksaan\n";
