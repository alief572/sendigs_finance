<?php
// Audit Trail Fase 9 batch 6: pr_asset PR Asset, jurnal, dan unduhan (10 endpoint). Controller, model, dan recorder asli; DB, auth, loader fixture.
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
function getColsChar($n) { return 'A'; }
function get_valueDepresiasi() { return 0; }
function history($m) { $GLOBALS['ci']->module_audit_recorder->defer($m); }
function has_permission($p) { return in_array($p, $GLOBALS['scenario']['perms'], true); }
class Denied extends RuntimeException {}
class NotFound extends RuntimeException {}
function show_error($m, $code = 500) { throw new NotFound((string) $code); }
class Auth { function restrict($p) { if (!has_permission($p)) throw new Denied($p); } function user_id() { return 7; } }
const PR_VIEWS = array('PR_Asset.View', 'Approval_PR_Asset_Head.View', 'Approval_PR_Asset_Cost_Control.View', 'Approval_PR_Asset_Management.View');
const ASSET = array('Assets.View', 'Assets.Add', 'Assets.Manage', 'Assets.Delete');
const ALL = array('PR_Asset.View', 'PR_Asset.Add', 'Approval_PR_Asset_Head.View', 'Approval_PR_Asset_Cost_Control.View', 'Approval_PR_Asset_Management.View', 'Assets.View', 'Assets.Add', 'Assets.Manage', 'Assets.Delete');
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
        if (stripos($sql, 'MAX(no_pr)') !== false) return new Result(array(array('maxP' => null)));
        if (stripos($sql, 'FROM asset_planning') !== false) return new Result($GLOBALS['scenario']['tables']['asset_planning'] ?? array());
        if (stripos($sql, 'tran_pr_detail') !== false) return new Result($GLOBALS['scenario']['tables']['tran_pr_detail'] ?? array());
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
class Session { public $userdata = array('app_session' => array('username' => 'tester')); function userdata($k) { return array('username' => 'tester', 'id_user' => 7, 'kdcab' => '101'); } }
class Upload
{
    function initialize($c) {} function do_upload($f) { return !empty($GLOBALS['scenario']['upload_ok']); }
    function data() { return array('file_name' => 'x.pdf'); }
}
class BF_model { public $db, $auth, $input, $load, $upload, $template, $uri; }
class AssetModelStub { function getList($t) { return array(array('category' => 1, 'sisa_nilai' => 10, 'kdcab' => '101')); } }
class JurnalModelStub { function get_Nomor_Jurnal_Memorial($a, $b) { return 'JM1'; } function update_Nomor_Jurnal($a, $b) {} }
class AnyTemplate { function set($d) {} function render($v) { echo '<p>view</p>'; } }
#[\AllowDynamicProperties]
class Admin_Controller {}
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require dirname(__DIR__) . '/models/Pr_asset_model.php';
require dirname(__DIR__) . '/controllers/Pr_asset.php';
// PHPExcel/HTML2PDF tidak tersedia di fixture: kelas tiruan dibuat dari referensi di controller.
$source = file_get_contents(dirname(__DIR__) . '/controllers/Pr_asset.php');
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
    $scenario = $options + array('perms' => ALL, 'segments' => array(3 => 'PRA260001'), 'tables' => array(
        'tran_pr_header' => array(array_merge(array('no_pr' => 'PRA260001', 'created_by' => '7', 'category' => 'asset', 'dokumen_pendukung' => null, 'app_status_1' => null, 'app_status_2' => null, 'app_status_3' => null), $options['header'] ?? array())),
        'tran_pr_detail' => array(array('no_pr' => 'PRA260001')),
        'asset_planning' => array(array('no_coa' => '1', 'nm_coa' => 'x', 'nama_asset' => 'PRIVATE')),
        'asset' => array(), 'query' => array(),
    ));
    if (!empty($options['missing'])) $scenario['tables']['tran_pr_header'] = array();
    if (!empty($options['missing_plan'])) $scenario['tables']['asset_planning'] = array();
    $events = $writes = $GLOBALS['sql'] = array(); $_POST = $post;
    $c = (new ReflectionClass('Pr_asset'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $db = new Db; $auth = new Auth; $input = new Input; $upload = new Upload; $load = new Loader;
    $h = new ReflectionProperty($c, 'hris'); $h->setValue($c, $db);
    $c->db = $db; $c->load = $load; $c->input = $input; $c->uri = new Uri; $c->session = new Session; $c->auth = $auth; $c->upload = $upload;
    $c->template = new AnyTemplate; $c->master_model = null;
    $model = (new ReflectionClass('Pr_asset_model'))->newInstanceWithoutConstructor();
    $model->db = $db; $model->auth = $auth; $model->input = $input; $model->load = $load; $model->upload = $upload; $model->template = $c->template; $model->uri = $c->uri;
    $c->Pr_asset_model = $model;
    if (empty($options['no_models'])) { $c->Asset_model = new AssetModelStub; $c->Jurnal_model = new JurnalModelStub; }
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $c->$method(...$args); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > 0) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . ' ' . $error);
    check($events[0]['context']['module'] === 'pr_asset' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], json_decode($out, true), $error, $out);
}
ob_start(); ob_start();

