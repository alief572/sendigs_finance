<?php
// Peta Activity Log Alokasi Kalibrasi: upload (header dan baris baru), simpan alokasi per baris, gagal, dan baca.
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
$db->query('CREATE TABLE tr_alokasi (id TEXT PRIMARY KEY, tipe_bank INT, jenis_bank INT, account_no TEXT, tanggal_transaksi_from TEXT, tanggal_transaksi_to TEXT,
    saldo_awal NUMERIC, total_debit NUMERIC, total_credit NUMERIC, saldo_akhir NUMERIC, status_alokasi TEXT)');
$db->query('CREATE TABLE tr_alokasi_detail (id INTEGER PRIMARY KEY, id_header TEXT, tanggal_transaksi TEXT, keterangan TEXT, reference_no TEXT,
    nominal_debit NUMERIC, nominal_kredit NUMERIC, saldo NUMERIC, sts TEXT)');
$db->query('CREATE TABLE ms_bank (id INTEGER PRIMARY KEY, nama TEXT)');
$db->query('CREATE TABLE list_bank (id INTEGER PRIMARY KEY, nama_bank TEXT)');
$db->insert('ms_bank', array('id' => 18, 'nama' => 'Operasional'));
$db->insert('list_bank', array('id' => 7, 'nama_bank' => 'BCA'));
$number = '001/RKN-KRG/XII/26';

$activity = new Document_activity($db, require APPPATH . 'modules/alokasi_kalibrasi/libraries/Alokasi_kalibrasi_activity_map.php');
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$header = array(array('ref_table' => 'tr_alokasi', 'ref_id' => $number, 'ref_no' => $number));

// Upload: nomor dari hasil controller; header dan baris baru tampil satu kali.
$activity->begin('upload_rekening_koran', array('bank' => '18', 'jenis_bank' => '7'));
$db->insert('tr_alokasi', array('id' => $number, 'tipe_bank' => 18, 'jenis_bank' => 7, 'account_no' => '1234567890', 'status_alokasi' => '1', 'total_debit' => 25));
foreach (array(1 => 10, 2 => 15) as $id => $amount) {
    $db->insert('tr_alokasi_detail', array('id' => $id, 'id_header' => $number, 'tanggal_transaksi' => '2026-12-25', 'keterangan' => 'PRIVATE KET',
        'reference_no' => $id === 1 ? 'R1' : '', 'nominal_debit' => $amount, 'sts' => '0'));
}
$r = $activity->finish(1, array('id_header' => $number, 'row_count' => 2, 'outcome' => 'committed'));
check($r['action'] === 'Tambah' && $r['ref_no'] === $number && $r['refs'] === $header, 'Upload: dokumen salah');
$all = $lines($r);
foreach (array("Alokasi $number|No. Alokasi|>$number", "Alokasi $number|Rekening Bank|>Operasional", "Alokasi $number|Bank|>BCA",
    "Alokasi $number|No. Rekening|>******7890", "Alokasi $number|Status|>Belum Selesai", "Mutasi $number R1 Rp 10.00 (saldo 0.00)|Debit|>10",
    "Mutasi $number 2026-12-25 Rp 15.00 (saldo 0.00)|Status Alokasi|>Open") as $line) {
    check(in_array($line, $all, true), 'Upload tanpa: ' . $line . ' / ' . implode('; ', $all));
}
check($all === array_unique($all) && strpos(json_encode($r), 'PRIVATE') === false && strpos(json_encode($r), '1234567890') === false, 'Upload: ganda atau bocor');

// Upload gagal: tidak ada nomor yang diakui.
$activity->begin('upload_rekening_koran', array('bank' => '18'));
check($activity->finish(0, array('id_header' => $number, 'reason' => 'commit_failed')) === array('action' => 'Tambah'), 'Upload gagal harus tanpa dokumen');

// Simpan alokasi: id baris, nomor dari header, status tampil sebagai nama.
$activity->begin('save_alokasi', array('id' => '1', 'action_1' => '5'));
$db->where('id', 1)->update('tr_alokasi_detail', array('sts' => '5'));
$r = $activity->finish(1, array('id' => '1', 'outcome' => 'committed'));
check($r['action'] === 'Edit' && $r['refs'] === $header && $lines($r) === array("Mutasi $number R1 Rp 10.00 (saldo 0.00)|Status Alokasi|Open>Transaksi Bank"), 'Simpan: ' . implode('; ', $lines($r)));

// Tanpa perubahan tidak dicatat; gagal tetap bernomor.
$activity->begin('save_alokasi', array('id' => '1'));
check(($activity->finish(1, array('outcome' => 'no_change'))['read'] ?? false) === true, 'Simpan tanpa perubahan');
$activity->begin('save_alokasi', array('id' => '2'));
$r = $activity->finish(0, array('reason' => 'write_failed'));
check($r['ref_no'] === $number && !isset($r['changes']) && !isset($r['read']), 'Simpan gagal');

// Id tidak valid, akses ditolak, dan baca.
$activity->begin('save_alokasi', array('id' => array('x')));
check($activity->finish(0, array('reason' => 'invalid_id')) === array('action' => 'Edit'), 'Id tidak valid harus tanpa dokumen');
$activity->begin('save_alokasi', array('id' => '1'));
check($activity->finish(0, array('reason' => 'permission_denied'))['action'] === 'Akses ditolak', 'Akses ditolak');
$activity->begin('get_alokasi_detail', array('id' => '1'));
check($activity->finish(1, array()) === array('read' => true), 'Detail harus dianggap baca');

echo "PASS: upload, upload gagal, simpan, tanpa perubahan, gagal, id tidak valid, akses ditolak, baca\n";
