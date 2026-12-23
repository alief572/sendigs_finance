<?php
// Jalankan: php application/modules/audit_trail/tests/Phase18_audit_test.php (tanpa database).
// Recorder dan PHPExcel asli; database, auth, dan view tiruan. Export diakhiri exit, jadi dijalankan di proses anak.
// AUDIT_SRC=<folder application lain> dipakai untuk membuktikan tes gagal di kode lama.
define('BASEPATH', __DIR__);
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBCNL', 'db_consultant_new');
$src = getenv('AUDIT_SRC') ?: APPPATH;
$eventFile = $argv[2] ?? null;
$events = array();

function log_message($level, $message) {}
function audit_log($message, $status, $event) {
    global $events, $eventFile;
    $events[] = array('message' => $message, 'status' => $status) + $event;
    if ($eventFile) file_put_contents($eventFile, json_encode(end($events)) . "\n", FILE_APPEND);
    return true;
}
class Halt extends Exception {}
function show_404() { throw new Halt('404'); }
function show_error($message) { throw new Halt($message); }
function has_permission($permission) { global $CI; return !in_array($permission, $CI->denied, true); }
function &get_instance() { global $CI; return $CI; }

#[\AllowDynamicProperties]
class Admin_Controller {}
class FakeResult { function result() { return array(); } function result_array() { return array(); } function row() { return null; } function num_rows() { return 0; } }
class FakeDb {
    public $database = 'db_test', $fail = false;
    function __call($name, $args) {
        if ($this->fail) throw new RuntimeException('db');
        if (in_array($name, array('get', 'query', 'get_where'), true)) return new FakeResult();
        if ($name === 'escape') return "'" . addslashes((string) $args[0]) . "'";
        if ($name === 'get_compiled_select') return 'SELECT 1';
        return $this;
    }
}
class FakeModel {
    public $fail = false;
    function __call($name, $args) { if ($this->fail) throw new RuntimeException('model'); return $name === 'get_saldo_awal' ? 0 : array(); }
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
class CI { public $session, $denied = array(); }
$CI = new CI();
$CI->session = new FakeSession();

require APPPATH . 'libraries/Module_audit_recorder.php';
require APPPATH . 'libraries/PHPExcel.php';
require $src . 'modules/report_actual_plan_tagih/controllers/Report_actual_plan_tagih.php';
require $src . 'modules/report_piutang_per_invoice/controllers/Report_piutang_per_invoice.php';
require $src . 'modules/report_petty_cash/controllers/Report_petty_cash.php';

function make($class, $input = array(), $denied = array()) {
    global $CI;
    $CI->denied = $denied;
    $c = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $c->load = new FakeLoad($c);
    $c->db = new FakeDb();
    $c->auth = new FakeAuth();
    $c->template = new FakeTemplate();
    $c->input = new FakeInput();
    $c->input->values = $input;
    $model = $class . '_model';
    $c->$model = new FakeModel();
    return $c;
}

const APT = 'Report_actual_plan_tagih';
const PIUTANG = 'Report_piutang_per_invoice';
const PETTY = 'Report_petty_cash';
$exports = array(
    'apt' => array(APT, 'download_excel', array(), array('client' => 'C-1', 'company' => 'STM', 'tahun' => '2026')),
    'macet' => array(APT, 'download_excel_macet', array(), array('client' => '', 'company' => '7')),
    'piutang' => array(PIUTANG, 'download_excel', array('2026-10-01', 'stm'), array()),
);

if (($argv[1] ?? '') !== '') {
    list($class, $method, $args, $input) = $exports[$argv[1]];
    $c = make($class, $input);
    $c->$method(...$args);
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

/** Jalankan satu endpoint, kembalikan array(output, event tunggal, pesan Halt/exception). */
function run($c, $method, $args = array()) {
    global $events;
    $events = array();
    $halt = null;
    ob_start();
    $level = ob_get_level();
    try { $c->$method(...$args); } catch (Exception $e) { $halt = $e->getMessage(); }
    while (ob_get_level() > $level) ob_end_clean();
    $out = ob_get_clean();
    check(count($events) === 1, get_class($c) . "::$method mencatat tepat satu event (" . count($events) . ')');
    return array($out, $events[0], $halt);
}
function expect($e, $module, $method, $status, $reason = null) {
    check($e['module'] === strtolower($module) && $e['methode'] === $method && $e['status'] === $status
        && ($e['data']['reason'] ?? null) === $reason, "$module/$method status $status " . ($reason ?? '') . ': ' . json_encode($e));
}

// ---- Halaman ----
foreach (array(APT, PIUTANG, PETTY) as $class) {
    list($out, $e) = run(make($class), 'index');
    check($out === 'HALAMAN', "$class halaman tetap dirender");
    expect($e, $class, 'index', 1);
}
foreach (array(PIUTANG => 'Report_Piutang_Per_Invoice.View', PETTY => 'Report_Petty_Cash.View') as $class => $permission) {
    list($out, $e, $halt) = run(make($class, array(), array($permission)), 'index');
    check($halt === 'denied' && $out === '', "$class tanpa izin ditolak");
    expect($e, $class, 'index', 0, 'permission_denied');
}

// ---- Actual Plan Tagih ----
$input = array('draw' => 1, 'length' => 10, 'start' => 0, 'tahun' => '2026', 'client' => 'C-1', 'company' => 'STM', 'search' => array('value' => 'rahasia'));
foreach (array('get_data_report_apt', 'get_data_report_macet') as $method) {
    list($out, $e) = run(make(APT, $input), $method);
    check(is_array(json_decode($out, true)) && isset(json_decode($out, true)['recordsTotal']), "$method JSON utuh");
    expect($e, APT, $method, 1);
    check($e['data']['client'] === 'C-1' && $e['data']['company'] === 'STM' && strpos(json_encode($e), 'rahasia') === false, "$method metadata filter saja");
}
list(, $e) = run(make(APT, array('client' => "x' OR 1=1", 'company' => array(array('a')), 'draw' => 1)), 'get_data_report_macet');
check(!isset($e['data']['client']) && !isset($e['data']['company']), 'nilai filter yang bukan kode tidak dicatat');
list($out, $e) = run(make(APT), 'get_detail_termin_macet');
check(strpos($out, 'No. SPK tidak boleh kosong') !== false, 'pesan lama tetap');
expect($e, APT, 'get_detail_termin_macet', 0, 'missing_id');
list($out, $e) = run(make(APT, array('id_spk_penawaran' => 'SPK/1')), 'get_detail_termin_macet');
expect($e, APT, 'get_detail_termin_macet', 1);
check($e['data']['id'] === 'SPK/1' && json_decode($out, true)['status'] === 1, 'detail termin');
list($out, $e, $halt) = run(make(APT), 'get_data_report_apt_backup');
check($halt === '404' && $out === '', 'endpoint lama 404 tanpa data');
expect($e, APT, 'get_data_report_apt_backup', 0, 'retired');
$c = make(APT, $input);
$c->db->fail = true;
list($out, $e, $halt) = run($c, 'get_data_report_apt');
check($halt === 'db' && $out === '', 'exception diteruskan');
expect($e, APT, 'get_data_report_apt', 0, 'exception');

// ---- Piutang per invoice ----
foreach (array(array(array(), 'missing_date'), array(array('filter_date' => '01-10-2026'), 'invalid_date'),
    array(array('filter_date' => '2026-02-30'), 'invalid_date'), array(array('filter_date' => '2999-01-01'), 'future_date'),
    array(array('filter_date' => '2026-10-01'), 'invalid_company'), array(array('filter_date' => '2026-10-01', 'company_codes' => array('9')), 'invalid_company')) as $case) {
    list($out, $e) = run(make(PIUTANG, $case[0]), 'get_report_data');
    check(json_decode($out, true)['status'] === 'error', "pesan error {$case[1]}");
    expect($e, PIUTANG, 'get_report_data', 0, $case[1]);
}
list($out, $e) = run(make(PIUTANG, array('filter_date' => '2026-10-01', 'company_codes' => array('1', '6'))), 'get_report_data');
check(json_decode($out, true)['status'] === 'success', 'data piutang');
expect($e, PIUTANG, 'get_report_data', 1);
check($e['data']['company'] === array('1', '6') && $e['data']['filter_date'] === '2026-10-01', 'metadata filter piutang');
$c = make(PIUTANG, array('filter_date' => '2026-10-01', 'company_codes' => array('1')));
$c->Report_piutang_per_invoice_model->fail = true;
list(, $e) = run($c, 'get_report_data');
expect($e, PIUTANG, 'get_report_data', 0, 'exception');
foreach (array(array(array('salah'), 'invalid_date'), array(array('2026-10-01', 'xx'), 'invalid_tab')) as $case) {
    list(, $e, $halt) = run(make(PIUTANG), 'download_excel', $case[0]);
    check($halt !== null, 'export tidak valid dihentikan');
    expect($e, PIUTANG, 'download_excel', 0, $case[1]);
}
list(, $e, $halt) = run(make(PIUTANG, array(), array('Report_Piutang_Per_Invoice.View')), 'download_excel', array('2026-10-01', 'stm'));
check($halt === 'denied', 'export tanpa izin ditolak');
expect($e, PIUTANG, 'download_excel', 0, 'permission_denied');

// ---- Petty cash ----
list($out, $e) = run(make(PETTY, array('draw' => 2, 'start_date' => '2026-10-01', 'end_date' => '2026-10-31')), 'get_data');
check(json_decode($out, true)['draw'] === 2, 'data petty cash');
expect($e, PETTY, 'get_data', 1);
check($e['data']['start_date'] === '2026-10-01', 'metadata periode');
list($out, $e) = run(make(PETTY), 'export_excel');
check(strpos($out, 'Silakan pilih filter') !== false, 'alert lama tetap');
expect($e, PETTY, 'export_excel', 0, 'missing_period');
list($out, $e) = run(make(PETTY, array('start_date' => '2026-10-01', 'end_date' => '2026-10-31')), 'export_excel');
check($out === 'VIEW:export_excel', 'export petty cash utuh');
expect($e, PETTY, 'export_excel', 1);
list(, $e, $halt) = run(make(PETTY, array(), array('Report_Petty_Cash.Download')), 'export_excel');
check($halt === 'denied', 'download tanpa izin ditolak');
expect($e, PETTY, 'export_excel', 0, 'permission_denied');

// ---- Export Excel (proses anak) ----
foreach (array('apt' => "\xD0\xCF\x11\xE0", 'macet' => "\xD0\xCF\x11\xE0", 'piutang' => 'PK') as $case => $magic) {
    $file = tempnam(sys_get_temp_dir(), 'p18');
    $out = child($case, $file);
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    unlink($file);
    check(strncmp($out, $magic, strlen($magic)) === 0, "export $case menghasilkan file Excel");
    check(count($lines) === 1, "export $case mencatat tepat satu event (" . count($lines) . ')');
    $e = json_decode($lines[0], true);
    check($e['status'] === 1 && $e['methode'] === $exports[$case][1] && $e['data']['outcome'] === 'success', "export $case sukses, bukan interrupted");
}

echo "PASS: $n assertions\n";
