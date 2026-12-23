<?php
// Audit Trail Fase 14 batch 8-9: asset (17 endpoint). Controller dan model daftar asli.
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
define('APPPATH', dirname(__DIR__, 3) . '/');
require module_path('asset/controllers/Asset.php');
require module_path('asset/models/Asset_model.php');

class Fake_asset
{
    function getList($t) { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); return $GLOBALS['scenario']['tables'][$t] ?? array(); }
    function getWhere($t, $f, $v) { return $GLOBALS['scenario']['tables'][$t] ?? array(); }
    function getDataJSON() { echo '{}'; }
    function get_json_category() { echo '{}'; }
}
class Fake_jurnal { function get_Nomor_Jurnal_Memorial() { return 'JM1'; } function update_Nomor_Jurnal() {} }
class Fake_out { public $body = null; function set_content_type() { return $this; } function set_header() { return $this; } function set_output($v) { $this->body = $v; return $this; } }

function run($method, $scenario, $post = array(), $args = array())
{
    $scenario += array('method' => 'post', 'segments' => array(3 => '5'), 'tables' => array(
        'asset_jurnal' => array(array('category' => 1, 'kdcab' => '101', 'sisa_nilai' => 10)),
        'asset_category' => array(array('id' => 3, 'nm_category' => 'alat')), 'asset' => array(array('id' => 5)),
    ), 'queries' => array('max(kd_asset)' => array(array('maxP' => null))));
    return run_endpoint('Asset', 'asset', $method, $scenario, $post, $args, function ($c) use ($scenario) {
        $c->Asset_model = new Fake_asset; $c->output = new Fake_out;
        foreach (array('hris', 'consultant') as $name) { $p = new ReflectionProperty($c, $name); $p->setValue($c, new Db); }
        if (empty($scenario['as_production'])) $c->Jurnal_model = new Fake_jurnal;
    });
}
$V = 'Assets.View'; $A = 'Assets.Add'; $M = 'Assets.Manage'; $D = 'Assets.Delete';
$all = array($V, $A, $M, $D);
$asset = array('nm_asset' => 'PRIVATE laptop', 'category' => '3', 'lokasi_asset' => 'PRIVATE', 'company_asset' => '1', 'depresiasi' => '1', 'nilai_asset' => '3,000,000', 'value' => '62,500', 'qty' => '2', 'tanggal' => '2026-10-12');
$editAll = array('helpa' => 'Y', 'kd_asset' => 'AST-101202610-03-00101') + $asset;
$editOne = array('helpa' => 'N', 'id' => '5', 'lokasi_asset' => 'PRIVATE', 'company_asset' => '1');
$cat = array('id' => '', 'nm_category' => 'PRIVATE', 'status' => 'Y');
$catEdit = array('id' => '3') + $cat;
$x = array('x' => '1');
ob_start();
permission_matrix('run', array(
    'index' => array('index', array($V), array(), array()),
    'type' => array('type', array($V), array(), array()),
    'data_side' => array('data_side', array($V), array(), array()),
    'data_side_category' => array('data_side_category', array($V), array(), array()),
    'modal_edit' => array('modal_edit', array($M), array(), array()),
    'modal_jurnal' => array('modal_jurnal', array($M), array(), array()),
    'modal_view' => array('modal_view', array($V), array(), array()),
    'modal' => array('modal', array($A), array(), array()),
    'InsertJurnal' => array('InsertJurnal', array($M), $x, array()),
    'saved_jurnal' => array('saved_jurnal', array($M), $x, array()),
    'saved' => array('saved', array($A), $asset, array()),
    'edit semua' => array('edit', array($M), $editAll, array()),
    'edit satu' => array('edit', array($M), $editOne, array()),
    'add_category form' => array('add_category', array($M), array(), array()),
    'add_category baru' => array('add_category', array($A), $cat, array()),
    'add_category edit' => array('add_category', array($M), $catEdit, array()),
    'hapus_category' => array('hapus_category', array($D), $x, array()),
), $all);

// Import: kontrak respons library dipertahankan, penolakan dicatat.
foreach (array('download_import_template', 'preview_import', 'save_import') as $method) {
    $r = run($method, array('perms' => array()), $x);
    check($r['status'] === 0 && $r['data']['reason'] === 'permission_denied', "$method tanpa izin: " . json_encode($r['data']));
    $r = run($method, array('perms' => $all, 'method' => 'put'), $x);
    check($r['status'] === 0 && $r['data']['reason'] === 'import_failed' && $r['error'] === null, "$method metode salah: " . json_encode($r['data']) . $r['error']);
}

