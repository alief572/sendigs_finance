<?php
// Audit Trail Fase 7 batch 2 (purchase_request, 10 endpoint): PrintHeader1, PrintHeader, PrintH2, viewPenawaran, viewBentuk,
// addPenawaran, index_approval, AddMaterial, CariBentuk, CariIdBentuk. Controller dan recorder asli; DB, auth, template,
// Pr_model dan HTML2PDF adalah fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBACC', 'acc');
$events = array(); $scenario = array(); $ci = null; $cases = 0; $restricted = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) {}
function has_permission($permission) { $d = $GLOBALS['scenario']['deny'] ?? null; return !$d || ($d !== true && $d !== $permission); }
function base_url($path = '') { return '/' . $path; }
function show_error($message, $status = 500) { throw new P7Exit('show_error:' . $status); }
function audit_log($message, $status = null, $context = array())
{
    global $events, $scenario, $ci;
    $events[] = array('message' => $message, 'status' => $status, 'context' => $context, 'calls' => $ci->db->calls);
    if (!empty($scenario['writer_exception'])) throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
#[\AllowDynamicProperties]
class Admin_Controller {} #[\AllowDynamicProperties]
class P7Denied extends RuntimeException {}
class P7Exit extends RuntimeException {}
class P7Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function row_array() { return $this->rows[0] ?? array(); }
}
class P7Db
{
    public $calls = array(); public $binds = array();
    function __call($name, $args) { return $this; }
    private function rows()
    {
        global $scenario;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        if (!empty($scenario['missing'])) return array();
        return array(array('so_number' => 'SO1', 'no_pr' => 'PR1', 'nm_customer' => 'PRIVATE', 'id' => 1, 'code_lv4' => 'M1', 'nama' => 'Mat<script>x</script>',
            'id_bentuk' => 7, 'nm_bentuk' => '<i>Bentuk</i>'), array('so_number' => 'SO2', 'no_pr' => 'PR2', 'nm_customer' => 'PRIVATE', 'id' => 2, 'code_lv4' => 'M2', 'nama' => 'Mat2',
            'id_bentuk' => 8, 'nm_bentuk' => 'B2'));
    }
    function query($sql, $binds = false)
    {
        $this->calls[] = is_array($binds) ? 'query:bound' : (strpos($sql, "OR '1'='1") !== false ? 'query:injected' : 'query:static');
        if (is_array($binds)) $this->binds[] = $binds;
        return new P7Result($this->rows());
    }
    function get($table = null) { return new P7Result($this->rows()); }
    function get_where($table, $where = array()) { $this->binds[] = $where; return new P7Result($this->rows()); }
}
class P7Auth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new P7Denied('Denied'); } }
class P7Session { function userdata($key) { return array('username' => 'tester'); } }
class P7Uri { function segment($n) { return $GLOBALS['scenario']['segment'] ?? 'PR1'; } }
class P7Input { function post($key = null) { return $GLOBALS['scenario']['post'][$key] ?? 'B1'; } }
class P7Output { public $status = 200; function set_status_header($code) { $this->status = $code; return $this; } }
class P7Load { function library($name, $config = null) {} function helper($name) {} function model($name) {} function view($v, $d = array()) { echo 'VIEW:' . $v; } }
class P7Template
{
    function title($t) {} function page_icon($i) {}
    function set($k, $v = null) { return $this; }
    function render($view) { echo 'VIEW:' . $view; }
}
class P7PrModel
{
    private function guard() { if (!empty($GLOBALS['scenario']['query_error'])) throw new RuntimeException('PRIVATE SQL'); }
    private function rows() { return empty($GLOBALS['scenario']['missing']) ? array((object)array('no_penawaran' => 'N1')) : array(); }
    function get_data($table, $col = '', $val = '') { $this->guard(); return $this->rows(); }
    function getHeaderPenawaran($id) { $this->guard(); return $this->rows(); }
    function PrintDetail($id) { $this->guard(); return array(); }
    function get_data_category() { $this->guard(); return array(); }
}
class P7BentukModel { function getDimensi($id) { if (!empty($GLOBALS['scenario']['query_error'])) throw new RuntimeException('PRIVATE SQL'); return array(); } }

