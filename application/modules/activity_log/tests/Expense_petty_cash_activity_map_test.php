<?php
// Peta Activity Log Expense Petty Cash: pencatatan, lampiran, pelaporan, dan approval.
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
foreach (array(
    'tr_expense_petty_cash (id INTEGER PRIMARY KEY, no_pencatatan TEXT, tanggal TEXT, company TEXT, request_by TEXT, keterangan TEXT, petty_cash_id INTEGER, grand_total INTEGER, status TEXT, journal_status TEXT)',
    'tr_expense_petty_cash_detail (id INTEGER PRIMARY KEY AUTOINCREMENT, pencatatan_id INTEGER, coa_code TEXT, pengeluaran TEXT, spesifikasi TEXT, jumlah INTEGER, nominal INTEGER, total INTEGER)',
    'tr_expense_petty_cash_evidence (id INTEGER PRIMARY KEY AUTOINCREMENT, detail_id INTEGER, original_name TEXT, encrypted_name TEXT)',
    'tr_pelaporan_petty_cash (id INTEGER PRIMARY KEY, no_pelaporan TEXT, company TEXT, periode_start TEXT, periode_end TEXT, grand_total INTEGER, status TEXT, approver_id INTEGER, alasan_reject TEXT, saldo_seharusnya INTEGER, saldo_petty_cash INTEGER, selisih_saldo INTEGER)',
    'tr_pelaporan_petty_cash_detail (id INTEGER PRIMARY KEY, pelaporan_id INTEGER, pencatatan_id INTEGER)',
    'tr_jurnal (id INTEGER PRIMARY KEY, no_transaksi TEXT, nm_company TEXT, coa TEXT, debit INTEGER, kredit INTEGER)',
    'request_payment (id INTEGER PRIMARY KEY, no_doc TEXT, jumlah INTEGER)',
    'tr_petty_cash_vuca_sustain (id INTEGER PRIMARY KEY, pelaporan_id INTEGER, no_payment_hutang TEXT, grand_total INTEGER)',
    'ms_petty_cash (id INTEGER PRIMARY KEY, nama TEXT)',
    'users (id_user INTEGER PRIMARY KEY, nm_lengkap TEXT)',
) as $table) { $db->query('CREATE TABLE ' . $table); }
$db->insert('ms_petty_cash', array('id' => 1, 'nama' => 'Kas Kantor'));
$db->insert('users', array('id_user' => 9, 'nm_lengkap' => 'Andi'));

$map = require APPPATH . 'modules/expense_petty_cash/libraries/Expense_petty_cash_activity_map.php';
$activity = new Document_activity($db, $map);
$lines = function ($r) { return array_map(function ($c) { return $c['row'] . '|' . $c['field'] . '|' . $c['old'] . '>' . $c['new']; }, $r['changes']['detail_changes'] ?? array()); };
$has = function ($r, array $expected) use ($lines) {
    $got = $lines($r);
    check(!array_diff($expected, $got), 'Baris hilang: ' . implode('; ', array_diff($expected, $got)) . ' || ada: ' . implode('; ', $got));
};
$numbers = function ($r) {
    $keys = array_map(function ($ref) { return $ref['ref_table'] . '|' . $ref['ref_id']; }, $r['refs'] ?? array());
    check($keys === array_unique($keys), 'Kunci log_refs bertabrakan: ' . implode(',', $keys));
    return array_column($r['refs'] ?? array(), 'ref_no');
};

// Simpan pencatatan baru: nomor, item, dan lampiran muncul; id master tampil sebagai nama.
$save = array('id' => '', 'evidences' => array(array(array('encrypted_name' => 'enc-a.pdf'))));
$activity->begin('save', $save);
$db->insert('tr_expense_petty_cash', array('id' => 1, 'no_pencatatan' => 'PCP-2026-0001', 'company' => 'VUCA', 'petty_cash_id' => 1, 'grand_total' => 5000, 'status' => 'draft', 'journal_status' => 'pending'));
$db->insert('tr_expense_petty_cash_detail', array('id' => 1, 'pencatatan_id' => 1, 'coa_code' => '6101', 'pengeluaran' => 'ATK', 'jumlah' => 1, 'nominal' => 5000, 'total' => 5000));
$db->insert('tr_expense_petty_cash_evidence', array('id' => 1, 'detail_id' => 1, 'original_name' => 'nota.pdf', 'encrypted_name' => 'enc-a.pdf'));
$r = $activity->finish(1, array('id' => 1));
check($r['action'] === 'Tambah' && $numbers($r) === array('PCP-2026-0001'), 'Tambah: ' . $r['action'] . ' ' . implode(',', $numbers($r)));
$has($r, array(
    'Pencatatan PCP-2026-0001|Master petty cash|>Kas Kantor', 'Pencatatan PCP-2026-0001|Status|>Draft',
    'Item ATK|Total|>5,000', 'Lampiran nota.pdf|File|>nota.pdf',
));

