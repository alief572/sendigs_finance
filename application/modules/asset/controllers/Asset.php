<?php if (!defined('BASEPATH')) {
	exit('No direct script access allowed');
}

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Asset extends Admin_Controller
{
  use Document_activity_hook;


	protected $viewPermission = 'Assets.View';
	protected $addPermission = 'Assets.Add';
	protected $managePermission = 'Assets.Manage';
	protected $deletePermission = 'Assets.Delete';

	protected $hris;
	protected $consultant;

	public function __construct()
	{
		parent::__construct();

		// $this->load->library(array('Mpdf'));
		$this->load->model(array(
			'Asset/Asset_model'
		));

		date_default_timezone_set('Asia/Bangkok');
		$this->template->page_icon('fa fa-table');

		$this->hris = $this->load->database('hris', true);
		$this->consultant = $this->load->database('consultant', true);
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

    /** Satu event per request; gagal bila ada alasan tercatat atau exception. */
    private function audited($method, $label, $run, $args = array(), $capture = true)
    {
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            if ($this->module_audit_recorder->begin('asset', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'file_count', 'reason', 'outcome'))) {
              $this->startActivity('asset', $method, function_exists('get_instance') && isset(get_instance()->uri) ? array(get_instance()->uri->segment(3)) : array());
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
        $this->completeAudit('Akses asset ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    private function isId($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/D', (string) $value) === 1;
    }

    private function rejectJson($message, $reason, $status = 0)
    {
        $this->auditReason = $reason;
        echo json_encode(array('pesan' => $message, 'status' => $status));
    }

    private function actor()
    {
        $session = $this->session->userdata('app_session');
        return $session['username'] ?? null;
    }

    private function amount($value)
    {
        if (!is_scalar($value)) return null;
        $value = str_replace(',', '', (string) $value);
        return (is_numeric($value) && $value >= 0) ? $value : null;
    }

    private function findCategory($id)
    {
        return $this->Asset_model->getWhere('asset_category', 'id', (int) $id);
    }

    /** Hasil import dari library: status 0 dicatat sebagai penolakan. */
    private function importOutcome(array $result)
    {
        if (empty($result['status'])) $this->auditReason = 'import_rejected';
        return $result;
    }

    /** $work mengembalikan null bila semua tulis berhasil, selain itu kode alasan. */
    private function transaction($work)
    {
        $this->db->trans_begin();
        try {
            $reason = $work();
            if ($reason === null && ($this->db->trans_status() === FALSE || $this->db->trans_commit() === false)) {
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
        $this->audited(__FUNCTION__, 'Membuka daftar asset', 'runIndex');
    }

    public function download_import_template()
    {
        $this->audited(__FUNCTION__, 'Mengunduh format import asset', 'runDownloadImportTemplate');
    }

    public function preview_import()
    {
        $this->audited(__FUNCTION__, 'Memeriksa file import asset', 'runPreviewImport');
    }

    public function save_import()
    {
        $this->audited(__FUNCTION__, 'Menyimpan import asset', 'runSaveImport');
    }

    public function type()
    {
        $this->audited(__FUNCTION__, 'Membuka kategori asset', 'runType');
    }

    public function data_side()
    {
        $this->audited(__FUNCTION__, 'Data daftar asset', 'runDataSide');
    }

    public function data_side_category()
    {
        $this->audited(__FUNCTION__, 'Data kategori asset', 'runDataSideCategory');
    }

    public function modal_edit()
    {
        $this->audited(__FUNCTION__, 'Membuka form edit asset', 'runModalEdit');
    }

    public function modal_jurnal()
    {
        $this->audited(__FUNCTION__, 'Membuka form jurnal asset', 'runModalJurnal');
    }

    public function modal_view()
    {
        $this->audited(__FUNCTION__, 'Membuka detail asset', 'runModalView');
    }

    public function modal()
    {
        $this->audited(__FUNCTION__, 'Membuka form asset baru', 'runModal');
    }

    public function InsertJurnal()
    {
        $this->audited(__FUNCTION__, 'Membuat jurnal asset', 'runInsertJurnal');
    }

    public function saved_jurnal()
    {
        $this->audited(__FUNCTION__, 'Menyimpan jurnal penyusutan asset', 'runSavedJurnal');
    }

    public function saved()
    {
        $this->audited(__FUNCTION__, 'Menyimpan asset baru', 'runSaved');
    }

    public function edit()
    {
        $this->audited(__FUNCTION__, 'Mengubah asset', 'runEdit');
    }

    public function add_category()
    {
        $this->audited(__FUNCTION__, 'Menyimpan kategori asset', 'runAddCategory');
    }

    public function hapus_category()
    {
        $this->audited(__FUNCTION__, 'Menghapus kategori asset', 'runHapusCategory');
    }

	private function assetImportStore()
	{
		require_once APPPATH . 'libraries/Asset_import_store.php';
		$this->db->initialize();
		return new Asset_import_store($this->db->conn_id);
	}

	private function assetImportReady()
	{
		try { return $this->assetImportStore()->ready(); }
		catch (Throwable $e) { log_message('error', 'Asset import schema check: ' . $e->getMessage()); return false; }
	}

	private function assetImportNonce()
	{
		$nonce = $this->session->userdata('asset_import_nonce');
		if (!$nonce) { $nonce = bin2hex(random_bytes(32)); $this->session->set_userdata('asset_import_nonce', $nonce); }
		return $nonce;
	}

	private function assetImportMasters()
	{
		require_once APPPATH . 'libraries/Asset_import.php';
		$categories = $this->db->select('id, nm_category AS name')->where('status', 'Y')->where('deleted', 'N')->order_by('nm_category')->get('asset_category')->result_array();
		$companies = $this->consultant->select('id, nm_company AS name')->order_by('nm_company')->get('kons_tr_company')->result_array();
		$departments = $this->hris->select('a.id, a.name AS department, b.name AS company')->from('departments a')->join('companies b', 'b.id=a.company_id', 'left')->order_by('a.name')->get()->result_array();
		$departmentLabels = [];
		foreach ($departments as $department) { $departmentLabels[] = ['id' => $department['id'], 'name' => $department['department'] . ' - ' . ($department['company'] ?: 'Tanpa company')]; }
		return (new Asset_import())->masters(['category' => $categories, 'company' => $companies, 'department' => $departmentLabels]);
	}

	private function assetImportResponse(array $data)
	{
		return $this->output->set_content_type('application/json')->set_output(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function assetImportRequest($method)
	{
		if (function_exists('has_permission') && !has_permission($this->addPermission)) {
			$this->auditReason = 'permission_denied';
			$this->completeAudit('Akses import asset ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
		}
		$this->auth->restrict($this->addPermission);
		if ($this->input->method(true) !== $method) { throw new Asset_import_failure('Metode request tidak sesuai.'); }
		$session = $this->session->userdata('app_session');
		if (empty($session['username']) || empty($session['kdcab']) || !preg_match('/^[A-Za-z0-9]{3}$/D', (string)$session['kdcab'])) { throw new Asset_import_failure('Session user/cabang tidak valid. Login ulang.'); }
		if ($method === 'POST') {
			$nonce = $this->session->userdata('asset_import_nonce');
			if (!$nonce || !hash_equals($nonce, (string)$this->input->post('nonce'))) { throw new Asset_import_failure('Session form tidak valid. Muat ulang halaman.'); }
		}
		if (!$this->assetImportReady()) { throw new Asset_import_failure('Import Excel belum tersedia. Hubungi administrator untuk mengaktifkan fitur.'); }
		return $session;
	}

	private function runDownloadImportTemplate()
	{
		require_once APPPATH . 'libraries/Asset_import_store.php';
		$path = null;
		try {
			$this->assetImportRequest('GET');
			require_once APPPATH . 'libraries/Asset_import_excel.php';
			$path = tempnam(sys_get_temp_dir(), 'asset_template_');
			if (!$path) { throw new RuntimeException('Tidak dapat membuat file sementara.'); }
			(new Asset_import_excel())->template($this->assetImportMasters(), $path);
			$this->output->set_content_type('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->set_header('Content-Disposition: attachment; filename="Format_Import_Asset.xlsx"')->set_header('Cache-Control: no-store')->set_output(file_get_contents($path));
		} catch (Throwable $e) {
			log_message('error', 'Asset template: ' . $e->getMessage());
			$this->auditReason = 'import_failed';
			$this->assetImportResponse(['status' => 0, 'pesan' => $e instanceof Asset_import_failure ? $e->getMessage() : 'Format Excel gagal dibuat. Hubungi administrator.']);
		} finally { if ($path && is_file($path)) { unlink($path); } }
	}

	private function runPreviewImport()
	{
		require_once APPPATH . 'libraries/Asset_import_store.php';
		try {
			$session = $this->assetImportRequest('POST');
			$file = isset($_FILES['file']) ? $_FILES['file'] : null;
			if (!$file || is_array($file['error']) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'xlsx' || $file['size'] > 5 * 1024 * 1024) { throw new Asset_import_failure('Upload file .xlsx maksimal 5 MB. Periksa batas upload server bila file gagal dikirim.'); }
			require_once APPPATH . 'libraries/Asset_import_excel.php';
			try { $raw = (new Asset_import_excel())->read($file['tmp_name']); }
			catch (Throwable $e) {
				$message = $e instanceof RuntimeException ? $e->getMessage() : 'Format XLSX tidak valid atau rusak. Download format resmi dan isi ulang.';
				throw new Asset_import_failure($message, [['baris' => 0, 'kolom' => 'File', 'pesan' => $message]]);
			}
			$validated = (new Asset_import())->validate($raw, $this->assetImportMasters());
			$token = $validated['errors'] ? null : $this->assetImportStore()->preview($validated, $session['username'], $session['kdcab']);
			if (!$token) $this->auditReason = 'import_rejected';
			return $this->assetImportResponse(['status' => $token ? 1 : 0, 'pesan' => $token ? 'Semua baris valid. Periksa preview sebelum menyimpan.' : 'Perbaiki kesalahan di Excel, lalu upload ulang.', 'token' => $token, 'ringkasan' => $validated['summary'], 'preview' => $validated['rows'], 'kesalahan' => $validated['errors']]);
		} catch (Throwable $e) {
			log_message('error', 'Asset import preview: ' . $e->getMessage());
			$this->auditReason = 'import_failed';
			return $this->assetImportResponse(['status' => 0, 'pesan' => $e instanceof Asset_import_failure ? $e->getMessage() : 'File tidak dapat dibaca. Gunakan format resmi atau hubungi administrator.', 'token' => null, 'kesalahan' => $e instanceof Asset_import_failure ? $e->errors : []]);
		}
	}

	private function runSaveImport()
	{
		require_once APPPATH . 'libraries/Asset_import_store.php';
		try {
			$session = $this->assetImportRequest('POST');
			$result = $this->assetImportStore()->save((string)$this->input->post('token'), $session['username'], $session['kdcab'], function () { return $this->assetImportMasters(); });
			return $this->assetImportResponse($this->importOutcome($result));
		} catch (Throwable $e) {
			log_message('error', 'Asset import save: ' . $e->getMessage());
			$this->auditReason = 'import_failed';
			return $this->assetImportResponse(['status' => 0, 'pesan' => $e instanceof Asset_import_failure ? $e->getMessage() : 'Batch gagal disimpan dan dibatalkan seluruhnya. Coba lagi atau hubungi administrator bila ada konflik nomor.', 'kesalahan' => $e instanceof Asset_import_failure ? $e->errors : []]);
		}
	}

	private function runInsertJurnal()
	{
		$this->requirePermission($this->managePermission);
		$this->auditData['action'] = 'journal';
		if ($this->input->method(true) !== 'POST') return $this->rejectJson('Metode request tidak sesuai.', 'method_not_allowed');
		$ArrJurnal_D = $this->Asset_model->getList('asset_jurnal');
		$ArrJurnal_K = $this->Asset_model->getList('asset_jurnal');
		if (!$ArrJurnal_D) return $this->rejectJson('Tidak ada data penyusutan.', 'no_data');
		$this->auditData['row_count'] = count($ArrJurnal_D);

		$ArrDebit = array();
		$ArrKredit = array();
		$ArrJavh = array();
		$Loop = 0;
		foreach ($ArrJurnal_D as $val => $valx) {
			$Loop++;

			if ($valx['category'] == 1) {
				$coaD 	= "6831-02-01";
				$ketD	= "BIAYA PENYUSUTAN KENDARAAN";
				$coaK 	= "1309-05-01";
				$ketK	= "AKUMULASI PENYUSUTAN KENDARAAN";
			}
			if ($valx['category'] == 2) {
				$coaD 	= "6831-06-01";
				$ketD	= "BIAYA PENYUSUTAN HARTA LAINNYA";
				$coaK 	= "1309-08-01";
				$ketK	= "AKUMULASI PENYUSUTAN HARTA LAINNYA";
			}
			if ($valx['category'] == 3) {
				$coaD 	= "6831-01-01";
				$ketD	= "BIAYA PENYUSUTAN BANGUNAN";
				$coaK 	= "1309-07-01";
				$ketK	= "AKUMULASI PENYUSUTAN BANGUNAN";
			}

			$ArrDebit[$Loop]['tipe'] 			= "JV";
			$ArrDebit[$Loop]['nomor'] 			= $this->Jurnal_model->get_Nomor_Jurnal_Memorial($valx['kdcab'], date('Y-m-d'));
			$ArrDebit[$Loop]['tanggal'] 		= date('Y-m-d');
			$ArrDebit[$Loop]['no_perkiraan'] 	= $coaD;
			$ArrDebit[$Loop]['keterangan'] 		= $ketD;
			$ArrDebit[$Loop]['no_reff'] 		= "";
			$ArrDebit[$Loop]['debet'] 			= $valx['sisa_nilai'];
			$ArrDebit[$Loop]['kredit'] 			= 0;

			$ArrKredit[$Loop]['tipe'] 			= "JV";
			$ArrKredit[$Loop]['nomor'] 			= $this->Jurnal_model->get_Nomor_Jurnal_Memorial($valx['kdcab'], date('Y-m-d'));
			$ArrKredit[$Loop]['tanggal'] 		= date('Y-m-d');
			$ArrKredit[$Loop]['no_perkiraan'] 	= $coaK;
			$ArrKredit[$Loop]['keterangan'] 	= $ketK;
			$ArrKredit[$Loop]['no_reff'] 		= "";
			$ArrKredit[$Loop]['debet'] 			= 0;
			$ArrKredit[$Loop]['kredit'] 		= $valx['sisa_nilai'];

			$ArrJavh[$Loop]['nomor'] 			= $this->Jurnal_model->get_Nomor_Jurnal_Memorial($valx['kdcab'], date('Y-m-d'));
			$ArrJavh[$Loop]['tgl'] 			= date('Y-m-d');
			$ArrJavh[$Loop]['jml'] 				= $valx['sisa_nilai'];
			$ArrJavh[$Loop]['kdcab'] 			= $valx['kdcab'];
			$ArrJavh[$Loop]['jenis'] 			= "V";
			$ArrJavh[$Loop]['keterangan'] 		= "PENYUSUTAN ASSET";
			$ArrJavh[$Loop]['bulan'] 			= ltrim(date('m'), 0);
			$ArrJavh[$Loop]['tahun'] 			= date('Y');
			$ArrJavh[$Loop]['user_id'] 			= "System";
			$ArrJavh[$Loop]['tgl_jvkoreksi'] 	= date('Y-m-d');

			$this->Jurnal_model->update_Nomor_Jurnal($valx['kdcab'], 'JM');
		}

		// echo "<pre>";
		// print_r($ArrDebit);
		// print_r($ArrKredit);
		// print_r($ArrJavh);
		// exit;

		$reason = $this->transaction(function () use ($ArrDebit, $ArrKredit, $ArrJavh) {
			return $this->db->insert_batch('jurnal', $ArrDebit) && $this->db->insert_batch('jurnal', $ArrKredit)
				&& $this->db->insert_batch('javh', $ArrJavh) ? null : 'write_failed';
		});
		$this->db->query("INSERT INTO asset_jurnal_log (tanggal, ket) VALUES (?, ?)", array(date('Y-m-d H:i:s'), $reason === null ? 'SUCCESS' : 'FAILED'));
		if ($reason !== null) return $this->rejectJson('Jurnal gagal disimpan ...', $reason);
		history('Insert jurnal asset');
		echo json_encode(array('pesan' => 'Jurnal berhasil disimpan.', 'status' => 1));
	}

	private function runSavedJurnal()
	{
		$this->requirePermission($this->managePermission);
		$this->auditData['action'] = 'journal';
		if ($this->input->method(true) !== 'POST') return $this->rejectJson('Metode request tidak sesuai.', 'method_not_allowed');
		$tgl = $this->input->post('tgl_jurnal');
		if (!empty($tgl) && (!is_string($tgl) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $tgl))) {
			return $this->rejectJson('Periode jurnal tidak valid.', 'invalid_input');
		}
		$session 		= $this->session->userdata('app_session');
		$ArrDel = $this->db->query("SELECT nomor FROM jurnal WHERE jenis_trans = 'asset jurnal' AND SUBSTRING_INDEX(tanggal, '-', 2) = '" . date('Y-m') . "' GROUP BY nomor ")->result_array();

		$dtListArray = array();
		foreach ($ArrDel as $val => $valx) {
			$dtListArray[$val] = $valx['nomor'];
		}

		$dtImplode	= "('" . implode("','", $dtListArray) . "')";

		$date_now	= date('Y-m-d');
		$bln		= ltrim(date('m'), 0);
		$thn		= date('Y');
		$bulanx		= date('m');

		if (!empty($this->input->post('tgl_jurnal'))) {
			$date_now	= $this->input->post('tgl_jurnal') . "-01";
			$DtExpl		= explode('-', $date_now);
			$bln		= ltrim($DtExpl[1], 0);
			$thn		= $DtExpl[0];
			$bulanx		= $DtExpl[1];
		}
		// print_r($dtImplode);
		// exit;

		$ArrJurnal_D = $this->Asset_model->getList('asset_jurnal');
		if (!$ArrJurnal_D) return $this->rejectJson('Tidak ada data penyusutan.', 'no_data');
		$this->auditData['row_count'] = count($ArrJurnal_D);
		$ArrDebit = array();
		$ArrKredit = array();
		$ArrJavh = array();
		$Loop = 0;
		foreach ($ArrJurnal_D as $val => $valx) {
			$Loop++;

			if ($valx['category'] == 1) {
				$coaD 	= "6831-02-01";
				$ketD	= "BIAYA PENYUSUTAN KENDARAAN";
				$coaK 	= "1309-05-01";
				$ketK	= "AKUMULASI PENYUSUTAN KENDARAAN";
			}
			if ($valx['category'] == 2) {
				$coaD 	= "6831-06-01";
				$ketD	= "BIAYA PENYUSUTAN HARTA LAINNYA";
				$coaK 	= "1309-08-01";
				$ketK	= "AKUMULASI PENYUSUTAN HARTA LAINNYA";
			}
			if ($valx['category'] == 3) {
				$coaD 	= "6831-01-01";
				$ketD	= "BIAYA PENYUSUTAN BANGUNAN";
				$coaK 	= "1309-07-01";
				$ketK	= "AKUMULASI PENYUSUTAN BANGUNAN";
			}

			$ArrDebit[$Loop]['tipe'] 			= "JV";
			$ArrDebit[$Loop]['nomor'] 			= $this->Jurnal_model->get_Nomor_Jurnal_Memorial($valx['kdcab'], date('Y-m-d'));
			$ArrDebit[$Loop]['tanggal'] 		= $date_now;
			$ArrDebit[$Loop]['no_perkiraan'] 	= $coaD;
			$ArrDebit[$Loop]['keterangan'] 		= $ketD;
			$ArrDebit[$Loop]['no_reff'] 		= $this->Jurnal_model->get_Nomor_Jurnal_Memorial($valx['kdcab'], date('Y-m-d'));
			$ArrDebit[$Loop]['debet'] 			= $valx['sisa_nilai'];
			$ArrDebit[$Loop]['kredit'] 			= 0;
			$ArrDebit[$Loop]['jenis_trans'] 	= 'asset jurnal';

			$ArrKredit[$Loop]['tipe'] 			= "JV";
			$ArrKredit[$Loop]['nomor'] 			= $this->Jurnal_model->get_Nomor_Jurnal_Memorial($valx['kdcab'], date('Y-m-d'));
			$ArrKredit[$Loop]['tanggal'] 		= $date_now;
			$ArrKredit[$Loop]['no_perkiraan'] 	= $coaK;
			$ArrKredit[$Loop]['keterangan'] 	= $ketK;
			$ArrKredit[$Loop]['no_reff'] 		= $this->Jurnal_model->get_Nomor_Jurnal_Memorial($valx['kdcab'], date('Y-m-d'));
			$ArrKredit[$Loop]['debet'] 			= 0;
			$ArrKredit[$Loop]['kredit'] 		= $valx['sisa_nilai'];
			$ArrKredit[$Loop]['jenis_trans'] 	= 'asset jurnal';

			$ArrJavh[$Loop]['nomor'] 			= $this->Jurnal_model->get_Nomor_Jurnal_Memorial($valx['kdcab'], date('Y-m-d'));
			$ArrJavh[$Loop]['tgl'] 				= $date_now;
			$ArrJavh[$Loop]['jml'] 				= $valx['sisa_nilai'];
			$ArrJavh[$Loop]['kdcab'] 			= $valx['kdcab'];
			$ArrJavh[$Loop]['jenis'] 			= "V";
			$ArrJavh[$Loop]['keterangan'] 		= "PENYUSUTAN ASSET";
			$ArrJavh[$Loop]['bulan'] 			= $bln;
			$ArrJavh[$Loop]['tahun'] 			= $thn;
			$ArrJavh[$Loop]['user_id'] 			= "System";
			$ArrJavh[$Loop]['tgl_jvkoreksi'] 	= $date_now;

			$this->Jurnal_model->update_Nomor_Jurnal($valx['kdcab'], 'JM');
		}

		// echo "<pre>";
		// print_r($ArrDebit);
		// print_r($ArrKredit);
		// print_r($ArrJavh);
		// exit;

		$reason = $this->transaction(function () use ($dtImplode, $ArrDebit, $ArrKredit, $ArrJavh, $bulanx, $thn) {
			$ok = $this->db->query("DELETE FROM jurnal WHERE nomor IN " . $dtImplode . " ")
				&& $this->db->query("DELETE FROM javh WHERE nomor IN " . $dtImplode . " ")
				&& $this->db->insert_batch('jurnal', $ArrDebit)
				&& $this->db->insert_batch('jurnal', $ArrKredit)
				&& $this->db->insert_batch('javh', $ArrJavh)
				&& $this->db->query("UPDATE asset_generate SET flag='Y' WHERE bulan=? AND tahun=?", array($bulanx, $thn));
			return $ok ? null : 'write_failed';
		});
		$this->db->query("INSERT INTO asset_jurnal_log (tanggal, ket, jurnal_by, bulan, tahun, kdcab) VALUES (?, ?, ?, ?, ?, ?)",
			array(date('Y-m-d H:i:s'), $reason === null ? 'SUCCESS' : 'FAILED', $this->actor(), $bulanx, $thn, $session['kdcab'] ?? null));
		if ($reason !== null) return $this->rejectJson('Asset gagal disimpan ...', $reason);

		history('Simpan jurnal penyusutan asset ' . $thn . '-' . $bulanx);
		echo json_encode(array('pesan' => 'Asset berhasil disimpan. Terimakasih ...', 'status' => 1));
	}

	private function runSaved()
	{
		$this->requirePermission($this->addPermission);
		$this->auditData['action'] = 'insert';

		$Arr_Kembali	= array();
		$data			= $this->input->post();

		$session 		= $this->session->userdata('app_session');
		if (!$this->validAsset($data, true)) return $this->rejectJson('Data asset tidak valid.', 'invalid_input');
		$nmCategory		= $this->findCategory($data['category']);
		if (!$nmCategory) return $this->rejectJson('Kategori tidak ditemukan.', 'not_found');

		$category		= $data['category'];
		$KdCategory		= sprintf('%02s', $category);
		$Ym				= date('Ym');
		$tgl_oleh		= date('Y-m-d');

		if (!empty($data['tanggal'])) {
			$tgl_oleh		= date('Y-m-d', strtotime($data['tanggal']));
			$Year			= substr($tgl_oleh, 0, 4);
			$Month			= substr($tgl_oleh, 5, 2);
			$Ym				= $Year . $Month;
		}

		$qQuery			= "SELECT max(kd_asset) as maxP FROM asset WHERE category='" . $category . "' AND kd_asset LIKE 'AST-" . $session['kdcab'] . $Ym . "-" . $KdCategory . "-%' ";
		$restQuery		= $this->db->query($qQuery)->result_array();

		// AST-1011908-02-0001
		$category		= $data['category'];

		$KdCategory		= sprintf('%02s', $category);
		$angkaUrut2		= $restQuery[0]['maxP'];
		$urutan2		= (int)substr($angkaUrut2, 17, 3);
		$urutan2++;
		$urut2			= sprintf('%03s', $urutan2);

		$kode_assets	= "AST-" . $session['kdcab'] . $Ym . "-" . $KdCategory . "-" . $urut2;

		$detailDataDash	= array();
		// echo $kode_assets; exit;

		$lopp 	= 0;
		$lopp2 	= 0;
		for ($no = 1; $no <= $data['qty']; $no++) {
			$Nomor	= sprintf('%02s', $no);
			$lopp++;
			$detailData[$lopp]['kd_asset'] 		= $kode_assets . $Nomor;
			$detailData[$lopp]['nm_asset'] 		= $data['nm_asset'];
			$detailData[$lopp]['tgl_perolehan'] = $tgl_oleh;
			$detailData[$lopp]['category'] 		= $data['category'];
			$detailData[$lopp]['nm_category'] 	= strtoupper($nmCategory[0]['nm_category']);
			$detailData[$lopp]['nilai_asset'] 	= str_replace(',', '', $data['nilai_asset']);
			$detailData[$lopp]['qty'] 			= $data['qty'];
			$detailData[$lopp]['asset_ke'] 		= $no;
			$detailData[$lopp]['depresiasi'] 	= $data['depresiasi'];
			$detailData[$lopp]['value'] 		= str_replace(',', '', $data['value']);
			$detailData[$lopp]['kdcab'] 		= $session['kdcab'];
			$detailData[$lopp]['lokasi_asset'] 	= $data['lokasi_asset'];
			$detailData[$lopp]['cost_center'] 	= '';
			$detailData[$lopp]['id_company'] 	= $data['company_asset'];
			$detailData[$lopp]['created_by'] 	= $this->session->userdata['app_session']['username'];
			$detailData[$lopp]['created_date'] 	= date('Y-m-d h:i:s');

			$jmlx   	= $data['depresiasi'] * 12;
			$date_now 	= date('Y-m-d');

			if (!empty($data['tanggal'])) {
				$date_now 	= date('Y-m-d', strtotime($data['tanggal']));
			}

			for ($x = 1; $x <= $jmlx; $x++) {
				$lopp2 += $x;

				//bulan depat mulai menyusut
				// $Tanggal 	= date('Y-m', mktime(0,0,0,substr($date_now,5,2)+ $x,1,substr($date_now,0,4)));
				//bulan sekarang langsung disusutkan
				$Tanggal 	= date('Y-m', mktime(0, 0, 0, substr($date_now, 5, 2) + $x, 0, substr($date_now, 0, 4)));

				$detailDataDash[$lopp2]['kd_asset'] 	= $kode_assets . $Nomor;
				$detailDataDash[$lopp2]['nm_asset'] 	= $data['nm_asset'];
				$detailDataDash[$lopp2]['category'] 	= $data['category'];
				$detailDataDash[$lopp2]['nm_category'] 	= strtoupper($nmCategory[0]['nm_category']);
				$detailDataDash[$lopp2]['bulan'] 		= substr($Tanggal, 5, 2);
				$detailDataDash[$lopp2]['tahun'] 		= substr($Tanggal, 0, 4);
				$detailDataDash[$lopp2]['nilai_susut'] 	= str_replace(',', '', $data['value']);
				$detailDataDash[$lopp2]['kdcab'] 		= $session['kdcab'];
			}
		}

		// print_r($detailData);
		// print_r($detailDataDash);
		// exit;

		$this->auditData['row_count'] = count($detailData);
		$this->auditData['kd_asset'] = array_column($detailData, 'kd_asset');
		$reason = $this->transaction(function () use ($detailData, $detailDataDash) {
			return $this->db->insert_batch('asset', $detailData) !== false && $this->db->insert_batch('asset_generate', $detailDataDash) !== false ? null : 'write_failed';
		});
		if ($reason !== null) return $this->rejectJson('Asset gagal disimpan ...', $reason);

		history("Insert asset " . $kode_assets);
		echo json_encode(array('pesan' => 'Asset berhasil disimpan. Thanks ...', 'status' => 1));
	}

	private function runEdit()
	{
		$this->requirePermission($this->managePermission);
		$this->auditData['action'] = 'update';
		$Arr_Kembali	= array();
		$data			= $this->input->post();
		$session 		= $this->session->userdata('app_session');

		$helpx			= $data['helpa'] ?? null;
		if ($helpx === 'Y') {
			$valid = $this->validAsset($data, false) && is_string($data['kd_asset'] ?? null) && preg_match('/^AST-[A-Za-z0-9\-]{14,40}$/D', $data['kd_asset']);
		} else {
			$valid = $helpx === 'N' && $this->isId($data['id'] ?? null) && is_string($data['lokasi_asset'] ?? null) && is_scalar($data['company_asset'] ?? null);
		}
		if (!$valid) return $this->rejectJson('Data asset tidak valid.', 'invalid_input');
		if ($helpx === 'N') {
			$this->auditData['id'] = (string) (int) $data['id'];
			if (!$this->Asset_model->getWhere('asset', 'id', (int) $data['id'])) return $this->rejectJson('Asset tidak ditemukan.', 'not_found');
		} elseif (!$this->findCategory($data['category'])) {
			return $this->rejectJson('Kategori tidak ditemukan.', 'not_found');
		}

		if ($helpx == 'Y') {
			$nmCategory		= $this->Asset_model->getWhere('asset_category', 'id', $data['category']);

			$category		= $data['category'];
			$kd_asset		= substr($data['kd_asset'], 0, 18);
			// echo $kd_asset."<br>";

			$KdCategory		= sprintf('%02s', $category);
			$Ym				= date('ym');

			$qQuery			= "SELECT max(kd_asset) as maxP FROM asset WHERE category='" . $category . "' AND kd_asset LIKE 'AST-" . $session['kdcab'] . $Ym . "-" . $KdCategory . "-%' ";
			$restQuery		= $this->db->query($qQuery)->result_array();

			$category		= $data['category'];

			$KdCategory		= sprintf('%02s', $category);
			$angkaUrut2		= $restQuery[0]['maxP'];
			$urutan2		= (int)substr($angkaUrut2, 15, 3);
			$urutan2++;
			$urut2			= sprintf('%03s', $urutan2);

			$kode_assets	= "AST-" . $session['kdcab'] . $Ym . "-" . $KdCategory . "-" . $urut2;

			// echo $kode_assets;

			$lopp = 0;
			for ($no = 1; $no <= $data['qty']; $no++) {
				$Nomor	= sprintf('%02s', $no);
				$lopp++;
				$detailData[$lopp]['kd_asset'] 		= $kode_assets . $Nomor;
				$detailData[$lopp]['nm_asset'] 		= $data['nm_asset'];
				$detailData[$lopp]['category'] 		= $data['category'];
				$detailData[$lopp]['nm_category'] 	= strtoupper($nmCategory[0]['nm_category']);
				$detailData[$lopp]['nilai_asset'] 	= str_replace(',', '', $data['nilai_asset']);
				$detailData[$lopp]['qty'] 			= $data['qty'];
				$detailData[$lopp]['asset_ke'] 		= $no;
				$detailData[$lopp]['depresiasi'] 	= $data['depresiasi'];
				$detailData[$lopp]['value'] 		= str_replace(',', '', $data['value']);
				$detailData[$lopp]['kdcab'] 		= $session['kdcab'];
				$detailData[$lopp]['lokasi_asset'] 	= $data['lokasi_asset'];
				$detailData[$lopp]['cost_center'] 	= '';
				$detailData[$lopp]['id_company'] 	= $data['company_asset'];
				$detailData[$lopp]['created_by'] 	= $this->session->userdata['app_session']['username'];
				$detailData[$lopp]['created_date'] 	= date('Y-m-d h:i:s');
			}

			$this->auditData['kd_asset'] = array_column($detailData, 'kd_asset');

			// print_r($detailData);

			$Data_Del	= array(
				'deleted' 		=> "Y",
				'deleted_by' 	=> $this->session->userdata['app_session']['username'],
				'deleted_date' 	=> date('Y-m-d h:i:s')
			);
		} elseif ($helpx == 'N') {
			$idx			= $data['id'];
			$lokasi_asset	= $data['lokasi_asset'];
			$company_asset	= $data['company_asset'];

			$Data_Update	= array(
				'lokasi_asset' 	=> $lokasi_asset,
				'id_company' 	=> $company_asset,
				'modified_by' 	=> $this->session->userdata['app_session']['username'],
				'modified_date' => date('Y-m-d h:i:s')
			);

			// print_r($Data_Update);
		}

		$reason = $this->transaction(function () use ($helpx, &$kd_asset, &$Data_Del, &$detailData, &$idx, &$Data_Update) {
			if ($helpx === 'Y') {
				$ok = $this->db->where('kd_asset LIKE ', $kd_asset . '%')->update('asset', $Data_Del) !== false
					&& $this->db->insert_batch('asset', $detailData) !== false;
			} else {
				$ok = $this->db->where('id', $idx)->update('asset', $Data_Update) !== false;
			}
			return $ok ? null : 'write_failed';
		});
		if ($reason !== null) return $this->rejectJson('Asset gagal disimpan ...', $reason);

		history("Update asset");
		echo json_encode(array('pesan' => 'Asset berhasil disimpan. Thanks ...', 'status' => 1));
	}

	private function validAsset(array $data, $isNew)
	{
		foreach (array('category', 'qty', 'depresiasi', 'company_asset') as $field) {
			if (!$this->isId($data[$field] ?? null)) return false;
		}
		if ((int) $data['qty'] < 1 || (int) $data['qty'] > 99 || (int) $data['depresiasi'] > 100) return false;
		if (!is_string($data['nm_asset'] ?? null) || trim($data['nm_asset']) === '' || !is_string($data['lokasi_asset'] ?? null)) return false;
		if ($this->amount($data['nilai_asset'] ?? null) === null || $this->amount($data['value'] ?? null) === null) return false;
		if (!$isNew) return true;
		$tanggal = $data['tanggal'] ?? '';
		return is_string($tanggal) && ($tanggal === '' || strtotime($tanggal) !== false);
	}

	private function runAddCategory()
	{
		if (!$this->input->post()) {
			$id = $this->uri->segment(3);
			$this->requirePermission(empty($id) ? $this->addPermission : $this->managePermission);
			if (!empty($id) && !$this->isId($id)) return $this->rejectJson('Data tidak valid.', 'invalid_input', 2);
			if (!empty($id)) $this->auditData['id'] = (string) (int) $id;
			$result = empty($id) ? array() : $this->db->query('SELECT * FROM asset_category WHERE id = ? LIMIT 1', array((int) $id))->result();
			$this->template->render('add_category', array('title' => 'Add Category Asset', 'action' => 'add', 'data' => $result));
			return;
		}

		$data = $this->input->post();
		$id = isset($data['id']) ? $data['id'] : '';
		$this->requirePermission($id === '' ? $this->addPermission : $this->managePermission);
		$this->auditData['action'] = $id === '' ? 'insert' : 'update';
		$name = $data['nm_category'] ?? null;
		$status = $data['status'] ?? null;
		if (($id !== '' && !$this->isId($id)) || !is_string($name) || trim($name) === '' || !is_string($status) || !preg_match('/^[A-Za-z0-9]{1,5}$/D', $status)) {
			return $this->rejectJson('Data tidak valid.', 'invalid_input', 2);
		}
		if ($id !== '') {
			$this->auditData['id'] = (string) (int) $id;
			if (!$this->findCategory($id)) return $this->rejectJson('Data tidak ditemukan.', 'not_found', 2);
		}

		$label = $id === '' ? 'Insert' : 'Update';
		$prefix = $id === '' ? 'created' : 'updated';
		$header = array('nm_category' => strtoupper($name), 'status' => $status, $prefix . '_by' => $this->actor(), $prefix . '_date' => date('Y-m-d H:i:s'));
		$reason = $this->transaction(function () use ($id, $header) {
			$ok = $id === '' ? $this->db->insert('asset_category', $header) : $this->db->where('id', (int) $id)->update('asset_category', $header);
			return $ok ? null : 'write_failed';
		});
		if ($reason !== null) return $this->rejectJson($label . ' data failed. Please try again later ...', $reason, 2);

		history($label . ' Category Asset ' . $id);
		echo json_encode(array('pesan' => $label . ' data success. Thanks ...', 'status' => 1));
	}

	private function runHapusCategory()
	{
		$this->requirePermission($this->deletePermission);
		$this->auditData['action'] = 'delete';
		if ($this->input->method(true) !== 'POST') return $this->rejectJson('Metode request tidak sesuai.', 'method_not_allowed');
		$id = $this->uri->segment(3);
		if (!$this->isId($id)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
		$this->auditData['id'] = (string) (int) $id;
		if (!$this->findCategory($id)) return $this->rejectJson('Data tidak ditemukan.', 'not_found');

		$data = array('deleted' => 'Y', 'deleted_by' => $this->actor(), 'deleted_date' => date('Y-m-d H:i:s'));
		$reason = $this->transaction(function () use ($id, $data) {
			return $this->db->where('id', (int) $id)->update('asset_category', $data) ? null : 'write_failed';
		});
		if ($reason !== null) return $this->rejectJson('Delete data failed. Please try again later ...', $reason);

		history('Delete Category Asset Data : ' . $id);
		echo json_encode(array('pesan' => 'Delete data success. Thanks ...', 'status' => 1));
	}

	private function runIndex()
	{
		$this->requirePermission($this->viewPermission);
		$this->template->title('List Assets');
		$cabang		= $this->db->query("SELECT * FROM cabang WHERE sts_aktif = 'aktif'")->result_array();
		$dataArr = array(
			'cabang' => $cabang,
			'kategori' => $this->Asset_model->getList('asset_category'),
			'import_ready' => has_permission($this->addPermission) && $this->assetImportReady(),
			'import_nonce' => has_permission($this->addPermission) ? $this->assetImportNonce() : ''
		);
		history("View index asset");
		$this->template->render('index', $dataArr);
	}

	private function runType()
	{
		$this->requirePermission($this->viewPermission);
		$this->template->title('List Category Assets');
		history("View index catgegory asset");
		$this->template->render('category');
	}

	private function runDataSide()
	{
		$this->requirePermission($this->viewPermission);
		$this->Asset_model->getDataJSON();
	}

	private function runDataSideCategory()
	{
		$this->requirePermission($this->viewPermission);
		$this->Asset_model->get_json_category();
	}

	private function companies()
	{
		$this->consultant->select('a.*');
		$this->consultant->from('kons_tr_company a');
		return $this->consultant->get()->result_array();
	}

	private function departments()
	{
		$this->hris->select('a.id, a.name as nm_dept, b.name as nm_comp');
		$this->hris->from('departments a');
		$this->hris->join('companies b', 'b.id = a.company_id', 'left');
		return $this->hris->get()->result_array();
	}

	/** View modal membaca baris asset dari segmen URL, jadi id diperiksa di sini. */
	private function assetFromUrl()
	{
		$id = $this->uri->segment(3);
		if (!$this->isId($id)) {
			$this->rejectJson('Data tidak valid.', 'invalid_input');
			return false;
		}
		$this->auditData['id'] = (string) (int) $id;
		if (!$this->Asset_model->getWhere('asset', 'id', (int) $id)) {
			$this->rejectJson('Data tidak ditemukan.', 'not_found');
			return false;
		}
		return true;
	}

	private function runModalEdit()
	{
		$this->requirePermission($this->managePermission);
		if (!$this->assetFromUrl()) return;
		$this->load->view('modal_edit', array('list_company' => $this->companies(), 'list_dept' => $this->departments()));
	}

	private function runModalJurnal()
	{
		$this->requirePermission($this->managePermission);
		$this->load->view('modal_jurnal');
	}

	private function runModalView()
	{
		$this->requirePermission($this->viewPermission);
		if (!$this->assetFromUrl()) return;
		$this->load->view('modal_view', array('list_company' => $this->companies()));
	}

	private function runModal()
	{
		$this->requirePermission($this->addPermission);
		$this->template->render('modal', array(
			'list_dept' => $this->departments(),
			'list_catg' => $this->Asset_model->getList('asset_category'),
			'list_comp' => $this->companies()
		));
	}
}
