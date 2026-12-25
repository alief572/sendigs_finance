<?php
// Kait beginAudit/completeAudit di controller: foto dokumen harus lewat koneksi terpisah dan sampai ke recorder.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) { $GLOBALS['errors'][] = $message; }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
#[\AllowDynamicProperties]
class Admin_Controller {}
require BASEPATH . 'database/DB.php';
require dirname(__DIR__, 2) . '/expense/controllers/Expense.php';
require dirname(__DIR__, 2) . '/request_payment/controllers/Request_payment.php';
require dirname(__DIR__, 2) . '/approval_request_payment/controllers/Approval_request_payment.php';
require dirname(__DIR__, 2) . '/pembayaran_material/controllers/Pembayaran_material.php';
require dirname(__DIR__, 2) . '/invoicing/controllers/Invoicing.php';
require dirname(__DIR__, 2) . '/penerimaan_uang/controllers/Penerimaan_uang.php';
require dirname(__DIR__, 2) . '/alokasi/controllers/Alokasi.php';
require dirname(__DIR__, 2) . '/unlocated_penerimaan/controllers/Unlocated_penerimaan.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$reader = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => true), true);
$reader->query('CREATE TABLE tr_expense (id INTEGER PRIMARY KEY, no_doc TEXT, status TEXT)');
$reader->query('CREATE TABLE tr_expense_detail (id INTEGER PRIMARY KEY, no_doc TEXT)');
$reader->query('CREATE TABLE request_payment (id INTEGER PRIMARY KEY, no_doc TEXT, status TEXT)');
$reader->query('CREATE TABLE payment_approve (id TEXT PRIMARY KEY, no_doc TEXT)');
$reader->query('CREATE TABLE tr_rp_pengajuan_h (id INTEGER PRIMARY KEY, no_pengajuan TEXT, status TEXT)');
$reader->query('CREATE TABLE tr_rp_pengajuan_d (id INTEGER PRIMARY KEY, id_pengajuan INTEGER, no_dokumen TEXT)');
$reader->query('CREATE TABLE tr_rp_transfer (id INTEGER PRIMARY KEY, id_pengajuan INTEGER, urutan INTEGER)');
$reader->insert('tr_expense', array('id' => 1, 'no_doc' => 'ER-1', 'status' => '0'));
$reader->insert('request_payment', array('id' => 1, 'no_doc' => 'ER-1', 'status' => '1'));
$reader->insert('tr_rp_pengajuan_h', array('id' => 1, 'no_pengajuan' => 'PGJ-1', 'status' => 'pending'));

class WiringLoad {
    public $reader, $opened = 0;
    public function library($name) {}
    public function database($group, $return) { $this->opened++; return $this->reader; }
}
class WiringRecorder {
    public $context;
    public function begin($module, $method, $context, $keys) { return true; }
    public function complete($message, $status, $context) { $this->context = $context; return true; }
}
$run = function ($class, $method, $data, $change = null) use ($reader) {
    $controller = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $controller->load = new WiringLoad();
    $controller->load->reader = $reader;
    $controller->module_audit_recorder = new WiringRecorder();
    // Koneksi bisnis sengaja tidak ada: kait tidak boleh menyentuhnya.
    $call = function ($name, array $args) use ($controller, $class) {
        $reflection = new ReflectionMethod($class, $name);
        return $reflection->invokeArgs($controller, $args);
    };
    $call('beginAudit', array($method, $data, array()));
    if ($change) { $change(); }
    $call('completeAudit', array('selesai', 1, $data));
    return array($controller->module_audit_recorder->context, $controller->load);
};

list($context) = $run('Expense', 'approve', array('id' => '1'), function () use ($reader) { $reader->update('tr_expense', array('status' => '2'), array('id' => 1)); });
check($context['action'] === 'Setujui' && $context['ref_no'] === 'ER-1' && $context['changes']['new'] === array('Status' => 'Selesai'), 'Kait Expense tidak jalan');
list($context) = $run('Request_payment', 'reject_approval', array(), null);
check($context['action'] === 'Tolak', 'Kait Request Payment tidak jalan');
list($context) = $run('Approval_request_payment', 'save_decision', array('id_pengajuan' => 1), function () use ($reader) { $reader->update('tr_rp_pengajuan_h', array('status' => 'done'), array('id' => 1)); });
check($context['action'] === 'Setujui' && $context['ref_no'] === 'PGJ-1' && $context['changes']['detail_changes'][0]['new'] === 'Selesai', 'Kait Approval tidak jalan');
list($context) = $run('Pembayaran_material', 'save_payment_new', array('payment_number' => 'PY-1'));
check($context['action'] === 'Bayar' && $context['ref_no'] === 'PY-1', 'Kait Pembayaran tidak jalan');
$reader->query('CREATE TABLE tr_invoicing (id TEXT PRIMARY KEY, no_invoice TEXT)');
$reader->insert('tr_invoicing', array('id' => 'I1', 'no_invoice' => 'INV-1'));
list($context) = $run('Invoicing', 'print_kwitansi', array('id_invoicing' => 'I1'));
check($context['action'] === 'Cetak' && $context['ref_no'] === 'INV-1', 'Kait Invoicing tidak jalan');
foreach (array('Penerimaan_uang' => 'save_kwitansi_deposit', 'Alokasi' => 'save_alokasi', 'Unlocated_penerimaan' => 'rollback') as $class => $method) {
    $controller = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $controller->load = new WiringLoad();
    $controller->load->reader = $reader;
    $controller->module_audit_recorder = new WiringRecorder();
    $begin = new ReflectionMethod($class, 'beginAudit');
    $begin->invokeArgs($controller, array($method, array()));
    (new ReflectionMethod($class, 'completeAudit'))->invokeArgs($controller, array('selesai', 1, array()));
    check(!empty($controller->module_audit_recorder->context['action']), 'Kait ' . $class . ' tidak jalan');
}

// Membaca tidak membuka koneksi kedua.
list($context, $load) = $run('Expense', 'index', array());
check($context['read'] === true && $load->opened === 0, 'Method baca tidak boleh membuka koneksi');

// Query foto gagal: aksi tetap tercatat, tanpa rincian, tanpa error halaman.
$reader->query('DROP TABLE tr_expense');
list($context) = $run('Expense', 'approve', array('id' => '1'));
check($context['action'] === 'Setujui' && !isset($context['changes']) && $reader->db_debug === false, 'Foto gagal harus tetap mencatat aksi');
echo "PASS: kait controller, koneksi terpisah, baca tanpa koneksi, kegagalan foto\n";
