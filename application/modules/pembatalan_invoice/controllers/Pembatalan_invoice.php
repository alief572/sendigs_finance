<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__) . '/libraries/Pembatalan_invoice_rules.php';
require_once dirname(__DIR__, 2) . '/invoicing/libraries/Invoice_consulting_service.php';

/** Finance > Pembatalan Invoice dan Approval > Approval Pembatalan Invoice (PB-R-01..06). */
class Pembatalan_invoice extends Admin_Controller
{
    use Audit_endpoint;

    protected $viewPermission = 'Pembatalan_Invoice.View';
    protected $addPermission = 'Pembatalan_Invoice.Add';
    protected $managePermission = 'Pembatalan_Invoice.Manage';
    protected $approvalView = 'Approval_Pembatalan_Invoice.View';
    protected $approvalManage = 'Approval_Pembatalan_Invoice.Manage';

    const UPLOAD_DIR = 'uploads/pembatalan_invoice/'; // di bawah application/: tidak bisa diakses langsung lewat web
    const MAKS_FILE = 10;
    const INPUT_FILE = ['bukti' => 'BUKTI_KOMUNIKASI', 'faktur' => 'FAKTUR_PEMBATALAN'];

    public function __construct()
    {
        parent::__construct();
        $this->load->model('pembatalan_invoice/Pembatalan_invoice_model', 'pb');
        $this->template->title('Pengajuan Pembatalan Invoice');
        $this->template->page_icon('fa fa-ban');
        date_default_timezone_set('Asia/Bangkok');
    }

    private function filters()
    {
        $f = [];
        foreach (['bulan', 'company', 'jenis', 'status', 'cari'] as $k) {
            $v = $this->input->get($k, true);
            $f[$k] = is_scalar($v) ? mb_substr(trim((string) $v), 0, 100) : '';
        }
        return $f;
    }

    public function index()
    {
        return $this->endpointAudit('pembatalan_invoice', 'index', 'Membuka Pembatalan Invoice', 'runIndex');
    }

    private function runIndex()
    {
        $this->endpointRestrict($this->viewPermission);
        $f = $this->filters();
        $this->template->set(['f' => $f, 'rows' => $this->pb->listing($f), 'summary' => $this->pb->summary($f), 'companies' => $this->pb->companies(),
            'can_add' => has_permission($this->addPermission), 'can_manage' => has_permission($this->managePermission)]);
        $this->template->render('index');
    }

    public function add()
    {
        return $this->endpointAudit('pembatalan_invoice', 'add', 'Membuka form pembatalan invoice', 'runAdd');
    }

    private function runAdd()
    {
        $this->endpointRestrict($this->addPermission);
        $this->form(null);
    }

    public function edit($id = 0)
    {
        return $this->endpointAudit('pembatalan_invoice', 'edit', 'Membuka ajukan ulang pembatalan invoice', 'runEdit', array($id));
    }

    private function runEdit($id)
    {
        $this->endpointRestrict($this->managePermission);
        $h = $this->pb->get($id);
        if (!$h || $h['status'] !== 'REJECTED') {
            $this->template->set_message('Hanya pengajuan berstatus Ditolak yang bisa diajukan ulang.', 'error');
            $this->endpointReject('not_revisable');
            redirect('pembatalan_invoice');
        }
        $this->form($h);
    }

    private function form($header)
    {
        $this->template->set(['header' => $header, 'token' => bin2hex(random_bytes(16)), 'files' => $header ? $this->pb->files($header['id']) : []]);
        $this->template->render('form');
    }

