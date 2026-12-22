<?php
define('BASEPATH',dirname(__DIR__,4).'/system/'); define('APPPATH',dirname(__DIR__,3).'/');
#[\AllowDynamicProperties]
class Admin_Controller {}
function log_message($level,$message) {}
function history($message) {}
require __DIR__.'/../controllers/Asset.php';
require APPPATH.'libraries/Asset_import_store.php';
function assert_controller($condition,$message) { if (!$condition) { throw new RuntimeException($message); } }
class ImportTestAuth {
    public $allowed=false; public $permissions=[];
    public function restrict($permission) { $this->permissions[]=$permission; if (!$this->allowed) { throw new Asset_import_failure('Permission ditolak'); } }
}
class ImportTestInput {
    public $method='POST'; public $data=[];
    public function method($upper=false) { return $this->method; }
    public function post($key=null) { return $key===null ? $this->data : ($this->data[$key] ?? null); }
}
class ImportTestSession {
    public $userdata=['app_session'=>['username'=>'tester','kdcab'=>'100']];
    public function userdata($key) { return $this->userdata[$key] ?? null; }
    public function set_userdata($key,$value) { $this->userdata[$key]=$value; }
}
class ImportTestOutput {
    public $data;
    public function set_content_type($type) { return $this; }
    public function set_output($json) { $this->data=json_decode($json,true); return $this; }
}
class ImportTestDB {
    public $inserted=[]; public $updated=[];
    public function initialize() { throw new RuntimeException('DB must not be reached for denied/invalid request'); }
    public function trans_begin() { return true; } public function trans_rollback() {}
    public function delete($table) {}
    public function query($sql) {
        if (strpos($sql,'SELECT * FROM asset WHERE')!==false) return new class {
            public function row_array() { global $assets; return $assets[0]+['id'=>1]; }
        };
        if (strpos($sql,'FROM asset_generate')!==false) return new class {
            public function result_array() { global $schedule; $rows=$schedule; foreach ($rows as $i=>$row) $rows[$i]['flag']=$i<2?'Y':'N'; return $rows; }
        };
        return new class { public function result_array() { return [['maxP'=>'AST-100202610-03-00501']]; } }; }
    public function insert_batch($table,$rows) { $this->inserted[$table]=array_values($rows); }
    public function where($key,$value) { return $this; }
    public function update($table,$values) { $this->updated[$table]=$values; }
    public function trans_start() {} public function trans_complete() {} public function trans_commit() {}
    public function trans_status() { return true; }
}
class ImportTestModel { public function getWhere($table,$key,$id) { return [['nm_category'=>'ALAT']]; } }
class ImportTestAsset extends Asset {
    public function __construct() {
        $this->auth=new ImportTestAuth(); $this->input=new ImportTestInput(); $this->output=new ImportTestOutput(); $this->session=new ImportTestSession(); $this->db=new ImportTestDB(); $this->Asset_model=new ImportTestModel();
    }
}
foreach (['download_import_template','preview_import','save_import'] as $method) {
    $controller=new ImportTestAsset(); $controller->$method();
    assert_controller($controller->auth->permissions===['Assets.Add'],'all import endpoints require Add');
    assert_controller($controller->output->data['status']===0,'permission denied');
}
$controller=new ImportTestAsset(); $controller->auth->allowed=true; $controller->input->method='GET'; $controller->save_import();
assert_controller(strpos($controller->output->data['pesan'],'Metode')!==false,'save POST only');
$controller->input->method='POST'; $controller->save_import();
assert_controller(strpos($controller->output->data['pesan'],'Session form')!==false,'missing nonce');
$controller->session->set_userdata('asset_import_nonce',str_repeat('a',64)); $controller->input->data=['nonce'=>str_repeat('b',64)]; $controller->preview_import();
assert_controller(strpos($controller->output->data['pesan'],'Session form')!==false,'wrong nonce');
// Execute the real existing saved() method with an in-memory DB adapter: no browser/no live writes.
$manual=new ImportTestAsset();
$manual->input->data=['nm_asset'=>'Laptop','category'=>3,'lokasi_asset'=>'','company_asset'=>1,'depresiasi'=>4,'nilai_asset'=>'3,000,000','value'=>'62,500','qty'=>2,'tanggal'=>'2026-10-12'];
$manual->input->data += [
    'merk'=>'Joanlab', 'lokasi_fisik'=>'Lab Kimia', 'disposal_persen'=>'12.50',
    'utilitas_per_hari'=>'8', 'hari_per_tahun'=>'250', 'no_seri'=>'SN-01'
];
ob_start(); $manual->saved(); $result=json_decode(ob_get_clean(),true);
assert_controller($result['status']===1,'manual saved regression');
$assets=$manual->db->inserted['asset']; $schedule=$manual->db->inserted['asset_generate'];
assert_controller(count($assets)===2 && count($schedule)===96,'manual qty/schedules');
assert_controller($assets[0]['kd_asset']==='AST-100202610-03-00601' && $assets[1]['kd_asset']==='AST-100202610-03-00602','manual code pattern');
assert_controller((int)$assets[0]['nilai_asset']===3000000 && (int)$assets[0]['value']===54688 && $assets[0]['lokasi_asset']==='' && $assets[0]['cost_center']==='','manual per-unit fields');
assert_controller($schedule[0]['bulan']==='10' && $schedule[0]['tahun']==='2026','manual acquisition schedule');
assert_controller($assets[1]['lokasi_fisik']==='Lab Kimia' && $assets[0]['disposal_persen']==='12.50','asset details saved per unit');
assert_controller(array_sum(array_column($schedule,'nilai_susut'))===5250000, 'rounding and per unit total');
// Editing without the removed selector must not erase a historical Cost Center.
$manual->input->data=['helpa'=>'N','id'=>1,'lokasi_asset'=>'Finance','company_asset'=>1];
$manual->input->data += ['lokasi_fisik'=>'Lab 2', 'disposal_persen'=>'5,25'];
ob_start(); $manual->edit(); $edited=json_decode(ob_get_clean(),true);
assert_controller($edited['status']===1 && !array_key_exists('cost_center',$manual->db->updated['asset']),'edit preserves historical Cost Center');
$pending=$manual->db->inserted['asset_generate'];
assert_controller(count($pending)===46 && $pending[0]['bulan']==='12' && array_sum(array_column($pending,'nilai_susut'))===2842500-109376,'only remaining months recalculated');
echo "Controller permission/method/nonce and real manual saved() regression OK\n";

