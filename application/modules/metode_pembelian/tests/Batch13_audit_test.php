<?php
// Audit Trail Fase 7 batch 13 (metode_pembelian, 4 endpoint): invoice_receive, receive_invoice_save, invoice_receive_top, receive_invoice_top_save.
// Seluruhnya di controller (penulis memposting jurnal): controller asli + recorder asli + DB fixture.
// Bagian 1: controller + recorder asli (model palsu untuk endpoint yang dikerjakan model, DB fixture untuk yang ditulis di controller).
// Bagian 2: Metode_pembelian_model asli dengan DB fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBACC', 'acc_db');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array(); $history = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $d = $GLOBALS['scenario']['deny'] ?? null; return !$d || ($d !== true && $d !== $permission); }
function base_url($path = '') { return '/' . $path; }
function site_url($path = '') { return '/' . $path; }
function show_error($message, $status = 500) { throw new MpExit('show_error:' . $status); }
function history($message = '') { $GLOBALS['history'][] = $message; }
function getAcccesmenu($c) { return empty($GLOBALS['scenario']['no_read']) ? array('update' => '1', 'read' => '1', 'approve' => '1') : array('update' => '0', 'read' => '0', 'approve' => '0'); }
function redirect($uri = '') { throw new MpExit('redirect:' . $uri); }
function get_name($t, $f, $w, $v) { return 'Nm<' . $v . '>'; }
function color_status_purchase($s) { return array('color' => '#000', 'status' => 'AJU<'); }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'calls' => $ci->db->calls);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {} #[\AllowDynamicProperties]
class BF_Model { public $db; function __construct() {} }
class MpDenied extends RuntimeException {}
class MpExit extends RuntimeException {}
class MpResult
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result_array() { return $this->rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function row() { return $this->rows ? (object)$this->rows[0] : null; }
    function row_array() { return $this->rows[0] ?? array(); }
    function num_rows() { return count($this->rows); }
}
class MpDb
{
    public $calls = array(); public $writes = array(); public $binds = array(); public $sqls = array(); public $where = array(); private $table = ''; private $pendingIn = null;
    function __call($name, $args)
    {
        if ($name === 'from') $this->table = explode(' ', $args[0])[0];
        if ($name === 'where_in') { $this->where[] = array('where_in', $args); if ($args[0] === 'id') $this->pendingIn = array_map('strval', $args[1]); }
        if ($name === 'where') $this->where[] = array('where', $args);
        return $this;
    }
    private function rows($key)
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        foreach (($scenario['tables'] ?? array()) as $needle => $rows) { if (stripos($key, $needle) !== false) return $rows; }
        if (!empty($scenario['missing'])) return array();
        $d = array(
            'tran_rfq_header' => array(array('id' => 1, 'no_rfq' => 'RFQ-1', 'nm_supplier' => 'Sup<b>', 'category' => 'asset', 'updated_by' => 'usr<i>', 'updated_date' => '2026-12-01 10:00:00', 'created_by' => 'cr<u>', 'created_date' => '2026-12-01', 'sts_ajuan' => 'OPN', 'sts_process' => 'N', 'id_supplier' => 'S1')),
            'tran_rfq_detail' => array(array('id' => 10, 'nm_barang' => 'mat<s>', 'qty' => '5', 'price_ref' => '100', 'price_ref_sup' => '90', 'tgl_dibutuhkan' => '2026-12-05', 'id_barang' => 'B1', 'no_rfq' => 'RFQ-1', 'no_pr' => 'PR<1>', 'id_supplier' => 'S1', 'nm_supplier' => 'Sup<b>')),
            'tran_pr_detail' => array(array('id' => 12, 'no_pr' => 'PR1', 'no_rfq' => 'RFQ-1')),
            'currency' => array(array('kode' => 'IDR')),
            'groups' => array(array('id' => 1, 'name' => 'g')), 'warehouse' => array(array('id' => 1)),
        );
        foreach ($d as $needle => $rows) { if (stripos($key, $needle) !== false) return $rows; }
        return array(array('x' => 1));
    }
    function query($sql, $binds = false) { $this->calls[] = 'query'; $this->sqls[] = $sql; if (is_array($binds)) $this->binds[] = $binds; return new MpResult($this->rows($sql)); }
    function get_where($table, $where = array()) { $this->calls[] = 'get_where:' . $table; $this->where[] = array($table, $where); return new MpResult($this->rows($table)); }
    function get($table = null)
    {
        $this->calls[] = 'get:' . $this->table; $rows = $this->rows($this->table);
        if ($this->pendingIn !== null) { $ids = $this->pendingIn; $rows = array_values(array_filter($rows, function ($r) use ($ids) { return isset($r['id']) && in_array((string)$r['id'], $ids, true); })); $this->pendingIn = null; }
        return new MpResult($rows);
    }
    private function write($kind, $table, $data, $where = null)
    {
        $this->calls[] = $kind . ':' . $table; $this->writes[] = array($kind, $table, $data, $where);
        $f = $GLOBALS['scenario'][$kind . '_fail'] ?? null;
        return $f === null ? true : $f !== $table;
    }
    function insert($t, $d) { return $this->write('insert', $t, $d); }
    function insert_batch($t, $d) { $r = $this->write('insert_batch', $t, $d); return $r ? count($d) : false; }
    function update($t, $d, $w = null) { return $this->write('update', $t, $d, $w); }
    function update_batch($t, $d, $k) { $r = $this->write('update_batch', $t, $d, $k); return $r ? count($d) : false; }
    function delete($t, $w = null) { return $this->write('delete', $t, null, $w); }
    function insert_id() { return 99; }
    function trans_begin() { $this->calls[] = 'begin'; return empty($GLOBALS['scenario']['begin_fail']); }
    function trans_status() { return empty($GLOBALS['scenario']['status_fail']); }
    function trans_commit() { $this->calls[] = 'commit'; return empty($GLOBALS['scenario']['commit_fail']); }
    function trans_rollback() { $this->calls[] = 'rollback'; return true; }
    function escape($v) { return "'" . addslashes((string)$v) . "'"; }
    function escape_like_str($s) { return str_replace(array('%', '_', "'"), array('\\%', '\\_', "\\'"), (string)$s); }
}
class MpAuth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new MpDenied('Denied'); } function user_id() { return 7; } function user_name() { return 'tester'; } }
class MpOutput { public $status = 200; function set_status_header($code) { $this->status = $code; return $this; } }
class MpInput
{
    function post($key = null) { $p = $GLOBALS['scenario']['post'] ?? array(); if ($key === null) return $p ?: false; return $p[$key] ?? null; }
    function ip_address() { return '127.0.0.1'; }
}
class MpUri { function segment($n) { return $GLOBALS['scenario']['segments'][$n] ?? ($n === 1 ? 'metode_pembelian' : ($n === 2 ? 'rfq' : null)); } }
class MpSession { public $userdata = array('ORI_User' => array('username' => 'tester')); function userdata($key = null) { return array('username' => 'tester'); } function set_flashdata($k, $v) {} }
class MpLoad { function library($name, $config = null) {} function helper($name) {} function model($name) {} function view($v, $d = array()) { echo 'VIEW:' . $v; } }
class MpTemplate { function title($t) {} function set($k, $v = null) { return $this; } function render($view) { echo 'VIEW:' . $view; } }
class MpJurnal { function get_Nomor_Jurnal_Sales($cabang = '', $tgl = '') { return 'JV-' . $cabang . '-0001'; } }
class MpMaster { function getArray($table, $where, $k, $v) { return array(); } }
class MpFakeModel
{
    private function run($echo)
    {
        global $scenario;
        if (!empty($scenario['model_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['model_undefined'])) throw new Error('Call to undefined function getAcccesmenu()');
        echo $echo;
        return $scenario['meta'] ?? array('row_count' => 3, 'id' => 'RFQ-1');
    }
    function delete_sebagian_po() { return $this->run('{"status":1}'); }
    function delete_sebagian_po_new() { return $this->run('{"status":1}'); }
    function delete_semua_po() { return $this->run('{"status":1}'); }
    function save_po_top() { return $this->run('{"status":1}'); }
    function po_top() { return $this->run('PO_TOP'); }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('MP_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Metode_pembelian.php';
require getenv('MP_MODEL') ?: dirname(__DIR__) . '/models/Metode_pembelian_model.php';

function runMp($method, $options = array(), $request = array())
{
    global $ci, $scenario, $events, $cases, $restricted, $history;
    $scenario = $options; $events = array(); $cases++; $restricted = array(); $_REQUEST = $request; $history = array();
    $ci = (new ReflectionClass('Metode_pembelian'))->newInstanceWithoutConstructor();
    $ci->db = new MpDb; $ci->auth = new MpAuth; $ci->load = new MpLoad; $ci->output = new MpOutput; $ci->input = new MpInput; $ci->template = new MpTemplate;
    $ci->uri = new MpUri; $ci->session = new MpSession; $ci->master_model = new MpMaster; $ci->Jurnal_model = new MpJurnal;
    $ci->Metode_pembelian_model = new MpFakeModel; $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $level = ob_get_level(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    check(ob_get_level() === $level, $method . ': output buffer level must be balanced');
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events) . ($error ? ' / ' . $error->getMessage() : ''));
    $event = $events[0]; check($event['context']['module'] === 'metode_pembelian' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event), 'PRIVATE') === false && empty($event['context']['sql']), $method . ': audit is clean');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }
function jr($out) { return json_decode($out, true); }
function kinds($ci) { return array_map(function ($w) { return $w[0] . ':' . $w[1]; }, $ci->db->writes); }

$INJ = "x' OR '1'='1";

// ===== Bagian 1: halaman GET =====
$masterRows = array(array('parameter_no' => '1', 'no_perkiraan' => '1101'), array('parameter_no' => '2', 'no_perkiraan' => '2101'), array('parameter_no' => '3', 'no_perkiraan' => '1105'), array('parameter_no' => '4', 'no_perkiraan' => '1106'));
$topRow = function ($over = array()) { return $over + array('id' => 5, 'no_po' => 'PO-1', 'group_top' => 'progress', 'proses_inv' => '0', 'invoice_no' => '', 'term' => 2); };
$poRow = function ($over = array()) { return $over + array('no_po' => 'PO-1', 'id_supplier' => 'S1', 'status' => 'WAITING IN', 'category' => 'asset'); };
$wh = array(array('kode_trans' => 'K1', 'id_invoice' => null), array('kode_trans' => 'K2', 'id_invoice' => ''));
$tables = function ($top = null, $po = null, $whRows = null) use ($topRow, $poRow, $masterRows, $wh) {
    return array('max(term)' => array(array('terms' => 2)), 'billing_top' => array($top === null ? $topRow() : $top), 'tran_po_header' => array($po === null ? $poRow() : $po), 'master_oto_jurnal_detail' => $masterRows, 'warehouse_adjustment' => $whRows === null ? $wh : $whRows);
};

// invoice_receive (id angka) dan invoice_receive_top (nomor PO).
$gets = array(
    array('invoice_receive', '5', 'VIEW:Metode_pembelian/form_receive_invoice', array(null, '', 'x', '1;2', '1234567890123', $INJ)),
    array('invoice_receive_top', 'PO-1', 'VIEW:Metode_pembelian/form_receive_invoice_top', array(null, '', $INJ, str_repeat('a', 65))),
);
foreach ($gets as $g) {
    list($method, $seg, $view, $bads) = $g; $sc = array('segments' => array(3 => $seg), 'tables' => $tables());
    list($event, $out, $error, $ci) = runMp($method, $sc);
    check($event['status'] === 1 && $out === $view && $error === null && $restricted === array('Metode_Pembelian.View') && data($event)['outcome'] === 'rendered' && data($event)['id'] === $seg && count($ci->db->writes) === 0 && $GLOBALS['history'] === array('View receive invoice ' . $seg), $method . ' renders and needs View: ' . $out . ' / ' . ($error ? $error->getMessage() : ''));
    check(in_array(array($seg), $ci->db->binds, true) || in_array(array('PO-1'), $ci->db->binds, true), $method . ' binds the key in its queries');
    foreach ($bads as $bad) { list($event, $out, $error, $ci) = runMp($method, array('segments' => array(3 => $bad), 'tables' => $tables())); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $error instanceof MpExit && $error->getMessage() === 'show_error:400' && $ci->db->calls === array() && $out === '', $method . ' rejects ' . json_encode($bad)); }
    list($event, $out, $error, $ci) = runMp($method, array('segments' => array(3 => $seg), 'no_read' => true, 'tables' => $tables())); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && data($event)['outcome'] === 'denied' && $error instanceof MpExit && $error->getMessage() === 'redirect:/dashboard' && $ci->db->calls === array() && $GLOBALS['history'] === array(), $method . ' without menu read access is audited and redirected');
    list($event, $out, $error, $ci) = runMp($method, array('segments' => array(3 => $seg), 'tables' => array('billing_top' => array(), 'tran_po_header' => array()))); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $error instanceof MpExit && $error->getMessage() === 'show_error:404' && $out === '' && $GLOBALS['history'] === array(), $method . ' unknown row is a 404');
    list($event, $out, $error, $ci) = runMp($method, $sc + array('deny' => true)); check($event['status'] === 0 && $error instanceof MpDenied && $out === '' && $ci->db->calls === array(), $method . ' denied before any work');
    list($event, , $error) = runMp($method, $sc + array('query_error' => true)); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, $method . ' query failure');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, $sc + array($fault => true)); check($event['status'] === 1 && $out === $view && $error === null, $method . ' survives ' . $fault); }
}
list(, , , $ci) = runMp('invoice_receive', array('segments' => array(3 => '5'), 'tables' => $tables()));
check($ci->db->binds === array(array('5'), array('PO-1')) && strpos($ci->db->sqls[1], 'id_invoice is null') !== false, 'invoice_receive lists the open incoming of the PO for an invoice not yet received');
list(, , , $ci) = runMp('invoice_receive', array('segments' => array(3 => '5'), 'tables' => $tables($topRow(array('invoice_no' => 'INV-1')))));
check($ci->db->binds === array(array('5'), array('5', 'PO-1')), 'invoice_receive lists the incoming already linked to a received invoice (bound id and PO)');

