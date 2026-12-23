<?php if (!defined('BASEPATH')) {
	exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/Asset_details.php';
require_once dirname(__DIR__) . '/Asset_journal.php';

class Asset extends Admin_Controller
{

	protected $viewPermission = 'Assets.View';
	protected $addPermission = 'Assets.Add';
	protected $managePermission = 'Assets.Manage';
	protected $deletePermission = 'Assets.Delete';

	protected $hris;

	public function __construct()
	{
		parent::__construct();

		// $this->load->library(array('Mpdf'));
		$this->load->model(array(
			'Asset/Asset_model'
		));

		date_default_timezone_set('Asia/Bangkok');
		$this->template->page_icon('fa fa-table');

	}

	private function hris()
	{
		if (!$this->hris) $this->hris = $this->load->database('hris', true);
		return $this->hris;
	}

	public function index()
	{
		$this->auth->restrict($this->viewPermission);
		$this->template->title('List Assets');
		$dataArr = array(
			'period' => $this->Asset_model->reportPeriod($this->input->get('period')),
			'filters' => $this->Asset_model->reportFilters(),
			'import_ready' => has_permission($this->addPermission) && $this->assetImportReady(),
			'import_nonce' => has_permission($this->addPermission) ? $this->assetImportNonce() : ''
		);
		history("View index asset");
		$this->template->render('index', $dataArr);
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

	private function assetCompanies($label = 'nm_company')
	{
		$consultant = $this->load->database('consultant', true);
		$query = $consultant->select($label === 'name' ? 'id, nm_company AS name' : 'id, nm_company')
			->order_by('nm_company')
			->get('kons_tr_company');
		if (!$query) {
			show_error('Daftar perusahaan dari database consultant tidak dapat dimuat.');
		}
		return $query->result_array();
	}

	private function assetImportMasters()
	{
		require_once APPPATH . 'libraries/Asset_import.php';
		$categories = $this->db->select('id, nm_category AS name')->where('status', 'Y')->where('deleted', 'N')->order_by('nm_category')->get('asset_category')->result_array();
		$companies = $this->assetCompanies('name');
		$departments = $this->hris()->select('a.id, a.name AS department, b.name AS company')->from('departments a')->join('companies b', 'b.id=a.company_id', 'left')->order_by('a.name')->get()->result_array();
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

	public function download_import_template()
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
			$this->assetImportResponse(['status' => 0, 'pesan' => $e instanceof Asset_import_failure ? $e->getMessage() : 'Format Excel gagal dibuat. Hubungi administrator.']);
		} finally { if ($path && is_file($path)) { unlink($path); } }
	}

	public function preview_import()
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
			return $this->assetImportResponse(['status' => $token ? 1 : 0, 'pesan' => $token ? 'Semua baris valid. Periksa preview sebelum menyimpan.' : 'Perbaiki kesalahan di Excel, lalu upload ulang.', 'token' => $token, 'ringkasan' => $validated['summary'], 'preview' => $validated['rows'], 'kesalahan' => $validated['errors']]);
		} catch (Throwable $e) {
			log_message('error', 'Asset import preview: ' . $e->getMessage());
			return $this->assetImportResponse(['status' => 0, 'pesan' => $e instanceof Asset_import_failure ? $e->getMessage() : 'File tidak dapat dibaca. Gunakan format resmi atau hubungi administrator.', 'token' => null, 'kesalahan' => $e instanceof Asset_import_failure ? $e->errors : []]);
		}
	}

	public function save_import()
	{
		require_once APPPATH . 'libraries/Asset_import_store.php';
		try {
			$session = $this->assetImportRequest('POST');
			$result = $this->assetImportStore()->save((string)$this->input->post('token'), $session['username'], $session['kdcab'], function () { return $this->assetImportMasters(); });
			return $this->assetImportResponse($result);
		} catch (Throwable $e) {
			log_message('error', 'Asset import save: ' . $e->getMessage());
			return $this->assetImportResponse(['status' => 0, 'pesan' => $e instanceof Asset_import_failure ? $e->getMessage() : 'Batch gagal disimpan dan dibatalkan seluruhnya. Coba lagi atau hubungi administrator bila ada konflik nomor.', 'kesalahan' => $e instanceof Asset_import_failure ? $e->errors : []]);
		}
	}

	public function type()
	{
		// $this->auth->restrict($this->viewPermission);
		$this->template->title('List Category Assets');
		history("View index catgegory asset");
		$this->template->render('category');
	}

	public function data_side()
	{
		$this->Asset_model->getDataJSON();
	}

	public function data_side_category()
	{
		$this->Asset_model->get_json_category();
	}

	public function create()
	{
		$this->auth->restrict($this->addPermission);
		$this->assetForm([]);
	}

	public function update($id = null)
	{
		$this->auth->restrict($this->managePermission);
		$asset = $this->db->get_where('asset', ['id'=>(int)$id, 'deleted'=>'N'])->row_array();
		if (!$asset) return show_404();
		$this->assetForm($asset);
	}

	private function assetForm($asset)
	{
		$this->hris()->select('a.id, a.name as nm_dept, b.name as nm_comp');
		$this->hris()->from('departments a');
		$this->hris()->join('companies b', 'b.id = a.company_id', 'left');
		$get_dept = $this->hris()->get()->result_array();

		$data = [
			'asset' => $asset, 'companies' => $this->assetCompanies(), 'departments' => $get_dept,
			'categories' => $this->Asset_model->getList('asset_category'),
			'period' => $this->Asset_model->reportPeriod($this->input->get('period')),
			'hasPlan' => $this->db->field_exists('rencana_operasional', 'asset')
		];

		$data['posted'] = $asset ? $this->db->query("SELECT COUNT(*) AS months, COALESCE(SUM(g.nilai_susut),0) AS amount
			FROM asset_generate g JOIN asset a ON a.kd_asset=g.kd_asset WHERE a.id=? AND g.flag IN ('Y','L')",
			[$asset['id']])->row_array() : [];
		$this->template->title($asset ? 'Edit Aset' : 'Tambah Aset');
		$this->template->render('asset_form', $data);
	}

	private function localJournal($period)
	{
		$this->db->initialize();
		return new Asset_journal($this->db->conn_id, $this->session->userdata('app_session')['kdcab'], $period);
	}

	public function modal_jurnal()
	{
		$this->auth->restrict($this->managePermission);
		$period = $this->input->get('period') ?: date('Y-m');
		$rows = $this->localJournal($period)->preview();
		$nonce = bin2hex(random_bytes(24));
		$this->session->set_userdata('asset_journal_preview', compact('period','rows','nonce'));
		$this->load->view('modal_jurnal', compact('period','rows','nonce'));
	}

	public function modal_view()
	{
		$this->auth->restrict($this->viewPermission);
		$id = (int)$this->uri->segment(3);
		$period = $this->Asset_model->reportPeriod($this->input->get('period'));
		$report = $this->Asset_model->reportDetail($id, $period);
		if (!$report) return show_404();
		$asset = $this->db->get_where('asset', ['id'=>$id])->row_array();
		$history = $this->db->order_by('tahun, bulan')->get_where('asset_generate', ['kd_asset'=>$asset['kd_asset']])->result_array();
		$this->load->view('modal_view', [
			'asset'=>$asset, 'report'=>$report, 'period'=>$period, 'schedule'=>$history,
			'historyOnly'=>$this->input->get('history') === '1',
			'department'=>$report['dept'] ?: ($asset['lokasi_asset'] ?: '-'),
			'list_company'=>$this->assetCompanies()
		]);
	}

	private function formDetails($data)
	{
		$details = Asset_details::parse($data);
		if (isset($data['rencana_operasional'])) {
			if (!$this->db->field_exists('rencana_operasional', 'asset')) {
				throw new InvalidArgumentException('Migrasi rencana operasional belum diterapkan.');
			}
			$details['rencana_operasional'] = Asset_details::operationalPlan($data['rencana_operasional']);
		}
		return $details;
	}

	public function InsertJurnal()
	{
		$this->saved_jurnal();
	}

	public function saved_jurnal()
	{
		$this->auth->restrict($this->managePermission);
		try {
			$preview = $this->session->userdata('asset_journal_preview');
			if ($this->input->method(true) !== 'POST' || !$preview ||
				!hash_equals($preview['nonce'], (string)$this->input->post('journal_nonce'))) {
				throw new InvalidArgumentException('Buka kembali pratinjau jurnal.');
			}
			$this->localJournal($preview['period'])->post($this->session->userdata('app_session')['username'],
				(array)$this->input->post('accounts'), $preview['rows']);
			$this->session->unset_userdata('asset_journal_preview');
			echo json_encode(['status'=>1, 'pesan'=>'Jurnal penyusutan lokal berhasil disimpan.']);
		} catch (Throwable $e) {
			log_message('error', 'Asset journal: ' . $e->getMessage());
			echo json_encode(['status'=>0, 'pesan'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'Jurnal gagal disimpan. Periksa periode dan nomor jurnal.']);
		}
	}

	public function saved()
	{

		$this->auth->restrict($this->addPermission);
		$data			= $this->input->post();
		try {
			$details = $this->formDetails($data);
			$cost = str_replace(',', '', $data['nilai_asset']);
			if (!ctype_digit($cost) || !filter_var($data['qty'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>99]])) {
				throw new InvalidArgumentException('Isi nilai rupiah utuh dan Qty 1 sampai 99.');
			}
			$plan = Asset_depreciation::plan($cost, $details['disposal_persen'] ?? 0, $data['depresiasi']);
		} catch (InvalidArgumentException $e) {
			echo json_encode(['status' => 2, 'pesan' => $e->getMessage()]);
			return;
		}

		$session 		= $this->session->userdata('app_session');
		$nmCategory		= $this->Asset_model->getWhere('asset_category', 'id', $data['category']);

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

		$prefix = "AST-" . $session['kdcab'] . $Ym . "-" . $KdCategory . "-";
		$restQuery = $this->db->query("SELECT MAX(kd_asset) AS maxP FROM asset WHERE kd_asset LIKE ?", [$prefix . '%'])->result_array();
		$sequence = (int)substr((string)$restQuery[0]['maxP'], -5, 3) + 1;
		if ($sequence > 999) {
			echo json_encode(['status'=>2, 'pesan'=>'Nomor aset bulan dan kategori ini sudah penuh.']);
			return;
		}
		$kode_assets = $prefix . sprintf('%03d', $sequence);

		$detailDataDash	= array();
		// echo $kode_assets; exit;

		$lopp 	= 0;
		$start = new DateTimeImmutable(substr($tgl_oleh, 0, 7) . '-01');
		for ($no = 1; $no <= $data['qty']; $no++) {
			$Nomor	= sprintf('%02s', $no);
			$lopp++;
			$detailData[$lopp] = $details;
			$detailData[$lopp]['kd_asset'] 		= $kode_assets . $Nomor;
			$detailData[$lopp]['nm_asset'] 		= $data['nm_asset'];
			$detailData[$lopp]['tgl_perolehan'] = $tgl_oleh;
			$detailData[$lopp]['category'] 		= $data['category'];
			$detailData[$lopp]['nm_category'] 	= strtoupper($nmCategory[0]['nm_category']);
			$detailData[$lopp]['nilai_asset'] 	= str_replace(',', '', $data['nilai_asset']);
			$detailData[$lopp]['qty'] 			= $data['qty'];
			$detailData[$lopp]['asset_ke'] 		= $no;
			$detailData[$lopp]['depresiasi'] 	= $data['depresiasi'];
			$detailData[$lopp]['value'] 		= $plan['monthly'];
			$detailData[$lopp]['kdcab'] 		= $session['kdcab'];
			$detailData[$lopp]['lokasi_asset'] 	= $data['lokasi_asset'];
			$detailData[$lopp]['cost_center'] 	= '';
			$detailData[$lopp]['id_company'] 	= $data['company_asset'];
			$detailData[$lopp]['created_by'] 	= $this->session->userdata['app_session']['username'];
			$detailData[$lopp]['created_date'] 	= date('Y-m-d h:i:s');

			foreach ($plan['amounts'] as $index => $amount) {
				$date = $start->modify("+$index months");
				$detailDataDash[] = [
					'kd_asset'=>$kode_assets . $Nomor, 'nm_asset'=>$data['nm_asset'],
					'category'=>$category, 'nm_category'=>strtoupper($nmCategory[0]['nm_category']),
					'bulan'=>$date->format('m'), 'tahun'=>$date->format('Y'),
					'nilai_susut'=>$amount, 'kdcab'=>$session['kdcab']
				];
			}
		}

		// print_r($detailData);
		// print_r($detailDataDash);
		// exit;

		$this->db->trans_start();
		$this->db->insert_batch('asset', $detailData);
		$this->db->insert_batch('asset_generate', $detailDataDash);
		$this->db->trans_complete();

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$Arr_Data	= array(
				'pesan'		=> 'Asset gagal disimpan ...',
				'status'	=> 0
			);
		} else {
			$this->db->trans_commit();
			$Arr_Data	= array(
				'pesan'		=> 'Asset berhasil disimpan. Thanks ...',
				'status'	=> 1
			);
			history("Insert asset " . $kode_assets);
		}

		echo json_encode($Arr_Data);
	}

	public function edit()
	{
		$this->auth->restrict($this->managePermission);
		$data = $this->input->post();
		$session = $this->session->userdata('app_session');
		if (!$this->db->trans_begin()) {
			echo json_encode(['status'=>0,'pesan'=>'Transaksi aset gagal dimulai.']);
			return;
		}
		try {
			$details = $this->formDetails($data);
			$group = $data['helpa'] === 'Y';
			$asset = $this->db->query("SELECT * FROM asset WHERE id=? AND deleted='N' FOR UPDATE", [$data['id']])->row_array();
			if (!$asset) throw new InvalidArgumentException('Aset tidak ditemukan.');
			$units = [$asset];
			$changes = $details + [
				'lokasi_asset' => $data['lokasi_asset'], 'id_company' => $data['company_asset'],
				'modified_by' => $session['username'], 'modified_date' => date('Y-m-d H:i:s')
			];
			if ($group) {
				$units = $this->db->query("SELECT * FROM asset WHERE LEFT(kd_asset, CHAR_LENGTH(kd_asset)-2)=? AND deleted='N' ORDER BY asset_ke FOR UPDATE",
					[substr($asset['kd_asset'], 0, -2)])->result_array();
				$category = $this->Asset_model->getWhere('asset_category', 'id', $data['category']);
				$cost = str_replace(',', '', $data['nilai_asset']);
				$qty = filter_var($data['qty'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>99]]);
				if (!$category || !ctype_digit($cost) || !$qty) {
					throw new InvalidArgumentException('Periksa kategori, nilai dan jumlah unit aset.');
				}
				$changes += [
					'nm_asset' => $data['nm_asset'], 'category' => $data['category'],
					'nm_category' => strtoupper($category[0]['nm_category']),
					'nilai_asset' => $cost, 'depresiasi' => $data['depresiasi'], 'qty' => $qty
				];
			}
			if ($group && count($units) !== $qty) {
				$units = $this->resizeGroup($units, $qty, $session['username']);
			}
			foreach ($units as $unit) {
				$update = $changes;
				$next = $changes + $unit;
				if ($group || $next['disposal_persen'] != $unit['disposal_persen']) {
					$update['value'] = $this->reschedule($unit, $next);
				}
				$this->db->where('id', $unit['id'])->update('asset', $update);
			}
			if (!$this->db->trans_status()) throw new RuntimeException('Penyimpanan gagal.');
			$this->db->trans_commit();
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			log_message('error', 'Asset edit: ' . $e->getMessage());
			echo json_encode(['status'=>2, 'pesan'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'Perubahan aset gagal disimpan.']);
			return;
		}
		history('Update asset');
		echo json_encode(['status'=>1, 'pesan'=>'Asset berhasil disimpan.']);
	}

	private function resizeGroup($units, $qty, $user)
	{
		$first = $units[0];
		$prefix = substr($first['kd_asset'], 0, -2);
		foreach ($units as $unit) {
			$locked = $this->db->query("SELECT kd_asset FROM asset_generate WHERE kd_asset=? AND flag IN ('Y','L') FOR UPDATE", [$unit['kd_asset']])->row_array();
			if ($locked) throw new InvalidArgumentException('Qty grup sudah dijurnal dan tidak dapat diubah.');
		}
		while (count($units) > $qty) {
			$removed = array_pop($units);
			$this->db->where('id', $removed['id'])->update('asset', [
				'deleted'=>'Y', 'deleted_by'=>$user, 'deleted_date'=>date('Y-m-d H:i:s')
			]);
			$this->db->where('kd_asset', $removed['kd_asset'])->where('flag','N')->delete('asset_generate');
		}
		if (count($units) < $qty) {
			$last = $this->db->query("SELECT MAX(asset_ke) AS seq FROM asset WHERE LEFT(kd_asset, CHAR_LENGTH(kd_asset)-2)=?", [$prefix])->row_array();
			$sequence = (int)$last['seq'];
			while (count($units) < $qty) {
				if (++$sequence > 99) throw new InvalidArgumentException('Nomor unit grup sudah mencapai 99.');
				$new = $first;
				unset($new['id'], $new['modified_by'], $new['modified_date']);
				$new['kd_asset'] = $prefix . sprintf('%02d', $sequence);
				$new['asset_ke'] = $sequence;
				$new['created_by'] = $user;
				$new['created_date'] = date('Y-m-d H:i:s');
				$this->db->insert('asset', $new);
				$new['id'] = $this->db->insert_id();
				$units[] = $new;
			}
		}
		return $units;
	}

	private function reschedule($old, $asset)
	{
		$code = $old['kd_asset'];
		$rows = $this->db->query("SELECT * FROM asset_generate WHERE kd_asset=? ORDER BY tahun,bulan FOR UPDATE", [$code])->result_array();
		$locked = [];
		$posted = 0;
		$start = DateTimeImmutable::createFromFormat('!Y-m-d', substr($old['tgl_perolehan'], 0, 7) . '-01');
		if (!$start) throw new InvalidArgumentException('Tanggal perolehan tidak valid.');
		foreach ($rows as $row) {
			if ($row['flag'] === 'N') continue;
			$key = $row['tahun'] . $row['bulan'];
			if (isset($locked[$key])) throw new InvalidArgumentException('Periode jurnal ganda pada ' . $code);
			$locked[$key] = true;
			$posted += $row['nilai_susut'];
		}
		if ($locked && ($old['category'] != $asset['category'] || $old['nilai_asset'] != $asset['nilai_asset'])) {
			throw new InvalidArgumentException('Kategori dan nilai perolehan aset yang sudah dijurnal tidak dapat diubah.');
		}
		$plan = Asset_depreciation::plan($asset['nilai_asset'], $asset['disposal_persen'], $asset['depresiasi'], $posted, count($locked));
		$this->db->where('kd_asset', $code)->where('flag', 'N')->delete('asset_generate');
		$pending = [];
		foreach (range(0, $asset['depresiasi'] * 12 - 1) as $i) {
			$date = $start->modify("+$i months");
			if (isset($locked[$date->format('Ym')])) continue;
			if (!isset($plan['amounts'][count($pending)])) {
				throw new InvalidArgumentException('Ada jurnal di luar masa manfaat baru.');
			}
			$amount = $plan['amounts'][count($pending)];
			$pending[] = [
				'kd_asset'=>$code, 'nm_asset'=>$asset['nm_asset'], 'kdcab'=>$asset['kdcab'],
				'category'=>$asset['category'], 'nm_category'=>$asset['nm_category'],
				'tahun'=>$date->format('Y'), 'bulan'=>$date->format('m'), 'nilai_susut'=>$amount
			];
		}
		if ($pending) $this->db->insert_batch('asset_generate', $pending);
		return $plan['monthly'];
	}

	public function add_category()
	{
		if ($this->input->post()) {
			$Arr_Kembali	= array();
			$data			= $this->input->post();
			$dateTime		= date('Y-m-d H:i:s');

			//header
			$id 		    = $data['id'];
			$nm_category	= strtoupper($data['nm_category']);
			$status			= $data['status'];

			if (empty($id)) {
				$ArrHeader = array(
					'nm_category'   => $nm_category,
					'status' 		=> $status,
					'created_by' 	=> $this->session->userdata['app_session']['username'],
					'created_date' 	=> $dateTime
				);
				$TandaI = "Insert";
			}

			if (!empty($id)) {
				$ArrHeader = array(
					'nm_category'   => $nm_category,
					'status' 		=> $status,
					'updated_by' 	=> $this->session->userdata['app_session']['username'],
					'updated_date' 	=> $dateTime
				);
				$TandaI = "Update";
			}

			// print_r($ArrHeader);
			// exit;

			$this->db->trans_start();
			if (empty($id)) {
				$this->db->insert('asset_category', $ArrHeader);
			}
			if (!empty($id)) {
				$this->db->where('id', $id);
				$this->db->update('asset_category', $ArrHeader);
			}
			$this->db->trans_complete();


			if ($this->db->trans_status() === FALSE) {
				$this->db->trans_rollback();
				$Arr_Kembali	= array(
					'pesan'		=> $TandaI . ' data failed. Please try again later ...',
					'status'	=> 2
				);
			} else {
				$this->db->trans_commit();
				$Arr_Kembali	= array(
					'pesan'		=> $TandaI . ' data success. Thanks ...',
					'status'	=> 1
				);
				history($TandaI . ' Category Asset ' . $id . ' / ' . $nm_category);
			}

			echo json_encode($Arr_Kembali);
		} else {
			$controller			= ucfirst(strtolower($this->uri->segment(1)));
			// $Arr_Akses			= getAcccesmenu($controller);
			// if($Arr_Akses['create'] !='1'){
			// 	$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
			// 	redirect(site_url('users'));
			//       }

			$id = $this->uri->segment(3);
			$query = "SELECT * FROM asset_category WHERE id ='" . $id . "' LIMIT 1 ";
			$result = $this->db->query($query)->result();

			$data = array(
				'title'		=> 'Add Category Asset',
				'action'	=> 'add',
				'data'      => $result
			);
			$this->template->render('add_category', $data);
		}
	}

	public function hapus_category()
	{
		$id = $this->uri->segment(3);

		$ArrPlant		= array(
			'deleted' 		=> 'Y',
			'deleted_by' 	=> $this->session->userdata['app_session']['username'],
			'deleted_date' 	=> date('Y-m-d H:i:s')
		);


		$this->db->trans_start();
		$this->db->where('id', $id);
		$this->db->update('asset_category', $ArrPlant);
		$this->db->trans_complete();

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$Arr_Data	= array(
				'pesan'		=> 'Delete data failed. Please try again later ...',
				'status'	=> 0
			);
		} else {
			$this->db->trans_commit();
			$Arr_Data	= array(
				'pesan'		=> 'Delete data success. Thanks ...',
				'status'	=> 1
			);
			history('Delete Category Asset Data : ' . $id);
		}
		echo json_encode($Arr_Data);
	}
}
