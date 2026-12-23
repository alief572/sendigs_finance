<?php
// Audit Trail Fase 16: budget_rutin (10), budget_periodik (7), approval_perubahan_budget (5).
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
function simpan_aktifitas() { $GLOBALS['trace'][] = 'legacy'; $GLOBALS['ci']->module_audit_recorder->defer('PRIVATE'); }
function periodik_schedule_text() { return ''; }
class Budget_logic
{
    static function __callStatic($n, $a)
    {
        if ($n === 'summary') return array('act' => 0, 'bln' => 0, 'thn' => 0, 'n' => 0);
        if ($n === 'validate') return $GLOBALS['scenario']['invalid_budget'] ?? null;
        if ($n === 'diff') return isset($GLOBALS['scenario']['no_change']) ? array() : array(array('x' => 1), array('x' => 2));
        if ($n === 'normalize') return array();
        return null;
    }
}
require module_path('budget_rutin/controllers/Budget_rutin.php');
require module_path('budget_rutin/models/Budget_rutin_model.php');
require module_path('budget_periodik/controllers/Budget_periodik.php');
require module_path('approval_perubahan_budget/controllers/Approval_perubahan_budget.php');

class Fake_all { function __call($n, $a) { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); return array(); } }
class Fake_periodik
{
    function GetMasters() { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); return array(); }
    function GetBgs($d = null, $s = null, $no = null) { return $GLOBALS['scenario']['bgs'] ?? array(); }
    function GetPendingBg() { return $GLOBALS['scenario']['pending'] ?? null; }
    function CreateBg() { $GLOBALS['trace'][] = 'createbg'; return array(empty($GLOBALS['scenario']['bg_fail']), 'BG-2612-001', ''); }
    function DecideBg() { $GLOBALS['trace'][] = 'decide'; return array(empty($GLOBALS['scenario']['bg_fail']), 'x', 2, 1); }
    function GetBudgetRutin() { return array((object) array('aktif' => 1, 'tipe' => 'bulan', 'coa' => '6101', 'tanggal' => '1', 'nilai' => 10, 'departement' => 'D1', 'kode_id' => '')); }
    function updatebudget($d) { return $GLOBALS['ci']->db->update('ms_budget', $d); }
}
class Db16 extends Db { function set() { return $this; } }
class Out16 { function set_content_type() { return $this; } }

