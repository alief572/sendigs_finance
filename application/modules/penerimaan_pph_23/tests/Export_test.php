<?php
// Export Excel Bukti Potong PPh: controller asli mengunduh .xlsx sungguhan (proses anak), lalu dibaca kembali. Tanpa DB.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
function has_permission($p) { return empty($GLOBALS['skenario']['deny']); }
function show_error($m, $c = 500) { echo 'ERROR ' . $c . ' ' . $m; }
#[\AllowDynamicProperties]
class Admin_Controller {}
class FakeAuth { function restrict($p) { if (!has_permission($p)) { echo 'DITOLAK ' . $p; exit; } } }
class FakeInput { function post($k) { return $GLOBALS['skenario']['post'][$k] ?? null; } }
class FakeLoad { function library($n) {} }
class FakeRecorder {
    function begin($module, $method) { return true; }
    function complete($message, $status, $context) { file_put_contents($GLOBALS['skenario']['audit'], json_encode(array($status, $context['data'])) . "\n", FILE_APPEND); }
}
class FakeModel {
    function get_rows($today) {
        if (!empty($GLOBALS['skenario']['gagal'])) throw new RuntimeException('Query bukti potong gagal.');
        $r = array('id' => 1, 'tab' => 'dipotong', 'status' => 'menunggu', 'jenis' => '23', 'nilai' => 10000050, 'no_invoice' => 'INV-1', 'tgl_invoice' => '2026-10-01', 'customer' => '=HYPERLINK("x")',
            'company' => 'STM', 'penerimaan' => 'RCV-1', 'tanggal' => '2026-11-03', 'umur' => 57, 'bupot' => null, 'draft' => null, 'refund' => null, 'close' => null);
        $refund = array('no' => 'KPPH/2026/12/0001', 'tahap' => 'Di Request Payment');
        return array(
            array('draft' => array('nomor' => 'D')) + $r,
            array('id' => 2, 'nilai' => null, 'status' => 'closed', 'close' => array('alasan' => 'Tidak ditagih'), 'tgl_invoice' => '0000-00-00') + $r,
            array('id' => 3, 'nilai' => 5000000, 'status' => 'selesai', 'jenis' => 'final', 'refund' => $refund,
                'bupot' => array('nomor' => '0012345', 'no_record' => 'BPT/2026/11/0001', 'tanggal' => '2026-11-20', 'npwp' => '0123456789012345', 'nilai' => 5000000)) + $r,
            array('id' => 4, 'tab' => 'tidak', 'status' => 'proses', 'refund' => $refund, 'nilai' => 700) + $r,
            array('id' => 5, 'no_invoice' => 'TIDAK-DIPILIH') + $r,
        );
    }
    function get_history() {
        return array(array('id' => '00001/PNR-PPH-23/II/26', 'no_invoice' => 'INV-L', 'customer' => 'PT L', 'company' => 'VUCA', 'project' => 'P', 'keterangan' => '+1', 'nilai_pph' => 200000, 'nilai_setor' => 150000, 'tanggal' => '2026-02-10'),
            array('id' => '00002/PNR-PPH-23/II/26', 'no_invoice' => 'TIDAK-DIPILIH', 'customer' => '', 'company' => '', 'project' => '', 'keterangan' => '', 'nilai_pph' => 1, 'nilai_setor' => 1, 'tanggal' => ''));
    }
}
if (($argv[1] ?? '') === '--child') {
    $skenario = json_decode(base64_decode($argv[2]), true);
    require dirname(__DIR__) . '/controllers/Penerimaan_pph_23.php';
    $c = (new ReflectionClass('Penerimaan_pph_23'))->newInstanceWithoutConstructor();
    $c->auth = new FakeAuth; $c->input = new FakeInput; $c->load = new FakeLoad; $c->module_audit_recorder = new FakeRecorder; $c->Penerimaan_pph_23_model = new FakeModel;
    try { $c->export_excel(); } catch (RuntimeException $e) { echo 'EXCEPTION'; }
    exit;
}
require APPPATH . 'libraries/Xlsx_export.php';
$n = 0;
function ok($c, $m) { global $n; if (!$c) throw new RuntimeException($m); $n++; }
function unduh(array $post, array $opsi = array()) {
    $audit = tempnam(sys_get_temp_dir(), 'aud'); $out = tempnam(sys_get_temp_dir(), 'exp');
    $arg = base64_encode(json_encode(array('post' => $post, 'audit' => $audit) + $opsi));
    $p = proc_open(array(PHP_BINARY, __FILE__, '--child', $arg), array(1 => array('file', $out, 'w'), 2 => STDERR), $pipes);
    proc_close($p);
    $hasil = array('isi' => file_get_contents($out), 'audit' => array_map(function ($l) { return json_decode($l, true); }, file($audit, FILE_IGNORE_NEW_LINES)));
    if (substr($hasil['isi'], 0, 2) === 'PK') $hasil['buku'] = PHPExcel_IOFactory::createReader('Excel2007')->load($out);
    unlink($audit); unlink($out);
    return $hasil;
}
$post = array('dipotong' => '1,2,3,4,999', 'tidak' => '4,1', 'diterima' => '3,1', 'history' => '00001/PNR-PPH-23/II/26', 'filter' => 'Company: Semua | Bulan: Semua Bulan | Tahun: 2026', 'status' => 'Semua Status');
$h = unduh($post);
ok(isset($h['buku']), 'file xlsx valid: ' . substr($h['isi'], 0, 200));
ok($h['audit'] === array(array(1, array('row_count' => 6, 'outcome' => 'exported'))), 'tepat satu audit: ' . json_encode($h['audit']));
$b = $h['buku'];
ok($b->getSheetNames() === array('PPh Dipotong', 'PPh Tidak Dipotong', 'Bukti Potong Diterima', 'History Lama') && $b->getActiveSheetIndex() === 0, 'empat sheet terpisah');
$sel = function ($s, $a) use ($b) { return $b->getSheet($s)->getCell($a); };
ok($sel(0, 'A2')->getValue() === $post['filter'] . ' | Status: Semua Status (periode: Tanggal Penerimaan)' && $sel(2, 'A2')->getValue() === $post['filter'] . ' (periode: Tanggal Bukti Potong)', 'filter tertulis, status hanya di sheet PPh');
ok($b->getSheet(0)->rangeToArray('A4:M4', null, false, false)[0] === array('No', 'No. Invoice', 'Tanggal Invoice', 'Customer', 'Company', 'No. Penerimaan', 'Tanggal Penerimaan', 'Jenis PPh', 'Nominal PPh', 'Status', 'Umur (hari)', 'Keterangan', 'No. Bukti Potong')
    && $b->getSheet(1)->rangeToArray('A4:M4') === $b->getSheet(0)->rangeToArray('A4:M4'), 'kolom sheet PPh');
