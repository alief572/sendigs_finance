<?php
// Peta Activity Log batch 5: PR Departemen, PR Stok dan approvalnya, PR Asset, Closed PR.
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
$approval = 'app_1,app_2,app_3,sts_reject1,sts_reject2,sts_reject3,reject_reason1,reject_reason2,reject_reason3,keterangan_1,keterangan_2,keterangan_3';
$create('rutin_non_planning_header', "no_pengajuan,project_name,id_dept,tingkat_pr,qty,harga,no_pr,document,bank_name,bank_account_no,bank_account_name,rejected,close_pr,close_pr_desc,$approval");
$create('rutin_non_planning_detail', 'no_pengajuan,nm_barang,spec,qty,satuan,coa,harga,tanggal,keterangan');
$create('ms_satuan', 'code');
$create('material_planning_base_on_produksi', "so_number,no_pr,tgl_dibutuhkan,tingkat_pr,qty_propose,qty_use_stok,no_rev,rejected,close_pr,close_pr_desc,$approval");
$create('material_planning_base_on_produksi_detail', 'so_number,id_material,use_stock,propose_purchase,propose_rev,status_app,note');
$create('accessories', 'id_category,stock_name,request,tgl_dibutuhkan,info_pr,price_ref_use');
$create('new_inventory_4', 'code_lv4,nama');
$create('asset_planning', 'code_plan,no_pr,nama_asset,coa,tahun,bulan,qty,budget,keterangan');
$create('tran_pr_header', 'no_pr,tgl_pr,nm_coa,dokumen_pendukung,app_status_1,app_status_2,app_status_3,app_reason_1,app_reason_2,app_reason_3');
$create('tran_pr_detail', 'no_pr,id_barang,nm_barang,qty,nilai_pr,tgl_dibutuhkan');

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

// PR Departemen: membuka form (GET) tidak dicatat; simpan, setujui, tolak, ubah item.
$pr = $activity('non_rutin');
$pr->begin('add', array());
check(!empty($pr->finish(1, array())['read']), 'Form PR tercatat');
$pr->begin('add', array('id' => ''));
$db->insert('rutin_non_planning_header', array('id' => 1, 'no_pengajuan' => 'PLN1', 'project_name' => 'Uji', 'harga' => '5000', 'document' => '["a.pdf","b.pdf"]', 'bank_account_no' => '1234567890'));
$db->insert('rutin_non_planning_detail', array('id' => 1, 'no_pengajuan' => 'PLN1', 'nm_barang' => 'kertas', 'qty' => '2', 'harga' => '2500'));
$r = $pr->finish(1, array('id' => 'PLN1'));
check($r['action'] === 'Tambah' && $numbers($r) === array('PLN1'), 'Tambah PR');
$has($r, array('PR Departemen PLN1|Total estimasi|>5,000', 'PR Departemen PLN1|Lampiran|>2 berkas', 'PR Departemen PLN1|Nomor rekening|>******7890', 'Item kertas|Qty|>2'));
check(strpos(json_encode($r), 'a.pdf') === false && strpos(json_encode($r), '1234567890') === false, 'Data sensitif bocor');

$pr->begin('add', array('id' => 'PLN1', 'approve' => 'approve', 'sts_app' => 'Y'));
$db->update('rutin_non_planning_header', array('app_1' => '1', 'no_pr' => 'PR-1'), array('id' => 1));
$r = $pr->finish(1, array());
check($r['action'] === 'Setujui' && $numbers($r) === array('PLN1', 'PR-1'), 'Setujui PR: ' . implode(',', $numbers($r)));
$has($r, array('PR Departemen PLN1|Approval Head|>Disetujui'));
$pr->begin('add', array('id' => 'PLN1', 'approve' => 'approve', 'sts_app' => 'D'));
check($pr->finish(0, array('reason' => 'rejected'))['action'] === 'Tolak', 'Tolak PR');

$pr->begin('edit_detail', array('id' => '1'));
$db->update('rutin_non_planning_detail', array('qty' => '3'), array('id' => 1));
$has($pr->finish(1, array()), array('Item kertas|Qty|2>3'));

// Cetak memakai nomor dari URL.
$pr->begin('print_pengajuan_non_rutin', array(), array('PLN1'));
$r = $pr->finish(1, array());
check($r['action'] === 'Cetak' && $r['ref_no'] === 'PLN1', 'Cetak PR');

