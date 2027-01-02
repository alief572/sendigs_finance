<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Users extends Front_Controller
{
    use Document_activity_hook;

    protected $id_user;
    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('identitas_model'));
        $this->load->library('users/auth');

        $this->id_user  = $this->auth->user_id();
    }


    public function index()
    {
        redirect('users/setting');
    }

    public function login()
    {
        if ($this->auth->is_login()) {
            history("Login");
            redirect('/');
        }

        //$identitas = $this->identitas_model->find(1); => ERROR variable nama_program not define krn ga ada fieldnya di tabel identitas
        $identitas = $this->identitas_model->find_by(array('ididentitas' => 1)); // By Muhaemin => Di Form Login

        if (isset($_POST['login']) || $this->input->post('username')) {
            $username = $this->input->post('username');
            $password = $this->input->post('password');

            $this->auth->login($username, $password);
        }

        $this->template->set('idt', $identitas);
        $this->template->set_theme('default');
        $this->template->set_layout('login');
        $this->template->title('Login');
        $this->template->render('login_animate');
    }

    public function logout()
    {
        if (!empty($this->id_user)) {
            history("Logout");
        }
        $this->auth->logout();
    }

    public function is_2fa_enabled()
    {
        $user = $this->users_model->find($this->auth->user_id());
        return !empty($user->ga_secret);
    }

    //============================================= AUDIT TRAIL =============================================

    private $auditReason = null;
    private $auditData = array();

    private function completeAudit($message, $status, $data = array())
    {
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null)
                + $this->activityContext($status, $data + $this->auditData));
        }
    }

    /** Satu event per request; gagal bila ada alasan tercatat atau exception. */
    private function audited($method, $label, $run, $args = array(), $capture = true)
    {
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            if ($this->module_audit_recorder->begin('auth', $method, array(), array('id', 'action', 'reason', 'outcome'))) {
                $this->startActivity('users', $method, array($this->auth->user_id()));
            }
        }
        if ($capture) ob_start();
        try {
            call_user_func_array(array($this, $run), $args);
        } catch (Throwable $e) {
            if ($capture) ob_end_clean();
            $this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
        echo $capture ? ob_get_clean() : '';
        if ($this->auditReason !== null) {
            $this->completeAudit($label . ' ditolak', 0, array('reason' => $this->auditReason, 'outcome' => 'rejected'));
            return;
        }
        $this->completeAudit($label, 1, array('outcome' => 'success'));
    }

    /** Lolos bila punya salah satu izin. */
    private function requirePermission($permissions)
    {
        $permissions = (array) $permissions;
        foreach ($permissions as $permission) {
            if (has_permission($permission)) return;
        }
        $this->completeAudit('Akses pengaturan 2FA ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    private function leave($to, $reason = null, $message = null)
    {
        if ($reason !== null) {
            $this->auditReason = $reason;
            $this->completeAudit('Permintaan 2FA ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
            if ($message !== null) $this->session->set_flashdata('error', $message);
        }
        redirect($to);
    }

    private function requireLogin()
    {
        if ($this->auth->is_login()) {
            $this->auditData['id'] = (string) $this->auth->user_id();
            return true;
        }
        $this->leave('users/login', 'not_logged_in');
        return false;
    }

    private function currentUser()
    {
        return $this->db->get_where('users', ['id_user' => $this->auth->user_id()])->row();
    }

    /** Penanda sekali pakai dari halaman konfirmasi password; berlaku 5 menit. */
    private function consumeConfirmation($action)
    {
        $flag = $this->session->userdata('confirm_2fa');
        $this->session->set_userdata('confirm_2fa', null);
        return is_array($flag) && ($flag['action'] ?? null) === $action && (string) ($flag['id'] ?? '') === (string) $this->auth->user_id()
            && time() - (int) ($flag['time'] ?? 0) <= 300;
    }

    private function confirmPage($action, $title, $view, $target)
    {
        if (!$this->requireLogin()) return;
        $identitas = $this->identitas_model->find_by(array('ididentitas' => 1));
        $this->template->set('idt', $identitas);
        $this->template->set_theme('default');
        $this->template->set_layout('login');
        $this->template->title($title);

        $data = ['user' => $this->currentUser()];
        if (!$this->input->post()) {
            $this->template->render($view, $data);
            return;
        }

        $this->auditData['action'] = $action;
        $username = $this->input->post('username');
        $password = $this->input->post('password');
        $user = $data['user'];
        // Hanya password milik user yang sedang login yang diterima.
        if (!is_string($username) || !is_string($password) || !$user || strcasecmp($username, (string) $user->username) !== 0
            || !password_verify($password, (string) $user->password)) {
            $this->auditReason = 'invalid_credentials';
            $this->session->set_flashdata('error', 'Username atau Password salah.');
            $this->template->render($view, $data);
            return;
        }

        $this->session->set_userdata('confirm_2fa', array('action' => $action, 'id' => $this->auth->user_id(), 'time' => time()));
        $this->completeAudit('Konfirmasi password 2FA', 1, array('outcome' => 'success'));
        redirect($target);
    }

    //============================================= ENDPOINT =============================================

    public function setup_2fa()
    {
        $this->audited(__FUNCTION__, 'Mengaktifkan 2FA', 'runSetup2fa');
    }

    public function confirm_reset_2fa()
    {
        $this->audited(__FUNCTION__, 'Membuka konfirmasi reset 2FA', 'runConfirmReset2fa');
    }

    public function reset_2fa()
    {
        $this->audited(__FUNCTION__, 'Mereset 2FA', 'runReset2fa');
    }

    public function confirm_setup_2fa()
    {
        $this->audited(__FUNCTION__, 'Membuka konfirmasi setup 2FA', 'runConfirmSetup2fa');
    }

    /** Hanya untuk password yang kosong tanggalnya atau sudah lewat 3 bulan. */
    public function ganti_password()
    {
        $this->audited(__FUNCTION__, 'Mengganti password', 'runGantiPassword');
    }

    private function runGantiPassword()
    {
        $user = $this->auth->is_login() ? $this->currentUser() : null;
        if (!$user) return $this->tolakGantiPassword('login', 'not_logged_in');
        $this->auditData['id'] = (string) $user->id_user;
        if ($user->ga_secret && !$this->session->userdata('2fa_verified')) return $this->tolakGantiPassword('users/verify_2fa', 'otp_required');
        if (!$this->users_model->password_kedaluwarsa($user)) return $this->tolakGantiPassword('dashboard', 'not_required');

        $salah = [];
        if ($this->input->method() === 'post') {
            $salah = $this->simpanPasswordBaru($user);
            if (!$salah) {
                $this->completeAudit('Mengganti password', 1, array('outcome' => 'success'));
                $this->template->set_message('Password berhasil diganti dan berlaku 3 bulan.', 'success');
                redirect('dashboard');
            }
            $this->auditReason = isset($salah['simpan']) ? 'write_failed' : (isset($salah['lama']) ? 'invalid_credentials' : 'invalid_input');
        }

        $this->template->set('idt', $this->identitas_model->find_by(array('ididentitas' => 1)));
        $this->template->set_theme('default');
        $this->template->set_layout('login');
        $this->template->title('Ganti Password');
        $this->template->render('ganti_password', ['user' => $user, 'salah' => $salah]);
    }

    private function tolakGantiPassword($to, $reason)
    {
        $this->completeAudit('Ganti password ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
        redirect($to);
    }

    /** Mengembalikan pesan salah per isian; kosong berarti password tersimpan. */
    private function simpanPasswordBaru($user)
    {
        $isi = [];
        foreach (['lama', 'baru', 'ulang'] as $nama) {
            $nilai      = $this->input->post($nama);
            $isi[$nama] = is_string($nilai) ? $nilai : '';
        }

        $this->form_validation->set_data($isi);
        $this->form_validation->set_rules('baru', 'Password baru', 'required|password_kuat', ['required' => '{field} wajib diisi.']);
        $this->form_validation->set_rules('ulang', 'Ulangi password baru', 'matches[baru]', ['matches' => 'Ulangi password baru dengan isi yang sama.']);
        $this->form_validation->run();
        $salah = $this->form_validation->error_array();

        if (!password_verify($isi['lama'], (string) $user->password)) {
            $salah = ['lama' => 'Password lama salah.'] + $salah;
        } elseif (!isset($salah['baru']) && password_verify($isi['baru'], $user->password)) {
            $salah['baru'] = 'Password baru harus berbeda dari password lama.';
        }

        if (!$salah && !$this->db->update('users', [
            'password'            => password_hash($isi['baru'], PASSWORD_BCRYPT, ['cost' => 12]),
            'password_changed_at' => date('Y-m-d H:i:s')
        ], ['id_user' => $user->id_user])) {
            $salah['simpan'] = 'Password gagal disimpan, silakan coba lagi.';
        }

        return $salah;
    }

    private function runSetup2fa()
    {
        if (!$this->requireLogin()) return;
        $this->auditData['action'] = 'setup';
        $user = $this->currentUser();
        if (!$user) return $this->leave('users/login', 'not_found');
        if ($user->ga_secret) {
            $this->template->set_message('2FA sudah diaktifkan. Silakan reset 2FA terlebih dahulu jika ingin mengatur ulang.', 'danger');
            return $this->leave('users/profile', 'already_enabled');
        }
        if (!$this->consumeConfirmation('setup')) return $this->leave('users/confirm_setup_2fa', 'not_confirmed', 'Konfirmasi password terlebih dahulu.');

        $ga = new PHPGangsta_GoogleAuthenticator();
        $secret = $ga->createSecret();
        if (!$this->db->update('users', ['ga_secret' => $secret], ['id_user' => $this->auth->user_id()])) {
            return $this->leave('users/confirm_setup_2fa', 'write_failed', 'Gagal menyimpan 2FA.');
        }
        history('Aktifkan 2FA');
        $data = ['secret' => $secret, 'qrCodeUrl' => $ga->getQRCodeGoogleUrl($user->nm_lengkap . '@SENDIGS-ERP', $secret)];

        $this->template->set('idt', $this->identitas_model->find_by(array('ididentitas' => 1)));
        $this->template->set_theme('default');
        $this->template->set_layout('login');
        $this->template->title('Setup 2FA');
        $this->template->render('setup_2fa', $data);
    }

    private function runConfirmReset2fa()
    {
        $this->confirmPage('reset', 'Konfirmasi Reset 2FA', 'confirm_reset_2fa', 'users/reset_2fa');
    }

    private function runReset2fa()
    {
        if (!$this->requireLogin()) return;
        $this->auditData['action'] = 'reset';
        if (!$this->consumeConfirmation('reset')) return $this->leave('users/confirm_reset_2fa', 'not_confirmed', 'Konfirmasi password terlebih dahulu.');
        if (!$this->db->update('users', ['ga_secret' => null], ['id_user' => $this->auth->user_id()])) {
            return $this->leave('users/confirm_reset_2fa', 'write_failed', 'Gagal mereset 2FA.');
        }
        history('Reset 2FA');
        $this->session->set_userdata('2fa_verified', false);
        $this->template->set_message('2FA telah berhasil direset. Silakan atur ulang 2FA Anda.', 'success');
        $this->completeAudit('Mereset 2FA', 1, array('outcome' => 'success'));
        redirect('users/profile');
    }

    private function runConfirmSetup2fa()
    {
        $this->confirmPage('setup', 'Konfirmasi Setup 2FA', 'confirm_setup_2fa', 'users/setup_2fa');
    }

    public function verify_2fa()
    {
        $identitas = $this->identitas_model->find_by(array('ididentitas' => 1));
        $user = $this->db->get_where('users', ['id_user' => $this->auth->user_id()])->row();
        $secret = isset($user->ga_secret) ? $user->ga_secret : null;

        if (!$secret) {
            $this->session->set_flashdata('error', '2FA belum diaktifkan. Silakan aktifkan terlebih dahulu.');
            redirect('users/setup_2fa');
        }

        $this->template->set('idt', $identitas);
        $this->template->set_theme('default');
        $this->template->set_layout('login');
        $this->template->title('Verifikasi 2FA');
        $this->template->render('verify_2fa');
    }

    public function check_otp()
    {
        $ga = new PHPGangsta_GoogleAuthenticator();

        $otp    = $this->input->post('otp');
        $user   = $this->db->get_where('users', ['id_user' => $this->auth->user_id()])->row();
        $secret = isset($user->ga_secret) ? $user->ga_secret : null;

        if (!$secret) {
            audit_log('Verifikasi 2FA gagal: belum diaktifkan', 0, array('module' => 'auth', 'methode' => 'VERIFY_2FA', 'action' => 'Login gagal'));
            $this->session->set_flashdata('error', '2FA belum diaktifkan. Silakan aktifkan terlebih dahulu.');
            redirect('users/setup_2fa');
        }

        if (!$otp) {
            audit_log('Verifikasi 2FA gagal: kode kosong', 0, array('module' => 'auth', 'methode' => 'VERIFY_2FA', 'action' => 'Login gagal'));
            $this->session->set_flashdata('error', 'Kode OTP tidak boleh kosong.');
            redirect('users/verify_2fa');
        }

        // Verifikasi kode OTP
        $checkResult = $ga->verifyCode($secret, $otp, 2); // toleransi waktu 2x30 detik

        if ($checkResult) {
            $this->session->set_userdata('2fa_verified', true);
            audit_log('Login berhasil setelah verifikasi 2FA', 1, array('module' => 'auth', 'methode' => 'LOGIN', 'action' => 'Login'));
            redirect('dashboard');
        } else {
            // Jika verifikasi gagal, tampilkan pesan error
            $this->session->set_userdata('2fa_verified', false);
            audit_log('Verifikasi 2FA gagal', 0, array('module' => 'auth', 'methode' => 'VERIFY_2FA', 'action' => 'Login gagal'));
            $this->session->set_flashdata('error', 'Kode OTP salah. Pastikan waktu pada perangkat sesuai.');
            redirect('users/verify_2fa');
        }
    }
}
