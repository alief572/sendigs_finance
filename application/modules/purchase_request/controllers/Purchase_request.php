<?php

if (!defined('BASEPATH')) {
	exit('No direct script access allowed');
}

/*
 * @author Ichsan
 * @copyright Copyright (c) 2019, Ichsan
 *
 * This is controller for Master Supplier
 */

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Purchase_request extends Admin_Controller
{
	use Document_activity_hook;

	//Permission
	protected $viewPermission 	= 'List_Outstanding_PR.View';
	protected $addPermission  	= 'List_Outstanding_PR.Add';
	protected $managePermission = 'List_Outstanding_PR.Manage';
	protected $deletePermission = 'List_Outstanding_PR.Delete';

	public function __construct()
	{
		parent::__construct();
		$this->load->library(array('upload', 'Image_lib'));
		$this->load->model(array(
			'Purchase_request/Pr_model',
			'Aktifitas/aktifitas_model',
		));
		$this->template->title('Manage Data Supplier');
		$this->template->page_icon('fa fa-building-o');

		date_default_timezone_set('Asia/Bangkok');
	}
	/** Audit Trail Fase 7: scope opt-in per endpoint; metadata dibatasi ke id, jumlah baris, reason dan outcome. */
	private function beginAudit($method)
	{
		if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
		if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'begin')) {
			$started = $this->module_audit_recorder->begin('purchase_request', $method, array('data' => array()),
				array('id', 'row_count', 'skipped_count', 'reason', 'outcome'));
			if ($started) $this->startActivity('purchase_request', $method);
			return $started;
		}
		return false;
	}

	private function completeAudit($message, $status, $data = array())
	{
		if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'complete')) {
			return $this->module_audit_recorder->complete($message, $status, array('data' => $data, 'sql' => null) + $this->activityContext($status, $data));
		}
		return false;
	}

	private function auditRestrict($permission)
	{
		if (!has_permission($permission)) $this->completeAudit('Akses purchase_request ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
		$this->auth->restrict($permission);
	}

	/**
	 * Endpoint halaman/cetak/lookup: izin (default View), render dijalankan di method render*, hasil dicatat satu kali.
	 * Render yang mengembalikan array dengan 'reason' dianggap ditolak: 'invalid_input' = 400, lainnya 404
	 * (halaman: show_error; AJAX: hanya status HTTP tanpa body supaya tidak ter-append ke tabel).
	 */
	private function auditedPage($method, $label, $render, $args = array(), $id = null, $options = array())
	{
		$permission = isset($options['permission']) ? $options['permission'] : $this->viewPermission;
		$this->beginAudit($method);
		$this->auditRestrict($permission);
		$obLevel = ob_get_level();
		try {
			$meta = call_user_func_array(array($this, $render), $args);
		} catch (Throwable $e) {
			// Tutup buffer yang dibuka render (cetak PDF) agar error tidak tertahan di buffer.
			while (ob_get_level() > $obLevel) ob_end_clean();
			$this->completeAudit('Membuka ' . $label . ' gagal', 0, array('reason' => ($e instanceof Error) ? 'exception' : 'query_failed', 'outcome' => 'failed'));
			throw $e;
		}
		$data = array('outcome' => 'rendered');
		if ($id !== null && is_scalar($id)) $data['id'] = (string)$id;
		if (is_array($meta) && isset($meta['row_count'])) $data['row_count'] = (int)$meta['row_count'];
		if (is_array($meta) && !empty($meta['reason'])) {
			$data['outcome'] = 'rejected';
			$data['reason'] = $meta['reason'];
			$this->completeAudit('Membuka ' . $label . ' ditolak', 0, $data);
			$code = ($meta['reason'] === 'invalid_input') ? 400 : 404;
			if (!empty($options['ajax'])) {
				$this->output->set_status_header($code);
				return;
			}
			show_error($code === 400 ? 'Permintaan tidak valid.' : 'Data tidak ditemukan.', $code);
			return;
		}
		$this->completeAudit('Membuka ' . $label, 1, $data);
	}

	public function index($status_filter = null)
	{
		$this->auditedPage(__FUNCTION__, 'list outstanding PR', 'renderIndex', array($status_filter));
	}

	public function add()
	{
		$this->auditedPage(__FUNCTION__, 'form purchase request', 'renderAdd');
	}

	public function edit()
	{
		$this->auditedPage(__FUNCTION__, 'edit purchase request', 'renderEdit', array(), $this->uri->segment(3));
	}

	public function add_pr()
	{
		$this->auditedPage(__FUNCTION__, 'form add PR', 'renderAddPr');
	}

	public function EditHeader($id)
	{
		$this->auditedPage(__FUNCTION__, 'edit header penawaran', 'renderEditHeader', array($id), $id);
	}

	public function detail()
	{
		$this->auditedPage(__FUNCTION__, 'detail penawaran', 'renderDetail', array(), $this->uri->segment(3));
	}

	public function editPenawaran($id)
	{
		$this->auditedPage(__FUNCTION__, 'edit penawaran', 'renderEditPenawaran', array($id), $id);
	}

	public function View($id)
	{
		$this->auditedPage(__FUNCTION__, 'view PR', 'renderView', array($id), $id);
	}

	public function view_asset($id)
	{
		$this->auditedPage(__FUNCTION__, 'view PR asset', 'renderViewAsset', array($id), $id);
	}

	public function View_depart($id)
	{
		$this->auditedPage(__FUNCTION__, 'view PR departemen', 'renderViewDepart', array($id), $id);
	}

	public function PrintHeader1($id)
	{
		$this->auditedPage(__FUNCTION__, 'cetak penawaran', 'renderPrintHeader1', array($id), $id, array('permission' => $this->managePermission));
	}

	public function PrintHeader($id)
	{
		$this->auditedPage(__FUNCTION__, 'cetak penawaran PDF', 'renderPrintHeader', array($id), $id, array('permission' => $this->managePermission));
	}

	public function PrintH2()
	{
		$this->auditedPage(__FUNCTION__, 'cetak PR PDF', 'renderPrintH2', array(), $this->uri->segment(3));
	}

	public function viewPenawaran($id)
	{
		$this->auditedPage(__FUNCTION__, 'view penawaran', 'renderViewPenawaran', array($id), $id);
	}

	public function viewBentuk($id)
	{
		$this->auditedPage(__FUNCTION__, 'view bentuk', 'renderViewBentuk', array($id));
	}

	public function addPenawaran($id)
	{
		$this->auditedPage(__FUNCTION__, 'form penawaran', 'renderAddPenawaran', array($id), $id);
	}

	public function index_approval()
	{
		$this->auditedPage(__FUNCTION__, 'approval purchase request', 'renderIndexApproval');
	}

	public function AddMaterial()
	{
		$this->auditedPage(__FUNCTION__, 'baris material', 'renderAddMaterial', array(), null, array('ajax' => true));
	}

	public function CariBentuk()
	{
		$this->auditedPage(__FUNCTION__, 'bentuk material', 'renderCariBentuk', array(), null, array('ajax' => true));
	}

	public function CariIdBentuk()
	{
		$this->auditedPage(__FUNCTION__, 'id bentuk material', 'renderCariIdBentuk', array(), null, array('ajax' => true));
	}

	/** Validasi parameter lookup AJAX: angka (nomor baris), kunci (id teks), dan angka bernilai kosong = 0. */
	private function paramDigits($value)
	{
		return is_scalar($value) && ctype_digit((string)$value) && strlen((string)$value) <= 6;
	}

	private function paramKey($value)
	{
		return is_scalar($value) && (string)$value !== '' && strlen((string)$value) <= 64;
	}

	private function paramNumber($value)
	{
		return is_scalar($value) && ($value === '' || is_numeric($value));
	}

	private function esc($value)
	{
		return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
	}

	public function CariSupplier()
	{
		$this->auditedPage(__FUNCTION__, 'lookup supplier', 'renderCariSupplier', array(), null, array('ajax' => true));
	}

	public function getemail()
	{
		$this->auditedPage(__FUNCTION__, 'lookup email customer', 'renderGetEmail', array(), null, array('ajax' => true));
	}

	public function HitungTwight()
	{
		$this->auditedPage(__FUNCTION__, 'hitung total weight', 'renderHitungTwight', array(), null, array('ajax' => true));
	}

	public function getsales()
	{
		$this->auditedPage(__FUNCTION__, 'lookup sales customer', 'renderGetSales', array(), null, array('ajax' => true));
	}

	public function getpic()
	{
		$this->auditedPage(__FUNCTION__, 'lookup PIC customer', 'renderGetPic', array(), null, array('ajax' => true));
	}

	public function cari_thickness()
	{
		$this->auditedPage(__FUNCTION__, 'lookup thickness', 'renderCariThickness', array(), null, array('ajax' => true));
	}

	public function cari_density()
	{
		$this->auditedPage(__FUNCTION__, 'lookup density', 'renderCariDensity', array(), null, array('ajax' => true));
	}

	public function hitung_komisi()
	{
		$this->auditedPage(__FUNCTION__, 'hitung komisi', 'renderHitungKomisi', array(), null, array('ajax' => true));
	}

	public function CariKodeproduk()
	{
		$this->auditedPage(__FUNCTION__, 'lookup kode produk', 'renderCariKodeproduk', array(), null, array('ajax' => true));
	}

	public function carimsprofit()
	{
		$this->auditedPage(__FUNCTION__, 'lookup profit material', 'renderCariMsProfit', array(), null, array('ajax' => true));
	}

	private function printCompositionRows($comp)
	{
		$numb = 0;
		foreach ($comp as $cmp) {
			$numb++;
			echo "<tr>
					  <td hidden align='left'>
					  <input type='text' name='compo[$numb][id_compotition]' readonly class='form-control'  value='" . $this->esc($cmp->id_compotition) . "'>
					  </td>
					  <td align='left'>
					  " . $this->esc($cmp->name_compotition) . "
					  </td>
					  <td align='left'>
					  <input type='text' name='compo[$numb][jumlah_kandungan]' class='form-control'>
					  </td>
					  <td align='left'>%</td>
                    </tr>";
		}
		echo "</select>";
	}

	private function printDimensionRows($dim)
	{
		$numb = 0;
		foreach ($dim as $ensi) {
			$numb++;
			echo "<tr>
					  <td align='left' hidden>
					  <input type='text' name='dimens[$numb][id_dimensi]' readonly class='form-control'  value='" . $this->esc($ensi->id_dimensi) . "'>
					  </td>
					  <td align='left'>
					  " . $this->esc($ensi->nm_dimensi) . "
					  </td>
					  <td align='left'>
					  <input type='text' name='dimens[$numb][nilai_dimensi]' class='form-control'>
					  </td>
                    </tr>";
		}
		echo "</select>";
	}

	/**
	 * Endpoint tulis: izin, transaksi diperiksa di run*, respons dikirim, lalu hasil dicatat satu kali.
	 * $json true = {"status":1|0} (kontrak lama); false = tanpa body, HTTP 500 bila gagal.
	 */
	private function auditedWrite($method, $label, $permission, $run, $json = true)
	{
		$this->beginAudit($method);
		$this->auditRestrict($permission);
		try {
			$meta = $this->$run();
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			$this->completeAudit($label . ' gagal', 0, array('reason' => ($e instanceof Error) ? 'exception' : 'query_failed', 'outcome' => 'failed'));
			throw $e;
		}
		$ok = empty($meta['reason']);
		if ($json) {
			echo json_encode(isset($meta['response']) ? $meta['response'] : array('status' => $ok ? 1 : 0));
		} elseif (!$ok) {
			$this->output->set_status_header(500);
		}
		$data = array('outcome' => $ok ? 'committed' : (in_array($meta['reason'], array('invalid_input', 'not_found'), true) ? 'rejected' : 'failed'));
		foreach (array('id', 'row_count', 'skipped_count', 'reason') as $key) {
			if (isset($meta[$key])) $data[$key] = is_int($meta[$key]) ? $meta[$key] : (string)$meta[$key];
		}
		$this->completeAudit($label . ($ok ? ' berhasil' : ' gagal'), $ok ? 1 : 0, $data);
	}

	public function cari_inven1()
	{
		$this->auditedPage(__FUNCTION__, 'lookup inventori level 1', 'renderCariInven1', array(), null, array('ajax' => true));
	}

	public function get_inven2()
	{
		$this->auditedPage(__FUNCTION__, 'lookup inventori level 2', 'renderGetInven2', array(), null, array('ajax' => true));
	}

	public function get_inven3()
	{
		$this->auditedPage(__FUNCTION__, 'lookup inventori level 3', 'renderGetInven3', array(), null, array('ajax' => true));
	}

	public function get_compotition_new()
	{
		$this->auditedPage(__FUNCTION__, 'lookup komposisi', 'renderComposition', array('compotition'), null, array('ajax' => true));
	}

	public function get_compotition()
	{
		$this->auditedPage(__FUNCTION__, 'lookup komposisi', 'renderComposition', array('compotition'), null, array('ajax' => true));
	}

	public function get_compotition_old()
	{
		$this->auditedPage(__FUNCTION__, 'lookup komposisi lama', 'renderComposition', array('compotition_edit'), null, array('ajax' => true));
	}

	public function get_dimensi()
	{
		$this->auditedPage(__FUNCTION__, 'lookup dimensi', 'renderDimension', array('bentuk'), null, array('ajax' => true));
	}

	public function get_dimensi_old()
	{
		$this->auditedPage(__FUNCTION__, 'lookup dimensi lama', 'renderDimension', array('bentuk_edit'), null, array('ajax' => true));
	}

	public function update_dtpr()
	{
		$this->auditedWrite(__FUNCTION__, 'Update kode_barang dt_trans_pr', $this->managePermission, 'runUpdateDtpr', false);
	}

	public function request_approval()
	{
		$this->auditedWrite(__FUNCTION__, 'Permintaan approval PR', $this->addPermission, 'runRequestApproval');
	}

	public function approval()
	{
		// Izin View (bukan Manage) agar alur approval yang berjalan tidak terkunci sebelum grant Manage dipastikan; ketatkan di task terpisah.
		$this->auditedWrite(__FUNCTION__, 'Approval PR', $this->viewPermission, 'runApproval');
	}

	public function delDetail()
	{
		$this->auditedWrite(__FUNCTION__, 'Hapus dimensi', $this->deletePermission, 'runDelDetail');
	}

	public function Approved()
	{
		$this->auditedWrite(__FUNCTION__, 'Approve PR', $this->deletePermission, 'runApproved');
	}

	public function saveNewPenawaran()
	{
		$this->auditedWrite(__FUNCTION__, 'Simpan penawaran baru', $this->addPermission, 'runSaveNewPenawaran');
	}

	public function SaveNew()
	{
		$this->auditedWrite(__FUNCTION__, 'Simpan PR baru', $this->addPermission, 'runSaveNew');
	}

	public function SaveEdit()
	{
		$this->auditedWrite(__FUNCTION__, 'Simpan edit PR', $this->addPermission, 'runSaveEdit');
	}

	public function SaveEditHeader()
	{
		$this->auditedWrite(__FUNCTION__, 'Simpan edit header penawaran', $this->addPermission, 'runSaveEditHeader');
	}

	public function saveEditPenawaran()
	{
		$this->auditedWrite(__FUNCTION__, 'Simpan edit penawaran', $this->addPermission, 'runSaveEditPenawaran');
	}

	public function deletePenawaran()
	{
		$this->auditedWrite(__FUNCTION__, 'Hapus penawaran', $this->deletePermission, 'runDeletePenawaran');
	}

	public function saveEditInventory()
	{
		$this->auditedWrite(__FUNCTION__, 'Simpan edit inventori', $this->addPermission, 'runSaveEditInventory');
	}

	/** Hasil tulis dalam kontrak JSON lama {pesan, [code], status}; reason null = sukses. */
	private function writeResult($reason, $okMsg, $failMsg, $extra = array(), $meta = array())
	{
		$ok = ($reason === null);
		$meta['response'] = array_merge(array('pesan' => $ok ? $okMsg : $failMsg), $extra, array('status' => $ok ? 1 : 0));
		if (!$ok) $meta['reason'] = $reason;
		return $meta;
	}

	private function finishWrite()
	{
		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			return 'write_failed';
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			return 'commit_failed';
		}
		return null;
	}

	private function postData()
	{
		$post = $this->input->post();
		return is_array($post) ? $post : array();
	}

	private function field($row, $key, $default = null)
	{
		return (is_array($row) && isset($row[$key])) ? $row[$key] : $default;
	}

	/** Tanggal Y-m-d (kolom date); akhiran jam HH:MM:SS diterima bila kolom bertipe datetime. */
	private function paramDate($value)
	{
		if (!is_string($value) || !preg_match('/^(\d{4}-\d{2}-\d{2})( \d{2}:\d{2}:\d{2})?$/', $value, $m)) return false;
		$d = DateTime::createFromFormat('Y-m-d', $m[1]);
		return $d && $d->format('Y-m-d') === $m[1];
	}

	/** Baris detail PR: array tidak kosong, tiap baris array dengan idmaterial yang valid. */
	private function paramRows($rows)
	{
		if (!is_array($rows) || empty($rows)) return false;
		foreach ($rows as $row) {
			if (!is_array($row) || !isset($row['idmaterial']) || !$this->paramKey($row['idmaterial'])) return false;
		}
		return true;
	}

	/** Kurs IDR menurut jenis kurs penawaran; jenis lain = 1. null bila data kurs tidak tersedia. */
	private function resolveKurs($kurs_terpakai)
	{
		$hariini = date('Y-m-d');
		$tendays = date('Y-m-d', mktime(0, 0, 0, date('n'), date('j') - 10, date('Y')));
		if (date('m') != '1') {
			$blnkmrn = date('m') - 1;
			$yearkemaren = date('Y');
		} else {
			$blnkmrn = '12';
			$yearkemaren = date('Y') - 1;
		}
		if ($kurs_terpakai == 'spot') {
			$kurs	= $this->db->query("SELECT * FROM mata_uang WHERE kode = 'IDR' ")->result();
			return isset($kurs[0]) ? $kurs[0]->kurs : null;
		} elseif ($kurs_terpakai == '10') {
			$kurs	= $this->db->query("SELECT AVG(nominal) as nominal FROM perubahan_kurs WHERE tanggal_ubah BETWEEN  ? AND ? AND kode_kurs='IDR' ", array($tendays, $hariini))->result();
			return isset($kurs[0]) ? $kurs[0]->nominal : null;
		} elseif ($kurs_terpakai == '30') {
			$kurs	= $this->db->query("SELECT AVG(nominal) as nominal FROM perubahan_kurs WHERE MONTH(tanggal_ubah) =  ? AND YEAR(tanggal_ubah) = ? AND kode_kurs='IDR' ", array($blnkmrn, $yearkemaren))->result();
			return isset($kurs[0]) ? $kurs[0]->nominal : null;
		}
		return '1';
	}

	/** Satu catatan: validasi ID, harus ada, satu penulisan dalam transaksi terperiksa. */
	private function singleRecordWrite($id, $existsSql, $okMsg, $failMsg, $write, $extra = array())
	{
		if (!$this->paramKey($id)) {
			return $this->writeResult('invalid_input', $okMsg, $failMsg, $extra);
		}
		$exists = $this->db->query($existsSql, array($id))->row();
		if (empty($exists)) {
			return $this->writeResult('not_found', $okMsg, $failMsg, $extra);
		}
		if ($this->db->trans_begin() === false) {
			return $this->writeResult('begin_failed', $okMsg, $failMsg, $extra);
		}
		if ($write() === false) {
			$this->db->trans_rollback();
			return $this->writeResult('write_failed', $okMsg, $failMsg, $extra);
		}
		return $this->writeResult($this->finishWrite(), $okMsg, $failMsg, $extra, array('id' => (string)$id, 'row_count' => 1));
	}

	private function runDelDetail()
	{
		$post = $this->postData();
		$id = $this->field($post, 'id', '');
		return $this->singleRecordWrite($id, "SELECT id_dimensi FROM ms_dimensi WHERE id_dimensi = ? ", 'Success Save Item. Thanks ...', 'Gagal Save Item. Thanks ...', function () use ($id) {
			return $this->db->update('ms_dimensi', array('deleted' => '1', 'deleted_by' => $this->auth->user_id()), array('id_dimensi' => $id));
		});
	}

	private function runApproved()
	{
		$post = $this->postData();
		$id = $this->field($post, 'id', '');
		return $this->singleRecordWrite($id, "SELECT no_pr FROM tr_purchase_request WHERE no_pr = ? ", 'Success Approve P.R. Thanks ...', 'Gagal Approve P.R. Thanks ...', function () use ($id) {
			return $this->db->update('tr_purchase_request', array('status' => '2'), array('no_pr' => $id));
		});
	}

	private function runDeletePenawaran()
	{
		$post = $this->postData();
		$id = $this->field($post, 'id', '');
		return $this->singleRecordWrite($id, "SELECT id_child_penawaran FROM child_penawaran WHERE id_child_penawaran = ? ", 'Success Save Item. Thanks ...', 'Gagal Save Item. Thanks ...', function () use ($id) {
			return $this->db->delete('child_penawaran', array('id_child_penawaran' => $id));
		});
	}

	private function runSaveEditHeader()
	{
		$post = $this->postData();
		$code = $this->field($post, 'no_penawaran', '');
		$data = [
			'no_surat'				=> $this->field($post, 'no_surat'),
			'tgl_penawaran'			=> date('Y-m-d'),
			'id_customer'			=> $this->field($post, 'id_customer'),
			'pic_customer'			=> $this->field($post, 'pic_customer'),
			'mata_uang'			=> $this->field($post, 'mata_uang'),
			'email_customer'		=> $this->field($post, 'email_customer'),
			'valid_until'			=> $this->field($post, 'valid_until'),
			'pengiriman'			=> $this->field($post, 'pengiriman'),
			'terms_payment'			=> $this->field($post, 'terms_payment'),
			'exclude_vat'			=> $this->field($post, 'exclude_vat'),
			'note'					=> $this->field($post, 'note'),
			'id_sales'				=> $this->field($post, 'id_sales'),
			'nama_sales'			=> $this->field($post, 'nama_sales'),
			'created_on'			=> date('Y-m-d H:i:s'),
			'created_by'			=> $this->auth->user_id()
		];
		return $this->singleRecordWrite($code, "SELECT no_penawaran FROM tr_penawaran WHERE no_penawaran = ? ", 'Success Save Item. invenThanks ...', 'Gagal Save Item. Thanks ...', function () use ($code, $data) {
			return $this->db->update('tr_penawaran', $data, array('no_penawaran' => $code));
		}, array('code' => is_scalar($code) ? $code : null));
	}

	private function runSaveNewPenawaran()
	{
		$post = $this->postData();
		$okMsg = 'Success Save Item. invenThanks ...';
		$failMsg = 'Gagal Save Item. Thanks ...';
		$code = $this->field($post, 'no_penawaran', '');
		$extra = array('code' => is_scalar($code) ? $code : null);
		$harga = $this->field($post, 'harga_penawaran');
		$jenisKurs = $this->field($post, 'kurs_terpakai');
		if (!$this->paramKey($code) || !is_scalar($harga) || !is_numeric($harga) || !is_scalar($jenisKurs)) {
			return $this->writeResult('invalid_input', $okMsg, $failMsg, $extra);
		}
		$nominal = $this->resolveKurs($jenisKurs);
		if (!is_numeric($nominal) || (float)$nominal == 0) {
			return $this->writeResult('invalid_input', $okMsg, $failMsg, $extra);
		}
		$data = [
			'id_child_penawaran'	=> $code,
			'id_category3'			=> $this->field($post, 'id_category3'),
			'no_penawaran'			=> $code,
			'bentuk_material'		=> $this->field($post, 'bentuk_material'),
			'id_bentuk'				=> $this->field($post, 'id_bentuk'),
			'thickness'				=> $this->field($post, 'thickness'),
			'density'				=> $this->field($post, 'density'),
			'lotno'					=> $this->field($post, 'lotno'),
			'width'					=> $this->field($post, 'width'),
			'forecast'				=> $this->field($post, 'forecast'),
			'kurs_terpakai'				=> $jenisKurs,
			'inven1'				=> $this->field($post, 'inven1'),
			'bottom'				=> $this->field($post, 'bottom'),
			'dasar_harga'			=> $this->field($post, 'dasar_harga'),
			'komisi'				=> $this->field($post, 'komisi'),
			'profit'				=> $this->field($post, 'profit'),
			'keterangan'			=> $this->field($post, 'keterangan'),
			'harga_penawaran'		=> $harga,
			'harga_dolar'			=> $harga / $nominal,
			'created_on'			=> date('Y-m-d H:i:s'),
			'created_by'			=> $this->auth->user_id()
		];
		if ($this->db->trans_begin() === false) {
			return $this->writeResult('begin_failed', $okMsg, $failMsg, $extra);
		}
		if ($this->db->insert('child_penawaran', $data) === false) {
			$this->db->trans_rollback();
			return $this->writeResult('write_failed', $okMsg, $failMsg, $extra);
		}
		return $this->writeResult($this->finishWrite(), $okMsg, $failMsg, $extra, array('id' => (string)$code, 'row_count' => 1));
	}

	private function runSaveEditPenawaran()
	{
		$post = $this->postData();
		$okMsg = 'Success Save Item. invenThanks ...';
		$failMsg = 'Gagal Save Item. Thanks ...';
		$id = $this->field($post, 'id_child_penawaran', '');
		$extra = array('code' => is_scalar($id) ? $id : null);
		$harga = $this->field($post, 'harga_penawaran');
		$jenisKurs = $this->field($post, 'kurs_terpakai');
		if (!$this->paramKey($id) || !is_scalar($harga) || !is_numeric($harga) || !is_scalar($jenisKurs)) {
			return $this->writeResult('invalid_input', $okMsg, $failMsg, $extra);
		}
		$exists = $this->db->query("SELECT id_child_penawaran FROM child_penawaran WHERE id_child_penawaran = ? ", array($id))->row();
		if (empty($exists)) {
			return $this->writeResult('not_found', $okMsg, $failMsg, $extra);
		}
		$nominal = $this->resolveKurs($jenisKurs);
		if (!is_numeric($nominal) || (float)$nominal == 0) {
			return $this->writeResult('invalid_input', $okMsg, $failMsg, $extra);
		}
		$data = [
			'id_category3'			=> $this->field($post, 'id_category3'),
			'bentuk_material'		=> $this->field($post, 'bentuk_material'),
			'id_bentuk'				=> $this->field($post, 'id_bentuk'),
			'thickness'				=> $this->field($post, 'thickness'),
			'density'				=> $this->field($post, 'density'),
			'forecast'				=> $this->field($post, 'forecast'),
			'inven1'				=> $this->field($post, 'inven1'),
			'bottom'				=> $this->field($post, 'bottom'),
			'dasar_harga'			=> $this->field($post, 'dasar_harga'),
			'komisi'				=> $this->field($post, 'komisi'),
			'profit'				=> $this->field($post, 'profit'),
			'kurs_terpakai'			=> $jenisKurs,
			'keterangan'			=> $this->field($post, 'keterangan'),
			'harga_penawaran'		=> $harga,
			'harga_dolar'			=> $harga / $nominal,
			'created_on'			=> date('Y-m-d H:i:s'),
			'created_by'			=> $this->auth->user_id()
		];
		if ($this->db->trans_begin() === false) {
			return $this->writeResult('begin_failed', $okMsg, $failMsg, $extra);
		}
		if ($this->db->update('child_penawaran', $data, array('id_child_penawaran' => $id)) === false) {
			$this->db->trans_rollback();
			return $this->writeResult('write_failed', $okMsg, $failMsg, $extra);
		}
		return $this->writeResult($this->finishWrite(), $okMsg, $failMsg, $extra, array('id' => (string)$id, 'row_count' => 1));
	}

	private function runSaveNew()
	{
		$post = $this->postData();
		$okMsg = 'Success Save Item. invenThanks ...';
		$failMsg = 'Gagal Save Item. Thanks ...';
		$tgl = $this->field($post, 'tanggal');
		$requestor = $this->field($post, 'requestor', '');
		$rows = $this->field($post, 'dt');
		if (!$this->paramDate($tgl) || !is_scalar($requestor) || trim((string)$requestor) === '' || !$this->paramRows($rows)) {
			return $this->writeResult('invalid_input', $okMsg, $failMsg, array('code' => null));
		}

		$code = $this->Pr_model->generate_code($tgl);
		$no_surat = $this->Pr_model->BuatNomor($tgl);
		$extra = array('code' => $code);
		if ($this->db->trans_begin() === false) {
			return $this->writeResult('begin_failed', $okMsg, $failMsg, $extra);
		}
		$data = [
			'no_pr'				=> $code,
			'no_surat'			=> $no_surat,
			'tanggal'			=> $tgl,
			'requestor'			=> $requestor,
			'status'			=> '1',
			'created_on'		=> date('Y-m-d H:i:s'),
			'created_by'		=> $this->auth->user_id()
		];
		if ($this->db->insert('tr_purchase_request', $data) === false) {
			$this->db->trans_rollback();
			return $this->writeResult('write_failed', $okMsg, $failMsg, $extra);
		}

		$numb1 = 0;
		foreach ($rows as $used) {
			$numb1++;

			// Tabel lama ms_inventory_category3 dipertahankan (SaveEdit memakai new_inventory_4); nama kosong bila tidak ketemu.
			$materials = $this->db->query("SELECT a.* FROM ms_inventory_category3 a WHERE a.id_category3 = ? ", array($used['idmaterial']))->row();

			$dt =  array(
				'no_pr'					=> $code,
				'id_dt_pr'				=> $code . '-' . $numb1,
				'idameter'			=> $this->field($used, 'idameter'),
				'odameter'			=> str_replace(',', '', (string)$this->field($used, 'odameter', '')),
				'idmaterial'			=> $used['idmaterial'],
				'nama_material'			=> empty($materials) ? null : $materials->nama,
				'bentuk'				=> $this->field($used, 'bentuk'),
				'id_bentuk'				=> $this->field($used, 'idbentuk'),
				'qty'			=> $this->field($used, 'qty'),
				'weight'			=> $this->field($used, 'weight'),
				'totalweight'			=> str_replace(',', '', (string)$this->field($used, 'totalweight', '')),
				'width'			=> str_replace(',', '', (string)$this->field($used, 'width', '')),
				'length'			=> str_replace(',', '', (string)$this->field($used, 'length', '')),
				'suplier'			=> $this->field($used, 'suplier'),
				'tanggal'			=> $this->field($used, 'tanggal'),
				'keterangan'			=> $this->field($used, 'keterangan'),
				'kode_barang'			=> $this->field($used, 'kodeproduk'),
			);
			if ($this->db->insert('dt_trans_pr', $dt) === false) {
				$this->db->trans_rollback();
				return $this->writeResult('write_failed', $okMsg, $failMsg, $extra);
			}
		}
		return $this->writeResult($this->finishWrite(), $okMsg, $failMsg, $extra, array('id' => (string)$code, 'row_count' => $numb1));
	}

	private function runSaveEdit()
	{
		$post = $this->postData();
		$okMsg = 'Success Save Item. invenThanks ...';
		$failMsg = 'Gagal Save Item. Thanks ...';
		$code = $this->field($post, 'no_pr', '');
		$extra = array('code' => is_scalar($code) ? $code : null);
		$requestor = $this->field($post, 'requestor', '');
		$rows = $this->field($post, 'dt');
		if (!$this->paramKey($code) || !$this->paramDate($this->field($post, 'tanggal')) || !is_scalar($requestor) || trim((string)$requestor) === '' || !$this->paramRows($rows)) {
			return $this->writeResult('invalid_input', $okMsg, $failMsg, $extra);
		}
		$exists = $this->db->query("SELECT no_pr FROM tr_purchase_request WHERE no_pr = ? ", array($code))->row();
		if (empty($exists)) {
			return $this->writeResult('not_found', $okMsg, $failMsg, $extra);
		}
		// Semua material diperiksa sebelum detail lama dihapus.
		$materials = array();
		foreach ($rows as $key => $used) {
			$matrial = $this->db->query("SELECT a.* FROM new_inventory_4 a WHERE a.code_lv4 = ? ", array($used['idmaterial']))->row();
			if (empty($matrial)) {
				return $this->writeResult('invalid_input', $okMsg, $failMsg, $extra);
			}
			$materials[$key] = $matrial;
		}

		if ($this->db->trans_begin() === false) {
			return $this->writeResult('begin_failed', $okMsg, $failMsg, $extra);
		}
		$data = [
			'no_pr'				=> $code,
			'no_surat'			=> $this->field($post, 'no_surat'),
			'tanggal'			=> $post['tanggal'],
			'requestor'			=> $requestor,
			'status'			=> '1',
			'created_on'		=> date('Y-m-d H:i:s'),
			'created_by'		=> $this->auth->user_id()
		];
		if ($this->db->update('tr_purchase_request', $data, array('no_pr' => $code)) === false
			|| $this->db->delete('dt_trans_pr', array('no_pr' => $code)) === false) {
			$this->db->trans_rollback();
			return $this->writeResult('write_failed', $okMsg, $failMsg, $extra);
		}

		$numb1 = 0;
		foreach ($rows as $key => $used) {
			$numb1++;
			$matrial = $materials[$key];

			$dt =  array(
				'no_pr'					=> $code,
				'id_dt_pr'				=> $code . '-' . $numb1,
				'idmaterial'			=> $used['idmaterial'],
				'nama_material'			=> $matrial->nama,
				'qty'				=> $this->field($used, 'qty'),
				'weight'			=> $this->field($used, 'weight'),
				'totalweight'		=> str_replace(',', '', (string)$this->field($used, 'totalweight', '')),
				'width'			=> str_replace(',', '', (string)$this->field($used, 'width', '')),
				'length'			=> str_replace(',', '', (string)$this->field($used, 'length', '')),
				'suplier'			=> $this->field($used, 'suplier'),
				'tanggal'			=> $this->field($used, 'tanggal'),
				'keterangan'		=> $this->field($used, 'keterangan'),
				'kode_barang'		=> $matrial->code,
			);
			if ($this->db->insert('dt_trans_pr', $dt) === false) {
				$this->db->trans_rollback();
				return $this->writeResult('write_failed', $okMsg, $failMsg, $extra);
			}
		}
		return $this->writeResult($this->finishWrite(), $okMsg, $failMsg, $extra, array('id' => (string)$code, 'row_count' => $numb1));
	}

	private function runSaveEditInventory()
	{
		$session = $this->session->userdata('app_session');
		$code = $this->Pr_model->generate_id();
		$this->db->trans_begin();
		$id = $_POST['hd1']['1']['id_category3'];
		$id_bentuk = $_POST['hd1']['1']['id_bentuk'];
		$numb1 = 0;
		foreach ($_POST['hd1'] as $h1) {
			$numb1++;
			$header1 =  array(
				'id_type'		        => $h1[inventory_1],
				'id_category1'		    => $h1[inventory_2],
				'id_category2'		    => $h1[inventory_3],
				'nama'		        	=> $h1[nm_inventory],
				'maker'		        	=> $h1[maker],
				'density'		        => $h1[density],
				'hardness'		        => $h1[hardness],
				'id_bentuk'		        => $h1[id_bentuk],
				'id_surface'		    => $h1[id_surface],
				'mountly_forecast'		=> $h1[mountly_forecast],
				'safety_stock'		    => $h1[safety_stock],
				'order_point'		    => $h1[order_point],
				'maksimum'		    	=> $h1[maksimum],
				'aktif'					=> 'aktif',
				'created_on'		=> date('Y-m-d H:i:s'),
				'created_by'		=> $this->auth->user_id(),
				'deleted'			=> '0'
			);
			$this->db->where('id_category3', $id)->update("ms_inventory_category3", $header1);
		}

		if (empty($_POST['data1'])) {
		} else {
			$this->db->delete('child_inven_suplier', array('id_category3' => $id));
			$numb2 = 0;

			foreach ($_POST['data1'] as $d1) {
				$numb2++;
				$data1 =  array(
					'id_category3' => $id,
					'id_suplier' => $d1[id_supplier],
					'lead' => $d1[lead],
					'minimum' => $d1[minimum],
					'deleted' => '0',
					'created_on' => date('Y-m-d H:i:s'),
					'created_by' => $this->auth->user_id(),
				);
				//Add Data
				$this->db->insert('child_inven_suplier', $data1);
			}
		}

		if (empty($_POST['compo'])) {
		} else {
			$this->db->delete('child_inven_compotition', array('id_category3' => $id));
			$numb3 = 0;
			foreach ($_POST['compo'] as $c1) {
				$numb3++;
				$comp =  array(
					'id_category3' => $id,
					'id_compotition' => $c1[id_compotition],
					'nilai_compotition' => $c1[jumlah_kandungan],
					'deleted' => '0',
					'created_on' => date('Y-m-d H:i:s'),
					'created_by' => $this->auth->user_id(),
				);
				//Add Data
				$this->db->insert('child_inven_compotition', $comp);
			}
		}

		if (empty($_POST['dimens'])) {
		} else {
			$this->db->delete('child_inven_dimensi', array('id_category3' => $id));
			$numb4 = 0;
			foreach ($_POST['dimens'] as $dm) {
				$numb4++;
				$dms =  array(
					'id_category3' => $id,
					'id_dimensi' => $dm[id_dimensi],
					'nilai_dimensi' => $dm[nilai_dimensi],
					'deleted' => '0',
					'created_on' => date('Y-m-d H:i:s'),
					'created_by' => $this->auth->user_id(),
				);
				//Add Data
				$this->db->insert('child_inven_dimensi', $dms);
			}
		}
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$status	= array(
				'pesan'		=> 'Gagal Save Item. Thanks ...',
				'code' => $id_bentuk,
				'status'	=> 0
			);
		} else {
			$this->db->trans_commit();
			$status	= array(
				'pesan'		=> 'Success Save Item. invenThanks ...',
				'code' => $id_bentuk,
				'status'	=> 1
			);
		}

		return array('response' => $status, 'reason' => ($status['status'] == 1) ? null : 'write_failed');
	}

	public function saveEditInventorylama()
	{
		$this->auditedWrite(__FUNCTION__, 'Simpan edit inventori (lama)', $this->addPermission, 'runSaveEditInventorylama');
	}

	public function saveEditInventoryOld()
	{
		$this->auditedWrite(__FUNCTION__, 'Simpan edit inventori (old)', $this->addPermission, 'runSaveEditInventoryOld');
	}

	private function renderIndex($status_filter = null)
	{
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-users');
		// if ($status_filter !== null) {
		// 	if ($status_filter == '3') {
		// 		$data = $this->db->query('
		// 			SELECT 
		// 				a.so_number AS no_pr,
		// 				"" AS no_pengajuan,
		// 				a.project AS project,
		// 				a.booking_by AS booking_by,
		// 				"" AS booking_by_name,
		// 				a.booking_date AS booking_date,
		// 				"1" AS pr_non_depart, 
		// 				"0" AS pr_depart
		// 			FROM material_planning_base_on_produksi a
		// 			WHERE 
		// 				a.booking_date IS NOT NULL AND a.reject_status = 0 AND
		// 				(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number) > 0 AND
		// 				(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number AND aa.status_app = "Y") > 0 AND
		// 				(SELECT COUNT(ac.id) FROM dt_trans_po ac WHERE ac.idpr IN (SELECT ab.id FROM material_planning_base_on_produksi_detail ab WHERE ab.so_number = a.so_number)  AND ac.tipe = "") < 1

		// 			UNION ALL

		// 			SELECT 
		// 				b.no_pr AS no_pr,
		// 				b.no_pengajuan AS no_pengajuan,
		// 				b.project_name AS project,
		// 				b.created_by AS booking_by,
		// 				"" AS booking_by_name,
		// 				DATE_FORMAT(b.created_date, "%d %M %Y") AS booking_date,
		// 				"0" AS pr_non_depart, 
		// 				"1" AS pr_depart
		// 			FROM
		// 				rutin_non_planning_header b
		// 			WHERE
		// 				b.status_id = "1" AND 
		// 				(SELECT COUNT(aa.id) FROM rutin_non_planning_detail aa WHERE aa.no_pr = b.no_pr) > 0 AND
		// 				(SELECT COUNT(aa.id) FROM rutin_non_planning_detail aa WHERE aa.no_pr = b.no_pr AND aa.sts_app = "Y") > 0 AND
		// 				(SELECT COUNT(ac.id) FROM dt_trans_po ac WHERE ac.idpr IN (SELECT ab.id FROM rutin_non_planning_detail ab WHERE ab.no_pr = b.no_pr) AND ac.tipe = "depart") < 1
		// 			ORDER BY no_pr
		// 		')->result();
		// 	} else {
		// 		// $data = $this->db->query('
		// 		// 	SELECT a.*
		// 		// 	FROM material_planning_base_on_produksi a
		// 		// 	WHERE 
		// 		// 		a.booking_date IS NOT NULL AND a.reject_status = 0 AND
		// 		// 		(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number) > 0 AND
		// 		// 		(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number AND aa.status_app = "Y") > 0 AND
		// 		// 		(SELECT COUNT(ac.id) FROM dt_trans_po ac WHERE ac.idpr IN (SELECT ab.id FROM material_planning_base_on_produksi ab WHERE ab.so_number = a.so_number)) > 0
		// 		// 	ORDER BY a.so_number
		// 		// ')->result();

		// 		$data = $this->db->query('
		// 			SELECT 
		// 				a.so_number AS no_pr,
		// 				"" AS no_pengajuan,
		// 				a.project AS project,
		// 				a.booking_by AS booking_by,
		// 				"" AS booking_by_name,
		// 				a.booking_date AS booking_date,
		// 				"1" AS pr_non_depart, 
		// 				"0" AS pr_depart
		// 			FROM material_planning_base_on_produksi a
		// 			WHERE 
		// 				a.booking_date IS NOT NULL AND a.reject_status = 0 AND
		// 				(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number) > 0 AND
		// 				(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number AND aa.status_app = "Y") > 0 AND
		// 				(SELECT COUNT(ac.id) FROM dt_trans_po ac WHERE ac.idpr IN (SELECT ab.id FROM material_planning_base_on_produksi_detail ab WHERE ab.so_number = a.so_number) AND ac.tipe = "") > 0

		// 			UNION ALL

		// 			SELECT 
		// 				b.no_pr AS no_pr,
		// 				b.no_pengajuan AS no_pengajuan,
		// 				b.project_name AS project,
		// 				b.created_by AS booking_by,
		// 				"" AS booking_by_name,
		// 				DATE_FORMAT(b.created_date, "%d %M %Y") AS booking_date,
		// 				"0" AS pr_non_depart, 
		// 				"1" AS pr_depart
		// 			FROM
		// 				rutin_non_planning_header b
		// 			WHERE
		// 				b.status_id = "1" AND 
		// 				(SELECT COUNT(aa.id) FROM rutin_non_planning_detail aa WHERE aa.no_pr = b.no_pr) > 0 AND
		// 				(SELECT COUNT(aa.id) FROM rutin_non_planning_detail aa WHERE aa.no_pr = b.no_pr AND aa.sts_app = "Y") > 0 AND
		// 				(SELECT COUNT(ac.id) FROM dt_trans_po ac WHERE ac.idpr IN (SELECT ab.id FROM rutin_non_planning_detail ab WHERE ab.no_pr = b.no_pr) AND ac.tipe = "depart") > 0
		// 			ORDER BY no_pr
		// 		')->result();
		// 	}
		// } else {
		// 	// $data = $this->db->query('
		// 	// 	SELECT a.*
		// 	// 	FROM material_planning_base_on_produksi a
		// 	// 	WHERE 
		// 	// 		a.booking_date IS NOT NULL AND a.reject_status = 0 AND
		// 	// 		(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number) > 0 AND
		// 	// 		(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number AND aa.status_app = "Y") > 0
		// 	// 	ORDER BY a.so_number
		// 	// ')->result();

		// 	$data = $this->db->query('
		// 		SELECT 
		// 			a.so_number AS no_pr,
		// 			"" AS no_pengajuan,
		// 			a.project AS project,
		// 			a.booking_by AS booking_by,
		// 			"" AS booking_by_name,
		// 			a.booking_date AS booking_date,
		// 			"1" AS pr_non_depart, 
		// 			"0" AS pr_depart
		// 		FROM material_planning_base_on_produksi a
		// 		WHERE 
		// 			a.booking_date IS NOT NULL AND a.reject_status = 0 AND
		// 			(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number) > 0 AND
		// 			(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number AND aa.status_app = "Y") > 0

		// 		UNION ALL

		// 		SELECT 
		// 			b.no_pr AS no_pr,
		// 			b.no_pengajuan AS no_pengajuan,
		// 			b.project_name AS project,
		// 			b.created_by AS booking_by,
		// 			"" AS booking_by_name,
		// 			DATE_FORMAT(b.created_date, "%d %M %Y") AS booking_date,
		// 				"0" AS pr_non_depart, 
		// 				"1" AS pr_depart
		// 			FROM
		// 				rutin_non_planning_header b
		// 			WHERE
		// 				b.status_id = "1" AND 
		// 				(SELECT COUNT(aa.id) FROM rutin_non_planning_detail aa WHERE aa.no_pr = b.no_pr) > 0 AND
		// 				(SELECT COUNT(aa.id) FROM rutin_non_planning_detail aa WHERE aa.no_pr = b.no_pr AND aa.sts_app = "Y") > 0
		// 			ORDER BY no_pr
		// 		')->result();
		// }

		$data = $this->db->query('
			SELECT 
				a.no_pr AS no_pr,
				a.so_number AS no_pengajuan,
				a.project AS project,
				a.booking_by AS booking_by,
				"" AS booking_by_name,
				a.booking_date AS booking_date,
				"1" AS pr_non_depart, 
				"0" AS pr_depart,
				"0" AS pr_asset
			FROM material_planning_base_on_produksi a
			WHERE 
				a.booking_date IS NOT NULL AND a.reject_status = 0 AND
				(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number) > 0 AND
				(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number AND aa.status_app = "Y") > 0 AND
				a.category IN ("pr material", "pr stok") AND
				a.metode_pembelian = "1" AND
				a.close_pr IS NULL

			UNION ALL

			SELECT 
				b.no_pr AS no_pr,
				b.no_pengajuan AS no_pengajuan,
				b.project_name AS project,
				b.created_by AS booking_by,
				"" AS booking_by_name,
				DATE_FORMAT(b.created_date, "%d %M %Y") AS booking_date,
					"0" AS pr_non_depart, 
					"1" AS pr_depart,
					"0" AS pr_asset
				FROM
					rutin_non_planning_header b
				WHERE
					b.status_id = "1" AND 
					(SELECT COUNT(aa.id) FROM rutin_non_planning_detail aa WHERE aa.no_pr = b.no_pr) > 0 AND
					(SELECT COUNT(aa.id) FROM rutin_non_planning_detail aa WHERE aa.no_pr = b.no_pr AND aa.sts_app = "Y") > 0 AND
					b.metode_pembelian = "1" AND
					b.close_pr IS NULL

			UNION ALL
			
			SELECT
				c.no_pr as no_pr,
				c.id as no_pengajuan,
				d.keterangan as project,
				c.created_by as booking_by,
				"" as booking_by_name,
				DATE_FORMAT(c.created_date, "%d %M %Y") AS booking_date,
				"0" AS pr_non_depart, 
				"0" AS pr_depart,
				"1" AS pr_asset
			FROM
				tran_pr_header c
				LEFT JOIN asset_planning d ON d.no_pr = c.no_pr
			WHERE
				c.app_status_3 = "Y" AND
				c.metode_pembelian = "1" AND
				c.close_pr IS NULL

			ORDER BY booking_date DESC
			')->result();
		$this->template->set('list_data', $data);
		$this->template->set('status_filter', $status_filter);

		$this->template->title('List Outstanding PO');
		$this->template->render('index');
		return array('row_count' => count($data));
	}

	private function renderAdd()
	{
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-pencil');
		$aktif = 'active';
		$deleted = '0';
		$customers = $this->db->get_where('customer', ['deleted' => 'N'])->result();
		$karyawan = $this->db->get_where('employee', ['deleted_by' => null])->result();
		$mata_uang = $this->db->get_where('master_kurs', ['deleted_by' => null])->result();
		$data = [
			'customers' => $customers,
			'karyawan' => $karyawan,
			'mata_uang' => $mata_uang,
		];
		$this->template->set('results', $data);
		$this->template->title('Purchase Request');
		$this->template->render('Add');
	}
	private function renderEdit()
	{
		$id = $this->uri->segment(3);
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-pencil');
		$aktif = 'active';
		$deleted = '0';
		$head = $this->db->query("SELECT * FROM tr_purchase_request  WHERE no_pr = ? ", array($id))->result();
		$detail = $this->db->query("SELECT * FROM dt_trans_pr  WHERE no_pr = ? ", array($id))->result();
		$customers = $this->db->get_where('customer', ['deleted' => 'N'])->result();
		$karyawan = $this->db->get_where('employee', ['deleted_by' => null])->result();
		$mata_uang = $this->db->get_where('master_kurs', ['deleted_by' => null])->result();
		$data = [
			'head' => $head,
			'detail' => $detail,
			'customers' => $customers,
			'karyawan' => $karyawan,
			'mata_uang' => $mata_uang,
		];
		$this->template->set('results', $data);
		$this->template->title('Purchase Request');
		$this->template->render('Edit');
	}
	private function renderAddPr()
	{
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-pencil');
		$aktif = 'active';
		$deleted = '0';
		$customers = $this->Pr_model->get_data('master_customers', 'deleted', $deleted);
		$karyawan = $this->Pr_model->get_data('ms_karyawan', 'deleted', $deleted);
		$mata_uang = $this->Pr_model->get_data('mata_uang', 'deleted' . $deleted);
		$data = [
			'customers' => $customers,
			'karyawan' => $karyawan,
			'mata_uang' => $mata_uang,
		];
		$this->template->set('results', $data);
		$this->template->title('Purchase Request');
		$this->template->render('Addpr');
	}
	private function renderPrintHeader1($id)
	{
		$id = $this->uri->segment(3);
		$data['header'] = $this->Pr_model->getHeaderPenawaran($id);
		if (empty($data['header'])) {
			return array('reason' => 'not_found');
		}
		$data['detail']  = $this->Pr_model->PrintDetail($id);
		$this->load->view('PrintHeader', $data);
	}
	private function renderPrintHeader($id)
	{
		ob_clean();
		ob_start();
		$id = $this->uri->segment(3);
		$data['header'] = $this->Pr_model->getHeaderPenawaran($id);
		if (empty($data['header'])) {
			ob_end_clean();
			return array('reason' => 'not_found');
		}
		$data['detail']  = $this->Pr_model->PrintDetail($id);
		$this->load->view('PrintHeader', $data);
		$html = ob_get_contents();

		require_once('./assets/html2pdf/html2pdf/html2pdf.class.php');
		$html2pdf = new HTML2PDF('P', 'A4', 'en', true, 'UTF-8', array(0, 0, 0, 0));
		$html2pdf->pdf->SetDisplayMode('fullpage');
		$html2pdf->WriteHTML($html);
		ob_end_clean();
		$html2pdf->Output('Penawaran.pdf', 'I');
	}
	private function renderEditHeader($id)
	{
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-pencil');
		$aktif = 'active';
		$deleted = '0';
		$head = $this->Pr_model->get_data('tr_penawaran', 'no_penawaran', $id);
		$customers = $this->Pr_model->get_data('master_customers', 'deleted', $deleted);
		$karyawan = $this->Pr_model->get_data('ms_karyawan', 'deleted', $deleted);
		$mata_uang = $this->Pr_model->get_data('mata_uang', 'deleted', $deleted);
		$data = [
			'customers' => $customers,
			'karyawan' => $karyawan,
			'head' => $head,
			'mata_uang' => $mata_uang,
		];
		$this->template->set('results', $data);
		$this->template->title('Add Penawaran');
		$this->template->render('EditHeader');
	}
	private function renderDetail()
	{
		$id = $this->uri->segment(3);
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-users');
		$deleted = '0';
		$detail = $this->Pr_model->getpenawaran($id);
		$header = $this->Pr_model->getHeaderPenawaran($id);
		$data = [
			'detail' => $detail,
			'header' => $header
		];
		$this->template->set('results', $data);
		$this->template->title('Penawaran');
		$this->template->render('detail');
	}

	private function renderEditPenawaran($id)
	{
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-pencil');
		$penawaran = $this->Pr_model->get_data('child_penawaran', 'id_child_penawaran', $id);
		$inventory_3 = $this->Pr_model->get_data_category();
		$data = [
			'penawaran' => $penawaran,
			'inventory_3' => $inventory_3,
		];
		$this->template->set('results', $data);
		$this->template->title('Edit Penawaran');
		$this->template->render('editPenawaran');
	}



	private function renderView($id)
	{
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-pencil');
		$header = $this->db->query("SELECT a.*, c.nm_customer, b.nm_lengkap AS nama_user FROM material_planning_base_on_produksi a LEFT JOIN users b ON b.id_user = a.booking_by LEFT JOIN customer c ON c.id_customer = a.id_customer WHERE a.no_pr = ? ", array($id))->result();
		if (empty($header)) {
			return array('reason' => 'not_found');
		}
		$detail     = $this->db
			->select('a.*, IF(b.nama IS NULL, e.stock_name, b.nama) as nm_product, if(b.code IS NULL, e.id_stock, b.code) as code_material, b.konversi as qty_pack, b.max_stok, b.min_stok, if(c.code IS NULL, f.code, c.code) as satuan_packing, if(d.code IS NULL, g.code, d.code) as unit_measure, h.category')
			->from('material_planning_base_on_produksi_detail a')
			->join('new_inventory_4 b', 'a.id_material=b.code_lv4', 'left')
			->join('ms_satuan c', 'c.id = b.id_unit_packing', 'left')
			->join('ms_satuan d', 'd.id = b.id_unit', 'left')
			->join('accessories e', 'e.id = a.id_material', 'left')
			->join('ms_satuan f', 'f.id = e.id_unit_gudang', 'left')
			->join('ms_satuan g', 'g.id = e.id_unit', 'left')
			->join('material_planning_base_on_produksi h', 'h.so_number = a.so_number', 'left')
			->where('a.so_number', $header[0]->so_number)
			->where('a.status_app', 'Y')
			->get()
			->result_array();
		$data = [
			'header' => $header,
			'detail' => $detail
		];
		$this->template->set('results', $data);
		$this->template->title('View P.R');
		$this->template->render('View');
	}

	private function renderViewAsset($id)
	{
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-pencil');
		$header = $this->db->query("SELECT a.*, c.nm_customer, b.nm_lengkap AS nama_user FROM material_planning_base_on_produksi a LEFT JOIN users b ON b.id_user = a.booking_by LEFT JOIN customer c ON c.id_customer = a.id_customer WHERE a.no_pr = ? ", array($id))->result();
		if (empty($header)) {
			return array('reason' => 'not_found');
		}
		$detail     = $this->db
			->select('a.*, IF(b.nama IS NULL, e.stock_name, b.nama) as nm_product, if(b.code IS NULL, e.id_stock, b.code) as code_material, b.konversi as qty_pack, b.max_stok, b.min_stok, if(c.code IS NULL, f.code, c.code) as satuan_packing, if(d.code IS NULL, g.code, d.code) as unit_measure, h.category')
			->from('material_planning_base_on_produksi_detail a')
			->join('new_inventory_4 b', 'a.id_material=b.code_lv4', 'left')
			->join('ms_satuan c', 'c.id = b.id_unit_packing', 'left')
			->join('ms_satuan d', 'd.id = b.id_unit', 'left')
			->join('accessories e', 'e.id = a.id_material', 'left')
			->join('ms_satuan f', 'f.id = e.id_unit_gudang', 'left')
			->join('ms_satuan g', 'g.id = e.id_unit', 'left')
			->join('material_planning_base_on_produksi h', 'h.so_number = a.so_number', 'left')
			->where('a.so_number', $header[0]->so_number)
			->where('a.status_app', 'Y')
			->get()
			->result_array();
		$data = [
			'header' => $header,
			'detail' => $detail
		];
		$this->template->set('results', $data);
		$this->template->title('View P.R');
		$this->template->render('view_asset');
	}

	private function renderViewDepart($id)
	{
		$data_Group	= $this->db->get('groups')->result();
		$header 	= $this->db->query("SELECT a.*, b.nm_lengkap as nm_user FROM rutin_non_planning_header a LEFT JOIN users b ON b.id_user = a.created_by WHERE a.no_pr = ? ", array($id))->result();
		$detail 	= $this->db->query("SELECT * FROM rutin_non_planning_detail WHERE no_pr = ? ", array($id))->result_array();
		$datacoa 	= $this->db->query("SELECT a.coa,b.nama FROM coa_category a join " . DBACC . ".coa_master b on a.coa=b.no_perkiraan WHERE a.tipe='NONRUTIN' order by a.coa")->result_array();
		$satuan		= $this->db->get_where('ms_satuan', array('deleted' => 'N'))->result_array();
		$tanda 		= (!empty($header)) ? 'Edit' : 'Add';
		if (!empty($approve)) {
			$tanda 		= ($approve == 'view') ? 'View' : 'Approve';
		}

		// print_r($header);
		// exit;

		$get_departement = $this->db->get('ms_department')->result();
		$data = array(
			'title'				=> $tanda . ' PR Departemen',
			'action'		=> strtolower($tanda),
			'header'		=> $header,
			'detail'		=> $detail,
			'datacoa'		=> $datacoa,
			'satuan'		=> $satuan,
			'id'			=> $id,
			'list_departement' => $get_departement
		);

		$this->template->set($data);
		$this->template->render('view_depart');
	}

	private function renderViewPenawaran($id)
	{
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-pencil');
		$penawaran = $this->Pr_model->get_data('child_penawaran', 'id_child_penawaran', $id);
		$inventory_3 = $this->Pr_model->get_data_category();
		$data = [
			'penawaran' => $penawaran,
			'inventory_3' => $inventory_3,
		];
		$this->template->set('results', $data);
		$this->template->title('Edit Penawaran');
		$this->template->render('viewPenawaran');
	}

	private function renderViewBentuk($id)
	{
		$id 	= $this->input->post('id');
		$bentuk = $this->db->get_where('ms_bentuk', array('id_bentuk' => $id))->result();
		$dimensi = $this->Bentuk_model->getDimensi($id);
		$data = [
			'bentuk' => $bentuk,
			'dimensi' => $dimensi,
		];
		$this->template->set('results', $data);
		$this->template->render('view_bentuk');
	}


	private function renderAddPenawaran($id)
	{
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-pencil');
		$headpenawaran = $this->Pr_model->get_data('tr_penawaran', 'no_penawaran', $id);
		$inventory_3 = $this->Pr_model->get_data_category();
		$data = [
			'inventory_3' => $inventory_3,
			'headpenawaran' => $headpenawaran
		];
		$this->template->set('results', $data);
		$this->template->title('Add Penawaran');
		$this->template->render('AddPenawaran');
	}

	private function renderAddMaterial()
	{
		$jumlah = $_GET['jumlah'] ?? '';
		if (!is_scalar($jumlah) || !ctype_digit((string)$jumlah) || strlen((string)$jumlah) > 6) {
			return array('reason' => 'invalid_input');
		}
		$loop = (int)$jumlah + 1;
		$material = $this->db->query("SELECT a.* FROM new_inventory_4 as a WHERE a.category = 'material' AND a.deleted_by IS NULL")->result();
		$list_supplier = $this->db->get_where('new_supplier', ['deleted_by' => null])->result();
		echo "
		<tr id='tr_$loop'>
		<td><select class='form-control select2' id='dt_idmaterial_$loop' name='dt[$loop][idmaterial]'	onchange ='CariProperties($loop)'>
		<option value=''>Pilih</option>";
		foreach ($material as $item) {
			echo "<option value='" . htmlspecialchars((string)$item->code_lv4, ENT_QUOTES, 'UTF-8') . "'>" . htmlspecialchars((string)$item->nama, ENT_QUOTES, 'UTF-8') . "</option>";
		}
		echo "</select></td>
		<td hidden id='bentuk_" . $loop . "'><input readonly type='text' class='form-control autoNumeric text-right' id='dt_bentuk_$loop' required name='dt[$loop][bentuk]' ></td>
		<td id='idbentuk_" . $loop . "' hidden><input readonly type='number' class='form-control' id='dt_idbentuk_$loop' required name='dt[$loop][idbentuk]' ></td>
		<td id='kodeproduk_" . $loop . "'><input readonly type='text' class='form-control' id='dt_kodeproduk_$loop' required name='dt[$loop][kodeproduk]' ></td>
		
		<td hidden><input type='text' class='form-control autoNumeric text-right' id='dt_odameter_$loop' 			required name='dt[$loop][odameter]' 	></td>
		<td><input type='number' class='form-control' id='dt_qty_$loop' 			required name='dt[$loop][qty]' ></td>
		<td hidden><input type='number' class='form-control maskMoney' id='dt_weight_$loop' 			required name='dt[$loop][weight]' 	onkeyup='HitungTweight(" . $loop . ")'></td>
		<td id='HasilTwight_" . $loop . "' hidden><input type='text' class='form-control autoNumeric text-right' id='dt_totalweight_$loop' 	required name='dt[$loop][totalweight]' ></td>
		<td hidden><input type='text' class='form-control text-right autoNumeric' id='dt_width_$loop' 	required name='dt[$loop][width]' ></td>
		<td hidden><input type='text' class='form-control text-right autoNumeric' id='dt_length_$loop' 	required name='dt[$loop][length]' ></td>
		<td id='supplier_" . $loop . "'><select class='form-control select3' id='dt_suplier_$loop' name='dt[$loop][suplier]'>
			<option value=''>- Select Supplier -</option>
		";

		foreach ($list_supplier as $supplier) {
			echo "<option value='" . htmlspecialchars((string)$supplier->id, ENT_QUOTES, 'UTF-8') . "'>" . htmlspecialchars((string)$supplier->nama, ENT_QUOTES, 'UTF-8') . "</option>";
		}

		echo "
		</select></td>
		<td><input type='text' class='form-control datepicker' readonly id='dt_tanggal_$loop' 	required name='dt[$loop][tanggal]' 	></td>
		<td><input type='text' class='form-control' id='dt_keterangan_$loop' 	required name='dt[$loop][keterangan]' 	></td>
		<td><button type='button' class='btn btn-sm btn-danger' title='Hapus Data' data-role='qtip' onClick='return HapusItem($loop);'><i class='fa fa-close'></i></button></td>
		</tr>
		";
		return array('row_count' => count($material));
	}
	private function renderCariBentuk()
	{
		$id_category3 = $_GET['idmaterial'] ?? '';
		$loop = $_GET['id'] ?? '';
		if (!is_scalar($id_category3) || (string)$id_category3 === '' || strlen((string)$id_category3) > 64
			|| !is_scalar($loop) || !ctype_digit((string)$loop) || strlen((string)$loop) > 6) {
			return array('reason' => 'invalid_input');
		}
		$kategory3	= $this->db->query("SELECT * FROM ms_inventory_category3 WHERE id_category3 = ? ", array($id_category3))->result();
		if (empty($kategory3)) {
			return array('reason' => 'not_found');
		}
		$id_bentuk = $kategory3[0]->id_bentuk;
		$bentukquery	= $this->db->query("SELECT * FROM ms_bentuk WHERE id_bentuk = ? ", array($id_bentuk))->result();
		if (empty($bentukquery)) {
			return array('reason' => 'not_found');
		}
		$bentuk_material = htmlspecialchars((string)$bentukquery[0]->nm_bentuk, ENT_QUOTES, 'UTF-8');
		echo "<input readonly type='text' class='form-control' value='" . $bentuk_material . "' id='dt_bentuk_" . $loop . "' required name='dt[" . $loop . "][bentuk]' >";
		return array('row_count' => 1);
	}
	private function renderCariIdBentuk()
	{
		$id_category3 = $_GET['idmaterial'] ?? '';
		$loop = $_GET['id'] ?? '';
		if (!is_scalar($id_category3) || (string)$id_category3 === '' || strlen((string)$id_category3) > 64
			|| !is_scalar($loop) || !ctype_digit((string)$loop) || strlen((string)$loop) > 6) {
			return array('reason' => 'invalid_input');
		}
		$kategory3	= $this->db->query("SELECT * FROM ms_inventory_category3 WHERE id_category3 = ? ", array($id_category3))->result();
		if (empty($kategory3)) {
			return array('reason' => 'not_found');
		}
		$id_bentuk = $kategory3[0]->id_bentuk;
		echo "<input readonly type='text' class='form-control' value='" . htmlspecialchars((string)$id_bentuk, ENT_QUOTES, 'UTF-8') . "' id='dt_idbentuk_" . $loop . "' required name='dt[" . $loop . "][idbentuk]' >";
		return array('row_count' => 1);
	}
	private function renderCariSupplier()
	{
		$loop = $_GET['id'] ?? '';
		if (!$this->paramDigits($loop)) {
			return array('reason' => 'invalid_input');
		}
		$supplier	= $this->db->query("SELECT a.* FROM  master_supplier a")->result();
		echo "<select class='form-control select2' id='dt_suplier_" . $loop . "' name='dt[" . $loop . "][suplier]'>
		<option value=''>Pilih</option>";
		foreach ($supplier as $item) {
			echo "<option value='" . $this->esc($item->id_suplier) . "'>" . $this->esc($item->name_suplier) . "</option>";
		}
		echo "</select>";
		return array('row_count' => count($supplier));
	}
	private function renderGetEmail()
	{
		$id_customer = $_GET['id_customer'] ?? '';
		if (!$this->paramKey($id_customer)) {
			return array('reason' => 'invalid_input');
		}
		$kategory3	= $this->db->query("SELECT * FROM master_customers WHERE id_customer = ? ", array($id_customer))->result();
		if (empty($kategory3)) {
			return array('reason' => 'not_found');
		}
		echo "<input type='email' class='form-control' id='email_customer' value='" . $this->esc($kategory3[0]->email) . "' required name='email_customer' >";
		return array('row_count' => 1);
	}
	private function renderHitungTwight()
	{
		$loop = $_GET['id'] ?? '';
		$dt_qty = $_GET['dt_qty'] ?? null;
		$dt_weight = $_GET['dt_weight'] ?? null;
		if (!$this->paramDigits($loop) || !$this->paramNumber($dt_qty) || !$this->paramNumber($dt_weight)) {
			return array('reason' => 'invalid_input');
		}
		// Kosong dihitung 0 (perilaku PHP 7 saat user baru mengetik); PHP 8 melempar TypeError untuk string kosong.
		$totalweight = ($dt_qty === '' ? 0 : $dt_qty) * ($dt_weight === '' ? 0 : $dt_weight);
		echo "<input type='number' value='" . $totalweight . "' class='form-control' id='dt_totalweight_$loop' 	required name='dt[$loop][totalweight]' >";
		return array('row_count' => 1);
	}
	private function renderGetSales()
	{
		$id_customer = $_GET['id_customer'] ?? '';
		if (!$this->paramKey($id_customer)) {
			return array('reason' => 'invalid_input');
		}
		$kategory3	= $this->db->query("SELECT * FROM master_customers WHERE id_customer = ? ", array($id_customer))->result();
		if (empty($kategory3)) {
			return array('reason' => 'not_found');
		}
		$id_karyawan = $kategory3[0]->id_karyawan;
		$karyawan	= $this->db->query("SELECT * FROM ms_karyawan WHERE id_karyawan = ? ", array($id_karyawan))->result();
		if (empty($karyawan)) {
			return array('reason' => 'not_found');
		}
		$nama_karyawan = $karyawan[0]->nama_karyawan;
		echo "	<div class='col-md-8' hidden>
					<input type='text' class='form-control' id='nama_sales' value='" . $this->esc($id_karyawan) . "' required name='nama_sales' readonly placeholder='Sales Marketing'>
				</div>
				<div class='col-md-8'>
					<input type='text' class='form-control' id='id_sales' value='" . $this->esc($nama_karyawan) . "'  required name='id_sales' readonly placeholder='Sales Marketing'>
				</div>";
		return array('row_count' => 1);
	}
	private function renderGetPic()
	{
		$id_customer = $_GET['id_customer'] ?? '';
		if (!$this->paramKey($id_customer)) {
			return array('reason' => 'invalid_input');
		}
		$kategory3	= $this->db->query("SELECT * FROM child_customer_pic WHERE id_customer = ? ", array($id_customer))->result();
		echo "<select id='pic_customer' name='pic_customer' class='form-control select' required>
				<option value=''>--Pilih--</option>";
		foreach ($kategory3 as $pic) {
			echo "<option value='" . $this->esc($pic->name_pic) . "'>" . $this->esc($pic->name_pic) . "</option>";
		}
		echo "</select>";
		return array('row_count' => count($kategory3));
	}

	private function renderCariThickness()
	{
		$id_category3 = $_GET['id_category3'] ?? '';
		if (!$this->paramKey($id_category3)) {
			return array('reason' => 'invalid_input');
		}
		$kategory3	= $this->db->query("SELECT * FROM child_inven_dimensi WHERE id_category3 = ? ", array($id_category3))->result();
		if (empty($kategory3)) {
			return array('reason' => 'not_found');
		}
		echo "<input type='text' class='form-control' readonly id='thickness' value='" . $this->esc($kategory3[0]->nilai_dimensi) . "' required name='thickness' placeholder='Bentuk Material'>";
		return array('row_count' => 1);
	}
	private function renderCariDensity()
	{
		$id_category3 = $_GET['id_category3'] ?? '';
		if (!$this->paramKey($id_category3)) {
			return array('reason' => 'invalid_input');
		}
		$kategory3	= $this->db->query("SELECT * FROM ms_inventory_category3 WHERE id_category3 = ? ", array($id_category3))->result();
		if (empty($kategory3)) {
			return array('reason' => 'not_found');
		}
		echo "<input type='text' class='form-control' readonly id='density' value='" . $this->esc($kategory3[0]->density) . "' required name='density' placeholder='Bentuk Material'>";
		return array('row_count' => 1);
	}
	private function renderHitungKomisi()
	{
		$bottom = $_GET['bottom'] ?? null;
		$persenKomisi = $_GET['komisi'] ?? null;
		$persenProfit = $_GET['profit'] ?? null;
		if (!$this->paramNumber($bottom) || !$this->paramNumber($persenKomisi) || !$this->paramNumber($persenProfit)) {
			return array('reason' => 'invalid_input');
		}
		$bottom = ($bottom === '') ? 0 : $bottom;
		$komisi = $bottom * ($persenKomisi === '' ? 0 : $persenKomisi) / 100;
		$profit = $bottom * ($persenProfit === '' ? 0 : $persenProfit) / 100;
		$hasil = $bottom + $komisi + $profit;
		echo "<input type='text' class='form-control' value='$hasil' id='harga_penawaran'  required name='harga_penawaran' placeholder='Bentuk Material'>";
		return array('row_count' => 1);
	}

	private function renderCariKodeproduk()
	{
		$id_category3 = $_GET['idmaterial'] ?? '';
		$loop = $_GET['id'] ?? '';
		if (!$this->paramKey($id_category3) || !$this->paramDigits($loop)) {
			return array('reason' => 'invalid_input');
		}
		$kategory3	= $this->db->query("SELECT * FROM new_inventory_4 WHERE code_lv4 = ? ", array($id_category3))->result();
		if (empty($kategory3)) {
			return array('reason' => 'not_found');
		}
		echo "<input readonly type='text' class='form-control' value='" . $this->esc($kategory3[0]->code) . "' id='dt_kodeproduk_" . $loop . "' required name='dt[" . $loop . "][kodeproduk]' >";
		return array('row_count' => 1);
	}
	private function renderCariMsProfit()
	{
		$inven1 = $_GET['inven1'] ?? '';
		$berat = $_GET['forecast'] ?? '';
		if (!$this->paramKey($inven1) || !$this->paramNumber($berat) || $berat === '') {
			return array('reason' => 'invalid_input');
		}
		$maxprofit	= $this->db->query("SELECT max(maksimum) as maximum FROM ms_profit_material WHERE alloy = ? ", array($inven1))->result();
		$nilaimax = isset($maxprofit[0]) ? $maxprofit[0]->maximum : null;

		if ($berat > $nilaimax) {
			$profitaa	= $this->db->query("SELECT * FROM ms_profit_material WHERE alloy = ? AND minimum < ? AND maksimum  IS NULL   ", array($inven1, $berat))->result();
		} else {
			$profitaa	= $this->db->query("SELECT * FROM ms_profit_material WHERE  alloy = ? AND minimum < ? AND maksimum >= ?  ", array($inven1, $berat, $berat))->result();
		}
		if (empty($profitaa)) {
			return array('reason' => 'not_found');
		}
		echo $this->esc($profitaa[0]->profit) . " %";
		return array('row_count' => 1);
	}
	private function renderCariInven1()
	{
		$id_category3 = $_GET['id_category3'] ?? '';
		if (!$this->paramKey($id_category3)) {
			return array('reason' => 'invalid_input');
		}
		$kategory3	= $this->db->query("SELECT * FROM ms_inventory_category3 WHERE id_category3 = ? ", array($id_category3))->result();
		if (empty($kategory3)) {
			return array('reason' => 'not_found');
		}
		echo "<input type='text' class='form-control' id='inven1' value='" . $this->esc($kategory3[0]->id_category1) . "'  required name='inven1' placeholder='Bentuk Material'>";
		return array('row_count' => 1);
	}
	private function renderGetInven2()
	{
		$inventory_1 = $_GET['inventory_1'] ?? '';
		if (!$this->paramKey($inventory_1)) {
			return array('reason' => 'invalid_input');
		}
		$data = $this->Pr_model->level_2($inventory_1);
		echo "<select id='inventory_2' name='hd1[1][inventory_2]' class='form-control onchange='get_inv3()'  input-sm select2'>";
		echo "<option value=''>--Pilih--</option>";
		foreach ($data as $st) {
			echo "<option value='" . $this->esc($st->id_category1) . "'>" . $this->esc($st->nama) . "</option>";
		}
		echo "</select>";
		return array('row_count' => count($data));
	}
	private function renderGetInven3()
	{
		$inventory_2 = $_GET['inventory_2'] ?? '';
		if (!$this->paramKey($inventory_2)) {
			return array('reason' => 'invalid_input');
		}
		$data = $this->Pr_model->level_3($inventory_2);
		echo "<select id='inventory_3' name='hd1[1][inventory_3]' class='form-control input-sm select2'>";
		echo "<option value=''>--Pilih--</option>";
		foreach ($data as $st) {
			echo "<option value='" . $this->esc($st->id_category2) . "'>" . $this->esc($st->nama) . "</option>";
		}
		echo "</select>";
		return array('row_count' => count($data));
	}
	private function renderComposition($method)
	{
		$inventory_2 = $_GET['inventory_2'] ?? '';
		if (!$this->paramKey($inventory_2)) {
			return array('reason' => 'invalid_input');
		}
		$comp = $this->Pr_model->$method($inventory_2);
		$this->printCompositionRows($comp);
		return array('row_count' => count($comp));
	}
	private function renderDimension($method)
	{
		$id_bentuk = $_GET['id_bentuk'] ?? '';
		if (!$this->paramKey($id_bentuk)) {
			return array('reason' => 'invalid_input');
		}
		$dim = $this->Pr_model->$method($id_bentuk);
		$this->printDimensionRows($dim);
		return array('row_count' => count($dim));
	}
	private function runSaveEditInventorylama()
	{
		$session = $this->session->userdata('app_session');
		$code = $this->Pr_model->generate_id();
		$this->db->trans_begin();
		$id = $_POST['hd1']['1']['id_category3'];
		$numb1 = 0;
		//$head = $_POST['hd1'];
		foreach ($_POST['hd1'] as $h1) {
			$numb1++;

			$header1 =  array(
				'id_type'		        => $h1[inventory_1],
				'id_category1'		    => $h1[inventory_2],
				'id_category2'		    => $h1[inventory_3],
				'nama'		        	=> $h1[nm_inventory],
				'maker'		        	=> $h1[maker],
				'density'		        => $h1[density],
				'hardness'		        => $h1[hardness],
				'id_bentuk'		        => $h1[id_bentuk],
				'id_surface'		    => $h1[id_surface],
				'mountly_forecast'		=> $h1[mountly_forecast],
				'safety_stock'		    => $h1[safety_stock],
				'order_point'		    => $h1[order_point],
				'maksimum'		    	=> $h1[maksimum],
				'aktif'					=> 'aktif',
				'created_on'		=> date('Y-m-d H:i:s'),
				'created_by'		=> $this->auth->user_id(),
				'deleted'			=> '0'
			);
			//Add Data
			$this->db->where('id_category3', $id)->update("ms_inventory_category3", $data);
		}
		$this->db->delete('child_inven_suplier', array('id_category3' => $id));
		if (empty($_POST['data1'])) {
		} else {
			$numb2 = 0;
			foreach ($_POST['data1'] as $d1) {
				$numb2++;
				$data1 =  array(
					'id_category3' => $code,
					'id_suplier' => $d1[id_supplier],
					'lead' => $d1[lead],
					'minimum' => $d1[minimum],
					'deleted' => '0',
					'created_on' => date('Y-m-d H:i:s'),
					'created_by' => $this->auth->user_id(),
				);
				//Add Data
				$this->db->insert('child_inven_suplier', $data1);
			}
		}
		if (empty($_POST['compo'])) {
		} else {
			$numb3 = 0;
			foreach ($_POST['compo'] as $c1) {
				$numb3++;
				$comp =  array(
					'id_category3' => $code,
					'id_compotition' => $c1[id_compotition],
					'nilai_compotition' => $c1[jumlah_kandungan],
					'deleted' => '0',
					'created_on' => date('Y-m-d H:i:s'),
					'created_by' => $this->auth->user_id(),
				);
				//Add Data
				$this->db->insert('child_inven_compotition', $comp);
			}
		}
		if (empty($_POST['dimens'])) {
		} else {
			$numb4 = 0;
			foreach ($_POST['dimens'] as $dm) {
				$numb4++;
				$dms =  array(
					'id_category3' => $code,
					'id_dimensi' => $dm[id_dimensi],
					'nilai_dimensi' => $dm[nilai_dimensi],
					'deleted' => '0',
					'created_on' => date('Y-m-d H:i:s'),
					'created_by' => $this->auth->user_id(),
				);
				//Add Data
				$this->db->insert('child_inven_dimensi', $dms);
			}
		}
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$status	= array(
				'pesan'		=> 'Gagal Save Item. Thanks ...',
				'status'	=> 0
			);
		} else {
			$this->db->trans_commit();
			$status	= array(
				'pesan'		=> 'Success Save Item. invenThanks ...',
				'status'	=> 1
			);
		}

		return array('response' => $status, 'reason' => ($status['status'] == 1) ? null : 'write_failed');
	}
	private function runSaveEditInventoryOld()
	{
		$session = $this->session->userdata('app_session');
		$code = $this->Pr_model->generate_id();
		$this->db->trans_begin();
		$id = $_POST['hd1']['1']['id_category3'];
		$numb1 = 0;
		//$head = $_POST['hd1'];
		foreach ($_POST['hd1'] as $h1) {
			$numb1++;

			$header1 =  array(
				'id_type'		        => $h1[inventory_1],
				'id_category1'		    => $h1[inventory_2],
				'id_category2'		    => $h1[inventory_3],
				'nama'		        	=> $h1[nm_inventory],
				'maker'		        	=> $h1[maker],
				'density'		        => $h1[density],
				'hardness'		        => $h1[hardness],
				'id_bentuk'		        => $h1[id_bentuk],
				'id_surface'		    => $h1[id_surface],
				'mountly_forecast'		=> $h1[mountly_forecast],
				'safety_stock'		    => $h1[safety_stock],
				'order_point'		    => $h1[order_point],
				'maksimum'		    	=> $h1[maksimum],
				'aktif'					=> 'aktif',
				'created_on'		=> date('Y-m-d H:i:s'),
				'created_by'		=> $this->auth->user_id(),
				'deleted'			=> '0'
			);
			//Add Data
			$this->db->where('id_category3', $id)->update("ms_inventory_category3", $data);
		}
		if (empty($_POST['data1'])) {
		} else {
			$numb2 = 0;
			foreach ($_POST['data1'] as $d1) {
				$numb2++;
				$data1 =  array(
					'id_category3' => $id,
					'id_suplier' => $d1[id_supplier],
					'lead' => $d1[lead],
					'minimum' => $d1[minimum],
					'deleted' => '0',
					'created_on' => date('Y-m-d H:i:s'),
					'created_by' => $this->auth->user_id(),
				);
				//Add Data
				$this->db->insert('child_inven_suplier', $data1);
			}
		}
		if (empty($_POST['compo'])) {
		} else {
			$numb3 = 0;
			foreach ($_POST['compo'] as $c1) {
				$numb3++;
				$comp =  array(
					'id_category3' => $id,
					'id_compotition' => $c1[id_compotition],
					'nilai_compotition' => $c1[jumlah_kandungan],
					'deleted' => '0',
					'created_on' => date('Y-m-d H:i:s'),
					'created_by' => $this->auth->user_id(),
				);
				//Add Data
				$this->db->insert('child_inven_compotition', $comp);
			}
		}
		if (empty($_POST['dimens'])) {
		} else {
			$numb4 = 0;
			foreach ($_POST['dimens'] as $dm) {
				$numb4++;
				$dms =  array(
					'id_category3' => $id,
					'id_dimensi' => $dm[id_dimensi],
					'nilai_dimensi' => $dm[nilai_dimensi],
					'deleted' => '0',
					'created_on' => date('Y-m-d H:i:s'),
					'created_by' => $this->auth->user_id(),
				);
				//Add Data
				$this->db->insert('child_inven_dimensi', $dms);
			}
		}
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$status	= array(
				'pesan'		=> 'Gagal Save Item. Thanks ...',
				'status'	=> 0
			);
		} else {
			$this->db->trans_commit();
			$status	= array(
				'pesan'		=> 'Success Save Item. invenThanks ...',
				'status'	=> 1
			);
		}

		return array('response' => $status, 'reason' => ($status['status'] == 1) ? null : 'write_failed');
	}



	private function renderIndexApproval()
	{
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-users');
		$data = $this->db->query('
			SELECT a.*
			FROM material_planning_base_on_produksi a
			WHERE 
				a.category="pr material" AND 
				a.booking_date IS NOT NULL AND
				(SELECT COUNT(aa.id) FROM material_planning_base_on_produksi_detail aa WHERE aa.so_number = a.so_number) AND
				a.sts_req_app = "1" AND
				a.app_req = "0"
			ORDER BY a.so_number
		')->result();
		$this->template->set('results', $data);
		$this->template->title('Approval Purchase Request');
		$this->template->render('index_approval');
		return array('row_count' => count($data));
	}

	private function runUpdateDtpr()
	{
		$dtpr = $this->db->query("SELECT a.* FROM dt_trans_pr as a")->result();
		if ($this->db->trans_begin() === false) {
			return array('reason' => 'begin_failed');
		}
		$updated = 0;
		$skipped = 0;
		foreach ($dtpr as $dt) {
			$idmaterial = $dt->idmaterial;
			$material = $this->db->query("SELECT a.* FROM ms_inventory_category3 as a WHERE id_category3 = ?", array($idmaterial))->row();
			// Kategori tidak ada: lewati, jangan menimpa kode_barang dengan kosong.
			if (empty($material)) {
				$skipped++;
				continue;
			}
			$ok = $this->db->query("UPDATE dt_trans_pr SET kode_barang = ? WHERE idmaterial = ?", array($material->kode_barang, $idmaterial));
			if ($ok === false) {
				$this->db->trans_rollback();
				return array('reason' => 'write_failed');
			}
			$updated++;
		}
		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			return array('reason' => 'commit_failed');
		}
		return array('row_count' => $updated, 'skipped_count' => $skipped);
	}

	private function runRequestApproval()
	{
		return $this->updateApprovalFlags(array('sts_req_app' => 1));
	}

	private function runApproval()
	{
		return $this->updateApprovalFlags(array('sts_req_app' => 1, 'app_req' => 1));
	}

	private function updateApprovalFlags($set)
	{
		$post = $this->input->post();
		$so_number = (is_array($post) && isset($post['so_number'])) ? $post['so_number'] : '';
		if (!$this->paramKey($so_number)) {
			return array('reason' => 'invalid_input');
		}
		$row = $this->db->query("SELECT so_number FROM material_planning_base_on_produksi WHERE so_number = ? ", array($so_number))->row();
		if (empty($row)) {
			return array('reason' => 'not_found');
		}
		if ($this->db->trans_begin() === false) {
			return array('reason' => 'begin_failed');
		}
		$updated = $this->db->update('material_planning_base_on_produksi', $set, [
			'so_number' => $so_number
		]);
		if ($updated === false || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			return array('reason' => 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			$this->db->trans_rollback();
			return array('reason' => 'commit_failed');
		}
		return array('id' => (string)$so_number, 'row_count' => 1);
	}

	private function renderPrintH2()
	{
		ob_clean();
		ob_start();
		$id = $this->uri->segment(3);
		$data['header'] = $this->db->query("SELECT a.*, b.nm_customer, b.alamat, c.name as country_name, d.nm_pic, d.hp, d.email_pic, b.fax, x.category as kategori_pr FROM material_planning_base_on_produksi as a LEFT JOIN material_planning_base_on_produksi x ON x.so_number = a.so_number LEFT JOIN customer b ON b.id_customer = a.id_customer LEFT JOIN country_all c ON c.iso3 = b.country_code LEFT JOIN customer_pic d ON d.id_pic = b.id_pic WHERE a.so_number = ? ", array($id))->result();
		if (empty($data['header'])) {
			ob_end_clean();
			return array('reason' => 'not_found');
		}
		$data['detail']  = $this->db->query("SELECT a.*, if(b.code IS NULL, e.id_stock, b.code) as code, if(b.nama IS NULL, e.stock_name, b.nama) as nama, if(b.konversi IS NULL, if(e.konversi <= 0, 1, e.konversi), b.konversi) as konversi, if(c.code IS NULL, f.code, c.code) as satuan, if(d.code IS NULL, g.code, d.code) as satuan_packing FROM material_planning_base_on_produksi_detail a 
		LEFT JOIN new_inventory_4 b ON b.code_lv4 = a.id_material 
		LEFT JOIN ms_satuan c ON c.id = b.id_unit
		LEFT JOIN ms_satuan d ON d.id = b.id_unit_packing
		LEFT JOIN accessories e ON e.id = a.id_material
		LEFT JOIN ms_satuan f ON f.id = e.id_unit
		LEFT JOIN ms_satuan g ON g.id = e.id_unit_gudang
		WHERE a.so_number = ? ", array($id))->result();
		// $data['detailsum'] = $this->db->query("SELECT AVG(width) as totalwidth, AVG(qty) as totalqty FROM dt_trans_po WHERE no_po = '" . $id . "' ")->result();
		$this->load->view('Print', $data);
		$html = ob_get_contents();

		// print_r($data['header']);
		// exit;

		require_once('./assets/html2pdf/html2pdf/html2pdf.class.php');
		$html2pdf = new HTML2PDF('P', 'A4', 'en', true, 'UTF-8', array(10, 5, 10, 5));
		$html2pdf->pdf->SetDisplayMode('fullpage');
		$html2pdf->WriteHTML($html);
		ob_end_clean();
		$html2pdf->Output('Purchase Request.pdf', 'I');

		// $this->template->title('Testing');
		// $this->template->render('print2');
	}
}
