<?php
// Audit Trail Fase 11 batch 2: adjustment_stock (7 endpoint).
// Controller, model daftar, dan recorder asli; DB, auth, loader, template, dan helper stok dimock.
// AUDIT_SRC (opsional) menunjuk folder modules lain, dipakai untuk membuktikan RED terhadap kode lama.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('FCPATH', dirname(__DIR__, 4) . '/');
$scenario = $events = $sql = $trace = $moves = array(); $cases = 0;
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
function get_name() { return 'Gudang Uji'; }
function get_list_user() { return array(7 => array('nama' => 'Petugas')); }
function html_escape($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function get_stock_material($m, $g) { return 5; }
function get_stock_material_packing($m, $g) { return 2; }
function move_warehouse_stok_adjustment($stock, $dari, $ke, $kode, $type)
{
    $GLOBALS['trace'][] = 'move';
    $GLOBALS['moves'][] = array('stock' => $stock, 'dari' => $dari, 'ke' => $ke, 'kode' => $kode, 'type' => $type, 'tx' => $GLOBALS['ci']->db->tx);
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
    function result() { return array_map(function ($r) { return (object) $r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function num_rows() { return count($this->rows); }
}
class Db
{
    public $tx = 'none';
    private function check() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); }
    function __call($n, $a) { return $this; }
    function escape($v) { return "'" . addslashes((string) $v) . "'"; }
    function escape_like_str($v) { return addslashes((string) $v); }
    private function table($t) { $t = explode(' ', trim($t))[0]; return in_array($t, $GLOBALS['scenario']['missing'], true) ? array() : ($GLOBALS['scenario']['tables'][$t] ?? array()); }
    function get_where($t, $w = array()) { $this->check(); $GLOBALS['sql'][] = array('get_where ' . $t . ' ' . json_encode($w), array()); return new Result($this->table($t)); }
    function query($sql, $bind = array())
    {
        $GLOBALS['sql'][] = array($sql, $bind); $this->check();
        if (strpos($sql, 'MAX(kode_trans)') !== false) return new Result(array(array('maxP' => 'TRA' . date('ym') . '0003')));
        if (strpos($sql, 'ms_material') !== false) return new Result($GLOBALS['scenario']['tables']['ms_material'] ?? array());
        if (strpos($sql, 'FROM warehouse b') !== false || strpos($sql, 'FROM  warehouse b') !== false) return new Result($GLOBALS['scenario']['tables']['urut'] ?? array());
        if (strpos($sql, 'FROM warehouse WHERE') !== false) return new Result($GLOBALS['scenario']['tables']['warehouse']);
        return new Result($GLOBALS['scenario']['tables']['adjustment']);
    }
    function insert($t, $d)
    {
        $GLOBALS['trace'][] = 'insert:' . $t;
        if (!empty($GLOBALS['scenario']['insert_exception'])) throw new RuntimeException('PRIVATE');
        return empty($GLOBALS['scenario']['insert_fail']);
    }
    function trans_begin() { $GLOBALS['trace'][] = 'begin'; $this->tx = 'open'; return true; }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { if (!empty($GLOBALS['scenario']['commit_fail'])) return false; $GLOBALS['trace'][] = 'commit'; $this->tx = 'committed'; return true; }
    function trans_rollback() { $GLOBALS['trace'][] = 'rollback'; $this->tx = 'rolledback'; return true; }
}
class Loader { function library() {} function model() {} function view($v, $d = array(), $return = false) { if ($return) return '<p>x</p>'; echo '<p>view</p>'; } }
class Input { function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); } }
class Session { function userdata($k = null) { return array('username' => 'tester', 'id_user' => 7); } }
class Tpl { function title($t) {} function set($k, $v) {} function render($v, $d = array()) { echo '<p>view</p>'; } }
class BF_Model { public $db, $auth, $input, $load, $uri, $session; function __construct() {} }
#[\AllowDynamicProperties]
class Admin_Controller {}
$base = getenv('AUDIT_SRC') ?: dirname(__DIR__, 2);
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require $base . '/adjustment_stock/models/Adjustment_stock_model.php';
require $base . '/adjustment_stock/controllers/Adjustment_stock.php';

