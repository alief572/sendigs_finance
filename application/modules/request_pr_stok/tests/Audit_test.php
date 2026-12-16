<?php
// Standalone backend checks; no application database or HTTP/browser requests.
define('BASEPATH', __DIR__);
$events = array();
$legacyWrites = 0;
$scenario = array();
$child = isset($argv[1]) ? $argv[1] : null;
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
function audit_log($message, $status = null, $context = array()) {
    global $events, $scenario, $child;
    $event = array('message' => $message, 'status' => $status, 'context' => $context);
    $events[] = $event;
    if ($child) { echo json_encode($event); }
    if (!empty($scenario['writer_exception'])) { throw new RuntimeException('DO-NOT-LOG'); }
    return empty($scenario['writer_failure']);
}
function history($message, $context = array()) {
    global $legacyWrites;
    $legacyWrites++;
    $status = $context['status']; unset($context['status']);
    audit_log($message, $status, $context);
}
function log_message($level, $message) {}
function get_inventory_lv4() { return array(); }
function getStokMaterial($warehouse) { return array(); }
function generateNoPR() { return 'PR-TEST'; }
// Cek izin dan cakupan dokumen: fixture ini selalu berizin; penolakan diuji di Security_test.php.
function has_permission($permission) { return true; }
function html_escape($value) { return $value; }
class AuditFixtureInput {
    public function method() { return 'post'; }
    public function is_ajax_request() { return true; }
    public $post;
    public function __construct() {
        $this->post = array('id' => 8, 'id_material' => 8, 'category' => 3, 'id_category' => 3,
            'so_number' => 'P-TEST', 'purchase' => '12', 'qty' => 12, 'tanggal' => '2026-10-20',
            'info' => 'Info', 'notes' => 'Note', 'tingkat_pr' => 1, 'nilai_budget' => 100,
            'nilai_pengajuan' => 50, 'tgl_dibutuhkan' => '2026-10-20',
            'keterangan_1' => '', 'keterangan_2' => '', 'keterangan_3' => '',
            'close_pr_reason' => 'Selesai', 'detail' => array(array('id' => 8, 'qty' => 12)),
            'password' => 'DO-NOT-LOG', 'otp' => 'DO-NOT-LOG', 'session' => 'DO-NOT-LOG',
            'search' => array('value' => 'PR-TEST'), 'order' => array(array('column' => 2, 'dir' => 'desc')));
    }
    public function post($key = null) { return $key === null ? $this->post : ($this->post[$key] ?? null); }
    public function get($key) { return array('start' => 0, 'length' => 25, 'draw' => 1)[$key] ?? null; }
}
class AuditFixtureRouter { public function fetch_method() { global $scenario; return $scenario['method']; } }
class AuditFixtureUri { public function segment($index) { return $index === 3 ? 3 : 'request_pr_stok'; } }
class AuditFixtureSession { public function userdata($key) { return array('username' => 'tester'); } }
class AuditFixtureAuth {
    public function user_id() { return 7; }
    public function is_admin() { return true; }
    public function restrict($permission) { global $child; if ($child === '--denied') { exit; } }
}
class AuditFixtureResult {
    public $aggregate = false;
    public $none = false;
    public function result_array() {
        global $scenario;
        if ($this->aggregate) { return array(array('maxP' => null)); }
        if (!empty($scenario['empty'])) { return array(); }
        if ($this->none) { return array(); }
        return array(array('id' => 8, 'id_material' => 8, 'request' => 12, 'request_pack' => 12,
            'maxP' => null, 'tgl_dibutuhkan' => '2026-10-20', 'price_ref_use' => 5,
            'stock_free' => 2, 'use_stock' => 1, 'propose_purchase' => 12, 'nm_material' => 'Item',
            'min_stok' => 1, 'max_stok' => 10, 'status_app' => 'N', 'note' => 'Note'));
    }
    public function row() {
        return (object) array('so_number' => 'P-TEST', 'created_by' => 7, 'close_pr' => null, 'konversi' => 1, 'price_ref_use' => 5, 'price_reference' => 5,
            'no_rev' => 2, 'sum_keb' => 10, 'no_pr' => 'PR-TEST');
    }
    public function row_array() { return array('konversi' => 1, 'max_stok' => 10); }
    public function result() { return array((object) array('stock' => 2, 'kebutuhan_month' => 10, 'price_reference' => 5, 'request' => 12, 'price_ref_use' => 5)); }
    public function num_rows() { return $this->none ? 0 : 1; }
}
class AuditFixtureDb {
    public $calls = array();
    public function __call($method, $arguments) {
        global $scenario, $child;
        $this->calls[] = $method;
        if ($method === 'escape') { return "'" . $arguments[0] . "'"; }
        // Belum ada PO/kasbon/non-PO: dokumen masih boleh diubah.
        if ($method === 'get_where' && in_array($arguments[0], array('tr_purchase_order', 'tr_pr_detail_kasbon', 'tr_kasbon', 'tr_pr_non_po'), true)) {
            $result = new AuditFixtureResult(); $result->none = true; return $result;
        }
        if ($method === 'get' && ($arguments[0] ?? '') === 'dt_trans_po') { $result = new AuditFixtureResult(); $result->none = true; return $result; }
        if ($child === '--database-abort' && $method === 'get') { exit; }
        if ($method === 'get' || $method === 'get_where' || $method === 'query') {
            $result = new AuditFixtureResult();
            $result->aggregate = $method === 'query' && strpos($arguments[0], 'MAX(so_number)') !== false;
            return $result;
        }
        if ($method === 'trans_status') { return empty($scenario['transaction_failure']); }
        if ($method === 'trans_complete' || $method === 'trans_commit') { return empty($scenario['commit_failure']); }
        if ($method === 'insert' || $method === 'insert_batch') { return empty($scenario[$method . '_failure']); }
        if (in_array($method, array('update', 'update_batch', 'delete'), true)) { return true; }
        return $this;
    }
}
class AuditFixtureTemplate {
    public function __call($name, $args) { global $child; if ($child === '--exception' && $name === 'render') { throw new RuntimeException('Sensitive exception omitted'); } }
}
class AuditFixtureModel {
    public function __call($name, $args) {
        global $scenario;
        if (!empty($scenario['empty'])) { return array(); }
        return array('so_number' => 'P-TEST');
    }
}
class AuditFixtureLoader { public function __call($name, $args) {} }
class Admin_Controller {
    public $db, $input, $router, $uri, $auth, $session, $template, $load, $request_pr_stok_model;
    public function __construct() {
        $this->db = new AuditFixtureDb(); $this->input = new AuditFixtureInput();
        $this->router = new AuditFixtureRouter(); $this->uri = new AuditFixtureUri();
        $this->auth = new AuditFixtureAuth(); $this->session = new AuditFixtureSession();
        $this->template = new AuditFixtureTemplate(); $this->load = new AuditFixtureLoader();
        $this->request_pr_stok_model = new AuditFixtureModel();
    }
}
require dirname(__DIR__) . '/controllers/Request_pr_stok.php';
if ($child) {
    $scenario = array('method' => in_array($child, array('--denied', '--database-abort'), true) ? 'index' : 'add');
    $controller = new Request_pr_stok();
    try { $controller->{$scenario['method']}(); } catch (Throwable $error) { exit; }
    exit;
}
function exercise($method, $options = array(), $expected = 1) {
    global $events, $legacyWrites, $scenario;
    $events = array(); $legacyWrites = 0; $scenario = array_merge(array('method' => $method), $options);
    $controller = new Request_pr_stok();
    ob_start();
    $args = in_array($method, array('clear_update_reorder', 'detail_planning', 'edit_planning', 'PrintH2'), true) ? array('P-TEST') : array();
    call_user_func_array(array($controller, $method), $args);
    $response = ob_get_clean();
    check(count($events) === 1, $method . ': expected one log, got ' . count($events));
    check($events[0]['status'] === $expected, $method . ': incorrect audit status');
    check($events[0]['context']['module'] === 'request_pr_stok' && $events[0]['context']['methode'] === $method, $method . ': incorrect attribution');
    check(strpos(json_encode($events), 'DO-NOT-LOG') === false, $method . ': request secret logged');
    check($events[0]['context']['data']['search'] === 'PR-TEST'
        && $events[0]['context']['data']['sort']['direction'] === 'desc', $method . ': table navigation context missing');
    if ($expected === 0) { check($legacyWrites === 0, $method . ': failure must not write success history'); }
    if (in_array($method, array('clear_update_reorder','save_reorder_change','save_reorder_all','save_reorder_change_date','process_update_all','auto_update_rutin'), true) && $expected === 1) {
        check($legacyWrites === 1, $method . ': legacy history missing');
        check(!in_array('trans_commit', $controller->db->calls, true), $method . ': redundant commit after trans_complete');
    }
    $decoded = json_decode($response, true);
    if (is_array($decoded) && isset($decoded['status'])) { check($decoded['status'] === $expected, $method . ': response and log disagree'); }
    return $controller;
}
$methods = array('index','data_side_approval_pr_material','add','add_new','server_side_reorder_point',
    'server_side_reorder_point_new','clear_update_reorder','save_reorder_change','save_reorder_all',
    'save_reorder_change_date','detail_planning','edit_planning','process_update_all','auto_update_rutin',
    'PrintH2','edit_detail','del_detail','refresh_pr_detail','add_stok','check_inputed_qty_stock',
    'close_pr_modal','close_pr','hitung_budget','hitung_pengajuan');
