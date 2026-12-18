<?php
// Model asli di atas driver CI SQLite (memori sekali pakai). Membuktikan bahwa keputusan dari baris basi (dibaca sebelum
// transaksi) dibaca ulang di dalam transaksi, aturan nomor bukti potong ikut diperiksa di dalam transaksi, dan pencarian berkas upload.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
$checks = 0;
function check($ok, $message) { $GLOBALS['checks']++; if (!$ok) throw new RuntimeException($message); }
#[\AllowDynamicProperties]
class BF_Model {}
function log_message($level, $message) {}
function load_class($name, $directory) { return null; }
require BASEPATH . 'database/DB.php';
$bootstrap = DB(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false), true);
$bootstrap->close();
require dirname(__DIR__) . '/models/Penerimaan_pph_23_model.php';

class RecDb extends CI_DB_pdo_sqlite_driver {
    public $fault = '', $failCommit = false, $calls = array(), $sql = array();
    function query($sql, $binds = false, $return_override = null) {
        $this->sql[] = $sql;
        if ($this->fault === 'lock' && strpos($sql, 'SELECT id FROM tr_penerimaan_piutang_detail WHERE id') === 0) return false;
        return parent::query($sql, $binds, $return_override);
    }
    function insert($table = '', $data = null, $escape = null) {
        $this->calls[] = 'insert:' . $table;
        if ($this->fault === 'insert:' . $table) return false;
        return parent::insert($table, $data, $escape);
    }
    function trans_begin($test_mode = false) { $this->calls[] = 'begin'; return parent::trans_begin($test_mode); }
    function trans_commit() { $this->calls[] = 'commit'; return $this->failCommit ? false : parent::trans_commit(); }
    function trans_rollback() { $this->calls[] = 'rollback'; return parent::trans_rollback(); }
}
$db = new RecDb(array('dbdriver' => 'pdo', 'subdriver' => 'sqlite', 'dsn' => 'sqlite::memory:', 'db_debug' => false));
$db->initialize();

$schema = array(
    'tr_invoicing(id TEXT PRIMARY KEY,no_invoice TEXT,tipe_invoice TEXT,tax_treatment TEXT,total_nominal NUMERIC,total_nominal_jurnal NUMERIC,total_akhir NUMERIC,total_akhir_jurnal NUMERIC,pph_jurnal NUMERIC,id_penawaran TEXT,id_spk_penawaran TEXT,consulting_company_id TEXT,non_kons TEXT,nm_project TEXT,nm_customer TEXT,tanggal_invoice TEXT,print_keterangan TEXT)',
    'tr_penerimaan_piutang(no_surat TEXT,pph23_dipotong TEXT,created_date TEXT)',
    'tr_penerimaan_piutang_detail(id INTEGER PRIMARY KEY,id_header TEXT,id_inv TEXT,id_customer TEXT,nm_customer TEXT,dpp NUMERIC,pph23 NUMERIC,penerimaan NUMERIC,sisa_piutang NUMERIC,sts_pph_23 INTEGER,consulting_version INTEGER,consulting_snapshot TEXT)',
    'tr_pph_bukti_potong(id INTEGER PRIMARY KEY AUTOINCREMENT,no_record TEXT UNIQUE,id_detail_penerimaan INTEGER UNIQUE,id_inv TEXT,id_customer TEXT,no_bukti_potong TEXT,tanggal TEXT,npwp TEXT,nilai_pph NUMERIC,file TEXT,created_by TEXT,created_date TEXT)',
    'tr_pph_tindak(id INTEGER PRIMARY KEY AUTOINCREMENT,id_detail_penerimaan INTEGER UNIQUE,status TEXT,alasan TEXT,created_by TEXT,created_date TEXT)',
    'tr_pph_pengembalian(id INTEGER PRIMARY KEY AUTOINCREMENT,no_dokumen TEXT UNIQUE,id_detail_penerimaan INTEGER UNIQUE,id_inv TEXT,id_customer TEXT,nm_customer TEXT,nominal NUMERIC,coa_pph TEXT,id_company TEXT,nm_company TEXT,bank TEXT,no_rekening TEXT,nama_rekening TEXT,surat TEXT,keterangan TEXT,tanggal_request TEXT,created_by TEXT,created_date TEXT)',
    'tr_penerimaan_pph_23(id TEXT PRIMARY KEY,id_detail_penerimaan INTEGER,id_inv TEXT,id_customer TEXT,nm_customer TEXT,nm_project TEXT,keterangan_invoice TEXT,nilai_pph NUMERIC,nilai_setor NUMERIC,upload_bukti_setor TEXT,created_by TEXT,created_date TEXT)',
    'request_payment(id INTEGER PRIMARY KEY AUTOINCREMENT,no_doc TEXT,nama TEXT,tgl_doc TEXT,tanggal TEXT,keperluan TEXT,keterangan TEXT,tipe TEXT,jumlah NUMERIC,status INTEGER,created_by TEXT,created_on TEXT,bank_name TEXT,accnumber TEXT,accname TEXT,doc_file TEXT,id_company TEXT,nm_company TEXT,currency TEXT,admin_bank NUMERIC,total_pph NUMERIC,source_module TEXT,source_id TEXT)',
    'payment_approve(id TEXT,no_doc TEXT,status INTEGER,id_payment TEXT,tgl_bayar TEXT)',
    'tr_rp_pengajuan_d(id_pengajuan INTEGER,no_dokumen TEXT)',
    'tr_rp_pengajuan_h(id INTEGER,no_pengajuan TEXT,deleted INTEGER,status TEXT)',
    'kons_tr_company(id TEXT,nm_company TEXT)',
    'kons_tr_penawaran(id_quotation TEXT,company TEXT)',
    'kons_tr_spk_penawaran(id_spk_penawaran TEXT,id_company TEXT,nm_customer TEXT)',
    'kons_tr_penawaran_non_konsultasi(id_penawaran TEXT,id_company TEXT,nm_customer TEXT)',
    'master_customers(id_customer TEXT,npwp TEXT)',
    'tr_pph_bukti_potong_draft(id INTEGER PRIMARY KEY AUTOINCREMENT,id_detail_penerimaan INTEGER UNIQUE,no_bukti_potong TEXT,tanggal TEXT,npwp TEXT,nilai TEXT,files TEXT,updated_by TEXT,updated_date TEXT)',
);
foreach ($schema as $ddl) check($db->query('CREATE TABLE ' . $ddl) !== false, 'skema ' . substr($ddl, 0, 30));
$tables = array_map(function ($d) { return substr($d, 0, strpos($d, '(')); }, $schema);

