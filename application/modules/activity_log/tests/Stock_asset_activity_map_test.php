<?php
// Peta Activity Log batch 7: adjustment, outgoing, incoming, asset, dan rencana asset.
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
$create('warehouse_adjustment', 'kode_trans,tanggal,adjustment_type,kd_gudang_dari,kd_gudang_ke,id_dept,jumlah_mat,pic,note,checked,no_ipp');
$create('accessories', 'stock_name');
$create('warehouse_adjustment_detail', 'kode_trans,id_material,nm_material,qty_order,qty_oke,no_ba,keterangan');
$create('warehouse_history', 'no_ipp,nm_material,id_gudang,kd_gudang,qty_stock_awal,qty_stock_akhir');
$create('warehouse', 'nm_gudang');
$create('tr_jurnal', 'no_transaksi,coa,debit,kredit');
$create('tr_purchase_order', 'no_po,no_surat');
$create('dt_trans_po', 'no_po,namamaterial,qty_in');
$create('asset', 'kd_asset,nm_asset,nm_category,tgl_perolehan,nilai_asset,depresiasi,value,lokasi_asset,id_company,deleted');
$create('asset_category', 'nm_category,status,deleted');
$create('asset_planning', 'code_plan,no_pr,nama_asset,id_dept,tahun,bulan,qty,budget,nm_coa,keterangan,sts_finance,reject_reason_finance,status,reason,deleted');

$activity = function ($module) use ($db) {
    return new Document_activity($db, require APPPATH . "modules/$module/libraries/" . ucfirst($module) . '_activity_map.php');
};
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
$db->insert('warehouse', array('id' => 1, 'nm_gudang' => 'Pusat'));

// Adjustment: stok sebelum dan sesudah dari riwayat stok; membuka form tidak dicatat.
$adjust = $activity('adjustment_stock');
$adjust->begin('add', array());
check(!empty($adjust->finish(1, array())['read']), 'Form adjustment tercatat');
$adjust->begin('add', array('adjustment_type' => 'minus'));
$db->insert('warehouse_adjustment', array('id' => 1, 'kode_trans' => 'TRA1', 'adjustment_type' => 'minus', 'kd_gudang_ke' => 'PUS', 'jumlah_mat' => '2'));
$db->insert('accessories', array('id' => 7, 'stock_name' => 'Tinta'));
$db->insert('warehouse_adjustment_detail', array('id' => 1, 'kode_trans' => 'TRA1', 'id_material' => '7', 'nm_material' => '', 'qty_oke' => '2', 'no_ba' => 'BA-1'));
$db->insert('warehouse_history', array('id' => 1, 'no_ipp' => 'TRA1', 'nm_material' => 'Tinta', 'id_gudang' => '1', 'qty_stock_awal' => '1000.000', 'qty_stock_akhir' => '998.500'));
$r = $adjust->finish(1, array('id' => 'TRA1'));
check($r['action'] === 'Tambah' && $numbers($r) === array('TRA1'), 'Adjustment');
$has($r, array('Adjustment TRA1|Jenis|>Kurang', 'Barang Tinta|No. BA|>BA-1', 'Stok Tinta - Pusat|Stok|>1,000 → 998.5'));

// Incoming stok: item PO berubah, PO tertaut lewat nomor surat.
$db->insert('tr_purchase_order', array('id' => 1, 'no_po' => 'P1', 'no_surat' => 'PO-1'));
$db->insert('dt_trans_po', array('id' => 5, 'no_po' => 'P1', 'namamaterial' => 'Kertas', 'qty_in' => '0'));
$incoming = $activity('incoming_stok');
$incoming->begin('request_stok', array('Detail' => array(array('id' => '5'))));
$db->insert('warehouse_adjustment', array('id' => 2, 'kode_trans' => 'TRM1', 'no_ipp' => 'P1', 'pic' => 'Budi'));
$db->update('dt_trans_po', array('qty_in' => '3'), array('id' => 5));
$r = $incoming->finish(1, array('id' => 'TRM1'));
check($numbers($r) === array('TRM1', 'PO-1'), 'Incoming tertaut ke PO: ' . implode(',', $numbers($r)));
$has($r, array('Item PO Kertas|Qty diterima|0>3', 'Incoming TRM1|PIC|>Budi'));
$department = $activity('incoming_departemen');
$department->begin('process_incoming', array('no_po' => 'P1'));
$db->update('dt_trans_po', array('qty_in' => '4'), array('id' => 5));
$has($department->finish(1, array()), array('Item PO Kertas|Qty diterima|3>4'));

