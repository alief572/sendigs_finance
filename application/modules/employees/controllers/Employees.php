<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Employees extends Admin_Controller
{
    use Document_activity_hook;


	protected $viewPermission   = 'Master_Employee.View';
	protected $addPermission    = 'Master_Employee.Add';
	protected $managePermission = 'Master_Employee.Manage';
	protected $deletePermission = 'Master_Employee.Delete';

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

    /** Lolos bila punya salah satu izin. */
    private function requirePermission($permissions)
    {
        $permissions = (array) $permissions;
        foreach ($permissions as $permission) {
            if (has_permission($permission)) return;
        }
        $this->completeAudit('Akses master karyawan ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    private function isCode($value)
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9_\-]{1,20}$/D', $value) === 1;
    }

    private function rejectJson($message, $reason)
    {
        $this->auditReason = $reason;
        echo json_encode(array('status' => 2, 'pesan' => $message));
    }

    /** redirect() menghentikan proses, jadi event dicatat lebih dulu. */
    private function failRedirect($reason, $to = 'employees')
    {
        $this->auditReason = $reason;
        $this->completeAudit('Permintaan data karyawan ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
        redirect(site_url($to));
    }

    private function actor()
    {
        $session = $this->session->userdata('app_session');
        return $session['username'] ?? null;
    }

    /** Kolom form yang skalar saja; kolom yang diisi server dibuang. */
    private function formFields($source)
    {
        if (!is_array($source)) return null;
        foreach (array('id', 'employee_id', 'created', 'created_by', 'modified', 'modified_by', 'family', 'education', 'det_Family', 'det_Education') as $key) {
            unset($source[$key]);
        }
        foreach ($source as $key => $value) {
            if (!is_string($key) || !preg_match('/^[A-Za-z0-9_]{1,64}$/D', $key) || !is_scalar($value)) return null;
        }
        return $source;
    }

    /** Baris keluarga/pendidikan; null bila bentuknya tidak valid. */
    private function childRows($input, $employeeId, $stamps)
    {
        if (empty($input)) return array();
        if (!is_array($input)) return null;
        $rows = array();
        foreach (array_values($input) as $i => $values) {
            $row = $this->formFields($values);
            if ($row === null) return null;
            $rows[] = $row + array('employee_id' => $employeeId, 'id' => $employeeId . '-' . sprintf('%03d', $i + 1)) + $stamps;
        }
        return $rows;
    }

    private function escapeData($value)
    {
        if (is_array($value)) return array_map(array($this, 'escapeData'), $value);
        if (is_object($value)) return (object) array_map(array($this, 'escapeData'), (array) $value);
        return is_string($value) ? html_escape($value) : $value;
    }

    /** $work mengembalikan null bila semua tulis berhasil, selain itu kode alasan. */
    private function transaction($work)
    {
        $this->db->trans_begin();
        try {
            $reason = $work();
            if ($reason === null && ($this->db->trans_status() === FALSE || !$this->db->trans_commit())) {
                $reason = 'commit_failed';
            }
            if ($reason !== null) $this->db->trans_rollback();
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
        return $reason;
    }

    //============================================= ENDPOINT =============================================

    public function index()
    {
        $this->audited(__FUNCTION__, 'Membuka master karyawan', 'runIndex');
    }

    public function add()
    {
        $this->audited(__FUNCTION__, 'Menambah karyawan', 'runAdd');
    }

    public function addHisfamily()
    {
        $this->audited(__FUNCTION__, 'Menambah keluarga karyawan', 'runAddHisfamily');
    }

    public function family()
    {
        $this->audited(__FUNCTION__, 'Menambah data keluarga', 'runFamily');
    }

    public function listfamily()
    {
        $this->audited(__FUNCTION__, 'Membuka daftar keluarga karyawan', 'runListfamily');
    }

    public function addfamily($id = '')
    {
        $this->audited(__FUNCTION__, 'Membuka form keluarga karyawan', 'runAddfamily', array($id));
    }

    public function edit($id = '')
    {
        $this->audited(__FUNCTION__, 'Mengubah karyawan', 'runEdit', array($id));
    }

    public function view($id = '')
    {
        $this->audited(__FUNCTION__, 'Membuka profil karyawan', 'runView', array($id));
    }

    public function delete($id = '')
    {
        $this->audited(__FUNCTION__, 'Menghapus karyawan', 'runDelete', array($id));
    }

    public function getDetail($kode = '')
    {
        $this->audited(__FUNCTION__, 'Data divisi', 'runGetDetail', array($kode));
    }

    public function getDept($kode = '')
    {
        $this->audited(__FUNCTION__, 'Data departemen', 'runGetDept', array($kode));
    }

    public function getTitle($kode = '')
    {
        $this->audited(__FUNCTION__, 'Data jabatan', 'runGetTitle', array($kode));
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

    private function runAdd()
    {
        $this->requirePermission($this->addPermission);
        if ($this->input->post()) return $this->runSaveNew();

        $m = $this->employees_model;
        $this->load->view('Employees/add', array(
            'title'               => 'Add Employees',
            'action'              => 'add',
            'data_companies'      => $m->getCompanies(''),
            'data_divisions'      => $m->getDivisions(''),
            'data_divisions_head' => $m->getDivisionsHead(''),
            'data_department'     => $m->getDepartments(''),
            'data_title'          => $m->getTitles(''),
            'data_position'       => $m->getPositions(''),
            'data_marital'        => $m->getMarital(''),
            'data_idfinger'       => $m->getIdfinger(''),
            'family_type'         => $this->master_model->getArray('hr_sentral.family_category', array(), 'kode', 'category'),
            'education_type'      => $this->master_model->getArray('hr_sentral.education_level', array(), 'kode', 'category')
        ));
    }

    private function runSaveNew()
    {
        $this->auditData['action'] = 'insert';
        $post = $this->input->post();
        $data = $this->formFields($post);
        if ($data === null || !isset($data['name']) || trim($data['name']) === '') return $this->rejectJson('Data tidak valid.', 'invalid_input');

        $data['id']      = $this->employees_model->code_otomatis('employees', 'EMP');
        $data['salary']  = Enkripsi($data['salary'] ?? '');
        $data['jabatan'] = Enkripsi($data['jabatan'] ?? '');
        $data['pulsa']   = Enkripsi($data['pulsa'] ?? '');
        $data['nik']     = !empty($data['nik']) ? $data['nik'] : $this->employees_model->code_otomatisNik('employees', date('Y'), date('m'));
        $data += array('created_by' => $this->actor(), 'created' => date('Y-m-d H:i:s'));
        $this->auditData['id'] = $data['id'];

        $stamps = array('created_by' => $this->actor(), 'created' => date('Y-m-d H:i:s'));
        $family = $this->childRows($post['det_Family'] ?? null, $data['id'], $stamps);
        $education = $this->childRows($post['det_Education'] ?? null, $data['id'], $stamps);
        if ($family === null || $education === null) return $this->rejectJson('Data tidak valid.', 'invalid_input');

        $reason = $this->transaction(function () use ($data, $family, $education) {
            if (!$this->employees_model->Simpan('employees', $data)) return 'write_failed';
            if ($family && !$this->db->insert_batch('family', $family)) return 'write_failed';
            if ($education && !$this->db->insert_batch('educational', $education)) return 'write_failed';
            return null;
        });
        if ($reason !== null) return $this->rejectJson('Add Employees failed. Please try again later......', $reason);

        history('Add Data Employees ' . $data['id']);
        echo json_encode(array('status' => 1, 'pesan' => 'Add Employees Success. Thank you & have a nice day.......'));
    }

    private function runAddHisfamily()
    {
        $this->requirePermission($this->addPermission);
        $this->saveOrShowFamily('Add Employees Family', 'master_model', 'Add Employees Family');
    }

    private function runFamily()
    {
        $this->requirePermission($this->addPermission);
        $this->saveOrShowFamily('Add Employee Family', 'employees_model', 'Add Divisions');
    }

    private function saveOrShowFamily($title, $model, $label)
    {
        if (!$this->input->post()) {
            $this->load->view('Employees/family', array(
                'title'          => $title,
                'action'         => 'add',
                'data_companies' => $this->$model->getCompanies('')
            ));
            return;
        }

        $this->auditData['action'] = 'insert';
        $post = $this->input->post();
        $data = $this->formFields($post);
        $employee = $post['employee_id'] ?? null;
        if ($data === null || !$data || ($employee !== null && !$this->isCode($employee))) return $this->rejectJson('Data tidak valid.', 'invalid_input');
        if ($employee !== null) $data['employee_id'] = $employee;
        $data += array('created_by' => $this->actor(), 'created' => date('Y-m-d H:i:s'));

        $reason = $this->transaction(function () use ($data) {
            return $this->employees_model->Simpan('family', $data) ? null : 'write_failed';
        });
        if ($reason !== null) return $this->rejectJson($label . ' failed. Please try again later......', $reason);

        history($label);
        echo json_encode(array('status' => 1, 'pesan' => $label . ' Success. Thank you & have a nice day.......'));
    }

    private function runListfamily()
    {
        $this->requirePermission($this->viewPermission);
        $rows = $this->employees_model->getEmpfamily();
        history('View Data Empfamily');
        $this->load->view('Empfamily/index', array(
            'title'      => 'Indeks Of Employee Family',
            'action'     => 'index',
            'row'        => $rows,
            'data_menu'  => $rows,
            'akses_menu' => array('create' => has_permission($this->addPermission) ? '1' : '0', 'read' => '1',
                'update' => has_permission($this->managePermission) ? '1' : '0', 'delete' => has_permission($this->deletePermission) ? '1' : '0')
        ));
    }

    private function runAddfamily($id = '')
    {
        $this->requirePermission($this->managePermission);
        if (!$this->isCode($id)) return $this->failRedirect('invalid_input');
        $this->auditData['id'] = $id;
        $detail = $this->employees_model->getData('hr_sentral.employees', 'id', $id);
        if (!$detail) return $this->failRedirect('not_found');
        $this->load->view('Employees/family', array('title' => 'Add Employees Family', 'action' => 'add', 'row' => $detail));
    }

    private function runEdit($id = '')
    {
        $this->requirePermission($this->managePermission);
        if ($this->input->post()) return $this->runSaveEdit();

        if (!$this->isCode($id)) return $this->failRedirect('invalid_input');
        $this->auditData['id'] = $id;
        $detail = $this->employees_model->getData('hr_sentral.employees', 'id', $id);
        if (!$detail) return $this->failRedirect('not_found');

        $data = $this->profileData($id, $detail);
        $this->load->view('Employees/edit', array('title' => 'Edit Employees', 'action' => 'edit') + $data);
    }

    private function profileData($id, $detail)
    {
        $m = $this->employees_model;
        return array(
            'data_Employees'      => $m->getEmployees(),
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

    private function runSaveEdit()
    {
        $this->auditData['action'] = 'update';
        $post = $this->input->post();
        $id = $post['id'] ?? null;
        $data = $this->formFields($post);
        if (!$this->isCode($id) || $data === null || !isset($data['name']) || trim($data['name']) === '') {
            return $this->rejectJson('Data tidak valid.', 'invalid_input');
        }
        $this->auditData['id'] = $id;
        if (!$this->employees_model->getData('hr_sentral.employees', 'id', $id)) return $this->rejectJson('Data tidak ditemukan.', 'not_found');

        $data['salary']  = Enkripsi($data['salary'] ?? '');
        $data['jabatan'] = Enkripsi($data['jabatan'] ?? '');
        $data['pulsa']   = Enkripsi($data['pulsa'] ?? '');
        $data += array('modified_by' => $this->actor(), 'modified' => date('Y-m-d H:i:s'));

        $stamps = array('created_by' => $this->actor(), 'created' => date('Y-m-d H:i:s'), 'modified_by' => $this->actor(), 'modified' => date('Y-m-d H:i:s'));
        $family = $this->childRows($post['det_Family'] ?? null, $id, $stamps);
        $education = $this->childRows($post['det_Education'] ?? null, $id, $stamps);
        if ($family === null || $education === null) return $this->rejectJson('Data tidak valid.', 'invalid_input');

        $reason = $this->transaction(function () use ($id, $data, $family, $education) {
            if (!$this->employees_model->getUpdate('employees', $data, 'id', $id)) return 'write_failed';
            foreach (array('family' => $family, 'educational' => $education) as $table => $rows) {
                if ($this->master_model->getCount($table, 'employee_id', $id) > 0
                    && !$this->db->query("DELETE FROM $table WHERE employee_id = ?", array($id))) return 'write_failed';
                if ($rows && !$this->db->insert_batch($table, $rows)) return 'write_failed';
            }
            return null;
        });
        if ($reason !== null) return $this->rejectJson('Edit Employees failed. Please try again later......', $reason);

        history('Edit Data Employees ' . $id);
        echo json_encode(array('status' => 1, 'pesan' => 'Edit Employees Success. Thank you & have a nice day.......'));
    }

    private function runView($id = '')
    {
        $this->requirePermission($this->viewPermission);
        if (!$this->isCode($id)) return $this->failRedirect('invalid_input');
        $this->auditData['id'] = $id;
        $detail = $this->employees_model->getData('hr_sentral.employees', 'id', $id);
        if (empty($detail)) {
            $this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">Data Karyawan tidak ditemukan.</div>");
            return $this->failRedirect('not_found');
        }

        $data = $this->profileData($id, $detail);
        $data['data_contracts'] = $this->master_model->getArray('hr_sentral.contracts', array(), 'id', 'name');

        history('View Data Employee ' . $id);
        // View profil mencetak nilai apa adanya, jadi teks dari database di-escape di sini.
        $this->template->render('view', array('title' => 'Detail Profil Karyawan', 'action' => 'view') + $this->escapeData($data));
    }

    private function runDelete($id = '')
    {
        $this->requirePermission($this->deletePermission);
        $this->auditData['action'] = 'delete';
        // Hapus permanen tidak boleh terpicu oleh sekadar membuka link.
        if ($this->input->method() !== 'post') return $this->failRedirect('method_not_allowed');
        if (!$this->isCode($id)) return $this->failRedirect('invalid_input');
        $this->auditData['id'] = $id;

        $reason = $this->transaction(function () use ($id) {
            if (!$this->db->where('id', $id)->delete('employees')) return 'write_failed';
            return $this->db->affected_rows() > 0 ? null : 'not_found';
        });
        if ($reason !== null) return $this->failRedirect($reason);

        $this->session->set_flashdata("alert_data", "<div class=\"alert alert-success\" id=\"flash-message\">Data has been successfully deleted...........!!</div>");
        history('Delete Data Employees id' . $id);
        $this->completeAudit('Menghapus karyawan', 1, array('outcome' => 'success'));
        redirect(site_url('employees'));
    }

    private function runGetDetail($kode = '')
    {
        $this->lookup('hr_sentral.divisions', 'company_id', $kode);
    }

    private function runGetDept($kode = '')
    {
        $this->lookup('hr_sentral.departments', 'division_id', $kode);
    }

    private function runGetTitle($kode = '')
    {
        $this->lookup('hr_sentral.titles', 'department_id', $kode);
    }

    private function lookup($table, $column, $kode)
    {
        $this->requirePermission(array($this->viewPermission, $this->addPermission, $this->managePermission));
        if (!$this->isCode($kode)) {
            $this->auditReason = 'invalid_input';
            echo json_encode(array());
            return;
        }
        $rows = $this->employees_model->getArray($table, array($column => $kode), 'id', 'name');
        $this->auditData['row_count'] = count($rows);
        echo json_encode($rows);
    }

    private function runGetDataEmployees()
    {
        $this->requirePermission($this->viewPermission);
        $this->employees_model->get_data_employees();
    }
}