function model($db) {
    $m = (new ReflectionClass('Penerimaan_pph_23_model'))->newInstanceWithoutConstructor();
    $m->db = $db;
    $p = new ReflectionProperty('Penerimaan_pph_23_model', 'consultant');
    if (PHP_VERSION_ID < 80100) { $p->setAccessible(true); }
    $p->setValue($m, $db);
    return $m;
}
function seed($mode) {
    global $db, $tables;
    foreach ($tables as $t) $db->query('DELETE FROM ' . $t);
    $db->query("INSERT INTO kons_tr_company VALUES('7','STM')");
    $db->insert('tr_invoicing', array('id' => 'INV1', 'no_invoice' => 'INV-1', 'tipe_invoice' => '0', 'total_nominal' => 15000000, 'total_nominal_jurnal' => 15000000,
        'total_akhir' => 16650000, 'total_akhir_jurnal' => 16650000, 'pph_jurnal' => 300000, 'id_penawaran' => '', 'id_spk_penawaran' => '', 'non_kons' => '0',
        'nm_project' => 'P', 'nm_customer' => 'PT A', 'tanggal_invoice' => '2026-11-01', 'print_keterangan' => ''));
    $db->insert('tr_penerimaan_piutang', array('no_surat' => 'R1', 'pph23_dipotong' => $mode, 'created_date' => '2026-11-20 10:00:00'));
    $db->insert('tr_penerimaan_piutang_detail', array('id' => 5, 'id_header' => 'R1', 'id_inv' => 'INV1', 'id_customer' => 'C1', 'nm_customer' => 'PT A', 'dpp' => 15000000,
        'pph23' => $mode === 'Y' ? 300000 : 0, 'penerimaan' => 16350000, 'sisa_piutang' => 0, 'sts_pph_23' => 0, 'consulting_version' => 0));
    $db->calls = array(); $db->sql = array(); $db->fault = ''; $db->failCommit = false;
}
function n($table) { global $db; return (int) $db->query('SELECT COUNT(*) AS c FROM ' . $table)->row()->c; }
function attempt(callable $f) { try { $f(); return null; } catch (Throwable $e) { return $e; } }
function stale($m) { $r = $m->get_rows(date('Y-m-d'), 5); check(!empty($r), 'baris awal ada'); return $r[0]; }
function reset_log() { global $db; $db->calls = array(); $db->sql = array(); $db->fault = ''; $db->failCommit = false; }
function rolled_back() { global $db; return in_array('rollback', $db->calls, true) && !in_array('commit', $db->calls, true); }
$refund = array('tanggal_request' => '2026-11-27', 'nominal' => '300000.00', 'bank' => 'BCA', 'no_rekening' => '123', 'nama_rekening' => 'PT A', 'keterangan' => 'K',
    'surat' => 's.pdf', 'id_company' => '7', 'nm_company' => 'STM', 'coa_pph' => '1106-01-02');
