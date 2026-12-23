<?php
// Harness bersama tes Audit Trail Fase 14: recorder asli; DB, auth, loader, template dimock.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('FCPATH', dirname(__DIR__, 4) . '/');
if (!defined('DBHRIS')) define('DBHRIS', 'hr_sentral');
if (!defined('DBERP')) define('DBERP', 'db_erp');
$scenario = $events = $trace = $written = $sql = array(); $cases = 0;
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
function html_escape($v) { if (is_array($v)) return array_map('html_escape', $v); return $v === null ? '' : htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function base_url($p = '') { return '/' . $p; }
function site_url($p = '') { return '/' . $p; }
class Denied extends RuntimeException {}
class Redirected extends RuntimeException {}
class Shown extends RuntimeException {}
function redirect($to) { throw new Redirected($to); }
function show_error($m, $code = 500) { throw new Shown((string) $code); }

class Auth
{
    function restrict($p = null) { if (!has_permission($p)) throw new Denied((string) $p); }
    function user_id() { return 7; }
}
class Result
{
    private $rows; function __construct($rows) { $this->rows = array_values($rows); }
    function row() { return $this->rows ? (object) $this->rows[0] : null; }
    function row_array() { return $this->rows ? $this->rows[0] : null; }
    function result() { return array_map(function ($r) { return (object) $r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function num_rows() { return count($this->rows); }
}
/** Tulis dicatat ke $written; baca mengambil $scenario['tables'][nama]. */
class Db
{
    private $where = array(); private $from = '';
    private function fail($flag, $table) { return !empty($GLOBALS['scenario'][$flag]) && in_array($table, (array) $GLOBALS['scenario'][$flag], true); }
    private function write($op, $table, $data)
    {
        $GLOBALS['trace'][] = "$op:$table";
        $GLOBALS['written'][] = array($op, $table, $data, $this->where);
        $this->where = array();
        if ($this->fail('throw_on', $table)) throw new RuntimeException('PRIVATE');
        return !$this->fail('fail_on', $table);
    }
    private function rows($table)
    {
        if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE');
        $table = preg_replace('/\s.*$/', '', (string) $table);
        return $GLOBALS['scenario']['tables'][$table] ?? array();
    }
    function __call($name, $args)
    {
        if ($name === 'where') $this->where[] = $args;
        if ($name === 'from') $this->from = $args[0];
        return $this;
    }
    function insert($t, $d = null) { return $this->write('insert', $t, $d); }
    function insert_batch($t, $d) { return $this->write('insert_batch', $t, $d) ? count($d) : false; }
    function update($t, $d = null, $w = null) { if ($w !== null) $this->where[] = array($w); return $this->write('update', $t, $d); }
    function delete($t, $w = null) { if ($w !== null) $this->where[] = array($w); return $this->write('delete', $t, null); }
    function get($t = null) { $t = $t ?: $this->from; $this->where = array(); return new Result($this->rows($t)); }
    function get_where($t, $w = array()) { $this->where = array(); $GLOBALS['sql'][] = array("get_where $t", $w); return new Result($this->rows($t)); }
    function count_all_results($t = '') { return count($this->rows($t ?: $this->from)); }
    function affected_rows() { return $GLOBALS['scenario']['affected'] ?? 1; }
    function escape($v) { return "'" . addslashes((string) $v) . "'"; }
    function escape_like_str($v) { return addslashes((string) $v); }
    function escape_str($v) { return addslashes((string) $v); }
    function query($sql, $bind = false)
    {
        $GLOBALS['sql'][] = array($sql, $bind);
        if (preg_match('/^\s*(insert|update|delete)\s+(?:into\s+|from\s+)?`?([\w.]+)/i', $sql, $m)) {
            return $this->write('query_' . strtolower($m[1]), $m[2], $bind);
        }
        if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE');
        foreach ($GLOBALS['scenario']['queries'] ?? array() as $needle => $rows) {
            if (stripos($sql, $needle) !== false) return new Result($rows);
        }
        return new Result(array());
    }
    function trans_begin() { $GLOBALS['trace'][] = 'begin'; return true; }
    function trans_start() { return $this->trans_begin(); }
    function trans_complete() { return true; }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { if (!empty($GLOBALS['scenario']['commit_fail'])) return false; $GLOBALS['trace'][] = 'commit'; return true; }
    function trans_rollback() { $GLOBALS['trace'][] = 'rollback'; return true; }
}
class Loader
{
    function library() {} function model() {} function helper() {}
    function view($v, $d = array(), $return = false) { $GLOBALS['viewdata'] = $d; if ($return) return "<p>$v</p>"; echo "<p>$v</p>"; }
}
class Input
{
    function post($k = null) { return $k === null ? ($_POST ?: false) : ($_POST[$k] ?? null); }
    function get($k = null) { return $k === null ? $_GET : ($_GET[$k] ?? null); }
    function method($upper = false) { $m = $GLOBALS['scenario']['method'] ?? ($_POST ? 'post' : 'get'); return $upper ? strtoupper($m) : $m; }
    function is_ajax_request() { return true; }
}
class Session
{
    public $userdata = array('app_session' => array('username' => 'tester', 'id_user' => 7, 'kdcab' => '101'));
    function userdata($k = null) { return $k === null ? $this->userdata : ($this->userdata[$k] ?? null); }
    function set_flashdata($k, $v = null) { $GLOBALS['trace'][] = 'flash'; }
    function set_userdata($k, $v = null) { $this->userdata[$k] = $v; }
}
class Uri { function segment($n) { return $GLOBALS['scenario']['segments'][$n] ?? null; } }
class Tpl
{
    function title($t) {} function page_icon($t) {} function set($k, $v = null) { $GLOBALS['viewdata'] = is_array($k) ? $k : array($k => $v); }
    function set_message($m, $t) {} function render($v, $d = array()) { echo "<p>$v</p>"; }
}
#[\AllowDynamicProperties]
class Admin_Controller {}
#[\AllowDynamicProperties]
class CI_Model {}
#[\AllowDynamicProperties]
class BF_Model extends CI_Model {}

require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';

/** AUDIT_SRC menunjuk salinan modules lain untuk membuktikan RED terhadap kode lama. */
function module_path($relative) { return (getenv('AUDIT_SRC') ?: dirname(__DIR__, 2)) . '/' . $relative; }

/**
 * Jalankan satu endpoint dan pastikan tepat satu event bersih.
 * $setup($controller) memasang model tiruan. Mengembalikan array status/data/error/out.
 */
function run_endpoint($class, $module, $method, array $scenario, array $post = array(), array $args = array(), $setup = null)
{
    $GLOBALS['scenario'] = $scenario + array('perms' => array(), 'tables' => array());
    $GLOBALS['events'] = $GLOBALS['trace'] = $GLOBALS['written'] = $GLOBALS['sql'] = $GLOBALS['viewdata'] = array();
    $_POST = $post;
    $c = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $c->db = new Db; $c->auth = new Auth; $c->input = new Input; $c->session = new Session; $c->load = new Loader;
    $c->template = new Tpl; $c->uri = new Uri;
    $c->module_audit_recorder = new Module_audit_recorder;
    if ($setup) $setup($c);

    $level = ob_get_level(); ob_start(); ob_start(); ob_start(); $error = null;
    try { $c->$method(...$args); }
    catch (Denied $e) { $error = 'denied'; }
    catch (Redirected $e) { $error = 'redirect'; }
    catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > $level) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();

    $events = $GLOBALS['events'];
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . " $error out=$out");
    check($events[0]['context']['module'] === $module && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array('status' => $events[0]['status'], 'data' => $events[0]['context']['data'], 'error' => $error, 'out' => $out);
}

function wrote() { return (bool) preg_grep('/^(insert|insert_batch|update|delete|query_\w+):/', $GLOBALS['trace']); }

/**
 * Matriks izin dan ketahanan penulis audit.
 * $endpoints: nama => array(method, izin yang cukup (salah satu), post, args, skenario tambahan).
 */
function permission_matrix($runner, array $endpoints, array $all)
{
    foreach ($endpoints as $name => $spec) {
        list($method, $allowed, $post, $args) = $spec;
        $extra = $spec[4] ?? array();
        $r = $runner($method, $extra + array('perms' => array_values(array_diff($all, $allowed))), $post, $args);
        check($r['status'] === 0 && $r['error'] === 'denied' && $r['data']['reason'] === 'permission_denied' && !wrote(), "$name tanpa izin: " . $r['error'] . ' ' . json_encode($r['data']));
        foreach ($allowed as $permission) {
            $r = $runner($method, $extra + array('perms' => array($permission)), $post, $args);
            check($r['status'] === 1 && $r['data']['outcome'] === 'success' && ($r['error'] === null || $r['error'] === 'redirect'), "$name dengan $permission: " . $r['error'] . ' ' . json_encode($r['data']));
        }
        foreach (array('writer_failure', 'writer_exception') as $writer) {
            $r = $runner($method, $extra + array($writer => true, 'perms' => $all), $post, $args);
            check($r['error'] === null || $r['error'] === 'redirect', "$name tahan $writer: " . $r['error']);
        }
    }
}

/** Setiap titik gagal tulis/commit harus rollback, tanpa history, dengan alasan tercatat. */
function failure_matrix($runner, $name, $method, array $perms, array $post, array $args, array $tables, array $extra = array())
{
    $failures = array(array(array('commit_fail' => true), 'commit_failed'), array(array('status_fail' => true), 'commit_failed'));
    foreach ($tables as $table) $failures[] = array(array('fail_on' => $table), 'write_failed');
    foreach ($failures as list($options, $reason)) {
        $r = $runner($method, $options + $extra + array('perms' => $perms), $post, $args);
        $trace = $GLOBALS['trace'];
        check($r['status'] === 0 && $r['data']['reason'] === $reason && in_array('rollback', $trace, true) && !in_array('commit', $trace, true) && !in_array('history', $trace, true),
            "$name $reason " . json_encode($options) . ' ' . implode(',', $trace) . ' ' . json_encode($r['data']) . ' ' . $r['error']);
    }
    foreach ($tables as $table) {
        $r = $runner($method, array('throw_on' => $table) + $extra + array('perms' => $perms), $post, $args);
        check($r['status'] === 0 && $r['data']['reason'] === 'exception' && in_array('rollback', $GLOBALS['trace'], true), "$name exception $table");
    }
}
