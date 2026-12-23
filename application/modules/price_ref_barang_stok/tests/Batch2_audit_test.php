<?php
// Audit Trail Fase 13 batch 2: price_ref_barang_stok (5) dan price_sup_raw_material (4).
// Controller, model approval, dan recorder asli; DB, auth, loader, template, file, dan PHPExcel dimock.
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
foreach (array('tableHeader', 'mainTitle', 'tableBodyCenter', 'tableBodyLeft', 'tableBodyRight') as $fn) eval("function $fn() { return array(); }");
function getColsChar($n) { return chr(64 + $n); }
class Any { function __call($n, $a) { return $this; } }
class PHPExcel extends Any {}
class PHPExcel_IOFactory { static function createWriter() { return new class { function save($t) { if (!empty($GLOBALS['scenario']['excel_fail'])) throw new RuntimeException('PRIVATE'); echo 'XLSDATA'; } }; } }
class Auth { function restrict($p) { if (!has_permission($p)) throw new Denied($p); } function user_id() { return 7; } }
class Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row() { return $this->rows ? (object) $this->rows[0] : null; }
    function result() { return array_map(function ($r) { return (object) $r; }, $this->rows); }
}
class Db
{
    private $where = array(); private $from = null;
    private function fail($flag, $table) { return !empty($GLOBALS['scenario'][$flag]) && in_array($table, (array) $GLOBALS['scenario'][$flag], true); }
    private function write($op, $table, $data)
    {
        $GLOBALS['trace'][] = "$op:$table"; $GLOBALS['written'][] = array($op, $table, $data, $this->where); $this->where = array();
        if ($this->fail('throw_on', $table)) throw new RuntimeException('PRIVATE');
        return !$this->fail('fail_on', $table);
    }
    function __call($n, $a) { if ($n === 'where') $this->where = $a; if ($n === 'from') $this->from = $a[0]; return $this; }
    function insert_batch($t, $d) { return $this->write('insert_batch', $t, $d) ? count($d) : false; }
    function update($t, $d = null) { return $this->write('update', $t, $d); }
    function get_where($t, $w = array())
    {
        $rows = array('new_inventory_4' => $GLOBALS['scenario']['material'], 'master_kurs' => $GLOBALS['scenario']['kurs'])[$t] ?? array();
        return new Result($rows);
    }
    function get($t = null)
    {
        $s = $GLOBALS['scenario'];
        if (strpos((string) $this->from, 'header') !== false) return new Result($s['header'] === null ? array() : array($s['header']));
        if (strpos((string) $this->from, 'detail') !== false) return new Result($s['details']);
        return new Result($s['files']);
    }
    function query($sql, $bind)
    {
        if (strpos($sql, 'FOR UPDATE') !== false) {
            $GLOBALS['trace'][] = 'lock';
            $status = $GLOBALS['scenario']['locked_status'];
            return new Result($status === null ? array() : array(array('status' => $status)));
        }
        check(strpos($sql, 'budget_rutin_detail') !== false && $bind === array(1700.0, 1700.0, 11) || $bind === array('2500', '2500', 11), 'budget: ' . json_encode($bind));
        return $this->write('query', 'budget_rutin_detail', $bind);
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
class Raw_model { function get_data($w) { if (!empty($GLOBALS['scenario']['model_exception'])) throw new RuntimeException('PRIVATE'); return array((object) array()); } }
#[\AllowDynamicProperties]
class Admin_Controller {}
#[\AllowDynamicProperties]
class CI_Model {}

$base = getenv('AUDIT_SRC') ?: dirname(__DIR__, 2);
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require $base . '/price_ref_barang_stok/controllers/Price_ref_barang_stok.php';
require $base . '/price_ref_barang_stok/models/Price_ref_barang_stok_model.php';
require $base . '/price_sup_raw_material/controllers/Price_sup_raw_material.php';

class Testable_raw extends Price_sup_raw_material
{
    protected function moveUpload($tmp, $target) { $GLOBALS['trace'][] = 'move'; $GLOBALS['moved'][] = $target; return empty($GLOBALS['scenario']['move_fail']); }
    protected function removeFile($target) { $GLOBALS['trace'][] = 'unlink:' . $target; }
}

function run($class, $module, $method, $options = array(), $post = array(), $args = array(), $files = null)
{
    global $scenario, $events;
    $perm = $module === 'price_ref_barang_stok' ? 'Price_Ref_Barang_Stok' : 'Price_Supplier_Raw_Material';
    $scenario = $options + array(
        'perms' => array("$perm.View", "$perm.Add", "$perm.Manage", "$perm.Delete"), 'locked_status' => '0',
        'header' => array('no_doc' => 'PRC-1', 'status' => '0', 'id_category' => 3, 'nm_category' => 'atk', 'tanggal_doc' => '2026-12-01', 'kurs' => 1, 'note' => 'PRIVATE', 'created_by' => 2, 'total_item' => 1, 'pembuat' => 'PRIVATE', 'rejected_reason' => null),
        'details' => array(array('id' => 90, 'id_barang' => 11, 'id_category' => 3, 'price_ref_before' => 1, 'price_ref_high_before' => 2, 'price_ref_usd_before' => 1, 'price_ref_high_usd_before' => 2,
            'price_ref_new' => 1500, 'price_ref_high_new' => '2500', 'price_ref_new_usd' => 1500, 'price_ref_high_new_usd' => 2500, 'expired' => 3)),
        'files' => array(), 'material' => array(array('id' => 5, 'code_lv4' => '../M1', 'nama' => 'PRIVATE resin', 'code' => 'M1', 'price_ref' => 1, 'price_ref_new' => 2, 'price_ref_high' => 3, 'price_ref_new_date' => '2026-12-01', 'price_ref_new_expired' => 3, 'price_ref_date' => '2026-12-01', 'price_ref_expired' => 3, 'status_app' => 'Y', 'status_reject' => '')), 'kurs' => array(array('id' => 4, 'kurs' => 16000)),
    );
    $events = $GLOBALS['trace'] = $GLOBALS['written'] = $GLOBALS['moved'] = array();
    $_POST = $post; $_FILES = $files === null ? array() : array('photo' => $files);
    $c = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $c->db = new Db; $c->auth = new Auth; $c->input = new Input; $c->session = new Session; $c->load = new Loader; $c->template = new Tpl;
    $c->module_audit_recorder = new Module_audit_recorder; $c->id_user = 7; $c->datetime = '2026-12-23 00:00:00';
    if ($module === 'price_ref_barang_stok') {
        $model = (new ReflectionClass('Price_ref_barang_stok_model'))->newInstanceWithoutConstructor();
        $model->db = $c->db; $model->auth = $c->auth; $model->input = $c->input;
        $c->Price_ref_barang_stok_model = $model;
    } else {
        $c->Price_sup_raw_material_model = new Raw_model;
    }

    $level = ob_get_level(); ob_start(); ob_start(); ob_start(); $error = null;
    try { $c->$method(...$args); } catch (Denied $e) { $error = 'denied'; } catch (Redirected $e) { $error = 'redirect'; } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > $level) { $out = ob_get_clean() . $out; }
    $c->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, "$method: satu event, dapat " . count($events) . " $error out=$out");
    check($events[0]['context']['module'] === $module && $events[0]['context']['methode'] === $method, "$method: identitas");
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi tercatat");
    return array($events[0]['status'], $events[0]['context']['data'], $error, $out);
}
function ref($method, $options = array(), $post = array(), $args = array()) { return run('Price_ref_barang_stok', 'price_ref_barang_stok', $method, $options, $post, $args); }
function raw($method, $options = array(), $post = array(), $args = array(), $files = null) { return run('Testable_raw', 'price_sup_raw_material', $method, $options, $post, $args, $files); }
function wrote() { return (bool) preg_grep('/^(insert_batch|update|query):/', $GLOBALS['trace']); }

