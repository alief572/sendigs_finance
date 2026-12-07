<?php
require __DIR__.'/Query_test.php';

// Stub koneksi accounting: hanya chain yang dipakai validate_invoice_coa().
class Coa_master_stub {
    public $db_debug=false; public $rows=[]; public $fail=false; private $codes=[];
    public function distinct(){return $this;}
    public function select($s){return $this;}
    public function where_in($f,$codes){$this->codes=$codes;return $this;}
    public function get($t){
        if ($this->fail) return false;
        $rows=array_values(array_filter($this->rows,function($r){return in_array($r['no_perkiraan'],$this->codes,true);}));
        return new class($rows){private $r;function __construct($r){$this->r=$r;}function result_array(){return $this->r;}};
    }
}
$stub=new Coa_master_stub();
$model=new Jurnal_all_model();$model->db=$db;
$glDbs=new ReflectionProperty('Jurnal_all_model','glDbs');if (PHP_VERSION_ID < 80100) { $glDbs->setAccessible(true); }
$glDbs->setValue($model,['accounting_stm'=>$stub]);

$kwId=journal('Kwitansi Deposit','0','KW-COA','7','500.00','500.00'); // coa 5101-01, owner STM
$stub->rows=[];
$detail=$model->detail($kwId,false);
check(!$detail['can_post']&&strpos($detail['header']['company_error'],'5101-01')!==false&&strpos($detail['header']['company_error'],'STM')!==false,'COA missing blocks Kwitansi Deposit posting with warning');

$stub->rows=[['no_perkiraan'=>'5101-01','nama'=>'Biaya khusus']];
check($model->detail($kwId,false)['can_post'],'COA present allows Kwitansi Deposit posting');

$stub->rows[]=['no_perkiraan'=>'5101-01','nama'=>'Nama lain'];
$detail=$model->detail($kwId,false);
check(!$detail['can_post']&&strpos($detail['header']['company_error'],'ganda')!==false,'ambiguous COA blocks posting');

$stub->rows=[];$stub->fail=true;
check(!$model->detail($kwId,false)['can_post'],'unreadable master fails closed');

$stub->fail=false;
$db->insert('tr_invoicing',['id'=>'INV-LEG','no_invoice'=>'INV/LEG/1','nm_customer'=>'PT Pelanggan','nm_project'=>'Proyek SPK','id_penawaran'=>'Q1','id_spk_penawaran'=>'SPK-1']);
$legacy=journal('Invoicing','0','INV-LEG','7','500.00','500.00'); // $inv dari Query_test sudah diubah/diposting; pakai jurnal pending baru
check($model->detail($legacy,false)['can_post'],'legacy Invoicing is not checked against coa_master');

$db->insert('tr_invoicing',['id'=>'INV-NC-V3','no_invoice'=>'NC/2026','id_penawaran'=>'Q1','non_kons'=>'1','consulting_version'=>3,'consulting_company_id'=>'4']);
$modern=journal('Invoicing','0','INV-NC-V3','4','500.00','500.00');
$glDbs->setValue($model,['accounting_vuca'=>$stub]);$stub->rows=[];
check(!$model->detail($modern,false)['can_post'],'modern non consulting requires valid COA in owner ledger');
$stub->rows=[['no_perkiraan'=>'5101-01','nama'=>'Biaya khusus']];
check($model->detail($modern,false)['can_post'],'modern non consulting validates owner ledger instead of source company');
check($model->detail($modern,false)['header']['id_company']==='4','modern non consulting uses saved owner in metadata');

// Invoice deposit v3 tanpa penawaran/SPK/company sumber: company tampil dari pemilik snapshot (fallback), bukan kosong.
$db->insert('tr_invoicing',['id'=>'INV-DEP-V3','no_invoice'=>'KD/2026/09/0001','id_spk_penawaran'=>'SPK-NOCOMPANY','non_kons'=>'0','consulting_version'=>3,'consulting_company_id'=>'4']);
$invoiceMap=new ReflectionMethod($model,'invoiceMap');if (PHP_VERSION_ID < 80100) { $invoiceMap->setAccessible(true); }
$map=$invoiceMap->invoke($model,['INV-DEP-V3']);
check(($map['INV-DEP-V3']['company_id'] ?? null)==='4','invoice v3 tanpa sumber company memakai pemilik snapshot sebagai fallback');
check(($map['INV-DEP-V3']['company_name'] ?? null)==='VUCA','nama company fallback terisi');

// Company baris tertimpa pilihan kop cetak (STM-Vuca): tetap bisa posting, tujuan = pemilik invoice.
$db->insert('tr_invoicing',['id'=>'INV-KOP','no_invoice'=>'310/KOP','id_penawaran'=>'Q1','non_kons'=>'1','consulting_version'=>3,'consulting_company_id'=>'4']);
$kop=journal('Invoicing','0','INV-KOP','1','500.00','500.00');
$detail=$model->detail($kop,false);
check($detail['can_post']&&$detail['header']['accounting_target']==='accounting_vuca','print company does not block posting; target follows invoice owner');

echo "PASS Jurnal All invoice COA checks\n";