ok($sel(0, 'D5')->getValue() === '=HYPERLINK("x")' && $sel(0, 'D5')->getDataType() === 's' && $sel(3, 'F5')->getDataType() === 's', 'teks berawalan = atau + bukan rumus');
ok($sel(0, 'I5')->getValue() == 100000.5 && $sel(0, 'I5')->getFormattedValue() === '100,000.50' && $sel(0, 'A5')->getFormattedValue() === '1' && $sel(0, 'K5')->getFormattedValue() === '57', 'nominal dua desimal, nomor dan umur bulat');
ok($sel(0, 'C5')->getDataType() === 'n' && $sel(0, 'C5')->getFormattedValue() === '01-Oct-2026' && $sel(0, 'G5')->getFormattedValue() === '03-Nov-2026', 'tanggal Excel');
ok($sel(0, 'J5')->getValue() === 'Menunggu Bukti Potong' && $sel(0, 'L5')->getValue() === 'Draft' && $sel(0, 'M5')->getValue() === '-', 'menunggu dengan draft');
ok($sel(0, 'I6')->getValue() === '-' && $sel(0, 'C6')->getValue() === '-' && $sel(0, 'K6')->getValue() === null && $sel(0, 'L6')->getValue() === 'Tidak ditagih', 'closed: alasan, tanpa umur, nominal dan tanggal kosong = -');
ok($sel(0, 'H7')->getValue() === 'PPh Final 0,5%' && $sel(0, 'M7')->getValue() === '0012345' && $sel(0, 'L7')->getValue() === 'Dikembalikan KPPH/2026/12/0001', 'selesai: nol di depan nomor tetap ada');
ok($sel(0, 'A8')->getValue() === 'Total' && $sel(0, 'I8')->getValue() == 150000.5 && $sel(0, 'A9')->getValue() === null, 'total; id tab lain dan id tak dikenal diabaikan');
ok($sel(1, 'L5')->getValue() === 'KPPH/2026/12/0001 (Di Request Payment)' && $sel(1, 'I5')->getValue() == 7 && $sel(1, 'A6')->getValue() === 'Total', 'sheet tidak dipotong');
ok($sel(2, 'B5')->getValue() === '0012345' && $sel(2, 'F5')->getValue() === '0123456789012345' && $sel(2, 'J6')->getValue() == 50000 && $sel(2, 'D5')->getFormattedValue() === '20-Nov-2026', 'sheet diterima');
ok($sel(3, 'G5')->getValue() == 2000 && $sel(3, 'H6')->getValue() == 1500 && $sel(3, 'I5')->getFormattedValue() === '10-Feb-2026' && $sel(3, 'A7')->getValue() === null, 'sheet history');

$h = unduh(array('dipotong' => '', 'tidak' => '', 'diterima' => '', 'history' => '') + $post);
ok($h['buku']->getSheetCount() === 4 && $h['buku']->getSheet(3)->getCell('B4')->getValue() === 'No. Invoice' && $h['buku']->getSheet(3)->getCell('A5')->getValue() === null, 'tanpa data: judul kolom saja');
foreach (array(array('dipotong' => array('1')), array('history' => null), array('filter' => null)) as $rusak) {
    $h = unduh($rusak + $post);
    ok(strpos($h['isi'], 'ERROR 400') === 0 && count($h['audit']) === 1 && $h['audit'][0][0] === 0 && $h['audit'][0][1]['reason'] === 'invalid_input', 'input tidak valid ditolak');
}
$h = unduh($post, array('deny' => true));
ok($h['isi'] === 'DITOLAK Penerimaan_PPH_23.View' && count($h['audit']) === 1 && $h['audit'][0][1]['reason'] === 'permission_denied', 'tanpa izin View');
$h = unduh($post, array('gagal' => true));
ok($h['isi'] === 'EXCEPTION' && count($h['audit']) === 1 && $h['audit'][0][1]['reason'] === 'query_failed', 'query gagal tercatat');
echo 'PASS Export Bukti Potong PPh: ' . $n . " checks\n";
