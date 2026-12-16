<?php
// Keamanan PR Stok: izin, cakupan dokumen, SQL, reset approval, escaping, nilai budget. Controller dan model asli; DB dan auth fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
$scenario = array(); $cases = 0; $writes = array();
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function has_permission($p) { return in_array($p, $GLOBALS['scenario']['perms'], true); }
function html_escape($v) { return is_array($v) ? array_map('html_escape', $v) : (empty($v) ? $v : htmlspecialchars($v, ENT_QUOTES, 'UTF-8')); }
function audit_log($m, $s = null, $c = array()) { return true; }
function history($m, $c = array()) {}
function log_message($l, $m) {}
function get_inventory_lv4() { return array(); }
function getStokMaterial($id) { return array(); }
function generateNoPR() { return 'PR-1'; }
function get_list_satuan() { return array(); }
class Denied extends RuntimeException {}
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
    public $sql = array(); private $from = null; private $filter = array();
    function __call($n, $a) { return $this; }
    function escape($v) { return "'" . addslashes((string)$v) . "'"; }
    function escape_like_str($v) { return addslashes((string)$v); }
    private function rows($table, $where)
    {
        $rows = $GLOBALS['scenario']['tables'][strtok($table, ' ')] ?? array();
        return new Result(array_values(array_filter($rows, function ($r) use ($where) {
            foreach ($where as $k => $v) {
                $k = preg_replace('/^\w+\./', '', trim($k));
                if (!array_key_exists($k, $r)) continue;
                if (is_array($v) ? !in_array($r[$k], $v) : $r[$k] != $v) return false;
            }
            return true;
        })));
    }
    function get_where($table, $where = array()) { $w = $this->filter + $where; $this->filter = array(); return $this->rows($table, $w); }
    function from($t) { $this->from = $t; return $this; }
    function where($k, $v = null) { if (!is_array($k) && $v !== null) $this->filter[$k] = $v; return $this; }
    function where_in($k, $v) { $this->filter[$k] = $v; return $this; }
    function get($t = null) { $t = $t ?: $this->from; $w = $this->filter; $this->filter = array(); $this->from = null; return $this->rows($t, $w); }
    function query($sql)
    {
        $this->sql[] = $sql;
        if (strpos($sql, 'MAX(so_number)') !== false) return new Result(array(array('maxP' => null)));
        return new Result($GLOBALS['scenario']['tables']['query'] ?? array());
    }
    function trans_status() { return true; }
    function trans_complete() { return true; }
    function trans_commit() { return true; }
    private function write($op) { $GLOBALS['writes'][] = $op; $this->filter = array(); return true; }
    function insert($t, $d) { return $this->write(array('insert', $t, $d)); }
    function insert_batch($t, $d) { return $this->write(array('insert_batch', $t, $d)); }
    function update($t, $d, $w = array()) { return $this->write(array('update', $t, $d, $w + $this->filter)); }
    function update_batch($t, $d, $k) { return $this->write(array('update_batch', $t, $d)); }
    function delete($t, $w = array()) { return $this->write(array('delete', $t, $w)); }
}
class Input
{
    function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); }
    function get($k) { return 0; }
    function method() { return $GLOBALS['scenario']['method'] ?? 'post'; }
    function is_ajax_request() { return $GLOBALS['scenario']['ajax'] ?? true; }
}
class Router { function fetch_method() { return $GLOBALS['scenario']['endpoint']; } }
class Uri { function segment($i) { return $i === 3 ? 'C1' : 'request_pr_stok'; } }
class Session { function userdata($k) { return array('username' => 'tester'); } }
class Auth
{
    function user_id() { return 7; }
    function is_admin() { return !empty($GLOBALS['scenario']['admin']); }
    function restrict($p) { if (!has_permission($p)) throw new Denied($p); }
}
class Template { public $rendered = array(); function __call($n, $a) { if ($n === 'render') $this->rendered[] = $a[0]; return $this; } }
class Loader { function __call($n, $a) { if ($n === 'view') $GLOBALS['printed'] = $a[0]; } }
class Model { function __call($n, $a) { if ($n === 'getPRStockHeader') return (object)array('so_number' => $a[0]); if ($n === 'data_side_approval_pr_material') { echo '[]'; return; } return array(); } }
class Admin_Controller
{
    public $db, $input, $router, $uri, $auth, $session, $template, $load, $request_pr_stok_model;
    public function __construct()
    {
        $this->db = new Db; $this->input = new Input; $this->router = new Router; $this->uri = new Uri; $this->auth = new Auth;
        $this->session = new Session; $this->template = new Template; $this->load = new Loader; $this->request_pr_stok_model = new Model;
    }
}
#[\AllowDynamicProperties]
class BF_Model {}
require dirname(__DIR__) . '/controllers/Request_pr_stok.php';
require dirname(__DIR__) . '/models/Request_pr_stok_model.php';

