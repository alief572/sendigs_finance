<?php
// Peta Activity Log Kwitansi Deposit: terbit, posting, cetak, gagal, ditolak, dan penerusan id baru dari controller.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBCNL', 'consultant');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require APPPATH . 'libraries/Document_activity.php';
class Admin_Controller {}
require APPPATH . 'modules/kwitansi_deposit/controllers/Kwitansi_deposit.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$db->query("ATTACH DATABASE ':memory:' AS consultant");
$db->query('CREATE TABLE consultant.kons_tr_company (id INTEGER PRIMARY KEY, nm_company TEXT)');
$db->query("INSERT INTO consultant.kons_tr_company VALUES (7, 'PT STM')");
$db->query('CREATE TABLE tr_kwitansi_deposit (id INTEGER PRIMARY KEY, no_kwitansi TEXT, tanggal_kwitansi TEXT, nm_customer TEXT, id_company TEXT, id_spk_penawaran TEXT, spk_snapshot TEXT, nilai_kwitansi TEXT, status TEXT, keterangan TEXT)');
$db->query('CREATE TABLE tr_customer_deposit (id INTEGER PRIMARY KEY, no_deposit TEXT, no_referensi TEXT, nominal_awal TEXT, sisa_saldo TEXT, status TEXT)');
$db->query('CREATE TABLE tr_invoicing (id TEXT PRIMARY KEY, no_invoice TEXT, print_keterangan TEXT)');
$db->query('CREATE TABLE tr_jurnal (id INTEGER PRIMARY KEY, no_transaksi TEXT, jenis_transaksi TEXT, coa TEXT, debit TEXT, kredit TEXT, sts TEXT)');
$db->query('CREATE TABLE tr_kartu_piutang (id INTEGER PRIMARY KEY, keterangan TEXT, nomor TEXT)');

$number = 'KD/2026/12/0001';
$create = function () use ($db, $number) {
    $db->insert('tr_kwitansi_deposit', array('id' => 1, 'no_kwitansi' => $number, 'tanggal_kwitansi' => '2026-12-25', 'nm_customer' => 'Customer A', 'id_company' => '7',
        'id_spk_penawaran' => 'SPK-ID', 'spk_snapshot' => json_encode(array('spk' => array('no_spk' => 'SPK-001'))), 'nilai_kwitansi' => '1500000.00', 'status' => 'MENUNGGU_PEMBAYARAN', 'keterangan' => 'DP'));
    $db->insert('tr_customer_deposit', array('id' => 1, 'no_deposit' => 'DEP/2026/12/0001', 'no_referensi' => $number, 'nominal_awal' => '1500000.00', 'sisa_saldo' => '1500000.00', 'status' => 'MENUNGGU_PEMBAYARAN'));
    $db->insert('tr_invoicing', array('id' => 'KD-x', 'no_invoice' => $number));
    $db->insert('tr_jurnal', array('id' => 11, 'no_transaksi' => $number, 'jenis_transaksi' => 'Kwitansi Deposit', 'coa' => '1102-01-01', 'debit' => '1500000.00', 'kredit' => '0.00', 'sts' => '0'));
    $db->insert('tr_jurnal', array('id' => 12, 'no_transaksi' => $number, 'jenis_transaksi' => 'Kwitansi Deposit', 'coa' => '2102-01-02', 'debit' => '0.00', 'kredit' => '1500000.00', 'sts' => '0'));
};

$map = require APPPATH . 'modules/kwitansi_deposit/libraries/Kwitansi_deposit_activity_map.php';
$activity = new Document_activity($db, $map);
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$numbers = function ($r) {
    $keys = array_map(function ($ref) { return $ref['ref_table'] . '|' . $ref['ref_id']; }, $r['refs'] ?? array());
    check($keys === array_unique($keys), 'Kunci log_refs bertabrakan');
    return array_column($r['refs'] ?? array(), 'ref_no');
};

