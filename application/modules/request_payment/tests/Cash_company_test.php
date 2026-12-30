<?php
// Regresi: company dokumen Cash = departemen pembuat PR asal (bukan departemen Finance pembuat dokumen Cash).
// Kasus asal: DPM-2026-00140 (PRA260007 dibuat Syabani/HSE=Sustain, dokumen dibuat Finance=STM) tampil STM.
define('BASEPATH', __DIR__);
#[\AllowDynamicProperties]
class BF_Model { public function __construct() {} public function __get($n) { return null; } }
require dirname(__DIR__) . '/models/Request_payment_model.php';

class Cc_db {
    public $rows = array();
    private $table;
    public function select($f) { return $this; }
    public function from($t) { $this->table = explode(' ', $t)[0]; return $this; }
    public function join() { return $this; }
    public function where() { return $this; }
    public function limit() { return $this; }
    public function get() { return $this->get_where($this->table, array()); }
    public function get_where($t, $w) { return new Cc_res($this->rows[$t] ?? null); }
    public function error() { return array('code' => 0, 'message' => ''); }
}
class Cc_res {
    private $row;
    public function __construct($row) { $this->row = $row === null ? null : (object) $row; }
    public function row() { return $this->row; }
    public function num_rows() { return $this->row === null ? 0 : 1; }
}
class Cc_model extends Request_payment_model {
    public function __construct() { $this->db = new Cc_db(); }
    public function get_company_names_lookup() { return array('3' => 'Sustain', '4' => 'Vuca', '7' => 'STM'); }
    public function resolve_consultant_company($r) { return array('company_id' => null, 'company_nama' => ''); }
    // HRIS: DEP002 (HSE) -> Sustain, DEP013 (IT) -> Vuca, DEP006 (Finance) -> STM, lainnya kosong
    public function resolve_company_via_hris_dept($d) {
        $m = array('DEP002' => array('3', 'Sustain'), 'DEP013' => array('4', 'Vuca'), 'DEP006' => array('7', 'STM'));
        return isset($m[$d]) ? array('company_id' => $m[$d][0], 'company_nama' => $m[$d][1]) : array('company_id' => null, 'company_nama' => '');
    }
}

function check($name, $got, $want)
{
    if ($got !== $want) {
        fwrite(STDERR, "FAIL $name: " . json_encode($got) . ", seharusnya " . json_encode($want) . "\n");
        exit(1);
    }
}

// Baris kartu: dokumen dibuat Finance (hris_company_id COM003 -> STM lewat jalur HRIS langsung)
$row = (object) array('no_dokumen' => 'DPM-2026-00140', 'kategori' => 'Cash', 'request_by' => 'Finance', 'hris_company_id' => 'COM003', 'department_id' => 'DEP006');
$sustain = array('company_id' => '3', 'company_nama' => 'Sustain');
$stm     = array('company_id' => '7', 'company_nama' => 'STM');

function model_with($jenis, $tbl, $maker)
{
    $m = new Cc_model();
    $m->db->rows = array('tr_pr_non_po' => array('no_pr' => 'PR1', 'jenis_pr' => $jenis));
    if ($tbl !== null) { $m->db->rows[$tbl] = $maker; }
    return $m;
}
$syabani = array('nm_lengkap' => 'Syabani', 'department_id' => 'DEP002');

// 1-3. Tiga jenis PR: pembuat PR di HSE -> Sustain, walau dokumen dibuat Finance (STM)
check('pr asset', model_with('pr asset', 'tran_pr_header', $syabani)->resolve_row_company($row), $sustain);
check('pr departemen', model_with('pr departemen', 'rutin_non_planning_header', $syabani)->resolve_row_company($row), $sustain);
check('pr stok', model_with('pr stok', 'material_planning_base_on_produksi', $syabani)->resolve_row_company($row), $sustain);

