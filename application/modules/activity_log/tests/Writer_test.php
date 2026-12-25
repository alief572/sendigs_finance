<?php
define('BASEPATH', __DIR__);
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
require dirname(__DIR__, 3) . '/libraries/Audit_logger.php';
require dirname(__DIR__, 3) . '/libraries/Module_audit_recorder.php';
require dirname(__DIR__, 3) . '/helpers/audit_trail_helper.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
function log_message($level, $message) { $GLOBALS['errors'][] = $message; }
function &get_instance() { return $GLOBALS['ci']; }
class WriterRouter {
    public function fetch_module() { return 'expense'; }
    public function fetch_class() { return 'Expense'; }
    public function fetch_method() { return 'save'; }
}
class WriterSession { public function userdata($key) { return array('username' => 'andi', 'id_user' => 9); } }
class WriterInput { public function ip_address() { return '127.0.0.1'; } public function user_agent() { return 'Windows'; } }
class WriterLoader { public function library($name) {} }
class MemoryWriter extends Audit_logger {
    public $rows = array();
    public $fail = false;
    protected function persist($row) {
        if ($this->fail) { throw new RuntimeException('down'); }
        $this->rows[] = $row;
        return true;
    }
}
$GLOBALS['ci'] = (object) array('router' => new WriterRouter(), 'session' => new WriterSession(), 'input' => new WriterInput(), 'load' => new WriterLoader());
$logger = new MemoryWriter();
$GLOBALS['ci']->audit_logger = $logger;

check(audit_log('Lama', 1), 'Pemanggil lama ditolak');
$row = end($logger->rows);
foreach (array('action', 'ref_no', 'changes', '_refs') as $key) { check(!array_key_exists($key, $row), "Pemanggil lama tidak boleh mengirim kolom $key"); }

$refs = array(array('ref_table' => 'tr_expense', 'ref_id' => 71, 'ref_no' => 'ER-1'), array('ref_table' => 'tr_expense', 'ref_id' => '71', 'ref_no' => 'ER-1'),
    array('ref_table' => 'tr_rp_pengajuan_h', 'ref_id' => 5, 'ref_no' => 'PGJ-1'));
check(audit_log('Edit expense', 1, array('action' => 'Edit', 'refs' => $refs, 'changes' => array('old' => array('Jumlah' => '1', 'password' => 'RAHASIA'), 'new' => array('Jumlah' => '2')))), 'Konteks Activity Log ditolak');
$row = end($logger->rows);
check($row['action'] === 'Edit' && $row['ref_no'] === 'ER-1' && count($row['_refs']) === 2, 'Aksi, dokumen utama, atau dedup refs salah');
check(strpos($row['changes'], '"Jumlah":"2"') !== false && strpos($row['changes'], 'RAHASIA') === false, 'Perubahan hilang atau password tersimpan');
check(audit_log('Kosong', 1, array('action' => 'Edit', 'changes' => array())) && !array_key_exists('changes', end($logger->rows)), 'changes kosong tidak boleh disimpan');
check(audit_log('Besar', 1, array('changes' => array('new' => array('Catatan' => str_repeat('x', 100000))))), 'changes di atas 65.535 harus diterima');
foreach (array(array('action' => str_repeat('a', 31)), array('refs' => array(array('ref_table' => 't'))), array('refs' => 'x'), array('changes' => 'x'),
    array('changes' => array('new' => array('a' => str_repeat('x', Audit_logger::MAX_CHANGES))))) as $bad) {
    check(audit_log('Buruk', 1, $bad) === false, 'Konteks tidak valid diterima: ' . key($bad));
}

$count = count($logger->rows);
check(audit_log('Buka daftar', 1, array('read' => true)) && count($logger->rows) === $count, 'Baca yang sukses tidak boleh disimpan');
check(audit_log('Buka daftar gagal', 0, array('read' => true)) && count($logger->rows) === $count + 1, 'Baca yang gagal tetap disimpan');

$recorder = new Module_audit_recorder();
check($recorder->begin('expense', 'save', array(), array('no_doc')), 'begin gagal');
check($recorder->complete('Setujui', 1, array('data' => array('no_doc' => 'ER-1', 'lain' => 'x'), 'action' => 'Setujui', 'refs' => array($refs[0]))), 'complete gagal');
$row = end($logger->rows);
check($row['action'] === 'Setujui' && $row['ref_no'] === 'ER-1' && count($row['_refs']) === 1 && strpos($row['data'], 'lain') === false, 'Recorder tidak meneruskan aksi atau allowlist bocor');

// Penolakan izin selalu 'Akses ditolak' tanpa rincian; aksi yang terhenti berlabel 'Gagal'.
$recorder = new Module_audit_recorder();
$recorder->begin('expense', 'index', array(), array('reason'));
$recorder->complete('Ditolak', 0, array('data' => array('reason' => 'permission_denied'), 'changes' => array('new' => array('a' => '1'))));
$row = end($logger->rows);
check($row['action'] === 'Akses ditolak' && !isset($row['changes']), 'Penolakan izin tidak berlabel');
$recorder = new Module_audit_recorder();
$recorder->begin('expense', 'save');
$recorder->finish_interrupted();
check(end($logger->rows)['action'] === 'Gagal', 'Aksi terhenti tidak berlabel');

$logger->fail = true;
check(audit_log('Gagal tulis', 1, array('action' => 'Edit')) === false, 'Penulis gagal harus mengembalikan false tanpa melempar');
echo "PASS: konteks Activity Log, kompatibilitas pemanggil lama, validasi, recorder, penulis gagal\n";
