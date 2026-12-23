<?php
// Audit Trail Fase 14 batch 3-4: employees (13 endpoint).
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
require module_path('employees/controllers/Employees.php');
require module_path('employees/models/Employees_model.php');
function Enkripsi($v) { return 'enc:' . md5((string) $v); }

class Fake_hr
{
    private function read() { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); }
    function __call($n, $a) { $this->read(); return array(); }
    function getData($t, $f, $v) { $this->read(); return $GLOBALS['scenario']['tables']['detail'] ?? array((object) array('id' => $v, 'name' => 'PRIVATE <b>nama')); }
    function getArray($t, $w = array(), $k = '', $v = '') { $this->read(); return $t === 'hr_sentral.family' ? array(array('family_name' => '<img>')) : array('A' => 'PRIVATE'); }
    function getCount() { return 1; }
    function code_otomatis() { return 'EMP009'; }
    function code_otomatisNik() { return '2026120001'; }
    function Simpan($t, $d) { return $GLOBALS['ci']->db->insert($t, $d); }
    function getUpdate($t, $d, $f, $v) { $GLOBALS['ci']->db->where($f, $v); return $GLOBALS['ci']->db->update($t, $d); }
}
function run($method, $scenario, $post = array(), $args = array())
{
    $scenario += array('tables' => array('hr_sentral.employees' => array(array('id' => 'EMP001', 'nik' => '<s>', 'name' => 'PRIVATE <img>', 'hometown' => '<i>', 'relid' => '1', 'genderid' => 'L', 'nationality' => '<u>', 'birthday' => '1990-01-01',
        'permanent_id' => '', 'firstcontract_id' => '', 'secondcontract_id' => '', 'thirdcontract_id' => '', 'flag_active' => 'Y'))));
    return run_endpoint('Employees', 'employees', $method, $scenario, $post, $args, function ($c) use ($method) {
        $c->employees_model = new Fake_hr; $c->master_model = new Fake_hr;
        if ($method === 'get_data_employees') { $c->employees_model = (new ReflectionClass('Employees_model'))->newInstanceWithoutConstructor(); $c->employees_model->db = $c->db; $c->employees_model->input = $c->input; }
    });
}
$V = 'Master_Employee.View'; $A = 'Master_Employee.Add'; $M = 'Master_Employee.Manage'; $D = 'Master_Employee.Delete';
$all = array($V, $A, $M, $D);
$fam = array(array('family_name' => 'PRIVATE anak', 'id' => 'EMP999-001', 'created_by' => 'x'));
$new = array('name' => 'PRIVATE budi', 'salary' => 'PRIVATE', 'bank_account' => 'PRIVATE', 'id' => 'EMP001', 'created_by' => 'x', 'det_Family' => $fam, 'det_Education' => $fam);
$family = array('employee_id' => 'EMP001', 'family_name' => 'PRIVATE anak', 'name' => 'PRIVATE');
$post = array('method' => 'post');
ob_start();
permission_matrix('run', array(
    'index' => array('index', array($V), array(), array()),
    'add form' => array('add', array($A), array(), array()),
    'add simpan' => array('add', array($A), $new, array()),
    'addHisfamily form' => array('addHisfamily', array($A), array(), array()),
    'addHisfamily simpan' => array('addHisfamily', array($A), $family, array()),
    'family form' => array('family', array($A), array(), array()),
    'family simpan' => array('family', array($A), $family, array()),
    'listfamily' => array('listfamily', array($V), array(), array()),
    'addfamily' => array('addfamily', array($M), array(), array('EMP001')),
    'edit form' => array('edit', array($M), array(), array('EMP001')),
    'edit simpan' => array('edit', array($M), $new, array()),
    'view' => array('view', array($V), array(), array('EMP001')),
    'delete' => array('delete', array($D), array('x' => '1'), array('EMP001'), $post),
    'getDetail' => array('getDetail', array($V, $A, $M), array(), array('COM003')),
    'getDept' => array('getDept', array($V, $A, $M), array(), array('DIV1')),
    'getTitle' => array('getTitle', array($V, $A, $M), array(), array('DEP1')),
    'get_data_employees' => array('get_data_employees', array($V), array('start' => '0', 'length' => '10'), array()),
), $all);

