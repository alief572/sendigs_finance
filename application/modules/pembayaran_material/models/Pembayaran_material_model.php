<?php
require_once dirname(__DIR__).'/libraries/Payment_journal_validator.php';
require_once dirname(__DIR__, 3).'/helpers/company_override_helper.php';
require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_post.php';

class Pembayaran_material_model extends BF_Model
{

	protected $consultant;
	protected $accounting;
	protected $hris;
	private $auditReadState = null;
	// Dokumen jalur lama mulai tanggal ini (kolom TGL = created_on) tampil di tabel atas List Request Payment.
	const PERIODE_BARU_MULAI = '2026-11-01';

	public function __construct()
	{
		parent::__construct();

		$this->consultant = $this->load->database('consultant', true);
		$this->accounting = $this->load->database('accounting', true);
		$this->hris = $this->load->database('hris', true);
	}
	public function get_data_json_request_payment_header($sqlwhere = '')
	{
		$sql = "SELECT a.*, b.nm_supplier FROM purchase_order_request_payment_header a left join supplier b on a.id_supplier =b.id_supplier WHERE 1=1 " . ($sqlwhere == '' ? '' : " and " . $sqlwhere) . " order by a.id desc ";
		$query = $this->db->query($sql);
		return $query->result();
	}
	public function get_data_json_request_payment($sqlwhere = '', &$auditOk = null)
	{

		$sql = "SELECT a.*, b.nm_supplier FROM purchase_order_request_payment a left join supplier b on a.id_supplier =b.id_supplier WHERE 1=1 " . ($sqlwhere == '' ? '' : " and " . $sqlwhere) . " order by a.id desc ";
		$query = $this->db->query($sql);
		$error = $this->db->error();
		$auditOk = $query !== false && empty($error['code']);
		return $query ? $query->result() : array();
	}
	public function get_data_json_request_payment_nm($sqlwhere = '', &$auditOk = null)
	{

		$sql = "SELECT a.*, b.nm_supplier FROM purchase_order_request_payment_nm a left join supplier b on a.id_supplier =b.id_supplier WHERE 1=1 " . ($sqlwhere == '' ? '' : " and " . $sqlwhere) . " order by a.no_po desc ";
		$query = $this->db->query($sql);
		$error = $this->db->error();
		$auditOk = $query !== false && empty($error['code']);
		return $query ? $query->result() : array();
	}
	public function get_data_json_jurnal($sqlwhere = '')
	{

		$sql = "SELECT nomor,tanggal,no_reff,stspos FROM jurnaltras a WHERE 1=1 " . ($sqlwhere == '' ? '' : " and " . $sqlwhere) . " group by nomor,tanggal,no_reff,stspos order by no_reff desc ";
		$query = $this->db->query($sql);
		return $query->result();
	}

	public function generate_id_payment_paid($kode_bank, $tanggal)
	{
		$generate_id = $this->db->query("SELECT MAX(id) AS max_id FROM tr_payment_paid WHERE id LIKE '%BK-" . $kode_bank . "-" . date('my-', strtotime($tanggal)) . "%'")->row();
		$kodeBarang = $generate_id->max_id;
		$urutan = (int) substr($kodeBarang, 16, 4);
		if ($kode_bank == null) {
			$urutan = (int) substr($kodeBarang, 9, 4);
		}

		if ($urutan == '') {
			$urutan = 0;
		}
		$urutan++;
		$tahun = date('my-', strtotime($tanggal));
		$huruf = "BK-" . $kode_bank . "-";
		$kodecollect = $huruf . $tahun . sprintf("%04s", $urutan);

		return $kodecollect;
	}

	public static function company_map()
	{
		return ['COM003' => '7', 'COM006' => '3', 'COM012' => '4'];
	}

	/**
	 * Resolve company (id_company & nm_company) untuk dokumen payment.
	 *
	 * Prioritas:
	 * 1. Kasbon dengan no_kasbon_consultant terisi -> DBCNL kons_tr_penawaran -> fallback kons_tr_spk_penawaran
	 * 2. Expense dengan no_expense_consultant terisi -> DBCNL kons_tr_penawaran -> fallback kons_tr_spk_penawaran
	 * 3. Direct payment di tr_direct_payment -> DBCNL kons_tr_penawaran -> fallback kons_tr_spk_penawaran
	 * 4. Petty Cash (PHP / RPC) -> tr_petty_cash_vuca_sustain / tr_pelaporan_petty_cash
	 * 5. Non-consultant / Fallback -> payment_approve -> users -> departments -> hris_companies -> company_map()
	 *
	 * @param string $no_doc
	 * @param string|null $tipe
	 * @return array ['id_company' => string, 'nm_company' => string]
	 */
	public function resolve_document_company($no_doc, $tipe = null)
	{
		$empty = ['id_company' => '', 'nm_company' => ''];
		if (empty($no_doc)) {
			return $empty;
		}

		$override = company_override($no_doc);
		if ($override) {
			return ['id_company' => $override['id'], 'nm_company' => $override['nama']];
		}

		if ($tipe == 'pengembalian_pph' || strpos($no_doc, 'KPPH/') === 0) {
			$refund = $this->auditTrackQuery($this->db->get_where('tr_pph_pengembalian', ['no_dokumen' => $no_doc]), $this->db)->row();
			return !empty($refund) ? ['id_company' => (string) $refund->id_company, 'nm_company' => (string) $refund->nm_company] : $empty;
		}

		$id_penawaran     = null;
		$id_spk_penawaran = null;
		$is_consultant    = false;

		// 1. Kasbon
		if ($tipe == 'kasbon' || strpos($no_doc, 'KS-') === 0) {
			$get_kasbon = $this->auditTrackQuery($this->db->get_where('tr_kasbon', ['no_doc' => $no_doc]), $this->db)->row();
			if (!empty($get_kasbon) && !empty($get_kasbon->no_kasbon_consultant)) {
				$is_consultant = true;
				$head = $this->auditTrackQuery($this->consultant->get_where('kons_tr_kasbon_project_header', ['id' => $get_kasbon->no_kasbon_consultant]), $this->consultant)->row();
				if (!empty($head)) {
					$id_penawaran     = !empty($head->id_penawaran) ? $head->id_penawaran : null;
					$id_spk_penawaran = !empty($head->id_spk_penawaran) ? $head->id_spk_penawaran : null;
				}
			}
		}
		// 2. Expense
		elseif ($tipe == 'expense' || strpos($no_doc, 'EXP-') === 0 || strpos($no_doc, 'ER-') === 0) {
			$get_expense = $this->auditTrackQuery($this->db->get_where('tr_expense', ['no_doc' => $no_doc]), $this->db)->row();
			if (!empty($get_expense) && !empty($get_expense->no_expense_consultant)) {
				$is_consultant = true;
				$exp_head = $this->auditTrackQuery($this->consultant->get_where('kons_tr_expense_report_project_header', ['id' => $get_expense->no_expense_consultant]), $this->consultant)->row();
				if (!empty($exp_head) && !empty($exp_head->id_header)) {
					$head = $this->auditTrackQuery($this->consultant->get_where('kons_tr_kasbon_project_header', ['id' => $exp_head->id_header]), $this->consultant)->row();
					if (!empty($head)) {
						$id_penawaran     = !empty($head->id_penawaran) ? $head->id_penawaran : null;
						$id_spk_penawaran = !empty($head->id_spk_penawaran) ? $head->id_spk_penawaran : null;
					}
				}
			}
		}
		// 3. Direct Payment
		elseif ($tipe == 'direct_payment' || strpos($no_doc, 'DPM') === 0 || strpos($no_doc, 'DP-') === 0) {
			$get_dp = $this->auditTrackQuery($this->db->get_where('tr_direct_payment', ['no_doc' => $no_doc]), $this->db)->row();
			if (!empty($get_dp)) {
				$is_consultant = true;
				$id_penawaran     = !empty($get_dp->id_penawaran) ? $get_dp->id_penawaran : null;
				$id_spk_penawaran = !empty($get_dp->id_spk_penawaran) ? $get_dp->id_spk_penawaran : null;
			}
		}

		if ($is_consultant) {
			$company_id = null;

			// Langkah 1: Cek di kons_tr_penawaran.company
			if (!empty($id_penawaran)) {
				$pen = $this->auditTrackQuery($this->consultant->select('company')->get_where('kons_tr_penawaran', ['id_quotation' => $id_penawaran]), $this->consultant)->row();
				if (!empty($pen) && $pen->company !== null && $pen->company !== '') {
					$company_id = $pen->company;
				}
			}

			// Langkah 2 (Fallback): Cek di kons_tr_spk_penawaran.id_company
			if (empty($company_id) && !empty($id_spk_penawaran)) {
				$spk = $this->auditTrackQuery($this->consultant->select('id_company')->get_where('kons_tr_spk_penawaran', ['id_spk_penawaran' => $id_spk_penawaran]), $this->consultant)->row();
				if (!empty($spk) && $spk->id_company !== null && $spk->id_company !== '') {
					$company_id = $spk->id_company;
				}
			}

			if (!empty($company_id)) {
				$norm_map = [
					'1' => ['id' => '4', 'nama' => 'Vuca'],
					'4' => ['id' => '4', 'nama' => 'Vuca'],
					'6' => ['id' => '3', 'nama' => 'Sustain'],
					'3' => ['id' => '3', 'nama' => 'Sustain'],
					'7' => ['id' => '7', 'nama' => 'STM'],
				];
				if (isset($norm_map[$company_id])) {
					return [
						'id_company' => $norm_map[$company_id]['id'],
						'nm_company' => $norm_map[$company_id]['nama']
					];
				}
				$comp = $this->auditTrackQuery($this->consultant->select('id, nm_company')->get_where('kons_tr_company', ['id' => $company_id]), $this->consultant)->row();
				if (!empty($comp)) {
					return ['id_company' => (string)$comp->id, 'nm_company' => $comp->nm_company];
				}
			}
		}

		// 4. Petty Cash (PHP / RPC)
		if ($tipe == 'petty_cash_hutang' || $tipe == 'refill_pettycash' || strpos($no_doc, 'RPC') === 0 || strpos($no_doc, 'PHP') === 0) {
			$get_petty_cash = $this->auditTrackQuery($this->db->select('company')->get_where('tr_petty_cash_vuca_sustain', ['no_payment_hutang' => $no_doc]), $this->db)->row();
			if (!empty($get_petty_cash) && !empty($get_petty_cash->company)) {
				return ['id_company' => '', 'nm_company' => $get_petty_cash->company];
			}
			$get_rpc = $this->auditTrackQuery($this->db->select('company')->get_where('tr_pelaporan_petty_cash', ['no_pelaporan' => $no_doc]), $this->db)->row();
			if (!empty($get_rpc) && !empty($get_rpc->company)) {
				return ['id_company' => '', 'nm_company' => $get_rpc->company];
			}
		}

		// 5. Fallback Non-Consultant (via payment_approve -> users -> departments -> hris_companies)
		$pa = $this->auditTrackQuery($this->db->select('nama, created_by')->get_where('payment_approve', ['no_doc' => $no_doc]), $this->db)->row();
		$req_user = null;
		if (!empty($pa)) {
			$req_user = !empty($pa->nama) ? $pa->nama : $pa->created_by;
		}

		if (empty($req_user)) {
			if ($tipe == 'kasbon' || strpos($no_doc, 'KS-') === 0) {
				$kb = $this->auditTrackQuery($this->db->select('nama, created_by')->get_where('tr_kasbon', ['no_doc' => $no_doc]), $this->db)->row();
				if (!empty($kb)) $req_user = !empty($kb->nama) ? $kb->nama : $kb->created_by;
			} elseif ($tipe == 'expense' || strpos($no_doc, 'EXP-') === 0 || strpos($no_doc, 'ER-') === 0) {
				$exp = $this->auditTrackQuery($this->db->select('nama, created_by')->get_where('tr_expense', ['no_doc' => $no_doc]), $this->db)->row();
				if (!empty($exp)) $req_user = !empty($exp->nama) ? $exp->nama : $exp->created_by;
			} elseif ($tipe == 'direct_payment' || strpos($no_doc, 'DPM') === 0 || strpos($no_doc, 'DP-') === 0) {
				$dp = $this->auditTrackQuery($this->db->select('b.username, b.nm_lengkap')->from('tr_direct_payment a')->join('users b', 'b.id_user = a.created_by', 'left')->where('a.no_doc', $no_doc)->get(), $this->db)->row();
				if (!empty($dp)) $req_user = !empty($dp->username) ? $dp->username : $dp->nm_lengkap;
			}
		}

		if (!empty($req_user)) {
			$user = $this->auditTrackQuery($this->db->select('department_id')
				->from('users')
				->group_start()
					->where('username', $req_user)
					->or_where('nm_lengkap', $req_user)
				->group_end()
				->get(), $this->db)->row();

			if (!empty($user) && !empty($user->department_id)) {
				$dept = $this->auditTrackQuery($this->hris->select('company_id')->get_where('departments', ['id' => $user->department_id]), $this->hris)->row();
				if (!empty($dept) && !empty($dept->company_id)) {
					$cmap = self::company_map();
					if (isset($cmap[$dept->company_id])) {
						$cid = $cmap[$dept->company_id];
						$comp = $this->auditTrackQuery($this->consultant->select('id, nm_company')->get_where('kons_tr_company', ['id' => $cid]), $this->consultant)->row();
						if (!empty($comp)) {
							return ['id_company' => (string)$comp->id, 'nm_company' => $comp->nm_company];
						}
					}
				}
			}
		}

		return $empty;
	}

	private function selectionQuery($query)
	{
		$this->auditTrackQuery($query, $this->db);
		$error = $this->db->error();
		if ($query === false || !empty($error['code'])) {
			throw new RuntimeException('Payment selection query failed');
		}
		return $query;
	}

	public function lock_payment_selection($userId)
	{
		$user = $this->selectionQuery($this->db->query('SELECT id_user FROM users WHERE id_user = ? FOR UPDATE', array($userId)))->row();
		if (!$user) { throw new RuntimeException('Payment selection user unavailable'); }
	}

	public function chosen_payment_ids($userId)
	{
		$rows = $this->selectionQuery($this->db->get_where('tr_choosed_payment', array('id_user' => $userId)))->result();
		return array_values(array_unique(array_map(function ($row) { return (string) $row->id_payment; }, $rows)));
	}

	public function payment_groups($ids, $allowMissing = false)
	{
		if (!is_array($ids)) { throw new DomainException('Pilihan pembayaran tidak valid.'); }
		foreach ($ids as $id) {
			if (!is_scalar($id) || trim((string) $id) === '') { throw new DomainException('Pilihan pembayaran tidak valid.'); }
		}
		$ids = array_values(array_unique(array_map('strval', $ids)));
		if (!$ids) { return array(); }
		$legacyIds = array_values(array_filter($ids, static function ($id) { return strpos($id, 'RPA-') !== 0; }));
		if (!$allowMissing && $legacyIds !== $ids) {
			throw new DomainException('Pilih transfer melalui daftar Pembayaran Non PR.');
		}
		$ids = $legacyIds;
		if (!$ids) { return array(); }
		$payments = $this->selectionQuery($this->db->select('id, tipe, no_doc')->from('payment_approve')->where_in('id', $ids)->get())->result();
		$groups = array(); $sources = array('kasbon' => array(), 'expense' => array());
		foreach ($payments as $payment) {
			if (!isset($payment->tipe) || !is_string($payment->tipe) || $payment->tipe === '') {
				if ($allowMissing) { continue; }
				throw new DomainException('Tipe transaksi tidak ditemukan. Kosongkan pilihan dan pilih ulang.');
			}
			$groups[(string) $payment->id] = json_encode(array($payment->tipe));
			if (array_key_exists($payment->tipe, $sources)) { $sources[$payment->tipe][(string) $payment->id] = $payment->no_doc; }
		}
		if (!$allowMissing && (count($groups) !== count($ids) || array_diff($ids, array_keys($groups)))) {
			throw new DomainException('Dokumen pembayaran tidak ditemukan. Kosongkan pilihan dan pilih ulang.');
		}
		foreach ($sources as $type => $documents) {
			if (!$documents) { continue; }
			$column = 'no_' . $type . '_consultant';
			$rows = $this->selectionQuery($this->db->select('no_doc, ' . $column)->from('tr_' . $type)
				->where_in('no_doc', array_values(array_unique($documents)))->get())->result();
			$byDocument = array();
			foreach ($rows as $row) {
				if (!property_exists($row, $column)) { throw new RuntimeException('Consultant selection metadata unavailable'); }
				$byDocument[$row->no_doc] = $row->$column !== null;
			}
			foreach ($documents as $id => $document) {
				if (!array_key_exists($document, $byDocument)) {
					if ($allowMissing) { unset($groups[$id]); continue; }
					throw new DomainException('Dokumen sumber pembayaran tidak ditemukan. Kosongkan pilihan dan pilih ulang.');
				}
				$groups[$id] = json_encode(array($type, $byDocument[$document]));
			}
		}
		return $groups;
	}

	public function validate_payment_selection($ids)
	{
		$groups = $this->payment_groups($ids);
		if (!$groups) { throw new DomainException('Pilih minimal satu transaksi pembayaran.'); }
		if (count(array_unique(array_values($groups))) !== 1) {
			throw new DomainException('Transaksi harus memiliki tipe dan kelompok consultant yang sama. Kosongkan pilihan dan pilih ulang.');
		}
		return reset($groups);
	}