// PR Stok: ajukan, approve per item, tolak akses.
$db->insert('accessories', array('id' => 7, 'id_category' => '1', 'stock_name' => 'Toner', 'request' => '0'));
$stock = $activity('request_pr_stok');
$stock->begin('save_reorder_change', array('id_material' => '7'));
$db->update('accessories', array('request' => '4'), array('id' => 7));
$has($stock->finish(1, array()), array('Barang Toner|Qty usulan|0>4'));
$stock->begin('save_reorder_all', array('category' => '1'));
$db->insert('material_planning_base_on_produksi', array('id' => 1, 'so_number' => 'P1', 'no_pr' => 'PRS-1', 'qty_propose' => '4'));
$db->insert('material_planning_base_on_produksi_detail', array('id' => 1, 'so_number' => 'P1', 'id_material' => '7', 'propose_purchase' => '4', 'status_app' => 'N'));
$r = $stock->finish(1, array('so_number' => 'P1'));
check($r['action'] === 'Tambah' && $numbers($r) === array('P1', 'PRS-1'), 'Ajukan PR Stok: ' . implode(',', $numbers($r)));
$has($r, array('Item Toner|Qty diajukan|>4', 'Item Toner|Status item|>Menunggu'));

$approve = $activity('app_pr_stock');
$approve->begin('approval_planning', array(), array('P1'));
check(!empty($approve->finish(1, array())['read']), 'Form approval tercatat');
$approve->begin('process_approval_satuan', array('so_number' => 'P1', 'action' => 'approve'));
$db->update('material_planning_base_on_produksi_detail', array('status_app' => 'Y', 'propose_rev' => '3'), array('id' => 1));
$r = $approve->finish(1, array());
check($r['action'] === 'Setujui' && $r['ref_no'] === 'P1', 'Approve item');
$has($r, array('Item Toner|Status item|Menunggu>Disetujui', 'Item Toner|Qty disetujui|>3'));
$stock->begin('close_pr', array('so_number' => 'P1'));
check($stock->finish(0, array('reason' => 'permission_denied', 'outcome' => 'forbidden'))['action'] === 'Akses ditolak', 'Penolakan izin');

// PR Asset: buat dari rencana, lalu batalkan; rencana tetap tertaut.
$db->insert('asset_planning', array('id' => 1, 'code_plan' => 'PLA1', 'nama_asset' => 'Laptop', 'budget' => '100'));
$asset = $activity('pr_asset');
$asset->begin('add_pr', array('code_plan' => 'PLA1'));
$db->insert('tran_pr_header', array('id' => 1, 'no_pr' => 'PRA1', 'tgl_pr' => '2026-12-26'));
$db->insert('tran_pr_detail', array('id' => 1, 'no_pr' => 'PRA1', 'id_barang' => 'PLA1', 'nm_barang' => 'Laptop', 'qty' => '1', 'nilai_pr' => '100'));
$db->update('asset_planning', array('no_pr' => 'PRA1'), array('id' => 1));
$r = $asset->finish(1, array('id' => 'PRA1'));
check($r['action'] === 'Tambah' && $numbers($r) === array('PRA1', 'PLA1'), 'Buat PR Asset: ' . implode(',', $numbers($r)));
$has($r, array('Item Laptop|Nilai PR|>100', 'Rencana asset Laptop|Nomor PR|>PRA1'));
$asset->begin('reset_pr_asset', array('id_pr' => 'PRA1'));
$db->delete('tran_pr_header', array('no_pr' => 'PRA1'));
$db->delete('tran_pr_detail', array('no_pr' => 'PRA1'));
$db->update('asset_planning', array('no_pr' => null), array('id' => 1));
$r = $asset->finish(1, array());
check($r['action'] === 'Hapus' && $numbers($r) === array('PRA1', 'PLA1'), 'Batalkan PR Asset');
$has($r, array('Rencana asset Laptop|Nomor PR|PRA1>', 'Item Laptop|Qty|1>'));
check(!in_array('Rencana asset Laptop|Nama asset|Laptop>', $lines($r), true), 'Rencana tampil terhapus');

// Closed PR hanya baca.
$closed = $activity('closed_pr');
$closed->begin('index');
check(!empty($closed->finish(1, array())['read']), 'Closed PR tercatat');

echo "PASS: peta activity log batch 5 (PR)\n";
