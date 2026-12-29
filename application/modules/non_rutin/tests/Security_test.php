<?php
// Keamanan PR Departemen: izin, kepemilikan, status, SQL paging, reset approval, escaping. Controller dan model asli; DB dan auth fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('DBACC', 'acc');
define('HRIS', 'hris');
chdir(dirname(__DIR__, 4));
$scenario = array(); $cases = 0; $writes = array(); $logs = array();
set_error_handler(function ($s, $m, $f, $l) { if (error_reporting() & $s) throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { $GLOBALS['cases']++; if (!$ok) throw new RuntimeException($message); }
function has_permission($p) { return $GLOBALS['scenario']['admin'] || in_array($p, $GLOBALS['scenario']['perms'], true); }
function html_escape($v) { return empty($v) ? $v : htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
function history($m) { $GLOBALS['logs'][] = $m; }
function base_url($p = '') { return '/' . $p; }
function site_url($p = '') { return '/' . $p; }
class Denied extends RuntimeException {}
function redirect($to) { throw new Denied('redirect ' . $to); }

class Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row() { return $this->rows ? (object)$this->rows[0] : null; }
    function row_array() { return $this->rows ? $this->rows[0] : null; }
    function result() { return array_map(function ($r) { return (object)$r; }, $this->rows); }
    function result_array() { return $this->rows; }
    function num_rows() { return count($this->rows); }
}
class Db
{
    public $sql = array(); private $filter = array(); private $table = null;
    function __call($n, $a) { return $this; }
    function field_exists() { return true; }
    function escape_like_str($v) { return addslashes((string)$v); }
    function from($t) { $this->table = strpos($t, 'departments') === 0 ? 'departments' : $t; return $this; }
    function where_in($k, $v) { $this->filter[$k] = $v; return $this; }
    private function rows($table, $where)
    {
        $rows = $GLOBALS['scenario']['tables'][$table] ?? array();
        return new Result(array_values(array_filter($rows, function ($r) use ($where) {
            foreach ($where as $k => $v) {
                if (!array_key_exists($k, $r)) continue;
                if (is_array($v) ? !in_array($r[$k], $v) : $r[$k] != $v) return false;
            }
            return true;
        })));
    }
    function get_where($table, $where = array()) { return $this->rows($table, $where); }
    function get($table = null) { $table = $table ?: $this->table; $this->table = null; $w = $this->filter; $this->filter = array(); return $table ? $this->rows($table, $w) : new Result(array()); }
    function query($sql) { $this->sql[] = $sql; return new Result($GLOBALS['scenario']['tables']['query'] ?? array(array('maxP' => null))); }
    function trans_status() { return true; }
    function update($t, $d, $w = null) { $GLOBALS['writes'][] = array('update', $t, $d, $w); return true; }
    function update_batch($t, $d) { $GLOBALS['writes'][] = array('update_batch', $t, $d); return true; }
    function insert($t, $d) { $GLOBALS['writes'][] = array('insert', $t, $d); return true; }
    function insert_batch($t, $d) { $GLOBALS['writes'][] = array('insert_batch', $t, $d); return true; }
    function delete($t, $w = null) { $GLOBALS['writes'][] = array('delete', $t, $w); return true; }
}
class Auth
{
    function user_id() { return $GLOBALS['scenario']['user']; }
    function is_admin() { return $GLOBALS['scenario']['admin']; }
    function restrict($p) { if (!has_permission($p)) throw new Denied('restrict ' . $p); }
}
class Input
{
    function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); }
    function get($k) { return $_GET[$k] ?? null; }
}
class Uri { function segment($n) { return $GLOBALS['scenario']['segments'][$n] ?? null; } }
class Template
{
    public $data = array(); public $view = null;
    function set($k, $v = null) { if (is_array($k)) $this->data += $k; else $this->data[$k] = $v; }
    function set_message($m) { $this->data['message'] = $m; }
    function render($v) { $this->view = $v; }
}
class Loader { function model() {} function library() {} function database() { return new Db(); } }
class Admin_Controller
{
    public $db, $auth, $input, $uri, $template, $load, $session, $master_model, $non_rutin_model;
    function __construct()
    {
        $this->db = new Db(); $this->auth = new Auth(); $this->input = new Input(); $this->uri = new Uri();
        $this->template = new Template(); $this->load = new Loader(); $this->session = (object)array('userdata' => array());
        $GLOBALS['ci'] = $this;
        $this->non_rutin_model = new Non_rutin_model();
    }
}
class BF_Model
{
    public $db, $auth;
    public $load; function __construct() { $this->db = $GLOBALS["ci"]->db; $this->auth = $GLOBALS["ci"]->auth; $this->load = $GLOBALS["ci"]->load; }
}
require 'application/modules/non_rutin/models/Non_rutin_model.php';
require 'application/modules/non_rutin/controllers/Non_rutin.php';

