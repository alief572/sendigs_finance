<?php
// Audit Trail Fase 9 batch 4: pr_asset (10 endpoint). Controller dan recorder asli; DB, model, dan loader fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('DBACC', 'acc');
$scenario = $events = $writes = array(); $cases = 0;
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
function get_name() { return 'PRIVATE'; }
function has_permission($p) { return in_array($p, $GLOBALS['scenario']['perms'], true); }
class Denied extends RuntimeException {}
class Auth { function restrict($p) { if (!has_permission($p)) throw new Denied($p); } }
const PR_VIEWS = array('PR_Asset.View', 'Approval_PR_Asset_Head.View', 'Approval_PR_Asset_Cost_Control.View', 'Approval_PR_Asset_Management.View');
const ASSET = array('Assets.View', 'Assets.Add', 'Assets.Manage', 'Assets.Delete');
class Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row() { return $this->rows ? (object)$this->rows[0] : null; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function num_rows() { return count($this->rows); }
}
class Db
{
    private $from = null;
    function __call($n, $a) { return $this; }
    function from($t) { $this->from = $t; return $this; }
    private function rows() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); }
    function get($t = null) { $this->rows(); return new Result(array()); }
    function get_where($table, $where = array())
    {
        $this->rows();
        $key = strtok($table, ' ');
        return new Result(empty($GLOBALS['scenario']['missing']) && in_array($key, array('tran_pr_detail', 'tran_pr_header'), true) ? array(array('no_pr' => 'PR1')) : array());
    }
    function query($sql, $bind = array()) { $GLOBALS['sql'][] = array($sql, $bind); $this->rows(); return new Result(array(array('maxP' => null, 'id_costcenter' => '1', 'nm_costcenter' => 'x', 'region' => 'r'))); }
    function trans_begin() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'begin'; }
    function trans_status() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'commit'; }
    function trans_rollback() { return true; }
    function insert($t, $d) { $GLOBALS['writes'][] = $t; return true; }
    function insert_batch($t, $d) { $GLOBALS['writes'][] = $t; return 1; }
    function update($t, $d) { $GLOBALS['writes'][] = $t; return true; }
}
class Loader
{
    function library() {} function view($v, $d = array()) { echo '<p>view</p>'; }
    function database() { return new Db; }
}
class Upload { function initialize($c) {} function do_upload($f) { return false; } function display_errors() { return 'PRIVATE'; } }
class Input { function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); } }
class Uri { function segment($i) { return $GLOBALS['scenario']['segments'][$i] ?? null; } }
class Session { public $userdata = array('ORI_User' => array('username' => 'tester')); function userdata($k) { return array('username' => 'tester', 'id_user' => 7); } }
class Template { function set($d) {} function render($v) { echo '<p>view</p>'; } }
class Model
{
    function getList($t) { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); return array(); }
    function getWhere($t, $f, $v) { return array(array('nm_category' => 'x')); }
    function getDataJSON() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); echo '{"data":[]}'; }
}
#[\AllowDynamicProperties]
class Admin_Controller {}
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require dirname(__DIR__) . '/controllers/Pr_asset.php';

function run($method, $options = array(), $post = array())
{
    global $scenario, $events, $writes;
    $scenario = $options + array('perms' => array_merge(ASSET, PR_VIEWS), 'segments' => array(3 => '5', 4 => '1'));
    $events = $writes = $GLOBALS['sql'] = array(); $_POST = $post;
    $_FILES = array('foto' => array('name' => 'PRIVATE.jpg'));
    $c = (new ReflectionClass('Pr_asset'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $c->db = new Db; $h = new ReflectionProperty($c, 'hris'); $h->setValue($c, new Db); $c->load = new Loader; $c->input = new Input; $c->uri = new Uri; $c->session = new Session;
    $c->template = new Template; $c->upload = new Upload; $c->Pr_asset_model = new Model;
    $c->auth = new Auth; $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $c->$method(); } catch (Denied $e) { $error = 'denied'; } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ob_get_clean();
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . ' ' . $error);
    check($events[0]['context']['module'] === 'pr_asset' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], json_decode($out, true), $error, $out);
}

$add = array('id' => '5', 'kd_asset' => 'A-1', 'category' => '1', 'id_coa' => '1', 'penyusutan' => 'Y', 'category_pajak' => '1', 'branch' => '01',
    'tanggal' => '2026-12-17', 'tanggal_oleh' => '2026-12-17', 'nm_asset' => 'PRIVATE', 'value' => '1', 'qty' => '1', 'nilai_asset' => '1',
    'depresiasi' => '0', 'lokasi_asset' => '1', 'cost_center' => '1', 'nama_user' => 'PRIVATE');
