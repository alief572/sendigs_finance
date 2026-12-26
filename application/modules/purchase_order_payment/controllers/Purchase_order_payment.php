<?php

if (!defined('BASEPATH')) {
	exit('No direct script access allowed');
}

require_once 'vendor/autoload.php';

/*
 * @author Syamsudin
 * @copyright Copyright (c) 2022, Syamsudin
 *
 * This is controller for Purchase Order Payment
 */

use Mpdf\Mpdf;

require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_post.php';

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Purchase_order_payment extends Admin_Controller
{
	use Document_activity_hook;

	//Permission
	protected $viewPermission 	= 'Purchase_Order.View';
	protected $addPermission  	= 'Purchase_Order.Add';
	protected $managePermission = 'Purchase_Order.Manage';
	protected $deletePermission = 'Purchase_Order.Delete';

	protected $dbhris;
	protected $consultant;
	protected $gl;

	public function __construct()
	{
		parent::__construct();
		$this->load->library(array('upload', 'Image_lib'));
		$this->load->model(array(
			'Purchase_order_payment/Pr_model',
			'Purchase_order_payment/Jurnal_model',
			'Purchase_order_payment/Purchase_order_payment_model'
		));
		$this->template->title('Receive Invoice');
		$this->template->page_icon('fa fa-building-o');

		date_default_timezone_set('Asia/Bangkok');

		$this->dbhris = $this->load->database('hris', true);
		$this->consultant = $this->load->database('consultant', true);
		$this->gl = $this->load->database('accounting', true);
	}
	private function beginAudit($method)
	{
		if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
		if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'begin')) {
			$started = $this->module_audit_recorder->begin('purchase_order_payment', $method, array('data' => array()), array('id', 'reason', 'outcome'));
			if ($started) $this->startActivity('purchase_order_payment', $method);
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

	/**
	 * Endpoint baca: izin View, isi dijalankan di method render*, hasil dicatat satu kali.
	 * Render yang mengembalikan 'reason' ditolak: 'invalid_input' = 400, lainnya 404 (AJAX: tanpa body).
	 */
	private function auditedPage($method, $label, $render, $args = array(), $ajax = true)
	{
		$this->beginAudit($method);
		if (!has_permission($this->viewPermission)) $this->completeAudit('Akses purchase_order_payment ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
		$this->auth->restrict($this->viewPermission);
		try {
			$meta = call_user_func_array(array($this, $render), $args);
		} catch (Throwable $e) {
			$this->completeAudit('Membuka ' . $label . ' gagal', 0, array('reason' => ($e instanceof Error) ? 'exception' : 'query_failed', 'outcome' => 'failed'));
			throw $e;
		}
		$data = array('outcome' => 'rendered');
		if (isset($meta['id']) && $this->validId($meta['id'])) $data['id'] = (string)$meta['id'];
		if (isset($meta['reason'])) {
			$data['outcome'] = 'rejected';
			$data['reason'] = $meta['reason'];
			$this->completeAudit('Membuka ' . $label . ' ditolak', 0, $data);
			$code = ($meta['reason'] === 'invalid_input') ? 400 : 404;
			if ($ajax) {
				$this->output->set_status_header($code);
				return;
			}
			show_error($code === 400 ? 'Permintaan tidak valid.' : 'Data tidak ditemukan.', $code);
			return;
		}
		$this->completeAudit('Membuka ' . $label, 1, $data);
	}

	/** Penulis: default izin Manage (pilihan incoming milik user sendiri); sukses dicatat setelah commit. */
	private function auditedWrite($method, $label, $run, $permission = null)
	{
		if ($permission === null) $permission = $this->managePermission;
		$this->beginAudit($method);
		if (!has_permission($permission)) $this->completeAudit('Akses purchase_order_payment ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
		$this->auth->restrict($permission);
		try {
			$result = $this->$run();
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			$this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
			throw $e;
		}
		$data = array();
		if (isset($result['id']) && $this->validId($result['id'])) $data['id'] = (string)$result['id'];
		if (!empty($result['reason'])) {
			$rejected = in_array($result['reason'], array('invalid_input', 'not_found'), true);
			$data['reason'] = $result['reason'];
			$data['outcome'] = $rejected ? 'rejected' : 'failed';
			$this->completeAudit($label . ($rejected ? ' ditolak' : ' gagal'), 0, $data);
			return;
		}
		$data['outcome'] = 'success';
		$this->completeAudit($label, 1, $data);
	}

	/** Menjalankan penulisan dalam satu transaksi terperiksa. Mengembalikan null atau kode kegagalan. */
	private function transact($write)
	{
		if (!$this->db->trans_begin()) return 'begin_failed';
		if (!$write() || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			return 'write_failed';
		}
		if (!$this->db->trans_commit()) {
			$this->db->trans_rollback();
			return 'commit_failed';
		}
		return null;
	}

	private function respondStatus($reason, $id)
	{
		echo json_encode(['status' => $reason === null ? 1 : 0]);
		return array('reason' => $reason, 'id' => $id);
	}

	private function rejectWrite($reason)
	{
		$this->output->set_status_header($reason === 'not_found' ? 404 : 400);
		echo json_encode(['status' => 0]);
		return array('reason' => $reason);
	}

	private function e($value)
	{
		return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
	}

	/** Nilai dari URL/POST: tanpa kutip/backslash karena beberapa query lama menggabungkannya ke SQL. */
	private function validId($value)
	{
		return is_scalar($value) && strlen((string)$value) <= 64 && preg_match('/^[^\'"\\\\]+$/', (string)$value) === 1;
	}

	public function index()
	{
		$this->auditedPage(__FUNCTION__, 'halaman receive invoice', 'renderIndex', array(), false);
	}

	private function renderIndex()
	{
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-users');

		$this->db->select('a.*, b.nm_lengkap');
		$this->db->from('tr_purchase_order a');
		$this->db->join('users b', 'b.id_user = a.created_by', 'left');
		$this->db->where('a.status', '2');
		$this->db->where('a.alur_versi !=', 2);
		$get_list_po = $this->db->get()->result_array();

		$this->template->set('list_po', $get_list_po);
		$this->template->title('Receive Invoice');
		$this->template->render('index_incoming');
	}

	public function checkbx()
	{
		$this->auditedPage(__FUNCTION__, 'daftar tagihan PO', 'renderCheckbx', array());
	}

	private function renderCheckbx()
	{
		$post = $this->input->post();
		if (!isset($post['checkbx']) || !$this->validId($post['checkbx'])) return array('reason' => 'invalid_input');

		if ($post['checkbx'] == 'dp') {
			$this->db->select('a.*, b.nm_lengkap, c.nama as nm_supplier, d.id as id_invoice, IF(SUM(d.persen_dp) IS NULL, 0, SUM(d.persen_dp)) as ttl_persen_dp, e.id as id_top, e.progress, e.nilai as nilai_top, e.keterangan as keterangan_top');
			$this->db->from('tr_purchase_order a');
			$this->db->join('users b', 'b.id_user = a.created_by', 'left');
			$this->db->join('new_supplier c', 'c.kode_supplier = a.id_suplier', 'left');
			$this->db->join('tr_top_po e', 'e.no_po = a.no_po');
			$this->db->join('tr_invoice_po d', 'd.no_po = a.no_surat AND d.id_top = e.id', 'left');
			$this->db->where('e.group_top', 75);
			$this->db->where('a.status', '2');
			$this->db->where('a.alur_versi !=', 2);
			$this->db->group_by('e.id');
			$this->db->order_by('a.created_on', 'desc');
			$get_list_po = $this->db->get()->result_array();



			$get_supplier = $this->db->get('new_supplier')->result();

			$this->template->set('list_po', $get_list_po);
			$this->template->set('list_supplier', $get_supplier);
			$this->template->render('list_dp');
		} else if ($post['checkbx'] == 'pro') {
			$this->db->select('a.*, b.nm_lengkap, c.nama as nm_supplier, d.id as id_invoice, IF(SUM(d.persen_dp) IS NULL, 0, SUM(d.persen_dp)) as ttl_persen_dp, e.id as id_top, e.progress, e.nilai as nilai_top, e.keterangan as keterangan_top');
			$this->db->from('tr_purchase_order a');
			$this->db->join('users b', 'b.id_user = a.created_by', 'left');
			$this->db->join('new_supplier c', 'c.kode_supplier = a.id_suplier', 'left');
			$this->db->join('tr_top_po e', 'e.no_po = a.no_po');
			$this->db->join('tr_invoice_po d', 'd.no_po = a.no_surat AND d.id_top = e.id', 'left');
			$this->db->where('e.group_top', 76);
			$this->db->where('a.status', '2');
			$this->db->where('a.alur_versi !=', 2);
			$this->db->group_by('e.id');
			$this->db->order_by('a.created_on', 'desc');
			$get_list_po = $this->db->get()->result_array();

			$get_supplier = $this->db->get('new_supplier')->result();

			$this->template->set('list_po', $get_list_po);
			$this->template->set('list_supplier', $get_supplier);
			$this->template->render('list_pro');
		} else if ($post['checkbx'] == 'ret') {
			$this->db->select('a.*, b.nm_lengkap, c.nama as nm_supplier, d.id as id_invoice , IF(SUM(d.persen_dp) IS NULL, 0, SUM(d.persen_dp)) as ttl_persen_dp, e.id as id_top, e.progress, e.nilai as nilai_top, e.keterangan as keterangan_top');
			$this->db->from('tr_purchase_order a');
			$this->db->join('users b', 'b.id_user = a.created_by', 'left');
			$this->db->join('new_supplier c', 'c.kode_supplier = a.id_suplier', 'left');
			$this->db->join('tr_top_po e', 'e.no_po = a.no_po');
			$this->db->join('tr_invoice_po d', 'd.no_po = a.no_surat AND d.id_top = e.id', 'left');
			$this->db->where('e.group_top', 98);
			$this->db->where('a.status', '2');
			$this->db->where('a.alur_versi !=', 2);
			$this->db->group_by('e.id');
			$this->db->order_by('a.created_on', 'desc');
			$get_list_po = $this->db->get()->result_array();

			$get_supplier = $this->db->get('new_supplier')->result();

			$this->template->set('list_po', $get_list_po);
			$this->template->set('list_supplier', $get_supplier);
			$this->template->render('list_ret');
		} else {
			$this->db->select('a.*');
			$this->db->from('tr_invoice_po a');
			$this->db->like('a.no_po', 'TR');
			$this->db->order_by('a.created_date', 'desc');
			$get_list_inc = $this->db->get()->result_array();
			// print_r($this->db->last_query());
			// exit;

			$get_supplier = $this->db->get('new_supplier')->result();

			// print_r($no_po);
			// exit;

			$this->template->set('list_inc', $get_list_inc);
			$this->template->set('list_supplier', $get_supplier);
			$this->template->render('list_inc');
		}
	}

	public function req_app()
	{
		$this->auditedPage(__FUNCTION__, 'form receive invoice PO', 'renderReqApp', array());
	}

	private function renderReqApp()
	{
		$no_surat = $this->input->post('no_po');
		$id_top = $this->input->post('id_top');
		$tipe = $this->input->post('tipe');
		if (!$this->validId($no_surat) || !$this->validId($id_top) || !in_array($tipe, array('dp', 'pro', 'ret'), true)) return array('reason' => 'invalid_input');

		$get_po = $this->db->get_where('tr_purchase_order', ['no_surat' => $no_surat])->row_array();
		if (!$get_po) return array('reason' => 'not_found');
		$get_currency = $this->db->get('mata_uang')->result_array();
		$get_supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $get_po['id_suplier']])->row_array();

		$get_total_po = $this->db->select('hargatotal as ttl_po')->get_where('tr_purchase_order', ['no_po' => $get_po['no_po']])->row_array();

		$get_top = $this->db->get_where('tr_top_po', ['id' => $id_top])->row();
		if (!$get_top) return array('reason' => 'not_found');

		$progress = $get_top->progress;
		$nilai_disc = ($get_po['nilai_disc']);
		$nilai_ppn = (($get_po['total_ppn']) * $progress / 100);

		$this->template->set('data_po', $get_po);
		$this->template->set('list_currency', $get_currency);
		$this->template->set('get_total_po', $get_total_po);
		$this->template->set('get_supplier', $get_supplier);
		$this->template->set('get_top', $get_top);
		$this->template->set('id_top', $id_top);
		$this->template->set('nilai_ppn', $nilai_ppn);
		$this->template->set('nilai_disc', $nilai_disc);
		$this->template->set('progress', $progress);

		$hasil_jurnal = [];

		if ($tipe == 'dp') {
			if ($get_po['tipe'] !== 'project consultant') {
				if ($get_po['tipe'] == 'pr depart') {
					$this->db->select('a.created_by');
					$this->db->from('rutin_non_planning_detail a');
					$this->db->join('dt_trans_po b', 'b.idpr = a.id');
					$this->db->join('tr_purchase_order c', 'c.no_po = b.no_po');
					$this->db->where('c.no_po', $get_po['no_po']);
					$this->db->group_by('a.created_by');
					$get_user_create_pr = $this->db->get()->row();

					$get_user = $this->db->get_where('users', ['id_user' => $get_user_create_pr->created_by])->row();

					$department_id = (!empty($get_user)) ? $get_user->department_id : '';
					if (!empty($department_id)) {
						$this->dbhris->select('a.id, c.id as id_div');
						$this->dbhris->from('companies a');
						$this->dbhris->join('departments b', 'b.company_id = a.id');
						$this->dbhris->join('divisions c', 'c.id = b.division_id');
						$this->dbhris->where('b.id', $department_id);
						$get_id_comp = $this->dbhris->get()->row();

						$id_comp = (!empty($get_id_comp)) ? $get_id_comp->id : '';
						$id_div = (!empty($get_id_comp)) ? $get_id_comp->id_div : '';

						if ($id_comp = 'COM003') {
							$id_company = '1';
						}
						if ($id_comp == 'COM004') {
							$id_company = '2';
						}
						if ($id_comp == 'COM006') {
							$id_company = '3';
						}
						if ($id_comp == 'COM012') {
							$id_company = '4';
						}

						$get_company = $this->consultant->get_where('kons_tr_company', ['id' => $id_company])->row();
						$get_div = $this->dbhris->get_where('divisions', ['id' => $id_div])->row();

						$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';
						$nm_div = ($get_div) ? $get_div->name : '';

						$arr_coa = ['1050-30-1', '1050-40-6', '2010-10-0'];
						$this->gl->select('no_perkiraan as no_coa, nama as nm_coa');
						$this->gl->from('coa_master');
						$this->gl->where_in('no_perkiraan', $arr_coa);
						$get_coa = $this->gl->get()->result();

						foreach ($get_coa as $item_coa) {

							$debit = 0;
							$kredit = 0;

							if ($item_coa->no_coa == '1050-30-1') {
								$debit = ($get_po['hargatotal'] * $get_top->progress / 100);
							}
							if ($item_coa->no_coa == '1050-40-6') {
								$debit = ($get_po['total_ppn'] * $get_top->progress / 100);
							}
							if ($item_coa->no_coa == '2010-10-0') {
								$kredit = $get_top->nilai;
							}

							$hasil_jurnal[] = [
								'tanggal_jurnal' => date('Y-m-d'),
								'id_company' => $id_company,
								'nm_company' => $nm_company,
								'id_div' => $id_div,
								'nm_div' => $nm_div,
								'id_coa' => $item_coa->no_coa,
								'nm_coa' => $item_coa->nm_coa,
								'deskripsi' => $item_coa->nm_coa . ' - ' . $no_surat,
								'debit' => $debit,
								'kredit' => $kredit
							];
						}
					}
				} else if ($get_po['tipe'] == 'pr asset') {

					$this->db->select('a.created_by');
					$this->db->from('tran_pr_detail a');
					$this->db->join('dt_trans_po b', 'b.idpr = a.id');
					$this->db->join('tr_purchase_order c', 'c.no_po = b.no_po');
					$this->db->where('c.no_po', $get_po['no_po']);
					$this->db->group_by('a.created_by');
					$get_user_create_pr = $this->db->get()->row();

					$get_user = $this->db->get_where('users', ['id_user' => $get_user_create_pr->created_by])->row();

					$department_id = (!empty($get_user)) ? $get_user->department_id : '';
					if (!empty($department_id)) {
						$this->dbhris->select('a.id, c.id as id_div');
						$this->dbhris->from('companies a');
						$this->dbhris->join('departments b', 'b.company_id = a.id');
						$this->dbhris->join('divisions c', 'c.id = b.division_id');
						$this->dbhris->where('b.id', $department_id);
						$get_id_comp = $this->dbhris->get()->row();

						$id_comp = (!empty($get_id_comp)) ? $get_id_comp->id : '';
						$id_div = (!empty($get_id_comp)) ? $get_id_comp->id_div : '';

						if ($id_comp = 'COM003') {
							$id_company = '1';
						}
						if ($id_comp == 'COM004') {
							$id_company = '2';
						}
						if ($id_comp == 'COM006') {
							$id_company = '3';
						}
						if ($id_comp == 'COM012') {
							$id_company = '4';
						}

						$get_company = $this->consultant->get_where('kons_tr_company', ['id' => $id_company])->row();
						$get_div = $this->dbhris->get_where('divisions', ['id' => $id_div])->row();

						$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';
						$nm_div = ($get_div) ? $get_div->name : '';

						$arr_coa = ['1050-30-1', '1050-40-6', '2010-10-0'];
						$this->gl->select('no_perkiraan as no_coa, nama as nm_coa');
						$this->gl->from('coa_master');
						$this->gl->where_in('no_perkiraan', $arr_coa);
						$get_coa = $this->gl->get()->result();

						foreach ($get_coa as $item_coa) {

							$debit = 0;
							$kredit = 0;

							if ($item_coa->no_coa == '1050-30-1') {
								$debit = ($get_po['hargatotal'] * $get_top->progress / 100);
							}
							if ($item_coa->no_coa == '1050-40-6') {
								$debit = ($get_po['total_ppn'] * $get_top->progress / 100);
							}
							if ($item_coa->no_coa == '2010-10-0') {
								$kredit = $get_top->nilai;
							}

							$hasil_jurnal[] = [
								'tanggal_jurnal' => date('Y-m-d'),
								'id_company' => $id_company,
								'nm_company' => $nm_company,
								'id_div' => $id_div,
								'nm_div' => $nm_div,
								'id_coa' => $item_coa->no_coa,
								'nm_coa' => $item_coa->nm_coa,
								'deskripsi' => $item_coa->nm_coa . ' - ' . $no_surat,
								'debit' => $debit,
								'kredit' => $kredit
							];
						}
					}
				} else {

					$this->db->select('b.created_by');
					$this->db->from('material_planning_base_on_produksi_detail a');
					$this->db->join('material_planning_base_on_produksi b', 'b.so_number = a.so_number');
					$this->db->join('dt_trans_po c', 'c.idpr = a.id');
					$this->db->join('tr_purchase_order d', 'd.no_po = c.no_po');
					$this->db->where('d.no_po', $get_po['no_po']);
					$this->db->group_by('b.created_by');
					$get_user_create_pr = $this->db->get()->row();

					$get_user = $this->db->get_where('users', ['id_user' => $get_user_create_pr->created_by])->row();

					$department_id = (!empty($get_user)) ? $get_user->department_id : '';
					if (!empty($department_id)) {
						$this->dbhris->select('a.id, c.id as id_div');
						$this->dbhris->from('companies a');
						$this->dbhris->join('departments b', 'b.company_id = a.id');
						$this->dbhris->join('divisions c', 'c.id = b.division_id');
						$this->dbhris->where('b.id', $department_id);
						$get_id_comp = $this->dbhris->get()->row();

						$id_comp = (!empty($get_id_comp)) ? $get_id_comp->id : '';
						$id_div = (!empty($get_id_comp)) ? $get_id_comp->id_div : '';

						if ($id_comp = 'COM003') {
							$id_company = '1';
						}
						if ($id_comp == 'COM004') {
							$id_company = '2';
						}
						if ($id_comp == 'COM006') {
							$id_company = '3';
						}
						if ($id_comp == 'COM012') {
							$id_company = '4';
						}

						$get_company = $this->consultant->get_where('kons_tr_company', ['id' => $id_company])->row();
						$get_div = $this->dbhris->get_where('divisions', ['id' => $id_div])->row();

						$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';
						$nm_div = ($get_div) ? $get_div->name : '';

						$arr_coa = ['1050-30-1', '1050-40-6', '2010-10-0'];
						$this->gl->select('no_perkiraan as no_coa, nama as nm_coa');
						$this->gl->from('coa_master');
						$this->gl->where_in('no_perkiraan', $arr_coa);
						$get_coa = $this->gl->get()->result();

						foreach ($get_coa as $item_coa) {

							$debit = 0;
							$kredit = 0;

							if ($item_coa->no_coa == '1050-30-1') {
								$debit = ($get_po['hargatotal'] * $get_top->progress / 100);
							}
							if ($item_coa->no_coa == '1050-40-6') {
								$debit = ($get_po['total_ppn'] * $get_top->progress / 100);
							}
							if ($item_coa->no_coa == '2010-10-0') {
								$kredit = $get_top->nilai;
							}

							$hasil_jurnal[] = [
								'tanggal_jurnal' => date('Y-m-d'),
								'id_company' => $id_company,
								'nm_company' => $nm_company,
								'id_div' => $id_div,
								'nm_div' => $nm_div,
								'id_coa' => $item_coa->no_coa,
								'nm_coa' => $item_coa->nm_coa,
								'deskripsi' => $item_coa->nm_coa . ' - ' . $no_surat,
								'debit' => $debit,
								'kredit' => $kredit
							];
						}
					}
				}
			}

			$this->template->set('hasil_jurnal', $hasil_jurnal);
			$this->template->render('add');
		}
		if ($tipe == 'pro') {

			if ($get_po['tipe'] !== 'project consultant') {
				if ($get_po['tipe'] == 'pr depart') {
					$this->db->select('a.created_by');
					$this->db->from('rutin_non_planning_detail a');
					$this->db->join('dt_trans_po b', 'b.idpr = a.id');
					$this->db->join('tr_purchase_order c', 'c.no_po = b.no_po');
					$this->db->where('c.no_po', $get_po['no_po']);
					$this->db->group_by('a.created_by');
					$get_user_create_pr = $this->db->get()->row();

					$get_user = $this->db->get_where('users', ['id_user' => $get_user_create_pr->created_by])->row();

					$department_id = (!empty($get_user)) ? $get_user->department_id : '';
					if (!empty($department_id)) {
						$this->dbhris->select('a.id, c.id as id_div');
						$this->dbhris->from('companies a');
						$this->dbhris->join('departments b', 'b.company_id = a.id');
						$this->dbhris->join('divisions c', 'c.id = b.division_id');
						$this->dbhris->where('b.id', $department_id);
						$get_id_comp = $this->dbhris->get()->row();

						$id_comp = (!empty($get_id_comp)) ? $get_id_comp->id : '';
						$id_div = (!empty($get_id_comp)) ? $get_id_comp->id_div : '';

						if ($id_comp = 'COM003') {
							$id_company = '1';
						}
						if ($id_comp == 'COM004') {
							$id_company = '2';
						}
						if ($id_comp == 'COM006') {
							$id_company = '3';
						}
						if ($id_comp == 'COM012') {
							$id_company = '4';
						}

						$get_company = $this->consultant->get_where('kons_tr_company', ['id' => $id_company])->row();
						$get_div = $this->dbhris->get_where('divisions', ['id' => $id_div])->row();

						$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';
						$nm_div = ($get_div) ? $get_div->name : '';

						$arr_coa = ['2010-10-0', '1050-40-6', '2010-10-2'];
						$this->gl->select('no_perkiraan as no_coa, nama as nm_coa');
						$this->gl->from('coa_master');
						$this->gl->where_in('no_perkiraan', $arr_coa);
						$get_coa = $this->gl->get()->result();

						foreach ($get_coa as $item_coa) {

							$debit = 0;
							$kredit = 0;

							if ($item_coa->no_coa == '2010-10-2') {
								$debit = ($get_po['hargatotal'] * $progress / 100);
							}
							if ($item_coa->no_coa == '1050-40-6') {
								$debit = ($get_po['total_ppn'] * $progress / 100);
							}
							if ($item_coa->no_coa == '2010-10-0') {
								$kredit = ($get_po['subtotal'] * $progress / 100);
							}

							$hasil_jurnal[] = [
								'tanggal_jurnal' => date('Y-m-d'),
								'id_company' => $id_company,
								'nm_company' => $nm_company,
								'id_div' => $id_div,
								'nm_div' => $nm_div,
								'id_coa' => $item_coa->no_coa,
								'nm_coa' => $item_coa->nm_coa,
								'deskripsi' => $item_coa->nm_coa . ' - ' . $no_surat,
								'debit' => $debit,
								'kredit' => $kredit
							];
						}
					}
				} else if ($get_po['tipe'] == 'pr asset') {
					$this->db->select('a.created_by');
					$this->db->from('tran_pr_detail a');
					$this->db->join('dt_trans_po b', 'b.idpr = a.id');
					$this->db->join('tr_purchase_order c', 'c.no_po = b.no_po');
					$this->db->where('c.no_po', $get_po['no_po']);
					$this->db->group_by('a.created_by');
					$get_user_create_pr = $this->db->get()->row();

					$get_user = $this->db->get_where('users', ['id_user' => $get_user_create_pr->created_by])->row();

					$department_id = (!empty($get_user)) ? $get_user->department_id : '';
					if (!empty($department_id)) {
						$this->dbhris->select('a.id, c.id as id_div');
						$this->dbhris->from('companies a');
						$this->dbhris->join('departments b', 'b.company_id = a.id');
						$this->dbhris->join('divisions c', 'c.id = b.division_id');
						$this->dbhris->where('b.id', $department_id);
						$get_id_comp = $this->dbhris->get()->row();

						$id_comp = (!empty($get_id_comp)) ? $get_id_comp->id : '';
						$id_div = (!empty($get_id_comp)) ? $get_id_comp->id_div : '';

						if ($id_comp = 'COM003') {
							$id_company = '1';
						}
						if ($id_comp == 'COM004') {
							$id_company = '2';
						}
						if ($id_comp == 'COM006') {
							$id_company = '3';
						}
						if ($id_comp == 'COM012') {
							$id_company = '4';
						}

						$get_company = $this->consultant->get_where('kons_tr_company', ['id' => $id_company])->row();
						$get_div = $this->dbhris->get_where('divisions', ['id' => $id_div])->row();

						$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';
						$nm_div = ($get_div) ? $get_div->name : '';

						$arr_coa = ['2010-10-0', '1050-40-6', '2010-10-2'];
						$this->gl->select('no_perkiraan as no_coa, nama as nm_coa');
						$this->gl->from('coa_master');
						$this->gl->where_in('no_perkiraan', $arr_coa);
						$get_coa = $this->gl->get()->result();

						foreach ($get_coa as $item_coa) {

							$debit = 0;
							$kredit = 0;

							if ($item_coa->no_coa == '2010-10-2') {
								$debit = ($get_po['hargatotal'] * $progress / 100);
							}
							if ($item_coa->no_coa == '1050-40-6') {
								$debit = ($get_po['total_ppn'] * $progress / 100);
							}
							if ($item_coa->no_coa == '2010-10-0') {
								$kredit = ($get_po['subtotal'] * $progress / 100);
							}

							$hasil_jurnal[] = [
								'tanggal_jurnal' => date('Y-m-d'),
								'id_company' => $id_company,
								'nm_company' => $nm_company,
								'id_div' => $id_div,
								'nm_div' => $nm_div,
								'id_coa' => $item_coa->no_coa,
								'nm_coa' => $item_coa->nm_coa,
								'deskripsi' => $item_coa->nm_coa . ' - ' . $no_surat,
								'debit' => $debit,
								'kredit' => $kredit
							];
						}
					}
				} else {
					$this->db->select('b.created_by');
					$this->db->from('material_planning_base_on_produksi_detail a');
					$this->db->join('material_planning_base_on_produksi b', 'b.so_number = a.so_number');
					$this->db->join('dt_trans_po c', 'c.idpr = a.id');
					$this->db->join('tr_purchase_order d', 'd.no_po = c.no_po');
					$this->db->where('d.no_po', $get_po['no_po']);
					$this->db->group_by('b.created_by');
					$get_user_create_pr = $this->db->get()->row();

					$get_user = $this->db->get_where('users', ['id_user' => $get_user_create_pr->created_by])->row();

					$department_id = (!empty($get_user)) ? $get_user->department_id : '';
					if (!empty($department_id)) {
						$this->dbhris->select('a.id, c.id as id_div');
						$this->dbhris->from('companies a');
						$this->dbhris->join('departments b', 'b.company_id = a.id');
						$this->dbhris->join('divisions c', 'c.id = b.division_id');
						$this->dbhris->where('b.id', $department_id);
						$get_id_comp = $this->dbhris->get()->row();

						$id_comp = (!empty($get_id_comp)) ? $get_id_comp->id : '';
						$id_div = (!empty($get_id_comp)) ? $get_id_comp->id_div : '';

						if ($id_comp = 'COM003') {
							$id_company = '1';
						}
						if ($id_comp == 'COM004') {
							$id_company = '2';
						}
						if ($id_comp == 'COM006') {
							$id_company = '3';
						}
						if ($id_comp == 'COM012') {
							$id_company = '4';
						}

						$get_company = $this->consultant->get_where('kons_tr_company', ['id' => $id_company])->row();
						$get_div = $this->dbhris->get_where('divisions', ['id' => $id_div])->row();

						$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';
						$nm_div = ($get_div) ? $get_div->name : '';

						$arr_coa = ['2010-10-0', '1050-40-6', '2010-10-2'];
						$this->gl->select('no_perkiraan as no_coa, nama as nm_coa');
						$this->gl->from('coa_master');
						$this->gl->where_in('no_perkiraan', $arr_coa);
						$get_coa = $this->gl->get()->result();

						foreach ($get_coa as $item_coa) {

							$debit = 0;
							$kredit = 0;

							if ($item_coa->no_coa == '2010-10-2') {
								$debit = ($get_po['hargatotal'] * $progress / 100);
							}
							if ($item_coa->no_coa == '1050-40-6') {
								$debit = ($get_po['total_ppn'] * $progress / 100);
							}
							if ($item_coa->no_coa == '2010-10-0') {
								$kredit = ($get_po['subtotal'] * $progress / 100);
							}

							$hasil_jurnal[] = [
								'tanggal_jurnal' => date('Y-m-d'),
								'id_company' => $id_company,
								'nm_company' => $nm_company,
								'id_div' => $id_div,
								'nm_div' => $nm_div,
								'id_coa' => $item_coa->no_coa,
								'nm_coa' => $item_coa->nm_coa,
								'deskripsi' => $item_coa->nm_coa . ' - ' . $no_surat,
								'debit' => $debit,
								'kredit' => $kredit
							];
						}
					}
				}
			}

			$this->template->set('hasil_jurnal', $hasil_jurnal);
			$this->template->render('add_pro');
		}
		if ($tipe == 'ret') {
			$this->template->render('add_ret');
		}
		return array('id' => $no_surat);
	}

	public function req_inc_app()
	{
		$this->auditedPage(__FUNCTION__, 'form receive invoice incoming', 'renderReqIncApp', array());
	}

	private function renderReqIncApp()
	{
		$no_surat = $this->input->post('no_po');
		$tipe_incoming = $this->input->post('tipe_incoming');
		if (!$this->validId($no_surat) || !$this->validId($tipe_incoming)) return array('reason' => 'invalid_input');
		$kode_trans = $no_surat;

		$get_currency = $this->db->get('mata_uang')->result_array();

		if ($tipe_incoming == 'incoming material') {
			$get_inc = $this->db->get_where('tr_incoming_check', ['kode_trans' => $no_surat])->row_array();
			if (!$get_inc) return array('reason' => 'not_found', 'id' => $kode_trans);
			$get_total_po = $this->db->query('
				SELECT SUM(a.jumlahharga) as ttl_po
				FROM
					dt_trans_po a 
				WHERE
					a.id IN (SELECT aa.id_po_detail FROM tr_incoming_check_detail aa WHERE aa.kode_trans = "' . $no_surat . '")
			')->row_array();

			$get_po = $this->db->get_where('tr_purchase_order', ['no_po' => $get_inc['no_ipp']])->row();

			$this->db->select('a.nama as nm_supplier');
			$this->db->from('new_supplier a');
			$this->db->join('tr_purchase_order b', 'b.id_suplier = a.kode_supplier', 'left');
			$this->db->where('b.no_po', $get_inc['no_ipp']);
			$get_supplier = $this->db->get()->row();

			// $get_list_inc = $this->db->get_where('tr_incoming_check_detail', ['kode_trans' => $no_surat])->result_array();

			$this->db->select('a.*, b.hargasatuan, b.qty as qty_po, c.no_surat, (d.qty_ng + d.qty_oke) as qty_incoming');
			$this->db->from('tr_incoming_check_detail a');
			$this->db->join('dt_trans_po b', 'b.id = a.id_po_detail', 'left');
			$this->db->join('tr_purchase_order c', 'c.no_po = b.no_po', 'left');
			$this->db->join('tr_checked_incoming_detail d', 'd.id_detail = a.id', 'left');
			$this->db->where('a.kode_trans', $no_surat);
			// $this->db->group_by('a.id');
			$get_list_inc = $this->db->get()->result_array();

			if (!$get_list_inc) return array('reason' => 'not_found', 'id' => $kode_trans);
			$no_surat = $get_list_inc[0]['no_surat'];

			$get_invoice = $this->db->get_where('tr_invoice_po', ['no_po' => $no_surat])->row_array();

			$total_dp = 0;
			$get_total_dp = $this->db->get_where('tr_invoice_po', ['no_po' => $no_surat])->row_array();
			if (!empty($get_total_dp)) {
				$total_dp = $get_total_dp['value_dp'];
			}

			$total_incoming = 0;
			foreach ($get_list_inc as $item) {
				$total_incoming += ($item['qty_incoming'] * $item['hargasatuan']);
			}
		} else {
			$get_inc = $this->db->get_where('warehouse_adjustment', ['kode_trans' => $no_surat])->row_array();
			if (!$get_inc) return array('reason' => 'not_found', 'id' => $kode_trans);
			$get_total_po = $this->db->query('
				SELECT SUM(a.jumlahharga) as ttl_po
				FROM
					dt_trans_po a 
				WHERE
					a.id IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans = "' . $no_surat . '")
			')->row_array();

			// $get_list_inc = $this->db->get_where('tr_incoming_check_detail', ['kode_trans' => $no_surat])->result_array();

			$get_po = $this->db->get_where('tr_purchase_order', ['no_po' => $get_inc['no_ipp']])->row();

			$this->db->select('a.nama as nm_supplier');
			$this->db->from('new_supplier a');
			$this->db->join('tr_purchase_order b', 'b.id_suplier = a.kode_supplier', 'left');
			$this->db->where('b.no_po', $get_inc['no_ipp']);
			$get_supplier = $this->db->get()->row();

			$get_list_inc = $this->db->query("
				SELECT
					a.*, b.hargasatuan, b.qty as qty_po, c.no_surat, (a.qty_oke + a.qty_rusak) as qty_incoming
				FROM
					warehouse_adjustment_detail a
					LEFT JOIN dt_trans_po b ON b.id = a.no_ipp
					LEFT JOIN tr_purchase_order c ON c.no_po = b.no_po
				WHERE
					a.kode_trans = '" . $no_surat . "'
			")->result_array();

			if (!$get_list_inc) return array('reason' => 'not_found', 'id' => $kode_trans);
			$no_surat = $get_list_inc[0]['no_surat'];

			$get_invoice = $this->db->get_where('tr_invoice_po', ['no_po' => $no_surat])->row_array();

			$total_dp = 0;
			$get_total_dp = $this->db->get_where('tr_invoice_po', ['no_po' => $no_surat])->row_array();
			if (!empty($get_total_dp)) {
				$total_dp = $get_total_dp['value_dp'];
			}

			$total_incoming = 0;
			foreach ($get_list_inc as $item) {
				$total_incoming += ($item['qty_incoming'] * $item['hargasatuan']);
			}
		}

		$this->template->set('data_inc', $get_inc);
		$this->template->set('list_currency', $get_currency);
		$this->template->set('get_total_po', $get_total_po);
		$this->template->set('list_inc', $get_list_inc);
		$this->template->set('total_dp', $total_dp);
		$this->template->set('total_incoming', $total_incoming);
		$this->template->set('tipe_incoming', $tipe_incoming);
		$this->template->set('get_supplier', $get_supplier);
		$this->template->set('data_po', $get_po);
		$this->template->render('add_inc');
		return array('id' => $kode_trans);
	}

	public function view()
	{
		$this->auditedPage(__FUNCTION__, 'detail invoice PO', 'renderView', array());
	}

	private function renderView()
	{
		$id = $this->input->post('id');
		$tipe = $this->input->post('tipe');
		if (!$this->validId($id) || !in_array($tipe, array('dp', 'pro', 'ret'), true)) return array('reason' => 'invalid_input');

		$get_invoice = $this->db->get_where('tr_invoice_po', ['id' => $id])->row_array();
		if (!$get_invoice) return array('reason' => 'not_found', 'id' => $id);
		$id_top = $get_invoice['id_top'];

		$get_po = $this->db->get_where('tr_purchase_order', ['no_surat' => $get_invoice['no_po']])->row();
		$get_top = $this->db->get_where('tr_top_po', ['id' => $id_top])->row();

		$this->template->set('data_invoice', $get_invoice);
		$this->template->set('nilai_ppn', $get_invoice['nilai_ppn']);
		$this->template->set('nilai_disc', $get_invoice['nilai_disc']);
		$this->template->set('nilai_top', $get_top->nilai ?? null);
		if ($tipe == 'dp') {
			$this->template->render('view');
		}
		if ($tipe == 'pro') {
			$this->template->render('view_pro');
		}
		if ($tipe == 'ret') {
			$this->template->render('view_ret');
		}
		return array('id' => $id);
	}

	public function view_inc()
	{
		$this->auditedPage(__FUNCTION__, 'detail invoice incoming', 'renderViewInc', array());
	}

	private function renderViewInc()
	{
		$id = $this->input->post('id');
		if (!$this->validId($id)) return array('reason' => 'invalid_input');

		$get_invoice = $this->db->get_where('tr_invoice_po', ['id' => $id])->row_array();
		if (!$get_invoice) return array('reason' => 'not_found', 'id' => $id);
		$id_po = str_replace(', ', ',', $get_invoice['no_po']);
		$no_incoming = explode(',', $id_po);

		// print_r("SELECT
		// 		a.nm_material as nm_material,
		// 		b.hargasatuan as hargasatuan,
		// 		b.qty as qty_po,
		// 		c.no_surat as no_surat,
		// 		(d.qty_ng + d.qty_oke) as qty_incoming
		// 	FROM
		// 		tr_incoming_check_detail a
		// 		LEFT JOIN dt_trans_po b ON b.id = a.id_po_detail
		// 		LEFT JOIN tr_purchase_order c ON c.no_po = b.no_po
		// 		LEFT JOIN tr_checked_incoming_detail d ON d.id_detail = a.id
		// 	WHERE
		// 		a.kode_trans IN ('" . str_replace(",", "','", $id_po) . "')

		// 	UNION ALL

		// 	SELECT
		// 		a.nm_material as nm_material,
		// 		b.hargasatuan as hargasatuan,
		// 		b.qty as qty_po,
		// 		c.no_surat as no_surat,
		// 		(a.qty_oke + a.qty_rusak) as qty_incoming
		// 	FROM
		// 		warehouse_adjustment_detail a
		// 		LEFT JOIN dt_trans_po b ON b.id = a.no_ipp
		// 		LEFT JOIN tr_purchase_order c ON c.no_po = b.no_po
		// 	WHERE
		// 		a.kode_trans IN ('" . str_replace(",", "','", $id_po) . "')");
		// 		exit;

		// $get_detail_incoming = $this->db->query("
		// 	SELECT
		// 		a.nm_material as nm_material,
		// 		b.hargasatuan as hargasatuan,
		// 		b.qty as qty_po,
		// 		c.no_surat as no_surat,
		// 		(d.qty_ng + d.qty_oke) as qty_incoming
		// 	FROM
		// 		tr_incoming_check_detail a
		// 		LEFT JOIN dt_trans_po b ON b.id = a.id_po_detail
		// 		LEFT JOIN tr_purchase_order c ON c.no_po = b.no_po
		// 		LEFT JOIN tr_checked_incoming_detail d ON d.id_detail = a.id
		// 	WHERE
		// 		a.kode_trans IN ('" . str_replace(",", "','", $id_po) . "')

		// 	UNION ALL

		// 	SELECT
		// 		a.nm_material as nm_material,
		// 		b.hargasatuan as hargasatuan,
		// 		b.qty as qty_po,
		// 		c.no_surat as no_surat,
		// 		(a.qty_oke + a.qty_rusak) as qty_incoming
		// 	FROM
		// 		warehouse_adjustment_detail a
		// 		LEFT JOIN dt_trans_po b ON b.id = a.no_ipp
		// 		LEFT JOIN tr_purchase_order c ON c.no_po = b.no_po
		// 	WHERE
		// 		a.kode_trans IN ('" . str_replace(",", "','", $id_po) . "')
		// ")->result_array();

		$this->template->set('data_invoice', $get_invoice);
		$this->template->set('no_incoming', $no_incoming);
		$this->template->render('view_inc');
		return array('id' => $id);
	}

	public function save_invoice()
	{
		$this->auditedWrite(__FUNCTION__, 'Simpan invoice PO', 'runSaveInvoice', $this->addPermission);
	}

	private function runSaveInvoice()
	{
		$post = $this->input->post();
		$reason = $this->checkInvoiceInput($post);
		if ($reason !== null) return $this->rejectWrite($reason);
		if (Po_post::ada_v2($this->db, array_map('trim', explode(',', $post['nomor_po'])))) return $this->rejectWrite('invalid_input');

		$config['upload_path'] = './uploads/invoice'; //path folder
		// Folder ini ada di dalam web root: jangan izinkan jenis yang bisa dieksekusi server.
		$config['allowed_types'] = 'pdf|jpg|jpeg|png|gif|webp|doc|docx|xls|xlsx';
		$config['max_size'] = 100000000; // Maximum file size in kilobytes (2MB).
		$config['encrypt_name'] = TRUE; // Encrypt the uploaded file's name.
		$config['remove_spaces'] = FALSE; // Remove spaces from the file name.

		$this->load->library('upload', $config);
		$this->upload->initialize($config);

		if (!$this->db->trans_begin()) return $this->respondStatus('begin_failed', null);

		$link_doc = '';
		if ($this->upload->do_upload('upload_invoice')) {
			$data_upload_po = $this->upload->data();
			$link_doc = 'uploads/invoice/' . $data_upload_po['file_name'];
		} elseif (!empty($_FILES['upload_invoice']['name'])) {
			// File dipilih tetapi ditolak: jangan simpan invoice tanpa lampirannya.
			return $this->endSaveInvoice('invalid_input', null);
		}

		$no_po = $post['nomor_po'];
		$no_po1 = $post['nomor_po'];

		// print_r($no_po);
		// exit;

		$no_invoice = $this->Pr_model->generate_no_invoice();

		if ($post['tipe_req'] == 'dp') {
			$get_po = $this->db->get_where('tr_purchase_order', ['no_surat' => $post['nomor_po']])->row();
			$get_supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $get_po->id_suplier])->row();

			$insert_invoice = $this->db->insert('tr_invoice_po', [
				'id' => $no_invoice,
				'no_po' => $post['nomor_po'],
				'curr' => $post['currency'],
				'invoice_date' => $post['invoice_date'],
				'value_dp' => str_replace(',', '', $post['value_dp']),
				'invoice_no' => $post['nomor_invoice'],
				'total_pembelian' => str_replace(',', '', $post['total_pembelian']),
				'no_faktur_pajak' => $post['nomor_faktur_pajak'],
				'persen_dp' => $post['persen_dp'],
				'link_doc' => $link_doc,
				'invoice_date_real' => $post['invoice_date_real'],
				'tanggal_faktur_pajak' => $post['tanggal_faktur_pajak'],
				'id_supplier' => $get_supplier->kode_supplier,
				'nm_supplier' => $get_supplier->nama,
				'id_top' => $post['id_top'],
				'bank' => $post['bank'],
				'no_bank' => $post['no_bank'],
				'nm_acc_bank' => $post['nm_acc_bank'],
				'nilai_disc' => str_replace(',', '', $post['nilai_disc']),
				'nilai_ppn' => str_replace(',', '', $post['nilai_ppn']),
				'total_invoice' => str_replace(',', '', $post['nilai_ppn']) + str_replace(',', '', $post['total_pembelian']),
				'kurs' => str_replace(',', '', $post['kurs']),
				'created_by' => $this->auth->user_id(),
				'created_date' => date('Y-m-d H:i:s')
			]);
			if (!$insert_invoice) {
				return $this->endSaveInvoice('write_failed', $no_invoice);
			}
		} else {
			$arr_id_suplier = [];
			$get_id_suplier = $this->db->query("SELECT a.id_suplier FROM tr_purchase_order a WHERE a.no_surat IN ('" . str_replace(",", "','", $post['nomor_po']) . "') GROUP BY a.id_suplier")->result();
			foreach ($get_id_suplier as $item_id_suplier) {
				$arr_id_suplier[] = $item_id_suplier->id_suplier;
			}

			$arr_nm_supplier = [];
			$get_nm_supplier = $this->db->query("SELECT a.nama FROM new_supplier a WHERE a.kode_supplier IN ('" . str_replace(",", "','", implode(',', $arr_id_suplier)) . "')")->result();
			foreach ($arr_nm_supplier as $item_nm_supplier) {
				$arr_nm_supplier[] = $item_nm_supplier->nama;
			}

			$insert_invoice = $this->db->insert('tr_invoice_po', [
				'id' => $no_invoice,
				'no_po' => $post['nomor_po'],
				'curr' => $post['currency'],
				'invoice_date' => $post['invoice_date'],
				'value_dp' => str_replace(',', '', $post['value_dp']),
				'invoice_no' => $post['nomor_invoice'],
				'total_pembelian' => str_replace(',', '', $post['total_pembelian']),
				'no_faktur_pajak' => $post['nomor_faktur_pajak'],
				'link_doc' => $link_doc,
				'req_payment_po' => str_replace(',', '', $post['req_payment_po']),
				'total_invoice' => str_replace(',', '', $post['total_invoice']),
				'notes' => $post['notes'],
				'invoice_date_real' => $post['invoice_date_real'],
				'tanggal_faktur_pajak' => $post['tanggal_faktur_pajak'],
				'id_supplier' => $post['kode_supplier'],
				'nm_supplier' => $post['nama_supplier'],
				'nilai_ppn' => str_replace(',', '', $post['nilai_ppn']),
				'nilai_disc' => str_replace(',', '', $post['nilai_disc']),
				'bank' => $post['bank'],
				'no_bank' => $post['no_bank'],
				'nm_acc_bank' => $post['nm_acc_bank'],
				'kurs' => str_replace(',', '', $post['kurs']),
				'created_by' => $this->auth->user_id(),
				'created_date' => date('Y-m-d H:i:s')
			]);
			if (!$insert_invoice) {
				return $this->endSaveInvoice('write_failed', $no_invoice);
			}
		}

		$get_users = $this->db->get_where('users', ['id_user' => $this->auth->user_id()])->row_array();

		if ($post['tipe_req'] == 'dp') {
			$get_po = $this->db->get_where('tr_purchase_order', ['no_surat' => $post['nomor_po']])->row();
			$get_supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $get_po->id_suplier])->row();

			$get_top = $this->db->get_where('tr_top_po', ['id' => $post['id_top']])->row();
			if ($get_top->group_top == 75) {
				$insert_expense = $this->db->insert('tr_expense', [
					'no_doc' => $no_invoice,
					'tgl_doc' => $post['invoice_date'],
					'nama' => $get_users['nm_lengkap'],
					'approval' => $get_users['nm_lengkap'],
					'status' => 1,
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s'),
					'approved_by' => $get_users['nm_lengkap'],
					'approved_on' => date('Y-m-d H:i:s'),
					'jumlah' => str_replace(',', '', $post['value_dp']),
					'informasi' => 'Pembayaran DP : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'exp_inv_po' => 1,
					'bank_id' => $post['bank'],
					'accnumber' => $post['no_bank'],
					'accname' => $post['nm_acc_bank'],
					'id_po' => $post['nomor_po']
				]);
				if (!$insert_expense) {
					return $this->endSaveInvoice('write_failed', $no_invoice);
				}

				$insert_expense_detail = $this->db->insert('tr_expense_detail', [
					'tanggal' => $post['invoice_date'],
					'no_doc' => $no_invoice,
					'deskripsi' => 'Pembayaran DP : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'qty' => 1,
					'harga' => str_replace(',', '', $post['value_dp']),
					'total_harga' => str_replace(',', '', $post['value_dp']),
					'status' => 0,
					'keterangan' => 'Pembayaran DP : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'expense' => str_replace(',', '', $post['value_dp']),
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s')
				]);
				if (!$insert_expense_detail) {
					return $this->endSaveInvoice('write_failed', $no_invoice);
				}

				if ($post['currency'] == 'IDR') {
					$kurs  = 1;
				} else {
					$kurs  = str_replace(',', '', $post['kurs']);
				}

				$dpp_dp_idr = (str_replace(',', '', $post['total_pembelian']) * $kurs);
				$dpp_dp = (str_replace(',', '', $post['total_pembelian']));

				$update_uang_muka = $this->db->update('tr_purchase_order', ['uang_muka_idr' => $dpp_dp_idr], ['no_surat' => $no_po1]);
				$update_uang_muka1 = $this->db->update('tr_purchase_order', ['uang_muka' => $dpp_dp], ['no_surat' => $no_po1]);
				$update_kurs       = $this->db->update('tr_purchase_order', ['kurs_terima_invoice' => $kurs], ['no_surat' => $no_po1]);
			}
			if ($get_top->group_top == 76) {
				$insert_expense = $this->db->insert('tr_expense', [
					'no_doc' => $no_invoice,
					'tgl_doc' => $post['invoice_date'],
					'nama' => $get_users['nm_lengkap'],
					'approval' => $get_users['nm_lengkap'],
					'status' => 1,
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s'),
					'approved_by' => $get_users['nm_lengkap'],
					'approved_on' => date('Y-m-d H:i:s'),
					'jumlah' => str_replace(',', '', $post['value_dp']),
					'informasi' => 'Pembayaran Progress : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'exp_inv_po' => 1,
					'bank_id' => $post['bank'],
					'accnumber' => $post['no_bank'],
					'accname' => $post['nm_acc_bank']
				]);
				if (!$insert_expense) {
					return $this->endSaveInvoice('write_failed', $no_invoice);
				}

				$insert_expense_detail = $this->db->insert('tr_expense_detail', [
					'tanggal' => $post['invoice_date'],
					'no_doc' => $no_invoice,
					'deskripsi' => 'Pembayaran Progress : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'qty' => 1,
					'harga' => str_replace(',', '', $post['value_dp']),
					'total_harga' => str_replace(',', '', $post['value_dp']),
					'status' => 0,
					'keterangan' => 'Pembayaran Progress : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'expense' => str_replace(',', '', $post['value_dp']),
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s')
				]);
				if (!$insert_expense_detail) {
					return $this->endSaveInvoice('write_failed', $no_invoice);
				}

				if ($post['currency'] == 'IDR') {
					$kurs  = 1;
				} else {
					$kurs  = str_replace(',', '', $post['kurs']);
				}

				$dpp_dp_idr = (str_replace(',', '', $post['total_pembelian']) * $kurs);
				$dpp_dp = (str_replace(',', '', $post['total_pembelian']));

				$update_uang_muka = $this->db->update('tr_purchase_order', ['uang_muka_idr' => $dpp_dp_idr], ['no_surat' => $no_po1]);
				$update_uang_muka1 = $this->db->update('tr_purchase_order', ['uang_muka' => $dpp_dp], ['no_surat' => $no_po1]);
				$update_kurs       = $this->db->update('tr_purchase_order', ['kurs_terima_invoice' => $kurs], ['no_surat' => $no_po1]);
			}
			if ($get_top->group_top == 98) {
				$insert_expense = $this->db->insert('tr_expense', [
					'no_doc' => $no_invoice,
					'tgl_doc' => $post['invoice_date'],
					'nama' => $get_users['nm_lengkap'],
					'approval' => $get_users['nm_lengkap'],
					'status' => 1,
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s'),
					'approved_by' => $get_users['nm_lengkap'],
					'approved_on' => date('Y-m-d H:i:s'),
					'jumlah' => str_replace(',', '', $post['value_dp']),
					'informasi' => 'Pembayaran Retensi : ' . $no_po1 . ' (' . $get_supplier->nama . ')',
					'exp_inv_po' => 1,
					'bank_id' => $post['bank'],
					'accnumber' => $post['no_bank'],
					'accname' => $post['nm_acc_bank']
				]);
				if (!$insert_expense) {
					return $this->endSaveInvoice('write_failed', $no_invoice);
				}

				$insert_expense_detail = $this->db->insert('tr_expense_detail', [
					'tanggal' => $post['invoice_date'],
					'no_doc' => $no_invoice,
					'deskripsi' => 'Pembayaran Retensi : ' . $no_po1 . ' (' . $get_supplier->nama . ')',
					'qty' => 1,
					'harga' => str_replace(',', '', $post['value_dp']),
					'total_harga' => str_replace(',', '', $post['value_dp']),
					'status' => 0,
					'keterangan' => 'Pembayaran Retensi : ' . $no_po1 . ' (' . $get_supplier->nama . ')',
					'expense' => str_replace(',', '', $post['value_dp']),
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s')
				]);
				if (!$insert_expense) {
					return $this->endSaveInvoice('write_failed', $no_invoice);
				}
			}
		} else {
			$arr_id_suplier = [];
			$get_id_suplier = $this->db->query("SELECT a.id_suplier FROM tr_purchase_order a WHERE a.no_surat IN ('" . str_replace(",", "','", $post['no_po']) . "') GROUP BY a.id_suplier")->result();
			foreach ($get_id_suplier as $item_id_suplier) {
				$arr_id_suplier[] = $item_id_suplier->id_suplier;
			}

			// print_r(str_replace(",", "','", $post['nomor_po']));
			// exit;

			$arr_nm_supplier = [];
			if (!empty($arr_id_suplier)) {
				$get_nm_supplier = $this->db->select('nama')->from('new_supplier')->where_in('kode_supplier', $arr_id_suplier)->get()->result();
				foreach ($get_nm_supplier as $item_nm_supplier) {
					$arr_nm_supplier[] = $item_nm_supplier->nama;
				}
			}

			$check_po = $this->db->get_where('tr_purchase_order', ['no_surat' => $no_po])->result();
			if (count($check_po) < 1) {
				$update_kurs       = $this->db->update('rutin_non_planning_header', ['kurs_terima_invoice_progress' => str_replace(',', '', $post['kurs'])], ['no_pr' => $no_po]);
			} else {
				$update_kurs       = $this->db->update('tr_purchase_order', ['kurs_terima_invoice_progress' => str_replace(',', '', $post['kurs'])], ['no_surat' => $no_po]);
			}


			$insert_expense = $this->db->insert('tr_expense', [
				'no_doc' => $no_invoice,
				'tgl_doc' => $post['invoice_date'],
				'nama' => $get_users['nm_lengkap'],
				'approval' => $get_users['nm_lengkap'],
				'status' => 1,
				'created_by' => $get_users['nm_lengkap'],
				'created_on' => date('Y-m-d H:i:s'),
				'approved_by' => $get_users['nm_lengkap'],
				'approved_on' => date('Y-m-d H:i:s'),
				'jumlah' => str_replace(',', '', $post['req_payment_po']),
				'informasi' => 'Pembayaran PO : ' . $no_po . ' (' . implode(', ', $arr_nm_supplier) . ')',
				'bank_id' => $post['bank'],
				'accnumber' => $post['no_bank'],
				'accname' => $post['nm_acc_bank'],
				'id_po' => $post['no_po'],
				'exp_inv_po' => 1
			]);
			if (!$insert_expense) {
				return $this->endSaveInvoice('write_failed', $no_invoice);
			}

			$insert_expense_detail = $this->db->insert('tr_expense_detail', [
				'tanggal' => $post['invoice_date'],
				'no_doc' => $no_invoice,
				'deskripsi' => 'Pembayaran PO : ' . $no_po . ' (' . implode(', ', $arr_nm_supplier) . ')',
				'qty' => 1,
				'harga' => str_replace(',', '', $post['req_payment_po']),
				'total_harga' => str_replace(',', '', $post['req_payment_po']),
				'status' => 0,
				'keterangan' => 'Pembayaran PO : ' . $no_po . ' (' . implode(', ', $arr_nm_supplier) . ')',
				'expense' => str_replace(',', '', $post['req_payment_po']),
				'created_by' => $get_users['nm_lengkap'],
				'created_on' => date('Y-m-d H:i:s')
			]);
			if (!$insert_expense_detail) {
				return $this->endSaveInvoice('write_failed', $no_invoice);
			}
		}

		if ($post['tipe_req'] == 'dp') {
			$update_po = $this->db->update('tr_purchase_order', ['po_inv_create' => 1], ['no_surat' => $post['nomor_po']]);
			if (!$update_po) {
				return $this->endSaveInvoice('write_failed', $no_invoice);
			}
		} else {
			$clean_no_po = str_replace(', ', ',', $post['nomor_po']);
			// if ($post['tipe_incoming'] == 'incoming material') {
			// 	$this->db->update('tr_incoming_check', ['inc_inv_create' => 1], ['kode_trans' => $post['nomor_po']]);
			// } else {
			// 	$this->db->update('warehouse_adjustment', ['inc_inv_create' => 1], ['kode_trans' => $post['nomor_po']]);
			// }
			$update_incoming = $this->db->where_in('kode_trans', explode(',', $clean_no_po));
			$update_incoming = $this->db->update('tr_incoming_check', ['inc_inv_create' => 1]);
			if (!$update_incoming) {
				return $this->endSaveInvoice('write_failed', $no_invoice);
			}

			$update_warehouse = $this->db->where_in('kode_trans', explode(',', $clean_no_po));
			$update_warehouse = $this->db->update('warehouse_adjustment', ['inc_inv_create' => 1]);
			if (!$update_warehouse) {
				return $this->endSaveInvoice('write_failed', $no_invoice);
			}

			$update_invoice = $this->db->where_in('kode_trans', explode(',', $clean_no_po));
			$update_invoice = $this->db->delete('tr_check_invoice');
			if (!$update_invoice) {
				return $this->endSaveInvoice('write_failed', $no_invoice);
			}
		}

		$data_jurnal = [];

		if (isset($post['jurnal'])) {
			$no_jurnal = 0;
			foreach ($post['jurnal'] as $item) {
				$no_jurnal++;

				$jurnal_no = $this->Purchase_order_payment_model->generate_id_jurnal($no_jurnal);

				$data_jurnal[] = [
					'no_jurnal' => $jurnal_no,
					'tgl_jurnal' => $item['tanggal_jurnal'],
					'coa' => $item['id_coa'],
					'id_company' => $item['id_company'],
					'nm_company' => $item['nm_company'],
					'nm_coa' => $item['nm_coa'],
					'debit' => $item['debit'],
					'kredit' => $item['kredit'],
					'keterangan' => $item['deskripsi'],
					'jenis_transaksi' => 'Receive Invoice',
					'id_divisi' => $item['id_divisi'],
					'nm_divisi' => $item['nm_divisi'],
					'no_transaksi' => $no_invoice,
					'created_by' => $this->auth->user_id(),
					'created_date' => date('Y-m-d H:i:s')
				];
			}
		}

		if (!empty($data_jurnal)) {
			$insert_jurnal = $this->db->insert_batch('tr_jurnal', $data_jurnal);
			if (!$insert_jurnal) {
				return $this->endSaveInvoice('write_failed', $no_invoice);
			}
		}

		return $this->endSaveInvoice($this->db->trans_status() === false ? 'write_failed' : null, $no_invoice);
	}

	/** Commit atau rollback, lalu balas kontrak JSON lama {status}. */
	private function endSaveInvoice($reason, $no_invoice)
	{
		if ($reason === null && !$this->db->trans_commit()) $reason = 'commit_failed';
		if ($reason !== null) $this->db->trans_rollback();
		return $this->respondStatus($reason, $no_invoice);
	}

	/** Diperiksa sebelum upload dan transaksi. Mengembalikan null, 'invalid_input', atau 'not_found'. */
	private function checkInvoiceInput($post)
	{
		if (!is_array($post) || !isset($post['tipe_req']) || !in_array($post['tipe_req'], array('dp', 'inc'), true)) return 'invalid_input';
		$dp = $post['tipe_req'] === 'dp';
		$fields = array('nomor_po', 'currency', 'invoice_date', 'value_dp', 'nomor_invoice', 'total_pembelian', 'nomor_faktur_pajak', 'invoice_date_real',
			'tanggal_faktur_pajak', 'bank', 'no_bank', 'nm_acc_bank', 'nilai_disc', 'nilai_ppn', 'kurs');
		$fields = array_merge($fields, $dp ? array('persen_dp', 'id_top') : array('no_po', 'req_payment_po', 'total_invoice', 'notes', 'kode_supplier', 'nama_supplier'));
		foreach ($fields as $field) {
			if (!isset($post[$field]) || !is_string($post[$field])) return 'invalid_input';
		}
		// nomor_po dan no_po disambung ke SQL (bisa berupa daftar, jadi tidak dibatasi panjang ID).
		$safe = function ($value) { return preg_match('/[\'"\\\\]/', $value) !== 1; };
		$number = function ($value) { return is_numeric(str_replace(',', '', $value)); };
		if ($post['nomor_po'] === '' || !$safe($post['nomor_po']) || $post['invoice_date'] === '') return 'invalid_input';

		if (isset($post['jurnal'])) {
			if (!is_array($post['jurnal'])) return 'invalid_input';
			foreach ($post['jurnal'] as $item) {
				foreach (array('tanggal_jurnal', 'id_coa', 'id_company', 'nm_company', 'nm_coa', 'debit', 'kredit', 'deskripsi', 'id_divisi', 'nm_divisi') as $key) {
					if (!isset($item[$key]) || !is_string($item[$key])) return 'invalid_input';
				}
			}
		}

		if ($dp) {
			if (!$number($post['nilai_ppn']) || !$number($post['total_pembelian']) || !$this->validId($post['id_top'])) return 'invalid_input';
			$po = $this->db->get_where('tr_purchase_order', ['no_surat' => $post['nomor_po']])->row();
			if (!$po || !$this->db->get_where('new_supplier', ['kode_supplier' => $po->id_suplier])->row()) return 'not_found';
			$top = $this->db->get_where('tr_top_po', ['id' => $post['id_top']])->row();
			if (!$top || $top->no_po != $po->no_po) return 'not_found';
			if (in_array($top->group_top, array(75, 76)) && $post['currency'] !== 'IDR' && !$number($post['kurs'])) return 'invalid_input';
			return null;
		}

		if (!$safe($post['no_po']) || !$number($post['req_payment_po']) || !$number($post['total_invoice'])) return 'invalid_input';
		foreach (explode(',', str_replace(', ', ',', $post['nomor_po'])) as $kode_trans) {
			if (!$this->db->get_where('tr_incoming_check', ['kode_trans' => $kode_trans])->row()
				&& !$this->db->get_where('warehouse_adjustment', ['kode_trans' => $kode_trans])->row()) return 'not_found';
		}
		return null;
	}

	public function search_inc()
	{
		$this->auditedPage(__FUNCTION__, 'pencarian invoice incoming', 'renderSearchInc');
	}

	private function renderSearchInc()
	{
		$supplier = $this->input->post('kode_supplier');
		if (!is_string($supplier) || ($supplier !== '' && !$this->validId($supplier))) return array('reason' => 'invalid_input');
		$kode_supplier = $this->input->post('kode_supplier');

		$get_supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $kode_supplier])->row();
		if ($kode_supplier !== '' && !$get_supplier) return array('reason' => 'not_found');

		$this->db->select('a.*');
		$this->db->from('tr_invoice_po a');
		$this->db->like('a.no_po', 'TR');
		$get_list_inc = $this->db->get()->result_array();

		$hasil = '
			<table class="table table-bordered table_req_pay_inc">
            <thead class="bg-blue">
                <tr>
                    <th class="text-center">No.</th>
                    <th class="text-center">No. Invoice</th>
                    <th class="text-center">Tanggal Invoice</th>
                    <th class="text-center">Supplier</th>
                    <th class="text-center">Status</th>
					<th class="text-center">Action</th>
                </tr>
            </thead>
            <tbody>
			';

		$no_po = [];
		foreach ($get_list_inc as $item) {
			$get_no_po = $this->db->query("SELECT a.no_surat FROM tr_purchase_order a WHERE a.no_po IN ('" . str_replace(",", "','", $item['no_ipp']) . "')")->result();
			if (!empty($get_no_po)) {
				$list_no_po = [];
				foreach ($get_no_po as $item_no_po) {
					$list_no_po[] = $item_no_po->no_surat;
				}

				if (!empty($list_no_po)) {
					$list_no_po = implode(', ', $list_no_po);

					$no_po[$item['kode_trans']] = $list_no_po;
				} else {
					$no_po[$item['kode_trans']] = '';
				}
			} else {
				$no_po[$item['kode_trans']] = '';
			}
		}

		$total_invoice = [];
		foreach ($get_list_inc as $item) {
			$get_total_invoice = $this->db->select('total_invoice')->get_where('tr_invoice_po', ['no_po' => $item['kode_trans']])->row();
			if (!empty($get_total_invoice)) {
				$total_invoice[$item['kode_trans']] = $get_total_invoice->total_invoice;
			} else {
				$total_invoice[$item['kode_trans']] = 0;
			}
		}

		$no = 1;
		foreach ($get_list_inc as $item) {

			$exp_no_po = explode(',', $item['no_po']);

			$nm_supplier = [];

			$no_ipp = [];
			$this->db->select('a.no_ipp');
			$this->db->from('tr_incoming_check a');
			$this->db->where_in('a.kode_trans', $exp_no_po);
			$get_no_ipp = $this->db->get()->result();
			foreach ($get_no_ipp as $item_ipp) {
				$no_ipp[] = $item_ipp->no_ipp;
			}

			$this->db->select('a.no_ipp');
			$this->db->from('warehouse_adjustment a');
			$this->db->where_in('a.kode_trans', $exp_no_po);
			$get_no_ipp_ware = $this->db->get()->result();
			foreach ($get_no_ipp_ware as $item_ipp_ware) {
				$no_ipp[] = $item_ipp_ware->no_ipp;
			}
			if (count($no_ipp) > 0) {
				$no_ipp = implode(',', $no_ipp);
			} else {
				$no_ipp = '';
			}

			$this->db->select('b.nama as nm_supplier');
			$this->db->from('tr_purchase_order a');
			$this->db->join('new_supplier b', 'b.kode_supplier = a.id_suplier', 'left');
			$this->db->where_in('a.no_po', explode(',', $no_ipp));
			$this->db->group_by('b.nama');
			$get_nm_supplier = $this->db->get()->result();
			foreach ($get_nm_supplier as $item_nm_supplier) {
				$nm_supplier[] = $item_nm_supplier->nm_supplier;
			}

			if (count($nm_supplier) > 0) {
				$nm_supplier = implode(', ', $nm_supplier);
			} else {
				$nm_supplier = '';
			}

			$status = '<div class="badge bg-yellow">Waiting</div>';
			// if($id_rec_invoice !== ''){
			$get_invoice_payment = $this->db->get_where('payment_approve', ['no_doc' => $item['id'], 'status' => 2])->result();
			if (count($get_invoice_payment) > 0) {
				$complete = 1;
				$status = '<div class="badge bg-green">Complete</div>';
			}
			// }

			$view = '<button type="button" class="btn btn-sm btn-info view_inc" data-id="' . $this->e($item['id']) . '"><i class="fa fa-eye"></i></button>';
			if ($kode_supplier !== '') {
				if (strpos($nm_supplier, $get_supplier->nama) !== false) {
					$hasil .= '<tr>';
					$hasil .= '<td style="text-align: center;">' . $no . '</td>';
					$hasil .= '<td style="text-align: center;">' . $this->e($item['id']) . '</td>';
					$hasil .= '<td style="text-align: center;">' . date('d F Y', strtotime($item['invoice_date'])) . '</td>';
					$hasil .= '<td>' . $this->e($nm_supplier) . '</td>';
					$hasil .= '<td style="text-align: center;">' . $status . '</td>';
					$hasil .= '<td style="text-align: center;">' . $view . '</td>';
					$hasil .= '</tr>';
					$no++;
				}
			} else {
				$hasil .= '<tr>';
				$hasil .= '<td style="text-align: center;">' . $no . '</td>';
				$hasil .= '<td style="text-align: center;">' . $this->e($item['id']) . '</td>';
				$hasil .= '<td style="text-align: center;">' . date('d F Y', strtotime($item['invoice_date'])) . '</td>';
				$hasil .= '<td>' . $this->e($nm_supplier) . '</td>';
				$hasil .= '<td style="text-align: center;">' . $status . '</td>';
				$hasil .= '<td style="text-align: center;">' . $view . '</td>';
				$hasil .= '</tr>';
				$no++;
			}
		}
		$hasil .= '
            </tbody>
        </table>
		';

		echo $hasil;
	}

	public function search_dp()
	{
		$this->auditedPage(__FUNCTION__, 'pencarian tagihan DP', 'renderSearchDp');
	}

	private function renderSearchDp()
	{
		$supplier = $this->input->post('kode_supplier');
		if (!is_string($supplier) || ($supplier !== '' && !$this->validId($supplier))) return array('reason' => 'invalid_input');
		$kode_supplier = $this->input->post('kode_supplier');

		$this->db->select('a.*, b.nm_lengkap, c.nama as nm_supplier, IF(SUM(d.persen_dp) IS NULL, 0, SUM(d.persen_dp)) as ttl_persen_dp, e.id as id_top, e.progress, e.nilai as nilai_top, e.keterangan as keterangan_top');
		$this->db->from('tr_purchase_order a');
		$this->db->join('users b', 'b.id_user = a.created_by', 'left');
		$this->db->join('new_supplier c', 'c.kode_supplier = a.id_suplier', 'left');
		$this->db->join('tr_top_po e', 'e.no_po = a.no_po');
		$this->db->join('tr_invoice_po d', 'd.no_po = a.no_surat AND d.id_top = e.id', 'left');
		$this->db->where('e.group_top', 76);
		$this->db->where('a.status', '2');
		$this->db->where('a.alur_versi !=', 2);
		$this->db->order_by('a.created_on', 'desc');
		if ($kode_supplier !== '') {
			$this->db->where('a.id_suplier', $kode_supplier);
		}
		$this->db->group_by('e.id');
		$get_list_po = $this->db->get()->result_array();

		$hasil = '
			<table class="table table-bordered table_req_pay_dp">
            <thead class="bg-green">
                <tr>
					<th class="text-center">No</th>
					<th class="text-center">No. PO</th>
					<th class="text-center">No. Purchase Invoice</th>
					<th class="text-center">No. Invoice</th>
					<th class="text-center">Nama Supplier</th>
					<th class="text-center">Tanggal PO</th>
					<th class="text-center">Keterangan</th>
					<th class="text-center">Created By</th>
					<th class="text-center">Status</th>
					<th class="text-center">Action</th>
				</tr>
            </thead>
            <tbody>
			';

		// $no_po = [];
		// foreach ($get_list_po as $item) {
		// 	$get_no_po = $this->db->query("SELECT a.no_surat FROM tr_purchase_order a WHERE a.no_po IN ('" . str_replace(",", "','", $item['no_ipp']) . "')")->result();
		// 	if (!empty($get_no_po)) {
		// 		$list_no_po = [];
		// 		foreach ($get_no_po as $item_no_po) {
		// 			$list_no_po[] = $item_no_po->no_surat;
		// 		}

		// 		if (!empty($list_no_po)) {
		// 			$list_no_po = implode(', ', $list_no_po);

		// 			$no_po[$item['kode_trans']] = $list_no_po;
		// 		} else {
		// 			$no_po[$item['kode_trans']] = '';
		// 		}
		// 	} else {
		// 		$no_po[$item['kode_trans']] = '';
		// 	}
		// }

		// $total_invoice = [];
		// foreach ($get_list_po as $item) {
		// 	$get_total_invoice = $this->db->select('total_invoice')->get_where('tr_invoice_po', ['no_po' => $item['kode_trans']])->row();
		// 	if (!empty($get_total_invoice)) {
		// 		$total_invoice[$item['kode_trans']] = $get_total_invoice->total_invoice;
		// 	} else {
		// 		$total_invoice[$item['kode_trans']] = 0;
		// 	}
		// }

		$no = 1;
		foreach ($get_list_po as $item) {

			$sts = '<div class="badge bg-blue">Waiting</div>';
			$close = 0;
			if ($item['ttl_persen_dp'] == $item['progress']) {
				$sts = '<div class="badge bg-green">Complete</div>';
				$close = 1;
			} else {
				if ($item['ttl_persen_dp'] > 0 && $item['ttl_persen_dp'] < 100) {
					$sts = '<div class="badge bg-yellow">Partial</div>';
				}
			}

			$get_incoming = $this->db->get_where('tr_incoming_check', ['no_ipp' => $item['no_po']])->result();
			$arr_id_incoming = [];

			foreach ($get_incoming as $item_incoming) {
				$arr_id_incoming[] = $item_incoming->kode_trans;
			}

			if (!empty($arr_id_incoming)) {
				$this->db->select('count(a.no_po) as num_po');
				$this->db->from('tr_invoice_po a');
				$this->db->where_in('a.no_po', $arr_id_incoming);
				$num_invoice = $this->db->get()->row();

				if ($num_invoice->num_po > 0) {
					$sts = '<div class="badge bg-green">Complete</div>';
					$close = 1;
				}
			}



			$view_btn = '';
			$req_pay_btn = '<button type="button" class="btn btn-sm btn-primary req_app" style="margin-left: 0.5rem" title="Request Payment" data-no_po="' . $this->e($item['no_surat']) . '" data-id_top="' . $this->e($item['id_top']) . '" data-tipe="dp"><i class="fa fa-arrow-up"></i></button>';
			if ($close == 1) {
				$get_invoice = $this->db->select('id')->get_where('tr_invoice_po', ['no_po' => $item['no_surat'], 'id_top' => $item['id_top']])->row_array();

				$view_btn = '<button type="button" class="btn btn-sm btn-info view" data-id="' . $this->e($get_invoice['id']) . '" data-id_top="' . $this->e($get_invoice['id_top']) . '" data-tipe="dp" title="view"><i class="fa fa-eye"></i></button>';
				$req_pay_btn = '';
			}

			$list_dp_btn = '';
			// if($item['ttl_persen_dp'] > 0) {
			//     $list_dp_btn = '<button type="button" class="btn btn-sm btn-warning list_dp" data-no_po="'.$item['no_po'].'" style="margin-left: 0.5rem"><i class="fa fa-list"></i></button>';
			// }

			$no_purchase_invoice = [];
			$no_invoice = [];

			$get_invoice = $this->db->select('a.*')
				->from('tr_invoice_po a')
				->where('a.id_top', $item['id_top'])
				->like('a.no_po', $item['no_surat'])
				->get()
				->result();

			foreach ($get_invoice as $item_invoice) {
				$no_purchase_invoice[] = str_replace(',', '', $item_invoice->id);
				$no_invoice[] = str_replace(',', '', $item_invoice->invoice_no);
			}

			if (!empty($no_purchase_invoice)) {
				$no_purchase_invoice = implode(', ', $no_purchase_invoice);
			} else {
				$no_purchase_invoice = '';
			}

			if (!empty($no_invoice)) {
				$no_invoice = implode(', ', $no_invoice);
			} else {
				$no_invoice = '';
			}

			$hasil .= '<tr>';
			$hasil .= '<td class="text-center">' . $no . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['no_surat']) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($no_purchase_invoice) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($no_invoice) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['nm_supplier']) . '</td>';
			$hasil .= '<td class="text-center">' . date('d F Y', strtotime($item['tanggal'])) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['keterangan_top']) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['nm_lengkap']) . '</td>';
			$hasil .= '<td class="text-center">' . $sts . '</td>';
			$hasil .= '<td style="text-align: center;">' . $view_btn . $req_pay_btn . $list_dp_btn . '</td>';
			$hasil .= '</tr>';

			$no++;
		}
		$hasil .= '
            </tbody>
        </table>
		';

		echo $hasil;
	}

	public function search_pro()
	{
		$this->auditedPage(__FUNCTION__, 'pencarian tagihan progress', 'renderSearchPro');
	}

	private function renderSearchPro()
	{
		$supplier = $this->input->post('kode_supplier');
		if (!is_string($supplier) || ($supplier !== '' && !$this->validId($supplier))) return array('reason' => 'invalid_input');
		$kode_supplier = $this->input->post('kode_supplier');

		$this->db->select('a.*, b.nm_lengkap, c.nama as nm_supplier, IF(SUM(d.persen_dp) IS NULL, 0, SUM(d.persen_dp)) as ttl_persen_dp, e.id as id_top, e.progress, e.nilai as nilai_top, e.keterangan as keterangan_top');
		$this->db->from('tr_purchase_order a');
		$this->db->join('users b', 'b.id_user = a.created_by', 'left');
		$this->db->join('new_supplier c', 'c.kode_supplier = a.id_suplier', 'left');
		$this->db->join('tr_top_po e', 'e.no_po = a.no_po');
		$this->db->join('tr_invoice_po d', 'd.no_po = a.no_surat AND d.id_top = e.id', 'left');
		$this->db->where('e.group_top', 77);
		$this->db->where('a.status', '2');
		$this->db->where('a.alur_versi !=', 2);
		$this->db->order_by('a.created_on', 'desc');
		if ($kode_supplier !== '') {
			$this->db->where('a.id_suplier', $kode_supplier);
		}
		$this->db->group_by('e.id');
		$get_list_po = $this->db->get()->result_array();

		$hasil = '
			<table class="table table-bordered table_req_pay_pro">
            <thead class="bg-yellow">
                <tr>
					<th class="text-center">No</th>
					<th class="text-center">No. PO</th>
					<th class="text-center">No. Purchase Invoice</th>
					<th class="text-center">No. Invoice</th>
					<th class="text-center">Nama Supplier</th>
					<th class="text-center">Tanggal PO</th>
					<th class="text-center">Keterangan</th>
					<th class="text-center">Created By</th>
					<th class="text-center">Status</th>
					<th class="text-center">Action</th>
				</tr>
            </thead>
            <tbody>
			';

		// $no_po = [];
		// foreach ($get_list_po as $item) {
		// 	$get_no_po = $this->db->query("SELECT a.no_surat FROM tr_purchase_order a WHERE a.no_po IN ('" . str_replace(",", "','", $item['no_ipp']) . "')")->result();
		// 	if (!empty($get_no_po)) {
		// 		$list_no_po = [];
		// 		foreach ($get_no_po as $item_no_po) {
		// 			$list_no_po[] = $item_no_po->no_surat;
		// 		}

		// 		if (!empty($list_no_po)) {
		// 			$list_no_po = implode(', ', $list_no_po);

		// 			$no_po[$item['kode_trans']] = $list_no_po;
		// 		} else {
		// 			$no_po[$item['kode_trans']] = '';
		// 		}
		// 	} else {
		// 		$no_po[$item['kode_trans']] = '';
		// 	}
		// }

		// $total_invoice = [];
		// foreach ($get_list_po as $item) {
		// 	$get_total_invoice = $this->db->select('total_invoice')->get_where('tr_invoice_po', ['no_po' => $item['kode_trans']])->row();
		// 	if (!empty($get_total_invoice)) {
		// 		$total_invoice[$item['kode_trans']] = $get_total_invoice->total_invoice;
		// 	} else {
		// 		$total_invoice[$item['kode_trans']] = 0;
		// 	}
		// }

		$no = 1;
		foreach ($get_list_po as $item) {

			$sts = '<div class="badge bg-blue">Waiting</div>';
			$close = 0;
			if ($item['ttl_persen_dp'] == $item['progress']) {
				$sts = '<div class="badge bg-green">Complete</div>';
				$close = 1;
			} else {
				if ($item['ttl_persen_dp'] > 0 && $item['ttl_persen_dp'] < 100) {
					$sts = '<div class="badge bg-yellow">Partial</div>';
				}
			}

			$get_incoming = $this->db->get_where('tr_incoming_check', ['no_ipp' => $item['no_po']])->result();
			$arr_id_incoming = [];

			foreach ($get_incoming as $item_incoming) {
				$arr_id_incoming[] = $item_incoming->kode_trans;
			}

			if (!empty($arr_id_incoming)) {
				$this->db->select('count(a.no_po) as num_po');
				$this->db->from('tr_invoice_po a');
				$this->db->where_in('a.no_po', $arr_id_incoming);
				$num_invoice = $this->db->get()->row();

				if ($num_invoice->num_po > 0) {
					$sts = '<div class="badge bg-green">Complete</div>';
					$close = 1;
				}
			}



			$view_btn = '';
			$req_pay_btn = '<button type="button" class="btn btn-sm btn-primary req_app" style="margin-left: 0.5rem" title="Request Payment" data-no_po="' . $this->e($item['no_surat']) . '" data-id_top="' . $this->e($item['id_top']) . '" data-tipe="dp"><i class="fa fa-arrow-up"></i></button>';
			if ($close == 1) {
				$get_invoice = $this->db->select('id')->get_where('tr_invoice_po', ['no_po' => $item['no_surat'], 'id_top' => $item['id_top']])->row_array();

				$view_btn = '<button type="button" class="btn btn-sm btn-info view" data-id="' . $this->e($get_invoice['id']) . '" data-id_top="' . $this->e($get_invoice['id_top']) . '" data-tipe="dp" title="view"><i class="fa fa-eye"></i></button>';
				$req_pay_btn = '';
			}

			$list_dp_btn = '';
			// if($item['ttl_persen_dp'] > 0) {
			//     $list_dp_btn = '<button type="button" class="btn btn-sm btn-warning list_dp" data-no_po="'.$item['no_po'].'" style="margin-left: 0.5rem"><i class="fa fa-list"></i></button>';
			// }
			$no_purchase_invoice = [];
			$no_invoice = [];

			$get_invoice = $this->db->select('a.*')
				->from('tr_invoice_po a')
				->where('a.id_top', $item['id_top'])
				->like('a.no_po', $item['no_surat'])
				->get()
				->result();

			foreach ($get_invoice as $item_invoice) {
				$no_purchase_invoice[] = str_replace(',', '', $item_invoice->id);
				$no_invoice[] = str_replace(',', '', $item_invoice->invoice_no);
			}

			if (!empty($no_purchase_invoice)) {
				$no_purchase_invoice = implode(', ', $no_purchase_invoice);
			} else {
				$no_purchase_invoice = '';
			}

			if (!empty($no_invoice)) {
				$no_invoice = implode(', ', $no_invoice);
			} else {
				$no_invoice = '';
			}

			$hasil .= '<tr>';
			$hasil .= '<td class="text-center">' . $no . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['no_surat']) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($no_purchase_invoice) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($no_invoice) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['nm_supplier']) . '</td>';
			$hasil .= '<td class="text-center">' . date('d F Y', strtotime($item['tanggal'])) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['keterangan_top']) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['nm_lengkap']) . '</td>';
			$hasil .= '<td class="text-center">' . $sts . '</td>';
			$hasil .= '<td style="text-align: center;">' . $view_btn . $req_pay_btn . $list_dp_btn . '</td>';
			$hasil .= '</tr>';

			$no++;
		}
		$hasil .= '
            </tbody>
        </table>
		';

		echo $hasil;
	}

	public function search_ret()
	{
		$this->auditedPage(__FUNCTION__, 'pencarian tagihan retensi', 'renderSearchRet');
	}

	private function renderSearchRet()
	{
		$supplier = $this->input->post('kode_supplier');
		if (!is_string($supplier) || ($supplier !== '' && !$this->validId($supplier))) return array('reason' => 'invalid_input');
		$kode_supplier = $this->input->post('kode_supplier');

		$this->db->select('a.*, b.nm_lengkap, c.nama as nm_supplier, IF(SUM(d.persen_dp) IS NULL, 0, SUM(d.persen_dp)) as ttl_persen_dp, e.id as id_top, e.progress, e.nilai as nilai_top, e.keterangan as keterangan_top');
		$this->db->from('tr_purchase_order a');
		$this->db->join('users b', 'b.id_user = a.created_by', 'left');
		$this->db->join('new_supplier c', 'c.kode_supplier = a.id_suplier', 'left');
		$this->db->join('tr_top_po e', 'e.no_po = a.no_po');
		$this->db->join('tr_invoice_po d', 'd.no_po = a.no_surat AND d.id_top = e.id', 'left');
		$this->db->where('e.group_top', 78);
		$this->db->where('a.status', '2');
		$this->db->where('a.alur_versi !=', 2);
		$this->db->order_by('a.created_on', 'desc');
		if ($kode_supplier !== '') {
			$this->db->where('a.id_suplier', $kode_supplier);
		}
		$this->db->group_by('e.id');
		$get_list_po = $this->db->get()->result_array();

		$hasil = '
			<table class="table table-bordered table_req_pay_ret">
            <thead class="bg-red">
                <tr>
					<th class="text-center">No</th>
					<th class="text-center">No. PO</th>
					<th class="text-center">No. Purchase Invoice</th>
					<th class="text-center">No. Invoice</th>
					<th class="text-center">Nama Supplier</th>
					<th class="text-center">Tanggal PO</th>
					<th class="text-center">Keterangan</th>
					<th class="text-center">Created By</th>
					<th class="text-center">Status</th>
					<th class="text-center">Action</th>
				</tr>
            </thead>
            <tbody>
			';

		// $no_po = [];
		// foreach ($get_list_po as $item) {
		// 	$get_no_po = $this->db->query("SELECT a.no_surat FROM tr_purchase_order a WHERE a.no_po IN ('" . str_replace(",", "','", $item['no_ipp']) . "')")->result();
		// 	if (!empty($get_no_po)) {
		// 		$list_no_po = [];
		// 		foreach ($get_no_po as $item_no_po) {
		// 			$list_no_po[] = $item_no_po->no_surat;
		// 		}

		// 		if (!empty($list_no_po)) {
		// 			$list_no_po = implode(', ', $list_no_po);

		// 			$no_po[$item['kode_trans']] = $list_no_po;
		// 		} else {
		// 			$no_po[$item['kode_trans']] = '';
		// 		}
		// 	} else {
		// 		$no_po[$item['kode_trans']] = '';
		// 	}
		// }

		// $total_invoice = [];
		// foreach ($get_list_po as $item) {
		// 	$get_total_invoice = $this->db->select('total_invoice')->get_where('tr_invoice_po', ['no_po' => $item['kode_trans']])->row();
		// 	if (!empty($get_total_invoice)) {
		// 		$total_invoice[$item['kode_trans']] = $get_total_invoice->total_invoice;
		// 	} else {
		// 		$total_invoice[$item['kode_trans']] = 0;
		// 	}
		// }

		$no = 1;
		foreach ($get_list_po as $item) {

			$sts = '<div class="badge bg-blue">Waiting</div>';
			$close = 0;
			if ($item['ttl_persen_dp'] == $item['progress']) {
				$sts = '<div class="badge bg-green">Complete</div>';
				$close = 1;
			} else {
				if ($item['ttl_persen_dp'] > 0 && $item['ttl_persen_dp'] < 100) {
					$sts = '<div class="badge bg-yellow">Partial</div>';
				}
			}

			$get_incoming = $this->db->get_where('tr_incoming_check', ['no_ipp' => $item['no_po']])->result();
			$arr_id_incoming = [];

			foreach ($get_incoming as $item_incoming) {
				$arr_id_incoming[] = $item_incoming->kode_trans;
			}

			if (!empty($arr_id_incoming)) {
				$this->db->select('count(a.no_po) as num_po');
				$this->db->from('tr_invoice_po a');
				$this->db->where_in('a.no_po', $arr_id_incoming);
				$num_invoice = $this->db->get()->row();

				if ($num_invoice->num_po > 0) {
					$sts = '<div class="badge bg-green">Complete</div>';
					$close = 1;
				}
			}



			$view_btn = '';
			$req_pay_btn = '<button type="button" class="btn btn-sm btn-primary req_app" style="margin-left: 0.5rem" title="Request Payment" data-no_po="' . $this->e($item['no_surat']) . '" data-id_top="' . $this->e($item['id_top']) . '" data-tipe="dp"><i class="fa fa-arrow-up"></i></button>';
			if ($close == 1) {
				$get_invoice = $this->db->select('id')->get_where('tr_invoice_po', ['no_po' => $item['no_surat'], 'id_top' => $item['id_top']])->row_array();

				$view_btn = '<button type="button" class="btn btn-sm btn-info view" data-id="' . $this->e($get_invoice['id']) . '" data-id_top="' . $this->e($get_invoice['id_top']) . '" data-tipe="dp" title="view"><i class="fa fa-eye"></i></button>';
				$req_pay_btn = '';
			}

			$list_dp_btn = '';
			// if($item['ttl_persen_dp'] > 0) {
			//     $list_dp_btn = '<button type="button" class="btn btn-sm btn-warning list_dp" data-no_po="'.$item['no_po'].'" style="margin-left: 0.5rem"><i class="fa fa-list"></i></button>';
			// }
			$no_purchase_invoice = [];
			$no_invoice = [];

			$get_invoice = $this->db->select('a.*')
				->from('tr_invoice_po a')
				->where('a.id_top', $item['id_top'])
				->like('a.no_po', $item['no_surat'])
				->get()
				->result();

			foreach ($get_invoice as $item_invoice) {
				$no_purchase_invoice[] = str_replace(',', '', $item_invoice->id);
				$no_invoice[] = str_replace(',', '', $item_invoice->invoice_no);
			}

			if (!empty($no_purchase_invoice)) {
				$no_purchase_invoice = implode(', ', $no_purchase_invoice);
			} else {
				$no_purchase_invoice = '';
			}

			if (!empty($no_invoice)) {
				$no_invoice = implode(', ', $no_invoice);
			} else {
				$no_invoice = '';
			}

			$hasil .= '<tr>';
			$hasil .= '<td class="text-center">' . $no . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['no_surat']) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($no_purchase_invoice) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($no_invoice) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['nm_supplier']) . '</td>';
			$hasil .= '<td class="text-center">' . date('d F Y', strtotime($item['tanggal'])) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['keterangan_top']) . '</td>';
			$hasil .= '<td class="text-center">' . $this->e($item['nm_lengkap']) . '</td>';
			$hasil .= '<td class="text-center">' . $sts . '</td>';
			$hasil .= '<td style="text-align: center;">' . $view_btn . $req_pay_btn . $list_dp_btn . '</td>';
			$hasil .= '</tr>';

			$no++;
		}
		$hasil .= '
            </tbody>
        </table>
		';

		echo $hasil;
	}

	public function check_list_inc()
	{
		$this->auditedPage(__FUNCTION__, 'daftar incoming belum ditagih', 'renderCheckListInc', array(), false);
	}

	private function renderCheckListInc()
	{
		$get_list_inc = $this->db->query('
				SELECT
					a.kode_trans as kode_trans,
					a.no_ipp as no_ipp,
					a.inc_inv_create as inc_inv_create,
					a.tanggal as tanggal,
					"incoming material" as tipe_incoming
				FROM
					tr_incoming_check a
				WHERE
					a.checked = "Y"

				UNION ALL

				SELECT 
					a.kode_trans as kode_trans,
					a.no_ipp as no_ipp,
					a.inc_inv_create as inc_inv_create,
					a.tanggal as tanggal,
					a.category as tipe_incoming
				FROM
					warehouse_adjustment a
				WHERE
					a.category = "incoming stok" OR a.category = "incoming non rutin" OR a.category = "incoming asset"
			')->result_array();

		$no_po = [];
		foreach ($get_list_inc as $item) {
			$get_no_po = $this->db->query("SELECT a.no_surat FROM tr_purchase_order a WHERE a.no_po IN ('" . str_replace(",", "','", (string)$item['no_ipp']) . "') OR a.no_surat IN ('" . str_replace(",", "','", (string)$item['no_ipp']) . "')")->result();
			if (!empty($get_no_po)) {
				$list_no_po = [];
				foreach ($get_no_po as $item_no_po) {
					$list_no_po[] = $item_no_po->no_surat;
				}

				if (!empty($list_no_po)) {
					$list_no_po = implode(', ', $list_no_po);

					$no_po[$item['kode_trans']] = $list_no_po;
				} else {
					$no_po[$item['kode_trans']] = '';
				}
			} else {
				$no_po[$item['kode_trans']] = '';
			}
		}

		$total_invoice = [];
		foreach ($get_list_inc as $item) {
			$get_total_invoice = $this->db->select('total_invoice')->get_where('tr_invoice_po', ['no_po' => $item['kode_trans']])->row();
			if (!empty($get_total_invoice)) {
				$total_invoice[$item['kode_trans']] = $get_total_invoice->total_invoice;
			} else {
				if (($item['category'] ?? null) == 'incoming non rutin') {
					$this->db->select('SUM(a.total_harga) as ttl_harga');
					$this->db->from('tr_pr_detail_kasbon a');
					$this->db->where('a.id_kasbon', $item['no_ipp']);
					$get_total = $this->db->get()->row();

					$total_invoice[$item['kode_trans']] = $get_total->ttl_harga;
				} else if (($item['category'] ?? null) == 'incoming asset') {
					$this->db->select('SUM(a.harga_total) as ttl_harga');
					$this->db->from('dt_trans_po a');
					$this->db->join('tr_purchase_order b', 'b.no_po = a.no_po');
					$this->db->where('b.no_surat', $item['no_ipp']);
					$get_total = $this->db->get()->row();

					$total_invoice[$item['kode_trans']] = $get_total->ttl_harga;
				} else {
					$total_invoice[$item['kode_trans']] = 0;
				}
			}
		}

		$get_supplier = $this->db->get('new_supplier')->result();

		$this->template->set('list_inc', $get_list_inc);
		$this->template->set('no_po', $no_po);
		$this->template->set('total_invoice', $total_invoice);
		$this->template->set('list_supplier', $get_supplier);
		$this->template->render('check_list_inc');
	}

	public function check_invoice()
	{
		$this->auditedWrite(__FUNCTION__, 'Pilih incoming untuk receive invoice', 'runCheckInvoice');
	}

	private function runCheckInvoice()
	{
		$kode_trans = $this->input->post('kode_trans');
		$tipe = $this->input->post('tipe');
		if (!$this->validId($kode_trans) || !in_array($tipe, array('0', '1'), true)) return $this->rejectWrite('invalid_input');

		$key = ['kode_trans' => $kode_trans, 'id_user' => $this->auth->user_id()];
		if ($tipe === '1' && !$this->db->get_where('tr_incoming_check', ['kode_trans' => $kode_trans])->row()
			&& !$this->db->get_where('warehouse_adjustment', ['kode_trans' => $kode_trans])->row()) return $this->rejectWrite('not_found');

		$reason = $this->transact(function () use ($key, $tipe) {
			if ($tipe === '0') return (bool)$this->db->delete('tr_check_invoice', $key);
			if ($this->db->get_where('tr_check_invoice', $key)->result()) return true;
			return (bool)$this->db->insert('tr_check_invoice', $key);
		});
		return $this->respondStatus($reason, $kode_trans);
	}

	public function clear_checked_invoice()
	{
		$this->auditedWrite(__FUNCTION__, 'Kosongkan pilihan incoming', 'runClearCheckedInvoice');
	}

	private function runClearCheckedInvoice()
	{
		$reason = $this->transact(function () {
			return (bool)$this->db->delete('tr_check_invoice', ['id_user' => $this->auth->user_id()]);
		});
		return $this->respondStatus($reason, null);
	}

	public function checkCheckedInv()
	{
		$this->auditedPage(__FUNCTION__, 'jumlah incoming terpilih', 'renderCheckedInv', array());
	}

	private function renderCheckedInv()
	{
		$get_checked_invoice = $this->db->get_where('tr_check_invoice', ['id_user' => $this->auth->user_id()])->result();

		echo count($get_checked_invoice);
	}

	public function rec_invoice_btn()
	{
		$this->auditedPage(__FUNCTION__, 'form receive invoice terpilih', 'renderRecInvoice');
	}

	private function renderRecInvoice()
	{
		$get_checked_invoice = $this->db->select('kode_trans')->get_where('tr_check_invoice', ['id_user' => $this->auth->user_id()])->result();
		$no_incoming = [];
		foreach ($get_checked_invoice as $item) {
			// Nilai ini disambung ke SQL di bawah.
			if (!$this->validId($item->kode_trans)) return array('reason' => 'invalid_input');
			$no_incoming[] = $item->kode_trans;
		}
		if (empty($no_incoming)) return array('reason' => 'not_found');

		if (!empty($no_incoming)) {
			$incoming_no = implode(', ', $no_incoming);
		} else {
			$incoming_no = '';
		}

		$arr_no_po = [];
		$ppn_asli = 0;
		$get_no_po = $this->db->query("
			SELECT
				b.no_surat as surat_no,
				b.total_ppn as total_ppn,
				b.uang_muka,
				b.uang_muka_idr,
				b.kurs_terima_barang,
				b.matauang

			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
			WHERE
				a.id IN (SELECT aa.id_po_detail FROM tr_incoming_check_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
			GROUP BY b.no_surat

			UNION ALL

			SELECT
				b.no_surat as surat_no,
				b.total_ppn as total_ppn,
				b.uang_muka,
				b.uang_muka_idr,
				b.kurs_terima_barang,
				b.matauang
			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
			WHERE
				a.id IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
			GROUP BY b.no_surat

			UNION ALL

			SELECT
				a.no_pr as surat_no,
				0 as total_ppn,
				b.uang_muka,
				b.uang_muka_idr,
				b.kurs_terima_barang,
				'IDR' as matauang
			FROM
				rutin_non_planning_detail a
				JOIN rutin_non_planning_header b ON b.no_pengajuan = a.no_pengajuan
			WHERE
				a.id IN (SELECT aa.id_po_detail FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
			GROUP BY a.no_pr

			UNION ALL

			SELECT
				b.no_surat as surat_no,
				b.total_ppn as total_ppn,
				b.uang_muka,
				b.uang_muka_idr,
				b.kurs_terima_barang,
				b.matauang
			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
			WHERE
				b.no_surat IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "')) AND b.tipe = 'pr asset'
			GROUP BY b.no_surat
		")->result();

		foreach ($get_no_po as $item_no_po) {
			$arr_no_po[] = $item_no_po->surat_no;
			$ppn_asli += $item_no_po->total_ppn;
			$uang_muka = $item_no_po->uang_muka;
			$uang_muka_idr = $item_no_po->uang_muka_idr;
			$kurs_terima_barang = $item_no_po->kurs_terima_barang;
			if ($item_no_po->matauang == 'IDR') {
				$kurs_terima_barang = 1;
			}
		}

		$arrNmSupplier = [];
		$arrKdSupplier = [];
		$get_nm_supplier = $this->db->query("
			SELECT
				c.nama as nm_supplier,
				c.kode_supplier as kode_supplier
			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
				LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
			WHERE
				a.id IN (SELECT aa.id_po_detail FROM tr_incoming_check_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
				GROUP BY c.nama

			UNION ALL

			SELECT
				c.nama as nm_supplier,
				c.kode_supplier as kode_supplier
			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
				LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
			WHERE
				a.id IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
			GROUP BY c.nama

			UNION ALL

			SELECT
				c.nama as nm_supplier,
				c.kode_supplier as kode_supplier
			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
				LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
			WHERE
				b.no_surat IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
			GROUP BY c.nama
		")->result();
		foreach ($get_nm_supplier as $item_supplier) {
			$arrNmSupplier[] = $item_supplier->nm_supplier;
			$arrKdSupplier[] = $item_supplier->kode_supplier;
		}

		if (!empty($arrNmSupplier)) {
			$nm_supplier = implode(', ', $arrNmSupplier);
			$kode_supplier = implode(',', $arrKdSupplier);
		} else {
			$nm_supplier = '';
			$kode_supplier = '';
		}

		$arrCurrency = [];
		$get_currency = $this->db->query("
			SELECT
				b.matauang as currency
			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
			WHERE
				a.id IN (SELECT aa.id_po_detail FROM tr_incoming_check_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
			GROUP BY b.matauang

			UNION ALL

			SELECT
				b.matauang as currency
			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
			WHERE
				a.id IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
			GROUP BY b.matauang

			UNION ALL

			SELECT
				b.matauang as currency
			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
			WHERE
				b.no_surat IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
			GROUP BY b.matauang
		")->result();
		foreach ($get_currency as $item_currency) {
			if ($item_currency->currency !== '') {
				$arrCurrency[] = $item_currency->currency;
			}
		}

		if (!empty($arrCurrency)) {
			$currency = implode(', ', $arrCurrency);
		} else {
			$currency = '';
		}

		$value_dp = 0;
		$get_value_dp = $this->db->query("
			SELECT
				c.nilai as nilai_dp_material,
				0 as nilai_dp_stok
			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
				LEFT JOIN tr_top_po c ON c.no_po = b.no_po
			WHERE
				a.id IN (SELECT aa.id_po_detail FROM tr_incoming_check_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
			GROUP BY c.id

			UNION ALL

			SELECT
				0 as nilai_dp_material,
				c.nilai as nilai_dp_stok
			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
				LEFT JOIN tr_top_po c ON c.no_po = b.no_po
			WHERE
				a.id IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
			GROUP BY c.id

			UNION ALL

			SELECT
				0 as nilai_dp_material,
				c.nilai as nilai_dp_stok
			FROM
				dt_trans_po a
				JOIN tr_purchase_order b ON b.no_po = a.no_po
				LEFT JOIN tr_top_po c ON c.no_po = b.no_po
			WHERE
				b.no_surat IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "'))
			GROUP BY c.id
		")->result();
		foreach ($get_value_dp as $item_dp) {
			$value_dp += ($item_dp->nilai_dp_material + $item_dp->nilai_dp_stok);
		}

		$total_invoice = 0;
		$get_ttl_invoice = $this->db->query("
			SELECT
				c.qty_oke as qty_oke,
				b.hargasatuan as hargasatuan
			FROM
				tr_incoming_check_detail a
				JOIN dt_trans_po b ON b.id = a.id_po_detail
				JOIN tr_checked_incoming_detail c ON c.kode_trans = a.kode_trans AND c.id_material = a.id_material
			WHERE
				a.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "')
			
			UNION ALL

			SELECT
				a.qty_oke as qty_oke,
				b.hargasatuan as hargasatuan
			FROM
				warehouse_adjustment_detail a
				JOIN dt_trans_po b ON b.id = a.no_ipp
				LEFT JOIN warehouse_adjustment c ON c.kode_trans = a.kode_trans
			WHERE
				a.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "')  AND
				c.category = 'incoming stok'

			UNION ALL

			SELECT
				a.qty_oke as qty_oke,
				b.harga as hargasatuan
			FROM
				warehouse_adjustment_detail a
				JOIN tr_pr_detail_kasbon b ON b.id_detail = a.id_po_detail AND b.id_kasbon = a.no_ipp
				LEFT JOIN warehouse_adjustment c ON c.kode_trans = a.kode_trans
			WHERE
				a.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "') AND 
				c.category = 'incoming non rutin'

			UNION ALL

			SELECT
				a.qty_oke as qty_oke,
				d.hargasatuan as hargasatuan
			FROM
				warehouse_adjustment_detail a
				JOIN tr_purchase_order b ON b.no_surat = a.no_ipp
				JOIN dt_trans_po d ON d.no_po = b.no_po AND a.nm_material = d.namamaterial
				LEFT JOIN warehouse_adjustment c ON c.kode_trans = a.kode_trans
			WHERE
				a.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "')  AND
				c.category = 'incoming asset'
		")->result();

		// print_r($this->db->error($get_ttl_invoice));
		// exit;
		foreach ($get_ttl_invoice as $item_ttl_invoice) {
			$total_invoice += ($item_ttl_invoice->hargasatuan * $item_ttl_invoice->qty_oke);
		}

		$nilai_disc = 0;
		$get_nilai_disc = $this->db->query("
			SELECT
				d.qty_oke,
				b.hargasatuan,
				b.persen_disc as persen_disc_item,
				c.persen_disc as persen_disc_po
			FROM
				tr_incoming_check_detail a
				JOIN dt_trans_po b ON b.id = a.id_po_detail
				JOIN tr_purchase_order c ON c.no_po = b.no_po
				JOIN tr_checked_incoming_detail d ON d.kode_trans = a.kode_trans AND d.id_material = a.id_material
			WHERE
				a.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "')
		")->result();
		foreach ($get_nilai_disc as $item_nilai_disc) {
			if ($item_nilai_disc->persen_disc_item > 0) {
				$persen_disc = $item_nilai_disc->persen_disc_item;
			} else {
				$persen_disc = $item_nilai_disc->persen_disc_po;
			}

			$nilai_awal = ($item_nilai_disc->hargasatuan * $item_nilai_disc->qty_oke);
			$nilai_disc += (($nilai_awal) * $persen_disc / 100);
		}

		$get_nilai_disc_stok = $this->db->query("
			SELECT
				a.qty_oke,
				b.hargasatuan,
				b.persen_disc as persen_disc_item,
				c.persen_disc as persen_disc_po
			FROM
				warehouse_adjustment_detail a
				JOIN dt_trans_po b ON b.id = a.no_ipp
				JOIN tr_purchase_order c ON c.no_po = b.no_po
				JOIN tr_checked_incoming_detail d ON d.kode_trans = a.kode_trans AND d.id_material = a.id_material
			WHERE
				a.kode_trans IN ('" . str_replace(",", "','", implode(',', $no_incoming)) . "')
		")->result();
		foreach ($get_nilai_disc_stok as $item_nilai_disc) {
			if ($item_nilai_disc->persen_disc_item > 0) {
				$persen_disc = $item_nilai_disc->persen_disc_item;
			} else {
				$persen_disc = $item_nilai_disc->persen_disc_po;
			}

			$nilai_awal = ($item_nilai_disc->hargasatuan * $item_nilai_disc->qty_oke);
			$nilai_disc += (($nilai_awal) * $persen_disc / 100);
		}

		if ($nilai_disc <= 0) {
			$this->db->select('a.qty_oke, c.hargasatuan, c.persen_disc as persen_disc_item, b.persen_disc as persen_disc_po');
			$this->db->from('warehouse_adjustment_detail a');
			$this->db->join('tr_purchase_order b', 'b.no_surat = a.no_ipp');
			$this->db->join('dt_trans_po c', 'c.no_po = b.no_po AND c.namamaterial = a.nm_material', 'left');
			$this->db->where_in('a.kode_trans', $no_incoming);
			$get_nilai_disc_asset = $this->db->get()->result();

			// print_r($this->db->last_query());
			// exit;

			foreach ($get_nilai_disc_asset as $item_nilai_disc) {
				if ($item_nilai_disc->persen_disc_item > 0) {
					$persen_disc = $item_nilai_disc->persen_disc_item;
				} else {
					$persen_disc = $item_nilai_disc->persen_disc_po;
				}

				$nilai_awal = ($item_nilai_disc->hargasatuan * $item_nilai_disc->qty_oke);
				$nilai_disc += (($nilai_awal) * $persen_disc / 100);
			}
		}

		$nilai_ppn = ((($total_invoice * $kurs_terima_barang) - $uang_muka_idr) * 11 / 100);
		if ($ppn_asli <= 0) {
			$nilai_ppn = 0;
		}
		$nilai_req_payment = (($total_invoice * $kurs_terima_barang) + $nilai_ppn - $nilai_disc - $value_dp);

		$data = [
			'no_incoming' => $no_incoming,
			'incoming_no' => $incoming_no,
			'nm_supplier' => $nm_supplier,
			'kode_supplier' => $kode_supplier,
			'currency' => $currency,
			'value_dp' => $uang_muka_idr,
			'total_invoice' => ($total_invoice * $kurs_terima_barang),
			'nilai_disc' => $nilai_disc,
			'nilai_ppn' => $nilai_ppn,
			'nilai_req_payment' => $nilai_req_payment,
			'no_po' => $arr_no_po
		];

		$this->template->set('results', $data);
		$this->template->render('add_inc');
	}

	// public function list_dp(){
	// 	$no_po = $this->input->post('no_po');

	// 	$get_po_dp = $this->db->get_where()
	// }


}
