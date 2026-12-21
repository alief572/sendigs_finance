<?php
// Audit Trail Fase 11 batch 4: outgoing_stok_atk penulis stok (request, request_to_subgudang, add, kurang_stock).
// Controller, model, dan recorder asli; DB, auth, loader, template, dan helper stok dimock.
// AUDIT_SRC (opsional) menunjuk folder modules lain, dipakai untuk membuktikan RED terhadap kode lama.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('FCPATH', dirname(__DIR__, 4) . '/');
$scenario = $events = $sql = $trace = $view = $inserts = array(); $cases = 0;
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
function get_name() { return 'Petugas Uji'; }
function get_list_user() { return array(7 => array('nama' => 'Petugas')); }
function get_inventory_lv4() { return array(9 => array('konversi' => 2)); }
function getStokMaterial($g) { return array(); }
function base_url($p = '') { return 'http://localhost/sendigs_finance/' . $p; }
function generateNoTransaksiStok() { return 'TRM26120009'; }
function generate_no_costbook() { return 'CBO-2026-12-000010'; }
function move_warehouse_stok($stock, $dari, $ke, $kode, $cc)
{
    $GLOBALS['trace'][] = 'move';
    $GLOBALS['moves'][] = array('stock' => $stock, 'dari' => $dari, 'ke' => $ke, 'kode' => $kode, 'tx' => $GLOBALS['ci']->db->tx);
    if (!empty($GLOBALS['scenario']['move_exception'])) throw new RuntimeException('PRIVATE');
}
class Denied extends RuntimeException {}
class NotFound extends RuntimeException {}
function show_error($m, $code = 500) { throw new NotFound((string) $code); }
class Auth { function restrict($p) { if (!has_permission($p)) throw new Denied($p); } function user_id() { return 7; } }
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
    public $tx = 'none';
    private function check() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); }
    function __call($n, $a) { return $this; }
    function escape_like_str($v) { return addslashes((string) $v); }
    function error() { return array('code' => 0, 'message' => ''); }
    private function table($t) { $t = explode(' ', trim($t))[0]; return in_array($t, $GLOBALS['scenario']['missing'], true) ? array() : ($GLOBALS['scenario']['tables'][$t] ?? array()); }
    function get_where($t, $w = array()) { $this->check(); $GLOBALS['sql'][] = array('get_where ' . $t . ' ' . json_encode($w), array()); return new Result($this->table($t)); }
    function get() { $this->check(); return new Result($GLOBALS['scenario']['tables']['get_rows']); }
    function query($sql, $bind = array())
    {
        $GLOBALS['sql'][] = array($sql, $bind); $this->check();
        if (strpos($sql, 'SUM(qty_stock)') !== false) return new Result(array(array('ttl_qty_sub' => 1, 'ttl_qty_prod' => 1, 'ttl_qty_pusat' => 1)));
        if (strpos($sql, '`desc` IN') !== false) return new Result(array(array('id' => 1, 'desc' => 'stok'), array('id' => 2, 'desc' => 'subgudang'), array('id' => 5, 'desc' => 'costcenter')));
        return new Result(array());
    }
    private function failing($t) { $f = $GLOBALS['scenario']['insert_fail'] ?? array(); return $f === true || in_array($t, (array) $f, true); }
    function insert($t, $d) { $GLOBALS['trace'][] = 'insert:' . $t; $GLOBALS['inserts'][$t][] = $d; return !$this->failing($t); }
    function insert_batch($t, $d)
    {
        if (!empty($GLOBALS['scenario']['batch_exception'])) throw new RuntimeException('PRIVATE');
        $GLOBALS['trace'][] = 'insert_batch:' . $t; $GLOBALS['inserts'][$t][] = $d;
        return $this->failing($t . '_batch') ? false : count($d);
    }
    function update($t, $d, $w = null)
    {
        if (!empty($GLOBALS['scenario']['update_exception'])) throw new RuntimeException('PRIVATE');
        $GLOBALS['trace'][] = 'update:' . $t; return empty($GLOBALS['scenario']['update_fail']);
    }
    function trans_begin() { $GLOBALS['trace'][] = 'begin'; $this->tx = 'open'; return true; }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { if (!empty($GLOBALS['scenario']['commit_fail'])) return false; $GLOBALS['trace'][] = 'commit'; $this->tx = 'committed'; return true; }
    function trans_rollback() { $GLOBALS['trace'][] = 'rollback'; $this->tx = 'rolledback'; return true; }
}
class Hris { function __call($n, $a) { return $this; } function get() { return new Result($GLOBALS['scenario']['tables']['dept']); } function query($q) { return new Result($GLOBALS['scenario']['tables']['dept']); } function error() { return array('code' => 0); } }
class Loader { function library() {} function model() {} function view($v, $d = array(), $return = false) { $GLOBALS['view'] = array($v, $d); echo '<p>view</p>'; } }
class Input { function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); } function get($k) { return $_GET[$k] ?? null; } }
class Session { public $userdata = array(); function userdata($k = null) { return array('username' => 'tester', 'id_user' => 7); } }
class Tpl { function title($t) {} function set($k, $v) {} function render($v, $d = array()) { $GLOBALS['view'] = array($v, $d); echo '<p>view</p>'; } }
class Output { public $body; function set_header($h) { return $this; } function set_output($b) { $this->body = $b; return $this; } }
class BF_Model { public $db, $auth, $input, $load, $uri, $session; function __construct() {} }
#[\AllowDynamicProperties]
class Admin_Controller {}
$base = getenv('AUDIT_SRC') ?: dirname(__DIR__, 2);
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require $base . '/outgoing_stok_atk/models/Outgoing_stok_atk_model.php';
require $base . '/outgoing_stok_atk/controllers/Outgoing_stok_atk.php';