// Edit: item dan lampiran dibuat ulang dengan id baru; hanya yang benar-benar berubah yang tampil.
$recreate = function ($total, array $files) use ($db) {
    $db->delete('tr_expense_petty_cash_evidence', array('detail_id !=' => 0));
    $db->delete('tr_expense_petty_cash_detail', array('pencatatan_id' => 1));
    $db->insert('tr_expense_petty_cash_detail', array('pencatatan_id' => 1, 'coa_code' => '6101', 'pengeluaran' => 'ATK', 'jumlah' => 1, 'nominal' => $total, 'total' => $total));
    $id = $db->insert_id();
    foreach ($files as $name => $enc) { $db->insert('tr_expense_petty_cash_evidence', array('detail_id' => $id, 'original_name' => $name, 'encrypted_name' => $enc)); }
    $db->where('id', 1)->update('tr_expense_petty_cash', array('grand_total' => $total));
};
$save = array('id' => '1', 'evidences' => array(array(array('encrypted_name' => 'enc-b.pdf'))));
$activity->begin('save', $save);
$recreate(7000, array('kuitansi.pdf' => 'enc-b.pdf'));
$r = $activity->finish(1, array('id' => 1));
check($r['action'] === 'Edit', 'Harus Edit');
$has($r, array('Pencatatan PCP-2026-0001|Grand total|5,000>7,000', 'Item ATK|Total|5,000>7,000',
    'Lampiran nota.pdf|File|nota.pdf>', 'Lampiran kuitansi.pdf|File|>kuitansi.pdf'));

// Simpan ulang tanpa perubahan tidak dicatat.
$activity->begin('save', $save);
$recreate(7000, array('kuitansi.pdf' => 'enc-b.pdf'));
$r = $activity->finish(1, array('id' => 1));
check(!empty($r['read']), 'Simpan tanpa perubahan: ' . implode('; ', $lines($r)));

// Hapus lampiran lewat nama file (POST) dan lewat id (URL).
$evidence = $db->get('tr_expense_petty_cash_evidence')->row_array();
foreach (array(array(array('encrypted_name' => 'enc-b.pdf'), array(null)), array(array(), array((string) $evidence['id']))) as $call) {
    $db->replace('tr_expense_petty_cash_evidence', $evidence);
    $activity->begin('delete_evidence', $call[0], $call[1]);
    $db->delete('tr_expense_petty_cash_evidence', array('id' => $evidence['id']));
    $r = $activity->finish(1, array());
    check($r['action'] === 'Hapus Lampiran' && $numbers($r) === array('PCP-2026-0001'), 'Hapus lampiran');
    $has($r, array('Lampiran kuitansi.pdf|File|kuitansi.pdf>'));
}
// File yang belum tersimpan tidak punya dokumen.
$activity->begin('delete_evidence', array('encrypted_name' => 'belum.pdf'), array(null));
check($activity->finish(1, array()) === array('action' => 'Hapus Lampiran'), 'Lampiran belum tersimpan');

// Buat pelaporan: nomor RPC utama, pencatatan anggota ikut tersambung.
$activity->begin('create_pelaporan', array('pencatatan_ids' => array('1', 'x')));
$db->insert('tr_pelaporan_petty_cash', array('id' => 3, 'no_pelaporan' => 'RPC-2026-0001', 'company' => 'VUCA', 'grand_total' => 7000, 'status' => 'draft', 'approver_id' => 9));
$db->insert('tr_pelaporan_petty_cash_detail', array('pelaporan_id' => 3, 'pencatatan_id' => 1));
$r = $activity->finish(1, array('pelaporan_id' => 3));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'RPC-2026-0001' && $numbers($r) === array('RPC-2026-0001', 'PCP-2026-0001'), 'Pelaporan: ' . implode(',', $numbers($r)));
$has($r, array('Pelaporan RPC-2026-0001|Approver|>Andi', 'Pelaporan PCP-2026-0001|Pencatatan|>PCP-2026-0001'));

$status = function ($pelaporan, $pencatatan) use ($db) {
    $db->where('id', 3)->update('tr_pelaporan_petty_cash', array('status' => $pelaporan));
    $db->where('id', 1)->update('tr_expense_petty_cash', array('status' => $pencatatan));
};
$activity->begin('submit_pelaporan', array(), array('3'));
$status('waiting', 'waiting approval');
$r = $activity->finish(1, array());
check($r['action'] === 'Ajukan', 'Ajukan');
$has($r, array('Pelaporan RPC-2026-0001|Status|Draft>Menunggu approval', 'Pencatatan PCP-2026-0001|Status|Draft>Menunggu approval'));

