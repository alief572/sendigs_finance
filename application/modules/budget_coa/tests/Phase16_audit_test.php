<?php
// Audit Trail Fase 16: budget_coa (24) dan controller lama budget_coa/budget yang dimatikan (7).
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
function simpan_aktifitas() { $GLOBALS['trace'][] = 'legacy'; $GLOBALS['ci']->module_audit_recorder->defer('PRIVATE'); }
require module_path('budget_coa/controllers/Budget_coa.php');
require module_path('budget_coa/controllers/Budget.php');

class Fake_budget
{
    private function read() { if (!empty($GLOBALS['scenario']['read_exception'])) throw new RuntimeException('PRIVATE'); }
    function GetBudget() { $this->read(); return $GLOBALS['scenario']['budget'] ?? array((object) array('id' => 1)); }
    function GetCoa() { return array(); }
    function GetListBudgetDept() { $this->read(); return array(); }
    function GetBudgetCategory() { return $GLOBALS['scenario']['category'] ?? array((object) array('id' => 1)); }
    function SearchBudget() { $this->read(); return false; }
    function insert($d) { return $GLOBALS['ci']->db->insert('ms_budget', $d); }
    function update_batch($d, $k) { return $GLOBALS['ci']->db->update('ms_budget', $d[0]); }
}
class Fake_all { function __call($n, $a) { return array(); } }
class Db16 extends Db { function last_query() { return 'SQL'; } }
class Mpdf16 { function AddPage() {} function WriteHTML() {} function Output() { echo 'PDF'; } }

function run($method, $scenario, $post = array(), $args = array())
{
    $umum = array('id' => 1, 'jenis' => 'FIX COST TAHUNAN', 'nilai' => 120, 'variabel_coa' => '');
    for ($i = 1; $i <= 12; $i++) $umum['bulan_' . $i] = 0;
    $scenario += array('method' => 'post', 'tables' => array('ms_budget' => array(array('tahun' => 2026))), 'queries' => array("tahun=? order by" => array($umum)));
    $_GET = $scenario['get'] ?? array();
    return run_endpoint('Budget_coa', 'budget_coa', $method, $scenario, $post, $args, function ($c) use ($scenario) {
        $c->db = new Db16; $c->Budget_coa_model = new Fake_budget; $c->All_model = new Fake_all;
        foreach (array('listtahun' => array(), 'datakategori' => array()) as $k => $v) $c->$k = $v;
        if (empty($scenario['as_production'])) $c->mpdf = new Mpdf16;
    });
}
$V = 'Budget.View'; $A = 'Budget.Add'; $M = 'Budget.Manage'; $D = 'Budget.Delete';
$all = array($V, $A, $M, $D);
$x = array('x' => '1');
$yearly = array('type' => 'add', 'tahun' => '2026', 'coa' => array('6101', '6102'), 'id' => array(), 'info' => array('a', 'b'), 'definisi' => array('', 'z'), 'finance_bulan' => array('10', '20'), 'finance_tahun' => array('120', '240'));
$yearlyEdit = array('type' => 'edit', 'id' => array('5', '6')) + $yearly;
$dataset = array('tahun' => '2026', 'divisi' => 'D1', 'kategori' => 'UMUM');
$fdataset = array('ftahun' => '2026', 'fdivisi' => 'D1', 'fkategori' => 'NON RUTIN');
$months = array(); for ($i = 1; $i <= 12; $i++) $months['bulan_' . $i] = array('1', '2');
$umum = array('type' => 'edit', 'id' => array('1', '2'), 'jenis' => array('FIX COST BULANAN', 'VARIABLE'), 'nilai' => array('0', '10'), 'variabel_coa' => array('', '6101'), 'total' => array('12', '0')) + $months;
$cat = array('type' => 'edit', 'tahun' => '2026', 'coa' => array('6101', '6102'), 'id' => array('1', '2'), 'total' => array('12', '0')) + $months;
ob_start();
$endpoints = array(
    'index' => array('index', array($V), array(), array()),
    'create' => array('create', array($A), array(), array()),
    'detail' => array('detail', array($V), array(), array('2026')),
    'detail_bulan' => array('detail_bulan', array($V), array('tahun' => '2026', 'bulan' => '3'), array()),
    'edit' => array('edit', array($M), array(), array('2026')),
    'save_data baru' => array('save_data', array($A), $yearly, array()),
    'save_data edit' => array('save_data', array($M), $yearlyEdit, array()),
    'approve_data' => array('approve_data', array($M), $x, array('2026')),
    'hapus_data' => array('hapus_data', array($D), $x, array('2026')),
    'search_old' => array('search_old', array($V), array(), array('6101', '2026-01-01')),
    'search' => array('search', array($V), array(), array('6101', '2026-01-01')),
    'budget_umum' => array('budget_umum', array($V), array(), array()),
    'create_budget_umum' => array('create_budget_umum', array($A, $M), $dataset, array()),
    'save_data_umum' => array('save_data_umum', array($M), $umum, array()),
    'approve_data_umum' => array('approve_data_umum', array($M), $dataset, array()),
    'revisi_data_umum' => array('revisi_data_umum', array($M), $dataset + array('revisi' => '1'), array()),
    'print_budget_umum' => array('print_budget_umum', array($V), $fdataset, array()),
    'budget_expense' => array('budget_expense', array($V), array(), array()),
    'budget_nr' => array('budget_nr', array($V), array(), array()),
    'approve_data_category' => array('approve_data_category', array($M), $dataset, array()),
    'revisi_data_category' => array('revisi_data_category', array($M), $dataset, array()),
    'print_budget_category' => array('print_budget_category', array($V), $fdataset, array()),
    'create_budget_category' => array('create_budget_category', array($A, $M), $dataset, array()),
    'save_data_category' => array('save_data_category', array($M), $cat, array()),
    'proses_budget_umum' => array('proses_budget_umum', array($M), $x, array()),
);
check(count($endpoints) === 25, '24 endpoint, save_data dua jalur');
permission_matrix('run', $endpoints, $all);