$V = 'Outgoing_Stok_ATK.View'; $A = 'Outgoing_Stok_ATK.Add'; $M = 'Outgoing_Stok_ATK.Manage';
$kode = 'TRM26120009';
$goodRequest = array('id_dept' => 'DEP005', 'pic' => 'Budi', 'keterangan' => 'rutin', 'tanggal' => '2026-12-18', 'detail' => array(0 => array('id' => '9', 'sudah_request' => '5', 'ket_request' => 'Biasa'), 1 => array('id' => '9', 'sudah_request' => '', 'ket_request' => '')));
$goodAdd = array('id_uniq' => '5', 'detail' => array(array('id' => '21', 'code_material' => 'MAT-1', 'berat' => '1,000', 'code_material_aktual' => 'MAT-1', 'berat_aktual' => '900')));
$evil = "9' OR '1'='1";

function run($method, $options = array(), $post = array(), $args = array())
{
    global $scenario, $events;
    $scenario = $options + array(
        'perms' => array('Outgoing_Stok_ATK.View', 'Outgoing_Stok_ATK.Add', 'Outgoing_Stok_ATK.Manage'), 'missing' => array(),
        'tables' => array(
            'accessories' => array(array('id' => 9, 'stock_name' => 'PRIVATE pensil', 'deleted_date' => null)),
            'warehouse_stock' => array(array('id' => 1, 'id_material' => 9, 'id_gudang' => 1, 'qty_stock' => 100)),
            'warehouse_adjustment' => array(array('id' => 1, 'kode_trans' => 'TRM26120009', 'category' => 'outgoing stok', 'id_gudang_dari' => 1, 'id_gudang_ke' => '', 'deleted_date' => null, 'checked' => null)),
            'warehouse_adjustment_detail' => array(array('id' => 11, 'kode_trans' => 'TRM26120009', 'id_material' => 9, 'qty_oke' => 5)),
            'warehouse' => array(array('id' => 1, 'kd_gudang' => 'GP', 'nm_gudang' => 'Pusat')),
            'so_internal_spk' => array(array('id' => 5, 'kode_det' => 'SPK-01', 'id_gudang' => 2, 'id_costcenter' => 3, 'qty' => 1, 'id_so' => 1)),
            'so_internal_spk_material' => array(array('id' => 21, 'kode_det' => 'SPK-01')),
            'dept' => array(array('id' => 3, 'nama' => 'Sales', 'nm_comp' => 'PT X')),
            'get_rows' => array(array('nm_material' => 'Pensil', 'kode_material' => 'ATK-1', 'value_neraca' => 0, 'qty' => 0)),
        ),
    );
    $events = $GLOBALS['sql'] = $GLOBALS['trace'] = $GLOBALS['view'] = $GLOBALS['inserts'] = $GLOBALS['moves'] = array(); $_POST = $post; $_GET = array(); $_REQUEST = array();
    $c = (new ReflectionClass('Outgoing_stok_atk'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $db = new Db; $auth = new Auth; $input = new Input; $session = new Session; $load = new Loader; $hris = new Hris;
    $c->db = $db; $c->auth = $auth; $c->input = $input; $c->session = $session; $c->load = $load; $c->template = new Tpl; $c->output = new Output;
    foreach (array('hris' => $hris, 'id_user' => 7, 'datetime' => '2026-12-18 10:00:00') as $name => $value) {
        $prop = new ReflectionProperty($c, $name); $prop->setAccessible(true); $prop->setValue($c, $value);
    }
    $c->uri = new class { function segment($i) { return null; } };
    $m = (new ReflectionClass('Outgoing_stok_atk_model'))->newInstanceWithoutConstructor();
    $m->db = $db; $m->auth = $auth; $m->input = $input; $m->load = $load; $m->session = $session; $m->uri = $c->uri;
    $c->outgoing_stok_atk_model = $m;
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); ob_start(); $error = null;
    try { call_user_func_array(array($c, $method), $args); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > 1) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . " $error");
    check($events[0]['context']['module'] === 'outgoing_stok_atk' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], $error, $out);
}
function wrote() { return array_intersect($GLOBALS['trace'], array('begin', 'move', 'commit', 'history')) || preg_grep('/^(insert|insert_batch|update):/', $GLOBALS['trace']); }
ob_start();

