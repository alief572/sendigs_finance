<?php
// Kolom file_lain (migrasi 005): model nyata + driver SQLite CI.
define('BASEPATH', dirname(__DIR__, 4) . '/system/'); define('APPPATH', dirname(__DIR__, 3) . '/');
function &get_instance() { static $ci; if ($ci === null) $ci = new stdClass; return $ci; }
function log_message($l, $m) {} function load_class($n, $d) { return null; }
class BF_Model {}
require BASEPATH . 'database/DB.php';
require dirname(__DIR__) . '/models/Penerimaan_pph_23_model.php';
$n = 0; function ok($c, $m) { global $n; $n++; if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }
function model($withColumn) {
    $db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
    $db->query('CREATE TABLE tr_pph_bukti_potong(id INTEGER PRIMARY KEY, id_detail_penerimaan INTEGER, file TEXT' . ($withColumn ? ', file_lain TEXT' : '') . ')');
    $db->query("INSERT INTO tr_pph_bukti_potong(id_detail_penerimaan, file) VALUES(5, 'a.pdf')");
    $m = (new ReflectionClass('Penerimaan_pph_23_model'))->newInstanceWithoutConstructor();
    $m->db = $db; return $m;
}
$m = model(true);
$m->db->query("UPDATE tr_pph_bukti_potong SET file_lain = '[\"b.png\",\"c.jpg\"]'");
ok($m->multi_file_installed(), 'kolom terdeteksi');
ok($m->berkas('bupot', '5')['name'] === 'a.pdf' && $m->berkas('bupot', '5', 1)['name'] === 'b.png' && $m->berkas('bupot', '5', 2)['name'] === 'c.jpg', 'berkas per urutan');
ok($m->berkas('bupot', '5', 3) === null && $m->berkas('surat', '5', 1) === null, 'urutan di luar daftar atau jenis lain: null');
$m->db->query("UPDATE tr_pph_bukti_potong SET file_lain = 'bukan json'");
ok($m->berkas('bupot', '5', 1) === null && $m->berkas('bupot', '5')['name'] === 'a.pdf', 'isi rusak tidak mengganggu file utama');
$m = model(false);
ok(!$m->multi_file_installed() && $m->berkas('bupot', '5', 1) === null && $m->berkas('bupot', '5')['name'] === 'a.pdf', 'tanpa migrasi: file utama tetap terbuka');
echo "PASS file bukti potong tambahan (model): $n checks\n";
