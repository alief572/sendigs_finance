<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Kwitansi_deposit extends Admin_Controller
{
    use Audit_endpoint;
    use Document_activity_hook;

    // Id kwitansi baru untuk Activity Log; terisi hanya setelah commit berhasil.
    private $createdKwitansi = array();

    protected $viewPermission = 'Kwitansi_Deposit.View';
    protected $addPermission = 'Kwitansi_Deposit.Add';
    protected $exportPermission = 'Kwitansi_Deposit.Export';

    /** Menggantikan versi trait: hasil penutup endpoint tidak memuat id dokumen baru. */
    private function endpointContext($status, array $data)
    {
        return $this->activityContext($status, $data + $this->createdKwitansi);
    }

    public function __construct()
    {
        parent::__construct();
        $this->load->helper('mockup_format');
        $this->load->model('kwitansi_deposit/Kwitansi_deposit_model');
        require_once dirname(__DIR__, 2) . '/invoicing/libraries/Invoice_calculation.php';
        require_once dirname(__DIR__, 2) . '/penerimaan_uang/libraries/Penerimaan_calculation.php';
    }

    public function index()
    {
        return $this->endpointAudit('kwitansi_deposit', 'index', 'Membuka Kwitansi Deposit', 'runIndex');
    }

    private function runIndex()
    {
        if (function_exists('has_permission') && !has_permission($this->viewPermission)) {
            if (isset($this->auth)) $this->auth->restrict($this->viewPermission);
        }

        // Filter, pencarian dan paging dikerjakan di browser (mockup viewKwList); server mengirim seluruh daftar.
        $filters = array('status' => '', 'id_customer' => '', 'start_date' => '', 'end_date' => '', 'search' => '');


        $kwitansiList = $this->Kwitansi_deposit_model->get_kwitansi_list($filters);
        $customers = $this->Kwitansi_deposit_model->get_kwitansi_customer_list();

        $data = array(
            'kwitansiList' => $kwitansiList,
            'customers' => $customers,
            'filters' => $filters,
            'companies' => $this->Kwitansi_deposit_model->get_companies()
        );

        $this->template->set('results', $data);
        $this->template->title('Kwitansi Deposit');
        $this->template->render('index');
    }

    public function add()
    {
        return $this->endpointAudit('kwitansi_deposit', 'add', 'Membuka form kwitansi deposit', 'runAdd');
    }

    private function runAdd()
    {
        if (function_exists('has_permission') && !has_permission($this->addPermission)) {
            if (isset($this->auth)) $this->auth->restrict($this->addPermission);
        }

        $customers = $this->Kwitansi_deposit_model->get_customer_list();
        $initialNoKwitansi = $this->Kwitansi_deposit_model->generate_no_kwitansi(null, date('Y-m-d'));

        $data = array(
            'customers' => $customers,
            'today' => date('Y-m-d'),
            'no_kwitansi_preview' => $initialNoKwitansi
        );

        $this->template->set('results', $data);
        $this->template->title('Buat Kwitansi Deposit Customer');
        $this->template->render('add');
    }

    public function preview_no_kwitansi()
    {
        return $this->endpointAudit('kwitansi_deposit', 'preview_no_kwitansi', 'Pratinjau nomor kwitansi', 'runPreviewNoKwitansi', array(), 'read');
    }

    private function runPreviewNoKwitansi()
    {
        $date = $this->input->post('tanggal_kwitansi') ?: date('Y-m-d');
        $noKwitansi = $this->Kwitansi_deposit_model->generate_no_kwitansi(null, $date);
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(array('status' => 1, 'no_kwitansi' => $noKwitansi)));
    }

    public function get_spk_by_customer()
    {
        return $this->endpointAudit('kwitansi_deposit', 'get_spk_by_customer', 'Memuat SPK customer', 'runGetSpkByCustomer', array(), 'read');
    }

    private function runGetSpkByCustomer()
    {
        $this->endpointRestrict($this->viewPermission);
        $customerId = $this->input->post('id_customer');
        $nmCustomer = $this->input->post('nm_customer');

        $spkList = $this->Kwitansi_deposit_model->get_active_spk_by_customer($customerId, $nmCustomer);

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(array('status' => 1, 'data' => $spkList)));
    }

    public function save()
    {
        return $this->endpointAudit('kwitansi_deposit', 'save', 'Membuat kwitansi deposit', 'runSave', array(), 'write');
    }

    private function runSave()
    {
        if (function_exists('has_permission') && !has_permission($this->addPermission)) {
            $this->endpointReject('permission_denied', 'denied');
            $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode(array('status' => 0, 'msg' => 'Tidak memiliki hak akses pembuatan kwitansi deposit.')));
            return;
        }

        $post = $this->input->post();
        if (empty($post)) {
            $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode(array('status' => 0, 'msg' => 'Data input kosong.')));
            return;
        }

        try {
            $rawNilai = trim((string)($post['nilai_kwitansi'] ?? '0'));
            if (strpos($rawNilai, ',') !== false && strpos($rawNilai, '.') !== false) {
                $rawNilai = strrpos($rawNilai, ',') > strrpos($rawNilai, '.') ? str_replace(',', '.', str_replace('.', '', $rawNilai)) : str_replace(',', '', $rawNilai);
            } elseif (strpos($rawNilai, ',') !== false) {
                $rawNilai = str_replace(',', '.', $rawNilai);
            }
            $cents = Penerimaan_calculation::cents($rawNilai);
            $data = array(
                'id_customer' => $post['id_customer'] ?? '',
                'id_spk_penawaran' => $post['id_spk_penawaran'] ?? '',
                'nm_customer' => $post['nm_customer'] ?? '',
                'tanggal_kwitansi' => !empty($post['tanggal_kwitansi']) ? $post['tanggal_kwitansi'] : date('Y-m-d'),
                'id_company' => !empty($post['id_company']) ? $post['id_company'] : '1',
                'po_customer' => isset($post['po_customer']) ? $post['po_customer'] : '',
                'nilai_kwitansi' => Invoice_calculation::decimal($cents),
                'keterangan' => $post['keterangan'] ?? '',
                'user_id' => !empty($this->auth) && method_exists($this->auth, 'user_id') && !empty($this->auth->user_id()) ? $this->auth->user_id() : 'SYSTEM'
            );

            require_once dirname(__DIR__) . '/libraries/Kwitansi_deposit_service.php';
            $result = (new Kwitansi_deposit_service($this))->create($data, $this->Kwitansi_deposit_model);
            if (!empty($result['status'])) $this->createdKwitansi = array('id' => $result['id'] ?? '');
            $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode($result));
        } catch (Exception $e) {
            $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode(array('status' => 0, 'msg' => $e->getMessage())));
        }
    }

    public function detail($id = null)
    {
        return $this->endpointAudit('kwitansi_deposit', 'detail', 'Membuka detail kwitansi deposit', 'runDetail', array($id));
    }

    private function runDetail($id)
    {
        if (!$id) {
            $id = $this->input->get('id');
        }
        if (!$id) {
            $this->endpointReject('not_found');
            redirect('kwitansi_deposit');
            return;
        }

        $header = $this->Kwitansi_deposit_model->get_kwitansi_by_id($id);
        if (!$header) {
            $this->session->set_flashdata('error', 'Kwitansi deposit tidak ditemukan.');
            $this->endpointReject('not_found');
            redirect('kwitansi_deposit');
            return;
        }

        $journals = $this->Kwitansi_deposit_model->get_kwitansi_journal($header['no_kwitansi']);

        $data = array(
            'header' => $header,
            'journals' => $journals,
            'companies' => $this->Kwitansi_deposit_model->get_companies(),
            'print_note' => $this->Kwitansi_deposit_model->get_print_note($header['no_kwitansi'])
        );

        $this->template->set('results', $data);
        $this->template->title('Detail Kwitansi Deposit - ' . $header['no_kwitansi']);
        $this->template->render('detail');
    }

    /**
     * Cetak kwitansi deposit dengan template kwitansi Invoicing (tanpa Nomor PO dan baris DPP/PPN, label Nomor Kwitansi).
     * Keterangan disimpan; nilai selalu dari tr_kwitansi_deposit.
     */
    public function print_kwitansi($id = null)
    {
        return $this->endpointAudit('kwitansi_deposit', 'print_kwitansi', 'Mencetak kwitansi deposit', 'runPrintKwitansi', array($id));
    }

    private function runPrintKwitansi($id)
    {
        $this->endpointRestrict($this->viewPermission);

        $header = $id ? $this->Kwitansi_deposit_model->get_kwitansi_by_id($id) : null;
        if (!$header) {
            $this->endpointReject('not_found');
            show_error('Kwitansi deposit tidak ditemukan.', 404);
            return;
        }

        $company = $this->input->post('company');
        $keterangan = $this->input->post('keterangan_print');
        $companyIds = array_map('strval', array_column($this->Kwitansi_deposit_model->get_companies(), 'id'));
        $error = null;
        if (!is_string($company) || !in_array($company, $companyIds, true)) {
            $error = 'Company wajib dipilih.';
        } elseif (!is_string($keterangan) || trim($keterangan) === '' || mb_strlen($keterangan, 'UTF-8') > 1000) {
            $error = 'Keterangan Print wajib diisi (maksimal 1000 karakter).';
        }
        if ($error !== null) {
            $this->endpointReject('invalid_input');
            show_error($error, 400);
            return;
        }

        $keterangan = trim($keterangan);
        if (!$this->Kwitansi_deposit_model->save_print_note($header['no_kwitansi'], $keterangan)) {
            $this->endpointReject('save_failed');
            show_error('Gagal menyimpan keterangan print.', 500);
            return;
        }

        // Company 4/5 memakai template Vuca, sama seperti invoice Vuca di Invoicing.
        $view = in_array($company, array('4', '5'), true) ? 'invoicing/print_kwitansi_vuca' : 'invoicing/print_kwitansi';
        $this->load->view($view, array(
            'data_invoice' => (object)array(
                'no_invoice' => $header['no_kwitansi'],
                'nm_customer' => $header['nm_customer'],
                'total_nominal' => (float)$header['nilai_kwitansi'],
                'pajak' => 0,
                'dpp_nilai_lain' => 0,
                'print_keterangan' => $keterangan,
                'tanggal_invoice' => $header['tanggal_kwitansi']
            ),
            'id_company' => $company,
            'label_nomor' => 'Nomor Kwitansi',
            'tanpa_ppn' => true,
            'tanpa_po' => true
        ));
    }

    public function journal($id = null)
    {
        return $this->endpointAudit('kwitansi_deposit', 'journal', 'Melihat jurnal kwitansi', 'runJournal', array($id), 'read');
    }

    private function runJournal($id)
    {
        if (function_exists('has_permission') && !has_permission($this->viewPermission)) {
            $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode(array('status' => 0, 'msg' => 'Tidak memiliki hak akses melihat kwitansi deposit.')));
            return;
        }

        $header = $id ? $this->Kwitansi_deposit_model->get_kwitansi_by_id($id) : null;
        if (!$header) {
            $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode(array('status' => 0, 'msg' => 'Kwitansi deposit tidak ditemukan.')));
            return;
        }

        $company = !empty($header['nm_company'])
            ? $header['nm_company']
            : $this->Kwitansi_deposit_model->get_company_name($header['id_company'] ?? null);
        $journals = array();
        foreach ($this->Kwitansi_deposit_model->get_kwitansi_journal($header['no_kwitansi']) as $j) {
            $journals[] = array(
                'tgl_jurnal' => $j['tgl_jurnal'],
                'coa' => $j['coa'],
                'nm_company' => $j['nm_company'] ?? '',
                'nm_coa' => $j['nm_coa'],
                'keterangan' => $j['keterangan'],
                'debit' => (float)$j['debit'],
                'kredit' => (float)$j['kredit']
            );
        }

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(array(
                'status' => 1,
                'header' => array(
                    'no_kwitansi' => $header['no_kwitansi'],
                    'tanggal_kwitansi' => $header['tanggal_kwitansi'],
                    'nm_customer' => $header['nm_customer'],
                    'no_spk' => $header['no_spk'],
                    'nm_company' => $company,
                    'status' => $header['status'],
                    'no_penerimaan' => $header['no_penerimaan'] ?? null
                ) + $this->Kwitansi_deposit_model->get_payment_info($header['no_kwitansi'], $header['no_penerimaan'] ?? null),
                'journals' => $journals
            )));
    }

    public function export_excel()
    {
        return $this->endpointAudit('kwitansi_deposit', 'export_excel', 'Mengunduh Kwitansi Deposit', 'runExportExcel');
    }

    private function runExportExcel()
    {
        if (function_exists('has_permission') && !has_permission($this->exportPermission)) {
            if (isset($this->auth)) $this->auth->restrict($this->exportPermission);
        }

        $filters = array(
            'status' => $this->input->get('status'),
            'id_customer' => $this->input->get('id_customer'),
            'start_date' => $this->input->get('start_date'),
            'end_date' => $this->input->get('end_date'),
            'search' => $this->input->get('search'),
            'ids' => array_filter(array_map('intval', explode(',', (string)$this->input->get('ids'))))
        );


        $kwitansiList = $this->Kwitansi_deposit_model->get_kwitansi_list($filters);

        require_once APPPATH . 'libraries/Xlsx_export.php';
        $spec = Xlsx_export::kwitansi_spec($kwitansiList);
        $this->endpointDone();
        Xlsx_export::download($spec, $spec['filename']);
    }

    public function post_journal()
    {
        return $this->endpointAudit('kwitansi_deposit', 'post_journal', 'Posting jurnal kwitansi', 'runPostJournal', array(), 'write');
    }

    private function runPostJournal()
    {
        require_once dirname(__DIR__, 2).'/invoicing/libraries/Consulting_posting.php';
        // Penolakan ditandai sebelum service menolaknya, supaya tercatat sebagai Akses ditolak.
        if (function_exists('has_permission') && !has_permission('Jurnal_Invoicing.Manage') && !has_permission('Jurnal_All.Manage')) {
            $this->endpointReject('permission_denied', 'denied');
        }
        $id=$this->input->post('id');
        echo json_encode((new Consulting_posting($this))->kwitansi(is_scalar($id)?$id:''));
    }
}