// endpoint: [method, izin yang cukup, post, args, hasil bila DB melempar exception]
$endpoints = array(
    'request (form)' => array('request', array($A), array(), array(), true),
    'request (simpan)' => array('request', array($A), $goodRequest, array(), true),
    'request_to_subgudang' => array('request_to_subgudang', array($A), array('id' => '5'), array(), true),
    'add (form)' => array('add', array($A), array(), array('5'), true),
    'add (simpan)' => array('add', array($A), $goodAdd, array(), true),
    'kurang_stock' => array('kurang_stock', array($M), array('kode_trans' => $kode), array(), true),
);
$all = array($V, $A, $M);
foreach ($endpoints as $name => list($method, $allowed, $post, $args)) {
    // Tanpa izin yang cukup (termasuk hanya View): ditolak dan tercatat, tidak ada yang ditulis.
    list($status, $data, $error) = run($method, array('perms' => array_values(array_diff($all, $allowed))), $post, $args);
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied' && !wrote() && !$sql, "$name tanpa izin: $error");
    foreach ($allowed as $permission) {
        list($status, $data, $error) = run($method, array('perms' => array($permission)), $post, $args);
        check($status === 1 && $error === null && $data['outcome'] === 'success', "$name dengan $permission: $error " . json_encode($data));
    }
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list($status, , $error, $out) = run($method, array($writer => true), $post, $args);
        check($error === null, "$name tahan $writer: $error");
        if ($post && $method !== 'request_to_subgudang') check(in_array('commit', $GLOBALS['trace'], true), "$name $writer: simpan tetap berhasil");
    }
    list($status, $data, $error) = run($method, array('exception' => true), $post, $args);
    check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE' && !wrote(), "$name exception: $status " . json_encode($data) . " $error");
}
list($status, $data, $error) = run('request', array('perms' => array($V, $M)), $goodRequest);
check($status === 0 && $error === 'denied' && !wrote(), 'request tanpa Add ditolak walau View dan Manage');
list($status, $data, $error) = run('kurang_stock', array('perms' => array($V, $A)), array('kode_trans' => $kode));
check($status === 0 && $error === 'denied' && !wrote(), 'kurang_stock tanpa Manage ditolak walau View dan Add');

