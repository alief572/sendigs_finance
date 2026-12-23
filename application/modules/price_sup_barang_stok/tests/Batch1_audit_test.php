<?php
// Audit Trail Fase 13 batch 1: price_sup_barang_stok (10 endpoint).
// Controller, model, dan recorder asli; DB, auth, loader, template, dan operasi file dimock.
// AUDIT_SRC (opsional) menunjuk folder modules lain, dipakai untuk membuktikan RED terhadap kode lama.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('FCPATH', dirname(__DIR__, 4) . '/');
$scenario = $events = $trace = $written = array(); $cases = 0;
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
function base_url($p = '') { return '/' . $p; }
class Denied extends RuntimeException {}
class Redirected extends RuntimeException {}
function redirect($to) { throw new Redirected($to); }
class Auth { function restrict($p) { if (!has_permission($p)) throw new Denied($p); } function user_id() { return 7; } }
class Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row() { return $this->rows ? (object) $this->rows[0] : null; }
    function result() { return array_map(function ($r) { return (object) $r; }, $this->rows); }
}
class Db
{
    private $where = array();
    private function fail($flag, $table) { return !empty($GLOBALS['scenario'][$flag]) && in_array($table, (array) $GLOBALS['scenario'][$flag], true); }
    private function write($op, $table, $data)
    {
        $GLOBALS['trace'][] = "$op:$table"; $GLOBALS['written'][] = array($op, $table, $data, $this->where); $this->where = array();
        if ($this->fail('throw_on', $table)) throw new RuntimeException('PRIVATE');
        return !$this->fail('fail_on', $table);
    }
    function __call($n, $a) { if ($n === 'where') $this->where = $a; return $this; }
    function insert($t, $d) { return $this->write('insert', $t, $d); }
    function insert_batch($t, $d) { return $this->write('insert_batch', $t, $d) ? count($d) : false; }
    function update($t, $d) { return $this->write('update', $t, $d); }
    function delete($t) { return $this->write('delete', $t, null); }
    function get_where($t, $w = array()) { return new Result($t === 'tr_price_sup_barang_stok_files' ? $GLOBALS['scenario']['files'] : array()); }
    function get($t = null) { return new Result(array(array('id' => 11, 'id_stock' => 'A1', 'stock_name' => 'pen'))); }
    function query($sql, $bind)
    {
        $GLOBALS['trace'][] = 'lock';
        check(strpos($sql, 'FOR UPDATE') !== false && $bind === array('PRC-1'), "lock: $sql");
        $status = $GLOBALS['scenario']['locked_status'];
        return new Result($status === null ? array() : array(array('status' => $status)));
    }
    function count_all_results() { return 1; }
    function trans_begin() { $GLOBALS['trace'][] = 'begin'; return true; }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { if (!empty($GLOBALS['scenario']['commit_fail'])) return false; $GLOBALS['trace'][] = 'commit'; return true; }
    function trans_rollback() { $GLOBALS['trace'][] = 'rollback'; return true; }
}
class Loader { function library() {} function model() {} function view($v, $d = array()) { echo "<p>$v</p>"; } }
class Input { function post($k = null) { return $k === null ? ($_POST ?: false) : ($_POST[$k] ?? null); } }
class Session { function userdata($k = null) { return array('username' => 'tester', 'id_user' => 7); } }
class Tpl { function title($t) {} function page_icon($t) {} function set($k, $v = null) {} function set_message($m, $t) {} function render($v) { echo "<p>$v</p>"; } }
class All { function GetAutoGenerate($t) { return false; } }
class Fake_model
{
    private function check() { if (!empty($GLOBALS['scenario']['model_exception'])) throw new RuntimeException('PRIVATE'); }
    function get_categories() { $this->check(); return array(); }
    function get_category_by_id($id) { $this->check(); return $GLOBALS['scenario']['category'] ? (object) array('id' => 3, 'nm_category' => 'atk') : null; }
    function get_items_by_category($id) { return array((object) array('id' => 11), (object) array('id' => 12)); }
    function get_latest_kurs() { return 1; }
    function get_header($no) { $this->check(); $h = $GLOBALS['scenario']['header']; return $h === null ? null : (object) $h; }
    function get_details($no) { return array(); }
    function get_files($no) { $this->check(); return array_map(function ($f) { return (object) $f; }, $GLOBALS['scenario']['files']); }
    function get_data_dokumen() { $this->check(); return array('draw' => 1, 'recordsTotal' => 1, 'recordsFiltered' => 1, 'data' => array(array('no' => 1))); }
    function get_price_history($a, $b) { $this->check(); return array(array('no_doc' => 'PRC-1')); }
}
#[\AllowDynamicProperties]
class Admin_Controller {}
#[\AllowDynamicProperties]
class CI_Model {}

