<?php
// Audit Trail Fase 12 batch 1: accessories (6 endpoint).
// Controller, model daftar, dan recorder asli; DB, auth, loader, template, dan PHPExcel dimock.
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
function get_name() { return 'petugas'; }
function site_url($p = '') { return '/' . $p; }
function html_escape($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function get_list_satuan() { return array(); }
function get_inventory_lv3() { return array(); }
function get_inventory_lv2() { return array(); }
function get_list_inventory_lv1($x) { return array(); }
foreach (array('whiteCenterBold', 'whiteRightBold', 'whiteCenter', 'mainTitle', 'tableHeader', 'tableBodyCenter', 'tableBodyLeft', 'tableBodyRight') as $f) eval("function $f() { return array(); }");
function getColsChar($n) { return chr(64 + $n); }
class Sheet { function __call($n, $a) { return $this; } }
class PHPExcel { function getActiveSheet() { return new Sheet; } }
class PHPExcel_IOFactory { static function createWriter($x, $t) { return new class { function save($t) { $GLOBALS['trace'][] = 'excel_saved'; } }; } }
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
    function escape($v) { return "'" . addslashes((string) $v) . "'"; }
    function escape_like_str($v) { return addslashes((string) $v); }
    function get($t = null) { $this->check(); return new Result($GLOBALS['scenario']['tables']['accessories']); }
    function get_where($t, $w = array())
    {
        $this->check(); $GLOBALS['sql'][] = array('get_where ' . $t . ' ' . json_encode($w), array());
        return new Result(in_array($t, $GLOBALS['scenario']['missing'], true) ? array() : ($GLOBALS['scenario']['tables'][$t] ?? array()));
    }
    function query($sql, $bind = array()) { $GLOBALS['sql'][] = array($sql, $bind); $this->check(); return new Result($GLOBALS['scenario']['tables']['list']); }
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
    function trans_begin() { $GLOBALS['trace'][] = 'begin'; return true; }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { if (!empty($GLOBALS['scenario']['commit_fail'])) return false; $GLOBALS['trace'][] = 'commit'; return true; }
    function trans_rollback() { $GLOBALS['trace'][] = 'rollback'; return true; }
}
class Acc { function __call($n, $a) { return $this; } function get() { return new Result($GLOBALS['scenario']['tables']['coa']); } }
class Loader { function library() {} function model() {} function view($v, $d = array(), $return = false) { if ($return) return '<p>x</p>'; echo '<p>view</p>'; } }
class Input { function post($k = null) { return $k === null ? ($_POST ?: false) : ($_POST[$k] ?? null); } }
class Session { function userdata($k = null) { return array('username' => 'tester', 'id_user' => 7); } }
class Tpl { function title($t) {} function page_icon($t) {} function set($k, $v) {} function render($v, $d = array()) { echo '<p>view</p>'; } }
class BF_Model { public $db, $auth, $input, $load, $uri, $session; function __construct() {} }
#[\AllowDynamicProperties]
class Admin_Controller {}
$base = getenv('AUDIT_SRC') ?: dirname(__DIR__, 2);
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require $base . '/accessories/models/Accessories_model.php';
require $base . '/accessories/controllers/Accessories.php';

$V = 'Master_Indirect.View'; $A = 'Master_Indirect.Add'; $M = 'Master_Indirect.Manage'; $D = 'Master_Indirect.Delete';
$all = array($V, $A, $M, $D);
$defaultReq = array('draw' => '1', 'start' => '0', 'length' => '10', 'id_category' => '2', 'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc')));
$goodPost = array('id' => '', 'id_category' => '2', 'id_stock' => 'ACC-001', 'stock_name' => 'Pulpen PRIVATE', 'trade_name' => ' Standard ', 'brand' => ' MERK ', 'spec' => ' Biru ', 'id_unit_gudang' => '3', 'konversi' => '1,000.50', 'id_unit' => '4', 'min_order' => '1,200', 'coa' => '5-1000', 'status' => '1');
$editPost = array('id' => '9', 'status' => '0') + $goodPost;

