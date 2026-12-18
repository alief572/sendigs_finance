<?php
// Aturan, controller, dan view Bukti Potong PPh. Model dan upload tiruan; tanpa DB.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
define('APPPATH', dirname(__DIR__, 3) . '/');
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function has_permission($p) { return empty($GLOBALS['deny'][$p]); }
function base_url($p = '') { return '/' . $p; }
function site_url($p = '') { return '/' . $p; }
function show_error($m, $c = 500) { $GLOBALS['error'] = $c; }
function show_404() { $GLOBALS['error'] = 404; }
define('FCPATH', sys_get_temp_dir() . '/bp_fcpath_' . getmypid() . '/');
#[\AllowDynamicProperties]
class Admin_Controller {}
#[\AllowDynamicProperties]
class BF_Model {}
class Denied extends RuntimeException {}
require dirname(__DIR__) . '/controllers/Penerimaan_pph_23.php';
require dirname(__DIR__) . '/models/Penerimaan_pph_23_model.php';
$n = 0;
function ok($c, $m) { global $n; if (!$c) { throw new RuntimeException($m); } $n++; }
function ditolak(callable $f) { try { $f(); } catch (InvalidArgumentException $e) { return $e->getMessage(); } return false; }

// ---- Klasifikasi dan nominal
$legacy = array('pph23_dipotong' => 'Y', 'pph23' => '300000.00', 'consulting_version' => 0, 'tax_treatment' => null, 'tipe_invoice' => '0', 'receipts' => 1,
    'total_nominal_jurnal' => '15000000', 'pph_jurnal' => '300000', 'total_akhir_jurnal' => '16650000', 'penerimaan' => '16350000', 'sts_pph_23' => 0);
$c = Pph_bukti_potong::classify($legacy);
ok($c['tab'] === 'dipotong' && $c['status'] === 'menunggu' && $c['nilai'] === 30000000 && $c['jenis'] === '23' && $c['bisa_bukti'] && !$c['bisa_close'], 'potong: menunggu bukti potong');
ok(Pph_bukti_potong::classify(array('bupot_id' => 1) + $legacy)['status'] === 'selesai', 'sudah ada bukti potong: selesai');
ok(Pph_bukti_potong::classify(array('ada_setor_lama' => 1) + $legacy) === null && Pph_bukti_potong::classify(array('sts_pph_23' => 1) + $legacy) === null, 'sudah di menu lama: hanya History');
ok(Pph_bukti_potong::classify(array('pph23_dipotong' => '') + $legacy) === null, 'tanpa pilihan: tidak tampil');
$tidak = array('pph23_dipotong' => 'N', 'pph23' => '0') + $legacy;
$c = Pph_bukti_potong::classify($tidak);
ok($c['tab'] === 'tidak' && $c['status'] === 'belum' && $c['nilai'] === 30000000 && $c['bisa_close'] && !$c['bisa_bukti'], 'tidak potong: belum diproses, hanya Close');
ok(Pph_bukti_potong::classify(array('tindak_status' => 'closed') + $tidak)['status'] === 'closed', 'closed');
ok(Pph_bukti_potong::amount(array('pph_jurnal' => 0, 'tipe_invoice' => '1') + $tidak) === 7500000, 'invoice 0,5% lama');
ok(Pph_bukti_potong::classify(array('tipe_invoice' => '1') + $tidak)['jenis'] === 'final', 'tipe 1 lama = PPh Final, tetap tampil');
ok(Pph_bukti_potong::amount(array('receipts' => 2, 'penerimaan' => '8325000') + $tidak) === 15000000, 'cicilan lama: proporsi');
$tanpa = array('pph23' => '0', 'receipts' => 2, 'penerimaan' => null, 'total_akhir_jurnal' => null) + $legacy;
$c = Pph_bukti_potong::classify($tanpa);
ok($c['nilai'] === null && !$c['bisa_bukti'] && $c['bisa_close'], 'nominal tidak bisa dihitung: hanya Close');

