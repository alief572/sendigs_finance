<?php
// Audit Trail Fase 9 batch 2: non_rutin (7) dan closed_pr (2). Controller, model, dan recorder asli; DB dan auth fixture.
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array();
function &get_instance() { return $GLOBALS['ci']; }
function log_message($l, $m) {}
function audit_log($message, $status = null, $context = array())
{
    $GLOBALS['events'][] = array('message' => $message, 'status' => $status, 'context' => $context);
    if (!empty($GLOBALS['scenario']['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($GLOBALS['scenario']['writer_failure']);
}
class OutputStub { function set_status_header($c) {} }
class SessionStub { public $userdata = array(); function userdata($k) { return array('username' => 'tester'); } }
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('DBACC', 'acc');
define('HRIS', 'hris');
chdir(dirname(__DIR__, 4));
$scenario = array(); $cases = 0; $writes = array(); $logs = array();
set_error_handler(function ($s, $m, $f, $l) { if (error_reporting() & $s) throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { $GLOBALS['cases']++; if (!$ok) throw new RuntimeException($message); }
function has_permission($p) { return $GLOBALS['scenario']['admin'] || in_array($p, $GLOBALS['scenario']['perms'], true); }
function html_escape($v) { return empty($v) ? $v : htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
function history($m) { $GLOBALS['logs'][] = $m; }
function base_url($p = '') { return '/' . $p; }
function site_url($p = '') { return '/' . $p; }
class Denied extends RuntimeException {}
function redirect($to) { throw new Denied('redirect ' . $to); }

class Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row() { return $this->rows ? (object)$this->rows[0] : null; }
    function row_array() { return $this->rows ? $this->rows[0] : null; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function num_rows() { return count($this->rows); }
}
class Db
{
    public $sql = array(); private $filter = array(); private $table = null;
    function __call($n, $a) { return $this; }
    function field_exists() { return true; }
    function escape_like_str($v) { return addslashes((string)$v); }
    function from($t) { $this->table = strpos($t, 'departments') === 0 ? 'departments' : $t; return $this; }
    function where_in($k, $v) { $this->filter[$k] = $v; return $this; }
    private function rows($table, $where)
    {
        $rows = $GLOBALS['scenario']['tables'][$table] ?? array();
        return new Result(array_values(array_filter($rows, function ($r) use ($where) {
            foreach ($where as $k => $v) {
                if (!array_key_exists($k, $r)) continue;
                if (is_array($v) ? !in_array($r[$k], $v) : $r[$k] != $v) return false;
            }
            return true;
        })));
    }
    function get_where($table, $where = array()) { return $this->rows($table, $where); }
    function get($table = null) { $table = $table ?: $this->table; $this->table = null; $w = $this->filter; $this->filter = array(); return $table ? $this->rows($table, $w) : new Result(array()); }
    function query($sql) { $this->sql[] = $sql; return new Result($GLOBALS['scenario']['tables']['query'] ?? array(array('maxP' => null))); }
    function trans_status() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_begin() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'begin'; }
    function trans_commit() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'commit'; }
    function update($t, $d, $w = null) { $GLOBALS['writes'][] = array('update', $t, $d, $w); return true; }
    function update_batch($t, $d) { $GLOBALS['writes'][] = array('update_batch', $t, $d); return true; }
    function insert($t, $d) { $GLOBALS['writes'][] = array('insert', $t, $d); return true; }
    function insert_batch($t, $d) { $GLOBALS['writes'][] = array('insert_batch', $t, $d); return true; }
    function delete($t, $w = null) { $GLOBALS['writes'][] = array('delete', $t, $w); return true; }
}
class Auth
{
    function user_id() { return $GLOBALS['scenario']['user']; }
    function user_name() { return 'tester'; }
    function is_admin() { return $GLOBALS['scenario']['admin']; }
    function restrict($p) { if (!has_permission($p)) throw new Denied('restrict ' . $p); }
}
class Input
{
    function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); }
    function get($k) { return $_GET[$k] ?? null; }
}
class Uri { function segment($n) { return $GLOBALS['scenario']['segments'][$n] ?? null; } }
class Template
{
    public $data = array(); public $view = null;
    function set($k, $v = null) { if (is_array($k)) $this->data += $k; else $this->data[$k] = $v; }
    function set_message($m) { $this->data['message'] = $m; }
    function render($v) { $this->view = $v; }
    function title($v = null) {}
    function page_icon($v) {}
    function load_view($v, $d) { return '<p>x</p>'; }
}
class Loader { function model() {} function library() {} function database() { return new Db(); } }
class Admin_Controller
{
    public $db, $auth, $input, $uri, $template, $load, $session, $master_model, $non_rutin_model;
    function __construct()
    {
        $this->db = new Db(); $this->auth = new Auth(); $this->input = new Input(); $this->uri = new Uri();
        $this->template = new Template(); $this->load = new Loader(); $this->session = new SessionStub();
        $GLOBALS['ci'] = $this;
        $this->non_rutin_model = new Non_rutin_model();
        $this->output = new OutputStub(); $this->closed_pr_model = null;
    }
}
class BF_Model
{
    public $db, $auth;
    public $load; function __construct() { $this->db = $GLOBALS["ci"]->db; $this->auth = $GLOBALS["ci"]->auth; $this->load = $GLOBALS["ci"]->load; }
}
require 'application/modules/non_rutin/models/Non_rutin_model.php';
require 'application/modules/non_rutin/controllers/Non_rutin.php';

function header_row($extra = array())
{
    return $extra + array('no_pengajuan' => 'PLN1', 'created_by' => 10, 'close_pr' => null, 'rejected' => null, 'no_pr' => null,
        'app_1' => null, 'app_2' => null, 'app_3' => null, 'app_1_by' => null, 'app_2_by' => null, 'document' => '["a.pdf"]');
}
function scenario($extra = array(), $header = array(), $tables = array())
{
    $GLOBALS['writes'] = $GLOBALS['logs'] = array();
    $GLOBALS['scenario'] = $extra + array('user' => 10, 'admin' => false, 'perms' => array(), 'segments' => array());
    $GLOBALS['scenario']['tables'] = $tables + array(
        'rutin_non_planning_header' => array(header_row($header)),
        'rutin_non_planning_detail' => array(array('id' => 5, 'no_pengajuan' => 'PLN1')),
    );
    $_POST = $_GET = $_REQUEST = $_FILES = array();
}
function run($method, $post = array())
{
    $_POST = $post;
    $c = new Non_rutin();
    ob_start();
    try { $c->$method(); $denied = null; } catch (Denied $e) { $denied = $e->getMessage(); }
    $out = ob_get_clean();
    return array('denied' => $denied, 'json' => json_decode($out, true), 'out' => $out, 'c' => $c);
}
require 'application/libraries/Module_audit_recorder.php';
require 'application/modules/closed_pr/controllers/Closed_pr.php';

function audit($class, $method, $options = array(), $post = array(), $segments = array(), $tables = array())
{
    scenario($options + array('segments' => $segments), $options['header'] ?? array(), $tables);
    $GLOBALS['events'] = array();
    $_POST = $post;
    $_GET = array('draw' => '1', 'start' => '0', 'length' => '10', 'search' => array('value' => ''), 'order' => array(), 'columns' => array());
    $c = new $class();
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $c->$method(); } catch (Denied $e) { $error = 'denied'; } catch (Throwable $e) { $error = get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(); }
    $out = ''; while (ob_get_level() > 0) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($GLOBALS['events']) === 1, "$method: satu event, dapat " . count($GLOBALS['events']) . ' ' . $error);
    $event = $GLOBALS['events'][0];
    check($event['context']['module'] === strtolower($class) && $event['context']['methode'] === $method, "$method: identitas");
    check(strpos(json_encode($event['context']), 'PRIVATE') === false && strpos($event['message'], 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($event, $out, $error, $event['context']['data'] ?? array());
}
$admin = array('admin' => true);
$editor = array('perms' => array('PR_Departemen.Add', 'PR_Departemen.Delete'));
$item = array('id' => 5, 'nm_barang' => 'PRIVATE', 'spec' => 'PRIVATE', 'qty' => '2', 'satuan' => '1', 'coa' => '1-1', 'harga' => '1000', 'keterangan' => 'PRIVATE');

// Halaman dan data baca.
$reads = array(
    array('Non_rutin', 'approval_management', array(), array()),
    array('Non_rutin', 'app_pr_dept_finance', array(), array()),
    array('Non_rutin', 'get_data_non_rutin', array(), array()),
    array('Non_rutin', 'close_pr_modal', array('no_pengajuan' => 'PLN1'), array()),
    array('Closed_pr', 'index', array(), array('query' => array())),
    array('Closed_pr', 'view_barang_pr', array('kategori_pr' => 'PR Department', 'id_pr' => 'PLN1', 'no_pr' => 'PRN1'), array()),
);
foreach ($reads as $r) {
    list($class, $method, $post, $tables) = $r;
    list($event, , $error) = audit($class, $method, $admin, $post, array(), $tables);
    check($error === null && $event['status'] === 1, "$method sukses $error " . $event['message']);
    list($event, , $error, $data) = audit($class, $method, array('user' => 20), $post, array(), $tables);
    check($event['status'] === 0 && $data['reason'] === 'permission_denied', "$method ditolak: $error " . json_encode($data));
    list(, , $error) = audit($class, $method, $admin + array('writer_exception' => true), $post, array(), $tables);
    check($error === null, "$method tahan writer gagal");
}
foreach (array(array('id_pr' => ''), array('kategori_pr' => array('x')), array('id_pr' => "a' OR '1")) as $bad) {
    list($event, , , $data) = audit('Closed_pr', 'view_barang_pr', $admin, $bad + array('kategori_pr' => 'PR Department', 'id_pr' => 'PLN1', 'no_pr' => 'PRN1'));
    check($event['status'] === 0 && $data['reason'] === 'invalid_input', 'view_barang_pr menolak input');
}
// Penulis.
foreach (array('edit_detail' => $item, 'close_pr' => array('no_pengajuan' => 'PLN1', 'close_pr_reason' => 'PRIVATE')) as $method => $post) {
    list($event, $out, $error, $data) = audit('Non_rutin', $method, $editor, $post);
    check($error === null && json_decode($out, true)['status'] == 1 && $event['status'] === 1 && $data['id'] === 'PLN1' && $GLOBALS['writes'], "$method sukses $error $out " . json_encode($data));
    foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($event, $out, $error, $data) = audit('Non_rutin', $method, $editor + array('fail' => $fail), $post);
        check($error === null && json_decode($out, true)['status'] === 0 && $event['status'] === 0 && $data['reason'] === $reason, "$method $fail $error " . json_encode($data));
    }
    list($event, $out, , $data) = audit('Non_rutin', $method, array(), $post);
    check(json_decode($out, true)['status'] === 0 && $data['reason'] === 'permission_denied' && !$GLOBALS['writes'], "$method tanpa izin");
}
// Cetak: PDF tetap dikirim, penolakan tercatat.
list($event, $out, $error) = audit('Non_rutin', 'print_pengajuan_non_rutin', $admin, array(), array(3 => 'PLN1'), array('query' => array()));
check($error === null && $event['status'] === 1 && strpos($out, '%PDF') === 0, 'cetak PDF ' . $error . ' ' . substr($out, 0, 80));
list($event, , $error, $data) = audit('Non_rutin', 'print_pengajuan_non_rutin', array('user' => 20), array(), array(3 => 'PLN1'));
check($error === 'denied' && $data['reason'] === 'permission_denied', 'cetak ditolak');

echo "PASS Fase 9 batch 2: $cases pemeriksaan\n";