// ===== Bagian 2: penulis di controller =====
function writeSuite($method, $perm, $post, $bads, $expectedWrites, $okJson, $okHistory, $extraScenario = array(), $missingTable = null, $lockedTables = null)
{
    global $restricted, $history;
    list($event, $out, $error, $ci) = runMp($method, array('post' => $post) + $extraScenario);
    check($event['status'] === 1 && data($event)['outcome'] === 'committed' && $error === null && jr($out) === $okJson, $method . ' ok: ' . $out . ' / ' . ($error ? $error->getMessage() : ''));
    check(kinds($ci) === $expectedWrites && $restricted === array($perm) && $history === array($okHistory), $method . ' writes ' . implode(',', kinds($ci)) . ' / history ' . json_encode($history));
    $calls = $ci->db->calls; $b = array_search('begin', $calls, true); $c = array_search('commit', $calls, true);
    check($b !== false && $c !== false && $b < $c && (count($calls) - 1) === $c, $method . ' commits last: ' . implode(',', $calls));
    list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'deny' => true) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof MpDenied && $out === '' && count($ci->db->writes) === 0 && $restricted === array($perm), $method . ' denied needs ' . $perm);
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runMp($method, array('post' => $post, $fault => true) + $extraScenario); check($event['status'] === 1 && $error === null, $method . ' survives ' . $fault); }
    foreach ($bads as $i => $bad) { list($event, $out, $error, $ci) = runMp($method, array('post' => $bad + array('zz' => 1)) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $error === null && !in_array('begin', $ci->db->calls, true) && count($ci->db->writes) === 0 && jr($out)['status'] === 2, $method . ' invalid #' . $i . ' ' . json_encode($bad) . ' -> ' . $out); }
    if ($missingTable !== null) { list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'tables' => array($missingTable => array())) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && count($ci->db->writes) === 0 && !in_array('begin', $ci->db->calls, true), $method . ' without ' . $missingTable . ' writes nothing'); }
    if ($lockedTables !== null) { foreach ($lockedTables as $i => $locked) { list($event, $out, $error, $ci) = runMp($method, array('post' => $post, 'tables' => $locked) + $extraScenario); check($event['status'] === 0 && data($event)['reason'] === 'locked' && count($ci->db->writes) === 0 && jr($out)['status'] === 2, $method . ' refuses a locked state #' . $i); } }
    foreach (array('begin_fail' => 'begin_failed', 'status_fail' => 'write_failed', 'commit_fail' => 'commit_failed') as $fault => $reason) {
        list($event, $out, $error, $ci) = runMp($method, array('post' => $post, $fault => true) + $extraScenario);
        check($event['status'] === 0 && data($event)['reason'] === $reason && $error === null && jr($out)['status'] === 2 && $history === array(), $method . ' failure ' . $fault . ' -> ' . $out);
        if ($fault === 'begin_fail') check(count($ci->db->writes) === 0, $method . ' no write when begin fails'); else check(in_array('rollback', $ci->db->calls, true), $method . ' rolls back on ' . $fault);
    }
    list($event, , $error) = runMp($method, array('post' => $post, 'query_error' => true) + $extraScenario); check($event['status'] === 0 && $error !== null, $method . ' query failure is audited and rethrown');
}