$bukti = array('no_bukti_potong' => 'BP-1', 'tanggal' => '2026-11-26', 'npwp' => '01', 'nilai_pph' => '300000.00', 'file' => 'a.pdf');
$closed = array('status' => 'closed', 'alasan' => 'lain', 'created_by' => '9', 'created_date' => '2026-11-26 09:00:00');
$m = model($db);

// ---- Pondasi: baris awal sesuai aturan klasifikasi
seed('N'); $s = stale($m);
check($s['status'] === 'belum' && $s['bisa_refund'] && $s['bisa_close'] && !$s['bisa_bukti'] && $s['nilai'] === 30000000, 'fixture belum: bisa refund/close');
seed('Y'); $s = stale($m);
check($s['status'] === 'menunggu' && $s['bisa_bukti'] && !$s['bisa_close'] && $s['nilai'] === 30000000, 'fixture dipotong: bisa bukti');

// ---- Jalur sukses (regresi): commit, nomor, baris tertulis; kunci baris induk dibaca sebelum pembacaan ulang
seed('Y'); $r = $m->save_bukti(stale($m), $bukti, 7); reset_log();
seed('Y'); $s = stale($m); reset_log(); $no = $m->save_bukti($s, $bukti, 7);
check($no === 'BPT/' . date('Y/m') . '/0001' && n('tr_pph_bukti_potong') === 1 && in_array('commit', $db->calls, true) && !in_array('rollback', $db->calls, true), 'save_bukti sukses');
$first = $db->sql[0];
check(strpos($first, 'SELECT id FROM tr_penerimaan_piutang_detail WHERE id') === 0, 'transaksi tulis diawali kunci baris induk');
$read = null; foreach ($db->sql as $i => $q) { if (strpos($q, 'FROM tr_penerimaan_piutang_detail d') !== false) { $read = $i; break; } }
check($read !== null && $read > 0, 'status dibaca ulang SESUDAH kunci baris induk');
seed('N'); $s = stale($m); reset_log(); $no = $m->save_refund($s, $refund, 7);
$rp = $db->query('SELECT * FROM request_payment')->row_array();
check($no === 'KPPH/2026/11/0001' && n('tr_pph_pengembalian') === 1 && $rp['tipe'] === 'pengembalian_pph' && (int) $rp['status'] === 1 && (string) $rp['no_doc'] === $no && in_array('commit', $db->calls, true), 'save_refund sukses: dua baris, satu commit');
seed('N'); $s = stale($m); reset_log();
check($m->close_row(5, 'bukan pemotong', 7) === true && n('tr_pph_tindak') === 1 && in_array('commit', $db->calls, true), 'close_row sukses');

// ---- Baris basi: pengguna lain menang lebih dulu, penulis kedua ditolak tanpa menulis apa pun
seed('N'); $s = stale($m); $db->insert('tr_pph_tindak', array('id_detail_penerimaan' => 5) + $closed); reset_log();
$e = attempt(function () use ($m, $s, $refund) { $m->save_refund($s, $refund, 7); });
check($e instanceof InvalidArgumentException && strpos($e->getMessage(), 'berubah') !== false && n('tr_pph_pengembalian') === 0 && n('request_payment') === 0 && rolled_back(), 'refund basi setelah Close: ditolak');

seed('N'); $s = stale($m); $m->save_refund($s, $refund, 8); reset_log();
$e = attempt(function () use ($m) { $m->close_row(5, 'terlambat', 7); });
check($e instanceof InvalidArgumentException && strpos($e->getMessage(), 'berubah') !== false && n('tr_pph_tindak') === 0 && rolled_back(), 'Close basi setelah refund diajukan: ditolak');

