<?php
// Activity Log Penerimaan (penerimaan_uang, alokasi, unlocated), dengan query builder CI asli di SQLite memori.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($severity, $message) { throw new ErrorException($message, 0, $severity); });
function log_message($level, $message) {}
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
require APPPATH . 'libraries/Receipt_activity.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$db = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
foreach (array('tr_penerimaan_piutang (id INTEGER PRIMARY KEY, no_surat TEXT, nm_customer TEXT, nominal_penerimaan_bank TEXT)',
    'tr_penerimaan_piutang_detail (id INTEGER PRIMARY KEY, id_header TEXT, id_inv TEXT, penerimaan TEXT)',
    'tr_jurnal (id INTEGER PRIMARY KEY, no_transaksi TEXT, coa TEXT, debit TEXT, kredit TEXT)',
    'tr_invoicing (id TEXT PRIMARY KEY, no_invoice TEXT, saldo_piutang TEXT)',
    'tr_alokasi (id TEXT PRIMARY KEY, total_credit TEXT, status_alokasi TEXT)',
    'tr_alokasi_detail (id INTEGER PRIMARY KEY, id_header TEXT, reference_no TEXT, nominal_kredit TEXT, status_approval TEXT, sts TEXT)',
    'tr_alokasi_split (id INTEGER PRIMARY KEY, id_alokasi_detail INTEGER, jenis_alokasi TEXT, nominal TEXT)',
    'tr_unlocated_penerimaan (id INTEGER PRIMARY KEY, no_unlocated TEXT, id_alokasi_split INTEGER, nominal TEXT, status TEXT)') as $table) { $db->query('CREATE TABLE ' . $table); }
$activity = new Receipt_activity($db);
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$numbers = function ($r) { $n = array_column($r['refs'] ?? array(), 'ref_no'); sort($n); return $n; };

