<?php
// Audit Trail Fase 9 batch 3: app_pr_stock (10 endpoint). Controller dan recorder asli; DB, auth, dan model fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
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
function has_permission($p) { return in_array($p, $GLOBALS['scenario']['perms'], true); }
function get_inventory_lv4() { return array(); }
function getStokMaterial($id) { return array(); }
class Denied extends RuntimeException {}
class NotFound extends RuntimeException {}
function show_error($m, $code = 500) { throw new NotFound((string)$code); }
class Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row() { return $this->rows ? (object)$this->rows[0] : null; }
    function result_array() { return $this->rows; }
}
class Db
{
    function __call($n, $a) { return $this; }
    function get_where($table, $where = array())
    {
        if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE');
        $rows = $GLOBALS['scenario']['tables'][strtok($table, ' ')] ?? array();
        return new Result(array_values(array_filter($rows, function ($r) use ($where) {
            foreach ($where as $k => $v) { $k = preg_replace('/^\w+\./', '', $k); if (($r[$k] ?? null) != $v) return false; }
            return true;
        })));
    }
    function trans_begin() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'begin'; }
    function trans_status() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'commit'; }
    function trans_rollback() { return true; }
    function update($t, $d, $w = null) { $GLOBALS['writes'][] = $t; return true; }
    function update_batch($t, $d, $k) { $GLOBALS['writes'][] = $t; return 1; }
}
class Auth { function user_id() { return 7; } function restrict($p) { if (!has_permission($p)) throw new Denied($p); } }
class Input { function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); } }
class Uri { function segment($i) { return $GLOBALS['scenario']['tingkat']; } }
class Session { function userdata($k) { return array('username' => 'tester', 'id_user' => 7); } }
class Template { function __call($n, $a) { return $this; } }
class Model
{
    function ttl_pengajuan_pr($s) { return (object)array('ttl_pr' => 1); }
    function data_side_approval_pr_material() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); echo '{"data":[]}'; }
}
#[\AllowDynamicProperties]
class Admin_Controller {}
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require dirname(__DIR__) . '/controllers/App_pr_stock.php';

const VIEW = 'Approval_PR_Stock.View';
const HEAD = 'Approval_PR_Stok_Head.View';
const CC = 'Approval_PR_Stock_Cost_Control.View';
const MGT = 'Approval_PR_Stock_Management.View';
const ALL = array(VIEW, HEAD, CC, MGT);

function run($method, $options = array(), $post = array(), $args = array())
{
    global $scenario, $events, $writes;
    $scenario = $options + array('perms' => ALL, 'tingkat' => '1', 'tables' => array(
        'material_planning_base_on_produksi' => array(array('so_number' => 'P1', 'category' => 'pr stok')),
        'material_planning_base_on_produksi_detail' => array(array('id' => '11', 'so_number' => 'P1')),
    ));
    $events = $writes = array(); $_POST = $post;
    $c = (new ReflectionClass('App_pr_stock'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $c->db = new Db; $c->auth = new Auth; $c->input = new Input; $c->uri = new Uri; $c->session = new Session;
    $c->template = new Template; $c->app_pr_stock_model = new Model;
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $c->$method(...$args); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = 'error: ' . $e->getMessage(); }
    $json = json_decode(ob_get_clean(), true);
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . ' ' . $error);
    check($events[0]['context']['module'] === 'app_pr_stock' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], $json, $error);
}

$form = array('so_number' => 'P1', 'tingkat_approval' => '1', 'keterangan_1' => 'PRIVATE', 'reject_reason' => 'PRIVATE', 'check' => array('11' => '11'));
$satuan = array('id' => '11', 'action' => 'approve', 'so_number' => 'P1', 'pr_rev' => '2');
$planning = array('so_number' => 'P1', 'tgl_dibutuhkan' => '2026-12-20', 'detail' => array(array('id' => '11', 'use_stock' => '0', 'propose' => '1', 'stock_free' => '0', 'min_stok' => '0', 'max_stok' => '0')));

// Halaman dan data baca: sukses, ditolak, gagal, dan writer audit rusak.
$reads = array(
    array('index', array()), array('approval_head', array()), array('approval_cost_control', array()), array('approval_management', array()),
    array('data_side_approval_pr_material', array()), array('detail_planning', array('P1')), array('approval_planning', array('P1')),
);
foreach ($reads as list($method, $args)) {
    list($status, $data, , $error) = run($method, array(), array(), $args);
    check($status === 1 && $error === null && $data['outcome'] === 'success', "$method sukses $error " . json_encode($data));
    list($status, $data, , $error) = run($method, array('perms' => array()), array(), $args);
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied', "$method ditolak: $error " . json_encode($data));
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list(, , , $error) = run($method, array($writer => true), array(), $args);
        check($error === null, "$method tahan $writer $error");
    }
}
foreach (array('data_side_approval_pr_material' => array(), 'detail_planning' => array('P1')) as $method => $args) {
    list($status, $data, , $error) = run($method, array('exception' => true), array(), $args);
    check($status === 0 && $data['reason'] === 'exception' && $error === 'error: PRIVATE', "$method exception diteruskan");
}
list($status, $data, , $error) = run('approval_planning', array('tingkat' => '9'), array(), array('P1'));
check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input', 'level tidak valid');
foreach (array('detail_planning', 'approval_planning') as $method) {
    list($status, $data, , $error) = run($method, array(), array(), array('NOPE'));
    check($status === 0 && $error === '404' && $data['reason'] === 'not_found', "$method dokumen tidak ada");
}

// Penulis: sukses hanya setelah commit.
$writers = array(
    'approval_planning' => array($planning, array('P1'), 'save'),
    'process_approval_satuan' => array($satuan, array(), 'approve'),
    'process_approval_all' => array($form, array(), 'approve'),
    'process_reject_all' => array($form, array(), 'reject'),
);
foreach ($writers as $method => list($post, $args, $action)) {
    list($status, $data, $json, $error) = run($method, array(), $post, $args);
    check($status === 1 && $error === null && $json['status'] === 1 && $writes && $data['id'] === 'P1' && $data['action'] === $action, "$method sukses $error " . json_encode($data));
    foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
        list($status, $data, $json, $error) = run($method, array('fail' => $fail), $post, $args);
        check($status === 0 && $error === null && $json['status'] === 0 && $data['reason'] === $reason, "$method $fail $error " . json_encode($data));
        check($fail !== 'begin' || !$writes, "$method tidak menulis bila begin gagal");
    }
    list($status, $data, , $error) = run($method, array('perms' => array()), $post, $args);
    check($status === 0 && $error === 'denied' && !$writes && $data['reason'] === 'permission_denied', "$method tanpa izin");
    list($status, $data, $json) = run($method, array(), array('so_number' => 'NOPE') + $post, $args);
    check($status === 0 && $json['status'] === 0 && !$writes && $data['reason'] === 'invalid_input', "$method input tidak sah");
    list(, , $json, $error) = run($method, array('writer_exception' => true), $post, $args);
    check($error === null && $json['status'] === 1, "$method tahan writer gagal");
}
list($status, $data) = run('process_approval_satuan', array(), array('action' => 'reject') + $satuan);
check($status === 1 && $data['action'] === 'reject' && $data['item_id'] === '11', 'satuan reject');
list($status, $data) = run('process_approval_all', array(), array('tingkat_approval' => '3') + $form);
check($status === 1 && $data['level'] === '3' && $data['row_count'] === 1, 'approve management');

echo "PASS Fase 9 batch 3: $cases pemeriksaan\n";
