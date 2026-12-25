<?php
// Peta Activity Log Request Mutasi: request, persetujuan, realisasi, transaksi bank, cetak, dan gagal simpan.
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
$common = 'id INTEGER PRIMARY KEY, tgl_request TEXT, bank_asal TEXT, nama_bank_asal TEXT, bank_tujuan TEXT, nama_bank_tujuan TEXT, mata_uang TEXT, target_accounting TEXT, keterangan TEXT';
$db->query("CREATE TABLE tr_request_mutasi ($common, kd_mutasi TEXT, nilai_request REAL, status TEXT DEFAULT '0', status_approve TEXT DEFAULT '0', alasan TEXT)");
$db->query("CREATE TABLE tr_request_mutasi_aktual ($common, kd_mutasi_aktual TEXT, kd_mutasi_request TEXT, tgl_mutasi TEXT, nilai_request REAL, kurs REAL, nilai_aktual REAL, jurnal TEXT)");
$db->query("CREATE TABLE tr_request_mutasi_admin ($common, kd_mutasi TEXT, jenis_transaksi TEXT, nilai REAL, kurs REAL, transaksi REAL, jurnal1 TEXT, jurnal2 TEXT)");
$bank = array('tgl_request' => '2026-10-13', 'bank_asal' => '1101-01', 'nama_bank_asal' => 'Bank A', 'bank_tujuan' => '1101-02',
    'nama_bank_tujuan' => 'Bank B', 'mata_uang' => 'IDR', 'target_accounting' => 'accounting_stm', 'keterangan' => 'Pindah dana');

$activity = new Document_activity($db, require APPPATH . 'modules/request_mutasi/libraries/Request_mutasi_activity_map.php');
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$numbers = function ($r) { return array_column($r['refs'] ?? array(), 'ref_no'); };
$has = function ($r, array $expected) use ($lines) {
    foreach ($expected as $line) { check(in_array($line, $lines($r), true), "Tidak ada '$line' dalam: " . implode('; ', $lines($r))); }
};

// Tambah request: nomor baru, bank tampil dengan nama, status memakai bahasa user.
$activity->begin('save', array('dari' => '1101-01'));
$db->insert('tr_request_mutasi', $bank + array('kd_mutasi' => 'MTS-1', 'nilai_request' => 1500000));
$r = $activity->finish(1, array('request_id' => 'MTS-1'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'MTS-1' && $numbers($r) === array('MTS-1'), 'Tambah request');
$has($r, array(
    'Request mutasi MTS-1|Bank asal|>1101-01 Bank A',
    'Request mutasi MTS-1|Accounting|>STM',
    'Request mutasi MTS-1|Nilai|>1,500,000',
    'Request mutasi MTS-1|Status approval|>Menunggu approval',
));

// Setujui dan tolak: hanya yang berubah.
$activity->begin('save_approval', array('no_request' => 'MTS-1'));
$db->where('kd_mutasi', 'MTS-1')->update('tr_request_mutasi', array('status_approve' => '1'));
$r = $activity->finish(1, array('request_id' => 'MTS-1'));
check($r['action'] === 'Setujui' && $lines($r) === array('Request mutasi MTS-1|Status approval|Menunggu approval>Disetujui'), 'Setujui: ' . implode('; ', $lines($r)));

$activity->begin('reject_mutasi', array('no_request' => 'MTS-1'));
$db->where('kd_mutasi', 'MTS-1')->update('tr_request_mutasi', array('status_approve' => '2', 'alasan' => 'Salah bank'));
$r = $activity->finish(1, array());
check($r['action'] === 'Tolak', 'Tolak');
$has($r, array('Request mutasi MTS-1|Status approval|Disetujui>Ditolak', 'Request mutasi MTS-1|Alasan ditolak|>Salah bank'));

// Realisasi: dokumen baru menjadi utama, request asal ikut tersambung.
$activity->begin('save_mutasi', array('no_request' => 'MTS-1'));
$db->insert('tr_request_mutasi_aktual', $bank + array('kd_mutasi_aktual' => 'MTR-1', 'kd_mutasi_request' => 'MTS-1',
    'nilai_request' => 1500000, 'nilai_aktual' => 1500000, 'kurs' => 1, 'jurnal' => '101-BUM-1'));
$db->where('kd_mutasi', 'MTS-1')->update('tr_request_mutasi', array('status' => '1'));
$r = $activity->finish(1, array('request_id' => 'MTS-1', 'actual_id' => 'MTR-1'));
check($r['action'] === 'Tambah' && $numbers($r) === array('MTR-1', 'MTS-1'), 'Realisasi: ' . implode(',', $numbers($r)));
$has($r, array(
    'Realisasi mutasi MTR-1|Nomor jurnal BUM|>101-BUM-1',
    'Request mutasi MTS-1|Status realisasi|Belum direalisasi>Sudah direalisasi',
));

// Gagal simpan: request asal tetap bernomor, tanpa rincian perubahan.
$activity->begin('save_mutasi', array('no_request' => 'MTS-1'));
$r = $activity->finish(0, array('reason' => 'journal_failure'));
check($numbers($r) === array('MTS-1') && !isset($r['changes']), 'Gagal realisasi');
$activity->begin('save', array());
$r = $activity->finish(0, array('reason' => 'invalid_input'));
check($r === array('action' => 'Tambah'), 'Gagal tambah harus tanpa dokumen');

// Transaksi bank.
$activity->begin('save_transaksi', array());
$db->insert('tr_request_mutasi_admin', $bank + array('kd_mutasi' => 'KK-1', 'jenis_transaksi' => 'keluar', 'nilai' => 100,
    'kurs' => 1, 'transaksi' => 100, 'jurnal2' => '101-BUK-1'));
$r = $activity->finish(1, array('request_id' => 'KK-1'));
check($r['action'] === 'Tambah' && $numbers($r) === array('KK-1'), 'Transaksi');
$has($r, array('Transaksi bank KK-1|Jenis transaksi|>Pengeluaran', 'Transaksi bank KK-1|Nomor jurnal BUK|>101-BUK-1'));

// Jurnal dipanggil langsung: nomor jurnal berubah.
$activity->begin('save_jurnal_BUK', array(), array('KK-1'));
$db->where('kd_mutasi', 'KK-1')->update('tr_request_mutasi_admin', array('jurnal2' => '101-BUK-2'));
$r = $activity->finish(1, array());
check($r['action'] === 'Posting' && $lines($r) === array('Transaksi bank KK-1|Nomor jurnal BUK|101-BUK-1>101-BUK-2'), 'Jurnal: ' . implode('; ', $lines($r)));

// Cetak tersambung ke riwayat dokumennya.
foreach (array('printout' => 'MTS-1', 'printout_mutasi' => 'MTR-1', 'printout_transaksi' => 'KK-1') as $method => $number) {
    $activity->begin($method, array(), array($number));
    $r = $activity->finish(1, array());
    check($r['action'] === 'Cetak' && $numbers($r) === array($number), 'Cetak ' . $method);
}

// Membuka halaman tidak dicatat.
$activity->begin('index');
check($activity->finish(1, array()) === array('read' => true), 'Daftar harus dianggap baca');

echo "PASS: tambah, setujui, tolak, realisasi, gagal, transaksi, jurnal, cetak, baca\n";
