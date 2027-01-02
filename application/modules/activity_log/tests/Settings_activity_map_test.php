<?php
// Peta Activity Log batch 9b (user, hak akses, 2FA, permission, menu), termasuk kerahasiaan password.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require APPPATH . 'libraries/Document_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$create = function ($table, $columns, $key = 'id INTEGER PRIMARY KEY') use ($db) {
    $db->query('CREATE TABLE ' . $table . ' (' . $key . ', ' . implode(' TEXT, ', explode(',', $columns)) . ' TEXT)');
};
$create('users', 'username,password,nm_lengkap,email,hp,alamat,kota,kdcab,department_id,title_id,employee_id,st_aktif,deleted,ga_secret', 'id_user INTEGER PRIMARY KEY');
$create('user_permissions', 'id_permission', 'id_user TEXT');
$create('permissions', 'nm_permission,ket,nm_menu,id_menu', 'id_permission INTEGER PRIMARY KEY');
$create('menus', 'title,link,icon,target,group_menu,parent_id,permission_id,status,"order"');

$activity = function ($module) use ($db) {
    return new Document_activity($db, require APPPATH . "modules/$module/libraries/" . ucfirst($module) . '_activity_map.php');
};
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$has = function ($r, array $expected) use ($lines) {
    $missing = array_diff($expected, $lines($r));
    check(!$missing, 'Tidak tampil: ' . implode('; ', $missing) . ' dalam ' . implode('; ', $lines($r)));
};
$secret = function ($r, array $values) {
    $json = json_encode($r);
    foreach ($values as $value) { check(strpos($json, $value) === false, "Data sensitif bocor: $value"); }
};

$hash = '$2y$12$abcdefghijklmnopqrstuv';
$other = '$2y$12$zyxwvutsrqponmlkjihgfe';
$private = array('$2y$12$', 'rahasia-sandi', 'KUNCI2FA', hash('sha256', $hash), hash('sha256', $other), 'budi@contoh.id', '081234567890', 'Jalan Rahasia');
$db->insert('permissions', array('id_permission' => 1, 'nm_permission' => 'Users.View', 'nm_menu' => 'Users'));
$db->insert('permissions', array('id_permission' => 2, 'nm_permission' => 'Users.Add', 'nm_menu' => 'Users'));

