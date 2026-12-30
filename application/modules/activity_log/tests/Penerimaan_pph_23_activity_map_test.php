<?php
// Peta Activity Log Bukti Potong PPh: draft, input, Close, pengembalian, cetak, berkas, gagal, dan ditolak.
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
$db->query('CREATE TABLE tr_penerimaan_piutang_detail (id INTEGER PRIMARY KEY, id_header TEXT, id_inv TEXT)');
$db->query('CREATE TABLE tr_invoicing (id TEXT PRIMARY KEY, no_invoice TEXT)');
$db->query('CREATE TABLE tr_pph_bukti_potong (id INTEGER PRIMARY KEY, no_record TEXT, id_detail_penerimaan INTEGER, no_bukti_potong TEXT, tanggal TEXT, npwp TEXT, nilai_pph TEXT, file TEXT, file_lain TEXT)');
$db->query('CREATE TABLE tr_pph_bukti_potong_draft (id INTEGER PRIMARY KEY, id_detail_penerimaan INTEGER, no_bukti_potong TEXT, tanggal TEXT, npwp TEXT, nilai TEXT, files TEXT)');
$db->query('CREATE TABLE tr_pph_tindak (id INTEGER PRIMARY KEY, id_detail_penerimaan INTEGER, status TEXT, alasan TEXT)');
$db->query('CREATE TABLE tr_pph_pengembalian (id INTEGER PRIMARY KEY, no_dokumen TEXT, id_detail_penerimaan INTEGER, tanggal_request TEXT, nominal TEXT, nm_customer TEXT, nm_company TEXT, bank TEXT, no_rekening TEXT, nama_rekening TEXT, keterangan TEXT)');
$db->insert('tr_invoicing', array('id' => 'ID-1', 'no_invoice' => '001/STM/2026'));
foreach (array(5, 6, 7) as $id) { $db->insert('tr_penerimaan_piutang_detail', array('id' => $id, 'id_header' => 'RKN-' . $id, 'id_inv' => 'ID-1')); }

$activity = new Document_activity($db, require APPPATH . 'modules/penerimaan_pph_23/libraries/Penerimaan_pph_23_activity_map.php');
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$numbers = function ($r) {
    $keys = array_map(function ($ref) { return $ref['ref_table'] . '|' . $ref['ref_id']; }, $r['refs'] ?? array());
    check($keys === array_unique($keys), 'Kunci log_refs bertabrakan: ' . implode(',', $keys));
    return array_column($r['refs'] ?? array(), 'ref_no');
};

// Draft pertama, ganti file (jumlah sama tetap terlihat), lalu simpan ulang tanpa perubahan.
$activity->begin('save_draft', array('id' => '5'));
$db->insert('tr_pph_bukti_potong_draft', array('id' => 1, 'id_detail_penerimaan' => 5, 'no_bukti_potong' => '26', 'files' => '["aaaaaaaa11.pdf"]'));
$r = $activity->finish(1, array());
check($r['action'] === 'Edit' && $r['ref_no'] === '001/STM/2026' && $numbers($r) === array('001/STM/2026', 'RKN-5'), 'Draft: nomor salah ' . implode(',', $numbers($r)));
check($lines($r) === array(
    'Draft bukti potong 001/STM/2026|Draft|>Tersimpan',
    'Draft bukti potong 001/STM/2026|No. bukti potong|>26',
    'Draft bukti potong 001/STM/2026|File bukti potong|>1 file (aaaaaaaa)',
), 'Draft: ' . implode('; ', $lines($r)));
$activity->begin('save_draft', array('id' => '5'));
$db->update('tr_pph_bukti_potong_draft', array('files' => '["bbbbbbbb22.pdf"]'), array('id' => 1));
$r = $activity->finish(1, array());
check($lines($r) === array('Draft bukti potong 001/STM/2026|File bukti potong|1 file (aaaaaaaa)>1 file (bbbbbbbb)'), 'Ganti file: ' . implode('; ', $lines($r)));
$activity->begin('save_draft', array('id' => '5'));
$r = $activity->finish(1, array());
check(!empty($r['read']), 'Draft tanpa perubahan harus dilewati');
$db->update('tr_pph_bukti_potong_draft', array('nilai' => '300000'), array('id' => 1));
$activity->begin('save_draft', array('id' => '5'));
$db->update('tr_pph_bukti_potong_draft', array('nilai' => '300,000'), array('id' => 1));
$r = $activity->finish(1, array());
check(!empty($r['read']), 'Format angka bukan perubahan: ' . implode('; ', $lines($r)));