	public function change_payment_selection($userId, $id, $checked)
	{
		try {
			if (!$this->db->trans_begin()) { throw new RuntimeException('Payment selection transaction unavailable'); }
			$this->lock_payment_selection($userId);
			$ids = $this->chosen_payment_ids($userId);
			if ($checked) {
				$this->validate_payment_selection(array_merge($ids, array($id)));
				$written = in_array((string) $id, $ids, true) || $this->db->insert('tr_choosed_payment', array('id_user' => $userId, 'id_payment' => $id));
			} else {
				$written = $this->db->delete('tr_choosed_payment', array('id_user' => $userId, 'id_payment' => $id));
			}
			$this->selectionQuery($written);
			if (!$this->db->trans_status() || !$this->db->trans_commit()) { throw new RuntimeException('Payment selection commit failed'); }
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			throw $e;
		}
	}

	public function get_list_req_payment(&$auditSummary = null)
	{
		$post = $this->input->post();
		$list = $this->list_req_payment_rows($post, $auditSummary);
		echo json_encode([
			'draw' => intval($post['draw']),
			'recordsTotal' => $list['count'],
			'recordsFiltered' => $list['count'],
			'selection_error' => $list['selection_error'],
			'selected_count' => $list['selected_count'],
			'data' => $list['data']
		]);
	}

	/** No. PGJ terbaru per nomor dokumen, untuk dokumen jalur lama yang tampil di tabel atas. */
	public function pengajuan_numbers(array $documents)
	{
		if (!$documents) { return []; }
		$rows = $this->auditTrackQuery($this->db->select('no_dokumen, no_pengajuan')->where_in('no_dokumen', $documents)
			->order_by('id', 'ASC')->get('tr_rp_record'), $this->db)->result();
		return array_column(array_map('get_object_vars', $rows), 'no_pengajuan', 'no_dokumen');
	}

	/**
	 * Baris daftar request payment. $post['periode']: 'baru' | 'lama' | kosong (semua).
	 * $post['count_only'] hanya menghitung; $post['order_by'] = ['created_on'|'jumlah', 'ASC'|'DESC'].
	 */
	public function list_req_payment_rows(array $post, &$auditSummary = null)
	{
		$auditSummary = array('queries_ok' => true, 'row_count' => 0);
		$this->auditReadState =& $auditSummary;
		$jenis_payment = $post['jenis_payment'];
		$search = $post['search']['value'];

		$this->db->from('v_list_payment');
		$this->db->where('status <>', 2);
		$this->db->where("id NOT LIKE 'RPA-%'", null, false);

		// Logika Filter Jenis Payment
		if ($jenis_payment == 1) {
			$this->db->group_start()
				->where('is_po_payment', 1)
				->or_where('tipe', 'Cash')
				->group_end();
		} else {
			$this->db->where('is_po_payment <>', 1);
		}

		$periode = $post['periode'] ?? '';
		if ($periode === 'baru') {
			$this->db->where('created_on >=', self::PERIODE_BARU_MULAI);
		} elseif ($periode === 'lama') {
			$this->db->where("(created_on < '" . self::PERIODE_BARU_MULAI . "' OR created_on IS NULL)", null, false);
		}

		// Global Search
		if (!empty($search)) {
			$this->db->group_start()
				->like('no_doc', $search)
				->or_like('requestor', $search)
				->or_like('keperluan', $search);
			// Tabel atas menampilkan No. Pengajuan, jadi nomor PGJ ikut bisa dicari.
			if ($periode === 'baru') {
				$this->db->or_where('BINARY no_doc IN (SELECT BINARY no_dokumen FROM tr_rp_record WHERE no_pengajuan LIKE '
					. $this->db->escape('%' . $search . '%') . ')', null, false);
			}
			$this->db->group_end();
		}

		if (!empty($post['count_only'])) {
			return ['count' => (int) $this->auditTrackQuery($this->db->count_all_results(), $this->db),
				'data' => [], 'items' => [], 'selection_error' => ''];
		}

		// Clone untuk count total
		$count_all = $this->auditTrackQuery($this->db->count_all_results('', FALSE), $this->db);

		// Order & Limit
		$order = $post['order_by'] ?? [];
		if (is_array($order) && in_array($order[0] ?? '', ['created_on', 'jumlah'], true)) {
			$this->db->order_by($order[0], ($order[1] ?? '') === 'ASC' ? 'ASC' : 'DESC');
		} else {
			$this->db->order_by('created_on', 'DESC');
		}
		$this->db->limit($post['length'], $post['start']);
		$get_data = $this->auditTrackQuery($this->db->get(), $this->db)->result();
		$selectionError = '';
		$selectedIds = array(); $groups = array(); $selectedGroup = null;
		try {
			$selectedIds = $this->chosen_payment_ids($this->auth->user_id());
			$pageIds = array_map(function ($row) { return (string) $row->id; }, $get_data);
			$groups = $this->payment_groups(array_merge($selectedIds, $pageIds), true);
			if (array_diff($selectedIds, array_keys($groups))) { throw new DomainException('Dokumen pilihan tidak tersedia. Kosongkan pilihan dan pilih ulang.'); }
			$selectedGroups = array_unique(array_intersect_key($groups, array_flip($selectedIds)));
			if (count($selectedGroups) > 1) { throw new DomainException('Pilihan berisi transaksi berbeda kelompok. Kosongkan pilihan dan pilih ulang.'); }
			$selectedGroup = $selectedGroups ? reset($selectedGroups) : null;
		} catch (Throwable $e) {
			$auditSummary['queries_ok'] = false;
			$selectionError = $e instanceof DomainException ? $e->getMessage() : 'Kelompok transaksi gagal dimuat. Silakan coba lagi.';
		}

		$hasil = [];
		$no = (0 + $post['start']);
		foreach ($get_data as $item) {
			$no++;
			$is_checked = in_array((string) $item->id, $selectedIds, true);
			$compatible = !$selectionError && isset($groups[$item->id]) && ($selectedGroup === null || $groups[$item->id] === $selectedGroup);

			$requestor = $item->requestor;

			if (strpos($item->no_doc, 'PHP') !== false) {
				$get_vuca = $this->auditTrackQuery($this->db->get_where('tr_petty_cash_vuca_sustain', ['no_payment_hutang' => $item->no_doc]), $this->db)->row();
				if (!empty($get_vuca)) {
					$get_pencatatan = $this->auditTrackQuery($this->db->select('a.request_by')
						->from('tr_expense_petty_cash a')
						->join('tr_pelaporan_petty_cash_detail b', 'b.pencatatan_id = a.id')
						->where('b.pelaporan_id', $get_vuca->pelaporan_id)
						->get(), $this->db)
						->row();
					if (!empty($get_pencatatan) && !empty($get_pencatatan->request_by)) {
						$requestor = $get_pencatatan->request_by;
					}
				}
			} elseif (strpos($item->no_doc, 'RPC') !== false) {
				$get_pencatatan = $this->auditTrackQuery($this->db->select('a.request_by')
					->from('tr_expense_petty_cash a')
					->join('tr_pelaporan_petty_cash_detail b', 'b.pencatatan_id = a.id')
					->join('tr_pelaporan_petty_cash c', 'c.id = b.pelaporan_id')
					->where('c.no_pelaporan', $item->no_doc)
					->get(), $this->db)
					->row();
				if (!empty($get_pencatatan) && !empty($get_pencatatan->request_by)) {
					$requestor = $get_pencatatan->request_by;
				}
			}

			$comp_data = $this->resolve_document_company($item->no_doc, $item->tipe);
			$company_name = !empty($comp_data['nm_company']) ? $comp_data['nm_company'] : '-';

			$hasil[] = [
				'no' => $no,
				'no_dokumen' => $item->no_doc,
				'tgl' => $item->created_on ? date('d F Y', strtotime($item->created_on)) : '-',
				'company' => $company_name,
				'keperluan' => $item->keperluan,
				'total_invoice' => number_format($item->jumlah),
				'requestor' => $requestor,
				'currency' => !empty($item->currency) ? $item->currency : 'IDR',
				'selection_compatible' => $compatible,
				'option' => '<input type="checkbox" class="check_payment" data-selection-disabled="' . (!$is_checked && !$compatible ? '1' : '0') . '" value="' . htmlspecialchars((string) $item->id, ENT_QUOTES, 'UTF-8') . '" '
					. ($is_checked ? 'checked ' : '') . (!$is_checked && !$compatible ? 'disabled title="Transaksi berbeda kelompok atau data sumber tidak tersedia"' : '') . '>'
			];
		}

		$auditSummary['row_count'] = count($hasil);
		return ['count' => $count_all, 'data' => $hasil, 'items' => $get_data, 'selection_error' => $selectionError, 'selected_count' => count($selectedIds)];
	}

	public static function payment_cents($value)
	{
		if (!is_scalar($value) || is_bool($value)) { throw new DomainException('Nominal payment tidak valid.'); }
		$value = trim((string) $value);
		if (strpos($value, ',') !== false && !preg_match('/^\d{1,3}(?:,\d{3})+(?:\.\d+)?$/D', $value)) {
			throw new DomainException('Format nominal payment tidak valid.');
		}
		$value = str_replace(',', '', $value);
		if (strpos($value, '.') !== false) { $value = rtrim(rtrim($value, '0'), '.'); }
		return Payment_journal_validator::cents($value, 'payment');
	}

	public static function payment_decimal($cents)
	{
		return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
	}

	public static function payment_pph_type($type)
	{
		if (!is_scalar($type) || is_bool($type)) { throw new DomainException('Tipe PPh payment tidak valid.'); }
		$type = strtoupper(trim((string) $type));
		$type = ['PPH 21' => '21', 'PPH 23' => '23', 'PPH 22' => '2', '1' => '23'][$type] ?? $type;
		if (!in_array($type, ['', '21', '23', '2'], true)) { throw new DomainException('Tipe PPh payment tidak valid.'); }
		return $type;
	}

	public static function payment_pph($type, $requestPayment, $ppn, $legacyPph = 0)
	{
		$type = self::payment_pph_type($type);
		$amount = self::payment_cents($requestPayment);
		$ppn = self::payment_cents($ppn);
		if ($amount > PHP_INT_MAX - $ppn) { throw new DomainException('Dasar PPh melampaui batas aman.'); }
		// Kode legacy 2 adalah PPh 22; tarifnya tidak diubah oleh aturan PPh 21/23.
		if ($type === '2') { return self::payment_cents($legacyPph); }
		if ($type === '') { return 0; }
		$base = $amount;
		$divisor = $type === '23' ? 5000 : 4000;
		return (intdiv($base, $divisor) + ($base % $divisor ? 1 : 0)) * 100;
	}

	/**
	 * COA Payment Hutang Petty Cash per company (PC-R-05): company Dr Hutang ke STM, STM Cr Piutang.
	 * Sebelumnya semua company memakai 2203-01-01 / 1103-01-01 tertulis tetap.
	 */
	const PETTY_HUTANG_COA = [
		'VUCA'    => ['hutang' => '2103-01-01', 'piutang' => '1103-01-01'],
		'SUSTAIN' => ['hutang' => '2103-01-02', 'piutang' => '1103-01-02'],
	];

	/**
	 * Company Payment Hutang dari dokumen PHP yang dipilih (tr_petty_cash_vuca_sustain).
	 * Semua dokumen harus satu company.
	 *
	 * @param array $payments baris payment_approve
	 * @param callable|null $guard pembungkus hasil query (mis. auditQuery controller) agar kegagalan DB tidak diam-diam diabaikan
	 * @return string VUCA|SUSTAIN
	 */
	public function petty_hutang_company($payments, $guard = null)
	{
		$companies = [];
		foreach ($payments as $payment) {
			$query = $this->db->get_where('tr_petty_cash_vuca_sustain', ['no_payment_hutang' => $payment->no_doc]);
			$row = ($guard ? $guard($query) : $query)->row();
			if (!$row || !isset(self::PETTY_HUTANG_COA[strtoupper((string) $row->company)])) {
				throw new DomainException('Company Payment Hutang tidak dapat ditentukan untuk dokumen ' . $payment->no_doc . '.');
			}
			$companies[strtoupper((string) $row->company)] = true;
		}
		if (count($companies) !== 1) {
			throw new DomainException('Payment Hutang harus untuk satu company.');
		}
		return key($companies);
	}

	/**
	 * Akun jurnal Payment Hutang: COA hutang/piutang menurut company, serta COA bank yang dipilih
	 * saat Payment (bank company pembayar) dan Bank STM penerima. Keduanya wajib dan harus ada di ms_bank.
	 *
	 * @param string $company  VUCA|SUSTAIN
	 * @param mixed  $bank_id  ms_bank.id bank company pembayar
	 * @param mixed  $bank_stm_id ms_bank.id bank STM penerima
	 * @return array [hutang, piutang, bank, bank_stm]
	 */
	public function petty_hutang_accounts($company, $bank_id, $bank_stm_id, $guard = null)
	{
		$company = strtoupper((string) $company);
		if (!isset(self::PETTY_HUTANG_COA[$company])) {
			throw new DomainException('Company Payment Hutang tidak valid.');
		}
		$coa_of = function ($id, $label) use ($guard) {
			if (!is_scalar($id) || trim((string) $id) === '') {
				throw new DomainException($label . ' wajib dipilih.');
			}
			$bank_q = $this->db->get_where('ms_bank', ['id' => $id, 'deleted' => '0']);
			$bank = ($guard ? $guard($bank_q) : $bank_q)->row();
			if (!$bank || trim((string) $bank->coa_bank) === '') {
				throw new DomainException('COA ' . $label . ' tidak ditemukan.');
			}
			return $bank->coa_bank;
		};
		return [
			'hutang'   => self::PETTY_HUTANG_COA[$company]['hutang'],
			'piutang'  => self::PETTY_HUTANG_COA[$company]['piutang'],
			'bank'     => $coa_of($bank_id, 'Bank pembayar'),
			'bank_stm' => $coa_of($bank_stm_id, 'Bank STM penerima'),
		];
	}

	/**
	 * Validasi jurnal Payment Hutang yang dikirim form terhadap akun yang diizinkan server dan total dokumen.
	 *   jurnal_hutang_1 (company): Dr hutang / Cr bank pembayar
	 *   jurnal_hutang_2 (STM)    : Dr bank STM penerima / Cr piutang
	 * Form hanya pratinjau; akun dan nominal harus sama dengan hasil turunan server.
	 *
	 * @param mixed $rows1 post jurnal_hutang_1
	 * @param mixed $rows2 post jurnal_hutang_2
	 * @param array $accounts hasil petty_hutang_accounts()
	 * @param string $expected_total total dokumen (jumlah payment_approve), format angka bebas
	 */
	public function validate_petty_hutang_journal($rows1, $rows2, array $accounts, $expected_total)
	{
		$num = function ($v) { return round((float) str_replace(',', '', (string) $v), 2); };
		$expected = $num($expected_total);
		$check = function ($rows, $debit_coa, $credit_coa, $label) use ($num, $expected) {
			if (!is_array($rows) || count($rows) !== 2) {
				throw new DomainException('Jurnal ' . $label . ' tidak lengkap.');
			}
			$debit = $credit = null;
			foreach ($rows as $row) {
				if (!is_array($row) || !isset($row['coa'], $row['debit'], $row['kredit'])) {
					throw new DomainException('Jurnal ' . $label . ' tidak valid.');
				}
				if ($num($row['debit']) > 0 && $num($row['kredit']) == 0) { $debit = $row; }
				elseif ($num($row['kredit']) > 0 && $num($row['debit']) == 0) { $credit = $row; }
			}
			if ($debit === null || $credit === null) {
				throw new DomainException('Jurnal ' . $label . ' harus berisi satu debit dan satu kredit.');
			}
			if ($debit['coa'] !== $debit_coa || $credit['coa'] !== $credit_coa) {
				throw new DomainException('Akun jurnal ' . $label . ' tidak sesuai (seharusnya Dr ' . $debit_coa . ' / Cr ' . $credit_coa . '). Muat ulang form dan pilih bank.');
			}
			if ($num($debit['debit']) !== $expected || $num($credit['kredit']) !== $expected) {
				throw new DomainException('Nominal jurnal ' . $label . ' tidak sama dengan total dokumen.');
			}
		};
		$check($rows1, $accounts['hutang'], $accounts['bank'], 'Payment Hutang company');
		$check($rows2, $accounts['bank_stm'], $accounts['piutang'], 'STM terima Payment Hutang');
	}

