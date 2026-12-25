<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Historical_alokasi extends Admin_Controller
{
    use Document_activity_hook;

    protected $viewPermission = 'Historical_alokasi.View';

    private function beginAudit($method)
    {
        if (isset($this->load) && method_exists($this->load,'library')) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder,'begin')) {
            $begun = $this->module_audit_recorder->begin('historical_alokasi',$method,array('data'=>array()),
                array('id','id_detail_penerimaan','id_alokasi_detail','selected_count','row_count','receipt_committed','journal_committed','reason','outcome'));
            if ($begun) { $this->startActivity('historical_alokasi', $method); }
            return $begun;
        }
        return false;
    }

    private function completeAudit($message,$status,$data=array())
    {
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder,'complete')) {
            return $this->module_audit_recorder->complete($message,$status,array('data'=>$data,'sql'=>null) + $this->activityContext($status, $data));
        }
        return false;
    }

    private function auditRestrict($permission)
    {
        if (!has_permission($permission)) $this->completeAudit('Akses historical_alokasi ditolak',0,array('reason'=>'permission_denied','outcome'=>'denied'));
        $this->auth->restrict($permission);
    }

    public function __construct()
    {
        parent::__construct();
        $this->load->model('historical_alokasi/Historical_alokasi_model');
    }

    public function index()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {

        $this->db->select('a.*, b.nama_bank');
        $this->db->from('ms_bank a');
        $this->db->join('list_bank b', 'b.id = a.bank');
        $this->db->where('a.deleted', '0');
        $get_bank = $this->db->get()->result_array();

        $data['data_bank'] = $get_bank;
        $this->template->title('Historical Alokasi');
        $this->template->render('index', $data);
        $this->completeAudit('Membuka historical_alokasi index',1,array('outcome'=>'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Membuka historical_alokasi gagal',0,array('reason'=>'query_failed','outcome'=>'failed'));
            throw $e;
        }
    }

    public function get_historical_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $count=$this->Historical_alokasi_model->get_historical_alokasi();
            $this->completeAudit('Memuat daftar historical_alokasi',1,array('row_count'=>$count,'outcome'=>'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Memuat daftar historical_alokasi gagal',0,array('reason'=>'query_failed','outcome'=>'failed'));
            throw $e;
        }
    }

    public function get_timeline()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        $id = $this->input->post('id');
        if (!is_scalar($id) || !preg_match('/^[1-9][0-9]*$/D',(string)$id)) {
            $this->completeAudit('Timeline alokasi ditolak',0,array('reason'=>'invalid_id','outcome'=>'rejected'));
            echo json_encode(array('status'=>0,'msg'=>'ID not provided','data'=>array()));
            return;
        }
        try {
            $logs=$this->Historical_alokasi_model->get_timeline($id);
            $this->completeAudit('Memuat timeline alokasi',1,array('id_alokasi_detail'=>(string)$id,'row_count'=>count($logs),'outcome'=>'rendered'));
            echo json_encode(array('status'=>1,'data'=>$logs));
        } catch (Throwable $e) {
            $this->completeAudit('Memuat timeline alokasi gagal',0,array('reason'=>'query_failed','outcome'=>'failed'));
            throw $e;
        }
    }
}
