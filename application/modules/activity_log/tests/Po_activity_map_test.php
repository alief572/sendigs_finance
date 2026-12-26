<?php
// Peta Activity Log batch 6a: PO, approval, Receive Invoice, ROS, pengelompokan PR.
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
$create('tr_purchase_order', 'no_surat,tanggal,id_suplier,status,reject_reason,matauang,hargatotal,nilai_disc,total_ppn,subtotal,expect_tanggal,note,close_po,close_po_desc,no_pr,po_inv_create,uang_muka', 'no_po TEXT');
$create('dt_trans_po', 'no_po,namamaterial,qty,hargasatuan,jumlahharga,ppn,description');
$create('tr_top_po', 'no_po,group_top,progress,nilai,keterangan');
$create('new_supplier', 'kode_supplier,nama');
$create('list_help', 'name');
$create('tr_incoming_check', 'kode_trans,inc_inv_create');
$create('warehouse_adjustment', 'kode_trans,inc_inv_create');
$create('tr_invoice_po', 'invoice_no,invoice_date,nm_supplier,no_po,value_dp,nilai_ppn,total_invoice,bank,no_bank', 'id TEXT');
$create('tr_jurnal', 'no_transaksi,coa,debit,kredit');
$create('tr_expense', 'no_doc,jumlah,informasi');
$create('tr_ros', 'no_po,nm_supplier,kurs_pib,cost_bm,cost_ppn,cost_pph,freight_cost,awb_bl_number,eta_warehouse,sts,keterangan', 'id TEXT');
$create('tr_ros_detail', 'no_ros,nm_barang,qty_packing_list,price_unit');
$create('tr_ros_custom_pib', 'no_ros,nm_item_pembiayaan,nilai_cost');
$create('rutin_non_planning_header', 'no_pr,metode_pembelian');
$create('tran_pr_header', 'no_pr,metode_pembelian');
$create('material_planning_base_on_produksi', 'no_pr,metode_pembelian');
$create('tr_pr_non_po', 'no_non_po,no_pr,total_pr,nm_pic');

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

$db->insert('new_supplier', array('id' => 1, 'kode_supplier' => 'S1', 'nama' => 'PT Pemasok'));
$db->insert('list_help', array('id' => 76, 'name' => 'Full Payment'));

// PO baru: nomor surat jadi dokumen utama; approval dan penutupan tercatat.
$po = $activity('purchase_order');
$po->begin('SaveNew', array('supplier' => 'S1'));
$db->insert('tr_purchase_order', array('no_po' => 'P1', 'no_surat' => 'PO-001', 'id_suplier' => 'S1', 'status' => '1', 'subtotal' => '1000', 'no_pr' => 'PR-1'));
$db->insert('dt_trans_po', array('id' => 1, 'no_po' => 'P1', 'namamaterial' => 'Kertas', 'qty' => '2', 'hargasatuan' => '500'));
$db->insert('tr_top_po', array('id' => 1, 'no_po' => 'P1', 'group_top' => '76', 'progress' => '100', 'nilai' => '1000'));
$r = $po->finish(1, array('id' => 'P1'));
check($r['action'] === 'Tambah' && $numbers($r) === array('PO-001', 'P1', 'PR-1'), 'Buat PO: ' . implode(',', $numbers($r)));
$has($r, array('PO PO-001|Supplier|>PT Pemasok', 'PO PO-001|Total|>1,000', 'Item Kertas|Qty|>2', 'TOP Full Payment|Persentase|>100'));

$approval = $activity('approval_po');
$approval->begin('approve_po_process', array('no_po' => 'P1'));
$db->update('tr_purchase_order', array('status' => '2'), array('no_po' => 'P1'));
$r = $approval->finish(1, array('id' => 'P1'));
check($r['action'] === 'Setujui' && $r['ref_no'] === 'PO-001', 'Approve PO');
$has($r, array('PO PO-001|Status|Menunggu Approval>Disetujui'));

$po->begin('close_po', array('no_po' => 'P1'));
$db->update('tr_purchase_order', array('close_po' => '1', 'close_po_desc' => 'batal'), array('no_po' => 'P1'));
$r = $po->finish(1, array('id' => 'P1'));
check($r['action'] === 'Tutup', 'Tutup PO');
$has($r, array('PO PO-001|PO ditutup|>Ya'));
$po->begin('add_checked_pr', array('no_pr' => 'PR-1'));
check(!empty($po->finish(1, array())['read']), 'Centang PR tercatat');

