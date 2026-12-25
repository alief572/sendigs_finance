<?php
// Hanya memakai database buangan di MariaDB lokal; dibuat dan dihapus oleh tes ini.
// Jalankan: php application/modules/activity_log/tests/Mysql_test.php --isolated-local-db
if (!in_array('--isolated-local-db', $argv, true)) { fwrite(STDERR, "Butuh --isolated-local-db\n"); exit(2); }
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
function &get_instance() { return $GLOBALS['ci']; }
#[\AllowDynamicProperties]
class CI_Model { public function __construct() {} }
require BASEPATH . 'database/DB.php';
require APPPATH . 'libraries/Audit_logger.php';
require dirname(__DIR__) . '/models/Activity_log_model.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

$name = 'activity_log_test';
mysqli_report(MYSQLI_REPORT_OFF);
$admin = new mysqli('127.0.0.1', 'root', '');
check(!$admin->connect_errno, 'MariaDB lokal tidak bisa dihubungi');
check($admin->query("SHOW DATABASES LIKE '$name'")->num_rows === 0, "Database $name sudah ada; tes berhenti agar tidak menimpa");
check($admin->query("CREATE DATABASE `$name`"), 'CREATE DATABASE gagal');
try {
    $admin->select_db($name);
    $run = function ($sql) use ($admin) {
        check($admin->multi_query($sql), 'SQL gagal: ' . $admin->error);
        do { if ($result = $admin->store_result()) { $result->free(); } } while ($admin->more_results() && $admin->next_result());
        check(!$admin->errno, 'SQL gagal: ' . $admin->error);
    };
    $run('CREATE TABLE logs (id varchar(50) NOT NULL PRIMARY KEY, module varchar(50), methode varchar(50), username varbinary(30), data text, `sql` text,
        ip_address varchar(15), agent text, platform varchar(50), status char(10), message text, created_at datetime, created_by int) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;
        CREATE TABLE permissions (id_permission int AUTO_INCREMENT PRIMARY KEY, nm_permission varchar(45), ket varchar(255), nm_menu varchar(255), created_on datetime);
        INSERT INTO logs (id, module, username, status, message, created_at) VALUES (\'lama\', \'expense\', \'andi\', \'1\', \'sebelum migrasi\', \'2026-10-01 00:00:00\');');

    $GLOBALS['ci'] = (object) array(
        'db' => (object) array('dbdriver' => 'mysqli', 'hostname' => '127.0.0.1', 'username' => 'root', 'password' => '', 'database' => $name, 'port' => 3306, 'char_set' => 'utf8', 'encrypt' => false, 'dbprefix' => ''),
        'router' => new class { public function fetch_module() { return 'expense'; } public function fetch_class() { return 'Expense'; } public function fetch_method() { return 'save'; } },
        'session' => new class { public function userdata($key) { return array('username' => 'andi', 'id_user' => 9); } },
        'input' => new class { public function ip_address() { return '127.0.0.1'; } public function user_agent() { return 'Windows'; } });
    $logger = new Audit_logger();
    check($logger->write('Sebelum migrasi', 1), 'Pemanggil lama harus tersimpan sebelum migrasi');
    check($logger->write('Aksi sebelum migrasi', 1, array('action' => 'Edit')) === false, 'Kolom baru belum ada, harus gagal tanpa melempar');

    $dir = dirname(__DIR__) . '/migrations/';
    foreach (array(1, 2) as $pass) {
        $run(file_get_contents($dir . '001_activity_log_schema.sql'));
        $run(file_get_contents($dir . '002_register_activity_log_permission.sql'));
    }
    $one = function ($sql) use ($admin) { return $admin->query($sql)->fetch_row()[0]; };
    check((int) $one("SELECT COUNT(*) FROM permissions WHERE nm_permission='Activity_Log.View'") === 1, 'Permission ganda');
    check((int) $one("SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics WHERE table_schema='$name' AND table_name='logs' AND index_name LIKE 'idx_logs_%'") === 2, 'Indeks salah');
    check($one("SELECT CONCAT(message, IFNULL(action,'-'), IFNULL(changes,'-')) FROM logs WHERE id='lama'") === 'sebelum migrasi--', 'Log lama berubah');

    $logger = new Audit_logger();
    $refs = array(array('ref_table' => 'tr_expense', 'ref_id' => 1, 'ref_no' => 'ER-1'), array('ref_table' => 'tr_rp_pengajuan_h', 'ref_id' => 2, 'ref_no' => 'PGJ-1'));
    check($logger->write('Ajukan PGJ-1', 1, array('action' => 'Ajukan', 'refs' => $refs, 'changes' => array('new' => array('Total' => str_repeat('9', 70000))))), 'Tulis logs + log_refs gagal');
    check((int) $one('SELECT COUNT(*) FROM log_refs') === 2 && (int) $one("SELECT LENGTH(changes) FROM logs WHERE action='Ajukan'") > 65535, 'Data tidak lengkap');

    $db = DB(array('dbdriver' => 'mysqli', 'hostname' => '127.0.0.1', 'username' => 'root', 'password' => '', 'database' => $name, 'char_set' => 'utf8', 'dbcollat' => 'utf8_general_ci', 'db_debug' => false), true);
    $model = new Activity_log_model();
    $model->db = $db;
    $all = array('date_from' => '', 'date_to' => '');
    $page = $model->page($model->options($all));
    check($page['recordsTotal'] === 3 && $page['recordsFiltered'] === 1 && $page['data'][0]['action'] === 'Ajukan', 'Daftar default salah di MariaDB');
    check($model->page($model->options($all + array('ref' => 'ER-1', 'search' => 'PGJ', 'legacy' => '1', 'login' => '1', 'failed' => '1')))['recordsFiltered'] === 1, 'Riwayat/pencarian salah di MariaDB');
    check($model->page($model->options($all + array('search' => '%')))['recordsFiltered'] === 0, 'Wildcard tidak di-escape di MariaDB');
    check($model->detail($page['data'][0]['id'])['documents'] === array('ER-1', 'PGJ-1'), 'Dokumen terkait salah');
    check($model->choices()['actions'] === array('Ajukan') && count(iterator_to_array($model->export_rows($model->options($all)), false)) === 1, 'Pilihan atau export salah');

    $run('DROP TABLE log_refs');
    $before = (int) $one('SELECT COUNT(*) FROM logs');
    $logger = new Audit_logger();
    check($logger->write('Harus dibatalkan', 1, array('action' => 'Edit', 'refs' => $refs)) === false, 'Gagal tulis refs harus false');
    check((int) $one('SELECT COUNT(*) FROM logs') === $before, 'Baris logs tidak di-rollback');
    check($logger->write('Masih bisa', 1), 'Koneksi rusak setelah rollback');
    echo "PASS: MariaDB asli: migrasi dua kali, kompatibilitas, tulis transaksional, rollback, query halaman\n";
} finally {
    $admin->query("DROP DATABASE `$name`");
}