$public = array();
foreach ((new ReflectionClass('Request_pr_stok'))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if ($method->getDeclaringClass()->getName() === 'Request_pr_stok' && $method->name !== '__construct') { $public[] = $method->name; }
}
sort($public); $coverage = $methods; sort($coverage);
check($public === $coverage, 'Public endpoint added without audit coverage');
foreach ($methods as $method) { exercise($method); }
$writes = array('clear_update_reorder','save_reorder_change','save_reorder_all','save_reorder_change_date',
    'process_update_all','auto_update_rutin','edit_detail','del_detail','add_stok','close_pr');
foreach ($writes as $method) {
    exercise($method, array('transaction_failure' => true), 0);
    exercise($method, array('commit_failure' => true), 0);
}
exercise('save_reorder_all', array('insert_failure' => true), 0);
exercise('save_reorder_all', array('insert_batch_failure' => true), 0);
exercise('save_reorder_all', array('empty' => true), 0);
exercise('add_stok', array('insert_failure' => true), 0);
exercise('clear_update_reorder', array('empty' => true));
exercise('save_reorder_change_date', array('empty' => true));
foreach (array('detail_planning','edit_planning','PrintH2') as $method) { exercise($method, array('empty' => true), 0); }
exercise('edit_detail', array('writer_failure' => true));
exercise('close_pr', array('writer_exception' => true));
// Executable PHP shutdown checks: permission exit and exception still create exactly one failure event.
foreach (array('--denied','--exception','--database-abort') as $mode) {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $mode;
    $output = array(); $code = 0; exec($command, $output, $code);
    $event = json_decode(implode("\n", $output), true);
    check($code === 0 && $event['status'] === 0 && $event['context']['data']['outcome'] === 'interrupted', 'Shutdown fallback failed: ' . $mode);
}
echo "PASS: all 24 endpoints, transaction/commit/insert failures, empty inputs, missing documents, legacy compatibility, one event per request, secret allowlist and interruption fallback\n";
