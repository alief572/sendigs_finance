<?php
// Peta Activity Log Monitoring Piutang: cetak surat bernomor invoice, ekspor, dan baca.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require APPPATH . 'libraries/Document_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$db->query('CREATE TABLE tr_invoicing (id TEXT PRIMARY KEY, no_invoice TEXT)');
$db->insert('tr_invoicing', array('id' => 'ID-1', 'no_invoice' => '001/STM/2026'));

$activity = new Document_activity($db, require APPPATH . 'modules/monitoring_piutang/libraries/Monitoring_piutang_activity_map.php');

$activity->begin('surat', array(), array('ID-1'));
$r = $activity->finish(1, array());
check($r['action'] === 'Cetak' && $r['ref_no'] === '001/STM/2026' && !isset($r['changes']), 'Cetak salah');
$activity->begin('surat', array(), array('TIDAK-ADA'));
check($activity->finish(0, array()) === array('action' => 'Cetak'), 'Cetak gagal salah');
$activity->begin('export');
check($activity->finish(1, array()) === array('action' => 'Export'), 'Ekspor salah');
foreach (array('index', 'data', 'list_data', 'rekap_data', 'detail', 'bukti') as $method) {
    $activity->begin($method, array(), array('ID-1'));
    check($activity->finish(1, array()) === array('read' => true), $method . ' harus dianggap baca');
}

echo "PASS: cetak surat, ekspor, baca\n";
