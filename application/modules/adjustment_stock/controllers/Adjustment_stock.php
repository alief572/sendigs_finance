<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Adjustment_stock extends Admin_Controller
{
  use Document_activity_hook;

  //Permission
  protected $viewPermission   = 'Adjustment_Stock.View';
  protected $addPermission    = 'Adjustment_Stock.Add';
  protected $managePermission = 'Adjustment_Stock.Manage';
  protected $deletePermission = 'Adjustment_Stock.Delete';

  public function __construct()
  {
    parent::__construct();

    $this->load->library(array('upload', 'Image_lib'));
    $this->load->model(array(
      'Adjustment_stock/adjustment_stock_model'
    ));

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

  /** Satu event per request; gagal bila JSON {status} bukan 1, ada alasan yang tercatat, atau exception. Metadata hanya kode transaksi dan jenis, tanpa nominal. */
  private function audited($method, $label, $run)
  {
    $this->auditReason = null;
    $this->auditData = array();
    if (isset($this->load)) $this->load->library('Module_audit_recorder');
    if (isset($this->module_audit_recorder)) {
      if ($this->module_audit_recorder->begin('adjustment_stock', $method, array(), array('id', 'action', 'row_count', 'reason', 'outcome'))) {
        $this->startActivity('adjustment_stock', $method, function_exists('get_instance') && isset(get_instance()->uri) ? array(get_instance()->uri->segment(3)) : array());
      }
    }
    ob_start();
    try {
      $this->$run();
    } catch (Throwable $e) {
      ob_end_clean();
      $this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
      throw $e;
    }
    $output = ob_get_clean();
    echo $output;
    $json = json_decode($output, true);
    if ($this->auditReason !== null || (is_array($json) && isset($json['status']) && $json['status'] != 1)) {
      $this->completeAudit($label . ' ditolak', 0, array('reason' => $this->auditReason ?: 'rejected', 'outcome' => 'rejected'));
      return;
    }
    $this->completeAudit($label, 1, array('outcome' => 'success'));
  }

  /** Cukup salah satu izin; penolakan dicatat karena restrict() mengakhiri request. */
  private function requireAny($permissions)
  {
    foreach ($permissions as $permission) {
      if (has_permission($permission)) return;
    }
    $this->completeAudit('Akses adjustment stok ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
    $this->auth->restrict($permissions[0]);
  }

  private function failPage($message, $code, $reason)
  {
    $this->completeAudit('Input adjustment stok ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
    return show_error($message, $code);
  }

  private function rejectInput()
  {
    return $this->failPage('Permintaan tidak valid.', 400, 'invalid_input');
  }

  private function rejectJson($message, $reason)
  {
    $this->auditReason = $reason;
    echo json_encode(array('pesan' => $message, 'status' => 0));
  }

  private function auditId($value)
  {
    if (is_scalar($value) && preg_match('/^[A-Za-z0-9_\-]{1,64}$/', (string) $value)) $this->auditData['id'] = (string) $value;
  }

  private function isId($value)
  {
    return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/', (string) $value) === 1;
  }

  /** Teks dari POST: '' bila tidak dikirim, null bila bukan string atau terlalu panjang. */
  private function postText($data, $key, $max)
  {
    if (!isset($data[$key])) return '';
    return (is_string($data[$key]) && strlen($data[$key]) <= $max) ? $data[$key] : null;
  }

  //============================================= ENDPOINT =============================================

  public function index()
  {
    $this->audited(__FUNCTION__, 'Membuka daftar adjustment stok', 'runIndex');
  }

  public function data_side_adjustment()
  {
    $this->audited(__FUNCTION__, 'Data adjustment stok', 'runDataSide');
  }

  public function add()
  {
    $this->audited(__FUNCTION__, $this->input->post() ? 'Simpan adjustment stok' : 'Membuka form adjustment stok', 'runAdd');
  }

  public function get_stock()
  {
    $this->audited(__FUNCTION__, 'Cek stok adjustment', 'runGetStock');
  }

  public function list_gudang_ke()
  {
    $this->audited(__FUNCTION__, 'Daftar gudang tujuan adjustment', 'runListGudangKe');
  }

  public function list_material()
  {
    $this->audited(__FUNCTION__, 'Daftar barang adjustment', 'runListMaterial');
  }

  public function list_material_stock()
  {
    $this->audited(__FUNCTION__, 'Daftar barang stok gudang adjustment', 'runListMaterialStock');
  }

  private function runIndex()
  {
    $this->requireAny(array($this->viewPermission));
    $session  = $this->session->userdata('app_session');

    $material  = $this->db->order_by('stock_name', 'asc')->get_where('accessories', array('deleted_date' => NULL))->result_array();
    $data = array(
      'material'    => $material,
    );

    history("View index adjustment stok");
    $this->template->title('Warehouse Stok >> Adjustment');
    $this->template->render('index', $data);
  }

  private function runDataSide()
  {
    $this->requireAny(array($this->viewPermission));
    $type     = isset($_REQUEST['type']) ? $_REQUEST['type'] : '0';
    $material = isset($_REQUEST['code_lv4']) ? $_REQUEST['code_lv4'] : '0';
    if (!in_array($type, array('0', 'plus', 'minus', 'mutasi'), true) || !$this->isId($material)) {
      return $this->rejectInput();
    }
    $this->adjustment_stock_model->get_data_json_adjustment();
  }

  private function runAdd()
  {
    $this->requireAny(array($this->addPermission));

    if ($this->input->post()) {
      $data       = $this->input->post();
      $this->auditData['action'] = 'create';

      $adjustment_type   = isset($data['adjustment_type']) ? $data['adjustment_type'] : null;
      if (!in_array($adjustment_type, array('plus', 'minus', 'mutasi'), true)) {
        return $this->rejectJson('Tipe adjustment tidak valid.', 'invalid_input');
      }
      $this->auditData['action'] = $adjustment_type;

      $id_material       = isset($data['id_material']) ? $data['id_material'] : null;
      $no_ba             = $this->postText($data, 'no_ba', 255);
      $keterangan        = $this->postText($data, 'keterangan', 500);
      $qty_oke           = isset($data['qty_oke']) && is_string($data['qty_oke']) ? str_replace(',', '', $data['qty_oke']) : null;

      $id_gudang_dari_m   = isset($data['id_gudang_dari_m']) ? $data['id_gudang_dari_m'] : null;
      $id_gudang_ke_m     = isset($data['id_gudang_ke_m']) ? $data['id_gudang_ke_m'] : null;
      $pic_m              = $this->postText($data, 'pic_m', 100);
      $id_gudang_ke       = isset($data['id_gudang_ke']) ? $data['id_gudang_ke'] : null;
      $pic                = $this->postText($data, 'pic', 100);

      if (
        !$this->isId($id_material) || $no_ba === null || trim($no_ba) === '' || $keterangan === null || $pic_m === null || $pic === null
        || $qty_oke === null || preg_match('/^[0-9]{1,12}(\.[0-9]{1,4})?$/', $qty_oke) !== 1 || (float) $qty_oke <= 0
      ) {
        return $this->rejectJson('Data adjustment tidak valid. Periksa barang, qty, dan No BA.', 'invalid_input');
      }
      if ($adjustment_type == 'mutasi') {
        if (!$this->isId($id_gudang_dari_m) || !$this->isId($id_gudang_ke_m) || (int) $id_gudang_dari_m === (int) $id_gudang_ke_m) {
          return $this->rejectJson('Gudang asal dan tujuan mutasi tidak valid.', 'invalid_input');
        }
      } elseif (!$this->isId($id_gudang_ke)) {
        return $this->rejectJson('Gudang adjustment tidak valid.', 'invalid_input');
      }

      // Barang dan gudang harus ada dan aktif, sama seperti pilihan yang ditampilkan di form.
      if (!$this->db->get_where('accessories', array('id' => (int) $id_material, 'deleted_date' => NULL))->row()) {
        return $this->rejectJson('Barang tidak ditemukan.', 'material_not_found');
      }
      $gudangStok = array('desc' => 'stok', 'status' => 'Y');
      $gudangOk = true;
      if ($adjustment_type == 'mutasi') {
        $gudangOk = $this->db->get_where('warehouse', array('id' => (int) $id_gudang_dari_m) + $gudangStok)->row()
          && $this->db->get_where('warehouse', array('id' => (int) $id_gudang_ke_m, 'status' => 'Y'))->row();
      } else {
        $gudangOk = $this->db->get_where('warehouse', array('id' => (int) $id_gudang_ke) + $gudangStok)->row();
      }
      if (!$gudangOk) {
        return $this->rejectJson('Gudang tidak ditemukan.', 'warehouse_not_found');
      }

      $id_gudang_dari_m   = ($adjustment_type == 'mutasi') ? (int) $id_gudang_dari_m : null;
      $id_gudang_ke_m     = ($adjustment_type == 'mutasi') ? (int) $id_gudang_ke_m : null;
      $kd_gudang_dari_m   = (!empty($id_gudang_dari_m)) ? get_name('warehouse', 'kd_gudang', 'id', $id_gudang_dari_m) : NULL;
      $kd_gudang_ke_m     = (!empty($id_gudang_ke_m)) ? get_name('warehouse', 'kd_gudang', 'id', $id_gudang_ke_m) : NULL;
      $id_gudang_ke       = ($adjustment_type == 'mutasi') ? null : (int) $id_gudang_ke;
      $kd_gudang_ke       = (!empty($id_gudang_ke)) ? get_name('warehouse', 'kd_gudang', 'id', $id_gudang_ke) : NULL;
      $id_material        = (int) $id_material;
      $nm_material        = get_name('accessories', 'stock_name', 'id', $id_material);

      //MUTASI memindahkan dari gudang asal ke tujuan; PLUS/MINUS hanya menyentuh gudang tujuan.
      if ($adjustment_type == 'mutasi') {
        $id_gudang_dari = $id_gudang_dari_m;
        $id_gudang_ke   = $id_gudang_ke_m;
      } else {
        $id_gudang_dari = NULL;
      }

      $ArrStock[0]['id']  = $id_material;
      $ArrStock[0]['qty'] = $qty_oke;

      // Header, detail, dan perpindahan stok satu transaksi; sukses hanya setelah commit berhasil.
      if (!$this->db->trans_begin()) {
        return $this->rejectJson('Save process failed. Please try again later ...', 'write_failed');
      }
      try {
        $Ym       = date('ym');

        $srcMtr        = "SELECT MAX(kode_trans) as maxP FROM warehouse_adjustment WHERE kode_trans LIKE 'TRA" . $Ym . "%' ";
        $resultMtr    = $this->db->query($srcMtr)->result_array();
        $angkaUrut2    = $resultMtr[0]['maxP'];
        $urutan2      = (int)substr($angkaUrut2, 7, 4);
        $urutan2++;
        $urut2        = sprintf('%04s', $urutan2);
        $kode_trans    = "TRA" . $Ym . $urut2;

        $ArrHeader = array(
          'kode_trans'         => $kode_trans,
          'category'           => 'adjustment stock',
          'tanggal'           => date('Y-m-d'),
          'adjustment_type'   => $adjustment_type,
          'jumlah_mat'         => $qty_oke,
          'id_gudang_dari'     => ($adjustment_type == 'mutasi') ? $id_gudang_dari_m : NULL,
          'kd_gudang_dari'     => ($adjustment_type == 'mutasi') ? $kd_gudang_dari_m : 'ADJUSTMENT ' . strtoupper($adjustment_type),
          'id_gudang_ke'       => ($adjustment_type == 'mutasi') ? $id_gudang_ke_m : $id_gudang_ke,
          'kd_gudang_ke'       => ($adjustment_type == 'mutasi') ? $kd_gudang_ke_m : $kd_gudang_ke,
          'pic'               => ($adjustment_type == 'mutasi') ? $pic_m : $pic,
          'note'               => $keterangan,
          'checked'           => 'Y',
          'created_by'         => $this->id_user,
          'created_date'       => $this->datetime,
          'checked_by'         => $this->id_user,
          'checked_date'       => $this->datetime
        );

        $ArrDetail = array(
          'kode_trans'       => $kode_trans,
          'id_material'     => $id_material,
          'nm_material'     => $nm_material,
          'qty_order'       => $qty_oke,
          'qty_oke'         => $qty_oke,
          'no_ba'           => $no_ba,
          'keterangan'       => $keterangan,
          'update_by'       => $this->id_user,
          'update_date'     => $this->datetime,
          'check_qty_oke'   => $qty_oke,
          'check_keterangan'   => $keterangan
        );

        if ($this->db->insert('warehouse_adjustment', $ArrHeader) === false || $this->db->insert('warehouse_adjustment_detail', $ArrDetail) === false) {
          $this->auditReason = 'write_failed';
        } else {
          move_warehouse_stok_adjustment($ArrStock, $id_gudang_dari, $id_gudang_ke, $kode_trans, $adjustment_type);
        }

        if ($this->auditReason === null) {
          if ($this->db->trans_status() === false) {
            $this->auditReason = 'write_failed';
          } elseif (!$this->db->trans_commit()) {
            $this->auditReason = 'commit_failed';
          }
        }
      } catch (Throwable $e) {
        $this->db->trans_rollback();
        throw $e;
      }

      if ($this->auditReason !== null) {
        $this->db->trans_rollback();
        $Arr_Data  = array(
          'pesan'    => 'Save process failed. Please try again later ...',
          'status'  => 0
        );
      } else {
        $this->auditId($kode_trans);
        $Arr_Data  = array(
          'pesan'    => 'Save process success. Thanks ...',
          'status'  => 1
        );
        history("Adjustment barang stok " . $adjustment_type . " : " . $kode_trans);
      }
      echo json_encode($Arr_Data);
    } else {

      $gudang  = $this->db->order_by('urut', 'asc')->get_where('warehouse', array('desc' => 'stok', 'status' => 'Y'))->result_array();
      $data = array(
        'gudang'    => $gudang,
      );

      $this->template->title('Add Adjustment');
      $this->template->render('add', $data);
    }
  }

  private function runGetStock()
  {
    $this->requireAny(array($this->viewPermission, $this->addPermission));
    $material = $this->uri->segment(3);
    $gudang    = $this->uri->segment(4);
    $unit    = $this->uri->segment(5);

    if (
      !is_string($material) || preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $material) !== 1 || !$this->isId($gudang)
      || ($unit !== null && $unit !== '' && (!is_string($unit) || preg_match('/_(unit|packing)$/', $unit) !== 1 || strlen($unit) > 64))
    ) {
      return $this->rejectInput();
    }
    $this->auditData['id'] = (string) (int) $gudang;

    $suffix = ($unit === null || $unit === '') ? '' : substr($unit, strrpos($unit, '_') + 1);

    $restSup  = $this->db->query("SELECT satuan_packing, unit FROM ms_material WHERE code_material = ?", array($material))->result();
    if (empty($restSup)) {
      return $this->failPage('Barang tidak ditemukan.', 404, 'not_found');
    }

    if ($gudang == '1') {
      if (empty($unit)) {
        $stock = get_stock_material_packing($material, $gudang);
      }
      if (!empty($unit)) {
        if ($suffix == 'unit') {
          $stock = get_stock_material($material, $gudang);
        }
        if ($suffix == 'packing') {
          $stock = get_stock_material_packing($material, $gudang);
        }
      }

      $option  = "<option value='" . html_escape($restSup[0]->satuan_packing) . "_packing'>" . html_escape(strtoupper($restSup[0]->satuan_packing)) . " (Packing)</option>";
      $option  .= "<option value='" . html_escape($restSup[0]->unit) . "_unit'>" . html_escape(strtoupper($restSup[0]->unit)) . " (Unit)</option>";

      $tanda = "packing";
    }

    if ($gudang != '1') {
      $stock = get_stock_material($material, $gudang);

      $option  = "<option value='" . html_escape($restSup[0]->unit) . "_unit'>" . html_escape(strtoupper($restSup[0]->unit)) . " (Unit)</option>";

      $tanda = "unit";
    }

    $this->auditData['row_count'] = 1;
    echo json_encode(array(
      'stock'      => floatval($stock),
      'option'    => $option,
      'tanda'      => $tanda
    ));
  }

  private function runListGudangKe()
  {
    $this->requireAny(array($this->viewPermission, $this->addPermission));
    $gudang    = $this->input->post('gudang');
    $tandax    = $this->input->post('tandax');

    if (!$this->isId($gudang) || ($tandax !== null && (!is_string($tandax) || preg_match('/^[A-Za-z]{0,20}$/', $tandax) !== 1))) {
      return $this->rejectInput();
    }
    $this->auditData['id'] = (string) (int) $gudang;

    $Q_result = array();
    if ($gudang <> '0') {
      if ($tandax == 'MOVE') {
        $Q_result  = $this->db->query("SELECT id, kd_gudang, nm_gudang FROM warehouse WHERE id != ? AND status = 'Y' ORDER BY urut ASC", array((int) $gudang))->result();
      } else {
        $restIpp  = $this->db->query("SELECT b.urut2 FROM  warehouse b WHERE b.id = ? LIMIT 1", array((int) $gudang))->result();
        if (!empty($restIpp)) {
          $Q_result  = $this->db->query("SELECT id, kd_gudang, nm_gudang FROM warehouse WHERE urut2 > ? ORDER BY urut ASC", array((int) $restIpp[0]->urut2))->result();
        }
      }

      $Opt     = (!empty($Q_result)) ? 'Select An Warehouse' : 'List Empty - Not Found';
    }
    if ($gudang == '0') {
      $Opt = 'List Empty';
    }

    $this->auditData['row_count'] = count($Q_result);
    $option = "<option value='0'>" . $Opt . "</option>";
    foreach ($Q_result as $row) {
      $option .= "<option value='" . (int) $row->id . "'>" . html_escape(strtoupper($row->nm_gudang)) . "</option>";
    }
    echo json_encode(array(
      'option' => $option
    ));
  }

  private function runListMaterial()
  {
    $this->requireAny(array($this->viewPermission, $this->addPermission));

    $Q_result  = $this->db->order_by('stock_name', 'asc')->get_where('accessories', array('deleted_date' => NULL))->result();
    $this->auditData['row_count'] = count($Q_result);
    $option = "<option value='0'>Select Barang</option>";
    foreach ($Q_result as $row) {
      $option .= "<option value='" . (int) $row->id . "'>" . html_escape($row->stock_name) . "</option>";
    }
    echo json_encode(array(
      'option' => $option
    ));
  }

  private function runListMaterialStock()
  {
    $this->requireAny(array($this->viewPermission, $this->addPermission));
    $gudang    = $this->input->post('gudang');
    if (!$this->isId($gudang)) {
      return $this->rejectInput();
    }
    $this->auditData['id'] = (string) (int) $gudang;
    $Q_result  = $this->db->select('a.id_material, b.nama AS nm_material')->order_by('b.nama', 'asc')->join('new_inventory_4 b', 'a.id_material=b.code_lv4', 'inner')->get_where('warehouse_stock a', array('a.id_gudang' => (int) $gudang))->result();
    $this->auditData['row_count'] = count($Q_result);
    $option = "<option value='0'>Select Material</option>";
    foreach ($Q_result as $row) {
      $option .= "<option value='" . html_escape($row->id_material) . "'>" . html_escape(strtoupper($row->nm_material)) . "</option>";
    }
    echo json_encode(array(
      'option' => $option
    ));
  }
}
