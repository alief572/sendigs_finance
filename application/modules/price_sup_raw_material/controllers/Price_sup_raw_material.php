<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Price_sup_raw_material extends Admin_Controller
{
    //Permission
    protected $viewPermission 	= 'Price_Supplier_Raw_Material.View';
    protected $addPermission  	= 'Price_Supplier_Raw_Material.Add';
    protected $managePermission = 'Price_Supplier_Raw_Material.Manage';
    protected $deletePermission = 'Price_Supplier_Raw_Material.Delete';

    public function __construct()
    {
        parent::__construct();

        $this->load->model(array(
          'Price_sup_raw_material/Price_sup_raw_material_model'
        ));
        $this->template->title('Manage Material Jenis');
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
            $this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null));
        }
    }

    /** Satu event per request; gagal bila ada alasan tercatat atau exception. */
    private function audited($method, $label, $run, $capture = true, $args = array())
    {
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->begin('price_sup_raw_material', $method, array(), array('no_doc', 'id', 'action', 'row_count', 'file_count', 'reason', 'outcome'));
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
        $this->completeAudit('Akses price supplier raw material ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permission);
    }

    private $allowedExtensions = array('jpg', 'jpeg', 'png', 'pdf', 'xls', 'xlsx', 'doc', 'docx');

    private function isId($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/D', (string) $value) === 1;
    }

    private function rejectJson($message, $reason, $extra = array())
    {
        $this->auditReason = $reason;
        echo json_encode(array('pesan' => $message, 'status' => 0) + $extra);
    }

    /** Baris aktif kategori material; satu-satunya baris new_inventory_4 yang boleh disentuh modul ini. */
    private function findMaterial($id)
    {
        return $this->db->get_where('new_inventory_4', array('id' => (int) $id, 'category' => 'material', 'deleted_date' => null))->row();
    }

    private function updateMaterial($id, $data)
    {
        $this->db->trans_begin();
        try {
            $written = $this->db->where('id', (int) $id)->update('new_inventory_4', $data);
            $committed = $written && $this->db->trans_status() !== FALSE && $this->db->trans_commit();
            if (!$committed) $this->db->trans_rollback();
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
        if ($committed) return null;
        return $written ? 'commit_failed' : 'write_failed';
    }

    protected function moveUpload($tmp, $target)
    {
        return move_uploaded_file($tmp, get_root3() . '/' . $target);
    }

    protected function removeFile($target)
    {
        $path = get_root3() . '/' . $target;
        if (file_exists($path)) @unlink($path);
    }

    //============================================= ENDPOINT =============================================

    public function index()
    {
        $this->audited(__FUNCTION__, 'Membuka price supplier raw material', 'runIndex');
    }

    public function add($id = null)
    {
        $this->audited(__FUNCTION__, 'Price supplier raw material', 'runAdd', true, array($id));
    }

    public function update_kurs()
    {
        $this->audited(__FUNCTION__, 'Memperbarui kurs raw material', 'runUpdateKurs');
    }

    public function excel_report()
    {
        $this->audited(__FUNCTION__, 'Mengunduh price supplier raw material', 'runExcelReport', false);
    }

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);
        $this->template->page_icon('fa fa-users');

        $where = [
            'deleted_date' => NULL,
            'category' => 'material'
        ];
        $listData = $this->Price_sup_raw_material_model->get_data($where);
        $this->auditData['row_count'] = is_array($listData) ? count($listData) : 0;

        history("View index price from supplier raw materials");
        $this->template->set(['result' => $listData]);
        $this->template->title('Price From Supplier >> Raw Materials');
        $this->template->render('index');
    }

    private function runAdd($id = null)
    {
        if ($this->input->post()) return $this->runSave();

        $id = ($id === null || $id === false) ? '' : $id;
        $this->requirePermission($id === '' ? $this->addPermission : $this->managePermission);
        if ($id !== '') {
            if (!$this->isId($id)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
            $this->auditData['id'] = (string) (int) $id;
            if (!$this->findMaterial($id)) return $this->rejectJson('Data tidak ditemukan.', 'not_found');
        }

        $listData = $this->db->get_where('new_inventory_4', array('id' => $id === '' ? null : (int) $id))->result();
        $this->template->set(['listData' => $listData]);
        $this->template->render('add');
    }

    private function runSave()
    {
        // Simpan selalu mengubah baris yang sudah ada, apa pun id di URL.
        $this->requirePermission($this->managePermission);
        $post = $this->input->post();
        $this->auditData['action'] = 'update';

        $id = $post['id'] ?? null;
        if (!$this->isId($id)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
        $this->auditData['id'] = (string) (int) $id;

        $numbers = array();
        foreach (array('price_ref_new', 'price_ref_new_usd', 'price_ref_high_new', 'price_ref_high_new_usd', 'kurs') as $field) {
            $value = $post[$field] ?? '';
            if (!is_string($value)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
            $value = str_replace(',', '', $value);
            if ($value !== '' && (!is_numeric($value) || $value < 0)) return $this->rejectJson('Harga harus berupa angka tidak negatif.', 'invalid_input');
            $numbers[$field] = $value;
        }
        $expired = $post['price_ref_expired'] ?? '';
        $note = $post['note'] ?? '';
        if (!in_array($expired, array('1', '3', '6', '12'), true) || !is_string($note)) return $this->rejectJson('Data tidak valid.', 'invalid_input');

        $material = $this->findMaterial($id);
        if (!$material) return $this->rejectJson('Data tidak ditemukan.', 'not_found');
        // Kode diambil dari database, bukan dari form, karena dipakai sebagai nama file.
        $code = (string) ($material->code_lv4 ?? '');

        $data = $numbers + [
            'price_ref_new_expired' => $expired,
            'price_ref_new_date'    => date('Y-m-d'),
            'note'                  => $note,
            'status_app'            => 'Y',
            'app_by'                => $this->id_user,
            'app_date'              => $this->datetime
        ];

        $target = null;
        if (!empty($_FILES['photo']['name'])) {
            $name = $_FILES['photo']['name'];
            $ext = is_string($name) ? strtolower(pathinfo($name, PATHINFO_EXTENSION)) : '';
            if (empty($_FILES['photo']['tmp_name']) || (int) ($_FILES['photo']['error'] ?? 0) !== 0 || !in_array($ext, $this->allowedExtensions, true)) {
                return $this->rejectJson('File ditolak. Format yang diizinkan: JPG, PNG, PDF, XLS/XLSX, DOC/DOCX.', 'invalid_file');
            }
            $target = 'assets/files/evidence-' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $code) . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (!$this->moveUpload($_FILES['photo']['tmp_name'], $target)) return $this->rejectJson('Failed process data!', 'upload_failed');
            $data['upload_file'] = $target;
            $this->auditData['file_count'] = 1;
        }

        try {
            $reason = $this->updateMaterial($id, $data);
        } catch (Throwable $e) {
            if ($target !== null) $this->removeFile($target);
            throw $e;
        }
        if ($reason !== null) {
            if ($target !== null) $this->removeFile($target);
            return $this->rejectJson('Failed process data!', $reason);
        }

        history("Update price supplier raw material: " . $code);
        echo json_encode(array('pesan' => 'Success process data!', 'status' => 1));
    }

    private function runUpdateKurs()
    {
        $this->requirePermission($this->managePermission);
        $this->auditData['action'] = 'update';
        $id = $this->input->post('id');
        if (!$this->isId($id)) return $this->rejectJson('Save gagal disimpan ...', 'invalid_input', array('kurs' => ''));
        $this->auditData['id'] = (string) (int) $id;
        if (!$this->findMaterial($id)) return $this->rejectJson('Save gagal disimpan ...', 'not_found', array('kurs' => ''));

        $kurs = $this->db->order_by('id', 'desc')->limit(1)->get_where('master_kurs', array('deleted_date' => NULL))->row();
        if (!$kurs) return $this->rejectJson('Data kurs belum tersedia.', 'not_found', array('kurs' => ''));

        $reason = $this->updateMaterial($id, array('id_kurs' => $kurs->id, 'kurs' => $kurs->kurs));
        if ($reason !== null) return $this->rejectJson('Save gagal disimpan ...', $reason, array('kurs' => number_format($kurs->kurs)));

        history("Update Kurs di master material");
        echo json_encode(array('pesan' => 'Kurs berhasil di update ...', 'status' => 1, 'kurs' => number_format($kurs->kurs)));
    }

    private function runExcelReport()
    {
      $this->requirePermission($this->viewPermission);
      set_time_limit(0);
      ini_set('memory_limit', '1024M');

      $this->load->library("PHPExcel");
      $objPHPExcel	= new PHPExcel();

      $tableHeader 	= tableHeader();
      $mainTitle 		= mainTitle();
      $tableBodyCenter = tableBodyCenter();
      $tableBodyLeft 	= tableBodyLeft();
      $tableBodyRight = tableBodyRight();

      $sheet 		= $objPHPExcel->getActiveSheet();

      $where = [
        'deleted_date' => NULL,
        'category' => 'material'
      ];
      $listData = $this->db->get_where('new_inventory_4',$where)->result();
      $this->auditData['row_count'] = count($listData);

      $Row		= 1;
      $NewRow		= $Row + 1;
      $Col_Akhir	= $Cols	= getColsChar(11);
      $sheet->setCellValue('A' . $Row, 'Price From Supplier - Raw Materials');
      $sheet->getStyle('A' . $Row . ':' . $Col_Akhir . $NewRow)->applyFromArray($mainTitle);
      $sheet->mergeCells('A' . $Row . ':' . $Col_Akhir . $NewRow);

      $NewRow	= $NewRow + 2;
      $NextRow = $NewRow + 1;

      $sheet->setCellValue('A' . $NewRow, '#');
      $sheet->getStyle('A' . $NewRow . ':A' . $NextRow)->applyFromArray($tableHeader);
      $sheet->mergeCells('A' . $NewRow . ':A' . $NextRow);
      $sheet->getColumnDimension('A')->setAutoSize(true);

      $sheet->setCellValue('B' . $NewRow, 'Material Code');
      $sheet->getStyle('B' . $NewRow . ':B' . $NextRow)->applyFromArray($tableHeader);
      $sheet->mergeCells('B' . $NewRow . ':B' . $NextRow);
      $sheet->getColumnDimension('B')->setAutoSize(true);

      $sheet->setCellValue('C' . $NewRow, 'Material Name');
      $sheet->getStyle('C' . $NewRow . ':C' . $NextRow)->applyFromArray($tableHeader);
      $sheet->mergeCells('C' . $NewRow . ':C' . $NextRow);
      $sheet->getColumnDimension('C')->setAutoSize(true);

      $sheet->setCellValue('D' . $NewRow, 'Lower Price Before');
      $sheet->getStyle('D' . $NewRow . ':D' . $NextRow)->applyFromArray($tableHeader);
      $sheet->mergeCells('D' . $NewRow . ':D' . $NextRow);
      $sheet->getColumnDimension('D')->setAutoSize(true);

      $sheet->setCellValue('E' . $NewRow, 'Lower Price After');
      $sheet->getStyle('E' . $NewRow . ':E' . $NextRow)->applyFromArray($tableHeader);
      $sheet->mergeCells('E' . $NewRow . ':E' . $NextRow);
      $sheet->getColumnDimension('E')->setAutoSize(true);

      $sheet->setCellValue('F' . $NewRow, 'Higher Price Before');
      $sheet->getStyle('F' . $NewRow . ':F' . $NextRow)->applyFromArray($tableHeader);
      $sheet->mergeCells('F' . $NewRow . ':F' . $NextRow);
      $sheet->getColumnDimension('F')->setAutoSize(true);

      $sheet->setCellValue('G' . $NewRow, 'Higher Price After');
      $sheet->getStyle('G' . $NewRow . ':G' . $NextRow)->applyFromArray($tableHeader);
      $sheet->mergeCells('G' . $NewRow . ':G' . $NextRow);
      $sheet->getColumnDimension('G')->setAutoSize(true);

      $sheet->setCellValue('H' . $NewRow, 'Expired Before');
      $sheet->getStyle('H' . $NewRow . ':H' . $NextRow)->applyFromArray($tableHeader);
      $sheet->mergeCells('H' . $NewRow . ':H' . $NextRow);
      $sheet->getColumnDimension('H')->setAutoSize(true);

      $sheet->setCellValue('I' . $NewRow, 'Expired After');
      $sheet->getStyle('I' . $NewRow . ':I' . $NextRow)->applyFromArray($tableHeader);
      $sheet->mergeCells('I' . $NewRow . ':I' . $NextRow);
      $sheet->getColumnDimension('I')->setAutoSize(true);

      $sheet->setCellValue('J' . $NewRow, 'Status');
      $sheet->getStyle('J' . $NewRow . ':J' . $NextRow)->applyFromArray($tableHeader);
      $sheet->mergeCells('J' . $NewRow . ':J' . $NextRow);
      $sheet->getColumnDimension('J')->setAutoSize(true);

      $sheet->setCellValue('K' . $NewRow, 'Alasan Reject');
      $sheet->getStyle('K' . $NewRow . ':K' . $NextRow)->applyFromArray($tableHeader);
      $sheet->mergeCells('K' . $NewRow . ':K' . $NextRow);
      $sheet->getColumnDimension('K')->setAutoSize(true);

      if ($listData) {
        $awal_row	= $NextRow;
        $no = 0;
        foreach ($listData as $record) {
          $no++;
          $awal_row++;
          $awal_col	= 0;

          $tgl_create 	= $record->price_ref_new_date;
          $max_exp 		= $record->price_ref_new_expired;
          $tgl_expired 	= date('Y-m-d', strtotime('+'.$max_exp.' month', strtotime($tgl_create)));
          $date_now		= date('Y-m-d');

          $status = 'Not Set';
          $status_ = 'yellow';
          $status2 = '';

          $expired = '-';
          $expired_new = '-';
          if(!empty($record->price_ref_date)){
            $price_ref_date 	= date('Y-m-d', strtotime('+'.$record->price_ref_expired.' month', strtotime($record->price_ref_date)));
            $expired = date('d-M-Y',strtotime($price_ref_date));
            if($date_now > $price_ref_date){
              $status = 'Expired';
              $status_ = 'red';
            }
            else{
              $status = 'Oke';
              $status_ = 'green';
            }
          }
          if($record->status_app == 'Y'){
            $expired_new = date('d-M-Y',strtotime($tgl_expired));
            $status2 = 'Waiting Approve';
            $status2_ = 'purple';
          }

          $awal_col++;
          $nomor	= $no;
          $Cols			= getColsChar($awal_col);
          $sheet->setCellValue($Cols . $awal_row, $nomor);
          $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

          $awal_col++;
          $code	= $record->code;
          $Cols			= getColsChar($awal_col);
          $sheet->setCellValue($Cols . $awal_row, $code);
          $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

          $awal_col++;
          $nama	= $record->nama;
          $Cols			= getColsChar($awal_col);
          $sheet->setCellValue($Cols . $awal_row, $nama);
          $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

          $awal_col++;
          $price_ref	= $record->price_ref;
          $Cols			= getColsChar($awal_col);
          $sheet->setCellValue($Cols . $awal_row, $price_ref);
          $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyRight);

          $awal_col++;
          $price_ref_new	= $record->price_ref_new;
          $Cols			= getColsChar($awal_col);
          $sheet->setCellValue($Cols . $awal_row, $price_ref_new);
          $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyRight);

          $awal_col++;
          $price_ref_high	= $record->price_ref_high;
          $Cols			= getColsChar($awal_col);
          $sheet->setCellValue($Cols . $awal_row, $price_ref_high);
          $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyRight);

          $awal_col++;
          $Cols			= getColsChar($awal_col);
          $sheet->setCellValue($Cols . $awal_row, $expired);
          $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyRight);

          $awal_col++;
          $Cols			= getColsChar($awal_col);
          $sheet->setCellValue($Cols . $awal_row, $expired_new);
          $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

          $awal_col++;
          $Cols			= getColsChar($awal_col);
          $sheet->setCellValue($Cols . $awal_row, $status2);
          $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

          $awal_col++;
          $status_reject	= $record->status_reject;
          $Cols			= getColsChar($awal_col);
          $sheet->setCellValue($Cols . $awal_row, $status_reject);
          $sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);
        }
      }

      $sheet->setTitle('Price From Supplier');
      //mulai menyimpan excel format xlsx, kalau ingin xls ganti Excel2007 menjadi Excel5
      $objWriter		= PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
      ob_end_clean();
      //sesuaikan headernya
      header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
      header("Cache-Control: no-store, no-cache, must-revalidate");
      header("Cache-Control: post-check=0, pre-check=0", false);
      header("Pragma: no-cache");
      header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
      //ubah nama file saat diunduh
      header('Content-Disposition: attachment;filename="price-from-supplier-material.xls"');
      //unduh file
      $objWriter->save("php://output");
    }

}