function v3($choice, $reduction, $sisa, $treatment = 'PKP', $pph = '0') {
    return array('pph23_dipotong' => $choice, 'pph23' => $pph, 'consulting_version' => 3, 'tipe_invoice' => '0', 'sts_pph_23' => 0,
        'consulting_snapshot' => json_encode(array('tax_treatment' => $treatment, 'sales' => 1000000000, 'pph_limit' => 20000000, 'reduction' => $reduction, 'sisa' => $sisa)));
}
$awal = Penerimaan_calculation::tax_calc(1000000000, 'PKP')['piutang'];
ok(Pph_bukti_potong::amount(v3('N', $awal, 0)) === 20000000, 'versi baru tidak potong lunas: batas penuh');
$a = intdiv($awal, 3);
$tiga = Pph_bukti_potong::amount(v3('N', $a, $awal - $a)) + Pph_bukti_potong::amount(v3('N', $a, $awal - 2 * $a)) + Pph_bukti_potong::amount(v3('N', $awal - 2 * $a, 0));
ok($tiga === 20000000, 'tiga cicilan berjumlah tepat batas PPh');
ok(Pph_bukti_potong::classify(v3('N', 100, 0, 'UMKM')) === null, 'UMKM tidak potong tidak tampil');
ok(Pph_bukti_potong::classify(v3('Y', $awal, 0, 'UMKM', '50000'))['jenis'] === 'final', 'UMKM potong tampil sebagai PPh Final');
ok(Pph_bukti_potong::classify(v3('Y', $awal, 0, 'PKP', '0')) === null, 'versi baru potong tanpa PPh tidak tampil');
ok(Pph_bukti_potong::classify(v3('N', 100, 0, 'DEP')) === null, 'kwitansi deposit tidak tampil');
ok(Pph_bukti_potong::age_days('2026-10-15 10:00:00', '2026-11-27') === 43, 'umur hari');

// ---- Validasi
$isi = array('no_bukti_potong' => ' 2600 ', 'tanggal' => '2026-11-26', 'npwp' => '01.2', 'nilai' => '300,000.00');
$tanpaNpwp = Pph_bukti_potong::validate_bukti(array('npwp' => ' ') + $isi, 30000000);
ok($tanpaNpwp['npwp'] === '', 'NPWP opsional, kosong disimpan string kosong');
ok(Pph_bukti_potong::validate_bukti($isi, 30000000) === array('no_bukti_potong' => '2600', 'tanggal' => '2026-11-26', 'npwp' => '01.2', 'nilai_pph' => '300000.00'), 'isian valid');
ok(strpos(ditolak(function () use ($isi) { Pph_bukti_potong::validate_bukti(array('nilai' => '299999') + $isi, 30000000); }), 'harus sama') !== false, 'nilai beda ditolak');
foreach (array(array('no_bukti_potong' => ' '), array('tanggal' => '2026-02-30'), array('nilai' => '-1'), array('nilai' => array('1')), array('npwp' => str_repeat('1', 61))) as $bad) {
    ok(ditolak(function () use ($isi, $bad) { Pph_bukti_potong::validate_bukti($bad + $isi, 30000000); }) !== false, 'ditolak: ' . substr(json_encode($bad), 0, 40));
}
ok(ditolak(function () { Pph_bukti_potong::validate_alasan('  '); }) !== false, 'alasan wajib');

