<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Asset_planning extends Admin_Controller
{
  use Document_activity_hook;


	protected $hris;

	public function __construct()
	{
		parent::__construct();
		$this->load->model('master_model');
		$this->load->model('budget_rutin_model');
		$this->load->model('budget_asset_model');
		// $this->db2 = $this->load->database('gl', TRUE);
		// Your own constructor code

		$this->hris = $this->load->database('hris', true);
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
		if (is_scalar($value) && preg_match('/^[A-Za-z0-9_\-]{1,64}$/', (string) $value)) $this->auditData['id'] = (string) $value;
	}

	/** Satu event per request; gagal bila JSON {status} bukan 1, ada alasan yang tercatat, atau exception. */
	private function audited($method, $label, $run, $args = array(), $capture = true)
	{
		$this->auditReason = null;
		$this->auditData = array();
		if (isset($this->load)) $this->load->library('Module_audit_recorder');
		if (isset($this->module_audit_recorder)) {
			if ($this->module_audit_recorder->begin('asset_planning', $method, array(), array('id', 'action', 'level', 'reason', 'outcome'))) {
			  $this->startActivity('asset_planning', $method, function_exists('get_instance') && isset(get_instance()->uri) ? array(get_instance()->uri->segment(3)) : array());
			}
		}
		if ($capture) ob_start();
		try {
			$this->$run(...$args);
		} catch (Throwable $e) {
			if ($capture) ob_end_clean();
			$this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
			throw $e;
		}
		$output = $capture ? ob_get_clean() : '';
		echo $output;
		$json = json_decode($output, true);
		foreach (array('budget_rutin_model', 'budget_asset_model') as $modelName) {
			if (!isset($this->$modelName)) continue;
			if ($this->auditReason === null && isset($this->$modelName->auditReason)) $this->auditReason = $this->$modelName->auditReason;
			if (isset($this->$modelName->auditData) && is_array($this->$modelName->auditData)) {
				foreach ($this->$modelName->auditData as $key => $value) $this->auditData[$key] = $value;
			}
		}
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
		$this->completeAudit('Akses rencana asset ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
		$this->auth->restrict($permissions[0]);
	}

	/** Pemeriksaan menu lama (getAcccesmenu) dilakukan di sini agar penolakannya tercatat sebelum redirect. */
	private function legacyRead($suffix)
	{
		$Arr_Akses = getAcccesmenu(ucfirst(strtolower($this->uri->segment(1))) . $suffix);
		if ($Arr_Akses['read'] != '1') {
			$this->completeAudit('Akses rencana asset ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
			$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			redirect(site_url('dashboard'));
		}
	}

	private function failPage($message, $code, $reason)
	{
		$this->completeAudit('Akses rencana asset ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
		return show_error($message, $code);
	}

	private function assetPerms($manage)
	{
		return $manage
			? array('add' => array('Approval_Pembelian_Asset_Management.Add'), 'edit' => array('Approval_Pembelian_Asset_Management.Add', 'Approval_Pembelian_Asset_Management.Manage'), 'approve' => array('Approval_Pembelian_Asset_Management.View'),
				'open' => array('Approval_Pembelian_Asset_Management.View', 'Approval_Pembelian_Asset_Management.Add', 'Approval_Pembelian_Asset_Management.Manage'))
			: array('add' => array('Rencana_Pembelian_Asset.Add'), 'edit' => array('Rencana_Pembelian_Asset.Add', 'Rencana_Pembelian_Asset.Manage'), 'approve' => array('Approval_Pembelian_Asset.View'),
				'open' => array('Rencana_Pembelian_Asset.View', 'Rencana_Pembelian_Asset.Add', 'Rencana_Pembelian_Asset.Manage', 'Approval_Pembelian_Asset.View'));
	}

	/** Izin sesuai aksi (baru/ubah/approve), lalu bentuk input dan keberadaan data; false = sudah dibalas. */
	private function validAssetPost($manage)
	{
		$data = $this->input->post();
		$perms = $this->assetPerms($manage);
		$id = $data['id'] ?? '';
		$approve = $data['approve'] ?? '';
		$this->requireAny(!empty($approve) ? $perms['approve'] : (empty($id) ? $perms['add'] : $perms['edit']));
		$this->auditData['action'] = !empty($approve) ? (($data['status'] ?? '') === 'Y' ? 'approve' : 'reject') : (empty($id) ? 'create' : 'update');
		if (!empty($approve)) $this->auditData['level'] = $manage ? 'management' : 'finance';
		$this->auditId($id);
		$valid = true;
		foreach (array('id', 'tanda', 'approve', 'nama_asset', 'tahun', 'bulan', 'budget', 'qty', 'keterangan', 'coa', 'nm_coa') as $field) {
			if (!isset($data[$field]) || !is_scalar($data[$field])) $valid = false;
		}
		foreach (array('id_dept', 'id_costcenter', 'coa_akum', 'budget_pr', 'budget_po', 'reason', 'status') as $field) {
			if (isset($data[$field]) && !is_scalar($data[$field])) $valid = false;
		}
		if ($valid) {
			$numbers = array('budget' => $data['budget'], 'qty' => $data['qty'], 'budget_pr' => $data['budget_pr'] ?? '', 'budget_po' => $data['budget_po'] ?? '');
			foreach ($numbers as $field => $value) {
				$clean = str_replace(',', '', (string) $value);
				if ($clean !== '' && !is_numeric($clean)) $valid = false;
			}
			if (!preg_match('/^\d{4}$/', (string) $data['tahun']) || !preg_match('/^(0?[1-9]|1[0-2])$/', (string) $data['bulan'])) $valid = false;
			if (!empty($approve) && !in_array($data['status'] ?? '', array('Y', 'D'), true)) $valid = false;
		}
		if (!$valid) {
			$this->auditReason = 'invalid_input';
			echo json_encode(array('pesan' => 'Data tidak valid.', 'status' => 0, 'approve' => is_scalar($approve) ? $approve : ''));
			return false;
		}
		if (!empty($id) && !$this->db->get_where('asset_planning', array('code_plan' => $id, 'deleted' => 'N'))->row()) {
			$this->auditReason = 'not_found';
			echo json_encode(array('pesan' => 'Data tidak ditemukan.', 'status' => 0, 'approve' => $approve));
			return false;
		}
		return true;
	}

	private function beginWrite($message, $failStatus = 0)
	{
		if ($this->db->trans_begin()) return true;
		$this->auditReason = 'begin_failed';
		echo json_encode(array('pesan' => $message, 'status' => $failStatus));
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

	//============================================= ENDPOINT =============================================

	//================================================================================================================
	//===========================================BUDGET RUTIN=========================================================
	//================================================================================================================

	public function index_rutin()
	{
		$this->audited(__FUNCTION__, 'Membuka daftar budget rutin', 'runIndexRutin', array());
	}

	public function server_side_rutin()
	{
		$this->audited(__FUNCTION__, 'Data budget rutin', 'runServerSideRutin', array());
	}

	public function detail_rutin()
	{
		$this->audited(__FUNCTION__, 'Membuka detail budget rutin', 'runDetailRutin', array());
	}

	public function add_rutin()
	{
		$this->audited(__FUNCTION__, $this->input->post() ? 'Simpan budget rutin' : 'Membuka form budget rutin', 'runAddRutin', array());
	}

	public function get_add()
	{
		$this->audited(__FUNCTION__, 'Data baris budget rutin', 'runGetAdd', array());
	}

	public function get_spec()
	{
		$this->audited(__FUNCTION__, 'Data spesifikasi barang', 'runGetSpec', array());
	}

	public function kompilasi()
	{
		$this->audited(__FUNCTION__, 'Membuka kompilasi budget rutin', 'runKompilasi', array());
	}

	public function excel_kompilasi()
	{
		$this->audited(__FUNCTION__, 'Unduh kompilasi budget rutin', 'runExcelKompilasi', array(), false);
	}

	public function delete()
	{
		$this->audited(__FUNCTION__, 'Menghapus budget rutin', 'runDeleteRutin', array());
	}

	public function index_asset()
	{
		$this->audited(__FUNCTION__, 'Membuka rencana pembelian asset', 'runIndexAsset', array());
	}

	public function index_asset_management()
	{
		$this->audited(__FUNCTION__, 'Membuka rencana pembelian asset (Management)', 'runIndexAssetManagement');
	}

	public function server_side_asset()
	{
		$this->audited(__FUNCTION__, 'Data rencana pembelian asset', 'runServerSideAsset');
	}

	public function server_side_asset_app_manage()
	{
		$this->audited(__FUNCTION__, 'Data rencana pembelian asset (Management)', 'runServerSideAssetManage');
	}

	public function add_asset()
	{
		$this->audited(__FUNCTION__, $this->input->post() ? 'Simpan rencana pembelian asset' : 'Membuka form rencana pembelian asset', 'runAddAsset');
	}

	public function add_asset_manage()
	{
		$this->audited(__FUNCTION__, $this->input->post() ? 'Simpan rencana pembelian asset (Management)' : 'Membuka form rencana pembelian asset (Management)', 'runAddAssetManage');
	}

	public function get_coa()
	{
		$this->audited(__FUNCTION__, 'Data COA asset', 'runGetCoa');
	}

	public function hapus_asset()
	{
		$this->audited(__FUNCTION__, 'Menghapus rencana pembelian asset', 'runHapusAsset');
	}

	private function runIndexRutin()
	{
		$this->requireAny(array('Budget_Rutin.View'));
		$this->legacyRead('/index_rutin');
		$this->budget_rutin_model->index_rutin();
	}

	private function runServerSideRutin()
	{
		$this->requireAny(array('Budget_Rutin.View'));
		$this->budget_rutin_model->get_data_json_rutin();
	}

	private function runDetailRutin()
	{
		$this->requireAny(array('Budget_Rutin.View'));
		$this->legacyRead('/index_rutin');
		$this->auditId($this->uri->segment(3));
		$this->budget_rutin_model->detail_rutin();
	}

	private function runAddRutin()
	{
		if ($this->input->post()) {
			$data = $this->input->post();
			$code = $data['code_budget'] ?? '';
			$this->requireAny(array(empty($code) ? 'Budget_Rutin.Add' : 'Budget_Rutin.Manage'));
			$this->auditData['action'] = empty($code) ? 'create' : 'update';
			$this->auditId($code);
			$valid = is_scalar($code) && isset($data['department'], $data['costcenter'], $data['tanda'], $data['detail'])
				&& is_scalar($data['department']) && is_scalar($data['costcenter']) && is_scalar($data['tanda']) && is_array($data['detail']);
			if ($valid) {
				foreach ($data['detail'] as $row) {
					if (!is_array($row) || !isset($row['id_barang'], $row['jenis_barang'], $row['kebutuhan_month'], $row['satuan'])
						|| !is_scalar($row['id_barang']) || !is_scalar($row['jenis_barang']) || !is_scalar($row['kebutuhan_month']) || !is_scalar($row['satuan'])) {
						$valid = false;
					}
				}
			}
			if (!$valid) {
				$this->auditReason = 'invalid_input';
				echo json_encode(array('pesan' => 'Data tidak valid.', 'status' => 0));
				return;
			}
		} else {
			$this->requireAny(array('Budget_Rutin.Add', 'Budget_Rutin.Manage'));
			$this->legacyRead('/index_rutin');
			$this->auditId($this->uri->segment(3));
		}
		$this->budget_rutin_model->add_rutin();
	}

	private function runGetAdd()
	{
		$this->requireAny(array('Budget_Rutin.View', 'Budget_Rutin.Add', 'Budget_Rutin.Manage'));
		$this->budget_rutin_model->get_add();
	}

	private function runGetSpec()
	{
		$this->requireAny(array('Budget_Rutin.View', 'Budget_Rutin.Add', 'Budget_Rutin.Manage'));
		$this->budget_rutin_model->get_spec();
	}

	private function runKompilasi()
	{
		$this->requireAny(array('Budget_Rutin.View'));
		$this->legacyRead('/index_rutin');
		$category = $this->uri->segment(3);
		if (!is_string($category) || !ctype_digit($category)) {
			return $this->failPage('Parameter tidak valid.', 400, 'invalid_input');
		}
		$this->budget_rutin_model->kompilasi();
	}

	private function runExcelKompilasi()
	{
		$this->requireAny(array('Budget_Rutin.View'));
		$category = $this->uri->segment(3);
		if (!is_string($category) || !ctype_digit($category)) {
			return $this->failPage('Parameter tidak valid.', 400, 'invalid_input');
		}
		$this->budget_rutin_model->excel_kompilasi();
	}



	private function runDeleteRutin()
	{
		$this->requireAny(array('Budget_Rutin.Delete'));
		$id 			= $this->uri->segment(3);
		$this->auditId($id);
		$this->auditData['action'] = 'delete';
		$data_session	= $this->session->userdata;

		if (!$this->beginWrite('Delete data failed. Please try again later ...')) return;
		$this->db->where('code_budget', $id);
		$this->db->delete('budget_rutin_header');

		$this->db->where('code_budget', $id);
		$this->db->delete('budget_rutin_detail');

		if (!$this->finishWrite()) {
			$Arr_Data	= array(
				'pesan'		=> 'Delete data failed. Please try again later ...',
				'status'	=> 0
			);
		} else {
			$Arr_Data	= array(
				'pesan'		=> 'Delete data success. Thanks ...',
				'status'	=> 1
			);
			history('Delete budget : ' . $id);
		}
		echo json_encode($Arr_Data);
	}

	//================================================================================================================
	//===========================================BUDGET ASSETS=========================================================
	//================================================================================================================

	private function runIndexAsset()
	{
		$this->requireAny(array($this->uri->segment(3) ? 'Approval_Pembelian_Asset.View' : 'Rencana_Pembelian_Asset.View'));
		$this->budget_asset_model->index();
	}

	private function runIndexAssetManagement()
	{
		$this->requireAny(array('Approval_Pembelian_Asset_Management.View'));
		$this->budget_asset_model->index_manage();
	}

	private function runServerSideAsset()
	{
		$this->requireAny(array($this->input->get_post('tanda') ? 'Approval_Pembelian_Asset.View' : 'Rencana_Pembelian_Asset.View'));
		$this->budget_asset_model->get_data_json_asset();
	}

	private function runServerSideAssetManage()
	{
		$this->requireAny(array('Approval_Pembelian_Asset_Management.View'));
		$this->budget_asset_model->get_data_json_asset_app_manage();
	}

	private function runAddAsset()
	{
		if ($this->input->post()) {
			if (!$this->validAssetPost(false)) return;
			$Arr_Kembali	= array();
			$data			= $this->input->post();
			$data_session	= $this->session->userdata;
			$dateTime		= date('Y-m-d H:i:s');
			// print_r($data); exit;
			$code_plan  	= $data['id'];
			$code_planx  	= $data['id'];
			$tanda        	= $data['tanda'];
			$approve        = $data['approve'];
			$id_dept 		= (!empty($data['id_dept'])) ? $data['id_dept'] : NULL;
			$id_costcenter 	= (!empty($data['id_costcenter'])) ? $data['id_costcenter'] : NULL;
			$coa 			= (!empty($data['coa'])) ? $data['coa'] : NULL;
			$coa_akum 		= (!empty($data['coa_akum'])) ? $data['coa_akum'] : NULL;
			$nama_asset 	= strtolower($data['nama_asset']);
			$tahun 			= $data['tahun'];
			$bulan 			= $data['bulan'];
			$budget 		= str_replace(',', '', $data['budget']);
			$budget_pr 		= (!empty($data['budget_pr'])) ? str_replace(',', '', $data['budget_pr']) : '';
			$budget_po 		= (!empty($data['budget_po'])) ? str_replace(',', '', $data['budget_po']) : '';
			$qty 			= str_replace(',', '', $data['qty']);
			$keterangan 	= strtolower($data['keterangan']);
			$reason 		= (!empty($data['reason'])) ? strtolower($data['reason']) : '';
			$status 		= (!empty($data['status'])) ? $data['status'] : '';
			$coa = $data['coa'];
			$nm_coa = $data['nm_coa'];

			$ym = date('ym');

			$ArrHeader		= array(
				'id_dept' 		=> $id_dept,
				'id_costcenter' => $id_costcenter,
				'coa' 			=> $coa,
				'coa_akum' 		=> $coa_akum,
				'nama_asset' 	=> $nama_asset,
				'tahun' 		=> $tahun,
				'bulan' 		=> $bulan,
				'budget' 		=> $budget,
				'qty' 			=> $qty,
				'keterangan' 	=> $keterangan,
				'no_coa' => $coa,
				'nm_coa' => $nm_coa,
				'updated_by'	=> $this->auth->user_id(),
				'updated_date'	=> $dateTime
			);

			if (empty($code_planx)) {
				$srcMtr			= "SELECT MAX(code_plan) as maxP FROM asset_planning WHERE code_plan LIKE 'PLA" . $ym . "%' ";
				$numrowMtr		= $this->db->query($srcMtr)->num_rows();
				$resultMtr		= $this->db->query($srcMtr)->result_array();
				$angkaUrut2		= $resultMtr[0]['maxP'];
				$urutan2		= (int)substr($angkaUrut2, 7, 3);
				$urutan2++;
				$urut2			= sprintf('%03s', $urutan2);
				$code_plan	= 	"PLA" . $ym . $urut2;
				$this->auditId($code_plan);

				$ArrHeader		= array(
					'id_dept' 		=> $id_dept,
					'code_plan' 	=> $code_plan,
					'id_costcenter' => $id_costcenter,
					'coa' 			=> $coa,
					'coa_akum' 		=> $coa_akum,
					'nama_asset' 	=> $nama_asset,
					'tahun' 		=> $tahun,
					'bulan' 		=> $bulan,
					'budget' 		=> $budget,
					'qty' 			=> $qty,
					'keterangan' 	=> $keterangan,
					'no_coa' => $coa,
					'nm_coa' => $nm_coa,
					'created_by'	=> $this->auth->user_id(),
					'created_date'	=> $dateTime
				);
			}

			if (!empty($approve)) {
				// $ArrHeader		= array(
				// 	'rev_nama_asset' 	=> $nama_asset,
				// 	'rev_tahun' 		=> $tahun,
				// 	'rev_bulan' 		=> $bulan,
				// 	'rev_budget' 		=> $budget,
				// 	'rev_qty' 			=> $qty,
				// 	'rev_keterangan' 	=> $keterangan,
				// 	'budget_pr' 	=> $budget_pr,
				// 	'budget_po' 	=> $budget_po,
				// 	'status' 		=> $status,
				// 	'reason' 		=> $reason,
				// 	'app_by'		=> $this->auth->user_id(),
				// 	'app_date'		=> $dateTime,
				// 	'no_coa' => $coa,
				// 	'nm_coa' => $nm_coa
				// );

				if ($status == 'Y') {
					$ArrHeader = array(
						'rev_nama_asset' => $nama_asset,
						'rev_tahun' => $tahun,
						'rev_bulan' => $bulan,
						'rev_budget' => $budget,
						'rev_qty' => $qty,
						'rev_keterangan' => $keterangan,
						'budget_pr' => $budget_pr,
						'budget_po' => $budget_po,
						'sts_finance' => '1',
						'app_finance_date' => date('Y-m-d H:i:s'),
						'no_coa' => $coa,
						'nm_coa' => $nm_coa
					);
				} else {
					$ArrHeader = array(
						'rev_nama_asset' => $nama_asset,
						'rev_tahun' => $tahun,
						'rev_bulan' => $bulan,
						'rev_budget' => $budget,
						'rev_qty' => $qty,
						'rev_keterangan' => $keterangan,
						'budget_pr' => $budget_pr,
						'budget_po' => $budget_po,
						'sts_finance' => '0',
						'app_finance_date' => null,
						'no_coa' => $coa,
						'nm_coa' => $nm_coa,
						'reject_reason_finance' => $reason,
						'reason' => $reason,
						'status' => $status
					);
				}
			}


			// print_r($ArrHeader);
			// exit;

			if (!$this->beginWrite('Process data failed. Please try again later ...')) return;
			if (empty($approve)) {
				if (!empty($code_planx)) {
					$this->db->where(array('code_plan' => $code_planx));
					$this->db->update('asset_planning', $ArrHeader);
				}
				if (empty($code_planx)) {
					$this->db->insert('asset_planning', $ArrHeader);
				}
			}
			if (!empty($approve)) {
				$this->db->where(array('code_plan' => $code_planx));
				$this->db->update('asset_planning', $ArrHeader);
			}

			if (!$this->finishWrite()) {
				$Arr_Kembali	= array(
					'pesan'		=> 'Process data failed. Please try again later ...',
					'status'	=> 0,
					'approve'	=> $approve
				);
			} else {
				$Arr_Kembali	= array(
					'pesan'		=> 'Process data success. Thanks ...',
					'status'	=> 1,
					'approve'	=> $approve
				);
				history($tanda . ' Pengajuan Busget Asset ' . $code_plan);
			}
			echo json_encode($Arr_Kembali);
		} else {
			$this->requireAny($this->assetPerms(false)['open']);
			$id = $this->uri->segment(3);
			$approve = $this->uri->segment(4);
			$this->auditId($id);
			$header = $this->db->query("SELECT * FROM asset_planning WHERE code_plan = ? ", array($id))->result();
			$datacoa = $this->db->like('no_perkiraan', '13', 'after')->get_where(DBACC . '.coa_master', array('level' => '5', 'no_perkiraan not like ' => '1309%'))->result_array();
			$penyusutan = $this->db->query("SELECT * FROM " . DBACC . ".coa_master WHERE `level`='5' AND (nama LIKE 'DEPRECIATION%') ORDER BY no_perkiraan ASC")->result_array();
			$tanda 			= (!empty($header)) ? 'Edit' : 'Add';
			// $list_department = $this->db->get(DBHRIS . '.departments')->result_array();

			$this->db->select('a.jenis_pengeluaran, a.coa');
			$this->db->from('coa_expense a');
			$this->db->where('a.jenis_pengeluaran', 'Asset');
			$data_jenis_coa = $this->db->get()->row();

			$jenis_coa = (!empty($data_jenis_coa->coa)) ? $data_jenis_coa->coa : '';

			$this->db->select('a.no_perkiraan, a.nama');
			$this->db->from(DBACC . '.coa_master a');
			$this->db->where_in('a.no_perkiraan', explode(';', $jenis_coa));
			$data_coa = $this->db->get()->result();

			$this->hris->select('a.id, a.name as nm_dept, b.name as nm_comp');
			$this->hris->from('departments a');
			$this->hris->join('companies b', 'b.id = a.company_id', 'left');
			$list_department = $this->hris->get()->result_array();

			$list_costcenter = $this->db->get_where('ms_costcenter', ['deleted_by' => null])->result_array();
			$data = array(
				'title'			=> $tanda . ' Asset_planning Asset',
				'action'		=> strtolower($tanda),
				'header'		=> $header,
				'datacoa'		=> $datacoa,
				'penyusutan'	=> $penyusutan,
				'approve'		=> $approve,
				'id'			=> $id,
				'list_department' => $list_department,
				'list_costcenter' => $list_costcenter,
				'list_coa' => $data_coa
			);
			$this->template->set($data);
			$this->template->render('add');
		}
	}

	private function runAddAssetManage()
	{
		if ($this->input->post()) {
			if (!$this->validAssetPost(true)) return;
			$Arr_Kembali	= array();
			$data			= $this->input->post();
			$data_session	= $this->session->userdata;
			$dateTime		= date('Y-m-d H:i:s');
			// print_r($data); exit;
			$code_plan  	= $data['id'];
			$code_planx  	= $data['id'];
			$tanda        	= $data['tanda'];
			$approve        = $data['approve'];
			$id_dept 		= (!empty($data['id_dept'])) ? $data['id_dept'] : NULL;
			$id_costcenter 	= (!empty($data['id_costcenter'])) ? $data['id_costcenter'] : NULL;
			$coa 			= (!empty($data['coa'])) ? $data['coa'] : NULL;
			$coa_akum 		= (!empty($data['coa_akum'])) ? $data['coa_akum'] : NULL;
			$nama_asset 	= strtolower($data['nama_asset']);
			$tahun 			= $data['tahun'];
			$bulan 			= $data['bulan'];
			$budget 		= str_replace(',', '', $data['budget']);
			$budget_pr 		= (!empty($data['budget_pr'])) ? str_replace(',', '', $data['budget_pr']) : '';
			$budget_po 		= (!empty($data['budget_po'])) ? str_replace(',', '', $data['budget_po']) : '';
			$qty 			= str_replace(',', '', $data['qty']);
			$keterangan 	= strtolower($data['keterangan']);
			$reason 		= (!empty($data['reason'])) ? strtolower($data['reason']) : '';
			$status 		= (!empty($data['status'])) ? $data['status'] : '';
			$coa = $data['coa'];
			$nm_coa = $data['nm_coa'];

			$ym = date('ym');

			$ArrHeader		= array(
				'id_dept' 		=> $id_dept,
				'id_costcenter' => $id_costcenter,
				'coa' 			=> $coa,
				'coa_akum' 		=> $coa_akum,
				'nama_asset' 	=> $nama_asset,
				'tahun' 		=> $tahun,
				'bulan' 		=> $bulan,
				'budget' 		=> $budget,
				'qty' 			=> $qty,
				'keterangan' 	=> $keterangan,
				'no_coa' => $coa,
				'nm_coa' => $nm_coa,
				'updated_by'	=> $this->auth->user_id(),
				'updated_date'	=> $dateTime
			);

			if (empty($code_planx)) {
				$srcMtr			= "SELECT MAX(code_plan) as maxP FROM asset_planning WHERE code_plan LIKE 'PLA" . $ym . "%' ";
				$numrowMtr		= $this->db->query($srcMtr)->num_rows();
				$resultMtr		= $this->db->query($srcMtr)->result_array();
				$angkaUrut2		= $resultMtr[0]['maxP'];
				$urutan2		= (int)substr($angkaUrut2, 7, 3);
				$urutan2++;
				$urut2			= sprintf('%03s', $urutan2);
				$code_plan	= 	"PLA" . $ym . $urut2;
				$this->auditId($code_plan);

				$ArrHeader		= array(
					'id_dept' 		=> $id_dept,
					'code_plan' 	=> $code_plan,
					'id_costcenter' => $id_costcenter,
					'coa' 			=> $coa,
					'coa_akum' 		=> $coa_akum,
					'nama_asset' 	=> $nama_asset,
					'tahun' 		=> $tahun,
					'bulan' 		=> $bulan,
					'budget' 		=> $budget,
					'qty' 			=> $qty,
					'keterangan' 	=> $keterangan,
					'no_coa' => $coa,
					'nm_coa' => $nm_coa,
					'created_by'	=> $this->auth->user_id(),
					'created_date'	=> $dateTime
				);
			}

			if (!empty($approve)) {
				// $ArrHeader		= array(
				// 	'rev_nama_asset' 	=> $nama_asset,
				// 	'rev_tahun' 		=> $tahun,
				// 	'rev_bulan' 		=> $bulan,
				// 	'rev_budget' 		=> $budget,
				// 	'rev_qty' 			=> $qty,
				// 	'rev_keterangan' 	=> $keterangan,
				// 	'budget_pr' 	=> $budget_pr,
				// 	'budget_po' 	=> $budget_po,
				// 	'status' 		=> $status,
				// 	'reason' 		=> $reason,
				// 	'app_by'		=> $this->auth->user_id(),
				// 	'app_date'		=> $dateTime,
				// 	'no_coa' => $coa,
				// 	'nm_coa' => $nm_coa
				// );

				if ($status == 'Y') {
					$ArrHeader = array(
						'rev_nama_asset' => $nama_asset,
						'rev_tahun' => $tahun,
						'rev_bulan' => $bulan,
						'rev_budget' => $budget,
						'rev_qty' => $qty,
						'rev_keterangan' => $keterangan,
						'budget_pr' => $budget_pr,
						'budget_po' => $budget_po,
						'sts_finance' => '1',
						'app_finance_date' => date('Y-m-d H:i:s'),
						'no_coa' => $coa,
						'nm_coa' => $nm_coa,
						'reason' => $reason,
						'status' => $status
					);
				} else {
					$ArrHeader = array(
						'rev_nama_asset' => $nama_asset,
						'rev_tahun' => $tahun,
						'rev_bulan' => $bulan,
						'rev_budget' => $budget,
						'rev_qty' => $qty,
						'rev_keterangan' => $keterangan,
						'budget_pr' => $budget_pr,
						'budget_po' => $budget_po,
						'sts_finance' => '0',
						'app_finance_date' => null,
						'no_coa' => $coa,
						'nm_coa' => $nm_coa,
						'reject_reason_finance' => $reason,
						'reason' => $reason,
						'status' => $status
					);
				}
			}


			// print_r($ArrHeader);
			// exit;

			if (!$this->beginWrite('Process data failed. Please try again later ...')) return;
			if (empty($approve)) {
				if (!empty($code_planx)) {
					$this->db->where(array('code_plan' => $code_planx));
					$this->db->update('asset_planning', $ArrHeader);
				}
				if (empty($code_planx)) {
					$this->db->insert('asset_planning', $ArrHeader);
				}
			}
			if (!empty($approve)) {
				$this->db->where(array('code_plan' => $code_planx));
				$this->db->update('asset_planning', $ArrHeader);
			}

			if (!$this->finishWrite()) {
				$Arr_Kembali	= array(
					'pesan'		=> 'Process data failed. Please try again later ...',
					'status'	=> 0,
					'approve'	=> $approve
				);
			} else {
				$Arr_Kembali	= array(
					'pesan'		=> 'Process data success. Thanks ...',
					'status'	=> 1,
					'approve'	=> $approve
				);
				history($tanda . ' Pengajuan Busget Asset ' . $code_plan);
			}
			echo json_encode($Arr_Kembali);
		} else {
			$this->requireAny($this->assetPerms(true)['open']);
			$id = $this->uri->segment(3);
			$approve = $this->uri->segment(4);
			$this->auditId($id);
			$header = $this->db->query("SELECT * FROM asset_planning WHERE code_plan = ? ", array($id))->result();
			$datacoa = $this->db->like('no_perkiraan', '13', 'after')->get_where(DBACC . '.coa_master', array('level' => '5', 'no_perkiraan not like ' => '1309%'))->result_array();
			$penyusutan = $this->db->query("SELECT * FROM " . DBACC . ".coa_master WHERE `level`='5' AND (nama LIKE 'DEPRECIATION%') ORDER BY no_perkiraan ASC")->result_array();
			$tanda 			= (!empty($header)) ? 'Edit' : 'Add';
			// $list_department = $this->db->get(DBHRIS . '.departments')->result_array();

			$this->db->select('a.jenis_pengeluaran, a.coa');
			$this->db->from('coa_expense a');
			$this->db->where('a.jenis_pengeluaran', 'Asset');
			$data_jenis_coa = $this->db->get()->row();

			$jenis_coa = (!empty($data_jenis_coa->coa)) ? $data_jenis_coa->coa : '';

			$this->db->select('a.no_perkiraan, a.nama');
			$this->db->from(DBACC . '.coa_master a');
			$this->db->where_in('a.no_perkiraan', explode(';', $jenis_coa));
			$data_coa = $this->db->get()->result();

			$this->hris->select('a.id, a.name as nm_dept, b.name as nm_comp');
			$this->hris->from('departments a');
			$this->hris->join('companies b', 'b.id = a.company_id', 'left');
			$list_department = $this->hris->get()->result_array();

			$list_costcenter = $this->db->get_where('ms_costcenter', ['deleted_by' => null])->result_array();
			$data = array(
				'title'			=> $tanda . ' Asset_planning Asset',
				'action'		=> strtolower($tanda),
				'header'		=> $header,
				'datacoa'		=> $datacoa,
				'penyusutan'	=> $penyusutan,
				'approve'		=> $approve,
				'id'			=> $id,
				'list_department' => $list_department,
				'list_costcenter' => $list_costcenter,
				'list_coa' => $data_coa
			);
			$this->template->set($data);
			$this->template->render('add_manage');
		}
	}

	private function runGetCoa()
	{
		$this->requireAny(array_merge($this->assetPerms(false)['open'], $this->assetPerms(true)['open']));
		$coa = $this->input->post('coa');
		$get_coa_detail = is_string($coa) ? $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $coa])->row() : null;
		if (!$get_coa_detail) {
			$this->auditReason = 'not_found';
			echo json_encode(['status' => 0, 'nm_coa' => '']);
			return;
		}
		echo json_encode([
			'nm_coa' => $get_coa_detail->nama
		]);
	}

	private function runHapusAsset()
	{
		$this->requireAny(array('Rencana_Pembelian_Asset.Delete', 'Approval_Pembelian_Asset_Management.Delete'));
		$this->budget_asset_model->hapus_asset();
	}
}
