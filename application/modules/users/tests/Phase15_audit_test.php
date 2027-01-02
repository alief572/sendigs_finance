<?php
// Audit Trail Fase 15: users/Setting (6 endpoint) dan pengaturan 2FA (4 endpoint).
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
if (!defined('HRIS')) define('HRIS', 'hr_sentral');
class Front_Controller {}
function lang($k) { return $k; }
function current_url() { return '/x'; }
function validation_errors() { return 'PRIVATE'; }
function simpan_aktifitas() { $GLOBALS['trace'][] = 'legacy'; $GLOBALS['ci']->module_audit_recorder->defer('PRIVATE'); }
class PHPGangsta_GoogleAuthenticator { function createSecret() { return 'PRIVATESECRET'; } function getQRCodeGoogleUrl() { return 'u'; } }
require module_path('users/controllers/Setting.php');
require module_path('users/controllers/Users.php');

class Fake_users
{
    public $error = '';
    function delete($id) { return $GLOBALS['ci']->db->update('users', array('deleted' => 1)); }
    function find($id) { return isset($GLOBALS['scenario']['user']) ? ($GLOBALS['scenario']['user'] ?: false) : (object) array('deleted' => 0, 'department_id' => '', 'title_id' => '', 'password' => $GLOBALS['scenario']['hash'] ?? ''); }
    function insert($d) { return $GLOBALS['ci']->db->insert('users', $d) ? 12 : false; }
    function update($id, $d) { return $GLOBALS['ci']->db->update('users', $d); }
    function get_titles($d) { return array(array('id' => '1"', 'nm_title' => '<script>')); }
    function __call($n, $a) { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); return $this; }
    function count_all() { return 0; }
    function find_all() { return array(); }
}
class Fake_uperm
{
    function delete_where($w) { return $GLOBALS['ci']->db->delete('user_permissions') ? 1 : false; }
    function insert_batch($rows) { return $GLOBALS['ci']->db->insert_batch('user_permissions', $rows) !== false; }
}
class Fake_groups { function find_by($w) { return (object) array('id_group' => 3); } function insert($d) { return $GLOBALS['ci']->db->insert('user_groups', $d); } }
class Fake_perms { function actions_by_menu() { return array(); } }
class Fake_any { function __call($n, $a) { return array(); } }
class Fake_validation { function set_rules() {} function run() { return empty($GLOBALS['scenario']['invalid']); } }
class Fake_auth extends Auth
{
    function is_login() { return empty($GLOBALS['scenario']['guest']); }
}
class Tpl15 extends Tpl { function set_theme() {} function set_layout() {} }

function setting($method, $scenario, $post = array(), $args = array())
{
    $_GET = array();
    return run_endpoint('Setting', 'users', $method, $scenario + array('tables' => array('user_permissions' => array(array('id_permission' => 5), array('id_permission' => 6)))), $post, $args, function ($c) {
        $c->users_model = new Fake_users; $c->groups_model = new Fake_groups; $c->user_groups_model = new Fake_groups; $c->permissions_model = new Fake_perms; $c->user_permissions_model = new Fake_uperm;
        $c->Cabang_model = new Fake_any; $c->form_validation = new Fake_validation; $c->config = new Fake_any; $c->pagination = new Fake_any;
        $c->input = new class extends Input { function ip_address() { return '1.1.1.1'; } };
        $c->db = new class extends Db { function last_query() { return 'PRIVATE SQL'; } };
    });
}
function auth($method, $scenario = array(), $post = array())
{
    $user = array('username' => 'budi', 'password' => password_hash('rahasia', PASSWORD_BCRYPT, array('cost' => 4)), 'ga_secret' => null, 'nm_lengkap' => 'PRIVATE', 'id_user' => 7);
    $scenario += array('tables' => array('users' => array($user)));
    return run_endpoint('Users', 'auth', $method, $scenario, $post, array(), function ($c) use ($scenario) {
        $c->auth = new Fake_auth; $c->template = new Tpl15; $c->identitas_model = new Fake_any;
        if (array_key_exists('flag', $scenario)) $c->session->userdata['confirm_2fa'] = $scenario['flag'];
    });
}
$V = 'Users.View'; $A = 'Users.Add'; $M = 'Users.Manage'; $D = 'Users.Delete';
$all = array($V, $A, $M, $D);
$new = array('save' => '1', 'username' => 'PRIVATE', 'password' => 'PRIVATE', 'email' => 'PRIVATE', 'nm_lengkap' => 'PRIVATE', 'alamat' => 'PRIVATE', 'hp' => 'PRIVATE');
$perm = array('save' => '1', 'id_permissions' => array('6', '7', '7'));
ob_start();
permission_matrix('setting', array(
    'index' => array('index', array($V), array(), array()),
    'create form' => array('create', array($A), array(), array()),
    'edit form' => array('edit', array($M), array(), array('9')),
    'permission form' => array('permission', array($M), array(), array('9')),
    'permission simpan' => array('permission', array($M), $perm, array('9')),
    'get_titles' => array('get_titles', array($A, $M), array('department_id' => 'DEP1'), array()),
), $all);

