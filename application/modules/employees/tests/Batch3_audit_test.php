<?php
// Audit Trail Fase 14 batch 3-4: employees (modul hanya baca, 3 endpoint).
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
require module_path('employees/controllers/Employees.php');
require module_path('employees/models/Employees_model.php');

class Fake_hr
{
    private function read() { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); }
    function __call($n, $a) { $this->read(); return array(); }
    function getData($t, $f, $v) { $this->read(); return $GLOBALS['scenario']['tables']['detail'] ?? array((object) array('id' => $v, 'company_id' => 'COM003', 'flag_active' => 'Y', 'name' => 'PRIVATE <b>nama')); }
    function getArray($t, $w = array(), $k = '', $v = '') { $this->read(); return $t === 'hr_sentral.family' ? array(array('family_name' => '<img>')) : array('A' => 'PRIVATE'); }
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
$V = 'Master_Employee.View';
$all = array($V, 'Master_Employee.Add', 'Master_Employee.Manage', 'Master_Employee.Delete');
ob_start();
permission_matrix('run', array(
    'index' => array('index', array($V), array(), array()),
    'view' => array('view', array($V), array(), array('EMP001')),
    'get_data_employees' => array('get_data_employees', array($V), array('start' => '0', 'length' => '10'), array()),
), $all);

// ---- jalur tulis sudah dihapus ----
foreach (array('add', 'edit', 'delete', 'addHisfamily', 'family', 'addfamily', 'listfamily', 'getDetail', 'getDept', 'getTitle') as $method) {
    check(!method_exists('Employees', $method), "$method masih ada");
}

// ---- id tidak valid ----
foreach (array('', "1' OR '1'='1", '../x') as $bad) {
    $r = run('view', array('perms' => $all), array(), array($bad));
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), "view tolak '$bad'");
}

// ---- profil hanya karyawan aktif COM003 ----
foreach (array(
    'tidak ada' => array(),
    'perusahaan lain' => array((object) array('id' => 'EMP404', 'company_id' => 'COM001', 'flag_active' => 'Y')),
    'non-aktif' => array((object) array('id' => 'EMP404', 'company_id' => 'COM003', 'flag_active' => 'N')),
) as $case => $detail) {
    $r = run('view', array('perms' => $all, 'tables' => array('detail' => $detail)), array(), array('EMP404'));
    check($r['status'] === 0 && $r['data']['reason'] === 'not_found' && $r['error'] === 'redirect' && $viewdata === array(), "view $case");
}

// ---- keluaran di-escape ----
$r = run('view', array('perms' => $all), array(), array('EMP001'));
check($viewdata === array(), 'view lewat render');
$r = run('get_data_employees', array('perms' => $all), array('start' => '0;x', 'length' => 'abc', 'search' => array('value' => array('x'))));
check($r['status'] === 1 && strpos($r['out'], 'EMP001') !== false && strpos($r['out'], '<img>') === false && strpos($r['out'], '<s>') === false && strpos($r['out'], '<u>') === false && strpos($r['out'], '<i>"') === false, 'daftar di-escape: ' . $r['out']);

$r = run('view', array('perms' => $all, 'read_exception' => true), array(), array('EMP001'));
check($r['status'] === 0 && $r['data']['reason'] === 'exception', 'view exception');
ob_end_clean();
echo "PASS employees Batch3-4: $cases pemeriksaan\n";
