<?php
// Audit Trail Fase 11 batch 3: outgoing_stok_atk (8 endpoint baca/cetak/edit request).
// Controller, model, dan recorder asli; DB, auth, loader, template, output, dan PHPExcel dimock.
// AUDIT_SRC (opsional) menunjuk folder modules lain, dipakai untuk membuktikan RED terhadap kode lama.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('FCPATH', dirname(__DIR__, 4) . '/');
$scenario = $events = $sql = $trace = $view = array(); $cases = 0;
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
function get_accessories() { return array(9 => array('stock_name' => 'Pensil')); }
function get_list_satuan() { return array(); }
function getStokBarang($g) { return array(); }
function base_url($p = '') { return 'http://localhost/sendigs_finance/' . $p; }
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
    function query($sql, $bind = array())
    {
        $GLOBALS['sql'][] = array($sql, $bind); $this->check();
        $t = $GLOBALS['scenario']['tables'];
        if (strpos($sql, 'COUNT(DISTINCT') !== false) return new Result(array(array('total' => 1)));
        if (strpos($sql, 'FROM warehouse_adjustment_detail detail') !== false) return new Result($t['details_join']);
        if (strpos($sql, 'FROM warehouse_adjustment a') !== false) return new Result($t['list']);
        if (preg_match('/FROM\s+accessories b/', $sql)) return new Result($t['accessories_list']);
        return new Result(array());
    }
    function update($t, $d) { $GLOBALS['trace'][] = 'update:' . $t; return empty($GLOBALS['scenario']['update_fail']); }
    function update_batch($t, $d, $k) { if (!empty($GLOBALS['scenario']['batch_exception'])) throw new RuntimeException('PRIVATE'); $GLOBALS['trace'][] = 'update_batch:' . $t; $GLOBALS['batch'] = $d; return empty($GLOBALS['scenario']['batch_fail']) ? count($d) : false; }
    function trans_begin() { $GLOBALS['trace'][] = 'begin'; $this->tx = 'open'; return true; }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { if (!empty($GLOBALS['scenario']['commit_fail'])) return false; $GLOBALS['trace'][] = 'commit'; $this->tx = 'committed'; return true; }
    function trans_rollback() { $GLOBALS['trace'][] = 'rollback'; $this->tx = 'rolledback'; return true; }
}
class Hris { function __call($n, $a) { return $this; } function get() { return new Result($GLOBALS['scenario']['tables']['dept']); } function error() { return array('code' => 0); } }
class Loader { function library() {} function model() {} function view($v, $d = array(), $return = false) { $GLOBALS['view'] = array($v, $d); echo '<p>view</p>'; } }
class Input { function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); } function get($k) { return $_GET[$k] ?? null; } }
class Session { public $userdata = array(); function userdata($k = null) { return array('username' => 'tester', 'id_user' => 7); } }
class Tpl { function title($t) {} function set($k, $v) {} function render($v, $d = array()) { echo '<p>view</p>'; } }
class Output { public $body, $headers = array(); function set_header($h) { $this->headers[] = $h; return $this; } function set_output($b) { $this->body = $b; return $this; } }
class Sheet { function __call($n, $a) { return $this; } }
class PHPExcel { function getActiveSheet() { return new Sheet; } function disconnectWorksheets() {} }
class PHPExcel_Cell_DataType { const TYPE_STRING = 's'; }
class PHPExcel_IOFactory { static function createWriter($x, $t) { return new class { function save($f) { file_put_contents($f, 'PK'); } }; } }
class BF_Model { public $db, $auth, $input, $load, $uri, $session; function __construct() {} }
#[\AllowDynamicProperties]
class Admin_Controller {}
$base = getenv('AUDIT_SRC') ?: dirname(__DIR__, 2);
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require $base . '/outgoing_stok_atk/models/Outgoing_stok_atk_model.php';
require $base . '/outgoing_stok_atk/controllers/Outgoing_stok_atk.php';

$V = 'Outgoing_Stok_ATK.View'; $A = 'Outgoing_Stok_ATK.Add'; $M = 'Outgoing_Stok_ATK.Manage';
$dt = array('draw' => '1', 'start' => '0', 'length' => '10', 'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc')));
$kode = 'TRM2612' . '0001';
$goodPost = array('kode_trans' => $kode, 'detail' => array(array('id' => '11', 'id_material' => '9', 'edit_qty' => '1,500.5', 'keterangan' => 'Baru'), array('id' => '12', 'id_material' => '9', 'edit_qty' => '0', 'keterangan' => 'x')));