// ---- simpan asset ----
$r = run('saved', array('perms' => $all), $asset);
check($r['status'] === 1 && $r['data']['row_count'] === 2 && json_decode($r['out'], true)['status'] === 1 && $trace === array('begin', 'insert_batch:asset', 'insert_batch:asset_generate', 'commit', 'history', 'audit'), 'simpan: ' . implode(',', $trace) . $r['out']);
failure_matrix('run', 'saved', 'saved', $all, $asset, array(), array('asset', 'asset_generate'));
$r = run('edit', array('perms' => $all), $editAll);
check($r['status'] === 1 && $trace === array('begin', 'update:asset', 'insert_batch:asset', 'commit', 'history', 'audit'), 'edit semua: ' . implode(',', $trace));
failure_matrix('run', 'edit semua', 'edit', $all, $editAll, array(), array('asset'));
failure_matrix('run', 'edit satu', 'edit', $all, $editOne, array(), array('asset'));
foreach (array(array('category' => "3' OR 1"), array('qty' => '0'), array('qty' => '100'), array('depresiasi' => 'x'), array('nm_asset' => ' '), array('nilai_asset' => '-1'), array('value' => 'x'), array('tanggal' => 'bukan tanggal'), array('company_asset' => array('1'))) as $override) {
    $r = run('saved', array('perms' => $all), $override + $asset);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote() && !$sql, 'saved tolak ' . json_encode($override));
}
foreach (array(array('helpa' => 'X'), array('helpa' => 'Y', 'kd_asset' => "AST-%' OR 1") + $asset, array('id' => "5 OR 1") + $editOne) as $post) {
    $r = run('edit', array('perms' => $all), $post);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'edit tolak');
}

// ---- jurnal ----
$r = run('saved_jurnal', array('perms' => $all), array('tgl_jurnal' => '2026-12'));
check($r['status'] === 1 && $trace === array('begin', 'query_delete:jurnal', 'query_delete:javh', 'insert_batch:jurnal', 'insert_batch:jurnal', 'insert_batch:javh', 'query_update:asset_generate', 'commit', 'query_insert:asset_jurnal_log', 'history', 'audit'), 'jurnal: ' . implode(',', $trace));
foreach (array('saved_jurnal', 'InsertJurnal') as $method) {
    $r = run($method, array('perms' => $all, 'tables' => array()), $x);
    check($r['status'] === 0 && $r['data']['reason'] === 'no_data' && !wrote(), "$method tanpa data tidak menghapus jurnal");
    $r = run($method, array('perms' => $all, 'method' => 'get'), array());
    check($r['status'] === 0 && $r['data']['reason'] === 'method_not_allowed' && !wrote(), "$method GET ditolak");
    // Di aplikasi asli Jurnal_model tidak dimuat: gagal sebelum menulis apa pun.
    $r = run($method, array('perms' => $all, 'as_production' => true), $x);
    check($r['status'] === 0 && $r['data']['reason'] === 'exception' && !wrote(), "$method produksi: " . $r['error']);
}
foreach (array("2026-12' OR 1", '2026-13', array('x')) as $tgl) {
    $r = run('saved_jurnal', array('perms' => $all), array('tgl_jurnal' => $tgl));
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote() && !$sql, 'periode ditolak');
}

// ---- kategori ----
failure_matrix('run', 'kategori baru', 'add_category', $all, $cat, array(), array('asset_category'));
failure_matrix('run', 'kategori edit', 'add_category', $all, $catEdit, array(), array('asset_category'));
failure_matrix('run', 'kategori hapus', 'hapus_category', $all, $x, array(), array('asset_category'));
foreach (array(array('id' => "3 OR 1"), array('nm_category' => ''), array('status' => "Y'")) as $override) {
    $r = run('add_category', array('perms' => $all), $override + $cat);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'kategori tolak');
}
foreach (array('hapus_category', 'modal_edit', 'modal_view', 'add_category') as $method) {
    $r = run($method, array('perms' => $all, 'segments' => array(3 => "5' OR '1")), $method === 'hapus_category' ? $x : array());
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote() && !$sql, "$method injeksi URL");
}
$r = run('hapus_category', array('perms' => $all, 'method' => 'get'), array());
check($r['status'] === 0 && $r['data']['reason'] === 'method_not_allowed' && !wrote(), 'hapus kategori GET ditolak');
$r = run('index', array('perms' => $all, 'read_exception' => true));
check($r['status'] === 0 && $r['data']['reason'] === 'exception', 'index exception');

// ---- model daftar: parameter aman dan keluaran di-escape ----
$_REQUEST = array('kdcab' => "1' OR 1", 'kategori' => "1' OR 1", 'search' => array('value' => array('x')), 'order' => array(array('column' => '9;DROP', 'dir' => 'asc;DROP')), 'start' => '0;DROP', 'length' => '-1', 'draw' => '1');
$row = array('id' => 1, 'kd_asset' => '<img>', 'nm_asset' => '<s>', 'nm_category' => '<u>', 'depresiasi' => 1, 'tgl_perolehan' => '2026-01-01', 'nilai_asset' => 1, 'value' => 1, 'status' => 'Y', 'updated_by' => '<i>', 'created_by' => 'a', 'updated_date' => null, 'created_date' => '2026-01-01');
foreach (array('getDataJSON', 'get_json_category') as $list) {
    $GLOBALS['scenario'] = array('queries' => array('SUM(' => array(array('total_aset' => 1, 'total_susut' => 1, 'total_sisa' => 1)), 'FROM' => array($row)));
    $sql = array();
    $model = (new ReflectionClass('Asset_model'))->newInstanceWithoutConstructor();
    $model->db = new Db; $model->uri = new Uri; $model->ENABLE_MANAGE = true;
    ob_start(); $model->$list(); $out = ob_get_clean();
    foreach ($sql as $query) check(strpos($query[0], 'DROP') === false && strpos($query[0], "' OR 1") === false, "$list SQL aman: " . $query[0]);
    foreach (array('<img>', '<s>', '<u>', '<i>"', '<I>') as $tag) check(stripos($out, $tag) === false, "$list di-escape $tag: $out");
}
ob_end_clean();
echo "PASS asset Batch8-9: $cases pemeriksaan\n";