$all = array('PR_Stok.View', 'PR_Stok.Add', 'PR_Stok.Manage', 'PR_Stok.Delete');
function doc($so, $owner, $extra = array()) { return $extra + array('so_number' => $so, 'category' => 'pr stok', 'created_by' => $owner, 'no_pr' => 'NO-' . $so, 'close_pr' => null, 'no_rev' => 0); }
$tables = array(
    'material_planning_base_on_produksi' => array(doc('MINE', 7), doc('OTHER', 8), doc('CLOSED', 7, array('close_pr' => 1)), doc('ORDERED', 7), doc('INPO', 7), array('so_number' => 'MAT', 'category' => 'base on production', 'created_by' => 7, 'no_pr' => 'NO-MAT', 'close_pr' => null, 'no_rev' => 0)),
    'material_planning_base_on_produksi_detail' => array(array('id' => '1', 'so_number' => 'MINE'), array('id' => '2', 'so_number' => 'OTHER'), array('id' => '3', 'so_number' => 'CLOSED'), array('id' => '4', 'so_number' => 'ORDERED'), array('id' => '5', 'so_number' => 'MAT'), array('id' => '6', 'so_number' => 'INPO')),
    'tr_purchase_order' => array(array('no_pr' => 'NO-ORDERED')),
    'tr_pr_detail_kasbon' => array(), 'tr_kasbon' => array(), 'tr_pr_non_po' => array(),
    'dt_trans_po' => array(array('idpr' => '6')),
    'accessories' => array(array('id' => '8', 'konversi' => 1, 'price_ref_use' => 5, 'id_category' => 'C1', 'request' => 4, 'request_pack' => 4, 'tgl_dibutuhkan' => '2026-12-20', 'price_reference' => 5)),
    'budget_rutin_detail' => array(array('price_reference' => 5, 'kebutuhan_month' => 10, 'request' => 4, 'price_ref_use' => 5)),
    'query' => array(array('id' => '8', 'request' => 4, 'price_ref_use' => 5, 'tgl_dibutuhkan' => '2026-12-20')),
);
function run($method, $options = array(), $post = array(), $args = array())
{
    global $scenario, $tables, $cases, $writes;
    $cases++; $writes = array(); $GLOBALS['printed'] = null; $_POST = $post;
    $scenario = $options + array('perms' => array(), 'tables' => $tables, 'endpoint' => $method);
    $c = new Request_pr_stok;
    ob_start(); $error = null;
    try { $c->$method(...$args); } catch (Denied $e) { $error = 'denied'; } catch (Throwable $e) { $error = get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getLine(); }
    $out = ob_get_clean();
    return array($c, json_decode($out, true), $error, $out);
}

// 1. Setiap endpoint butuh izin.
$endpoints = array('data_side_approval_pr_material', 'add', 'add_new', 'server_side_reorder_point', 'server_side_reorder_point_new', 'clear_update_reorder', 'save_reorder_change',
    'save_reorder_all', 'save_reorder_change_date', 'detail_planning', 'edit_planning', 'process_update_all', 'auto_update_rutin', 'PrintH2', 'edit_detail', 'del_detail',
    'refresh_pr_detail', 'add_stok', 'check_inputed_qty_stock', 'close_pr_modal', 'close_pr', 'hitung_budget', 'hitung_pengajuan');
