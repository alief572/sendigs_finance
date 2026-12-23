<?php
// Audit Trail Fase 15: coa_expense (5) dan master_bank (6).
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
function simpan_aktifitas() { $GLOBALS['trace'][] = 'legacy'; $GLOBALS['ci']->module_audit_recorder->defer('PRIVATE'); }
require module_path('coa_expense/controllers/Coa_expense.php');
require module_path('master_bank/controllers/Master_bank.php');
require module_path('master_bank/models/Master_bank_model.php');

class Fake_coa
{
    function GetList() { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); return false; }
    function GetData($id) { return isset($GLOBALS['scenario']['tables']['coa_expense'][0]) ? (object) array('id' => $id) : false; }
    function insert($d) { return $GLOBALS['ci']->db->insert('coa_expense', $d) ? 8 : false; }
    function update_batch($d, $k) { return $GLOBALS['ci']->db->update('coa_expense', $d); }
    function delete($id) { return $GLOBALS['ci']->db->delete('coa_expense'); }
}
class Fake_combo { function GetCoaCombo() { return array(); } }
class Db15 extends Db { function last_query() { return 'SQL'; } function insert_id() { return 12; } function field_exists() { return false; } }

function coa($method, $scenario, $post = array(), $args = array())
{
    $scenario += array('method' => 'post', 'tables' => array('coa_expense' => array(array('id' => 5))));
    return run_endpoint('Coa_expense', 'coa_expense', $method, $scenario, $post, $args, function ($c) {
        $c->db = new Db15; $c->Coa_expense_model = new Fake_coa; $c->All_model = new Fake_combo;
    });
}
function bank($method, $scenario, $post = array(), $args = array())
{
    $row = array('id' => 5, 'bank' => '2', 'rekening' => 'PRIVATE', 'nama' => 'PRIVATE <img>', 'coa_bank' => '<s>', 'nama_bank' => '<u>');
    $scenario += array('method' => 'post', 'tables' => array('ms_bank' => array($row), 'list_bank' => array(), 'coa_master' => array(array('nama' => '<i>'))));
    return run_endpoint('Master_bank', 'master_bank', $method, $scenario, $post, $args, function ($c) {
        $c->db = new Db15;
        $p = new ReflectionProperty($c, 'accounting'); $p->setValue($c, new Db15);
        $model = (new ReflectionClass('Master_bank_model'))->newInstanceWithoutConstructor();
        $model->db = $c->db; $model->input = $c->input;
        $mp = new ReflectionProperty($model, 'accounting'); $mp->setValue($model, new Db15);
        $c->Master_bank_model = $model;
    });
}
function perms($p) { return array("$p.View", "$p.Add", "$p.Manage", "$p.Delete"); }
ob_start();
$C = perms('Coa_expense'); $B = perms('Master_Bank');
$newCoa = array('id' => '', 'jenis_pengeluaran' => 'Expense', 'keterangan' => 'PRIVATE', 'coa' => array('6101-01-01 - Biaya', '6101-01-02 - Lain'));
$editCoa = array('id' => '5') + $newCoa;
$newBank = array('id' => '', 'bank' => '2', 'no_rek' => 'PRIVATE', 'nama_rek' => 'PRIVATE', 'coa_bank' => '1101-02-01');
$editBank = array('id' => '5') + $newBank;
$id = array('id' => '5');
permission_matrix('coa', array(
    'index' => array('index', array($C[0]), array(), array()),
    'create' => array('create', array($C[1]), array(), array()),
    'edit' => array('edit', array($C[2]), array(), array('5')),
    'save baru' => array('save', array($C[1]), $newCoa, array()),
    'save edit' => array('save', array($C[2]), $editCoa, array()),
    'delete' => array('delete', array($C[3]), array('x' => '1'), array('5')),
), $C);
permission_matrix('bank', array(
    'index' => array('index', array($B[0]), array(), array()),
    'add' => array('add', array($B[1], $B[2]), array(), array()),
    'get_data_bank' => array('get_data_bank', array($B[0]), array('start' => '0', 'length' => '10'), array()),
    'save baru' => array('save_bank', array($B[1]), $newBank, array()),
    'save edit' => array('save_bank', array($B[2]), $editBank, array()),
    'del_bank' => array('del_bank', array($B[3]), $id, array()),
    'EditBank' => array('EditBank', array($B[2]), $id, array()),
), $B);