// Receive Invoice: invoice, jurnal, dan PO tertaut; rekening disamarkan.
$invoice = $activity('purchase_order_payment');
$invoice->begin('save_invoice', array('nomor_po' => 'PO-001', 'tipe_req' => 'dp'));
$db->insert('tr_invoice_po', array('id' => 'INV1', 'invoice_no' => 'SUP-9', 'no_po' => 'PO-001', 'total_invoice' => '1110', 'no_bank' => '1234567890'));
$db->insert('tr_jurnal', array('id' => 1, 'no_transaksi' => 'INV1', 'coa' => '2101', 'debit' => '0', 'kredit' => '1110'));
$db->update('tr_purchase_order', array('uang_muka' => '500'), array('no_po' => 'P1'));
$r = $invoice->finish(1, array('id' => 'INV1'));
check($r['action'] === 'Tambah' && $numbers($r) === array('INV1', 'SUP-9', 'PO-001'), 'Invoice PO: ' . implode(',', $numbers($r)));
$has($r, array('Invoice PO INV1|Total invoice|>1,110', 'Invoice PO INV1|Nomor rekening|>******7890', 'Jurnal 2101|Kredit|>1,110', 'PO PO-001|Uang muka|>500'));
check(strpos(json_encode($r), '1234567890') === false, 'Rekening bocor');

// ROS: simpan baru dan request payment.
$ros = $activity('ros');
$ros->begin('save_ros', array('no_ros' => 'new'));
$db->insert('tr_ros', array('id' => 'ROS1', 'no_po' => 'PO-001', 'cost_bm' => '10'));
$db->insert('tr_ros_custom_pib', array('id' => 1, 'no_ros' => 'ROS1', 'nm_item_pembiayaan' => 'Trucking', 'nilai_cost' => '7'));
$r = $ros->finish(1, array('id' => 'ROS1'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'ROS1', 'Simpan ROS');
$has($r, array('ROS ROS1|Bea masuk|>10', 'Biaya Trucking|Nilai|>7'));
$ros->begin('del_custom_pib', array('id' => '1'));
$db->delete('tr_ros_custom_pib', array('id' => 1));
$has($ros->finish(1, array()), array('Biaya Trucking|Nilai|7>'));

// Pengelompokan PR: metode tercatat dan Non PO yang terbentuk tertaut.
$db->insert('material_planning_base_on_produksi', array('id' => 1, 'no_pr' => 'PR-9'));
$group = $activity('metode_pembelian');
$group->begin('save_rfq', array('check' => array('PR-9'), 'jenis_pembelian' => 'direct'));
$db->update('material_planning_base_on_produksi', array('metode_pembelian' => '3'), array('id' => 1));
$db->insert('tr_pr_non_po', array('id' => 1, 'no_non_po' => 'NPO1', 'no_pr' => 'PR-9', 'total_pr' => '900'));
$r = $group->finish(1, array('row_count' => 1));
check($r['action'] === 'Pengelompokan PR' && $numbers($r) === array('PR-9', 'NPO1'), 'Pengelompokan: ' . implode(',', $numbers($r)));
$has($r, array('PR Stok PR-9|Metode pembelian|>Direct payment', 'Non PO NPO1|Total PR|>900'));

// Halaman baca tidak dicatat.
foreach (array('closed_po' => 'index', 'purchase_request' => 'index', 'metode_pembelian' => 'pr', 'ros' => 'data_side_ros') as $module => $method) {
    $page = $activity($module);
    $page->begin($method);
    check(!empty($page->finish(1, array())['read']), "Halaman $module tercatat");
}

// PR Departemen tertaut ke PO lewat item; '0' di header bukan nomor dokumen.
$db->query('ALTER TABLE dt_trans_po ADD COLUMN tipe TEXT');
$db->query('ALTER TABLE dt_trans_po ADD COLUMN idpr TEXT');
$create('rutin_non_planning_detail', 'no_pengajuan');
$db->query('ALTER TABLE rutin_non_planning_header ADD COLUMN no_pengajuan TEXT');
$db->insert('rutin_non_planning_header', array('id' => 77, 'no_pengajuan' => 'PLN1', 'no_pr' => 'PRN1'));
$db->insert('rutin_non_planning_detail', array('id' => 55, 'no_pengajuan' => 'PLN1'));
$db->insert('tr_purchase_order', array('no_po' => 'P9', 'no_surat' => 'PO-9', 'status' => '1', 'no_pr' => '0'));
$db->insert('dt_trans_po', array('id' => 900, 'no_po' => 'P9', 'tipe' => 'pr depart', 'idpr' => '55'));
$linked = $activity('approval_po');
$linked->begin('approve_po_process', array('no_po' => 'P9'));
$db->update('tr_purchase_order', array('status' => '2'), array('no_po' => 'P9'));
$r = $linked->finish(1, array());
check($numbers($r) === array('PO-9', 'P9', 'PLN1', 'PRN1'), 'Tautan PR dan PO: ' . implode(',', $numbers($r)));

echo "PASS: peta activity log batch 6a (PO)\n";
