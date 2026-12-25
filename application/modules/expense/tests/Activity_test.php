<?php
// Activity Log modul Expense, dengan query builder CI asli di SQLite memori.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require dirname(__DIR__) . '/libraries/Expense_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$db->query('CREATE TABLE tr_expense (id INTEGER PRIMARY KEY, no_doc TEXT, informasi TEXT, jumlah TEXT, status TEXT, accnumber TEXT, id_kasbon TEXT, modified_on TEXT)');
$db->query('CREATE TABLE tr_expense_detail (id INTEGER PRIMARY KEY, no_doc TEXT, deskripsi TEXT, harga TEXT, id_kasbon TEXT)');
$db->query('CREATE TABLE tr_kasbon (id INTEGER PRIMARY KEY, no_doc TEXT, jumlah_kasbon TEXT, status TEXT)');
$db->query('CREATE TABLE tr_pr_detail_kasbon (id INTEGER PRIMARY KEY, id_kasbon TEXT, nm_material TEXT)');
$db->query('CREATE TABLE tr_transport (id INTEGER PRIMARY KEY, no_doc TEXT, no_req TEXT, keperluan TEXT)');
$db->query('CREATE TABLE tr_transport_req (id INTEGER PRIMARY KEY, no_doc TEXT, status TEXT)');
$activity = new Expense_activity($db);
$run = function ($method, $data, $change = null, $status = 1, $done = array(), $post = array()) use ($activity) {
    $activity->begin($method, $data, $post);
    if ($change) { $change(); }
    return $activity->finish($status, $done);
};

