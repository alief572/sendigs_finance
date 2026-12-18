<?php
// Audit Trail Fase 9 batch 5: pr_asset kategori dan halaman PR/approval (10 endpoint). Controller dan recorder asli; DB, model, loader fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('DBACC', 'acc');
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
function getAcccesmenu($c) { return array('read' => $GLOBALS['scenario']['legacy'] ?? '1', 'create' => $GLOBALS['scenario']['legacy'] ?? '1'); }
function site_url($p = '') { return '/' . $p; }
class Denied extends RuntimeException {}
function redirect($to) { throw new Denied('redirect ' . $to); }
class Auth { function restrict($p) { if (!has_permission($p)) throw new Denied($p); } }
const PR_VIEWS = array('PR_Asset.View', 'Approval_PR_Asset_Head.View', 'Approval_PR_Asset_Cost_Control.View', 'Approval_PR_Asset_Management.View');
const ASSET = array('Assets.View', 'Assets.Add', 'Assets.Manage', 'Assets.Delete');
class Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row() { return $this->rows ? (object)$this->rows[0] : null; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
}
class Db
{
    function __call($n, $a) { return $this; }
    private function check() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); }
    function query($sql, $bind = array()) { $GLOBALS['sql'][] = array($sql, $bind); $this->check(); return new Result(empty($GLOBALS['scenario']['missing']) ? array(array('jangka_waktu' => '4')) : array()); }
    function trans_begin() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'begin'; }
    function trans_status() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'commit'; }
    function trans_rollback() { return true; }
    function insert($t, $d) { $GLOBALS['writes'][] = $t; return true; }
    function update($t, $d) { $GLOBALS['writes'][] = $t; return true; }
}
class Loader { function library() {} function view($v, $d = array()) { echo '<p>view</p>'; } }
class Input { function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); } }
class Uri { function segment($i) { return $GLOBALS['scenario']['segments'][$i] ?? null; } }
class Session { public $userdata = array('ORI_User' => array('username' => 'tester')); function userdata($k) { return array('username' => 'tester', 'id_user' => 7); } function set_flashdata($k, $v) {} }
class Model
{
    private function check() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); }
    function get_json_category() { $this->check(); echo '{"data":[]}'; }
    function get_data_json_pr_asset() { $this->check(); echo '{"data":[]}'; }
    function pr() { $this->check(); echo '<p>pr</p>'; }
    function approval_head() { $this->check(); echo '<p>head</p>'; }
    function approval_cost_control() { $this->check(); echo '<p>cc</p>'; }
    function approval_management() { $this->check(); echo '<p>mgt</p>'; }
}
class MasterModel { function getArray() { return array(); } }
#[\AllowDynamicProperties]
class Admin_Controller {}
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require dirname(__DIR__) . '/controllers/Pr_asset.php';

function run($method, $options = array(), $post = array())
{
    global $scenario, $events, $writes;
    $scenario = $options + array('perms' => array_merge(ASSET, PR_VIEWS), 'segments' => array(3 => '5', 4 => '1'));
    $events = $writes = $GLOBALS['sql'] = array(); $_POST = $post;
    $c = (new ReflectionClass('Pr_asset'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $h = new ReflectionProperty($c, 'hris'); $h->setValue($c, new Db);
    $c->db = new Db; $c->load = new Loader; $c->input = new Input; $c->uri = new Uri; $c->session = new Session; $c->auth = new Auth;
    $c->template = new class { function set($d) {} function render($v) { echo '<p>view</p>'; } };
    $c->Pr_asset_model = new Model; $c->master_model = new MasterModel;
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $c->$method(); } catch (Denied $e) { $error = 'denied'; } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ob_get_clean();
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . ' ' . $error);
    check($events[0]['context']['module'] === 'pr_asset' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], json_decode($out, true), $error, $out);
}

$cat = array('id' => '', 'nm_category' => 'PRIVATE', 'status' => 'Y');
$catEdit = array('id' => '4') + $cat;
$allowed = array(
    'get_jangka_waktu' => array('Assets.View', 'Assets.Add', 'Assets.Manage'), 'category' => array('Assets.View'),
    'data_side_category' => array('Assets.View'), 'add_category' => array('Assets.Add', 'Assets.Manage'),
    'hapus_category' => array('Assets.Delete'), 'pr' => array('PR_Asset.View'), 'server_side_pr_asset' => PR_VIEWS,
    'approval_head' => array('Approval_PR_Asset_Head.View'), 'approval_cost_control' => array('Approval_PR_Asset_Cost_Control.View'),
    'approval_management' => array('Approval_PR_Asset_Management.View'),
);

