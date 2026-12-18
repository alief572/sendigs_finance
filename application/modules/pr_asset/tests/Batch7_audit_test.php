<?php
// Audit Trail Fase 9 batch 7: pr_asset unduhan, jurnal ERP, depresiasi, COA asset, dan edit asset planning (10 endpoint). Controller, model, dan recorder asli; DB, auth, loader fixture.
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
function getAcccesmenu($c) { return array('read' => $GLOBALS['scenario']['legacy'] ?? '1', 'create' => $GLOBALS['scenario']['legacy'] ?? '1'); }
function site_url($p = '') { return '/' . $p; }
function redirect($to) { throw new Denied('redirect ' . $to); }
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
class Session { public $userdata = array('app_session' => array('username' => 'tester'), 'ORI_User' => array('username' => 'tester')); function set_flashdata($k, $v) {} function userdata($k) { return array('username' => 'tester', 'id_user' => 7, 'kdcab' => '101'); } }
class Upload
{
    function initialize($c) {} function do_upload($f) { return !empty($GLOBALS['scenario']['upload_ok']); }
    function data() { return array('file_name' => 'x.pdf'); }
}
class BF_model { public $db, $auth, $input, $load, $upload, $template, $uri; }
class AssetModelStub { function getList($t) { return array(array('category' => 1, 'sisa_nilai' => 10, 'kdcab' => '101')); } }
class JurnalModelStub { function get_Nomor_Jurnal_Memorial($a, $b) { return 'JM1'; } function update_Nomor_Jurnal($a, $b) {} }
class MasterModelStub { function getArray() { return array(); } }
class AllModelStub { function GetCoaCombo() { return array(); } }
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
    $c->template = new AnyTemplate; $c->master_model = new MasterModelStub; $c->All_model = new AllModelStub;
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
$_REQUEST = array('draw' => '1', 'start' => '0', 'length' => '10', 'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc')),
    'kdcab' => '101', 'tgl' => '0', 'kategori' => '0', 'bulan' => '0', 'tahun' => '0');
$empty = array('tables' => array('tran_pr_header' => array(), 'tran_pr_detail' => array(), 'asset_planning' => array(), 'asset' => array(), 'query' => array()));

// Izin.
$perm = array(
    'depreciation' => array('Assets.View', array()), 'data_side_depreciation' => array('Assets.View', array()),
    'asset_coa' => array('Assets.View', array()), 'data_side_asset_coa' => array('Assets.View', array()),
    'hapus_asset_coa' => array('Assets.Delete', array()), 'saved_jurnal_erp' => array('Assets.Manage', array()),
);
foreach ($perm as $method => list($permission, $post)) {
    list($status, $data, , $error) = run($method, array('perms' => array_values(array_diff(ALL, array($permission)))) + $empty, $post, array());
    check($status === 0 && $error === 'denied' && !$writes && $data['reason'] === 'permission_denied', "$method tanpa izin: $error");
}
foreach (array('download_excel_all', 'download_excel_all_default') as $method) {
    list($status, $data, , $error) = run($method, array('perms' => array_values(array_diff(ALL, array('Assets.View')))) + $empty, array(), array('0'));
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied', "$method tanpa izin");
}
$coaNew = array('id' => '', 'keterangan' => 'PRIVATE', 'coa' => '1', 'coa_kredit' => '2', 'status' => 'Y');
$coaEdit = array('id' => '3') + $coaNew;
list($status, $data, , $error) = run('add_asset_coa', array('perms' => array('Assets.Manage')) + $empty, $coaNew);
check($error === 'denied' && !$writes, 'COA baru butuh Assets.Add');
list($status, $data, , $error) = run('add_asset_coa', array('perms' => array('Assets.Add')) + $empty, $coaEdit);
check($error === 'denied' && !$writes, 'ubah COA butuh Assets.Manage');
list($status, $data, , $error) = run('add_asset_coa', array('perms' => array('Assets.View')) + $empty, array());
check($error === 'denied', 'form COA butuh Add atau Manage');
$edit = array('no_pr' => 'PRA260001', 'coa' => '1', 'coa_akum' => '2', 'nama_asset' => 'PRIVATE', 'id_dept' => '1', 'id_costcenter' => '1', 'tahun' => '2026', 'bulan' => '12', 'budget' => '1,000', 'qty' => '2', 'keterangan' => 'PRIVATE');
foreach (array('PR_Asset.Manage', 'PR_Asset.Add') as $permission) {
    list($status, $data, $json, $error) = run('edit_asset', array('perms' => array($permission)), $edit);
    check($status === 1 && $json['status'] === 1 && $writes && $data['id'] === 'PRA260001', "edit_asset dengan $permission: $error");
}
list($status, $data, , $error) = run('edit_asset', array('perms' => array('PR_Asset.View', 'Assets.Manage')), $edit);
check($error === 'denied' && !$writes && $data['reason'] === 'permission_denied', 'edit_asset butuh PR_Asset.Add atau Manage');

