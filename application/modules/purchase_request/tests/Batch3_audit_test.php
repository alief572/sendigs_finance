<?php
// Audit Trail Fase 7 batch 3 (purchase_request, 10 lookup AJAX GET): CariSupplier, getemail, HitungTwight, getsales, getpic,
// cari_thickness, cari_density, hitung_komisi, CariKodeproduk, carimsprofit. Controller dan recorder asli; DB, auth dan model adalah fixture.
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
}
class P7Db
{
    public $calls = array(); public $binds = array(); public $sqls = array(); private $n = 0;
    function __call($name, $args) { return $this; }
    function query($sql, $binds = false)
    {
        global $scenario;
        $this->n++;
        if (!empty($scenario['query_error'])) throw new RuntimeException('PRIVATE SQL');
        $this->calls[] = is_array($binds) ? 'query:bound' : (strpos($sql, "OR '1'='1") !== false ? 'query:injected' : 'query:static');
        $this->sqls[] = $sql; if (is_array($binds)) $this->binds[] = $binds;
        if (!empty($scenario['missing']) || (isset($scenario['empty_from_query']) && $this->n >= $scenario['empty_from_query'])) return new P7Result(array());
        return new P7Result(array(array('id_suplier' => 5, 'name_suplier' => 'Sup<u>1', 'email' => 'a"<s>@x', 'id_karyawan' => 'K"1', 'nama_karyawan' => 'Sales<b>',
            'name_pic' => 'Pic<i>', 'nilai_dimensi' => '2.5', 'density' => '7.85', 'code' => 'KODE<x>', 'maximum' => '100', 'profit' => '12<p>', 'nm_customer' => 'PRIVATE')));
    }
}
class P7Auth { function restrict($permission) { $GLOBALS['restricted'][] = $permission; if (!has_permission($permission)) throw new P7Denied('Denied'); } }
class P7Output { public $status = 200; function set_status_header($code) { $this->status = $code; return $this; } }
class P7Load { function library($name, $config = null) {} function helper($name) {} function model($name) {} }
require APPPATH . 'libraries/Module_audit_recorder.php';
require getenv('PR_CONTROLLER') ?: dirname(__DIR__) . '/controllers/Purchase_request.php';

function runP7($method, $options = array(), $get = array())
{
    global $ci, $scenario, $events, $cases, $restricted;
    $scenario = $options; $events = array(); $cases++; $restricted = array(); $_GET = $get;
    $ci = (new ReflectionClass('Purchase_request'))->newInstanceWithoutConstructor();
    $ci->db = new P7Db; $ci->auth = new P7Auth; $ci->load = new P7Load; $ci->output = new P7Output; $ci->module_audit_recorder = new Module_audit_recorder;
    ob_start(); $level = ob_get_level(); $error = null;
    try { $ci->$method(); } catch (Throwable $e) { $error = $e; }
    check(ob_get_level() === $level, $method . ': output buffer level must be balanced');
    $out = ob_get_clean(); $ci->module_audit_recorder->finish_interrupted();
    check(count($events) === 1, $method . ': expected one audit event, got ' . count($events));
    $event = $events[0]; check($event['context']['module'] === 'purchase_request' && $event['context']['methode'] === $method, 'Correct audit identity ' . $method);
    check(strpos(json_encode($event), 'PRIVATE') === false, $method . ': audit leaks private data');
    check(empty($event['context']['sql']), 'No SQL in audit');
    return array($event, $out, $error, $ci);
}
function data($event) { return $event['context']['data']; }
$INJ = "1' OR '1'='1";