// Penerimaan: nomor baru jadi dokumen utama; invoice ikut di riwayat dengan saldo sebelum dan sesudah.
$db->insert('tr_invoicing', array('id' => 'I1', 'no_invoice' => 'INV-1', 'saldo_piutang' => '100'));
$activity->begin('penerimaan_uang', 'save_penerimaan_piutang', array('no_inv' => '1', 'id_inv_1' => 'I1'));
$db->insert('tr_penerimaan_piutang', array('id' => 5, 'no_surat' => 'PP-1', 'nm_customer' => 'PT A', 'nominal_penerimaan_bank' => '100'));
$db->insert('tr_penerimaan_piutang_detail', array('id' => 1, 'id_header' => 'PP-1', 'id_inv' => 'I1', 'penerimaan' => '100'));
$db->insert('tr_jurnal', array('id' => 1, 'no_transaksi' => 'PP-1', 'coa' => '1101', 'debit' => '100', 'kredit' => '0'));
$db->update('tr_invoicing', array('saldo_piutang' => '0'), array('id' => 'I1'));
$r = $activity->finish(1, array('no_surat' => 'PP-1'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'PP-1' && $numbers($r) === array('INV-1', 'PP-1'), 'Terima: ' . implode(',', $numbers($r)));
check(in_array('Invoice INV-1|Saldo Piutang|100>0', $lines($r), true) && in_array('Jurnal 1101|Debit|>100', $lines($r), true), 'Terima: ' . implode('; ', $lines($r)));

// Rollback: nomor dan invoice diambil sebelum baris dihapus.
$activity->begin('penerimaan_uang', 'rollback_penerimaan', array('id_penerimaan' => '5'));
$db->delete('tr_penerimaan_piutang', array('id' => 5));
$db->delete('tr_penerimaan_piutang_detail', array('id_header' => 'PP-1'));
$db->delete('tr_jurnal', array('no_transaksi' => 'PP-1'));
$db->update('tr_invoicing', array('saldo_piutang' => '100'), array('id' => 'I1'));
$r = $activity->finish(1, array());
check($r['action'] === 'Rollback' && $numbers($r) === array('INV-1', 'PP-1') && in_array('Invoice INV-1|Saldo Piutang|0>100', $lines($r), true)
    && in_array('Penerimaan PP-1|Nominal Bank|100>', $lines($r), true), 'Rollback: ' . implode('; ', $lines($r)));

// Nomor kwitansi/invoice tampil, bukan id internal; rollback tetap menemukan invoice lewat id asli.
$db->query('ALTER TABLE tr_penerimaan_piutang_detail ADD COLUMN consulting_snapshot TEXT');
$db->insert('tr_invoicing', array('id' => 'KD-abc', 'no_invoice' => 'KD/1', 'saldo_piutang' => '0'));
$db->insert('tr_penerimaan_piutang', array('id' => 6, 'no_surat' => 'PP-2', 'nm_customer' => 'PT B', 'nominal_penerimaan_bank' => '10'));
$db->insert('tr_penerimaan_piutang_detail', array('id' => 2, 'id_header' => 'PP-2', 'id_inv' => 'KD-abc', 'penerimaan' => '10', 'consulting_snapshot' => '{"invoice_no":"KD/1"}'));
$activity->begin('penerimaan_uang', 'rollback_penerimaan', array('id_penerimaan' => '6'));
$db->delete('tr_penerimaan_piutang_detail', array('id_header' => 'PP-2'));
$db->update('tr_invoicing', array('saldo_piutang' => '10'), array('id' => 'KD-abc'));
$r = $activity->finish(1, array());
check(in_array('Alokasi Invoice KD/1|Invoice|KD/1>', $lines($r), true) && in_array('Invoice KD/1|Saldo Piutang|0>10', $lines($r), true), 'Nomor kwitansi: ' . implode('; ', $lines($r)));

// Upload: hanya ringkasan header. Preview: tidak dicatat.
$activity->begin('alokasi', 'upload_rekening_koran', array());
$db->insert('tr_alokasi', array('id' => 'AL-1', 'total_credit' => '500', 'status_alokasi' => '0'));
$db->insert('tr_alokasi_detail', array('id' => 1, 'id_header' => 'AL-1', 'reference_no' => 'R1', 'nominal_kredit' => '500', 'status_approval' => 'pending', 'sts' => '0'));
$r = $activity->finish(1, array('id_header' => 'AL-1'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'AL-1' && !preg_grep('/^Mutasi/', $lines($r)), 'Upload: ' . implode('; ', $lines($r)));
check($activity->finish(1, array('outcome' => 'preview')) === array('read' => true), 'Preview salah');

// Approve dan hapus pending.
$activity->begin('alokasi', 'approve_data', array('id_header' => 'AL-1', 'ids' => array('1')));
$db->update('tr_alokasi_detail', array('status_approval' => 'approved'), array('id' => 1));
$r = $activity->finish(1, array('affected_count' => 1));
check($r['action'] === 'Setujui' && $r['ref_no'] === 'AL-1' && $lines($r) === array('Mutasi R1|Approval|Menunggu Approval>Disetujui'), 'Approve: ' . implode('; ', $lines($r)));
$activity->begin('alokasi', 'delete_pending_data', array('id_header' => 'AL-1', 'ids' => array('1')));
$db->delete('tr_alokasi_detail', array('id' => 1));
$r = $activity->finish(1, array());
check($r['action'] === 'Hapus' && in_array('Mutasi R1|Kredit|500>', $lines($r), true), 'Hapus salah');

// Unlocated: diproses lalu dipindahkan.
$db->insert('tr_alokasi_split', array('id' => 3, 'id_alokasi_detail' => 9, 'jenis_alokasi' => '2', 'nominal' => '50'));
$activity->begin('unlocated_penerimaan', 'proses_save', array('id' => '3'));
$db->insert('tr_unlocated_penerimaan', array('id' => 1, 'no_unlocated' => 'UNL-1', 'id_alokasi_split' => 3, 'nominal' => '50', 'status' => 'processed'));
$r = $activity->finish(1, array('no_unlocated' => 'UNL-1'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'UNL-1' && in_array('Unlocated UNL-1|Nominal|>50', $lines($r), true), 'UNL: ' . implode('; ', $lines($r)));
$activity->begin('unlocated_penerimaan', 'pindahkan', array('ids' => array('3')));
$db->update('tr_unlocated_penerimaan', array('status' => 'moved'), array('id' => 1));
$db->update('tr_alokasi_split', array('jenis_alokasi' => '1'), array('id' => 3));
$r = $activity->finish(1, array());
check($r['action'] === 'Edit' && $r['ref_no'] === 'UNL-1' && in_array('Unlocated UNL-1|Status|Sudah Diproses>Dipindahkan', $lines($r), true), 'Pindah: ' . implode('; ', $lines($r)));
$r = $activity->finish(0, array('reason' => 'permission_denied'));
check($r['action'] === 'Akses ditolak' && !isset($r['changes']), 'Ditolak salah');

// Split per baris mutasi: nomor alokasi ikut, dan kode tampil sebagai nama.
$db->query('CREATE TABLE list_bank (id INTEGER PRIMARY KEY, nama_bank TEXT)');
$db->insert('tr_alokasi', array('id' => 'AL-2', 'total_credit' => '70', 'status_alokasi' => '1'));
$db->insert('tr_alokasi_detail', array('id' => 20, 'id_header' => 'AL-2', 'reference_no' => 'R2', 'nominal_kredit' => '70', 'status_approval' => 'approved', 'sts' => '0'));
$activity->begin('alokasi', 'save_split_alokasi', array('id' => '20'));
$db->insert('tr_alokasi_split', array('id' => 8, 'id_alokasi_detail' => 20, 'jenis_alokasi' => '7', 'nominal' => '70'));
$db->update('tr_alokasi_detail', array('sts' => '7'), array('id' => 20));
$db->update('tr_alokasi', array('status_alokasi' => '2'), array('id' => 'AL-2'));
$r = $activity->finish(1, array());
check(($r['ref_no'] ?? null) === 'AL-2', 'Split tanpa nomor dokumen');
check(in_array('Mutasi R2|Status Alokasi|Open>Dialokasikan', $lines($r), true) && in_array('Split Alokasi Kalibrasi|Jenis Alokasi|>Alokasi Kalibrasi', $lines($r), true)
    && in_array('Alokasi AL-2|Status|Belum Selesai>Selesai Dialokasikan', $lines($r), true), 'Split: ' . implode('; ', $lines($r)));
$activity->begin('alokasi', 'update_pending_data', array('id' => '20'));
$db->update('tr_alokasi_detail', array('nominal_kredit' => '80'), array('id' => 20));
check(($activity->finish(1, array())['ref_no'] ?? null) === 'AL-2', 'Revisi pending tanpa nomor dokumen');

// Setiap method yang dicatat ketiga controller harus terklasifikasi.
foreach (array('penerimaan_uang' => 'Penerimaan_uang', 'alokasi' => 'Alokasi', 'unlocated_penerimaan' => 'Unlocated_penerimaan') as $module => $class) {
    $source = file_get_contents(APPPATH . "modules/$module/controllers/$class.php");
    preg_match_all('/beginAudit\(__FUNCTION__/', $source, $hits, PREG_OFFSET_CAPTURE);
    $found = array();
    foreach ($hits[0] as $hit) { preg_match_all('/function (\w+)\(/', substr($source, 0, $hit[1]), $m); $found[] = end($m[1]); }
    preg_match_all("/endpointAudit\('$module', '(\w+)'/", $source, $m);
    $found = array_merge($found, $m[1]);
    $unknown = array_diff($found, Receipt_activity::READS[$module], Receipt_activity::EXPORTS, array_keys(Receipt_activity::WRITES[$module]));
    check(count($found) >= 5 && !$unknown, $module . ' belum terklasifikasi: ' . implode(',', $unknown));
}
echo "PASS: terima, rollback, upload, approve, hapus, unlocated, ditolak, klasifikasi\n";
