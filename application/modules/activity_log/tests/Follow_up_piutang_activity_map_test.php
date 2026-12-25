<?php
// Peta Activity Log Follow Up Piutang: nomor invoice, nilai sebelum/sesudah, FU dan bukti, close, gagal, baca, ekspor.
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
$db->query('CREATE TABLE tr_invoicing (id TEXT PRIMARY KEY, no_invoice TEXT, no_faktur TEXT, sts_close TEXT, close_date TEXT, close_reason TEXT)');
$ar = array('tgl_kirim', 'kirim_via', 'ket_kirim', 'no_resi', 'tgl_terima', 'ket_terima', 'bukti_terima_nama', 'fu_pic_nama', 'fu_pic_telp',
    'plan_bayar', 'ket_plan_bayar', 'plan_bayar_nominal');
for ($i = 1; $i <= 4; $i++) { array_push($ar, "fu{$i}_plan", "fu{$i}_aktual", "fu{$i}_status", "fu{$i}_ket"); }
$db->query('CREATE TABLE tr_invoice_ar (id_invoice TEXT PRIMARY KEY, ' . implode(' TEXT, ', $ar) . ' TEXT)');
$db->query('CREATE TABLE tr_invoice_ar_fu (id INTEGER PRIMARY KEY, id_invoice TEXT, ke INTEGER, plan TEXT, aktual TEXT, ket TEXT, status TEXT)');
$db->query('CREATE TABLE tr_invoice_ar_bukti (id INTEGER PRIMARY KEY, id_invoice TEXT, nama TEXT)');
$db->insert('tr_invoicing', array('id' => 'ID-1', 'no_invoice' => '001/STM/2026'));

$map = require APPPATH . 'modules/follow_up_piutang/libraries/Follow_up_piutang_activity_map.php';
$activity = new Document_activity($db, $map);
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };

// Simpan pertama: baris AR, FU tambahan, dan bukti baru muncul; telepon PIC tidak dicatat.
$activity->begin('save', array('id' => ' ID-1 '));
$db->insert('tr_invoice_ar', array('id_invoice' => 'ID-1', 'tgl_kirim' => '2026-12-01', 'fu_pic_nama' => 'Budi', 'fu_pic_telp' => '0812000111'));
$db->insert('tr_invoice_ar_fu', array('id' => 1, 'id_invoice' => 'ID-1', 'ke' => 5, 'plan' => '2026-12-20'));
$db->insert('tr_invoice_ar_bukti', array('id' => 1, 'id_invoice' => 'ID-1', 'nama' => 'resi.pdf'));
$r = $activity->finish(1, array());
$got = $lines($r);
check($r['action'] === 'Edit' && $r['ref_no'] === '001/STM/2026' && count($r['refs']) === 1 && $r['refs'][0]['ref_id'] === 'ID-1', 'Simpan: dokumen salah');
foreach (array('Follow up 001/STM/2026|Tahap invoice|>Menunggu diterima', 'Follow up 001/STM/2026|Tanggal kirim|>2026-12-01',
    'Follow up 001/STM/2026|PIC penerima FU|>Budi', 'FU tambahan 5 001/STM/2026|Plan|>2026-12-20', 'Bukti tambahan 001/STM/2026|Nama file|>resi.pdf') as $line) {
    check(in_array($line, $got, true), 'Simpan: ' . implode('; ', $got));
}
check(strpos(json_encode($r), '0812000111') === false, 'Telepon PIC tercatat');

// Ubah no faktur (header) dan FU yang dihapus.
$activity->begin('save', array('id' => 'ID-1'));
$db->update('tr_invoicing', array('no_faktur' => 'FK-9'), array('id' => 'ID-1'));
$db->delete('tr_invoice_ar_fu', array('id' => 1));
$r = $activity->finish(1, array());
check(in_array('Invoice 001/STM/2026|No faktur|>FK-9', $lines($r), true) && in_array('FU tambahan 5 001/STM/2026|Plan|2026-12-20>', $lines($r), true), 'Edit: ' . implode('; ', $lines($r)));

// Simpan ulang tanpa perubahan dilewati.
$activity->begin('save', array('id' => 'ID-1'));
$r = $activity->finish(1, array());
check(!empty($r['read']) && !isset($r['changes']), 'Tanpa perubahan harus dilewati');

// Hanya telepon PIC yang berubah: tetap tercatat tanpa nomornya.
$activity->begin('save', array('id' => 'ID-1'));
$db->update('tr_invoice_ar', array('fu_pic_telp' => '0813999222'), array('id_invoice' => 'ID-1'));
$r = $activity->finish(1, array());
check($lines($r) === array('Follow up 001/STM/2026|Telepon PIC|Tersimpan>Diubah'), 'Telepon: ' . implode('; ', $lines($r)));
check(!preg_match('/0812000111|0813999222/', json_encode($r)), 'Nomor telepon tercatat');

// Dua FU berisi sama: yang dihapus harus disebut dengan nomor yang benar.
$db->insert('tr_invoice_ar_fu', array('id' => 2, 'id_invoice' => 'ID-1', 'ke' => 5, 'plan' => '2026-12-30'));
$db->insert('tr_invoice_ar_fu', array('id' => 3, 'id_invoice' => 'ID-1', 'ke' => 6, 'plan' => '2026-12-30'));
$activity->begin('save', array('id' => 'ID-1'));
$db->delete('tr_invoice_ar_fu', array('id' => 2));
$r = $activity->finish(1, array());
check(in_array('FU tambahan 5 001/STM/2026|FU ke|5>', $lines($r), true) && strpos(implode(';', $lines($r)), 'FU tambahan 6') === false, 'Hapus FU: ' . implode('; ', $lines($r)));

// Close: status tampil sebagai nama.
$activity->begin('close', array('id' => 'ID-1'));
$db->update('tr_invoicing', array('sts_close' => '1', 'close_reason' => 'Lunas'), array('id' => 'ID-1'));
$r = $activity->finish(1, array());
check($r['action'] === 'Close' && $lines($r) === array('Invoice 001/STM/2026|Status close|Belum close>Close', 'Invoice 001/STM/2026|Keterangan close|>Lunas'), 'Close: ' . implode('; ', $lines($r)));

// Gagal dan ditolak tetap bernomor, tanpa perubahan.
$activity->begin('close', array('id' => 'ID-1'));
$r = $activity->finish(0, array('reason' => 'request_failed'));
check($r['action'] === 'Close' && $r['ref_no'] === '001/STM/2026' && !isset($r['changes']), 'Gagal salah');
$activity->begin('save', array('id' => 'ID-1'));
$r = $activity->finish(0, array('reason' => 'permission_denied'));
check($r['action'] === 'Akses ditolak', 'Ditolak salah');

// Id tidak ada, baca, ekspor.
$activity->begin('save', array('id' => array('x')));
check($activity->finish(0, array()) === array('action' => 'Edit'), 'Id tidak valid harus tanpa dokumen');
$activity->begin('data');
check($activity->finish(1, array()) === array('read' => true), 'Daftar harus dianggap baca');
$activity->begin('export');
check($activity->finish(1, array()) === array('action' => 'Export'), 'Ekspor salah');

echo "PASS: simpan, ubah, tanpa perubahan, close, gagal, ditolak, baca, ekspor\n";
