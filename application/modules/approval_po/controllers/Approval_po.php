<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Approval_po extends Admin_Controller
{
	use Document_activity_hook;

  //Permission
  protected $viewPermission   = 'Approval_PO.View';
  protected $addPermission    = 'Approval_PO.Add';
  protected $managePermission = 'Approval_PO.Manage';
  protected $deletePermission = 'Approval_PO.Delete';

  protected $hris;

  public function __construct()
  {
    parent::__construct();

    $this->load->model(array('Approval_po/Approval_po_model', 'Purchase_order/Pr_model'));
    date_default_timezone_set('Asia/Bangkok');

    // $this->id_user  = $this->auth->user_id();
    // $this->datetime = date('Y-m-d H:i:s');

    $this->hris = $this->load->database('hris', true);
  }

  private function beginAudit($method)
  {
    if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
    if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'begin')) {
      $started = $this->module_audit_recorder->begin('approval_po', $method, array('data' => array()), array('id', 'row_count', 'reason', 'outcome'));
      if ($started) $this->startActivity('approval_po', $method);
      return $started;
    }
    return false;
  }

  private function completeAudit($message, $status, $data = array())
  {
    if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'complete')) {
      return $this->module_audit_recorder->complete($message, $status, array('data' => $data, 'sql' => null) + $this->activityContext($status, $data));
    }
    return false;
  }

  private function auditRestrict($permission)
  {
    if (!has_permission($permission)) $this->completeAudit('Akses approval_po ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
    $this->auth->restrict($permission);
  }

  /** Halaman baca. Render yang mengembalikan 'reason' ditolak: 'invalid_input' = 400, lainnya 404. */
  private function auditedPage($method, $label, $render, $args = array(), $id = null, $ajax = false)
  {
    $this->beginAudit($method);
    $this->auditRestrict($this->viewPermission);
    try {
      $meta = call_user_func_array(array($this, $render), $args);
    } catch (Throwable $e) {
      $this->completeAudit('Membuka ' . $label . ' gagal', 0, array('reason' => ($e instanceof Error) ? 'exception' : 'query_failed', 'outcome' => 'failed'));
      throw $e;
    }
    $data = array('outcome' => 'rendered');
    if ($this->validId($id)) $data['id'] = (string)$id;
    if (isset($meta['reason'])) {
      $data['outcome'] = 'rejected';
      $data['reason'] = $meta['reason'];
      $this->completeAudit('Membuka ' . $label . ' ditolak', 0, $data);
      $code = ($meta['reason'] === 'invalid_input') ? 400 : 404;
      if ($ajax) {
        $this->output->set_status_header($code);
        return;
      }
      show_error($code === 400 ? 'Permintaan tidak valid.' : 'Data tidak ditemukan.', $code);
      return;
    }
    $this->completeAudit('Membuka ' . $label, 1, $data);
  }

  private function auditedWrite($method, $label, $permission, $run)
  {
    $this->beginAudit($method);
    $this->auditRestrict($permission);
    try {
      $result = $this->$run();
    } catch (Throwable $e) {
      $this->db->trans_rollback();
      $this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
      throw $e;
    }
    $data = array();
    if (isset($result['id']) && $this->validId($result['id'])) $data['id'] = (string)$result['id'];
    if (isset($result['row_count'])) $data['row_count'] = (int)$result['row_count'];
    if (!empty($result['reason'])) {
      $rejected = in_array($result['reason'], array('invalid_input', 'not_found'), true);
      $data['reason'] = $result['reason'];
      $data['outcome'] = $rejected ? 'rejected' : 'failed';
      $this->completeAudit($label . ($rejected ? ' ditolak' : ' gagal'), 0, $data);
      return;
    }
    $data['outcome'] = 'success';
    $this->completeAudit($label, 1, $data);
  }

  /** Menjalankan penulisan dalam satu transaksi terperiksa. Mengembalikan null atau kode kegagalan. */
  private function transact($write)
  {
    if (!$this->db->trans_begin()) return 'begin_failed';
    if (!$write() || $this->db->trans_status() === false) {
      $this->db->trans_rollback();
      return 'write_failed';
    }
    if (!$this->db->trans_commit()) {
      $this->db->trans_rollback();
      return 'commit_failed';
    }
    return null;
  }

  /** ID dari URL/POST: tanpa kutip/backslash karena beberapa query lama menggabungkannya ke SQL. */
  private function validId($value)
  {
    return is_scalar($value) && strlen((string)$value) <= 64 && preg_match('/^[^\'"\\\\]+$/', (string)$value) === 1;
  }

  private function rejectWrite($reason)
  {
    $this->output->set_status_header($reason === 'not_found' ? 404 : 400);
    echo json_encode(array('pesan' => $reason === 'not_found' ? 'Data tidak ditemukan.' : 'Data tidak valid.', 'status' => 0));
    return array('reason' => $reason);
  }

  private function respond($reason, $okMessage, $failMessage, $extra, $id, $rows = null)
  {
    echo json_encode(array('pesan' => $reason === null ? $okMessage : $failMessage, 'status' => $reason === null ? 1 : 0) + $extra);
    return array('reason' => $reason, 'id' => $id, 'row_count' => $rows);
  }

  /** Id item planning yang benar-benar milik SO tersebut. */
  private function planningIds($so_number)
  {
    $rows = $this->db->get_where('material_planning_base_on_produksi_detail', array('so_number' => $so_number))->result_array();
    return array_map('strval', array_column($rows, 'id'));
  }

  public function index()
  {
    $this->auditedPage(__FUNCTION__, 'daftar approval PO', 'renderIndex');
  }

  private function renderIndex()
  {
    history("View index approval pr material");
    $this->template->title('Approval PO');
    $this->template->render('index');
  }

  public function data_side_approval_pr_material()
  {
    $this->auditedPage(__FUNCTION__, 'data approval PO', 'renderDataSide', array(), null, true);
  }

  private function renderDataSide()
  {
    $r = $_REQUEST;
    $number = function ($v) { return is_scalar($v) && ctype_digit((string)$v); };
    if (!isset($r['search']['value'], $r['order'][0]['column'], $r['order'][0]['dir'], $r['start'], $r['length'], $r['draw'])
      || !is_string($r['search']['value']) || !in_array($r['order'][0]['dir'], array('asc', 'desc'), true)
      || !$number($r['start']) || !$number($r['length']) || (int)$r['length'] < 1 || !$number($r['draw'])) {
      return array('reason' => 'invalid_input');
    }
    $_REQUEST += array('product' => '0', 'costcenter' => '0');
    $this->Approval_po_model->data_side_approval_pr_material();
  }

  public function approval_planning($so_number = null)
  {
    if ($this->input->post()) {
      $this->auditedWrite(__FUNCTION__, 'Simpan approval planning material', $this->managePermission, 'runSavePlanning');
    } else {
      $this->auditedPage(__FUNCTION__, 'approval planning material', 'renderPlanning', array($so_number), $so_number);
    }
  }

  private function runSavePlanning()
  {
      $data         = $this->input->post();
      $so_number        = $data['so_number'] ?? null;
      $items = $data['detail'] ?? array();
      if (!$this->validId($so_number) || !is_array($items)) return $this->rejectWrite('invalid_input');
      if (!$this->db->get_where('material_planning_base_on_produksi', array('so_number' => $so_number))->row()) return $this->rejectWrite('not_found');
      $owned = $this->planningIds($so_number);
      foreach ($items as $item) {
        if (!isset($item['id'], $item['stock_free'], $item['min_stok'], $item['max_stok'], $item['use_stock'], $item['propose'])
          || !in_array((string)$item['id'], $owned, true)
          || !is_numeric(str_replace(',', '', $item['use_stock'])) || !is_numeric(str_replace(',', '', $item['propose']))) {
          return $this->rejectWrite('invalid_input');
        }
      }
      $tgl_dibutuhkan    = (!empty($data['tgl_dibutuhkan'])) ? date('Y-m-d', strtotime($data['tgl_dibutuhkan'])) : NULL;
      $detail            = $items;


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
        'updated_by'      => $this->id_user ?? null,
        'updated_date'    => $this->datetime ?? null
      );

      $reason = $this->transact(function () use ($so_number, $ArrHeader, $ArrPlanningDetail) {
        $this->db->where('so_number', $so_number);
        if (!$this->db->update('material_planning_base_on_produksi', $ArrHeader)) return false;
        // update_batch mengembalikan jumlah baris terdampak; 0 (data sama) bukan kegagalan.
        return empty($ArrPlanningDetail) || $this->db->update_batch('material_planning_base_on_produksi_detail', $ArrPlanningDetail, 'id') !== false;
      });
      if ($reason === null) history("Create material planning  : " . $so_number);
      return $this->respond($reason, 'Save berhasil disimpan. Thanks ...', 'Save gagal disimpan ...', array(), $so_number, count($ArrPlanningDetail));
  }

  private function renderPlanning($so_number)
  {
    if (!$this->validId($so_number)) return array('reason' => 'invalid_input');
    return $this->renderPlanningPage($so_number, 'approval_planning', 'Approval PR - ');
  }

  private function renderPlanningPage($so_number, $view, $title)
  {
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
    if (empty($header)) return array('reason' => 'not_found');
    $detail     = $this->db
      ->select('a.*, b.max_stok, b.min_stok')
      ->join('new_inventory_4 b', 'a.id_material=b.code_lv4', 'left')
      ->get_where(
        'material_planning_base_on_produksi_detail a',
        array(
          'a.so_number' => $so_number
        )
      )
      ->result_array();

    $data = [
      'so_number' => $so_number,
      'header' => $header,
      'detail' => $detail,
      'GET_LEVEL4'   => get_inventory_lv4(),
      'GET_STOK_PUSAT' => getStokMaterial(1)
    ];

    $this->template->title($title . $so_number);
    $this->template->render($view, $data);
  }

  public function detail_planning($so_number = null)
  {
    $this->auditedPage(__FUNCTION__, 'detail planning material', 'renderDetailPlanning', array($so_number), $so_number);
  }

  private function renderDetailPlanning($so_number)
  {
    if (!$this->validId($so_number)) return array('reason' => 'invalid_input');
    return $this->renderPlanningPage($so_number, 'detail_planning', 'Detail PR - ');
  }

  public function process_approval_satuan()
  {
    $this->auditedWrite(__FUNCTION__, 'Proses approval item PR material', $this->managePermission, 'runApprovalSatuan');
  }

  private function runApprovalSatuan()
  {
    $data       = $this->input->post();
    $id          = $data['id'] ?? null;
    $action      = $data['action'] ?? null;
    $so_number  = $data['so_number'] ?? null;
    $pr_rev      = $data['pr_rev'] ?? null;
    if (!$this->validId($id) || !$this->validId($so_number) || !in_array($action, array('approve', 'reject'), true)
      || ($action === 'approve' && !is_numeric(str_replace(',', '', (string)$pr_rev)))) return $this->rejectWrite('invalid_input');
    if (!in_array((string)$id, $this->planningIds($so_number), true)) return $this->rejectWrite('not_found');

    $ArrHeader = array(
      'propose_rev'  => ($action == 'approve') ? $pr_rev : NULL,
      'status_app'  => ($action == 'approve') ? 'Y' : 'D',
      'app_by'      => $this->id_user ?? null,
      'app_date'    => $this->datetime ?? null
    );

    $reason = $this->transact(function () use ($id, $ArrHeader) {
      $this->db->where('id', $id);
      return (bool)$this->db->update('material_planning_base_on_produksi_detail', $ArrHeader);
    });
    if ($reason === null) history($action . " satuan pr material  : " . $id);
    return $this->respond($reason, 'Process Success !', 'Process Failed !', array('so_number' => $so_number), $id);
  }

  public function process_approval_all()
  {
    $this->auditedWrite(__FUNCTION__, 'Approve PR material', $this->managePermission, 'runApprovalAll');
  }

  private function runApprovalAll()
  {
    $data       = $this->input->post();
    $check      = $data['check'] ?? null;
    $so_number  = $data['so_number'] ?? null;
    if (!$this->validId($so_number) || !is_array($check) || empty($check)) return $this->rejectWrite('invalid_input');
    $owned = $this->planningIds($so_number);
    if (empty($owned)) return $this->rejectWrite('not_found');

    $ArrUpdate = [];
    foreach ($check as $key => $value) {
      if (!$this->validId($value) || !in_array((string)$value, $owned, true)) return $this->rejectWrite('invalid_input');
      $propose = str_replace(',', '', (string)($data['pr_rev_' . $value] ?? ''));
      if (!is_numeric($propose)) return $this->rejectWrite('invalid_input');
      $ArrUpdate[$key]['id'] = $value;
      $ArrUpdate[$key]['propose_rev'] = $propose;
      $ArrUpdate[$key]['status_app'] = 'Y';
      $ArrUpdate[$key]['app_by'] = $this->id_user ?? null;
      $ArrUpdate[$key]['app_date'] = $this->datetime ?? null;
    }

    $reason = $this->transact(function () use ($ArrUpdate) {
      return $this->db->update_batch('material_planning_base_on_produksi_detail', $ArrUpdate, 'id') !== false;
    });
    if ($reason === null) history("Approve pr material  : " . $so_number);
    return $this->respond($reason, 'Process Success !', 'Process Failed !', array('so_number' => $so_number), $so_number, count($ArrUpdate));
  }

  public function View($id = null)
  {
    $this->auditedPage(__FUNCTION__, 'detail PR material', 'renderView', array($id), $id);
  }

  private function renderView($id)
  {
    if (!$this->validId($id)) return array('reason' => 'invalid_input');
    $this->template->page_icon('fa fa-pencil');
    $header = $this->db->query("SELECT a.*, c.nm_customer, b.nm_lengkap AS nama_user FROM material_planning_base_on_produksi a LEFT JOIN users b ON b.id_user = a.booking_by LEFT JOIN customer c ON c.id_customer = a.id_customer WHERE a.so_number = '$id' ")->result();
    if (empty($header)) return array('reason' => 'not_found');
    $detail     = $this->db
      ->select('a.*, b.nama as nm_product, b.max_stok, b.min_stok')
      ->join('new_inventory_4 b', 'a.id_material=b.code_lv4', 'left')
      ->get_where(
        'material_planning_base_on_produksi_detail a',
        array(
          'a.so_number' => $id
        )
      )
      ->result_array();
    $data = [
      'header' => $header,
      'detail' => $detail
    ];
    $this->template->set('results', $data);
    $this->template->title('View P.R');
    $this->template->render('View');
  }

  public function po_approval($no_po = null)
  {
    $this->auditedPage(__FUNCTION__, 'form approval PO', 'renderPoApproval', array($no_po), $no_po);
  }

  private function renderPoApproval($no_po)
  {
    if (!$this->validId($no_po)) return array('reason' => 'invalid_input');
    $header_po = $this->db->get_where('tr_purchase_order', ['no_po' => $no_po])->row();
    if (!$header_po) return array('reason' => 'not_found');
    // $getparam = explode(";", $_GET['param']);

    // $getso = $this->Pr_model->get_where_in('so_number', $getparam, 'material_planning_base_on_produksi');
    // $getitemso = $this->Pr_model->get_where_in('so_number', $getparam, 'material_planning_base_on_produksi_detail');

    // $getitemso = $this->db->select("x.*, a.propose_purchase, (b.qty_stock - b.qty_booking) AS avl_stock, c.code as code, d.id_stock as code1, c.nama as nm_material, d.stock_name as nm_material1, c.konversi, d.konversi as konversi1, e.code as satuan, f.code as satuan1");
    // $getitemso = $this->db->from('material_planning_base_on_produksi_detail a');
    // $getitemso = $this->db->join('dt_trans_po x', 'x.idpr = a.id');
    // $getitemso = $this->db->join('warehouse_stock b', 'b.id_material = a.id_material', 'left');
    // $getitemso = $this->db->join('new_inventory_4 c', 'c.code_lv4 = a.id_material', 'left');
    // $getitemso = $this->db->join('accessories d', 'd.id = a.id_material', 'left');
    // $getitemso = $this->db->join('ms_satuan e', 'e.id = c.id_unit', 'left');
    // $getitemso = $this->db->join('ms_satuan f', 'f.id = d.id_unit', 'left');
    // $getitemso = $this->db->where_in('x.no_po', $no_po);
    // $getitemso = $this->db->group_by('a.id');
    // $getitemso = $this->db->get()->result();

    $getitemso = $this->db->query("
			SELECT 
				a.id as id,
				a.idpr as idpr,
				a.no_po as no_po,
				a.idmaterial as idmaterial,
				a.qty as qty,
				a.hargasatuan as hargasatuan,
				a.jumlahharga as jumlahharga,
				a.kode_barang as kode_barang,
				a.ppn as ppn,
				a.ppn_persen as ppn_persen,
				a.harga_total as harga_total,
				a.tipe as tipe_pr,
				a.keterangan as keterangan,
				(b.qty_stock - b.qty_booking) AS avl_stock, 
				if(c.code IS NULL, d.id_stock, c.code) as code, 
				'' as code1, 
				if(c.nama IS NULL, d.stock_name, c.nama) as nm_material, 
				'' as nm_material1, 
				e.propose_purchase as propose_purchase,
        if(c.konversi IS NULL, 1, c.konversi) as konversi,
        '0' as konversi1,
        f.code as satuan,
        '' as satuan1,
        a.description as description,
        a.note as note,
        a.persen_disc as persen_disc,
        a.nilai_disc as nilai_disc,
        g.code as packing_unit,
        h.code as packing_unit2
			FROM
				dt_trans_po a
				LEFT JOIN warehouse_stock b ON b.id_material = a.idmaterial
				LEFT JOIN new_inventory_4 c ON c.code_lv4 = a.idmaterial
        LEFT JOIN accessories d ON d.id = a.idmaterial
				JOIN material_planning_base_on_produksi_detail e ON e.id = a.idpr
        LEFT JOIN ms_satuan f ON f.id = COALESCE(c.id_unit, d.id_unit)
        LEFT JOIN ms_satuan g ON g.id = c.id_unit_packing
        LEFT JOIN ms_satuan h ON h.id = d.id_unit_gudang
			WHERE
				a.no_po IN ('" . str_replace(",", "','", $no_po) . "') AND
				(a.tipe IS NULL OR a.tipe = '')
      GROUP BY a.id

			UNION ALL

			SELECT 
				a.id as id,
				a.idpr as idpr,
				a.no_po as no_po,
				'' as idmaterial,
				a.qty as qty,
				a.hargasatuan as hargasatuan,
				a.jumlahharga as jumlahharga,
				a.kode_barang as kode_barang,
				a.ppn as ppn,
				a.ppn_persen as ppn_persen,
				a.harga_total as harga_total,
				a.tipe as tipe_pr,
				a.keterangan as keterangan,
				'0' AS avl_stock, 
				a.kode_barang as code, 
				'' as code1, 
				a.namamaterial as nm_material, 
				'' as nm_material1, 
				e.qty as propose_purchase,
        '1' as konversi,
        '0' as konversi1,
        f.code as satuan,
        '' as satuan1,
        a.description as description,
        a.note as note,
        a.persen_disc as persen_disc,
        a.nilai_disc as nilai_disc,
        'Pcs' as packing_unit,
        '' as packing_unit2
			FROM
				dt_trans_po a
				JOIN rutin_non_planning_detail e ON e.id = a.idpr
        LEFT JOIN ms_satuan f ON f.id = e.satuan
			WHERE
				a.no_po IN ('" . str_replace(",", "','", $no_po) . "') AND 
				a.tipe = 'pr depart'
      GROUP BY a.id

      UNION ALL

			SELECT 
				a.id as id,
				a.idpr as idpr,
				a.no_po as no_po,
				'' as idmaterial,
				a.qty as qty,
				a.hargasatuan as hargasatuan,
				a.jumlahharga as jumlahharga,
				a.kode_barang as kode_barang,
				a.ppn as ppn,
				a.ppn_persen as ppn_persen,
				a.harga_total as harga_total,
				a.tipe as tipe_pr,
				a.keterangan as keterangan,
				'0' AS avl_stock, 
				a.kode_barang as code, 
				'' as code1, 
				a.namamaterial as nm_material, 
				'' as nm_material1, 
				e.qty as propose_purchase,
        '1' as konversi,
        '0' as konversi1,
        f.code as satuan,
        '' as satuan1,
        a.description as description,
        a.note as note,
        a.persen_disc as persen_disc,
        a.nilai_disc as nilai_disc,
        'Pcs' as packing_unit,
        '' as packing_unit2
			FROM
				dt_trans_po a
				JOIN rutin_non_planning_detail e ON e.id = a.idpr
        LEFT JOIN ms_satuan f ON f.id = e.satuan
			WHERE
				a.no_po IN ('" . str_replace(",", "','", $no_po) . "') AND 
				a.tipe = 'pr asset'

      UNION ALL

      SELECT 
				a.id as id,
				a.idpr as idpr,
				a.no_po as no_po,
				'' as idmaterial,
				a.qty as qty,
				a.hargasatuan as hargasatuan,
				a.jumlahharga as jumlahharga,
				a.kode_barang as kode_barang,
				a.ppn as ppn,
				a.ppn_persen as ppn_persen,
				a.harga_total as harga_total,
				a.tipe as tipe_pr,
				a.keterangan as keterangan,
				'0' AS avl_stock, 
				a.kode_barang as code, 
				'' as code1, 
				a.namamaterial as nm_material, 
				'' as nm_material1, 
				1 as propose_purchase,
        '1' as konversi,
        '0' as konversi1,
        'Item' as satuan,
        '' as satuan1,
        a.description as description,
        a.note as note,
        a.persen_disc as persen_disc,
        a.nilai_disc as nilai_disc,
        'Item' as packing_unit,
        '' as packing_unit2
			FROM
				dt_trans_po a
				JOIN " . DBCNL . ".kons_tr_kasbon_project_header e ON e.id = a.idpr
			WHERE
				a.no_po IN ('" . str_replace(",", "','", $no_po) . "') AND 
				a.tipe = 'project consultant'
		")->result();



    // print_r($getitemso);
    // exit;

    $aktif = 'active';
    $deleted = '0';
    // $supplier = $data = $this->db->query("SELECT a.* FROM new_supplier as a INNER JOIN dt_trans_pr as b on b.suplier = a.id_suplier INNER JOIN tr_purchase_request as c on b.no_pr = c.no_pr WHERE c.status = '2' GROUP BY b.suplier ")->result();

    // $comp	= $this->db->query("select a.*, b.nominal as nominal_harga FROM ms_compotition as a inner join child_history_lme as b on b.id_compotition=a.id_compotition where a.deleted='0' and b.status='0' ")->result();
    $customers = $this->db->get_where('customer', ['deleted_by' => null])->result();
    $karyawan = $this->db->get_where('ms_karyawan', ['deleted_by' => null])->result();
    $mata_uang = $this->db->get_where('mata_uang', ['deleted' => null])->result();
    $list_supplier = $this->db->get_where('new_supplier', ['deleted_by' => null])->result();

    $this->hris->select('a.id, a.name as nm_dept, b.name as nm_comp');
    $this->hris->from('departments a');
    $this->hris->join('companies b', 'b.id = a.company_id', 'left');
    $list_department = $this->hris->get()->result();

    $list_group_top = $this->db->get_where('list_help', ['group_by' => 'top', 'sts' => 'Y'])->result();
    $list_top = $this->db->get_where('tr_top_po', ['no_po' => $no_po])->result();
    $num_top = count($list_top);

    // $matauang = $this->db->get_where('matauang')->result();

    $data_department = $this->hris->select('if(name IS NULL, "", name) as nm_department')->get_where('departments', ['id' => $header_po->id_dept])->row();

    $get_nm_depart = $this->hris->query("SELECT a.name as nama FROM departments a JOIN companies b ON b.id = a.company_id WHERE a.id IN ('" . str_replace(",", "','", $header_po->id_dept) . "')")->result();
    if (!empty($get_nm_depart)) {
      foreach ($get_nm_depart as $item_depart) {
        $nm_depart[] = strtoupper($item_depart->nama);
      }
    }

    if (!empty($nm_depart)) {
      $nm_depart = implode(', ', $nm_depart);
    } else {
      $nm_depart = '';
    }

    $data = [
      'customers' => $customers,
      'karyawan' => $karyawan,
      'mata_uang' => $mata_uang,
      'getitemso' => $getitemso,
      'list_supplier' => $list_supplier,
      'header_po' => $header_po,
      'data_department' => $data_department,
      'list_department' => $list_department,
      'nm_depart' => $nm_depart,
      'list_top' => $list_top,
      'list_group_top' => $list_group_top,
      'num_po' => $num_top
    ];

    $this->template->set('results', $data);
    $this->template->set('kunci', $this->kunci($header_po));
    $this->template->title('Approval Purchase Order');
    $this->template->render('approval_po');
  }

  public function approve_po_process()
  {
    $this->auditedWrite(__FUNCTION__, 'Approve purchase order', $this->addPermission, 'runApprovePo');
  }

  private function runApprovePo()
  {
    return $this->setPoStatus(array('status' => 2), 'disetujui. PO lanjut ke Receive Invoice dan Incoming.');
  }

  public function reject_po_process()
  {
    $this->auditedWrite(__FUNCTION__, 'Reject purchase order', $this->addPermission, 'runRejectPo');
  }

  private function runRejectPo()
  {
    $reject = $this->input->post('reject_reason');
    if (!is_string($reject)) return $this->rejectWrite('invalid_input');
    if (trim($reject) === '') {
      echo json_encode(array('status' => 0, 'pesan' => 'Alasan reject wajib diisi.'));
      return array('reason' => 'invalid_input');
    }
    return $this->setPoStatus(array('status' => 1, 'reject_reason' => trim($reject)), 'ditolak. PO tampil lagi di sini setelah direvisi.');
  }

  /** Alasan PO tidak bisa diputuskan user ini, atau null. */
  private function kunci($po)
  {
    if (!empty($po->close_po)) return 'PO sudah Closed.';
    if ((string)$po->status !== '1') return 'PO sudah disetujui.';
    if ((string)($po->reject_reason ?? '') !== '') return 'PO sudah ditolak dan menunggu revisi. Alasan: ' . $po->reject_reason;
    // PO alur baru: pembuat tidak boleh memutuskan PO-nya sendiri (NFR-PO-05).
    if ((int)($po->alur_versi ?? 1) === 2 && (string)($po->created_by ?? '') === (string)$this->auth->user_id()) {
      return 'PO tidak bisa disetujui / ditolak oleh pembuatnya sendiri. Minta approver lain.';
    }
    return null;
  }

  private function setPoStatus($data, $okMessage)
  {
    $no_po = $this->input->post('no_po');
    $tanggal = $this->input->post('tanggal');
    if (!$this->validId($no_po) || !$this->validId($tanggal)) return $this->rejectWrite('invalid_input');
    $po = $this->db->get_where('tr_purchase_order', array('no_po' => $no_po))->row();
    if (!$po) return $this->rejectWrite('not_found');
    $kunci = $this->kunci($po);
    if ($kunci !== null) {
      echo json_encode(array('status' => 0, 'pesan' => $kunci));
      return array('reason' => 'invalid_input');
    }

    $code = $this->Pr_model->generate_code($tanggal);
    $reason = $this->transact(function () use ($no_po, $data) {
      // Dikunci dan diperiksa ulang: dua approver bisa memutuskan bersamaan.
      $po = $this->db->query('SELECT * FROM tr_purchase_order WHERE no_po = ? FOR UPDATE', array($no_po))->row();
      return $po && $this->kunci($po) === null && $this->db->update('tr_purchase_order', $data, ['no_po' => $no_po]);
    });
    return $this->respond($reason, $po->no_surat . ' ' . $okMessage, 'Proses gagal; PO tidak berubah. Muat ulang halaman.', array('code' => $reason === null ? $code : '0'), $no_po);
  }
}
