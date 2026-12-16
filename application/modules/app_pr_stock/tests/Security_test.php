<?php
// Keamanan approval PR Stok: izin per level, dokumen/item harus sah. Controller asli; DB dan auth fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
$scenario = array(); $cases = 0;
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function has_permission($p) { return in_array($p, $GLOBALS['scenario']['perms'], true); }
function history($m) {}
function get_inventory_lv4() { return array(); }
function getStokMaterial($id) { return array(); }
class Denied extends RuntimeException {}
class NotFound extends RuntimeException {}
function show_error($m, $code = 500) { throw new NotFound((string)$code); }
class Result
{
    private $rows; function __construct($rows) { $this->rows = $rows; }
    function row() { return $this->rows ? (object)$this->rows[0] : null; }
    function result_array() { return $this->rows; }
}
class Db
{
    public $writes = array();
    function __call($n, $a) { return $this; }
    function get_where($table, $where = array())
    {
        $rows = $GLOBALS['scenario']['tables'][strtok($table, ' ')] ?? array();
        return new Result(array_values(array_filter($rows, function ($r) use ($where) {
            foreach ($where as $k => $v) { $k = preg_replace('/^\w+\./', '', $k); if (($r[$k] ?? null) != $v) return false; }
            return true;
        })));
    }
    function trans_status() { return true; }
    function update($table, $data, $where = array()) { $this->writes[] = array('update', $table, $data, $where); return true; }
    function update_batch($table, $data, $key) { $this->writes[] = array('update_batch', $table, $data); return 1; }
}
class Auth { function user_id() { return 7; } function restrict($p) { if (!has_permission($p)) throw new Denied($p); } }
class Input { function post($k = null) { return $k === null ? $_POST : ($_POST[$k] ?? null); } }
class Uri { function segment($i) { return $GLOBALS['scenario']['tingkat'] ?? '1'; } }
class Session { function userdata($k) { return array(); } }
class Template { public $rendered = array(); function __call($n, $a) { if ($n === 'render') $this->rendered[] = $a[0]; return $this; } }
class Output { public $status = null; function set_status_header($c) { $this->status = $c; return $this; } }
class Model { function ttl_pengajuan_pr($s) { return (object)array('ttl_pr' => 1); } function data_side_approval_pr_material() { echo '[]'; } }
#[\AllowDynamicProperties]
class Admin_Controller {}
require dirname(__DIR__) . '/controllers/App_pr_stock.php';

const HEAD = 'Approval_PR_Stok_Head.View';
const CC = 'Approval_PR_Stock_Cost_Control.View';
const MGT = 'Approval_PR_Stock_Management.View';
$tables = array(
    'material_planning_base_on_produksi' => array(array('so_number' => 'P1', 'category' => 'pr stok'), array('so_number' => 'M1', 'category' => 'base on production')),
    'material_planning_base_on_produksi_detail' => array(array('id' => '11', 'so_number' => 'P1'), array('id' => '99', 'so_number' => 'M1')),
);
function run($method, $perms, $post = array(), $args = array(), $tingkat = '1')
{
    global $scenario, $tables, $cases;
    $cases++; $scenario = array('perms' => $perms, 'tables' => $tables, 'tingkat' => $tingkat); $_POST = $post;
    $c = (new ReflectionClass('App_pr_stock'))->newInstanceWithoutConstructor();
    $c->db = new Db; $c->auth = new Auth; $c->input = new Input; $c->uri = new Uri; $c->session = new Session;
    $c->template = new Template; $c->output = new Output; $c->app_pr_stock_model = new Model;
    ob_start(); $error = null;
    try { $c->$method(...$args); } catch (Denied $e) { $error = 'denied'; } catch (NotFound $e) { $error = $e->getMessage(); } catch (Throwable $e) { $error = get_class($e) . ': ' . $e->getMessage(); }
    return array($c, json_decode(ob_get_clean(), true), $error);
}

$all = array('so_number' => 'P1', 'tingkat_approval' => '1', 'keterangan_1' => 'ok', 'check' => array('11' => '11'), 'reject_reason' => 'no', 'keterangan_2' => '', 'keterangan_3' => '');
// Tanpa izin level: tidak ada tulis.
foreach (array('process_approval_all', 'process_reject_all') as $m) {
    foreach (array('1' => HEAD, '2' => CC, '3' => MGT) as $level => $perm) {
        $post = array('tingkat_approval' => (string)$level) + $all;
        list($c, , $e) = run($m, array(), $post);
        check($e === 'denied' && $c->db->writes === array(), "$m level $level without permission: " . $e);
        $others = array_values(array_diff(array(HEAD, CC, MGT), array($perm)));
        list($c, , $e) = run($m, $others, $post);
        check($e === 'denied' && $c->db->writes === array(), "$m level $level with other levels only");
        list($c, $json, $e) = run($m, array($perm), $post);
        check($e === null && $json['status'] === 1 && $c->db->writes, "$m level $level allowed " . $e);
        check($c->db->writes[0][3] === array('so_number' => 'P1'), "$m writes the requested document");
    }
    foreach (array(array('tingkat_approval' => '4'), array('tingkat_approval' => "1_by` = 1, `x"), array('so_number' => 'M1'), array('so_number' => 'NOPE')) as $bad) {
        list($c, $json) = run($m, array(HEAD, CC, MGT), $bad + $all);
        check($json['status'] === 0 && $c->db->writes === array(), "$m rejects " . json_encode($bad));
    }
}
list($c, $json) = run('process_approval_all', array(MGT), array('tingkat_approval' => '3', 'check' => array('99' => '99')) + $all);
check($json['status'] === 0 && $c->db->writes === array(), 'item of another document rejected');
$satuan = array('id' => '11', 'action' => 'approve', 'so_number' => 'P1', 'pr_rev' => '2');
list($c, , $e) = run('process_approval_satuan', array(HEAD, CC), $satuan);
check($e === 'denied' && $c->db->writes === array(), 'satuan needs management');
list($c, $json) = run('process_approval_satuan', array(MGT), $satuan);
check($json['status'] === 1 && count($c->db->writes) === 1, 'satuan allowed');
list($c, $json) = run('process_approval_satuan', array(MGT), array('id' => '99') + $satuan);
check($json['status'] === 0 && $c->db->writes === array(), 'satuan foreign item rejected');
$planning = array('so_number' => 'P1', 'tgl_dibutuhkan' => '2026-12-20', 'detail' => array(array('id' => '11', 'use_stock' => '0', 'propose' => '1', 'stock_free' => '0', 'min_stok' => '0', 'max_stok' => '0')));
list($c, , $e) = run('approval_planning', array('PR_Stok.View'), $planning, array('P1'));
check($e === 'denied' && $c->db->writes === array(), 'planning save needs approver');
list($c, , $e) = run('approval_planning', array(HEAD), array(), array('P1'), '3');
check($e === 'denied' && $c->template->rendered === array(), 'level 3 page needs management');
list($c, , $e) = run('approval_planning', array(HEAD), array(), array('M1'), '1');
check($e === '404' && $c->template->rendered === array(), 'non PR Stok document hidden');
foreach (array('detail_planning') as $m) {
    list($c, , $e) = run($m, array(), array(), array('P1'));
    check($e === 'denied' && $c->template->rendered === array(), "$m needs approver");
}
echo "PASS app_pr_stock security: $cases scenarios\n";
