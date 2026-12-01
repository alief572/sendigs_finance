<?php
// Payment Pengembalian PPh (KPPH): company, preview jurnal, simpan payment (alur lama), dan jurnal alur transfer.
// Fixture dan model asli pembayaran_material; tidak menyentuh database.
define('MATERIAL_FIXTURE_ONLY', true);
require __DIR__ . '/Batch1_test.php';
require APPPATH . 'helpers/json_helper.php';
require_once APPPATH . 'helpers/periodik_helper.php';
$modelSource = file_get_contents(dirname(__DIR__) . '/models/Pembayaran_material_model.php');
preg_match_all('/->([a-zA-Z_]\w*)\b(?!\s*\()/', $modelSource, $propertyMatches);
$GLOBALS['materialRowDefaults'] = array_merge(array_fill_keys($propertyMatches[1], 0), array(
    'nama' => 'PRIVATE', 'nm_bank' => 'PRIVATE', 'nama_bank' => 'PRIVATE', 'rekening' => 'PRIVATE',
    'coa_bank' => '1101-01', 'nm_coa' => 'Kas', 'no_coa' => '1101-01', 'coa' => '1101-01',
    'requestor' => 'PRIVATE', 'request_by' => 'PRIVATE', 'keperluan' => 'PRIVATE', 'created_on' => '2026-10-13',
    'max_id' => '', 'kode_bank' => 'BNK', 'nocab' => '101', 'subcab' => '01', 'nobuk' => 1, 'no_payment_hutang' => 'PHP-1',
    'department_id' => 5, 'company_id' => 'COM006', 'nm_company' => 'Sustain', 'name' => 'Department',
    'currency' => 'IDR', 'tipe' => 'kasbon', 'nilai_pph' => 0, 'nilai_ppn' => 0
));
require_once dirname(__DIR__) . '/libraries/Rp_transfer_payment.php';

const KPPH_DOC = 'KPPH/2026/12/0001';
$checks = 0;
function ok($condition, $message) { global $checks; check($condition, $message); $checks++; }

function kpph_options(array $extra = array(), $coa = '1106-01-02', $coaName = 'PPh 23 Disetor') {
    return array_replace_recursive(array(
        'row_overrides' => array('tipe' => 'pengembalian_pph', 'no_doc' => KPPH_DOC),
        'table_overrides' => array(
            'tr_pph_pengembalian' => array('id_company' => '7', 'nm_company' => 'STM', 'coa_pph' => $coa),
            'coa_master' => array('no_coa' => $coa, 'nm_coa' => $coaName, 'no_perkiraan' => $coa, 'nama' => $coaName),
        ),
    ), $extra);
}
// Baris jurnal pratinjau: [indeks => [field => nilai]] dari input hidden jurnal_ls[n][field].
function preview_lines($output) {
    $json = json_decode($output, true);
    preg_match_all('/jurnal_ls\[(\d+)\]\[(\w+)\]" value="([^"]*)"/', $json['hasil_jurnal'] ?? '', $m, PREG_SET_ORDER);
    $lines = array();
    foreach ($m as $x) { $lines[(int) $x[1]][$x[2]] = $x[3]; }
    return array($lines, $json);
}

// 1. Company dokumen pengembalian mengikuti tr_pph_pengembalian.
list(, , $ci) = material_run('proses_payment', kpph_options());
$model = $ci->Pembayaran_material_model;
ok($model->resolve_document_company(KPPH_DOC, 'pengembalian_pph') === array('id_company' => '7', 'nm_company' => 'STM'), 'Company KPPH dari tr_pph_pengembalian');
ok($model->resolve_document_company(KPPH_DOC, null)['nm_company'] === 'STM', 'KPPH dikenali dari prefiks nomor walau tipe kosong');
$GLOBALS['scenario'] = kpph_options(array('missing_table' => 'tr_pph_pengembalian'));
ok($model->resolve_document_company(KPPH_DOC, 'pengembalian_pph') === array('id_company' => '', 'nm_company' => ''), 'Tanpa baris pengembalian, company kosong (tidak menebak)');

// 2. Preview jurnal (alur lama): debit PPh Disetor sebesar jumlah, tanpa baris pajak.
foreach (array(array('1106-01-02', 'PPh 23 Disetor'), array('1106-01-05', 'PPh Final Disetor')) as $pair) {
    list($event, $output) = material_run('set_jurnal', kpph_options(array(), $pair[0], $pair[1]));
    list($lines, $json) = preview_lines($output);
    ok($event['status'] === 1 && $json['preview_error'] === '', 'Preview KPPH ' . $pair[0] . ' berhasil: ' . $json['preview_error']);
    $debit = $lines[1] ?? array();
    ok(($debit['coa'] ?? '') === $pair[0] && ($debit['nm_coa'] ?? '') === $pair[1], 'Debit memakai COA pengembalian ' . $pair[0]);
    ok((float) ($debit['debit'] ?? 0) === 100.0 && (float) ($debit['kredit'] ?? -1) === 0.0, 'Debit = jumlah payment_approve');
    ok(($debit['id_company'] ?? '') === '7' && ($debit['nm_company'] ?? '') === 'STM', 'Jurnal milik company dokumen pengembalian');
    ok(strpos($debit['keterangan'] ?? '', 'Pengembalian PPh - ' . KPPH_DOC) === 0, 'Keterangan memuat nomor KPPH: ' . ($debit['keterangan'] ?? ''));
    $coas = array_column($lines, 'coa');
    ok(!array_intersect($coas, array('1106-01-06', '2104-01-02', '2104-01-03')), 'Tidak ada baris PPN/PPh pada pengembalian: ' . implode(',', $coas));
}

