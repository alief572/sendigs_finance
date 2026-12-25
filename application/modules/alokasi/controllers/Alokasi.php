<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Receipt_activity_hook.php';

class Alokasi extends Admin_Controller
{
    use Receipt_activity_hook;

    protected $viewPermission = 'Alokasi.View';
    protected $managePermission = 'Alokasi.Manage';
    protected $addPermission = 'Alokasi.Add';
    protected $deletePermission = 'Alokasi.Delete';

    public function __construct()
    {
        parent::__construct();

        $this->load->model(array('Alokasi/Alokasi_model'));
    }

    /** Audit Trail Fase 6: scope opt-in per endpoint; metadata dibatasi ke id, jumlah, reason dan outcome. */
    private function beginAudit($method)
    {
        if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'begin')) {
            $started = $this->module_audit_recorder->begin('alokasi', $method, array('data' => array()),
                array('id', 'id_header', 'row_count', 'selected_count', 'split_count', 'affected_count', 'deleted_header', 'reason', 'outcome'));
            $this->activity = null;
            if ($started) { $this->startActivity('alokasi', $method); }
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

    private function auditRestrict($permission)
    {
        if (!has_permission($permission)) $this->completeAudit('Akses alokasi ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        $this->auth->restrict($permission);
    }

    public function index()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $this->db->select('a.*, b.nama_bank');
            $this->db->from('ms_bank a');
            $this->db->join('list_bank b', 'b.id = a.bank');
            $this->db->where('a.deleted', '0');
            $get_bank = $this->db->get()->result_array();

            $data['data_bank'] = $get_bank;
            $data['is_admin'] = $this->auth->is_admin();
            $this->template->title('Alokasi');
            $this->template->render('index', $data);
            $this->completeAudit('Membuka alokasi index', 1, array('outcome' => 'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Membuka alokasi gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    public function upload_rekening_koran()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->addPermission);
        try {
            $this->processUploadRekeningKoran();
        } catch (Throwable $e) {
            $this->completeAudit('Upload rekening koran gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function processUploadRekeningKoran()
    {
        $post = $this->input->post();
        $this->load->helper('file');

        if (empty($_FILES['upload_csv'])) {
            $this->completeAudit('Upload rekening koran tanpa file', 0, array('reason' => 'no_file', 'outcome' => 'rejected'));
            return;
        }

        if (!empty($_FILES['upload_csv'])) {
            $config['upload_path']   = './uploads/rekening_koran';
            $config['allowed_types'] = '*';
            $config['remove_spaces'] = TRUE;
            $config['encrypt_name'] = TRUE;

            $this->load->library('upload', $config);
            $this->upload->initialize($config);
            if ($this->upload->do_upload('upload_csv')) {
                $fileData = $this->upload->data();
                $filePath = $fileData['full_path'];

                require_once dirname(__DIR__) . '/libraries/Rekening_koran_parser.php';
                $csvData = Rekening_koran_parser::read_file($filePath);

                $id_header = $this->Alokasi_model->generate_id();

                $parsed = Rekening_koran_parser::parse($csvData, $post, $id_header, $this->auth->user_id());
                $account_no = $parsed['account_no'];
                $periode_from = $parsed['periode_from'];
                $periode_to = $parsed['periode_to'];
                $saldo_awal = $parsed['saldo_awal'];
                $total_debit = $parsed['total_debit'];
                $total_kredit = $parsed['total_kredit'];
                $total_akhir = $parsed['total_akhir'];
                $arr_detail = $parsed['arr_detail'];

                // Preview: tampilkan hasil baca file di modal tanpa menyimpan apa pun.
                if (!empty($post['preview'])) {
                    @unlink($filePath);
                    $errors = Rekening_koran_parser::validate($arr_detail);
                    echo json_encode([
                        'status' => 1,
                        'rows' => array_map(function ($r) {
                            return ['tanggal' => $r['tanggal_transaksi'], 'keterangan' => $r['keterangan'], 'reference_no' => $r['reference_no'],
                                'debit' => $r['nominal_debit'], 'kredit' => $r['nominal_kredit'], 'saldo' => $r['saldo']];
                        }, $arr_detail),
                        'errors' => (object)$errors,
                        'periode_from' => $periode_from,
                        'periode_to' => $periode_to,
                        'account_no' => $account_no,
                    ]);
                    $this->completeAudit('Preview upload rekening koran', 1, array('row_count' => count($arr_detail), 'outcome' => 'preview'));
                    return;
                }

                // Proses: simpan hanya bila semua baris valid; baris langsung Open (approved) tanpa langkah review.
                $errors = Rekening_koran_parser::validate($arr_detail);
                if (empty($arr_detail) || $errors) {
                    @unlink($filePath);
                    echo json_encode(['status' => 0, 'msg' => empty($arr_detail) ? 'Tidak ada baris transaksi pada file.' : 'Ada baris yang tidak valid; tidak ada yang disimpan.']);
                    $this->completeAudit('Upload rekening koran ditolak', 0, array('reason' => empty($arr_detail) ? 'empty_file' : 'invalid_rows', 'outcome' => 'rejected'));
                    return;
                }
                foreach ($arr_detail as $k => $d) {
                    $arr_detail[$k]['status_approval'] = 'approved';
                }

                $arr_header = [
                    'id' => $id_header,
                    'tipe_bank' => $post['bank'],
                    'jenis_bank' => $post['jenis_bank'],
                    'account_no' => $account_no,
                    'tanggal_transaksi_from' => $periode_from,
                    'tanggal_transaksi_to' => $periode_to,
                    'saldo_awal' => $saldo_awal,
                    'total_debit' => $total_debit,
                    'total_credit' => $total_kredit,
                    'saldo_akhir' => $total_akhir,
                    'status_alokasi' => 1,
                    'created_by' => $this->auth->user_id(),
                    'created_date' => date('Y-m-d H:i:s')
                ];

                if ($this->db->trans_begin() === false) {
                    echo json_encode(['status' => 0, 'msg' => 'Upload rekening koran error !', 'id_header' => $id_header]);
                    $this->completeAudit('Upload rekening koran gagal', 0, array('id_header' => $id_header, 'reason' => 'begin_failed', 'outcome' => 'failed'));
                    return;
                }

                $insert_header = $this->db->insert('tr_alokasi', $arr_header);
                if (!$insert_header) {
                    $this->db->trans_rollback();
                    $this->completeAudit('Upload rekening koran gagal', 0, array('id_header' => $id_header, 'reason' => 'write_failed', 'outcome' => 'failed'));

                    print_r($this->db->error($insert_header));
                    exit;
                }

                foreach ($arr_detail as $detail) {
                    $insert_det = $this->db->insert('tr_alokasi_detail', $detail);
                    if (!$insert_det) {
                        $this->db->trans_rollback();
                        $this->completeAudit('Upload rekening koran gagal', 0, array('id_header' => $id_header, 'reason' => 'write_failed', 'outcome' => 'failed'));
                        print_r($this->db->error($insert_det));
                        exit;
                    }
                    $detail_id = $this->db->insert_id();

                    $log_desc = 'Upload rekening koran: ' . $detail['keterangan'] . 
                                ' (Debit: Rp. ' . number_format($detail['nominal_debit'], 2) . 
                                ', Kredit: Rp. ' . number_format($detail['nominal_kredit'], 2) . ')';
                    $log_data = [
                        'id_alokasi_detail' => $detail_id,
                        'action' => 'UPLOAD_REKENING',
                        'deskripsi_log' => $log_desc,
                        'created_by' => $this->auth->user_id(),
                        'created_date' => date('Y-m-d H:i:s')
                    ];
                    $insert_log = $this->db->insert('log_alokasi_history', $log_data);
                    if (!$insert_log) {
                        $this->db->trans_rollback();
                        $this->completeAudit('Upload rekening koran gagal', 0, array('id_header' => $id_header, 'reason' => 'write_failed', 'outcome' => 'failed'));
                        print_r($this->db->error($insert_log));
                        exit;
                    }
                }

                $reason = null;
                if ($this->db->trans_status() === false) {
                    $this->db->trans_rollback();
                    $reason = 'transaction_failed';
                } elseif ($this->db->trans_commit() === false) {
                    // Sukses hanya bila commit benar-benar berhasil.
                    $this->db->trans_rollback();
                    $reason = 'commit_failed';
                }

                if ($reason !== null) {
                    $valid = 0;
                    $msg = 'Upload rekening koran error !';
                } else {
                    $valid = 1;
                    $msg = 'Upload rekening koran berhasil !';
                }

                echo json_encode([
                    'status' => $valid,
                    'msg' => $msg,
                    'id_header' => $id_header
                ]);
                if ($reason !== null) {
                    $this->completeAudit('Upload rekening koran gagal', 0, array('id_header' => $id_header, 'row_count' => count($arr_detail), 'reason' => $reason, 'outcome' => 'failed'));
                } else {
                    $this->completeAudit('Upload rekening koran berhasil', 1, array('id_header' => $id_header, 'row_count' => count($arr_detail), 'outcome' => 'committed'));
                }
            } else {
                $this->completeAudit('Upload rekening koran gagal', 0, array('reason' => 'upload_failed', 'outcome' => 'failed'));
                print_r($this->upload->display_errors());
                exit;
            }
        }
    }

    /** Insert 1 baris alokasi manual; hanya admin (dicek di server, bukan hanya disembunyikan di view). */
    public function save_manual_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->addPermission);
        try {
            $this->processSaveManualAlokasi();
        } catch (Throwable $e) {
            $this->completeAudit('Alokasi manual gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function processSaveManualAlokasi()
    {
        if (!$this->auth->is_admin()) {
            echo json_encode(['status' => 0, 'msg' => 'Hanya admin yang dapat menambah alokasi manual.']);
            $this->completeAudit('Alokasi manual ditolak', 0, array('reason' => 'admin_only', 'outcome' => 'denied'));
            return;
        }

        $post = $this->input->post();
        $bank = $this->db->get_where('ms_bank', ['id' => $post['bank'] ?? '', 'deleted' => '0'])->row_array();
        if (empty($bank)) {
            echo json_encode(['status' => 0, 'msg' => 'Bank tidak ditemukan.']);
            $this->completeAudit('Alokasi manual ditolak', 0, array('reason' => 'bank_not_found', 'outcome' => 'rejected'));
            return;
        }

        require_once dirname(__DIR__) . '/libraries/Rekening_koran_parser.php';
        $id_header = $this->Alokasi_model->generate_id();
        list($row, $errors) = Rekening_koran_parser::manual_row($post, $bank, $id_header, $this->auth->user_id());
        if ($errors) {
            echo json_encode(['status' => 0, 'msg' => implode('; ', $errors)]);
            $this->completeAudit('Alokasi manual ditolak', 0, array('reason' => 'invalid_input', 'outcome' => 'rejected'));
            return;
        }

        $user = $this->auth->user_id();
        $now = date('Y-m-d H:i:s');
        if ($this->db->trans_begin() === false) {
            echo json_encode(['status' => 0, 'msg' => 'Gagal menyimpan alokasi manual.']);
            $this->completeAudit('Alokasi manual gagal', 0, array('id_header' => $id_header, 'reason' => 'begin_failed', 'outcome' => 'failed'));
            return;
        }
        $ok = $this->db->insert('tr_alokasi', [
            'id' => $id_header,
            'tipe_bank' => $bank['id'],
            'jenis_bank' => $bank['bank'],
            'account_no' => $bank['rekening'] ?? '',
            'tanggal_transaksi_from' => $row['tanggal_transaksi'],
            'tanggal_transaksi_to' => $row['tanggal_transaksi'],
            'saldo_awal' => $row['saldo'],
            'total_debit' => $row['nominal_debit'],
            'total_credit' => $row['nominal_kredit'],
            'saldo_akhir' => $row['saldo'],
            'status_alokasi' => 1,
            'created_by' => $user,
            'created_date' => $now
        ]);
        $ok = $ok && $this->db->insert('tr_alokasi_detail', $row);
        $detail_id = $this->db->insert_id();
        $ok = $ok && $this->db->insert('log_alokasi_history', [
            'id_alokasi_detail' => $detail_id,
            'action' => 'MANUAL_INSERT',
            'deskripsi_log' => 'Alokasi manual oleh admin: ' . $row['keterangan'] . ' (Debit: Rp. ' . number_format((float)$row['nominal_debit'], 2)
                . ', Kredit: Rp. ' . number_format((float)$row['nominal_kredit'], 2) . ')',
            'created_by' => $user,
            'created_date' => $now
        ]);

        if (!$ok || $this->db->trans_status() === false) {
            $this->db->trans_rollback();
            echo json_encode(['status' => 0, 'msg' => 'Gagal menyimpan alokasi manual.']);
            $this->completeAudit('Alokasi manual gagal', 0, array('id_header' => $id_header, 'reason' => 'write_failed', 'outcome' => 'failed'));
            return;
        }
        if ($this->db->trans_commit() === false) {
            $this->db->trans_rollback();
            echo json_encode(['status' => 0, 'msg' => 'Gagal menyimpan alokasi manual.']);
            $this->completeAudit('Alokasi manual gagal', 0, array('id_header' => $id_header, 'reason' => 'commit_failed', 'outcome' => 'failed'));
            return;
        }
        echo json_encode(['status' => 1, 'msg' => 'Alokasi manual berhasil ditambahkan.', 'id_header' => $id_header]);
        $this->completeAudit('Alokasi manual berhasil', 1, array('id_header' => $id_header, 'row_count' => 1, 'outcome' => 'committed'));
    }

    public function get_bank_sesuai_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $count = $this->printBankSesuaiAlokasi();
            $this->completeAudit('Memuat transaksi terakhir bank alokasi', 1, array('row_count' => $count, 'outcome' => 'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Memuat transaksi terakhir bank alokasi gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function printBankSesuaiAlokasi()
    {
        $bank = $this->input->post('bank');

        // Nilai bank di-bind (sebelumnya digabung ke string SQL).
        $query = '
            SELECT
                sub.*
            FROM
                (
                    SELECT
                        aa.*
                    FROM tr_alokasi_detail aa
                    WHERE
                        aa.tipe_bank = ?
                    ORDER BY aa.id DESC
                    LIMIT 3
                ) AS sub
            ORDER BY sub.id ASC
        ';

        $sql = $this->db->query($query, array($bank))->result_array();

        $hasil = '';

        foreach ($sql as $item) {
            $hasil .= '<tr>';

            $tanggal_transaksi = date('d F Y', strtotime($item['tanggal_transaksi']));
            if ($item['tanggal_transaksi'] == '0000-00-00') {
                $tanggal_transaksi = 'PEND';
            }

            $hasil .= '<td class="text-center">' . $tanggal_transaksi . '</td>';
            $hasil .= '<td class="text-center">' . $item['reference_no'] . '</td>';
            $hasil .= '<td class="text-left">' . $item['keterangan'] . '</td>';
            $hasil .= '<td class="text-right">Rp. ' . number_format($item['nominal_kredit'], 2) . '</td>';
            $hasil .= '<td class="text-right">Rp. ' . number_format($item['nominal_debit'], 2) . '</td>';
            $hasil .= '<td class="text-right">Rp. ' . number_format($item['saldo'], 2) . '</td>';

            $hasil .= '</tr>';
        }

        echo $hasil;
        return count($sql);
    }

    public function get_alokasi_detail()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $this->printAlokasiDetail();
        } catch (Throwable $e) {
            $this->completeAudit('Memuat detail alokasi gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function printAlokasiDetail()
    {
        $post = $this->input->post();

        $id = $post['id'] ?? '';
        if (!is_scalar($id) || trim((string)$id) === '') {
            echo json_encode(['status' => 0, 'msg' => 'ID tidak valid', 'id' => '', 'data' => []]);
            $this->completeAudit('Memuat detail alokasi ditolak', 0, array('reason' => 'invalid_id', 'outcome' => 'rejected'));
            return;
        }

        $this->db->select('a.*');
        $this->db->from('tr_alokasi_detail a');
        $this->db->where('a.id', $id);
        $this->db->order_by('a.id', 'asc');
        $get_data = $this->db->get()->result_array();

        $hasil = [];

        foreach ($get_data as $item) {

            $selected1 = '';
            $selected2 = '';
            $selected3 = '';
            $selected4 = '';
            $selected5 = '';
            $selected6 = '';
            $selected7 = '';

            if ($item['sts'] == '1') {
                $selected1 = 'selected';
            }
            if ($item['sts'] == '2') {
                $selected2 = 'selected';
            }
            if ($item['sts'] == '3') {
                $selected3 = 'selected';
            }
            if ($item['sts'] == '4') {
                $selected4 = 'selected';
            }
            if ($item['sts'] == '5') {
                $selected5 = 'selected';
            }
            if ($item['sts'] == '6') {
                $selected6 = 'selected';
            }
            if ($item['sts'] == '7') {
                $selected7 = 'selected';
            }

            $disabled = '';
            if ($selected1 !== '' || $selected2 !== '' || $selected3 !== '' || $selected4 !== '' || $selected5 !== '' || $selected6 !== '' || $selected7 !== '') {
                $disabled = 'readonly';
            }

            $action = '<select class="form-control form-control-sm" name="action_' . $item['id'] . '" ' . $disabled . '>';
            if ($selected1 !== '') {
                $action .= '<option value="1" ' . $selected1 . '>Penerimaan Piutang</option>';
            } else if ($selected2 !== '') {
                $action .= '<option value="2" ' . $selected2 . '>Unlocated Penerimaan</option>';
            } else if ($selected3 !== '') {
                $action .= '<option value="3" ' . $selected3 . '>Pengembalian Kasbon</option>';
            } else if ($selected4 !== '') {
                $action .= '<option value="4" ' . $selected4 . '>Mutasi</option>';
            } else if ($selected5 !== '') {
                $action .= '<option value="5" ' . $selected5 . '>Transaksi Bank</option>';
            } else if ($selected6) {
                $action .= '<option value="6" ' . $selected6 . '>Pembayaran</option>';
            } else if ($selected7) {
                $action .= '<option value="7" ' . $selected7 . '>Alokasi Kalibrasi</option>';
            } else {
                $action .= '<option value="">- Select Option -</option>';
                $action .= '<option value="1" ' . $selected1 . '>Penerimaan Piutang</option>';
                $action .= '<option value="2" ' . $selected2 . '>Unlocated Penerimaan</option>';
                $action .= '<option value="3" ' . $selected3 . '>Pengembalian Kasbon</option>';
                $action .= '<option value="4" ' . $selected4 . '>Mutasi</option>';
                $action .= '<option value="5" ' . $selected5 . '>Transaksi Bank</option>';
                $action .= '<option value="6" ' . $selected6 . '>Pembayaran</option>';
                $action .= '<option value="7" ' . $selected7 . '>Alokasi Kalibrasi</option>';
            }

            $action .= '</select>';

            $hasil[] = [
                'tanggal_transaksi' => date('d F Y', strtotime($item['tanggal_transaksi'])),
                'reference_no' => $item['reference_no'],
                'description' => $item['keterangan'],
                'credit' => number_format($item['nominal_kredit'], 2),
                'debit' => number_format($item['nominal_debit'], 2),
                'balance' => number_format($item['saldo'], 2),
                'action' => $action
            ];
        }

        echo json_encode([
            'id' => $id,
            'data' => $hasil
        ]);
        $this->completeAudit('Memuat detail alokasi', 1, array('id' => (string)$id, 'row_count' => count($hasil), 'outcome' => 'rendered'));
    }

    public function save_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->addPermission);
        try {
            $this->processSaveAlokasi();
        } catch (Throwable $e) {
            $this->completeAudit('Simpan alokasi gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function processSaveAlokasi()
    {
        $post = $this->input->post();

        if (!isset($post['id']) || !is_scalar($post['id']) || trim((string)$post['id']) === '') {
            echo json_encode(['status' => 0, 'msg' => 'Save Failed !']);
            $this->completeAudit('Simpan alokasi ditolak', 0, array('reason' => 'invalid_id', 'outcome' => 'rejected'));
            return;
        }

        $this->db->select('a.*');
        $this->db->from('tr_alokasi_detail a');
        $this->db->where('a.id', $post['id']);
        $get_alokasi_detail = $this->db->get()->result_array();

        $arr_detail = [];

        foreach ($get_alokasi_detail as $item) {

            $sts = 0;
            if (isset($post['action_' . $item['id']])) {
                $sts = $post['action_' . $item['id']];
            }

            if ($sts !== '' && $sts !== '' && $sts !== '0') {
                $arr_detail[] = [
                    'id' => $item['id'],
                    'sts' => $sts
                ];
            }
        }

        // Tanpa pilihan baru tidak ada yang ditulis (update_batch kosong adalah error CI).
        if (empty($arr_detail)) {
            echo json_encode(['status' => 1, 'msg' => 'Save Success !']);
            $this->completeAudit('Simpan alokasi tanpa perubahan', 1, array('id' => (string)$post['id'], 'selected_count' => 0, 'outcome' => 'no_change'));
            return;
        }

        $reason = null;
        if ($this->db->trans_begin() === false) {
            $reason = 'begin_failed';
        } elseif ($this->db->update_batch('tr_alokasi_detail', $arr_detail, 'id') === false || $this->db->trans_status() === false) {
            $this->db->trans_rollback();
            $reason = 'write_failed';
        } elseif ($this->db->trans_commit() === false) {
            // Sukses hanya bila commit benar-benar berhasil.
            $this->db->trans_rollback();
            $reason = 'commit_failed';
        }

        if ($reason !== null) {
            $json = [
                'status' => 0,
                'msg' => 'Save Failed !'
            ];
        } else {
            $this->Alokasi_model->update_alokasi_header($post['id']);
            $json = [
                'status' => 1,
                'msg' => 'Save Success !'
            ];
        }

        echo json_encode($json);
        if ($reason !== null) {
            $this->completeAudit('Simpan alokasi gagal', 0, array('id' => (string)$post['id'], 'selected_count' => count($arr_detail), 'reason' => $reason, 'outcome' => 'failed'));
        } else {
            $this->completeAudit('Simpan alokasi berhasil', 1, array('id' => (string)$post['id'], 'selected_count' => count($arr_detail), 'outcome' => 'committed'));
        }
    }

    public function get_jenis_bank()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $bank = $this->input->post('bank');

            $get_bank = $this->db->get_where('ms_bank', ['id' => $bank])->row_array();

            if (empty($get_bank)) {
                echo json_encode(['jenis_bank' => null]);
                $this->completeAudit('Bank tidak ditemukan', 0, array('reason' => 'not_found', 'outcome' => 'rejected'));
                return;
            }

            $response = [
                'jenis_bank' => $get_bank['bank']
            ];

            echo json_encode($response);
            $this->completeAudit('Memuat jenis bank', 1, array('outcome' => 'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Memuat jenis bank gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    public function get_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $count = $this->Alokasi_model->get_alokasi();
            $this->completeAudit('Memuat daftar alokasi', 1, array('row_count' => (int)$count, 'outcome' => 'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Memuat daftar alokasi gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    public function get_alokasi_split_detail()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $this->printAlokasiSplitDetail();
        } catch (Throwable $e) {
            $this->completeAudit('Memuat detail split gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function printAlokasiSplitDetail()
    {
        $id = $this->input->post('id');

        $data = $this->Alokasi_model->get_transaction_for_split($id);

        if (!$data) {
            echo json_encode([
                'status' => 0,
                'msg' => 'Data transaksi tidak ditemukan'
            ]);
            $this->completeAudit('Detail split tidak ditemukan', 0, array('reason' => 'not_found', 'outcome' => 'rejected'));
            return;
        }

        $tanggal_transaksi = date('d F Y', strtotime($data['tanggal_transaksi']));
        if ($data['tanggal_transaksi'] == '0000-00-00') {
            $tanggal_transaksi = 'PEND';
        }

        echo json_encode([
            'status' => 1,
            'id' => $data['id'],
            'tanggal_transaksi' => $tanggal_transaksi,
            'keterangan' => $data['keterangan'],
            'nominal_kredit' => floatval($data['nominal_kredit']),
            'nominal_debit' => floatval($data['nominal_debit']),
            'saldo' => floatval($data['saldo']),
            'sisa' => floatval($data['sisa']),
            'reference_no' => $data['reference_no'],
            'bank' => $this->bank_name($data)
        ]);
        $this->completeAudit('Memuat detail split alokasi', 1, array('id' => (string)$data['id'], 'outcome' => 'rendered'));
    }

    public function get_open_kwitansi_deposit()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $this->printOpenKwitansiDeposit();
        } catch (Throwable $e) {
            $this->completeAudit('Memuat kwitansi deposit gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function printOpenKwitansiDeposit()
    {
        $list = array();
        if ($this->db->field_exists('no_kwitansi', 'tr_alokasi_split')) {
            $this->load->model('kwitansi_deposit/Kwitansi_deposit_model');
            $rows = $this->db->select('no_kwitansi, nm_customer, nilai_kwitansi, id_spk_penawaran, po_customer, spk_snapshot')
                ->from('tr_kwitansi_deposit')
                ->where('status', 'MENUNGGU_PEMBAYARAN')
                ->order_by('tanggal_kwitansi', 'ASC')->order_by('id', 'ASC')
                ->get()->result_array();
            foreach ($rows as $row) {
                $list[] = array(
                    'no_kwitansi' => $row['no_kwitansi'],
                    'nm_customer' => $row['nm_customer'],
                    'no_spk' => Kwitansi_deposit_model::spk_number($row),
                    'nilai_kwitansi' => floatval($row['nilai_kwitansi'])
                );
            }
        }
        echo json_encode(array('status' => 1, 'data' => $list));
        $this->completeAudit('Memuat kwitansi deposit terbuka', 1, array('row_count' => count($list), 'outcome' => 'rendered'));
    }

    public function save_split_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->addPermission);
        try {
            $this->processSaveSplitAlokasi();
        } catch (Throwable $e) {
            $this->completeAudit('Simpan split alokasi gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function rejectSplit($msg, $reason)
    {
        echo json_encode(['status' => 0, 'msg' => $msg]);
        $this->completeAudit('Simpan split alokasi ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
    }

    private function processSaveSplitAlokasi()
    {
        $id = $this->input->post('id');
        $splits = $this->input->post('splits');

        // Validate id not empty
        if (empty($id) || !is_scalar($id)) {
            $this->rejectSplit('ID transaksi tidak boleh kosong', 'invalid_id');
            return;
        }

        // Validate splits not empty
        if (empty($splits) || !is_array($splits)) {
            $this->rejectSplit('Data alokasi tidak boleh kosong', 'empty_splits');
            return;
        }

        // Validate each split row
        foreach ($splits as $split) {
            if (!is_array($split)) {
                $this->rejectSplit('Data alokasi tidak valid', 'invalid_splits');
                return;
            }
            $jenis = isset($split['jenis_alokasi']) ? intval($split['jenis_alokasi']) : 0;
            $nominal = isset($split['nominal']) ? floatval($split['nominal']) : 0;

            if ($jenis < 1 || $jenis > 8) {
                $this->rejectSplit('Semua baris harus memiliki jenis alokasi', 'invalid_jenis');
                return;
            }

            if ($nominal <= 0) {
                $this->rejectSplit('Nominal harus lebih besar dari 0', 'invalid_nominal');
                return;
            }
        }

        // Kwitansi deposit tujuan (opsional, hanya untuk jenis Deposit)
        $usedKwitansi = array();
        foreach ($splits as $index => $split) {
            $noKwitansi = isset($split['no_kwitansi']) && is_scalar($split['no_kwitansi']) ? trim((string) $split['no_kwitansi']) : '';
            if (intval($split['jenis_alokasi']) !== 8 || $noKwitansi === '' || !$this->db->field_exists('no_kwitansi', 'tr_alokasi_split')) {
                $splits[$index]['no_kwitansi'] = null;
                continue;
            }
            if (isset($usedKwitansi[$noKwitansi])) {
                $this->rejectSplit('Kwitansi deposit ' . $noKwitansi . ' dipilih lebih dari satu kali', 'duplicate_kwitansi');
                return;
            }
            $open = $this->db->get_where('tr_kwitansi_deposit', ['no_kwitansi' => $noKwitansi, 'status' => 'MENUNGGU_PEMBAYARAN'])->row_array();
            if (!$open) {
                $this->rejectSplit('Kwitansi deposit ' . $noKwitansi . ' tidak ditemukan atau sudah lunas', 'kwitansi_unavailable');
                return;
            }
            $usedKwitansi[$noKwitansi] = true;
            $splits[$index]['no_kwitansi'] = $noKwitansi;
        }

        // Get transaction to validate sum
        $transaction = $this->Alokasi_model->get_transaction_for_split($id);

        if (!$transaction) {
            $this->rejectSplit('Data transaksi tidak ditemukan', 'not_found');
            return;
        }

        // Nominal yang harus dialokasikan: seluruh transaksi, atau sisanya bila transaksi berstatus Sebagian
        $nominal_transaksi = floatval($transaction['sisa']);

        // Validate sum of splits equals transaction total
        $total_split = 0;
        foreach ($splits as $split) {
            $total_split += floatval($split['nominal']);
        }

        if (abs($total_split - $nominal_transaksi) > 0.01) {
            $this->rejectSplit('Total nominal harus sama dengan total transaksi', 'total_mismatch');
            return;
        }

        // Call model to save
        $user_id = $this->auth->user_id();
        $result = $this->Alokasi_model->save_split_alokasi($id, $splits, $user_id);

        if ($result) {
            // Double-check: ensure sts is set to 8
            $this->db->query("UPDATE tr_alokasi_detail SET sts = '8' WHERE id = ?", array($id));

            // Alokasi Penerimaan Piutang (1) dan Deposit (8) menjadi draft di menu Penerimaan Piutang.
            $jenisSaved = array_map(function ($sp) { return (string)$sp['jenis_alokasi']; }, $splits);
            $drafts = [];
            if (in_array('1', $jenisSaved, true)) $drafts[] = 'Penerimaan Piutang Invoice';
            if (in_array('8', $jenisSaved, true)) $drafts[] = 'Penerimaan Piutang Kwitansi Deposit';
            echo json_encode([
                'status' => 1,
                'msg' => 'Alokasi tersimpan.' . ($drafts ? ' Draft ' . implode(' dan ', $drafts) . ' siap diproses di menu Penerimaan Piutang.' : '')
            ]);
            $this->completeAudit('Simpan split alokasi berhasil', 1, array('id' => (string)$id, 'split_count' => count($splits), 'outcome' => 'committed'));
        } else {
            echo json_encode([
                'status' => 0,
                'msg' => 'Penyimpanan gagal, silakan coba lagi'
            ]);
            $this->completeAudit('Simpan split alokasi gagal', 0, array('id' => (string)$id, 'split_count' => count($splits), 'reason' => 'save_failed', 'outcome' => 'failed'));
        }
    }

    public function get_view_split_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $this->printViewSplitAlokasi();
        } catch (Throwable $e) {
            $this->completeAudit('Memuat split alokasi gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function printViewSplitAlokasi()
    {
        $id = $this->input->post('id');

        if (empty($id) || !is_scalar($id)) {
            echo json_encode(['status' => 0, 'msg' => 'ID tidak valid']);
            $this->completeAudit('Memuat split alokasi ditolak', 0, array('reason' => 'invalid_id', 'outcome' => 'rejected'));
            return;
        }

        // Get transaction detail
        $this->db->select('id, tanggal_transaksi, keterangan, nominal_kredit, nominal_debit, saldo, reference_no, tipe_bank, jenis_bank');
        $this->db->from('tr_alokasi_detail');
        $this->db->where('id', $id);
        $transaction = $this->db->get()->row_array();

        if (!$transaction) {
            echo json_encode(['status' => 0, 'msg' => 'Data transaksi tidak ditemukan']);
            $this->completeAudit('Memuat split alokasi ditolak', 0, array('reason' => 'not_found', 'outcome' => 'rejected'));
            return;
        }

        // Get split records
        $split_data = $this->db->get_where('tr_alokasi_split', ['id_alokasi_detail' => $id])->result_array();

        if (empty($split_data)) {
            echo json_encode(['status' => 0, 'msg' => 'Data split tidak ditemukan']);
            $this->completeAudit('Memuat split alokasi ditolak', 0, array('reason' => 'split_not_found', 'outcome' => 'rejected'));
            return;
        }

        $jenis_labels = [
            '1' => 'Penerimaan Piutang',
            '2' => 'Unlocated Penerimaan',
            '3' => 'Pengembalian Kasbon',
            '4' => 'Mutasi',
            '5' => 'Transaksi Bank',
            '6' => 'Pembayaran',
            '7' => 'Alokasi Kalibrasi',
            '8' => 'Deposit'
        ];

        $splits = [];
        foreach ($split_data as $split) {
            // Penerimaan Piutang yang dibuat dari split ini (tr_penerimaan_piutang.id_alokasi = split.id): ada = Used, belum = Draft.
            $receipt = in_array((string)$split['jenis_alokasi'], ['1', '8'], true)
                ? $this->db->select('id, no_surat')->get_where('tr_penerimaan_piutang', ['id_alokasi' => $split['id']])->row_array()
                : null;
            $splits[] = [
                'receipt_applicable' => in_array((string)$split['jenis_alokasi'], ['1', '8'], true),
                'id_penerimaan' => $receipt ? (int)$receipt['id'] : null,
                'no_surat' => $receipt ? $receipt['no_surat'] : null,
                'jenis_alokasi' => isset($jenis_labels[$split['jenis_alokasi']]) ? $jenis_labels[$split['jenis_alokasi']] : '-',
                'nominal' => floatval($split['nominal']),
                'no_kwitansi' => isset($split['no_kwitansi']) ? $split['no_kwitansi'] : null,
                'created_date' => $split['created_date']
            ];
        }

        $tanggal_transaksi = date('d F Y', strtotime($transaction['tanggal_transaksi']));
        if ($transaction['tanggal_transaksi'] == '0000-00-00') {
            $tanggal_transaksi = 'PEND';
        }

        echo json_encode([
            'status' => 1,
            'tanggal_transaksi' => $tanggal_transaksi,
            'keterangan' => $transaction['keterangan'],
            'nominal_kredit' => floatval($transaction['nominal_kredit']),
            'nominal_debit' => floatval($transaction['nominal_debit']),
            'saldo' => floatval($transaction['saldo']),
            'reference_no' => $transaction['reference_no'],
            'bank' => $this->bank_name($transaction),
            'splits' => $splits
        ]);
        $this->completeAudit('Memuat split alokasi', 1, array('id' => (string)$id, 'row_count' => count($splits), 'outcome' => 'rendered'));
    }

    /** Nama bank rekening koran ("BCA Bank STM") dari tr_alokasi_detail.jenis_bank/tipe_bank; '-' bila tidak ada. */
    private function bank_name($row)
    {
        $bank = !empty($row['tipe_bank']) ? $this->db->get_where('ms_bank', ['id' => $row['tipe_bank']])->row_array() : null;
        $list = !empty($row['jenis_bank']) ? $this->db->get_where('list_bank', ['id' => $row['jenis_bank']])->row_array() : null;
        $nama = trim((string)($list['nama_bank'] ?? '') . ' ' . (string)($bank['nama'] ?? ''));
        return $nama !== '' ? $nama : '-';
    }

    public function review_upload($id_header)
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $id_header = str_replace('-O-', '/', $id_header);

            $data['id_header'] = $id_header;
            $this->template->title('Review Upload Alokasi');
            $this->template->render('review_upload', $data);
            $this->completeAudit('Membuka review upload alokasi', 1, array('outcome' => 'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Membuka review upload alokasi gagal', 0, array('reason' => 'render_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    public function get_pending_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $this->printPendingAlokasi();
        } catch (Throwable $e) {
            $this->completeAudit('Memuat alokasi pending gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function printPendingAlokasi()
    {
        $id_header = $this->input->post('id_header');
        if (empty($id_header) || !is_scalar($id_header)) {
            echo json_encode(['data' => []]);
            $this->completeAudit('Memuat alokasi pending ditolak', 0, array('reason' => 'invalid_id', 'outcome' => 'rejected'));
            return;
        }

        $this->db->select('a.id, a.keterangan, a.tanggal_transaksi, a.nominal_debit, a.nominal_kredit, a.saldo, a.reference_no, b.nama_bank, c.rekening, c.nama');
        $this->db->from('tr_alokasi_detail a');
        $this->db->join('list_bank b', 'b.id = a.jenis_bank', 'left');
        $this->db->join('ms_bank c', 'c.id = a.tipe_bank', 'left');
        $this->db->where('a.id_header', $id_header);
        $this->db->where('a.status_approval', 'pending');

        $get_data = $this->db->get()->result_array();

        $hasil = [];
        $no = 0;
        foreach ($get_data as $item) {
            $no++;
            $tanggal_transaksi = date('d-F-Y', strtotime($item['tanggal_transaksi']));
            if ($item['tanggal_transaksi'] == '0000-00-00') {
                $tanggal_transaksi = 'PEND';
            }

            $hasil[] = [
                'id' => $item['id'],
                'no' => $no,
                'tanggal_transaksi' => $tanggal_transaksi,
                'bank' => $item['nama_bank'] . ' - ' . $item['rekening'] . ' - ' . $item['nama'],
                'keterangan' => $item['keterangan'],
                'reference_no' => $item['reference_no'],
                'debit' => number_format($item['nominal_debit'], 2),
                'kredit' => number_format($item['nominal_kredit'], 2),
                'saldo' => number_format($item['saldo'], 2)
            ];
        }

        echo json_encode(['data' => $hasil]);
        $this->completeAudit('Memuat alokasi pending', 1, array('row_count' => count($hasil), 'outcome' => 'rendered'));
    }

    /** ids: array ID scalar tidak kosong, atau null bila tidak diberikan; false bila bentuknya salah. */
    private function pendingIds($ids)
    {
        if (empty($ids)) {
            return null;
        }
        if (!is_array($ids)) {
            return false;
        }
        $clean = array();
        foreach ($ids as $one) {
            if (!is_scalar($one) || trim((string)$one) === '') {
                return false;
            }
            $clean[] = (string)$one;
        }
        return array_values(array_unique($clean));
    }

    private function rejectPending($label, $reason, $msg = 'Data tidak valid')
    {
        echo json_encode(['status' => 0, 'msg' => $msg]);
        $this->completeAudit($label . ' ditolak', 0, array('reason' => $reason, 'outcome' => 'rejected'));
    }

    /** Menutup transaksi pending: sukses hanya bila commit berhasil. Mengembalikan alasan gagal atau null. */
    private function finishPendingTransaction()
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

    public function approve_data()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->managePermission);
        try {
            $this->processApproveData();
        } catch (Throwable $e) {
            $this->completeAudit('Approve alokasi gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function processApproveData()
    {
        $ids = $this->pendingIds($this->input->post('ids'));
        $id_header = $this->input->post('id_header');
        if ($ids === false || (!empty($id_header) && !is_scalar($id_header))) {
            $this->rejectPending('Approve alokasi', 'invalid_input');
            return;
        }
        if ($ids === null && empty($id_header)) {
            $this->rejectPending('Approve alokasi', 'invalid_input', 'Pilih data terlebih dahulu');
            return;
        }

        if ($this->db->trans_begin() === false) {
            echo json_encode(['status' => 0, 'msg' => 'Data gagal diapprove!']);
            $this->completeAudit('Approve alokasi gagal', 0, array('reason' => 'begin_failed', 'outcome' => 'failed'));
            return;
        }
        // Hanya baris pending yang boleh disetujui; baris lain (sudah approved/di-split) tidak disentuh.
        if ($ids !== null) {
            $this->db->where_in('id', $ids);
        } else {
            $this->db->where('id_header', $id_header);
        }
        $this->db->where('status_approval', 'pending');
        $this->db->update('tr_alokasi_detail', ['status_approval' => 'approved']);
        $affected = (int)$this->db->affected_rows();

        $reason = $this->finishPendingTransaction();
        if ($reason !== null) {
            echo json_encode(['status' => 0, 'msg' => 'Data gagal diapprove!']);
            $this->completeAudit('Approve alokasi gagal', 0, array('affected_count' => 0, 'reason' => $reason, 'outcome' => 'failed'));
            return;
        }
        if ($affected < 1) {
            echo json_encode(['status' => 0, 'msg' => 'Tidak ada data pending yang dapat diapprove.']);
            $this->completeAudit('Approve alokasi tanpa data pending', 0, array('affected_count' => 0, 'reason' => 'not_pending_or_missing', 'outcome' => 'rejected'));
            return;
        }
        echo json_encode(['status' => 1, 'msg' => 'Data berhasil diapprove!']);
        $this->completeAudit('Approve alokasi berhasil', 1, array('affected_count' => $affected, 'outcome' => 'committed'));
    }

    public function delete_pending_data()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->deletePermission);
        try {
            $this->processDeletePendingData();
        } catch (Throwable $e) {
            $this->completeAudit('Hapus alokasi pending gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function processDeletePendingData()
    {
        $ids = $this->pendingIds($this->input->post('ids'));
        $id_header = $this->input->post('id_header');
        if ($ids === false || (!empty($id_header) && !is_scalar($id_header))) {
            $this->rejectPending('Hapus alokasi pending', 'invalid_input');
            return;
        }
        if ($ids === null && empty($id_header)) {
            $this->rejectPending('Hapus alokasi pending', 'invalid_input', 'Pilih data terlebih dahulu');
            return;
        }

        if ($this->db->trans_begin() === false) {
            echo json_encode(['status' => 0, 'msg' => 'Data gagal dihapus!']);
            $this->completeAudit('Hapus alokasi pending gagal', 0, array('reason' => 'begin_failed', 'outcome' => 'failed'));
            return;
        }
        // Hanya baris pending yang boleh dihapus.
        $deleted_header = false;
        if ($ids !== null) {
            $this->db->where_in('id', $ids);
            $this->db->where('status_approval', 'pending');
            $this->db->delete('tr_alokasi_detail');
            $affected = (int)$this->db->affected_rows();
        } else {
            $this->db->where('id_header', $id_header);
            $this->db->where('status_approval', 'pending');
            $this->db->delete('tr_alokasi_detail');
            $affected = (int)$this->db->affected_rows();

            // Delete header if all details are deleted
            $this->db->where('id_header', $id_header);
            $count = $this->db->count_all_results('tr_alokasi_detail');
            if ($affected > 0 && $count == 0) {
                $this->db->where('id', $id_header);
                $this->db->delete('tr_alokasi');
                $deleted_header = true;
            }
        }

        $reason = $this->finishPendingTransaction();
        if ($reason !== null) {
            echo json_encode(['status' => 0, 'msg' => 'Data gagal dihapus!']);
            $this->completeAudit('Hapus alokasi pending gagal', 0, array('affected_count' => 0, 'reason' => $reason, 'outcome' => 'failed'));
            return;
        }
        if ($affected < 1) {
            echo json_encode(['status' => 0, 'msg' => 'Tidak ada data pending yang dapat dihapus.']);
            $this->completeAudit('Hapus alokasi pending tanpa data pending', 0, array('affected_count' => 0, 'reason' => 'not_pending_or_missing', 'outcome' => 'rejected'));
            return;
        }
        echo json_encode(['status' => 1, 'msg' => 'Data berhasil dihapus!']);
        $this->completeAudit('Hapus alokasi pending berhasil', 1, array('affected_count' => $affected, 'deleted_header' => $deleted_header, 'outcome' => 'committed'));
    }

    public function update_pending_data()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->managePermission);
        try {
            $this->processUpdatePendingData();
        } catch (Throwable $e) {
            $this->completeAudit('Revisi alokasi pending gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function processUpdatePendingData()
    {
        $id = $this->input->post('id');
        $keterangan = $this->input->post('keterangan');
        $nominal_debit = $this->input->post('nominal_debit');
        $nominal_kredit = $this->input->post('nominal_kredit');
        $reference_no = $this->input->post('reference_no');

        foreach (array($id, $keterangan, $nominal_debit, $nominal_kredit, $reference_no) as $field) {
            if ($field !== null && !is_scalar($field)) {
                $this->rejectPending('Revisi alokasi pending', 'invalid_input');
                return;
            }
        }
        $debit = str_replace(',', '', (string)$nominal_debit);
        $kredit = str_replace(',', '', (string)$nominal_kredit);
        if (empty($id) || trim((string)$keterangan) === '' || ($debit !== '' && !is_numeric($debit)) || ($kredit !== '' && !is_numeric($kredit))
            || (float)$debit < 0 || (float)$kredit < 0) {
            $this->rejectPending('Revisi alokasi pending', 'invalid_input');
            return;
        }

        $data = [
            'keterangan' => $keterangan,
            'nominal_debit' => $debit === '' ? 0 : $debit,
            'nominal_kredit' => $kredit === '' ? 0 : $kredit,
            'reference_no' => $reference_no
        ];

        // Hanya baris pending yang boleh direvisi. Keberadaan dicek dulu karena UPDATE tanpa perubahan nilai melaporkan 0 baris.
        $pending = $this->db->get_where('tr_alokasi_detail', ['id' => $id, 'status_approval' => 'pending'])->row_array();
        if (empty($pending)) {
            echo json_encode(['status' => 0, 'msg' => 'Data pending tidak ditemukan.']);
            $this->completeAudit('Revisi alokasi pending tanpa data pending', 0, array('affected_count' => 0, 'reason' => 'not_pending_or_missing', 'outcome' => 'rejected'));
            return;
        }

        if ($this->db->trans_begin() === false) {
            echo json_encode(['status' => 0, 'msg' => 'Data gagal direvisi!']);
            $this->completeAudit('Revisi alokasi pending gagal', 0, array('reason' => 'begin_failed', 'outcome' => 'failed'));
            return;
        }
        $this->db->where('id', $id);
        $this->db->where('status_approval', 'pending');
        $this->db->update('tr_alokasi_detail', $data);

        $reason = $this->finishPendingTransaction();
        if ($reason !== null) {
            echo json_encode(['status' => 0, 'msg' => 'Data gagal direvisi!']);
            $this->completeAudit('Revisi alokasi pending gagal', 0, array('affected_count' => 0, 'reason' => $reason, 'outcome' => 'failed'));
            return;
        }
        echo json_encode(['status' => 1, 'msg' => 'Data berhasil direvisi!']);
        $this->completeAudit('Revisi alokasi pending berhasil', 1, array('id' => (string)$id, 'affected_count' => 1, 'outcome' => 'committed'));
    }
}
