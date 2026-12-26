<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Stok_gudang_barang extends Admin_Controller
{
    use Document_activity_hook;

  //Permission
  protected $viewPermission   = 'StockGudangBarang.View';
  protected $addPermission    = 'StockGudangBarang.Add';
  protected $managePermission = 'StockGudangBarang.Manage';
  protected $deletePermission = 'StockGudangBarang.Delete';

  public function __construct()
  {
    parent::__construct();
    $this->load->model(array(
      'Stok_gudang_barang/stok_gudang_barang_model'
    ));
    $this->template->title('Warehouse Stok');

    date_default_timezone_set('Asia/Bangkok');
  }

  //============================================= AUDIT TRAIL =============================================

  private $auditReason = null;
  private $auditData = array();

  private function completeAudit($message, $status, $data = array())
  {
    if (isset($this->module_audit_recorder)) {
      $this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null)
                + $this->activityContext($status, $data + $this->auditData));
    }
  }

  /** Satu event per request; gagal bila ada alasan yang tercatat atau exception. Metadata hanya id angka dan jumlah. */
  private function audited($method, $label, $run, $capture = true, $args = array())
  {
    $this->auditReason = null;
    $this->auditData = array();
    if (isset($this->load)) $this->load->library('Module_audit_recorder');
    if (isset($this->module_audit_recorder)) {
      if ($this->module_audit_recorder->begin('stok_gudang_barang', $method, array(), array('id', 'action', 'row_count', 'reason', 'outcome'))) {
          $this->startActivity('stok_gudang_barang', $method, $args);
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

  private function requireView()
  {
    if (has_permission($this->viewPermission)) return;
    $this->completeAudit('Akses stok gudang ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
    $this->auth->restrict($this->viewPermission);
  }

  private function rejectInput()
  {
    $this->completeAudit('Input stok gudang ditolak', 0, array('reason' => 'invalid_input', 'outcome' => 'rejected'));
    return show_error('Permintaan tidak valid.', 400);
  }

  private function isId($value)
  {
    return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/', (string) $value) === 1;
  }

  private function isDateFilter($value)
  {
    return $value === '' || $value === '0' || (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1);
  }

  //============================================= ENDPOINT =============================================

  public function index()
  {
    $this->audited(__FUNCTION__, 'Membuka stok gudang', 'runIndex');
  }

  public function data_side_stock()
  {
    $this->audited(__FUNCTION__, 'Data stok gudang', 'runDataSide');
  }

  public function modal_history()
  {
    $this->audited(__FUNCTION__, 'Membuka history stok gudang', 'runModalHistory');
  }

  private function runIndex()
  {
    $this->requireView();
    $session  = $this->session->userdata('app_session');

    $data = [
      'category' =>  $this->db->get_where('accessories_category', array('deleted_date' => NULL))->result_array(),
      'warehouse' =>  $this->db->get_where('warehouse', array('desc' => 'stok'))->result_array(),
    ];

    history("View data gudang stok");
    $this->template->title('Warehouse Stok / Stok');
    $this->template->render('index', $data);
  }

  private function runDataSide()
  {
    $this->requireView();
    $date = isset($_REQUEST['date_filter']) ? $_REQUEST['date_filter'] : '';
    if (!$this->isId(isset($_REQUEST['id_warehouse']) ? $_REQUEST['id_warehouse'] : null) || !$this->isId(isset($_REQUEST['id_category']) ? $_REQUEST['id_category'] : '0') || !$this->isDateFilter($date)) {
      return $this->rejectInput();
    }
    $this->auditData['id'] = (string) (int) $_REQUEST['id_warehouse'];
    $this->stok_gudang_barang_model->get_json_stock();
  }

  private function runModalHistory()
  {
    $this->requireView();
    $data     = $this->input->post();
    $gudang   = isset($data['gudang']) ? $data['gudang'] : null;
    $material = isset($data['material']) ? $data['material'] : null;
    if (!$this->isId($gudang) || !$this->isId($material)) return $this->rejectInput();
    $this->auditData['id'] = (string) (int) $gudang;

    $data = $this->db->query("SELECT a.* FROM warehouse_history a WHERE a.id_gudang=? AND a.id_material=? ORDER BY a.id ASC", array((int) $gudang, (int) $material))->result_array();
    $this->auditData['row_count'] = count($data);

    $dataArr = array(
      'gudang' => $gudang,
      'material' => $material,
      'data'  => $data
    );
    $this->load->view('modal_history', $dataArr);
  }

  public function download_excel($id_warehouse = '0', $id_category = '0', $date_filter = '0')
  {
    $this->audited(__FUNCTION__, 'Mengunduh stok gudang', 'runDownloadExcel', false, array($id_warehouse, $id_category, $date_filter));
  }

  private function runDownloadExcel($id_warehouse, $id_category, $date_filter)
  {
    $this->requireView();
    if (!$this->isId($id_warehouse) || !$this->isId($id_category) || !$this->isDateFilter($date_filter)) return $this->rejectInput();
    $this->auditData['id'] = (string) (int) $id_warehouse;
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

    $nm_gudang = get_name('warehouse', 'nm_gudang', 'id', $id_warehouse);

    $dateX  = date('Y-m-d H:i:s');
    $Row        = 1;
    $NewRow     = $Row + 1;
    $Col_Akhir  = $Cols = getColsChar(10);
    $sheet->setCellValue('A' . $Row, "GUDANG STOK (" . $nm_gudang . ") " . $date_filter);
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
    $sheet->setCellValue('D' . $NewRow, 'CODE');
    $sheet->getStyle('D' . $NewRow . ':D' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('D' . $NewRow . ':D' . $NextRow);

    $sheet->getColumnDimension("E")->setAutoSize(true);
    $sheet->setCellValue('E' . $NewRow, 'NM BARANG');
    $sheet->getStyle('E' . $NewRow . ':E' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('E' . $NewRow . ':E' . $NextRow);

    $sheet->getColumnDimension("F")->setAutoSize(true);
    $sheet->setCellValue('F' . $NewRow, 'WAREHOUSE');
    $sheet->getStyle('F' . $NewRow . ':F' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('F' . $NewRow . ':F' . $NextRow);

    $sheet->getColumnDimension("G")->setAutoSize(true);
    $sheet->setCellValue('G' . $NewRow, 'STOK PACKING');
    $sheet->getStyle('G' . $NewRow . ':G' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('G' . $NewRow . ':G' . $NextRow);

    $sheet->getColumnDimension("H")->setAutoSize(true);
    $sheet->setCellValue('H' . $NewRow, 'UNIT PACKING');
    $sheet->getStyle('H' . $NewRow . ':H' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('H' . $NewRow . ':H' . $NextRow);

    $sheet->getColumnDimension("I")->setAutoSize(true);
    $sheet->setCellValue('i' . $NewRow, 'CONVERTION');
    $sheet->getStyle('I' . $NewRow . ':I' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('I' . $NewRow . ':I' . $NextRow);

    $sheet->getColumnDimension("J")->setAutoSize(true);
    $sheet->setCellValue('J' . $NewRow, 'STOK');
    $sheet->getStyle('J' . $NewRow . ':J' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('J' . $NewRow . ':J' . $NextRow);

    $sheet->getColumnDimension("K")->setAutoSize(true);
    $sheet->setCellValue('K' . $NewRow, 'UNIT');
    $sheet->getStyle('K' . $NewRow . ':K' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('K' . $NewRow . ':K' . $NextRow);

    // $sheet ->getColumnDimension("L")->setAutoSize(true);
    // $sheet->setCellValue('L'.$NewRow, 'MIN');
    // $sheet->getStyle('L'.$NewRow.':L'.$NextRow)->applyFromArray($whiteCenterBold);
    // $sheet->mergeCells('L'.$NewRow.':L'.$NextRow);

    // $sheet ->getColumnDimension("M")->setAutoSize(true);
    // $sheet->setCellValue('M'.$NewRow, 'MOQ');
    // $sheet->getStyle('M'.$NewRow.':M'.$NextRow)->applyFromArray($whiteCenterBold);
    // $sheet->mergeCells('M'.$NewRow.':M'.$NextRow);

    // $sheet ->getColumnDimension("N")->setAutoSize(true);
    // $sheet->setCellValue('N'.$NewRow, 'PROPOSE');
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

    // $tgl_awal = date('Y-m-d',strtotime($tgl_awal));
    // $tgl_akhir = date('Y-m-d',strtotime($tgl_akhir));

    $where_category = "";
    if ($id_category != '0') {
      $where_category = " AND a.id_category=" . (int) $id_category;
    }

    $where_barang = "";
    // if ($id_warehouse == '17') {
    //   $where_barang = " AND a.id_category IN (5,8,10) ";
    // }
    // if ($id_warehouse == '19') {
    //   $where_barang = " AND a.id_category IN (7) ";
    // }
    // if ($id_warehouse == '20') {
    //   $where_barang = " AND a.id_category IN (2,3,6) ";
    // }

    $SQL = "SELECT
              a.id AS id_accessories,
              a.id_stock AS code,
              a.stock_name AS nama,
              a.id_unit_gudang AS id_unit_packing,
              a.id_unit,
              a.konversi,
			        b.nm_category
            FROM
              accessories a
              LEFT JOIN accessories_category b ON a.id_category=b.id
            WHERE 
              a.deleted_date IS NULL 
              " . $where_category . " 
              " . $where_barang . "
          ";

    $dataResult   = $this->db->query($SQL)->result_array();

    if (empty($date_filter)) {
      $GET_STOK = getStokBarang($id_warehouse);
    } else {
      $GET_STOK = getStokBarangHistory($id_warehouse, $date_filter);
    }
    $GET_UNIT = get_list_satuan();
    $nm_gudang = get_name('warehouse', 'nm_gudang', 'id', $id_warehouse);
    $nm_gudang_title = strtolower(str_replace(' ', '-', get_name('warehouse', 'nm_gudang', 'id', $id_warehouse)));

    if ($dataResult) {
      $awal_row   = $NextRow;
      $no = 0;
      foreach ($dataResult as $key => $row) {
        $no++;
        $awal_row++;
        $awal_col   = 0;

        $awal_col++;
        $no   = $no;
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $no);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $id_accessories   = $row['id_accessories'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $id_accessories);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $nm_category   = $row['nm_category'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $nm_category);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $code   = $row['code'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $code);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $nama   = $row['nama'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $nama);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $nm_gudang);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $unit_packing = (!empty($GET_UNIT[$row['id_unit_packing']]['code'])) ? $GET_UNIT[$row['id_unit_packing']]['code'] : '';
        $unit_satuan  = (!empty($GET_UNIT[$row['id_unit']]['code'])) ? $GET_UNIT[$row['id_unit']]['code'] : '';
        $id_material  = $row['id_accessories'];
        $stock_pack   = (!empty($GET_STOK[$id_material]['stok_packing'])) ? $GET_STOK[$id_material]['stok_packing'] : '';
        $stock        = (!empty($GET_STOK[$id_material]['stok'])) ? $GET_STOK[$id_material]['stok'] : '';

        $awal_col++;
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $stock_pack);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyRight);

        $awal_col++;
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $unit_packing);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $konversi   = $row['konversi'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $konversi);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyRight);

        $awal_col++;
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $stock);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyRight);

        $awal_col++;
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $unit_satuan);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);
      }
    }

    $sheet->setTitle('Stok');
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
    header('Content-Disposition: attachment;filename="gudang-stok-' . $nm_gudang_title . '.xls"');
    //unduh file
    $objWriter->save("php://output");
  }

  public function download_excel_history($id_warehouse = null, $id_barang = null)
  {
    $this->audited(__FUNCTION__, 'Mengunduh history stok gudang', 'runDownloadExcelHistory', false, array($id_warehouse, $id_barang));
  }

  private function runDownloadExcelHistory($id_warehouse, $id_barang)
  {
    $this->requireView();
    if (!$this->isId($id_warehouse) || !$this->isId($id_barang)) return $this->rejectInput();
    $this->auditData['id'] = (string) (int) $id_warehouse;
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

    $nm_gudang = get_name('warehouse', 'nm_gudang', 'id', $id_warehouse);

    $dateX  = date('Y-m-d H:i:s');
    $Row        = 1;
    $NewRow     = $Row + 1;
    $Col_Akhir  = $Cols = getColsChar(11);
    $sheet->setCellValue('A' . $Row, "HISTORY GUDANG STOK (" . $nm_gudang . ")");
    $sheet->getStyle('A' . $Row . ':' . $Col_Akhir . $NewRow)->applyFromArray($mainTitle);
    $sheet->mergeCells('A' . $Row . ':' . $Col_Akhir . $NewRow);

    $NewRow = $NewRow + 2;
    $NextRow = $NewRow;

    $sheet->getColumnDimension("A")->setAutoSize(true);
    $sheet->setCellValue('A' . $NewRow, '#');
    $sheet->getStyle('A' . $NewRow . ':A' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('A' . $NewRow . ':A' . $NextRow);

    $sheet->getColumnDimension("B")->setAutoSize(true);
    $sheet->setCellValue('B' . $NewRow, 'NM BARANG');
    $sheet->getStyle('B' . $NewRow . ':B' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('B' . $NewRow . ':B' . $NextRow);

    $sheet->getColumnDimension("C")->setAutoSize(true);
    $sheet->setCellValue('C' . $NewRow, 'GUDANG DARI');
    $sheet->getStyle('C' . $NewRow . ':C' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('C' . $NewRow . ':C' . $NextRow);

    $sheet->getColumnDimension("D")->setAutoSize(true);
    $sheet->setCellValue('D' . $NewRow, 'GUDANG KE');
    $sheet->getStyle('D' . $NewRow . ':D' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('D' . $NewRow . ':D' . $NextRow);

    $sheet->getColumnDimension("E")->setAutoSize(true);
    $sheet->setCellValue('E' . $NewRow, 'QTY');
    $sheet->getStyle('E' . $NewRow . ':E' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('E' . $NewRow . ':E' . $NextRow);

    $sheet->getColumnDimension("F")->setAutoSize(true);
    $sheet->setCellValue('F' . $NewRow, 'QTY AWAL');
    $sheet->getStyle('F' . $NewRow . ':F' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('F' . $NewRow . ':F' . $NextRow);

    $sheet->getColumnDimension("G")->setAutoSize(true);
    $sheet->setCellValue('G' . $NewRow, 'QTY AKHIR');
    $sheet->getStyle('G' . $NewRow . ':G' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('G' . $NewRow . ':G' . $NextRow);

    $sheet->getColumnDimension("H")->setAutoSize(true);
    $sheet->setCellValue('H' . $NewRow, 'NO TRANS');
    $sheet->getStyle('H' . $NewRow . ':H' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('H' . $NewRow . ':H' . $NextRow);

    $sheet->getColumnDimension("I")->setAutoSize(true);
    $sheet->setCellValue('i' . $NewRow, 'KET');
    $sheet->getStyle('I' . $NewRow . ':I' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('I' . $NewRow . ':I' . $NextRow);

    $sheet->getColumnDimension("J")->setAutoSize(true);
    $sheet->setCellValue('J' . $NewRow, 'BY');
    $sheet->getStyle('J' . $NewRow . ':J' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('J' . $NewRow . ':J' . $NextRow);

    $sheet->getColumnDimension("K")->setAutoSize(true);
    $sheet->setCellValue('K' . $NewRow, 'DATED');
    $sheet->getStyle('K' . $NewRow . ':K' . $NextRow)->applyFromArray($whiteCenterBold);
    $sheet->mergeCells('K' . $NewRow . ':K' . $NextRow);

    // $sheet ->getColumnDimension("L")->setAutoSize(true);
    // $sheet->setCellValue('L'.$NewRow, 'MIN');
    // $sheet->getStyle('L'.$NewRow.':L'.$NextRow)->applyFromArray($whiteCenterBold);
    // $sheet->mergeCells('L'.$NewRow.':L'.$NextRow);

    // $sheet ->getColumnDimension("M")->setAutoSize(true);
    // $sheet->setCellValue('M'.$NewRow, 'MOQ');
    // $sheet->getStyle('M'.$NewRow.':M'.$NextRow)->applyFromArray($whiteCenterBold);
    // $sheet->mergeCells('M'.$NewRow.':M'.$NextRow);

    // $sheet ->getColumnDimension("N")->setAutoSize(true);
    // $sheet->setCellValue('N'.$NewRow, 'PROPOSE');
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

    // $tgl_awal = date('Y-m-d',strtotime($tgl_awal));
    // $tgl_akhir = date('Y-m-d',strtotime($tgl_akhir));

    $SQL = "SELECT a.* FROM warehouse_history a WHERE a.id_gudang=? AND a.id_material=? ORDER BY a.id ASC ";
    $dataResult   = $this->db->query($SQL, array((int) $id_warehouse, (int) $id_barang))->result_array();
    $this->auditData['row_count'] = count($dataResult);
    $nm_barang   = get_name('accessories', 'stock_name', 'id', $id_barang);
    if ($dataResult) {
      $awal_row   = $NextRow;
      $no = 0;
      foreach ($dataResult as $key => $row) {
        $no++;
        $awal_row++;
        $awal_col   = 0;

        $awal_col++;
        $no   = $no;
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $no);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;

        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $nm_barang);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $kd_gudang_dari   = $row['kd_gudang_dari'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $kd_gudang_dari);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $kd_gudang_ke   = $row['kd_gudang_ke'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $kd_gudang_ke);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $qty = $row['jumlah_mat'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $qty);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyRight);

        $awal_col++;
        $qty_stock_awal   = $row['qty_stock_awal'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $qty_stock_awal);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyRight);

        $awal_col++;
        $qty_stock_akhir = $row['qty_stock_akhir'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $qty_stock_akhir);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyRight);

        $awal_col++;
        $no_ipp   = $row['no_ipp'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $no_ipp);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $ket   = $row['ket'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $ket);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $username = get_name('users', 'nm_lengkap', 'id_user', $row['update_by']);
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $username);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

        $awal_col++;
        $update_date   = $row['update_date'];
        $Cols       = getColsChar($awal_col);
        $sheet->setCellValue($Cols . $awal_row, $update_date);
        $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);
      }
    }

    $sheet->setTitle('Stok');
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
    header('Content-Disposition: attachment;filename="history-stok-' . $nm_barang . '.xls"');
    //unduh file
    $objWriter->save("php://output");
  }
}
