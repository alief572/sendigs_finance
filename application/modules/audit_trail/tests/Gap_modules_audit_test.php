<?php
// Jalankan: php application/modules/audit_trail/tests/Gap_modules_audit_test.php (tanpa database).
// Modul di luar rencana fase: kwitansi_deposit, penghapusan_piutang, monitoring_piutang, follow_up_piutang, unlocated_penerimaan, deposit_customer.
// AUDIT_SRC=<folder application lain> dipakai untuk membuktikan tes gagal di kode lama.
define('BASEPATH', __DIR__);
define('APPPATH', dirname(__DIR__, 3) . '/');
define('FCPATH', sys_get_temp_dir() . '/gap_audit_tidak_dipakai/');
define('DBCNL', 'db_consultant_new');
$src = getenv('AUDIT_SRC') ?: APPPATH;
$events = array();
$eventFile = $argv[2] ?? null;

function log_message($level, $message) {}
function audit_log($message, $status, $event) {
    global $events, $eventFile;
    $events[] = array('message' => $message, 'status' => $status) + $event;
    if ($eventFile) file_put_contents($eventFile, json_encode(end($events)) . "\n", FILE_APPEND);
    return true;
}
class Halt extends Exception {}
function show_404() { throw new Halt('404'); }
function show_error($message) { throw new Halt((string) $message); }
function redirect($to) { throw new Halt('redirect ' . $to); }
function force_download($name, $data) { throw new Halt('download'); }
function html_escape($v) { return htmlspecialchars((string) $v); }
function base_url($v = '') { return '/' . $v; }
function has_permission($permission) { global $CI; return !$CI->denied; }
function &get_instance() { global $CI; return $CI; }

/** Meniru HMVC: auth, output, input, dst. hanya terbaca lewat __get, jadi isset() bernilai false (kecuali recorder). */
class Admin_Controller {
    public $load;
    private $magic = array();
    function __get($name) { return $this->magic[$name] ?? null; }
    function __set($name, $value) { $this->magic[$name] = $value; }
    function __isset($name) { return $name === 'module_audit_recorder' && isset($this->magic[$name]); }
}
#[\AllowDynamicProperties]
class BF_Model {}
class Broken { function __call($n, $a) { throw new RuntimeException('rusak'); } }
class Rows { function __call($n, $a) { return $n === 'result_array' || $n === 'result' ? array() : ($n === 'row_array' || $n === 'row' ? null : $this); } }
class Model {
    public $broken = false, $returns = array();
    function __call($name, $args) {
        if ($this->broken) throw new RuntimeException('rusak');
        if (array_key_exists($name, $this->returns)) return $this->returns[$name];
        if ($name === 'get_dashboard_start_year') return 2026;
        return array();
    }
}
class Input {
    public $values = array();
    function get($k = null, $x = false) { return $k === null ? $this->values : ($this->values[$k] ?? null); }
    function post($k = null, $x = false) { return $this->get($k); }
    function is_ajax_request() { return true; }
    function method() { return 'post'; }
}
class Output {
    public $body = '';
    function set_content_type(...$a) { return $this; }
    function set_status_header(...$a) { return $this; }
    function set_header(...$a) { return $this; }
    function set_output($v) { $this->body = $v; return $this; }
    function get_output() { return $this->body; }
}
class Config { function load(...$a) {} function item(...$a) { return '2026-11-01'; } }
class Anything { function __call($n, $a) { if ($n === 'render') echo 'HALAMAN'; return $this; } }
class Auth { function restrict($p) { if (!has_permission($p)) throw new Halt('denied'); } function user_id() { return 1; } function user_name() { return 'tester'; } }
class Session { function userdata($k) { return array('id_user' => 1, 'username' => 'tester'); } function set_flashdata(...$a) {} }
class Load {
    function __construct(private $owner) {}
    function library($name) { if ($name === 'Module_audit_recorder' && !isset($this->owner->module_audit_recorder)) { global $CI; $this->owner->module_audit_recorder = $CI->module_audit_recorder = new Module_audit_recorder(); } }
    function __call($n, $a) { return null; }
}
class CI { public $session, $denied = false, $load, $db; }
$CI = new CI();
$CI->session = new Session();
require APPPATH . 'libraries/Module_audit_recorder.php';
require APPPATH . 'libraries/PHPExcel.php';
require APPPATH . 'modules/invoicing/libraries/Invoice_calculation.php';
require APPPATH . 'modules/penerimaan_uang/libraries/Penerimaan_calculation.php';
require APPPATH . 'modules/deposit_customer/models/Deposit_customer_model.php';

