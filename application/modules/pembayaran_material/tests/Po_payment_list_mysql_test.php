<?php
// Payment invoice PO tampil di Pembayaran PR, dokumen lain di Non PR, dan tidak pernah di keduanya.
// Memakai database sementara di MySQL lokal; dilewati bila server tidak ada.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
mysqli_report(MYSQLI_REPORT_OFF);
$port = (int) (getenv('PO_LIST_TEST_PORT') ?: 3306);
$server = @new mysqli('127.0.0.1', 'root', getenv('PO_LIST_TEST_PASSWORD') ?: '', '', $port);
if ($server->connect_errno) { echo "SKIP: MySQL lokal tidak tersedia\n"; exit(0); }
function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException($message); }
function load_class($name, $directory) { return null; }
function base_url($path = '') { return '/' . $path; }
class BF_Model { public $db; public $input; }
$checks = 0;
function check($ok, $message) { global $checks; $checks++; if (!$ok) { throw new RuntimeException('FAIL: ' . $message); } }
require BASEPATH . 'database/DB.php';
require APPPATH . 'modules/pembayaran_material/models/Pembayaran_material_model.php';
require_once APPPATH . 'modules/pembayaran_material/libraries/Rp_transfer_payment.php';

$name = 'uji_po_list_' . bin2hex(random_bytes(5));
$server->query('CREATE DATABASE `' . $name . '` CHARACTER SET latin1');
try {
    $db = DB(['dbdriver' => 'mysqli', 'hostname' => '127.0.0.1', 'port' => $port, 'username' => 'root', 'password' => getenv('PO_LIST_TEST_PASSWORD') ?: '',
        'database' => $name, 'db_debug' => false, 'char_set' => 'utf8', 'dbcollat' => 'utf8_general_ci'], true);
    foreach ([
        "CREATE TABLE tr_expense (no_doc VARCHAR(50), exp_inv_po VARCHAR(5))",
        "CREATE TABLE payment_approve (id VARCHAR(40), no_doc VARCHAR(50), status INT, id_payment VARCHAR(40), tgl_bayar DATE, created_by VARCHAR(50),
            nm_supplier VARCHAR(50), payment_bank DECIMAL(20,2), jumlah DECIMAL(20,2), keterangan_pembayaran TEXT, link_doc TEXT)",
        "CREATE TABLE tr_rp_pengajuan_h (id INT, no_pengajuan VARCHAR(30), company_nama VARCHAR(50), status VARCHAR(20), deleted INT, decided_at DATETIME)",
        // Collation sengaja berbeda dari tr_expense.
        "CREATE TABLE tr_rp_pengajuan_d (id INT AUTO_INCREMENT PRIMARY KEY, no_dokumen VARCHAR(50), kategori VARCHAR(50), decision VARCHAR(20), dibayarkan DECIMAL(20,2), id_transfer INT)
            CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
        "CREATE TABLE tr_rp_transfer (id INT, id_pengajuan INT, urutan INT, bank VARCHAR(50), no_rek VARCHAR(50), nama VARCHAR(50), admin DECIMAL(20,2), bearer VARCHAR(20), status VARCHAR(20))",
        "INSERT INTO tr_expense VALUES ('RI-1','1'),('RI-2','1'),('RI-3','1'),('PI-2026-01-1','1'),('EXP-1',NULL)",
        "INSERT INTO tr_rp_pengajuan_h VALUES (1,'PGJ-1','STM','done',0,'2026-12-01')",
    ] as $sql) { check($db->query($sql) !== false, 'fixture: ' . $sql); }

    // 1 = dua RI, 2 = RI + kasbon, 3 = tanpa invoice PO, 4 = RI-nya ditolak (tinggal kasbon), 5 = PI alur lama
    $transfers = [1 => ['RI-1' => 1, 'RI-2' => 1], 2 => ['RI-3' => 1, 'KS-1' => 1], 3 => ['EXP-1' => 1], 4 => ['KS-2' => 1, 'RI-3' => 0], 5 => ['PI-2026-01-1' => 1]];
    foreach ($transfers as $id => $docs) {
        $db->insert('tr_rp_transfer', ['id' => $id, 'id_pengajuan' => 1, 'urutan' => $id, 'bank' => 'BCA', 'no_rek' => '1', 'nama' => 'Toko ' . $id, 'admin' => 0, 'bearer' => 'company', 'status' => 'approved']);
        foreach ($docs as $doc => $ok) {
            $db->insert('tr_rp_pengajuan_d', ['no_dokumen' => $doc, 'kategori' => 'Expense', 'decision' => $ok ? 'approved' : 'rejected', 'dibayarkan' => 100, 'id_transfer' => $id]);
        }
    }
    // Dokumen yang belum punya transfer: NOT IN tidak boleh mengosongkan daftar.
    $db->insert('tr_rp_pengajuan_d', ['no_dokumen' => 'RI-1', 'kategori' => 'Expense', 'decision' => 'approved', 'dibayarkan' => 1, 'id_transfer' => null]);
    $queue = function ($jenis, $search = '') use ($db) {
        $page = Rp_transfer_payment::queuePage($db, $search, 0, 10, null, 'asc', $jenis);
        check($page['filtered'] === count($page['rows']), 'jumlah antrean sama dengan barisnya');
        return implode(',', array_column($page['rows'], 'id')) . '/' . $page['total'];
    };
    check($queue(1) === '1,2,5/3', 'antrean PR: ' . $queue(1));
    check($queue(2) === '3,4/2', 'antrean Non PR: ' . $queue(2));
    check($queue(1, 'KS-1') === '2/3' && $queue(2, 'RI-1') === '/2', 'pencarian tetap di dalam jenisnya');
    check(Rp_transfer_payment::jenis($db, ['KS-1', 'RI-3']) === 1 && Rp_transfer_payment::jenis($db, ['KS-2', 'EXP-1']) === 2 && Rp_transfer_payment::jenis($db, []) === 2, 'jenis asal dokumen');

    // Sesudah dibayar: BK-1 dua RI, BK-2 campuran, BK-3 biasa, BK-4 PI lama, BK-5 tanpa supplier
    foreach ([['BK-1', 'RI-1', 200], ['BK-1', 'RI-2', 200], ['BK-2', 'RI-3', 300], ['BK-2', 'KS-1', 300], ['BK-3', 'EXP-1', 50], ['BK-4', 'PI-2026-01-1', 70], ['BK-5', 'KS-2', 80]] as $i => $p) {
        $db->insert('payment_approve', ['id' => 'RPA-' . $i, 'no_doc' => $p[1], 'status' => 2, 'id_payment' => $p[0], 'tgl_bayar' => '2026-12-0' . substr($p[0], 3),
            'created_by' => 'finance', 'nm_supplier' => 'Toko', 'payment_bank' => $p[2], 'jumlah' => 100, 'keterangan_pembayaran' => 'x']);
    }
    $db->insert('payment_approve', ['id' => 'RPA-9', 'no_doc' => 'RI-1', 'status' => 1, 'id_payment' => null, 'jumlah' => 1]);
    $model = (new ReflectionClass('Pembayaran_material_model'))->newInstanceWithoutConstructor();
    $model->db = $db;
    $list = function ($method, $search = '') use ($model) {
        $model->input = new class($search) { private $s; public function __construct($s) { $this->s = $s; }
            public function post() { return ['draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => $this->s], 'order' => [['column' => 0, 'dir' => 'asc']]]; } };
        ob_start(); $model->$method($audit); $json = json_decode(ob_get_clean(), true);
        check($audit['queries_ok'] && $json['recordsFiltered'] === count($json['data']), 'jumlah Payment List sama dengan barisnya');
        return $json;
    };
    $pr = $list('get_server_side_payment_list_pr'); $non = $list('get_server_side_payment_list_non_pr');
    check(array_column($pr['data'], 'no_payment') === ['BK-1', 'BK-2', 'BK-4'], 'tab PR: ' . json_encode($pr['data']));
    check(array_column($non['data'], 'no_payment') === ['BK-3', 'BK-5'], 'tab Non PR: ' . json_encode($non['data']));
    check($pr['data'][0]['no_doc'] === 'RI-1, RI-2' && $pr['data'][0]['nilai_bayar'] === '200.00' && $pr['data'][1]['no_doc'] === 'RI-3, KS-1', 'satu baris per payment, total tidak dobel');
    check($pr['data'][0]['supplier'] === 'Toko' && isset($non['data'][0]['requestor']), 'nama kolom tiap tab tetap');
    check(array_column($list('get_server_side_payment_list_pr', 'KS-1')['data'], 'no_payment') === ['BK-2'], 'pencarian tab PR');
    echo "PASS payment invoice PO di PR / Non PR: {$checks} checks\n";
} finally {
    $server->query('DROP DATABASE `' . $name . '`');
}