function run($method, $options = array(), $post = array(), $request = null, $segments = array())
{
    global $scenario, $events, $dt;
    $scenario = $options + array(
        'perms' => array('Outgoing_Stok_ATK.View', 'Outgoing_Stok_ATK.Add', 'Outgoing_Stok_ATK.Manage'), 'missing' => array(),
        'tables' => array(
            'warehouse_adjustment' => array(array('id' => 1, 'kode_trans' => 'TRM26120001', 'category' => 'outgoing stok', 'checked' => null, 'id_dept' => 3, 'deleted_date' => null)),
            'warehouse_adjustment_detail' => array(array('id' => 11, 'kode_trans' => 'TRM26120001', 'id_material' => 9, 'qty_oke' => 2), array('id' => 12, 'kode_trans' => 'TRM26120001', 'id_material' => 9, 'qty_oke' => 1)),
            'so_internal_spk' => array(array('id' => 1, 'kode_det' => 'SPK-01')),
            'so_internal_spk_material' => array(),
            'dept' => array(array('nm_dept' => 'Sales', 'nm_comp' => 'PT X')),
            'list' => array(array('kode_trans' => 'TRM26120001', 'pic' => 'Budi', 'id_dept' => 3, 'tanggal' => '2026-12-18', 'qty_unit' => 3, 'created_by' => 7, 'created_date' => '2026-12-18 10:00:00', 'sts_confirm' => null)),
            'details_join' => array(array('kode_trans' => 'TRM26120001', 'id_material' => 9, 'qty_order' => 3, 'stock_name' => 'PRIVATE pensil', 'unit_code' => 'PCS')),
            'accessories_list' => array(array('id' => 9, 'stock_name' => 'Pensil', 'id_stock' => 'ATK-1', 'unit_packing' => 'DUS', 'unit_satuan' => 'PCS', 'konversi' => 2, 'nm_category' => 'ATK')),
        ),
    );
    $events = $GLOBALS['sql'] = $GLOBALS['trace'] = $GLOBALS['view'] = $GLOBALS['batch'] = array(); $_POST = $post; $_GET = array(); $_REQUEST = $request ?? $dt;
    $c = (new ReflectionClass('Outgoing_stok_atk'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $db = new Db; $auth = new Auth; $input = new Input; $session = new Session; $load = new Loader; $hris = new Hris;
    $c->db = $db; $c->auth = $auth; $c->input = $input; $c->session = $session; $c->load = $load; $c->template = new Tpl; $c->output = new Output;
    foreach (array('hris' => $hris, 'id_user' => 7, 'datetime' => '2026-12-18 10:00:00') as $name => $value) {
        $prop = new ReflectionProperty($c, $name); $prop->setAccessible(true); $prop->setValue($c, $value);
    }
    $c->uri = new class($segments) { private $s; function __construct($s) { $this->s = $s; } function segment($i) { return $this->s[$i] ?? null; } };
    $m = (new ReflectionClass('Outgoing_stok_atk_model'))->newInstanceWithoutConstructor();
    $m->db = $db; $m->auth = $auth; $m->input = $input; $m->load = $load; $m->session = $session; $m->uri = $c->uri;
    $p = new ReflectionProperty($m, 'dbhris'); $p->setAccessible(true); $p->setValue($m, $hris);
    $c->outgoing_stok_atk_model = $m;
    $c->module_audit_recorder = new Module_audit_recorder;
    ob_start(); ob_start(); $error = null;
    try { $c->$method(); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > 1) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    $GLOBALS['output'] = $c->output;
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . " $error");
    check($events[0]['context']['module'] === 'outgoing_stok_atk' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], $error, $out);
}
ob_start();

