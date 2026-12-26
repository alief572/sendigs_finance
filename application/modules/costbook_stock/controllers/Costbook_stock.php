<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Costbook_stock extends Admin_Controller
{
    use Document_activity_hook;


	//Permission

	protected $viewPermission   = "Costbook_Stock_Per_Item.View";
	protected $addPermission    = "Costbook_Stock_Per_Item.Add";
	protected $managePermission = "Costbook_Stock_Per_Item.Manage";
	protected $deletePermission = "Costbook_Stock_Per_Item.Delete";

	protected $viewPermission2   = "Costbook_Stock_Neraca_Gudang.View";
	protected $addPermission2    = "Costbook_Stock_Neraca_Gudang.Add";
	protected $managePermission2 = "Costbook_Stock_Neraca_Gudang.Manage";
	protected $deletePermission2 = "Costbook_Stock_Neraca_Gudang.Delete";

	public function __construct()
	{
		parent::__construct();
		$this->load->library(array('Mpdf', 'upload', 'Image_lib'));
		$this->load->model('Costbook_stock/Costbook_stock_model');
		$this->template->title('Costbook Stock Per Item');
		$this->template->page_icon('fa fa-building-o');
		date_default_timezone_set('Asia/Bangkok');
	}

	//============================================= AUDIT TRAIL =============================================

	private $auditReason = null;
	private $auditData = array();

	private function completeAudit($message, $status, $data = array())
	{
		if (isset($this->module_audit_recorder)) {
			$this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null)
                + $this->activityContext($status, $data + $this->auditData));
		}
	}

	/** Satu event per request; gagal bila ada alasan yang tercatat atau exception. Metadata hanya jumlah baris. */
	private function audited($method, $label, $run)
	{
		$this->auditReason = null;
		$this->auditData = array();
		if (isset($this->load)) $this->load->library('Module_audit_recorder');
		if (isset($this->module_audit_recorder)) {
			if ($this->module_audit_recorder->begin('costbook_stock', $method, array(), array('id', 'action', 'row_count', 'reason', 'outcome'))) {
			    $this->startActivity('costbook_stock', $method, array());
			}
		}
		ob_start();
		try {
			$this->$run();
		} catch (Throwable $e) {
			ob_end_clean();
			$this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
			throw $e;
		}
		echo ob_get_clean();
		if ($this->auditReason !== null) {
			$this->completeAudit($label . ' ditolak', 0, array('reason' => $this->auditReason, 'outcome' => 'rejected'));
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
		$this->completeAudit('Akses costbook stock ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
		$this->auth->restrict($permissions[0]);
	}

	private function rejectInput()
	{
		$this->completeAudit('Input costbook stock ditolak', 0, array('reason' => 'invalid_input', 'outcome' => 'rejected'));
		return show_error('Permintaan tidak valid.', 400);
	}

	private function isId($value)
	{
		return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/', (string) $value) === 1;
	}

	/** Kosong atau null berarti tanpa filter; selain itu harus tanggal Y-m-d yang valid. */
	private function isDay($value)
	{
		if ($value === null || $value === '') return true;
		if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) return false;
		return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
	}

	//============================================= ENDPOINT =============================================

	public function per_item()
	{
		$this->audited(__FUNCTION__, 'Membuka costbook stock per item', 'runPerItem');
	}

	public function neraca_gudang()
	{
		$this->audited(__FUNCTION__, 'Membuka costbook stock neraca gudang', 'runNeracaGudang');
	}

	public function change_warehouse()
	{
		$this->audited(__FUNCTION__, 'Memuat costbook per item', 'runChangeWarehouse');
	}

	public function view_per_item()
	{
		$this->audited(__FUNCTION__, 'Membuka detail costbook per item', 'runViewPerItem');
	}

	public function get_costbook_data()
	{
		$this->audited(__FUNCTION__, 'Memuat costbook neraca gudang', 'runGetCostbookData');
	}

	private function runPerItem()
	{
		$this->requireAny(array($this->viewPermission));

		$this->db->select('a.id, a.kd_gudang, a.nm_gudang');
		$this->db->from('warehouse a');
		$get_warehouse = $this->db->get()->result();

		$this->db->select('a.qty_stock, a.id_material, a.nm_material, b.id_stock as kode_produk, c.id AS id_gudang, c.nm_gudang');
		$this->db->from('warehouse_stock a');
		$this->db->join('accessories b', 'b.id = a.id_material');
		$this->db->join('warehouse c', 'c.id = a.id_gudang', 'left');
		$get_data = $this->db->get()->result();
		$this->auditData['row_count'] = count($get_data);

		$data = [
			'list_warehouse' => $get_warehouse,
			'list_data' => $get_data
		];

		$this->template->set('results', $data);
		$this->template->title('Costbook Stock Per Item');
		$this->template->render('per_item');
	}

	/** Sebelumnya memakai izin Per Item; izin Neraca Gudang kini juga diterima. */
	private function runNeracaGudang()
	{
		$this->requireAny(array($this->viewPermission2, $this->viewPermission));

		$get_warehouse = $this->db->select('a.id, a.nm_gudang')
		->from('warehouse a')
		->get()
		->result();

		$data = array('list_warehouse' => $get_warehouse);

		$this->template->set('results', $data);
		$this->template->title('Costbook Stock Neraca Gudang');
		$this->template->render('neraca_gudang');
	}

	private function runChangeWarehouse()
	{
		$this->requireAny(array($this->viewPermission));
		$warehouse = $this->input->post('warehouse');
		$tgl_from = $this->input->post('tgl_from');
		$tgl_to = $this->input->post('tgl_to');
		if (($warehouse !== null && $warehouse !== '' && !$this->isId($warehouse)) || !$this->isDay($tgl_from) || !$this->isDay($tgl_to)) {
			return $this->rejectInput();
		}

		$this->db->select('a.qty_stock, a.id_material, a.nm_material, b.id_stock as kode_produk, c.id AS id_gudang, c.nm_gudang');
		$this->db->from('warehouse_stock a');
		$this->db->join('accessories b', 'b.id = a.id_material');
		$this->db->join('warehouse c', 'c.id = a.id_gudang', 'left');
		if ($warehouse !== '' && $warehouse !== null) {
			$this->db->where('a.id_gudang', (int) $warehouse);
		}
		if ($tgl_from !== null && $tgl_to !== null && $tgl_from !== '' && $tgl_to !== '') {
			$this->db->where('(SELECT COUNT(aa.id) FROM tr_cost_book aa WHERE aa.id_material = a.id_material AND (aa.id_gudang_dari = a.id_gudang OR aa.id_gudang_ke = a.id_gudang) AND DATE_FORMAT(aa.created_on, "%Y-%m-%d") BETWEEN ' . $this->db->escape($tgl_from) . ' AND ' . $this->db->escape($tgl_to) . ' ORDER BY aa.created_on DESC LIMIT 1) >', 0);
		}
		$get_data = $this->db->get()->result();
		$this->auditData['row_count'] = count($get_data);

		$data = [
			'list_data' => $get_data,
			'tgl_from' => $tgl_from,
			'tgl_to' => $tgl_to
		];
		$this->template->set('results', $data);
		$this->template->render('list_costbook_per_item');
	}

	private function runViewPerItem()
	{
		$this->requireAny(array($this->viewPermission));
		$id_material = $this->input->post('id_material');
		$id_gudang = $this->input->post('id_gudang');
		if (!$this->isId($id_material) || !$this->isId($id_gudang)) return $this->rejectInput();

		$get_nm_material = $this->db->select('a.stock_name as nm_material')
			->from('accessories a')
			->where('a.id', $id_material)
			->get()
			->row();

		$nm_material = '';
		if (!empty($get_nm_material)) {
			$nm_material = $get_nm_material->nm_material;
		}

		$get_data = $this->db->select('a.tgl, a.jenis_transaksi, a.qty_transaksi, a.qty, a.nilai_beli, a.costbook, a.value_transaksi, a.value_neraca')
			->from('tr_cost_book a')
			->where('a.id_material', $id_material)
			->group_start()
			->where('a.id_gudang_dari', $id_gudang)
			->or_where('a.id_gudang_ke', $id_gudang)
			->group_end()
			->get()
			->result();
		$this->auditData['row_count'] = count($get_data);

		$data = array('list_data' => $get_data, 'nm_material' => $nm_material);

		$this->template->set('results', $data);
		$this->template->render('view_per_item');
	}

	/** Dua query dengan binding; blok query builder lama di sini tidak pernah dieksekusi dan dibuang. */
	private function runGetCostbookData()
	{
		$this->requireAny(array($this->viewPermission2, $this->viewPermission));
		$periode_bulan = $this->input->post('periode_bulan');
		$periode_tahun = $this->input->post('periode_tahun');
		$warehouse = $this->input->post('warehouse');
		if (!$this->isId($periode_bulan) || (int) $periode_bulan < 1 || (int) $periode_bulan > 12
			|| !is_string($periode_tahun) || preg_match('/^\d{4}$/', $periode_tahun) !== 1
			|| ($warehouse !== null && $warehouse !== '' && !$this->isId($warehouse))) {
			return $this->rejectInput();
		}
		$bulan = sprintf('%02d', (int) $periode_bulan);
		$filter_gudang = ($warehouse !== '' && $warehouse !== null);

		$sql_saldo = 'SELECT a.value_neraca FROM tr_cost_book a WHERE DATE_FORMAT(a.tgl, "%m") = ? AND DATE_FORMAT(a.tgl, "%Y") = ?';
		$bind_saldo = array($bulan, $periode_tahun);
		if ($filter_gudang) {
			$sql_saldo .= ' AND (a.id_gudang_dari = ? OR a.id_gudang_ke = ?)';
			$bind_saldo[] = (int) $warehouse;
			$bind_saldo[] = (int) $warehouse;
		}
		$sql_saldo .= ' AND a.jenis_transaksi = "Saldo Awal"';
		$get_saldo_awal = $this->db->query($sql_saldo, $bind_saldo)->result();

		$sql = 'SELECT a.jenis_transaksi, a.no_transaksi, a.tgl, a.value_transaksi, IF(a.jenis_transaksi LIKE "%Out%", "Out", "In") as tipe_transaksi, b.nm_gudang as nm_gudang_dari, c.nm_gudang as nm_gudang_ke FROM tr_cost_book a LEFT JOIN warehouse b ON b.id = a.id_gudang_dari LEFT JOIN warehouse c ON c.id = a.id_gudang_ke WHERE a.tipe_material = "stok" AND DATE_FORMAT(a.tgl, "%m") = ? AND DATE_FORMAT(a.tgl, "%Y") = ? AND a.jenis_transaksi NOT LIKE "%saldo%"';
		$bind = array($bulan, $periode_tahun);
		if ($filter_gudang) {
			$sql .= ' AND (a.id_gudang_dari = ? OR a.id_gudang_ke = ?)';
			$bind[] = (int) $warehouse;
			$bind[] = (int) $warehouse;
		}
		$sql .= ' ORDER BY a.created_on ASC';
		$get_data = $this->db->query($sql, $bind)->result();
		$this->auditData['row_count'] = count($get_data);

		$data = [
			'list_data' => $get_data,
			'list_saldo_awal' => $get_saldo_awal
		];

		$this->template->set('results', $data);
		$this->template->render('list_costbook_neraca_gudang');
	}
}
