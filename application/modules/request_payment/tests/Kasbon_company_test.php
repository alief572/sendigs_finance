<?php
// Regresi: company Kasbon dari PR = departemen pembuat PR (bukan departemen Finance pembuat dokumen kasbon).
define('BASEPATH', __DIR__);
#[\AllowDynamicProperties]
class BF_Model { public function __construct() {} public function __get($n) { return null; } }
require dirname(__DIR__) . '/models/Request_payment_model.php';

class Kc_db {
    public $rows = array();
    private $table;
    public function select($f) { return $this; }
    public function from($t) { $this->table = explode(' ', $t)[0]; return $this; }
    public function join() { return $this; }
    public function where() { return $this; }
    public function limit() { return $this; }
    public function get() { return $this->get_where($this->table, array()); }
    public function get_where($t, $w) { return new Kc_res($this->rows[$t] ?? null); }
    public function error() { return array('code' => 0, 'message' => ''); }
}
class Kc_res {
    private $row;
    public function __construct($row) { $this->row = $row === null ? null : (object) $row; }
    public function row() { return $this->row; }
    public function num_rows() { return $this->row === null ? 0 : 1; }
}
class Kc_model extends Request_payment_model {
    public $consult = array('company_id' => null, 'company_nama' => '');
    public function __construct() { $this->db = new Kc_db(); }
    public function get_company_names_lookup() { return array('4' => 'Vuca', '7' => 'STM'); }
    public function resolve_consultant_company($r) { return $this->consult; }
    // HRIS: DEP013 (IT) -> Vuca, selain itu kosong
    public function resolve_company_via_hris_dept($d) {
        return $d === 'DEP013' ? array('company_id' => '4', 'company_nama' => 'Vuca') : array('company_id' => null, 'company_nama' => '');
    }
}

function check($name, $got, $want)
{
    if ($got !== $want) {
        fwrite(STDERR, "FAIL $name: " . json_encode($got) . ", seharusnya " . json_encode($want) . "\n");
        exit(1);
    }
}

$row = (object) array('no_dokumen' => 'KS-2026-00386', 'kategori' => 'Kasbon', 'hris_company_id' => 'COM003', 'department_id' => 'DEP006');
$base = array(
    'tr_kasbon' => array('tipe_pr' => 'pr departemen', 'id_pr' => 'PRN26110017', 'no_kasbon_consultant' => null),
    'tr_pr_detail_kasbon' => array('id' => 1),
    'rutin_non_planning_header' => array('department_id' => 'DEP013'),
);

// 1. Pembuat PR di departemen Vuca -> Vuca, walau dokumen dibuat Finance (STM)
$m = new Kc_model(); $m->db->rows = $base;
check('pr departemen', $m->resolve_row_company($row), array('company_id' => '4', 'company_nama' => 'Vuca'));

// 2. Kasbon konsultan: company consultant tetap menang
$m = new Kc_model(); $m->db->rows = $base; $m->consult = array('company_id' => '7', 'company_nama' => 'STM');
check('konsultan menang', $m->resolve_row_company($row)['company_nama'], 'STM');

// 3. Pembuat PR tak ditemukan -> jatuh ke jalur HRIS lama (finance = STM)
$m = new Kc_model(); $m->db->rows = array_diff_key($base, array('rutin_non_planning_header' => 0));
check('fallback', $m->resolve_kasbon_pr_company('KS-2026-00386'), array('company_id' => null, 'company_nama' => ''));

// 4. Detail kasbon kosong -> tidak dianggap kasbon PR
$m = new Kc_model(); $m->db->rows = array_diff_key($base, array('tr_pr_detail_kasbon' => 0));
check('tanpa detail', $m->resolve_kasbon_pr_company('KS-2026-00386'), array('company_id' => null, 'company_nama' => ''));

// 5. Kasbon umum (tipe_pr bukan departemen/stok) -> tidak berubah
$m = new Kc_model(); $m->db->rows = $base; $m->db->rows['tr_kasbon']['tipe_pr'] = 'kasbon';
check('kasbon umum', $m->resolve_kasbon_pr_company('KS-2026-00386'), array('company_id' => null, 'company_nama' => ''));

echo "PASS Kasbon company dari pembuat PR: 5 scenarios\n";