// HTML2PDF palsu di path relatif yang dipakai controller ('./assets/html2pdf/...').
$tmp = sys_get_temp_dir() . '/p7b2_' . getmypid();
@mkdir($tmp . '/assets/html2pdf/html2pdf', 0777, true);
file_put_contents($tmp . '/assets/html2pdf/html2pdf/html2pdf.class.php', '<?php class HTML2PDF { public $pdf; function __construct() { $this->pdf = new class { function SetDisplayMode($m) {} }; }
 function WriteHTML($h) { $GLOBALS["pdf_html"] = $h; } function Output($n, $m) { echo "PDF:" . $n . ":" . $m; } }');
$cwd = getcwd(); chdir($tmp);
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PR_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_request.php';

function runP7($method, $options = array(), $args = array(), $get = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array(); $_GET = $get; $GLOBALS['pdf_html'] = null;
    $ci = (new ReflectionClass('Purchase_request'))->newInstanceWithoutConstructor();
    $ci->db = new P7Db; $ci->auth = new P7Auth; $ci->session = new P7Session; $ci->uri = new P7Uri; $ci->load = new P7Load; $ci->input = new P7Input;
    $ci->output = new P7Output; $ci->template = new P7Template; $ci->Pr_model = new P7PrModel; $ci->module_audit_recorder = new Module_audit_recorder;
    if (!empty($options['bentuk_model'])) $ci->Bentuk_model = new P7BentukModel;
    ob_start(); $level = ob_get_level(); $error = null;
    try { call_user_func_array(array($ci, $method), $args); } catch (Throwable $e) { $error = $e; }
    check(ob_get_level() === $level, $method . ': output buffer level must be balanced');
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events));
    $event = $events[0]; check($event['context']['module'] === 'purchase_request' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event), 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }

// 1. Halaman/cetak: [method, argumen, izin, keluaran sukses].
$pages = array(
    array('viewPenawaran', array('7'), 'List_Outstanding_PR.View', 'VIEW:viewPenawaran'),
    array('addPenawaran', array('N1'), 'List_Outstanding_PR.View', 'VIEW:AddPenawaran'),
    array('index_approval', array(), 'List_Outstanding_PR.View', 'VIEW:index_approval'),
    array('PrintHeader1', array('N1'), 'List_Outstanding_PR.Manage', 'VIEW:PrintHeader'),
    array('PrintHeader', array('N1'), 'List_Outstanding_PR.Manage', 'PDF:Penawaran.pdf:I'),
    array('PrintH2', array(), 'List_Outstanding_PR.View', 'PDF:Purchase Request.pdf:I'),
);
foreach ($pages as $p) {
    list($method, $args, $permission, $expected) = $p;
    list($event, $out, $error) = runP7($method, array(), $args);
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && $out === $expected && $error === null, $method . ' ok: ' . $out . ' / ' . ($error ? $error->getMessage() : ''));
    list($event, $out, $error, $ci) = runP7($method, array('deny' => true), $args);
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P7Denied && $ci->db->calls === array(), $method . ' denied before any query');
    check($restricted === array($permission), $method . ' needs ' . $permission . ', got ' . implode(',', $restricted));
    list($event, $out, $error) = runP7($method, array('query_error' => true), $args);
    check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null && strpos($out, 'PDF:') === false, $method . ' query failure audited and rethrown');
    foreach (array('writer_failure', 'writer_exception') as $fault) {
        list($event, $out, $error) = runP7($method, array($fault => true), $args);
        check($event['status'] === 1 && $out === $expected && $error === null, $method . ' survives ' . $fault);
    }
}
list($event) = runP7('index_approval'); check(data($event)['row_count'] === 2, 'index_approval row_count');
// Cetak dengan data tidak ada: 404 setelah event, tanpa PDF kosong.
foreach (array(array('PrintHeader1', array('NX')), array('PrintHeader', array('NX')), array('PrintH2', array())) as $c) {
    list($event, $out, $error) = runP7($c[0], array('missing' => true), $c[1]);
    check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $error instanceof P7Exit && $error->getMessage() === 'show_error:404' && strpos($out, 'PDF:') === false, $c[0] . ' missing data');
}
list($event, $out, , $ci) = runP7('PrintH2', array('segment' => "X' OR '1'='1"));
check(!in_array('query:injected', $ci->db->calls, true) && $ci->db->binds[0] === array("X' OR '1'='1") && $ci->db->binds[1] === array("X' OR '1'='1"), 'PrintH2 binds the id in both queries');
list($event, , , $ci) = runP7('PrintH2', array('segment' => 'SO9')); check(data($event)['id'] === 'SO9', 'PrintH2 audit carries id');

