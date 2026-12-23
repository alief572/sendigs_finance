<?php
// Audit Trail Fase 17: jurnal (4), jurnal_invoicing (7), jurnal_payment (5), jurnal_penerimaan (7), jurnal_payment_petty_cash (8).
// Recorder asli; model dan handler posting ditiru. Logika posting diuji tes jurnal_all lainnya.
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
class NotFound17 extends RuntimeException {}
function show_404() { throw new NotFound17('404'); }
foreach (array('jurnal/controllers/Jurnal.php', 'jurnal_invoicing/controllers/Jurnal_invoicing.php', 'jurnal_payment/controllers/Jurnal_payment.php',
    'jurnal_payment_petty_cash/controllers/Jurnal_payment_petty_cash.php') as $file) require module_path($file);
require module_path('jurnal_penerimaan/controllers/Jurnal_penerimaan.php');

class Out17 { function set_status_header($c) { $GLOBALS['status_header'] = $c; return $this; } }
class Posting_model
{
    function __call($n, $a)
    {
        if (!empty($GLOBALS['scenario']['model_exception'])) throw new RuntimeException('PRIVATE');
        if (in_array($n, array('save_posting_jurnal', 'update_sts_revisi_jurnal'), true)) {
            $GLOBALS['trace'][] = 'post';
            echo $GLOBALS['scenario']['reply'] ?? '{"save":1,"msg":"PRIVATE"}';
        }
        return array();
    }
    function get_detail_by_transaksi() { if (!empty($GLOBALS['scenario']['model_exception'])) throw new RuntimeException('PRIVATE'); return array(); }
    function validate_balance() { return true; }
    function find_unclear_coa() { return array(); }
    function revisi_jurnal() { return array('status' => true); }
    function get_server_side_data() { return array('data' => array()); }
    function get_saldo_awal() { return 0; }
}

function endpoint($class, $module, $method, $scenario = array(), $post = array(), $outer = false)
{
    $GLOBALS['status_header'] = 200;
    $scenario += array('method' => 'post', 'perms' => array("Jurnal_All.Manage"), 'tables' => array());
    $GLOBALS['scenario'] = $scenario;
    $GLOBALS['events'] = $GLOBALS['trace'] = $GLOBALS['written'] = $GLOBALS['sql'] = array();
    $_POST = $post;
    $c = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $GLOBALS['ci'] = $c;
    $c->db = new Db; $c->auth = new Auth; $c->input = new Input; $c->load = new Loader; $c->template = new Tpl; $c->output = new Out17;
    $c->session = new Session;
    $c->module_audit_recorder = new Module_audit_recorder;
    foreach (array('Jurnal_invoicing_model', 'Jurnal_penerimaan_model', 'Jurnal_payment_model', 'Jurnal_payment_petty_cash_model') as $name) $c->$name = new Posting_model;
    if ($outer) $c->module_audit_recorder->begin('jurnal_all', 'save_posting_jurnal', array(), array('outcome'));

    $level = ob_get_level(); ob_start(); ob_start(); $error = null;
    try { $c->$method(); } catch (Denied $e) { $error = 'denied'; } catch (NotFound17 $e) { $error = '404'; } catch (Redirected $e) { $error = 'redirect'; } catch (Throwable $e) { $error = $e->getMessage(); }
    $out = ''; while (ob_get_level() > $level) { $out = ob_get_clean() . $out; }
    return array('c' => $c, 'out' => $out, 'error' => $error);
}
function run($class, $module, $method, $scenario = array(), $post = array())
{
    $r = endpoint($class, $module, $method, $scenario, $post);
    $r['c']->module_audit_recorder->finish_interrupted();
    $events = $GLOBALS['events'];
    check(count($events) === 1, "$class::$method: satu event, dapat " . count($events) . ' ' . $r['error'] . ' ' . $r['out']);
    check($events[0]['context']['module'] === $module && $events[0]['context']['methode'] === $method, "$method: identitas " . json_encode($events[0]['context']));
    check(strpos($events[0]['message'] . json_encode($events[0]['context']['data']), 'PRIVATE') === false, "$method: data pribadi");
    return $r + array('status' => $events[0]['status'], 'data' => $events[0]['context']['data']);
}

ob_start();
$retired = array(
    'Jurnal' => array('jurnal', array('add_jurnal', 'save_posting_jurnal', 'get_data_jurnal')),
    'Jurnal_Invoicing' => array('jurnal_invoicing', array('index', 'add_jurnal', 'modal_posting_jurnal', 'download_excel', 'get_data_jurnal_invoicing')),
    'Jurnal_payment' => array('jurnal_payment', array('index', 'add_jurnal', 'get_data_jurnal', 'export_jurnal')),
    'Jurnal_penerimaan' => array('jurnal_penerimaan', array('index', 'add_jurnal', 'modal_posting_jurnal', 'download_excel', 'get_data_jurnal_invoicing')),
);
foreach ($retired as $class => list($module, $methods)) {
    foreach ($methods as $method) {
        $r = run($class, $module, $method, array('perms' => array('Jurnal.Manage', 'Jurnal_All.Manage')), array('id' => '1'));
        check($r['status'] === 0 && $r['error'] === '404' && $r['data']['reason'] === 'replaced_by_jurnal_all' && !wrote() && !$sql, "$class::$method tertutup: " . $r['error']);
    }
}
$r = run('Jurnal', 'jurnal', 'index');
check($r['status'] === 1 && $r['error'] === 'redirect', 'jurnal index dialihkan');

