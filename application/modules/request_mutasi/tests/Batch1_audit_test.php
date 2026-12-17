<?php
if (!defined('AUDIT_FIXTURE_ONLY')) { define('AUDIT_FIXTURE_ONLY', true); }
define('DBACC', 'fixture_accounting');
define('DBACC_STM', 'fixture_stm');
define('DBACC_VUCA', 'fixture_vuca');
define('DBACC_SUSTAIN', 'fixture_sustain');
require dirname(__DIR__, 2) . '/request_payment/tests/Audit_test.php';
#[AllowDynamicProperties]
class BF_Model {}
#[AllowDynamicProperties]
class CI_Model {}
require dirname(__DIR__) . '/models/Request_mutasi_model.php';
require dirname(__DIR__, 2) . '/jurnal_nomor/models/Jurnal_model.php';
require dirname(__DIR__, 2) . '/penerimaan/models/Acc_model.php';
require dirname(__DIR__, 2) . '/all/models/All_model.php';
require dirname(__DIR__) . '/controllers/Request_mutasi.php';

class MutasiResult {
    private $table, $bindings, $forceEmpty;
    public function __construct($table, $bindings = array(), $forceEmpty = false) { $this->table = preg_split('/\s+/', $table)[0]; $this->bindings = $bindings; $this->forceEmpty = $forceEmpty; }
    public function row() {
        global $scenario;
        if ($this->forceEmpty || !empty($scenario['empty']) || ($scenario['missing_table'] ?? '') === $this->table ||
            (($scenario['missing_coa'] ?? '') !== '' && ($this->bindings[0] ?? '') === $scenario['missing_coa'])) { return null; }
        return (object) array('id' => 1, 'kd_mutasi' => 'REQ-1', 'target_accounting' => $scenario['parent_target'] ?? 'accounting_stm',
            'tgl_request' => '2026-10-13', 'mata_uang' => $scenario['currency'] ?? 'IDR', 'nilai_request' => 100,
            'nama_bank_asal' => 'PRIVATE', 'nama_bank_tujuan' => 'PRIVATE', 'nama' => 'PRIVATE',
            'no_perkiraan' => $this->bindings[0] ?? '1101-01', 'keterangan' => 'PRIVATE', 'status_approve' => '0',
            'max_id' => 'MTS-261000001', 'subcab' => 'A', 'nobum' => 1, 'nobuk' => 1, 'kode' => 'USD',
            'transaksi' => 100, 'nilai' => 100, 'bank_asal' => '1101-01', 'bank_tujuan' => '1101-02',
            'jenis_transaksi' => 'keluar', 'kd_mutasi_request' => 'REQ-1', 'kd_mutasi_aktual' => 'MTR-261000001',
            'kode_master_jurnal' => 'BUM001', 'keterangan_header' => 'PRIVATE');
    }
    public function result() { $row = $this->row(); return $row ? array($row) : array(); }
    public function row_array() { return (array) $this->row(); }
    public function result_array() { return array_map(function ($row) { return (array) $row; }, $this->result()); }
    public function num_rows() { return count($this->result()); }
}
class MutasiDb extends FixtureDb {
    public $group, $table = '', $queryError = 0, $writes = array(), $committed = false, $coaLookupCount = 0;
    public function __construct($group = 'business') { $this->group = $group; }
    public function __call($name, $args) {
        global $scenario;
        $this->calls[] = $name;
        if ($name === 'from') { $this->table = $args[0]; return $this; }
        if (in_array($name, array('get', 'get_where', 'query', 'count_all_results'), true)) {
            $GLOBALS['mutasiQueryCount']++;
            if (($scenario['abort_query'] ?? 0) === $GLOBALS['mutasiQueryCount']) { exit; }
            $this->queryError = ($scenario['fail_query'] ?? 0) === $GLOBALS['mutasiQueryCount'] ? 999 : 0;
            $table = $args[0] ?? $this->table;
            if ($name === 'query' && preg_match('/^\s*(UPDATE|INSERT|DELETE)/i', $table)) {
                if ($this->queryError) { return false; }
                return $this->write($name, $args);
            }
            if ($this->queryError && !empty($scenario['query_false'])) { return false; }
            if ($name === 'query') { preg_match('/from\s+([\w.]+)/i', $table, $match); $table = $match[1] ?? ''; }
            if ($name === 'count_all_results') { return empty($scenario['existing_ids']) ? 0 : 1; }
            if ($table === DBACC . '.coa') { $this->coaLookupCount++; }
            return new MutasiResult($table, $args[1] ?? array(), !empty($scenario['previous_month_coa']) && $table === DBACC . '.coa' && $this->coaLookupCount === 1);
        }
        if (in_array($name, array('insert', 'insert_batch', 'update', 'delete'), true)) { return $this->write($name, $args); }
        if ($name === 'error') { return array('code' => $this->queryError); }
        if ($name === 'trans_begin') { return empty($scenario['begin_failure']); }
        if ($name === 'trans_status') { return empty($scenario['status_failure']); }
        if ($name === 'trans_commit') {
            if (!empty($scenario['abort_commit'])) { exit; }
            $this->committed = empty($scenario['commit_failure']); return $this->committed;
        }
        if ($name === 'trans_rollback') { $this->committed = false; return true; }
        if ($name === 'affected_rows') { return 0; }
        return $this;
    }
    private function write($name, $args) {
        global $scenario;
        $GLOBALS['mutasiWriteCount']++;
        $this->queryError = ($scenario['write_errno'] ?? 0) === $GLOBALS['mutasiWriteCount'] ? 999 : 0;
        if (($scenario['fail_write'] ?? 0) === $GLOBALS['mutasiWriteCount']) { return false; }
        $this->writes[] = array($name, $args); return true;
    }
}
class MutasiLoader extends FixtureLoad {
    public $connections = array();
    public function database($group, $separate) {
        global $scenario;
        if (!empty($scenario['connection_failure'])) { return false; }
        if (!isset($this->connections[$group])) { $this->connections[$group] = new MutasiDb($group); }
        return $this->connections[$group];
    }
}
class MutasiModel extends Request_mutasi_model { public function __construct($db) { $this->db = $db; } }
class MutasiJurnal extends Jurnal_model { public function __construct($db) { $this->db = $db; } }
class MutasiAcc extends Acc_model { public function __construct($db) { $this->db = $db; } }
class MutasiAll extends All_model { public function __construct($db) { $this->db = $db; } }
function show_error($message, $code = 500) { throw new RuntimeException('HTTP ' . $code); }
function mutasi_run($method, $options = array(), $post = array(), $args = array()) {
    global $ci, $scenario, $events, $scenarioCount;
    $scenarioCount++; $scenario = $options; $events = array();
    $GLOBALS['mutasiQueryCount'] = 0; $GLOBALS['mutasiWriteCount'] = 0;
    $ci = new Request_mutasi(); $ci->db = new MutasiDb(); $ci->load = new MutasiLoader();
    $ci->Request_mutasi_model = new MutasiModel($ci->db); $ci->Jurnal_model = new MutasiJurnal($ci->db);
    $ci->Acc_model = new MutasiAcc($ci->db); $ci->All_model = new MutasiAll($ci->db);
    $ci->input->values = array_merge(array('tgl_request' => '2026-10-13', 'tgl' => '2026-10-13',
        'dari' => '1101-01', 'ke' => '1101-02', 'target_accounting' => 'accounting_stm',
        'nilai' => '100', 'rupiah' => '100', 'matauang' => 'IDR', 'kurs' => '1',
        'no_request' => 'REQ-1', 'keterangan' => 'PRIVATE', 'terbilang' => 'PRIVATE', 'password' => 'PRIVATE'), $post);
    ob_start();
    try { $GLOBALS['mutasiLastReturn'] = call_user_func_array(array($ci, $method), $args); }
    catch (Throwable $error) {
        if (isset($ci->module_audit_recorder)) { $ci->module_audit_recorder->finish_interrupted(); }
        if (empty($options['expected_exception'])) { ob_end_clean(); throw $error; }
    }
    $output = ob_get_clean();
    if (isset($ci->module_audit_recorder)) { $ci->module_audit_recorder->finish_interrupted(); }
    if (!empty($options['pending'])) {
        check(!$events && !isset($ci->module_audit_recorder), 'Pending endpoint activated');
        return array(null, $output, $ci, $GLOBALS['mutasiQueryCount'], $GLOBALS['mutasiWriteCount']);
    }
    check(count($events) === 1, $method . ': expected one audit');
    check($events[0]['context']['module'] === 'request_mutasi' && $events[0]['context']['methode'] === $method, 'Wrong attribution');
    check(strpos(json_encode($events), 'PRIVATE') === false, 'Private payload in log');
    return array($events[0], $output, $ci, $GLOBALS['mutasiQueryCount'], $GLOBALS['mutasiWriteCount']);
}
if (defined('MUTASI_FIXTURE_ONLY')) { return; }
if ($child === '--mutasi-abort-read') { mutasi_run('create', array('abort_query' => 1)); exit; }
if ($child === '--mutasi-abort-write') { mutasi_run('save_mutasi', array('abort_commit' => true)); exit; }
$reads = array('index', 'create', 'mutasi', 'approval_mutasi', 'add_mutasi', 'get_coa_by_target', 'approval');
foreach ($reads as $method) {
    $args = in_array($method, array('add_mutasi', 'approval'), true) ? array('REQ-1') : array();
    list($event, $output, $controller, $queries) = mutasi_run($method, array(), array(), $args);
    check($event['status'] === 1, $method . ': read success');
    for ($i = 1; $i <= $queries; $i++) {
        list($event) = mutasi_run($method, array('fail_query' => $i), array(), $args);
        check($event['status'] === 0, $method . ': first error lost at query ' . $i);
        list($event) = mutasi_run($method, array('fail_query' => $i, 'query_false' => true, 'expected_exception' => true), array(), $args);
        check($event['status'] === 0, $method . ': query false ' . $i);
    }
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list($event, $otherOutput) = mutasi_run($method, array($writer => true), array(), $args);
        check($event['status'] === 1 && $output === $otherOutput, 'Writer changed read response');
    }
    list($event) = mutasi_run($method, array('empty' => true, 'expected_exception' => true), array(), $args);
    check($event['status'] === (in_array($method, array('add_mutasi', 'approval'), true) ? 0 : 1), 'Empty read vs missing document');
    if ($method !== 'get_coa_by_target') {
        list($event) = mutasi_run($method, array('render_exception' => true, 'expected_exception' => true), array(), $args);
        check($event['status'] === 0 && $event['context']['data']['outcome'] === 'interrupted', 'Render interruption');
    }
}
foreach (array('accounting_stm' => DBACC_STM, 'accounting_vuca' => DBACC_VUCA, 'accounting_sustain' => DBACC_SUSTAIN) as $group => $schema) {
    foreach (array('IDR', 'USD') as $currency) {
        foreach (array(false, true) as $existingIds) {
            foreach (array('save', 'save_mutasi', 'save_approval') as $method) {
                $options = array('parent_target' => $group, 'currency' => $currency, 'existing_ids' => $existingIds);
                $post = array('target_accounting' => $group, 'matauang' => $currency);
                list($event, $output, $controller, $queries, $writes) = mutasi_run($method, $options, $post);
                check($event['status'] === 1 && json_decode($output, true)['status'] === 1 && $controller->db->committed, 'Write success ' . $method);
                check(in_array('trans_commit', $event['calls_at_write'], true), 'Audit before commit');
                if ($method === 'save_mutasi') {
                    $tables = array_column(array_column($controller->db->writes, 1), 0);
                    check(in_array($schema . '.jarh', $tables, true) && in_array($schema . '.jurnal', $tables, true), 'Wrong accounting destination');
                    $journalWrites = array_values(array_filter($controller->db->writes, function ($write) use ($schema) { return $write[1][0] === $schema . '.jurnal'; }));
                    $details = $journalWrites[0][1][1];
                    check($details[0]['debet'] == 100 && $details[0]['kredit'] == 0 && $details[1]['debet'] == 0 && $details[1]['kredit'] == 100, 'Debit/credit mapping changed');
                    check($event['context']['data']['target_accounting'] === $group, 'Inherited target metadata');
                }
                for ($i = 1; $i <= $writes; $i++) {
                    list($event, $output, $failedController) = mutasi_run($method, $options + array('fail_write' => $i), $post);
                    check($event['status'] === 0 && json_decode($output, true)['status'] === 2 && !$failedController->db->committed, 'Write result ignored ' . $method . '/' . $i);
                }
                for ($i = 1; $i <= $queries; $i++) {
                    list($event, $output, $failedController) = mutasi_run($method, $options + array('fail_query' => $i), $post);
                    check($event['status'] === 0 && json_decode($output, true)['status'] === 2 && !$failedController->db->committed, 'Write query error ' . $method . '/' . $i);
                }
            }
        }
    }
    list($event, $output, $controller) = mutasi_run('get_coa_by_target', array(), array('target_accounting' => $group));
    check($event['status'] === 1 && isset($controller->load->connections[$group]), 'Target COA route');
}
foreach (array('save', 'save_mutasi', 'save_approval') as $method) {
    foreach (array('begin_failure', 'status_failure', 'commit_failure') as $failure) {
        list($event, $output, $controller) = mutasi_run($method, array($failure => true));
        check($event['status'] === 0 && json_decode($output, true)['status'] === 2 && !$controller->db->committed, 'Transaction failure ' . $failure);
    }
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list($event, $output, $controller) = mutasi_run($method, array($writer => true));
        check($event['status'] === 1 && json_decode($output, true)['status'] === 1 && $controller->db->committed, 'Writer altered business');
    }
}
foreach (array('save', 'save_mutasi', 'save_approval') as $method) {
    list($event, $output, $controller, $queries, $writes) = mutasi_run($method);
    for ($i = 1; $i <= $writes; $i++) {
        list($event, $output, $controller) = mutasi_run($method, array('write_errno' => $i));
        check($event['status'] === 0 && json_decode($output, true)['status'] === 2 && !$controller->db->committed, 'Write error cleared before commit');
    }
}
list($event) = mutasi_run('save_approval', array('commit_failure' => true));
check($event['context']['data']['request_id'] === 'REQ-1', 'Failure reference missing');
foreach (array('', 'invalid', array('accounting_stm'), null) as $invalidTarget) {
    foreach (array('save', 'get_coa_by_target') as $method) {
        list($event, $output) = mutasi_run($method, array(), array('target_accounting' => $invalidTarget));
        check($event['status'] === 0 && json_decode($output, true)['status'] === 2, 'Invalid target');
    }
}
foreach (array('save', 'save_mutasi', 'get_coa_by_target') as $method) {
    list($event, $output) = mutasi_run($method, array('connection_failure' => true));
    check($event['status'] === 0 && json_decode($output, true)['status'] === 2, 'Connection unavailable');
}
foreach (array('1101-01', '1101-02') as $missingCoa) {
    list($event, $output) = mutasi_run('save', array('missing_coa' => $missingCoa));
    check($event['status'] === 0 && json_decode($output, true)['status'] === 2, 'Missing COA');
}
foreach (array('save_mutasi', 'save_approval') as $method) {
    list($event, $output) = mutasi_run($method, array('missing_table' => 'tr_request_mutasi'));
    check($event['status'] === 0 && json_decode($output, true)['status'] === 2, 'Missing source request');
    list($event) = mutasi_run($method, array(), array('no_request' => '')); check($event['status'] === 0, 'Empty source reference');
}
foreach (array('', 'invalid') as $parentTarget) {
    list($event, $output) = mutasi_run('save_mutasi', array('parent_target' => $parentTarget));
    check($event['status'] === 0 && json_decode($output, true)['status'] === 2, 'Missing/invalid parent target');
}
list($event, $output, $controller) = mutasi_run('save_mutasi', array('parent_target' => 'accounting_stm'), array('target_accounting' => 'accounting_sustain'));
check($event['status'] === 1 && $event['context']['data']['target_accounting'] === 'accounting_stm', 'Forged posted target changed parent routing');
foreach (array('add_mutasi', 'approval') as $method) {
    list($event) = mutasi_run($method, array('expected_exception' => true), array(), array(''));
    check($event['status'] === 0, 'Empty form ID');
}
foreach (array('create', 'add_mutasi') as $method) {
    $args = $method === 'add_mutasi' ? array('REQ-1') : array();
    list($event, $output, $controller, $queries) = mutasi_run($method, array('previous_month_coa' => true), array(), $args);
    check($event['status'] === 1 && $controller->db->coaLookupCount === 2, 'Previous month COA fallback');
    for ($i = 1; $i <= $queries; $i++) {
        list($event) = mutasi_run($method, array('previous_month_coa' => true, 'fail_query' => $i), array(), $args);
        check($event['status'] === 0, 'Fallback hides first error');
    }
}
foreach (array(false, true) as $fallback) {
    $scenario = array('previous_month_coa' => $fallback); $GLOBALS['mutasiQueryCount'] = 0;
    $legacyDb = new MutasiDb(); $legacyModel = new MutasiJurnal($legacyDb);
    $legacyValues = $legacyModel->get_Coa_Bank_Aja('101');
    $explicitDb = new MutasiDb(); $explicitModel = new MutasiJurnal($explicitDb); $queryStatus = null;
    $explicitValues = $explicitModel->get_Coa_Bank_Aja('101', $queryStatus);
    check($legacyValues === $explicitValues && $queryStatus === true && !$legacyDb->writes && !$explicitDb->writes, 'Optional COA status breaks legacy callers');
}
foreach (array() as $pending) {
    mutasi_run($pending, array('pending' => true), array(), array('USD'));
}
foreach (array('--mutasi-abort-read', '--mutasi-abort-write') as $argument) {
    $lines = array(); $exitCode = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($argument), $lines, $exitCode);
    $auditLines = array_values(array_filter($lines, function ($line) { return strpos($line, 'AUDIT:') === 0; }));
    check($exitCode === 0 && count($auditLines) === 1, 'Shutdown event count');
    $event = json_decode(substr($auditLines[0], 6), true);
    check($event['status'] === 0 && $event['context']['data']['outcome'] === 'interrupted', 'Shutdown interrupted');
}
$events = array(); $ci = new Request_mutasi();
check(!isset($ci->module_audit_recorder) && !$events, 'Constructor activated pending scopes');
echo 'PASS Request Mutasi batch 1: ' . $scenarioCount . " fixture scenarios + 2 shutdown subprocesses\n";