function rutin($method, $scenario, $post = array(), $args = array())
{
    $scenario += array('method' => 'post', 'tables' => array('budget_rutin_header' => array(array('department' => 1, 'code_budget' => 'BR-00002')), 'warehouse' => array(array('nm_gudang' => '<b>'))));
    return run_endpoint('Budget_rutin', 'budget_rutin', $method, $scenario, $post, $args, function ($c) use ($method) {
        $c->db = new Db16; $c->All_model = new Fake_all;
        $model = new class {
            function GetBudgetRutin() { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); return array(); }
            function find_by($w) { return (object) array('code_budget' => 'BR-00002', 'department' => 1); }
            function get_category_budget_items() { return array(); }
            function get_detail_budget() { return array(); }
            function get_data() { echo '{}'; }
        };
        $c->Budget_rutin_model = $model;
    });
}
function periodik($method, $scenario, $post = array(), $args = array())
{
    $scenario += array('method' => 'post');
    return run_endpoint('Budget_periodik', 'budget_periodik', $method, $scenario, $post, $args, function ($c) {
        $c->All_model = new Fake_all; $c->Budget_periodik_model = new Fake_periodik; $c->output = new Out16;
    });
}
function approval($method, $scenario, $post = array(), $args = array())
{
    $scenario += array('method' => 'post', 'bgs' => array('BG-1' => array('status' => 'pending', 'dept' => 'D1', 'lines' => array(), 'no' => 'BG-1', 'at' => '2026-12-01', 'by' => 'x')));
    return run_endpoint('Approval_perubahan_budget', 'approval_perubahan_budget', $method, $scenario, $post, $args, function ($c) {
        $c->All_model = new Fake_all; $c->Budget_periodik_model = new Fake_periodik; $c->output = new Out16;
    });
}
function perms($p) { return array("$p.View", "$p.Add", "$p.Manage", "$p.Delete"); }
ob_start();
list($RV, $RA, $RM) = perms('Budget_Rutin'); $R = perms('Budget_Rutin');
$save = array('id' => 'BR-00002', 'items' => array(11 => array('kebutuhan_month' => '2', 'price_reference' => '1,500', 'satuan' => '3', 'keterangan' => 'PRIVATE'), 12 => array('kebutuhan_month' => '0', 'price_reference' => '1')));
permission_matrix('rutin', array(
    'index' => array('index', array($RV), array(), array()),
    'get_cost_center' => array('get_cost_center', array($RV, $RA, $RM), array(), array('1')),
    'get_material' => array('get_material', array($RV, $RA, $RM), array(), array('1')),
    'get_satuan' => array('get_satuan', array($RV, $RA, $RM), array(), array('1')),
    'create' => array('create', array($RA), array(), array()),
    'kompilasi' => array('kompilasi', array($RV), array(), array()),
    'edit' => array('edit', array($RM), array(), array('BR-00002')),
    'save_data' => array('save_data', array($RM), $save, array()),
    'download' => array('download_budget_stock', array($RV), array(), array('BR-00002')),
    'get_data' => array('get_data', array($RV), array(), array()),
), $R);
$r = rutin('save_data', array('perms' => $R), $save);
check($r['status'] === 1 && $r['data']['row_count'] === 1 && $trace === array('begin', 'delete:budget_rutin_detail', 'insert_batch:budget_rutin_detail', 'update:budget_rutin_header', 'commit', 'history', 'audit') && $written[1][2][0]['total_price'] === 3000.0, 'simpan rutin: ' . implode(',', $trace));
failure_matrix('rutin', 'rutin', 'save_data', $R, $save, array(), array('budget_rutin_detail', 'budget_rutin_header'));
foreach (array(array(), array('items' => array()), array('items' => 'x'), array('id' => "x' OR 1") + $save, array('items' => array('a' => array('kebutuhan_month' => '1'))), array('items' => array(1 => 'x')), array('items' => array(1 => array('kebutuhan_month' => '-1')))) as $post) {
    $r = rutin('save_data', array('perms' => $R), $post + array('id' => 'BR-00002'));
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'rutin tolak ' . json_encode($post));
}
$r = rutin('save_data', array('perms' => $R, 'tables' => array()), $save);
check($r['data']['reason'] === 'not_found' && !wrote(), 'budget tidak ada');
foreach (array('get_cost_center', 'get_material', 'get_satuan', 'edit', 'download_budget_stock') as $method) {
    $r = rutin($method, array('perms' => $R), array(), array("1' OR 1"));
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input', "$method injeksi");
}
$r = rutin('index', array('perms' => $R, 'read_exception' => true));
check($r['data']['reason'] === 'exception', 'index exception');
// daftar asli di-escape
$GLOBALS['scenario'] = array('perms' => $R, 'tables' => array('warehouse' => array(array('id_warehouse' => 1, 'nm_gudang' => '<img>', 'code_budget' => "BR'x", 'last_update_date' => null))));
$_POST = array('length' => '-1');
$model = (new ReflectionClass('Budget_rutin_model'))->newInstanceWithoutConstructor(); $model->db = new Db16; $model->input = new Input;
ob_start(); $model->get_data(); $out = ob_get_clean();
check(stripos($out, '<img>') === false && strpos($out, "BR'x") === false, 'daftar rutin di-escape: ' . $out);