// Terbit: gagal tidak bernomor; berhasil membawa nomor kwitansi dan voucher, tanpa baris ganda.
$activity->begin('save', array('nilai_kwitansi' => '1500000'));
check($activity->finish(0, array()) === array('action' => 'Tambah'), 'Gagal terbit harus tanpa dokumen');
$activity->begin('save', array('nilai_kwitansi' => '1500000'));
$create();
$r = $activity->finish(1, array('id' => 1));
check($r['action'] === 'Tambah' && $r['ref_no'] === $number && $numbers($r) === array($number, 'DEP/2026/12/0001'), 'Terbit: ' . implode(',', $numbers($r)));
foreach (array("Kwitansi $number|Company|>PT STM", "Kwitansi $number|No SPK|>SPK-001", "Kwitansi $number|Status|>Menunggu Pembayaran",
    "Kwitansi $number|Nilai kwitansi|>1,500,000", 'Voucher deposit DEP/2026/12/0001|Status|>Menunggu Pembayaran', "Jurnal $number 2102-01-02|Kredit|>1,500,000") as $line) {
    check(in_array($line, $lines($r), true), 'Terbit kurang ' . $line . ': ' . implode('; ', $lines($r)));
}
check(count($lines($r)) === count(array_unique($lines($r))), 'Terbit: baris ganda');

// Cetak: perubahan Keterangan Print tampil; cetak ulang tetap tercatat; bisa lewat id maupun nomor.
$activity->begin('print_kwitansi', array(), array('1'));
$db->update('tr_invoicing', array('print_keterangan' => 'Uang muka'), array('id' => 'KD-x'));
$r = $activity->finish(1, array());
check($r['action'] === 'Cetak' && $r['ref_no'] === $number && $lines($r) === array("Kwitansi $number|Keterangan print|>Uang muka"), 'Cetak: ' . implode('; ', $lines($r)));
$activity->begin('print_kwitansi', array(), array($number));
$r = $activity->finish(1, array());
check($r['action'] === 'Cetak' && $r['ref_no'] === $number && empty($r['read']) && !isset($r['changes']), 'Cetak ulang');
$activity->begin('print_kwitansi', array(), array(null));
check($activity->finish(0, array('reason' => 'not_found')) === array('action' => 'Cetak'), 'Cetak tanpa id');

// Posting: gagal tetap bernomor; ditolak; berhasil menampilkan status jurnal dan nomor accounting.
$activity->begin('post_journal', array('id' => '11'));
$r = $activity->finish(0, array('reason' => 'request_failed'));
check($r['action'] === 'Posting' && $r['ref_no'] === $number && !isset($r['changes']), 'Posting gagal');
$activity->begin('post_journal', array('id' => '11'));
check($activity->finish(0, array('reason' => 'permission_denied'))['action'] === 'Akses ditolak', 'Posting ditolak');
$activity->begin('post_journal', array('id' => '11'));
$db->update('tr_jurnal', array('sts' => '1'), array('no_transaksi' => $number));
$db->insert('tr_kartu_piutang', array('id' => 5, 'keterangan' => $number, 'nomor' => '101-AJV2600001'));
$r = $activity->finish(1, array());
check($r['ref_no'] === $number && $lines($r) === array(
    "Jurnal $number 1102-01-01|Status jurnal|Belum posting>Sudah posting",
    "Jurnal $number 2102-01-02|Status jurnal|Belum posting>Sudah posting",
    "Posting $number|No Kwitansi|>$number",
    "Posting $number|Nomor jurnal accounting|>101-AJV2600001",
), 'Posting: ' . implode('; ', $lines($r)));
$activity->begin('post_journal', array('id' => "1' OR 1"));
check($activity->finish(0, array()) === array('action' => 'Posting'), 'Id tidak valid harus tanpa dokumen');

// Halaman baca dan ekspor.
$activity->begin('detail', array(), array('1'));
check($activity->finish(1, array()) === array('read' => true), 'Detail harus dianggap baca');
$activity->begin('export_excel');
check($activity->finish(1, array()) === array('action' => 'Export'), 'Ekspor');

// Controller meneruskan id kwitansi baru ke peta.
$controller = (new ReflectionClass('Kwitansi_deposit'))->newInstanceWithoutConstructor();
$set = function ($name, $value) use ($controller) {
    $property = new ReflectionProperty($controller, $name);
    $property->setValue($controller, $value);
};
$activity->begin('save', array());
$set('documentActivity', $activity);
$set('createdKwitansi', array('id' => 1));
$context = new ReflectionMethod($controller, 'endpointContext');
$r = $context->invoke($controller, 1, array('outcome' => 'success'));
check(($r['ref_no'] ?? '') === $number, 'Id baru tidak diteruskan controller');

echo "PASS: terbit, cetak, posting, gagal, ditolak, baca, ekspor, controller\n";
