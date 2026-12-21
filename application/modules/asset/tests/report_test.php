<?php
define('BASEPATH',dirname(__DIR__,4).'/system/');
define('APPPATH',dirname(__DIR__,3).'/');
function log_message($level,$message){}
define('ENVIRONMENT','development');
require APPPATH.'config/development/database.php';
require BASEPATH.'database/DB.php';
function is_php($v){return version_compare(PHP_VERSION,$v,'>=');}
function is_cli(){return true;}
class BF_Model {public $db,$ENABLE_MANAGE=true;}
require APPPATH.'modules/asset/models/Asset_model.php';
$cfg=$db['default']; $cfg['hostname']='127.0.0.1';$cfg['port']=3307;$cfg['db_debug']=false;$cfg['pconnect']=false;
unset($cfg['failover']);
$ci=DB($cfg,true);
$model=(new ReflectionClass('Asset_model'))->newInstanceWithoutConstructor();
$model->db=$ci;

function html_escape($s){return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');}
function check_report($passed, $reason) {
    if (!$passed) throw new RuntimeException($reason);
}

// Use connection-scoped tables only. No asset or journal in the application is changed.
foreach (['asset','asset_generate','departments'] as $name) {
    $ddl = $ci->query("SHOW CREATE TABLE `$name`")->row_array()['Create Table'];
    check_report($ci->query(preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $ddl)), 'temporary '.$name);
}
check_report($ci->query("INSERT INTO asset (kd_asset,nm_asset,nm_category,category,nilai_asset,depresiasi,tgl_perolehan,disposal_persen,id_company,lokasi_asset,lokasi_fisik)
    VALUES ('A','Pipet','Peralatan',3,12000000,1,'2026-01-31',10,'1','5','Lab'),('B','Mobil','Kendaraan',2,24000000,4,'2027-01-01',0,'2','0',NULL)"), 'assets');
for ($i=1;$i<=12;$i++) {
    check_report($ci->query("INSERT INTO asset_generate (kd_asset,tahun,bulan,nilai_susut,flag)
        VALUES ('A','2026',?,900000,?)",[sprintf('%02d',$i),$i<=2?'Y':'N']), 'schedule');
}
$id = $ci->query("SELECT id FROM asset WHERE kd_asset='A'")->row_array()['id'];
$jan=$model->reportDetail($id,'2026-01');
check_report($jan['posted']==900000 && $jan['journal_status']==='Sudah Dijurnal','first month');
$march=$model->reportDetail($id,'2026-03');
check_report($march['nilai_buku']==10200000 && $march['scheduled_book']==9300000 && $march['pending']==900000,'partial journal');
check_report($model->reportDetail($id,'2026-09')['life_status']==='Hampir Habis','three months left');
$end=$model->reportDetail($id,'2027-01');
check_report($end['life_status']==='Selesai Disusutkan' && $end['scheduled_book']==1200000 && $end['monthly']==0,'residual at end');
$filters=['status'=>'Aktif','journal'=>'Sebagian','company'=>'1','department'=>'5','location'=>'loc:Lab'];
$result=$model->queryDataJSON('', '2026-03',3,'Peralatan',10,'desc',0,10,$filters);
check_report($result['totalFiltered']===1 && $result['totalSisa']==10200000 && $result['totalSusut']==900000,'combined filters');
$future=$model->queryDataJSON('', '2026-03',2,'',0,'asc',0,10,['status'=>'Belum Dimulai']);
check_report($future['totalFiltered']===1 && $future['totalSisa']==0 && $future['totalAset']==0,'future asset');
$_POST=['tgl'=>'2026-03','length'=>1];
ob_start(); $model->getDataJSON(); $response=json_decode(ob_get_clean(),true);
check_report($response['recordsFiltered']===2 && count($response['data'])===1 && count($response['data'][0])===13,'pagination');
check_report($response['recordsSisa']===10200000 && $response['recordsAkumulasi']===1800000,'summary');
echo "Asset reporting OK\n";
