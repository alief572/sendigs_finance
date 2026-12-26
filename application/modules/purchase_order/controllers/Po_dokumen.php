<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';
require_once __DIR__ . '/../libraries/Po_v2.php';

/** Dokumen PO versi 2: unduh lampiran, Print PDF, dan Email ke supplier (FR-PO-09, FR-PO-11). */
class Po_dokumen extends Admin_Controller
{
    use Audit_endpoint;
    use Document_activity_hook;

    protected $viewPermission = 'Purchase_Order.View';
    protected $managePermission = 'Purchase_Order.Manage';

    public function lampiran($id = null)
    {
        return $this->endpointAudit('purchase_order', 'po_lampiran', 'Membuka lampiran PO', 'runLampiran', array($id));
    }

    public function cetak($no_po = null)
    {
        return $this->endpointAudit('purchase_order', 'po_cetak', 'Mencetak PO PDF', 'runCetak', array($no_po));
    }

    public function email_form($no_po = null)
    {
        return $this->endpointAudit('purchase_order', 'po_email_form', 'Membuka form email PO', 'runEmailForm', array($no_po));
    }

    public function kirim_email()
    {
        return $this->endpointAudit('purchase_order', 'po_email_kirim', 'Mengirim email PO', 'runKirimEmail', array(), 'write');
    }

    private function gagal($reason, $code = 404)
    {
        $this->endpointReject($reason);
        show_error('Dokumen tidak ditemukan atau belum boleh dibuka.', $code);
    }

    private function lihat()
    {
        foreach (array($this->viewPermission, 'Approval_PO.View', 'Closed_PO.View') as $permission) {
            if (has_permission($permission)) return;
        }
        $this->endpointRestrict($this->viewPermission);
    }

