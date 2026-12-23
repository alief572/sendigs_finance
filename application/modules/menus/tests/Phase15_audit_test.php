<?php
// Audit Trail Fase 15: menus (8) dan permissions (7).
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
function simpan_aktifitas() { $GLOBALS['trace'][] = 'legacy'; $GLOBALS['ci']->module_audit_recorder->defer('PRIVATE'); }
require module_path('menus/controllers/Menus.php');
require module_path('permissions/controllers/Permissions.php');

class Fake_model15
{
    private $table;
    function __construct($table) { $this->table = $table; }
    function __call($n, $a) { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); if (strpos($n, 'pilih_') === 0) return array(); return $this; }
    function find_all() { return array(); }
    function find_by($w) { return $GLOBALS['ci']->db->get_where($this->table, $w)->row(); }
    function insert($d) { return $GLOBALS['ci']->db->insert($this->table, $d) ? 41 : false; }
    function update_batch($d, $k) { return $GLOBALS['ci']->db->update($this->table, $d); }
    function delete($id) { return $GLOBALS['ci']->db->delete($this->table); }
}
function run($class, $module, $method, $scenario, $post = array(), $args = array())
{
    $scenario += array('method' => 'post', 'segments' => array(3 => '5'), 'tables' => array(
        'menus' => array(array('id' => 5, 'title' => 'Bank', 'id_max' => 40)), 'permissions' => array(array('id_permission' => 5)),
    ), 'queries' => array('SHOW TABLE STATUS' => array(array('Auto_increment' => 100))));
    return run_endpoint($class, $module, $method, $scenario, $post, $args, function ($c) use ($module) {
        $c->db = new class extends Db { function last_query() { return 'SQL'; } };
        if ($module === 'menus') $c->Menus_model = new Fake_model15('menus');
        else $c->Permissions_model = new Fake_model15('permissions');
    });
}
function menu($method, $scenario, $post = array(), $args = array()) { return run('Menus', 'menus', $method, $scenario, $post, $args); }
function perm($method, $scenario, $post = array(), $args = array()) { return run('Permissions', 'permissions', $method, $scenario, $post, $args); }
function permissions_of($p) { return array("$p.View", "$p.Add", "$p.Manage", "$p.Delete"); }

ob_start();
$x = array('x' => '1');
$M = permissions_of('Menus');
$newMenu = array('type' => 'add', 'title' => 'Kas Kecil', 'link' => 'kas', 'status' => '1');
$editMenu = array('type' => 'edit', 'id' => '5') + $newMenu;
permission_matrix('menu', array(
    'index' => array('index', array($M[0]), array(), array()),
    'create' => array('create', array($M[1]), array(), array()),
    'edit' => array('edit', array($M[2]), array(), array()),
    'modalAdd_Permission' => array('modalAdd_Permission', array($M[1], $M[2]), array(), array()),
    'save baru' => array('save_data_Menus', array($M[1]), $newMenu, array()),
    'save edit' => array('save_data_Menus', array($M[2]), $editMenu, array()),
    'hapus' => array('hapus_Menus', array($M[3]), $x, array()),
), $M);
$P = permissions_of('Permissions');
$newPerm = array('type' => 'add', 'id_permission' => '', 'nm_permission' => 'Kas', 'ket' => 'View');
$editPerm = array('type' => 'edit', 'id_permission' => '5') + $newPerm;
permission_matrix('perm', array(
    'index' => array('index', array($P[0]), array(), array()),
    'create' => array('create', array($P[1]), array(), array()),
    'edit' => array('edit', array($P[2]), array(), array()),
    'save baru' => array('save_data_permissions', array($P[1]), $newPerm, array()),
    'save edit' => array('save_data_permissions', array($P[2]), $editPerm, array()),
    'hapus' => array('hapus_Permissions', array($P[3]), $x, array()),
), $P);

// Cetak/Excel: butuh View; model yang dirujuk tidak pernah ada, jadi tetap gagal dan tercatat.
foreach (array('menu' => $M, 'perm' => $P) as $runner => $all) {
    foreach (array(array('print_request', array('1')), array('downloadExcel', array())) as list($method, $args)) {
        $r = $runner($method, array('perms' => array()), array(), $args);
        check($r['status'] === 0 && $r['data']['reason'] === 'permission_denied' && $r['error'] === 'denied', "$runner $method tanpa izin");
        $r = $runner($method, array('perms' => $all), array(), $args);
        check($r['status'] === 0 && $r['data']['reason'] === 'exception' && !wrote(), "$runner $method rusak tercatat");
    }
}