// User: tambah, ganti password, hapus.
$user = $activity('users');
$user->begin('create', array('save' => '1', 'password' => 'rahasia-sandi'));
$db->insert('users', array('id_user' => 7, 'username' => 'budi', 'password' => $hash, 'email' => 'budi@contoh.id', 'hp' => '081234567890', 'alamat' => 'Jalan Rahasia', 'st_aktif' => '1', 'deleted' => '0'));
$r = $user->finish(1, array('id' => '7'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'budi', 'Tambah user');
$has($r, array('User budi|Username|>budi', 'User budi|Password|>(tersembunyi)', 'User budi|HP|>********7890'));
$secret($r, $private);
$user->begin('edit', array('save' => '1', 'password' => 'rahasia-sandi'), array('7'));
$db->update('users', array('password' => $other), array('id_user' => 7));
$r = $user->finish(1, array('id' => '7'));
check($r['action'] === 'Edit', 'Edit user');
$has($r, array('User budi|Password|(tersembunyi)>(tersembunyi) (diubah)'));
check(count($r['changes']['detail_changes']) === 1, 'Hanya password yang berubah');
$secret($r, $private);
// User mengganti password sendiri; membuka halamannya saja tidak tercatat.
$user->begin('ganti_password', array('lama' => 'rahasia-sandi', 'baru' => 'rahasia-sandi'), array('7'));
$db->update('users', array('password' => $hash), array('id_user' => 7));
$r = $user->finish(1, array('id' => '7'));
check($r['action'] === 'Ganti password' && $r['ref_no'] === 'budi', 'Ganti password');
$has($r, array('User budi|Password|(tersembunyi)>(tersembunyi) (diubah)'));
$secret($r, $private);
$user->begin('ganti_password', array(), array('7'));
check(!empty($user->finish(1, array())['read']), 'Halaman ganti password tercatat');
$user->begin('edit', array(), array('7'));
check(!empty($user->finish(1, array())['read']), 'Form edit tercatat');

// Hak akses: hanya yang ditambah dan dicabut.
$db->insert('user_permissions', array('id_user' => '7', 'id_permission' => '1'));
$user->begin('permission', array('save' => '1'), array('7'));
$db->delete('user_permissions', array('id_user' => '7'));
$db->insert('user_permissions', array('id_user' => '7', 'id_permission' => '2'));
$r = $user->finish(1, array('id' => '7'));
check($r['action'] === 'Ubah hak akses' && $r['ref_no'] === 'budi', 'Hak akses');
$has($r, array('Hak akses Users.View|Diberikan|Ya>', 'Hak akses Users.Add|Diberikan|>Ya'));
check(count($r['changes']['detail_changes']) === 2, 'Hanya selisih hak akses');
$secret($r, $private);

// 2FA: kunci tidak pernah tampil.
$user->begin('setup_2fa', array(), array('7'));
$db->update('users', array('ga_secret' => 'KUNCI2FA'), array('id_user' => 7));
$r = $user->finish(1, array('id' => '7'));
$has($r, array('User budi|2FA|Nonaktif>Aktif'));
$secret($r, $private);
$user->begin('reset_2fa', array(), array('7'));
$db->update('users', array('ga_secret' => null), array('id_user' => 7));
$has($user->finish(1, array('id' => '7')), array('User budi|2FA|Aktif>Nonaktif'));

$user->begin('index', array('delete' => '1', 'checked' => array('7')));
$db->update('users', array('deleted' => '1'), array('id_user' => 7));
$r = $user->finish(1, array('id' => array(7)));
check($r['action'] === 'Hapus', 'Hapus user');
$has($r, array('User budi|Dihapus|Tidak>Ya'));
$secret($r, $private);
$user->begin('index', array());
check(!empty($user->finish(1, array())['read']), 'Daftar user tercatat');

// Permission.
$permission = $activity('permissions');
$permission->begin('save_data_permissions', array('type' => 'edit', 'id_permission' => '2'));
$db->update('permissions', array('nm_permission' => 'Users.Create'), array('id_permission' => 2));
$r = $permission->finish(1, array('id' => '2'));
check(array_column($r['refs'], 'ref_no') === array('Users.Create', 'Users.Add'), 'Ganti nama permission');
$permission->begin('hapus_Permissions', array(), array('2'));
$db->delete('permissions', array('id_permission' => 2));
$r = $permission->finish(1, array('id' => '2'));
check($r['action'] === 'Hapus' && $r['ref_no'] === 'Users.Create', 'Hapus permission');

// Menu baru membawa permission-nya; hapus menu ikut menampilkan permission yang terhapus.
$menu = $activity('menus');
$menu->begin('save_data_Menus', array('type' => 'add', 'title' => 'Laporan Uji'));
foreach (array('View', 'Add', 'Manage', 'Delete') as $i => $name) {
    $db->insert('permissions', array('id_permission' => 10 + $i, 'nm_permission' => "Laporan_Uji.$name", 'nm_menu' => 'Laporan Uji'));
}
$db->insert('menus', array('id' => 4, 'title' => 'Laporan Uji', 'permission_id' => '10', 'parent_id' => '0', 'status' => '1'));
$r = $menu->finish(1, array('id' => '4'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'Laporan Uji', 'Tambah menu');
$has($r, array('Menu Laporan Uji|Permission|>Laporan_Uji.View', 'Permission Laporan_Uji.Delete|Nama|>Laporan_Uji.Delete'));
$menu->begin('hapus_Menus', array(), array('4'));
$db->delete('permissions', array('nm_menu' => 'Laporan Uji'));
$db->delete('menus', array('id' => 4));
$r = $menu->finish(1, array('id' => '4'));
check($r['action'] === 'Hapus' && $r['ref_no'] === 'Laporan Uji', 'Hapus menu');
$has($r, array('Permission Laporan_Uji.View|Nama|Laporan_Uji.View>'));

echo "PASS: peta activity log batch 9b (user, hak akses, permission, menu)\n";
