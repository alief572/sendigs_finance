<?php
// Peta Activity Log Plan Tagih dan Actual Plan Tagih: simpan, revisi, tindak lanjut, batch, dan sinkron.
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
$db->query('CREATE TABLE kons_tr_plan_tagih_header (id TEXT, id_spk_penawaran TEXT, nm_customer TEXT, nm_project TEXT, nilai_bersih_project TEXT, keterangan_penagihan TEXT)');
$db->query('CREATE TABLE kons_tr_plan_tagih_detail (id INTEGER PRIMARY KEY, id_header TEXT, id_spk_penawaran TEXT, urutan INTEGER, term_payment TEXT, nominal_payment TEXT, tgl_plan_tagih TEXT, tgl_aktual_plan_tagih TEXT, status_terakhir TEXT DEFAULT \'0\', sts_invoice TEXT DEFAULT \'0\', tgl_invoice TEXT)');
$db->query('CREATE TABLE kons_tr_actual_plan_tagih (id TEXT, id_detail_plan_tagih TEXT, id_spk_penawaran TEXT, tanggal_actual_plan_tagih TEXT, tagih_mundur TEXT, alasan_mundur TEXT, file_surat_mundur TEXT, file_laporan_progress TEXT, macet INTEGER)');
$db->query('CREATE TABLE tr_invoicing (id TEXT, id_spk_penawaran TEXT, total_nominal TEXT, ppn_jurnal TEXT, pph_jurnal TEXT, total_akhir_jurnal TEXT)');
$db->query('CREATE TABLE tr_jurnal (id INTEGER PRIMARY KEY, no_jurnal TEXT, no_transaksi TEXT, coa TEXT, debit TEXT, kredit TEXT)');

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

// Simpan plan baru: SPK jadi dokumen utama, nomor plan ikut tersambung.
$plan = $activity('plan_tagih');
$plan->begin('save_plan_tagih', array('id_spk_penawaran' => 'SPK/1'));
$db->insert('kons_tr_plan_tagih_header', array('id' => '0001/PLN-TGH/XII/26', 'id_spk_penawaran' => 'SPK/1', 'nm_customer' => 'PT A', 'nilai_bersih_project' => '1000'));
$db->insert('kons_tr_plan_tagih_detail', array('id' => 1, 'id_header' => '0001/PLN-TGH/XII/26', 'id_spk_penawaran' => 'SPK/1', 'urutan' => 1, 'term_payment' => 'DP', 'nominal_payment' => '400', 'tgl_plan_tagih' => '2026-12-01'));
$r = $plan->finish(1, array('id' => '0001/PLN-TGH/XII/26'));
check($r['action'] === 'Tambah' && $r['ref_no'] === 'SPK/1' && $numbers($r) === array('SPK/1', '0001/PLN-TGH/XII/26'), 'Nomor plan: ' . implode(',', $numbers($r)));
$has($r, array('Termin SPK/1 - 1. DP|Nominal|>400', 'Termin SPK/1 - 1. DP|Status|>Belum ditindaklanjuti', 'Plan tagih 0001/PLN-TGH/XII/26|Customer|>PT A'));

// Simpan ganda ditolak: tertaut ke SPK, tanpa perubahan.
$plan->begin('save_plan_tagih', array('id_spk_penawaran' => 'SPK/1'));
$r = $plan->finish(0, array('reason' => 'duplicate'));
check($r['ref_no'] === 'SPK/1' && empty($r['changes']), 'Penolakan duplikat salah');

// Revisi tanggal; simpan tanpa perubahan tidak dicatat.
$plan->begin('revisi_plan_tagih', array('id_header' => '0001/PLN-TGH/XII/26'));
$db->update('kons_tr_plan_tagih_detail', array('tgl_plan_tagih' => '2026-12-15'), array('id' => 1));
$r = $plan->finish(1, array());
$has($r, array('Termin SPK/1 - 1. DP|Tanggal plan tagih|2026-12-01>2026-12-15'));
$plan->begin('revisi_plan_tagih', array('id_header' => '0001/PLN-TGH/XII/26'));
check(!empty($plan->finish(1, array())['read']), 'Revisi tanpa perubahan tetap dicatat');

