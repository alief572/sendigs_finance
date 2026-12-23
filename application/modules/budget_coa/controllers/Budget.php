<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Controller budget lama (budget_coa/budget). Dimatikan pada Audit Trail Fase 16: tidak ada pemanggil,
 * sebagian endpointnya tanpa izin, dan fungsinya sudah ada di Budget_coa. Percobaan akses tetap dicatat.
 */
class Budget extends Admin_Controller
{
    public function index()
    {
        $this->disabled(__FUNCTION__);
    }

    public function create()
    {
        $this->disabled(__FUNCTION__);
    }

    public function edit($id = null)
    {
        $this->disabled(__FUNCTION__);
    }

    public function save_data()
    {
        $this->disabled(__FUNCTION__);
    }

    public function hapus_data($id = null)
    {
        $this->disabled(__FUNCTION__);
    }

    public function search_old($coa = null, $tgl = null, $dtl = '')
    {
        $this->disabled(__FUNCTION__);
    }

    public function search($coa = null, $tgl = null, $dtl = '')
    {
        $this->disabled(__FUNCTION__);
    }

    private function disabled($method)
    {
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->begin('budget', $method, array(), array('reason', 'outcome'));
            $this->module_audit_recorder->complete('Percobaan membuka halaman budget lama ditolak', 0, array('data' => array('reason' => 'disabled', 'outcome' => 'denied'), 'sql' => null));
        }
        return show_error('Halaman tidak ditemukan.', 404);
    }
}
