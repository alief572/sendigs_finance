<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_post.php';

/** Purchase > Receive Invoice PO (alur versi 2). Saat ini: Invoice DP (FR-PO-13). */
class Po_invoice extends Admin_Controller
{
    use Audit_endpoint;

    protected $viewPermission = 'Po_Invoice.View';
    protected $managePermission = 'Po_Invoice.Manage';

    const UPLOAD_DIR = 'uploads/po_invoice/'; // di bawah application/

    private $po_post;

    public function __construct()
    {
        parent::__construct();
        $this->po_post = new Po_post();
        $this->template->title('Receive Invoice PO');
        $this->template->page_icon('fa fa-file-text-o');
        date_default_timezone_set('Asia/Bangkok');
    }

    public function index()
    {
        return $this->endpointAudit('purchase_order_payment', 'po_invoice', 'Membuka Receive Invoice PO', 'runIndex');
    }

    protected function runIndex()
    {
        $this->endpointRestrict($this->viewPermission);
        $belum = $this->db->query("
            SELECT t.id AS id_top, t.progress, t.nilai, p.no_po, p.no_surat, p.tanggal, p.subtotal, p.total_ppn, p.rek_bank, p.rek_nomor, p.rek_nama, s.nama AS supplier
              FROM tr_top_po t
              JOIN tr_purchase_order p ON p.no_po = t.no_po
              LEFT JOIN new_supplier s ON s.kode_supplier = p.id_suplier
             WHERE p.alur_versi = 2 AND p.status = '2' AND COALESCE(p.close_po,'') = '' AND t.group_top = ?
               AND NOT EXISTS (SELECT 1 FROM tr_invoice_po i WHERE i.id_top = t.id AND i.jenis = 'dp')
             ORDER BY p.no_surat, t.id", array(Po_journal::GRUP_DP))->result_array();
        $sudah = $this->db->query("
            SELECT i.id, i.invoice_no, i.invoice_date, i.total_invoice, i.nilai_ppn, i.persen_dp, i.no_po AS no_surat, i.nm_supplier, i.link_doc,
                   e.status AS status_bayar
              FROM tr_invoice_po i LEFT JOIN tr_expense e ON e.no_doc = i.id
             WHERE i.jenis = 'dp' ORDER BY i.id DESC LIMIT 500")->result_array();
        $this->template->set(array('belum' => $belum, 'sudah' => $sudah, 'can_manage' => has_permission($this->managePermission), 'token' => bin2hex(random_bytes(16))));
        $this->template->render('po_invoice');
    }

    public function file($id = '')
    {
        return $this->endpointAudit('purchase_order_payment', 'po_invoice_file', 'Mengunduh invoice PO', 'runFile', array($id));
    }

    protected function runFile($id)
    {
        $this->endpointRestrict($this->viewPermission);
        $row = $this->db->get_where('tr_invoice_po', array('id' => (string)$id))->row_array();
        $path = $row && strpos((string)$row['link_doc'], self::UPLOAD_DIR) === 0 ? APPPATH . $row['link_doc'] : '';
        if ($path === '' || !is_file($path)) {
            $this->endpointReject('not_found');
            show_404();
        }
        header('Content-Type: ' . mime_content_type($path));
        header('Content-Disposition: inline; filename="' . basename($path) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        $this->endpointDone();
        exit;
    }

    public function save_dp()
    {
        return $this->endpointAudit('purchase_order_payment', 'po_invoice_dp', 'Menerima invoice DP PO', 'runSaveDp', array(), 'write');
    }

    private function json($data, $status = 200)
    {
        return $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($data));
    }

    protected function runSaveDp()
    {
        if ($this->input->method() !== 'post' || !$this->input->is_ajax_request() || !has_permission($this->managePermission)) {
            return $this->json(array('status' => 0, 'msg' => 'Anda tidak memiliki akses untuk aksi ini.'), 403);
        }
        $file = null;
        try {
            $file = $this->upload();
            $no = $this->simpan_dp($file);
            return $this->json(array('status' => 1, 'msg' => $no . ' tersimpan dan masuk Request Payment.'));
        } catch (InvalidArgumentException $e) {
            if ($file) @unlink(APPPATH . $file);
            return $this->json(array('status' => 0, 'msg' => $e->getMessage()), 422);
        } catch (Throwable $e) {
            if ($file) @unlink(APPPATH . $file);
            log_message('error', 'Receive Invoice DP: ' . $e->getMessage());
            return $this->json(array('status' => 0, 'msg' => 'Proses gagal; tidak ada data yang berubah.'), 500);
        }
    }

    private function upload()
    {
        if (empty($_FILES['file']['name'])) return null;
        $dir = APPPATH . self::UPLOAD_DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new RuntimeException('Folder invoice tidak dapat dibuat.');
        $this->load->library('upload');
        $this->upload->initialize(array('upload_path' => $dir, 'allowed_types' => 'pdf|jpg|jpeg|png', 'max_size' => 10240, 'encrypt_name' => true));
        if (!$this->upload->do_upload('file')) throw new InvalidArgumentException('File invoice hanya pdf, jpg, atau png, maksimal 10 MB.');
        return self::UPLOAD_DIR . $this->upload->data('file_name');
    }

    private function teks($key, $max = 100)
    {
        $v = $this->input->post($key);
        return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
    }

    private function tanggal($key)
    {
        $v = $this->teks($key, 10);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    private function simpan_dp($file)
    {
        $user = (string)$this->auth->user_id();
        $lib = $this->po_post;
        return $lib->write(function () use ($lib, $file, $user) {
            $top = $this->db->get_where('tr_top_po', array('id' => (int)$this->input->post('id_top'), 'group_top' => Po_journal::GRUP_DP))->row_array();
            if (!$top) throw new InvalidArgumentException('Termin DP tidak ditemukan.');
            $po = $lib->po($top['no_po']);
            if ($this->db->get_where('tr_invoice_po', array('id_top' => $top['id'], 'jenis' => 'dp'))->num_rows()) {
                throw new InvalidArgumentException('Termin DP ini sudah di-Receive Invoice.');
            }
            $pkp = (float)$po['total_ppn'] > 0;
            $nomor = $this->teks('nomor_invoice');
            $tgl = $this->tanggal('invoice_date');
            $faktur = $this->teks('nomor_faktur');
            if ($nomor === '' || !$tgl) throw new InvalidArgumentException('Isi nomor dan tanggal invoice.');
            if ($pkp && ($faktur === '' || !$this->tanggal('tanggal_faktur'))) throw new InvalidArgumentException('Supplier PKP: nomor dan tanggal Faktur Pajak wajib diisi.');

            $hitung = Po_journal::ri_dp($lib->dpp($po), (float)$top['progress'], $pkp);
            $supplier = $lib->supplier($po['id_suplier']);
            $prefix = 'RI-' . date('Y-m-');
            $last = $this->db->query('SELECT MAX(id) AS id FROM tr_invoice_po WHERE id LIKE ?', array($prefix . '%'))->row()->id;
            $no = $prefix . sprintf('%06d', (int)substr((string)$last, strlen($prefix)) + 1);
            $now = date('Y-m-d H:i:s');
            $bank = $this->teks('bank', 50);
            $rek = $this->teks('no_bank', 50);
            $an = $this->teks('nm_acc_bank', 150);
            if ($bank === '' || $rek === '' || $an === '') throw new InvalidArgumentException('Lengkapi rekening tujuan (bank, nomor, atas nama).');

            $lib->must($this->db->insert('tr_invoice_po', array('id' => $no, 'jenis' => 'dp', 'no_po' => $po['no_surat'], 'curr' => (string)$po['matauang'],
                'invoice_date' => $tgl, 'invoice_date_real' => $tgl, 'invoice_no' => $nomor, 'value_dp' => $hitung['dpp'], 'persen_dp' => $top['progress'],
                'total_pembelian' => $hitung['dpp'], 'nilai_ppn' => $hitung['ppn'], 'nilai_disc' => 0, 'total_invoice' => $hitung['total'], 'req_payment_po' => $hitung['total'],
                'no_faktur_pajak' => $pkp ? $faktur : '', 'tanggal_faktur_pajak' => $pkp ? $this->tanggal('tanggal_faktur') : null, 'link_doc' => (string)$file,
                'id_supplier' => $po['id_suplier'], 'nm_supplier' => $supplier['nama'], 'id_top' => $top['id'], 'bank' => $bank, 'no_bank' => $rek,
                'nm_acc_bank' => $an, 'kurs' => 1, 'created_by' => $user, 'created_date' => $now)));
            $lib->must($this->db->insert('tr_po_invoice_detail', array('id_invoice' => $no, 'no_po' => $po['no_po'], 'nilai' => $hitung['dpp'],
                'ppn' => $hitung['ppn'], 'total' => $hitung['total'])));

            $u = $this->db->get_where('users', array('id_user' => $user))->row_array();
            $nama = $u ? $u['nm_lengkap'] : $user;
            $info = 'Pembayaran DP : ' . $po['no_surat'] . ' (' . $supplier['nama'] . ')';
            $lib->must($this->db->insert('tr_expense', array('no_doc' => $no, 'tgl_doc' => $tgl, 'nama' => $nama, 'approval' => $nama, 'status' => 1,
                'created_by' => $nama, 'created_on' => $now, 'approved_by' => $nama, 'approved_on' => $now, 'jumlah' => $hitung['total'], 'nilai_ppn' => $hitung['ppn'],
                'informasi' => $info, 'bank_id' => $bank, 'accnumber' => $rek, 'accname' => $an, 'id_po' => $po['no_po'], 'exp_inv_po' => 1)));
            $lib->must($this->db->insert('tr_expense_detail', array('tanggal' => $tgl, 'no_doc' => $no, 'deskripsi' => $info, 'qty' => 1,
                'harga' => $hitung['total'], 'total_harga' => $hitung['total'], 'status' => 0, 'keterangan' => $info, 'expense' => $hitung['total'],
                'created_by' => $nama, 'created_on' => $now)));
            $lib->jurnal($po, $hitung['jurnal'], $no, 'Receive Invoice', $tgl, $user);
            $lib->must($this->db->update('tr_purchase_order', array('po_inv_create' => 1), array('no_po' => $po['no_po'])));
            return $no;
        });
    }
}