// Gagal approve: tetap bernomor, tanpa rincian.
$activity->begin('approve', array(), array('3'));
$r = $activity->finish(0, array('reason' => 'journal_failed'));
check($r['action'] === 'Setujui' && $r['ref_no'] === 'RPC-2026-0001' && !isset($r['changes']), 'Gagal approve');
$activity->begin('approve', array(), array('3'));
$r = $activity->finish(0, array('reason' => 'permission_denied'));
check($r['action'] === 'Akses ditolak', 'Izin ditolak');

// Approve: status, jurnal, request payment, dan payment hutang.
$activity->begin('approve', array(), array('3'));
$status('approved', 'approved');
$db->insert('tr_jurnal', array('no_transaksi' => 'PCP-2026-0001', 'nm_company' => 'VUCA', 'coa' => '6101', 'debit' => 7000, 'kredit' => 0));
$db->insert('request_payment', array('id' => 1, 'no_doc' => 'RPC-2026-0001', 'jumlah' => 7000));
$db->insert('tr_petty_cash_vuca_sustain', array('id' => 1, 'pelaporan_id' => 3, 'no_payment_hutang' => 'PHP-2026-0001', 'grand_total' => 7000));
$r = $activity->finish(1, array());
check($numbers($r) === array('RPC-2026-0001', 'PCP-2026-0001', 'PHP-2026-0001'), 'Approve: ' . implode(',', $numbers($r)));
$has($r, array('Pelaporan RPC-2026-0001|Status|Menunggu approval>Disetujui', 'Jurnal PCP-2026-0001 VUCA 6101|Debit|>7,000',
    'Request Payment RPC-2026-0001|Jumlah|>7,000', 'Payment Hutang PHP-2026-0001|Jumlah|>7,000'));

$status('waiting', 'waiting approval');
$activity->begin('reject', array(), array('3'));
$status('reject', 'draft');
$db->where('id', 3)->update('tr_pelaporan_petty_cash', array('alasan_reject' => 'Nota tidak lengkap'));
$r = $activity->finish(1, array());
check($r['action'] === 'Tolak', 'Tolak');
$has($r, array('Pelaporan RPC-2026-0001|Alasan reject|>Nota tidak lengkap', 'Pencatatan PCP-2026-0001|Status|Menunggu approval>Draft'));

$activity->begin('print_pelaporan', array(), array('3'));
$r = $activity->finish(1, array());
check($r['action'] === 'Cetak' && $r['ref_no'] === 'RPC-2026-0001', 'Cetak');

$db->where('id', 1)->update('tr_expense_petty_cash', array('journal_status' => 'failed'));
$activity->begin('retry_journal', array(), array('1'));
$db->where('id', 1)->update('tr_expense_petty_cash', array('journal_status' => 'success'));
$r = $activity->finish(1, array());
check($r['action'] === 'Sinkron Jurnal', 'Sinkron');
$has($r, array('Pencatatan PCP-2026-0001|Status jurnal|Gagal>Berhasil'));

$activity->begin('delete', array(), array('1'));
foreach (array('tr_expense_petty_cash' => 'id', 'tr_expense_petty_cash_detail' => 'pencatatan_id') as $table => $column) { $db->delete($table, array($column => 1)); }
$db->delete('tr_jurnal', array('no_transaksi' => 'PCP-2026-0001'));
$r = $activity->finish(1, array());
check($r['action'] === 'Hapus' && $numbers($r) === array('PCP-2026-0001'), 'Hapus');
$has($r, array('Pencatatan PCP-2026-0001|No. pencatatan|PCP-2026-0001>', 'Jurnal PCP-2026-0001 VUCA 6101|Debit|7,000>'));

// Id tidak valid, unggah, dan halaman baca.
$activity->begin('approve', array(), array("3' OR 1"));
check($activity->finish(0, array()) === array('action' => 'Setujui'), 'Id tidak valid');
$activity->begin('upload_evidence');
check($activity->finish(1, array()) === array('action' => 'Upload Lampiran'), 'Unggah');
$activity->begin('view_pelaporan', array(), array('3'));
check($activity->finish(1, array()) === array('read' => true), 'Halaman harus dianggap baca');

echo "PASS: simpan, edit, lampiran, pelaporan, ajukan, setujui, tolak, cetak, sinkron, hapus, baca\n";