$move = array('branch' => '01', 'kd_asset' => 'A-1', 'lokasi_asset_new' => '1', 'cost_center_new' => '1', 'id_coa' => '1', 'category' => '1');

// Halaman dan data baca.
foreach (array('index', 'data_side', 'modal_view', 'add', 'edit', 'view', 'list_center') as $method) {
    list($status, $data, , $error, $out) = run($method);
    check($status === 1 && $error === null && $data['outcome'] === 'success' && $out !== '', "$method sukses $error " . json_encode($data));
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list(, , , $error) = run($method, array($writer => true));
        check($error === null, "$method tahan $writer $error");
    }
    list($status, $data, , $error) = run($method, array('exception' => true));
    check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE', "$method exception diteruskan: $error");
}
foreach (array('edit', 'view') as $method) {
    set_error_handler(function () { return true; }); // halaman lama memberi warning pada data kosong
    list($status, $data) = run($method, array('missing' => true));
    restore_error_handler();
    check($status === 0 && $data['reason'] === 'not_found', "$method data tidak ada " . json_encode($data));
}

// Penulis: sukses hanya setelah commit.
$writers = array(
    'add' => array($add, array(), 'create', null),
    'edited' => array($move, array(), 'update', 'A-1'),
    'move_asset' => array($move, array(), 'move', 'A-1'),
    'delete_asset' => array(array(), array('segments' => array(3 => 'A-1')), 'delete', 'A-1'),
);
foreach ($writers as $method => list($post, $options, $action, $id)) {
    if (!$post) $post = array('x' => '1');
    list($status, $data, $json, $error) = run($method, $options, $post);
    check($status === 1 && $error === null && $json['status'] === 1 && $writes && $data['action'] === $action, "$method sukses $error " . json_encode($data));
    check($id === null || $data['id'] === $id, "$method nomor");
    foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($status, $data, $json, $error) = run($method, $options + array('fail' => $fail), $post);
        check($status === 0 && $error === null && $json['status'] === 0 && $data['reason'] === $reason, "$method $fail $error " . json_encode($data));
        check($fail !== 'begin' || !$writes, "$method tidak menulis bila begin gagal");
    }
    list(, , $json, $error) = run($method, $options + array('writer_exception' => true), $post);
    check($error === null && $json['status'] === 1, "$method tahan writer gagal");
}

// Izin: tanpa izin tidak ada baca/tulis; izin yang tepat cukup.
$allowed = array(
    'index' => array('Assets.View'), 'data_side' => array('Assets.View'), 'modal_view' => array('Assets.View'),
    'list_center' => array('Assets.View', 'Assets.Add', 'Assets.Manage'), 'add' => array('Assets.Add', 'Assets.Manage'),
    'edit' => PR_VIEWS, 'view' => PR_VIEWS, 'edited' => array('Assets.Manage'), 'move_asset' => array('Assets.Manage'), 'delete_asset' => array('Assets.Delete'),
);
foreach ($allowed as $method => $permissions) {
    $post = isset($writers[$method]) && $method !== 'add' ? $move : array();
    $others = array_values(array_diff(array_merge(ASSET, PR_VIEWS), $permissions));
    list($status, $data, , $error) = run($method, array('perms' => $others), $post);
    check($status === 0 && $error === 'denied' && !$writes && !$sql && $data['reason'] === 'permission_denied', "$method tanpa izin: $error");
    foreach ($permissions as $permission) {
        list($status, , , $error) = run($method, array('perms' => array($permission), 'segments' => array(3 => '5', 4 => '1')), $post);
        check($status === 1 && $error === null, "$method dengan $permission: $error");
    }
}
list($status, $data, , $error) = run('add', array('perms' => array('Assets.Manage')), $add);
check($error === 'denied' && !$writes && $data['reason'] === 'permission_denied', 'simpan add butuh Assets.Add');

// Injeksi: nilai dari URL/POST tidak masuk mentah ke SQL.
$evil = "1' OR '1'='1";
foreach (array('modal_view', 'list_center') as $method) {
    run($method, array('segments' => array(3 => $evil, 4 => '1')));
    check($sql && strpos($sql[0][0], $evil) === false && in_array($evil, $sql[0][1], true), "$method memakai binding");
}
foreach (array('branch', 'category', 'category_pajak') as $field) {
    foreach (array($evil, '../x', array('x')) as $bad) {
        list($status, $data, $json, $error) = run('add', array(), array($field => $bad) + $add);
        check($status === 0 && $error === null && $json['status'] === 0 && !$writes && !$sql && $data['reason'] === 'invalid_input', "add menolak $field $error");
    }
}

echo "PASS Fase 9 batch 4: $cases pemeriksaan\n";
