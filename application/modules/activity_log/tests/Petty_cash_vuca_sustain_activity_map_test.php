<?php
// Peta Activity Log Petty Cash VUCA & Sustain: proses payment, gagal, ditolak, cetak, baca.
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
$db->query('CREATE TABLE tr_petty_cash_vuca_sustain (id INTEGER PRIMARY KEY, no_payment_hutang TEXT, no_pelaporan TEXT, company TEXT, grand_total TEXT, status TEXT)');
$db->query('CREATE TABLE request_payment (id INTEGER PRIMARY KEY, no_doc TEXT, keperluan TEXT, jumlah TEXT, tanggal TEXT, status TEXT)');
$db->insert('tr_petty_cash_vuca_sustain', array('id' => 1, 'no_payment_hutang' => 'PHP-2026-0001', 'no_pelaporan' => 'PLP-1', 'company' => 'VUCA', 'grand_total' => '2500', 'status' => 'draft'));

$activity = new Document_activity($db, require APPPATH . 'modules/petty_cash_vuca_sustain/libraries/Petty_cash_vuca_sustain_activity_map.php');
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$numbers = function ($r) {
    $keys = array_map(function ($ref) { return $ref['ref_table'] . '|' . $ref['ref_id']; }, $r['refs'] ?? array());
    check($keys === array_unique($keys), 'Kunci log_refs bertabrakan: ' . implode(',', $keys));
    return array_column($r['refs'] ?? array(), 'ref_no');
};

// Gagal dan ditolak tetap bernomor tanpa rincian.
$activity->begin('payment_hutang', array(), array('1'));
$r = $activity->finish(0, array());
check($r['action'] === 'Proses Payment' && $numbers($r) === array('PHP-2026-0001', 'PLP-1') && !isset($r['changes']), 'Gagal');
$activity->begin('payment_hutang', array(), array('1'));
$r = $activity->finish(0, array('reason' => 'permission_denied'));
check($r['action'] === 'Akses ditolak' && $r['ref_no'] === 'PHP-2026-0001', 'Ditolak');

// Sukses: status berubah dan baris Request Payment baru tampil.
$activity->begin('payment_hutang', array(), array('1'));
$db->where('id', 1)->update('tr_petty_cash_vuca_sustain', array('status' => 'waiting payment'));
$db->insert('request_payment', array('id' => 9, 'no_doc' => 'PHP-2026-0001', 'keperluan' => 'Payment Hutang', 'jumlah' => '2500', 'tanggal' => '2026-12-25', 'status' => '1'));
$r = $activity->finish(1, array('id' => '1'));
check($r['ref_no'] === 'PHP-2026-0001' && $numbers($r) === array('PHP-2026-0001', 'PLP-1'), 'Nomor: ' . implode(',', $numbers($r)));
check($lines($r) === array(
    'Request Payment PHP-2026-0001|Nomor dokumen|>PHP-2026-0001',
    'Request Payment PHP-2026-0001|Keperluan|>Payment Hutang',
    'Request Payment PHP-2026-0001|Jumlah|>2,500',
    'Request Payment PHP-2026-0001|Tanggal|>2026-12-25',
    'Request Payment PHP-2026-0001|Status|>Menunggu pembayaran',
    'Payment Hutang PHP-2026-0001|Status|Draft>Waiting Payment',
), 'Proses: ' . implode('; ', $lines($r)));

// Cetak bernomor; halaman baca tidak dicatat; id tidak valid tanpa dokumen.
$activity->begin('print_pdf', array(), array('1'));
$r = $activity->finish(1, array());
check($r['action'] === 'Cetak' && $numbers($r) === array('PHP-2026-0001', 'PLP-1') && !isset($r['changes']), 'Cetak');
foreach (array('index', 'get_data', 'view', 'confirm_payment') as $method) {
    $activity->begin($method, array(), array('1'));
    check($activity->finish(1, array()) === array('read' => true), $method . ' harus dianggap baca');
}
$activity->begin('payment_hutang', array(), array("1' OR 1"));
check($activity->finish(0, array()) === array('action' => 'Proses Payment'), 'Id tidak valid harus tanpa dokumen');

echo "PASS: proses payment, gagal, ditolak, cetak, baca, id tidak valid\n";
