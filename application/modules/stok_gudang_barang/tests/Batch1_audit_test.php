<?php
// Audit Trail Fase 11 batch 1: stok_gudang_barang (5 endpoint) dan costbook_stock (5 endpoint).
// Controller, model daftar, dan recorder asli; DB, auth, loader, template, dan PHPExcel fixture.
// AUDIT_SRC (opsional) menunjuk folder modules lain, dipakai untuk membuktikan RED terhadap kode lama.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('FCPATH', dirname(__DIR__, 4) . '/');
$scenario = $events = $sql = array(); $cases = 0; $rendered = array();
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
function get_name() { return 'Gudang Uji'; }
function getStokBarang($g) { return array(); }
function getStokBarangHistory($g, $d) { return array(); }
function get_list_satuan() { return array(); }
foreach (array('whiteCenterBold', 'whiteRightBold', 'whiteCenter', 'mainTitle', 'tableHeader', 'tableBodyCenter', 'tableBodyLeft', 'tableBodyRight') as $f) eval("function $f() { return array(); }");
function getColsChar($n) { return chr(64 + $n); }
class Sheet { function __call($n, $a) { return $this; } }
class PHPExcel { function getActiveSheet() { return new Sheet; } }
class PHPExcel_IOFactory { static function createWriter($x, $t) { return new class { function save($t) { $GLOBALS['saved'] = true; } }; } }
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
    private function check() { if (!empty($GLOBALS['scenario']['exception'])) throw new RuntimeException('PRIVATE'); }
    function __call($n, $a) { if ($n === 'where') $GLOBALS['sql'][] = array(json_encode($a), array()); return $this; }
    function escape($v) { return "'" . addslashes((string) $v) . "'"; }
    function escape_like_str($v) { return addslashes((string) $v); }
    function get($t = null) { $this->check(); return new Result($GLOBALS['scenario']['rows']); }
    function get_where($t, $w = array()) { $this->check(); return new Result($GLOBALS['scenario']['rows']); }
    function query($sql, $bind = array()) { $GLOBALS['sql'][] = array($sql, $bind); $this->check(); return new Result($GLOBALS['scenario']['rows']); }
}
class Loader { function library() {} function model() {} function view($v, $d = array(), $return = false) { if ($return) return '<p>x</p>'; echo '<p>view</p>'; } }
class Input { function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); } }
class Session { function userdata($k = null) { return array('username' => 'tester', 'id_user' => 7); } }
class Tpl { function title($t) {} function set($k, $v) { $GLOBALS['rendered'][$k] = $v; } function render($v, $d = array()) { echo '<p>view</p>'; } }
class BF_Model { public $db, $auth, $input, $load, $uri, $session; function __construct() {} }
#[\AllowDynamicProperties]
class Admin_Controller {}
$base = getenv('AUDIT_SRC') ?: dirname(__DIR__, 2);
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require $base . '/stok_gudang_barang/models/Stok_gudang_barang_model.php';
require $base . '/stok_gudang_barang/controllers/Stok_gudang_barang.php';
require $base . '/costbook_stock/controllers/Costbook_stock.php';

function run($class, $module, $method, $options = array(), $post = array(), $args = array())
{
    global $scenario, $events;
    $scenario = $options + array('perms' => array('StockGudangBarang.View', 'Costbook_Stock_Per_Item.View', 'Costbook_Stock_Neraca_Gudang.View'), 'rows' => array(array('id' => 1, 'nm' => 'PRIVATE barang', 'nm_category' => 'C', 'code' => 'K1', 'nama' => 'N', 'id_unit_packing' => 1, 'id_unit' => 1, 'konversi' => 1, 'code_lv4' => 9, 'id_accessories' => 9, 'nm_material' => 'M', 'kd_gudang_dari' => 'A', 'kd_gudang_ke' => 'B', 'jumlah_mat' => 1, 'qty_stock_awal' => 1, 'qty_stock_akhir' => 2, 'no_ipp' => 'X', 'ket' => 'k', 'update_by' => 7, 'update_date' => '2026-12-18')));
    $events = $GLOBALS['sql'] = $GLOBALS['rendered'] = array(); $_POST = $post; $GLOBALS['saved'] = false;
    $c = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $db = new Db; $auth = new Auth; $input = new Input; $session = new Session; $load = new Loader;
    $c->db = $db; $c->auth = $auth; $c->input = $input; $c->session = $session; $c->load = $load; $c->template = new Tpl;
    if ($class === 'Stok_gudang_barang') {
        $m = (new ReflectionClass('Stok_gudang_barang_model'))->newInstanceWithoutConstructor();
        $m->db = $db; $m->auth = $auth; $m->input = $input; $m->load = $load; $m->session = $session;
        $m->uri = new class { function segment($i) { return 'stok_gudang_barang'; } };
        $c->stok_gudang_barang_model = $m;
    }
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); ob_start(); $error = null;
    try { call_user_func_array(array($c, $method), $args); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > 1) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . " $error");
    check($events[0]['context']['module'] === $module && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], $error, $out);
}
ob_start();
$_REQUEST = array('draw' => '1', 'start' => '0', 'length' => '10', 'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc')),
    'date_filter' => '', 'id_category' => '0', 'id_warehouse' => '3');