function run($method, $options = array(), $post = array(), $request = null, $segments = array(), $args = array())
{
    global $scenario, $events, $defaultReq;
    $scenario = $options + array(
        'perms' => array('Master_Indirect.View', 'Master_Indirect.Add', 'Master_Indirect.Manage', 'Master_Indirect.Delete'), 'missing' => array(),
        'tables' => array(
            'accessories' => array(array('id' => 9, 'stock_name' => 'PRIVATE barang', 'id_stock' => 'A', 'deleted_date' => null)),
            'accessories_category' => array(array('id' => 2, 'nm_category' => 'Cat')),
            'ms_satuan' => array(),
            'coa' => array(array('no_perkiraan' => '5-1000', 'nama' => 'Beban')),
            'list' => array(array('id' => 9, 'id_stock' => 'A-1', 'stock_name' => 'pulpen', 'nm_category' => '<b>cat</b>', 'trade_name' => '<script>x</script>', 'brand' => '<i>b</i>', 'spec' => '<u>s</u>', 'status' => '1', 'updated_by' => 7, 'created_by' => 7, 'updated_date' => '2026-12-18 10:00:00', 'created_date' => '2026-12-18 10:00:00', 'nomor' => 1, 'min_stok' => 1, 'max_stok' => 2, 'konversi' => 1, 'id_unit' => 1, 'id_unit_gudang' => 1)),
        ),
    );
    $events = $GLOBALS['sql'] = $GLOBALS['trace'] = $GLOBALS['written'] = array(); $_POST = $post; $_REQUEST = $request ?? $defaultReq;
    $c = (new ReflectionClass('Accessories'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    foreach (array('id_user' => 7, 'datetime' => '2026-12-18 10:00:00') as $k => $v) { $p = new ReflectionProperty('Accessories', $k); $p->setAccessible(true); $p->setValue($c, $v); }
    $db = new Db; $auth = new Auth; $input = new Input; $session = new Session; $load = new Loader;
    $c->db = $db; $c->auth = $auth; $c->input = $input; $c->session = $session; $c->load = $load; $c->template = new Tpl;
    $c->uri = new class($segments) { private $s; function __construct($s) { $this->s = $s; } function segment($i) { return $this->s[$i] ?? null; } };
    $m = (new ReflectionClass('Accessories_model'))->newInstanceWithoutConstructor();
    $m->db = $db; $m->auth = $auth; $m->input = $input; $m->load = $load; $m->session = $session; $m->uri = $c->uri;
    $ap = new ReflectionProperty('Accessories_model', 'accounting'); $ap->setAccessible(true); $ap->setValue($m, new Acc);
    $c->accessories_model = $m;
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); ob_start(); $error = null;
    try { $c->$method(...$args); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > 1) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . " $error " . json_encode($options) . " out=" . $out);
    check($events[0]['context']['module'] === 'accessories' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], $error, $out);
}
ob_start();

// endpoint: [method, izin yang cukup, post, request, segmen URL, argumen]
$endpoints = array(
    'index' => array('index', array($V), array(), null, array(), array()),
    'data_side_accessories' => array('data_side_accessories', array($V), array(), null, array(), array()),
    'add (form baru)' => array('add', array($A), array(), null, array(), array()),
    'add (form edit)' => array('add', array($M), array(), null, array(3 => '9'), array()),
    'add (form view)' => array('add', array($V), array(), null, array(3 => '9', 4 => 'view'), array()),
    'add (simpan baru)' => array('add', array($A), $goodPost, null, array(), array()),
    'add (simpan edit)' => array('add', array($M), $editPost, null, array(), array()),
    'detail' => array('detail', array($V), array(), null, array(), array('9')),
    'hapus' => array('hapus', array($D), array('id' => '9'), null, array(), array()),
    'download_excel' => array('download_excel', array($V), array(), null, array(), array()),
);
foreach ($endpoints as $name => list($method, $allowed, $post, $req, $seg, $args)) {
    // Tanpa izin: ditolak dan tercatat, tidak ada tulisan; setiap izin yang cukup berhasil.
    list($status, $data, $error) = run($method, array('perms' => array_values(array_diff($all, $allowed))), $post, $req, $seg, $args);
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied' && !array_intersect($trace, array('begin', 'insert:accessories', 'update:accessories', 'excel_saved')), "$name tanpa izin: $error");
    foreach ($allowed as $permission) {
        list($status, $data, $error) = run($method, array('perms' => array($permission)), $post, $req, $seg, $args);
        check($status === 1 && $error === null && $data['outcome'] === 'success', "$name dengan $permission: $error " . json_encode($data));
    }
    // Izin lain yang tidak relevan tidak cukup.
    foreach (array_diff($all, $allowed) as $permission) {
        list($status, , $error) = run($method, array('perms' => array($permission)), $post, $req, $seg, $args);
        check($status === 0 && $error === 'denied', "$name dengan izin salah $permission: $error");
    }
    // Kegagalan penulis audit tidak mengubah hasil bisnis.
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list($status, , $error, $out) = run($method, array($writer => true), $post, $req, $seg, $args);
        check($error === null, "$name tahan $writer: $error");
        if ($method === 'add' && $post) check(json_decode($out, true)['status'] === 1 && in_array('commit', $trace, true), "$name $writer: simpan tetap berhasil");
        if ($method === 'hapus') check(json_decode($out, true)['status'] === 1 && in_array('commit', $trace, true), "$name $writer: hapus tetap berhasil");
    }
    // Exception bisnis diteruskan dan dicatat gagal.
    list($status, $data, $error) = run($method, array('exception' => true), $post, $req, $seg, $args);
    check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE', "$name exception: $status $error");
}