$ri = array('id_top' => '5', 'no_po' => 'PO-1', 'group_top' => 'progress', 'tgl_terima' => '2026-12-10', 'invoice_no' => 'INV-1', 'potong_um' => '0', 'nilai_ppn' => '100', 'invoice_total' => '1,100', 'faktur_pajak' => 'FP', 'surat_jalan' => 'SJ', 'lainnya' => 'x', 'kode_trans' => array('K1', 'K2'));
$riWrites = array('update:warehouse_adjustment', 'update:warehouse_adjustment', 'insert_batch:jurnaltras', 'insert:acc_db.jurnal', 'insert:acc_db.jurnal', 'insert:acc_db.jurnal', 'insert:acc_db.jurnal', 'insert:acc_db.javh', 'update:billing_top');
$riBads = array(array(), array('id_top' => '') + $ri, array('id_top' => 'x') + $ri, array('id_top' => array('5')) + $ri, array('no_po' => '') + $ri, array('no_po' => $INJ) + $ri, array('tgl_terima' => 'bad') + $ri, array('tgl_terima' => '2026-13-45') + $ri, array('tgl_terima' => '') + $ri,
    array('invoice_no' => '') + $ri, array('invoice_no' => str_repeat('a', 256)) + $ri, array('invoice_total' => 'abc') + $ri, array('invoice_total' => '-5') + $ri, array('nilai_ppn' => array('1')) + $ri, array('potong_um' => 'x') + $ri, array('faktur_pajak' => array('x')) + $ri,
    array('kode_trans' => 'K1') + $ri, array('kode_trans' => array(array('K1'))) + $ri, array('kode_trans' => array(str_repeat('a', 65))) + $ri);