$S = 'Stok_gudang_barang'; $C = 'Costbook_stock';
$SV = 'StockGudangBarang.View'; $PI = 'Costbook_Stock_Per_Item.View'; $NG = 'Costbook_Stock_Neraca_Gudang.View';

// endpoint: [kelas, modul, izin yang cukup, post, argumen URL]
$cm = array('periode_bulan' => '12', 'periode_tahun' => '2026', 'warehouse' => '3');
$endpoints = array(
    'S.index' => array($S, 'stok_gudang_barang', 'index', array($SV), array(), array()),
    'S.data_side_stock' => array($S, 'stok_gudang_barang', 'data_side_stock', array($SV), array(), array()),
    'S.modal_history' => array($S, 'stok_gudang_barang', 'modal_history', array($SV), array('gudang' => '3', 'material' => '9'), array()),
    'S.download_excel' => array($S, 'stok_gudang_barang', 'download_excel', array($SV), array(), array('3', '0', '0')),
    'S.download_excel_history' => array($S, 'stok_gudang_barang', 'download_excel_history', array($SV), array(), array('3', '9')),
    'C.per_item' => array($C, 'costbook_stock', 'per_item', array($PI), array(), array()),
    'C.neraca_gudang' => array($C, 'costbook_stock', 'neraca_gudang', array($NG, $PI), array(), array()),
    'C.change_warehouse' => array($C, 'costbook_stock', 'change_warehouse', array($PI), array('warehouse' => '3', 'tgl_from' => '2026-12-01', 'tgl_to' => '2026-12-31'), array()),
    'C.view_per_item' => array($C, 'costbook_stock', 'view_per_item', array($PI), array('id_material' => '9', 'id_gudang' => '3'), array()),
    'C.get_costbook_data' => array($C, 'costbook_stock', 'get_costbook_data', array($NG, $PI), $cm, array()),
);
$allPerms = array($SV, $PI, $NG);
foreach ($endpoints as $name => list($class, $module, $method, $allowed, $post, $args)) {
    // Tanpa izin: ditolak dan tercatat; setiap izin yang cukup berhasil.
    list($status, $data, $error) = run($class, $module, $method, array('perms' => array_values(array_diff($allPerms, $allowed))), $post, $args);
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied' && !$saved, "$name tanpa izin: $error");
    foreach ($allowed as $permission) {
        list($status, $data, $error) = run($class, $module, $method, array('perms' => array($permission)), $post, $args);
        check($status === 1 && $error === null && $data['outcome'] === 'success', "$name dengan $permission: $error " . json_encode($data));
    }
    // Kegagalan penulis audit tidak mengubah hasil bisnis.
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list($status, , $error, $out) = run($class, $module, $method, array($writer => true), $post, $args);
        check($error === null, "$name tahan $writer: $error");
    }
    // Exception bisnis diteruskan dan dicatat gagal.
    list($status, $data, $error) = run($class, $module, $method, array('exception' => true), $post, $args);
    check($name === 'S.index' || $name === 'C.neraca_gudang' || ($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE'), "$name exception: $status $error");
}
list(, $data) = run($S, 'stok_gudang_barang', 'download_excel', array(), array(), array('3', '0', '0'));
check($saved === true, 'unduh stok menulis file');
list(, $data) = run($S, 'stok_gudang_barang', 'download_excel_history', array(), array(), array('3', '9'));
check($saved === true && $data['row_count'] === 1, 'unduh history menulis file');

// Input tidak sah ditolak sebelum menyentuh DB, dan tidak pernah masuk ke SQL.
$evil = "1' OR '1'='1";
$bad = array(
    array($S, 'stok_gudang_barang', 'modal_history', array('gudang' => $evil, 'material' => '9'), array()),
    array($S, 'stok_gudang_barang', 'modal_history', array('gudang' => '3', 'material' => array('x')), array()),
    array($S, 'stok_gudang_barang', 'modal_history', array(), array()),
    array($S, 'stok_gudang_barang', 'download_excel', array(), array($evil, '0', '0')),
    array($S, 'stok_gudang_barang', 'download_excel', array(), array('3', $evil, '0')),
    array($S, 'stok_gudang_barang', 'download_excel', array(), array('3', '0', 'bukan-tanggal')),
    array($S, 'stok_gudang_barang', 'download_excel_history', array(), array('3', $evil)),
    array($S, 'stok_gudang_barang', 'download_excel_history', array(), array()),
    array($C, 'costbook_stock', 'change_warehouse', array('warehouse' => $evil), array()),
    array($C, 'costbook_stock', 'change_warehouse', array('warehouse' => '3', 'tgl_from' => "2026-12-01' OR '1", 'tgl_to' => '2026-12-31'), array()),
    array($C, 'costbook_stock', 'change_warehouse', array('tgl_from' => '2026-13-45', 'tgl_to' => '2026-12-31'), array()),
    array($C, 'costbook_stock', 'view_per_item', array('id_material' => $evil, 'id_gudang' => '3'), array()),
    array($C, 'costbook_stock', 'view_per_item', array('id_material' => '9'), array()),
    array($C, 'costbook_stock', 'get_costbook_data', array('periode_bulan' => '13', 'periode_tahun' => '2026'), array()),
    array($C, 'costbook_stock', 'get_costbook_data', array('periode_bulan' => '12', 'periode_tahun' => "2026' OR '1"), array()),
    array($C, 'costbook_stock', 'get_costbook_data', array('periode_bulan' => '12', 'periode_tahun' => '2026', 'warehouse' => $evil), array()),
);
foreach ($bad as list($class, $module, $method, $post, $args)) {
    list($status, $data, $error) = run($class, $module, $method, array(), $post, $args);
    check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql && !$saved, "$method input " . json_encode($post + $args) . " $error");
}
foreach (array(array('id_warehouse' => $evil), array('id_warehouse' => '3', 'id_category' => $evil), array('id_warehouse' => '3', 'date_filter' => '2026-12-01; DROP'), array('id_warehouse' => null)) as $badRequest) {
    $_REQUEST = array_replace($_REQUEST, $badRequest);
    list($status, $data, $error) = run($S, 'stok_gudang_barang', 'data_side_stock');
    check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, 'daftar input ' . json_encode($badRequest));
    $_REQUEST = array('draw' => '1', 'start' => '0', 'length' => '10', 'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc')), 'date_filter' => '', 'id_category' => '0', 'id_warehouse' => '3');
}

