<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Price_ref_barang_stok extends Admin_Controller
{
    use Document_activity_hook;

    // Permission
    protected $viewPermission   = 'Price_Ref_Barang_Stok.View';
    protected $addPermission    = 'Price_Ref_Barang_Stok.Add';
    protected $managePermission = 'Price_Ref_Barang_Stok.Manage';
    protected $deletePermission = 'Price_Ref_Barang_Stok.Delete';

    public function __construct()
    {
        parent::__construct();

        $this->load->model(array(
            'Price_ref_barang_stok/Price_ref_barang_stok_model',
            'All/All_model'
        ));
        $this->template->title('Price Reference >> Barang Stok');
        $this->template->page_icon('fa fa-building-o');

        date_default_timezone_set('Asia/Bangkok');

        $this->id_user  = $this->auth->user_id();
        $this->datetime = date('Y-m-d H:i:s');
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
    private function audited($method, $label, $run, $capture = true, $args = array())
    {
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            if ($this->module_audit_recorder->begin('price_ref_barang_stok', $method, array(), array('no_doc', 'id', 'action', 'row_count', 'file_count', 'reason', 'outcome'))) {
                $this->startActivity('price_ref_barang_stok', $method, $args);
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

    private function requirePermission($permission)
    {
        if (has_permission($permission)) return;
        $this->completeAudit('Akses approval price reference ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permission);
    }

    private function isDocNo($value)
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9._\-]{1,50}$/D', $value) === 1;
    }

    private function rejectJson($message, $reason)
    {
        $this->auditReason = $reason;
        echo json_encode(array('status' => 0, 'pesan' => $message));
    }

    /** redirect() menghentikan proses, jadi event dicatat lebih dulu. */
    private function failRedirect($message, $type, $reason)
    {
        $this->auditReason = $reason;
        $this->completeAudit('Permintaan approval price reference ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
        $this->template->set_message($message, $type);
        redirect('price_ref_barang_stok');
    }

    /** Nilai kustom per barang dari form approval; false bila bentuk atau angkanya tidak valid. */
    private function validCustomItems($items)
    {
        if (!is_array($items)) return false;
        foreach ($items as $custom) {
            if (!is_array($custom)) return false;
            foreach (array('price_ref_use_after', 'price_ref_use_after_usd', 'price_ref_expired_use_after') as $field) {
                if (!isset($custom[$field]) || $custom[$field] === '') continue;
                $value = is_scalar($custom[$field]) ? str_replace(',', '', (string) $custom[$field]) : null;
                if ($value === null || !is_numeric($value) || $value < 0) return false;
            }
        }
        return true;
    }

    //============================================= ENDPOINT =============================================

    public function index()
    {
        $this->audited(__FUNCTION__, 'Membuka approval price reference', 'runIndex');
    }

    public function get_data()
    {
        $this->audited(__FUNCTION__, 'Data approval price reference', 'runGetData');
    }

    public function approval($no_doc = null)
    {
        $this->audited(__FUNCTION__, 'Membuka form approval price reference', 'runApproval', true, array($no_doc));
    }

    public function process_approval()
    {
        $this->audited(__FUNCTION__, 'Memproses approval price reference', 'runProcessApproval');
    }

    public function view($no_doc = null)
    {
        $this->audited(__FUNCTION__, 'Membuka detail price reference', 'runView', true, array($no_doc));
    }

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);
        history("View index approval price reference barang stok");
        $this->template->title('Price Reference >> Barang Stok (Approval)');
        $this->template->render('index');
    }

    private function runGetData()
    {
        $this->requirePermission($this->viewPermission);
        $data = $this->Price_ref_barang_stok_model->get_data_approval();
        $this->auditData['row_count'] = count($data['data']);
        echo json_encode($data);
    }

    private function runApproval($no_doc = null)
    {
        $this->requirePermission($this->managePermission);

        if (!$this->isDocNo($no_doc)) return $this->failRedirect("Dokumen pengajuan tidak ditemukan.", 'error', 'invalid_input');
        $this->auditData['no_doc'] = $no_doc;
        $header = $this->Price_ref_barang_stok_model->get_header($no_doc);
        if (!$header) return $this->failRedirect("Dokumen pengajuan tidak ditemukan.", 'error', 'not_found');
        if ($header->status != '0') return $this->failRedirect("Dokumen ini sudah pernah diproses approval.", 'warning', 'already_processed');

        $data = [
            'no_doc'   => $no_doc,
            'header'   => $header,
            'details'  => $this->Price_ref_barang_stok_model->get_details($no_doc),
            'files'    => $this->Price_ref_barang_stok_model->get_files($no_doc)
        ];

        $this->template->set($data);
        $this->template->title('Approval Pengajuan Price Reference >> ' . (!empty($header->nm_category) ? strtoupper($header->nm_category) : 'Barang Stok'));
        $this->template->render('add');
    }

    private function runProcessApproval()
    {
        $this->requirePermission($this->managePermission);

        $post = $this->input->post();
        $post = is_array($post) ? $post : array();
        $no_doc = $post['no_doc'] ?? null;
        $action = $post['action'] ?? null;
        $reason = $post['reason'] ?? '';
        $items_custom = $post['items'] ?? [];

        if (!$this->isDocNo($no_doc) || !in_array($action, array('approve', 'reject'), true) || !is_string($reason)
            || !$this->validCustomItems($items_custom)) {
            return $this->rejectJson('Data approval tidak valid.', 'invalid_input');
        }
        $this->auditData['no_doc'] = $no_doc;
        $this->auditData['action'] = $action;

        if ($action === 'reject' && trim($reason) === '') {
            return $this->rejectJson('Harap masukkan alasan penolakan (reject reason)!', 'invalid_input');
        }

        $result = $this->Price_ref_barang_stok_model->process_approval($no_doc, $action, $reason, $items_custom);
        if (empty($result['status'])) {
            $this->auditReason = $result['reason'] ?? 'write_failed';
        } else {
            $this->auditData['row_count'] = $result['row_count'];
        }
        echo json_encode(array('status' => $result['status'], 'pesan' => $result['pesan']));
    }

    private function runView($no_doc = null)
    {
        $this->requirePermission($this->viewPermission);
        if (!$this->isDocNo($no_doc)) return $this->rejectJson('Dokumen tidak ditemukan.', 'invalid_input');
        $this->auditData['no_doc'] = $no_doc;
        $header = $this->Price_ref_barang_stok_model->get_header($no_doc);
        if (!$header) $this->auditReason = 'not_found';

        $this->load->view('price_sup_barang_stok/view', [
            'header'   => $header,
            'details'  => $this->Price_ref_barang_stok_model->get_details($no_doc),
            'files'    => $this->Price_ref_barang_stok_model->get_files($no_doc)
        ]);
    }
}