// ================= request: simpan =================
list($status, $data, $error, $out) = run('request', array(), $goodRequest);
check($status === 1 && json_decode($out, true)['status'] === 1 && $data['id'] === $kode && $data['action'] === 'create' && $data['row_count'] === 1, 'request berhasil: ' . $out . json_encode($data));
check($trace === array('begin', 'insert:warehouse_adjustment', 'insert_batch:warehouse_adjustment_detail', 'insert:tr_cost_book', 'insert:tr_cost_book', 'insert:price_book_produksi', 'move', 'commit', 'history', 'audit'), 'request urutan: ' . implode(',', $trace));
check($moves[0]['tx'] === 'open' && $moves[0]['stock'] === array(0 => array('id' => 9, 'qty' => '5')) && $moves[0]['dari'] === 1 && $moves[0]['kode'] === $kode, 'request pindah stok di dalam transaksi: ' . json_encode($moves));
$h = $inserts['warehouse_adjustment'][0]; $d = $inserts['warehouse_adjustment_detail'][0];
check($h['kode_trans'] === $kode && $h['category'] === 'outgoing stok' && $h['id_dept'] === 'DEP005' && $h['tanggal'] === '2026-12-18' && $h['jumlah_mat'] == 5 && count($d) === 1 && $d[0]['kode_trans'] === $kode && $d[0]['id_material'] === 9 && $d[0]['keterangan'] === 'biasa', 'request data tersimpan: ' . json_encode(array($h, $d)));
check(strpos(json_encode($data), 'Budi') === false && strpos(json_encode($data), '"5"') === false, 'request metadata tanpa PIC/qty');
// Semua nilai lewat binding; tidak ada id barang yang disisipkan ke teks SQL.
$bound = array_values(array_filter($sql, function ($q) { return strpos($q[0], 'get_where') !== 0 && strpos($q[0], '?') !== false; }));
check(count($bound) === 4 && $bound[0][1] === array(9, 21, 21) && $bound[1][1] === array(9, 1, 2) && $bound[2][1] === array(9, 5) && $bound[3][1] === array(9), 'request binding: ' . json_encode(array_column($bound, 1)));
foreach ($sql as $q) { if (strpos($q[0], 'get_where') !== 0) check(!preg_match("/id_material = '?9/", $q[0]), 'id barang tidak disisipkan: ' . $q[0]); }
list($status, $data, , $out) = run('request', array(), $goodRequest);
$pusat = array_values(array_filter($sql, function ($q) { return strpos($q[0], 'id_gudang = 1') !== false; }));
check(count($pusat) === 1 && $pusat[0][1] === array(9), 'request pusat binding');