// endpoint: [method, izin yang cukup, post, request, segmen, hasil bila DB melempar exception: [alasan, error]]
$endpoints = array(
    'index' => array('index', array($V), array(), null, array(), null),
    'data_side_request_material' => array('data_side_request_material', array($V), array(), null, array(), array('query_failed', null)),
    'export_excel' => array('export_excel', array($V), array(), null, array(), array('export_failed', '500')),
    'server_side_request_produksi' => array('server_side_request_produksi', array($V, $A), array(), null, array(), array('exception', 'PRIVATE')),
    'print_spk' => array('print_spk', array($V), array(), null, array(3 => 'SPK-01'), array('exception', 'PRIVATE')),
    'print_spk_request' => array('print_spk_request', array($V), array(), null, array(3 => $kode), array('exception', 'PRIVATE')),
    'modal_request_edit (detail)' => array('modal_request_edit', array($V), array(), null, array(3 => $kode, 4 => 'detail'), array('exception', 'PRIVATE')),
    'modal_request_edit (simpan)' => array('modal_request_edit', array($M), $goodPost, null, array(), array('exception', 'PRIVATE')),
);
$all = array($V, $A, $M);
foreach ($endpoints as $name => list($method, $allowed, $post, $req, $seg, $exc)) {
    list($status, $data, $error) = run($method, array('perms' => array_values(array_diff($all, $allowed))), $post, $req, $seg);
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied' && !array_intersect($GLOBALS['trace'], array('begin', 'update:warehouse_adjustment')), "$name tanpa izin: $error");
    foreach ($allowed as $permission) {
        list($status, $data, $error) = run($method, array('perms' => array($permission)), $post, $req, $seg);
        check($status === 1 && $error === null && $data['outcome'] === 'success', "$name dengan $permission: $error " . json_encode($data));
    }
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list($status, , $error, $out) = run($method, array($writer => true), $post, $req, $seg);
        check($error === null, "$name tahan $writer: $error");
        if ($post) check(json_decode($out, true)['status'] === 1 && in_array('commit', $GLOBALS['trace'], true), "$name $writer: simpan tetap berhasil");
    }
    if ($exc) {
        list($status, $data, $error) = run($method, array('exception' => true), $post, $req, $seg);
        check($status === 0 && $data['reason'] === $exc[0] && $error === $exc[1], "$name exception: $status " . json_encode($data) . " $error");
    }
}
// Izin lain tidak cukup: View saja tidak boleh menyimpan; Add/Manage saja tidak cukup untuk daftar.
list($status, $data, $error) = run('modal_request_edit', array('perms' => array($V, $A)), $goodPost);
check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied' && !array_intersect($GLOBALS['trace'], array('begin', 'update:warehouse_adjustment')), 'simpan edit tanpa Manage ditolak');
list($status, $data, $error) = run('index', array('perms' => array($A, $M)));
check($status === 0 && $error === 'denied', 'index tanpa View ditolak');
// data_side_spk_material: model tidak punya method; sebelumnya fatal, kini 404 tercatat.
list($status, $data, $error) = run('data_side_spk_material', array('perms' => array($A, $M)));
check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied', 'spk tanpa izin');
list($status, $data, $error) = run('data_side_spk_material', array('perms' => array($V)));
check($status === 0 && $error === '404' && $data['reason'] === 'not_available', 'spk tanpa method model: ' . $error . json_encode($data));

// ---- ekspor: berkas dibangun sebelum sukses dicatat; baris tercatat sebagai jumlah ----
list($status, $data, $error) = run('export_excel');
check($status === 1 && $data['row_count'] === 1 && $GLOBALS['output']->body === 'PK', 'ekspor sukses: ' . json_encode($data));
check(strpos(json_encode($data), 'Budi') === false, 'ekspor tanpa PIC di metadata');

// ---- daftar utama: kegagalan model dilaporkan sebagai gagal, bukan sukses ----
list($status, $data, $error, $out) = run('data_side_request_material', array('exception' => true));
check($status === 0 && $data['outcome'] === 'failed' && isset(json_decode($out, true)['error']), 'daftar gagal dilaporkan gagal');
list($status, , , $out) = run('data_side_request_material');
check($status === 1 && count(json_decode($out, true)['data']) === 1 && strpos($out, 'PRIVATE') !== false, 'daftar sukses memuat data');

// ---- server_side_request_produksi: order/limit aman, keluaran di-escape ----
$weird = array('start' => '-5', 'length' => '-1', 'draw' => '7abc', 'order' => array(array('column' => '99', 'dir' => 'asc; DROP TABLE x')), 'search' => array('value' => "x' OR '1")) + $dt;
list($status, , , $out) = run('server_side_request_produksi', array(), array(), $weird);
$last = end($sql)[0];
check($status === 1 && strpos($last, 'ORDER BY b.stock_name ASC, nomor ASC') !== false && strpos($last, 'LIMIT 0 ,10') !== false && strpos($last, 'DROP') === false && strpos($last, "x\\' OR") !== false && json_decode($out, true)['draw'] === 7, 'produksi order/limit aman: ' . $last);
run('server_side_request_produksi', array(), array(), array('order' => array(array('column' => '3', 'dir' => 'DESC')), 'length' => '50', 'start' => '20') + $dt);
$last = end($sql)[0];
check(strpos($last, 'ORDER BY b.stock_name ASC, z.nm_category DESC') !== false && strpos($last, 'LIMIT 20 ,50') !== false, 'produksi desc: ' . $last);
$xss = "'><img src=x onerror=alert(1)>";
list(, , , $out) = run('server_side_request_produksi', array('tables' => array('accessories_list' => array(array('id' => 9, 'stock_name' => $xss, 'id_stock' => $xss, 'unit_packing' => $xss, 'unit_satuan' => $xss, 'konversi' => $xss, 'nm_category' => $xss)))));
check(strpos($out, '<IMG') === false && strpos($out, '<img') === false && strpos($out, 'value=\\u0027\\u0027') === false && strpos($out, '&#039;&gt;&lt;IMG') !== false, 'produksi escape: ' . $out);

