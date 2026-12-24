<?php
// Audit Trail Fase 14 batch 2: supplier (7 endpoint). Controller dan model daftar asli.
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
require module_path('supplier/controllers/Supplier.php');
require module_path('supplier/models/Supplier_model.php');

foreach (array('tableHeader', 'mainTitle', 'tableBodyCenter', 'tableBodyLeft', 'tableBodyRight') as $fn) eval("function $fn() { return array(); }");
function getColsChar($n) { return chr(64 + $n); }
function get_inventory_lv4() { return array(); }
function get_name($a, $b, $c, $d) { return '<i>nama'; }
class Any { function __call($n, $a) { return $this; } }
class PHPExcel extends Any {}
class PHPExcel_IOFactory { static function createWriter() { return new class { function save($t) { if (!empty($GLOBALS['scenario']['excel_fail'])) throw new RuntimeException('PRIVATE'); echo 'XLSDATA'; } }; } }

function run($method, $scenario, $post = array(), $args = array())
{
    $_REQUEST = $scenario['request'] ?? array('search' => array('value' => 'a'), 'order' => array(array('column' => '1', 'dir' => 'asc')), 'start' => '0', 'length' => '10', 'draw' => '1');
    $row = array('id' => 5, 'kode_supplier' => 'SUP2600001', 'nama' => 'PRIVATE <b>pt', 'nm_country' => 'id', 'telp' => '<s>', 'fax' => '', 'email' => '<img>', 'updated_by' => null, 'created_by' => 2, 'updated_date' => null, 'created_date' => '2026-12-01',
        'address' => 'PRIVATE', 'tax_number' => 'PRIVATE', 'tax_address' => '', 'bank_account' => 'PRIVATE', 'contact_person' => '', 'contact' => '', 'email2' => '', 'email3' => '', 'telp2' => '');
    $scenario += array('tables' => array('new_supplier' => array($row)), 'queries' => array("LIKE 'SUP-%'" => array(array('kode_supplier' => 'SUP-004')), 'FROM' => array($row)));
    return run_endpoint('Supplier', 'supplier', $method, $scenario, $post, $args, function ($c) {
        $model = (new ReflectionClass('Supplier_model'))->newInstanceWithoutConstructor();
        $model->db = $c->db; $model->uri = $c->uri; $model->ENABLE_MANAGE = true; $model->ENABLE_DELETE = true;
        $c->supplier_model = $model;
    });
}
$V = 'Master_Supplier.View'; $A = 'Master_Supplier.Add'; $M = 'Master_Supplier.Manage'; $D = 'Master_Supplier.Delete';
$all = array($V, $A, $M, $D);
$new = array('id' => '', 'nama' => 'PRIVATE pt', 'email' => 'private@private.test', 'jenis' => 'vendor', 'pkp' => '1', 'tax_number' => 'PRIVATE', 'bank_account' => 'PRIVATE', 'kode_supplier' => 'SUP-PALSU');
$edit = array('id' => '5') + $new;
ob_start();
permission_matrix('run', array(
    'index' => array('index', array($V), array(), array()),
    'get_json_supplier' => array('get_json_supplier', array($V), array(), array()),
    'add form' => array('add', array($A), array(), array()),
    'add form edit' => array('add', array($M), array(), array(), array('segments' => array(3 => '5'))),
    'add simpan' => array('add', array($A), $new, array()),
    'edit simpan' => array('add', array($M), $edit, array()),
    'edit' => array('edit', array($M), array('id' => '5'), array()),
    'detail' => array('detail', array($V), array('no_bom' => 'B1'), array()),
    'hapus' => array('hapus', array($D), array('id' => '5'), array()),
    'excel' => array('excel_report_all', array($V), array(), array()),
), $all);

$r = run('add', array('perms' => $all), $new);
check($r['status'] === 1 && $r['data']['action'] === 'insert' && json_decode($r['out'], true)['status'] === 1, 'simpan: ' . $r['out']);
check($trace === array('begin', 'insert:new_supplier', 'commit', 'history', 'audit') && $written[0][2]['kode_supplier'] === 'SUP-005' && $written[0][2]['created_by'] === 7 && !isset($written[0][2]['id']), 'data baru: ' . json_encode($written[0][2]));
$r = run('add', array('perms' => $all), $edit);
check($r['data']['action'] === 'update' && $r['data']['id'] === '5' && !isset($written[0][2]['kode_supplier']) && !isset($written[0][2]['id']) && $written[0][3] === array(array('id', 5)), 'data edit: ' . json_encode($written[0]));
$r = run('add', array('perms' => array($A)), $edit);
check($r['error'] === 'denied' && !wrote(), 'Add saja tidak bisa edit');
failure_matrix('run', 'simpan', 'add', $all, $new, array(), array('new_supplier'));
failure_matrix('run', 'edit', 'add', $all, $edit, array(), array('new_supplier'));
failure_matrix('run', 'hapus', 'hapus', $all, array('id' => '5'), array(), array('new_supplier'));
foreach (array(array('id' => '5 OR 1'), array('nama' => ' '), array('nama' => array('x')), array('email' => array('x'))) as $override) {
    $r = run('add', array('perms' => $all), $override + $new);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'simpan tolak ' . json_encode($override));
}
foreach (array(array('add', $edit), array('hapus', array('id' => '5'))) as list($method, $post)) {
    $r = run($method, array('perms' => $all, 'tables' => array()), $post);
    check($r['status'] === 0 && $r['data']['reason'] === 'not_found' && !wrote(), "$method tidak ada");
}
foreach (array(array(), array('id' => "5' OR 1"), array('id' => array('5'))) as $post) {
    $r = run('hapus', array('perms' => $all), $post);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'hapus tolak');
}
$r = run('edit', array('perms' => $all), array('id' => "5' OR 1"));
check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && $r['error'] === '400' && !$sql, 'edit injeksi');

$r = run('get_json_supplier', array('perms' => $all, 'request' => array('search' => array('value' => array('x')), 'order' => array(array('column' => '1;DROP', 'dir' => 'asc;DROP')), 'start' => '0;DROP', 'length' => '-1', 'draw' => '1')));
$last = end($sql)[0];
check($r['status'] === 1 && strpos($last, 'DROP') === false && strpos($last, 'ORDER BY  nama asc  LIMIT 0 ,10') !== false, 'urut aman: ' . $last);
check(strpos($r['out'], '<img>') === false && stripos($r['out'], '<b>pt') === false && strpos($r['out'], '<i>nama') === false && stripos($r['out'], '<I>NAMA') === false, 'daftar di-escape: ' . $r['out']);

$r = run('excel_report_all', array('perms' => $all));
check($r['status'] === 1 && $r['data']['row_count'] === 1 && substr($r['out'], -7) === 'XLSDATA', 'excel');
$r = run('excel_report_all', array('perms' => $all, 'excel_fail' => true));
check($r['status'] === 0 && $r['data']['reason'] === 'exception', 'excel gagal');
ob_end_clean();
echo "PASS supplier Batch2: $cases pemeriksaan\n";