// ---- periodik ----
list($PV, $PA, $PM) = perms('Pembayaran_Periodik'); $P = perms('Pembayaran_Periodik');
$draft = array('departement' => 'D1', 'rows' => json_encode(array(array('nama' => 'PRIVATE'))));
$x = array('x' => '1');
permission_matrix('periodik', array(
    'index' => array('index', array($PV), array(), array()),
    'get_data' => array('get_data', array($PV), $x, array()),
    'view' => array('view', array($PV), array(), array('D1')),
    'create' => array('create', array($PA), array(), array('D1')),
    'edit' => array('edit', array($PA), array(), array('D1')),
    'save_data' => array('save_data', array($PA), $draft, array()),
    'proses' => array('proses_budget_periodik', array($PM), $x, array()),
), $P);
$r = periodik('save_data', array('perms' => $P), $draft);
check($r['status'] === 1 && $r['data']['no_doc'] === 'BG-2612-001' && $r['data']['row_count'] === 2, 'ajukan: ' . json_encode($r['data']));
foreach (array(array('bg_fail' => true), array('no_change' => true), array('invalid_budget' => 'PRIVATE salah'), array('pending' => array('no' => 'BG-1'))) as $options) {
    $r = periodik('save_data', $options + array('perms' => $P), $draft);
    check($r['status'] === 0 && $r['data']['reason'] === 'rejected', 'ajukan ditolak ' . json_encode($options));
}
$r = periodik('proses_budget_periodik', array('perms' => $P), $x);
check($r['status'] === 1 && $trace === array('begin', 'query_update:ms_budget', 'update:ms_budget', 'commit', 'legacy', 'audit') && $r['data']['row_count'] === 1, 'proses: ' . implode(',', $trace));
failure_matrix('periodik', 'proses', 'proses_budget_periodik', $P, $x, array(), array('ms_budget'));
$r = periodik('proses_budget_periodik', array('perms' => $P, 'method' => 'get'));
check($r['data']['reason'] === 'method_not_allowed' && !wrote(), 'proses GET ditolak');
foreach (array('view', 'create', 'edit') as $method) {
    $r = periodik($method, array('perms' => $P), array(), array("D1' OR 1"));
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input', "periodik $method injeksi");
}

// ---- approval ----
$A = array('Approval_Perubahan_Budget.View', 'Approval_Perubahan_Budget.Manage');
$decide = array('no_bg' => 'BG-1', 'decision' => array(1 => 'A'), 'note' => array(1 => 'PRIVATE'));
permission_matrix('approval', array(
    'index' => array('index', array($A[0]), array(), array()),
    'get_data' => array('get_data', array($A[0]), $x, array()),
    'view' => array('view', array($A[0]), array(), array('BG-1')),
    'proses' => array('proses', array($A[1]), array(), array('BG-1')),
    'save_decision' => array('save_decision', array($A[1]), $decide, array()),
), $A);
$r = approval('save_decision', array('perms' => $A), $decide);
check($r['status'] === 1 && $r['data']['no_doc'] === 'BG-1' && $r['data']['row_count'] === 3 && $trace === array('decide', 'legacy', 'audit'), 'keputusan: ' . implode(',', $trace));
$r = approval('save_decision', array('perms' => $A, 'bg_fail' => true), $decide);
check($r['status'] === 0 && $r['data']['reason'] === 'rejected', 'keputusan ditolak model');
$r = approval('proses', array('perms' => $A, 'bgs' => array()), array(), array('BG-9'));
check($r['status'] === 0 && $r['data']['reason'] === 'not_found' && $r['error'] === 'redirect', 'proses tidak ada');
$r = approval('proses', array('perms' => $A, 'bgs' => array('BG-1' => array('status' => 'done', 'dept' => 'D1'))), array(), array('BG-1'));
check($r['data']['reason'] === 'already_processed', 'proses sudah diputus');
foreach (array(array('view', array(), array("x' OR 1")), array('proses', array(), array('')), array('save_decision', array('no_bg' => "x' OR 1"), array())) as list($method, $post, $args)) {
    $r = approval($method, array('perms' => $A), $post, $args);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !in_array('decide', $trace, true), "approval $method injeksi");
}
ob_end_clean();
echo "PASS budget_rutin, budget_periodik, approval_perubahan_budget Fase16: $cases pemeriksaan\n";
