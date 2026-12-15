<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
require_once dirname(__DIR__, 2).'/request_payment/libraries/Rp_transfer.php';
require_once dirname(__DIR__, 2).'/request_payment/libraries/Rp_sort.php';

/*
 * Model: Record Request Payment (histori final snapshot - FSD 2026-09)
 * Sumber: tr_rp_pengajuan_h (status=done) + tr_rp_record (snapshot approved)
 */

class Record_request_payment_model extends BF_Model
{
	protected $table_name = 'tr_rp_pengajuan_h';
	protected $key        = 'id';
	protected $soft_deletes = false;
	protected $set_created  = false;
	protected $set_modified = false;
	protected $consultant   = null;
	private $auditQueriesOk = true;

	public function __construct()
	{
		parent::__construct();
		try {
			$this->consultant = $this->load->database('consultant', true);
		} catch (Exception $e) {
			$this->consultant = null;
		}
	}

	// Daftar per dokumen memakai nominal snapshot, bukan dokumen sumber.

	public function get_data_record_items(&$auditSummary = null, $filters = null)
	{
		$this->resetAuditQueriesOk();
		$post = $filters === null ? $this->input->post() : $filters;
		$post = is_array($post) ? $post : [];
		$draw = isset($post['draw']) && is_scalar($post['draw']) ? (int) $post['draw'] : 0;
		$start = isset($post['start']) && is_scalar($post['start']) ? max(0, (int) $post['start']) : 0;
		$length = isset($post['length']) && is_scalar($post['length']) ? (int) $post['length'] : 25;
		$length = $length === -1 ? -1 : min(100, max(1, $length));
		$search = $post['search']['value'] ?? '';
		$search = is_scalar($search) ? trim((string) $search) : '';

		$this->db->from('tr_rp_record r');
		$this->db->join('tr_rp_pengajuan_h h', 'h.id = r.id_pengajuan');
		$transfers = Rp_transfer::installed($this->db);
		if ($transfers) {
			$this->db->join('tr_rp_pengajuan_d rd', "rd.id_pengajuan=r.id_pengajuan AND rd.no_dokumen=r.no_dokumen AND rd.decision='approved' AND rd.id_transfer IS NOT NULL", 'left');
			$this->db->join('tr_rp_transfer rt', 'rt.id=rd.id_transfer', 'left');
		}
		$this->db->where('h.deleted', 0);
		$this->db->where('h.status', 'done');
		$total = (int) $this->db->count_all_results('', false);
		$this->trackAuditDbError();
		if ($search !== '') {
			$this->db->group_start();
			$this->db->like('r.no_dokumen', $search);
			foreach (['h.no_pengajuan', 'r.request_by', 'r.keperluan', 'r.kategori', 'r.company_nama'] as $field) {
				$this->db->or_like($field, $search);
			}
			if ($transfers) {
				$this->db->or_like('rd.keterangan_finance', $search);
			}
			$this->db->group_end();
		}
		$filtered = (int) $this->db->count_all_results('', false);
		$this->trackAuditDbError();
		$this->db->select('r.*, h.submitted_at, h.decided_at, h.approver, (SELECT d.id_dokumen FROM tr_rp_pengajuan_d d WHERE d.id_pengajuan = r.id_pengajuan AND d.no_dokumen = r.no_dokumen ORDER BY d.id ASC LIMIT 1) AS id_dokumen', false);
		if ($transfers) {
			$this->db->select('rd.id AS transfer_detail_id, rt.urutan AS transfer_number, rd.keterangan_finance,
				EXISTS(SELECT 1 FROM tr_rp_transfer_file rf WHERE rf.id_detail=rd.id) AS has_transfer_file,
				(SELECT COUNT(*) FROM tr_rp_transfer_file rf WHERE rf.id_detail=rd.id) AS transfer_file_count', false);
		}
		$this->db->order_by(Rp_sort::sql('r.kategori'), '', false);
		$this->db->order_by('r.no_dokumen', 'asc');
		$this->db->order_by('r.id', 'asc');
		if ($length !== -1) {
			$this->db->limit($length, $start);
		}
		$query = $this->db->get();
		$this->trackAuditDbError();
		if (!is_object($query)) {
			$this->auditQueriesOk = false;
		}
		$rows = is_object($query) ? $query->result() : [];
		$data = [];
		foreach ($rows as $row) {
			$item = (array) $row;
			if (strtolower(trim((string) $row->kategori)) === 'cash') {
				$item['request_by'] = $this->resolve_request_by($row->no_dokumen, $row->kategori, $row->request_by);
			}
			foreach (['id', 'id_pengajuan', 'flag_ppn', 'flag_pph23', 'flag_pph21', 'admin'] as $key) {
				$item[$key] = (int) $item[$key];
			}
			foreach (['dpp', 'nilai_ppn', 'nilai_pph', 'dibayarkan'] as $key) {
				$item[$key] = (float) $item[$key];
			}
			foreach (['submitted_at','decided_at'] as $key) {
				$item[$key] = !empty($item[$key]) ? date('d-M-Y H:i', strtotime($item[$key])) : '';
			}
			$data[] = $item;
		}
		$auditSummary = [
			'query_ok' => $this->auditQueriesOk(),
			'row_count' => count($data),
			'records_total' => $total,
			'records_filtered' => $filtered,
		];
		return ['draw' => $draw, 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'data' => $data];
	}

	// Server-side DataTables: batch done yang punya >=1 record snapshot
	public function get_data_record(&$auditSummary = null)
	{
		$this->resetAuditQueriesOk();
		$post   = $this->input->post();
		$draw   = isset($post['draw']) ? intval($post['draw']) : 0;
		$length = isset($post['length']) ? intval($post['length']) : 25;
		$start  = isset($post['start']) ? intval($post['start']) : 0;
		$search = isset($post['search']['value']) ? trim($post['search']['value']) : '';

		$build = function () {
			$this->db->from('tr_rp_pengajuan_h h');
			$this->db->where('h.deleted', 0);
			$this->db->where('h.status', 'done');
			// harus punya minimal 1 record snapshot
			$this->db->where('(SELECT COUNT(*) FROM tr_rp_record r WHERE r.id_pengajuan = h.id) >', 0, false);
		};

		// susun from/where SEKALI (count_all_results tanpa reset -> jangan append ulang)
		$build();
		$recordsTotal = (int) $this->db->count_all_results('', false);
		$this->trackAuditDbError($this->db);

		if ($search !== '') {
			$this->db->group_start();
			$this->db->like('h.no_pengajuan', $search, 'both');
			$this->db->or_like('h.company_nama', $search, 'both');
			$this->db->group_end();
		}
		$recordsFiltered = (int) $this->db->count_all_results('', false);
		$this->trackAuditDbError($this->db);

		$this->db->select('h.*, (SELECT COUNT(*) FROM tr_rp_record r WHERE r.id_pengajuan = h.id) as jumlah_approved');
		if (Rp_transfer::installed($this->db)) {
			$this->db->select("(SELECT COUNT(*) FROM tr_rp_transfer t WHERE t.id_pengajuan=h.id AND t.status IN ('approved','paid')) AS transfer_count,
				(SELECT COUNT(*) FROM tr_rp_transfer t WHERE t.id_pengajuan=h.id AND t.status='paid') AS transfer_paid,
				(SELECT COUNT(*) FROM tr_rp_pengajuan_d o WHERE o.id_pengajuan=h.id AND o.decision='approved' AND o.id_transfer IS NULL
					AND REPLACE(REPLACE(REPLACE(LOWER(o.kategori),' ',''),'_',''),'-','') NOT IN ('pettycashhutang','hutangpettycash')) AS docs_outside", false);
		}
		$this->db->order_by('h.no_pengajuan', 'asc');
		$this->db->limit($length, $start);
		$rows = $this->queryResult($this->db, $this->db->get());

		$data = [];
		foreach ($rows as $r) {
			// total dibayarkan dari snapshot (bukan header, konsisten dgn snapshot)
			$tot = $this->queryRow($this->db, $this->db->query("SELECT IFNULL(SUM(dibayarkan),0) as t FROM tr_rp_record WHERE id_pengajuan = ?", [$r->id]));
			$total = $tot ? $tot->t : 0;

			$data[] = [
				'no_pengajuan'     => $r->no_pengajuan,
				'company_nama'     => $r->company_nama ? $r->company_nama : '-',
				'submitted_at'     => !empty($r->submitted_at) ? date('d-M-Y H:i', strtotime($r->submitted_at)) : '',
				'decided_at'       => !empty($r->decided_at) ? date('d-M-Y H:i', strtotime($r->decided_at)) : '',
				'total_dibayarkan' => number_format($total, 0, ',', '.'),
				'jumlah_approved'  => (int) $r->jumlah_approved,
				'transfer_count'   => (int) ($r->transfer_count ?? 0),
				'transfer_paid'    => (int) ($r->transfer_paid ?? 0),
				'aksi'             => $r->id,
			];
		}

		$auditSummary = [
			'row_count'        => count($data),
			'records_total'    => $recordsTotal,
			'records_filtered' => $recordsFiltered,
			'query_ok'         => $this->auditQueriesOk(),
		];

		echo json_encode([
			'draw'            => $draw,
			'recordsTotal'    => $recordsTotal,
			'recordsFiltered' => $recordsFiltered,
			'data'            => $data,
		]);
	}

	public function get_header($id_pengajuan)
	{
		$this->resetAuditQueriesOk();
		$this->db->from('tr_rp_pengajuan_h');
		$this->db->where('id', (int) $id_pengajuan);
		$this->db->where('deleted', 0);
		$this->db->where('status', 'done');
		return $this->queryRow($this->db, $this->db->get());
	}

	// Snapshot records (read-only) untuk 1 batch
	public function get_records($id_pengajuan)
	{
		$this->resetAuditQueriesOk();
		$this->db->from('tr_rp_record');
		$this->db->where('id_pengajuan', (int) $id_pengajuan);
		$this->db->order_by('id', 'asc');
		$records = $this->queryResult($this->db, $this->db->get());

		foreach ($records as $r) {
			$b = $this->resolve_bank_info($r->no_dokumen, $r->kategori);
			$r->bank_nama   = $b['nama'];
			$r->bank_name   = $b['bank'];
			$r->bank_no_rek = $b['no_rek'];

			$req_by = $this->resolve_request_by($r->no_dokumen, $r->kategori, $r->request_by);
			if (!empty($req_by)) {
				$r->request_by = $req_by;
			}
		}

		return Rp_sort::sort($records);
	}

	/**
	 * Resolusi nama pembuat (Request By) khusus transaksi Direct Payment
	 * dari database konsultan (kons_tr_kasbon_project_header.created_by -> users.nm_lengkap).
	 * Transaksi Cash TIDAK termasuk aturan ini.
	 */
	public function resolve_request_by($no_dokumen, $kategori = '', $current_request_by = '')
	{
		if (empty($no_dokumen)) {
			return $current_request_by;
		}

		$kat = strtolower(trim((string)$kategori));
		if ($kat === 'cash' || $kat === 'direct payment' || $kat === 'direct_payment' || strpos($no_dokumen, 'DPM') === 0 || strpos($no_dokumen, 'DP-') === 0) {
			$cashQuery = $this->db->get_where('tr_pr_non_po', ['no_non_po' => $no_dokumen]);
			$this->trackAuditDbError($this->db);
			if (!is_object($cashQuery)) {
				$this->auditQueriesOk = false;
			}
			if ($kat === 'cash' || (is_object($cashQuery) && $cashQuery->num_rows() > 0)) {
				// Cash: request by = created_by PR asal (bukan pembuat dokumen Cash/Finance)
				$cash = is_object($cashQuery) ? $cashQuery->row() : null;
				$tables = [
					'pr departemen' => 'rutin_non_planning_header',
					'pr stok'       => 'material_planning_base_on_produksi',
					'pr asset'      => 'tran_pr_header',
				];
				$jenis = $cash->jenis_pr ?? '';
				if (!empty($cash) && !empty($cash->no_pr) && isset($tables[$jenis])) {
					$maker = $this->queryRow($this->db, $this->db->select('u.nm_lengkap')
						->from($tables[$jenis] . ' h')
						->join('users u', 'u.id_user = h.created_by', 'left')
						->where('h.no_pr', $cash->no_pr)
						->limit(1)->get());
					if (!empty($maker) && !empty($maker->nm_lengkap)) {
						return $maker->nm_lengkap;
					}
				}
				return $current_request_by;
			}

			if ($this->consultant) {
				$kons = $this->queryRow($this->consultant, $this->consultant->select('created_by')->get_where('kons_tr_kasbon_project_header', ['id' => $no_dokumen]));
				if (!empty($kons) && !empty($kons->created_by)) {
					$u = $this->queryRow($this->consultant, $this->consultant->query("SELECT nm_lengkap, username FROM users WHERE id_user = ? OR username = ?", [$kons->created_by, $kons->created_by]));
					if (!empty($u) && !empty($u->nm_lengkap)) {
						return $u->nm_lengkap;
					} elseif (!empty($u) && !empty($u->username)) {
						return $u->username;
					}
				}
			}
		}

		return $current_request_by;
	}

	/**
	 * Resolusi informasi rekening tujuan pembayaran (Nama, Bank, No. Rek)
	 * langsung dari dokumen sumber tanpa migrasi skema tabel.
	 */
	public function resolve_bank_info($no_dokumen, $kategori = '')
	{
		$res = [
			'nama'   => '',
			'bank'   => '',
			'no_rek' => '',
		];

		if (empty($no_dokumen)) {
			return $res;
		}

		$kat = strtolower(trim((string)$kategori));

		// 1. Kasbon (tr_kasbon)
		if ($kat === 'kasbon' || strpos($no_dokumen, 'KS-') === 0) {
			$row = $this->queryRow($this->db, $this->db->select('nama, bank_id, accnumber, accname, no_kasbon_consultant')
							->get_where('tr_kasbon', ['no_doc' => $no_dokumen]));
			if ($row) {
				// Cek jika kasbon berasal dari consultant (no_kasbon_consultant terisi)
				if (!empty($row->no_kasbon_consultant) && $this->consultant) {
					$kons = $this->queryRow($this->consultant, $this->consultant->select('bank, bank_number, bank_account')
											 ->get_where('kons_tr_kasbon_project_header', ['id' => $row->no_kasbon_consultant]));
					if ($kons && (!empty($kons->bank) || !empty($kons->bank_number) || !empty($kons->bank_account))) {
						$res['nama']   = !empty($kons->bank_account) ? trim($kons->bank_account) : (!empty($row->accname) ? trim($row->accname) : trim((string)$row->nama));
						$res['bank']   = !empty($kons->bank) ? trim($kons->bank) : trim((string)$row->bank_id);
						$res['no_rek'] = !empty($kons->bank_number) ? trim($kons->bank_number) : trim((string)$row->accnumber);
						return $res;
					}
				}

				$res['nama']   = !empty($row->accname) ? trim($row->accname) : trim((string)$row->nama);
				$res['bank']   = trim((string)$row->bank_id);
				$res['no_rek'] = trim((string)$row->accnumber);
				return $res;
			} elseif ($this->consultant) {
				// Fallback jika tidak ada di tr_kasbon tapi ada di kons_tr_kasbon_project_header
				$kons = $this->queryRow($this->consultant, $this->consultant->select('bank, bank_number, bank_account')
										 ->get_where('kons_tr_kasbon_project_header', ['id' => $no_dokumen]));
				if ($kons && (!empty($kons->bank) || !empty($kons->bank_number) || !empty($kons->bank_account))) {
					$res['nama']   = trim((string)$kons->bank_account);
					$res['bank']   = trim((string)$kons->bank);
					$res['no_rek'] = trim((string)$kons->bank_number);
					return $res;
				}
			}
		}

		// 2. Transport / Transportasi (tr_transport_req)
		if ($kat === 'transport' || $kat === 'transportasi' || strpos($no_dokumen, 'RQ-') === 0) {
			$row = $this->queryRow($this->db, $this->db->select('nama, bank_id, accnumber, accname')
							->get_where('tr_transport_req', ['no_doc' => $no_dokumen]));
			if ($row) {
				$res['nama']   = !empty($row->accname) ? trim($row->accname) : trim((string)$row->nama);
				$res['bank']   = trim((string)$row->bank_id);
				$res['no_rek'] = trim((string)$row->accnumber);
				return $res;
			}
		}

		// 3. Expense (tr_expense)
		if ($kat === 'expense' || strpos($no_dokumen, 'EXP-') === 0 || strpos($no_dokumen, 'ER-') === 0 || strpos($no_dokumen, 'PI-') === 0) {
			$row = $this->queryRow($this->db, $this->db->select('nama, bank_id, accnumber, accname')
							->get_where('tr_expense', ['no_doc' => $no_dokumen]));
			if ($row) {
				$res['nama']   = !empty($row->accname) ? trim($row->accname) : trim((string)$row->nama);
				$res['bank']   = trim((string)$row->bank_id);
				$res['no_rek'] = trim((string)$row->accnumber);
				return $res;
			}
		}

		// 4. Periodik (tr_pengajuan_rutin_detail)
		if ($kat === 'periodik' || strpos($no_dokumen, 'PERIODIK-') === 0 || periodik_is_item_no($no_dokumen)) {
			$periodikKey = periodik_doc_key($no_dokumen);
			$row = $this->queryRow($this->db, $this->db->select('nama, bank_id, accnumber, accname')
							->get_where('tr_pengajuan_rutin_detail', [$periodikKey['col'] => $periodikKey['val']]));
			if ($row) {
				$res['nama']   = !empty($row->accname) ? trim($row->accname) : trim((string)$row->nama);
				$res['bank']   = trim((string)$row->bank_id);
				$res['no_rek'] = trim((string)$row->accnumber);
				return $res;
			}
		}

		// 5. Cash (tr_pr_non_po -> rutin_non_planning_header)
		if ($kat === 'cash' || strpos($no_dokumen, 'PRN') === 0) {
			$pr = $this->queryRow($this->db, $this->db->select('no_pr')->get_where('tr_pr_non_po', ['no_non_po' => $no_dokumen]));
			if ($pr && !empty($pr->no_pr)) {
				$head = $this->queryRow($this->db, $this->db->select('bank_name, bank_account_no, bank_account_name')
								 ->get_where('rutin_non_planning_header', ['no_pr' => $pr->no_pr]));
				if ($head) {
					$res['nama']   = trim((string)$head->bank_account_name);
					$res['bank']   = trim((string)$head->bank_name);
					$res['no_rek'] = trim((string)$head->bank_account_no);
					return $res;
				}
			}
		}

		// 6. Direct Payment (tr_direct_payment / kons_tr_kasbon_project_header)
		if ($kat === 'direct payment' || $kat === 'direct_payment' || strpos($no_dokumen, 'DPM') === 0 || strpos($no_dokumen, 'DP-') === 0) {
			$rows = $this->queryResult($this->db, $this->db->select('bank, bank_number, bank_account')
							 ->where('no_doc', $no_dokumen)
							 ->order_by('id', 'desc')
							 ->get('tr_direct_payment'));
			foreach ($rows as $r) {
				if (!empty($r->bank) || !empty($r->bank_number) || !empty($r->bank_account)) {
					$res['nama']   = trim((string)$r->bank_account);
					$res['bank']   = trim((string)$r->bank);
					$res['no_rek'] = trim((string)$r->bank_number);
					return $res;
				}
			}

			// Jika data bank di tr_direct_payment lokal belum ada / kosong,
			// lookup ke kons_tr_kasbon_project_header di database consultant (DBCNL)
			if ($this->consultant) {
				$kons = $this->queryRow($this->consultant, $this->consultant->select('bank, bank_number, bank_account')
										 ->get_where('kons_tr_kasbon_project_header', ['id' => $no_dokumen]));
				if ($kons && (!empty($kons->bank) || !empty($kons->bank_number) || !empty($kons->bank_account))) {
					$res['nama']   = trim((string)$kons->bank_account);
					$res['bank']   = trim((string)$kons->bank);
					$res['no_rek'] = trim((string)$kons->bank_number);
					return $res;
				}
			}

			if (!empty($rows)) {
				$res['nama']   = trim((string)$rows[0]->bank_account);
				$res['bank']   = trim((string)$rows[0]->bank);
				$res['no_rek'] = trim((string)$rows[0]->bank_number);
				if (!empty($res['bank']) || !empty($res['no_rek']) || !empty($res['nama'])) {
					return $res;
				}
			}
		}

		// 7. request_payment fallback (Petty Cash / RPC / PHP)
		$rp = $this->queryRow($this->db, $this->db->select('nama, bank_id, accnumber, accname, bank_name')
					   ->get_where('request_payment', ['no_doc' => $no_dokumen]));
		if ($rp) {
			$res['nama']   = !empty($rp->accname) ? trim($rp->accname) : trim((string)$rp->nama);
			$res['bank']   = !empty($rp->bank_id) ? trim($rp->bank_id) : trim((string)$rp->bank_name);
			$res['no_rek'] = trim((string)$rp->accnumber);
			if (!empty($res['bank']) || !empty($res['no_rek']) || !empty($res['nama'])) {
				return $res;
			}
		}

		// 8. payment_approve fallback
		$pa = $this->queryRow($this->db, $this->db->select('nama, bank_id, accnumber, accname, bank_name')
					   ->get_where('payment_approve', ['no_doc' => $no_dokumen]));
		if ($pa) {
			$res['nama']   = !empty($pa->accname) ? trim($pa->accname) : trim((string)$pa->nama);
			$res['bank']   = !empty($pa->bank_id) ? trim($pa->bank_id) : trim((string)$pa->bank_name);
			$res['no_rek'] = trim((string)$pa->accnumber);
		}

		return $res;
	}

	// Server-side DataTables: histori dokumen lama (pre-cutoff) dari payment_approve
	public function get_data_record_legacy(&$auditSummary = null)
	{
		$this->resetAuditQueriesOk();
		$post   = $this->input->post();
		$draw   = isset($post['draw']) ? intval($post['draw']) : 0;
		$length = isset($post['length']) ? intval($post['length']) : 25;
		$start  = isset($post['start']) ? intval($post['start']) : 0;
		$search = isset($post['search']['value']) ? trim($post['search']['value']) : '';

		$build = function () {
			$this->db->from('payment_approve pa');
			$this->db->where('(pa.deleted IS NULL OR pa.deleted = 0)', null, false);
			// Eksklusif legacy: dokumen yang TIDAK ADA di snapshot batch baru (tr_rp_record)
			$this->db->where('NOT EXISTS (SELECT 1 FROM tr_rp_record r WHERE r.no_dokumen = pa.no_doc)', null, false);
		};

		$build();
		$recordsTotal = (int) $this->db->count_all_results('', false);
		$this->trackAuditDbError($this->db);

		if ($search !== '') {
			$this->db->group_start();
			$this->db->like('pa.no_doc', $search, 'both');
			$this->db->or_like('pa.nama', $search, 'both');
			$this->db->or_like('pa.keperluan', $search, 'both');
			$this->db->or_like('pa.tipe', $search, 'both');
			$this->db->group_end();
		}
		$recordsFiltered = (int) $this->db->count_all_results('', false);
		$this->trackAuditDbError($this->db);

		$this->db->select('pa.id, pa.no_doc, pa.nama, pa.tgl_doc, pa.keperluan, pa.tipe, pa.jumlah, pa.status, pa.tanggal, pa.tgl_bayar, pa.ids, pa.doc_file, pa.doc_file_2, pa.link_doc');
		$this->db->order_by(Rp_sort::sql('pa.tipe'), '', false);
		$this->db->order_by('pa.no_doc', 'asc');
		$this->db->order_by('pa.id', 'asc');
		$this->db->limit($length, $start);
		$rows = $this->queryResult($this->db, $this->db->get());

		$this->load->model('request_payment/Request_payment_model');

		$data = [];
		foreach ($rows as $r) {
			$is_paid = (!empty($r->tgl_bayar) && $r->tgl_bayar != '0000-00-00') || $r->status == 2;
			$status_badge = $is_paid
				? '<span class="rec-status-done">Sudah Dibayar</span>'
				: '<span class="label label-warning" style="padding: 4px 8px; border-radius: 10px; font-size: 11px; font-weight: 700;">Menunggu Pembayaran</span>';

			// Format kategori
			$tipe_clean = ucwords(str_replace('_', ' ', strtolower($r->tipe)));
			if (strtolower($r->tipe) == 'cash') {
				$tipe_clean = 'Cash';
			} elseif (strtolower($r->tipe) == 'direct_payment' || strtolower($r->tipe) == 'direct payment') {
				$tipe_clean = 'Direct Payment';
			} elseif (strtolower($r->tipe) == 'refill_pettycash') {
				$tipe_clean = 'Refill Petty Cash';
			}

			// Buat print url
			$dummy_record = (object)[
				'kategori'   => $tipe_clean,
				'no_dokumen' => $r->no_doc,
				'id_dokumen' => $r->ids ? $r->ids : $r->no_doc,
				'id'         => $r->ids ? $r->ids : $r->no_doc,
				'ids'        => $r->ids,
				'no_doc'     => $r->no_doc
			];
			$print_url = $this->Request_payment_model->build_print_url($dummy_record);
			$this->trackAuditDbError($this->db);

			$btn_aksi = '';
			if (!empty($print_url)) {
				$btn_aksi .= '<a href="' . $print_url . '" target="_blank" class="mini-btn print" title="Print Dokumen"><i class="fa fa-print"></i> Print</a>';
			}
			if (!empty($r->doc_file)) {
				$btn_aksi .= ' <a href="' . base_url('assets/expense/' . $r->doc_file) . '" target="_blank" class="mini-btn view" title="Lihat Lampiran"><i class="fa fa-file"></i> File</a>';
			}

			// Cash: nama = pembuat PR asal (bukan pembuat dokumen Cash/Finance)
			$nama_row = $r->nama;
			if ($tipe_clean === 'Cash') {
				$nama_row = $this->resolve_request_by($r->no_doc, 'Cash', $r->nama);
			}

			$data[] = [
				'no_doc'        => $r->no_doc,
				'kategori'      => $tipe_clean,
				'nama'          => $nama_row ? $nama_row : '-',
				'keperluan'     => $r->keperluan ? $r->keperluan : '-',
				'tgl_doc'       => !empty($r->tgl_doc) && $r->tgl_doc != '0000-00-00' ? date('d-M-Y', strtotime($r->tgl_doc)) : '-',
				'tgl_bayar'     => !empty($r->tgl_bayar) && $r->tgl_bayar != '0000-00-00' ? date('d-M-Y', strtotime($r->tgl_bayar)) : '-',
				'jumlah'        => number_format((float)$r->jumlah, 0, ',', '.'),
				'status'        => $status_badge,
				'aksi'          => !empty($btn_aksi) ? $btn_aksi : '-',
			];
		}

		$auditSummary = [
			'row_count'        => count($data),
			'records_total'    => $recordsTotal,
			'records_filtered' => $recordsFiltered,
			'query_ok'         => $this->auditQueriesOk(),
		];

		echo json_encode([
			'draw'            => $draw,
			'recordsTotal'    => $recordsTotal,
			'recordsFiltered' => $recordsFiltered,
			'data'            => $data,
		]);
	}

	public function auditQueriesOk()
	{
		$this->trackAuditDbError($this->db);
		$this->trackAuditDbError($this->consultant);
		return $this->auditQueriesOk;
	}

	public function resetAuditQueriesOk()
	{
		$this->auditQueriesOk = true;
	}

	private function queryRow($conn, $query)
	{
		$this->trackAuditDbError($conn);
		if (!is_object($query)) {
			$this->auditQueriesOk = false;
			return null;
		}
		return $query->row();
	}

	private function queryResult($conn, $query)
	{
		$this->trackAuditDbError($conn);
		if (!is_object($query)) {
			$this->auditQueriesOk = false;
			return [];
		}
		return $query->result();
	}

	private function trackAuditDbError($conn = null)
	{
		$conn = $conn ?: $this->db;
		if (!is_object($conn)) {
			return;
		}
		$err = $conn->error();
		if (!empty($err['code']) || !empty($err['message'])) {
			$this->auditQueriesOk = false;
		}
	}
}
