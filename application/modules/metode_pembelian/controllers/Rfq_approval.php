<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Rfq_controller.php';

/** Purchase > Approval Pemilihan (Management / Direktur). */
class Rfq_approval extends Rfq_controller
{
    protected $viewPermission = 'Rfq_Approval.View';
    protected $managePermission = 'Rfq_Approval.Manage';

    public function __construct()
    {
        parent::__construct();
        $this->template->title('Approval Pemilihan Supplier');
    }

    public function index()
    {
        return $this->page('rfq_approval_index', 'Membuka approval pemilihan supplier', $this->viewPermission, 'rfq/approval_index', function () {
            $rows = $this->rfq->listing(array('approval', 'ditolak', 'disetujui', 'po'));
            $names = $this->rfq->user_names(array_merge(array_column($rows, 'diajukan_by'), array_column($rows, 'diputus_by')));
            $ditolak = array_filter($rows, function ($r) { return $r['status'] === 'ditolak'; });
            return array('rows' => $rows, 'names' => $names, 'alasan' => $this->rfq->reject_reasons(array_column($ditolak, 'id')));
        });
    }

    public function view($id = 0)
    {
        return $this->page('rfq_approval_view', 'Membuka detail approval pemilihan', $this->viewPermission, 'rfq/approval', function () use ($id) {
            $rfq = $this->rfq->get((int)$id);
            if (!$rfq || !in_array($rfq['status'], array('approval', 'ditolak', 'disetujui', 'po'), true)) return null;
            return array('rfq' => $rfq, 'logs' => $this->rfq->logs($rfq['id']),
                'can_decide' => $rfq['status'] === 'approval' && has_permission($this->managePermission),
                'self' => (string)$rfq['diajukan_by'] === $this->user());
        });
    }

    public function file($id = 0, $sid = 0)
    {
        return $this->send_file('rfq_approval_file', $this->viewPermission, $id, $sid);
    }

    public function decide($id = 0)
    {
        return $this->write('rfq_decide', 'Memutuskan pemilihan supplier', $this->managePermission, function () use ($id) {
            $aksi = $this->post_text('aksi');
            $this->rfq->decide((int)$id, $aksi, $this->post_array('pick'), $this->post_text('alasan'), $this->user());
            return array('msg' => $aksi === 'tolak' ? 'Pemilihan ditolak.' : 'Pemilihan disetujui.', 'url' => site_url('metode_pembelian/rfq_approval'));
        });
    }
}
