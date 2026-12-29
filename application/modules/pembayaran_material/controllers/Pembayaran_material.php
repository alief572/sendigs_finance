<?php
defined('BASEPATH') or exit('No direct script access allowed');
require_once dirname(__DIR__).'/libraries/Payment_journal_validator.php';
require_once dirname(__DIR__).'/libraries/Rp_transfer_payment.php';
require_once dirname(__DIR__).'/libraries/Bbk_voucher.php';
$data_status = array();
class Pembayaran_material extends Admin_Controller
{
	protected $viewPermission   = 'Incoming_Stok.View';
	protected $addPermission    = 'Incoming_Stok.Add';
	protected $managePermission = 'Incoming_Stok.Manage';
	protected $deletePermission = 'Incoming_Stok.Delete';

	protected $data_status;
	private $auditQueriesOk = true;

	/**
	 * Keterangan jurnal Payment harus berakhiran nomor voucher. Preview form memberi akhiran id approval (voucher belum ada
	 * saat itu), jadi id approval di ujung dibuang dan diganti voucher. Referensi yang bukan id approval terpilih (mis. no_doc
	 * RPC/PHP) tetap diperlakukan seperti semula.
	 */
	private function paymentJournalDescription($description, $reference, array $selectedIds, $voucher)
	{
		$description = (string) $description;
		if ($reference === null || $reference === '') { return $description; }
		$reference = (string) $reference;
		// $voucher null = alias identitas tidak tersedia: akhiran id approval dipertahankan karena itu bukti relasi satu-satunya.
		if ($voucher !== null && in_array($reference, $selectedIds, true) && $reference !== (string) $voucher) {
			$suffix = ' - ' . $reference;
			if (substr($description, -strlen($suffix)) === $suffix) { $description = substr($description, 0, -strlen($suffix)); }
			$reference = (string) $voucher;
		}
		$suffix = ' - ' . $reference;
		return strpos($description, $suffix) === false ? $description . $suffix : $description;
	}

	/**
	 * Satu alias per baris Payment (pola Payment_identity_repair::project): identitas approval tidak lagi bergantung pada
	 * akhiran keterangan. Ditulis dalam transaksi simpan yang sama; gagal = seluruh simpan dibatalkan.
	 */
	private function writePaymentAliases($voucher, array $approvalIds)
	{
		$rows = (new Payment_reference($this))->rows($voucher);
		if (!$rows) { throw new RuntimeException('Alias Payment tidak dapat dibuat: baris jurnal tidak ditemukan.'); }
		$run = bin2hex(random_bytes(16)); $now = date('Y-m-d H:i:s');
		$ids = json_encode(array_values(array_map('strval', $approvalIds)));
		$aliases = array();
		foreach ($rows as $row) {
			$aliases[] = array('run_id' => $run, 'journal_id' => $row['id'], 'original_no_transaksi' => $voucher, 'voucher' => $voucher,
				'approval_ids' => $ids, 'active' => 1, 'created_at' => $now);
		}
		$this->auditWrite($this->db->insert_batch('tr_jurnal_payment_reference_aliases', $aliases));
	}

	private $activity;

	private function beginAudit($method, $data = array(), $keys = array())
	{
		$this->auditQueriesOk = true;
		$this->load->library('Module_audit_recorder');
		$started = $this->module_audit_recorder->begin('pembayaran_material', $method,
			array('data' => $this->auditSafeData($data)), array_unique(array_merge(array_keys($data), $keys, array('reason', 'outcome'))));
		$this->activity = null;
		if ($started) { $this->startActivity($method, $data); }
		return $started;
	}

	private function completeAudit($message, $status, $data = array())
	{
		return $this->module_audit_recorder->complete($message, $status,
			array('data' => $this->auditSafeData($data), 'sql' => null) + $this->activityContext($status, $data));
	}

	/** Activity Log: kegagalan di sini tidak boleh mengganggu proses bisnis. */
	private function startActivity($method, $data)
	{
		try {
			require_once dirname(__DIR__) . '/libraries/Payment_activity.php';
			$activity = new Payment_activity(function () {
				if (!isset($this->load) || !method_exists($this->load, 'database')) { throw new RuntimeException('Audit reader unavailable'); }
				$reader = $this->load->database('default', true);
				// Foto tidak boleh memakai koneksi transaksi bisnis.
				if ($reader === ($this->db ?? null)) { throw new RuntimeException('Audit reader unavailable'); }
				return $reader;
			});
			$activity->begin($method, $data, $_POST);
			$this->activity = $activity;
		} catch (Throwable $error) {
			log_message('error', 'Pembayaran: activity log tidak tersedia.');
		}
	}

	private function activityContext($status, $data)
	{
		try {
			return $this->activity ? $this->activity->finish($status, $data) : array();
		} catch (Throwable $error) {
			log_message('error', 'Pembayaran: activity log tidak tersedia.');
			return array();
		}
	}

	private function auditFilters()
	{
		$search = $this->input->post('search');
		$data = array('start' => (int) $this->input->post('start'), 'length' => (int) $this->input->post('length'),
			'search_present' => !empty(is_array($search) ? ($search['value'] ?? '') : $search));
		$jenis = $this->input->post('jenis_payment');
		if (is_scalar($jenis) && in_array((string) $jenis, array('1', '2'), true)) { $data['jenis_payment'] = (int) $jenis; }
		$order = $this->input->post('order');
		if (is_array($order) && isset($order[0]) && is_array($order[0])) {
			$column = $order[0]['column'] ?? null;
			$direction = $order[0]['dir'] ?? null;
			if (is_scalar($column) && ctype_digit((string) $column) && (int) $column <= 5) { $data['sort_column'] = (int) $column; }
			if (is_string($direction) && in_array(strtolower($direction), array('asc', 'desc'), true)) { $data['sort_direction'] = strtolower($direction); }
		}
		return $data;
	}

	private function auditSafeData($data)
	{
		$out = array();
		foreach ($data as $key => $value) {
			if (is_array($value)) {
				$out[$key] = array();
				foreach (array_slice($value, 0, 100) as $item) {
					if (is_scalar($item)) { $out[$key][] = is_string($item) ? mb_strcut($item, 0, 120, 'UTF-8') : $item; }
				}
			} elseif (is_scalar($value) || $value === null) {
				$out[$key] = is_string($value) ? mb_substr($value, 0, 512, 'UTF-8') : $value;
			}
		}
		return $out;
	}

	private function auditQuery($query)
	{
		$error = $this->db->error();
		$this->auditQueriesOk = $this->auditQueriesOk && $query !== false && empty($error['code']);
		if ($query === false) { throw new RuntimeException('Payment query failed'); }
		return $query;
	}

	private function auditWrite($result)
	{
		$this->auditQuery($result);
		if (!$this->auditQueriesOk || $result === false) { throw new RuntimeException('Payment write failed'); }
		return $result;
	}

	private function auditUpdate($table, $data, $where)
	{
		return $this->auditWrite($this->db->update($table, $data, $where));
	}

	private function auditCommit()
	{
		if (!$this->auditQueriesOk || !$this->db->trans_status() || !$this->db->trans_commit()) {
			$this->db->trans_rollback();
			return false;
		}
		return true;
	}

	public function __construct()
	{
		parent::__construct();
		$this->load->library(array('upload', 'Image_lib'));
		$this->load->model(array(
			'pembayaran_material/master_model',
			'pembayaran_material/Pembayaran_material_model',
			'all/All_model',
			'pembayaran_material/Jurnal_model'
		));
		$this->data_status = array('0' => 'Pengajuan', '1' => 'Approve', '2' => 'Selesai');
	}
	//==================================================================================================================
	//==================================================REQUEST PEMBAYARAN==============================================
	//==================================================================================================================
	function index()
	{
		$this->beginAudit(__FUNCTION__, array(), array('row_count'));
		$data_Group			= $this->master_model->getArray('groups', array(), 'id', 'name');
		$this->auditQuery($data_Group);
		$materialOk = true; $nonmaterialOk = true;
		$data_list = $this->pembayaran_material_model->get_data_json_request_payment('', $materialOk);
		$data_listnm = $this->pembayaran_material_model->get_data_json_request_payment_nm('', $nonmaterialOk);
		$this->auditQueriesOk = $this->auditQueriesOk && $materialOk && $nonmaterialOk;
		$data = array(
			'title'			=> 'Indeks Of Request Payment',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'results'		=> $data_list,
			'resultsnm'		=> $data_listnm,
			'data_status'	=> $this->data_status
		);
		history('View Request Payment');
		$this->load->view('Pembayaran_material/index_request_payment', $data);
		$this->completeAudit('Membuka daftar request pembayaran material', $this->auditQueriesOk ? 1 : 0,
			array('row_count' => count($data_list) + count($data_listnm)));
	}


	public function request_payment_save()
	{
		$this->beginAudit(__FUNCTION__, array(), array('request_id', 'request_number', 'transaction_type', 'item_count'));
		$id_req = $this->input->post("id_req");
		$request_date = $this->input->post("request_date");
		$no_po = $this->input->post("no_po");
		$id_supplier = $this->input->post("id_supplier");
		$nilai_ppn = $this->input->post("nilai_ppn");
		$curs_header = $this->input->post("curs_header");
		$nilai_total = $this->input->post("nilai_total");
		$total_bayar = $this->input->post("total_bayar");
		$po_belum_dibayar = $this->input->post("po_belum_dibayar");
		$sisa_dp = $this->input->post("sisa_dp");
		$no_request = $this->input->post("no_request");
		$no_invoice = $this->input->post("no_invoice");
		$nilai_invoice = $this->input->post("nilai_invoice");
		$keterangan = $this->input->post("keterangan");
		$potongan_dp = $this->input->post("potongan_dp");
		$potongan_claim = $this->input->post("potongan_claim");
		$keterangan_potongan = $this->input->post("keterangan_potongan");
		$request_payment = $this->input->post("request_payment");
		$invoice_ppn = $this->input->post("invoice_ppn");
		$nilai_pph_invoice = $this->input->post("nilai_pph_invoice");
		$nilai_po_invoice = $this->input->post("nilai_po_invoice");
		$tipe = $this->input->post("tipe");
		$tipetrans = $this->input->post("tipetrans");
		$payfor = $this->input->post("payfor");
		$coa_pph = $this->input->post("coa_pph");
		$bank_transfer = $this->input->post("bank_transfer");

		$data_session	= $this->session->userdata;
		$Username 		= $this->session->userdata['ORI_User']['username'];
		$dateTime		= date('Y-m-d H:i:s');

		if (!is_scalar($id_req) || trim((string) $id_req) === '' || ($payfor !== null && !is_array($payfor))) {
			$this->completeAudit('Edit request pembayaran gagal', 0, array('reason' => 'invalid_input'));
			echo json_encode(array('save' => false)); return;
		}
		try {
			$table = $tipetrans == '2' ? 'purchase_order_request_payment_nm' : 'purchase_order_request_payment';
			$source = $this->auditQuery($this->db->get_where($table, array('id' => $id_req)))->row();
			if (!$source) { throw new RuntimeException('Missing payment source'); }
			if (!$this->db->trans_begin()) { throw new RuntimeException('Payment transaction unavailable'); }
			$dataheader =  array(
				'nilai_po_invoice' => $nilai_po_invoice,
				'nilai_pph_invoice' => $nilai_pph_invoice,
				'request_payment' => $request_payment,
				'request_date' => $request_date,
				'no_invoice' => $no_invoice,
				'nilai_invoice' => $nilai_invoice,
				'keterangan' => $keterangan,
				'tipe' => $tipe,
				'invoice_ppn' => $invoice_ppn,
				'potongan_dp' => $potongan_dp,
				'potongan_claim' => $potongan_claim,
				'keterangan_potongan' => $keterangan_potongan,
				'coa_pph' => $coa_pph,
				'bank_transfer' => $bank_transfer,
				'modified_on' => date('Y-m-d H:i:s'),
				'modified_by' => $Username
			);
			if ($tipetrans == "2") {
				$this->auditUpdate('purchase_order_request_payment_nm', $dataheader, array('id' => $id_req));
				$this->auditUpdate('tran_po_detail', array('status_pay' => ''), array('status_pay' => $no_request));
				if (!empty($payfor)) {
					foreach ($payfor as $val) {
						if ($val != "") $this->auditUpdate('tran_po_detail', array('status_pay' => $no_request), array('id' => $val));
					}
				}
			} else {
				$this->auditUpdate('purchase_order_request_payment', $dataheader, array('id' => $id_req));
				$this->auditUpdate('tran_material_po_detail', array('status_pay' => ''), array('status_pay' => $no_request));
				if (!empty($payfor)) {
					foreach ($payfor as $val) {
						if ($val != "") $this->auditUpdate('tran_material_po_detail', array('status_pay' => $no_request), array('id' => $val));
					}
				}
			}
			if ($this->auditCommit()) {
				$keterangan     = "SUKSES, simpan data ";
				$result         = TRUE;
			} else {
				$this->db->trans_rollback();
				$keterangan     = "GAGAL, simpan data ";
				$result = FALSE;
				history('Save Edit Request Payment, No ' . $id_req);
			}
		} catch (Throwable $error) {
			$this->db->trans_rollback(); $result = false;
		}
		$this->completeAudit('Mengubah request pembayaran', $result ? 1 : 0, array(
			'request_id' => $id_req, 'request_number' => $no_request, 'transaction_type' => $tipetrans,
			'item_count' => is_array($payfor) ? count($payfor) : 0, 'outcome' => $result ? 'saved' : 'failed'));
		$param = array(
			'save' => $result
		);
		echo json_encode($param);
	}



	//==================================================================================================================
	//===============================================PEMBAYARAN=========================================================
	//==================================================================================================================
	public function payment_list()
	{
		$this->beginAudit(__FUNCTION__);
		$data = array(
			'title'			=> 'Payment List',
			'action'		=> 'index',
			'data_status'	=> $this->data_status
		);
		$this->template->set($data);
		$this->template->set('rp_transfer_available', Rp_transfer::installed($this->db));
		$this->template->render('index_payment_new');
		$this->completeAudit('Membuka Payment List', 1);
	}

	public function get_data_payment_list_pr()
	{
		$this->beginAudit(__FUNCTION__, $this->auditFilters(), array('row_count'));
		$summary = array();
		$this->Pembayaran_material_model->get_server_side_payment_list_pr($summary);
		$this->completeAudit('Membaca tabel pembayaran', !empty($summary['queries_ok']) ? 1 : 0, array('row_count' => $summary['row_count'] ?? 0));
	}

	public function get_data_payment_list_non_pr()
	{
		$this->beginAudit(__FUNCTION__, $this->auditFilters(), array('row_count'));
		$summary = array();
		$this->Pembayaran_material_model->get_server_side_payment_list_non_pr($summary);
		$this->completeAudit('Membaca tabel pembayaran', !empty($summary['queries_ok']) ? 1 : 0, array('row_count' => $summary['row_count'] ?? 0));
	}


