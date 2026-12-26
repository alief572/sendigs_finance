<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Price_sup_barang_stok extends Admin_Controller
{
    use Document_activity_hook;

    // Permission
    protected $viewPermission   = 'Price_Supplier_Barang_Stok.View';
    protected $addPermission    = 'Price_Supplier_Barang_Stok.Add';
    protected $managePermission = 'Price_Supplier_Barang_Stok.Manage';
    protected $deletePermission = 'Price_Supplier_Barang_Stok.Delete';

    public function __construct()
    {
        parent::__construct();

        $this->load->model(array(
            'Price_sup_barang_stok/Price_sup_barang_stok_model',
            'All/All_model'
        ));
        $this->template->title('Price From Supplier >> Barang Stok');
        $this->template->page_icon('fa fa-building-o');

        date_default_timezone_set('Asia/Bangkok');

        $this->id_user  = $this->auth->user_id();
        $this->datetime = date('Y-m-d H:i:s');
    }

    //============================================= AUDIT TRAIL =============================================

    private $auditReason = null;
    private $auditData = array();
    private $allowedExtensions = array('jpg', 'jpeg', 'png', 'pdf', 'xls', 'xlsx', 'doc', 'docx');

    private function completeAudit($message, $status, $data = array())
    {
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null)
                + $this->activityContext($status, $data + $this->auditData));
        }
    }

    /** Satu event per request; gagal bila ada alasan tercatat atau exception. */
    private function audited($method, $label, $run, $args = array())
    {
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            if ($this->module_audit_recorder->begin('price_sup_barang_stok', $method, array(), array('no_doc', 'id', 'action', 'row_count', 'file_count', 'reason', 'outcome'))) {
                $this->startActivity('price_sup_barang_stok', $method, $args);
            }
        }
        ob_start();
        try {
            call_user_func_array(array($this, $run), $args);
        } catch (Throwable $e) {
            ob_end_clean();
            $this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
        echo ob_get_clean();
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
        $this->completeAudit('Akses price supplier barang stok ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permissions[0]);
    }

    /** View detail, lampiran, dan riwayat juga dipakai halaman approval Price Reference. */
    private function requireReadPermission()
    {
        $this->requirePermission(array($this->viewPermission, 'Price_Ref_Barang_Stok.View'));
    }

    /** redirect() menghentikan proses, jadi event dicatat lebih dulu. */
    private function failRedirect($message, $reason)
    {
        $this->auditReason = $reason;
        $this->completeAudit('Permintaan price supplier barang stok ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
        $this->template->set_message($message, 'error');
        redirect('price_sup_barang_stok');
    }

    private function rejectJson($message, $reason)
    {
        $this->auditReason = $reason;
        echo json_encode(array('status' => 0, 'pesan' => $message));
    }

    private function isId($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[0-9]{1,10}$/D', (string) $value) === 1;
    }

    private function isDocNo($value)
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9._\-]{1,50}$/D', $value) === 1;
    }

    /** Angka form berformat ribuan; null bila bukan angka atau negatif. */
    private function amount($value)
    {
        if ($value === null || $value === '') return 0.0;
        if (!is_scalar($value)) return null;
        $value = str_replace(',', '', (string) $value);
        return (is_numeric($value) && $value >= 0) ? (float) $value : null;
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

    private function lockHeader($no_doc)
    {
        return $this->db->query('SELECT status FROM tr_price_sup_barang_stok_header WHERE no_doc = ? FOR UPDATE', array($no_doc))->row();
    }

    //============================================= FILE =============================================

    /** Daftar file terunggah yang lolos validasi; null bila ada yang ditolak. */
    private function collectUploads()
    {
        if (!isset($_FILES['evidence_files']['name'])) return array();
        $files = $_FILES['evidence_files'];
        if (!is_array($files['name'])) return null;
        $uploads = array();
        foreach ($files['name'] as $i => $name) {
            if ($name === '' || $name === null) continue;
            $ext = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
            if ((int) ($files['error'][$i] ?? 0) !== 0 || empty($files['tmp_name'][$i]) || !in_array($ext, $this->allowedExtensions, true)) {
                return null;
            }
            $uploads[] = array('name' => (string) $name, 'tmp' => $files['tmp_name'][$i], 'ext' => $ext, 'size' => (int) ($files['size'][$i] ?? 0));
        }
        return $uploads;
    }

    protected function moveUpload($tmp, $target)
    {
        $dir = dirname($target);
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        return move_uploaded_file($tmp, $target);
    }

    protected function removeFile($path)
    {
        if (!empty($path) && file_exists($path)) @unlink($path);
    }

    //============================================= ENDPOINT =============================================

    public function index()
    {
        $this->audited(__FUNCTION__, 'Membuka price supplier barang stok', 'runIndex');
    }

    public function get_data()
    {
        $this->audited(__FUNCTION__, 'Data price supplier barang stok', 'runGetData');
    }

    public function add($id_category = null)
    {
        $this->audited(__FUNCTION__, 'Membuka form pengajuan price supplier', 'runAdd', array($id_category));
    }

    public function edit($no_doc = null)
    {
        $this->audited(__FUNCTION__, 'Membuka form edit price supplier', 'runEdit', array($no_doc));
    }

    public function view($no_doc = null)
    {
        $this->audited(__FUNCTION__, 'Membuka detail price supplier', 'runView', array($no_doc));
    }

    public function save_data()
    {
        $this->audited(__FUNCTION__, 'Menyimpan pengajuan price supplier', 'runSaveData');
    }

    public function delete_data()
    {
        $this->audited(__FUNCTION__, 'Menghapus pengajuan price supplier', 'runDeleteData');
    }

    public function history()
    {
        $this->audited(__FUNCTION__, 'Membuka riwayat harga supplier', 'runHistory');
    }

    public function get_history_data()
    {
        $this->audited(__FUNCTION__, 'Data riwayat harga supplier', 'runGetHistoryData');
    }

    public function get_evidence_modal($no_doc = null)
    {
        $this->audited(__FUNCTION__, 'Membuka lampiran price supplier', 'runEvidenceModal', array($no_doc));
    }

    private function runIndex()
    {
        $this->requirePermission($this->viewPermission);
        history("View index price from supplier barang stok");

        $categories = $this->Price_sup_barang_stok_model->get_categories();

        $this->template->set(['categories' => $categories]);
        $this->template->title('Price From Supplier >> Barang Stok');
        $this->template->render('index');
    }

    private function runGetData()
    {
        $this->requirePermission($this->viewPermission);
        $data = $this->Price_sup_barang_stok_model->get_data_dokumen();
        $this->auditData['row_count'] = count($data['data']);
        echo json_encode($data);
    }

    private function runAdd($id_category = null)
    {
        $this->requirePermission($this->addPermission);

        if (empty($id_category)) return $this->failRedirect("Silakan pilih kategori terlebih dahulu.", 'invalid_input');
        if (!$this->isId($id_category)) return $this->failRedirect("Kategori tidak ditemukan.", 'invalid_input');
        $this->auditData['id'] = (string) (int) $id_category;

        $category = $this->Price_sup_barang_stok_model->get_category_by_id($id_category);
        if (!$category) return $this->failRedirect("Kategori tidak ditemukan.", 'not_found');

        $no_doc = $this->All_model->GetAutoGenerate('format_price_sup_stok');
        if (empty($no_doc)) {
            $no_doc = 'PRC-STK-' . date('Ymd') . '-' . sprintf('%04d', rand(1, 9999));
        }

        $data = [
            'type'             => 'add',
            'no_doc'           => $no_doc,
            'id_category'      => $id_category,
            'category'         => $category,
            'tanggal_doc'      => date('Y-m-d'),
            'kurs'             => $this->Price_sup_barang_stok_model->get_latest_kurs(),
            'note'             => '',
            'header'           => null,
            'items'            => $this->Price_sup_barang_stok_model->get_items_by_category($id_category),
            'existing_details' => [],
            'existing_files'   => []
        ];

        $this->template->set($data);
        $this->template->title('Form Input Pengajuan Price Supplier >> ' . strtoupper($category->nm_category));
        $this->template->render('add');
    }

    private function runEdit($no_doc = null)
    {
        $this->requirePermission($this->managePermission);

        if (!$this->isDocNo($no_doc)) return $this->failRedirect("Dokumen pengajuan tidak ditemukan.", 'invalid_input');
        $this->auditData['no_doc'] = $no_doc;
        $header = $this->Price_sup_barang_stok_model->get_header($no_doc);
        if (!$header) return $this->failRedirect("Dokumen pengajuan tidak ditemukan.", 'not_found');

        $id_category = $header->id_category;
        $category = $this->Price_sup_barang_stok_model->get_category_by_id($id_category);

        $existing_details = [];
        foreach ($this->Price_sup_barang_stok_model->get_details($no_doc) as $d) {
            $existing_details[$d->id_barang] = $d;
        }

        $data = [
            'type'             => 'edit',
            'no_doc'           => $header->no_doc,
            'id_category'      => $id_category,
            'category'         => $category,
            'tanggal_doc'      => $header->tanggal_doc,
            'kurs'             => $header->kurs,
            'note'             => $header->note,
            'header'           => $header,
            'items'            => $this->Price_sup_barang_stok_model->get_items_by_category($id_category),
            'existing_details' => $existing_details,
            'existing_files'   => $this->Price_sup_barang_stok_model->get_files($no_doc)
        ];

        $this->template->set($data);
        $this->template->title('Edit Pengajuan Price Supplier >> ' . (!empty($category) ? strtoupper($category->nm_category) : 'Barang Stok'));
        $this->template->render('add');
    }

    private function runView($no_doc = null)
    {
        $this->requireReadPermission();
        if (!$this->isDocNo($no_doc)) return $this->rejectJson('Dokumen tidak ditemukan.', 'invalid_input');
        $this->auditData['no_doc'] = $no_doc;
        $header = $this->Price_sup_barang_stok_model->get_header($no_doc);
        if (!$header) $this->auditReason = 'not_found';

        $this->load->view('view', [
            'header'  => $header,
            'details' => $this->Price_sup_barang_stok_model->get_details($no_doc),
            'files'   => $this->Price_sup_barang_stok_model->get_files($no_doc)
        ]);
    }

    private function runSaveData()
    {
        $post = $this->input->post();
        $post = is_array($post) ? $post : array();

        // Izin ditentukan lebih dulu: hanya 'edit' yang memakai Manage.
        $type = $post['type'] ?? 'add';
        $this->requirePermission($type === 'edit' ? $this->managePermission : $this->addPermission);
        if ($type !== 'add' && $type !== 'edit') return $this->rejectJson('Data tidak valid.', 'invalid_input');
        $this->auditData['action'] = $type === 'edit' ? 'update' : 'insert';

        $no_doc = $post['no_doc'] ?? null;
        if (!$this->isDocNo($no_doc)) return $this->rejectJson('Nomor dokumen tidak valid!', 'invalid_input');
        $this->auditData['no_doc'] = $no_doc;

        $id_category = $post['id_category'] ?? null;
        if (!$this->isId($id_category) || (int) $id_category === 0
            || !$this->Price_sup_barang_stok_model->get_category_by_id((int) $id_category)) {
            return $this->rejectJson('Kategori dokumen tidak valid!', 'invalid_input');
        }
        $id_category = (int) $id_category;

        $tanggal = $post['tanggal_doc'] ?? '';
        $note = $post['note'] ?? '';
        if (!is_string($tanggal) || !is_string($note) || ($tanggal !== '' && strtotime($tanggal) === false)) {
            return $this->rejectJson('Data tidak valid.', 'invalid_input');
        }
        $tanggal_doc = $tanggal !== '' ? date('Y-m-d', strtotime($tanggal)) : date('Y-m-d');
        $kurs = 1; // Default Kurs 1

        $items = $post['items'] ?? [];
        if (!is_array($items) || empty($items)) {
            return $this->rejectJson('Belum ada data barang yang diinput harga baru!', 'invalid_input');
        }

        $allowed = array();
        foreach ($this->Price_sup_barang_stok_model->get_items_by_category($id_category) as $barang) {
            $allowed[(int) $barang->id] = true;
        }

        // Hanya baris dengan harga baru yang diajukan.
        $valid_items = [];
        foreach ($items as $item) {
            if (!is_array($item)) return $this->rejectJson('Data barang tidak valid.', 'invalid_input');
            $amounts = array();
            foreach (array('price_ref_before', 'price_ref_high_before', 'price_ref_usd_before', 'price_ref_high_usd_before', 'price_ref_new', 'price_ref_high_new') as $field) {
                $amounts[$field] = $this->amount($item[$field] ?? null);
                if ($amounts[$field] === null) return $this->rejectJson('Harga harus berupa angka tidak negatif.', 'invalid_input');
            }
            if ($amounts['price_ref_new'] <= 0 && $amounts['price_ref_high_new'] <= 0) continue;

            $id_barang = $item['id_barang'] ?? null;
            $expired = $item['expired'] ?? '1';
            $item_note = $item['note'] ?? '';
            if (!$this->isId($id_barang) || !isset($allowed[(int) $id_barang])
                || !in_array(is_scalar($expired) ? (string) $expired : '', array('1', '3', '6', '12'), true) || !is_string($item_note)) {
                return $this->rejectJson('Data barang tidak valid.', 'invalid_input');
            }
            $valid_items[(int) $id_barang] = [
                'no_doc'      => $no_doc,
                'id_category' => $id_category,
                'id_barang'   => (int) $id_barang,
            ] + $amounts + [
                'price_ref_new_usd'      => $amounts['price_ref_new'],
                'price_ref_high_new_usd' => $amounts['price_ref_high_new'],
                'expired'                => (int) $expired,
                'note'                   => $item_note,
                'status'                 => '0'
            ];
        }
        $valid_items = array_values($valid_items);

        if (empty($valid_items)) {
            return $this->rejectJson('Silakan masukkan minimal 1 harga baru barang yang diajukan!', 'invalid_input');
        }
        $this->auditData['row_count'] = count($valid_items);

        $uploads = $this->collectUploads();
        if ($uploads === null) {
            return $this->rejectJson('File ditolak. Format yang diizinkan: JPG, PNG, PDF, XLS/XLSX, DOC/DOCX.', 'invalid_file');
        }
        $this->auditData['file_count'] = count($uploads);

        // Tambah baru tidak boleh menumpang dokumen yang sudah ada.
        $existing = $this->Price_sup_barang_stok_model->get_header($no_doc);
        if ($type === 'add' && $existing) {
            return $this->rejectJson('Nomor dokumen sudah dipakai. Muat ulang form lalu ajukan lagi.', 'duplicate');
        }
        if ($type === 'edit' && !$existing) return $this->rejectJson('Dokumen pengajuan tidak ditemukan.', 'not_found');
        if ($type === 'edit' && (int) $existing->id_category !== $id_category) {
            return $this->rejectJson('Kategori dokumen tidak valid!', 'invalid_input');
        }

        $moved = array();
        $old_files = array();
        try {
            $reason = $this->transaction(function () use ($type, $no_doc, $id_category, $tanggal_doc, $kurs, $note, $valid_items, $uploads, &$moved, &$old_files) {
                $header = [
                    'id_category' => $id_category,
                    'tanggal_doc' => $tanggal_doc,
                    'kurs'        => $kurs,
                    'note'        => $note,
                    'status'      => '0' // Waiting Approval
                ];
                if ($type === 'edit') {
                    if (!$this->lockHeader($no_doc)) return 'not_found';
                    $header += [
                        'updated_by'      => $this->id_user,
                        'updated_date'    => $this->datetime,
                        'approved_by'     => null,
                        'approved_date'   => null,
                        'rejected_by'     => null,
                        'rejected_date'   => null,
                        'rejected_reason' => null
                    ];
                    if (!$this->db->where('no_doc', $no_doc)->update('tr_price_sup_barang_stok_header', $header)) return 'write_failed';
                    if (!$this->db->where('no_doc', $no_doc)->delete('tr_price_sup_barang_stok_detail')) return 'write_failed';
                } else {
                    $header += ['no_doc' => $no_doc, 'created_by' => $this->id_user, 'created_date' => $this->datetime];
                    if (!$this->db->insert('tr_price_sup_barang_stok_header', $header)) return 'write_failed';
                }

                if (!$this->db->insert_batch('tr_price_sup_barang_stok_detail', $valid_items)) return 'write_failed';

                // Edit dengan file baru mengganti seluruh file lama.
                if ($uploads && $type === 'edit') {
                    $old_files = $this->db->get_where('tr_price_sup_barang_stok_files', ['no_doc' => $no_doc])->result();
                    if (!$this->db->where('no_doc', $no_doc)->delete('tr_price_sup_barang_stok_files')) return 'write_failed';
                }

                $safe_doc = preg_replace('/[^A-Za-z0-9_\-]/', '_', $no_doc);
                foreach ($uploads as $i => $file) {
                    $target = 'assets/files/evidence_price_sup/evd_' . $safe_doc . '_' . date('YmdHis') . '_' . $i . '_' . bin2hex(random_bytes(4)) . '.' . $file['ext'];
                    if (!$this->moveUpload($file['tmp'], $target)) return 'upload_failed';
                    $moved[] = $target;
                    $written = $this->db->insert('tr_price_sup_barang_stok_files', [
                        'no_doc'       => $no_doc,
                        'file_name'    => $file['name'],
                        'file_path'    => $target,
                        'file_type'    => $file['ext'],
                        'file_size'    => $file['size'],
                        'created_by'   => $this->id_user,
                        'created_date' => $this->datetime
                    ]);
                    if (!$written) return 'write_failed';
                }
                return null;
            });
        } catch (Throwable $e) {
            foreach ($moved as $path) $this->removeFile($path);
            throw $e;
        }

        if ($reason !== null) {
            foreach ($moved as $path) $this->removeFile($path);
            return $this->rejectJson('Gagal menyimpan data pengajuan!', $reason);
        }

        foreach ($old_files as $old) $this->removeFile($old->file_path);
        history("Pengajuan Price Supplier Barang Stok: " . $no_doc);
        echo json_encode([
            'status' => 1,
            'pesan'  => 'Pengajuan harga supplier berhasil disimpan (No. ' . $no_doc . '). Menunggu persetujuan (Waiting Approval).',
            'no_doc' => $no_doc
        ]);
    }

    private function runDeleteData()
    {
        $this->requirePermission($this->deletePermission);
        $this->auditData['action'] = 'delete';
        $no_doc = $this->input->post('no_doc');
        if (!$this->isDocNo($no_doc)) return $this->rejectJson('Data tidak valid.', 'invalid_input');
        $this->auditData['no_doc'] = $no_doc;

        $header = $this->Price_sup_barang_stok_model->get_header($no_doc);
        if (!$header) return $this->rejectJson('Dokumen pengajuan tidak ditemukan.', 'not_found');
        if ($header->status == '1') {
            return $this->rejectJson('Data yang sudah disetujui (Approved) tidak dapat dihapus!', 'already_approved');
        }

        $files = $this->Price_sup_barang_stok_model->get_files($no_doc);
        $reason = $this->transaction(function () use ($no_doc) {
            // Status dibaca ulang dengan kunci baris supaya tidak berbalapan dengan approval.
            $locked = $this->lockHeader($no_doc);
            if (!$locked) return 'not_found';
            if ($locked->status == '1') return 'already_approved';
            foreach (array('tr_price_sup_barang_stok_files', 'tr_price_sup_barang_stok_detail', 'tr_price_sup_barang_stok_header') as $table) {
                if (!$this->db->where('no_doc', $no_doc)->delete($table)) return 'write_failed';
            }
            return null;
        });

        if ($reason !== null) return $this->rejectJson('Gagal menghapus data!', $reason);

        foreach ($files as $f) $this->removeFile($f->file_path);
        history("Hapus pengajuan price supplier: " . $no_doc);
        echo json_encode(['status' => 1, 'pesan' => 'Dokumen pengajuan berhasil dihapus.']);
    }

    private function runHistory()
    {
        $this->requireReadPermission();
        $categories = $this->Price_sup_barang_stok_model->get_categories();
        $this->db->where('deleted_date IS NULL');
        $this->db->order_by('stock_name', 'ASC');
        $items = $this->db->get('accessories')->result();

        $this->load->view('history', ['categories' => $categories, 'items' => $items]);
    }

    private function runGetHistoryData()
    {
        $this->requireReadPermission();
        $id_barang   = $this->input->post('id_barang');
        $id_category = $this->input->post('id_category');
        foreach (array($id_barang, $id_category) as $value) {
            if ($value !== null && $value !== '' && !$this->isId($value)) {
                $this->auditReason = 'invalid_input';
                echo json_encode(array());
                return;
            }
        }
        $history = $this->Price_sup_barang_stok_model->get_price_history($id_barang, $id_category);
        $this->auditData['row_count'] = count($history);
        echo json_encode($history);
    }

    private function runEvidenceModal($no_doc = null)
    {
        $this->requireReadPermission();
        if (!$this->isDocNo($no_doc)) return $this->rejectJson('Dokumen tidak ditemukan.', 'invalid_input');
        $this->auditData['no_doc'] = $no_doc;
        $files = $this->Price_sup_barang_stok_model->get_files($no_doc);
        $this->auditData['file_count'] = count($files);
        $this->load->view('modal_evidence', ['no_doc' => $no_doc, 'files' => $files]);
    }
}
