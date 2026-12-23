<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Report_jurnal_payment extends Admin_Controller
{
    protected $viewPermission   = 'Report_Jurnal_Payment.View';
    protected $addPermission    = 'Report_Jurnal_Payment.Add';
    protected $managePermission = 'Report_Jurnal_Payment.Manage';
    protected $deletePermission = 'Report_Jurnal_Payment.Delete';

    protected $consultant;

    public function __construct()
    {
        parent::__construct();
        $this->load->library(array('upload', 'Image_lib'));
        $this->load->model(array(
            'Report_jurnal_payment/Report_jurnal_payment_model',
            'Report_jurnal_payment/Report_jurnal_payment_nomor_model'
        ));
        $this->template->title('Report Jurnal Payment');
        $this->template->page_icon('fa fa-book');

        date_default_timezone_set('Asia/Bangkok');

        $this->consultant = $this->load->database('consultant', true);
    }

    public function index()
    {
        $this->audited('index', 'Membuka Report jurnal payment', 'runIndex');
    }

    private function runIndex()
    {
        if (!has_permission($this->viewPermission)) $this->completeAudit('Akses laporan ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($this->viewPermission);

        $get_no_payment_jurnal = $this->Report_jurnal_payment_model->get_no_payment_jurnal();
        $get_company           = $this->Report_jurnal_payment_model->get_company();

        $data = [
            'list_no_transaksi' => $get_no_payment_jurnal,
            'list_company'      => $get_company
        ];

        $this->template->set($data);
        $this->template->title('Report Jurnal Payment');
        $this->template->render('index');
    }

    public function get_data_jurnal()
    {
        $this->audited('get_data_jurnal', 'Melihat data Report jurnal payment', 'runGetDataJurnal');
    }

    private function runGetDataJurnal()
    {
        foreach (array('tgl_from', 'tgl_to', 'client', 'company', 'divisi', 'no_transaksi') as $key) $this->auditFilter($key, $this->input->post($key));
        $this->Report_jurnal_payment_model->get_data_jurnal();
    }

    public function view_jurnal()
    {
        $this->audited('view_jurnal', 'Melihat detail jurnal payment', 'runViewJurnal');
    }

    private function runViewJurnal()
    {
        foreach (array('no_transaksi') as $key) $this->auditFilter($key, $this->input->post($key));
        $post = $this->input->post();

        $no_transaksi    = $post['no_transaksi'] ?? '';
        $jenis_transaksi = $post['jenis_transaksi'] ?? '';

        $get_jurnal = $this->Report_jurnal_payment_model->get_detail_jurnal($no_transaksi, $jenis_transaksi);

        $data = [
            'data_jurnal'     => $get_jurnal,
            'no_transaksi'    => $no_transaksi,
            'jenis_transaksi' => $jenis_transaksi
        ];

        $this->load->view('view_jurnal', $data);
    }

    public function export_excel()
    {
        $this->audited('export_excel', 'Mengunduh Report jurnal payment', 'runExportExcel', array(), false);
    }

    private function runExportExcel()
    {
        foreach (array('company', 'no_transaksi') as $key) $this->auditFilter($key, $this->input->get($key));
        $tgl_jurnal = $this->input->get('tgl_jurnal');
        $tgl_from   = '';
        $tgl_to     = '';
        if (!empty($tgl_jurnal)) {
            $exp_tgl_jurnal = explode(' to ', $tgl_jurnal);
            $tgl_from = $exp_tgl_jurnal[0] ?? '';
            $tgl_to   = $exp_tgl_jurnal[1] ?? '';
            $this->auditFilter('tgl_from', $tgl_from);
            $this->auditFilter('tgl_to', $tgl_to);
        }

        $no_transaksi = $this->input->get('no_transaksi');
        $company      = $this->input->get('company');

        $filter = [
            'tgl_from'     => $tgl_from,
            'tgl_to'       => $tgl_to,
            'no_transaksi' => $no_transaksi,
            'company'      => $company
        ];

        $get_data = $this->Report_jurnal_payment_model->get_list_jurnal($filter);

        if (empty($get_data)) {
            echo json_encode([
                'status' => 0,
                'msg'    => 'Data tidak ditemukan !'
            ]);
            $this->completeAudit('Mengunduh Report jurnal payment gagal', 0, array('reason' => 'no_data', 'outcome' => 'failed'));
            exit;
        }

        $data = [
            'list_jurnal' => $get_data
        ];

        $this->load->view('export_excel', $data);
    }

    public function export_jurnal()
    {
        $this->audited('export_jurnal', 'Mengunduh Report jurnal payment', 'runExportJurnal', array(), false);
    }

    private function runExportJurnal()
    {
        $this->runExportExcel();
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
            $this->module_audit_recorder->begin('report_jurnal_payment', $method, array(), array('tgl_from', 'tgl_to', 'client', 'company', 'divisi', 'no_transaksi', 'reason', 'outcome'));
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
