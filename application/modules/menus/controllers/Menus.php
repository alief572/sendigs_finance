<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/*
 * @author Yunaz
 * @copyright Copyright (c) 2018, Yunaz
 *
 * This is controller for Menus
 */

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Menus extends Admin_Controller
{
    use Document_activity_hook;

  //Permission
  protected $viewPermission   = "Menus.View";
  protected $addPermission    = "Menus.Add";
  protected $managePermission = "Menus.Manage";
  protected $deletePermission = "Menus.Delete";

  public function __construct()
  {
    parent::__construct();

    $this->load->model(array(
      'Menus/Menus_model',
      'Aktifitas/aktifitas_model'
    ));
    $this->template->title('Manage Data Menus');
    $this->template->page_icon('fa fa-table');

    date_default_timezone_set("Asia/Bangkok");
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

    /** Satu event per request; gagal bila ada alasan tercatat atau exception. */
    private function audited($method, $label, $run, $args = array(), $capture = true)
    {
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            if ($this->module_audit_recorder->begin('menus', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'file_count', 'reason', 'outcome'))) {
                // Aksi hapus membawa id di URL, bukan sebagai parameter method.
                $this->startActivity('menus', $method, $args ?: array(function_exists('get_instance') && isset(get_instance()->uri) ? get_instance()->uri->segment(3) : null));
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

    /** Lolos bila punya salah satu izin. */
    private function requirePermission($permissions)
    {
        $permissions = (array) $permissions;
        foreach ($permissions as $permission) {
            if (has_permission($permission)) return;
        }
        $this->completeAudit('Akses menu ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    private function isId($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/D', (string) $value) === 1;
    }

    private function rejectSave($reason, $key = 'save')
    {
        $this->auditReason = $reason;
        echo json_encode(array($key => false));
    }

    /** redirect() menghentikan proses, jadi event dicatat lebih dulu. */
    private function failRedirect($reason)
    {
        $this->auditReason = $reason;
        $this->completeAudit('Permintaan menu ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
        $this->template->set_message("Invalid ID", 'error');
        redirect('Menus');
    }

    /** Nilai form skalar; null bila ada yang bukan string. */
    private function fields(array $names)
    {
        $data = array();
        foreach ($names as $name) {
            $value = $this->input->post($name);
            if ($value !== null && !is_string($value)) return null;
            $data[$name] = $value;
        }
        return $data;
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
        $this->audited(__FUNCTION__, 'Membuka daftar menu', 'runIndex');
    }

    public function create()
    {
        $this->audited(__FUNCTION__, 'Membuka form menu baru', 'runCreate');
    }

    public function edit()
    {
        $this->audited(__FUNCTION__, 'Membuka form edit menu', 'runEdit');
    }

    public function modalAdd_Permission()
    {
        $this->audited(__FUNCTION__, 'Membuka form tambah permission', 'runModalAddPermission');
    }

    public function save_data_Menus()
    {
        $this->audited(__FUNCTION__, 'Menyimpan menu', 'runSaveDataMenus');
    }

    public function hapus_Menus()
    {
        $this->audited(__FUNCTION__, 'Menghapus menu', 'runHapusMenus');
    }

    public function print_request($id)
    {
        $this->audited(__FUNCTION__, 'Mencetak data dari menu', 'runPrintRequest', array($id));
    }

    public function downloadExcel()
    {
        $this->audited(__FUNCTION__, 'Mengunduh data dari menu', 'runDownloadExcel');
    }

  private function runModalAddPermission()
  {
    $this->requirePermission(array($this->addPermission, $this->managePermission));
    $this->template->render('modalAdd_Permission');
  }

  private function runSaveDataMenus()
  {
    $type = $this->input->post('type');
    $edit = $type === 'edit';
    // Izin diperiksa sebelum ada yang ditulis; dulu baris permission dibuat lebih dulu.
    $this->requirePermission($edit ? $this->managePermission : $this->addPermission);
    $this->auditData['action'] = $edit ? 'update' : 'insert';

    $data = $this->fields(array('title', 'link', 'icon', 'target', 'group_menu', 'parent_id', 'permission_id', 'status', 'order'));
    $id = $this->input->post('id');
    if ($data === null || trim((string) $data['title']) === '' || ($edit && !$this->isId($id))) return $this->rejectSave('invalid_input');
    if ($edit) {
      $this->auditData['id'] = (string) (int) $id;
      if (!$this->db->get_where('menus', array('id' => (int) $id))->row()) return $this->rejectSave('not_found');
    }

    $legacy = null;
    $reason = $this->transaction(function () use ($edit, $id, &$data, &$legacy) {
      if ($edit) {
        if ($this->Menus_model->update_batch(array(array('id' => (int) $id) + $data), 'id') === false) return 'write_failed';
        $this->auditData['id'] = (string) (int) $id;
      } else {
        $max = $this->db->select('MAX(id) AS id_max')->get('menus')->result_array();
        $idMax = (int) ($max[0]['id_max'] ?? 0) + 1;
        $status = $this->db->query("SHOW TABLE STATUS LIKE 'permissions' ")->row();
        $first = (int) ($status->Auto_increment ?? 0);
        $rows = array();
        foreach (array('View', 'Add', 'Manage', 'Delete') as $i => $action) {
          $rows[] = array(
            'id_permission' => $first + $i,
            'nm_permission' => str_replace(" ", "_", $data['title']) . '.' . $action,
            'id_menu' => $idMax,
            'nm_menu' => $data['title'],
            'ket' => $action,
            'created_on' => date("Y-m-d H:i:s"),
            'created_by' => $this->auth->user_id()
          );
        }
        if ($this->db->insert_batch('permissions', $rows) === false) return 'write_failed';
        $data['permission_id'] = $first;
        $newId = $this->Menus_model->insert($data);
        if (!is_numeric($newId)) return 'write_failed';
        $this->auditData['id'] = (string) $newId;
      }
      $legacy = $this->db->last_query();
      return null;
    });
    if ($reason !== null) return $this->rejectSave($reason);

    $label = $edit ? 'SUKSES, Edit data Menus ' : 'SUKSES, tambah data Menus ';
    simpan_aktifitas($edit ? $this->managePermission : $this->addPermission, $this->auditData['id'], $label . $this->auditData['id'], 1, $legacy, 1);
    echo json_encode(array('save' => true));
  }

  private function runHapusMenus()
  {
    $this->requirePermission($this->deletePermission);
    $this->auditData['action'] = 'delete';
    $id = $this->uri->segment(3);
    if ($this->input->method() !== 'post') return $this->rejectSave('method_not_allowed', 'delete');
    if (!$this->isId($id)) return $this->rejectSave('invalid_input', 'delete');
    $this->auditData['id'] = (string) (int) $id;
    $menu = $this->db->get_where('menus', array('id' => (int) $id))->row();
    if (!$menu) return $this->rejectSave('not_found', 'delete');

    // Permission dihapus berdasarkan judul; bila judulnya dipakai menu lain, permission itu dipertahankan.
    $title = (string) $menu->title;
    $shared = $this->db->get_where('menus', array('title' => $title))->num_rows() > 1;

    $legacy = null;
    $reason = $this->transaction(function () use ($id, $title, $shared, &$legacy) {
      if (!$shared && $title !== '' && !$this->db->where('nm_menu', $title)->delete('permissions')) return 'write_failed';
      if (!$this->Menus_model->delete((int) $id)) return 'write_failed';
      $legacy = $this->db->last_query();
      return null;
    });
    if ($reason !== null) return $this->rejectSave($reason, 'delete');

    simpan_aktifitas($this->deletePermission, (int) $id, "SUKSES, Delete data Menus " . (int) $id, 1, $legacy, 1);
    echo json_encode(array('delete' => true, 'idx' => (int) $id));
  }

  private function runIndex()
  {
    $this->requirePermission($this->viewPermission);

    $data = $this->Menus_model->where()->order_by('id', 'ASC')->find_all();

    // list.php menyisipkan menus_form (form tambah/edit, disembunyikan JS); form itu membutuhkan
    // variabel yang sama dengan create(). Tanpa ini count(null) fatal di PHP 8 dan halaman tampil tanpa layout.
    $this->template->set('datmenu', $this->Menus_model->pilih_menu());
    $this->template->set('datgroupmenu', $this->Menus_model->pilih_menu_group());
    $this->template->set('permission', $this->Menus_model->pilih_permission());
    $this->template->set('parent', $this->Menus_model->pilih_parent());

    $this->template->set('results', $data);
    $this->template->title('Menus');
    $this->template->render('list');
  }

  //Create New Customer
  private function runCreate()
  {
    $this->requirePermission($this->addPermission);
    $datmenu       = $this->Menus_model->pilih_menu();
    $datgroupmenu    = $this->Menus_model->pilih_menu_group();
    $permission      = $this->Menus_model->pilih_permission();
    $parent_id       = $this->Menus_model->pilih_parent();
    $this->template->set('datmenu', $datmenu);
    $this->template->set('datgroupmenu', $datgroupmenu);
    $this->template->set('permission', $permission);
    $this->template->set('parent', $parent_id);
    $this->template->title('Input Master Menus');
    $this->template->render('menus_form');
  }
  //Edit Menus
  private function runEdit()
  {
    $this->requirePermission($this->managePermission);
    $id = $this->uri->segment(3);
    if (!$this->isId($id)) return $this->failRedirect('invalid_input');
    $this->auditData['id'] = (string) (int) $id;
    $data  = $this->Menus_model->find_by(array('id' => (int) $id));
    if (!$data) return $this->failRedirect('not_found');
    $datmenu       = $this->Menus_model->pilih_menu();
    $datgroupmenu    = $this->Menus_model->pilih_menu_group();
    $permission      = $this->Menus_model->pilih_permission();
    $parent_id       = $this->Menus_model->pilih_parent();
    $this->template->set('datmenu', $datmenu);
    $this->template->set('datgroupmenu', $datgroupmenu);
    $this->template->set('permission', $permission);
    $this->template->set('parent', $parent_id);
    $this->template->set('data', $data);
    $this->template->title('Edit Master Menu');
    $this->template->render('menus_form');
  }
  private function runPrintRequest($id)
  {
    $this->requirePermission($this->viewPermission);
    $id_customer = $id;
    $mpdf = new mPDF('', '', '', '', '', '', '', '', '', '');
    $mpdf->SetImportUse();
    $mpdf->RestartDocTemplate();

    $cust_toko      =  $this->Toko_model->tampil_toko($id_customer)->result();
    $cust_setpen    =  $this->Penagihan_model->tampil_tagih($id_customer)->result();
    $cust_setpem    =  $this->Pembayaran_model->tampil_bayar($id_customer)->result();
    $cust_pic       =  $this->Pic_model->tampil_pic($id_customer)->result();
    $cust_data      =  $this->Customer_model->find_data('customer', $id_customer, 'id_customer');
    $inisial        =  $this->Customer_model->find_data('data_reff', $id_customer, 'id_customer');


    $this->template->set('cust_data', $cust_data);
    $this->template->set('inisial', $inisial);
    $this->template->set('cust_toko', $cust_toko);
    $this->template->set('cust_setpen', $cust_setpen);
    $this->template->set('cust_setpem', $cust_setpem);
    $this->template->set('cust_pic', $cust_pic);
    $show = $this->template->load_view('print_data', $data);

    $this->mpdf->WriteHTML($show);
    $this->mpdf->Output();
  }

  private function runDownloadExcel()
  {
    $this->requirePermission($this->viewPermission);
    $data = $this->Customer_model->select("customer.id_customer,
        customer.nm_customer,
        customer.bidang_usaha,
        customer.produk_jual,
        customer.kredibilitas,
        customer.alamat,
        customer.provinsi,
        customer.kota,
        customer.kode_pos,
        customer.telpon,
        customer.fax,
        customer.npwp,
        customer.alamat_npwp,
        customer.id_marketing,
        customer.referensi,
        customer.website,
        customer.foto
        ")->order_by('customer', 'ASC')->find_all();

    $objPHPExcel    = new PHPExcel();
    $objPHPExcel->getActiveSheet()->getColumnDimension('A')->setWidth(5);
    $objPHPExcel->getActiveSheet()->getColumnDimension('B')->setWidth(20);
    $objPHPExcel->getActiveSheet()->getColumnDimension('C')->setWidth(10);
    $objPHPExcel->getActiveSheet()->getColumnDimension('D')->setWidth(30);
    $objPHPExcel->getActiveSheet()->getColumnDimension('E')->setWidth(25);
    $objPHPExcel->getActiveSheet()->getColumnDimension('F')->setWidth(17);
    $objPHPExcel->getActiveSheet()->getColumnDimension('G')->setWidth(17);
    $objPHPExcel->getActiveSheet()->getColumnDimension('H')->setWidth(17);
    $objPHPExcel->getActiveSheet()->getColumnDimension('I')->setWidth(17);
    $objPHPExcel->getActiveSheet()->getColumnDimension('J')->setWidth(17);
    $objPHPExcel->getActiveSheet()->getColumnDimension('K')->setWidth(17);
    $objPHPExcel->getActiveSheet()->getColumnDimension('L')->setWidth(17);
    $objPHPExcel->getActiveSheet()->getColumnDimension('M')->setWidth(17);
    $objPHPExcel->getActiveSheet()->getColumnDimension('N')->setWidth(17);
    $objPHPExcel->getActiveSheet()->getColumnDimension('O')->setWidth(17);
    $objPHPExcel->getActiveSheet()->getColumnDimension('P')->setWidth(17);
    //$objPHPExcel->getActiveSheet()->getColumnDimension('Q')->setWidth(17);
    //// $objPHPExcel->getActiveSheet()->getColumnDimension('R')->setWidth(17);

    $objPHPExcel->getActiveSheet()->getStyle(1)->getFont()->setBold(true);
    $objPHPExcel->getActiveSheet()->getStyle(2)->getFont()->setBold(true);
    $objPHPExcel->getActiveSheet()->getStyle(3)->getFont()->setBold(true);

    $header = array(
      'alignment' => array(
        'horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER,
        'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER,
      ),
      'font' => array(
        'bold' => true,
        'color' => array('rgb' => '000000'),
        'name' => 'Verdana'
      )
    );
    $objPHPExcel->getActiveSheet()->getStyle("A1:P2")
      ->applyFromArray($header)
      ->getFont()->setSize(14);
    $objPHPExcel->getActiveSheet()->mergeCells('A1:P2');
    $objPHPExcel->setActiveSheetIndex(0)
      ->setCellValue('A1', 'Daftar Mitra')
      ->setCellValue('A3', 'No.')
      ->setCellValue('B3', 'No Anggota')
      ->setCellValue('C3', 'Nama Mitra')
      ->setCellValue('D3', 'Tempat Lahir')
      ->setCellValue('E3', 'Tanggal Lahir')
      ->setCellValue('F3', 'Warga Negara')
      ->setCellValue('G3', 'Jenis Kelamin')
      ->setCellValue('H3', 'Agama')
      ->setCellValue('I3', 'Alamat')
      ->setCellValue('J3', 'No HP')
      ->setCellValue('K3', 'Nama Bank')
      ->setCellValue('L3', 'No Rekening')
      ->setCellValue('M3', 'No KTP')
      ->setCellValue('N3', 'Email')
      ->setCellValue('O3', 'No Polisi')
      ->setCellValue('P3', 'Status');
    //->setCellValue('Q3', 'Hutang');
    //->setCellValue('R3', 'Hutang');

    $ex = $objPHPExcel->setActiveSheetIndex(0);
    $no = 1;
    $counter = 4;
    foreach ($data as $row):
      $tanggallahir = date('d-m-Y', strtotime($row->tanggallahir));
      $ex->setCellValue('A' . $counter, $no++);
      $ex->setCellValue('B' . $counter, strtoupper($row->nama_mitra));
      $ex->setCellValue('C' . $counter, $row->nim);
      $ex->setCellValue('D' . $counter, $row->tempatlahir);
      $ex->setCellValue('E' . $counter, $tanggallahir);
      $ex->setCellValue('F' . $counter, $row->warganegara);
      $ex->setCellValue('G' . $counter, $row->jeniskelamin);
      $ex->setCellValue('H' . $counter, $row->jeniskagamaelamin);
      $ex->setCellValue('I' . $counter, $row->alamataktif);
      $ex->setCellValue('J' . $counter, $row->nohp);
      $ex->setCellValue('K' . $counter, $row->norekeningbank);
      $ex->setCellValue('L' . $counter, $row->namabank);
      $ex->setCellValue('M' . $counter, $row->noktp);
      $ex->setCellValue('N' . $counter, $row->email);
      $ex->setCellValue('O' . $counter, $row->nopolisi);
      $ex->setCellValue('P' . $counter, $row->status_aktif);

      $counter = $counter + 1;
    endforeach;

    $objPHPExcel->getProperties()->setCreator("Yunaz Fandy")
      ->setLastModifiedBy("Yunaz Fandy")
      ->setTitle("Export Daftar Mitra")
      ->setSubject("Export Daftar Mitra")
      ->setDescription("Daftar Invoice for Office 2007 XLSX, generated by PHPExcel.")
      ->setKeywords("office 2007 openxml php")
      ->setCategory("PHPExcel");
    $objPHPExcel->getActiveSheet()->setTitle('Data Mitra');

    $objWriter  = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel2007');
    header('Last-Modified:' . gmdate("D, d M Y H:i:s") . 'GMT');
    header('Chace-Control: no-store, no-cache, must-revalation');
    header('Chace-Control: post-check=0, pre-check=0', FALSE);
    header('Pragma: no-cache');
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="ExportDataMitra' . date('Ymd') . '.xlsx"');

    $objWriter->save('php://output');
  }
}
