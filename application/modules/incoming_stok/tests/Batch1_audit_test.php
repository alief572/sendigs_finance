<?php
// Audit Trail Fase 10 batch 1: incoming_stok (8 endpoint). Controller, model daftar, dan recorder asli; DB, auth, loader, dan model cash fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('FCPATH', dirname(__DIR__, 4) . '/');
$scenario = $events = $writes = $sql = $moves = array(); $cases = 0;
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
function base_url($p = '') { return 'http://localhost/app/' . $p; }
function generateNoTransaksiLainnya() { return 'IN2612001'; }
function generate_no_costbook() { return 'CB1'; }
function get_accessories() { return array('B1' => array('konversi' => 1)); }
function get_list_satuan() { return array(); }
function get_inventory_lv4() { return array(); }
function getPembedaAccessories($g) { return 'x'; }
function get_name() { return 'WH'; }
function get_list_user() { return array(); }
function getTotalBeratSPKSOInternal() { return array(); }
function move_warehouse_stok($a, $b, $c, $d, $e) { $GLOBALS['moves'][] = $d; }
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
    private $table = null;
    private function check() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); }
    function __call($n, $a) { return $this; }
    function escape_like_str($v) { return addslashes((string) $v); }
    private function rows($table) { $this->check(); $key = trim(strtok((string) $table, ' ')); $rows = $GLOBALS['scenario']['tables'][$key] ?? array(); $this->table = null; return new Result($rows); }
    function from($t) { $this->table = $t; return $this; }
    function get($t = null) { return $this->rows($t ?: $this->table); }
    function get_where($t, $w = array()) { return $this->rows($t); }
    function query($sql, $bind = array())
    {
        $GLOBALS['sql'][] = array($sql, $bind); $this->check();
        if (stripos($sql, 'FROM warehouse WHERE') !== false) return new Result($GLOBALS['scenario']['tables']['warehouse'] ?? array());
        return new Result($GLOBALS['scenario']['tables']['query'] ?? array());
    }
    function trans_begin() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'begin'; }
    function trans_status() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { return ($GLOBALS['scenario']['fail'] ?? '') !== 'commit'; }
    function trans_rollback() { $GLOBALS['rollbacks'] = ($GLOBALS['rollbacks'] ?? 0) + 1; return true; }
    function insert($t, $d = null) { $GLOBALS['writes'][] = $t; return ($GLOBALS['scenario']['fail'] ?? '') !== 'insert:' . $t; }
    function insert_batch($t, $d = null) { $GLOBALS['writes'][] = $t; return 1; }
    function update_batch($t, $d = null, $k = null) { $GLOBALS['writes'][] = $t; return 1; }
}
class Loader { function library() {} function model() {} function view($v, $d = array(), $return = false) { if ($return) return '<p>x</p>'; echo '<p>view</p>'; } }
class Input { function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); } }
class Uri { function segment($i) { return $GLOBALS['scenario']['segments'][$i] ?? null; } }
class Session { public $userdata = array('app_session' => array('username' => 'tester', 'id_user' => 7)); function userdata($k = null) { return array('username' => 'tester', 'id_user' => 7); } }
class CashModelStub
{
    function references($csv) { return $GLOBALS['scenario']['cash_refs'] ?? array(); }
    function items($d) { return array(); }
    function documents() { return array(array('no_non_po' => 'NP1', 'no_pr' => 'PR1')); }
    function receive($data, $user) { $GLOBALS['writes'][] = 'cash'; return $GLOBALS['scenario']['cash_result'] ?? array('status' => 1, 'pesan' => 'ok', 'kode_trans' => 'IN2612002'); }
}
class Tpl { function title($t) {} function render($v, $d = array()) { echo '<p>view</p>'; } }
class BF_Model { public $db, $auth, $input, $load, $uri, $session; }
eval('namespace Mpdf; class Mpdf { function __construct($c = array()) {} function WriteHTML($h) {} function Output($n, $d) { $GLOBALS["pdf"] = true; } }');
eval('namespace Mpdf\Output; class Destination { const INLINE = "I"; }');
#[\AllowDynamicProperties]
class Admin_Controller {}
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require dirname(__DIR__) . '/models/Incoming_stok_model.php';
require dirname(__DIR__) . '/controllers/Incoming_stok.php';

