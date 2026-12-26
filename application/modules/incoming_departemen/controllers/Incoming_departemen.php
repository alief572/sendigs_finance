<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once 'vendor/autoload.php';

use Mpdf\Mpdf;

require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_post.php';

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Incoming_departemen extends Admin_Controller
{
  use Document_activity_hook;

	protected $viewPermission 	= 'Incoming_Departemen.View';
	protected $addPermission  	= 'Incoming_Departemen.Add';
	protected $managePermission = 'Incoming_Departemen.Manage';
	protected $deletePermission = 'Incoming_Departemen.Delete';

	protected $dbhris;

	public function __construct()
	{
		parent::__construct();
		$this->load->model('master_model');
		$this->load->library(array('upload', 'Image_lib'));
		$this->template->title('Incoming Departemen');
		$this->template->page_icon('fa fa-building-o');

		$this->dbhris = $this->load->database('hris', true);

		date_default_timezone_set('Asia/Bangkok');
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

	private function auditId($value)
	{
		if (is_scalar($value) && preg_match('/^[A-Za-z0-9_\\-]{1,64}$/', (string) $value)) $this->auditData['id'] = (string) $value;
	}

	/** Satu event per request; gagal bila JSON {status} bukan 1, ada alasan yang tercatat, atau exception. */
	private function audited($method, $label, $run, $capture = true)
	{
		$this->auditReason = null;
		$this->auditData = array();
		if (isset($this->load)) $this->load->library('Module_audit_recorder');
		if (isset($this->module_audit_recorder)) {
			if ($this->module_audit_recorder->begin('incoming_departemen', $method, array(), array('id', 'action', 'row_count', 'reason', 'outcome'))) {
			  $this->startActivity('incoming_departemen', $method, function_exists('get_instance') && isset(get_instance()->uri) ? array(get_instance()->uri->segment(3)) : array());
			}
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
		$this->completeAudit('Akses incoming ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
		$this->auth->restrict($permissions[0]);
	}

	/** Pemeriksaan menu lama (getAcccesmenu) di sini agar penolakannya tercatat sebelum redirect. */
	private function legacyRead($controller)
	{
		$Arr_Akses = getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->completeAudit('Akses incoming ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			redirect(site_url('dashboard'));
		}
		return $Arr_Akses;
	}

	private function failPage($message, $code, $reason)
	{
		$this->completeAudit('Akses incoming ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
		return show_error($message, $code);
	}

	private function rejectJson($message, $reason, $extra = array())
	{
		$this->auditReason = $reason;
		echo json_encode(array('pesan' => $message, 'status' => 0) + $extra);
	}

	private function beginWrite($message)
	{
		if ($this->db->trans_begin()) return true;
		$this->auditReason = 'begin_failed';
		echo json_encode(array('pesan' => $message, 'status' => 0));
		return false;
	}

	/** Commit bila semua tulis berhasil. */
	private function finishWrite()
	{
		if ($this->db->trans_status() === false) {
			$this->auditReason = 'write_failed';
		} elseif (!$this->db->trans_commit()) {
			$this->auditReason = 'commit_failed';
		}
		if ($this->auditReason === null) return true;
		$this->db->trans_rollback();
		return false;
	}

	/** Parameter DataTables disambung ke SQL, jadi dinormalkan. */
	private function normalizeTable($requestData, $maxColumn)
	{
		$column = $requestData['order'][0]['column'] ?? null;
		$dir = $requestData['order'][0]['dir'] ?? null;
		$start = $requestData['start'] ?? null;
		$length = $requestData['length'] ?? null;
		$requestData['order'] = array(array(
			'column' => (is_scalar($column) && ctype_digit((string) $column) && $column <= $maxColumn) ? (int) $column : 0,
			'dir' => ($dir === 'desc') ? 'desc' : 'asc',
		));
		$requestData['start'] = is_scalar($start) ? max(0, (int) $start) : 0;
		$requestData['length'] = is_scalar($length) ? (int) $length : 10;
		foreach (array('no_po', 'gudang') as $key) {
			if (!isset($requestData[$key]) || !is_string($requestData[$key])) $requestData[$key] = '';
		}
		return $requestData;
	}

	/** Kode transaksi dari URL. */
	private function validKode($kode)
	{
		return is_string($kode) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $kode);
	}

	private function allowedUpload($field)
	{
		if (empty($_FILES[$field]['name'])) return true;
		$extension = strtolower(pathinfo((string) $_FILES[$field]['name'], PATHINFO_EXTENSION));
		return in_array($extension, array('pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'zip'), true);
	}

	/** Baris penerimaan dari form: angka tidak negatif dan field teks skalar. */
	private function validReceiptRows($rows, $qtyField, $required)
	{
		if (!is_array($rows) || !$rows) return false;
		$positive = false;
		foreach ($rows as $row) {
			if (!is_array($row)) return false;
			foreach ($required as $field) {
				if (!isset($row[$field]) || !is_scalar($row[$field])) return false;
			}
			$qty = str_replace(',', '', (string) $row[$qtyField]);
			if (!is_numeric($qty) || (float) $qty < 0 || !ctype_digit((string) $row['id'])) return false;
			if ((float) $qty > 0) $positive = true;
		}
		return $positive;
	}

	//============================================= ENDPOINT =============================================

	public function index()
	{
		$this->audited(__FUNCTION__, 'Membuka daftar incoming departemen', 'runIndex');
	}

	public function server_side_incoming()
	{
		$this->audited(__FUNCTION__, 'Data incoming departemen', 'runServerSideIncoming');
	}

	public function modal_incoming()
	{
		$this->audited(__FUNCTION__, 'Membuka form penerimaan departemen', 'runModalIncoming');
	}

	public function process_incoming()
	{
		$this->audited(__FUNCTION__, 'Simpan incoming departemen', 'runProcessIncoming');
	}

	public function modal_detail()
	{
		$this->audited(__FUNCTION__, 'Membuka detail incoming departemen', 'runModalDetail');
	}

	public function asset()
	{
		$this->audited(__FUNCTION__, 'Membuka daftar incoming asset', 'runAsset');
	}

	public function server_side_incoming_asset()
	{
		$this->audited(__FUNCTION__, 'Data incoming asset', 'runServerSideIncomingAsset');
	}

	public function modal_incoming_asset()
	{
		$this->audited(__FUNCTION__, 'Membuka form penerimaan asset', 'runModalIncomingAsset');
	}

	public function process_incoming_asset()
	{
		$this->audited(__FUNCTION__, 'Simpan incoming asset', 'runProcessIncomingAsset');
	}

	public function print_incoming_dept()
	{
		$this->audited(__FUNCTION__, 'Mencetak incoming departemen', 'runPrintDept', false);
	}

	public function print_incoming_assets()
	{
		$this->audited(__FUNCTION__, 'Mencetak incoming asset', 'runPrintAssets', false);
	}

	public function get_list_po_depart()
	{
		$this->audited(__FUNCTION__, 'Daftar dokumen pembelian departemen', 'runGetListPo');
	}

	private function runIndex()
	{
		$this->requireAny(array($this->viewPermission));

		$no_po = $this->db->query('
			SELECT
				a.no_po as id_po,
				a.no_surat as no_po,
				"PO" as tipe_po,
				b.nama as nm_supplier
			FROM
				tr_purchase_order a
				LEFT JOIN new_supplier b ON b.kode_supplier = a.id_suplier
			WHERE
				a.tipe = "pr depart" AND a.alur_versi <> 2

		')->result_array();
		$list_po	= $this->db->group_by('no_ipp')->get_where('warehouse_adjustment', array('category' => 'incoming non rutin'))->result_array();
		$data_gudang = $this->db->group_by('id_gudang_ke')->get_where('warehouse_adjustment', array('category' => 'incoming non rutin'))->result_array();

		$get_supplier = $this->db->get_where('new_supplier', ['deleted_by' => null])->result_array();
		$list_supplier = [];
		foreach ($get_supplier as $item_supp) {
			$list_supplier[$item_supp['kode_supplier']] = ['nama' => $item_supp['nama']];
		}

		$this->db->select('
			a.kode_trans as kode_trans,
			a.tanggal as incoming_date,
			a.no_ipp as no_po,
			a.pic as pic,
			SUM(b.qty_oke) as sum_qty,
			c.nm_lengkap as receiver,
			d.id_suplier as id_supplier
		');
		$this->db->from('warehouse_adjustment a');
		$this->db->join('warehouse_adjustment_detail b', 'b.kode_trans = a.kode_trans', 'left');
		$this->db->join('users c', 'c.id_user = a.created_by', 'left');
		$this->db->join('tr_purchase_order d', 'd.no_surat = a.no_ipp', 'left');
		$this->db->where('b.tipe_po <>', null);
		$this->db->group_by('a.kode_trans');
		$this->db->order_by('a.tanggal', 'desc');
		$get_incoming = $this->db->get()->result_array();

		$data = array(
			'title'			=> 'Pembelian Non-Material & Jasa >> Incoming Departemen',
			'action'		=> 'index',
			'list_po'		=> $list_po,
			'data_gudang'	=> $data_gudang,
			'list_supplier' => $get_supplier,
			'list_arr_supplier' => $list_supplier,
			'no_po'			=> $no_po,
			'list_incoming' => $get_incoming
		);
		history('View incoming departemen');
		$this->template->set($data);
		$this->template->render('index');
	}

	private function runServerSideIncoming()
	{
		$this->requireAny(array($this->viewPermission));
		$requestData	= $this->normalizeTable($_REQUEST, 2);
		$fetch			= $this->query_data_json_incoming(
			$requestData['no_po'],
			$requestData['gudang'],
			$requestData['search']['value'],
			$requestData['order'][0]['column'],
			$requestData['order'][0]['dir'],
			$requestData['start'],
			$requestData['length']
		);
		$totalData		= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query			= $fetch['query'];

		$data	= array();
		$urut1  = 1;
		$urut2  = 0;
		$GET_USERNAME = get_detail_user();
		foreach ($query->result_array() as $row) {
			$total_data     = $totalData;
			$start_dari     = $requestData['start'];
			$asc_desc       = $requestData['order'][0]['dir'];
			if ($asc_desc == 'asc') {
				$nomor = $urut1 + $start_dari;
			}
			if ($asc_desc == 'desc') {
				$nomor = ($total_data - $start_dari) - $urut2;
			}

			$link = '';
			if (!empty($row['doc'])) {
				$link = "<a href='" . base_url($row['doc']) . "' target='_blank' title='Download' data-role='qtip'>Download</a>";
			}

			$print	= "&nbsp;<a href='" . base_url('incoming/print_incoming_dept/' . $row['kode_trans']) . "' target='_blank' class='btn btn-sm btn-warning' title='Print'><i class='fa fa-print'></i></a>";

			$TANGGAL = (!empty($row['tanggal'])) ? $row['tanggal'] : $row['created_date'];
			$NM_LENGKAP = (!empty($GET_USERNAME[strtolower($row['created_by'])]['nm_lengkap'])) ? $GET_USERNAME[strtolower($row['created_by'])]['nm_lengkap'] : $row['created_by'];

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div>" . $row['kode_trans'] . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y', strtotime($TANGGAL)) . "</div>";
			$nestedData[]	= "<div>" . $row['no_ipp'] . "</div>";
			$nestedData[]	= "<div align='center'>" . $row['jumlah_mat'] . "</div>";
			"</div>";
			$nestedData[]	= "<div>" . strtoupper($row['pic']) . "</div>";
			$nestedData[]	= "<div>" . strtoupper($NM_LENGKAP) . "</div>";
			$nestedData[]	= "<div>" . strtoupper($row['nm_supplier']) . "</div>";
			$nestedData[]	= "<div align='center'>
								<button type='button' class='btn btn-sm btn-primary detailAjust' title='View Incoming' data-kode_trans='" . $row['kode_trans'] . "' ><i class='fa fa-eye'></i></button>
								" . $print . (function_exists('activity_history_link') ? activity_history_link($row['kode_trans']) : '') . "
								</div>";
			$data[] = $nestedData;
			$urut1++;
			$urut2++;
		}

		$json_data = array(
			"draw"            	=> intval($requestData['draw']),
			"recordsTotal"    	=> intval($totalData),
			"recordsFiltered" 	=> intval($totalFiltered),
			"data"            	=> $data
		);

		echo json_encode($json_data);
	}

	private function query_data_json_incoming($no_po, $gudang, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where_no_po = '';
		if (!empty($no_po)) {
			$where_no_po = " AND a.no_ipp = " . $this->db->escape($no_po) . " ";
		}

		$where_gudang = '';
		if (!empty($gudang)) {
			$where_gudang = " AND a.id_gudang_ke = " . $this->db->escape($gudang) . " ";
		}

		$sql = "
			SELECT
				a.*,b.nm_supplier
			FROM
				warehouse_adjustment a
				left join tran_po_header b on a.no_ipp=b.no_po
		    WHERE 1=1 AND a.category = 'incoming non rutin' AND a.status_id = '1'
				" . $where_no_po . "
				" . $where_gudang . "
			AND(
				a.no_ipp LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.id_gudang_ke LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR b.nm_supplier LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.jumlah_mat LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'kode_trans',
			2 => 'no_ipp'
		);

		$sql .= " ORDER BY created_date DESC, " . $columns_order_by[(int) $column_order] . " " . ($column_dir === 'desc' ? 'desc' : 'asc') . " ";
		if ((int) $limit_length !== -1) {
			$sql .= " LIMIT " . max(0, (int) $limit_start) . " ," . max(0, (int) $limit_length) . " ";
		}

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	private function runModalIncoming()
	{
		$this->requireAny(array($this->addPermission, $this->managePermission));
		$data = $this->input->post();

		$valid = isset($data['no_po'], $data['tanggal_trans'], $data['pic'], $data['note']) && is_array($data['no_po']) && $data['no_po']
			&& is_scalar($data['tanggal_trans']) && is_scalar($data['pic']) && is_scalar($data['note']);
		if ($valid) {
			foreach ($data['no_po'] as $document) {
				if (!is_string($document) || $document === '' || strlen($document) > 50) $valid = false;
			}
		}
		if (!$valid) {
			return $this->rejectJson('Data tidak valid.', 'invalid_input');
		}
		$no_po 			= $data['no_po'];
		$tanggal_trans 	= $data['tanggal_trans'];
		$pic 			= strtolower($data['pic']);
		$note 			= strtolower($data['note']);

		// print_r($no_po);
		// exit;

		$this->db->select('a.id as id, a.namamaterial as namamaterial, a.qty as qty, c.spec as spec, a.no_po as no_po, d.id_dept, "PO" as tipe_po');
		$this->db->from('dt_trans_po a');
		$this->db->join('tr_purchase_order b', 'b.no_po = a.no_po');
		$this->db->join('rutin_non_planning_detail c', 'c.id = a.idpr');
		$this->db->join('rutin_non_planning_header d', 'd.no_pr = c.no_pr', 'left');
		$this->db->where_in('b.no_surat', $no_po);
		$query1 = $this->db->get_compiled_select();

		$this->db->reset_query();
		$this->db->select('b.id as id, b.nm_barang as namamaterial, b.qty as qty, b.spec as spec, a.no_doc as no_po, c.id_dept, "NON-PO" as tipe_po');
		$this->db->from('tr_kasbon a');
		$this->db->join('rutin_non_planning_detail b', 'b.no_pr = a.id_pr');
		$this->db->join('rutin_non_planning_header c', 'c.no_pr = a.id_pr');
		$this->db->where_in('a.no_doc', $no_po);
		$query2 = $this->db->get_compiled_select();

		$sql = $query1 . ' UNION ALL ' . $query2;

		// print_r($sql);
		// exit;

		$result = $this->db->query($sql)->result_array();

		$this->dbhris->select('a.id, a.name, b.name as nm_comp');
		$this->dbhris->from('departments a');
		$this->dbhris->join('companies b', 'b.id = a.company_id', 'left');
		$get_departments = $this->dbhris->get()->result_array();

		$arr_list_dept = [];
		foreach ($get_departments as $item) {
			$arr_list_dept[$item['id']] = [
				'id_dept' => $item['id'],
				'nm_dept' => $item['name'] . ' - ' . $item['nm_comp']
			];
		}

		$data = array(
			'no_po' => $no_po,
			'tanggal_trans' => $tanggal_trans,
			'pic' 	=> $pic,
			'note' 	=> $note,
			'result' => $result,
			'list_departments' => $arr_list_dept
		);

		$this->template->render('modal_incoming', $data);
	}

	private function runProcessIncoming()
	{
		$this->requireAny(array($this->addPermission));
		$data 			= $this->input->post();
		$data_session	= $this->session->userdata;
		$valid = isset($data['no_po'], $data['adjustment'], $data['id_dept'], $data['pic'], $data['note'], $data['tanggal'], $data['addInMat'])
			&& is_string($data['no_po']) && $data['no_po'] !== '' && strlen($data['no_po']) <= 100 && $data['adjustment'] === 'IN'
			&& is_scalar($data['id_dept']) && is_scalar($data['pic']) && is_scalar($data['note']) && is_string($data['tanggal']) && strtotime($data['tanggal']) !== false
			&& $this->validReceiptRows($data['addInMat'], 'qty_in', array('id', 'qty_rev', 'qty_in', 'nm_barang', 'keterangan', 'spec', 'tipe_po')) && $this->allowedUpload('upload_doc');
		if (!$valid) {
			return $this->rejectJson('Data tidak valid.', 'invalid_input');
		}
		if (Po_post::ada_v2($this->db, array($data['no_po']))) {
			return $this->rejectJson('PO alur baru diterima lewat menu Incoming PO.', 'invalid_input');
		}
		$this->auditData['action'] = 'create';
		$no_po			= $data['no_po'];
		$inventory		= $data['adjustment'];
		$id_dept		= $data['id_dept'];
		$id_costcenter	= '';
		$pic			= $data['pic'];
		$note			= $data['note'];
		$tanggal		= $data['tanggal'];
		$addInMat		= $data['addInMat'];
		$adjustment 	= $data['adjustment'];
		$Ym 			= date('ym');
		$dateTime		= date('Y-m-d H:i:s');
		$UserName		= $this->auth->user_id();
		$cek_type 		= substr($no_po, 0, 3);
		$totalprice = 0;

		if ($adjustment == 'IN') {
			$histHlp = "Adjustment incoming departemen / " . $no_po;

			//pengurutan kode
			$srcMtr			= "SELECT MAX(kode_trans) as maxP FROM warehouse_adjustment WHERE kode_trans LIKE 'TRS" . $Ym . "%' ";
			$numrowMtr		= $this->db->query($srcMtr)->num_rows();
			$resultMtr		= $this->db->query($srcMtr)->result_array();
			$angkaUrut2		= $resultMtr[0]['maxP'];
			$urutan2		= (int)substr($angkaUrut2, 7, 4);
			$urutan2++;
			$urut2			= sprintf('%04s', $urutan2);
			$kode_trans		= "TRS" . $Ym . $urut2;
			$this->auditId($kode_trans);
			$this->auditData['row_count'] = count($addInMat);

			$ArrUpdate		= array();
			$ArrDeatilAdj	= array();
			$ArrDeatilChk	= array();
			$ArrJurnal		= array();
			$SumMat = 0;
			foreach ($addInMat as $val => $valx) {
				$qtyOrder 	= str_replace(',', '', $valx['qty_rev']);
				$qtyIN 		= str_replace(',', '', $valx['qty_in']);

				$SumMat 	+= $qtyIN;

				//update detail purchase
				// if ($cek_type == 'POX') {
				// 	$result_det	= $this->db->select('qty_in_inc as qty_in')->get_where('dt_trans_po', array('id' => $valx['id']))->result_array();
				// } else {
				// 	$result_det	= $this->db->select('qty_in_inc as qty_in')->get_where('tran_non_po_detail', array('id' => $valx['id']))->result_array();
				// }

				$this->db->select('SUM(a.qty_order) as qty_in');
				$this->db->from('warehouse_adjustment_detail a');
				$this->db->join('warehouse_adjustment b', 'b.kode_trans = a.kode_trans');
				$this->db->where('a.no_ipp', $no_po);
				$this->db->where('a.id_po_detail', $valx['id']);
				$result_det = $this->db->get()->result_array();

				$ArrUpdate[$val]['id'] 			= $valx['id'];
				$ArrUpdate[$val]['qty_in'] 		= $result_det[0]['qty_in'] + $qtyIN;

				//detail adjustmeny
				$ArrDeatilAdj[$val]['no_ipp'] 			= $no_po;
				$ArrDeatilAdj[$val]['kode_trans'] 		= $kode_trans;
				$ArrDeatilAdj[$val]['id_po_detail']     = $valx['id'];
				$ArrDeatilAdj[$val]['id_material'] 		= ($valx['id']);
				$ArrDeatilAdj[$val]['nm_material'] 		= strtolower($valx['nm_barang']);
				// $ArrDeatilAdj[$val]['nm_category'] 		= strtolower($valx['spec']);
				$ArrDeatilAdj[$val]['qty_order'] 		= $qtyOrder;
				$ArrDeatilAdj[$val]['qty_oke'] 			= $qtyIN;
				$ArrDeatilAdj[$val]['keterangan'] 		= strtolower($valx['keterangan']);
				$ArrDeatilAdj[$val]['no_ba'] 		    = null;
				// $ArrDeatilAdj[$val]['ket_req_pro'] 		= strtolower($valx['pemeriksa']);
				$ArrDeatilAdj[$val]['update_by'] 		= $UserName;
				$ArrDeatilAdj[$val]['update_date'] 		= $dateTime;
				$ArrDeatilAdj[$val]['check_qty_oke'] 	= $qtyIN;
				$ArrDeatilAdj[$val]['check_keterangan'] = strtolower($valx['keterangan']);
				$ArrDeatilAdj[$val]['tipe_po'] = $valx['tipe_po'];

				//detail adjustmeny
				$ArrDeatilChk[$val]['no_ipp'] 		= $no_po;
				$ArrDeatilChk[$val]['id_detail'] 	= NULL;
				$ArrDeatilChk[$val]['kode_trans'] 	= $kode_trans;
				$ArrDeatilChk[$val]['nm_material'] 	= strtolower($valx['nm_barang']);
				$ArrDeatilChk[$val]['nm_category'] 	= strtolower($valx['spec']);
				$ArrDeatilChk[$val]['qty_order'] 	= $qtyOrder;
				$ArrDeatilChk[$val]['qty_oke'] 		= $qtyIN;
				$ArrDeatilChk[$val]['keterangan'] 	= strtolower($valx['keterangan']);
				$ArrDeatilChk[$val]['update_by'] 	= $UserName;
				$ArrDeatilChk[$val]['update_date'] 	= $dateTime;

				//detail jurnal
				// if ($cek_type == 'NPO') {
				// 	$GET_UNITPRICE = $this->db->select('price_unit_rev AS unit_price, id_barang')->get_where('tran_non_po_detail', array('id' => $valx['id']))->result();
				// } else {
				// 	$GET_UNITPRICE = $this->db->select('net_price AS unit_price, id_barang')->get_where('tran_po_detail', array('id' => $valx['id']))->result();
				// }
				// $totalprice = ($totalprice + ($qtyIN * (!empty($GET_UNITPRICE[0]->unit_price)) ? $GET_UNITPRICE[0]->unit_price : 0));

				// $ArrJurnal[$val]['unit_price'] 		= (!empty($GET_UNITPRICE[0]->unit_price)) ? $GET_UNITPRICE[0]->unit_price : 0;
				// $ArrJurnal[$val]['qty'] 			= $qtyIN;
				// $ArrJurnal[$val]['no_po'] 			= $no_po;
				// $ArrJurnal[$val]['nm_barang'] 		= strtolower($valx['nm_barang'] . ' - ' . $valx['spec']);
				// $ArrJurnal[$val]['id_barang'] 		= (!empty($GET_UNITPRICE[0]->id_barang)) ? $GET_UNITPRICE[0]->id_barang : NULL;
			}

			$file_name = NULL;
			if (!empty($_FILES["upload_doc"]["name"])) {
				$config['upload_path'] = './assets/expense/';
				$config['allowed_types'] = 'pdf|doc|docx|xls|xlsx|jpg|jpeg|png|zip';
				$config['remove_spaces'] = TRUE;
				$config['encrypt_name'] = TRUE;

				$_FILES['file']['name'] = $_FILES['upload_doc']['name'];
				$_FILES['file']['type'] = $_FILES['upload_doc']['type'];
				$_FILES['file']['tmp_name'] = $_FILES['upload_doc']['tmp_name'];
				$_FILES['file']['error'] = $_FILES['upload_doc']['error'];
				$_FILES['file']['size'] = $_FILES['upload_doc']['size'];

				$this->load->library('upload', $config);
				$this->upload->initialize($config);
				if ($this->upload->do_upload('file')) {
					$uploadData = $this->upload->data();
					$file_name = $uploadData['file_name'];
				}

				// $target_dir     = "assets/file/produksi/";
				// $target_dir_u   = $_SERVER['DOCUMENT_ROOT'] . "/assets/file/produksi/";
				// $name_file      = 'doc_incoming_' . date('Ymdhis');
				// $target_file    = $target_dir . basename($_FILES["upload_doc"]["name"]);
				// $name_file_ori  = basename($_FILES["upload_doc"]["name"]);
				// $imageFileType  = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
				// $nama_upload    = $target_dir_u . $name_file . "." . $imageFileType;
				// $file_name    	= $target_dir . $name_file . "." . $imageFileType;

				// if (!empty($_FILES["upload_doc"]["tmp_name"])) {
				// 	$terupload = move_uploaded_file($_FILES["upload_doc"]["tmp_name"], $nama_upload);
				// }
			}

			$ArrInsertH = array(
				'kode_trans' 		=> $kode_trans,
				'no_ipp' 			=> $no_po,
				'tanggal' 			=> $tanggal,
				'category' 			=> 'incoming non rutin',
				'jumlah_mat' 		=> $SumMat,
				'adjustment_type' 	=> $inventory,
				'kd_gudang_dari' 	=> 'PURCHASE',
				'id_gudang_ke' 		=> $id_dept,
				'kd_gudang_ke' 		=> $id_costcenter,
				'pic' 				=> $pic,
				'note' 				=> $note,
				'created_by' 		=> $UserName,
				'created_date' 		=> $dateTime,
				'checked' 			=> 'Y',
				'doc' 				=> $file_name,
				'checked_by' 		=> $UserName,
				'checked_date' 		=> $dateTime
			);

			$ArrHeader2 = array(
				'status' => 'COMPLETE',
			);

			$ArrHeader3 = array(
				'status' => 'IN PARSIAL'
			);

			// print_r($ArrUpdate);
			// print_r($ArrDeatilAdj);
			// print_r($ArrDeatilChk);
			// print_r($ArrInsertH);
			// exit;
			if (!$this->beginWrite('Save process failed. Please try again later ...')) return;

			$insert_warehouse_adj = $this->db->insert('warehouse_adjustment', $ArrInsertH);
			if (!$insert_warehouse_adj) {
				$this->auditReason = 'write_failed';
			}
			$insert_warehouse_adj_det = $insert_warehouse_adj ? $this->db->insert_batch('warehouse_adjustment_detail', $ArrDeatilAdj) : false;
			if (!$insert_warehouse_adj_det) {
				$this->auditReason = 'write_failed';
			}
		}


		if (!$this->finishWrite()) {
			$Arr_Data	= array(
				'pesan'		=> 'Save process failed. Please try again later ...',
				'status'	=> 0
			);
		} else {
			$Arr_Data	= array(
				'pesan'		=> 'Save process success. Thanks ...',
				'status'	=> 1
			);
			// insert_jurnal_department($ArrJurnal, NULL, NULL, $kode_trans, 'incoming department', 'incoming department', 'incoming department');
			history($histHlp);
		}
		echo json_encode($Arr_Data);
	}

	private function runModalDetail()
	{
		$this->requireAny(array($this->viewPermission, 'Incoming_Asset.View'));
		$kode_trans     = $this->uri->segment(3);
		$tanda     = $this->uri->segment(4);

		if (!$this->validKode($kode_trans)) {
			return $this->failPage('Kode transaksi tidak valid', 400, 'invalid_input');
		}
		$this->auditId($kode_trans);
		$result		= $this->db->query("SELECT * FROM warehouse_adjustment_detail WHERE kode_trans=? ", array($kode_trans))->result_array();
		$result_header		= $this->db->query("SELECT * FROM warehouse_adjustment WHERE kode_trans=? ", array($kode_trans))->result();
		if (!$result_header) {
			return $this->failPage('Data tidak ditemukan.', 404, 'not_found');
		}

		$data = array(
			'result' 	=> $result,
			'tanda' 	=> $tanda,
			'checked' 	=> $result_header[0]->checked,
			'kode_trans' => $result_header[0]->kode_trans,
			'no_po' 	=> $result_header[0]->no_ipp,
			'dated' 	=> date('ymdhis', strtotime($result_header[0]->created_date)),
			'resv' 		=> (!empty($result_header[0]->tanggal)) ? date('d F Y', strtotime($result_header[0]->tanggal)) : date('d F Y', strtotime($result_header[0]->created_date))

		);

		$this->load->view('modal_detail', $data);
	}

	//INCOMING ASSETS
	private function runAsset()
	{
		$this->requireAny(array('Incoming_Asset.View'));
		$controller			= ucfirst(strtolower($this->uri->segment(1)) . '/' . strtolower($this->uri->segment(2)));
		$Arr_Akses			= $this->legacyRead($controller);

		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$pusat				= $this->db->query("SELECT * FROM warehouse WHERE category='indirect' ORDER BY urut ASC")->result_array();
		$inventory 			= $this->db->query("SELECT * FROM con_nonmat_category_awal WHERE `delete`='N' ORDER BY category ASC")->result_array();
		$no_po				= $this->db->query("(SELECT a.no_po, 'PO' AS ket, a.nm_supplier AS nm_supplier FROM tran_po_header a WHERE a.category='asset' AND (a.status='WAITING IN' OR a.status='IN PARSIAL') ORDER BY a.no_po ASC)
												UNION
												(SELECT b.no_non_po AS no_po, 'NON-PO' AS ket, '' AS nm_supplier FROM tran_non_po_header b WHERE b.category='asset' AND (b.status !='COMPLETE') AND b.app_status = 'Y' ORDER BY b.no_non_po ASC)")->result_array();
		$list_po	= $this->db->group_by('no_ipp')->get_where('warehouse_adjustment', array('category' => 'incoming asset'))->result_array();
		$data_gudang = $this->db->group_by('id_gudang_ke')->get_where('warehouse_adjustment', array('category' => 'incoming asset'))->result_array();

		$data = array(
			'title'			=> 'Pembelian Non-Material & Jasa >> Incoming Asset',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'akses_menu'	=> $Arr_Akses,
			'pusat'			=> $pusat,
			'inventory'			=> $inventory,
			'list_po'		=> $list_po,
			'data_gudang'		=> $data_gudang,
			'no_po'			=> $no_po
		);
		history('View incoming asset');
		$this->load->view('Incoming/asset', $data);
	}

	private function runServerSideIncomingAsset()
	{
		$this->requireAny(array('Incoming_Asset.View'));
		$requestData	= $this->normalizeTable($_REQUEST, 2);
		$fetch			= $this->query_data_json_incoming_asset(
			$requestData['no_po'],
			$requestData['gudang'],
			$requestData['search']['value'],
			$requestData['order'][0]['column'],
			$requestData['order'][0]['dir'],
			$requestData['start'],
			$requestData['length']
		);
		$totalData		= $fetch['totalData'];
		$totalFiltered	= $fetch['totalFiltered'];
		$query			= $fetch['query'];

		$data	= array();
		$urut1  = 1;
		$urut2  = 0;
		$GET_USERNAME = get_detail_user();
		foreach ($query->result_array() as $row) {
			$total_data     = $totalData;
			$start_dari     = $requestData['start'];
			$asc_desc       = $requestData['order'][0]['dir'];
			if ($asc_desc == 'asc') {
				$nomor = $urut1 + $start_dari;
			}
			if ($asc_desc == 'desc') {
				$nomor = ($total_data - $start_dari) - $urut2;
			}

			$link = '';
			if (!empty($row['doc'])) {
				$link = "<a href='" . base_url($row['doc']) . "' target='_blank' title='Download' data-role='qtip'>Download</a>";
			}

			$TANGGAL = (!empty($row['tanggal'])) ? $row['tanggal'] : $row['created_date'];
			$NM_LENGKAP = (!empty($GET_USERNAME[strtolower($row['created_by'])]['nm_lengkap'])) ? $GET_USERNAME[strtolower($row['created_by'])]['nm_lengkap'] : $row['created_by'];
			$print	= "&nbsp;<a href='" . base_url('incoming/print_incoming_assets/' . $row['kode_trans']) . "' target='_blank' class='btn btn-sm btn-warning' title='Print'><i class='fa fa-print'></i></a>";

			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='center'>" . $row['kode_trans'] . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y', strtotime($TANGGAL)) . "</div>";
			$nestedData[]	= "<div align='center'>" . $row['no_ipp'] . "</div>";
			// $nestedData[]	= "<div align='left'>".$row['kd_gudang_dari']."</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper(get_name('department', 'nm_dept', 'id', $row['id_gudang_ke'])) . "</div>";
			$nestedData[]	= "<div align='center'>" . strtoupper($row['pic']) . "</div>";
			$nestedData[]	= "<div align='left'>" . strtoupper($row['note']) . "</div>";
			$nestedData[]	= "<div align='center'>" . strtoupper($NM_LENGKAP) . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y H:i:s', strtotime($row['created_date'])) . "</div>";
			$nestedData[]	= "<div align='center'>" . $link . "</div>";
			$nestedData[]	= "<div align='center'>
									<button type='button' class='btn btn-sm btn-primary detailAjust' title='View Incoming' data-kode_trans='" . $row['kode_trans'] . "' ><i class='fa fa-eye'></i></button>
                                    " . $print . (function_exists('activity_history_link') ? activity_history_link($row['kode_trans']) : '') . "
									</div>";
			$data[] = $nestedData;
			$urut1++;
			$urut2++;
		}

		$json_data = array(
			"draw"            	=> intval($requestData['draw']),
			"recordsTotal"    	=> intval($totalData),
			"recordsFiltered" 	=> intval($totalFiltered),
			"data"            	=> $data
		);

		echo json_encode($json_data);
	}

	private function query_data_json_incoming_asset($no_po, $gudang, $like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$where_no_po = '';
		if (!empty($no_po)) {
			$where_no_po = " AND a.no_ipp = " . $this->db->escape($no_po) . " ";
		}

		$where_gudang = '';
		if (!empty($gudang)) {
			$where_gudang = " AND a.id_gudang_ke = " . $this->db->escape($gudang) . " ";
		}

		$sql = "
			SELECT
				a.*
			FROM
				warehouse_adjustment a
		    WHERE 1=1 AND a.category = 'incoming asset' AND a.status_id = '1'
				" . $where_no_po . "
				" . $where_gudang . "
			AND(
				a.no_ipp LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				or a.kode_trans LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.id_gudang_ke LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
		";
		// echo $sql; exit;

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'kode_trans',
			2 => 'no_ipp'
		);

		$sql .= " ORDER BY created_date DESC, " . $columns_order_by[(int) $column_order] . " " . ($column_dir === 'desc' ? 'desc' : 'asc') . " ";
		if ((int) $limit_length !== -1) {
			$sql .= " LIMIT " . max(0, (int) $limit_start) . " ," . max(0, (int) $limit_length) . " ";
		}

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	private function runModalIncomingAsset()
	{
		$this->requireAny(array('Incoming_Asset.Add', 'Incoming_Asset.Manage'));
		$data = $this->input->post();

		foreach (array('no_po', 'id_dept', 'id_costcenter', 'tanggal_trans', 'pic', 'note') as $field) {
			if (!isset($data[$field]) || !is_string($data[$field])) {
				return $this->rejectJson('Data tidak valid.', 'invalid_input');
			}
		}
		$no_po 			= $data['no_po'];
		$id_dept 		= $data['id_dept'];
		$id_costcenter 	= $data['id_costcenter'];
		$tanggal_trans 	= $data['tanggal_trans'];
		$pic 			= strtolower($data['pic']);
		$note 			= strtolower($data['note']);

		$cek_type = substr($no_po, 0, 3);
		if ($cek_type == 'POX') {
			$result	= $this->db->where('qty_in < qty_po')->get_where('tran_po_detail', array('no_po' => $no_po))->result_array();
		} else {
			$result	= $this->db->where('qty_in < qty_rev')->get_where('tran_non_po_detail', array('no_non_po' => $no_po))->result_array();
		}

		$data = array(
			'no_po' => $no_po,
			'id_dept' => $id_dept,
			'id_costcenter' => $id_costcenter,
			'tanggal_trans' => $tanggal_trans,
			'pic' 	=> $pic,
			'note' 	=> $note,
			'result' => $result
		);

		$this->load->view('Incoming/modal_incoming_asset', $data);
	}

	private function runProcessIncomingAsset()
	{
		$this->requireAny(array('Incoming_Asset.Add'));
		$data 			= $this->input->post();
		$data_session	= $this->session->userdata;
		$valid = isset($data['no_po'], $data['adjustment'], $data['id_dept'], $data['id_costcenter'], $data['pic'], $data['note'], $data['tanggal'], $data['addInMat'])
			&& is_string($data['no_po']) && $data['no_po'] !== '' && strlen($data['no_po']) <= 100 && $data['adjustment'] === 'IN'
			&& is_scalar($data['id_dept']) && is_scalar($data['id_costcenter']) && is_scalar($data['pic']) && is_scalar($data['note']) && is_string($data['tanggal']) && strtotime($data['tanggal']) !== false
			&& $this->validReceiptRows($data['addInMat'], 'qty_rev', array('id', 'qty_rev', 'nm_barang', 'keterangan', 'spec', 'status')) && $this->allowedUpload('upload_doc');
		if (!$valid) {
			return $this->rejectJson('Data tidak valid.', 'invalid_input');
		}
		$this->auditData['action'] = 'create';
		$no_po			= $data['no_po'];
		$id_dept		= $data['id_dept'];
		$id_costcenter	= $data['id_costcenter'];
		$pic			= $data['pic'];
		$note			= $data['note'];
		$tanggal		= $data['tanggal'];
		$addInMat		= $data['addInMat'];
		$adjustment 	= $data['adjustment'];
		$Ym 			= date('ym');
		$dateTime		= date('Y-m-d H:i:s');
		$UserName		= $data_session['ORI_User']['username'] ?? ($data_session['app_session']['username'] ?? $this->auth->user_id());
		$cek_type 		= substr($no_po, 0, 3);

		if ($adjustment == 'IN') {
			$histHlp = "Adjustment incoming asset / " . $no_po;

			//pengurutan kode
			$srcMtr			= "SELECT MAX(kode_trans) as maxP FROM warehouse_adjustment WHERE kode_trans LIKE 'TRS" . $Ym . "%' ";
			$numrowMtr		= $this->db->query($srcMtr)->num_rows();
			$resultMtr		= $this->db->query($srcMtr)->result_array();
			$angkaUrut2		= $resultMtr[0]['maxP'];
			$urutan2		= (int)substr($angkaUrut2, 7, 4);
			$urutan2++;
			$urut2			= sprintf('%04s', $urutan2);
			$kode_trans		= "TRS" . $Ym . $urut2;
			$this->auditId($kode_trans);
			$this->auditData['row_count'] = count($addInMat);
			if (!$this->beginWrite('Save process failed. Please try again later ...')) return;

			$ArrUpdate		= array();
			$ArrDeatilAdj	= array();
			$ArrDeatilChk	= array();
			$ArrJurnal		= array();
			$SumMat = 0;
			foreach ($addInMat as $val => $valx) {
				$qtyIN 		= str_replace(',', '', $valx['qty_rev']);

				$SumMat 	+= $qtyIN;

				//update detail purchase
				$ArrUpdate[$val]['id'] 			= $valx['id'];
				$ArrUpdate[$val]['qty_in'] 		= $qtyIN;

				//detail adjustmeny
				$ArrDeatilAdj[$val]['no_ipp'] 			= $no_po;
				$ArrDeatilAdj[$val]['kode_trans'] 		= $kode_trans;
				$ArrDeatilAdj[$val]['id_po_detail'] 	= $valx['id'];
				$ArrDeatilAdj[$val]['nm_material'] 		= strtolower($valx['nm_barang']);
				$ArrDeatilAdj[$val]['nm_category'] 		= strtolower($valx['spec']);
				$ArrDeatilAdj[$val]['qty_order'] 		= $qtyIN;
				$ArrDeatilAdj[$val]['qty_oke'] 			= $qtyIN;
				$ArrDeatilAdj[$val]['keterangan'] 		= strtolower($valx['keterangan']);
				$ArrDeatilAdj[$val]['no_ba'] 		    = strtolower($valx['status']);
				// $ArrDeatilAdj[$val]['ket_req_pro'] 		= strtolower($valx['pemeriksa']);
				$ArrDeatilAdj[$val]['update_by'] 		= $UserName;
				$ArrDeatilAdj[$val]['update_date'] 		= $dateTime;
				$ArrDeatilAdj[$val]['check_qty_oke'] 	= $qtyIN;
				$ArrDeatilAdj[$val]['check_keterangan'] = strtolower($valx['keterangan']);

				//detail adjustmeny
				$ArrDeatilChk[$val]['no_ipp'] 		= $no_po;
				$ArrDeatilChk[$val]['id_detail'] 	= NULL;
				$ArrDeatilChk[$val]['kode_trans'] 	= $kode_trans;
				$ArrDeatilChk[$val]['nm_material'] 	= strtolower($valx['nm_barang']);
				$ArrDeatilChk[$val]['nm_category'] 	= strtolower($valx['spec']);
				$ArrDeatilChk[$val]['qty_order'] 	= $qtyIN;
				$ArrDeatilChk[$val]['qty_oke'] 		= $qtyIN;
				$ArrDeatilChk[$val]['keterangan'] 	= strtolower($valx['keterangan']);
				$ArrDeatilChk[$val]['update_by'] 	= $UserName;
				$ArrDeatilChk[$val]['update_date'] 	= $dateTime;

				//detail jurnal
				if ($cek_type == 'NPO') {
					$GET_UNITPRICE = $this->db->select('price_unit_rev AS unit_price, id_barang')->get_where('tran_non_po_detail', array('id' => $valx['id']))->result();
				} else {
					$GET_UNITPRICE = $this->db->select('net_price AS unit_price, id_barang')->get_where('tran_po_detail', array('id' => $valx['id']))->result();
				}
				$ArrJurnal[$val]['unit_price'] 		= (!empty($GET_UNITPRICE[0]->unit_price)) ? $GET_UNITPRICE[0]->unit_price : 0;
				$ArrJurnal[$val]['qty'] 			= $qtyIN;
				$ArrJurnal[$val]['no_po'] 			= $no_po;
				$ArrJurnal[$val]['nm_barang'] 		= strtolower($valx['nm_barang']);
				$ArrJurnal[$val]['id_barang'] 		= (!empty($GET_UNITPRICE[0]->id_barang)) ? $GET_UNITPRICE[0]->id_barang : NULL;

				$assetNew = array(
					'kode_trans' 		=> $kode_trans,
					'id_barang' 		=> (!empty($GET_UNITPRICE[0]->id_barang)) ? $GET_UNITPRICE[0]->id_barang : NULL,
					'nama' 		        => strtolower($valx['nm_barang']),
					'nilai_aset' 		=> (!empty($GET_UNITPRICE[0]->unit_price)) ? $GET_UNITPRICE[0]->unit_price : 0,
					'tanggal' 			=> $tanggal,
					'created_by' 		=> $UserName,
					'created_date' 		=> $dateTime,

				);

				if (!$this->db->insert('asset_new', $assetNew)) {
					$this->auditReason = 'write_failed';
				}
			}

			$file_name = NULL;
			if (!empty($_FILES["upload_doc"]["name"])) {
				$target_dir     = "assets/file/produksi/";
				$target_dir_u   = $_SERVER['DOCUMENT_ROOT'] . "/assets/file/produksi/";
				$name_file      = 'doc_incoming_' . date('Ymdhis');
				$target_file    = $target_dir . basename($_FILES["upload_doc"]["name"]);
				$name_file_ori  = basename($_FILES["upload_doc"]["name"]);
				$imageFileType  = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
				$nama_upload    = $target_dir_u . $name_file . "." . $imageFileType;
				$file_name    	= $target_dir . $name_file . "." . $imageFileType;

				if (!empty($_FILES["upload_doc"]["tmp_name"])) {
					$terupload = move_uploaded_file($_FILES["upload_doc"]["tmp_name"], $nama_upload);
				}
			}

			$ArrInsertH = array(
				'kode_trans' 		=> $kode_trans,
				'no_ipp' 			=> $no_po,
				'tanggal' 			=> $tanggal,
				'category' 			=> 'incoming asset',
				'jumlah_mat' 		=> $SumMat,
				'kd_gudang_dari' 	=> 'PURCHASE',
				'id_gudang_ke' 		=> $id_dept,
				'kd_gudang_ke' 		=> $id_costcenter,
				'pic' 				=> $pic,
				'note' 				=> $note,
				'created_by' 		=> $UserName,
				'created_date' 		=> $dateTime,
				'checked' 			=> 'Y',
				'doc' 				=> $file_name,
				'checked_by' 		=> $UserName,
				'checked_date' 		=> $dateTime
			);




			$ArrHeader2 = array(
				'status' => 'COMPLETE',
			);
			// print_r($ArrUpdate);
			// print_r($ArrDeatilAdj);
			// print_r($ArrDeatilChk);
			// print_r($ArrInsertH);
			// exit;
			if ($cek_type == 'NPO') {
				if ($this->db->update_batch('tran_non_po_detail', $ArrUpdate, 'id') === false) $this->auditReason = 'write_failed';
				$this->db->where('no_non_po', $no_po);
				$this->db->update('tran_non_po_header', $ArrHeader2);
			} else {
				if ($this->db->update_batch('tran_po_detail', $ArrUpdate, 'id') === false) $this->auditReason = 'write_failed';
				$this->db->where('no_po', $no_po);
				$this->db->update('tran_po_header', $ArrHeader2);
			}

			if (!$this->db->insert('warehouse_adjustment', $ArrInsertH)
				|| !$this->db->insert_batch('warehouse_adjustment_detail', $ArrDeatilAdj)
				|| !$this->db->insert_batch('warehouse_adjustment_check', $ArrDeatilChk)) {
				$this->auditReason = 'write_failed';
			}
		}


		if (!$this->finishWrite()) {
			$Arr_Data	= array(
				'pesan'		=> 'Save process failed. Please try again later ...',
				'status'	=> 0
			);
		} else {
			$Arr_Data	= array(
				'pesan'		=> 'Save process success. Thanks ...',
				'status'	=> 1
			);
			insert_jurnal_department($ArrJurnal, NULL, NULL, $kode_trans, 'incoming asset', 'incoming asset', 'incoming asset');
			history($histHlp);
		}
		echo json_encode($Arr_Data);
	}

	private function runPrintDept()
	{
		$this->requireAny(array($this->viewPermission));
		$kode_trans     = $this->uri->segment(3);
		if (!$this->validKode($kode_trans)) {
			return $this->failPage('Kode transaksi tidak valid', 400, 'invalid_input');
		}
		$this->auditId($kode_trans);
		if (!$this->db->get_where('warehouse_adjustment', array('kode_trans' => $kode_trans, 'category' => 'incoming non rutin'))->row()) {
			return $this->failPage('Data tidak ditemukan.', 404, 'not_found');
		}
		$data_session	= $this->session->userdata;
		$printby		= $data_session['ORI_User']['username'];

		$data_url		= base_url();
		$Split_Beda		= explode('/', $data_url);
		$Jum_Beda		= count($Split_Beda);
		$Nama_Beda		= $Split_Beda[$Jum_Beda - 2];

		$data = array(
			'Nama_Beda' => $Nama_Beda,
			'printby' => $printby,
			'kode_trans' => $kode_trans
		);
		$this->load->view('print_incoming_dept', $data);
	}

	private function runPrintAssets()
	{
		$this->requireAny(array('Incoming_Asset.View'));
		$kode_trans     = $this->uri->segment(3);
		if (!$this->validKode($kode_trans)) {
			return $this->failPage('Kode transaksi tidak valid', 400, 'invalid_input');
		}
		$this->auditId($kode_trans);
		if (!$this->db->get_where('warehouse_adjustment', array('kode_trans' => $kode_trans, 'category' => 'incoming asset'))->row()) {
			return $this->failPage('Data tidak ditemukan.', 404, 'not_found');
		}
		$data_session	= $this->session->userdata;
		$printby		= $data_session['ORI_User']['username'];

		$data_url		= base_url();
		$Split_Beda		= explode('/', $data_url);
		$Jum_Beda		= count($Split_Beda);
		$Nama_Beda		= $Split_Beda[$Jum_Beda - 2];

		$data = array(
			'Nama_Beda' => $Nama_Beda,
			'printby' => $printby,
			'kode_trans' => $kode_trans
		);

		history('Print Incoming Assets ' . $kode_trans);
		$this->load->view('Print/print_incoming_assets', $data);
	}

	private function runGetListPo()
	{
		$this->requireAny(array($this->addPermission, $this->managePermission));
		$id_supplier = $this->input->post('id_supplier');
		if (!is_string($id_supplier)) {
			return $this->rejectJson('Data tidak valid.', 'invalid_input', array('hasil' => ''));
		}

		if ($id_supplier !== '' && $id_supplier !== 'NON-PO') {
			$no_po = $this->db->query('
				SELECT
					a.no_po as id_po,
					a.no_surat as no_po,
					"PO" as tipe_po,
					a.note as keterangan,
					b.nama as nm_supplier
				FROM
					tr_purchase_order a
					LEFT JOIN new_supplier b ON b.kode_supplier = a.id_suplier
				WHERE
					a.tipe = "pr depart" AND a.alur_versi <> 2 AND
					a.id_suplier = ' . $this->db->escape($id_supplier) . '
			')->result_array();
		} else {
			$this->db->select('a.no_po as id_po, a.no_surat as no_po, "PO" as tipe_po, a.note as keterangan, b.nama as nm_supplier');
			$this->db->from('tr_purchase_order a');
			$this->db->join('new_supplier b', 'b.kode_supplier = a.id_suplier', 'left');
			$this->db->where('a.tipe', 'pr depart');
			$this->db->where('a.alur_versi !=', 2);
			$this->db->where('a.id_suplier', $id_supplier);
			$query1 = $this->db->get_compiled_select();

			$this->db->reset_query();
			$this->db->select('a.no_doc as id_po, a.no_doc as no_po, "NON-PO" as tipe_po, a.keperluan as keterangan, "(NON-PO)" as nm_supplier');
			$this->db->from('tr_kasbon a');
			$this->db->join('rutin_non_planning_header b', 'b.no_pr = a.id_pr');
			$this->db->where('a.tipe_pr', 'pr departemen');
			$query2 = $this->db->get_compiled_select();

			$sql = $query1 . ' UNION ALL ' . $query2;

			$no_po = $this->db->query($sql)->result_array();
		}


		$hasil = '';
		$no = 1;
		foreach ($no_po as $item_po) {

			$no_pr = [];
			$get_no_pr = $this->db->query("
				SELECT
					b.no_pr
				FROM
					dt_trans_po a
					JOIN rutin_non_planning_detail b ON b.id = a.idpr
				WHERE
					a.no_po = " . $this->db->escape($item_po['id_po']) . "
				GROUP BY b.no_pr
			")->result_array();
			foreach ($get_no_pr as $item_no_pr) {
				$no_pr[] = $item_no_pr['no_pr'];
			}

			$no_pr = implode(', ', $no_pr);

			if (empty($no_pr)) {
				$get_no_pr_non_po = $this->db->select('id_pr')->get_where('tr_kasbon', ['no_doc' => $item_po['no_po']])->row_array();
				if (!empty($get_no_pr_non_po)) {
					$no_pr = $get_no_pr_non_po['id_pr'];
				}
			}

			$incoming_qty = 0;
			$actual_qty = 0;
			if ($item_po['nm_supplier'] == '(NON-PO)') {
				$this->db->select('IF(SUM(c.qty_oke) IS NULL, 0, SUM(c.qty_oke)) as qty_incoming');
				$this->db->from('tr_kasbon a');
				$this->db->join('warehouse_adjustment b', 'b.no_ipp = a.no_doc', 'left');
				$this->db->join('warehouse_adjustment_detail c', 'c.kode_trans = b.kode_trans', 'left');
				$this->db->where('a.no_doc', $item_po['no_po']);
				$get_incoming_qty = $this->db->get()->row_array();
				if (!empty($get_incoming_qty)) {
					$incoming_qty = $get_incoming_qty['qty_incoming'];
				}

				$this->db->select('IF(SUM(b.qty) IS NULL, 0, SUM(b.qty)) as qty_actual');
				$this->db->from('tr_kasbon a');
				$this->db->join('rutin_non_planning_detail b', 'b.no_pr = a.id_pr', 'left');
				$this->db->where('a.no_doc', $item_po['no_po']);
				$get_actual_qty = $this->db->get()->row_array();
				if (!empty($get_actual_qty)) {
					$actual_qty = $get_actual_qty['qty_actual'];
				}
			} else {
				$this->db->select('IF(SUM(b.qty_oke) IS NULL, 0, SUM(b.qty_oke)) as qty_incoming');
				$this->db->from('warehouse_adjustment a');
				$this->db->join('warehouse_adjustment_detail b', 'b.kode_trans = a.kode_trans', 'left');
				$this->db->where('a.no_ipp', $item_po['no_po']);
				$get_incoming_qty = $this->db->get()->row_array();
				if (!empty($get_incoming_qty)) {
					$incoming_qty = $get_incoming_qty['qty_incoming'];
				}

				$this->db->select('IF(SUM(b.qty) IS NULL, 0, SUM(b.qty)) as qty_actual');
				$this->db->from('tr_purchase_order a');
				$this->db->join('dt_trans_po b', 'b.no_po = a.no_po', 'left');
				$this->db->where('a.no_surat', $item_po['no_po']);
				$get_actual_qty = $this->db->get()->row_array();
				if (!empty($get_actual_qty)) {
					$actual_qty = $get_actual_qty['qty_actual'];
				}
			}

			if ($incoming_qty < $actual_qty) {
				$hasil .= '<tr>';

				$hasil .= '<td class="text-center">' . $no . '</td>';
				$hasil .= '<td class="text-center">' . $item_po['tipe_po'] . '</td>';
				$hasil .= '<td class="text-center">' . $item_po['no_po'] . '</td>';
				$hasil .= '<td class="text-center">' . $no_pr . '</td>';
				$hasil .= '<td class="text-left">' . $item_po['keterangan'] . '</td>';
				$hasil .= '<td class="text-center">
					<input type="checkbox" name="check_po[]" class="check_po" id="" value="' . $item_po['no_po'] . '">
				</td>';

				$hasil .= '</tr>';

				$no++;
			}
		}

		echo json_encode([
			'hasil' => $hasil
		]);
	}
}
