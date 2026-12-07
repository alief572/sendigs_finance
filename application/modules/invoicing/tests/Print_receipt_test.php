<?php
// INV-R-27: validasi, kop per company, dan dua view cetak asli. Tanpa DB.
define('BASEPATH', __DIR__);
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function base_url($p = '') { return '/' . $p; }
require dirname(__DIR__) . '/libraries/Invoice_receipt_print.php';
$n = 0;
function ok($c, $m) { global $n; if (!$c) { throw new RuntimeException($m); } $n++; }
function ditolak(callable $f) { try { $f(); } catch (InvalidArgumentException $e) { return true; } return false; }
function render($view, array $data) { extract($data); ob_start(); require dirname(__DIR__) . '/views/' . $view . '.php'; return ob_get_clean(); }

foreach (array(1 => 'stm', 6 => 'stm', 7 => 'stm', 3 => 'sustain', 4 => 'vuca', 5 => 'vuca') as $id => $key) {
    $kop = Invoice_receipt_print::kop($id);
    ok($kop['key'] === $key, "company $id -> $key");
    ok(is_file(dirname(__DIR__, 4) . '/' . $kop['logo']), "logo $key ada");
}
ok(Invoice_receipt_print::attachments(array('Invoice : X', 'Faktur Pajak'), array('1', '2')) === array(
    array('keterangan' => 'Invoice : X', 'jumlah' => 1), array('keterangan' => 'Faktur Pajak', 'jumlah' => 2)), 'lampiran valid');
foreach (array(array(null, null), array(array(), array()), array(array('a'), array('0')), array(array('a'), array('1.5')), array(array(' '), array('1')),
    array(array('a'), array()), array(array(array('x')), array('1')), array(array_fill(0, 21, 'a'), array_fill(0, 21, '1'))) as $bad) {
    ok(ditolak(function () use ($bad) { Invoice_receipt_print::attachments($bad[0], $bad[1]); }), 'lampiran tidak valid ditolak: ' . substr(json_encode($bad), 0, 60));
}
ok(ditolak(function () { Invoice_receipt_print::text(str_repeat('a', 201), 'Attn'); }), 'teks terlalu panjang ditolak');
ok(Invoice_receipt_print::text(null, 'Alamat', 500, false) === '', 'alamat boleh kosong');
$rd = function ($v) { try { return Invoice_receipt_print::receipt_date($v, 'DEF'); } catch (InvalidArgumentException $e) { return 'ERR'; } };
ok($rd('') === 'DEF' && $rd(null) === 'DEF' && $rd('2020-01-31') === '2020-01-31' && $rd(date('Y-m-d')) === date('Y-m-d')
    && $rd(date('Y-m-d', strtotime('+1 day'))) === 'ERR' && $rd('2026-02-30') === 'ERR' && $rd('abc') === 'ERR' && $rd(array('x')) === 'ERR', 'tanggal tanda terima: default, batas hari ini, format salah');
ok(Invoice_receipt_print::date_id('2026-11-05') === '5 November 2026' && Invoice_receipt_print::date_id('0000-00-00') === '-' && Invoice_receipt_print::date_id(null) === '-', 'tanggal Indonesia');

$invoice = (object) array('no_invoice' => 'INV-1', 'nm_customer' => 'pt <script>x</script>');
$tt = render('print_tanda_terima', array('invoice' => $invoice, 'kop' => Invoice_receipt_print::kop(7), 'attn' => '<i>Fin</i>', 'ttd' => 'Aas Khoerunnisa',
    'tanggal' => '5 November 2026', 'lampiran' => array(array('keterangan' => '<img src=x>', 'jumlah' => 2))));
ok(strpos($tt, '<script>x') === false && strpos($tt, '<img src=x>') === false && strpos($tt, '<i>Fin') === false, 'tanda terima: isian di-escape');
ok(strpos($tt, 'PT &lt;SCRIPT&gt;') !== false && strpos($tt, '5 November 2026') !== false && strpos($tt, 'PT. Sentral Tehnologi Managemen') !== false
    && strpos($tt, 'logo_sentral_tanda_terima.jpg') !== false && strpos($tt, 'No. : ....') !== false, 'tanda terima STM: isi lengkap, nomor dikosongkan');
$tt = render('print_tanda_terima', array('invoice' => $invoice, 'kop' => Invoice_receipt_print::kop(3), 'attn' => 'a', 'ttd' => 'b', 'tanggal' => '-', 'lampiran' => array(array('keterangan' => 'x', 'jumlah' => 1))));
ok(strpos($tt, 'sentral_sustain.png') !== false && strpos($tt, 'PT. Sentral Sustainability Consulting') !== false, 'tanda terima Sustain: kop sendiri');
ok(strpos($tt, '<div class="kopsus">') !== false && strpos($tt, '<div class="boxrow">') === false, 'tanda terima Sustain: kotak customer sebaris dengan logo');
$tt = render('print_tanda_terima', array('invoice' => $invoice, 'kop' => Invoice_receipt_print::kop(4), 'attn' => 'a', 'ttd' => 'b', 'tanggal' => '-', 'lampiran' => array(array('keterangan' => 'x', 'jumlah' => 1))));
ok(strpos($tt, 'logo_vuca.png') !== false && strpos($tt, '<div class="kopsus">') !== false && strpos($tt, 'boxrow') === false, 'tanda terima Vuca: kotak customer sebaris dengan logo');
$amp = render('print_alamat_amplop', array('invoice' => $invoice, 'kop' => Invoice_receipt_print::kop(4), 'attn' => 'Bu <b>', 'alamat' => "Jl. A\n<x>"));
ok(strpos($amp, 'PT VUCA STRATEGI BISNIS') !== false && strpos($amp, "Jl. A<br />") !== false && strpos($amp, '<x>') === false && strpos($amp, 'Bu <b>') === false, 'amplop Vuca: pengirim, alamat, escape');

echo 'PASS Print tanda terima dan amplop: ' . $n . " checks\n";