function run($method, $options = array(), $post = array())
{
    global $scenario, $events, $writes;
    $scenario = $options + array('perms' => array('Incoming_Stok.View', 'Incoming_Stok.Add', 'Incoming_Stok.Manage'), 'segments' => array(3 => 'IN2612001'), 'tables' => array(
        'warehouse_adjustment' => array(array('kode_trans' => 'IN2612001', 'no_ipp' => 'PO1')), 'warehouse_adjustment_detail' => array(array('kode_trans' => 'IN2612001')),
        'dt_trans_po' => array(array('id' => 10, 'qty_in' => 0, 'no_po' => 'PO1', 'hargasatuan' => 1000, 'item_disc' => 0, 'po_disc' => 0)),
        'accessories' => array(array('konversi' => 1, 'kode_stock' => 'S1', 'nm_stock' => 'PRIVATE barang')), 'warehouse' => array(array('id' => 1, 'nm_gudang' => 'G', 'desc' => 'stok')),
        'warehouse_stock' => array(array('qty_stock' => 5, 'ttl_qty_sub' => 1, 'ttl_qty_prod' => 1, 'ttl_qty_pusat' => 1)), 'tr_cost_book' => array(), 'tr_kasbon' => array(),
        'tr_purchase_order' => array(), 'users' => array(array('nm_lengkap' => 'u')), 'query' => array()));
    $events = $writes = $GLOBALS['sql'] = $GLOBALS['moves'] = array(); $GLOBALS['rollbacks'] = 0; $_POST = $post;
    $c = (new ReflectionClass('Incoming_stok'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $db = new Db; $auth = new Auth; $input = new Input; $uri = new Uri; $session = new Session; $load = new Loader;
    foreach (array('id_user' => 7, 'datetime' => '2026-12-18 10:00:00') as $k => $v) { $p = new ReflectionProperty($c, $k); $p->setValue($c, $v); }
    $c->db = $db; $c->auth = $auth; $c->input = $input; $c->uri = $uri; $c->session = $session; $c->load = $load; $c->template = new Tpl;
    $m = (new ReflectionClass('Incoming_stok_model'))->newInstanceWithoutConstructor();
    $m->db = $db; $m->auth = $auth; $m->input = $input; $m->load = $load; $m->uri = $uri; $m->session = $session;
    foreach (array('accounting', 'hris', 'consultant') as $name) { $p = new ReflectionProperty($m, $name); $p->setValue($m, $db); }
    $c->incoming_stok_model = $m; $c->incoming_cash_model = new CashModelStub;
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $error = null;
    try { $c->$method(); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > 0) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . ' ' . $error);
    check($events[0]['context']['module'] === 'incoming_stok' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], json_decode($out, true), $error, $out);
}
ob_start(); ob_start();
$_REQUEST = array('draw' => '1', 'start' => '0', 'length' => '10', 'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc')));
$detail = array(array('qty_in' => '2', 'id' => '10', 'id_barang' => 'B1', 'nm_barang' => 'PRIVATE barang', 'qty_po' => '5', 'ket' => 'PRIVATE'));
$legacy = array('no_po' => array('PO1'), 'id_gudang' => '1', 'pic' => 'PRIVATE pic', 'keterangan' => 'PRIVATE', 'tanggal' => '2026-12-18', 'Detail' => $detail);
$cash = array('supplier' => 'cash') + $legacy;

// Izin.
$perm = array(
    'index' => array(array('Incoming_Stok.View'), array()), 'data_side_request_material' => array(array('Incoming_Stok.View'), array()),
    'print_incoming_stok' => array(array('Incoming_Stok.View'), array()), 'detail' => array(array('Incoming_Stok.View'), array()),
    'request_stok' => array(array('Incoming_Stok.Add'), array()),
    'detail_purchasing_order' => array(array('Incoming_Stok.Add', 'Incoming_Stok.Manage'), array('no_po' => array('PO1'), 'id_gudang' => '1')),
    'pilih_supplier' => array(array('Incoming_Stok.Add', 'Incoming_Stok.Manage'), array('kode_supplier' => 'cash')),
    'set_jurnal' => array(array('Incoming_Stok.Add', 'Incoming_Stok.Manage'), array('no_po' => array('PO1'))),
);
foreach ($perm as $method => list($permissions, $post)) {
    $others = array_values(array_diff(array('Incoming_Stok.View', 'Incoming_Stok.Add', 'Incoming_Stok.Manage', 'Incoming_Stok.Delete'), $permissions));
    list($status, $data, , $error) = run($method, array('perms' => $others), $post);
    check($status === 0 && $error === 'denied' && !$writes && $data['reason'] === 'permission_denied', "$method tanpa izin: $error");
    foreach ($permissions as $permission) {
        list($status, $data, , $error) = run($method, array('perms' => array($permission)), $post);
        check($status === 1 && $error === null, "$method dengan $permission: $error " . json_encode($data));
    }
}
list($status, $data, , $error) = run('request_stok', array('perms' => array('Incoming_Stok.View', 'Incoming_Stok.Manage')), $legacy);
check($error === 'denied' && !$writes && !$moves, 'simpan incoming butuh Incoming_Stok.Add');