// ---- tambah / ubah user ----
$r = setting('create', array('perms' => $all), $new);
check($r['status'] === 1 && $r['data']['id'] === '12' && $r['error'] === 'redirect' && $trace === array('begin', 'insert:users', 'insert:user_groups', 'commit', 'history', 'audit'), 'tambah: ' . implode(',', $trace) . json_encode($r['data']));
failure_matrix('setting', 'tambah', 'create', $all, $new, array(), array('users', 'user_groups'));
$r = setting('create', array('perms' => $all, 'invalid' => true), $new);
check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'validasi gagal: ' . json_encode($r['data']));
$r = setting('edit', array('perms' => $all), $new, array('9'));
check($r['status'] === 1 && $r['data']['action'] === 'update' && $r['error'] === 'redirect' && strpos($written[0][2]['password'], '$2y$') === 0, 'ubah: ' . json_encode($r['data']));
failure_matrix('setting', 'ubah', 'edit', $all, $new, array('9'), array('users'));
foreach (array('0', "1' OR 1", 'abc') as $bad) {
    foreach (array('edit', 'permission') as $method) {
        $r = setting($method, array('perms' => $all), $perm, array($bad));
        check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), "$method tolak $bad");
    }
}
$r = setting('permission', array('perms' => $all), $perm, array('1'));
check($r['status'] === 0 && !wrote(), 'izin superadmin tidak bisa diubah');
$r = setting('edit', array('perms' => $all, 'user' => false), array(), array('9'));
check($r['status'] === 0 && $r['data']['reason'] === 'not_found', 'user tidak ada');

// ---- izin user ----
$r = setting('permission', array('perms' => $all), $perm, array('9'));
check($r['status'] === 1 && $r['data']['permission_added'] === array(7) && $r['data']['permission_removed'] === array(5) && $r['data']['added_count'] === 1 && $r['data']['removed_count'] === 1, 'delta izin: ' . json_encode($r['data']));
check($trace === array('begin', 'delete:user_permissions', 'insert_batch:user_permissions', 'commit', 'history', 'audit') && count($written[1][2]) === 2, 'urutan izin: ' . implode(',', $trace));
failure_matrix('setting', 'izin', 'permission', $all, $perm, array('9'), array('user_permissions'));
foreach (array('x', array("1' OR 1"), array(array('1'))) as $bad) {
    $r = setting('permission', array('perms' => $all), array('id_permissions' => $bad) + $perm, array('9'));
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'izin tolak ' . json_encode($bad));
}

