<?php
// Audit Trail Fase 8 batch 7 (purchase_order, 10 lookup): cari_inven1, get_inven2, get_inven3, get_compotition_new, get_dimensi,
// get_compotition_old, get_dimensi_old, get_compotition, CariLokasi, getDateExp. Controller dan recorder asli; DB, auth, model fixture.
// P8_DUMP=1 mencetak keluaran untuk dibandingkan dengan controller lama.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBCNL', 'cnl');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { if (preg_match('/Undefined variable:? \\$?(nomkurs|expect_tanggal)$|^strtotime\\(\\): Passing null|^(Attempt to read property|Trying to get property) .id_category[12]./', $m)) return true; throw new ErrorException($m, 0, $s, $f, $l); });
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
            'totalweight' => 3, 'qty' => 2, 'harga_beli' => 100, 'tanggal' => '2026-01-02', 'nilai_kurs' => 15250, 'id_category1' => 'C1', 'suplier_location' => 'international', 'id_karyawan' => 'KR1', 'nama_karyawan' => 'PRIVATE', 'name_pic' => 'PRIVATE', 'nilai_dimensi' => '7', 'density' => '8', 'maximum' => 50, 'profit' => '12', 'id_bentuk' => 'B1', 'supname' => 'PRIVATE', 'length' => 2);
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
    private function lookup() { $this->guard(); if (!empty($GLOBALS['scenario']['missing'])) return array(); $row = ($GLOBALS['scenario']['row'] ?? array()) + array('id_category1' => 'C1', 'id_category2' => 'C2', 'nama' => 'PRIVATE', 'id_compotition' => '9', 'name_compotition' => 'PRIVATE', 'id_dimensi' => '4', 'nm_dimensi' => 'PRIVATE'); return array((object)$row, (object)$row); }
    function level_2($v) { return $this->lookup(); }
    function level_3($v) { return $this->lookup(); }
    function compotition($v) { return $this->lookup(); }
    function bentuk($v) { return $this->lookup(); }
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
    $_GET = ($options['get'] ?? array()) + array('loi' => 'Import', 'jumlah' => '1', 'id_suplier' => 'S1', 'id' => '2', 'idpr' => '5', 'dt_width' => '3', 'inventory_1' => '1', 'inventory_2' => '2', 'id_bentuk' => 'B1', 'supplier' => 'S1', 'id_customer' => 'C1', 'id_category3' => 'K1', 'inven1' => 'A1', 'forecast' => '10', 'bottom' => '100', 'komisi' => '10', 'profit' => '5', 'dt_weight' => '4', 'density' => '1', 'thickness' => '1', 'hargatotal' => '1,000', 'diskontotal' => '5', 'taxtotal' => '7', 'idmaterial' => 'M1', 'namaterial' => 'N', 'description' => 'D',
        'qty' => '1', 'width' => '2', 'alloyprice' => '3', 'fabcost' => '4', 'ratelme' => 'Hari Ini', 'totalwidth' => '5', 'hargasatuan' => '100', 'panjang' => '6', 'lebar' => '7',
        'diskon' => '10', 'pajak' => '10', 'jumlahharga' => '200', 'note' => 'x\'y', 'dt_idmaterial' => 'M1', 'dt_ratelme' => 'Hari Ini', 'harga' => '1000', 'dt_hargasatuan' => '100', 'dt_qty' => '2', 'dt_width' => '3'); $ci->Pr_model = new P8PrModel; $ci->module_audit_recorder = new Module_audit_recorder;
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

