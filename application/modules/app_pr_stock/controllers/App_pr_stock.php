<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class App_pr_stock extends Admin_Controller
{
	use Document_activity_hook;

  //Permission
  protected $viewPermission   = 'Approval_PR_Stock.View';
  protected $addPermission    = 'Approval_PR_Stock.Add';
  protected $managePermission = 'Approval_PR_Stock.Manage';
  protected $deletePermission = 'Approval_PR_Stock.Delete';

  protected $viewPermission1   = 'Approval_PR_Stok_Head.View';
  protected $addPermission1    = 'Approval_PR_Stok_Head.Add';
  protected $managePermission1 = 'Approval_PR_Stok_Head.Manage';
  protected $deletePermission1 = 'Approval_PR_Stok_Head.Delete';

  protected $viewPermission2   = 'Approval_PR_Stock_Cost_Control.View';
  protected $addPermission2    = 'Approval_PR_Stock_Cost_Control.Add';
  protected $managePermission2 = 'Approval_PR_Stock_Cost_Control.Manage';
  protected $deletePermission2 = 'Approval_PR_Stock_Cost_Control.Delete';

  protected $viewPermission3   = 'Approval_PR_Stock_Management.View';
  protected $addPermission3    = 'Approval_PR_Stock_Management.Add';
  protected $managePermission3 = 'Approval_PR_Stock_Management.Manage';
  protected $deletePermission3 = 'Approval_PR_Stock_Management.Delete';

  protected $id_user;
  protected $datetime;

  public function __construct()
  {
    parent::__construct();

    $this->load->model(array('App_pr_stock/app_pr_stock_model'));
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

  private function auditId($key, $value)
  {
    if (is_scalar($value) && preg_match('/^[A-Za-z0-9_\-]{1,64}$/', (string) $value)) $this->auditData[$key] = (string) $value;
  }

  /** Satu event per request; hasil ditentukan dari JSON {status} yang dibalas, selain itu berhasil. */
  private function audited($method, $label, $run, $args = array())
  {
    $this->auditReason = null;
    $this->auditData = array();
    if (isset($this->load)) $this->load->library('Module_audit_recorder');
    if (isset($this->module_audit_recorder)) {
      if ($this->module_audit_recorder->begin('app_pr_stock', $method, array(), array('id', 'item_id', 'level', 'action', 'row_count', 'reason', 'outcome'))) {
        $this->startActivity('app_pr_stock', $method, $args);
      }
    }
    ob_start();
    try {
      $this->$run(...$args);
    } catch (Throwable $e) {
      ob_end_clean();
      $this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
      throw $e;
    }
    $output = ob_get_clean();
    echo $output;
    $json = json_decode($output, true);
    if (is_array($json) && isset($json['status']) && $json['status'] != 1) {
      $this->completeAudit($label . ' ditolak', 0, array('reason' => $this->auditReason ?: 'rejected', 'outcome' => 'rejected'));
      return;
    }
    $this->completeAudit($label, 1, array('outcome' => 'success'));
  }

  /** restrict() mengakhiri request, jadi penolakan dicatat lebih dulu. */
  private function guard($permission)
  {
    if (!has_permission($permission)) $this->completeAudit('Akses approval PR Stock ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
    $this->auth->restrict($permission);
  }

  private function failPage($message, $code, $reason)
  {
    $this->completeAudit('Membuka approval PR Stock ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
    return show_error($message, $code);
  }

  private function beginWrite()
  {
    if ($this->db->trans_begin()) return true;
    $this->auditReason = 'begin_failed';
    return false;
  }

  /** Commit bila semua tulis berhasil. */
  private function finishWrite()
  {
    if ($this->db->trans_status() === false) {
      $this->auditReason = 'write_failed';
    } elseif (!$this->db->trans_commit()) {
      $this->auditReason = 'commit_failed';
    }
    if ($this->auditReason === null) return true;
    $this->db->trans_rollback();
    return false;
  }

  //============================================= ENDPOINT =============================================

  public function index()
  {
    $this->audited(__FUNCTION__, 'Membuka daftar approval PR Stock', 'runIndex');
  }

  public function approval_head()
  {
    $this->audited(__FUNCTION__, 'Membuka daftar approval Head PR Stock', 'runApprovalHead');
  }

  public function approval_cost_control()
  {
    $this->audited(__FUNCTION__, 'Membuka daftar approval Cost Control PR Stock', 'runApprovalCostControl');
  }

  public function approval_management()
  {
    $this->audited(__FUNCTION__, 'Membuka daftar approval Management PR Stock', 'runApprovalManagement');
  }

  public function data_side_approval_pr_material()
  {
    $this->audited(__FUNCTION__, 'Data approval PR Stock', 'runData');
  }

  public function approval_planning($so_number = null)
  {
    $this->audited(__FUNCTION__, $this->input->post() ? 'Simpan planning PR Stock' : 'Membuka approval PR Stock', 'runApprovalPlanning', array($so_number));
  }

  public function detail_planning($so_number = null)
  {
    $this->audited(__FUNCTION__, 'Membuka detail PR Stock', 'runDetailPlanning', array($so_number));
  }

  public function process_approval_satuan()
  {
    $this->audited(__FUNCTION__, 'Approval item PR Stock', 'runApprovalSatuan');
  }

  public function process_approval_all()
  {
    $this->audited(__FUNCTION__, 'Approval PR Stock', 'runApprovalAll');
  }

  public function process_reject_all()
  {
    $this->audited(__FUNCTION__, 'Reject PR Stock', 'runRejectAll');
  }

  private function runIndex()
  {
    $this->guard($this->viewPermission);
    $session  = $this->session->userdata('app_session');

    history("View index approval pr stock");
    $this->template->title('Approval PR / PR Stock');
    $this->template->render('index');
  }

  private function runApprovalHead()
  {
    $this->guard($this->viewPermission1);
    $session  = $this->session->userdata('app_session');

    // history("View index approval pr stock");
    $this->template->title('Approval PR Stock - Head');
    $this->template->render('approval_head');
  }

  private function runApprovalCostControl()
  {
    $this->guard($this->viewPermission2);
    $session  = $this->session->userdata('app_session');

    // history("View index approval pr stock");
    $this->template->title('Approval PR Stock - Cost Control');
    $this->template->render('approval_cost_control');
  }

  private function runApprovalManagement()
  {
    $this->guard($this->viewPermission3);
    $session  = $this->session->userdata('app_session');

    // history("View index approval pr stock");
    $this->template->title('Approval PR Stock - Management');
    $this->template->render('approval_management');
  }

  private function runData()
  {
    $this->requireAny(array_merge($this->approverPermissions(), array($this->viewPermission)));
    $this->app_pr_stock_model->data_side_approval_pr_material();
  }

  /** Izin View level approval: 1 Head, 2 Cost Control, 3 Management; null bila level tidak dikenal. */
  private function levelPermission($level)
  {
    $map = array('1' => $this->viewPermission1, '2' => $this->viewPermission2, '3' => $this->viewPermission3);
    return (is_scalar($level) && isset($map[(string)$level])) ? $map[(string)$level] : null;
  }

  /** Cukup salah satu izin; bila tidak punya satu pun, ditolak lewat restrict(). */
  private function requireAny($permissions)
  {
    foreach ($permissions as $permission) {
      if (has_permission($permission)) return;
    }
    $this->guard($permissions[0]);
  }

  private function approverPermissions()
  {
    return array($this->viewPermission1, $this->viewPermission2, $this->viewPermission3);
  }

  private function isStockPr($so_number)
  {
    return is_string($so_number) && $so_number !== ''
      && $this->db->get_where('material_planning_base_on_produksi', array('so_number' => $so_number, 'category' => 'pr stok'))->row() !== null;
  }

  /** Semua id item harus milik dokumen tersebut. */
  private function ownsItems($so_number, $ids)
  {
    $owned = array_map('strval', array_column($this->db->get_where('material_planning_base_on_produksi_detail', array('so_number' => $so_number))->result_array(), 'id'));
    foreach ($ids as $id) {
      if (!is_scalar($id) || !in_array((string)$id, $owned, true)) return false;
    }
    return !empty($ids);
  }

  private function rejectJson($so_number)
  {
    $this->auditReason = 'invalid_input';
    echo json_encode(array('pesan' => 'Data tidak valid.', 'status' => 0, 'so_number' => is_scalar($so_number) ? $so_number : null));
  }

  private function runApprovalPlanning($so_number = null)
  {
    if ($this->input->post()) {
      $this->requireAny($this->approverPermissions());
      $data         = $this->input->post();
      $posted = $data['so_number'] ?? null;
      $this->auditId('id', $posted);
      $this->auditData['action'] = 'save';
      $rows = $data['detail'] ?? array();
      if (!$this->isStockPr($posted) || !is_array($rows) || ($rows && !$this->ownsItems($posted, array_column($rows, 'id')))) return $this->rejectJson($posted);
      $session      = $this->session->userdata('app_session');

      $so_number        = $data['so_number'];
      $tgl_dibutuhkan    = (!empty($data['tgl_dibutuhkan'])) ? date('Y-m-d', strtotime($data['tgl_dibutuhkan'])) : NULL;
      $detail            = $data['detail'];


      $ArrPlanningDetail = [];
      $SUM_USE = 0;
      $SUM_PROPOSE = 0;
      if (!empty($detail)) {
        foreach ($detail as $key => $value) {
          //Planning
          $use_stock = str_replace(',', '', $value['use_stock']);
          $propose = str_replace(',', '', $value['propose']);

          $ArrPlanningDetail[$key]['id'] = $value['id'];
          $ArrPlanningDetail[$key]['stock_free'] = $value['stock_free'];
          $ArrPlanningDetail[$key]['min_stock'] = $value['min_stok'];
          $ArrPlanningDetail[$key]['max_stock'] = $value['max_stok'];
          $ArrPlanningDetail[$key]['use_stock'] = $use_stock;
          $ArrPlanningDetail[$key]['propose_purchase'] = $propose;

          $SUM_USE += $use_stock;
          $SUM_PROPOSE += $propose;
        }
      }

      $ArrHeader = array(
        'tgl_dibutuhkan'  => $tgl_dibutuhkan,
        'qty_use_stok'  => $SUM_USE,
        'qty_propose'  => $SUM_PROPOSE,
        'updated_by'      => $this->id_user,
        'updated_date'    => $this->datetime
      );

      // print_r($ArrBOMDetail);
      // exit;

      if (!$this->beginWrite()) {
        echo json_encode(array('pesan' => 'Save gagal disimpan ...', 'status' => 0));
        return;
      }
      $this->db->where('so_number', $so_number);
      $this->db->update('material_planning_base_on_produksi', $ArrHeader);

      if (!empty($ArrPlanningDetail)) {
        $this->db->update_batch('material_planning_base_on_produksi_detail', $ArrPlanningDetail, 'id');
      }

      if (!$this->finishWrite()) {
        $Arr_Data  = array(
          'pesan'    => 'Save gagal disimpan ...',
          'status'  => 0
        );
      } else {
        $Arr_Data  = array(
          'pesan'    => 'Save berhasil disimpan. Thanks ...',
          'status'  => 1
        );
        history("Create material planning  : " . $so_number);
      }
      echo json_encode($Arr_Data);
    } else {
      $tingkat_approval = $this->uri->segment(4);
      $this->auditId('id', $so_number);
      $this->auditId('level', $tingkat_approval);
      $permission = $this->levelPermission($tingkat_approval);
      if ($permission === null) return $this->failPage('Level approval tidak valid.', 400, 'invalid_input');
      $this->guard($permission);
      if (!$this->isStockPr($so_number)) return $this->failPage('Data tidak ditemukan.', 404, 'not_found');

      $header     = $this->db
        ->select('a.*, b.due_date, c.nm_customer')
        ->join('so_internal b', 'a.so_number=b.so_number', 'left')
        ->join('customer c', 'a.id_customer=c.id_customer', 'left')
        ->get_where(
          'material_planning_base_on_produksi a',
          array(
            'a.so_number' => $so_number
          )
        )
        ->result_array();
      if ($header[0]['category'] == 'pr stok') {
        $detail     = $this->db
          ->select('a.*, b.max_stok, b.min_stok, b.stock_name AS nm_material, b.no_coa, b.nm_coa')
          ->join('accessories b', 'a.id_material=b.id', 'left')
          ->get_where(
            'material_planning_base_on_produksi_detail a',
            array(
              'a.so_number' => $so_number
            )
          )
          ->result_array();
      } else {
        $detail     = $this->db
          ->select('a.*, b.max_stok, b.min_stok, b.nama AS nm_material')
          ->join('new_inventory_4 b', 'a.id_material=b.code_lv4', 'left')
          ->get_where(
            'material_planning_base_on_produksi_detail a',
            array(
              'a.so_number' => $so_number
            )
          )
          ->result_array();
      }

      $ttl_pengajuan_pr = $this->app_pr_stock_model->ttl_pengajuan_pr($so_number);

      $data = [
        'so_number' => $so_number,
        'header' => $header,
        'detail' => $detail,
        'tingkat_approval' => $tingkat_approval,
        'GET_LEVEL4'   => get_inventory_lv4(),
        'GET_STOK_PUSAT' => getStokMaterial(1),
        'ttl_pengajuan_pr' => $ttl_pengajuan_pr->ttl_pr
      ];

      $posisi_approval = "";
      if ($tingkat_approval == "1") {
        $posisi_approval = "Approval PR Head";
      }
      if ($tingkat_approval == "2") {
        $posisi_approval = "Approval PR Cost Control";
      }
      if ($tingkat_approval == "3") {
        $posisi_approval = "Approval PR Management";
      }

      $this->template->title($posisi_approval . ' - ' . $so_number);
      $this->template->render('approval_planning', $data);
    }
  }

  private function runDetailPlanning($so_number = null)
  {
    $this->requireAny(array_merge($this->approverPermissions(), array($this->viewPermission)));
    if (!$this->isStockPr($so_number)) return $this->failPage('Data tidak ditemukan.', 404, 'not_found');
    $this->auditId('id', $so_number);
    $header     = $this->db
      ->select('a.*, b.due_date, c.nm_customer')
      ->join('so_internal b', 'a.so_number=b.so_number', 'left')
      ->join('customer c', 'a.id_customer=c.id_customer', 'left')
      ->get_where(
        'material_planning_base_on_produksi a',
        array(
          'a.so_number' => $so_number
        )
      )
      ->result_array();
    if ($header[0]['category'] == 'pr stok') {
      $detail     = $this->db
        ->select('a.*, b.max_stok, b.min_stok, b.stock_name AS nm_material, b.no_coa, b.nm_coa')
        ->join('accessories b', 'a.id_material=b.id', 'left')
        ->get_where(
          'material_planning_base_on_produksi_detail a',
          array(
            'a.so_number' => $so_number
          )
        )
        ->result_array();
    } else {
      $detail     = $this->db
        ->select('a.*, b.max_stok, b.min_stok, b.nama AS nm_material')
        ->join('new_inventory_4 b', 'a.id_material=b.code_lv4', 'left')
        ->get_where(
          'material_planning_base_on_produksi_detail a',
          array(
            'a.so_number' => $so_number
          )
        )
        ->result_array();
    }

    $ttl_pengajuan_pr = $this->app_pr_stock_model->ttl_pengajuan_pr($so_number);

    $data = [
      'so_number' => $so_number,
      'header' => $header,
      'detail' => $detail,
      'GET_LEVEL4'   => get_inventory_lv4(),
      'GET_STOK_PUSAT' => getStokMaterial(1),
      'ttl_pengajuan_pr' => $ttl_pengajuan_pr->ttl_pr
    ];

    $this->template->title('Detail - ' . $so_number);
    $this->template->render('detail_planning', $data);
  }

  private function runApprovalSatuan()
  {
    $data       = $this->input->post();
    $id          = $data['id'];
    $action      = $data['action'];
    $so_number  = $data['so_number'];
    $pr_rev      = str_replace(',', '', $data['pr_rev']);
    $this->auditId('id', $so_number);
    $this->auditId('item_id', $id);
    if (in_array($action, array('approve', 'reject'), true)) $this->auditData['action'] = $action;
    $this->guard($this->viewPermission3);
    if (!in_array($action, array('approve', 'reject'), true) || !$this->isStockPr($so_number) || !$this->ownsItems($so_number, array($id))) return $this->rejectJson($so_number);

    $ArrHeader = array(
      'propose_rev'  => ($action == 'approve') ? $pr_rev : NULL,
      'status_app'  => ($action == 'approve') ? 'Y' : 'D',
      'app_by'      => $this->id_user,
      'app_date'    => $this->datetime
    );

    // print_r($ArrBOMDetail);
    // exit;

    if (!$this->beginWrite()) {
      echo json_encode(array('pesan' => 'Process Failed !', 'status' => 0, 'so_number' => $so_number));
      return;
    }
    $this->db->where('id', $id);
    $this->db->update('material_planning_base_on_produksi_detail', $ArrHeader);

    if (!$this->finishWrite()) {
      $Arr_Data  = array(
        'pesan'    => 'Process Failed !',
        'status'  => 0,
        'so_number'  => $so_number
      );
    } else {
      $Arr_Data  = array(
        'pesan'    => 'Process Success !',
        'status'  => 1,
        'so_number'  => $so_number
      );
      history($action . " satuan pr stock  : " . $id);
    }
    echo json_encode($Arr_Data);
  }

  private function runApprovalAll()
  {
    $data       = $this->input->post();
    $check      = $data['check'] ?? array();
    $so_number  = $data['so_number'] ?? null;
    $tingkat_approval = $data['tingkat_approval'] ?? null;
    $this->auditId('id', $so_number);
    $this->auditId('level', $tingkat_approval);
    $this->auditData['action'] = 'approve';
    // Level menentukan nama kolom yang ditulis, jadi harus 1/2/3 dan sesuai izin.
    $permission = $this->levelPermission($tingkat_approval);
    if ($permission === null) return $this->rejectJson($so_number);
    $this->guard($permission);
    if (!$this->isStockPr($so_number) || ($tingkat_approval == '3' && (!is_array($check) || !$this->ownsItems($so_number, $check)))) return $this->rejectJson($so_number);

    if ($tingkat_approval == '3') $this->auditData['row_count'] = count($check);

    $ArrUpdateHeader = [];
    $ArrUpdate = [];
    if ($tingkat_approval == '3') :
      $ArrUpdateHeader = [
        'app_3' => 1,
        'app_3_by' => $this->auth->user_id(),
        'app_3_date' => date('Y-m-d H:i:s'),
        'app_post' => 4
      ];

      foreach ($check as $key => $value) {
        $ArrUpdate[$key]['id'] = $value;
        $ArrUpdate[$key]['status_app'] = 'Y';
        $ArrUpdate[$key]['app_by'] = $this->id_user;
        $ArrUpdate[$key]['app_date'] = $this->datetime;
      }
    else :
      $ArrUpdateHeader = [
        'app_' . $tingkat_approval => 1,
        'app_' . $tingkat_approval . '_by' => $this->auth->user_id(),
        'app_' . $tingkat_approval . '_date' => date('Y-m-d H:i:s'),
        'keterangan_' . $tingkat_approval => $data['keterangan_' . $tingkat_approval] ?? '',
        'app_post' => ($tingkat_approval == '2') ? 3 : 2
      ];
    endif;

    if (!$this->beginWrite()) {
      echo json_encode(array('pesan' => 'Process Failed !', 'status' => 0, 'so_number' => $so_number));
      return;
    }

    if (!empty($ArrUpdateHeader)) {
      $this->db->update('material_planning_base_on_produksi', $ArrUpdateHeader, ['so_number' => $so_number]);
    }
    if (!empty($ArrUpdate)) {
      $this->db->update_batch('material_planning_base_on_produksi_detail', $ArrUpdate, 'id');
    }


    if (!$this->finishWrite()) {
      $Arr_Data  = array(
        'pesan'    => 'Process Failed !',
        'status'  => 0,
        'so_number'  => $so_number
      );
    } else {
      $Arr_Data  = array(
        'pesan'    => 'Process Success !',
        'status'  => 1,
        'so_number'  => $so_number
      );
      history("Approve pr stock  : " . $so_number);
    }
    echo json_encode($Arr_Data);
  }

  private function runRejectAll()
  {
    $data       = $this->input->post();
    // $check      = $data['check'];
    $so_number  = $data['so_number'] ?? null;
    $tingkat_approval = $data['tingkat_approval'] ?? null;
    $this->auditId('id', $so_number);
    $this->auditId('level', $tingkat_approval);
    $this->auditData['action'] = 'reject';
    $permission = $this->levelPermission($tingkat_approval);
    if ($permission === null) return $this->rejectJson($so_number);
    $this->guard($permission);
    if (!$this->isStockPr($so_number)) return $this->rejectJson($so_number);

    if (!$this->beginWrite()) {
      echo json_encode(array('pesan' => 'Reject Failed !', 'status' => 0, 'so_number' => $so_number));
      return;
    }

    $ArrData = [
      'sts_reject' . $tingkat_approval => 1,
      'sts_reject' . $tingkat_approval . '_by' => $this->auth->user_id(),
      'sts_reject' . $tingkat_approval . '_date' => date('Y-m-d H:i:s'),
      'reject_reason' . $tingkat_approval => $data['reject_reason'] ?? '',
      'keterangan_' . $tingkat_approval => $data['keterangan_' . $tingkat_approval] ?? '',
      'app_post' => null,
      'rejected' => 1
    ];

    $this->db->update('material_planning_base_on_produksi', $ArrData, ['so_number' => $so_number]);

    // $this->db->update('material_planning_base_on_produksi', ['reject_status' => 1, 'reject_reason' => $data['reject_reason']], ['so_number' => $so_number]);



    if (!$this->finishWrite()) {
      $Arr_Data  = array(
        'pesan'    => 'Reject Failed !',
        'status'  => 0,
        'so_number'  => $so_number
      );
    } else {
      $Arr_Data  = array(
        'pesan'    => 'Reject Success !',
        'status'  => 1,
        'so_number'  => $so_number
      );
      history("Approve pr material  : " . $so_number);
    }
    echo json_encode($Arr_Data);
  }
}