writeSuite('receive_invoice_save', 'Metode_Pembelian.Manage', $ri, $riBads, $riWrites, array('pesan' => 'Process data success. Thanks ...', 'status' => 1, 'id' => '5'), 'Reeceive Invoice 5',
    array('tables' => $tables()), 'billing_top', array($tables($topRow(array('proses_inv' => '1'))), $tables(null, $poRow(array('status' => 'DELETED')))));
list(, , , $ci) = runMp('receive_invoice_save', array('post' => $ri, 'tables' => $tables()));
$w = $ci->db->writes;
check($w[0][2] === array('id_invoice' => '5') && $w[0][3] === array('kode_trans' => 'K1') && $w[1][3] === array('kode_trans' => 'K2'), 'receive_invoice_save links each ticked incoming to the invoice row: ' . json_encode($w[0]));
$jt = $w[2][2];
check(count($jt) === 4 && $jt[0]['debet'] == 1000 && $jt[0]['kredit'] == 0 && $jt[1]['kredit'] == 1100 && $jt[2]['debet'] == 100 && $jt[3]['kredit'] == 0 && $jt[0]['no_reff'] === 'INV-1' && $jt[0]['nocust'] === 'S1' && $jt[0]['no_request'] === 'PO-1' && $jt[0]['jenis_jurnal'] === 'JV041' && $jt[0]['tanggal'] === '2026-12-10' && $jt[2]['keterangan'] === 'PPN PO PO-1', 'receive_invoice_save journal lines (debit 1000, credit 1100, PPN 100): ' . json_encode($jt[0]));
check($w[3][1] === 'acc_db.jurnal' && $w[3][2]['nomor'] === 'JV-101-0001' && $w[3][2]['no_perkiraan'] === '1101' && $w[7][1] === 'acc_db.javh' && $w[7][2]['jml'] == 1100 && $w[7][2]['bulan'] === '12' && $w[7][2]['tahun'] === '2026' && $w[7][2]['keterangan'] === 'Receive Invoice INV-1' && $w[7][2]['user_id'] === 'tester' && $w[7][2]['kdcab'] === '101', 'receive_invoice_save posts the accounting journal rows and header: ' . json_encode($w[7][2]));
$u = $w[8][2];
check($w[8][1] === 'billing_top' && $u['invoice_no'] === 'INV-1' && $u['invoice_total'] === '1100' && $u['nilai_ppn'] === '100' && $u['potong_um'] === '0' && $u['tgl_terima'] === '2026-12-10' && $u['created_by_invoice'] === 'tester' && in_array(array('where', array('id', '5')), $ci->db->where, true), 'receive_invoice_save updates only that TOP row: ' . json_encode($u));
check(in_array(array('JV041'), $ci->db->binds, true), 'receive_invoice_save binds the journal type');
list(, , , $ci) = runMp('receive_invoice_save', array('post' => array('group_top' => 'progress') + $ri, 'tables' => $tables($topRow(array('group_top' => 'uang muka')))));
check(in_array(array('JV053'), $ci->db->binds, true) && $ci->db->writes[2][2][0]['jenis_jurnal'] === 'JV053', 'receive_invoice_save takes the journal type from the TOP row (uang muka -> JV053), not from the form');
list($event, , , $ci) = runMp('receive_invoice_save', array('post' => array('invoice_total' => '0', 'nilai_ppn' => '0') + $ri, 'tables' => $tables())); check($event['status'] === 1 && kinds($ci) === array('update:warehouse_adjustment', 'update:warehouse_adjustment', 'update:billing_top'), 'receive_invoice_save with a zero total posts no journal');
list($event, , , $ci) = runMp('receive_invoice_save', array('post' => array('no_po' => 'PO-2') + $ri, 'tables' => $tables())); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'receive_invoice_save refuses a PO number that is not the one of the TOP row');
list($event, , , $ci) = runMp('receive_invoice_save', array('post' => $ri, 'tables' => array('tran_po_header' => array()) + $tables())); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && count($ci->db->writes) === 0, 'receive_invoice_save refuses a PO that does not exist');
list($event, , , $ci) = runMp('receive_invoice_save', array('post' => $ri, 'tables' => $tables(null, null, array($wh[0])))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'receive_invoice_save refuses incoming that do not all belong to the PO');
list($event, , , $ci) = runMp('receive_invoice_save', array('post' => $ri, 'tables' => $tables(null, null, array(array('kode_trans' => 'K1', 'id_invoice' => '7'), $wh[1])))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'receive_invoice_save refuses incoming already linked to another invoice');
list($event, , , $ci) = runMp('receive_invoice_save', array('post' => $ri, 'tables' => $tables(null, null, array(array('kode_trans' => 'K1', 'id_invoice' => '5'), $wh[1])))); check($event['status'] === 1, 'receive_invoice_save accepts incoming already linked to the same invoice (edit)');
foreach (array(array('update_fail', 'warehouse_adjustment'), array('insert_batch_fail', 'jurnaltras'), array('insert_fail', 'acc_db.jurnal'), array('insert_fail', 'acc_db.javh'), array('update_fail', 'billing_top')) as $f) {
    list($event, , , $ci) = runMp('receive_invoice_save', array('post' => $ri, $f[0] => $f[1], 'tables' => $tables())); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true) && $GLOBALS['history'] === array(), 'receive_invoice_save rolls back when ' . $f[0] . ' ' . $f[1]);
}