$V = 'Adjustment_Stock.View'; $A = 'Adjustment_Stock.Add';
$defaultReq = array('draw' => '1', 'start' => '0', 'length' => '10', 'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc')), 'type' => '0', 'code_lv4' => '0');
$goodPost = array('adjustment_type' => 'plus', 'id_material' => '9', 'no_ba' => 'BA-01', 'qty_oke' => '1,000.50', 'keterangan' => 'koreksi', 'id_gudang_dari_m' => '0', 'id_gudang_ke_m' => '0', 'pic_m' => '', 'id_gudang_ke' => '3', 'pic' => 'Budi');
$mutasiPost = array('adjustment_type' => 'mutasi', 'id_material' => '9', 'no_ba' => 'BA-02', 'qty_oke' => '4', 'keterangan' => 'pindah', 'id_gudang_dari_m' => '3', 'id_gudang_ke_m' => '4', 'pic_m' => 'Sari', 'id_gudang_ke' => '0', 'pic' => '');

function run($method, $options = array(), $post = array(), $request = null, $segments = array())
{
    global $scenario, $events, $defaultReq;
    $scenario = $options + array(
        'perms' => array('Adjustment_Stock.View', 'Adjustment_Stock.Add'), 'missing' => array(),
        'tables' => array(
            'accessories' => array(array('id' => 9, 'stock_name' => 'PRIVATE barang', 'deleted_date' => null)),
            'warehouse' => array(array('id' => 3, 'kd_gudang' => 'G3', 'nm_gudang' => 'Gudang 3', 'urut2' => 1)),
            'urut' => array(array('urut2' => 1)),
            'warehouse_stock' => array(array('id_material' => 9, 'nm_material' => 'PRIVATE stok')),
            'ms_material' => array(array('satuan_packing' => 'dus', 'unit' => 'pcs')),
            'adjustment' => array(array('kode_trans' => 'TRA26120001', 'adjustment_type' => 'plus', 'nm_material' => 'PRIVATE barang', 'jumlah_mat' => 2, 'pic' => 'p', 'no_ba' => 'b', 'note' => 'n', 'created_by' => 7, 'created_date' => '2026-12-18 10:00:00')),
        ),
    );
    $events = $GLOBALS['sql'] = $GLOBALS['trace'] = $GLOBALS['moves'] = array(); $_POST = $post; $_REQUEST = $request ?? $defaultReq;
    $c = (new ReflectionClass('Adjustment_stock'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $db = new Db; $auth = new Auth; $input = new Input; $session = new Session; $load = new Loader;
    $c->db = $db; $c->auth = $auth; $c->input = $input; $c->session = $session; $c->load = $load; $c->template = new Tpl;
    $c->id_user = 7; $c->datetime = '2026-12-18 10:00:00';
    $c->uri = new class($segments) { private $s; function __construct($s) { $this->s = $s; } function segment($i) { return $this->s[$i] ?? null; } };
    $m = (new ReflectionClass('Adjustment_stock_model'))->newInstanceWithoutConstructor();
    $m->db = $db; $m->auth = $auth; $m->input = $input; $m->load = $load; $m->session = $session; $m->uri = $c->uri;
    $c->adjustment_stock_model = $m;
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); ob_start(); $error = null;
    try { $c->$method(); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > 1) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . " $error");
    check($events[0]['context']['module'] === 'adjustment_stock' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], $error, $out);
}
ob_start();

