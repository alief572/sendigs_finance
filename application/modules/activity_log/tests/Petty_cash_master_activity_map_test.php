<?php
// Peta Activity Log Master Petty Cash: tambah, edit detail yang disisipkan ulang, ganti nama, gagal, hapus.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
define('DBACC', 'main');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require APPPATH . 'libraries/Document_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }

$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$db->query('CREATE TABLE ms_petty_cash (id INTEGER PRIMARY KEY, nama TEXT, keterangan TEXT, coa_petty_cash TEXT, total_budget TEXT)');
$db->query('CREATE TABLE ms_petty_cash_detail (id INTEGER PRIMARY KEY, petty_cash_id INTEGER, coa_code TEXT, jenis_pengeluaran TEXT, nominal TEXT)');
$db->query('CREATE TABLE coa_master (no_perkiraan TEXT, nama TEXT)');
$db->insert('coa_master', array('no_perkiraan' => '1101', 'nama' => 'Kas Kecil'));
$db->insert('coa_master', array('no_perkiraan' => '5101', 'nama' => 'ATK'));
$details = function (array $rows) use ($db) {
    // Sama dengan model: semua detail dihapus lalu disisipkan ulang.
    $db->where('petty_cash_id', 1)->delete('ms_petty_cash_detail');
    foreach ($rows as $row) {
        $db->insert('ms_petty_cash_detail', array('petty_cash_id' => 1, 'coa_code' => '5101', 'jenis_pengeluaran' => $row[0], 'nominal' => $row[1]));
    }
};

$activity = new Document_activity($db, require APPPATH . 'modules/petty_cash_master/libraries/Petty_cash_master_activity_map.php');
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$numbers = function ($r) {
    $keys = array_map(function ($ref) { return $ref['ref_table'] . '|' . $ref['ref_id']; }, $r['refs'] ?? array());
    check($keys === array_unique($keys), 'Kunci log_refs bertabrakan: ' . implode(',', $keys));
    return array_column($r['refs'] ?? array(), 'ref_no');
};

// Tambah: nama master jadi nomor, kode COA tampil bernama.
$activity->begin('save', array('id' => ''));
$db->insert('ms_petty_cash', array('id' => 1, 'nama' => 'Kas STM', 'keterangan' => 'Operasional', 'coa_petty_cash' => '1101', 'total_budget' => '1000'));
$details(array(array('Pulpen', '1000')));
$r = $activity->finish(1, array('id' => 1));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'Kas STM' && $numbers($r) === array('Kas STM'), 'Tambah: nama salah');
check(in_array('Master Petty Cash|COA Petty Cash|>1101 - Kas Kecil', $lines($r), true)
    && in_array('Detail 5101 Pulpen|Nominal|>1,000', $lines($r), true), 'Tambah: ' . implode('; ', $lines($r)));

// Edit: detail berganti id, hanya nilai yang berubah yang tampil.
$activity->begin('save', array('id' => '1'));
$db->where('id', 1)->update('ms_petty_cash', array('total_budget' => '1700'));
$details(array(array('Pulpen', '1500'), array('Kertas', '200')));
$r = $activity->finish(1, array('id' => '1'));
check($r['action'] === 'Edit' && $lines($r) === array(
    'Master Petty Cash|Total budget|1,000>1,700',
    'Detail 5101 Pulpen|Nominal|1,000>1,500',
    'Detail 5101 Kertas|COA|>5101 - ATK',
    'Detail 5101 Kertas|Jenis pengeluaran|>Kertas',
    'Detail 5101 Kertas|Nominal|>200',
), 'Edit: ' . implode('; ', $lines($r)));

// Simpan tanpa perubahan dilewati walau id detail berganti.
$activity->begin('save', array('id' => '1'));
$details(array(array('Pulpen', '1500'), array('Kertas', '200')));
$r = $activity->finish(1, array('id' => '1'));
check(!empty($r['read']) && !isset($r['changes']), 'Edit tanpa perubahan harus dilewati');

// Ganti nama: satu baris perubahan, tersambung ke riwayat nama lama dan baru.
$activity->begin('save', array('id' => '1'));
$db->where('id', 1)->update('ms_petty_cash', array('nama' => 'Kas Pusat'));
$r = $activity->finish(1, array('id' => '1'));
check($r['ref_no'] === 'Kas Pusat' && $numbers($r) === array('Kas Pusat', 'Kas STM')
    && $lines($r) === array('Master Petty Cash|Nama|Kas STM>Kas Pusat'), 'Ganti nama: ' . implode('; ', $lines($r)));

// Gagal simpan tetap bernama tanpa rincian; tambah yang gagal tanpa dokumen.
$activity->begin('save', array('id' => '1'));
$r = $activity->finish(0, array('id' => '1'));
check($r['action'] === 'Edit' && $r['ref_no'] === 'Kas Pusat' && !isset($r['changes']), 'Gagal edit');
$activity->begin('save', array());
check($activity->finish(0, array('id' => null)) === array('action' => 'Tambah'), 'Gagal tambah');

// Ditolak, baca, dan hapus permanen.
$activity->begin('delete', array(), array('1'));
$r = $activity->finish(0, array('reason' => 'permission_denied'));
check($r['action'] === 'Akses ditolak' && $r['ref_no'] === 'Kas Pusat' && !isset($r['changes']), 'Ditolak');
foreach (array('index', 'create', 'edit', 'view', 'get_data') as $method) {
    $activity->begin($method, array(), array('1'));
    check($activity->finish(1, array()) === array('read' => true), $method . ' harus dianggap baca');
}
$activity->begin('delete', array(), array('1'));
$db->where('petty_cash_id', 1)->delete('ms_petty_cash_detail');
$db->where('id', 1)->delete('ms_petty_cash');
$r = $activity->finish(1, array('id' => '1'));
check($r['action'] === 'Hapus' && $numbers($r) === array('Kas Pusat') && in_array('Master Petty Cash|Nama|Kas Pusat>', $lines($r), true)
    && in_array('Detail 5101 Kertas|Nominal|200>', $lines($r), true), 'Hapus: ' . implode('; ', $lines($r)));

echo "PASS: tambah, edit, tanpa perubahan, ganti nama, gagal, ditolak, baca, hapus\n";
