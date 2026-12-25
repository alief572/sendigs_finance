<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
require_once dirname(__DIR__, 2).'/monitoring_piutang/libraries/Piutang_aging.php';
require_once dirname(__DIR__).'/libraries/Rp_transfer.php';
require_once dirname(__DIR__).'/libraries/Rp_sort.php';

/*
 * @author Harboens
 * @copyright Copyright (c) 2022
 *
 * This is controller for Request Payment
 */

$status = array();
require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_post.php';

class Request_payment extends Admin_Controller
{

	//Permission
	protected $viewPermission   = "Request_Payment.View";
	protected $addPermission    = "Request_Payment.Add";
	protected $managePermission = "Request_Payment.Manage";
	protected $deletePermission = "Request_Payment.Delete";

	protected $status;

	protected $consultant;

	public function __construct()
	{
		parent::__construct();
		$this->consultant = $this->load->database('consultant', true);
		$this->load->model(array('Request_payment/Request_payment_model', 'All/All_model', 'Jurnal_nomor/Jurnal_model'));
		$this->template->title('Manage Request Payment');
		$this->template->page_icon('fa fa-table');
		$this->status = array("0" => "Baru", "1" => "Disetujui", "2" => "Selesai");
		date_default_timezone_set("Asia/Bangkok");
	}

	public function index()
	{
		$this->beginAudit(__FUNCTION__, array(), array('row_count'));
		$this->auth->restrict($this->viewPermission);
		$this->template->title('Request Payment');
		$companies = $this->Request_payment_model->get_companies_list();
		$this->template->set('companies', $companies);
		$this->template->set('rp_transfer_enabled', Rp_transfer::enabled() && Rp_transfer::installed($this->db));
		$this->template->render('rp_index');
		$this->completeAudit('Membuka Request Payment', $this->auditReadStatus(), array('row_count' => count($companies)));
	}

	/* =====================================================================
	 * ALUR BARU: Request Payment (FSD 2026-09)
	 * ===================================================================== */

	// Server-side DataTables: dokumen "belum" siap diajukan approval
	public function get_data_request()
	{
		$this->beginAudit(__FUNCTION__, $this->auditFilters(), array('row_count'));
		$this->Request_payment_model->get_data_request_baru();
		$this->completeAudit('Mencari daftar Request Payment', $this->auditReadStatus(), array());
	}

	// Ringkasan kartu (total pengajuan, total nilai, per tipe) - hormati filter yang sama
	public function get_summary_request()
	{
		$this->beginAudit(__FUNCTION__, $this->auditFilters(), array('row_count'));
		$this->Request_payment_model->get_summary_request();
		$this->completeAudit('Membaca ringkasan Request Payment', $this->auditReadStatus(), array());
	}

	// Export Excel: tabel dokumen (NO s/d DPP) sesuai filter aktif
	public function export_excel_request()
	{
		$this->beginAudit(__FUNCTION__, $this->auditFilters(), array('row_count'));
		// filter bisa dikirim via GET (buka tab baru) atau POST
		$filter = [
			'company_id' => $this->input->get_post('company_id'),
			'date_from'  => $this->input->get_post('date_from'),
			'date_to'    => $this->input->get_post('date_to'),
			'kategori'   => $this->input->get_post('kategori'),
			'search'     => $this->input->get_post('search'),
		];
		$rows = $this->Request_payment_model->fetch_request_rows($filter);

		// label periode & entitas untuk header file
		$company_label = 'Semua Company';
		$company_items = Piutang_aging::company_list($filter['company_id']);
		if ($company_items) {
			$names = $this->Request_payment_model->get_company_names_lookup();
			$labels = [];
			foreach ($company_items as $item) {
				if (Piutang_aging::jurnal_group($item) || !isset($names[$item])) {
					$labels[] = Piutang_aging::jurnal_group($item) ?: $item;
				} else {
					$labels[] = $names[$item];
				}
			}
			$company_label = implode(', ', array_unique($labels));
		}

		$this->load->view('rp_export_excel', [
			'rows'          => $rows,
			'company_label' => $company_label,
			'date_from'     => $filter['date_from'],
			'date_to'       => $filter['date_to'],
			'kategori'      => $filter['kategori'],
		]);
		$this->completeAudit('Menyiapkan export Excel Request Payment', $this->auditReadStatus(), array('row_count' => count($rows)));
	}

	// Histori reject lengkap satu dokumen (audit trail)
	public function reject_history()
	{
		$this->beginAudit(__FUNCTION__, array('no_dokumen' => $this->input->post('no_dokumen')), array('row_count'));
		$no_dokumen = $this->input->post('no_dokumen');
		$rows = $this->Request_payment_model->get_reject_history($no_dokumen);
		$out = [];
		foreach ($rows as $r) {
			$out[] = [
				'approver'     => $r->approver,
				'rejected_at'  => !empty($r->rejected_at) ? date('d-M-Y H:i', strtotime($r->rejected_at)) : '',
				'alasan'       => $r->alasan,
				'no_pengajuan' => $r->no_pengajuan,
			];
		}
		echo json_encode(['data' => $out]);
		$this->completeAudit('Membaca riwayat penolakan Request Payment', empty($no_dokumen) ? 0 : $this->auditReadStatus(), array('row_count' => count($out)));
	}

	/**
	 * Ajukan dokumen terpilih sebagai satu batch approval (PGJ-XXXX).
	 * Validasi company-lock ULANG di server (tidak cukup di UI).
	 * Perhitungan pajak/dibayarkan dilakukan server-side (ceiling).
	 */
	public function submit_for_approval()
	{
		$this->beginAudit(__FUNCTION__, array(), array('document_ids', 'document_count', 'no_pengajuan', 'company_id', 'amount'));
		$modern = Rp_transfer::enabled();
		if (!$modern && $this->input->post('transfers') !== null && $this->input->post('transfers') !== false) {
			$this->completeAudit('Pengajuan transfer tidak aktif', 0, ['reason' => 'transfer_disabled']);
			echo json_encode(['status' => 0, 'msg' => 'Pengajuan per transfer sedang tidak aktif.']);
			return;
		}
		if (!$modern) {
			$this->submit_batch(false);
			return;
		}
		$this->auth->restrict($this->viewPermission);
		require_once dirname(__DIR__, 2).'/jurnal_all/libraries/Payment_reference.php';
		$locked = false;
		$debug = $this->db->db_debug;
		$this->db->db_debug = false;
		try {
			if (!has_permission($this->managePermission)) {
				throw new DomainException('Anda tidak memiliki hak untuk mengajukan.');
			}
			Rp_transfer::requireAjaxPost($this->input);
			if (!Rp_transfer::installed($this->db)) {
				throw new DomainException('Schema Request Payment per transfer belum siap.');
			}
			Payment_reference::acquire($this->db);
			$locked = true;
			Payment_reference::transactional($this->db, ['ms_generate', 'tr_rp_pengajuan_h', 'tr_rp_pengajuan_d', 'tr_rp_transfer', 'tr_rp_transfer_file']);
			$this->submit_batch(true);
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			$this->completeAudit('Gagal menyimpan pengajuan transfer', 0, ['reason' => 'transfer_submission_failed']);
			echo json_encode(['status' => 0, 'msg' => $e instanceof DomainException ? $e->getMessage() : 'Gagal menyimpan pengajuan. Silakan coba lagi.']);
		} finally {
			if ($locked) {
				Payment_reference::release($this->db);
			}
			$this->db->db_debug = $debug;
		}
	}

	public function transfer_accounts()
	{
		$this->auth->restrict($this->viewPermission);
		$this->beginAudit(__FUNCTION__, [], ['document_count']);
		$docs = $this->input->post('documents');
		try {
			if (!Rp_transfer::enabled() || !is_array($docs) || !$docs || count($docs) > 200 || array_filter($docs, static function ($doc) { return !is_string($doc) || $doc === '' || strlen($doc) > 100; })) {
				throw new DomainException('Pilihan dokumen tidak valid.');
			}
			$rows = Rp_transfer::write($this->db->select('no_dokumen, kategori, request_by, keperluan, nilai_pengajuan')->where('status', '1')->where_in('no_dokumen', $docs)->get('v_request_payment'))->result_array();
			if (count($rows) !== count($docs) || array_intersect($docs, $this->Request_payment_model->get_locked_docs())) {
				throw new DomainException('Sebagian dokumen sudah tidak tersedia. Muat ulang daftar.');
			}
			$this->load->model('record_request_payment/Record_request_payment_model');
			$po_rp = Po_post::tagihan_rp($this->db, array_column($rows, 'no_dokumen'));
			$result = [];
			foreach ($rows as $row) {
				if (isset($po_rp[$row['no_dokumen']])) {
					$row['nilai_pengajuan'] = Rp_transfer::money((int) round($po_rp[$row['no_dokumen']]['dpp'] * 100));
					$row['po_ppn'] = $po_rp[$row['no_dokumen']]['ppn'];
				}
				$row['request_by'] = $this->Request_payment_model->resolve_request_by($row['no_dokumen'], $row['kategori'], $row['request_by']);
				$row['account'] = $this->Record_request_payment_model->resolve_bank_info($row['no_dokumen'], $row['kategori']);
				$row['group_type'] = Rp_transfer::groupType($row['kategori']);
				$result[$row['no_dokumen']] = $row;
			}
			$this->completeAudit('Membuka pengaturan transfer', 1, ['document_count' => count($result)]);
			echo json_encode(['status' => 1, 'documents' => $result]);
		} catch (Throwable $e) {
			$this->completeAudit('Pengaturan transfer tidak tersedia', 0, ['reason' => 'transfer_documents_failed']);
			echo json_encode(['status' => 0, 'msg' => $e instanceof DomainException ? $e->getMessage() : 'Gagal memuat dokumen transfer.']);
		}
	}