// ---- Controller
class FakeAuth { function restrict($p) { if (!has_permission($p)) throw new Denied($p); } function user_id() { return 7; } function user_name() { return 'tester'; } }
class FakeInput { public $v = array(); function post($k) { return $this->v[$k] ?? null; } }
class FakeLoad { public $viewed; function library($n) {} function view($v, $d = array()) { $this->viewed = $v; } }
class FakeUpload {
    public $fail = false, $failAt = 0, $cfg, $seen = array();
    function initialize($c) { $this->cfg = $c; }
    function do_upload($f) { $this->seen[] = isset($_FILES[$f]) ? $_FILES[$f]['name'] : null; return !$this->fail && count($this->seen) !== $this->failAt; }
    function data() { $n = count($this->seen); return array('file_name' => $n === 1 ? 'abc.pdf' : 'abc' . $n . '.png'); }
}
function files_input(array $names) {
    $f = array('name' => $names, 'type' => array(), 'tmp_name' => array(), 'error' => array(), 'size' => array());
    foreach ($names as $i => $n) { $f['type'][$i] = 'application/pdf'; $f['tmp_name'][$i] = '/tmp/' . $i; $f['error'][$i] = 0; $f['size'][$i] = 10; }
    return $f;
}
class FakeModel {
    public $row, $writes = array(), $dipakai = false, $gagal = false;
    function get_rows($today, $id = null) { return $this->row ? array($this->row) : array(); }
    function number_used_by_other($n, $c) { return $this->dipakai; }
    public $berkas = null, $berkasArgs = null;
    function berkas($jenis, $id) { $this->berkasArgs = array($jenis, $id); return $this->berkas; }
    function save_bukti($row, $data, $user) {
        if ($this->dipakai) throw new InvalidArgumentException('No. Bukti Potong sudah dipakai customer lain.');
        if ($this->gagal) throw new RuntimeException('Data gagal disimpan.');
        $this->writes[] = $data; return 'BPT/2026/11/0001';
    }
    function save_draft($row, $data, $user) { if ($this->gagal) throw new RuntimeException('Data gagal disimpan.'); $this->writes[] = $data; return true; }
    public $ada = true, $multi = true;
    function multi_file_installed() { return $this->multi; }
    function refund_installed() { return $this->ada; }
    function owner_company($row) { return array('id_company' => '7', 'nm_company' => 'STM'); }
    function save_refund($row, $data, $user) { if ($this->gagal) throw new RuntimeException('Data gagal disimpan.'); $this->writes[] = $data; return 'KPPH/2026/11/0001'; }
    function close_row($id, $alasan, $user) { if ($this->gagal) throw new RuntimeException('Data gagal disimpan.'); $this->writes[] = $alasan; return true; }
}
$baris = array('id' => 5, 'id_inv' => 'INV', 'id_customer' => 'C1', 'nilai' => 30000000, 'bisa_bukti' => true, 'bisa_close' => false, 'bupot' => null);
function jalankan($method, array $set = array(), array $post = array()) {
    global $baris, $isi;
    $c = (new ReflectionClass('Penerimaan_pph_23'))->newInstanceWithoutConstructor();
    $c->auth = new FakeAuth; $c->input = new FakeInput; $c->load = new FakeLoad; $c->upload = new FakeUpload; $c->Penerimaan_pph_23_model = new FakeModel;
    $c->Penerimaan_pph_23_model->row = array_key_exists('row', $set) ? $set['row'] : $baris;
    $c->Penerimaan_pph_23_model->dipakai = !empty($set['dipakai']);
    $c->Penerimaan_pph_23_model->gagal = !empty($set['gagal']);
    $c->upload->fail = !empty($set['upload']);
    $c->upload->failAt = $set['failAt'] ?? 0;
    $c->Penerimaan_pph_23_model->multi = $set['multi'] ?? true;
    $_FILES = array('file' => files_input($set['files'] ?? array('a.pdf')));
    $c->input->v = $post + array('id' => '5', 'alasan' => 'bukan pemotong') + $isi;
    ob_start(); $c->$method(); $out = json_decode(ob_get_clean(), true);
    return array($c, $out);
}
list($c, $r) = jalankan('save_bukti');
ok($r['status'] === 1 && $c->Penerimaan_pph_23_model->writes[0]['file'] === 'abc.pdf' && $c->upload->cfg['allowed_types'] === 'pdf|jpg|jpeg|png' && !isset($c->Penerimaan_pph_23_model->writes[0]['file_lain']), 'simpan bukti potong');

