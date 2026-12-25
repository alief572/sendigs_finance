<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

require_once dirname(__DIR__) . '/libraries/Penghapusan_piutang_rules.php';
require_once dirname(__DIR__, 2) . '/invoicing/libraries/Invoice_consulting_service.php';

/** Finance > Penghapusan Piutang dan Approval > Approval Penghapusan Piutang (PH-R-01..03). */
class Penghapusan_piutang extends Admin_Controller
{
    use Audit_endpoint;
    use Document_activity_hook;

    protected $viewPermission = 'Penghapusan_Piutang.View';
    protected $addPermission = 'Penghapusan_Piutang.Add';
    protected $managePermission = 'Penghapusan_Piutang.Manage';
    protected $approvalView = 'Approval_Penghapusan_Piutang.View';
    protected $approvalManage = 'Approval_Penghapusan_Piutang.Manage';

    const UPLOAD_DIR = 'uploads/penghapusan_piutang/'; // di bawah application/: tidak bisa diakses langsung lewat web
    const MAKS_FILE = 10;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('penghapusan_piutang/Penghapusan_piutang_model', 'pp');
        $this->template->title('Penghapusan Piutang');
        $this->template->page_icon('fa fa-eraser');
        date_default_timezone_set('Asia/Bangkok');
    }

    private function filters()
    {
        $f = [];
        foreach (['bulan', 'tahun', 'company', 'status', 'cari'] as $k) {
            $v = $this->input->get($k, true);
            $f[$k] = is_scalar($v) ? mb_substr(trim((string) $v), 0, 100) : '';
        }
        return $f;
    }

    public function index()
    {
        return $this->endpointAudit('penghapusan_piutang', 'index', 'Membuka Penghapusan Piutang', 'runIndex');
    }

    private function runIndex()
    {
        $this->endpointRestrict($this->viewPermission);
        $f = $this->filters();
        $this->template->set(['f' => $f, 'rows' => $this->pp->listing($f), 'summary' => $this->pp->summary($f),
            'can_add' => has_permission($this->addPermission), 'can_manage' => has_permission($this->managePermission)]);
        $this->template->render('index');
    }

    public function add()
    {
        return $this->endpointAudit('penghapusan_piutang', 'add', 'Membuka form penghapusan piutang', 'runAdd');
    }

    private function runAdd()
    {
        $this->endpointRestrict($this->addPermission);
        $this->form(null);
    }

    public function edit($id = 0)
    {
        return $this->endpointAudit('penghapusan_piutang', 'edit', 'Membuka revisi penghapusan piutang', 'runEdit', array($id));
    }

    private function runEdit($id)
    {
        $this->endpointRestrict($this->managePermission);
        $h = $this->pp->get($id);
        if (!$h || !in_array($h['status'], Penghapusan_piutang_rules::TERBUKA, true)) {
            $this->template->set_message('Pengajuan ini tidak bisa direvisi.', 'error');
            $this->endpointReject('not_revisable');
            redirect('penghapusan_piutang');
        }
        $this->form($h);
    }

    private function form($header)
    {
        $data = ['header' => $header, 'coa' => $this->pp->coa_biaya(), 'token' => bin2hex(random_bytes(16)), 'selected' => [], 'files' => [], 'customer_key' => ''];
        if ($header) {
            $data['selected'] = array_column($this->pp->details($header['id']), 'id_invoice');
            $data['files'] = $this->pp->files($header['id']);
            $data['customer_key'] = Penghapusan_piutang_rules::customer_key($header['id_customer'], $header['nm_customer'], $this->pp->placeholder_customers());
        }
        $this->template->set($data);
        $this->template->render('form');
    }

    private function json($data, $status = 200)
    {
        return $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($data));
    }

    public function customers()
    {
        return $this->endpointAudit('penghapusan_piutang', 'customers', 'Memuat customer penghapusan', 'runCustomers', array(), 'read');
    }

    private function runCustomers()
    {
        $this->endpointRestrict($this->viewPermission);
        $buku = (string) $this->input->get('company');
        return $this->json(isset(Penghapusan_piutang_rules::BUKU[$buku]) ? $this->pp->customers($buku) : []);
    }

    public function invoices()
    {
        return $this->endpointAudit('penghapusan_piutang', 'invoices', 'Memuat invoice penghapusan', 'runInvoices', array(), 'read');
    }

    private function runInvoices()
    {
        $this->endpointRestrict($this->viewPermission);
        $buku = (string) $this->input->get('company');
        if (!isset(Penghapusan_piutang_rules::BUKU[$buku])) {
            return $this->json([]);
        }
        $rows = $this->pp->invoices_for($buku, (string) $this->input->get('customer'), (int) $this->input->get('id'));
        return $this->json(array_map(function ($r) {
            return ['id' => $r['id'], 'no' => $r['no_invoice'], 'tgl' => substr((string) $r['tanggal_invoice'], 0, 10),
                'nilai' => (float) $r['total_akhir_jurnal'], 'sisa' => (float) $r['saldo_piutang'], 'blok' => $r['blok']];
        }, $rows));
    }

    /**
     * Jalankan aksi tulis: POST AJAX (pengganti CSRF, sama dengan Follow Up), lock bersama Penerimaan Piutang,
     * dan audit. $callback mengembalikan data tambahan respons.
     */
    private function tulis($method, $permission, $callback)
    {
        $this->load->library('Module_audit_recorder');
        $owned = $this->module_audit_recorder->begin('penghapusan_piutang', $method, ['data' => ['id_header' => (int) $this->input->post('id')]], ['id_header', 'outcome', 'no_doc']);
        // Foto sebelum diambil setelah lock didapat, supaya perubahan user lain tidak ikut tercatat.
        $foto = function () use ($owned, $method) {
            if ($owned) {
                $this->startActivity('penghapusan_piutang', $method);
            }
        };
        $finish = function ($payload, $status) use ($method, $permission) {
            $ok = $status === 200; // serialized() sudah selesai, jadi transaksi sudah commit
            $data = $payload;
            if ($status === 403 && !has_permission($permission)) {
                $data['reason'] = 'permission_denied';
            }
            $activity = $this->aktivitas($method, $ok ? 1 : 0, $data);
            if ($ok && !empty($payload['duplikat'])) {
                $activity = ['read' => true]; // kirim ulang formulir yang sama: tidak ada yang ditulis
            }
            $this->module_audit_recorder->complete('Penghapusan piutang: ' . $method . ($ok ? '' : ' gagal'), $ok ? 1 : 0,
                ['data' => ['outcome' => $ok ? 'committed' : 'rejected', 'no_doc' => $payload['no_doc'] ?? null], 'sql' => null] + $activity);
            return $this->json($payload, $status);
        };
        if ($this->input->method() !== 'post' || !$this->input->is_ajax_request() || !has_permission($permission)) {
            return $finish(['status' => 0, 'msg' => 'Anda tidak memiliki akses untuk aksi ini.'], 403);
        }
        $result = null;
        $service = new Invoice_consulting_service($this);
        $service->serialized(function () use (&$result, $callback, $foto) {
            $foto();
            try {
                $result = [['status' => 1] + $callback(), 200];
            } catch (InvalidArgumentException $e) {
                $result = [['status' => 0, 'msg' => $e->getMessage()], 422];
            } catch (Throwable $e) {
                log_message('error', 'Penghapusan piutang: ' . $e->getMessage());
                $result = [['status' => 0, 'msg' => 'Proses gagal; tidak ada data yang berubah.'], 500];
            }
        });
        if ($result === null) { // lock gagal; serialized() sudah mengirim JSON
            $foto();
            $this->module_audit_recorder->complete('Penghapusan piutang: lock gagal', 0, ['data' => ['outcome' => 'failed'], 'sql' => null] + $this->aktivitas($method, 0));
            return;
        }
        return $finish($result[0], $result[1]);
    }

    /** Formulir baru mengirim id=0, yang oleh peta generik terbaca sebagai Edit. */
    private function aktivitas($method, $status, array $data = [])
    {
        $activity = $this->activityContext($status, $data);
        if ($method === 'save' && !(int) $this->input->post('id') && ($activity['action'] ?? '') === 'Edit') {
            $activity['action'] = 'Tambah';
        }
        return $activity;
    }

    public function save()
    {
        $permission = (int) $this->input->post('id') ? $this->managePermission : $this->addPermission;
        return $this->tulis('save', $permission, function () {
            $files = $this->unggah();
            try {
                $r = $this->pp->save($this->input->post(), $files, (string) $this->auth->user_name());
            } catch (Throwable $e) {
                $this->buang($files);
                throw $e;
            }
            if ($r['duplikat']) {
                $this->buang($files);
            }
            return $r + ['msg' => 'Pengajuan ' . $r['no_doc'] . ' tersimpan dan menunggu approval.'];
        });
    }

    public function approve()
    {
        return $this->tulis('approve', $this->approvalManage, function () {
            $r = $this->pp->approve((int) $this->input->post('id'), (string) $this->auth->user_name(), (string) $this->auth->user_id());
            return $r + ['msg' => $r['no_doc'] . ' disetujui. Jurnal ' . $r['no_jurnal'] . ' menunggu posting di Jurnal All.'];
        });
    }

    public function kembalikan()
    {
        return $this->tulis('kembalikan', $this->approvalManage, function () {
            $noDoc = $this->pp->kembalikan((int) $this->input->post('id'), $this->input->post('alasan'), (string) $this->auth->user_name());
            return ['no_doc' => $noDoc, 'msg' => $noDoc . ' dikembalikan untuk direvisi.'];
        });
    }

    private function buang(array $files)
    {
        foreach ($files as $f) {
            @unlink(APPPATH . $f[0]);
        }
    }

    /** @return array [[path relatif application/, nama asli], ...] */
    private function unggah()
    {
        if (empty($_FILES['lampiran']['name']) || !is_array($_FILES['lampiran']['name'])) {
            return [];
        }
        $src = $_FILES['lampiran'];
        if (count($src['name']) > self::MAKS_FILE) {
            throw new InvalidArgumentException('Maksimal ' . self::MAKS_FILE . ' lampiran per simpan.');
        }
        $dir = APPPATH . self::UPLOAD_DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Folder lampiran tidak dapat dibuat.');
        }
        $this->load->library('upload');
        $out = [];
        foreach ($src['name'] as $i => $name) {
            if ((string) $name === '') {
                continue;
            }
            $_FILES['pp_file'] = ['name' => $name, 'type' => $src['type'][$i], 'tmp_name' => $src['tmp_name'][$i], 'error' => $src['error'][$i], 'size' => $src['size'][$i]];
            $this->upload->initialize(['upload_path' => $dir, 'allowed_types' => 'pdf|jpg|jpeg|png', 'max_size' => 5120, 'encrypt_name' => true]);
            if (!$this->upload->do_upload('pp_file')) {
                $this->buang($out);
                throw new InvalidArgumentException('Lampiran "' . mb_substr(basename((string) $name), 0, 80) . '" ditolak: ' . trim(strip_tags($this->upload->display_errors('', ' '))));
            }
            $out[] = [self::UPLOAD_DIR . $this->upload->data('file_name'), mb_substr(basename((string) $name), 0, 255)];
        }
        return $out;
    }

    public function file($id = 0)
    {
        return $this->endpointAudit('penghapusan_piutang', 'file', 'Mengunduh lampiran penghapusan', 'runFile', array($id));
    }

    private function runFile($id)
    {
        if (!has_permission($this->approvalView)) {
            $this->endpointRestrict($this->viewPermission);
        }
        $f = $this->pp->file($id);
        $path = $f ? APPPATH . self::UPLOAD_DIR . basename($f['path']) : '';
        if (!$f || !is_file($path)) {
            $this->endpointReject('not_found');
            show_404();
        }
        $this->load->helper('download');
        $this->endpointDone();
        force_download($f['nama'], file_get_contents($path));
    }

    public function view($id = 0)
    {
        return $this->endpointAudit('penghapusan_piutang', 'view', 'Membuka detail penghapusan piutang', 'runView', array($id));
    }

    private function runView($id)
    {
        $dariApproval = $this->input->get('dari') === 'approval';
        $this->endpointRestrict($dariApproval ? $this->approvalView : $this->viewPermission);
        $h = $this->pp->get($id);
        if (!$h) {
            $this->endpointReject('not_found');
            show_404();
        }
        $review = $dariApproval && $this->input->get('mode') !== 'view';
        if ($review) {
            $this->template->title('Approval Penghapusan Piutang');
            $this->template->page_icon('fa fa-check');
        }
        $details = $this->pp->details($id);
        $jurnal = $this->db->query('SELECT * FROM tr_jurnal WHERE no_transaksi = ? AND jenis_transaksi = ? ORDER BY id', [$h['no_doc'], Penghapusan_piutang_rules::JENIS])->result_array();
        $this->template->set(['h' => $h, 'details' => $details, 'files' => $this->pp->files($id), 'logs' => $this->pp->logs($id),
            'jurnal' => $jurnal ?: Penghapusan_piutang_rules::jurnal_lines($h, $details), 'dari_approval' => $dariApproval,
            'posted' => $jurnal && (string) $jurnal[0]['sts'] === '1',
            'review' => $review, 'can_review' => $review && $h['status'] === 'PENDING' && has_permission($this->approvalManage),
            'self_block' => !Penghapusan_piutang_rules::boleh_review($h, $this->auth->user_name())]);
        $this->template->render('detail');
    }

    public function approval()
    {
        return $this->endpointAudit('penghapusan_piutang', 'approval', 'Membuka approval penghapusan piutang', 'runApproval');
    }

    private function runApproval()
    {
        $this->endpointRestrict($this->approvalView);
        $tab = $this->input->get('tab') === 'riwayat' ? 'riwayat' : 'menunggu';
        $rows = $this->pp->listing([]);
        $this->template->title('Approval Penghapusan Piutang');
        $this->template->page_icon('fa fa-check');
        $this->template->set(['tab' => $tab, 'menunggu' => count(array_filter($rows, function ($r) { return $r['status'] === 'PENDING'; })),
            'rows' => array_reverse(array_filter($rows, function ($r) use ($tab) {
                return ($r['status'] === 'PENDING') === ($tab === 'menunggu');
            }))]);
        $this->template->render('approval');
    }

    public function export()
    {
        return $this->endpointAudit('penghapusan_piutang', 'export', 'Mengunduh Penghapusan Piutang', 'runExport');
    }

    private function runExport()
    {
        $this->endpointRestrict($this->viewPermission);
        require_once APPPATH . 'modules/monitoring_piutang/libraries/Piutang_export.php';
        $rows = array_map(function ($r) {
            $r['company'] = Penghapusan_piutang_rules::NAMA_BUKU[$r['id_company']] ?? $r['id_company'];
            return $r;
        }, $this->pp->export_rows($this->filters()));
        $cols = [['h' => 'No Pengajuan', 'k' => 'no_doc'], ['h' => 'Tanggal Pengajuan', 'k' => 'tgl_pengajuan', 't' => 'date'], ['h' => 'Company', 'k' => 'company'],
            ['h' => 'Customer', 'k' => 'nm_customer'], ['h' => 'No Invoice', 'k' => 'no_invoice'], ['h' => 'Tgl Invoice', 'k' => 'tgl_invoice', 't' => 'date'],
            ['h' => 'Nilai Invoice', 'k' => 'nilai_invoice', 't' => 'num'], ['h' => 'Piutang Dihapus', 'k' => 'saldo_before', 't' => 'num'], ['h' => 'COA Biaya', 'k' => 'coa'],
            ['h' => 'No Jurnal', 'k' => 'no_jurnal'], ['h' => 'Disetujui oleh', 'k' => 'approved_by'], ['h' => 'Tgl Disetujui', 'k' => 'approved_at', 't' => 'date'],
            ['h' => 'Keterangan', 'k' => 'keterangan']];
        $this->endpointDone();
        Piutang_export::send([['title' => 'Penghapusan Piutang', 'heading' => ['Penghapusan Piutang - Disetujui', count($rows) . ' invoice'],
            'cols' => $cols, 'rows' => $rows, 'sum' => ['nilai_invoice', 'saldo_before']]], 'Penghapusan_Piutang_' . date('Ymd') . '.xlsx');
    }
}