$V = 'Price_Ref_Barang_Stok.View'; $M = 'Price_Ref_Barang_Stok.Manage';
$RV = 'Price_Supplier_Raw_Material.View'; $RA = 'Price_Supplier_Raw_Material.Add'; $RM = 'Price_Supplier_Raw_Material.Manage';
$approve = array('no_doc' => 'PRC-1', 'action' => 'approve', 'items' => array(11 => array('id_barang' => '11')));
$reject = array('no_doc' => 'PRC-1', 'action' => 'reject', 'reason' => 'PRIVATE mahal');
$save = array('id' => '5', 'code_lv4' => '../../evil', 'price_ref_new' => '1,500', 'price_ref_new_usd' => '', 'price_ref_high_new' => '2,000', 'price_ref_high_new_usd' => '1', 'kurs' => '16,000', 'price_ref_expired' => '3', 'note' => 'PRIVATE');

// name => (runner, method, izin, post, args)
$endpoints = array(
    'ref index' => array('ref', 'index', $V, array(), array()),
    'ref get_data' => array('ref', 'get_data', $V, array(), array()),
    'ref approval' => array('ref', 'approval', $M, array(), array('PRC-1')),
    'ref approve' => array('ref', 'process_approval', $M, $approve, array()),
    'ref reject' => array('ref', 'process_approval', $M, $reject, array()),
    'ref view' => array('ref', 'view', $V, array(), array('PRC-1')),
    'raw index' => array('raw', 'index', $RV, array(), array()),
    'raw form baru' => array('raw', 'add', $RA, array(), array()),
    'raw form edit' => array('raw', 'add', $RM, array(), array('5')),
    'raw simpan' => array('raw', 'add', $RM, $save, array()),
    'raw update_kurs' => array('raw', 'update_kurs', $RM, array('id' => '5'), array()),
    'raw excel' => array('raw', 'excel_report', $RV, array(), array()),
);
$everything = array($V, $M, $RV, $RA, $RM, 'Price_Ref_Barang_Stok.Add', 'Price_Supplier_Raw_Material.Delete');
foreach ($endpoints as $name => list($runner, $method, $permission, $post, $args)) {
    list($status, $data, $error) = $runner($method, array('perms' => array_values(array_diff($everything, array($permission)))), $post, $args);
    check($status === 0 && $error === 'denied' && $data['reason'] === 'permission_denied' && !wrote(), "$name tanpa izin: $error " . json_encode($data));
    list($status, $data, $error) = $runner($method, array('perms' => array($permission)), $post, $args);
    check($status === 1 && $error === null && $data['outcome'] === 'success', "$name dengan $permission: $error " . json_encode($data));
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list(, , $error, $out) = $runner($method, array($writer => true), $post, $args);
        check($error === null && $out !== '', "$name tahan $writer: $error");
    }
}

