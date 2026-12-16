<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Alokasi_pengembalian_kasbon extends Admin_Controller
{
    protected $viewPermission = 'Alokasi_Pengembalian_Kasbon.View';

    public function __construct()
    {
        parent::__construct();
        $this->load->model('alokasi/Alokasi_penampung_model');
    }

    /** Audit Trail Fase 6: scope opt-in per endpoint; metadata dibatasi ke jumlah baris, reason dan outcome. */
    private function beginAudit($method)
    {
        if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'begin')) {
            return $this->module_audit_recorder->begin('alokasi_pengembalian_kasbon', $method, array('data' => array()), array('row_count', 'reason', 'outcome'));
        }
        return false;
    }

    private function completeAudit($message, $status, $data = array())
    {
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'complete')) {
            return $this->module_audit_recorder->complete($message, $status, array('data' => $data, 'sql' => null));
        }
        return false;
    }

    private function auditRestrict($permission)
    {
        if (!has_permission($permission)) $this->completeAudit('Akses alokasi_pengembalian_kasbon ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permission);
    }

    public function index()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $banks = $this->Alokasi_penampung_model->banks();
        } catch (RuntimeException $e) {
            log_message('error', 'alokasi_pengembalian_kasbon: gagal membaca master bank.');
            // Dicatat sebelum show_error karena show_error mengakhiri request.
            $this->completeAudit('Membuka alokasi_pengembalian_kasbon gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            show_error('Gagal memuat daftar bank.', 500);
            return;
        }
        $this->template->title('Alokasi Pengembalian Kasbon');
        $this->template->render('alokasi/penampung', array('data_bank'=>$banks, 'listing_route'=>'alokasi_pengembalian_kasbon'));
        $this->completeAudit('Membuka alokasi_pengembalian_kasbon', 1, array('outcome' => 'rendered'));
    }

    public function get_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        $status = 200;
        $reason = null;
        try {
            $result = $this->Alokasi_penampung_model->listing(3, $this->input->post() ?: array());
        } catch (InvalidArgumentException $e) {
            $status = 400;
            $reason = 'invalid_input';
            $result = array('draw'=>0, 'recordsTotal'=>0, 'recordsFiltered'=>0, 'data'=>array(), 'error'=>$e->getMessage());
        } catch (RuntimeException $e) {
            log_message('error', 'alokasi_pengembalian_kasbon: gagal membaca daftar alokasi.');
            $status = 500;
            $reason = 'query_failed';
            $result = array('draw'=>0, 'recordsTotal'=>0, 'recordsFiltered'=>0, 'data'=>array(), 'error'=>'Gagal memuat data alokasi.');
        }
        $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($result));
        if ($reason !== null) {
            $this->completeAudit('Memuat daftar alokasi_pengembalian_kasbon gagal', 0, array('reason' => $reason, 'outcome' => $reason === 'invalid_input' ? 'rejected' : 'failed'));
        } else {
            $this->completeAudit('Memuat daftar alokasi_pengembalian_kasbon', 1, array('row_count' => count($result['data']), 'outcome' => 'rendered'));
        }
    }
}