	private function submit_batch($modern)
	{
		$items = $this->input->post('items'); // array of {no_dokumen, ppn, pph23, pph21, admin}

		if (empty($items) || !is_array($items)) {
			$this->completeAudit('Pengajuan approval ditolak', 0, array('reason' => 'empty_selection'));
			echo json_encode(['status' => 0, 'msg' => 'Tidak ada dokumen yang dipilih.']);
			return;
		}

		$no_dokumen_list = [];
		foreach ($items as $it) {
			if ($modern && (!is_array($it) || !is_string($it['no_dokumen'] ?? null) || $it['no_dokumen'] === '' || strlen($it['no_dokumen']) > 100)) {
				throw new DomainException('Pilihan dokumen tidak valid.');
			}
			if (!empty($it['no_dokumen'])) {
				$no_dokumen_list[] = $it['no_dokumen'];
			}
		}
		$no_dokumen_list = array_values(array_unique($no_dokumen_list));
		if ($modern && (count($no_dokumen_list) !== count($items) || count($items) > 200)) {
			throw new DomainException('Dokumen duplikat atau pilihan terlalu banyak.');
		}

		if (empty($no_dokumen_list)) {
			$this->completeAudit('Pengajuan approval ditolak', 0, array('reason' => 'invalid_documents'));
			echo json_encode(['status' => 0, 'msg' => 'Tidak ada dokumen yang valid.']);
			return;
		}

		// Guard: dokumen tidak boleh yang sudah terkunci di batch lain (pending/approved)
		$locked = $this->Request_payment_model->get_locked_docs();
		$conflict = array_intersect($no_dokumen_list, $locked);
		if (!empty($conflict)) {
			$this->completeAudit('Pengajuan approval ditolak', 0, array('reason' => 'locked_documents'));
			echo json_encode(['status' => 0, 'msg' => 'Sebagian dokumen sudah diajukan di pengajuan lain: ' . implode(', ', $conflict)]);
			return;
		}

		// Ambil data valid dari sumber (v_request_payment status=1) + derive company
		$this->db->select('a.no_dokumen, a.kategori, a.request_by, a.keperluan, a.nilai_pengajuan');
		$this->db->from('v_request_payment a');
		$this->db->where('a.status', '1');
		$this->db->where_in('a.no_dokumen', $no_dokumen_list);
		$src_rows = $this->db->get()->result();

		$src_map = [];
		foreach ($src_rows as $s) {
			$src_map[$s->no_dokumen] = $s;
		}

		// Semua dokumen harus masih ada di sumber
		foreach ($no_dokumen_list as $nd) {
			if (!isset($src_map[$nd])) {
			$this->completeAudit('Pengajuan approval ditolak', 0, array('reason' => 'document_unavailable'));
				echo json_encode(['status' => 0, 'msg' => 'Dokumen ' . $nd . ' tidak lagi tersedia untuk diajukan.']);
				return;
			}
		}

		// COMPANY-LOCK: derive company semua dokumen, harus 1 company yang sama
		$company_info = $this->Request_payment_model->derive_company_for_docs($no_dokumen_list);
		$companies_found = [];
		foreach ($no_dokumen_list as $nd) {
			$cid = isset($company_info[$nd]) ? $company_info[$nd]['company_id'] : null;
			$cnm = isset($company_info[$nd]['company_nama']) ? $company_info[$nd]['company_nama'] : '';
			// fallback ke nama bila id tidak ter-resolve, supaya nama company tidak terbuang
			$ckey = !empty($cid) ? $cid : $cnm;
			if (!empty($ckey)) {
				$companies_found[$ckey] = $cnm !== '' ? $cnm : $cid;
			}
		}
		if (count($companies_found) > 1) {
			$this->completeAudit('Pengajuan approval ditolak', 0, array('reason' => 'mixed_companies'));
			echo json_encode(['status' => 0, 'msg' => 'Semua dokumen dalam 1 pengajuan harus dari company yang sama (rekening pembayaran berbeda per company).']);
			return;
		}

		$batch_company_id   = null;
		$batch_company_nama = null;
		foreach ($companies_found as $cid => $cnama) {
			$batch_company_id   = $cid;
			$batch_company_nama = $cnama;
			break;
		}
		$plan = [];
		$attachments = [];
		if ($modern) {
			foreach ($no_dokumen_list as $doc) {
				if (empty($company_info[$doc]['company_id']) || (string) $company_info[$doc]['company_id'] !== (string) $batch_company_id) {
					throw new DomainException('Company semua dokumen harus terverifikasi dan sama.');
				}
			}
			$payload = $this->input->post('transfers');
			$plan = Rp_transfer::plan(is_string($payload) ? json_decode($payload, true) : null, $src_map);
			$fileDocs = $this->input->post('attachment_docs');
			foreach (Rp_transfer::uploadFiles($_FILES['transfer_files'] ?? []) as $key => $file) {
				$doc = $fileDocs[$key] ?? null;
				if (!is_string($doc) || !isset($src_map[$doc]) || Rp_transfer::groupType($src_map[$doc]->kategori) === 'debt') {
					throw new DomainException('Lampiran tidak memiliki dokumen pengajuan yang valid.');
				}
				$attachments[$doc][] = $file;
			}
		}

		if ($this->db->trans_begin() === false) {
			$this->completeAudit('Gagal membuat pengajuan approval', 0, array('reason' => 'transaction_begin_failed'));
			echo json_encode(['status' => 0, 'msg' => 'Gagal memulai penyimpanan pengajuan.']);
			return;
		}

		// Generate No. Pengajuan (PGJ-XXXX)
		$no_pengajuan = $this->All_model->GetAutoGenerate('format_pengajuan_rp');
		if (!$no_pengajuan) {
			$this->completeAudit('Pengajuan approval ditolak', 0, array('reason' => 'number_generation_failed'));
			$this->db->trans_rollback();
			echo json_encode(['status' => 0, 'msg' => 'Gagal generate nomor pengajuan.']);
			return;
		}

		$now  = date('Y-m-d H:i:s');
		$user = $this->auth->user_name();

		// Hitung item + total
		$po_rp = Po_post::tagihan_rp($this->db, $no_dokumen_list);
		$detail_rows = [];
		$total_dibayarkan = 0.0;
		foreach ($items as $it) {
			$nd = isset($it['no_dokumen']) ? $it['no_dokumen'] : '';
			if ($nd === '' || !isset($src_map[$nd])) {
				continue;
			}
			$src = $src_map[$nd];
			$flag_ppn   = !empty($it['ppn']) ? 1 : 0;
			$flag_pph23 = !empty($it['pph23']) ? 1 : 0;
			$flag_pph21 = !empty($it['pph21']) ? 1 : 0;
			// eksklusif: kalau keduanya true, prioritaskan pph21
			if ($flag_pph21 && $flag_pph23) {
				$flag_pph23 = 0;
			}
			// Pengembalian PPh = uang client yang dikembalikan utuh; tidak dikenai PPN/PPh, apa pun yang dikirim browser.
			if ($src->kategori === 'pengembalian_pph') {
				$flag_ppn = $flag_pph23 = $flag_pph21 = 0;
			}
			$admin = isset($it['admin']) ? (int) $it['admin'] : 0;

			$dpp  = (float) $src->nilai_pengajuan;
			$isTransfer = $modern && Rp_transfer::groupType($src->kategori) !== 'debt';
			// Tagihan PO versi 2: DPP = total - PPN dan PPN dari Receive Invoice, apa pun yang dikirim browser.
			$po = $po_rp[$nd] ?? null;
			if ($po) {
				$dpp = $po['dpp'];
				$src->nilai_pengajuan = number_format($dpp, 2, '.', '');
				$flag_ppn = $po['ppn'] > 0 ? 1 : 0;
			}
			$calc = $isTransfer ? Rp_transfer::taxes($src->nilai_pengajuan, $flag_ppn, $flag_pph21, $flag_pph23) : $this->Request_payment_model->calc_tax($dpp, $flag_ppn, $flag_pph23, $flag_pph21, $admin);
			if ($po) {
				$calc['dibayarkan'] = number_format((float) $calc['dibayarkan'] - (float) $calc['nilai_ppn'] + $po['ppn'], 2, '.', '');
				$calc['nilai_ppn'] = number_format($po['ppn'], 2, '.', '');
			}

			$detail_rows[] = [
				'no_dokumen' => $nd,
				'id_dokumen' => $src->no_dokumen, // no_dokumen dipakai sbg referensi
				'kategori'   => $src->kategori,
				'request_by' => $this->Request_payment_model->resolve_request_by($nd, $src->kategori, $src->request_by),
				'keperluan'  => $src->keperluan,
				'dpp'        => $isTransfer ? $src->nilai_pengajuan : $dpp,
				'flag_ppn'   => $flag_ppn,
				'flag_pph23' => $flag_pph23,
				'flag_pph21' => $flag_pph21,
				'nilai_ppn'  => $calc['nilai_ppn'],
				'nilai_pph'  => $calc['nilai_pph'],
				'admin'      => $calc['admin'],
				'dibayarkan' => $calc['dibayarkan'],
				'decision'   => 'approved',
				'created_on' => $now,
			];
			if ($modern) {
				$description = $isTransfer ? ($it['keterangan_finance'] ?? '') : '';
				if (!is_string($description) || strlen($description) > 4000) {
					throw new DomainException('Keterangan Finance terlalu panjang atau tidak valid.');
				}
				$detail_rows[count($detail_rows) - 1]['keterangan_finance'] = trim($description) ?: null;
			}
			$total_dibayarkan += $calc['dibayarkan'];
		}
		$detail_rows = Rp_sort::sort($detail_rows);

		// Insert header
		$header_saved = $this->db->insert('tr_rp_pengajuan_h', [
			'no_pengajuan'     => $no_pengajuan,
			'company_id'       => $batch_company_id,
			'company_nama'     => $batch_company_nama,
			'status'           => 'pending',
			'jumlah_dokumen'   => count($detail_rows),
			'total_dibayarkan' => $total_dibayarkan,
			'submitted_at'     => $now,
			'created_by'       => $user,
			'created_on'       => $now,
			'deleted'          => 0,
		]);
		$id_pengajuan = $this->db->insert_id();
		$transferIds = [];
		if ($modern && $header_saved) {
			$amounts = array_column($detail_rows, 'dibayarkan', 'no_dokumen');
			foreach ($plan as $index => $transfer) {
				$docs = $transfer['docs'];
				unset($transfer['docs']);
				$net = 0;
				foreach ($docs as $doc) {
					$net += Rp_transfer::cents($amounts[$doc]);
				}
				Rp_transfer::totals($net, Rp_transfer::cents($transfer['admin']), $transfer['bearer']);
				Rp_transfer::write($this->db->insert('tr_rp_transfer', $transfer + ['id_pengajuan' => $id_pengajuan, 'urutan' => $index + 1]));
				$id = $this->db->insert_id();
				foreach ($docs as $doc) {
					$transferIds[$doc] = $id;
				}
			}
		}

		// Insert detail
		foreach ($detail_rows as &$d) {
			$d['id_pengajuan'] = $id_pengajuan;
			if ($modern) {
				$d['id_transfer'] = $transferIds[$d['no_dokumen']] ?? null;
			}
		}
		unset($d);
		$details_saved = true;
		if (!empty($detail_rows)) {
			$details_saved = $this->db->insert_batch('tr_rp_pengajuan_d', $detail_rows) !== false;
		}
		if ($details_saved && $attachments) {
			$rows = Rp_transfer::write($this->db->select('id, no_dokumen, id_transfer')->get_where('tr_rp_pengajuan_d', ['id_pengajuan' => $id_pengajuan]))->result_array();
			foreach ($rows as $row) {
				foreach ($attachments[$row['no_dokumen']] ?? [] as $file) {
					Rp_transfer::write($this->db->insert('tr_rp_transfer_file', $file + ['id_detail' => $row['id'], 'id_transfer' => $row['id_transfer']]));
				}
			}
		}

		if (!$header_saved || !$details_saved || $this->db->trans_status() === false) {
			$this->completeAudit('Gagal menyimpan pengajuan approval', 0, array('reason' => 'transaction_failed', 'no_pengajuan' => $no_pengajuan));
			$this->db->trans_rollback();
			echo json_encode(['status' => 0, 'msg' => 'Gagal menyimpan pengajuan. Silakan coba lagi.']);
			return;
		}

		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			$this->completeAudit('Gagal menyimpan pengajuan approval', 0, array('reason' => 'commit_failed', 'no_pengajuan' => $no_pengajuan));
			echo json_encode(['status' => 0, 'msg' => 'Gagal menyimpan pengajuan. Silakan coba lagi.']);
			return;
		}
		$this->completeAudit('Pengajuan approval Request Payment tersimpan', 1, array('no_pengajuan' => $no_pengajuan,
			'document_ids' => array_slice($no_dokumen_list, 0, 100), 'document_count' => count($detail_rows),
			'company_id' => $batch_company_id, 'amount' => $total_dibayarkan));
		echo json_encode([
			'status'       => 1,
			'msg'          => 'Pengajuan ' . $no_pengajuan . ' berhasil dibuat.',
			'no_pengajuan' => $no_pengajuan,
		]);
	}

	public function payment_list()
	{
		$this->beginAudit(__FUNCTION__, array(), array('row_count'));
		$this->template->title('Payment List');
		$this->template->render('payment_list');
		$this->completeAudit('Membuka Payment List', $this->auditReadStatus(), array());
	}

	public function get_data_payment_list()
	{
		$this->beginAudit(__FUNCTION__, $this->auditFilters(), array('row_count'));
		$this->Request_payment_model->get_server_side_payment_list();
		$this->completeAudit('Mencari daftar pembayaran', $this->auditReadStatus(), array());
	}

	public function save_request()
	{
		$this->beginAudit(__FUNCTION__, array(), array('document_ids', 'document_count', 'processed_count', 'upload_failed_count'));
		$processed_count = 0; $upload_failed_count = 0; $insert_failed = false; $document_ids = array();
		$status	= $this->input->post("status");
		if ($this->db->trans_begin() === false) {
			$this->completeAudit('Gagal menyimpan Request Payment', 0, array('reason' => 'transaction_begin_failed', 'processed_count' => 0));
			echo json_encode(array('save' => false));
			return;
		}
		if (!empty($status)) {
			foreach ($status as $val) {
				// print_r($this->input->post("tanggal_" . $val));
				// exit;

				$config['upload_path'] = './assets/expense/';
				$config['allowed_types'] = 'pdf|jpg|jpeg|png|webp|doc|docx|xls|xlsx';
				$config['remove_spaces'] = TRUE;
				$config['encrypt_name'] = TRUE;

				$filenames = '';
				$this->upload->initialize($config);
				if ($this->upload->do_upload('upload_doc_' . $val)) {
					$uploadData = $this->upload->data();
					$filenames = $uploadData['file_name'];
				} elseif (isset($_FILES['upload_doc_' . $val]['error']) && $_FILES['upload_doc_' . $val]['error'] !== UPLOAD_ERR_NO_FILE) {
					$upload_failed_count++;
				}

				$tipe = $this->input->post("tipe_" . $val);
				$no_doc = $this->input->post("no_doc_" . $val);
				$data =  array(
					'no_doc' => $no_doc,
					'nama' => $this->input->post("nama_" . $val),
					'tgl_doc' => $this->input->post("tgl_doc_" . $val),
					'tanggal' => date('Y-m-d', strtotime($this->input->post("tanggal_" . $val))),
					'keperluan' => $this->input->post("keperluan_" . $val),
					'tipe' => $tipe,
					'jumlah' => $this->input->post("jumlah_" . $val),
					'ids' => $this->input->post("ids_" . $val),
					'status' => 0,
					'bank_id' => $this->input->post("bank_id_" . $val),
					'accnumber' => $this->input->post("accnumber_" . $val),
					'accname' => $this->input->post("accname_" . $val),
					'created_by' => $this->auth->user_name(),
					'created_on' => date("Y-m-d h:i:s"),
					'currency' => $this->input->post('currency_' . $val),
					'bank_name' => $this->input->post('bank_' . $val),
					'admin_bank' => str_replace(',', '', $this->input->post('admin_charge_' . $val)),
					'tipe_pph' => $this->input->post('tipe_pph_' . $val),
					'total_pph' => str_replace(',', '', $this->input->post('nilai_pph_' . $val)),
					'link_doc' => $filenames
				);
				$idreq = $this->All_model->dataSave('request_payment', $data);
				if (!$idreq) { $insert_failed = true; }
				$processed_count++;
				if (count($document_ids) < 100) { $document_ids[] = $no_doc; }
				if ($tipe == 'transportasi') {
					$this->All_model->dataUpdate('tr_transport_req', array('status' => 2), array('no_doc' => $no_doc));
				}
				if ($tipe == 'kasbon') {
					$get_kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $no_doc])->row();
					if ($get_kasbon->status = 4) {
						$this->All_model->dataUpdate('tr_kasbon', array('status' => 2), array('no_doc' => $no_doc));
					} else {
						$this->All_model->dataUpdate('tr_kasbon', array('status' => 2), array('no_doc' => $no_doc));
					}
				}
				if ($tipe == 'expense') {
					$this->All_model->dataUpdate('tr_expense', array('status' => 2), array('no_doc' => $no_doc));
				}
				if ($tipe == 'nonpo') {
					$this->All_model->dataUpdate('tr_non_po_header', array('status' => 4), array('no_doc' => $no_doc));
				}
				if ($tipe == 'periodik') {
					$this->All_model->dataUpdate('tr_pengajuan_rutin_detail', array('id_payment' => $idreq), array('no_doc' => $no_doc, 'id' => $this->input->post("ids_" . $val)));
				}
				if ($tipe == 'direct_payment') {
					$this->db->update('tr_direct_payment', ['sts' => 2], ['no_doc' => $this->input->post('no_doc_' . $val)]);
				}
			}
		}
		if ($insert_failed || $this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
		} else {
			$result = $this->db->trans_commit() !== false;
			if (!$result) { $this->db->trans_rollback(); }
		}
		$this->completeAudit('Memproses penyimpanan Request Payment', $result && !$upload_failed_count ? 1 : 0,
			array('document_ids' => $document_ids, 'document_count' => is_array($status) ? count($status) : 0,
			'processed_count' => $result ? $processed_count : 0, 'upload_failed_count' => $upload_failed_count,
			'outcome' => !$result ? 'transaction_failed' : ($upload_failed_count ? 'partial_upload_failure' : ($processed_count ? 'saved' : 'empty_selection'))));
		$param = array(
			'save' => $result
		);
		echo json_encode($param);
	}

	public function list_approve()
	{
		$this->beginAudit(__FUNCTION__, array(), array('row_count'));
		$data = $this->Request_payment_model->GetListDataApproval('status <> 2');

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$this->template->set('data', $data);
		$this->template->set('list_no_invoice', $list_no_invoice);
		$this->template->title('Request Payment Approval');
		$this->template->render('list_approve');
		$this->completeAudit('Membuka daftar approval Request Payment', $this->auditReadStatus(), array('row_count' => count($data)));
	}

	public function list_approve_checker()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array(), array('row_count'));
		$data = $this->Request_payment_model->GetListDataApproval('a.status <> 2 AND a.app_checker IS NULL');
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		$data_kasbon = $this->Request_payment_model->GetListDataApproval('1 = 1');
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		$data_expense = $this->Request_payment_model->GetListDataApproval('1 = 1');
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$this->template->set('tingkat_approval', 1);
		$this->template->set('data', $data);
		$this->template->set('data_kasbon', $data_kasbon);
		$this->template->set('data_expense', $data_expense);
		$this->template->set('list_no_invoice', $list_no_invoice);
		$this->template->title('Request Payment Approval Checker');
		$this->template->render('list_approve_checker');
		$this->completeAudit('Membuka daftar approval checker', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => count($data)));
	}

	public function list_approve_management()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array(), array('row_count'));
		$data = $this->Request_payment_model->GetListDataApproval('a.status <> 2 AND a.app_checker = 1');
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		// echo '<pre>';
		// print_r($data);
		// echo '</pre>';
		// die();

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$this->template->set('tingkat_approval', 2);
		$this->template->set('data', $data);
		$this->template->set('list_no_invoice', $list_no_invoice);
		$this->template->title('Request Payment Approval Management');
		$this->template->render('list_approve_management');
		$this->completeAudit('Membuka daftar approval management', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => count($data)));
	}

	/* 
	##########
	# Updated by Hikmat A.R 15-08-2022
	##########
	*/

	public function approval_payment($type = null, $id = null)
	{
		$auditQueriesOk = true;
		$type = $_GET['type'] ?? $type;
		$id_exp = $_GET['id'] ?? $id;
		$this->beginAudit(__FUNCTION__, array('tipe' => is_string($type) ? $type : null,
			'request_id' => is_scalar($id_exp) ? $id_exp : null), array('row_count'));
		if (!is_scalar($id_exp) || (string) $id_exp === '' || !in_array($type,
			array('expense', 'kasbon', 'transportasi', 'nonpo', 'periodik', 'direct_payment'), true)) {
			$this->completeAudit('Detail approval tidak dapat dibuka', 0, array('reason' => 'invalid_parameter'));
			echo 'Data tidak ditemukan'; return;
		}

		$get_id = $this->db->get_where('request_payment', ['id' => $id_exp])->row();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		if (!$get_id) {
			$this->completeAudit('Request Payment tidak ditemukan', 0, array('reason' => 'request_not_found'));
			echo 'Data tidak ditemukan'; return;
		}
		$id = $get_id->ids;

		$this->template->title('Approval Payment');

		/* Expense */
		if (isset($type) && $type == 'expense') {
			$data 			= $this->db->get_where('tr_expense', ['id' => $id])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_expense_detail', ['no_doc' => $data->no_doc, 'req_payment' => 1])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		}

		/* Kasbon */
		$kasbon_pr = 0;
		$data_detail_pr_kasbon = '';
		if (isset($type) && $type == 'kasbon') {
			$data 			= $this->db->get_where('tr_kasbon', ['id' => $id])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_kasbon', ['id' => $id])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!empty($data->id_pr)) {
				$kasbon_pr = 1;
				$data_detail_pr_kasbon = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $data->no_doc])->result();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			}
		}

		/* Transportasi */
		if (isset($type) && $type == 'transportasi') {
			$data 			= $this->db->get_where('tr_transport_req', ['id' => $id])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_transport', ['no_req' => $data->no_doc])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		}

		/* NON PO */
		if (isset($type) && $type == 'nonpo') {
			$data 			= $this->db->get_where('tr_non_po_header', ['id' => $id])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_non_po_detail', ['no_doc' => $data->no_doc])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		}

		/* Periodik/Rutin */
		if (isset($type) && $type == 'periodik') {
			$data 			= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		}

		// Direct Payment
		if (isset($type) && $type == 'direct_payment') {
			$data 			= $this->db->get_where('tr_direct_payment', ['no_doc' => $get_id->no_doc])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_direct_payment', ['no_doc' => $get_id->no_doc])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		}

		// $data_budget 	= $this->All_model->GetComboBudget('', 'EXPENSE', date('Y'));
		// $data_pc 		= $this->All_model->GetPettyCashCombo();

		// $this->template->set('data_pc', $data_pc);
		// $this->template->set('data_budget', $data_budget);
		// $this->template->set('data_detail', $data_detail);
		// $this->template->set('status', $this->status);
		// $this->template->set('data', $data);
		// $this->template->set('stsview', 'view');

		$get_req_payment = $this->db->get_where('request_payment', ['id' => $id_exp])->row_array();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		$list_coa = [];
		$get_coa = $this->db->get(DBACC . '.coa_master')->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		foreach ($get_coa as $item_coa) {
			$list_coa[$item_coa->no_perkiraan] = $item_coa->nama;
		}

		$this->template->set([
			'type'		 => $type,
			'header'	 => $data,
			'details' 	=> $data_detail,
			'kasbon_pr' => $kasbon_pr,
			'data_detail_pr_kasbon' => $data_detail_pr_kasbon,
			'data_req_payment' => $get_req_payment,
			'list_coa' => $list_coa
		]);
		$this->template->render('detail_approve');
		$this->completeAudit('Membuka detail approval pembayaran', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => count($data_detail)));
	}

	public function approval_payment_checker($type = null, $id = null)
	{
		$auditQueriesOk = true;
		$type = $_GET['type'] ?? $type;
		$id_exp = $_GET['id'] ?? $id;
		$this->beginAudit(__FUNCTION__, array('tipe' => is_string($type) ? $type : null,
			'request_id' => is_scalar($id_exp) ? $id_exp : null), array('row_count'));
		if (!is_scalar($id_exp) || (string) $id_exp === '' || !in_array($type,
			array('expense', 'kasbon', 'transportasi', 'nonpo', 'periodik', 'direct_payment'), true)) {
			$this->completeAudit('Detail approval tidak dapat dibuka', 0, array('reason' => 'invalid_parameter'));
			echo 'Data tidak ditemukan'; return;
		}

		$get_id = $this->db->get_where('request_payment', ['id' => $id_exp])->row();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		if (!$get_id) {
			$this->completeAudit('Request Payment tidak ditemukan', 0, array('reason' => 'request_not_found'));
			echo 'Data tidak ditemukan'; return;
		}
		$id = $get_id->ids;

		$this->template->title('Approval Payment');

		/* Expense */
		if (isset($type) && $type == 'expense') {
			$data 			= $this->db->get_where('tr_expense', ['id' => $id])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_expense_detail', ['no_doc' => $data->no_doc])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		}

		/* Kasbon */
		$kasbon_pr = 0;
		$data_detail_pr_kasbon = '';
		if (isset($type) && $type == 'kasbon') {
			$data 			= $this->db->get_where('tr_kasbon', ['id' => $id])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_kasbon', ['id' => $id])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!empty($data->id_pr)) {
				$kasbon_pr = 1;
				$data_detail_pr_kasbon = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $data->no_doc])->result();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			}
		}

		/* Transportasi */
		if (isset($type) && $type == 'transportasi') {
			$data 			= $this->db->get_where('tr_transport_req', ['id' => $id])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_transport', ['no_req' => $data->no_doc])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		}

		/* NON PO */
		if (isset($type) && $type == 'nonpo') {
			$data 			= $this->db->get_where('tr_non_po_header', ['id' => $id])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_non_po_detail', ['no_doc' => $data->no_doc])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		}

		/* Periodik/Rutin */
		if (isset($type) && $type == 'periodik') {
			$data 			= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		}

		// Direct Payment
		if (isset($type) && $type == 'direct_payment') {
			$data 			= $this->db->get_where('tr_direct_payment', ['no_doc' => $get_id->no_doc])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$data) {
				$this->completeAudit('Sumber approval tidak ditemukan', 0, array('reason' => 'source_not_found'));
				echo 'Data tidak ditemukan'; return;
			}
			$data_detail	= $this->db->get_where('tr_direct_payment', ['no_doc' => $get_id->no_doc])->result();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		}

		// $data_budget 	= $this->All_model->GetComboBudget('', 'EXPENSE', date('Y'));
		// $data_pc 		= $this->All_model->GetPettyCashCombo();

		// $this->template->set('data_pc', $data_pc);
		// $this->template->set('data_budget', $data_budget);
		// $this->template->set('data_detail', $data_detail);
		// $this->template->set('status', $this->status);
		// $this->template->set('data', $data);
		// $this->template->set('stsview', 'view');

		$get_req_payment = $this->db->get_where('request_payment', ['id' => $id_exp])->row_array();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		$list_coa = [];
		$get_coa = $this->db->get(DBACC . '.coa_master')->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		foreach ($get_coa as $item_coa) {
			$list_coa[$item_coa->no_perkiraan] = $item_coa->nama;
		}

		$this->template->set([
			'type'		 			=> $type,
			'header'	 			=> $data,
			'details' 				=> $data_detail,
			'kasbon_pr' 			=> $kasbon_pr,
			'data_detail_pr_kasbon' => $data_detail_pr_kasbon,
			'data_req_payment' 		=> $get_req_payment,
			'list_coa' 				=> $list_coa
		]);
		$this->template->render('detail_approve_checker');
		$this->completeAudit('Membuka detail approval pembayaran', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => count($data_detail)));
	}


	/* public function save_approval()
	{
		$status	= $this->input->post("status");
		$this->db->trans_begin();
		if (!empty($status)) {
			foreach ($status as $val) {
				$data =  array(
					'status' => 1,
					'approved_by' => $this->auth->user_name(),
					'approved_on' => date("Y-m-d h:i:s"),
				);
				$this->All_model->dataUpdate('request_payment', $data, array('id' => $val));
			}
		}
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
		} else {
			$this->db->trans_commit();
			$result = true;
		}
		$param = array(
			'save' => $result
		);
		echo json_encode($param);
	} */


	/* 
	Update by Hikmat A.R (16/08)
	*/
	private function _getIdPayment($date)
	{
		$count 		= 1;
		//		$m 			= date_format(date_create($date), 'm');
		$y 			= date_format(date_create($date), 'Y');

		$sql 		= "SELECT count(id) as max_id FROM payment_approve where YEAR(tgl_doc) = '$y'";
		$max_id 	= $this->db->query($sql)->row()->max_id;

		if ($max_id > 0) {
			$max_id = (int)$max_id;
			$count 	= $max_id + 1;
		}
		$new_id  	= 'PAY' . $y . str_pad($count, 5, '0', STR_PAD_LEFT);
		return  $new_id;
	}


	private function _getIdDetail($payment_id)
	{
		$count 		= 1;
		$sql 		= "SELECT MAX(RIGHT(id,2)) as max_id FROM payment_approve_details where payment_id = '$payment_id'";
		$max_id 	= $this->db->query($sql)->row()->max_id;

		if ($max_id > 0) {
			$count 	= $max_id + 1;
		}

		// $new_id  	= 'PAY' . date('ym') . '-' . str_pad($count, 3, '0', STR_PAD_LEFT);
		return  $count;
	}

	public function save_approval_cons()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array(), array('no_dokumen', 'payment_id', 'item_count'));
		$id = $this->input->post('id');
		$no_doc_sendigs = $this->input->post('no_doc_sendigs');
		$id_expense = $this->input->post('id_expense');

		if (($no_doc_sendigs !== null && !is_scalar($no_doc_sendigs)) ||
			($id_expense !== null && !is_scalar($id_expense))) {
			$this->auditApprovalFailure('status', 'invalid_parameter'); return;
		}
		if ((!is_scalar($no_doc_sendigs) || (string) $no_doc_sendigs === '') &&
			(!is_scalar($id_expense) || (string) $id_expense === '')) {
			$this->auditApprovalFailure('status', 'invalid_parameter'); return;
		}
		$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $no_doc_sendigs))->row();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		$get_user = $this->db->get_where('users', array('id_user' => $this->auth->user_id()))->row();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		if (!$get_user) { $this->auditApprovalFailure('status', 'actor_not_found'); return; }
		if (!empty($get_request_payment)) {
			$get_kasbon = $this->db->get_where('tr_kasbon', array('no_doc' => $no_doc_sendigs))->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$get_kasbon) { $this->auditApprovalFailure('status', 'source_not_found'); return; }

			$no_coa_bank = explode(' - ', $get_request_payment->bank_name);
			$no_coa_bank = $no_coa_bank[0];

			$kode_bank = '';
			$get_kode_bank = $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $no_coa_bank])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!empty($get_kode_bank)) {
				$kode_bank = $get_kode_bank->kode_bank;
			}

			$Id = $this->Request_payment_model->generate_id_payment($kode_bank);
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$Id) { $this->auditApprovalFailure('status', 'generate_failure'); return; }

			$header = [
				'id' => $Id,
				'no_doc' => $no_doc_sendigs,
				'nama' => $get_user->nm_lengkap,
				'tgl_doc' => $get_kasbon->tgl_doc,
				'keperluan' => $get_kasbon->keperluan,
				'tipe' => 'kasbon',
				'jumlah' => $get_kasbon->jumlah_kasbon,
				'status' => '1',
				'tanggal' => date('Y-m-d'),
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s'),
				'bank_id' => $get_kasbon->bank_id,
				'accnumber' => $get_kasbon->accnumber,
				'accname' => $get_kasbon->accname,
				'ids' => $get_kasbon->id,
				'currency' => $get_request_payment->currency,
				'bank_name' => $get_request_payment->bank_name,
				'link_doc' => $get_request_payment->link_doc
			];

			$id_detail = $this->Request_payment_model->generate_id_detail(1);
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$id_detail) { $this->auditApprovalFailure('status', 'generate_failure'); return; }

			$detail = [
				'id' => $id_detail,
				'payment_id' => $Id,
				'no_doc' => $no_doc_sendigs,
				'tgl_doc' => $get_kasbon->tgl_doc,
				'deskripsi' => $get_kasbon->keterangan,
				'qty' => 1,
				'harga' => $get_kasbon->jumlah_kasbon,
				'total' => $get_kasbon->jumlah_kasbon,
				'keterangan' => $get_kasbon->keterangan,
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s')
			];
		} else {
			$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $id_expense))->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

			if (!$get_request_payment) { $this->auditApprovalFailure('status', 'request_not_found'); return; }

			$get_expense = $this->db->get_where('tr_expense', array('no_doc' => $id_expense))->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$get_expense) { $this->auditApprovalFailure('status', 'source_not_found'); return; }

			$no_coa_bank = explode(' - ', $get_request_payment->bank_name);
			$no_coa_bank = $no_coa_bank[0];

			$kode_bank = '';
			$get_kode_bank = $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $no_coa_bank])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!empty($get_kode_bank)) {
				$kode_bank = $get_kode_bank->kode_bank;
			}

			$Id = $this->Request_payment_model->generate_id_payment($kode_bank);
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$Id) { $this->auditApprovalFailure('status', 'generate_failure'); return; }

			$header = [
				'id' => $Id,
				'no_doc' => $id_expense,
				'nama' => $get_user->nm_lengkap,
				'tgl_doc' => $get_expense->tgl_doc,
				'keperluan' => $get_expense->informasi,
				'tipe' => 'expense',
				'jumlah' => (!empty($get_expense->kurang_bayar) && $get_expense->kurang_bayar > 0) ? $get_expense->kurang_bayar : (!empty($get_request_payment->jumlah) ? $get_request_payment->jumlah : $get_expense->jumlah),
				'status' => '1',
				'tanggal' => date('Y-m-d'),
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s'),
				'bank_id' => $get_expense->bank_id,
				'accnumber' => $get_expense->accnumber,
				'accname' => $get_expense->accname,
				'ids' => $get_expense->id,
				'currency' => $get_request_payment->currency,
				'bank_name' => $get_request_payment->bank_name,
				'link_doc' => $get_request_payment->link_doc
			];

			$id_detail = $this->Request_payment_model->generate_id_detail(1);
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$id_detail) { $this->auditApprovalFailure('status', 'generate_failure'); return; }

			$detail = [
				'id' => $id_detail,
				'payment_id' => $Id,
				'no_doc' => $id_expense,
				'tgl_doc' => $get_expense->tgl_doc,
				'deskripsi' => $get_expense->informasi,
				'qty' => 1,
				'harga' => (!empty($get_expense->kurang_bayar) && $get_expense->kurang_bayar > 0) ? $get_expense->kurang_bayar : (!empty($get_request_payment->jumlah) ? $get_request_payment->jumlah : $get_expense->jumlah),
				'total' => (!empty($get_expense->kurang_bayar) && $get_expense->kurang_bayar > 0) ? $get_expense->kurang_bayar : (!empty($get_request_payment->jumlah) ? $get_request_payment->jumlah : $get_expense->jumlah),
				'keterangan' => $get_expense->informasi,
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s')
			];
		}

		if (!$auditQueriesOk || $this->auditReadStatus() === 0) { $this->auditApprovalFailure('status', 'query_failure'); return; }
		if ($this->db->trans_begin() === false) { $this->auditApprovalFailure('status', 'begin_failure'); return; }
		$writesOk = true;

		$insert_payment = $this->db->insert('payment_approve', $header);
		if (!$insert_payment) {
			$this->db->trans_rollback();

			$this->auditApprovalFailure('status', 'insert_failure'); return;
		}

		$insert_payment_detail = $this->db->insert('payment_approve_details', $detail);
		if (!$insert_payment_detail) {
			$this->db->trans_rollback();

			$this->auditApprovalFailure('status', 'insert_failure'); return;
		}

		if ($get_request_payment->tipe == 'kasbon') {
			$arr_update_kasbon = [
				'status' => 3
			];

			$update_kasbon = $this->db->update('tr_kasbon', $arr_update_kasbon, array('no_doc' => $no_doc_sendigs));
			$writesOk = $update_kasbon !== false && $writesOk;
		} else {
			$arr_update_expense = [
				'status' => 3
			];

			$update_expense = $this->db->update('tr_expense', $arr_update_expense, array('no_doc' => $id_expense));
			$writesOk = $update_expense !== false && $writesOk;
		}

		$update_request_payment = $this->db->update('request_payment', ['status' => 2], ['no_doc' => $no_doc_sendigs]);
		$writesOk = $update_request_payment !== false && $writesOk;
		$update_request_payment = $this->db->update('request_payment', ['status' => 2], ['no_doc' => $id_expense]);
		$writesOk = $update_request_payment !== false && $writesOk;

		if (!$auditQueriesOk || !$writesOk || $this->db->trans_status() === false || $this->db->trans_commit() === false) {
			$this->db->trans_rollback();

			$valid = 0;
			$msg = 'Please, try again later !';
		} else {

			$valid = 1;
			$msg = 'Data has been approved !';
		}

		$hasil = [
			'status' => $valid,
			'msg' => $msg
		];

		$this->completeAudit('Menyetujui pembayaran konsultan', $valid, array(
			'no_dokumen' => $header['no_doc'], 'payment_id' => $Id, 'item_count' => 1,
			'outcome' => $valid ? 'approved' : 'transaction_failure'));
		echo json_encode($hasil);
	}

	public function save_approval()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array(), array('no_dokumen', 'tipe', 'payment_id', 'item_count', 'amount'));
		$Data = $this->input->post();
		if (!is_array($Data) || !is_scalar($Data['no_doc'] ?? null) || (string) $Data['no_doc'] === '' ||
			!is_scalar($Data['id'] ?? null) || (string) $Data['id'] === '' ||
			!in_array($Data['tipe'] ?? null, array('expense', 'kasbon', 'transportasi', 'nonpo', 'periodik', 'direct_payment', 'petty_cash_hutang'), true) ||
			!is_array($Data['item'] ?? null) || !$Data['item']) {
			$this->auditApprovalFailure('save', 'invalid_selection'); return;
		}
		foreach ($Data['item'] as $item) {
			if (!is_array($item) || ($Data['tipe'] !== 'petty_cash_hutang' &&
				(!is_scalar($item['id'] ?? null) || (string) $item['id'] === '')) ||
				($Data['tipe'] === 'petty_cash_hutang' && (!is_scalar($item['no_doc'] ?? null) || (string) $item['no_doc'] === ''))) {
				$this->auditApprovalFailure('save', 'invalid_item'); return;
			}
		}
		$header 	= $this->db->get_where('request_payment', ['no_doc' => $Data['no_doc'], 'tipe' => $Data['tipe'], 'ids' => $Data['id']])->row_array();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		if ($Data['tipe'] == 'direct_payment') {
			$header 	= $this->db->get_where('request_payment', ['no_doc' => $Data['no_doc'], 'tipe' => $Data['tipe']])->row_array();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		}
		if (!$header) { $this->auditApprovalFailure('save', 'request_not_found'); return; }
		// $Id 		= $this->_getIdPayment(str_replace('/', '-', $Data['date']));

		$no_coa_bank = explode(' - ', $header['bank_name']);
		$no_coa_bank = $no_coa_bank[0];

		$kode_bank = '';
		$get_kode_bank = $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $no_coa_bank])->row();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		if (!empty($get_kode_bank)) {
			$kode_bank = $get_kode_bank->kode_bank;
		}

		$Id = $this->Request_payment_model->generate_id_payment($kode_bank);
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		if (!$Id) { $this->auditApprovalFailure('save', 'generate_failure'); return; }

		// $detail = 
		$ArrDetail 			= [];
		// $idDetail 			= $this->_getIdDetail($Id);

		// print_r($this->Request_payment_model->generate_id_detail());
		// exit;

		$n = 0;
		foreach ($Data['item'] as $detail) {
			$n++;
			// $idDetail++;
			$id_detail = $this->Request_payment_model->generate_id_detail($n);
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		if (!$id_detail) { $this->auditApprovalFailure('save', 'generate_failure'); return; }

			if ($Data['tipe'] == 'expense') {
				$dtl 				= $this->db->get_where('tr_expense_detail', ['id' => $detail['id']])->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$dtl) { $this->auditApprovalFailure('save', 'source_not_found'); return; }
				$expense			= $this->db->get_where('tr_expense', ['id' => $Data['id']])->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$expense) { $this->auditApprovalFailure('save', 'source_not_found'); return; }

				if (!empty($dtl->kasbon) && $dtl->kasbon > 0) {
					$harga = ($dtl->kasbon * -1);
					$total = ($dtl->kasbon * -1);
				} else {
					$harga = $dtl->harga;
					$total = $dtl->total_harga;
				}

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tanggal,
					'deskripsi' 	=> $dtl->deskripsi,
					'qty' 			=> $dtl->qty,
					'harga' 		=> $harga,
					'total' 		=> $total,
					'keterangan' 	=> $dtl->keterangan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> $dtl->coa,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '2',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateExpense[] = [
					'id' 			=> $expense->id,
					'status' 		=> '3',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];

				if (!empty($dtl->kasbon) && $dtl->kasbon > 0) {
					$Harga[] 		= ($dtl->kasbon * -1);
				} else {
					$Harga[] 		= ($dtl->harga * $dtl->qty);
				}
			}

			if ($Data['tipe'] == 'kasbon') {
				$dtl 				= $this->db->get_where('tr_kasbon', ['id' => $detail['id']])->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$dtl) { $this->auditApprovalFailure('save', 'source_not_found'); return; }

				if ($dtl->kurang_bayar != null) {
					$nilai = $dtl->kurang_bayar;
				} else {
					$nilai = $dtl->jumlah_kasbon;
				}

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tgl_doc,
					'deskripsi' 	=> $dtl->keperluan,
					'qty' 			=> '1',
					'harga' 		=> $nilai,
					'total' 		=> $nilai,
					'keterangan' 	=> $dtl->keperluan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> $dtl->coa,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '3',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $nilai;
			}

			if ($Data['tipe'] == 'transportasi') {
				$dtl 				= $this->db->get_where('tr_transport', ['id' => $detail['id']])->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$dtl) { $this->auditApprovalFailure('save', 'source_not_found'); return; }
				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_req,
					'tgl_doc' 		=> $dtl->tgl_doc,
					'deskripsi' 	=> $dtl->keperluan,
					'qty' 			=> '1',
					'harga' 		=> $dtl->jumlah_kasbon,
					'total' 		=> $dtl->jumlah_kasbon,
					'keterangan' 	=> $dtl->keperluan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> null,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '2',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $dtl->jumlah_kasbon;
			}

			if ($Data['tipe'] == 'nonpo') {
				$dtl 				= $this->db->get_where('tr_non_po_detail', ['id' => $detail['id']])->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$dtl) { $this->auditApprovalFailure('save', 'source_not_found'); return; }

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tgl_pr,
					'deskripsi' 	=> $dtl->deskripsi,
					'qty' 			=> '1',
					'harga' 		=> $dtl->nilai_satuan_request,
					'total' 		=> $dtl->total_request,
					'keterangan' 	=> $dtl->keterangan,
					// 'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> null,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '1',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $dtl->total_request;
			}

			if ($Data['tipe'] == 'periodik') {
				$dtl 				= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $detail['id']])->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$dtl) { $this->auditApprovalFailure('save', 'source_not_found'); return; }

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tanggal,
					'deskripsi' 	=> $dtl->keterangan,
					'qty' 			=> '1',
					'harga' 		=> $dtl->nilai,
					'total' 		=> $dtl->nilai,
					'keterangan' 	=> $dtl->keterangan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> $dtl->coa,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '1',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $dtl->nilai;
			}

			if ($Data['tipe'] == 'direct_payment') {
				$dtl = $this->db->get_where('tr_direct_payment', ['id' => $detail['id']])->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$dtl) { $this->auditApprovalFailure('save', 'source_not_found'); return; }
				$data_request_payment = $this->db->get_where('request_payment', ['no_doc' => $dtl->no_doc])->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$data_request_payment) { $this->auditApprovalFailure('save', 'source_not_found'); return; }

				$nilai = $dtl->grand_total;

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tgl_doc,
					'deskripsi' 	=> $dtl->deskripsi,
					'qty' 			=> '1',
					'harga' 		=> $nilai,
					'total' 		=> $nilai,
					'keterangan' 	=> $dtl->deskripsi,
					'doc_file' 		=> $data_request_payment->link_doc,
					'coa' 			=> '',
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'sts' 		=> '3'
				];
				$Harga[] 		= $nilai;
			}

			if ($Data['tipe'] == 'petty_cash_hutang') {
				$dtl = $this->db->get_where('request_payment', ['no_doc' => $detail['no_doc'], 'tipe' => 'petty_cash_hutang'])->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$dtl) { $this->auditApprovalFailure('save', 'source_not_found'); return; }

				$nilai = $dtl->jumlah;

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tgl_doc,
					'deskripsi' 	=> $dtl->keperluan,
					'qty' 			=> '1',
					'harga' 		=> $nilai,
					'total' 		=> $nilai,
					'keterangan' 	=> $dtl->keperluan,
					'doc_file' 		=> '',
					'coa' 			=> '',
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $nilai;
			}

			$id_detail = preg_replace_callback('/[A-Za-z0-9]+\z/', static fn($part) => str_increment($part[0]), $id_detail);
		}

		if ($Data['tipe'] == 'expense' && isset($expense) && !empty($expense->kurang_bayar) && $expense->kurang_bayar > 0) {
			$header['jumlah'] 	= $expense->kurang_bayar;
		} else {
			$header['jumlah'] 	= array_sum($Harga);
		}
		$header['status'] 	= '1';

		if (!$auditQueriesOk || $this->auditReadStatus() === 0) { $this->auditApprovalFailure('save', 'query_failure'); return; }
		if ($this->db->trans_begin() === false) { $this->auditApprovalFailure('save', 'begin_failure'); return; }
		$writesOk = true;

		if (($header)) {
			$header['id'] = $Id;
			$header['approved_by'] = $this->auth->user_name();
			$header['approved_on'] = date("Y-m-d h:i:s");
			$exist_data = $this->db->get_where('payment_approve', ['id' => $Data['id'], 'tipe' => $Data['tipe']])->num_rows();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

			if ($exist_data != '0') {
				$this->db->trans_rollback(); $this->auditApprovalFailure('save', 'already_exists'); return;
			}
			if ($exist_data == '0') {
				$insert_payment_approve = $this->db->insert('payment_approve', $header);
				if (!$insert_payment_approve) {
					$this->db->trans_rollback();
					$this->auditApprovalFailure('save', 'insert_failure'); return;
				}
				// print_r($this->db->last_query());
				// exit;
			}
		}

		/* Details */
		if ($ArrDetail) {

			// print_r($ArrDetail);
			// exit;

			if ($Data['tipe'] == 'expense') {

				$writesOk = $this->db->insert_batch('payment_approve_details', $ArrDetail) !== false && $writesOk;
				// print_r($this->db->last_query());
				// exit;
				$writesOk = $this->db->update_batch('tr_expense', $updateExpense, 'id') !== false && $writesOk;
				$writesOk = $this->db->update_batch('tr_expense_detail', $updateDetail, 'id') !== false && $writesOk;

				// Update request_payment
				$no_doc = '';
				$get_no_doc = $this->db->select('no_doc')->get_where('tr_expense', ['id' => $Data['id']])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$get_no_doc) { $this->db->trans_rollback(); $this->auditApprovalFailure('save', 'source_not_found'); return; }
				$no_doc = $get_no_doc['no_doc'];

				$countData 		= $this->db->get_where('tr_expense_detail', ['no_doc' => $Data['no_doc']])->num_rows();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				$actualPayment 	= $this->db->get_where('tr_expense_detail', ['no_doc' => $Data['no_doc'], 'status >=' => '1'])->num_rows();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

				// $get_expense_detail = $this->db->get_where('tr_expense_detail', ['id' => $Data['id']])->row_array();

				// $data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_expense_detail['no_doc']])->row_array();

				// if ($countData > $actualPayment) {
				// 	$this->db->update('request_payment', ['status' => '1'], ['no_doc' => $get_expense_detail['no_doc']]);
				// } elseif (($countData == $actualPayment)) {

				// print_r($no_doc);
				// exit;
				$writesOk = $this->db->update('request_payment', ['status' => '2'], ['no_doc' => $no_doc]) !== false && $writesOk;
				// }

			}


			if ($Data['tipe'] == 'kasbon') {
				$writesOk = $this->db->insert_batch('payment_approve_details', $ArrDetail) !== false && $writesOk;
				$writesOk = $this->db->update_batch('tr_kasbon', $updateDetail, 'id') !== false && $writesOk;

				// Update request_payment
				$countData 		= $this->db->get_where('tr_kasbon', ['id' => $Data['id']])->num_rows();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				$actualPayment 	= $this->db->get_where('tr_kasbon', ['id' => $Data['id'], 'status >=' => '3'])->num_rows();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

				$get_kasbon = $this->db->get_where('tr_kasbon', ['id' => $Data['id']])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$get_kasbon) { $this->db->trans_rollback(); $this->auditApprovalFailure('save', 'source_not_found'); return; }

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_kasbon['no_doc'], 'status' => 0])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$data_request_payment) { $this->db->trans_rollback(); $this->auditApprovalFailure('save', 'source_not_found'); return; }

				if ($countData > $actualPayment) {
					$writesOk = $this->db->update('request_payment', ['status' => '1'], ['id' => $data_request_payment['id']]) !== false && $writesOk;
				} elseif (($countData == $actualPayment)) {
					$writesOk = $this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]) !== false && $writesOk;
				}
			}

			if ($Data['tipe'] == 'transportasi') {
				$writesOk = $this->db->insert_batch('payment_approve_details', $ArrDetail) !== false && $writesOk;
				$writesOk = $this->db->update_batch('tr_transport', $updateDetail, 'id') !== false && $writesOk;

				// Update request_payment
				$countData 		= $this->db->get_where('tr_transport', ['id' => $Data['id']])->num_rows();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				$actualPayment 	= $this->db->get_where('tr_transport', ['id' => $Data['id'], 'status >=' => '2'])->num_rows();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

				$get_transport = $this->db->get_where('tr_transport_req', ['id' => $Data['id']])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$get_transport) { $this->db->trans_rollback(); $this->auditApprovalFailure('save', 'source_not_found'); return; }

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_transport['no_doc']])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$data_request_payment) { $this->db->trans_rollback(); $this->auditApprovalFailure('save', 'source_not_found'); return; }

				if ($countData > $actualPayment) {
					$writesOk = $this->db->update('request_payment', ['status' => '1'], ['id' => $data_request_payment['id']]) !== false && $writesOk;
				} elseif (($countData == $actualPayment)) {
					$writesOk = $this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]) !== false && $writesOk;
				}
			}

			if ($Data['tipe'] == 'nonpo') {
				$writesOk = $this->db->insert_batch('payment_approve_details', $ArrDetail) !== false && $writesOk;
				$writesOk = $this->db->update_batch('tr_non_po_detail', $updateDetail, 'id') !== false && $writesOk;

				// Update request_payment
				$countData 		= $this->db->get_where('tr_non_po_detail', ['id' => $Data['id']])->num_rows();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				$actualPayment 	= $this->db->get_where('tr_non_po_detail', ['id' => $Data['id'], 'status >=' => '1'])->num_rows();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

				$get_nonpo = $this->db->get_where('tr_non_po_detail', ['id' => $Data['id']])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$get_nonpo) { $this->db->trans_rollback(); $this->auditApprovalFailure('save', 'source_not_found'); return; }

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_nonpo['no_doc']])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$data_request_payment) { $this->db->trans_rollback(); $this->auditApprovalFailure('save', 'source_not_found'); return; }

				if ($countData > $actualPayment) {
					$writesOk = $this->db->update('request_payment', ['status' => '1'], ['id' => $data_request_payment['id']]) !== false && $writesOk;
				} elseif (($countData == $actualPayment)) {
					$writesOk = $this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]) !== false && $writesOk;
				}
			}

			if ($Data['tipe'] == 'periodik') {
				$writesOk = $this->db->insert_batch('payment_approve_details', $ArrDetail) !== false && $writesOk;
				$writesOk = $this->db->update_batch('tr_pengajuan_rutin_detail', $updateDetail, 'id') !== false && $writesOk;

				// Update request_payment
				$countData 		= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $Data['id']])->num_rows();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				$actualPayment 	= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $Data['id'], 'status >=' => '1'])->num_rows();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

				$get_nonpo = $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $Data['id']])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$get_nonpo) { $this->db->trans_rollback(); $this->auditApprovalFailure('save', 'source_not_found'); return; }

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_nonpo['no_doc']])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$data_request_payment) { $this->db->trans_rollback(); $this->auditApprovalFailure('save', 'source_not_found'); return; }

				// if ($countData > $actualPayment) {
				// 	$this->db->update('request_payment', ['status' => '1'], ['id' => $data_request_payment['id']]);
				// } elseif (($countData == $actualPayment)) {
				// 	$this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]);
				// }
				$writesOk = $this->db->update('request_payment', ['status' => '2'], ['no_doc' => $get_nonpo['no_doc'], 'ids' => $get_nonpo['id']]) !== false && $writesOk;
				// if(!$update_request_payment){
				// 	print_r($this->db->error()['message']);
				// 	exit;
				// }
			}

			if ($Data['tipe'] == 'direct_payment') {
				$writesOk = $this->db->insert_batch('payment_approve_details', $ArrDetail) !== false && $writesOk;
				$writesOk = $this->db->update_batch('tr_direct_payment', $updateDetail, 'id') !== false && $writesOk;

				// Update request_payment
				$get_kasbon = $this->db->get_where('tr_direct_payment', ['id' => $Data['id']])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$get_kasbon) { $this->db->trans_rollback(); $this->auditApprovalFailure('save', 'source_not_found'); return; }

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_kasbon['no_doc']])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$data_request_payment) { $this->db->trans_rollback(); $this->auditApprovalFailure('save', 'source_not_found'); return; }

				$writesOk = $this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]) !== false && $writesOk;
			}

			if ($Data['tipe'] == 'petty_cash_hutang') {
				$writesOk = $this->db->insert_batch('payment_approve_details', $ArrDetail) !== false && $writesOk;
				$writesOk = $this->db->update('request_payment', ['status' => '2'], ['no_doc' => $Data['no_doc'], 'tipe' => 'petty_cash_hutang']) !== false && $writesOk;
			}
		}

		if (!$auditQueriesOk || !$writesOk || $this->db->trans_status() === FALSE || $this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			$result = false;
		} else {
			$result = true;
		}
		$param = array(
			'save' => $result
		);

		$this->completeAudit('Menyetujui Request Payment', $result ? 1 : 0, array(
			'no_dokumen' => $Data['no_doc'], 'tipe' => $Data['tipe'], 'payment_id' => $Id,
			'item_count' => count($ArrDetail), 'amount' => $header['jumlah'],
			'outcome' => $result ? 'approved' : 'transaction_failure'));
		echo json_encode($param);
	}

	public function save_approval_checker()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array(), array('no_dokumen', 'tipe', 'item_count', 'processed_count'));
		$post = $this->input->post();
		if (!is_array($post['item'] ?? null) || !is_scalar($post['no_doc'] ?? null) ||
			(string) $post['no_doc'] === '' || !is_string($post['tipe'] ?? null)) {
			$this->auditApprovalFailure('save', 'invalid_selection'); return;
		}
		foreach ($post['item'] as $item) {
			if (!is_array($item) || !is_scalar($item['id'] ?? null) || (string) $item['id'] === '') {
				$this->auditApprovalFailure('save', 'invalid_item'); return;
			}
			$where = array('no_doc' => $post['no_doc']);
			if ($post['tipe'] === 'periodik') { $where['ids'] = $item['id']; }
			$request = $this->db->get_where('request_payment', $where)->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$request) {
				$this->auditApprovalFailure('save', 'request_not_found'); return;
			}
		}
		$processed = 0;

		if (!$auditQueriesOk || $this->auditReadStatus() === 0) { $this->auditApprovalFailure('save', 'query_failure'); return; }
		if ($this->db->trans_begin() === false) { $this->auditApprovalFailure('save', 'begin_failure'); return; }
		$writesOk = true;

		foreach ($post['item'] as $item) :
			if (isset($item['id'])) {
				$processed++;
				if ($post['tipe'] == "periodik") {
					$writesOk = $this->db->update('request_payment', [
						'app_checker' => 1,
						'app_checker_by' => $this->auth->user_id(),
						'app_checker_date' => date('Y-m-d H:i:s')
					], [
						'no_doc' => $post['no_doc'],
						'ids' => $item['id']
					]) !== false && $writesOk;

					$writesOk = $this->db->update('tr_pengajuan_rutin_detail', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc'], 'id' => $item['id']]) !== false && $writesOk;
				} else {
					$writesOk = $this->db->update('request_payment', [
						'app_checker' => 1,
						'app_checker_by' => $this->auth->user_id(),
						'app_checker_date' => date('Y-m-d H:i:s')
					], [
						'no_doc' => $post['no_doc'],
						'app_checker' => null
					]) !== false && $writesOk;

					if ($post['tipe'] == "transportasi") {
						$writesOk = $this->db->update('tr_transport_req', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc']]) !== false && $writesOk;
						$writesOk = $this->db->update('tr_transport', ['req_payment' => 1], ['id' => $item['id']]) !== false && $writesOk;
					}
					if ($post['tipe'] == "expense") {
						$writesOk = $this->db->update('tr_expense', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc']]) !== false && $writesOk;
						$writesOk = $this->db->update('tr_expense_detail', ['req_payment' => 1], ['id' => $item['id']]) !== false && $writesOk;
					}
					if ($post['tipe'] == "kasbon") {
						$writesOk = $this->db->update('tr_kasbon', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc']]) !== false && $writesOk;
					}
				}
			}
		endforeach;

		if (!$auditQueriesOk || !$writesOk || $this->db->trans_status() === FALSE || $this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			$result = false;
		} else {
			$result = true;
		}
		$param = array(
			'save' => $result
		);

		$this->completeAudit('Menyetujui pemeriksaan Request Payment', $result ? 1 : 0, array(
			'no_dokumen' => $post['no_doc'], 'tipe' => $post['tipe'], 'item_count' => count($post['item']),
			'processed_count' => $result ? $processed : 0,
			'outcome' => !$result ? 'transaction_failure' : ($processed ? 'approved' : 'empty_selection')));
		echo json_encode($param);
	}

	public function list_payment()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array(), array('row_count'));
		$data_coa = $this->All_model->GetCoaCombo(5, 'a.no_perkiraan LIKE "%1101-02%" AND (a.kode_bank IS NOT NULL AND a.kode_bank <> "")');
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		$results = $this->Request_payment_model->GetListDataPayment('status IS NOT NULL');
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		$this->template->set('data_coa', $data_coa);
		$this->template->set('results', $results);
		$this->template->title('Payment');
		$this->template->render('list_payment');
		$this->completeAudit('Membuka daftar pembayaran', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => count($results)));
	}

	public function save_payment()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array(), array('document_ids', 'document_count', 'processed_count', 'upload_failed_count', 'journal_count'));
		$bank_coa		= $this->input->post("bank_coa");
		$keterangan		= $this->input->post("keterangan");
		$bank_nilai		= $this->input->post("bank_nilai");
		$bank_admin		= $this->input->post("bank_admin");
		$status			= $this->input->post("status");
		$no_doc			= $this->input->post("no_doc");
		$keperluan		= $this->input->post("keperluan");
		$tipe			= $this->input->post("tipe");
		$nama			= $this->input->post("nama");
		$ids			= $this->input->post("ids");
		if ($status !== null && !is_array($status)) { $this->auditApprovalFailure('hasil', 'invalid_selection'); return; }
		$status = $status ?? array();
		foreach ($status as $keys => $val) {
			if (!is_scalar($val) || (string) $val === '' || !is_scalar($bank_coa) || (string) $bank_coa === '') {
				$this->auditApprovalFailure('hasil', 'invalid_parameter'); return;
			}
			if (strpos((string) $val, 'RPA-') === 0) {
				$this->auditApprovalFailure('hasil', 'use_transfer_payment'); return;
			}
			foreach (array($bank_nilai, $bank_admin, $no_doc, $tipe, $nama, $keterangan) as $values) {
				if (!is_array($values) || !isset($values[$keys]) || !is_scalar($values[$keys])) {
					$this->auditApprovalFailure('hasil', 'invalid_item'); return;
				}
			}
			if ($tipe[$keys] === 'periodik' && (!is_array($ids) || !is_scalar($ids[$keys] ?? null))) {
				$this->auditApprovalFailure('hasil', 'invalid_item'); return;
			}
			if (!is_numeric($bank_nilai[$keys]) || !is_numeric($bank_admin[$keys]) ||
				!is_finite((float) $bank_nilai[$keys]) || !is_finite((float) $bank_admin[$keys])) {
				$this->auditApprovalFailure('hasil', 'invalid_amount'); return;
			}
			if ($bank_nilai[$keys] != 0) {
				$payment = $this->db->get_where('payment_approve', array('id' => $val))->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!$payment) { $this->auditApprovalFailure('hasil', 'payment_not_found'); return; }
			}
		}
		if (!$auditQueriesOk || $this->auditReadStatus() === 0) { $this->auditApprovalFailure('hasil', 'query_failure'); return; }
		if ($this->db->trans_begin() === false) { $this->auditApprovalFailure('hasil', 'begin_failure'); return; }
		$writesOk = true;
		$uploadFailed = 0;
		$jenis_jurnal = 'BUK030';
		$payment_date = date("Y-m-d");
		$det_Jurnaltes1 = array();
		$ix = 0;
		$config['upload_path'] = './assets/expense/';
		$config['allowed_types'] = 'pdf|jpg|jpeg|png|webp|doc|docx|xls|xlsx';
		$config['remove_spaces'] = TRUE;
		$config['encrypt_name'] = TRUE;



		if (!empty($status)) {
			foreach ($status as $keys => $val) {
				if ($bank_nilai[$keys] <> 0) {
					$filenames = "";
					if (!empty($_FILES['doc_file_' . $val]['name'])) {
						$_FILES['file']['name'] = $_FILES['doc_file_' . $val]['name'];
						$_FILES['file']['type'] = $_FILES['doc_file_' . $val]['type'];
						$_FILES['file']['tmp_name'] = $_FILES['doc_file_' . $val]['tmp_name'];
						$_FILES['file']['error'] = $_FILES['doc_file_' . $val]['error'];
						$_FILES['file']['size'] = $_FILES['doc_file_' . $val]['size'];
						$this->load->library('upload', $config);
						$this->upload->initialize($config);
						if ($this->upload->do_upload('file')) {
							$uploadData = $this->upload->data();
							$filenames = $uploadData['file_name'];
						} else { $uploadFailed++; }
					}

					$ix++;
					$nomor_jurnal = $jenis_jurnal . date("ymd") . rand(1000, 9999) . $ix;
					$data =  array(
						'keterangan' => $keterangan[$keys],
						'bank_nilai' => $bank_nilai[$keys],
						'bank_admin' => $bank_admin[$keys],
						'bank_coa' => $bank_coa,
						'doc_file' => $filenames,
						'status' => 2,
						'pay_by' => $this->auth->user_name(),
						'pay_on' => date("Y-m-d h:i:s")
					);

					$updated = $this->All_model->dataUpdate('payment_approve', $data, array('id' => $val));
					$writesOk = $updated !== false && $updated >= 0 && $this->auditReadStatus() === 1 && $writesOk;
					require_once dirname(__DIR__, 2).'/pembayaran_material/libraries/Transport_paid_status.php';
					$writesOk = Transport_paid_status::mark($this->db, array($val)) && $writesOk;

					if ($tipe[$keys] == 'transportasi') {
						$coa = '';
						$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='" . $tipe[$keys] . "'")->row();
						$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
						if (!empty($rec)) {
							$coa = $rec->no_perkiraan;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $coa,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}
					if ($tipe[$keys] == 'kasbon') {
						$coa = '';
						$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='" . $tipe[$keys] . "'")->row();
						$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
						if (!empty($rec)) {
							$coa = $rec->no_perkiraan;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $rec->no_perkiraan ?? '',
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}

					if ($tipe[$keys] == 'expense') {
						$rec = $this->db->query("select * from tr_expense_detail where no_doc=? and status IN ('1', '2')", array($no_doc[$keys]))->result();
						$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
						// $rec = $this->db->get_where('payment_approve_details', ['payment_id' => $val])->result();
						$writesOk = $this->db->update('tr_expense_detail', ['status' => '2'], ['no_doc' => $no_doc[$keys]]) !== false && $writesOk;
						foreach ($rec as $record) {
							$coa = $record->coa;
							if (!empty($record->id_kasbon) || (!empty($record->kasbon) && $record->kasbon > 0)) {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $record->coa,
									'keterangan' => $keterangan[$keys],
									'no_request' => $no_doc[$keys],
									'debet' => 0,
									'kredit' => $record->kasbon,
									'no_reff' =>  $no_doc[$keys],
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $nama[$keys]
								);
							} else {
								$nilai_detail_expense = ($record->expense > 0) ? $record->expense : $record->total_harga;
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $record->coa,
									'keterangan' => $keterangan[$keys],
									'no_request' => $no_doc[$keys],
									'debet' => $nilai_detail_expense,
									'kredit' => 0,
									'no_reff' =>  $no_doc[$keys],
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $nama[$keys]
								);
							}
						}
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $coa,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}

					if ($tipe[$keys] == 'nonpo') {
						$coa = '';
						$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='" . $tipe[$keys] . "'")->row();
						$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
						if (!empty($rec)) {
							$coa = $rec->no_perkiraan;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $coa,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}

					if ($tipe[$keys] == 'periodik') {
						$coa = '';
						$rec = $this->db->query("select coa from tr_pengajuan_rutin_detail where id=? and no_doc=?", array($ids[$keys], $no_doc[$keys]))->row();
						$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
						if (!empty($rec)) {
							$coa = $rec->coa;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $coa,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}


					//bank coa
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $bank_coa,
						'keterangan' => $keterangan[$keys],
						'no_request' => $no_doc[$keys],
						'debet' => ($bank_nilai[$keys] < 0 ? ($bank_nilai[$keys] * -1) : 0),
						'kredit' => ($bank_nilai[$keys] >= 0 ? $bank_nilai[$keys] : 0),
						'no_reff' =>  $no_doc[$keys],
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $nama[$keys]
					);
					if ($bank_admin[$keys] > 0) {
						$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
						$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $bank_coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => 0,
							'kredit' => $bank_admin[$keys],
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
					}
				}
			}

			// print_r($det_Jurnaltes1);
			if ($det_Jurnaltes1) { $writesOk = $this->db->insert_batch('jurnal', $det_Jurnaltes1) !== false && $writesOk; }
		}

		if (!$auditQueriesOk || !$writesOk || $this->db->trans_status() === FALSE || $this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			$result = 0;
		} else {
			$result = 1;
		}
		$param = array(
			'hasil' => $result
		);
		$this->completeAudit('Menyimpan pembayaran dan jurnal', $result && !$uploadFailed ? 1 : 0, array(
			'document_ids' => array_values($status), 'document_count' => count($status),
			'processed_count' => $result ? $ix : 0, 'upload_failed_count' => $uploadFailed,
			'journal_count' => $result ? count($det_Jurnaltes1) : 0,
			'outcome' => !$result ? 'transaction_failure' : ($uploadFailed ? 'partial_upload_failure' : ($ix ? 'paid' : 'empty_selection'))));
		echo json_encode($param);
	}

	public function payment_jurnal_list()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array(), array('row_count'));
		$results = $this->Request_payment_model->GetListDataJurnal();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		$this->template->set('results', $results);
		$this->template->title('Payment Jurnal');
		$this->template->render('list_jurnal');
		$this->completeAudit('Membuka daftar jurnal pembayaran', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => count($results)));
	}
	public function view_jurnal($id)
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array('journal_id' => $id), array('row_count'));
		if (!is_scalar($id) || trim((string) $id) === '') {
			$this->completeAudit('Parameter jurnal tidak valid', 0, array('reason' => 'invalid_input')); return;
		}
		$data = $this->db->query("select * from jurnal where nomor=? order by kredit,debet,no_perkiraan", array($id))->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		$data_coa = $this->All_model->GetCoaCombo();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		$results = $this->Request_payment_model->GetListDataPayment('status=1');
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		$this->template->set('data', $data);
		$this->template->set('datacoa', $data_coa);
		$this->template->set('results', $results);
		$this->template->set('status', 'view');
		$this->template->title('Payment Jurnal');
		$this->template->render('form_jurnal');
		$this->completeAudit('Membaca view_jurnal', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => count($data)));
	}
	public function edit_jurnal($id)
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array('journal_id' => $id), array('row_count'));
		if (!is_scalar($id) || trim((string) $id) === '') {
			$this->completeAudit('Parameter jurnal tidak valid', 0, array('reason' => 'invalid_input')); return;
		}
		$data = $this->db->query("select * from jurnal where nomor=? order by kredit,debet,no_perkiraan", array($id))->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		$data_coa = $this->All_model->GetCoaCombo();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		$results = $this->Request_payment_model->GetListDataPayment('status=1');
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		$this->template->set('data', $data);
		$this->template->set('datacoa', $data_coa);
		$this->template->set('status', 'edit');
		$this->template->title('Payment Jurnal');
		$this->template->render('form_jurnal');
		$this->completeAudit('Membaca edit_jurnal', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => count($data)));
	}
	public function jurnal_save()
	{
		$this->beginAudit(__FUNCTION__, array(), array('journal_id', 'item_count', 'amount'));
		$id = $this->input->post("id");
		$no_perkiraan = $this->input->post("no_perkiraan");
		$keterangan = $this->input->post("keterangan");
		$debet = $this->input->post("debet");
		$kredit = $this->input->post("kredit");

		$tanggal		= $this->input->post('tanggal');
		$tipe			= $this->input->post('tipe');
		$no_reff        = $this->input->post('no_reff');
		$no_request		= $this->input->post('no_request');
		$jenis_jurnal	= $this->input->post('jenis_jurnal');
		$nocust         = $this->input->post('nocust');
		$total			= 0;
		$total_po		= $this->input->post('total_po');
		$itemsValid = is_array($id) && count($id) > 0;
		foreach (array($no_perkiraan, $keterangan, $debet, $kredit) as $values) {
			$itemsValid = is_array($values) && is_array($id) && array_keys($values) === array_keys($id) && $itemsValid;
		}
		if ($itemsValid) {
			foreach ($id as $i => $itemId) {
				$itemsValid = is_scalar($itemId) && (string) $itemId !== '' && is_scalar($no_perkiraan[$i])
					&& is_scalar($keterangan[$i]) && is_numeric($debet[$i]) && is_numeric($kredit[$i]) && $itemsValid;
			}
		}
		if (!$itemsValid || !is_string($tanggal) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)
			|| !is_scalar($tipe) || !is_scalar($no_reff)) {
			$this->batch3AuditFailure('save', 'invalid_input', false); return;
		}
		$Bln = substr($tanggal, 5, 2);
		$Thn = substr($tanggal, 0, 4);
		$Nomor_JV = $this->Jurnal_model->get_no_buk('101');
		if (!$Nomor_JV || $this->auditReadStatus() !== 1) { $this->batch3AuditFailure('save', 'journal_number_unavailable', false); return; }
		$session = $this->session->userdata('app_session');

		if ($this->db->trans_begin() === false) { $this->batch3AuditFailure('save', 'transaction_begin_failed', false); return; }
		$writesOk = true;
		foreach ($id as $i => $itemId) {
			$source = $this->db->get_where('jurnal', array('id' => $itemId))->row();
			if (!$source || $this->auditReadStatus() !== 1) {
				$this->db->trans_rollback(); $this->batch3AuditFailure('save', 'journal_unavailable', false); return;
			}
			$dataheader =  array(
				'stspos' => "1",
				'no_perkiraan' => $no_perkiraan[$i],
				'keterangan' => $keterangan[$i],
				'debet' => $debet[$i],
				'kredit' => $kredit[$i]
			);
			$total = ($total + $debet[$i]);
			$update = $this->All_model->DataUpdate('jurnal', $dataheader, array('id' => $id[$i]));
			$writesOk = $update !== false && $update >= 0 && $this->auditReadStatus() === 1 && $writesOk;

			$datadetail = array(
				'tipe'        	=> $tipe,
				'nomor'       	=> $Nomor_JV,
				'tanggal'     	=> $tanggal,
				'no_reff'     	=> $no_reff,
				'no_perkiraan'	=> $no_perkiraan[$i],
				'keterangan' 	=> $keterangan[$i],
				'debet' 		=> $debet[$i],
				'kredit' 		=> $kredit[$i]
			);
			$writesOk = $this->db->insert(DBACC . '.jurnal', $datadetail) !== false && $writesOk;
		}

		$keterangan	= 'Payment';
		$dataJVhead = array(
			'nomor' 	    	=> $Nomor_JV,
			'tgl'	         	=> $tanggal,
			'jml'	            => $total,
			'kdcab'				=> '101',
			'jenis_reff'	    => 'BUK',
			'no_reff' 		    => $no_reff,
			'jenis_ap'			=> 'V',
			'note'				=> $keterangan,
			'user_id'			=> $this->auth->user_name(),
			'ho_valid'			=> '',
			'batal'			    => '0'
		);
		$writesOk = $this->db->insert(DBACC . '.japh', $dataJVhead) !== false && $writesOk;
		$Qry_Update_Cabang_acc	 = "UPDATE " . DBACC . ".pastibisa_tb_cabang SET nobuk=nobuk + 1 WHERE nocab='101'";
		$writesOk = $this->db->query($Qry_Update_Cabang_acc) !== false && $this->auditReadStatus() === 1 && $writesOk;

		$result = $writesOk && $this->db->trans_status() !== false && $this->db->trans_commit() !== false;
		if (!$result) { $this->db->trans_rollback(); }
		$this->completeAudit('Menyimpan jurnal pembayaran', $result ? 1 : 0, array('journal_id' => $Nomor_JV,
			'item_count' => count($id), 'amount' => $total, 'outcome' => $result ? 'saved' : 'transaction_failure'));
		$param = array(
			'save' => $result
		);
		echo json_encode($param);
	}

	public function list_return()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array(), array('row_count'));
		// $controller			= 'request_payment/index';
		// $Arr_Akses			= getAcccesmenu($controller);
		// if ($Arr_Akses['read'] != '1') {
		// 	$this->session->set_flashdata("alert_data", "<div class=\"alert alert-warning\" id=\"flash-message\">You Don't Have Right To Access This Page, Please Contact Your Administrator....</div>");
		// 	redirect(site_url('dashboard'));
		// }
		// Hanya tampilkan EXPENSE REPORT (Pertanggungjawaban Kasbon) yang SUDAH DISETUJUI.
		// - Expense Report ditandai dengan adanya kasbon: id_kasbon IS NOT NULL ATAU total_kasbon > 0.
		//   (Membedakan dari Direct Expense biasa yang tidak punya kasbon.)
		// - "Disetujui" mencakup status 1 (Disetujui), 2 (Disetujui Management), dan
		//   3 (Selesai). Untuk kasus LEBIH KASBON, approve() men-set status = 3, jadi
		//   status=1 saja tidak cukup.
		// - Kolom tipe_penggantian / tipe_pengembalian bisa berisi '' (string kosong),
		//   NULL, atau '2'. Perlakukan '' & NULL sama seperti "belum diisi".
		$get_Data			= $this->db->query("SELECT a.id as ids,a.no_doc,a.created_by,c.nm_lengkap as nama,a.tgl_doc,a.informasi as keperluan, 'expense' as tipe,a.jumlah,a.total_kasbon,a.id_kasbon,null as tanggal,a.no_doc as id, bank_id, accnumber, accname FROM tr_expense a left join " . DBACC . ".coa_master as b on a.coa=b.no_perkiraan
		left join users c on a.nama=c.nm_lengkap WHERE a.status IN (1,2,3) and a.jumlah <> 0 AND a.exp_pib IS NULL AND a.exp_inv_po IS NULL AND (a.tipe_penggantian = '2' OR a.tipe_penggantian IS NULL OR a.tipe_penggantian = '') AND (a.tipe_pengembalian = '2' OR a.tipe_pengembalian IS NULL OR a.tipe_pengembalian = '') AND (a.id_kasbon IS NOT NULL OR a.total_kasbon > 0) ORDER BY a.tgl_doc DESC, a.id DESC")->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		// $menu_akses			= $this->master_model->getMenu();
		$data = array(
			'title'			=> 'Pengembalian Expense',
			// 'action'		=> 'index',
			'row'			=> $get_Data
			// 'data_menu'		=> $menu_akses
			// 'akses_menu'	=> $Arr_Akses
		);
		// history('View Pengembalian Expense');
		// $this->load->view('Request_payment/list_return', $data);

		$this->template->set($data);
		$this->template->title('Pengembalian Expense');
		$this->template->render('list_return');
		$this->completeAudit('Membaca list_return', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => count($get_Data)));
	}

	public function list_return_approval()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array(), array('row_count'));
		$data_pengembalian_expense = $this->db->query('SELECT * FROM tr_pengembalian_expense WHERE status IS null')->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		$this->template->set('data_pengembalian', $data_pengembalian_expense);
		$this->template->title('Approval Pengembalian Expense');
		$this->template->render('list_return_approval');
		$this->completeAudit('Membaca list_return_approval', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => count($data_pengembalian_expense)));
	}

	public function reject_approval()
	{
		$post = $this->input->post();
		$this->beginAudit(__FUNCTION__, array('no_dokumen' => $post['no_doc'] ?? null,
			'approval_level' => $post['tingkat_approval'] ?? null), array('tipe', 'item_count'));
		if (!is_array($post) || !is_scalar($post['no_doc'] ?? null) || trim((string) $post['no_doc']) === ''
			|| !in_array($post['tingkat_approval'] ?? null, array(1, 2, '1', '2'), true)
			|| !is_scalar($post['reject_reason'] ?? null) || !is_scalar($post['tipe'] ?? null)) {
			$this->batch3AuditFailure('save', 'invalid_input'); return;
		}

		if ($this->db->trans_begin() === false) { $this->batch3AuditFailure('save', 'transaction_begin_failed'); return; }
		$writesOk = true;

		$get_req_payment = $this->db->get_where('request_payment', ['no_doc' => $post['no_doc']])->row_array();
		if (!$get_req_payment || $this->auditReadStatus() !== 1) {
			$this->db->trans_rollback(); $this->batch3AuditFailure('save', 'request_unavailable'); return;
		}
		$sourceType = $get_req_payment['tipe'];
		if (!in_array($sourceType, array('transportasi', 'kasbon', 'expense', 'periodik', 'nonpo', 'direct_payment'), true)
			|| $post['tipe'] !== $sourceType) {
			$this->db->trans_rollback(); $this->batch3AuditFailure('save', 'invalid_type'); return;
		}
		if ($sourceType === 'periodik') {
			$itemsValid = is_array($post['item'] ?? null) && count($post['item']) > 0;
			foreach (is_array($post['item'] ?? null) ? $post['item'] : array() as $item) {
				$itemsValid = is_array($item) && is_scalar($item['id'] ?? null) && (string) $item['id'] !== '' && $itemsValid;
			}
			if (!$itemsValid) { $this->db->trans_rollback(); $this->batch3AuditFailure('save', 'invalid_items'); return; }
		}
		if ($post['tingkat_approval'] == '1') {
			if ($get_req_payment['tipe'] == 'transportasi') {
				$writesOk = $this->db->update('tr_transport_req', ['status' => 1, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]) !== false && $writesOk;

				$writesOk = $this->db->update('tr_transport', ['req_payment' => 0], ['no_req' => $post['no_doc']]) !== false && $writesOk;
			}
			if ($get_req_payment['tipe'] == 'kasbon') {
				$writesOk = $this->db->update('tr_kasbon', ['status' => 1, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]) !== false && $writesOk;
			}
			if ($get_req_payment['tipe'] == 'expense') {
				$writesOk = $this->db->update('tr_expense', ['status' => 1, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]) !== false && $writesOk;

				$writesOk = $this->db->update('tr_expense_detail', ['req_payment' => 0], ['no_doc' => $post['no_doc']]) !== false && $writesOk;
			}
			if ($get_req_payment['tipe'] == 'periodik') {
				foreach ($post['item'] as $item) {
					$writesOk = $this->db->update('tr_pengajuan_rutin_detail', ['id_payment' => null, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc'], 'id' => $item['id']]) !== false && $writesOk;
				}
			}
		} else {
			if ($get_req_payment['tipe'] == 'transportasi') {
				$writesOk = $this->db->update('tr_transport_req', ['status' => 1, 'sts_reject_manage' => 1, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]) !== false && $writesOk;

				$writesOk = $this->db->update('tr_transport', ['req_payment' => 0], ['no_req' => $post['no_doc']]) !== false && $writesOk;
			}
			if ($get_req_payment['tipe'] == 'kasbon') {
				$writesOk = $this->db->update('tr_kasbon', ['status' => 1, 'sts_reject_manage' => 1, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]) !== false && $writesOk;
			}
			if ($get_req_payment['tipe'] == 'expense') {
				$writesOk = $this->db->update('tr_expense', ['status' => 1, 'sts_reject_manage' => 1, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]) !== false && $writesOk;

				$writesOk = $this->db->update('tr_expense_detail', ['req_payment' => 0], ['no_doc' => $post['no_doc']]) !== false && $writesOk;
			}
			if ($get_req_payment['tipe'] == 'periodik') {
				foreach ($post['item'] as $item) {
					$writesOk = $this->db->update('tr_pengajuan_rutin_detail', ['id_payment' => null, 'sts_reject' => 1, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc'], 'id' => $item['id']]) !== false && $writesOk;
				}
			}
		}

		// $this->db->update('request_payment', ['status' => '9'], ['no_doc' => $post['no_doc']]);
		if ($post['tipe'] == "periodik") {
			foreach ($post['item'] as $item) {
				$writesOk = $this->db->delete('request_payment', ['no_doc' => $post['no_doc'], 'ids' => $item['id']]) !== false && $writesOk;
			}
		} else {
			$writesOk = $this->db->delete('request_payment', ['no_doc' => $post['no_doc']]) !== false && $writesOk;
		}

		$valid = $writesOk && $this->db->trans_status() !== false && $this->db->trans_commit() !== false ? 1 : 0;
		if (!$valid) { $this->db->trans_rollback(); }
		$this->completeAudit('Menolak approval request payment', $valid, array('tipe' => $sourceType,
			'item_count' => $sourceType === 'periodik' ? count($post['item']) : 1,
			'outcome' => $valid ? 'rejected' : 'transaction_failure'));

		echo json_encode([
			'save' => $valid
		]);
	}

	public function approve_pengembalian_expense()
	{
		$id = $this->input->post('id');
		$this->beginAudit(__FUNCTION__, array('return_id' => $id), array('no_dokumen', 'journal_count', 'journal_outcome'));
		if (!is_scalar($id) || trim((string) $id) === '') { $this->batch3AuditFailure('status', 'invalid_input'); return; }
		if ($this->db->trans_begin() === false) { $this->batch3AuditFailure('status', 'transaction_begin_failed'); return; }
		$get_pengembalian = $this->db->get_where('tr_pengembalian_expense', ['id' => $id])->row();
		if (!$get_pengembalian || $this->auditReadStatus() !== 1) {
			$this->db->trans_rollback(); $this->batch3AuditFailure('status', 'return_unavailable'); return;
		}
		$writesOk = $this->db->update('tr_pengembalian_expense', ['status' => 1, 'app_by' => $this->auth->user_id(), 'app_date' => date('Y-m-d H:i:s')], ['id' => $id]) !== false;
		$tgl_jurnal = !empty($get_pengembalian->transfer_tanggal) ? $get_pengembalian->transfer_tanggal : date('Y-m-d');
		$journal = $this->_generate_jurnal_pengembalian_expense($get_pengembalian->no_doc, $tgl_jurnal);
		$valid = $writesOk && $journal['ok'] && $this->db->trans_status() !== false && $this->db->trans_commit() !== false ? 1 : 0;
		if (!$valid) { $this->db->trans_rollback(); }
		$this->completeAudit('Menyetujui pengembalian expense', $valid, array('no_dokumen' => $get_pengembalian->no_doc,
			'journal_count' => $valid ? $journal['count'] : 0, 'journal_outcome' => $journal['outcome'],
			'outcome' => $valid ? 'approved' : 'transaction_failure'));
		echo json_encode(['status' => $valid]);
	}

	/**
	 * Generate & simpan jurnal Expense Report (Pertanggungjawaban Kasbon) ke tabel tr_jurnal
	 * (staging jurnal, sts = '0' / belum diposting), BUKAN langsung ke jurnal transaksi (DBACC.jurnal).
	 * Baris jurnal dibuat identik dengan preview pada modul pengembalian expense
	 * (Expense::set_jurnal_expense):
	 *   - DEBIT  : tiap item realisasi expense (COA detail, nilai = expense)
	 *   - DEBIT  : bank pengembalian, sebesar selisih (jika LEBIH KASBON / kasbon > expense)
	 *   - KREDIT : akun kasbon / uang muka (1103-01-14) sebesar total kasbon
	 *   - KREDIT : hutang reimburse (9999-99-99) sebesar |selisih| (jika LEBIH EXPENSE)
	 * selisih = total_kasbon - total_expense.
	 *
	 * @param string $no_doc   No dokumen Expense Report (tr_expense.no_doc)
	 * @param string $tgl_doc  Tanggal jurnal (Y-m-d)
	 */
	private function _generate_jurnal_pengembalian_expense($no_doc, $tgl_doc)
	{
		if (empty($no_doc)) return array('ok' => false, 'count' => 0, 'outcome' => 'missing_document');
		$queriesOk = true;

		$tgl_jurnal = !empty($tgl_doc) ? date('Y-m-d', strtotime($tgl_doc)) : date('Y-m-d');

		$expense = $this->db->get_where('tr_expense', ['no_doc' => $no_doc])->row();
		$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
		if (empty($expense) || !$queriesOk) return array('ok' => false, 'count' => 0, 'outcome' => 'expense_unavailable');

		// Cegah double-posting: jika jurnal (tr_jurnal) utk dokumen ini sudah pernah dibuat, skip.
		$already = $this->db->get_where('tr_jurnal', [
			'no_transaksi'    => $no_doc,
			'jenis_transaksi' => 'Pengembalian Expense',
		])->num_rows();
		$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
		if (!$queriesOk) return array('ok' => false, 'count' => 0, 'outcome' => 'query_failure');
		if ($already > 0) return array('ok' => true, 'count' => 0, 'outcome' => 'existing_journal');

		$details = $this->db->get_where('tr_expense_detail', ['no_doc' => $no_doc])->result();
		$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;

		if (!$queriesOk || empty($details)) return array('ok' => false, 'count' => 0, 'outcome' => 'details_unavailable');

		$total_expense = 0;
		$total_kasbon  = 0;
		$arr_id_kasbon = [];
		foreach ($details as $d) {
			$total_expense += floatval($d->expense);
			$total_kasbon  += floatval($d->kasbon);
			if (!empty($d->id_kasbon)) $arr_id_kasbon[] = $d->id_kasbon;
		}
		$selisih = $total_kasbon - $total_expense;

		if ($total_kasbon <= 0 && $total_expense <= 0) return array('ok' => true, 'count' => 0, 'outcome' => 'zero_totals');

		// Resolve nama company dari db_consultant_new (mengikuti logika preview)
		$id_company = '';
		$nm_company = '';
		$first_kasbon_doc = '';
		foreach ($arr_id_kasbon as $kb) {
			if (!empty($kb)) {
				$first_kasbon_doc = $kb;
				break;
			}
		}
		try {
			if (!empty($first_kasbon_doc)) {
				$get_kb = $this->db->get_where('tr_kasbon', ['no_doc' => $first_kasbon_doc])->row();
				$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
				if (!empty($get_kb) && !empty($get_kb->project)) {
					$this->consultant->select('a.id, a.nm_company');
					$this->consultant->from('kons_tr_company a');
					$this->consultant->join('kons_tr_penawaran b', 'b.company = a.id', 'left');
					$this->consultant->where('b.id_quotation', $get_kb->project);
					$get_comp = $this->consultant->get()->row();
					if (!empty($get_comp)) {
						$id_company = $get_comp->id;
						$nm_company = $get_comp->nm_company;
					}
				}
			}
			if (empty($nm_company)) {
				$get_first_comp = $this->consultant->get('kons_tr_company')->row();
				if (!empty($get_first_comp)) {
					$id_company = $get_first_comp->id;
					$nm_company = $get_first_comp->nm_company;
				}
			}
		} catch (Exception $e) {
			$id_company = '';
			$nm_company = '';
		}

		// Helper resolve nama COA
		$get_coa_name = function ($coa) use (&$queriesOk) {
			$row = $this->db->query("SELECT nama FROM " . DBACC . ".coa_master WHERE no_perkiraan = ?", [$coa])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			return !empty($row) ? $row->nama : '';
		};

		// Nomor jurnal staging tr_jurnal (format: NNNNN-AJV-{bulan romawi}-{YY}),
		// mengikuti konvensi modul lain yang menulis ke tr_jurnal.
		$romans = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
		$month_roman = isset($romans[(int)date('n', strtotime($tgl_jurnal))]) ? $romans[(int)date('n', strtotime($tgl_jurnal))] : '';
		$year_short  = date('y', strtotime($tgl_jurnal));
		$suffix      = '-AJV-' . $month_roman . '-' . $year_short;
		$query_last  = $this->db->query("SELECT no_jurnal FROM tr_jurnal WHERE no_jurnal LIKE ? ORDER BY id DESC LIMIT 1", ['%' . $suffix]);
		$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
		$next_seq    = 1;
		if ($query_last->num_rows() > 0) {
			$next_seq = (int) substr($query_last->row()->no_jurnal, 0, 5) + 1;
		}
		$no_jurnal = str_pad($next_seq, 5, '0', STR_PAD_LEFT) . $suffix;

		$rows = [];

		// 1. DEBIT: tiap item realisasi expense
		foreach ($details as $d) {
			$exp_num = floatval($d->expense);
			if ($exp_num <= 0) continue;
			$coa_code = !empty($d->coa) ? $d->coa : '1304-01-01';
			$desk = !empty($d->deskripsi) ? $d->deskripsi : 'Pengeluaran Expense';
			if (!empty($d->id_kasbon)) {
				$desk = 'Pengeluaran Kasbon ' . $d->id_kasbon . ' - ' . $desk;
			}
			$rows[] = ['coa' => $coa_code, 'nm_coa' => $get_coa_name($coa_code), 'keterangan' => $desk, 'debit' => $exp_num, 'kredit' => 0];
		}

		// Fallback DEBIT jika tidak ada baris expense terisi tapi total_expense > 0
		if (empty($rows) && $total_expense > 0) {
			$rows[] = ['coa' => '1304-01-01', 'nm_coa' => $get_coa_name('1304-01-01'), 'keterangan' => 'Realisasi Pengeluaran Expense ' . $no_doc, 'debit' => $total_expense, 'kredit' => 0];
		}

		// DEBIT bank pengembalian bila LEBIH KASBON (selisih > 0)
		if ($selisih > 0) {
			$coa_bank = '1101-02-01';
			$bank_pengembalian_id = isset($expense->id_bank_pengembalian) ? trim($expense->id_bank_pengembalian) : '';
			if (!empty($bank_pengembalian_id)) {
				$gb = $this->db->select('coa_bank')->get_where('ms_bank', ['id' => $bank_pengembalian_id])->row();
				$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
				if (!empty($gb) && !empty($gb->coa_bank)) $coa_bank = $gb->coa_bank;
			}
			$rows[] = ['coa' => $coa_bank, 'nm_coa' => $get_coa_name($coa_bank), 'keterangan' => 'Pengembalian Kelebihan Kasbon ' . $no_doc, 'debit' => $selisih, 'kredit' => 0];
		}

		// 2. KREDIT: akun kasbon / uang muka
		if ($total_kasbon > 0) {
			$deskripsi_kasbon = 'Pertanggungjawaban Kasbon' . (!empty($arr_id_kasbon) ? ' (' . implode(', ', array_unique(array_filter($arr_id_kasbon))) . ')' : '');
			$rows[] = ['coa' => '1103-01-14', 'nm_coa' => $get_coa_name('1103-01-14'), 'keterangan' => $deskripsi_kasbon, 'debit' => 0, 'kredit' => $total_kasbon];
		}

		// 3. KREDIT: hutang reimburse bila LEBIH EXPENSE (selisih < 0)
		if ($selisih < 0) {
			$rows[] = ['coa' => '9999-99-99', 'nm_coa' => $get_coa_name('9999-99-99'), 'keterangan' => 'Lebih Expense Reimburse ' . $no_doc, 'debit' => 0, 'kredit' => abs($selisih)];
		}

		if (!$queriesOk) return array('ok' => false, 'count' => 0, 'outcome' => 'query_failure');
		$writesOk = true;
		$created_by = $this->auth->user_id();
		$created_date = date('Y-m-d H:i:s');
		foreach ($rows as $r) {
			$writesOk = $this->db->insert('tr_jurnal', [
				'no_jurnal'       => $no_jurnal,
				'tgl_jurnal'      => $tgl_jurnal,
				'coa'             => $r['coa'],
				'id_company'      => $id_company,
				'nm_company'      => $nm_company,
				'nm_coa'          => $r['nm_coa'],
				'debit'           => $r['debit'],
				'kredit'          => $r['kredit'],
				'keterangan'      => $r['keterangan'],
				'sts'             => '0', // belum diposting ke jurnal transaksi
				'no_transaksi'    => $no_doc,
				'jenis_transaksi' => 'Pengembalian Expense',
				'created_by'      => $created_by,
				'created_date'    => $created_date,
			]) !== false && $writesOk;
		}
		return array('ok' => $writesOk, 'count' => count($rows), 'outcome' => $writesOk ? 'generated' : 'write_failure');
	}



	public function reject_pengembalian_expense()
	{
		$id = $this->input->post('id');

		$this->beginAudit(__FUNCTION__, array('return_id' => $id), array('no_dokumen'));
		if (!is_scalar($id) || trim((string) $id) === '') { $this->batch3AuditFailure('status', 'invalid_input'); return; }
		if ($this->db->trans_begin() === false) { $this->batch3AuditFailure('status', 'transaction_begin_failed'); return; }
		$source = $this->db->get_where('tr_pengembalian_expense', array('id' => $id))->row();
		if (!$source || $this->auditReadStatus() !== 1) {
			$this->db->trans_rollback(); $this->batch3AuditFailure('status', 'return_unavailable'); return;
		}

		$writesOk = $this->db->update('tr_pengembalian_expense', ['status' => 2, 'reject_by' => $this->auth->user_id(), 'reject_date' => date('Y-m-d H:i:s')], ['id' => $id]) !== false;

		$valid = $writesOk && $this->db->trans_status() !== false && $this->db->trans_commit() !== false ? 1 : 0;
		if (!$valid) { $this->db->trans_rollback(); }
		$this->completeAudit('Menolak pengembalian expense', $valid, array('no_dokumen' => $source->no_doc,
			'outcome' => $valid ? 'rejected' : 'transaction_failure'));

		echo json_encode([
			'status' => $valid
		]);
	}

	public function search_payment_list()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array('date_from' => $this->input->post('tgl_from'), 'date_to' => $this->input->post('tgl_to'),
			'bank_filter_present' => !empty($this->input->post('bank'))), array('row_count'));
		$tgl_from = $this->input->post('tgl_from');
		$tgl_to = $this->input->post('tgl_to');
		$bank = $this->input->post('bank');

		$auditSummary = array();
		$this->Request_payment_model->search_payment_list($tgl_from, $tgl_to, $bank, $auditSummary);
		$auditQueriesOk = !empty($auditSummary['queries_ok']) && $this->auditReadStatus() === 1;
		$this->completeAudit('Mencari daftar pembayaran', $auditQueriesOk ? 1 : 0, array('row_count' => $auditSummary['row_count'] ?? 0));
	}

	public function search_req_payment()
	{
		$auditQueriesOk = true;
		$this->beginAudit(__FUNCTION__, array('date_from' => $this->input->post('from_date'), 'date_to' => $this->input->post('to_date'),
			'vendor_filter_present' => !empty($this->input->post('vendor')), 'tab' => $this->input->post('actived_tab')), array('row_count'));
		$ENABLE_ADD     = has_permission('Request_Payment.Add');
		$ENABLE_MANAGE  = has_permission('Request_Payment.Manage');
		$ENABLE_DELETE  = has_permission('Request_Payment.Delete');
		$ENABLE_VIEW    = has_permission('Request_Payment.View');

		$from_date = $this->input->post('from_date');
		$to_date = $this->input->post('to_date');
		$vendor = $this->input->post('vendor');
		$actived_tab = $this->input->post('actived_tab');

		$nm_vendor = '';
		if (is_scalar($vendor) && (string) $vendor !== '') {
			$get_nm_vendor = $this->db->get_where('new_supplier', ['kode_supplier' => $vendor])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			$nm_vendor = !empty($get_nm_vendor) ? $get_nm_vendor->nama : '';
			if (empty($get_nm_vendor)) { $auditQueriesOk = false; }
		}

		$data = $this->Request_payment_model->GetListDataRequest($actived_tab, $from_date, $to_date);
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		$list_curr = $this->db->get('mata_uang')->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		$this->db->select('a.*');
		$this->db->from(DBACC . '.coa_master a');
		$this->db->where('a.no_perkiraan LIKE', '%1101%');
		$list_coa = $this->db->get()->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$hasil = '';

		$numb = 1;
		foreach ($data as $record) {

			$sts = '<div class="badge bg-blue">Open</div>';
			if ($record->sts_reject == '1') {
				$sts = '<div class="badge bg-red">Rejected by Checker</div>';
			}
			if ($record->sts_reject_manage == '1') {
				$sts = '<div class="badge bg-red">Rejected by Management</div>';
			}

			$reject_reason = '';
			if ($record->sts_reject == '1' || $record->sts_reject_manage == '1') {
				$reject_reason = $record->reject_reason;
			}

			$no_invoice = (isset($list_no_invoice[$record->no_doc])) ? $list_no_invoice[$record->no_doc] : '';

			$tipe = $record->tipe;

			$currency = '';
			if ($record->tipe == 'expense') {
				$get_expense = $this->db->get_where('tr_expense', ['no_doc' => $record->no_doc])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if ($get_expense['exp_inv_po'] == '1') {
					$tipe = 'Pembayaran PO';

					$get_inv = $this->db->get_where('tr_invoice_po', ['id' => $record->no_doc])->row_array();
					$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
					$currency = $get_inv['curr'];
				}
			}

			$nm_supplier = '';

			$get_ros = $this->db->select('a.nm_supplier')->get_where('tr_ros a', ['a.id' => $record->no_doc])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!empty($get_ros)) {
				$nm_supplier = $get_ros->nm_supplier;
			}

			$get_invoice = $this->db->select('a.no_po')
				->from('tr_invoice_po a')
				->where('a.id', $record->no_doc)
				->get()
				->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if ($nm_supplier == '' && !empty($get_invoice)) {
				$nm_supplier = [];
				$no_po = str_replace(', ', ',', $get_invoice->no_po);

				if (strpos($no_po, 'TR') !== false) {
					$get_supplier = $this->db->query("
						SELECT
							c.nama as nm_supplier
						FROM
							tr_incoming_check a 
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY c.nama
						
						UNION ALL

						SELECT
							c.nama as nm_supplier
						FROM
							warehouse_adjustment a
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY c.nama
					")->result();
					$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				} else {
					$get_supplier = $this->db->query("
						SELECT
							b.nama as nm_supplier
						FROM
							tr_purchase_order a
							LEFT JOIN new_supplier b ON b.kode_supplier = a.id_suplier
						WHERE
							a.no_surat IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY b.nama
					")->result();
					$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				}
				$nm_supplier = implode(',', $nm_supplier);
			}

			if ($actived_tab == 'pembayaran_po') {
				if ($tipe == 'Pembayaran PO') {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else if ($actived_tab == 'expense') {
				if (strpos($record->no_doc, 'ER-') !== false) {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else {
				$valid = 1;
			}

			if ($vendor !== '') {
				if ($nm_supplier !== $nm_vendor) {
					$valid = 0;
				} else {
					$valid = 1;
				}
			}

			if ($valid == 1) {
				$hasil .= '<tr>';
				$hasil .= '<td class="exclass">';
				if ($ENABLE_MANAGE) {
					$hasil .= '<input type="hidden" name="no_doc_' . $numb . '" id="no_doc_' . $numb . '" value="' . $record->no_doc . '">';
					$hasil .= '<input type="hidden" name="nama_' . $numb . '" id="nama_' . $numb . '" value="' . $record->nama . '">';
					$hasil .= '<input type="hidden" name="tgl_doc_' . $numb . '" id="tgl_doc_' . $numb . '" value="' . $record->tgl_doc . '">';
					$hasil .= '<input type="hidden" name="keperluan_' . $numb . '" id="keperluan_' . $numb . '" value="' . $record->keperluan . '">';
					$hasil .= '<input type="hidden" name="tipe_' . $numb . '" id="tipe_' . $numb . '" value="' . $record->tipe . '">';
					$hasil .= '<input type="hidden" name="jumlah_' . $numb . '" id="jumlah_' . $numb . '" value="' . $record->jumlah . '">';
					$hasil .= '<input type="hidden" name="bank_id_' . $numb . '" id="bank_id_' . $numb . '" value="' . $record->bank_id . '">';
					$hasil .= '<input type="hidden" name="accnumber_' . $numb . '" id="accnumber_' . $numb . '" value="' . $record->accnumber . '">';
					$hasil .= '<input type="hidden" name="accname_' . $numb . '" id="accname_' . $numb . '" value="' . $record->accname . '">';
					$hasil .= '<input type="hidden" name="ids_' . $numb . '" id="ids_' . $numb . '" value="' . $record->ids . '">';
					$hasil .= '<input type="checkbox" name="status[]" id="status_' . $numb . '" value="' . $numb . '" class="dtlloop" onclick="cektotal()">';
				}
				if ($record->tipe == 'kasbon') {
					$hasil .= '<a href="' . base_url("expense/kasbon_view/" . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'transportasi') {
					$hasil .= '<a href="' . base_url('expense/transport_req_view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'expense') {
					$get_expense = $this->db->get_where('tr_expense', ['id' => $record->ids])->row_array();
					$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
					if ($get_expense['exp_pib'] == '1') {
						$hasil .= '<a href="' . base_url('ros/view/' . $record->no_doc) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					} else if ($get_expense['exp_inv_po'] == '1') {
						$hasil .= '';
					} else {
						$hasil .= '<a href="' . base_url('expense/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					}
				}
				if ($record->tipe == 'nonpo') {
					$hasil .= '<a href="' . base_url('purchase_order/non_po/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'periodiks') {
					$hasil .= '<a href="' . base_url('pembayaran_rutin/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				$hasil .= '</td>';
				$hasil .= '<td class="">' . $numb . '</td>';
				if ($actived_tab == 'pembayaran_po') {
					$hasil .= '<td>' . $no_invoice . '</td>';
				} else {
					$hasil .= '<td>' . $record->no_doc . '</td>';
				}
				$hasil .= '<td>' . $nm_supplier . '</td>';
				$hasil .= '<td>' . $record->tgl_doc . '</td>';
				$hasil .= '<td>' . $record->keperluan . '</td>';
				$hasil .= '<td>';
				$hasil .= '<select name="currency_' . $numb . '" id="" class="form-control form-control-sm select2">';
				$hasil .= '<option value="">- Currency -</option>';
				foreach ($list_curr as $item_curr) {
					$hasil .= '<option value="' . $item_curr->kode . '">' . $item_curr->kode . '</option>';
				}
				$hasil .= '</select>';
				$hasil .= '</td>';
				$hasil .= '<td>' . number_format($record->jumlah) . '</td>';
				$hasil .= '<td>' . $sts . '</td>';
				$hasil .= '<td>';
				$hasil .= '
				<table class="w-100" border="0" style="border: 0 !important;">
					<tr>
						<td>Nilai Pengajuan</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right nilai_pengajuan_' . $numb . '" value="' . number_format($record->jumlah) . '" readonly>
						</td>
					</tr>
					<tr>
						<td>
							<select name="tipe_pph_' . $numb . '" id="" class="form-control form-control-sm select_pph_' . $numb . '">
								<option value="">- Select PPh -</option>
								<option value="1">PPh 21</option>
							</select>
						</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="nilai_pph_' . $numb . '" id="" class="form-control form-control-sm text-right divide nilai_pph_' . $numb . '">
						</td>
					</tr>
					<tr>
						<td>Admin Charge</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="admin_charge_' . $numb . '" id="" class="form-control form-control-sm text-right admin_charge_' . $numb . ' divide" onchange="hitung_net_payment(' . $numb . ')">
						</td>
					</tr>
					<tr>
						<td>Net Payment</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right net_payment_' . $numb . '" onchange="hitung_net_payment(' . $numb . ')" readonly>
						</td>
					</tr>
				
					<tr>
						<td>Bank Pengirim</td>
						<td>:</td>
						<td>
							<select name="bank_' . $numb . '" id="" class="form-control form-control-sm select2">
								<option value="">- Bank -</option>
							';

				foreach ($list_coa as $item_coa) {
					$hasil .= '<option value="' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '">' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '</option>';
				}

				$hasil .= '
							</select>
						</td>
					</tr>
					<tr>
						<td>Tanggal Rencana Pembayaran</td>
						<td>:</td>
						<td>
							<input type="text" class="form-control tanggal" id="tanggal_' . $numb . '" name="tanggal_' . $numb . '" value="" placeholder="Tanggal">
						</td>
					</tr>
					<tr>
						<td>Upload Dokumen</td>
						<td>:</td>
						<td>
							<input type="file" name="upload_doc_' . $numb . '" id="" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx">
						</td>
					</tr>
				</table>
				';
				$hasil .= '</td>';
				$hasil .= '</tr>';

				$numb++;
			}
		}

		echo json_encode([
			'hasil' => $hasil
		]);
		$this->completeAudit('Membaca search_req_payment', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => $numb - 1));
	}

	public function change_tab()
	{
		$auditQueriesOk = true;
		$tab = $this->input->post('tab');
		$this->beginAudit(__FUNCTION__, array('tab' => is_scalar($tab) ? (string) $tab : ''), array('row_count'));
		$ENABLE_ADD     = has_permission('Request_Payment.Add');
		$ENABLE_MANAGE  = has_permission('Request_Payment.Manage');
		$ENABLE_DELETE  = has_permission('Request_Payment.Delete');
		$ENABLE_VIEW    = has_permission('Request_Payment.View');

		$data = $this->Request_payment_model->GetListDataRequest($tab);
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		$list_curr = $this->db->get_where('mata_uang', ['deleted' => null])->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		$list_coa = $this->db->get_where(DBACC . '.coa_master', ['kode_bank <>' => null])->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$numb = 1;

		$hasil = '';
		foreach ($data as $record) {

			$sts = '<div class="badge bg-blue">Open</div>';
			if ($record->sts_reject == '1') {
				$sts = '<div class="badge bg-red">Rejected by Checker</div>';
			}
			if ($record->sts_reject_manage == '1') {
				$sts = '<div class="badge bg-red">Rejected by Management</div>';
			}

			$reject_reason = '';
			if ($record->sts_reject == '1' || $record->sts_reject_manage == '1') {
				$reject_reason = $record->reject_reason;
			}

			$no_invoice = (isset($list_no_invoice[$record->no_doc])) ? $list_no_invoice[$record->no_doc] : '';

			$tipe = $record->tipe;

			$currency = '';
			if ($record->tipe == 'expense') {
				$get_expense = $this->db->get_where('tr_expense', ['no_doc' => $record->no_doc])->row_array();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!empty($get_expense) && $get_expense['exp_inv_po'] == '1') {
					$tipe = 'Pembayaran PO';

					$get_inv = $this->db->get_where('tr_invoice_po', ['id' => $record->no_doc])->row_array();
					$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
					$currency = !empty($get_inv) ? $get_inv['curr'] : '';
				}
			}

			$nm_supplier = '';

			$get_ros = $this->db->select('a.nm_supplier')->get_where('tr_ros a', ['a.id' => $record->no_doc])->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!empty($get_ros)) {
				$nm_supplier = $get_ros->nm_supplier;
			}

			$get_invoice = $this->db->select('a.no_po')
				->from('tr_invoice_po a')
				->where('a.id', $record->no_doc)
				->get()
				->row();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if ($nm_supplier == '' && !empty($get_invoice)) {
				$nm_supplier = [];
				$no_po = str_replace(', ', ',', $get_invoice->no_po);

				if (strpos($no_po, 'TR') !== false) {
					$get_supplier = $this->db->query("
						SELECT
							c.nama as nm_supplier
						FROM
							tr_incoming_check a 
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY c.nama
						
						UNION ALL

						SELECT
							c.nama as nm_supplier
						FROM
							warehouse_adjustment a
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY c.nama
					")->result();
					$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				} else {
					$get_supplier = $this->db->query("
						SELECT
							b.nama as nm_supplier
						FROM
							tr_purchase_order a
							LEFT JOIN new_supplier b ON b.kode_supplier = a.id_suplier
						WHERE
							a.no_surat IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY b.nama
					")->result();
					$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				}
				$nm_supplier = implode(',', $nm_supplier);
			}

			if ($tab == 'pembayaran_po') {
				if ($tipe == 'Pembayaran PO') {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else if ($tab == 'expense') {
				if (strpos($record->no_doc, 'ER-') !== false || strpos($record->no_doc, 'ROS') !== false) {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else {
				$valid = 1;
			}

			if ($valid == 1) {
				$hasil .= '<tr>';
				$hasil .= '<td class="exclass">';
				if ($ENABLE_MANAGE) {
					$hasil .= '<input type="hidden" name="no_doc_' . $numb . '" id="no_doc_' . $numb . '" value="' . $record->no_doc . '">';
					$hasil .= '<input type="hidden" name="nama_' . $numb . '" id="nama_' . $numb . '" value="' . $record->nama . '">';
					$hasil .= '<input type="hidden" name="tgl_doc_' . $numb . '" id="tgl_doc_' . $numb . '" value="' . $record->tgl_doc . '">';
					$hasil .= '<input type="hidden" name="keperluan_' . $numb . '" id="keperluan_' . $numb . '" value="' . $record->keperluan . '">';
					$hasil .= '<input type="hidden" name="tipe_' . $numb . '" id="tipe_' . $numb . '" value="' . $record->tipe . '">';
					$hasil .= '<input type="hidden" name="jumlah_' . $numb . '" id="jumlah_' . $numb . '" value="' . (($record->tipe == 'expense' and $record->kurang_bayar > 0) ? $record->kurang_bayar : $record->jumlah) . '">';
					$hasil .= '<input type="hidden" name="bank_id_' . $numb . '" id="bank_id_' . $numb . '" value="' . $record->bank_id . '">';
					$hasil .= '<input type="hidden" name="accnumber_' . $numb . '" id="accnumber_' . $numb . '" value="' . $record->accnumber . '">';
					$hasil .= '<input type="hidden" name="accname_' . $numb . '" id="accname_' . $numb . '" value="' . $record->accname . '">';
					$hasil .= '<input type="hidden" name="ids_' . $numb . '" id="ids_' . $numb . '" value="' . $record->ids . '">';
					$hasil .= '<input type="checkbox" name="status[]" id="status_' . $numb . '" value="' . $numb . '" class="dtlloop" onclick="cektotal()">';
				}
				if ($record->tipe == 'kasbon') {
					$hasil .= '<a href="' . base_url("expense/kasbon_view/" . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'transportasi') {
					$hasil .= '<a href="' . base_url('expense/transport_req_view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'expense') {
					$get_expense = $this->db->get_where('tr_expense', ['id' => $record->ids])->row_array();
					$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
					if (!empty($get_expense) && $get_expense['exp_pib'] == '1') {
						$hasil .= '<a href="' . base_url('ros/view/' . $record->no_doc) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					} else if (!empty($get_expense) && $get_expense['exp_inv_po'] == '1') {
						$hasil .= '';
					} else {
						$hasil .= '<a href="' . base_url('expense/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					}
				}
				if ($record->tipe == 'nonpo') {
					$hasil .= '<a href="' . base_url('purchase_order/non_po/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'periodiks') {
					$hasil .= '<a href="' . base_url('pembayaran_rutin/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}

				$curr = '';
				$get_curr = $this->db->get_where('tr_invoice_po', ['id' => $record->no_doc])->row();
				$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
				if (!empty($get_curr)) {
					$curr = $get_curr->curr;
				}

				$hasil .= '</td>';
				$hasil .= '<td class="">' . $numb . '</td>';
				if ($tab == 'pembayaran_po') {
					$hasil .= '<td>' . $no_invoice . '</td>';
				} else {
					$hasil .= '<td>' . $record->no_doc . '</td>';
				}
				$hasil .= '<td>' . $nm_supplier . '</td>';
				$hasil .= '<td>' . $record->tgl_doc . '</td>';
				$hasil .= '<td>' . $record->keperluan . '</td>';
				$hasil .= '<td>';
				$hasil .= '<select name="currency_' . $numb . '" id="" class="form-control form-control-sm select2">';
				$hasil .= '<option value="IDR"> IDR </option>';
				foreach ($list_curr as $item_curr) {
					$selected = '';
					if ($item_curr->kode == $curr) {
						$selected = 'selected';
					}
					$hasil .= '<option value="' . $item_curr->kode . '" ' . $selected . '>' . $item_curr->kode . '</option>';
				}
				$hasil .= '</select>';
				$hasil .= '</td>';
				$hasil .= '<td>' . (($record->tipe == 'expense' and $record->kurang_bayar > 0) ? number_format($record->kurang_bayar) : number_format($record->jumlah))  . '</td>';
				$hasil .= '<td>' . $sts . '</td>';
				$hasil .= '<td>';
				$hasil .= '
				<table class="w-100" border="0" style="border: 0px !important;">
					<tr>
						<td>Nilai Pengajuan</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right nilai_pengajuan_' . $numb . '" value="' . (($record->tipe == 'expense' and $record->kurang_bayar > 0) ? number_format($record->kurang_bayar) : number_format($record->jumlah)) . '" readonly>
						</td>
					</tr>
					<tr>
						<td>
							<select name="tipe_pph_' . $numb . '" id="" class="form-control form-control-sm select_pph_' . $numb . '">
								<option value="">- Select PPh -</option>
								<option value="1">PPh 21</option>
							</select>
						</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="nilai_pph_' . $numb . '" id="" class="form-control form-control-sm text-right divide nilai_pph_' . $numb . '">
						</td>
					</tr>
					<tr>
						<td>Admin Charge</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="admin_charge_' . $numb . '" id="" class="form-control form-control-sm text-right admin_charge_' . $numb . ' divide" onchange="hitung_net_payment(' . $numb . ')">
						</td>
					</tr>
					<tr>
						<td>Net Payment</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right net_payment_' . $numb . '" onchange="hitung_net_payment(' . $numb . ')" readonly>
						</td>
					</tr>
				
					<tr>
						<td>Bank Pengirim</td>
						<td>:</td>
						<td>
							<select name="bank_' . $numb . '" id="" class="form-control form-control-sm select2">
								<option value="">- Bank -</option>
							';

				foreach ($list_coa as $item_coa) {
					$hasil .= '<option value="' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '">' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '</option>';
				}

				$hasil .= '
							</select>
						</td>
					</tr>
					<tr>
						<td>Tanggal Rencana Pembayaran</td>
						<td>:</td>
						<td>
							<input type="text" class="form-control tanggal" id="tanggal_' . $numb . '" name="tanggal_' . $numb . '" value="" placeholder="Tanggal">
						</td>
					</tr>
					<tr>
						<td>Upload Dokumen</td>
						<td>:</td>
						<td>
							<input type="file" name="upload_doc_' . $numb . '" id="" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx">
						</td>
					</tr>
				</table>
				';
				$hasil .= '</td>';
				$hasil .= '</tr>';

				$numb++;
			}
		}

		echo $hasil;
		$this->completeAudit('Membaca change_tab', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => $numb - 1));
	}

	public function excel_payment_list()
	{
		$tgl_from = $this->input->get('tgl_from') !== null ? $this->input->get('tgl_from') : $this->uri->segment(3);
		$tgl_to   = $this->input->get('tgl_to') !== null ? $this->input->get('tgl_to') : $this->uri->segment(4);
		$tipe     = $this->input->get('tipe') !== null ? $this->input->get('tipe') : '';
		$status   = $this->input->get('status') !== null ? $this->input->get('status') : '';

		$this->beginAudit(__FUNCTION__, array(
			'tgl_from' => is_scalar($tgl_from) ? (string) $tgl_from : '',
			'tgl_to'   => is_scalar($tgl_to) ? (string) $tgl_to : '',
			'tipe'     => is_scalar($tipe) ? (string) $tipe : '',
			'status'   => is_scalar($status) ? (string) $status : '',
		), array('row_count'));
		$auditSummary = array('queries_ok' => true, 'row_count' => 0);
		$this->Request_payment_model->excel_payment_list($tgl_from, $tgl_to, $tipe, $status, $auditSummary);
		$statusOk = (!isset($auditSummary['queries_ok']) || $auditSummary['queries_ok']) && $this->auditReadStatus() === 1;
		$this->completeAudit('Mengekspor excel_payment_list', $statusOk ? 1 : 0, array('row_count' => (int) ($auditSummary['row_count'] ?? 0)));
	}

	public function view_receive_invoice()
	{
		$id_invoice = $this->input->post('id_invoice');
		$this->beginAudit(__FUNCTION__, array('invoice_id' => is_scalar($id_invoice) ? $id_invoice : null), array('row_count', 'group_top'));
		if (!is_scalar($id_invoice) || trim((string) $id_invoice) === '') {
			$this->completeAudit('Membaca view_receive_invoice gagal', 0, array('reason' => 'invalid_input', 'row_count' => 0));
			return;
		}

		$get_invoice = $this->db->get_where('tr_invoice_po', ['id' => $id_invoice])->row_array();
		$auditQueriesOk = $this->auditReadStatus() === 1;
		if (!$auditQueriesOk || empty($get_invoice)) {
			$this->completeAudit('Membaca view_receive_invoice gagal', 0, array('reason' => !$auditQueriesOk ? 'query_failure' : 'invoice_not_found', 'row_count' => 0));
			return;
		}
		if ($get_invoice['id_top'] !== null) {
			$get_top_invoice = $this->db->get_where('tr_top_po', ['id' => $get_invoice['id_top']])->row_array();
			$auditQueriesOk = $this->auditReadStatus() === 1 && $auditQueriesOk;
			if (!$auditQueriesOk || empty($get_top_invoice)) {
				$this->completeAudit('Membaca view_receive_invoice gagal', 0, array('reason' => !$auditQueriesOk ? 'query_failure' : 'top_not_found', 'row_count' => 0));
				return;
			}

			$this->template->set('data_invoice', $get_invoice);
			$this->template->set('nilai_ppn', $get_invoice['nilai_ppn']);
			$this->template->set('nilai_disc', $get_invoice['nilai_disc']);
			$this->template->set('nilai_top', $get_top_invoice['nilai']);
			if ($get_top_invoice['group_top'] == '76') {
				$this->template->render('view');
			}
			if ($get_top_invoice['group_top'] == '77') {
				$this->template->render('view_pro');
			}
			if ($get_top_invoice['group_top'] == '78') {
				$this->template->render('view_ret');
			}
			$this->completeAudit('Membaca view_receive_invoice', $auditQueriesOk ? $this->auditReadStatus() : 0, array(
				'row_count' => 1,
				'group_top' => (string) ($get_top_invoice['group_top'] ?? ''),
			));
		} else {
			$id_po = str_replace(', ', ',', $get_invoice['no_po']);
			$no_incoming = explode(',', $id_po);

			$this->template->set('data_invoice', $get_invoice);
			$this->template->set('no_incoming', $no_incoming);
			$this->template->render('view_inc');
			$this->completeAudit('Membaca view_receive_invoice', $auditQueriesOk ? $this->auditReadStatus() : 0, array('row_count' => 1));
		}
	}

	public function save_approval_checker_consultant()
	{
		$post = $this->input->post();
		$id = isset($post['id']) && is_scalar($post['id']) ? trim((string) $post['id']) : '';
		$this->beginAudit(__FUNCTION__, array('document_id' => $id), array('tipe', 'target_doc'));
		if ($id === '') {
			return $this->auditApprovalFailure('save', 'invalid_input');
		}

		if ($this->db->trans_begin() === false) {
			return $this->auditApprovalFailure('save', 'trans_begin_failure');
		}

		$writeOk = (bool) $this->db->update('request_payment', [
			'app_checker' => 1,
			'app_checker_by' => $this->auth->user_id(),
			'app_checker_date' => date('Y-m-d H:i:s')
		], [
			'no_doc' => $id,
			'app_checker' => null
		]);
		$queryOk = $this->auditReadStatus() === 1;

		$check_kasbon = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', array('id' => $id))->num_rows();
		$queryOk = $this->auditReadStatus() === 1 && $queryOk;

		if ($check_kasbon > 0) {
			$tipe = 'kasbon';
		} else {
			$tipe = 'expense';
		}

		$targetDoc = '';
		if ($tipe == "expense") {
			$idExpense = isset($post['id_expense']) && is_scalar($post['id_expense']) ? trim((string) $post['id_expense']) : '';
			if ($idExpense === '') {
				$this->db->trans_rollback();
				return $this->auditApprovalFailure('save', 'invalid_input');
			}
			$targetDoc = $idExpense;
			$writeOk = (bool) $this->db->update('tr_expense', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $id]) && $writeOk;
			$writeOk = (bool) $this->db->update('tr_expense_detail', ['req_payment' => 1], ['id' => $id]) && $writeOk;

			$writeOk = (bool) $this->db->update('request_payment', [
				'app_checker' => 1,
				'app_checker_by' => $this->auth->user_id(),
				'app_checker_date' => date('Y-m-d H:i:s')
			], [
				'no_doc' => $idExpense
			]) && $writeOk;
		}
		if ($tipe == "kasbon") {
			$idKasbon = isset($post['id_kasbon']) && is_scalar($post['id_kasbon']) ? trim((string) $post['id_kasbon']) : '';
			if ($idKasbon === '') {
				$this->db->trans_rollback();
				return $this->auditApprovalFailure('save', 'invalid_input');
			}
			$targetDoc = $idKasbon;
			$get_kasbon = $this->db->get_where('tr_kasbon', array('no_doc' => $idKasbon))->row();
			$queryOk = $this->auditReadStatus() === 1 && $queryOk;
			if (empty($get_kasbon)) {
				$this->db->trans_rollback();
				return $this->auditApprovalFailure('save', !$queryOk ? 'query_failure' : 'source_not_found');
			}

			$writeOk = (bool) $this->db->update(DBCNL . '.kons_tr_kasbon_project_header a', array('sts_reject' => null, 'sts_reject_manage' => null, 'reject_reason' => null), array('id' => $id)) && $writeOk;

			$writeOk = (bool) $this->db->update('request_payment', [
				'app_checker' => 1,
				'app_checker_by' => $this->auth->user_id(),
				'app_checker_date' => date('Y-m-d H:i:s')
			], [
				'no_doc' => $idKasbon
			]) && $writeOk;

			$writeOk = (bool) $this->db->update('tr_kasbon', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $idKasbon]) && $writeOk;
		}

		if (!$queryOk || !$writeOk || $this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			return $this->auditApprovalFailure('save', !$queryOk ? 'query_failure' : (!$writeOk ? 'update_failure' : 'transaction_failure'));
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			return $this->auditApprovalFailure('save', 'trans_commit_failure');
		}
		$this->completeAudit('Menyimpan approval checker consultant', 1, array(
			'outcome' => 'approved',
			'tipe' => $tipe,
			'target_doc' => $targetDoc,
		));
		echo json_encode(array('save' => true));
	}

	public function save_approval_consultant()
	{
		$rawId = $this->input->post('id');
		$id = is_scalar($rawId) ? trim((string) $rawId) : '';
		$this->beginAudit(__FUNCTION__, array('document_id' => $id), array('payment_id', 'tipe', 'amount'));
		if ($id === '') {
			return $this->auditApprovalFailure('save', 'invalid_input');
		}

		$queryOk = true;
		$header = $this->db->get_where('request_payment', ['no_doc' => $id])->row_array();
		$queryOk = $this->auditReadStatus() === 1 && $queryOk;
		if (!$queryOk || empty($header)) {
			return $this->auditApprovalFailure('save', !$queryOk ? 'query_failure' : 'header_not_found');
		}

		$no_coa_bank = explode(' - ', (string) ($header['bank_name'] ?? ''));
		$no_coa_bank = $no_coa_bank[0];

		$kode_bank = '';
		$get_kode_bank = $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $no_coa_bank])->row();
		$queryOk = $this->auditReadStatus() === 1 && $queryOk;
		if (!empty($get_kode_bank)) {
			$kode_bank = $get_kode_bank->kode_bank;
		}

		$idGenerator = isset($this->Approval_request_payment_model) && is_object($this->Approval_request_payment_model)
			? $this->Approval_request_payment_model
			: $this->Request_payment_model;
		$Id = $idGenerator->generate_id_payment($kode_bank);
		$queryOk = $this->auditReadStatus() === 1 && $queryOk;
		if (!$queryOk || !is_scalar($Id) || trim((string) $Id) === '') {
			return $this->auditApprovalFailure('save', !$queryOk ? 'query_failure' : 'generate_id_failure');
		}

		$ArrDetail = [];
		$Harga = [];

		$check_kasbon = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', array('id' => $id))->num_rows();
		$queryOk = $this->auditReadStatus() === 1 && $queryOk;

		if ($check_kasbon > 0) {
			$tipe = 'kasbon';
		} else {
			$tipe = 'expense';
		}

		if ($tipe == 'expense') {
			$id_detail = $idGenerator->generate_id_detail(1);
			$queryOk = $this->auditReadStatus() === 1 && $queryOk;
			$dtl = $this->db->get_where(DBCNL . '.kons_tr_expense_report_project_header', ['id' => $id])->row();
			$queryOk = $this->auditReadStatus() === 1 && $queryOk;
			if (!$queryOk || empty($dtl) || !is_scalar($id_detail) || trim((string) $id_detail) === '') {
				return $this->auditApprovalFailure('save', !$queryOk ? 'query_failure' : 'source_not_found');
			}

			$harga = $dtl->selisih;
			$total = $dtl->selisih;

			$ArrDetail[] = [
				'id'         => $id_detail,
				'payment_id' => $Id,
				'no_doc'     => $dtl->id,
				'tgl_doc'    => date('Y-m-d', strtotime($dtl->created_date)),
				'deskripsi'  => $header['keperluan'],
				'qty'        => 1,
				'harga'      => $harga,
				'total'      => $total,
				'keterangan' => $header['keperluan'],
				'doc_file'   => $header['link_doc'],
				'coa'        => '',
				'created_by' => $this->auth->user_name(),
				'created_on' => date("Y-m-d h:i:s"),
			];
			$Harga[] = ($dtl->selisih);
		}

		if ($tipe == 'kasbon') {
			$id_detail = $idGenerator->generate_id_detail(1);
			$queryOk = $this->auditReadStatus() === 1 && $queryOk;
			$dtlResult = $this->db->get_where('tr_kasbon', array('no_doc_consultant' => $id));
			$queryOk = $this->auditReadStatus() === 1 && $queryOk;
			$dtl = (is_object($dtlResult) && method_exists($dtlResult, 'row')) ? $dtlResult->row() : $dtlResult;
			if (!$queryOk || empty($dtl) || !is_scalar($id_detail) || trim((string) $id_detail) === '') {
				return $this->auditApprovalFailure('save', !$queryOk ? 'query_failure' : 'source_not_found');
			}
			$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $dtl->id))->row();
			$queryOk = $this->auditReadStatus() === 1 && $queryOk;

			$ArrDetail[] = [
				'id'         => $id_detail,
				'payment_id' => $Id,
				'no_doc'     => $dtl->no_doc,
				'tgl_doc'    => $dtl->tgl_doc,
				'deskripsi'  => $dtl->deskripsi_keperluan ?? $dtl->keperluan,
				'qty'        => '1',
				'total'      => $dtl->jumlah_kasbon,
				'harga'      => $dtl->jumlah_kasbon,
				'keterangan' => $dtl->keperluan,
				'doc_file'   => $dtl->link_doc ?? '',
				'coa'        => '',
				'created_by' => $this->auth->user_name(),
				'created_on' => date("Y-m-d h:i:s"),
			];
			$Harga[] = isset($dtl->grand_total) ? $dtl->grand_total : $dtl->jumlah_kasbon;
		}

		if (!$queryOk) {
			return $this->auditApprovalFailure('save', 'query_failure');
		}

		$header['jumlah'] = array_sum($Harga);
		$header['status'] = '1';

		if ($this->db->trans_begin() === false) {
			return $this->auditApprovalFailure('save', 'trans_begin_failure');
		}

		$writeOk = true;
		if (($header)) {
			$header['id'] = $Id;
			$header['approved_by'] = $this->auth->user_name();
			$header['approved_on'] = date("Y-m-d h:i:s");
			$exist_data = $this->db->get_where('payment_approve', ['id' => $id, 'tipe' => $tipe])->num_rows();
			$queryOk = $this->auditReadStatus() === 1 && $queryOk;
			if (!$queryOk) {
				$this->db->trans_rollback();
				return $this->auditApprovalFailure('save', 'query_failure');
			}
			if ($exist_data != '0') {
				$this->db->trans_rollback();
				return $this->auditApprovalFailure('save', 'already_exists');
			}
			$insert_payment_approve = $this->db->insert('payment_approve', $header);
			if (!$insert_payment_approve) {
				$this->db->trans_rollback();
				return $this->auditApprovalFailure('save', 'insert_failure');
			}
		}

		/* Details */
		if ($ArrDetail) {
			if ($tipe == 'expense') {
				$writeOk = (bool) $this->db->insert_batch('payment_approve_details', $ArrDetail) && $writeOk;
				$writeOk = (bool) $this->db->update('request_payment', ['status' => '2'], ['no_doc' => $dtl->id]) && $writeOk;
			}

			if ($tipe == 'kasbon') {
				$writeOk = (bool) $this->db->insert_batch('payment_approve_details', $ArrDetail) && $writeOk;

				// Update request_payment
				$countData = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', ['id' => $id])->num_rows();
				$queryOk = $this->auditReadStatus() === 1 && $queryOk;
				$actualPayment = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', ['id' => $id])->num_rows();
				$queryOk = $this->auditReadStatus() === 1 && $queryOk;

				$get_kasbon = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', ['id' => $id])->row_array();
				$queryOk = $this->auditReadStatus() === 1 && $queryOk;
				if (!$queryOk || empty($get_kasbon)) {
					$this->db->trans_rollback();
					return $this->auditApprovalFailure('save', !$queryOk ? 'query_failure' : 'source_not_found');
				}

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_kasbon['id']])->row_array();
				$queryOk = $this->auditReadStatus() === 1 && $queryOk;
				if (!$queryOk || empty($data_request_payment)) {
					$this->db->trans_rollback();
					return $this->auditApprovalFailure('save', !$queryOk ? 'query_failure' : 'source_not_found');
				}

				if ($countData > $actualPayment) {
					$writeOk = (bool) $this->db->update('request_payment', ['status' => '1'], ['id' => $data_request_payment['id']]) && $writeOk;
				} elseif (($countData == $actualPayment)) {
					$writeOk = (bool) $this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]) && $writeOk;
				}
			}
		}

		if (!$queryOk || !$writeOk || $this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			return $this->auditApprovalFailure('save', !$queryOk ? 'query_failure' : (!$writeOk ? 'update_failure' : 'transaction_failure'));
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			return $this->auditApprovalFailure('save', 'trans_commit_failure');
		}
		$this->completeAudit('Menyimpan approval consultant', 1, array(
			'outcome' => 'approved',
			'payment_id' => $Id,
			'tipe' => $tipe,
			'amount' => (float) $header['jumlah'],
		));
		echo json_encode(array('save' => true));
	}

	public function get_data_req_payment()
	{
		$company_id = $this->input->post('company_id');
		$date_from  = $this->input->post('date_from');
		$date_to    = $this->input->post('date_to');
		$kategori   = $this->input->post('kategori');
		$tab        = $this->input->post('tab') ?: 'belum_dibayar';

		$filters = $this->auditFilters();
		$filters['tab'] = is_scalar($tab) ? (string) $tab : 'belum_dibayar';
		$this->beginAudit(__FUNCTION__, $filters, array('row_count'));
		$auditSummary = array('queries_ok' => true, 'row_count' => 0);
		$this->Request_payment_model->get_data_req_payment($company_id, $date_from, $date_to, $kategori, $tab, $auditSummary);
		$statusOk = (!isset($auditSummary['queries_ok']) || $auditSummary['queries_ok']) && $this->auditReadStatus() === 1;
		$this->completeAudit('Membaca get_data_req_payment', $statusOk ? 1 : 0, array('row_count' => (int) ($auditSummary['row_count'] ?? 0)));
	}

	public function get_summary_cards()
	{
		$this->beginAudit(__FUNCTION__, $this->auditFilters(), array('row_count', 'amount'));
		$filters = [
			'company_id' => $this->input->post('company_id'),
			'date_from'  => $this->input->post('date_from'),
			'date_to'    => $this->input->post('date_to'),
			'kategori'   => $this->input->post('kategori'),
		];
		$auditSummary = array('queries_ok' => true, 'row_count' => 0, 'total_nilai' => 0.0);
		$result = $this->Request_payment_model->get_summary_cards($filters, $auditSummary);
		echo json_encode($result);
		$statusOk = (!isset($auditSummary['queries_ok']) || $auditSummary['queries_ok']) && $this->auditReadStatus() === 1;
		$this->completeAudit('Membaca get_summary_cards', $statusOk ? 1 : 0, array(
			'row_count' => (int) ($result['total_pengajuan'] ?? 0),
			'amount'    => (float) ($result['total_nilai'] ?? 0.0),
		));
	}

	public function added_pilih_data()
	{
		$post = $this->input->post();
		$id = isset($post['id']) && is_scalar($post['id']) ? trim((string) $post['id']) : '';
		$kategori = isset($post['kategori']) && is_scalar($post['kategori']) ? trim((string) $post['kategori']) : '';
		$wdo = isset($post['wdo']) && is_scalar($post['wdo']) ? trim((string) $post['wdo']) : '';
		$selectionAction = ($wdo === '1' || $wdo === 1) ? 'select' : (($wdo === '0' || $wdo === 0) ? 'deselect' : 'invalid');

		$this->beginAudit(__FUNCTION__, array(
			'document_id'      => $id,
			'kategori'         => $kategori,
			'selection_action' => $selectionAction,
		), array());
		if ($id === '' || $selectionAction === 'invalid' || ($selectionAction === 'select' && $kategori === '')) {
			$this->completeAudit('Memilih data pengajuan gagal', 0, array('reason' => 'invalid_input'));
			return;
		}

		if ($this->db->trans_begin() === false) {
			$this->completeAudit('Memilih data pengajuan gagal', 0, array('reason' => 'trans_begin_failure'));
			return;
		}
		if ($selectionAction === 'select') {
			$arr_insert = [
				'no_doc' => $id,
				'tipe' => $kategori,
				'created_by' => $this->auth->user_name(),
				'created_date' => date('Y-m-d H:i:s')
			];
			$writeOk = (bool) $this->db->insert('tr_added_req_payment', $arr_insert);
		} else {
			$writeOk = (bool) $this->db->delete('tr_added_req_payment', ['no_doc' => $id]);
		}

		if (!$writeOk || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			$this->completeAudit('Memilih data pengajuan gagal', 0, array('reason' => !$writeOk ? 'write_failure' : 'transaction_failure'));
			return;
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			$this->completeAudit('Memilih data pengajuan gagal', 0, array('reason' => 'trans_commit_failure'));
			return;
		}
		$this->completeAudit('Memilih data pengajuan', 1, array('outcome' => $selectionAction === 'select' ? 'selected' : 'deselected'));
	}

	public function save_request_payment()
	{
		$post = $this->input->post();
		$this->beginAudit(__FUNCTION__, array(), array('document_ids', 'document_count', 'processed_count'));

		if ($this->db->trans_begin() === false) {
			$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array('reason' => 'trans_begin_failure'));
			echo json_encode(['status' => 0, 'msg' => 'Please try again later !']);
			return;
		}

		$arr_insert = [];
		$documentIds = [];
		$processedCount = 0;
		$writeOk = true;
		$supportedTypes = [
			'kasbon', 'expense', 'transport', 'periodik', 'cash',
			'direct payment', 'direct_payment',
			'petty cash hutang', 'petty_cash_hutang', 'petty cash', 'petty_cash', 'refill pettycash', 'refill_pettycash',
		];

		$get_added = $this->db->get('tr_added_req_payment')->result();
		if ($this->auditReadStatus() !== 1) {
			$this->db->trans_rollback();
			$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array('reason' => 'query_failure'));
			echo json_encode(['status' => 0, 'msg' => 'Please try again later !']);
			return;
		}

		if (!empty($get_added)) {
			foreach ($get_added as $item) {
				$noDoc = isset($item->no_doc) && is_scalar($item->no_doc) ? trim((string) $item->no_doc) : '';
				$rawTipe = isset($item->tipe) && is_scalar($item->tipe) ? trim((string) $item->tipe) : '';
				$tipe_lower = strtolower($rawTipe);
				if ($noDoc === '' || !in_array($tipe_lower, $supportedTypes, true)) {
					$this->db->trans_rollback();
					$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array('reason' => 'invalid_selection_item'));
					echo json_encode(['status' => 0, 'msg' => 'Please try again later !']);
					return;
				}
				$documentIds[] = $noDoc;

				$tanggal_pembayaran = isset($post['tanggal_pembayaran_' . $item->no_doc]) ? $post['tanggal_pembayaran_' . $item->no_doc] : '';
				if (is_array($tanggal_pembayaran)) {
					$tanggal_pembayaran = !empty($tanggal_pembayaran) ? reset($tanggal_pembayaran) : '';
				}
				if (!empty($tanggal_pembayaran) && strpos($tanggal_pembayaran, '/') !== false) {
					$parts = explode('/', $tanggal_pembayaran);
					if (count($parts) == 3) {
						$tanggal_pembayaran = $parts[2] . '-' . $parts[1] . '-' . $parts[0];
					}
				}

				$kategori = isset($post['kategori_' . $item->no_doc]) ? $post['kategori_' . $item->no_doc] : $item->tipe;
				if (is_array($kategori)) {
					$kategori = !empty($kategori) ? reset($kategori) : $item->tipe;
				}

				$nilai_pengajuan = isset($post['nilai_pengajuan_' . $item->no_doc]) ? $post['nilai_pengajuan_' . $item->no_doc] : 0;
				if (is_array($nilai_pengajuan)) {
					$nilai_pengajuan = !empty($nilai_pengajuan) ? reset($nilai_pengajuan) : 0;
				}
				$nilai_pengajuan = (float) str_replace(['.', ','], '', (string)$nilai_pengajuan);

				if ($tipe_lower == 'kasbon') {
					$this->db->select('a.created_by, a.tgl_doc, a.keperluan, a.jumlah_kasbon, a.bank_id, a.accnumber, a.accname, a.id');
					$this->db->from('tr_kasbon a');
					$this->db->where('a.no_doc', $item->no_doc);
					$get_kasbon = $this->db->get()->row();
					if ($this->auditReadStatus() !== 1 || empty($get_kasbon)) {
						$this->db->trans_rollback();
						$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array('reason' => $this->auditReadStatus() !== 1 ? 'query_failure' : 'source_not_found'));
						echo json_encode(['status' => 0, 'msg' => 'Please try again later !']);
						return;
					}

					$arr_insert[] = [
						'no_doc'     => (string)$item->no_doc,
						'nama'       => (string)$get_kasbon->created_by,
						'tgl_doc'    => (string)$get_kasbon->tgl_doc,
						'keperluan'  => (string)$get_kasbon->keperluan,
						'tipe'       => 'kasbon',
						'jumlah'     => (float)$get_kasbon->jumlah_kasbon,
						'status'     => 0,
						'tanggal'    => (string)$tanggal_pembayaran,
						'created_by' => (string)$this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id'    => $get_kasbon->bank_id,
						'accnumber'  => $get_kasbon->accnumber,
						'accname'    => $get_kasbon->accname,
						'ids'        => $get_kasbon->id,
						'currency'   => 'IDR',
						'admin_bank' => 0,
						'total_pph'  => 0
					];

					$writeOk = (bool) $this->db->update('tr_kasbon', ['status' => 2], ['no_doc' => $item->no_doc]) && $writeOk;
					$processedCount++;
				}

				if ($tipe_lower == 'expense') {
					$this->db->select('a.no_doc, a.tgl_doc, a.nama, a.bank_id, a.accnumber, a.accname, a.id, a.informasi');
					$this->db->from('tr_expense a');
					$this->db->where('a.no_doc', $item->no_doc);
					$get_expense = $this->db->get()->row();
					if ($this->auditReadStatus() !== 1 || empty($get_expense)) {
						$this->db->trans_rollback();
						$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array('reason' => $this->auditReadStatus() !== 1 ? 'query_failure' : 'source_not_found'));
						echo json_encode(['status' => 0, 'msg' => 'Please try again later !']);
						return;
					}

					$arr_insert[] = [
						'no_doc'     => (string)$item->no_doc,
						'nama'       => (string)$get_expense->nama,
						'tgl_doc'    => (string)$get_expense->tgl_doc,
						'keperluan'  => (string)$get_expense->informasi,
						'tipe'       => 'expense',
						'jumlah'     => (float)$nilai_pengajuan,
						'status'     => 0,
						'tanggal'    => (string)$tanggal_pembayaran,
						'created_by' => (string)$this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id'    => $get_expense->bank_id,
						'accnumber'  => $get_expense->accnumber,
						'accname'    => $get_expense->accname,
						'ids'        => $get_expense->id,
						'currency'   => 'IDR',
						'admin_bank' => 0,
						'total_pph'  => 0
					];

					$writeOk = (bool) $this->db->update('tr_expense', ['status' => 2], ['no_doc' => $item->no_doc]) && $writeOk;
					$processedCount++;
				}

				if ($tipe_lower == 'transport') {
					$this->db->select('a.no_doc, a.tgl_doc, a.nama, a.jumlah_kasbon, a.keterangan, b.bank_id, b.accnumber, b.accname, b.id, b.jumlah_expense');
					$this->db->from('tr_transport a');
					$this->db->join('tr_transport_req b', 'b.no_doc = a.no_req', 'left');
					$this->db->where('a.no_req', $item->no_doc);
					$get_transport = $this->db->get()->row();
					if ($this->auditReadStatus() !== 1 || empty($get_transport)) {
						$this->db->trans_rollback();
						$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array('reason' => $this->auditReadStatus() !== 1 ? 'query_failure' : 'source_not_found'));
						echo json_encode(['status' => 0, 'msg' => 'Please try again later !']);
						return;
					}

					$arr_insert[] = [
						'no_doc'     => (string)$item->no_doc,
						'nama'       => (string)$get_transport->nama,
						'tgl_doc'    => (string)$get_transport->tgl_doc,
						'keperluan'  => (string)$get_transport->keterangan,
						'tipe'       => 'transport',
						'jumlah'     => (float)$get_transport->jumlah_expense,
						'status'     => 0,
						'tanggal'    => (string)$tanggal_pembayaran,
						'created_by' => (string)$this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id'    => $get_transport->bank_id,
						'accnumber'  => $get_transport->accnumber,
						'accname'    => $get_transport->accname,
						'ids'        => $get_transport->id,
						'currency'   => 'IDR',
						'admin_bank' => 0,
						'total_pph'  => 0
					];

					$writeOk = (bool) $this->db->update('tr_transport_req', ['status' => 2], ['no_doc' => $item->no_doc]) && $writeOk;
					$processedCount++;
				}

				if ($tipe_lower == 'periodik') {
					// Nomor item (PI-YYYY-NNNNN) = satu detail; nomor batch lama = seluruh batch.
					$periodikKey = periodik_doc_key($item->no_doc);
					$periodikIsItem = $periodikKey['col'] === 'no_item';
					$this->db->select('a.*, SUM(b.nilai) as nilai_pengajuan, b.bank_id, b.accnumber, b.accname, b.id as detail_id, b.keterangan as detail_keterangan, c.nm_lengkap as nama');
					$this->db->from('tr_pengajuan_rutin a');
					$this->db->join('tr_pengajuan_rutin_detail b', 'b.no_doc = a.no_doc');
					$this->db->join('users c', 'c.id_user = a.created_by');
					$this->db->where('b.' . $periodikKey['col'], $item->no_doc);
					$this->db->group_by($periodikIsItem ? 'b.id' : 'a.no_doc');
					$get_periodik = $this->db->get()->row();
					if ($this->auditReadStatus() !== 1 || empty($get_periodik)) {
						$this->db->trans_rollback();
						$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array('reason' => $this->auditReadStatus() !== 1 ? 'query_failure' : 'source_not_found'));
						echo json_encode(['status' => 0, 'msg' => 'Please try again later !']);
						return;
					}

					$arr_insert[] = [
						'no_doc'     => (string)$item->no_doc,
						'nama'       => (string)$get_periodik->nama,
						'tgl_doc'    => (string)$get_periodik->tanggal_doc,
						'keperluan'  => (string)($periodikIsItem ? $get_periodik->detail_keterangan : $get_periodik->keterangan),
						'tipe'       => 'periodik',
						'jumlah'     => (float)$nilai_pengajuan,
						'status'     => 0,
						'tanggal'    => (string)$tanggal_pembayaran,
						'created_by' => (string)$this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id'    => $get_periodik->bank_id,
						'accnumber'  => $get_periodik->accnumber,
						'accname'    => $get_periodik->accname,
						'ids'        => $periodikIsItem ? $get_periodik->detail_id : $get_periodik->id,
						'currency'   => 'IDR',
						'admin_bank' => 0,
						'total_pph'  => 0
					];

					// Item: status item menjadi 2 (diproses finance). Batch lama: status header menjadi 2.
					$writeOk = (bool) ($periodikIsItem
						? $this->db->update('tr_pengajuan_rutin_detail', ['item_status' => 2], ['no_item' => $item->no_doc])
						: $this->db->update('tr_pengajuan_rutin', ['status' => 2], ['no_doc' => $item->no_doc])) && $writeOk;
					$processedCount++;
				}

				if ($tipe_lower == 'cash') {
					$this->db->select('a.*');
					$this->db->from('tr_pr_non_po a');
					$this->db->where('a.no_non_po', $item->no_doc);
					$get_data_non_po = $this->db->get()->row();
					if ($this->auditReadStatus() !== 1 || empty($get_data_non_po)) {
						$this->db->trans_rollback();
						$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array('reason' => $this->auditReadStatus() !== 1 ? 'query_failure' : 'source_not_found'));
						echo json_encode(['status' => 0, 'msg' => 'Please try again later !']);
						return;
					}

					$arr_insert[] = [
						'no_doc'     => (string)$item->no_doc,
						'nama'       => (string)$get_data_non_po->nm_pic,
						'tgl_doc'    => date('Y-m-d', strtotime($get_data_non_po->created_date)),
						'keperluan'  => 'PR Cash - ' . $get_data_non_po->no_pr . ' - ' . ucfirst($get_data_non_po->jenis_pr),
						'tipe'       => 'Cash',
						'jumlah'     => (float)$get_data_non_po->total_pr,
						'status'     => 0,
						'tanggal'    => (string)$tanggal_pembayaran,
						'created_by' => (string)$this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id'    => isset($get_data_non_po->bank_id) ? $get_data_non_po->bank_id : null,
						'accnumber'  => isset($get_data_non_po->accnumber) ? $get_data_non_po->accnumber : null,
						'accname'    => isset($get_data_non_po->accname) ? $get_data_non_po->accname : null,
						'ids'        => $get_data_non_po->id,
						'currency'   => 'IDR',
						'admin_bank' => 0,
						'total_pph'  => 0
					];

					$writeOk = (bool) $this->db->update('tr_pr_non_po', ['sts' => '2'], ['no_non_po' => $item->no_doc]) && $writeOk;
					$processedCount++;
				}

				if ($tipe_lower == 'direct payment' || $tipe_lower == 'direct_payment') {
					$this->db->select('a.ids, a.no_doc, a.tgl_doc, a.deskripsi, a.grand_total, a.bank, a.bank_number, a.bank_account, b.nm_lengkap as nama');
					$this->db->from('tr_direct_payment a');
					$this->db->join('users b', 'b.id_user = a.created_by', 'left');
					$this->db->where('a.no_doc', $item->no_doc);
					$get_direct_payment = $this->db->get()->row();
					if ($this->auditReadStatus() !== 1 || empty($get_direct_payment)) {
						$this->db->trans_rollback();
						$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array('reason' => $this->auditReadStatus() !== 1 ? 'query_failure' : 'source_not_found'));
						echo json_encode(['status' => 0, 'msg' => 'Please try again later !']);
						return;
					}

					$arr_insert[] = [
						'no_doc'     => (string)$item->no_doc,
						'nama'       => (string)$get_direct_payment->nama,
						'tgl_doc'    => (string)$get_direct_payment->tgl_doc,
						'keperluan'  => (string)$get_direct_payment->deskripsi,
						'tipe'       => 'direct_payment',
						'jumlah'     => (float)$get_direct_payment->grand_total,
						'status'     => 0,
						'tanggal'    => (string)$tanggal_pembayaran,
						'created_by' => (string)$this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id'    => $get_direct_payment->bank,
						'accnumber'  => $get_direct_payment->bank_number,
						'accname'    => $get_direct_payment->bank_account,
						'ids'        => $get_direct_payment->ids,
						'currency'   => 'IDR',
						'admin_bank' => 0,
						'total_pph'  => 0
					];

					$writeOk = (bool) $this->db->update('tr_direct_payment', ['sts' => 2], ['no_doc' => $item->no_doc]) && $writeOk;
					$processedCount++;
				}

				// Data yang sudah ada di request_payment, update status saja
				if ($tipe_lower == 'petty cash hutang' || $tipe_lower == 'petty_cash_hutang' || $tipe_lower == 'petty cash' || $tipe_lower == 'petty_cash' || $tipe_lower == 'refill pettycash' || $tipe_lower == 'refill_pettycash' || $tipe_lower == 'pengembalian_pph') {
					$tipe_update = $item->tipe;
					if ($tipe_lower == 'petty cash hutang' || $tipe_lower == 'petty_cash_hutang') {
						$tipe_update = 'petty_cash_hutang';
					} else if ($tipe_lower == 'petty cash' || $tipe_lower == 'petty_cash') {
						$tipe_update = 'petty_cash';
					} else if ($tipe_lower == 'refill pettycash' || $tipe_lower == 'refill_pettycash') {
						$tipe_update = 'refill_pettycash';
					}

					// Ensure we also update the tipe in request_payment to be consistent
					$writeOk = (bool) $this->db->update('request_payment', ['status' => 2, 'tipe' => $tipe_update], ['no_doc' => $item->no_doc]) && $writeOk;
					$processedCount++;
				}
			}
		}

		if (!$writeOk) {
			$this->db->trans_rollback();
			$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array(
				'reason' => 'update_failure',
				'document_ids' => array_slice($documentIds, 0, 100),
				'document_count' => count($documentIds),
			));
			echo json_encode(['status' => 0, 'msg' => 'Please try again later !']);
			return;
		}

		if (!empty($arr_insert)) {
			$insert_req_payment = $this->db->insert_batch('request_payment', $arr_insert);
			if (!$insert_req_payment) {
				$this->db->trans_rollback();
				$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array(
					'reason' => 'insert_batch_failure',
					'document_ids' => array_slice($documentIds, 0, 100),
					'document_count' => count($documentIds),
				));
				echo json_encode([
					'status' => 0,
					'msg'    => 'Gagal simpan data batch'
				]);
				return;
			}
		}

		// Selalu clear tr_added_req_payment setelah proses
		$this->db->from('tr_added_req_payment');
		$this->db->where('no_doc IS NOT NULL');
		$deleteAdded = $this->db->delete();

		if (!$deleteAdded || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array(
				'reason' => !$deleteAdded ? 'delete_failure' : 'transaction_failure',
				'document_ids' => array_slice($documentIds, 0, 100),
				'document_count' => count($documentIds),
			));
			echo json_encode([
				'status' => 0,
				'msg' => 'Please try again later !'
			]);
			return;
		}

		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			$this->completeAudit('Menyimpan pengajuan pembayaran gagal', 0, array(
				'reason' => 'trans_commit_failure',
				'document_ids' => array_slice($documentIds, 0, 100),
				'document_count' => count($documentIds),
			));
			echo json_encode([
				'status' => 0,
				'msg' => 'Please try again later !'
			]);
			return;
		}

		$copyResult = $this->Request_payment_model->copy_to_payment();
		$copyOk = ($copyResult !== false) && ($this->auditReadStatus() === 1) && ($this->db->trans_status() !== false);
		if ($copyOk) {
			$this->completeAudit('Menyimpan pengajuan pembayaran', 1, array(
				'outcome' => !empty($get_added) ? 'saved' : 'empty_selection',
				'document_ids' => array_slice($documentIds, 0, 100),
				'document_count' => count($documentIds),
				'processed_count' => $processedCount,
			));
			$valid = 1;
			$msg = 'Data has been processed !';
		} else {
			$this->completeAudit('Menyimpan pengajuan pembayaran gagal pada copy_to_payment', 0, array(
				'reason' => 'copy_to_payment_failure',
				'document_ids' => array_slice($documentIds, 0, 100),
				'document_count' => count($documentIds),
				'processed_count' => $processedCount,
			));
			$valid = 0;
			$msg = 'Please try again later !';
		}

		echo json_encode([
			'status' => $valid,
			'msg' => $msg
		]);
	}

	public function reset_choosed_req_payment()
	{
		$this->beginAudit(__FUNCTION__, array(), array());
		if ($this->db->trans_begin() === false) {
			$this->completeAudit('Mereset pilihan pengajuan pembayaran gagal', 0, array('reason' => 'trans_begin_failure'));
			return;
		}

		$this->db->from('tr_added_req_payment');
		$this->db->where('no_doc IS NOT NULL');
		$deleteOk = (bool) $this->db->delete();

		if (!$deleteOk || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			$this->completeAudit('Mereset pilihan pengajuan pembayaran gagal', 0, array('reason' => !$deleteOk ? 'delete_failure' : 'transaction_failure'));
			return;
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			$this->completeAudit('Mereset pilihan pengajuan pembayaran gagal', 0, array('reason' => 'trans_commit_failure'));
			return;
		}
		$this->completeAudit('Mereset pilihan pengajuan pembayaran', 1, array('outcome' => 'reset'));
	}

	public function copy_to_payment()
	{
		$this->beginAudit(__FUNCTION__, array(), array('document_ids', 'document_count', 'payment_ids', 'processed_count'));
		$auditSummary = array();
		$copied = $this->Request_payment_model->copy_to_payment($auditSummary);
		if (!$copied || empty($auditSummary['queries_ok'])) {
			$this->completeAudit('Menyalin pengajuan ke payment gagal', 0, array(
				'reason' => $auditSummary['reason'] ?? 'copy_to_payment_failed',
				'document_ids' => $auditSummary['document_ids'] ?? array(),
				'document_count' => $auditSummary['document_count'] ?? 0,
			));
			return false;
		}
		$this->completeAudit('Menyalin pengajuan ke payment', 1, array(
			'outcome' => $auditSummary['outcome'] ?? 'copied',
			'document_ids' => $auditSummary['document_ids'] ?? array(),
			'document_count' => $auditSummary['document_count'] ?? 0,
			'payment_ids' => $auditSummary['payment_ids'] ?? array(),
			'processed_count' => $auditSummary['processed_count'] ?? 0,
		));
		return true;
	}

	public function reject_req_payment()
	{
		$this->beginAudit(__FUNCTION__, array(), array('document_ids', 'document_count', 'rejected_count'));
		$listSummary = array();
		$list_added_req_payment = $this->Request_payment_model->list_added_req_payment($listSummary);
		if (empty($listSummary['queries_ok']) || $this->auditReadStatus() === 0) {
			$this->completeAudit('Menolak request payment gagal', 0, array('reason' => 'list_added_query_failure'));
			echo json_encode([
				'status' => 0,
				'msg' => 'Please try again later !'
			]);
			return;
		}

		$reject_reason = $this->input->post('reject_reason');

		if (count($list_added_req_payment) > 0) {
			$documentIds = array();
			foreach ($list_added_req_payment as $rowItem) {
				if (!empty($rowItem->no_doc) && is_scalar($rowItem->no_doc)) {
					$documentIds[] = (string) $rowItem->no_doc;
				}
			}

			if ($this->db->trans_begin() === false) {
				$this->completeAudit('Menolak request payment gagal', 0, array(
					'reason' => 'trans_begin_failure',
					'document_ids' => array_slice($documentIds, 0, 100),
					'document_count' => count($documentIds),
				));
				echo json_encode([
					'status' => 0,
					'msg' => 'Please try again later !'
				]);
				return;
			}

			$writeOk = true;
			$failureReason = '';
			$rejectedCount = 0;

			foreach ($list_added_req_payment as $item) {
				$docNo = isset($item->no_doc) && is_scalar($item->no_doc) ? trim((string) $item->no_doc) : '';
				$tipeItem = isset($item->tipe) && is_scalar($item->tipe) ? trim((string) $item->tipe) : '';
				if ($docNo === '') {
					$writeOk = false;
					$failureReason = 'missing_source_document';
					break;
				}

				if ($tipeItem == 'Kasbon') {
					$srcRow = $this->db->get_where('tr_kasbon', ['no_doc' => $docNo])->row();
					if ($this->auditReadStatus() === 0 || empty($srcRow)) {
						$writeOk = false;
						$failureReason = $this->auditReadStatus() === 0 ? 'query_failure' : 'missing_source_document';
						break;
					}
					$data_reject = [
						'status' => '9',
						'st_reject' => $reject_reason
					];

					$update_reject_kasbon = $this->db->update('tr_kasbon', $data_reject, ['no_doc' => $docNo]);
					if (!$update_reject_kasbon) {
						$writeOk = false;
						$failureReason = 'update_reject_failure';
						break;
					}
					$rejectedCount++;
				} elseif ($tipeItem == 'Transport') {
					$srcRow = $this->db->get_where('tr_transport_req', ['no_doc' => $docNo])->row();
					if ($this->auditReadStatus() === 0 || empty($srcRow)) {
						$writeOk = false;
						$failureReason = $this->auditReadStatus() === 0 ? 'query_failure' : 'missing_source_document';
						break;
					}
					$data_reject = [
						'status' => '9',
						'st_reject' => $reject_reason
					];

					$update_reject_transport = $this->db->update('tr_transport_req', $data_reject, ['no_doc' => $docNo]);
					if (!$update_reject_transport) {
						$writeOk = false;
						$failureReason = 'update_reject_failure';
						break;
					}
					$rejectedCount++;
				} elseif ($tipeItem == 'Expense') {
					$srcRow = $this->db->get_where('tr_expense', ['no_doc' => $docNo])->row();
					if ($this->auditReadStatus() === 0 || empty($srcRow)) {
						$writeOk = false;
						$failureReason = $this->auditReadStatus() === 0 ? 'query_failure' : 'missing_source_document';
						break;
					}
					$data_reject = [
						'status' => '9',
						'st_reject' => $reject_reason
					];

					$update_reject_expense = $this->db->update('tr_expense', $data_reject, ['no_doc' => $docNo]);
					if (!$update_reject_expense) {
						$writeOk = false;
						$failureReason = 'update_reject_failure';
						break;
					}
					$rejectedCount++;
				} elseif ($tipeItem == 'Periodik') {
					// Nomor item (PI-YYYY-NNNNN): hanya item itu yang ditolak Finance. Batch lama: seluruh header.
					$periodikIsItem = periodik_is_item_no($docNo);
					$srcRow = $periodikIsItem
						? $this->db->get_where('tr_pengajuan_rutin_detail', ['no_item' => $docNo])->row()
						: $this->db->get_where('tr_pengajuan_rutin', ['no_doc' => $docNo])->row();
					if ($this->auditReadStatus() === 0 || empty($srcRow)) {
						$writeOk = false;
						$failureReason = $this->auditReadStatus() === 0 ? 'query_failure' : 'missing_source_document';
						break;
					}
					$data_reject = [
						'status' => '9',
						'sts_reject' => '1',
						'reject_ket' => $reject_reason
					];

					$update_reject_periodik = $periodikIsItem
						? $this->db->update('tr_pengajuan_rutin_detail', ['item_status' => 9, 'item_reject_ket' => $reject_reason], ['no_item' => $docNo])
						: $this->db->update('tr_pengajuan_rutin', $data_reject, ['no_doc' => $docNo]);
					if (!$update_reject_periodik) {
						$writeOk = false;
						$failureReason = 'update_reject_failure';
						break;
					}
					$rejectedCount++;
				} elseif ($tipeItem == 'Direct Payment') {
					$srcRow = $this->db->get_where('tr_direct_payment', ['no_doc' => $docNo])->row();
					if ($this->auditReadStatus() === 0 || empty($srcRow)) {
						$writeOk = false;
						$failureReason = $this->auditReadStatus() === 0 ? 'query_failure' : 'missing_source_document';
						break;
					}
					$data_reject = [
						'sts' => '9',
						'sts_reject' => '1',
						'reject_reason' => $reject_reason
					];

					$update_reject_direct_payment = $this->db->update('tr_direct_payment', $data_reject, ['no_doc' => $docNo]);
					if (!$update_reject_direct_payment) {
						$writeOk = false;
						$failureReason = 'update_reject_failure';
						break;
					}
					$rejectedCount++;
				} else {
					$writeOk = false;
					$failureReason = 'unsupported_type';
					break;
				}
			}

			if (!$writeOk || $this->db->trans_status() === false) {
				$this->db->trans_rollback();
				$this->completeAudit('Menolak request payment gagal', 0, array(
					'reason' => $failureReason !== '' ? $failureReason : 'transaction_failure',
					'document_ids' => array_slice($documentIds, 0, 100),
					'document_count' => count($documentIds),
				));
				$valid = 0;
				$msg = 'Please try again later !';
			} elseif ($this->db->trans_commit() === false) {
				$this->db->trans_rollback();
				$this->completeAudit('Menolak request payment gagal', 0, array(
					'reason' => 'trans_commit_failure',
					'document_ids' => array_slice($documentIds, 0, 100),
					'document_count' => count($documentIds),
				));
				$valid = 0;
				$msg = 'Please try again later !';
			} else {
				$this->completeAudit('Menolak request payment', 1, array(
					'outcome' => 'rejected',
					'document_ids' => array_slice($documentIds, 0, 100),
					'document_count' => count($documentIds),
					'rejected_count' => $rejectedCount,
				));
				$valid = 1;
				$msg = 'Data has been rejected !';
			}

			$response = [
				'status' => $valid,
				'msg' => $msg
			];

			echo json_encode($response);
		} else {
			$this->completeAudit('Menolak request payment ditolak karena pilihan kosong', 0, array(
				'reason' => 'empty_selection',
				'document_count' => 0,
			));
			$valid = 0;
			$msg = 'Belum ada data request payment yang dipilih !';

			$response = [
				'status' => $valid,
				'msg' => $msg
			];

			echo json_encode($response);
		}
	}

	public function download_excel_request_payment()
	{
		$this->beginAudit(__FUNCTION__, $this->auditFilters(), array('row_count'));
		set_time_limit(0);
		ini_set('memory_limit', '512M');

		$filters = [
			'company_id' => $this->input->get('company_id'),
			'date_from'  => $this->input->get('date_from'),
			'date_to'    => $this->input->get('date_to'),
			'kategori'   => $this->input->get('kategori'),
		];

		$listSummary = array();
		$list_all_request_payment = $this->Request_payment_model->list_all_request_payment($filters, $listSummary);
		$queriesOk = !empty($listSummary['queries_ok']) && $this->auditReadStatus() === 1;

		// Build company names lookup (same logic as DataTable)
		$company_map = ['COM003' => 7, 'COM006' => 3, 'COM012' => 4];
		$company_names = [];
		$company_query = $this->db->query("SELECT id, nm_company as nama FROM " . DBCNL . ".kons_tr_company WHERE id IN ('3','4','7')");
		$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
		if ($company_query) {
			foreach ($company_query->result() as $comp) {
				$company_names[$comp->id] = $comp->nama;
			}
		}

		$this->load->library('PHPExcel');

		$objPHPExcel = new PHPExcel();
		$sheet = $objPHPExcel->getActiveSheet();
		$sheet->setTitle('Request Payment');

		// Header style
		$headerStyle = [
			'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
			'fill' => ['type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => ['rgb' => '4472C4']],
			'alignment' => ['horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER, 'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER],
			'borders' => ['allborders' => ['style' => PHPExcel_Style_Border::BORDER_THIN]],
		];

		$bodyStyle = [
			'borders' => ['allborders' => ['style' => PHPExcel_Style_Border::BORDER_THIN]],
		];

		// Column headers
		$headers = ['#', 'No. Dokumen', 'Request By', 'Company', 'Tanggal Pengajuan', 'Keperluan', 'Kategori', 'Nilai Pengajuan', 'Tanggal di Approve'];
		$cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'];

		$row = 1;
		foreach ($headers as $i => $header) {
			$sheet->setCellValue($cols[$i] . $row, $header);
		}
		$sheet->getStyle('A1:I1')->applyFromArray($headerStyle);

		// Column widths
		$sheet->getColumnDimension('A')->setWidth(5);
		$sheet->getColumnDimension('B')->setWidth(25);
		$sheet->getColumnDimension('C')->setWidth(25);
		$sheet->getColumnDimension('D')->setWidth(25);
		$sheet->getColumnDimension('E')->setWidth(18);
		$sheet->getColumnDimension('F')->setWidth(40);
		$sheet->getColumnDimension('G')->setWidth(18);
		$sheet->getColumnDimension('H')->setWidth(20);
		$sheet->getColumnDimension('I')->setWidth(20);

		// Data rows
		$row = 2;
		$no = 0;

		if (!empty($list_all_request_payment)) {
			foreach ($list_all_request_payment as $item) {
				$no++;

				// Request By (with Kasbon special logic)
				$nmuser = $item->request_by;
				if ($item->kategori == 'Kasbon') {
					$get_kasbon = $this->db->get_where('tr_kasbon', array('no_doc' => $item->no_dokumen))->row();
					$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
					if ($get_kasbon) {
						$check_detail = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $item->no_dokumen])->result();
						$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
						if (count($check_detail)) {
							if ($get_kasbon->tipe_pr == 'pr departemen') {
								$this->db->select('b.nm_lengkap');
								$this->db->from('rutin_non_planning_header a');
								$this->db->join('users b', 'b.id_user = a.created_by');
								$this->db->where('a.no_pr', $get_kasbon->id_pr);
								$get_single_detail = $this->db->get()->row();
								$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
								if ($get_single_detail) {
									$nmuser = $get_single_detail->nm_lengkap;
								}
							}
							if ($get_kasbon->tipe_pr == 'pr stok') {
								$this->db->select('b.nm_lengkap');
								$this->db->from('material_planning_base_on_produksi a');
								$this->db->join('users b', 'b.id_user = a.created_by');
								$this->db->where('a.no_pr', $get_kasbon->id_pr);
								$get_single_detail = $this->db->get()->row();
								$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
								if ($get_single_detail) {
									$nmuser = $get_single_detail->nm_lengkap;
								}
							}
						}
						if (!empty($get_kasbon->no_kasbon_consultant)) {
							$get_kasbon_consultant = $this->consultant->get_where('kons_tr_kasbon_project_header', array('id' => $get_kasbon->no_kasbon_consultant))->row();
							$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
							$created_by = $get_kasbon_consultant->created_by ?? '';

							if (!empty($created_by)) {
								$get_user = $this->consultant->get_where('users', array('id_user' => $created_by))->row();
								$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
								if (!empty($get_user)) {
									$nmuser = $get_user->nm_lengkap;
								}
							}
						}
					}
				}
				if ($item->kategori == 'Direct Payment') {
					$get_direct_payment = $this->db->get_where('tr_direct_payment', array('no_doc' => $item->no_dokumen))->row();
					$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
					$id_create = $get_direct_payment->created_by ?? '';

					if (!empty($id_create)) {
						$get_user = $this->consultant->get_where('users', array('id_user' => $id_create))->row();
						$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
						if (!empty($get_user)) {
							$nmuser = $get_user->nm_lengkap;
						}
					}
				}

				if ($item->kategori == 'Cash') {
					// Cash: request by = pembuat PR asal, bukan pembuat dokumen Cash (Finance)
					$this->Request_payment_model->resetAuditQueriesOk();
					$pr_maker = $this->Request_payment_model->resolve_cash_pr_maker($item->no_dokumen);
					$queriesOk = $this->Request_payment_model->auditQueriesOk() && $queriesOk;
					if (!empty($pr_maker)) {
						$nmuser = $pr_maker;
					}
				}

				// Company display - resolved via central resolve_row_company
				$this->Request_payment_model->resetAuditQueriesOk();
				$res_comp = $this->Request_payment_model->resolve_row_company($item);
				$queriesOk = $this->Request_payment_model->auditQueriesOk() && $queriesOk;
				$company_display = $res_comp['company_nama'];

				// Tanggal Pengajuan
				$tanggal_pengajuan = (!empty($item->tanggal) && strtotime($item->tanggal) !== false) ? date('d-M-Y', strtotime($item->tanggal)) : '';

				// Tanggal di Approve
				$tgl_approve = $this->_get_tanggal_approval($item);
				$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
				$tgl_approve_formatted = (!empty($tgl_approve) && strtotime($tgl_approve) !== false) ? date('d-M-Y', strtotime($tgl_approve)) : '';

				// Nilai Pengajuan
				$nilai = (!empty($item->nilai_pengajuan)) ? (float) $item->nilai_pengajuan : 0;

				// Keperluan
				$keperluan = (!empty($item->keperluan)) ? $item->keperluan : '';

				// Write data
				$sheet->setCellValue('A' . $row, $no);
				$sheet->setCellValue('B' . $row, $item->no_dokumen);
				$sheet->setCellValue('C' . $row, $nmuser);
				$sheet->setCellValue('D' . $row, $company_display);
				$sheet->setCellValue('E' . $row, $tanggal_pengajuan);
				$sheet->setCellValue('F' . $row, $keperluan);
				$sheet->setCellValue('G' . $row, $item->kategori);
				$sheet->setCellValue('H' . $row, $nilai);
				$sheet->setCellValue('I' . $row, $tgl_approve_formatted);

				// Apply body style
				$sheet->getStyle('A' . $row . ':I' . $row)->applyFromArray($bodyStyle);

				// Center alignment for specific columns
				$sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
				$sheet->getStyle('B' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
				$sheet->getStyle('D' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
				$sheet->getStyle('E' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
				$sheet->getStyle('G' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
				$sheet->getStyle('I' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);

				// Number format for nilai pengajuan
				$sheet->getStyle('H' . $row)->getNumberFormat()->setFormatCode('#,##0');
				$sheet->getStyle('H' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);

				$row++;
			}
		}

		// Output file
		$filename = 'Request_Payment_' . date('d-m-Y') . '.xls';

		if (PHP_SAPI !== 'cli') {
			if (ob_get_level()) {
				ob_end_clean();
			}

			header('Content-Type: application/vnd.ms-excel');
			header('Content-Disposition: attachment;filename="' . $filename . '"');
			header('Cache-Control: max-age=0');
		}

		try {
			$objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
			$objWriter->save('php://output');
		} catch (Throwable $e) {
			$this->completeAudit('Gagal mengunduh excel request payment', 0, array('row_count' => $no, 'reason' => 'export_exception'));
			throw $e;
		}
		$this->completeAudit(
			$queriesOk ? 'Mengunduh excel request payment' : 'Gagal mengunduh excel request payment',
			$queriesOk ? 1 : 0,
			array_merge(array('row_count' => $no), $queriesOk ? array('outcome' => $no > 0 ? 'exported' : 'empty') : array('reason' => 'query_failure'))
		);
		if (PHP_SAPI !== 'cli') {
			exit;
		}
	}

	/**
	 * Helper: Get tanggal approval dari tabel tagihan berdasarkan kategori
	 */
	private function _get_tanggal_approval($item)
	{
		$tgl_approve = '';
		switch ($item->kategori) {
			case 'Kasbon':
				$row = $this->db->select('approved_on')->get_where('tr_kasbon', ['no_doc' => $item->no_dokumen])->row();
				if ($row && !empty($row->approved_on)) {
					$tgl_approve = $row->approved_on;
				}
				break;
			case 'Transport':
				$row = $this->db->select('approved_on')->get_where('tr_transport_req', ['no_doc' => $item->no_dokumen])->row();
				if ($row && !empty($row->approved_on)) {
					$tgl_approve = $row->approved_on;
				}
				break;
			case 'Cash':
			case 'Non-PO':
				$row = $this->db->select('created_date')->get_where('tr_pr_non_po', ['id' => $item->id])->row();
				if ($row && !empty($row->created_date)) {
					$tgl_approve = $row->created_date;
				}
				break;
			case 'Expense':
				$row = $this->db->select('approved_on')->get_where('tr_expense', ['no_doc' => $item->no_dokumen])->row();
				if ($row && !empty($row->approved_on)) {
					$tgl_approve = $row->approved_on;
				}
				break;
			case 'Periodik':
				$row = periodik_is_item_no($item->no_dokumen)
						? $this->db->select('item_approved_date as approved_date')->get_where('tr_pengajuan_rutin_detail', ['no_item' => $item->no_dokumen])->row()
						: $this->db->select('approved_date')->get_where('tr_pengajuan_rutin', ['no_doc' => $item->no_dokumen])->row();
				if ($row && !empty($row->approved_date)) {
					$tgl_approve = $row->approved_date;
				}
				break;
			case 'Direct Payment':
				$row = $this->db->select('created_date as approved_on')->get_where('tr_direct_payment', ['no_doc' => $item->no_dokumen])->row();
				if ($row && !empty($row->approved_on)) {
					$tgl_approve = $row->approved_on;
				}
				break;
			default:
				$tgl_approve = '';
				break;
		}
		return $tgl_approve;
	}

	public function print_cash($id)
	{
		$safeId = is_scalar($id) ? trim((string) $id) : '';
		$this->beginAudit(__FUNCTION__, array('document_id' => $safeId), array('document_id', 'jenis_pr', 'tipe', 'delegated_to', 'detail_count'));
		// Validate ID and fetch Direct_Payment_Record
		if (empty($id)) {
			$this->completeAudit('Cetak cash gagal: parameter ID kosong', 0, array('reason' => 'missing_id'));
			show_404();
			return;
		}

		$queriesOk = true;
		$get_data_cash = $this->db->get_where('tr_pr_non_po', ['no_non_po' => $id])->row();
		$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;

		if (empty($get_data_cash) && is_numeric($id)) {
			$get_data_cash = $this->db->get_where('tr_pr_non_po', ['id' => $id])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			if (!empty($get_data_cash)) {
				$id = $get_data_cash->no_non_po;
			}
		}

		if (empty($get_data_cash)) {
			// Cek apakah nomor dokumen ini sebenarnya adalah Direct Payment
			$check_dp = $this->db->get_where('tr_direct_payment', ['no_doc' => $id])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			if (!empty($check_dp) || strpos($id, 'DPM') === 0) {
				if (!$queriesOk) {
					$this->completeAudit('Gagal mencetak direct payment dari print_cash', 0, array('document_id' => (string) $id, 'reason' => 'query_failure'));
					return;
				}
				return $this->print_direct_payment($id);
			}
			$check_consultant = $this->consultant->get_where('kons_tr_kasbon_project_header', ['id' => $id])->row();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
			if (!empty($check_consultant)) {
				if (!$queriesOk) {
					$this->completeAudit('Gagal mencetak direct payment dari print_cash', 0, array('document_id' => (string) $id, 'reason' => 'query_failure'));
					return;
				}
				return $this->print_direct_payment($id);
			}
			$this->completeAudit('Data print cash tidak ditemukan', 0, array(
				'document_id' => (string) $id,
				'reason' => $queriesOk ? 'not_found' : 'query_failure',
			));
			show_404();
			return;
		}

		// Resolusi data PR berdasarkan jenis_pr
		$pr_header = null;
		$pr_details = [];
		$dept_name = '';
		$coa_display = '';
		$request_by = '';
		$bank_name = '';
		$bank_account_no = '';
		$bank_account_name = '';
		$doc_files = [];
		$created_by_user_id = '';

		if ($get_data_cash->jenis_pr == 'pr departemen') {
			// PR Departemen: rutin_non_planning_header & rutin_non_planning_detail
			$raw_header = $this->db->get_where('rutin_non_planning_header', ['no_pr' => $get_data_cash->no_pr])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			if (!empty($raw_header)) {
				$pr_header = (object)[
					'no_pr' => $get_data_cash->no_pr,
					'project_name' => !empty($raw_header->project_name) ? $raw_header->project_name : 'PR Departemen',
					'created_date' => !empty($raw_header->created_date) ? $raw_header->created_date : $get_data_cash->created_date,
					'app_2_date' => !empty($raw_header->app_2_date) ? $raw_header->app_2_date : '',
					'app_3_date' => !empty($raw_header->app_3_date) ? $raw_header->app_3_date : '',
					'created_by' => !empty($raw_header->created_by) ? $raw_header->created_by : $get_data_cash->created_by,
					'document' => !empty($raw_header->document) ? $raw_header->document : ''
				];

				$created_by_user_id = $pr_header->created_by;

				if (!empty($raw_header->bank_name)) $bank_name = $raw_header->bank_name;
				if (!empty($raw_header->bank_account_no)) $bank_account_no = $raw_header->bank_account_no;
				if (!empty($raw_header->bank_account_name)) $bank_account_name = $raw_header->bank_account_name;

				// COA
				if (!empty($raw_header->coa)) {
					$coa_row = $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $raw_header->coa])->row();
					$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
					if (!empty($coa_row)) {
						$coa_display = $coa_row->no_perkiraan . ' ' . $coa_row->nama;
					} else {
						$coa_display = $raw_header->coa;
					}
				}

				// Department dari id_dept
				if (!empty($raw_header->id_dept)) {
					$hris = $this->load->database('hris', true);
					$dept_row = $hris->get_where('departments', ['id' => $raw_header->id_dept])->row();
					$queriesOk = $this->auditDbStatus($hris) === 1 && $queriesOk;
					if (!empty($dept_row)) {
						$dept_name = $dept_row->name;
					}
				}
			}

			$pr_details = $this->db->get_where('rutin_non_planning_detail', ['no_pr' => $get_data_cash->no_pr])->result_array();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			if (empty($pr_details)) {
				$pr_details = [];
			}
		} elseif ($get_data_cash->jenis_pr == 'pr stok') {
			// PR Stok: material_planning_base_on_produksi & material_planning_base_on_produksi_detail
			$raw_header = $this->db->get_where('material_planning_base_on_produksi', ['no_pr' => $get_data_cash->no_pr])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			if (empty($raw_header)) {
				$raw_header = $this->db->get_where('material_planning_base_on_produksi', ['so_number' => $get_data_cash->no_pr])->row();
				$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			}

			if (!empty($raw_header)) {
				$pr_header = (object)[
					'no_pr' => $get_data_cash->no_pr,
					'project_name' => !empty($raw_header->project) ? $raw_header->project : 'Pengisian Stok Internal',
					'created_date' => !empty($raw_header->created_date) ? $raw_header->created_date : $get_data_cash->created_date,
					'app_2_date' => !empty($raw_header->app_2_date) ? $raw_header->app_2_date : '',
					'app_3_date' => !empty($raw_header->app_3_date) ? $raw_header->app_3_date : '',
					'created_by' => !empty($raw_header->created_by) ? $raw_header->created_by : $get_data_cash->created_by,
					'document' => ''
				];

				$created_by_user_id = $pr_header->created_by;
				$so_num = !empty($raw_header->so_number) ? $raw_header->so_number : $get_data_cash->no_pr;

				$this->db->select('a.*,
					IF(b.stock_name IS NOT NULL AND b.stock_name != "", b.stock_name, IF(m.nama IS NOT NULL, m.nama, a.id_material)) as nm_barang,
					IF(b.spec IS NOT NULL AND b.spec != "", b.spec, "") as spec,
					IF(a.propose_purchase > 0, a.propose_purchase, a.qty_order) as qty,
					a.price_ref as harga,
					a.note as keterangan,
					b.no_coa,
					b.nm_coa
				');
				$this->db->from('material_planning_base_on_produksi_detail a');
				$this->db->join('accessories b', 'b.id = a.id_material', 'left');
				$this->db->join('new_inventory_4 m', 'm.code_lv4 = a.id_material', 'left');
				$this->db->where('a.so_number', $so_num);
				$stok_details = $this->db->get()->result_array();
				$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;

				foreach ($stok_details as $sd) {
					$pr_details[] = [
						'nm_barang' => $sd['nm_barang'],
						'spec' => $sd['spec'],
						'qty' => $sd['qty'],
						'harga' => $sd['harga'],
						'tanggal' => !empty($raw_header->tgl_dibutuhkan) ? $raw_header->tgl_dibutuhkan : (!empty($sd['app_date']) ? $sd['app_date'] : $get_data_cash->created_date),
						'keterangan' => $sd['keterangan'] ?? ''
					];

					if (empty($coa_display) && !empty($sd['no_coa'])) {
						$coa_display = $sd['no_coa'] . ' ' . ($sd['nm_coa'] ?? '');
					}
				}
			}
		} elseif ($get_data_cash->jenis_pr == 'pr asset') {
			// PR Asset: tran_pr_header & tran_pr_detail
			$raw_header = $this->db->get_where('tran_pr_header', ['no_pr' => $get_data_cash->no_pr])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			if (!empty($raw_header)) {
				$pr_header = (object)[
					'no_pr' => $get_data_cash->no_pr,
					'project_name' => !empty($raw_header->category) ? $raw_header->category : 'Pengadaan Asset',
					'created_date' => !empty($raw_header->created_date) ? $raw_header->created_date : $get_data_cash->created_date,
					'app_2_date' => !empty($raw_header->app_date_2) ? $raw_header->app_date_2 : '',
					'app_3_date' => !empty($raw_header->app_date_3) ? $raw_header->app_date_3 : '',
					'created_by' => !empty($raw_header->created_by) ? $raw_header->created_by : $get_data_cash->created_by,
					'document' => !empty($raw_header->dokumen_pendukung) ? $raw_header->dokumen_pendukung : ''
				];

				$created_by_user_id = $pr_header->created_by;

				if (!empty($raw_header->dokumen_pendukung)) {
					$doc_files[] = 'assets/pr/' . $raw_header->dokumen_pendukung;
				}

				if (!empty($raw_header->no_coa)) {
					$coa_display = $raw_header->no_coa . ' ' . (!empty($raw_header->nm_coa) ? $raw_header->nm_coa : '');
				}

				$asset_details = $this->db->get_where('tran_pr_detail', ['no_pr' => $get_data_cash->no_pr])->result_array();
				$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
				foreach ($asset_details as $ad) {
					$pr_details[] = [
						'nm_barang' => $ad['nm_barang'],
						'spec' => $ad['spec'],
						'qty' => $ad['qty'],
						'harga' => $ad['nilai_pr'],
						'tanggal' => !empty($ad['tgl_dibutuhkan']) ? $ad['tgl_dibutuhkan'] : $ad['tgl_pr'],
						'keterangan' => $ad['info'] ?? ''
					];
				}
			}
		}

		// Fallback header jika belum terbentuk
		if (empty($pr_header)) {
			$get_v_req_payment = $this->db->get_where('v_request_payment', ['no_dokumen' => $id])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			$pr_header = (object)[
				'no_pr' => !empty($get_data_cash->no_pr) ? $get_data_cash->no_pr : $id,
				'project_name' => !empty($get_v_req_payment->keperluan) ? $get_v_req_payment->keperluan : 'Pembelian Cash',
				'created_date' => !empty($get_data_cash->created_date) ? $get_data_cash->created_date : date('Y-m-d'),
				'app_2_date' => '',
				'app_3_date' => !empty($get_data_cash->approved_date) ? $get_data_cash->approved_date : '',
				'created_by' => !empty($get_data_cash->created_by) ? $get_data_cash->created_by : '',
				'document' => ''
			];
			$created_by_user_id = $pr_header->created_by;
		}

		// Fallback rincian jika pr_details kosong
		if (empty($pr_details)) {
			$get_v_req_payment = $this->db->get_where('v_request_payment', ['no_dokumen' => $id])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			$keperluan_text = !empty($get_v_req_payment->keperluan) ? $get_v_req_payment->keperluan : ('Pembelian Cash ' . $get_data_cash->no_pr);
			$pr_details[] = [
				'nm_barang' => $keperluan_text,
				'spec' => '-',
				'qty' => 1,
				'harga' => $get_data_cash->total_pr,
				'tanggal' => !empty($get_data_cash->created_date) ? $get_data_cash->created_date : date('Y-m-d'),
				'keterangan' => $get_data_cash->no_non_po
			];
		}

		// Resolusi request_by & dept_name jika belum terisi
		if (empty($created_by_user_id)) {
			$created_by_user_id = $get_data_cash->created_by;
		}

		if (!empty($created_by_user_id)) {
			$user_row = $this->db->get_where('users', ['id_user' => $created_by_user_id])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			if (empty($user_row)) {
				$user_row = $this->db->get_where('users', ['username' => $created_by_user_id])->row();
				$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			}
			if (!empty($user_row)) {
				if (empty($request_by) && !empty($user_row->nm_lengkap)) {
					$request_by = $user_row->nm_lengkap;
				}
				if (empty($dept_name) && !empty($user_row->department_id)) {
					$hris = $this->load->database('hris', true);
					$dept_row = $hris->get_where('departments', ['id' => $user_row->department_id])->row();
					$queriesOk = $this->auditDbStatus($hris) === 1 && $queriesOk;
					if (!empty($dept_row) && !empty($dept_row->name)) {
						$dept_name = $dept_row->name;
					}
				}
			}
		}

		if (empty($request_by) && !empty($get_data_cash->nm_pic)) {
			$request_by = $get_data_cash->nm_pic;
		}

		$data = [
			'title' => 'Pengajuan Direct Payment',
			'data_pr' => $get_data_cash,
			'pr_header' => $pr_header,
			'pr_details' => $pr_details,
			'dept_name' => $dept_name,
			'coa_display' => $coa_display,
			'request_by' => $request_by,
			'bank_name' => $bank_name,
			'bank_account_no' => $bank_account_no,
			'bank_account_name' => $bank_account_name,
			'doc_files' => $doc_files
		];

		try {
			$this->load->view('print_cash', $data);
		} catch (Throwable $e) {
			$this->completeAudit('Gagal merender print cash', 0, array(
				'document_id' => (string) $id,
				'jenis_pr' => (string) ($get_data_cash->jenis_pr ?? ''),
				'detail_count' => count($pr_details),
				'reason' => 'render_exception',
			));
			throw $e;
		}
		$this->completeAudit(
			$queriesOk ? 'Mencetak dokumen cash' : 'Gagal mencetak dokumen cash',
			$queriesOk ? 1 : 0,
			array_merge(
				array(
					'document_id' => (string) $id,
					'jenis_pr' => (string) ($get_data_cash->jenis_pr ?? ''),
					'detail_count' => count($pr_details),
				),
				$queriesOk ? array('outcome' => 'printed') : array('reason' => 'query_failure')
			)
		);
	}

	public function print_direct_payment($id)
	{
		$id = urldecode((string) $id);
		$id = str_replace('|', '/', $id);
		$this->beginAudit(__FUNCTION__, array('document_id' => trim((string) $id)), array('document_id', 'jenis_pr', 'tipe', 'delegated_to', 'detail_count'));
		if (trim((string) $id) === '') {
			$this->completeAudit('Cetak direct payment gagal: parameter ID kosong', 0, array('reason' => 'missing_id'));
			show_404();
			return;
		}

		$queriesOk = true;
		// Resolve jika $id berupa numeric ID (dari tabel tr_direct_payment atau tr_pr_non_po)
		if (is_numeric($id)) {
			$dp_record = $this->db->get_where('tr_direct_payment', ['id' => $id])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			if (!empty($dp_record) && !empty($dp_record->no_doc)) {
				$id = $dp_record->no_doc;
			} else {
				$cash_record = $this->db->get_where('tr_pr_non_po', ['id' => $id])->row();
				$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
				if (!empty($cash_record) && !empty($cash_record->no_non_po)) {
					$id = $cash_record->no_non_po;
				}
			}
		}

		// Jika nomor dokumen ini sebenarnya adalah Cash (tr_pr_non_po), alihkan ke print_cash
		$check_cash = $this->db->get_where('tr_pr_non_po', ['no_non_po' => $id])->row();
		$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
		if (!empty($check_cash)) {
			if (!$queriesOk) {
				$this->completeAudit('Gagal mencetak cash dari print_direct_payment', 0, array('document_id' => (string) $id, 'reason' => 'query_failure'));
				return;
			}
			return $this->print_cash($id);
		}

		// Cek apakah dokumen ini ada di tr_direct_payment
		$check_tr_dp = $this->db->get_where('tr_direct_payment', ['no_doc' => $id])->row();
		$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
		if (empty($check_tr_dp) && is_numeric($id)) {
			$check_tr_dp = $this->db->get_where('tr_direct_payment', ['id' => $id])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
		}
		if (empty($check_tr_dp)) {
			$check_tr_dp = $this->db->get_where('tr_direct_payment', ['ids' => $id])->row();
			$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
		}

		$get_kasbon_header = $this->consultant->get_where('kons_tr_kasbon_project_header', array('id' => $id))->row();
		$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
		if (empty($get_kasbon_header) && !empty($check_tr_dp) && !empty($check_tr_dp->ids)) {
			$get_kasbon_header = $this->consultant->get_where('kons_tr_kasbon_project_header', array('id' => $check_tr_dp->ids))->row();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
		}
		if (empty($get_kasbon_header)) {
			$get_kasbon_header = $this->consultant->get_where('kons_tr_kasbon_project_header', array('no_kasbon' => $id))->row();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
			if (!empty($get_kasbon_header)) {
				$id = $get_kasbon_header->id;
			}
		}

		if (!empty($get_kasbon_header)) {
			$id_spk_penawaran = $get_kasbon_header->id_spk_penawaran;
			if (empty($id_spk_penawaran) && !empty($check_tr_dp) && !empty($check_tr_dp->id_spk_penawaran)) {
				$id_spk_penawaran = $check_tr_dp->id_spk_penawaran;
			}

			$get_spk_penawaran = $this->consultant->get_where('kons_tr_spk_penawaran', array('id_spk_penawaran' => $id_spk_penawaran))->row();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;

			$this->consultant->select('a.id_spk_penawaran, a.nm_project_leader, a.nm_sales, a.nm_customer, a.waktu_from, a.waktu_to, a.address as alamat, b.nm_paket');
			$this->consultant->from('kons_tr_spk_penawaran a');
			$this->consultant->join('kons_master_konsultasi_header b', 'b.id_konsultasi_h = a.id_project', 'left');
			$this->consultant->where('a.id_spk_penawaran', $id_spk_penawaran);
			$get_spk_penawaran = $this->consultant->get()->row();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;

			$tipe = '';
			if ($get_kasbon_header->tipe == '1') {
				$tipe = 'Direct Payment Subcont';
			}
			if ($get_kasbon_header->tipe == '2') {
				$tipe = 'Direct Payment Akomodasi';
			}
			if ($get_kasbon_header->tipe == '3') {
				$tipe = 'Direct Payment Others';
			}
			if ($get_kasbon_header->tipe == '4') {
				$tipe = 'Direct Payment Lab';
			}
			if ($get_kasbon_header->tipe == '5') {
				$tipe = 'Direct Payment Subcont Tenaga Ahli';
			}
			if ($get_kasbon_header->tipe == '6') {
				$tipe = 'Direct Payment Subcont Perusahaan';
			}

			// ============================================================
			// FIX: Real-time Sisa Qty & Sisa Budget Calculation
			// Issue: Snapshot (aktual_terpakai, sisa_budget) gives wrong values
			// when multiple kasbons exist for the same item in same SPK
			// Solution: Calculate real-time by querying all other kasbons
			// ============================================================

			// [START] KASBON SUBCONT - Real-time calculation
			$this->consultant->select('a.*,
				(a.qty_estimasi - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_subcont b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_aktifitas = a.id_aktifitas
					AND b.id_spk_budgeting = a.id_spk_budgeting
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_subcont b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_aktifitas = a.id_aktifitas
					AND b.id_spk_budgeting = a.id_spk_budgeting
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_subcont a');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_subcont = $this->consultant->get()->result();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
			// [END] KASBON SUBCONT

			// [START] KASBON AKOMODASI - Real-time calculation (with qty_budget_tambahan & budget_tambahan)
			$this->consultant->select('a.*, b.keterangan,
				(a.qty_estimasi + COALESCE(a.qty_budget_tambahan, 0) - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_akomodasi b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_akomodasi = a.id_akomodasi
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi + COALESCE(a.budget_tambahan, 0) - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_akomodasi b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_akomodasi = a.id_akomodasi
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_akomodasi a');
			$this->consultant->join('kons_tr_penawaran_akomodasi b', 'b.id = a.id_akomodasi', 'left');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_akomodasi = $this->consultant->get()->result();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
			// [END] KASBON AKOMODASI

			// [START] KASBON OTHERS - Real-time calculation
			$this->consultant->select('a.*, b.keterangan,
				(a.qty_estimasi - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_others b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_others = a.id_others
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_others b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_others = a.id_others
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_others a');
			$this->consultant->join('kons_tr_penawaran_others b', 'b.id = a.id_others', 'left');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_others = $this->consultant->get()->result();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
			// [END] KASBON OTHERS

			// [START] KASBON LAB - Real-time calculation
			$this->consultant->select('a.*, b.keterangan,
				(a.qty_estimasi - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_lab b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_lab = a.id_lab
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_lab b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_lab = a.id_lab
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_lab a');
			$this->consultant->join('kons_tr_penawaran_lab b', 'b.id = a.id_lab', 'left');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_lab = $this->consultant->get()->result();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
			// [END] KASBON LAB

			// [START] KASBON SUBCONT TENAGA AHLI - Real-time calculation
			$this->consultant->select('a.*, b.keterangan,
				(a.qty_estimasi - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_subcont_tenaga_ahli b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_subcont = a.id_subcont
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_subcont_tenaga_ahli b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_subcont = a.id_subcont
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_subcont_tenaga_ahli a');
			$this->consultant->join('kons_tr_penawaran_subcont_tenaga_ahli b', 'b.id = a.id_subcont', 'left');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_subcont_tenaga_ahli = $this->consultant->get()->result();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
			// [END] KASBON SUBCONT TENAGA AHLI

			// [START] KASBON SUBCONT PERUSAHAAN - Real-time calculation
			$this->consultant->select('a.*, b.keterangan,
				(a.qty_estimasi - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_subcont_perusahaan b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_subcont = a.id_subcont
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_subcont_perusahaan b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_subcont = a.id_subcont
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_subcont_perusahaan a');
			$this->consultant->join('kons_tr_penawaran_subcont_perusahaan b', 'b.id = a.id_subcont', 'left');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_subcont_perusahaan = $this->consultant->get()->result();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
			// [END] KASBON SUBCONT PERUSAHAAN

			$get_request_payment = $this->consultant->get_where('request_payment', array('no_doc' => $id))->row();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
			if (empty($get_request_payment)) {
				$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $id))->row();
				$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			}

			$tgl_approve_dir = !empty($get_request_payment) && !empty($get_request_payment->created_on)
				? $get_request_payment->created_on
				: (!empty($get_kasbon_header->approved_date) ? $get_kasbon_header->approved_date : '');
			$tgl_app_direktur_formatted = (!empty($tgl_approve_dir) && $tgl_approve_dir != '0000-00-00 00:00:00') ? date('d F Y', strtotime($tgl_approve_dir)) : '-';

			// Resolusi nama pembuat & pengetahu (hardcode Imanuel Iman)
			$nm_created_by = '-';
			$created_by_val = !empty($get_kasbon_header->created_by) ? $get_kasbon_header->created_by : '';
			if (!empty($created_by_val)) {
				$user_create = $this->consultant->query("SELECT nm_lengkap FROM users WHERE id_user = '" . $this->consultant->escape_str($created_by_val) . "' OR username = '" . $this->consultant->escape_str($created_by_val) . "'")->row();
				$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
				if (empty($user_create)) {
					$user_create = $this->db->query("SELECT nm_lengkap FROM users WHERE id_user = '" . $this->db->escape_str($created_by_val) . "' OR username = '" . $this->db->escape_str($created_by_val) . "'")->row();
					$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
				}
				$nm_created_by = !empty($user_create->nm_lengkap) ? $user_create->nm_lengkap : $created_by_val;
			}

			$nm_approved_by = 'Imanuel Iman';
			$tgl_created = ($tgl_app_direktur_formatted != '-') ? $tgl_app_direktur_formatted : (!empty($get_kasbon_header->created_date) ? date('d F Y', strtotime($get_kasbon_header->created_date)) : (!empty($get_kasbon_header->tgl_pengajuan) ? date('d F Y', strtotime($get_kasbon_header->tgl_pengajuan)) : '-'));
			$tgl_approved = ($tgl_app_direktur_formatted != '-') ? $tgl_app_direktur_formatted : (!empty($get_kasbon_header->approved_date) ? date('d F Y', strtotime($get_kasbon_header->approved_date)) : '-');

			$data = [
				'id' => $id,
				'id_spk_penawaran' => $id_spk_penawaran,
				'data_spk_penawaran' => $get_spk_penawaran,
				'data_kasbon_header' => $get_kasbon_header,
				'data_kasbon_subcont' => $get_kasbon_subcont,
				'data_kasbon_akomodasi' => $get_kasbon_akomodasi,
				'data_kasbon_others' => $get_kasbon_others,
				'data_kasbon_lab' => $get_kasbon_lab,
				'data_kasbon_subcont_tenaga_ahli' => $get_kasbon_subcont_tenaga_ahli,
				'data_kasbon_subcont_perusahaan' => $get_kasbon_subcont_perusahaan,
				'tipe' => $tipe,
				'tgl_approve_direktur' => $tgl_approve_dir,
				'nm_created_by' => $nm_created_by,
				'tgl_created' => $tgl_created,
				'nm_approved_by' => $nm_approved_by,
				'tgl_approved' => $tgl_approved
			];
		} else {
			$this->consultant->select('a.*, b.id_spk_penawaran');
			$this->consultant->from('kons_tr_expense_report_project_header a');
			$this->consultant->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
			$this->consultant->where('a.id', $id);
			$get_expense = $this->consultant->get()->row();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;

			if (empty($get_expense)) {
				$this->completeAudit('Data print direct payment tidak ditemukan', 0, array(
					'document_id' => (string) $id,
					'reason' => $queriesOk ? 'not_found' : 'query_failure',
				));
				show_404();
				return;
			}

			$id_spk_penawaran = $get_expense->id_spk_penawaran;

			$get_spk_penawaran = $this->consultant->get_where('kons_tr_spk_penawaran', array('id_spk_penawaran' => $id_spk_penawaran))->row();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;

			$this->consultant->select('a.id_spk_penawaran, a.nm_project_leader, a.nm_sales, a.nm_customer, a.waktu_from, a.waktu_to, a.address as alamat, b.nm_paket');
			$this->consultant->from('kons_tr_spk_penawaran a');
			$this->consultant->join('kons_master_konsultasi_header b', 'b.id_konsultasi_h = a.id_project', 'left');
			$this->consultant->where('a.id_spk_penawaran', $id_spk_penawaran);
			$get_spk_penawaran = $this->consultant->get()->row();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;

			$tipe = 'Expense';

			$get_expense_detail = $this->consultant->get_where('kons_tr_expense_report_project_detail', array('id_header_expense' => $id))->result();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;

			$list_detail_expense_detail = [];
			foreach ($get_expense_detail as $item_expense_detail) :
				if ($item_expense_detail->tipe == '1') {
					$get_spk_budgeting = $this->consultant->get_where('kons_tr_spk_budgeting_aktifitas', array('id' => $item_expense_detail->id_detail_kasbon))->row();
					$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
					$get_kasbon = $this->consultant->get_where('kons_tr_kasbon_project_subcont', array('id_spk_budgeting' => $item_expense_detail->id_spk_budgeting, 'id_aktifitas' => $get_spk_budgeting->id_aktifitas))->row();
					$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;

					$list_detail_expense_detail[$item_expense_detail->id] = [
						'nama_expense' => $get_spk_budgeting->nm_aktifitas,
						'qty_kasbon' => $get_kasbon->qty_pengajuan,
						'nominal_kasbon' => $get_kasbon->nominal_pengajuan,
						'qty_expense' => $item_expense_detail->qty_expense,
						'nominal_expense' => $item_expense_detail->nominal_expense
					];
				}
				if ($item_expense_detail->tipe == '2') {
					$get_spk_budgeting = $this->consultant->get_where('kons_tr_spk_budgeting_akomodasi', array('id' => $item_expense_detail->id_detail_kasbon))->row();
					$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
					$get_kasbon = $this->consultant->get_where('kons_tr_kasbon_project_akomodasi', array('id_spk_budgeting' => $get_spk_budgeting->id_spk_budgeting, 'id_akomodasi' => $item_expense_detail->id_akomodasi))->row();
					$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;

					$list_detail_expense_detail[$item_expense_detail->id] = [
						'nama_expense' => $get_spk_budgeting->nm_item,
						'qty_kasbon' => $get_kasbon->qty_pengajuan,
						'nominal_kasbon' => $get_kasbon->nominal_pengajuan,
						'qty_expense' => $item_expense_detail->qty_expense,
						'nominal_expense' => $item_expense_detail->nominal_expense
					];
				}
				if ($item_expense_detail->tipe == '3') {
					$get_spk_budgeting = $this->consultant->get_where('kons_tr_spk_budgeting_others', array('id' => $item_expense_detail->id_detail_kasbon))->row();
					$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
					$get_kasbon = $this->consultant->get_where('kons_tr_kasbon_project_others', array('id_spk_budgeting' => $get_spk_budgeting->id_spk_budgeting, 'id_others' => $item_expense_detail->id_others))->row();
					$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;

					$list_detail_expense_detail[$item_expense_detail->id] = [
						'nama_expense' => $get_spk_budgeting->nm_item,
						'qty_kasbon' => $get_kasbon->qty_pengajuan,
						'nominal_kasbon' => $get_kasbon->nominal_pengajuan,
						'qty_expense' => $item_expense_detail->qty_expense,
						'nominal_expense' => $item_expense_detail->nominal_expense
					];
				}
			endforeach;


			$title_expense = '';
			if ($get_expense->tipe == '1') {
				$title_expense = 'Expense Subcont';
			}
			if ($get_expense->tipe == '2') {
				$title_expense = 'Expense Akomodasi';
			}
			if ($get_expense->tipe == '3') {
				$title_expense = 'Expense Others';
			}
			if ($get_expense->tipe == '4') {
				$title_expense = 'Expense Lab';
			}

			$this->consultant->select('a.*');
			$this->consultant->from('kons_tr_kasbon_project_header a');
			$this->consultant->join('kons_tr_expense_report_project_header b', 'b.id_header = a.id');
			$this->consultant->where('b.id', $id);
			$get_kasbon = $this->consultant->get()->row();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;

			$get_request_payment = $this->consultant->get_where('request_payment', array('no_doc' => $id))->row();
			$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
			if (empty($get_request_payment)) {
				$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $id))->row();
				$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
			}

			$tgl_approve_dir = !empty($get_request_payment) && !empty($get_request_payment->created_on)
				? $get_request_payment->created_on
				: (!empty($get_kasbon->approved_date) ? $get_kasbon->approved_date : '');
			$tgl_app_direktur_formatted = (!empty($tgl_approve_dir) && $tgl_approve_dir != '0000-00-00 00:00:00') ? date('d F Y', strtotime($tgl_approve_dir)) : '-';

			// Resolusi nama pembuat & pengetahu (hardcode Imanuel Iman)
			$nm_created_by = '-';
			$created_by_val = !empty($get_kasbon->created_by) ? $get_kasbon->created_by : (!empty($get_expense->created_by) ? $get_expense->created_by : '');
			if (!empty($created_by_val)) {
				$user_create = $this->consultant->query("SELECT nm_lengkap FROM users WHERE id_user = '" . $this->consultant->escape_str($created_by_val) . "' OR username = '" . $this->consultant->escape_str($created_by_val) . "'")->row();
				$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;
				if (empty($user_create)) {
					$user_create = $this->db->query("SELECT nm_lengkap FROM users WHERE id_user = '" . $this->db->escape_str($created_by_val) . "' OR username = '" . $this->db->escape_str($created_by_val) . "'")->row();
					$queriesOk = $this->auditReadStatus() === 1 && $queriesOk;
				}
				$nm_created_by = !empty($user_create->nm_lengkap) ? $user_create->nm_lengkap : $created_by_val;
			}

			$nm_approved_by = 'Imanuel Iman';
			$tgl_created = ($tgl_app_direktur_formatted != '-') ? $tgl_app_direktur_formatted : (!empty($get_kasbon->created_date) ? date('d F Y', strtotime($get_kasbon->created_date)) : (!empty($get_kasbon->tgl_pengajuan) ? date('d F Y', strtotime($get_kasbon->tgl_pengajuan)) : '-'));
			$tgl_approved = ($tgl_app_direktur_formatted != '-') ? $tgl_app_direktur_formatted : (!empty($get_kasbon->approved_date) ? date('d F Y', strtotime($get_kasbon->approved_date)) : '-');

			$data = [
				'id' => $id,
				'id_spk_penawaran' => $id_spk_penawaran,
				'data_spk_penawaran' => $get_spk_penawaran,
				'list_expense_detail' => $get_expense_detail,
				'data_kasbon_header' => $get_kasbon,
				'tipe' => $tipe,
				'title_expense' => $title_expense,
				'list_detail_expense_detail' => $list_detail_expense_detail,
				'tgl_approve_direktur' => $tgl_approve_dir,
				'nm_created_by' => $nm_created_by,
				'tgl_created' => $tgl_created,
				'nm_approved_by' => $nm_approved_by,
				'tgl_approved' => $tgl_approved
			];
		}

		$get_request_payment = $this->consultant->get_where('request_payment', array('no_doc' => $id))->row();
		$queriesOk = $this->auditDbStatus($this->consultant) === 1 && $queriesOk;

		$today = date('l, d F Y [H:i:s]');

		try {
			// $this->load->library(array('Mpdf'));
			$mpdf = new Mpdf();
			// $mpdf->SetImportUse();
			$mpdf->RestartDocTemplate();
			$show = $this->template->load_view('print_direct_payment', $data);

			$footer = 'Printed by : ' . ucfirst(strtolower($this->auth->user_name())) . ', ' . $today . ' / ' . $id . '';
			// $mpdf->SetWatermarkText('ORI Group');
			$mpdf->showWatermarkText = true;
			$mpdf->SetTitle($id . "/" . date('ymdhis'));
			$mpdf->AddPage();
			$mpdf->SetFooter($footer);
			$mpdf->WriteHTML($show);

			if (!empty($check_tr_dp) && !empty($id_spk_penawaran)) {
				$spk_penawaran_data = $this->_get_spk_penawaran_data($id_spk_penawaran, $queriesOk);
				if (!empty($spk_penawaran_data)) {
					$show_spk = $this->template->load_view('print_spk_penawaran', $spk_penawaran_data);
					if (empty($show_spk)) {
						$show_spk = $this->load->view('print_spk_penawaran', $spk_penawaran_data, true);
					}
					$mpdf->AddPage();
					$mpdf->WriteHTML($show_spk);
				}
			}

			$clean_filename = trim(str_replace(['/', '\\'], '-', $id)) . '_' . date('ymdhis') . '.pdf';
			$mpdf->Output($clean_filename, 'I');
		} catch (Throwable $e) {
			$this->completeAudit('Gagal merender print direct payment', 0, array(
				'document_id' => (string) $id,
				'tipe' => (string) $tipe,
				'reason' => 'render_exception',
			));
			throw $e;
		}
		$this->completeAudit(
			$queriesOk ? 'Mencetak direct payment' : 'Gagal mencetak direct payment',
			$queriesOk ? 1 : 0,
			array_merge(
				array(
					'document_id' => (string) $id,
					'tipe' => (string) $tipe,
				),
				$queriesOk ? array('outcome' => 'printed') : array('reason' => 'query_failure')
			)
		);
	}

	public function print_kasbon($id)
	{
		$id = urldecode((string) $id);
		$id = str_replace('|', '/', $id);
		$this->beginAudit('print_kasbon', array('document_id' => (string) $id), array('document_id', 'id_spk_penawaran', 'tipe'));
		if (empty($id)) {
			$this->completeAudit('Cetak kasbon gagal: parameter ID kosong', 0, array('reason' => 'missing_id'));
			show_404();
			return;
		}
		$queriesOk = true;

		// Cek apakah data ini adalah kasbon konsultan yang memiliki no_kasbon_consultant di tr_kasbon
		$check_tr_kasbon = $this->db->get_where('tr_kasbon', ['no_kasbon_consultant' => $id])->row();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->db);
		if (empty($check_tr_kasbon)) {
			$check_tr_kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $id])->row();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->db);
		}
		$is_consultant_kasbon = (!empty($check_tr_kasbon) && !empty($check_tr_kasbon->no_kasbon_consultant));

		$get_kasbon_header = $this->consultant->get_where('kons_tr_kasbon_project_header', array('id' => $id))->row();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
		if (empty($get_kasbon_header) && !empty($check_tr_kasbon) && !empty($check_tr_kasbon->no_kasbon_consultant)) {
			$get_kasbon_header = $this->consultant->get_where('kons_tr_kasbon_project_header', array('id' => $check_tr_kasbon->no_kasbon_consultant))->row();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
			if (!empty($get_kasbon_header)) {
				$id = $check_tr_kasbon->no_kasbon_consultant;
			}
		}

		if (!empty($get_kasbon_header)) {
			$id_spk_penawaran = $get_kasbon_header->id_spk_penawaran;

			$get_spk_penawaran = $this->consultant->get_where('kons_tr_spk_penawaran', array('id_spk_penawaran' => $id_spk_penawaran))->row();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

			$this->consultant->select('a.id_spk_penawaran, a.nm_project_leader, a.nm_sales, a.nm_customer, a.waktu_from, a.waktu_to, a.address as alamat, b.nm_paket');
			$this->consultant->from('kons_tr_spk_penawaran a');
			$this->consultant->join('kons_master_konsultasi_header b', 'b.id_konsultasi_h = a.id_project', 'left');
			$this->consultant->where('a.id_spk_penawaran', $id_spk_penawaran);
			$get_spk_penawaran = $this->consultant->get()->row();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

			$tipe = '';
			if ($get_kasbon_header->tipe == '1') {
				$tipe = 'Kasbon Subcont';
			}
			if ($get_kasbon_header->tipe == '2') {
				$tipe = 'Kasbon Akomodasi';
			}
			if ($get_kasbon_header->tipe == '3') {
				$tipe = 'Kasbon Others';
			}
			if ($get_kasbon_header->tipe == '4') {
				$tipe = 'Kasbon Lab';
			}
			if ($get_kasbon_header->tipe == '5') {
				$tipe = 'Kasbon Subcont Tenaga Ahli';
			}
			if ($get_kasbon_header->tipe == '6') {
				$tipe = 'Kasbon Subcont Perusahaan';
			}

			// ============================================================
			// FIX: Real-time Sisa Qty & Sisa Budget Calculation
			// Issue: Snapshot (aktual_terpakai, sisa_budget) gives wrong values
			// when multiple kasbons exist for the same item in same SPK
			// Solution: Calculate real-time by querying all other kasbons
			// ============================================================

			// [START] KASBON SUBCONT - Real-time calculation
			$this->consultant->select('a.*,
				(a.qty_estimasi - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_subcont b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_aktifitas = a.id_aktifitas
					AND b.id_spk_budgeting = a.id_spk_budgeting
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_subcont b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_aktifitas = a.id_aktifitas
					AND b.id_spk_budgeting = a.id_spk_budgeting
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_subcont a');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_subcont = $this->consultant->get()->result();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
			// [END] KASBON SUBCONT

			// [START] KASBON AKOMODASI - Real-time calculation (with qty_budget_tambahan & budget_tambahan)
			$this->consultant->select('a.*, b.keterangan,
				(a.qty_estimasi + COALESCE(a.qty_budget_tambahan, 0) - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_akomodasi b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_akomodasi = a.id_akomodasi
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi + COALESCE(a.budget_tambahan, 0) - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_akomodasi b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_akomodasi = a.id_akomodasi
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_akomodasi a');
			$this->consultant->join('kons_tr_penawaran_akomodasi b', 'b.id = a.id_akomodasi', 'left');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_akomodasi = $this->consultant->get()->result();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
			// [END] KASBON AKOMODASI

			// [START] KASBON OTHERS - Real-time calculation
			$this->consultant->select('a.*, b.keterangan,
				(a.qty_estimasi - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_others b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_others = a.id_others
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_others b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_others = a.id_others
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_others a');
			$this->consultant->join('kons_tr_penawaran_others b', 'b.id = a.id_others', 'left');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_others = $this->consultant->get()->result();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
			// [END] KASBON OTHERS

			// [START] KASBON LAB - Real-time calculation
			$this->consultant->select('a.*, b.keterangan,
				(a.qty_estimasi - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_lab b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_lab = a.id_lab
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_lab b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_lab = a.id_lab
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_lab a');
			$this->consultant->join('kons_tr_penawaran_lab b', 'b.id = a.id_lab', 'left');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_lab = $this->consultant->get()->result();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
			// [END] KASBON LAB

			// [START] KASBON SUBCONT TENAGA AHLI - Real-time calculation
			$this->consultant->select('a.*, b.keterangan,
				(a.qty_estimasi - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_subcont_tenaga_ahli b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_subcont = a.id_subcont
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_subcont_tenaga_ahli b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_subcont = a.id_subcont
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_subcont_tenaga_ahli a');
			$this->consultant->join('kons_tr_penawaran_subcont_tenaga_ahli b', 'b.id = a.id_subcont', 'left');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_subcont_tenaga_ahli = $this->consultant->get()->result();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
			// [END] KASBON SUBCONT TENAGA AHLI

			// [START] KASBON SUBCONT PERUSAHAAN - Real-time calculation
			$this->consultant->select('a.*, b.keterangan,
				(a.qty_estimasi - COALESCE(
					(SELECT SUM(b.qty_pengajuan)
					FROM kons_tr_kasbon_project_subcont_perusahaan b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_subcont = a.id_subcont
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.qty_pengajuan) as sisa_qty_realtime,
				(a.total_budget_estimasi - COALESCE(
					(SELECT SUM(b.total_pengajuan)
					FROM kons_tr_kasbon_project_subcont_perusahaan b
					JOIN kons_tr_kasbon_project_header h ON h.id = b.id_header
					WHERE b.id_subcont = a.id_subcont
					AND h.id_spk_penawaran = "' . $id_spk_penawaran . '"
					AND b.id_header != a.id_header
					), 0) - a.total_pengajuan) as sisa_budget_realtime
			');
			$this->consultant->from('kons_tr_kasbon_project_subcont_perusahaan a');
			$this->consultant->join('kons_tr_penawaran_subcont_perusahaan b', 'b.id = a.id_subcont', 'left');
			$this->consultant->where('a.id_header', $id);
			$get_kasbon_subcont_perusahaan = $this->consultant->get()->result();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
			// [END] KASBON SUBCONT PERUSAHAAN

			$get_request_payment = $this->consultant->get_where('request_payment', array('no_doc' => $id))->row();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

			// Resolusi nama pembuat dari DBCNL (view tidak punya akses $this->consultant,
			// jadi resolve di controller agar kolom "Mengajukan" menampilkan nama, bukan id_user).
			$tgl_approve_dir_kb = !empty($get_request_payment) && !empty($get_request_payment->created_on) ? $get_request_payment->created_on : '';
			$tgl_app_dir_kb_fmt = (!empty($tgl_approve_dir_kb) && $tgl_approve_dir_kb != '0000-00-00 00:00:00') ? date('d F Y', strtotime($tgl_approve_dir_kb)) : '-';

			$nm_created_by = '-';
			$created_by_val = !empty($get_kasbon_header->created_by) ? $get_kasbon_header->created_by : '';
			if (!empty($created_by_val)) {
				$user_create = $this->consultant->query("SELECT nm_lengkap FROM users WHERE id_user = '" . $this->consultant->escape_str($created_by_val) . "' OR username = '" . $this->consultant->escape_str($created_by_val) . "'")->row();
				$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
				if (empty($user_create)) {
					$user_create = $this->db->query("SELECT nm_lengkap FROM users WHERE id_user = '" . $this->db->escape_str($created_by_val) . "' OR username = '" . $this->db->escape_str($created_by_val) . "'")->row();
					$queriesOk = $queriesOk && $this->auditDbStatus($this->db);
				}
				$nm_created_by = !empty($user_create->nm_lengkap) ? $user_create->nm_lengkap : $created_by_val;
			}

			$nm_approved_by = 'Imanuel Iman';
			$tgl_created = ($tgl_app_dir_kb_fmt != '-') ? $tgl_app_dir_kb_fmt : (!empty($get_kasbon_header->created_date) ? date('d F Y', strtotime($get_kasbon_header->created_date)) : (!empty($get_kasbon_header->tgl_pengajuan) ? date('d F Y', strtotime($get_kasbon_header->tgl_pengajuan)) : '-'));
			$tgl_approved = ($tgl_app_dir_kb_fmt != '-') ? $tgl_app_dir_kb_fmt : (!empty($get_kasbon_header->approved_date) ? date('d F Y', strtotime($get_kasbon_header->approved_date)) : '-');

			$data = [
				'id' => $id,
				'id_spk_penawaran' => $id_spk_penawaran,
				'data_spk_penawaran' => $get_spk_penawaran,
				'data_kasbon_header' => $get_kasbon_header,
				'data_kasbon_subcont' => $get_kasbon_subcont,
				'data_kasbon_akomodasi' => $get_kasbon_akomodasi,
				'data_kasbon_others' => $get_kasbon_others,
				'data_kasbon_lab' => $get_kasbon_lab,
				'data_kasbon_subcont_tenaga_ahli' => $get_kasbon_subcont_tenaga_ahli,
				'data_kasbon_subcont_perusahaan' => $get_kasbon_subcont_perusahaan,
				'tipe' => $tipe,
				'tgl_approve_direktur' => $tgl_approve_dir_kb,
				'nm_created_by' => $nm_created_by,
				'tgl_created' => $tgl_created,
				'nm_approved_by' => $nm_approved_by,
				'tgl_approved' => $tgl_approved
			];
		} else {
			$this->consultant->select('a.*, b.id_spk_penawaran');
			$this->consultant->from('kons_tr_expense_report_project_header a');
			$this->consultant->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
			$this->consultant->where('a.id', $id);
			$get_expense = $this->consultant->get()->row();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
			if (empty($get_expense)) {
				$this->completeAudit('Gagal mencetak kasbon', 0, array(
					'document_id' => (string) $id,
					'reason' => $queriesOk ? 'not_found' : 'query_failure',
				));
				show_404();
				return;
			}

			$id_spk_penawaran = $get_expense->id_spk_penawaran;

			$get_spk_penawaran = $this->consultant->get_where('kons_tr_spk_penawaran', array('id_spk_penawaran' => $id_spk_penawaran))->row();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

			$this->consultant->select('a.id_spk_penawaran, a.nm_project_leader, a.nm_sales, a.nm_customer, a.waktu_from, a.waktu_to, a.address as alamat, b.nm_paket');
			$this->consultant->from('kons_tr_spk_penawaran a');
			$this->consultant->join('kons_master_konsultasi_header b', 'b.id_konsultasi_h = a.id_project', 'left');
			$this->consultant->where('a.id_spk_penawaran', $id_spk_penawaran);
			$get_spk_penawaran = $this->consultant->get()->row();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

			$tipe = 'Expense';

			$get_expense_detail = $this->consultant->get_where('kons_tr_expense_report_project_detail', array('id_header_expense' => $id))->result();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

			$list_detail_expense_detail = [];
			foreach ($get_expense_detail as $item_expense_detail) :
				if ($item_expense_detail->tipe == '1') {
					$get_spk_budgeting = $this->consultant->get_where('kons_tr_spk_budgeting_aktifitas', array('id' => $item_expense_detail->id_detail_kasbon))->row();
					$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
					$get_kasbon = !empty($get_spk_budgeting)
						? $this->consultant->get_where('kons_tr_kasbon_project_subcont', array('id_spk_budgeting' => $item_expense_detail->id_spk_budgeting, 'id_aktifitas' => $get_spk_budgeting->id_aktifitas))->row()
						: null;
					if (!empty($get_spk_budgeting)) {
						$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
					}

					$list_detail_expense_detail[$item_expense_detail->id] = [
						'nama_expense' => !empty($get_spk_budgeting) ? $get_spk_budgeting->nm_aktifitas : '',
						'qty_kasbon' => !empty($get_kasbon) ? $get_kasbon->qty_pengajuan : 0,
						'nominal_kasbon' => !empty($get_kasbon) ? $get_kasbon->nominal_pengajuan : 0,
						'qty_expense' => $item_expense_detail->qty_expense,
						'nominal_expense' => $item_expense_detail->nominal_expense
					];
				}
				if ($item_expense_detail->tipe == '2') {
					$get_spk_budgeting = $this->consultant->get_where('kons_tr_spk_budgeting_akomodasi', array('id' => $item_expense_detail->id_detail_kasbon))->row();
					$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
					$get_kasbon = !empty($get_spk_budgeting)
						? $this->consultant->get_where('kons_tr_kasbon_project_akomodasi', array('id_spk_budgeting' => $get_spk_budgeting->id_spk_budgeting, 'id_akomodasi' => $item_expense_detail->id_akomodasi))->row()
						: null;
					if (!empty($get_spk_budgeting)) {
						$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
					}

					$list_detail_expense_detail[$item_expense_detail->id] = [
						'nama_expense' => !empty($get_spk_budgeting) ? $get_spk_budgeting->nm_item : '',
						'qty_kasbon' => !empty($get_kasbon) ? $get_kasbon->qty_pengajuan : 0,
						'nominal_kasbon' => !empty($get_kasbon) ? $get_kasbon->nominal_pengajuan : 0,
						'qty_expense' => $item_expense_detail->qty_expense,
						'nominal_expense' => $item_expense_detail->nominal_expense
					];
				}
				if ($item_expense_detail->tipe == '3') {
					$get_spk_budgeting = $this->consultant->get_where('kons_tr_spk_budgeting_others', array('id' => $item_expense_detail->id_detail_kasbon))->row();
					$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
					$get_kasbon = !empty($get_spk_budgeting)
						? $this->consultant->get_where('kons_tr_kasbon_project_others', array('id_spk_budgeting' => $get_spk_budgeting->id_spk_budgeting, 'id_others' => $item_expense_detail->id_others))->row()
						: null;
					if (!empty($get_spk_budgeting)) {
						$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
					}

					$list_detail_expense_detail[$item_expense_detail->id] = [
						'nama_expense' => !empty($get_spk_budgeting) ? $get_spk_budgeting->nm_item : '',
						'qty_kasbon' => !empty($get_kasbon) ? $get_kasbon->qty_pengajuan : 0,
						'nominal_kasbon' => !empty($get_kasbon) ? $get_kasbon->nominal_pengajuan : 0,
						'qty_expense' => $item_expense_detail->qty_expense,
						'nominal_expense' => $item_expense_detail->nominal_expense
					];
				}
			endforeach;


			$title_expense = '';
			if ($get_expense->tipe == '1') {
				$title_expense = 'Expense Subcont';
			}
			if ($get_expense->tipe == '2') {
				$title_expense = 'Expense Akomodasi';
			}
			if ($get_expense->tipe == '3') {
				$title_expense = 'Expense Others';
			}
			if ($get_expense->tipe == '4') {
				$title_expense = 'Expense Lab';
			}

			$this->consultant->select('a.*');
			$this->consultant->from('kons_tr_kasbon_project_header a');
			$this->consultant->join('kons_tr_expense_report_project_header b', 'b.id_header = a.id');
			$this->consultant->where('b.id', $id);
			$get_kasbon = $this->consultant->get()->row();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

			$get_request_payment = $this->consultant->get_where('request_payment', array('no_doc' => $id))->row();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
			if (empty($get_request_payment)) {
				$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $id))->row();
				$queriesOk = $queriesOk && $this->auditDbStatus($this->db);
			}

			$tgl_approve_dir_exp = !empty($get_request_payment) && !empty($get_request_payment->created_on)
				? $get_request_payment->created_on
				: (!empty($get_kasbon->approved_date) ? $get_kasbon->approved_date : '');
			$tgl_app_dir_exp_fmt = (!empty($tgl_approve_dir_exp) && $tgl_approve_dir_exp != '0000-00-00 00:00:00') ? date('d F Y', strtotime($tgl_approve_dir_exp)) : '-';

			// Resolusi nama pembuat dari DBCNL (view tidak punya akses $this->consultant)
			$nm_created_by = '-';
			$created_by_val = !empty($get_kasbon->created_by) ? $get_kasbon->created_by : (!empty($get_expense->created_by) ? $get_expense->created_by : '');
			if (!empty($created_by_val)) {
				$user_create = $this->consultant->query("SELECT nm_lengkap FROM users WHERE id_user = '" . $this->consultant->escape_str($created_by_val) . "' OR username = '" . $this->consultant->escape_str($created_by_val) . "'")->row();
				$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
				if (empty($user_create)) {
					$user_create = $this->db->query("SELECT nm_lengkap FROM users WHERE id_user = '" . $this->db->escape_str($created_by_val) . "' OR username = '" . $this->db->escape_str($created_by_val) . "'")->row();
					$queriesOk = $queriesOk && $this->auditDbStatus($this->db);
				}
				$nm_created_by = !empty($user_create->nm_lengkap) ? $user_create->nm_lengkap : $created_by_val;
			}

			$nm_approved_by = 'Imanuel Iman';
			$tgl_created = ($tgl_app_dir_exp_fmt != '-') ? $tgl_app_dir_exp_fmt : (!empty($get_kasbon->created_date) ? date('d F Y', strtotime($get_kasbon->created_date)) : (!empty($get_kasbon->tgl_pengajuan) ? date('d F Y', strtotime($get_kasbon->tgl_pengajuan)) : '-'));
			$tgl_approved = ($tgl_app_dir_exp_fmt != '-') ? $tgl_app_dir_exp_fmt : (!empty($get_kasbon->approved_date) ? date('d F Y', strtotime($get_kasbon->approved_date)) : '-');

			$data = [
				'id' => $id,
				'id_spk_penawaran' => $id_spk_penawaran,
				'data_spk_penawaran' => $get_spk_penawaran,
				'list_expense_detail' => $get_expense_detail,
				'data_kasbon_header' => $get_kasbon,
				'tipe' => $tipe,
				'title_expense' => $title_expense,
				'list_detail_expense_detail' => $list_detail_expense_detail,
				'tgl_approve_direktur' => $tgl_approve_dir_exp,
				'nm_created_by' => $nm_created_by,
				'tgl_created' => $tgl_created,
				'nm_approved_by' => $nm_approved_by,
				'tgl_approved' => $tgl_approved
			];
		}

		$get_request_payment = $this->consultant->get_where('request_payment', array('no_doc' => $id))->row();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

		$today = date('l, d F Y [H:i:s]');

		try {
			// $this->load->library(array('Mpdf'));
			$mpdf = new Mpdf();
			// $mpdf->SetImportUse();
			$mpdf->RestartDocTemplate();
			$show = $this->template->load_view('print_kasbon', $data);

			$footer = 'Printed by : ' . ucfirst(strtolower($this->auth->user_name())) . ', ' . $today . ' / ' . $id . '';
			// $mpdf->SetWatermarkText('ORI Group');
			$mpdf->showWatermarkText = true;
			$mpdf->SetTitle($id . "/" . date('ymdhis'));
			$mpdf->AddPage();
			$mpdf->SetFooter($footer);
			$mpdf->WriteHTML($show);

			if ($is_consultant_kasbon && !empty($id_spk_penawaran)) {
				$spk_penawaran_data = $this->_get_spk_penawaran_data($id_spk_penawaran, $queriesOk);
				if (!empty($spk_penawaran_data)) {
					$show_spk = $this->template->load_view('print_spk_penawaran', $spk_penawaran_data);
					if (empty($show_spk)) {
						$show_spk = $this->load->view('print_spk_penawaran', $spk_penawaran_data, true);
					}
					$mpdf->AddPage();
					$mpdf->WriteHTML($show_spk);
				}
			}

			$clean_filename = trim(str_replace(['/', '\\'], '-', $id)) . '_' . date('ymdhis') . '.pdf';
			$mpdf->Output($clean_filename, 'I');
		} catch (Throwable $e) {
			$this->completeAudit('Gagal merender print kasbon', 0, array(
				'document_id' => (string) $id,
				'id_spk_penawaran' => (string) $id_spk_penawaran,
				'tipe' => (string) $tipe,
				'reason' => 'render_exception',
			));
			throw $e;
		}
		$this->completeAudit(
			$queriesOk ? 'Mencetak kasbon' : 'Gagal mencetak kasbon',
			$queriesOk ? 1 : 0,
			array_merge(
				array(
					'document_id' => (string) $id,
					'id_spk_penawaran' => (string) $id_spk_penawaran,
					'tipe' => (string) $tipe,
				),
				$queriesOk ? array('outcome' => 'printed') : array('reason' => 'query_failure')
			)
		);
	}

	private function _get_spk_penawaran_data($id_spk_penawaran, &$queriesOk = null)
	{
		if ($queriesOk === null) {
			$queriesOk = true;
		}
		if (empty($id_spk_penawaran)) {
			return null;
		}

		$get_spk_penawaran = $this->consultant->get_where('kons_tr_spk_penawaran', ['id_spk_penawaran' => $id_spk_penawaran])->row();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);
		if (empty($get_spk_penawaran)) {
			return null;
		}

		$get_spk_penawaran_payment = $this->consultant->get_where('kons_tr_spk_penawaran_payment', ['id_spk_penawaran' => $id_spk_penawaran])->result();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

		$this->consultant->select('a.*');
		$this->consultant->from('kons_tr_spk_penawaran_subcont a');
		$this->consultant->where('a.id_spk_penawaran', $id_spk_penawaran);
		$this->consultant->order_by('a.id', 'asc');
		$get_spk_penawaran_subcont = $this->consultant->get()->result();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

		$get_penawaran = $this->consultant->get_where('kons_tr_penawaran', ['id_quotation' => $get_spk_penawaran->id_penawaran])->row();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

		$get_customer = null;
		$get_marketing = null;
		$detail_informasi_awal = '';
		if (!empty($get_penawaran)) {
			$this->consultant->select('a.*, b.nm_pic, b.divisi as jabatan_pic, b.hp as no_hp_pic');
			$this->consultant->from('customer a');
			$this->consultant->join('customer_pic b', 'b.id_pic = a.id_pic', 'left');
			$this->consultant->where('a.nm_customer <>', '');
			$this->consultant->where('a.id_customer', $get_penawaran->id_customer);
			$get_customer = $this->consultant->get()->row();
			$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

			$hris = $this->load->database('hris', TRUE);
			if ($hris && !empty($get_penawaran->id_marketing)) {
				$hris->select('a.id, a.name as nm_karyawan');
				$hris->from('employees a');
				$hris->where('a.id', $get_penawaran->id_marketing);
				$get_marketing = $hris->get()->row();
				$queriesOk = $queriesOk && $this->auditDbStatus($hris);

				if ($get_penawaran->tipe_informasi_awal == 'Sales' || $get_penawaran->tipe_informasi_awal == 'Others') {
					$hris->select('a.name as nm_karyawan');
					$hris->from('employees a');
					$hris->where('a.id', $get_penawaran->detail_informasi_awal);
					$get_marketing_informasi_awal = $hris->get()->row();
					$queriesOk = $queriesOk && $this->auditDbStatus($hris);

					if (!empty($get_marketing_informasi_awal)) {
						$detail_informasi_awal = $get_marketing_informasi_awal->nm_karyawan;
					}
				} else {
					$detail_informasi_awal = $get_penawaran->detail_informasi_awal;
				}
			}
		}

		$this->consultant->select('a.*, b.nm_biaya');
		$this->consultant->from('kons_tr_penawaran_akomodasi a');
		$this->consultant->join('kons_master_biaya b', 'b.id = a.id_item', 'left');
		$this->consultant->where('a.id_penawaran', $get_spk_penawaran->id_penawaran);
		$get_akomodasi = $this->consultant->get()->result();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

		$this->consultant->select('a.*, b.nm_biaya');
		$this->consultant->from('kons_tr_penawaran_others a');
		$this->consultant->join('kons_master_biaya b', 'b.id = a.id_item', 'left');
		$this->consultant->where('a.id_penawaran', $get_spk_penawaran->id_penawaran);
		$get_others = $this->consultant->get()->result();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

		$this->consultant->select('a.*, b.isu_lingkungan as nm_biaya');
		$this->consultant->from('kons_tr_penawaran_lab a');
		$this->consultant->join('kons_master_lab b', 'b.id = a.id_item', 'left');
		$this->consultant->where('a.id_penawaran', $get_spk_penawaran->id_penawaran);
		$get_lab = $this->consultant->get()->result();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

		$this->consultant->select('a.*, b.nm_biaya');
		$this->consultant->from('kons_tr_penawaran_subcont_tenaga_ahli a');
		$this->consultant->join('kons_master_tenaga_ahli b', 'b.id = a.id_item', 'left');
		$this->consultant->where('a.id_penawaran', $get_spk_penawaran->id_penawaran);
		$get_subcont_tenaga_ahli = $this->consultant->get()->result();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

		$this->consultant->select('a.*, b.nm_biaya');
		$this->consultant->from('kons_tr_penawaran_subcont_perusahaan a');
		$this->consultant->join('kons_master_subcont_perusahaan b', 'b.id = a.id_item', 'left');
		$this->consultant->where('a.id_penawaran', $get_spk_penawaran->id_penawaran);
		$get_subcont_perusahaan = $this->consultant->get()->result();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

		$ttl_mandays_subcont = 0;
		$ttl_tandem = 0;
		if (!empty($get_spk_penawaran_subcont)) {
			foreach ($get_spk_penawaran_subcont as $item) {
				$ttl_mandays_subcont += $item->mandays_subcont;
				$ttl_tandem += ($item->mandays_tandem * $item->mandays_rate_tandem);
			}
		}

		$this->consultant->select('a.nm_paket');
		$this->consultant->from('kons_master_konsultasi_header a');
		$this->consultant->where('a.id_konsultasi_h', $get_spk_penawaran->id_project);
		$get_package = $this->consultant->get()->row();
		$queriesOk = $queriesOk && $this->auditDbStatus($this->consultant);

		$nm_paket = (!empty($get_package)) ? $get_package->nm_paket : '';

		return [
			'list_spk_penawaran' => $get_spk_penawaran,
			'list_spk_penawaran_subcont' => $get_spk_penawaran_subcont,
			'list_spk_penawaran_payment' => $get_spk_penawaran_payment,
			'list_penawaran' => $get_penawaran,
			'list_customer' => $get_customer,
			'list_marketing' => $get_marketing,
			'detail_informasi_awal' => $detail_informasi_awal,
			'list_akomodasi' => $get_akomodasi,
			'list_others' => $get_others,
			'list_lab' => $get_lab,
			'list_subcont_tenaga_ahli' => $get_subcont_tenaga_ahli,
			'list_subcont_perusahaan' => $get_subcont_perusahaan,
			'ttl_mandays_subcont' => $ttl_mandays_subcont,
			'ttl_tandem' => $ttl_tandem,
			'nm_paket' => $nm_paket
		];
	}
	// Only explicitly instrumented endpoints own a recorder scope.
	private function batch3AuditFailure($responseKey, $reason, $failureValue = 0)
	{
		$this->completeAudit('Proses jurnal/pengembalian/penolakan gagal', 0, array('reason' => $reason));
		echo json_encode(array($responseKey => $failureValue));
	}

	private function auditApprovalFailure($responseKey, $reason)
	{
		$this->completeAudit('Proses approval/pembayaran gagal', 0, array('reason' => $reason));
		$response = array($responseKey => $responseKey === 'save' ? false : 0);
		if ($responseKey === 'status') { $response['msg'] = 'Please, try again later !'; }
		echo json_encode($response);
	}

	private $activity;

	private function beginAudit($method, $data = array(), $keys = array())
	{
		$this->load->library('Module_audit_recorder');
		$started = $this->module_audit_recorder->begin('request_payment', $method,
			array('data' => $this->auditSafeData($data)), array_unique(array_merge(array_keys($data), $keys, array('reason', 'outcome'))));
		$this->activity = null;
		if ($started) { $this->startActivity($method, $data); }
		return $started;
	}

	private function completeAudit($message, $status, $data = array())
	{
		return $this->module_audit_recorder->complete($message, $status, array('data' => $this->auditSafeData($data), 'sql' => null) + $this->activityContext($status, $data));
	}

	/** Activity Log: kegagalan di sini tidak boleh mengganggu proses bisnis. */
	private function startActivity($method, $data)
	{
		try {
			require_once dirname(__DIR__) . '/libraries/Rp_activity.php';
			$activity = new Rp_activity(function () {
				if (!isset($this->load) || !method_exists($this->load, 'database')) { throw new RuntimeException('Audit reader unavailable'); }
				return $this->load->database('default', true);
			});
			$activity->begin($method, $data, $_POST);
			$this->activity = $activity;
		} catch (Throwable $error) {
			log_message('error', 'Request Payment: activity log tidak tersedia.');
		}
	}

	private function activityContext($status, $data)
	{
		try {
			return $this->activity ? $this->activity->finish($status, $data) : array();
		} catch (Throwable $error) {
			log_message('error', 'Request Payment: activity log tidak tersedia.');
			return array();
		}
	}

	private function auditReadStatus()
	{
		$error = $this->db->error();
		return empty($error['code']) ? 1 : 0;
	}

	private function auditDbStatus($db = null)
	{
		$conn = is_object($db) ? $db : $this->db;
		if (!is_object($conn)) {
			return 1;
		}
		$error = $conn->error();
		return empty($error['code']) ? 1 : 0;
	}

	private function auditSafeData($data)
	{
		$out = array();
		foreach ($data as $key => $value) {
			if (is_array($value)) {
				$out[$key] = array();
				foreach (array_slice($value, 0, 100) as $item) {
					if (is_scalar($item) || $item === null) { $out[$key][] = is_string($item) ? mb_strcut($item, 0, 120, 'UTF-8') : $item; }
				}
			} elseif (is_scalar($value) || $value === null) {
				$out[$key] = is_string($value) ? mb_substr($value, 0, 512, 'UTF-8') : $value;
			}
		}
		return $out;
	}

	private function auditFilters()
	{
		$data = array();
		foreach (array('company_id', 'date_from', 'date_to', 'tgl_from', 'tgl_to', 'kategori', 'tipe', 'status', 'start', 'length') as $key) {
			$value = $this->input->get_post($key);
			if (is_scalar($value) && mb_strlen((string) $value, 'UTF-8') <= 50) { $data[$key] = $value; }
		}
		$search = $this->input->get_post('search');
		$data['search_present'] = !empty(is_array($search) ? ($search['value'] ?? '') : $search);
		return $data;
	}

}