// ---- Banyak file
list($c, $r) = jalankan('save_bukti', array('files' => array('a.pdf', 'b.png', 'c.png')));
$w = $c->Penerimaan_pph_23_model->writes[0] ?? array();
ok($r['status'] === 1 && $c->upload->seen === array('a.pdf', 'b.png', 'c.png') && $w['file'] === 'abc.pdf' && $w['file_lain'] === '["abc2.png","abc3.png"]', 'multi file: pertama di file, sisanya di file_lain');
// berkas yang sudah terunggah dihapus bila file berikutnya atau penyimpanan gagal
$asal = getcwd(); @mkdir(FCPATH . 'uploads/pph_bukti_potong', 0777, true); chdir(FCPATH);
foreach (array('upload ke-2 gagal' => array('failAt' => 2), 'simpan gagal' => array('gagal' => true)) as $label => $set) {
    foreach (array('abc.pdf', 'abc2.png') as $nama) file_put_contents('uploads/pph_bukti_potong/' . $nama, 'x');
    list($c, $r) = jalankan('save_bukti', $set + array('files' => array('a.pdf', 'b.png')));
    ok($r['status'] === 0 && !$c->Penerimaan_pph_23_model->writes && !is_file('uploads/pph_bukti_potong/abc.pdf'), 'multi file: ' . $label . ', unggahan dibersihkan');
    ok(is_file('uploads/pph_bukti_potong/abc2.png') === ($label === 'upload ke-2 gagal'), 'multi file: ' . $label . ', hanya file yang terunggah yang dihapus');
    if (is_file('uploads/pph_bukti_potong/abc2.png')) unlink('uploads/pph_bukti_potong/abc2.png');
}
chdir($asal); rmdir(FCPATH . 'uploads/pph_bukti_potong'); rmdir(FCPATH . 'uploads');
list($c, $r) = jalankan('save_bukti', array('files' => array_fill(0, 11, 'a.pdf')));
ok($r['status'] === 0 && !$c->upload->seen && strpos($r['msg'], 'Maksimal 10') !== false, 'multi file: lebih dari 10 ditolak sebelum unggah');
list($c, $r) = jalankan('save_bukti', array('multi' => false, 'files' => array('a.pdf', 'b.png')));
ok($r['status'] === 0 && !$c->upload->seen && strpos($r['msg'], '005') !== false, 'multi file: tanpa migrasi ditolak');
list($c, $r) = jalankan('save_bukti', array('multi' => false));
ok($r['status'] === 1, 'satu file tetap bisa tanpa migrasi');
// ---- Draft: tanpa isian wajib, file lama dipertahankan/dibuang, file asing ditolak
$kosongPost = array('no_bukti_potong' => '', 'tanggal' => '', 'npwp' => '', 'nilai' => '');
list($c, $r) = jalankan('save_draft', array('files' => array('')), $kosongPost);
ok($r['status'] === 1 && !$c->upload->seen && $c->Penerimaan_pph_23_model->writes[0] === array('no_bukti_potong' => '', 'tanggal' => null, 'npwp' => '', 'nilai' => '', 'files' => array()), 'draft kosong tanpa file tersimpan');
$punyaDraft = array('draft' => array('files' => array('k1.pdf', 'k2.png'))) + $baris;
@mkdir(FCPATH . 'uploads/pph_bukti_potong', 0777, true); chdir(FCPATH);
foreach (array('k1.pdf', 'k2.png', 'abc.pdf') as $nama) file_put_contents('uploads/pph_bukti_potong/' . $nama, 'x');
list($c, $r) = jalankan('save_draft', array('row' => $punyaDraft), array('keep_files' => array('k1.pdf')));
ok($r['status'] === 1 && $c->Penerimaan_pph_23_model->writes[0]['files'] === array('k1.pdf', 'abc.pdf') && is_file('uploads/pph_bukti_potong/k1.pdf') && !is_file('uploads/pph_bukti_potong/k2.png'), 'draft: file dipertahankan + baru, yang dibuang terhapus dari disk');
foreach (array('k1.pdf', 'abc.pdf') as $nama) @unlink('uploads/pph_bukti_potong/' . $nama);
file_put_contents('uploads/pph_bukti_potong/k2.png', 'x');
list($c, $r) = jalankan('save_draft', array('row' => $punyaDraft, 'gagal' => true), array('keep_files' => array('k1.pdf')));
ok($r['status'] === 0 && is_file('uploads/pph_bukti_potong/k2.png') && !is_file('uploads/pph_bukti_potong/abc.pdf'), 'draft gagal simpan: file draft lama utuh, unggahan baru dibersihkan');
unlink('uploads/pph_bukti_potong/k2.png');
chdir($asal); rmdir(FCPATH . 'uploads/pph_bukti_potong'); rmdir(FCPATH . 'uploads');
list($c, $r) = jalankan('save_draft', array('row' => $punyaDraft), array('keep_files' => array('orang-lain.pdf')));
ok($r['status'] === 0 && !$c->Penerimaan_pph_23_model->writes, 'draft: nama file bukan milik draft ditolak');
list($c, $r) = jalankan('save_draft', array('files' => array_fill(0, 10, 'a.pdf')), array('keep_files' => array('k1.pdf')) );
ok($r['status'] === 0, 'draft: tanpa draft di baris, keep_files ditolak');
list($c, $r) = jalankan('save_draft', array('row' => array('bisa_bukti' => false) + $baris));
ok($r['status'] === 0 && !$c->Penerimaan_pph_23_model->writes, 'draft ditolak untuk baris yang tidak menunggu bukti');
list($c, $r) = jalankan('save_bukti', array('row' => $punyaDraft, 'files' => array('')), array('keep_files' => array('k1.pdf')));
$w = $c->Penerimaan_pph_23_model->writes[0] ?? array();
ok($r['status'] === 1 && !$c->upload->seen && $w['file'] === 'k1.pdf' && !isset($w['file_lain']), 'Proses dengan file draft saja tanpa unggahan baru');
list($c, $r) = jalankan('save_bukti', array('row' => $punyaDraft, 'files' => array('a.pdf', 'b.png')), array('keep_files' => array('k1.pdf', 'k2.png')));
$w = $c->Penerimaan_pph_23_model->writes[0] ?? array();
ok($r['status'] === 1 && $w['file'] === 'k1.pdf' && $w['file_lain'] === '["k2.png","abc.pdf","abc2.png"]', 'Proses: file draft di depan, file baru sesudahnya');
list($c, $r) = jalankan('save_bukti', array('files' => array('')));
ok($r['status'] === 0 && strpos($r['msg'], 'wajib') !== false && !$c->Penerimaan_pph_23_model->writes, 'Proses tanpa file apa pun tetap ditolak');
$_FILES = array();
foreach (array(array('row' => null), array('row' => array('bisa_bukti' => false) + $baris), array('dipakai' => true), array('upload' => true), array('gagal' => true)) as $set) {
    list($c, $r) = jalankan('save_bukti', $set);
    ok($r['status'] === 0 && !$c->Penerimaan_pph_23_model->writes, 'ditolak: ' . implode(',', array_keys($set)));
}
list($c, $r) = jalankan('save_bukti', array(), array('id' => '1 OR 1=1'));
ok($r['status'] === 0, 'id tidak valid');
list($c, $r) = jalankan('close_pph', array('row' => array('bisa_close' => true) + $baris));
ok($r['status'] === 1 && $c->Penerimaan_pph_23_model->writes === array('bukan pemotong'), 'close');
foreach (array(array(), array('row' => array('bisa_close' => true) + $baris, 'gagal' => true)) as $set) {
    list($c, $r) = jalankan('close_pph', $set);
    ok($r['status'] === 0, 'close ditolak');
}
foreach (array('save_bukti' => 'Penerimaan_PPH_23.Add', 'save_draft' => 'Penerimaan_PPH_23.Add', 'close_pph' => 'Penerimaan_PPH_23.Manage') as $method => $perm) {
    $GLOBALS['deny'] = array($perm => true);
    try { jalankan($method); ok(false, 'tanpa izin harus ditolak'); } catch (Denied $e) { ob_end_clean(); ok(true, 'izin ' . $perm); }
    $GLOBALS['deny'] = array();
}
$c = (new ReflectionClass('Penerimaan_pph_23'))->newInstanceWithoutConstructor();
$c->auth = new FakeAuth; $c->load = new FakeLoad; $c->Penerimaan_pph_23_model = new FakeModel; $c->Penerimaan_pph_23_model->row = $baris;
$c->cetak('5'); ok($GLOBALS['error'] === 404 && $c->load->viewed === null, 'cetak tanpa bukti potong: 404');
$c->Penerimaan_pph_23_model->row = array('bupot' => array('file' => 'a.pdf')) + $baris;
$c->cetak('5'); ok($c->load->viewed === 'cetak', 'cetak record');

