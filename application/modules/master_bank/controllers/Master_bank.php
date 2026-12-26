<?php
defined('BASEPATH') or exit('No direct script access allowed');
/**
 *
 */
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Master_bank extends Admin_Controller
{
    use Document_activity_hook;

	//Permission
	protected $viewPermission 	= 'Master_Bank.View';
	protected $addPermission  	= 'Master_Bank.Add';
	protected $managePermission = 'Master_Bank.Manage';
	protected $deletePermission = 'Master_Bank.Delete';

	protected $accounting;

	public function __construct()
	{
		parent::__construct();
		$this->load->model(
			array('Master_bank/Master_bank_model')
		);
		$this->template->title('Master Bank');
		$this->template->page_icon('fa fa-building-o');

		date_default_timezone_set('Asia/Bangkok');

		$this->accounting = $this->load->database('accounting', true);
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
            if ($this->module_audit_recorder->begin('master_bank', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'file_count', 'reason', 'outcome'))) {
                $this->startActivity('master_bank', $method, $args ?? array());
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
        $this->completeAudit('Akses master bank ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    private function isId($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/D', (string) $value) === 1;
    }

    private function rejectJson($message, $reason)
    {
        $this->auditReason = $reason;
        echo json_encode(array('status' => 0, 'msg' => $message));
    }

    private function findBank($id)
    {
        return $this->db->get_where('ms_bank', array('id' => (int) $id))->row();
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
        $this->audited(__FUNCTION__, 'Membuka master bank', 'runIndex');
    }

    public function add()
    {
        $this->audited(__FUNCTION__, 'Membuka form bank', 'runAdd');
    }

    public function get_data_bank()
    {
        $this->audited(__FUNCTION__, 'Data master bank', 'runGetDataBank');
    }

    public function save_bank()
    {
        $this->audited(__FUNCTION__, 'Menyimpan master bank', 'runSaveBank');
    }

    public function del_bank()
    {
        $this->audited(__FUNCTION__, 'Menghapus master bank', 'runDelBank');
    }

    public function EditBank()
    {
        $this->audited(__FUNCTION__, 'Membuka data bank', 'runEditBank');
    }

    private function runAdd()
    {
        $this->requirePermission(array($this->addPermission, $this->managePermission));
        $this->template->render('add');
    }

    private function runGetDataBank()
    {
        $this->requirePermission($this->viewPermission);
        $this->Master_bank_model->get_data_bank();
    }

    private function runSaveBank()
    {
        $id = $this->input->post('id');
        $this->requirePermission($id === '' || $id === null ? $this->addPermission : $this->managePermission);
        $id = $id === null ? '' : $id;
        $this->auditData['action'] = $id === '' ? 'insert' : 'update';

        $bank = $this->input->post('bank');
        $rekening = $this->input->post('no_rek');
        $nama = $this->input->post('nama_rek');
        $coa = $this->input->post('coa_bank');
        if (($id !== '' && !$this->isId($id)) || !$this->isId($bank) || !is_string($rekening) || trim($rekening) === ''
            || !is_string($nama) || trim($nama) === '' || !is_string($coa)) {
            return $this->rejectJson('Data tidak valid.', 'invalid_input');
        }
        if ($id !== '') {
            $this->auditData['id'] = (string) (int) $id;
            if (!$this->findBank($id)) return $this->rejectJson('Data bank tidak ditemukan.', 'not_found');
        }

        $data = array('bank' => $bank, 'rekening' => $rekening, 'nama' => $nama, 'coa_bank' => $coa);
        $reason = $this->transaction(function () use ($id, $data) {
            if ($id !== '') {
                $data += array('updated_by' => $this->auth->user_id(), 'updated_date' => date('Y-m-d H:i:s'));
                return $this->db->update('ms_bank', $data, array('id' => (int) $id)) ? null : 'write_failed';
            }
            $data += array('created_by' => $this->auth->user_id(), 'created_date' => date('Y-m-d H:i:s'));
            if (!$this->db->insert('ms_bank', $data)) return 'write_failed';
            $this->auditData['id'] = (string) $this->db->insert_id();
            return null;
        });
        if ($reason !== null) return $this->rejectJson('Please try again later !', $reason);

        history('Simpan master bank ' . $this->auditData['id']);
        echo json_encode(array('status' => 1, 'msg' => 'Save data bank success !'));
    }

    private function runDelBank()
    {
        $this->requirePermission($this->deletePermission);
        $this->auditData['action'] = 'delete';
        $id = $this->input->post('id');
        if (!$this->isId($id)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
        $this->auditData['id'] = (string) (int) $id;
        if (!$this->findBank($id)) return $this->rejectJson('Data bank tidak ditemukan.', 'not_found');

        $reason = $this->transaction(function () use ($id) {
            return $this->db->update('ms_bank', array('deleted' => '1', 'deleted_date' => date('Y-m-d H:i:s')), array('id' => (int) $id)) ? null : 'write_failed';
        });
        if ($reason !== null) return $this->rejectJson('Please try again later !', $reason);

        history('Hapus master bank ' . (int) $id);
        echo json_encode(array('status' => 1, 'msg' => 'Hapus data bank success !'));
    }

    private function runEditBank()
    {
        $this->requirePermission($this->managePermission);
        $id = $this->input->post('id');
        if (!$this->isId($id)) return $this->rejectJson('Data bank tidak ditemukan.', 'invalid_input');
        $this->auditData['id'] = (string) (int) $id;
        $row = $this->findBank($id);
        if (!$row) return $this->rejectJson('Data bank tidak ditemukan.', 'not_found');

        echo json_encode(array(
            'id' => $row->id,
            'bank' => $row->bank,
            'no_rek' => (string) $row->rekening,
            'nama_rek' => $row->nama,
            'coa_bank' => $row->coa_bank
        ));
    }

	private function runIndex()
	{
		$this->requirePermission($this->viewPermission);
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-users');

		$this->db->select('a.*');
		$this->db->from('list_bank a');
		$get_list_bank = $this->db->get()->result();

		$get_coa_bank = $this->bank_coa_options();

		history("View data bank");
		$this->template->set('list_bank', $get_list_bank);
		$this->template->set('list_coa_bank', $get_coa_bank);
		$this->template->title('Master Bank');
		$this->template->render('index');
	}

	/**
	 * Pilihan COA bank untuk form. Kolom kode_bank hanya ada di coa_master DB company, tidak di DB GL
	 * (koneksi 'accounting'); di sana akun bank dikenali dari nomor 1101-02-xx level 5 (header 1101-02-00 level 4 tidak ikut).
	 */
	private function bank_coa_options()
	{
		$this->accounting->select('a.no_perkiraan, a.nama');
		$this->accounting->from('coa_master a');
		if ($this->accounting->field_exists('kode_bank', 'coa_master')) {
			$this->accounting->where('a.kode_bank IS NOT NULL');
		} else {
			$this->accounting->like('a.no_perkiraan', '1101-02-', 'after');
			$this->accounting->where('a.level', '5');
		}
		$result = $this->accounting->get();
		if ($result === false) {
			$error = $this->accounting->error();
			log_message('error', 'Master Bank: daftar COA bank gagal dibaca (' . (isset($error['code']) ? $error['code'] : '?') . ').');
			show_error('Daftar COA bank tidak dapat dimuat. Silakan coba lagi.', 500);
		}
		return $result->result_array();
	}
}