// Stok kurang ditolak sebelum menulis apa pun.
list($status, $data, , $out) = run('request', array('tables' => array('accessories' => array(array('id' => 9, 'deleted_date' => null)), 'warehouse_stock' => array(array('id' => 1, 'qty_stock' => 1)), 'dept' => array(array('id' => 3)))), $goodRequest);
check($status === 0 && $data['reason'] === 'insufficient_stock' && json_decode($out, true)['pesan'] === 'Sorry, the stock is less than the request !' && !wrote(), 'stok kurang');
// Kegagalan tulis: rollback, tidak ada riwayat/commit, status 0, tercatat gagal.
$base = array('begin', 'insert:warehouse_adjustment', 'insert_batch:warehouse_adjustment_detail');
foreach (array(
    array(array('insert_fail' => array('warehouse_adjustment')), 'write_failed', array('begin', 'insert:warehouse_adjustment', 'rollback', 'audit')),
    array(array('insert_fail' => array('warehouse_adjustment_detail_batch')), 'write_failed', array_merge($base, array('rollback', 'audit'))),
    array(array('insert_fail' => array('tr_cost_book')), 'write_failed', array_merge($base, array('insert:tr_cost_book', 'rollback', 'audit'))),
    array(array('insert_fail' => array('price_book_produksi')), 'write_failed', array_merge($base, array('insert:tr_cost_book', 'insert:tr_cost_book', 'insert:price_book_produksi', 'rollback', 'audit'))),
    array(array('status_fail' => true), 'write_failed', array_merge($base, array('insert:tr_cost_book', 'insert:tr_cost_book', 'insert:price_book_produksi', 'move', 'rollback', 'audit'))),
    array(array('commit_fail' => true), 'commit_failed', array_merge($base, array('insert:tr_cost_book', 'insert:tr_cost_book', 'insert:price_book_produksi', 'move', 'rollback', 'audit'))),
) as list($flags, $reason, $expected)) {
    list($status, $data, $error, $out) = run('request', $flags, $goodRequest);
    check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && $trace === $expected && !isset($data['id']), 'request gagal ' . json_encode($flags) . ': ' . implode(',', $trace) . " $out");
}
list($status, $data, $error) = run('request', array('move_exception' => true), $goodRequest);
check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE' && in_array('rollback', $trace, true) && !array_intersect($trace, array('commit', 'history')), 'request exception tengah transaksi: ' . implode(',', $trace));
// Input tidak sah: ditolak sebelum database disentuh; injeksi id barang tidak pernah tersimpan.
$bad = array(
    'dept injeksi' => array('id_dept' => $evil) + $goodRequest,
    'dept array' => array('id_dept' => array('3')) + $goodRequest,
    'pic array' => array('pic' => array('x')) + $goodRequest,
    'pic panjang' => array('pic' => str_repeat('x', 101)) + $goodRequest,
    'keterangan array' => array('keterangan' => array('x')) + $goodRequest,
    'tanggal sembarang' => array('tanggal' => 'bukan tanggal') + $goodRequest,
    'tanggal array' => array('tanggal' => array('2026-12-18')) + $goodRequest,
    'tanpa detail' => array('detail' => null) + $goodRequest,
    'detail bukan array' => array('detail' => 'x') + $goodRequest,
    'id barang injeksi' => array('detail' => array(array('id' => $evil, 'sudah_request' => '5', 'ket_request' => ''))) + $goodRequest,
    'id barang array' => array('detail' => array(array('id' => array('9'), 'sudah_request' => '5', 'ket_request' => ''))) + $goodRequest,
    'qty huruf' => array('detail' => array(array('id' => '9', 'sudah_request' => 'abc', 'ket_request' => ''))) + $goodRequest,
    'qty negatif' => array('detail' => array(array('id' => '9', 'sudah_request' => '-1', 'ket_request' => ''))) + $goodRequest,
    'qty eksponen' => array('detail' => array(array('id' => '9', 'sudah_request' => '1e9', 'ket_request' => ''))) + $goodRequest,
    'qty array' => array('detail' => array(array('id' => '9', 'sudah_request' => array('5'), 'ket_request' => ''))) + $goodRequest,
    'ket array' => array('detail' => array(array('id' => '9', 'sudah_request' => '5', 'ket_request' => array('x')))) + $goodRequest,
    'semua qty kosong' => array('detail' => array(array('id' => '9', 'sudah_request' => '', 'ket_request' => ''), array('id' => '9', 'sudah_request' => '0', 'ket_request' => ''))) + $goodRequest,
);
foreach ($bad as $label => $post) {
    list($status, $data, $error, $out) = run('request', array(), $post);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !wrote() && !$sql, "request tolak $label: " . json_encode($data) . implode(',', $trace));
}
list($status, $data) = run('request', array('tables' => array('dept' => array())), $goodRequest);
check($status === 0 && $data['reason'] === 'department_not_found' && !wrote(), 'department tidak ada');
list($status, $data) = run('request', array('missing' => array('accessories')), $goodRequest);
check($status === 0 && $data['reason'] === 'material_not_found' && !wrote(), 'barang tidak ada');
list($status, $data) = run('request');
check($status === 1 && $GLOBALS['view'][0] === 'request' && !wrote(), 'request form menampilkan view');

// ================= request_to_subgudang =================
list($status, $data, $error, $out) = run('request_to_subgudang', array(), array('id' => '5'));
check($status === 1 && json_decode($out, true) === array('id' => 5, 'kode_det' => 'SPK-01') && $data['id'] === '5' && $data['action'] === 'update' && $trace === array('update:so_internal_spk', 'audit'), 'request_to_subgudang berhasil: ' . $out . implode(',', $trace));
foreach (array(array('id' => $evil), array('id' => array('5')), array()) as $post) {
    list($status, $data, $error) = run('request_to_subgudang', array(), $post);
    check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !wrote() && !$sql, 'request_to_subgudang input ' . json_encode($post));
}
list($status, $data, $error) = run('request_to_subgudang', array('missing' => array('so_internal_spk')), array('id' => '5'));
check($status === 0 && $error === '404' && $data['reason'] === 'not_found' && !wrote(), 'request_to_subgudang tidak ada');
list($status, $data, $error) = run('request_to_subgudang', array('update_fail' => true), array('id' => '5'));
check($status === 0 && $error === '500' && $data['reason'] === 'write_failed', 'request_to_subgudang gagal tulis dicatat gagal');