// 3. Sumber hilang tidak boleh menghasilkan preview diam-diam.
foreach (array(
    'baris pengembalian hilang' => array('missing_table' => 'tr_pph_pengembalian'),
    'COA tidak ada di master' => array('table_overrides' => array('coa_master' => array('no_coa' => '9999-00-00', 'no_perkiraan' => '9999-00-00'))),
) as $label => $override) {
    list($event, $output) = material_run('set_jurnal', kpph_options($override));
    $json = json_decode($output, true);
    ok($event['status'] === 0 && $json['preview_error'] !== '', 'Preview harus gagal: ' . $label);
}
list(, , $probe) = material_run('set_jurnal', kpph_options());
for ($i = 1; $i <= $probe->db->queryNumber; $i++) {
    list($event) = material_run('set_jurnal', kpph_options(array('fail_query' => $i)));
    ok($event['status'] === 0, 'Preview KPPH: kegagalan query ke-' . $i . ' harus terlihat');
}

// 4. Simpan payment (alur lama): voucher, approval jadi dibayar, jurnal tersimpan; gagal tulis = rollback.
list($event, $output, $controller) = material_run('save_payment', kpph_options());
ok($event['status'] === 1 && json_decode($output, true)['status'] === 1, 'Simpan payment KPPH: ' . $output);
$voucher = $event['context']['data']['payment_number'];
$paid = array_values(array_filter($controller->db->writes, function ($w) { return $w[0] === 'update' && ($w[1][0] ?? '') === 'payment_approve' && isset($w[1][1]['status']); }));
ok($paid && $paid[0][1][1]['status'] === 2 && $paid[0][1][1]['id_payment'] === $voucher, 'payment_approve jadi status 2 dengan voucher ' . $voucher);
$journalRows = array();
foreach ($controller->db->writes as $w) { if ($w[0] === 'insert_batch' && $w[1][0] === 'tr_jurnal') { $journalRows = array_merge($journalRows, $w[1][1]); } }
ok($journalRows && !array_diff(array_unique(array_column($journalRows, 'no_transaksi')), array($voucher)), 'Jurnal Payment memakai voucher server');
$total = count($controller->db->writes);
for ($n = 1; $n <= $total + 2; $n++) {
    list($event, $output, $failed) = material_run('save_payment', kpph_options(array('fail_write' => $n)));
    if ($n <= $total) {
        ok($event['status'] === 0 && json_decode($output, true)['status'] === 0, 'Kegagalan tulis ke-' . $n . ' tidak boleh terlihat sukses');
    }
}

// 5. Jurnal alur transfer (Rp_transfer_payment::journal): pokok = DPP, tanpa pajak, seimbang.
function kpph_transfer(array $docOverrides = array()) {
    return array('company_id' => '7', 'company_nama' => 'STM', 'nama' => 'PT CLIENT', 'admin' => '0', 'bearer' => 'company',
        'docs' => array(array_replace(array('payment_status' => '1', 'payment_approval_id' => 'PAY-1', 'voucher' => null,
            'no_dokumen' => KPPH_DOC, 'kategori' => 'pengembalian_pph', 'dpp' => '85668.00', 'dibayarkan' => '85668.00',
            'nilai_ppn' => '0.00', 'nilai_pph' => '0.00', 'flag_pph21' => 0, 'flag_pph23' => 0), $docOverrides)));
}
$transferOptions = kpph_options(array('row_overrides' => array('jumlah' => 85668)));
list(, , $ci) = material_run('proses_payment', $transferOptions);
$result = Rp_transfer_payment::journal($ci, kpph_transfer(), array('tgl_bayar' => '2026-12-02', 'bank' => ''));
$rows = $result['rows'];
$debit = array_sum(array_map('floatval', array_column($rows, 'debit')));
$credit = array_sum(array_map('floatval', array_column($rows, 'kredit')));
ok(abs($debit - 85668.0) < 0.005 && abs($credit - 85668.0) < 0.005, 'Jurnal transfer seimbang 85668: D ' . $debit . ' K ' . $credit);
ok($rows[0]['coa'] === '1106-01-02' && (float) $rows[0]['debit'] === 85668.0 && $rows[0]['nm_company'] === 'STM' && $rows[0]['id_company'] === '7', 'Baris pertama: debit PPh Disetor milik STM');
ok(!array_intersect(array_column($rows, 'coa'), array('1106-01-06', '2104-01-02', '2104-01-03')), 'Jurnal transfer KPPH tanpa baris pajak');
$threw = false;
try { Rp_transfer_payment::journal($ci, kpph_transfer(array('dpp' => '90000.00')), array('tgl_bayar' => '2026-12-02', 'bank' => '')); }
catch (DomainException $e) { $threw = true; }
ok($threw, 'DPP yang tidak cocok dengan jurnal pokok ditolak');
$threw = false;
try { Rp_transfer_payment::journal($ci, kpph_transfer(array('voucher' => 'BK-1')), array('tgl_bayar' => '2026-12-02', 'bank' => '')); }
catch (DomainException $e) { $threw = true; }
ok($threw, 'Dokumen yang sudah punya voucher tidak bisa dibayar dua kali');

echo "PASS Payment Pengembalian PPh: $checks checks\n";
