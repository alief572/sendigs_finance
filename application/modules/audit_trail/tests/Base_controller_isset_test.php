<?php
// Regresi: di HMVC, library tersimpan di CI::$APP dan hanya terbaca lewat __get. Tanpa __isset,
// isset($this->module_audit_recorder) bernilai false sehingga wrapper audit diam-diam tidak mencatat apa pun.
define('BASEPATH', 1);
class CI { public static $APP; }
// Tiruan MX_Controller asli: hanya __get, tanpa __isset.
class MX_Controller { public function __get($class) { return CI::$APP->$class; } }
require dirname(__DIR__, 3) . '/core/Base_Controller.php';

$checks = 0;
function ok($condition, $message) { global $checks; $checks++; if (!$condition) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

CI::$APP = new stdClass();
$controller = (new ReflectionClass('Base_Controller'))->newInstanceWithoutConstructor();
ok(!isset($controller->module_audit_recorder), 'belum dimuat');
CI::$APP->module_audit_recorder = new stdClass();
CI::$APP->db = new stdClass();
ok(isset($controller->module_audit_recorder), 'recorder yang dimuat harus terdeteksi');
ok(!isset($controller->db), 'isset properti lain tidak boleh berubah');
echo "PASS Base_Controller isset: $checks pemeriksaan\n";