// Input bukti potong: nomor record jadi dokumen utama, tersambung ke invoice dan penerimaan.
$activity->begin('save_bukti', array('id' => '5'));
$db->insert('tr_pph_bukti_potong', array('id' => 1, 'no_record' => 'BPT/2026/12/0001', 'id_detail_penerimaan' => 5, 'no_bukti_potong' => '26', 'tanggal' => '2026-12-01', 'nilai_pph' => '300000.00', 'file' => 'cccccccc33.pdf', 'file_lain' => '["dddddddd44.png"]'));
$r = $activity->finish(1, array());
check($r['action'] === 'Tambah' && $numbers($r) === array('BPT/2026/12/0001', '001/STM/2026', 'RKN-5'), 'Input: ' . implode(',', $numbers($r)));
check(in_array('Bukti potong BPT/2026/12/0001|Nilai PPh|>300,000', $lines($r), true)
    && in_array('Bukti potong BPT/2026/12/0001|File bukti potong|>2 file (cccccccc, dddddddd)', $lines($r), true), 'Input: ' . implode('; ', $lines($r)));

// Cetak: bernomor record, tanpa rincian.
$activity->begin('cetak', array(), array('5'));
$r = $activity->finish(1, array());
check($r['action'] === 'Cetak' && $r['ref_no'] === 'BPT/2026/12/0001' && !isset($r['changes']), 'Cetak salah');

// Close: gagal tetap bernomor tanpa rincian; berhasil menampilkan alasan.
$activity->begin('close_pph', array('id' => '6'));
$r = $activity->finish(0, array('reason' => 'write_failed'));
check($r['action'] === 'Close' && $r['ref_no'] === '001/STM/2026' && !isset($r['changes']), 'Close gagal salah');
$activity->begin('close_pph', array('id' => '6'));
$db->insert('tr_pph_tindak', array('id' => 1, 'id_detail_penerimaan' => 6, 'status' => 'closed', 'alasan' => 'Tidak terbit'));
$r = $activity->finish(1, array());
check($lines($r) === array('PPh 001/STM/2026|Status|>Closed', 'PPh 001/STM/2026|Alasan Close|>Tidak terbit'), 'Close: ' . implode('; ', $lines($r)));

// Pengembalian: nomor dokumen jadi utama, rekening disamarkan.
$activity->begin('process_refund', array('id' => '7', 'no_rekening' => '1234567890'));
$db->insert('tr_pph_pengembalian', array('id' => 1, 'no_dokumen' => 'KPPH/2026/12/0001', 'id_detail_penerimaan' => 7, 'nominal' => '800000.00', 'bank' => 'BCA', 'no_rekening' => '1234567890', 'nama_rekening' => 'PT A'));
$r = $activity->finish(1, array());
check($r['action'] === 'Ajukan pengembalian' && $numbers($r) === array('KPPH/2026/12/0001', '001/STM/2026', 'RKN-7'), 'Pengembalian: ' . implode(',', $numbers($r)));
check(in_array('Pengembalian PPh KPPH/2026/12/0001|No. rekening|>******7890', $lines($r), true) && strpos(json_encode($r), '1234567890') === false, 'Rekening harus disamarkan');

// Ditolak, id tidak valid, halaman dan berkas.
$activity->begin('save_bukti', array('id' => '6'));
$r = $activity->finish(0, array('reason' => 'permission_denied'));
check($r['action'] === 'Akses ditolak' && !isset($r['changes']), 'Ditolak salah');
$activity->begin('save_bukti', array('id' => "1' OR 1"));
check($activity->finish(0, array()) === array('action' => 'Tambah'), 'Id tidak valid harus tanpa dokumen');
foreach (array('index', 'berkas') as $method) {
    $activity->begin($method, array(), array('bupot', '5'));
    check($activity->finish(1, array()) === array('read' => true) && $activity->finish(0, array()) === array(), $method . ' harus dianggap baca');
}
$activity->begin('export_excel', array(), array());
check($activity->finish(1, array('row_count' => 3, 'outcome' => 'exported')) === array('action' => 'Export'), 'Export harus tercatat sebagai Export');

echo "PASS: draft, ganti file, input, cetak, close, pengembalian, ditolak, id tidak valid, baca\n";
