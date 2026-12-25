<?php
// Activity Log Request Payment, dengan query builder CI asli di SQLite memori.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require dirname(__DIR__) . '/libraries/Rp_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$db->query('CREATE TABLE request_payment (id INTEGER PRIMARY KEY, no_doc TEXT, jumlah TEXT, status TEXT, accnumber TEXT)');
$db->query('CREATE TABLE payment_approve (id TEXT PRIMARY KEY, no_doc TEXT, jumlah TEXT, status TEXT)');
$db->query('CREATE TABLE tr_added_req_payment (id INTEGER PRIMARY KEY, no_doc TEXT)');
$db->query('CREATE TABLE tr_rp_pengajuan_h (id INTEGER PRIMARY KEY, no_pengajuan TEXT, total_dibayarkan TEXT, status TEXT)');
$db->query('CREATE TABLE tr_rp_pengajuan_d (id INTEGER PRIMARY KEY, id_pengajuan INTEGER, no_dokumen TEXT, dibayarkan TEXT, decision TEXT DEFAULT \'approved\')');
$db->query('CREATE TABLE tr_rp_transfer (id INTEGER PRIMARY KEY, id_pengajuan INTEGER, urutan INTEGER, no_rek TEXT, status TEXT)');
$activity = new Rp_activity($db);
$run = function ($method, $data = array(), $post = array(), $change = null, $status = 1, $done = null) use ($activity) {
    $activity->begin($method, $data, $post);
    if ($change) { $change(); }
    return $activity->finish($status, $done === null ? $data : $done);
};
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };

// Ajukan: nomor pengajuan baru diketahui setelah simpan; semua dokumen masuk refs.
$r = $run('submit_for_approval', array(), array(), function () use ($db) {
    $db->insert('tr_rp_pengajuan_h', array('id' => 1, 'no_pengajuan' => 'PGJ-1', 'total_dibayarkan' => '300', 'status' => 'pending'));
    foreach (array(array(1, 'ER-1', '100'), array(2, 'PI-2', '200')) as $d) { $db->insert('tr_rp_pengajuan_d', array('id' => $d[0], 'id_pengajuan' => 1, 'no_dokumen' => $d[1], 'dibayarkan' => $d[2])); }
}, 1, array('no_pengajuan' => 'PGJ-1'));
check($r['action'] === 'Ajukan' && $r['ref_no'] === 'PGJ-1' && array_column($r['refs'], 'ref_no') === array('PGJ-1', 'ER-1', 'PI-2'), 'Ajukan: dokumen salah');
check(in_array('Pengajuan PGJ-1|Status|>Menunggu Approval', $lines($r), true) && in_array('Dokumen PI-2|Dibayarkan|>200', $lines($r), true), 'Ajukan: nilai salah');

// Keputusan: satu disetujui, satu ditolak; dokumen tidak tertukar; rekening disamarkan.
$db->insert('tr_rp_transfer', array('id' => 5, 'id_pengajuan' => 1, 'urutan' => 1, 'no_rek' => '1230004521', 'status' => 'pending'));
$r = $run('save_decision', array('id_pengajuan' => 1), array(), function () use ($db) {
    $db->update('tr_rp_pengajuan_h', array('status' => 'done'), array('id' => 1));
    $db->update('tr_rp_pengajuan_d', array('decision' => 'approved'), array('id' => 1));
    $db->update('tr_rp_pengajuan_d', array('decision' => 'rejected'), array('id' => 2));
    $db->update('tr_rp_transfer', array('no_rek' => '5550008890'), array('id' => 5));
}, 1, array('approved_count' => 1, 'rejected_count' => 1));
check($r['action'] === 'Setujui' && $r['ref_no'] === 'PGJ-1', 'Keputusan: aksi salah');
check($lines($r) === array('Pengajuan PGJ-1|Status|Menunggu Approval>Selesai', 'Dokumen ER-1|Keputusan|>Disetujui', 'Dokumen PI-2|Keputusan|>Ditolak', 'Transfer 1|No. Rekening|******4521>******8890'), 'Keputusan: ' . implode('; ', $lines($r)));
$db->update('tr_rp_pengajuan_d', array('decision' => 'approved'), array('id_pengajuan' => 1));
$r = $run('save_decision', array('id_pengajuan' => 1), array(), function () use ($db) {
    $db->update('tr_rp_pengajuan_d', array('decision' => 'rejected'), array('id_pengajuan' => 1));
}, 1, array('approved_count' => 0, 'rejected_count' => 2));
check($r['action'] === 'Tolak' && $lines($r) === array('Dokumen ER-1|Keputusan|>Ditolak', 'Dokumen PI-2|Keputusan|>Ditolak'), 'Semua ditolak: ' . implode('; ', $lines($r)));
$r = $run('save_decision', array('id_pengajuan' => 1), array(), null, 0, array('reason' => 'permission_denied'));
check($r['action'] === 'Akses ditolak' && $r['ref_no'] === 'PGJ-1' && !isset($r['changes']), 'Akses ditolak salah');

// Request Payment dari pilihan sementara, lalu bayar.
$db->insert('tr_added_req_payment', array('id' => 1, 'no_doc' => 'ER-9'));
$r = $run('save_request_payment', array(), array(), function () use ($db) {
    $db->insert('request_payment', array('id' => 3, 'no_doc' => 'ER-9', 'jumlah' => '500', 'status' => '1'));
    $db->empty_table('tr_added_req_payment');
});
check($r['action'] === 'Ajukan' && $r['ref_no'] === 'ER-9' && in_array('Request ER-9|Jumlah|>500', $lines($r), true), 'Request baru salah');
$db->insert('payment_approve', array('id' => 'P1', 'no_doc' => 'ER-9', 'jumlah' => '500', 'status' => '1'));
$r = $run('save_payment', array(), array('status' => array('P1'), 'no_doc' => array('ER-9')), function () use ($db) { $db->update('payment_approve', array('status' => '2'), array('id' => 'P1')); });
check($r['action'] === 'Bayar' && $lines($r) === array('Payment ER-9|Status|1>2'), 'Bayar salah: ' . implode('; ', $lines($r)));
$r = $run('reject_approval', array(), array('no_doc' => 'ER-9'), null, 0);
check($r['action'] === 'Tolak' && $r['ref_no'] === 'ER-9' && !isset($r['changes']), 'Gagal tolak salah');

// Cetak, export, dan baca.
check($run('print_kasbon', array('document_id' => 'KS-1'))['ref_no'] === 'KS-1', 'Cetak salah');
check($run('print_cash', array('document_id' => '17')) === array('action' => 'Cetak'), 'Id baris tidak boleh jadi nomor dokumen');
check($run('export_excel_request') === array('action' => 'Export'), 'Export salah');
check($run('added_pilih_data') === array('read' => true) && $run('get_data_pending') === array('read' => true), 'Baca harus dilewati');
check($run('get_data_pending', array(), array(), null, 0) === array(), 'Baca gagal tetap dicatat');
foreach (array_keys(Rp_activity::WRITES) as $method) { check(!in_array($method, Rp_activity::READS, true), "$method ada di dua daftar"); }
echo "PASS: ajukan, keputusan campuran, akses ditolak, request, bayar, tolak, cetak, export, baca\n";
