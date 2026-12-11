<?php
// Regresi: Request By di form Transfer/Submit = pemohon asli, bukan pembuat record di finance.
define('BASEPATH', __DIR__);
class BF_Model { public function __construct() {} public function __get($n) { return null; } }
require dirname(__DIR__) . '/models/Request_payment_model.php';

// Fake query builder: baris dipilih berdasarkan nama tabel terakhir.
class Rb_db {
    public $rows = array();
    private $table;
    public function select($f) { return $this; }
    public function from($t) { $this->table = explode(' ', $t)[0]; return $this; }
    public function join() { return $this; }
    public function where() { return $this; }
    public function limit() { return $this; }
    public function get() { return $this->get_where($this->table, array()); }
    public function get_where($t, $w) { return new Rb_res($this->rows[$t] ?? null); }
    public function query($sql, $bind) { return new Rb_res($this->rows['users'] ?? null); }
    public function error() { return array('code' => 0, 'message' => ''); }
}
class Rb_res {
    private $row;
    public function __construct($row) { $this->row = $row === null ? null : (object) $row; }
    public function row() { return $this->row; }
    public function num_rows() { return $this->row === null ? 0 : 1; }
}
class Rb_model extends Request_payment_model {
    public $db;
    public $consultant;
    public function __construct() { $this->db = new Rb_db(); $this->consultant = new Rb_db(); }
}

$checks = 0;
function expect($want, $doc, $kategori, array $db, array $kons = array())
{
    global $checks;
    $m = new Rb_model();
    $m->db->rows = $db;
    $m->consultant->rows = $kons;
    $got = $m->resolve_request_by($doc, $kategori, 'Finance');
    if ($got !== $want) {
        fwrite(STDERR, "FAIL $doc $kategori: $got, seharusnya $want\n");
        exit(1);
    }
    $checks++;
}

$kons = array('kons_tr_kasbon_project_header' => array('created_by' => '110'), 'users' => array('nm_lengkap' => 'Masika', 'username' => 'masika'));
$cash = array('tr_pr_non_po' => array('no_pr' => 'PR-1', 'jenis_pr' => 'pr departemen'), 'rutin_non_planning_header' => array('nm_lengkap' => 'Risa'));
$kasbon = array(
    'tr_kasbon' => array('tipe_pr' => 'pr stok', 'id_pr' => 'PR-2', 'no_kasbon_consultant' => null),
    'tr_pr_detail_kasbon' => array('id' => 1),
    'material_planning_base_on_produksi' => array('nm_lengkap' => 'Eca'),
);

expect('Masika', 'DPM-1', 'Direct Payment', array(), $kons);
expect('Finance', 'DPM-1', 'Direct Payment', array());
expect('Risa', 'DPM-2', 'Cash', $cash, $kons);
expect('Eca', 'KS-1', 'Kasbon', $kasbon);
// Kasus KS-2026-00386: kasbon PR departemen, pembuat PR (Abdul) harus menimpa 'Finance'
$kasbonDept = $kasbon;
$kasbonDept['tr_kasbon']['tipe_pr'] = 'pr departemen';
$kasbonDept['rutin_non_planning_header'] = array('nm_lengkap' => 'Abdul');
unset($kasbonDept['material_planning_base_on_produksi']);
expect('Abdul', 'KS-2026-00386', 'Kasbon', $kasbonDept);
expect('Finance', 'KS-1', 'Kasbon', array_diff_key($kasbon, array('tr_pr_detail_kasbon' => 0)));
expect('Masika', 'KS-1', 'Kasbon', array_replace($kasbon, array('tr_kasbon' => array('tipe_pr' => 'pr stok', 'id_pr' => 'PR-2', 'no_kasbon_consultant' => 'K-1'))), $kons);
expect('Finance', 'KS-9', 'Kasbon', array());
expect('Finance', 'RQ-1', 'Transport', $cash, $kons);

echo "PASS Request By resolve: $checks scenarios\n";
