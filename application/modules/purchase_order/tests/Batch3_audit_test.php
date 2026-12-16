<?php
// Audit Trail Fase 8 batch 3 (purchase_order, 10 endpoint): PrintH2, PrintH3, CariKurs, AddMaterial, AddMaterial_Direct,
// LockMatrial, CariPrice, CariPPN, HitungHarga, UbahImport. Controller dan recorder asli; DB, auth, view, PDF fixture.
// P8_DUMP=1 hanya mencetak keluaran (tanpa cek audit) untuk membandingkan dengan controller sebelum perubahan.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBCNL', 'cnl');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $s = $GLOBALS['scenario']; if (!empty($s['deny'])) return false; return !isset($s['only']) || $s['only'] === $permission; }
function show_error($message, $status = 500) { throw new P8Exit('show_error:' . $status); }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {}
class P8Denied extends RuntimeException {}
class P8Exit extends RuntimeException {}
class P8Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function row() { $r = $this->result(); return $r ? $r[0] : null; }
    function result_array() { return $this->rows; }
}
class P8Db
{
    public $calls = 0;
    function __call($name, $args) { return $this; }
    private function rows()
    {
        global $scenario;
        $this->calls++;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return array();
        $row = array('id' => 1, 'no_po' => 'PO1', 'no_pr' => 'PR1', 'id_dept' => '1', 'nama' => 'PRIVATE', 'kode_trans' => 'T1', 'nm_supplier' => 'PRIVATE', 'no_surat' => 'PRIVATE', 'name' => 'PRIVATE', 'tipe' => '', 'nm_department' => 'PRIVATE', 'id_suplier' => 'S1', 'idpr' => 1, 'kurs' => 15000, 'nominal' => 15100, 'nilai_compotition' => 10,
            'id_dt_pr' => 5, 'nama_material' => 'PRIVATE', 'no_surat' => 'PRIVATE', 'idmaterial' => 'M1', 'keterangan' => 'PRIVATE', 'width' => 1, 'length' => 2,
            'totalweight' => 3, 'qty' => 2, 'harga_beli' => 100, 'tanggal' => '2026-01-02');
        if (isset($scenario['row'])) $row = $scenario['row'] + $row;
        return array($row, array('no_po' => 'PO2') + $row);
    }
    function query($sql, $binds = false) { return new P8Result($this->rows()); }
    function get($table = null) { return new P8Result($this->rows()); }
    function get_where($table, $where = array()) { return new P8Result($this->rows()); }
}
class P8Auth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new P8Denied('Denied'); } }
class P8Session { function userdata($key) { return array('username' => 'tester'); } }
class P8Output { public $status = null; function set_status_header($c) { $this->status = $c; } }
class P8Uri { function segment($n) { return array_key_exists('segment', $GLOBALS['scenario']) ? $GLOBALS['scenario']['segment'] : 'PO1'; } }
class P8Load { function library($name, $config = null) {} function view($view, $data = array()) { echo 'VIEW:' . $view; } }
class P8Input { function post($key = null) { return array_key_exists('post', $GLOBALS['scenario']) ? $GLOBALS['scenario']['post'] : 'PO1'; } }
class P8Bentuk { function getDimensi($id) { return array(); } }
// Stub PDF: controller me-require berkas ini relatif terhadap working directory.
class HTML2PDF { public $pdf; function __construct() { $this->pdf = $this; } function SetDisplayMode($m) {} function WriteHTML($h) { $GLOBALS['html'] = $h; } function Output($n, $d) { echo 'PDF:' . $GLOBALS['html']; } }
$pdfRoot = sys_get_temp_dir() . '/p8b2_' . getmypid();
mkdir($pdfRoot . '/assets/html2pdf/html2pdf', 0777, true);
file_put_contents($pdfRoot . '/assets/html2pdf/html2pdf/html2pdf.class.php', '<?php');
chdir($pdfRoot);
register_shutdown_function(function () use ($pdfRoot) {
    chdir(sys_get_temp_dir());
    @unlink($pdfRoot . '/assets/html2pdf/html2pdf/html2pdf.class.php');
    foreach (array('/assets/html2pdf/html2pdf', '/assets/html2pdf', '/assets', '') as $d) @rmdir($pdfRoot . $d);
});
class P8Template
{
    function title($t) {} function page_icon($i) {}
    function set($k, $v = null) { return $this; }
    function render($view) { echo 'VIEW:' . $view; }
}
class P8PrModel
{
    private function guard() { if (!empty($GLOBALS['scenario']['query_error'])) throw new RuntimeException('PRIVATE SQL'); }
    function get_data($table, $col = '', $val = '') { $this->guard(); return array(); }
    function get_where_in($field, $value, $table) { $this->guard(); return array(); }
    function getpenawaran($id) { $this->guard(); return array(); }
    function getHeaderPenawaran($id) { $this->guard(); return empty($GLOBALS['scenario']['missing']) ? array((object)array('no_penawaran' => 'N1')) : array(); }
    function PrintDetail($id) { $this->guard(); return array(); }
    function cariPurchaserequest($filter = null) { $this->guard(); return array((object)array(), (object)array(), (object)array()); }
    function get_data_category() { $this->guard(); return array(); }
}
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PO_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_order.php';