// ---- simpan tahunan: tiap baris memakai nilainya sendiri ----
$r = run('save_data', array('perms' => $all), $yearlyEdit);
check($r['status'] === 1 && $r['data']['row_count'] === 2 && $written[0][2]['id'] === '5' && $written[1][2]['id'] === '6' && $written[1][2]['coa'] === '6102' && $written[1][2]['info'] === 'b' && $written[1][2]['finance_tahun'] === '240' && $written[1][2]['definisi'] === 'z', 'baris kedua benar: ' . json_encode($written));
check($trace === array('begin', 'update:ms_budget', 'update:ms_budget', 'commit', 'legacy', 'audit'), 'urutan: ' . implode(',', $trace));
failure_matrix('run', 'tahunan baru', 'save_data', $all, $yearly, array(), array('ms_budget'));
failure_matrix('run', 'tahunan edit', 'save_data', $all, $yearlyEdit, array(), array('ms_budget'));
failure_matrix('run', 'approve tahunan', 'approve_data', $all, $x, array('2026'), array('ms_budget'));
failure_matrix('run', 'hapus tahunan', 'hapus_data', $all, $x, array('2026'), array('ms_budget'));
failure_matrix('run', 'approve umum', 'approve_data_umum', $all, $dataset, array(), array('ms_budget'));
failure_matrix('run', 'revisi kategori', 'revisi_data_category', $all, $dataset, array(), array('ms_budget'));
failure_matrix('run', 'simpan umum', 'save_data_umum', $all, $umum, array(), array('ms_budget'));
failure_matrix('run', 'simpan kategori', 'save_data_category', $all, $cat, array(), array('ms_budget'));
failure_matrix('run', 'proses umum', 'proses_budget_umum', $all, $x, array(), array('ms_budget'));