seed('Y'); $s = stale($m); $db->insert('tr_pph_tindak', array('id_detail_penerimaan' => 5) + $closed); reset_log();
$e = attempt(function () use ($m, $s, $bukti) { $m->save_bukti($s, $bukti, 7); });
check($e instanceof InvalidArgumentException && strpos($e->getMessage(), 'berubah') !== false && n('tr_pph_bukti_potong') === 0 && rolled_back(), 'bukti basi setelah Close: ditolak');

seed('Y'); $s = stale($m); $m->save_bukti($s, $bukti, 8); reset_log();
$e = attempt(function () use ($m, $s, $bukti) { $m->save_bukti($s, array('no_bukti_potong' => 'BP-2') + $bukti, 7); });
check($e instanceof InvalidArgumentException && n('tr_pph_bukti_potong') === 1 && rolled_back(), 'bukti basi setelah bukti sudah tercatat: ditolak');

seed('N'); $s = stale($m); $db->query('UPDATE tr_invoicing SET pph_jurnal = 400000'); reset_log();
$e = attempt(function () use ($m, $s, $refund) { $m->save_refund($s, $refund, 7); });
check($e instanceof InvalidArgumentException && strpos($e->getMessage(), 'berubah') !== false && n('tr_pph_pengembalian') === 0 && rolled_back(), 'nominal berubah antara baca dan tulis: ditolak');

seed('N'); reset_log();
$e = attempt(function () use ($m) { $m->close_row(999, 'x', 7); });
check($e instanceof InvalidArgumentException && n('tr_pph_tindak') === 0 && rolled_back(), 'Close baris yang tidak ada: ditolak');

// ---- Aturan nomor bukti potong dicek di dalam transaksi
seed('Y'); $s = stale($m);
$db->insert('tr_pph_bukti_potong', array('no_record' => 'BPT/2026/10/0001', 'id_detail_penerimaan' => 99, 'id_customer' => 'C9', 'no_bukti_potong' => 'N-1', 'tanggal' => '2026-10-01', 'nilai_pph' => 1, 'file' => 'x.pdf', 'created_date' => '2026-10-01 00:00:00'));
reset_log();
$e = attempt(function () use ($m, $s, $bukti) { $m->save_bukti($s, array('no_bukti_potong' => 'N-1') + $bukti, 7); });
check($e instanceof InvalidArgumentException && strpos($e->getMessage(), 'customer lain') !== false && n('tr_pph_bukti_potong') === 1 && rolled_back(), 'nomor dipakai customer lain: ditolak dalam transaksi, rollback');
seed('Y'); $s = stale($m);
$db->insert('tr_pph_bukti_potong', array('no_record' => 'BPT/2026/10/0001', 'id_detail_penerimaan' => 98, 'id_customer' => 'C1', 'no_bukti_potong' => 'N-1', 'tanggal' => '2026-10-01', 'nilai_pph' => 1, 'file' => 'x.pdf', 'created_date' => '2026-10-01 00:00:00'));
reset_log();
$no = $m->save_bukti($s, array('no_bukti_potong' => 'N-1') + $bukti, 7);
check(is_string($no) && n('tr_pph_bukti_potong') === 2, 'nomor sama dari customer yang sama tetap boleh');

// ---- Kegagalan teknis: rollback, tidak ada tulisan tersisa
foreach (array('lock', 'insert:request_payment', 'insert:tr_pph_pengembalian') as $fault) {
    seed('N'); $s = stale($m); reset_log(); $db->fault = $fault;
    $e = attempt(function () use ($m, $s, $refund) { $m->save_refund($s, $refund, 7); });
    check($e instanceof RuntimeException && n('tr_pph_pengembalian') === 0 && n('request_payment') === 0 && rolled_back(), 'kegagalan ' . $fault . ': rollback penuh');
}
seed('N'); $s = stale($m); reset_log(); $db->failCommit = true;
$e = attempt(function () use ($m, $s, $refund) { $m->save_refund($s, $refund, 7); });
check($e instanceof RuntimeException && in_array('rollback', $db->calls, true) && n('tr_pph_pengembalian') === 0 && n('request_payment') === 0, 'commit gagal: rollback, tidak dianggap sukses');
seed('N'); reset_log(); $db->fault = 'insert:tr_pph_tindak';
$e = attempt(function () use ($m) { $m->close_row(5, 'x', 7); });
check($e instanceof RuntimeException && n('tr_pph_tindak') === 0 && rolled_back(), 'Close: kegagalan insert -> rollback');
seed('Y'); $s = stale($m); reset_log(); $db->fault = 'insert:tr_pph_bukti_potong';
$e = attempt(function () use ($m, $s, $bukti) { $m->save_bukti($s, $bukti, 7); });
check($e instanceof RuntimeException && n('tr_pph_bukti_potong') === 0 && rolled_back(), 'bukti: kegagalan insert -> rollback');