// ---- add: simpan baru dan edit; urutan transaksi dan sukses setelah commit ----
list($status, $data, $error, $out) = run('add', array(), $goodPost);
check($status === 1 && json_decode($out, true) === array('pesan' => 'Save berhasil disimpan. Thanks ...', 'status' => 1) && $data['action'] === 'insert' && !isset($data['id']), "add baru: $out " . json_encode($data));
check($trace === array('begin', 'insert:accessories', 'commit', 'history', 'audit'), 'add baru urutan: ' . implode(',', $trace));
check($written['trade_name'] === 'STANDARD' && $written['brand'] === 'merk' && $written['spec'] === 'biru' && $written['konversi'] === 1000.5 && $written['min_order'] === '1200' && $written['status'] === 1 && $written['updated_by'] === 7 && $written['nm_coa'] === 'Beban' && $written['id_stock'] === 'ACC-001', 'add baru nilai tersimpan: ' . json_encode($written));
check(strpos(json_encode($data), 'Pulpen') === false && strpos(json_encode($data), '1200') === false, 'add metadata tanpa nama/nominal');
list($status, $data, $error, $out) = run('add', array(), $editPost);
check($status === 1 && $data['action'] === 'update' && $data['id'] === '9' && $trace === array('begin', 'update:accessories', 'commit', 'history', 'audit') && $written['_where'] === array('id', 9) && $written['status'] === '0', 'add edit: ' . implode(',', $trace) . json_encode($written));
list(, , , $out) = run('add', array(), array('konversi' => '0', 'min_order' => '') + $goodPost);
check($written['konversi'] === 1 && $written['min_order'] === '0', 'konversi nol jadi 1, min_order kosong jadi 0');
// Kegagalan tulis: rollback, status 0, tanpa riwayat, audit gagal (bukan sukses).
foreach (array(
    array('commit_fail', 'commit_failed', array('begin', 'insert:accessories', 'rollback', 'audit')),
    array('status_fail', 'commit_failed', array('begin', 'insert:accessories', 'rollback', 'audit')),
    array('insert_fail', 'write_failed', array('begin', 'insert:accessories', 'rollback', 'audit')),
) as list($flag, $reason, $expected)) {
    list($status, $data, $error, $out) = run('add', array($flag => true), $goodPost);
    check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && $trace === $expected, "add $flag: " . implode(',', $trace) . ' ' . json_encode($data) . " $out");
    list($status, $data, $error, $out) = run('add', array($flag => true), $editPost);
    check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['pesan'] === 'Save gagal disimpan ...' && !in_array('history', $trace, true), "add edit $flag");
}
list($status, $data, $error) = run('add', array('insert_exception' => true), $goodPost);
check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE' && in_array('rollback', $trace, true) && !in_array('commit', $trace, true) && !in_array('history', $trace, true), 'add insert_exception rollback: ' . implode(',', $trace));

