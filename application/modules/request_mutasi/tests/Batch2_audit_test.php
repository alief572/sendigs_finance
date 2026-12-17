<?php
define('AUDIT_FIXTURE_ONLY', true);
define('MUTASI_FIXTURE_ONLY', true);
require __DIR__ . '/Batch1_audit_test.php';

if (!function_exists('show_404')) {
    function show_404() {
        global $scenario;
        $scenario['_404_called'] = true;
        throw new RuntimeException('HTTP 404');
    }
}

if ($child === '--mutasi2-abort-read') {
    mutasi_run('create_transaksi', array('abort_query' => 1));
    exit;
}
if ($child === '--mutasi2-abort-write') {
    mutasi_run('save_transaksi', array('abort_commit' => true), array('jenis_transaksi' => 'keluar', 'transaksi' => '100'));
    exit;
}

$b2ScenarioCount = 0;

// 1. Reads: index_transaksi & create_transaksi
$reads = array('index_transaksi', 'create_transaksi');
foreach ($reads as $method) {
    list($event, $output, $controller, $queries) = mutasi_run($method);
    $b2ScenarioCount++;
    check($event['status'] === 1, $method . ': read success');
    check($event['context']['methode'] === $method, $method . ': method name');

    for ($i = 1; $i <= $queries; $i++) {
        list($event) = mutasi_run($method, array('fail_query' => $i));
        $b2ScenarioCount++;
        check($event['status'] === 0, $method . ': query error at ' . $i);

        list($event) = mutasi_run($method, array('fail_query' => $i, 'query_false' => true, 'expected_exception' => true));
        $b2ScenarioCount++;
        check($event['status'] === 0, $method . ': query false at ' . $i);
    }

    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list($event, $otherOutput) = mutasi_run($method, array($writer => true));
        $b2ScenarioCount++;
        check($event['status'] === 1 && $output === $otherOutput, $method . ': writer safe');
    }

    list($event) = mutasi_run($method, array('empty' => true));
    $b2ScenarioCount++;
    check($event['status'] === 1, $method . ': empty read success');

    list($event) = mutasi_run($method, array('render_exception' => true, 'expected_exception' => true));
    $b2ScenarioCount++;
    check($event['status'] === 0 && $event['context']['data']['outcome'] === 'interrupted', $method . ': render interruption');
}

// 2. Printouts: printout, printout_mutasi, printout_transaksi
$printouts = array(
    'printout' => array('table' => 'tr_request_mutasi', 'arg' => 'REQ-1'),
    'printout_mutasi' => array('table' => 'tr_request_mutasi_aktual', 'arg' => 'MTR-261000001'),
    'printout_transaksi' => array('table' => 'tr_request_mutasi_admin', 'arg' => 'KK-261000001'),
);

foreach ($printouts as $method => $cfg) {
    list($event, $output) = mutasi_run($method, array(), array(), array($cfg['arg']));
    $b2ScenarioCount++;
    check($event['status'] === 1 && $event['context']['data']['outcome'] === 'rendered', $method . ': print success');

    // Missing document (show_404)
    list($event) = mutasi_run($method, array('missing_table' => $cfg['table'], 'expected_exception' => true), array(), array($cfg['arg']));
    $b2ScenarioCount++;
    check($event['status'] === 0 && $event['context']['data']['reason'] === 'not_found', $method . ': missing doc 404');

    // Empty / whitespace ID
    foreach (array('', '   ', null) as $invalidId) {
        list($event) = mutasi_run($method, array('expected_exception' => true), array(), array($invalidId));
        $b2ScenarioCount++;
        check($event['status'] === 0 && $event['context']['data']['reason'] === 'invalid_input', $method . ': invalid id');
    }

    // Query error
    list($event) = mutasi_run($method, array('fail_query' => 1, 'query_false' => true, 'expected_exception' => true), array(), array($cfg['arg']));
    $b2ScenarioCount++;
    check($event['status'] === 0, $method . ': query fail');

    // Writer failure/exception
    foreach (array('writer_failure', 'writer_exception') as $writer) {
        list($event, $otherOutput) = mutasi_run($method, array($writer => true), array(), array($cfg['arg']));
        $b2ScenarioCount++;
        check($event['status'] === 1 && $output === $otherOutput, $method . ': writer safe');
    }
}