	public function payment_totals($payments, $details, $bankCharge, $bearer)
	{
		if (!is_array($payments) || !$payments || !is_array($details) || !in_array($bearer, ['company', 'recipient'], true)) {
			throw new DomainException('Data payment tidak valid.');
		}
		$allPetty = true;
		foreach ($payments as $payment) {
			if ($payment->tipe === 'refill_pettycash' || strpos($payment->no_doc, 'RPC') === 0) { return null; }
			if ($payment->tipe !== 'petty_cash_hutang') { $allPetty = false; }
		}
		if ($allPetty) { return null; }
		$total = 0;
		$normalized = [];
		foreach ($payments as $payment) {
			$id = (string) $payment->id;
			$detail = $details[$id] ?? [];
			if (!is_array($detail) || ($details && (!isset($details[$id], $detail['nilai_ppn'], $detail['nilai_pph'], $detail['tipe_pph'])))) {
				throw new DomainException('Detail payment tidak lengkap.');
			}
			$amount = self::payment_cents($payment->jumlah);
			$ppn = self::payment_cents($detail['nilai_ppn'] ?? ($payment->total_ppn ?? 0));
			$type = self::payment_pph_type($detail['tipe_pph'] ?? ($payment->tipe_pph ?? ''));
			$pph = self::payment_pph($type, $payment->jumlah, self::payment_decimal($ppn), $detail['nilai_pph'] ?? ($payment->total_pph ?? 0));
			if ($detail && self::payment_cents($detail['nilai_pph']) !== $pph) {
				throw new DomainException('PPh payment tidak sesuai perhitungan otomatis. Muat ulang form.');
			}
			if ($pph > $amount + $ppn || $total > PHP_INT_MAX - ($amount + $ppn - $pph)) {
				throw new DomainException('Total payment tidak valid atau melampaui batas aman.');
			}
			$total += $amount + $ppn - $pph;
			$normalized[$id] = array_merge($detail, ['id_payment' => $id, 'tipe_pph' => $type,
				'nilai_ppn' => self::payment_decimal($ppn), 'nilai_pph' => self::payment_decimal($pph),
				'pph_coa' => in_array($payment->tipe, ['transport', 'transportasi'], true) ? '1106-01-01' : ($type === '23' ? '2104-01-03' : '2104-01-02')]);
		}
		if (array_diff(array_keys($details), array_keys($normalized))) { throw new DomainException('Detail payment di luar pilihan.'); }
		$admin = self::payment_cents($bankCharge);
		if ($total > PHP_INT_MAX - $admin) { throw new DomainException('Total payment melampaui batas aman.'); }
		return ['total' => $total, 'admin' => $admin, 'bank' => $total + ($bearer === 'company' ? $admin : 0), 'details' => $normalized];
	}

	public function validate_payment_journal($rows, $totals, $bankCoa, $payments)
	{
		if (!is_array($rows) || !$rows) { throw new Invalid_payment_journal('Jurnal pembayaran kosong.'); }
		$principal = [];
		foreach ($payments as $payment) {
			if ($payment->tipe !== 'periodik') { continue; }
			$key = periodik_doc_key($payment->no_doc);
			$source = $this->selectionQuery($this->db->query('SELECT coa, nilai FROM tr_pengajuan_rutin_detail WHERE '.$key['col'].' = ? FOR UPDATE', [$key['val']]))->result();
			$sourceTotal = 0;
			foreach ($source as $item) {
				if (!in_array($item->coa, ['2104-01-02', '2104-01-03'], true)) { continue; }
				$amount = self::payment_cents($item->nilai);
				if ($amount > self::payment_cents($payment->jumlah) - $sourceTotal) {
					throw new Invalid_payment_journal('Pokok pelunasan pajak melebihi nilai payment. Muat ulang form.');
				}
				$sourceTotal += $amount;
				$principal[$payment->id][$item->coa] = ($principal[$payment->id][$item->coa] ?? 0) + $amount;
			}
		}
		// PPN/PPh Expense sudah dicatat di Expense Report, tidak boleh dicatat lagi di Payment.
		foreach ($payments as $payment) {
			$detail = $totals['details'][$payment->id] ?? null;
			if ($payment->tipe !== 'expense' || !$detail || (!self::payment_cents($detail['nilai_ppn']) && !self::payment_cents($detail['nilai_pph']))) {
				continue;
			}
			$source = $this->selectionQuery($this->db->query('SELECT * FROM tr_expense WHERE no_doc = ?', [$payment->no_doc]))->row();
			if (!empty($source->nilai_ppn) && $source->nilai_ppn > 0 || !empty($source->nilai_pph) && $source->nilai_pph > 0) {
				throw new Invalid_payment_journal('PPN/PPh ' . $payment->no_doc . ' sudah dicatat di Expense Report. Kosongkan PPN/PPh di Payment.');
			}
		}
		$bankTotal = 0;
		$taxes = [];
		foreach ($rows as $row) {
			if (!is_array($row)) { throw new Invalid_payment_journal('Baris jurnal pembayaran tidak valid.'); }
			$coa = $row['coa'] ?? '';
			$debit = self::payment_cents($row['debit'] ?? null);
			$credit = self::payment_cents($row['kredit'] ?? null);
			if ($coa === $bankCoa) {
				if ($debit !== 0 || $credit > $totals['bank'] - $bankTotal) { throw new Invalid_payment_journal('Nominal jurnal bank tidak valid.'); }
				$bankTotal += $credit;
			}
			if (in_array($coa, ['2104-01-02', '2104-01-03', '1106-01-01', '1106-01-06'], true)) {
				$id = $row['id_payment_ref'] ?? '';
				if (!is_scalar($id) || !isset($totals['details'][$id])) { throw new Invalid_payment_journal('Referensi jurnal pajak tidak sesuai pilihan.'); }
				$detail = $totals['details'][$id];
				// Debit pelunasan utang pajak harus cocok sumber periodik, terpisah dari kredit potongan PPh.
				if ($debit > 0 && $credit === 0 && isset($principal[$id][$coa])) {
					if ($debit > $principal[$id][$coa]) { throw new Invalid_payment_journal('Debit pelunasan pajak tidak sesuai sumber pengajuan periodik. Muat ulang form.'); }
					$principal[$id][$coa] -= $debit;
					continue;
				}
				$field = $coa === '1106-01-06' ? 'nilai_ppn' : 'nilai_pph';
				$expectedCoa = $field === 'nilai_ppn' ? '1106-01-06' : $detail['pph_coa'];
				$amount = $field === 'nilai_ppn' ? $debit : $credit;
				$opposite = $field === 'nilai_ppn' ? $credit : $debit;
				$previous = $taxes[$id][$field] ?? 0;
				if ($coa !== $expectedCoa || $opposite !== 0 || $amount > self::payment_cents($detail[$field]) - $previous) {
					throw new Invalid_payment_journal('COA atau nominal jurnal pajak tidak sesuai detail payment.');
				}
				$taxes[$id][$field] = $previous + $amount;
			}
		}
		if ($bankTotal !== $totals['bank']) { throw new Invalid_payment_journal('Kredit bank tidak sesuai nominal payment.'); }
		foreach ($principal as $accounts) {
			foreach ($accounts as $remaining) {
				if ($remaining !== 0) { throw new Invalid_payment_journal('Debit pelunasan pajak tidak sesuai sumber pengajuan periodik. Muat ulang form.'); }
			}
		}
		foreach ($totals['details'] as $id => $detail) {
			foreach (['nilai_ppn', 'nilai_pph'] as $field) {
				if (($taxes[$id][$field] ?? 0) !== self::payment_cents($detail[$field])) {
					throw new Invalid_payment_journal('Nominal jurnal pajak tidak sesuai detail payment.');
				}
			}
		}
	}