// ---- add: input tidak sah ditolak sebelum transaksi; JSON status 0 dan alasan tercatat ----
$bad = array(
    'id bukan angka' => array('id' => "9' OR '1'='1"),
    'id array' => array('id' => array('9')),
    'kategori kosong' => array('id_category' => ''),
    'kategori 0' => array('id_category' => '0x'),
    'kategori injeksi' => array('id_category' => "2' OR '1'='1"),
    'kategori array' => array('id_category' => array('2')),
    'nama kosong' => array('stock_name' => '   '),
    'nama array' => array('stock_name' => array('x')),
    'nama terlalu panjang' => array('stock_name' => str_repeat('x', 101)),
    'kode terlalu panjang' => array('id_stock' => str_repeat('x', 101)),
    'trade terlalu panjang' => array('trade_name' => str_repeat('x', 101)),
    'brand array' => array('brand' => array('x')),
    'spec terlalu panjang' => array('spec' => str_repeat('x', 256)),
    'satuan gudang injeksi' => array('id_unit_gudang' => "3' OR 1"),
    'satuan array' => array('id_unit' => array('4')),
    'konversi huruf' => array('konversi' => 'abc'),
    'konversi negatif' => array('konversi' => '-1'),
    'konversi array' => array('konversi' => array('1')),
    'min_order eksponen' => array('min_order' => '1e9'),
    'coa array' => array('coa' => array('x')),
    'status sembarang' => array('id' => '9', 'status' => '2'),
);
foreach ($bad as $label => $override) {
    list($status, $data, $error, $out) = run('add', array(), $override + $goodPost);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !array_intersect($trace, array('begin', 'insert:accessories', 'update:accessories', 'commit', 'history')), "add tolak $label: " . json_encode($data) . implode(',', $trace));
}
list($status, $data, $error, $out) = run('add', array('missing' => array('accessories_category')), $goodPost);
check($status === 0 && $data['reason'] === 'category_not_found' && !array_intersect($trace, array('begin', 'history')), 'kategori tidak ada');
list($status, $data, $error, $out) = run('add', array('missing' => array('accessories')), $editPost);
check($status === 0 && $data['reason'] === 'not_found' && !array_intersect($trace, array('begin', 'update:accessories')), 'edit barang tidak ada');
list($status, $data, $error, $out) = run('add', array('missing' => array('accessories')), $goodPost);
check($status === 1, 'tambah baru tidak butuh barang lama');
// Pencarian kategori/barang memakai bilangan bulat.
run('add', array(), $editPost);
check(strpos($sql[0][0], '"id":2') !== false && strpos($sql[1][0], '"id":9') !== false && strpos($sql[0][0] . $sql[1][0], "'") === false, 'cek kategori/barang integer: ' . $sql[0][0] . $sql[1][0]);

// ---- add GET: id tidak sah / tidak ada ----
list($status, $data, $error) = run('add', array(), array(), null, array(3 => "9' OR '1"));
check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input', "add form injeksi: $error");
list($status, $data, $error) = run('add', array('missing' => array('accessories')), array(), null, array(3 => '9'));
check($status === 0 && $error === '404' && $data['reason'] === 'not_found', "add form tidak ada: $error");
list($status, $data) = run('add', array(), array(), null, array(3 => '9', 4 => 'view'));
check($status === 1 && $data['id'] === '9', 'add form view mencatat id');

// ---- detail ----
list($status, $data, $error) = run('detail', array(), array(), null, array(), array("9' OR '1"));
check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, "detail injeksi: $error");
list($status, $data, $error) = run('detail', array(), array(), null, array(), array(''));
check($status === 0 && $error === '400', 'detail tanpa id');
list($status, $data, $error) = run('detail', array('missing' => array('accessories')), array(), null, array(), array('9'));
check($status === 0 && $error === '404' && $data['reason'] === 'not_found', "detail tidak ada: $error");
list($status, $data) = run('detail', array(), array(), null, array(), array('9'));
check($status === 1 && $data['id'] === '9' && strpos($sql[0][0], '"id":9') !== false, 'detail id integer');

// ---- hapus ----
list($status, $data, $error, $out) = run('hapus', array(), array('id' => '9'));
check($status === 1 && json_decode($out, true) === array('pesan' => 'Save berhasil diproses. Thanks ...', 'status' => 1) && $data['action'] === 'delete' && $data['id'] === '9', "hapus: $out");
check($trace === array('begin', 'update:accessories', 'commit', 'history', 'audit') && $written['deleted_by'] === 7 && $written['_where'] === array('id', 9), 'hapus urutan: ' . implode(',', $trace) . json_encode($written));
foreach (array(
    array('commit_fail', 'commit_failed'), array('status_fail', 'commit_failed'), array('insert_fail', 'write_failed'),
) as list($flag, $reason)) {
    list($status, $data, $error, $out) = run('hapus', array($flag => true), array('id' => '9'));
    check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && in_array('rollback', $trace, true) && !in_array('history', $trace, true), "hapus $flag: " . implode(',', $trace));
}
foreach (array(array(), array('id' => ''), array('id' => "9' OR '1'='1"), array('id' => array('9')), array('id' => '0x1')) as $post) {
    list($status, $data, $error, $out) = run('hapus', array(), $post);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !array_intersect($trace, array('begin', 'update:accessories')), 'hapus tolak ' . json_encode($post));
}
list($status, $data, $error, $out) = run('hapus', array('missing' => array('accessories')), array('id' => '9'));
check($status === 0 && $data['reason'] === 'not_found' && !array_intersect($trace, array('begin', 'update:accessories')), 'hapus barang tidak ada / sudah dihapus');
list($status, $data, $error) = run('hapus', array('insert_exception' => true), array('id' => '9'));
check($status === 0 && $data['reason'] === 'exception' && in_array('rollback', $trace, true) && !in_array('history', $trace, true), 'hapus exception rollback');

