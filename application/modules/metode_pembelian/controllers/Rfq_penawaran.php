<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Rfq_controller.php';

/** Purchase > RFQ: buat RFQ, kirim, catat harga dari supplier, tutup penawaran. */
class Rfq_penawaran extends Rfq_controller
{
    protected $viewPermission = 'Rfq_Penawaran.View';
    protected $addPermission = 'Rfq_Penawaran.Add';
    protected $managePermission = 'Rfq_Penawaran.Manage';

    public function __construct()
    {
        parent::__construct();
        $this->template->title('RFQ');
    }

    public function index()
    {
        return $this->page('rfq_index', 'Membuka daftar RFQ', $this->viewPermission, 'rfq/index', function () {
            return array('rows' => $this->rfq->listing(), 'can_add' => has_permission($this->addPermission));
        });
    }

    public function add()
    {
        return $this->page('rfq_add', 'Membuka form RFQ', $this->addPermission, 'rfq/create', function () {
            return array('items' => $this->rfq->pr_items(), 'suppliers' => $this->rfq->suppliers(), 'token' => bin2hex(random_bytes(16)));
        });
    }

    public function view($id = 0)
    {
        return $this->page('rfq_view', 'Membuka detail RFQ', $this->viewPermission, 'rfq/detail', function () use ($id) {
            $rfq = $this->rfq->get((int)$id);
            if (!$rfq) return null;
            return array('rfq' => $rfq, 'suppliers' => $this->rfq->suppliers(), 'can_manage' => has_permission($this->managePermission));
        });
    }

    public function form_harga($id = 0, $sid = 0)
    {
        return $this->page('rfq_form_harga', 'Membuka form harga supplier', $this->managePermission, 'rfq/form_harga', function () use ($id, $sid) {
            $rfq = $this->rfq->get((int)$id);
            if (!$rfq || $rfq['status'] !== 'penawaran' || !isset($rfq['suppliers'][(int)$sid])) return null;
            $this->template->set_layout(false);
            return array('rfq' => $rfq, 's' => $rfq['suppliers'][(int)$sid]);
        });
    }

    public function cetak($id = 0, $sid = 0)
    {
        return $this->endpointAudit('metode_pembelian', 'rfq_cetak', 'Mencetak RFQ', 'runCetak', array($id, $sid));
    }

    protected function runCetak($id, $sid)
    {
        $this->endpointRestrict($this->viewPermission);
        $rfq = $this->rfq->get((int)$id);
        if (!$rfq || !isset($rfq['suppliers'][(int)$sid]) || $rfq['suppliers'][(int)$sid]['is_ecom']) {
            $this->endpointReject('not_found');
            show_404();
        }
        $this->load->view('metode_pembelian/rfq/print', array('rfq' => $rfq, 's' => $rfq['suppliers'][(int)$sid]));
    }

    public function file($id = 0, $sid = 0)
    {
        return $this->send_file('rfq_file', $this->viewPermission, $id, $sid);
    }

    public function save()
    {
        return $this->write('rfq_save', 'Membuat RFQ', $this->addPermission, function () {
            $r = $this->rfq->create($this->post_array('items'), $this->post_array('supplier'), $this->post_text('keterangan'),
                $this->post_text('token'), $this->user());
            $this->endpointNote('id', $r['id']);
            return array('msg' => $r['no_rfq'] . ' tersimpan. Kirim RFQ ke supplier, lalu catat harga yang dibalas.', 'url' => site_url('metode_pembelian/rfq_penawaran/view/' . $r['id']));
        });
    }

    public function save_spec($id = 0)
    {
        return $this->write('rfq_save_spec', 'Menyimpan spesifikasi RFQ', $this->managePermission, function () use ($id) {
            $this->rfq->save_spec((int)$id, $this->post_array('spec'), $this->user());
            return array('msg' => 'Spesifikasi tersimpan.');
        });
    }

    public function add_supplier($id = 0)
    {
        return $this->write('rfq_add_supplier', 'Menambah supplier RFQ', $this->managePermission, function () use ($id) {
            $this->rfq->add_supplier((int)$id, (int)$this->input->post('id_supplier'), $this->user());
            return array('msg' => 'Supplier ditambahkan.');
        });
    }

    public function save_quote($id = 0, $sid = 0)
    {
        return $this->write('rfq_save_quote', 'Mencatat harga supplier RFQ', $this->managePermission, function () use ($id, $sid) {
            $file = $this->upload('file');
            try {
                $this->rfq->save_quote((int)$id, (int)$sid, (array)$this->input->post(), $file, $this->user());
            } catch (Throwable $e) {
                if ($file) @unlink(APPPATH . $file[0]);
                throw $e;
            }
            return array('msg' => 'Harga dari supplier tersimpan.');
        });
    }

    public function no_quote($id = 0, $sid = 0)
    {
        return $this->write('rfq_no_quote', 'Menandai supplier tidak menawar', $this->managePermission, function () use ($id, $sid) {
            $batal = $this->input->post('batal') === '1';
            $alasan = $this->post_text('alasan');
            $ket = $this->post_text('keterangan');
            $this->rfq->no_quote((int)$id, (int)$sid, $batal ? null : ($alasan . ($alasan !== '' && $ket !== '' ? ' · ' . $ket : '')), $this->user());
            return array('msg' => $batal ? 'Tanda tidak menawar dibatalkan.' : 'Supplier ditandai tidak menawar.');
        });
    }

    public function close($id = 0)
    {
        return $this->write('rfq_close', 'Menutup penawaran RFQ', $this->managePermission, function () use ($id) {
            $this->rfq->close((int)$id, $this->user());
            return array('msg' => 'Penawaran ditutup. Lanjut bandingkan di menu Perbandingan Penawaran.', 'url' => site_url('metode_pembelian/rfq_banding/view/' . (int)$id));
        });
    }

    public function reopen($id = 0)
    {
        return $this->write('rfq_reopen', 'Membuka kembali penawaran RFQ', $this->managePermission, function () use ($id) {
            $this->rfq->reopen((int)$id, $this->user());
            return array('msg' => 'Penawaran dibuka kembali; pemilihan direset.', 'url' => site_url('metode_pembelian/rfq_penawaran/view/' . (int)$id));
        });
    }
}