function header_row($extra = array())
{
    return $extra + array('no_pengajuan' => 'PLN1', 'created_by' => 10, 'close_pr' => null, 'rejected' => null, 'no_pr' => null,
        'app_1' => null, 'app_2' => null, 'app_3' => null, 'app_1_by' => null, 'app_2_by' => null, 'document' => '["a.pdf"]');
}
function scenario($extra = array(), $header = array(), $tables = array())
{
    $GLOBALS['writes'] = $GLOBALS['logs'] = array();
    $GLOBALS['scenario'] = $extra + array('user' => 10, 'admin' => false, 'perms' => array(), 'segments' => array());
    $GLOBALS['scenario']['tables'] = $tables + array(
        'rutin_non_planning_header' => array(header_row($header)),
        'rutin_non_planning_detail' => array(array('id' => 5, 'no_pengajuan' => 'PLN1')),
    );
    $_POST = $_GET = $_REQUEST = $_FILES = array();
}
function run($method, $post = array())
{
    $_POST = $post;
    $c = new Non_rutin();
    ob_start();
    try { $c->$method(); $denied = null; } catch (Denied $e) { $denied = $e->getMessage(); }
    $out = ob_get_clean();
    return array('denied' => $denied, 'json' => json_decode($out, true), 'out' => $out, 'c' => $c);
}
function refused($r, $label) { check(($r['json']['status'] ?? null) === 0 && !$GLOBALS['writes'], $label . ': harus ditolak tanpa penulisan, dapat ' . $r['out']); }
function accepted($r, $label) { check(($r['json']['status'] ?? null) == 1 && $GLOBALS['writes'], $label . ': harus diterima, dapat ' . $r['out']); }

$item = array('id' => 5, 'nm_barang' => 'A', 'spec' => 's', 'qty' => '1', 'harga' => '10', 'satuan' => '1', 'coa' => '1-1', 'keterangan' => 'k', 'tanggal' => '2026-12-01');
function approve_post($level, $extra = array())
{
    global $item;
    return $extra + array('id' => 'PLN1', 'tanda' => 'Approve', 'approve' => 'approve', 'tingkat_approval' => $level, 'sts_app' => 'Y', 'keterangan_3' => '', 'detail' => array(1 => $item));
}
function save_post($extra = array())
{
    global $item;
    return $extra + array('id' => 'PLN1', 'tanda' => 'Edit', 'approve' => '', 'tingkat_approval' => '', 'keterangan_3' => '', 'tingkat_pr' => '1', 'detail' => array(1 => $item));
}

$MGMT = 'Approval_PR_Depart_Management.View';
$FIN = 'Approval_PR_Department_Finance.View';
$approved_fin = array('app_1_by' => 3, 'app_2_by' => 3);

// ---- approval
scenario(array('user' => 20, 'perms' => array($MGMT)), $approved_fin);
accepted(run('add', approve_post('3')), 'approve management');
function saved_no_pr()
{
    $saved = array();
    foreach ($GLOBALS['writes'] as $w) {
        if ($w[1] === 'rutin_non_planning_header') $saved['header'] = $w[2]['no_pr'];
        if ($w[1] === 'rutin_non_planning_detail') $saved['detail'] = $w[2][1]['no_pr'];
    }
    return $saved;
}
$saved = saved_no_pr();
check(strpos($saved['header'], 'PRN') === 0 && $saved['detail'] === $saved['header'], 'approve management harus memberi nomor PR yang sama di header dan detail');
// Nomor di detail PR yang ditolak akan dipakai ulang PR berikutnya dan mencampur isi keduanya
scenario(array('user' => 20, 'perms' => array($MGMT)), $approved_fin);
accepted(run('add', approve_post('3', array('sts_app' => 'D', 'reason' => 'x'))), 'reject management');
check(saved_no_pr() === array('header' => null, 'detail' => ''), 'reject management tidak boleh menyimpan nomor PR');
scenario(array('user' => 20), $approved_fin);
refused(run('add', approve_post('3')), 'tanpa permission');
foreach (array('4', '', '03', 'finance ') as $level) {
    scenario(array('user' => 20, 'perms' => array($MGMT)), $approved_fin);
    refused(run('add', approve_post($level)), "tingkat '$level'");
}
scenario(array('user' => 10, 'perms' => array($MGMT)), $approved_fin);
refused(run('add', approve_post('3')), 'self-approve management');
scenario(array('user' => 10, 'perms' => array('Approval_PR_Depart_Head.View')));
refused(run('add', approve_post('1')), 'self-approve head');
scenario(array('user' => 20, 'perms' => array($MGMT)));
refused(run('add', approve_post('3')), 'belum disetujui finance');
scenario(array('user' => 20, 'perms' => array($MGMT)), $approved_fin + array('app_3' => 1));
refused(run('add', approve_post('3')), 'approve dua kali');
scenario(array('user' => 20, 'perms' => array($MGMT)), $approved_fin + array('rejected' => 1));
refused(run('add', approve_post('3')), 'sudah ditolak');
scenario(array('user' => 20, 'perms' => array($MGMT)), $approved_fin + array('close_pr' => 1));
refused(run('add', approve_post('3')), 'sudah di-close');
scenario(array('user' => 20, 'perms' => array($MGMT)), $approved_fin);
refused(run('add', approve_post('3', array('detail' => array(1 => array('id' => 99) + $item)))), 'item PR lain');
scenario(array('user' => 20, 'perms' => array($MGMT)), $approved_fin);
refused(run('add', approve_post('3', array('sts_app' => '0'))), 'status kosong');
scenario(array('user' => 20, 'perms' => array($FIN)));
accepted(run('add_finance', approve_post('3')), 'approve finance');
scenario(array('user' => 20, 'perms' => array($MGMT)));
refused(run('add_finance', approve_post('3')), 'finance tanpa permission');
scenario(array('user' => 10, 'perms' => array($FIN)));
refused(run('add_finance', approve_post('3')), 'self-approve finance');
scenario(array('user' => 20, 'perms' => array($FIN)), array('app_1_by' => 3));
refused(run('add_finance', approve_post('3')), 'finance dua kali');
scenario(array('admin' => true));
refused(run('add_finance', save_post()), 'edit lewat add_finance');

