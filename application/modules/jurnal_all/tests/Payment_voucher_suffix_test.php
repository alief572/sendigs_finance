<?php
// Keterangan berakhiran nomor voucher (writer baru) tetap ter-resolve ke approval yang benar saat id approval lain bertabrakan dengan voucher.
require __DIR__.'/Payment_reference_test.php';
$suffixBase=$checks;

const SV='BK--1026-0004';   // voucher kelompok yang diuji (approval APP-1)
const SO='BK--1026-0099';   // voucher pembayaran LAIN yang approval-nya memakai id = SV

function suffixFixture($description,$alias=false)
{
    $ci=fixture();$db=$ci->db;
    $db->update('tr_jurnal',['no_transaksi'=>SV,'keterangan'=>$description]);
    if($alias){
        $db->query('CREATE TABLE tr_jurnal_payment_reference_aliases (run_id TEXT,journal_id INTEGER,original_no_transaksi TEXT,voucher TEXT,approval_ids TEXT,active INTEGER,created_at TEXT,PRIMARY KEY(run_id,journal_id))');
        foreach([1,2] as $jid)$db->insert('tr_jurnal_payment_reference_aliases',['run_id'=>'R1','journal_id'=>$jid,'original_no_transaksi'=>SV,'voucher'=>SV,'approval_ids'=>json_encode(['APP-1']),'active'=>1,'created_at'=>'2026-11-18 10:00:00']);
    }
    $db->insert('payment_approve',['id'=>SV,'id_payment'=>SO,'no_doc'=>'RQ-OTHER','tipe'=>'transport']);
    $db->insert('tr_payment_paid',['id'=>SO]);
    return $ci;
}
function suffixResolve($ci){ try{ $r=(new Payment_reference($ci))->resolve(SV); return implode(',',array_column($r['approvals'],'id')).'|'.$r['voucher']; }catch(Throwable $e){ return 'ERR:'.$e->getMessage(); } }

// Akhiran id approval lama: ter-resolve ke approval kelompok ini (APP-1).
check(suffixResolve(suffixFixture('Biaya - APP-1'))==='APP-1|'.SV,'akhiran id approval lama tetap ter-resolve ke approval sendiri: '.suffixResolve(suffixFixture('Biaya - APP-1')));
// Akhiran voucher TANPA alias: ambigu (id approval lain = voucher ini). Ini sebab writer hanya memakai akhiran voucher bila alias ditulis.
$result=suffixResolve(suffixFixture('Biaya - '.SV));
check($result!=='APP-1|'.SV,'tanpa alias, akhiran voucher memang tidak cukup sebagai bukti (writer tidak boleh memakainya): '.$result);
// Akhiran voucher DENGAN alias (writer baru): ter-resolve ke approval kelompok ini, bukan approval milik pembayaran lain.
$result=suffixResolve(suffixFixture('Biaya - '.SV,true));
check($result==='APP-1|'.SV,'akhiran voucher + alias ter-resolve ke approval sendiri: '.$result);

echo 'PASS Payment voucher suffix resolve: '.($checks-$suffixBase)." assertions\n";
