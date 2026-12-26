<?php
// Peta Activity Log batch 8: budget tahunan, budget stok, pengajuan dan keputusan perubahan budget periodik.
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
$create = function ($table, $columns) use ($db) {
    $db->query('CREATE TABLE ' . $table . ' (id INTEGER PRIMARY KEY, ' . implode(' TEXT, ', explode(',', $columns)) . ' TEXT)');
};
$months = implode(',', array_map(function ($m) { return "bulan_$m"; }, range(1, 12)));
$create('ms_budget', "tahun,coa,kategori,info,definisi,$months,total,status,revisi,divisi");
$create('budget_rutin_header', 'code_budget,rev');
$create('budget_rutin_detail', 'code_budget,id_barang,kebutuhan_month,price_reference,total_price,keterangan');
$create('accessories', 'stock_name');
$create('tr_budget_bg', 'no_bg,departement,status');
$create('tr_budget_bg_line', 'no_bg,kind,id_budget,before_json,after_json,decision,note');
$create('ms_budget_rutin', 'nama,coa,tipe,tanggal,nilai,aktif');

$activity = function ($module) use ($db) {
    return new Document_activity($db, require APPPATH . "modules/$module/libraries/" . ucfirst($module) . '_activity_map.php');
};
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$has = function ($r, array $expected) use ($lines) {
    $missing = array_diff($expected, $lines($r));
    check(!$missing, 'Tidak tampil: ' . implode('; ', $missing) . ' dalam ' . implode('; ', $lines($r)));
};

// Budget tahunan: hanya bulan yang berubah, ditandai "Budget <tahun>"; simpan tanpa perubahan tidak dicatat.
$db->insert('ms_budget', array('id' => 1, 'tahun' => '2027', 'coa' => '6101', 'bulan_1' => '100', 'bulan_2' => '100', 'total' => '200', 'status' => '0'));
$db->insert('ms_budget', array('id' => 2, 'tahun' => '2027', 'coa' => '6102', 'bulan_1' => '50', 'total' => '50', 'status' => '0'));
$budget = $activity('budget_coa');
$budget->begin('save_data_category', array('tahun' => '2027'));
$db->update('ms_budget', array('bulan_2' => '1500', 'total' => '1600'), array('id' => 1));
$r = $budget->finish(1, array());
check($r['action'] === 'Edit' && $r['ref_no'] === 'Budget 2027', 'Edit budget');
check($lines($r) === array('Budget 6101|Februari|100>1,500', 'Budget 6101|Total|200>1,600'), 'Perubahan budget: ' . implode('; ', $lines($r)));
$budget->begin('save_data_category', array('tahun' => '2027'));
check(!empty($budget->finish(1, array())['read']), 'Simpan tanpa perubahan tercatat');
$budget->begin('approve_data', array(), array('2027'));
$db->update('ms_budget', array('status' => '1'), array('tahun' => '2027'));
$r = $budget->finish(1, array());
check($r['action'] === 'Setujui' && count($lines($r)) === 2, 'Approve tahunan');
$budget->begin('hapus_data', array(), array('2027'));
$db->delete('ms_budget', array('id' => 2));
$has($budget->finish(1, array()), array('Budget 6102|Total|50>'));

// Budget stok: item disisipkan ulang dipasangkan lewat nama barang.
$db->insert('accessories', array('id' => 3, 'stock_name' => 'Kopi'));
$db->insert('budget_rutin_header', array('id' => 1, 'code_budget' => 'BR-00002', 'rev' => '1'));
$db->insert('budget_rutin_detail', array('id' => 1, 'code_budget' => 'BR-00002', 'id_barang' => '3', 'kebutuhan_month' => '2'));
$stock = $activity('budget_rutin');
$stock->begin('save_data', array('id' => 'BR-00002'));
$db->delete('budget_rutin_detail', array('id' => 1));
$db->insert('budget_rutin_detail', array('id' => 9, 'code_budget' => 'BR-00002', 'id_barang' => '3', 'kebutuhan_month' => '5'));
$db->update('budget_rutin_header', array('rev' => '2'), array('id' => 1));
$r = $stock->finish(1, array());
check($r['ref_no'] === 'BR-00002', 'Nomor budget stok');
$has($r, array('Barang Kopi|Kebutuhan per bulan|2>5'));

// Dua barang dengan qty dan harga sama tidak boleh saling tertukar saat salah satunya berubah.
$db->insert('accessories', array('id' => 4, 'stock_name' => 'Teh'));
$db->delete('budget_rutin_detail', array('code_budget' => 'BR-00002'));
$insert = function ($id, $item, $qty) use ($db) { $db->insert('budget_rutin_detail', array('id' => $id, 'code_budget' => 'BR-00002', 'id_barang' => $item, 'kebutuhan_month' => $qty, 'price_reference' => '10')); };
$insert(20, '3', '4');
$insert(21, '4', '4');
$stock = $activity('budget_rutin');
$stock->begin('save_data', array('id' => 'BR-00002'));
$db->delete('budget_rutin_detail', array('code_budget' => 'BR-00002'));
$insert(30, '3', '4');
$insert(31, '4', '6');
$r = $stock->finish(1, array());
check($lines($r) === array('Barang Teh|Kebutuhan per bulan|4>6'), 'Barang tertukar: ' . implode('; ', $lines($r)));

// Pengajuan perubahan: usulan ditampilkan sebagai kalimat; keputusan memakai nomor yang sama.
$db->insert('ms_budget_rutin', array('id' => 7, 'nama' => 'Sewa', 'nilai' => '1000', 'aktif' => '1'));
$periodic = $activity('budget_periodik');
$periodic->begin('save_data', array('departement' => 'D1'));
$db->insert('tr_budget_bg', array('id' => 1, 'no_bg' => 'BG-1', 'departement' => 'D1', 'status' => 'pending'));
$db->insert('tr_budget_bg_line', array('id' => 1, 'no_bg' => 'BG-1', 'kind' => 'edit', 'id_budget' => '7',
    'before_json' => '{"nama":"Sewa","nilai":1000,"aktif":1}', 'after_json' => '{"nama":"Sewa","nilai":2000,"aktif":1}'));
$r = $periodic->finish(1, array('no_doc' => 'BG-1'));
check($r['action'] === 'Ajukan' && $r['ref_no'] === 'BG-1', 'Ajukan perubahan');
$has($r, array('Usulan Sewa|Usulan|>Nilai: 1,000 → 2,000', 'Usulan Sewa|Jenis|>Ubah', 'Pengajuan BG-1|Status|>Menunggu Approval'));
$approval = $activity('approval_perubahan_budget');
$approval->begin('save_decision', array('no_bg' => 'BG-1', 'decision' => array(1 => 'A')));
$db->update('tr_budget_bg_line', array('decision' => 'A'), array('id' => 1));
$db->update('tr_budget_bg', array('status' => 'done'), array('id' => 1));
$db->update('ms_budget_rutin', array('nilai' => '2000'), array('id' => 7));
$r = $approval->finish(1, array());
check($r['action'] === 'Setujui' && $r['ref_no'] === 'BG-1', 'Keputusan');
$has($r, array('Usulan Sewa|Keputusan|>Disetujui', 'Pengajuan BG-1|Status|Menunggu Approval>Sudah diputuskan', 'Budget periodik Sewa|Nilai|1,000>2,000'));
$approval->begin('save_decision', array('no_bg' => 'BG-1', 'decision' => array(1 => 'R')));
check($approval->finish(0, array('reason' => 'rejected'))['action'] === 'Tolak', 'Aksi tolak');

echo "PASS: peta activity log batch 8 (budget)\n";