// ---- simpan / edit
scenario(array('perms' => array('PR_Departemen.Add')), array('document' => '["a.pdf"]'));
accepted(run('add', save_post(array('existing_docs' => array('a.pdf', '"><script>x</script>')))), 'edit pemilik');
$head = $GLOBALS['writes'][0][2];
check($head['document'] === '["a.pdf"]', 'dokumen palsu harus dibuang: ' . $head['document']);
check($head['sts_app'] === 'N' && $head['no_pr'] === null && $head['app_3_by'] === null && $head['app_1'] === null, 'edit harus mereset approval');
scenario(array('user' => 20, 'perms' => array('PR_Departemen.Add')));
refused(run('add', save_post()), 'edit PR orang lain');
scenario();
refused(run('add', save_post()), 'edit tanpa permission');
scenario();
refused(run('add', save_post(array('id' => ''))), 'buat tanpa permission');
scenario(array('perms' => array('PR_Departemen.Add')));
refused(run('add', save_post(array('id' => 'PLN-TIDAK-ADA'))), 'id tidak ada');
scenario(array('perms' => array('PR_Departemen.Add')), array(), array('tr_pr_detail_kasbon' => array(array('id_detail' => 5))));
refused(run('add', save_post()), 'sudah jadi kasbon');
foreach (array('tr_pr_non_po' => array('no_pr' => 'PRN1', 'jenis_pr' => 'pr departemen'), 'tr_purchase_order' => array('no_pr' => 'PRN1')) as $table => $row) {
    scenario(array('perms' => array('PR_Departemen.Add')), array('no_pr' => 'PRN1'), array($table => array($row)));
    refused(run('add', save_post()), "sudah diproses di $table");
}

// ---- edit_detail
$edit = array('id' => 5) + $item;
scenario(array('perms' => array('PR_Departemen.Manage')), $approved_fin);
accepted(run('edit_detail', $edit), 'edit_detail pemilik');
check($GLOBALS['writes'][1][1] === 'rutin_non_planning_header' && $GLOBALS['writes'][1][2]['app_1_by'] === null, 'edit_detail harus mereset approval');
scenario(array('user' => 20, 'perms' => array('PR_Departemen.Manage')));
refused(run('edit_detail', $edit), 'edit_detail orang lain');
scenario(array('perms' => array('PR_Departemen.Manage')));
refused(run('edit_detail', array('id' => 99) + $item), 'edit_detail item tidak ada');

// ---- close
$close = array('no_pengajuan' => 'PLN1', 'close_pr_reason' => 'x');
scenario(array('perms' => array('PR_Departemen.Delete')));
accepted(run('close_pr', $close), 'close pemilik');
check(count($GLOBALS['logs']) === 1, 'close harus tercatat');
scenario();
refused(run('close_pr', $close), 'close tanpa permission');
scenario(array('user' => 20, 'perms' => array('PR_Departemen.Delete')));
refused(run('close_pr', $close), 'close PR orang lain');
scenario(array('perms' => array('PR_Departemen.Delete')), array('close_pr' => 1));
refused(run('close_pr', $close), 'close dua kali');
scenario();
$r = run('close_pr_modal', $close);
check(strpos($r['out'], 'alert-danger') !== false && $r['c']->template->view === null, 'modal close harus ditolak');

