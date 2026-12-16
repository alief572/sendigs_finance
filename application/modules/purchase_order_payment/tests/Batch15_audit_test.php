<?php
// Audit Trail Fase 8 batch 15 (purchase_order_payment): save_invoice.
// Controller dan recorder asli; DB transaksional, upload, auth, dan model adalah fixture.
// DUMP=1 mencetak operasi tulis tiap skenario sukses (untuk membandingkan dengan controller lain lewat PAYMENT_CONTROLLER).
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
$events = array(); $scenario = array(); $ci = null; $cases = 0;
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { return empty($GLOBALS['scenario']['deny']); }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'committed' => $ci->db->committed);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {}
class P8Denied extends RuntimeException {}
class P8Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function row() { $r = $this->result(); return $r ? $r[0] : null; }
    function row_array() { return $this->rows ? $this->rows[0] : null; }
}
class P8Db
{
    public $reads = 0; public $writes = 0; private $broken = false; public $pending = array(); public $committed = array(); public $log = array(); private $open = false; private $table = null; private $in = null;
    function __call($name, $args) { return $this; }
    private function rows($table)
    {
        global $scenario;
        $this->reads++;
        if (in_array($table, $scenario['missing'] ?? array(), true)) return array();
        $rows = array(
            'tr_purchase_order' => array('no_po' => 'PO1', 'no_surat' => 'S/1', 'id_suplier' => 'SP1', 'nama' => 'PT'),
            'new_supplier' => array('kode_supplier' => 'SP1', 'nama' => 'PRIVATE PT'),
            'users' => array('nm_lengkap' => 'PRIVATE USER'),
            'tr_top_po' => array('id' => '5', 'no_po' => $scenario['top_po'] ?? 'PO1', 'group_top' => $scenario['group'] ?? 75),
            'tr_incoming_check' => array('kode_trans' => 'TR1'),
        );
        return isset($rows[$table]) ? array($rows[$table]) : array();
    }
    function query($sql) { return new P8Result($this->rows(strpos($sql, 'new_supplier') !== false ? 'new_supplier' : 'tr_purchase_order')); }
    function select($s) { return $this; }
    function from($table) { $this->table = $table; return $this; }
    function where_in($col, $values) { $this->in = array($col, $values); return $this; }
    function get($table = null) { $t = $table ?: $this->table; $this->table = null; $this->in = null; return new P8Result($this->rows($t)); }
    function get_where($table, $where = array()) { return new P8Result($this->rows($table)); }
    function error() { return array('message' => 'PRIVATE SQL'); }
    function last_query() { return 'PRIVATE SQL'; }
    function trans_begin() { $this->log[] = 'begin'; if (($GLOBALS['scenario']['fail'] ?? '') === 'begin') return false; $this->open = true; return true; }
    function trans_status() { return !$this->broken && ($GLOBALS['scenario']['fail'] ?? '') !== 'status'; }
    function trans_commit() { $this->log[] = 'commit'; if (($GLOBALS['scenario']['fail'] ?? '') === 'commit') return false; $this->committed = $this->pending; $this->open = false; return true; }
    function trans_rollback() { $this->log[] = 'rollback'; $this->pending = array(); $this->open = false; return true; }
    private function write($op)
    {
        global $scenario;
        $this->writes++;
        $in = $this->in; $this->in = null;
        if (($scenario['fail'] ?? '') === 'throw') throw new RuntimeException('PRIVATE SQL');
        // Seperti CI3: query gagal dalam transaksi membuat trans_status() false.
        if (($scenario['fail_at'] ?? 0) === $this->writes) { $this->broken = true; return false; }
        if ($in) $op[] = $in;
        if ($this->open) $this->pending[] = $op; else $this->committed[] = $op;
        return true;
    }
    function insert($table, $data) { return $this->write(array('insert', $table, $data)); }
    function insert_batch($table, $data) { return $this->write(array('insert_batch', $table, $data)); }
    function update($table, $data, $where = array()) { return $this->write(array('update', $table, $data, $where)); }
    function delete($table) { return $this->write(array('delete', $table)); }
}
class P8Auth { public $restricted = array(); function restrict($p) { $this->restricted[] = $p; if (!has_permission($p)) throw new P8Denied('Denied'); } function user_id() { return 7; } }
class P8Load { public $uploads = 0; function library($name, $config = null) {} }
class P8Upload
{
    public $calls = 0; public $config = array();
    function initialize($c) { $this->config = $c; }
    function do_upload($f) { $this->calls++; return !empty($GLOBALS['scenario']['file']); }
    function data() { return array('file_name' => 'abc.pdf'); }
}
class P8Output { public $status = null; function set_status_header($c) { $this->status = $c; } }
class P8Input { function post($key = null) { if ($key === null) return $_POST; return $_POST[$key] ?? null; } }
class P8PrModel { function generate_no_invoice() { return 'INV001'; } }
class P8PayModel { function generate_id_jurnal($n) { return 'J' . $n; } }

