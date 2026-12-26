<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Departements extends Admin_Controller
{
    use Document_activity_hook;


	protected $viewPermission   = 'Master_Department.View';
	protected $addPermission    = 'Master_Department.Add';
	protected $managePermission = 'Master_Department.Manage';
	protected $deletePermission = 'Master_Department.Delete';

	public function __construct()
	{
		parent::__construct();
		$this->load->model('Departements/Master_model');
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
            if ($this->module_audit_recorder->begin('departements', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'file_count', 'reason', 'outcome'))) {
                $this->startActivity('departements', $method, $args ?? array());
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
        $this->completeAudit('Akses master departemen ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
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
        $this->audited(__FUNCTION__, 'Membuka master departemen', 'runIndex');
    }

    public function add()
    {
        $this->audited(__FUNCTION__, 'Menambah departemen', 'runAdd');
    }

    public function edit($id = '')
    {
        $this->audited(__FUNCTION__, 'Membuka detail departemen', 'runEdit', array($id));
    }

    public function delete($id = '')
    {
        $this->audited(__FUNCTION__, 'Menghapus departemen', 'runDelete', array($id));
    }

    public function getDetail($kode = '')
    {
        $this->audited(__FUNCTION__, 'Data divisi departemen', 'runGetDetail', array($kode));
    }

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);
        $rows = $this->Master_model->getDatadept();
        $this->auditData['row_count'] = $rows ? count($rows) : 0;

        history('View Data Departements');
        $this->template->set(array(
            'title'     => 'Indeks Of Departements',
            'action'    => 'index',
            'row'       => $rows,
            'data_menu' => $this->Master_model->getDepartments()
        ));
        $this->template->render('index');
    }

    private function runAdd()
    {
        $this->requirePermission($this->addPermission);

        if ($this->input->post()) return $this->runSave();

        $this->load->view('Departements/add', array(
            'title'          => 'Add Departements',
            'action'         => 'add',
            'data_companies' => $this->Master_model->getCompanies(''),
            'data_divisions' => $this->Master_model->optionDivisions(array()),
        ));
    }

    private function runSave()
    {
        $this->auditData['action'] = 'insert';
        $post = $this->input->post();
        $name = $post['name'] ?? null;
        $company = $post['company_id'] ?? null;
        $division = $post['division_id'] ?? null;
        if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 100 || !$this->isCode($company) || !$this->isCode($division)) {
            return $this->rejectJson('Data tidak valid.', 'invalid_input');
        }

        $session = $this->session->userdata('app_session');
        // Hanya kolom form; sebelumnya seluruh POST ikut disimpan.
        $data = array(
            'id'          => $this->Master_model->code_otomatis('departments', 'DEP'),
            'name'        => trim($name),
            'company_id'  => $company,
            'division_id' => $division,
            'created_by'  => $session['username'] ?? null,
            'created'     => date('Y-m-d H:i:s'),
        );
        $this->auditData['id'] = $data['id'];

        $reason = $this->transaction(function () use ($data) {
            return $this->Master_model->Simpan('departments', $data) ? null : 'write_failed';
        });
        if ($reason !== null) return $this->rejectJson('Add Departements failed. Please try again later......', $reason);

        history('Add Data Departement' . $data['id']);
        echo json_encode(array('status' => 1, 'pesan' => 'Add Departements Success. Thank you & have a nice day.......'));
    }

    private function runEdit($id = '')
    {
        $this->requirePermission($this->managePermission);
        if (!$this->isCode($id)) return $this->failRedirect('invalid_input');
        $this->auditData['id'] = $id;
        $detail = $this->Master_model->getData(DBHRIS . '.departments', 'id', $id);
        if (!$detail) return $this->failRedirect('not_found');

        $this->template->set(array(
            'title'          => 'View Departements',
            'action'         => 'edit',
            'data_companies' => $this->Master_model->getCompanies(''),
            'data_divisions' => $this->Master_model->getDivisions(''),
            'row'            => $detail
        ));
        $this->template->render('edit');
    }

    /** redirect() menghentikan proses, jadi event dicatat lebih dulu. */
    private function failRedirect($reason)
    {
        $this->auditReason = $reason;
        $this->completeAudit('Permintaan departemen ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
        redirect(site_url('departements'));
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
            if (!$this->db->where('id', $id)->delete('departments')) return 'write_failed';
            return $this->db->affected_rows() > 0 ? null : 'not_found';
        });
        if ($reason !== null) return $this->failRedirect($reason);

        $this->session->set_flashdata("alert_data", "<div class=\"alert alert-success\" id=\"flash-message\">Data has been successfully deleted...........!!</div>");
        history('Delete Data Departments id' . $id);
        $this->completeAudit('Menghapus departemen', 1, array('outcome' => 'success'));
        redirect(site_url('departements'));
    }

    private function runGetDetail($kode = '')
    {
        $this->requirePermission(array($this->viewPermission, $this->addPermission, $this->managePermission));
        if (!$this->isCode($kode)) {
            $this->auditReason = 'invalid_input';
            echo json_encode(array());
            return;
        }
        $rows = $this->Master_model->getArray('divisions', array('company_id' => $kode), 'id', 'name');
        $this->auditData['row_count'] = count($rows);
        echo json_encode($rows);
    }
}