// endpoint: [method, izin yang cukup, post, request, segmen URL]
$endpoints = array(
    'index' => array('index', array($V), array(), null, array()),
    'data_side_adjustment' => array('data_side_adjustment', array($V), array(), null, array()),
    'add (form)' => array('add', array($A), array(), null, array()),
    'add (simpan)' => array('add', array($A), $goodPost, null, array()),
    'get_stock' => array('get_stock', array($V, $A), array(), null, array(3 => 'MT-01', 4 => '1', 5 => 'pcs_unit')),
    'list_gudang_ke' => array('list_gudang_ke', array($V, $A), array('gudang' => '3', 'tandax' => 'MOVE'), null, array()),
    'list_material' => array('list_material', array($V, $A), array(), null, array()),
    'list_material_stock' => array('list_material_stock', array($V, $A), array('gudang' => '3'), null, array()),
);
$all = array($V, $A);
foreach ($endpoints as $name => list($method, $allowed, $post, $req, $seg)) {
    // Tanpa izin: ditolak dan tercatat, tidak ada tulisan; setiap izin yang cukup berhasil.
    list($status, $data, $error) = run($method, array('perms' => array_values(array_diff($all, $allowed))), $post, $req, $seg);
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied' && !array_intersect($trace, array('begin', 'move')), "$name tanpa izin: $error");
    foreach ($allowed as $permission) {
        list($status, $data, $error) = run($method, array('perms' => array($permission)), $post, $req, $seg);
        check($status === 1 && $error === null && $data['outcome'] === 'success', "$name dengan $permission: $error " . json_encode($data));
    }
    // Kegagalan penulis audit tidak mengubah hasil bisnis.
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list($status, , $error, $out) = run($method, array($writer => true), $post, $req, $seg);
        check($error === null, "$name tahan $writer: $error");
        if ($method === 'add' && $post) check(json_decode($out, true)['status'] === 1 && in_array('commit', $trace, true), "$name $writer: simpan tetap berhasil");
    }
    // Exception bisnis diteruskan dan dicatat gagal.
    list($status, $data, $error) = run($method, array('exception' => true), $post, $req, $seg);
    check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE', "$name exception: $status $error");
}

// ---- add: simpan plus dan mutasi; urutan transaksi dan sukses setelah commit ----
$prefix = 'TRA' . date('ym');
foreach (array(array($goodPost, 'plus', null, 3), array($mutasiPost, 'mutasi', 3, 4)) as list($post, $type, $dari, $ke)) {
    list($status, $data, $error, $out) = run('add', array(), $post);
    $json = json_decode($out, true);
    check($status === 1 && $json['status'] === 1 && $data['id'] === $prefix . '0004' && $data['action'] === $type, "add $type berhasil: $out " . json_encode($data));
    check($trace === array('begin', 'insert:warehouse_adjustment', 'insert:warehouse_adjustment_detail', 'move', 'commit', 'history', 'audit'), "add $type urutan: " . implode(',', $trace));
    check($moves[0]['tx'] === 'open' && $moves[0]['dari'] === $dari && $moves[0]['ke'] === $ke && $moves[0]['type'] === $type && $moves[0]['kode'] === $prefix . '0004' && $moves[0]['stock'][0] === array('id' => 9, 'qty' => $post['qty_oke'] === '1,000.50' ? '1000.50' : '4'), "add $type pindah stok: " . json_encode($moves));
    check(strpos(json_encode($data), '1000') === false && strpos(json_encode($data), 'Budi') === false, "add $type metadata tanpa nominal/PIC");
}
// Kegagalan tulis: rollback, status 0, tanpa riwayat, dan audit gagal (bukan sukses).
foreach (array(
    array('commit_fail', 'commit_failed', array('begin', 'insert:warehouse_adjustment', 'insert:warehouse_adjustment_detail', 'move', 'rollback', 'audit')),
    array('status_fail', 'write_failed', array('begin', 'insert:warehouse_adjustment', 'insert:warehouse_adjustment_detail', 'move', 'rollback', 'audit')),
    array('insert_fail', 'write_failed', array('begin', 'insert:warehouse_adjustment', 'rollback', 'audit')),
) as list($flag, $reason, $expected)) {
    list($status, $data, $error, $out) = run('add', array($flag => true), $goodPost);
    check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && $trace === $expected && !isset($data['id']), "add $flag: " . implode(',', $trace) . " " . json_encode($data) . " $out");
}
foreach (array('move_exception', 'insert_exception') as $flag) {
    list($status, $data, $error) = run('add', array($flag => true), $goodPost);
    check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE' && in_array('rollback', $trace, true) && !in_array('commit', $trace, true) && !in_array('history', $trace, true), "add $flag rollback: " . implode(',', $trace));
}

