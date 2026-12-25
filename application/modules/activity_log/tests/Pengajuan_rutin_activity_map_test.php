<?php
// Peta Activity Log Pembayaran Periodik: batch baru, revisi item ditolak, edit, approval, tutup, hapus.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBHRIS', 'hris');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require APPPATH . 'libraries/Document_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$db->query("ATTACH ':memory:' AS hris");
$db->query('CREATE TABLE hris.departments (id TEXT, name TEXT)');
$db->query("INSERT INTO hris.departments VALUES ('DEP-1', 'Finance')");
$db->query('CREATE TABLE tr_pengajuan_rutin (id INTEGER PRIMARY KEY, no_doc TEXT, departement TEXT, periode TEXT, status INTEGER DEFAULT 0, sts_reject INTEGER, reject_ket TEXT)');
$db->query('CREATE TABLE tr_pengajuan_rutin_detail (id INTEGER PRIMARY KEY, no_doc TEXT, no_item TEXT, nama TEXT, nilai REAL, keterangan TEXT, bank_id TEXT, accnumber TEXT, accname TEXT,'
    . ' doc_file TEXT, item_status INTEGER DEFAULT 0, item_approved_by TEXT, item_reject_ket TEXT, revisi_dari TEXT, diajukan_ulang_sebagai TEXT, closed_note TEXT, closed_by TEXT)');
$header = function ($id, $no) use ($db) { $db->insert('tr_pengajuan_rutin', array('id' => $id, 'no_doc' => $no, 'departement' => 'DEP-1', 'periode' => '2026-11')); };
$item = function ($id, $batch, $no, $extra = array()) use ($db) {
    $db->insert('tr_pengajuan_rutin_detail', $extra + array('id' => $id, 'no_doc' => $batch, 'no_item' => $no, 'nama' => 'Sewa', 'nilai' => 100, 'accnumber' => '1234567890'));
};
$header(1, 'BP-1');
$item(1, 'BP-1', 'PI-1', array('item_status' => 8));

$map = require APPPATH . 'modules/pengajuan_rutin/libraries/Pengajuan_rutin_activity_map.php';
$activity = new Document_activity($db, $map);
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$has = function ($r, $line) use ($lines) { return in_array($line, $lines($r), true); };
$numbers = function ($r) {
    $keys = array_map(function ($ref) { return $ref['ref_table'] . '|' . $ref['ref_id']; }, $r['refs'] ?? array());
    check($keys === array_unique($keys), 'Kunci log_refs bertabrakan: ' . implode(',', $keys));
    return array_column($r['refs'] ?? array(), 'ref_no');
};

