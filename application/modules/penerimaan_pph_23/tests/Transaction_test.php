<?php
// Native CI database driver + real controllers/models/recorder. All data lives in disposable SQLite memory.
define('BASEPATH',dirname(__DIR__,4).'/system/');define('APPPATH',dirname(__DIR__,3).'/');
set_error_handler(function($s,$m,$f,$l){throw new ErrorException($m,0,$s,$f,$l);});
$checks=0;$events=array();$ci=null;$writerFault='';
function check($ok,$message){$GLOBALS['checks']++;if(!$ok)throw new RuntimeException($message);}
function &get_instance(){return $GLOBALS['ci'];}
function log_message($level,$message){}function load_class($name,$directory){return null;}
function has_permission($permission){return true;}function int_to_roman($month){return 'XI';}function base_url($path=''){return '/'.$path;}
function audit_log($message,$status=null,$context=array()){
    $GLOBALS['events'][]=array('status'=>$status,'context'=>$context,'calls'=>$GLOBALS['ci']->db->calls);
    if($GLOBALS['writerFault']==='throw')throw new RuntimeException('PRIVATE');
    return $GLOBALS['writerFault']!=='false';
}
class Admin_Controller{}class BF_Model{}
require BASEPATH.'database/DB.php';
$bootstrap=DB(array('dbdriver'=>'pdo','subdriver'=>'sqlite','dsn'=>'sqlite::memory:','db_debug'=>false),true);$bootstrap->close();
class Phase5Db extends CI_DB_pdo_sqlite_driver{
    public $fault='';public $failCommit=0;public $commits=0;public $calls=array();
    function query($sql,$binds=false,$return_override=null){if($this->fault==='read' && stripos(ltrim($sql),'SELECT')===0)return false;return parent::query($sql,$binds,$return_override);}
    function insert($table='',$data=null,$escape=null){$this->calls[]='insert:'.$table;if($this->fault==='insert:'.$table)return false;return parent::insert($table,$data,$escape);}
    function insert_batch($table,$data=null,$escape=null,$size=100){$this->calls[]='batch:'.$table;if($this->fault==='batch:'.$table)return false;return parent::insert_batch($table,$data,$escape,$size);}
    function update($table='',$data=null,$where=null,$limit=null){$this->calls[]='update:'.$table;if($this->fault==='update:'.$table)return false;return parent::update($table,$data,$where,$limit);}
    function delete($table='',$where='',$limit=null,$reset_data=true){$this->calls[]='delete:'.$table;if($this->fault==='delete:'.$table)return false;return parent::delete($table,$where,$limit,$reset_data);}
    function trans_begin($test_mode=false){$this->calls[]='begin';if($this->fault==='begin')return false;return parent::trans_begin($test_mode);}
    function trans_status(){return $this->fault==='status'?false:parent::trans_status();}
    function trans_commit(){$this->commits++;$this->calls[]='commit:'.$this->commits;if($this->failCommit===$this->commits)return false;return parent::trans_commit();}
    function trans_rollback(){$this->calls[]='rollback';return parent::trans_rollback();}
}
$db=new Phase5Db(array('dbdriver'=>'pdo','subdriver'=>'sqlite','dsn'=>'sqlite::memory:','db_debug'=>false));$db->initialize();
foreach(array(
    'CREATE TABLE tr_invoicing(id TEXT PRIMARY KEY,tipe_invoice TEXT,non_kons TEXT,consulting_version INTEGER,id_penawaran TEXT)',
    'CREATE TABLE tr_penerimaan_piutang_detail(id INTEGER PRIMARY KEY,id_inv TEXT,sts_pph_23 INTEGER,consulting_version INTEGER)',
    'CREATE TABLE tr_penerimaan_pph_23(id TEXT PRIMARY KEY,id_detail_penerimaan INTEGER,id_inv TEXT,id_customer TEXT,nm_customer TEXT,nm_project TEXT,keterangan_invoice TEXT,nilai_pph NUMERIC,nilai_setor NUMERIC,upload_bukti_setor TEXT,created_by TEXT,created_date TEXT)',
    'CREATE TABLE tr_jurnal(id INTEGER PRIMARY KEY AUTOINCREMENT,no_jurnal TEXT,tgl_jurnal TEXT,coa TEXT,id_company TEXT,nm_company TEXT,nm_coa TEXT,debit NUMERIC,kredit NUMERIC,keterangan TEXT,sts TEXT,no_transaksi TEXT,jenis_transaksi TEXT,created_by TEXT,created_date TEXT)',
    'CREATE TABLE kons_tr_company(id TEXT,nm_company TEXT)',
    'CREATE TABLE kons_tr_penawaran(id_quotation TEXT,company TEXT)',
    'CREATE TABLE coa_master(no_perkiraan TEXT,nama TEXT)',
    'CREATE TABLE tr_alokasi(id INTEGER PRIMARY KEY,status_alokasi INTEGER)',
    'CREATE TABLE tr_alokasi_detail(id INTEGER PRIMARY KEY,id_header INTEGER,sts TEXT,keterangan TEXT,tanggal_transaksi TEXT,nominal_debit NUMERIC,nominal_kredit NUMERIC,saldo NUMERIC,jenis_bank INTEGER,tipe_bank INTEGER,created_by TEXT,created_date TEXT)',
    'CREATE TABLE tr_alokasi_split(id INTEGER PRIMARY KEY,id_alokasi_detail INTEGER,jenis_alokasi INTEGER,nominal NUMERIC)',
    'CREATE TABLE log_alokasi_history(id INTEGER PRIMARY KEY AUTOINCREMENT,id_alokasi_detail INTEGER,action TEXT,deskripsi_log TEXT,created_by TEXT,created_date TEXT)',
    'CREATE TABLE list_bank(id INTEGER,nama_bank TEXT)',
    'CREATE TABLE ms_bank(id INTEGER,bank INTEGER,deleted TEXT,rekening TEXT,nama TEXT)',
    'CREATE TABLE users(id_user TEXT,nm_lengkap TEXT)'
) as $sql)check($db->query($sql)!==false,'Native schema '.$sql);
foreach(array("INSERT INTO kons_tr_company VALUES('7','STM')","INSERT INTO kons_tr_penawaran VALUES('Q1','7')","INSERT INTO coa_master VALUES('1106-01-02','PPh23'),('1106-01-05','PPh Final'),('1102-01-01','Piutang')") as $sql)check($db->query($sql)!==false,'Native master seed');
require APPPATH.'libraries/Module_audit_recorder.php';
// Celah: unlocated_penerimaan tidak diuji di sini sejak alurnya dirombak (2930df09).
foreach(array('penerimaan_pph_23'=>'Penerimaan_pph_23','historical_alokasi'=>'Historical_alokasi') as $module=>$class){require APPPATH.'modules/'.$module.'/controllers/'.$class.'.php';require APPPATH.'modules/'.$module.'/models/'.$class.'_model.php';}
class NativeInput{public $values;function post($key=null,$xss=null){return $key===null?$this->values:($this->values[$key]??null);}}
class NativeAuth{function user_id(){return 7;}function restrict($permission){}}
class NativeSession{function userdata($key){return array('username'=>'tester','id_user'=>7);}}
class NativeLoad{function library($name){}}
class NativeUpload{function initialize($config){}function do_upload($field){return true;}function data(){return array('file_name'=>'proof.pdf');}}
function bindModel($class,$db){
    $m=(new ReflectionClass($class))->newInstanceWithoutConstructor();$m->db=$db;$m->auth=new NativeAuth;
    foreach(array('consultant','accounting') as $name)if(property_exists($class,$name)){$p=new ReflectionProperty($class,$name);$p->setAccessible(true);$p->setValue($m,$db);}
    return $m;
}
function callNative($class,$method,$post){
    global $ci,$events,$db;
    $events=array();$db->reset_query();$ci=bindModel($class,$db);$ci->input=new NativeInput;$ci->input->values=$post;$ci->session=new NativeSession;$ci->load=new NativeLoad;$ci->upload=new NativeUpload;
    $model=bindModel($class.'_model',$db);$model->input=$ci->input;$ci->{$class.'_model'}=$model;$ci->module_audit_recorder=new Module_audit_recorder;
    ob_start();$error=null;try{$ci->$method();}catch(Throwable $e){$error=$e;}$out=ob_get_clean();$ci->module_audit_recorder->finish_interrupted();
    check(count($events)===1,'Exactly one native audit '.$method);check(strpos(json_encode($events),'PRIVATE')===false,'Native audit excludes PII');
    return array(json_decode($out,true),$events[0],$error);
}
function seedNative(){
    global $db;$db->fault='';$db->failCommit=0;$db->commits=0;$db->calls=array();
    foreach(array('tr_invoicing','tr_penerimaan_piutang_detail','tr_penerimaan_pph_23','tr_jurnal','tr_alokasi','tr_alokasi_detail','tr_alokasi_split','log_alokasi_history') as $table)$db->query('DELETE FROM '.$table);
    $db->insert('tr_invoicing',array('id'=>'INV-1','tipe_invoice'=>'0','non_kons'=>'0','consulting_version'=>0,'id_penawaran'=>'Q1'));
    $db->insert('tr_penerimaan_piutang_detail',array('id'=>1,'id_inv'=>'INV-1','sts_pph_23'=>0,'consulting_version'=>0));
    $db->insert('tr_alokasi',array('id'=>9,'status_alokasi'=>2));
    $db->insert('tr_alokasi_detail',array('id'=>10,'id_header'=>9,'sts'=>'2','keterangan'=>'PRIVATE','tanggal_transaksi'=>'2026-11-23','nominal_debit'=>'100.00','nominal_kredit'=>'0.00','saldo'=>'100.00','jenis_bank'=>1,'tipe_bank'=>1,'created_by'=>'legacy-system','created_date'=>'2026-11-23 09:00:00'));
    foreach(array(11=>2,12=>6) as $id=>$kind)$db->insert('tr_alokasi_split',array('id'=>$id,'id_alokasi_detail'=>10,'jenis_alokasi'=>$kind,'nominal'=>'50.00'));
    $db->calls=array();
}
function nativeState(){global $db;$s=array();foreach(array('tr_invoicing','tr_penerimaan_piutang_detail','tr_penerimaan_pph_23','tr_jurnal','tr_alokasi','tr_alokasi_detail','tr_alokasi_split','log_alokasi_history') as $table)$s[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY id')->result_array();return $s;}
$valid=array('id_detail_penerimaan'=>'1','no_invoice'=>'INV-1','id_customer'=>'C1','customer'=>'PRIVATE','project'=>'PRIVATE','keterangan_invoice'=>'PRIVATE','nilai_pph'=>'10.00','nilai_setor'=>'10.00');
foreach(array('0'=>'1106-01-02','1'=>'1106-01-05') as $type=>$coa){
    seedNative();$db->update('tr_invoicing',array('tipe_invoice'=>$type),array('id'=>'INV-1'));
    list($response,$event,$error)=callNative('Penerimaan_pph_23','save_penerimaan_pph_23',$valid);
    check(!$error && $response['status']===1 && $event['status']===1,'Native PPh succeeds '.json_encode($response));
    $rows=$db->get('tr_jurnal')->result_array();check(count($rows)===2 && $rows[0]['coa']===$coa && (float)$rows[0]['debit']===10.0 && (float)$rows[1]['kredit']===10.0,'Real PPh journal routing and balance '.$type);
    check(in_array('commit:2',$event['calls'],true),'Native event follows both commits');
}
foreach(array('first_commit','status','journal_insert','journal_commit','begin') as $fault){
    seedNative();$db->failCommit=$fault==='first_commit'?1:($fault==='journal_commit'?2:0);$db->fault=$fault==='journal_insert'?'batch:tr_jurnal':($fault==='status'?'status':($fault==='begin'?'begin':''));
    list($response,$event,$error)=callNative('Penerimaan_pph_23','save_penerimaan_pph_23',$valid);$db->fault='';
    check(!$error && $response['status']===0 && $event['status']===0,'Native PPh rejects '.$fault);
    $partial=in_array($fault,array('journal_insert','journal_commit'),true);
    check(count($db->get('tr_penerimaan_pph_23')->result_array())===($partial?1:0),'PPh receipt state '.$fault);
    check(!$db->get('tr_jurnal')->result_array(),'No failed PPh journal '.$fault);
    check((int)$db->get('tr_penerimaan_piutang_detail')->row()->sts_pph_23===($partial?1:0),'PPh detail status '.$fault);
    check($event['context']['data']['receipt_committed']===$partial,'PPh audit partial flag '.$fault);
    if($partial){$db->failCommit=0;list($retry,$retryEvent)=callNative('Penerimaan_pph_23','save_penerimaan_pph_23',$valid);check($retry['status']===0 && $retryEvent['context']['data']['reason']==='already_processed','Partial PPh retry cannot duplicate receipt');}
}
foreach(array('false','throw') as $writerFault){seedNative();list($response,$event)=callNative('Penerimaan_pph_23','save_penerimaan_pph_23',$valid);check($response['status']===1 && count($db->get('tr_jurnal')->result_array())===2,'Native PPh survives audit writer '.$writerFault);}$writerFault='';
seedNative();list($response,$event)=callNative('Historical_alokasi','get_timeline',array('id'=>'10'));check($response['status']===1 && $response['data'][0]['action']==='UPLOAD_REKENING' && $event['context']['data']['row_count']===1,'Legacy fallback timeline has truthful audit count');check(!$db->get('log_alokasi_history')->result_array(),'Timeline fallback is read-only');
list($response,$event)=callNative('Historical_alokasi','get_timeline',array('id'=>'999'));check($response['status']===1 && !$response['data'] && $event['context']['data']['row_count']===0,'Empty timeline is successful empty read');
foreach(array('Historical_alokasi'=>'get_historical_alokasi') as $class=>$method){
    seedNative();list($response,$event,$error)=callNative($class,$method,array('draw'=>1,'length'=>10,'start'=>0));check(!$error && count($response['data'])===1 && $event['context']['data']['row_count']===1,'Native DataTables row count '.$class.': '.($error?$error->getMessage().' '.json_encode($db->error()).' '.$db->last_query():json_encode(array($response,$event))));
    $db->fault='read';list($response,$event,$error)=callNative($class,$method,array('draw'=>1,'length'=>10,'start'=>0));$db->fault='';check($error && $event['status']===0 && $event['context']['data']['reason']==='query_failed','Native DataTables query failure '.$class);
}
$db->conn_id->sqliteCreateFunction('YEAR',function($date){return (int)substr($date,0,4);},1);
foreach(array('tanggal_invoice TEXT','print_keterangan TEXT','nm_project TEXT','no_invoice TEXT','total_nominal NUMERIC','id_detail_plan_tagih TEXT','id_spk_penawaran TEXT','pph_jurnal NUMERIC') as $column)$db->query('ALTER TABLE tr_invoicing ADD COLUMN '.$column);
foreach(array('id_header TEXT','id_alokasi INTEGER','nm_customer TEXT','pph23 NUMERIC') as $column)$db->query('ALTER TABLE tr_penerimaan_piutang_detail ADD COLUMN '.$column);
$db->query('CREATE TABLE tr_penerimaan_piutang(no_surat TEXT,pph23_dipotong TEXT)');
$db->query('CREATE TABLE kons_tr_penawaran_non_konsultasi(id_penawaran TEXT,id_company TEXT)');
$db->query("INSERT INTO tr_penerimaan_piutang VALUES('RCPT1','Y')");
seedNative();$db->update('tr_invoicing',array('tanggal_invoice'=>'2026-11-23','no_invoice'=>'INV-1','pph_jurnal'=>'10','total_nominal'=>'500'),array('id'=>'INV-1'));
$db->update('tr_penerimaan_piutang_detail',array('id_header'=>'RCPT1','id_alokasi'=>1,'nm_customer'=>'PRIVATE','pph23'=>10),array('id'=>1));
foreach(array(0,10) as $start){list($response,$event,$error)=callNative('Penerimaan_pph_23','get_alokasi_penerimaan_pph23',array('draw'=>1,'length'=>10,'start'=>$start));check(!$error && count($response['data'])===($start===0?1:0) && $event['context']['data']['row_count']===($start===0?1:0),'Native PPh DataTables page count: '.($error?$error->getMessage():''));}
$db->fault='read';list(,$event,$error)=callNative('Penerimaan_pph_23','get_alokasi_penerimaan_pph23',array('draw'=>1,'length'=>10,'start'=>0));$db->fault='';check($event['status']===0 && $error,'Native PPh DataTables query failure');
$db->close();echo 'PASS phase 5 native controllers/models/SQLite: '.$checks." checks\n";