// 3. Terbilang endpoint
$_GET['nilai'] = '1,500,000';
$_GET['matauang'] = 'IDR';
list($event, $output) = mutasi_run('terbilang');
$b2ScenarioCount++;
check($event['status'] === 1 && $event['context']['data']['outcome'] === 'calculated', 'terbilang: success');
check($event['context']['data']['amount'] == 1500000 && $event['context']['data']['currency'] === 'IDR', 'terbilang: metadata');

// Terbilang variations
foreach (array('USD', 'EUR', '', 'invalid') as $cur) {
    $_GET['nilai'] = '250000';
    $_GET['matauang'] = $cur;
    list($event) = mutasi_run('terbilang');
    $b2ScenarioCount++;
    check($event['status'] === 1, 'terbilang currency variation: ' . $cur);
}

// 4. Reject_mutasi
$rejectPost = array('no_request' => 'REQ-1', 'alasan' => 'Test rejection reason');
list($event, $output, $controller) = mutasi_run('reject_mutasi', array(), $rejectPost);
$b2ScenarioCount++;
check($event['status'] === 1 && json_decode($output, true)['status'] === 1 && $controller->db->committed, 'reject_mutasi: success');
check($event['context']['data']['outcome'] === 'rejected', 'reject_mutasi: outcome');
check(in_array('trans_commit', $event['calls_at_write'], true), 'reject_mutasi: audit after commit');

// Failures for reject_mutasi
foreach (array('', '   ', null) as $invalidNoReq) {
    list($event, $output) = mutasi_run('reject_mutasi', array(), array('no_request' => $invalidNoReq));
    $b2ScenarioCount++;
    check($event['status'] === 0 && json_decode($output, true)['status'] === 2, 'reject_mutasi: invalid no_request');
}

// Missing doc
list($event, $output) = mutasi_run('reject_mutasi', array('missing_table' => 'tr_request_mutasi'), $rejectPost);
$b2ScenarioCount++;
check($event['status'] === 0 && json_decode($output, true)['status'] === 2, 'reject_mutasi: doc not found');

// Transaction failures
foreach (array('begin_failure', 'status_failure', 'commit_failure') as $txFail) {
    list($event, $output, $failedController) = mutasi_run('reject_mutasi', array($txFail => true), $rejectPost);
    $b2ScenarioCount++;
    check($event['status'] === 0 && json_decode($output, true)['status'] === 2 && !$failedController->db->committed, 'reject_mutasi: ' . $txFail);
}

// Writer safe on reject
foreach (array('writer_failure', 'writer_exception') as $writer) {
    list($event, $output, $controller) = mutasi_run('reject_mutasi', array($writer => true), $rejectPost);
    $b2ScenarioCount++;
    check($event['status'] === 1 && json_decode($output, true)['status'] === 1 && $controller->db->committed, 'reject_mutasi: writer safe');
}

// 5. Save_transaksi across targets & transaction types
$targets = array('accounting_stm' => DBACC_STM, 'accounting_vuca' => DBACC_VUCA, 'accounting_sustain' => DBACC_SUSTAIN);
$types = array('keluar', 'terima', 'lain');
$currencies = array('IDR', 'USD');

