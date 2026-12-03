<?php
// Keterangan dokumen periodik di Request Payment: daftar bernomor nama item + keterangan input user.
define('BASEPATH', __DIR__);
class BF_Model {}
require dirname(__DIR__) . '/models/Request_payment_model.php';

function check($ok, $message) { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function row($nama, $ket) { return (object) array('no_doc' => 'BP-2611-001', 'nama' => $nama, 'keterangan' => $ket); }

$model = (new ReflectionClass('Request_payment_model'))->newInstanceWithoutConstructor();

$html = $model->periodik_keperluan_html(array(row('Internet Indihome', 'Indihome November'), row('MV NET', '  ')), false, 'lama');
check($html === '<ol class="rp-periodik-items"><li>Internet Indihome<small>Indihome November</small></li><li>MV NET</li></ol>', 'batch: bernomor, keterangan kosong hanya nama: ' . $html);

$html = $model->periodik_keperluan_html(array(row('AWS', "baris 1\nbaris 2")), true, 'lama');
check(strpos($html, "baris 1<br />\nbaris 2") !== false, 'baris baru keterangan dipertahankan');
check(substr($html, -strlen('</ol><small>Batch BP-2611-001</small>')) === '</ol><small>Batch BP-2611-001</small>', 'dokumen item menyebut batch');

$html = $model->periodik_keperluan_html(array(row('<b>x</b>', '<script>alert(1)</script>')), false, 'lama');
check(strpos($html, '<script') === false && strpos($html, '<b>') === false, 'input user di-escape');

check($model->periodik_keperluan_html(array(), false, 'lama') === 'lama', 'tanpa detail memakai keterangan view');

echo "PASS keterangan periodik Request Payment: 5 pengecekan\n";
