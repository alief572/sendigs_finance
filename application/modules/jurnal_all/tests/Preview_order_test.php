<?php
$checks=0;
function check($ok,$message){global $checks;$checks++;if(!$ok)throw new RuntimeException($message);}
function renderPreview(array $rows,$source='PAY',$posted=false){
    $detail=['header'=>['source'=>$source,'jenis_transaksi'=>'Transport','no_transaksi'=>'BK-1','no_referensi'=>'RQ-1','invoice_number'=>'INV-1','nm_company'=>'STM','nm_divisi'=>'Finance','tgl_jurnal'=>'2026-07-20','debit'=>'150.00','kredit'=>'150.00','source_numbers'=>'JV-1'],
        'rows'=>$rows,'is_balance'=>true];
    ob_start();require dirname(__DIR__).'/views/preview.php';return ob_get_clean();
}
function row($id,$coa,$name,$debit,$credit){return ['id'=>$id,'coa'=>$coa,'nm_coa'=>$name,'debit'=>$debit,'kredit'=>$credit,'tgl_jurnal'=>'2026-07-20','jenis_transaksi'=>'Transport','no_transaksi'=>'BK-1','keterangan'=>'Description '.$id];}
function orderOf($html){preg_match_all('/name="jurnal\[(\d+)\]\[keterangan\]"/',$html,$matches);return array_map('intval',$matches[1]);}
$rows=[
    row(1,'1101-02-03','Bank OCBC NISP','0.00','90.00'),
    row(2,'2104-01-02','PPh 23','0.00','10.00'),
    row(3,'5103-01-02','Transportasi','100.00','0.00'),
    row(4,'7201-01-01','Biaya administrasi bank','10.00','0.00'),
    row(5,'2104-01-03','PPh 21','0.00','50.00'),
    row(6,'1101-02-09','Bank lain','40.00','0.00'),
    row(7,'5104-01-01','Baris nol','0.00','0.00'),
];
$original=$rows;$html=renderPreview($rows);
check(orderOf($html)===[3,4,2,5,1,6],'debit then credit then all bank rows; stable order within each group');
check($rows===$original,'source rows unchanged');
check(strpos($html,'Description 4</textarea>')!==false,'description remains attached to original row ID');
check(strpos($html,'Baris nol')===false,'zero lines remain hidden');
check(substr_count($html,'150.00')===2,'header totals preserved');
check(orderOf(renderPreview(array_reverse($rows)))===[4,3,5,2,6,1],'group order preserved with different input order');
check(orderOf(renderPreview([$rows[1],$rows[2],$rows[4],$rows[3]]))===[3,4,2,5],'debit and credit sort without bank');
check(orderOf(renderPreview([$rows[0],$rows[5]]))===[1,6],'bank-only rows retain original order');
check(orderOf(renderPreview([]))===[],'empty details render');
foreach(['EXP','INV','RCV'] as $source){
    $other=renderPreview($rows,$source);
    check(strpos($other,'Bank OCBC NISP')<strpos($other,'Transportasi'),$source.' preview order unchanged');
}
$posted=renderPreview($rows,'PAY',true);
check(strpos($posted,'Bank OCBC NISP')<strpos($posted,'Transportasi'),'posted report order unchanged');
check(strpos($posted,'<textarea')===false,'posted report stays read-only');
// Penghapusan Piutang: No. Referensi header dan No. Reff tiap baris = nomor invoice; No. Transaksi tetap nomor dokumen penghapusan.
$detail=['header'=>['source'=>'INV','jenis_transaksi'=>'Penghapusan Piutang','no_transaksi'=>'00001/WO/XII/26','display_no_transaksi'=>'00001/WO/XII/26','no_referensi'=>'063/STM/2026','invoice_number'=>'','nm_company'=>'STM','nm_divisi'=>'','tgl_jurnal'=>'2026-12-18','debit'=>'100.00','kredit'=>'100.00'],
    'rows'=>[
        ['id'=>1,'coa'=>'6206-01-07','nm_coa'=>'Employee Engagement','debit'=>'100.00','kredit'=>'0.00','tgl_jurnal'=>'2026-12-18','jenis_transaksi'=>'Penghapusan Piutang','no_transaksi'=>'00001/WO/XII/26','keterangan'=>'Penghapusan piutang 00001/WO/XII/26'],
        ['id'=>2,'coa'=>'1102-01-01','nm_coa'=>'Piutang Usaha','debit'=>'0.00','kredit'=>'100.00','tgl_jurnal'=>'2026-12-18','jenis_transaksi'=>'Penghapusan Piutang','no_transaksi'=>'00001/WO/XII/26','keterangan'=>'Penghapusan piutang 063/STM/2026'],
    ],'is_balance'=>true];
$posted=false;ob_start();require dirname(__DIR__).'/views/preview.php';$html=ob_get_clean();
check(preg_match('#<dt>No\. Transaksi</dt><dd>00001/WO/XII/26</dd>#',$html)===1,'penghapusan piutang: No. Transaksi header tetap nomor dokumen');
check(preg_match('#<dt>No\. Referensi</dt><dd>063/STM/2026</dd>#',$html)===1,'penghapusan piutang: No. Referensi header = nomor invoice');
check(substr_count($html,'<td>063/STM/2026</td>')===2,'penghapusan piutang: No. Reff tiap baris = nomor invoice');
check(strpos($html,'<td>00001/WO/XII/26</td>')===false,'penghapusan piutang: nomor dokumen tidak muncul di kolom No. Reff');
echo "PASS preview order: {$checks} checks\n";
