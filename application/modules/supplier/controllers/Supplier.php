<?php
defined('BASEPATH') or exit('No direct script access allowed');
/**
 *
 */
class Supplier extends Admin_Controller
{
	//Permission
	protected $viewPermission 	= 'Master_Supplier.View';
	protected $addPermission  	= 'Master_Supplier.Add';
	protected $managePermission = 'Master_Supplier.Manage';
	protected $deletePermission = 'Master_Supplier.Delete';

	public function __construct()
	{
		parent::__construct();

		// $this->load->library(array('Mpdf'));
		$this->load->model(array(
			'Supplier/supplier_model'
		));

		date_default_timezone_set('Asia/Bangkok');
	}

	//========================================================BOM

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
    private function audited($method, $label, $run, $args = array(), $capture = true)
    {
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->begin('supplier', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'file_count', 'reason', 'outcome'));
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
        $this->completeAudit('Akses master supplier ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    private function isId($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/D', (string) $value) === 1;
    }

    private function rejectJson($message, $reason)
    {
        $this->auditReason = $reason;
        echo json_encode(array('pesan' => $message, 'status' => 0));
    }

    private function findSupplier($id)
    {
        return $this->db->get_where('new_supplier', array('id' => (int) $id, 'deleted_date' => null))->row();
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
        $this->audited(__FUNCTION__, 'Membuka master supplier', 'runIndex');
    }

    public function get_json_supplier()
    {
        $this->audited(__FUNCTION__, 'Data master supplier', 'runGetJsonSupplier');
    }

    public function add()
    {
        $this->audited(__FUNCTION__, 'Menyimpan master supplier', 'runAdd');
    }

    public function edit()
    {
        $this->audited(__FUNCTION__, 'Membuka form edit supplier', 'runEdit');
    }

    public function detail()
    {
        $this->audited(__FUNCTION__, 'Membuka detail BOM dari supplier', 'runDetail');
    }

    public function hapus()
    {
        $this->audited(__FUNCTION__, 'Menghapus master supplier', 'runHapus');
    }

    public function excel_report_all()
    {
        $this->audited(__FUNCTION__, 'Mengunduh master supplier', 'runExcelReportAll', array(), false);
    }

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);
        history("View index master supplier");
        $this->template->title('Supplier');
        $this->template->render('index');
    }

    private function runGetJsonSupplier()
    {
        $this->requirePermission($this->viewPermission);
        $this->supplier_model->get_json_supplier();
    }

    private function runAdd()
    {
        if ($this->input->post()) return $this->runSave();

        $id = $this->uri->segment(3);
        $this->requirePermission(empty($id) ? $this->addPermission : $this->managePermission);
        if (!empty($id)) {
            if (!$this->isId($id)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
            $this->auditData['id'] = (string) (int) $id;
        }
        $this->renderForm(empty($id) ? null : (int) $id, 'Add Supplier');
    }

    private function runEdit()
    {
        $this->requirePermission($this->managePermission);
        $id = $this->input->post('id');
        if (!$this->isId($id)) {
            $this->auditReason = 'invalid_input';
            $this->completeAudit('Membuka form edit supplier ditolak', 0, array('reason' => 'invalid_input', 'outcome' => 'rejected'));
            return show_error("ID tidak ditemukan", 400);
        }
        $this->auditData['id'] = (string) (int) $id;
        $this->renderForm((int) $id, 'Edit Supplier');
    }

    private function renderForm($id, $title)
    {
        $header = $this->db->get_where('new_supplier', array('id' => $id))->result();
        if ($id !== null && !$header) $this->auditReason = 'not_found';

        $data = [
            'header'   => $header,
            'country'  => $this->db->order_by('name', 'asc')->get_where('country_all', array('iso3 !=' => NULL))->result_array(),
            'provinsi' => $this->db->order_by('urut', 'asc')->get('provinsi')->result_array(),
            'currency' => $this->db->order_by('negara', 'asc')->get('mata_uang')->result_array(),
        ];
        $this->template->title($title);
        $this->template->page_icon('fa fa-edit');
        $this->template->render('add', $data);
    }

    private function runSave()
    {
        $data = $this->input->post();
        $id = isset($data['id']) ? $data['id'] : '';
        $this->requirePermission($id === '' ? $this->addPermission : $this->managePermission);
        if ($id !== '' && !$this->isId($id)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
        $this->auditData['action'] = $id === '' ? 'insert' : 'update';

        $fields = array('nama', 'id_country', 'id_provinsi', 'id_currency', 'telp', 'telp2', 'fax', 'email', 'email2', 'email3',
            'contact', 'contact_person', 'tax_number', 'address', 'tax_address', 'note', 'bank_account');
        $ArrHeader = array();
        foreach ($fields as $field) {
            $value = isset($data[$field]) ? $data[$field] : '';
            if (!is_string($value)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
            $ArrHeader[$field] = $value;
        }
        if (trim($ArrHeader['nama']) === '') return $this->rejectJson('Nama supplier wajib diisi.', 'invalid_input');

        $existing = null;
        if ($id !== '') {
            $this->auditData['id'] = (string) (int) $id;
            $existing = $this->findSupplier($id);
            if (!$existing) return $this->rejectJson('Data tidak ditemukan.', 'not_found');
        }

        $session = $this->session->userdata('app_session');
        $kode = null;
        $reason = $this->transaction(function () use ($id, &$ArrHeader, $existing, $session, &$kode) {
            if ($id === '') {
                $Ym = date('y');
                $max = $this->db->query("SELECT MAX(kode_supplier) as maxP FROM new_supplier WHERE kode_supplier LIKE 'SUP" . $Ym . "%' ")->result_array();
                $kode = "SUP" . $Ym . sprintf('%05s', (int) substr((string) ($max[0]['maxP'] ?? ''), 5, 5) + 1);
                $ArrHeader += array('kode_supplier' => $kode, 'created_by' => $session['id_user'], 'created_date' => date('Y-m-d H:i:s'));
                return $this->db->insert('new_supplier', $ArrHeader) ? null : 'write_failed';
            }
            // Kode tidak diubah lewat form.
            $kode = $existing->kode_supplier;
            $ArrHeader += array('updated_by' => $session['id_user'], 'updated_date' => date('Y-m-d H:i:s'));
            return $this->db->where('id', (int) $id)->update('new_supplier', $ArrHeader) ? null : 'write_failed';
        });
        if ($reason !== null) return $this->rejectJson('Save gagal disimpan ...', $reason);

        history(($id === '' ? 'Insert ' : 'Update ') . " supplier " . $kode);
        echo json_encode(array('pesan' => 'Save berhasil disimpan. Thanks ...', 'status' => 1));
    }

    private function runDetail()
    {
        $this->requirePermission($this->viewPermission);
        $no_bom = $this->input->post('no_bom');
        if (!is_string($no_bom) || $no_bom === '') return $this->rejectJson('Data tidak valid.', 'invalid_input');

        $data = [
            'header'     => $this->db->get_where('bom_header', array('no_bom' => $no_bom))->result(),
            'detail'     => $this->db->get_where('bom_detail', array('no_bom' => $no_bom))->result_array(),
            'product'    => $this->supplier_model->get_data_where_array('new_inventory_4', array('deleted_date' => NULL, 'category' => 'product')),
            'GET_LEVEL4' => get_inventory_lv4(),
        ];
        $this->template->set('results', $data);
        $this->template->render('detail', $data);
    }

    private function runHapus()
    {
        $this->requirePermission($this->deletePermission);
        $this->auditData['action'] = 'delete';
        $id = $this->input->post('id');
        if (!$this->isId($id)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
        $this->auditData['id'] = (string) (int) $id;
        if (!$this->findSupplier($id)) return $this->rejectJson('Data tidak ditemukan.', 'not_found');

        $session = $this->session->userdata('app_session');
        $reason = $this->transaction(function () use ($id, $session) {
            $data = array('deleted_by' => $session['id_user'], 'deleted_date' => date('Y-m-d H:i:s'));
            return $this->db->where('id', (int) $id)->update('new_supplier', $data) ? null : 'write_failed';
        });
        if ($reason !== null) return $this->rejectJson('Save gagal disimpan ...', $reason);

        history("Delete data supplier " . $id);
        echo json_encode(array('pesan' => 'Save berhasil disimpan. Thanks ...', 'status' => 1));
    }

	private function runExcelReportAll()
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

		$product    = $this->db
			->select('a.*, b.name AS nm_country')
			->join('country_all b', 'a.id_country=b.iso3', 'left')
			->get_where('new_supplier a', array('a.deleted_date' => NULL))
			->result_array();
		$this->auditData['row_count'] = count($product);

		$Row		= 1;
		$NewRow		= $Row + 1;
		$Col_Akhir	= $Cols	= getColsChar(12);
		$sheet->setCellValue('A' . $Row, 'SUPPLIER');
		$sheet->getStyle('A' . $Row . ':' . $Col_Akhir . $NewRow)->applyFromArray($mainTitle);
		$sheet->mergeCells('A' . $Row . ':' . $Col_Akhir . $NewRow);

		$NewRow	= $NewRow + 2;
		$NextRow = $NewRow + 1;

		$sheet->setCellValue('A' . $NewRow, '#');
		$sheet->getStyle('A' . $NewRow . ':A' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('A' . $NewRow . ':A' . $NextRow);
		$sheet->getColumnDimension('A')->setAutoSize(true);

		$sheet->setCellValue('B' . $NewRow, 'Supplier Name');
		$sheet->getStyle('B' . $NewRow . ':B' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('B' . $NewRow . ':B' . $NextRow);
		$sheet->getColumnDimension('B')->setAutoSize(true);

		$sheet->setCellValue('C' . $NewRow, 'Country Name');
		$sheet->getStyle('C' . $NewRow . ':C' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('C' . $NewRow . ':C' . $NextRow);
		$sheet->getColumnDimension('C')->setAutoSize(true);

		$sheet->setCellValue('D' . $NewRow, 'Address');
		$sheet->getStyle('D' . $NewRow . ':D' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('D' . $NewRow . ':D' . $NextRow);
		$sheet->getColumnDimension('D')->setAutoSize(true);

		$sheet->setCellValue('E' . $NewRow, 'Telephone');
		$sheet->getStyle('E' . $NewRow . ':E' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('E' . $NewRow . ':E' . $NextRow);
		$sheet->getColumnDimension('E')->setAutoSize(true);

		$sheet->setCellValue('F' . $NewRow, 'Fax');
		$sheet->getStyle('F' . $NewRow . ':F' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('F' . $NewRow . ':F' . $NextRow);
		$sheet->getColumnDimension('F')->setAutoSize(true);

		$sheet->setCellValue('G' . $NewRow, 'Email');
		$sheet->getStyle('G' . $NewRow . ':G' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('G' . $NewRow . ':G' . $NextRow);
		$sheet->getColumnDimension('G')->setAutoSize(true);

		$sheet->setCellValue('H' . $NewRow, 'Tax Number');
		$sheet->getStyle('H' . $NewRow . ':H' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('H' . $NewRow . ':H' . $NextRow);
		$sheet->getColumnDimension('H')->setAutoSize(true);

		$sheet->setCellValue('I' . $NewRow, 'Tax Address');
		$sheet->getStyle('I' . $NewRow . ':I' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('I' . $NewRow . ':I' . $NextRow);
		$sheet->getColumnDimension('I')->setAutoSize(true);

		$sheet->setCellValue('J' . $NewRow, 'Bank Account');
		$sheet->getStyle('J' . $NewRow . ':J' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('J' . $NewRow . ':J' . $NextRow);
		$sheet->getColumnDimension('J')->setAutoSize(true);

		$sheet->setCellValue('K' . $NewRow, 'Contact Person');
		$sheet->getStyle('K' . $NewRow . ':K' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('K' . $NewRow . ':K' . $NextRow);
		$sheet->getColumnDimension('K')->setAutoSize(true);

		$sheet->setCellValue('L' . $NewRow, 'Contact');
		$sheet->getStyle('L' . $NewRow . ':L' . $NextRow)->applyFromArray($tableHeader);
		$sheet->mergeCells('L' . $NewRow . ':L' . $NextRow);
		$sheet->getColumnDimension('L')->setAutoSize(true);

		if ($product) {
			$awal_row	= $NextRow;
			$no = 0;
			foreach ($product as $key => $row_Cek) {
				$no++;
				$awal_row++;
				$awal_col	= 0;

				$awal_col++;
				$nomor	= $no;
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $nomor);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

				$awal_col++;
				$nama	= $row_Cek['nama'];
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $nama);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

				$awal_col++;
				$nm_country	= $row_Cek['nm_country'];
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $nm_country);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

				$awal_col++;
				$telp	= $row_Cek['address'];
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $telp);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

				$awal_col++;
				$telp	= $row_Cek['telp'];
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $telp);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

				$awal_col++;
				$fax	= $row_Cek['fax'];
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $fax);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

				$awal_col++;
				$email	= $row_Cek['email'];
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $email);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

				$awal_col++;
				$email	= $row_Cek['tax_number'];
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $email);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

				$awal_col++;
				$email	= $row_Cek['tax_address'];
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $email);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

				$awal_col++;
				$email	= $row_Cek['bank_account'];
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $email);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

				$awal_col++;
				$email	= $row_Cek['contact_person'];
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $email);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);

				$awal_col++;
				$email	= $row_Cek['contact'];
				$Cols			= getColsChar($awal_col);
				$sheet->setCellValue($Cols . $awal_row, $email);
				$sheet->getStyle($Cols . $awal_row)->applyFromArray($tableBodyLeft);
			}
		}

		$sheet->setTitle('Supplier');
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
		header('Content-Disposition: attachment;filename="master-supplier.xls"');
		//unduh file
		$objWriter->save("php://output");
	}
}
