<?php
// Peta Activity Log batch 6b: RFQ baru, setting COA, Incoming dan Receive Invoice versi 2.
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
$create('new_supplier', 'kode_supplier,nama');
$create('tr_rfq', 'no_rfq,tanggal,status,keterangan,alasan_pilih,pic_rfq');
$create('tr_rfq_item', 'id_rfq,no_pr,nm_item,qty,spec_diminta,id_usul,id_menang');
$create('tr_rfq_supplier', 'id_rfq,id_supplier,status,alasan_tidak,lead_time,berlaku_sd,ongkir,file_nama,catatan');
$create('tr_rfq_harga', 'id_rfq_supplier,id_rfq_item,harga,spec_ditawarkan');
$create('tr_po_coa_setting', 'jenis_pr,coa');
$create('tr_po_incoming', 'no_incoming,tanggal,pic,dokumen_nama,catatan');
$create('tr_po_incoming_po', 'id_incoming,no_po,mode,nilai,potong_dp,coa_debit');
$create('tr_purchase_order', 'no_po,no_surat');
$create('tr_jurnal', 'no_transaksi,coa,debit,kredit');

$activity = function ($module) use ($db) {
    return new Document_activity($db, require APPPATH . "modules/$module/libraries/" . ucfirst($module) . '_activity_map.php');
};
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$has = function ($r, array $expected) use ($lines) {
    $missing = array_diff($expected, $lines($r));
    check(!$missing, 'Tidak tampil: ' . implode('; ', $missing) . ' dalam ' . implode('; ', $lines($r)));
};

$db->insert('new_supplier', array('id' => 9, 'kode_supplier' => 'S9', 'nama' => 'PT Sembilan'));

$rfq = $activity('metode_pembelian');
$rfq->begin('rfq_save', array('keterangan' => 'x'));
$db->insert('tr_rfq', array('id' => 1, 'no_rfq' => 'RFQ-1', 'status' => 'penawaran'));
$db->insert('tr_rfq_item', array('id' => 1, 'id_rfq' => '1', 'no_pr' => 'PR-1', 'nm_item' => 'Kertas', 'qty' => '2'));
$db->insert('tr_rfq_supplier', array('id' => 5, 'id_rfq' => '1', 'id_supplier' => '9', 'status' => 'menunggu'));
$r = $rfq->finish(1, array('id' => 1));
check($r['action'] === 'Tambah' && array_column($r['refs'], 'ref_no') === array('RFQ-1', 'PR-1'), 'RFQ baru');
$has($r, array('RFQ RFQ-1|Status|>Penawaran', 'Item Kertas|Qty|>2', 'Supplier PT Sembilan|Status|>Menunggu harga'));

$rfq->begin('rfq_save_quote', array(), array(1, 5));
$db->insert('tr_rfq_harga', array('id' => 1, 'id_rfq_supplier' => '5', 'id_rfq_item' => '1', 'harga' => '1500'));
$r = $rfq->finish(1, array());
check($r['action'] === 'Catat Harga' && $r['ref_no'] === 'RFQ-1', 'Catat harga');
$has($r, array('Harga PT Sembilan - Kertas|Harga|>1,500'));

$rfq->begin('rfq_decide', array('aksi' => 'tolak'), array(1));
$db->update('tr_rfq', array('status' => 'ditolak'), array('id' => 1));
$r = $rfq->finish(1, array());
check($r['action'] === 'Tolak', 'Keputusan tolak');
$has($r, array('RFQ RFQ-1|Status|Penawaran>Ditolak'));

$setting = $activity('purchase_order');
$db->insert('tr_po_coa_setting', array('id' => 1, 'jenis_pr' => 'asset', 'coa' => ''));
$setting->begin('po_setting_save', array());
$db->update('tr_po_coa_setting', array('coa' => '1201'), array('id' => 1));
$has($setting->finish(1, array()), array('COA Incoming asset|COA|>1201'));

$db->insert('tr_purchase_order', array('id' => 1, 'no_po' => 'P1', 'no_surat' => 'PO-1'));
$incoming = $activity('incoming_po');
$incoming->begin('save', array('po' => array('P1' => array('mode' => 'penuh'))));
$db->insert('tr_po_incoming', array('id' => 3, 'no_incoming' => 'INC-1', 'pic' => 'Budi'));
$db->insert('tr_po_incoming_po', array('id' => 1, 'id_incoming' => '3', 'no_po' => 'P1', 'mode' => 'penuh', 'nilai' => '100'));
$db->insert('tr_jurnal', array('id' => 1, 'no_transaksi' => 'INC-1#P1', 'coa' => '1104', 'debit' => '100', 'kredit' => '0'));
$r = $incoming->finish(1, array('id' => 3, 'no' => 'INC-1'));
check(array_column($r['refs'], 'ref_no') === array('INC-1', 'PO-1'), 'Incoming tertaut ke PO');
$has($r, array('Incoming INC-1|PIC penerima|>Budi', 'PO PO-1|Nilai diterima|>100', 'Jurnal 1104|Debit|>100'));

// Invoice Umum tertaut ke incoming dan PO-nya.
$db->query('CREATE TABLE tr_invoice_po (id TEXT, invoice_no TEXT, invoice_date TEXT, nm_supplier TEXT, no_po TEXT, value_dp TEXT, nilai_ppn TEXT, total_invoice TEXT, bank TEXT, no_bank TEXT)');
$db->query('CREATE TABLE tr_expense (id INTEGER PRIMARY KEY, no_doc TEXT, jumlah TEXT, informasi TEXT)');
$umum = $activity('purchase_order_payment');
$umum->begin('po_invoice_umum_save', array('id_incoming' => '3'));
$db->insert('tr_invoice_po', array('id' => 'RI-1', 'invoice_no' => 'S-1', 'no_po' => 'PO-1', 'total_invoice' => '100'));
$r = $umum->finish(1, array('id' => 'RI-1'));
$refs = array_column($r['refs'], 'ref_no');
check(!array_diff(array('RI-1', 'INC-1', 'PO-1'), $refs), 'Invoice Umum tidak tertaut ke PO: ' . implode(',', $refs));

// Tabel fitur yang belum dimigrasi tidak menghilangkan rincian lain.
$documents = new Audit_documents($db);
$snapshot = $documents->snapshot(array(
    array('table' => 'tabel_tidak_ada', 'column' => 'no_po', 'values' => array('P1'), 'optional' => true),
    array('table' => 'tr_purchase_order', 'column' => 'no_po', 'values' => array('P1')),
));
check($snapshot[0] === array() && count($snapshot[1]) === 1, 'Tabel opsional menggagalkan foto');

echo "PASS: peta activity log batch 6b (versi 2)\n";
