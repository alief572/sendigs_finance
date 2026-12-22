<?php if (!defined('BASEPATH')) {
	exit('No direct script access allowed');
}

/**
 * Asset API — endpoint baca-saja atas register aset, untuk dikonsumsi ITAM.
 *
 * Mewarisi MX_Controller langsung, bukan Admin_Controller, karena pemanggilnya
 * aplikasi lain dan bukan orang: tidak ada session, tidak ada redirect ke
 * halaman login maupun 2FA. Izin diperiksa Asset_api_auth pada setiap
 * permintaan.
 *
 * Controller ini tidak pernah menulis ke database.
 */
class Asset_api extends MX_Controller
{
	/** Kolom yang dipaparkan. Sengaja ditulis eksplisit, bukan SELECT *. */
	private $assetFields = 'kd_asset, nm_asset, category, nm_category, tgl_perolehan,
		nilai_asset, depresiasi, qty, asset_ke, kdcab, lokasi_asset, cost_center,
		id_company, nm_company, merk, no_seri, rentang_ukur, resolusi, lokasi_fisik,
		operator_default, deskripsi_alat, keterangan, utilitas_per_hari, hari_per_tahun,
		disposal_persen';

	private $auth;
	private $presenter;

	public function __construct()
	{
		parent::__construct();

		$this->config->load('asset_api', true, true);
		$this->load->library(array('Asset_api_auth', 'Asset_api_presenter'));

		$this->auth      = $this->asset_api_auth;
		$this->presenter = $this->asset_api_presenter;
	}

	/** Ringkasan endpoint. Tidak memuat data maupun nilai konfigurasi. */
	public function index()
	{
		if (!$this->guard()) {
			return;
		}

		$this->respond(200, $this->presenter->success(array(
			'service'   => 'sendigs-asset-api',
			'endpoints' => array(
				'GET assets'              => 'daftar aset, parameter page dan per_page',
				'GET assets/{kd_asset}'   => 'satu aset',
				'GET depreciation/{kd_asset}' => 'penyusutan dan nilai buku, parameter period YYYY-MM',
				'GET disposals/{kd_asset}'    => 'status pelepasan, parameter period YYYY-MM',
				'GET categories'          => 'kategori aset untuk pemetaan',
			),
		)));
	}

	/**
	 * GET /asset_api/assets            daftar
	 * GET /asset_api/assets/{kd_asset} satu aset
	 */
	public function assets($kdAsset = null)
	{
		if (!$this->guard()) {
			return;
		}

		if ($kdAsset === null) {
			$kdAsset = $this->input->get('kd_asset', true);
		}

		if ($kdAsset !== null && $kdAsset !== '') {
			$this->showAsset((string) $kdAsset);

			return;
		}

		$paging = $this->presenter->paging(
			$this->input->get('page', true),
			$this->input->get('per_page', true),
			$this->setting('asset_api_default_per_page', 50),
			$this->setting('asset_api_max_per_page', 200)
		);

		$total = (int) $this->db
			->where('deleted', 'N')
			->count_all_results('asset');

		$rows = $this->db
			->select($this->assetFields, false)
			->where('deleted', 'N')
			->order_by('kd_asset', 'ASC')
			->limit($paging['per_page'], $paging['offset'])
			->get('asset')
			->result_array();

		$this->respond(200, $this->presenter->assets(
			$rows,
			$total,
			$paging['page'],
			$paging['per_page']
		));
	}

	/** GET /asset_api/categories */
	public function categories()
	{
		if (!$this->guard()) {
			return;
		}

		$rows = $this->db
			->select('id, nm_category, tipe', false)
			->where('status', 'Y')
			->where('deleted', 'N')
			->order_by('nm_category', 'ASC')
			->get('asset_category')
			->result_array();

		$this->respond(200, $this->presenter->categories($rows));
	}

