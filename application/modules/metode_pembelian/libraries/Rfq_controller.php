<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';
require_once __DIR__ . '/Rfq_rules.php';

/** Dasar bersama controller RFQ, Perbandingan, dan Approval Pemilihan. */
abstract class Rfq_controller extends Admin_Controller
{
    use Audit_endpoint;
    use Document_activity_hook;

    const UPLOAD_DIR = 'uploads/rfq/'; // di bawah application/: tidak bisa diakses langsung lewat web

    public function __construct()
    {
        parent::__construct();
        $this->load->model('metode_pembelian/Rfq_model', 'rfq');
        $this->template->page_icon('fa fa-file-text-o');
        date_default_timezone_set('Asia/Bangkok');
    }

    /**
     * Pengganti kait bawaan: page() dan write() meneruskan izin dan callback, bukan parameter URL,
     * jadi id RFQ untuk Activity Log diambil dari URL (modul/controller/method/id).
     */
    private function endpointStart($module, $method, array $args)
    {
        $this->startActivity($module, $method, array($this->uri->segment(4)));
    }

    protected function user()
    {
        return (string)$this->auth->user_id();
    }

    protected function json($data, $status = 200)
    {
        return $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($data));
    }

    protected function page($method, $label, $permission, $view, $data)
    {
        return $this->endpointAudit('metode_pembelian', $method, $label, 'renderPage', array($permission, $view, $data));
    }

    private function renderPage($permission, $view, $data)
    {
        $this->endpointRestrict($permission);
        $vars = $data();
        if ($vars === null) {
            $this->endpointReject('not_found');
            show_404();
        }
        $this->template->set($vars);
        $this->template->render($view);
    }

    /** Aksi tulis: POST AJAX (pengganti CSRF, sama dengan Pembatalan Invoice) dan izin. $callback mengembalikan data respons. */
    protected function write($method, $label, $permission, $callback)
    {
        return $this->endpointAudit('metode_pembelian', $method, $label, 'runWrite', array($permission, $callback), 'write');
    }

    private function runWrite($permission, $callback)
    {
        if ($this->input->method() !== 'post' || !$this->input->is_ajax_request() || !has_permission($permission)) {
            return $this->json(array('status' => 0, 'msg' => 'Anda tidak memiliki akses untuk aksi ini.'), 403);
        }
        try {
            return $this->json(array('status' => 1) + $callback());
        } catch (InvalidArgumentException $e) {
            return $this->json(array('status' => 0, 'msg' => $e->getMessage()), 422);
        } catch (Throwable $e) {
            log_message('error', 'RFQ: ' . $e->getMessage());
            return $this->json(array('status' => 0, 'msg' => 'Proses gagal; tidak ada data yang berubah.'), 500);
        }
    }

    protected function post_array($key)
    {
        $value = $this->input->post($key);
        return is_array($value) ? $value : array();
    }

    protected function post_text($key)
    {
        $value = $this->input->post($key);
        return is_string($value) ? trim($value) : '';
    }

    /** @return array|null [path relatif application/, nama asli] */
    protected function upload($input)
    {
        if (empty($_FILES[$input]['name'])) return null;
        $dir = APPPATH . self::UPLOAD_DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new RuntimeException('Folder lampiran tidak dapat dibuat.');
        $this->load->library('upload');
        $this->upload->initialize(array('upload_path' => $dir, 'allowed_types' => 'pdf|jpg|jpeg|png', 'max_size' => 10240, 'encrypt_name' => true));
        if (!$this->upload->do_upload($input)) {
            throw new InvalidArgumentException('File hanya pdf, jpg, atau png, maksimal 10 MB.');
        }
        return array(self::UPLOAD_DIR . $this->upload->data('file_name'), mb_substr(basename((string)$_FILES[$input]['name']), 0, 255));
    }

    /** Lampiran penawaran, hanya untuk yang berhak melihat RFQ. */
    protected function send_file($method, $permission, $id, $sid)
    {
        return $this->endpointAudit('metode_pembelian', $method, 'Mengunduh file penawaran RFQ', 'runSendFile', array($permission, $id, $sid));
    }

    private function runSendFile($permission, $id, $sid)
    {
        $this->endpointRestrict($permission);
        $rfq = $this->rfq->get((int)$id);
        $s = $rfq && isset($rfq['suppliers'][(int)$sid]) ? $rfq['suppliers'][(int)$sid] : null;
        $path = $s && $s['file_path'] ? APPPATH . $s['file_path'] : '';
        if ($path === '' || !is_file($path)) {
            $this->endpointReject('not_found');
            show_404();
        }
        $mime = array('pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg');
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $name = str_replace(array('"', "\r", "\n"), '', $s['file_nama']);
        header('Content-Type: ' . (isset($mime[$ext]) ? $mime[$ext] : 'application/octet-stream'));
        header('Content-Disposition: inline; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        $this->endpointDone();
        exit;
    }
}