// 4. Pembuat PR di departemen Vuca -> Vuca
check('vuca', model_with('pr asset', 'tran_pr_header', array('nm_lengkap' => 'X', 'department_id' => 'DEP013'))->resolve_row_company($row), array('company_id' => '4', 'company_nama' => 'Vuca'));

// 5. Pembuat PR memang Finance (STM) -> tetap STM
check('pr dari finance', model_with('pr asset', 'tran_pr_header', array('nm_lengkap' => 'Finance', 'department_id' => 'DEP006'))->resolve_row_company($row), $stm);

// 6. Fallback ke jalur HRIS lama (STM): PR tak ditemukan, jenis PR tak dikenal, tanpa departemen, departemen belum dipetakan
check('pr tak ditemukan', model_with('pr asset', null, null)->resolve_row_company($row), $stm);
check('jenis tak dikenal', model_with('pr lain', 'tran_pr_header', $syabani)->resolve_row_company($row), $stm);
check('tanpa departemen', model_with('pr asset', 'tran_pr_header', array('nm_lengkap' => 'X', 'department_id' => null))->resolve_row_company($row), $stm);
check('departemen belum dipetakan', model_with('pr asset', 'tran_pr_header', array('nm_lengkap' => 'X', 'department_id' => 'DEP999'))->resolve_row_company($row), $stm);
$m = new Cc_model();
check('dokumen cash tak ada', $m->resolve_row_company($row), $stm);

// 7. Kategori lain tidak melewati jalur Cash
$exp = (object) array('no_dokumen' => 'EXP-2026-00001', 'kategori' => 'Expense', 'request_by' => 'Finance', 'hris_company_id' => 'COM003', 'department_id' => 'DEP006');
check('bukan cash', model_with('pr asset', 'tran_pr_header', $syabani)->resolve_row_company($exp), $stm);

// 8. Pengecualian per dokumen tetap menang atas jalur Cash
// (helper asli dimuat model; RQ-2026-00225 terdaftar -> Vuca)
$ovr = clone $row; $ovr->no_dokumen = 'RQ-2026-00225';
check('override menang', model_with('pr asset', 'tran_pr_header', $syabani)->resolve_row_company($ovr), array('company_id' => '4', 'company_nama' => 'Vuca'));

// 8b. DPM-2026-00141: PR dari Finance (tanpa override = STM), dibebankan ke Vuca lewat override
$d141 = clone $row; $d141->no_dokumen = 'DPM-2026-00141';
$fin = array('nm_lengkap' => 'Finance', 'department_id' => 'DEP006');
check('dpm 00141 override vuca', model_with('pr asset', 'tran_pr_header', $fin)->resolve_row_company($d141), array('company_id' => '4', 'company_nama' => 'Vuca'));
check('dpm 00142 tanpa override', model_with('pr asset', 'tran_pr_header', $fin)->resolve_row_company((object) array_merge((array) $row, array('no_dokumen' => 'DPM-2026-00142'))), $stm);

// 8c. Dokumen lain yang dibebankan lewat override (tanpa override = STM)
$vuca = array('company_id' => '4', 'company_nama' => 'Vuca');
foreach (array('DPM-2026-00147' => $sustain, 'RQ-2026-00261' => $vuca, 'DPM-2026-00146' => $vuca, 'DPM-2026-00154' => $sustain) as $no => $expected) {
    $doc = clone $row; $doc->no_dokumen = $no;
    check($no . ' override', model_with('pr asset', 'tran_pr_header', $fin)->resolve_row_company($doc), $expected);
}

// 9. Request By dan company memakai pembuat PR yang sama
$m = model_with('pr asset', 'tran_pr_header', $syabani);
check('request by', $m->resolve_cash_pr_maker('DPM-2026-00140'), 'Syabani');
check('request by tanpa PR', model_with('pr asset', null, null)->resolve_cash_pr_maker('DPM-2026-00140'), null);

echo "PASS Cash company dari pembuat PR: 19 scenarios\n";