// Tindak lanjut mundur: status termin dan baris aktual baru; path file tidak bocor.
$actual = $activity('actual_plan_tagih');
$actual->begin('save_actual_plan_tagih', array('id_detail_plan_tagih' => '1'));
$db->insert('kons_tr_actual_plan_tagih', array('id' => '00001/ACT-TGH/XII/26', 'id_detail_plan_tagih' => '1', 'id_spk_penawaran' => 'SPK/1', 'tanggal_actual_plan_tagih' => '2027-01-10', 'tagih_mundur' => '2', 'alasan_mundur' => 'progres belum selesai', 'file_surat_mundur' => 'uploads/rahasia.pdf', 'file_laporan_progress' => ''));
$db->update('kons_tr_plan_tagih_detail', array('status_terakhir' => '2', 'tgl_aktual_plan_tagih' => '2027-01-10'), array('id' => 1));
$r = $actual->finish(1, array());
check($r['action'] === 'Tindak Lanjut' && $numbers($r) === array('SPK/1', '00001/ACT-TGH/XII/26'), 'Nomor aktual: ' . implode(',', $numbers($r)));
$has($r, array('Termin SPK/1 - 1. DP|Status|Belum ditindaklanjuti>Mundur', 'Aktual tagih 00001/ACT-TGH/XII/26|Keputusan|>Mundur', 'Aktual tagih 00001/ACT-TGH/XII/26|Surat mundur|>Ada'));
check(strpos(json_encode($r), 'rahasia') === false, 'Path lampiran bocor');

// Batch: id dikirim controller setelah selesai; invoice draft dan jurnal ikut tercatat.
$db->insert('kons_tr_plan_tagih_detail', array('id' => 2, 'id_header' => 'X', 'id_spk_penawaran' => 'SPK/2', 'urutan' => 1, 'term_payment' => 'Final', 'nominal_payment' => '100'));
$actual->begin('batch_process_tagih');
$db->update('kons_tr_plan_tagih_detail', array('status_terakhir' => '1', 'tgl_aktual_plan_tagih' => '2026-12-26'), array('id' => 2));
$db->insert('kons_tr_actual_plan_tagih', array('id' => '00002/ACT-TGH/XII/26', 'id_detail_plan_tagih' => '2', 'id_spk_penawaran' => 'SPK/2', 'tagih_mundur' => '1'));
$db->insert('tr_invoicing', array('id' => 'INV-1', 'id_spk_penawaran' => 'SPK/2', 'total_nominal' => '100', 'total_akhir_jurnal' => '110'));
$db->insert('tr_jurnal', array('id' => 1, 'no_jurnal' => 'J-1', 'no_transaksi' => 'INV-1', 'coa' => '1102-01-01', 'debit' => '110', 'kredit' => '0'));
$r = $actual->finish(1, array('detail_ids' => array(2), 'actual_ids' => array('00002/ACT-TGH/XII/26'), 'invoice_ids' => array('INV-1')));
check($r['action'] === 'Batch Tagih' && $numbers($r) === array('SPK/2', '00002/ACT-TGH/XII/26'), 'Nomor batch: ' . implode(',', $numbers($r)));
$has($r, array('Termin SPK/2 - 1. Final|Status|>Tagih', 'Invoice draft SPK/2|Total|>110', 'Jurnal J-1|Debit|>110'));

// Sinkron mencatat perubahan tanpa menautkan ratusan dokumen.
$plan->begin('updateee');
$db->update('kons_tr_plan_tagih_detail', array('sts_invoice' => '1'), array('id' => 2));
$r = $plan->finish(1, array('processed_count' => 1));
check($r['action'] === 'Sinkron' && empty($r['refs']), 'Sinkron menautkan dokumen');
$has($r, array('Termin SPK/2 - 1. Final|Sudah invoice|Belum>Sudah'));

// Halaman baca tidak dicatat; unduhan dicatat sebagai Export.
$actual->begin('get_actual_plan_tagih');
check(!empty($actual->finish(1, array())['read']), 'Daftar tercatat');
$actual->begin('download_excel');
check($actual->finish(1, array())['action'] === 'Export', 'Export salah');

echo "PASS: peta activity log plan tagih\n";