$tablesTop = $tables(null, null, array($wh[0]));
$rt = array('no_po' => 'PO-1', 'category' => 'x', 'tgl_terima' => '2026-12-10', 'invoice_no' => 'INV-9', 'potong_um' => '0', 'nilai_ppn' => '100', 'invoice_total' => '1,100', 'faktur_pajak' => '', 'surat_jalan' => '', 'lainnya' => '', 'kode_trans' => array('K1'));
$rtBads = array(array(), array('no_po' => '') + $rt, array('no_po' => $INJ) + $rt, array('no_po' => array('PO-1')) + $rt, array('tgl_terima' => 'bad') + $rt, array('invoice_no' => '') + $rt, array('invoice_total' => 'abc') + $rt, array('invoice_total' => '-1') + $rt, array('nilai_ppn' => 'x') + $rt, array('kode_trans' => 'K1') + $rt, array('lainnya' => str_repeat('a', 256)) + $rt);
writeSuite('receive_invoice_top_save', 'Metode_Pembelian.Add', $rt, $rtBads, array('insert_batch:jurnaltras', 'insert:acc_db.javh', 'insert:billing_top', 'update:warehouse_adjustment'), array('pesan' => 'Process data success. Thanks ...', 'status' => 1, 'id' => 'PO-1'), 'Reeceive Invoice PO-1',
    array('tables' => $tablesTop), 'tran_po_header', array($tables(null, $poRow(array('status' => 'DELETED')), array($wh[0]))));
