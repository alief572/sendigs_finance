<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once 'vendor/autoload.php';

use Mpdf\Mpdf;

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Non_rutin extends Admin_Controller
{
	use Document_activity_hook;


	protected $viewPermission 	= 'PR_Departemen.View';
	protected $addPermission  	= 'PR_Departemen.Add';
	protected $managePermission = 'PR_Departemen.Manage';
	protected $deletePermission = 'PR_Departemen.Delete';

	protected $viewPermission1 	= 'Approval_PR_Depart_Head.View';
	protected $addPermission1  	= 'Approval_PR_Depart_Head.Add';
	protected $managePermission1 = 'Approval_PR_Depart_Head.Manage';
	protected $deletePermission1 = 'Approval_PR_Depart_Head.Delete';

	protected $viewPermission2 	= 'Approval_PR_Depart_Cost_Control.View';
	protected $addPermission2  	= 'Approval_PR_Depart_Cost_Control.Add';
	protected $managePermission2 = 'Approval_PR_Depart_Cost_Control.Manage';
	protected $deletePermission2 = 'Approval_PR_Depart_Cost_Control.Delete';

	protected $viewPermission3 	= 'Approval_PR_Depart_Management.View';
	protected $addPermission3  	= 'Approval_PR_Depart_Management.Add';
	protected $managePermission3 = 'Approval_PR_Depart_Management.Manage';
	protected $deletePermission3 = 'Approval_PR_Depart_Management.Delete';

	protected $viewPermission4 	= 'Approval_PR_Department_Finance.View';
	protected $addPermission4  	= 'Approval_PR_Department_Finance.Add';
	protected $managePermission4 = 'Approval_PR_Department_Finance.Manage';
	protected $deletePermission4 = 'Approval_PR_Department_Finance.Delete';

	protected $hris;

	public function __construct()
	{
		parent::__construct();
		$this->load->model('master_model');
		$this->load->model('non_rutin_model');

		// $this->load->library(array('Mpdf'));

		$this->hris = $this->load->database('hris', true);

		// Pastikan kolom coa tersedia di rutin_non_planning_detail
		if (!$this->db->field_exists('coa', 'rutin_non_planning_detail')) {
			$this->db->query("ALTER TABLE rutin_non_planning_detail ADD COLUMN coa VARCHAR(50) NULL AFTER satuan");
		}
	}

	//===============================================================================================================================
	//=============================================HAK AKSES=========================================================================

	private function findHeader($no_pengajuan)
	{
		if (empty($no_pengajuan)) {
			return null;
		}
		return $this->db->get_where('rutin_non_planning_header', ['no_pengajuan' => $no_pengajuan])->row();
	}

	private function isOwnerOrAdmin($header)
	{
		return $this->auth->is_admin() || $header->created_by == $this->auth->user_id();
	}

	// Sudah jadi kasbon, non-PO, atau PO
	private function isProcessed($header)
	{
		$details = $this->db->get_where('rutin_non_planning_detail', ['no_pengajuan' => $header->no_pengajuan])->result_array();
		if (!empty($details) && $this->db->where_in('id_detail', array_column($details, 'id'))->get('tr_pr_detail_kasbon')->num_rows() > 0) {
			return true;
		}
		if (empty($header->no_pr)) {
			return false;
		}
		return $this->db->get_where('tr_pr_non_po', ['no_pr' => $header->no_pr, 'jenis_pr' => 'pr departemen'])->num_rows() > 0
			|| $this->db->get_where('tr_purchase_order', ['no_pr' => $header->no_pr])->num_rows() > 0;
	}

	private function viewError($header)
	{
		if (empty($header)) {
			return 'Data pengajuan tidak ditemukan.';
		}
		if ($this->isOwnerOrAdmin($header)) {
			return '';
		}
		// Approver PR, serta modul lain yang menautkan halaman View/Print PR ini
		$permissions = [$this->viewPermission1, $this->viewPermission2, $this->viewPermission3, $this->viewPermission4, 'Approval_Non_PO.View', 'Closed_PR.View', 'List_Outstanding_PR.View'];
		foreach ($permissions as $permission) {
			if (has_permission($permission)) {
				return '';
			}
		}
		return 'Anda tidak berhak melihat pengajuan PR ini.';
	}

	private function createError()
	{
		return (has_permission($this->addPermission) || has_permission($this->managePermission)) ? '' : 'Anda tidak berhak membuat atau mengubah PR.';
	}

	private function editError($header)
	{
		if (empty($header)) {
			return 'Data pengajuan tidak ditemukan.';
		}
		if ($this->createError() !== '') {
			return $this->createError();
		}
		if (!$this->isOwnerOrAdmin($header)) {
			return 'PR hanya bisa diubah oleh pembuatnya.';
		}
		if (!empty($header->close_pr)) {
			return 'PR sudah di-close.';
		}
		return $this->isProcessed($header) ? 'PR sudah diproses menjadi PO/kasbon/non-PO.' : '';
	}

	private function closeError($header)
	{
		if (empty($header)) {
			return 'Data pengajuan tidak ditemukan.';
		}
		if (!has_permission($this->deletePermission) || !$this->isOwnerOrAdmin($header)) {
			return 'Anda tidak berhak menutup PR ini.';
		}
		return !empty($header->close_pr) ? 'PR sudah di-close.' : '';
	}

	// $level: '1' Head, '2' Cost Control, '3' Management/Direktur, 'finance'
	private function approvalError($header, $level)
	{
		$permissions = [
			'1' => $this->viewPermission1,
			'2' => $this->viewPermission2,
			'3' => $this->viewPermission3,
			'finance' => $this->viewPermission4
		];
		if (!isset($permissions[$level])) {
			return 'Tingkat approval tidak dikenal.';
		}
		if (!has_permission($permissions[$level])) {
			return 'Anda tidak berhak melakukan approval ini.';
		}
		if (empty($header)) {
			return 'Data pengajuan tidak ditemukan.';
		}
		$authority = $this->non_rutin_model->check_approval_authority($header->no_pengajuan, $this->auth->user_id());
		if (empty($authority['status'])) {
			return $authority['message'];
		}
		if (!empty($header->close_pr)) {
			return 'PR sudah di-close.';
		}
		if ($header->rejected == 1) {
			return 'PR sudah ditolak.';
		}
		$done = [
			'1' => !empty($header->app_1),
			'2' => !empty($header->app_2),
			'3' => !empty($header->app_3),
			'finance' => !empty($header->app_1_by) || !empty($header->app_3)
		];
		if ($done[$level]) {
			return 'PR sudah disetujui pada tahap ini.';
		}
		if ($level === '3' && (empty($header->app_1_by) || empty($header->app_2_by))) {
			return 'PR belum disetujui Finance.';
		}
		return $this->isProcessed($header) ? 'PR sudah diproses menjadi PO/kasbon/non-PO.' : '';
	}

	private function approvalInputError($header, $detail, $sts_app)
	{
		if (!in_array($sts_app, ['Y', 'D'], true)) {
			return 'Pilih Approve atau Reject.';
		}
		if (empty($detail) || !is_array($detail)) {
			return 'Item barang tidak boleh kosong.';
		}
		$rows = $this->db->get_where('rutin_non_planning_detail', ['no_pengajuan' => $header->no_pengajuan])->result_array();
		$ids = array_map('strval', array_column($rows, 'id'));
		foreach ($detail as $item) {
			if (!isset($item['id']) || !in_array((string) $item['id'], $ids, true)) {
				return 'Item barang tidak sesuai dengan PR ini.';
			}
		}
		return '';
	}

	// Perubahan isi PR membatalkan seluruh approval sebelumnya
	private function approvalReset()
	{
		$reset = ['rejected' => null, 'app_post' => null, 'no_pr' => null, 'sts_app' => 'N'];
		foreach ([1, 2, 3] as $level) {
			foreach (['app_%d', 'app_%d_by', 'app_%d_date', 'sts_reject%d', 'sts_reject%d_by', 'sts_reject%d_date'] as $column) {
				$reset[sprintf($column, $level)] = null;
			}
		}
		return $reset;
	}

	private function documentList($header)
	{
		if (empty($header->document)) {
			return [];
		}
		$files = json_decode($header->document, true);
		return is_array($files) ? $files : [$header->document];
	}

	//=============================================AUDIT TRAIL=======================================================================

	private $auditReason = null;
	private $auditData = array();

	private function beginAudit($method)
	{
		$this->auditReason = null;
		$this->auditData = array();
		if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
		if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'begin')) {
			$started = $this->module_audit_recorder->begin('non_rutin', $method, array('data' => array()), array('id', 'action', 'reason', 'outcome'));
			if ($started) $this->startActivity('non_rutin', $method, function_exists('get_instance') && isset(get_instance()->uri) ? array(get_instance()->uri->segment(3)) : array());
			return $started;
		}
		return false;
	}

	private function completeAudit($message, $status, $data = array())
	{
		if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'complete')) {
			return $this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null) + $this->activityContext($status, $data + $this->auditData));
		}
		return false;
	}

	private function auditId($value)
	{
		if (is_scalar($value) && preg_match('/^[A-Za-z0-9_\-]{1,64}$/', (string) $value)) $this->auditData['id'] = (string) $value;
	}

	/**
	 * Menjalankan endpoint dan mencatat satu event. Izin null berarti dicek di dalam $run.
	 * Hasil ditentukan dari JSON {status} yang dibalas; keluaran HTML berarti berhasil.
	 */
	private function audited($method, $label, $permission, $run, $capture = true)
	{
		$this->beginAudit($method);
		if ($permission !== null) {
			if (!has_permission($permission)) $this->completeAudit($label . ' ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
			$this->auth->restrict($permission);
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
		if (is_array($json) && isset($json['status']) && $json['status'] != 1) {
			$reason = $this->auditReason ?: 'rejected';
			$this->completeAudit($label . ' ditolak', 0, array('reason' => $reason, 'outcome' => $reason === 'permission_denied' ? 'denied' : 'rejected'));
			return;
		}
		$this->completeAudit($label, 1, array('outcome' => 'success'));
	}

	/** Commit bila semua tulis berhasil; 1 = tersimpan. */
	private function finishWrite()
	{
		if ($this->db->trans_status() === false) {
			$this->auditReason = 'write_failed';
		} elseif (!$this->db->trans_commit()) {
			$this->auditReason = 'commit_failed';
		}
		if ($this->auditReason === null) return 1;
		$this->db->trans_rollback();
		return 0;
	}

	private function respondFailed($reason)
	{
		$this->auditReason = $reason;
		echo json_encode(['status' => 0]);
	}

	private function respondDenied($message)
	{
		if ($this->auditReason === null) $this->auditReason = 'permission_denied';
		echo json_encode(['pesan' => $message, 'status' => 0]);
	}

	private function redirectDenied($message)
	{
		$this->completeAudit('Akses PR Departemen ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
		$this->template->set_message($message, 'error');
		redirect(site_url());
	}

	//=============================================RUTIN=============================================================================
	//===============================================================================================================================

	public function index()
	{
		$this->audited(__FUNCTION__, 'Membuka daftar PR Departemen', $this->viewPermission, 'runIndex');
	}

	private function runIndex()
	{
		$is_admin           = $this->auth->is_admin();
		$user_id            = $this->auth->user_id();
		$data_Group			= $this->db->get('groups')->result();
		$tanda				= $this->uri->segment(2);
		// $get_department = $this->db->get_where('ms_department', ['deleted_by' => null])->result();

		// Ambil department_id user yang sedang login via data employee HRIS
		$get_emp = $this->non_rutin_model->get_employee_hierarchy_info($user_id);
		$user_dept_id = $get_emp->department_id ?? '';

		$this->hris->select('a.id, a.name, b.name as nm_company');
		$this->hris->from('departments a');
		$this->hris->join('companies b', 'b.id = a.company_id', 'left');
		if (!$is_admin) {
			$this->hris->where('a.id', $user_dept_id);
		}
		$get_department = $this->hris->get()->result();

		$this->db->select('a.*, c.nm_lengkap');
		$this->db->from('rutin_non_planning_detail z');
		$this->db->join('rutin_non_planning_header a', 'z.no_pengajuan = a.no_pengajuan', 'left');
		$this->db->join('users c', 'c.id_user = a.created_by', 'left');
		$this->db->where('a.status_id', 1);
		if (!$is_admin) {
			$this->db->where('a.created_by', $user_id); // selain admin hanya bisa melihat PR yang dibuat sendiri
		}
		$this->db->where('a.close_pr', null);
		$this->db->group_by('z.no_pengajuan');
		$this->db->order_by('a.created_date', 'DESC');

		$get_list_data = $this->db->get()->result();

		$data = array(
			'title'			=> 'PR Departemen',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'tanda'			=> $tanda,
			'list_department' => $get_department,
			'result' => $get_list_data
		);
		history('View data pengajuan pr non-rutin (departemen)');
		$this->template->set($data);
		$this->template->render('index');
	}

	public function server_side_non_rutin_approval_head()
	{
		$this->audited(__FUNCTION__, 'Data approval Head PR Departemen', $this->viewPermission1, 'runDataHead');
	}

	private function runDataHead()
	{
		$this->non_rutin_model->get_data_json_non_rutin_approval_head();
	}
	public function server_side_non_rutin_approval_cost_control()
	{
		$this->audited(__FUNCTION__, 'Data approval Cost Control PR Departemen', $this->viewPermission2, 'runDataCostControl');
	}

	private function runDataCostControl()
	{
		$this->non_rutin_model->get_data_json_non_rutin_approval_cost_control();
	}
	public function server_side_non_rutin_approval_management()
	{
		$this->audited(__FUNCTION__, 'Data approval Management PR Departemen', $this->viewPermission3, 'runDataManagement');
	}

	private function runDataManagement()
	{
		$this->non_rutin_model->get_data_json_non_rutin_approval_management();
	}

	public function server_side_non_rutin_approval_finance()
	{
		$this->audited(__FUNCTION__, 'Data approval Finance PR Departemen', $this->viewPermission4, 'runDataFinance');
	}

	private function runDataFinance()
	{
		$this->non_rutin_model->server_side_non_rutin_approval_finance();
	}

	public function add()
	{
		$this->audited(__FUNCTION__, $this->input->post() ? 'Simpan/approval PR Departemen' : 'Membuka form PR Departemen', null, 'runAdd');
	}

	private function runAdd()
	{
		$this->auditId($this->input->post() ? $this->input->post('id') : $this->uri->segment(3));
		if ($this->input->post()) {
			$Arr_Kembali	= array();
			$data			= $this->input->post();
			$data_session	= $this->session->userdata;
			$dateTime		= date('Y-m-d H:i:s');
			// print_r($data); exit;
			$code_plan  	= $data['id'];
			$tanda        	= $data['tanda'];
			$approve        = $data['approve'];
			$tingkat_approval = $data['tingkat_approval'];
			$code_planx  	= $data['id'];
			if (empty($code_planx)) :
				$code_planx = '';
			endif;
			$no_so        	= (!empty($data['no_so'])) ? $data['no_so'] : NULL;
			$project_name   = (!empty($data['project_name'])) ? $data['project_name'] : NULL;
			$id_dept 		= (!empty($data['id_dept'])) ? $data['id_dept'] : NULL;
			if (!$this->auth->is_admin()) {
				$get_emp = $this->non_rutin_model->get_employee_hierarchy_info($this->auth->user_id());
				if (!empty($get_emp->department_id)) {
					$id_dept = $get_emp->department_id;
				}
			}

			$detail 		= $data['detail'] ?? [];

			//approve
			$sts_app        = (!empty($data['sts_app'])) ? $data['sts_app'] : '';
			$reason        	= (!empty($data['reason'])) ? $data['reason'] : '';

			$header = $this->findHeader($code_planx);
			if (!empty($approve)) {
				$error = $this->approvalError($header, (string) $tingkat_approval) ?: $this->approvalInputError($header, $detail, $sts_app);
			} elseif ($code_planx === '') {
				$error = $this->createError();
			} else {
				$error = $this->editError($header);
			}
			if ($error !== '') {
				$this->respondDenied($error);
				return;
			}
			$this->auditData['action'] = !empty($approve) ? 'approve' : ($code_planx === '' ? 'create' : 'update');

			// Validasi item barang (hanya untuk mode input, bukan approve)
			if (empty($approve)) {
				if (empty($detail) || !is_array($detail)) {
					echo json_encode(array(
						'pesan'  => 'Item barang harus diisi minimal 1 item sebelum menyimpan.',
						'status' => 0
					));
					return;
				}

				foreach ($detail as $idx => $item) {
					$qty_check   = str_replace(',', '', $item['qty'] ?? 0);
					$harga_check = str_replace(',', '', $item['harga'] ?? 0);

					if (empty($item['nm_barang']) || trim($item['nm_barang']) == '') {
						echo json_encode(array(
							'pesan'  => 'Nama Barang/Jasa pada item ke-' . $idx . ' harus diisi.',
							'status' => 0
						));
						return;
					}

					if (empty($item['coa']) || trim($item['coa']) == '') {
						echo json_encode(array(
							'pesan'  => 'COA pada item ke-' . $idx . ' wajib dipilih.',
							'status' => 0
						));
						return;
					}

					if (empty($qty_check) || floatval($qty_check) <= 0) {
						echo json_encode(array(
							'pesan'  => 'Qty pada item ke-' . $idx . ' harus diisi dan lebih dari 0.',
							'status' => 0
						));
						return;
					}

					if (empty($harga_check) || floatval($harga_check) <= 0) {
						echo json_encode(array(
							'pesan'  => 'Est Harga pada item ke-' . $idx . ' harus diisi dan lebih dari 0.',
							'status' => 0
						));
						return;
					}
				}
			}

			$ym = date('ym');

			if (empty($code_plan)) {
				$srcMtr			= "SELECT MAX(no_pengajuan) as maxP FROM rutin_non_planning_header WHERE no_pengajuan LIKE 'PLN" . $ym . "%' ";
				$numrowMtr		= $this->db->query($srcMtr)->num_rows();
				$resultMtr		= $this->db->query($srcMtr)->result_array();
				$angkaUrut2		= $resultMtr[0]['maxP'];
				$urutan2		= (int)substr($angkaUrut2, 7, 3);
				$urutan2++;
				$urut2			= sprintf('%03s', $urutan2);
				$code_plan		= "PLN" . $ym . $urut2;
			}
			$this->auditId($code_plan);

			$SUM_QTY = 0;
			$SUM_HARGA = 0;
			if (empty($approve)) {
				$ArrDetail = array();
				if (!empty($detail)) {
					foreach ($detail as $val => $valx) {
						$qty 	= str_replace(',', '', $valx['qty']);
						$harga 	= str_replace(',', '', $valx['harga']);

						$SUM_QTY 	+= $qty;
						$SUM_HARGA 	+= $harga * $qty;

						$ArrDetail[$val]['no_pengajuan'] 	= $code_plan;
						$ArrDetail[$val]['nm_barang'] 		= strtolower($valx['nm_barang']);
						$ArrDetail[$val]['spec'] 			= strtolower($valx['spec']);
						$ArrDetail[$val]['satuan'] 			= $valx['satuan'];
						$ArrDetail[$val]['coa'] 			= !empty($valx['coa']) ? $valx['coa'] : NULL;
						$ArrDetail[$val]['qty'] 			= $qty;
						$ArrDetail[$val]['harga'] 			= $harga;
						$ArrDetail[$val]['keterangan'] 		= strtolower($valx['keterangan']);
						$ArrDetail[$val]['tanggal'] 		= $valx['tanggal'];
						$ArrDetail[$val]['created_by'] 		= $this->auth->user_id();
						$ArrDetail[$val]['created_date'] 	= $dateTime;
					}
				}
			}

			//UPLOAD DOCUMENT (MULTIPLE FILES)
			$arr_files = array();

			// 1. Dokumen existing yang dipertahankan saat edit
			// Hanya dokumen yang memang sudah tercatat di PR ini
			if (!empty($data['existing_docs']) && is_array($data['existing_docs'])) {
				$arr_files = array_values(array_intersect($this->documentList($header), $data['existing_docs']));
			}

			// 2. Upload file baru jika ada
			if (!empty($_FILES["upload_spk"]["name"])) {
				$uploadDirectory = './assets/pr/';
				if (!is_dir($uploadDirectory)) {
					mkdir($uploadDirectory, 0777, true);
				}

				$config['upload_path']   = $uploadDirectory;
				$config['allowed_types'] = 'jpg|jpeg|png|pdf|xls|xlsx';
				$config['max_size']      = 5120; // maks 5MB
				$config['remove_spaces'] = TRUE;
				$config['encrypt_name']  = TRUE;
				$this->load->library('upload', $config);

				if (is_array($_FILES['upload_spk']['name'])) {
					foreach ($_FILES['upload_spk']['name'] as $idx => $name) {
						if (!empty($name)) {
							$_FILES['file_single']['name']     = $_FILES['upload_spk']['name'][$idx];
							$_FILES['file_single']['type']     = $_FILES['upload_spk']['type'][$idx];
							$_FILES['file_single']['tmp_name'] = $_FILES['upload_spk']['tmp_name'][$idx];
							$_FILES['file_single']['error']    = $_FILES['upload_spk']['error'][$idx];
							$_FILES['file_single']['size']     = $_FILES['upload_spk']['size'][$idx];

							$this->upload->initialize($config);
							if ($this->upload->do_upload('file_single')) {
								$uploadData = $this->upload->data();
								$arr_files[] = $uploadData['file_name'];
							} else {
								$upload_err = $this->upload->display_errors('', '');
								echo json_encode(array(
									'pesan'  => 'Gagal upload file (' . $name . '): ' . $upload_err,
									'status' => 0
								));
								return;
							}
						}
					}
				} else {
					if (!empty($_FILES['upload_spk']['name'])) {
						$_FILES['file_single']['name']     = $_FILES['upload_spk']['name'];
						$_FILES['file_single']['type']     = $_FILES['upload_spk']['type'];
						$_FILES['file_single']['tmp_name'] = $_FILES['upload_spk']['tmp_name'];
						$_FILES['file_single']['error']    = $_FILES['upload_spk']['error'];
						$_FILES['file_single']['size']     = $_FILES['upload_spk']['size'];

						$this->upload->initialize($config);
						if ($this->upload->do_upload('file_single')) {
							$uploadData = $this->upload->data();
							$arr_files[] = $uploadData['file_name'];
						} else {
							$upload_err = $this->upload->display_errors('', '');
							echo json_encode(array(
								'pesan'  => 'Gagal upload file: ' . $upload_err,
								'status' => 0
							));
							return;
						}
					}
				}
			}

			$file_name = !empty($arr_files) ? json_encode(array_values(array_unique($arr_files))) : NULL;

			//header edit
			// $ArrHeader		= array(
			// 	'id_dept' 		=> $id_dept,
			// 	'id_costcenter' => $id_costcenter,
			// 	'coa' 			=> $coa,
			// 	'budget' 		=> $budget,
			// 	'no_so' 		=> $no_so,
			// 	'project_name'	=> $project_name,
			// 	'sisa_budget' 	=> $sisa_budget,
			// 	'qty' 			=> $SUM_QTY,
			// 	'harga' 		=> $SUM_HARGA,
			// 	'document' 		=> $file_name,
			// 	'updated_by'	=> $this->auth->user_id(),
			// 	'updated_date'	=> $dateTime
			// );



			//header approve
			if (!empty($approve)) {
				$ArrDetail = array();
				$ArrDetailPR = array();

				$no_pr = '';
				$no_pr_group = '';
				if ($tingkat_approval == '3') :
					$Ym = date('ym');
					$qIPP			= "SELECT MAX(no_pr) as maxP FROM rutin_non_planning_header WHERE no_pr LIKE 'PRN" . $Ym . "%' ";
					$numrowIPP		= $this->db->query($qIPP)->num_rows();
					$resultIPP		= $this->db->query($qIPP)->result_array();
					$angkaUrut2		= $resultIPP[0]['maxP'];
					$urutan2		= (int)substr($angkaUrut2, 7, 4);
					$urutan2++;
					$urut2			= sprintf('%04s', $urutan2);
					$no_pr			= "PRN" . $Ym . $urut2;

				// $Ym = date('ym');
				// $qIPPX			= "SELECT MAX(no_pr_group) as maxP FROM rutin_non_planning_header WHERE no_pr_group LIKE 'PR" . $Ym . "%' ";
				// $numrowIPPX		= $this->db->query($qIPPX)->num_rows();
				// $resultIPPX		= $this->db->query($qIPPX)->result_array();
				// $angkaUrut2X	= $resultIPPX[0]['maxP'];
				// $urutan2X		= (int)substr($angkaUrut2X, 6, 4);
				// $urutan2X++;
				// $urut2X			= sprintf('%04s', $urutan2X);
				// $no_pr_group	= "PR" . $Ym . $urut2X;
				endif;

				$ArrHeaderPR = array(
					'no_pr' => $no_pr,
					'no_pr_group' => $no_pr_group,
					'category' => 'non rutin',
					'tgl_pr'	=> date('Y-m-d'),
					'created_by' => $this->auth->user_id(),
					'created_date' => date('Y-m-d H:i:s')
				);

				$SUM_QTY = 0;
				$SUM_HARGA = 0;
				if (!empty($detail)) {
					foreach ($detail as $val => $valx) {
						$qty 	= str_replace(',', '', $valx['qty']);
						$harga 	= str_replace(',', '', $valx['harga']);

						$SUM_QTY 	+= $qty;
						$SUM_HARGA 	+= $harga * $qty;

						$ArrDetail[$val]['id'] 			= $valx['id'];
						$ArrDetail[$val]['no_pr'] 		= $no_pr;
						$ArrDetail[$val]['qty_rev'] 	= $qty;
						$ArrDetail[$val]['harga_rev'] 	= $harga;
						$ArrDetail[$val]['sts_app'] 	= $sts_app;
						$ArrDetail[$val]['sts_app_by'] 	= $this->auth->user_id();
						$ArrDetail[$val]['sts_app_date'] = $dateTime;


						$ArrDetailPR[$val]['no_pr'] 		= $no_pr;
						$ArrDetailPR[$val]['no_pr_group'] 	= $no_pr_group;
						$ArrDetailPR[$val]['category'] 		= 'non rutin';
						$ArrDetailPR[$val]['tgl_pr'] 		= date('Y-m-d');
						$ArrDetailPR[$val]['id_barang'] 	= $valx['id'];
						$ArrDetailPR[$val]['nm_barang'] 	= strtolower($valx['nm_barang'] . ' - ' . $valx['spec']);
						$ArrDetailPR[$val]['qty'] 			= $qty;
						$ArrDetailPR[$val]['nilai_pr'] 		= $harga;
						$ArrDetailPR[$val]['tgl_dibutuhkan'] = $valx['tanggal'];
						$ArrDetailPR[$val]['satuan']		= $valx['satuan'];
						$ArrDetailPR[$val]['app_status'] 	= 'Y';
						$ArrDetailPR[$val]['app_reason']	= strtolower($valx['keterangan']);
						$ArrDetailPR[$val]['app_by'] = $this->auth->user_id();
						$ArrDetailPR[$val]['app_date'] = $dateTime;
						$ArrDetailPR[$val]['created_by'] 	= $this->auth->user_id();
						$ArrDetailPR[$val]['created_date'] 	= $dateTime;
					}
				}

				if ($tingkat_approval !== '') {
					if ($tingkat_approval == '1' || $tingkat_approval == '2') :
						if ($sts_app == 'Y') :
							if ($tingkat_approval == '2') :
								$ArrHeader		= array(
									'qty_rev' 		=> $SUM_QTY,
									'harga_rev' 	=> $SUM_HARGA,
									'app_2' => '1',
									'sts_reject2' => null,
									'reason' 		=> $reason,
									'app_2_by'	=> $this->auth->user_id(),
									'app_2_date'	=> $dateTime,
									'keterangan_3' => $data['keterangan_3'],
									'app_post' => '3'
								);
							else :
								$ArrHeader		= array(
									'qty_rev' 		=> $SUM_QTY,
									'harga_rev' 	=> $SUM_HARGA,
									'app_1' => '1',
									'sts_reject1' => null,
									'reason' 		=> $reason,
									'app_1_by'	=> $this->auth->user_id(),
									'app_1_date'	=> $dateTime,
									'keterangan_3' => $data['keterangan_3'],
									'app_post' => '2'
								);
							endif;
						else :
							$ArrHeader		= array(
								'qty_rev' 		=> $SUM_QTY,
								'harga_rev' 	=> $SUM_HARGA,
								'sts_reject' . $tingkat_approval => '1',
								'reject_reason' . $tingkat_approval => $reason,
								'sts_reject' . $tingkat_approval . '_by' => $this->auth->user_id(),
								'sts_reject' . $tingkat_approval . '_date' => date('Y-m-d H:i:s'),
								'no_pr' => null,
								'sts_app' => 0,
								'keterangan_3' => $data['keterangan_3'],
								'app_post' => null,
								'rejected' => 1
							);
						endif;
					else :
						if ($sts_app == 'Y') :
							$ArrHeader		= array(
								'qty_rev' 		=> $SUM_QTY,
								'harga_rev' 	=> $SUM_HARGA,
								'no_pr' 		=> $no_pr,
								'sts_app' 		=> $sts_app,
								'reason' 		=> $reason,
								'app_3' 		=> 1,
								'sts_reject3' 		=> null,
								'app_3_by'	=> $this->auth->user_id(),
								'app_3_date'	=> $dateTime,
								'keterangan_3' => $data['keterangan_3'],
								'app_post' => 4
							);
						else :
							$ArrHeader		= array(
								'qty_rev' 		=> $SUM_QTY,
								'harga_rev' 	=> $SUM_HARGA,
								'sts_reject' . $tingkat_approval => '1',
								'reject_reason' . $tingkat_approval => $reason,
								'sts_reject3_by' => $this->auth->user_id(),
								'sts_reject3_date' => date('Y-m-d H:i:s'),
								'no_pr' => null,
								'sts_app' => 0,
								'keterangan_3' => $data['keterangan_3'],
								'reject_reason' . $tingkat_approval => $reason,
								'app_post' => null,
								'rejected' => 1
							);
						endif;
					endif;
				}


				// print_r($ArrHeaderPR);
				// print_r($ArrDetailPR);
			} else {
				if (empty($code_planx)) {
					$ArrHeader		= array(
						'id_dept' 		=> $id_dept,
						'no_pengajuan' 	=> $code_plan,
						'project_name'	=> $project_name,
						'qty' 			=> $SUM_QTY,
						'harga' 		=> $SUM_HARGA,
						'document' 		=> $file_name,
						'coa' 		=> NULL,
						'tingkat_pr' => $data['tingkat_pr'],
						'bank_name' => isset($data['bank_name']) ? $data['bank_name'] : null,
						'bank_account_no' => isset($data['bank_account_no']) ? $data['bank_account_no'] : null,
						'bank_account_name' => isset($data['bank_account_name']) ? $data['bank_account_name'] : null,
						'created_by'	=> $this->auth->user_id(),
						'created_date'	=> $dateTime
					);
				} else {
					$ArrHeader		= [
						'id_dept' 		=> $id_dept,
						'project_name'	=> $project_name,
						'qty' 			=> $SUM_QTY,
						'harga' 		=> $SUM_HARGA,
						'document' 		=> $file_name,
						'coa' 		=> NULL,
						'keterangan_3' 		=> $data['keterangan_3'],
						'bank_name' => isset($data['bank_name']) ? $data['bank_name'] : null,
						'bank_account_no' => isset($data['bank_account_no']) ? $data['bank_account_no'] : null,
						'bank_account_name' => isset($data['bank_account_name']) ? $data['bank_account_name'] : null,
						'updated_by'	=> $this->auth->user_id(),
						'updated_date'	=> $dateTime,
						'tingkat_pr' => $data['tingkat_pr']
					] + $this->approvalReset();
				}
			}

			// print_r($ArrDetail);
			// print_r($ArrHeader);
			// exit;

			// if ($tingkat_approval == '3') :
			// 	$this->db->insert('rutin_non_planning_header', $ArrHeaderPR);
			// 	$this->db->insert_batch('tran_pr_detail', $ArrDetailPR);
			// endif;

			$link_approval = (!empty($approve)) ? 'approval' : '';



			if (!$this->db->trans_begin()) {
				$this->auditReason = 'begin_failed';
				echo json_encode(array('pesan' => 'Process data failed. Please try again later ...', 'status' => 0, 'approve' => $link_approval));
				return;
			}
			if (empty($approve)) {
				if (!empty($code_planx)) {
					$this->db->where(array('no_pengajuan' => $code_plan));
					$this->db->update('rutin_non_planning_header', $ArrHeader);

					$this->db->where(array('no_pengajuan' => $code_plan));
					$this->db->delete('rutin_non_planning_detail');
					$this->db->insert_batch('rutin_non_planning_detail', $ArrDetail);
				} else {
					// print_r($ArrHeader);
					// exit;
					$this->db->insert('rutin_non_planning_header', $ArrHeader);

					$this->db->delete('rutin_non_planning_detail', ['no_pengajuan' => $code_plan]);
					$this->db->insert_batch('rutin_non_planning_detail', $ArrDetail);
				}
			}
			if (!empty($approve)) {
				// foreach ($ArrHeader as $column => $value) {
				// 	$this->db->set($column, $value);
				// }
				if ($code_planx == '') :
					$this->db->update('rutin_non_planning_header', $ArrHeader, ['no_pengajuan' => $code_plan]);
				else :
					$this->db->update('rutin_non_planning_header', $ArrHeader, ['no_pengajuan' => $code_planx]);
				endif;
				$this->db->update_batch('rutin_non_planning_detail', $ArrDetail, 'id');

				// if ($tingkat_approval == '3') :
				// 	$this->db->insert('rutin_non_planning_header', $ArrHeaderPR);
				// 	$this->db->insert_batch('tran_pr_detail', $ArrDetailPR);
				// endif;
			}

			if ($this->db->trans_status() === FALSE) {
				$this->auditReason = 'write_failed';
			} elseif (!$this->db->trans_commit()) {
				$this->auditReason = 'commit_failed';
			}

			if ($this->auditReason !== null) {
				$this->db->trans_rollback();
				$Arr_Kembali	= array(
					'pesan'		=> 'Process data failed. Please try again later ...',
					'status'	=> 0,
					'approve'	=> $link_approval
				);
			} else {
				$Arr_Kembali	= array(
					'pesan'		=> 'Process data success. Thanks ...',
					'status'	=> 1,
					'approve'	=> $link_approval
				);
				history($tanda . ' pengajuan budget non rutin ' . $code_plan);
			}
			echo json_encode($Arr_Kembali);
		} else {

			$data_Group	= $this->db->get('groups')->result();
			$id 		= $this->uri->segment(3);
			$approve 	= $this->uri->segment(4);
			$tingkat_approval = $this->uri->segment(5);
			$header 	= $this->db->query("SELECT a.*, b.nm_lengkap as nm_pembuat FROM rutin_non_planning_header a LEFT JOIN users b ON b.id_user = a.created_by WHERE a.no_pengajuan='" . $id . "' ")->result();
			$detail 	= $this->db->query("SELECT * FROM rutin_non_planning_detail WHERE no_pengajuan='" . $id . "' ")->result_array();
			$datacoa 	= $this->db->query("SELECT a.coa,b.nama FROM coa_category a join " . DBACC . ".coa_master b on a.coa=b.no_perkiraan WHERE a.tipe='NONRUTIN' order by a.coa")->result_array();
			$satuan		= $this->db->get_where('ms_satuan', array('deleted' => 'N'))->result_array();
			$tanda 		= (!empty($header)) ? 'Edit' : 'Add';
			if (!empty($approve)) {
				$tanda 		= ($approve == 'view') ? 'View' : 'Approve';
			}

			$pr = $this->findHeader($id);
			if (empty($approve)) {
				$error = empty($id) ? $this->createError() : $this->editError($pr);
			} elseif ($approve == 'view') {
				$error = $this->viewError($pr);
			} else {
				$error = $approve == 'approve' ? $this->approvalError($pr, (string) $tingkat_approval) : 'Aksi tidak dikenal.';
				if ($error !== '' && $this->viewError($pr) === '') {
					$this->template->set_message($error, 'error');
					$approve = 'view';
					$tanda = 'View';
					$error = '';
				}
			}
			if ($error !== '') {
				$this->redirectDenied($error);
				return;
			}

			$get_coa_pr_dept = $this->db->get_where('coa_expense', ['jenis_pengeluaran' => 'PR Department'])->row();
			$coa_pr_dept = (!empty($get_coa_pr_dept->coa)) ? explode(';', $get_coa_pr_dept->coa) : '';

			$title_tingkat = '';
			if ($tingkat_approval == '1') :
				$title_tingkat = 'Head Department';
			elseif ($tingkat_approval == '2') :
				$title_tingkat = 'Cost Control';
			elseif ($tingkat_approval == '3') :
				$title_tingkat = 'Management';
			endif;

			// $get_list_coa = $this->db->get(DBACC . '.coa_master')->result_array();

			$this->db->select('*');
			$this->db->from(DBACC . '.coa_master');
			$this->db->where_in('no_perkiraan', $coa_pr_dept);
			$get_list_coa = $this->db->get()->result_array();

			// $get_departement = $this->db->get_where('ms_department', ['deleted_by' => null])->result_array();

			$is_admin = $this->auth->is_admin();
			$get_emp = $this->non_rutin_model->get_employee_hierarchy_info($this->auth->user_id());
			$user_dept_id = (!empty($get_emp->department_id)) ? $get_emp->department_id : '';

			$this->hris->select('a.id, a.name, b.name as nm_company');
			$this->hris->from(HRIS . '.departments a');
			$this->hris->join(HRIS . '.companies b', 'b.id = a.company_id', 'left');
			if (!$is_admin) {
				$this->hris->where('a.id', $user_dept_id);
			}
			$get_department = $this->hris->get()->result();

			$data = array(
				'title'				=> $tanda . ' PR Departemen ' . $title_tingkat,
				'action'		=> strtolower($tanda),
				'header'		=> $header,
				'detail'		=> $detail,
				'datacoa'		=> $datacoa,
				'satuan'		=> $satuan,
				'approve'		=> $approve,
				'id'			=> $id,
				'list_departement' => $get_department,
				'tingkat_approval'			=> $tingkat_approval,
				'list_coa' => $get_list_coa,
				'is_admin' => $is_admin,
				'user_dept_id' => $user_dept_id
			);

			$this->template->set($data);
			$this->template->render('add');
		}
	}

	public function add_finance()
	{
		$this->audited(__FUNCTION__, $this->input->post() ? 'Simpan/approval PR Departemen Finance' : 'Membuka form PR Departemen Finance', null, 'runAddFinance');
	}

	private function runAddFinance()
	{
		$this->auditId($this->input->post() ? $this->input->post('id') : $this->uri->segment(3));
		if ($this->input->post()) {
			$Arr_Kembali	= array();
			$data			= $this->input->post();
			$data_session	= $this->session->userdata;
			$dateTime		= date('Y-m-d H:i:s');
			// print_r($data); exit;
			$code_plan  	= $data['id'];
			$tanda        	= $data['tanda'];
			$approve        = $data['approve'];
			$tingkat_approval = $data['tingkat_approval'];
			$code_planx  	= $data['id'];
			if (empty($code_planx)) :
				$code_planx = '';
			endif;
			$no_so        	= (!empty($data['no_so'])) ? $data['no_so'] : NULL;
			$project_name   = (!empty($data['project_name'])) ? $data['project_name'] : NULL;
			$id_dept 		= (!empty($data['id_dept'])) ? $data['id_dept'] : NULL;

			$detail 		= $data['detail'] ?? [];

			//approve
			$sts_app        = (!empty($data['sts_app'])) ? $data['sts_app'] : '';
			$reason        	= (!empty($data['reason'])) ? $data['reason'] : '';

			// Menu Finance hanya untuk approval; simpan dan edit lewat add()
			$header = $this->findHeader($code_planx);
			$error = empty($approve)
				? 'Perubahan PR dilakukan melalui menu PR Departemen.'
				: ($this->approvalError($header, 'finance') ?: $this->approvalInputError($header, $detail, $sts_app));
			if ($error !== '') {
				$this->respondDenied($error);
				return;
			}
			$this->auditData['action'] = !empty($approve) ? 'approve' : ($code_planx === '' ? 'create' : 'update');

			// Validasi item barang (hanya untuk mode input, bukan approve)
			if (empty($approve)) {
				if (empty($detail) || !is_array($detail)) {
					echo json_encode(array(
						'pesan'  => 'Item barang harus diisi minimal 1 item sebelum menyimpan.',
						'status' => 0
					));
					return;
				}

				foreach ($detail as $idx => $item) {
					$qty_check   = str_replace(',', '', $item['qty'] ?? 0);
					$harga_check = str_replace(',', '', $item['harga'] ?? 0);

					if (empty($item['nm_barang']) || trim($item['nm_barang']) == '') {
						echo json_encode(array(
							'pesan'  => 'Nama Barang/Jasa pada item ke-' . $idx . ' harus diisi.',
							'status' => 0
						));
						return;
					}

					if (empty($item['coa']) || trim($item['coa']) == '') {
						echo json_encode(array(
							'pesan'  => 'COA pada item ke-' . $idx . ' wajib dipilih.',
							'status' => 0
						));
						return;
					}

					if (empty($qty_check) || floatval($qty_check) <= 0) {
						echo json_encode(array(
							'pesan'  => 'Qty pada item ke-' . $idx . ' harus diisi dan lebih dari 0.',
							'status' => 0
						));
						return;
					}

					if (empty($harga_check) || floatval($harga_check) <= 0) {
						echo json_encode(array(
							'pesan'  => 'Est Harga pada item ke-' . $idx . ' harus diisi dan lebih dari 0.',
							'status' => 0
						));
						return;
					}
				}
			}

			$ym = date('ym');

			if (empty($code_plan)) {
				$srcMtr			= "SELECT MAX(no_pengajuan) as maxP FROM rutin_non_planning_header WHERE no_pengajuan LIKE 'PLN" . $ym . "%' ";
				$numrowMtr		= $this->db->query($srcMtr)->num_rows();
				$resultMtr		= $this->db->query($srcMtr)->result_array();
				$angkaUrut2		= $resultMtr[0]['maxP'];
				$urutan2		= (int)substr($angkaUrut2, 7, 3);
				$urutan2++;
				$urut2			= sprintf('%03s', $urutan2);
				$code_plan		= "PLN" . $ym . $urut2;
			}
			$this->auditId($code_plan);

			$SUM_QTY = 0;
			$SUM_HARGA = 0;
			if (empty($approve)) {
				$ArrDetail = array();
				if (!empty($detail)) {
					foreach ($detail as $val => $valx) {
						$qty 	= str_replace(',', '', $valx['qty']);
						$harga 	= str_replace(',', '', $valx['harga']);

						$SUM_QTY 	+= $qty;
						$SUM_HARGA 	+= $harga * $qty;

						$ArrDetail[$val]['no_pengajuan'] 	= $code_plan;
						$ArrDetail[$val]['nm_barang'] 		= strtolower($valx['nm_barang']);
						$ArrDetail[$val]['spec'] 			= strtolower($valx['spec']);
						$ArrDetail[$val]['satuan'] 			= $valx['satuan'];
						$ArrDetail[$val]['coa'] 			= !empty($valx['coa']) ? $valx['coa'] : NULL;
						$ArrDetail[$val]['qty'] 			= $qty;
						$ArrDetail[$val]['harga'] 			= $harga;
						$ArrDetail[$val]['keterangan'] 		= strtolower($valx['keterangan']);
						$ArrDetail[$val]['tanggal'] 		= $valx['tanggal'];
						$ArrDetail[$val]['created_by'] 		= $this->auth->user_id();
						$ArrDetail[$val]['created_date'] 	= $dateTime;
					}
				}
			}

			//UPLOAD DOCUMENT (MULTIPLE FILES)
			$arr_files = array();

			// 1. Dokumen existing yang dipertahankan saat edit
			if (!empty($data['existing_docs']) && is_array($data['existing_docs'])) {
				foreach ($data['existing_docs'] as $old_file) {
					if (!empty($old_file)) {
						$arr_files[] = $old_file;
					}
				}
			}

			// 2. Upload file baru jika ada
			if (!empty($_FILES["upload_spk"]["name"])) {
				$uploadDirectory = './assets/pr/';
				if (!is_dir($uploadDirectory)) {
					mkdir($uploadDirectory, 0777, true);
				}

				$config['upload_path']   = $uploadDirectory;
				$config['allowed_types'] = 'jpg|jpeg|png|pdf|xls|xlsx';
				$config['max_size']      = 5120; // maks 5MB
				$config['remove_spaces'] = TRUE;
				$config['encrypt_name']  = TRUE;
				$this->load->library('upload', $config);

				if (is_array($_FILES['upload_spk']['name'])) {
					foreach ($_FILES['upload_spk']['name'] as $idx => $name) {
						if (!empty($name)) {
							$_FILES['file_single']['name']     = $_FILES['upload_spk']['name'][$idx];
							$_FILES['file_single']['type']     = $_FILES['upload_spk']['type'][$idx];
							$_FILES['file_single']['tmp_name'] = $_FILES['upload_spk']['tmp_name'][$idx];
							$_FILES['file_single']['error']    = $_FILES['upload_spk']['error'][$idx];
							$_FILES['file_single']['size']     = $_FILES['upload_spk']['size'][$idx];

							$this->upload->initialize($config);
							if ($this->upload->do_upload('file_single')) {
								$uploadData = $this->upload->data();
								$arr_files[] = $uploadData['file_name'];
							} else {
								$upload_err = $this->upload->display_errors('', '');
								echo json_encode(array(
									'pesan'  => 'Gagal upload file (' . $name . '): ' . $upload_err,
									'status' => 0
								));
								return;
							}
						}
					}
				} else {
					if (!empty($_FILES['upload_spk']['name'])) {
						$_FILES['file_single']['name']     = $_FILES['upload_spk']['name'];
						$_FILES['file_single']['type']     = $_FILES['upload_spk']['type'];
						$_FILES['file_single']['tmp_name'] = $_FILES['upload_spk']['tmp_name'];
						$_FILES['file_single']['error']    = $_FILES['upload_spk']['error'];
						$_FILES['file_single']['size']     = $_FILES['upload_spk']['size'];

						$this->upload->initialize($config);
						if ($this->upload->do_upload('file_single')) {
							$uploadData = $this->upload->data();
							$arr_files[] = $uploadData['file_name'];
						} else {
							$upload_err = $this->upload->display_errors('', '');
							echo json_encode(array(
								'pesan'  => 'Gagal upload file: ' . $upload_err,
								'status' => 0
							));
							return;
						}
					}
				}
			}

			$file_name = !empty($arr_files) ? json_encode(array_values(array_unique($arr_files))) : NULL;

			//header approve
			if (!empty($approve)) {
				$ArrDetail = array();
				$ArrDetailPR = array();

				$no_pr = '';
				$no_pr_group = '';

				$ArrHeaderPR = array(
					'no_pr' => $no_pr,
					'no_pr_group' => $no_pr_group,
					'category' => 'non rutin',
					'tgl_pr'	=> date('Y-m-d'),
					'created_by' => $this->auth->user_id(),
					'created_date' => date('Y-m-d H:i:s')
				);

				$SUM_QTY = 0;
				$SUM_HARGA = 0;
				if (!empty($detail)) {
					foreach ($detail as $val => $valx) {
						$qty 	= str_replace(',', '', $valx['qty']);
						$harga 	= str_replace(',', '', $valx['harga']);

						$SUM_QTY 	+= $qty;
						$SUM_HARGA 	+= $harga * $qty;

						$ArrDetail[$val]['id'] 			= $valx['id'];
						$ArrDetail[$val]['no_pr'] 		= $no_pr;
						$ArrDetail[$val]['qty_rev'] 	= $qty;
						$ArrDetail[$val]['harga_rev'] 	= $harga;
						$ArrDetail[$val]['sts_app'] 	= $sts_app;
						$ArrDetail[$val]['sts_app_by'] 	= $this->auth->user_id();
						$ArrDetail[$val]['sts_app_date'] = $dateTime;

						$ArrDetailPR[$val]['no_pr'] 		= $no_pr;
						$ArrDetailPR[$val]['no_pr_group'] 	= $no_pr_group;
						$ArrDetailPR[$val]['category'] 		= 'non rutin';
						$ArrDetailPR[$val]['tgl_pr'] 		= date('Y-m-d');
						$ArrDetailPR[$val]['id_barang'] 	= $valx['id'];
						$ArrDetailPR[$val]['nm_barang'] 	= strtolower($valx['nm_barang'] . ' - ' . $valx['spec']);
						$ArrDetailPR[$val]['qty'] 			= $qty;
						$ArrDetailPR[$val]['nilai_pr'] 		= $harga;
						$ArrDetailPR[$val]['tgl_dibutuhkan'] = $valx['tanggal'];
						$ArrDetailPR[$val]['satuan']		= $valx['satuan'];
						$ArrDetailPR[$val]['app_status'] 	= 'Y';
						$ArrDetailPR[$val]['app_reason']	= strtolower($valx['keterangan']);
						$ArrDetailPR[$val]['app_by'] = $this->auth->user_id();
						$ArrDetailPR[$val]['app_date'] = $dateTime;
						$ArrDetailPR[$val]['created_by'] 	= $this->auth->user_id();
						$ArrDetailPR[$val]['created_date'] 	= $dateTime;
					}
				}

				if ($sts_app == 'Y') :
					$ArrHeader		= array(
						'qty_rev' 		=> $SUM_QTY,
						'harga_rev' 	=> $SUM_HARGA,
						'coa' => NULL,
						'reason' 		=> $reason,
						'app_1' 		=> 1,
						'app_2' 		=> 1,
						'sts_reject1' 		=> null,
						'sts_reject2' 		=> null,
						'app_1_by'	=> $this->auth->user_id(),
						'app_1_date'	=> $dateTime,
						'keterangan_1' => $data['keterangan_3'],
						'app_2_by'	=> $this->auth->user_id(),
						'app_2_date'	=> $dateTime,
						'keterangan_2' => $data['keterangan_3'],
						'app_post' => 2
					);
				else :
					$ArrHeader = array(
						'qty_rev' 		=> $SUM_QTY,
						'harga_rev' 	=> $SUM_HARGA,
						'coa' => NULL,
						'sts_reject1' => '1',
						'sts_reject2' => '1',
						'reject_reason1' => $reason,
						'reject_reason2' => $reason,
						'sts_reject1_by' => $this->auth->user_id(),
						'sts_reject2_by' => $this->auth->user_id(),
						'sts_reject1_date' => date('Y-m-d H:i:s'),
						'sts_reject2_date' => date('Y-m-d H:i:s'),
						'no_pr' => null,
						'sts_app' => 0,
						'app_post' => null,
						'rejected' => 1
					);
				endif;

			} else {
				if (empty($code_planx)) {
					$ArrHeader		= array(
						'id_dept' 		=> $id_dept,
						'no_pengajuan' 	=> $code_plan,
						'project_name'	=> $project_name,
						'qty' 			=> $SUM_QTY,
						'harga' 		=> $SUM_HARGA,
						'document' 		=> $file_name,
						'coa' 		=> NULL,
						'tingkat_pr' => $data['tingkat_pr'],
						'bank_name' => isset($data['bank_name']) ? $data['bank_name'] : null,
						'bank_account_no' => isset($data['bank_account_no']) ? $data['bank_account_no'] : null,
						'bank_account_name' => isset($data['bank_account_name']) ? $data['bank_account_name'] : null,
						'created_by'	=> $this->auth->user_id(),
						'created_date'	=> $dateTime
					);
				} else {
					$ArrHeader		= [
						'id_dept' 		=> $id_dept,
						'project_name'	=> $project_name,
						'qty' 			=> $SUM_QTY,
						'harga' 		=> $SUM_HARGA,
						'document' 		=> $file_name,
						'coa' 		=> NULL,
						'app_1' => null,
						'app_2' => null,
						'app_3' => null,
						'sts_reject1' => null,
						'sts_reject2' => null,
						'sts_reject3' => null,
						'app_1_by' => null,
						'app_1_date' => null,
						'app_2_by' => null,
						'app_2_date' => null,
						'app_3_by' => null,
						'app_3_date' => null,
						'sts_reject1_by' => null,
						'sts_reject1_date' => null,
						'sts_reject2_by' => null,
						'sts_reject2_date' => null,
						'sts_reject3_by' => null,
						'sts_reject3_date' => null,
						'rejected' => null,
						'app_post' => null,
						'keterangan_3' 		=> $data['keterangan_3'],
						'bank_name' => isset($data['bank_name']) ? $data['bank_name'] : null,
						'bank_account_no' => isset($data['bank_account_no']) ? $data['bank_account_no'] : null,
						'bank_account_name' => isset($data['bank_account_name']) ? $data['bank_account_name'] : null,
						'updated_by'	=> $this->auth->user_id(),
						'updated_date'	=> $dateTime,
						'tingkat_pr' => $data['tingkat_pr']
					];
				}
			}

			// print_r($ArrDetail);
			// print_r($ArrHeader);
			// exit;

			// if ($tingkat_approval == '3') :
			// 	$this->db->insert('rutin_non_planning_header', $ArrHeaderPR);
			// 	$this->db->insert_batch('tran_pr_detail', $ArrDetailPR);
			// endif;

			$link_approval = (!empty($approve)) ? 'approval' : '';



			if (!$this->db->trans_begin()) {
				$this->auditReason = 'begin_failed';
				echo json_encode(array('pesan' => 'Process data failed. Please try again later ...', 'status' => 0, 'approve' => $link_approval));
				return;
			}
			if (empty($approve)) {
				if (!empty($code_planx)) {
					$this->db->where(array('no_pengajuan' => $code_plan));
					$this->db->update('rutin_non_planning_header', $ArrHeader);

					$this->db->where(array('no_pengajuan' => $code_plan));
					$this->db->delete('rutin_non_planning_detail');
					$this->db->insert_batch('rutin_non_planning_detail', $ArrDetail);
				} else {
					// print_r($ArrHeader);
					// exit;
					$this->db->insert('rutin_non_planning_header', $ArrHeader);

					$this->db->delete('rutin_non_planning_detail', ['no_pengajuan' => $code_plan]);
					$this->db->insert_batch('rutin_non_planning_detail', $ArrDetail);
				}
			}
			if (!empty($approve)) {
				// foreach ($ArrHeader as $column => $value) {
				// 	$this->db->set($column, $value);
				// }
				if ($code_planx == '') :
					$this->db->update('rutin_non_planning_header', $ArrHeader, ['no_pengajuan' => $code_plan]);
				else :
					$this->db->update('rutin_non_planning_header', $ArrHeader, ['no_pengajuan' => $code_planx]);
				endif;
				$this->db->update_batch('rutin_non_planning_detail', $ArrDetail, 'id');

				// if ($tingkat_approval == '3') :
				// 	$this->db->insert('rutin_non_planning_header', $ArrHeaderPR);
				// 	$this->db->insert_batch('tran_pr_detail', $ArrDetailPR);
				// endif;
			}

			if ($this->db->trans_status() === FALSE) {
				$this->auditReason = 'write_failed';
			} elseif (!$this->db->trans_commit()) {
				$this->auditReason = 'commit_failed';
			}

			if ($this->auditReason !== null) {
				$this->db->trans_rollback();
				$Arr_Kembali	= array(
					'pesan'		=> 'Process data failed. Please try again later ...',
					'status'	=> 0,
					'approve'	=> $link_approval
				);
			} else {
				$Arr_Kembali	= array(
					'pesan'		=> 'Process data success. Thanks ...',
					'status'	=> 1,
					'approve'	=> $link_approval
				);
				history($tanda . ' pengajuan budget non rutin ' . $code_plan);
			}
			echo json_encode($Arr_Kembali);
		} else {

			$data_Group	= $this->db->get('groups')->result();
			$id 		= $this->uri->segment(3);
			$approve 	= $this->uri->segment(4);
			$tingkat_approval = $this->uri->segment(5);
			$header 	= $this->db->query("SELECT a.*, b.nm_lengkap as nm_pembuat FROM rutin_non_planning_header a LEFT JOIN users b ON b.id_user = a.created_by WHERE a.no_pengajuan='" . $id . "' ")->result();
			$detail 	= $this->db->query("SELECT * FROM rutin_non_planning_detail WHERE no_pengajuan='" . $id . "' ")->result_array();
			$datacoa 	= $this->db->query("SELECT a.coa,b.nama FROM coa_category a join " . DBACC . ".coa_master b on a.coa=b.no_perkiraan WHERE a.tipe='NONRUTIN' order by a.coa")->result_array();
			$satuan		= $this->db->get_where('ms_satuan', array('deleted' => 'N'))->result_array();
			$tanda 		= (!empty($header)) ? 'Edit' : 'Add';
			if (!empty($approve)) {
				$tanda 		= ($approve == 'view') ? 'View' : 'Approve';
			}

			$pr = $this->findHeader($id);
			if ($approve == 'view') {
				$error = $this->viewError($pr);
			} else {
				$error = $approve == 'approve' ? $this->approvalError($pr, 'finance') : 'Aksi tidak dikenal.';
				if ($error !== '' && $this->viewError($pr) === '') {
					$this->template->set_message($error, 'error');
					$approve = 'view';
					$tanda = 'View';
					$error = '';
				}
			}
			if ($error !== '') {
				$this->redirectDenied($error);
				return;
			}

			$get_coa_pr_dept = $this->db->get_where('coa_expense', ['jenis_pengeluaran' => 'PR Department'])->row();
			$coa_pr_dept = (!empty($get_coa_pr_dept->coa)) ? explode(';', $get_coa_pr_dept->coa) : [];

			$title_tingkat = 'Finance';
			// if ($tingkat_approval == '1') :
			// 	$title_tingkat = 'Head Department';
			// elseif ($tingkat_approval == '2') :
			// 	$title_tingkat = 'Cost Control';
			// elseif ($tingkat_approval == '3') :
			// 	$title_tingkat = 'Management';
			// endif;

			// $get_list_coa = $this->db->get(DBACC . '.coa_master')->result_array();

			$get_list_coa = [];
			if (!empty($coa_pr_dept)) {
				$this->db->select('*');
				$this->db->from(DBACC . '.coa_master');
				$this->db->where_in('no_perkiraan', $coa_pr_dept);
				$get_list_coa = $this->db->get()->result_array();
			}

			// $get_departement = $this->db->get_where('ms_department', ['deleted_by' => null])->result_array();

			$this->hris->select('a.id, a.name, b.name as nm_company');
			$this->hris->from(HRIS . '.departments a');
			$this->hris->join(HRIS . '.companies b', 'b.id = a.company_id', 'left');
			$get_department = $this->hris->get()->result();

			$data = array(
				'title'				=> $tanda . ' PR Departemen ' . $title_tingkat,
				'action'		=> strtolower($tanda),
				'header'		=> $header,
				'detail'		=> $detail,
				'datacoa'		=> $datacoa,
				'satuan'		=> $satuan,
				'approve'		=> $approve,
				'id'			=> $id,
				'list_departement' => $get_department,
				'tingkat_approval'			=> $tingkat_approval,
				'list_coa' => $get_list_coa
			);

			$this->template->set($data);
			$this->template->render('add_finance');
		}
	}

	public function get_add()
	{
		$this->audited(__FUNCTION__, 'Menambah baris item PR Departemen', null, 'runGetAdd');
	}

	private function runGetAdd()
	{
		if ($this->createError() !== '') {
			$this->respondDenied($this->createError());
			return;
		}
		$id 	= $this->uri->segment(3);
		$no 	= 0;
		$satuan		= $this->db->get_where('ms_satuan', array('deleted' => 'N'))->result_array();

		$get_coa_pr_dept = $this->db->get_where('coa_expense', ['jenis_pengeluaran' => 'PR Department'])->row();
		$coa_pr_dept = (!empty($get_coa_pr_dept->coa)) ? explode(';', $get_coa_pr_dept->coa) : '';
		$list_coa = [];
		if (!empty($coa_pr_dept)) {
			$this->db->select('*');
			$this->db->from(DBACC . '.coa_master');
			$this->db->where_in('no_perkiraan', $coa_pr_dept);
			$list_coa = $this->db->get()->result_array();
		}

		$d_Header = "";
		$d_Header .= "<tr class='header_" . $id . "'>";
		$d_Header .= "<td align='center'>" . $id . "</td>";
		$d_Header .= "<td align='left'><textarea name='detail[" . $id . "][nm_barang]' class='form-control input-md'></textarea></td>";
		$d_Header .= "<td align='left'>";
		$d_Header .= "<textarea class='form-control input-nm' name='detail[" . $id . "][spec]'></textarea>";
		$d_Header .= "</td>";
		$d_Header .= "<td align='left'><input type='text' id='qty_" . $id . "' name='detail[" . $id . "][qty]' class='form-control input-md text-center autoNumeric2 sum_tot'></td>";
		$d_Header .= "<td align='left'><select name='detail[" . $id . "][satuan]' class='form-control chosen_select wajib' required>";
		$d_Header .= "<option value='0'>Pilih</option>";
		foreach ($satuan as $key => $value) {
			$d_Header .= "<option value='" . $value['id'] . "'>" . $value['code'] . "</option>";
		}
		$d_Header .= "	</select></td>";

		// COA Dropdown
		$d_Header .= "<td align='left'><select name='detail[" . $id . "][coa]' class='form-control chosen_select wajib_coa coa_" . $id . "' required>";
		$d_Header .= "<option value=''>- Pilih COA -</option>";
		foreach ($list_coa as $c) {
			$d_Header .= "<option value='" . $c['no_perkiraan'] . "'>" . $c['no_perkiraan'] . ' - ' . $c['nama'] . "</option>";
		}
		$d_Header .= "</select></td>";

		$d_Header .= "<td align='left'><input type='text' id='harga_" . $id . "' name='detail[" . $id . "][harga]' class='form-control input-md text-right maskM sum_tot' data-decimal='.' data-thousand='' data-precision='0' data-allow-zero=''></td>";
		$d_Header .= "<td align='left'><input type='text' id='total_harga_" . $id . "' name='detail[" . $id . "][total_harga]' class='form-control input-md text-right maskM jumlah_all' data-decimal='.' data-thousand='' data-precision='0' data-allow-zero='' readonly></td>";
		$d_Header .= "<td align='left'><input type='text' name='detail[" . $id . "][tanggal]' class='form-control input-md text-center datepicker tgl_dibutuhkan' readonly></td>";
		$d_Header .= "<td align='left'><textarea class='form-control input-md' name='detail[" . $id . "][keterangan]'></textarea></td>";
		$d_Header .= "<td align='center'>";
		$d_Header .= "&nbsp;<button type='button' class='btn btn-sm btn-danger delPart' title='Delete Part'><i class='fa fa-close'></i></button>";
		$d_Header .= "</td>";
		$d_Header .= "</tr>";


		//add part
		$d_Header .= "<tr id='add_" . $id . "'>";
		$d_Header .= "<td align='center'></td>";
		$d_Header .= "<td align='left'>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<button type='button' class='btn btn-sm btn-warning addPart' title='Add Barang'><i class='fa fa-plus'></i>&nbsp;&nbsp;Add Barang</button></td>";
		$d_Header .= "<td align='center' colspan='8'></td>";
		$d_Header .= "</tr><script>$('.autoNumeric2').autoNumeric('init', {mDec: '2', aPad: false});</script>";

		echo json_encode(array(
			'header'			=> $d_Header,
		));
	}

	public function approval_head()
	{
		$this->audited(__FUNCTION__, 'Membuka approval Head PR Departemen', $this->viewPermission1, 'runApprovalHead');
	}

	private function runApprovalHead()
	{
		$data_Group			= $this->db->get('groups')->result();
		$tanda				= $this->uri->segment(2);
		$data = array(
			'title'			=> 'Approval PR Departemen - Head Department',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'tanda'			=> $tanda
		);
		$this->template->set($data);
		$this->template->render('approval_head');
	}

	public function approval_cost_control()
	{
		$this->audited(__FUNCTION__, 'Membuka approval Cost Control PR Departemen', $this->viewPermission2, 'runApprovalCostControl');
	}

	private function runApprovalCostControl()
	{
		$data_Group			= $this->db->get('groups')->result();
		$tanda				= $this->uri->segment(2);
		$data = array(
			'title'			=> 'Approval PR Departemen - Cost Control',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'tanda'			=> $tanda
		);
		$this->template->set($data);
		$this->template->render('approval_cost_control');
	}

	public function approval_management()
	{
		$this->audited(__FUNCTION__, 'Membuka approval Management PR Departemen', $this->viewPermission3, 'runApprovalManagement');
	}

	private function runApprovalManagement()
	{
		$data_Group			= $this->db->get('groups')->result();
		$tanda				= $this->uri->segment(2);
		$data = array(
			'title'			=> 'Approval PR Departemen',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'tanda'			=> $tanda
		);
		$this->template->set($data);
		$this->template->render('approval_management');
	}

	public function print_pengajuan_non_rutin()
	{
		$this->audited(__FUNCTION__, 'Mencetak PR Departemen', null, 'runPrint', false);
	}

	private function runPrint()
	{

		ob_clean();
		ob_start();

		$kode_trans     = $this->uri->segment(3);
		$this->auditId($kode_trans);
		$data_session	= $this->session->userdata;
		$printby		= $this->auth->user_id();

		$error = $this->viewError($this->findHeader($kode_trans));
		if ($error !== '') {
			$this->redirectDenied($error);
			return;
		}

		$header 	= $this->db->query("SELECT a.*, c.nm_lengkap as nm_user, approver.nm_lengkap as nm_approver FROM rutin_non_planning_header a LEFT JOIN users c ON c.id_user = a.created_by LEFT JOIN users approver ON approver.id_user = a.app_3_by WHERE a.no_pengajuan='" . $kode_trans . "' ")->result();
		$detail 	= $this->db->query("SELECT a.*, CONCAT(d.no_perkiraan,' - ',d.nama) as nm_coa FROM rutin_non_planning_detail a LEFT JOIN " . DBACC . ".coa_master d ON d.no_perkiraan = a.coa WHERE a.no_pengajuan='" . $kode_trans . "' ")->result_array();
		$datacoa 	= $this->db->query("SELECT * FROM coa_category WHERE tipe='NONRUTIN' ")->result_array();

		$data_url		= base_url();
		$Split_Beda		= explode('/', $data_url);
		$Jum_Beda		= count($Split_Beda);
		$Nama_Beda		= $Split_Beda[$Jum_Beda - 2];

		$data = array(
			'Nama_Beda' => $Nama_Beda,
			'printby' => $printby,
			'kode_trans' => $kode_trans,
			'header' => $header,
			'detail' => $detail,
			'datacoa' => $datacoa
		);

		$today = date('l, d F Y [H:i:s]');

		history('Print pengajuan non rutin ' . $kode_trans);
		// $this->load->library(array('Mpdf'));
		// Default tempDir mPDF (vendor/mpdf/mpdf/tmp) tidak writable di production.
		$mpdfTemp = APPPATH . 'cache/mpdf';
		if (!is_dir($mpdfTemp)) {
			@mkdir($mpdfTemp, 0775, true);
		}
		if (!is_writable($mpdfTemp)) {
			$mpdfTemp = sys_get_temp_dir() . '/mpdf';
			if (!is_dir($mpdfTemp)) {
				@mkdir($mpdfTemp, 0775, true);
			}
		}
		$mpdf = new Mpdf(['tempDir' => $mpdfTemp]);
		// $mpdf->SetImportUse();
		// $mpdf->RestartDocTemplate();
		$show = $this->template->load_view('print_pengajuan_non_rutin', $data);
		// $this->mpdf->AddPage('L', 'A4', 'en');
		$footer = 'Printed by : ' . ucfirst(strtolower($this->auth->user_name())) . ', ' . $today . ' / ' . $kode_trans . '';
		// $mpdf->SetWatermarkText('ORI Group');
		$mpdf->showWatermarkText = true;
		$mpdf->SetTitle($kode_trans . "/" . date('ymdhis'));
		$mpdf->AddPage();
		$mpdf->SetFooter($footer);
		$mpdf->WriteHTML($show);
		$mpdf->Output('tanda terima rutin ' . $kode_trans . '/' . date('ymdhis') . '.pdf', 'D');

		// $this->load->view('print_pengajuan_non_rutin', $data);
		// $html = ob_get_contents();

		// print_r($data['header']);
		// exit;

		// require_once('./assets/html2pdf/html2pdf/html2pdf.class.php');
		// $html2pdf = new HTML2PDF('P', 'A4', 'en', true, 'UTF-8', array(10, 5, 10, 5));
		// $html2pdf->pdf->SetDisplayMode('fullpage');
		// $html2pdf->WriteHTML($html);
		// ob_end_clean();
		// $html2pdf->Output('PR Departement.pdf', 'I');
	}

	public function edit_detail()
	{
		$this->audited(__FUNCTION__, 'Mengubah item PR Departemen', null, 'runEditDetail');
	}

	private function runEditDetail()
	{
		$post = $this->input->post();

		$item = empty($post['id']) ? null : $this->db->get_where('rutin_non_planning_detail', ['id' => $post['id']])->row();
		$header = empty($item) ? null : $this->findHeader($item->no_pengajuan);
		$error = $this->editError($header);
		if ($error !== '') {
			$this->respondDenied($error);
			return;
		}

		$this->auditId($header->no_pengajuan);
		if (!$this->db->trans_begin()) return $this->respondFailed('begin_failed');

		$ArrUpdate = [
			'nm_barang' => $post['nm_barang'],
			'spec' => $post['spec'],
			'qty' => $post['qty'],
			'satuan' => $post['satuan'],
			'coa' => !empty($post['coa']) ? $post['coa'] : NULL,
			'harga' => $post['harga'],
			'keterangan' => $post['keterangan']
		];
		$this->db->update('rutin_non_planning_detail', $ArrUpdate, ['id' => $item->id]);
		$this->db->update('rutin_non_planning_header', $this->approvalReset() + [
			'updated_by' => $this->auth->user_id(),
			'updated_date' => date('Y-m-d H:i:s')
		], ['no_pengajuan' => $header->no_pengajuan]);

		$valid = $this->finishWrite();
		if ($valid) history('Edit item pengajuan budget non rutin ' . $header->no_pengajuan);

		echo json_encode([
			'status' => $valid
		]);
	}

	public function close_pr_modal()
	{
		$this->audited(__FUNCTION__, 'Membuka form close PR Departemen', null, 'runClosePrModal');
	}

	private function runClosePrModal()
	{
		$no_pengajuan = $this->input->post('no_pengajuan');

		$header = $this->findHeader($no_pengajuan);
		$error = $this->closeError($header);
		if ($error !== '') {
			$this->completeAudit('Membuka form close PR Departemen ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
			echo '<div class="alert alert-danger">' . html_escape($error) . '</div>';
			return;
		}

		$this->auditId($header->no_pengajuan);
		$this->template->set('no_pr', $header->no_pr);
		$this->template->set('no_pengajuan', $header->no_pengajuan);
		$this->template->render('close_pr_modal');
	}

	public function close_pr()
	{
		$this->audited(__FUNCTION__, 'Close PR Departemen', null, 'runClosePr');
	}

	private function runClosePr()
	{
		$no_pengajuan = $this->input->post('no_pengajuan');
		$close_pr_reason = $this->input->post('close_pr_reason');

		$header = $this->findHeader($no_pengajuan);
		$error = $this->closeError($header);
		if ($error !== '') {
			$this->respondDenied($error);
			return;
		}

		$this->auditId($header->no_pengajuan);
		if (!$this->db->trans_begin()) return $this->respondFailed('begin_failed');

		$this->db->update('rutin_non_planning_header', ['close_pr' => 1, 'close_pr_desc' => $close_pr_reason], ['no_pengajuan' => $header->no_pengajuan]);

		$valid = $this->finishWrite();
		if ($valid) history('Close PR non rutin ' . $header->no_pengajuan);

		echo json_encode([
			'status' => $valid
		]);
	}

	public function app_pr_dept_finance()
	{
		$this->audited(__FUNCTION__, 'Membuka approval Finance PR Departemen', $this->viewPermission4, 'runApprovalFinance');
	}

	private function runApprovalFinance()
	{
		$data_Group			= $this->db->get('groups')->result();
		$tanda				= $this->uri->segment(2);
		$data = array(
			'title'			=> 'Approval PR Departemen by Finance',
			'action'		=> 'index',
			'row_group'		=> $data_Group,
			'tanda'			=> $tanda
		);
		$this->template->set($data);
		$this->template->render('approval_by_finance');
	}

	public function get_data_non_rutin()
	{
		$this->audited(__FUNCTION__, 'Data daftar PR Departemen', $this->viewPermission, 'runDataList');
	}

	private function runDataList()
	{
		$draw = $this->input->get('draw', true);
		$length = $this->input->get('length', true);
		$start = $this->input->get('start', true);
		$search = $this->input->get('search', true);
		$order = $this->input->get('order', true);
		$columns = $this->input->get('columns', true);

		$this->non_rutin_model->get_data_non_rutin($draw, $length, $start, $search, $order, $columns);
	}
}