// ---- hapus user ----
$del = array('delete' => '1', 'checked' => array('9', '10'));
$r = setting('index', array('perms' => $all), $del);
check($r['status'] === 1 && $r['data']['id'] === array(9, 10) && $r['data']['row_count'] === 2 && $trace[0] === 'begin' && array_search('commit', $trace) < array_search('legacy', $trace), 'hapus: ' . implode(',', $trace));
$r = setting('index', array('perms' => array($V)), $del);
check($r['status'] === 0 && $r['data']['reason'] === 'permission_denied' && !wrote(), 'hapus tanpa izin');
failure_matrix('setting', 'hapus', 'index', $all, $del, array(), array('users'));
foreach (array('x', array("9' OR 1"), array()) as $bad) {
    $r = setting('index', array('perms' => $all), array('checked' => $bad) + $del);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'hapus tolak ' . json_encode($bad));
}

// ---- penyalin izin massal dimatikan ----
foreach (array(array(), $all) as $perms) {
    $r = setting('update_user_permission', array('perms' => $perms));
    check($r['status'] === 0 && $r['data']['reason'] === 'disabled' && $r['error'] === '404' && !wrote() && !$sql, 'update_user_permission mati: ' . $r['error']);
}
check(!method_exists('Setting', 'getArray') && !method_exists('Setting', 'default_select'), 'method tak terpakai dihapus');
$r = setting('get_titles', array('perms' => $all), array('department_id' => 'DEP1'));
check(strpos($r['out'], '<script>') === false, 'jabatan di-escape');
$r = setting('get_titles', array('perms' => $all), array('department_id' => "1' OR 1"));
check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input', 'jabatan injeksi');

// ---- 2FA ----
$ok = array('username' => 'budi', 'password' => 'rahasia');
foreach (array('confirm_reset_2fa' => array('reset', 'redirect'), 'confirm_setup_2fa' => array('setup', 'redirect')) as $method => list($action, $error)) {
    $r = auth($method);
    check($r['status'] === 1 && $r['error'] === null && !wrote(), "$method form");
    $r = auth($method, array(), $ok);
    check($r['status'] === 1 && $r['error'] === $error && $ci->session->userdata['confirm_2fa']['action'] === $action, "$method benar: " . $r['error']);
    foreach (array(array('password' => 'salah') + $ok, array('username' => 'admin') + $ok, array('password' => array('x')) + $ok) as $post) {
        $r = auth($method, array(), $post);
        check($r['status'] === 0 && $r['data']['reason'] === 'invalid_credentials' && empty($ci->session->userdata['confirm_2fa']), "$method salah");
    }
}
foreach (array('setup_2fa' => 'setup', 'reset_2fa' => 'reset') as $method => $action) {
    $good = array('action' => $action, 'id' => 7, 'time' => time());
    $r = auth($method, array('flag' => $good));
    check($r['status'] === 1 && $trace[0] === 'update:users', "$method sah: " . implode(',', $trace) . json_encode($r['data']));
    check($ci->session->userdata['confirm_2fa'] === null, "$method penanda sekali pakai");
    foreach (array(null, array('action' => 'x') + $good, array('id' => 8) + $good, array('time' => time() - 301) + $good) as $flag) {
        $r = auth($method, array('flag' => $flag));
        check($r['status'] === 0 && $r['data']['reason'] === 'not_confirmed' && $r['error'] === 'redirect' && !wrote(), "$method tanpa konfirmasi " . json_encode($flag));
    }
    $r = auth($method, array('flag' => $good, 'fail_on' => 'users'));
    check($r['status'] === 0 && $r['data']['reason'] === 'write_failed' && !in_array('history', $trace, true), "$method gagal tulis");
    $r = auth($method, array('flag' => $good, 'guest' => true));
    check($r['status'] === 0 && $r['data']['reason'] === 'not_logged_in' && !wrote(), "$method tamu");
}
$r = auth('setup_2fa', array('flag' => array('action' => 'setup', 'id' => 7, 'time' => time()), 'tables' => array('users' => array(array('ga_secret' => 'PRIVATE', 'id_user' => 7)))));
check($r['status'] === 0 && $r['data']['reason'] === 'already_enabled' && !wrote(), '2FA sudah aktif');
ob_end_clean();
echo "PASS users Fase15: $cases pemeriksaan\n";