foreach ($targets as $group => $schema) {
    foreach ($types as $jenis) {
        foreach ($currencies as $curr) {
            $transPost = array(
                'tgl_request' => '2026-10-13',
                'dari' => '1101-01',
                'ke' => '1101-02',
                'jenis_transaksi' => $jenis,
                'target_accounting' => $group,
                'matauang' => $curr,
                'kurs' => '1',
                'nilai' => '500,000',
                'transaksi' => '500,000',
                'keterangan' => 'PRIVATE Keterangan',
                'terbilang' => 'PRIVATE Terbilang',
            );

            list($event, $output, $controller, $queries, $writes) = mutasi_run('save_transaksi', array('parent_target' => $group), $transPost);
            $b2ScenarioCount++;
            check($event['status'] === 1 && json_decode($output, true)['status'] === 1 && $controller->db->committed, 'save_transaksi success: ' . $group . '/' . $jenis);
            check(in_array('trans_commit', $event['calls_at_write'], true), 'save_transaksi: audit after commit');
            check($event['context']['data']['transaction_type'] === $jenis, 'save_transaksi: transaction_type recorded');

            if ($jenis === 'keluar') {
                $tables = array_column(array_column($controller->db->writes, 1), 0);
                check(in_array($schema . '.japh', $tables, true) && in_array($schema . '.jurnal', $tables, true), 'save_transaksi keluar wrote to japh and jurnal');
            } elseif ($jenis === 'terima') {
                $tables = array_column(array_column($controller->db->writes, 1), 0);
                check(in_array($schema . '.jarh', $tables, true) && in_array($schema . '.jurnal', $tables, true), 'save_transaksi terima wrote to jarh and jurnal');
            }

            // Write failures
            for ($w = 1; $w <= $writes; $w++) {
                list($event, $output, $failedController) = mutasi_run('save_transaksi', array('parent_target' => $group, 'fail_write' => $w), $transPost);
                $b2ScenarioCount++;
                check($event['status'] === 0 && json_decode($output, true)['status'] === 2 && !$failedController->db->committed, 'save_transaksi fail_write ' . $w);
            }

            // Query failures
            for ($q = 1; $q <= $queries; $q++) {
                list($event, $output, $failedController) = mutasi_run('save_transaksi', array('parent_target' => $group, 'fail_query' => $q), $transPost);
                $b2ScenarioCount++;
                check($event['status'] === 0 && json_decode($output, true)['status'] === 2 && !$failedController->db->committed, 'save_transaksi fail_query ' . $q);
            }
        }
    }
}

// Failures for save_transaksi: invalid target, missing inputs, etc.
$baseTransPost = array(
    'tgl_request' => '2026-10-13',
    'dari' => '1101-01',
    'ke' => '1101-02',
    'jenis_transaksi' => 'keluar',
    'target_accounting' => 'accounting_stm',
    'matauang' => 'IDR',
    'nilai' => '100',
    'transaksi' => '100'
);

foreach (array('tgl_request', 'dari', 'ke', 'jenis_transaksi', 'matauang', 'nilai', 'transaksi') as $missingKey) {
    $badPost = $baseTransPost;
    $badPost[$missingKey] = '';
    list($event, $output) = mutasi_run('save_transaksi', array(), $badPost);
    $b2ScenarioCount++;
    check($event['status'] === 0 && json_decode($output, true)['status'] === 2, 'save_transaksi missing: ' . $missingKey);
}

// Invalid target
foreach (array('', 'invalid_group', null) as $badTarget) {
    $badPost = $baseTransPost;
    $badPost['target_accounting'] = $badTarget;
    list($event, $output) = mutasi_run('save_transaksi', array(), $badPost);
    $b2ScenarioCount++;
    check($event['status'] === 0 && json_decode($output, true)['status'] === 2, 'save_transaksi bad target: ' . $badTarget);
}

// Connection failure
list($event, $output) = mutasi_run('save_transaksi', array('connection_failure' => true), $baseTransPost);
$b2ScenarioCount++;
check($event['status'] === 0 && json_decode($output, true)['status'] === 2, 'save_transaksi connection failure');

// Missing COA
foreach (array('1101-01', '1101-02') as $missingCoa) {
    list($event, $output) = mutasi_run('save_transaksi', array('missing_coa' => $missingCoa), $baseTransPost);
    $b2ScenarioCount++;
    check($event['status'] === 0 && json_decode($output, true)['status'] === 2, 'save_transaksi missing COA: ' . $missingCoa);
}