// Outgoing: kurangi stok menambah baris riwayat baru pada transaksi yang sama.
$out = $activity('outgoing_stok_atk');
$out->begin('kurang_stock', array('kode_trans' => 'TRA1'));
$db->insert('warehouse_history', array('id' => 2, 'no_ipp' => 'TRA1', 'nm_material' => 'Tinta', 'id_gudang' => '1', 'qty_stock_awal' => '998.5', 'qty_stock_akhir' => '990'));
$r = $out->finish(1, array('id' => 'TRA1'));
check($r['action'] === 'Kurangi Stok', 'Kurangi stok');
$has($r, array('Stok Tinta - Pusat|Stok|>998.5 → 990'));

// Asset: tambah, pindah lokasi, edit (baris lama ditandai dihapus), dan kategori.
$asset = $activity('asset');
$asset->begin('saved', array('nm_asset' => 'Laptop'));
$db->insert('asset', array('id' => 1, 'kd_asset' => 'AST-101-2612-01-00101', 'nm_asset' => 'Laptop', 'nilai_asset' => '5000', 'lokasi_asset' => '1', 'deleted' => 'N'));
$r = $asset->finish(1, array('kd_asset' => array('AST-101-2612-01-00101')));
check($r['action'] === 'Tambah' && $numbers($r) === array('AST-101-2612-01-00101'), 'Asset baru');
$has($r, array('Asset AST-101-2612-01-00101|Nilai|>5,000'));
$asset->begin('edit', array('helpa' => 'Y', 'kd_asset' => 'AST-101-2612-01-00101'));
$db->update('asset', array('deleted' => 'Y'), array('id' => 1));
$db->insert('asset', array('id' => 2, 'kd_asset' => 'AST-101-2612-01-00201', 'nm_asset' => 'Laptop', 'nilai_asset' => '6000', 'deleted' => 'N'));
$r = $asset->finish(1, array('kd_asset' => array('AST-101-2612-01-00201')));
$has($r, array('Asset AST-101-2612-01-00101|Dihapus|Tidak>Ya', 'Asset AST-101-2612-01-00201|Nilai|>6,000'));
$asset->begin('add_category', array('nm_category' => 'Kendaraan', 'id' => ''));
// Controller menyimpan nama dalam huruf besar.
$db->insert('asset_category', array('id' => 1, 'nm_category' => 'KENDARAAN', 'status' => 'Y'));
$has($asset->finish(1, array()), array('Kategori asset KENDARAAN|Status|>Aktif'));

// Rencana asset: tambah lalu approval; nomor PR tersambung bila ada.
$plan = $activity('asset_planning');
$plan->begin('add_asset', array('id' => ''));
$db->insert('asset_planning', array('id' => 1, 'code_plan' => 'PLA1', 'no_pr' => 'PRA1', 'nama_asset' => 'drone', 'budget' => '100', 'sts_finance' => '0'));
$r = $plan->finish(1, array('id' => 'PLA1'));
check($r['action'] === 'Tambah' && $numbers($r) === array('PLA1', 'PRA1'), 'Rencana baru: ' . implode(',', $numbers($r)));
$plan->begin('add_asset', array('id' => 'PLA1', 'approve' => 'approve', 'status' => 'Y'));
$db->update('asset_planning', array('sts_finance' => '1'), array('id' => 1));
$r = $plan->finish(1, array());
check($r['action'] === 'Setujui', 'Approval rencana');
$has($r, array('Rencana asset PLA1|Approval Finance|Belum>Disetujui'));

echo "PASS: peta activity log batch 7 (stok dan asset)\n";