// [method, GET valid, [GET tidak valid...], 404 bila data tidak ada, GET dengan injeksi (atau null bila tanpa input ke SQL)]
$lookups = array(
    array('CariSupplier', array('idmaterial' => 'M1', 'id' => '3'), array(array('id' => 'x'), array()), false, null),
    array('getemail', array('id_customer' => 'C1'), array(array(), array('id_customer' => ''), array('id_customer' => array('a'))), true, array('id_customer' => $INJ)),
    array('HitungTwight', array('id' => '2', 'dt_qty' => '2', 'dt_weight' => '1.5'), array(array('id' => 'x', 'dt_qty' => '1', 'dt_weight' => '1'), array('id' => '2', 'dt_qty' => 'abc', 'dt_weight' => '1'), array('id' => '2', 'dt_qty' => '1')), false, null),
    array('getsales', array('id_customer' => 'C1'), array(array(), array('id_customer' => str_repeat('a', 65))), true, array('id_customer' => $INJ)),
    array('getpic', array('id_customer' => 'C1'), array(array(), array('id_customer' => '')), false, array('id_customer' => $INJ)),
    array('cari_thickness', array('id_category3' => 'K1'), array(array(), array('id_category3' => array('a'))), true, array('id_category3' => $INJ)),
    array('cari_density', array('id_category3' => 'K1'), array(array(), array('id_category3' => '')), true, array('id_category3' => $INJ)),
    array('hitung_komisi', array('bottom' => '100', 'komisi' => '10', 'profit' => '5'), array(array('bottom' => 'x', 'komisi' => '1', 'profit' => '1'), array('bottom' => '100'), array()), false, null),
    array('CariKodeproduk', array('idmaterial' => 'M1', 'id' => '4'), array(array('idmaterial' => 'M1', 'id' => 'x'), array('id' => '4')), true, array('idmaterial' => $INJ, 'id' => '4')),
    array('carimsprofit', array('inven1' => 'A1', 'forecast' => '50'), array(array('inven1' => 'A1'), array('forecast' => '5'), array('inven1' => 'A1', 'forecast' => 'abc'), array('inven1' => 'A1', 'forecast' => '')), true, array('inven1' => $INJ, 'forecast' => '50')),
);
foreach ($lookups as $l) {
    list($method, $good, $bads, $notFound, $inj) = $l;
    list($event, $out, $error, $ci) = runP7($method, array(), $good);
    check($event['status'] === 1 && data($event)['outcome'] === 'rendered' && $out !== '' && $error === null && $ci->output->status === 200, $method . ' ok / ' . ($error ? $error->getMessage() : $out));
    list($event, $out, $error, $ci) = runP7($method, array('deny' => true), $good);
    check($event['status'] === 0 && data($event)['reason'] === 'permission_denied' && $error instanceof P7Denied && $out === '' && $ci->db->calls === array(), $method . ' denied before any query');
    check($restricted === array('List_Outstanding_PR.View'), $method . ' needs View, got ' . implode(',', $restricted));
    foreach (array('writer_failure', 'writer_exception') as $fault) { list($event, $out, $error) = runP7($method, array($fault => true), $good); check($event['status'] === 1 && $out !== '' && $error === null, $method . ' survives ' . $fault); }
    foreach ($bads as $bad) {
        list($event, $out, $error, $ci) = runP7($method, array(), $bad);
        check($event['status'] === 0 && data($event)['reason'] === 'invalid_input' && $out === '' && $error === null && $ci->output->status === 400 && $ci->db->calls === array(), $method . ' invalid input ' . json_encode($bad));
    }
    if (!in_array($method, array('HitungTwight', 'hitung_komisi'), true)) {
        list($event, $out, $error) = runP7($method, array('query_error' => true), $good);
        check($event['status'] === 0 && data($event)['reason'] === 'query_failed' && $error !== null, $method . ' query failure audited and rethrown');
    }
    if ($notFound) {
        list($event, $out, $error, $ci) = runP7($method, array('missing' => true), $good);
        check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $out === '' && $ci->output->status === 404 && $error === null, $method . ' missing data is a 404 without body');
    }
    if ($inj !== null) {
        list($event, , $error, $ci) = runP7($method, array(), $inj);
        check($error === null && !in_array('query:injected', $ci->db->calls, true) && in_array($INJ, $ci->db->binds[0], true), $method . ' binds the input: ' . implode(',', $ci->db->calls));
    }
}