	public function depreciation($kdAsset = null)
	{
		$this->financialResponse($kdAsset, 'depreciation');
	}

	public function disposals($kdAsset = null)
	{
		$this->financialResponse($kdAsset, 'disposals');
	}

	private function financialResponse($kdAsset, $resource)
	{
		if (!$this->guard()) {
			return;
		}
		$code = $kdAsset ?? $this->input->get('kd_asset', true);
		$period = $this->input->get('period', true) ?? date('Y-m');
		if (!is_string($code) || trim($code) === '' || !is_string($period)
			|| !preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $period)) {
			$this->respond(400, $this->presenter->error(400, 'Isi kd_asset dan gunakan format period YYYY-MM.'));
			return;
		}

		// Ambil satu snapshot, termasuk penanda pelepasan pada jadwal masa depan.
		$rows = $this->db->query("SELECT a.kd_asset, a.tgl_perolehan, a.nilai_asset, a.deleted_date,
			CONCAT(g.tahun, '-', LPAD(g.bulan, 2, '0')) AS periode, g.flag, g.nilai_susut
			FROM asset a LEFT JOIN asset_generate g ON g.kd_asset = a.kd_asset
			WHERE a.deleted = 'N' AND a.kd_asset = ?
			ORDER BY g.tahun, CAST(g.bulan AS UNSIGNED)", [trim($code)])->result_array();
		if (!$rows) {
			$this->respond(404, $this->presenter->error(404, 'Aset tidak ditemukan.'));
			return;
		}

		$data = $this->presenter->financialData($rows, $period, $resource);
		$this->respond(200, $this->presenter->success($data, ['count' => 1]));
	}

	private function showAsset($kdAsset)
	{
		$row = $this->db
			->select($this->assetFields, false)
			->where('kd_asset', $kdAsset)
			->where('deleted', 'N')
			->limit(1)
			->get('asset')
			->row_array();

		if (!$row) {
			$this->respond(404, $this->presenter->error(404, 'Aset tidak ditemukan.'));

			return;
		}

		$this->respond(200, $this->presenter->single($row));
	}

	/**
	 * Periksa izin. Mengembalikan TRUE bila boleh lanjut; bila tidak, jawaban
	 * error sudah disiapkan dan pemanggil cukup berhenti.
	 *
	 * Sengaja tidak memakai exit: itu melewati tahap flush output CodeIgniter,
	 * sehingga status terkirim tanpa badan JSON.
	 */
	private function guard()
	{
		$verdict = $this->auth->authorize($_SERVER, array(
			'token'         => $this->setting('asset_api_token', ''),
			'allowed_ip'    => $this->setting('asset_api_allowed_ip', array()),
			'require_https' => $this->setting('asset_api_require_https', true),
		));

		if (!empty($verdict['ok'])) {
			return true;
		}

		log_message('error', 'Asset API ditolak: ' . $verdict['reason']
			. ' dari ' . $this->input->ip_address());

		if ((int) $verdict['status'] === 401) {
			$this->output->set_header('WWW-Authenticate: Bearer');
		}

		$this->respond($verdict['status'], $this->presenter->error(
			$verdict['status'],
			$verdict['error']
		));

		return false;
	}


	/**
	 * Nilai konfigurasi asset_api. Pembacaannya didelegasikan ke library agar
	 * perilakunya teruji — termasuk kasus nilai FALSE yang disetel sengaja,
	 * yang tidak bisa dibedakan dari "tidak ada" oleh config->item().
	 */
	private function setting($key, $default)
	{
		return $this->auth->resolve($this->config->item('asset_api'), $key, $default);
	}

	private function respond($status, array $payload)
	{
		$this->output
			->set_status_header((int) $status)
			->set_content_type('application/json', 'utf-8')
			->set_header('Cache-Control: no-store')
			->set_header('X-Content-Type-Options: nosniff')
			->set_output(json_encode(
				$payload,
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
			));
	}
}
