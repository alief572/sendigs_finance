<?php
// Audit Trail Fase 14 batch 1: departements (5 endpoint).
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
require module_path('departements/controllers/Departements.php');

class Fake_master
{
    function getDatadept() { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); return array((object) array('id' => 'DEP001')); }
    function getDepartments() { return array(); }
    function getCompanies($w) { return array(); }
    function getDivisions($w) { return array(); }
    function optionDivisions($w) { return array(); }
    function code_otomatis($t, $p) { return 'DEP009'; }
    function getData($t, $f, $v) { return $GLOBALS['scenario']['tables']['detail'] ?? array((object) array('id' => $v)); }
    function getArray($t, $w, $k, $v) { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); return array('DIV1' => 'PRIVATE'); }
    function Simpan($t, $d) { return $GLOBALS['ci']->db->insert($t, $d); }
}
function run($method, $scenario, $post = array(), $args = array())
{
    return run_endpoint('Departements', 'departements', $method, $scenario, $post, $args, function ($c) { $c->Master_model = new Fake_master; });
}
$V = 'Master_Department.View'; $A = 'Master_Department.Add'; $M = 'Master_Department.Manage'; $D = 'Master_Department.Delete';
$all = array($V, $A, $M, $D);
$new = array('name' => 'PRIVATE gudang', 'company_id' => 'COM01', 'division_id' => 'DIV01');
ob_start();
permission_matrix('run', array(
    'index' => array('index', array($V), array(), array()),
    'add form' => array('add', array($A), array(), array()),
    'add simpan' => array('add', array($A), $new, array()),
    'edit' => array('edit', array($M), array(), array('DEP001')),
    'delete' => array('delete', array($D), array('x' => '1'), array('DEP001'), array('method' => 'post')),
    'getDetail' => array('getDetail', array($V, $A, $M), array(), array('COM01')),
), $all);

$r = run('add', array('perms' => $all), $new + array('id' => 'DEP001', 'created_by' => 'x', 'is_admin' => '1'));
check($r['status'] === 1 && $r['data']['id'] === 'DEP009' && $r['data']['action'] === 'insert' && json_decode($r['out'], true)['status'] === 1, 'simpan: ' . $r['out']);
check($trace === array('begin', 'insert:departments', 'commit', 'history', 'audit'), 'urutan: ' . implode(',', $trace));
check(array_keys($written[0][2]) === array('id', 'name', 'company_id', 'division_id', 'created_by', 'created') && $written[0][2]['id'] === 'DEP009' && $written[0][2]['created_by'] === 'tester', 'hanya kolom form: ' . json_encode($written[0][2]));
failure_matrix('run', 'simpan', 'add', $all, $new, array(), array('departments'));
foreach (array('name' => '  ', 'company_id' => '', 'division_id' => "1' OR 1", 'name ' => array('x')) as $field => $value) {
    $r = run('add', array('perms' => $all), array(trim($field) => $value) + $new);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote() && json_decode($r['out'], true)['status'] === 2, "simpan tolak $field");
}

$r = run('delete', array('perms' => $all, 'method' => 'get'), array(), array('DEP001'));
check($r['status'] === 0 && $r['data']['reason'] === 'method_not_allowed' && !wrote() && $r['error'] === 'redirect', 'hapus lewat GET ditolak: ' . json_encode($r['data']));
$r = run('delete', array('perms' => $all, 'method' => 'post'), array(), array('DEP001'));
check($r['status'] === 1 && $trace === array('begin', 'delete:departments', 'commit', 'flash', 'history', 'audit'), 'hapus: ' . implode(',', $trace));
$r = run('delete', array('perms' => $all, 'method' => 'post', 'affected' => 0), array(), array('DEP001'));
check($r['status'] === 0 && $r['data']['reason'] === 'not_found' && in_array('rollback', $trace, true), 'hapus tidak ada');
failure_matrix('run', 'hapus', 'delete', $all, array(), array('DEP001'), array('departments'), array('method' => 'post'));
foreach (array('', "1' OR '1'='1") as $bad) {
    foreach (array('edit', 'delete') as $method) {
        $r = run($method, array('perms' => $all, 'method' => 'post'), array(), array($bad));
        check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), "$method tolak id");
    }
    $r = run('getDetail', array('perms' => $all), array(), array($bad));
    check($r['status'] === 0 && $r['out'] === '[]', 'getDetail tolak id');
}
$r = run('edit', array('perms' => $all, 'tables' => array('detail' => array())), array(), array('DEP404'));
check($r['status'] === 0 && $r['data']['reason'] === 'not_found', 'edit tidak ada');
foreach (array(array('index', array()), array('getDetail', array('COM01'))) as list($method, $args)) {
    $r = run($method, array('perms' => $all, 'read_exception' => true), array(), $args);
    check($r['status'] === 0 && $r['data']['reason'] === 'exception' && $r['error'] === 'PRIVATE', "$method exception");
}
ob_end_clean();
echo "PASS departements Batch1: $cases pemeriksaan\n";
