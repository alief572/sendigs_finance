<?php if (!defined('BASEPATH')) exit('No direct script access allowed');


require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Budget_rutin extends Admin_Controller
{
    use Document_activity_hook;


    protected $viewPermission   = "Budget_Rutin.View";
    protected $addPermission    = "Budget_Rutin.Add";
    protected $managePermission = "Budget_Rutin.Manage";
    protected $deletePermission = "Budget_Rutin.Delete";

    public function __construct()
    {
        parent::__construct();

        $this->load->model(array(
            'Budget_rutin/Budget_rutin_model',
            'All/All_model'
        ));
        $this->template->title('Manage Data Budget Stock');
        // $this->template->page_icon('fa fa-table');
        date_default_timezone_set("Asia/Bangkok");
    }

    //============================================= AUDIT TRAIL =============================================

    private $auditReason = null;
    private $auditData = array();

    private function completeAudit($message, $status, $data = array())
    {
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null) + $this->activityContext($status, $data + $this->auditData));
        }
    }

    /** Satu event per request; gagal bila ada alasan tercatat atau exception. */
    private function audited($method, $label, $run, $args = array(), $capture = true)
    {
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            if ($this->module_audit_recorder->begin('budget_rutin', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'reason', 'outcome'))) {
                $this->startActivity('budget_rutin', $method, $args);
            }
        }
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

    /** Lolos bila punya salah satu izin. */
    private function requirePermission($permissions)
    {
        $permissions = (array) $permissions;
        foreach ($permissions as $permission) {
            if (has_permission($permission)) return;
        }
        $this->completeAudit('Akses budget stock ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    private function isCode($value)
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9\-]{1,20}$/D', $value) === 1;
    }

    private function isId($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/D', (string) $value) === 1;
    }

    private function amount($value)
    {
        if ($value === null || $value === '') return 0.0;
        if (!is_scalar($value)) return null;
        $value = str_replace(',', '', (string) $value);
        return (is_numeric($value) && $value >= 0) ? (float) $value : null;
    }

    private function rejectSave($message, $reason)
    {
        $this->auditReason = $reason;
        echo json_encode(array('status' => 0, 'save' => false, 'pesan' => $message));
    }

    /** Lookup dropdown: id tidak valid menghasilkan daftar kosong. */
    private function lookupList($id, $load)
    {
        $this->requirePermission(array($this->viewPermission, $this->addPermission, $this->managePermission));
        if (!$this->isId($id)) {
            $this->auditReason = 'invalid_input';
            echo json_encode(array());
            return;
        }
        $this->auditData['id'] = (string) (int) $id;
        echo json_encode($load());
    }

    /** $work mengembalikan null bila semua tulis berhasil, selain itu kode alasan. */
    private function transaction($work)
    {
        $this->db->trans_begin();
        try {
            $reason = $work();
            if ($reason === null && ($this->db->trans_status() === FALSE || !$this->db->trans_commit())) {
                $reason = 'commit_failed';
            }
            if ($reason !== null) $this->db->trans_rollback();
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
        return $reason;
    }

    //============================================= ENDPOINT =============================================

    public function index()
    {
        $this->audited(__FUNCTION__, 'Membuka budget stock', 'runIndex');
    }

    public function get_cost_center($department)
    {
        $this->audited(__FUNCTION__, 'Data cost center', 'runGetCostCenter', array($department));
    }

    public function get_material($id_type)
    {
        $this->audited(__FUNCTION__, 'Data barang budget', 'runGetMaterial', array($id_type));
    }

    public function get_satuan($id_material)
    {
        $this->audited(__FUNCTION__, 'Data satuan budget', 'runGetSatuan', array($id_material));
    }

    public function create()
    {
        $this->audited(__FUNCTION__, 'Membuka form budget stock baru', 'runCreate');
    }

    public function kompilasi()
    {
        $this->audited(__FUNCTION__, 'Membuka kompilasi budget stock', 'runKompilasi');
    }

    public function edit($id = null)
    {
        $this->audited(__FUNCTION__, 'Membuka form budget stock', 'runEdit', array($id));
    }

    public function save_data()
    {
        $this->audited(__FUNCTION__, 'Menyimpan budget stock', 'runSaveData');
    }

    public function download_budget_stock($id_budget)
    {
        $this->audited(__FUNCTION__, 'Mengunduh budget stock', 'runDownloadBudgetStock', array($id_budget));
    }

    public function get_data()
    {
        $this->audited(__FUNCTION__, 'Data daftar budget stock', 'runGetData');
    }

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);
        $this->template->set('results', $this->Budget_rutin_model->GetBudgetRutin());
        $this->template->title('Budget Stock');
        $this->template->render('list');
    }

    private function runGetCostCenter($department)
    {
        $this->lookupList($department, function () use ($department) { return $this->All_model->GetCostCenter($department); });
    }

    private function runGetMaterial($id_type)
    {
        $this->lookupList($id_type, function () use ($id_type) {
            return $this->All_model->GetOneTable('accessories', array('id_category' => $id_type, 'deleted_date' => NULL, 'status' => '1'), 'stock_name');
        });
    }

    private function runGetSatuan($id_material)
    {
        $this->lookupList($id_material, function () use ($id_material) {
            $row = $this->db->get_where('accessories', array('id' => $id_material))->result_array();
            return $this->All_model->GetOneTable('ms_satuan', array('id' => !empty($row[0]['id_unit']) ? $row[0]['id_unit'] : 0));
        });
    }

    private function runCreate()
    {
        $this->requirePermission($this->addPermission);
        $this->template->set('datdepartemen', $this->All_model->GetWarehouseStok());
        $this->template->set('jenisrutin', $this->All_model->GetOneTable('accessories_category', "deleted_date IS NULL", 'nm_category'));
        $this->template->title('Budget Stock');
        $this->template->render('budget_rutin_form');
    }

    private function runSaveData()
    {
        $this->requirePermission($this->managePermission);
        $this->auditData['action'] = 'update';
        $code_budget = $this->input->post('id');
        if (empty($code_budget)) $code_budget = 'BR-00002';
        $items = $this->input->post('items');

        // Rincian lama dihapus seluruhnya, jadi form tanpa daftar barang tidak boleh diterima.
        if (!$this->isCode($code_budget) || !is_array($items) || !$items) {
            return $this->rejectSave('Data tidak valid. Muat ulang halaman lalu coba lagi.', 'invalid_input');
        }
        $this->auditData['id'] = $code_budget;

        $rows = array();
        foreach ($items as $id_barang => $row) {
            $qty = is_array($row) ? $this->amount($row['kebutuhan_month'] ?? null) : null;
            $price = is_array($row) ? $this->amount($row['price_reference'] ?? null) : null;
            $satuan = is_array($row) ? ($row['satuan'] ?? '') : null;
            $note = is_array($row) ? ($row['keterangan'] ?? '') : null;
            if (!$this->isId($id_barang) || $qty === null || $price === null || !is_string($satuan) || !is_string($note)) {
                return $this->rejectSave('Data barang tidak valid.', 'invalid_input');
            }
            if ($qty > 0) {
                $rows[] = array(
                    'code_budget'     => $code_budget,
                    'jenis_barang'    => (int) ($row['jenis_barang'] ?? 0),
                    'id_barang'       => $id_barang,
                    'kebutuhan_month' => $qty,
                    'satuan'          => $satuan,
                    'price_reference' => $price,
                    'total_price'     => $qty * $price,
                    'keterangan'      => $note
                );
            }
        }
        if (!$this->db->get_where('budget_rutin_header', array('code_budget' => $code_budget))->row()) {
            return $this->rejectSave('Data budget tidak ditemukan.', 'not_found');
        }
        $this->auditData['row_count'] = count($rows);

        $reason = $this->transaction(function () use ($code_budget, $rows) {
            if (!$this->db->where('code_budget', $code_budget)->delete('budget_rutin_detail')) return 'write_failed';
            if ($rows && $this->db->insert_batch('budget_rutin_detail', $rows) === false) return 'write_failed';
            $this->db->set('rev', 'rev+1', FALSE);
            $this->db->set('modified_by', $this->auth->user_id());
            $this->db->set('modified_on', date('Y-m-d H:i:s'));
            return $this->db->where('code_budget', $code_budget)->update('budget_rutin_header') ? null : 'write_failed';
        });
        if ($reason !== null) return $this->rejectSave('Gagal menyimpan budget stock!', $reason);

        history("Update Budget Stock on " . $code_budget);
        echo json_encode(array('status' => 1, 'save' => true, 'pesan' => 'Seluruh data Budget Stock berhasil disimpan!'));
    }

    private function runDownloadBudgetStock($id_budget)
    {
        $this->requirePermission($this->viewPermission);
        if (!$this->isCode($id_budget)) {
            $this->auditReason = 'invalid_input';
            echo 'Data tidak valid.';
            return;
        }
        $this->auditData['id'] = $id_budget;
        $detail = $this->Budget_rutin_model->get_detail_budget($id_budget);
        $header = $this->db->get_where('budget_rutin_header', array('code_budget' => $id_budget))->row();
        $this->auditData['row_count'] = count($detail);
        $this->load->view('excel_list_budget_detail', array(
            'data_detail' => $detail,
            'warehouse'   => $this->db->get_where('warehouse', array('id' => $header ? $header->department : 1))->row()
        ));
    }

    private function runGetData()
    {
        $this->requirePermission($this->viewPermission);
        $this->Budget_rutin_model->get_data();
    }

    private function runKompilasi()
    {
        $this->requirePermission($this->viewPermission);
        $group_header = $this->db->query("SELECT a.department, a.costcenter, b.nm_gudang AS nm_dept, c.cost_center FROM budget_rutin_header a join warehouse b on a.department=b.id left join department_center c on a.costcenter=c.id GROUP BY a.department,a.costcenter, b.nm_gudang, c.cost_center")->result_array();
        $group_barang = $this->db->query("SELECT a.id_barang, a.jenis_barang, z.code AS satuan, b.nm_category as jenisbarang, c.stock_name AS nama, c.spec AS spec1, '' AS spec2 FROM budget_rutin_detail a join accessories_category b on a.jenis_barang=b.id join accessories c on a.id_barang=c.id left join ms_satuan z ON a.satuan=z.id GROUP BY a.id_barang, a.jenis_barang, a.satuan, b.nm_category, c.stock_name, c.spec ORDER BY jenisbarang ASC, nama")->result_array();
        $this->template->set('group_header', $group_header);
        $this->template->set('group_barang', $group_barang);
        $this->template->title('Kompilasi Budget Stock');
        $this->template->render('kompilasi');
    }

    private function runEdit($id = null)
    {
        $this->requirePermission($this->managePermission);
        if ($id !== null && !$this->isCode($id)) {
            $this->auditReason = 'invalid_input';
            echo 'Data tidak valid.';
            return;
        }
        if ($id !== null) $this->auditData['id'] = $id;
        $data = $this->Budget_rutin_model->find_by(array('code_budget' => $id));
        if (!$data) {
            $data = $this->Budget_rutin_model->find_by(array('department' => 1));
        }

        $code_budget = $data ? $data->code_budget : ($id ? $id : 'BR-00002');
        $warehouse   = $this->db->get_where('warehouse', ['id' => $data ? $data->department : 1])->row();
        
        $this->db->where('deleted_date IS NULL');
        $this->db->order_by('nm_category', 'ASC');
        $categories  = $this->db->get('accessories_category')->result();

        $items_by_cat = [];
        foreach ($categories as $cat) {
            $items_by_cat[$cat->id] = $this->Budget_rutin_model->get_category_budget_items($code_budget, $cat->id);
        }

        $this->template->set('id', $code_budget);
        $this->template->set('code_budget', $code_budget);
        $this->template->set('categories', $categories);
        $this->template->set('items_by_cat', $items_by_cat);
        $this->template->set('data', $data);
        $this->template->set('warehouse', $warehouse);
        $this->template->title('Budget Stock >> ' . (!empty($warehouse) ? strtoupper($warehouse->nm_gudang) : 'SENTRAL SISTEM'));
        $this->template->render('budget_rutin_form');
    }
}
