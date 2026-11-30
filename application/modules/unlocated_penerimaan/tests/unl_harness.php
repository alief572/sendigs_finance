<?php
// Harness tes integrasi Unlocated Penerimaan: CI DB driver asli + database fixture sekali pakai di MySQL lokal.
// Jalankan di container aplikasi (PHP 7.4):
//   docker exec sendigs_ss php /var/www/html/application/modules/unlocated_penerimaan/tests/<Test>.php --isolated-local-db
if (PHP_SAPI !== 'cli' || !in_array('--isolated-local-db', $argv, true)) exit("Requires --isolated-local-db; creates and drops its own unl_t_* fixture databases on the local MySQL.\n");

$root = dirname(__DIR__, 4);
define('BASEPATH', $root . '/system/');
define('APPPATH', $root . '/application/');
define('ENVIRONMENT', 'development');
require APPPATH . 'config/development/database.php';
$DBCFG = $db; unset($db);
$CFG0 = $DBCFG['default'];
if (!in_array($CFG0['hostname'], array('mysql', '127.0.0.1', 'localhost'), true)) exit("Refused: default DB host is not local.\n");

$SUFFIX = bin2hex(random_bytes(3));
define('T_ERP', 'unl_t_erp_' . $SUFFIX);
define('DBCNL', 'unl_t_cnl_' . $SUFFIX);
$T_ACC = array('accounting_stm' => 'unl_t_stm_' . $SUFFIX, 'accounting_vuca' => 'unl_t_vuca_' . $SUFFIX, 'accounting_sustain' => 'unl_t_sus_' . $SUFFIX);
define('T_COA', '2101-09-99');