// Keluaran: perhitungan dan escape.
list(, $out) = runP7('HitungTwight', array(), array('id' => '2', 'dt_qty' => '2', 'dt_weight' => '1.5')); check(strpos($out, "value='3'") !== false && strpos($out, "id='dt_totalweight_2'") !== false, 'HitungTwight multiplies: ' . $out);
list($event, $out) = runP7('HitungTwight', array(), array('id' => '2', 'dt_qty' => '', 'dt_weight' => '1.5')); check($event['status'] === 1 && strpos($out, "value='0'") !== false, 'HitungTwight treats an empty quantity as 0 (PHP 7 behaviour while typing)');
list(, $out) = runP7('hitung_komisi', array(), array('bottom' => '100', 'komisi' => '10', 'profit' => '5')); check(strpos($out, "value='115'") !== false, 'hitung_komisi adds commission and profit: ' . $out);
list(, $out) = runP7('CariSupplier', array(), array('idmaterial' => 'M1', 'id' => '3')); check(strpos($out, '<u>') === false && strpos($out, 'Sup&lt;u&gt;1') !== false && strpos($out, "id='dt_suplier_3'") !== false, 'CariSupplier escapes names');
list(, $out) = runP7('getemail', array(), array('id_customer' => 'C1')); check(strpos($out, '<s>') === false && strpos($out, 'a&quot;&lt;s&gt;@x') !== false, 'getemail escapes the email attribute');
list(, $out) = runP7('getsales', array(), array('id_customer' => 'C1')); check(strpos($out, '<b>') === false && strpos($out, 'Sales&lt;b&gt;') !== false && strpos($out, 'K&quot;1') !== false, 'getsales escapes names');
list(, $out) = runP7('getpic', array(), array('id_customer' => 'C1')); check(strpos($out, '<i>') === false && strpos($out, 'Pic&lt;i&gt;') !== false, 'getpic escapes names');
list(, $out) = runP7('CariKodeproduk', array(), array('idmaterial' => 'M1', 'id' => '4')); check(strpos($out, '<x>') === false && strpos($out, 'KODE&lt;x&gt;') !== false && strpos($out, "id='dt_kodeproduk_4'") !== false, 'CariKodeproduk escapes the code');
list($event, $out) = runP7('getpic', array('missing' => true), array('id_customer' => 'C1')); check($event['status'] === 1 && data($event)['row_count'] === 0 && strpos($out, '<select id=\'pic_customer\'') !== false, 'getpic without PIC is an empty select, not an error');
list($event, $out) = runP7('getsales', array('empty_from_query' => 2), array('id_customer' => 'C1')); check($event['status'] === 0 && data($event)['reason'] === 'not_found' && $out === '', 'getsales without an employee is a 404, not a PHP warning');
// carimsprofit: cabang tanpa batas atas vs dengan batas atas; keluaran dengan escape.
list($event, $out, , $ci) = runP7('carimsprofit', array(), array('inven1' => 'A1', 'forecast' => '500'));
check(strpos(preg_replace('/\s+/', ' ', $ci->db->sqls[1]), 'maksimum IS NULL') !== false && $ci->db->binds[1] === array('A1', '500') && $out === '12&lt;p&gt; %', 'carimsprofit above the maximum uses the open-ended tier: ' . $out);
list($event, $out, , $ci) = runP7('carimsprofit', array(), array('inven1' => 'A1', 'forecast' => '50'));
check(strpos(preg_replace('/\s+/', ' ', $ci->db->sqls[1]), 'maksimum >=') !== false && $ci->db->binds[1] === array('A1', '50', '50'), 'carimsprofit within range uses the bounded tier');

echo 'PASS purchase_request batch 3: ' . $cases . " controller/recorder scenarios\n";
