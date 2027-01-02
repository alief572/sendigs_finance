<?php
// Wajib ganti password: masa berlaku 3 bulan, aturan isi, halaman Ganti Password, penjaga Admin_Controller, dan form Users.
// Jalankan: php application/modules/users/tests/Password_expiry_test.php
require dirname(__DIR__, 2) . '/audit_trail/tests/phase14_harness.php';
class Front_Controller {}
function lang($k) { return $k; }
function is_php($v) { return version_compare(PHP_VERSION, $v, '>='); }
function validation_errors() { return implode(' ', $GLOBALS['ci']->form_validation->error_array()); }
function form_open($u) { return '<form method="post" action="/' . $u . '">'; }
function form_close() { return '</form>'; }
function tgl_indo($t) { return "[$t]"; }
require BASEPATH . 'libraries/Form_validation.php';
require dirname(__DIR__, 3) . '/libraries/MY_Form_validation.php';
require module_path('users/models/Users_model.php');
require module_path('users/controllers/Users.php');
require module_path('users/controllers/Setting.php');

class Aturan extends MY_Form_validation { function unique($v, $p) { return true; } }
class Model_uji extends Users_model
{
    public $error = '';
    function __construct() {}
    function find($id) { return (object) $GLOBALS['scenario']['tables']['users'][0]; }
    function update($id, $d) { return $GLOBALS['ci']->db->update('users', $d); }
    function insert($d) { return $GLOBALS['ci']->db->insert('users', $d) ? 12 : false; }
}
class Auth_uji extends Auth
{
    function is_login() { return empty($GLOBALS['scenario']['guest']); }
    function userdata() { return (object) $GLOBALS['scenario']['tables']['users'][0]; }
}
class Tpl_uji extends Tpl
{
    function set_theme() {} function set_layout() {}
    function set_message($m, $t) { $GLOBALS['pesan'] = $m; }
    function render($v, $d = array()) { if ($v === 'ganti_password') { extract($d); include module_path('users/views/ganti_password.php'); } }
}
class Bahasa { function load() {} function line() { return ''; } }
class Kosong { function __call($n, $a) { return array(); } }

const LAMA = 'Lama#1234';
const BARU = 'Baru#5678';
$hash = password_hash(LAMA, PASSWORD_BCRYPT, array('cost' => 4));
$rangkai = function ($c) {
    $GLOBALS['pesan'] = '';
    $c->auth = new Auth_uji; $c->template = new Tpl_uji; $c->identitas_model = new Kosong; $c->users_model = new Model_uji;
    $c->groups_model = new class { function find_by($w) { return null; } };
    $c->lang = new Bahasa; $c->form_validation = new Aturan;
    $c->input = new class extends Input { function ip_address() { return '1.1.1.1'; } };
    $c->session->userdata['2fa_verified'] = !empty($GLOBALS['scenario']['otp']);
};
$ganti = function ($post = array(), $user = array(), $scenario = array()) use ($hash, $rangkai) {
    $user += array('id_user' => 7, 'username' => 'budi', 'password' => $hash, 'ga_secret' => null, 'password_changed_at' => null);
    return run_endpoint('Users', 'auth', 'ganti_password', $scenario + array('tables' => array('users' => array($user))), $post, array(), $rangkai);
};
$isi = array('lama' => LAMA, 'baru' => BARU, 'ulang' => BARU);
ob_start();

// ---- masa berlaku ----
$model = new Model_uji;
$umur = function ($tanggal) use ($model) { return $model->password_kedaluwarsa((object) array('password_changed_at' => $tanggal)); };
// Tanggal yang +3 bulannya tepat hari ini; dicari supaya aman di akhir bulan.
$batas = null;
for ($i = 85; $i <= 95; $i++) {
    $calon = date('Y-m-d', strtotime("-$i days 12:00"));
    $habis = date('Y-m-d', strtotime('+3 months', strtotime($calon)));
    if ($habis >= date('Y-m-d')) $batas = $calon; else { $lewat = $calon; break; }
}
check($umur(null) && $umur(''), 'tanggal kosong wajib ganti');
check(!$umur(date('Y-m-d H:i:s')), 'baru diganti masih berlaku');
check(!$umur("$batas 00:00:01") && !$umur("$batas 23:59:59"), 'hari terakhir masih berlaku');
check($umur("$lewat 23:59:59"), 'sehari setelah lewat wajib ganti');