// ---- add: input tidak sah ditolak sebelum transaksi; status 0 dan alasan tercatat ----
$bad = array(
    'tipe kosong' => array('adjustment_type' => ''),
    'tipe sembarang' => array('adjustment_type' => 'delete'),
    'tipe array' => array('adjustment_type' => array('plus')),
    'material injeksi' => array('id_material' => "9' OR '1'='1"),
    'material array' => array('id_material' => array('9')),
    'material kosong' => array('id_material' => ''),
    'qty nol' => array('qty_oke' => '0'),
    'qty negatif' => array('qty_oke' => '-5'),
    'qty huruf' => array('qty_oke' => 'abc'),
    'qty eksponen' => array('qty_oke' => '1e9'),
    'qty array' => array('qty_oke' => array('1')),
    'qty kosong' => array('qty_oke' => ''),
    'no ba kosong' => array('no_ba' => '   '),
    'no ba array' => array('no_ba' => array('x')),
    'no ba terlalu panjang' => array('no_ba' => str_repeat('x', 256)),
    'keterangan array' => array('keterangan' => array('x')),
    'pic array' => array('pic' => array('x')),
    'gudang tujuan 0' => array('id_gudang_ke' => '0x'),
    'gudang tujuan hilang' => array('id_gudang_ke' => null),
);
foreach ($bad as $label => $override) {
    $post = $override + $goodPost;
    foreach ($post as $k => $v) if ($v === null) unset($post[$k]);
    list($status, $data, $error, $out) = run('add', array(), $post);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !array_intersect($trace, array('begin', 'insert:warehouse_adjustment', 'move', 'commit', 'history')) && !$sql, "add tolak $label: " . json_encode($data) . implode(',', $trace));
}
foreach (array(
    'mutasi gudang sama' => array('id_gudang_dari_m' => '4', 'id_gudang_ke_m' => '4'),
    'mutasi asal injeksi' => array('id_gudang_dari_m' => "3' OR '1"),
    'mutasi tujuan hilang' => array('id_gudang_ke_m' => ''),
) as $label => $override) {
    list($status, $data, $error, $out) = run('add', array(), $override + $mutasiPost);
    check($status === 0 && $data['reason'] === 'invalid_input' && !array_intersect($trace, array('begin', 'move')) && !$sql, "add tolak $label");
}
list($status, $data) = run('add', array('missing' => array('accessories')), $goodPost);
check($status === 0 && $data['reason'] === 'material_not_found' && !array_intersect($trace, array('begin', 'move')), 'barang tidak ada');
list($status, $data) = run('add', array('missing' => array('warehouse')), $goodPost);
check($status === 0 && $data['reason'] === 'warehouse_not_found' && !array_intersect($trace, array('begin', 'move')), 'gudang tidak ada');
list($status, $data) = run('add', array('missing' => array('warehouse')), $mutasiPost);
check($status === 0 && $data['reason'] === 'warehouse_not_found' && !array_intersect($trace, array('begin', 'move')), 'gudang mutasi tidak ada');
// Pencarian barang/gudang memakai bilangan bulat, bukan teks mentah.
run('add', array(), $goodPost);
$lookups = $sql[0][0] . ' ' . $sql[1][0];
check(strpos($lookups, '"id":9') !== false && strpos($lookups, '"id":3') !== false && strpos($lookups, "'") === false, 'cek barang/gudang memakai integer: ' . $lookups);