// ---- simpan baru ----
$r = run('add', array('perms' => $all), $new);
check($r['status'] === 1 && $r['data']['id'] === 'EMP009' && $r['data']['action'] === 'insert' && json_decode($r['out'], true)['status'] === 1, 'baru: ' . $r['out']);
check($trace === array('begin', 'insert:employees', 'insert_batch:family', 'insert_batch:educational', 'commit', 'history', 'audit'), 'urutan baru: ' . implode(',', $trace));
$row = $written[0][2];
check($row['id'] === 'EMP009' && $row['created_by'] === 'tester' && $row['salary'] === Enkripsi('PRIVATE') && !isset($row['det_Family']), 'data baru: ' . json_encode($row));
check($written[1][2][0]['id'] === 'EMP009-001' && $written[1][2][0]['employee_id'] === 'EMP009' && $written[1][2][0]['created_by'] === 'tester', 'keluarga: id dari server');
failure_matrix('run', 'baru', 'add', $all, $new, array(), array('employees', 'family', 'educational'));

// ---- edit ----
$r = run('edit', array('perms' => $all), $new);
check($r['status'] === 1 && $r['data']['action'] === 'update' && $trace === array('begin', 'update:employees', 'query_delete:family', 'insert_batch:family', 'query_delete:educational', 'insert_batch:educational', 'commit', 'history', 'audit'), 'urutan edit: ' . implode(',', $trace));
check($written[1][2] === array('EMP001') && !isset($written[0][2]['id']) && $written[0][3] === array(array('id', 'EMP001')), 'edit: id dibinding');
failure_matrix('run', 'edit', 'edit', $all, $new, array(), array('employees', 'family', 'educational'));
failure_matrix('run', 'keluarga', 'family', $all, $family, array(), array('family'));
foreach (array(array('name' => ''), array('name' => array('x')), array('salary' => array('1')), array('a b' => '1'), array('det_Family' => 'x'), array('det_Family' => array('x'))) as $override) {
    foreach (array('add', 'edit') as $method) {
        $r = run($method, array('perms' => $all), $override + $new);
        check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), "$method tolak " . json_encode($override));
    }
}
$r = run('edit', array('perms' => $all), array('id' => "1' OR '1'='1") + $new);
check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'edit injeksi');
$r = run('edit', array('perms' => $all, 'tables' => array('detail' => array())), $new);
check($r['status'] === 0 && $r['data']['reason'] === 'not_found' && !wrote(), 'edit tidak ada');
$r = run('family', array('perms' => $all), array('employee_id' => "x' OR 1") + $family);
check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'keluarga injeksi');

// ---- hapus ----
$r = run('delete', array('perms' => $all, 'method' => 'get'), array(), array('EMP001'));
check($r['status'] === 0 && $r['data']['reason'] === 'method_not_allowed' && !wrote(), 'hapus GET ditolak');
$r = run('delete', array('perms' => $all, 'method' => 'post', 'affected' => 0), array(), array('EMP001'));
check($r['status'] === 0 && $r['data']['reason'] === 'not_found', 'hapus tidak ada');
failure_matrix('run', 'hapus', 'delete', $all, array(), array('EMP001'), array('employees'), $post);

// ---- id tidak valid ----
foreach (array('', "1' OR '1'='1", '../x') as $bad) {
    foreach (array('addfamily', 'edit', 'view', 'delete') as $method) {
        $r = run($method, array('perms' => $all, 'method' => 'post'), array(), array($bad));
        if ($method === 'edit') $r = run($method, array('perms' => $all), array(), array($bad));
        check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), "$method tolak '$bad'");
    }
    foreach (array('getDetail', 'getDept', 'getTitle') as $method) {
        $r = run($method, array('perms' => $all), array(), array($bad));
        check($r['status'] === 0 && $r['out'] === '[]', "$method tolak");
    }
}
foreach (array('view', 'edit', 'addfamily') as $method) {
    $r = run($method, array('perms' => $all, 'tables' => array('detail' => array())), array(), array('EMP404'));
    check($r['status'] === 0 && $r['data']['reason'] === 'not_found' && $r['error'] === 'redirect', "$method tidak ada");
}

// ---- keluaran di-escape ----
$r = run('view', array('perms' => $all), array(), array('EMP001'));
check($viewdata === array(), 'view lewat render');
$r = run('get_data_employees', array('perms' => $all), array('start' => '0;x', 'length' => 'abc', 'search' => array('value' => array('x'))));
check($r['status'] === 1 && strpos($r['out'], 'EMP001') !== false && strpos($r['out'], '<img>') === false && strpos($r['out'], '<s>') === false && strpos($r['out'], '<u>') === false && strpos($r['out'], '<i>"') === false, 'daftar di-escape: ' . $r['out']);

foreach (array(array('add', array()), array('view', array('EMP001')), array('getDept', array('DIV1'))) as list($method, $args)) {
    $r = run($method, array('perms' => $all, 'read_exception' => true), array(), $args);
    check($r['status'] === 0 && $r['data']['reason'] === 'exception', "$method exception");
}
ob_end_clean();
echo "PASS employees Batch3-4: $cases pemeriksaan\n";