// ---- aturan isi ----
$ci = new Admin_Controller; $ci->lang = new Bahasa; $ci->load = new Loader; $ci->input = new Input;
foreach (array('Aa1!aaa' => 'minimal 8 karakter', 'aa1!aaaa' => 'huruf besar', 'AA1!AAAA' => 'huruf kecil', 'Aaa!aaaa' => 'angka', 'Aa1aaaaa' => 'simbol', 'Aa1 aaaa' => 'simbol') as $sandi => $kurang) {
    $v = new Aturan; $v->set_data(array('p' => (string) $sandi)); $v->set_rules('p', 'Sandi', 'required|password_kuat');
    check($v->run() === false && $v->error_array()['p'] === "Sandi belum memenuhi: $kurang.", "$sandi: " . json_encode($v->error_array()));
}
$v = new Aturan;
check($v->password_kuat(BARU) && $v->password_kuat('Aa1!' . str_repeat('x', 68)) && !$v->password_kuat('Aa1!' . str_repeat('x', 69)), 'batas 72 byte');

// ---- halaman ganti password ----
$r = $ganti();
check($r['status'] === 1 && $r['error'] === null && !wrote() && strpos($r['out'], 'Aturan password sudah diperbarui') !== false, 'form pertama kali: ' . $r['error']);
$r = $ganti(array(), array('password_changed_at' => "$lewat 08:00:00"));
check(strpos($r['out'], "[$lewat]") !== false, 'form setelah lewat masa berlaku');
$r = $ganti($isi);
$simpan = $written[0][2];
check($r['status'] === 1 && $r['error'] === 'redirect' && count($written) === 1 && password_verify(BARU, $simpan['password']) && !$umur($simpan['password_changed_at']), 'password tersimpan');
check($written[0][3][0][0] === array('id_user' => 7), 'hanya user yang login');
check(strpos(json_encode($events), BARU) === false && strpos(json_encode($events), $simpan['password']) === false, 'password tidak tercatat');
foreach (array(
    array(array('lama' => 'salah') + $isi, 'invalid_credentials', 'Password lama salah.'),
    array(array('lama' => array('x')) + $isi, 'invalid_credentials', 'Password lama salah.'),
    array(array('baru' => 'lemah', 'ulang' => 'lemah') + $isi, 'invalid_input', 'belum memenuhi'),
    array(array('baru' => '', 'ulang' => '') + $isi, 'invalid_input', 'Password baru wajib diisi.'),
    array(array('ulang' => 'Beda#5678') + $isi, 'invalid_input', 'dengan isi yang sama'),
    array(array('baru' => LAMA, 'ulang' => LAMA) + $isi, 'invalid_input', 'harus berbeda'),
) as list($post, $alasan, $pesan)) {
    $r = $ganti($post);
    check($r['status'] === 0 && $r['data']['reason'] === $alasan && !wrote() && strpos($r['out'], $pesan) !== false, "$pesan: " . json_encode($r['data']));
}
$r = $ganti($isi, array(), array('fail_on' => 'users'));
check($r['status'] === 0 && $r['data']['reason'] === 'write_failed' && strpos($r['out'], 'gagal disimpan') !== false, 'gagal simpan');
foreach (array(
    array(array(), array('guest' => true), 'not_logged_in'),
    array(array('ga_secret' => 'X'), array(), 'otp_required'),
    array(array('password_changed_at' => date('Y-m-d H:i:s')), array(), 'not_required'),
) as list($user, $scenario, $alasan)) {
    $r = $ganti($isi, $user, $scenario);
    check($r['status'] === 0 && $r['error'] === 'redirect' && $r['data']['reason'] === $alasan && !wrote(), "$alasan: " . json_encode($r['data']));
}
$r = $ganti($isi, array('ga_secret' => 'X'), array('otp' => true));
check($r['status'] === 1 && wrote(), 'setelah OTP boleh ganti');

