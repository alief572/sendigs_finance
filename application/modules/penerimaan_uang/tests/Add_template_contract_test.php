<?php
define('BASEPATH',dirname(__DIR__,4).'/system/');
#[\AllowDynamicProperties]
class Admin_Controller{}
require dirname(__DIR__,3).'/helpers/mockup_format_helper.php';
require dirname(__DIR__).'/controllers/Penerimaan_uang.php';require dirname(__DIR__,3).'/libraries/Template.php';
set_error_handler(function($level,$message,$file,$line){throw new ErrorException($message,0,$level,$file,$line);});
function base_url($path=''){return '/'.$path;}
class ReceiptAddResult {private $rows;function __construct($rows){$this->rows=$rows;}function row_array(){return $this->rows[0]??array();}function result_array(){return $this->rows;}}
class ReceiptAddDb {
 public $kind=1,$splitUsed='50.00',$parentUsed='50.00';private $table,$splitSelect='';
 function select($s){if(strpos($s,'s.*')===0)$this->splitSelect=$s;return $this;}function from($s){$this->table=$s;return $this;}function join($t,$on){return $this;}function where($key,$value=null,$escape=null){return $this;}function group_by($s){return $this;}function order_by($s,$dir){return $this;}function escape($v){return "'".$v."'";}
 function get(){if($this->table!=='tr_alokasi_split s')return new ReceiptAddResult(array(array('id_customer'=>'C1','nm_customer'=>'Customer test','split_name'=>''),array('id_customer'=>'CP','nm_customer'=>'Peserta test','split_name'=>'Peserta test')));
  $row=array('id'=>2269,'jenis_alokasi'=>$this->kind,'nominal'=>'200.00','nilai_terpakai'=>$this->splitUsed);
  // Seperti MySQL: kolom bernama sama dari tabel induk menimpa kolom split di array hasil.
  if(strpos($this->splitSelect,'a.nilai_terpakai')!==false)$row['nilai_terpakai']=$this->parentUsed;
  return new ReceiptAddResult(array($row));}
}
class ReceiptAddConsultant {function select($s){return $this;}function like($c,$v,$side){return $this;}function get($t){return new ReceiptAddResult(array(array('id_customer'=>'CP')));}}
class ReceiptAddAuth {function restrict($permission){if($permission!=='Penerimaan_Uang.View')throw new RuntimeException('Unexpected permission');}}
class ReceiptAddTemplate extends Template {
 public $html,$viewData;function __construct(){}function title($title=null){return $this;}
 function render($view,$data=array(),$return=false){$property=new ReflectionProperty('Template','_data');if (PHP_VERSION_ID < 80100) { $property->setAccessible(true); }$this->viewData=$property->getValue($this);extract($this->viewData);ob_start();try{include dirname(__DIR__).'/views/'.$view.'.php';$this->html=ob_get_contents();}finally{ob_end_clean();}}
}
$c=(new ReflectionClass('Penerimaan_uang'))->newInstanceWithoutConstructor();$c->db=new ReceiptAddDb;$consultant=new ReflectionProperty('Penerimaan_uang','consultant');if (PHP_VERSION_ID < 80100) { $consultant->setAccessible(true); }$consultant->setValue($c,new ReceiptAddConsultant);$c->auth=new ReceiptAddAuth;
foreach(array(1=>'invoice',8=>'deposit')as $allocationKind=>$receiptKind){
 $c->db->kind=$allocationKind;$c->template=new ReceiptAddTemplate;$c->add_penerimaan_uang(2269);
 $data=$c->template->viewData['results']??null;
 if(!$data||$data['receipt_kind']!==$receiptKind||$data['id_alokasi']!==2269||$data['nominal_penerimaan_bank']!=150)throw new RuntimeException('Add view payload contract mismatch');
 if(strpos($c->template->html,'value="C1"')===false||strpos($c->template->html,'name="receipt_kind" value="'.$receiptKind.'"')===false)throw new RuntimeException('Form lost customer or receipt kind');
 if(strpos($c->template->html,'value="C1">')===false||strpos($c->template->html,'value="CP" data-split="Peserta test">')===false)throw new RuntimeException('Only placeholder customers carry a split name');
 // Mockup: hanya form Kwitansi Deposit yang punya kolom readonly "Tanggal & Bank"; form invoice tidak.
 $hasBank=strpos($c->template->html,'Tanggal &amp; Bank')!==false;
 if($hasBank!==($receiptKind==='deposit'))throw new RuntimeException('Tanggal & Bank must appear only on the Kwitansi Deposit form');
 if(strpos($c->template->html,'<a href="/penerimaan_uang"')===false&&strpos($c->template->html,'Penerimaan Piutang '.($receiptKind==='deposit'?'Kwitansi Deposit':'Invoice').'</a> / Proses')===false)throw new RuntimeException('Missing crumb');
}
// Split belum dipakai, tetapi split saudaranya sudah memakai sebagian transaksi bank: nominal harus tetap utuh.
$c->db->kind=1;$c->db->splitUsed=null;$c->db->parentUsed='50.00';$c->template=new ReceiptAddTemplate;$c->add_penerimaan_uang(2269);
$shown=$c->template->viewData['results']['nominal_penerimaan_bank'];
if($shown!=200)throw new RuntimeException('Sibling split usage reduced the bank amount: '.$shown);
echo "PASS: native Template::set contract and rendered receipt add for Invoice and Kwitansi Deposit\n";