    private function json($data, $status = 200)
    {
        return $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($data));
    }

    public function customers()
    {
        return $this->endpointAudit('pembatalan_invoice', 'customers', 'Memuat customer pembatalan invoice', 'runCustomers', array(), 'read');
    }

    private function runCustomers()
    {
        $this->endpointRestrict($this->viewPermission);
        return $this->json($this->pb->customers());
    }

    public function invoices()
    {
        return $this->endpointAudit('pembatalan_invoice', 'invoices', 'Memuat invoice pembatalan', 'runInvoices', array(), 'read');
    }

    private function runInvoices()
    {
        $this->endpointRestrict($this->viewPermission);
        $r = $this->pb->invoices_for((string) $this->input->get('customer'));
        return $this->json(['dibayar' => $r['dibayar'], 'rows' => array_map(function ($i) {
            return ['id' => $i['id'], 'no' => $i['no_invoice'], 'jenis' => $i['non_kons'] === '1' ? 'N' : 'K', 'company' => (string) $i['nm_company'],
                'tgl' => substr((string) $i['tanggal_invoice'], 0, 10), 'pajak' => (string) $i['tax_treatment'], 'piutang' => (float) $i['saldo_piutang'], 'kunci' => $i['kunci']];
        }, $r['rows'])]);
    }

    /** Kartu invoice, asal tagihan, jurnal invoice asal dan jurnal retur. */
    public function preview()
    {
        return $this->endpointAudit('pembatalan_invoice', 'preview', 'Memuat preview pembatalan invoice', 'runPreview', array(), 'read');
    }

    private function runPreview()
    {
        $this->endpointRestrict($this->viewPermission);
        $inv = $this->pb->invoice((string) $this->input->get('invoice'));
        if (!$inv) {
            return $this->json(['msg' => 'Invoice tidak ditemukan.'], 404);
        }
        try {
            $retur = $this->pb->jurnal_retur($inv['id'], $inv['no_invoice'], $inv['nm_customer']);
        } catch (RuntimeException $e) {
            return $this->json(['msg' => $e->getMessage()], 422);
        }
        return $this->json([
            'invoice' => ['id' => $inv['id'], 'no' => $inv['no_invoice'], 'jenis' => $inv['non_kons'] === '1' ? 'N' : 'K', 'customer' => trim((string) $inv['nm_customer']),
                'customer_key' => '', 'company' => (string) $inv['nm_company'], 'tgl' => substr((string) $inv['tanggal_invoice'], 0, 10), 'pajak' => (string) $inv['tax_treatment'],
                'dpp' => (float) $inv['total_nominal_jurnal'], 'ppn' => (float) $inv['ppn_jurnal'], 'piutang' => (float) $inv['saldo_piutang']],
            'sumber' => $this->pb->sumber($inv), 'asal' => $this->pb->jurnal_asal($inv['id']), 'retur' => $retur]);
    }

    /**
     * Jalankan aksi tulis: POST AJAX (pengganti CSRF, sama dengan Penghapusan Piutang), lock bersama Penerimaan Piutang,
     * dan audit. $callback mengembalikan data tambahan respons.
     */
    private function tulis($method, $permission, $callback)
    {
        $this->load->library('Module_audit_recorder');
        $this->module_audit_recorder->begin('pembatalan_invoice', $method, ['data' => ['id_header' => (int) $this->input->post('id')]], ['id_header', 'outcome', 'no_doc']);
        $finish = function ($payload, $status) use ($method) {
            $this->module_audit_recorder->complete('Pembatalan invoice: ' . $method . ($status === 200 ? '' : ' gagal'), $status === 200 ? 1 : 0,
                ['data' => ['outcome' => $status === 200 ? 'committed' : 'rejected', 'no_doc' => $payload['no_doc'] ?? null], 'sql' => null]);
            return $this->json($payload, $status);
        };
        if ($this->input->method() !== 'post' || !$this->input->is_ajax_request() || !has_permission($permission)) {
            return $finish(['status' => 0, 'msg' => 'Anda tidak memiliki akses untuk aksi ini.'], 403);
        }
        $result = null;
        $service = new Invoice_consulting_service($this);
        $service->serialized(function () use (&$result, $callback) {
            try {
                $result = [['status' => 1] + $callback(), 200];
            } catch (InvalidArgumentException $e) {
                $result = [['status' => 0, 'msg' => $e->getMessage()], 422];
            } catch (Throwable $e) {
                log_message('error', 'Pembatalan invoice: ' . $e->getMessage());
                $result = [['status' => 0, 'msg' => 'Proses gagal; tidak ada data yang berubah.'], 500];
            }
        });
        if ($result === null) { // lock gagal; serialized() sudah mengirim JSON
            $this->module_audit_recorder->complete('Pembatalan invoice: lock gagal', 0, ['data' => ['outcome' => 'failed'], 'sql' => null]);
            return;
        }
        return $finish($result[0], $result[1]);
    }

    public function save()
    {
        $permission = (int) $this->input->post('id') ? $this->managePermission : $this->addPermission;
        return $this->tulis('save', $permission, function () {
            $files = [];
            try {
                foreach (self::INPUT_FILE as $input => $jenis) {
                    $files[$jenis] = $this->unggah($input);
                }
                $r = $this->pb->save($this->input->post(), $files, (string) $this->auth->user_name());
            } catch (Throwable $e) {
                $this->buang($files);
                throw $e;
            }
            if ($r['duplikat']) {
                $this->buang($files);
            }
            return $r + ['msg' => 'Pengajuan ' . $r['no_doc'] . ' terkirim dan menunggu approval.'];
        });
    }

    public function approve()
    {
        return $this->tulis('approve', $this->approvalManage, function () {
            $r = $this->pb->approve((int) $this->input->post('id'), (string) $this->auth->user_name(), (string) $this->auth->user_id());
            return $r + ['msg' => $r['no_doc'] . ' disetujui. Invoice ' . $r['no_invoice'] . ' dibatalkan dan nomornya hangus; jurnal ' . $r['no_jurnal'] . ' menunggu posting di Jurnal All.'];
        });
    }

    public function tolak()
    {
        return $this->tulis('tolak', $this->approvalManage, function () {
            $noDoc = $this->pb->tolak((int) $this->input->post('id'), $this->input->post('alasan'), (string) $this->auth->user_name());
            return ['no_doc' => $noDoc, 'msg' => 'Pengajuan ' . $noDoc . ' ditolak. Pengaju bisa mengajukan ulang.'];
        });
    }

    private function buang(array $groups)
    {
        foreach ($groups as $files) {
            foreach ($files as $f) {
                @unlink(APPPATH . $f[0]);
            }
        }
    }

    /** @return array [[path relatif application/, nama asli], ...] */
    private function unggah($input)
    {
        if (empty($_FILES[$input]['name']) || !is_array($_FILES[$input]['name'])) {
            return [];
        }
        $src = $_FILES[$input];
        if (count($src['name']) > self::MAKS_FILE) {
            throw new InvalidArgumentException('Maksimal ' . self::MAKS_FILE . ' lampiran per jenis.');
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
            $_FILES['pb_file'] = ['name' => $name, 'type' => $src['type'][$i], 'tmp_name' => $src['tmp_name'][$i], 'error' => $src['error'][$i], 'size' => $src['size'][$i]];
            $this->upload->initialize(['upload_path' => $dir, 'allowed_types' => 'pdf|jpg|jpeg|png', 'max_size' => 5120, 'encrypt_name' => true]);
            if (!$this->upload->do_upload('pb_file')) {
                $this->buang([$out]);
                throw new InvalidArgumentException('Lampiran "' . mb_substr(basename((string) $name), 0, 80) . '" ditolak: ' . trim(strip_tags($this->upload->display_errors('', ' '))));
            }
            $out[] = [self::UPLOAD_DIR . $this->upload->data('file_name'), mb_substr(basename((string) $name), 0, 255)];
        }
        return $out;
    }

    public function file($id = 0)
    {
        return $this->endpointAudit('pembatalan_invoice', 'file', 'Mengunduh lampiran pembatalan invoice', 'runFile', array($id));
    }

    private function runFile($id)
    {
        if (!has_permission($this->approvalView)) {
            $this->endpointRestrict($this->viewPermission);
        }
        $f = $this->pb->file($id);
        $path = $f ? APPPATH . self::UPLOAD_DIR . basename($f['path']) : '';
        if (!$f || !is_file($path)) {
            $this->endpointReject('not_found');
            show_404();
        }
        $this->endpointDone();
        // ?pratinjau=1: tampilkan di browser (modal pratinjau). Tipe diambil dari ekstensi yang sudah divalidasi saat unggah.
        $tipe = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        if ($this->input->get('pratinjau') && $tipe) {
            return $this->output->set_content_type($tipe)
                ->set_header('Content-Disposition: inline; filename="lampiran.' . pathinfo($path, PATHINFO_EXTENSION) . '"')
                ->set_header('X-Content-Type-Options: nosniff')
                ->set_output(file_get_contents($path));
        }
        $this->load->helper('download');
        force_download($f['nama'], file_get_contents($path));
    }

    /** Isi modal "Lihat Jurnal Retur". */
    public function jurnal($id = 0)
    {
        return $this->endpointAudit('pembatalan_invoice', 'jurnal', 'Melihat jurnal retur pembatalan invoice', 'runJurnal', array($id), 'read');
    }

    private function runJurnal($id)
    {
        if (!has_permission($this->approvalView)) {
            $this->endpointRestrict($this->viewPermission);
        }
        $h = $this->pb->get($id);
        if (!$h || $h['status'] !== 'APPROVED') {
            $this->endpointReject('not_found');
            show_404();
        }
        $jurnal = $this->db->query('SELECT * FROM tr_jurnal WHERE no_transaksi = ? AND jenis_transaksi = ? ORDER BY id', [$h['no_doc'], Pembatalan_invoice_rules::JENIS])->result_array();
        $this->load->view('pembatalan_invoice/_jurnal_retur', ['h' => $h, 'jurnal' => $jurnal]);
    }

    public function view($id = 0)
    {
        return $this->endpointAudit('pembatalan_invoice', 'view', 'Membuka detail pembatalan invoice', 'runView', array($id));
    }

    private function runView($id)
    {
        $dariApproval = $this->input->get('dari') === 'approval';
        $this->endpointRestrict($dariApproval ? $this->approvalView : $this->viewPermission);
        $h = $this->pb->get($id);
        if (!$h) {
            $this->endpointReject('not_found');
            show_404();
        }
        $review = $dariApproval && $this->input->get('mode') !== 'view';
        if ($dariApproval) {
            $this->template->title('Approval Pembatalan Invoice');
            $this->template->page_icon('fa fa-check');
        }
        $inv = $this->pb->invoice($h['id_invoice']);
        $jurnal = $this->db->query('SELECT * FROM tr_jurnal WHERE no_transaksi = ? AND jenis_transaksi = ? ORDER BY id', [$h['no_doc'], Pembatalan_invoice_rules::JENIS])->result_array();
        $sumber = $this->pb->sumber($inv);
        $this->template->set(['h' => $h, 'files' => $this->pb->files($id), 'logs' => $this->pb->logs($id), 'sumber' => $sumber,
            'asal' => $this->pb->jurnal_asal($h['id_invoice']),
            'retur' => $jurnal ?: $this->pb->jurnal_retur($h['id_invoice'], $h['no_invoice'], $h['nm_customer']),
            'posted' => $jurnal && (string) $jurnal[0]['sts'] === '1', 'dari_approval' => $dariApproval,
            'can_review' => $review && $h['status'] === 'PENDING' && has_permission($this->approvalManage),
            'can_manage' => !$dariApproval && $h['status'] === 'REJECTED' && has_permission($this->managePermission),
            'ada_penerimaan' => $h['status'] === 'PENDING' && Pembatalan_invoice_rules::block_reason($inv) !== null,
            'self_block' => !Pembatalan_invoice_rules::boleh_review($h, $this->auth->user_name())]);
        $this->template->render('detail');
    }

    public function approval()
    {
        return $this->endpointAudit('pembatalan_invoice', 'approval', 'Membuka approval pembatalan invoice', 'runApproval');
    }

    private function runApproval()
    {
        $this->endpointRestrict($this->approvalView);
        $tab = $this->input->get('tab') === 'riwayat' ? 'riwayat' : 'menunggu';
        $rows = $this->pb->listing([]);
        $this->template->title('Approval Pembatalan Invoice');
        $this->template->page_icon('fa fa-check');
        $tampil = array_filter($rows, function ($r) use ($tab) { return ($r['status'] === 'PENDING') === ($tab === 'menunggu'); });
        $this->template->set(['tab' => $tab, 'menunggu' => count(array_filter($rows, function ($r) { return $r['status'] === 'PENDING'; })),
            'rows' => array_values($tab === 'menunggu' ? array_reverse($tampil) : $tampil)]);
        $this->template->render('approval');
    }
}