// ---- penjaga Admin_Controller (kode asli, nama kelas diganti karena harness memakai nama itu) ----
#[\AllowDynamicProperties]
class Dasar_uji
{
    protected $autoload = array();
    function __construct()
    {
        $GLOBALS['ci'] = $this; $this->session = new Session; $this->load = new Loader;
        $GLOBALS['rangkai']($this);
        $this->identitas_model = new class { function find($id) { throw new Shown('lolos'); } };
    }
}
$kode = file_get_contents(dirname(__DIR__, 3) . '/core/Admin_Controller.php');
eval('?>' . str_replace('class Admin_Controller extends Base_Controller', '#[\AllowDynamicProperties] class Penjaga extends Dasar_uji', $kode));
$tujuan = function ($user, $scenario = array()) {
    $GLOBALS['scenario'] = $scenario + array('tables' => array('users' => array($user + array('ga_secret' => null))));
    try { new Penjaga; } catch (RuntimeException $e) { return $e->getMessage(); }
};
$baru = date('Y-m-d H:i:s');
check($tujuan(array('password_changed_at' => null)) === 'users/ganti_password', 'penjaga: kosong');
check($tujuan(array('password_changed_at' => "$lewat 08:00:00")) === 'users/ganti_password', 'penjaga: lewat');
check($tujuan(array('password_changed_at' => $baru)) === 'lolos', 'penjaga: masih berlaku');
check($tujuan(array('password_changed_at' => null, 'ga_secret' => 'X')) === 'users/verify_2fa', 'penjaga: OTP dulu');
check($tujuan(array('password_changed_at' => null, 'ga_secret' => 'X'), array('otp' => true)) === 'users/ganti_password', 'penjaga: setelah OTP');
check($tujuan(array('password_changed_at' => null), array('guest' => true)) === 'login', 'penjaga: belum login');

// ---- form Users oleh admin ----
$setting = function ($method, $sandi) use ($hash, $rangkai) {
    $post = array('save' => '1', 'username' => 'budi', 'password' => $sandi, 're-password' => $sandi, 'email' => 'a@b.id', 'nm_lengkap' => 'Budi', 'alamat' => 'x', 'kota' => 'x', 'hp' => '1', 'st_aktif' => '1');
    $user = array('id_user' => 9, 'deleted' => 0, 'department_id' => '', 'title_id' => '', 'password' => $hash);
    return run_endpoint('Setting', 'users', $method, array('perms' => array('Users.Add', 'Users.Manage'), 'tables' => array('users' => array($user))), $post, $method === 'edit' ? array('9') : array(), function ($c) use ($rangkai) {
        $rangkai($c);
        $c->Cabang_model = new Kosong;
        $c->users_model = new class extends Model_uji { function get_list_department() { return array(); } function get_list_employees() { return array(); } };
    });
};
foreach (array('create', 'edit') as $method) {
    $r = $setting($method, BARU);
    check($r['status'] === 1 && password_verify(BARU, $written[0][2]['password']) && !$umur($written[0][2]['password_changed_at']), "$method: " . json_encode($r['data']) . $r['error']);
    foreach (array('lemah', '0') as $lemah) {
        $r = $setting($method, $lemah);
        check($r['status'] === 0 && $r['data']['reason'] === 'invalid_input' && !wrote() && strpos($GLOBALS['pesan'], 'belum memenuhi') !== false, "$method menolak $lemah");
    }
}
$r = $setting('edit', '');
check($r['status'] === 1 && !isset($written[0][2]['password']) && !array_key_exists('password_changed_at', $written[0][2]), 'edit tanpa password tidak menyentuh tanggal');
$r = $setting('edit', LAMA);
check($r['status'] === 0 && !wrote() && strpos($GLOBALS['pesan'], 'harus berbeda') !== false, 'edit menolak password yang sama');

ob_end_clean();
echo "PASS password expiry: $cases pemeriksaan\n";
