<?php
// Audit Trail Fase 14 batch 5-7: master_customers (23 endpoint).
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
require module_path('master_customers/controllers/Master_customers.php');

class Fake_customer
{
    function __call($n, $a) { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); return array(); }
    function generate_id() { return 'MC2600009'; }
    function generate_Category() { return 'CC2600009'; }
    function carikota($id) { return array((object) array('id_prov' => "1'><img>", 'nama_kota' => '<script>')); }
}
class Fake_extra { function __call($n, $a) { return array(); } function generate_id() { return 'MS2600001'; } }

function run($method, $scenario, $post = array(), $args = array())
{
    $_GET = $scenario['get'] ?? array('id_prov' => '31');
    $scenario += array('tables' => array(
        'master_customers' => array(array('id_customer' => 'MC1', 'name_customer' => 'PRIVATE <b>')), 'child_customer_category' => array(array('x' => 1)), 'child_supplier_category' => array(array('x' => 1)),
        'master_supplier' => array(array('x' => 1)), 'ms_compotition' => array(array('x' => 1)), 'ms_inventory_category1' => array(array('x' => 1)),
    ));
    return run_endpoint('Master_customers', 'master_customers', $method, $scenario, $post, $args, function ($c) use ($scenario) {
        $c->Customer_model = new Fake_customer;
        if (empty($scenario['as_production'])) { $c->Suplier_model = new Fake_extra; $c->Inventory_2_model = new Fake_extra; }
    });
}
$V = 'Master_customers.View'; $A = 'Master_customers.Add'; $M = 'Master_customers.Manage'; $D = 'Master_customers.Delete';
$all = array($V, $A, $M, $D);
$pic = array(array('name_pic' => 'PRIVATE', 'phone_pic' => 'PRIVATE', 'email_pic' => 'PRIVATE', 'position_pic' => 'PRIVATE'));
$cust = array('name_customer' => 'PRIVATE pt', 'no_rekening' => 'PRIVATE', 'npwp' => 'PRIVATE', 'address_invoice' => 'PRIVATE', 'senin' => '1', 'data1' => $pic, 'data2' => array(array('id_category_customer' => 'CC1')));
$custEdit = array('id_customer' => 'MC1') + $cust;
$sup = array('name_suplier' => 'PRIVATE pt', 'data1' => $pic);
$supEdit = array('id_suplier' => 'MS1') + $sup;
$cat = array('name_category_customer' => 'PRIVATE', 'customer_code' => 'X');
$catEdit = array('id_category_customer' => 'CC1') + $cat;
$inv = array('hd1' => array('1' => array('id_inventory' => 'I1', 'inventory_1' => 'T1', 'nm_inventory' => 'PRIVATE')), 'data1' => array(array('name_compotition' => 'PRIVATE')), 'data2' => array(array('id_compotition' => '9', 'name_compotition' => 'PRIVATE')));
$id = array('id' => 'X1');
ob_start();
$endpoints = array(
    'index' => array('index', array($V), array(), array()),
    'viewCustomer' => array('viewCustomer', array($V), array(), array('MC1')),
    'editCustomer' => array('editCustomer', array($M), array(), array('MC1')),
    'EditCategory' => array('EditCategory', array($M), array(), array('CC1')),
    'ViewCategory' => array('ViewCategory', array($V), array(), array('CS1')),
    'viewInventory' => array('viewInventory', array($V), $id, array()),
    'addCustomer' => array('addCustomer', array($A), array(), array()),
    'addInternational' => array('addInternational', array($A), array(), array()),
    'addCategory' => array('addCategory', array($A), array(), array()),
    'delDetail' => array('delDetail', array($D), $id, array()),
    'deleteCategory' => array('deleteCategory', array($D), $id, array()),
    'deletelokal' => array('deletelokal', array($D), $id, array()),
    'deleteinternational' => array('deleteinternational', array($D), $id, array()),
    'saveNewCategory' => array('saveNewCategory', array($A), $cat, array()),
    'saveNewcustomer' => array('saveNewcustomer', array($A), $cust, array()),
    'saveEditcustomer' => array('saveEditcustomer', array($M), $custEdit, array()),
    'saveNewInternational' => array('saveNewInternational', array($A), $sup, array()),
    'saveEditLocal' => array('saveEditLocal', array($M), $supEdit, array()),
    'saveEditInternational' => array('saveEditInternational', array($M), $supEdit, array()),
    'saveEditCategory' => array('saveEditCategory', array($M), $catEdit, array()),
    'saveEditinventory' => array('saveEditinventory', array($M), $inv, array()),
    'getkota' => array('getkota', array($V, $A, $M), array(), array()),
    'saveNewinventoryold' => array('saveNewinventoryold', array($A), array('inventory_1' => 'T', 'nm_inventory' => 'N'), array()),
);
permission_matrix('run', $endpoints, $all);