// ---- Berkas upload: hanya lewat controller (folder diblokir di .htaccess)
class FakeOutput {
    public $type, $headers = array(), $body;
    function set_content_type($t) { $this->type = $t; return $this; }
    function set_header($h) { $this->headers[] = $h; return $this; }
    function set_output($b) { $this->body = $b; return $this; }
}
foreach (array('pph_bukti_potong' => 'a.pdf', 'pph_pengembalian' => 's.png', 'penerimaan_pph_23' => 'l.pdf') as $dir => $name) {
    @mkdir(FCPATH . 'uploads/' . $dir, 0777, true);
    file_put_contents(FCPATH . 'uploads/' . $dir . '/' . $name, 'ISI-' . $name);
}
file_put_contents(FCPATH . 'uploads/pph_bukti_potong/x.php', '<?php');
function berkas($jenis, $id, $found, array $deny = array()) {
    $c = (new ReflectionClass('Penerimaan_pph_23'))->newInstanceWithoutConstructor();
    $c->auth = new FakeAuth; $c->load = new FakeLoad; $c->output = new FakeOutput; $c->Penerimaan_pph_23_model = new FakeModel;
    $c->Penerimaan_pph_23_model->berkas = $found;
    $GLOBALS['error'] = null; $GLOBALS['deny'] = $deny;
    try { $c->berkas($jenis, $id); $denied = false; } catch (Denied $e) { $denied = true; }
    $GLOBALS['deny'] = array();
    return array($c, $denied);
}
$semua = array('Penerimaan_PPH_23.View' => true, 'Request_Payment.View' => true, 'Approval_Request_Payment.View' => true, 'Record_Request_Payment.View' => true);
list($c, $denied) = berkas('bupot', '5', array('dir' => 'uploads/pph_bukti_potong/', 'name' => 'a.pdf'));
$h = implode('|', $c->output->headers);
ok(!$denied && $c->output->body === 'ISI-a.pdf' && $c->output->type === 'application/pdf' && strpos($h, 'nosniff') !== false && strpos($h, 'no-store') !== false && strpos($h, 'inline; filename="a.pdf"') !== false && $GLOBALS['error'] === null, 'berkas: bukti potong dikirim dengan header aman');
ok($c->Penerimaan_pph_23_model->berkasArgs === array('bupot', '5'), 'berkas: jenis dan id diteruskan ke model');
list($c) = berkas('lama', '00001~PNR-PPH-23~II~26', array('dir' => 'uploads/penerimaan_pph_23/', 'name' => 'l.pdf'));
ok($c->Penerimaan_pph_23_model->berkasArgs === array('lama', '00001/PNR-PPH-23/II/26') && $c->output->body === 'ISI-l.pdf', 'berkas: "~" di URL kembali menjadi "/" pada id lama');
list($c) = berkas('surat', '5', array('dir' => 'uploads/pph_pengembalian/', 'name' => 's.png'));
ok($c->output->type === 'image/png' && $c->output->body === 'ISI-s.png', 'berkas: surat gambar');
// izin: surat boleh lewat Request Payment, Approval, atau Record; jenis lain hanya izin PPh
$surat = array('dir' => 'uploads/pph_pengembalian/', 'name' => 's.png');
foreach (array('Request_Payment.View', 'Approval_Request_Payment.View', 'Record_Request_Payment.View') as $boleh) {
    $deny = $semua; unset($deny[$boleh]);
    list($c, $denied) = berkas('surat', '5', $surat, $deny);
    ok(!$denied && $c->output->body === 'ISI-s.png', 'berkas surat: izin ' . $boleh . ' cukup');
}
list($c, $denied) = berkas('surat', '5', $surat, $semua);
ok($denied && $c->output->body === null, 'berkas surat: tanpa satu pun izin ditolak');
foreach (array('bupot' => array('dir' => 'uploads/pph_bukti_potong/', 'name' => 'a.pdf'), 'lama' => array('dir' => 'uploads/penerimaan_pph_23/', 'name' => 'l.pdf')) as $jenis => $f) {
    $deny = $semua; unset($deny['Request_Payment.View'], $deny['Approval_Request_Payment.View'], $deny['Record_Request_Payment.View']);
    list($c, $denied) = berkas($jenis, '5', $f, $deny);
    ok($denied && $c->output->body === null && $c->Penerimaan_pph_23_model->berkasArgs === null, 'berkas ' . $jenis . ': izin Request Payment tidak cukup, model tidak dipanggil');
}
$deny = $semua; unset($deny['Penerimaan_PPH_23.View']);
list($c, $denied) = berkas('bupot', '5', array('dir' => 'uploads/pph_bukti_potong/', 'name' => 'a.pdf'), $deny);
ok(!$denied && $c->output->body === 'ISI-a.pdf', 'berkas: izin View PPh cukup untuk bukti potong');
// 404: tidak tercatat, nama berbahaya, ekstensi tidak diizinkan, file hilang, jenis/id tidak valid
foreach (array(
    'tidak tercatat' => array('bupot', '5', null),
    'path traversal' => array('bupot', '5', array('dir' => 'uploads/pph_bukti_potong/', 'name' => '../pph_pengembalian/s.png')),
    'ekstensi php' => array('bupot', '5', array('dir' => 'uploads/pph_bukti_potong/', 'name' => 'x.php')),
    'file hilang' => array('bupot', '5', array('dir' => 'uploads/pph_bukti_potong/', 'name' => 'tidak-ada.pdf')),
    'nama kosong' => array('bupot', '5', array('dir' => 'uploads/pph_bukti_potong/', 'name' => '')),
) as $label => $x) {
    list($c) = berkas($x[0], $x[1], $x[2]);
    ok($GLOBALS['error'] === 404 && $c->output->body === null, 'berkas 404: ' . $label);
}
foreach (array(array('bupot', "5' OR '1'='1"), array('bupot', '../../etc/passwd'), array('bupot', ''), array('bupot', str_repeat('1', 101)), array(array('x'), '5')) as $bad) {
    list($c) = berkas($bad[0], $bad[1], array('dir' => 'uploads/pph_bukti_potong/', 'name' => 'a.pdf'));
    ok($GLOBALS['error'] === 404 && $c->output->body === null && $c->Penerimaan_pph_23_model->berkasArgs === null, 'berkas: input tidak valid tidak sampai ke model: ' . substr(json_encode($bad), 0, 30));
}

