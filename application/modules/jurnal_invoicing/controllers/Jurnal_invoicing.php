<?php
defined('BASEPATH') or exit('No direct script access allowed');


class Jurnal_Invoicing extends Admin_Controller
{
    protected $viewPermission     = 'Jurnal_Invoicing.View';
    protected $addPermission      = 'Jurnal_Invoicing.Add';
    protected $managePermission = 'Jurnal_Invoicing.Manage';
    protected $deletePermission = 'Jurnal_Invoicing.Delete';

    protected $consultant;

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
            $this->auditOwned = (bool) $this->module_audit_recorder->begin('jurnal_invoicing', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'reason', 'outcome'));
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

    /** Halaman sudah diganti Jurnal All; percobaan membukanya tetap dicatat. */
    private function auditRetired($method)
    {
        $this->auditBegin($method);
        $this->completeAudit('Percobaan membuka jurnal lama ditolak', 0, array('reason' => 'replaced_by_jurnal_all', 'outcome' => 'denied'));
    }

    public function __construct()
    {
        parent::__construct();
        $this->load->library(array('upload', 'Image_lib'));
        $this->load->model(array(
            'Jurnal_invoicing/Jurnal_invoicing_model',
            'Jurnal_invoicing/Jurnal_invoicing_nomor_model'
        ));
        $this->template->title('Jurnal');
        $this->template->page_icon('fa fa-building-o');

        date_default_timezone_set('Asia/Bangkok');

        $this->consultant = $this->load->database('consultant', true);
    }

    public function index()
    {
        $this->auditRetired('index');
        show_404(); // diganti Jurnal All

        $get_cust_jurnal = $this->Jurnal_invoicing_model->get_cust_jurnal();
        $get_no_invoice_jurnal = $this->Jurnal_invoicing_model->get_no_invoice_jurnal();
        $get_company_jurnal = $this->Jurnal_invoicing_model->get_company_jurnal();

        $data = [
            'list_customer' => $get_cust_jurnal,
            'list_no_invoice' => $get_no_invoice_jurnal,
            'list_company' => $get_company_jurnal
        ];

        $this->template->set($data);
        $this->template->title('Jurnal Invoicing');
        $this->template->render('index');
    }

    public function add_jurnal()
    {
        $this->auditRetired('add_jurnal');
        show_404(); // diganti Jurnal All
        $id = $this->input->post('id');

        $get_jurnal = $this->db->get_where('tr_jurnal', ['id' => $id])->row();

        $this->db->select('a.*');
        $this->db->from('tr_jurnal a');
        $this->db->where('a.no_transaksi', $get_jurnal->no_transaksi);
        $this->db->where('a.jenis_transaksi', $get_jurnal->jenis_transaksi);
        $this->db->group_start();
        $this->db->where('a.sts <>', '1');
        $this->db->or_where('a.sts IS NULL');
        $this->db->group_end();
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
        $hasil .= '<th class="text-right" colspan="6">Total</th>';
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
        $this->auditRetired('modal_posting_jurnal');
        show_404(); // diganti Jurnal All
        $id = $this->input->post('id');
        $no_transaksi = $this->input->post('no_transaksi');
        $jenis_transaksi = $this->input->post('jenis_transaksi');

        $get_jurnal = $this->db->get_where('tr_jurnal', ['no_transaksi' => $no_transaksi, 'jenis_transaksi' => $jenis_transaksi])->result();

        $data = [
            'id' => $id,
            'jurnal_header' => $get_jurnal
        ];

        $this->load->view('posting_jurnal', $data);
    }

    public function download_excel()
    {
        $this->auditRetired('download_excel');
        show_404(); // diganti Jurnal All
        $klien = $this->input->get('klien');
        $no_invoice = $this->input->get('no_invoice');
        $company = $this->input->get('company');

        $get_data_jurnal = $this->Jurnal_invoicing_model->get_jurnal_invoicing_excel($klien, $no_invoice, $company);

        $this->load->view('download_excel', ['list_jurnal' => $get_data_jurnal]);
    }

    public function save_posting_jurnal()
    {
        $this->audited('save_posting_jurnal', 'Memposting jurnal invoicing', 'runSavePostingJurnal', true);
    }

    private function runSavePostingJurnal()
    {
        if (!$this->allowJournalAction()) { return; }
        $this->Jurnal_invoicing_model->save_posting_jurnal();
    }

    public function update_sts_revisi_jurnal()
    {
        $this->audited('update_sts_revisi_jurnal', 'Meminta revisi jurnal invoicing', 'runUpdateStsRevisiJurnal', true);
    }

    private function runUpdateStsRevisiJurnal()
    {
        if (!$this->allowJournalAction()) { return; }
        $this->Jurnal_invoicing_model->update_sts_revisi_jurnal();
    }

    public function get_data_jurnal_invoicing()
    {
        $this->auditRetired('get_data_jurnal_invoicing');
        show_404(); // diganti Jurnal All
        $this->Jurnal_invoicing_model->get_data_jurnal_invoicing();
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