list(, , , $ci) = runMp('receive_invoice_top_save', array('post' => $rt, 'tables' => $tablesTop));
$w = $ci->db->writes;
check(count($w[0][2]) === 4 && $w[0][2][0]['jenis_jurnal'] === 'JV041' && $w[0][2][0]['debet'] == 1000 && $w[1][1] === 'acc_db.javh' && $w[1][2]['jml'] == 0, 'receive_invoice_top_save keeps the old posting: journal staging rows and a javh header, but no accounting detail rows');
$b = $w[2][2];
check($b['term'] === 3 && $b['group_top'] === 'progress' && $b['progress'] === '0' && $b['value_idr'] == 1000 && $b['category'] === 'asset' && $b['invoice_no'] === 'INV-9' && $b['invoice_total'] === '1100' && $b['created_by'] === 'tester' && $b['no_po'] === 'PO-1', 'receive_invoice_top_save inserts the next TOP term (category from the PO, not the form): ' . json_encode($b));
check($w[3][2] === array('id_invoice' => 99) && $w[3][3] === array('kode_trans' => 'K1') && in_array(array('PO-1'), $ci->db->binds, true), 'receive_invoice_top_save links the incoming to the new row id (insert_id), not to the insert result');
list($event, , , $ci) = runMp('receive_invoice_top_save', array('post' => array('invoice_total' => '0', 'nilai_ppn' => '0') + $rt, 'tables' => $tablesTop)); check($event['status'] === 1 && kinds($ci) === array('insert:billing_top', 'update:warehouse_adjustment'), 'receive_invoice_top_save with a zero total posts no journal');
list($event, , , $ci) = runMp('receive_invoice_top_save', array('post' => array('kode_trans' => array()) + $rt, 'tables' => $tablesTop)); check($event['status'] === 1 && kinds($ci) === array('insert_batch:jurnaltras', 'insert:acc_db.javh', 'insert:billing_top'), 'receive_invoice_top_save without incoming only inserts the TOP row');
list($event, , , $ci) = runMp('receive_invoice_top_save', array('post' => $rt, 'tables' => $tables(null, null, array(array('kode_trans' => 'K1', 'id_invoice' => '3'))))); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'receive_invoice_top_save refuses incoming already linked to an invoice');
list($event, , , $ci) = runMp('receive_invoice_top_save', array('post' => $rt, 'tables' => $tables(null, null, array())), array()); check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && count($ci->db->writes) === 0, 'receive_invoice_top_save refuses incoming that do not belong to the PO');
foreach (array(array('insert_batch_fail', 'jurnaltras'), array('insert_fail', 'acc_db.javh'), array('insert_fail', 'billing_top'), array('update_fail', 'warehouse_adjustment')) as $f) {
    list($event, , , $ci) = runMp('receive_invoice_top_save', array('post' => $rt, $f[0] => $f[1], 'tables' => $tablesTop)); check($event['status'] === 0 && data($event)['reason'] === 'write_failed' && in_array('rollback', $ci->db->calls, true) && !in_array('commit', $ci->db->calls, true) && $GLOBALS['history'] === array(), 'receive_invoice_top_save rolls back when ' . $f[0] . ' ' . $f[1]);
}

echo 'PASS metode_pembelian batch 13: ' . $cases . " controller scenarios\n";
