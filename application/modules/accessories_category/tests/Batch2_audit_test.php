<?php
// Audit Trail Fase 12 batch 2: accessories_category (3 endpoint).
// Controller dan recorder asli; DB, auth, loader, dan template dimock.
// AUDIT_SRC (opsional) menunjuk folder modules lain, dipakai untuk membuktikan RED terhadap kode lama.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('FCPATH', dirname(__DIR__, 4) . '/');
$scenario = $events = $sql = $trace = $written = array(); $cases = 0;
set_error_handler(function ($s, $m, $f, $l) { if (error_reporting() & $s) throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { $GLOBALS['cases']++; if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($l, $m) {}
function audit_log($message, $status = null, $context = array())
{
    $GLOBALS['trace'][] = 'audit';
    $GLOBALS['events'][] = array('message' => $message, 'status' => $status, 'context' => $context);
    if (!empty($GLOBALS['scenario']['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($GLOBALS['scenario']['writer_failure']);
}
function history($m) { $GLOBALS['trace'][] = 'history'; $GLOBALS['ci']->module_audit_recorder->defer($m); }
function has_permission($p) { return in_array($p, $GLOBALS['scenario']['perms'], true); }
function html_escape($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
class Denied extends RuntimeException {}
class NotFound extends RuntimeException {}
function show_error($m, $code = 500) { throw new NotFound((string) $code); }
class Auth { function restrict($p) { if (!has_permission($p)) throw new Denied($p); } function user_id() { return 7; } }
class Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row() { return $this->rows ? (object) $this->rows[0] : null; }
    function result() { return array_map(function ($r) { return (object) $r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function num_rows() { return count($this->rows); }
}
class Db
{
    private $where = array();
    private function check() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); }
    function __call($n, $a) { if ($n === 'where') $this->where = $a; return $this; }
    function get_where($t, $w = array())
    {
        $this->check(); $GLOBALS['sql'][] = array('get_where ' . $t . ' ' . json_encode($w), array());
        return new Result(in_array($t, $GLOBALS['scenario']['missing'], true) ? array() : ($GLOBALS['scenario']['tables'][$t] ?? array()));
    }
    function insert($t, $d)
    {
        $GLOBALS['trace'][] = 'insert:' . $t; $GLOBALS['written'] = $d;
        if (!empty($GLOBALS['scenario']['insert_exception'])) throw new RuntimeException('PRIVATE');
        return empty($GLOBALS['scenario']['insert_fail']);
    }
    function update($t, $d)
    {
        $GLOBALS['trace'][] = 'update:' . $t; $GLOBALS['written'] = $d + array('_where' => $this->where);
        if (!empty($GLOBALS['scenario']['insert_exception'])) throw new RuntimeException('PRIVATE');
        return empty($GLOBALS['scenario']['insert_fail']);
    }
    function trans_begin() { $this->check(); $GLOBALS['trace'][] = 'begin'; return true; }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { if (!empty($GLOBALS['scenario']['commit_fail'])) return false; $GLOBALS['trace'][] = 'commit'; return true; }
    function trans_rollback() { $GLOBALS['trace'][] = 'rollback'; return true; }
}
class Loader { function library() {} function model() {} }
class Input { function post($k = null) { return $k === null ? ($_POST ?: false) : ($_POST[$k] ?? null); } }
class Session { function userdata($k = null) { return array('username' => 'tester', 'id_user' => 7); } }
class Tpl { function title($t) {} function page_icon($t) {} function set($k, $v = null) {} function render($v, $d = array()) { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); echo '<p>view</p>'; } }
class Cat_model { function get_data($w) { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); return $GLOBALS['scenario']['tables']['accessories_category']; } }
#[\AllowDynamicProperties]
class Admin_Controller {}

$base = getenv('AUDIT_SRC') ?: dirname(__DIR__, 2);
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require $base . '/accessories_category/controllers/Accessories_category.php';

$V = 'Category_Stok.View'; $A = 'Category_Stok.Add'; $M = 'Category_Stok.Manage'; $D = 'Category_Stok.Delete';
$all = array($V, $A, $M, $D); $CLS = 'Accessories_category'; $MOD = 'accessories_category'; $TABLE = 'accessories_category';
$goodPost = array('id' => '', 'nm_category' => 'Alat Tulis PRIVATE', 'description' => 'Deskripsi');
$editPost = array('id' => '2') + $goodPost;

function run($class, $module, $method, $options = array(), $post = array(), $segments = array(), $args = array())
{
    global $scenario, $events;
    $scenario = $options + array(
        'perms' => array('Category_Stok.View', 'Category_Stok.Add', 'Category_Stok.Manage', 'Category_Stok.Delete'), 'missing' => array(),
        'tables' => array('accessories_category' => array(array('id' => 2, 'nm_category' => 'PRIVATE kategori', 'description' => 'd', 'deleted_date' => null))),
    );
    $events = $GLOBALS['sql'] = $GLOBALS['trace'] = $GLOBALS['written'] = array(); $_POST = $post;
    $c = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    foreach (array('id_user' => 7, 'datetime' => '2026-12-19 10:00:00') as $k => $v) { if (property_exists($class, $k)) { $p = new ReflectionProperty($class, $k); $p->setAccessible(true); $p->setValue($c, $v); } else { $c->$k = $v; } }
    $c->db = new Db; $c->auth = new Auth; $c->input = new Input; $c->session = new Session; $c->load = new Loader; $c->template = new Tpl;
    $c->accessories_category_model = new Cat_model;
    $c->module_audit_recorder = new Module_audit_recorder;

    ob_start(); ob_start(); $error = null;
    try { $c->$method(...$args); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > 1) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . " $error " . json_encode($options) . " out=" . $out);
    check($events[0]['context']['module'] === $module && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], $error, $out);
}
ob_start();

$endpoints = array(
    'index' => array('index', array($V), array(), array(), array()),
    'add (form baru)' => array('add', array($A), array(), array(), array()),
    'add (form edit)' => array('add', array($M), array(), array(), array('2')),
    'add (simpan baru)' => array('add', array($A), $goodPost, array(), array()),
    'add (simpan edit)' => array('add', array($M), $editPost, array(), array()),
    'delete' => array('delete', array($D), array('id' => '2'), array(), array()),
);

foreach ($endpoints as $name => list($method, $allowed, $post, $seg, $args)) {
    list($status, $data, $error) = run($CLS, $MOD, $method, array('perms' => array_values(array_diff($all, $allowed))), $post, $seg, $args);
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied' && !array_intersect($trace, array('begin', 'insert:' . $TABLE, 'update:' . $TABLE)), "$name tanpa izin: $error");
    foreach ($allowed as $permission) {
        list($status, $data, $error) = run($CLS, $MOD, $method, array('perms' => array($permission)), $post, $seg, $args);
        check($status === 1 && $error === null && $data['outcome'] === 'success', "$name dengan $permission: $error " . json_encode($data));
    }
    foreach (array_diff($all, $allowed) as $permission) {
        list($status, , $error) = run($CLS, $MOD, $method, array('perms' => array($permission)), $post, $seg, $args);
        check($status === 0 && $error === 'denied', "$name dengan izin salah $permission: $error");
    }
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list($status, , $error, $out) = run($CLS, $MOD, $method, array($writer => true), $post, $seg, $args);
        check($error === null, "$name tahan $writer: $error");
        if ($method !== 'get_detail' && $post) check(json_decode($out, true)['status'] === 1 && in_array('commit', $trace, true), "$name $writer: tulis tetap berhasil");
    }
    list($status, $data, $error) = run($CLS, $MOD, $method, array('exception' => true), $post, $seg, $args);
    check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE', "$name exception: $status $error");
}

// ---- simpan: urutan, nilai, dan kontrak ----
list($status, $data, $error, $out) = run($CLS, $MOD, 'add', array(), $goodPost);
check($status === 1 && json_decode($out, true) === array('pesan' => 'Success process data!', 'status' => 1) && $data['action'] === 'insert' && !isset($data['id']), "baru: $out " . json_encode($data));
check($trace === array('begin', 'insert:accessories_category', 'commit', 'history', 'audit') && $written['created_by'] === 7 && $written['nm_category'] === 'Alat Tulis PRIVATE' && !isset($written['updated_by']), 'baru urutan: ' . implode(',', $trace));
check(strpos(json_encode($data), 'Alat') === false, 'metadata tanpa nama kategori');
list($status, $data, , $out) = run($CLS, $MOD, 'add', array(), $editPost);
check($status === 1 && $data['action'] === 'update' && $data['id'] === '2' && $trace === array('begin', 'update:accessories_category', 'commit', 'history', 'audit') && $written['_where'] === array('id', 2) && $written['updated_by'] === 7, 'edit: ' . implode(',', $trace));
// Izin ditentukan oleh id di body: Add saja tidak boleh mengedit, Manage saja tidak boleh menambah.
list($status, $data, $error) = run($CLS, $MOD, 'add', array('perms' => array($A)), $editPost);
check($status === 0 && $error === 'denied' && !array_intersect($trace, array('begin', 'update:accessories_category')), 'Add saja tidak bisa edit lewat POST');
list($status, $data, $error) = run($CLS, $MOD, 'add', array('perms' => array($M)), $goodPost);
check($status === 0 && $error === 'denied' && !array_intersect($trace, array('begin', 'insert:accessories_category')), 'Manage saja tidak bisa menambah');
foreach (array(array('commit_fail', 'commit_failed'), array('status_fail', 'commit_failed'), array('insert_fail', 'write_failed')) as list($flag, $reason)) {
    foreach (array($goodPost, $editPost) as $p) {
        list($status, $data, $error, $out) = run($CLS, $MOD, 'add', array($flag => true), $p);
        check($status === 0 && $data['reason'] === $reason && json_decode($out, true) === array('pesan' => 'Failed process data!', 'status' => 0) && in_array('rollback', $trace, true) && !in_array('history', $trace, true), "simpan $flag: " . implode(',', $trace));
    }
}
list($status, $data, $error) = run($CLS, $MOD, 'add', array('insert_exception' => true), $goodPost);
check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE' && in_array('rollback', $trace, true) && !in_array('commit', $trace, true) && !in_array('history', $trace, true), 'simpan exception rollback');
$bad = array(
    'id injeksi' => array('id' => "2' OR '1'='1"), 'id array' => array('id' => array('2')),
    'nama kosong' => array('nm_category' => '   '), 'nama array' => array('nm_category' => array('x')),
    'nama panjang' => array('nm_category' => str_repeat('x', 101)),
    'deskripsi array' => array('description' => array('x')), 'deskripsi panjang' => array('description' => str_repeat('x', 5001)),
);
foreach ($bad as $label => $override) {
    list($status, $data, $error, $out) = run($CLS, $MOD, 'add', array(), $override + $goodPost);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !array_intersect($trace, array('begin', 'insert:accessories_category', 'update:accessories_category', 'history')), "tolak $label: " . json_encode($data));
}
list($status, $data, $error, $out) = run($CLS, $MOD, 'add', array('missing' => array('accessories_category')), $editPost);
check($status === 0 && $data['reason'] === 'not_found' && !array_intersect($trace, array('begin', 'update:accessories_category')), 'edit kategori tidak ada');
list($status) = run($CLS, $MOD, 'add', array('missing' => array('accessories_category')), $goodPost);
check($status === 1, 'tambah baru tidak butuh kategori lama');
// ---- form ----
list($status, $data, $error) = run($CLS, $MOD, 'add', array(), array(), array(), array("2' OR '1"));
check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, "form injeksi: $error");
list($status, $data, $error) = run($CLS, $MOD, 'add', array('missing' => array('accessories_category')), array(), array(), array('2'));
check($status === 0 && $error === '404' && $data['reason'] === 'not_found', "form tidak ada: $error");
list($status, $data) = run($CLS, $MOD, 'add', array(), array(), array(), array('2'));
check($status === 1 && $data['id'] === '2' && strpos($sql[0][0], '"id":2') !== false, 'form edit id integer');
// ---- delete ----
list($status, $data, , $out) = run($CLS, $MOD, 'delete', array(), array('id' => '2'));
check($status === 1 && json_decode($out, true) === array('pesan' => 'Success process data!', 'status' => 1) && $data['action'] === 'delete' && $trace === array('begin', 'update:accessories_category', 'commit', 'history', 'audit') && $written['deleted_by'] === 7 && $written['_where'] === array('id', 2), 'delete: ' . implode(',', $trace));
foreach (array(array('commit_fail', 'commit_failed'), array('status_fail', 'commit_failed'), array('insert_fail', 'write_failed')) as list($flag, $reason)) {
    list($status, $data, , $out) = run($CLS, $MOD, 'delete', array($flag => true), array('id' => '2'));
    check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && in_array('rollback', $trace, true) && !in_array('history', $trace, true), "delete $flag");
}
foreach (array(array(), array('id' => ''), array('id' => "2' OR '1'='1"), array('id' => array('2')), array('id' => '0x1')) as $p) {
    list($status, $data, , $out) = run($CLS, $MOD, 'delete', array(), $p);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !array_intersect($trace, array('begin', 'update:accessories_category')), 'delete tolak ' . json_encode($p));
}
list($status, $data) = run($CLS, $MOD, 'delete', array('missing' => array('accessories_category')), array('id' => '2'));
check($status === 0 && $data['reason'] === 'not_found' && !array_intersect($trace, array('begin', 'update:accessories_category')), 'delete kategori tidak ada / sudah dihapus');
list($status, $data) = run($CLS, $MOD, 'delete', array('insert_exception' => true), array('id' => '2'));
check($status === 0 && $data['reason'] === 'exception' && in_array('rollback', $trace, true) && !in_array('history', $trace, true), 'delete exception rollback');
ob_end_clean();
echo "PASS accessories_category Batch2: $cases pemeriksaan\n";