$r = run('save_data_category', array('perms' => $all), $cat);
check($r['data']['row_count'] === 1 && $written[0][2]['total'] === '12', 'kategori: baris bernilai 0 dilewati');
$r = run('proses_budget_umum', array('perms' => $all), $x);
check($r['status'] === 1 && $r['data']['row_count'] === 1 && $written[0][2]['total'] === 120 && $written[0][2]['bulan_1'] === 10.0, 'proses: ' . json_encode($written));
$bad = array('id' => 2, 'jenis' => 'VARIABLE', 'nilai' => 5, 'variabel_coa' => '9999');
$r = run('proses_budget_umum', array('perms' => $all, 'queries' => array('tahun=? order by' => array($bad))), $x);
check($r['status'] === 0 && $r['data']['reason'] === 'missing_reference' && !wrote() && in_array('rollback', $trace, true), 'acuan hilang di-rollback');

foreach (array('approve_data', 'hapus_data', 'approve_data_umum', 'revisi_data_category', 'proses_budget_umum') as $method) {
    $post = strpos($method, '_data_') !== false ? $dataset : $x;
    $r = run($method, array('perms' => $all, 'method' => 'get'), $post, array('2026'));
    check($r['status'] === 0 && $r['data']['reason'] === 'method_not_allowed' && !wrote(), "$method GET ditolak");
}
foreach (array('approve_data', 'hapus_data', 'detail', 'edit') as $method) {
    $r = run($method, array('perms' => $all), $x, array('2026 or 1=1'));
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote() && !$sql, "$method injeksi tahun");
}
$r = run('index', array('perms' => $all, 'get' => array('tahun' => '1 or 1=1')));
check($r['data']['reason'] === 'invalid_input', 'index injeksi tahun');
foreach (array('search', 'search_old') as $method) {
    $r = run($method, array('perms' => $all), array(), array("61' OR 1", '2026-01-01'));
    check($r['data']['reason'] === 'invalid_input', "$method injeksi");
}
foreach (array(array('type' => 'x'), array('coa' => array()), array('tahun' => 'x'), array('id' => array("5 OR 1", '6'))) as $override) {
    $r = run('save_data', array('perms' => $all), $override + $yearlyEdit);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), 'tahunan tolak ' . json_encode($override));
}
foreach (array(array('save_data_umum', array('id' => array('x')) + $umum), array('save_data_umum', array('jenis' => 'x') + $umum), array('save_data_category', array('total' => array('1')) + $cat),
    array('approve_data_umum', array('tahun' => "1' OR 1") + $dataset), array('create_budget_category', array('kategori' => '') + $dataset)) as list($method, $post)) {
    $r = run($method, array('perms' => $all), $post);
    check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote(), "$method tolak");
}
$r = run('approve_data_category', array('perms' => $all, 'tables' => array()), $dataset);
check($r['data']['reason'] === 'not_found' && !wrote(), 'dataset tidak ada');
$r = run('detail', array('perms' => $all, 'budget' => false), array(), array('2026'));
check($r['data']['reason'] === 'not_found' && $r['error'] === 'redirect', 'detail tidak ada');
$r = run('print_budget_umum', array('perms' => $all, 'as_production' => true), $fdataset);
check($r['status'] === 0 && $r['data']['reason'] === 'exception', 'cetak tanpa mpdf tercatat gagal');
$r = run('budget_nr', array('perms' => $all, 'read_exception' => true));
check($r['data']['reason'] === 'exception', 'daftar exception');

// ---- controller lama mati ----
foreach (array('index', 'create', 'edit', 'save_data', 'hapus_data', 'search_old', 'search') as $method) {
    $r = run_endpoint('Budget', 'budget', $method, array('perms' => $all), array('x' => '1'));
    check($r['status'] === 0 && $r['data']['reason'] === 'disabled' && $r['error'] === '404' && !wrote() && !$sql, "budget lama $method mati");
}
ob_end_clean();
echo "PASS budget_coa Fase16: $cases pemeriksaan\n";