// 2. viewBentuk: Bentuk_model tidak ada di repo, endpoint selalu gagal; kegagalan dicatat dan diteruskan.
list($event, $out, $error) = runP7('viewBentuk', array(), array('B1'));
check($event['status'] === 0 && in_array(data($event)['reason'], array('exception', 'query_failed'), true) && $error !== null && $out === '', 'viewBentuk without Bentuk_model fails and is audited');
list($event, $out, $error, $ci) = runP7('viewBentuk', array('bentuk_model' => true), array('B1')); check($event['status'] === 1 && $out === 'VIEW:view_bentuk' && $error === null, 'viewBentuk with model');
list($event, , $error) = runP7('viewBentuk', array('deny' => true, 'bentuk_model' => true), array('B1')); check($event['status'] === 0 && $error instanceof P7Denied && $restricted === array('List_Outstanding_PR.View'), 'viewBentuk denied');
list($event, , $error) = runP7('viewBentuk', array('query_error' => true, 'bentuk_model' => true), array('B1')); check($event['status'] === 0 && data($event)['reason'] === 'query_failed', 'viewBentuk query failure');

// 3. Lookup AJAX (GET): izin View, input divalidasi, status HTTP tanpa body bila ditolak.
$ajax = array(
    array('AddMaterial', array('jumlah' => '2'), array('jumlah' => 'abc'), array('jumlah' => '')),
    array('CariBentuk', array('idmaterial' => 'C3-1', 'id' => '4'), array('idmaterial' => 'C3-1', 'id' => '4"><script>'), array('idmaterial' => '', 'id' => '4')),
    array('CariIdBentuk', array('idmaterial' => 'C3-1', 'id' => '4'), array('idmaterial' => 'C3-1', 'id' => 'x'), array('idmaterial' => array('a'), 'id' => '4')),
);
foreach ($ajax as $a) {
    list($method, $good, $bad1, $bad2) = $a;
    list($event, $out, $error, $ci) = runP7($method, array(), array(), $good);
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && $out !== '' && $error === null && $ci->output->status === 200, $method . ' ok');
    list($event, $out, $error, $ci) = runP7($method, array('deny' => true), array(), $good);
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P7Denied && $out === '' && $ci->db->calls === array(), $method . ' denied');
    check($restricted === array('List_Outstanding_PR.View'), $method . ' needs View');
    list($event, $out, $error) = runP7($method, array('query_error' => true), array(), $good); check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, $method . ' query failure');
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runP7($method, array($fault => true), array(), $good); check($event['status'] === 1 && $out !== '' && $error === null, $method . ' survives ' . $fault); }
    foreach (array($bad1, $bad2) as $bad) {
        list($event, $out, $error, $ci) = runP7($method, array(), array(), $bad);
        check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $out === '' && $error === null && $ci->output->status === 400 && $ci->db->calls === array(), $method . ' invalid input: ' . json_encode($bad));
    }
}
foreach (array('CariBentuk', 'CariIdBentuk') as $method) {
    list($event, $out, $error, $ci) = runP7($method, array('missing' => true), array(), array('idmaterial' => 'NOPE', 'id' => '4'));
    check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $out === '' && $ci->output->status === 404 && $error === null, $method . ' unknown category is a 404 without body');
    list($event, , , $ci) = runP7($method, array(), array(), array('idmaterial' => "1' OR '1'='1", 'id' => '4'));
    check(!in_array('query:injected', $ci->db->calls, true) && $ci->db->binds[0] === array("1' OR '1'='1"), $method . ' binds idmaterial');
}
list(, $out) = runP7('CariBentuk', array(), array(), array('idmaterial' => 'C3-1', 'id' => '4'));
check(strpos($out, '<i>') === false && strpos($out, '&lt;i&gt;Bentuk&lt;/i&gt;') !== false && strpos($out, "id='dt_bentuk_4'") !== false, 'CariBentuk escapes the shape name and keeps the markup');
list(, $out) = runP7('AddMaterial', array(), array(), array('jumlah' => '2'));
check(strpos($out, "id='tr_3'") !== false && strpos($out, '<script>') === false && strpos($out, 'Mat&lt;script&gt;x&lt;/script&gt;') !== false && strpos($out, "value='M1'") !== false, 'AddMaterial row number and escaped material names');
list($event) = runP7('AddMaterial', array(), array(), array('jumlah' => '2')); check(data($event)['row_count'] === 2, 'AddMaterial reports material count');

chdir($cwd);
echo 'PASS purchase_request batch 2: ' . $cases . " controller/recorder scenarios\n";