	public function form_payment_new()
	{
		$this->beginAudit(__FUNCTION__, array(), array('payment_id', 'payment_ids', 'document_count', 'row_count', 'journal_count', 'jenis_payment', 'admin_charge_bearer'));

		$selection = $_GET['id_payment'] ?? '';
		if (!is_string($selection) || trim($selection) === '') {
			$this->completeAudit('Form pembayaran tidak tersedia', 0, array('reason' => 'invalid_input')); show_error('Dokumen pembayaran tidak ditemukan', 404); return;
		}
		$id_payment = explode(';', $selection);
		try {
			$this->Pembayaran_material_model->validate_payment_selection($id_payment);
		} catch (Throwable $e) {
			$this->completeAudit('Form pembayaran ditolak', 0, array('reason' => $e instanceof DomainException ? 'not_found' : 'operation_failure'));
			show_error($e instanceof DomainException ? $e->getMessage() : 'Pilihan pembayaran gagal diperiksa.', 400);
			return;
		}

		$admin_charge_bearer = isset($_GET['admin_charge_bearer']) ? $_GET['admin_charge_bearer'] : '';
		if (!in_array($admin_charge_bearer, ['company', 'recipient'])) {
			$admin_charge_bearer = '';
		}

		// $dataid = implode("','", $request_id);
		// $results = $this->pembayaran_material_model->get_data_json_request_payment("id in ('" . $dataid . "')");
		// $data_Group	= $this->master_model->getArray('groups', array(), 'id', 'name');
		// $datacoa	= $this->All_model->GetCoaCombo('5', " a.no_perkiraan like '1101%'");
		// $data = array(
		// 	'title'			=> 'Form Payment',
		// 	'action'		=> 'index',
		// 	'datacoa'		=> $datacoa,
		// 	'row_group'		=> $data_Group,
		// 	'akses_menu'	=> $Arr_Akses,
		// 	'results'		=> $results,
		// );
		// history('Form Payment');
		// $this->load->view('Pembayaran_material/form_payment_new.php', $data);



		$check_transpoty_driver = $this->Pembayaran_material_model->check_transport_payment($id_payment);
		$this->auditQuery($check_transpoty_driver);

		$jurnal_refill_petty_cash = '';
		// if ($check_transpoty_driver > 0) {
		// 	$jurnal_refill_petty_cash = $this->Pembayaran_material_model->jurnal_refill_petty_cash($id_payment);
		// }

		$get_payment = $this->auditQuery($this->db
			->select('a.*')
			->from('payment_approve a')
			->where_in('a.id', $id_payment)
			->get()
			)->result();
		$get_supplier = $this->auditQuery($this->db->get('new_supplier'))->result();
		// $get_bank = $this->db->get_where(DBACC . '.coa_master', ['kode_bank <>' => '', 'kode_bank <>' => null])->result();
		$get_mata_uang = $this->auditQuery($this->db->get_where('mata_uang', ['deleted_by' => 0, 'activation' => 'active']))->result();

		$this->db->select('a.id, a.rekening, a.nama, a.coa_bank, b.nama_bank, c.nama as nm_coa');
		$this->db->from('ms_bank a');
		$this->db->join('list_bank b', 'b.id = a.bank', 'left');
		$this->db->join(DBACC . '.coa_master c', 'c.no_perkiraan = a.coa_bank', 'left');
		$this->db->where('a.deleted', '0');
		$get_bank = $this->auditQuery($this->db->get())->result();

		$jenis_payment = isset($_GET['jenis_payment']) ? $_GET['jenis_payment'] : '';

		$data = [
			'id_payment' => implode(',', $id_payment),
			'result_payment' => $get_payment,
			'list_supplier' => $get_supplier,
			'list_bank' => $get_bank,
			'list_mata_uang' => $get_mata_uang,
			'jurnal_refill_petty_cash' => $jurnal_refill_petty_cash,
			'admin_charge_bearer' => $admin_charge_bearer,
			'jenis_payment' => $jenis_payment
		];
		if (empty($get_payment)) {
			$this->completeAudit('Dokumen pembayaran tidak ditemukan', 0, array('reason' => 'not_found')); show_error('Dokumen pembayaran tidak ditemukan', 404); return;
		}
		$this->template->set('results', $data);
		$this->template->render('form_payment_new');
		$this->completeAudit('Membuka form_payment_new', $this->auditQueriesOk ? 1 : 0, array('payment_ids' => $id_payment, 'document_count' => count($id_payment), 'row_count' => count($get_payment)));
	}

