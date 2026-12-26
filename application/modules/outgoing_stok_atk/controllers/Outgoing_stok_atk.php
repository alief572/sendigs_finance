<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Outgoing_stok_atk extends Admin_Controller
{
  use Document_activity_hook;

  //Permission
  protected $viewPermission   = 'Outgoing_Stok_ATK.View';
  protected $addPermission    = 'Outgoing_Stok_ATK.Add';
  protected $managePermission = 'Outgoing_Stok_ATK.Manage';
  protected $deletePermission = 'Outgoing_Stok_ATK.Delete';

  protected $id_user;
  protected $datetime;

  protected $hris;

  public function __construct()
  {
    parent::__construct();

    $this->load->library(array('upload', 'Image_lib'));
    $this->load->model(array(
      'Outgoing_stok_atk/outgoing_stok_atk_model'
    ));
    // $this->template->title('Manage Data Supplier');

    date_default_timezone_set('Asia/Bangkok');

    $this->id_user  = $this->auth->user_id();
    $this->datetime = date('Y-m-d H:i:s');
    $this->hris = $this->load->database('hris', true);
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

  /** Satu event per request; gagal bila JSON {status} bukan 1, ada {error}, ada alasan yang tercatat, atau exception. Metadata hanya kode transaksi dan jumlah, tanpa nominal. */
  private function audited($method, $label, $run, $capture = true, $args = array())
  {
    $this->auditReason = null;
    $this->auditData = array();
    if (isset($this->load)) $this->load->library('Module_audit_recorder');
    if (isset($this->module_audit_recorder)) {
      if ($this->module_audit_recorder->begin('outgoing_stok_atk', $method, array(), array('id', 'action', 'row_count', 'reason', 'outcome'))) {
        $this->startActivity('outgoing_stok_atk', $method, function_exists('get_instance') && isset(get_instance()->uri) ? array(get_instance()->uri->segment(3)) : array());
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
    $output = $capture ? ob_get_clean() : '';
    echo $output;
    $json = $capture ? json_decode($output, true) : null;
    if (is_array($json) && isset($json['error'])) {
      $this->completeAudit($label . ' gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
      return;
    }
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
    $this->completeAudit('Akses outgoing ATK ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
    $this->auth->restrict($permissions[0]);
  }

  private function failPage($message, $code, $reason)
  {
    $this->completeAudit('Input outgoing ATK ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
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

  private function isId($value)
  {
    return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/', (string) $value) === 1;
  }

  /** Kode department HRIS berbentuk teks (mis. DEP005), bukan angka. */
  private function isDeptId($value)
  {
    return is_string($value) && preg_match('/^[A-Za-z0-9]{1,20}$/', $value) === 1;
  }

  /** Angka desimal positif dari form (koma ribuan dibuang); '' dianggap 0, null bila tidak sah. */
  private function qtyValue($value)
  {
    if (!is_string($value)) return null;
    $value = str_replace(',', '', $value);
    if ($value === '') return '0';
    return preg_match('/^[0-9]{1,12}(\.[0-9]{1,4})?$/', $value) === 1 ? $value : null;
  }

  private function auditId($value)
  {
    if (is_scalar($value) && preg_match('/^[A-Za-z0-9_\-]{1,64}$/', (string) $value)) $this->auditData['id'] = (string) $value;
  }

  private function isCode($value)
  {
    return is_string($value) && preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $value) === 1;
  }

  //============================================= ENDPOINT =============================================

  public function index()
  {
    $this->audited(__FUNCTION__, 'Membuka daftar outgoing ATK', 'runIndex');
  }

  private function runIndex()
  {
    $this->requireAny(array($this->viewPermission));


    // history("View data outgoing atk / household");
    $this->template->title('Gudang Stok / Outgoing ATK Household');
    $this->template->render('index');
  }

  public function data_side_request_material()
  {
    $this->audited(__FUNCTION__, 'Data outgoing ATK', 'runDataSideRequestMaterial');
  }

  private function runDataSideRequestMaterial()
  {
    $this->requireAny(array($this->viewPermission));
    $this->outgoing_stok_atk_model->data_side_request_material();
  }

  public function export_excel()
  {
    $this->audited(__FUNCTION__, 'Mengunduh outgoing ATK', 'runExportExcel', false);
  }

  private function runExportExcel()
  {
    $this->requireAny(array($this->viewPermission));
    $book = null;
    $file = null;
    try {
      $this->load->library('PHPExcel');
      $rows = $this->outgoing_stok_atk_model->get_export_rows(
        $this->input->get('search'), $this->input->get('column'), $this->input->get('direction'));
      $book = new PHPExcel();
      $sheet = $book->getActiveSheet();
      $sheet->setTitle('Outgoing ATK');
      $headers = array('No', 'No Trans', 'Tanggal', 'Department', 'Nama Barang', 'Qty Barang', 'Satuan', 'PIC', 'By', 'Dated');
      $sheet->fromArray($headers, null, 'A1');
      $sheet->getStyle('A1:J1')->getFont()->setBold(true);
      $widths = array('A' => 8, 'B' => 25, 'C' => 16, 'D' => 35, 'E' => 45,
        'F' => 16, 'G' => 14, 'H' => 25, 'I' => 25, 'J' => 25);
      foreach ($widths as $column => $width) { $sheet->getColumnDimension($column)->setWidth($width); }
      $sheet->freezePane('A2');
      $rowNumber = 1;
      foreach ($rows as $row) {
        $rowNumber++;
        if ($rowNumber > 1048576) { throw new RuntimeException('Outgoing export exceeds Excel row limit'); }
        $sheet->setCellValue('A' . $rowNumber, $rowNumber - 1);
        $text = array('B' => 'kode_trans', 'C' => 'tanggal', 'D' => 'department', 'E' => 'name',
          'G' => 'unit', 'H' => 'pic', 'I' => 'by', 'J' => 'dated');
        foreach ($text as $column => $key) {
          $sheet->setCellValueExplicit($column . $rowNumber, (string) $row[$key], PHPExcel_Cell_DataType::TYPE_STRING);
        }
        if ($row['qty'] !== null) { $sheet->setCellValue('F' . $rowNumber, (float) $row['qty']); }
      }
      $sheet->setAutoFilter('A1:J' . $rowNumber);
      $this->auditData['row_count'] = $rowNumber - 1;
      if ($rowNumber > 1) {
        $sheet->getStyle('F2:F' . $rowNumber)->getNumberFormat()->setFormatCode('#,##0.00##');
        $sheet->getStyle('D2:E' . $rowNumber)->getAlignment()->setWrapText(true);
      }
      // Finish serialization before sending download headers so failures cannot produce a partial file.
      $file = tempnam(sys_get_temp_dir(), 'outgoing_atk_');
      if ($file === false) { throw new RuntimeException('Outgoing export temporary file unavailable'); }
      PHPExcel_IOFactory::createWriter($book, 'Excel2007')->save($file);
      $contents = file_get_contents($file);
      if ($contents === false) { throw new RuntimeException('Outgoing export file unavailable'); }
      $this->output->set_header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
      $this->output->set_header('Content-Disposition: attachment; filename="Outgoing_ATK_' . date('Ymd_His') . '.xlsx"');
      $this->output->set_header('Cache-Control: private, no-store');
      $this->output->set_output($contents);
    } catch (Throwable $e) {
      log_message('error', 'Outgoing ATK Excel export failed');
      $this->completeAudit('Mengunduh outgoing ATK gagal', 0, array('reason' => 'export_failed', 'outcome' => 'failed'));
      if ($file && is_file($file)) { unlink($file); $file = null; }
      if ($book) { $book->disconnectWorksheets(); $book = null; }
      show_error('Export Excel outgoing gagal. Silakan coba lagi.', 500);
    } finally {
      if ($file && is_file($file)) { unlink($file); }
      if ($book) { $book->disconnectWorksheets(); }
    }
  }

  public function request($id = null)
  {
    $this->audited(__FUNCTION__, $this->input->post() ? 'Simpan outgoing ATK' : 'Membuka form outgoing ATK', 'runRequest');
  }

  private function runRequest()
  {
    $this->requireAny(array($this->addPermission));

    if ($this->input->post()) {
      $data           = $this->input->post();
      $this->auditData['action'] = 'create';
      $id_costcenter  = '';
      $id_dept        = isset($data['id_dept']) ? $data['id_dept'] : null;
      $pic            = isset($data['pic']) ? $data['pic'] : '';
      $keterangan     = isset($data['keterangan']) ? $data['keterangan'] : '';
      $tanggal_raw    = isset($data['tanggal']) ? $data['tanggal'] : null;
      $detail_raw     = isset($data['detail']) ? $data['detail'] : null;

      if (
        !$this->isDeptId($id_dept) || !is_string($pic) || strlen($pic) > 100 || !is_string($keterangan) || strlen($keterangan) > 500
        || !is_string($tanggal_raw) || strtotime($tanggal_raw) === false || !is_array($detail_raw) || count($detail_raw) > 500
      ) {
        return $this->rejectJson('Data outgoing tidak valid.', 'invalid_input');
      }
      $tanggal = date('Y-m-d', strtotime($tanggal_raw));

      // Baris tanpa qty dilewati seperti sebelumnya; id barang harus angka, jangan pernah sampai ke SQL mentah.
      $detail = array();
      foreach ($detail_raw as $val => $valx) {
        $qty = (is_array($valx) && isset($valx['sudah_request'])) ? $this->qtyValue($valx['sudah_request']) : null;
        $ket = (is_array($valx) && isset($valx['ket_request'])) ? $valx['ket_request'] : '';
        if (!is_array($valx) || !isset($valx['id']) || !$this->isId($valx['id']) || $qty === null || !is_string($ket) || strlen($ket) > 500) {
          return $this->rejectJson('Data outgoing tidak valid.', 'invalid_input');
        }
        if ($qty > 0) {
          $detail[$val] = array('id' => (int) $valx['id'], 'qty' => $qty, 'ket' => $ket);
        }
      }
      if (empty($detail)) {
        return $this->rejectJson('Isi qty minimal satu barang.', 'invalid_input');
      }

      $department = $this->hris->select('a.id')->from('departments a')->where('a.id', $id_dept)->get()->row();
      if (!$department) {
        return $this->rejectJson('Department tidak ditemukan.', 'department_not_found');
      }

      $ArrInsertDetail   = array();
      $SUM_MAT = 0;
      $ArrStock = [];

      $valid_qty_stock = 1;

      foreach ($detail as $val => $item) {
        if (!$this->db->get_where('accessories', array('id' => $item['id'], 'deleted_date' => NULL))->row()) {
          return $this->rejectJson('Barang tidak ditemukan.', 'material_not_found');
        }
        $qty_berat = $item['qty'];

        $qty_stock = 0;
        $get_qty_stock = $this->db->get_where('warehouse_stock', ['id_material' => $item['id'], 'id_gudang' => 1])->row();
        if (!empty($get_qty_stock)) {
          $qty_stock = $get_qty_stock->qty_stock;
        }

        $SUM_MAT  += $qty_berat;
        //detail adjustmeny
        $ArrInsertDetail[$val]['id_material']   = $item['id'];
        $ArrInsertDetail[$val]['qty_order']     = $qty_berat;
        $ArrInsertDetail[$val]['qty_oke']       = $qty_berat;
        $ArrInsertDetail[$val]['keterangan']     = strtolower($item['ket']);
        $ArrInsertDetail[$val]['update_by']     = $this->id_user;
        $ArrInsertDetail[$val]['update_date']   = $this->datetime;

        $ArrStock[$val]['id'] = $item['id'];
        $ArrStock[$val]['qty'] = $qty_berat;

        if ($valid_qty_stock == 1) {
          if ($qty_stock < ($qty_berat)) {
            $valid_qty_stock = 0;
          }
        }
      }

      // Stok kurang: ditolak sebelum ada yang ditulis (sebelumnya ditulis dulu lalu di-rollback).
      if ($valid_qty_stock < 1) {
        return $this->rejectJson('Sorry, the stock is less than the request !', 'insufficient_stock');
      }
      $this->auditData['row_count'] = count($ArrInsertDetail);

      // Header, detail, costbook, price book, dan perpindahan stok satu transaksi; sukses hanya setelah commit.
      if (!$this->db->trans_begin()) {
        return $this->rejectJson('Save gagal disimpan ...', 'write_failed');
      }
      try {
        $kode_trans = generateNoTransaksiStok();
        foreach ($ArrInsertDetail as $val => $row) {
          $ArrInsertDetail[$val] = array('kode_trans' => $kode_trans) + $row;
        }

        $ArrInsert = array(
          'kode_trans'       => $kode_trans,
          'category'         => 'outgoing stok',
          'jumlah_mat'       => $SUM_MAT,
          // 'jumlah_mat_packing' 	=> $SUM_PACK,
          'tanggal'         => $tanggal,
          'pic'             => $pic,
          'id_dept'         => $id_dept,
          'note'             => $keterangan,
          'id_gudang_dari'   => 1,
          'id_gudang_ke'     => $id_costcenter,
          'kd_gudang_ke'     => strtoupper(get_name('warehouse', 'kd_gudang', 'id', $id_costcenter)),
          'created_by'       => $this->id_user,
          'created_date'     => $this->datetime
        );

        if ($this->db->insert('warehouse_adjustment', $ArrInsert) === false || $this->db->insert_batch('warehouse_adjustment_detail', $ArrInsertDetail) === false) {
          $this->auditReason = 'write_failed';
        }

        $id_gudang_dari = 21;
        $id_gudang_ke = $id_costcenter;

        $get_warehouse = ($this->auditReason === null) ? $this->db->get_where('warehouse_adjustment', ['kode_trans' => $kode_trans])->row() : null;
        if ($this->auditReason === null && !$get_warehouse) {
          $this->auditReason = 'write_failed';
        }
        $get_warehouse_detail = array();
        if ($this->auditReason === null) {
          $nm_gudang_ke = '';
          $get_nm_gudang_ke = $this->db->get_where('warehouse', ['id' => $get_warehouse->id_gudang_ke])->row();
          if (!empty($get_nm_gudang_ke)) {
            $nm_gudang_ke = strtoupper($get_nm_gudang_ke->nm_gudang);
          }

          $get_warehouse_detail = $this->db->get_where('warehouse_adjustment_detail', ['kode_trans' => $kode_trans])->result();
        }
        foreach ($get_warehouse_detail as $item_detail) {


          $stock_terakhir = 0;
          $get_stock_material = $this->db->get_where('warehouse_stock', ['id_material' => $item_detail->id_material, 'id_gudang' => $id_gudang_dari])->row();
          if (!empty($get_stock_material)) {
            $stock_terakhir = ($get_stock_material->qty_stock);
          }

          $stock_terakhir1 = 0;
          $get_stock_material = $this->db->get_where('warehouse_stock', ['id_material' => $item_detail->id_material, 'id_gudang' => $id_gudang_ke])->row();
          if (!empty($get_stock_material)) {
            $stock_terakhir1 = ($get_stock_material->qty_stock);
          }

          $value_neraca = 0;
          $get_value_neraca = $this->db
            ->select('a.value_neraca, a.qty')
            ->from('tr_cost_book a')
            ->where('a.id_material', $item_detail->id_material)
            ->where('a.id_gudang_ke', $id_gudang_dari)
            ->order_by('a.tgl', 'DESC')
            ->get()
            ->row();
          if (!empty($get_value_neraca)) {
            $value_neraca = $get_value_neraca->value_neraca;
          }

          $value_neraca2 = 0;
          $get_value_neraca2 = $this->db
            ->select('a.value_neraca, a.qty')
            ->from('tr_cost_book a')
            ->where('a.id_material', $item_detail->id_material)
            ->where('a.id_gudang_ke', $id_gudang_ke)
            ->order_by('a.tgl', 'DESC')
            ->get()
            ->row();
          if (!empty($get_value_neraca2)) {
            $value_neraca2 = $get_value_neraca2->value_neraca;
          }

          $nilai_costbook = 0;
          $get_costbook = $this->db->query("
            SELECT
              a.costbook
            FROM
              tr_cost_book a
            WHERE
              a.id_material = ? AND
              (
                (a.id_gudang_ke = ? AND a.jenis_transaksi = 'In Pembelian' AND a.costbook > 0) OR
                (a.jenis_transaksi = 'Costbook Awal' AND a.id_gudang_dari = ? AND a.costbook > 0)
              )
                ORDER BY a.created_on DESC LIMIT 1 ", array((int) $item_detail->id_material, (int) $id_gudang_dari, (int) $id_gudang_dari))
            ->row();
          if (!empty($get_costbook)) {
            $nilai_costbook = $get_costbook->costbook;
          }



          $id_costbook = generate_no_costbook();
          $urutan = (int) substr($id_costbook, 13, 5);
          $urutan++;
          $tahun = date('Y-m-');
          $huruf = "CBO-";
          $id_costbook2 = $huruf . $tahun . sprintf("%06s", $urutan);

          $nm_material = '';
          $kode_material = '';
          $get_material = $this->db->select('a.stock_name as nm_material, a.id_stock as kode_material')
            ->from('accessories a')
            ->where('a.id', $item_detail->id_material)
            ->get()
            ->row();

          if (!empty($get_material)) {
            $nm_material = $get_material->nm_material;
            $kode_material = $get_material->kode_material;
          }

          $insert_costbook = $this->db->insert('tr_cost_book', [
            'id' => $id_costbook,
            'id_material' => $item_detail->id_material,
            'nm_material' => $nm_material,
            'kode_produk' => $kode_material,
            'tipe_material' => 'stok',
            'id_gudang_dari' => $id_gudang_dari,
            'nm_gudang_dari' => 'GUDANG ATK/HOUSEHOLD',
            'id_gudang_ke' => $get_warehouse->id_gudang_ke,
            'nm_gudang_ke' => $nm_gudang_ke,
            'tgl' => date('Y-m-d'),
            'no_transaksi' => $kode_trans,
            'jenis_transaksi' => 'Out ke Cost Center',
            'qty_transaksi' => $item_detail->qty_oke,
            'qty' => ($stock_terakhir - $item_detail->qty_oke),
            'costbook' => $nilai_costbook,
            'value_transaksi' => ($nilai_costbook * $item_detail->qty_oke),
            'value_neraca' => ($value_neraca - ($nilai_costbook * $item_detail->qty_oke)),
            'created_by' => $this->auth->user_id(),
            'created_on' => date('Y-m-d H:i:s')
          ]);
          if (!$insert_costbook) {
            $this->auditReason = 'write_failed';
            break;
          }

          $insert_costbook1 = $this->db->insert('tr_cost_book', [
            'id' => $id_costbook2,
            'id_material' => $item_detail->id_material,
            'nm_material' => $nm_material,
            'kode_produk' => $kode_material,
            'tipe_material' => 'stok',
            'id_gudang_dari' => $id_gudang_dari,
            'nm_gudang_dari' => 'GUDANG ATK/HOUSEHOLD',
            'id_gudang_ke' => $get_warehouse->id_gudang_ke,
            'nm_gudang_ke' => $nm_gudang_ke,
            'tgl' => date('Y-m-d'),
            'no_transaksi' => $kode_trans,
            'jenis_transaksi' => 'In dari Gd. ATK/Household',
            'qty_transaksi' => $item_detail->qty_oke,
            'qty' => ($stock_terakhir1 + $item_detail->qty_oke),
            'nilai_beli' => $nilai_costbook,
            'costbook' => (($value_neraca2 + ($nilai_costbook * $item_detail->qty_oke)) / ($stock_terakhir1 + $item_detail->qty_oke)),
            'value_transaksi' => ((($value_neraca2 + ($nilai_costbook * $item_detail->qty_oke)) / ($stock_terakhir1 + $item_detail->qty_oke)) * $item_detail->qty_oke),
            'value_neraca' => ($value_neraca2 + ((($value_neraca2 + ($nilai_costbook * $item_detail->qty_oke)) / ($stock_terakhir1 + $item_detail->qty_oke)) * $item_detail->qty_oke)),
            'created_by' => $this->auth->user_id(),
            'created_on' => date('Y-m-d H:i:s')
          ]);
          if (!$insert_costbook1) {
            $this->auditReason = 'write_failed';
            break;
          }

          $arr_warehouse_sub = [];
          $arr_warehouse_prod = [];
          $wgere = ['subgudang', 'stok', 'costcenter'];

          $get_sub_prod_warehouse = $this->db->query("SELECT id, `desc` FROM warehouse WHERE `desc` IN ('subgudang', 'stok', 'costcenter')")->result();
          foreach ($get_sub_prod_warehouse as $item_ware) {
            if ($item_ware->desc == 'subgudang' || $item_ware->desc == 'stok') {
              $arr_warehouse_sub[] = (int) $item_ware->id;
            } else {
              $arr_warehouse_prod[] = (int) $item_ware->id;
            }
          }

          $ttl_qty_sub = 0;
          $ttl_qty_prod = 0;
          $ttl_qty_pusat = 0;

          // Daftar gudang berasal dari tabel warehouse dan dipaksa angka; nilai lain lewat binding.
          $sub_ids  = $arr_warehouse_sub ?: array(0);
          $prod_ids = $arr_warehouse_prod ?: array(0);
          $get_ttl_qty_sub = $this->db->query("SELECT SUM(qty_stock) as ttl_qty_sub FROM warehouse_stock WHERE id_material = ? AND id_gudang IN (" . implode(',', array_fill(0, count($sub_ids), '?')) . ")", array_merge(array((int) $item_detail->id_material), $sub_ids))->row();
          if (!empty($get_ttl_qty_sub)) {
            $ttl_qty_sub = $get_ttl_qty_sub->ttl_qty_sub;
          }

          $get_ttl_qty_prod = $this->db->query("SELECT SUM(qty_stock) as ttl_qty_prod FROM warehouse_stock WHERE id_material = ? AND id_gudang IN (" . implode(',', array_fill(0, count($prod_ids), '?')) . ")", array_merge(array((int) $item_detail->id_material), $prod_ids))->row();
          if (!empty($get_ttl_qty_prod)) {
            $ttl_qty_prod = $get_ttl_qty_prod->ttl_qty_prod;
          }

          $get_ttl_qty_pusat = $this->db->query("SELECT SUM(qty_stock) as ttl_qty_pusat FROM warehouse_stock WHERE id_material = ? AND id_gudang = 1", array((int) $item_detail->id_material))->row();
          if (!empty($get_ttl_qty_pusat)) {
            $ttl_qty_pusat = $get_ttl_qty_pusat->ttl_qty_pusat;
          }

          $insert_price_book = $this->db->insert('price_book_produksi', [
            'id_material' => $item_detail->id_material,
            'pusat' => $ttl_qty_pusat,
            'subgudang' => $ttl_qty_sub,
            'produksi' => ($ttl_qty_prod + $item_detail->qty_oke),
            'price_book' => (($value_neraca2 + ($nilai_costbook * $item_detail->qty_oke)) / ($stock_terakhir1 + $item_detail->qty_oke)),
            'status' => 'Y',
            'kode_trans' => $item_detail->kode_trans,
            'updated_by' => $this->auth->user_id(),
            'updated_date' => date('Y-m-d H:i:s')
          ]);
          if (!$insert_price_book) {
            $this->auditReason = 'write_failed';
            break;
          }
        }

        if ($this->auditReason === null) {
          move_warehouse_stok($ArrStock, 1, $id_costcenter, $kode_trans, null);
          if ($this->db->trans_status() === FALSE) {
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
          'pesan'    => 'Save gagal disimpan ...',
          'status'  => 0
        );
      } else {
        $this->auditId($kode_trans);
        $Arr_Data  = array(
          'pesan'    => 'Save berhasil disimpan. Thanks ...',
          'status'  => 1,
        );
        history("Outgoing barang stok : " . $kode_trans);
      }
      echo json_encode($Arr_Data);
    } else {

      $listGudang     = $this->db->get_where('warehouse', array('desc' => 'stok', 'id' => '20'))->result_array();
      $listGudangKe   = $this->db->order_by('urut', 'ASC')->get_where('warehouse', array('desc' => 'costcenter'))->result_array();
      // $listDepartment = $this->db->order_by('nama', 'ASC')->get_where('ms_department', array('deleted_date' => NULL))->result_array();

      $qry_department = '
          SELECT
            a.id as id,
            a.name as nama,
            b.name as nm_comp
          FROM
            departments a
            LEFT JOIN companies b ON b.id = a.company_id
        ';
      $listDepartment = $this->hris->query($qry_department)->result_array();

      $data = [
        'listGudang' => $listGudang,
        'listGudangKe' => $listGudangKe,
        'listDepartment' => $listDepartment,
        'GET_MATERIAL' => get_inventory_lv4()
      ];
      $this->template->title('Outgoing ATK Household');
      $this->template->render('request', $data);
    }
  }

  public function server_side_request_produksi()
  {
    $this->audited(__FUNCTION__, 'Data barang outgoing ATK', 'runServerSideRequestProduksi');
  }

  private function runServerSideRequestProduksi()
  {
    $this->requireAny(array($this->viewPermission, $this->addPermission));
    $this->outgoing_stok_atk_model->server_side_request_produksi();
  }

  public function modal_request_edit()
  {
    $this->audited(__FUNCTION__, $this->input->post() ? 'Simpan edit request outgoing ATK' : 'Membuka detail request outgoing ATK', 'runModalRequestEdit');
  }

  private function runModalRequestEdit()
  {
    if ($this->input->post()) {
      // Menyimpan perubahan qty request: sebelumnya tanpa izin dan tanpa batas ke transaksi yang dimaksud.
      $this->requireAny(array($this->managePermission));
      $data = $this->input->post();
      $this->auditData['action'] = 'update';

      $kode_trans = isset($data['kode_trans']) ? $data['kode_trans'] : null;
      if (!$this->isCode($kode_trans) || !isset($data['detail']) || !is_array($data['detail']) || count($data['detail']) > 500) {
        return $this->rejectJson('Data request tidak valid.', 'invalid_input');
      }
      $this->auditData['id'] = $kode_trans;

      $header = $this->db->get_where('warehouse_adjustment', array('kode_trans' => $kode_trans, 'category' => 'outgoing stok', 'deleted_date' => NULL))->row();
      if (!$header) {
        return $this->rejectJson('Request tidak ditemukan.', 'not_found');
      }
      if (isset($header->checked) && $header->checked == 'Y') {
        return $this->rejectJson('Request sudah dikonfirmasi dan tidak dapat diubah.', 'locked');
      }
      $rows = array();
      foreach ($this->db->get_where('warehouse_adjustment_detail', array('kode_trans' => $kode_trans))->result_array() as $row) {
        $rows[(int) $row['id']] = $row;
      }

      $GET_DETAIL_MAT = get_inventory_lv4();

      $ArrInsertDetail   = array();
      $SUM_MAT = 0;
      $SUM_PACK = 0;

      foreach ($data['detail'] as $val => $valx) {
        $qty_packing = (is_array($valx) && isset($valx['edit_qty']) && is_string($valx['edit_qty'])) ? str_replace(',', '', $valx['edit_qty']) : null;
        $keterangan  = (is_array($valx) && isset($valx['keterangan'])) ? $valx['keterangan'] : '';
        if (
          !is_array($valx) || !isset($valx['id']) || !$this->isId($valx['id']) || !isset($rows[(int) $valx['id']])
          || $qty_packing === null || preg_match('/^[0-9]{1,12}(\.[0-9]{1,4})?$/', $qty_packing) !== 1
          || !is_string($keterangan) || strlen($keterangan) > 500
        ) {
          return $this->rejectJson('Data request tidak valid.', 'invalid_input');
        }
        if ($qty_packing > 0) {
          // Barang diambil dari baris detail di database, bukan dari kiriman form.
          $id_material = $rows[(int) $valx['id']]['id_material'];
          $konversi    = (!empty($GET_DETAIL_MAT[$id_material]['konversi'])) ? $GET_DETAIL_MAT[$id_material]['konversi'] : 0;
          $qty_berat   = $qty_packing * $konversi;

          $SUM_MAT  += $qty_berat;
          $SUM_PACK += $qty_packing;
          //detail adjustmeny
          $ArrInsertDetail[$val]['id']             = (int) $valx['id'];
          $ArrInsertDetail[$val]['qty_order']     = $qty_berat;
          $ArrInsertDetail[$val]['qty_oke']       = $qty_berat;
          $ArrInsertDetail[$val]['keterangan']     = strtolower($keterangan);
          $ArrInsertDetail[$val]['update_by']     = $this->id_user;
          $ArrInsertDetail[$val]['update_date']   = $this->datetime;
        }
      }
      if (empty($ArrInsertDetail)) {
        return $this->rejectJson('Isi qty minimal satu barang.', 'invalid_input');
      }
      $this->auditData['row_count'] = count($ArrInsertDetail);

      $ArrInsert = array(
        'jumlah_mat'           => $SUM_MAT,
        'jumlah_mat_packing'   => $SUM_PACK,
        'updated_by'       => $this->id_user,
        'updated_date'     => $this->datetime
      );

      // Sukses hanya setelah commit berhasil.
      if (!$this->db->trans_begin()) {
        return $this->rejectJson('Save process failed. Please try again later ...', 'write_failed');
      }
      try {
        $this->db->where('kode_trans', $kode_trans);
        if ($this->db->update('warehouse_adjustment', $ArrInsert) === false || $this->db->update_batch('warehouse_adjustment_detail', array_values($ArrInsertDetail), 'id') === false) {
          $this->auditReason = 'write_failed';
        } elseif ($this->db->trans_status() === false) {
          $this->auditReason = 'write_failed';
        } elseif (!$this->db->trans_commit()) {
          $this->auditReason = 'commit_failed';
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
        $Arr_Data  = array(
          'pesan'    => 'Save process success. Thanks ...',
          'status'  => 1
        );
        history("Update request material (subgudang) : " . $kode_trans);
      }
      echo json_encode($Arr_Data);
    } else {
      $this->requireAny(array($this->viewPermission));
      $kode_trans = $this->uri->segment(3);
      $tanda      = $this->uri->segment(4);
      if (!$this->isCode($kode_trans) || ($tanda !== null && $tanda !== '' && (!is_string($tanda) || preg_match('/^[A-Za-z]{1,20}$/', $tanda) !== 1))) {
        return $this->rejectInput();
      }
      $this->auditData['id'] = $kode_trans;

      $getData        = $this->db->get_where('warehouse_adjustment a', array('a.kode_trans' => $kode_trans, 'a.category' => 'outgoing stok'))->result_array();
      if (empty($getData)) {
        return $this->failPage('Request tidak ditemukan.', 404, 'not_found');
      }
      if ($getData[0]['checked'] == 'Y') {
        $tanda      = 'detail';
      }
      $getDataDetail  = $this->db->get_where('warehouse_adjustment_detail a', array('a.kode_trans' => $kode_trans))->result_array();
      $this->auditData['row_count'] = count($getDataDetail);

      $this->hris->select('a.name as nm_dept, b.name as nm_comp');
      $this->hris->from('departments a');
      $this->hris->join('companies b', 'b.id = a.company_id', 'left');
      $this->hris->where('a.id', $getData[0]['id_dept']);
      $get_dept = $this->hris->get()->row_array();

      $nm_dept = (!empty($get_dept)) ? strtoupper($get_dept['nm_dept']) . ' - ' . strtoupper($get_dept['nm_comp']) : '';

      $data = array(
        'tanda' => $tanda,
        'getData' => $getData,
        'getDataDetail' => $getDataDetail,
        'GET_MATERIAL' => get_accessories(),
        'GET_SATUAN' => get_list_satuan(),
        'kode' => $kode_trans,
        'nm_dept' => $nm_dept
      );

      $this->load->view('modal_request_edit', $data);
    }
  }

  public function print_spk_request()
  {
    $this->audited(__FUNCTION__, 'Mencetak SPK request outgoing ATK', 'runPrintSpkRequest');
  }

  private function runPrintSpkRequest()
  {
    $this->requireAny(array($this->viewPermission));
    $kode_trans  = $this->uri->segment(3);
    if (!$this->isCode($kode_trans)) {
      return $this->rejectInput();
    }
    $this->auditData['id'] = $kode_trans;
    $data_session  = $this->session->userdata;
    $session        = $this->session->userdata('app_session');
    $printby    = get_name('users', 'nm_lengkap', 'id_user', $this->auth->user_id());

    $data_url    = base_url();
    $Split_Beda    = explode('/', $data_url);
    $Jum_Beda    = count($Split_Beda);
    $Nama_Beda    = $Split_Beda[$Jum_Beda - 2];

    $getData = $this->db->get_where('warehouse_adjustment a', array(
      'a.kode_trans' => $kode_trans,
      'a.category' => 'outgoing stok'
    ))
      ->result_array();
    if (empty($getData)) {
      return $this->failPage('Request tidak ditemukan.', 404, 'not_found');
    }

    $getDataDetail  = $this->db->get_where('warehouse_adjustment_detail a', array(
      'a.kode_trans' => $kode_trans
    ))
      ->result_array();
    $this->auditData['row_count'] = count($getDataDetail);

    $data = array(
      'Nama_Beda' => $Nama_Beda,
      'printby' => $printby,
      'getData' => $getData,
      'getDataDetail' => $getDataDetail,
      'GET_MATERIAL' => get_accessories(),
      'GET_SATUAN' => get_list_satuan(),
      'kode' => $kode_trans
    );

    history('Print spk request material ' . $kode_trans);
    $this->load->view('print_spk_request', $data);
  }

  public function data_side_spk_material()
  {
    $this->audited(__FUNCTION__, 'Data SPK material outgoing ATK', 'runDataSideSpkMaterial');
  }

  private function runDataSideSpkMaterial()
  {
    $this->requireAny(array($this->viewPermission));
    // Model modul ini tidak punya method ini (sisa salinan modul mixing); sebelumnya fatal error.
    if (!method_exists($this->outgoing_stok_atk_model, 'data_side_spk_material')) {
      return $this->failPage('Data tidak tersedia.', 404, 'not_available');
    }
    $this->outgoing_stok_atk_model->data_side_spk_material();
  }

  public function request_to_subgudang()
  {
    $this->audited(__FUNCTION__, 'Request SPK ke subgudang', 'runRequestToSubgudang');
  }

  private function runRequestToSubgudang()
  {
    $this->requireAny(array($this->addPermission));
    $this->auditData['action'] = 'update';
    $id = $this->input->post('id');
    if (!$this->isId($id)) {
      return $this->rejectInput();
    }
    $this->auditData['id'] = (string) (int) $id;
    $getdata = $this->db->get_where('so_internal_spk', array('id' => (int) $id))->result_array();
    if (empty($getdata)) {
      return $this->failPage('SPK tidak ditemukan.', 404, 'not_found');
    }

    $this->db->where('id', (int) $id);
    if ($this->db->update('so_internal_spk', array('sts_request' => 'Y', 'request_by' => $this->id_user, 'request_date' => $this->datetime)) === false) {
      return $this->failPage('Request gagal diproses.', 500, 'write_failed');
    }

    $Arr_Data  = array(
      'id'    => (int) $id,
      'kode_det'    => $getdata[0]['kode_det'],
    );
    echo json_encode($Arr_Data);
  }

  public function add($id = null)
  {
    $this->audited(__FUNCTION__, $this->input->post() ? 'Simpan produksi SPK outgoing ATK' : 'Membuka form produksi SPK outgoing ATK', 'runAdd', true, array($id));
  }

  private function runAdd($id = null)
  {
    $this->requireAny(array($this->addPermission));

    if ($this->input->post()) {
      $data         = $this->input->post();
      $this->auditData['action'] = 'create';

      $id        = isset($data['id_uniq']) ? $data['id_uniq'] : null;
      $Detail    = isset($data['detail']) ? $data['detail'] : null;
      if (!$this->isId($id) || !is_array($Detail) || !$Detail || count($Detail) > 500) {
        return $this->rejectJson('Data tidak valid.', 'invalid_input');
      }
      $id = (int) $id;
      $this->auditData['id'] = (string) $id;

      $getData = $this->db->get_where('so_internal_spk', array('id' => $id))->result_array();
      if (empty($getData)) {
        return $this->rejectJson('SPK tidak ditemukan.', 'not_found');
      }
      $kode_trans = $getData[0]['kode_det'];

      // Setiap baris harus milik SPK ini; sebelumnya id baris dipercaya dari form.
      $spkRows = array();
      foreach ($this->db->get_where('so_internal_spk_material', array('kode_det' => $kode_trans))->result_array() as $row) {
        $spkRows[(int) $row['id']] = true;
      }

      $ArrInsert = [];
      $ArrStock = [];
      foreach ($Detail as $key => $value) {
        $berat        = (is_array($value) && isset($value['berat'])) ? $this->qtyValue($value['berat']) : null;
        $berat_aktual = (is_array($value) && isset($value['berat_aktual'])) ? $this->qtyValue($value['berat_aktual']) : null;
        if (
          !is_array($value) || !isset($value['id']) || !$this->isId($value['id']) || !isset($spkRows[(int) $value['id']])
          || !isset($value['code_material']) || !$this->isCode($value['code_material'])
          || !isset($value['code_material_aktual']) || !$this->isCode($value['code_material_aktual'])
          || $berat === null || $berat_aktual === null
        ) {
          return $this->rejectJson('Data tidak valid.', 'invalid_input');
        }
        $ArrInsert[$key]['id_det_spk'] = (int) $value['id'];
        $ArrInsert[$key]['code_material'] = $value['code_material'];
        $ArrInsert[$key]['weight'] = $berat;
        $ArrInsert[$key]['code_material_aktual'] = $value['code_material_aktual'];
        $ArrInsert[$key]['weight_aktual'] = $berat_aktual;
        $ArrInsert[$key]['created_by'] = $this->id_user;
        $ArrInsert[$key]['created_date'] = $this->datetime;
        $ArrInsert[$key]['gudang'] = 'produksi';

        $ArrStock[$key]['id'] = $value['code_material'];
        $ArrStock[$key]['qty'] = $berat_aktual;
      }
      $this->auditData['row_count'] = count($ArrInsert);

      $ArrUpdate = [
        'sts_produksi' => 'P',
        'produksi_by' => $this->id_user,
        'produksi_date' => $this->datetime
      ];

      $id_gudang_dari = $getData[0]['id_gudang'];
      $id_costcenter  = $getData[0]['id_costcenter'];
      $nm_costcenter  = strtoupper(get_name('ms_costcenter', 'nama_costcenter', 'id_costcenter', $getData[0]['id_costcenter']));

      // Sukses hanya setelah commit berhasil.
      if (!$this->db->trans_begin()) {
        return $this->rejectJson('Save gagal disimpan ...', 'write_failed');
      }
      try {
        $this->db->where('id', $id);
        if ($this->db->insert_batch('so_internal_spk_material_pengeluaran', $ArrInsert) === false || $this->db->update('so_internal_spk', $ArrUpdate) === false) {
          $this->auditReason = 'write_failed';
        } elseif ($this->db->trans_status() === FALSE) {
          $this->auditReason = 'write_failed';
        } elseif (!$this->db->trans_commit()) {
          $this->auditReason = 'commit_failed';
        }
      } catch (Throwable $e) {
        $this->db->trans_rollback();
        throw $e;
      }

      if ($this->auditReason !== null) {
        $this->db->trans_rollback();
        $Arr_Data  = array(
          'pesan'    => 'Save gagal disimpan ...',
          'status'  => 0
        );
      } else {
        $Arr_Data  = array(
          'pesan'    => 'Save berhasil disimpan. Thanks ...',
          'status'  => 1,
        );
        // move_warehouse($ArrStock, $id_gudang_dari, null, $kode_trans, $nm_costcenter);
        history("Request produksi to subgudang request list : " . $id);
      }
      echo json_encode($Arr_Data);
    } else {
      if (!$this->isId($id)) {
        return $this->rejectInput();
      }
      $this->auditData['id'] = (string) (int) $id;

      $getData = $this->db
        ->select('b.*, a.*, a.id AS id_uniq')
        ->join('so_internal b', 'a.id_so=b.id', 'left')
        ->get_where('so_internal_spk a', array(
          'a.id' => (int) $id
        ))
        ->result_array();
      if (empty($getData)) {
        return $this->failPage('SPK tidak ditemukan.', 404, 'not_found');
      }


      $id_gudang = 2;
      $kode  = $getData[0]['kode_det'];
      $qty   = $getData[0]['qty'];
      $getMaterialMixing  = $this->db->select('id, code_material, SUM(weight) AS berat')->group_by('code_material')->where('kode_det', $kode)->get_where('so_internal_spk_material', array('type_name !=' => 'mixing'))->result_array();

      $data = [
        'getData' => $getData,
        'kode' => $kode,
        'qty' => $qty,
        'getMaterialMixing' => $getMaterialMixing,
        'GET_STOK' => getStokMaterial($id_gudang),
        'GET_MATERIAL' => get_inventory_lv4()
      ];
      $this->template->title('Request Material Non-Mixing');
      $this->template->render('add', $data);
    }
  }

  public function print_spk()
  {
    $this->audited(__FUNCTION__, 'Mencetak SPK material outgoing ATK', 'runPrintSpk');
  }

  private function runPrintSpk()
  {
    $this->requireAny(array($this->viewPermission));
    $kode  = $this->uri->segment(3);
    if (!$this->isCode($kode)) {
      return $this->rejectInput();
    }
    $this->auditData['id'] = $kode;
    $data_session  = $this->session->userdata;
    $session        = $this->session->userdata('app_session');
    $printby    = get_name('users', 'nm_lengkap', 'id_user', $this->auth->user_id());

    $data_url    = base_url();
    $Split_Beda    = explode('/', $data_url);
    $Jum_Beda    = count($Split_Beda);
    $Nama_Beda    = $Split_Beda[$Jum_Beda - 2];

    $getData = $this->db
      ->select('b.*, a.*, a.id AS id_uniq')
      ->join('so_internal b', 'a.id_so=b.id', 'left')
      ->get_where('so_internal_spk a', array(
        'a.kode_det' => $kode
      ))
      ->result_array();
    if (empty($getData)) {
      return $this->failPage('SPK tidak ditemukan.', 404, 'not_found');
    }

    $getMaterialMixing  = $this->db
      ->select('a.id, b.id AS id2, b.code_material, b.weight AS berat_req, b.weight_aktual AS berat_act')
      ->group_by('a.code_material')->where('a.kode_det', $kode)
      ->join('so_internal_spk_material_pengeluaran b', 'a.id=b.id_det_spk')
      ->get_where('so_internal_spk_material a', array('a.type_name <>' => 'mixing', 'b.gudang' => 'produksi'))->result_array();
    $this->auditData['row_count'] = count($getMaterialMixing);

    $data = array(
      'Nama_Beda' => $Nama_Beda,
      'printby' => $printby,
      'getData' => $getData,
      'getMaterialMixing' => $getMaterialMixing,
      'GET_MATERIAL' => get_inventory_lv4(),
      'kode' => $kode
    );

    history('Print spk material ' . $kode);
    $this->load->view('print_spk', $data);
  }

  //request material

  public function kurang_stock()
  {
    $this->audited(__FUNCTION__, 'Kurangi stok outgoing ATK', 'runKurangStock');
  }

  /** Respons tetap angka mentah 1/0 (kontrak klien: result == 1). */
  private function runKurangStock()
  {
    $this->requireAny(array($this->managePermission));
    $this->auditData['action'] = 'update';
    $kode_trans = $this->input->post('kode_trans');
    if (!$this->isCode($kode_trans)) {
      $this->auditReason = 'invalid_input';
      echo 0;
      return;
    }
    $this->auditData['id'] = $kode_trans;

    $get_data = $this->db->get_where('warehouse_adjustment', ['kode_trans' => $kode_trans, 'category' => 'outgoing stok', 'deleted_date' => NULL])->row();
    if (!$get_data) {
      $this->auditReason = 'not_found';
      echo 0;
      return;
    }
    $get_adjustment_detail = $this->db->get_where('warehouse_adjustment_detail', ['kode_trans' => $kode_trans])->result();
    if (empty($get_adjustment_detail)) {
      $this->auditReason = 'not_found';
      echo 0;
      return;
    }
    $this->auditData['row_count'] = count($get_adjustment_detail);

    if (!$this->db->trans_begin()) {
      $this->auditReason = 'write_failed';
      echo 0;
      return;
    }
    try {
      foreach ($get_adjustment_detail as $item) {
        $get_stock = $this->db->get_where('warehouse_stock', ['id_material' => $item->id_material, 'id_gudang' => 21])->row();
        $get_accessories = $this->db->get_where('accessories', ['id' => $item->id_material])->row();
        if (!$get_stock || !$get_accessories) {
          $this->auditReason = 'stock_not_found';
          break;
        }
        $stock_awal = $get_stock->qty_stock;
        $stock_pengurang = $item->qty_oke;

        $nilai_hasil = ($stock_awal - $stock_pengurang);

        $update_stock = $this->db->update('warehouse_stock', ['qty_stock' => $nilai_hasil], ['id' => $get_stock->id]);
        if (!$update_stock) {
          $this->auditReason = 'write_failed';
          break;
        }
        $get_gudang_dari = $this->db->get_where('warehouse', ['id' => $get_data->id_gudang_dari])->row();
        $get_gudang_ke = $this->db->get_where('warehouse', ['id' => $get_data->id_gudang_ke])->row();

        $insert_history = $this->db->insert('warehouse_history', [
          'id_material' => $item->id_material,
          'nm_material' => $get_accessories->stock_name,
          'id_gudang' => $get_data->id_gudang_dari,
          'kd_gudang' => isset($get_gudang_dari->kd_gudang) ? $get_gudang_dari->kd_gudang : null,
          'id_gudang_dari' => $get_data->id_gudang_dari,
          'kd_gudang_dari' => isset($get_gudang_dari->kd_gudang) ? $get_gudang_dari->kd_gudang : null,
          'id_gudang_ke' => $get_data->id_gudang_ke,
          'kd_gudang_ke' => isset($get_gudang_ke->kd_gudang) ? $get_gudang_ke->kd_gudang : null,
          'qty_stock_awal' => $stock_awal,
          'qty_stock_akhir' => $nilai_hasil,
          'no_ipp' => $kode_trans,
          'jumlah_mat' => $stock_pengurang,
          'ket' => 'pengurangan gudang',
          'update_by' => $this->auth->user_id(),
          'update_date' => date('Y-m-d H:i:s')
        ]);
        if (!$insert_history) {
          $this->auditReason = 'write_failed';
          break;
        }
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
      echo 0;
      return;
    }
    echo 1;
  }
}
