<?php
// Peta Activity Log Jurnal All: nomor dokumen per jenis, hutang gabungan, revisi, dan gagal posting.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require APPPATH . 'libraries/Document_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
// Anggota kelompok hutang berasal dari model Jurnal All; di sini tiruannya.
function get_instance() {
    return (object) array('Jurnal_all_model' => new class {
        public function debt_groups($fresh) { return $this; }
        public function find($id) { return array('header' => array('display_no_transaksi' => 'BK-4'), 'members' => array(array('no_transaksi' => 'BK-3'), array('no_transaksi' => 'BK-4'))); }
    });
}

$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$db->query('CREATE TABLE tr_jurnal (id INTEGER PRIMARY KEY, no_transaksi TEXT, jenis_transaksi TEXT, coa TEXT, sts TEXT, alasan_revisi TEXT)');
$db->query('CREATE TABLE tr_jurnal_postings (group_key TEXT PRIMARY KEY, no_transaksi TEXT, accounting_numbers TEXT)');
$db->query('CREATE TABLE tr_invoicing (id TEXT PRIMARY KEY, no_invoice TEXT)');
$db->insert('tr_invoicing', array('id' => 'INV-ID-1', 'no_invoice' => '001/STM/2026'));
$row = function ($id, $number, $type, $coa) use ($db) {
    $db->insert('tr_jurnal', array('id' => $id, 'no_transaksi' => $number, 'jenis_transaksi' => $type, 'coa' => $coa, 'sts' => '0'));
};
$row(1, 'INV-ID-1', 'Invoicing', '1102');
$row(2, 'INV-ID-1', 'Invoicing', '4101');
$row(3, 'BK-1,BK-2', 'Refill Pettycash', '1101');
$row(4, 'BK-3', 'Payment Hutang Petty Cash', '2103');
$row(5, 'BK-4', 'Payment Hutang Petty Cash', '1101');

$map = require APPPATH . 'modules/jurnal_all/libraries/Jurnal_all_activity_map.php';
$activity = new Document_activity($db, $map);
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$numbers = function ($r) {
    // log_refs hanya menyimpan satu baris per (tabel, id), jadi kuncinya harus beda per nomor.
    $keys = array_map(function ($ref) { return $ref['ref_table'] . '|' . $ref['ref_id']; }, $r['refs'] ?? array());
    check($keys === array_unique($keys), 'Kunci log_refs bertabrakan: ' . implode(',', $keys));
    return array_column($r['refs'] ?? array(), 'ref_no');
};
$post = function ($ids, $key, $number) use ($db) {
    $db->where_in('id', $ids)->update('tr_jurnal', array('sts' => '1'));
    $db->insert('tr_jurnal_postings', array('group_key' => $key, 'no_transaksi' => $number, 'accounting_numbers' => '[{"company":"7","number":"101-' . $key . '"}]'));
};

// Invoicing: id internal diganti nomor invoice; nomor accounting ikut tampil.
$activity->begin('save_posting_jurnal', array('id' => '1'));
$post(array(1, 2), 'k1', 'INV-ID-1');
$r = $activity->finish(1, array());
check($r['action'] === 'Posting' && $r['ref_no'] === '001/STM/2026' && $numbers($r) === array('001/STM/2026'), 'Nomor invoice salah');
check($lines($r) === array(
    'Jurnal 001/STM/2026 1102|Status jurnal|Belum posting>Sudah posting',
    'Jurnal 001/STM/2026 4101|Status jurnal|Belum posting>Sudah posting',
    'Posting 001/STM/2026|Nomor jurnal accounting|>101-k1',
), 'Posting invoicing: ' . implode('; ', $lines($r)));

// Voucher gabungan tersambung ke riwayat tiap voucher; gagal posting tetap bernomor.
$activity->begin('save_posting_jurnal', array('id' => '3'));
$r = $activity->finish(0, array());
check($numbers($r) === array('BK-1', 'BK-2') && !isset($r['changes']), 'Voucher gabungan: ' . implode(',', $numbers($r)));

// Hutang gabungan: baris voucher lain dalam kelompok ikut tampil dengan nomornya sendiri.
$activity->begin('save_posting_jurnal', array('id' => '4'));
$post(array(4, 5), 'k3', 'BK-3');
$r = $activity->finish(1, array());
check($r['ref_no'] === 'BK-4' && $numbers($r) === array('BK-4', 'BK-3') && in_array('Jurnal BK-3 2103|Status jurnal|Belum posting>Sudah posting', $lines($r), true)
    && in_array('Jurnal BK-4 1101|Status jurnal|Belum posting>Sudah posting', $lines($r), true), 'Hutang gabungan: ' . implode(',', $numbers($r)) . ' / ' . implode('; ', $lines($r)));

// Revisi: status kosong dengan alasan dikenali sebagai permintaan revisi.
$db->where_in('id', array(1, 2))->update('tr_jurnal', array('sts' => '0'));
$activity->begin('revisi_jurnal', array('id' => '1'));
$db->where('id', 1)->update('tr_jurnal', array('sts' => '', 'alasan_revisi' => 'Salah COA'));
$r = $activity->finish(1, array());
check($r['action'] === 'Revisi' && $lines($r) === array(
    'Jurnal 001/STM/2026 1102|Status jurnal|Belum posting>Diminta revisi',
    'Jurnal 001/STM/2026 1102|Alasan revisi|>Salah COA',
), 'Revisi: ' . implode('; ', $lines($r)));

// Id tidak valid dan halaman baca tidak menghasilkan dokumen.
$activity->begin('save_posting_jurnal', array('id' => "1' OR 1"));
check($activity->finish(0, array()) === array('action' => 'Posting'), 'Id tidak valid harus tanpa dokumen');
$activity->begin('get_data_jurnal');
check($activity->finish(1, array()) === array('read' => true), 'Daftar harus dianggap baca');

echo "PASS: invoicing, voucher gabungan, hutang gabungan, revisi, id tidak valid, baca\n";
