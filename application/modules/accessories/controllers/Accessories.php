<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Accessories extends Admin_Controller
{
    use Document_activity_hook;

  //Permission
  protected $viewPermission   = 'Master_Indirect.View';
  protected $addPermission    = 'Master_Indirect.Add';
  protected $managePermission = 'Master_Indirect.Manage';
  protected $deletePermission = 'Master_Indirect.Delete';

  protected $id_user;
  protected $datetime;

  protected $accounting;

  public function __construct()
  {
    parent::__construct();

    // $this->load->library(array( 'upload', 'Image_lib'));
    $this->load->model(array(
      'Accessories/accessories_model'
    ));
    $this->template->title('Manage Accessories');
    $this->template->page_icon('fa fa-building-o');

    date_default_timezone_set('Asia/Bangkok');

    $this->id_user  = $this->auth->user_id();
    $this->datetime = date('Y-m-d H:i:s');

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

  /** Satu event per request; gagal bila ada alasan yang tercatat, exception, atau JSON status 0. Metadata hanya id angka, aksi, dan jumlah baris. */
  private function audited($method, $label, $run, $capture = true, $args = array())
  {
    $this->auditReason = null;
    $this->auditData = array();
    if (isset($this->load)) $this->load->library('Module_audit_recorder');
    if (isset($this->module_audit_recorder)) {
      if ($this->module_audit_recorder->begin('accessories', $method, array(), array('id', 'action', 'row_count', 'reason', 'outcome'))) {
          $this->startActivity('accessories', $method, $args ?? array());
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

  private function requirePermission($permission)
  {
    if (has_permission($permission)) return;
    $this->completeAudit('Akses master barang stok ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
    $this->auth->restrict($permission);
  }

  private function failPage($message, $code, $reason)
  {
    $this->auditReason = $reason;
    $this->completeAudit('Permintaan master barang stok ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
    return show_error($message, $code);
  }

  private function rejectInput()
  {
    return $this->failPage('Permintaan tidak valid.', 400, 'invalid_input');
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

  /** Teks bebas: string, panjang dibatasi kolom DB. */
  private function isText($value, $max)
  {
    return is_string($value) && mb_strlen($value) <= $max;
  }

  /** Angka dari autoNumeric ("1,000.50"); kosong dianggap 0. Mengembalikan string angka atau null bila tidak sah. */
  private function numberValue($value)
  {
    if (!is_string($value)) return null;
    $value = str_replace(',', '', trim($value));
    if ($value === '') return '0';
    return preg_match('/^[0-9]{1,16}(\.[0-9]{1,4})?$/', $value) === 1 ? $value : null;
  }

  private function auditId($value)
  {
    return $this->isId($value) ? (string) (int) $value : null;
  }

  //============================================= ENDPOINT =============================================

  public function index()
  {
    $this->audited(__FUNCTION__, 'Membuka master barang stok', 'runIndex');
  }

  public function data_side_accessories()
  {
    $this->audited(__FUNCTION__, 'Data master barang stok', 'runDataSide');
  }

  public function add()
  {
    $this->audited(__FUNCTION__, 'Menyimpan master barang stok', 'runAdd');
  }

  public function detail($id = '')
  {
    $this->audited(__FUNCTION__, 'Membuka detail barang stok', 'runDetail', true, array($id));
  }

  public function hapus()
  {
    $this->audited(__FUNCTION__, 'Menghapus master barang stok', 'runHapus');
  }

  private function runHapus()
  {
    $this->requirePermission($this->deletePermission);
    $data = $this->input->post();
    $id = isset($data['id']) ? $data['id'] : null;
    if (!$this->isId($id)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
    $this->auditData['id'] = (string) (int) $id;
    $this->auditData['action'] = 'delete';
    if ($this->db->get_where('accessories', array('id' => (int) $id, 'deleted_date' => NULL))->row() === null) {
      return $this->rejectJson('Data barang tidak ditemukan.', 'not_found');
    }

    $ArrHeader    = array(
      'deleted_by'    => $this->id_user,
      'deleted_date'  => date('Y-m-d H:i:s')
    );

    $this->db->trans_begin();
    try {
      $this->db->where('id', (int) $id);
      $written = $this->db->update('accessories', $ArrHeader);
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
      $Arr_Data  = array(
        'pesan'    => 'Save gagal diproses ...',
        'status'  => 0
      );
    } else {
      $Arr_Data  = array(
        'pesan'    => 'Save berhasil diproses. Thanks ...',
        'status'  => 1
      );
      history("Delete data barang stok " . $id);
    }

    echo json_encode($Arr_Data);
  }

  public function download_excel()
  {
    $this->audited(__FUNCTION__, 'Mengunduh master barang stok', 'runDownloadExcel', false);
  }

  private function runIndex()
  {
    $this->requirePermission($this->viewPermission);
    $session = $this->session->userdata('app_session');
    $this->template->page_icon('fa fa-users');

    $data = [
      'category' =>  $this->db->get_where('accessories_category', array('deleted_date' => NULL))->result_array(),
    ];

    history("View index master barang stok");
    $this->template->title('Master Barang Stok');
    $this->template->render('index', $data);
  }

  private function runDataSide()
  {
    $this->requirePermission($this->viewPermission);
    $req = $_REQUEST;
    $category = isset($req['id_category']) ? $req['id_category'] : '';
    $order = (isset($req['order'][0]) && is_array($req['order'][0])) ? $req['order'][0] : array();
    $dir = isset($order['dir']) ? $order['dir'] : 'asc';
    $search = (isset($req['search']) && is_array($req['search']) && isset($req['search']['value'])) ? $req['search']['value'] : '';
    if (!($category === '' || $category === 'null' || $this->isId($category)) || !$this->isId(isset($req['draw']) ? $req['draw'] : '0')
      || !$this->isId(isset($req['start']) ? $req['start'] : null) || !$this->isId(isset($req['length']) ? $req['length'] : null)
      || !$this->isId(isset($order['column']) ? $order['column'] : '0') || !in_array($dir, array('asc', 'desc'), true) || !$this->isText($search, 255)) {
      return $this->rejectInput();
    }
    if ($this->isId($category)) $this->auditData['id'] = (string) (int) $category;
    $this->accessories_model->get_json_accessories();
  }

  private function runAdd()
  {
    if ($this->input->post()) {
      $data = $this->input->post();
      $id = isset($data['id']) ? $data['id'] : '';
      if (!is_string($id) || ($id !== '' && !$this->isId($id))) return $this->rejectJson('Data tidak valid.', 'invalid_input');
      $this->requirePermission($id !== '' ? $this->managePermission : $this->addPermission);
      $this->auditData['action'] = $id !== '' ? 'update' : 'insert';
      if ($id !== '') $this->auditData['id'] = (string) (int) $id;

      $id_category    = isset($data['id_category']) ? $data['id_category'] : null;
      $id_stock       = isset($data['id_stock']) ? $data['id_stock'] : '';
      $stock_name     = isset($data['stock_name']) ? $data['stock_name'] : '';
      $trade_raw      = isset($data['trade_name']) ? $data['trade_name'] : '';
      $brand_raw      = isset($data['brand']) ? $data['brand'] : '';
      $spec_raw       = isset($data['spec']) ? $data['spec'] : '';
      $id_unit_gudang = isset($data['id_unit_gudang']) ? $data['id_unit_gudang'] : '';
      $id_unit        = isset($data['id_unit']) ? $data['id_unit'] : '';
      $konversi_raw   = $this->numberValue(isset($data['konversi']) ? $data['konversi'] : '');
      $min_order      = $this->numberValue(isset($data['min_order']) ? $data['min_order'] : '');
      $coa            = isset($data['coa']) ? $data['coa'] : '';
      $status_raw     = isset($data['status']) ? $data['status'] : '1';

      if (!$this->isId($id_category) || !$this->isText($id_stock, 100) || !$this->isText($stock_name, 100) || trim($stock_name) === ''
        || !$this->isText($trade_raw, 100) || !$this->isText($brand_raw, 100) || !$this->isText($spec_raw, 255)
        || !($id_unit_gudang === '' || $this->isId($id_unit_gudang)) || !($id_unit === '' || $this->isId($id_unit))
        || $konversi_raw === null || $min_order === null || !$this->isText($coa, 100) || !in_array($status_raw, array('0', '1', 0, 1), true)) {
        return $this->rejectJson('Data tidak valid.', 'invalid_input');
      }
      if ($this->db->get_where('accessories_category', array('id' => (int) $id_category, 'deleted_date' => NULL))->row() === null) {
        return $this->rejectJson('Kategori tidak ditemukan.', 'category_not_found');
      }
      if ($id !== '' && $this->db->get_where('accessories', array('id' => (int) $id, 'deleted_date' => NULL))->row() === null) {
        return $this->rejectJson('Data barang tidak ditemukan.', 'not_found');
      }

      $trade_name   = trim(strtoupper($trade_raw));
      $brand        = trim(strtolower($brand_raw));
      $spec         = trim(strtolower($spec_raw));
      $konversi     = ((float) $konversi_raw <= 0) ? 1 : (float) $konversi_raw;
      $status       = ($id !== '') ? $status_raw : 1;

      $coa_detail = ($coa !== '') ? $this->accessories_model->coa_detail($coa) : null;
      $nm_coa = (!empty($coa_detail)) ? $coa_detail->nama : '';

      $created_by   = 'updated_by';
      $created_date = 'updated_date';
      $tanda        = 'Insert ';

      $ArrHeader    = array(
        'id_stock'      => $id_stock,
        'id_category'    => $id_category,
        'stock_name'    => $stock_name,
        'trade_name'    => $trade_name,
        'brand'         => $brand,
        'spec'          => $spec,
        'id_unit_gudang' => $id_unit_gudang,
        'konversi'      => $konversi,
        'id_unit'        => $id_unit,
        'status'        => $status,
        'min_order' => $min_order,
        'no_coa' => $coa,
        'nm_coa' => $nm_coa,
        $created_by      => $this->id_user,
        $created_date    => $this->datetime
      );

      $this->db->trans_begin();
      try {
        $written = ($id === '')
          ? $this->db->insert('accessories', $ArrHeader)
          : ($this->db->where('id', (int) $id) && $this->db->update('accessories', $ArrHeader));
        if ($written && $id === '' && is_numeric($new = $this->db->insert_id())) $this->auditData['id'] = (string) $new;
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
        $Arr_Data  = array(
          'pesan'    => 'Save gagal disimpan ...',
          'status'  => 0
        );
      } else {
        $Arr_Data  = array(
          'pesan'    => 'Save berhasil disimpan. Thanks ...',
          'status'  => 1
        );
        history($tanda . " data barang stok " . $id);
      }

      echo json_encode($Arr_Data);
    } else {
      $id   = $this->uri->segment(3);
      $tanda   = $this->uri->segment(4);
      $id   = ($id === null || $id === false) ? '' : $id;
      if ($id !== '' && !$this->isId($id)) return $this->rejectInput();
      $this->requirePermission($id === '' ? $this->addPermission : ($tanda == 'view' ? $this->viewPermission : $this->managePermission));
      if ($id !== '') $this->auditData['id'] = (string) (int) $id;
      $header       = $this->db->get_where('accessories', array('id' => ($id === '' ? '' : (int) $id)))->result();
      if ($id !== '' && empty($header)) return $this->failPage('Data barang tidak ditemukan.', 404, 'not_found');

      $satuan         = $this->db->get_where('ms_satuan', array('deleted_date' => NULL, 'category' => 'unit'))->result();
      $satuan_packing = $this->db->get_where('ms_satuan', array('deleted_date' => NULL, 'category' => 'packing'))->result();
      $category       = $this->db->get_where('accessories_category', array('deleted_date' => NULL))->result();

      $coa = $this->accessories_model->all_coa();

      $data = [
        'header' => $header,
        'tanda' => $tanda,
        'satuan' => $satuan,
        'satuan_packing' => $satuan_packing,
        'category' => $category,
        'list_coa' => $coa
      ];

      $title = 'Tambah Barang Stok';
      $icon = 'fa fa-plus-circle';
      if (!empty($id)) {
        if ($tanda == 'view') {
          $title = 'Detail Barang Stok';
          $icon = 'fa fa-cubes';
        } else {
          $title = 'Edit Barang Stok';
          $icon = 'fa fa-pencil-square-o';
        }
      }

      $this->template->set('results', $data);
      $this->template->title($title);
      $this->template->page_icon($icon);
      $this->template->render('add', $data);
    }
  }

  private function runDetail($id = '')
  {
    $this->requirePermission($this->viewPermission);
    if (!$this->isId($id)) return $this->rejectInput();
    $this->auditData['id'] = (string) (int) $id;
    $header         = $this->db->get_where('accessories', array('id' => (int) $id))->result();
    if (empty($header)) return $this->failPage('Data barang tidak ditemukan.', 404, 'not_found');
    $satuan         = $this->db->get_where('ms_satuan', array('deleted_date' => NULL, 'category' => 'unit'))->result();
    $satuan_packing = $this->db->get_where('ms_satuan', array('deleted_date' => NULL, 'category' => 'packing'))->result();
    $category       = $this->db->get_where('accessories_category', array('deleted_date' => NULL))->result();
    $coa            = $this->accessories_model->all_coa();

    $data = [
      'header'         => $header,
      'satuan'         => $satuan,
      'satuan_packing' => $satuan_packing,
      'category'       => $category,
      'list_coa'       => $coa
    ];

    $this->load->view('accessories/detail', $data);
  }

  private function runDownloadExcel()
  {
    $this->requirePermission($this->viewPermission);
    set_time_limit(0);
    ini_set('memory_limit', '1024M');
    $this->load->library("PHPExcel");

    $objPHPExcel    = new PHPExcel();

    $whiteCenterBold    = whiteCenterBold();
    $whiteRightBold      = whiteRightBold();
    $whiteCenter        = whiteCenter();
    $mainTitle          = mainTitle();
    $tableHeader        = tableHeader();
    $tableBodyCenter    = tableBodyCenter();
    $tableBodyLeft      = tableBodyLeft();
    $tableBodyRight      = tableBodyRight();

    $Arr_Bulan  = array(1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec');
    $sheet      = $objPHPExcel->getActiveSheet();

    $dateX  = date('Y-m-d H:i:s');
    $Row        = 1;
    $NewRow     = $Row + 1;
    $Col_Akhir  = $Cols = getColsChar(12);
    $sheet->setCellValue('A' . $Row, "BARANG STOK MASTER");
    $sheet->getStyle('A' . $Row . ':' . $Col_Akhir . $NewRow)->applyFromArray($mainTitle);
    $sheet->mergeCells('A' . $Row . ':' . $Col_Akhir . $NewRow);

    $NewRow = $NewRow + 2;
    $NextRow = $NewRow;

    $sheet->getColumnDimension("A")->setAutoSize(true);
    $sheet->setCellValue('A' . $NewRow, '#');
    $sheet->getStyle('A' . $NewRow . ':A' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('A' . $NewRow . ':A' . $NextRow);

    $sheet->getColumnDimension("B")->setAutoSize(true);
    $sheet->setCellValue('B' . $NewRow, 'ID PROGRAM');
    $sheet->getStyle('B' . $NewRow . ':B' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('B' . $NewRow . ':B' . $NextRow);

    $sheet->getColumnDimension("C")->setAutoSize(true);
    $sheet->setCellValue('C' . $NewRow, 'CATEGORY');
    $sheet->getStyle('C' . $NewRow . ':C' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('C' . $NewRow . ':C' . $NextRow);

    $sheet->getColumnDimension("D")->setAutoSize(true);
    $sheet->setCellValue('D' . $NewRow, 'STOK NAME');
    $sheet->getStyle('D' . $NewRow . ':D' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('D' . $NewRow . ':D' . $NextRow);

    $sheet->getColumnDimension("E")->setAutoSize(true);
    $sheet->setCellValue('E' . $NewRow, 'ITEM CODE');
    $sheet->getStyle('E' . $NewRow . ':E' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('E' . $NewRow . ':E' . $NextRow);

    $sheet->getColumnDimension("F")->setAutoSize(true);
    $sheet->setCellValue('F' . $NewRow, 'TRADE NAME');
    $sheet->getStyle('F' . $NewRow . ':F' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('F' . $NewRow . ':F' . $NextRow);

    $sheet->getColumnDimension("G")->setAutoSize(true);
    $sheet->setCellValue('G' . $NewRow, 'BRAND');
    $sheet->getStyle('G' . $NewRow . ':G' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('G' . $NewRow . ':G' . $NextRow);

    $sheet->getColumnDimension("H")->setAutoSize(true);
    $sheet->setCellValue('H' . $NewRow, 'SPECIFICATION');
    $sheet->getStyle('H' . $NewRow . ':H' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('H' . $NewRow . ':H' . $NextRow);

    $sheet->getColumnDimension("I")->setAutoSize(true);
    $sheet->setCellValue('i' . $NewRow, 'PACKING UNIT');
    $sheet->getStyle('I' . $NewRow . ':I' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('I' . $NewRow . ':I' . $NextRow);

    $sheet->getColumnDimension("J")->setAutoSize(true);
    $sheet->setCellValue('J' . $NewRow, 'KONVERSI');
    $sheet->getStyle('J' . $NewRow . ':J' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('J' . $NewRow . ':J' . $NextRow);

    $sheet->getColumnDimension("K")->setAutoSize(true);
    $sheet->setCellValue('K' . $NewRow, 'UNIT MEASUREMENT');
    $sheet->getStyle('K' . $NewRow . ':K' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('K' . $NewRow . ':K' . $NextRow);

    $sheet->getColumnDimension("L")->setAutoSize(true);
    $sheet->setCellValue('L' . $NewRow, 'MAXIMUM STOK');
    $sheet->getStyle('L' . $NewRow . ':L' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('L' . $NewRow . ':L' . $NextRow);

    $sheet->getColumnDimension("M")->setAutoSize(true);
    $sheet->setCellValue('M' . $NewRow, 'MINIMUM STOK');
    $sheet->getStyle('M' . $NewRow . ':M' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('M' . $NewRow . ':M' . $NextRow);

    // $sheet ->getColumnDimension("N")->setAutoSize(true);
    // $sheet->setCellValue('N'.$NewRow, 'Qty');
    // $sheet->getStyle('N'.$NewRow.':N'.$NextRow)->applyFromArray($whiteCenterBold);
    // $sheet->mergeCells('N'.$NewRow.':N'.$NextRow);

    // $sheet ->getColumnDimension("O")->setAutoSize(true);
    // $sheet->setCellValue('O'.$NewRow, 'Qty');
    // $sheet->getStyle('O'.$NewRow.':O'.$NextRow)->applyFromArray($whiteCenterBold);
    // $sheet->mergeCells('O'.$NewRow.':O'.$NextRow);

    // $sheet ->getColumnDimension("P")->setAutoSize(true);
    // $sheet->setCellValue('P'.$NewRow, 'Qty');
    // $sheet->getStyle('P'.$NewRow.':P'.$NextRow)->applyFromArray($whiteCenterBold);
    // $sheet->mergeCells('P'.$NewRow.':P'.$NextRow);

    // $sheet ->getColumnDimension("Q")->setAutoSize(true);
    // $sheet->setCellValue('Q'.$NewRow, 'Qty');
    // $sheet->getStyle('Q'.$NewRow.':Q'.$NextRow)->applyFromArray($whiteCenterBold);
    // $sheet->mergeCells('Q'.$NewRow.':Q'.$NextRow);

    $dataResult   = $this->db->select('a.*, b.nm_category')->join('accessories_category b', 'a.id_category=b.id', 'left')->get_where('accessories a', array('a.deleted_date' => NULL))->result_array();
    $GET_UNIT = get_list_satuan();
    $GET_LEVEL3 = get_inventory_lv3();
    $GET_LEVEL2 = get_inventory_lv2();
    $GET_LEVEL1 = get_list_inventory_lv1('product');
    if ($dataResult) {
      $awal_row   = $NextRow;
      $no = 0;
      foreach ($dataResult as $key => $vals) {
        $no++;
        $awal_row++;
        $awal_col   = 0;

        $awal_col++;
        $no   = $no;
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $no);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $id   = $vals['id'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $id);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $nm_category   = $vals['nm_category'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $nm_category);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $stock_name   = $vals['stock_name'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $stock_name);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $id_stock   = $vals['id_stock'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $id_stock);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $trade_name   = $vals['trade_name'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $trade_name);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $brand   = $vals['brand'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $brand);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $spec   = $vals['spec'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $spec);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $id_unit_packing   = (!empty($GET_UNIT[$vals['id_unit_gudang']]['code'])) ? $GET_UNIT[$vals['id_unit_gudang']]['code'] : '';
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $id_unit_packing);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $konversi   = $vals['konversi'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $konversi);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $id_unit   = (!empty($GET_UNIT[$vals['id_unit']]['code'])) ? $GET_UNIT[$vals['id_unit']]['code'] : '';
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $id_unit);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $max_stok   = $vals['max_stok'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $max_stok);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $min_stok   = $vals['min_stok'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $min_stok);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);
      }
    }

    $sheet->setTitle('Barang Stok Master');
    //mulai menyimpan excel format xlsx, kalau ingin xls ganti Excel2007 menjadi Excel5
    $objWriter      = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
    ob_end_clean();
    //sesuaikan headernya
    header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
    header("Cache-Control: no-store, no-cache, must-revalidate");
    header("Cache-Control: post-check=0, pre-check=0", false);
    header("Pragma: no-cache");
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    //ubah nama file saat diunduh
    header('Content-Disposition: attachment;filename="barang-stok-master.xls"');
    //unduh file
    $objWriter->save("php://output");
  }
}