// ---- Retry setelah kegagalan tidak menggandakan
seed('N'); $s = stale($m); reset_log(); $db->fault = 'insert:request_payment';
attempt(function () use ($m, $s, $refund) { $m->save_refund($s, $refund, 7); });
$db->fault = ''; $no = $m->save_refund($s, $refund, 7);
check($no === 'KPPH/2026/11/0001' && n('tr_pph_pengembalian') === 1 && n('request_payment') === 1, 'retry setelah gagal: satu dokumen, nomor tidak loncat');

// ---- Pencarian berkas upload (hanya nama dari database)
seed('Y');
$db->insert('tr_pph_bukti_potong', array('no_record' => 'BPT/2026/11/0001', 'id_detail_penerimaan' => 5, 'id_customer' => 'C1', 'no_bukti_potong' => 'B', 'tanggal' => '2026-11-26', 'nilai_pph' => 1, 'file' => 'a.pdf', 'created_date' => '2026-11-26 00:00:00'));
$db->insert('tr_pph_pengembalian', array('no_dokumen' => 'KPPH/2026/11/0009', 'id_detail_penerimaan' => 5, 'nominal' => 1, 'coa_pph' => 'c', 'id_company' => '7', 'nm_company' => 'STM', 'bank' => 'b', 'no_rekening' => '1', 'nama_rekening' => 'n', 'surat' => 's.png', 'keterangan' => 'k', 'tanggal_request' => '2026-11-27', 'created_date' => '2026-11-27 00:00:00'));
$db->insert('tr_penerimaan_pph_23', array('id' => '00001/PNR-PPH-23/II/26', 'id_detail_penerimaan' => 77, 'id_inv' => 'INV1', 'nm_customer' => 'PT A', 'nm_project' => 'P', 'keterangan_invoice' => 'k', 'nilai_pph' => 1, 'nilai_setor' => 1, 'upload_bukti_setor' => 'l.pdf', 'created_date' => '2026-02-01 00:00:00'));
$db->insert('tr_penerimaan_pph_23', array('id' => '00002/PNR-PPH-23/II/26', 'id_detail_penerimaan' => 78, 'id_inv' => 'INV1', 'nm_customer' => 'PT A', 'nm_project' => 'P', 'keterangan_invoice' => 'k', 'nilai_pph' => 1, 'nilai_setor' => 1, 'upload_bukti_setor' => '', 'created_date' => '2026-02-02 00:00:00'));
check($m->berkas('bupot', '5') === array('dir' => 'uploads/pph_bukti_potong/', 'name' => 'a.pdf'), 'berkas bupot');
check($m->berkas('surat', 5) === array('dir' => 'uploads/pph_pengembalian/', 'name' => 's.png'), 'berkas surat');
check($m->berkas('lama', '00001/PNR-PPH-23/II/26') === array('dir' => 'uploads/penerimaan_pph_23/', 'name' => 'l.pdf'), 'berkas lama (id memuat "/")');
check($m->berkas('lama', '00002/PNR-PPH-23/II/26') === null, 'berkas lama tanpa file: null');
check($m->berkas('bupot', '6') === null && $m->berkas('lama', 'tidak-ada') === null, 'berkas tidak tercatat: null');
check($m->berkas('lain', '5') === null && $m->berkas(array('bupot'), '5') === null && $m->berkas('bupot', array(5)) === null && $m->berkas('users', '5') === null, 'jenis dan id tidak valid: null');
check($m->berkas('bupot', "5' OR '1'='1") === null && $m->berkas('bupot', '5 OR 1=1') === null, 'id disisipkan sebagai nilai terikat, bukan SQL');
$h = $m->get_history();
check(count($h) === 2 && $h[0]['id'] === '00002/PNR-PPH-23/II/26' && $h[1]['id'] === '00001/PNR-PPH-23/II/26' && $h[1]['file'] === 'l.pdf', 'History memuat id baris untuk tautan berkas');
$db->query('DROP TABLE tr_pph_pengembalian');
$db->data_cache = array(); // CI menyimpan daftar tabel; tanpa ini table_exists() masih menjawab "ada"
check($m->berkas('surat', '5') === null, 'tabel pengembalian belum dimigrasi: null, bukan error');

