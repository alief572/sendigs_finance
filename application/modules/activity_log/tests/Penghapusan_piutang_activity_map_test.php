<?php
// Peta Activity Log Penghapusan Piutang: pengajuan, revisi, pengembalian, approval, dan sambungan invoice.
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
$db->query('CREATE TABLE tr_penghapusan_piutang (id INTEGER PRIMARY KEY, no_doc TEXT, tgl_pengajuan TEXT, id_company TEXT, nm_customer TEXT, coa_biaya TEXT, nm_coa_biaya TEXT, keterangan TEXT, total TEXT, status TEXT, revision_note TEXT, no_jurnal TEXT)');
$db->query('CREATE TABLE tr_penghapusan_piutang_detail (id INTEGER PRIMARY KEY AUTOINCREMENT, id_header INTEGER, id_invoice TEXT, no_invoice TEXT, nilai_invoice TEXT, saldo_before TEXT)');
$db->query('CREATE TABLE tr_penghapusan_piutang_file (id INTEGER PRIMARY KEY AUTOINCREMENT, id_header INTEGER, path TEXT, nama TEXT, created_at TEXT)');
$db->query('CREATE TABLE tr_invoicing (id TEXT PRIMARY KEY, saldo_piutang TEXT)');
$db->insert('tr_invoicing', array('id' => 'A', 'saldo_piutang' => '100'));
$db->insert('tr_invoicing', array('id' => 'B', 'saldo_piutang' => '50'));
$detail = function ($invoice, $number, $amount) use ($db) {
    $db->insert('tr_penghapusan_piutang_detail', array('id_header' => 1, 'id_invoice' => $invoice, 'no_invoice' => $number, 'nilai_invoice' => $amount, 'saldo_before' => $amount));
};

$map = require APPPATH . 'modules/penghapusan_piutang/libraries/Penghapusan_piutang_activity_map.php';
$activity = new Document_activity($db, $map);
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$numbers = function ($r) {
    $keys = array_map(function ($ref) { return $ref['ref_table'] . '|' . $ref['ref_id']; }, $r['refs'] ?? array());
    check($keys === array_unique($keys), 'Kunci log_refs bertabrakan: ' . implode(',', $keys));
    return array_column($r['refs'] ?? array(), 'ref_no');
};
$has = function ($r, array $expected) use ($lines) {
    $missing = array_diff($expected, $lines($r));
    check(!$missing, 'Tidak tampil: ' . implode('; ', $missing) . ' dalam ' . implode('; ', $lines($r)));
};

// Pengajuan baru: nomor WO jadi dokumen utama, invoice ikut tersambung, path lampiran tidak dicatat.
$activity->begin('save', array('id' => '0'));
$db->insert('tr_penghapusan_piutang', array('id' => 1, 'no_doc' => '00001/WO/XII/26', 'tgl_pengajuan' => '2026-12-25', 'id_company' => '7', 'nm_customer' => 'PT A',
    'coa_biaya' => '6101', 'nm_coa_biaya' => 'Biaya Piutang', 'total' => '100', 'status' => 'PENDING'));
$detail('A', 'INV/1', '100');
$db->insert('tr_penghapusan_piutang_file', array('id_header' => 1, 'path' => 'uploads/rahasia.pdf', 'nama' => 'bukti.pdf', 'created_at' => '2026-12-25 08:00:00'));
$r = $activity->finish(1, array('id' => 1, 'no_doc' => '00001/WO/XII/26'));
check($r['ref_no'] === '00001/WO/XII/26' && $numbers($r) === array('00001/WO/XII/26', 'INV/1'), 'Nomor pengajuan: ' . implode(',', $numbers($r)));
$has($r, array('Pengajuan 00001/WO/XII/26|Company|>STM', 'Pengajuan 00001/WO/XII/26|Status|>Menunggu Approval',
    'Pengajuan 00001/WO/XII/26|COA biaya|>6101 - Biaya Piutang', 'Invoice INV/1|Piutang dihapus|>100', 'Lampiran bukti.pdf|Nama file|>bukti.pdf'));
check(strpos(json_encode($r), 'rahasia') === false, 'Path lampiran bocor');