// ---- cetak: kode divalidasi, tidak ditemukan 404, kueri memakai binding get_where ----
$evil = "TRM1' OR '1'='1";
foreach (array(array('print_spk', array(3 => $evil)), array('print_spk', array()), array('print_spk', array(3 => array('a'))), array('print_spk_request', array(3 => $evil)), array('print_spk_request', array()), array('modal_request_edit', array(3 => $evil)), array('modal_request_edit', array(3 => $kode, 4 => "detail' OR")), array('modal_request_edit', array(3 => $kode, 4 => 'detail1')), array('modal_request_edit', array())) as list($method, $seg)) {
    list($status, $data, $error) = run($method, array(), array(), null, $seg);
    check($status === 0 && $error === '400' && $data['reason'] === 'invalid_input' && !$sql, "$method segmen " . json_encode($seg) . " $error");
}
foreach (array(array('print_spk', array(3 => 'SPK-99'), 'so_internal_spk'), array('print_spk_request', array(3 => 'TRM99'), 'warehouse_adjustment'), array('modal_request_edit', array(3 => 'TRM99', 4 => 'detail'), 'warehouse_adjustment')) as list($method, $seg, $missing)) {
    list($status, $data, $error) = run($method, array('missing' => array($missing)), array(), null, $seg);
    check($status === 0 && $error === '404' && $data['reason'] === 'not_found', "$method tidak ditemukan: $error");
}
list($status, $data) = run('print_spk_request', array(), array(), null, array(3 => $kode));
check($status === 1 && $data['id'] === $kode && $data['row_count'] === 2 && strpos($sql[0][0], '"a.category":"outgoing stok"') !== false && $GLOBALS['view'][0] === 'print_spk_request' && in_array('history', $GLOBALS['trace'], true), 'cetak request: ' . json_encode($data) . $sql[0][0]);
list($status, $data) = run('print_spk', array(), array(), null, array(3 => 'SPK-01'));
check($status === 1 && $data['id'] === 'SPK-01' && $GLOBALS['view'][0] === 'print_spk', 'cetak spk');

// ---- modal_request_edit (detail): transaksi terkunci tampil sebagai detail; kategori dibatasi ----
list($status, $data) = run('modal_request_edit', array(), array(), null, array(3 => $kode, 4 => 'edit'));
check($status === 1 && $GLOBALS['view'][1]['tanda'] === 'edit' && $data['row_count'] === 2 && strpos($sql[0][0], '"a.category":"outgoing stok"') !== false, 'detail edit');
list($status, $data) = run('modal_request_edit', array('tables' => array('warehouse_adjustment' => array(array('id' => 1, 'kode_trans' => $kode, 'checked' => 'Y', 'id_dept' => 3)), 'dept' => array(), 'warehouse_adjustment_detail' => array())), array(), null, array(3 => $kode, 4 => 'edit'));
check($status === 1 && $GLOBALS['view'][1]['tanda'] === 'detail' && $GLOBALS['view'][1]['nm_dept'] === '', 'terkunci tampil detail');

