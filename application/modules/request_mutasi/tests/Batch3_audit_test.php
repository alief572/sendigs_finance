<?php
define('AUDIT_FIXTURE_ONLY', true);
define('MUTASI_FIXTURE_ONLY', true);
require __DIR__ . '/Batch1_audit_test.php';

$child = $argv[1] ?? '';
if ($child === '--mutasi3-abort-read') {
    mutasi_run('getMataUangByKode', array('abort_query' => 1), array(), array('USD'));
    exit;
}

$b3ScenarioCount = 0;

// 1. Success lookup: currency found in DB
foreach (array('USD', 'IDR') as $currency) {
    list($event, $output, $controller, $queries) = mutasi_run('getMataUangByKode', array('currency' => $currency), array(), array($currency));
    $b3ScenarioCount++;
    check($event['status'] === 1, 'getMataUangByKode: success status');
    check($event['context']['module'] === 'request_mutasi', 'getMataUangByKode: module attribution');
    check($event['context']['methode'] === 'getMataUangByKode', 'getMataUangByKode: method attribution');
    check($event['context']['data']['outcome'] === 'found', 'getMataUangByKode: outcome found');
    check($event['context']['data']['currency'] === $currency, 'getMataUangByKode: currency metadata');
    check($GLOBALS['mutasiLastReturn'] === $currency, 'getMataUangByKode: return value matched');
}

// 2. Lookup when record not found in DB
list($event, $output, $controller) = mutasi_run('getMataUangByKode', array('empty' => true), array(), array('XYZ'));
$b3ScenarioCount++;
check($event['status'] === 1, 'getMataUangByKode: not found status is successful lookup');
check($event['context']['data']['outcome'] === 'not_found', 'getMataUangByKode: outcome not_found');
check($event['context']['data']['currency'] === 'XYZ', 'getMataUangByKode: currency metadata when not found');
check($GLOBALS['mutasiLastReturn'] === 'Tidak ditemukan', 'getMataUangByKode: return value when not found');

// 3. Lookup with empty currency code
foreach (array('', null) as $emptyCode) {
    list($event, $output, $controller) = mutasi_run('getMataUangByKode', array(), array(), array($emptyCode));
    $b3ScenarioCount++;
    check($event['status'] === 0, 'getMataUangByKode: empty code failure status');
    check($event['context']['data']['outcome'] === 'empty_code', 'getMataUangByKode: empty_code outcome');
    check($GLOBALS['mutasiLastReturn'] === 'Kode mata uang tidak boleh kosong!', 'getMataUangByKode: empty code message');
}

// 4. Query error handling
list($event, $output, $controller) = mutasi_run('getMataUangByKode', array('fail_query' => 1), array(), array('USD'));
$b3ScenarioCount++;
check($event['status'] === 0, 'getMataUangByKode: query failure status 0');
check($event['context']['data']['outcome'] === 'query_error', 'getMataUangByKode: query_error outcome');
check($GLOBALS['mutasiLastReturn'] === 'Tidak ditemukan', 'getMataUangByKode: query error return fallback');

list($event, $output, $controller) = mutasi_run('getMataUangByKode', array('fail_query' => 1, 'query_false' => true, 'expected_exception' => true), array(), array('USD'));
$b3ScenarioCount++;
check($event['status'] === 0, 'getMataUangByKode: query false failure status');

// 5. Writer failure resilience (audit logger failure must not break business response)
foreach (array('writer_failure', 'writer_exception') as $writer) {
    list($event, $output, $controller) = mutasi_run('getMataUangByKode', array($writer => true, 'currency' => 'USD'), array(), array('USD'));
    $b3ScenarioCount++;
    check($GLOBALS['mutasiLastReturn'] === 'USD', 'getMataUangByKode: business return unaffected by writer failure');
}

// 6. Delegated call test: when called internally by terbilang(), no duplicate audit scope
list($event, $output, $controller) = mutasi_run('terbilang', array(), array(), array());
$b3ScenarioCount++;
check($event['status'] === 1, 'terbilang delegated call: success');
check($event['context']['methode'] === 'terbilang', 'terbilang retains scope when calling getMataUangByKode');

// 7. Subprocess shutdown test
$lines = array();
$exitCode = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --mutasi3-abort-read', $lines, $exitCode);
$auditLines = array_values(array_filter($lines, function ($line) { return strpos($line, 'AUDIT:') === 0; }));
check($exitCode === 0, 'Subprocess exit 0');
check(count($auditLines) === 1, 'Subprocess exactly 1 audit event on query abort');
$shutdownEvent = json_decode(substr($auditLines[0], 6), true);
check($shutdownEvent['context']['methode'] === 'getMataUangByKode', 'Shutdown event method attribution');
check($shutdownEvent['status'] === 0, 'Shutdown event status 0');

echo "PASS Request Mutasi batch 3: {$b3ScenarioCount} fixture scenarios + 1 shutdown subprocess\n";
