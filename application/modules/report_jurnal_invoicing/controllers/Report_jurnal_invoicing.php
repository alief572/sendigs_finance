<?php
defined('BASEPATH') or exit('No direct script access allowed');
require_once dirname(__DIR__, 2).'/monitoring_piutang/libraries/Piutang_aging.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class Report_jurnal_invoicing extends Admin_Controller
{
    protected $viewPermission     = 'Report_Jurnal_Invoicing.View';
    protected $addPermission      = 'Report_Jurnal_Invoicing.Add';
    protected $managePermission = 'Report_Jurnal_Invoicing.Manage';
    protected $deletePermission = 'Report_Jurnal_Invoicing.Delete';

    protected $consultant;
    protected $hris;

    public function __construct()
    {
        parent::__construct();
        $this->load->library(array('upload', 'Image_lib'));
        $this->load->model(array(
            'Report_jurnal_invoicing/Report_jurnal_invoicing_model',
            'Report_jurnal_invoicing/Report_jurnal_invoicing_nomor_model'
        ));
        $this->template->title('Jurnal');
        $this->template->page_icon('fa fa-building-o');

        date_default_timezone_set('Asia/Bangkok');

        $this->consultant = $this->load->database('consultant', true);
        $this->hris = $this->load->database('hris', true);
    }

    public function index()
    {
        $this->audited('index', 'Membuka Report jurnal invoicing', 'runIndex');
    }

    private function runIndex()
    {
        $this->consultant->select('a.id_customer, a.nm_customer');
        $this->consultant->from('customer a');
        $this->consultant->where('a.deleted', 'N');
        $get_customer = $this->consultant->get()->result();

        $get_company = array_map(function ($g) { return (object) ['id_company' => $g['id'], 'nm_company' => $g['nm_company']]; }, Piutang_aging::company_options());

        // $this->db->select('a.id_divisi, a.nm_divisi');
        // $this->db->from('tr_jurnal a');
        // $this->db->where('a.jenis_transaksi', 'Invoicing');
        // $this->db->where('a.sts', '1');
        // $this->db->group_by('a.id_divisi');
        // $get_divisi = $this->db->get()->result();

        $this->hris->select('a.id as id_divisi, a.name as nm_divisi');
        $this->hris->from('divisions a');
        $get_divisi = $this->hris->get()->result();

        $data = [
            'list_customer' => $get_customer,
            'list_company' => $get_company,
            'list_divisi' => $get_divisi
        ];

        $this->template->title('Report Jurnal Invoicing');
        $this->template->set($data);
        $this->template->render('index');
    }

    public function view_jurnal()
    {
        $this->audited('view_jurnal', 'Melihat detail jurnal invoicing', 'runViewJurnal');
    }

    private function runViewJurnal()
    {
        foreach (array('no_transaksi') as $key) $this->auditFilter($key, $this->input->post($key));
        $post = $this->input->post();

        $no_transaksi = $post['no_transaksi'];
        $jenis_transaksi = $post['jenis_transaksi'];

        $get_jurnal = $this->db->get_where('tr_jurnal', ['no_transaksi' => $no_transaksi, 'jenis_transaksi' => $jenis_transaksi])->result();

        $data = [
            'data_jurnal' => $get_jurnal
        ];

        $this->load->view('posting_jurnal', $data);
    }

    public function export_excel()
    {
        $this->audited('export_excel', 'Mengunduh Report jurnal invoicing', 'runExportExcel', array(), false);
    }

    private function runExportExcel()
    {
        foreach (array('tgl_from', 'tgl_to', 'client', 'company', 'divisi') as $key) $this->auditFilter($key, $this->input->get($key));

        $tgl_from = $this->input->get('tgl_from');
        $tgl_to = $this->input->get('tgl_to');
        $client = $this->input->get('client');
        $company = $this->input->get('company');
        $divisi = $this->input->get('divisi');


        $get_data_jurnal = $this->Report_jurnal_invoicing_model->get_jurnal_invoicing($tgl_from, $tgl_to, $client, $company, $divisi);

        $data = [
            'data_jurnal' => $get_data_jurnal
        ];

        $this->load->view('export_excel', $data);
    }

    public function get_data_jurnal_invoicing()
    {
        $this->audited('get_data_jurnal_invoicing', 'Melihat data Report jurnal invoicing', 'runGetDataJurnalInvoicing');
    }

    private function runGetDataJurnalInvoicing()
    {
        foreach (array('tgl_from', 'tgl_to', 'client', 'company', 'divisi', 'no_transaksi') as $key) $this->auditFilter($key, $this->input->post($key));
        $this->Report_jurnal_invoicing_model->get_data_jurnal_invoicing();
    }

    // ---- Audit Trail ----

    private $auditReason = null;
    private $auditData = array();

    /** Satu event per request. Metadata hanya filter; isi laporan dan teks pencarian tidak dicatat. */
    private function audited($method, $label, $run, $args = array(), $capture = true)
    {
        $this->auditReason = null;
        $this->auditData = array();
        $this->auditBegin($method);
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

    private function auditBegin($method)
    {
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->begin('report_jurnal_invoicing', $method, array(), array('tgl_from', 'tgl_to', 'client', 'company', 'divisi', 'no_transaksi', 'reason', 'outcome'));
        }
    }

    /** Pemanggilan kedua diabaikan recorder, jadi export boleh menutup event sebelum exit. */
    private function completeAudit($message, $status, $data)
    {
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->complete($message, $status, array('data' => array_merge($this->auditData, $data)));
        }
    }

    /** Hanya nilai pendek berbentuk kode/tanggal yang masuk metadata; selain itu diabaikan. */
    private function auditFilter($key, $value)
    {
        $values = array_values(is_array($value) ? $value : array($value));
        if (count($values) > 20) return;
        foreach ($values as $item) {
            if ((!is_string($item) && !is_int($item)) || !preg_match('#^[A-Za-z0-9_,./-]{1,64}$#D', (string) $item)) return;
        }
        $this->auditData[$key] = is_array($value) ? $values : $value;
    }
}
