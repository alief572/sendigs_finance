<?php
// Audit Trail Fase 9 batch 8: asset_planning budget rutin dan daftar rencana pembelian asset (10 endpoint). Controller, model, dan recorder asli; DB, auth, loader fixture.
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
const ALL = array('Budget_Rutin.View', 'Budget_Rutin.Add', 'Budget_Rutin.Manage', 'Budget_Rutin.Delete', 'Rencana_Pembelian_Asset.View', 'Approval_Pembelian_Asset.View');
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
        if (stripos($sql, 'budget_rutin_header') !== false) return new Result($GLOBALS['scenario']['tables']['budget_rutin_header'] ?? array());
        return new Result($GLOBALS['scenario']['tables']['query'] ?? array());
    }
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
    $scenario = $options + array('perms' => ALL, 'segments' => array(3 => 'BUD2612001', 4 => '1', 5 => '2'), 'tables' => array('budget_rutin_header' => array(array('code_budget' => 'BUD2612001', 'department' => '1', 'costcenter' => '1', 'rev' => 0, 'created_date' => '2026-12-01', 'updated_date' => null, 'nm_dept' => 'D', 'nm_costcenter' => 'C', 'tanggal' => '2026-12-01')), 'query' => array()));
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
$_REQUEST = array('draw' => '1', 'start' => '0', 'length' => '10', 'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc')));
$empty = array('tables' => array('budget_rutin_header' => array(), 'query' => array()));
$new = array('code_budget' => '', 'tanda' => 'Add', 'department' => '1', 'costcenter' => '1', 'detail' => array(array('id_barang' => 'B1', 'jenis_barang' => '1', 'kebutuhan_month' => '1,000', 'satuan' => '1')));
$edit = array('code_budget' => 'BUD2612001') + $new;

// Izin per endpoint.
$perm = array(
    'index_rutin' => array(array('Budget_Rutin.View'), array(), array()), 'server_side_rutin' => array(array('Budget_Rutin.View'), array(), array()),
    'detail_rutin' => array(array('Budget_Rutin.View'), array(), array()), 'kompilasi' => array(array('Budget_Rutin.View'), array(), array()),
    'excel_kompilasi' => array(array('Budget_Rutin.View'), array(), array()),
    'get_add' => array(array('Budget_Rutin.View', 'Budget_Rutin.Add', 'Budget_Rutin.Manage'), array(), array()),
    'get_spec' => array(array('Budget_Rutin.View', 'Budget_Rutin.Add', 'Budget_Rutin.Manage'), array(), array()),
    'add_rutin' => array(array('Budget_Rutin.Add', 'Budget_Rutin.Manage'), array(), array()),
    'delete' => array(array('Budget_Rutin.Delete'), array(), array()), 'index_asset' => array(array('Rencana_Pembelian_Asset.View'), array(), array()),
);
foreach ($perm as $method => list($permissions, $post, $opt)) {
    $segments = in_array($method, array('kompilasi', 'excel_kompilasi'), true) ? array(3 => '0') : ($method === 'index_asset' ? array() : array(3 => 'BUD2612001', 4 => '1', 5 => '2'));
    $others = array_values(array_diff(ALL, $permissions));
    list($status, $data, , $error) = run($method, array('perms' => $others, 'segments' => $segments), $post);
    check($status === 0 && $error === 'denied' && !$writes && $data['reason'] === 'permission_denied', "$method tanpa izin: $error");
    foreach ($permissions as $permission) {
        $unlisted = in_array($method, array('get_add', 'get_spec', 'add_rutin', 'delete'), true);
        list($status, $data, , $error) = run($method, array('perms' => array($permission), 'segments' => $segments), $post);
        check($status === 1 && $error === null, "$method dengan $permission: $error " . json_encode($data));
    }
}
list($status, $data, , $error) = run('index_asset', array('perms' => array('Rencana_Pembelian_Asset.View'), 'segments' => array(3 => 'approve')));
check($error === 'denied' && $data['reason'] === 'permission_denied', 'approval finance butuh Approval_Pembelian_Asset.View');
list($status, $data, , $error) = run('index_asset', array('perms' => array('Approval_Pembelian_Asset.View'), 'segments' => array(3 => 'approve')));
check($status === 1 && $error === null, 'approval finance dengan izinnya');
list($status, $data, , $error) = run('add_rutin', array('perms' => array('Budget_Rutin.Add')), $edit);
check($error === 'denied' && !$writes, 'ubah budget butuh Budget_Rutin.Manage');
list($status, $data, , $error) = run('add_rutin', array('perms' => array('Budget_Rutin.Manage')), $new);
check($error === 'denied' && !$writes, 'budget baru butuh Budget_Rutin.Add');

