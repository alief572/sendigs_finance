<?php
// Setelah payment Non PR (transfer dan non-material) selesai, user kembali ke List Request Payment tab Non PR.
function check($ok, $message) { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
$views = dirname(__DIR__) . '/views/';
$transfer = file_get_contents($views . 'transfer_payment.php');
check(preg_match("/Number\(response\.status\) === 1\).*?window\.location\.href = <\?= json_encode\(site_url\('pembayaran_material\/list_request_payment\/2'\)\) \?>/s", $transfer) === 1, 'transfer sukses harus ke list_request_payment/2');
check(strpos($transfer, "site_url('pembayaran_material/payment_list')") === false, 'transfer tidak boleh lagi ke payment_list');
$nonMaterial = file_get_contents($views . 'form_payment_new_nonmaterial.php');
check(strpos($nonMaterial, 'active_controller+ "/list_request_payment/2"') !== false, 'non-material sukses harus ke list_request_payment/2');
check(strpos($nonMaterial, 'active_controller+ "/payment_list"') === false, 'non-material tidak boleh lagi ke payment_list setelah simpan');
echo "PASS redirect sukses payment: 4 checks\n";