// ================= add =================
list($status, $data, $error, $out) = run('add', array(), $goodAdd);
check($status === 1 && json_decode($out, true)['status'] === 1 && $data['id'] === '5' && $data['action'] === 'create' && $data['row_count'] === 1, 'add berhasil: ' . $out . json_encode($data));
check($trace === array('begin', 'insert_batch:so_internal_spk_material_pengeluaran', 'update:so_internal_spk', 'commit', 'history', 'audit'), 'add urutan: ' . implode(',', $trace));
$row = $inserts['so_internal_spk_material_pengeluaran'][0][0];
check($row['id_det_spk'] === 21 && $row['weight'] === '1000' && $row['weight_aktual'] === '900' && $row['gudang'] === 'produksi' && $row['code_material'] === 'MAT-1', 'add data tersimpan: ' . json_encode($row));
check(strpos(json_encode($data), '1000') === false && strpos(json_encode($data), '900') === false, 'add metadata tanpa berat');
foreach (array(
    array(array('insert_fail' => array('so_internal_spk_material_pengeluaran_batch')), 'write_failed', array('begin', 'insert_batch:so_internal_spk_material_pengeluaran', 'rollback', 'audit')),
    array(array('update_fail' => true), 'write_failed', array('begin', 'insert_batch:so_internal_spk_material_pengeluaran', 'update:so_internal_spk', 'rollback', 'audit')),
    array(array('status_fail' => true), 'write_failed', array('begin', 'insert_batch:so_internal_spk_material_pengeluaran', 'update:so_internal_spk', 'rollback', 'audit')),
    array(array('commit_fail' => true), 'commit_failed', array('begin', 'insert_batch:so_internal_spk_material_pengeluaran', 'update:so_internal_spk', 'rollback', 'audit')),
) as list($flags, $reason, $expected)) {
    list($status, $data, $error, $out) = run('add', $flags, $goodAdd);
    check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && $trace === $expected, 'add gagal ' . json_encode($flags) . ': ' . implode(',', $trace));
}
list($status, $data, $error) = run('add', array('batch_exception' => true), $goodAdd);
check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE' && $trace === array('begin', 'rollback', 'audit'), 'add exception tengah transaksi: ' . implode(',', $trace));
$badAdd = array(
    'id spk injeksi' => array('id_uniq' => $evil) + $goodAdd,
    'id spk array' => array('id_uniq' => array('5')) + $goodAdd,
    'tanpa detail' => array('detail' => null) + $goodAdd,
    'detail kosong' => array('detail' => array()) + $goodAdd,
    'id baris milik SPK lain' => array('detail' => array(array('id' => '99') + $goodAdd['detail'][0])) + $goodAdd,
    'id baris injeksi' => array('detail' => array(array('id' => $evil) + $goodAdd['detail'][0])) + $goodAdd,
    'kode material injeksi' => array('detail' => array(array('code_material' => "M' OR '1") + $goodAdd['detail'][0])) + $goodAdd,
    'kode aktual array' => array('detail' => array(array('code_material_aktual' => array('M')) + $goodAdd['detail'][0])) + $goodAdd,
    'berat huruf' => array('detail' => array(array('berat' => 'abc') + $goodAdd['detail'][0])) + $goodAdd,
    'berat aktual negatif' => array('detail' => array(array('berat_aktual' => '-1') + $goodAdd['detail'][0])) + $goodAdd,
    'baris bukan array' => array('detail' => array('x')) + $goodAdd,
);
foreach ($badAdd as $label => $post) {
    list($status, $data, $error, $out) = run('add', array(), $post);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !wrote(), "add tolak $label: " . json_encode($data));
}
list($status, $data) = run('add', array('missing' => array('so_internal_spk')), $goodAdd);
check($status === 0 && $data['reason'] === 'not_found' && !wrote(), 'add SPK tidak ada');
list($status, $data, $error) = run('add', array(), array(), array('5'));
check($status === 1 && $GLOBALS['view'][0] === 'add' && !wrote(), 'add form menampilkan view');
foreach (array(array($evil), array(null), array(array('5'))) as $args) {
    list($status, $data, $error) = run('add', array(), array(), $args);
    check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, 'add form parameter ' . json_encode($args));
}
list($status, $data, $error) = run('add', array('missing' => array('so_internal_spk')), array(), array('5'));
check($status === 0 && $error === '404' && $data['reason'] === 'not_found', 'add form SPK tidak ada');