// ---- Tahap 2: pengembalian ke client
$c = Pph_bukti_potong::classify($tidak);
ok($c['bisa_refund'], 'tidak potong belum diproses bisa diajukan');
ok(!Pph_bukti_potong::classify($legacy)['bisa_refund'] && !Pph_bukti_potong::classify(array('tindak_status' => 'closed') + $tidak)['bisa_refund'], 'potong / closed tidak bisa diajukan');
$ajukan = array('kpph_no' => 'KPPH/2026/11/0001', 'kpph_nominal' => '250000.00', 'rp_status' => '1') + $tidak;
$c = Pph_bukti_potong::classify($ajukan);
ok($c['tab'] === 'tidak' && $c['status'] === 'proses' && $c['nilai'] === 25000000 && !$c['bisa_close'] && !$c['bisa_refund'] && !$c['bisa_bukti'], 'diajukan: proses, terkunci, nominal dari dokumen');
ok(Pph_bukti_potong::refund_stage($ajukan) === 'Di Request Payment', 'tahap di Request Payment');
ok(Pph_bukti_potong::refund_stage(array('pgj_pending' => 'PGJ-1') + $ajukan) === 'Approval PGJ-1', 'tahap approval');
ok(Pph_bukti_potong::refund_stage(array('pay_status' => '1') + $ajukan) === 'Menunggu Payment', 'tahap menunggu payment');
ok(Pph_bukti_potong::refund_stage(array('rp_status' => null) + $ajukan) === 'Perlu dicek di Request Payment', 'dokumen hilang dari Request Payment');
$c = Pph_bukti_potong::classify(array('pay_status' => '2') + $ajukan);
ok($c['tab'] === 'dipotong' && $c['status'] === 'menunggu' && $c['bisa_bukti'], 'sudah dibayar: pindah ke Dipotong, menunggu bukti potong');
ok(Pph_bukti_potong::classify(array('pay_status' => '2', 'bupot_id' => 1) + $ajukan)['status'] === 'selesai', 'dibayar + bukti potong: selesai');
$rf = array('tanggal' => '2026-11-27', 'bank' => 'BCA', 'no_rekening' => '5260123456', 'nama_rekening' => 'PT A', 'keterangan' => 'Pengembalian');
ok(Pph_bukti_potong::validate_refund($rf, 80000000)['nominal'] === '800000.00', 'pengajuan valid');
foreach (array(array('no_rekening' => '12ab'), array('bank' => ''), array('keterangan' => str_repeat('a', 151)), array('tanggal' => 'x')) as $bad) {
    ok(ditolak(function () use ($rf, $bad) { Pph_bukti_potong::validate_refund($bad + $rf, 80000000); }) !== false, 'pengajuan ditolak: ' . substr(json_encode($bad), 0, 40));
}
ok(ditolak(function () use ($rf) { Pph_bukti_potong::validate_refund($rf, 0); }) !== false, 'nominal nol ditolak');
$bisa = array('bisa_refund' => true, 'jenis' => 'final') + $baris;
list($c, $r) = jalankan('process_refund', array('row' => $bisa), $rf);
$w = $c->Penerimaan_pph_23_model->writes[0];
ok($r['status'] === 1 && $w['coa_pph'] === '1106-01-05' && $w['id_company'] === '7' && $w['surat'] === 'abc.pdf' && $w['nominal'] === '300000.00', 'ajukan pengembalian: nominal dan COA dari server');
foreach (array(array('row' => array('bisa_refund' => false) + $bisa), array('row' => $bisa, 'upload' => true), array('row' => $bisa, 'gagal' => true)) as $set) {
    list($c, $r) = jalankan('process_refund', $set, $rf);
    ok($r['status'] === 0 && !$c->Penerimaan_pph_23_model->writes, 'pengajuan ditolak');
}
$GLOBALS['deny'] = array('Penerimaan_PPH_23.Add' => true);
try { jalankan('process_refund', array('row' => $bisa), $rf); ok(false, 'tanpa izin'); } catch (Denied $e) { ob_end_clean(); ok(true, 'izin pengajuan'); }
$GLOBALS['deny'] = array();