foreach ($endpoints as $m) {
    list(, , $e) = run($m, array(), array('so_number' => 'MINE', 'id' => '1'), in_array($m, array('clear_update_reorder', 'detail_planning', 'edit_planning', 'PrintH2')) ? array('MINE') : array());
    check($e === 'denied' && $writes === array(), "$m without permission: " . $e);
}
// 2. Penulis per dokumen: milik orang lain dan bukan PR Stok ditolak; alur sah menulis.
$writers = array(
    'edit_detail' => function ($so, $id) { return array('id' => $id, 'qty' => '3', 'notes' => 'n'); },
    'del_detail' => function ($so, $id) { return array('id' => $id); },
    'add_stok' => function ($so, $id) { return array('so_number' => $so, 'id' => '8', 'qty' => '3', 'notes' => 'n'); },
    'process_update_all' => function ($so, $id) { return array('so_number' => $so, 'detail' => array(array('id' => $id, 'qty' => '1,000')), 'tgl_dibutuhkan' => '2026-12-20', 'tingkat_pr' => '1', 'keterangan_1' => '', 'keterangan_2' => '', 'keterangan_3' => ''); },
    'close_pr' => function ($so, $id) { return array('so_number' => $so, 'close_pr_reason' => 'x'); },
);
$items = array('MINE' => '1', 'OTHER' => '2', 'CLOSED' => '3', 'ORDERED' => '4', 'MAT' => '5', 'INPO' => '6');
foreach ($writers as $m => $post) {
    foreach (array('OTHER', 'MAT') as $so) {
        list(, $json, $e) = run($m, array('perms' => $all), $post($so, $items[$so]));
        check($e === null && $json['status'] === 0 && $writes === array(), "$m rejects document $so " . $e);
    }
    list(, $json, $e) = run($m, array('perms' => $all), $post('MINE', '1'));
    check($e === null && $json['status'] === 1 && $writes, "$m own document works " . $e);
    list(, $json, $e) = run($m, array('perms' => $all, 'admin' => true), $post('OTHER', '2'));
    check($e === null && $json['status'] === 1 && $writes, "$m admin works " . $e);
}
// 3. Item berubah: approval direset; PR tertutup atau sudah diproses tidak bisa diubah.
foreach (array('edit_detail', 'del_detail', 'add_stok', 'process_update_all') as $m) {
    run($m, array('perms' => $all), $writers[$m]('MINE', '1'));
    $header = $detail = null;
    foreach ($writes as $w) {
        if ($w[0] === 'update' && $w[1] === 'material_planning_base_on_produksi') $header = $w;
        if ($w[0] === 'update' && $w[1] === 'material_planning_base_on_produksi_detail' && array_key_exists('status_app', $w[2])) $detail = $w;
    }
    check($header && array_key_exists('app_3', $header[2]) && $header[2]['app_3'] === null && $header[2]['app_post'] === null && $header[3]['so_number'] === 'MINE', "$m resets header approval");
    check($detail && $detail[2]['status_app'] === 'N' && $detail[3]['so_number'] === 'MINE', "$m resets item approval");
    foreach (array('CLOSED', 'ORDERED', 'INPO') as $so) {
        list(, $json, $e) = run($m, array('perms' => $all), $writers[$m]($so, $items[$so]));
        check($e === null && $json['status'] === 0 && $writes === array(), "$m locked $so " . $e);
    }
}
list(, $json) = run('process_update_all', array('perms' => $all), array('detail' => array(array('id' => '2', 'qty' => '1'))) + $writers['process_update_all']('MINE', '1'));
check($json['status'] === 0 && $writes === array(), 'foreign item id rejected');
list(, $json) = run('edit_detail', array('perms' => $all), array('id' => '1', 'qty' => 'abc', 'notes' => ''));
check($json['status'] === 0 && $writes === array(), 'non numeric qty rejected');
// 4. Pembaca dokumen: pemilik, admin, atau pemegang izin approval/penampil.
foreach (array('detail_planning', 'PrintH2') as $m) {
    foreach (array(array('MINE', array('PR_Stok.View'), true), array('OTHER', array('PR_Stok.View'), false), array('MAT', array('PR_Stok.View'), false),
        array('OTHER', array('Approval_PR_Stok_Head.View'), true), array('OTHER', array('Approval_Non_PO.View'), true), array('OTHER', array('Closed_PR.View'), true)) as $case) {
        list($c, , $e) = run($m, array('perms' => $case[1]), array(), array($case[0]));
        $shown = $m === 'PrintH2' ? $GLOBALS['printed'] === 'Print' : $c->template->rendered === array('detail_planning');
        check($e === null && $shown === $case[2], "$m {$case[0]} with {$case[1][0]} " . $e);
    }
}
// 5. Endpoint pengubah massal hanya POST AJAX.
foreach (array('clear_update_reorder' => array('C1'), 'auto_update_rutin' => array()) as $m => $args) {
    foreach (array(array('method' => 'get'), array('ajax' => false)) as $bad) {
        list(, $json, $e) = run($m, $bad + array('perms' => $all), array(), $args);
        check($e === null && $json['status'] === 0 && $writes === array(), "$m needs POST AJAX");
    }
}
// 6. Nilai budget dihitung server; input browser diabaikan.
$submit = array('category' => "C1' OR '1", 'tingkat_pr' => '2', 'nilai_budget' => '999999', 'nilai_pengajuan' => '1');
list($c, $json, $e) = run('save_reorder_all', array('perms' => $all), array('category' => 'C1') + $submit);
check($e === null && $json['status'] === 1 && $writes[0][2]['nilai_budget'] == 50 && $writes[0][2]['nilai_pengajuan'] == 20, 'server computes budget ' . $e . json_encode($writes[0][2] ?? null));
list($c) = run('save_reorder_all', array('perms' => $all), $submit);
check(strpos(implode(' ', $c->db->sql), "C1' OR") === false, 'category escaped in save_reorder_all');
list(, $json) = run('save_reorder_all', array('perms' => $all), array('tingkat_pr' => '9', 'category' => 'C1') + $submit);
check($json['status'] === 0 && $writes === array(), 'tingkat_pr validated');
list(, $json, $e) = run('save_reorder_all', array('perms' => $all), array('category' => 'C1'));
check($e === null && $json['status'] === 1 && $writes[0][2]['tingkat_pr'] === null, 'old add page (category only) still submits ' . $e);
// 7. SQL di model: input tidak pernah masuk mentah.
$scenario = array('perms' => $all, 'tables' => array());
$model = (new ReflectionClass('Request_pr_stok_model'))->newInstanceWithoutConstructor();
$bad = "1' OR '1";
foreach (array('query_data_json_reorder_point' => array($bad), 'query_data_json_reorder_point_new' => array($bad), 'get_query_approval_pr_material' => array('0', '0')) as $m => $head) {
    $model->db = new Db; $cases++;
    $model->$m(...array_merge($head, array('', '9 UNION', 'asc; DROP', '0 UNION SELECT', '10; DROP')));
    $sql = implode(' ', $model->db->sql);
    check(strpos($sql, "1' OR '1") === false && stripos($sql, 'DROP') === false && stripos($sql, 'UNION') === false, "$m keeps input out of SQL");
}
// 8. Keluaran di-escape.
$tables['material_planning_base_on_produksi_detail'] = array(array('id' => '1', 'so_number' => 'MINE', 'id_material' => 'm', 'stock_free' => 0, 'use_stock' => 0, 'propose_purchase' => 2,
    'status_app' => 'N', 'note' => "'><script>x</script>", 'nm_material' => '<b>n</b>', 'min_stok' => 0, 'max_stok' => 0));
list(, , $e, $out) = run('refresh_pr_detail', array('perms' => $all), array('so_number' => 'MINE'));
check($e === null && strpos($out, '<script>') === false && strpos($out, '<b>n</b>') === false && strpos($out, '&lt;script&gt;') !== false, 'refresh_pr_detail escapes ' . $e);

echo "PASS request_pr_stok security: $cases scenarios\n";