function runP8($method, $options = array(), $args = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array();
    $class = new ReflectionClass('Purchase_order');
    $ci = $class->newInstanceWithoutConstructor();
    $ci->db = new P8Db; $ci->auth = new P8Auth; $ci->session = new P8Session; $ci->uri = new P8Uri; $ci->load = new P8Load;
    $ci->template = new P8Template; $ci->output = new P8Output; $ci->input = new P8Input;
    if (empty($options['no_bentuk'])) $ci->Bentuk_model = new P8Bentuk;
    $_GET = ($options['get'] ?? array()) + array('loi' => 'Import', 'jumlah' => '1', 'id_suplier' => 'S1', 'id' => '2', 'idpr' => 'A"><b>', 'idmaterial' => 'M1', 'namaterial' => 'N', 'description' => 'D',
        'qty' => '1', 'width' => '2', 'alloyprice' => '3', 'fabcost' => '4', 'ratelme' => 'Hari Ini', 'totalwidth' => '5', 'hargasatuan' => '100', 'panjang' => '6', 'lebar' => '7',
        'diskon' => '0', 'pajak' => '0', 'jumlahharga' => '200', 'note' => 'x\'y', 'dt_idmaterial' => 'M1', 'dt_ratelme' => 'Hari Ini', 'harga' => '1000', 'dt_hargasatuan' => '100', 'dt_qty' => '2', 'dt_width' => '3'); $ci->Pr_model = new P8PrModel; $ci->module_audit_recorder = new Module_audit_recorder;
    $hris = $class->getProperty('hris'); if (PHP_VERSION_ID < 80100) $hris->setAccessible(true); $hris->setValue($ci, new P8Db);
    $level = ob_get_level(); ob_start(); $error = null;
    try { call_user_func_array(array($ci, $method), $args); } catch (Throwable $e) { $error = $e; }
    check(ob_get_level() === $level + 1, $method . ': output buffer left open');
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    if (getenv('P8_DUMP')) return array(null, $out, $error, $ci);
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events));
    $event = $events[0]; check($event['context']['module'] === 'purchase_order' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event), 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }
// Lihat dipanggil lewat AJAX: hanya status HTTP; halaman biasa memakai show_error.
function rejected($ci, $error, $code)
{
    if ($ci->output->status !== null) return $ci->output->status === $code && $error === null;
    return $error instanceof P8Exit && $error->getMessage() === 'show_error:' . $code;
}