// ---- approval ----
list($status, $data, , $out) = ref('process_approval', array(), $approve);
check($status === 1 && $data['action'] === 'approve' && $data['row_count'] === 1 && array_keys(json_decode($out, true)) === array('status', 'pesan'), "approve: $out");
check($trace === array('begin', 'lock', 'update:tr_price_sup_barang_stok_header', 'update:tr_price_sup_barang_stok_detail', 'update:accessories', 'query:budget_rutin_detail', 'update:budget_rutin_header', 'insert_batch:tr_price_history_log', 'commit', 'history', 'audit'), 'urutan approve: ' . implode(',', $trace));
list($status) = ref('process_approval', array(), $reject);
check($status === 1 && $trace === array('begin', 'lock', 'update:tr_price_sup_barang_stok_header', 'update:tr_price_sup_barang_stok_detail', 'insert_batch:tr_price_history_log', 'commit', 'history', 'audit'), 'urutan reject: ' . implode(',', $trace));
list($status) = ref('process_approval', array(), array('items' => array(11 => array('price_ref_use_after' => '1,700'))) + $approve);
check($status === 1, 'harga pakai kustom');

foreach (array('1', '2', null) as $locked) {
    list($status, $data) = ref('process_approval', array('locked_status' => $locked), $approve);
    check($status === 0 && $data['reason'] === 'already_processed' && !wrote() && in_array('rollback', $trace, true), 'approval ganda ditolak setelah kunci');
}
list($status, $data) = ref('process_approval', array('header' => array('status' => '1') + array('no_doc' => 'PRC-1')), $approve);
check($status === 0 && $data['reason'] === 'already_processed' && !wrote(), 'sudah diproses');
list($status, $data) = ref('process_approval', array('header' => null), $approve);
check($status === 0 && $data['reason'] === 'not_found' && !wrote(), 'dokumen tidak ada');