// Penulis legacy: sukses hanya setelah commit; stok digerakkan setelahnya.
list($status, $data, $json, $error, $out) = run('request_stok', array(), $legacy);
check($status === 1 && $error === null && $json['status'] === 1 && $writes && $moves === array('IN2612001') && $data['id'] === 'IN2612001' && $data['action'] === 'create', "legacy sukses $error $out " . json_encode($data));
check(in_array('tr_cost_book', $writes, true) && in_array('price_book', $writes, true) && in_array('warehouse_adjustment', $writes, true), 'legacy menulis costbook, price book, dan penerimaan');
foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed', 'insert:tr_cost_book' => 'write_failed', 'insert:price_book' => 'write_failed') as $fail => $reason) {
    list($status, $data, $json, $error) = run('request_stok', array('fail' => $fail), $legacy);
    check($status === 0 && $error === null && $json['status'] === 0 && $data['reason'] === $reason && !$moves, "legacy $fail $error " . json_encode($data));
    check($fail === 'begin' ? !$writes : $GLOBALS['rollbacks'] === 1, "legacy $fail: transaksi dibatalkan, bukan ditulis sebagian");
}
list(, , $json, $error) = run('request_stok', array('writer_exception' => true), $legacy);
check($error === null && $json['status'] === 1, 'legacy tahan writer gagal');
foreach (array(array('no_po' => 'PO1'), array('no_po' => array('PO1,PO2')), array('no_po' => array(array('x'))), array('id_gudang' => "1' OR '1'='1"), array('tanggal' => 'bukan tanggal'),
    array('Detail' => 'x'), array('Detail' => array('x')), array('Detail' => array(array('qty_in' => '-1') + $detail[0])), array('Detail' => array(array('qty_in' => 'abc') + $detail[0])),
    array('Detail' => array(array('id' => "10' OR '1") + $detail[0])), array('Detail' => array(array('id_barang' => array('x')) + $detail[0])), array('pic' => array('x'))) as $bad) {
    list($status, $data, $json) = run('request_stok', array(), $bad + $legacy);
    check($status === 0 && $json['status'] === 0 && !$writes && !$moves && $data['reason'] === 'invalid_input', 'legacy input ' . json_encode($bad));
}
list($status, $data, $json) = run('request_stok', array(), array('Detail' => array(array('qty_in' => '0') + $detail[0])) + $legacy);
check($status === 0 && !$writes && $data['reason'] === 'invalid_input', 'tanpa qty positif ditolak');
// Penerimaan sebagian: baris dengan qty kosong dilewati, bukan ditolak.
list($status, , $json) = run('request_stok', array(), array('Detail' => array($detail[0], array('qty_in' => '') + $detail[0])) + $legacy);
check($status === 1 && $json['status'] === 1, 'qty kosong di sebagian baris tetap tersimpan');
list($status, , $json) = run('request_stok', array(), array('Detail' => array(array('qty_in' => '') + $detail[0])) + $legacy);
check($status === 0 && !$writes && $json['pesan'] === 'Isi minimal satu jumlah penerimaan.', 'semua qty kosong ditolak');
$evil = "10' OR '1'='1";
run('request_stok', array(), array('Detail' => array(array('id_barang' => $evil) + $detail[0])) + $legacy);
check(strpos(implode(' ', array_column($sql, 0)), $evil) === false, 'legacy tidak menyisipkan id barang ke SQL');