// ---- COA expense ----
$r = coa('save', array('perms' => $C), $newCoa);
check($r['status'] === 1 && $r['data']['id'] === '8' && $written[0][2]['coa'] === '6101-01-01;6101-01-02' && $trace === array('begin', 'insert:coa_expense', 'commit', 'legacy', 'audit'), 'coa baru: ' . implode(',', $trace));
failure_matrix('coa', 'coa baru', 'save', $C, $newCoa, array(), array('coa_expense'));
failure_matrix('coa', 'coa edit', 'save', $C, $editCoa, array(), array('coa_expense'));
failure_matrix('coa', 'coa hapus', 'delete', $C, array('x' => '1'), array('5'), array('coa_expense'), array('method' => 'post'));
foreach (array(array('jenis_pengeluaran' => 'X'), array('coa' => 'x'), array('coa' => array()), array('coa' => array('Select An Option')), array('coa' => array(array('x'))), array('keterangan' => array('x')), array('id' => "5' OR 1")) as $override) {
    $r = coa('save', array('perms' => $C), $override + $newCoa);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'coa tolak ' . json_encode($override));
}
$r = coa('delete', array('perms' => $C, 'method' => 'get'), array(), array('5'));
check($r['data']['reason'] === 'method_not_allowed' && !wrote(), 'coa hapus GET');
foreach (array('edit', 'delete') as $method) {
    $r = coa($method, array('perms' => $C), array('x' => '1'), array("5' OR 1"));
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote() && !$sql, "coa $method injeksi");
    $r = coa($method, array('perms' => $C, 'tables' => array()), array('x' => '1'), array('9'));
    check($r['status'] === 0 && $r['data']['reason'] === 'not_found' && !wrote(), "coa $method tidak ada");
}

// ---- bank ----
$r = bank('save_bank', array('perms' => $B), $newBank);
check($r['status'] === 1 && $r['data']['id'] === '12' && json_decode($r['out'], true)['status'] === 1 && $trace === array('begin', 'insert:ms_bank', 'commit', 'history', 'audit'), 'bank baru: ' . implode(',', $trace));
failure_matrix('bank', 'bank baru', 'save_bank', $B, $newBank, array(), array('ms_bank'));
failure_matrix('bank', 'bank edit', 'save_bank', $B, $editBank, array(), array('ms_bank'));
failure_matrix('bank', 'bank hapus', 'del_bank', $B, $id, array(), array('ms_bank'));
foreach (array(array('bank' => 'x'), array('no_rek' => ' '), array('nama_rek' => array('x')), array('coa_bank' => null), array('id' => "5' OR 1")) as $override) {
    $r = bank('save_bank', array('perms' => $B), $override + $newBank);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'bank tolak ' . json_encode($override));
}
foreach (array('del_bank', 'EditBank') as $method) {
    $r = bank($method, array('perms' => $B), array('id' => "5' OR 1"));
    check($r['data']['reason'] === 'invalid_input' && !wrote() && !$sql, "$method injeksi");
    $r = bank($method, array('perms' => $B, 'tables' => array()), $id);
    check($r['data']['reason'] === 'not_found' && !wrote(), "$method tidak ada");
}
$r = bank('get_data_bank', array('perms' => $B), array('start' => 'x', 'length' => '-1'));
check($r['status'] === 1 && strpos($r['out'], '<img>') === false && strpos($r['out'], '<s>') === false && strpos($r['out'], '<u>') === false, 'daftar bank di-escape: ' . $r['out']);
$r = coa('index', array('perms' => $C, 'read_exception' => true));
check($r['status'] === 0 && $r['data']['reason'] === 'exception', 'coa index exception');
ob_end_clean();
echo "PASS coa_expense dan master_bank Fase15: $cases pemeriksaan\n";