	public function save_payment_new()
	{
		$this->beginAudit(__FUNCTION__, array(), array('document_ids', 'document_count', 'payment_date', 'currency', 'payment_number', 'admin_charge_bearer'));
		// Validate admin_charge_bearer if present
		$admin_charge_bearer = $this->input->post('admin_charge_bearer');
		if ($admin_charge_bearer !== null && $admin_charge_bearer !== false) {
			if (!in_array($admin_charge_bearer, ['company', 'recipient'])) {
				$this->completeAudit('Pembayaran ditolak', 0, array('reason' => 'invalid_admin_charge_bearer'));
				echo json_encode(['status' => 0, 'pesan' => 'Parameter penanggung admin charge tidak valid']);
				return;
			}
		}

		$id_req = $this->input->post("id_req");
		$payment_date = $this->input->post("payment_date");
		$bank_coa = $this->input->post("bank_coa");
		$bank_nilai = $this->input->post("bank_nilai");
		$curs = $this->input->post("curs");
		$id_supplier = $this->input->post("id_supplier");
		$curs_header = $this->input->post("curs_header");

		$biaya_admin_forex = $this->input->post("biaya_admin_forex");
		$biaya_admin = $this->input->post("biaya_admin");
		$curs_admin = $this->input->post("curs_admin");

		$biaya_admin_forex2 = $this->input->post("biaya_admin_forex2");
		$biaya_admin2 = $this->input->post("biaya_admin2");
		$curs_admin2 = $this->input->post("curs_admin2");
		$bank_coa_admin = $this->input->post("bank_coa_admin");

		$nilai_bayar_bank = $this->input->post("nilai_bayar_bank");

		$data_session	= $this->session->userdata;
		$Username 		= $this->session->userdata['ORI_User']['username'];
		$dateTime		= date('Y-m-d H:i:s');
		$alokasi_dp = $this->input->post("alokasi_dp");
		$alokasi_hutang = $this->input->post("alokasi_hutang");
		$tipetrans = $this->input->post("tipetrans");
		$selisih_kurs1 = 0;

		$jenis_jurnal = 'BUK20';
		if ($curs_header != 'IDR') $jenis_jurnal = 'BUK21';
		try {
			if (!is_array($id_req) || !$id_req) { throw new RuntimeException('Empty payment selection'); }
			foreach ($id_req as $requestId) {
				if (!is_scalar($requestId) || trim((string) $requestId) === '') { throw new RuntimeException('Invalid payment selection'); }
				$source = $this->auditQuery($this->db->get_where('purchase_order_request_payment', array('id' => $requestId)))->row();
				if (!$source) { throw new RuntimeException('Missing payment source'); }
			}
			if (!$this->db->trans_begin()) { throw new RuntimeException('Payment transaction unavailable'); }

			$no_payment = $this->All_model->GetAutoGenerate('format_payment');
			$this->auditQuery($no_payment);
			if (!$no_payment) { throw new RuntimeException('Payment number unavailable'); }
			$nomor_jurnal = $jenis_jurnal . $no_payment . rand(100, 999);

			$dataheader =  array(
				'no_payment' => $no_payment,
				'id_supplier' => $id_supplier,
				'curs_header' => $curs_header,
				'payment_date' => $payment_date,
				'bank_coa' => $bank_coa,
				'nilai_bayar_bank' => $nilai_bayar_bank,
				'curs' => $curs,
				'bank_nilai' => $bank_nilai,
				'modul' => 'PO',
				'biaya_admin_forex' => $biaya_admin_forex,
				'biaya_admin' => $biaya_admin,
				'curs_admin' => $curs_admin,
				'biaya_admin_forex2' => $biaya_admin_forex2,
				'biaya_admin2' => $biaya_admin2,
				'curs_admin2' => $curs_admin2,
				'bank_coa_admin' => $bank_coa_admin,
				'status' => '1',
				'created_on' => date('Y-m-d H:i:s'),
				'created_by' => $Username
			);

			$this->auditWrite($this->db->insert('purchase_order_request_payment_header', $dataheader));
			$datajurnal1 = $this->auditQuery($this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and parameter_no in ('1','4','8') order by parameter_no"))->result();
			$det_Jurnaltes1 = array();
			$total = 0;
			foreach ($datajurnal1 as $rec) {
				// CASH BANK
				if ($rec->parameter_no == "1") {
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $bank_coa,
						'keterangan' => $rec->keterangan,
						'no_request' => $no_payment,
						'kredit' => ($bank_nilai),
						'debet' => 0,
						'nilai_valas_debet' => 0,
						'nilai_valas_kredit' => $nilai_bayar_bank,
						'no_reff' => $no_payment,
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $id_supplier,
						'stspos' => '1'
					);
				}
				// ADMIN BANK EXPENSE
				if ($rec->parameter_no == "4") {
					$admin_debit_1 = ($admin_charge_bearer === 'recipient') ? 0 : $biaya_admin;
					$admin_debit_2 = ($admin_charge_bearer === 'recipient') ? 0 : $biaya_admin2;
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $rec->no_perkiraan,
						'keterangan' => $rec->keterangan,
						'no_request' => $no_payment,
						'kredit' => 0,
						'debet' => $admin_debit_1,
						'nilai_valas_debet' => 0,
						'nilai_valas_kredit' => 0,
						'no_reff' => $no_payment,
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $id_supplier,
						'stspos' => '1'
					);
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $rec->no_perkiraan,
						'keterangan' => $rec->keterangan,
						'no_request' => $no_payment,
						'kredit' => 0,
						'debet' => $admin_debit_2,
						'nilai_valas_debet' => 0,
						'nilai_valas_kredit' => 0,
						'no_reff' => $no_payment,
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $id_supplier,
						'stspos' => '1'
					);
				}
				// ADMIN BANK
				if ($rec->parameter_no == "8") {
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $bank_coa,
						'keterangan' => $rec->keterangan,
						'no_request' => $no_payment,
						'kredit' => $biaya_admin,
						'debet' => 0,
						'nilai_valas_debet' => 0,
						'nilai_valas_kredit' => 0,
						'no_reff' => $no_payment,
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $id_supplier,
						'stspos' => '1'
					);
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $bank_coa,
						'keterangan' => $rec->keterangan,
						'no_request' => $no_payment,
						'kredit' => $biaya_admin2,
						'debet' => 0,
						'nilai_valas_debet' => 0,
						'nilai_valas_kredit' => 0,
						'no_reff' => $no_payment,
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $id_supplier,
						'stspos' => '1'
					);
				}
			}
			$tanggal = $payment_date;
			$Bln	= substr($tanggal, 5, 2);
			$Thn	= substr($tanggal, 0, 4);
			$Nomor_JV = $this->Jurnal_model->get_no_buk('101', $tanggal);
			$this->auditQuery($Nomor_JV);
			if (!$Nomor_JV) { throw new RuntimeException('Journal number unavailable'); }
			foreach ($id_req as $keys) {
				$this->auditUpdate('purchase_order_request_payment', array('status' => '2', 'payment_date' => $payment_date, 'no_payment' => $no_payment), array('id' => $keys));
				$data = $this->auditQuery($this->db->query("select * from purchase_order_request_payment where id='" . $keys . "'"))->row();
				$selisih_kurs = 0;
				$nilai_terima_barang_idr = 0;
				$datapoheader = $this->auditQuery($this->db->query("select * from tran_material_po_header where no_po='" . $data->no_po . "'"))->row();
				if ($datapoheader->terima_barang_idr != 0) {
					$kurs_hutang = $datapoheader->kurs_terima;
					$selisih_kurs = (($data->nilai_po_invoice * $curs) - $data->nilai_po_invoice * $datapoheader->kurs_terima);

					if ($selisih_kurs < 0) {
						$selisih_kurs1 = $selisih_kurs * (-1);
					} else {
						$selisih_kurs1 = $selisih_kurs;
					}
				} else {

					$kurs_hutang = $data->kurs_receive_invoice;

					$selisih_kurs = (($data->nilai_po_invoice * $curs) - $data->nilai_po_invoice * $data->kurs_receive_invoice);

					if ($selisih_kurs < 0) {
						$selisih_kurs1 = $selisih_kurs * (-1);
					} else {
						$selisih_kurs1 = $selisih_kurs;
					}
				}


				// update PO
				$nilai_dp_kurs = 0;
				$addsql = "";
				if ($data->tipe == 'TR-01') {
					$nilai_dp_kurs = ($data->nilai_po_invoice * $curs);
					$addsql = ", nilai_dp_kurs=" . $nilai_dp_kurs . "";
				}

				if ($data->tipe == 'TR-01') {
					$this->auditWrite($this->db->query("update tran_material_po_header set terima_barang_kurs=0, terima_barang_idr=0
				" . $addsql . ", total_bayar=(total_bayar+" . ($data->nilai_po_invoice) . "),
				total_bayar_rupiah=(total_bayar_rupiah+" . ($data->nilai_po_invoice * $curs) . "),
				bayar_kurs=(bayar_kurs+" . ($data->nilai_po_invoice) . "),
				bayar_idr=(bayar_idr+" . ($data->nilai_po_invoice * $curs) . ")
				" .
						($data->tipe == 'TR-01' ?
							",nilai_dp=(nilai_dp+" . $data->nilai_po_invoice . "), sisa_dp=(sisa_dp+" . $data->nilai_po_invoice . ")" :
							", nilai_dp=(nilai_dp-" . $data->potongan_dp . "), sisa_dp=(sisa_dp-" . $data->potongan_dp . ")") .
						" where no_po='" . $data->no_po . "'"));
				}

				if ($data->tipe == 'TR-02') {
					$this->auditWrite($this->db->query("update tran_material_po_header set terima_barang_kurs=0, terima_barang_idr=0
				" . $addsql . ", total_bayar=(total_bayar+" . ($data->nilai_po_invoice) . "),
				total_bayar_rupiah=(total_bayar_rupiah+" . ($data->nilai_po_invoice * $curs) . "),
				bayar_kurs=(bayar_kurs+" . ($data->nilai_po_invoice) . "),
				bayar_idr=(bayar_idr+" . ($data->nilai_po_invoice * $curs) . "),
				sisa_hutang_kurs=(sisa_hutang_kurs-" . ($data->nilai_po_invoice) . "),
				sisa_hutang_idr=(sisa_hutang_idr-" . ($data->nilai_po_invoice * $curs) . ")				
				" .
						($data->tipe == 'TR-01' ?
							",nilai_dp=(nilai_dp+" . $data->nilai_po_invoice . "), sisa_dp=(sisa_dp+" . $data->nilai_po_invoice . ")" :
							", nilai_dp=(nilai_dp-" . $data->potongan_dp . "), sisa_dp=(sisa_dp-" . $data->potongan_dp . ")") .
						" where no_po='" . $data->no_po . "'"));
				}

				$keterangan		= 'Pembayaran ' . $no_payment;
				$data_coa 	= $this->auditQuery($this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and parameter_no='3'"))->row();
				$data_supplier 	= $this->auditQuery($this->db->query("select * from supplier where id_supplier='" . $data->id_supplier . "'"))->row();
				$data_coa2 	= $this->auditQuery($this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and parameter_no='2'"))->row();

				if ($data->curs_header == 'IDR') {
					$coahutang = '2101-01-01';
				} else {
					$coahutang = '2101-01-04';
				}

				if ($data->tipe == 'TR-01') {
					$datahutang = array(
						'tipe'       	 => 'BUK',
						'nomor'       	 => $Nomor_JV,
						'tanggal'        => $tanggal,
						'no_perkiraan'   => $coahutang,
						'keterangan'     => $keterangan,
						'no_reff'     	 => $data->no_po,
						'debet'      	 => (($data->nilai_po_invoice + $data->invoice_ppn) * $curs),
						'kredit'         => 0,
						'id_supplier'    => $data->id_supplier,
						'nama_supplier'  => $data_supplier->nm_supplier,
						'no_request'     => $no_payment,
						'debet_usd'		 => (($curs_header != 'IDR') ? ($data->nilai_po_invoice + $data->invoice_ppn) : 0),
						'kredit_usd'	=> 0,

					);
					$this->auditWrite($this->db->insert('tr_kartu_hutang', $datahutang));
				}


				if ($data->tipe == 'TR-02') {
					$datahutang = array(
						'tipe'       	 => 'BUK',
						'nomor'       	 => $Nomor_JV,
						'tanggal'        => $tanggal,
						'no_perkiraan'   => $coahutang,
						'keterangan'     => $keterangan,
						'no_reff'     	 => $data->no_po,
						'debet'      	 => (($data->nilai_po_invoice + $data->invoice_ppn) * $kurs_hutang),
						'kredit'         => 0,
						'id_supplier'    => $data->id_supplier,
						'nama_supplier'  => $data_supplier->nm_supplier,
						'no_request'     => $no_payment,
						'debet_usd'		 => (($curs_header != 'IDR') ? ($data->nilai_po_invoice + $data->invoice_ppn) : 0),
						'kredit_usd'	=> 0,

					);
					$this->auditWrite($this->db->insert('tr_kartu_hutang', $datahutang));
				}

				$datajurnal1 = $this->auditQuery($this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and parameter_no in ('2','3','5','6','7','9') order by parameter_no"))->result();
				foreach ($datajurnal1 as $rec) {
					if ($data->modul == 'PO') {
						// UANG MUKA
						if ($rec->parameter_no == "2") {
							if ($data->tipe == 'TR-01') {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $coahutang,
									'keterangan' => $data->keterangan,
									'no_request' => $data->no_po,
									'kredit' => 0,
									'debet' => round(($data->nilai_po_invoice + $data->invoice_ppn) * $curs),
									'nilai_valas_debet' => ($data->nilai_po_invoice + $data->invoice_ppn),
									'nilai_valas_kredit' => 0,
									'no_reff' => $no_payment,
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $data->id_supplier,
									'stspos' => '1'
								);
							} else {
								if ($data->potongan_dp > 0) {
									$det_Jurnaltes1[] = array(
										'nomor' => $nomor_jurnal,
										'tanggal' => $payment_date,
										'tipe' => 'BUK',
										'no_perkiraan' => $rec->no_perkiraan,
										'keterangan' => $data->keterangan,
										'no_request' => $data->no_po,
										'debet' => 0,
										'kredit' => 0,
										'nilai_valas_debet' => 0,
										'nilai_valas_kredit' => 0,
										'no_reff' => $no_payment,
										'jenis_jurnal' => $jenis_jurnal,
										'nocust' => $data->id_supplier,
										'stspos' => '1'
									);
								}
							}
						}
						// HUTANG
						if ($rec->parameter_no == "3") {
							if ($data->tipe == 'TR-02') {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $coahutang,
									'keterangan' => $data->keterangan,
									'no_request' => $data->no_po,
									'kredit' => 0,
									'debet' => round((($data->nilai_po_invoice + $data->invoice_ppn) * $kurs_hutang)),
									'nilai_valas_debet' => ($data->nilai_po_invoice + $data->invoice_ppn),
									'nilai_valas_kredit' => 0,
									'no_reff' => $no_payment,
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $data->id_supplier,
									'stspos' => '1'
								);
							} else {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $coahutang,
									'keterangan' => $data->keterangan,
									'no_request' => $data->no_po,
									'kredit' => 0,
									'debet' => 0,
									'nilai_valas_debet' => 0,
									'nilai_valas_kredit' => 0,
									'no_reff' => $no_payment,
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $data->id_supplier,
									'stspos' => '1'
								);
							}
						}
					}

					if ($data->modul == 'FORWARDER') {
						// HUTANG FORWARDER
						if ($rec->parameter_no == "5") {
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $rec->no_perkiraan,
								'keterangan' => 'FORWARDER ',
								'no_request' => $data->no_po,
								'kredit' => 0,
								'debet' => round(($data->nilai_po_invoice + $data->invoice_ppn) * $curs),
								'nilai_valas_debet' => 0,
								'nilai_valas_kredit' => 0,
								'no_reff' => $no_payment,
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $data->id_supplier,
								'stspos' => '1'
							);
						}
					}
					// PPN
					if ($rec->parameter_no == "6") {
						/*
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal, 'tanggal' => $payment_date, 'tipe' => 'BUK', 'no_perkiraan' => $rec->no_perkiraan, 'keterangan' => $data->keterangan, 'no_request' => $data->no_po, 'kredit' => 0, 'debet' => ($data->invoice_ppn*$curs), 'no_reff' => $no_payment, 'jenis_jurnal'=>$jenis_jurnal, 'nocust'=>$data->id_supplier
					);
*/
					}
					// PPH
					if ($rec->parameter_no == "7") {
						if ($data->nilai_pph_invoice <> 0) {
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $data->coa_pph,
								'keterangan' => $data->keterangan,
								'no_request' => $data->no_po,
								'kredit' => round($data->nilai_pph_invoice * $curs),
								'debet' => 0,
								'nilai_valas_debet' => 0,
								'nilai_valas_kredit' => 0,
								'no_reff' => $no_payment,
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $data->id_supplier,
								'stspos' => '1'
							);
						}
					}
					// SELISIH KURS
					if ($rec->parameter_no == "9") {
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $rec->no_perkiraan,
							'keterangan' => $data->keterangan,
							'no_request' => $data->no_po,
							'kredit' => round($selisih_kurs < 0 ? ($selisih_kurs * -1) : 0),
							'debet' => round($selisih_kurs >= 0 ? $selisih_kurs : 0),
							'nilai_valas_debet' => 0,
							'nilai_valas_kredit' => 0,
							'no_reff' => $no_payment,
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $data->id_supplier,
							'stspos' => '1'
						);
					}
				}
			}
			$this->auditWrite($this->db->insert_batch('jurnaltras', $det_Jurnaltes1));

			//auto jurnal

			foreach ($det_Jurnaltes1 as $vals) {
				$datadetail = array(
					'tipe'			=> 'BUK',
					'nomor'			=> $Nomor_JV,
					'tanggal'		=> $tanggal,
					'no_perkiraan'	=> $vals['no_perkiraan'],
					'keterangan'	=> $vals['keterangan'],
					'no_reff'		=> $vals['no_reff'],
					'debet'			=> $vals['debet'],
					'kredit'		=> $vals['kredit'],
					'nilai_valas_debet'			=> $vals['nilai_valas_debet'],
					'nilai_valas_kredit'		=> $vals['nilai_valas_kredit'],
				);
				$total = ($total + $vals['debet']);
				$this->auditWrite($this->db->insert(DBACC . '.jurnal', $datadetail));
			}

			$keterangan		= 'Pembayaran ' . $no_payment;
			$dataJVhead = array(
				'nomor' 	    	=> $Nomor_JV,
				'tgl'	         	=> $tanggal,
				'jml'	            => $total,
				'jenis_ap'	        => 'V',
				'bayar_kepada'		=> $data_supplier->nm_supplier,
				'kdcab'				=> '101',
				'jenis_reff' 		=> 'BUK',
				'no_reff' 			=> $no_payment,
				'note'				=> $keterangan,
				'user_id'			=> $Username,
				'ho_valid'			=> '',
			);

			$this->auditWrite($this->db->insert(DBACC . '.japh', $dataJVhead));
			$Qry_Update_Cabang_acc	 = "UPDATE " . DBACC . ".pastibisa_tb_cabang SET nobuk=nobuk + 1 WHERE nocab='101'";
			$this->auditWrite($this->db->query($Qry_Update_Cabang_acc));


			//end auto jurnal

			if ($this->auditCommit()) {
				$result         = TRUE;
				history('Save Payment');
			} else {
				$this->db->trans_rollback();
				$result = FALSE;
			}
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			$result = FALSE;
		}

		$this->completeAudit('Menyimpan pembayaran dan jurnal', $result ? 1 : 0, array(
			'document_ids' => is_array($id_req) ? $id_req : array(), 'document_count' => is_array($id_req) ? count($id_req) : 0,
			'payment_date' => $payment_date, 'currency' => $curs_header, 'payment_number' => $no_payment ?? null,
			'admin_charge_bearer' => $admin_charge_bearer, 'outcome' => $result ? 'saved' : 'failed'));
		$param = array(
			'save' => $result
		);
		echo json_encode($param);
	}
	public function view_payment_new($id)
	{
		$this->beginAudit(__FUNCTION__, array(), array('payment_id', 'payment_ids', 'document_count', 'row_count', 'journal_count', 'jenis_payment', 'admin_charge_bearer'));
		if (Rp_transfer::installed($this->db) && has_permission('Record_Request_Payment.View')) {
			$transfer = Rp_transfer::write($this->db->select('id')->get_where('tr_rp_transfer', ['id_payment' => $id, 'status' => 'paid']))->row();
			if ($transfer) {
				$this->completeAudit('Membuka detail pembayaran transfer', 1, ['payment_id' => $id]);
				redirect(site_url('record_request_payment/payment_detail/' . $transfer->id));
				return;
			}
		}
		$list_id_payment = [];
		$get_id_payment = $this->auditQuery($this->db->select('a.id, a.id_payment')->get_where('payment_approve a', ['a.id_payment' => $id]))->result();
		if (!empty($get_id_payment)) {
			foreach ($get_id_payment as $item_id_payment) {
				$list_id_payment[] = $item_id_payment->id;
			}
		} else {
			// Cek apakah $id adalah payment_approve.id yang memiliki voucher parent (id_payment)
			$check_item = $this->auditQuery($this->db->select('a.id, a.id_payment')->get_where('payment_approve a', ['a.id' => $id]))->row();
			if (!empty($check_item) && !empty($check_item->id_payment)) {
				$get_siblings = $this->auditQuery($this->db->select('a.id')->get_where('payment_approve a', ['a.id_payment' => $check_item->id_payment]))->result();
				foreach ($get_siblings as $sib) {
					$list_id_payment[] = $sib->id;
				}
			} elseif (!empty($check_item)) {
				$list_id_payment[] = $check_item->id;
			}
		}

		if (empty($list_id_payment)) {
			$id_payment = [$id];
		} else {
			$id_payment = $list_id_payment;
		}

		$get_payment = $this->auditQuery($this->db
			->select('a.*')
			->from('payment_approve a')
			->where_in('a.id', $id_payment)
			->get()
			)->result();

		$get_supplier = $this->auditQuery($this->db->get('new_supplier'))->result();
		$get_mata_uang = $this->auditQuery($this->db->get_where('mata_uang', ['deleted_by' => 0, 'activation' => 'active']))->result();

		// Query Bank dengan sumber yang sama persis seperti saat input proses payment
		$this->db->select('a.id, a.rekening, a.nama, a.coa_bank, b.nama_bank, c.nama as nm_coa');
		$this->db->from('ms_bank a');
		$this->db->join('list_bank b', 'b.id = a.bank', 'left');
		$this->db->join(DBACC . '.coa_master c', 'c.no_perkiraan = a.coa_bank', 'left');
		$this->db->where('a.deleted', '0');
		$get_bank = $this->auditQuery($this->db->get())->result();

		$get_payment_header = $this->auditQuery($this->db
			->select('a.*')
			->from('payment_approve a')
			->where_in('a.id', $id_payment)
			->order_by('a.id', 'ASC')
			->get()
			)->row();

		$bank_charge = 0;
		$id_paid_voucher = !empty($get_payment_header->id_payment) ? $get_payment_header->id_payment : $id;
		$get_bank_charge = $this->auditQuery($this->db->get_where('tr_payment_paid a', ['a.id' => $id_paid_voucher]))->row();
		if (!empty($get_bank_charge)) {
			$bank_charge = $get_bank_charge->bank_charge;
		}

		// 1. Kumpulkan semua identifier terkait transaksi pembayaran ini
		$search_keys = array_unique(array_filter([
			$id,
			$id_paid_voucher,
			implode(',', $id_payment),
			implode(';', $id_payment)
		]));
		foreach ($get_payment as $p) {
			if (!empty($p->id)) $search_keys[] = (string)$p->id;
			if (!empty($p->no_doc)) $search_keys[] = $p->no_doc;
			if (!empty($p->id_payment)) $search_keys[] = $p->id_payment;
		}
		$search_keys = array_values(array_unique($search_keys));

		// 2. Query dari tr_jurnal
		$list_jurnal = [];
		if (!empty($search_keys) || !empty($id_payment)) {
			$this->db->group_start();
			if (!empty($search_keys)) {
				$this->db->where_in('no_transaksi', $search_keys);
				$this->db->or_where_in('no_jurnal', $search_keys);
			}
			if (!empty($id_paid_voucher)) {
				$this->db->or_like('no_transaksi', $id_paid_voucher);
				$this->db->or_like('keterangan', $id_paid_voucher);
			}
			// Cek FIND_IN_SET untuk setiap approval ID jika no_transaksi berupa daftar ID koma
			if (!empty($id_payment)) {
				foreach ($id_payment as $pid) {
					if (!empty($pid) && is_scalar($pid)) {
						$escaped_pid = (method_exists($this->db, 'escape_str') && is_string($this->db->escape_str($pid)))
							? $this->db->escape_str($pid)
							: addslashes((string) $pid);
						$this->db->or_where("FIND_IN_SET('{$escaped_pid}', no_transaksi) >", 0, FALSE);
					}
				}
			}
			$this->db->group_end();
			$this->db->order_by('id', 'ASC');
			$list_jurnal = $this->auditQuery($this->db->get('tr_jurnal'))->result();
		}

		// 3. Fallback jika masih kosong: coba query dari jurnaltras (Accounting)
		if (empty($list_jurnal) && !empty($search_keys)) {
			$this->db->select('a.nomor as no_jurnal, a.tanggal as tgl_jurnal, a.tipe as jenis_transaksi, a.no_perkiraan as coa, b.nama as nm_coa, a.keterangan, a.debet as debit, a.kredit, a.no_reff');
			$this->db->from('jurnaltras a');
			$this->db->join(DBACC . '.coa_master b', 'b.no_perkiraan = a.no_perkiraan', 'left');
			$this->db->group_start();
			$this->db->where_in('a.no_reff', $search_keys);
			if (!empty($id_paid_voucher)) {
				$this->db->or_like('a.no_reff', $id_paid_voucher);
			}
			$this->db->group_end();
			$this->db->order_by('a.id', 'ASC');
			$list_jurnal = $this->auditQuery($this->db->get())->result();
		}

		$data = [
			'id_payment'       => implode(',', $id_payment),
			'no_payment_paid'  => $id_paid_voucher,
			'result_header'    => $get_payment_header,
			'result_payment'   => $get_payment,
			'list_supplier'    => $get_supplier,
			'list_bank'        => $get_bank,
			'list_mata_uang'   => $get_mata_uang,
			'bank_charge'      => $bank_charge,
			'list_jurnal'      => $list_jurnal
		];
		if (empty($get_payment)) {
			$this->completeAudit('Dokumen pembayaran tidak ditemukan', 0, array('reason' => 'not_found')); show_error('Dokumen pembayaran tidak ditemukan', 404); return;
		}
		$this->template->set('results', $data);
		$this->template->render('view_payment_new');
		$this->completeAudit('Membuka view_payment_new', $this->auditQueriesOk ? 1 : 0, array('payment_id' => $id, 'row_count' => count($get_payment), 'journal_count' => count($list_jurnal)));
	}



	//==================================================================================================================
	//================================================== PAYMENT JURNAL ================================================
	//==================================================================================================================



	public function save_payment_new_nonmaterial()
	{
		$this->beginAudit(__FUNCTION__, array(), array('document_ids', 'document_count', 'payment_date', 'currency', 'payment_number', 'admin_charge_bearer'));
		// Validate admin_charge_bearer if present
		$admin_charge_bearer = $this->input->post('admin_charge_bearer');
		if ($admin_charge_bearer !== null && $admin_charge_bearer !== false) {
			if (!in_array($admin_charge_bearer, ['company', 'recipient'])) {
				$this->completeAudit('Pembayaran ditolak', 0, array('reason' => 'invalid_admin_charge_bearer'));
				echo json_encode(['status' => 0, 'pesan' => 'Parameter penanggung admin charge tidak valid']);
				return;
			}
		}

		$id_req = $this->input->post("id_req");
		$payment_date = $this->input->post("payment_date");
		$bank_coa = $this->input->post("bank_coa");
		$bank_nilai = $this->input->post("bank_nilai");
		$curs = $this->input->post("curs");
		$id_supplier = $this->input->post("id_supplier");
		$curs_header = $this->input->post("curs_header");

		$biaya_admin_forex = $this->input->post("biaya_admin_forex");
		$biaya_admin = $this->input->post("biaya_admin");
		$curs_admin = $this->input->post("curs_admin");

		$biaya_admin_forex2 = $this->input->post("biaya_admin_forex2");
		$biaya_admin2 = $this->input->post("biaya_admin2");
		$curs_admin2 = $this->input->post("curs_admin2");
		$bank_coa_admin = $this->input->post("bank_coa_admin");

		$nilai_bayar_bank = $this->input->post("nilai_bayar_bank");

		$data_session	= $this->session->userdata;
		$Username 		= $this->session->userdata['ORI_User']['username'];
		$dateTime		= date('Y-m-d H:i:s');
		$alokasi_dp = $this->input->post("alokasi_dp");
		$alokasi_hutang = $this->input->post("alokasi_hutang");
		$tipetrans = $this->input->post("tipetrans");

		$jenis_jurnal = 'BUK20';
		if ($curs_header != 'IDR') $jenis_jurnal = 'BUK21';
		try {
			if (!is_array($id_req) || !$id_req) { throw new RuntimeException('Empty payment selection'); }
			foreach ($id_req as $requestId) {
				if (!is_scalar($requestId) || trim((string) $requestId) === '') { throw new RuntimeException('Invalid payment selection'); }
				$source = $this->auditQuery($this->db->get_where('purchase_order_request_payment_nm', array('id' => $requestId)))->row();
				if (!$source) { throw new RuntimeException('Missing payment source'); }
			}
			if (!$this->db->trans_begin()) { throw new RuntimeException('Payment transaction unavailable'); }

			$no_payment = $this->All_model->GetAutoGenerate('format_payment');
			$this->auditQuery($no_payment);
			if (!$no_payment) { throw new RuntimeException('Payment number unavailable'); }
			$nomor_jurnal = $jenis_jurnal . $no_payment . rand(100, 999);

			$tanggal = $payment_date;
			$Bln	= substr($tanggal, 5, 2);
			$Thn	= substr($tanggal, 0, 4);
			$Nomor_JV = $this->Jurnal_model->get_no_buk('101', $tanggal);
			$this->auditQuery($Nomor_JV);
			if (!$Nomor_JV) { throw new RuntimeException('Journal number unavailable'); }

			$dataheader =  array(
				'no_payment' => $no_payment,
				'id_supplier' => $id_supplier,
				'curs_header' => $curs_header,
				'payment_date' => $payment_date,
				'bank_coa' => $bank_coa,
				'nilai_bayar_bank' => $nilai_bayar_bank,
				'curs' => $curs,
				'bank_nilai' => $bank_nilai,
				'modul' => 'PO',
				'tipe' => 'nonmaterial',
				'biaya_admin_forex' => $biaya_admin_forex,
				'biaya_admin' => $biaya_admin,
				'curs_admin' => $curs_admin,
				'biaya_admin_forex2' => $biaya_admin_forex2,
				'biaya_admin2' => $biaya_admin2,
				'curs_admin2' => $curs_admin2,
				'bank_coa_admin' => $bank_coa_admin,
				'status' => '1',
				'created_on' => date('Y-m-d H:i:s'),
				'created_by' => $Username
			);

			$this->auditWrite($this->db->insert('purchase_order_request_payment_header', $dataheader));
			$datajurnal1 = $this->auditQuery($this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and parameter_no in ('1','4','8') order by parameter_no"))->result();
			$det_Jurnaltes1 = array();
			foreach ($datajurnal1 as $rec) {
				// CASH BANK
				if ($rec->parameter_no == "1") {
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $bank_coa,
						'keterangan' => $rec->keterangan,
						'no_request' => $no_payment,
						'kredit' => ($bank_nilai),
						'debet' => 0,
						'no_reff' => $no_payment,
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $id_supplier,
						'stspos' => '1'
					);
				}
				// ADMIN BANK EXPENSE
				if ($rec->parameter_no == "4") {
					$admin_debit_1 = ($admin_charge_bearer === 'recipient') ? 0 : $biaya_admin;
					$admin_debit_2 = ($admin_charge_bearer === 'recipient') ? 0 : $biaya_admin2;
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $rec->no_perkiraan,
						'keterangan' => $rec->keterangan,
						'no_request' => $no_payment,
						'kredit' => 0,
						'debet' => $admin_debit_1,
						'no_reff' => $no_payment,
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $id_supplier,
						'stspos' => '1'
					);
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $rec->no_perkiraan,
						'keterangan' => $rec->keterangan,
						'no_request' => $no_payment,
						'kredit' => 0,
						'debet' => $admin_debit_2,
						'no_reff' => $no_payment,
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $id_supplier,
						'stspos' => '1'
					);
				}
				// ADMIN BANK
				if ($rec->parameter_no == "8") {
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $bank_coa,
						'keterangan' => $rec->keterangan,
						'no_request' => $no_payment,
						'kredit' => $biaya_admin,
						'debet' => 0,
						'no_reff' => $no_payment,
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $id_supplier,
						'stspos' => '1'
					);
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $bank_coa,
						'keterangan' => $rec->keterangan,
						'no_request' => $no_payment,
						'kredit' => $biaya_admin2,
						'debet' => 0,
						'no_reff' => $no_payment,
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $id_supplier,
						'stspos' => '1'
					);
				}
			}
			foreach ($id_req as $keys) {
				$this->auditUpdate('purchase_order_request_payment_nm', array('status' => '2', 'payment_date' => $payment_date, 'no_payment' => $no_payment), array('id' => $keys));
				$data = $this->auditQuery($this->db->query("select * from purchase_order_request_payment_nm where id='" . $keys . "'"))->row();
				$selisih_kurs = 0;
				$nilai_terima_barang_idr = 0;
				$datapoheader = $this->auditQuery($this->db->query("select * from tran_po_header where no_po='" . $data->no_po . "'"))->row();
				if ($datapoheader->terima_barang_idr != 0) {
					$selisih_kurs = (($data->nilai_po_invoice * $curs) - $datapoheader->terima_barang_idr);
				}
				// update PO
				$nilai_dp_kurs = 0;
				$addsql = "";
				if ($data->tipe == 'TR-01') {
					$nilai_dp_kurs = ($data->nilai_po_invoice * $curs);
					$addsql = ", nilai_dp_kurs=" . $nilai_dp_kurs . "";
				}
				$this->auditWrite($this->db->query("update tran_po_header set terima_barang_kurs=0, terima_barang_idr=0
				" . $addsql . ", total_bayar=(total_bayar+" . ($data->nilai_po_invoice) . "),
				total_bayar_rupiah=(total_bayar_rupiah+" . ($data->nilai_po_invoice * $curs) . ")
				" .
					($data->tipe == 'TR-01' ?
						",nilai_dp=(nilai_dp+" . $data->nilai_po_invoice . "), sisa_dp=(sisa_dp+" . $data->nilai_po_invoice . ")" :
						", nilai_dp=(nilai_dp-" . $data->potongan_dp . "), sisa_dp=(sisa_dp-" . $data->potongan_dp . ")") .
					" where no_po='" . $data->no_po . "'"));

				$keterangan		= 'Pembayaran ' . $no_payment;
				$data_coa 	= $this->auditQuery($this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and parameter_no='3'"))->row();
				$data_supplier 	= $this->auditQuery($this->db->query("select * from supplier where id_supplier='" . $data->id_supplier . "'"))->row();
				$datahutang = array(
					'tipe'       	 => 'BUK',
					'nomor'       	 => $Nomor_JV,
					'tanggal'        => $tanggal,
					'no_perkiraan'   => $data_coa->no_perkiraan,
					'keterangan'     => $keterangan,
					'no_reff'     	 => $data->no_po,
					'debet'      	 => (($data->nilai_po_invoice + $data->invoice_ppn) * $curs),
					'kredit'         => 0,
					'id_supplier'    => $data->id_supplier,
					'nama_supplier'  => $data_supplier->nm_supplier,
					'no_request'     => $no_payment,
					'debet_usd'		 => (($curs_header != 'IDR') ? ($data->nilai_po_invoice + $data->invoice_ppn) : 0),
					'kredit_usd'	=> 0,
				);
				$this->auditWrite($this->db->insert('tr_kartu_hutang', $datahutang));


				if ($data->curs_header == 'IDR') {
					$coahutang = '2101-01-01';
				} else {
					$coahutang = '2101-01-04';
				}


				$datajurnal1 = $this->auditQuery($this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and parameter_no in ('2','3','5','6','7','9') order by parameter_no"))->result();
				foreach ($datajurnal1 as $rec) {
					if ($data->modul == 'PO') {
						// UANG MUKA
						if ($rec->parameter_no == "2") {
							if ($data->tipe == 'TR-01') {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $coahutang,
									'keterangan' => $data->keterangan,
									'no_request' => $data->no_po,
									'kredit' => 0,
									'debet' => (($data->nilai_po_invoice + $data->invoice_ppn) * $curs),
									'no_reff' => $no_payment,
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $data->id_supplier,
									'stspos' => '1'
								);
							} else {
								if ($data->potongan_dp > 0) {
									$det_Jurnaltes1[] = array(
										'nomor' => $nomor_jurnal,
										'tanggal' => $payment_date,
										'tipe' => 'BUK',
										'no_perkiraan' => $coahutang,
										'keterangan' => $data->keterangan,
										'no_request' => $data->no_po,
										'debet' => 0,
										'kredit' => 0,
										'no_reff' => $no_payment,
										'jenis_jurnal' => $jenis_jurnal,
										'nocust' => $data->id_supplier,
										'stspos' => '1'
									);
								}
							}
						}
						// HUTANG
						if ($rec->parameter_no == "3") {
							if ($data->tipe == 'TR-02') {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $rec->no_perkiraan,
									'keterangan' => $data->keterangan,
									'no_request' => $data->no_po,
									'kredit' => 0,
									'debet' => (($data->nilai_po_invoice + $data->invoice_ppn) * $curs),
									'no_reff' => $no_payment,
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $data->id_supplier,
									'stspos' => '1'
								);
							} else {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $rec->no_perkiraan,
									'keterangan' => $data->keterangan,
									'no_request' => $data->no_po,
									'kredit' => 0,
									'debet' => 0,
									'no_reff' => $no_payment,
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $data->id_supplier,
									'stspos' => '1'
								);
							}
						}
					}

					if ($data->modul == 'FORWARDER') {
						// HUTANG FORWARDER
						if ($rec->parameter_no == "5") {
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $rec->no_perkiraan,
								'keterangan' => 'FORWARDER ',
								'no_request' => $data->no_po,
								'kredit' => 0,
								'debet' => (($data->nilai_po_invoice + $data->invoice_ppn) * $curs),
								'no_reff' => $no_payment,
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $data->id_supplier,
								'stspos' => '1'
							);
						}
					}
					// PPN
					if ($rec->parameter_no == "6") {
						/*
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal, 'tanggal' => $payment_date, 'tipe' => 'BUK', 'no_perkiraan' => $rec->no_perkiraan, 'keterangan' => $data->keterangan, 'no_request' => $data->no_po, 'kredit' => 0, 'debet' => ($data->invoice_ppn*$curs), 'no_reff' => $no_payment, 'jenis_jurnal'=>$jenis_jurnal, 'nocust'=>$data->id_supplier
					);
*/
					}
					// PPH
					if ($rec->parameter_no == "7") {
						if ($data->nilai_pph_invoice <> 0) {
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $rec->no_perkiraan,
								'keterangan' => $data->keterangan,
								'no_request' => $data->no_po,
								'kredit' => ($data->nilai_pph_invoice * $curs),
								'debet' => 0,
								'no_reff' => $no_payment,
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $data->id_supplier,
								'stspos' => '1'
							);
						}
					}
					// SELISIH KURS
					if ($rec->parameter_no == "9") {
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $rec->no_perkiraan,
							'keterangan' => $data->keterangan,
							'no_request' => $data->no_po,
							'kredit' => ($selisih_kurs < 0 ? ($selisih_kurs * -1) : 0),
							'debet' => ($selisih_kurs >= 0 ? $selisih_kurs : 0),
							'no_reff' => $no_payment,
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $data->id_supplier,
							'stspos' => '1'
						);
					}
				}
			}
			$this->auditWrite($this->db->insert_batch('jurnaltras', $det_Jurnaltes1));


			//auto jurnal
			$tanggal = $payment_date;
			$Bln	= substr($tanggal, 5, 2);
			$Thn	= substr($tanggal, 0, 4);
			$Nomor_JV = $this->Jurnal_model->get_no_buk('101', $tanggal);
			$this->auditQuery($Nomor_JV);
			if (!$Nomor_JV) { throw new RuntimeException('Journal number unavailable'); }
			$total = 0;
			foreach ($det_Jurnaltes1 as $vals) {
				$datadetail = array(
					'tipe'			=> 'BUK',
					'nomor'			=> $Nomor_JV,
					'tanggal'		=> $tanggal,
					'no_perkiraan'	=> $vals['no_perkiraan'],
					'keterangan'	=> $vals['keterangan'],
					'no_reff'		=> $vals['no_reff'],
					'debet'			=> $vals['debet'],
					'kredit'		=> $vals['kredit'],
				);
				$total = ($total + $vals['debet']);
				$this->auditWrite($this->db->insert(DBACC . '.jurnal', $datadetail));
			}

			$dataJVhead = array(
				'nomor' 	    	=> $Nomor_JV,
				'tgl'	         	=> $tanggal,
				'jml'	            => $total,
				'jenis_ap'	        => 'V',
				'bayar_kepada'		=> $data_supplier->nm_supplier,
				'kdcab'				=> '101',
				'jenis_reff' 		=> 'BUK',
				'no_reff' 			=> $no_payment,
				'note'				=> $keterangan,
				'user_id'			=> $Username,
				'ho_valid'			=> '',
			);

			$this->auditWrite($this->db->insert(DBACC . '.japh', $dataJVhead));
			$Qry_Update_Cabang_acc	 = "UPDATE " . DBACC . ".pastibisa_tb_cabang SET nobuk=nobuk + 1 WHERE nocab='101'";
			$this->auditWrite($this->db->query($Qry_Update_Cabang_acc));

			//end auto jurnal

			if ($this->auditCommit()) {
				$result         = TRUE;
				history('Save Payment');
			} else {
				$this->db->trans_rollback();
				$result = FALSE;
			}
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			$result = FALSE;
		}

		$this->completeAudit('Menyimpan pembayaran dan jurnal', $result ? 1 : 0, array(
			'document_ids' => is_array($id_req) ? $id_req : array(), 'document_count' => is_array($id_req) ? count($id_req) : 0,
			'payment_date' => $payment_date, 'currency' => $curs_header, 'payment_number' => $no_payment ?? null,
			'admin_charge_bearer' => $admin_charge_bearer, 'outcome' => $result ? 'saved' : 'failed'));
		$param = array(
			'save' => $result
		);
		echo json_encode($param);
	}

	public function get_list_rp_transfer()
	{
		$this->auth->restrict($this->viewPermission);
		$this->beginAudit(__FUNCTION__, $this->auditFilters(), array('row_count'));
		$draw = (int) $this->input->post('draw');
		try {
			if (!Rp_transfer::installed($this->db)) {
				throw new DomainException('Fitur transfer belum tersedia.');
			}
			$search = $this->input->post('search');
			$search = is_array($search) && is_string($search['value'] ?? null) ? trim($search['value']) : '';
			$order = $this->input->post('order');
			$jenis = $this->input->post('jenis_payment') === '1' ? 1 : 2;
			$start = max(0, (int) $this->input->post('start'));
			$length = min(100, max(1, (int) $this->input->post('length')));
			$column = isset($order[0]['column']) ? (int) $order[0]['column'] : null;
			$direction = ($order[0]['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
			$page = Rp_transfer_payment::queuePage($this->db, $search, $start, $length, $column, $direction, $jenis);
			$data = array();
			foreach ($page['rows'] as $i => $row) {
				$total = Rp_transfer::totals(Rp_transfer::cents($row['net']), Rp_transfer::cents($row['admin']), $row['bearer']);
				$data[] = array(
					'no' => $start + $i + 1,
					'no_pengajuan' => '<b>' . html_escape($row['no_pengajuan']) . '</b>',
					'tgl' => $row['decided_at'] ? date('d-M-Y', strtotime($row['decided_at'])) : '-',
					'company' => html_escape($row['company_nama']),
					'penerima' => html_escape($row['nama']) . '<br><small>' . html_escape($row['bank'] . ' ' . $row['no_rek']) . '</small>',
					'dokumen' => implode('<br>', array_map('html_escape', explode(', ', (string) $row['numbers']))) .
						'<br><small class="text-muted">' . html_escape($row['categories']) . '</small>',
					'currency' => 'IDR',
					'admin' => (float) $row['admin'] ? 'Rp ' . number_format($row['admin'], 2, ',', '.') . '<br><small>Ditanggung ' .
						($row['bearer'] === 'company' ? 'perusahaan' : 'penerima') . '</small>' : '-',
					'jumlah' => '<span class="rp-amount">Rp ' . number_format($total['transfer'] / 100, 2, ',', '.') . '</span>',
					'option' => '<input type="checkbox" name="transfer" value="' . (int) $row['id'] . '" data-label="' .
						html_escape($row['no_pengajuan'] . ' · Rp ' . number_format($total['transfer'] / 100, 2, ',', '.')) . '" aria-label="Pilih ' .
						html_escape($row['no_pengajuan']) . ' Transfer ' . (int) $row['urutan'] . '">' .
						(function_exists('activity_history_link') ? activity_history_link($row['no_pengajuan']) : ''),
				);
			}
			// Setelah baris transfer, halaman yang sama diisi dokumen jalur lama periode baru.
			$room = $length - count($data);
			$query = array(
				'jenis_payment' => $jenis, 'periode' => 'baru', 'search' => array('value' => $search),
				'start' => max(0, $start - $page['filtered']), 'length' => $room, 'count_only' => $room < 1,
				'order_by' => array(array(2 => 'created_on', 8 => 'jumlah')[$column ?? -1] ?? '', strtoupper($direction)),
			);
			$legacy = $this->Pembayaran_material_model->list_req_payment_rows($query, $legacyAudit);
			$data = array_merge($data, $this->legacyQueueRows($legacy, $start + count($data)));
			$legacyTotal = $legacy['count'];
			if ($search !== '') {
				$all = $this->Pembayaran_material_model->list_req_payment_rows(
					array('jenis_payment' => $jenis, 'periode' => 'baru', 'search' => array('value' => ''), 'count_only' => true), $totalAudit);
				$legacyTotal = $all['count'];
			}
			if (empty($legacyAudit['queries_ok']) && $legacy['selection_error'] === '') {
				throw new RuntimeException('Daftar dokumen tidak lengkap.');
			}
			echo json_encode(array('draw' => $draw, 'recordsTotal' => $page['total'] + $legacyTotal,
				'recordsFiltered' => $page['filtered'] + $legacy['count'], 'selection_error' => $legacy['selection_error'], 'data' => $data)
				+ (isset($legacy['selected_count']) ? array('selected_count' => $legacy['selected_count']) : array()));
			$this->completeAudit('Menyiapkan daftar transfer', 1, array('row_count' => count($data)));
		} catch (Throwable $e) {
			echo json_encode(array('draw' => $draw, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => array(), 'error' => 'Daftar transfer gagal dimuat.'));
			$this->completeAudit('Daftar transfer tidak tersedia', 0, array('reason' => 'transfer_queue_failed'));
		}
	}

	/** Dokumen jalur lama dalam bentuk kolom tabel atas. Centangnya memakai pilihan dan form payment lama. */
	private function legacyQueueRows(array $list, $offset)
	{
		$numbers = $this->Pembayaran_material_model->pengajuan_numbers(array_map(function ($row) { return $row['no_dokumen']; }, $list['data']));
		$rows = array();
		foreach ($list['data'] as $i => $row) {
			$item = $list['items'][$i];
			$rows[] = array(
				'no' => $offset + $i + 1,
				'no_pengajuan' => '<b>' . html_escape($numbers[$row['no_dokumen']] ?? '-') . '</b>',
				'tgl' => $item->created_on ? date('d-M-Y', strtotime($item->created_on)) : '-',
				'company' => html_escape($row['company']),
				'penerima' => '-',
				'dokumen' => html_escape($row['no_dokumen']) . '<br><small class="text-muted">' . html_escape((string) $row['keperluan']) . '</small>',
				'currency' => html_escape($row['currency']),
				'admin' => '-',
				'jumlah' => '<span class="rp-amount">Rp ' . number_format((float) $item->jumlah, 2, ',', '.') . '</span>',
				'option' => $row['option'] . (function_exists('activity_history_link') ? activity_history_link($row['no_dokumen']) : ''),
			);
		}
		return $rows;
	}

	public function list_request_payment($jenis_payment)
	{
		$this->beginAudit(__FUNCTION__, array('jenis_payment' => $jenis_payment));
		$reset = $this->Pembayaran_material_model->refresh_list();
		$this->template->set('jenis_payment', $jenis_payment);
		// Tabel transfer tetap tampil walau antreannya kosong, supaya kedua format selalu terlihat.
		$this->template->set('rp_transfer_show', in_array((string) $jenis_payment, array('1', '2'), true) && Rp_transfer::installed($this->db) && has_permission($this->viewPermission));
		$this->template->title('List Request Payment');
		$this->template->render('list_request_payment');
		$this->completeAudit('Reset pilihan dan membuka daftar request pembayaran', $reset ? 1 : 0);
	}

	/** Isian rekening tujuan untuk dokumen jalur lama; belum menulis apa pun. */
	public function transfer_draft()
	{
		$this->auth->restrict($this->viewPermission);
		$this->beginAudit(__FUNCTION__, [], ['document_count']);
		try {
			if (!Rp_transfer::installed($this->db)) {
				throw new DomainException('Fitur transfer belum tersedia.');
			}
			$ids = $this->draftIds($this->input->get('ids'));
			if (Rp_transfer_payment::target($this->db, $ids, $this->Pembayaran_material_model::PERIODE_BARU_MULAI) !== 'transfer') {
				throw new DomainException('Dokumen ini dibayar lewat form lama.');
			}
			$documents = Rp_transfer::write($this->db->where_in('id', $ids)->get('payment_approve'))->result_array();
			$carried = Rp_transfer_payment::carriedAdmin($this->db, $ids, $this->Pembayaran_material_model::PERIODE_BARU_MULAI);
			$this->template->set(['ids' => implode(';', $ids), 'documents' => $documents, 'carried' => Rp_transfer::money($carried), 'locked' => $carried > 0,
				'jenis' => Rp_transfer_payment::jenis($this->db, array_column($documents, 'no_doc'))]);
			$this->template->title('Rekening Tujuan Transfer');
			$this->template->page_icon('fa fa-table');
			$this->template->render('transfer_draft');
			$this->completeAudit('Membuka isian rekening transfer', 1, ['document_count' => count($documents)]);
		} catch (Throwable $e) {
			$this->completeAudit('Isian rekening transfer gagal dimuat', 0, ['reason' => 'draft_unavailable']);
			show_error($e instanceof DomainException ? $e->getMessage() : 'Gagal membuka pembayaran transfer.', 400);
		}
	}

	private function draftIds($value)
	{
		return is_string($value) ? array_values(array_unique(array_filter(explode(';', $value), 'strlen'))) : [];
	}

	/** id 0 = draft dari dokumen jalur lama (dikirim sebagai draft[...]). */
	private function loadTransfer($id)
	{
		if ((int) $id !== 0) {
			return Rp_transfer_payment::find($this->db, (int) $id);
		}
		if (!Rp_transfer::installed($this->db)) {
			throw new DomainException('Fitur transfer belum tersedia.');
		}
		$input = $this->input->post('draft');
		if (!is_array($input)) {
			throw new DomainException('Isian rekening tujuan tidak ditemukan. Ulangi dari daftar pembayaran.');
		}
		return Rp_transfer_payment::draft($this->db, $this->draftIds($input['ids'] ?? null), $input, $this->Pembayaran_material_model::PERIODE_BARU_MULAI);
	}

	public function transfer_payment($id)
	{
		$this->auth->restrict($this->viewPermission);
		$this->beginAudit(__FUNCTION__, [], ['transfer_id', 'document_count']);
		try {
			$transfer = $this->loadTransfer($id);
			if ($transfer['status'] !== 'approved') {
				throw new DomainException('Transfer sudah dibayar.');
			}
			$refill = Rp_transfer::isRefillTransfer(array_column($transfer['docs'], 'kategori'));
			$this->template->set([
				'transfer' => $transfer, 'banks' => Rp_transfer_payment::banks($this->db, $refill ? '7' : $transfer['company_id']),
				'planned' => Rp_transfer_payment::planned($transfer),
				'jenis' => Rp_transfer_payment::jenis($this->db, array_column($transfer['docs'], 'no_dokumen')),
				'draft' => (int) $id === 0 ? $this->input->post('draft') : null,
			]);
			$this->template->title('Payment List');
			$this->template->page_icon('fa fa-table');
			$this->template->render('transfer_payment');
			$this->completeAudit('Membuka form pembayaran transfer', 1, ['transfer_id' => (int) $id, 'document_count' => count($transfer['docs'])]);
		} catch (Throwable $e) {
			$this->completeAudit('Form pembayaran transfer gagal dimuat', 0, ['reason' => 'transfer_unavailable']);
			show_error($e instanceof DomainException ? $e->getMessage() : 'Gagal membuka pembayaran transfer.', 400);
		}
	}

	public function preview_transfer_payment($id)
	{
		$this->auth->restrict($this->viewPermission);
		$this->beginAudit(__FUNCTION__, [], ['transfer_id', 'journal_count']);
		try {
			$transfer = $this->loadTransfer($id);
			$journal = Rp_transfer_payment::journal($this, $transfer, $this->input->post());
			$this->completeAudit('Membaca preview jurnal transfer', 1, ['transfer_id' => (int) $id, 'journal_count' => count($journal['rows'])]);
			echo json_encode(['status' => 1, 'rows' => $journal['rows']]);
		} catch (Throwable $e) {
			$this->completeAudit('Preview jurnal transfer gagal', 0, ['reason' => 'invalid_transfer_preview']);
			echo json_encode(['status' => 0, 'pesan' => $e instanceof DomainException ? $e->getMessage() : 'Preview jurnal gagal.']);
		}
	}

	public function save_transfer_payment($id)
	{
		$this->auth->restrict($this->viewPermission);
		$this->beginAudit(__FUNCTION__, ['transfer_id' => (int) $id], ['payment_number', 'document_count', 'journal_count']);
		$locked = false;
		$debug = $this->db->db_debug;
		$this->db->db_debug = false;
		try {
			Rp_transfer::requireAjaxPost($this->input);
			if (!Rp_transfer::installed($this->db)) {
				throw new DomainException('Schema pembayaran transfer belum siap.');
			}
			$files = Rp_transfer::uploadFiles($_FILES['upload_doc'] ?? []);
			if (!$files) {
				throw new DomainException('Bukti bayar wajib diunggah.');
			}
			Payment_reference::acquire($this->db);
			$locked = true;
			Payment_reference::transactional($this->db, ['tr_rp_transfer','tr_rp_transfer_file','tr_rp_pengajuan_d','tr_rp_pengajuan_h',
				'payment_approve','tr_payment_paid','tr_jurnal','tr_jurnal_payment_reference_aliases']);
			Rp_transfer::write($this->db->trans_begin());
			if ((int) $id === 0) {
				// Draft baru ditulis di sini, di dalam transaksi pembayaran: gagal apa pun = tidak ada transfer tersisa.
				$input = $this->input->post('draft');
				Rp_transfer_payment::lock($this->db, $this->draftIds(is_array($input) ? ($input['ids'] ?? null) : null) ?: ['']);
				$id = Rp_transfer_payment::create($this->db, $this->loadTransfer(0));
			}
			$transfer = Rp_transfer_payment::find($this->db, (int) $id, true);
			if ($transfer['status'] !== 'approved' || $transfer['id_payment']) {
				throw new DomainException('Transfer sudah dibayar. Periksa Record Payment.');
			}
			$journal = Rp_transfer_payment::journal($this, $transfer, $this->input->post());
			$bank = $journal['bank'];
			$actual = $journal['actual'];
			$date = $journal['date'];
			if (!$bank || ($this->input->post('payment_bank') ?? '') === '') {
				throw new DomainException('Pilih bank pembayar dan isi Payment Bank.');
			}
			if ($actual['difference'] && $actual['note'] === '') {
				throw new DomainException('Keterangan Pembayaran wajib karena ada selisih dari pengajuan.');
			}
			$voucher = Rp_transfer_payment::nextVoucher($this->db, $date);
			$user = $this->auth->user_id();
			$ids = array_column($transfer['docs'], 'payment_approval_id');
			$rows = [];
			foreach ($journal['rows'] as $i => $row) {
				$rows[] = $row + ['no_transaksi' => $voucher, 'no_jurnal' => $this->Pembayaran_material_model->generate_id_invoice_jurnal($i + 1),
					'created_by' => $user, 'created_date' => date('Y-m-d'), 'sts' => 0];
			}
			Payment_journal_validator::validate($rows);
			$processedAt = date('Y-m-d H:i:s');
			Rp_transfer::write($this->db->insert('tr_payment_paid', [
				'id' => $voucher, 'bank_charge' => Rp_transfer::money($actual['charge']),
				'admin_charge_bearer' => $actual['mode'] === 'recipient' ? 'recipient' : 'company',
				'created_by' => $user, 'created_on' => $processedAt,
			]));
			// Nomor BBK diberi di transaksi yang sama: bulan dari tanggal bayar, urut sesuai proses.
			Bbk_voucher::assign($this->db, $voucher, $transfer['company_id'], $processedAt, $date);
			Rp_transfer::write($this->db->where_in('id', $ids)->where('status', 1)->update('payment_approve', [
				'id_payment' => $voucher, 'tgl_bayar' => $date, 'keterangan_pembayaran' => $actual['note'],
				'coa_bank' => $bank['coa_bank'], 'nm_coa_bank' => $bank['nama_bank'],
				'mata_uang' => 'IDR', 'kurs_payment' => 1, 'nm_supplier' => $transfer['nama'],
				'payment_bank' => Rp_transfer::money($actual['bank']), 'total_payment' => Rp_transfer::money($actual['net']),
				'selisih' => Rp_transfer::money(-$actual['adjustment']), 'status' => 2,
			]));
			if ($this->db->affected_rows() !== count($ids)) {
				throw new RuntimeException('Anggota transfer berubah saat dibayar.');
			}
			require_once dirname(__DIR__).'/libraries/Transport_paid_status.php';
			Rp_transfer::write(Transport_paid_status::mark($this->db, $ids));
			Rp_transfer::write($this->db->insert_batch('tr_jurnal', $rows));
			if (!$journal['refill']) {
				$this->writePaymentAliases($voucher, $ids);
			}
			foreach ($files as $file) {
				Rp_transfer::write($this->db->insert('tr_rp_transfer_file', $file + ['id_transfer' => $transfer['id']]));
			}
			Rp_transfer::write($this->db->update('tr_rp_transfer', [
				'id_payment' => $voucher, 'actual_bearer' => $actual['mode'], 'status' => 'paid',
			], ['id' => $transfer['id'], 'status' => 'approved']));
			if ($this->db->affected_rows() !== 1 || !$this->auditCommit()) {
				throw new RuntimeException('Commit pembayaran tidak terkonfirmasi.');
			}
			$this->completeAudit('Menyimpan pembayaran transfer dan jurnal staging', 1, [
				'transfer_id' => (int) $id, 'payment_number' => $voucher, 'document_count' => count($ids), 'journal_count' => count($rows),
			]);
			echo json_encode(['status' => 1, 'pesan' => 'Pembayaran ' . $voucher . ' tersimpan. Jurnal siap diposting di Jurnal All.']);
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			$this->completeAudit('Pembayaran transfer gagal', 0, ['transfer_id' => (int) $id, 'reason' => 'transfer_payment_failed']);
			echo json_encode(['status' => 0, 'pesan' => $e instanceof DomainException ? $e->getMessage() : 'Pembayaran gagal. Periksa riwayat sebelum mencoba lagi.']);
		} finally {
			if ($locked) {
				Payment_reference::release($this->db);
			}
			$this->db->db_debug = $debug;
		}
	}

	public function check_payment()
	{
		$this->beginAudit(__FUNCTION__, array('payment_id' => $this->input->post('id'), 'checked' => $this->input->post('checked')));
		$id = $this->input->post('id');
		$checked = $this->input->post('checked');
		$valid = 0; $reason = 'invalid_input'; $message = 'Pilihan pembayaran tidak valid.';
		if (is_scalar($id) && trim((string) $id) !== '' && is_scalar($checked) && in_array((string) $checked, array('0', '1'), true)) {
			try {
				$this->Pembayaran_material_model->change_payment_selection($this->auth->user_id(), (string) $id, (string) $checked === '1');
				$valid = 1; $reason = 'saved'; $message = 'Pilihan pembayaran diperbarui.';
			} catch (Throwable $e) {
				$reason = $e instanceof DomainException ? 'incompatible_selection' : 'operation_failure';
				$message = $e instanceof DomainException ? $e->getMessage() : 'Pilihan pembayaran gagal disimpan. Silakan coba lagi.';
			}
		}
		$this->completeAudit('Mengubah pilihan pembayaran', $valid, array('reason' => $reason));
		echo json_encode(array('status' => $valid, 'pesan' => $message));
	}

	public function clear_choosed_payment()
	{
		$this->beginAudit(__FUNCTION__);
		$valid = $this->Pembayaran_material_model->refresh_list() ? 1 : 0;
		$this->completeAudit('Mengubah pilihan pembayaran', $valid);
		echo json_encode(array('status' => $valid, 'pesan' => $valid ? 'Pilihan pembayaran dikosongkan.' : 'Pilihan pembayaran gagal dikosongkan.'));
	}

	public function proses_payment()
	{
		$this->beginAudit(__FUNCTION__, array(), array('document_count', 'has_admin_fee'));
		$id_user = $this->auth->user_id();
		$arr_choosed_payment = array();
		try {
			$arr_choosed_payment = $this->Pembayaran_material_model->chosen_payment_ids($id_user);
			if ($arr_choosed_payment) { $this->Pembayaran_material_model->validate_payment_selection($arr_choosed_payment); }

			$has_admin_fee = false;
			if (!empty($arr_choosed_payment)) {
				// Cek apakah ada biaya admin > 0 di payment_approve
				$check_admin = $this->auditQuery($this->db->select('id')
					->from('payment_approve')
					->where_in('id', $arr_choosed_payment)
					->where('admin_bank >', 0)
					->get()
					)->num_rows();

				if ($check_admin > 0) {
					$has_admin_fee = true;
				} else {
					// Fallback cek ke tr_rp_pengajuan_d via no_doc jika di payment_approve admin_bank belum tersinkron
					$docs = $this->auditQuery($this->db->select('no_doc')
						->from('payment_approve')
						->where_in('id', $arr_choosed_payment)
						->get()
						)->result();
					if (!empty($docs)) {
						$doc_numbers = [];
						foreach ($docs as $d) {
							if (!empty($d->no_doc)) {
								$doc_numbers[] = $d->no_doc;
							}
						}
						if (!empty($doc_numbers)) {
							$check_rp_admin = $this->auditQuery($this->db->select('id')
								->from('tr_rp_pengajuan_d')
								->where_in('no_dokumen', $doc_numbers)
								->where('admin >', 0)
								->get()
								)->num_rows();
							if ($check_rp_admin > 0) {
								$has_admin_fee = true;
							}
						}
					}
				}
			}

			// Dokumen periode baru yang memenuhi syarat dibayar lewat form transfer.
			$target = $arr_choosed_payment && Rp_transfer::installed($this->db) && has_permission($this->viewPermission)
				? Rp_transfer_payment::target($this->db, $arr_choosed_payment, $this->Pembayaran_material_model::PERIODE_BARU_MULAI) : 'legacy';

			$this->completeAudit('Memproses pilihan pembayaran', $this->auditQueriesOk ? 1 : 0, array('document_count' => count($arr_choosed_payment), 'has_admin_fee' => $has_admin_fee));
			echo json_encode([
				'status' => $this->auditQueriesOk ? 1 : 0,
				'pesan' => $this->auditQueriesOk ? '' : 'Pilihan pembayaran gagal diperiksa.',
				'count_choosed_payment' => count($arr_choosed_payment),
				'arr_choosed_payment' => implode(';', $arr_choosed_payment),
				'has_admin_fee' => $has_admin_fee,
				'target' => $target
			]);
		} catch (Throwable $e) {
			$this->completeAudit('Pilihan pembayaran ditolak', 0, array('reason' => $e instanceof DomainException ? 'incompatible_selection' : 'operation_failure'));
			echo json_encode(array('status' => 0, 'pesan' => $e instanceof DomainException ? $e->getMessage() : 'Pilihan pembayaran gagal diperiksa.',
				'count_choosed_payment' => 0, 'arr_choosed_payment' => '', 'has_admin_fee' => false));
			return;
		}

	}

	/**
	 * Company nomor BBK pembayaran jalur lama: company Payment Hutang, lalu baris kredit bank di jurnal,
	 * lalu company dokumen. Ditolak bila tidak satu company yang dikenali agar nomor tidak salah company.
	 */
	private function bbkCompany($hutangCompany, array $journal, $bankCoa, array $payments)
	{
		$company = $hutangCompany !== null ? Bbk_voucher::companyOf('', $hutangCompany) : Bbk_voucher::companyFromJournal($journal, $bankCoa);
		if ($company !== null) {
			return $company;
		}
		$companies = [];
		foreach ($payments as $payment) {
			$resolved = $this->Pembayaran_material_model->resolve_document_company($payment->no_doc, $payment->tipe ?? null);
			$found = Bbk_voucher::companyOf($resolved['id_company'], $resolved['nm_company']);
			if ($found === null) {
				$companies = [];
				break;
			}
			$companies[$found] = true;
		}
		if (count($companies) !== 1) {
			throw new DomainException('Company pembayaran tidak dapat ditentukan untuk nomor BBK. Periksa company dokumen dan jurnal.');
		}
		return (string) key($companies);
	}

	public function save_payment()
	{
		$this->beginAudit(__FUNCTION__, array(), array('payment_ids', 'document_count', 'payment_date', 'amount', 'payment_number', 'upload_failed_count', 'journal_count', 'admin_charge_bearer'));
		$uploadFailed = 0;
		$post = $this->input->post();

		$post['mata_uang'] = 'IDR';
		$post['kurs_payment'] = 1;

		// Validasi field wajib
		$required_fields = ['bank', 'tgl_bayar', 'keterangan_pembayaran', 'mata_uang', 'payment_bank', 'total_payment', 'id_payment', 'kurs_payment'];
		foreach ($required_fields as $field) {
			if (!isset($post[$field]) || $post[$field] === '') {
				$this->completeAudit('Pembayaran ditolak', 0, array('reason' => 'invalid_input'));

			echo json_encode(['status' => 0, 'pesan' => "Field {$field} wajib diisi!"]);
				return;
			}
		}

		// Validate admin_charge_bearer
		$admin_charge_bearer = isset($post['admin_charge_bearer']) ? $post['admin_charge_bearer'] : '';
		if (!in_array($admin_charge_bearer, ['company', 'recipient'])) {
			$this->completeAudit('Pembayaran ditolak', 0, array('reason' => 'invalid_admin_charge_bearer'));
			echo json_encode(['status' => 0, 'pesan' => 'Parameter penanggung admin charge tidak valid']);
			return;
		}


		require_once dirname(__DIR__, 2).'/jurnal_all/libraries/Payment_reference.php';
		$referenceLocked = false;
		try {
			Payment_reference::acquire($this->db);
			$referenceLocked = true;
			if (!is_string($post['id_payment'])) { throw new RuntimeException('Invalid payment selection'); }
			$selectedIds = explode(',', $post['id_payment']);
			if (!$this->db->trans_begin()) { throw new RuntimeException('Payment transaction unavailable'); }
			$this->Pembayaran_material_model->lock_payment_selection($this->auth->user_id());
			$this->Pembayaran_material_model->validate_payment_selection($selectedIds);
			$payments = $this->auditQuery($this->db->where_in('id', $selectedIds)->get('payment_approve'))->result();
			$details = [];
			if (isset($post['dt']) && !is_array($post['dt'])) { throw new DomainException('Detail payment tidak valid.'); }
			foreach (($post['dt'] ?? []) as $detail) {
				if (!is_array($detail) || !isset($detail['id_payment']) || !is_scalar($detail['id_payment']) || isset($details[$detail['id_payment']])) {
					throw new DomainException('Detail payment tidak valid atau duplikat.');
				}
				if (!isset($detail['tipe_pph']) || !is_scalar($detail['tipe_pph']) || !in_array((string) $detail['tipe_pph'], ['', '1', '2', '21', '23'], true)) {
					throw new DomainException('Tipe PPh payment tidak valid.');
				}
				$details[$detail['id_payment']] = $detail;
			}
			$totals = $this->Pembayaran_material_model->payment_totals($payments, $details, ($post['bank_charge'] ?? '') === '' ? '0' : $post['bank_charge'], $admin_charge_bearer);
			if ($totals !== null) {
				if ($this->Pembayaran_material_model->payment_cents($post['total_payment']) !== $totals['total']) {
					throw new DomainException('Total payment berubah atau tidak sesuai detail dokumen. Muat ulang form.');
				}
				if (!$totals['bank'] || $this->Pembayaran_material_model->payment_cents($post['payment_bank']) !== $totals['bank']) {
					throw new DomainException('Payment Bank harus sesuai total setelah PPh: Rp '.$this->Pembayaran_material_model->payment_decimal($totals['bank']).'.');
				}
				if (!is_scalar($post['bank'])) { throw new DomainException('Bank payment tidak valid.'); }
				$bank = $this->auditQuery($this->db->get_where('ms_bank', ['id' => $post['bank'], 'deleted' => '0']))->row();
				if (!$bank || empty($bank->coa_bank)) { throw new DomainException('COA bank payment tidak ditemukan.'); }
				$post['bank'] = $bank->coa_bank;
				// Validasi balance tetap lebih dahulu agar alasan jurnal lama yang gagal tidak berubah.
				$journalCheck = [];
				foreach (($post['jurnal_ls'] ?? []) as $row) {
					if (!is_array($row)) { throw new Invalid_payment_journal('Baris jurnal pembayaran tidak valid.'); }
					$journalCheck[] = array_merge($row, ['no_transaksi' => 'payment', 'jenis_transaksi' => 'Payment']);
				}
				Payment_journal_validator::validate($journalCheck);
				$this->Pembayaran_material_model->validate_payment_journal($post['jurnal_ls'], $totals, $post['bank'], $payments);
				$post['dt'] = array_values($totals['details']);
				$post['total_payment'] = $this->Pembayaran_material_model->payment_decimal($totals['total']);
				$post['payment_bank'] = $this->Pembayaran_material_model->payment_decimal($totals['bank']);
				$post['bank_charge'] = $this->Pembayaran_material_model->payment_decimal($totals['admin']);
			}
			$get_coa_bank = $this->auditQuery($this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $post['bank']]))->row();
			$nm_coa_bank = '';
			$kode_bank = '';
			if (!empty($get_coa_bank)) {
				$nm_coa_bank = $get_coa_bank->nama;
				// DBACC (GL) tidak punya kolom kode_bank (hanya DB company); fallback kosong agar tidak Notice.
				$kode_bank = $get_coa_bank->kode_bank ?? '';
			}

			$id_payment_paid = $this->Pembayaran_material_model->generate_id_payment_paid($kode_bank, $post['tgl_bayar']);
			$this->auditQuery($id_payment_paid);
			if (!$id_payment_paid) { throw new RuntimeException('Payment number unavailable'); }
			if ((new Payment_reference($this))->rows($id_payment_paid)) {
				throw new DomainException('Nomor pembayaran bertabrakan dengan kelompok jurnal Payment lama; perlu rekonsiliasi.');
			}
			// Tanpa tabel alias (migrasi 008) keterangan tetap berakhiran id approval; dengan alias, akhiran = voucher.
			$aliasReady = (bool) $this->db->table_exists('tr_jurnal_payment_reference_aliases');
			$descriptionVoucher = $aliasReady ? $id_payment_paid : null;

			$config['upload_path'] = 'assets/expense/';
			$config['allowed_types'] = '*';
			$config['remove_spaces'] = TRUE;
			$config['encrypt_name'] = TRUE;
			$uploaded_files = [];

			if (!empty($_FILES['upload_doc']['name'])) {
				if (is_array($_FILES['upload_doc']['name'])) {
					$count_files = count($_FILES['upload_doc']['name']);
					for ($i = 0; $i < $count_files; $i++) {
						if (!empty($_FILES['upload_doc']['name'][$i])) {
							$_FILES['file']['name']     = $_FILES['upload_doc']['name'][$i];
							$_FILES['file']['type']     = $_FILES['upload_doc']['type'][$i];
							$_FILES['file']['tmp_name'] = $_FILES['upload_doc']['tmp_name'][$i];
							$_FILES['file']['error']    = $_FILES['upload_doc']['error'][$i];
							$_FILES['file']['size']     = $_FILES['upload_doc']['size'][$i];

							$this->upload->initialize($config);
							if ($this->upload->do_upload('file')) {
								$uploadData = $this->upload->data();
								$uploaded_files[] = $uploadData['file_name'];
							} else { $uploadFailed++; }
						}
					}
				} else {
					$_FILES['file']['name']     = $_FILES['upload_doc']['name'];
					$_FILES['file']['type']     = $_FILES['upload_doc']['type'];
					$_FILES['file']['tmp_name'] = $_FILES['upload_doc']['tmp_name'];
					$_FILES['file']['error']    = $_FILES['upload_doc']['error'];
					$_FILES['file']['size']     = $_FILES['upload_doc']['size'];

					$this->upload->initialize($config);
					if ($this->upload->do_upload('file')) {
						$uploadData = $this->upload->data();
						$uploaded_files[] = $uploadData['file_name'];
					} else { $uploadFailed++; }
				}
			}

			$filenames = '';
			if (!empty($uploaded_files)) {
				$filenames = (count($uploaded_files) === 1) ? $uploaded_files[0] : json_encode($uploaded_files);
			}

			$processedAt = date('Y-m-d H:i:s');
			$insert_payment_paid = $this->auditWrite($this->db->insert('tr_payment_paid', [
				'id' => $id_payment_paid,
				'bank_charge' => str_replace(',', '', $post['bank_charge']),
				'admin_charge_bearer' => $admin_charge_bearer,
				'created_by' => $this->auth->user_id(),
				'created_on' => $processedAt
			]));
			if (!$insert_payment_paid) {
				throw new Exception($this->db->error($insert_payment_paid));
			}

			$total_payment_clean = str_replace(',', '', $post['total_payment']);
			$payment_bank_clean = str_replace(',', '', $post['payment_bank']);
			$kurs_payment_clean = str_replace(',', '', $post['kurs_payment']);

			$this->db->where_in('id', explode(',', $post['id_payment']));
			$update_payment1 = $this->auditWrite($this->db->update('payment_approve', [
				'id_payment' => $id_payment_paid,
				'tgl_bayar' => $post['tgl_bayar'],
				'supplier' => $post['supplier_input'],
				'keterangan_pembayaran' => $post['keterangan_pembayaran'],
				'coa_bank' => $post['bank'],
				'nm_coa_bank' => $nm_coa_bank,
				'mata_uang' => $post['mata_uang'],
				'payment_bank' => $payment_bank_clean,
				'total_payment' => $total_payment_clean,
				'selisih' => ($total_payment_clean - $payment_bank_clean),
				'status' => 2,
				'link_doc' => $filenames,
				'id_supplier' => $post['supplier_input'],
				'nm_supplier' => $post['nm_supplier_input'],
				'kurs_payment' => $kurs_payment_clean
			]));
			if (!$update_payment1) {
				throw new Exception($this->db->error($update_payment1));
			}
			require_once dirname(__DIR__).'/libraries/Transport_paid_status.php';
			$this->auditWrite(Transport_paid_status::mark($this->db, explode(',', $post['id_payment'])));

			$kurs_invoice = 0;
			$last_detail_ppn = 0;

			if (!empty($post['dt'])) {
				foreach ($post['dt'] as $detail) {
					$pph_type = (string) $detail['tipe_pph'];
					$tipe_pph = $pph_type === '' ? '' : 'PPH '.(['1' => '23', '2' => '22'][$pph_type] ?? $pph_type);

					$this->db->where('id', $detail['id_payment']);
					$update_payment_detail = $this->auditWrite($this->db->update('payment_approve', [
						'total_ppn' => str_replace(',', '', $detail['nilai_ppn']),
						'total_pph' => str_replace(',', '', $detail['nilai_pph']),
						'tipe_pph' => $tipe_pph
					]));

					$kurs_invoice = $detail['kurs_invoice'] ?? 1;
					$last_detail_ppn = str_replace(',', '', $detail['nilai_ppn']);
					if (!$update_payment_detail) {
						throw new Exception($this->db->error($update_payment_detail));
					}
				}
			}

			$arr_jurnal = [];
			$no_jurnal = 1;

			// Cek apakah semua payment bertipe petty_cash_hutang
			$processed_ids_check = explode(',', $post['id_payment']);
			$this->db->where_in('id', $processed_ids_check);
			$this->db->where('tipe !=', 'petty_cash_hutang');
			$non_petty_count = $this->auditQuery($this->db->count_all_results('payment_approve'));
			$is_all_petty_cash_hutang = ($non_petty_count == 0);

			// Debug: log data jurnal_refill_pettycash yang diterima
			if (isset($post['jurnal_refill_pettycash'])) {
			}

			$hutang_company = null;
			// Save Jurnal Hutang if it's all petty cash hutang
			if ($is_all_petty_cash_hutang) {
				// PC-R-05/PC-R-07: COA Hutang ke STM / Piutang menurut company, bank pembayar dan Bank STM penerima
				// dipilih saat Payment. Akun jurnal dari form divalidasi terhadap turunan server (DomainException -> rollback).
				$hutang_total = 0;
				foreach ($payments as $_p) { $hutang_total += (float) $_p->jumlah; }
				$hutang_guard = function ($query) { return $this->auditQuery($query); };
				$hutang_company = $this->Pembayaran_material_model->petty_hutang_company($payments, $hutang_guard);
				$hutang_accounts = $this->Pembayaran_material_model->petty_hutang_accounts(
					$hutang_company,
					$post['bank'],
					isset($post['bank_stm']) ? $post['bank_stm'] : '',
					$hutang_guard
				);
				$this->Pembayaran_material_model->validate_petty_hutang_journal(
					isset($post['jurnal_hutang_1']) ? $post['jurnal_hutang_1'] : null,
					isset($post['jurnal_hutang_2']) ? $post['jurnal_hutang_2'] : null,
					$hutang_accounts,
					$hutang_total
				);

				if (isset($post['jurnal_hutang_1'])) {
					foreach ($post['jurnal_hutang_1'] as $jr) {
						$coa_nm = $jr['nama_account'];
						if (!empty($jr['coa'])) {
							$nm_coa = $this->auditQuery($this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $jr['coa']]))->row();
							if (!empty($nm_coa)) {
								$coa_nm = $nm_coa->nama;
							}
						}

						$id_jurnal = $this->Pembayaran_material_model->generate_id_invoice_jurnal($no_jurnal);
					$this->auditQuery($id_jurnal);
					if (!$id_jurnal) { throw new RuntimeException('Journal number unavailable'); }
						$arr_jurnal[] = [
							'no_jurnal' => $id_jurnal,
							'tgl_jurnal' => $jr['tanggal_jurnal'],
							'coa' => $jr['coa'],
							'id_company' => ($jr['company'] == 'STM') ? 1 : 1, // Defaulting to 1, or can map VUCA/SUSTAIN
							'nm_company' => $jr['company'],
							'nm_coa' => $coa_nm,
							'debit' => str_replace(',', '', $jr['debit']),
							'kredit' => str_replace(',', '', $jr['kredit']),
							'keterangan' => $jr['keterangan'],
							'sts' => '0',
							'no_transaksi' => $post['id_payment'],
							'jenis_transaksi' => 'Payment Hutang Petty Cash',
							'created_by' => $this->auth->user_id(),
							'created_date' => date('Y-m-d H:i:s')
						];
						$no_jurnal++;
					}
				}
				if (isset($post['jurnal_hutang_2'])) {
					foreach ($post['jurnal_hutang_2'] as $jr) {
						$coa_nm = $jr['nama_account'];
						if (!empty($jr['coa'])) {
							$nm_coa = $this->auditQuery($this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $jr['coa']]))->row();
							if (!empty($nm_coa)) {
								$coa_nm = $nm_coa->nama;
							}
						}

						$id_jurnal = $this->Pembayaran_material_model->generate_id_invoice_jurnal($no_jurnal);
					$this->auditQuery($id_jurnal);
					if (!$id_jurnal) { throw new RuntimeException('Journal number unavailable'); }
						$arr_jurnal[] = [
							'no_jurnal' => $id_jurnal,
							'tgl_jurnal' => $jr['tanggal_jurnal'],
							'coa' => $jr['coa'],
							'id_company' => ($jr['company'] == 'STM') ? 1 : 1,
							'nm_company' => $jr['company'],
							'nm_coa' => $coa_nm,
							'debit' => str_replace(',', '', $jr['debit']),
							'kredit' => str_replace(',', '', $jr['kredit']),
							'keterangan' => $jr['keterangan'],
							'sts' => '0',
							'no_transaksi' => $id_payment_paid,
							'jenis_transaksi' => 'Payment Hutang Petty Cash',
							'created_by' => $this->auth->user_id(),
							'created_date' => date('Y-m-d H:i:s')
						];
						$no_jurnal++;
					}
				}
			}

			// Jurnal utama hanya diproses jika BUKAN petty_cash_hutang semua
			if (!$is_all_petty_cash_hutang && isset($post['jurnal_ls'])) {
				// print_r($post['jurnal_ls']);
				// exit;
				foreach ($post['jurnal_ls'] as $item_jurnal) {
					// if (isset($item_jurnal['tanggal_jurnal'])) {

					$tipe_jurnal = 'Payment';

					$id_jurnal = $this->Pembayaran_material_model->generate_id_invoice_jurnal($no_jurnal);
					$this->auditQuery($id_jurnal);
					if (!$id_jurnal) { throw new RuntimeException('Journal number unavailable'); }

					$ket_jurnal = $this->paymentJournalDescription($item_jurnal['keterangan'], $item_jurnal['id_payment_ref'] ?? null, $selectedIds, $descriptionVoucher);

					$arr_jurnal[] = [
						'no_jurnal' => $id_jurnal,
						'tgl_jurnal' => $item_jurnal['tanggal_jurnal'],
						'coa' => $item_jurnal['coa'],
						'id_company' => $item_jurnal['id_company'],
						'nm_company' => $item_jurnal['nm_company'],
						'nm_coa' => $item_jurnal['nm_coa'],
						'debit' => $item_jurnal['debit'],
						'kredit' => $item_jurnal['kredit'],
						'keterangan' => $ket_jurnal,
						'no_transaksi' => $tipe_jurnal === 'Payment' ? $id_payment_paid : $post['id_payment'],
						'jenis_transaksi' => $tipe_jurnal,
						'id_divisi' => $item_jurnal['id_divisi'],
						'nm_divisi' => $item_jurnal['nm_divisi'],
						'created_by' => $this->auth->user_id(),
						'created_date' => date('Y-m-d')
					];

					$no_jurnal++;
					// }
				}
			}

			if (isset($post['jurnal_refill_pettycash'])) {
				foreach ($post['jurnal_refill_pettycash'] as $item_jurnal) {
					$tipe_jurnal = 'Payment';

					$id_jurnal = $this->Pembayaran_material_model->generate_id_invoice_jurnal($no_jurnal);
					$this->auditQuery($id_jurnal);
					if (!$id_jurnal) { throw new RuntimeException('Journal number unavailable'); }

					$ket_jurnal = $this->paymentJournalDescription((isset($item_jurnal['keterangan']) ? $item_jurnal['keterangan'] : (isset($item_jurnal['deskripsi']) ? $item_jurnal['deskripsi'] : '')), $item_jurnal['id_payment_ref'] ?? null, $selectedIds, $descriptionVoucher);

					$arr_jurnal[] = [
						'no_jurnal' => $id_jurnal,
						'tgl_jurnal' => $item_jurnal['tanggal_jurnal'],
						'coa' => $item_jurnal['coa'],
						'id_company' => 1,
						'nm_company' => $item_jurnal['nm_company'],
						'nm_coa' => isset($item_jurnal['nm_coa']) ? $item_jurnal['nm_coa'] : (isset($item_jurnal['nm_account']) ? $item_jurnal['nm_account'] : ''),
						'debit' => $item_jurnal['debit'],
						'kredit' => $item_jurnal['kredit'],
						'keterangan' => $ket_jurnal,
						'no_transaksi' => $id_payment_paid,
						'jenis_transaksi' => 'Refill Pettycash',
						'id_divisi' => (isset($item_jurnal['id_divisi']) ? $item_jurnal['id_divisi'] : ''),
						'nm_divisi' => (isset($item_jurnal['nm_divisi']) ? $item_jurnal['nm_divisi'] : ''),
						'created_by' => $this->auth->user_id(),
						'created_date' => date('Y-m-d')
					];

					$no_jurnal++;
				}
			}
			// else {
			// 	throw new Exception('Data jurnal tidak terdeteksi !');
			// }

			// print_r($arr_jurnal);
			// exit;

			Payment_journal_validator::validate($arr_jurnal);
			// if (!empty($arr_jurnal)) {
			if (!empty($arr_jurnal)) {
				$insert_jurnal = $this->auditWrite($this->db->insert_batch('tr_jurnal', $arr_jurnal));
				if (!$insert_jurnal) {
					throw new Exception('Data jurnal gagal dibuat !');
				}
				if ($aliasReady && in_array('Payment', array_column($arr_jurnal, 'jenis_transaksi'), true)) {
					$this->writePaymentAliases($id_payment_paid, $selectedIds);
				}
			}
			// Nomor BBK diberi di transaksi yang sama: bulan dari tanggal bayar, urut sesuai proses.
			if (Bbk_voucher::applies($processedAt)) {
				Bbk_voucher::assign($this->db, $id_payment_paid, $this->bbkCompany($hutang_company, $arr_jurnal, $post['bank'], $payments), $processedAt, $post['tgl_bayar']);
			}

			$no_payment = $post['id_payment'];

			// Proses jurnal accounting (jurnaltras, DBACC.jurnal, japh, kartu_hutang)
			// hanya jika BUKAN petty_cash_hutang semua
			if (!$is_all_petty_cash_hutang) {

				if ($post['mata_uang'] == 'IDR') {
					$jenis_jurnal = 'BUK001';
					$kurs         = 1;
					$selisih      = 0;
					$hutang       = ($total_payment_clean * $kurs) + ($last_detail_ppn * $kurs);
				} else {
					$jenis_jurnal = 'BUK004';
					$kurs         = $kurs_payment_clean;
					$selisih      = $kurs - $kurs_invoice;
					$hutang       = ($total_payment_clean * $kurs_invoice) + ($last_detail_ppn * $kurs_invoice);
				}

				$bank_coa     = $post['bank'];
				$no_request   = $post['id_payment'];
				$keterangan   = $post['keterangan_pembayaran'];
				$bankcharge   = (str_replace(',', '', $post['bank_charge'])) * $kurs;
				$bank_nilai   = $payment_bank_clean * $kurs;
				$ap           = $total_payment_clean;
				$selisihkurs  = $selisih * $ap;

				$selisihdebet  = 0;
				$selisihkredit = 0;
				if ($selisihkurs < 0) {
					$selisihdebet  = 0;
					$selisihkredit = $selisihkurs * (-1);
				} elseif ($selisihkurs > 0) {
					$selisihdebet  = $selisihkurs;
					$selisihkredit = 0;
				}

				$nomor_jurnal = $nomor_jurnal = $jenis_jurnal . $no_payment . rand(100, 999);
				$payment_date = $post['tgl_bayar'];
				$id_supplier = $post['supplier_input'];
				$nm_supplier = $post['nm_supplier_input'];
				$no_reff     = $post['id_payment'];
				$Username    = $this->auth->user_id();

				$datajurnal1 = $this->auditQuery($this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal=? order by parameter_no", [$jenis_jurnal]))->result();
				$det_Jurnaltes1 = array();
				foreach ($datajurnal1 as $rec) {
					if ($rec->parameter_no == "1") {
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $bank_coa,
							'keterangan' => $no_request . '. ' . $keterangan,
							'no_request' => $id_payment_paid,
							'kredit' => ($bank_nilai),
							'debet' => 0,
							'no_reff' => $no_request,
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $id_supplier,
							'stspos' => '1'
						);
					}
					if ($rec->parameter_no == "2") {
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $rec->no_perkiraan,
							'keterangan' => $no_request . '. ' . $keterangan,
							'no_request' => $id_payment_paid,
							'kredit' => 0,
							'debet' => $hutang,
							'no_reff' => $no_request,
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $id_supplier,
							'stspos' => '1'
						);
					}

					if ($rec->parameter_no == "4") {
						$admin_debit = ($admin_charge_bearer === 'recipient') ? 0 : $bankcharge;
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $rec->no_perkiraan,
							'keterangan' => $no_request . '. ' . $keterangan,
							'no_request' => $id_payment_paid,
							'kredit' => 0,
							'debet' => $admin_debit,
							'no_reff' => $no_request,
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $id_supplier,
							'stspos' => '1'
						);
					}

					if ($jenis_jurnal == 'BUK004') {
						if ($rec->parameter_no == "5") {
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $rec->no_perkiraan,
								'keterangan' => $no_request . '. ' . $keterangan,
								'no_request' => $id_payment_paid,
								'kredit' => $selisihkredit,
								'debet' => $selisihdebet,
								'no_reff' => $no_request,
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $id_supplier,
								'stspos' => '1'
							);
						}
					}
				}
				if ($totals !== null) {
					// Jurnal accounting memakai pajak dan bank yang sudah tervalidasi pada staging.
					$det_Jurnaltes1 = [];
					foreach ($arr_jurnal as $line) {
						if ($line['jenis_transaksi'] !== 'Payment') { continue; }
						$det_Jurnaltes1[] = [
							'nomor' => $nomor_jurnal, 'tanggal' => $payment_date, 'tipe' => 'BUK',
							'no_perkiraan' => $line['coa'], 'keterangan' => $line['keterangan'],
							'no_request' => $id_payment_paid, 'no_reff' => $no_request, 'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $id_supplier, 'stspos' => '1', 'kredit' => $line['kredit'], 'debet' => $line['debit']
						];
					}
				}
				$insert_jurnal_tras = $this->auditWrite($this->db->insert_batch('jurnaltras', $det_Jurnaltes1));
				if (!$insert_jurnal_tras) {
					throw new Exception('Input JurnalTras gagal !');
				}

				//auto jurnal
				$tanggal = $payment_date;
				$Bln	= substr($tanggal, 5, 2);
				$Thn	= substr($tanggal, 0, 4);
				$Nomor_JV = $this->Jurnal_model->get_no_buk('101', $tanggal);
				$this->auditQuery($Nomor_JV);
				if (!$Nomor_JV) { throw new RuntimeException('Journal number unavailable'); }
				$total = 0;
				foreach ($det_Jurnaltes1 as $vals) {
					$datadetail = array(
						'tipe'			=> 'BUK',
						'nomor'			=> $Nomor_JV,
						'tanggal'		=> $tanggal,
						'no_perkiraan'	=> $vals['no_perkiraan'],
						'keterangan'	=> $vals['keterangan'],
						'no_reff'		=> $vals['no_reff'],
						'debet'			=> $vals['debet'],
						'kredit'		=> $vals['kredit'],
					);
					$total = ($total + $vals['debet']);
					$insert_jurnal_det = $this->auditWrite($this->db->insert(DBACC . '.jurnal', $datadetail));
					if (!$insert_jurnal_det) {
						throw new Exception('Input Jurnal Detail gagal !');
					}
				}

				$keterangan		= 'Pembayaran ' . $no_reff;
				$dataJVhead = array(
					'nomor' 	    	=> $Nomor_JV,
					'tgl'	         	=> $tanggal,
					'jml'	            => $total,
					'jenis_ap'	        => 'V',
					'bayar_kepada'		=> $nm_supplier,
					'kdcab'				=> '101',
					'jenis_reff' 		=> 'BUK',
					'no_reff' 			=> $no_reff,
					'note'				=> $keterangan,
					'user_id'			=> $Username,
					'ho_valid'			=> '',
				);

				$insert_japh = $this->auditWrite($this->db->insert(DBACC . '.japh', $dataJVhead));
				if (!$insert_japh) {
					throw new Exception('Insert JAPH gagak !');
				}
				$Qry_Update_Cabang_acc	 = "UPDATE " . DBACC . ".pastibisa_tb_cabang SET nobuk=nobuk + 1 WHERE nocab='101'";
				$this->auditQuery($this->db->query($Qry_Update_Cabang_acc));

				$data_coa 	= $this->auditQuery($this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal=? and parameter_no='3'", [$jenis_jurnal]))->row();
				$datahutang = array(
					'tipe'       	 => 'BUK',
					'nomor'       	 => $Nomor_JV,
					'tanggal'        => $tanggal,
					'no_perkiraan'   => $data_coa->no_perkiraan,
					'keterangan'     => $keterangan,
					'no_reff'     	 => $no_reff,
					'debet'      	 => $hutang,
					'kredit'         => 0,
					'id_supplier'    => $id_supplier,
					'nama_supplier'  => $nm_supplier,
					'no_request'     => $no_request,
				);
				$insert_kartu_hutang = $this->auditWrite($this->db->insert('tr_kartu_hutang', $datahutang));
				if (!$insert_kartu_hutang) {
					throw new Exception('Insert Kartu Hutang gagal !');
				}

				//end auto jurnal

			} // end if (!$is_all_petty_cash_hutang)

			// }

			$valid = 1;
			$pesan = 'Selamat, data telah berhasil dibayar !';

			$this->auditWrite($this->db->delete('tr_choosed_payment', ['id_user' => $this->auth->user_id()]));
			// }
			// Keep the report status and payment in the same transaction.
			// Return a JSON failure instead of a database error page in development.
			$status_db_debug = $this->db->db_debug;
			$this->db->db_debug = false;
			try {
				$this->db->select('DISTINCT pc.no_payment_hutang', false);
				$this->db->from('payment_approve pa');
				// Legacy payment tables may use a different charset/collation.
				$this->db->join('tr_petty_cash_vuca_sustain pc', 'pc.no_payment_hutang = CONVERT(pa.no_doc USING utf8mb4) COLLATE utf8mb4_general_ci', 'inner', false);
				$this->db->where_in('pa.id', explode(',', $post['id_payment']));
				$this->db->where('pa.status', 2);
				$petty_cash_query = $this->auditQuery($this->db->get());
				if ($petty_cash_query === false) {
					throw new Exception('Gagal memeriksa status payment petty cash.');
				}
				$petty_cash_payments = $petty_cash_query->result();
				if (!empty($petty_cash_payments)) {
					$this->load->model('petty_cash_vuca_sustain/Petty_cash_vuca_sustain_model', 'pcvs_model');
					foreach ($petty_cash_payments as $pc_payment) {
						if (!$this->pcvs_model->update_status_done($pc_payment->no_payment_hutang, $this->auth->user_id())) {
							throw new Exception('Gagal memperbarui status Paid untuk ' . $pc_payment->no_payment_hutang . '. Payment dibatalkan.');
						}
					}
				}
			} finally {
				$this->db->db_debug = $status_db_debug;
			}

			$payment_committed = $this->auditCommit();
			if ($payment_committed === FALSE || $this->db->trans_status() === FALSE) {
				throw new Exception('Transaksi gagal, data telah di-rollback.');
			}

			$this->completeAudit('Menyimpan pembayaran dan jurnal', $uploadFailed ? 0 : 1, array(
				'payment_ids' => $selectedIds, 'document_count' => count($selectedIds), 'payment_date' => $post['tgl_bayar'],
				'amount' => $payment_bank_clean, 'payment_number' => $id_payment_paid, 'journal_count' => count($arr_jurnal),
				'upload_failed_count' => $uploadFailed, 'admin_charge_bearer' => $admin_charge_bearer,
				'outcome' => $uploadFailed ? 'partial_upload_failure' : 'saved'));
			echo json_encode([
				'status' => $valid,
				'pesan' => $pesan
			]);
		} catch (Throwable $e) {
			$this->db->trans_rollback();

			$response = [
				'status' => 0,
				'pesan' => $e instanceof DomainException ? $e->getMessage() : 'Pembayaran gagal diproses.'
			];

			$this->completeAudit('Pembayaran gagal', 0, array('reason' => $e instanceof Invalid_payment_journal ? 'invalid_journal' : ($e instanceof DomainException ? 'incompatible_selection' : 'operation_failure')));
			echo json_encode($response);
		} finally {
			if ($referenceLocked) Payment_reference::release($this->db);
		}
	}

	public function used_choosed_payment()
	{
		$this->beginAudit(__FUNCTION__);
		$valid = $this->Pembayaran_material_model->refresh_list() ? 1 : 0;
		$this->completeAudit('Mengubah pilihan pembayaran', $valid ? 1 : 0);
	}

	public function get_list_req_payment()
	{
		$this->beginAudit(__FUNCTION__, $this->auditFilters(), array('row_count', 'document_count', 'payment_ids'));
		$summary = array();
		$this->Pembayaran_material_model->get_list_req_payment($summary);
		$this->completeAudit('Menyiapkan get_list_req_payment', !empty($summary['queries_ok']) ? 1 : 0, array('row_count' => $summary['row_count'] ?? 0, 'outcome' => 'read'));
	}

	public function set_jurnal()
	{
		$selection = $this->input->post('id_payment');
		$ids = is_string($selection) ? explode(',', $selection) : array();
		$this->beginAudit(__FUNCTION__, array_merge($this->auditFilters(), array('payment_ids' => $ids, 'document_count' => count($ids))), array('row_count', 'document_count', 'payment_ids'));
		$summary = array();
		try {
			$this->Pembayaran_material_model->set_jurnal($summary);
		} catch (Throwable $e) {
			$summary['queries_ok'] = false; log_message('error', 'set_jurnal gagal: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
			echo json_encode(['hasil_jurnal' => '', 'hasil_jurnal_refill' => '', 'ttl_debit' => 0, 'ttl_kredit' => 0,
				'preview_error' => $e instanceof DomainException ? $e->getMessage() : 'Preview jurnal gagal dimuat.',
				'is_all_petty_cash_hutang' => false, 'is_refill_pettycash' => false]);
		}
		$this->completeAudit('Menyiapkan set_jurnal', !empty($summary['queries_ok']) && !empty($summary['row_count']) && empty($summary['source_missing']) ? 1 : 0, array('row_count' => $summary['row_count'] ?? 0, 'outcome' => empty($summary['row_count']) || !empty($summary['source_missing']) ? 'not_found' : (!empty($summary['queries_ok']) ? 'prepared' : 'failed')));
	}


	public function set_jurnal_refill()
	{
		$selection = $this->input->post('id_payment');
		$ids = is_string($selection) ? explode(',', $selection) : array();
		$this->beginAudit(__FUNCTION__, array_merge($this->auditFilters(), array('payment_ids' => $ids, 'document_count' => count($ids))), array('row_count', 'document_count', 'payment_ids'));
		$summary = array();
		$this->Pembayaran_material_model->set_jurnal_refill($summary);
		$this->completeAudit('Menyiapkan set_jurnal_refill', !empty($summary['queries_ok']) && !empty($summary['row_count']) && empty($summary['source_missing']) ? 1 : 0, array('row_count' => $summary['row_count'] ?? 0, 'outcome' => empty($summary['row_count']) || !empty($summary['source_missing']) ? 'not_found' : (!empty($summary['queries_ok']) ? 'prepared' : 'failed')));
	}
}
