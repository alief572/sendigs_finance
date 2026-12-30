<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

/** Purchase > Setting COA PO: akun debit Incoming per jenis PR (PO-R-80). PR Departemen memakai COA per item di PR. */
class Po_setting extends Admin_Controller
{
    use Audit_endpoint;
    use Document_activity_hook;

    protected $viewPermission = 'Po_Setting.View';
    protected $managePermission = 'Po_Setting.Manage';

    const JENIS = array('stok' => 'PR Stok (Persediaan)', 'asset' => 'PR Asset (Aset)');

    public function __construct()
    {
        parent::__construct();
        $this->template->title('Setting COA PO');
        $this->template->page_icon('fa fa-cog');
    }

    private function coa()
    {
        $acc = $this->load->database('accounting', true);
        $out = array();
        foreach ($acc->select('no_perkiraan, nama')->order_by('no_perkiraan')->get('coa_master')->result_array() as $r) {
            $out[$r['no_perkiraan']] = $r['nama'];
        }
        return $out;
    }

    public function index()
    {
        return $this->endpointAudit('purchase_order', 'po_setting', 'Membuka setting COA PO', 'runIndex');
    }

    protected function runIndex()
    {
        $this->endpointRestrict($this->viewPermission);
        $setting = array_column($this->db->get('tr_po_coa_setting')->result_array(), 'coa', 'jenis_pr');
        $this->template->set(array('jenis' => self::JENIS, 'setting' => $setting, 'coa' => $this->coa(), 'can_manage' => has_permission($this->managePermission)));
        $this->template->render('po_setting');
    }

    public function save()
    {
        return $this->endpointAudit('purchase_order', 'po_setting_save', 'Menyimpan setting COA PO', 'runSave', array(), 'write');
    }

    protected function runSave()
    {
        $reply = function ($status, $msg, $code = 200) {
            return $this->output->set_status_header($code)->set_content_type('application/json')->set_output(json_encode(array('status' => $status, 'msg' => $msg)));
        };
        if ($this->input->method() !== 'post' || !$this->input->is_ajax_request() || !has_permission($this->managePermission)) {
            return $reply(0, 'Anda tidak memiliki akses untuk aksi ini.', 403);
        }
        $input = $this->input->post('coa');
        $coa = $this->coa();
        $lama = array_column($this->db->get('tr_po_coa_setting')->result_array(), 'coa', 'jenis_pr');
        foreach (array_keys(self::JENIS) as $jenis) {
            $value = isset($input[$jenis]) && is_string($input[$jenis]) ? $input[$jenis] : '';
            if ($value !== '' && !isset($coa[$value]) && $value !== ($lama[$jenis] ?? '')) return $reply(0, 'COA tidak dikenal.', 422);
        }
        $this->db->trans_start();
        foreach (array_keys(self::JENIS) as $jenis) {
            $this->db->update('tr_po_coa_setting', array('coa' => isset($input[$jenis]) ? (string)$input[$jenis] : '',
                'updated_by' => (string)$this->auth->user_id(), 'updated_at' => date('Y-m-d H:i:s')), array('jenis_pr' => $jenis));
        }
        $this->db->trans_complete();
        return $this->db->trans_status() ? $reply(1, 'Setting COA tersimpan.') : $reply(0, 'Gagal menyimpan setting.', 500);
    }
}
