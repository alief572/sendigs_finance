<?php
// Jalankan: php application/modules/jurnal_all/tests/Phase17_audit_test.php (tanpa database).
// Versi upgrade/php-8.5: halaman jurnal lama masih aktif, jadi audit hanya mencatat; izin dan perilaku tidak diubah.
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
function show_404() { throw new Halt('404'); }
function show_error($message) { throw new Halt($message); }
function has_permission($permission) { global $CI; return !in_array($permission, $CI->denied, true) && !in_array('*', $CI->denied, true); }
function &get_instance() { global $CI; return $CI; }

#[\AllowDynamicProperties]
class Admin_Controller {}
class BrokenDb { function __call($n, $a) { throw new RuntimeException('db'); } }
class NoRowDb { function __call($n, $a) { return $this; } function row() { return null; } function result() { return array(); } }
class FakeModel {
    public $broken = true, $reply = null;
    function __call($name, $args) {
        if ($this->broken) throw new RuntimeException('model');
        if (preg_match('/^(save_posting|update_sts|get_data_jurnal)/', $name)) { echo $this->reply; return null; }
        return strpos($name, 'saldo') !== false ? 0 : array();
    }
}
class FakeInput {
    public $values = array(), $verb = 'POST';
    function get($k = null) { return $k === null ? $this->values : ($this->values[$k] ?? null); }
    function post($k = null) { return $this->get($k); }
    function method($upper = false) { return $this->verb; }
}
class FakeOutput { function set_status_header($c) { return $this; } }
class FakeSession { function userdata($k) { return array('id_user' => 1, 'username' => 'tester'); } }
class FakeAuth { function restrict($p) { if (!has_permission($p)) throw new Halt('denied'); } }
class FakeTemplate { function __call($n, $a) { if ($n === 'render') echo 'HALAMAN'; } }
class FakeLoad {
    function __construct(private $owner) {}
    function library($name) { if ($name === 'Module_audit_recorder' && !isset($this->owner->module_audit_recorder)) $this->owner->module_audit_recorder = new Module_audit_recorder(); }
    function model($name) {}
    function view($name) { echo 'VIEW'; return 'VIEW'; }
    function database() { return new BrokenDb(); }
}
class CI { public $session, $denied = array(); }
$CI = new CI();
$CI->session = new FakeSession();
require APPPATH . 'libraries/Module_audit_recorder.php';

$endpoints = array(
    'jurnal' => array('Jurnal', array('index', 'add_jurnal', 'save_posting_jurnal', 'get_data_jurnal')),
    'jurnal_invoicing' => array('Jurnal_invoicing', array('index', 'add_jurnal', 'modal_posting_jurnal', 'download_excel', 'save_posting_jurnal', 'update_sts_revisi_jurnal', 'get_data_jurnal_invoicing')),
    'jurnal_payment' => array('Jurnal_payment', array('index', 'add_jurnal', 'save_posting_jurnal', 'get_data_jurnal', 'export_jurnal')),
    'jurnal_penerimaan' => array('Jurnal_penerimaan', array('index', 'add_jurnal', 'modal_posting_jurnal', 'save_posting_jurnal', 'download_excel', 'update_sts_revisi_jurnal', 'get_data_jurnal_invoicing')),
    'jurnal_payment_petty_cash' => array('Jurnal_payment_petty_cash', array('index', 'get_data_jurnal', 'get_detail_jurnal', 'save_posting_jurnal', 'buku_besar', 'get_data_buku_besar', 'export_buku_besar', 'revisi_jurnal')),
);
foreach ($endpoints as $module => $e) require APPPATH . "modules/$module/controllers/{$e[0]}.php";

function make($module, $input = array(), $denied = array(), $broken = true) {
    global $CI, $endpoints;
    $CI->denied = $denied;
    $_POST = $input;
    $class = $endpoints[$module][0];
    $c = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $c->load = new FakeLoad($c);
    $c->db = new BrokenDb();
    $c->auth = new FakeAuth();
    $c->template = new FakeTemplate();
    $c->output = new FakeOutput();
    $c->input = new FakeInput();
    $c->input->values = $input;
    $model = $class . '_model';
    $c->$model = new FakeModel();
    $c->$model->broken = $broken;
    $nomor = $class . '_nomor_model';
    $c->$nomor = new FakeModel();
    return $c;
}

if (($argv[1] ?? '') === 'export') {
    require APPPATH . 'libraries/PHPExcel.php';
    make('jurnal_payment_petty_cash', array('tgl_from' => '2026-10-01', 'tgl_to' => '2026-10-31'), array(), false)->export_buku_besar();
    exit(0);
}