// ---- View / Print
foreach (array('print_pengajuan_non_rutin', 'add', 'add_finance') as $method) {
    scenario(array('user' => 20, 'segments' => array(3 => 'PLN1', 4 => 'view')));
    if ($method === 'print_pengajuan_non_rutin') { ob_start(); }
    $r = run($method);
    check($r['denied'] === 'redirect /' && $r['c']->template->view === null, "$method: orang lain harus ditolak");
}
foreach (array(array('user' => 10), array('user' => 20, 'perms' => array('Closed_PR.View')), array('user' => 20, 'perms' => array('List_Outstanding_PR.View')), array('user' => 20, 'perms' => array('Approval_Non_PO.View'))) as $who) {
    scenario($who + array('segments' => array(3 => 'PLN1', 4 => 'view')), array(), array('query' => array()));
    $r = run('add');
    check($r['denied'] === null && $r['c']->template->view === 'add', 'view harus diizinkan ' . json_encode($who));
}

// ---- halaman dan endpoint daftar
foreach (array('index', 'get_data_non_rutin', 'server_side_non_rutin_approval_head', 'server_side_non_rutin_approval_cost_control', 'server_side_non_rutin_approval_management', 'server_side_non_rutin_approval_finance') as $method) {
    scenario();
    check(strpos((string)run($method)['denied'], 'restrict ') === 0, "$method harus butuh permission");
}
check(!method_exists('Non_rutin', 'search_by_depart') && !method_exists('Non_rutin', 'server_side_non_rutin'), 'endpoint mati harus hilang');

// ---- SQL paging dan XSS daftar approval
$evil = '<img src=x onerror=alert(1)>';
$lists = array(
    'server_side_non_rutin_approval_head' => 'Approval_PR_Depart_Head.View',
    'server_side_non_rutin_approval_cost_control' => 'Approval_PR_Depart_Cost_Control.View',
    'server_side_non_rutin_approval_management' => $MGMT,
    'server_side_non_rutin_approval_finance' => $FIN,
);
foreach ($lists as $method => $perm) {
    scenario(array('user' => 20, 'perms' => array($perm)), array(), array(
        'query' => array(header_row(array('nama' => $evil, 'project_name' => $evil, 'nm_lengkap' => $evil, 'sts_app' => 'N', 'sts_reject1' => null, 'sts_reject2' => null, 'sts_reject3' => null,
            'tingkat_pr' => 1, 'id_dept' => 1, 'created_by' => 10, 'created_date' => '2026-12-01', 'updated_by' => null, 'updated_date' => null, 'tanggal' => null))),
        'rutin_non_planning_detail' => array(array('no_pengajuan' => 'PLN1', 'nm_barang' => $evil, 'spec' => $evil, 'qty' => 1, 'satuan' => 1, 'tanggal' => null, 'keterangan' => $evil, 'created_date' => '2026-12-01')),
        'departments' => array(array('name' => $evil, 'nm_company' => $evil)),
    ));
    $_REQUEST = array('draw' => '1', 'tanda' => 'approval', 'search' => array('value' => "'"), 'start' => '0; DROP', 'length' => '5 UNION SELECT 1',
        'order' => array(array('column' => '9', 'dir' => 'asc,(SELECT SLEEP(5))')));
    $r = run($method);
    $sql = implode("\n", $r['c']->db->sql);
    check($r['denied'] === null && strpos($sql, 'SLEEP') === false && strpos($sql, 'UNION') === false && strpos($sql, 'DROP') === false, "$method: SQL tersusupi");
    check(preg_match('/LIMIT 0 ,5\b/', $sql) === 1, "$method: LIMIT harus integer");
    $cells = implode('', array_map(function ($row) { return implode('', $row); }, $r['json']['data']));
    check(stripos($cells, '<img') === false && stripos($cells, '&lt;IMG') !== false, "$method: output belum di-escape");
}

// ---- view dan PDF tidak mencetak data mentah
foreach (array('add', 'add_finance', 'print_pengajuan_non_rutin') as $view) {
    $src = file_get_contents("application/modules/non_rutin/views/$view.php");
    check(!preg_match("/(?<!html_escape\()strtoupper\(\\\$valx\[/", $src), "$view: detail mentah");
    check(!preg_match('/<\?=\s*\$doc_file;/', $src), "$view: nama dokumen mentah");
}

echo "PASS $cases pemeriksaan\n";