// ---- Transaksi pengajuan (model asli, DB perekam)
class TxDb {
    public $calls = array(), $inserts = array(), $fail = '';
    function trans_begin() { $this->calls[] = 'begin'; return true; }
    function trans_status() { return true; }
    function trans_commit() { $this->calls[] = 'commit'; return $this->fail !== 'commit'; }
    function trans_rollback() { $this->calls[] = 'rollback'; return true; }
    function query($sql, $b = array()) { return new TxResult(array(array('no_dokumen' => 'KPPH/2026/11/0007'))); }
    function insert($t, $d) { $this->inserts[$t] = $d; return $this->fail !== $t; }
}
class TxResult { private $r; function __construct($r) { $this->r = $r; } function result_array() { return $this->r; } }
// guard() membaca baris sebenarnya; di sini diganti pencatat. Perilaku aslinya diuji di Concurrency_test.php (SQLite).
class TxModel extends Penerimaan_pph_23_model { public $guarded = array(); protected function guard($id, $flag, $nilai = null) { $this->guarded[] = array($id, $flag, $nilai); return array(); } }
function ajukan_tx($fail = '') {
    $m = (new ReflectionClass('TxModel'))->newInstanceWithoutConstructor();
    $m->db = new TxDb; $m->db->fail = $fail;
    $data = array('tanggal_request' => '2026-11-27', 'nominal' => '800000.00', 'bank' => 'BCA', 'no_rekening' => '1', 'nama_rekening' => 'PT A', 'keterangan' => 'K', 'surat' => 's.pdf', 'id_company' => '7', 'nm_company' => 'STM', 'coa_pph' => '1106-01-02');
    try { $no = $m->save_refund(array('id' => 5, 'id_inv' => 'I', 'id_customer' => 'C', 'customer' => 'PT A'), $data, 7); } catch (RuntimeException $e) { $no = false; }
    return array($m->db, $no, $m);
}
list($db, $no, $tx) = ajukan_tx();
ok($tx->guarded === array(array(5, 'bisa_refund', null)), 'pengajuan: status baris diperiksa ulang di dalam transaksi');
$rp = $db->inserts['request_payment'];
ok($no === 'KPPH/2026/11/0008' && $db->calls === array('begin', 'commit') && $rp['tipe'] === 'pengembalian_pph' && strlen($rp['tipe']) <= 20 && $rp['status'] === 1
    && $rp['jumlah'] === '800000.00' && $rp['accnumber'] === '1' && $rp['doc_file'] === 's.pdf' && $rp['no_doc'] === $no && !isset($db->inserts['tr_jurnal']), 'pengajuan: dua baris dalam satu transaksi, tanpa jurnal');