$modules = array(
    'kwitansi_deposit' => array('kwitansi_deposit/controllers/Kwitansi_deposit.php', 'Kwitansi_deposit', 'Kwitansi_deposit_model',
        array('index', 'add', 'preview_no_kwitansi', 'get_spk_by_customer', 'save', 'detail', 'print_kwitansi', 'journal', 'export_excel', 'post_journal')),
    'penghapusan_piutang' => array('penghapusan_piutang/controllers/Penghapusan_piutang.php', 'Penghapusan_piutang', 'pp',
        array('index', 'add', 'edit', 'customers', 'invoices', 'file', 'view', 'approval', 'export')),
    'monitoring_piutang' => array('monitoring_piutang/controllers/Monitoring_piutang.php', 'Monitoring_piutang', 'Monitoring_piutang_model',
        array('index', 'data', 'list_data', 'rekap_data', 'detail', 'surat', 'bukti', 'export')),
    'follow_up_piutang' => array('follow_up_piutang/controllers/Follow_up_piutang.php', 'Follow_up_piutang', 'Monitoring_piutang_model',
        array('index', 'data', 'form', 'save', 'close', 'history', 'export')),
    'plan_bayar' => array('follow_up_piutang/controllers/Plan_bayar.php', 'Plan_bayar', 'Monitoring_piutang_model',
        array('index', 'data', 'plan_data', 'real_data', 'export')),
    'unlocated_penerimaan' => array('unlocated_penerimaan/controllers/Unlocated_penerimaan.php', 'Unlocated_penerimaan', 'Unlocated_penerimaan_model',
        array('proses_get', 'proses_save', 'pindahkan', 'get_open_kwitansi_deposit', 'lihat_jurnal')),
    'deposit_customer' => array('deposit_customer/controllers/Deposit_customer.php', 'Deposit_customer', 'Deposit_customer_model',
        array('index', 'detail', 'export_excel')),
);
foreach ($modules as $m) require $src . 'modules/' . $m[0];

function make($module, $input = array(), $broken = false) {
    global $modules, $CI;
    list(, $class, $model) = $modules[$module];
    $c = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $c->load = $CI->load = new Load($c);
    unset($CI->module_audit_recorder);
    $c->db = $CI->db = $broken ? new Broken() : new Rows();
    $c->$model = new Model();
    $c->$model->broken = $broken;
    $c->auth = $CI->auth = new Auth();
    $c->config = new Config();
    $c->template = new Anything();
    $c->session = new Session();
    $c->upload = new Anything();
    $c->input = new Input();
    $c->input->values = $input;
    $c->output = new Output();
    $_GET = $input;
    $_POST = array();
    return $c;
}

// Export diakhiri exit di dalam library: dijalankan di proses anak.
if (($argv[1] ?? '') !== '') {
    make($argv[1])->{$argv[1] === 'deposit_customer' ? 'export_excel' : ($argv[1] === 'kwitansi_deposit' ? 'export_excel' : 'export')}();
    exit(0);
}