// Dikembalikan: status dan alasan.
$activity->begin('kembalikan', array('id' => '1'));
$db->update('tr_penghapusan_piutang', array('status' => 'REVISI', 'revision_note' => 'Salah COA'), array('id' => 1));
$r = $activity->finish(1, array('no_doc' => '00001/WO/XII/26'));
check($r['action'] === 'Kembalikan' && $numbers($r) === array('00001/WO/XII/26', 'INV/1'), 'Kembalikan: dokumen salah');
check($lines($r) === array('Pengajuan 00001/WO/XII/26|Status|Menunggu Approval>Perlu Revisi', 'Pengajuan 00001/WO/XII/26|Alasan pengembalian|>Salah COA'), 'Kembalikan: ' . implode('; ', $lines($r)));

// Revisi: detail dihapus lalu diisi ulang; invoice lama dan baru tersambung.
$activity->begin('save', array('id' => '1'));
$db->update('tr_penghapusan_piutang', array('status' => 'PENDING', 'revision_note' => null, 'total' => '50'), array('id' => 1));
$db->delete('tr_penghapusan_piutang_detail', array('id_header' => 1));
$detail('B', 'INV/2', '50');
$r = $activity->finish(1, array('id' => 1, 'no_doc' => '00001/WO/XII/26'));
check($r['action'] === 'Edit' && $numbers($r) === array('00001/WO/XII/26', 'INV/2', 'INV/1'), 'Revisi: ' . $r['action'] . ' ' . implode(',', $numbers($r)));
$has($r, array('Pengajuan 00001/WO/XII/26|Total dihapus|100>50', 'Invoice INV/1|Piutang dihapus|100>', 'Invoice INV/2|Piutang dihapus|>50'));

// Lampiran diganti file bernama sama tetap tercatat.
$activity->begin('save', array('id' => '1'));
$db->delete('tr_penghapusan_piutang_file', array('id_header' => 1));
$db->insert('tr_penghapusan_piutang_file', array('id_header' => 1, 'path' => 'uploads/baru.pdf', 'nama' => 'bukti.pdf', 'created_at' => '2026-12-25 09:00:00'));
$r = $activity->finish(1, array('id' => 1, 'no_doc' => '00001/WO/XII/26'));
check(empty($r['read']) && $lines($r) === array('Lampiran bukti.pdf|Diunggah|2026-12-25 08:00:00>2026-12-25 09:00:00'), 'Ganti lampiran: ' . implode('; ', $lines($r)));

// Approval gagal: tetap bernomor, tanpa rincian.
$activity->begin('approve', array('id' => '1'));
$r = $activity->finish(0, array());
check($r['action'] === 'Setujui' && $r['ref_no'] === '00001/WO/XII/26' && !isset($r['changes']), 'Approval gagal salah');

// Approval sukses: status, nomor jurnal, dan sisa piutang invoice.
$activity->begin('approve', array('id' => '1'));
$db->update('tr_invoicing', array('saldo_piutang' => '0'), array('id' => 'B'));
$db->update('tr_penghapusan_piutang', array('status' => 'APPROVED', 'no_jurnal' => '00001-AJV-XII-26'), array('id' => 1));
$r = $activity->finish(1, array('no_doc' => '00001/WO/XII/26'));
check($lines($r) === array(
    'Pengajuan 00001/WO/XII/26|Status|Menunggu Approval>Disetujui',
    'Pengajuan 00001/WO/XII/26|No jurnal|>00001-AJV-XII-26',
    'Invoice INV/2|Sisa piutang invoice|50>0',
), 'Approval: ' . implode('; ', $lines($r)));

// Ditolak, id tidak valid, baca, ekspor.
$activity->begin('approve', array('id' => '1'));
check($activity->finish(0, array('reason' => 'permission_denied'))['action'] === 'Akses ditolak', 'Akses ditolak salah');
$activity->begin('approve', array('id' => array('1')));
check($activity->finish(0, array()) === array('action' => 'Setujui'), 'Id tidak valid harus tanpa dokumen');
foreach (array('index', 'add', 'edit', 'customers', 'invoices', 'view', 'approval') as $method) {
    $activity->begin($method);
    check($activity->finish(1, array()) === array('read' => true), $method . ' harus dianggap baca');
}
foreach (array('export', 'file') as $method) {
    $activity->begin($method);
    check($activity->finish(1, array()) === array('action' => 'Export'), $method . ' harus ekspor');
}

echo "PASS: pengajuan, kembalikan, revisi, approval, ditolak, baca, ekspor\n";