$base = getenv('AUDIT_SRC') ?: dirname(__DIR__, 2);
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require $base . '/price_sup_barang_stok/controllers/Price_sup_barang_stok.php';
require $base . '/price_sup_barang_stok/models/Price_sup_barang_stok_model.php';

class Testable extends Price_sup_barang_stok
{
    protected function moveUpload($tmp, $target) { $GLOBALS['trace'][] = 'move'; $GLOBALS['moved'][] = $target; return empty($GLOBALS['scenario']['move_fail']); }
    protected function removeFile($path) { $GLOBALS['trace'][] = 'unlink:' . $path; }
}

const ALL = array('Price_Supplier_Barang_Stok.View', 'Price_Supplier_Barang_Stok.Add', 'Price_Supplier_Barang_Stok.Manage', 'Price_Supplier_Barang_Stok.Delete');
const V = 'Price_Supplier_Barang_Stok.View';
const A = 'Price_Supplier_Barang_Stok.Add';
const M = 'Price_Supplier_Barang_Stok.Manage';
const D = 'Price_Supplier_Barang_Stok.Delete';
const RV = 'Price_Ref_Barang_Stok.View';

function run($method, $options = array(), $post = array(), $args = array(), $files = null)
{
    global $scenario, $events;
    $edit = ($post['type'] ?? '') === 'edit' || in_array($method, array('edit', 'view', 'delete_data'), true);
    $scenario = $options + array(
        'perms' => ALL, 'category' => true, 'locked_status' => '0',
        'header' => $edit ? array('no_doc' => 'PRC-1', 'id_category' => 3, 'status' => '0', 'tanggal_doc' => '2026-12-01', 'kurs' => 1, 'note' => '') : null,
        'files' => array(array('file_path' => 'assets/files/evidence_price_sup/old.pdf')),
    );
    $events = $GLOBALS['trace'] = $GLOBALS['written'] = $GLOBALS['moved'] = array();
    $_POST = $post; $_FILES = $files === null ? array() : array('evidence_files' => $files);
    $c = (new ReflectionClass('Testable'))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $c->db = new Db; $c->auth = new Auth; $c->input = new Input; $c->session = new Session; $c->load = new Loader; $c->template = new Tpl;
    $c->All_model = new All; $c->Price_sup_barang_stok_model = new Fake_model;
    $c->module_audit_recorder = new Module_audit_recorder; $c->id_user = 7; $c->datetime = "2026-12-23 00:00:00";

    ob_start(); ob_start(); $error = null;
    try { $c->$method(...$args); } catch (Denied $e) { $error = 'denied'; } catch (Redirected $e) { $error = 'redirect'; } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > 1) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . " $error out=$out");
    check($events[0]['context']['module'] === 'price_sup_barang_stok' && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], $error, $out);
}
function upload($name, $error = 0) { return array('name' => array($name), 'tmp_name' => array('tmp1'), 'error' => array($error), 'size' => array(10)); }
function wrote() { return (bool) preg_grep('/^(insert|insert_batch|update|delete):/', $GLOBALS['trace']); }
function unlinked() { return array_values(preg_grep('/^unlink:/', $GLOBALS['trace'])); }
ob_start();

$item = array('id_barang' => '11', 'price_ref_before' => '1,000', 'price_ref_high_before' => '2000', 'price_ref_new' => '1,500', 'price_ref_high_new' => '2,500', 'expired' => '3');
$new = array('type' => 'add', 'no_doc' => 'PRC-1', 'id_category' => '3', 'tanggal_doc' => '2026-12-23', 'note' => 'PRIVATE catatan', 'items' => array(11 => $item));
$edit = array('type' => 'edit') + $new;
$del = array('no_doc' => 'PRC-1');

