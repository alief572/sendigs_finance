<?php
defined('BASEPATH') or exit('No direct script access allowed');
require_once dirname(__DIR__, 2).'/monitoring_piutang/libraries/Piutang_aging.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class Report_jurnal_penerimaan extends Admin_Controller
{
    protected $viewPermission     = 'Report_Jurnal_Penerimaan.View';
    protected $addPermission      = 'Report_Jurnal_Penerimaan.Add';
    protected $managePermission = 'Report_Jurnal_Penerimaan.Manage';
    protected $deletePermission = 'Report_Jurnal_Penerimaan.Delete';

    protected $consultant;
    protected $hris;

    public function __construct()
    {
        parent::__construct();
        $this->auditRetired();
        show_404(); // ditutup: diganti Report Jurnal (report_jurnal_all); endpoint lama tanpa cek izin
        $this->load->library(array('upload', 'Image_lib'));
        $this->load->model(array(
            'Report_jurnal_penerimaan/Report_jurnal_penerimaan_model',
            'Report_jurnal_penerimaan/Report_jurnal_penerimaan_nomor_model'
        ));
        $this->template->title('Jurnal');
        $this->template->page_icon('fa fa-building-o');

        date_default_timezone_set('Asia/Bangkok');

        $this->consultant = $this->load->database('consultant', true);
        $this->hris = $this->load->database('hris', true);
    }

    /** Modul sudah ditutup: percobaan mengaksesnya tetap dicatat sebelum 404. */
    private function auditRetired()
    {
        if (!isset($this->load)) return;
        $this->load->library('Module_audit_recorder');
        if (!isset($this->module_audit_recorder)) return;
        $this->module_audit_recorder->begin('report_jurnal_penerimaan', strtolower($this->router->method), array(), array('reason', 'outcome'));
        $this->module_audit_recorder->complete('Percobaan membuka laporan jurnal lama ditolak', 0,
            array('data' => array('reason' => 'replaced_by_jurnal_all', 'outcome' => 'denied')));
    }

    public function index()
    {
        $this->consultant->select('a.id_customer, a.nm_customer');
        $this->consultant->from('customer a');
        $this->consultant->group_start();
        $this->consultant->where('a.deleted IS NULL', null, false);
        $this->consultant->or_where('a.deleted', '');
        $this->consultant->or_where('a.deleted', 'N');
        $this->consultant->group_end();
        $this->consultant->order_by('a.nm_customer', 'ASC');
        $get_customer = $this->consultant->get()->result();

        $get_company = array_map(function ($g) { return (object) ['id_company' => $g['id'], 'nm_company' => $g['nm_company']]; }, Piutang_aging::company_options());

        $this->hris->select('a.id as id_divisi, a.name as nm_divisi');
        $this->hris->from('divisions a');
        $this->hris->order_by('a.name', 'ASC');
        $get_divisi = $this->hris->get()->result();

        $data = [
            'list_customer' => $get_customer,
            'list_company' => $get_company,
            'list_divisi' => $get_divisi
        ];

        $this->template->title('Report Jurnal Penerimaan');
        $this->template->set($data);
        $this->template->render('index');
    }

    public function view_jurnal()
    {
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

        $tgl_from = $this->input->get('tgl_from');
        $tgl_to = $this->input->get('tgl_to');
        $client = $this->input->get('client');
        $company = $this->input->get('company');
        $divisi = $this->input->get('divisi');


        $get_data_jurnal = $this->Report_jurnal_penerimaan_model->get_jurnal_invoicing($tgl_from, $tgl_to, $client, $company, $divisi);

        $data = [
            'data_jurnal' => $get_data_jurnal
        ];

        $this->load->view('export_excel', $data);
    }

    public function get_data_jurnal_penerimaan()
    {
        $this->Report_jurnal_penerimaan_model->get_data_jurnal_penerimaan();
    }
}
