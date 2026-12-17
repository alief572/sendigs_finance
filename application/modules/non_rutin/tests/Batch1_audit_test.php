<?php
// Audit Trail Fase 9 batch 1 (non_rutin). Controller, model, dan recorder asli; DB dan auth fixture.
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

function audit($method, $options = array(), $post = array(), $segments = array())
{
    // Daftar approval: hasil query kosong, bukan baris nomor urut.
    scenario($options + array('segments' => $segments), array(), strpos($method, 'server_side') === 0 ? array('query' => array()) : array());
    $GLOBALS['events'] = array();
    $_POST = $post;
    $_REQUEST = array('draw' => 1, 'start' => 0, 'length' => 10, 'search' => array('value' => 'PRIVATE'), 'order' => array(array('column' => 0, 'dir' => 'asc')));
    $c = new Non_rutin();
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $c->$method(); } catch (Denied $e) { $error = 'denied'; } catch (Throwable $e) { $error = get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getLine(); }
    $out = ob_get_clean(); $c->module_audit_recorder->finish_interrupted();
    check(count($GLOBALS['events']) === 1, "$method: satu event, dapat " . count($GLOBALS['events']) . ' ' . $error);
    $event = $GLOBALS['events'][0];
    check($event['context']['module'] === 'non_rutin' && $event['context']['methode'] === $method, "$method: identitas");
    check(strpos(json_encode($event['context']), 'PRIVATE') === false && strpos($event['message'], 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($event, json_decode($out, true), $error, $event['context']['data'] ?? array());
}
$all = array('admin' => true);
// Baca: method => segmen URL
foreach (array('index' => array(), 'server_side_non_rutin_approval_head' => array(), 'server_side_non_rutin_approval_cost_control' => array(),
    'server_side_non_rutin_approval_management' => array(), 'server_side_non_rutin_approval_finance' => array(), 'add' => array(), 'add_finance' => array(3 => 'PLN1', 4 => 'view'),
    'get_add' => array(3 => '2'), 'approval_head' => array(), 'approval_cost_control' => array()) as $method => $segments) {
    list($event, , $error) = audit($method, $all, array(), $segments);
    check($error === null && $event['status'] === 1, "$method sukses $error " . $event['message']);
    list($event, $json, $error, $data) = audit($method, array('user' => 20), array(), $segments);
    check(($method === 'get_add' ? $json['status'] === 0 : $error === 'denied') && $event['status'] === 0 && ($data['reason'] ?? '') === 'permission_denied', "$method ditolak tanpa izin: $error " . json_encode($data));
    check(!$GLOBALS['writes'], "$method tidak menulis");
    list(, , $error) = audit($method, $all + array('writer_exception' => true), array(), $segments);
    check($error === null, "$method tahan writer gagal");
}
// Simpan PR baru.
$item = array('nm_barang' => 'PRIVATE', 'spec' => 'PRIVATE', 'satuan' => '1', 'coa' => '1-1', 'qty' => '2', 'harga' => '1,000', 'keterangan' => 'PRIVATE', 'tanggal' => '2026-12-20');
$post = array('id' => '', 'tanda' => 'Add', 'approve' => '', 'tingkat_approval' => '', 'tingkat_pr' => '1', 'detail' => array(1 => $item));
list($event, $json, $error, $data) = audit('add', $all, $post);
check($error === null && $json['status'] == 1 && $event['status'] === 1 && $data['action'] === 'create' && strpos($data['id'], 'PLN') === 0, "add create $error " . json_encode(array($json, $data)));
foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
    list($event, $json, $error, $data) = audit('add', $all + array('fail' => $fail), $post);
    check($error === null && $json['status'] === 0 && $event['status'] === 0 && $data['reason'] === $reason, "add $fail $error " . json_encode($data));
}
list($event, $json, , $data) = audit('add', $all, array('detail' => array()) + $post);
check($json['status'] === 0 && $data['reason'] === 'rejected' && !$GLOBALS['writes'], 'add tanpa item');
list($event, $json, , $data) = audit('add', array(), $post);
check($json['status'] === 0 && $data['reason'] === 'permission_denied' && !$GLOBALS['writes'], 'add tanpa izin');
list($event, $json, , $data) = audit('add_finance', $all, $post);
check($json['status'] === 0 && $event['status'] === 0 && $data['reason'] === 'permission_denied' && !$GLOBALS['writes'], 'add_finance tidak menyimpan PR');

echo "PASS non_rutin batch 1: $cases pemeriksaan\n";