require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PAYMENT_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_order_payment.php';

$common = array('currency' => 'USD', 'invoice_date' => '2026-12-16', 'value_dp' => '1,000', 'nomor_invoice' => 'PRIVATE', 'total_pembelian' => '2,000', 'nomor_faktur_pajak' => 'PRIVATE',
    'invoice_date_real' => '2026-12-15', 'tanggal_faktur_pajak' => '2026-12-14', 'bank' => 'PRIVATE', 'no_bank' => 'PRIVATE', 'nm_acc_bank' => "PRIVATE O'Neil", 'nilai_disc' => '0', 'nilai_ppn' => '220', 'kurs' => '15,000');
$journal = array(1 => array('tanggal_jurnal' => '2026-12-16', 'id_coa' => '1050-30-1', 'id_company' => '1', 'nm_company' => 'PRIVATE', 'nm_coa' => 'PRIVATE', 'debit' => '100', 'kredit' => '0', 'deskripsi' => 'PRIVATE', 'id_divisi' => '2', 'nm_divisi' => 'PRIVATE'));
$dp = $common + array('tipe_req' => 'dp', 'nomor_po' => 'S/1', 'persen_dp' => '50.00', 'id_top' => '5', 'jurnal' => $journal);
$inc = $common + array('tipe_req' => 'inc', 'nomor_po' => 'TR1, TR2', 'no_po' => 'S/1', 'req_payment_po' => '3,000', 'total_invoice' => '3,220', 'notes' => 'PRIVATE', 'kode_supplier' => 'SP1', 'nama_supplier' => 'PRIVATE PT');