// Transaction failures on save_transaksi
foreach (array('begin_failure', 'status_failure', 'commit_failure') as $txFail) {
    list($event, $output, $failedController) = mutasi_run('save_transaksi', array($txFail => true), $baseTransPost);
    $b2ScenarioCount++;
    check($event['status'] === 0 && json_decode($output, true)['status'] === 2 && !$failedController->db->committed, 'save_transaksi ' . $txFail);
}

// Writer safety
foreach (array('writer_failure', 'writer_exception') as $writer) {
    list($event, $output, $controller) = mutasi_run('save_transaksi', array($writer => true), $baseTransPost);
    $b2ScenarioCount++;
    check($event['status'] === 1 && json_decode($output, true)['status'] === 1 && $controller->db->committed, 'save_transaksi writer safe');
}

// 6. Direct invocation of save_jurnal_BUM and save_jurnal_BUK as endpoints
foreach (array('save_jurnal_BUM', 'save_jurnal_BUK') as $journalMethod) {
    list($event, $output, $controller) = mutasi_run($journalMethod, array('parent_target' => 'accounting_stm'), array(), array('TR-1'));
    $b2ScenarioCount++;
    check($event['status'] === 1 && $event['context']['methode'] === $journalMethod, $journalMethod . ': direct endpoint success');
    check($event['context']['data']['outcome'] === 'saved', $journalMethod . ': outcome saved');

    // Missing admin mutasi doc
    list($event, $output) = mutasi_run($journalMethod, array('missing_table' => 'tr_request_mutasi_admin'), array(), array('TR-1'));
    $b2ScenarioCount++;
    check($event['status'] === 0 && $event['context']['data']['reason'] === 'not_found', $journalMethod . ': missing doc');

    // Invalid target in doc
    list($event, $output) = mutasi_run($journalMethod, array('parent_target' => 'invalid_target'), array(), array('TR-1'));
    $b2ScenarioCount++;
    check($event['status'] === 0 && $event['context']['data']['reason'] === 'target_unavailable', $journalMethod . ': target unavailable');

    // Fail query
    list($event, $output) = mutasi_run($journalMethod, array('parent_target' => 'accounting_stm', 'fail_query' => 1, 'query_false' => true), array(), array('TR-1'));
    $b2ScenarioCount++;
    check($event['status'] === 0, $journalMethod . ': fail query');

    // Fail write
    list($event, $output) = mutasi_run($journalMethod, array('parent_target' => 'accounting_stm', 'fail_write' => 1), array(), array('TR-1'));
    $b2ScenarioCount++;
    check($event['status'] === 0, $journalMethod . ': fail write');
}

// 7. Verify single audit on delegated call (save_transaksi -> save_jurnal_BUK/BUM)
list($event) = mutasi_run('save_transaksi', array('parent_target' => 'accounting_stm'), $baseTransPost);
$b2ScenarioCount++;
check($event['context']['methode'] === 'save_transaksi', 'Delegated journal does not overwrite save_transaksi scope');

// 8. Pending endpoint check: all endpoints in Request_mutasi instrumented

// 9. Subprocess shutdown tests
foreach (array('--mutasi2-abort-read', '--mutasi2-abort-write') as $arg) {
    $lines = array();
    $exitCode = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($arg), $lines, $exitCode);
    $auditLines = array_values(array_filter($lines, function ($line) { return strpos($line, 'AUDIT:') === 0; }));
    check($exitCode === 0 && count($auditLines) === 1, 'Batch 2 shutdown count for ' . $arg);
    $event = json_decode(substr($auditLines[0], 6), true);
    check($event['status'] === 0 && $event['context']['data']['outcome'] === 'interrupted', 'Batch 2 shutdown interrupted for ' . $arg);
    $b2ScenarioCount++;
}

// 10. Constructor check
$events = array();
$ci = new Request_mutasi();
check(!isset($ci->module_audit_recorder) && !$events, 'Constructor does not activate recorder');
$b2ScenarioCount++;

echo 'PASS Request Mutasi batch 2: ' . $b2ScenarioCount . " fixture scenarios + 2 shutdown subprocesses\n";
