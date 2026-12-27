<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Employees extends Admin_Controller
{
    use Document_activity_hook;


	protected $viewPermission   = 'Master_Employee.View';

	public function __construct()
	{
		parent::__construct();
		$this->load->model('Employees/master_model');
		$this->load->model('Employees/employees_model');
	}

    //============================================= AUDIT TRAIL =============================================

    private $auditReason = null;
    private $auditData = array();

    private function completeAudit($message, $status, $data = array())
    {
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null) + $this->activityContext($status, $data + $this->auditData));
        }
    }

    /** Satu event per request; gagal bila ada alasan tercatat atau exception. */
    private function audited($method, $label, $run, $args = array(), $capture = true)
    {
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            if ($this->module_audit_recorder->begin('employees', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'file_count', 'reason', 'outcome'))) {
                $this->startActivity('employees', $method, $args ?? array());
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
        $this->completeAudit('Akses master karyawan ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permission);
    }

    private function isCode($value)
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9_\-]{1,20}$/D', $value) === 1;
    }

    /** redirect() menghentikan proses, jadi event dicatat lebih dulu. */
    private function failRedirect($reason, $to = 'employees')
    {
        $this->auditReason = $reason;
        $this->completeAudit('Permintaan data karyawan ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
        redirect(site_url($to));
    }

    private function escapeData($value)
    {
        if (is_array($value)) return array_map(array($this, 'escapeData'), $value);
        if (is_object($value)) return (object) array_map(array($this, 'escapeData'), (array) $value);
        return is_string($value) ? html_escape($value) : $value;
    }

    //============================================= ENDPOINT =============================================

    public function index()
    {
        $this->audited(__FUNCTION__, 'Membuka master karyawan', 'runIndex');
    }

    public function view($id = '')
    {
        $this->audited(__FUNCTION__, 'Membuka profil karyawan', 'runView', array($id));
    }

    public function get_data_employees()
    {
        $this->audited(__FUNCTION__, 'Data daftar karyawan', 'runGetDataEmployees');
    }

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);
        history('View Data Employees');
        $this->template->render('index', array(
            'title'  => 'Indeks Of Employees',
            'action' => 'index',
            'religi' => '0'
        ));
    }

    private function profileData($id, $detail)
    {
        $m = $this->employees_model;
        return array(
            'data_companies'      => $m->getCompanies(''),
            'data_divisions'      => $m->getDivisions(''),
            'data_department'     => $m->getDepartments(''),
            'data_title'          => $m->getTitles(''),
            'data_position'       => $m->getPositions(''),
            'data_marital'        => $m->getMarital(''),
            'data_idfinger'       => $m->getIdfinger(''),
            'data_divisions_head' => $m->getDivisionsHead(''),
            'row'                 => $detail,
            'family_type'         => $this->master_model->getArray('hr_sentral.family_category', array(), 'kode', 'category'),
            'rows_family'         => $this->master_model->getArray('hr_sentral.family', array('employee_id' => $id)),
            'education_type'      => $this->master_model->getArray('hr_sentral.education_level', array(), 'kode', 'category'),
            'rows_education'      => $this->master_model->getArray('hr_sentral.educational', array('employee_id' => $id))
        );
    }

    private function runView($id = '')
    {
        $this->requirePermission($this->viewPermission);
        if (!$this->isCode($id)) return $this->failRedirect('invalid_input');
        $this->auditData['id'] = $id;
        $detail = $this->employees_model->getData('hr_sentral.employees', 'id', $id);
        // Batas yang sama dengan daftar: hanya karyawan aktif COM003.
        if (empty($detail) || $detail[0]->company_id !== 'COM003' || $detail[0]->flag_active !== 'Y') {
            $this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">Data Karyawan tidak ditemukan.</div>");
            return $this->failRedirect('not_found');
        }

        $data = $this->profileData($id, $detail);
        $data['data_contracts'] = $this->master_model->getArray('hr_sentral.contracts', array(), 'id', 'name');

        history('View Data Employee ' . $id);
        // View profil mencetak nilai apa adanya, jadi teks dari database di-escape di sini.
        $this->template->render('view', array('title' => 'Detail Profil Karyawan', 'action' => 'view') + $this->escapeData($data));
    }

    private function runGetDataEmployees()
    {
        $this->requirePermission($this->viewPermission);
        $this->employees_model->get_data_employees();
    }
}