// ---- handler posting aktif yang memakai model ----
$handlers = array(
    array('Jurnal_Invoicing', 'jurnal_invoicing', 'save_posting_jurnal', 'Jurnal_Invoicing.Manage'),
    array('Jurnal_Invoicing', 'jurnal_invoicing', 'update_sts_revisi_jurnal', 'Jurnal_Invoicing.Manage'),
    array('Jurnal_penerimaan', 'jurnal_penerimaan', 'update_sts_revisi_jurnal', 'Jurnal_Penerimaan.Manage'),
);
foreach ($handlers as list($class, $module, $method, $permission)) {
    $action = strpos($method, 'revisi') !== false ? 'revise' : 'post';
    foreach (array($permission, 'Jurnal_All.Manage') as $p) {
        $r = run($class, $module, $method, array('perms' => array($p)), array('id' => '12'));
        check($r['status'] === 1 && $r['data']['id'] === '12' && $r['data']['action'] === $action && strpos($r['out'], '"save":1') !== false, "$class::$method sukses: " . json_encode($r['data']));
    }
    $r = run($class, $module, $method, array('perms' => array()), array('id' => '12'));
    check($r['status'] === 0 && $r['data']['reason'] === 'permission_denied' && $status_header === 403 && !in_array('post', $trace, true), "$class::$method tanpa izin");
    $r = run($class, $module, $method, array('method' => 'get'), array('id' => '12'));
    check($r['status'] === 0 && !in_array('post', $trace, true), "$class::$method GET ditolak");
    foreach (array('{"save":0}' => 'posting_failed', '{"status":0}' => 'posting_failed', 'PRIVATE bukan json' => 'unknown_result') as $reply => $reason) {
        $r = run($class, $module, $method, array('reply' => $reply), array('id' => '12'));
        check($r['status'] === 0 && $r['data']['reason'] === $reason && $r['out'] === $reply, "$class::$method balasan $reply: " . json_encode($r['data']));
    }
    $r = run($class, $module, $method, array('reply' => '{"status":1}'), array('id' => '12'));
    check($r['status'] === 1, "$class::$method status 1");
    $r = run($class, $module, $method, array('model_exception' => true), array('id' => '12'));
    check($r['status'] === 0 && $r['data']['reason'] === 'exception' && $r['error'] === 'PRIVATE', "$class::$method exception");
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        $r = run($class, $module, $method, array($writer => true), array('id' => '12'));
        check($r['error'] === null && strpos($r['out'], '"save":1') !== false, "$class::$method tahan $writer");
    }
    // Dipanggil Jurnal All: event milik pemanggil tidak ditutup dan tidak diduplikasi.
    $r = endpoint($class, $module, $method, array(), array('id' => '12'), true);
    check($events === array() && $r['c']->module_audit_recorder->is_active() && strpos($r['out'], '"save":1') !== false, "$class::$method diam saat dipanggil Jurnal All");
}

// ---- petty cash ----
$P = 'jurnal_payment_petty_cash';
$V = 'Jurnal_Payment_Petty_Cash.View'; $A = 'Jurnal_Payment_Petty_Cash.Add'; $M = 'Jurnal_Payment_Petty_Cash.Manage';
foreach (array('index', 'get_data_jurnal', 'get_detail_jurnal', 'buku_besar', 'get_data_buku_besar') as $method) {
    $r = run('Jurnal_payment_petty_cash', $P, $method, array('perms' => array()));
    check($r['status'] === 0 && $r['error'] === 'denied' && $r['data']['reason'] === 'permission_denied', "$method tanpa izin: " . json_encode($r['data']));
    $r = run('Jurnal_payment_petty_cash', $P, $method, array('perms' => array($V)));
    check($r['status'] === 1 && $r['error'] === null, "$method dengan View: " . $r['error']);
}
$r = run('Jurnal_payment_petty_cash', $P, 'export_buku_besar', array('perms' => array()));
check($r['status'] === 0 && $r['data']['reason'] === 'permission_denied', 'ekspor tanpa izin');
$post = array('no_transaksi' => 'APP-1', 'jenis_transaksi' => 'Petty Cash');
$r = run('Jurnal_payment_petty_cash', $P, 'save_posting_jurnal', array('perms' => array()), $post);
check($r['status'] === 0 && $r['data']['reason'] === 'permission_denied', 'posting petty tanpa izin');
foreach (array($A, 'Jurnal_All.Manage') as $p) {
    $r = run('Jurnal_payment_petty_cash', $P, 'save_posting_jurnal', array('perms' => array($p)), $post);
    check($r['status'] === 0 && $r['data']['reason'] === 'posting_failed' && $r['data']['no_doc'] === 'APP-1' && $r['data']['action'] === 'post', 'posting tanpa baris staging gagal: ' . json_encode($r['data']));
}
$r = run('Jurnal_payment_petty_cash', $P, 'revisi_jurnal', array('perms' => array()));
check($r['status'] === 0 && $r['data']['reason'] === 'permission_denied', 'revisi petty tanpa izin');
$r = run('Jurnal_payment_petty_cash', $P, 'revisi_jurnal', array('perms' => array($M)), array('id' => '3'));
check($r['status'] === 1 && $r['data']['action'] === 'revise', 'revisi petty (model tiruan)');
$r = endpoint('Jurnal_payment_petty_cash', $P, 'save_posting_jurnal', array(), $post, true);
check($events === array() && $r['c']->module_audit_recorder->is_active(), 'petty diam saat dipanggil Jurnal All');
ob_end_clean();
echo "PASS jurnal Fase17: $cases pemeriksaan\n";