// ---- data_side_accessories: input tidak sah ditolak sebelum query; nilai selalu lewat binding ----
$evil = "1' OR '1'='1";
$badReq = array(
    'kategori injeksi' => array('id_category' => $evil),
    'kategori array' => array('id_category' => array('1')),
    'start injeksi' => array('start' => '0; DROP TABLE accessories'),
    'start negatif' => array('start' => '-1'),
    'length injeksi' => array('length' => $evil),
    'length hilang' => array('length' => null),
    'draw huruf' => array('draw' => 'x'),
    'dir injeksi' => array('order' => array(array('column' => '1', 'dir' => 'asc; DROP TABLE x'))),
    'kolom injeksi' => array('order' => array(array('column' => '1 OR 1', 'dir' => 'asc'))),
    'search array' => array('search' => array('value' => array('x'))),
    'search terlalu panjang' => array('search' => array('value' => str_repeat('x', 256))),
);
foreach ($badReq as $label => $override) {
    $req = $override + $defaultReq;
    foreach ($req as $k => $v) if ($v === null) unset($req[$k]);
    list($status, $data, $error) = run('data_side_accessories', array(), array(), $req);
    check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, "data_side tolak $label: $error");
}
list($status, $data, $error, $out) = run('data_side_accessories', array(), array(), array('search' => array('value' => "x' OR '1'='1")) + $defaultReq);
check($status === 1 && $sql[0][1][0] === 2 && $sql[0][1][1] === "%x\\' OR \\'1\\'=\\'1%" && count($sql[0][1]) === 9 && substr_count($sql[0][0], '?') === 9 && strpos($sql[0][0], 'OR \'1') === false, 'data_side binding: ' . json_encode($sql[0][1]));
check(strpos($sql[1][0], 'LIMIT 0 ,10') !== false && strpos($sql[1][0], 'ORDER BY a.id DESC, id_stock ASC') !== false && $data['id'] === '2', 'data_side order/limit: ' . $sql[1][0]);
// Kolom urut di luar daftar (kolom 8/9 di tabel) memakai urutan bawaan, bukan error.
list($status) = run('data_side_accessories', array(), array(), array('order' => array(array('column' => '9', 'dir' => 'desc'))) + $defaultReq);
check($status === 1 && strpos($sql[1][0], 'ORDER BY a.id DESC, nomor DESC') !== false, 'kolom 9 urutan bawaan: ' . $sql[1][0]);
list($status) = run('data_side_accessories', array(), array(), array('id_category' => '') + $defaultReq);
check($status === 1 && count($sql[0][1]) === 8 && strpos($sql[0][0], 'AND a.id_category = ?') === false, 'tanpa kategori: tidak ada filter');
list($status) = run('data_side_accessories', array(), array(), array('id_category' => 'null') + $defaultReq);
check($status === 1, 'kategori "null" dari DataTables diterima');
// Keluaran HTML di-escape.
list($status, , , $out) = run('data_side_accessories');
check(strpos($out, '<script>') === false && strpos($out, '&lt;SCRIPT&gt;') !== false && strpos($out, '<B>') === false && strpos($out, '&lt;B&gt;') !== false, 'output di-escape: ' . substr($out, 0, 400));

// ---- download_excel hanya menyimpan setelah izin ----
list($status, $data, , $out) = run('download_excel');
check($status === 1 && in_array('excel_saved', $trace, true), 'excel tersimpan');

// ---- tanpa penulis audit: kontrak bisnis tetap ----
ob_end_clean();
echo "PASS accessories Batch1: $cases pemeriksaan\n";