    protected function runLampiran($id)
    {
        $this->lihat();
        $row = $this->db->get_where('tr_po_lampiran', array('id' => (int)$id))->row_array();
        $dir = realpath(APPPATH . Po_v2::UPLOAD_DIR);
        $path = $row ? realpath(APPPATH . $row['path']) : false;
        if (!$path || !$dir || strpos($path, $dir . DIRECTORY_SEPARATOR) !== 0) $this->gagal('not_found');
        $mime = array('pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg');
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $this->endpointDone();
        header('Content-Type: ' . (isset($mime[$ext]) ? $mime[$ext] : 'application/octet-stream'));
        header('Content-Disposition: inline; filename="' . str_replace(array('"', "\r", "\n"), '', $row['nama']) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    /** PO versi 2 yang sudah Approved; selain itu null. */
    private function po($no_po)
    {
        $po = $this->db->get_where('tr_purchase_order', array('no_po' => (string)$no_po))->row_array();
        return $po && (int)$po['alur_versi'] === 2 && (string)$po['status'] === '2' ? $po : null;
    }

    private function data_cetak(array $po)
    {
        $this->config->load('po', false, true);
        $this->load->library('purchase_order/po_post');
        $items = $this->db->query("SELECT d.*, COALESCE(
                (SELECT s.code FROM new_inventory_4 m JOIN ms_satuan s ON s.id = m.id_unit WHERE m.code_lv4 = d.idmaterial OR m.id = d.idmaterial LIMIT 1),
                (SELECT s.code FROM accessories a JOIN ms_satuan s ON s.id = a.id_unit WHERE a.id = d.idmaterial LIMIT 1), '') AS satuan
              FROM dt_trans_po d WHERE d.no_po = ? ORDER BY d.tipe = 'ongkir', d.id", array($po['no_po']))->result_array();
        $pr = $this->db->query("
            SELECT b.no_pr FROM dt_trans_po p JOIN material_planning_base_on_produksi_detail a ON a.id = p.idpr JOIN material_planning_base_on_produksi b ON b.so_number = a.so_number
             WHERE p.no_po = ? AND (p.tipe IS NULL OR p.tipe = '')
            UNION SELECT b.no_pr FROM dt_trans_po p JOIN rutin_non_planning_detail a ON a.id = p.idpr JOIN rutin_non_planning_header b ON b.no_pengajuan = a.no_pengajuan
             WHERE p.no_po = ? AND p.tipe = 'pr depart'", array($po['no_po'], $po['no_po']))->result_array();
        $dept = array_values(array_filter(explode(',', (string)$po['id_dept']), 'strlen'));
        if ($dept) {
            $hris = $this->load->database('hris', true);
            $dept = array_column($hris->select('name')->where_in('id', $dept)->get('departments')->result_array(), 'name');
        }
        $user = $this->db->get_where('users', array('id_user' => $po['created_by']))->row_array();
        return array('po' => $po, 'items' => $items, 'top' => $this->po_post->top($po), 'sp' => (array)$this->po_post->supplier($po['id_suplier']),
            'no_pr' => implode(', ', array_column($pr, 'no_pr')), 'dept' => implode(', ', $dept), 'pembuat' => $user ? $user['nm_lengkap'] : 'Purchasing',
            'co' => (array)$this->config->item('po_kop'));
    }

    private function pdf(array $data)
    {
        require_once APPPATH . 'libraries/Mpdf.php';
        $mpdf = new Mpdf(array('format' => 'A4', 'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 12));
        $mpdf->WriteHTML($this->load->view('po_pdf', $data, true));
        return $mpdf;
    }

    private function nama_file(array $po)
    {
        return preg_replace('/[^A-Za-z0-9._-]+/', '-', $po['no_surat']) . '.pdf';
    }

    protected function runCetak($no_po)
    {
        $this->endpointRestrict($this->managePermission);
        $po = $this->po($no_po);
        if (!$po) $this->gagal('not_approved', 403);
        $mpdf = $this->pdf($this->data_cetak($po));
        $this->endpointDone();
        $mpdf->Output($this->nama_file($po), 'I');
        exit;
    }

    protected function runEmailForm($no_po)
    {
        $this->endpointRestrict($this->managePermission);
        $po = $this->po($no_po);
        if (!$po) $this->gagal('not_approved', 403);
        $data = $this->data_cetak($po);
        $data['riwayat'] = $this->db->order_by('id', 'desc')->get_where('tr_po_email', array('no_po' => $po['no_po']), 1)->row_array();
        $data['file'] = $this->nama_file($po);
        $this->load->view('po_email_modal', $data);
    }

    protected function runKirimEmail()
    {
        $reply = function ($status, $msg, $code = 200) {
            return $this->output->set_status_header($code)->set_content_type('application/json')->set_output(json_encode(array('status' => $status, 'msg' => $msg)));
        };
        if ($this->input->method() !== 'post' || !$this->input->is_ajax_request() || !has_permission($this->managePermission)) {
            return $reply(0, 'Anda tidak memiliki akses untuk aksi ini.', 403);
        }
        $po = $this->po($this->input->post('no_po'));
        if (!$po) return $reply(0, 'Email PO hanya untuk PO yang sudah di-approve.', 422);

        $alamat = array();
        foreach (array('to', 'cc') as $key) {
            $list = array_values(array_filter(array_map('trim', explode(',', (string)$this->input->post($key))), 'strlen'));
            foreach ($list as $email) {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return $reply(0, 'Alamat email tidak valid: ' . $email, 422);
            }
            $alamat[$key] = $list;
        }
        $subjek = trim(str_replace(array("\r", "\n"), ' ', (string)$this->input->post('subjek')));
        $isi = trim((string)$this->input->post('isi'));
        if (!$alamat['to'] || $subjek === '' || $isi === '') return $reply(0, 'Isi email tujuan, subjek, dan isi email.', 422);

        $pdf = $this->pdf($this->data_cetak($po))->Output('', 'S');
        $this->load->library('email');
        $this->email->initialize(array('mailtype' => 'text', 'newline' => "\r\n", 'crlf' => "\r\n"));
        $this->email->from($this->config->item('smtp_user') ?: 'noreply@sendigs.com', 'Purchasing');
        $this->email->to($alamat['to']);
        if ($alamat['cc']) $this->email->cc($alamat['cc']);
        $this->email->subject($subjek);
        $this->email->message($isi);
        $this->email->attach($pdf, 'attachment', $this->nama_file($po), 'application/pdf');
        if (!@$this->email->send(false)) {
            log_message('error', 'Email PO gagal: ' . $this->email->print_debugger(array('headers')));
            return $reply(0, 'Email gagal dikirim. Periksa setting SMTP (application/config/email.php).', 500);
        }
        $this->db->insert('tr_po_email', array('no_po' => $po['no_po'], 'tujuan' => mb_substr(implode(', ', array_merge($alamat['to'], $alamat['cc'])), 0, 500),
            'created_by' => (string)$this->auth->user_id(), 'created_at' => date('Y-m-d H:i:s')));
        return $reply(1, 'PO ' . $po['no_surat'] . ' dikirim ke ' . implode(', ', $alamat['to']) . '.');
    }
}
