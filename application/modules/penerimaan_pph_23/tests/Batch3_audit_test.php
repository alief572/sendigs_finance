<?php
// Real controllers and recorder; persistence/upload are fixtures. Native models have a separate transaction test.
define('BASEPATH',dirname(__DIR__,4).'/system/');define('APPPATH',dirname(__DIR__,3).'/');
$events=array();$scenario=array();$ci=null;$cases=0;$child=($argv[1]??'')==='--child';
set_error_handler(function($s,$m,$f,$l){throw new ErrorException($m,0,$s,$f,$l);});
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
function &get_instance(){return $GLOBALS['ci'];}
function log_message($level,$message){}
function has_permission($permission){return empty($GLOBALS['scenario']['deny']);}
function base_url($path=''){return '/'.$path;}
function int_to_roman($month){return 'XI';}
function audit_log($message,$status=null,$context=array()){
    global $events,$scenario,$ci,$child;
    $event=array('message'=>$message,'status'=>$status,'context'=>$context,'calls'=>$ci->db->calls);$events[]=$event;
    if($child)echo 'AUDIT:'.json_encode($event)."\n";
    if(!empty($scenario['writer_exception']))throw new RuntimeException('PRIVATE');
    return empty($scenario['writer_failure']);
}
class Admin_Controller{} class BF_Model{} class P5Denied extends RuntimeException{}
class P5Result{
    private $rows;function __construct($rows){$this->rows=$rows;}
    function row_array(){return $this->rows[0]??array();}
    function row(){return $this->rows?(object)$this->rows[0]:null;}
    function result_array(){return $this->rows;}
    function result(){return array_map(function($r){return(object)$r;},$this->rows);}
}
class P5Db{
    public $calls=array();private $table='';public $commits=0;
    function __call($name,$args){return $this;}
    function from($table){$this->table=explode(' ',$table)[0];return $this;}
    function get($table=null){return $this->resolve($table?:$this->table);}
    function get_where($table,$where=array()){return $this->resolve($table);}
    private function resolve($table){
        global $scenario;
        if(!empty($scenario['query_error']))throw new RuntimeException('PRIVATE SQL');
        if(!empty($scenario['missing']))return new P5Result(array());
        if($table==='tr_invoicing')return new P5Result(array(array('id'=>'INV-1','consulting_version'=>!empty($scenario['modern_invoice'])?3:0,'non_kons'=>'0','tipe_invoice'=>$scenario['tipe']??'0')));
        if($table==='tr_penerimaan_piutang_detail')return new P5Result(array(array('id'=>1,'id_inv'=>'INV-1','consulting_version'=>!empty($scenario['modern_detail'])?3:0,
            'sts_pph_23'=>!empty($scenario['already'])?1:0,'id_alokasi'=>!empty($scenario['legacy'])?0:1,'id_spk_penawaran'=>!empty($scenario['spk'])?'SPK1':'','id_detail_plan_tagih'=>'PLAN1','id_penawaran'=>'Q1','pph_jurnal'=>!empty($scenario['fallback'])?'0':'10.00','pph23'=>!empty($scenario['fallback'])?'0':'10.00','tipe_invoice'=>$scenario['tipe']??'0','total_nominal'=>'500.00')));
        if($table==='kons_tr_company')return new P5Result(array(array('id'=>'7','nm_company'=>'PRIVATE')));
        return new P5Result(array());
    }
    function insert($table,$data){$this->calls[]='insert:'.$table;return empty($GLOBALS['scenario']['insert_fail']);}
    function update($table,$data,$where=array()){$this->calls[]='update:'.$table;return empty($GLOBALS['scenario']['update_fail']);}
    function trans_begin(){$this->calls[]='begin';return empty($GLOBALS['scenario']['begin_fail']);}
    function trans_status(){return empty($GLOBALS['scenario']['status_fail']);}
    function trans_commit(){$this->commits++;$this->calls[]='commit:'.$this->commits;return ($GLOBALS['scenario']['commit_fail']??0)!==$this->commits;}
    function trans_rollback(){$this->calls[]='rollback';return true;}
    function last_query(){return 'SQL';}
}
class P5Auth{
    function user_id(){return 7;}
    function restrict($permission){if(!has_permission($permission)){if($GLOBALS['child'])exit;throw new P5Denied('Denied');}}
}
class P5Input{public $post;function post($key=null,$xss=null){return $key===null?$this->post:($this->post[$key]??null);}}
class P5Session{function userdata($key){return array('username'=>'tester','id_user'=>7);}}
class P5Load{function library($name){}}
class P5Template{function set($key,$value=null){}function title($title){}function render($view,$data=array()){echo 'VIEW:'.$view;}}
class P5Upload{
    function initialize($config){}
    function do_upload($field){return empty($GLOBALS['scenario']['upload_fail']);}
    function data(){return array('file_name'=>'PRIVATE.pdf');}
    function display_errors(){return 'UPLOAD_ERROR';}
}
class P5Model{
    public $db;
    function generate_id(){return '00001/PNR-PPH-23/XI/26';}
    function create_jurnal($id){$this->db->calls[]='journal';$this->db->trans_begin();if(!empty($GLOBALS['scenario']['journal_fail'])){$this->db->trans_rollback();return false;}return $this->db->trans_commit();}
    private function rows(){if(!empty($GLOBALS['scenario']['model_query_error']))throw new RuntimeException('PRIVATE SQL');echo json_encode(array('draw'=>1,'data'=>array()));return 0;}
    function get_alokasi_penerimaan_pph23(){return $this->rows();}
    function get_unlocated_penerimaan(){return $this->rows();}
    function get_historical_alokasi(){return $this->rows();}
    function get_timeline($id){if(!empty($GLOBALS['scenario']['model_query_error']))throw new RuntimeException('PRIVATE SQL');return !empty($GLOBALS['scenario']['timeline'])?array(array('action'=>'PRIVATE')):array();}
    function rollback_data($ids){$this->db->trans_begin();if(!empty($GLOBALS['scenario']['rollback_fail'])){$this->db->trans_rollback();return false;}return $this->db->trans_commit();}
}
require APPPATH.'libraries/Module_audit_recorder.php';
foreach(array('penerimaan_pph_23'=>'Penerimaan_pph_23','historical_alokasi'=>'Historical_alokasi') as $module=>$class)require (getenv('PHASE5_CONTROLLER_ROOT')?:APPPATH.'modules').'/'.$module.'/controllers/'.$class.'.php';
function runP5($module,$method,$options=array(),$post=array(),$args=array()){
    global $ci,$scenario,$events,$cases;
    $scenario=$options;$events=array();$cases++;
    $class=ucfirst($module);$ci=(new ReflectionClass($class))->newInstanceWithoutConstructor();
    $ci->db=new P5Db;$ci->auth=new P5Auth;$ci->input=new P5Input;$ci->input->post=$post;$ci->load=new P5Load;$ci->session=new P5Session;$ci->template=new P5Template;$ci->upload=new P5Upload;
    foreach(array('consultant','accounting') as $property)if(property_exists($class,$property)){$p=new ReflectionProperty($class,$property);$p->setAccessible(true);$p->setValue($ci,$ci->db);}
    $model=new P5Model;$model->db=$ci->db;$ci->{$class.'_model'}=$model;$ci->module_audit_recorder=new Module_audit_recorder;
    ob_start();$error=null;
    try{call_user_func_array(array($ci,$method),$args);}catch(Throwable $e){$error=$e;}
    $out=ob_get_clean();$ci->module_audit_recorder->finish_interrupted();
    check(count($events)===1,$module.'/'.$method.': expected one audit event, got '.count($events));
    $event=$events[0];check($event['context']['module']===$module && $event['context']['methode']===$method,'Correct audit identity');
    check(strpos(json_encode($event),'PRIVATE')===false && empty($event['context']['sql']),'Safe audit metadata');
    return array($event,$out,$error,$ci);
}
if($child){$p=json_decode(base64_decode($argv[2]),true);runP5($p[0],$p[1],$p[2],$p[3],$p[4]);exit;}
$valid=array('id_detail_penerimaan'=>'1','no_invoice'=>'INV-1','id_customer'=>'PRIVATE','customer'=>'PRIVATE','project'=>'PRIVATE','keterangan_invoice'=>'PRIVATE','nilai_pph'=>'10.00','nilai_setor'=>'10.00');
// Celah: audit unlocated_penerimaan tidak diuji di sini sejak alurnya dirombak (2930df09).
$read=array('penerimaan_pph_23'=>array('index'=>array(),'add'=>array('1'),'get_alokasi_penerimaan_pph23'=>array()),'historical_alokasi'=>array('index'=>array(),'get_historical_alokasi'=>array(),'get_timeline'=>array()));
foreach($read as $module=>$methods)foreach($methods as $method=>$args){
    $post=$method==='get_timeline'?array('id'=>'1'):array();
    list($event)=runP5($module,$method,array(),$post,$args);check($event['status']===1,'Read succeeded '.$method);
    list($event,,$error)=runP5($module,$method,array('deny'=>true),$post,$args);check($event['status']===0 && $event['context']['data']['reason']==='permission_denied' && $error instanceof P5Denied,'Denied read '.$method);
    foreach(array('writer_failure','writer_exception') as $fault){list($event,$out)=runP5($module,$method,array($fault=>true),$post,$args);check($event['status']===1 && $out!=='','Read survives '.$fault);}
}
list($event,$out)=runP5('penerimaan_pph_23','save_penerimaan_pph_23',array(),$valid);check($event['status']===1 && json_decode($out,true)['status']===1,'PPH saved');check(in_array('commit:2',$event['calls'],true),'PPH audit after both commits');
foreach(array('commit_fail'=>1,'status_fail'=>true,'journal_fail'=>true,'begin_fail'=>true,'query_error'=>true) as $fault=>$value){list($event,$out)=runP5('penerimaan_pph_23','save_penerimaan_pph_23',array($fault=>$value),$valid);check($event['status']===0 && json_decode($out,true)['status']===0,'PPH write failure '.$fault);}
list($event,$out)=runP5('penerimaan_pph_23','save_penerimaan_pph_23',array('commit_fail'=>2),$valid);check($event['status']===0 && $event['context']['data']['receipt_committed']===true && $event['context']['data']['journal_committed']===false,'PPH partial commit truthful');
foreach(array('modern_detail','modern_invoice','missing','already','deny') as $flag){list($event)=runP5('penerimaan_pph_23','save_penerimaan_pph_23',array($flag=>true),$valid);check($event['status']===0 && !in_array('begin',$event['calls'],true),'PPH rejected '.$flag);}
foreach(array('writer_failure','writer_exception') as $fault){list($event,$out)=runP5('penerimaan_pph_23','save_penerimaan_pph_23',array($fault=>true),$valid);check($event['status']===1 && json_decode($out,true)['status']===1,'PPH audit outage '.$fault);}
foreach(array('penerimaan_pph_23'=>'get_alokasi_penerimaan_pph23','historical_alokasi'=>'get_historical_alokasi') as $module=>$method){list($event)=runP5($module,$method,array('model_query_error'=>true));check($event['status']===0,'Delegated query failed');}
foreach(array(array(),array('id'=>array('bad'))) as $post){list($event,$out)=runP5('historical_alokasi','get_timeline',array(),$post);check($event['status']===0 && json_decode($out,true)['status']===0,'Timeline invalid ID');}
list($event)=runP5('historical_alokasi','get_timeline',array('model_query_error'=>true),array('id'=>'1'));check($event['status']===0,'Timeline query failed');
list($event)=runP5('penerimaan_pph_23','add',array('modern_detail'=>true),array(),array('1'));check($event['status']===1,'Modern receipt informational branch');
foreach(array(array('legacy'=>true,'spk'=>true),array('legacy'=>true),array('fallback'=>true,'tipe'=>'1'),array('fallback'=>true,'tipe'=>'0')) as $options){list($event,$out,$error)=runP5('penerimaan_pph_23','add',$options,array(),array('1'));check(!$error && $event['status']===1,'Legacy PPh form branch');}
list($event)=runP5('penerimaan_pph_23','add',array('missing'=>true),array(),array('999'));check($event['status']===0 && $event['context']['data']['reason']==='not_found','Missing PPh form source rejected');
foreach(array('historical_alokasi') as $module){list($event,,$error)=runP5($module,'index',array('query_error'=>true));check($event['status']===0 && $error,'Index query error '.$module);}
$mismatch=$valid;$mismatch['no_invoice']='OTHER';
foreach(array(array(),array('id_detail_penerimaan'=>array('bad')),$mismatch) as $post){list($event)=runP5('penerimaan_pph_23','save_penerimaan_pph_23',array(),$post);check($event['status']===0 && !in_array('begin',$event['calls'],true),'Invalid or mismatched PPh input rejected');}
$invalid=$valid;unset($invalid['nilai_setor']);list($event)=runP5('penerimaan_pph_23','save_penerimaan_pph_23',array(),$invalid);check($event['status']===0 && $event['context']['data']['reason']==='invalid_input','Missing PPh required field rejected');
foreach(array('upload_fail','insert_fail','update_fail') as $flag){
    $payload=base64_encode(json_encode(array('penerimaan_pph_23','save_penerimaan_pph_23',array($flag=>true),$valid,array())));
    $proc=proc_open(array(PHP_BINARY,__FILE__,'--child',$payload),array(0=>array('pipe','r'),1=>array('pipe','w'),2=>array('pipe','w')),$pipes);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($proc);
    check($exit===0 && preg_match('/AUDIT:(\{[^\n]+\})/',$out,$match),'Exit subprocess '.$flag.': '.$err.' '.$out);$event=json_decode($match[1],true);check($event['status']===0 && $event['context']['data']['outcome']!=='interrupted','Exit records real failure '.$flag);
}
echo 'PASS phase 5 batch 3: '.$cases." controller/recorder scenarios plus upload/write exit subprocesses\n";
