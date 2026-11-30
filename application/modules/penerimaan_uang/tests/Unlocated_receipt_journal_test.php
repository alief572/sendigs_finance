<?php
// Jurnal Penerimaan Piutang dari Unlocated (AP-R-40, AP-R-42): baris kas Debit Penerimaan Belum Teridentifikasi, bukan Bank.
require __DIR__ . '/consulting_fixture.php';

class UnlocatedMockDb extends MockDb {
    public $unlocated = array();
    public function query($sql, $params = array()) {
        if (strpos($sql, 'SELECT * FROM tr_unlocated_penerimaan WHERE id_alokasi_split=?') === 0) {
            $rows = array_values(array_filter($this->unlocated, function ($r) use ($params) { return (string)$r['id_alokasi_split'] === (string)$params[0]; }));
            return new MockResult($rows);
        }
        return parent::query($sql, $params);
    }
}
class UnlocatedService extends CustomService {
    public function master($owner) {
        return array_merge(parent::master($owner), array(array('no_perkiraan' => '2101-09-99', 'nama' => 'Penerimaan Belum Teridentifikasi')));
    }
}

function unlocatedEngine($unlocated) {
    $db = new UnlocatedMockDb();
    foreach (get_object_vars(createFixtures()) as $key => $value) $db->$key = $value;
    $db->unlocated = $unlocated;
    $db->alloc_splits[0]['nominal'] = '218330833.33';
    $db->alloc_details[0]['nominal_debit'] = '218330833.33';
    $db->invoices = array(makeInvoice(1, 'INV-PKP-001', 'PKP', 20000000000, 18333333333, 2200000000, 366666667, 22200000000, 22200000000));
    $ci = new MockCi($db);
    $engine = new Consulting_receipt($ci);
    $ref = new ReflectionProperty('Consulting_receipt', 's'); $ref->setAccessible(true); $ref->setValue($engine, new UnlocatedService($ci));
    return array($db, $engine);
}

function savePost($preview) {
    return array('no_inv' => '1', 'id_alokasi' => 100, 'allocation_fingerprint' => $preview['allocation_fingerprint'], 'pph23_dipotong' => 'Y', 'ppn_dipotong' => 'Y',
        'id_inv_1' => 1, 'receipt_fingerprint_1' => $preview['rows'][0]['fingerprint'], 'pph_actual_1' => '3666666.67', 'biaya_admin_1' => '2500.00',
        'sisa_piutang_1' => '0.00', 'penerimaan_1' => '222000000.00');
}

$previewPost = array('choose_inv' => array(1), 'id_alokasi' => 100, 'pph23_dipotong' => 'Y', 'ppn_dipotong' => 'Y');
$checks = 0;

// 1. Draft langsung dari rekening koran: tetap Debit Bank.
list($db, $engine) = unlocatedEngine(array());
$preview = $engine->preview($previewPost);
checkAssert($preview['rows'][0]['accounts']['bank']['code'] === '1101-02-01', 'Tanpa UNL baris kas tetap Bank'); $checks++;

// 2. Draft dari Unlocated: Debit Penerimaan Belum Teridentifikasi, simpan jurnal seimbang.
$record = array('id_alokasi_split' => 100, 'no_unlocated' => 'UNL-261000001', 'id_company' => '1', 'nm_company' => 'PT Konsultan Prima', 'coa_unlocated' => '2101-09-99');
list($db, $engine) = unlocatedEngine(array($record));
$preview = $engine->preview($previewPost);
checkAssert($preview['rows'][0]['accounts']['bank'] === array('code' => '2101-09-99', 'name' => 'Penerimaan Belum Teridentifikasi'), 'Dari UNL baris kas = Penerimaan Belum Teridentifikasi'); $checks++;
$result = $engine->save(savePost($preview));
checkAssert($result['status'] === 1, 'Simpan penerimaan dari UNL berhasil: ' . ($result['msg'] ?? '')); $checks++;
$coas = array_column($db->journals, 'coa');
checkAssert(in_array('2101-09-99', $coas, true) && !in_array('1101-02-01', $coas, true), 'Jurnal tidak memakai COA Bank, memakai Penerimaan Belum Teridentifikasi'); $checks++;
$debit = 0; $kredit = 0; $cash = 0;
foreach ($db->journals as $j) {
    $debit += Penerimaan_calculation::cents($j['debit']); $kredit += Penerimaan_calculation::cents($j['kredit']);
    if ($j['coa'] === '2101-09-99') $cash += Penerimaan_calculation::cents($j['debit']);
}
checkAssert($debit === $kredit && $cash === 21833083333, 'Jurnal seimbang; Debit Penerimaan Belum Teridentifikasi = kas masuk'); $checks++;
$snapshot = json_decode($db->receipt_details[0]['consulting_snapshot'], true);
checkAssert($snapshot['accounts']['bank']['code'] === '2101-09-99', 'Snapshot menyimpan akun kas UNL (posting membandingkan snapshot)'); $checks++;

// 3. Invoice company lain dari UNL ditolak.
list($db, $engine) = unlocatedEngine(array(array('id_company' => '4', 'nm_company' => 'VUCA') + $record));
try { $engine->preview($previewPost); $ok = false; }
catch (RuntimeException $e) { $ok = strpos($e->getMessage(), 'company lain') !== false; }
checkAssert($ok, 'Invoice company berbeda dari UNL ditolak'); $checks++;

// 4. COA UNL yang tidak ada di master accounting ditolak.
list($db, $engine) = unlocatedEngine(array(array('coa_unlocated' => '9999-99-99') + $record));
try { $engine->preview($previewPost); $ok = false; }
catch (RuntimeException $e) { $ok = strpos($e->getMessage(), '9999-99-99') !== false; }
checkAssert($ok, 'COA UNL di luar master accounting ditolak'); $checks++;

echo "PASS: $checks cek jurnal penerimaan dari Unlocated\n";