// Tambah: dokumen baru dicari lewat no_doc, bukan hasil insert().
$r = $run('save', array('id' => '', 'no_doc' => ''), function () use ($db) {
    $db->insert('tr_expense', array('id' => 7, 'no_doc' => 'ER-7', 'informasi' => 'Dinas', 'jumlah' => '2500000', 'status' => '0', 'accnumber' => '1230004521', 'id_kasbon' => 'KB-1'));
    $db->insert('tr_expense_detail', array('id' => 1, 'no_doc' => 'ER-7', 'deskripsi' => 'Tiket', 'harga' => '500000'));
}, 1, array('id' => '', 'no_doc' => 'ER-7'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'ER-7' && array_column($r['refs'], 'ref_no') === array('ER-7', 'KB-1'), 'Tambah: aksi atau dokumen salah');
check($r['changes']['new']['Jumlah'] === '2,500,000' && $r['changes']['new']['No. Rekening'] === '******4521' && $r['changes']['new']['Status'] === 'Menunggu Approval Finance', 'Tambah: nilai salah');

// Edit: detail disisipkan ulang dengan id baru; yang tidak berubah tidak boleh muncul.
$r = $run('save', array('id' => '7', 'no_doc' => 'ER-7'), function () use ($db) {
    $db->update('tr_expense', array('jumlah' => '2750000', 'modified_on' => 'x'), array('id' => 7));
    $db->delete('tr_expense_detail', array('no_doc' => 'ER-7'));
    $db->insert('tr_expense_detail', array('id' => 9, 'no_doc' => 'ER-7', 'deskripsi' => 'Tiket', 'harga' => '750000'));
});
check($r['action'] === 'Edit' && $r['changes']['old'] === array('Jumlah' => '2,500,000') && $r['changes']['new'] === array('Jumlah' => '2,750,000'), 'Edit: header salah');
check($r['changes']['detail_changes'] === array(array('row' => 'Item: Tiket', 'field' => 'Harga', 'old' => '500,000', 'new' => '750,000')), 'Edit: detail salah');

// Simpan tanpa perubahan tidak dicatat.
$r = $run('save', array('id' => '7'));
check(($r['read'] ?? false) === true && !isset($r['changes']), 'Edit tanpa perubahan harus dilewati');

// Gagal: aksi dan dokumen ada, tanpa perubahan.
$r = $run('approve', array('id' => '7'), null, 0);
check($r['action'] === 'Setujui' && $r['ref_no'] === 'ER-7' && !isset($r['changes']), 'Gagal: konteks salah');
$r = $run('approve', array('id' => '7'), null, 0, array('outcome' => 'forbidden'));
check($r['action'] === 'Akses ditolak' && $r['ref_no'] === 'ER-7', 'Akses ditolak salah');

$r = $run('approve', array('id' => '7'), function () use ($db) { $db->update('tr_expense', array('status' => '2'), array('id' => 7)); });
check($r['changes']['new'] === array('Status' => 'Selesai'), 'Setujui: status salah');

// Hapus baris item lewat id_detail: tercatat sebagai Edit dokumen induk.
$r = $run('del_detail', array('id_detail' => '9'), function () use ($db) { $db->delete('tr_expense_detail', array('id' => 9)); });
check($r['action'] === 'Edit' && $r['ref_no'] === 'ER-7' && $r['changes']['detail_changes'][0]['old'] === 'Tiket', 'del_detail salah');

$r = $run('expense_print', array('id' => '7'));
check($r['action'] === 'Cetak' && $r['ref_no'] === 'ER-7' && !isset($r['changes']), 'Cetak salah');
$r = $run('delete', array('id' => '7'), function () use ($db) { $db->delete('tr_expense', array('id' => 7)); });
check($r['action'] === 'Hapus' && $r['ref_no'] === 'ER-7' && $r['changes']['old']['Keterangan'] === 'Dinas' && $r['changes']['new']['Keterangan'] === '', 'Hapus salah');

// Reject mengikuti tabel kiriman; tabel di luar daftar tidak dibaca.
$db->insert('tr_kasbon', array('id' => 3, 'no_doc' => 'KB-3', 'jumlah_kasbon' => '100', 'status' => '0'));
$r = $run('reject', array('id' => '3', 'table' => 'tr_kasbon'), function () use ($db) { $db->update('tr_kasbon', array('status' => '9'), array('id' => 3)); });
check($r['action'] === 'Tolak' && $r['ref_no'] === 'KB-3' && $r['changes']['new'] === array('Status' => 'Ditolak'), 'Tolak salah');
$r = $run('reject', array('id' => '3', 'table' => 'users'), null);
check($r === array('action' => 'Tolak'), 'Tabel di luar daftar tidak boleh dibaca');
$r = $run('save_pengembalian_dana', array(), null, 0, array(), array('id_expense' => '99'));
check($r === array('action' => 'Tambah') || $r['action'] === 'Tambah', 'Pengembalian salah');

// Baca: sukses dilewati, gagal tetap tercatat.
check($run('get_dat_expense_data', array()) === array('read' => true), 'Baca sukses harus dilewati');
check($run('get_dat_expense_data', array(), null, 0) === array(), 'Baca gagal harus tetap dicatat');
check($run('add_ganti_expense', array('no_doc' => 'x')) === array(), 'Method di luar peta tidak boleh diubah');
foreach (array_keys(Expense_activity::WRITES) as $method) { check(!in_array($method, Expense_activity::READS, true), "$method ada di dua daftar"); }
// Nama departemen dan jenis PPh tampil, bukan kodenya.
$db->query('ALTER TABLE tr_expense ADD COLUMN departement TEXT');
$db->query('ALTER TABLE tr_expense ADD COLUMN pph_jenis TEXT');
$activity = new Expense_activity($db, function () { return array('DEP006' => 'Finance & Accounting'); });
$activity->begin('save', array('id' => ''));
$db->insert('tr_expense', array('id' => 40, 'no_doc' => 'ER-40', 'departement' => 'DEP006', 'pph_jenis' => '23'));
$r = $activity->finish(1, array('no_doc' => 'ER-40'));
check($r['changes']['new']['Departemen'] === 'Finance & Accounting' && $r['changes']['new']['Jenis PPh'] === 'PPh 23', 'Kode belum diberi nama');

echo "PASS: tambah, edit, detail, tanpa perubahan, gagal, akses ditolak, hapus, tolak, cetak, baca\n";
