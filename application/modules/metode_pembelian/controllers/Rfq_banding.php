<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Rfq_controller.php';

/** Purchase > Perbandingan Penawaran: tabel perbandingan, pemenang per item, ajukan approval. */
class Rfq_banding extends Rfq_controller
{
    protected $viewPermission = 'Rfq_Perbandingan.View';
    protected $managePermission = 'Rfq_Perbandingan.Manage';

    public function __construct()
    {
        parent::__construct();
        $this->template->title('Perbandingan Penawaran');
    }

    public function index()
    {
        return $this->page('rfq_banding_index', 'Membuka perbandingan penawaran', $this->viewPermission, 'rfq/banding_index', function () {
            return array('rows' => $this->rfq->listing(array('perbandingan', 'approval', 'ditolak', 'disetujui', 'po')));
        });
    }

    public function view($id = 0)
    {
        return $this->page('rfq_banding_view', 'Membuka tabel perbandingan RFQ', $this->viewPermission, 'rfq/banding', function () use ($id) {
            $rfq = $this->rfq->get((int)$id);
            if (!$rfq || $rfq['status'] === 'penawaran') return null;
            return array('rfq' => $rfq, 'logs' => $this->rfq->logs($rfq['id']), 'can_manage' => has_permission($this->managePermission),
                'can_reopen' => has_permission('Rfq_Penawaran.Manage'));
        });
    }

    public function file($id = 0, $sid = 0)
    {
        return $this->send_file('rfq_banding_file', $this->viewPermission, $id, $sid);
    }

    public function submit($id = 0)
    {
        return $this->write('rfq_submit', 'Mengajukan approval pemilihan supplier', $this->managePermission, function () use ($id) {
            $this->rfq->submit((int)$id, $this->post_array('pick'), $this->post_text('alasan'), $this->post_text('pic'), $this->user());
            return array('msg' => 'Pemilihan masuk Approval Pemilihan.');
        });
    }
}