// Penulis: sukses hanya setelah commit.
$writers = array(
    'add_asset_coa:create' => array('add_asset_coa', $coaNew, array(), 'create', 2), 'add_asset_coa:update' => array('add_asset_coa', $coaEdit, array(), 'update', 2),
    'hapus_asset_coa' => array('hapus_asset_coa', array(), array('segments' => array(3 => '4')), 'delete', 0),
    'edit_asset' => array('edit_asset', $edit, array(), 'update', 0),
    'saved_jurnal_erp' => array('saved_jurnal_erp', array(), array('tables' => array('asset_jurnal_temp' => array(array('tanggal' => '2026-12-01', 'id_category' => 1, 'category' => 'x', 'no_perkiraan' => '1', 'keterangan' => 'x', 'debet' => 1, 'kredit' => 0, 'created_by' => 'tester')), 'query' => array(), 'tran_pr_header' => array(), 'tran_pr_detail' => array())), 'create', 0),
);
foreach ($writers as $label => list($method, $post, $options, $action, $failStatus)) {
    list($status, $data, $json, $error, $out) = run($method, $options, $post);
    check($status === 1 && $error === null && $json['status'] === 1 && $writes && ($data['action'] ?? null) === $action, "$label sukses $error $out " . json_encode($data));
    foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($status, $data, $json, $error) = run($method, $options + array('fail' => $fail), $post);
        check($status === 0 && $error === null && $json['status'] === $failStatus && $data['reason'] === $reason, "$label $fail $error " . json_encode($data));
        check($fail !== 'begin' || !$writes, "$label tidak menulis bila begin gagal");
    }
    list(, , $json, $error) = run($method, $options + array('writer_exception' => true), $post);
    check($error === null && $json['status'] === 1, "$label tahan writer gagal");
}
list($status, $data, $json) = run('saved_jurnal_erp', $empty, array());
check($status === 0 && $data['reason'] === 'not_found' && !$writes, 'jurnal ERP tanpa data');
foreach (array(array('keterangan' => array('x')), array('status' => array('x')), array('coa' => array('x'))) as $bad) {
    list($status, $data, $json) = run('add_asset_coa', array(), $bad + $coaNew);
    check($status === 0 && $json['status'] === 2 && !$writes && $data['reason'] === 'invalid_input', 'COA tidak valid ' . json_encode($bad));
}
foreach (array(array('no_pr' => ''), array('no_pr' => array('x')), array('qty' => array('x')), array('nama_asset' => array('x'))) as $bad) {
    list($status, $data, $json) = run('edit_asset', array(), $bad + $edit);
    check($status === 0 && $json['status'] === 0 && !$writes && $data['reason'] === 'invalid_input', 'edit_asset input ' . json_encode($bad));
}
list($status, $data, $json) = run('edit_asset', array('missing' => true), $edit);
check($status === 0 && !$writes && $data['reason'] === 'not_found', 'edit_asset PR tidak ada');

// Baca: sukses, exception, penolakan menu lama, injeksi.
foreach (array('depreciation', 'asset_coa', 'data_side_depreciation', 'data_side_asset_coa') as $method) {
    list($status, $data, , $error) = run($method, $empty);
    check($status === 1 && $error === null, "$method sukses $error");
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list(, , , $error) = run($method, array($writer => true) + $empty);
        check($error === null, "$method tahan $writer $error");
    }
    list($status, $data, , $error) = run($method, array('exception' => true) + $empty);
    if (strpos($method, 'data_side') === 0) check($status === 0 && $data['reason'] === 'exception', "$method exception diteruskan");
}
foreach (array('depreciation', 'asset_coa') as $method) {
    list($status, $data, , $error) = run($method, array('legacy' => '0') + $empty);
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied', "$method ditolak menu lama");
}
list($status, $data, , $error) = run('add_asset_coa', $empty, array());
check($status === 1 && $error === null, 'form COA ' . $error . json_encode($data));
list($status, $data, , $error) = run('add_asset_coa', array('legacy' => '0') + $empty, array());
check($status === 0 && $error === 'denied', 'form COA ditolak menu lama');
$evil = "1' OR '1'='1";
run('add_asset_coa', array('segments' => array(3 => $evil)) + $empty, array());
check($sql && strpos($sql[0][0], $evil) === false && in_array($evil, $sql[0][1], true), 'form COA memakai binding');
$base = $_REQUEST;
foreach (array(array('kdcab' => $evil), array('kategori' => $evil), array('bulan' => $evil), array('tahun' => $evil), array('tgl' => $evil),
    array('start' => $evil), array('length' => $evil), array('order' => array(array('column' => $evil, 'dir' => $evil))), array('order' => 'x')) as $bad) {
    $_REQUEST = array_replace($base, $bad);
    run('data_side_depreciation', $empty);
    $all = implode(' ; ', array_column($sql, 0));
    check($sql && !preg_match("/OR '1'='1|DROP|SLEEP/", $all), 'depresiasi injeksi lolos: ' . json_encode($bad));
    $_REQUEST = array_replace($base, $bad);
    run('data_side_asset_coa', $empty);
    check(!preg_match("/OR '1'='1|DROP|SLEEP/", implode(' ; ', array_column($sql, 0))), 'COA injeksi lolos: ' . json_encode($bad));
}
$_REQUEST = $base;
foreach (array('download_excel_all', 'download_excel_all_default') as $method) {
    foreach (array(array('0'), array('3')) as $args) {
        list($status, $data, , $error) = run($method, $empty, array(), $args);
        check($status === 1 && $error === null, "$method " . json_encode($args) . " $error");
    }
    foreach (array(array($evil), array(null), array('1;DROP')) as $args) {
        list($status, $data, , $error) = run($method, array(), array(), $args);
        check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, "$method parameter " . json_encode($args));
    }
}
while (ob_get_level() > 0) ob_end_clean();
echo "PASS Fase 9 batch 7: $cases pemeriksaan\n";
