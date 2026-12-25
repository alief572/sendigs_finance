<?php
// Activity Log Pembayaran, dengan query builder CI asli di SQLite memori.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require dirname(__DIR__) . '/libraries/Payment_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$db->query('CREATE TABLE payment_approve (id TEXT PRIMARY KEY, no_doc TEXT, status TEXT, id_payment TEXT, payment_bank TEXT)');
$db->query('CREATE TABLE tr_payment_paid (id TEXT PRIMARY KEY, bank_charge TEXT, admin_charge_bearer TEXT)');
$db->query('CREATE TABLE tr_bbk_voucher (id_payment TEXT, no_bbk TEXT)');
$db->query('CREATE TABLE tr_jurnal (id INTEGER PRIMARY KEY, no_transaksi TEXT, coa TEXT, debit TEXT, kredit TEXT)');
$db->query('CREATE TABLE tr_rp_pengajuan_h (id INTEGER PRIMARY KEY, no_pengajuan TEXT)');
$db->query('CREATE TABLE tr_rp_pengajuan_d (id INTEGER PRIMARY KEY, id_pengajuan INTEGER, id_transfer INTEGER, no_dokumen TEXT, payment_approval_id TEXT)');
$db->query('CREATE TABLE tr_rp_transfer (id INTEGER PRIMARY KEY, id_pengajuan INTEGER)');
$db->insert('tr_rp_pengajuan_h', array('id' => 1, 'no_pengajuan' => 'PGJ-1'));
$db->insert('tr_rp_transfer', array('id' => 7, 'id_pengajuan' => 1));
foreach (array(array('11', 'ER-1'), array('12', 'PI-2'), array('13', 'ER-3'), array('14', 'ER-4')) as $p) { $db->insert('payment_approve', array('id' => $p[0], 'no_doc' => $p[1], 'status' => '1')); }
foreach (array(array(1, 7, 'ER-1', '11'), array(2, 7, 'PI-2', '12'), array(3, null, 'ER-4', null)) as $d) { $db->insert('tr_rp_pengajuan_d', array('id' => $d[0], 'id_pengajuan' => 1, 'id_transfer' => $d[1], 'no_dokumen' => $d[2], 'payment_approval_id' => $d[3])); }

$activity = new Payment_activity($db);
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$pay = function ($ids, $voucher) use ($db) {
    foreach ($ids as $id) { $db->update('payment_approve', array('status' => '2', 'id_payment' => $voucher, 'payment_bank' => '100'), array('id' => $id)); }
    $db->insert('tr_payment_paid', array('id' => $voucher, 'bank_charge' => '2500', 'admin_charge_bearer' => 'company'));
    $db->insert('tr_bbk_voucher', array('id_payment' => $voucher, 'no_bbk' => 'BBK-' . $voucher));
    $db->insert('tr_jurnal', array('no_transaksi' => $voucher, 'coa' => '1101-01', 'debit' => '0', 'kredit' => '100'));
};

// Bayar transfer: voucher jadi dokumen utama; dokumen, BBK, dan pengajuan masuk riwayat.
$activity->begin('save_transfer_payment', array('transfer_id' => 7), array());
$pay(array('11', '12'), 'BK--1226-0001');
$r = $activity->finish(1, array('transfer_id' => 7, 'payment_number' => 'BK--1226-0001'));
check($r['action'] === 'Bayar' && $r['ref_no'] === 'BK--1226-0001', 'Transfer: dokumen utama salah');
$numbers = array_column($r['refs'], 'ref_no'); sort($numbers);
check($numbers === array('BBK-BK--1226-0001', 'BK--1226-0001', 'ER-1', 'PGJ-1', 'PI-2'), 'Transfer: refs ' . implode(',', $numbers));
check(in_array('Payment ER-1|Status|Menunggu Dibayar>Dibayar', $lines($r), true) && in_array('Pembayaran BK--1226-0001|Admin Ditanggung|>Perusahaan', $lines($r), true)
    && in_array('Jurnal 1101-01|Kredit|>100', $lines($r), true), 'Transfer: nilai ' . implode('; ', $lines($r)));

// Draft (id 0): dokumen diambil dari isian, pengajuan dari dokumennya.
$activity->begin('save_transfer_payment', array('transfer_id' => 0), array('draft' => array('ids' => '14')));
$pay(array('14'), 'BK--1226-0002');
$r = $activity->finish(1, array('payment_number' => 'BK--1226-0002'));
check(in_array('PGJ-1', array_column($r['refs'], 'ref_no'), true) && in_array('Payment ER-4|Status|Menunggu Dibayar>Dibayar', $lines($r), true), 'Draft: salah ' . implode('; ', $lines($r)));

// Bayar jalur lama; unggahan sebagian gagal tetap menyimpan nilai.
$activity->begin('save_payment', array(), array('id_payment' => '13'));
$pay(array('13'), 'BK--1226-0003');
$r = $activity->finish(0, array('payment_number' => 'BK--1226-0003', 'outcome' => 'partial_upload_failure'));
check($r['action'] === 'Bayar' && $r['ref_no'] === 'BK--1226-0003' && in_array('Payment ER-3|No. Pembayaran|>BK--1226-0003', $lines($r), true), 'Jalur lama salah');

// Gagal: tetap terhubung ke dokumen, tanpa nilai.
$activity->begin('save_payment', array(), array('id_payment' => '13'));
$r = $activity->finish(0, array('reason' => 'invalid_journal'));
check($r['action'] === 'Bayar' && $r['ref_no'] === 'ER-3' && !isset($r['changes']), 'Gagal salah');
$activity->begin('save_payment_new', array(), array());
$r = $activity->finish(1, array('payment_number' => 'PY-9'));
check($r['ref_no'] === 'PY-9' && !isset($r['changes']), 'Alur PO lama salah');

// Membaca: sukses tidak dicatat.
$activity->begin('check_payment', array(), array());
check($activity->finish(1, array()) === array('read' => true) && $activity->finish(0, array()) === array(), 'Baca salah');

// Setiap method yang dicatat controller harus terklasifikasi.
preg_match_all('/function (\w+)\([^)]*\)\s*\{[^}]*?\$this->beginAudit\(__FUNCTION__/s', file_get_contents(dirname(__DIR__) . '/controllers/Pembayaran_material.php'), $m);
$unknown = array_diff($m[1], Payment_activity::READS, array_keys(Payment_activity::WRITES));
check(count($m[1]) > 15 && !$unknown, 'Belum terklasifikasi: ' . implode(',', $unknown));
echo "PASS: bayar transfer, draft, jalur lama, gagal, baca, klasifikasi\n";
