<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Alokasi_kalibrasi extends Admin_Controller
{
    use Document_activity_hook;

    protected $viewPermission = 'Alokasi.View';
    protected $managePermission = 'Alokasi.Manage';
    protected $addPermission = 'Alokasi.Add';
    protected $deletePermission = 'Alokasi.Delete';

    public function __construct()
    {
        parent::__construct();

        $this->load->model(array('Alokasi_kalibrasi/Alokasi_kalibrasi_model'));
    }

    /** Audit Trail Fase 6: scope opt-in per endpoint; metadata dibatasi ke id, jumlah, reason dan outcome. */
    private function beginAudit($method)
    {
        if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'begin')) {
            $started = $this->module_audit_recorder->begin('alokasi_kalibrasi', $method, array('data' => array()),
                array('id', 'id_header', 'row_count', 'selected_count', 'reason', 'outcome'));
            if ($started) { $this->startActivity('alokasi_kalibrasi', $method); }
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
        if (!has_permission($permission)) $this->completeAudit('Akses alokasi_kalibrasi ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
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
            $this->template->title('Alokasi Kalibrasi');
            $this->template->render('index', $data);
            $this->completeAudit('Membuka alokasi_kalibrasi index', 1, array('outcome' => 'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Membuka alokasi_kalibrasi gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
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
            $this->completeAudit('Upload rekening koran kalibrasi gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function processUploadRekeningKoran()
    {
        $post = $this->input->post();
        $this->load->helper('file');

        if (empty($_FILES['upload_csv'])) {
            $this->completeAudit('Upload rekening koran kalibrasi tanpa file', 0, array('reason' => 'no_file', 'outcome' => 'rejected'));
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

                // $escape eksplisit (nilai default lama: satu backslash): str_getcsv tanpa argumen itu deprecated sejak PHP 8.4.
                $csvData = array_map(function ($line) { return str_getcsv($line, ',', '"', '\\'); }, file($filePath));
                // $header = array_shift($csvData); // remove and store header

                $id_header = $this->Alokasi_kalibrasi_model->generate_id();

                $account_no = '';
                $periode_from = '';
                $periode_to = '';
                $saldo_awal = 0;
                $total_debit = 0;
                $total_kredit = 0;
                $total_akhir = 0;

                $arr_detail = [];

                $no = 0;
                foreach ($csvData as $row => $item) {

                    // $insertData = array_combine($header, $item);

                    if ($post['jenis_bank'] == '7') {
                        $no++;
                        if (isset($item[0]) && strpos($item[0], 'No. rekening : ') !== false && $account_no == '') {
                            $account_no = str_replace('No. rekening : ', '', $item[0]);
                        }
                        if (isset($item[0]) && strpos($item[0], 'Periode : ') !== false && $periode_from == '' && $periode_to == '') {
                            $periode_arr = str_replace('Periode : ', '', $item[0]);
                            $split_periode = explode(' - ', $periode_arr);

                            $periode_from = date('Y-m-d', strtotime(str_replace('/', '-', $split_periode[0])));
                            $periode_to = date('Y-m-d', strtotime(str_replace('/', '-', $split_periode[1])));
                        }
                        if (isset($item[0]) && strpos($item[0], 'Saldo Awal : ') !== false && $saldo_awal == '') {
                            $saldo_awal = str_replace('Saldo Awal : ', '', $item[0]);
                            $saldo_awal = str_replace(',', '', $saldo_awal);
                        }
                        if (isset($item[0]) && strpos($item[0], 'Mutasi Debet : ') !== false && $total_debit == '') {
                            $total_debit = str_replace('Mutasi Debet : ', '', $item[0]);
                            $total_debit = str_replace(',', '', $total_debit);
                        }
                        if (isset($item[0]) && strpos($item[0], 'Mutasi Kredit : ') !== false && $total_kredit == '') {
                            $total_kredit = str_replace('Mutasi Kredit : ', '', $item[0]);
                            $total_kredit = str_replace(',', '', $total_kredit);
                        }
                        if (isset($item[0]) && strpos($item[0], 'Saldo Akhir : ') !== false && $total_akhir == '') {
                            $total_akhir = str_replace('Saldo Akhir : ', '', $item[0]);
                            $total_akhir = str_replace(',', '', $total_akhir);
                        }

                        if ($no >= 8) {
                            if (strtotime(str_replace('/', '-', $item[0])) === false) {
                                $tanggal_transaksi = $item[0];
                            } else {
                                $tanggal_transaksi = date('Y-m-d', strtotime(str_replace('/', '-', $item[0])));
                            }

                            $debit = 0;
                            $kredit = 0;

                            if (isset($item[3]) && strpos($item[3], 'CR') !== false) {
                                $debit = str_replace('CR', '', $item[3]);
                                $debit = str_replace(',', '', $item[3]);
                                $debit = floatval($debit);
                            } else {
                                if (isset($item[3])) {
                                    $kredit = str_replace('DB', '', $item[3]);
                                    $kredit = str_replace(',', '', $item[3]);
                                    $kredit = floatval($kredit);
                                }
                            }

                            $saldo = 0;

                            if (isset($item[4])) {
                                $saldo = str_replace(',', '', $item[4]);
                                $saldo = floatval($saldo);
                            }

                            if ($debit > 0 || $kredit > 0) {
                                $arr_detail[] = [
                                    'id_header' => $id_header,
                                    'tipe_bank' => $post['bank'],
                                    'jenis_bank' => $post['jenis_bank'],
                                    'tanggal_transaksi' => $tanggal_transaksi,
                                    'keterangan' => $item[1],
                                    'cabang' => $item[2],
                                    'nominal_debit' => $debit,
                                    'nominal_kredit' => $kredit,
                                    'saldo' => $saldo,
                                    'reference_no' => '',
                                    'cheque_no' => '',
                                    'created_by' => $this->auth->user_id(),
                                    'created_date' => date('Y-m-d H:i:s')
                                ];
                            }
                        }
                        // print_r($account_no);
                    }

                    if ($post['jenis_bank'] == '22') {
                        $no++;

                        // print_r($no . '<br>');
                        if ($no == '2') {
                            $saldo_awal = str_replace(',', '', $item[7]);
                            $saldo_awal = floatval($saldo_awal);
                        }
                        if (strpos($item[0], 'PERIOD :') !== false && $periode_from == '') {
                            $split_periode = str_replace('/', '-', $item[1]);
                            $split_periode = explode(' - ', $split_periode);

                            $periode_from = date('Y-m-d', strtotime($split_periode[0]));
                            $periode_to = date('Y-m-d', strtotime($split_periode[1]));
                        }
                        if (strpos($item[0], 'ACCOUNT NO :') !== false && $account_no == '') {
                            $account_no = $item[1];
                        }
                        if (strpos($item[0], 'TOTAL DEBIT :') !== false && $total_kredit == 0) {
                            $total_kredit = str_replace(',', '', $item[2]);
                            $total_kredit = floatval($total_kredit);
                        }
                        if (strpos($item[0], 'TOTAL CREDIT :') !== false && $total_debit == 0) {
                            $total_debit = str_replace(',', '', $item[2]);
                            $total_debit = floatval($total_debit);
                        }
                        if (isset($item[6]) && strpos($item[6], 'CLOSING BALANCE :') !== false && $total_akhir == 0) {
                            $total_akhir = str_replace(',', '', $item[7]);
                            $total_akhir = floatval($total_akhir);
                        }

                        if ($no >= 11) {
                            $tanggal_transaksi = str_replace('/', '-', $item[0]);
                            $tanggal_transaksi = date('Y-m-d', strtotime($tanggal_transaksi));

                            $arr_detail[] = [
                                'id_header' => $id_header,
                                'tipe_bank' => $post['bank'],
                                'jenis_bank' => $post['jenis_bank'],
                                'tanggal_transaksi' => $tanggal_transaksi,
                                'keterangan' => $item[4],
                                'cabang' => '',
                                'nominal_debit' => str_replace(',', '', $item[6]),
                                'nominal_kredit' => str_replace(',', '', $item[5]),
                                'saldo' => str_replace(',', '', $item[7]),
                                'reference_no' => str_replace("'", "", $item[2]),
                                'cheque_no' => str_replace('', '', $item[3]),
                                'created_by' => $this->auth->user_id(),
                                'created_date' => date('Y-m-d H:i:s')
                            ];
                        }
                    }

                    // Example insert (adjust for your table and field names)
                    // $this->db->insert('your_table', $insertData);
                }

                // exit;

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

                // Tanpa baris transaksi tidak ada yang ditulis (insert_batch dengan array kosong adalah error CI).
                if (empty($arr_detail)) {
                    @unlink($filePath);
                    echo json_encode(['status' => 0, 'msg' => 'Tidak ada baris transaksi pada file.']);
                    $this->completeAudit('Upload rekening koran kalibrasi ditolak', 0, array('reason' => 'empty_file', 'outcome' => 'rejected'));
                    return;
                }

                if ($this->db->trans_begin() === false) {
                    echo json_encode(['status' => 0, 'msg' => 'Upload rekening koran error !']);
                    $this->completeAudit('Upload rekening koran kalibrasi gagal', 0, array('id_header' => $id_header, 'reason' => 'begin_failed', 'outcome' => 'failed'));
                    return;
                }

                $insert_header = $this->db->insert('tr_alokasi', $arr_header);
                if (!$insert_header) {
                    $this->db->trans_rollback();
                    $this->completeAudit('Upload rekening koran kalibrasi gagal', 0, array('id_header' => $id_header, 'reason' => 'write_failed', 'outcome' => 'failed'));

                    print_r($this->db->error($insert_header));
                    exit;
                }

                $insert_detail = $this->db->insert_batch('tr_alokasi_detail', $arr_detail);
                if (!$insert_detail) {
                    $this->db->trans_rollback();
                    $this->completeAudit('Upload rekening koran kalibrasi gagal', 0, array('id_header' => $id_header, 'reason' => 'write_failed', 'outcome' => 'failed'));

                    print_r($this->db->error($insert_detail));
                    exit;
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
                    'msg' => $msg
                ]);
                if ($reason !== null) {
                    $this->completeAudit('Upload rekening koran kalibrasi gagal', 0, array('id_header' => $id_header, 'row_count' => count($arr_detail), 'reason' => $reason, 'outcome' => 'failed'));
                } else {
                    $this->completeAudit('Upload rekening koran kalibrasi berhasil', 1, array('id_header' => $id_header, 'row_count' => count($arr_detail), 'outcome' => 'committed'));
                }
            } else {
                $this->completeAudit('Upload rekening koran kalibrasi gagal', 0, array('reason' => 'upload_failed', 'outcome' => 'failed'));
                print_r($this->upload->display_errors());
                exit;
            }
        }
    }

    public function get_bank_sesuai_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $count = $this->printBankSesuaiAlokasi();
            $this->completeAudit('Memuat transaksi terakhir bank alokasi kalibrasi', 1, array('row_count' => $count, 'outcome' => 'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Memuat transaksi terakhir bank alokasi kalibrasi gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function printBankSesuaiAlokasi()
    {
        $bank = $this->input->post('bank');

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

        // Nilai bank di-bind (sebelumnya digabung ke string SQL).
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
            $this->completeAudit('Memuat detail alokasi kalibrasi gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function printAlokasiDetail()
    {
        $post = $this->input->post();

        $id = $post['id'] ?? '';
        if (!is_scalar($id) || trim((string)$id) === '') {
            echo json_encode(['status' => 0, 'msg' => 'ID tidak valid', 'id' => '', 'data' => []]);
            $this->completeAudit('Memuat detail alokasi kalibrasi ditolak', 0, array('reason' => 'invalid_id', 'outcome' => 'rejected'));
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

            $disabled = '';
            if ($selected1 !== '' || $selected2 !== '' || $selected3 !== '' || $selected4 !== '' || $selected5 !== '' || $selected6 !== '') {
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
            } else {
                $action .= '<option value="">- Select Option -</option>';
                $action .= '<option value="1" ' . $selected1 . '>Penerimaan Piutang</option>';
                $action .= '<option value="2" ' . $selected2 . '>Unlocated Penerimaan</option>';
                $action .= '<option value="3" ' . $selected3 . '>Pengembalian Kasbon</option>';
                $action .= '<option value="4" ' . $selected4 . '>Mutasi</option>';
                $action .= '<option value="5" ' . $selected5 . '>Transaksi Bank</option>';
                $action .= '<option value="6" ' . $selected6 . '>Pembayaran</option>';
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
        $this->completeAudit('Memuat detail alokasi kalibrasi', 1, array('id' => (string)$id, 'row_count' => count($hasil), 'outcome' => 'rendered'));
    }

    public function save_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->addPermission);
        try {
            $this->processSaveAlokasi();
        } catch (Throwable $e) {
            $this->completeAudit('Simpan alokasi kalibrasi gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
    }

    private function processSaveAlokasi()
    {
        $post = $this->input->post();

        if (!isset($post['id']) || !is_scalar($post['id']) || trim((string)$post['id']) === '') {
            echo json_encode(['status' => 0, 'msg' => 'Save Failed !']);
            $this->completeAudit('Simpan alokasi kalibrasi ditolak', 0, array('reason' => 'invalid_id', 'outcome' => 'rejected'));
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
            $this->completeAudit('Simpan alokasi kalibrasi tanpa perubahan', 1, array('id' => (string)$post['id'], 'selected_count' => 0, 'outcome' => 'no_change'));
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
            $this->Alokasi_kalibrasi_model->update_alokasi_header($post['id']);
            $json = [
                'status' => 1,
                'msg' => 'Save Success !'
            ];
        }

        echo json_encode($json);
        if ($reason !== null) {
            $this->completeAudit('Simpan alokasi kalibrasi gagal', 0, array('id' => (string)$post['id'], 'selected_count' => count($arr_detail), 'reason' => $reason, 'outcome' => 'failed'));
        } else {
            $this->completeAudit('Simpan alokasi kalibrasi berhasil', 1, array('id' => (string)$post['id'], 'selected_count' => count($arr_detail), 'outcome' => 'committed'));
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
                $this->completeAudit('Bank alokasi kalibrasi tidak ditemukan', 0, array('reason' => 'not_found', 'outcome' => 'rejected'));
                return;
            }

            $response = [
                'jenis_bank' => $get_bank['bank']
            ];

            echo json_encode($response);
            $this->completeAudit('Memuat jenis bank alokasi kalibrasi', 1, array('outcome' => 'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Memuat jenis bank alokasi kalibrasi gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }

    public function get_alokasi()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $count = $this->Alokasi_kalibrasi_model->get_alokasi();
            $this->completeAudit('Memuat daftar alokasi kalibrasi', 1, array('row_count' => (int)$count, 'outcome' => 'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Memuat daftar alokasi kalibrasi gagal', 0, array('reason' => 'query_failed', 'outcome' => 'failed'));
            throw $e;
        }
    }
}
