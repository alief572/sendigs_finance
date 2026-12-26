<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Ros extends Admin_Controller
{
	use Document_activity_hook;

    //Permission
    protected $viewPermission   = 'ROS.View';
    protected $addPermission    = 'ROS.Add';
    protected $managePermission = 'ROS.Manage';
    protected $deletePermission = 'ROS.Delete';

    public function __construct()
    {
        parent::__construct();

        $this->load->model(array('Ros/ros_model', 'all/All_model'));
        date_default_timezone_set('Asia/Bangkok');
    }

    /** Audit Trail Fase 7: scope opt-in per endpoint; metadata dibatasi ke id, jumlah baris, reason dan outcome. */
    private function beginAudit($method)
    {
        if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'begin')) {
            $started = $this->module_audit_recorder->begin('ros', $method, array('data' => array()), array('id', 'row_count', 'reason', 'outcome'));
            if ($started) $this->startActivity('ros', $method);
            return $started;
        }
        return false;
    }

    private function completeAudit($message, $status, $data = array())
    {
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'complete')) {
            return $this->module_audit_recorder->complete($message, $status, array('data' => $data, 'sql' => null) + $this->activityContext($status, $data));
        }
        return false;
    }

    /** $permission: satu izin atau daftar izin (salah satu cukup). */
    private function auditRestrict($permission)
    {
        $list = is_array($permission) ? $permission : array($permission);
        $allowed = null;
        foreach ($list as $candidate) {
            if (has_permission($candidate)) {
                $allowed = $candidate;
                break;
            }
        }
        if ($allowed === null) {
            $this->completeAudit('Akses ros ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
            $this->auth->restrict($list[0]);
            return;
        }
        $this->auth->restrict($allowed);
    }

    /**
     * Endpoint halaman/JSON baca: izin (default View), render dijalankan di method render*, hasil dicatat satu kali.
     * Render yang mengembalikan array dengan 'reason' dianggap ditolak: 'invalid_input' = 400, lainnya 404
     * (halaman: show_error; AJAX: hanya status HTTP tanpa body).
     */
    private function auditedPage($method, $label, $render, $args = array(), $id = null, $options = array())
    {
        $permission = isset($options['permission']) ? $options['permission'] : $this->viewPermission;
        $this->beginAudit($method);
        $this->auditRestrict($permission);
        $obLevel = ob_get_level();
        try {
            $meta = call_user_func_array(array($this, $render), $args);
        } catch (Throwable $e) {
            while (ob_get_level() > $obLevel) ob_end_clean();
            $this->completeAudit('Membuka ' . $label . ' gagal', 0, array('reason' => ($e instanceof Error) ? 'exception' : 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
        $data = array('outcome' => 'rendered');
        if ($id !== null && is_scalar($id)) $data['id'] = (string)$id;
        if (is_array($meta) && isset($meta['row_count'])) $data['row_count'] = (int)$meta['row_count'];
        if (is_array($meta) && !empty($meta['reason'])) {
            $data['outcome'] = 'rejected';
            $data['reason'] = $meta['reason'];
            $this->completeAudit('Membuka ' . $label . ' ditolak', 0, $data);
            $code = ($meta['reason'] === 'invalid_input') ? 400 : 404;
            if (!empty($options['ajax'])) {
                $this->output->set_status_header($code);
                return;
            }
            show_error($code === 400 ? 'Permintaan tidak valid.' : 'Data tidak ditemukan.', $code);
            return;
        }
        $this->completeAudit('Membuka ' . $label, 1, $data);
    }

    private function paramKey($value)
    {
        return is_scalar($value) && (string)$value !== '' && strlen((string)$value) <= 64;
    }

    private function paramDigits($value, $max = 6)
    {
        return is_scalar($value) && ctype_digit((string)$value) && strlen((string)$value) <= $max;
    }

    private function esc($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    public function index()
    {
        $this->auditedPage(__FUNCTION__, 'halaman ROS', 'renderIndex');
    }

    public function add()
    {
        $this->auditedPage(__FUNCTION__, 'form tambah ROS', 'renderAdd', array(), null, array('permission' => $this->addPermission));
    }

    public function edit($no_ros)
    {
        $this->auditedPage(__FUNCTION__, 'form edit ROS', 'renderEdit', array($no_ros), $no_ros, array('permission' => $this->managePermission));
    }

    public function view($no_ros)
    {
        $this->auditedPage(__FUNCTION__, 'detail ROS', 'renderView', array($no_ros), $no_ros, array('permission' => $this->managePermission));
    }

    public function get_po_by_supplier()
    {
        $this->auditedPage(__FUNCTION__, 'daftar PO per supplier', 'renderGetPoBySupplier', array(), null, array('ajax' => true));
    }

    public function add_custom_pembiayaan()
    {
        $this->auditedWrite(__FUNCTION__, 'Tambah pembiayaan PIB', array($this->addPermission, $this->managePermission), 'runAddCustomPembiayaan');
    }

    public function del_custom_pib()
    {
        $this->auditedWrite(__FUNCTION__, 'Hapus pembiayaan PIB', array($this->addPermission, $this->managePermission), 'runDelCustomPib', 'raw');
    }

    public function save_ros()
    {
        $new = ($this->input->post('no_ros') === 'new');
        $this->auditedWrite(__FUNCTION__, 'Simpan ROS', $new ? $this->addPermission : $this->managePermission, 'runSaveRos');
    }

    public function del_ros()
    {
        $this->auditedWrite(__FUNCTION__, 'Hapus ROS', $this->deletePermission, 'runDelRos');
    }

    public function req_payment_ros()
    {
        $this->auditedWrite(__FUNCTION__, 'Request payment ROS', $this->managePermission, 'runReqPaymentRos');
    }

    public function data_side_ros()
    {
        $this->auditedPage(__FUNCTION__, 'daftar ROS', 'renderDataSideRos', array(), null, array('ajax' => true));
    }

    public function get_no_po_detail()
    {
        $this->auditedPage(__FUNCTION__, 'detail PO untuk ROS', 'renderGetNoPoDetail', array(), null, array('ajax' => true));
    }

    public function hitung_custom_pib()
    {
        $this->auditedPage(__FUNCTION__, 'total pembiayaan PIB', 'renderHitungCustomPib', array(), null, array('ajax' => true));
    }

    public function refresh_list_pib()
    {
        $this->auditedPage(__FUNCTION__, 'daftar pembiayaan PIB', 'renderRefreshListPib', array(), null, array('ajax' => true));
    }

    private function renderIndex()
    {
        $session  = $this->session->userdata('app_session');

        $this->template->title('ROS');
        $this->template->render('index');
    }

    private function renderAdd()
    {
        $session  = $this->session->userdata('app_session');

        $list_ros_no_po = $this->ros_model->list_po_no_ros();
        $list_custom_pib = $this->ros_model->list_custom_pib($this->auth->user_id());
        $list_supplier = $this->db->get_where('new_supplier', ['deleted_by' => null])->result_array();

        $this->template->set('list_ros_no_po', $list_ros_no_po);
        $this->template->set('list_custom_pib', $list_custom_pib);
        $this->template->set('list_supplier', $list_supplier);
        $this->template->title('Add ROS');
        $this->template->render('add');
    }

    private function renderEdit($no_ros)
    {
        $session  = $this->session->userdata('app_session');

        $list_ros_no_po = $this->ros_model->list_po_no_ros();
        $list_custom_pib = $this->ros_model->list_custom_pib($no_ros);
        $get_ros = $this->db->get_where('tr_ros', ['id' => $no_ros])->row_array();
        if (empty($get_ros)) {
            return array('reason' => 'not_found');
        }
        // $get_ros_detail = $this->db->get_where('tr_ros_detail', ['no_ros' => $no_ros])->result_array();
        $list_supplier = $this->db->get_where('new_supplier', ['deleted_by' => null])->result_array();

        $this->db->select('a.*, IF(d.code IS NULL, IF(e.code IS NULL, IF(h.code IS NULL, "Pcs", h.code), e.code), d.code) as unit_satuan');
        $this->db->from('tr_ros_detail a');
        $this->db->join('new_inventory_4 b', 'b.code_lv4 = a.id_barang', 'left');
        $this->db->join('accessories c', 'c.id = a.id_barang', 'left');
        $this->db->join('dt_trans_po f', 'f.id = a.id_po_detail AND f.tipe IS NOT NULL', 'left');
        $this->db->join('rutin_non_planning_detail g', 'g.id = f.idpr', 'left');
        $this->db->join('ms_satuan d', 'b.id_unit = d.id', 'left');
        $this->db->join('ms_satuan e', 'c.id_unit_gudang = e.id', 'left');
        $this->db->join('ms_satuan h', 'g.satuan = h.id', 'left');
        $this->db->where('a.no_ros', $no_ros);
        $this->db->group_by('a.id');
        $get_ros_detail = $this->db->get()->result_array();

        $this->template->set('list_ros_no_po', $list_ros_no_po);
        $this->template->set('list_custom_pib', $list_custom_pib);
        $this->template->set('header_ros', $get_ros);
        $this->template->set('detail_ros', $get_ros_detail);
        $this->template->set('list_supplier', $list_supplier);
        $this->template->title('Edit ROS');
        $this->template->render('add');
    }

    private function renderView($no_ros)
    {
        $session  = $this->session->userdata('app_session');

        $list_ros_no_po = $this->ros_model->list_po_no_ros();
        $list_custom_pib = $this->ros_model->list_custom_pib($no_ros);
        $get_ros = $this->db->get_where('tr_ros', ['id' => $no_ros])->row_array();
        if (empty($get_ros)) {
            return array('reason' => 'not_found');
        }
        $this->db->select('a.*, IF(d.code IS NULL, IF(e.code IS NULL, IF(h.code IS NULL, "Pcs", h.code), e.code), d.code) as unit_satuan');
        $this->db->from('tr_ros_detail a');
        $this->db->join('new_inventory_4 b', 'b.code_lv4 = a.id_barang', 'left');
        $this->db->join('accessories c', 'c.id = a.id_barang', 'left');
        $this->db->join('dt_trans_po f', 'f.id = a.id_po_detail AND f.tipe IS NOT NULL', 'left');
        $this->db->join('rutin_non_planning_detail g', 'g.id = f.idpr', 'left');
        $this->db->join('ms_satuan d', 'b.id_unit = d.id', 'left');
        $this->db->join('ms_satuan e', 'c.id_unit_gudang = e.id', 'left');
        $this->db->join('ms_satuan h', 'g.satuan = h.id', 'left');
        $this->db->where('a.no_ros', $no_ros);
        $this->db->group_by('a.id');
        $get_ros_detail = $this->db->get()->result_array();
        // print_r($this->db->error($get_ros_detail));
        // exit;

        $this->template->set('list_ros_no_po', $list_ros_no_po);
        $this->template->set('list_custom_pib', $list_custom_pib);
        $this->template->set('header_ros', $get_ros);
        $this->template->set('detail_ros', $get_ros_detail);
        $this->template->title('View ROS');
        $this->template->render('view');
    }

    private function renderDataSideRos()
    {
        $req = $_REQUEST;
        $order = (isset($req['order']) && is_array($req['order']) && isset($req['order'][0]) && is_array($req['order'][0])) ? $req['order'][0] : array();
        $col = isset($order['column']) ? $order['column'] : null;
        $dir = isset($order['dir']) ? $order['dir'] : null;
        $start = isset($req['start']) ? $req['start'] : null;
        $length = isset($req['length']) ? $req['length'] : null;
        $draw = isset($req['draw']) ? $req['draw'] : null;
        $search = (isset($req['search']) && is_array($req['search']) && isset($req['search']['value'])) ? $req['search']['value'] : null;
        // Nilai ini dipakai model untuk ORDER BY/LIMIT; hanya bentuk yang dikirim DataTables yang diterima.
        if (!$this->paramDigits($col, 2) || !in_array($dir, array('asc', 'desc'), true) || !$this->paramDigits($start, 9)
            || !$this->paramDigits($length, 4) || (int)$length < 1 || (int)$length > 1000 || !$this->paramDigits($draw, 9)
            || !is_scalar($search) || strlen((string)$search) > 200) {
            return array('reason' => 'invalid_input');
        }
        foreach (array('product', 'costcenter') as $key) {
            if (!isset($_REQUEST[$key])) $_REQUEST[$key] = '';
        }
        $count = $this->ros_model->data_side_ros();
        return array('row_count' => (int)$count);
    }

    private function renderGetNoPoDetail()
    {
        $post = $this->input->post();
        $noPo = (is_array($post) && isset($post['no_po'])) ? $post['no_po'] : '';
        $kurs = (is_array($post) && isset($post['kurs_pib'])) ? $post['kurs_pib'] : null;
        if (!is_scalar($noPo) || trim((string)$noPo) === '' || strlen((string)$noPo) > 2000 || !is_scalar($kurs) || !is_numeric($kurs)) {
            return array('reason' => 'invalid_input');
        }
        $list_no_po = explode(',', $noPo);

        $this->db->select('a.*');
        $this->db->from('tr_purchase_order a');
        $this->db->where_in('a.no_surat', $list_no_po);
        $get_id_po = $this->db->get()->row_array();
        $matauang = isset($get_id_po['matauang']) ? $get_id_po['matauang'] : '';

        $hasil = '';

        $no = 1;
        $this->db->select('a.*, IF(f.code IS NULL, IF(g.code IS NULL, IF(h.code IS NULL, "Pcs", h.code), g.code), f.code) as unit_satuan');
        $this->db->from('dt_trans_po a');
        $this->db->join('tr_purchase_order b', 'b.no_po = a.no_po');
        $this->db->join('new_inventory_4 c', 'c.code_lv4 = a.idmaterial', 'left');
        $this->db->join('accessories d', 'd.id = a.idmaterial', 'left');
        $this->db->join('rutin_non_planning_detail e', 'e.id = a.idpr', 'left');
        $this->db->join('ms_satuan f', 'f.id = c.id_unit', 'left');
        $this->db->join('ms_satuan g', 'g.id = d.id_unit_gudang', 'left');
        $this->db->join('ms_satuan h', 'h.id = e.satuan', 'left');
        $this->db->where_in('b.no_surat', $list_no_po);
        $this->db->group_by('a.id');
        $get_detail_po = $this->db->get()->result_array();
        $ttl_price_detail = 0;
        foreach ($get_detail_po as $item_po) {

            $nilai_pengurang = 0;
            $this->db->select('IF(SUM(a.qty_packing_list) IS NULL, 0, SUM(a.qty_packing_list)) as nilai_pengurang');
            $this->db->from('tr_ros_detail a');
            $this->db->where('a.id_po_detail', $item_po['id']);
            $get_nilai_ros_used = $this->db->get()->row_array();
            if (!empty($get_nilai_ros_used)) {
                $nilai_pengurang += $get_nilai_ros_used['nilai_pengurang'];
            }

            if (($item_po['qty'] - $nilai_pengurang) > 0) {
                $hasil .= '<tr>';
                $hasil .= '<td class="text-center">' . $no . '</td>';
                $hasil .= '<td class="text-center">' . $this->esc($item_po['namamaterial']) . '</td>';
                $hasil .= '<td class="text-center">' . $this->esc(ucfirst($item_po['unit_satuan'])) . '</td>';
                $hasil .= '<td class="text-center">' . $this->esc($matauang) . '</td>';
                $hasil .= '<td class="text-right">' . number_format($item_po['hargasatuan']) . '</td>';
                $hasil .= '<td class="text-right">' . number_format($item_po['hargasatuan'] * $kurs) . '</td>';
                $hasil .= '<td class="text-center">' . number_format($item_po['qty']) . '</td>';
                $hasil .= '<td class="text-center">' . number_format($nilai_pengurang) . '</td>';
                $hasil .= '<td class="text-center">' . number_format($item_po['qty'] - $nilai_pengurang) . '</td>';
                $hasil .= '<td class="text-center">
                    <input type="text" name="qty_packing_list_' . $this->esc($item_po['id']) . '" id="" class="form-control form-control-sm auto_num text-right qty_packing_list" data-id="' . $this->esc($item_po['id']) . '" data-harga_satuan="' . $this->esc($item_po['hargasatuan']) . '">
                </td>';
                $hasil .= '<td class="text-right total_price_' . $this->esc($item_po['id']) . '"></td>';
                $hasil .= '</tr>';
                $no++;

                $ttl_price_detail += 0;
            }
        }

        echo json_encode([
            'list_detail_pr' => $hasil,
            'ttl_price_detail' => $ttl_price_detail
        ]);
        return array('row_count' => $no - 1);
    }

    private function renderHitungCustomPib()
    {
        $no_ros = $this->input->post('no_ros');
        if (!$this->paramKey($no_ros)) {
            return array('reason' => 'invalid_input');
        }
        if ($no_ros == 'new') {
            $no_ros = $this->auth->user_id();
        }

        $nilai = 0;
        $get_custom_pib = $this->db->get_where('tr_ros_custom_pib', ['no_ros' => $no_ros])->result_array();
        foreach ($get_custom_pib as $item) {
            $nilai += $item['nilai_cost'];
        }

        echo json_encode(['ttl_custom_pib' => $nilai]);
        return array('row_count' => count($get_custom_pib));
    }

    private function renderRefreshListPib()
    {
        $no_ros = $this->input->post('no_ros');
        if (!$this->paramKey($no_ros)) {
            return array('reason' => 'invalid_input');
        }
        if ($no_ros == 'new') {
            $no_ros = $this->auth->user_id();
        }

        $hasil = '';

        $no = 4;
        $get_custom_pib = $this->db->get_where('tr_ros_custom_pib', ['no_ros' => $no_ros])->result_array();
        foreach ($get_custom_pib as $item) {
            $hasil .= '<tr>';
            $hasil .= '<td class="text-center">' . $no . '</td>';
            $hasil .= '<td class="text-center">' . $this->esc($item['nm_item_pembiayaan']) . '</td>';
            $hasil .= '<td class="text-center">
            <input type="text" name="cost_pib_' . $this->esc($item['id']) . '" id="" class="form-control form-control-sm auto_num text-right cost_pib_custom cost_pib_custom_' . $this->esc($item['id']) . '" data-id="' . $this->esc($item['id']) . '" value="' . $this->esc($item['nilai_cost']) . '">
            </td>';
            $hasil .= '<td class="text-center">
                <button type="button" class="btn btn-sm btn-danger del_custom_pib" data-id="' . $this->esc($item['id']) . '"><i class="fa fa-trash"></i></button>
            </td>';
            $hasil .= '</tr>';

            $no++;
        }

        echo json_encode([
            'hasil' => $hasil
        ]);
        return array('row_count' => count($get_custom_pib));
    }

    private function postData()
    {
        $post = $this->input->post();
        return is_array($post) ? $post : array();
    }

    private function field($row, $key, $default = null)
    {
        return (is_array($row) && isset($row[$key])) ? $row[$key] : $default;
    }

    /** ROS yang masih draf (sts = '0'); UI menyembunyikan ubah/hapus/ajukan untuk status lain, server kini ikut menegakkannya. */
    private function isDraft($ros)
    {
        return isset($ros['sts']) && (string)$ros['sts'] === '0';
    }

    private function writeResult($reason, $okResponse, $failResponse, $meta = array())
    {
        if ($reason !== null) {
            $meta['reason'] = $reason;
            $meta['response'] = $failResponse;
        } else {
            $meta['response'] = $okResponse;
        }
        return $meta;
    }

    private function finishWrite()
    {
        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            return 'write_failed';
        }
        if ($this->db->trans_commit() === false) {
            $this->db->trans_rollback();
            return 'commit_failed';
        }
        return null;
    }

    /**
     * Endpoint tulis: izin, transaksi diperiksa di run*, respons dikirim, lalu hasil dicatat satu kali.
     * $format 'json' = kontrak JSON endpoint (default {"status":1|0}); 'raw' = angka 1/0 saja.
     */
    private function auditedWrite($method, $label, $permission, $run, $format = 'json')
    {
        $this->beginAudit($method);
        $this->auditRestrict($permission);
        try {
            $meta = $this->$run();
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            $this->completeAudit($label . ' gagal', 0, array('reason' => ($e instanceof Error) ? 'exception' : 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
        $ok = empty($meta['reason']);
        if ($format === 'raw') {
            echo $ok ? 1 : 0;
        } else {
            echo json_encode(isset($meta['response']) ? $meta['response'] : array('status' => $ok ? 1 : 0));
        }
        $rejected = !$ok && in_array($meta['reason'], array('invalid_input', 'not_found', 'locked', 'qty_exceeds'), true);
        $data = array('outcome' => $ok ? 'committed' : ($rejected ? 'rejected' : 'failed'));
        foreach (array('id', 'row_count', 'reason') as $key) {
            if (isset($meta[$key])) $data[$key] = is_int($meta[$key]) ? $meta[$key] : (string)$meta[$key];
        }
        $this->completeAudit($label . ($ok ? ' berhasil' : ' gagal'), $ok ? 1 : 0, $data);
    }

    private function runAddCustomPembiayaan()
    {
        $post = $this->postData();
        $ok = array('status' => 1);
        $bad = array('status' => 0);
        $no_ros = $this->field($post, 'no_ros', '');
        $name = $this->field($post, 'biaya_name', '');
        $cost = $this->field($post, 'cost_biaya');
        if (!$this->paramKey($no_ros) || !is_scalar($name) || trim((string)$name) === '' || strlen((string)$name) > 255 || !is_scalar($cost) || !is_numeric($cost)) {
            return $this->writeResult('invalid_input', $ok, $bad);
        }
        if ($no_ros === 'new') {
            $owner = $this->auth->user_id();
        } else {
            $ros = $this->db->get_where('tr_ros', ['id' => $no_ros])->row_array();
            if (empty($ros)) {
                return $this->writeResult('not_found', $ok, $bad);
            }
            if (!$this->isDraft($ros)) {
                return $this->writeResult('locked', $ok, $bad);
            }
            $owner = $no_ros;
        }
        if ($this->db->trans_begin() === false) {
            return $this->writeResult('begin_failed', $ok, $bad);
        }
        $inserted = $this->db->insert('tr_ros_custom_pib', [
            'no_ros' => $owner,
            'nm_item_pembiayaan' => $name,
            'nilai_cost' => $cost,
            'created_by' => $this->auth->user_id(),
            'created_date' => date('Y-m-d H:i:s')
        ]);
        if ($inserted === false) {
            $this->db->trans_rollback();
            return $this->writeResult('write_failed', $ok, $bad);
        }
        return $this->writeResult($this->finishWrite(), $ok, $bad, array('id' => (string)$no_ros, 'row_count' => 1));
    }

    private function runDelCustomPib()
    {
        $post = $this->postData();
        $ok = array('status' => 1);
        $bad = array('status' => 0);
        $id = $this->field($post, 'id', '');
        if (!$this->paramKey($id)) {
            return $this->writeResult('invalid_input', $ok, $bad);
        }
        $row = $this->db->get_where('tr_ros_custom_pib', ['id' => $id])->row_array();
        if (empty($row)) {
            return $this->writeResult('not_found', $ok, $bad);
        }
        // Biaya milik ROS yang sudah diajukan pembayarannya tidak boleh dihapus; baris draf (kunci = ID user) bebas.
        $ros = $this->db->get_where('tr_ros', ['id' => $row['no_ros']])->row_array();
        if (!empty($ros) && !$this->isDraft($ros)) {
            return $this->writeResult('locked', $ok, $bad);
        }
        if ($this->db->trans_begin() === false) {
            return $this->writeResult('begin_failed', $ok, $bad);
        }
        if ($this->db->delete('tr_ros_custom_pib', ['id' => $id]) === false) {
            $this->db->trans_rollback();
            return $this->writeResult('write_failed', $ok, $bad);
        }
        return $this->writeResult($this->finishWrite(), $ok, $bad, array('id' => (string)$id, 'row_count' => 1));
    }

    private function storeUpload($default)
    {
        if ($this->upload->do_upload('upload_pib')) {
            $data_upload_po = $this->upload->data();
            return 'uploads/ros/' . $data_upload_po['file_name'];
        }
        return $default;
    }

    private function runSaveRos()
    {
        $post = $this->postData();
        $ok = array('status' => 1, 'msg' => '');
        $bad = array('status' => 0, 'msg' => 'Sorry, ROS not been saved !');
        $no_ros_post = $this->field($post, 'no_ros', '');
        $isNew = ($no_ros_post === 'new');
        $supplier = $this->field($post, 'supplier_name', '');
        $poRaw = $this->field($post, 'no_po');

        $numbers = array();
        foreach (array('kurs_pib' => 'kurs_pib', 'cost_bm' => 'cost_bm', 'cost_ppn' => 'cost_ppn', 'cost_pph' => 'cost_pph', 'freight_cost' => 'freight_cost_persen') as $column => $key) {
            $value = $this->field($post, $key, '');
            $numbers[$column] = is_scalar($value) ? str_replace(',', '', (string)$value) : null;
        }
        $valid = $this->paramKey($no_ros_post) && $this->paramKey($supplier);
        foreach ($numbers as $value) {
            if ($value === null || ($value !== '' && !is_numeric($value))) $valid = false;
        }
        foreach ($post as $key => $value) {
            if (strpos((string)$key, 'qty_packing_list_') === 0) {
                $qty = is_scalar($value) ? str_replace(',', '', (string)$value) : null;
                if ($qty === null || ($qty !== '' && !is_numeric($qty))) $valid = false;
            }
        }
        if ($isNew) {
            $valid = $valid && is_array($poRaw) && !empty($poRaw) && count($poRaw) <= 200;
            if ($valid) {
                foreach ($poRaw as $po) {
                    if (!$this->paramKey($po)) $valid = false;
                }
            }
        } else {
            $valid = $valid && is_scalar($poRaw) && trim((string)$poRaw) !== '' && strlen((string)$poRaw) <= 2000;
        }
        if (!$valid) {
            return $this->writeResult('invalid_input', $ok, $bad);
        }

        $get_supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $supplier])->row_array();
        if (empty($get_supplier)) {
            return $this->writeResult('invalid_input', $ok, $bad);
        }
        $ros = array();
        if (!$isNew) {
            $ros = $this->db->get_where('tr_ros', ['id' => $no_ros_post])->row_array();
            if (empty($ros)) {
                return $this->writeResult('not_found', $ok, $bad);
            }
            if (!$this->isDraft($ros)) {
                return $this->writeResult('locked', $ok, $bad);
            }
        }

        $config['upload_path'] = './uploads/ros'; //path folder
        $config['allowed_types'] = '*'; //type yang dapat diakses bisa anda sesuaikan
        $config['max_size'] = 100000000; // Maximum file size in kilobytes (2MB).
        $config['encrypt_name'] = TRUE; // Encrypt the uploaded file's name.
        $config['remove_spaces'] = FALSE; // Remove spaces from the file name.

        $this->load->library('upload', $config);
        $this->upload->initialize($config);

        if ($this->db->trans_begin() === false) {
            return $this->writeResult('begin_failed', $ok, $bad);
        }

        $details = 0;
        if ($isNew) {
            $no_ros = $this->ros_model->generate_no_ros();
            $upload_pib = $this->storeUpload('');

            $insert_ros = $this->db->insert('tr_ros', [
                'id' => $no_ros,
                'no_po' => implode(',', $poRaw),
                'id_supplier' => $supplier,
                'nm_supplier' => $get_supplier['nama'],
                'link_doc' => $upload_pib,
                'kurs_pib' => $numbers['kurs_pib'],
                'cost_bm' => $numbers['cost_bm'],
                'cost_ppn' => $numbers['cost_ppn'],
                'cost_pph' => $numbers['cost_pph'],
                'freight_cost' => $numbers['freight_cost'],
                'awb_bl_date' => $this->field($post, 'awb_bl_date'),
                'awb_bl_number' => $this->field($post, 'awb_bl_number'),
                'eta_warehouse' => $this->field($post, 'eta_warehouse'),
                'ata_pod' => $this->field($post, 'ata_pod'),
                'no_pengajuan_pib' => $this->field($post, 'no_pengajuan_pib'),
                'no_biling' => $this->field($post, 'no_billing'),
                'keterangan' => $this->field($post, 'keterangan'),
                'created_by' => $this->auth->user_id(),
                'created_date' => date('Y-m-d H:i:s')
            ]);
            if ($insert_ros === false) {
                $this->db->trans_rollback();
                return $this->writeResult('write_failed', $ok, $bad);
            }

            $this->db->select('a.*');
            $this->db->from('dt_trans_po a');
            $this->db->join('tr_purchase_order b', 'b.no_po = a.no_po', 'left');
            $this->db->where_in('b.no_surat', $poRaw);
            $get_po_detail = $this->db->get()->result_array();

            foreach ($get_po_detail as $po_detail) {
                $mata_uang = '';
                $get_po_curr = $this->db->select('matauang')->get_where('tr_purchase_order', ['no_po' => $po_detail['no_po']])->row_array();
                if (!empty($get_po_curr)) {
                    $mata_uang = $get_po_curr['matauang'];
                }

                $nilai_pengurang = 0;
                $get_nilai_pengurang = $this->db->select('IF(SUM(a.qty_packing_list) IS NULL, 0, SUM(a.qty_packing_list)) AS nilai_pengurang')->from('tr_ros_detail a')->where('a.id_po_detail', $po_detail['id'])->get()->row_array();
                if (!empty($get_nilai_pengurang)) {
                    $nilai_pengurang = $get_nilai_pengurang['nilai_pengurang'];
                }

                $qtyKey = 'qty_packing_list_' . $po_detail['id'];
                if (isset($post[$qtyKey])) {
                    $qty = str_replace(',', '', (string)$post[$qtyKey]);
                    if ($qty === '') {
                        continue;
                    }
                    if (($po_detail['qty'] - $nilai_pengurang) < $qty) {
                        $this->db->trans_rollback();
                        return $this->writeResult('qty_exceeds', $ok, array('status' => 0, 'msg' => 'Sorry, your qty packing list is greater than the remaining PO Qty !'));
                    }
                    $inserted = $this->db->insert('tr_ros_detail', [
                        'id_po_detail' => $po_detail['id'],
                        'no_ros' => $no_ros,
                        'id_barang' => $po_detail['idmaterial'],
                        'nm_barang' => $po_detail['namamaterial'],
                        'currency' => $mata_uang,
                        'price_unit' => $po_detail['hargasatuan'],
                        'qty_po' => $po_detail['qty'],
                        'qty_packing_list' => $qty,
                        'created_by' => $this->auth->user_id(),
                        'created_on' => date('Y-m-d H:i:s')
                    ]);
                    if ($inserted === false) {
                        $this->db->trans_rollback();
                        return $this->writeResult('write_failed', $ok, $bad);
                    }
                    $details++;
                }
            }

            $moved = $this->db->update('tr_ros_custom_pib', [
                'no_ros' => $no_ros
            ], [
                'no_ros' => $this->auth->user_id()
            ]);
            if ($moved === false) {
                $this->db->trans_rollback();
                return $this->writeResult('write_failed', $ok, $bad);
            }
        } else {
            $no_ros = $no_ros_post;
            $upload_pib = $this->storeUpload($this->field($ros, 'link_doc', ''));

            $updated = $this->db->update('tr_ros', [
                'no_po' => $poRaw,
                'id_supplier' => $supplier,
                'nm_supplier' => $get_supplier['nama'],
                'link_doc' => $upload_pib,
                'kurs_pib' => $numbers['kurs_pib'],
                'cost_bm' => $numbers['cost_bm'],
                'cost_ppn' => $numbers['cost_ppn'],
                'cost_pph' => $numbers['cost_pph'],
                'freight_cost' => $numbers['freight_cost'],
                'awb_bl_date' => $this->field($post, 'awb_bl_date'),
                'awb_bl_number' => $this->field($post, 'awb_bl_number'),
                'eta_warehouse' => $this->field($post, 'eta_warehouse'),
                'ata_pod' => $this->field($post, 'ata_pod'),
                'no_pengajuan_pib' => $this->field($post, 'no_pengajuan_pib'),
                'no_biling' => $this->field($post, 'no_billing'),
                'keterangan' => $this->field($post, 'keterangan')
            ], [
                'id' => $no_ros
            ]);
            if ($updated === false) {
                $this->db->trans_rollback();
                return $this->writeResult('write_failed', $ok, $bad);
            }

            $this->db->select('a.*');
            $this->db->from('dt_trans_po a');
            $this->db->join('tr_purchase_order b', 'b.no_po = a.no_po', 'left');
            $this->db->where_in('b.no_surat', explode(',', $poRaw));
            $get_po_detail = $this->db->get()->result_array();

            if ($this->db->delete('tr_ros_detail', ['no_ros' => $no_ros]) === false) {
                $this->db->trans_rollback();
                return $this->writeResult('write_failed', $ok, $bad);
            }
            foreach ($get_po_detail as $po_detail) {
                $qtyKey = 'qty_packing_list_' . $po_detail['id'];
                $qty = isset($post[$qtyKey]) ? str_replace(',', '', (string)$post[$qtyKey]) : '';
                if ($qty !== '' && $qty > 0) {
                    $mata_uang = '';
                    $get_po_curr = $this->db->select('matauang')->get_where('tr_purchase_order', ['no_po' => $po_detail['no_po']])->row_array();
                    if (!empty($get_po_curr)) {
                        $mata_uang = $get_po_curr['matauang'];
                    }

                    $inserted = $this->db->insert('tr_ros_detail', [
                        'id_po_detail' => $po_detail['id'],
                        'no_ros' => $no_ros,
                        'id_barang' => $po_detail['idmaterial'],
                        'nm_barang' => $po_detail['namamaterial'],
                        'currency' => $mata_uang,
                        'price_unit' => $po_detail['hargasatuan'],
                        'qty_po' => $po_detail['qty'],
                        'qty_packing_list' => $qty,
                        'created_by' => $this->auth->user_id(),
                        'created_on' => date('Y-m-d H:i:s')
                    ]);
                    if ($inserted === false) {
                        $this->db->trans_rollback();
                        return $this->writeResult('write_failed', $ok, $bad);
                    }
                    $details++;
                }
            }
        }

        return $this->writeResult($this->finishWrite(), $ok, $bad, array('id' => (string)$no_ros, 'row_count' => $details));
    }

    private function runDelRos()
    {
        $post = $this->postData();
        $ok = array('status' => 1);
        $bad = array('status' => 0);
        $no_ros = $this->field($post, 'no_ros', '');
        if (!$this->paramKey($no_ros)) {
            return $this->writeResult('invalid_input', $ok, $bad);
        }
        $ros = $this->db->get_where('tr_ros', ['id' => $no_ros])->row_array();
        if (empty($ros)) {
            return $this->writeResult('not_found', $ok, $bad);
        }
        if (!$this->isDraft($ros)) {
            return $this->writeResult('locked', $ok, $bad);
        }
        if ($this->db->trans_begin() === false) {
            return $this->writeResult('begin_failed', $ok, $bad);
        }
        if ($this->db->delete('tr_ros', ['id' => $no_ros]) === false
            || $this->db->delete('tr_ros_detail', ['no_ros' => $no_ros]) === false
            || $this->db->delete('tr_ros_custom_pib', ['no_ros' => $no_ros]) === false) {
            $this->db->trans_rollback();
            return $this->writeResult('write_failed', $ok, $bad);
        }
        return $this->writeResult($this->finishWrite(), $ok, $bad, array('id' => (string)$no_ros, 'row_count' => 1));
    }

    private function runReqPaymentRos()
    {
        $post = $this->postData();
        $ok = array('status' => 1);
        $bad = array('status' => 0);
        $no_ros = $this->field($post, 'no_ros', '');
        if (!$this->paramKey($no_ros)) {
            return $this->writeResult('invalid_input', $ok, $bad);
        }
        $get_ros = $this->db->get_where('tr_ros', ['id' => $no_ros])->row_array();
        if (empty($get_ros)) {
            return $this->writeResult('not_found', $ok, $bad);
        }
        // Sekali saja: ROS yang sudah diajukan (sts != 0) tidak boleh membuat pengeluaran kedua.
        if (!$this->isDraft($get_ros)) {
            return $this->writeResult('locked', $ok, $bad);
        }
        $get_nm_lengkap = $this->db->get_where('users', ['id_user' => $this->auth->user_id()])->row_array();
        if (empty($get_nm_lengkap)) {
            return $this->writeResult('not_found', $ok, $bad);
        }
        $get_ros_custom_pib = $this->db->select('SUM(nilai_cost) as ttl_custom_pib')->get_where('tr_ros_custom_pib', ['no_ros' => $no_ros])->row_array();

        $nilai_request = ($get_ros['cost_bm'] + $get_ros['cost_ppn'] + $get_ros['cost_pph'] + $this->field($get_ros_custom_pib, 'ttl_custom_pib', 0));

        if ($this->db->trans_begin() === false) {
            return $this->writeResult('begin_failed', $ok, $bad);
        }

        $no_doc = $this->All_model->GetAutoGenerate('format_expense');

        $insert_exp = $this->db->insert('tr_expense', [
            'no_doc' => $no_ros,
            'tgl_doc' => date('Y-m-d'),
            'departement' => '6',
            'nama' => $get_nm_lengkap['nm_lengkap'],
            'approval' => $get_nm_lengkap['nm_lengkap'],
            'status' => 1,
            'created_by' => $get_nm_lengkap['nm_lengkap'],
            'created_on' => date('Y-m-d H:i:s'),
            'approved_by' => $get_nm_lengkap['nm_lengkap'],
            'approved_on' => date('Y-m-d H:i:s'),
            'jumlah' => $nilai_request,
            'informasi' => 'Pembayaran PIB : ' . $get_ros['no_pengajuan_pib'] . '',
            'accnumber' => $get_ros['no_biling'],
            'exp_pib' => 1
        ]);
        if (!$insert_exp) {
            $this->db->trans_rollback();
            return $this->writeResult('write_failed', $ok, $bad);
        }

        $arrData = array();

        $arrData[] = [
            'tanggal' => date('Y-m-d'),
            'no_doc' => $no_ros,
            'deskripsi' => 'BM',
            'qty' => 1,
            'harga' => $get_ros['cost_bm'],
            'total_harga' => $get_ros['cost_bm'],
            'keterangan' => 'Cost BM : ' . $get_ros['no_po'],
            'status' => 0,
            'expense' => $get_ros['cost_bm'],
            'created_by' => $get_nm_lengkap['nm_lengkap'],
            'created_on' => date('Y-m-d H:i:s')
        ];

        $arrData[] = [
            'tanggal' => date('Y-m-d'),
            'no_doc' => $no_ros,
            'deskripsi' => 'PPN',
            'qty' => 1,
            'harga' => $get_ros['cost_ppn'],
            'total_harga' => $get_ros['cost_ppn'],
            'keterangan' => 'Cost PPN : ' . $get_ros['no_po'],
            'status' => 0,
            'expense' => $get_ros['cost_ppn'],
            'created_by' => $get_nm_lengkap['nm_lengkap'],
            'created_on' => date('Y-m-d H:i:s')
        ];

        $arrData[] = [
            'tanggal' => date('Y-m-d'),
            'no_doc' => $no_ros,
            'deskripsi' => 'PPH',
            'qty' => 1,
            'harga' => $get_ros['cost_pph'],
            'total_harga' => $get_ros['cost_pph'],
            'keterangan' => 'Cost BM : ' . $get_ros['no_po'],
            'status' => 0,
            'expense' => $get_ros['cost_pph'],
            'created_by' => $get_nm_lengkap['nm_lengkap'],
            'created_on' => date('Y-m-d H:i:s')
        ];

        $list_ros_custom_pib = $this->db->get_where('tr_ros_custom_pib', ['no_ros' => $no_ros])->result_array();
        foreach ($list_ros_custom_pib as $item) {
            $arrData[] = [
                'tanggal' => date('Y-m-d'),
                'no_doc' => $no_ros,
                'deskripsi' => $item['nm_item_pembiayaan'],
                'qty' => 1,
                'harga' => $item['nilai_cost'],
                'total_harga' => $item['nilai_cost'],
                'keterangan' => 'Cost ' . $item['nm_item_pembiayaan'] . ' : ' . $get_ros['no_po'],
                'status' => 0,
                'expense' => $item['nilai_cost'],
                'created_by' => $get_nm_lengkap['nm_lengkap'],
                'created_on' => date('Y-m-d H:i:s')
            ];
        }

        $insert_exp_detail = $this->db->insert_batch('tr_expense_detail', $arrData);
        if (!$insert_exp_detail) {
            $this->db->trans_rollback();
            return $this->writeResult('write_failed', $ok, $bad);
        }

        $update_ros_sts = $this->db->update('tr_ros', ['sts' => 1], ['id' => $no_ros]);
        if (!$update_ros_sts) {
            $this->db->trans_rollback();
            return $this->writeResult('write_failed', $ok, $bad);
        }

        return $this->writeResult($this->finishWrite(), $ok, $bad, array('id' => (string)$no_ros, 'row_count' => count($arrData)));
    }

    private function renderGetPoBySupplier()
    {
        $kode_supplier = $this->input->post('supplier');
        if (!$this->paramKey($kode_supplier)) {
            return array('reason' => 'invalid_input');
        }

        $this->db->select('a.no_surat, a.no_po');
        $this->db->from('tr_purchase_order a');
        $this->db->join('tr_ros b', 'b.no_po = a.no_surat', 'left');
        // $this->db->where('b.no_po', null);
        $this->db->where('a.id_suplier', $kode_supplier);
        $this->db->where('a.alur_versi !=', 2);
        $list_po = $this->db->get()->result_array();

        $hasil = '';
        $listed = 0;
        foreach ($list_po as $item) {

            $nilai_sisa = 0;
            $get_po_detail = $this->db->get_where('dt_trans_po', ['no_po' => $item['no_po']])->result_array();
            foreach ($get_po_detail as $item2) {
                $nilai_sisa += $item2['qty'];

                $get_used_ros_detail = $this->db->get_where('tr_ros_detail', ['id_po_detail' => $item2['id']])->result_array();
                if (!empty($get_used_ros_detail)) {
                    foreach ($get_used_ros_detail as $item3) {
                        $nilai_sisa -= $item3['qty_packing_list'];
                    }
                }
            }

            if ($nilai_sisa > 0) {
                $hasil .= '<tr>';
                $hasil .= '<td class="text-center">' . $this->esc($item['no_surat']) . '</td>';
                $hasil .= '<td class="text-center"><input type="checkbox" name="no_po[]" class="no_po" value="' . $this->esc($item['no_surat']) . '"></td>';
                $hasil .= '</tr>';
                $listed++;
            }
        }

        echo $hasil;
        return array('row_count' => $listed);
    }
}
