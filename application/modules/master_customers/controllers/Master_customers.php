<?php

if (!defined('BASEPATH')) {
	exit('No direct script access allowed');
}

/*
 * @author Ichsan
 * @copyright Copyright (c) 2019, Ichsan
 *
 * This is controller for Master Supplier
 */

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Master_customers extends Admin_Controller
{
    use Document_activity_hook;

	//Permission
	protected $viewPermission 	= 'Master_customers.View';
	protected $addPermission  	= 'Master_customers.Add';
	protected $managePermission = 'Master_customers.Manage';
	protected $deletePermission = 'Master_customers.Delete';

	public function __construct()
	{
		parent::__construct();

		$this->load->library(array('Mpdf', 'upload', 'Image_lib'));
		$this->load->model(array(
			'Master_customers/Customer_model',
			'Aktifitas/aktifitas_model',
		));
		$this->template->title('Manage Data Supplier');
		$this->template->page_icon('fa fa-building-o');

		date_default_timezone_set('Asia/Bangkok');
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
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            if ($this->module_audit_recorder->begin('master_customers', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'file_count', 'reason', 'outcome'))) {
                $this->startActivity('master_customers', $method, $args ?? array());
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
        $this->completeAudit('Akses master customer ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    private static $customerFields = array('id_category_customer', 'name_customer', 'telephone', 'telephone_2', 'fax', 'email', 'start_date',
        'id_karyawan', 'id_prov', 'id_kota', 'address_office', 'zip_code', 'longitude', 'latitude', 'activation', 'facility', 'name_bank',
        'no_rekening', 'nama_rekening', 'alamat_bank', 'swift_code', 'npwp', 'npwp_name', 'npwp_address', 'payment_term', 'nominal_dp',
        'sisa_pembayaran', 'start_recive', 'end_recive');

    private static $customerFlags = array('senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu', 'berita_acara', 'faktur', 'tdp',
        'real_po', 'ttd_specimen', 'payement_certificate', 'photo', 'siup', 'spk', 'delivery_order', 'need_npwp');

    private static $supplierFields = array('id_category_supplier', 'name_suplier', 'telephone', 'telephone_2', 'fax', 'email', 'start_date',
        'address_office', 'zip_code', 'longitude', 'latitude', 'activation', 'name_bank', 'no_rekening', 'nama_rekening', 'alamat_bank',
        'swift_code', 'payment_term');

    private function isCode($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[A-Za-z0-9_\-]{1,20}$/D', (string) $value) === 1;
    }

    private function rejectJson($message, $reason)
    {
        $this->auditReason = $reason;
        echo json_encode(array('pesan' => $message, 'status' => 0));
    }

    private function invalid($reason = 'invalid_input')
    {
        return $this->rejectJson($reason === 'not_found' ? 'Data tidak ditemukan.' : 'Data tidak valid.', $reason);
    }

    /** Nilai form skalar untuk daftar kolom; null bila ada yang bukan skalar. */
    private function pick($source, array $fields)
    {
        $data = array();
        foreach ($fields as $field) {
            $value = isset($source[$field]) ? $source[$field] : '';
            if (!is_scalar($value)) return null;
            $data[$field] = $value;
        }
        return $data;
    }

    /** Baris berulang dari form; null bila bentuknya tidak valid. $map: kolom tabel => kunci form. */
    private function formRows($input, array $map, array $extra)
    {
        if (empty($input)) return array();
        if (!is_array($input)) return null;
        $rows = array();
        foreach ($input as $values) {
            if (!is_array($values)) return null;
            $row = $this->pick($values, array_values($map));
            if ($row === null) return null;
            $rows[] = array_combine(array_keys($map), array_values($row)) + $extra;
        }
        return $rows;
    }

    private function escapeData($value)
    {
        if (is_array($value)) return array_map(array($this, 'escapeData'), $value);
        if (is_object($value)) return (object) array_map(array($this, 'escapeData'), (array) $value);
        return is_string($value) ? html_escape($value) : $value;
    }

    private function exists($table, array $where)
    {
        return (bool) $this->db->get_where($table, $where)->row();
    }

    private function insertAll($table, array $rows)
    {
        foreach ($rows as $row) {
            if (!$this->db->insert($table, $row)) return false;
        }
        return true;
    }

    /** Jalankan tulis lalu balas JSON sesuai kontrak lama. */
    private function saveResult($work, $historyText, $success = 'Success Save Item. Thanks ...')
    {
        $reason = $this->transaction($work);
        if ($reason !== null) return $this->rejectJson('Gagal Save Item. Thanks ...', $reason);
        history($historyText);
        echo json_encode(array('pesan' => $success, 'status' => 1));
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
        $this->audited(__FUNCTION__, 'Membuka master customer', 'runIndex');
    }

    public function viewCustomer($id)
    {
        $this->audited(__FUNCTION__, 'Membuka detail customer', 'runViewCustomer', array($id));
    }

    public function editCustomer($id)
    {
        $this->audited(__FUNCTION__, 'Membuka form edit customer', 'runEditCustomer', array($id));
    }

    public function EditCategory($id)
    {
        $this->audited(__FUNCTION__, 'Membuka form edit kategori customer', 'runEditCategory', array($id));
    }

    public function ViewCategory($id)
    {
        $this->audited(__FUNCTION__, 'Membuka detail kategori supplier', 'runViewCategory', array($id));
    }

    public function viewInventory()
    {
        $this->audited(__FUNCTION__, 'Membuka detail inventory', 'runViewInventory');
    }

    public function addCustomer()
    {
        $this->audited(__FUNCTION__, 'Membuka form customer baru', 'runAddCustomer');
    }

    public function addInternational()
    {
        $this->audited(__FUNCTION__, 'Membuka form supplier internasional', 'runAddInternational');
    }

    public function addCategory()
    {
        $this->audited(__FUNCTION__, 'Membuka form kategori customer', 'runAddCategory');
    }

    public function delDetail()
    {
        $this->audited(__FUNCTION__, 'Menghapus komposisi inventory', 'runDelDetail');
    }

    public function deleteCategory()
    {
        $this->audited(__FUNCTION__, 'Menonaktifkan kategori customer', 'runDeleteCategory');
    }

    public function deletelokal()
    {
        $this->audited(__FUNCTION__, 'Menghapus customer', 'runDeletelokal');
    }

    public function deleteinternational()
    {
        $this->audited(__FUNCTION__, 'Menghapus supplier internasional', 'runDeleteinternational');
    }

    public function saveNewCategory()
    {
        $this->audited(__FUNCTION__, 'Menambah kategori customer', 'runSaveNewCategory');
    }

    public function saveNewcustomer()
    {
        $this->audited(__FUNCTION__, 'Menambah customer', 'runSaveNewcustomer');
    }

    public function saveEditcustomer()
    {
        $this->audited(__FUNCTION__, 'Mengubah customer', 'runSaveEditcustomer');
    }

    public function saveNewInternational()
    {
        $this->audited(__FUNCTION__, 'Menambah supplier internasional', 'runSaveNewInternational');
    }

    public function saveEditLocal()
    {
        $this->audited(__FUNCTION__, 'Mengubah supplier lokal', 'runSaveEditLocal');
    }

    public function saveEditInternational()
    {
        $this->audited(__FUNCTION__, 'Mengubah supplier internasional', 'runSaveEditInternational');
    }

    public function saveEditCategory()
    {
        $this->audited(__FUNCTION__, 'Mengubah kategori customer', 'runSaveEditCategory');
    }

    public function saveEditinventory()
    {
        $this->audited(__FUNCTION__, 'Mengubah inventory', 'runSaveEditinventory');
    }

    public function getkota()
    {
        $this->audited(__FUNCTION__, 'Data kota', 'runGetkota');
    }

    public function saveNewinventoryold()
    {
        $this->audited(__FUNCTION__, 'Menambah inventory', 'runSaveNewinventoryold');
    }

    //============================================= HALAMAN =============================================

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);
        $this->template->page_icon('fa fa-users');
        $category = $this->Customer_model->get_data('child_customer_category', 'activation', 'active');
        $customer = $this->Customer_model->getCustomer();
        $this->auditData['row_count'] = count($customer);
        $this->template->set('results', $this->escapeData(array('customer' => $customer, 'category' => $category)));
        $this->template->title('Master Customer');
        $this->template->render('index');
    }

    private function runViewCustomer($id)
    {
        $this->requirePermission($this->viewPermission);
        $this->customerPage($id, 'fa fa-page', 'View Customer', 'view_customer');
    }

    private function runEditCustomer($id)
    {
        $this->requirePermission($this->managePermission);
        $this->customerPage($id, 'fa fa-edit', 'Edit Suplier', 'edit_customer');
    }

    private function customerPage($id, $icon, $title, $view)
    {
        if (!$this->isCode($id)) return $this->invalid();
        $this->auditData['id'] = (string) $id;
        $cus = $this->db->get_where('master_customers', array('id_customer' => $id))->result();
        if (!$cus) return $this->invalid('not_found');

        $data = [
            'cus'      => $cus,
            'category' => $this->Customer_model->get_data('child_customer_category', 'activation', 'active'),
            'cate'     => $this->db->get_where('child_category_customer', array('id_customer' => $id))->result(),
            'kota'     => $this->Customer_model->get_data('kota'),
            'prof'     => $this->Customer_model->get_data('provinsi'),
            'pic'      => $this->db->get_where('child_customer_pic', array('id_customer' => $id))->result(),
            'karyawan' => $this->db->get_where('ms_karyawan', array('divisi' => 12, 'deleted' => 0))->result()
        ];
        $this->template->page_icon($icon);
        $this->template->set('results', $this->escapeData($data));
        $this->template->title($title);
        $this->template->render($view);
    }

    private function runEditCategory($id)
    {
        $this->requirePermission($this->managePermission);
        $this->categoryPage($id, 'child_customer_category', 'id_category_customer', 'Edit Customer', 'edit_category');
    }

    private function runViewCategory($id)
    {
        $this->requirePermission($this->viewPermission);
        $this->categoryPage($id, 'child_supplier_category', 'id_category_supplier', 'Edit Suplier', 'view_category');
    }

    private function categoryPage($id, $table, $column, $title, $view)
    {
        if (!$this->isCode($id)) return $this->invalid();
        $this->auditData['id'] = (string) $id;
        $category = $this->db->get_where($table, array($column => $id))->result();
        if (!$category) return $this->invalid('not_found');
        $this->template->page_icon('fa fa-edit');
        $this->template->set('results', $this->escapeData(array('category' => $category)));
        $this->template->title($title);
        $this->template->render($view);
    }

    private function runViewInventory()
    {
        $this->requirePermission($this->viewPermission);
        $id = $this->input->post('id');
        if (!$this->isCode($id)) return $this->invalid();
        $this->auditData['id'] = (string) $id;
        $data = [
            'inven'     => $this->db->get_where('ms_inventory_category1', array('id_category1' => $id))->result(),
            'komposisi' => $this->db->get_where('ms_compotition', array('id_category1' => $id, 'deleted' => '0'))->result(),
            // Inventory_2_model tidak pernah dimuat modul ini; endpoint sudah gagal sejak sebelum Fase 14.
            'lvl1'      => $this->Inventory_2_model->get_data('ms_inventory_type')
        ];
        $this->template->set('results', $this->escapeData($data));
        $this->template->render('view_inventory');
    }

    private function runAddCustomer()
    {
        $this->requirePermission($this->addPermission);
        $data = [
            'category' => $this->Customer_model->get_data('child_customer_category', 'activation', 'active'),
            'prof'     => $this->Customer_model->get_data('provinsi'),
            'karyawan' => $this->db->get_where('ms_karyawan', array('divisi' => 12, 'deleted' => 0))->result()
        ];
        $this->template->page_icon('fa fa-pencil');
        $this->template->set('results', $this->escapeData($data));
        $this->template->title('Add Customer');
        $this->template->render('add_customer');
    }

    private function runAddInternational()
    {
        $this->requirePermission($this->addPermission);
        $data = [
            'category' => $this->Suplier_model->get_data('child_supplier_category'),
            'negara'   => $this->Suplier_model->get_data('negara')
        ];
        $this->template->page_icon('fa fa-pencil');
        $this->template->set('results', $this->escapeData($data));
        $this->template->title('Add Suplier Local');
        $this->template->render('add_international');
    }

    private function runAddCategory()
    {
        $this->requirePermission($this->addPermission);
        $this->template->page_icon('fa fa-pencil');
        $this->template->title('Add Customer Local');
        $this->template->render('add_category');
    }

    //============================================= HAPUS =============================================

    private function softDelete($table, $column, $data, $historyText)
    {
        $this->requirePermission($this->deletePermission);
        $this->auditData['action'] = 'delete';
        $id = $this->input->post('id');
        if (!$this->isCode($id)) return $this->invalid();
        $this->auditData['id'] = (string) $id;
        if (!$this->exists($table, array($column => $id))) return $this->invalid('not_found');

        $data += array('deleted_by' => $this->auth->user_id());
        $this->saveResult(function () use ($table, $column, $id, $data) {
            return $this->db->where($column, $id)->update($table, $data) ? null : 'write_failed';
        }, $historyText . ' ' . $id);
    }

    private function runDelDetail()
    {
        $this->softDelete('ms_compotition', 'id_compotition', array('deleted' => '1'), 'Hapus komposisi');
    }

    private function runDeleteCategory()
    {
        $this->softDelete('child_customer_category', 'id_category_customer', array('activation' => 'inactive'), 'Nonaktifkan kategori customer');
    }

    private function runDeletelokal()
    {
        $this->softDelete('master_customers', 'id_customer', array('deleted' => '1'), 'Hapus customer');
    }

    private function runDeleteinternational()
    {
        $this->softDelete('master_supplier', 'id_suplier', array('deleted' => '1'), 'Hapus supplier');
    }

    //============================================= SIMPAN =============================================

    private function runSaveNewCategory()
    {
        $this->requirePermission($this->addPermission);
        $this->auditData['action'] = 'insert';
        $data = $this->pick((array) $this->input->post(), array('name_category_customer', 'customer_code'));
        if ($data === null || trim((string) $data['name_category_customer']) === '') return $this->invalid();

        $code = $this->Customer_model->generate_Category();
        $this->auditData['id'] = $code;
        $data += array('id_category_customer' => $code, 'activation' => 'active', 'created_on' => date('Y-m-d H:i:s'), 'created_by' => $this->auth->user_id());
        $this->saveResult(function () use ($data) {
            return $this->db->insert('child_customer_category', $data) ? null : 'write_failed';
        }, 'Tambah kategori customer ' . $code);
    }

    private function runSaveEditCategory()
    {
        $this->requirePermission($this->managePermission);
        $this->auditData['action'] = 'update';
        $post = (array) $this->input->post();
        $id = $post['id_category_customer'] ?? null;
        $data = $this->pick($post, array('name_category_customer', 'customer_code'));
        if (!$this->isCode($id) || $data === null || trim((string) $data['name_category_customer']) === '') return $this->invalid();
        $this->auditData['id'] = (string) $id;
        if (!$this->exists('child_customer_category', array('id_category_customer' => $id))) return $this->invalid('not_found');

        $data += array('modified_on' => date('Y-m-d H:i:s'), 'modified_by' => $this->auth->user_id());
        $this->saveResult(function () use ($id, $data) {
            return $this->db->where('id_category_customer', $id)->update('child_customer_category', $data) ? null : 'write_failed';
        }, 'Ubah kategori customer ' . $id);
    }

    /** Header dan baris anak customer dari form; null bila tidak valid. */
    private function customerInput(array $post)
    {
        $header = $this->pick($post, self::$customerFields);
        if ($header === null || trim((string) $header['name_customer']) === '') return null;
        $invoice = $post['address_invoice'] ?? '';
        if (!is_scalar($invoice)) return null;
        $header['adress_invoice'] = $invoice;
        foreach (self::$customerFlags as $flag) $header[$flag] = isset($post[$flag]) ? 'Y' : 'N';

        $pic = $this->formRows($post['data1'] ?? null, array('name_pic' => 'name_pic', 'phone_pic' => 'phone_pic', 'email_pic' => 'email_pic', 'position_pic' => 'position_pic'), array());
        $category = $this->formRows($post['data2'] ?? null, array('name_category_customer' => 'id_category_customer'), array());
        return ($pic === null || $category === null) ? null : array($header, $pic, $category);
    }

    private function withKey(array $rows, $column, $value)
    {
        return array_map(function ($row) use ($column, $value) { return array($column => $value) + $row; }, $rows);
    }

    private function runSaveNewcustomer()
    {
        $this->requirePermission($this->addPermission);
        $this->auditData['action'] = 'insert';
        $input = $this->customerInput((array) $this->input->post());
        if ($input === null) return $this->invalid();
        list($header, $pic, $category) = $input;

        $code = $this->Customer_model->generate_id();
        $this->auditData['id'] = $code;
        $header = array('id_customer' => $code) + $header + array('deleted' => '0', 'created_on' => date('Y-m-d H:i:s'), 'created_by' => $this->auth->user_id());
        $pic = $this->withKey($pic, 'id_customer', $code);
        $category = $this->withKey($category, 'id_customer', $code);

        $this->saveResult(function () use ($header, $pic, $category) {
            $ok = $this->db->insert('master_customers', $header)
                && $this->insertAll('child_customer_pic', $pic)
                && $this->insertAll('child_category_customer', $category);
            return $ok ? null : 'write_failed';
        }, 'Tambah customer ' . $code, 'Success Save Item. invenThanks ...');
    }

    private function runSaveEditcustomer()
    {
        $this->requirePermission($this->managePermission);
        $this->auditData['action'] = 'update';
        $post = (array) $this->input->post();
        $id = $post['id_customer'] ?? null;
        $input = $this->customerInput($post);
        if (!$this->isCode($id) || $input === null) return $this->invalid();
        list($header, $pic, $category) = $input;
        $this->auditData['id'] = (string) $id;
        if (!$this->exists('master_customers', array('id_customer' => $id, 'deleted' => '0'))) return $this->invalid('not_found');

        // created_on/created_by dibiarkan: edit tidak mengganti pembuat data.
        $pic = $this->withKey($pic, 'id_customer', $id);
        $category = $this->withKey($category, 'id_customer', $id);

        $this->saveResult(function () use ($id, $header, $pic, $category) {
            $ok = $this->db->where('id_customer', $id)->update('master_customers', $header)
                && $this->db->delete('child_customer_pic', array('id_customer' => $id))
                && $this->insertAll('child_customer_pic', $pic)
                && $this->db->delete('child_category_customer', array('id_customer' => $id))
                && $this->insertAll('child_category_customer', $category);
            return $ok ? null : 'write_failed';
        }, 'Ubah customer ' . $id, 'Success Save Item. invenThanks ...');
    }

    private function supplierInput(array $post, $location)
    {
        $extra = $location === 'local' ? array('id_prov', 'id_kota', 'npwp', 'npwp_name', 'npwp_address') : array('id_negara', 'international_prov', 'international_kota');
        $header = $this->pick($post, array_merge(self::$supplierFields, $extra));
        $pic = $this->formRows($post['data1'] ?? null, array('name_pic' => 'name_pic', 'phone_pic' => 'phone_pic', 'email_pic' => 'email_pic', 'position_pic' => 'position_pic'), array());
        if ($header === null || $pic === null || trim((string) $header['name_suplier']) === '') return null;
        return array($header + array('suplier_location' => $location), $pic);
    }

    private function runSaveNewInternational()
    {
        $this->requirePermission($this->addPermission);
        $this->auditData['action'] = 'insert';
        $input = $this->supplierInput((array) $this->input->post(), 'international');
        if ($input === null) return $this->invalid();
        list($header, $pic) = $input;

        // Suplier_model tidak pernah dimuat modul ini; endpoint sudah gagal sejak sebelum Fase 14.
        $code = $this->Suplier_model->generate_id();
        $header = array('id_suplier' => $code) + $header + array('deleted' => '0', 'created_on' => date('Y-m-d H:i:s'), 'created_by' => $this->auth->user_id());
        $pic = $this->withKey($pic, 'id_suplier', $code);
        $this->saveResult(function () use ($header, $pic) {
            return $this->db->insert('master_supplier', $header) && $this->insertAll('child_supplier_pic', $pic) ? null : 'write_failed';
        }, 'Tambah supplier ' . $code, 'Success Save Item. invenThanks ...');
    }

    private function updateSupplier($location)
    {
        $this->requirePermission($this->managePermission);
        $this->auditData['action'] = 'update';
        $post = (array) $this->input->post();
        $id = $post['id_suplier'] ?? null;
        $input = $this->supplierInput($post, $location);
        if (!$this->isCode($id) || $input === null) return $this->invalid();
        list($header, $pic) = $input;
        $this->auditData['id'] = (string) $id;
        if (!$this->exists('master_supplier', array('id_suplier' => $id, 'deleted' => '0'))) return $this->invalid('not_found');

        $pic = $this->withKey($pic, 'id_suplier', $id);
        $this->saveResult(function () use ($id, $header, $pic) {
            $ok = $this->db->where('id_suplier', $id)->update('master_supplier', $header)
                && $this->db->delete('child_supplier_pic', array('id_suplier' => $id))
                && $this->insertAll('child_supplier_pic', $pic);
            return $ok ? null : 'write_failed';
        }, 'Ubah supplier ' . $id, 'Success Save Item. invenThanks ...');
    }

    private function runSaveEditLocal()
    {
        $this->updateSupplier('local');
    }

    private function runSaveEditInternational()
    {
        $this->updateSupplier('international');
    }

    private function runSaveEditinventory()
    {
        $this->requirePermission($this->managePermission);
        $this->auditData['action'] = 'update';
        $post = (array) $this->input->post();
        $hd = $post['hd1'] ?? null;
        $id = is_array($hd) && isset($hd['1']['id_inventory']) ? $hd['1']['id_inventory'] : null;
        if (!$this->isCode($id)) return $this->invalid();
        $this->auditData['id'] = (string) $id;

        $session = $this->session->userdata('app_session');
        $headers = $this->formRows($hd, array('id_type' => 'inventory_1', 'nama' => 'nm_inventory'), array('modified_on' => date('Y-m-d H:i:s'), 'modified_by' => $this->auth->user_id(), 'deleted' => '0'));
        $new = $this->formRows($post['data1'] ?? null, array('name_compotition' => 'name_compotition'), array('id_category1' => $id, 'deleted' => '0', 'created_on' => date('Y-m-d H:i:s'), 'created_by' => $session['id_user'] ?? null));
        $old = $this->formRows($post['data2'] ?? null, array('id_compotition' => 'id_compotition', 'name_compotition' => 'name_compotition'), array('deleted' => '0', 'modified_on' => date('Y-m-d H:i:s'), 'modified_by' => $session['id_user'] ?? null));
        if ($headers === null || $new === null || $old === null) return $this->invalid();
        foreach ($old as $row) {
            if (!$this->isCode($row['id_compotition'])) return $this->invalid();
        }
        if (!$this->exists('ms_inventory_category1', array('id_category1' => $id))) return $this->invalid('not_found');

        $this->saveResult(function () use ($id, $headers, $new, $old) {
            foreach ($headers as $row) {
                if (!$this->db->where('id_category1', $id)->update('ms_inventory_category1', $row)) return 'write_failed';
            }
            if (!$this->insertAll('ms_compotition', $new)) return 'write_failed';
            foreach ($old as $row) {
                $info = $row['id_compotition'];
                unset($row['id_compotition']);
                // Komposisi milik inventory lain tidak ikut terubah.
                if (!$this->db->where(array('id_compotition' => $info, 'id_category1' => $id))->update('ms_compotition', $row)) return 'write_failed';
            }
            return null;
        }, 'Ubah inventory ' . $id, 'Success Save Item. invenThanks ...');
    }

    private function runGetkota()
    {
        $this->requirePermission(array($this->viewPermission, $this->addPermission, $this->managePermission));
        $id_prov = $this->input->get('id_prov');
        $data = array();
        if ($this->isCode($id_prov)) {
            $data = $this->Customer_model->carikota($id_prov);
        } else {
            $this->auditReason = 'invalid_input';
        }
        $this->auditData['row_count'] = count($data);
        echo "<select id='id_kota' name='id_kota' class='form-control input-sm select2'>";
        echo "<option value=''>--Pilih--</option>";
        foreach ($data as $st) {
            echo "<option value='" . html_escape($st->id_prov) . "'>" . html_escape($st->nama_kota) . "</option>";
        }
        echo "</select>";
    }

    private function runSaveNewinventoryold()
    {
        $this->requirePermission($this->addPermission);
        $this->auditData['action'] = 'insert';
        $data = $this->pick((array) $this->input->post(), array('inventory_1', 'nm_inventory'));
        if ($data === null) return $this->invalid();

        // Suplier_model tidak pernah dimuat modul ini; endpoint sudah gagal sejak sebelum Fase 14.
        $code = $this->Suplier_model->generate_id();
        $row = array('id_category1' => $code, 'id_type' => $data['inventory_1'], 'nama' => $data['nm_inventory'], 'aktif' => 'aktif',
            'created_on' => date('Y-m-d H:i:s'), 'created_by' => $this->auth->user_id(), 'deleted' => '0');
        $this->saveResult(function () use ($row) {
            return $this->db->insert('ms_inventory_category1', $row) ? null : 'write_failed';
        }, 'Tambah inventory ' . $code, 'Success Save Item. invenThanks ...');
    }
}