$tables = array('approve' => array('tr_price_sup_barang_stok_header', 'tr_price_sup_barang_stok_detail', 'accessories', 'budget_rutin_detail', 'budget_rutin_header', 'tr_price_history_log'),
    'reject' => array('tr_price_sup_barang_stok_header', 'tr_price_sup_barang_stok_detail', 'tr_price_history_log'));
foreach ($tables as $action => $list) {
    $post = $action === 'approve' ? $approve : $reject;
    $failures = array(array(array('commit_fail' => true), 'commit_failed'), array(array('status_fail' => true), 'commit_failed'));
    foreach ($list as $table) $failures[] = array(array('fail_on' => $table), 'write_failed');
    foreach ($failures as list($options, $reason)) {
        list($status, $data, , $out) = ref('process_approval', $options, $post);
        check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && in_array('rollback', $trace, true) && !in_array('commit', $trace, true) && !in_array('history', $trace, true), "$action $reason " . json_encode($options) . ' ' . implode(',', $trace));
    }
    foreach ($list as $table) {
        list($status, $data, $error) = ref('process_approval', array('throw_on' => $table), $post);
        check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE' && in_array('rollback', $trace, true) && !in_array('history', $trace, true), "$action exception $table");
    }
}
$bad = array('aksi asing' => array('action' => 'hapus'), 'aksi kosong' => array('action' => ''), 'no_doc injeksi' => array('no_doc' => "x' OR 1"), 'no_doc array' => array('no_doc' => array('x')),
    'alasan array' => array('reason' => array('x')), 'items string' => array('items' => 'x'), 'item bukan array' => array('items' => array(11 => 'x')),
    'harga kustom negatif' => array('items' => array(11 => array('price_ref_use_after' => '-1'))), 'harga kustom teks' => array('items' => array(11 => array('price_ref_use_after' => 'abc'))));
