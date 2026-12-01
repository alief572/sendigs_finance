<?php
// Approval Request Payment untuk Pengembalian PPh (KPPH): approve harus menghasilkan payment_approve
// bertipe pengembalian_pph dengan DPP penuh tanpa pajak, tepat satu kali, dan reject tidak menyentuh payment.
define('APPROVAL_FIXTURE_ONLY', true);
require __DIR__ . '/Audit_test.php';

const KPPH_DOC = 'KPPH/2026/12/0001';
$checks = 0;
function ok($condition, $message) { global $checks; check($condition, $message); $checks++; }

function kpph_item() {
    return (object) array(
        'id' => 201, 'id_pengajuan' => 15, 'id_dokumen' => 1127, 'no_dokumen' => KPPH_DOC, 'kategori' => 'pengembalian_pph',
        'request_by' => 'Admin', 'keperluan' => 'Pengembalian PPh 224/STM/2026',
        'dpp' => 85668, 'flag_ppn' => 0, 'flag_pph23' => 0, 'flag_pph21' => 0,
        'nilai_ppn' => 0, 'nilai_pph' => 0, 'admin' => 0, 'dibayarkan' => 85668,
    );
}
function writes_to($controller, $table) {
    $found = array();
    foreach ($controller->db->writes as $w) { if (($w[1][0] ?? null) === $table) { $found[] = $w[1][1]; } }
    return $found;
}
function decide($decision, array $options = array()) {
    return run_approval('save_decision', array_merge(array('batch_items' => array(kpph_item())), $options), array(
        'decisions' => array(array('no_dokumen' => KPPH_DOC, 'decision' => $decision, 'alasan' => $decision === 'rejected' ? 'Surat tidak sesuai' : '')),
    ));
}

// 1. Pemetaan kategori tetap utuh sampai payment_approve.tipe.
$model = (new Approval_request_payment())->Approval_request_payment_model;
ok($model->map_kategori_to_tipe('pengembalian_pph') === 'pengembalian_pph', 'tipe payment_approve harus pengembalian_pph');

// 2. Approve: satu payment_approve, DPP penuh, tanpa pajak.
list($event, $output, $controller) = decide('approved');
$response = json_decode($output, true);
ok($event['status'] === 1 && $response['status'] === 1 && $controller->db->committed, 'Approve KPPH berhasil dan di-commit: ' . $output);
$pay = writes_to($controller, 'payment_approve');
ok(count($pay) === 1, 'Tepat satu payment_approve untuk KPPH, dapat ' . count($pay));
$p = $pay[0];
ok($p['no_doc'] === KPPH_DOC && $p['tipe'] === 'pengembalian_pph', 'payment_approve membawa nomor dan tipe KPPH: ' . json_encode($p));
ok((float) $p['jumlah'] === 85668.0 && (int) $p['status'] === 1, 'Jumlah = DPP penuh, status 1 (menunggu payment)');
ok((float) $p['total_pph'] === 0.0 && (float) $p['total_ppn'] === 0.0 && $p['tipe_pph'] === null, 'Tanpa pajak pada payment_approve KPPH');
ok((float) $p['admin_bank'] === 0.0 && (int) $p['payment_bank'] === 0, 'Belum ada nilai pembayaran aktual (diisi saat Payment)');
$records = writes_to($controller, 'tr_rp_record');
ok(isset($records[0][0]['kategori']) ? $records[0][0]['kategori'] === 'pengembalian_pph' : (isset($records[0]['kategori']) && $records[0]['kategori'] === 'pengembalian_pph'), 'tr_rp_record memuat kategori KPPH');
ok(in_array(KPPH_DOC, $event['context']['data']['document_ids'] ?? array(), true), 'Audit mencatat nomor dokumen KPPH');

// 3. Idempotent: payment_approve yang sudah ada tidak diduplikasi.
list($event, $output, $controller) = decide('approved', array('payment_already_exists' => true));
ok(json_decode($output, true)['status'] === 1 && count(writes_to($controller, 'payment_approve')) === 0, 'Approval ulang tidak boleh membuat payment_approve kedua');

// 4. Reject: tidak ada payment, ada log penolakan.
list($event, $output, $controller) = decide('rejected');
ok(json_decode($output, true)['status'] === 1 && count(writes_to($controller, 'payment_approve')) === 0, 'Reject KPPH tidak boleh membuat payment_approve');
ok(count(writes_to($controller, 'tr_rp_reject_log')) === 1, 'Reject KPPH tercatat di tr_rp_reject_log');

// 5. Kegagalan tulis: tidak ada commit dan tidak ada payment tersisa.
for ($n = 1; $n <= 4; $n++) {
    list($event, $output, $controller) = decide('approved', array('fail_write' => $n));
    ok(json_decode($output, true)['status'] === 0 && !$controller->db->committed && !$controller->db->writes, 'Kegagalan tulis ke-' . $n . ' harus rollback penuh');
}

echo "PASS Approval Pengembalian PPh: $checks checks\n";
