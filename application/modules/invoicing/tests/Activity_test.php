<?php
// Activity Log Invoicing, dengan query builder CI asli di SQLite memori.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require dirname(__DIR__) . '/libraries/Invoice_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$db->query('CREATE TABLE tr_invoicing (id TEXT PRIMARY KEY, no_invoice TEXT, total_akhir TEXT, print_keterangan TEXT)');
$db->query('CREATE TABLE tr_invoice_detail_non_kons (id INTEGER PRIMARY KEY, id_header TEXT, nm_item TEXT, qty TEXT)');
$db->query('CREATE TABLE tr_jurnal (id INTEGER PRIMARY KEY, no_transaksi TEXT, coa TEXT, debit TEXT, kredit TEXT)');
$db->query('CREATE TABLE ms_invoice_coa_mapping (source_company_id TEXT, owner_company_id TEXT, accounts TEXT)');
$db->query('CREATE TABLE kons_tr_penawaran_non_konsultasi (id_penawaran TEXT, sts_close TEXT)');
$activity = new Invoice_activity($db);
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };

// Tambah: id baru diketahui setelah simpan.
$activity->begin('save_invoice_non_konsultasi', array(), array());
$db->insert('tr_invoicing', array('id' => 'I1', 'no_invoice' => 'INV-1', 'total_akhir' => '100'));
$db->insert('tr_invoice_detail_non_kons', array('id' => 1, 'id_header' => 'I1', 'nm_item' => 'Jasa', 'qty' => '1'));
$db->insert('tr_jurnal', array('id' => 1, 'no_transaksi' => 'I1', 'coa' => '1102', 'debit' => '100', 'kredit' => '0'));
$r = $activity->finish(1, array('id_invoicing' => 'I1'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'INV-1' && count($r['refs']) === 1, 'Tambah: dokumen salah');
check(in_array('Invoice INV-1|Total|>100', $lines($r), true) && in_array('Item Jasa|Qty|>1', $lines($r), true) && in_array('Jurnal 1102|Debit|>100', $lines($r), true), 'Tambah: ' . implode('; ', $lines($r)));

// Edit: detail dan jurnal dibuat ulang dengan id baru, hanya yang berubah dicatat.
$activity->begin('update_invoice_non_konsultasi', array(), array('id' => 'I1'));
$db->update('tr_invoicing', array('total_akhir' => '200'), array('id' => 'I1'));
$db->delete('tr_invoice_detail_non_kons', array('id_header' => 'I1'));
$db->delete('tr_jurnal', array('no_transaksi' => 'I1'));
$db->insert('tr_invoice_detail_non_kons', array('id' => 2, 'id_header' => 'I1', 'nm_item' => 'Jasa', 'qty' => '2'));
$db->insert('tr_jurnal', array('id' => 2, 'no_transaksi' => 'I1', 'coa' => '1102', 'debit' => '200', 'kredit' => '0'));
$r = $activity->finish(1, array());
check($r['action'] === 'Edit' && $lines($r) === array('Invoice INV-1|Total|100>200', 'Item Jasa|Qty|1>2', 'Jurnal 1102|Debit|100>200'), 'Edit: ' . implode('; ', $lines($r)));

// Keterangan cetak (id_invoicing atau id).
$activity->begin('save_keterangan_print_vuca', array(), array('id' => 'I1'));
$db->update('tr_invoicing', array('print_keterangan' => 'Termin 1'), array('id' => 'I1'));
check($lines($activity->finish(1, array())) === array('Invoice INV-1|Keterangan Cetak|>Termin 1'), 'Keterangan salah');

// Cetak terhubung ke nomor invoice; gagal dan ditolak tanpa nilai.
$activity->begin('print_kwitansi', array(), array());
$r = $activity->finish(1, array('id_invoicing' => 'I1'));
check($r['action'] === 'Cetak' && $r['ref_no'] === 'INV-1' && !isset($r['changes']), 'Cetak salah');
$activity->begin('update_invoice', array(), array('id_invoicing' => 'I1'));
$r = $activity->finish(0, array('reason' => 'rejected'));
check($r['action'] === 'Edit' && $r['ref_no'] === 'INV-1' && !isset($r['changes']), 'Gagal salah');
$activity->begin('update_invoice_vuca', array(), array('id_invoicing' => 'I1'));
check($activity->finish(0, array('reason' => 'permission_denied'))['action'] === 'Akses ditolak', 'Ditolak salah');

// Tutup penawaran dan mapping COA.
$db->insert('kons_tr_penawaran_non_konsultasi', array('id_penawaran' => 'Q1', 'sts_close' => '0'));
$activity->begin('close_penawaran_non_kons', array(), array('id_penawaran' => 'Q1'));
$db->update('kons_tr_penawaran_non_konsultasi', array('sts_close' => '1'), array('id_penawaran' => 'Q1'));
$r = $activity->finish(1, array());
check($r['action'] === 'Tutup' && $r['ref_no'] === 'Q1' && $lines($r) === array('Penawaran Q1|Status Tutup|Terbuka>Ditutup'), 'Tutup salah: ' . implode('; ', $lines($r)));
$activity->begin('save_coa_mapping', array(), array('source_company_id' => '7'));
$db->insert('ms_invoice_coa_mapping', array('source_company_id' => '7', 'owner_company_id' => '1', 'accounts' => '{}'));
$r = $activity->finish(1, array());
check($r['action'] === 'Edit' && !isset($r['refs']) && in_array('Mapping COA company 7|Company Pemilik|>1', $lines($r), true), 'Mapping salah: ' . implode('; ', $lines($r)));

$activity->begin('view_invoicing', array(), array());
check($activity->finish(1, array()) === array('read' => true), 'Baca salah');

// Setiap method yang dicatat controller harus terklasifikasi.
$source = file_get_contents(dirname(__DIR__) . '/controllers/Invoicing.php');
preg_match_all('/function (\w+)\(.*?(?=\n\s*(?:public |private |protected )?function |\z)/s', $source, $m);
$unknown = $found = array();
foreach ($m[0] as $i => $body) {
    if (strpos($body, 'beginAudit(__FUNCTION__') === false) { continue; }
    $found[] = $m[1][$i];
}
$unknown = array_diff($found, Invoice_activity::READS, Invoice_activity::PRINTS, Invoice_activity::EXPORTS, array_keys(Invoice_activity::WRITES));
check(count($found) > 30 && !$unknown, 'Belum terklasifikasi: ' . implode(',', $unknown));
echo "PASS: tambah, edit, keterangan, cetak, gagal, ditolak, tutup, mapping, baca, klasifikasi\n";