// ---- modal_request_edit (simpan): urutan transaksi dan sukses setelah commit ----
list($status, $data, $error, $out) = run('modal_request_edit', array(), $goodPost);
check($status === 1 && json_decode($out, true)['status'] === 1 && $data['id'] === $kode && $data['action'] === 'update' && $data['row_count'] === 1, 'simpan berhasil: ' . $out . json_encode($data));
check($GLOBALS['trace'] === array('begin', 'update:warehouse_adjustment', 'update_batch:warehouse_adjustment_detail', 'commit', 'history', 'audit'), 'urutan: ' . implode(',', $GLOBALS['trace']));
check($GLOBALS['batch'] === array(array('id' => 11, 'qty_order' => 3001.0, 'qty_oke' => 3001.0, 'keterangan' => 'baru', 'update_by' => 7, 'update_date' => '2026-12-18 10:00:00')), 'baris detail dari DB: ' . json_encode($GLOBALS['batch']));
check(strpos(json_encode($data), '1500') === false && strpos(json_encode($data), 'Baru') === false, 'metadata tanpa nominal/keterangan');
foreach (array(
    array('commit_fail', 'commit_failed', array('begin', 'update:warehouse_adjustment', 'update_batch:warehouse_adjustment_detail', 'rollback', 'audit')),
    array('status_fail', 'write_failed', array('begin', 'update:warehouse_adjustment', 'update_batch:warehouse_adjustment_detail', 'rollback', 'audit')),
    array('update_fail', 'write_failed', array('begin', 'update:warehouse_adjustment', 'rollback', 'audit')),
    array('batch_fail', 'write_failed', array('begin', 'update:warehouse_adjustment', 'update_batch:warehouse_adjustment_detail', 'rollback', 'audit')),
) as list($flag, $reason, $expected)) {
    list($status, $data, $error, $out) = run('modal_request_edit', array($flag => true), $goodPost);
    check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && $GLOBALS['trace'] === $expected, "simpan $flag: " . implode(',', $GLOBALS['trace']) . " $out");
}
// ---- simpan: input tidak sah ditolak sebelum transaksi; id detail milik transaksi lain ditolak ----
$bad = array(
    'kode injeksi' => array('kode_trans' => $evil) + $goodPost,
    'kode array' => array('kode_trans' => array($kode)) + $goodPost,
    'tanpa detail' => array('kode_trans' => $kode),
    'detail bukan array' => array('kode_trans' => $kode, 'detail' => 'x'),
    'id detail milik transaksi lain' => array('kode_trans' => $kode, 'detail' => array(array('id' => '99', 'edit_qty' => '1', 'keterangan' => ''))),
    'id detail injeksi' => array('kode_trans' => $kode, 'detail' => array(array('id' => "11' OR '1", 'edit_qty' => '1', 'keterangan' => ''))),
    'qty negatif' => array('kode_trans' => $kode, 'detail' => array(array('id' => '11', 'edit_qty' => '-1', 'keterangan' => ''))),
    'qty huruf' => array('kode_trans' => $kode, 'detail' => array(array('id' => '11', 'edit_qty' => 'abc', 'keterangan' => ''))),
    'qty eksponen' => array('kode_trans' => $kode, 'detail' => array(array('id' => '11', 'edit_qty' => '1e9', 'keterangan' => ''))),
    'qty array' => array('kode_trans' => $kode, 'detail' => array(array('id' => '11', 'edit_qty' => array('1'), 'keterangan' => ''))),
    'keterangan array' => array('kode_trans' => $kode, 'detail' => array(array('id' => '11', 'edit_qty' => '1', 'keterangan' => array('x')))),
    'keterangan panjang' => array('kode_trans' => $kode, 'detail' => array(array('id' => '11', 'edit_qty' => '1', 'keterangan' => str_repeat('x', 501)))),
    'semua qty nol' => array('kode_trans' => $kode, 'detail' => array(array('id' => '11', 'edit_qty' => '0', 'keterangan' => ''))),
);
foreach ($bad as $label => $post) {
    list($status, $data, $error, $out) = run('modal_request_edit', array(), $post);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !array_intersect($GLOBALS['trace'], array('begin', 'update:warehouse_adjustment', 'commit', 'history')), "simpan tolak $label: " . json_encode($data));
}
list($status, $data) = run('modal_request_edit', array('missing' => array('warehouse_adjustment')), $goodPost);
check($status === 0 && $data['reason'] === 'not_found' && !in_array('begin', $GLOBALS['trace'], true), 'simpan transaksi tidak ada');
list($status, $data) = run('modal_request_edit', array('tables' => array('warehouse_adjustment' => array(array('id' => 1, 'kode_trans' => $kode, 'checked' => 'Y')), 'warehouse_adjustment_detail' => array(array('id' => 11, 'id_material' => 9)))), $goodPost);
check($status === 0 && $data['reason'] === 'locked' && !in_array('begin', $GLOBALS['trace'], true), 'simpan transaksi terkunci');
// Exception di tengah transaksi: rollback, tidak ada commit/riwayat, dan dicatat gagal.
list($status, $data, $error) = run('modal_request_edit', array('batch_exception' => true), $goodPost);
check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE' && $GLOBALS['trace'] === array('begin', 'update:warehouse_adjustment', 'rollback', 'audit'), 'exception tengah transaksi: ' . implode(',', $GLOBALS['trace']));

echo ob_get_clean();
echo "PASS Batch3_audit_test.php ($cases cases)\n";
