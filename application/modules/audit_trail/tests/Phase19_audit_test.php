<?php
// Jalankan: php application/modules/audit_trail/tests/Phase19_audit_test.php (tanpa database).
// Laporan jurnal lama sudah ditutup: setiap endpoint tetap 404 dan percobaannya tercatat sekali.
// AUDIT_SRC=<folder application lain> dipakai untuk membuktikan tes gagal di kode lama.
define('BASEPATH', __DIR__);
define('APPPATH', dirname(__DIR__, 3) . '/');
$src = getenv('AUDIT_SRC') ?: APPPATH;
$events = array();

function log_message($level, $message) {}
function audit_log($message, $status, $event) { global $events; $events[] = array('status' => $status) + $event; return true; }
class Halt extends Exception {}
function show_404() { throw new Halt('404'); }
function &get_instance() { global $CI; return $CI; }

class FakeSession { function userdata($k) { return array('id_user' => 1, 'username' => 'tester'); } }
class CI { public $session; }
$CI = new CI();
$CI->session = new FakeSession();
require APPPATH . 'libraries/Module_audit_recorder.php';

class FakeLoad {
    function __construct(private $owner) {}
    function library($name) {
        if ($name !== 'Module_audit_recorder') throw new LogicException('modul tertutup tidak boleh memuat ' . $name);
        $this->owner->module_audit_recorder = new Module_audit_recorder();
    }
    function __call($name, $args) { throw new LogicException('modul tertutup tidak boleh memanggil ' . $name); }
}
#[\AllowDynamicProperties]
class Admin_Controller {
    function __construct() {
        $this->load = new FakeLoad($this);
        $this->router = (object) array('method' => $GLOBALS['method']);
    }
}

$n = 0;
function check($value, $message) { global $n; $n++; if (!$value) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

$endpoints = array(
    'report_jurnal_invoicing' => array('index', 'view_jurnal', 'export_excel', 'get_data_jurnal_invoicing'),
    'report_jurnal_payment' => array('index', 'get_data_jurnal', 'view_jurnal', 'export_excel', 'export_jurnal'),
    'report_jurnal_penerimaan' => array('index', 'view_jurnal', 'export_excel', 'get_data_jurnal_penerimaan'),
);
$total = 0;
foreach ($endpoints as $module => $methods) {
    $class = ucfirst($module);
    require $src . "modules/$module/controllers/$class.php";
    foreach ($methods as $method) {
        check(method_exists($class, $method), "$module/$method ada");
        $GLOBALS['method'] = $method;
        $events = array();
        try { new $class(); check(false, "$module/$method harus 404"); } catch (Halt $e) {}
        check(count($events) === 1, "$module/$method tepat satu event (" . count($events) . ')');
        $e = $events[0];
        check($e['module'] === $module && $e['methode'] === $method && $e['status'] === 0
            && $e['data']['reason'] === 'replaced_by_jurnal_all' && $e['data']['outcome'] === 'denied', "$module/$method isi event: " . json_encode($e));
        $total++;
    }
}
check($total === 13, '13 endpoint');
echo "PASS: $n assertions\n";
