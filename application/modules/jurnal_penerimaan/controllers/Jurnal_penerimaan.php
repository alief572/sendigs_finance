<?php
defined('BASEPATH') or exit('No direct script access allowed');


class Jurnal_penerimaan extends Admin_Controller
{
	protected $viewPermission     = 'Jurnal_Penerimaan.View';
	protected $addPermission      = 'Jurnal_Penerimaan.Add';
	protected $managePermission = 'Jurnal_Penerimaan.Manage';
	protected $deletePermission = 'Jurnal_Penerimaan.Delete';

	protected $consultant;
	protected $accounting_vuca;
	protected $accounting_sustain;
	protected $accounting_stm;

    //============================================= AUDIT TRAIL =============================================

    private $auditOwned = false;
    private $auditReason = null;
    private $auditData = array();

    private function auditBegin($method)
    {
        $this->auditOwned = false;
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
        // Saat dipanggil Jurnal All, event sudah dibuka di sana: controller ini tidak membuat atau menutup event.
        if (isset($this->module_audit_recorder)) {
            $this->auditOwned = (bool) $this->module_audit_recorder->begin('jurnal_penerimaan', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'reason', 'outcome'));
        }
    }

    private function completeAudit($message, $status, $data = array())
    {
        if ($this->auditOwned) {
            $this->auditOwned = false;
            $this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null));
        }
    }

    private function auditId($value, $key = 'id')
    {
        if (is_scalar($value) && preg_match('/^[A-Za-z0-9.\-\/]{1,50}$/D', (string) $value)) $this->auditData[$key] = (string) $value;
    }

    /** $posting: hasil dibaca dari JSON handler; selain status/save = 1 dicatat gagal. */
    private function audited($method, $label, $run, $posting = false)
    {
        $this->auditBegin($method);
        if ($posting) {
            $this->auditData['action'] = strpos($method, 'revisi') !== false ? 'revise' : 'post';
            $this->auditId($_POST['id'] ?? null);
        }
        ob_start();
        try {
            $this->$run();
        } catch (Throwable $e) {
            ob_end_clean();
            $this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
        $output = (string) ob_get_clean();
        echo $output;
        if ($posting && $this->auditReason === null) {
            $reply = json_decode(trim($output), true);
            $flag = is_array($reply) ? ($reply['save'] ?? $reply['status'] ?? null) : null;
            if ($flag === null) $this->auditReason = 'unknown_result';
            elseif ((string) (int) $flag !== '1') $this->auditReason = 'posting_failed';
        }
        if ($this->auditReason !== null) {
            $this->completeAudit($label . ' gagal', 0, array('reason' => $this->auditReason, 'outcome' => $this->auditReason === 'permission_denied' ? 'denied' : 'failed'));
            return;
        }
        $this->completeAudit($label, 1, array('outcome' => 'success'));
    }

	public function __construct()
	{
		parent::__construct();
		$this->load->library(array('upload', 'Image_lib'));
		$this->load->model(array(
			'Jurnal_penerimaan/Jurnal_penerimaan_model',
			'Jurnal_penerimaan/Jurnal_penerimaan_nomor_model'
		));
		$this->template->title('Jurnal');
		$this->template->page_icon('fa fa-building-o');

		date_default_timezone_set('Asia/Bangkok');

		$this->consultant = $this->load->database('consultant', true);
		$this->accounting_vuca = $this->load->database('accounting_vuca', true);
		$this->accounting_sustain = $this->load->database('accounting_sustain', true);
		$this->accounting_stm = $this->load->database('accounting_stm', true);
	}

    public function index()
    {
        $this->audited('index', 'Membuka jurnal penerimaan', 'runIndex');
    }

	private function runIndex()
	{
		$get_cust_jurnal = $this->Jurnal_penerimaan_model->get_cust_jurnal();
		$get_no_invoice_jurnal = $this->Jurnal_penerimaan_model->get_no_invoice_jurnal();
		$get_company_jurnal = $this->Jurnal_penerimaan_model->get_company_jurnal();

		$data = [
			'list_customer' => $get_cust_jurnal,
			'list_no_invoice' => $get_no_invoice_jurnal,
			'list_company' => $get_company_jurnal
		];

		$this->template->set($data);
		$this->template->title('Jurnal Penerimaan');
		$this->template->render('index');
	}

    public function add_jurnal()
    {
        $this->audited('add_jurnal', 'Membuka form posting jurnal penerimaan', 'runAddJurnal');
    }

	private function runAddJurnal()
	{
		$id = $this->input->post('id');

		$get_jurnal = $this->db->get_where('tr_jurnal', ['id' => $id])->row();

		$this->db->select('a.*');
		$this->db->from('tr_jurnal a');
		$this->db->where('a.no_transaksi', $get_jurnal->no_transaksi);
		$this->db->where('a.jenis_transaksi', $get_jurnal->jenis_transaksi);
		$this->db->where('a.sts <>', '1');
		$get_all_jurnal = $this->db->get()->result();

		$hasil = '<input type="hidden" name="id" value="' . $id . '">';

		$hasil .= '<table class="table table-striped">';
		$hasil .= '<thead>';
		$hasil .= '<tr>';
		$hasil .= '<td class="text-center">Tanggal</td>';
		$hasil .= '<td class="text-center">Tipe</td>';
		$hasil .= '<td class="text-center">No. COA</td>';
		$hasil .= '<td class="text-center">Keterangan</td>';
		$hasil .= '<td class="text-center">No. Reff</td>';
		$hasil .= '<td class="text-center">Debit</td>';
		$hasil .= '<td class="text-center">Kredit</td>';
		$hasil .= '</tr>';
		$hasil .= '</thead>';
		$hasil .= '<tbody>';

		$no = 0;
		$ttl_debit = 0;
		$ttl_kredit = 0;
		foreach ($get_all_jurnal as $item) {
			$no++;

			$hasil .= '<tr>';

			$hasil .= '<td class="text-center">';
			$hasil .= date('d F Y', strtotime($item->tgl_jurnal));
			$hasil .= '<input type="hidden" name="jurnal[' . $no . '][id]" value="' . $item->id . '">';
			$hasil .= '</td>';
			$hasil .= '<td class="text-center">' . $item->jenis_transaksi . '</td>';
			$hasil .= '<td class="text-center">' . $item->coa . '</td>';
			$hasil .= '<td class="text-center">';
			$hasil .= '<textarea class="form-control form-control-sm" name="jurnal[' . $no . '][keterangan]">' . $item->keterangan . '</textarea>';
			$hasil .= '</td>';
			$hasil .= '<td class="text-center">';
			$hasil .= $item->no_transaksi;
			$hasil .= '<input type="hidden" name="jurnal[' . $no . '][no_transaksi]">';
			$hasil .= '</td>';
			$hasil .= '<td class="text-center">';
			$hasil .= '<input type="input" class="form-control form-control-sm text-right" name="jurnal[' . $no . '][debit]" value="' . number_format($item->debit) . '" readonly>';
			$hasil .= '</td>';
			$hasil .= '<td class="text-center">';
			$hasil .= '<input type="input" class="form-control form-control-sm text-right" name="jurnal[' . $no . '][kredit]" value="' . number_format($item->kredit) . '" readonly>';
			$hasil .= '</td>';

			$hasil .= '</tr>';

			$ttl_debit += $item->debit;
			$ttl_kredit += $item->kredit;
		}

		$hasil .= '</tbody>';
		$hasil .= '<tfoot>';
		$hasil .= '<tr>';
		$hasil .= '<th class="text-right" colspan="6	">Total</th>';
		$hasil .= '<td class="text-right">';
		$hasil .= '<input type="text" class="form-control form-control-sm text-right" name="ttl_debit" value="' . number_format($ttl_debit) . '" readonly>';
		$hasil .= '</td>';
		$hasil .= '<td class="text-right">';
		$hasil .= '<input type="text" class="form-control form-control-sm text-right" name="ttl_kredit" value="' . number_format($ttl_kredit) . '" readonly>';
		$hasil .= '</td>';
		$hasil .= '</tr>';
		$hasil .= '</tfoot>';
		$hasil .= '</table>';

		echo $hasil;
	}

    public function modal_posting_jurnal()
    {
        $this->audited('modal_posting_jurnal', 'Membuka konfirmasi posting jurnal penerimaan', 'runModalPostingJurnal');
    }

	private function runModalPostingJurnal()
	{
		$id = $this->input->post('id');

		$get_jurnal = $this->db->get_where('tr_jurnal', ['id' => $id])->row();
		$get_jurnal_detail = $this->db->get_where('tr_jurnal', ['no_transaksi' => $get_jurnal->no_transaksi, 'jenis_transaksi' => $get_jurnal->jenis_transaksi])->result();

		$data = [
			'jurnal_header' => $get_jurnal_detail,
			'id' => $id
		];

		$this->load->view('posting_jurnal', $data);
	}

    public function save_posting_jurnal()
    {
        $this->audited('save_posting_jurnal', 'Memposting jurnal penerimaan', 'runSavePostingJurnal', true);
    }

    private function runSavePostingJurnal()
    {
        // Izin diperiksa sebelum mengambil lock database (pemeriksaan di dalam tetap ada).
        if (!$this->allowJournalAction()) { return; }
        require_once dirname(__DIR__,2).'/invoicing/libraries/Invoice_consulting_service.php';
        $service=new Invoice_consulting_service($this);
        return $service->serialized(function(){return $this->serialized_save_posting_jurnal();});
    }

	private function serialized_save_posting_jurnal()
	{
        if (!$this->allowJournalAction()) { return; }
        require_once dirname(__DIR__, 2).'/invoicing/libraries/Consulting_posting.php';
        $consultingAnchor=$this->db->get_where('tr_jurnal',array('id'=>$this->input->post('id')))->row_array();
        if ($consultingAnchor && $consultingAnchor['jenis_transaksi']==='Unlocated Penerimaan') {
            require_once dirname(__DIR__, 2).'/unlocated_penerimaan/libraries/Unlocated_journal.php';
            echo json_encode((new Unlocated_journal($this))->post($consultingAnchor['id']));
            return;
        }
        if ($consultingAnchor) {
            $consultingHeader=$this->db->get_where('tr_penerimaan_piutang',array('no_surat'=>$consultingAnchor['no_transaksi']))->row_array();
            if ((int)($consultingHeader['consulting_batch']??0)===3) {
                $posting=new Consulting_posting($this);
                echo json_encode($posting->receipt($consultingAnchor['id']));
                return;
            }
        }

		$post = $this->input->post();

		$get_jurnal        = $this->db->get_where('tr_jurnal', ['id' => $post['id']])->row();
		$get_jurnal_detail = $this->db->get_where('tr_jurnal', [
			'no_transaksi'    => $get_jurnal->no_transaksi,
			'jenis_transaksi' => $get_jurnal->jenis_transaksi,
		])->result();

		if ($get_jurnal->jenis_transaksi !== 'Penerimaan Piutang') {
			echo json_encode(['status' => 0, 'msg' => 'Jenis transaksi tidak valid.']);
			return;
		}

		if ($this->db->trans_begin() === false) { echo json_encode(['status'=>0,'msg'=>'Gagal memulai transaksi jurnal.']); return; }

		try {
			// Lookup invoice melalui tr_penerimaan_piutang_detail berdasarkan no_surat (no_transaksi)
			$get_penerimaan_detail = $this->db->get_where('tr_penerimaan_piutang_detail', ['id_header' => $get_jurnal->no_transaksi])->row();
			$get_invoicing = $this->db->get_where('tr_invoicing', ['id' => $get_penerimaan_detail->id_inv])->row();
			$get_penawaran = $this->consultant->get_where('kons_tr_penawaran', ['id_quotation' => $get_invoicing->id_penawaran])->row();
			$get_spk_penawaran = $this->consultant->get_where('kons_tr_spk_penawaran', ['id_spk_penawaran' => $get_invoicing->id_spk_penawaran])->row();
			$get_penawaran_non_konsultasi = $this->consultant->get_where('kons_tr_penawaran_non_konsultasi', ['id_penawaran' => $get_invoicing->id_penawaran])->row();

			if (empty($get_penawaran->company)) {
				$id_company = $get_spk_penawaran->id_company ?? $get_penawaran_non_konsultasi->id_company;
			} else {
				$id_company = $get_penawaran->company;
			}

			$acc_db        = $this->_get_accounting_db($id_company);

			$Nomor_BUM = $this->Jurnal_penerimaan_nomor_model->get_Nomor_Jurnal_BUM('101', $get_invoicing->tanggal_invoice, $id_company);
			$nilai     = ($get_jurnal->debit > 0) ? $get_jurnal->debit : $get_jurnal->kredit;

			// Insert header penerimaan
			if ($acc_db->insert('jarh', [
				'nomor'       => $Nomor_BUM,
				'tgl'         => $get_jurnal->tgl_jurnal,
				'jml'         => $nilai,
				'kdcab'       => '101',
				'jenis_reff'  => 'BUM',
				'no_reff'     => $get_jurnal->no_transaksi,
				'customer'    => $get_invoicing->nm_customer,
				'terima_dari' => $this->auth->user_name(),
				'jenis_ar'    => 'BUM',
				'note'        => $get_jurnal->keterangan,
				'user_id'     => $this->auth->user_id(),
				'tgl_invoice' => $get_invoicing->tanggal_invoice,
			]) === false) { throw new RuntimeException('Gagal menulis jurnal penerimaan.'); }

			// Build dan insert jurnal detail sekaligus (batch)
			$arr_jurnal = [];
			foreach ($get_jurnal_detail as $item) {
				$arr_jurnal[] = [
					'tipe'          => 'BUM',
					'nomor'         => $Nomor_BUM,
					'tanggal'       => $item->tgl_jurnal,
					'no_perkiraan'  => $item->coa,
					'keterangan'    => $item->keterangan,
					'no_reff'       => $get_jurnal->no_transaksi,
					'debet'         => $item->debit,
					'kredit'        => $item->kredit,
					'id_perusahaan' => $item->id_company,
					'nm_perusahaan' => $item->nm_company,
				];
			}
			if ($acc_db->insert_batch('jurnal', $arr_jurnal) === false) { throw new RuntimeException('Gagal menulis jurnal penerimaan.'); }

			// Update status jurnal & counter cabang
			if ($this->db->update('tr_jurnal', ['sts' => '1'], [
				'no_transaksi'    => $get_jurnal->no_transaksi,
				'jenis_transaksi' => $get_jurnal->jenis_transaksi,
			]) === false) { throw new RuntimeException('Gagal menulis jurnal penerimaan.'); }
			if ($acc_db->query('UPDATE pastibisa_tb_cabang SET nobum = nobum + 1 WHERE nocab = "101"') === false) { throw new RuntimeException('Gagal menulis jurnal penerimaan.'); }

			if ($this->db->trans_commit() === false) { throw new RuntimeException('Commit jurnal gagal. Periksa status sebelum mencoba kembali.'); }

			echo json_encode(['status' => 1, 'msg' => 'Posting jurnal ke Tras Sukses!', 'accounting_numbers'=>[['company'=>(string)$id_company,'number'=>$Nomor_BUM]]]);
		} catch (Exception $e) {
			$this->db->trans_rollback();

			echo json_encode(['status' => 0, 'msg' => $e->getMessage()]);
		}
	}

	private function _get_accounting_db($id_company)
	{
		if ($id_company == '4') {
			return $this->accounting_vuca;
		} elseif ($id_company == '7' || $id_company == '1' || $id_company == '6') {
			return $this->accounting_stm;
		} else {
			return $this->accounting_sustain;
		}
	}

    public function download_excel()
    {
        $this->audited('download_excel', 'Mengunduh jurnal penerimaan', 'runDownloadExcel');
    }

	private function runDownloadExcel()
	{
		$klien = $this->input->get('klien');
		$no_invoice = $this->input->get('no_invoice');
		$company = $this->input->get('company');

		$filter = [
			'b.id_customer' => $klien,
			'b.no_invoice' => $no_invoice,
			'd.id' => $company
		];

		$this->db->select('a.id, a.tgl_jurnal, a.no_transaksi, a.coa, a.nm_coa, a.debit, a.kredit, a.sts, SUM(a.debit) as total_debit, b.nm_customer, COALESCE(b.nm_project, f.nm_project) as nm_project, b.no_invoice, b.id_spk_penawaran, d.id as id_company, d.nm_company, e.name as nm_divisi', FALSE);
		$this->db->from('tr_jurnal a');
		$this->db->join('(SELECT id_header, MIN(id_inv) as id_inv FROM tr_penerimaan_piutang_detail GROUP BY id_header) ppd', 'ppd.id_header = a.no_transaksi', 'left', FALSE);
		$this->db->join('tr_invoicing b', 'b.id = ppd.id_inv', 'left');
		$this->db->join(DBCNL . '.kons_tr_penawaran c', 'c.id_quotation = b.id_penawaran', 'left');
		$this->db->join(DBCNL . '.kons_tr_spk_penawaran f', 'f.id_spk_penawaran = b.id_spk_penawaran', 'left');
		$this->db->join(DBCNL . '.kons_tr_company d', 'd.id = COALESCE(c.company, f.id_company)', 'left', FALSE);
		$this->db->join('hris_divisions e', 'e.id = COALESCE(c.id_divisi, f.id_divisi)', 'left', FALSE);
		$this->db->where('a.jenis_transaksi', 'Penerimaan Piutang');
		$this->db->where('a.sts <>', '1');
		$this->db->where('b.no_invoice IS NOT NULL');

		foreach ($filter as $key => $value) {
			if (!empty($value)) {
				$this->db->where($key, $value);
			}
		}

		$this->db->group_start();
		$this->db->where('a.debit >', 0);
		$this->db->or_where('a.kredit >', 0);
		$this->db->group_end();

		$this->db->group_by('a.no_transaksi');
		$this->db->order_by('a.created_date', 'desc');

		$get_data_jurnal = $this->db->get()->result();

		$this->load->view('download_excel', ['list_jurnal' => $get_data_jurnal]);
	}

    public function update_sts_revisi_jurnal()
    {
        $this->audited('update_sts_revisi_jurnal', 'Meminta revisi jurnal penerimaan', 'runUpdateStsRevisiJurnal', true);
    }

	private function runUpdateStsRevisiJurnal()
	{
        if (!$this->allowJournalAction()) { return; }
		$this->Jurnal_penerimaan_model->update_sts_revisi_jurnal();
	}

    public function get_data_jurnal_invoicing()
    {
        $this->audited('get_data_jurnal_invoicing', 'Data jurnal penerimaan', 'runGetDataJurnalInvoicing');
    }

	private function runGetDataJurnalInvoicing()
	{
		$this->Jurnal_penerimaan_model->get_data_jurnal_invoicing();
	}
    private function allowJournalAction()
    {
        if ($this->input->method(true) === 'POST' && (has_permission($this->managePermission) || has_permission('Jurnal_All.Manage'))) return true;
        $this->output->set_status_header(403);
        $this->auditReason = 'permission_denied';
        echo json_encode(['status'=>0,'save'=>0,'msg'=>'Anda tidak memiliki akses untuk aksi jurnal ini.']);
        return false;
    }
}
