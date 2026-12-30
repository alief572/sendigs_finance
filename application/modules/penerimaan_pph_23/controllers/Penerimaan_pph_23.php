<?php
defined('BASEPATH') or exit('No direct script access allowed');
require_once dirname(__DIR__, 2).'/monitoring_piutang/libraries/Piutang_aging.php';
require_once dirname(__DIR__) . '/libraries/Pph_bukti_potong.php';
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

/**
 * Menu Bukti Potong PPh (pengganti Penerimaan PPH 23; link dan permission lama dipakai ulang).
 * Mencatat bukti potong dan menutup baris; tidak membuat jurnal.
 */
class Penerimaan_pph_23 extends Admin_Controller
{
    use Document_activity_hook;

    protected $viewPermission = 'Penerimaan_PPH_23.View';
    protected $managePermission = 'Penerimaan_PPH_23.Manage';
    protected $addPermission = 'Penerimaan_PPH_23.Add';

    const UPLOAD_DIR = './uploads/pph_bukti_potong/';
    const SURAT_DIR = './uploads/pph_pengembalian/';
    const MAX_FILE_BUPOT = 10;
    const BERKAS_MIME = array('pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png');

    private function beginAudit($method, array $args = array())
    {
        if (isset($this->load) && method_exists($this->load,'library')) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder,'begin')) {
            $started = $this->module_audit_recorder->begin('penerimaan_pph_23',$method,array('data'=>array()),
                array('id','id_detail_penerimaan','row_count','reason','outcome'));
            // Activity Log: foto data sebelum aksi. $args = parameter URL endpoint.
            if ($started) $this->startActivity('penerimaan_pph_23', $method, $args);
            return $started;
        }
        return false;
    }

    private function completeAudit($message,$status,$data=array())
    {
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder,'complete')) {
            return $this->module_audit_recorder->complete($message,$status,array('data'=>$data,'sql'=>null) + $this->activityContext($status, $data));
        }
        return false;
    }

    private function auditRestrict($permission)
    {
        if (!has_permission($permission)) $this->completeAudit('Akses penerimaan_pph_23 ditolak',0,array('reason'=>'permission_denied','outcome'=>'denied'));
        $this->auth->restrict($permission);
    }

    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('Penerimaan_pph_23/Penerimaan_pph_23_model'));
    }

    public function index()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $installed = $this->Penerimaan_pph_23_model->installed();
            $rows = $installed ? $this->Penerimaan_pph_23_model->get_rows(date('Y-m-d')) : array();
            $history = $installed ? $this->Penerimaan_pph_23_model->get_history() : array();
            $this->template->set(array(
                'installed' => $installed,
                'refund_installed' => $installed && $this->Penerimaan_pph_23_model->refund_installed(),
                'rows' => $rows,
                'history' => $history,
                'can_add' => has_permission($this->addPermission),
                'can_manage' => has_permission($this->managePermission),
            ));
            $this->template->title('Bukti Potong PPh');
            $this->template->render('index');
            $this->completeAudit('Membuka Bukti Potong PPh', 1, array('row_count' => count($rows), 'outcome' => 'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Membuka Bukti Potong PPh gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    public function save_bukti()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->addPermission);
        $files = array();
        try {
            $row = $this->posted_row();
            if (!$row['bisa_bukti']) throw new InvalidArgumentException('Baris ini tidak menunggu bukti potong.');
            $data = Pph_bukti_potong::validate_bukti(array(
                'no_bukti_potong' => $this->input->post('no_bukti_potong'), 'tanggal' => $this->input->post('tanggal'),
                'npwp' => $this->input->post('npwp'), 'nilai' => $this->input->post('nilai'),
            ), $row['nilai']);
            // Aturan nomor bukti potong per customer diperiksa di model, di dalam transaksi (bersama status baris).
            $kept = $this->kept_draft_files($row);
            $this->upload_bukti_files($files, count($kept));
            $all = array_merge($kept, $files);
            if (!$all) throw new InvalidArgumentException('File bukti potong wajib PDF/JPG/PNG, maksimal 10 MB.');
            $data['file'] = $all[0];
            if (count($all) > 1) $data['file_lain'] = json_encode(array_slice($all, 1));
            $number = $this->Penerimaan_pph_23_model->save_bukti($row, $data, $this->auth->user_id());
            $this->discard_draft_files($row, $kept);
            $this->completeAudit('Menyimpan bukti potong', 1, array('id_detail_penerimaan' => $row['id'], 'id' => $number, 'outcome' => 'committed'));
            echo json_encode(array('status' => 1, 'msg' => 'Bukti potong tersimpan: ' . $number));
        } catch (Throwable $e) {
            foreach ($files as $name) $this->remove_file(self::UPLOAD_DIR, $name);
            $this->fail('Menyimpan bukti potong gagal', $e);
        }
    }

    /** Simpan sementara isian Input Bukti Potong; tidak ada isian wajib dan tidak mengubah status baris. */
    public function save_draft()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->addPermission);
        $files = array();
        try {
            $row = $this->posted_row();
            if (!$row['bisa_bukti']) throw new InvalidArgumentException('Baris ini tidak menunggu bukti potong.');
            $data = Pph_bukti_potong::validate_draft(array(
                'no_bukti_potong' => $this->input->post('no_bukti_potong'), 'tanggal' => $this->input->post('tanggal'),
                'npwp' => $this->input->post('npwp'), 'nilai' => $this->input->post('nilai'),
            ));
            $kept = $this->kept_draft_files($row);
            $this->upload_bukti_files($files, count($kept));
            $data['files'] = array_merge($kept, $files);
            $this->Penerimaan_pph_23_model->save_draft($row, $data, $this->auth->user_id());
            $this->discard_draft_files($row, $kept);
            $this->completeAudit('Menyimpan draft bukti potong', 1, array('id_detail_penerimaan' => $row['id'], 'outcome' => 'committed'));
            echo json_encode(array('status' => 1, 'msg' => 'Draft tersimpan.'));
        } catch (Throwable $e) {
            foreach ($files as $name) $this->remove_file(self::UPLOAD_DIR, $name);
            $this->fail('Menyimpan draft bukti potong gagal', $e);
        }
    }

    /** File draft yang dipertahankan user (keep_files[]); hanya nama yang memang milik draft baris ini yang diterima. */
    private function kept_draft_files(array $row)
    {
        $keep = $this->input->post('keep_files');
        if ($keep === null || $keep === '') return array();
        if (!is_array($keep)) throw new InvalidArgumentException('Daftar file draft tidak valid.');
        $own = !empty($row['draft']['files']) ? $row['draft']['files'] : array();
        $out = array();
        foreach ($own as $name) {
            if (in_array($name, $keep, true)) $out[] = $name;
        }
        if (count(array_unique($keep)) !== count($out)) throw new InvalidArgumentException('File draft tidak ditemukan, muat ulang halaman.');
        return $out;
    }

    /** File draft yang dibuang user dihapus dari disk, hanya setelah data tersimpan. */
    private function discard_draft_files(array $row, array $kept)
    {
        $own = !empty($row['draft']['files']) ? $row['draft']['files'] : array();
        foreach (array_diff($own, $kept) as $name) $this->remove_file(self::UPLOAD_DIR, $name);
    }

    public function close_pph()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->managePermission);
        try {
            $row = $this->posted_row();
            if (!$row['bisa_close']) throw new InvalidArgumentException('Baris ini tidak bisa di-Close.');
            $alasan = Pph_bukti_potong::validate_alasan($this->input->post('alasan'));
            $this->Penerimaan_pph_23_model->close_row($row['id'], $alasan, $this->auth->user_id());
            $this->completeAudit('Menutup PPh tanpa bukti potong', 1, array('id_detail_penerimaan' => $row['id'], 'outcome' => 'committed'));
            echo json_encode(array('status' => 1, 'msg' => 'Data di-Close.'));
        } catch (Throwable $e) {
            $this->fail('Close PPh gagal', $e);
        }
    }

    /** Process to Request Payment: pengembalian PPh ke client. Jurnal baru terbentuk saat Payment. */
    public function process_refund()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->addPermission);
        $file = null;
        try {
            if (!$this->Penerimaan_pph_23_model->refund_installed()) throw new InvalidArgumentException('Migrasi 003_pengembalian belum dijalankan.');
            $row = $this->posted_row();
            if (!$row['bisa_refund']) throw new InvalidArgumentException('Baris ini tidak bisa diajukan pengembalian.');
            $data = Pph_bukti_potong::validate_refund(array(
                'tanggal' => $this->input->post('tanggal'), 'bank' => $this->input->post('bank'), 'no_rekening' => $this->input->post('no_rekening'),
                'nama_rekening' => $this->input->post('nama_rekening'), 'keterangan' => $this->input->post('keterangan'),
            ), $row['nilai']);
            $data += $this->Penerimaan_pph_23_model->owner_company($row) + array('coa_pph' => Pph_bukti_potong::COA_PPH[$row['jenis']]);
            $file = $this->upload_file('surat', self::SURAT_DIR, 'Surat permintaan client');
            $number = $this->Penerimaan_pph_23_model->save_refund($row, $data + array('surat' => $file), $this->auth->user_id());
            $this->completeAudit('Mengajukan pengembalian PPh', 1, array('id_detail_penerimaan' => $row['id'], 'id' => $number, 'outcome' => 'committed'));
            echo json_encode(array('status' => 1, 'msg' => 'Dokumen pengembalian ' . $number . ' masuk Request Payment.'));
        } catch (Throwable $e) {
            if ($file !== null) $this->remove_file(self::SURAT_DIR, $file);
            $this->fail('Mengajukan pengembalian PPh gagal', $e);
        }
    }

    /** Satu file berisi keempat tab. Browser mengirim id baris hasil filter; nominal dan status dibaca ulang dari database. */
    public function export_excel()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $post = array();
            foreach (array('dipotong', 'tidak', 'diterima', 'history', 'filter', 'status') as $key) {
                $post[$key] = $this->input->post($key);
                if (!is_string($post[$key])) throw new InvalidArgumentException('Data export tidak lengkap. Muat ulang halaman lalu coba lagi.');
            }
            $rows = $this->Penerimaan_pph_23_model->get_rows(date('Y-m-d'));
            $tabs = array(
                'dipotong' => array_filter($rows, function ($r) { return $r['tab'] === 'dipotong'; }),
                'tidak' => array_filter($rows, function ($r) { return $r['tab'] === 'tidak'; }),
                'diterima' => array_filter($rows, function ($r) { return !empty($r['bupot']); }),
                'history' => $this->Penerimaan_pph_23_model->get_history(),
            );
            $count = 0;
            foreach ($tabs as $tab => $list) {
                $ids = array_flip(explode(',', $post[$tab]));
                $tabs[$tab] = array_values(array_filter($list, function ($r) use ($ids) { return isset($ids[(string) $r['id']]); }));
                $count += count($tabs[$tab]);
            }
            require_once APPPATH . 'libraries/Xlsx_export.php';
            $spec = Xlsx_export::bukti_potong_spec($tabs, mb_substr($post['filter'], 0, 300), mb_substr($post['status'], 0, 50), date('Y-m-d'));
        } catch (InvalidArgumentException $e) {
            $this->completeAudit('Export Bukti Potong PPh ditolak', 0, array('reason' => 'invalid_input', 'outcome' => 'rejected'));
            show_error($e->getMessage(), 400);
            return;
        } catch (Throwable $e) {
            $this->completeAudit('Export Bukti Potong PPh gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
        // Dicatat sebelum unduhan: download() langsung mengirim file lalu exit.
        $this->completeAudit('Export Bukti Potong PPh (Excel)', 1, array('row_count' => $count, 'outcome' => 'exported'));
        Xlsx_export::download($spec, $spec['filename']);
    }

    /** Print record bukti potong; file lampiran ikut tercetak (PPH-R-10). */
    public function cetak($id = null)
    {
        $this->beginAudit(__FUNCTION__, array($id));
        $this->auditRestrict($this->viewPermission);
        $rows = (is_scalar($id) && preg_match('/^[1-9]\d*$/', (string) $id)) ? $this->Penerimaan_pph_23_model->get_rows(date('Y-m-d'), $id) : array();
        if (!$rows || !$rows[0]['bupot']) {
            $this->completeAudit('Cetak bukti potong ditolak', 0, array('reason' => 'not_found', 'outcome' => 'rejected'));
            show_error('Bukti potong tidak ditemukan.', 404);
            return;
        }
        $this->completeAudit('Mencetak bukti potong', 1, array('id_detail_penerimaan' => (int) $id, 'outcome' => 'rendered'));
        $this->load->view('cetak', array('row' => $rows[0], 'dicetak_oleh' => $this->auth->user_name()));
    }

    /**
     * Membuka berkas upload (bukti potong, surat pengembalian, bukti setor lama). Foldernya diblokir di .htaccess root:
     * berkas hanya sampai ke browser lewat sini. Nama file diambil dari database berdasarkan id, tidak dari URL.
     * Di URL, "/" pada id (bukti setor lama, mis. 00001/PNR-PPH-23/II/26) ditulis "~" karena router menolak "/" dan "|".
     */
    public function berkas($jenis = '', $id = '', $urut = '0')
    {
        $this->beginAudit(__FUNCTION__);
        $this->authorizeBerkas($jenis);
        $found = null;
        if (is_string($jenis) && is_string($id) && preg_match('/^[A-Za-z0-9_.\-~]{1,100}$/', $id) && preg_match('/^\d{1,2}$/', (string) $urut)) {
            try {
                $found = $this->Penerimaan_pph_23_model->berkas($jenis, str_replace('~', '/', $id), (int) $urut);
            } catch (Throwable $e) {
                $this->completeAudit('Membuka berkas PPh gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
                throw $e;
            }
        }
        $name = $found ? basename($found['name']) : '';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $file = $found ? FCPATH . $found['dir'] . $name : '';
        if ($found === null || $name === '' || $name !== $found['name'] || !isset(self::BERKAS_MIME[$ext]) || !is_file($file)) {
            $this->completeAudit('Membuka berkas PPh ditolak', 0, array('reason' => 'not_found', 'outcome' => 'rejected'));
            show_404();
            return;
        }
        $this->completeAudit('Membuka berkas PPh', 1, array('outcome' => 'rendered'));
        $this->output->set_content_type(self::BERKAS_MIME[$ext])
            ->set_header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9_.\-]/', '_', $name) . '"')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_header('Cache-Control: private, no-store')
            ->set_output(file_get_contents($file));
    }

    /**
     * Surat pengembalian juga dibuka dari halaman Request Payment, approval, dan record (Request_payment_model::build_print_url),
     * jadi izin View ketiganya ikut diterima untuk jenis itu. Jenis lain hanya untuk izin View modul ini.
     */
    private function authorizeBerkas($jenis)
    {
        $allowed = array($this->viewPermission);
        if ($jenis === 'surat') $allowed = array_merge($allowed, array('Request_Payment.View', 'Approval_Request_Payment.View', 'Record_Request_Payment.View'));
        foreach ($allowed as $permission) {
            if (has_permission($permission)) {
                $this->auth->restrict($permission);
                return;
            }
        }
        $this->auditRestrict($this->viewPermission);
    }

    /** Baris dibaca ulang di server: nominal dan status dari browser tidak dipercaya. */
    private function posted_row()
    {
        $id = $this->input->post('id');
        if (!is_scalar($id) || !preg_match('/^[1-9]\d*$/', (string) $id)) throw new InvalidArgumentException('ID penerimaan tidak valid.');
        $rows = $this->Penerimaan_pph_23_model->get_rows(date('Y-m-d'), $id);
        if (!$rows) throw new InvalidArgumentException('Data penerimaan tidak ditemukan.');
        return $rows[0];
    }

    private function fail($message, Throwable $e)
    {
        $invalid = $e instanceof InvalidArgumentException;
        $this->completeAudit($message, 0, array('reason' => $invalid ? 'invalid_input' : 'write_failed', 'outcome' => $invalid ? 'rejected' : 'failed'));
        echo json_encode(array('status' => 0, 'msg' => ($invalid || $e instanceof RuntimeException) ? $e->getMessage() : 'Gagal menyimpan data.'));
    }

    /**
     * Unggah semua file bukti potong (input file[]). $saved diisi satu per satu supaya pemanggil bisa
     * menghapus yang sudah terunggah bila file berikutnya atau penyimpanan data gagal.
     */
    private function upload_bukti_files(array &$saved, $kept = 0)
    {
        $in = isset($_FILES['file']) ? $_FILES['file'] : array('name' => '');
        $names = (array) $in['name'];
        // Tidak ada file baru dipilih: tidak diunggah; pemanggil memutuskan apakah file wajib.
        if (!array_filter($names, 'strlen')) {
            if ($kept > 1 && !$this->Penerimaan_pph_23_model->multi_file_installed()) {
                throw new InvalidArgumentException('Migrasi 005_bukti_potong_file_lain belum dijalankan; sementara hanya bisa satu file.');
            }
            return;
        }
        if (count($names) + $kept > self::MAX_FILE_BUPOT) throw new InvalidArgumentException('Maksimal ' . self::MAX_FILE_BUPOT . ' file bukti potong.');
        if (count($names) + $kept > 1 && !$this->Penerimaan_pph_23_model->multi_file_installed()) {
            throw new InvalidArgumentException('Migrasi 005_bukti_potong_file_lain belum dijalankan; sementara hanya bisa satu file.');
        }
        foreach (array_keys($names) as $i) {
            $one = array();
            foreach ($in as $key => $values) {
                $values = (array) $values;
                $one[$key] = $values[$i];
            }
            $_FILES['bupot_file'] = $one;
            $saved[] = $this->upload_file('bupot_file', self::UPLOAD_DIR, 'File bukti potong');
        }
        unset($_FILES['bupot_file']);
    }

    private function upload_file($field, $dir, $label, $types = 'pdf|jpg|jpeg|png')
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Folder upload tidak bisa dibuat.');
        }
        $this->load->library('upload');
        $this->upload->initialize(array('upload_path' => $dir, 'allowed_types' => $types, 'max_size' => 10240, 'encrypt_name' => true));
        if (!$this->upload->do_upload($field)) throw new InvalidArgumentException($label . ' wajib ' . ($types === 'pdf' ? 'PDF' : 'PDF/JPG/PNG') . ', maksimal 10 MB.');
        $data = $this->upload->data();
        return $data['file_name'];
    }

    private function remove_file($dir, $name)
    {
        $path = $dir . basename($name);
        if (is_file($path)) @unlink($path);
    }
}
