<?php
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
#[\AllowDynamicProperties]
class CI_Model { public function __construct() {} }
require BASEPATH . 'database/DB.php';
require dirname(__DIR__) . '/models/Activity_log_model.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$db->query('CREATE TABLE logs (id TEXT PRIMARY KEY, module TEXT, methode TEXT, username TEXT, data TEXT, sql TEXT, ip_address TEXT, agent TEXT, platform TEXT, status TEXT, message TEXT, created_at TEXT, created_by INTEGER, action TEXT, ref_no TEXT, changes TEXT)');
$db->query('CREATE TABLE log_refs (log_id TEXT, ref_table TEXT, ref_id TEXT, ref_no TEXT)');
$model = new Activity_log_model();
$model->db = $db;
$changes = json_encode(array('old' => array('Jumlah' => '1', 'Nama' => 'a', 'Kota' => 'x'), 'new' => array('Jumlah' => '2', 'Nama' => 'b', 'Kota' => 'y'),
    'detail_changes' => array(array('row' => 'Item 1', 'field' => 'Harga', 'old' => '5', 'new' => '6')), 'omitted' => 3));
foreach (array(
    array('a', 'expense', 'andi', '1', '2026-10-05 10:00:00', 'Edit', 'ER-1', $changes, 'Edit expense ER-1'),
    array('b', 'request_payment', 'finance', '1', '2026-10-06 10:00:00', 'Ajukan', 'PGJ-1', null, 'Ajukan PGJ-1'),
    array('c', 'expense', 'andi', '0', '2026-10-07 10:00:00', 'Setujui', 'ER-2', null, 'Ditolak sistem'),
    array('d', 'auth', 'andi', '1', '2026-10-08 10:00:00', 'Login', null, null, 'Login berhasil'),
    array('e', 'auth', 'andi', '0', '2026-10-08 11:00:00', 'Login gagal', null, null, 'Password ditolak'),
    array('f', 'jurnal_all', 'finance', '1', '2026-10-09 10:00:00', null, null, null, 'Log lama 100% <x>'),
    array('g', 'expense', 'andi', null, '2026-09-30 10:00:00', 'Tambah', 'ER-1', null, 'Tambah ER-1'),
) as $row) {
    $db->insert('logs', array_combine(array('id', 'module', 'username', 'status', 'created_at', 'action', 'ref_no', 'changes', 'message'), $row));
}
foreach (array(array('a', 'tr_expense', '1', 'ER-1'), array('b', 'tr_rp', '1', 'PGJ-1'), array('b', 'tr_expense', '1', 'ER-1')) as $ref) {
    $db->insert('log_refs', array_combine(array('log_id', 'ref_table', 'ref_id', 'ref_no'), $ref));
}
$base = array('date_from' => '2026-10-01', 'date_to' => '2026-10-31');
$ids = function ($extra = array()) use ($model, $base) { return array_column($model->page($model->options($extra + $base))['data'], 'id'); };
check($ids() === array('b', 'a'), 'Default harus menyembunyikan login, gagal, dan log lama');
check($ids(array('login' => '1')) === array('e', 'd', 'b', 'a'), 'Centang login salah');
check($ids(array('failed' => '1')) === array('c', 'b', 'a'), 'Centang gagal salah');
check($ids(array('legacy' => '1')) === array('f', 'b', 'a'), 'Centang log lama salah');
check($ids(array('module' => 'expense')) === array('a') && $ids(array('action' => 'Ajukan')) === array('b') && $ids(array('user' => 'andi')) === array('a'), 'Filter dropdown salah');
check($ids(array('ref' => 'ER-1', 'date_from' => '', 'date_to' => '')) === array('b', 'a', 'g'), 'Riwayat lintas dokumen salah');
check($ids(array('search' => array('value' => 'PGJ'))) === array('b') && $ids(array('search' => 'ER-1')) === array('b', 'a'), 'Pencarian salah');
check($ids(array('search' => '100%', 'legacy' => '1')) === array('f') && $ids(array('search' => '%', 'legacy' => '0')) === array(), 'Wildcard pencarian tidak di-escape');
check($ids(array('search' => "x' OR 1=1 --")) === array() && $ids(array('ref' => "x' OR 1=1 --")) === array(), 'Injeksi lolos');
$page = $model->page($model->options(array('length' => '1', 'start' => '1') + $base));
check($page['recordsTotal'] === 7 && $page['recordsFiltered'] === 2 && $page['data'][0]['id'] === 'a', 'Paging salah');
check(count($page['data'][0]['preview']) === 2 && $page['data'][0]['more'] === 5 && !array_key_exists('changes', $page['data'][0]), 'Ringkasan perubahan salah');
$detail = $model->detail('b');
check($detail['documents'] === array('PGJ-1', 'ER-1') && $detail['lines'] === array() && $model->detail('zz') === null, 'Detail dokumen salah');
check($model->detail('a')['lines'][3] === array('group' => 'Item 1', 'field' => 'Harga', 'old' => '5', 'new' => '6'), 'Baris detail salah');
$choices = $model->choices();
check($choices['users'] === array('andi', 'finance') && in_array('Edit', $choices['actions'], true) && !in_array(null, $choices['actions'], true), 'Pilihan filter salah');
$export = iterator_to_array($model->export_rows($model->options($base), 1), false);
check(count($export) === 2 && $export[0][4] === 'PGJ-1; ER-1' && strpos($export[1][6], 'Jumlah: 1 -> 2') !== false && strpos($export[1][6], '+3 perubahan') !== false, 'Export salah');
foreach (array(array('date_from' => '2026-02-30'), array('date_from' => '2026-10-11', 'date_to' => '2026-10-01'), array('module' => array()), array('length' => 'x')) as $invalid) {
    try { $model->options($invalid); throw new RuntimeException('Filter tidak valid diterima'); }
    catch (InvalidArgumentException $expected) {}
}
echo "PASS: filter default, tiga centang, riwayat dokumen, pencarian, paging, detail, export\n";