// Halaman dan data baca.
foreach (array('get_jangka_waktu', 'category', 'data_side_category', 'add_category', 'pr', 'server_side_pr_asset', 'approval_head', 'approval_cost_control', 'approval_management') as $method) {
    list($status, $data, , $error, $out) = run($method);
    check($status === 1 && $error === null && $data['outcome'] === 'success' && $out !== '', "$method sukses $error " . json_encode($data));
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list(, , , $error) = run($method, array($writer => true));
        check($error === null, "$method tahan $writer $error");
    }
    list($status, $data, , $error) = run($method, array('exception' => true));
    if ($method === 'approval_head' || $method === 'approval_cost_control' || $method === 'approval_management' || $method === 'pr' || $method === 'server_side_pr_asset' || $method === 'data_side_category' || $method === 'get_jangka_waktu') {
        check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE', "$method exception diteruskan: $error");
    }
}
list($status, $data, $json) = run('get_jangka_waktu', array('missing' => true));
check($status === 0 && $data['reason'] === 'not_found', 'jangka waktu tidak ada');
foreach (array('category' => 'read', 'add_category' => 'create') as $method => $field) {
    list($status, $data, , $error) = run($method, array('legacy' => '0'));
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied', "$method ditolak menu lama");
}

// Izin.
foreach ($allowed as $method => $permissions) {
    $post = $method === 'hapus_category' ? array() : array();
    $others = array_values(array_diff(array_merge(ASSET, PR_VIEWS), $permissions));
    list($status, $data, , $error) = run($method, array('perms' => $others), $post);
    check($status === 0 && $error === 'denied' && !$writes && $data['reason'] === 'permission_denied', "$method tanpa izin: $error");
    foreach ($permissions as $permission) {
        list($status, , , $error) = run($method, array('perms' => array($permission)), $post);
        check($status === 1 && $error === null, "$method dengan $permission: $error");
    }
}
list($status, $data, , $error) = run('add_category', array('perms' => array('Assets.Manage')), $cat);
check($error === 'denied' && !$writes && $data['reason'] === 'permission_denied', 'simpan kategori baru butuh Assets.Add');
list($status, $data, , $error) = run('add_category', array('perms' => array('Assets.Add')), $catEdit);
check($error === 'denied' && !$writes, 'ubah kategori butuh Assets.Manage');

// Penulis: sukses hanya setelah commit.
$writers = array(
    'add_category:create' => array('add_category', $cat, 'create', 2), 'add_category:update' => array('add_category', $catEdit, 'update', 2),
    'hapus_category' => array('hapus_category', array(), 'delete', 0),
);
foreach ($writers as $label => list($method, $post, $action, $failStatus)) {
    list($status, $data, $json, $error) = run($method, array(), $post);
    check($status === 1 && $error === null && $json['status'] === 1 && $writes && $data['action'] === $action, "$label sukses $error " . json_encode($data));
    foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($status, $data, $json, $error) = run($method, array('fail' => $fail), $post);
        check($status === 0 && $error === null && $json['status'] === $failStatus && $data['reason'] === $reason, "$label $fail $error " . json_encode($data));
        check($fail !== 'begin' || !$writes, "$label tidak menulis bila begin gagal");
    }
    list(, , $json, $error) = run($method, array('writer_exception' => true), $post);
    check($error === null && $json['status'] === 1, "$label tahan writer gagal");
}
foreach (array(array('nm_category' => array('x')), array('status' => array('x')), array('nm_category' => '')) as $bad) {
    list($status, $data, $json, $error) = run('add_category', array(), $bad + $cat);
    check($status === 0 && $json['status'] === 2 && !$writes && $data['reason'] === 'invalid_input', 'kategori tidak valid ' . json_encode($bad));
}

// Injeksi lewat URL.
$evil = "1' OR '1'='1";
foreach (array('get_jangka_waktu', 'add_category', 'hapus_category') as $method) {
    run($method, array('segments' => array(3 => $evil)));
    if ($method !== 'hapus_category') check($sql && strpos($sql[0][0], $evil) === false && in_array($evil, $sql[0][1], true), "$method memakai binding");
}

echo "PASS Fase 9 batch 5: $cases pemeriksaan\n";