foreach (array('tr_pph_pengembalian', 'request_payment', 'commit') as $fail) {
    list($db, $no) = ajukan_tx($fail);
    ok($no === false && end($db->calls) === 'rollback', 'gagal ' . $fail . ': rollback');
}

// ---- View
$render = function ($file, array $data) { extract($data); ob_start(); include dirname(__DIR__) . '/views/' . $file . '.php'; return ob_get_clean(); };
$html = $render('index', array('installed' => true, 'rows' => array(array('customer' => '<script>x</script>')), 'history' => array(), 'can_add' => true, 'can_manage' => false));
ok(strpos($html, '<script>x') === false && strpos($html, 'PPh Tidak Dipotong') !== false, 'index: data di-escape');
$plain = str_replace('\/', '/', $html);
ok(strpos($plain, 'uploads/') === false && strpos($plain, '/penerimaan_pph_23/berkas/surat/') !== false && strpos($plain, '/penerimaan_pph_23/berkas/bupot/') !== false && strpos($plain, '/penerimaan_pph_23/berkas/lama/') !== false, 'index: tautan berkas lewat controller, bukan folder upload');
ok(strpos($render('index', array('installed' => false, 'rows' => array(), 'history' => array(), 'can_add' => false, 'can_manage' => false)), 'Jalankan migrasi') !== false, 'index: sebelum migrasi');
$row = array('id' => 5, 'customer' => '<b>PT</b>', 'company' => 'STM', 'no_invoice' => 'INV-1', 'jenis' => '23', 'penerimaan' => 'R1', 'tanggal' => '2026-11-20', 'dipotong' => true,
    'bupot' => array('no_record' => 'BPT/2026/11/0001', 'nomor' => '26', 'tanggal' => '2026-11-26', 'npwp' => '', 'nilai' => 30000000, 'file' => 'a.png'));
$html = $render('cetak', array('row' => $row, 'dicetak_oleh' => 'tester'));
ok(strpos($html, '300,000.00') !== false && strpos($html, '<b>PT</b>') === false && strpos($html, '<img src="/penerimaan_pph_23/berkas/bupot/5"') !== false && strpos($html, 'uploads/') === false, 'cetak: gambar ikut lewat controller berkas');
$multi = $row; $multi['bupot']['files'] = array('a.png', 'b.pdf', 'c.jpg');
$htmlMulti = $render('cetak', array('row' => $multi, 'dicetak_oleh' => 'tester'));
ok(strpos($htmlMulti, '<img src="/penerimaan_pph_23/berkas/bupot/5"') !== false && strpos($htmlMulti, 'data-url="/penerimaan_pph_23/berkas/bupot/5/1"') !== false
    && strpos($htmlMulti, '<img src="/penerimaan_pph_23/berkas/bupot/5/2"') !== false && strpos($htmlMulti, 'a.png, b.pdf, c.jpg') !== false && substr_count($htmlMulti, 'window.print()') === 1, 'cetak: semua lampiran, cetak sekali');
$row['bupot']['file'] = 'a.pdf';
$htmlPdf = str_replace('\/', '/', $render('cetak', array('row' => $row, 'dicetak_oleh' => 'tester'))); // json_encode menulis "\/"
ok(strpos($htmlPdf, 'pdfjs/pdf.min.js') !== false && strpos($htmlPdf, 'withCredentials: true') !== false && strpos($htmlPdf, '/penerimaan_pph_23/berkas/bupot/5') !== false && strpos($htmlPdf, 'uploads/') === false, 'cetak: PDF lewat pdf.js dengan cookie sesi');

$html = $render('index', array('installed' => true, 'refund_installed' => true, 'rows' => array(), 'history' => array(), 'can_add' => true, 'can_manage' => true));
ok(strpos($html, 'bp-form-refund') !== false && strpos($html, 'var REFUND = true') !== false, 'index: form pengembalian');

foreach (glob(FCPATH . 'uploads/*/*') as $f) { unlink($f); }
foreach (glob(FCPATH . 'uploads/*') as $d) { rmdir($d); }
rmdir(FCPATH . 'uploads'); rmdir(rtrim(FCPATH, '/'));
echo 'PASS Bukti Potong PPh: ' . $n . " checks\n";
