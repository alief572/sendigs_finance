<?php
// Tahap status PO versi 2 (FR-PO-12). Jalankan: php Po_progress_test.php
define('BASEPATH', __DIR__);
require __DIR__ . '/../libraries/Po_progress.php';

$pass = 0;
function check($ok, $label)
{
    global $pass;
    if (!$ok) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
    $pass++;
}
function now(array $d)
{
    $f = Po_progress::steps($d);
    return $f['current'] === null ? 'Selesai' : $f['steps'][$f['current']]['full'];
}

$d = array('dibuat' => '2026-12-24 10:00:00', 'status' => '1', 'reject' => '', 'dp' => array(array('ri' => null)), 'incoming' => array(),
    'dpp' => 1000.0, 'ri_umum' => array(), 'paid' => array());
check(now($d) === 'Approval PO', 'menunggu approval');
check(strpos(Po_progress::cell(array_merge($d, array('reject' => '<x>'))), 'Alasan: &lt;x&gt;') !== false, 'alasan reject di-escape');
check(strpos(Po_progress::cell(array_merge($d, array('reject' => '<x>'))), 'title="Tahap 2: Approval PO · Reject: &lt;x&gt;"') !== false, 'alasan reject di titik, di-escape');
$d['status'] = '2';
check(now($d) === 'Receive Invoice DP', 'menunggu RI DP');
$d['dp'] = array(array('ri' => 'RI-1'));
check(now($d) === 'Payment DP', 'menunggu payment DP');
$d['paid'] = array('RI-1' => true);
check(now($d) === 'Incoming barang / jasa', 'menunggu incoming');
$d['incoming'] = array(array('no' => 'TRS1', 'nilai' => 400.0, 'ub' => 400.0, 'ri' => null));
check(now($d) === 'Incoming barang / jasa', 'incoming partial');
check(strpos(Po_progress::cell($d), 'Incoming barang / jasa · Partial · TRS1') !== false, 'detail titik incoming');
$d['incoming'][0]['nilai'] = 1000.0;
$d['incoming'][0]['ub'] = 700.0;
check(now($d) === 'Receive Invoice Umum', 'menunggu RI umum');
$d['incoming'][0]['ri'] = 'RI-2';
$d['ri_umum'] = array('RI-2' => 700.0);
check(now($d) === 'Payment pelunasan', 'menunggu pelunasan');
$d['paid']['RI-2'] = true;
check(now($d) === 'Selesai', 'lunas');

// DP 100%: Incoming memotong habis, tanpa RI umum.
$full = array_merge($d, array('incoming' => array(array('no' => 'TRS2', 'nilai' => 1000.0, 'ub' => 0.0, 'ri' => null)), 'ri_umum' => array(), 'paid' => array('RI-1' => true)));
check(now($full) === 'Selesai', 'DP 100 persen');
// Tanpa DP: tahap DP tidak digambar.
$tanpa = array_merge($d, array('dp' => array(), 'incoming' => array(), 'ri_umum' => array(), 'paid' => array()));
check(count(Po_progress::steps($tanpa)['steps']) === 5, 'tahap DP tidak digambar');

echo "PASS $pass\n";
