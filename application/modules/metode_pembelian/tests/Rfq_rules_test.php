<?php
// php application/modules/metode_pembelian/tests/Rfq_rules_test.php
define('BASEPATH', __DIR__);
require __DIR__ . '/../libraries/Rfq_rules.php';

$pass = 0;
$fail = 0;
function check($label, $actual, $expected)
{
    global $pass, $fail;
    if ($actual === $expected) {
        $pass++;
        return;
    }
    $fail++;
    echo "FAIL $label: " . var_export($actual, true) . ' != ' . var_export($expected, true) . "\n";
}

check('nomor pertama', Rfq_rules::next_number(null, '2026-11-05'), 'RFQ-2611-001');
check('nomor lanjut', Rfq_rules::next_number('RFQ-2611-009', '2026-11-30'), 'RFQ-2611-010');
check('nomor reset bulan', Rfq_rules::next_number('RFQ-2611-009', '2026-12-01'), 'RFQ-2612-001');
check('sub nomor', Rfq_rules::sub_number('RFQ-2611-001', 2), 'RFQ-2611-001-002');

check('item kosong', Rfq_rules::check_items(array()) !== null, true);
check('item beda jenis', Rfq_rules::check_items(array(array('jenis' => 'stok'), array('jenis' => 'asset'))) !== null, true);
check('item satu jenis', Rfq_rules::check_items(array(array('jenis' => 'stok'), array('jenis' => 'stok'))), null);

$top = array(array('grp' => 'DP', 'pct' => 30), array('grp' => 'PROGRESS', 'pct' => 70));
check('top 100', Rfq_rules::check_top($top), null);
check('top kurang', Rfq_rules::check_top(array(array('grp' => 'DP', 'pct' => 30))) !== null, true);
check('top retensi ditolak', Rfq_rules::check_top(array(array('grp' => 'RETENSI', 'pct' => 100))) !== null, true);
check('top pecahan', Rfq_rules::check_top(array(array('grp' => 'PROGRESS', 'pct' => 33.33), array('grp' => 'PROGRESS', 'pct' => 33.33), array('grp' => 'PROGRESS', 'pct' => 33.34))), null);
check('top teks', Rfq_rules::top_text($top), 'DP 30% · Progress 70%');

check('tutup masih menunggu', Rfq_rules::check_close(array(array('status' => 'dicatat'), array('status' => 'menunggu'))) !== null, true);
check('tutup tanpa harga', Rfq_rules::check_close(array(array('status' => 'tidak'))) !== null, true);
check('tutup lolos', Rfq_rules::check_close(array(array('status' => 'dicatat'), array('status' => 'tidak'))), null);

check('total pkp', Rfq_rules::totals(1000000, 0, 1), array('sub' => 1000000.0, 'ongkir' => 0.0, 'ppn' => 110000.0, 'total' => 1110000.0));
check('total non pkp + ongkir', Rfq_rules::totals(500000, 20000, 0), array('sub' => 500000.0, 'ongkir' => 20000.0, 'ppn' => 0.0, 'total' => 520000.0));
check('ongkir ikut ppn', Rfq_rules::totals(100000, 10000, 1)['ppn'], 12100.0);
check('pkp kosong = pkp', Rfq_rules::totals(100000, 0, null)['ppn'], 11000.0);

$prices = array(11 => array(1 => 100, 2 => 300), 12 => array(1 => 100, 2 => 200));
check('termurah, seri ambil pertama', Rfq_rules::cheapest(array(1, 2), $prices), array(1 => 11, 2 => 12));
check('pemenang lengkap', Rfq_rules::check_winners(array(1, 2), array(1 => 11, 2 => 12), $prices), null);
check('pemenang kurang', Rfq_rules::check_winners(array(1, 2), array(1 => 11), $prices) !== null, true);
check('pemenang tanpa harga', Rfq_rules::check_winners(array(3), array(3 => 11), $prices) !== null, true);
check('perubahan approver', Rfq_rules::changed(array(1 => 11, 2 => 12), array(1 => '11', 2 => 11)), array(2 => array(12, 11)));
check('approver sama ditolak', Rfq_rules::check_approver('7', 7) !== null, true);
check('approver beda', Rfq_rules::check_approver('7', '8'), null);

echo "$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