/** Output biner ditulis langsung ke file: pipe shell_exec di Windows bermode teks dan memotong di byte 0x1A. */
function child($case, $eventFile) {
    $outFile = tempnam(sys_get_temp_dir(), 'out');
    $process = proc_open(array(PHP_BINARY, __FILE__, $case, $eventFile), array(1 => array('file', $outFile, 'w')), $pipes);
    proc_close($process);
    $out = file_get_contents($outFile);
    unlink($outFile);
    return $out;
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
function one($c, $method, $module, $status, $reason = null) {
    list($out, $events) = run($c, $method);
    check(count($events) === 1, "$module/$method tepat satu event (" . count($events) . ')');
    $e = $events[0];
    check($e['module'] === $module && $e['methode'] === $method && $e['status'] === $status && ($e['data']['reason'] ?? null) === $reason,
        "$module/$method status $status " . ($reason ?? '') . ': ' . json_encode($e));
    return array($out, $e);
}

// Semua 31 endpoint mencatat tepat satu event, juga saat database/model gagal (atau kena validasi input).
$total = 0;
foreach ($endpoints as $module => $e) {
    foreach ($e[1] as $method) {
        list(, $events) = run(make($module, array('id' => '5')), $method);
        check(count($events) === 1 && $events[0]['module'] === $module && $events[0]['methode'] === $method,
            "$module/$method tercatat sekali: " . json_encode($events));
        $total++;
    }
}
check($total === 31, '31 endpoint');

// Halaman dan data: output tidak berubah, sukses.
foreach (array('jurnal', 'jurnal_invoicing', 'jurnal_payment', 'jurnal_penerimaan', 'jurnal_payment_petty_cash') as $module) {
    list($out) = one(make($module, array(), array(), false), 'index', $module, 1);
    check($out === 'HALAMAN', "$module halaman tetap dirender");
}
$c = make('jurnal_invoicing', array(), array(), false);
$c->Jurnal_invoicing_model->reply = '{"data":[]}';
list($out) = one($c, 'get_data_jurnal_invoicing', 'jurnal_invoicing', 1);
check($out === '{"data":[]}', 'data tidak diubah');

// Posting: hasil dibaca dari balasan handler.
foreach (array('save_posting_jurnal', 'update_sts_revisi_jurnal') as $method) {
    foreach (array(array('{"save":1,"msg":"ok"}', 1, null), array('{"save":0,"msg":"x"}', 0, 'posting_failed'), array('bukan json', 0, 'unknown_result')) as $case) {
        $c = make('jurnal_invoicing', array('id' => '7'), array(), false);
        $c->Jurnal_invoicing_model->reply = $case[0];
        list($out, $e) = one($c, $method, 'jurnal_invoicing', $case[1], $case[2]);
        check($out === $case[0] && $e['data']['id'] === '7', 'balasan utuh dan id tercatat');
    }
}
foreach (array(array('jurnal_invoicing', 'save_posting_jurnal'), array('jurnal_payment', 'save_posting_jurnal'),
    array('jurnal_penerimaan', 'save_posting_jurnal'), array('jurnal_penerimaan', 'update_sts_revisi_jurnal'),
    array('jurnal_payment_petty_cash', 'save_posting_jurnal'), array('jurnal_payment_petty_cash', 'revisi_jurnal')) as $case) {
    list($out, $e) = one(make($case[0], array(), array('*')), $case[1], $case[0], 0, 'permission_denied');
    check($e['data']['outcome'] === 'denied' && strpos($out, 'akses') !== false, "{$case[0]}/{$case[1]} ditolak");
}
list(, $e) = one(make('jurnal_payment_petty_cash', array(), array('*')), 'index', 'jurnal_payment_petty_cash', 0, 'permission_denied');

// Keputusan user: izin modul jurnal tidak ditambah; posting tetap berjalan tanpa izin, hanya tercatat.
$c = make('jurnal', array('id' => '1'), array('*'));
$c->db = new NoRowDb();
list($out) = one($c, 'save_posting_jurnal', 'jurnal', 0, 'posting_failed');
check(strpos($out, 'Data Jurnal tidak ditemukan') !== false, 'perilaku posting jurnal tidak berubah');

// Dipanggil dari Jurnal All (event sudah dibuka): tidak membuat atau menutup event.
$c = make('jurnal_invoicing', array('id' => '7'), array(), false);
$c->Jurnal_invoicing_model->reply = '{"save":1}';
$c->load->library('Module_audit_recorder');
$c->module_audit_recorder->begin('jurnal_all', 'save_posting_jurnal', array(), array('outcome'));
list($out, $events) = run($c, 'save_posting_jurnal');
check($out === '{"save":1}' && !$events && $c->module_audit_recorder->is_active(), 'event pemanggil tidak disentuh');

// Export Excel diakhiri exit: dijalankan di proses anak.
$file = tempnam(sys_get_temp_dir(), 'p17');
$out = child('export', $file);
$lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
unlink($file);
check(strncmp($out, 'PK', 2) === 0 && count($lines) === 1 && json_decode($lines[0], true)['status'] === 1, 'export buku besar sukses, bukan terhenti');

echo "PASS: $n assertions\n";
