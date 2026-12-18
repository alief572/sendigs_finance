<?php
// php application/modules/penghapusan_piutang/tests/Rules_test.php
define('BASEPATH', __DIR__);
require dirname(__DIR__) . '/libraries/Penghapusan_piutang_rules.php';
require dirname(__DIR__, 2) . '/monitoring_piutang/libraries/Piutang_aging.php';

$R = 'Penghapusan_piutang_rules';
$n = 0;
function cek($cond, $label)
{
    global $n;
    $n++;
    if (!$cond) {
        fwrite(STDERR, "GAGAL: $label\n");
        exit(1);
    }
}

foreach (['1' => '7', '6' => '7', '7' => '7', '4' => '4', '3' => '3', '5' => '3'] as $company => $buku) {
    cek($R::buku($company) === $buku, "company $company masuk buku $buku");
}
cek($R::buku('2') === null && $R::buku('') === null, 'company tak dikenal tidak punya buku');

cek($R::customer_key('C1', 'PT A', ['C9']) === 'C1', 'customer biasa per ID');
cek($R::customer_key('C9', 'Budi', ['C9']) === 'C9|Budi', 'ID umum dipecah per nama');
cek($R::customer_key('', 'Budi', []) === 'nm:Budi', 'tanpa ID per nama');

$inv = ['id' => '00001-INV', 'tax_treatment' => null, 'sts_close' => null, 'saldo_piutang' => '2210000.00', 'total_akhir_jurnal' => '12210000.00', 'jurnal_debit' => '12210000.00'];
cek($R::block_reason($inv) === null, 'invoice sebagian dibayar dengan jurnal cocok boleh');
cek($R::block_reason(['jurnal_debit' => '12210001.00'] + $inv) === null, 'selisih Rp1 ditoleransi');
cek($R::block_reason(['jurnal_debit' => '12210002.00'] + $inv) !== null, 'selisih Rp2 ditolak');
cek($R::block_reason(['jurnal_debit' => null] + $inv) !== null, 'tanpa jurnal ditolak');
cek($R::block_reason(['tax_treatment' => 'DEP'] + $inv) !== null, 'deposit ditolak');
cek($R::block_reason(['id' => 'KD/2026/1'] + $inv) !== null, 'kwitansi KD ditolak');
cek($R::block_reason(['sts_close' => '1'] + $inv) !== null, 'invoice close ditolak');
cek($R::block_reason(['saldo_piutang' => '0.00'] + $inv) !== null, 'saldo 0 ditolak');

$h = ['created_by' => 'finance', 'updated_by' => 'budi'];
cek(!$R::boleh_review($h, 'finance') && !$R::boleh_review($h, 'Budi'), 'pembuat dan perevisi ditolak');
cek($R::boleh_review($h, 'sari'), 'user lain boleh');
cek($R::boleh_review(['created_by' => 'admin'], 'admin'), 'admin boleh approve buatannya sendiri');
cek(!$R::boleh_review($h, ''), 'tanpa username ditolak');

$lines = $R::jurnal_lines(['coa_biaya' => '6204-01-01', 'nm_coa_biaya' => 'Beban', 'no_doc' => '00001/WO/XII/26', 'nm_customer' => 'PT A'],
    [['saldo_before' => '5550000.10', 'no_invoice' => '101'], ['saldo_before' => '2210000.20', 'no_invoice' => '145']]);
cek(count($lines) === 3 && $lines[0]['coa'] === '6204-01-01', 'baris pertama debit COA biaya');
cek($R::cents($lines[0]['debit']) === 776000030, 'total debit tepat sampai sen');
cek(count(array_filter($lines, function ($l) { return substr($l['keterangan'], -7) === ' - PT A'; })) === 3, 'keterangan semua baris jurnal memuat nama customer');
cek($R::cents(array_sum(array_column($lines, 'debit'))) === $R::cents(array_sum(array_column($lines, 'kredit'))), 'jurnal balance');

// Close dan laporan monitoring: invoice dihapus bukan pembayaran.
$row = ['id' => 'x', 'tax_treatment' => '', 'tgl_invoice' => '2024-01-05', 'nilai' => '1000.00', 'saldo' => '0.00', 'dihapus' => '400.00', 'sts_close' => null];
cek(Piutang_aging::terbayar($row) === 600, 'terbayar tidak memuat yang dihapus');
cek(Piutang_aging::close_block_reason($row) === null, 'dihapus boleh close tanpa plan bayar');
cek(Piutang_aging::in_scope($row), 'invoice lama yang dihapus masuk cakupan Follow Up');
cek(!Piutang_aging::in_scope(['dihapus' => 0] + $row), 'invoice lama biasa tetap di luar cakupan');
cek(Piutang_aging::close_block_reason(['dihapus' => 0] + $row) !== null, 'tanpa penghapusan aturan close lama tetap');

echo "OK $n cek\n";