// [method, argumen, potongan keluaran, izin]
$v = 'Purchase_Order.View'; $m = 'Purchase_Order.Manage';
$pages = array(
    array('PrintH2', array(), 'PDF:VIEW:print2', $m), array('PrintH3', array('PO1'), 'VIEW:print3', $m),
    array('CariKurs', array(), 'Rp. 15,100.00', $v), array('AddMaterial', array(), "id='trmaterial_2'", $v),
    array('AddMaterial_Direct', array(), '"min_date":"02-Jan-2026"', $v), array('LockMatrial', array(), 'CancelItem(2)', $v),
    array('CariPrice', array(), '9,060', $v), array('CariPPN', array(), '110.00', $v),
    array('HitungHarga', array(), "value='300'", $v), array('UbahImport', array(), "value='Import'", $v),
);
if (getenv('P8_DUMP')) {
    $dump = array();
    foreach ($pages as $p) { $r = runP8($p[0], array(), $p[1]); $dump[$p[0]] = $r[1] . ($r[2] ? ' ERR ' . $r[2]->getMessage() : ''); }
    echo json_encode($dump); exit;
}
$lookups = array('CariKurs', 'AddMaterial', 'AddMaterial_Direct', 'LockMatrial', 'CariPrice', 'CariPPN', 'HitungHarga', 'UbahImport');
$dbless = array('LockMatrial', 'CariPPN', 'HitungHarga', 'UbahImport');
foreach ($pages as $p) {
    list($method, $args, $piece, $permission) = $p;
    list($event, $out, $error) = runP8($method, array(), $args);
    check($error === null, $method . ' error ' . ($error ? $error->getMessage() : ''));
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && strpos($out, $piece) !== false, $method . ' output ' . substr($out, 0, 200));
    check($restricted === array($permission), $method . ' needs ' . $permission . ', got ' . implode(',', $restricted));
    list($event, $denied, $error, $ci) = runP8($method, array('deny' => true), $args);
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P8Denied && $denied === '', $method . ' denied');
    check($ci->db->calls === 0, $method . ' denied: no DB access');
    // Halaman approval PO memakai lookup yang sama: Approval_PO.View cukup untuk lookup, tidak untuk cetak.
    list($event, , $error) = runP8($method, array('only' => 'Approval_PO.View'), $args);
    if (in_array($method, $lookups, true)) check($event['status'] === 1 && $error === null && $restricted === array('Approval_PO.View'), $method . ' allows approval viewer');
    else check($error instanceof P8Denied, $method . ' print stays on Manage');
    if (!in_array($method, $dbless, true)) {
        list($event, $failed, $error) = runP8($method, array('query_error' => true), $args);
        check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $failed === '', $method . ' query failure audited and rethrown');
    }
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list($event, $again, $error) = runP8($method, array($fault => true), $args);
        check($event['status'] === 1 && $again === $out && $error === null, $method . ' survives ' . $fault);
    }
}
list($event) = runP8('AddMaterial_Direct'); check(data($event)['row_count'] === 2, 'AddMaterial_Direct row_count');
list($event) = runP8('AddMaterial'); check(data($event)['row_count'] === 2, 'AddMaterial row_count');
list($event) = runP8('PrintH3', array(), array('PO1')); check(data($event)['id'] === 'PO1', 'PrintH3 carries id');
list($event, $out, $error) = runP8('PrintH2', array('row' => array('tipe' => 'pr depart')));
check($event['status'] === 1 && $error === null && $out === 'PDF:VIEW:print2', 'PrintH2 pr depart branch ' . ($error ? $error->getMessage() : ''));

foreach (array(array('PrintH2', array()), array('PrintH3', array('PO9'))) as $c) {
    list($event, $out, $error, $ci) = runP8($c[0], array('missing' => true), $c[1]);
    check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $out === '' && rejected($ci, $error, 404), $c[0] . ' not found');
}
$bad = "X' OR '1'='1";
foreach (array(array('PrintH2', array(), array('segment' => $bad)), array('PrintH3', array($bad), array()), array('AddMaterial', array(), array('get' => array('id_suplier' => $bad))),
    array('AddMaterial_Direct', array(), array('post' => $bad)), array('CariPrice', array(), array('get' => array('dt_idmaterial' => $bad))),
    array('LockMatrial', array(), array('get' => array('id' => '1);alert(1'))), array('HitungHarga', array(), array('get' => array('id' => "1'>")))) as $c) {
    list($event, $out, $error, $ci) = runP8($c[0], $c[2], $c[1]);
    check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && rejected($ci, $error, 400), $c[0] . ' rejects bad input');
    check($ci->db->calls === 0, $c[0] . ' no SQL');
}
// Nilai request yang dipantulkan ke HTML di-escape.
list(, $out) = runP8('LockMatrial'); check(strpos($out, '<b>') === false && strpos($out, 'A&quot;&gt;&lt;b&gt;') !== false && strpos($out, "x&#039;y") !== false, 'LockMatrial escapes');
list(, $out) = runP8('UbahImport', array('get' => array('loi' => "'><script>"))); check(strpos($out, '<script>') === false, 'UbahImport escapes');
list(, $out) = runP8('HitungHarga', array('get' => array('dt_hargasatuan' => '2'))); check(strpos($out, "value='6'") !== false, 'HitungHarga math unchanged');

echo 'PASS purchase_order batch 3: ' . $cases . " controller/recorder scenarios\n";
