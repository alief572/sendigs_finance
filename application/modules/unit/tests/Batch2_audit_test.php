<?php
// Audit Trail Fase 12 batch 2: unit dan unit_packing (8 endpoint).
// Kedua controller dan recorder asli; DB, auth, loader, dan template dimock.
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
require $base . '/unit/controllers/Unit.php';
require $base . '/unit_packing/controllers/Unit_packing.php';

function run($class, $module, $method, $options = array(), $post = array(), $segments = array(), $args = array())
{
    global $scenario, $events;
    $perm = ($module === 'unit') ? 'Master_Unit' : 'Master_Unit_Packing';
    $scenario = $options + array(
        'perms' => array($perm . '.View', $perm . '.Add', $perm . '.Manage', $perm . '.Delete'), 'missing' => array(),
        'tables' => array('ms_satuan' => array(array('id' => 5, 'code' => 'pcs', 'nama' => 'PRIVATE pieces', 'category' => ($module === 'unit' ? 'unit' : 'packing'), 'deleted' => 'N'))),
    );
    $events = $GLOBALS['sql'] = $GLOBALS['trace'] = $GLOBALS['written'] = array(); $_POST = $post;
    $c = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $c->db = new Db; $c->auth = new Auth; $c->input = new Input; $c->session = new Session; $c->load = new Loader; $c->template = new Tpl;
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

foreach (array(array('Unit', 'unit', 'Master_Unit', 'unit'), array('Unit_packing', 'unit_packing', 'Master_Unit_Packing', 'packing')) as list($CLS, $MOD, $P, $CAT)) {
$V = "$P.View"; $A = "$P.Add"; $M = "$P.Manage"; $D = "$P.Delete"; $all = array($V, $A, $M, $D); $TABLE = 'ms_satuan';
$goodPost = array('id' => '', 'code' => ' PCS ', 'nama' => ' Pieces PRIVATE ');
$editPost = array('id' => '5') + $goodPost;
$endpoints = array(
    'index' => array('index', array($V), array(), array(), array()),
    'add (form baru)' => array('add', array($A), array(), array(), array()),
    'add (form edit)' => array('add', array($M), array(), array(), array('5')),
    'add (simpan baru)' => array('add', array($A), $goodPost, array(), array()),
    'add (simpan edit)' => array('add', array($M), $editPost, array(), array()),
    'hapus' => array('hapus', array($D), array('id' => '5'), array(), array()),
    'get_detail' => array('get_detail', array($V), array('id' => '5'), array(), array()),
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

// ---- simpan ----
list($status, $data, $error, $out) = run($CLS, $MOD, 'add', array(), $goodPost);
check($status === 1 && json_decode($out, true) === array('pesan' => 'Process Success !', 'status' => 1) && $data['action'] === 'insert', "$MOD baru: $out");
check($trace === array('begin', 'insert:ms_satuan', 'commit', 'history', 'audit') && $written['code'] === 'pcs' && $written['nama'] === 'pieces private' && $written['category'] === $CAT && $written['created_by'] === 7, "$MOD baru urutan: " . implode(',', $trace) . json_encode($written));
check(strpos(json_encode($data), 'pieces') === false, "$MOD metadata tanpa nama");
list($status, $data) = run($CLS, $MOD, 'add', array(), $editPost);
check($status === 1 && $data['action'] === 'update' && $data['id'] === '5' && $trace === array('begin', 'update:ms_satuan', 'commit', 'history', 'audit') && $written['_where'] === array(array('id' => 5, 'category' => $CAT)) && $written['updated_by'] === 7, "$MOD edit: " . implode(',', $trace) . json_encode($written));
list($status, $data, $error) = run($CLS, $MOD, 'add', array('perms' => array($A)), $editPost);
check($status === 0 && $error === 'denied' && !array_intersect($trace, array('begin', 'update:ms_satuan')), "$MOD Add saja tidak bisa edit lewat POST");
list($status, $data, $error) = run($CLS, $MOD, 'add', array('perms' => array($M)), $goodPost);
check($status === 0 && $error === 'denied' && !array_intersect($trace, array('begin', 'insert:ms_satuan')), "$MOD Manage saja tidak bisa menambah");
foreach (array(array('commit_fail', 'commit_failed'), array('status_fail', 'commit_failed'), array('insert_fail', 'write_failed')) as list($flag, $reason)) {
    foreach (array($goodPost, $editPost) as $p) {
        list($status, $data, $error, $out) = run($CLS, $MOD, 'add', array($flag => true), $p);
        check($status === 0 && $data['reason'] === $reason && json_decode($out, true) === array('pesan' => 'Process Failed !', 'status' => 0) && in_array('rollback', $trace, true) && !in_array('history', $trace, true), "$MOD simpan $flag");
    }
}
list($status, $data, $error) = run($CLS, $MOD, 'add', array('insert_exception' => true), $goodPost);
check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE' && in_array('rollback', $trace, true) && !in_array('commit', $trace, true) && !in_array('history', $trace, true), "$MOD simpan exception rollback");
$bad = array(
    'id injeksi' => array('id' => "5' OR '1'='1"), 'id array' => array('id' => array('5')),
    'kode kosong' => array('code' => '  '), 'nama kosong' => array('nama' => ''),
    'kode array' => array('code' => array('x')), 'nama array' => array('nama' => array('x')),
    'kode panjang' => array('code' => str_repeat('x', 21)), 'nama panjang' => array('nama' => str_repeat('x', 21)),
);
foreach ($bad as $label => $override) {
    list($status, $data, $error, $out) = run($CLS, $MOD, 'add', array(), $override + $goodPost);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !array_intersect($trace, array('begin', 'insert:ms_satuan', 'update:ms_satuan', 'history')), "$MOD tolak $label");
}
list($status, $data) = run($CLS, $MOD, 'add', array('missing' => array('ms_satuan')), $editPost);
check($status === 0 && $data['reason'] === 'not_found' && !array_intersect($trace, array('begin', 'update:ms_satuan')), "$MOD edit satuan tidak ada / kategori lain");
list($status) = run($CLS, $MOD, 'add', array('missing' => array('ms_satuan')), $goodPost);
check($status === 1, "$MOD tambah baru tidak butuh satuan lama");
// Pencarian satuan terikat kategori, belum dihapus, dan id integer.
run($CLS, $MOD, 'add', array(), $editPost);
check(strpos($sql[0][0], '"id":5') !== false && strpos($sql[0][0], '"category":"' . $CAT . '"') !== false && strpos($sql[0][0], '"deleted":"N"') !== false, "$MOD cek satuan: " . $sql[0][0]);
// ---- form ----
list($status, $data, $error) = run($CLS, $MOD, 'add', array(), array(), array(), array("5' OR '1"));
check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, "$MOD form injeksi: $error");
list($status, $data, $error) = run($CLS, $MOD, 'add', array('missing' => array('ms_satuan')), array(), array(), array('5'));
check($status === 0 && $error === '404' && $data['reason'] === 'not_found', "$MOD form tidak ada: $error");
list($status, $data) = run($CLS, $MOD, 'add', array(), array(), array(), array('5'));
check($status === 1 && $data['id'] === '5', "$MOD form edit");
// ---- hapus ----
list($status, $data, , $out) = run($CLS, $MOD, 'hapus', array(), array('id' => '5'));
check($status === 1 && json_decode($out, true) === array('pesan' => 'Process Success !', 'status' => 1) && $data['action'] === 'delete' && $trace === array('begin', 'update:ms_satuan', 'commit', 'history', 'audit') && $written['deleted'] === 'Y' && $written['deleted_by'] === 7 && $written['_where'] === array(array('id' => 5, 'category' => $CAT)), "$MOD hapus: " . implode(',', $trace));
foreach (array(array('commit_fail', 'commit_failed'), array('status_fail', 'commit_failed'), array('insert_fail', 'write_failed')) as list($flag, $reason)) {
    list($status, $data, , $out) = run($CLS, $MOD, 'hapus', array($flag => true), array('id' => '5'));
    check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && in_array('rollback', $trace, true) && !in_array('history', $trace, true), "$MOD hapus $flag");
}
foreach (array(array(), array('id' => ''), array('id' => "5' OR '1'='1"), array('id' => array('5')), array('id' => '0x1')) as $p) {
    list($status, $data, , $out) = run($CLS, $MOD, 'hapus', array(), $p);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !array_intersect($trace, array('begin', 'update:ms_satuan')), "$MOD hapus tolak " . json_encode($p));
}
list($status, $data) = run($CLS, $MOD, 'hapus', array('missing' => array('ms_satuan')), array('id' => '5'));
check($status === 0 && $data['reason'] === 'not_found' && !array_intersect($trace, array('begin', 'update:ms_satuan')), "$MOD hapus tidak ada");
list($status, $data) = run($CLS, $MOD, 'hapus', array('insert_exception' => true), array('id' => '5'));
check($status === 0 && $data['reason'] === 'exception' && in_array('rollback', $trace, true) && !in_array('history', $trace, true), "$MOD hapus exception rollback");
// ---- get_detail: kontrak JSON tetap ----
list($status, $data, , $out) = run($CLS, $MOD, 'get_detail', array(), array('id' => '5'));
check($status === 1 && json_decode($out, true) === array('status' => 1, 'id' => 5, 'code' => 'pcs', 'nama' => 'PRIVATE pieces') && $data['id'] === '5' && strpos($sql[0][0], '"category":"' . $CAT . '"') !== false, "$MOD get_detail: $out");
list($status, $data, , $out) = run($CLS, $MOD, 'get_detail', array('missing' => array('ms_satuan')), array('id' => '5'));
check($status === 0 && $data['reason'] === 'not_found' && json_decode($out, true) === array('status' => 0, 'pesan' => 'Data tidak ditemukan.'), "$MOD get_detail tidak ada: $out");
foreach (array(array(), array('id' => "5' OR '1"), array('id' => array('5'))) as $p) {
    list($status, $data, , $out) = run($CLS, $MOD, 'get_detail', array(), $p);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !$sql, "$MOD get_detail tolak " . json_encode($p));
}
}
ob_end_clean();
echo "PASS unit dan unit_packing Batch2: $cases pemeriksaan\n";