foreach ($bad as $label => $override) {
    list($status, $data, , $out) = ref('process_approval', array(), $override + $approve);
    check($status === 0 && $data['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && !wrote() && !in_array('begin', $trace, true), "tolak $label");
}
list($status, $data) = ref('process_approval', array(), array('reason' => '  ') + $reject);
check($status === 0 && $data['reason'] === 'invalid_input' && !wrote(), 'reject tanpa alasan');
foreach (array(array(array(), "x' OR 1", 'invalid_input'), array(array('header' => null), 'PRC-1', 'not_found'), array(array('header' => array('status' => '1', 'no_doc' => 'PRC-1')), 'PRC-1', 'already_processed')) as list($options, $no, $reason)) {
    list($status, $data, $error) = ref('approval', $options, array(), array($no));
    check($status === 0 && $error === 'redirect' && $data['reason'] === $reason, "form approval $reason: $error");
}
list($status, $data) = ref('view', array(), array(), array("x' OR 1"));
check($status === 0 && $data['reason'] === 'invalid_input', 'view injeksi');

// ---- raw material ----
list($status, $data, , $out) = raw('add', array(), $save, array(), array('name' => 'b.pdf', 'tmp_name' => 't', 'error' => 0));
check($status === 1 && json_decode($out, true) === array('pesan' => 'Success process data!', 'status' => 1) && $data['id'] === '5' && $data['file_count'] === 1, "simpan: $out");
check($trace === array('move', 'begin', 'update:new_inventory_4', 'commit', 'history', 'audit'), 'urutan simpan: ' . implode(',', $trace));
check(preg_match('#^assets/files/evidence-___M1-\d{14}-[0-9a-f]{8}\.pdf$#', $moved[0]) === 1, 'nama file dari database, bukan form: ' . $moved[0]);
$row = $written[0][2];
check($row['price_ref_new'] === '1500' && $row['kurs'] === '16000' && $row['price_ref_new_usd'] === '' && $row['upload_file'] === $moved[0] && $written[0][3] === array('id', 5), 'data simpan: ' . json_encode($row));
foreach (array('shell.php', 'a.pdf.php', '.htaccess', 'x.phtml') as $name) {
    list($status, $data) = raw('add', array(), $save, array(), array('name' => $name, 'tmp_name' => 't', 'error' => 0));
    check($status === 0 && $data['reason'] === 'invalid_file' && !wrote() && !in_array('move', $trace, true), "upload ditolak $name");
}
list($status, $data) = raw('add', array('perms' => array($RA)), $save, array());
check($status === 0 && $data['reason'] === 'permission_denied', 'Add saja tidak bisa menimpa lewat POST ke /add');
foreach (array(array('id' => ''), array('id' => '5 OR 1'), array('price_ref_new' => '-1'), array('price_ref_new' => 'abc'), array('kurs' => array('1')), array('price_ref_expired' => '99'), array('note' => array('x'))) as $override) {
    list($status, $data) = raw('add', array(), $override + $save);
    check($status === 0 && $data['reason'] === 'invalid_input' && !wrote(), 'simpan tolak ' . json_encode($override));
}
list($status, $data) = raw('add', array('material' => array()), $save);
check($status === 0 && $data['reason'] === 'not_found' && !wrote(), 'material tidak ada');
foreach (array(array(array('commit_fail' => true), 'commit_failed'), array(array('status_fail' => true), 'commit_failed'), array(array('fail_on' => 'new_inventory_4'), 'write_failed'), array(array('move_fail' => true), 'upload_failed')) as list($options, $reason)) {
    list($status, $data, , $out) = raw('add', $options, $save, array(), array('name' => 'b.pdf', 'tmp_name' => 't', 'error' => 0));
    check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && !in_array('history', $trace, true), "simpan $reason");
    if ($reason !== 'upload_failed') check(in_array('unlink:' . $moved[0], $trace, true) && in_array('rollback', $trace, true), "file dibuang saat $reason");
}
list($status, $data, $error) = raw('add', array('throw_on' => 'new_inventory_4'), $save, array(), array('name' => 'b.pdf', 'tmp_name' => 't', 'error' => 0));
check($status === 0 && $data['reason'] === 'exception' && in_array('rollback', $trace, true) && in_array('unlink:' . $moved[0], $trace, true), 'exception saat simpan');
list($status, $data) = raw('add', array(), array(), array("5' OR 1"));
check($status === 0 && $data['reason'] === 'invalid_input', 'form injeksi');

list($status, $data, , $out) = raw('update_kurs', array(), array('id' => '5'));
check($status === 1 && json_decode($out, true) === array('pesan' => 'Kurs berhasil di update ...', 'status' => 1, 'kurs' => '16,000') && $trace === array('begin', 'update:new_inventory_4', 'commit', 'history', 'audit'), "kurs: $out");
foreach (array(array(array(), array('id' => "5 OR 1"), 'invalid_input'), array(array('material' => array()), array('id' => '5'), 'not_found'), array(array('kurs' => array()), array('id' => '5'), 'not_found'),
    array(array('commit_fail' => true), array('id' => '5'), 'commit_failed'), array(array('fail_on' => 'new_inventory_4'), array('id' => '5'), 'write_failed')) as list($options, $post, $reason)) {
    list($status, $data, , $out) = raw('update_kurs', $options, $post);
    check($status === 0 && $data['reason'] === $reason && json_decode($out, true)['status'] === 0 && !in_array('history', $trace, true), "kurs $reason $out");
}
list($status, $data, , $out) = raw('excel_report');
check($status === 1 && $data['row_count'] === 1, 'excel metadata');
check(substr($out, -7) === 'XLSDATA', "excel isi: $out");
list($status, $data, $error) = raw('excel_report', array('excel_fail' => true));
check($status === 0 && $data['reason'] === 'exception' && $error === 'PRIVATE', 'excel gagal');
list($status, $data) = raw('index', array('model_exception' => true));
check($status === 0 && $data['reason'] === 'exception', 'index exception');

echo "PASS price_ref_barang_stok + price_sup_raw_material Batch2: $cases pemeriksaan\n";
