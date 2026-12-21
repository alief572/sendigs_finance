<?php
defined('BASEPATH') or exit('No direct script access allowed');

use Mpdf\Mpdf;

class Incoming_stok extends Admin_Controller
{
  //Permission
  protected $viewPermission   = 'Incoming_Stok.View';
  protected $addPermission    = 'Incoming_Stok.Add';
  protected $managePermission = 'Incoming_Stok.Manage';
  protected $deletePermission = 'Incoming_Stok.Delete';

  protected $id_user;
  protected $datetime;

  public function __construct()
  {
    parent::__construct();

    require_once FCPATH . 'vendor/autoload.php';

    $this->load->library(array('upload', 'Image_lib'));
    $this->load->model(array(
      'Incoming_stok/incoming_stok_model',
      'Incoming_stok/incoming_cash_model'
    ));
    // $this->template->title('Manage Data Supplier');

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

  private function auditId($value)
  {
    if (is_scalar($value) && preg_match('/^[A-Za-z0-9_\-]{1,64}$/', (string) $value)) $this->auditData['id'] = (string) $value;
  }

  /** Satu event per request; gagal bila JSON {status} bukan 1, ada alasan yang tercatat, atau exception. */
  private function audited($method, $label, $run, $capture = true)
  {
    $this->auditReason = null;
    $this->auditData = array();
    if (isset($this->load)) $this->load->library('Module_audit_recorder');
    if (isset($this->module_audit_recorder)) {
      $this->module_audit_recorder->begin('incoming_stok', $method, array(), array('id', 'action', 'row_count', 'reason', 'outcome'));
    }
    if ($capture) ob_start();
    try {
      $this->$run();
    } catch (Throwable $e) {
      if ($capture) ob_end_clean();
      $this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
      throw $e;
    }
    $output = $capture ? ob_get_clean() : '';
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
    $this->completeAudit('Akses incoming stok ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
    $this->auth->restrict($permissions[0]);
  }

  private function failPage($message, $code, $reason)
  {
    $this->completeAudit('Akses incoming stok ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
    return show_error($message, $code);
  }

  private function rejectJson($message, $reason, $extra = array())
  {
    $this->auditReason = $reason;
    echo json_encode(array('pesan' => $message, 'status' => 0) + $extra);
  }

  /** Daftar kode dokumen dari POST: array string tanpa koma. */
  private function documentList($value)
  {
    if (!is_array($value) || !$value) return null;
    foreach ($value as $item) {
      if (!is_string($item) || $item === '' || strlen($item) > 50 || strpos($item, ',') !== false) return null;
    }
    return array_values($value);
  }

  //============================================= ENDPOINT =============================================

  public function index()
  {
    $this->audited(__FUNCTION__, 'Membuka daftar incoming stok', 'runIndex');
  }

  public function data_side_request_material()
  {
    $this->audited(__FUNCTION__, 'Data incoming stok', 'runDataSide');
  }

  public function request_stok($id = null)
  {
    $this->audited(__FUNCTION__, $this->input->post() ? 'Simpan incoming stok' : 'Membuka form incoming stok', 'runRequestStok');
  }

  public function print_incoming_stok()
  {
    $this->audited(__FUNCTION__, 'Mencetak incoming stok', 'runPrint', false);
  }

  public function detail()
  {
    $this->audited(__FUNCTION__, 'Membuka detail incoming stok', 'runDetail');
  }

  public function detail_purchasing_order()
  {
    $this->audited(__FUNCTION__, 'Data barang dokumen pembelian', 'runDetailPo');
  }

  public function pilih_supplier()
  {
    $this->audited(__FUNCTION__, 'Daftar dokumen pembelian supplier', 'runPilihSupplier');
  }

  public function set_jurnal()
  {
    $this->audited(__FUNCTION__, 'Menyusun jurnal incoming stok', 'runSetJurnal');
  }

  private function runIndex()
  {
    $this->requireAny(array($this->viewPermission));
    $session  = $this->session->userdata('app_session');

    history("View data incoming stok");
    $this->template->title('Gudang Stok / Incoming Stok');
    $this->template->render('index');
  }

  private function runDataSide()
  {
    $this->requireAny(array($this->viewPermission));
    $this->incoming_stok_model->data_side_request_material();
  }

  private function containsCashDocuments($documents)
  {
    if (!is_array($documents) || !$documents) return false;
    foreach ($documents as $document) {
      if (!is_string($document)) return false;
    }
    return (bool)$this->incoming_cash_model->references(implode(',', $documents));
  }

  private function runRequestStok($id = null)
  {
    $this->requireAny(array($this->addPermission));
    if ($this->input->post()) {
      $data           = $this->input->post();
      $this->auditData['action'] = 'create';
      $hasCashDocument = $this->containsCashDocuments($data['no_po'] ?? []);
      if (($data['supplier'] ?? '') === 'cash' || $hasCashDocument) {
        $result = $this->incoming_cash_model->receive($data, $this->id_user);
        if (isset($result['kode_trans'])) $this->auditId($result['kode_trans']);
        if (($result['status'] ?? 0) != 1) $this->auditReason = 'rejected';
        echo json_encode($result);
        return;
      }
      $documents = $this->documentList($data['no_po'] ?? null);
      $valid = $documents !== null && isset($data['id_gudang'], $data['pic'], $data['keterangan'], $data['tanggal'])
        && is_scalar($data['id_gudang']) && ctype_digit((string) $data['id_gudang']) && is_scalar($data['pic']) && is_scalar($data['keterangan'])
        && is_string($data['tanggal']) && strtotime($data['tanggal']) !== false && !empty($data['Detail']) && is_array($data['Detail']);
      if ($valid) {
        foreach ($data['Detail'] as $row) {
          if (!is_array($row)) { $valid = false; break; }
          foreach (array('qty_in', 'id', 'id_barang', 'nm_barang', 'qty_po', 'ket') as $field) {
            if (!isset($row[$field]) || !is_scalar($row[$field])) $valid = false;
          }
          if (!$valid) break;
          $qty = str_replace(',', '', (string) $row['qty_in']);
          if ($qty === '') $qty = '0'; // kosong = barang belum diterima
          if (!is_numeric($qty) || (float) $qty < 0 || fmod((float) $qty, 1) != 0 || !ctype_digit((string) $row['id'])) $valid = false;
        }
      }
      if (!$valid) {
        return $this->rejectJson('Data tidak valid.', 'invalid_input');
      }
      $hasQty = false;
      foreach ($data['Detail'] as $row) {
        if ((float) str_replace(',', '', (string) $row['qty_in']) > 0) $hasQty = true;
      }
      if (!$hasQty) {
        return $this->rejectJson('Isi minimal satu jumlah penerimaan.', 'invalid_input');
      }
      $session        = $this->session->userdata('app_session');
      $no_po          = $data['no_po'];
      $no_po = implode(',', $no_po);
      $id_gudang      = $data['id_gudang'];
      $pic            = $data['pic'];
      $keterangan      = $data['keterangan'];
      $tanggal        = date('Y-m-d', strtotime($data['tanggal']));

      if (!empty($data['Detail'])) {
        $detail = $data['Detail'];
      }
      // exit;
      $kode_trans = generateNoTransaksiLainnya();
      $this->auditId($kode_trans);
      $GET_ACC    = get_accessories();
      if (!$this->db->trans_begin()) {
        return $this->rejectJson('Save gagal disimpan ...', 'begin_failed');
      }

      $ArrInsertDetail  = array();
      $ArrStock         = [];
      $ArrUpdatePO      = [];
      $SUM_MAT          = 0;
      if (!empty($data['Detail'])) {
        foreach ($detail as $val => $valx) {
          $qty_incoming   = str_replace(',', '', $valx['qty_in']);
          
          if ($qty_incoming > 0) {
            $SUM_MAT  += $qty_incoming;
            //detail adjustment
            $ArrInsertDetail[$val]['kode_trans']     = $kode_trans;
            $ArrInsertDetail[$val]['no_ipp']         = $valx['id'];
            $ArrInsertDetail[$val]['id_material']   = $valx['id_barang'];
            $ArrInsertDetail[$val]['nm_material']   = $valx['nm_barang'];
            $ArrInsertDetail[$val]['qty_order']         = $valx['qty_po'];
            $ArrInsertDetail[$val]['qty_oke']       = $qty_incoming;
            $ArrInsertDetail[$val]['keterangan']     = $valx['ket'];
            $ArrInsertDetail[$val]['update_by']     = $this->id_user;
            $ArrInsertDetail[$val]['update_date']   = $this->datetime;

            $konversi = (!empty($GET_ACC[$valx['id_barang']]['konversi'])) ? $GET_ACC[$valx['id_barang']]['konversi'] : 1;
            if ($konversi <= 0) {
              $konversi = 1;
            }
            $ArrStock[$val]['id']   = $valx['id_barang'];
            $ArrStock[$val]['qty']  = $qty_incoming;

            // print_r($qty_incoming.' - '.$konversi.'<br>');

            if (isset($valx['id_kasbon'])) {
              $getIncoming = $this->db->get_where('tr_pr_detail_kasbon', ['id' => $valx['id']])->result_array();
            } else {
              $getIncoming  = $this->db->get_where('dt_trans_po', array('id' => $valx['id']))->result_array();
            }
            $qtyIn        = (!empty($getIncoming[0]['qty_in'])) ? $getIncoming[0]['qty_in'] : 0;


            $ArrUpdatePO[$val]['id']       = $valx['id'];
            $ArrUpdatePO[$val]['qty_in']   = $qtyIn + $qty_incoming;


            $value_neraca = 0;
            $get_value_neraca = $this->db->select('a.value_neraca')
              ->from('tr_cost_book a')
              ->where('a.id_material', $valx['id_barang'])
              ->where('a.id_gudang_ke', $id_gudang)
              ->order_by('a.tgl', 'DESC')
              ->get()
              ->row();
            if (!empty($get_value_neraca)) {
              $value_neraca = $get_value_neraca->value_neraca;
            }

            $id_costbook = generate_no_costbook();

            $konversi = 1;
            $get_konversi = $this->db->get_where('accessories', ['id' => $valx['id_barang']])->row();
            if (!empty($get_konversi) && $get_konversi->konversi > 0) {
              $konversi = $get_konversi->konversi;
            }

            $nm_gudang = '';
            $get_nm_gudang = $this->db->get_where('warehouse', ['id' => $id_gudang])->row();
            if (!empty($get_nm_gudang)) {
              $nm_gudang = $get_nm_gudang->nm_gudang;
            }

            $stock_terakhir = 0;
            $get_stock_terakhir = $this->db->get_where('warehouse_stock', ['id_material' => $valx['id_barang'], 'id_gudang' => $id_gudang])->row();
            if (!empty($get_stock_terakhir)) {
              $stock_terakhir = $get_stock_terakhir->qty_stock;
            }

            $nilai_beli = 0;
            if (isset($valx['id_kasbon'])) {
              $get_nilai_beli = $this->db->select('harga')->get_where('tr_pr_detail_kasbon', ['id' => $valx['id']])->row();

              $nilai_beli = $get_nilai_beli->harga;
            } else {
              $this->db->select('a.hargasatuan, a.persen_disc as item_disc, b.persen_disc as po_disc');
              $this->db->from('dt_trans_po a');
              $this->db->join('tr_purchase_order b', 'b.no_po = a.no_po', 'left');
              $this->db->where_in('a.no_po', explode(',', $no_po));
              $get_nilai_beli = $this->db->get()->result();
              foreach ($get_nilai_beli as $item_beli) {
                if ($item_beli->item_disc > 0) {
                  $nilai_beli = ($item_beli->hargasatuan - ($item_beli->hargasatuan * $item_beli->item_disc));
                } else {
                  $nilai_beli = ($item_beli->hargasatuan - ($item_beli->hargasatuan * $item_beli->po_disc));
                }
              }
            }

            $value_neraca = 0;
            $this->db->select('a.value_neraca');
            $this->db->from('tr_cost_book a');
            $this->db->where('a.id_material', $valx['id_barang']);
            $this->db->where('a.id_gudang_ke', $id_gudang);
            $this->db->order_by('a.created_on', 'desc');
            $get_value_neraca = $this->db->get()->row();
            if (!empty($get_value_neraca)) {
              $value_neraca = $get_value_neraca->value_neraca;
            }

            $nm_stock = '';
            $kode_stock = '';
            $get_stock = $this->db->select('a.id_stock as kode_stock, a.stock_name as nm_stock')
              ->from('accessories a')
              ->where('a.id', $valx['id_barang'])
              ->get()
              ->row();

            if (!empty($get_stock)) {
              $nm_stock = $get_stock->nm_stock;
              $kode_stock = $get_stock->kode_stock;
            }

            $nilai_costbook = (($value_neraca + ($nilai_beli * $qty_incoming)) / (($stock_terakhir / $konversi) + $qty_incoming));

            $insert_costbook = $this->db->insert('tr_cost_book', [
              'id' => $id_costbook,
              'id_material' => $valx['id_barang'],
              'nm_material' => $nm_stock,
              'kode_produk' => $kode_stock,
              'tipe_material' => 'stok',
              'id_gudang_ke' => $id_gudang,
              'nm_gudang_ke' => $nm_gudang,
              'tgl' => date('Y-m-d'),
              'no_transaksi' => $kode_trans,
              'jenis_transaksi' => 'In pembelian',
              'qty_transaksi' => $qty_incoming,
              'qty' => (($stock_terakhir / $konversi) + $qty_incoming),
              'nilai_beli' => $nilai_beli,
              'costbook' => $nilai_costbook,
              'value_transaksi' => ($nilai_beli * $qty_incoming),
              'value_neraca' => ($value_neraca + ($nilai_beli * $qty_incoming)),
              'created_by' => $this->auth->user_id(),
              'created_on' => date('Y-m-d H:i:s')
            ]);
            if (!$insert_costbook) {
              $this->auditReason = 'write_failed';
            }

            $arr_warehouse_sub = [];
            $arr_warehouse_prod = [];
            $wgere = ['subgudang', 'stok', 'produksi'];

            $get_sub_prod_warehouse = $this->db->query("SELECT id, `desc` FROM warehouse WHERE `desc` IN ('subgudang', 'stok', 'produksi')")->result();
            foreach ($get_sub_prod_warehouse as $item_ware) {
              if ($item_ware->desc == 'subgudang' || $item_ware->desc == 'stok') {
                $arr_warehouse_sub[] = $item_ware->id;
              } else {
                $arr_warehouse_prod[] = $item_ware->id;
              }
            }

            $ttl_qty_sub = 0;
            $ttl_qty_prod = 0;
            $ttl_qty_pusat = 0;

            $get_ttl_qty_sub = $this->db->select_sum('qty_stock', 'ttl_qty_sub')->where('id_material', $valx['id_barang'])->where_in('id_gudang', $arr_warehouse_sub ?: array(''))->get('warehouse_stock')->row();
            if (!empty($get_ttl_qty_sub)) {
              $ttl_qty_sub = $get_ttl_qty_sub->ttl_qty_sub;
            }

            $get_ttl_qty_prod = $this->db->select_sum('qty_stock', 'ttl_qty_prod')->where('id_material', $valx['id_barang'])->where_in('id_gudang', $arr_warehouse_prod ?: array(''))->get('warehouse_stock')->row();
            if (!empty($get_ttl_qty_prod)) {
              $ttl_qty_prod = $get_ttl_qty_prod->ttl_qty_prod;
            }

            $get_ttl_qty_pusat = $this->db->select_sum('qty_stock', 'ttl_qty_pusat')->where('id_material', $valx['id_barang'])->where('id_gudang', '1')->get('warehouse_stock')->row();
            if (!empty($get_ttl_qty_pusat)) {
              $ttl_qty_pusat = $get_ttl_qty_pusat->ttl_qty_pusat;
            }

            $insert_price_book = $this->db->insert('price_book', [
              'id_material' => $valx['id_barang'],
              'pusat' => ($ttl_qty_pusat + $qty_incoming),
              'subgudang' => $ttl_qty_sub,
              'produksi' => $ttl_qty_prod,
              'price_book' => $nilai_costbook,
              'status' => 'Y',
              'kode_trans' => $kode_trans,
              'updated_by' => $this->auth->user_id(),
              'updated_date' => date('Y-m-d H:i:s')
            ]);
            if (!$insert_price_book) {
              $this->auditReason = 'write_failed';
            }

            $get_stock_barang = $this->db->get_where('warehouse_stock', ['id_material' => $valx['id_barang'], 'id_gudang' => $id_gudang])->row();
            $stock_barang = 0;
            if (!empty($get_stock_barang)) {
              $stock_barang = ($get_stock_barang->qty_stock);
            }
          }
        }
      }
      // exit;

      $ArrInsert = array(
        'kode_trans'       => $kode_trans,
        'tanggal'         => $tanggal,
        'no_ipp'           => $no_po,
        'category'         => 'incoming stok',
        'jumlah_mat'       => $SUM_MAT,
        'pic'             => $pic,
        'note'             => $keterangan,
        'kd_gudang_dari'   => 'PURCHASE',
        'id_gudang_ke'     => $id_gudang,
        'kd_gudang_ke'     => strtoupper(get_name('warehouse', 'kd_gudang', 'id', $id_gudang)),
        'created_by'       => $this->id_user,
        'created_date'     => $this->datetime
      );

      $ArrInsertJurnal = [];
      if (!empty($data['jurnal'])) {
        $no_jurnal = 0;
        foreach ($data['jurnal'] as $item_jurnal) {
          $no_jurnal++;

          $no_jurn = $this->incoming_stok_model->generate_id_invoice_jurnal($no_jurnal);
          $ArrInsertJurnal[] = [
            'no_jurnal' => $no_jurn,
            'tgl_jurnal' => $item_jurnal['tanggal_jurnal'],
            'coa' => $item_jurnal['no_coa'],
            'id_company' => $item_jurnal['id_company'],
            'nm_company' => $item_jurnal['nm_company'],
            'nm_coa' => $item_jurnal['nm_coa'],
            'debit' => $item_jurnal['debit'],
            'kredit' => $item_jurnal['kredit'],
            'keterangan' => $item_jurnal['nm_coa'] . ' - ' . $kode_trans,
            'no_transaksi' => $kode_trans,
            'jenis_transaksi' => 'Incoming',
            'id_divisi' => $item_jurnal['id_div'],
            'nm_divisi' => $item_jurnal['nm_div'],
            'created_by' => $this->id_user,
            'created_date' => $this->datetime
          ];
        }
      }

      if (!empty($ArrInsertDetail)) {
        $this->db->insert('warehouse_adjustment', $ArrInsert);
        $this->db->insert_batch('warehouse_adjustment_detail', $ArrInsertDetail);
      }
      if (!empty($ArrUpdatePO)) {
        $this->db->select('a.no_doc');
        $this->db->from('tr_kasbon a');
        $this->db->where_in('a.no_doc', explode(',', $no_po));
        $check_kasbon = $this->db->get()->result();

        if (count($check_kasbon)) {
          $this->db->update_batch('tr_pr_detail_kasbon', $ArrUpdatePO, 'id');
        } else {
          $this->db->update_batch('dt_trans_po', $ArrUpdatePO, 'id');
        }
      }

      if (!empty($ArrInsertJurnal)) {
        $this->db->insert_batch('tr_jurnal', $ArrInsertJurnal);
      }

      if ($this->auditReason === null) {
        if ($this->db->trans_status() === false) {
          $this->auditReason = 'write_failed';
        } elseif (!$this->db->trans_commit()) {
          $this->auditReason = 'commit_failed';
        }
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
        move_warehouse_stok($ArrStock, NULL, $id_gudang, $kode_trans, null);
        history("Incoming barang stok : " . $kode_trans);
      }
      echo json_encode($Arr_Data);
    } else {

      $listGudang     = $this->db->get_where('warehouse', array('desc' => 'stok'))->result_array();
      $listGudangKe   = $this->db->order_by('urut', 'ASC')->get_where('warehouse', array('desc' => 'costcenter'))->result_array();

      $countListNomorPO = $this->db
        ->select('b.no_surat, b.no_po')
        ->group_by('a.no_po')
        ->order_by('b.no_surat', 'ASC')
        ->join('tr_purchase_order b', 'a.no_po=b.no_po', 'left')
        ->where('a.qty_in < a.qty')
        ->get_where(
          'dt_trans_po a',
          array(
            'b.status' => '2',
            'a.idmaterial !=' => '',
            'SUBSTRING(a.idmaterial, 1, 1) !=' => 'M'
          )
        )
        ->num_rows();
      if ($countListNomorPO > 0) {
        $listNomorPO = $this->db
          ->select('b.no_surat, b.no_po')
          ->group_by('a.no_po')
          ->order_by('b.no_surat', 'ASC')
          ->join('tr_purchase_order b', 'a.no_po=b.no_po', 'left')
          ->where('a.qty_in < a.qty')
          ->get_where(
            'dt_trans_po a',
            array(
              'b.status' => '2',
              'a.idmaterial !=' => '',
              'SUBSTRING(a.idmaterial, 1, 1) !=' => 'M'
            )
          )
          ->result_array();
      } else {
        $listNomorPO = '';
      }
      // echo $this->db->last_query();
      // exit;

      $get_list_supplier = $this->db->select('kode_supplier, nama')->get_where('new_supplier', ['deleted_by' => null])->result();

      $data = [
        'listGudang' => $listGudang,
        'listGudangKe' => $listGudangKe,
        'listNomorPO' => $listNomorPO,
        'GET_MATERIAL' => get_inventory_lv4(),
        'listSupplier' => $get_list_supplier
      ];
      $this->template->title('Incoming Stok');
      $this->template->render('request', $data);
    }
  }

  private function runPrint()
  {
    $this->requireAny(array($this->viewPermission));
    // Bersihkan semua output buffer terlebih dahulu
    while (ob_get_level()) {
      ob_end_clean();
    }

    $kode_trans = $this->uri->segment(3);

    // Validasi kode_trans
    if (empty($kode_trans)) {
      return $this->failPage('Kode transaksi tidak valid', 400, 'invalid_input');
    }
    $this->auditId($kode_trans);

    $data_session = $this->session->userdata;
    $session = $this->session->userdata('app_session');
    $printby = get_name('users', 'nm_lengkap', 'id_user', $session['id_user']);

    $data_url = base_url();
    $Split_Beda = explode('/', $data_url);
    $Jum_Beda = count($Split_Beda);
    $Nama_Beda = $Split_Beda[$Jum_Beda - 2];

    // Validasi data exists
    $getData = $this->db->get_where('warehouse_adjustment a', array(
      'a.kode_trans' => $kode_trans
    ))->result_array();

    if (empty($getData)) {
      return $this->failPage('Data tidak ditemukan.', 404, 'not_found');
    }

    $getDataDetail = $this->db->get_where('warehouse_adjustment_detail a', array(
      'a.kode_trans' => $kode_trans
    ))->result_array();

    $no_po = [];
    if (!empty($getData[0]['no_ipp'])) {
      $get_no_po = $this->db->select('a.no_surat')->from('tr_purchase_order a')->where_in('a.no_po', explode(',', $getData[0]['no_ipp']))->get()->result();
      foreach ($get_no_po as $item) {
        $no_po[] = $item->no_surat;
      }

      $this->db->select('a.no_doc');
      $this->db->from('tr_kasbon a');
      $this->db->where_in('a.no_doc', explode(',', $getData[0]['no_ipp']));
      $get_no_kasbon = $this->db->get()->result();
      foreach ($get_no_kasbon as $item) {
        $no_po[] = $item->no_doc;
      }

      foreach ($this->incoming_cash_model->references($getData[0]['no_ipp']) as $cash) {
        $no_po[] = $cash['no_non_po'] . ' (PR: ' . $cash['no_pr'] . ')';
      }
      $no_po = implode(', ', $no_po);
    } else {
      $no_po = '-';
    }

    $data = array(
      'Nama_Beda' => $Nama_Beda,
      'printby' => $printby,
      'getData' => $getData,
      'getDataDetail' => $getDataDetail,
      'GET_MATERIAL' => get_accessories(),
      'GET_SATUAN' => get_list_satuan(),
      'kode' => $kode_trans,
      'no_po' => $no_po
    );

    try {
      // Load mPDF
      require_once FCPATH . 'vendor/autoload.php';

      $mpdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4',
        'orientation' => 'P',
        'tempDir' => FCPATH . 'uploads/tmp'
      ]);

      // PERBAIKAN UTAMA: Tambah parameter TRUE
      $html = $this->load->view('print_incoming_stok', $data, TRUE);

      // Validasi HTML tidak kosong
      if (empty($html)) {
        throw new Exception('View mengembalikan konten kosong');
      }

      $mpdf->WriteHTML($html);
      $mpdf->Output('Incoming Stock - ' . $kode_trans . '.pdf', \Mpdf\Output\Destination::INLINE);
    } catch (Exception $e) {
      log_message('error', 'PDF Generation Error: ' . $e->getMessage());
      $this->completeAudit('Mencetak incoming stok gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
      show_error('Gagal generate PDF.');
    }
  }

  private function runDetail()
  {
    $this->requireAny(array($this->viewPermission));
    $kode_trans  = $this->uri->segment(3);
    $this->auditId($kode_trans);

    $data_url    = base_url();
    $Split_Beda    = explode('/', $data_url);
    $Jum_Beda    = count($Split_Beda);
    $Nama_Beda    = $Split_Beda[$Jum_Beda - 2];

    $getData = $this->db->get_where('warehouse_adjustment a', array(
      'a.kode_trans' => $kode_trans
    ))
      ->result_array();

    $getDataDetail  = $this->db->get_where('warehouse_adjustment_detail a', array(
      'a.kode_trans' => $kode_trans
    ))
      ->result_array();

    if (empty($getData)) {
      return $this->failPage('Data tidak ditemukan.', 404, 'not_found');
    }
    $no_po = [];
    $get_no_po = $this->db->select('a.no_surat')->from('tr_purchase_order a')->where_in('a.no_po', explode(',', $getData[0]['no_ipp']))->get()->result();
    foreach ($get_no_po as $item) {
      $no_po[] = $item->no_surat;
    }
    $this->db->select('a.no_doc');
    $this->db->from('tr_kasbon a');
    $this->db->where_in('a.no_doc', explode(',', $getData[0]['no_ipp']));
    $get_no_kasbon = $this->db->get()->result();
    foreach ($get_no_kasbon as $item) {
      $no_po[] = $item->no_doc;
    }
    foreach ($this->incoming_cash_model->references($getData[0]['no_ipp']) as $cash) {
      $no_po[] = $cash['no_non_po'] . ' (PR: ' . $cash['no_pr'] . ')';
    }
    $no_po = implode(', ', $no_po);

    $data = array(
      'getData' => $getData,
      'getDataDetail' => $getDataDetail,
      'GET_MATERIAL' => get_accessories(),
      'GET_SATUAN' => get_list_satuan(),
      'kode' => $kode_trans,
      'no_po' => $no_po
    );

    $this->load->view('detail', $data);
  }

  private function runDetailPo()
  {
    $this->requireAny(array($this->addPermission, $this->managePermission));
    if ($this->input->post('supplier') === 'cash' || $this->containsCashDocuments($this->input->post('no_po'))) {
      $documents = $this->input->post('no_po');
      $items = is_array($documents) && $documents ? $this->incoming_cash_model->items($documents) : [];
      echo json_encode(['header' => $this->load->view('cash_items', ['items'=>$items], true)]);
      return;
    }
    $documents = $this->documentList($this->input->post('no_po'));
    $id_gudang   = $this->input->post('id_gudang');
    if ($documents === null || !is_scalar($id_gudang) || !ctype_digit((string) $id_gudang)) {
      return $this->rejectJson('Data tidak valid.', 'invalid_input', array('header' => ''));
    }
    $no_po = implode(',', $documents);
    $d_Header = '';

    $categoryGudang = getPembedaAccessories($id_gudang);

    $get_kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $no_po])->row();
    if (!empty($get_kasbon)) {
      $no_kasbon = $no_po;
      if ($get_kasbon->tipe_pr == 'pr stok') {

        $this->db->select('a.*, b.id_stock');
        $this->db->from('tr_pr_detail_kasbon a');
        $this->db->join('accessories b', 'b.id = a.id_material');
        $this->db->where_in('a.id_kasbon', explode(',', $no_kasbon));
        $get_detail_kasbon = $this->db->get()->result();

        $d_Header = '';
        $id = 0;

        if (!empty($get_detail_kasbon)) {
          foreach ($get_detail_kasbon as $row) {
            $id++;
            $d_Header .= "<tr>";
            $d_Header .= "<td align='center'>" . $id . "</td>";
            $d_Header .= "<td align='center'>" . $row->id_material . "</td>";
            $d_Header .= "<td align='left'>" . $row->id_stock . "</td>";
            $d_Header .= "<td align='left'>" . $row->nm_material . "</td>";
            $d_Header .= "<td align='center'>" . number_format($row->qty) . "</td>";
            $d_Header .= "<td align='center'>" . strtoupper($row->unit) . "</td>";
            $d_Header .= "<td align='center'>" . number_format($row->qty_in) . "</td>";
            $d_Header .= "<td align='center' class='qty_max'>" . number_format($row->qty - $row->qty_in) . "</td>";
            $d_Header .= "<td align='left'>";
            $d_Header .= "<input type='text' name='Detail[" . $id . "][qty_in]' class='form-control text-center input-md autoNumeric4 qty_in'>";
            $d_Header .= "<input type='hidden' name='Detail[" . $id . "][id]' value='" . $row->id . "'>";
            $d_Header .= "<input type='hidden' name='Detail[" . $id . "][id_kasbon]' value='" . $row->id_kasbon . "'>";
            $d_Header .= "<input type='hidden' name='Detail[" . $id . "][qty_po]' value='" . $row->qty . "'>";
            $d_Header .= "<input type='hidden' name='Detail[" . $id . "][id_barang]' value='" . $row->id_material . "'>";
            $d_Header .= "<input type='hidden' name='Detail[" . $id . "][nm_barang]' value='" . $row->nm_material . "'>";
            $d_Header .= "</td>";
            $d_Header .= "<td align='left'>";
            // $d_Header .= "<input type='text' name='Detail[" . $id . "][ket]' class='form-control input-md'>";
            $d_Header .= "<textarea class='form-control form-control-sm input-md' name='Detail[" . $id . "][ket]'></textarea>";
            $d_Header .= "</td>";
            $d_Header .= "</tr>";
          }
        } else {
          $d_Header .= "<tr>";
          $d_Header .= "<td colspan='8'><b>Data tidak ada atau <span class='text-red'>gudang yang dipilih tidak sesuai</span> !!!</b></td>";
          $d_Header .= "</tr>";
        }
      }
      // if ($get_kasbon->tipe_pr == 'pr departemen') {
      //   $this->db->select('a.*, b.nm_barang, c.nama as satuan');
      //   $this->db->from('tr_pr_detail_kasbon a');
      //   $this->db->join('rutin_non_planning_detail b', 'b.id = a.id_detail');
      //   $this->db->join('ms_satuan c', 'c.id = a.unit', 'left');
      //   $this->db->where_in('a.', explode(',', $no_kasbon));
      //   $get_detail_kasbon = $this->db->get()->result();

      //   $d_Header = '';
      //   $id = 0;

      //   if (!empty($get_detail_kasbon)) {
      //     foreach ($get_detail_kasbon as $row) {
      //       $id++;
      //       $d_Header .= "<tr>";
      //       $d_Header .= "<td align='center'>" . $id . "</td>";
      //       $d_Header .= "<td align='center'>-</td>";
      //       $d_Header .= "<td align='left'>-</td>";
      //       $d_Header .= "<td align='left'>" . $row->nm_barang . "</td>";
      //       $d_Header .= "<td align='center'>" . number_format($row->qty) . "</td>";
      //       $d_Header .= "<td align='center'>" . strtoupper($row->satuan) . "</td>";
      //       $d_Header .= "<td align='center'>" . number_format($row->qty_in) . "</td>";
      //       $d_Header .= "<td align='center' class='qty_max'>" . number_format($row->qty - $row->qty_in) . "</td>";
      //       $d_Header .= "<td align='left'>";
      //       $d_Header .= "<input type='text' name='Detail[" . $id . "][qty_in]' class='form-control text-center input-md autoNumeric4 qty_in'>";
      //       $d_Header .= "<input type='hidden' name='Detail[" . $id . "][id]' value='" . $row->id . "'>";
      //       $d_Header .= "<input type='hidden' name='Detail[" . $id . "][id_kasbon]' value='" . $row->id_kasbon . "'>";
      //       $d_Header .= "<input type='hidden' name='Detail[" . $id . "][qty_po]' value='" . $row->qty . "'>";
      //       $d_Header .= "<input type='hidden' name='Detail[" . $id . "][id_barang]' value=''>";
      //       $d_Header .= "<input type='hidden' name='Detail[" . $id . "][nm_barang]' value='" . $row->nm_barang . "'>";
      //       $d_Header .= "</td>";
      //       $d_Header .= "<td align='left'>";
      //       // $d_Header .= "<input type='text' name='Detail[" . $id . "][ket]' class='form-control input-md'>";
      //       $d_Header .= "<textarea class='form-control form-control-sm input-md' name='Detail[" . $id . "][ket]'></textarea>";
      //       $d_Header .= "</td>";
      //       $d_Header .= "</tr>";
      //     }
      //   } else {
      //     $d_Header .= "<tr>";
      //     $d_Header .= "<td colspan='8'><b>Data tidak ada atau <span class='text-red'>gudang yang dipilih tidak sesuai</span> !!!</b></td>";
      //     $d_Header .= "</tr>";
      //   }
      // }
    } else {
      $detail = $this->db->query("
                  SELECT 
                    a.id,
                    a.idmaterial as idmaterial,
                    a.namamaterial as namamaterial,
                    a.qty as qty_po,
                    a.qty_in as qty_in,
                    b.id_stock,
                    d.code as satuan_packing
                  FROM
                    dt_trans_po a
                    LEFT JOIN accessories b ON a.idmaterial = b.id
                    LEFT JOIN accessories_category c ON b.id_category = c.id
                    LEFT JOIN ms_satuan d ON d.id = b.id_unit
                  WHERE
                    a.no_po IN (" . implode(',', array_fill(0, count($documents), '?')) . ")
                    AND a.qty_in < a.qty
                ", $documents)->result_array();
      // print_r($detail);
      // echo $this->db->last_query();
      $d_Header = "";
      // $d_Header .= "<tr>";
      $id = 0;
      if (!empty($detail)) {
        foreach ($detail as $key => $value) {
          $id++;
          $d_Header .= "<tr>";
          $d_Header .= "<td align='center'>" . $id . "</td>";
          $d_Header .= "<td align='center'>" . $value['idmaterial'] . "</td>";
          $d_Header .= "<td align='left'>" . $value['id_stock'] . "</td>";
          $d_Header .= "<td align='left'>" . $value['namamaterial'] . "</td>";
          $d_Header .= "<td align='center'>" . number_format($value['qty_po']) . "</td>";
           $d_Header .= "<td align='center'>" . strtoupper($value['satuan_packing'] ?? '') . "</td>";
          $d_Header .= "<td align='center'>" . number_format($value['qty_in']) . "</td>";
          $d_Header .= "<td align='center' class='qty_max'>" . number_format($value['qty_po'] - $value['qty_in']) . "</td>";
          $d_Header .= "<td align='left'>";
          $d_Header .= "<input type='text' name='Detail[" . $id . "][qty_in]' class='form-control text-center input-md autoNumeric4 qty_in'>";
          $d_Header .= "<input type='hidden' name='Detail[" . $id . "][id]' value='" . $value['id'] . "'>";
          $d_Header .= "<input type='hidden' name='Detail[" . $id . "][qty_po]' value='" . $value['qty_po'] . "'>";
          $d_Header .= "<input type='hidden' name='Detail[" . $id . "][id_barang]' value='" . $value['idmaterial'] . "'>";
          $d_Header .= "<input type='hidden' name='Detail[" . $id . "][nm_barang]' value='" . $value['namamaterial'] . "'>";
          $d_Header .= "</td>";
          $d_Header .= "<td align='left'>";
          $d_Header .= "<input type='text' name='Detail[" . $id . "][ket]' class='form-control input-md'>";
          $d_Header .= "</td>";
          $d_Header .= "</tr>";
        }
      } else {
        $d_Header .= "<tr>";
        $d_Header .= "<td colspan='8'><b>Data tidak ada atau <span class='text-red'>gudang yang dipilih tidak sesuai</span> !!!</b></td>";
        $d_Header .= "</tr>";
      }
    }



    echo json_encode(array(
      'header' => $d_Header,
    ));
  }

  private function runPilihSupplier()
  {
    $this->requireAny(array($this->addPermission, $this->managePermission));
    $kode_supplier = $this->input->post('kode_supplier');
    if (!is_string($kode_supplier) || $kode_supplier === '') {
      return $this->rejectJson('Data tidak valid.', 'invalid_input');
    }
    if ($kode_supplier === 'cash') {
      foreach ($this->incoming_cash_model->documents() as $document) {
        $doc = htmlspecialchars($document['no_non_po'], ENT_QUOTES, 'UTF-8');
        $pr = htmlspecialchars($document['no_pr'], ENT_QUOTES, 'UTF-8');
        echo '<tr><td>' . $doc . '</td><td>' . $pr . '</td><td class="text-center"><input type="checkbox" name="no_po[]" class="check_po" value="' . $doc . '"></td></tr>';
      }
      return;
    }

    if ($kode_supplier == 'kasbon') {
      $this->db->select('a.no_doc, a.id_pr');
      $this->db->from('tr_kasbon a');
      $this->db->join('tr_pr_detail_kasbon b', 'b.id_kasbon = a.no_doc', 'left');
      $this->db->where_not_in('a.status', ['0', '3', '9']);
      $this->db->where('a.sts_incoming', null);
      $this->db->where('a.id_pr <>', '');
      $this->db->where('a.tipe_pr', 'pr stok');
      $this->db->where('b.qty_in < b.qty');
      $this->db->group_by('a.no_doc');
      $get_kasbon = $this->db->get()->result();

      // print_r($this->db->last_query());
      // exit;

      $hasil = '';
      foreach ($get_kasbon as $row) {
        $hasil .= '<tr>';
        $hasil .= '<td class="text-center">' . $row->no_doc . '</td>';
        $hasil .= '<td class="text-center">' . $row->id_pr . '</td>';
        $hasil .= '<td class="text-center"><input type="checkbox" name="no_po[]" class="check_po" value="' . $row->no_doc . '"></td>';
        $hasil .= '</tr>';
      }
    } else {
      $countListNomorPO = $this->db
        ->select('b.no_surat, b.no_po')
        ->group_by('a.no_po')
        ->order_by('b.no_surat', 'ASC')
        ->join('tr_purchase_order b', 'a.no_po=b.no_po', 'left')
        ->where('a.qty_in < a.qty')
        ->get_where(
          'dt_trans_po a',
          array(
            'b.status' => '2',
            'a.idmaterial !=' => '',
            'SUBSTRING(a.idmaterial, 1, 1) !=' => 'M',
            'b.id_suplier' => $kode_supplier,
            'b.close_po' => null
          )
        )
        ->num_rows();
      if ($countListNomorPO > 0) {
        $listNomorPO = $this->db
          ->select('b.no_surat, b.no_po')
          ->group_by('a.no_po')
          ->order_by('b.no_surat', 'ASC')
          ->join('tr_purchase_order b', 'a.no_po=b.no_po', 'left')
          ->where('a.qty_in < a.qty')
          ->get_where(
            'dt_trans_po a',
            array(
              'b.status' => '2',
              'a.idmaterial !=' => '',
              'SUBSTRING(a.idmaterial, 1, 1) !=' => 'M',
              'b.id_suplier' => $kode_supplier,
              'b.close_po' => null
            )
          )
          ->result();
      } else {
        $listNomorPO = '';
      }

      $hasil = '';
      if (!empty($listNomorPO)) {
        foreach ($listNomorPO as $item) {

          $no_pr = [];
          $get_no_pr = $this->db->query("
          SELECT
            b.no_pr
          FROM
            material_planning_base_on_produksi_detail a
            JOIN material_planning_base_on_produksi b ON b.so_number = a.so_number
          WHERE
            a.id IN (SELECT aa.idpr FROM dt_trans_po aa WHERE aa.no_po = '" . $item->no_po . "' AND (aa.tipe IS NULL OR aa.tipe = ''))
          GROUP BY b.no_pr

          UNION ALL

          SELECT
            b.no_pr
          FROM
            rutin_non_planning_detail a
            JOIN rutin_non_planning_header b ON b.no_pengajuan = a.no_pengajuan
          WHERE
            a.id IN (SELECT aa.idpr FROM dt_trans_po aa WHERE aa.no_po = '" . $item->no_po . "' AND aa.tipe = 'pr depart')
          GROUP BY b.no_pr
        ")->result();
          foreach ($get_no_pr as $item_pr) {
            $no_pr[] = $item_pr->no_pr;
          }

          $no_pr = implode(', ', $no_pr);

          $hasil .= '<tr>';
          $hasil .= '<td class="text-center">' . $item->no_surat . '</td>';
          $hasil .= '<td class="text-center">' . $no_pr . '</td>';
          $hasil .= '<td class="text-center"><input type="checkbox" name="no_po[]" class="check_po" value="' . $item->no_po . '"></td>';
          $hasil .= '</tr>';
        }
      }
    }

    echo $hasil;
  }

  private function runSetJurnal()
  {
    $this->requireAny(array($this->addPermission, $this->managePermission));
    if ($this->input->post('supplier') === 'cash' || $this->containsCashDocuments($this->input->post('no_po'))) {
      echo json_encode(['hasil_jurnal'=>'','ttl_debit'=>0,'ttl_kredit'=>0]);
      return;
    }
    if ($this->documentList($this->input->post('no_po')) === null) {
      return $this->rejectJson('Data tidak valid.', 'invalid_input');
    }
    $this->incoming_stok_model->set_jurnal();
  }
}
