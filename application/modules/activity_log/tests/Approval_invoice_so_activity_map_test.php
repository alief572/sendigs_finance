<?php
// Peta Activity Log Approval Invoicing SO: nomor invoice, status sebelum -> sesudah, gagal, dan baca.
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
$db->query('CREATE TABLE tr_invoice_sales (id_invoice TEXT PRIMARY KEY, sts TEXT, app1_on TEXT)');
foreach (array('001/INV/2026' => null, '002/INV/2026' => '') as $id => $sts) {
    $db->insert('tr_invoice_sales', array('id_invoice' => $id, 'sts' => $sts));
}

$activity = new Document_activity($db, require APPPATH . 'modules/approval_invoice_so/libraries/Approval_invoice_so_activity_map.php');
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$run = function ($method, $id, $sts, $status = 1) use ($db, $activity) {
    $activity->begin($method, array('id_invoice' => $id));
    if ($sts !== null) { $db->where('id_invoice', $id)->update('tr_invoice_sales', array('sts' => $sts, 'app1_on' => '2026-12-25 10:00:00')); }
    return $activity->finish($status, array('id_invoice' => $id));
};

$r = $run('approve_invoice', '001/INV/2026', '1');
check($r['action'] === 'Setujui' && $r['ref_no'] === '001/INV/2026'
    && $r['refs'] === array(array('ref_table' => 'tr_invoice_sales', 'ref_id' => '001/INV/2026', 'ref_no' => '001/INV/2026')), 'Setujui: dokumen salah');
check($lines($r) === array('Invoice 001/INV/2026|Status approval|Menunggu approval>Disetujui'), 'Setujui: ' . implode('; ', $lines($r)));

$r = $run('reject_invoice', '002/INV/2026', '0');
check($r['action'] === 'Tolak' && $r['ref_no'] === '002/INV/2026'
    && $lines($r) === array('Invoice 002/INV/2026|Status approval|Menunggu approval>Ditolak'), 'Tolak: ' . implode('; ', $lines($r)));

// Gagal commit: tetap bernomor, tanpa perubahan.
$r = $run('reject_invoice', '001/INV/2026', null, 0);
check($r['action'] === 'Tolak' && $r['ref_no'] === '001/INV/2026' && !isset($r['changes']), 'Gagal harus tanpa perubahan');

// Disetujui ulang: aksinya tetap tercatat (bukan dianggap baca).
$r = $run('approve_invoice', '001/INV/2026', '1');
check($r['action'] === 'Setujui' && !isset($r['changes']) && !isset($r['read']), 'Setujui ulang harus tetap tercatat');

// Id tidak dikenal atau kosong: tanpa dokumen.
check($run('approve_invoice', 'TIDAK-ADA', null) === array('action' => 'Setujui'), 'Id tidak dikenal');
check($run('approve_invoice', '', null) === array('action' => 'Setujui'), 'Id kosong');

$activity->begin('index');
check($activity->finish(1, array()) === array('read' => true), 'Daftar harus dianggap baca');

echo "PASS: setujui, tolak, gagal, setujui ulang, id tidak dikenal, baca\n";
