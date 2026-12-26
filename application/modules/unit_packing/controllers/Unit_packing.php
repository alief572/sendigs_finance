<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Unit_packing — master satuan kategori 'packing' (tabel ms_satuan).
 */
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Unit_packing extends Admin_Controller
{
    use Document_activity_hook;

  //Permission
  protected $viewPermission   = 'Master_Unit_Packing.View';
  protected $addPermission    = 'Master_Unit_Packing.Add';
  protected $managePermission = 'Master_Unit_Packing.Manage';
  protected $deletePermission = 'Master_Unit_Packing.Delete';

  public function __construct()
  {
    parent::__construct();
    $this->load->model(
      array('Material/material_model')
    );
    $this->template->title('Manage Data Unit');
    $this->template->page_icon('fa fa-building-o');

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

  /** Satu event per request; gagal bila ada alasan yang tercatat, exception, atau JSON status 0. Metadata hanya id angka dan aksi. */
  private function audited($method, $label, $run, $args = array())
  {
    $this->auditReason = null;
    $this->auditData = array();
    if (isset($this->load)) $this->load->library('Module_audit_recorder');
    if (isset($this->module_audit_recorder)) {
      if ($this->module_audit_recorder->begin('unit_packing', $method, array(), array('id', 'action', 'row_count', 'reason', 'outcome'))) {
          $this->startActivity('unit_packing', $method, $args ?? array());
      }
    }
    ob_start();
    try {
      call_user_func_array(array($this, $run), $args);
    } catch (Throwable $e) {
      ob_end_clean();
      $this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
      throw $e;
    }
    echo ob_get_clean();
    if ($this->auditReason !== null) {
      $this->completeAudit($label . ' ditolak', 0, array('reason' => $this->auditReason, 'outcome' => 'rejected'));
      return;
    }
    $this->completeAudit($label, 1, array('outcome' => 'success'));
  }

  private function requirePermission($permission)
  {
    if (has_permission($permission)) return;
    $this->completeAudit('Akses master satuan ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
    $this->auth->restrict($permission);
  }

  private function failPage($message, $code, $reason)
  {
    $this->auditReason = $reason;
    $this->completeAudit('Permintaan master satuan ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
    return show_error($message, $code);
  }

  /** Penolakan untuk endpoint JSON: kontrak {pesan,status} tetap. */
  private function rejectJson($message, $reason)
  {
    $this->auditReason = $reason;
    echo json_encode(array('pesan' => $message, 'status' => 0));
  }

  private function isId($value)
  {
    return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/', (string) $value) === 1;
  }

  /** Baris aktif milik kategori ini; satu-satunya cara endpoint mengakses ms_satuan. */
  private function findUnit($id)
  {
    return $this->db->get_where('ms_satuan', array('id' => (int) $id, 'category' => 'packing', 'deleted' => 'N'))->row();
  }

  /** Tulis dalam transaksi; sukses hanya bila tulis, status, dan commit semuanya berhasil. */
  private function writeUnit($table, $data, $id)
  {
    $this->db->trans_begin();
    try {
      if ($id === '') {
        $written = $this->db->insert($table, $data);
        if ($written && is_numeric($new = $this->db->insert_id())) $this->auditData['id'] = (string) $new;
      } else {
        $this->db->where(array('id' => (int) $id, 'category' => 'packing'));
        $written = $this->db->update($table, $data);
      }
      $committed = false;
      if ($written && $this->db->trans_status() !== FALSE) {
        $committed = $this->db->trans_commit();
      }
      if (!$committed) $this->db->trans_rollback();
    } catch (Throwable $e) {
      $this->db->trans_rollback();
      throw $e;
    }
    if (!$written || !$committed) {
      $this->auditReason = $written ? 'commit_failed' : 'write_failed';
      return false;
    }
    return true;
  }

  //============================================= ENDPOINT =============================================

  public function index()
  {
    $this->audited(__FUNCTION__, 'Membuka master satuan', 'runIndex');
  }

  public function add($id = null)
  {
    $this->audited(__FUNCTION__, 'Menyimpan master satuan', 'runAdd', array($id));
  }

  public function hapus()
  {
    $this->audited(__FUNCTION__, 'Menghapus master satuan', 'runHapus');
  }

  public function get_detail()
  {
    $this->audited(__FUNCTION__, 'Membuka detail satuan', 'runGetDetail');
  }

  private function runIndex()
  {
    $this->requirePermission($this->viewPermission);
    $this->template->page_icon('fa fa-archive');

    $data = $this->db->get_where('ms_satuan', array('deleted' => 'N', 'category' => 'packing'))->result();
    $this->auditData['row_count'] = count($data);

    history("View data satuan packing");
    $this->template->set('results', $data);
    $this->template->title('Unit Packing');
    $this->template->render('index');
  }

  private function runAdd($id = null)
  {
    if ($this->input->post()) {
      return $this->runSave();
    }

    $id = ($id === null || $id === false) ? '' : $id;
    if ($id !== '' && !$this->isId($id)) return $this->failPage('Permintaan tidak valid.', 400, 'invalid_input');
    $this->requirePermission($id === '' ? $this->addPermission : $this->managePermission);
    if ($id !== '') {
      $this->auditData['id'] = (string) (int) $id;
      $header = $this->db->get_where('ms_satuan', array('id' => (int) $id, 'category' => 'packing', 'deleted' => 'N'))->result();
      if (empty($header)) return $this->failPage('Data tidak ditemukan.', 404, 'not_found');
    } else {
      $header = array();
    }

    $data = [
      'header' => $header,
    ];
    $this->template->title('Add Unit');
    $this->template->page_icon('fa fa-edit');
    $this->template->render('add', $data);
  }

  private function runSave()
  {
    $data = $this->input->post();
    $id = isset($data['id']) ? $data['id'] : '';
    if (!is_string($id) || ($id !== '' && !$this->isId($id))) return $this->rejectJson('Data tidak valid.', 'invalid_input');
    $this->requirePermission($id === '' ? $this->addPermission : $this->managePermission);
    $this->auditData['action'] = $id === '' ? 'insert' : 'update';
    if ($id !== '') $this->auditData['id'] = (string) (int) $id;

    $code = isset($data['code']) ? $data['code'] : null;
    $nama = isset($data['nama']) ? $data['nama'] : null;
    if (!is_string($code) || !is_string($nama)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
    $code = trim(strtolower($code));
    $nama = trim(strtolower($nama));
    if ($code === '' || $nama === '' || mb_strlen($code) > 20 || mb_strlen($nama) > 20) {
      return $this->rejectJson('Data tidak valid.', 'invalid_input');
    }
    if ($id !== '' && $this->findUnit($id) === null) return $this->rejectJson('Data tidak ditemukan.', 'not_found');

    $username = $this->auth->user_id();
    $datetime = date('Y-m-d H:i:s');
    $field_by   = ($id === '') ? 'created_by' : 'updated_by';
    $field_date = ($id === '') ? 'created_date' : 'updated_date';
    $field_hist = ($id === '') ? 'Add' : 'Edit';

    $ArrHeader = array(
      'code'      => $code,
      'nama'      => $nama,
      'category'  => 'packing',
      $field_by   => $username,
      $field_date => $datetime
    );

    if ($this->writeUnit('ms_satuan', $ArrHeader, $id)) {
      $Arr_Data = array('pesan' => 'Process Success !', 'status' => 1);
      history($field_hist . " data unit " . $id);
    } else {
      $Arr_Data = array('pesan' => 'Process Failed !', 'status' => 0);
    }

    echo json_encode($Arr_Data);
  }

  private function runHapus()
  {
    $this->requirePermission($this->deletePermission);
    $data = $this->input->post();
    $id = isset($data['id']) ? $data['id'] : null;
    if (!$this->isId($id)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
    $this->auditData['id'] = (string) (int) $id;
    $this->auditData['action'] = 'delete';
    if ($this->findUnit($id) === null) return $this->rejectJson('Data tidak ditemukan.', 'not_found');

    $ArrHeader = array(
      'deleted'      => "Y",
      'deleted_by'   => $this->auth->user_id(),
      'deleted_date' => date('Y-m-d H:i:s')
    );

    if ($this->writeUnit('ms_satuan', $ArrHeader, (string) (int) $id)) {
      $Arr_Data = array('pesan' => 'Process Success !', 'status' => 1);
      history("Delete data unit " . $id);
    } else {
      $Arr_Data = array('pesan' => 'Process Failed !', 'status' => 0);
    }

    echo json_encode($Arr_Data);
  }

  private function runGetDetail()
  {
    $this->requirePermission($this->viewPermission);
    $id = $this->input->post('id');
    if (!$this->isId($id)) return $this->rejectJson('Data tidak ditemukan.', 'invalid_input');
    $this->auditData['id'] = (string) (int) $id;
    $row = $this->findUnit($id);
    if ($row) {
      echo json_encode([
        'status' => 1,
        'id'     => $row->id,
        'code'   => $row->code,
        'nama'   => $row->nama
      ]);
    } else {
      $this->auditReason = 'not_found';
      echo json_encode([
        'status' => 0,
        'pesan'  => 'Data tidak ditemukan.'
      ]);
    }
  }
}