// ---- Draft Input Bukti Potong: upsert, tampil di baris, ikut terhapus saat Proses, ditolak untuk baris yang tidak menunggu bukti
$kosong = Pph_bukti_potong::validate_draft(array());
check($kosong === array('no_bukti_potong' => '', 'tanggal' => null, 'npwp' => '', 'nilai' => '') && $kosong + array('files' => array()) !== null, 'validate_draft: semua kosong diterima');
seed('Y'); $s = stale($m);
check($s['draft'] === null && $s['bisa_bukti'], 'tanpa draft: draft null');
check($m->save_draft($s, $kosong + array('files' => array()), 7) === true && n('tr_pph_bukti_potong_draft') === 1, 'draft kosong tersimpan');
$s = stale($m);
check($s['draft'] !== null && $s['draft']['files'] === array() && $s['status'] === 'menunggu' && $s['bisa_bukti'], 'baris tetap menunggu, draft terbaca');
$isi = Pph_bukti_potong::validate_draft(array('no_bukti_potong' => 'BP-D', 'tanggal' => '2026-11-26', 'npwp' => '01', 'nilai' => '1,000'));
$m->save_draft($s, $isi + array('files' => array('a.pdf', 'b.png')), 8);
$s = stale($m); $d = $s['draft'];
check(n('tr_pph_bukti_potong_draft') === 1 && $d['nomor'] === 'BP-D' && $d['tanggal'] === '2026-11-26' && $d['nilai'] === '1,000' && $d['files'] === array('a.pdf', 'b.png') && $d['oleh'] === '8', 'simpan ulang = update satu baris');
check($d['oleh'] === '8', 'tanpa tabel users: penyimpan draft tampil sebagai id');
$db->query('CREATE TABLE users(id_user INTEGER,nm_lengkap TEXT)'); $db->query("INSERT INTO users VALUES(8,'Budi Santoso')"); $db->data_cache = array();
check(stale($m)['draft']['oleh'] === 'Budi Santoso', 'penyimpan draft tampil sebagai nama lengkap');
$db->query('DROP TABLE users'); $db->data_cache = array();
check($m->berkas('draft', '5', 0) === array('dir' => 'uploads/pph_bukti_potong/', 'name' => 'a.pdf') && $m->berkas('draft', '5', 1)['name'] === 'b.png' && $m->berkas('draft', '5', 2) === null && $m->berkas('draft', '6') === null, 'berkas draft: urutan mulai 0');
$m->save_bukti($s, $bukti, 7);
check(n('tr_pph_bukti_potong') === 1 && n('tr_pph_bukti_potong_draft') === 0, 'Proses menghapus draft di transaksi yang sama');
seed('Y'); $s = stale($m); $m->save_draft($s, $isi + array('files' => array()), 7); $s = stale($m); reset_log(); $db->fault = 'insert:tr_pph_bukti_potong';
$e = attempt(function () use ($m, $s, $bukti) { $m->save_bukti($s, $bukti, 7); });
check($e instanceof RuntimeException && n('tr_pph_bukti_potong') === 0 && n('tr_pph_bukti_potong_draft') === 1 && rolled_back(), 'Proses gagal: draft tetap ada');
seed('N'); $s = stale($m); reset_log();
$e = attempt(function () use ($m, $s, $isi) { $m->save_draft($s, $isi + array('files' => array()), 7); });
check($e instanceof InvalidArgumentException && n('tr_pph_bukti_potong_draft') === 0 && rolled_back(), 'draft untuk baris yang tidak menunggu bukti: ditolak');
foreach (array(array('tanggal' => '2026-02-30'), array('no_bukti_potong' => str_repeat('1', 61)), array('nilai' => array('1'))) as $bad) {
    check(attempt(function () use ($bad) { Pph_bukti_potong::validate_draft($bad); }) instanceof InvalidArgumentException, 'validate_draft menolak isian tidak valid');
}

// ---- FOR UPDATE hanya untuk MySQL
$lock = new ReflectionMethod('Penerimaan_pph_23_model', 'lock_clause');
if (PHP_VERSION_ID < 80100) { $lock->setAccessible(true); }
$mysql = model((object) array('dbdriver' => 'mysqli'));
check($lock->invoke($mysql) === ' FOR UPDATE' && $lock->invoke($m) === '', 'lock_clause: MySQL pakai FOR UPDATE, SQLite tidak');

echo 'PASS Concurrency penerimaan_pph_23 (SQLite): ' . $checks . " checks\n";