// Penulis cash: hasil model menentukan status.
list($status, $data, $json, $error) = run('request_stok', array(), $cash);
check($status === 1 && $json['status'] === 1 && $data['id'] === 'IN2612002' && in_array('cash', $writes, true), 'cash sukses');
list($status, $data, $json) = run('request_stok', array('cash_result' => array('status' => 0, 'pesan' => 'PRIVATE gagal')), $cash);
check($status === 0 && $json['status'] === 0 && $data['reason'] === 'rejected', 'cash ditolak model');
list($status, $data, $json) = run('request_stok', array('cash_refs' => array(array('no_non_po' => 'NP1'))), $legacy);
check($status === 1 && in_array('cash', $writes, true), 'dokumen cash terdeteksi dari referensi');

// Baca.
foreach (array('index', 'data_side_request_material', 'detail', 'print_incoming_stok', 'pilih_supplier', 'set_jurnal', 'detail_purchasing_order') as $method) {
    $post = array('pilih_supplier' => array('kode_supplier' => 'cash'), 'set_jurnal' => array('no_po' => array('PO1')), 'detail_purchasing_order' => array('no_po' => array('PO1'), 'id_gudang' => '1'))[$method] ?? array();
    list($status, $data, , $error) = run($method, array(), $post);
    check($status === 1 && $error === null, "$method sukses $error " . json_encode($data));
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list(, , , $error) = run($method, array($writer => true), $post);
        check($error === null, "$method tahan $writer $error");
    }
    if ($method !== 'index' && $method !== 'pilih_supplier') {
        list($status, $data, , $error) = run($method, array('exception' => true), $post);
        check($status === 0 && $data['reason'] === 'exception', "$method exception diteruskan");
    }
}
foreach (array('detail', 'print_incoming_stok') as $method) {
    list($status, $data, , $error) = run($method, array('tables' => array('warehouse_adjustment' => array(), 'warehouse_adjustment_detail' => array())));
    check($status === 0 && $error === '404' && $data['reason'] === 'not_found', "$method data tidak ada");
}
list($status, $data, , $error) = run('print_incoming_stok', array('segments' => array()));
check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input', 'cetak tanpa kode');
foreach (array(array('no_po' => 'x', 'id_gudang' => '1'), array('no_po' => array('A,B'), 'id_gudang' => '1'), array('no_po' => array('PO1'), 'id_gudang' => "1' OR 1")) as $bad) {
    list($status, $data, $json) = run('detail_purchasing_order', array(), $bad);
    check($status === 0 && $json['status'] === 0 && $data['reason'] === 'invalid_input', 'detail PO input ' . json_encode($bad));
}
run('detail_purchasing_order', array(), array('no_po' => array("PO1' OR '1'='1"), 'id_gudang' => '1'));
check($sql && strpos(implode(' ', array_column($sql, 0)), "OR '1'='1") === false, 'detail PO memakai binding');
list($status, $data, $json) = run('pilih_supplier', array(), array('kode_supplier' => array('x')));
check($status === 0 && $data['reason'] === 'invalid_input', 'pilih supplier input');
list($status, $data, $json) = run('set_jurnal', array(), array('no_po' => 'x'));
check($status === 0 && $data['reason'] === 'invalid_input', 'set jurnal input');
$evil = "1' OR '1'='1";
$base = $_REQUEST;
foreach (array(array('start' => $evil), array('length' => $evil), array('start' => '-5'), array('order' => array(array('column' => $evil, 'dir' => $evil))), array('order' => 'x'), array('order' => array(array('column' => '99', 'dir' => 'asc, SLEEP(5)')))) as $bad) {
    $_REQUEST = array_replace($base, $bad);
    run('data_side_request_material');
    $all = implode(' ; ', array_column($sql, 0));
    check($sql && !preg_match("/OR '1'='1|DROP|SLEEP|-5/", $all) && preg_match('/ORDER BY a\.id DESC, \S+ (asc|desc) LIMIT \d+ ,\d+\s*$/i', preg_replace('/\s+/', ' ', end($sql)[0])), 'daftar injeksi lolos: ' . json_encode($bad));
}
$_REQUEST = $base;
while (ob_get_level() > 0) ob_end_clean();
echo "PASS Fase 10 batch 1: $cases pemeriksaan\n";