// ================= kurang_stock =================
list($status, $data, $error, $out) = run('kurang_stock', array(), array('kode_trans' => $kode));
check($status === 1 && $out === '1' && $data['id'] === $kode && $data['action'] === 'update' && $data['row_count'] === 1 && $trace === array('begin', 'update:warehouse_stock', 'insert:warehouse_history', 'commit', 'audit'), 'kurang_stock berhasil: ' . $out . implode(',', $trace));
check(strpos($sql[0][0], '"category":"outgoing stok"') !== false, 'kurang_stock dibatasi kategori: ' . $sql[0][0]);
$hist = $inserts['warehouse_history'][0];
check($hist['id_material'] === 9 && $hist['qty_stock_awal'] === 100 && $hist['qty_stock_akhir'] === 95 && $hist['no_ipp'] === $kode && $hist['kd_gudang_ke'] === 'GP' && $hist['ket'] === 'pengurangan gudang', 'kurang_stock riwayat: ' . json_encode($hist));
// Gudang tujuan kosong (seperti data outgoing nyata) tidak lagi memicu error PHP, kd_gudang_ke menjadi null.
list($status, $data, $error, $out) = run('kurang_stock', array('missing' => array('warehouse')), array('kode_trans' => $kode));
check($status === 1 && $out === '1' && $inserts['warehouse_history'][0]['kd_gudang_ke'] === null && $inserts['warehouse_history'][0]['kd_gudang'] === null, 'kurang_stock tanpa gudang tujuan');
foreach (array(
    array(array('update_fail' => true), 'write_failed', array('begin', 'update:warehouse_stock', 'rollback', 'audit')),
    array(array('insert_fail' => array('warehouse_history')), 'write_failed', array('begin', 'update:warehouse_stock', 'insert:warehouse_history', 'rollback', 'audit')),
    array(array('status_fail' => true), 'write_failed', array('begin', 'update:warehouse_stock', 'insert:warehouse_history', 'rollback', 'audit')),
    array(array('commit_fail' => true), 'commit_failed', array('begin', 'update:warehouse_stock', 'insert:warehouse_history', 'rollback', 'audit')),
    array(array('missing' => array('warehouse_stock')), 'stock_not_found', array('begin', 'rollback', 'audit')),
    array(array('missing' => array('accessories')), 'stock_not_found', array('begin', 'rollback', 'audit')),
) as list($flags, $reason, $expected)) {
    list($status, $data, $error, $out) = run('kurang_stock', $flags, array('kode_trans' => $kode));
    check($status === 0 && $out === '0' && $data['reason'] === $reason && $trace === $expected, 'kurang_stock gagal ' . json_encode($flags) . ': ' . implode(',', $trace) . " [$out]");
}
list($status, $data, $error, $out) = run('kurang_stock', array('update_exception' => true), array('kode_trans' => $kode));
check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE' && $trace === array('begin', 'rollback', 'audit') && $out === '', 'kurang_stock exception tengah transaksi: ' . implode(',', $trace));
foreach (array(array('kode_trans' => $evil), array('kode_trans' => array($kode)), array()) as $post) {
    list($status, $data, $error, $out) = run('kurang_stock', array(), $post);
    check($status === 0 && $out === '0' && $data['reason'] === 'invalid_input' && !wrote() && !$sql, 'kurang_stock input ' . json_encode($post));
}
foreach (array('warehouse_adjustment', 'warehouse_adjustment_detail') as $missing) {
    list($status, $data, $error, $out) = run('kurang_stock', array('missing' => array($missing)), array('kode_trans' => $kode));
    check($status === 0 && $out === '0' && $data['reason'] === 'not_found' && !wrote(), "kurang_stock $missing tidak ada");
}

echo ob_get_clean();
echo "PASS Batch4_audit_test.php ($cases cases)\n";