// ---- get_stock / list_*: input tidak sah ditolak sebelum query; nilai selalu lewat binding ----
$evil = "1' OR '1'='1";
$badLookups = array(
    array('get_stock', array(), array(3 => "MT'01", 4 => '1')),
    array('get_stock', array(), array(3 => 'MT-01', 4 => $evil)),
    array('get_stock', array(), array(3 => 'MT-01', 4 => '1', 5 => "pcs_unit'")),
    array('get_stock', array(), array(3 => 'MT-01', 4 => '1', 5 => 'pcs_lain')),
    array('get_stock', array(), array()),
    array('list_gudang_ke', array('gudang' => $evil, 'tandax' => 'MOVE'), array()),
    array('list_gudang_ke', array('gudang' => '3', 'tandax' => "MOVE' OR '1"), array()),
    array('list_gudang_ke', array('gudang' => array('3')), array()),
    array('list_gudang_ke', array(), array()),
    array('list_material_stock', array('gudang' => $evil), array()),
    array('list_material_stock', array('gudang' => array('3')), array()),
    array('list_material_stock', array(), array()),
);
foreach ($badLookups as list($method, $post, $seg)) {
    list($status, $data, $error) = run($method, array(), $post, null, $seg);
    check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, "$method input " . json_encode($post + $seg) . " $error");
}
list($status, $data, $error, $out) = run('get_stock', array(), array(), null, array(3 => 'MT-01', 4 => '1', 5 => 'pcs_unit'));
check($status === 1 && $sql[0][1] === array('MT-01') && strpos($sql[0][0], 'MT-01') === false && json_decode($out, true)['stock'] == 5 && json_decode($out, true)['tanda'] === 'packing', 'get_stock binding dan hasil: ' . $out);
list(, , , $out) = run('get_stock', array(), array(), null, array(3 => 'MT-01', 4 => '1', 5 => 'dus_packing'));
check(json_decode($out, true)['stock'] == 2, 'get_stock gudang 1 packing');
list(, , , $out) = run('get_stock', array(), array(), null, array(3 => 'MT-01', 4 => '2'));
check(json_decode($out, true)['tanda'] === 'unit' && json_decode($out, true)['stock'] == 5, 'get_stock gudang lain');
list($status, $data, $error) = run('get_stock', array('tables' => array('ms_material' => array())), array(), null, array(3 => 'MT-99', 4 => '1'));
check($status === 0 && $error === '404' && $data['reason'] === 'not_found', 'get_stock barang tidak ada: ' . $error);
list($status, $data, $error, $out) = run('list_gudang_ke', array(), array('gudang' => '3', 'tandax' => 'MOVE'));
check($status === 1 && $sql[0][1] === array(3) && strpos($sql[0][0], '?') !== false && $data['row_count'] === 1, 'list_gudang_ke MOVE binding');
list(, $data, , $out) = run('list_gudang_ke', array(), array('gudang' => '3'));
check($sql[0][1] === array(3) && $sql[1][1] === array(1) && strpos($out, 'GUDANG 3') !== false, 'list_gudang_ke urut2 binding');
list(, , , $out) = run('list_gudang_ke', array('tables' => array('urut' => array(), 'warehouse' => array())), array('gudang' => '3'));
check(strpos($out, 'List Empty - Not Found') !== false, 'list_gudang_ke gudang tidak ada tidak error');
list(, , , $out) = run('list_gudang_ke', array(), array('gudang' => '0'));
check(strpos($out, 'List Empty') !== false && !$sql, 'list_gudang_ke gudang 0');
run('list_material_stock', array(), array('gudang' => '3'));
check(strpos($sql[0][0], '"a.id_gudang":3') !== false, 'list_material_stock integer: ' . $sql[0][0]);