function runP8($post, $options = array())
{
    global $ci, $scenario, $events, $cases;
    $scenario = $options; $events = array(); $cases++;
    $ci = (new ReflectionClass('Purchase_order_payment'))->newInstanceWithoutConstructor();
    $ci->db = new P8Db; $ci->auth = new P8Auth; $ci->load = new P8Load; $ci->upload = new P8Upload; $ci->output = new P8Output; $ci->input = new P8Input;
    $ci->Pr_model = new P8PrModel; $ci->Purchase_order_payment_model = new P8PayModel; $ci->module_audit_recorder = new Module_audit_recorder;
    $_POST = $post;
    $_FILES = isset($options['chosen']) ? array('upload_invoice' => array('name' => $options['chosen'])) : array();
    ob_start(); $error = null;
    try { $ci->save_invoice(); } catch (Throwable $e) { $error = $e; }
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    $event = $events[0] ?? null;
    if (getenv('DUMP')) return array($event, $out, $error, $ci);
    check(count($events) === 1, 'expected one audit event, got ' . count($events) . ($error ? ' ' . $error->getMessage() : ''));
    check($event['context']['module'] === 'purchase_order_payment' && $event['context']['methode'] === 'save_invoice', 'Correct audit identity');
    check(strpos(json_encode($event['context']), 'PRIVATE') === false && strpos($event['message'], 'PRIVATE') === false, 'audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

// label => [post, opsi, jumlah operasi tulis]
$success = array(
    'dp 75' => array($dp, array('group' => 75), 8),
    'dp 76 with file' => array($dp, array('group' => 76, 'file' => true), 8),
    'dp 98' => array($dp, array('group' => 98), 5),
    'dp other top' => array(array_diff_key($dp, array('jurnal' => 1)), array('group' => 77), 2),
    'dp idr' => array(array('currency' => 'IDR', 'kurs' => '') + $dp, array('group' => 75), 8),
    'incoming' => array($inc, array(), 7),
);
if (getenv('DUMP')) {
    $dump = array();
    foreach ($success as $label => $c) {
        list(, $out, , $ci) = runP8($c[0], $c[1]);
        $ops = json_decode(preg_replace('/\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/', 'NOW', json_encode($ci->db->committed)), true);
        $dump[$label] = array($ops, $out);
    }
    echo json_encode($dump);
    exit;
}
foreach ($success as $label => $c) {
    list($event, $out, $error, $ci) = runP8($c[0], $c[1]);
    check($error === null && $event['status'] === 1 && json_decode($out, true)['status'] === 1, $label . ' success ' . $out . ($error ? $error->getMessage() . ' @' . $error->getLine() : ''));
    check($ci->auth->restricted === array('Purchase_Order.Add'), $label . ' needs Add');
    check(count($ci->db->committed) === $c[2] && count($event['committed']) === $c[2], $label . ' writes ' . count($ci->db->committed) . ' then logs after commit');
    check(data($event)['id'] === 'INV001', $label . ' logs invoice id');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list(, $out, $error, $ci) = runP8($c[0], $c[1] + array($fault => true));
        check($error === null && json_decode($out, true)['status'] === 1 && count($ci->db->committed) === $c[2], $label . ' survives ' . $fault);
    }
    // Setiap titik tulis yang gagal membatalkan semuanya.
    for ($i = 1; $i <= $c[2]; $i++) {
        list($event, $out, $error, $ci) = runP8($c[0], $c[1] + array('fail_at' => $i));
        check($error === null && data($event)['reason'] === 'write_failed' && json_decode($out, true)['status'] === 0 && $ci->db->committed === array() && strpos($out, 'PRIVATE') === false,
            $label . ' write ' . $i . ' failing rolls back: ' . $out . ($error ? $error->getMessage() : ''));
        check(in_array('rollback', $ci->db->log, true) && !in_array('commit', $ci->db->log, true), $label . ' write ' . $i . ' never commits');
    }
}
list($event, , $error, $ci) = runP8($dp, array('deny' => true));
check($error instanceof P8Denied && data($event)['reason'] === 'permission_denied' && $ci->db->reads === 0 && $ci->db->log === array() && $ci->upload->calls === 0, 'denied before upload');
foreach (array('begin' => 'begin_failed', 'status' => 'write_failed', 'commit' => 'commit_failed') as $fail => $reason) {
    list($event, $out, $error, $ci) = runP8($dp, array('fail' => $fail));
    check($error === null && $event['status'] === 0 && data($event)['reason'] === $reason && json_decode($out, true)['status'] === 0 && $ci->db->committed === array(), $fail . ': ' . $out);
}
list($event, , $error, $ci) = runP8($dp, array('fail' => 'throw'));
check($error !== null && data($event)['reason'] === 'exception' && $ci->db->committed === array() && in_array('rollback', $ci->db->log, true), 'exception rolled back');

// Ditolak sebelum upload dan transaksi.
$invalid = array(
    'tipe' => array('tipe_req' => 'zz') + $dp,
    'empty po' => array('nomor_po' => '') + $dp,
    'quoted po' => array('nomor_po' => "a') OR ('1") + $inc,
    'quoted no_po' => array('no_po' => "a') OR ('1") + $inc,
    'missing field' => array_diff_key($dp, array('bank' => 1)),
    'array field' => array('currency' => array('a')) + $dp,
    'bad number' => array('total_pembelian' => 'abc') + $dp,
    'bad payment' => array('req_payment_po' => '') + $inc,
    'bad journal' => array('jurnal' => array(1 => array('id_coa' => '1'))) + $dp,
    'journal not array' => array('jurnal' => 'x') + $dp,
    'bad kurs' => array('kurs' => '') + $dp,
);
foreach ($invalid as $label => $post) {
    list($event, $out, $error, $ci) = runP8($post);
    check($error === null && data($event)['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && $ci->db->log === array() && $ci->upload->calls === 0, $label . ' rejected ' . $out);
}
foreach (array('unknown po' => array($dp, array('missing' => array('tr_purchase_order'))), 'unknown supplier' => array($dp, array('missing' => array('new_supplier'))),
    'unknown top' => array($dp, array('missing' => array('tr_top_po'))), 'top of other po' => array($dp, array('top_po' => 'PO9')),
    'unknown incoming' => array($inc, array('missing' => array('tr_incoming_check', 'warehouse_adjustment')))) as $label => $c) {
    list($event, $out, $error, $ci) = runP8($c[0], $c[1]);
    check($error === null && data($event)['reason'] === 'not_found' && json_decode($out, true)['status'] === 0 && $ci->db->log === array() && $ci->upload->calls === 0, $label . ' rejected ' . $out);
}

// Lampiran: hanya jenis dokumen/gambar; file yang ditolak library membatalkan simpan.
list(, , , $ci) = runP8($dp);
check($ci->upload->config['allowed_types'] === 'pdf|jpg|jpeg|png|gif|webp|doc|docx|xls|xlsx', 'upload types restricted');
list($event, $out, $error, $ci) = runP8($dp, array('chosen' => 'shell.php'));
check($error === null && data($event)['reason'] === 'invalid_input' && json_decode($out, true)['status'] === 0 && $ci->db->writes === 0 && $ci->db->committed === array(), 'rejected attachment saves nothing');
list($event, , , $ci) = runP8($dp, array('chosen' => 'a.pdf', 'file' => true));
check($event['status'] === 1 && $ci->db->committed[0][2]['link_doc'] === 'uploads/invoice/abc.pdf', 'accepted attachment is linked');

echo 'PASS purchase_order_payment batch 15: ' . $cases . " controller/recorder scenarios\n";