// Penulis: sukses hanya setelah commit.
$writers = array('add_rutin:create' => array('add_rutin', $new, array(), 'create'), 'add_rutin:update' => array('add_rutin', $edit, array(), 'update'), 'delete' => array('delete', array(), array(), 'delete'));
foreach ($writers as $label => list($method, $post, $options, $action)) {
    list($status, $data, $json, $error, $out) = run($method, $options, $post);
    check($status === 1 && $error === null && $json['status'] === 1 && $writes && $data['action'] === $action, "$label sukses $error $out " . json_encode($data));
    foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($status, $data, $json, $error) = run($method, $options + array('fail' => $fail), $post);
        check($status === 0 && $error === null && $json['status'] === 0 && $data['reason'] === $reason, "$label $fail $error " . json_encode($data));
        check($fail !== 'begin' || !$writes, "$label tidak menulis bila begin gagal");
    }
    list(, , $json, $error) = run($method, $options + array('writer_exception' => true), $post);
    check($error === null && $json['status'] === 1, "$label tahan writer gagal");
}
foreach (array(array('detail' => 'x'), array('detail' => array('x')), array('department' => array('x')), array('detail' => array(array('id_barang' => array('x')) + $new['detail'][0])), array('tanda' => array('x'))) as $bad) {
    list($status, $data, $json) = run('add_rutin', array(), $bad + $new);
    check($status === 0 && $json['status'] === 0 && !$writes && $data['reason'] === 'invalid_input', 'budget tidak valid ' . json_encode($bad));
}

// Baca: sukses, exception, penolakan menu lama, validasi, injeksi.
foreach (array('index_rutin', 'server_side_rutin', 'detail_rutin', 'get_add', 'get_spec', 'kompilasi', 'index_asset') as $method) {
    $options = in_array($method, array('kompilasi'), true) ? array('segments' => array(3 => '0')) : array();
    list($status, $data, , $error) = run($method, $options);
    check($status === 1 && $error === null, "$method sukses $error");
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list(, , , $error) = run($method, $options + array($writer => true));
        check($error === null, "$method tahan $writer $error");
    }
    list($status, $data, , $error) = run($method, $options + array('exception' => true));
    if ($method !== 'index_asset') check($status === 0 && $data['reason'] === 'exception', "$method exception diteruskan");
}
foreach (array('index_rutin', 'detail_rutin', 'kompilasi', 'add_rutin') as $method) {
    list($status, $data, , $error) = run($method, array('legacy' => '0', 'segments' => array(3 => '0')));
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied', "$method ditolak menu lama");
}
list($status, $data, $json) = run('get_spec', array('missing_spec' => true));
check($status === 0 && $data['reason'] === 'not_found', 'spesifikasi tidak ada');
foreach (array(array(3 => "1' OR '1'='1", 4 => '1', 5 => '2'), array(3 => '1', 4 => array('x'), 5 => '2'), array(3 => '1', 4 => '1', 5 => '<x>')) as $segments) {
    list($status, $data, $json) = run('get_add', array('segments' => $segments));
    check($status === 0 && $json['status'] === 0 && $data['reason'] === 'invalid_input', 'get_add segmen tidak valid');
}
$evil = "1' OR '1'='1";
foreach (array('detail_rutin', 'get_spec') as $method) {
    run($method, array('segments' => array(3 => $evil)));
    check($sql && strpos($sql[0][0], $evil) === false && in_array($evil, $sql[0][1], true), "$method memakai binding");
}
run('add_rutin', array('segments' => array(3 => $evil)), array());
check($sql && strpos(implode(' ', array_column($sql, 0)), $evil) === false, 'form budget memakai binding');
foreach (array($evil, '', null) as $category) {
    list($status, $data, , $error) = run('kompilasi', array('segments' => array(3 => $category)));
    check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, 'kompilasi kategori tidak valid');
    list($status, $data, , $error) = run('excel_kompilasi', array('segments' => array(3 => $category)));
    check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, 'excel kategori tidak valid');
}
list($status, $data, , $error) = run('excel_kompilasi', array('segments' => array(3 => '0')) + $empty);
check($status === 1 && $error === null, "excel kompilasi $error");
$base = $_REQUEST;
foreach (array(array('start' => $evil), array('length' => $evil), array('start' => '-5'), array('order' => array(array('column' => $evil, 'dir' => $evil))), array('order' => 'x'), array('order' => array(array('column' => '99', 'dir' => 'asc, SLEEP(5)')))) as $bad) {
    $_REQUEST = array_replace($base, $bad);
    run('server_side_rutin', $empty);
    $all = implode(' ; ', array_column($sql, 0));
    check($sql && !preg_match("/OR '1'='1|DROP|SLEEP|-5/", $all) && preg_match('/ORDER BY \S+ (asc|desc) LIMIT \d+ ,\d+\s*$/i', preg_replace('/\s+/', ' ', end($sql)[0])), 'listing injeksi lolos: ' . json_encode($bad) . ' ' . (preg_match("/OR '1'='1|DROP|SLEEP|-5/", $all, $mm) ? 'MATCH:' . $mm[0] . ' in ' . substr($all, max(0, strpos($all, $mm[0]) - 60), 120) : 'order-regex'));
}
$_REQUEST = $base;
while (ob_get_level() > 0) ob_end_clean();
echo "PASS Fase 9 batch 8: $cases pemeriksaan\n";