// Batch baru yang mengajukan ulang item ditolak: nomor batch utama, item baru dan item asal ikut tersambung.
$activity->begin('save_data', array('id' => ''));
$header(2, 'BP-2');
$item(2, 'BP-2', 'PI-2', array('revisi_dari' => 'PI-1'));
$r = $activity->finish(1, array('no_doc' => 'BP-2'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'BP-2' && $numbers($r) === array('BP-2', 'PI-2', 'PI-1'), 'Tambah: ' . implode(',', $numbers($r)));
check($has($r, 'Batch BP-2|Departemen|>Finance') && $has($r, 'Batch BP-2|Status batch|>Menunggu approval') && $has($r, 'Item PI-2|Perkiraan biaya|>100')
    && $has($r, 'Item PI-2|Revisi dari|>PI-1') && $has($r, 'Item PI-2|No. rekening|>******7890'), 'Tambah: ' . implode('; ', $lines($r)));
$activity->begin('save_data', array('id' => ''));
check($activity->finish(0, array()) === array('action' => 'Tambah'), 'Tambah gagal tanpa dokumen');

// Edit: nilai berubah dan item baru; simpan tanpa perubahan tidak dicatat.
$activity->begin('save_data', array('id' => '2'));
$db->update('tr_pengajuan_rutin_detail', array('nilai' => 90), array('id' => 2));
$item(3, 'BP-2', 'PI-3');
$r = $activity->finish(1, array('no_doc' => 'BP-2'));
check($r['action'] === 'Edit' && $has($r, 'Item PI-2|Perkiraan biaya|100>90') && $has($r, 'Item PI-3|No. item|>PI-3') && in_array('PI-3', $numbers($r), true), 'Edit: ' . implode('; ', $lines($r)));
$activity->begin('save_data', array('id' => '2'));
$r = $activity->finish(1, array('no_doc' => 'BP-2'));
check(!empty($r['read']), 'Edit tanpa perubahan harus dilewati');

// Approval: status item dan batch tampil sebagai nama.
$activity->begin('save_decision', array('id' => '2'));
$db->update('tr_pengajuan_rutin_detail', array('item_status' => 1, 'item_approved_by' => 'Direktur'), array('id' => 2));
$db->update('tr_pengajuan_rutin_detail', array('item_status' => 8, 'item_reject_ket' => 'Salah'), array('id' => 3));
$db->update('tr_pengajuan_rutin', array('status' => 1), array('id' => 2));
$r = $activity->finish(1, array());
check($r['action'] === 'Approval' && $has($r, 'Batch BP-2|Status batch|Menunggu approval>Disetujui') && $has($r, 'Item PI-2|Status item|Menunggu approval>Disetujui')
    && $has($r, 'Item PI-3|Status item|Menunggu approval>Ditolak') && $has($r, 'Item PI-3|Alasan reject|>Salah'), 'Approval: ' . implode('; ', $lines($r)));

// Tutup item: hanya item itu, dengan nomor batch sebagai dokumen utama.
$activity->begin('close_item', array('no_item' => 'PI-3'));
$db->update('tr_pengajuan_rutin_detail', array('closed_note' => 'Batal', 'closed_by' => 'User Contoh'), array('id' => 3));
$r = $activity->finish(1, array());
check($r['action'] === 'Tutup' && $r['ref_no'] === 'BP-2' && $numbers($r) === array('BP-2', 'PI-3') && $lines($r) === array('Item PI-3|Alasan ditutup|>Batal', 'Item PI-3|Ditutup oleh|>User Contoh'),
    'Tutup: ' . implode('; ', $lines($r)));
$activity->begin('close_item', array('no_item' => 'PI-3'));
$r = $activity->finish(0, array('outcome' => 'forbidden'));
check($r['action'] === 'Akses ditolak' && $r['ref_no'] === 'BP-2' && !isset($r['changes']), 'Ditolak: dokumen hilang');

// Hapus: isi lama tetap terlihat, item asal ikut tersambung.
$activity->begin('hapus_data', array(), array('BP-2'));
$db->delete('tr_pengajuan_rutin_detail', array('no_doc' => 'BP-2'));
$db->delete('tr_pengajuan_rutin', array('no_doc' => 'BP-2'));
$r = $activity->finish(1, array());
check($r['action'] === 'Hapus' && $r['ref_no'] === 'BP-2' && $numbers($r) === array('BP-2', 'PI-2', 'PI-3', 'PI-1') && $has($r, 'Item PI-2|Perkiraan biaya|90>'), 'Hapus: ' . implode('; ', $lines($r)));

// Item batch lama tanpa nomor item, id tidak valid, baca.
$header(3, 'PERIODIK-1');
$item(4, 'PERIODIK-1', null);
$activity->begin('save_decision', array('id' => '3'));
$db->update('tr_pengajuan_rutin_detail', array('item_status' => 1, 'no_item' => 'PI-4'), array('id' => 4));
$r = $activity->finish(1, array());
check($numbers($r) === array('PERIODIK-1', 'PI-4') && $has($r, 'Item PI-4|Status item|Menunggu approval>Disetujui'), 'Batch lama: ' . implode('; ', $lines($r)));
$activity->begin('save_decision', array('id' => "1' OR 1"));
check($activity->finish(0, array()) === array('action' => 'Approval'), 'Id tidak valid harus tanpa dokumen');
foreach ($map['reads'] as $read) {
    $activity->begin($read, array(), array('1'));
    check($activity->finish(1, array()) === array('read' => true), 'Harus dianggap baca: ' . $read);
}

echo "PASS: tambah, revisi, edit, approval, tutup, ditolak, hapus, batch lama, baca\n";
