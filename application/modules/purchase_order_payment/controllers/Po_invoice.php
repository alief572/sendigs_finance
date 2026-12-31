<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';
require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_post.php';
require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_pr.php';

/** Purchase > Receive Invoice PO (alur versi 2): Invoice DP (FR-PO-13) dan Invoice Umum per Incoming (FR-PO-16). */
class Po_invoice extends Admin_Controller
{
    use Audit_endpoint;
    use Document_activity_hook;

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
            SELECT t.id AS id_top, t.progress, t.nilai, t.keterangan, p.note,
                   (SELECT COUNT(*) FROM tr_top_po x WHERE x.no_po = t.no_po AND x.group_top = t.group_top) AS dp_n,
                   (SELECT COUNT(*) FROM tr_top_po x WHERE x.no_po = t.no_po AND x.group_top = t.group_top AND x.id <= t.id) AS dp_ke, p.no_po, p.no_surat, p.tanggal, p.subtotal, p.total_ppn, p.rek_bank, p.rek_nomor, p.rek_nama, s.nama AS supplier
              FROM tr_top_po t
              JOIN tr_purchase_order p ON p.no_po = t.no_po
              LEFT JOIN new_supplier s ON s.kode_supplier = p.id_suplier
             WHERE p.alur_versi = 2 AND p.status = '2' AND COALESCE(p.close_po,'') = '' AND t.group_top = ?
               AND NOT EXISTS (SELECT 1 FROM tr_invoice_po i WHERE i.id_top = t.id AND i.jenis = 'dp')
             ORDER BY p.no_surat, t.id", array(Po_journal::GRUP_DP))->result_array();
        $sudah = $this->db->query("
            SELECT i.id, i.invoice_no, i.invoice_date, i.invoice_date_real, i.notes, i.total_invoice, i.nilai_ppn, i.persen_dp, i.no_po AS no_surat, i.nm_supplier, i.link_doc,
                   i.no_faktur_pajak, i.total_pembelian, " . Po_post::SQL_PAYMENT . " AS no_payment, " . Po_post::SQL_TAHAP . " AS tahap, p.note, t.keterangan,
                   (SELECT COUNT(*) FROM tr_top_po x WHERE x.no_po = t.no_po AND x.group_top = t.group_top) AS dp_n,
                   (SELECT COUNT(*) FROM tr_top_po x WHERE x.no_po = t.no_po AND x.group_top = t.group_top AND x.id <= t.id) AS dp_ke
              FROM tr_invoice_po i LEFT JOIN tr_top_po t ON t.id = i.id_top LEFT JOIN tr_purchase_order p ON p.no_po = t.no_po
             WHERE i.jenis = 'dp' ORDER BY i.id DESC LIMIT 500")->result_array();
        // Umum: 1 baris per Incoming yang masih punya Unbill (PO DP 100% sudah habis di Incoming).
        $umum_belum = $this->db->query("
            SELECT h.id, h.no_incoming, h.tanggal, s.nama AS supplier, SUM(d.nilai - d.potong_dp) AS nilai,
                   GROUP_CONCAT(p.no_surat ORDER BY d.id SEPARATOR ', ') AS po
              FROM tr_po_incoming h
              JOIN tr_po_incoming_po d ON d.id_incoming = h.id
              JOIN tr_purchase_order p ON p.no_po = d.no_po
              LEFT JOIN new_supplier s ON s.kode_supplier = h.kode_supplier
             WHERE NOT EXISTS (SELECT 1 FROM tr_invoice_po i WHERE i.id_incoming = h.id)
             GROUP BY h.id HAVING SUM(d.nilai - d.potong_dp) > 0 ORDER BY h.id")->result_array();
        // Rincian per PO di tiap Incoming yang belum ditagih.
        $umum_po = array();
        foreach ($umum_belum ? $this->db->query("SELECT d.id_incoming, d.no_po, d.mode, d.ke, d.nilai, d.potong_dp, p.no_surat,
                (SELECT GROUP_CONCAT(b.namamaterial SEPARATOR ', ') FROM tr_po_incoming_item x JOIN dt_trans_po b ON b.id = x.id_dt_po WHERE x.id_incoming_po = d.id) AS item
                FROM tr_po_incoming_po d JOIN tr_purchase_order p ON p.no_po = d.no_po WHERE d.id_incoming IN ? ORDER BY d.id", array(array_column($umum_belum, 'id')))->result_array() : array() as $r) {
            $r['sisa_dp'] = max(0, $this->po_post->sisa_dp($this->db->get_where('tr_purchase_order', array('no_po' => $r['no_po']))->row_array()));
            $umum_po[$r['id_incoming']][] = $r;
        }
        $umum_sudah = $this->db->query("
            SELECT i.id, i.invoice_no, i.invoice_date, i.invoice_date_real, i.notes, i.no_faktur_pajak, i.total_invoice, i.nm_supplier, i.link_doc, h.no_incoming, " . Po_post::SQL_PAYMENT . " AS no_payment, " . Po_post::SQL_TAHAP . " AS tahap,
                   (SELECT GROUP_CONCAT(p.no_surat ORDER BY x.id SEPARATOR ', ') FROM tr_po_invoice_detail x JOIN tr_purchase_order p ON p.no_po = x.no_po WHERE x.id_invoice = i.id) AS po
              FROM tr_invoice_po i JOIN tr_po_incoming h ON h.id = i.id_incoming
             WHERE i.jenis = 'umum' ORDER BY i.id DESC LIMIT 500")->result_array();
        $jurnal = array();
        $ri = array_merge(array_column($sudah, 'id'), array_column($umum_sudah, 'id'));
        foreach ($ri ? $this->db->select('no_transaksi, tgl_jurnal AS tgl, coa, nm_coa AS nama, keterangan AS ket, debit, kredit')->where('jenis_transaksi', 'Receive Invoice PO')->where_in('no_transaksi', $ri)->order_by('id')->get('tr_jurnal')->result_array() : array() as $j) $jurnal[$j['no_transaksi']][] = $j;
        $this->template->set(array('nama_akun' => $this->nama_akun(), 'umum_po' => $umum_po, 'jurnal' => $jurnal, 'umum_belum' => $umum_belum, 'umum_sudah' => $umum_sudah, 'belum' => $belum, 'sudah' => $sudah, 'can_manage' => has_permission($this->managePermission), 'token' => bin2hex(random_bytes(16))));
        $this->template->render('po_invoice');
    }

    /** Nama akun dari master, sama dengan yang tersimpan di jurnal. */
    private function nama_akun()
    {
        return $this->po_post->nama_coa(array_map('strval', array_keys(Po_journal::NAMA))) + Po_journal::NAMA;
    }

    /** Data satu Incoming yang akan ditagih: per PO nilai Unbill, pilihan potong DP, dan status tagihan terakhir. */
    private function tagihan($id_incoming, $lock = false)
    {
        $h = $this->db->query('SELECT * FROM tr_po_incoming WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), array((int)$id_incoming))->row_array();
        if (!$h) throw new InvalidArgumentException('Incoming tidak ditemukan.');
        if ($this->db->get_where('tr_invoice_po', array('id_incoming' => $h['id']))->num_rows()) {
            throw new InvalidArgumentException('Incoming ini sudah di-Receive Invoice.');
        }
        $rows = array();
        foreach ($this->db->order_by('id')->get_where('tr_po_incoming_po', array('id_incoming' => $h['id']))->result_array() as $d) {
            $po = $lock ? $this->po_post->po($d['no_po']) : $this->db->get_where('tr_purchase_order', array('no_po' => $d['no_po']))->row_array();
            // Tagihan terakhir: PO sudah diterima penuh dan tidak ada Incoming lain yang belum ditagih.
            $sisa_terima = (float)$this->db->query('SELECT COALESCE(SUM(qty - COALESCE(qty_in,0)),0) AS n FROM dt_trans_po WHERE no_po = ?', array($d['no_po']))->row()->n;
            $lain = (int)$this->db->query('SELECT COUNT(*) AS n FROM tr_po_incoming_po x WHERE x.no_po = ? AND x.id_incoming <> ? AND x.nilai > x.potong_dp
                    AND NOT EXISTS (SELECT 1 FROM tr_invoice_po i WHERE i.id_incoming = x.id_incoming)', array($d['no_po'], $h['id']))->row()->n;
            $item = array();
            foreach ($lock ? array() : $this->db->query('SELECT d.namamaterial, x.qty, d.qty AS qty_po, d.jenis_item, d.idmaterial, d.tipe, ' . Po_pr::SQL_SATUAN . ' AS satuan
                    FROM tr_po_incoming_item x JOIN dt_trans_po d ON d.id = x.id_dt_po WHERE x.id_incoming_po = ? ORDER BY x.id', array($d['id']))->result_array() as $it) {
                $item[] = $it['namamaterial'] . ' · ' . Po_pr::teks_terima($it);
            }
            $rows[] = array('po' => $po, 'item' => $item, 'nilai' => (float)$d['nilai'] - (float)$d['potong_dp'], 'dp_persen' => Po_journal::dp_persen($this->po_post->top($po)),
                'sisa_dp' => max(0, $this->po_post->sisa_dp($po)), 'terakhir' => $sisa_terima <= 0.00001 && $lain === 0, 'pkp' => (float)$po['total_ppn'] > 0);
        }
        return array('incoming' => $h, 'rows' => $rows, 'supplier' => $this->po_post->supplier($h['kode_supplier']));
    }

    public function umum($id = 0)
    {
        return $this->endpointAudit('purchase_order_payment', 'po_invoice_umum', 'Membuka form Invoice Umum PO', 'runUmum', array($id));
    }

    protected function runUmum($id)
    {
        $this->endpointRestrict($this->managePermission);
        try {
            $data = $this->tagihan($id);
        } catch (InvalidArgumentException $e) {
            $this->endpointReject('not_found');
            show_error($e->getMessage(), 404);
        }
        $this->template->set($data + array('nama_akun' => $this->nama_akun()));
        $this->template->render('po_invoice_umum');
    }

    public function save_umum()
    {
        return $this->endpointAudit('purchase_order_payment', 'po_invoice_umum_save', 'Menerima invoice umum PO', 'runSaveUmum', array(), 'write');
    }

    protected function runSaveUmum()
    {
        return $this->terima('simpan_umum');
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
        return $this->terima('simpan_dp');
    }

    private function terima($simpan)
    {
        if ($this->input->method() !== 'post' || !$this->input->is_ajax_request() || !has_permission($this->managePermission)) {
            return $this->json(array('status' => 0, 'msg' => 'Anda tidak memiliki akses untuk aksi ini.'), 403);
        }
        $file = null;
        try {
            $file = $this->upload();
            $no = $this->$simpan($file);
            $this->endpointNote('id', $no);
            return $this->json(array('status' => 1, 'msg' => $no . ' tersimpan. Jurnal masuk Jurnal All · PO (belum posting).'
                . ($this->db->where('no_doc', $no)->count_all_results('tr_expense') ? ' Dokumen masuk Request Payment.' : ' Tidak ada yang perlu dibayar: tertutup DP.'),
                'url' => site_url('purchase_order_payment/po_invoice') . ($simpan === 'simpan_umum' ? '#riInc' : '')));
        } catch (InvalidArgumentException $e) {
            if ($file) @unlink(APPPATH . $file);
            return $this->json(array('status' => 0, 'msg' => $e->getMessage()), 422);
        } catch (Throwable $e) {
            if ($file) @unlink(APPPATH . $file);
            log_message('error', 'Receive Invoice PO: ' . $e->getMessage());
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
            $form = $this->form_invoice($pkp);

            $hitung = Po_journal::ri_dp($lib->dpp($po), (float)$top['progress'], $pkp);
            $supplier = $lib->supplier($po['id_suplier']);
            $no = $this->nomor_ri();
            $now = date('Y-m-d H:i:s');
            $lib->must($this->db->insert('tr_invoice_po', array('id' => $no, 'jenis' => 'dp', 'no_po' => $po['no_surat'], 'curr' => (string)$po['matauang'],
                'invoice_date' => $form['tgl'], 'invoice_date_real' => $form['tgl_invoice'], 'notes' => $form['notes'], 'invoice_no' => $form['nomor'], 'value_dp' => $hitung['dpp'], 'persen_dp' => $top['progress'],
                'total_pembelian' => $hitung['dpp'], 'nilai_ppn' => $hitung['ppn'], 'nilai_disc' => 0, 'total_invoice' => $hitung['total'], 'req_payment_po' => $hitung['total'],
                'no_faktur_pajak' => $form['faktur'], 'tanggal_faktur_pajak' => $form['tgl_faktur'], 'link_doc' => (string)$file,
                'id_supplier' => $po['id_suplier'], 'nm_supplier' => $supplier['nama'], 'id_top' => $top['id'], 'bank' => $form['bank'], 'no_bank' => $form['rek'],
                'nm_acc_bank' => $form['an'], 'kurs' => 1, 'created_by' => $user, 'created_date' => $now)));
            $lib->must($this->db->insert('tr_po_invoice_detail', array('id_invoice' => $no, 'no_po' => $po['no_po'], 'nilai' => $hitung['dpp'],
                'ppn' => $hitung['ppn'], 'total' => $hitung['total'])));

            $this->buat_tagihan($no, $form, $hitung['total'], $hitung['ppn'], 'Pembayaran DP : ' . $po['no_surat'] . ' (' . $supplier['nama'] . ')', $po['no_po'], $user);
            $lib->jurnal($po, $hitung['jurnal'], $no, 'Receive Invoice PO', $form['tgl'], $user);
            $lib->must($this->db->update('tr_purchase_order', array('po_inv_create' => 1), array('no_po' => $po['no_po'])));
            return $no;
        });
    }

    /** Field invoice yang sama untuk DP dan Umum. tgl = tanggal terima (tanggal jurnal), tgl_invoice = tanggal di invoice supplier. */
    private function form_invoice($pkp)
    {
        $form = array('nomor' => $this->teks('nomor_invoice'), 'tgl' => $this->tanggal('invoice_date'), 'tgl_invoice' => $this->tanggal('invoice_date_real'), 'notes' => $this->teks('notes', 1000), 'faktur' => $pkp ? $this->teks('nomor_faktur') : '',
            'tgl_faktur' => $pkp ? $this->tanggal('tanggal_faktur') : null, 'bank' => $this->teks('bank', 50), 'rek' => $this->teks('no_bank', 50), 'an' => $this->teks('nm_acc_bank', 150));
        if ($form['nomor'] === '' || !$form['tgl_invoice'] || !$form['tgl']) throw new InvalidArgumentException('Isi nomor invoice, tanggal invoice, dan tanggal terima.');
        if ($pkp && ($form['faktur'] === '' || !$form['tgl_faktur'])) throw new InvalidArgumentException('Supplier PKP: nomor dan tanggal Faktur Pajak wajib diisi.');
        if ($form['bank'] === '' || $form['rek'] === '' || $form['an'] === '') throw new InvalidArgumentException('Lengkapi rekening tujuan (bank, nomor, atas nama).');
        return $form;
    }

    private function nomor_ri()
    {
        $prefix = 'RI-' . date('Y-m-');
        $last = $this->db->query('SELECT MAX(id) AS id FROM tr_invoice_po WHERE id LIKE ?', array($prefix . '%'))->row()->id;
        return $prefix . sprintf('%06d', (int)substr((string)$last, strlen($prefix)) + 1);
    }

    /** Dokumen tagihan yang dibaca Request Payment (tr_expense, exp_inv_po = 1). */
    private function buat_tagihan($no, array $form, $total, $ppn, $info, $no_po, $user)
    {
        $lib = $this->po_post;
        $u = $this->db->get_where('users', array('id_user' => $user))->row_array();
        $nama = $u ? $u['nm_lengkap'] : $user;
        $now = date('Y-m-d H:i:s');
        $info = mb_substr($info, 0, 250);
        $lib->must($this->db->insert('tr_expense', array('no_doc' => $no, 'tgl_doc' => $form['tgl'], 'nama' => $nama, 'approval' => $nama, 'status' => 1,
            'created_by' => $nama, 'created_on' => $now, 'approved_by' => $nama, 'approved_on' => $now, 'jumlah' => $total, 'nilai_ppn' => $ppn,
            'informasi' => $info, 'bank_id' => $form['bank'], 'accnumber' => $form['rek'], 'accname' => $form['an'], 'id_po' => $no_po, 'exp_inv_po' => 1)));
        $lib->must($this->db->insert('tr_expense_detail', array('tanggal' => $form['tgl'], 'no_doc' => $no, 'deskripsi' => $info, 'qty' => 1,
            'harga' => $total, 'total_harga' => $total, 'status' => 0, 'keterangan' => $info, 'expense' => $total, 'created_by' => $nama, 'created_on' => $now)));
    }

    /** 1 Receive Invoice = tepat 1 Incoming; semua PO di dalamnya ditagih, jurnal per PO. */
    private function simpan_umum($file)
    {
        $user = (string)$this->auth->user_id();
        $lib = $this->po_post;
        return $lib->write(function () use ($lib, $file, $user) {
            $data = $this->tagihan((int)$this->input->post('id_incoming'), true);
            $mode = $this->input->post('mode');
            $pkp = (bool)array_filter(array_column($data['rows'], 'pkp'));
            $form = $this->form_invoice($pkp);

            $baris = array();
            foreach ($data['rows'] as $r) {
                if ($r['nilai'] <= 0) continue;
                $no_po = $r['po']['no_po'];
                $cara = isset($mode[$no_po]) ? $mode[$no_po] : 'proporsional';
                $potong = Po_journal::potong_dp($r['nilai'], $r['dp_persen'], $r['sisa_dp'], $cara, $r['terakhir']);
                $baris[] = array('po' => $r['po'], 'nilai' => $r['nilai'], 'mode' => $r['terakhir'] ? 'full' : $cara, 'potong' => $potong,
                    'hitung' => Po_journal::ri_umum($r['nilai'], $potong, $r['pkp']));
            }
            if (!$baris) throw new InvalidArgumentException('Incoming ini tidak punya nilai yang perlu ditagih.');

            $no = $this->nomor_ri();
            $total = array_sum(array_map(function ($b) { return $b['hitung']['total']; }, $baris));
            $ppn = array_sum(array_map(function ($b) { return $b['hitung']['ppn']; }, $baris));
            $dpp = array_sum(array_map(function ($b) { return $b['hitung']['dpp']; }, $baris));
            $surat = implode(', ', array_map(function ($b) { return $b['po']['no_surat']; }, $baris));
            // no_po = PO pertama (join lama tetap jalan); daftar lengkap ada di tr_po_invoice_detail.
            $lib->must($this->db->insert('tr_invoice_po', array('id' => $no, 'jenis' => 'umum', 'id_incoming' => $data['incoming']['id'], 'no_po' => $baris[0]['po']['no_surat'],
                'curr' => (string)$baris[0]['po']['matauang'], 'invoice_date' => $form['tgl'], 'invoice_date_real' => $form['tgl_invoice'], 'notes' => $form['notes'], 'invoice_no' => $form['nomor'],
                'value_dp' => array_sum(array_column($baris, 'potong')), 'total_pembelian' => $dpp, 'nilai_ppn' => $ppn, 'nilai_disc' => 0, 'total_invoice' => $total,
                'req_payment_po' => $total, 'no_faktur_pajak' => $form['faktur'], 'tanggal_faktur_pajak' => $form['tgl_faktur'], 'link_doc' => (string)$file,
                'id_supplier' => $data['incoming']['kode_supplier'], 'nm_supplier' => $data['supplier']['nama'], 'bank' => $form['bank'], 'no_bank' => $form['rek'],
                'nm_acc_bank' => $form['an'], 'kurs' => 1, 'created_by' => $user, 'created_date' => date('Y-m-d H:i:s'))));
            foreach ($baris as $b) {
                $lib->must($this->db->insert('tr_po_invoice_detail', array('id_invoice' => $no, 'no_po' => $b['po']['no_po'], 'nilai' => $b['nilai'],
                    'mode_potong' => $b['mode'], 'potong_dp' => $b['potong'], 'ppn' => $b['hitung']['ppn'], 'total' => $b['hitung']['total'])));
                $lib->jurnal($b['po'], $b['hitung']['jurnal'], $no, 'Receive Invoice PO', $form['tgl'], $user);
            }
            // Bila DP menutup seluruh tagihan, tidak ada yang perlu dibayar.
            if ($total > 0) {
                $this->buat_tagihan($no, $form, $total, $ppn, 'Pembayaran PO : ' . $surat . ' (' . $data['supplier']['nama'] . ')', $baris[0]['po']['no_po'], $user);
            }
            return $no;
        });
    }
}