// ---- customer baru / edit ----
$r = run('saveNewcustomer', array('perms' => $all), $cust);
check($r['status'] === 1 && $r['data']['id'] === 'MC2600009' && json_decode($r['out'], true)['status'] === 1, 'customer baru: ' . $r['out']);
check($trace === array('begin', 'insert:master_customers', 'insert:child_customer_pic', 'insert:child_category_customer', 'commit', 'history', 'audit'), 'urutan: ' . implode(',', $trace));
check($written[0][2]['senin'] === 'Y' && $written[0][2]['selasa'] === 'N' && $written[0][2]['adress_invoice'] === 'PRIVATE' && $written[0][2]['created_by'] === 7 && $written[1][2]['name_pic'] === 'PRIVATE' && $written[1][2]['id_customer'] === 'MC2600009' && $written[2][2]['name_category_customer'] === 'CC1', 'data: ' . json_encode($written));
$r = run('saveEditcustomer', array('perms' => $all), $custEdit);
check($r['status'] === 1 && !isset($written[0][2]['created_by']) && !isset($written[0][2]['created_on']) && $written[0][3] === array(array('id_customer', 'MC1')), 'edit tidak menimpa pembuat: ' . json_encode($written[0]));
check($trace === array('begin', 'update:master_customers', 'delete:child_customer_pic', 'insert:child_customer_pic', 'delete:child_category_customer', 'insert:child_category_customer', 'commit', 'history', 'audit'), 'urutan edit: ' . implode(',', $trace));
$r = run('saveNewcustomer', array('perms' => $all), array('name_customer' => 'x'));
check($r['status'] === 1 && $trace === array('begin', 'insert:master_customers', 'commit', 'history', 'audit'), 'tanpa baris anak tetap tersimpan');

