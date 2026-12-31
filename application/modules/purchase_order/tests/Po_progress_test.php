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

// PO alur lama: tagihan per termin TOP atau tanpa termin, penerimaan dari qty.
$po = (object)array('created_on' => '2026-12-26 09:00:00', 'status' => '2', 'reject_reason' => null, 'subtotal' => 1000);
$t = array(array('id' => 1, 'group_top' => 75, 'progress' => 30, 'nilai' => 300), array('id' => 2, 'group_top' => 76, 'progress' => 70, 'nilai' => 700));
$dp = array('id' => 'PI-1', 'id_top' => '1', 'total' => 300);
$lunas = array('id' => 'PI-2', 'id_top' => '2', 'total' => 700);
$lama = function ($top, $inv, $in, $paid = array()) use ($po) { return Po_progress::lama($po, $top, $inv, $in, 4, $in ? 'TRS1' : '', array_fill_keys($paid, true)); };
check(now($lama($t, array(), 0)) === 'Receive Invoice DP', 'lama: menunggu RI DP');
$x = $lama($t, array($dp), 3);
check(now($x) === 'Payment DP' && strpos(Po_progress::cell($x), 'Diterima 75% · TRS1') !== false, 'lama: DP belum dibayar, penerimaan tetap tampil');
check(now($lama($t, array($dp), 3, array('PI-1'))) === 'Incoming barang / jasa', 'lama: incoming partial');
check(now($lama($t, array($dp), 4, array('PI-1'))) === 'Receive Invoice Umum', 'lama: termin sisa belum ditagih');
check(now($lama($t, array($dp, $lunas), 4, array('PI-1'))) === 'Payment pelunasan', 'lama: menunggu pelunasan');
check(now($lama($t, array($dp, $lunas), 4, array('PI-1', 'PI-2'))) === 'Selesai', 'lama: lunas');
$tanpa_top = array('id' => 'RI-3', 'id_top' => null, 'total' => 699.5);
check(now($lama($t, array($dp, $tanpa_top), 4, array('PI-1'))) === 'Payment pelunasan', 'lama: tagihan tanpa termin');
check(now($lama($t, array($dp, array('total' => 200) + $tanpa_top), 4, array('PI-1'))) === 'Receive Invoice Umum', 'lama: tagihan tanpa termin belum menutup sisa');
check(now($lama(array(), array(), 4)) === 'Receive Invoice Umum', 'lama: tanpa TOP tidak dianggap lunas');
check(now($lama(array_slice($t, 0, 1), array($dp), 4, array('PI-1'))) === 'Receive Invoice Umum', 'lama: TOP hanya DP 30 persen');

echo "PASS $pass\n";
