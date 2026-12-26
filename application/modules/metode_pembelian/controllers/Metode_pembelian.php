<?php
defined('BASEPATH') or exit('No direct script access allowed');


require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Metode_pembelian extends Admin_Controller
{
	use Document_activity_hook;

	protected $viewPermission     = 'Metode_Pembelian.View';
	protected $addPermission      = 'Metode_Pembelian.Add';
	protected $managePermission = 'Metode_Pembelian.Manage';
	protected $deletePermission = 'Metode_Pembelian.Delete';

	public function __construct()
	{
		parent::__construct();
		$this->load->library(array('upload', 'Image_lib'));
		$this->load->model(array(
			'Metode_pembelian/master_model',
			'Metode_pembelian/Metode_pembelian_model',
			'Metode_pembelian/Jurnal_model',
			'Metode_pembelian/All_model'
		));
	}

	//==================================================================================================================
	//=============================================PURCHASE REQUEST=====================================================
	//==================================================================================================================

	/** Audit Trail Fase 7: scope opt-in per endpoint; metadata dibatasi ke id, jumlah baris, reason dan outcome. */
	private function beginAudit($method)
	{
		if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
		if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'begin')) {
			$started = $this->module_audit_recorder->begin('metode_pembelian', $method, array('data' => array()), array('id', 'row_count', 'reason', 'outcome'));
			if ($started) $this->startActivity('metode_pembelian', $method);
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
		if (!has_permission($permission)) $this->completeAudit('Akses metode_pembelian ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
		$this->auth->restrict($permission);
	}

	/**
	 * Endpoint halaman/JSON baca: izin (default View), render dijalankan di method render*, hasil dicatat satu kali.
	 * Render yang mengembalikan array dengan 'reason' dianggap ditolak: 'invalid_input' = 400, lainnya 404
	 * (halaman: show_error; AJAX: hanya status HTTP tanpa body).
	 */
	private function auditedPage($method, $label, $render, $args = array(), $id = null, $options = array())
	{
		$permission = isset($options['permission']) ? $options['permission'] : $this->viewPermission;
		$this->beginAudit($method);
		$this->auditRestrict($permission);
		$obLevel = ob_get_level();
		try {
			$meta = call_user_func_array(array($this, $render), $args);
		} catch (Throwable $e) {
			while (ob_get_level() > $obLevel) ob_end_clean();
			$this->completeAudit('Membuka ' . $label . ' gagal', 0, array('reason' => ($e instanceof Error) ? 'exception' : 'query_failed', 'outcome' => 'failed'));
			throw $e;
		}
		$data = array('outcome' => 'rendered');
		if ($id !== null && is_scalar($id)) $data['id'] = (string)$id;
		if (is_array($meta) && isset($meta['row_count'])) $data['row_count'] = (int)$meta['row_count'];
		if (is_array($meta) && isset($meta['reason']) && $meta['reason'] === 'access_denied') {
			// Akses menu (read) ditolak: dicatat sebagai ditolak, lalu diarahkan ke dashboard seperti sebelumnya.
			$this->completeAudit('Membuka ' . $label . ' ditolak', 0, array('outcome' => 'denied', 'reason' => 'permission_denied'));
			redirect(site_url('dashboard'));
			return;
		}
		if (is_array($meta) && !empty($meta['reason'])) {
			$data['outcome'] = 'rejected';
			$data['reason'] = $meta['reason'];
			$this->completeAudit('Membuka ' . $label . ' ditolak', 0, $data);
			if (!empty($meta['handled'])) {
				return;
			}
			$code = ($meta['reason'] === 'invalid_input') ? 400 : 404;
			if (!empty($options['ajax'])) {
				$this->output->set_status_header($code);
				return;
			}
			show_error($code === 400 ? 'Permintaan tidak valid.' : 'Data tidak ditemukan.', $code);
			return;
		}
		$this->completeAudit('Membuka ' . $label, 1, $data);
	}

	private function paramKey($value)
	{
		return is_scalar($value) && (string)$value !== '' && strlen((string)$value) <= 64;
	}

	private function paramDigits($value, $max = 6)
	{
		return is_scalar($value) && ctype_digit((string)$value) && strlen((string)$value) <= $max;
	}

	public function pr()
	{
		$this->auditedPage(__FUNCTION__, 'progress PR', 'renderPr');
	}

	private function renderPr()
	{
		$this->Metode_pembelian_model->index_pr();
	}

	public function server_side_progress_pr()
	{
		$this->auditedPage(__FUNCTION__, 'daftar progress PR', 'renderServerSideProgressPr', array(), null, array('ajax' => true));
	}

	private function renderServerSideProgressPr()
	{
		if (!$this->validDataTablesRequest(array('0', 'material', 'stok', 'departemen'))) {
			return array('reason' => 'invalid_input');
		}
		$count = $this->Metode_pembelian_model->get_data_json_progress_pr_new();
		return array('row_count' => (int)$count);
	}

	public function modal_detail_pr()
	{
		$this->auditedPage(__FUNCTION__, 'detail PR', 'renderModalDetailPr', array(), null, array('ajax' => true));
	}

	public function rfq()
	{
		$this->auditedPage(__FUNCTION__, 'halaman RFQ', 'renderRfq');
	}

	private function renderRfq()
	{
		$this->Metode_pembelian_model->index_rfq();
	}

	/** Request DataTables (POST): kategori dari daftar, dan kolom/arah/start/length/draw/pencarian dalam bentuk yang dikirim DataTables. */
	private function validDataTablesRequest($categories)
	{
		$req = $_REQUEST;
		$category = isset($req['category']) ? $req['category'] : null;
		$order = (isset($req['order']) && is_array($req['order']) && isset($req['order'][0]) && is_array($req['order'][0])) ? $req['order'][0] : array();
		$col = isset($order['column']) ? $order['column'] : null;
		$dir = isset($order['dir']) ? $order['dir'] : null;
		$start = isset($req['start']) ? $req['start'] : null;
		$length = isset($req['length']) ? $req['length'] : null;
		$draw = isset($req['draw']) ? $req['draw'] : null;
		$search = (isset($req['search']) && is_array($req['search']) && isset($req['search']['value'])) ? $req['search']['value'] : null;
		// Nilai ini dipakai model untuk ORDER BY/LIMIT/kategori; hanya bentuk yang dikirim DataTables dan kategori dropdown yang diterima.
		return ($categories === null || in_array($category, $categories, true)) && $this->paramDigits($col, 2) && in_array($dir, array('asc', 'desc'), true)
			&& $this->paramDigits($start, 9) && $this->paramDigits($length, 4) && (int)$length >= 1 && (int)$length <= 1000 && $this->paramDigits($draw, 9)
			&& is_scalar($search) && strlen((string)$search) <= 200;
	}

	/** Endpoint tulis yang dikerjakan model: izin, model menulis dan merespons sendiri, hasil dicatat satu kali. */
	private function auditedModelWrite($method, $label, $permission, $modelMethod, $local = false)
	{
		$this->beginAudit($method);
		$this->auditRestrict($permission);
		try {
			$meta = $local ? $this->$modelMethod() : $this->Metode_pembelian_model->$modelMethod();
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			$this->completeAudit($label . ' gagal', 0, array('reason' => ($e instanceof Error) ? 'exception' : 'query_failed', 'outcome' => 'failed'));
			throw $e;
		}
		$ok = empty($meta['reason']);
		$rejected = !$ok && in_array($meta['reason'], array('invalid_input', 'not_found', 'locked'), true);
		$data = array('outcome' => $ok ? 'committed' : ($rejected ? 'rejected' : 'failed'));
		foreach (array('id', 'row_count', 'reason') as $key) {
			if (isset($meta[$key])) $data[$key] = is_int($meta[$key]) ? $meta[$key] : (string)$meta[$key];
		}
		$this->completeAudit($label . ($ok ? ' berhasil' : ' gagal'), $ok ? 1 : 0, $data);
	}

	public function server_side_rfq()
	{
		$this->auditedPage(__FUNCTION__, 'daftar RFQ', 'renderServerSideRfq', array(), null, array('ajax' => true));
	}

	private function renderServerSideRfq()
	{
		if (!$this->validDataTablesRequest(array('0', 'asset', 'rutin', 'non rutin'))) {
			return array('reason' => 'invalid_input');
		}
		return array('row_count' => (int)$this->Metode_pembelian_model->get_data_json_rfq());
	}

	public function add_rfq()
	{
		$this->auditedPage(__FUNCTION__, 'form RFQ', 'renderAddRfq');
	}

	private function renderAddRfq()
	{
		return $this->Metode_pembelian_model->add_rfq();
	}

	public function server_side_list_pr()
	{
		$this->auditedPage(__FUNCTION__, 'daftar PR untuk RFQ', 'renderServerSideListPr', array(), null, array('ajax' => true));
	}

	private function renderServerSideListPr()
	{
		if (!$this->validDataTablesRequest(array('0', 'material', 'stok', 'departemen', 'asset'))) {
			return array('reason' => 'invalid_input');
		}
		return array('row_count' => (int)$this->Metode_pembelian_model->get_data_json_list_pr());
	}

	public function save_rfq()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Pengelompokan PR', $this->addPermission, 'save_rfq');
	}

	public function modal_detail_rfq()
	{
		$this->auditedPage(__FUNCTION__, 'detail RFQ', 'renderModelPage', array('modal_detail_rfq'), null, array('ajax' => true));
	}

	public function modal_edit_rfq()
	{
		$this->auditedPage(__FUNCTION__, 'edit RFQ', 'renderModelPage', array('modal_edit_rfq'), null, array('ajax' => true));
	}

	/** POST menyimpan (izin Manage); tanpa POST menampilkan modal (izin View). */
	public function modal_edit_rfq_print()
	{
		if ($this->input->post()) {
			$this->auditedModelWrite(__FUNCTION__, 'Simpan cetak RFQ', $this->managePermission, 'modal_edit_rfq_print');
		} else {
			$this->auditedPage(__FUNCTION__, 'modal cetak RFQ', 'renderModelPage', array('modal_edit_rfq_print'), null, array('ajax' => true));
		}
	}

	public function update_rfq()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Update RFQ', $this->managePermission, 'update_rfq');
	}

	public function cancel_sebagian_rfq()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Cancel sebagian RFQ', $this->managePermission, 'cancel_sebagian_rfq');
	}

	public function print_rfq()
	{
		$this->auditedPage(__FUNCTION__, 'cetak RFQ', 'renderModelPage', array('print_rfq'));
	}

	private function paramCode($value)
	{
		return is_scalar($value) && preg_match('/^[A-Za-z0-9_\-\.\/]{1,64}$/', (string)$value) === 1;
	}

	private function finishWrite()
	{
		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			return 'write_failed';
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			return 'commit_failed';
		}
		return null;
	}

	private function postData()
	{
		$post = $this->input->post();
		return is_array($post) ? $post : array();
	}

	private function runSaveCheckedRfq()
	{
		$data = $this->postData();
		$ok = array('pesan' => 'Save process success. Thanks ...', 'status' => 1);
		$bad = array('pesan' => 'Save process failed. Please try again later ...', 'status' => 0);
		$id = isset($data['id']) ? $data['id'] : '';
		$flag = isset($data['flag']) ? $data['flag'] : null;
		if (!$this->paramDigits($id, 12) || !in_array($flag, array('0', '1'), true)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		$row = $this->db->get_where('tran_pr_detail', array('id' => $id))->row_array();
		if (empty($row)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}

		$checklist = NULL;
		$Hist = 'Uncheck ';
		if ($flag == '1') {
			$checklist = 1;
			$Hist = 'Check ';
		}

		$ArrUpdate = [
			'checklist' => $checklist,
			'checklist_by' => $this->session->userdata['ORI_User']['username']
		];

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$this->db->where('id', $id);
		if ($this->db->update('tran_pr_detail', $ArrUpdate) === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$reason = $this->finishWrite();
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}
		history($Hist . ' PR for RFQ : ' . $id);
		echo json_encode($ok);
		return array('id' => (string)$id, 'row_count' => 1);
	}

	private function runChangeSpec()
	{
		$data = $this->postData();
		$bad = array('status' => 0);
		$no_pr = isset($data['no_pr']) ? $data['no_pr'] : '';
		$no_rfq = isset($data['no_rfq']) ? $data['no_rfq'] : '';
		$spec = isset($data['spec']) ? $data['spec'] : null;
		if (!$this->paramCode($no_pr) || !$this->paramCode($no_rfq) || !is_scalar($spec) || strlen((string)$spec) > 1000) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		$row = $this->db->get_where('tran_rfq_detail', array('no_pr' => $no_pr, 'no_rfq' => $no_rfq))->row_array();
		if (empty($row)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}

		$ArrUpdate = [
			'spec' => (string)$spec
		];

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$this->db->where('no_pr', $no_pr);
		$updatedPr = $this->db->update('tran_pr_detail', $ArrUpdate);

		$this->db->where('no_pr', $no_pr);
		$this->db->where('no_rfq', $no_rfq);
		$updatedRfq = $this->db->update('tran_rfq_detail', $ArrUpdate);
		if ($updatedPr === false || $updatedRfq === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$reason = $this->finishWrite();
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}
		history('Change spec : ' . $no_pr . '/' . $no_rfq);
		echo json_encode(array('status' => 1));
		return array('id' => (string)$no_rfq, 'row_count' => 1);
	}

	private function cleanNumber($value)
	{
		return is_scalar($value) ? str_replace(',', '', (string)$value) : null;
	}

	private function runAddPerbandingan()
	{
		$data = $this->postData();
		$data_session = $this->session->userdata;
		$ok = array('pesan' => 'Insert data success. Thanks ...', 'status' => 1);
		$bad = array('pesan' => 'Insert data failed. Please try again later ...', 'status' => 2);
		$no_rfq = isset($data['no_rfq']) ? $data['no_rfq'] : '';
		$header = isset($data['Header']) ? $data['Header'] : null;
		$detail = isset($data['Detail']) ? $data['Detail'] : null;

		$valid = $this->paramCode($no_rfq) && is_array($header) && !empty($header) && count($header) <= 100 && is_array($detail) && !empty($detail) && count($detail) <= 100;
		$headerIds = array();
		$detailIds = array();
		if ($valid) {
			foreach ($header as $valx) {
				if (!is_array($valx) || !isset($valx['id']) || !$this->paramDigits($valx['id'], 12)) { $valid = false; break; }
				foreach (array('lokasi', 'alamat', 'currency', 'keterangan') as $key) {
					if (isset($valx[$key]) && (!is_scalar($valx[$key]) || strlen((string)$valx[$key]) > 2000)) $valid = false;
				}
				$kurs = isset($valx['kurs']) ? $this->cleanNumber($valx['kurs']) : null;
				if ($kurs === null || $kurs === '' || !is_numeric($kurs)) $valid = false;
				$headerIds[(string)$valx['id']] = true;
			}
		}
		if ($valid) {
			foreach ($detail as $valx) {
				if (!is_array($valx) || !isset($valx['detail']) || !is_array($valx['detail']) || empty($valx['detail']) || count($valx['detail']) > 1000) { $valid = false; break; }
				foreach ($valx['detail'] as $valx2) {
					if (!is_array($valx2) || !isset($valx2['id']) || !$this->paramDigits($valx2['id'], 12)) { $valid = false; break 2; }
					foreach (array('price_ref_sup', 'qty', 'moq', 'lead_time', 'price_ref', 'harga_idr', 'total_harga') as $key) {
						$number = isset($valx2[$key]) ? $this->cleanNumber($valx2[$key]) : null;
						if ($number === null || ($number !== '' && !is_numeric($number))) $valid = false;
					}
					foreach (array('tgl_dibutuhkan', 'top', 'keterangan') as $key) {
						if (!isset($valx2[$key]) || !is_scalar($valx2[$key]) || strlen((string)$valx2[$key]) > 2000) $valid = false;
					}
					$detailIds[(string)$valx2['id']] = true;
				}
			}
		}
		if (!$valid) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		// RFQ harus ada; tabel perbandingan dibuat saat OPN/N dan diedit saat PRS/Y (sama dengan tautan di UI).
		$state = $this->db->query("SELECT sts_ajuan, sts_process FROM tran_rfq_header WHERE no_rfq=? AND deleted='N' LIMIT 1", array($no_rfq))->result_array();
		if (empty($state)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		$open = ($state[0]['sts_ajuan'] == 'OPN' && $state[0]['sts_process'] == 'N') || ($state[0]['sts_ajuan'] == 'PRS' && $state[0]['sts_process'] == 'Y');
		if (!$open) {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}
		// Semua baris yang diubah harus milik RFQ ini (update_batch memakai id saja).
		$ownHeader = $this->db->select('id')->from('tran_rfq_header')->where('no_rfq', $no_rfq)->where_in('id', array_keys($headerIds))->get()->result_array();
		$ownDetail = $this->db->select('id')->from('tran_rfq_detail')->where('no_rfq', $no_rfq)->where_in('id', array_keys($detailIds))->get()->result_array();
		if (count($ownHeader) !== count($headerIds) || count($ownDetail) !== count($detailIds)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		$ArrHeader = array();
		$ArrDetail = array();
		foreach ($header as $val => $valx) {
			$ArrHeader[$val]['id'] 				= $valx['id'];
			$ArrHeader[$val]['lokasi'] 			= isset($valx['lokasi']) ? $valx['lokasi'] : null;
			$ArrHeader[$val]['alamat_supplier'] = isset($valx['alamat']) ? $valx['alamat'] : null;
			$ArrHeader[$val]['currency'] 		= isset($valx['currency']) ? $valx['currency'] : null;
			$ArrHeader[$val]['keterangan'] 		= isset($valx['keterangan']) ? $valx['keterangan'] : null;
			$ArrHeader[$val]['kurs'] 			= $this->cleanNumber($valx['kurs']);
			$ArrHeader[$val]['sts_ajuan'] 		= 'PRS';
			$ArrHeader[$val]['sts_process'] 	= 'Y';
			$ArrHeader[$val]['updated_by'] 		= $data_session['ORI_User']['username'];
			$ArrHeader[$val]['updated_date'] 	= date('Y-m-d H:i:s');
		}

		foreach ($detail as $val => $valx) {
			foreach ($valx['detail'] as $val2 => $valx2) {
				$ArrDetail[$val . $val2]['id'] 				= $valx2['id'];
				$ArrDetail[$val . $val2]['price_ref_sup'] 	= $this->cleanNumber($valx2['price_ref_sup']);
				$ArrDetail[$val . $val2]['qty'] 			= $this->cleanNumber($valx2['qty']);
				$ArrDetail[$val . $val2]['moq'] 			= $this->cleanNumber($valx2['moq']);
				$ArrDetail[$val . $val2]['lead_time'] 		= $this->cleanNumber($valx2['lead_time']);
				$ArrDetail[$val . $val2]['price_ref'] 		= $this->cleanNumber($valx2['price_ref']);
				$ArrDetail[$val . $val2]['harga_idr'] 		= $this->cleanNumber($valx2['harga_idr']);
				$ArrDetail[$val . $val2]['total_harga'] 	= $this->cleanNumber($valx2['total_harga']);
				$ArrDetail[$val . $val2]['tgl_dibutuhkan'] 	= $valx2['tgl_dibutuhkan'];
				$ArrDetail[$val . $val2]['top'] 			= strtolower((string)$valx2['top']);
				$ArrDetail[$val . $val2]['keterangan'] 		= strtolower((string)$valx2['keterangan']);
			}
		}

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		if ($this->db->update_batch('tran_rfq_header', $ArrHeader, 'id') === false || $this->db->update_batch('tran_rfq_detail', $ArrDetail, 'id') === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$reason = $this->finishWrite();
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}
		history('Create Table Perbandingan ' . $no_rfq);
		echo json_encode($ok);
		return array('id' => (string)$no_rfq, 'row_count' => count($ArrDetail));
	}

	private function renderAddPerbandingan()
	{
		$no_rfq = $this->uri->segment(3);
		if (!$this->paramCode($no_rfq)) {
			return array('reason' => 'invalid_input');
		}
		$result = $this->db->order_by('id', 'ASC')->get_where('tran_rfq_header', array('no_rfq' => $no_rfq))->result_array();
		if (empty($result)) {
			return array('reason' => 'not_found');
		}
		$currency = $this->db->get_where('currency', array('flag' => 1))->result_array();
		$data = array(
			'title'			=> 'Add Table Perbandingan',
			'action'		=> 'index',
			'currency' 		=> $currency,
			'result' 		=> $result
		);
		$this->load->view('Metode_pembelian/add_perbandingan', $data);
		return array('row_count' => count($result));
	}

	private function renderServerSidePerbandingan()
	{
		if (!$this->validDataTablesRequest(array('0', 'asset', 'rutin', 'non rutin'))) {
			return array('reason' => 'invalid_input');
		}
		return array('row_count' => (int)$this->Metode_pembelian_model->get_data_json_perbandingan());
	}

	private function renderServerSidePengajuan()
	{
		if (!$this->validDataTablesRequest(array('0', 'asset', 'rutin', 'non rutin'))) {
			return array('reason' => 'invalid_input');
		}
		return array('row_count' => (int)$this->Metode_pembelian_model->get_data_json_pengajuan());
	}

	/** Halaman/modal yang dirender model dan mengembalikan {row_count} atau {reason}. */
	private function renderModelPage($modelMethod)
	{
		return $this->Metode_pembelian_model->$modelMethod();
	}


	private function renderModalDetailPr()
	{
		$no_pr_group    = $this->input->post('no_pr_group');
		$tipe_pr = $this->input->post('tipe_pr');
		if (!$this->paramKey($no_pr_group) || !is_scalar($tipe_pr) || (string)$tipe_pr === '' || strlen((string)$tipe_pr) > 64) {
			return array('reason' => 'invalid_input');
		}
		$result			= $this->db->get_where('tran_pr_detail', array('no_pr_group' => $no_pr_group))->result_array();

		if ($tipe_pr == 'Department') {
			$this->db->select('a.nm_barang as nama_material, a.qty as qty, a.tanggal as tgl_dibutuhkan');
			$this->db->from('rutin_non_planning_detail a');
			$this->db->where('a.no_pr', $no_pr_group);
			$result = $this->db->get()->result_array();
		} else {
			$this->db->select('IF(b.nama IS NULL, c.stock_name, b.nama) AS nama_material, a.propose_purchase as qty, d.tgl_dibutuhkan as tgl_dibutuhkan');
			$this->db->from('material_planning_base_on_produksi_detail a');
			$this->db->join('new_inventory_4 b', 'b.code_lv4 = a.id_material', 'left');
			$this->db->join('accessories c', 'c.id = a.id_material', 'left');
			$this->db->join('material_planning_base_on_produksi d', 'd.so_number = a.so_number', 'left');
			$this->db->where('d.no_pr', $no_pr_group);
			$result = $this->db->get()->result_array();
		}

		// print_r($no_pr_group.' - '.$tipe_pr);
		// exit;

		$data = array(
			'result' 	=> $result
		);

		$this->template->set($data);
		$this->template->render('modal_detail_pr');
		return array('row_count' => count($result));
	}

	//==================================================================================================================
	//=============================================REQUEST FOR QUOTATION================================================
	//==================================================================================================================

	public function hapus_rfq()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Hapus RFQ', $this->deletePermission, 'hapus_rfq');
	}

	public function save_checked_rfq()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Checklist PR untuk RFQ', $this->addPermission, 'runSaveCheckedRfq', true);
	}

	public function changeSpec()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Ubah spesifikasi RFQ', $this->managePermission, 'runChangeSpec', true);
	}

	//==================================================================================================================
	//======================================================PERBANDINGAN================================================
	//==================================================================================================================

	public function perbandingan()
	{
		$this->auditedPage(__FUNCTION__, 'halaman perbandingan', 'renderModelPage', array('index_perbandingan'));
	}

	public function server_side_perbandingan()
	{
		$this->auditedPage(__FUNCTION__, 'daftar perbandingan', 'renderServerSidePerbandingan', array(), null, array('ajax' => true));
	}

	/** POST menyimpan tabel perbandingan (izin Manage); tanpa POST menampilkan halaman (izin View). */
	public function add_perbandingan()
	{
		if ($this->input->post()) {
			$this->auditedModelWrite(__FUNCTION__, 'Simpan tabel perbandingan', $this->managePermission, 'runAddPerbandingan', true);
		} else {
			$segment = $this->uri->segment(3);
			$this->auditedPage(__FUNCTION__, 'form tabel perbandingan', 'renderAddPerbandingan', array(), $this->paramCode($segment) ? $segment : null);
		}
	}

	public function modal_detail_perbandingan()
	{
		$this->auditedPage(__FUNCTION__, 'detail perbandingan', 'renderModelPage', array('modal_detail_perbandingan_new'), null, array('ajax' => true));
	}

	public function pengajuan_rfq()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Ajukan perbandingan', $this->managePermission, 'pengajuan_rfq');
	}

	//==================================================================================================================
	//======================================================PENGAJUAN ==================================================
	//==================================================================================================================

	public function pengajuan()
	{
		$this->auditedPage(__FUNCTION__, 'halaman pengajuan', 'renderModelPage', array('index_pengajuan'));
	}

	public function server_side_pengajuan()
	{
		$this->auditedPage(__FUNCTION__, 'daftar pengajuan', 'renderServerSidePengajuan', array(), null, array('ajax' => true));
	}

	public function modal_detail_pengajuan()
	{
		$this->auditedPage(__FUNCTION__, 'detail pengajuan', 'renderModelPage', array('modal_detail_pengajuan'), null, array('ajax' => true));
	}

	/** Id baris yang dicentang: array tidak kosong berisi angka; hasilnya daftar id unik (string) atau null bila bentuknya salah. */
	private function selectedIds($check)
	{
		if (!is_array($check) || empty($check) || count($check) > 1000) {
			return null;
		}
		$ids = array();
		foreach ($check as $val) {
			if (!$this->paramDigits($val, 12)) {
				return null;
			}
			$ids[(string)$val] = true;
		}
		return array_map('strval', array_keys($ids));
	}

	/**
	 * RFQ harus ada dan berada pada status yang ditawarkan UI ($ajuan + sts_process Y); semua id yang dicentang harus baris RFQ itu
	 * (update_batch memakai id saja). Mengembalikan reason penolakan atau null.
	 */
	private function checkRfqSelection($no_rfq, $ids, $ajuan)
	{
		$state = $this->db->query("SELECT sts_ajuan, sts_process FROM tran_rfq_header WHERE no_rfq=? AND deleted='N' LIMIT 1", array($no_rfq))->result_array();
		if (empty($state)) {
			return 'not_found';
		}
		if ($state[0]['sts_ajuan'] != $ajuan || $state[0]['sts_process'] != 'Y') {
			return 'locked';
		}
		$own = $this->db->select('id')->from('tran_rfq_detail')->where('no_rfq', $no_rfq)->where('deleted', 'N')->where_in('id', $ids)->get()->result_array();
		if (count($own) !== count($ids)) {
			return 'invalid_input';
		}
		return null;
	}

	/** Modal RFQ (GET): $headerMode 'none' | 'array' | 'object' menentukan bentuk header yang dikirim ke view. */
	private function renderRfqModal($view, $headerMode)
	{
		$no_rfq = $this->uri->segment(3);
		if (!$this->paramCode($no_rfq)) {
			return array('reason' => 'invalid_input');
		}
		$header = $this->db->limit(1)->get_where('tran_rfq_header', array('no_rfq' => $no_rfq))->result();
		if (empty($header)) {
			return array('reason' => 'not_found');
		}

		$result		= $this->db
			->select('a.*, b.currency')
			->order_by('a.nm_supplier, a.id', 'ASC')
			->join('tran_rfq_header b', 'a.hub_rfq=b.hub_rfq', 'left')
			->get_where('tran_rfq_detail a', array(
				'a.no_rfq' => $no_rfq,
				'a.deleted' => 'N'
			))
			->result_array();

		$data = array(
			'result' 	=> $result,
			'no_rfq' 	=> $no_rfq
		);
		if ($headerMode === 'array') {
			$data['header'] = json_decode(json_encode($header), true);
		} elseif ($headerMode === 'object') {
			$data['header'] = $header;
			$data['category'] = $header[0]->category;
		}

		$this->load->view($view, $data);
		return array('row_count' => count($result));
	}

	/** POST menyimpan pemilihan supplier (izin Manage); tanpa POST menampilkan modal (izin View). */
	public function modal_pemilihan()
	{
		if ($this->input->post()) {
			$this->auditedModelWrite(__FUNCTION__, 'Simpan pemilihan supplier', $this->managePermission, 'runModalPemilihan', true);
		} else {
			$segment = $this->uri->segment(3);
			$this->auditedPage(__FUNCTION__, 'modal pemilihan supplier', 'renderRfqModal', array('Metode_pembelian/modal_pemilihan', 'none'), $this->paramCode($segment) ? $segment : null, array('ajax' => true));
		}
	}

	private function runModalPemilihan()
	{
		$data = $this->postData();
		$ok = array('pesan' => 'Insert purchase order data success. Thanks ...', 'status' => 1);
		$bad = array('pesan' => 'Insert purchase order data failed. Please try again later ...', 'status' => 0);
		$no_rfq = isset($data['no_rfq']) ? $data['no_rfq'] : '';
		$alasan = isset($data['alasan_pemilihan']) ? $data['alasan_pemilihan'] : '';
		$team = isset($data['team_seleksi']) ? $data['team_seleksi'] : '';
		$ids = $this->selectedIds(isset($data['check']) ? $data['check'] : null);
		if (!$this->paramCode($no_rfq) || $ids === null || !is_scalar($alasan) || strlen((string)$alasan) > 2000 || !is_scalar($team) || strlen((string)$team) > 2000) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		// Pemilihan supplier hanya untuk RFQ yang sudah diajukan (AJU/Y), sama dengan tombol di daftar pengajuan.
		$reason = $this->checkRfqSelection($no_rfq, $ids, 'AJU');
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}

		$username = $this->session->userdata['ORI_User']['username'];
		$datetime = date('Y-m-d H:i:s');
		$ArrDetail = array();
		foreach ($ids as $id) {
			$ArrDetail[$id]['id'] 			= $id;
			$ArrDetail[$id]['status'] 		= 'SETUJU';
			$ArrDetail[$id]['setuju_by'] 	= $username;
			$ArrDetail[$id]['setuju_date'] 	= $datetime;
		}
		$ArrHeader = array(
			'sts_ajuan' => 'APV',
			'alasan_pemilihan' => (string)$alasan,
			'team_seleksi' => (string)$team
		);

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		if ($this->db->update_batch('tran_rfq_detail', $ArrDetail, 'id') === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$this->db->where('no_rfq', $no_rfq);
		if ($this->db->update('tran_rfq_header', $ArrHeader) === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$reason = $this->finishWrite();
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}
		history('Create Pemilihan Supplier ' . $no_rfq);
		echo json_encode($ok);
		return array('id' => (string)$no_rfq, 'row_count' => count($ArrDetail));
	}

	public function modal_hasil_pengajuan()
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'hasil pengajuan', 'renderRfqModal', array('Metode_pembelian/modal_hasil_pengajuan', 'array'), $this->paramCode($segment) ? $segment : null, array('ajax' => true));
	}

	public function print_hasil_pemilihan()
	{
		$this->auditedPage(__FUNCTION__, 'cetak hasil pemilihan', 'renderModelPage', array('print_hasil_pemilihan'));
	}

	//==================================================================================================================
	//======================================================APPROVAL ===================================================
	//==================================================================================================================

	public function approval()
	{
		$this->auditedPage(__FUNCTION__, 'halaman approval RFQ', 'renderApproval');
	}

	private function renderApproval()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)) . '/' . strtolower($this->uri->segment(2)));
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			return array('reason' => 'access_denied');
		}

		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$data_gudang		= $this->db->query("SELECT * FROM warehouse WHERE `status`='Y' ")->result_array();
		$data = array(
			'title'			=> 'Approval RFQ',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'akses_menu'	=> $Arr_Akses,
			'data_gudang'	=> $data_gudang
		);
		history('View approval pemilihan supplier final non material');
		$this->load->view('Metode_pembelian/approval', $data);
		return array('row_count' => count($data_gudang));
	}

	public function server_side_approval()
	{
		$this->auditedPage(__FUNCTION__, 'daftar approval RFQ', 'renderServerSideApproval', array(), null, array('ajax' => true));
	}

	private function renderServerSideApproval()
	{
		if (!$this->validDataTablesRequest(array('0', 'asset', 'rutin', 'non rutin'))) {
			return array('reason' => 'invalid_input');
		}
		return array('row_count' => (int)$this->Metode_pembelian_model->get_data_json_approval());
	}

	public function modal_detail_approve()
	{
		$this->auditedPage(__FUNCTION__, 'detail approval RFQ', 'renderModelPage', array('modal_detail_approve'), null, array('ajax' => true));
	}

	/** POST menutup RFQ yang sudah dipilih supplier-nya (izin Manage); tanpa POST menampilkan modal (izin View). */
	public function modal_approve()
	{
		if ($this->input->post()) {
			$this->auditedModelWrite(__FUNCTION__, 'Approve RFQ', $this->managePermission, 'runModalApprove', true);
		} else {
			$segment = $this->uri->segment(3);
			$this->auditedPage(__FUNCTION__, 'modal approve RFQ', 'renderRfqModal', array('Metode_pembelian/modal_approve', 'object'), $this->paramCode($segment) ? $segment : null, array('ajax' => true));
		}
	}

	private function runModalApprove()
	{
		$data = $this->postData();
		$ok = array('pesan' => 'Insert data success. Thanks ...', 'status' => 1);
		$bad = array('pesan' => 'Insert data failed. Please try again later ...', 'status' => 0);
		$no_rfq = isset($data['no_rfq']) ? $data['no_rfq'] : '';
		$ids = $this->selectedIds(isset($data['check']) ? $data['check'] : null);
		if (!$this->paramCode($no_rfq) || $ids === null) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		// Approve hanya untuk RFQ yang sudah dipilih supplier-nya (APV/Y), sama dengan tombol di daftar approval.
		$reason = $this->checkRfqSelection($no_rfq, $ids, 'APV');
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}

		$username = $this->session->userdata['ORI_User']['username'];
		$datetime = date('Y-m-d H:i:s');
		$ArrDetail = array();
		foreach ($ids as $id) {
			$ArrDetail[$id]['id'] 			= $id;
			$ArrDetail[$id]['status_apv'] 	= 'SETUJU';
			$ArrDetail[$id]['close_by'] 	= $username;
			$ArrDetail[$id]['close_date'] 	= $datetime;
		}
		$ArrUpd2 = array(
			'sts_ajuan' => 'CLS'
		);

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		if ($this->db->update_batch('tran_rfq_detail', $ArrDetail, 'id') === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$this->db->where('no_rfq', $no_rfq);
		if ($this->db->update('tran_rfq_header', $ArrUpd2) === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$reason = $this->finishWrite();
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}
		history('Close RFQ ' . $no_rfq);
		echo json_encode($ok);
		return array('id' => (string)$no_rfq, 'row_count' => count($ArrDetail));
	}

	//==================================================================================================================
	//==================================================PURCHASE ORDER==================================================
	//==================================================================================================================

	public function purchase_order()
	{
		$this->auditedPage(__FUNCTION__, 'halaman purchase order', 'renderModelPage', array('index_purchase_order'));
	}

	public function server_side_purchase_order()
	{
		$this->auditedPage(__FUNCTION__, 'daftar purchase order', 'renderServerSidePurchaseOrder', array(), null, array('ajax' => true));
	}

	private function renderServerSidePurchaseOrder()
	{
		if (!$this->validDataTablesRequest(array('0', 'asset', 'rutin', 'non rutin'))) {
			return array('reason' => 'invalid_input');
		}
		return array('row_count' => (int)$this->Metode_pembelian_model->get_data_json_purchase_order());
	}

	public function modal_detail_purchase_order()
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'detail purchase order', 'renderModalDetailPo', array(), $this->paramCode($segment) ? $segment : null, array('ajax' => true));
	}

	private function renderModalDetailPo()
	{
		$no_po 	= $this->uri->segment(3);
		if (!$this->paramCode($no_po)) {
			return array('reason' => 'invalid_input');
		}

		$get_status = $this->db->select('status')->get_where('tran_po_header', array('no_po' => $no_po))->result();
		if (empty($get_status)) {
			return array('reason' => 'not_found');
		}

		$WHERE = [
			'a.no_po' => $no_po
		];
		if ($get_status[0]->status != 'DELETED') {
			$WHERE = [
				'a.no_po' => $no_po,
				'a.deleted' => 'N'
			];
		}

		$result		= $this->db
			->select('a.*, b.nm_supplier, b.mata_uang AS currency')
			->join('tran_po_header b', 'a.no_po=b.no_po', 'left')
			->get_where('tran_po_detail a', $WHERE)
			->result_array();

		$data = array(
			'result' => $result
		);

		$this->load->view('Metode_pembelian/modal_detail_purchase_order', $data);
		return array('row_count' => count($result));
	}

	/** Angka dari form: koma dihapus, kosong dianggap 0; null bila bukan angka. */
	private function cleanDecimal($value)
	{
		$number = $this->cleanNumber($value);
		if ($number === null) {
			return null;
		}
		if ($number === '') {
			return '0';
		}
		return is_numeric($number) ? $number : null;
	}

	private function validDate($value)
	{
		return is_scalar($value) && strlen((string)$value) <= 30 && strtotime((string)$value) !== false;
	}

	private function textField($data, $key, $max = 2000)
	{
		if (!isset($data[$key])) {
			return '';
		}
		return (is_scalar($data[$key]) && strlen((string)$data[$key]) <= $max) ? (string)$data[$key] : null;
	}

	/** PO harus ada dan berstatus WAITING IN pada salah satu kondisi tombol di daftar: belum disetujui (N/N) atau sudah disetujui (Y/Y). */
	private function poEditState($no_po, $onlyUnapproved)
	{
		$header = $this->db->query("SELECT category, status, status1, status2 FROM tran_po_header WHERE no_po=? LIMIT 1", array($no_po))->result_array();
		if (empty($header)) {
			return array(null, 'not_found');
		}
		$h = $header[0];
		$unapproved = ($h['status1'] == 'N' && $h['status2'] == 'N');
		$approved = ($h['status1'] == 'Y' && $h['status2'] == 'Y');
		if ($h['status'] != 'WAITING IN' || !($unapproved || (!$onlyUnapproved && $approved))) {
			return array($h, 'locked');
		}
		return array($h, null);
	}

	private function ownPoDetails($no_po, $ids)
	{
		$own = $this->db->select('id')->from('tran_po_detail')->where('no_po', $no_po)->where_in('id', $ids)->get()->result_array();
		return count($own) === count($ids);
	}

	/** POST menyimpan edit cetak PO + TOP (izin Manage); tanpa POST menampilkan modal (izin View). */
	public function modal_edit_purchase_order()
	{
		if ($this->input->post()) {
			$this->auditedModelWrite(__FUNCTION__, 'Simpan edit PO', $this->managePermission, 'runModalEditPo', true);
		} else {
			$segment = $this->uri->segment(3);
			$this->auditedPage(__FUNCTION__, 'modal edit PO', 'renderModalEditPo', array(), $this->paramCode($segment) ? $segment : null, array('ajax' => true));
		}
	}

	private function runModalEditPo()
	{
		$data = $this->postData();
		$ok = array('pesan' => 'Save data success. Thanks ...', 'status' => 1);
		$bad = array('pesan' => 'Save data failed. Please try again later ...', 'status' => 0);
		$no_po = isset($data['no_po']) ? $data['no_po'] : '';
		$detail = isset($data['detail']) ? $data['detail'] : null;
		$detail_po = !empty($data['detail_po']) ? $data['detail_po'] : array();

		$valid = $this->paramCode($no_po) && is_array($detail) && !empty($detail) && count($detail) <= 1000 && is_array($detail_po) && count($detail_po) <= 200;
		$text = array();
		foreach (array('incoterms', 'remarks', 'buyer', 'top', 'current', 'amount_words') as $key) {
			$text[$key] = $this->textField($data, $key);
			if ($text[$key] === null) $valid = false;
		}
		$tax = $this->cleanDecimal(isset($data['tax']) ? $data['tax'] : '');
		$pph = $this->cleanDecimal(isset($data['pph']) ? $data['pph'] : '');
		if ($tax === null || $pph === null) $valid = false;
		if (!empty($data['request_date']) && !$this->validDate($data['request_date'])) $valid = false;

		$ids = array();
		if ($valid) {
			foreach ($detail as $valx) {
				if (!is_array($valx) || !isset($valx['id']) || !$this->paramDigits($valx['id'], 12) || $this->textField($valx, 'nm_barang', 500) === null) { $valid = false; break; }
				$ids[(string)$valx['id']] = true;
			}
		}
		if ($valid) {
			foreach ($detail_po as $valx) {
				if (!is_array($valx)) { $valid = false; break; }
				if (empty($valx['progress'])) continue;
				foreach (array('progress', 'value_usd', 'value_idr') as $key) {
					if ($this->cleanDecimal(isset($valx[$key]) ? $valx[$key] : '') === null) $valid = false;
				}
				foreach (array('group_top', 'keterangan', 'jatuh_tempo', 'syarat') as $key) {
					if ($this->textField($valx, $key, 500) === null) $valid = false;
				}
			}
		}
		if (!$valid) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		list($header, $reason) = $this->poEditState($no_po, false);
		if ($reason === null && !$this->ownPoDetails($no_po, array_map('strval', array_keys($ids)))) {
			$reason = 'invalid_input';
		}
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}

		$userName = $this->session->userdata['ORI_User']['username'];
		$dateTime = date('Y-m-d H:i:s');
		$category = $header['category'];
		$REQ_DATE = (!empty($data['request_date'])) ? date('Y-m-d', strtotime($data['request_date'])) : NULL;

		$ArrHeader = array(
			'incoterms' 	=> strtolower($text['incoterms']),
			'tgl_dibutuhkan' 	=> $REQ_DATE,
			'tax' 			=> $tax,
			'pph' 			=> $pph,
			'remarks' 		=> strtolower($text['remarks']),
			'buyer' 		=> strtolower($text['buyer']),
			'top' 			=> $text['top'],
			'mata_uang' 	=> $text['current'],
			'amount_words' 	=> $text['amount_words'],
			'updated_by' 	=> $userName,
			'updated_date' 	=> $dateTime
		);

		$ArrEdit = array();
		foreach ($detail as $val => $valx) {
			$ArrEdit[$val]['id'] = $valx['id'];
			$ArrEdit[$val]['nm_barang'] = $valx['nm_barang'];
		}

		$ArrEditPO = array();
		$no = 0;
		foreach ($detail_po as $val => $valx) {
			$no++;
			if (!empty($valx['progress'])) {
				$ArrEditPO[$val]['no_po'] 		= $no_po;
				$ArrEditPO[$val]['category'] 	= $category;
				$ArrEditPO[$val]['term'] 		= $no;
				$ArrEditPO[$val]['group_top'] 	= $this->textField($valx, 'group_top', 500);
				$ArrEditPO[$val]['progress'] 	= $this->cleanDecimal($valx['progress']);
				$ArrEditPO[$val]['value_usd'] 	= $this->cleanDecimal(isset($valx['value_usd']) ? $valx['value_usd'] : '');
				$ArrEditPO[$val]['value_idr'] 	= $this->cleanDecimal(isset($valx['value_idr']) ? $valx['value_idr'] : '');
				$ArrEditPO[$val]['keterangan'] 	= strtolower($this->textField($valx, 'keterangan', 500));
				$ArrEditPO[$val]['jatuh_tempo'] = $this->textField($valx, 'jatuh_tempo', 500);
				$ArrEditPO[$val]['syarat'] 		= strtolower($this->textField($valx, 'syarat', 500));
				$ArrEditPO[$val]['created_by'] 	= $userName;
				$ArrEditPO[$val]['created_date'] = $dateTime;
			}
		}

		$hist_top 		= $this->db->get_where('billing_top', array('no_po' => $no_po))->result_array();
		$ArrEditPOHist 	= array();
		foreach ($hist_top as $val => $valx) {
			$ArrEditPOHist[$val]['no_po'] 		= $valx['no_po'];
			$ArrEditPOHist[$val]['category'] 	= $valx['category'];
			$ArrEditPOHist[$val]['term'] 		= $valx['term'];
			$ArrEditPOHist[$val]['progress'] 	= $valx['progress'];
			$ArrEditPOHist[$val]['value_usd'] 	= $valx['value_usd'];
			$ArrEditPOHist[$val]['value_idr'] 	= $valx['value_idr'];
			$ArrEditPOHist[$val]['keterangan'] 	= $valx['keterangan'];
			$ArrEditPOHist[$val]['jatuh_tempo'] = $valx['jatuh_tempo'];
			$ArrEditPOHist[$val]['syarat'] 		= $valx['syarat'];
			$ArrEditPOHist[$val]['created_by'] 	= $valx['created_by'];
			$ArrEditPOHist[$val]['created_date'] = $valx['created_date'];
			$ArrEditPOHist[$val]['hist_by'] 	= $userName;
			$ArrEditPOHist[$val]['hist_date']	= $dateTime;
		}

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$this->db->where('no_po', $no_po);
		$failed = ($this->db->update('tran_po_header', $ArrHeader) === false);
		$failed = $failed || ($this->db->update_batch('tran_po_detail', $ArrEdit, 'id') === false);
		if (!$failed) {
			$this->db->where('no_po', $no_po);
			$failed = ($this->db->delete('billing_top') === false);
		}
		if (!$failed && !empty($ArrEditPO)) {
			$failed = ($this->db->insert_batch('billing_top', $ArrEditPO) === false);
		}
		if (!$failed && !empty($ArrEditPOHist)) {
			$failed = ($this->db->insert_batch('hist_billing_top', $ArrEditPOHist) === false);
		}
		if ($failed) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$reason = $this->finishWrite();
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}
		history('Edit po custom and insert top : ' . $no_po);
		echo json_encode($ok);
		return array('id' => (string)$no_po, 'row_count' => count($ArrEdit));
	}

	private function renderModalEditPo()
	{
		$no_po 	= $this->uri->segment(3);
		if (!$this->paramCode($no_po)) {
			return array('reason' => 'invalid_input');
		}

		$result	= $this->db->get_where('tran_po_header', array('no_po' => $no_po))->result();
		if (empty($result)) {
			return array('reason' => 'not_found');
		}

		$sql_detail = "SELECT a.*, b.nm_supplier FROM tran_po_detail a LEFT JOIN tran_po_header b ON a.no_po=b.no_po WHERE a.no_po=?";

		if ($result[0]->status != 'DELETED') {
			$sql_detail = "SELECT a.*, b.nm_supplier FROM tran_po_detail a LEFT JOIN tran_po_header b ON a.no_po=b.no_po WHERE a.no_po=? AND a.deleted='N'";
		}

		$result_det		= $this->db->query($sql_detail, array($no_po))->result_array();

		$data_top 		= $this->db->query("SELECT * FROM billing_top WHERE no_po=?", array($no_po))->result_array();
		$data_kurs 		= $this->db->query("SELECT * FROM kurs WHERE kode_dari='USD' LIMIT 1")->result();

		$payment = $this->db->get_where('list_help', array('group_by' => 'top'))->result_array();

		$data = array(
			'data' => $result,
			'data_top' => $data_top,
			'data_kurs' => $data_kurs,
			'result' => $result_det,
			'payment' => $payment
		);

		$this->load->view('Metode_pembelian/modal_edit_purchase_order', $data);
		return array('row_count' => count($result_det));
	}

	public function print_po()
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'cetak PO', 'renderPrintPo', array('Print/print_po_non_material'), $this->paramCode($segment) ? $segment : null);
	}

	public function print_po2xxx()
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'cetak PO (xxx)', 'renderPrintPo', array('Print/print_po_non_material_new'), $this->paramCode($segment) ? $segment : null);
	}

	public function print_po2()
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'cetak PO dot matrix', 'renderPrintPo', array('Print/print_po_dotmatrik_non_material'), $this->paramCode($segment) ? $segment : null);
	}

	/** Cetak PO: nomor divalidasi dan PO harus ada sebelum history dicatat dan view cetak dirender. */
	private function renderPrintPo($view)
	{
		$no_po		= $this->uri->segment(3);
		if (!$this->paramCode($no_po)) {
			return array('reason' => 'invalid_input');
		}
		$exists = $this->db->query("SELECT no_po FROM tran_po_header WHERE no_po=? LIMIT 1", array($no_po))->result_array();
		if (empty($exists)) {
			return array('reason' => 'not_found');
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
			'no_po' => $no_po
		);
		history('Print Purchase Order ' . $no_po);
		$this->load->view($view, $data);
		return array('row_count' => 1);
	}

	public function get_add()
	{
		$this->auditedPage(__FUNCTION__, 'baris TOP', 'renderModelPage', array('get_add'), null, array('ajax' => true));
	}

	public function get_kurs()
	{
		$this->auditedPage(__FUNCTION__, 'kurs', 'renderModelPage', array('get_kurs'), null, array('ajax' => true));
	}

	/** POST membuat PO dari baris RFQ yang dicentang (izin Add); tanpa POST menampilkan modal (izin View). */
	public function modal_po()
	{
		if ($this->input->post()) {
			$this->auditedModelWrite(__FUNCTION__, 'Buat PO', $this->addPermission, 'modal_po_save');
		} else {
			$this->auditedPage(__FUNCTION__, 'form buat PO', 'renderModelPage', array('modal_po'), null, array('ajax' => true));
		}
	}

	public function server_side_list_rfq()
	{
		$this->auditedPage(__FUNCTION__, 'daftar RFQ untuk PO', 'renderServerSideListRfq', array(), null, array('ajax' => true));
	}

	private function renderServerSideListRfq()
	{
		$supplier = isset($_REQUEST['id_supplier']) ? $_REQUEST['id_supplier'] : null;
		if (!$this->validDataTablesRequest(array('0', 'asset', 'rutin', 'non rutin')) || !($supplier === '0' || $this->paramCode($supplier))) {
			return array('reason' => 'invalid_input');
		}
		return array('row_count' => (int)$this->Metode_pembelian_model->get_data_json_list_rfq());
	}

	/** POST menyimpan perubahan qty PO yang belum disetujui (izin Manage); tanpa POST menampilkan modal (izin View). */
	public function edit_po_qty()
	{
		if ($this->input->post()) {
			$this->auditedModelWrite(__FUNCTION__, 'Simpan qty PO', $this->managePermission, 'runEditPoQty', true);
		} else {
			$segment = $this->uri->segment(3);
			$this->auditedPage(__FUNCTION__, 'modal edit qty PO', 'renderEditPoQty', array(), $this->paramCode($segment) ? $segment : null, array('ajax' => true));
		}
	}

	private function runEditPoQty()
	{
		$data = $this->postData();
		$ok = array('pesan' => 'Save data success. Thanks ...', 'status' => 1);
		$bad = array('pesan' => 'Save data failed. Please try again later ...', 'status' => 0);
		$no_po = isset($data['no_po']) ? $data['no_po'] : '';
		$detail = isset($data['detail']) ? $data['detail'] : null;
		$valid = $this->paramCode($no_po) && is_array($detail) && !empty($detail) && count($detail) <= 1000
			&& isset($data['tanggal_dibutuhkan']) && $this->validDate($data['tanggal_dibutuhkan']);
		$num = array();
		foreach (array('total_po', 'discount', 'net_price', 'tax', 'net_plus_tax', 'delivery_cost', 'grand_total') as $key) {
			$num[$key] = $this->cleanDecimal(isset($data[$key]) ? $data[$key] : '');
			if ($num[$key] === null) $valid = false;
		}
		$ids = array();
		if ($valid) {
			foreach ($detail as $valx) {
				if (!is_array($valx) || !isset($valx['id']) || !$this->paramDigits($valx['id'], 12) || $this->textField($valx, 'nm_barang', 500) === null
					|| $this->cleanDecimal(isset($valx['qty_purchase']) ? $valx['qty_purchase'] : '') === null || $this->cleanDecimal(isset($valx['total_price']) ? $valx['total_price'] : '') === null) { $valid = false; break; }
				$ids[(string)$valx['id']] = true;
			}
		}
		if (!$valid) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		// Edit qty hanya untuk PO yang belum disetujui (tombol Edit PO di daftar).
		list($header, $reason) = $this->poEditState($no_po, true);
		if ($reason === null && !$this->ownPoDetails($no_po, array_map('strval', array_keys($ids)))) {
			$reason = 'invalid_input';
		}
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}

		$Username 		= $this->session->userdata['ORI_User']['username'];
		$dateTime		= date('Y-m-d H:i:s');
		$tgl_dibutuhkan	= date('Y-m-d', strtotime($data['tanggal_dibutuhkan']));

		$ArrEdit = [];
		$SUM_MAT = 0;
		foreach ($detail as $val => $valx) {
			$qty_po = $this->cleanDecimal($valx['qty_purchase']);
			$SUM_MAT += $qty_po;

			$ArrEdit[$val]['id'] 			= $valx['id'];
			$ArrEdit[$val]['total_price'] 	= $this->cleanDecimal($valx['total_price']);
			$ArrEdit[$val]['nm_barang'] 	= $valx['nm_barang'];
			$ArrEdit[$val]['qty_purchase'] 	=  $qty_po;
			$ArrEdit[$val]['qty_po'] 		=  $qty_po;
			$ArrEdit[$val]['created_by'] 	= $Username;
			$ArrEdit[$val]['created_date'] 	= $dateTime;
		}

		$ArrHeader['no_po'] 			= $no_po;
		$ArrHeader['total_material'] 	= $SUM_MAT;
		$ArrHeader['total_price'] 		= $num['grand_total'];
		$ArrHeader['tax'] 				= $num['tax'];
		$ArrHeader['total_po'] 			= $num['total_po'];
		$ArrHeader['discount'] 			= $num['discount'];
		$ArrHeader['net_price'] 		= $num['net_price'];
		$ArrHeader['net_plus_tax'] 		= $num['net_plus_tax'];
		$ArrHeader['delivery_cost'] 	= $num['delivery_cost'];
		$ArrHeader['tgl_dibutuhkan'] 	= $tgl_dibutuhkan;
		$ArrHeader['updated_by'] 		= $Username;
		$ArrHeader['updated_date'] 		= $dateTime;

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		if ($this->db->update_batch('tran_po_detail', $ArrEdit, 'id') === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$this->db->where('no_po', $no_po);
		if ($this->db->update('tran_po_header', $ArrHeader) === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$reason = $this->finishWrite();
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}
		history('Edit qty PO : ' . $no_po);
		echo json_encode($ok);
		return array('id' => (string)$no_po, 'row_count' => count($ArrEdit));
	}

	private function renderEditPoQty()
	{
		$no_po 	= $this->uri->segment(3);
		if (!$this->paramCode($no_po)) {
			return array('reason' => 'invalid_input');
		}
		$get_status = $this->db->select('*')->get_where('tran_po_header', array('no_po' => $no_po))->result_array();
		if (empty($get_status)) {
			return array('reason' => 'not_found');
		}
		$WHERE = [
			'a.no_po' => $no_po
		];
		if ($get_status[0]['status'] != 'DELETED') {
			$WHERE = [
				'a.no_po' => $no_po,
				'a.deleted' => 'N'
			];
		}

		$result		= $this->db
			->select('a.*, b.nm_supplier, b.mata_uang AS currency')
			->join('tran_po_header b', 'a.no_po=b.no_po', 'left')
			->get_where('tran_po_detail a', $WHERE)
			->result_array();

		$data = array(
			'result' => $result,
			'header' => $get_status
		);

		$this->load->view('Metode_pembelian/edit_po_qty', $data);
		return array('row_count' => count($result));
	}

	/** Hapus sebagian PO (item dicentang kembali sebagai PR + RFQ baru): izin Delete. */
	public function delete_sebagian_po()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Hapus sebagian PO', $this->deletePermission, 'delete_sebagian_po');
	}

	/** Hapus satu item PO (kembali sebagai PR baru): izin Delete. */
	public function delete_sebagian_po_new()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Hapus item PO', $this->deletePermission, 'delete_sebagian_po_new');
	}

	/** Hapus satu item PO repeat (hanya ditandai deleted): izin Delete. */
	public function delete_sebagian_po_new_repeat()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Hapus item PO repeat', $this->deletePermission, 'runDeleteSebagianPoRepeat', true);
	}

	private function runDeleteSebagianPoRepeat()
	{
		$data = $this->postData();
		$id = isset($data['id']) ? $data['id'] : '';
		$no_po = isset($data['no_po']) ? $data['no_po'] : '';
		$fail = array('pesan' => 'Save data failed. Please try again later ...', 'status' => 0, 'no_po' => $this->paramCode($no_po) ? $no_po : '');
		if (!$this->paramCode($no_po) || !$this->paramDigits($id, 12)) {
			echo json_encode($fail);
			return array('reason' => 'invalid_input');
		}
		// Hanya PO yang belum disetujui (tombol Edit PO di daftar repeat PO) dan item yang masih aktif milik PO itu.
		list($header, $reason) = $this->poEditState($no_po, true);
		if ($reason !== null) {
			echo json_encode($fail);
			return array('reason' => $reason);
		}
		$detail = $this->db->select('*')->from('tran_po_detail')->where('id', $id)->where('no_po', $no_po)->where('deleted', 'N')->get()->result_array();
		if (empty($detail)) {
			echo json_encode($fail);
			return array('reason' => 'not_found');
		}

		$username = $this->session->userdata['ORI_User']['username'];
		$ArrEdit = [];
		foreach ($detail as $val => $valx) {
			$ArrEdit[$val]['id'] 			= $valx['id'];
			$ArrEdit[$val]['deleted'] 		= 'Y';
			$ArrEdit[$val]['deleted_by'] 	= $username;
			$ArrEdit[$val]['deleted_date'] 	= date('Y-m-d H:i:s');
		}

		if ($this->db->trans_begin() === false) {
			echo json_encode($fail);
			return array('reason' => 'begin_failed');
		}
		if ($this->db->update_batch('tran_po_detail', $ArrEdit, 'id') === false) {
			$this->db->trans_rollback();
			echo json_encode($fail);
			return array('reason' => 'write_failed');
		}
		$reason = $this->finishWrite();
		if ($reason !== null) {
			echo json_encode($fail);
			return array('reason' => $reason);
		}
		history('Delete sebagian PO Repeat : ' . $no_po);
		echo json_encode(array('pesan' => 'Save data success. Thanks ...', 'status' => 1, 'no_po' => $no_po));
		return array('id' => (string)$no_po, 'row_count' => count($ArrEdit));
	}

	/** Hapus seluruh PO (PO jadi DELETED, item kembali sebagai PR baru): izin Delete. */
	public function delete_semua_po()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Hapus semua PO', $this->deletePermission, 'delete_semua_po');
	}

	public function po_top($id_po = null)
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'form TOP PO', 'renderModelPage', array('po_top'), $this->paramCode($segment) ? $segment : null, array('ajax' => true));
	}

	/** Simpan TOP PO: izin Manage. */
	public function save_po_top()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Simpan TOP PO', $this->managePermission, 'save_po_top');
	}

	public function invoice_receive($id = null)
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'form receive invoice', 'renderInvoiceReceive', array(), $this->paramDigits($segment, 12) ? $segment : null);
	}

	private function renderInvoiceReceive()
	{
		$id = $this->uri->segment(3);
		if (!$this->paramDigits($id, 12)) {
			return array('reason' => 'invalid_input');
		}
		$controller			= 'purchase/purchase_order';
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			return array('reason' => 'access_denied');
		}
		$info_payterm 	= $this->db->query("select * from billing_top where id=? LIMIT 1", array($id))->row();
		if (empty($info_payterm)) {
			return array('reason' => 'not_found');
		}
		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		if ($info_payterm->invoice_no != "") {
			$dt_incoming = $this->db->query("select * from warehouse_adjustment where id_invoice=? and no_ipp=?", array($id, $info_payterm->no_po))->result();
		} else {
			$dt_incoming = $this->db->query("select * from warehouse_adjustment where no_ipp=? and (id_invoice is null or id_invoice = '')", array($info_payterm->no_po))->result();
		}
		$data = array(
			'title'			=> 'Receive Invoice',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'results'		=> $info_payterm,
			'dt_incoming'	=> $dt_incoming,
			'akses_menu'	=> $Arr_Akses,
			'id'			=> $id
		);
		history('View receive invoice ' . $id);
		$this->load->view('Metode_pembelian/form_receive_invoice', $data);
		return array('row_count' => count($dt_incoming));
	}

	/** Field invoice dari form dibersihkan dan divalidasi; null bila ada yang tidak valid. */
	private function invoiceFields($data)
	{
		$out = array();
		foreach (array('invoice_total', 'nilai_ppn', 'potong_um') as $key) {
			$number = $this->cleanDecimal(isset($data[$key]) ? $data[$key] : '');
			if ($number === null || $number < 0) {
				return null;
			}
			$out[$key] = $number;
		}
		foreach (array('invoice_no', 'faktur_pajak', 'surat_jalan', 'lainnya') as $key) {
			$text = $this->textField($data, $key, 255);
			if ($text === null) {
				return null;
			}
			$out[$key] = $text;
		}
		if ($out['invoice_no'] === '') {
			return null;
		}
		$date = isset($data['tgl_terima']) ? $data['tgl_terima'] : '';
		if (!is_scalar($date) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', (string)$date) !== 1 || strtotime((string)$date) === false) {
			return null;
		}
		$out['tgl_terima'] = (string)$date;
		$codes = isset($data['kode_trans']) ? $data['kode_trans'] : array();
		if (!is_array($codes) || count($codes) > 1000) {
			return null;
		}
		foreach ($codes as $code) {
			if (!is_scalar($code) || (string)$code === '' || strlen((string)$code) > 64) {
				return null;
			}
		}
		$out['kode_trans'] = array_values(array_unique(array_map('strval', $codes)));
		return $out;
	}

	/** Incoming yang dicentang harus milik PO itu dan belum terpasang ke invoice lain (kecuali invoice ini). */
	private function incomingAvailable($no_po, $codes, $id)
	{
		if (empty($codes)) {
			return true;
		}
		$rows = $this->db->select('kode_trans, id_invoice')->from('warehouse_adjustment')->where('no_ipp', $no_po)->where_in('kode_trans', $codes)->get()->result_array();
		if (count($rows) !== count($codes)) {
			return false;
		}
		foreach ($rows as $row) {
			$linked = isset($row['id_invoice']) ? (string)$row['id_invoice'] : '';
			if ($linked !== '' && $linked !== (string)$id) {
				return false;
			}
		}
		return true;
	}

	private function invoiceJournalLines($datapo, $jenis_jurnal, $d)
	{
		$nomor_jurnal = $jenis_jurnal . $datapo->no_po . rand(100, 999);
		$lines = array();
		$base = array('nomor' => $nomor_jurnal, 'tanggal' => $d['tgl_terima'], 'tipe' => 'JV', 'no_reff' => $d['invoice_no'], 'no_request' => $datapo->no_po, 'jenis_jurnal' => $jenis_jurnal, 'nocust' => $datapo->id_supplier, 'stspos' => '1');
		$master = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal=? order by parameter_no", array($jenis_jurnal))->result();
		foreach ($master as $rec) {
			if ($rec->parameter_no == "1") {
				$lines[] = array('no_perkiraan' => $rec->no_perkiraan, 'keterangan' => 'PO ' . $datapo->no_po, 'debet' => $d['invoice_total'] + $d['potong_um'] - $d['nilai_ppn'], 'kredit' => 0) + $base;
			}
			if ($rec->parameter_no == "2") {
				$lines[] = array('no_perkiraan' => $rec->no_perkiraan, 'keterangan' => 'PO ' . $datapo->no_po, 'debet' => 0, 'kredit' => $d['invoice_total']) + $base;
			}
			if ($rec->parameter_no == "3") {
				$lines[] = array('no_perkiraan' => $rec->no_perkiraan, 'keterangan' => 'PPN PO ' . $datapo->no_po, 'debet' => $d['nilai_ppn'], 'kredit' => 0) + $base;
			}
			if ($rec->parameter_no == "4") {
				$lines[] = array('no_perkiraan' => $rec->no_perkiraan, 'keterangan' => 'Potongan DP ' . $datapo->no_po, 'debet' => 0, 'kredit' => $d['potong_um']) + $base;
			}
		}
		return $lines;
	}

	/**
	 * Posting jurnal penerimaan invoice: jurnaltras, lalu (bila $postDetail) baris jurnal di DB akuntansi, lalu header javh.
	 * Nomor JV diambil dari Jurnal_model (urutan di koneksi akuntansi terpisah, tidak ikut rollback). Mengembalikan false bila ada tulis yang gagal.
	 */
	private function postInvoiceJournal($lines, $d, $username, $postDetail)
	{
		if (!empty($lines) && $this->db->insert_batch('jurnaltras', $lines) === false) {
			return false;
		}
		$tanggal = $d['tgl_terima'];
		$Nomor_JV = $this->Jurnal_model->get_Nomor_Jurnal_Sales('101', $tanggal);
		$total = 0;
		if ($postDetail) {
			foreach ($lines as $vals) {
				$datadetail = array(
					'tipe'			=> 'JV',
					'nomor'			=> $Nomor_JV,
					'tanggal'		=> $tanggal,
					'no_perkiraan'	=> $vals['no_perkiraan'],
					'keterangan'	=> $vals['keterangan'],
					'no_reff'		=> $vals['no_reff'],
					'debet'			=> $vals['debet'],
					'kredit'		=> $vals['kredit'],
				);
				$total = ($total + $vals['debet']);
				if ($this->db->insert(DBACC . '.jurnal', $datadetail) === false) {
					return false;
				}
			}
		}
		$dataJVhead = array(
			'nomor' 	    	=> $Nomor_JV,
			'tgl'	         	=> $tanggal,
			'jml'	            => $total,
			'bulan'	            => substr($tanggal, 5, 2),
			'tahun'	            => substr($tanggal, 0, 4),
			'kdcab'				=> '101',
			'jenis'			    => 'JV',
			'keterangan'		=> 'Receive Invoice ' . $d['invoice_no'],
			'user_id'			=> $username,
			'ho_valid'			=> '',
		);
		return $this->db->insert(DBACC . '.javh', $dataJVhead) !== false;
	}

	/** POST menyimpan penerimaan invoice untuk satu baris TOP (izin Manage); memposting jurnal bila total > 0. */
	public function receive_invoice_save()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Simpan receive invoice', $this->managePermission, 'runReceiveInvoice', true);
	}

	private function runReceiveInvoice()
	{
		$data = $this->postData();
		$id = isset($data['id_top']) ? $data['id_top'] : '';
		$bad = array('pesan' => 'Process data failed. Please try again later ...', 'status' => 2, 'id' => $this->paramDigits($id, 12) ? (string)$id : '');
		$no_po = isset($data['no_po']) ? $data['no_po'] : '';
		$f = $this->invoiceFields($data);
		if (!$this->paramDigits($id, 12) || $f === null || !$this->paramCode($no_po)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		$top = $this->db->query("select * from billing_top where id=? LIMIT 1", array($id))->row_array();
		if (empty($top)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		if ((string)$top['no_po'] !== (string)$no_po) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		// Baris TOP yang sudah diajukan pembayarannya (proses_inv = 1) terkunci, sama dengan tombol yang dinonaktifkan di form TOP.
		if ($top['proses_inv'] == '1') {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}
		$datapo = $this->db->query("select * from tran_po_header where no_po=? LIMIT 1", array($no_po))->row();
		if (empty($datapo)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		if ($datapo->status == 'DELETED') {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}
		if (!$this->incomingAvailable($no_po, $f['kode_trans'], $id)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		$Username 		= $this->session->userdata['ORI_User']['username'];
		$dateTime		= date('Y-m-d H:i:s');
		$ArrUpdate = [
			'invoice_no' => $f['invoice_no'],
			'nilai_ppn' => $f['nilai_ppn'],
			'invoice_total' => $f['invoice_total'],
			'potong_um' => $f['potong_um'],
			'faktur_pajak' => $f['faktur_pajak'],
			'surat_jalan' => $f['surat_jalan'],
			'lainnya' => $f['lainnya'],
			'tgl_terima' => $f['tgl_terima'],
			'created_date_invoice' => $dateTime,
			'created_by_invoice' => $Username,
		];

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$failed = false;
		foreach ($f['kode_trans'] as $code) {
			if ($this->db->update('warehouse_adjustment', array('id_invoice' => $id), array('kode_trans' => $code)) === false) {
				$failed = true;
				break;
			}
		}
		if (!$failed && $f['invoice_total'] > 0) {
			// uang muka memakai jurnal JV053, selain itu JV041 (jenis TOP diambil dari baris TOP, bukan dari form).
			$jenis_jurnal = ($top['group_top'] == 'uang muka') ? 'JV053' : 'JV041';
			$lines = $this->invoiceJournalLines($datapo, $jenis_jurnal, $f);
			$failed = !$this->postInvoiceJournal($lines, $f, $Username, true);
		}
		if (!$failed) {
			$this->db->where('id', $id);
			$failed = ($this->db->update('billing_top', $ArrUpdate) === false);
		}
		if ($failed || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'commit_failed');
		}
		history('Reeceive Invoice ' . $id);
		echo json_encode(array('pesan' => 'Process data success. Thanks ...', 'status' => 1, 'id' => (string)$id));
		return array('id' => (string)$id, 'row_count' => 1);
	}

	public function invoice_receive_top($no_po = null)
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'form receive invoice PO', 'renderInvoiceReceiveTop', array(), $this->paramCode($segment) ? $segment : null);
	}

	private function renderInvoiceReceiveTop()
	{
		$no_po = $this->uri->segment(3);
		if (!$this->paramCode($no_po)) {
			return array('reason' => 'invalid_input');
		}
		$controller			= 'purchase/purchase_order';
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			return array('reason' => 'access_denied');
		}
		$data_po 	= $this->db->query("select * from tran_po_header where no_po=? LIMIT 1", array($no_po))->row();
		if (empty($data_po)) {
			return array('reason' => 'not_found');
		}
		$dt_incoming = $this->db->query("select * from warehouse_adjustment where no_ipp=? and (id_invoice is null or id_invoice = '')", array($no_po))->result();

		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$data = array(
			'title'			=> 'Receive Invoice',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'results'		=> $data_po,
			'akses_menu'	=> $Arr_Akses,
			'dt_incoming'	=> $dt_incoming,
			'id'			=> $no_po
		);
		history('View receive invoice ' . $no_po);
		$this->load->view('Metode_pembelian/form_receive_invoice_top', $data);
		return array('row_count' => count($dt_incoming));
	}

	/** POST membuat baris TOP baru dari invoice yang sesuai incoming (izin Add); memposting jurnal bila total > 0. */
	public function receive_invoice_top_save()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Simpan receive invoice PO', $this->addPermission, 'runReceiveInvoiceTop', true);
	}

	private function runReceiveInvoiceTop()
	{
		$data = $this->postData();
		$no_po = isset($data['no_po']) ? $data['no_po'] : '';
		$bad = array('pesan' => 'Process data failed. Please try again later ...', 'status' => 2, 'id' => $this->paramCode($no_po) ? (string)$no_po : '');
		$f = $this->invoiceFields($data);
		if (!$this->paramCode($no_po) || $f === null) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		$datapo = $this->db->query("select * from tran_po_header where no_po=? LIMIT 1", array($no_po))->row();
		if (empty($datapo)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		if ($datapo->status == 'DELETED') {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}
		if (!$this->incomingAvailable($no_po, $f['kode_trans'], '')) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		$Username 		= $this->session->userdata['ORI_User']['username'];
		$dateTime		= date('Y-m-d H:i:s');
		$data_term 		= $this->db->query("select max(term) as terms from billing_top where no_po=?", array($no_po))->row();
		$ArrUpdate = [
			'invoice_no' => $f['invoice_no'],
			'no_po' => $no_po,
			'category' => $datapo->category,
			'potong_um' => $f['potong_um'],
			'term' => ((int)(isset($data_term->terms) ? $data_term->terms : 0) + 1),
			'group_top' => 'progress',
			'progress' => '0',
			'value_usd' => '0',
			'value_idr' => ($f['invoice_total'] - $f['nilai_ppn']),
			'nilai_ppn' => $f['nilai_ppn'],
			'invoice_total' => $f['invoice_total'],
			'faktur_pajak' => $f['faktur_pajak'],
			'surat_jalan' => $f['surat_jalan'],
			'lainnya' => $f['lainnya'],
			'tgl_terima' => $f['tgl_terima'],
			'created_by' => $Username,
			'created_date' => $dateTime,
			'created_date_invoice' => $dateTime,
			'created_by_invoice' => $Username,
		];

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$failed = false;
		if ($f['invoice_total'] > 0) {
			$lines = $this->invoiceJournalLines($datapo, 'JV041', $f);
			// Perilaku lama dipertahankan: untuk jalur ini baris jurnal di DB akuntansi tidak diposting (daftar baris dikosongkan sebelum loop),
			// hanya jurnaltras dan header javh (jml 0) yang ditulis. Dicatat sebagai temuan di laporan batch 13.
			$failed = !$this->postInvoiceJournal($lines, $f, $Username, false);
		}
		$idbill = null;
		if (!$failed) {
			$failed = ($this->db->insert('billing_top', $ArrUpdate) === false);
			if (!$failed) {
				// Sebelumnya id_invoice diisi hasil insert() (true), bukan id baris baru; insert_id() dipakai agar tautan ke invoice benar.
				$idbill = $this->db->insert_id();
			}
		}
		if (!$failed) {
			foreach ($f['kode_trans'] as $code) {
				if ($this->db->update('warehouse_adjustment', array('id_invoice' => $idbill), array('kode_trans' => $code)) === false) {
					$failed = true;
					break;
				}
			}
		}
		if ($failed || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'commit_failed');
		}
		history('Reeceive Invoice ' . $no_po);
		echo json_encode(array('pesan' => 'Process data success. Thanks ...', 'status' => 1, 'id' => (string)$no_po));
		return array('id' => (string)$no_po, 'row_count' => 1);
	}

	//===Payment===
	public function request_payment($id_top = null)
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'form request payment', 'renderRequestPayment', array(), $this->paramDigits($segment, 12) ? $segment : null);
	}

	private function renderRequestPayment()
	{
		$id_top = $this->uri->segment(3);
		if (!$this->paramDigits($id_top, 12)) {
			return array('reason' => 'invalid_input');
		}
		$info_payterm 	= $this->db->query("select * from billing_top where id=? LIMIT 1", array($id_top))->row();
		if (empty($info_payterm)) {
			return array('reason' => 'not_found');
		}
		$datapoh = $this->db->query("select a.*,b.data_bank from tran_po_header a left join supplier b on a.id_supplier=b.id_supplier where a.no_po=? LIMIT 1", array($info_payterm->no_po))->row();
		if (empty($datapoh)) {
			return array('reason' => 'not_found');
		}
		$no_po = $datapoh->no_po;
		$curency  = $this->db->limit(1)->get_where('kurs', array('kode_dari' => 'USD'))->result();
		$payterm  = $this->db->query("select data2,name from list_help where group_by='top' and name=?", array($info_payterm->group_top))->row();
		$datapod = $this->db->query("SELECT a.*, b.nm_supplier FROM tran_po_detail a LEFT JOIN tran_po_header b ON a.no_po=b.no_po WHERE a.no_po=? AND a.deleted='N'", array($no_po))->result();
		$data_payterm 	= $this->db->query("select * from billing_top where no_po=?", array($info_payterm->no_po))->result();
		$def_ppn = (object)array('info' => $datapoh->tax);
		$def_pph = $this->All_model->getpph();
		$controller			= "";
		$Arr_Akses			= getAcccesmenu($controller);
		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$combo_coa_pph = $this->All_model->Getcomboparamcoa('pph_pembelian');
		$data = array(
			'title'			=> 'Request Payment',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'akses_menu'	=> $Arr_Akses,
			'def_ppn' 		=> $def_ppn,
			'def_pph' 		=> $def_pph,
			'datapoh' 		=> $datapoh,
			'info_payterm' 	=> $info_payterm,
			'payterm'		=> $payterm,
			'data_payterm'	=> $data_payterm,
			'datapod'		=> $datapod,
			'data_ppn'		=> isset($this->data_ppn) ? $this->data_ppn : null,
			'curency'		=> $curency,
			'datapo'		=> $datapoh,
			'combo_coa_pph'	=> $combo_coa_pph,
		);
		$this->load->view('Metode_pembelian/form_request', $data);
		return array('id' => (string)$id_top, 'row_count' => count($datapod));
	}

	/** Membuat request payment baru (izin Add) atau mengubah yang belum diproses (id_req terisi, izin Manage). */
	public function request_payment_save()
	{
		$permission = $this->input->post('id_req') ? $this->managePermission : $this->addPermission;
		$this->auditedModelWrite(__FUNCTION__, 'Simpan request payment', $permission, 'runRequestPaymentSave', true);
	}

	private function runRequestPaymentSave()
	{
		$d = $this->postData();
		$bad = array('pesan' => 'Save data failed. Please try again later ...', 'status' => 0);
		$id_req = isset($d['id_req']) ? $d['id_req'] : '';
		$editing = ($id_req !== '' && $id_req !== null);
		$id_top = isset($d['id_top']) ? $d['id_top'] : '';
		$no_po = isset($d['no_po']) ? $d['no_po'] : '';
		$id_supplier = isset($d['id_supplier']) ? $d['id_supplier'] : '';
		$valid = (!$editing || $this->paramDigits($id_req, 12)) && $this->paramDigits($id_top, 12) && $this->paramCode($no_po) && $this->paramCode($id_supplier)
			&& isset($d['request_date']) && is_scalar($d['request_date']) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', (string)$d['request_date']) === 1 && strtotime((string)$d['request_date']) !== false;
		$num = array();
		foreach (array('nilai_po', 'nilai_ppn', 'nilai_total', 'total_bayar', 'po_belum_dibayar', 'sisa_dp', 'nilai_po_invoice', 'nilai_pph_invoice', 'nilai_invoice', 'invoice_ppn', 'potongan_dp', 'potongan_claim', 'request_payment') as $key) {
			$num[$key] = $this->cleanDecimal(isset($d[$key]) ? $d[$key] : '');
			if ($num[$key] === null) $valid = false;
		}
		$text = array();
		foreach (array('curs_header' => 50, 'tipe' => 50, 'no_invoice' => 255, 'keterangan' => 1000, 'keterangan_potongan' => 1000, 'coa_pph' => 100, 'bank_transfer' => 1000) as $key => $max) {
			$text[$key] = $this->textField($d, $key, $max);
			if ($text[$key] === null) $valid = false;
		}
		$payfor = array();
		if (!empty($d['payfor'])) {
			if (!is_array($d['payfor']) || count($d['payfor']) > 1000) {
				$valid = false;
			} else {
				foreach ($d['payfor'] as $val) {
					if ($val === '' || $val === null) continue;
					if (!$this->paramDigits($val, 12)) { $valid = false; break; }
					$payfor[(string)$val] = (string)$val;
				}
				$payfor = array_values($payfor);
			}
		}
		if (!$valid) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		$top = $this->db->query("select * from billing_top where id=? LIMIT 1", array($id_top))->row_array();
		if (empty($top)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		$po = $this->db->query("select no_po, id_supplier, status from tran_po_header where no_po=? LIMIT 1", array($no_po))->row_array();
		if (empty($po)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		if ((string)$top['no_po'] !== (string)$no_po || (string)$po['id_supplier'] !== (string)$id_supplier) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		if ($po['status'] == 'DELETED') {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}
		if ($editing) {
			$req = $this->db->query("select id, id_top, status from purchase_order_request_payment_nm where id=? LIMIT 1", array($id_req))->row_array();
			if (empty($req)) {
				echo json_encode($bad);
				return array('reason' => 'not_found');
			}
			// Hanya request yang belum diproses (status 0) dan milik baris TOP yang sama yang boleh diubah.
			if ($req['status'] != '0') {
				echo json_encode($bad);
				return array('reason' => 'locked');
			}
			if ((string)$req['id_top'] !== (string)$id_top) {
				echo json_encode($bad);
				return array('reason' => 'invalid_input');
			}
		} else {
			// Baris TOP yang sudah diajukan pembayarannya (proses_inv = 1) tidak boleh diajukan lagi (mencegah request ganda).
			if ($top['proses_inv'] == '1') {
				echo json_encode($bad);
				return array('reason' => 'locked');
			}
			if (!empty($payfor)) {
				$rows = $this->db->select('id, status_pay')->from('tran_po_detail')->where('no_po', $no_po)->where_in('id', $payfor)->get()->result_array();
				$ownOpen = (count($rows) === count($payfor));
				foreach ($rows as $row) {
					if (isset($row['status_pay']) && $row['status_pay'] !== '' && $row['status_pay'] !== null) $ownOpen = false;
				}
				if (!$ownOpen) {
					echo json_encode($bad);
					return array('reason' => 'invalid_input');
				}
			}
		}

		$Username 		= $this->session->userdata['ORI_User']['username'];
		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$no_request = '';
		$failed = false;
		if (!$editing) {
			$no_request = $this->All_model->GenerateAutoNumber_YM('request_payment');
			if ($no_request === false || $no_request === '' || $no_request === null) {
				$this->db->trans_rollback();
				echo json_encode($bad);
				return array('reason' => 'write_failed');
			}
			$dataheader =  array(
				'id_top' => $id_top,
				'no_request' => $no_request,
				'request_date' => $d['request_date'],
				'no_po' => $no_po,
				'id_supplier' => $id_supplier,
				'nilai_po' => $num['nilai_po'],
				'nilai_ppn' => $num['nilai_ppn'],
				'tipe' => $text['tipe'],
				'status' => '0',
				'curs_header' => $text['curs_header'],
				'nilai_total' => $num['nilai_total'],
				'total_bayar' => $num['total_bayar'],
				'po_belum_dibayar' => $num['po_belum_dibayar'],
				'sisa_dp' => $num['sisa_dp'],
				'nilai_po_invoice' => $num['nilai_po_invoice'],
				'nilai_pph_invoice' => $num['nilai_pph_invoice'],
				'no_invoice' => $text['no_invoice'],
				'nilai_invoice' => $num['nilai_invoice'],
				'invoice_ppn' => $num['invoice_ppn'],
				'keterangan' => $text['keterangan'],
				'potongan_dp' => $num['potongan_dp'],
				'potongan_claim' => $num['potongan_claim'],
				'keterangan_potongan' => $text['keterangan_potongan'],
				'request_payment' => $num['request_payment'],
				'coa_pph' => $text['coa_pph'],
				'bank_transfer' => $text['bank_transfer'],
				'created_on' => date('Y-m-d H:i:s'),
				'created_by' => $Username
			);
			$failed = ($this->db->insert('purchase_order_request_payment_nm', $dataheader) === false);
			$idreq = $failed ? null : $this->db->insert_id();
			if (!$failed) {
				$this->db->where('id', $id_top);
				$failed = ($this->db->update('billing_top', array('proses_inv' => '1', 'id_penagihan' => $idreq)) === false);
			}
			if (!$failed) {
				foreach ($payfor as $val) {
					$this->db->where('id', $val);
					if ($this->db->update('tran_po_detail', array('status_pay' => $no_request)) === false) {
						$failed = true;
						break;
					}
				}
			}
		} else {
			$dataheader =  array(
				'id_top' => $id_top,
				'request_date' => $d['request_date'],
				'curs_header' => $text['curs_header'],
				'no_invoice' => $text['no_invoice'],
				'nilai_invoice' => $num['nilai_invoice'],
				'keterangan' => $text['keterangan'],
				'potongan_dp' => $num['potongan_dp'],
				'potongan_claim' => $num['potongan_claim'],
				'keterangan_potongan' => $text['keterangan_potongan'],
				'invoice_ppn' => $num['invoice_ppn'],
				'tipe' => $text['tipe'],
				'nilai_po_invoice' => $num['nilai_po_invoice'],
				'nilai_pph_invoice' => $num['nilai_pph_invoice'],
				'nilai_po' => $num['nilai_po'],
				'request_payment' => $num['request_payment'],
				'coa_pph' => $text['coa_pph'],
				'bank_transfer' => $text['bank_transfer'],
				'modified_on' => date('Y-m-d H:i:s'),
				'modified_by' => $Username
			);
			$this->db->where('id', $id_req);
			$failed = ($this->db->update('purchase_order_request_payment_nm', $dataheader) === false);
			$no_request = isset($d['no_request']) && is_scalar($d['no_request']) ? (string)$d['no_request'] : '';
		}
		if ($failed || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'commit_failed');
		}
		history('Add Request payment PO : ' . $no_po);
		echo json_encode(array('pesan' => 'Save data success. Thanks ...', 'status' => 1, 'id_request' => $no_request));
		return array('id' => (string)($editing ? $id_req : $no_request), 'row_count' => 1);
	}

	public function print_request($id_request = null)
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'cetak request payment', 'renderPrintRequest', array(), $this->paramDigits($segment, 12) ? $segment : null);
	}

	private function renderPrintRequest()
	{
		$id_request = $this->uri->segment(3);
		if (!$this->paramDigits($id_request, 12)) {
			return array('reason' => 'invalid_input');
		}
		$datapo = $this->db->query("select * from purchase_order_request_payment_nm where id_top=? LIMIT 1", array($id_request))->row();
		if (empty($datapo)) {
			return array('reason' => 'not_found');
		}
		$data = array(
			'datapo' 		=> $datapo,
		);
		$this->load->view('Metode_pembelian/print_request', $data);
		return array('row_count' => 1);
	}

	public function close_po($no_po = null)
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'form close PO', 'renderClosePo', array(), $this->paramCode($segment) ? $segment : null);
	}

	private function renderClosePo()
	{
		$no_po = $this->uri->segment(3);
		if (!$this->paramCode($no_po)) {
			return array('reason' => 'invalid_input');
		}
		$datapo = $this->db->query("select * from tran_po_header where no_po=? LIMIT 1", array($no_po))->row();
		if (empty($datapo)) {
			return array('reason' => 'not_found');
		}
		$curency  = $this->db->limit(1)->get_where('kurs', array('kode_dari' => 'USD'))->result();
		$controller			= ucfirst(strtolower($this->uri->segment(1)));
		$Arr_Akses			= getAcccesmenu($controller);
		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$data = array(
			'title'			=> 'Close PO',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'akses_menu'	=> $Arr_Akses,
			'datapo' 		=> $datapo,
			'curency'		=> $curency,
		);
		$this->load->view('Metode_pembelian/close_po', $data);
		return array('row_count' => 1);
	}

	/** Menutup PO (status COMPLETE, status_po CLS): izin Manage; hanya PO yang tombol Close-nya tampil di daftar. */
	public function save_close_po()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Close PO', $this->managePermission, 'runSaveClosePo', true);
	}

	private function runSaveClosePo()
	{
		$no_po = $this->input->post("no_po");
		$bad = array('save' => false);
		if (!$this->paramCode($no_po)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		$po = $this->db->query("select status, status1, status2, status_po from tran_po_header where no_po=? LIMIT 1", array($no_po))->row_array();
		if (empty($po)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		// Tombol Close PO tampil untuk PO IN PARSIAL, atau WAITING IN yang sudah disetujui (Y/Y); PO yang sudah CLS tidak ditutup lagi.
		$closable = ($po['status'] == 'IN PARSIAL') || ($po['status'] == 'WAITING IN' && $po['status1'] == 'Y' && $po['status2'] == 'Y');
		if (!$closable || $po['status_po'] == 'CLS') {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}
		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$this->db->where('no_po', $no_po);
		if ($this->db->update('tran_po_header', array('status_po' => 'CLS', 'status' => 'COMPLETE')) === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$reason = $this->finishWrite();
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}
		history('Close PO : ' . $no_po);
		echo json_encode(array('save' => true));
		return array('id' => (string)$no_po, 'row_count' => 1);
	}

	//==================================================================================================================
	//==============================================NON PURCHASE ORDER==================================================
	//==================================================================================================================

	public function approval_non_po()
	{
		$this->auditedPage(__FUNCTION__, 'halaman approval non PO', 'renderModelPage', array('approval_non_po'));
	}

	public function server_side_app_non_po()
	{
		$this->auditedPage(__FUNCTION__, 'daftar approval non PO', 'renderServerSideAppNonPo', array(), null, array('ajax' => true));
	}

	private function renderServerSideAppNonPo()
	{
		$tanda = isset($_REQUEST['tanda']) ? $_REQUEST['tanda'] : null;
		if (!$this->validDataTablesRequest(array('0', 'asset', 'rutin', 'non rutin')) || !$this->paramCode($tanda)) {
			return array('reason' => 'invalid_input');
		}
		return array('row_count' => (int)$this->Metode_pembelian_model->get_data_json_app_non_po());
	}

	/** POST menyimpan perubahan atau approval pengajuan non PO (izin Manage); tanpa POST menampilkan halaman (izin View). */
	public function app_non_po()
	{
		if ($this->input->post()) {
			$this->auditedModelWrite(__FUNCTION__, 'Simpan pengajuan non PO', $this->managePermission, 'app_non_po_save');
		} else {
			$segment = $this->uri->segment(3);
			$this->auditedPage(__FUNCTION__, 'halaman pengajuan non PO', 'renderModelPage', array('app_non_po'), $this->paramCode($segment) ? $segment : null);
		}
	}

	public function get_add_non_po()
	{
		$this->auditedPage(__FUNCTION__, 'baris non PO', 'renderModelPage', array('get_add_non_po'), null, array('ajax' => true));
	}

	/** POST menyimpan expense report non PO (izin Manage); tanpa POST menampilkan halaman (izin View). */
	public function expense_non_po()
	{
		if ($this->input->post()) {
			$this->auditedModelWrite(__FUNCTION__, 'Simpan expense report non PO', $this->managePermission, 'runExpenseNonPo', true);
		} else {
			$segment = $this->uri->segment(3);
			$this->auditedPage(__FUNCTION__, 'halaman expense non PO', 'renderExpenseNonPo', array(), $this->paramCode($segment) ? $segment : null);
		}
	}

	private function runExpenseNonPo()
	{
		$data = $this->postData();
		$ok = array('pesan' => 'Process data success. Thanks ...', 'status' => 1);
		$bad = array('pesan' => 'Process data failed. Please try again later ...', 'status' => 0);
		$code_plan = isset($data['id']) ? $data['id'] : '';
		$detail = isset($data['detail']) ? $data['detail'] : null;
		$valid = $this->paramCode($code_plan) && is_array($detail) && !empty($detail) && count($detail) <= 1000;
		$num = array();
		foreach (array('biaya_lain', 'selisih', 'total_real') as $key) {
			$num[$key] = $this->cleanDecimal(isset($data[$key]) ? $data[$key] : '');
			if ($num[$key] === null) $valid = false;
		}
		$coa_lain = $this->textField($data, 'coa_lain', 100);
		$coa_bank = $this->textField($data, 'coa_bank', 100);
		$ket_lain = $this->textField($data, 'keterangan_lain', 500);
		if ($coa_lain === null || $coa_bank === null || $ket_lain === null) $valid = false;
		$ids = array();
		if ($valid) {
			foreach ($detail as $valx) {
				if (!is_array($valx) || !isset($valx['id']) || !$this->paramDigits($valx['id'], 12) || $this->textField($valx, 'keterangan_real', 500) === null
					|| $this->cleanDecimal(isset($valx['price_unit_real']) ? $valx['price_unit_real'] : '') === null || $this->cleanDecimal(isset($valx['total_harga_real']) ? $valx['total_harga_real'] : '') === null) { $valid = false; break; }
				$ids[(string)$valx['id']] = (string)$valx['id'];
			}
		}
		if (!$valid) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		$header = $this->db->query("SELECT app_status FROM tran_non_po_header WHERE no_non_po=? LIMIT 1", array($code_plan))->row_array();
		if (empty($header)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		// Expense report hanya untuk pengajuan yang sudah disetujui (app_status Y), sama dengan tombol di daftar.
		if ($header['app_status'] != 'Y') {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}
		$own = $this->db->select('id')->from('tran_non_po_detail')->where('no_non_po', $code_plan)->where_in('id', array_values($ids))->get()->result_array();
		if (count($own) !== count($ids)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}

		$username = $this->session->userdata['ORI_User']['username'];
		$dateTime = date('Y-m-d H:i:s');
		$ArrDetail = array();
		foreach ($detail as $val => $valx) {
			$ArrDetail[$val]['id'] 				= $valx['id'];
			$ArrDetail[$val]['price_pay_unit'] 	= $this->cleanDecimal($valx['price_unit_real']);
			$ArrDetail[$val]['price_pay_total'] = $this->cleanDecimal($valx['total_harga_real']);
			$ArrDetail[$val]['keterangan_real'] = strtolower((string)$valx['keterangan_real']);
		}
		$ArrHeader		= array(
			'coa_lain' 	=> $coa_lain,
			'coa_bank' 	=> $coa_bank,
			'biaya_lain' 	=> $num['biaya_lain'],
			'keterangan_lain' 	=> strtolower($ket_lain),
			'nilai_selisih' 	=> $num['selisih'],
			'nilai_real' 	=> $num['total_real'],
			'expense_by'	=> $username,
			'expense_date'	=> $dateTime
		);

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$this->db->where(array('no_non_po' => $code_plan));
		if ($this->db->update('tran_non_po_header', $ArrHeader) === false || $this->db->update_batch('tran_non_po_detail', $ArrDetail, 'id') === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$reason = $this->finishWrite();
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}
		history('Expense report po non rutin ' . $code_plan);
		echo json_encode($ok);
		return array('id' => (string)$code_plan, 'row_count' => count($ArrDetail));
	}

	private function renderExpenseNonPo()
	{
		$id 		= $this->uri->segment(3);
		$approve 	= $this->uri->segment(4);
		$non_po 	= $this->uri->segment(5);
		if (!$this->paramCode($id) || !in_array($approve, array(null, '', 'view', 'approve'), true) || !($non_po === null || $non_po === '' || $this->paramCode($non_po))) {
			return array('reason' => 'invalid_input');
		}
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . '/approval_non_po';
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			return array('reason' => 'access_denied');
		}
		$header 	= $this->db->query("SELECT * FROM tran_non_po_header WHERE no_non_po=?", array($id))->result();
		if (empty($header)) {
			return array('reason' => 'not_found');
		}

		$data_Group	= $this->master_model->getArray('groups', array(), 'id', 'name');
		$detail 	= $this->db->query("SELECT * FROM tran_non_po_detail WHERE no_non_po=?", array($id))->result_array();
		$datacoa 	= $this->db->query("SELECT * FROM coa_category WHERE tipe='NONRUTIN' ")->result_array();
		$satuan		= $this->db->get_where('raw_pieces', array('delete' => 'N'))->result_array();
		$tanda 		= 'Edit';
		if (!empty($approve)) {
			$tanda 		= ($approve == 'view') ? 'View' : 'Approve';
		}
		$datcoa	= $this->All_model->GetCoaCombo();
		$data = array(
			'title'				=> $tanda . ' Non PO',
			'action'		=> strtolower($tanda),
			'akses_menu'	=> $Arr_Akses,
			'header'		=> $header,
			'detail'		=> $detail,
			'datacoa'		=> $datacoa,
			'datcoa'		=> $datcoa,
			'satuan'		=> $satuan,
			'approve'		=> $approve,
			'non_po'		=> $non_po,
			'id'			=> $id
		);

		$this->load->view('Metode_pembelian/expense_non_po', $data);
		return array('row_count' => count($detail));
	}

	// APPROVAL PO
	//Approval PO
	public function approval_po($id = null)
	{
		$segment = $this->uri->segment(3);
		$this->auditedPage(__FUNCTION__, 'halaman approval PO', 'renderApprovalPo', array(), $this->paramCode($segment) ? $segment : null);
	}

	private function renderApprovalPo()
	{
		$id = $this->uri->segment(3);
		// Tahap approval: kosong (daftar kosong, perilaku lama), 1, atau 2.
		if (!($id === null || $id === '' || $id === '1' || $id === '2')) {
			return array('reason' => 'invalid_input');
		}
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . "/approval_po/" . $id;
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			return array('reason' => 'access_denied');
		}

		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$data = array(
			'title'			=> 'Metode_pembelian Non-Material & Jasa >> PO >> Approval PO',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'akses_menu'	=> $Arr_Akses,
			'id'			=> $id
		);
		history('View approval po rutin ' . $id);
		$this->load->view('Metode_pembelian/approval_po', $data);
		return array();
	}

	public function server_side_purchase_order_approve()
	{
		$this->auditedPage(__FUNCTION__, 'daftar approval PO', 'renderServerSidePoApprove', array(), null, array('ajax' => true));
	}

	private function renderServerSidePoApprove()
	{
		$id = isset($_REQUEST['id']) ? $_REQUEST['id'] : null;
		if (!$this->validDataTablesRequest(null) || !($id === '' || $id === '1' || $id === '2')) {
			return array('reason' => 'invalid_input');
		}
		return array('row_count' => (int)$this->Metode_pembelian_model->get_data_json_purchase_order_approve());
	}

	/** POST menyetujui/menolak PO (izin Manage); tanpa POST menampilkan modal (izin View). */
	public function modal_approval_po()
	{
		if ($this->input->post()) {
			$this->auditedModelWrite(__FUNCTION__, 'Approval PO', $this->managePermission, 'runModalApprovalPo', true);
		} else {
			$segment = $this->uri->segment(3);
			$this->auditedPage(__FUNCTION__, 'modal approval PO', 'renderModalApprovalPo', array(), $this->paramCode($segment) ? $segment : null, array('ajax' => true));
		}
	}

	/** PO harus ada, belum dihapus, dan menunggu approval pada tahap itu (kondisi yang menampilkan tombol di daftar approval). */
	private function poApprovalState($no_po, $id)
	{
		$po = $this->db->query("select no_po, status1, status2, total_price, deleted from tran_po_header where no_po=? LIMIT 1", array($no_po))->row_array();
		if (empty($po)) {
			return array(null, 'not_found');
		}
		$pending = ($id === '1') ? $po['status1'] : $po['status2'];
		$inScope = ($id === '1') || ($po['total_price'] * 14000) > 50000000;
		if ($po['deleted'] != 'N' || $pending != 'N' || !$inScope) {
			return array($po, 'locked');
		}
		return array($po, null);
	}

	private function runModalApprovalPo()
	{
		$data = $this->postData();
		$id = isset($data['id']) ? $data['id'] : '';
		$no_po = isset($data['no_po']) ? $data['no_po'] : '';
		$status = isset($data['status']) ? $data['status'] : '';
		$reason = $this->textField($data, 'approve_reason', 1000);
		$bad = array('pesan' => 'Process data failed. Please try again later ...', 'status' => 0, 'id' => ($id === '1' || $id === '2') ? $id : '');
		if (!in_array($id, array('1', '2'), true) || !$this->paramCode($no_po) || !in_array($status, array('Y', 'N'), true) || $reason === null || ($status === 'N' && trim($reason) === '')) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		list($po, $why) = $this->poApprovalState($no_po, $id);
		if ($why !== null) {
			echo json_encode($bad);
			return array('reason' => $why);
		}

		$Username 		= $this->session->userdata['ORI_User']['username'];
		$dateTime		= date('Y-m-d H:i:s');
		// Perilaku lama dipertahankan: satu keputusan mengisi approval tahap 1 dan tahap 2 sekaligus.
		$ArrUpdate = [
			'status1' => $status,
			'reason1' => $reason,
			'approval1_by' => $Username,
			'approval1_date' => $dateTime,
			'status2' => $status,
			'reason2' => $reason,
			'approval2_by' => $Username,
			'approval2_date' => $dateTime
		];

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		$this->db->where('no_po', $no_po);
		if ($this->db->update('tran_po_header', $ArrUpdate) === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$why = $this->finishWrite();
		if ($why !== null) {
			echo json_encode($bad);
			return array('reason' => $why);
		}
		history('Approval ' . $id . ' / ' . $no_po . ' / ' . $status);
		echo json_encode(array('pesan' => 'Process data success. Thanks ...', 'status' => 1, 'id' => $id));
		return array('id' => (string)$no_po, 'row_count' => 1);
	}

	private function renderModalApprovalPo()
	{
		$no_po 	= $this->uri->segment(3);
		$id 	= $this->uri->segment(4);
		if (!$this->paramCode($no_po) || !in_array($id, array('1', '2'), true)) {
			return array('reason' => 'invalid_input');
		}

		$result	= $this->db
			->select('a.*, b.nm_supplier, b.total_price AS total_price2, b.net_plus_tax, b.delivery_cost, b.net_price AS net_price2, b.tax, b.total_po, b.discount, b.tgl_dibutuhkan AS tgl_butuh')
			->from('tran_po_detail a')
			->join('tran_po_header b', 'ON a.no_po=b.no_po', 'left')
			->where('a.no_po', $no_po)
			->get()
			->result_array();
		if (empty($result)) {
			return array('reason' => 'not_found');
		}

		$data = array(
			'result' 	=> $result,
			'id' 		=> $id,
			'no_po' 	=> $no_po,
			'nilai_po'	=> $result[0]['total_price2']
		);

		$this->load->view('Metode_pembelian/modal_approval_po', $data);
		return array('row_count' => count($result));
	}

	//REPEAT PO
	public function repeat_po()
	{
		$this->auditedPage(__FUNCTION__, 'halaman repeat PO', 'renderRepeatPo');
	}

	private function renderRepeatPo()
	{
		$controller			= ucfirst(strtolower($this->uri->segment(1)) . '/' . strtolower($this->uri->segment(2)));
		$Arr_Akses			= getAcccesmenu($controller);
		if ($Arr_Akses['read'] != '1') {
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			return array('reason' => 'access_denied');
		}

		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$data = array(
			'title'			=> 'Metode_pembelian Non-Material & Jasa >> PO >> Repeat PO',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'akses_menu'	=> $Arr_Akses
		);
		history('View data repeat po non-material');
		$this->load->view('Metode_pembelian/repeat_po', $data);
		return array();
	}

	public function server_side_repeat_po()
	{
		$this->auditedPage(__FUNCTION__, 'daftar repeat PO', 'renderServerSideRepeatPo', array(), null, array('ajax' => true));
	}

	private function renderServerSideRepeatPo()
	{
		if (!$this->validDataTablesRequest(null)) {
			return array('reason' => 'invalid_input');
		}
		$controller			= ucfirst(strtolower($this->uri->segment(1))) . "/repeat_po";
		$Arr_Akses			= getAcccesmenu($controller);

		$requestData	= $_REQUEST;
		$fetch			= $this->repeatPoQuery(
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

			$list_supplier		= $this->db->query("SELECT nm_supplier FROM tran_po_header WHERE no_po=?", array($row['no_po']))->result_array();
			$arr_sup = array();
			foreach ($list_supplier as $val => $valx) {
				$arr_sup[$val] = $this->escHtml($valx['nm_supplier']);
			}
			$dt_sup	= implode("<br>", $arr_sup);

			if ($row['status'] != 'DELETED') {
				$list_material	= $this->db->query("SELECT nm_barang, qty_purchase, price_ref, price_ref_sup, net_price FROM tran_po_detail WHERE no_po=? AND deleted='N' GROUP BY id_barang", array($row['no_po']))->result_array();
			} else {
				$list_material		= $this->db->query("SELECT nm_barang, qty_purchase, price_ref, price_ref_sup, net_price FROM tran_po_detail WHERE no_po=? GROUP BY id_barang", array($row['no_po']))->result_array();
			}
			$arr_mat = array();
			foreach ($list_material as $val => $valx) {
				$arr_mat[$val] = $this->escHtml(strtoupper($valx['nm_barang']));
			}
			$dt_mat	= implode("<br>", $arr_mat);

			$arr_qty = array();
			foreach ($list_material as $val => $valx) {
				$arr_qty[$val] = number_format($valx['qty_purchase']);
			}
			$dt_qty	= implode("<br>", $arr_qty);

			$no_po_attr = $this->escHtml($row['no_po']);
			$nestedData 	= array();
			$nestedData[]	= "<div align='center'>" . $nomor . "</div>";
			$nestedData[]	= "<div align='center'>" . $no_po_attr . "</div>";
			if ($row['category'] == 'asset') {
				$warna = '#a9179e';
			} elseif ($row['category'] == 'rutin') {
				$warna = '#a19012';
			} else {
				$warna = '#1bb885';
			}
			$category = $row['category'];
			if ($category == 'rutin') {
				$category = 'stok';
			}

			if ($category == 'non rutin') {
				$category = 'departemen';
			}
			$nestedData[]	= "<div align='left'><span class='badge' style='background-color: " . $warna . ";'>" . $this->escHtml(strtoupper($category)) . "</span></div>";
			$nestedData[]	= "<div align='left'>" . $dt_sup . "</div>";
			$nestedData[]	= "<div align='left'>" . $dt_mat . "</div>";
			$nestedData[]	= "<div align='right'>" . $dt_qty . "</div>";
			$nestedData[]	= "<div align='right'>" . number_format($row['total_price'], 2) . "</div>";
			$nestedData[]	= "<div align='left'>" . $this->escHtml(get_name('users', 'nm_lengkap', 'username', $row['created_by'])) . "</div>";
			$nestedData[]	= "<div align='center'>" . date('d-M-Y', strtotime($row['created_date'])) . "</div>";
			if ($row['status'] == 'COMPLETE') {
				$warna = 'bg-green';
				$status = $row['status'];
			} else if ($row['status'] == 'WAITING IN') {
				$warna = 'bg-blue';
				$status = $row['status'];
			} else if ($row['status'] == 'IN PARSIAL') {
				$warna = 'bg-purple';
				$status = $row['status'];
			} else {
				$warna = 'bg-red';
				$status = $row['status'];
			}

			$span_bg = "<span class='badge " . $warna . "'>" . $this->escHtml($status) . "</span>";

			if (($row['status1'] == 'N' or $row['status2'] == 'N') and $row['deleted'] == 'N' and $row['status'] == 'WAITING IN') {
				if ($row['status1'] == 'N') {
					$warna = 'bg-yellow';
					$status = 'Waiting Approval';
				} else {
					$warna = 'bg-green';
					$status = 'Approved 1';
				}
				$span_bg = "<span class='badge " . $warna . "'>" . $status . "</span>";
			}

			$nestedData[]	= "<div align='left'>" . $span_bg . "</div>";
			$edit_print = "";
			$edit_po = "";
			$print_po = "";
			$delete_po = "";
			if ($row['status'] == 'WAITING IN' and $row['status1'] == 'Y' and $row['status2'] == 'Y') {
				$edit_print	= "&nbsp;<button type='button' class='btn btn-sm btn-warning edit_po' title='Edit Print PO' data-no_po='" . $no_po_attr . "'><i class='fa fa-pencil'></i></button>";
				$print_po	= "&nbsp;<a href='" . base_url('purchase/print_po/' . rawurlencode($row['no_po'])) . "' target='_blank' class='btn btn-sm btn-info' title='Print PO' data-role='qtip'><i class='fa fa-print'></i></a>";
			}
			if ($row['status'] == 'WAITING IN' and $row['status1'] == 'N' and $row['status2'] == 'N') {
				$edit_po	= "&nbsp;<button type='button' class='btn btn-sm btn-success edit_po_qty' title='Edit PO' data-no_po='" . $no_po_attr . "'><i class='fa fa-edit'></i></button>";
			}

			$nestedData[]	= "	<div align='left'>
                                    <button type='button' class='btn btn-sm btn-primary detailMat' title='Detail PO' data-no_po='" . $no_po_attr . "'><i class='fa fa-eye'></i></button>
									" . $edit_po . "
									" . $edit_print . "
									" . $print_po . "
									" . $delete_po . "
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
		return array('row_count' => count($data));
	}

	/**
	 * Pembantu internal daftar repeat PO. Dulu method publik ber-parameter sehingga dapat dipanggil lewat URL dengan nilai mentah
	 * yang disambung ke SQL; kini hanya rute yang menolak permintaan (404) dan dicatat. Daftar dibangun oleh repeatPoQuery().
	 */
	public function query_data_json_repeat_po()
	{
		$this->auditedPage(__FUNCTION__, 'query repeat PO', 'renderQueryRepeatPoRejected', array(), null, array('ajax' => true));
	}

	private function renderQueryRepeatPoRejected()
	{
		return array('reason' => 'not_found');
	}

	private function repeatPoQuery($like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL)
	{

		$sql = "
			SELECT
				(@row:=@row+1) AS nomor,
				a.*
			FROM
				tran_po_header a,
				(SELECT @row:=0) r
			WHERE 1=1 AND a.repeat_po IS NOT NULL
			AND (
				a.no_po LIKE '%" . $this->db->escape_like_str($like_value) . "%'
				OR a.nm_supplier LIKE '%" . $this->db->escape_like_str($like_value) . "%'
	        )
		";

		$data['totalData'] = $this->db->query($sql)->num_rows();
		$data['totalFiltered'] = $this->db->query($sql)->num_rows();
		$columns_order_by = array(
			0 => 'nomor',
			1 => 'no_po',
			2 => 'nm_supplier'
		);

		// Kolom/arah urut di-whitelist dan LIMIT di-cast (sebelumnya disambung mentah ke SQL).
		$order_column = isset($columns_order_by[$column_order]) ? $columns_order_by[$column_order] : 'no_po';
		$order_dir = (strtolower((string)$column_dir) === 'asc') ? 'ASC' : 'DESC';
		$sql .= " ORDER BY a.updated_date DESC, " . $order_column . " " . $order_dir . " ";
		$sql .= " LIMIT " . (int)$limit_start . " ," . (int)$limit_length . " ";

		$data['query'] = $this->db->query($sql);
		return $data;
	}

	private function escHtml($value)
	{
		return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
	}

	/** Membuat PO baru dari PO sumber repeat (izin Add). */
	public function repeat_po_process()
	{
		$this->auditedModelWrite(__FUNCTION__, 'Repeat PO', $this->addPermission, 'runRepeatPoProcess', true);
	}

	private function runRepeatPoProcess()
	{
		$data			= $this->postData();
		$ok				= array('pesan' => 'Process data success. Thanks ...', 'status' => 1);
		$bad			= array('pesan' => 'Process data failed. Please try again later ...', 'status' => 0);
		$po_repeat 		= isset($data['no_po']) ? $data['no_po'] : '';
		if (!$this->paramCode($po_repeat)) {
			echo json_encode($bad);
			return array('reason' => 'invalid_input');
		}
		$getHeader = $this->db->get_where('tran_po_header', array('no_po' => $po_repeat))->result();
		if (empty($getHeader)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}
		// Tombol Repeat PO hanya untuk PO induk (bukan hasil repeat) yang masa berlaku repeat-nya belum lewat.
		$src = $getHeader[0];
		if ($src->status == 'DELETED' || !empty($src->repeat_po) || empty($src->valid_date) || $src->valid_date < date('Y-m-d')) {
			echo json_encode($bad);
			return array('reason' => 'locked');
		}
		$getDetail = $this->db->get_where('tran_po_detail', array('no_po' => $po_repeat, 'deleted' => 'N'))->result_array();
		if (empty($getDetail)) {
			echo json_encode($bad);
			return array('reason' => 'not_found');
		}

		$Username 		= $this->session->userdata['ORI_User']['username'];
		$dateTime		= date('Y-m-d H:i:s');

		$Ym = date('ym');
		//pengurutan kode
		$srcMtr			= "SELECT MAX(no_po) as maxP FROM tran_po_header WHERE no_po LIKE 'POX" . $Ym . "%' ";
		$resultMtr		= $this->db->query($srcMtr)->result_array();
		$angkaUrut2		= $resultMtr[0]['maxP'];
		$urutan2		= (int)substr($angkaUrut2, 7, 4);
		$urutan2++;
		$urut2			= sprintf('%04s', $urutan2);
		$no_po			= "POX" . $Ym . $urut2;

		$ArrHeader['no_po'] 			= $no_po;
		$ArrHeader['id_supplier'] 		= $getHeader[0]->id_supplier;
		$ArrHeader['category'] 			= $getHeader[0]->category;
		$ArrHeader['nm_supplier'] 		= $getHeader[0]->nm_supplier;
		$ArrHeader['total_material'] 	= $getHeader[0]->total_material;
		$ArrHeader['total_price'] 		= $getHeader[0]->total_price;
		$ArrHeader['tax'] 				= $getHeader[0]->tax;
		$ArrHeader['total_po'] 			= $getHeader[0]->total_po;
		$ArrHeader['discount'] 			= $getHeader[0]->discount;
		$ArrHeader['net_price'] 		= $getHeader[0]->net_price;
		$ArrHeader['net_plus_tax'] 		= $getHeader[0]->net_plus_tax;
		$ArrHeader['delivery_cost'] 	= $getHeader[0]->delivery_cost;
		$ArrHeader['tgl_dibutuhkan'] 	= $getHeader[0]->tgl_dibutuhkan;
		$ArrHeader['mata_uang'] 		= $getHeader[0]->mata_uang;
		$ArrHeader['repeat_po'] 		= $po_repeat;
		$ArrHeader['npwp'] 				= '01.081.598.3-431.000';
		$ArrHeader['phone'] 			= '021-8972193';
		$ArrHeader['created_by'] 		= $Username;
		$ArrHeader['created_date'] 		= $dateTime;
		$ArrHeader['updated_by'] 		= $Username;
		$ArrHeader['updated_date'] 		= $dateTime;

		$ArrDetail = [];
		foreach ($getDetail as $key => $value) {
			$ArrDetail[$key]['no_po'] 			= $no_po;
			$ArrDetail[$key]['id_header'] 		= $value['id'];
			$ArrDetail[$key]['id_barang'] 		= $value['id_barang'];
			$ArrDetail[$key]['nm_barang'] 		= $value['nm_barang'];
			$ArrDetail[$key]['qty_purchase'] 	= $value['qty_purchase'];
			$ArrDetail[$key]['price_ref'] 		= $value['price_ref'];
			$ArrDetail[$key]['price_ref_sup'] 	= $value['price_ref_sup'];
			$ArrDetail[$key]['moq'] 			= $value['moq'];
			$ArrDetail[$key]['satuan'] 			= $value['satuan'];
			$ArrDetail[$key]['tgl_dibutuhkan'] 	= $value['tgl_dibutuhkan'];
			$ArrDetail[$key]['lead_time'] 		= $value['lead_time'];
			$ArrDetail[$key]['net_price'] 		= $value['net_price'];
			$ArrDetail[$key]['total_price'] 	= $value['total_price'];
			$ArrDetail[$key]['created_by'] 		= $Username;
			$ArrDetail[$key]['created_date'] 	= $dateTime;
		}

		if ($this->db->trans_begin() === false) {
			echo json_encode($bad);
			return array('reason' => 'begin_failed');
		}
		if ($this->db->insert('tran_po_header', $ArrHeader) === false || $this->db->insert_batch('tran_po_detail', $ArrDetail) === false) {
			$this->db->trans_rollback();
			echo json_encode($bad);
			return array('reason' => 'write_failed');
		}
		$reason = $this->finishWrite();
		if ($reason !== null) {
			echo json_encode($bad);
			return array('reason' => $reason);
		}
		history('Repeat PO Non-material ' . $po_repeat . ', new po number ' . $no_po);
		echo json_encode($ok);
		return array('id' => (string)$no_po, 'row_count' => count($ArrDetail));
	}

	public function view_tracking_pr()
	{
		$this->auditedPage(__FUNCTION__, 'riwayat tracking PR', 'renderViewTrackingPr', array(), null, array('ajax' => true));
	}

	private function renderViewTrackingPr()
	{
		$no_pr = $this->input->post('no_pr');
		if (empty($no_pr) || !$this->paramCode($no_pr)) {
			// Kontrak lama: JSON status 0 (HTTP 200); sudah dijawab di sini, sehingga auditedPage tidak menulis respons lagi.
			echo json_encode(['status' => 0, 'html' => '<div class="alert alert-danger">No PR provided</div>']);
			return array('reason' => 'invalid_input', 'handled' => true);
		}

		$this->db->select('*');
		$this->db->from('tr_tracking_pembelian');
		$this->db->where('no_pr', $no_pr);
		$this->db->order_by('created_at', 'ASC');
		$history = $this->db->get()->result_array();

		$html = '<div class="timeline">';
		if(!empty($history)) {
			foreach($history as $h) {
				$html .= '<div class="timeline-item" style="border-left: 2px solid #ccc; padding-left: 15px; margin-bottom: 15px; position: relative;">';
				$html .= '<div class="timeline-badge" style="width: 12px; height: 12px; border-radius: 50%; background: #007bff; position: absolute; left: -7px; top: 0;"></div>';
				$html .= '<div class="timeline-panel">';
				$html .= '<div class="timeline-heading">';
				$html .= '<h4 class="timeline-title" style="margin-top:0;">'.$this->escHtml(strtoupper($h['tipe_dokumen'])).' - '.$this->escHtml($h['aksi']).'</h4>';
				$html .= '<p><small class="text-muted"><i class="fa fa-calendar"></i> '.date('d-M-Y H:i:s', strtotime($h['created_at'])).' by '.$this->escHtml($h['created_by']).'</small></p>';
				$html .= '</div>';
				$html .= '<div class="timeline-body">';
				$html .= '<p style="margin-bottom:5px;"><b>No Dokumen:</b> '.$this->escHtml($h['no_dokumen']).'</p>';
				if(!empty($h['keterangan'])) {
					$html .= '<p>'.$this->escHtml($h['keterangan']).'</p>';
				}
				$html .= '</div>';
				$html .= '</div>';
				$html .= '</div>';
			}
		} else {
			$html .= '<div class="alert alert-warning">Belum ada riwayat proses (history) untuk PR ini.</div>';
		}
		$html .= '</div>';

		echo json_encode(['status' => 1, 'html' => $html]);
		return array('row_count' => count($history));
	}
}
