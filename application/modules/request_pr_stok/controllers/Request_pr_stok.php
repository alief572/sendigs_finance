<?php
defined('BASEPATH') or exit('No direct script access allowed');

// require_once 'vendor/autoload.php';

// use Mpdf\Mpdf;

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Request_pr_stok extends Admin_Controller
{
	use Document_activity_hook;

  //Permission
  protected $viewPermission   = 'PR_Stok.View';
  protected $addPermission    = 'PR_Stok.Add';
  protected $managePermission = 'PR_Stok.Manage';
  protected $deletePermission = 'PR_Stok.Delete';

  protected $id_user;
  protected $datetime;
  private $auditFinished = false;
  private $auditMethod;
  private $auditContext;

  public function __construct()
  {
    parent::__construct();
    $this->load->library(array('upload', 'Image_lib'));

    $this->load->model(array('Request_pr_stok/request_pr_stok_model'));
    date_default_timezone_set('Asia/Bangkok');

    $this->id_user  = $this->auth->user_id();
    $this->datetime = date('Y-m-d H:i:s');
    $this->auditMethod = $this->router->fetch_method();
    $this->auditContext = $this->auditMetadata();
    $this->startActivity('request_pr_stok', $this->auditMethod, function_exists('get_instance') && isset(get_instance()->uri) ? array(get_instance()->uri->segment(3)) : array());
    register_shutdown_function(function () {
      if (!$this->auditFinished) { $this->recordAudit('Aktivitas PR Stok terhenti sebelum hasil akhir', 0, array('outcome' => 'interrupted')); }
    });
  }

  public function index()
  {
    $this->auth->restrict($this->viewPermission);
    $session  = $this->session->userdata('app_session');
    $is_admin = $this->auth->is_admin();
    $user_id  = $this->auth->user_id();

    $this->db->select('
        a.*,
        b.nm_customer,
        e.nm_lengkap as request_by,
        DATE_FORMAT(a.created_date, "%d %M %Y") as request_date,
        GROUP_CONCAT(DISTINCT kb.no_doc SEPARATOR ", ") as no_doc_kasbon,
        MAX(kb.status) as kasbon_status,
        MAX(kb.sts_finance) as kasbon_sts_finance,
        MAX(kb.sts_reject) as kasbon_sts_reject,
        MAX(kb.st_reject) as kasbon_reject_reason,
        GROUP_CONCAT(DISTINCT np.no_non_po SEPARATOR ", ") as no_doc_non_po,
        MAX(pa_np.tgl_bayar) as tgl_bayar_dp,
        MAX(CASE WHEN pa_np.status = 2 OR np.sts = "2" THEN 1 ELSE 0 END) as dp_paid,
        GROUP_CONCAT(DISTINCT po.no_po SEPARATOR ", ") as no_doc_po,
        MAX(po.status) as po_status,
        MAX(CASE WHEN po.reject_reason IS NOT NULL AND po.reject_reason != "" THEN 1 ELSE 0 END) as po_rejected
    ')
      ->from('material_planning_base_on_produksi a')
      ->join('customer b', 'b.id_customer = a.id_customer', 'left')
      ->join('users e', 'e.id_user = a.created_by', 'left')
      ->join('tr_pr_detail_kasbon pdk', 'pdk.no_pr = a.no_pr', 'left')
      ->join('tr_kasbon kb', 'kb.no_doc = pdk.id_kasbon OR kb.id_pr = a.no_pr', 'left')
      ->join('tr_pr_non_po np', "np.no_pr = a.no_pr AND np.jenis_pr = 'pr stock'", 'left', FALSE)
      ->join('payment_approve pa_np', 'pa_np.no_doc = np.no_non_po AND pa_np.status = 2', 'left')
      ->join('tr_purchase_order po', 'po.no_pr = a.no_pr', 'left')
      ->where('a.category', 'pr stok')
      ->where('a.booking_date <>', null)
      ->where('a.close_pr', null);

    if (!$is_admin) {
      $this->db->where('a.created_by', $user_id);
    }

    $get_data = $this->db->group_by('a.so_number')
      ->order_by('a.created_date', 'desc')
      ->get()
      ->result();

    $this->template->set('result', $get_data);
    $this->template->title('Purchasing Request / PR Stok');
    $this->template->render('index');
    $this->recordAudit('View index request pr stok', 1, array(), true);
  }

  public function data_side_approval_pr_material()
  {
    $this->guard(array($this->viewPermission));
    $this->request_pr_stok_model->data_side_approval_pr_material();
    $this->recordAudit('Mencari daftar approval PR Stok', 1, array());
  }

  public function add()
  {
    $this->guard(array($this->addPermission));
    $data = [
      'category' => $this->db->get_where('accessories_category', array('deleted_date' => NULL))->result_array()
    ];
    $this->template->title('Re-Order Point Stok');
    $this->template->render('add', $data);
    $this->recordAudit('Membuka form PR Stok', 1, array());
  }

  public function add_new()
  {
    $this->guard(array($this->addPermission));
    $data = [
      'category' => $this->db->get_where('accessories_category', array('deleted_date' => NULL))->result_array()
    ];
    $this->template->title('Re-Order Point Stok');
    $this->template->render('add_new', $data);
    $this->recordAudit('Membuka form PR Stok baru', 1, array());
  }

  public function server_side_reorder_point()
  {
    $this->guard(array($this->viewPermission));
    $this->request_pr_stok_model->get_data_json_reorder_point();
    $this->recordAudit('Mencari reorder point', 1, array());
  }

  public function server_side_reorder_point_new()
  {
    $this->guard(array($this->viewPermission));
    $this->request_pr_stok_model->server_side_reorder_point_new();
    $this->recordAudit('Mencari reorder point baru', 1, array());
  }

  public function clear_update_reorder($id_category)
  {
    $this->guard(array($this->addPermission));
    if (!$this->isAjaxPost()) return $this->reject('Metode tidak diizinkan.');
    $data = $this->input->post();
    $tgl_now = date('Y-m-d');
    $tgl_next_month = date('Y-m-' . '20', strtotime('+1 month', strtotime($tgl_now)));


    $get_materials   = $this->db->get_where('accessories', array('id_category' => $id_category))->result_array();

    $ArrUpdate = array();
    foreach ($get_materials as $key => $value) {
      $ArrUpdate[$key]['id'] = $value['id'];
      $ArrUpdate[$key]['request'] = 0;
      $ArrUpdate[$key]['request_pack'] = 0;
      $ArrUpdate[$key]['tgl_dibutuhkan'] = $tgl_next_month;
    }

    $this->db->trans_start();
    if ($ArrUpdate) { $this->db->update_batch('accessories', $ArrUpdate, 'id'); }
    $completed = $this->db->trans_complete();

    if ($completed === false || $this->db->trans_status() === FALSE) {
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

    }
    $this->recordAudit('Clear all propose request material', $Arr_Data['status'], array(), $Arr_Data['status'] === 1);
    echo json_encode($Arr_Data);
  }

  public function save_reorder_change()
  {
    $this->guard(array($this->addPermission));
    $data = $this->input->post();

    $id_material  = $data['id_material'];
    $purchase     = str_replace(',', '', (string) ($data['purchase'] ?? ''));
    // Kolom dikosongkan = 0 (PHP 8: '' / angka melempar TypeError sehingga update tidak tersimpan).
    if ($purchase === '' || !is_numeric($purchase)) {
      $purchase = 0;
    }
    // $purchase_pack     = str_replace(',', '', $data['purchase_pack']);
    $tanggal      = $data['tanggal'];
    $info         = $data['info'];

    $get_accessories = $this->db->get_where('accessories', ['id' => $id_material])->row();
    $konversi_acc = (!empty($get_accessories) && $get_accessories->konversi > 0) ? $get_accessories->konversi : 1;
    $purchase_pack = ($purchase / $konversi_acc);

    $get_price_ref = $this->db->select('price_reference')->get_where('budget_rutin_detail', ['id_barang' => $id_material])->row();

    $price_ref = (!empty($get_accessories)) ? $get_accessories->price_ref_use : 0;


    $ArrHeader = array(
      'info_pr'          => $info,
      'request'       => $purchase,
      'request_pack' => $purchase_pack,
      'tgl_dibutuhkan' => $tanggal,
      'price_ref_use' => $price_ref
    );
    // print_r($ArrHeader);
    // exit;
    $this->db->trans_start();
    $this->db->where('id', $id_material);
    $this->db->update('accessories', $ArrHeader);
    $completed = $this->db->trans_complete();

    if ($completed === false || $this->db->trans_status() === FALSE) {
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

    }
    $this->recordAudit('Change propose request material ' . $id_material . ' / ' . $purchase . ' / ' . $tanggal, $Arr_Data['status'], array(), $Arr_Data['status'] === 1);
    echo json_encode($Arr_Data);
  }

  public function save_reorder_all()
  {
    $this->guard(array($this->addPermission));
    $data = $this->input->post();

    $Ym         = date('ym');
    $qIPP        = "SELECT MAX(so_number) as maxP FROM material_planning_base_on_produksi WHERE so_number LIKE 'P" . $Ym . "%' ";
    $resultIPP  = $this->db->query($qIPP)->result_array();
    $angkaUrut2  = $resultIPP[0]['maxP'];
    $urutan2    = (int)substr((string) $angkaUrut2, 5, 5);
    $urutan2++;
    $urut2      = sprintf('%05s', $urutan2);
    $so_number      = "P" . $Ym . $urut2;
    $this->auditContext['so_number'] = $so_number;

    $id_category     = $data['category'] ?? '';
    if (!is_scalar($id_category) || !in_array((string)($data['tingkat_pr'] ?? ''), array('', '1', '2'), true)) return $this->reject('Data pengajuan tidak valid.');


    // $getraw_materials   = $this->db->get_where('accessories', array('id_category' => $id_category, 'deleted_date' => NULL, 'status' => '1', 'request >' => 0))->result_array();

    $getraw_materials = $this->db->query('SELECT a.* FROM accessories a WHERE a.id_category = ' . $this->db->escape($id_category) . ' AND a.deleted_date IS NULL AND a.status = "1" AND (a.request_pack > 0)')->result_array();

    $ArrSaveDetail = [];
    $SUM = 0;
    foreach ($getraw_materials as $key => $value) {
      $SUM += $value['request'];

      $this->db->select('a.price_reference');
      $this->db->from('budget_rutin_detail a');
      $this->db->where('a.id_barang', $value['id']);
      $get_price_ref = $this->db->get()->row();

      $price_ref = $get_price_ref->price_reference ?? $value['price_ref_use'];

      $ArrSaveDetail[$key]['so_number'] = $so_number;
      $ArrSaveDetail[$key]['id_material'] = $value['id'];
      $ArrSaveDetail[$key]['propose_purchase'] = $value['request'];
      $ArrSaveDetail[$key]['price_ref'] = $price_ref;
    }

    if (!$ArrSaveDetail) {
      $this->recordAudit('Pengajuan PR Stok kosong', 0);
      echo json_encode(array('status' => 0, 'pesan' => 'Tidak ada material untuk diajukan.'));
      return;
    }
    $ArrSaveHeader = array(
      'so_number'   => $so_number,
      'no_pr'   => generateNoPR(),
      'category'     => 'pr stok',
      'tgl_so'     => date('Y-m-d'),
      'id_customer'   => 'C100-2401002',
      'project' => 'Pengisian Stok Internal',
      'qty_propose' => $SUM,
      'tgl_dibutuhkan' => $value['tgl_dibutuhkan'],
      'created_by'      => $this->id_user,
      'created_date'    => $this->datetime,
      'booking_by'      => $this->id_user,
      'booking_date'    => $this->datetime,
      'tingkat_pr' => $data['tingkat_pr'] ?? null,
      // Dihitung ulang di server: angka dari browser bisa diubah sebelum dikirim.
      'nilai_budget' => $this->budgetValue($id_category),
      'nilai_pengajuan' => $this->requestValue($id_category)
    );

    // print_r($ArrSaveHeader);
    // print_r($ArrSaveDetail);
    // exit;

    $this->db->trans_start();
    $insert_stok = $this->db->insert('material_planning_base_on_produksi', $ArrSaveHeader);
    if (!$insert_stok) {
      $this->db->trans_rollback();
      $this->recordAudit('Gagal menyimpan PR Stok', 0);
      echo json_encode(array('status' => 0, 'pesan' => 'Gagal menyimpan PR Stok.'));
      return;
    }
    if (!empty($ArrSaveDetail)) {
      $insert_pr_stok_detail = $this->db->insert_batch('material_planning_base_on_produksi_detail', $ArrSaveDetail);
      if (!$insert_pr_stok_detail) {
        $this->db->trans_rollback();
        $this->recordAudit('Gagal menyimpan PR Stok', 0);
        echo json_encode(array('status' => 0, 'pesan' => 'Gagal menyimpan PR Stok.'));
        return;
      }
    }
    $completed = $this->db->trans_complete();

    if ($completed === false || $this->db->trans_status() === FALSE) {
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

    }
    $this->recordAudit('Save pengajuan propose material all', $Arr_Data['status'], array(), $Arr_Data['status'] === 1);
    echo json_encode($Arr_Data);
  }

  public function save_reorder_change_date()
  {
    $this->guard(array($this->addPermission));
    $data = $this->input->post();

    $tanggal         = $data['tanggal'];
    $id_category     = $data['id_category'];
    $get_materials   = $this->db->get_where('accessories', array('id_category' => $id_category))->result_array();

    $ArrUpdate = array();
    foreach ($get_materials as $key => $value) {
      $ArrUpdate[$key]['id'] = $value['id'];
      $ArrUpdate[$key]['tgl_dibutuhkan'] = $tanggal;
    }

    $this->db->trans_start();
    if ($ArrUpdate) { $this->db->update_batch('accessories', $ArrUpdate, 'id'); }
    $completed = $this->db->trans_complete();

    if ($completed === false || $this->db->trans_status() === FALSE) {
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

    }
    $this->recordAudit('Change propose request material tgl dibutuhkan all ' . $tanggal, $Arr_Data['status'], array(), $Arr_Data['status'] === 1);
    echo json_encode($Arr_Data);
  }

  public function detail_planning($so_number = null)
  {
    $this->guard($this->readerPermissions());
    if (!$this->readable($so_number)) return $this->missing();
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
    $detail     = $this->db
      ->select('a.*, b.max_stok, b.min_stok, b.stock_name, b.no_coa, b.nm_coa')
      ->join('accessories b', 'a.id_material=b.id', 'left')
      ->get_where(
        'material_planning_base_on_produksi_detail a',
        array(
          'a.so_number' => $so_number
        )
      )
      ->result_array();

    if (empty($header)) {
      $this->recordAudit('Dokumen PR Stok tidak ditemukan', 0, array('outcome' => 'not_found'));
      echo 'Dokumen PR Stok tidak ditemukan.';
      return;
    }

    $data = [
      'so_number' => $so_number,
      'header' => $header,
      'detail' => $detail,
      'GET_LEVEL4'   => get_inventory_lv4(),
      'GET_STOK_PUSAT' => getStokMaterial(1)
    ];

    $this->template->title('Detail PR - ' . $so_number);
    $this->template->render('detail_planning', $data);
    $this->recordAudit('Membaca detail PR Stok', !empty($header) ? 1 : 0, array('so_number' => $so_number));
  }

  public function edit_planning($so_number = null)
  {
    $this->guard(array($this->managePermission));
    if (!$this->writableDocument($so_number)) return $this->missing();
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
    $detail     = $this->db
      ->select('a.*, b.max_stok, b.min_stok, b.stock_name')
      ->join('accessories b', 'a.id_material=b.id', 'left')
      ->get_where(
        'material_planning_base_on_produksi_detail a',
        array(
          'a.so_number' => $so_number
        )
      )
      ->result_array();

    $this->db->select('a.*');
    $this->db->from('accessories a');
    $this->db->where('(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = ' . $this->db->escape($so_number) . ' AND aa.id_material = a.id) <', 1);
    $list_stok_non_pr = $this->db->get()->result_array();

    if (empty($header)) {
      $this->recordAudit('Dokumen PR Stok tidak ditemukan', 0, array('outcome' => 'not_found'));
      echo 'Dokumen PR Stok tidak ditemukan.';
      return;
    }

    $data = [
      'so_number' => $so_number,
      'header' => $header,
      'detail' => $detail,
      'list_stok_non_pr' => $list_stok_non_pr,
      'GET_LEVEL4'   => get_inventory_lv4(),
      'GET_STOK_PUSAT' => getStokMaterial(1)
    ];

    $this->template->title('Edit PR - ' . $so_number);
    $this->template->render('edit_planning', $data);
    $this->recordAudit('Membuka edit PR Stok', !empty($header) ? 1 : 0, array('so_number' => $so_number));
  }

  public function process_update_all()
  {
    $this->guard(array($this->managePermission));
    $doc = $this->writableDocument($this->input->post('so_number'));
    if (!$doc) return $this->reject('Dokumen PR Stok tidak ditemukan.');
    if ($this->isProcessed($doc)) return $this->reject('PR sudah ditutup atau sudah diproses, tidak bisa diubah.');
    if (!$this->validDetail($doc, $this->input->post('detail'))) return $this->reject('Daftar item tidak valid.');
    $data       = $this->input->post();
    $detail      = $data['detail'];
    $so_number  = $data['so_number'];

    $ArrUpdate = [];
    foreach ($detail as $key => $value) {
      $ArrUpdate[$key]['id'] = $value['id'];
      $ArrUpdate[$key]['propose_purchase'] = str_replace(',', '', $value['qty']);
    }

    $get_pr = $this->db->get_where('material_planning_base_on_produksi', ['so_number' => $so_number])->row();


    $this->db->trans_start();
    $this->db->update(
      'material_planning_base_on_produksi',
      [
        'no_rev' => ($get_pr->no_rev + 1),
        'tgl_dibutuhkan' => $data['tgl_dibutuhkan'],
        'tingkat_pr' => $data['tingkat_pr'],
        'keterangan_1' => $data['keterangan_1'] ?? '',
        'keterangan_2' => $data['keterangan_2'] ?? '',
        'keterangan_3' => $data['keterangan_3'] ?? '',
      ],
      [
        'so_number' => $so_number
      ]
    );
    if (!empty($ArrUpdate)) {
      $this->db->update_batch('material_planning_base_on_produksi_detail', $ArrUpdate, 'id');
    }
    $this->resetApproval($so_number);
    $completed = $this->db->trans_complete();

    if ($completed === false || $this->db->trans_status() === FALSE) {
      $this->db->trans_rollback();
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

    }
    $this->recordAudit("Update qty pr material  : " . $so_number, $Arr_Data['status'], array(), $Arr_Data['status'] === 1);
    echo json_encode($Arr_Data);
  }

  public function auto_update_rutin()
  {
    $this->guard(array($this->addPermission));
    if (!$this->isAjaxPost()) return $this->reject('Metode tidak diizinkan.');
    $data = $this->input->post();
    $category_awal = $this->uri->segment(3);
    $tgl_now = date('Y-m-d');
    $tgl_next_month = date('Y-m-' . '20', strtotime('+1 month', strtotime($tgl_now)));
    $get_rutin   = $this->db->get_where('accessories', array('id_category' => $category_awal))->result_array();
    $ArrUpdate = [];

    foreach ($get_rutin as $key => $value) {
      $get_kebutuhan   = $this->db->select('SUM(kebutuhan_month) AS sum_keb')->get_where('budget_rutin_detail', array('id_barang' => $value['id']))->row();
      $get_stock     = $this->db->select('SUM(qty_stock) AS stock')->where('id_gudang', 1)->get_where('warehouse_stock', array('id_material' => $value['id'], 'id_gudang' => 1))->result();
      $get_konversi = $this->db->select('a.konversi, a.max_stok')->get_where('accessories a', ['a.id' => $value['id']])->row_array();

      $konversi = (!empty($get_konversi)) ? $get_konversi['konversi'] : 1;
      $max_stok = ($get_kebutuhan->sum_keb * 1.5);

      $get_price_ref = $this->db->select('price_reference')->get_where('budget_rutin_detail', ['id_barang' => $value['id']])->row();
      $price_ref = (!empty($get_price_ref)) ? $get_price_ref->price_reference : 0;

      $stock_oke   = (!empty($get_stock[0]->stock)) ? $get_stock[0]->stock : 0;
      $purchase   = ($max_stok - $stock_oke);
      $purchase2   = ($purchase < 0) ? 0 : ceil($purchase);
      // if (($max_stok * $konversi) > $stock_oke) {
      //   $purchase2 = ceil($purchase);
      // } else if (($max_stok * $konversi) == $stock_oke) {
      //   $purchase2 = (($max_stok * $konversi) * 0.5);
      // } else {
      //   $purchase2 = 0;
      // }

      $ArrUpdate[$key]['id'] = $value['id'];
      $ArrUpdate[$key]['request'] = $purchase2;
      $ArrUpdate[$key]['request_pack'] = ($purchase2 / $konversi);
      $ArrUpdate[$key]['tgl_dibutuhkan'] = $tgl_next_month;
      $ArrUpdate[$key]['spec_pr'] = null;
      $ArrUpdate[$key]['info_pr'] = null;
      $ArrUpdate[$key]['price_ref_use'] = $price_ref;
    }

    $this->db->trans_start();
    if (!empty($ArrUpdate)) {
      $this->db->update_batch('accessories', $ArrUpdate, 'id');
    }
    $completed = $this->db->trans_complete();

    if ($completed === false || $this->db->trans_status() === FALSE) {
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

    }
    $this->recordAudit('Update auto rutin pr', $Arr_Data['status'], array(), $Arr_Data['status'] === 1);
    echo json_encode($Arr_Data);
  }

  public function PrintH2($id_pr)
  {
    $this->guard($this->readerPermissions());
    if (!$this->readable($id_pr)) return $this->missing();
    $header = $this->request_pr_stok_model->getPRStockHeader($id_pr);
    $detail = $this->request_pr_stok_model->getPRStockDetail($id_pr);

    if (empty($header)) {
      $this->recordAudit('Dokumen PR Stok tidak ditemukan', 0, array('outcome' => 'not_found'));
      echo 'Dokumen PR Stok tidak ditemukan.';
      return;
    }

    $data = [
      'header' => $header,
      'detail' => $detail
    ];

    $this->load->view('Print', $data);
    $this->recordAudit('Menyiapkan cetak PR Stok', !empty($header) ? 1 : 0, array('so_number' => $id_pr));
  }

  public function edit_detail()
  {
    $this->guard(array($this->managePermission));
    $doc = $this->itemDocument($this->input->post('id'));
    if (!$doc) return $this->reject('Dokumen PR Stok tidak ditemukan.');
    if ($this->isProcessed($doc)) return $this->reject('PR sudah ditutup atau sudah diproses, tidak bisa diubah.');
    if (!$this->isNumber($this->input->post('qty'))) return $this->reject('Qty tidak valid.');
    $post = $this->input->post();

    $this->db->trans_begin();

    $ArrUpdate = [
      'propose_purchase' => str_replace(',', '', $post['qty']),
      'note' => $post['notes'] ?? ''
    ];

    // print_r($ArrUpdate);

    $this->db->update('material_planning_base_on_produksi_detail', $ArrUpdate, ['id' => $post['id']]);
    $this->resetApproval($doc->so_number);

    if ($this->db->trans_status() === FALSE) {
      $this->db->trans_rollback();
      $valid = 0;
    } else {
      $committed = $this->db->trans_commit();
      $valid = $committed === false ? 0 : 1;
      if (!$valid) { $this->db->trans_rollback(); }
    }

    $this->recordAudit('Memproses PR Stok: edit_detail', $valid);
    echo json_encode(['status' => $valid]);
  }

  public function del_detail()
  {
    $this->guard(array($this->managePermission));
    $doc = $this->itemDocument($this->input->post('id'));
    if (!$doc) return $this->reject('Dokumen PR Stok tidak ditemukan.');
    if ($this->isProcessed($doc)) return $this->reject('PR sudah ditutup atau sudah diproses, tidak bisa diubah.');
    $id = $this->input->post('id');

    $this->db->trans_begin();

    $this->db->delete('material_planning_base_on_produksi_detail', ['id' => $id]);
    $this->resetApproval($doc->so_number);

    if ($this->db->trans_status() === false) {
      $this->db->trans_rollback();
      $valid = 0;
    } else {
      $committed = $this->db->trans_commit();
      $valid = $committed === false ? 0 : 1;
      if (!$valid) { $this->db->trans_rollback(); }
    }

    $this->recordAudit('Memproses PR Stok: del_detail', $valid);
    echo json_encode([
      'status' => $valid
    ]);
  }

  public function refresh_pr_detail()
  {
    $this->guard(array($this->managePermission));
    if (!$this->writableDocument($this->input->post('so_number'))) return $this->missing();
    $post = $this->input->post();
    $so_number = $post['so_number'];

    $detail     = $this->db
      ->select('a.*, b.max_stok, b.min_stok, b.nama as nm_material')
      ->join('new_inventory_4 b', 'a.id_material=b.code_lv4', 'left')
      ->get_where(
        'material_planning_base_on_produksi_detail a',
        array(
          'a.so_number' => $so_number
        )
      )
      ->result_array();

    $hasil = '';
    $GET_LEVEL4 = get_inventory_lv4();
    $GET_STOK_PUSAT = getStokMaterial(1);
    foreach ($detail as $key => $value) {
      $key++;
      $nm_material   = (!empty($GET_LEVEL4[$value['id_material']]['nama'])) ? $GET_LEVEL4[$value['id_material']]['nama'] : '';
      $stock_free   = $value['stock_free'];
      $use_stock     = $value['use_stock'];
      $sisa_free     = $stock_free - $use_stock;
      $propose     = $value['propose_purchase'];



      if ($propose > 0) {
        $hasil .= "<tr>";
        $hasil .= "<td class='text-center'>" . $key . "</td>";
        $hasil .= "	<td class='text-left'>" . html_escape($value['nm_material']) . "
            
            </td>";
        $hasil .= "<td class='text-right min_stok'>" . number_format($value['min_stok'], 2) . "</td>";
        $hasil .= "<td class='text-right max_stok'>" . number_format($value['max_stok'], 2) . "</td>";
        $hasil .= "<td class='text-right min_order'>" . number_format(0, 2) . "</td>";
        if ($value['status_app'] == 'N') {
          $hasil .= "<td align='center'>";
          $hasil .= "<input type='hidden' name='detail[" . $key . "][id]' value='" . $value['id'] . "'>";
          $hasil .= "<input type='text' name='detail[" . $key . "][qty]' class='form-control input-sm text-center qty_pr_" . $value['id'] . " autoNumeric2' style='width:100px;' value='" . html_escape($propose) . "'>";
          $hasil .= "</td>";
          $hasil .= "<td class='text-center'><span class='badge bg-blue text-bold'>Waiting Process</span></td>";
        }
        if ($value['status_app'] == 'Y') {
          $hasil .= "<td class='text-center'>" . number_format($propose, 2) . "</td>";
          $hasil .= "<td class='text-center'><span class='badge bg-green text-bold'>Approved</span></td>";
        }
        if ($value['status_app'] == 'D') {
          $hasil .= "<td class='text-center'>" . number_format($propose, 2) . "</td>";
          $hasil .= "<td class='text-center'><span class='badge bg-red text-bold'>Rejected</span></td>";
        }
        $hasil .= "<td class='text-center'><input type='text' class='form-control notes_" . $value['id'] . "' name='detail[" . $key . "][note]' value='" . html_escape($value['note']) . "'></td>";
        $hasil .= '<td class="text-center">
            <button type="button" class="btn btn-sm btn-warning edit_detail" data-id="' . $value['id'] . '"><i class="fa fa-edit"></i></button>
            <button type="button" class="btn btn-sm btn-danger del_detail" data-id="' . $value['id'] . '"><i class="fa fa-trash"></i></button>
          </td>';
        $hasil .= "</tr>";
      }
    }

    echo $hasil;
    $this->recordAudit('Membaca detail material PR Stok', 1, array());
  }

  public function add_stok()
  {
    $this->guard(array($this->managePermission));
    $doc = $this->writableDocument($this->input->post('so_number'));
    if (!$doc) return $this->reject('Dokumen PR Stok tidak ditemukan.');
    if ($this->isProcessed($doc)) return $this->reject('PR sudah ditutup atau sudah diproses, tidak bisa diubah.');
    if (!$this->isNumber($this->input->post('qty'))) return $this->reject('Qty tidak valid.');
    $post = $this->input->post();
    $get_material = $this->db->get_where('accessories', ['id' => $post['id']])->row();

    $price_ref = (!empty($get_material) && $get_material->price_ref_use !== null) ? $get_material->price_ref_use : 0;

    $this->db->trans_begin();


    $ArrData = [
      'so_number' => $post['so_number'],
      'id_material' => $post['id'],
      'propose_purchase' => str_replace(',', '', $post['qty']),
      'status_app' => 'N',
      'note' => $post['notes'] ?? '',
      'price_ref' => $price_ref
    ];
    $insert = $this->db->insert('material_planning_base_on_produksi_detail', $ArrData);
    if (!$insert) {
      $this->db->trans_rollback();
      $this->recordAudit('Gagal menambahkan material PR Stok', 0);
      echo json_encode(array('status' => 0, 'msg' => 'Gagal menyimpan material.'));
      return;
    }
    $this->resetApproval($doc->so_number);

    if ($this->db->trans_status() === FALSE) {
      $this->db->trans_rollback();

      $valid = 0;
      $msg = "Sorry, please try again !";
    } else {
      $committed = $this->db->trans_commit();

      $valid = $committed === false ? 0 : 1;
      if (!$valid) { $this->db->trans_rollback(); }
      $msg = "Success, new material has been added";
    }

    $this->recordAudit('Memproses PR Stok: add_stok', $valid);
    echo json_encode([
      'status' => $valid,
      'msg' => $msg
    ]);
  }

  public function check_inputed_qty_stock()
  {
    $this->guard(array($this->viewPermission));
    $get_data = $this->db->query('
      SELECT
        id
      FROM
        accessories
      WHERE
        request_pack > 0
    ')->num_rows();

    echo json_encode([
      'jumlah_data' => $get_data
    ]);
    $this->recordAudit('Menghitung material PR Stok', 1, array());
  }

  public function close_pr_modal()
  {
    $this->guard(array($this->deletePermission));
    if (!$this->writableDocument($this->input->post('so_number'))) return $this->missing();
    $so_number = $this->input->post('so_number');

    $get_no_pr = $this->db->get_where('material_planning_base_on_produksi', ['so_number' => $so_number])->row();

    if (empty($get_no_pr)) {
      $this->recordAudit('Dokumen PR Stok tidak ditemukan', 0, array('outcome' => 'not_found'));
      echo 'Dokumen PR Stok tidak ditemukan.';
      return;
    }
    $this->template->set('no_pr', $get_no_pr->no_pr);
    $this->template->set('so_number', $so_number);
    $this->template->render('close_pr_modal');
    $this->recordAudit('Membuka form penutupan PR Stok', 1, array());
  }

  public function close_pr()
  {
    $this->guard(array($this->deletePermission));
    if (!$this->writableDocument($this->input->post('so_number'))) return $this->reject('Dokumen PR Stok tidak ditemukan.');
    $so_number = $this->input->post('so_number');
    $close_pr_reason = $this->input->post('close_pr_reason');

    $this->db->trans_start();

    $update_close_pr = $this->db->update('material_planning_base_on_produksi', ['close_pr' => 1, 'close_pr_desc' => $close_pr_reason], ['so_number' => $so_number]);

    if ($this->db->trans_status() === false) {
      $this->db->trans_rollback();

      $valid = 0;
    } else {
      $committed = $this->db->trans_commit();

      $valid = $committed === false ? 0 : 1;
      if (!$valid) { $this->db->trans_rollback(); }
    }

    $this->recordAudit('Memproses PR Stok: close_pr', $valid);
    echo json_encode([
      'status' => $valid
    ]);
  }

  public function hitung_budget()
  {
    $this->guard(array($this->addPermission));
    echo json_encode(['nilai_budget' => $this->budgetValue($this->input->post('category'))]);
    $this->recordAudit('Menghitung budget PR Stok', 1, array());
  }

  public function hitung_pengajuan()
  {
    $this->guard(array($this->addPermission));
    echo json_encode(['nilai_pengajuan' => $this->requestValue($this->input->post('category'))]);
    $this->recordAudit('Menghitung pengajuan PR Stok', 1, array());
  }

  private function budgetValue($category)
  {
    $this->db->select('a.kebutuhan_month, a.price_reference');
    $this->db->from('budget_rutin_detail a');
    $this->db->join('accessories b', 'b.id = a.id_barang');
    $this->db->where('b.id_category', $category);
    $total = 0;
    foreach ($this->db->get()->result() as $item) {
      $total += ($item->kebutuhan_month * $item->price_reference);
    }
    return $total;
  }

  private function requestValue($category)
  {
    $this->db->select('a.request, a.price_ref_use, b.price_reference');
    $this->db->from('accessories a');
    $this->db->join('budget_rutin_detail b', 'b.id_barang = a.id', 'left');
    $this->db->where('a.id_category', $category);
    $this->db->where('a.request >', 0);
    $total = 0;
    foreach ($this->db->get()->result() as $item) {
      $total += ($item->request * ($item->price_reference ?? $item->price_ref_use));
    }
    return $total;
  }

  private function guard($permissions)
  {
    foreach ($permissions as $permission) {
      if (has_permission($permission)) return;
    }
    $this->recordAudit('Akses PR Stok ditolak', 0, array('outcome' => 'permission_denied'));
    $this->auth->restrict($permissions[0]);
  }

  /** Modul lain yang menautkan detail/cetak PR Stok. */
  private function viewerPermissions()
  {
    return array('Approval_PR_Stock.View', 'Approval_PR_Stok_Head.View', 'Approval_PR_Stock_Cost_Control.View',
      'Approval_PR_Stock_Management.View', 'Approval_Non_PO.View', 'Closed_PR.View');
  }

  private function readerPermissions()
  {
    return array_merge(array($this->viewPermission), $this->viewerPermissions());
  }

  /** Hanya dokumen PR Stok: tabelnya dipakai bersama PR Material. */
  private function document($so_number)
  {
    if (!is_string($so_number) || $so_number === '') return null;
    return $this->db->get_where('material_planning_base_on_produksi', array('so_number' => $so_number, 'category' => 'pr stok'))->row();
  }

  private function owns($doc)
  {
    return $this->auth->is_admin() || (string)$doc->created_by === (string)$this->auth->user_id();
  }

  private function readable($so_number)
  {
    $doc = $this->document($so_number);
    if (!$doc) return false;
    foreach ($this->viewerPermissions() as $permission) {
      if (has_permission($permission)) return true;
    }
    return $this->owns($doc);
  }

  private function writableDocument($so_number)
  {
    $doc = $this->document($so_number);
    return ($doc && $this->owns($doc)) ? $doc : null;
  }

  private function itemDocument($id)
  {
    if (!is_scalar($id) || $id === '') return null;
    $item = $this->db->get_where('material_planning_base_on_produksi_detail', array('id' => $id))->row();
    return $item ? $this->writableDocument($item->so_number) : null;
  }

  private function detailIds($so_number)
  {
    return array_column($this->db->get_where('material_planning_base_on_produksi_detail', array('so_number' => $so_number))->result_array(), 'id');
  }

  private function isNumber($value)
  {
    return is_scalar($value) && is_numeric(str_replace(',', '', (string)$value));
  }

  private function validDetail($doc, $detail)
  {
    if (!is_array($detail) || empty($detail)) return false;
    $owned = array_map('strval', $this->detailIds($doc->so_number));
    foreach ($detail as $row) {
      if (!isset($row['id'], $row['qty']) || !is_scalar($row['id']) || !in_array((string)$row['id'], $owned, true) || !$this->isNumber($row['qty'])) return false;
    }
    return true;
  }

  /** PR yang ditutup atau sudah menjadi PO, kasbon, atau non-PO tidak boleh berubah. */
  private function isProcessed($doc)
  {
    if (!empty($doc->close_pr)) return true;
    $no_pr = isset($doc->no_pr) ? $doc->no_pr : '';
    if ($no_pr !== '' && $no_pr !== null) {
      $links = array('tr_purchase_order' => array('no_pr' => $no_pr), 'tr_pr_detail_kasbon' => array('no_pr' => $no_pr),
        'tr_kasbon' => array('id_pr' => $no_pr), 'tr_pr_non_po' => array('no_pr' => $no_pr, 'jenis_pr' => 'pr stock'));
      foreach ($links as $table => $where) {
        if ($this->db->get_where($table, $where)->num_rows() > 0) return true;
      }
    }
    $ids = $this->detailIds($doc->so_number);
    if (!$ids) return false;
    $this->db->where_in('idpr', $ids);
    $this->db->where("(tipe IS NULL OR tipe = '')", null, false);
    return $this->db->get('dt_trans_po')->num_rows() > 0;
  }

  /** Item berubah: semua approval dihapus dan PR harus disetujui ulang dari Head. */
  private function resetApproval($so_number)
  {
    $header = array('rejected' => null, 'app_post' => null);
    foreach (array('1', '2', '3') as $level) {
      foreach (array('app_' . $level, 'sts_reject' . $level) as $column) {
        $header[$column] = null;
        $header[$column . '_by'] = null;
        $header[$column . '_date'] = null;
      }
    }
    $this->db->update('material_planning_base_on_produksi', $header, array('so_number' => $so_number));
    $this->db->update('material_planning_base_on_produksi_detail',
      array('status_app' => 'N', 'app_by' => null, 'app_date' => null, 'propose_rev' => null), array('so_number' => $so_number));
  }

  private function isAjaxPost()
  {
    return $this->input->method() === 'post' && $this->input->is_ajax_request();
  }

  private function reject($message)
  {
    $this->recordAudit('PR Stok ditolak', 0, array('outcome' => 'rejected'));
    echo json_encode(array('status' => 0, 'pesan' => $message, 'msg' => $message));
  }

  private function missing()
  {
    $this->recordAudit('Dokumen PR Stok tidak ditemukan', 0, array('outcome' => 'not_found'));
    echo 'Dokumen PR Stok tidak ditemukan.';
  }

  private function auditMetadata()
  {
    $data = array();
    foreach (array('id', 'id_material', 'id_category', 'category', 'so_number', 'qty', 'purchase', 'tanggal', 'tgl_dibutuhkan', 'tingkat_pr', 'nilai_budget', 'nilai_pengajuan') as $key) {
      $value = $this->input->post($key);
      if (is_scalar($value) || $value === null) { $data[$key] = is_string($value) ? mb_substr($value, 0, 256, 'UTF-8') : $value; }
    }
    $search = $this->input->post('search');
    $data['search'] = is_array($search) ? ($search['value'] ?? '') : (is_scalar($search) ? $search : '');
    $data['search'] = mb_substr((string) $data['search'], 0, 256, 'UTF-8');
    $order = $this->input->post('order');
    $data['sort'] = array('column' => isset($order[0]['column']) ? (int) $order[0]['column'] : null,
      'direction' => isset($order[0]['dir']) && $order[0]['dir'] === 'asc' ? 'asc' : 'desc');
    foreach (array('start', 'length', 'draw') as $key) { $data[$key] = (int) $this->input->get($key); }
    return $data;
  }

  private function recordAudit($message, $status, $data = array(), $legacy = false)
  {
    if ($this->auditFinished) { return false; }
    $this->auditFinished = true;
    $context = array('module' => 'request_pr_stok', 'methode' => $this->auditMethod,
      'data' => array_merge($this->auditContext, $data));
    $activity = $context['data'];
    if (($activity['outcome'] ?? null) === 'permission_denied') { $activity = array('reason' => 'permission_denied', 'outcome' => 'forbidden') + $activity; }
    $context += $this->activityContext($status, $activity);
    try {
      if ($legacy && $status === 1) { $context['status'] = $status; history($message, $context); return true; }
      return audit_log($message, $status, $context);
    } catch (Throwable $error) {
      log_message('error', 'Audit Trail: PR Stok writer unavailable.');
      return false;
    }
  }

}