// name => (method, izin yang cukup, post, args)
$endpoints = array(
    'index' => array('index', array(V), array(), array()),
    'get_data' => array('get_data', array(V), array(), array()),
    'add' => array('add', array(A), array(), array('3')),
    'edit' => array('edit', array(M), array(), array('PRC-1')),
    'view' => array('view', array(V, RV), array(), array('PRC-1')),
    'save_data baru' => array('save_data', array(A), $new, array()),
    'save_data edit' => array('save_data', array(M), $edit, array()),
    'delete_data' => array('delete_data', array(D), $del, array()),
    'history' => array('history', array(V, RV), array(), array()),
    'get_history_data' => array('get_history_data', array(V, RV), array('id_barang' => '11', 'id_category' => ''), array()),
    'get_evidence_modal' => array('get_evidence_modal', array(V, RV), array(), array('PRC-1')),
);
$everything = array_merge(ALL, array(RV));
foreach ($endpoints as $name => list($method, $allowed, $post, $args)) {
    list($status, $data, $error) = run($method, array('perms' => array_values(array_diff($everything, $allowed))), $post, $args);
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied' && !wrote(), "$name tanpa izin: $error");
    foreach ($allowed as $permission) {
        list($status, $data, $error) = run($method, array('perms' => array($permission)), $post, $args);
        check($status === 1 && $error === null && $data['outcome'] === 'success', "$name dengan $permission: $error " . json_encode($data));
    }
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list(, , $error, $out) = run($method, array($writer => true), $post, $args);
        check($error === null && $out !== '', "$name tahan $writer: $error");
    }
}

// ---- simpan ----
list($status, $data, , $out) = run('save_data', array(), $new, array(), upload('bukti.PDF'));
check($status === 1 && json_decode($out, true)['status'] === 1 && $data['action'] === 'insert' && $data['row_count'] === 1 && $data['file_count'] === 1 && $data['no_doc'] === 'PRC-1', "baru: $out");
check($trace === array('begin', 'insert:tr_price_sup_barang_stok_header', 'insert_batch:tr_price_sup_barang_stok_detail', 'move', 'insert:tr_price_sup_barang_stok_files', 'commit', 'history', 'audit'), 'urutan baru: ' . implode(',', $trace));
$row = $written[1][2][0];
check($row['price_ref_new'] === 1500.0 && $row['price_ref_before'] === 1000.0 && $row['price_ref_new_usd'] === 1500.0 && $row['expired'] === 3 && $row['id_barang'] === 11 && $row['status'] === '0', 'detail: ' . json_encode($row));
check(preg_match('#^assets/files/evidence_price_sup/evd_PRC-1_\d{14}_0_[0-9a-f]{8}\.pdf$#', $moved[0]) === 1, 'path: ' . $moved[0]);

list($status, , , $out) = run('save_data', array(), $edit, array(), upload('bukti.jpg'));
check($status === 1, "edit: $out");
$commit = array_search('commit', $trace, true); $unlink = array_search('unlink:assets/files/evidence_price_sup/old.pdf', $trace, true);
check($unlink !== false && $unlink > $commit && $trace[1] === 'lock', 'file lama dihapus sesudah commit: ' . implode(',', $trace));
list($status) = run('save_data', array(), $edit);
check($status === 1 && !unlinked() && !in_array('delete:tr_price_sup_barang_stok_files', $trace, true), 'edit tanpa file baru mempertahankan file lama');

// gagal tulis/commit: rollback, file baru dibuang, file lama tetap
$tables = array('tr_price_sup_barang_stok_header', 'tr_price_sup_barang_stok_detail', 'tr_price_sup_barang_stok_files');
$failures = array(array(array('commit_fail' => true), 'commit_failed'), array(array('status_fail' => true), 'commit_failed'), array(array('move_fail' => true), 'upload_failed'));
foreach ($tables as $table) $failures[] = array(array('fail_on' => $table), 'write_failed');
foreach ($failures as list($options, $reason)) {
    foreach (array($new, $edit) as $p) {
        list($status, $data, , $out) = run('save_data', $options, $p, array(), upload('bukti.pdf'));
        check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && in_array('rollback', $trace, true) && !in_array('commit', $trace, true) && !in_array('history', $trace, true), "simpan $reason " . json_encode($options) . ' ' . implode(',', $trace));
        check(!in_array('unlink:assets/files/evidence_price_sup/old.pdf', $trace, true), "file lama tetap saat $reason");
        if ($moved && empty($options['move_fail'])) check(in_array('unlink:' . $moved[0], $trace, true), "file baru dibuang saat $reason");
    }
}
list($status, $data, $error) = run('save_data', array('throw_on' => 'tr_price_sup_barang_stok_files'), $new, array(), upload('bukti.pdf'));
check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE' && in_array('rollback', $trace, true) && in_array('unlink:' . $moved[0], $trace, true), 'exception saat simpan');

