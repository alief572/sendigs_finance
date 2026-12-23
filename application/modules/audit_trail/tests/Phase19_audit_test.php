<?php
// Jalankan: php application/modules/audit_trail/tests/Phase19_audit_test.php (tanpa database).
// Versi upgrade/php-8.5: laporan jurnal masih hidup, jadi audit hanya mencatat; izin dan output tidak diubah.
define('BASEPATH', __DIR__);
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array();
$eventFile = $argv[2] ?? null;

function log_message($level, $message) {}
function audit_log($message, $status, $event) {
    global $events, $eventFile;
    $events[] = array('status' => $status) + $event;
    if ($eventFile) file_put_contents($eventFile, json_encode(end($events)) . "\n", FILE_APPEND);
    return true;
}
class Halt extends Exception {}
function has_permission($permission) { global $CI; return !$CI->denied; }
function &get_instance() { global $CI; return $CI; }

#[\AllowDynamicProperties]
class Admin_Controller {}
class FakeDb { public $broken = false; function __call($n, $a) { if ($this->broken) throw new RuntimeException('db'); return $this; } function result() { return array(); } }
class FakeModel {
    public $broken = false;
    function __call($name, $args) {
        if ($this->broken) throw new RuntimeException('model');
        if (strpos($name, 'get_data_jurnal') === 0) { echo '{"data":[]}'; return null; }
        return array();
    }
}
class FakeInput { public $values = array(); function get($k = null) { return $k === null ? $this->values : ($this->values[$k] ?? null); } function post($k = null) { return $this->get($k); } }
class FakeSession { function userdata($k) { return array('id_user' => 1, 'username' => 'tester'); } }
class FakeAuth { function restrict($p) { if (!has_permission($p)) throw new Halt('denied'); } }
class FakeTemplate { function __call($n, $a) { if ($n === 'render') echo 'HALAMAN'; } }
class FakeLoad {
    function __construct(private $owner) {}
    function library($name) { if ($name === 'Module_audit_recorder' && !isset($this->owner->module_audit_recorder)) $this->owner->module_audit_recorder = new Module_audit_recorder(); }
    function view($name) { echo 'VIEW:' . $name; }
}
class CI { public $session, $denied = false; }
$CI = new CI();
$CI->session = new FakeSession();
require APPPATH . 'libraries/Module_audit_recorder.php';

$endpoints = array(
    'report_jurnal_invoicing' => array('index', 'view_jurnal', 'export_excel', 'get_data_jurnal_invoicing'),
    'report_jurnal_payment' => array('index', 'get_data_jurnal', 'view_jurnal', 'export_excel', 'export_jurnal'),
    'report_jurnal_penerimaan' => array('index', 'view_jurnal', 'export_excel', 'get_data_jurnal_penerimaan'),
);
foreach ($endpoints as $module => $methods) require APPPATH . "modules/$module/controllers/" . ucfirst($module) . '.php';

function make($module, $input = array(), $broken = false) {
    $class = ucfirst($module);
    $c = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $c->load = new FakeLoad($c);
    foreach (array('db', 'consultant', 'hris') as $name) {
        $db = new FakeDb();
        $db->broken = $broken;
        if (property_exists($c, $name)) (new ReflectionProperty($c, $name))->setValue($c, $db);
        else $c->$name = $db;
    }
    $model = $class . '_model';
    $c->$model = new FakeModel();
    $c->$model->broken = $broken;
    $c->auth = new FakeAuth();
    $c->template = new FakeTemplate();
    $c->input = new FakeInput();
    $c->input->values = $input + array('no_transaksi' => 'JV/1', 'jenis_transaksi' => 'Invoicing');
    return $c;
}

// Export payment tanpa data diakhiri exit: proses anak.
if (($argv[1] ?? '') === 'kosong') {
    make('report_jurnal_payment')->export_excel();
    exit(0);
}

$n = 0;
function check($value, $message) { global $n; $n++; if (!$value) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function run($c, $method) {
    global $events;
    $events = array();
    ob_start();
    $level = ob_get_level();
    $halt = null;
    try { @$c->$method(); } catch (Throwable $e) { $halt = $e->getMessage(); }
    while (ob_get_level() > $level) ob_end_clean();
    return array((string) ob_get_clean(), $events, $halt);
}

class ListModel extends FakeModel { function get_list_jurnal($f) { return array(1); } }
$total = 0;
foreach ($endpoints as $module => $methods) {
    foreach ($methods as $method) {
        $c = make($module, array('tgl_from' => '2026-10-01', 'company' => '7', 'search' => 'rahasia'));
        if ($module === 'report_jurnal_payment') $c->Report_jurnal_payment_model = new ListModel();
        list($out, $events, $halt) = run($c, $method);
        check($halt === null && count($events) === 1, "$module/$method tepat satu event (" . count($events) . " $halt)");
        $e = $events[0];
        check($e['module'] === $module && $e['methode'] === $method && $e['status'] === 1 && strpos(json_encode($e), 'rahasia') === false, "$module/$method sukses: " . json_encode($e));
        $expected = $method === 'index' ? 'HALAMAN' : (strpos($method, 'get_data') === 0 ? '{"data":[]}' : 'VIEW:');
        check(strncmp($out, $expected, strlen($expected)) === 0, "$module/$method output tidak berubah: $out");
        $total++;

        list(, $events, $halt) = run(make($module, array('tgl_jurnal' => ''), true), $method);
        check($halt !== null && count($events) === 1 && $events[0]['status'] === 0 && $events[0]['data']['reason'] === 'exception', "$module/$method kegagalan tercatat");
    }
}
check($total === 13, '13 endpoint');

$CI->denied = true;
list(, $events, $halt) = run(make('report_jurnal_payment'), 'index');
check($halt === 'denied' && count($events) === 1 && $events[0]['data']['reason'] === 'permission_denied', 'payment index ditolak');
// Izin tidak ditambah: endpoint lain tetap berjalan tanpa izin, hanya tercatat.
list($out, $events) = run(make('report_jurnal_payment'), 'get_data_jurnal');
check($out === '{"data":[]}' && $events[0]['status'] === 1, 'perilaku tanpa izin tidak berubah');

$file = tempnam(sys_get_temp_dir(), 'p19');
$outFile = tempnam(sys_get_temp_dir(), 'out');
proc_close(proc_open(array(PHP_BINARY, __FILE__, 'kosong', $file), array(1 => array('file', $outFile, 'w')), $pipes));
$out = file_get_contents($outFile);
$lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
unlink($file); unlink($outFile);
check(strpos($out, 'Data tidak ditemukan') !== false && count($lines) === 1 && json_decode($lines[0], true)['data']['reason'] === 'no_data', 'export kosong tercatat no_data');

echo "PASS: $n assertions\n";
