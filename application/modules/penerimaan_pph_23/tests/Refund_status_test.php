<?php
// Status pengembalian (KPPH) di menu Bukti Potong PPh dibaca dari data Request Payment sungguhan: model asli di atas
// SQLite memori. Memastikan tahap Request Payment, Approval PGJ, Menunggu Payment, dan Dibayar (voucher + tanggal bayar).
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

const KPPH_DOC = 'KPPH/2026/12/0001';
function stage_row($m) { $r = $m->get_rows('2026-12-05', 5); check(count($r) === 1, 'baris penerimaan harus satu'); return $r[0]; }
function setup_refund($withRequestPayment = true) {
    global $db;
    seed('N');
    $db->insert('tr_pph_pengembalian', array('no_dokumen' => KPPH_DOC, 'id_detail_penerimaan' => 5, 'id_inv' => 'INV1', 'id_customer' => 'C1', 'nm_customer' => 'PT A',
        'nominal' => '300000.00', 'coa_pph' => '1106-01-02', 'id_company' => '7', 'nm_company' => 'STM', 'bank' => 'BCA', 'no_rekening' => '123',
        'nama_rekening' => 'PT A', 'surat' => 's.pdf', 'keterangan' => 'k', 'tanggal_request' => '2026-12-01', 'created_by' => 'u', 'created_date' => '2026-12-01 10:00:00'));
    if ($withRequestPayment) {
        $db->insert('request_payment', array('no_doc' => KPPH_DOC, 'tipe' => 'pengembalian_pph', 'status' => 1, 'jumlah' => 300000, 'tanggal' => '2026-12-01'));
    }
}
function pengajuan($status, $deleted = 0) {
    global $db;
    $db->insert('tr_rp_pengajuan_h', array('id' => 1, 'no_pengajuan' => 'PGJ-2612-0001', 'deleted' => $deleted, 'status' => $status));
    $db->insert('tr_rp_pengajuan_d', array('id_pengajuan' => 1, 'no_dokumen' => KPPH_DOC));
}
function approval($status, $idPayment = '', $tglBayar = null) {
    global $db;
    $db->insert('payment_approve', array('id' => 'RPA-1', 'no_doc' => KPPH_DOC, 'status' => $status, 'id_payment' => $idPayment, 'tgl_bayar' => $tglBayar));
}

$m = model($db);

setup_refund();
$r = stage_row($m)['refund'];
check($r['no'] === KPPH_DOC && $r['tahap'] === 'Di Request Payment' && $r['no_payment'] === null, 'Tahap 1: dokumen baru di Request Payment: ' . json_encode($r));

setup_refund(); pengajuan('pending');
check(stage_row($m)['refund']['tahap'] === 'Approval PGJ-2612-0001', 'Tahap 2: PGJ menunggu approval');

setup_refund(); pengajuan('pending', 1);
check(stage_row($m)['refund']['tahap'] === 'Di Request Payment', 'PGJ yang dihapus tidak dianggap menunggu approval');

setup_refund(); pengajuan('done'); approval(1);
$r = stage_row($m)['refund'];
check($r['tahap'] === 'Menunggu Payment' && $r['no_payment'] === null, 'Tahap 3: disetujui, menunggu Payment: ' . json_encode($r));

setup_refund(); pengajuan('done'); approval(2, 'BK-BCA-1226-0001', '2026-12-03');
$r = stage_row($m)['refund'];
check($r['tahap'] === 'Dibayar' && $r['no_payment'] === 'BK-BCA-1226-0001' && $r['tanggal_bayar'] === '2026-12-03', 'Tahap 4: dibayar dengan voucher dan tanggal: ' . json_encode($r));

setup_refund(); pengajuan('done'); approval(2, '', '2026-12-03');
check(stage_row($m)['refund']['no_payment'] === 'RPA-1', 'Tanpa id_payment, nomor payment memakai id approval');

setup_refund(false);
check(stage_row($m)['refund']['tahap'] === 'Perlu dicek di Request Payment', 'Dokumen tanpa baris Request Payment ditandai untuk dicek');

// Nomor dokumen ber-slash tidak boleh salah cocok dengan dokumen lain.
setup_refund(); pengajuan('done'); approval(2, 'BK-1', '2026-12-03');
$db->insert('payment_approve', array('id' => 'RPA-9', 'no_doc' => 'KPPH/2026/12/0009', 'status' => 2, 'id_payment' => 'BK-9', 'tgl_bayar' => '2026-12-09'));
check(stage_row($m)['refund']['no_payment'] === 'BK-1', 'Payment dokumen lain tidak boleh terbaca');

echo "PASS Status pengembalian KPPH dari data Request Payment: $checks checks\n";
