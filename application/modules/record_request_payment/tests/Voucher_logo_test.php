<?php
// Print voucher: logo mengikuti company pemilik pengajuan (STM 7, Sustain 3, Vuca 4); company lain memakai nama.
function check($ok, $message) { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function base_url($p = '') { return 'http://x/' . $p; }
function html_escape($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function render($companyId, $name)
{
    $group = ['company_id' => $companyId, 'company_nama' => $name, 'tgl_bayar' => '2026-12-01', 'id_payment' => 'BK-1',
        'no_pengajuan' => 'PGJ-1', 'urutan' => 1, 'bank' => 'BCA', 'no_rek' => '1', 'nama' => 'Penerima'];
    $journal = [['coa' => '1101', 'nm_coa' => 'Bank', 'keterangan' => 'Bayar', 'debit' => 0, 'kredit' => 100]];
    $voucherNo = 'V-1';
    ob_start();
    include dirname(__DIR__) . '/views/print_voucher.php';
    return ob_get_clean();
}

$root = dirname(__DIR__, 4) . '/assets/images/';
$checks = 0;
foreach (['7' => 'logo_stm_voucher.png', '3' => 'logo_ssc_voucher.png', '4' => 'logo_vuca_voucher.png'] as $id => $file) {
    $html = render((string) $id, 'Company ' . $id);
    check(strpos($html, 'assets/images/' . $file) !== false, "company $id memakai $file");
    check(substr_count($html, '<img ') === 1 && strpos($html, 'class="co"') === false, "company $id hanya logo, tanpa nama teks");
    check(is_file($root . $file) && getimagesize($root . $file) !== false, "$file ada dan terbaca");
    $checks += 3;
}
$other = render('6', 'STM-Sustain');
check(strpos($other, '<img ') === false && strpos($other, '<span class="co">STM-Sustain</span>') !== false, 'company tanpa logo menampilkan nama');
$checks++;
echo "PASS logo voucher: $checks checks\n";