$n = 0;
$selesai = false;
register_shutdown_function(function () use (&$selesai) { if (!$selesai) { fwrite(STDERR, "FAIL: tes berhenti sebelum selesai\n"); exit(1); } });
function check($value, $message) { global $n; $n++; if (!$value) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
/** Kembalikan array(output, event tunggal, pesan penghentian). */
function run($c, $method, $args = array()) {
    global $events;
    $events = array();
    ob_start();
    $level = ob_get_level();
    $halt = null;
    try { @$c->$method(...$args); } catch (Throwable $e) { $halt = $e->getMessage(); }
    while (ob_get_level() > $level) ob_end_clean();
    $out = (string) ob_get_clean() . $c->output->body;
    check(count($events) === 1, get_class($c) . "::$method mencatat tepat satu event (" . count($events) . " $halt)");
    return array($out, $events[0], $halt);
}
function expect($e, $module, $method, $status, $reason = null) {
    check($e['module'] === $module && $e['methode'] === $method && (string) $e['status'] === (string) $status && ($e['data']['reason'] ?? null) === $reason,
        "$module/$method status $status " . ($reason ?? '') . ': ' . json_encode($e));
}

// Semua 47 endpoint: tepat satu event, saat ditolak maupun saat database/model rusak.
// Celah LAMA yang sengaja tidak diubah: izin dijaga isset($this->auth), yang di HMVC selalu false,
// jadi halaman ini tetap terbuka tanpa izin dan jujur tercatat sukses.
$terbuka = array('kwitansi_deposit/index', 'kwitansi_deposit/add', 'kwitansi_deposit/export_excel',
    'deposit_customer/index', 'deposit_customer/detail', 'deposit_customer/export_excel');
$total = 0;
foreach ($modules as $module => $m) {
    foreach ($m[3] as $method) {
        foreach (array(array(true, false), array(false, true)) as $case) {
            list($denied, $broken) = $case;
            // export yang terbuka akan selesai lalu exit: jangan biarkan berjalan di proses induk
            if ($method === 'export_excel' && in_array($module . '/' . $method, $terbuka, true)) $broken = true;
            $CI->denied = $denied;
            list(, $e) = run(make($module, array('id' => '5', 'company' => '7', 'cari' => 'rahasia'), $broken), $method);
            check($e['module'] === $module && $e['methode'] === $method && strpos(json_encode($e), 'rahasia') === false, "$module/$method nama event dan tanpa teks cari");
            if ($denied && !in_array($module . '/' . $method, array('kwitansi_deposit/preview_no_kwitansi', 'kwitansi_deposit/post_journal', 'unlocated_penerimaan/proses_save', 'unlocated_penerimaan/pindahkan'), true) && !in_array($module . '/' . $method, $terbuka, true)) {
                check((string) $e['status'] === '0', "$module/$method ditolak tidak boleh tercatat sukses: " . json_encode($e));
            }
        }
        $total++;
    }
}
check($total === 47, "47 endpoint ($total)");
$CI->denied = true;
list($out, $e, $halt) = run(make('deposit_customer'), 'index');
check($halt === null && $out === 'HALAMAN', 'perilaku lama: monitoring deposit tidak menegakkan izin');
list(, $e, $halt) = run(make('penghapusan_piutang'), 'index');
check($halt === 'denied', 'izin yang memang ditegakkan tetap menolak');
expect($e, 'penghapusan_piutang', 'index', 0, 'permission_denied');
$CI->denied = false;

// Halaman dan data.
foreach (array('penghapusan_piutang' => null, 'monitoring_piutang' => null, 'plan_bayar' => null, 'deposit_customer' => null) as $module => $x) {
    list($out, $e) = run(make($module), 'index');
    check($out === 'HALAMAN', "$module halaman tetap dirender: $out");
    expect($e, $module, 'index', 1);
}
list($out, $e) = run(make('monitoring_piutang', array('company' => '7', 'bulan' => '10')), 'data');
check(json_decode($out, true)['status'] === 'success' && $e['data']['company'] === '7' && $e['data']['bulan'] === '10', 'data monitoring dan filter');
expect($e, 'monitoring_piutang', 'data', 1);

// Tulis: sukses hanya bila hasilnya berhasil.
foreach (array(array(array('ok' => true), 1, null), array(array('ok' => false, 'errors' => array('x')), 0, 'request_failed')) as $case) {
    $c = make('follow_up_piutang', array('id' => 'INV-1'));
    $c->Monitoring_piutang_model->returns = array('get_row' => array('id' => 'INV-1', 'tgl_invoice' => '2026-11-01', 'saldo' => 1), 'close_invoice' => $case[0]);
    list($out, $e) = run($c, 'close');
    expect($e, 'follow_up_piutang', 'close', $case[1], $case[2]);
    check($e['data']['id'] === 'INV-1' && json_decode($out, true)['status'] === ($case[1] ? 'success' : 'error'), 'balasan close tidak diubah');
}
list(, $e) = run(make('follow_up_piutang', array('id' => 'TIDAK-ADA')), 'save');
expect($e, 'follow_up_piutang', 'save', 0, 'request_failed');
list(, $e) = run(make('kwitansi_deposit'), 'save');
expect($e, 'kwitansi_deposit', 'save', 0, 'request_failed');

// Lewat Invoice_consulting_service::mutate: pencatat di bawahnya mengalah, tetap satu event milik endpoint.
foreach (array('proses_save', 'pindahkan') as $method) {
    list($out, $e) = run(make('unlocated_penerimaan', array('id' => '3'), true), $method);
    expect($e, 'unlocated_penerimaan', $method, 0, 'request_failed');
}

// Berakhir dengan redirect / 404: dicatat sebelum berhenti.
list(, $e, $halt) = run(make('kwitansi_deposit'), 'detail', array('99'));
check(strpos($halt, 'redirect') === 0, 'detail tidak ada dialihkan');
expect($e, 'kwitansi_deposit', 'detail', 0, 'not_found');
list(, $e, $halt) = run(make('monitoring_piutang'), 'bukti', array('99', '0'));
check($halt === '404', 'bukti tidak ada 404');
expect($e, 'monitoring_piutang', 'bukti', 0, 'not_found');

// Export asli (proses anak).
foreach (array('kwitansi_deposit', 'deposit_customer', 'penghapusan_piutang', 'monitoring_piutang', 'follow_up_piutang', 'plan_bayar') as $module) {
    $file = tempnam(sys_get_temp_dir(), 'gap');
    $outFile = tempnam(sys_get_temp_dir(), 'out');
    proc_close(proc_open(array(PHP_BINARY, __FILE__, $module, $file), array(1 => array('file', $outFile, 'w')), $pipes));
    $out = file_get_contents($outFile);
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    unlink($file); unlink($outFile);
    $e = $lines ? json_decode($lines[0], true) : null;
    check(strncmp($out, 'PK', 2) === 0 && count($lines) === 1 && (string) $e['status'] === '1' && $e['module'] === $module,
        "export $module sukses satu event: " . substr($out, 0, 300) . ' ' . json_encode($lines));
}
$selesai = true;
echo "PASS: $n assertions\n";
