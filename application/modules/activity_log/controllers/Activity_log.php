<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Activity Log (specs/docs/activity-log). Membaca halaman ini tidak dicatat; hanya Export. */
class Activity_log extends Admin_Controller
{
    protected $viewPermission = 'Activity_Log.View';

    public function __construct()
    {
        parent::__construct();
        $this->load->model('activity_log/Activity_log_model');
        $this->template->title('Activity Log');
        $this->template->page_icon('fa fa-history');
    }

    private function allowed()
    {
        if ($this->auth->has_permission($this->viewPermission)) { return true; }
        $this->json(array('error' => 'Anda tidak memiliki akses Activity Log.'), 403);
        return false;
    }

    private function json($data, $status = 200)
    {
        $this->output->set_status_header($status)->set_content_type('application/json', 'utf-8')
            ->set_header('Cache-Control: no-store')
            ->set_output(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function input_options()
    {
        return $this->Activity_log_model->options($this->input->get(null, false) ?: array());
    }

    public function index()
    {
        if (!$this->allowed()) { return; }
        try {
            $options = $this->input_options();
            $choices = $this->Activity_log_model->choices();
        } catch (Throwable $error) {
            log_message('error', 'Activity Log: page unavailable.');
            $this->json(array('error' => 'Activity Log belum dapat dimuat. Pastikan migrasinya sudah dijalankan.'), 500);
            return;
        }
        // ?ref=NOMOR = Lihat Riwayat satu dokumen: tanpa batas tanggal.
        $this->template->render('index', $choices + array('date_from' => $options['date_from'], 'date_to' => $options['date_to'], 'ref' => $options['ref']));
    }

    public function data()
    {
        if (!$this->allowed()) { return; }
        try {
            $this->json($this->Activity_log_model->page($this->input_options()));
        } catch (InvalidArgumentException $error) {
            $this->json(array('error' => $error->getMessage()), 422);
        } catch (Throwable $error) {
            log_message('error', 'Activity Log: list unavailable.');
            $this->json(array('error' => 'Data Activity Log belum dapat dimuat.'), 500);
        }
    }

    public function detail($id = null)
    {
        if (!$this->allowed()) { return; }
        try {
            $row = $this->Activity_log_model->detail($id);
            if (!$row) { $this->json(array('error' => 'Log tidak ditemukan.'), 404); return; }
            $row['status_label'] = Activity_log_model::status_label($row['status']);
            $row['module_label'] = Activity_log_model::module_label($row['module']);
            $this->json(array('data' => $row));
        } catch (Throwable $error) {
            log_message('error', 'Activity Log: detail unavailable.');
            $this->json(array('error' => 'Detail belum dapat dimuat.'), 500);
        }
    }

    public function export_csv()
    {
        if (!$this->allowed()) { return; }
        try {
            $options = $this->input_options();
        } catch (InvalidArgumentException $error) {
            $this->json(array('error' => $error->getMessage()), 422); return;
        }
        // Keep batch pagination stable even while new activities are recorded.
        $previousSaveQueries = $this->db->save_queries;
        $this->db->save_queries = false;
        $output = null;
        $count = null;
        try {
            if (!$this->db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') || !$this->db->trans_begin()) {
                throw new RuntimeException('Export transaction unavailable');
            }
            $rows = $this->Activity_log_model->export_rows($options);
            // Start reading before sending download headers so initial DB errors stay JSON.
            $rows->rewind();
            $date = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="activity-log-' . $date->format('Ymd-His') . '.csv"');
            header('Cache-Control: no-store');
            $output = fopen('php://output', 'wb');
            if (!$output) { throw new RuntimeException('Export output unavailable'); }
            fwrite($output, "\xEF\xBB\xBF");
            $count = $this->write_csv($output, $rows);
            $this->db->trans_commit();
        } catch (Throwable $error) {
            $count = null;
            $this->db->trans_rollback();
            log_message('error', 'Activity Log: CSV export failed.');
            if (!headers_sent()) { $this->json(array('error' => 'Export Activity Log gagal.'), 500); }
        } finally {
            if (is_resource($output)) { fclose($output); }
            $this->db->save_queries = $previousSaveQueries;
        }
        if ($count !== null) {
            audit_log('Export Activity Log, ' . $count . ' baris', 1, array('module' => 'activity_log', 'methode' => 'export_csv', 'action' => 'Export'));
        }
    }

    protected function write_csv($output, $rows)
    {
        fputcsv($output, array('Waktu (WIB)', 'Pengguna', 'Modul', 'Aksi', 'Dokumen', 'Keterangan', 'Perubahan', 'Status'), ',', '"', '');
        $count = 0;
        foreach ($rows as $row) {
            if (fputcsv($output, array_map(array('Activity_log_model', 'csv_cell'), $row), ',', '"', '') === false) {
                throw new RuntimeException('Export output failed');
            }
            $count++;
        }
        return $count;
    }
}
