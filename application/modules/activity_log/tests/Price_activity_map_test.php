<?php
// Peta Activity Log batch 10: harga supplier barang stok, approval-nya, dan halaman laporan.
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
$create = function ($table, $columns, $key = 'id INTEGER PRIMARY KEY') use ($db) {
    $db->query('CREATE TABLE ' . $table . ' (' . $key . ', ' . implode(' TEXT, ', explode(',', $columns)) . ' TEXT)');
};
$activity = function ($module) use ($db) {
    return new Document_activity($db, require APPPATH . "modules/$module/libraries/" . ucfirst($module) . '_activity_map.php');
};
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$has = function ($r, array $expected) use ($lines) {
    $missing = array_diff($expected, $lines($r));
    check(!$missing, 'Tidak tampil: ' . implode('; ', $missing) . ' dalam ' . implode('; ', $lines($r)));
};
$create('tr_price_sup_barang_stok_header', 'no_doc,tanggal_doc,id_category,status,note,rejected_reason');
$create('tr_price_sup_barang_stok_detail', 'no_doc,id_barang,price_ref_new,price_ref_high_new,expired,note,price_ref_use_after,price_ref_expired_use_after');
$create('tr_price_sup_barang_stok_files', 'no_doc,file_name');
$create('accessories', 'stock_name,price_ref,price_ref_high,price_ref_use,price_ref_expired_use');
$create('accessories_category', 'nm_category');
$db->insert('accessories', array('id' => 9, 'stock_name' => 'Kertas A4', 'price_ref' => '100'));
$db->insert('accessories_category', array('id' => 2, 'nm_category' => 'ATK'));

// Pengajuan: tambah, ubah harga, approval, hapus.
$price = $activity('price_sup_barang_stok');
$price->begin('save_data', array('type' => 'add', 'no_doc' => 'PRC/1'));
$db->insert('tr_price_sup_barang_stok_header', array('id' => 1, 'no_doc' => 'PRC/1', 'id_category' => '2', 'status' => '0'));
$db->insert('tr_price_sup_barang_stok_detail', array('id' => 1, 'no_doc' => 'PRC/1', 'id_barang' => '9', 'price_ref_new' => '150'));
$r = $price->finish(1, array('no_doc' => 'PRC/1'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'PRC/1', 'Tambah pengajuan');
$has($r, array('Price supplier PRC/1|Kategori|>ATK', 'Price supplier PRC/1|Status|>Waiting Approval', 'Barang Kertas A4|Harga baru|>150'));

$price->begin('save_data', array('type' => 'edit', 'no_doc' => 'PRC/1'));
$db->delete('tr_price_sup_barang_stok_detail', array('no_doc' => 'PRC/1'));
$db->insert('tr_price_sup_barang_stok_detail', array('id' => 2, 'no_doc' => 'PRC/1', 'id_barang' => '9', 'price_ref_new' => '175'));
$r = $price->finish(1, array('no_doc' => 'PRC/1'));
check($r['action'] === 'Edit' && count($r['changes']['detail_changes']) === 1, 'Baris yang ditulis ulang tampil sebagai perubahan harga');
$has($r, array('Barang Kertas A4|Harga baru|150>175'));

$approval = $activity('price_ref_barang_stok');
$approval->begin('process_approval', array('no_doc' => 'PRC/1', 'action' => 'approve'));
$db->update('tr_price_sup_barang_stok_header', array('status' => '1'), array('no_doc' => 'PRC/1'));
$db->update('accessories', array('price_ref' => '175'), array('id' => 9));
$r = $approval->finish(1, array('no_doc' => 'PRC/1'));
check($r['action'] === 'Setujui' && $r['ref_no'] === 'PRC/1', 'Approval');
$has($r, array('Price supplier PRC/1|Status|Waiting Approval>Disetujui', 'Master barang Kertas A4|Harga referensi|100>175'));
$approval->begin('approval', array(), array('PRC/1'));
check(!empty($approval->finish(1, array())['read']), 'Form approval tercatat');

$price->begin('delete_data', array('no_doc' => 'PRC/1'));
foreach (array('header', 'detail') as $part) { $db->delete('tr_price_sup_barang_stok_' . $part, array('no_doc' => 'PRC/1')); }
$r = $price->finish(1, array('no_doc' => 'PRC/1'));
check($r['action'] === 'Hapus' && $r['ref_no'] === 'PRC/1', 'Hapus pengajuan');
$has($r, array('Barang Kertas A4|Harga baru|175>'));

// Halaman laporan tidak dicatat; unduhannya dicatat sebagai Export.
foreach (array('costbook_stock' => array('per_item', null), 'stok_gudang_barang' => array('index', 'download_excel'),
    'report_actual_plan_tagih' => array('index', 'download_excel_macet'), 'report_petty_cash' => array('get_data', 'export_excel'),
    'report_piutang_per_invoice' => array('get_report_data', 'download_excel')) as $module => $methods) {
    $report = $activity($module);
    $report->begin($methods[0]);
    check(!empty($report->finish(1, array())['read']), "$module: membuka halaman tercatat");
    if ($methods[1]) {
        $report->begin($methods[1]);
        check($report->finish(1, array()) === array('action' => 'Export'), "$module: export");
    }
}

echo "PASS: peta activity log batch 10 (harga barang dan laporan)\n";