// Query: nilai pengguna selalu lewat binding, tidak pernah disisipkan ke teks SQL.
run($S, 'stok_gudang_barang', 'modal_history', array(), array('gudang' => '3', 'material' => '9'));
check(strpos($sql[0][0], '?') !== false && $sql[0][1] === array(3, 9), 'history memakai binding');
run($C, 'costbook_stock', 'get_costbook_data', array(), array('periode_bulan' => '7', 'periode_tahun' => '2026', 'warehouse' => '3'));
check(count($sql) === 2 && $sql[0][1] === array('07', '2026', 3, 3) && $sql[1][1] === array('07', '2026', 3, 3) && !preg_match('/2026|\b07\b/', $sql[0][0] . $sql[1][0]), 'neraca memakai binding');
run($C, 'costbook_stock', 'get_costbook_data', array(), array('periode_bulan' => '7', 'periode_tahun' => '2026', 'warehouse' => ''));
check($sql[0][1] === array('07', '2026') && $sql[1][1] === array('07', '2026'), 'neraca tanpa filter gudang');
run($C, 'costbook_stock', 'change_warehouse', array(), array('warehouse' => '3', 'tgl_from' => '2026-12-01', 'tgl_to' => '2026-12-31'));
check(strpos(implode(' ', array_column($sql, 0)), "'2026-12-01'") !== false, 'tanggal di-escape');

// Daftar server-side: pagination dan urutan dijinakkan di model.
$base = $_REQUEST;
foreach (array(array('start' => $evil), array('length' => $evil), array('start' => '-5'), array('length' => '-1'), array('order' => array(array('column' => $evil, 'dir' => $evil))), array('order' => array(array('column' => '99', 'dir' => 'asc, SLEEP(5)')))) as $badRequest) {
    $_REQUEST = array_replace($base, $badRequest);
    list($status, $data, $error) = run($S, 'stok_gudang_barang', 'data_side_stock');
    $all = preg_replace('/\s+/', ' ', end($sql)[0]);
    check($status === 1 && $error === null, 'daftar status ' . $status . ' ' . $error . json_encode($data));
    check(!preg_match("/OR '1'='1|DROP|SLEEP|-5|-1/", $all) && preg_match('/ORDER BY \S+ (ASC|DESC), a\.id ASC LIMIT \d+ ,\d+$/', trim($all)), 'daftar injeksi lolos: ' . json_encode($badRequest) . " $all");
}
$_REQUEST = $base;

// Metadata aman: hanya kunci yang diizinkan, id angka.
list(, $data) = run($S, 'stok_gudang_barang', 'modal_history', array(), array('gudang' => '3', 'material' => '9'));
check($data['id'] === '3' && $data['row_count'] === 1 && !array_diff(array_keys($data), array('id', 'action', 'row_count', 'reason', 'outcome', 'legacy_event_count')), 'metadata modal history ' . json_encode($data));
list(, $data) = run($C, 'costbook_stock', 'view_per_item', array(), array('id_material' => '9', 'id_gudang' => '3'));
check(!array_diff(array_keys($data), array('id', 'action', 'row_count', 'reason', 'outcome', 'legacy_event_count')) && $data['row_count'] === 1, 'metadata view per item');

while (ob_get_level() > 0) ob_end_clean();
echo "PASS Fase 11 batch 1: $cases pemeriksaan\n";
