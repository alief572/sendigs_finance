<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Accessories_category extends Admin_Controller
{
    use Document_activity_hook;

    //Permission
    protected $viewPermission 	= 'Category_Stok.View';
    protected $addPermission  	= 'Category_Stok.Add';
    protected $managePermission = 'Category_Stok.Manage';
    protected $deletePermission = 'Category_Stok.Delete';

    protected $id_user;
    protected $datetime;

    public function __construct()
    {
        parent::__construct();

        $this->load->model(array(
          'Accessories_category/accessories_category_model'
        ));
        $this->template->title('Manage Category Stok');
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
      if ($this->module_audit_recorder->begin('accessories_category', $method, array(), array('id', 'action', 'row_count', 'reason', 'outcome'))) {
          $this->startActivity('accessories_category', $method, $args ?? array());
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
    $this->completeAudit('Akses kategori stok ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
    $this->auth->restrict($permission);
  }

  private function failPage($message, $code, $reason)
  {
    $this->auditReason = $reason;
    $this->completeAudit('Permintaan kategori stok ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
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

  /** Baris kategori aktif; satu-satunya cara endpoint mengakses accessories_category. */
  private function findCategory($id)
  {
    return $this->db->get_where('accessories_category', array('id' => (int) $id, 'deleted_date' => NULL))->row();
  }

  /** Tulis dalam transaksi; sukses hanya bila tulis, status, dan commit semuanya berhasil. */
  private function writeCategory($data, $id)
  {
    $this->db->trans_begin();
    try {
      if ($id === '') {
        $written = $this->db->insert('accessories_category', $data);
        if ($written && is_numeric($new = $this->db->insert_id())) $this->auditData['id'] = (string) $new;
      } else {
        $this->db->where('id', (int) $id);
        $written = $this->db->update('accessories_category', $data);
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
    $this->audited(__FUNCTION__, 'Membuka kategori stok', 'runIndex');
  }

  public function add($id = null)
  {
    $this->audited(__FUNCTION__, 'Menyimpan kategori stok', 'runAdd', array($id));
  }

  public function delete()
  {
    $this->audited(__FUNCTION__, 'Menghapus kategori stok', 'runDelete');
  }

  private function runIndex()
  {
    $this->requirePermission($this->viewPermission);
    $this->template->page_icon('fa fa-users');

    $where = [
      'deleted_date' => NULL
    ];
    $listData = $this->accessories_category_model->get_data($where);
    $this->auditData['row_count'] = count($listData);

    $data = [
      'result' =>  $listData
    ];

    history("View index category stok");
    $this->template->set($data);
    $this->template->title('Category Stok');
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
    $listData = array();
    if ($id !== '') {
      $this->auditData['id'] = (string) (int) $id;
      $listData = $this->db->get_where('accessories_category', array('id' => (int) $id, 'deleted_date' => NULL))->result();
      if (empty($listData)) return $this->failPage('Data tidak ditemukan.', 404, 'not_found');
    }

    $data = [
      'listData' => $listData
    ];
    $this->template->set($data);
    $this->template->render('add');
  }

  private function runSave()
  {
    $post = $this->input->post();
    $id = isset($post['id']) ? $post['id'] : '';
    if (!is_string($id) || ($id !== '' && !$this->isId($id))) return $this->rejectJson('Data tidak valid.', 'invalid_input');
    $this->requirePermission($id === '' ? $this->addPermission : $this->managePermission);
    $this->auditData['action'] = $id === '' ? 'insert' : 'update';
    if ($id !== '') $this->auditData['id'] = (string) (int) $id;

    $nm_category = isset($post['nm_category']) ? $post['nm_category'] : null;
    $description = isset($post['description']) ? $post['description'] : '';
    if (!is_string($nm_category) || trim($nm_category) === '' || mb_strlen($nm_category) > 100 || !is_string($description) || mb_strlen($description) > 5000) {
      return $this->rejectJson('Data tidak valid.', 'invalid_input');
    }
    if ($id !== '' && $this->findCategory($id) === null) return $this->rejectJson('Data tidak ditemukan.', 'not_found');

    $last_by    = ($id !== '') ? 'updated_by' : 'created_by';
    $last_date  = ($id !== '') ? 'updated_date' : 'created_date';
    $label      = ($id !== '') ? 'Edit' : 'Add';

    $dataProcess = [
      'nm_category' => $nm_category,
      'description'	=> $description,
      $last_by	  => $this->id_user,
      $last_date	=> $this->datetime
    ];

    if ($this->writeCategory($dataProcess, $id)) {
      $status = array('pesan' => 'Success process data!', 'status' => 1);
      history($label . " category stok: " . $id);
    } else {
      $status = array('pesan' => 'Failed process data!', 'status' => 0);
    }
    echo json_encode($status);
  }

  private function runDelete()
  {
    $this->requirePermission($this->deletePermission);
    $id = $this->input->post('id');
    if (!$this->isId($id)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
    $this->auditData['id'] = (string) (int) $id;
    $this->auditData['action'] = 'delete';
    if ($this->findCategory($id) === null) return $this->rejectJson('Data tidak ditemukan.', 'not_found');

    $data = [
      'deleted_by' 	  => $this->id_user,
      'deleted_date' 	=> $this->datetime
    ];

    if ($this->writeCategory($data, (string) (int) $id)) {
      $status = array('pesan' => 'Success process data!', 'status' => 1);
      history("Delete category stok : " . $id);
    } else {
      $status = array('pesan' => 'Failed process data!', 'status' => 0);
    }
    echo json_encode($status);
  }
}