function log_message($level, $message) {}
function is_php($v) { return version_compare(PHP_VERSION, $v, '>='); }
function html_escape($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function remove_invisible_characters($str, $url_encoded = true)
{
    $p = array('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/S');
    if ($url_encoded) { $p[] = '/%0[0-8bcef]/i'; $p[] = '/%1[0-9a-f]/i'; $p[] = '/%7f/i'; }
    do { $str = preg_replace($p, '', $str, -1, $count); } while ($count);
    return $str;
}
function &get_instance() { return $GLOBALS['CI']; }
function base_url($path = '') { return 'http://localhost/' . $path; }
$DENY = array();
function has_permission($p) { return !in_array($p, $GLOBALS['DENY'], true); }
function int_to_roman($m) { return array(1=>'I',2=>'II',3=>'III',4=>'IV',5=>'V',6=>'VI',7=>'VII',8=>'VIII',9=>'IX',10=>'X',11=>'XI',12=>'XII')[(int)$m]; }

require BASEPATH . 'database/DB.php';

function tdb($name)
{
    $c = $GLOBALS['CFG0'];
    $params = array('dsn' => '', 'hostname' => $c['hostname'], 'username' => $c['username'], 'password' => $c['password'], 'database' => $name,
        'dbdriver' => 'mysqli', 'dbprefix' => '', 'pconnect' => false, 'db_debug' => false, 'cache_on' => false, 'cachedir' => '',
        'char_set' => 'utf8', 'dbcollat' => 'utf8_general_ci', 'swap_pre' => '', 'encrypt' => false, 'compress' => false,
        'stricton' => false, 'failover' => array(), 'save_queries' => true);
    $d =& DB($params, true);
    return $d;
}

class T_Loader
{
    public function database($group, $return = false) { return $GLOBALS['ACC'][$group]; }
    public function library($name) {}
    public function model($name) {}
}
class T_Config
{
    public $items = array();
    public function load($file, $sections = false, $fail = false) {}
    public function item($key, $section = null) { return isset($this->items[$key]) ? $this->items[$key] : null; }
}
class T_Auth { public function user_id() { return '99'; } public function user_name() { return 'tester'; } }
class T_Input
{
    public $data = array();
    public function post($key = null) { return $key === null ? $this->data : (isset($this->data[$key]) ? $this->data[$key] : null); }
}
class T_CI { public $db, $load, $config, $auth, $input; }
class BF_Model
{
    public function __construct() {}
    public function __get($key) { return get_instance()->$key; }
}

$CHECKS = 0;
function check($ok, $message)
{
    global $CHECKS; $CHECKS++;
    if (!$ok) throw new RuntimeException('FAIL: ' . $message);
    echo "  ok  $message\n";
}

/** Membuat database fixture dari struktur tabel asli (CREATE TABLE ... LIKE) dan mengembalikan koneksi admin mysqli. */
function unl_fixture()
{
    global $CFG0, $DBCFG, $T_ACC;
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $m = new mysqli($CFG0['hostname'], $CFG0['username'], $CFG0['password']);
    $m->query("SET SESSION sql_mode=''");
    $src = $CFG0['database'];
    $m->query('CREATE DATABASE `' . T_ERP . '`');
    foreach (array('tr_alokasi', 'tr_alokasi_detail', 'tr_alokasi_split', 'ms_bank', 'list_bank', 'tr_jurnal', 'log_alokasi_history', 'tr_kwitansi_deposit',
        'tr_penerimaan_piutang', 'tr_penerimaan_piutang_detail', 'tr_invoicing', 'ms_invoice_coa_mapping') as $t)
        $m->query('CREATE TABLE `' . T_ERP . "`.`$t` LIKE `$src`.`$t`");
    $m->select_db(T_ERP);
    $migration = file_get_contents(dirname(__DIR__) . '/migrations/001_create_tr_unlocated_penerimaan.sql');
    $m->multi_query($migration); do { if ($r = $m->store_result()) $r->free(); } while ($m->more_results() && $m->next_result());
    $m->query('INSERT INTO `' . T_ERP . "`.list_bank SELECT * FROM `$src`.list_bank");
    $m->query('INSERT INTO `' . T_ERP . "`.ms_bank SELECT * FROM `$src`.ms_bank WHERE id IN (2,18,20,21)");
    $m->query('CREATE DATABASE `' . DBCNL . '`');
    $m->query('CREATE TABLE `' . DBCNL . '`.kons_tr_company LIKE `' . $DBCFG['consultant']['database'] . '`.kons_tr_company');
    $m->query('INSERT INTO `' . DBCNL . '`.kons_tr_company SELECT * FROM `' . $DBCFG['consultant']['database'] . '`.kons_tr_company WHERE id IN (3,4,7)');
    foreach ($T_ACC as $group => $name) {
        $from = $DBCFG[$group]['database'];
        $m->query("CREATE DATABASE `$name`");
        foreach (array('coa_master', 'jarh', 'jurnal', 'pastibisa_tb_cabang') as $t) $m->query("CREATE TABLE `$name`.`$t` LIKE `$from`.`$t`");
        $m->query("INSERT INTO `$name`.coa_master SELECT * FROM `$from`.coa_master WHERE no_perkiraan IN ('1101-02-01','1101-02-03') GROUP BY no_perkiraan");
        $m->query("INSERT INTO `$name`.coa_master (no_perkiraan, nama) VALUES ('" . T_COA . "', 'Penerimaan Belum Teridentifikasi')");
        $m->query("INSERT INTO `$name`.pastibisa_tb_cabang SELECT * FROM `$from`.pastibisa_tb_cabang WHERE nocab='101' LIMIT 1");
        $m->query("UPDATE `$name`.pastibisa_tb_cabang SET nobum=5 WHERE nocab='101'");
    }
    return $m;
}

function unl_drop($m)
{
    global $T_ACC;
    foreach (array_merge(array(T_ERP, DBCNL), array_values($T_ACC)) as $name) { try { $m->query("DROP DATABASE IF EXISTS `$name`"); } catch (Throwable $e) {} }
}

/** CI tiruan dengan koneksi CI asli ke database fixture. */
function unl_ci()
{
    global $T_ACC;
    $ci = new T_CI();
    $ci->db = tdb(T_ERP);
    $GLOBALS['ACC'] = array();
    foreach ($T_ACC as $group => $name) $GLOBALS['ACC'][$group] = tdb($name);
    $ci->load = new T_Loader(); $ci->config = new T_Config(); $ci->auth = new T_Auth(); $ci->input = new T_Input();
    $ci->config->items['coa_penerimaan_belum_teridentifikasi'] = T_COA;
    $GLOBALS['CI'] = $ci;
    return $ci;
}

/** Satu transaksi rekening koran + split. $splits = [[jenis, nominal], ...]; mengembalikan id split sesuai urutan. */
function unl_txn($m, $id, $bank, $date, $debit, $kredit, $text, $splits)
{
    $erp = T_ERP;
    $m->query("INSERT INTO `$erp`.tr_alokasi_detail (id,id_header,tipe_bank,jenis_bank,tanggal_transaksi,keterangan,nominal_debit,nominal_kredit,saldo,status_approval,sts)
        VALUES ('$id','H1',$bank,(SELECT bank FROM `$erp`.ms_bank WHERE id=$bank),'$date','" . $m->real_escape_string($text) . "',$debit,$kredit,0,'approved','" . ($splits ? '8' : '0') . "')");
    $ids = array();
    foreach ($splits as $s) {
        $m->query("INSERT INTO `$erp`.tr_alokasi_split (id_alokasi_detail,jenis_alokasi,nominal,created_by,created_date) VALUES ('$id',{$s[0]},{$s[1]},'1',NOW())");
        $ids[] = $m->insert_id;
    }
    return $ids;
}

function unl_one($m, $sql) { $r = $m->query($sql); return $r ? $r->fetch_assoc() : null; }
