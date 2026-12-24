<?php
// Company jurnal PO harus sama dengan company di Request Payment. Jalankan: php Po_company_test.php
define('BASEPATH', __DIR__);
require __DIR__ . '/../libraries/Po_post.php';

$model = file_get_contents(__DIR__ . '/../../request_payment/models/Request_payment_model.php');
if (!preg_match('/function company_map\(\)\s*\{\s*return (\[[^\]]*\]);/', $model, $m)) {
    fwrite(STDERR, "FAIL: company_map Request Payment tidak ditemukan\n");
    exit(1);
}
preg_match_all("/'(COM\d+)' => '(\d+)'/", $m[1], $pairs, PREG_SET_ORDER);
$map = array();
foreach ($pairs as $p) $map[$p[1]] = $p[2];
if ($map !== Po_post::COMPANY) {
    fwrite(STDERR, "FAIL: pemetaan company PO berbeda dari Request Payment\n");
    exit(1);
}
echo "PASS 1\n";