// method => potongan keluaran
$pages = array(
    'cari_inven1' => "value='C1'", 'get_inven2' => "<option value='C1'", 'get_inven3' => "<option value='C2'", 'get_compotition_new' => "compo[2][id_compotition]",
    'get_dimensi' => "dimens[2][id_dimensi]", 'get_compotition' => "compo[1][id_compotition]", 'CariLokasi' => "<option value='Import' selected>",
    'getDateExp' => '{"minimal":"02-Jan-2026"}',
);
if (getenv('P8_DUMP')) {
    $dump = array();
    foreach ($pages as $method => $piece) { $r = runP8($method); $dump[$method] = $r[1] . ($r[2] ? ' ERR ' . $r[2]->getMessage() : ''); }
    echo json_encode($dump); exit;
}
$shared = array('CariLokasi', 'getDateExp');
// method => parameter $_GET yang disambung ke SQL (getDateExp memakai query builder)
$sql = array('cari_inven1' => 'id_category3', 'get_inven2' => 'inventory_1', 'get_inven3' => 'inventory_2', 'get_compotition_new' => 'inventory_2',
    'get_dimensi' => 'id_bentuk', 'get_compotition' => 'inventory_2', 'CariLokasi' => 'supplier');
foreach ($pages as $method => $piece) {
    list($event, $out, $error) = runP8($method);
    check($error === null, $method . ' error ' . ($error ? $error->getMessage() : ''));
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && strpos($out, $piece) !== false, $method . ' output ' . $out);
    check($restricted === array('Purchase_Order.View'), $method . ' needs Purchase_Order.View, got ' . implode(',', $restricted));
    list($event, $denied, $error, $ci) = runP8($method, array('deny' => true));
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P8Denied && $denied === '', $method . ' denied');
    check($ci->db->calls === 0, $method . ' denied: no DB access');
    foreach (array('Approval_PO.View', 'Closed_PO.View', 'Incoming.View') as $only) {
        list($event, , $error) = runP8($method, array('only' => $only));
        if (in_array($method, $shared, true)) check($event['status'] === 1 && $error === null && $restricted === array($only), $method . ' allows ' . $only);
        else check($error instanceof P8Denied, $method . ' stays on Purchase_Order.View');
    }
    list($event, $failed, $error) = runP8($method, array('query_error' => true));
    check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && $failed === '', $method . ' query failure audited and rethrown');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list($event, $again, $error) = runP8($method, array($fault => true));
        check($event['status'] === 1 && $again === $out && $error === null, $method . ' survives ' . $fault);
    }
    list($event, , $error) = runP8($method, array('missing' => true));
    check($error === null && $event['status'] === 1 && data($event)['row_count'] === 0, $method . ' empty result ' . ($error ? $error->getMessage() : ''));
}
$bad = "X' OR '1'='1";
foreach ($sql as $method => $key) {
    list($event, $out, $error, $ci) = runP8($method, array('get' => array($key => $bad)));
    check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $out === '' && rejected($ci, $error, 400) && $ci->db->calls === 0, $method . ' rejects ' . $key);
}
// Model tidak punya compotition_edit/bentuk_edit: gagal seperti sebelumnya, sekarang tercatat.
foreach (array('get_compotition_old', 'get_dimensi_old') as $method) {
    list($event, $out, $error) = runP8($method);
    check($event['status'] === 0 && data($event)['outcome'] === 'failed' && data($event)['reason'] === 'exception' && $error instanceof Error && $out === '', $method . ' broken method audited');
    check($restricted === array('Purchase_Order.View'), $method . ' permission');
    list($event, , $error) = runP8($method, array('deny' => true));
    check(data($event)['reason'] === 'permission_denied' && $error instanceof P8Denied, $method . ' denied');
    list($event, , $error, $ci) = runP8($method, array('get' => array('inventory_2' => $bad, 'id_bentuk' => $bad)));
    check(data($event)['reason'] === 'invalid_input' && rejected($ci, $error, 400), $method . ' rejects bad input');
}
foreach (array('cari_inven1' => 'id_category1', 'get_inven2' => 'nama', 'get_compotition' => 'name_compotition', 'get_dimensi' => 'nm_dimensi') as $method => $column) {
    list(, $out) = runP8($method, array('row' => array($column => "'><script>")));
    check(strpos($out, '<script>') === false && strpos($out, '&lt;script&gt;') !== false, $method . ' escapes ' . $column);
}

echo 'PASS purchase_order batch 7: ' . $cases . " controller/recorder scenarios\n";