$tables = array('master_customers', 'child_customer_pic', 'child_category_customer');
failure_matrix('run', 'saveNewcustomer', 'saveNewcustomer', $all, $cust, array(), $tables);
failure_matrix('run', 'saveEditcustomer', 'saveEditcustomer', $all, $custEdit, array(), $tables);
failure_matrix('run', 'saveEditLocal', 'saveEditLocal', $all, $supEdit, array(), array('master_supplier', 'child_supplier_pic'));
failure_matrix('run', 'saveEditInternational', 'saveEditInternational', $all, $supEdit, array(), array('master_supplier', 'child_supplier_pic'));
failure_matrix('run', 'saveNewInternational', 'saveNewInternational', $all, $sup, array(), array('master_supplier', 'child_supplier_pic'));
failure_matrix('run', 'saveNewCategory', 'saveNewCategory', $all, $cat, array(), array('child_customer_category'));
failure_matrix('run', 'saveEditCategory', 'saveEditCategory', $all, $catEdit, array(), array('child_customer_category'));
failure_matrix('run', 'saveEditinventory', 'saveEditinventory', $all, $inv, array(), array('ms_inventory_category1', 'ms_compotition'));
failure_matrix('run', 'saveNewinventoryold', 'saveNewinventoryold', $all, array(), array(), array('ms_inventory_category1'));
foreach (array('delDetail' => 'ms_compotition', 'deleteCategory' => 'child_customer_category', 'deletelokal' => 'master_customers', 'deleteinternational' => 'master_supplier') as $method => $table) {
    $r = run($method, array('perms' => $all), $id);
    check($r['status'] === 1 && $r['data']['action'] === 'delete' && $trace === array('begin', "update:$table", 'commit', 'history', 'audit') && $written[0][2]['deleted_by'] === 7, "$method: " . implode(',', $trace));
    failure_matrix('run', $method, $method, $all, $id, array(), array($table));
    $r = run($method, array('perms' => $all, 'tables' => array()), $id);
    check($r['status'] === 0 && $r['data']['reason'] === 'not_found' && !wrote(), "$method tidak ada");
    foreach (array(array(), array('id' => "1' OR '1"), array('id' => array('x'))) as $post) {
        $r = run($method, array('perms' => $all), $post);
        check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), "$method tolak id");
    }
}
foreach (array(array('saveEditcustomer', $custEdit), array('saveEditLocal', $supEdit), array('saveEditCategory', $catEdit), array('saveEditinventory', $inv)) as list($method, $post)) {
    $r = run($method, array('perms' => $all, 'tables' => array()), $post);
    check($r['status'] === 0 && $r['data']['reason'] === 'not_found' && !wrote(), "$method tidak ada");
}
foreach (array(array('saveNewcustomer', array('name_customer' => ' ') + $cust), array('saveNewcustomer', array('telephone' => array('x')) + $cust), array('saveNewcustomer', array('data1' => 'x') + $cust),
    array('saveNewcustomer', array('data1' => array(array('name_pic' => array('x')))) + $cust), array('saveEditcustomer', array('id_customer' => "1' OR 1") + $custEdit),
    array('saveEditLocal', array('id_suplier' => '') + $supEdit), array('saveNewCategory', array('name_category_customer' => '') + $cat),
    array('saveEditinventory', array('hd1' => 'x')), array('saveEditinventory', array('data2' => array(array('id_compotition' => "1' OR 1", 'name_compotition' => 'x'))) + $inv)) as list($method, $post)) {
    $r = run($method, array('perms' => $all), $post);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), "$method tolak " . json_encode($post));
}
foreach (array('viewCustomer', 'editCustomer', 'EditCategory', 'ViewCategory') as $method) {
    $r = run($method, array('perms' => $all), array(), array("1' OR '1"));
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input', "$method injeksi");
    $r = run($method, array('perms' => $all, 'tables' => array()), array(), array('X9'));
    check($r['status'] === 0 && $r['data']['reason'] === 'not_found', "$method tidak ada");
}
// Di aplikasi asli Suplier_model dan Inventory_2_model tidak dimuat: tetap gagal, kini tercatat.
foreach (array(array('addInternational', array()), array('saveNewInternational', $sup), array('viewInventory', $id), array('saveNewinventoryold', array())) as list($method, $post)) {
    $r = run($method, array('perms' => $all, 'as_production' => true), $post);
    check($r['status'] === 0 && $r['data']['reason'] === 'exception' && !wrote(), "$method gagal tercatat: " . $r['error']);
}
$r = run('viewCustomer', array('perms' => $all), array(), array('MC1'));
check($viewdata['results']['cus'][0]->name_customer === 'PRIVATE &lt;b&gt;', 'data form di-escape');
$r = run('getkota', array('perms' => $all));
check($r['status'] === 1 && strpos($r['out'], '<script>') === false && strpos($r['out'], '<img>') === false, 'kota di-escape: ' . $r['out']);
$r = run('getkota', array('perms' => $all, 'get' => array('id_prov' => "1' OR 1")));
check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input', 'kota injeksi');
$r = run('index', array('perms' => $all, 'read_exception' => true));
check($r['status'] === 0 && $r['data']['reason'] === 'exception', 'index exception');
ob_end_clean();
echo "PASS master_customers Batch5-7: $cases pemeriksaan\n";