// ---- menu ----
$r = menu('save_data_Menus', array('perms' => array()), $newMenu);
check(!wrote() && !$sql, 'tanpa izin tidak ada permission yang dibuat');
$r = menu('save_data_Menus', array('perms' => $M), $newMenu);
check($r['status'] === 1 && $r['data']['id'] === '41' && $trace === array('begin', 'insert_batch:permissions', 'insert:menus', 'commit', 'legacy', 'audit'), 'menu baru: ' . implode(',', $trace));
check($written[0][2][0]['nm_permission'] === 'Kas_Kecil.View' && $written[0][2][3]['id_permission'] === 103 && $written[1][2]['permission_id'] === 100 && json_decode($r['out'], true) === array('save' => true), 'data menu');
failure_matrix('menu', 'menu baru', 'save_data_Menus', $M, $newMenu, array(), array('permissions', 'menus'));
failure_matrix('menu', 'menu edit', 'save_data_Menus', $M, $editMenu, array(), array('menus'));
$r = menu('hapus_Menus', array('perms' => $M), $x);
check($r['status'] === 1 && $trace === array('begin', 'delete:permissions', 'delete:menus', 'commit', 'legacy', 'audit'), 'hapus menu: ' . implode(',', $trace));
failure_matrix('menu', 'hapus menu', 'hapus_Menus', $M, $x, array(), array('permissions', 'menus'));
$r = menu('hapus_Menus', array('perms' => $M, 'tables' => array('menus' => array(array('id' => 5, 'title' => 'Expense'), array('id' => 6, 'title' => 'Expense')))), $x);
check($r['status'] === 1 && !in_array('delete:permissions', $trace, true), 'judul kembar: permission dipertahankan');
foreach (array(array('title' => ' '), array('title' => array('x')), array('link' => array('x'))) as $override) {
    $r = menu('save_data_Menus', array('perms' => $M), $override + $newMenu);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'menu tolak');
}
$r = menu('save_data_Menus', array('perms' => $M), array('id' => "5' OR 1") + $editMenu);
check($r['data']['reason'] === 'invalid_input' && !wrote(), 'menu id injeksi');
$r = menu('save_data_Menus', array('perms' => $M, 'tables' => array()), $editMenu);
check($r['data']['reason'] === 'not_found' && !wrote(), 'menu tidak ada');

// ---- permission ----
$r = perm('save_data_permissions', array('perms' => $P), $newPerm);
check($r['status'] === 1 && $r['data']['id'] === '41' && $written[0][2]['nm_permission'] === 'Kas.View' && $trace === array('begin', 'insert:permissions', 'commit', 'legacy', 'audit'), 'permission baru: ' . implode(',', $trace));
failure_matrix('perm', 'permission baru', 'save_data_permissions', $P, $newPerm, array(), array('permissions'));
failure_matrix('perm', 'permission edit', 'save_data_permissions', $P, $editPerm, array(), array('permissions'));
failure_matrix('perm', 'permission hapus', 'hapus_Permissions', $P, $x, array(), array('permissions'));
foreach (array(array('nm_permission' => ''), array('ket' => array('x')), array('id_permission' => "1' OR 1")) as $override) {
    $r = perm('save_data_permissions', array('perms' => $P), $override + $newPerm);
    check($r['data']['reason'] === 'invalid_input' && !wrote(), 'permission tolak');
}
foreach (array(array('menu', 'hapus_Menus', $M), array('perm', 'hapus_Permissions', $P)) as list($runner, $method, $all)) {
    $r = $runner($method, array('perms' => $all, 'method' => 'get'));
    check($r['status'] === 0 && $r['data']['reason'] === 'method_not_allowed' && !wrote(), "$method GET ditolak");
    $r = $runner($method, array('perms' => $all, 'segments' => array(3 => "5' OR 1")), $x);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote() && !$sql, "$method injeksi");
    $r = $runner($method, array('perms' => $all, 'tables' => array()), $x);
    check($r['status'] === 0 && $r['data']['reason'] === 'not_found' && !wrote(), "$method tidak ada");
}
foreach (array('menu' => $M, 'perm' => $P) as $runner => $all) {
    $r = $runner('edit', array('perms' => $all, 'segments' => array(3 => "x'")));
    check($r['status'] === 0 && $r['error'] === 'redirect' && $r['data']['reason'] === 'invalid_input', "$runner edit injeksi");
}
ob_end_clean();
echo "PASS menus dan permissions Fase15: $cases pemeriksaan\n";