$plan = array('code_plan' => 'PL1', 'qty_rev' => '2', 'nil_pr' => '1000', 'tgl_butuh' => '2026-12-31');
$file = array('id_pr' => 'PRA260001');
$approve = array('no_pr' => 'PRA260001', 'action' => 'Y', 'tipe_approve' => '1', 'reason' => 'PRIVATE');

// Izin.
$perm = array(
    'add_pr' => array(array('PR_Asset.Add'), $plan), 'upload_dokumen_pendukung' => array(array('PR_Asset.Add'), $file), 'server_side_add_pr_asset' => array(array('PR_Asset.Add'), array()),
    'reset_pr_asset' => array(array('PR_Asset.Add'), $file), 'print_pr_asset' => array(PR_VIEWS, array()), 'generate_asset_manual' => array(array('Assets.Manage'), array()),
    'modal_jurnal' => array(array('Assets.View'), array()), 'saved_jurnal' => array(array('Assets.Manage'), array()),
);
foreach ($perm as $method => list($permissions, $post)) {
    $others = array_values(array_diff(ALL, $permissions));
    list($status, $data, , $error) = run($method, array('perms' => $others), $post);
    check($status === 0 && $error === 'denied' && !$writes && $data['reason'] === 'permission_denied', "$method tanpa izin: $error");
}
foreach (array(1 => 'Approval_PR_Asset_Head.View', 2 => 'Approval_PR_Asset_Cost_Control.View', 3 => 'Approval_PR_Asset_Management.View') as $level => $permission) {
    list($status, $data, , $error) = run('approve_pr', array('perms' => array_values(array_diff(ALL, array($permission)))), array('tipe_approve' => (string) $level) + $approve);
    check($error === 'denied' && !$writes && $data['reason'] === 'permission_denied', "approve level $level tanpa izin");
    list($status, $data, $json, $error) = run('approve_pr', array('perms' => array($permission)), array('tipe_approve' => (string) $level) + $approve);
    check($status === 1 && $json['status'] === 1 && $writes && $data['level'] === (string) $level && $data['action'] === 'approve', "approve level $level sukses " . json_encode($data));
}
list($status, $data, $json, $error) = run('approve_pr', array(), array('tipe_approve' => "1_by = 1, x") + $approve);
check($status === 0 && $json['status'] === 0 && !$writes && $data['reason'] === 'invalid_input', 'level tidak valid ditolak');
foreach (array(array('action' => 'X'), array('no_pr' => array('x')), array('reason' => array('x')), array('no_pr' => 'NOPE')) as $bad) {
    list($status, $data, $json) = run('approve_pr', array(), $bad + $approve);
    check($status === 0 && !$writes && in_array($data['reason'], array('invalid_input', 'not_found'), true), 'approve input ' . json_encode($bad));
}
list($status, $data) = run('approve_pr', array(), array('action' => 'D') + $approve);
check($status === 1 && $data['action'] === 'reject', 'reject tercatat');

// Penulis: sukses hanya setelah commit.
$writers = array(
    'add_pr' => array($plan, array(), 'PRA'), 'upload_dokumen_pendukung' => array($file, array('upload_ok' => true), 'PRA260001'),
    'approve_pr' => array($approve, array(), 'PRA260001'), 'reset_pr_asset' => array($file, array(), 'PRA260001'),
    'generate_asset_manual' => array(array(), array(), null), 'saved_jurnal' => array(array('tgl_jurnal' => '2026-12'), array(), null),
);
foreach ($writers as $method => list($post, $options, $idPrefix)) {
    list($status, $data, $json, $error, $out) = run($method, $options, $post);
    check($status === 1 && $error === null && $writes, "$method sukses $error $out " . json_encode($data));
    check($idPrefix === null || strpos($data['id'] ?? '', $idPrefix) === 0, "$method nomor");
    foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($status, $data, $json, $error, $out) = run($method, $options + array('fail' => $fail), $post);
        check($status === 0 && $error === null && $data['reason'] === $reason, "$method $fail $error " . json_encode($data));
        check($fail !== 'begin' || !$writes, "$method tidak menulis bila begin gagal");
    }
    list(, , , $error) = run($method, $options + array('writer_exception' => true), $post);
    check($error === null, "$method tahan writer gagal");
}