// upload ditolak sebelum transaksi
foreach (array(upload('shell.php'), upload('shell.phtml'), upload('a.pdf.php'), upload('.htaccess'), upload('besar.pdf', 1)) as $files) {
    list($status, $data) = run('save_data', array(), $new, array(), $files);
    check($status === 0 && $data['reason'] === 'invalid_file' && !in_array('begin', $trace, true) && !in_array('move', $trace, true), 'upload ditolak: ' . $files['name'][0]);
}
list($status) = run('save_data', array(), $new, array(), upload(''));
check($status === 1 && !in_array('move', $trace, true), 'slot file kosong diabaikan');

// id / input tidak valid
$bad = array(
    'type asing' => array('type' => 'x'), 'no_doc injeksi' => array('no_doc' => "1' OR '1"), 'no_doc array' => array('no_doc' => array('x')),
    'no_doc path' => array('no_doc' => '../x'), 'kategori kosong' => array('id_category' => ''), 'kategori injeksi' => array('id_category' => '3 OR 1'),
    'tanggal ngawur' => array('tanggal_doc' => 'bukan tanggal'), 'catatan array' => array('note' => array('x')),
    'items kosong' => array('items' => array()), 'items string' => array('items' => 'x'), 'item bukan array' => array('items' => array('x')),
    'harga negatif' => array('items' => array(array('price_ref_new' => '-1') + $item)),
    'harga teks' => array('items' => array(array('price_ref_new' => 'abc') + $item)),
    'tanpa harga baru' => array('items' => array(array('price_ref_new' => '', 'price_ref_high_new' => '') + $item)),
    'barang kategori lain' => array('items' => array(array('id_barang' => '99') + $item)),
    'expired asing' => array('items' => array(array('expired' => '99') + $item)),
);
foreach ($bad as $label => $override) {
    list($status, $data, , $out) = run('save_data', array(), $override + $new);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !wrote(), "tolak $label: " . json_encode($data));
}
list($status, $data) = run('save_data', array('category' => false), $new);
check($status === 0 && $data['reason'] === 'invalid_input' && !wrote(), 'kategori tidak ada');
list($status, $data) = run('save_data', array('header' => array('id_category' => 3, 'status' => '1')), $new);
check($status === 0 && $data['reason'] === 'duplicate' && !wrote(), 'add menumpang dokumen lain ditolak');
list($status, $data) = run('save_data', array('header' => null), $edit);
check($status === 0 && $data['reason'] === 'not_found' && !wrote(), 'edit dokumen tidak ada');
list($status, $data) = run('save_data', array('header' => array('id_category' => 4, 'status' => '0')), $edit);
check($status === 0 && $data['reason'] === 'invalid_input' && !wrote(), 'edit ganti kategori');
list($status, $data) = run('save_data', array('locked_status' => null), $edit);
check($status === 0 && $data['reason'] === 'not_found' && !wrote(), 'edit: dokumen terhapus saat dikunci');
list($status) = run('save_data', array('header' => array('id_category' => 3, 'status' => '1'), 'locked_status' => '1'), $edit);
check($status === 1, 'dokumen Approved tetap bisa diedit');
list($status, , $error) = run('save_data', array('perms' => array(A)), $edit);
check($status === 0 && $error === 'denied', 'Add saja tidak bisa edit');