	public function set_jurnal(&$auditSummary = null, ?array $transferPost = null)
	{
		$auditSummary = array('queries_ok' => true, 'row_count' => 0);
		$this->auditReadState =& $auditSummary;
		$post = $transferPost ?? $this->input->post();
		$transferRows = [];
		$collect = $transferPost !== null;

		$id_payment = $post['id_payment'];
		if (!$collect && is_string($id_payment) && preg_match('/(?:^|,)RPA-/', $id_payment)) {
			throw new DomainException('Preview jurnal tersedia melalui form transfer.');
		}
		foreach (['id_payment', 'payment_bank', 'bank_charge', 'bank', 'total_payment', 'admin_charge_bearer'] as $field) {
			if (isset($post[$field]) && (!is_scalar($post[$field]) || is_bool($post[$field]))) { throw new DomainException('Input payment tidak valid.'); }
		}
		$payment_bank = str_replace(',', '', $post['payment_bank'] ?? '');
		$bank_charge = str_replace(',', '', $post['bank_charge'] ?? '');
		$bank = $post['bank'] ?? '';
		$total_payment = str_replace(',', '', $post['total_payment'] ?? '');

		// Determine admin charge bearer (company or recipient)
		$admin_charge_bearer = isset($post['admin_charge_bearer']) ? $post['admin_charge_bearer'] : '';
		if (!in_array($admin_charge_bearer, ['company', 'recipient'])) {
			$admin_charge_bearer = 'company'; // Default for backward compatibility
		}

		// Ambil tgl_bayar dari input user, fallback ke hari ini jika kosong
		$tgl_bayar = !empty($post['tgl_bayar']) ? $post['tgl_bayar'] : date('Y-m-d');
		$tgl_bayar_display = date('d F Y', strtotime($tgl_bayar));
		$tgl_bayar_value = date('Y-m-d', strtotime($tgl_bayar));

		$hasil_jurnal = '';
		$hasil_jurnal_refill = '';
		$ttl_debit = 0;
		$ttl_kredit = 0;
		$ttl_debit_refill = 0;
		$ttl_kredit_refill = 0;

		$this->db->select('a.*');
		$this->db->from('payment_approve a');
		$this->db->where_in('a.id', explode(',', $id_payment));
		$get_payment = $this->auditTrackQuery($this->db->get(), $this->db)->result();
		$auditSummary['row_count'] = count($get_payment);

		// Cek apakah semua pembayaran bertipe petty_cash_hutang
		$is_all_petty_cash_hutang = true;
		foreach ($get_payment as $_check_item) {
			if ($_check_item->tipe != 'petty_cash_hutang') {
				$is_all_petty_cash_hutang = false;
				break;
			}
		}

		$is_refill_pettycash = false;
		foreach ($get_payment as $_check_item) {
			if (strpos($_check_item->no_doc, 'RPC') === 0 || $_check_item->tipe == 'refill_pettycash') {
				$is_refill_pettycash = true;
				break;
			}
		}

		$item_ppn_arr = $post['item_ppn'] ?? [];
		$item_pph_arr = $post['item_pph'] ?? [];
		$pph_data = $post['pph_data'] ?? [];
		$totals = null;
		$nilai_pph = $post['nilai_pph'] ?? 0;
		$nilai_ppn = $post['nilai_ppn'] ?? 0;
		if (!$collect && !$is_all_petty_cash_hutang && !$is_refill_pettycash) {
			self::payment_cents(($post['payment_bank'] ?? '') === '' ? '0' : $post['payment_bank']);
			$ids = array_map(function ($payment) { return (string) $payment->id; }, $get_payment);
			foreach ([$item_ppn_arr, $item_pph_arr, $pph_data] as $values) {
				if (!is_array($values) || array_diff(array_keys($values), $ids)) { throw new DomainException('Detail payment di luar pilihan.'); }
			}
			$details = [];
			foreach ($get_payment as $payment) {
				$type = self::payment_pph_type($pph_data[$payment->id] ?? ($payment->tipe_pph ?? ''));
				$ppn = $item_ppn_arr[$payment->id] ?? ($payment->total_ppn ?? 0);
				$details[$payment->id] = ['tipe_pph' => $type, 'nilai_ppn' => $ppn,
					'nilai_pph' => $item_pph_arr[$payment->id] ?? self::payment_decimal(self::payment_pph($type, $payment->jumlah, $ppn, $payment->total_pph ?? 0))];
			}
			$totals = $this->payment_totals($get_payment, $details, ($post['bank_charge'] ?? '') === '' ? '0' : $post['bank_charge'], $admin_charge_bearer);
			$total_payment = self::payment_decimal($totals['total']);
			$bank_charge = self::payment_decimal($totals['admin']);
			foreach ($totals['details'] as $id => $detail) {
				$item_ppn_arr[$id] = $detail['nilai_ppn'];
				$item_pph_arr[$id] = $detail['nilai_pph'];
				$pph_data[$id] = $detail['tipe_pph'];
			}
			$nilai_pph = array_sum($item_pph_arr);
			$nilai_ppn = array_sum($item_ppn_arr);
		}

		// Cache arrays to reduce duplicate database lookups
		$company_cache = [];
		$titles_cache = [];
		$coa_cache = [];

		$coa_bank = '';
		$nm_bank = '';
		$nm_coa_bank = '';
		if (!empty($bank)) {
			$this->db->select('a.rekening, a.nama, a.coa_bank, b.nama_bank');
			$this->db->from('ms_bank a');
			$this->db->join('list_bank b', 'b.id = a.bank', 'left');
			$this->db->where('a.id', $bank);
			$get_bank_detail = $this->auditTrackQuery($this->db->get(), $this->db)->row();
			if (!empty($get_bank_detail)) {
				$coa_bank = $get_bank_detail->coa_bank;
				$nm_bank = $get_bank_detail->rekening . ' - ' . $get_bank_detail->nama_bank . ' - ' . $get_bank_detail->nama;

				$get_coa_bank = $this->auditTrackQuery($this->accounting->select('nama')->from('coa_master')->where('no_perkiraan', $coa_bank)->get(), $this->accounting)->row();
				if (!empty($get_coa_bank)) {
					$nm_coa_bank = $get_coa_bank->nama;
				} else {
					$nm_coa_bank = $get_bank_detail->nama_bank;
				}
			}
		}

		// Helper to load multiple COAs into coa_cache
		$load_coas = function ($arr_coas) use (&$coa_cache) {
			$missing = [];
			foreach ($arr_coas as $coa) {
				if (!empty($coa) && !isset($coa_cache[$coa])) {
					$missing[] = $coa;
				}
			}
			if (!empty($missing)) {
				$coas_data = $this->auditTrackQuery($this->accounting->select('no_perkiraan as no_coa, nama as nm_coa')
					->from('coa_master')
					->where_in('no_perkiraan', $missing)
					->get(), $this->accounting)->result();
				foreach ($coas_data as $row) {
					$coa_cache[$row->no_coa] = $row->nm_coa;
				}
				foreach ($missing as $coa) {
					if (!isset($coa_cache[$coa])) {
						if ($coa == '9999-99-99') {
							$coa_cache[$coa] = 'Hutang Expense / Reimburse Karyawan';
						} else {
							$coa_cache[$coa] = '';
						}
					}
				}
			}
		};

		// Helper to get COA list ordered by the input array
		$get_coa_list = function ($arr_coas) use (&$coa_cache, $load_coas) {
			$load_coas($arr_coas);
			$list = [];
			foreach ($arr_coas as $coa) {
				if (!empty($coa) && isset($coa_cache[$coa]) && $coa_cache[$coa] !== '') {
					$list[] = (object)[
						'no_coa' => $coa,
						'nm_coa' => $coa_cache[$coa]
					];
				}
			}
			return $list;
		};

		// Helper closure to generate HTML rows
		$consolidated = false;
		$collectRow = static function ($ref, $division, $divisionName, $coa, $name, $description, $debit, $credit) use (&$transferRows) {
			if ($ref !== null && ((float) $debit !== 0.0 || (float) $credit !== 0.0)) {
				$transferRows[] = ['reference' => $ref, 'id_divisi' => $division, 'nm_divisi' => $divisionName, 'coa' => $coa, 'nm_coa' => $name,
					'keterangan' => $description, 'debit' => $debit, 'kredit' => $credit];
			}
			return '';
		};
		$generate_tr = function ($no_jurnal, $id_payment_ref, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $coa, $nm_coa, $keterangan, $debit, $kredit, $div_key = 'id_divisi', $coa_key = 'coa') use (&$ttl_debit, &$ttl_kredit, $coa_bank, $totals, &$consolidated, $collect, $collectRow) {
			if ($collect) {
				return $collectRow($id_payment_ref, $id_divisi, $nm_divisi, $coa, $nm_coa, $keterangan, $debit, $kredit);
			}
			$is_bank_coa = (!empty($coa_bank) && $coa == $coa_bank) || in_array($coa, ['1101-02-01', '1101-02-09']);
			if ($totals !== null && !$consolidated && ($is_bank_coa || $coa === '7201-01-04')) { return ''; }
			if ($totals !== null) {
				$debit = self::payment_decimal(self::payment_cents($debit));
				$kredit = self::payment_decimal(self::payment_cents($kredit));
			}
			if ($id_payment_ref !== null && !empty($id_payment_ref) && !$is_bank_coa) {
				if (strpos($keterangan, ' - ' . $id_payment_ref) === false) {
					$keterangan = $keterangan . ' - ' . $id_payment_ref;
				}
			}

			$tr = '<tr><td class="text-center">';
			$tr .= $tgl_bayar_display;
			if ($id_payment_ref !== null && !$is_bank_coa) {
				$tr .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][id_payment_ref]" value="' . $id_payment_ref . '">';
			}
			$tr .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . $tgl_bayar_value . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-center">';
			$tr .= $nm_company;
			$tr .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][id_company]" value="' . $id_company . '">';
			$tr .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_company]" value="' . $nm_company . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-center">';
			$tr .= $nm_divisi;
			$tr .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][' . $div_key . ']" value="' . $id_divisi . '">';
			$tr .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_divisi]" value="' . $nm_divisi . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-center">';
			$tr .= $coa;
			$tr .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][' . $coa_key . ']" value="' . $coa . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-center">';
			$tr .= $nm_coa;
			$tr .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $nm_coa . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-center">';
			$tr .= $keterangan;
			$tr .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="' . $keterangan . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-right">';
			$tr .= number_format($debit, 2);
			$tr .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $debit . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-right">';
			$tr .= number_format($kredit, 2);
			$tr .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="' . $kredit . '">';
			$tr .= '</td>';
			$tr .= '</tr>';

			$ttl_debit += $debit;
			$ttl_kredit += $kredit;
			return $tr;
		};

		$generate_tr_refill = function ($no_jurnal, $id_payment_ref, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $coa, $nm_coa, $keterangan, $debit, $kredit, $div_key = 'id_divisi', $coa_key = 'coa') use ($coa_bank, $collect, $collectRow) {
			if ($collect) {
				return $collectRow($id_payment_ref, $id_divisi, $nm_divisi, $coa, $nm_coa, $keterangan, $debit, $kredit);
			}
			$is_bank_coa = (!empty($coa_bank) && $coa == $coa_bank) || in_array($coa, ['1101-02-01', '1101-02-09']);
			if ($id_payment_ref !== null && !empty($id_payment_ref) && !$is_bank_coa) {
				if (strpos($keterangan, ' - ' . $id_payment_ref) === false) {
					$keterangan = $keterangan . ' - ' . $id_payment_ref;
				}
			}

			$tr = '<tr>';
			$tr .= '<td class="text-center">';
			$tr .= $tgl_bayar_display;
			if ($id_payment_ref !== null && !$is_bank_coa) {
				$tr .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][id_payment_ref]" value="' . $id_payment_ref . '">';
			}
			$tr .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][tanggal_jurnal]" value="' . $tgl_bayar_value . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-center">';
			$tr .= $nm_company;
			$tr .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][id_company]" value="' . $id_company . '">';
			$tr .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][nm_company]" value="' . $nm_company . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-center">';
			$tr .= $nm_divisi;
			$tr .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][' . $div_key . ']" value="' . $id_divisi . '">';
			$tr .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][nm_divisi]" value="' . $nm_divisi . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-center">';
			$tr .= $coa;
			$tr .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][' . $coa_key . ']" value="' . $coa . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-center">';
			$tr .= $nm_coa;
			$tr .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][nm_account]" value="' . $nm_coa . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-center">';
			$tr .= $keterangan;
			$tr .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][deskripsi]" value="' . $keterangan . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-right">';
			$tr .= number_format($debit);
			$tr .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][debit]" value="' . $debit . '">';
			$tr .= '</td>';

			$tr .= '<td class="text-right">';
			$tr .= number_format($kredit);
			$tr .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][kredit]" value="' . $kredit . '">';
			$tr .= '</td>';

			$tr .= '</tr>';
			return $tr;
		};

		$hasil_jurnal = '';
		$hasil_jurnal_refill = '';
		$no = 1;
		$first_id_company = '';
		$first_nm_company = '';
		$first_id_divisi = '';
		$first_nm_divisi = '';
		$is_first = true;

		$no_jurnal = 1;
		$no_jurnal_refill = 1;

		foreach ($get_payment as $item_payment) :
			$item_ref_id = (!empty($item_payment->no_doc) && (strpos($item_payment->no_doc, 'RPC') !== false || strpos($item_payment->no_doc, 'PHP') !== false)) ? $item_payment->no_doc : $item_payment->id;

			if ($item_payment->tipe == 'pengembalian_pph') {
				// Pengembalian PPh ke client: Debit PPh Disetor; kredit bank dibuat setelah loop seperti dokumen lain.
				$get_refund = $this->auditTrackQuery($this->db->get_where('tr_pph_pengembalian', ['no_dokumen' => $item_payment->no_doc]), $this->db)->row();
				$id_company = $get_refund->id_company ?? '';
				$nm_company = $get_refund->nm_company ?? '';
				$id_divisi = '';
				$nm_divisi = '';
				$nm_coa = '';
				if ($get_refund) {
					$load_coas([$get_refund->coa_pph]);
					$nm_coa = $coa_cache[$get_refund->coa_pph] ?? '';
				}
				if (!$get_refund || $nm_coa === '') {
					$auditSummary['source_missing'] = true;
				} else {
					$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $get_refund->coa_pph, $nm_coa, 'Pengembalian PPh - ' . $item_payment->no_doc, $item_payment->jumlah, 0);
				}
			} else if ($item_payment->tipe == 'kasbon') {
				$get_kasbon = $this->auditTrackQuery($this->db->get_where('tr_kasbon', ['no_doc' => $item_payment->no_doc]), $this->db)->row();
				if (!$get_kasbon) { $auditSummary['source_missing'] = true; }

				$id_divisi = '';
				$nm_divisi = '';

				$get_kasbon_user_title = null;
				if (!empty($get_kasbon)) {
					$this->db->select('b.title_id');
					$this->db->from('tr_kasbon a');
					$this->db->join('users b', 'b.nm_lengkap = a.created_by');
					$this->db->where('a.no_doc', $item_payment->no_doc);
					$get_kasbon_user_title = $this->auditTrackQuery($this->db->get(), $this->db)->row();
				}

				if (!empty($get_kasbon_user_title)) {
					$title_id = $get_kasbon_user_title->title_id;
					if (!isset($titles_cache[$title_id])) {
						$this->hris->select('a.id as id_title, a.name as nm_title');
						$this->hris->from('titles a');
						$this->hris->where('a.id', $title_id);
						$titles_cache[$title_id] = $this->auditTrackQuery($this->hris->get(), $this->hris)->row();
					}
					$get_titles = $titles_cache[$title_id];
					$id_divisi = (!empty($get_titles)) ? $get_titles->id_title : '';
					$nm_divisi = (!empty($get_titles)) ? $get_titles->nm_title : '';
				}

				if (!empty($get_kasbon->no_kasbon_consultant)) {
					$this->consultant->select('a.created_by, b.employee_id');
					$this->consultant->from('kons_tr_kasbon_project_header a');
					$this->consultant->join('users b', 'b.id_user = a.created_by', 'left');
					$this->consultant->where('a.id', $get_kasbon->no_kasbon_consultant);
					$get_pengajuan_konsultan = $this->auditTrackQuery($this->consultant->get(), $this->consultant)->row();

					if (!empty($get_pengajuan_konsultan)) {
						$this->hris->select('a.*, b.id as id_department, b.name as nm_department');
						$this->hris->from('employees a');
						$this->hris->join('departments b', 'b.id = a.department_id', 'left');
						$this->hris->where('a.id', $get_pengajuan_konsultan->employee_id);
						$get_department = $this->auditTrackQuery($this->hris->get(), $this->hris)->row();

						$id_divisi = $get_department->id_department ?? '';
						$nm_divisi = $get_department->nm_department ?? '';
					}
				} else {
					if (!empty($get_kasbon)) {
						$this->db->select('a.department_id');
						$this->db->from('users a');
						$this->db->where('a.username', $get_kasbon->created_by);
						$get_user = $this->auditTrackQuery($this->db->get(), $this->db)->row();

						if (!empty($get_user)) {
							$this->hris->select('a.id as id_department, a.name as nm_department');
							$this->hris->from('departments a');
							$this->hris->where('a.id', $get_user->department_id);
							$get_department = $this->auditTrackQuery($this->hris->get(), $this->hris)->row();

							$id_divisi = $get_department->id_department ?? '';
							$nm_divisi = $get_department->nm_department ?? '';
						}
					}
				}

				$comp_resolved = $this->resolve_document_company($item_payment->no_doc, 'kasbon');
				$id_company = $comp_resolved['id_company'];
				$nm_company = $comp_resolved['nm_company'];
				$id_kasbon_consultant = (!empty($get_kasbon->no_kasbon_consultant)) ? $get_kasbon->no_kasbon_consultant : '';

				$row_tipe_pph = isset($pph_data[$item_payment->id]) ? $pph_data[$item_payment->id] : '';
				$coa_pph = ($row_tipe_pph == '23') ? '2104-01-03' : '2104-01-02';

				$nilai_ppn_item = isset($item_ppn_arr[$item_payment->id]) ? $item_ppn_arr[$item_payment->id] : $nilai_ppn;
				$nilai_pph_item = isset($item_pph_arr[$item_payment->id]) ? $item_pph_arr[$item_payment->id] : $nilai_pph;

				$arr_coa_jurnal = ['1103-01-14', '1106-01-06', $coa_pph];

				$get_coa_jurnal = $get_coa_list($arr_coa_jurnal);

				foreach ($get_coa_jurnal as $item_coa) {
					$debit = 0;
					$kredit = 0;
					$keterangan = $item_coa->nm_coa;

					if ($item_coa->no_coa == '1103-01-14') {
						if (!empty($id_kasbon_consultant)) {
							$get_kasbon_consultant = $this->auditTrackQuery($this->consultant->select('a.*')
								->from('kons_tr_kasbon_project_header a')
								->where('a.id', $id_kasbon_consultant)
								->get(), $this->consultant)
								->row();

							if ($get_kasbon_consultant->tipe == '2') {
								$get_kasbon_detail = $this->auditTrackQuery($this->consultant->select('a.*, b.no_coa, b.nm_coa, COALESCE(d.id, f.id) as company_id, COALESCE(d.nm_company, f.nm_company) as company_name')
									->from('kons_tr_kasbon_project_akomodasi a')
									->join('kons_master_biaya b', 'b.id = a.id_item', 'left')
									->join('kons_tr_penawaran c', 'c.id_quotation = a.id_penawaran', 'left')
									->join('kons_tr_company d', 'd.id = c.company', 'left')
									->join('kons_tr_spk_penawaran e', 'e.id_spk_penawaran = a.id_spk_penawaran', 'left')
									->join('kons_tr_company f', 'f.id = e.id_company', 'left')
									->where('a.id_header', $id_kasbon_consultant)
									->get(), $this->consultant)
									->result();

								foreach ($get_kasbon_detail as $item_kasbon) :
									$debit += $item_kasbon->total_pengajuan;
								endforeach;
							} else if ($get_kasbon_consultant->tipe == '3') {
								$get_kasbon_detail = $this->auditTrackQuery($this->consultant->select('a.*, b.no_coa, b.nm_coa, COALESCE(d.id, f.id) as company_id, COALESCE(d.nm_company, f.nm_company) as company_name')
									->from('kons_tr_kasbon_project_others a')
									->join('kons_master_biaya b', 'b.id = a.id_item', 'left')
									->join('kons_tr_penawaran c', 'c.id_quotation = a.id_penawaran', 'left')
									->join('kons_tr_company d', 'd.id = c.company', 'left')
									->join('kons_tr_spk_penawaran e', 'e.id_spk_penawaran = a.id_spk_penawaran', 'left')
									->join('kons_tr_company f', 'f.id = e.id_company', 'left')
									->where('a.id_header', $id_kasbon_consultant)
									->get(), $this->consultant)
									->result();

								// print_r(get_kasbon_detail);
								// exit;

								foreach ($get_kasbon_detail as $item_kasbon) :
									$debit += $item_kasbon->total_pengajuan;
								endforeach;
							} else if ($get_kasbon_consultant->tipe == '4') {
								$get_kasbon_detail = $this->auditTrackQuery($this->consultant->select('a.*, b.no_coa, b.nm_coa, COALESCE(d.id, f.id) as company_id, COALESCE(d.nm_company, f.nm_company) as company_name')
									->from('kons_tr_kasbon_project_lab a')
									->join('kons_master_lab b', 'b.id = a.id_item', 'left')
									->join('kons_tr_penawaran c', 'c.id_quotation = a.id_penawaran', 'left')
									->join('kons_tr_company d', 'd.id = c.company', 'left')
									->join('kons_tr_spk_penawaran e', 'e.id_spk_penawaran = a.id_spk_penawaran', 'left')
									->join('kons_tr_company f', 'f.id = e.id_company', 'left')
									->where('a.id_header', $id_kasbon_consultant)
									->get(), $this->consultant)
									->result();

								foreach ($get_kasbon_detail as $item_kasbon) :
									$debit += $item_kasbon->total_pengajuan;
								endforeach;
							} else if ($get_kasbon_consultant->tipe == '5') {
								$get_kasbon_detail = $this->auditTrackQuery($this->consultant->select('a.*, b.no_coa, b.nm_coa, COALESCE(d.id, f.id) as company_id, COALESCE(d.nm_company, f.nm_company) as company_name')
									->from('kons_tr_kasbon_project_subcont_tenaga_ahli a')
									->join('kons_master_tenaga_ahli b', 'b.id = a.id_item', 'left')
									->join('kons_tr_penawaran c', 'c.id_quotation = a.id_penawaran', 'left')
									->join('kons_tr_company d', 'd.id = c.company', 'left')
									->join('kons_tr_spk_penawaran e', 'e.id_spk_penawaran = a.id_spk_penawaran', 'left')
									->join('kons_tr_company f', 'f.id = e.id_company', 'left')
									->where('a.id_header', $get_kasbon_consultant->id)
									->get(), $this->consultant)
									->result();

								foreach ($get_kasbon_detail as $item_kasbon) :
									$debit += $item_kasbon->total_pengajuan;
								endforeach;
							} else {
								$get_kasbon_detail = $this->auditTrackQuery($this->consultant->select('a.*, b.no_coa, b.nm_coa, COALESCE(d.id, f.id) as company_id, COALESCE(d.nm_company, f.nm_company) as company_name')
									->from('kons_tr_kasbon_project_subcont_perusahaan a')
									->join('kons_master_subcont_perusahaan b', 'b.id = a.id_item', 'left')
									->join('kons_tr_penawaran c', 'c.id_quotation = a.id_penawaran', 'left')
									->join('kons_tr_company d', 'd.id = c.company', 'left')
									->join('kons_tr_spk_penawaran e', 'e.id_spk_penawaran = a.id_spk_penawaran', 'left')
									->join('kons_tr_company f', 'f.id = e.id_company', 'left')
									->where('a.id_header', $id_kasbon_consultant)
									->get(), $this->consultant)
									->result();

								foreach ($get_kasbon_detail as $item_kasbon) :
									$debit += $item_kasbon->total_pengajuan;
								endforeach;
							}

							$comp_kas_id = !empty($item_kasbon->company_id) ? $item_kasbon->company_id : $id_company;
							$comp_kas_nm = !empty($item_kasbon->company_name) ? $item_kasbon->company_name : $nm_company;
							if ($comp_kas_id == '1' || $comp_kas_nm == 'STM-Vuca') {
								$comp_kas_id = '4';
								$comp_kas_nm = 'Vuca';
							} elseif ($comp_kas_id == '6' || $comp_kas_nm == 'STM-Sustain') {
								$comp_kas_id = '3';
								$comp_kas_nm = 'Sustain';
							}
							$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $comp_kas_id, $comp_kas_nm, $id_divisi, $nm_divisi, '1103-01-14', 'Piutang Lain-lain Konsultan', $keterangan, $debit, $kredit);
						} else {
							$debit = $item_payment->jumlah;
							$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $item_coa->no_coa, $item_coa->nm_coa, $keterangan, $debit, $kredit);
						}
					} elseif ($item_coa->no_coa == '7201-01-04') {
						$debit = ($admin_charge_bearer === 'recipient') ? 0 : $bank_charge;
						$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $item_coa->no_coa, $item_coa->nm_coa, 'Admin Charge', $debit, $kredit);
					} elseif ($item_coa->no_coa == '1106-01-06') {
						$debit = $nilai_ppn_item;
						$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $item_coa->no_coa, $item_coa->nm_coa, 'PPN', $debit, $kredit);
					} elseif ($item_coa->no_coa == '2104-01-02' || $item_coa->no_coa == '2104-01-03') {
						$kredit = $nilai_pph_item;
						$keterangan = ($item_coa->no_coa == '2104-01-02') ? 'PPh 21' : 'PPh 23';
						$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $item_coa->no_coa, $item_coa->nm_coa, $keterangan, $debit, $kredit);
					} elseif (!empty($coa_bank) && $coa_bank == $item_coa->no_coa) {
						$kredit = ($admin_charge_bearer === 'recipient') ? ($total_payment - $bank_charge) : $total_payment;
						$hasil_jurnal .= $generate_tr($no_jurnal++, null, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $item_coa->no_coa, $item_coa->nm_coa, $item_coa->nm_coa, $debit, $kredit);

						if ($bank_charge > 0) {
							$hasil_jurnal .= $generate_tr($no_jurnal++, null, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $item_coa->no_coa, $item_coa->nm_coa, $item_coa->nm_coa, 0, $bank_charge);
						}
					}
				}
			} else if ($item_payment->tipe == 'transport' || $item_payment->tipe == 'transportasi') {
				$this->db->select('a.no_coa, a.nm_coa, a.created_by');
				$this->db->from('tr_transport a');
				$this->db->join('tr_transport_req b', 'b.no_doc = a.no_req');
				$this->db->where('b.no_doc', $item_payment->no_doc);
				$get_coa_transport = $this->auditTrackQuery($this->db->get(), $this->db)->row();

				$coa_transport = (!empty($get_coa_transport->no_coa)) ? $get_coa_transport->no_coa : '';
				$nm_coa_transport = (!empty($get_coa_transport->nm_coa)) ? $get_coa_transport->nm_coa : '';

				$get_users = null;
				if (!empty($get_coa_transport)) {
					$get_users = $this->auditTrackQuery($this->db->get_where('users', ['username' => $get_coa_transport->created_by]), $this->db)->row();
				}

				$get_department = null;
				if (!empty($get_users)) {
					$get_department = $this->auditTrackQuery($this->hris->get_where('departments', ['id' => $get_users->department_id]), $this->hris)->row();
				}

				$id_department = $get_department->id ?? '';
				$nm_department = $get_department->name ?? '';
				$idd_company = (!empty($get_department->company_id)) ? $get_department->company_id : '';

				$arr_coa_jurnal = [$coa_transport, '1106-01-06', '1106-01-01'];

				$get_coa_jurnal = $get_coa_list($arr_coa_jurnal);

				$get_transport_title = null;
				if (!empty($item_payment->no_doc)) {
					$this->db->select('a.title_id');
					$this->db->from('users a');
					$this->db->join('tr_transport_req b', 'b.created_by = a.nm_lengkap');
					$this->db->where('b.no_doc', $item_payment->no_doc);
					$get_transport_title = $this->auditTrackQuery($this->db->get(), $this->db)->row();
				}

				$id_company = '';
				$nm_company = '';
				$target_comp_id = '';
				if ($idd_company == 'COM003') {
					$target_comp_id = '7';
				} else if ($idd_company == 'COM006') {
					$target_comp_id = '3';
				} else if ($idd_company == 'COM012') {
					$target_comp_id = '4';
				}
				$override = company_override($item_payment->no_doc);
				if ($override) {
					$target_comp_id = $override['id'];
				}

				if ($target_comp_id !== '') {
					if (!isset($company_cache[$target_comp_id])) {
						$company_cache[$target_comp_id] = $this->auditTrackQuery($this->consultant->get_where('kons_tr_company', ['id' => $target_comp_id]), $this->consultant)->row();
					}
					$get_company = $company_cache[$target_comp_id];
					$id_company = (!empty($get_company)) ? $get_company->id : '';
					$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';
				}

				$id_divisi = '';
				$nm_divisi = '';
				if (!empty($get_transport_title)) {
					$title_id = $get_transport_title->title_id;
					if (!isset($titles_cache[$title_id])) {
						$titles_cache[$title_id] = $this->auditTrackQuery($this->hris->get_where('titles', ['id' => $title_id]), $this->hris)->row();
					}
					$get_title = $titles_cache[$title_id];
					$id_divisi = (!empty($get_title)) ? $get_title->id : '';
					$nm_divisi = (!empty($get_title)) ? $get_title->name : '';
				}

				$nilai_ppn_item = isset($item_ppn_arr[$item_payment->id]) ? $item_ppn_arr[$item_payment->id] : $nilai_ppn;
				$nilai_pph_item = isset($item_pph_arr[$item_payment->id]) ? $item_pph_arr[$item_payment->id] : $nilai_pph;

				foreach ($get_coa_jurnal as $item_coa) {
					$debit = 0;
					$kredit = 0;
					$keterangan = $item_coa->nm_coa;

					if ($item_coa->no_coa == $coa_transport) {
						$debit = $item_payment->jumlah;
						$keterangan = 'Transportasi';
					} elseif (!empty($coa_bank) && $item_coa->no_coa == $coa_bank) {
						$kredit = $total_payment;
					} elseif ($item_coa->no_coa == '1106-01-06') {
						$debit = $nilai_ppn_item;
						$keterangan = 'PPN';
					} elseif ($item_coa->no_coa == '7201-01-04') {
						$debit = $bank_charge;
						$keterangan = 'Admin Charge';
					} elseif ($item_coa->no_coa == '2104-01-02' || $item_coa->no_coa == '2104-01-03') {
						$kredit = $nilai_pph_item;
						$keterangan = ($item_coa->no_coa == '2104-01-02') ? 'PPh 21' : 'PPh 23';
					} elseif ($item_coa->no_coa == '1106-01-01') {
						$kredit = $nilai_pph_item;
					}

					if ($debit == '') $debit = 0;
					if ($kredit == '') $kredit = 0;

					$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_department, $nm_department, $item_coa->no_coa, $item_coa->nm_coa, $keterangan, $debit, $kredit);
				}
			} else if ($item_payment->tipe == 'expense') {
				$get_expense = $this->auditTrackQuery($this->db->get_where('tr_expense', ['no_doc' => $item_payment->no_doc]), $this->db)->row();
				if (!$get_expense) { $auditSummary['source_missing'] = true; }

				if (!empty($get_expense->exp_inv_po)) {

					$get_inv_po = $this->auditTrackQuery($this->db->get_where('tr_invoice_po', ['id' => $get_expense->no_doc]), $this->db)->row();
					$get_po = $this->auditTrackQuery($this->db->get_where('tr_purchase_order', ['no_surat' => $get_inv_po->no_po]), $this->db)->row();
					$get_top_po = $this->auditTrackQuery($this->db->get_where('tr_top_po', ['id' => $get_inv_po->id_top]), $this->db)->row();

					$id_company = '';
					$nm_company = '';
					$id_div = '';
					$nm_div = '';

					if ($get_po->tipe == 'pr depart') {
						$get_detail_po = $this->auditTrackQuery($this->db->get_where('dt_trans_po', ['no_po' => $get_po->no_po]), $this->db)->row();

						$this->db->select('a.*');
						$this->db->from('rutin_non_planning_header a');
						$this->db->join('rutin_non_planning_detail b', 'b.no_pengajuan = a.no_pengajuan');
						$this->db->where('b.id', $get_detail_po->idpr);
						$get_pr_header = $this->auditTrackQuery($this->db->get(), $this->db)->row();

						if (!empty($get_pr_header)) {
							$this->hris->select('a.id as id_comp, a.name as nm_comp');
							$this->hris->from('companies a');
							$this->hris->join('departments b', 'b.company_id = a.id');
							$this->hris->where('b.id', $get_pr_header->id_dept);
							$get_comp = $this->auditTrackQuery($this->hris->get(), $this->hris)->row();

							$this->hris->select('a.id as id_div, a.name as nm_div');
							$this->hris->from('divisions a');
							$this->hris->join('departments b', 'b.division_id = a.id');
							$this->hris->where('b.id', $get_pr_header->id_dept);
							$get_div_obj = $this->auditTrackQuery($this->hris->get(), $this->hris)->row();

							$id_div = (!empty($get_div_obj)) ? $get_div_obj->id_div : '';
							$nm_div = (!empty($get_div_obj)) ? $get_div_obj->nm_div : '';

							if (!empty($get_comp) && in_array($get_comp->id_comp, ['COM003', 'COM012', 'COM006'])) {
								if (!isset($company_cache['4'])) {
									$company_cache['4'] = $this->auditTrackQuery($this->consultant->get_where('kons_tr_company', ['id' => '4']), $this->consultant)->row();
								}
								$get_company = $company_cache['4'];

								$id_company = (!empty($get_company)) ? $get_company->id : '';
								$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';
							}
						}
					}

					if (!empty($get_inv_po->jenis)) {
						// PO versi 2 (PO2 / PO5): Dr Hutang penuh per PO, Cr Hutang PPh; bank dijurnal seperti biasa.
						$po_post = new Po_post();
						// PPN dari pengajuan (bukan isian form): jalur transfer mengirim item_ppn nol.
						$ppn_item = (float) ($item_payment->total_ppn ?? 0);
						$pph_item = (float) (isset($item_pph_arr[$item_payment->id]) ? $item_pph_arr[$item_payment->id] : $nilai_pph);
						$coa_pph = (($pph_data[$item_payment->id] ?? '') == '21') ? '2104-01-02' : '2104-01-03';
						$load_coas([Po_journal::COA_HUTANG, $coa_pph]);
						$details = $this->db->get_where('tr_po_invoice_detail', ['id_invoice' => $get_inv_po->id])->result_array();
						$po_utama = null;
						foreach (Po_post::porsi($details, (float) $item_payment->jumlah + (float) $ppn_item) as $porsi) {
							$po_v2 = $this->db->get_where('tr_purchase_order', ['no_po' => $porsi['no_po']])->row_array();
							$unit = $po_post->unit($po_v2);
							if ($po_utama === null) $po_utama = $unit;
							$hasil_jurnal .= $generate_tr(++$no_jurnal, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $unit['id_company'], $unit['nm_company'], $unit['id_divisi'], $unit['nm_divisi'], Po_journal::COA_HUTANG, $coa_cache[Po_journal::COA_HUTANG] ?? '', 'Hutang Usaha - ' . $po_v2['no_surat'], $porsi['bayar'], 0, 'id_div', 'id_coa');
						}
						if ($pph_item > 0 && $po_utama !== null) {
							$hasil_jurnal .= $generate_tr(++$no_jurnal, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $po_utama['id_company'], $po_utama['nm_company'], $po_utama['id_divisi'], $po_utama['nm_divisi'], $coa_pph, $coa_cache[$coa_pph] ?? '', ($coa_pph === '2104-01-02') ? 'PPh 21' : 'PPh 23', 0, $pph_item, 'id_div', 'id_coa');
						}
					} elseif ($get_top_po->group_top == '75' || $get_top_po->group_top == '76') {
						$arr_coa_jurnal = ['2010-10-0'];

						$get_coa_jurnal = $get_coa_list($arr_coa_jurnal);

						foreach ($get_coa_jurnal as $item_coa) {
							$id_coa = $item_coa->no_coa;
							$nm_coa = $item_coa->nm_coa;
							$debit = 0;
							$kredit = 0;
							$keterangan = $nm_coa;

							if ($item_coa->no_coa == '2010-10-0') {
								$no_jurnal++;
								$debit = $item_payment->jumlah;
								$hasil_jurnal .= $generate_tr($no_jurnal, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_div, $nm_div, $id_coa, $nm_coa, $keterangan, $debit, $kredit, 'id_div', 'id_coa');
							} elseif ($item_coa->no_coa == '7010-20-5' && $bank_charge > 0) {
								$no_jurnal++;
								$debit = $bank_charge;
								$hasil_jurnal .= $generate_tr($no_jurnal, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_div, $nm_div, $id_coa, $nm_coa, 'Admin Charge', $debit, $kredit, 'id_div', 'id_coa');
							} elseif ($item_coa->no_coa == $coa_bank && $bank_charge > 0) {
								$no_jurnal++;
								$kredit = $bank_charge;
								$hasil_jurnal .= $generate_tr($no_jurnal, null, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_div, $nm_div, $id_coa, $nm_coa, $nm_coa, $debit, $kredit, 'id_div', 'id_coa');
							} elseif ($item_coa->no_coa == $coa_bank && $payment_bank > 0) {
								$no_jurnal++;
								$kredit = $total_payment;
								$hasil_jurnal .= $generate_tr($no_jurnal, null, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_div, $nm_div, $id_coa, $nm_coa, $nm_coa, $debit, $kredit, 'id_div', 'id_coa');
							}
						}
					}
				} else {
					if (!empty($get_expense->no_expense_consultant)) {
						$comp_resolved = $this->resolve_document_company($item_payment->no_doc, 'expense');
						$id_company = $comp_resolved['id_company'];
						$nm_company = $comp_resolved['nm_company'];

						$exp_head = $this->auditTrackQuery($this->consultant->get_where('kons_tr_expense_report_project_header', ['id' => $get_expense->no_expense_consultant]), $this->consultant)->row();
						$get_kasbon = (!empty($exp_head) && !empty($exp_head->id_header)) ? $this->auditTrackQuery($this->consultant->get_where('kons_tr_kasbon_project_header', ['id' => $exp_head->id_header]), $this->consultant)->row() : null;
						$get_spk_penawaran = (!empty($get_kasbon) && !empty($get_kasbon->id_spk_penawaran)) ? $this->auditTrackQuery($this->consultant->get_where('kons_tr_spk_penawaran', ['id_spk_penawaran' => $get_kasbon->id_spk_penawaran]), $this->consultant)->row() : null;

						$id_department = '';
						$nm_department = '';
						if (!empty($get_spk_penawaran) && !empty($get_spk_penawaran->id_divisi)) {
							$get_department = $this->auditTrackQuery($this->hris->select('a.id as id_depart, a.name as nm_depart')
								->from('divisions a')
								->where('a.id', $get_spk_penawaran->id_divisi)
								->get(), $this->hris)->row();

							$id_department = $get_department->id_depart ?? '';
							$nm_department = $get_department->nm_depart ?? '';
						}

						$row_tipe_pph = isset($pph_data[$item_payment->id]) ? $pph_data[$item_payment->id] : '';
						$coa_pph = ($row_tipe_pph == '23') ? '2104-01-03' : '2104-01-02';

						$nilai_ppn_item = isset($item_ppn_arr[$item_payment->id]) ? $item_ppn_arr[$item_payment->id] : $nilai_ppn;
						$nilai_pph_item = isset($item_pph_arr[$item_payment->id]) ? $item_pph_arr[$item_payment->id] : $nilai_pph;

						$arr_coa_jurnal = ['9999-99-99', '1106-01-06', $coa_pph];

						$get_coa_jurnal = $get_coa_list($arr_coa_jurnal);
						foreach ($get_coa_jurnal as $item_coa) {
							$no_jurnal++;
							$debit = 0;
							$kredit = 0;
							$keterangan = $item_coa->nm_coa;

							if ($item_coa->no_coa == '9999-99-99') {
								$debit = $item_payment->jumlah;

								$get_expense = $this->auditTrackQuery($this->db->get_where('tr_expense', array('no_doc' => $item_payment->no_doc)), $this->db)->row();

								if (!$get_expense) { $auditSummary['source_missing'] = true; }

								$this->consultant->select('d.nm_paket');
								$this->consultant->from('kons_tr_expense_report_project_header a');
								$this->consultant->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
								$this->consultant->join('kons_tr_spk_penawaran c', 'c.id_spk_penawaran = b.id_spk_penawaran');
								$this->consultant->join('kons_master_konsultasi_header d', 'd.id_konsultasi_h = c.id_project');
								$this->consultant->where('a.id', $get_expense->no_expense_consultant);
								$get_expense_cons = $this->auditTrackQuery($this->consultant->get(), $this->consultant)->row();

								$keterangan = $get_expense_cons->nm_paket ?? $item_coa->nm_coa;
							} elseif ($item_coa->no_coa == '7201-01-04') {
								$debit = $bank_charge;
								$keterangan = 'Admin Charge';
							} elseif ($item_coa->no_coa == '1106-01-06') {
								$debit = $nilai_ppn_item;
								$keterangan = 'PPN';
							} elseif ($item_coa->no_coa == '2104-01-02' || $item_coa->no_coa == '2104-01-03') {
								$kredit = $nilai_pph_item;
								$keterangan = ($item_coa->no_coa == '2104-01-02') ? 'PPh 21' : 'PPh 23';
							} elseif ($item_coa->no_coa == $coa_bank) {
								$kredit = $total_payment;
							}

							$hasil_jurnal .= $generate_tr($no_jurnal, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_department, $nm_department, $item_coa->no_coa, $item_coa->nm_coa, $keterangan . ' - ' . $item_payment->no_doc, $debit, $kredit);
						}
					} else {
						// Sendigs Expense Report / General Expense (e.g. ER-2026-00031)
						$comp_resolved = $this->resolve_document_company($item_payment->no_doc, 'expense');
						$id_company = $comp_resolved['id_company'];
						$nm_company = $comp_resolved['nm_company'];
						$id_department = '';
						$nm_department = '';

						if (!empty($get_expense->departement)) {
							$id_department = $get_expense->departement;
							$nm_department = $get_expense->departement;
							$user_check = !empty($get_expense->nama) ? $get_expense->nama : (!empty($get_expense->created_by) ? $get_expense->created_by : '');
							if (!empty($user_check)) {
								$get_usr = $this->auditTrackQuery($this->db->get_where('users', ['username' => $user_check]), $this->db)->row();
								if (empty($get_usr)) {
									$get_usr = $this->auditTrackQuery($this->db->get_where('users', ['nm_lengkap' => $user_check]), $this->db)->row();
								}
								if (!empty($get_usr) && !empty($get_usr->department_id)) {
									$get_ms_dept = $this->auditTrackQuery($this->db->get_where('ms_department', ['id' => $get_usr->department_id]), $this->db)->row();
									if (!empty($get_ms_dept)) {
										$nm_department = $get_ms_dept->nama;
									}
								}
							}
						}

						// 1. Sisi DEBIT:
						// Jika EXPENSE BIASA (tanpa id_kasbon), debit langsung ke COA Biaya/Detail barang & jasa (BUKAN Hutang Expense 9999-99-99)
						$is_direct_expense = empty($get_expense->id_kasbon);
						$expense_details = [];
						// Bila approval sudah menjurnal Dr biaya / Cr 9999-99-99, Payment tinggal melunasi hutangnya.
						if ($is_direct_expense && count($this->auditTrackQuery($this->db->get_where('tr_jurnal', ['no_transaksi' => $item_payment->no_doc, 'jenis_transaksi' => 'Expense Report']), $this->db)->result_array()) > 0) {
							$is_direct_expense = false;
						}
						if ($is_direct_expense) {
							$expense_details = $this->auditTrackQuery($this->db->get_where('tr_expense_detail', ['no_doc' => $item_payment->no_doc]), $this->db)->result();
						}

						if ($is_direct_expense && !empty($expense_details)) {
							$arr_detail_coas = [];
							foreach ($expense_details as $dtl) {
								if (!empty($dtl->coa)) $arr_detail_coas[] = $dtl->coa;
							}
							$load_coas($arr_detail_coas);

							foreach ($expense_details as $dtl) {
								$coa_item = !empty($dtl->coa) ? $dtl->coa : '1304-01-01';
								$nm_item_coa = isset($coa_cache[$coa_item]) && $coa_cache[$coa_item] !== '' ? $coa_cache[$coa_item] : '';
								if (empty($nm_item_coa)) {
									$q_coa_acc = $this->auditTrackQuery($this->accounting->select('nama')->from('coa_master')->where('no_perkiraan', $coa_item)->get(), $this->accounting)->row();
									if (!empty($q_coa_acc)) {
										$nm_item_coa = $q_coa_acc->nama;
										$coa_cache[$coa_item] = $nm_item_coa;
									} else {
										$nm_item_coa = 'Biaya Expense';
									}
								}

								$debit_item = floatval(!empty($dtl->total_harga) && $dtl->total_harga > 0 ? $dtl->total_harga : $dtl->expense);
								if ($debit_item <= 0 && count($expense_details) == 1) {
									$debit_item = floatval($item_payment->jumlah);
								}

								$desc_detail = !empty($dtl->deskripsi) ? $dtl->deskripsi : (!empty($dtl->keterangan) ? $dtl->keterangan : (!empty($get_expense->informasi) ? $get_expense->informasi : ''));
								$keterangan = $item_payment->no_doc . (!empty($desc_detail) ? ' - ' . $desc_detail : '');

								$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_department, $nm_department, $coa_item, $nm_item_coa, $keterangan, $debit_item, 0);
							}
						} else {
							// Expense Report (ada Kasbon / Pelunasan Lebih Expense Reimburse)
							$coa_hutang = '9999-99-99';
							$nm_hutang  = 'Hutang Expense / Reimburse Karyawan';
							if (isset($coa_cache[$coa_hutang]) && $coa_cache[$coa_hutang] !== '') {
								$nm_hutang = $coa_cache[$coa_hutang];
							} else {
								$q_coa_acc = $this->auditTrackQuery($this->accounting->select('nama')->from('coa_master')->where('no_perkiraan', $coa_hutang)->get(), $this->accounting)->row();
								if (!empty($q_coa_acc)) {
									$nm_hutang = $q_coa_acc->nama;
								}
							}

							$debit = $item_payment->jumlah;
							$kredit = 0;
							$keterangan = 'Pelunasan Hutang Expense ' . $item_payment->no_doc . (!empty($get_expense->informasi) ? ' - ' . $get_expense->informasi : '');

							$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_department, $nm_department, $coa_hutang, $nm_hutang, $keterangan, $debit, $kredit);
						}

						// 2. Data PPh & PPN
						$row_tipe_pph = isset($pph_data[$item_payment->id]) ? $pph_data[$item_payment->id] : '';
						$coa_pph = ($row_tipe_pph == '23') ? '2104-01-03' : '2104-01-02';
						$nm_pph = ($row_tipe_pph == '23') ? 'PPh 23' : 'PPh 21';

						$nilai_ppn_item = isset($item_ppn_arr[$item_payment->id]) ? $item_ppn_arr[$item_payment->id] : $nilai_ppn;
						$nilai_pph_item = isset($item_pph_arr[$item_payment->id]) ? $item_pph_arr[$item_payment->id] : $nilai_pph;

						if (!empty($nilai_ppn_item)) {
							$nilai_ppn_item = is_numeric($nilai_ppn_item) ? floatval($nilai_ppn_item) : floatval(str_replace(',', '', $nilai_ppn_item));
						} else {
							$nilai_ppn_item = 0;
						}

						if (!empty($nilai_pph_item)) {
							$nilai_pph_item = is_numeric($nilai_pph_item) ? floatval($nilai_pph_item) : floatval(str_replace(',', '', $nilai_pph_item));
						} else {
							$nilai_pph_item = 0;
						}

						// 3. Jurnal PPN Masukan (Debit)
						if ($nilai_ppn_item > 0) {
							$coa_ppn = '1106-01-06';
							$nm_ppn = 'PPN';
							$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_department, $nm_department, $coa_ppn, $nm_ppn, 'PPN - ' . $item_payment->no_doc, $nilai_ppn_item, 0);
						}

						// 4. Jurnal Hutang PPh (Kredit)
						if ($nilai_pph_item > 0) {
							$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_department, $nm_department, $coa_pph, $nm_pph, $nm_pph . ' - ' . $item_payment->no_doc, 0, $nilai_pph_item);
						}
					}
				}
			} else if ($item_payment->tipe == 'direct_payment') {
				$get_direct_payment = $this->auditTrackQuery($this->db->get_where('tr_direct_payment', ['no_doc' => $item_payment->no_doc]), $this->db)->row();
				if (!$get_direct_payment) { $auditSummary['source_missing'] = true; }
				$get_penawaran = (!empty($get_direct_payment) && !empty($get_direct_payment->id_penawaran)) ? $this->auditTrackQuery($this->consultant->get_where('kons_tr_penawaran', ['id_quotation' => $get_direct_payment->id_penawaran]), $this->consultant)->row() : null;
				$get_spk_penawaran = (!empty($get_direct_payment) && !empty($get_direct_payment->id_spk_penawaran)) ? $this->auditTrackQuery($this->consultant->get_where('kons_tr_spk_penawaran', ['id_spk_penawaran' => $get_direct_payment->id_spk_penawaran]), $this->consultant)->row() : null;

				$comp_resolved = $this->resolve_document_company($item_payment->no_doc, 'direct_payment');
				$id_company = $comp_resolved['id_company'];
				$nm_company = $comp_resolved['nm_company'];

				$id_divisi = '';
				$nm_divisi = '';
				if (!empty($get_penawaran) && !empty($get_penawaran->id_divisi)) {
					$get_divisi = $this->auditTrackQuery($this->hris->get_where('divisions', ['id' => $get_penawaran->id_divisi]), $this->hris)->row();
					$id_divisi = $get_divisi->id ?? '';
					$nm_divisi = $get_divisi->name ?? '';
				}

				$get_kasbon_cons = $this->auditTrackQuery($this->consultant->get_where('kons_tr_kasbon_project_header', ['id' => $get_direct_payment->ids]), $this->consultant)->row();

				$get_kasbon_cons_detail = [];
				if ($get_kasbon_cons) {
					if ($get_kasbon_cons->tipe == '1') {
						$get_kasbon_cons_detail = $this->auditTrackQuery($this->consultant->select('a.*, a.nm_aktifitas as nm_biaya')->from('kons_tr_kasbon_project_subcont a')->where('a.id_header', $get_direct_payment->ids)->get(), $this->consultant)->result();
					} else if ($get_kasbon_cons->tipe == '2') {
						$get_kasbon_cons_detail = $this->auditTrackQuery($this->consultant->select('a.*, b.nm_biaya as nm_biaya, b.no_coa, b.nm_coa')->from('kons_tr_kasbon_project_akomodasi a')->join('kons_master_biaya b', 'b.id = a.id_item', 'left')->where('a.id_header', $get_direct_payment->ids)->get(), $this->consultant)->result();
					} else if ($get_kasbon_cons->tipe == '3') {
						$get_kasbon_cons_detail = $this->auditTrackQuery($this->consultant->select('a.*, b.nm_biaya as nm_biaya, b.no_coa, b.nm_coa')->from('kons_tr_kasbon_project_others a')->join('kons_master_biaya b', 'b.id = a.id_item', 'left')->where('a.id_header', $get_direct_payment->ids)->get(), $this->consultant)->result();
					} else if ($get_kasbon_cons->tipe == '4') {
						$get_kasbon_cons_detail = $this->auditTrackQuery($this->consultant->select('a.*, b.isu_lingkungan as nm_biaya, b.no_coa, b.nm_coa')->from('kons_tr_kasbon_project_lab a')->join('kons_master_lab b', 'b.id = a.id_item', 'left')->where('a.id_header', $get_direct_payment->ids)->get(), $this->consultant)->result();
					} else if ($get_kasbon_cons->tipe == '5') {
						$get_kasbon_cons_detail = $this->auditTrackQuery($this->consultant->select('a.*, b.nm_biaya as nm_biaya, b.no_coa, b.nm_coa')->from('kons_tr_kasbon_project_subcont_tenaga_ahli a')->join('kons_master_tenaga_ahli b', 'b.id = a.id_item', 'left')->where('a.id_header', $get_direct_payment->ids)->get(), $this->consultant)->result();
					} else {
						$get_kasbon_cons_detail = $this->auditTrackQuery($this->consultant->select('a.*, b.nm_biaya as nm_biaya, b.no_coa, b.nm_coa')->from('kons_tr_kasbon_project_subcont_perusahaan a')->join('kons_master_subcont_perusahaan b', 'b.id = a.id_item', 'left')->where('a.id_header', $get_direct_payment->ids)->get(), $this->consultant)->result();
					}
				}

				foreach ($get_kasbon_cons_detail as $item_detail) :
					$debit = (!empty($item_detail->total_pengajuan)) ? $item_detail->total_pengajuan : 0;
					$kredit = 0;
					$no_coa = (!empty($item_detail->no_coa)) ? $item_detail->no_coa : '5101-01-03';
					$nm_coa = (!empty($item_detail->nm_coa)) ? $item_detail->nm_coa : 'Biaya Pengeluaran Lainnya';
					$nm_biaya = (!empty($item_detail->nm_biaya)) ? $item_detail->nm_biaya : '';

					$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $no_coa, $nm_coa, $nm_biaya, $debit, $kredit);
				endforeach;

				$row_tipe_pph = isset($pph_data[$item_payment->id]) ? $pph_data[$item_payment->id] : '';
				$coa_pph = ($row_tipe_pph == '23') ? '2104-01-03' : '2104-01-02';

				$nilai_ppn_item = isset($item_ppn_arr[$item_payment->id]) ? $item_ppn_arr[$item_payment->id] : $nilai_ppn;
				$nilai_pph_item = isset($item_pph_arr[$item_payment->id]) ? $item_pph_arr[$item_payment->id] : $nilai_pph;

				$arr_coa_jurnal = [$coa_pph, '1106-01-06'];

				$get_coa_jurnal = $get_coa_list($arr_coa_jurnal);

				foreach ($get_coa_jurnal as $item_coa) :
					$no_coa = $item_coa->no_coa;
					$nm_coa = $item_coa->nm_coa;
					$debit = 0;
					$kredit = 0;
					$keterangan = $item_coa->nm_coa;

					if ($item_coa->no_coa == '2104-01-02' || $item_coa->no_coa == '2104-01-03') {
						$kredit = $nilai_pph_item;
						$keterangan = ($item_coa->no_coa == '2104-01-02') ? 'PPh 21' : 'PPh 23';
					} elseif ($item_coa->no_coa == '7201-01-04') {
						$debit = $bank_charge;
						$keterangan = 'Admin Charge';
					} elseif ($item_coa->no_coa == '1106-01-06') {
						$debit = $nilai_ppn_item;
						$keterangan = 'PPN';
					} elseif ($item_coa->no_coa == $coa_bank) {
						$kredit = $total_payment;
					}

					$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $no_coa, $nm_coa, $keterangan, $debit, $kredit);
				endforeach;
			} else if ($item_payment->tipe == 'petty_cash_hutang' || $item_payment->tipe == 'refill_pettycash' || strpos($item_payment->no_doc, 'RPC') === 0) {
				$nm_company = '';
				$pelaporan_id = '';

				if (strpos($item_payment->no_doc, 'PHP') === 0) {
					$get_petty_cash = $this->auditTrackQuery($this->db->get_where('tr_petty_cash_vuca_sustain', ['no_payment_hutang' => $item_payment->no_doc]), $this->db)->row();
					if (!$get_petty_cash) { $auditSummary['source_missing'] = true; }
					if (!empty($get_petty_cash)) {
						$nm_company = $get_petty_cash->company;
						$pelaporan_id = $get_petty_cash->pelaporan_id;
					}

					if (!empty($pelaporan_id)) {
						$id_company = '';
						$id_divisi = '';
						$nm_divisi = '';

						$get_company = $this->auditTrackQuery($this->hris->get_where('companies', ['name' => $nm_company]), $this->hris)->row();
						if (!empty($get_company)) {
							$id_company = $get_company->id;
						}

						$jumlah = $item_payment->jumlah;

						// Ambil detail expenses dari pencatatan petty cash
						$this->db->select('d.coa_code, d.pengeluaran, d.total, c.nama as coa_nama');
						$this->db->from('tr_pelaporan_petty_cash_detail pd');
						$this->db->join('tr_expense_petty_cash_detail d', 'd.pencatatan_id = pd.pencatatan_id');
						$this->db->join(DBACC . '.coa_master c', 'c.no_perkiraan = d.coa_code', 'left');
						$this->db->where('pd.pelaporan_id', $pelaporan_id);
						$expense_details = $this->auditTrackQuery($this->db->get(), $this->db)->result();

						// 1. Jurnal Expense (Debit)
						foreach ($expense_details as $detail) {
							$no_jurnal++;
							$hasil_jurnal .= $generate_tr($no_jurnal, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $detail->coa_code, $detail->coa_nama, $detail->pengeluaran, $detail->total, 0);
						}

						// 2. Jurnal Kas Kecil (Kredit)
						$no_jurnal++;
						$hasil_jurnal .= $generate_tr($no_jurnal, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, '1101-01-02', 'Kas Kecil', 'Kas Kecil', 0, $jumlah);

						if ($nilai_ppn > 0) {
							$nilai_ppn_item = isset($item_ppn_arr[$item_payment->id]) ? $item_ppn_arr[$item_payment->id] : $nilai_ppn;
							if ($nilai_ppn_item > 0) {
								$no_jurnal++;
								$hasil_jurnal .= $generate_tr($no_jurnal, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, '1106-01-06', 'PPN', 'PPN', $nilai_ppn_item, 0);
							}
						}
						if ($nilai_pph > 0) {
							$nilai_pph_item = isset($item_pph_arr[$item_payment->id]) ? $item_pph_arr[$item_payment->id] : $nilai_pph;
							if ($nilai_pph_item > 0) {
								$no_jurnal++;
								$hasil_jurnal .= $generate_tr($no_jurnal, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, '2104-01-02', 'PPh', 'PPh', 0, $nilai_pph_item);
							}
						}
					}
				} else if (strpos($item_payment->no_doc, 'RPC') === 0 || $item_payment->tipe == 'refill_pettycash') {
					$get_pelaporan = $this->auditTrackQuery($this->db->get_where('tr_pelaporan_petty_cash', ['no_pelaporan' => $item_payment->no_doc]), $this->db)->row();
					if (!$get_pelaporan) { $auditSummary['source_missing'] = true; }
					if (!empty($get_pelaporan)) {
						$nm_company = $get_pelaporan->company;
						$pelaporan_id = $get_pelaporan->id;
					}

					$id_company = '';
					$id_divisi = '';
					$nm_divisi = '';

					if (!empty($nm_company)) {
						$get_company = $this->auditTrackQuery($this->hris->get_where('companies', ['name' => $nm_company]), $this->hris)->row();
						if (!empty($get_company)) {
							$id_company = $get_company->id;
						}
					}

					$get_stm = $this->auditTrackQuery($this->hris->get_where('companies', ['name' => 'STM']), $this->hris)->row();
					$id_company_stm = !empty($get_stm) ? $get_stm->id : '';

					$jumlah = $item_payment->jumlah;

					// Expense details are omitted for RPC as per user request to only show Refill STM journals

					// 3. Refill Kas Kecil (Debit)
					$no_jurnal_refill++;
					$hasil_jurnal_refill .= $generate_tr_refill($no_jurnal_refill, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company_stm, 'STM', $id_divisi, $nm_divisi, '1101-01-02', 'Kas Kecil', 'Refill Kas Kecil', $jumlah, 0);
					$ttl_debit_refill += $jumlah;

					// 4. Bank (Kredit)
					$no_jurnal_refill++;
					$hasil_jurnal_refill .= $generate_tr_refill($no_jurnal_refill, null, $tgl_bayar_display, $tgl_bayar_value, $id_company_stm, 'STM', $id_divisi, $nm_divisi, (!empty($coa_bank) ? $coa_bank : '1101-02-09'), (!empty($nm_coa_bank) ? $nm_coa_bank : 'Bank STM'), (!empty($nm_bank) ? $nm_bank : 'Bank STM'), 0, $jumlah);
					$ttl_kredit_refill += $jumlah;
				}
			} else if ($item_payment->tipe == 'periodik') {
				$get_rutin = $this->auditTrackQuery($this->db->get_where('tr_pengajuan_rutin', ['no_doc' => periodik_batch_no($this->db, $item_payment->no_doc)]), $this->db)->row();
				if (!$get_rutin) { $auditSummary['source_missing'] = true; }

				$id_divisi = '';
				$nm_divisi = '';
				$idd_company = '';

				if (!empty($get_rutin) && !empty($get_rutin->departement)) {
					$get_department = $this->auditTrackQuery($this->hris->get_where('departments', ['id' => $get_rutin->departement]), $this->hris)->row();
					$id_divisi = $get_department->id ?? '';
					$nm_divisi = $get_department->name ?? '';
					$idd_company = $get_department->company_id ?? '';
				}

				if (empty($id_divisi) && !empty($get_rutin->created_by)) {
					$this->db->select('a.department_id');
					$this->db->from('users a');
					$this->db->where('a.id_user', $get_rutin->created_by);
					$get_user = $this->auditTrackQuery($this->db->get(), $this->db)->row();
					if (!empty($get_user->department_id)) {
						$get_department = $this->auditTrackQuery($this->hris->get_where('departments', ['id' => $get_user->department_id]), $this->hris)->row();
						$id_divisi = $get_department->id ?? '';
						$nm_divisi = $get_department->name ?? '';
						$idd_company = $get_department->company_id ?? '';
					}
				}

				$id_company = '';
				$nm_company = '';
				$target_comp_id = '';
				if ($idd_company == 'COM003') {
					$target_comp_id = '7'; // STM
				} else if ($idd_company == 'COM004') {
					$target_comp_id = '2'; // Calibration
				} else if ($idd_company == 'COM006') {
					$target_comp_id = '3'; // Sustain
				} else if ($idd_company == 'COM012') {
					$target_comp_id = '4'; // Vuca
				}
				$override = company_override($item_payment->no_doc);
				if ($override) {
					$target_comp_id = $override['id'];
				}

				if ($target_comp_id !== '') {
					if (!isset($company_cache[$target_comp_id])) {
						$company_cache[$target_comp_id] = $this->auditTrackQuery($this->consultant->get_where('kons_tr_company', ['id' => $target_comp_id]), $this->consultant)->row();
					}
					$get_company = $company_cache[$target_comp_id];
					$id_company = (!empty($get_company)) ? $get_company->id : '';
					$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';
				}

				$get_rutin_detail = $this->auditTrackQuery($this->db->get_where('tr_pengajuan_rutin_detail', [periodik_doc_key($item_payment->no_doc)['col'] => $item_payment->no_doc]), $this->db)->result();

				if (!empty($get_rutin_detail)) {
					$coas_to_load = [];
					foreach ($get_rutin_detail as $item_detail) {
						if (!empty($item_detail->coa)) {
							$coas_to_load[] = $item_detail->coa;
						}
					}
					$load_coas($coas_to_load);

					foreach ($get_rutin_detail as $item_detail) {
						$no_coa = $item_detail->coa;
						$nm_coa = (isset($coa_cache[$no_coa]) && $coa_cache[$no_coa] !== '') ? $coa_cache[$no_coa] : $item_detail->nama;
						$keterangan = !empty($item_detail->nama) ? $item_detail->nama : $nm_coa;
						$debit = $item_detail->nilai;
						$kredit = 0;

						$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $no_coa, $nm_coa, $keterangan, $debit, $kredit);
					}
				} else {
					$debit = $item_payment->jumlah;
					$kredit = 0;
					$no_coa = '2103-01-07';
					$load_coas([$no_coa]);
					$nm_coa = (isset($coa_cache[$no_coa]) && $coa_cache[$no_coa] !== '') ? $coa_cache[$no_coa] : 'Hutang Asuransi BPJS Ketenagakerjaan';
					$keterangan = !empty($item_payment->keterangan) ? $item_payment->keterangan : $nm_coa;

					$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $no_coa, $nm_coa, $keterangan, $debit, $kredit);
				}

				$row_tipe_pph = isset($pph_data[$item_payment->id]) ? $pph_data[$item_payment->id] : '';
				$coa_pph = ($row_tipe_pph == '23') ? '2104-01-03' : '2104-01-02';

				$nilai_ppn_item = isset($item_ppn_arr[$item_payment->id]) ? $item_ppn_arr[$item_payment->id] : $nilai_ppn;
				$nilai_pph_item = isset($item_pph_arr[$item_payment->id]) ? $item_pph_arr[$item_payment->id] : $nilai_pph;

				$arr_coa_jurnal = ['1106-01-06', $coa_pph];
				$get_coa_jurnal = $get_coa_list($arr_coa_jurnal);

				foreach ($get_coa_jurnal as $item_coa) {
					$debit = 0;
					$kredit = 0;
					$keterangan = $item_coa->nm_coa;

					if ($item_coa->no_coa == '1106-01-06') {
						$debit = $nilai_ppn_item;
						$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $item_coa->no_coa, $item_coa->nm_coa, 'PPN', $debit, $kredit);
					} elseif ($item_coa->no_coa == '2104-01-02' || $item_coa->no_coa == '2104-01-03') {
						$kredit = $nilai_pph_item;
						$keterangan = ($item_coa->no_coa == '2104-01-02') ? 'PPh 21' : 'PPh 23';
						$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $item_coa->no_coa, $item_coa->nm_coa, $keterangan, $debit, $kredit);
					}
				}
			} else {
				$get_non_po = $this->auditTrackQuery($this->db->get_where('tr_pr_non_po', ['no_non_po' => $item_payment->no_doc]), $this->db)->row();

				if (!empty($get_non_po)) {
					$arr_coa_jurnal = ['1103-01-04', '7201-01-04'];
					if (!empty($coa_bank)) {
						array_push($arr_coa_jurnal, $coa_bank);
					}
					$id_company = '';
					$nm_company = '';
					$id_divisi = '';
					$nm_divisi = '';

					// Get division from user
					$this->db->select('a.department_id');
					$this->db->from('users a');
					$this->db->where('a.id_user', $get_non_po->created_by);
					$get_user = $this->auditTrackQuery($this->db->get(), $this->db)->row();

					if (!empty($get_user) && !empty($get_user->department_id)) {
						$get_department = $this->auditTrackQuery($this->hris->get_where('departments', ['id' => $get_user->department_id]), $this->hris)->row();
						$id_divisi = $get_department->id ?? '';
						$nm_divisi = $get_department->name ?? '';
					}
					// Note: the original script does not loop and generate HTML for this case. We leave it empty as original.

					$get_pr_details = $this->auditTrackQuery($this->db->get_where('rutin_non_planning_detail', ['no_pr' => $get_non_po->no_pr]), $this->db)->result();
					$total_pr_amount = 0;
					foreach ($get_pr_details as $item_detail) {
						$total_pr_amount += ($item_detail->qty * $item_detail->harga);
					}

					if (strtolower(trim((string) $get_non_po->jenis_pr)) === 'pr asset') {
						// PR Asset tidak ada di rutin_non_planning_detail; COA tersimpan di header PR Asset.
						$asset_header = $this->auditTrackQuery($this->db->get_where('tran_pr_header', ['no_pr' => $get_non_po->no_pr]), $this->db)->row();
						$asset_items = $this->auditTrackQuery($this->db->get_where('tran_pr_detail', ['no_pr' => $get_non_po->no_pr]), $this->db)->result();
						$no_coa = trim((string) ($asset_header->no_coa ?? ''));
						$load_coas([$no_coa]);
						$nm_coa = $coa_cache[$no_coa] ?? '';
						if ($no_coa === '' || $nm_coa === '') {
							throw new DomainException('COA PR Asset ' . $get_non_po->no_pr . ' (' . $item_payment->no_doc . ') kosong atau tidak terdaftar.');
						}
						$keterangan = implode(', ', array_filter(array_column($asset_items, 'nm_barang'))) ?: $nm_coa;
						$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $no_coa, $nm_coa, $keterangan, $item_payment->jumlah, 0);
					} elseif (strtolower(trim((string) $get_non_po->jenis_pr)) === 'pr stok') {
						// Barang PR Stok tidak ada di rutin_non_planning_detail; COA diambil dari master barang.
						require_once __DIR__ . '/../libraries/Stock_dpm_journal.php';
						$this->db->select('d.id_material, d.propose_purchase, d.price_ref, a.stock_name, a.no_coa');
						$this->db->from('material_planning_base_on_produksi h');
						$this->db->join('material_planning_base_on_produksi_detail d', 'd.so_number = h.so_number');
						$this->db->join('accessories a', 'a.id = d.id_material', 'left');
						$this->db->where('h.id', $get_non_po->id_pr);
						$this->db->order_by('d.id');
						$stock_items = $this->auditTrackQuery($this->db->get(), $this->db)->result();
						$load_coas(array_map('trim', array_column($stock_items, 'no_coa')));

						foreach (Stock_dpm_journal::lines($item_payment->no_doc, $stock_items, $coa_cache, $item_payment->jumlah) as $line) {
							$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $line['coa'], $line['nm_coa'], $line['keterangan'], $line['debit'], 0);
						}
					} elseif (!empty($get_pr_details) && $total_pr_amount > 0) {
						$coas_to_load = [];
						foreach ($get_pr_details as $item_detail) {
							if (!empty($item_detail->coa)) $coas_to_load[] = $item_detail->coa;
						}
						$load_coas($coas_to_load);

						foreach ($get_pr_details as $item_detail) {
							$no_coa = $item_detail->coa ?: '1103-01-04'; // Default if empty
							$nm_coa = (isset($coa_cache[$no_coa]) && $coa_cache[$no_coa] !== '') ? $coa_cache[$no_coa] : $item_detail->nm_barang;
							
							$proportional_debit = (($item_detail->qty * $item_detail->harga) / $total_pr_amount) * $item_payment->jumlah;
							$keterangan = !empty($item_detail->nm_barang) ? $item_detail->nm_barang : $nm_coa;
							
							$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $no_coa, $nm_coa, $keterangan, $proportional_debit, 0);
						}
					} else {
						// Fallback if no detail
						$no_coa = '1103-01-04';
						$load_coas([$no_coa]);
						$nm_coa = (isset($coa_cache[$no_coa]) && $coa_cache[$no_coa] !== '') ? $coa_cache[$no_coa] : 'Uang Muka Pembelian';
						$keterangan = !empty($item_payment->keterangan) ? $item_payment->keterangan : $nm_coa;
						$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $no_coa, $nm_coa, $keterangan, $item_payment->jumlah, 0);
					}

					// Tambahkan jurnal PPN & PPh
					$row_tipe_pph = isset($pph_data[$item_payment->id]) ? $pph_data[$item_payment->id] : '';
					$coa_pph = ($row_tipe_pph == '23') ? '2104-01-03' : '2104-01-02';

					$nilai_ppn_item = isset($item_ppn_arr[$item_payment->id]) ? $item_ppn_arr[$item_payment->id] : $nilai_ppn;
					$nilai_pph_item = isset($item_pph_arr[$item_payment->id]) ? $item_pph_arr[$item_payment->id] : $nilai_pph;

					if (!empty($nilai_ppn_item)) {
						$nilai_ppn_item = is_numeric($nilai_ppn_item) ? floatval($nilai_ppn_item) : floatval(str_replace(',', '', $nilai_ppn_item));
					} else {
						$nilai_ppn_item = 0;
					}

					if (!empty($nilai_pph_item)) {
						$nilai_pph_item = is_numeric($nilai_pph_item) ? floatval($nilai_pph_item) : floatval(str_replace(',', '', $nilai_pph_item));
					} else {
						$nilai_pph_item = 0;
					}

					$arr_coa_jurnal = ['1106-01-06', $coa_pph];
					$get_coa_jurnal = $get_coa_list($arr_coa_jurnal);

					foreach ($get_coa_jurnal as $item_coa) {
						$debit = 0;
						$kredit = 0;
						$keterangan = $item_coa->nm_coa;

						if ($item_coa->no_coa == '1106-01-06' && $nilai_ppn_item > 0) {
							$debit = $nilai_ppn_item;
							$keterangan = 'PPN';
						} elseif (($item_coa->no_coa == '2104-01-02' || $item_coa->no_coa == '2104-01-03') && $nilai_pph_item > 0) {
							$kredit = $nilai_pph_item;
							$keterangan = ($item_coa->no_coa == '2104-01-02') ? 'PPh 21' : 'PPh 23';
						}
						
						if ($debit > 0 || $kredit > 0) {
							$hasil_jurnal .= $generate_tr($no_jurnal++, $item_ref_id, $tgl_bayar_display, $tgl_bayar_value, $id_company, $nm_company, $id_divisi, $nm_divisi, $item_coa->no_coa, $item_coa->nm_coa, $keterangan, $debit, $kredit);
						}
					}
					// Note: the original script does not loop and generate HTML for this case. We leave it empty as original.
				}
			}

			if ($is_first) {
				$first_id_company = isset($id_company) ? $id_company : '';
				$first_nm_company = isset($nm_company) ? $nm_company : '';
				$first_id_divisi = isset($id_divisi) ? $id_divisi : '';
				$first_nm_divisi = isset($nm_divisi) ? $nm_divisi : '';

				if (empty($first_id_divisi) && isset($id_department)) $first_id_divisi = $id_department;
				if (empty($first_nm_divisi) && isset($nm_department)) $first_nm_divisi = $nm_department;
				if (empty($first_id_divisi) && isset($id_div)) $first_id_divisi = $id_div;
				if (empty($first_nm_divisi) && isset($nm_div)) $first_nm_divisi = $nm_div;

				$is_first = false;
			}
			$no++;
		endforeach;

		if ($collect) {
			if (empty($auditSummary['queries_ok']) || !empty($auditSummary['source_missing'])) {
				throw new DomainException('Sumber jurnal salah satu dokumen tidak tersedia.');
			}
			return $transferRows;
		}
		$consolidated = true;
		if (!$is_refill_pettycash && $is_all_petty_cash_hutang === false) {
			$debit_admin = ($admin_charge_bearer === 'recipient') ? 0 : $bank_charge;
			if ($debit_admin > 0) {
				$hasil_jurnal .= $generate_tr($no_jurnal++, null, $tgl_bayar_display, $tgl_bayar_value, $first_id_company, $first_nm_company, $first_id_divisi, $first_nm_divisi, '7201-01-04', 'Admin Charge', 'Admin Charge', $debit_admin, 0);
			}
			if (!empty($coa_bank) && $payment_bank > 0) {
				if ($bank_charge > 0) {
					$nominal_bank_utama = ($totals !== null) ? self::payment_decimal(max(0, self::payment_cents($payment_bank) - $totals['admin'])) : (($admin_charge_bearer === 'recipient') ? ($total_payment - $bank_charge) : $total_payment);
					if ($nominal_bank_utama > 0) {
						$hasil_jurnal .= $generate_tr($no_jurnal++, null, $tgl_bayar_display, $tgl_bayar_value, $first_id_company, $first_nm_company, $first_id_divisi, $first_nm_divisi, $coa_bank, $nm_coa_bank, $nm_bank, 0, $nominal_bank_utama);
					}
					$hasil_jurnal .= $generate_tr($no_jurnal++, null, $tgl_bayar_display, $tgl_bayar_value, $first_id_company, $first_nm_company, $first_id_divisi, $first_nm_divisi, $coa_bank, $nm_coa_bank, $nm_bank, 0, $bank_charge);
				} else {
					$hasil_jurnal .= $generate_tr($no_jurnal++, null, $tgl_bayar_display, $tgl_bayar_value, $first_id_company, $first_nm_company, $first_id_divisi, $first_nm_divisi, $coa_bank, $nm_coa_bank, $nm_bank, 0, $payment_bank);
				}
			}
		} elseif ($is_all_petty_cash_hutang) {
			if ($bank_charge > 0) {
				$hasil_jurnal .= $generate_tr($no_jurnal++, null, $tgl_bayar_display, $tgl_bayar_value, $first_id_company, $first_nm_company, $first_id_divisi, $first_nm_divisi, '7201-01-04', 'Admin Charge', 'Admin Charge', $bank_charge, 0);
			}
		}

		$response = [
			'preview_error' => !empty($auditSummary['queries_ok']) && empty($auditSummary['source_missing']) ? '' : 'Preview jurnal gagal dimuat atau data sumber tidak tersedia.',
			'hasil_jurnal' => $hasil_jurnal,
			'hasil_jurnal_refill' => $hasil_jurnal_refill,
			'ttl_debit' => $ttl_debit,
			'ttl_kredit' => $ttl_kredit,
			'ttl_debit_refill' => $ttl_debit_refill,
			'ttl_kredit_refill' => $ttl_kredit_refill,
			'is_all_petty_cash_hutang' => $is_all_petty_cash_hutang,
			'is_refill_pettycash' => $is_refill_pettycash
		];

		echo json_encode($response);
	}

	public function generate_id_invoice_jurnal($nomor)
	{
		$Ym             = date('ym');
		$srcMtr            = "SELECT MAX(no_jurnal) as maxP FROM tr_jurnal WHERE no_jurnal LIKE '%" . int_to_roman(date('m')) . "-" . date('-y') . "%' ";
		$resultMtr        = $this->db->query($srcMtr)->result_array();
		$angkaUrut2        = $resultMtr[0]['maxP'];
		$urutan2        = (int)substr($angkaUrut2, 0, 5);
		$urutan2 = $urutan2 + $nomor;
		$urut2            = sprintf('%05s', $urutan2);
		$kode_trans        = $urut2 . '-AJV-' . int_to_roman(date('m')) . '-' . date('y');

		return $kode_trans;
	}

	public function check_transport_payment($id_payment)
	{
		$this->db->select('a.*');
		$this->db->from('payment_approve a');
		$this->db->join('tr_transport_req b', 'b.no_doc = a.no_doc');
		$this->db->where_in('a.id', $id_payment);
		$get_transport = $this->db->get()->result();

		$result = (!empty($get_transport)) ? 1 : 0;

		return $result;
	}

	public function jurnal_refill_petty_cash($id_payment, $id_bank = null)
	{
		$this->db->select('a.*');
		$this->db->from('payment_approve a');
		$this->db->join('tr_transport_req b', 'b.no_doc = a.no_doc');
		$this->db->join('users c', 'c.nm_lengkap = a.created_by');
		$this->db->where_in('a.id', $id_payment);
		$this->db->group_by('a.id');
		$get_transport_val = $this->db->get()->result();

		return $get_transport_val;
	}

	public function set_jurnal_refill(&$auditSummary = null)
	{
		$auditSummary = array('queries_ok' => true, 'row_count' => 0);
		$this->auditReadState =& $auditSummary;
		$post = $this->input->post();

		$id_payment = $post['id_payment'];
		$bank = $post['bank'];

		$hasil = '';

		$this->db->select('a.*');
		$this->db->from('payment_approve a');
		$this->db->where_in('a.id', explode(',', $id_payment));
		$get_payment = $this->auditTrackQuery($this->db->get(), $this->db)->result();
		$auditSummary['row_count'] = count($get_payment);

		$ttl_debit = 0;
		$ttl_kredit = 0;

		foreach ($get_payment as $item_payment) {
			if ($item_payment->tipe == 'transportasi' || $item_payment->tipe == 'transport') {
				$this->db->select('b.title_id');
				$this->db->from('tr_transport_req a');
				$this->db->join('users b', 'b.nm_lengkap = a.created_by');
				$this->db->where('a.no_doc', $item_payment->no_doc);
				$get_check_transport_title_user = $this->auditTrackQuery($this->db->get(), $this->db)->row();
				if (!$get_check_transport_title_user) { $auditSummary['source_missing'] = true; }

				$id_divisi = '';
				$nm_divisi = '';

				if ($get_check_transport_title_user->title_id == 'TIT009') {
					$arr_coa_jurnal_refill = ['1010-10-2'];

					$this->hris->select('a.id as id_title, a.name as nm_title');
					$this->hris->from('titles a');
					$this->hris->where('a.id', $get_check_transport_title_user->title_id);
					$get_titles = $this->auditTrackQuery($this->hris->get(), $this->hris)->row();

					$id_divisi = (!empty($get_titles)) ? $get_titles->id_title : '';
					$nm_divisi = (!empty($get_titles)) ? $get_titles->nm_title : '';

					$nm_bank = '';

					if (!empty($bank)) {
						$this->db->select('a.rekening, a.nama, a.coa_bank, b.nama_bank as nm_bank');
						$this->db->from('ms_bank a');
						$this->db->join('list_bank b', 'b.id = a.bank', 'left');
						$this->db->where('a.id', $bank);
						$get_bank = $this->auditTrackQuery($this->db->get(), $this->db)->row();

						$nm_bank = $get_bank->rekening . ' a/n ' . $get_bank->nm_bank;

						$arr_coa_jurnal_refill[] = $get_bank->coa_bank;
					}

					$this->accounting->select('a.no_perkiraan as no_coa, a.nama as nm_coa');
					$this->accounting->from('coa_master a');
					$this->accounting->where_in('a.no_perkiraan', $arr_coa_jurnal_refill);
					$get_coa_jurnal_refill = $this->auditTrackQuery($this->accounting->get(), $this->accounting)->result();

					$no_jurnal = 0;
					foreach ($get_coa_jurnal_refill as $item_coa) {
						$no_jurnal++;

						$debit = 0;
						$kredit = 0;

						$keterangan = 'Refill Pettycash - ' . $item_payment->no_doc;
						if ($item_coa->no_coa == '1010-10-2') {
							$debit = $item_payment->jumlah;
						} else {
							$kredit = $item_payment->jumlah;
							$keterangan = $nm_bank . ' - ' . $item_payment->no_doc;
						}

						$this->consultant->select('a.id, a.nm_company');
						$this->consultant->from('kons_tr_company a');
						$this->consultant->where('a.id', 4);
						$get_company = $this->auditTrackQuery($this->consultant->get(), $this->consultant)->row();

						$id_company = (!empty($get_company)) ? $get_company->id : '';
						$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';

						$hasil .= '<tr>';

						$hasil .= '<td class="text-center">';
						$hasil .= date('d F Y');
						$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
						$hasil .= '</td>';

						$hasil .= '<td class="text-center">';
						$hasil .= $nm_company;
						$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][id_company]" value="' . $id_company . '">';
						$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][nm_company]" value="' . $nm_company . '">';
						$hasil .= '</td>';

						$hasil .= '<td class="text-center">';
						$hasil .= $nm_divisi;
						$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][id_divisi]" value="' . $id_divisi . '">';
						$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][nm_divisi]" value="' . $nm_divisi . '">';
						$hasil .= '</td>';

						$hasil .= '<td class="text-center">';
						$hasil .= $item_coa->no_coa;
						$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][no_coa]" value="' . $item_coa->no_coa . '">';
						$hasil .= '</td>';

						$hasil .= '<td class="text-center">';
						$hasil .= $item_coa->nm_coa;
						$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][nm_coa]" value="' . $item_coa->nm_coa . '">';
						$hasil .= '</td>';

						$hasil .= '<td class="text-center">';
						$hasil .= $keterangan;
						$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][keterangan]" value="' . $keterangan . '">';
						$hasil .= '</td>';

						$hasil .= '<td class="text-right">';
						$hasil .= number_format($debit);
						$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][debit]" value="' . $debit . '">';
						$hasil .= '</td>';

						$hasil .= '<td class="text-right">';
						$hasil .= number_format($kredit);
						$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][kredit]" value="' . $kredit . '">';
						$hasil .= '</td>';

						$hasil .= '</tr>';

						$ttl_debit += $debit;
						$ttl_kredit += $kredit;
					}
				}
			}
		}

		$response = [
			'hasil' => $hasil,
			'ttl_debit' => $ttl_debit,
			'ttl_kredit' => $ttl_kredit
		];

		echo json_encode($response);
	}

	public function refresh_list()
	{
		try {
			if (!$this->db->trans_begin()) { throw new RuntimeException('Payment reset transaction unavailable'); }
			$this->lock_payment_selection($this->auth->user_id());
			$this->selectionQuery($this->db->delete('tr_choosed_payment', array('id_user' => $this->auth->user_id())));
			if (!$this->db->trans_status() || !$this->db->trans_commit()) { throw new RuntimeException('Payment reset commit failed'); }
			return true;
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			return false;
		}
	}

	public function get_server_side_payment_list_pr(&$auditSummary = null)
	{
		$auditSummary = array('queries_ok' => true, 'row_count' => 0);
		$post = $this->input->post();

		$draw   = isset($post['draw']) ? intval($post['draw']) : 0;
		$length = isset($post['length']) ? intval($post['length']) : 10;
		$start  = isset($post['start']) ? intval($post['start']) : 0;
		$search = isset($post['search']['value']) ? trim($post['search']['value']) : '';
		$order  = isset($post['order']) ? $post['order'] : [];

		$where_sql = "a.status = 2 AND b.exp_inv_po = 1 AND a.id_payment IS NOT NULL AND a.id_payment <> ''";

		$sql_total = "SELECT COUNT(DISTINCT a.id) as total FROM payment_approve a JOIN tr_expense b ON b.no_doc = a.no_doc WHERE {$where_sql}";
		$recordsTotal = (int) $this->auditReadQuery($this->db->query($sql_total), $auditSummary)->row()->total;

		$search_sql = "";
		if (!empty($search)) {
			$escaped_search = $this->db->escape_like_str($search);
			$search_sql = " AND (
				a.id_payment LIKE '%{$escaped_search}%' OR
				a.no_doc LIKE '%{$escaped_search}%' OR
				a.nm_supplier LIKE '%{$escaped_search}%' OR
				a.keterangan_pembayaran LIKE '%{$escaped_search}%'
			)";
		}

		$final_where = $where_sql . $search_sql;

		$sql_filtered = "SELECT COUNT(DISTINCT a.id) as total FROM payment_approve a JOIN tr_expense b ON b.no_doc = a.no_doc WHERE {$final_where}";
		$recordsFiltered = (int) $this->auditReadQuery($this->db->query($sql_filtered), $auditSummary)->row()->total;

		$sort_cols = [
			0 => 'a.id_payment',
			1 => 'a.no_doc',
			2 => 'a.tgl_bayar',
			3 => 'a.nm_supplier',
			4 => 'a.payment_bank',
			5 => 'a.keterangan_pembayaran'
		];

		$order_by = "ORDER BY a.tgl_bayar DESC, a.id DESC";
		if (!empty($order) && isset($sort_cols[$order[0]['column']])) {
			$dir = (strtolower($order[0]['dir']) === 'asc') ? 'ASC' : 'DESC';
			$order_by = "ORDER BY " . $sort_cols[$order[0]['column']] . " " . $dir;
		}

		$limit_clause = "";
		if ($length != -1) {
			$limit_clause = "LIMIT " . intval($start) . ", " . intval($length);
		}

		$sql_data = "
			SELECT a.*
			FROM payment_approve a
			JOIN tr_expense b ON b.no_doc = a.no_doc
			WHERE {$final_where}
			GROUP BY a.id
			{$order_by}
			{$limit_clause}
		";

		$query_data = $this->auditReadQuery($this->db->query($sql_data), $auditSummary)->result();

		$hasil = [];
		foreach ($query_data as $item) {
			$opt = '<a href="' . base_url('pembayaran_material/view_payment_new/' . $item->id_payment) . '" target="_blank" class="btn btn-sm btn-info view" title="View Request Payment"><i class="fa fa-eye"></i></a>'
				. (function_exists('activity_history_link') ? activity_history_link($item->id_payment, 'btn btn-sm btn-default') : '');
			if (!empty($item->link_doc)) {
				$docs = [];
				$decoded = json_decode($item->link_doc, true);
				if (is_array($decoded)) {
					$docs = $decoded;
				} else if (strpos($item->link_doc, ',') !== false) {
					$docs = explode(',', $item->link_doc);
				} else {
					$docs = [$item->link_doc];
				}
				foreach ($docs as $doc_item) {
					$doc_item = trim($doc_item);
					if (!empty($doc_item) && file_exists('assets/expense/' . $doc_item)) {
						$opt .= '<a href="' . base_url('assets/expense/' . $doc_item) . '" target="_blank" class="btn btn-sm btn-primary" style="margin-left: 5px;" title="Unduh Bukti Bayar (' . htmlspecialchars($doc_item) . ')"><i class="fa fa-download"></i></a>';
					}
				}
			}

			$hasil[] = [
				'no_payment'  => $item->id_payment,
				'no_doc'      => $item->no_doc,
				'tgl_bayar'   => !empty($item->tgl_bayar) ? date('d F Y', strtotime($item->tgl_bayar)) : '-',
				'supplier'    => !empty($item->nm_supplier) ? $item->nm_supplier : '-',
				'nilai_bayar' => number_format($item->payment_bank, 2),
				'keterangan'  => $item->keterangan_pembayaran,
				'option'      => $opt
			];
		}

		$auditSummary['row_count'] = count($hasil);
		echo json_encode([
			'draw'            => $draw,
			'recordsTotal'    => $recordsTotal,
			'recordsFiltered' => $recordsFiltered,
			'data'            => $hasil
		]);
	}

	public function get_server_side_payment_list_non_pr(&$auditSummary = null)
	{
		$auditSummary = array('queries_ok' => true, 'row_count' => 0);
		$post = $this->input->post();

		$draw   = isset($post['draw']) ? intval($post['draw']) : 0;
		$length = isset($post['length']) ? intval($post['length']) : 10;
		$start  = isset($post['start']) ? intval($post['start']) : 0;
		$search = isset($post['search']['value']) ? trim($post['search']['value']) : '';
		$order  = isset($post['order']) ? $post['order'] : [];

		$base_grouped_sql = "
			SELECT 
				COALESCE(NULLIF(a.id_payment, ''), a.id) as no_payment,
				GROUP_CONCAT(DISTINCT a.no_doc ORDER BY a.id ASC SEPARATOR ', ') as no_doc,
				MAX(a.tgl_bayar) as tgl_bayar,
				SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(CASE WHEN a.id LIKE 'RPA-%' THEN NULLIF(a.nm_supplier, '') END, NULLIF(a.created_by, ''), a.nm_supplier, '-') ORDER BY a.id ASC SEPARATOR '|||'), '|||', 1) as requestor,
				COALESCE(NULLIF(MAX(a.payment_bank), 0), SUM(a.jumlah), 0) as nilai_bayar,
				MAX(a.keterangan_pembayaran) as keterangan,
				GROUP_CONCAT(DISTINCT a.link_doc SEPARATOR ',') as link_docs
			FROM payment_approve a
			LEFT JOIN tr_expense b ON b.no_doc = a.no_doc
			WHERE a.status = 2 AND a.no_doc NOT LIKE '%INV-%' AND a.no_doc NOT LIKE '%PI-____-__-%' AND a.id_payment IS NOT NULL
			GROUP BY COALESCE(NULLIF(a.id_payment, ''), a.id)
		";

		$sql_total = "SELECT COUNT(*) as total FROM ({$base_grouped_sql}) as grouped_base";
		$recordsTotal = (int) $this->auditReadQuery($this->db->query($sql_total), $auditSummary)->row()->total;

		$search_sql = "";
		if (!empty($search)) {
			$escaped_search = $this->db->escape_like_str($search);
			$search_sql = " WHERE (
				grouped.no_payment LIKE '%{$escaped_search}%' OR
				grouped.no_doc LIKE '%{$escaped_search}%' OR
				grouped.requestor LIKE '%{$escaped_search}%' OR
				grouped.keterangan LIKE '%{$escaped_search}%'
			)";
		}

		$sql_filtered = "SELECT COUNT(*) as total FROM ({$base_grouped_sql}) as grouped {$search_sql}";
		$recordsFiltered = (int) $this->auditReadQuery($this->db->query($sql_filtered), $auditSummary)->row()->total;

		$sort_cols = [
			0 => 'grouped.no_payment',
			1 => 'grouped.no_doc',
			2 => 'grouped.tgl_bayar',
			3 => 'grouped.requestor',
			4 => 'grouped.nilai_bayar',
			5 => 'grouped.keterangan'
		];

		$order_by = "ORDER BY grouped.tgl_bayar DESC, grouped.no_payment DESC";
		if (!empty($order) && isset($sort_cols[$order[0]['column']])) {
			$dir = (strtolower($order[0]['dir']) === 'asc') ? 'ASC' : 'DESC';
			$order_by = "ORDER BY " . $sort_cols[$order[0]['column']] . " " . $dir;
		}

		$limit_clause = "";
		if ($length != -1) {
			$limit_clause = "LIMIT " . intval($start) . ", " . intval($length);
		}

		$sql_data = "
			SELECT grouped.*
			FROM ({$base_grouped_sql}) as grouped
			{$search_sql}
			{$order_by}
			{$limit_clause}
		";

		$query_data = $this->auditReadQuery($this->db->query($sql_data), $auditSummary)->result();

		$hasil = [];
		foreach ($query_data as $item) {
			$no_payment  = !empty($item->no_payment) ? $item->no_payment : (!empty($item->id_payment) ? $item->id_payment : ($item->id ?? '-'));
			$no_doc      = !empty($item->no_doc) ? $item->no_doc : '-';
			$tgl_bayar   = !empty($item->tgl_bayar) ? date('d F Y', strtotime($item->tgl_bayar)) : '-';
			$requestor   = !empty($item->requestor) ? $item->requestor : (!empty($item->created_by) ? $item->created_by : ($item->nm_supplier ?? '-'));
			$nilai_bayar = isset($item->nilai_bayar) ? (float) $item->nilai_bayar : (!empty($item->jumlah) ? (float) $item->jumlah : (float) ($item->payment_bank ?? 0));
			$keterangan  = !empty($item->keterangan) ? $item->keterangan : ($item->keterangan_pembayaran ?? '');
			$link_docs   = !empty($item->link_docs) ? $item->link_docs : ($item->link_doc ?? '');

			$opt = '<a href="' . base_url('pembayaran_material/view_payment_new/' . $no_payment) . '" target="_blank" class="btn btn-sm btn-info view" title="View Request Payment"><i class="fa fa-eye"></i></a>'
				. (function_exists('activity_history_link') ? activity_history_link($no_payment, 'btn btn-sm btn-default') : '');
			if (!empty($link_docs)) {
				$docs = [];
				$exploded = explode(',', $link_docs);
				foreach ($exploded as $raw_doc) {
					$raw_doc = trim($raw_doc);
					$decoded = json_decode($raw_doc, true);
					if (is_array($decoded)) {
						$docs = array_merge($docs, $decoded);
					} else if (!empty($raw_doc)) {
						$docs[] = $raw_doc;
					}
				}
				$docs = array_unique($docs);
				foreach ($docs as $doc_item) {
					$doc_item = trim($doc_item);
					if (!empty($doc_item) && file_exists('assets/expense/' . $doc_item)) {
						$opt .= '<a href="' . base_url('assets/expense/' . $doc_item) . '" target="_blank" class="btn btn-sm btn-primary" style="margin-left: 5px;" title="Unduh Bukti Bayar (' . htmlspecialchars($doc_item) . ')"><i class="fa fa-download"></i></a>';
					}
				}
			}

			$hasil[] = [
				'no_payment'  => $no_payment,
				'no_doc'      => $no_doc,
				'tgl_bayar'   => $tgl_bayar,
				'requestor'   => $requestor,
				'nilai_bayar' => number_format($nilai_bayar, 2),
				'keterangan'  => $keterangan,
				'option'      => $opt
			];
		}

		$auditSummary['row_count'] = count($hasil);
		echo json_encode([
			'draw'            => $draw,
			'recordsTotal'    => $recordsTotal,
			'recordsFiltered' => $recordsFiltered,
			'data'            => $hasil
		]);
	}
	private function auditReadQuery($query, &$summary)
	{
		$error = $this->db->error();
		$summary['queries_ok'] = $summary['queries_ok'] && $query !== false && empty($error['code']);
		if ($query === false) { throw new RuntimeException('Payment list query failed'); }
		return $query;
	}

	private function auditTrackQuery($query, $connection)
	{
		if (is_array($this->auditReadState)) {
			$error = $connection->error();
			$this->auditReadState['queries_ok'] = $this->auditReadState['queries_ok'] && $query !== false && empty($error['code']);
			if ($query === false) { throw new RuntimeException('Payment preview query failed'); }
		}
		return $query;
	}

}
