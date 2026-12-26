<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Report_petty_cash extends Admin_Controller
{
    use Document_activity_hook;

    // Permission names
    protected $viewPermission   = 'Report_Petty_Cash.View';
    protected $downloadPermission = 'Report_Petty_Cash.Download';

    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('Report_petty_cash/Report_petty_cash_model'));
        $this->template->title('Report Petty Cash');
        $this->template->page_icon('fa fa-building-o');
        date_default_timezone_set('Asia/Bangkok');
    }

    public function index()
    {
        $this->audited('index', 'Membuka Report Petty Cash', 'runIndex');
    }

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);

        $data = [
            'has_download' => has_permission($this->downloadPermission)
        ];

        $this->template->set($data);
        $this->template->render('index');
    }

    public function get_data()
    {
        $this->audited('get_data', 'Melihat data Report Petty Cash', 'runGetData');
    }

    private function runGetData()
    {
        $this->requirePermission($this->viewPermission);

        $start_date = $this->input->post('start_date');
        $end_date = $this->input->post('end_date');
        $this->auditFilter('start_date', $start_date);
        $this->auditFilter('end_date', $end_date);

        if (empty($start_date) && empty($end_date)) {
            echo json_encode([
                'draw' => intval($this->input->post('draw')),
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => []
            ]);
            return;
        }

        $saldo_awal = $this->Report_petty_cash_model->get_saldo_awal($start_date);
        $records = $this->Report_petty_cash_model->get_report_data($start_date, $end_date);

        $data = [];
        $running_balance = $saldo_awal;
        $no = 1;

        // Saldo Awal Row
        $data[] = [
            'no' => '',
            'no_transaksi' => '',
            'tanggal' => '',
            'coa' => ' ',
            'company' => '',
            'pengeluaran' => '',
            'jenis_jurnal' => '',
            'debit' => 'saldo awal >>',
            'kredit' => '',
            'saldo' => number_format($saldo_awal),
            'keterangan' => 'Transaksi Bank'
        ];

        foreach ($records as $row) {
            $running_balance = $running_balance + $row->debit - $row->kredit;

            $data[] = [
                'no' => $no++,
                'no_transaksi' => $row->no_transaksi,
                'tanggal' => date('d/m/Y', strtotime($row->tanggal)),
                'coa' => ' ' . $row->coa,
                'company' => $row->company,
                'pengeluaran' => $row->pengeluaran,
                'jenis_jurnal' => $row->jenis_jurnal,
                'debit' => $row->debit > 0 ? 'Rp ' . number_format($row->debit) : '',
                'kredit' => $row->kredit > 0 ? 'Rp ' . number_format($row->kredit) : '',
                'saldo' => 'Rp ' . number_format($running_balance),
                'keterangan' => $row->keterangan
            ];
        }

        echo json_encode([
            'draw' => intval($this->input->post('draw')),
            'recordsTotal' => count($data),
            'recordsFiltered' => count($data),
            'data' => $data
        ]);
    }

    public function export_excel()
    {
        $this->audited('export_excel', 'Mengunduh Report Petty Cash', 'runExportExcel');
    }

    private function runExportExcel()
    {
        $this->requirePermission($this->downloadPermission);

        $start_date = $this->input->get('start_date');
        $end_date = $this->input->get('end_date');
        $this->auditFilter('start_date', $start_date);
        $this->auditFilter('end_date', $end_date);

        if (empty($start_date) && empty($end_date)) {
            $this->auditReason = 'missing_period';
            echo "<script>alert('Silakan pilih filter periode laporan terlebih dahulu!'); window.close();</script>";
            return;
        }

        $saldo_awal = $this->Report_petty_cash_model->get_saldo_awal($start_date);
        $records = $this->Report_petty_cash_model->get_report_data($start_date, $end_date);

        $data = [
            'start_date' => $start_date,
            'end_date' => $end_date,
            'saldo_awal' => $saldo_awal,
            'records' => $records
        ];

        $this->load->view('export_excel', $data);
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
            if ($this->module_audit_recorder->begin('report_petty_cash', $method, array(), array('start_date', 'end_date', 'reason', 'outcome'))) {
                $this->startActivity('report_petty_cash', $method, array());
            }
        }
    }

    /** Pemanggilan kedua diabaikan recorder, jadi export boleh menutup event sebelum exit. */
    private function completeAudit($message, $status, $data)
    {
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->complete($message, $status, array('data' => array_merge($this->auditData, $data))
                + $this->activityContext($status, array_merge($this->auditData, $data)));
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

    private function requirePermission($permission)
    {
        if (has_permission($permission)) return;
        $this->completeAudit('Akses laporan ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permission);
    }
}
