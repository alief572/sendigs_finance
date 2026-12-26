<?php

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/*
 * @author Harboens
 * @copyright Copyright (c) 2022
 *
 * This is controller for Master Coa
 */
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Coa_expense extends Admin_Controller
{
    use Document_activity_hook;

    //Permission
    protected $viewPermission       = 'Coa_expense.View';
    protected $addPermission        = 'Coa_expense.Add';
    protected $managePermission     = 'Coa_expense.Manage';
    protected $deletePermission     = 'Coa_expense.Delete';
    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('Coa_expense/Coa_expense_model', 'All/All_model'));
        $this->template->title('Coa Expense');
        $this->template->page_icon('fa fa-dollar');
        date_default_timezone_set('Asia/Bangkok');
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
            if ($this->module_audit_recorder->begin('coa_expense', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'file_count', 'reason', 'outcome'))) {
                $this->startActivity('coa_expense', $method, $args ?? array());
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
        $this->completeAudit('Akses COA expense ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    private function isId($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/D', (string) $value) === 1;
    }

    private function rejectSave($reason, $key = 'save')
    {
        $this->auditReason = $reason;
        echo json_encode(array($key => false));
    }

    private function findCoa($id)
    {
        return $this->db->get_where('coa_expense', array('id' => (int) $id))->row();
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
        $this->audited(__FUNCTION__, 'Membuka master COA expense', 'runIndex');
    }

    public function create()
    {
        $this->audited(__FUNCTION__, 'Membuka form COA expense baru', 'runCreate');
    }

    public function edit($id)
    {
        $this->audited(__FUNCTION__, 'Membuka form edit COA expense', 'runEdit', array($id));
    }

    public function save()
    {
        $this->audited(__FUNCTION__, 'Menyimpan COA expense', 'runSave');
    }

    public function delete($id)
    {
        $this->audited(__FUNCTION__, 'Menghapus COA expense', 'runDelete', array($id));
    }

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);
        $data = $this->Coa_expense_model->GetList();
        $this->auditData['row_count'] = $data ? count($data) : 0;
        $this->template->set('results', $data);
        $this->template->page_icon('fa fa-list');
        $this->template->title('Master Coa');
        $this->template->render('index');
    }

    private function runCreate()
    {
        $this->requirePermission($this->addPermission);
        $this->template->set('datacoa', $this->All_model->GetCoaCombo());
        $this->template->render('form');
    }

    private function runEdit($id)
    {
        $this->requirePermission($this->managePermission);
        $data = $this->isId($id) ? $this->Coa_expense_model->GetData((int) $id) : false;
        if (!$data) {
            $this->auditReason = $this->isId($id) ? 'not_found' : 'invalid_input';
            echo 'Data tidak ditemukan.';
            return;
        }
        $this->auditData['id'] = (string) (int) $id;
        $this->template->set('datacoa', $this->All_model->GetCoaCombo());
        $this->template->set('data', $data);
        $this->template->page_icon('fa fa-list');
        $this->template->render('form');
    }

    private function runSave()
    {
        $id = $this->input->post('id');
        $id = $id === null ? '' : $id;
        $this->requirePermission($id === '' ? $this->addPermission : $this->managePermission);
        $this->auditData['action'] = $id === '' ? 'insert' : 'update';

        $jenis = $this->input->post('jenis_pengeluaran');
        $keterangan = $this->input->post('keterangan');
        $coadata = $this->input->post('coa');
        if (($id !== '' && !$this->isId($id)) || !in_array($jenis, array('Expense', 'PR Department', 'Kasbon', 'Asset', 'Transport'), true)
            || !is_string($keterangan) || !is_array($coadata) || !$coadata) {
            return $this->rejectSave('invalid_input');
        }
        $numbers = array();
        foreach ($coadata as $option) {
            // Nilai pilihan berbentuk "nomor - nama"; yang disimpan hanya nomornya.
            $parts = is_string($option) ? explode(' - ', $option) : array();
            if (count($parts) < 2 || !preg_match('/^[0-9][0-9.\-]{1,29}$/D', trim($parts[0]))) return $this->rejectSave('invalid_input');
            $numbers[] = trim($parts[0]);
        }
        if ($id !== '') {
            $this->auditData['id'] = (string) (int) $id;
            if (!$this->findCoa($id)) return $this->rejectSave('not_found');
        }

        $data = array('jenis_pengeluaran' => $jenis, 'keterangan' => $keterangan, 'coa' => implode(';', $numbers));
        $legacy = null;
        $reason = $this->transaction(function () use ($id, $data, &$legacy) {
            if ($id !== '') {
                if ($this->Coa_expense_model->update_batch(array(array('id' => (int) $id) + $data), 'id') === false) return 'write_failed';
            } else {
                $newId = $this->Coa_expense_model->insert($data);
                if (!is_numeric($newId)) return 'write_failed';
                $this->auditData['id'] = (string) $newId;
            }
            $legacy = $this->db->last_query();
            return null;
        });
        if ($reason !== null) return $this->rejectSave($reason);

        simpan_aktifitas($id !== '' ? $this->managePermission : $this->addPermission, $this->auditData['id'],
            ($id !== '' ? 'SUKSES, Edit data ' : 'SUKSES, tambah data ') . $this->auditData['id'], 1, $legacy, 1);
        echo json_encode(array('save' => true));
    }

    private function runDelete($id)
    {
        $this->requirePermission($this->deletePermission);
        $this->auditData['action'] = 'delete';
        if ($this->input->method() !== 'post') return $this->rejectSave('method_not_allowed', 'delete');
        if (!$this->isId($id)) return $this->rejectSave('invalid_input', 'delete');
        $this->auditData['id'] = (string) (int) $id;
        if (!$this->findCoa($id)) return $this->rejectSave('not_found', 'delete');

        $reason = $this->transaction(function () use ($id) {
            return $this->Coa_expense_model->delete((int) $id) ? null : 'write_failed';
        });
        if ($reason !== null) return $this->rejectSave($reason, 'delete');

        history('Delete COA expense ' . (int) $id);
        echo json_encode(array('delete' => true));
    }
}