// ---- hapus ----
list($status, $data, , $out) = run('delete_data', array(), $del);
check($status === 1 && $data['action'] === 'delete' && json_decode($out, true)['status'] === 1, "hapus: $out");
check($trace === array('begin', 'lock', 'delete:tr_price_sup_barang_stok_files', 'delete:tr_price_sup_barang_stok_detail', 'delete:tr_price_sup_barang_stok_header', 'commit', 'unlink:assets/files/evidence_price_sup/old.pdf', 'history', 'audit'), 'urutan hapus: ' . implode(',', $trace));
list($status, $data) = run('delete_data', array('header' => array('status' => '1')), $del);
check($status === 0 && $data['reason'] === 'already_approved' && !wrote(), 'hapus Approved ditolak');
list($status, $data) = run('delete_data', array('locked_status' => '1'), $del);
check($status === 0 && $data['reason'] === 'already_approved' && !wrote() && !unlinked(), 'approve berbalapan dengan hapus');
list($status, $data) = run('delete_data', array('header' => null), $del);
check($status === 0 && $data['reason'] === 'not_found' && !wrote(), 'hapus tidak ada');
foreach (array(array(), array('no_doc' => array('x')), array('no_doc' => "x' OR 1")) as $p) {
    list($status, $data) = run('delete_data', array(), $p);
    check($status === 0 && $data['reason'] === 'invalid_input' && !wrote(), 'hapus input ' . json_encode($p));
}
$failures = array(array(array('commit_fail' => true), 'commit_failed'), array(array('status_fail' => true), 'commit_failed'));
foreach ($tables as $table) $failures[] = array(array('fail_on' => $table), 'write_failed');
foreach ($failures as list($options, $reason)) {
    list($status, $data) = run('delete_data', $options, $del);
    check($status === 0 && $data['reason'] === $reason && in_array('rollback', $trace, true) && !unlinked() && !in_array('history', $trace, true), "hapus $reason");
}

// ---- baca ----
list($status, $data, $error) = run('add', array(), array(), array("3' OR '1"));
check($status === 0 && $error === 'redirect' && $data['reason'] === 'invalid_input', "add injeksi: $error");
list($status, $data, $error) = run('add', array('category' => false), array(), array('3'));
check($status === 0 && $error === 'redirect' && $data['reason'] === 'not_found', 'add kategori tidak ada');
list($status, $data, $error) = run('edit', array('header' => null), array(), array('PRC-1'));
check($status === 0 && $error === 'redirect' && $data['reason'] === 'not_found', 'edit tidak ada');
foreach (array('view', 'get_evidence_modal') as $method) {
    list($status, $data) = run($method, array(), array(), array("x' OR 1"));
    check($status === 0 && $data['reason'] === 'invalid_input', "$method injeksi");
}
list($status, $data) = run('view', array('header' => null), array(), array('PRC-1'));
check($status === 0 && $data['reason'] === 'not_found', 'view tidak ada');
list($status, $data, , $out) = run('get_history_data', array(), array('id_barang' => '1 OR 1'));
check($status === 0 && $data['reason'] === 'invalid_input' && $out === '[]', "riwayat injeksi: $out");
foreach (array(array('get_data', array()), array('history', array()), array('get_evidence_modal', array('PRC-1'))) as list($method, $args)) {
    list($status, $data, $error) = run($method, array('model_exception' => true), array(), $args);
    check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE', "$method exception");
}

// ---- model daftar: keluaran di-escape ----
class List_db
{
    private $calls = 0;
    function __call($n, $a) { return $this; }
    function count_all_results() { return 1; }
    function get_where() { return new Result(array()); }
    function get() { return new Result(++$this->calls === 1 ? array(array('no_doc' => '"><img>', 'status' => '0', 'nm_category' => '<i>', 'tanggal_doc' => '2026-12-01', 'kurs' => 1, 'total_item' => 1, 'pembuat' => '<b>x', 'note' => '<s>')) : array()); }
}
$scenario = array('perms' => ALL, 'files' => array()); $_POST = array('length' => '-1', 'search' => array('value' => array('x')));
$model = (new ReflectionClass('Price_sup_barang_stok_model'))->newInstanceWithoutConstructor();
$model->db = new List_db; $model->input = new Input;
$list = json_encode($model->get_data_dokumen()['data'][0], JSON_UNESCAPED_SLASHES);
check(strpos($list, '<img>') === false && strpos($list, '<I>') === false && strpos($list, '<b>x') === false && strpos($list, '<s>') === false, "daftar di-escape: $list");

ob_end_clean();
echo "PASS price_sup_barang_stok Batch1: $cases pemeriksaan\n";
