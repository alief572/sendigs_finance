<?php
// Controller, model, dan template cetak asli dengan input/DB perekam. Tanpa DB.
define('BASEPATH', __DIR__);
#[AllowDynamicProperties]
class Admin_Controller {}
class BF_Model {}
date_default_timezone_set('Asia/Jakarta');
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
require dirname(__DIR__, 3) . '/helpers/json_helper.php';
require dirname(__DIR__) . '/controllers/Kwitansi_deposit.php';
require dirname(__DIR__) . '/models/Kwitansi_deposit_model.php';
function base_url($p = '') { return '/' . $p; }
function show_error($m, $code = 500) { $GLOBALS['error'] = array($code, $m); }
$n = 0;
function ok($c, $m) { global $n; if (!$c) { throw new RuntimeException($m); } $n++; }

class KwAuth { public $restricted = array(); function restrict($p) { $this->restricted[] = $p; } }
class KwInput { public $v = array(); function post($k) { return $this->v[$k] ?? null; } }
class KwDb { public $writes = array(), $fail = false; function update($t, $d, $w) { $this->writes[] = array($t, $d, $w); return !$this->fail; } }
class KwLoad {
    public $view;
    function view($view, $data) {
        $this->view = $view;
        extract($data);
        list($module, $file) = explode('/', $view);
        include dirname(__DIR__, 2) . '/' . $module . '/views/' . $file . '.php';
    }
}
// Method simpan memakai model asli; hanya pembacaan yang diganti.
class KwModel extends Kwitansi_deposit_model {
    public $header;
    function __construct() { $this->db = new KwDb; }
    public $db;
    function get_kwitansi_by_id($id) { return $this->header; }
    function get_companies() { return array(array('id' => '3', 'nm_company' => 'Sustain'), array('id' => '4', 'nm_company' => 'Vuca'), array('id' => '7', 'nm_company' => 'STM')); }
}

function run($post = array(), $header = array(), $dbFail = false) {
    $c = (new ReflectionClass('Kwitansi_deposit'))->newInstanceWithoutConstructor();
    $c->auth = new KwAuth; $c->input = new KwInput; $c->load = new KwLoad; $c->Kwitansi_deposit_model = new KwModel;
    $c->input->v = $post + array('company' => '7', 'keterangan_print' => " Deposit <b>training</b>\nbaris dua ");
    $c->Kwitansi_deposit_model->header = $header === null ? null : $header + array('no_kwitansi' => 'KD/2026/12/0001', 'nm_customer' => 'PT <Kiyokuni>', 'nilai_kwitansi' => '1500000.00', 'tanggal_kwitansi' => '2026-12-01');
    $c->Kwitansi_deposit_model->db->fail = $dbFail;
    $GLOBALS['error'] = null;
    ob_start(); $c->print_kwitansi('1'); $html = ob_get_clean();
    return array($c, $html);
}

list($c, $html) = run();
ok($c->auth->restricted === array('Kwitansi_Deposit.View'), 'izin View diperiksa');
ok($c->load->view === 'invoicing/print_kwitansi', 'STM memakai template kwitansi Invoicing');
ok(strpos($html, 'Nomor Kwitansi') !== false && strpos($html, 'Nomor Invoice') === false && strpos($html, 'KD/2026/12/0001') !== false, 'label dan nomor kwitansi');
ok(strpos($html, 'DPP Nilai Lain') === false && strpos($html, 'PPN 12%') === false, 'baris DPP dan PPN disembunyikan');
ok(substr_count($html, '1,500,000') === 3, 'nilai di Harga, Total Harga, dan kotak Rp');
ok(preg_match('/Satu\s+Juta\s+Lima\s+Ratus\s+Ribu\s+Rupiah/i', $html) === 1, 'terbilang');
ok(strpos($html, '01 December 2026') !== false && strpos($html, 'Nomor PO') === false, 'tanggal kwitansi; tanpa Nomor PO');
ok(strpos($html, '<b>training') === false && strpos($html, 'PT <Kiyokuni>') === false, 'isian di-escape');
ok($c->Kwitansi_deposit_model->db->writes === array(array('tr_invoicing', array('print_keterangan' => "Deposit <b>training</b>\nbaris dua"),
    array('no_invoice' => 'KD/2026/12/0001', 'tax_treatment' => 'DEP'))), 'hanya keterangan baris DEP yang ditulis');

list($c, $html) = run(array('company' => '3'));
ok($c->load->view === 'invoicing/print_kwitansi' && strpos($html, 'PT. Sentral Sustainability Consulting') !== false, 'kop Sustain');
list($c, $html) = run(array('company' => '4'));
ok($c->load->view === 'invoicing/print_kwitansi_vuca' && strpos($html, 'PT. Vuca Strategi Bisnis') !== false && strpos($html, 'Nomor Kwitansi') !== false
    && strpos($html, 'PPN 12%') === false, 'Vuca: template Vuca, tanpa PPN');

foreach (array(array('company' => '99'), array('company' => null), array('company' => array('7')), array('keterangan_print' => '  '),
    array('keterangan_print' => str_repeat('a', 1001))) as $bad) {
    list($c, $html) = run($bad);
    ok($GLOBALS['error'][0] === 400 && $html === '' && !$c->Kwitansi_deposit_model->db->writes, 'ditolak tanpa menulis: ' . substr(json_encode($bad), 0, 50));
}
list($c, $html) = run(array(), null);
ok($GLOBALS['error'][0] === 404 && $html === '' && !$c->Kwitansi_deposit_model->db->writes, 'kwitansi tidak ada');
list($c, $html) = run(array(), array(), true);
ok($GLOBALS['error'][0] === 500 && $html === '', 'gagal simpan: tidak mencetak');

// Template Invoicing tanpa variabel baru tetap seperti semula.
$data_invoice = (object) array('no_invoice' => 'INV-1', 'no_po' => '', 'nm_customer' => 'A', 'total_nominal' => 100, 'pajak' => 11, 'dpp_nilai_lain' => 92, 'print_keterangan' => '', 'tanggal_invoice' => '2026-01-01');
$id_company = 7;
foreach (array('print_kwitansi', 'print_kwitansi_vuca') as $file) {
    ob_start(); include dirname(__DIR__, 2) . '/invoicing/views/' . $file . '.php'; $html = ob_get_clean();
    ok(strpos($html, 'Nomor Invoice') !== false && strpos($html, 'Nomor PO') !== false && strpos($html, 'DPP Nilai Lain') !== false && strpos($html, 'PPN 12%') !== false, "$file: Invoicing tidak berubah");
}

echo 'PASS Print kwitansi deposit: ' . $n . " checks\n";
