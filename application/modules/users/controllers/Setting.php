<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/*
 * @author CokesHome
 * @copyright Copyright (c) 2015, CokesHome
 *
 * This is controller for Users Management
 */

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Setting extends Admin_Controller
{
    use Document_activity_hook;

    /**
     * Load the models, library, etc
     *
     *
     */

    //Permissions
    protected $viewPermission   = "Users.View";
    protected $addPermission    = "Users.Add";
    protected $managePermission = "Users.Manage";
    protected $deletePermission = "Users.Delete";

    protected $hris;

    public function __construct()
    {
        parent::__construct();
        $this->lang->load('users');
        $this->load->model(array(
            'users/users_model',
            'users/groups_model',
            'users/user_groups_model',
            'users/permissions_model',
            'users/user_permissions_model',
            'Cabang/Cabang_model',
        ));

        $this->template->page_icon('fa fa-users');

        $this->hris = $this->load->database('hris', true);
    }

    //============================================= AUDIT TRAIL =============================================

    private $auditReason = null;
    private $auditData = array();

    private function completeAudit($message, $status, $data = array())
    {
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null)
                + $this->activityContext($status, $data + $this->auditData));
        }
    }

    /** Satu event per request; gagal bila ada alasan tercatat atau exception. */
    private function audited($method, $label, $run, $args = array(), $capture = true)
    {
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            if ($this->module_audit_recorder->begin('users', $method, array(), array('id', 'action', 'row_count', 'reason', 'outcome', 'permission_added', 'permission_removed', 'added_count', 'removed_count'))) {
                $this->startActivity('users', $method, $args);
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
        $this->completeAudit('Akses manajemen user ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    private function isId($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/D', (string) $value) === 1;
    }

    /** redirect() menghentikan proses, jadi event dicatat lebih dulu. */
    private function failRedirect($message, $reason)
    {
        $this->auditReason = $reason;
        $this->completeAudit('Permintaan manajemen user ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
        $this->template->set_message($message, 'error');
        redirect('users/setting');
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

    /** save_user() di dalam transaksi; true hanya bila commit berhasil. */
    private function commitUser($type, $id)
    {
        $this->auditData['action'] = $type === 'insert' ? 'insert' : 'update';
        $reason = $this->transaction(function () use ($type, $id) {
            return $this->save_user($type, $id) ? null : ($this->auditReason ?: 'write_failed');
        });
        $this->auditReason = $reason;
        return $reason === null;
    }

    private function deleteUsers()
    {
        $this->requirePermission($this->deletePermission);
        $this->auditData['action'] = 'delete';
        $checked = $this->input->post('checked');
        $valid = is_array($checked) && count($checked) && count($checked) <= 100;
        if ($valid) {
            foreach ($checked as $pid) $valid = $valid && $this->isId($pid);
        }
        if (!$valid) {
            $this->auditReason = 'invalid_input';
            $this->template->set_message(lang('users_del_error'), 'error');
        } else {
            $ids = array_values(array_unique(array_map('intval', $checked)));
            $this->auditData['id'] = $ids;
            $sql = array();
            $reason = $this->transaction(function () use ($ids, &$sql) {
                foreach ($ids as $pid) {
                    if (!$this->users_model->delete($pid)) return 'write_failed';
                    $sql[$pid] = $this->db->last_query();
                }
                return null;
            });
            if ($reason === null) {
                $this->auditData['row_count'] = count($ids);
                foreach ($ids as $pid) {
                    simpan_aktifitas($this->deletePermission, $pid, "SUKSES, hapus data user dengan ID : " . $pid, 1, $sql[$pid], 1);
                }
                $this->template->set_message(count($ids) . ' ' . lang('users_del_success') . '.', 'success');
            } else {
                $this->auditReason = $reason;
                $this->template->set_message(lang('users_del_fail') . $this->users_model->error, 'error');
            }
        }
        unset($_POST['delete']);
    }

    /** Ganti izin user dalam satu transaksi dan catat ID izin yang ditambah atau dicabut. */
    protected function save_permission($id_user = 0)
    {
        $this->auditData['action'] = 'update';
        $posted = $this->input->post('id_permissions');
        $posted = empty($posted) ? array() : $posted;
        $valid = is_array($posted);
        if ($valid) {
            foreach ($posted as $idp) $valid = $valid && $this->isId($idp);
        }
        if (!$valid) {
            $this->auditReason = 'invalid_input';
            $this->template->set_message(lang('users_permission_edit_fail'), 'error');
            return FALSE;
        }
        $new = array_values(array_unique($posted));
        $old = array();
        foreach ($this->db->get_where('user_permissions', array('id_user' => $id_user))->result_array() as $row) {
            if (isset($row['id_permission'])) $old[] = (int) $row['id_permission'];
        }

        $reason = $this->transaction(function () use ($id_user, $new) {
            if ($this->user_permissions_model->delete_where(array('id_user' => $id_user)) === false) return 'write_failed';
            if (!$new) return null;
            $rows = array_map(function ($idp) use ($id_user) { return array('id_user' => $id_user, 'id_permission' => $idp); }, $new);
            return $this->user_permissions_model->insert_batch($rows) !== false ? null : 'write_failed';
        });
        if ($reason !== null) {
            $this->auditReason = $reason;
            $this->template->set_message(lang('users_permission_edit_fail'), 'error');
            return FALSE;
        }

        $added = array_values(array_diff(array_map('intval', $new), $old));
        $removed = array_values(array_diff($old, array_map('intval', $new)));
        // Daftar dibatasi 100 oleh pencatat; jumlah penuh disimpan terpisah.
        $this->auditData += array('permission_added' => array_slice($added, 0, 100), 'permission_removed' => array_slice($removed, 0, 100),
            'added_count' => count($added), 'removed_count' => count($removed));
        history('Ubah izin user ' . (int) $id_user);
        unset($_POST['save']);
        return TRUE;
    }

    //============================================= ENDPOINT =============================================

    public function index()
    {
        $this->audited(__FUNCTION__, 'Membuka daftar user', 'runIndex');
    }

    public function create()
    {
        $this->audited(__FUNCTION__, 'Menambah user', 'runCreate');
    }

    public function edit($id = 0)
    {
        $this->audited(__FUNCTION__, 'Mengubah user', 'runEdit', array($id));
    }

    public function permission($id = 0)
    {
        $this->audited(__FUNCTION__, 'Mengatur izin user', 'runPermission', array($id));
    }

    public function update_user_permission()
    {
        $this->audited(__FUNCTION__, 'Menyalin izin ke semua user', 'runUpdateUserPermission');
    }

    public function get_titles()
    {
        $this->audited(__FUNCTION__, 'Data jabatan', 'runGetTitles');
    }

    private function runCreate()
    {
        $this->requirePermission($this->addPermission);

        if (isset($_POST['save'])) {
            if ($this->commitUser('insert', 0)) {
                history('Tambah user ' . ($this->auditData['id'] ?? ''));
                $this->completeAudit('Menambah user', 1, array('outcome' => 'success'));
                $this->template->set_message(lang('users_create_success'), 'success');
                redirect('users/setting');
            }
        }

        $this->template->set('cabang', $this->Cabang_model->find_all());
        $this->template->set('department', $this->users_model->get_list_department());
        $this->template->set('employees', $this->users_model->get_list_employees());
        $this->template->title(lang('users_new_title'));
        $this->template->page_icon('fa fa-user');
        $this->template->render('users_form');
    }

    private function runEdit($id = 0)
    {
        $this->requirePermission($this->managePermission);
        if (!$this->isId($id) || (int) $id === 0) return $this->failRedirect(lang('users_invalid_id'), 'invalid_input');
        $this->auditData['id'] = (string) (int) $id;

        $data = $this->users_model->find($id);
        if (!$data) return $this->failRedirect(lang('users_invalid_id'), 'not_found');
        if ($data->deleted == 1) return $this->failRedirect(lang('users_already_deleted'), 'already_deleted');

        if (isset($_POST['save'])) {
            if ($this->commitUser('update', (int) $id)) {
                history('Ubah user ' . (int) $id);
                $this->completeAudit('Mengubah user', 1, array('outcome' => 'success'));
                $this->template->set_message(lang('users_edit_success'), 'success');
                redirect('users/setting');
            }
            $data = $this->users_model->find($id);
        }

        $list_titles = '';
        if (!empty($data->department_id)) {
            foreach ($this->users_model->get_titles($data->department_id) as $item) {
                $selected = $item['id'] == $data->title_id ? 'selected' : '';
                $list_titles .= '<option value="' . html_escape($item['id']) . '" ' . $selected . '>' . html_escape(strtoupper($item['nm_title'])) . '</option>';
            }
        }

        $this->template->set('department', $this->users_model->get_list_department());
        $this->template->set('employees', $this->users_model->get_list_employees());
        $this->template->set('data', $data);
        $this->template->set('list_titles', $list_titles);
        $this->template->title(lang('users_edit_title'));
        $this->template->page_icon('fa fa-user');
        $this->template->render('users_form');
    }

    /**
     * Dimatikan: dulu menghapus izin semua user lalu menyalin izin user 7, tanpa pemeriksaan izin.
     * Percobaan memanggilnya tetap dicatat.
     */
    private function runUpdateUserPermission()
    {
        $this->auditReason = 'disabled';
        $this->completeAudit('Percobaan menyalin izin ke semua user ditolak', 0, array('reason' => 'disabled', 'outcome' => 'denied'));
        return show_error('Halaman tidak ditemukan.', 404);
    }

    private function runGetTitles()
    {
        $this->requirePermission(array($this->addPermission, $this->managePermission));
        $department_id = $this->input->post('department_id');
        $titles = array();
        if (is_string($department_id) && preg_match('/^[A-Za-z0-9_\-]{1,20}$/D', $department_id)) {
            $titles = $this->users_model->get_titles($department_id);
        } else {
            $this->auditReason = 'invalid_input';
        }
        $this->auditData['row_count'] = count($titles);

        $hasil = '<option value=""> - Title - </option>';
        foreach ($titles as $item) {
            $hasil .= '<option value="' . html_escape($item['id']) . '">' . html_escape(strtoupper($item['nm_title'])) . '</option>';
        }
        echo json_encode(['hasil' => $hasil]);
    }

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);

        $isDelete = isset($_POST['delete']);
        if ($isDelete) $this->deleteUsers();

        // Pagination
        $this->load->library('pagination');

        if (isset($_POST['table_search'])) {
            $search = isset($_POST['table_search']) ? $this->input->post('table_search') : '';
        } else {
            $search = isset($_GET['search']) ? $this->input->get('search') : '';
        }

        $filter = "";
        if ($search != "") {
            $filter = "?search=" . $search;
        }

        $search2 = $this->db->escape_str($search);

        $where = "users.deleted = 0 AND users.username <> 'json'
                    AND (`username` LIKE '%$search2%' ESCAPE '!'
                    OR `nm_lengkap` LIKE '%$search2%' ESCAPE '!'
                    OR `users`.`alamat` LIKE '%$search2%' ESCAPE '!'
                    OR `users`.`kota` LIKE '%$search2%' ESCAPE '!'
                    OR `users`.`hp` LIKE '%$search2%' ESCAPE '!'
                   )";

        $total = $this->users_model
            ->where($where)
            ->count_all();

        $offset = $this->input->get('per_page');

        $limit = $this->config->item('list_limit');

        $this->pager['base_url']            = current_url() . $filter;
        $this->pager['total_rows']          = $total;
        $this->pager['per_page']            = $limit;
        $this->pager['page_query_string']   = TRUE;

        $this->db->select("
            users.*, 
            emp.name as nm_karyawan, 
            dept.name as nm_dept, 
            pos.name as nm_pos,
            title.name as nm_title
        ");
        $this->db->from("users");
        $this->db->join(HRIS . ".employees emp", "emp.id = users.employee_id", "left");
        $this->db->join(HRIS . ".departments dept", "dept.id = COALESCE(emp.department_id, users.department_id)", "left");
        $this->db->join(HRIS . ".positions pos", "pos.id = emp.position_id", "left");
        $this->db->join(HRIS . ".titles title", "title.id = users.title_id", "left");
        $this->db->where("users.deleted", 0);
        $this->db->where("users.username <>", "json");
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like("users.username", $search);
            $this->db->or_like("users.nm_lengkap", $search);
            $this->db->or_like("users.email", $search);
            $this->db->or_like("emp.name", $search);
            $this->db->or_like("dept.name", $search);
            $this->db->group_end();
        }
        $this->db->order_by("users.nm_lengkap", "ASC");
        $data = $this->db->get()->result();

        if (!$isDelete) history("View users");
        $this->template->set('results', $data);
        $this->template->set('search', $search);

        $this->template->title(lang('users_manage_title'));
        $this->template->set("numb", 1);
        $this->template->render('list');
    }

    private function runPermission($id = 0)
    {
        $this->requirePermission($this->managePermission);

        if (!$this->isId($id) || (int) $id === 0 || (int) $id === 1) return $this->failRedirect(lang('users_invalid_id'), 'invalid_input');
        $this->auditData['id'] = (string) (int) $id;

        if (isset($_POST['save'])) {
            if ($this->save_permission($id)) {
                $this->template->set_message(lang('users_permission_edit_success'), 'success');
            }
        }

        //User data
        $data = $this->users_model->find($id);

        if ($data) {
            if ($data->deleted == 1) {
                return $this->failRedirect(lang('users_already_deleted'), 'already_deleted');
            }
        }
        //All Permission
        $permissions        = $this->db->select('a.*, b.title AS nama_menu, b.id')->order_by('b.order', 'asc')->join('menus b', 'a.id_permission=b.permission_id', 'left')->get_where('permissions a', array('status' => '1', 'parent_id' => '0'))->result_array();
        $permissions_detail = $this->db->select('a.*, b.title AS nama_menu, b.parent_id, b.id')->order_by('b.order', 'asc')->join('menus b', 'a.id_permission=b.permission_id', 'left')->get_where('permissions a', array('status' => '1', 'parent_id !=' => '0'))->result_array();
        $permissopn_action  = $this->db->order_by('id_permission', 'asc')->get_where('permissions', array('id_menu !=' => NULL))->result_array();
        $auth_permissions   = $this->get_auth_permission($id);


        $ArrPermissionDetail = [];
        foreach ($permissions_detail as $key => $value) {
            $ArrPermissionDetail[$value['parent_id']][] = $value;
        }

        $ArrActionPers = $this->permissions_model->actions_by_menu(array_merge($permissions, $permissions_detail), $permissopn_action);

        // echo "<pre>";
        // print_r($ArrActionPers);
        // exit;

        $this->template->set('data', $data);
        // $this->template->set('header', $header);
        // $this->template->set('permissions', $rows);
        $this->template->set('permissions', $permissions);
        $this->template->set('ArrPermissionDetail', $ArrPermissionDetail);
        $this->template->set('ArrActionPers', $ArrActionPers);
        $this->template->set('auth_permissions', $auth_permissions);

        $this->template->title(lang('users_edit_perm_title'));
        $this->template->page_icon('fa fa-shield');
        $this->template->render('user_permissions');
    }

    protected function get_auth_permission($id = 0)
    {
        $role_permissions = $this->users_model->select("permissions.*")
            ->join("user_groups", "users.id_user = user_groups.id_user")
            ->join("group_permissions", "user_groups.id_group = group_permissions.id_group")
            ->join("permissions", "group_permissions.id_permission = permissions.id_permission")
            ->where("users.id_user", $id)
            ->find_all();

        $user_permissions = $this->users_model->select("permissions.*")
            ->join("user_permissions", "users.id_user = user_permissions.id_user")
            ->join("permissions", "user_permissions.id_permission = permissions.id_permission")
            ->where("users.id_user", $id)
            ->find_all();

        $merge = array();
        if ($role_permissions) {
            foreach ($role_permissions as $key => $rp) {
                if (!isset($merge[$rp->id_permission])) {
                    $rp->is_role_permission = 1;
                    $merge[$rp->id_permission] = $rp;
                }
            }
        }

        if ($user_permissions) {
            foreach ($user_permissions as $key => $up) {
                if (!isset($merge[$up->id_permission])) {
                    $up->is_role_permission = 0;
                    $merge[$up->id_permission] = $up;
                }
            }
        }

        return $merge;
    }

    protected function save_user($type = 'insert', $id = 0)
    {
        if ($type == "insert") {

            $extra_rule = "|unique[users.username]";
            $rule_email = "|unique[users.email]";
        } else {
            $_POST['id_user'] = $id;
            $extra_rule = "|unique[users.username, users.id_user]";
            $rule_email = "|unique[users.email, users.id_user]";
        }

        $this->form_validation->set_rules('username', 'lang:users_username', 'required' . $extra_rule);
        if ($type == "insert") {
            $this->form_validation->set_rules('password', 'lang:users_password', 'required|password_kuat');
            $this->form_validation->set_rules('re-password', 'lang:users_repassword', 'required|matches[password]');
        } else {
            if (isset($_POST['password']) && $_POST['password'] !== '') {
                $extra_rule = "|unique[users.username]";
                $this->form_validation->set_rules('password', 'lang:users_password', 'required|password_kuat');
                $this->form_validation->set_rules('re-password', 'lang:users_repassword', 'required|matches[password]');
            }
        }

        $this->form_validation->set_rules('email', 'lang:users_email', 'required|valid_email' . $rule_email);
        $this->form_validation->set_rules('nm_lengkap', 'lang:users_nm_lengkap', 'required');
        $this->form_validation->set_rules('alamat', 'lang:users_alamat', 'required');
        $this->form_validation->set_rules('kota', 'lang:users_kota', 'required');
        $this->form_validation->set_rules('hp', 'lang:users_hp', 'required');
        $this->form_validation->set_rules('st_aktif', 'lang:users_st_aktif', 'required');

        if ($this->form_validation->run($this) === FALSE) {
            $this->auditReason = 'invalid_input';
            $this->template->set_message(validation_errors(), 'error');
            return FALSE;
        }

        $username   = $this->input->post('username');
        $password   = $this->input->post('password');
        $email      = $this->input->post('email');
        $nm_lengkap = $this->input->post('nm_lengkap');
        $alamat     = $this->input->post('alamat');
        $kota       = $this->input->post('kota');
        $hp         = $this->input->post('hp');
        $st_aktif   = $this->input->post('st_aktif');
        $kdcab      = $this->input->post('kdcab');
        $department_id    = $this->input->post('department_id');
        $title    = $this->input->post('title');
        $employee_id = $this->input->post('employee_id');

        /**
         * This code will benchmark your server to determine how high of a cost you can
         * afford. You want to set the highest cost that you can without slowing down
         * you server too much. 8-10 is a good baseline, and more is good if your servers
         * are fast enough. The code below aims for ≤ 50 milliseconds stretching time,
         * which is a good baseline for systems handling interactive logins.
         */
        $timeTarget = 0.05; // 50 milliseconds

        $cost = 8;
        do {
            $cost++;
            $start = microtime(true);
            password_hash("test", PASSWORD_BCRYPT, ["cost" => 12]);
            $end = microtime(true);
        } while (($end - $start) < $timeTarget);
        //End finding cost

        $options = [
            'cost' => 12
        ];

        $password = password_hash($password, PASSWORD_BCRYPT, $options);

        if ($type == 'insert') {
            $data_insert = array(
                'username' => $username,
                'password' => $password,
                'password_changed_at' => date('Y-m-d H:i:s'),
                'email'    => $email,
                'nm_lengkap' => $nm_lengkap,
                'alamat'   => $alamat,
                'kota'     => $kota,
                'hp'       => $hp,
                'ip'        => $this->input->ip_address(),
                'st_aktif' => $st_aktif,
                'kdcab'     => $kdcab,
                'department_id'    => $department_id,
                'title_id' => $title,
                'employee_id' => $employee_id
            );

            $result = $this->users_model->insert($data_insert);

            if ($result) {
                //Get Default user group
                $dt_group = $this->groups_model->find_by(array('st_default' => 1));
                if ($dt_group) {
                    $id_group = $dt_group->id_group;

                    $insert_group = array(
                        'id_user' => $result,
                        'id_group' => $id_group
                    );

                    if ($this->user_groups_model->insert($insert_group) === FALSE) {
                        $this->auditReason = 'write_failed';
                        return FALSE;
                    }
                }

                $this->auditData['id'] = (string) $result;
                return TRUE;
            } else {
                $this->auditReason = 'write_failed';
                $this->template->set_message(lang('users_create_fail') . $this->users_model->error, 'error');
                return FALSE;
            }
        } else {
            $data_insert = array(
                'username' => $username,
                'email'    => $email,
                'nm_lengkap' => $nm_lengkap,
                'alamat'   => $alamat,
                'kota'     => $kota,
                'hp'       => $hp,
                'ip'        => $this->input->ip_address(),
                'st_aktif' => $st_aktif,
                'kdcab'     => $kdcab,
                'department_id'    => $department_id,
                'title_id' => $title,
                'employee_id' => $employee_id
            );
            if (isset($_POST['password']) && $_POST['password'] !== '') {
                $akun = $this->users_model->find($id);
                if ($akun && password_verify($_POST['password'], (string) $akun->password)) {
                    $this->auditReason = 'invalid_input';
                    $this->template->set_message('Password baru harus berbeda dari password yang sedang dipakai.', 'error');
                    return FALSE;
                }
                $data_insert['password'] = $password;
                $data_insert['password_changed_at'] = date('Y-m-d H:i:s');
            }

            $result = $this->users_model->update($id, $data_insert);

            if ($result) {
                return TRUE;
            } else {
                $this->auditReason = 'write_failed';
                $this->template->set_message(lang('users_edit_fail') . $this->users_model->error, 'error');
                return FALSE;
            }
        }
    }
}