// ---- keluaran HTML di-escape ----
$xss = '<img src=x onerror=alert(1)>';
list(, , , $out) = run('list_material', array('tables' => array('accessories' => array(array('id' => 9, 'stock_name' => $xss)))));
check(strpos($out, '<img') === false && strpos($out, '&lt;IMG') === false && strpos($out, '&lt;img') !== false, 'list_material escape: ' . $out);
list(, , , $out) = run('list_gudang_ke', array('tables' => array('warehouse' => array(array('id' => 4, 'nm_gudang' => $xss)))), array('gudang' => '3', 'tandax' => 'MOVE'));
check(strpos($out, '<IMG') === false && strpos($out, '<img') === false, 'list_gudang_ke escape: ' . $out);
list(, , , $out) = run('list_material_stock', array('tables' => array('warehouse_stock' => array(array('id_material' => 9, 'nm_material' => $xss)))), array('gudang' => '3'));
check(strpos($out, '<IMG') === false && strpos($out, '<img') === false, 'list_material_stock escape');
$row = array('kode_trans' => 'TRA26120001', 'adjustment_type' => 'plus', 'nm_material' => $xss, 'jumlah_mat' => 2, 'pic' => $xss, 'no_ba' => $xss, 'note' => $xss, 'created_by' => 7, 'created_date' => '2026-12-18 10:00:00');
list($status, , , $out) = run('data_side_adjustment', array('tables' => array('adjustment' => array($row))));
check($status === 1 && strpos($out, '<IMG') === false && strpos($out, '<img') === false && strpos($out, '&lt;IMG') !== false, 'daftar escape: ' . $out);

// ---- daftar: filter, urutan, dan batas masuk SQL hanya lewat nilai terkendali ----
foreach (array(array('type' => $evil), array('type' => 'bukan-tipe'), array('code_lv4' => $evil), array('code_lv4' => '9; DROP'), array('type' => array('plus'))) as $badRequest) {
    list($status, $data, $error) = run('data_side_adjustment', array(), array(), $badRequest + $defaultReq);
    check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, 'daftar input ' . json_encode($badRequest));
}
run('data_side_adjustment', array(), array(), array('type' => 'plus', 'code_lv4' => '9') + $defaultReq);
$last = end($sql)[0];
check(strpos($last, "a.adjustment_type='plus'") !== false && strpos($last, 'b.id_material=9') !== false && preg_match('/ORDER BY a\.id DESC, jumlah_mat|ORDER BY a\.id DESC, kode_trans ASC/', $last) === 1, 'daftar filter: ' . $last);
$weird = array('start' => '-5', 'length' => '-1', 'order' => array(array('column' => '99', 'dir' => 'asc; DROP TABLE x')), 'draw' => '7abc', 'search' => array('value' => "x' OR '1")) + $defaultReq;
list($status, , , $out) = run('data_side_adjustment', array(), array(), $weird);
$last = end($sql)[0];
check($status === 1 && strpos($last, 'ORDER BY a.id DESC, created_date ASC') !== false && strpos($last, 'LIMIT 0 ,10') !== false && strpos($last, 'DROP') === false && strpos($last, "x\\' OR") !== false && json_decode($out, true)['draw'] === 7, 'daftar order/limit aman: ' . $last);
$desc = array('order' => array(array('column' => '6', 'dir' => 'DESC')), 'length' => '50', 'start' => '20') + $defaultReq;
run('data_side_adjustment', array(), array(), $desc);
$last = end($sql)[0];
check(strpos($last, 'ORDER BY a.id DESC, jumlah_mat DESC') !== false && strpos($last, 'LIMIT 20 ,50') !== false, 'daftar desc: ' . $last);

echo ob_get_clean();
echo "PASS Batch2_audit_test.php ($cases cases)\n";