assert_controller($manual->db->updated['asset']['lokasi_fisik']==='Lab 2' && $manual->db->updated['asset']['disposal_persen']==='5.25','edit asset details');
foreach (['disposal_persen'=>'100.01', 'hari_per_tahun'=>'367', 'utilitas_per_hari'=>'-1'] as $key=>$invalid) {
    $manual->input->data=[$key=>$invalid];
    ob_start(); $manual->edit(); $result=json_decode(ob_get_clean(),true);
    assert_controller($result['status']===2, 'invalid '.$key);
}
function html_escape($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function site_url($path) { return '/'.$path; }
function has_permission($permission) { return true; }
$department='Finance';
$period='2026-12';
$list_company=$list_dept=$list_catg=[];
foreach (['add','edit','detail'] as $mode) {
    $asset=$mode==='add' ? [] : $assets[0]+['id'=>1,'nm_company'=>'', 'keterangan'=>'<test>'];
    ob_start(); require __DIR__.'/../views/asset_page.php'; $html=ob_get_clean();
    foreach (['umum','spesifikasi','perawatan','perbaikan','keuangan','dokumen'] as $tabId) {
        assert_controller(substr_count($html,'id="'.$tabId.'"')===1 && strpos($html,'href="#'.$tabId.'"')!==false, $mode.' missing tab '.$tabId);
    }
    assert_controller((strpos($html,'<form ')!==false)===($mode!=='detail'), $mode.' form visibility');
    assert_controller(strpos($html,'/asset?period=2026-12')!==false,'report period');
    assert_controller(strpos($html,'Belum ada work order perawatan')!==false, $mode.' empty maintenance list');
    assert_controller(strpos($html,'aria-describedby="perawatan-note" disabled')!==false, $mode.' work order unavailable');
    assert_controller(strpos($html,'Belum ada tiket perbaikan')!==false, $mode.' empty repair list');
    assert_controller(strpos($html,'aria-describedby="perbaikan-note" disabled')!==false && strpos($html,'Buat Tiket')!==false, $mode.' ticket unavailable');
    if ($mode!=='detail') {
        $action=$mode==='add' ? 'saved' : 'edit';
        assert_controller(strpos($html,'action="/asset/'.$action.'"')!==false, $mode.' save endpoint');
    }
}
foreach (['Lab Kimia', 'Finance', 'Rp 375.000,00', '8.000 Tes', '&lt;test&gt;'] as $expected) {
    assert_controller(strpos($html,$expected)!==false,'detail missing '.$expected);
}
echo "Asset details OK\n";

$workOrders=[['number'=>'WO-261222-TEST','job'=>'Cek <alat>','priority'=>'Normal',
    'scheduled_date'=>'2026-12-22','pic'=>'Teknisi','status'=>'Pending Approval','cost'=>125000]];
$repairTickets=[['number'=>'TKT-01','issue'=>'Layar <rusak>','priority'=>'Tinggi',
    'created_date'=>'2026-12-21','pic'=>'Teknisi B','status'=>'Terbuka','reporter'=>'Rina & Tim']];
ob_start(); require __DIR__.'/../views/asset_service_history.php'; $maintenance=ob_get_clean();
foreach (['WO-261222-TEST','Cek &lt;alat&gt;','Normal','22-12-2026','Teknisi','Pending Approval','Rp 125.000'] as $expected) {
    assert_controller(strpos($maintenance,$expected)!==false,'maintenance missing '.$expected);
}
foreach (['TKT-01','Layar &lt;rusak&gt;','Tinggi','21-12-2026','Teknisi B','Terbuka','Pelapor','Rina &amp; Tim'] as $expected) {
    assert_controller(strpos($maintenance,$expected)!==false,'repair missing '.$expected);
}
echo "Maintenance and repair lists OK\n";

foreach ([0, 0.01, 10, 99.99, 100] as $percent) {
    foreach ([1, 120, 12000000, 999999999999] as $cost) {
        $plan = Asset_depreciation::plan($cost, $percent, 20);
        assert_controller(min($plan['amounts']) >= 0 && count($plan['amounts']) === 240, 'nonnegative schedule');
        assert_controller(array_sum($plan['amounts']) + Asset_depreciation::residual($cost, $percent) === $cost, 'residual reconciles');
    }
}
try {
    Asset_depreciation::plan(12000000, 95, 4, 1000000, 4);
    throw new LogicException('residual above book value accepted');
} catch (InvalidArgumentException $e) {}
echo "Depreciation limits OK\n";