// Input tidak sah dan data tidak ada.
foreach (array(array('code_plan' => array('x')), array('qty_rev' => 'abc'), array('tgl_butuh' => '31-12-2026'), array('nil_pr' => '')) as $bad) {
    list($status, $data, $json) = run('add_pr', array(), $bad + $plan);
    check($status === 0 && $json['status'] === 0 && !$writes && $data['reason'] === 'invalid_input', 'add_pr input ' . json_encode($bad));
}
list($status, $data) = run('add_pr', array('missing_plan' => true), $plan);
check($status === 0 && $data['reason'] === 'not_found' && !$writes, 'add_pr rencana tidak ada');
foreach (array('upload_dokumen_pendukung', 'reset_pr_asset') as $method) {
    foreach (array(array('missing' => true), array('header' => array('created_by' => '9')), array('header' => array('app_status_1' => 'Y'))) as $opt) {
        list($status, $data, $json) = run($method, $opt + array('upload_ok' => true), $file);
        check($status === 0 && $json['status'] === 0 && !$writes && $data['reason'] === 'invalid_input', "$method hanya PR draft milik sendiri " . json_encode($opt));
    }
    list($status, $data, $json) = run($method, array('upload_ok' => true), array('id_pr' => array('x')));
    check($status === 0 && !$writes, "$method id tidak valid");
}
list($status, $data, $json) = run('upload_dokumen_pendukung', array('header' => array('dokumen_pendukung' => 'sudah.pdf'), 'upload_ok' => true), $file);
check($status === 0 && !$writes, 'upload tidak menimpa dokumen yang ada');
list($status, $data, $json) = run('upload_dokumen_pendukung', array('upload_ok' => false), $file);
check($status === 0 && $json['status'] === 0 && $json['id_pr'] === 'PRA260001' && $data['reason'] === 'upload_failed' && $writes, 'upload gagal membatalkan PR dan melapor gagal');
list($status, $data, , $error) = run('saved_jurnal', array('no_models' => true), array());
check($status === 0 && $data['reason'] === 'exception', 'saved_jurnal tanpa model gagal tercatat');
list($status, $data) = run('saved_jurnal', array(), array('tgl_jurnal' => "2026-12' OR '1"));
check($status === 0 && $data['reason'] === 'invalid_input' && !$writes && !$sql, 'periode jurnal divalidasi');

// Baca, cetak, dan unduh.
$_REQUEST = array('draw' => '1', 'start' => '0', 'length' => '10', 'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc')));
list($status, $data, , $error) = run('server_side_add_pr_asset', array('missing_plan' => true), array());
check($status === 1 && $error === null, "data asset planning $error");
list($status, $data, , $error) = run('modal_jurnal');
check($status === 1 && $error === null, 'modal jurnal');
list($status, $data, , $error, $out) = run('print_pr_asset', array('tables' => array('tran_pr_header' => array(array('no_pr' => 'PRA260001')), 'tran_pr_detail' => array(), 'query' => array())));
check($status === 1 && $error === null, "cetak $error");
list($status, $data, , $error) = run('print_pr_asset', array('missing' => true));
check($status === 0 && $error === '404' && $data['reason'] === 'not_found', 'cetak data tidak ada');
$evil = "1' OR '1'='1";
run('print_pr_asset', array('segments' => array(3 => $evil)));
check($sql && strpos($sql[0][0], $evil) === false && in_array($evil, $sql[0][1], true), 'cetak memakai binding');
foreach (array(array('0', '0', '0'), array('3', '12', '2026')) as $args) {
    list($status, $data, , $error) = run('download_excel', array('tables' => array('query' => array(), 'tran_pr_header' => array(), 'tran_pr_detail' => array(), 'asset' => array())), array(), $args);
    check($status === 1 && $error === null, 'unduh excel ' . json_encode($args) . " $error");
}
foreach (array(array($evil, '1', '2026'), array('0', $evil, '2026'), array('0', '1', '2026; DROP'), array(null, null, null)) as $args) {
    list($status, $data, , $error) = run('download_excel', array(), array(), $args);
    check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, 'unduh excel parameter ' . json_encode($args));
}
list($status, $data, , $error) = run('download_excel', array('perms' => array()), array(), array('0', '0', '0'));
check($error === 'denied' && $data['reason'] === 'permission_denied', 'unduh excel tanpa izin');
while (ob_get_level() > 0) ob_end_clean();
echo "PASS Fase 9 batch 6: $cases pemeriksaan\n";
