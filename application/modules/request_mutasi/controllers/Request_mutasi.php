<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/*
 * @author Harboens
 * @copyright Copyright (c) 2022
 *
 * This is controller for Request Payment
 */

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Request_mutasi extends Admin_Controller
{
    use Document_activity_hook;

    //Permission
    protected $viewPermission   = "Request_mutasi.View";
    protected $addPermission    = "Request_mutasi.Add";
    protected $managePermission = "Request_mutasi.Manage";
    protected $deletePermission = "Request_mutasi.Delete";
    private $auditQueriesOk = true;

    private function beginAudit($method, $data = array(), $keys = array())
    {
        $this->auditQueriesOk = true;
        $this->load->library('Module_audit_recorder');
        $started = $this->module_audit_recorder->begin('request_mutasi', $method,
            array('data' => $this->auditSafeData($data)),
            array_unique(array_merge(array_keys($data), $keys, array('reason', 'outcome'))));
        // Panggilan bersarang (save_jurnal_*) tidak boleh mengganti catatan aksi utamanya.
        if ($started) {
            $this->startActivity('request_mutasi', $method,
                array_values(array_intersect_key($data, array_flip(array('request_id', 'actual_id')))));
        }
        return $started;
    }

    private function completeAudit($message, $status, $data = array())
    {
        return $this->module_audit_recorder->complete($message, $status,
            array('data' => $this->auditSafeData($data), 'sql' => null) + $this->activityContext($status, $data));
    }

    private function auditSafeData($data)
    {
        $safe = array();
        foreach ($data as $key => $value) {
            if (in_array($key, array('amount', 'rate'), true) && (!is_scalar($value) || !is_numeric($value))) { continue; }
            if ($key === 'currency' && (!is_string($value) || !preg_match('/^[A-Z]{3}$/', $value))) { continue; }
            if (in_array($key, array('origin_coa', 'destination_coa'), true) && (!is_scalar($value) || !preg_match('/^[0-9][A-Za-z0-9.-]{0,49}$/', (string) $value))) { continue; }
            if (is_scalar($value) || $value === null) {
                $safe[$key] = is_string($value) ? mb_substr($value, 0, 512, 'UTF-8') : $value;
            }
        }
        return $safe;
    }

    private function auditRequestData($post, $includeTarget = false)
    {
        if (!is_array($post)) { return array(); }
        $data = array();
        foreach (array('no_request' => 'request_id', 'dari' => 'origin_coa', 'ke' => 'destination_coa') as $input => $key) {
            if (isset($post[$input]) && is_scalar($post[$input])) { $data[$key] = $post[$input]; }
        }
        $amount = $post['transaksi'] ?? ($post['rupiah'] ?? ($post['nilai'] ?? null));
        if (is_scalar($amount)) { $data['amount'] = str_replace(',', '', (string) $amount); }
        $date = $post['tgl'] ?? ($post['tgl_request'] ?? null);
        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $data['date'] = $date; }
        if (isset($post['jenis_transaksi']) && is_scalar($post['jenis_transaksi'])) {
            $data['transaction_type'] = $post['jenis_transaksi'];
        }
        if ($includeTarget) {
            if (isset($post['target_accounting']) && is_string($post['target_accounting']) && in_array($post['target_accounting'], self::$VALID_TARGET_ACCOUNTING, true)) {
                $data['target_accounting'] = $post['target_accounting'];
            }
            if (isset($post['matauang'])) { $data['currency'] = $post['matauang']; }
        }
        return $this->auditSafeData($data);
    }

    private function auditObserve($result, $connection = null)
    {
        $connection = $connection ?: $this->db;
        $error = $connection->error();
        $this->auditQueriesOk = $this->auditQueriesOk && $result !== false && empty($error['code']);
        if ($result === false) { throw new RuntimeException('Mutasi query failed'); }
        return $result;
    }

    private function auditCommit()
    {
        if (!$this->auditQueriesOk || !$this->db->trans_status() || !$this->db->trans_commit()) {
            $this->db->trans_rollback(); return false;
        }
        return true;
    }

    private function auditFailure($reason, $message)
    {
        $this->completeAudit('Proses mutasi gagal', 0, array('reason' => $reason));
        echo json_encode(array('status' => 2, 'pesan' => $message));
    }

    private function auditInputValid($post, $keys)
    {
        if (!is_array($post)) { return false; }
        foreach ($keys as $key) {
            if (!isset($post[$key]) || !is_scalar($post[$key]) || trim((string) $post[$key]) === '') { return false; }
        }
        return true;
    }

    // Multi Accounting Target - Whitelist & Mapping
    private static $VALID_TARGET_ACCOUNTING = [
        'accounting_stm',
        'accounting_vuca',
        'accounting_sustain'
    ];

    private static $TARGET_LABELS = [
        'accounting_stm'     => 'STM',
        'accounting_vuca'    => 'VUCA',
        'accounting_sustain' => 'SUSTAIN',
    ];

    private static $TARGET_DB_MAP = [
        'accounting_stm'     => DBACC_STM,
        'accounting_vuca'    => DBACC_VUCA,
        'accounting_sustain' => DBACC_SUSTAIN,
    ];

    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('Request_mutasi/Request_mutasi_model', 'All/All_model', 'Jurnal_nomor/Jurnal_model', 'Penerimaan/Acc_model'));
        $this->template->title('Manage Request Mutasi');
        $this->template->page_icon('fa fa-table');
        date_default_timezone_set("Asia/Bangkok");
    }

    public function index()
    {
        $this->beginAudit(__FUNCTION__, array(), array('row_count'));
        $data = $this->auditObserve($this->Request_mutasi_model->GetListDataRequest());
        $this->template->set('data', $data);
        $this->template->title('Request Mutasi');
        $this->template->render('index');
        $this->completeAudit('Membuka index mutasi', $this->auditQueriesOk ? 1 : 0, array('row_count' => count($data)));
    }

    public function create()
    {
        $this->beginAudit(__FUNCTION__, array(), array('row_count'));
        $bankQueriesOk = true;
        $getInv             = $this->auditObserve($this->db->query("SELECT * FROM tr_invoice_header"))->row();
        $Cust               = $this->auditObserve($this->db->query("SELECT a.id_customer,b.nm_customer FROM tr_invoice_header a
											INNER JOIN customer b on a.id_customer=b.id_customer GROUP BY a.id_customer"))->result();
        $bank1              = $this->Jurnal_model->get_Coa_Bank_Aja('101', $bankQueriesOk);
        $this->auditObserve($bank1);
        $pphpenjualan       = $this->Acc_model->combo_pph_penjualan();
        $this->auditObserve($pphpenjualan);
        $datacoa            = $this->Acc_model->GetCoaCombo();
        $this->auditObserve($datacoa);
        $template           = $this->Acc_model->GetTemplate();
        $this->auditObserve($template);
        $data_coa_bank      = $this->All_model->GetCoaCombo('5', " a.no_perkiraan like '1101%'");
        $this->auditObserve($data_coa_bank);
        $matauang           = $this->All_model->GetKursCombo();
        $this->auditObserve($matauang);
        $data = [
            'result'        => $getInv,
            'customer'      => $Cust,
            'bank1'         => $bank1,
            'pphpenjualan'  => $pphpenjualan,
            'datacoa'       => $datacoa,
            'template'      => $template,
            'datbank'       => $data_coa_bank,
            'matauang'      => $matauang,
        ];

        $this->template->title('Form Request Mutasi');
        $this->template->render('form', $data);
        $this->completeAudit('Membuka form mutasi', $this->auditQueriesOk && $bankQueriesOk ? 1 : 0, array('row_count' => count($Cust)));
    }

    public function save()
    {
        $post = $this->input->post();
        $this->beginAudit(__FUNCTION__, $this->auditRequestData($post, true), array('request_id', 'date', 'currency', 'amount', 'target_accounting', 'origin_coa', 'destination_coa'));
        if (!$this->auditInputValid($post, array('tgl_request', 'dari', 'ke', 'matauang', 'nilai'))) {
            $this->auditFailure('invalid_input', 'Data request mutasi tidak valid.'); return;
        }
        $tgl = $post['tgl_request']; $dari = $post['dari']; $ke = $post['ke'];
        $target_accounting = $post['target_accounting'] ?? '';
        try {
            $target = $this->_resolve_target_db($target_accounting);
            if (!$target) { $this->auditFailure('target_unavailable', 'Target Accounting tidak valid!'); return; }
            $generatorOk = true;
            $kode_mutasi = $this->Request_mutasi_model->generate_nopn($tgl, $generatorOk);
            $this->auditObserve($kode_mutasi);
            if (!$kode_mutasi || !$generatorOk || !$this->auditQueriesOk) {
                $this->auditFailure('generate_failure', 'Save Process Failed. Please Try Again...'); return;
            }
            $target_db = $target['connection']; $db_name = $target['db_name'];
            $q_bank_asal = $target_db->query('SELECT * FROM coa_master WHERE no_perkiraan=?', array($dari));
            $error = $target_db->error();
            $originOk = $q_bank_asal !== false && empty($error['code']);
            $q_bank_tujuan = $target_db->query('SELECT * FROM coa_master WHERE no_perkiraan=?', array($ke));
            $error = $target_db->error();
            if (!$originOk || !$q_bank_tujuan || !empty($error['code'])) {
                $this->auditFailure('coa_query_failure', 'Database ' . $db_name . ' tidak dapat diakses.'); return;
            }
            $bank_asal = $q_bank_asal->row(); $bank_tujuan = $q_bank_tujuan->row();
            if (!$bank_asal) { $this->auditFailure('origin_coa_not_found', "COA '$dari' tidak ditemukan di database $db_name."); return; }
            if (!$bank_tujuan) { $this->auditFailure('destination_coa_not_found', "COA '$ke' tidak ditemukan di database $db_name."); return; }
            if (!$this->db->trans_begin()) { $this->auditFailure('begin_failure', 'Save Process Failed. Please Try Again...'); return; }
            $data = array(
                'kd_mutasi' => $kode_mutasi, 'tgl_request' => date('Y-m-d', strtotime($tgl)),
                'bank_asal' => $dari, 'bank_tujuan' => $ke, 'mata_uang' => $post['matauang'],
                'target_accounting' => $target_accounting, 'nilai_request' => str_replace(',', '', $post['nilai']),
                'keterangan' => $post['keterangan'] ?? '', 'terbilang' => $post['terbilang'] ?? '',
                'nama_bank_asal' => $bank_asal->nama, 'nama_bank_tujuan' => $bank_tujuan->nama,
                'created_by' => $this->auth->user_name(), 'created_on' => date('Y-m-d H:i:s'),
            );
            $written = $this->auditObserve($this->db->insert('tr_request_mutasi', $data));
            if ($written === false || !$this->auditCommit()) {
                $this->db->trans_rollback(); $this->auditFailure('transaction_failure', 'Save Process Failed. Please Try Again...'); return;
            }
            $this->completeAudit('Menyimpan request mutasi', 1, array('request_id' => $kode_mutasi,
                'date' => $data['tgl_request'], 'currency' => $post['matauang'], 'amount' => $data['nilai_request'],
                'target_accounting' => $target_accounting, 'origin_coa' => $dari, 'destination_coa' => $ke, 'outcome' => 'saved'));
            echo json_encode(array('status' => 1, 'nomor' => $kode_mutasi, 'pesan' => 'Save Process Success. '));
        } catch (Throwable $error) {
            $this->db->trans_rollback(); $this->auditFailure('operation_failure', 'Save Process Failed. Please Try Again...');
        }
    }

    public function mutasi()
    {
        $this->beginAudit(__FUNCTION__, array(), array('row_count'));
        $data = $this->auditObserve($this->Request_mutasi_model->GetListDataMutasi());
        $this->template->title('List Mutasi');
        $this->template->set('data', $data);
        $this->template->render('mutasi');
        $this->completeAudit('Membuka mutasi mutasi', $this->auditQueriesOk ? 1 : 0, array('row_count' => count($data)));
    }

    public function approval_mutasi()
    {
        $this->beginAudit(__FUNCTION__, array(), array('row_count'));
        $data = $this->auditObserve($this->Request_mutasi_model->GetListApproval());
        $this->template->set('data', $data);
        $this->template->page_icon('fa fa-list');
        $this->template->title('List Approval Mutasi');
        $this->template->render('index_approval');
        $this->completeAudit('Membuka approval_mutasi mutasi', $this->auditQueriesOk ? 1 : 0, array('row_count' => count($data)));
    }

    public function add_mutasi($id)
    {
        $this->beginAudit(__FUNCTION__, array('request_id' => $id), array('row_count'));
        if (!is_scalar($id) || trim((string) $id) === '') { $this->completeAudit('Request mutasi tidak ditemukan', 0, array('reason' => 'invalid_input')); show_error('Request mutasi tidak ditemukan', 404); return; }
        $bankQueriesOk = true;
        $result = $this->auditObserve($this->Request_mutasi_model->GetDataApprove($id));
        if (!$result) { $this->completeAudit('Request mutasi tidak ditemukan', 0, array('reason' => 'not_found')); show_error('Request mutasi tidak ditemukan', 404); return; }
        $bank1              = $this->Jurnal_model->get_Coa_Bank_Aja('101', $bankQueriesOk);
        $this->auditObserve($bank1);
        $pphpenjualan       = $this->Acc_model->combo_pph_penjualan();
        $this->auditObserve($pphpenjualan);
        $datacoa            = $this->Acc_model->GetCoaCombo();
        $this->auditObserve($datacoa);
        $template           = $this->Acc_model->GetTemplate();
        $this->auditObserve($template);
        $data_coa_bank      = $this->All_model->GetCoaCombo('5', " a.no_perkiraan like '1101%'");
        $this->auditObserve($data_coa_bank);
        $matauang           = $this->All_model->GetKursCombo();
        $this->auditObserve($matauang);
        $data = [
            'result'        => $result,
            'bank1'         => $bank1,
            'pphpenjualan'  => $pphpenjualan,
            'datacoa'       => $datacoa,
            'template'      => $template,
            'datbank'       => $data_coa_bank,
            'matauang'      => $matauang,
        ];
        $this->template->page_icon('fa fa-plus');
        $this->template->title('Add Mutasi');
        $this->template->render('add', $data);
        $this->completeAudit('Membuka form mutasi', $this->auditQueriesOk && $bankQueriesOk ? 1 : 0, array('row_count' => count($result)));
    }

    /**
     * Simpan realisasi/aktual mutasi dari form add.php
     * Dipanggil via AJAX POST dari view add.php
     * URL: request_mutasi/save_mutasi
     */
    public function save_mutasi()
    {
        $post = $this->input->post();
        $this->beginAudit(__FUNCTION__, $this->auditRequestData($post), array('request_id', 'actual_id', 'date', 'currency', 'amount', 'rate', 'target_accounting'));
        if (!$this->auditInputValid($post, array('no_request', 'dari', 'ke', 'tgl', 'nilai', 'rupiah'))) {
            $this->auditFailure('invalid_input', 'Data mutasi tidak valid.'); return;
        }
        $no_request = $post['no_request']; $dari = $post['dari']; $ke = $post['ke'];
        $keterangan = $post['keterangan'] ?? ''; $kurs = str_replace(',', '', $post['kurs'] ?? '1');
        $tgl = $post['tgl']; $nilai_req = str_replace(',', '', $post['nilai']); $rupiah = str_replace(',', '', $post['rupiah']);
        try {
            $request = $this->auditObserve($this->db->get_where('tr_request_mutasi', array('kd_mutasi' => $no_request)))->row();
            if (!$request) { $this->auditFailure('not_found', 'Data request mutasi tidak ditemukan.'); return; }
            if (empty($request->target_accounting)) { $this->auditFailure('missing_target', 'Request asal belum memiliki Target Accounting.'); return; }
            $kode_aktual = $this->_generate_kode_aktual($tgl);
            $this->auditObserve($kode_aktual);
            if (!$kode_aktual || !$this->auditQueriesOk) { $this->auditFailure('generate_failure', 'Gagal menyimpan data mutasi.'); return; }
            if (!$this->db->trans_begin()) { $this->auditFailure('begin_failure', 'Gagal menyimpan data mutasi.'); return; }
            $data_aktual = array(
                'kd_mutasi_aktual' => $kode_aktual, 'kd_mutasi_request' => $no_request,
                'tgl_request' => $request->tgl_request, 'tgl_mutasi' => date('Y-m-d', strtotime($tgl)),
                'bank_asal' => $dari, 'bank_tujuan' => $ke,
                'nama_bank_asal' => $request->nama_bank_asal, 'nama_bank_tujuan' => $request->nama_bank_tujuan,
                'mata_uang' => $request->mata_uang, 'target_accounting' => $request->target_accounting,
                'kurs' => $kurs, 'nilai_request' => $nilai_req, 'nilai_aktual' => $rupiah, 'keterangan' => $keterangan,
                'created_by' => $this->auth->user_name(), 'created_on' => date('Y-m-d H:i:s'),
            );
            $inserted = $this->auditObserve($this->db->insert('tr_request_mutasi_aktual', $data_aktual));
            $updated = $this->auditObserve($this->db->update('tr_request_mutasi', array('status' => '1'), array('kd_mutasi' => $no_request)));
            if (!$updated || !$this->db->trans_status() || !$this->auditQueriesOk) {
                $this->db->trans_rollback(); $this->auditFailure('write_failure', 'Gagal menyimpan data mutasi.'); return;
            }
            $jurnal_ok = $this->_save_jurnal_mutasi_aktual($kode_aktual, $dari, $ke, $rupiah, $keterangan, $tgl, $request->mata_uang, $nilai_req, $request->target_accounting);
            if (!$jurnal_ok) {
                $this->db->trans_rollback(); $this->auditFailure('journal_failure', 'Gagal membuat jurnal mutasi.'); return;
            }
            if (!$this->auditCommit()) { $this->auditFailure('commit_failure', 'Gagal menyimpan data mutasi.'); return; }
            $this->completeAudit('Menyimpan realisasi mutasi dan jurnal BUM', 1, array(
                'request_id' => $no_request, 'actual_id' => $kode_aktual, 'date' => $data_aktual['tgl_mutasi'],
                'currency' => $request->mata_uang, 'amount' => $rupiah, 'rate' => $kurs,
                'target_accounting' => $request->target_accounting, 'outcome' => 'saved'));
            echo json_encode(array('status' => 1, 'nomor' => $kode_aktual, 'pesan' => 'Mutasi berhasil disimpan.'));
        } catch (Throwable $error) {
            $this->db->trans_rollback(); $this->auditFailure('operation_failure', 'Gagal menyimpan data mutasi.');
        }
    }

    private function _generate_kode_aktual($tgl)
    {
        $prefix = 'MTR-' . date('ym', strtotime($tgl));

        $row = $this->db->query(
            "SELECT MAX(kd_mutasi_aktual) AS max_id FROM tr_request_mutasi_aktual WHERE kd_mutasi_aktual LIKE ?",
            [$prefix . '%']
        )->row_array();

        $next = $row && $row['max_id'] ? ((int) substr($row['max_id'], -5) + 1) : 1;
        return $prefix . str_pad($next, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Resolve target accounting value ke database info
     * @param string $target_accounting - CI connection group name
     * @return array|false ['db_name' => string, 'connection' => CI_DB, 'group' => string]
     */
    private function _resolve_target_db($target_accounting)
    {
        if (!is_string($target_accounting) || !in_array($target_accounting, self::$VALID_TARGET_ACCOUNTING, true)) {
            return false;
        }

        $db_name = self::$TARGET_DB_MAP[$target_accounting];
        $connection = $this->load->database($target_accounting, TRUE);

        if (!$connection) {
            return false;
        }

        return [
            'db_name'    => $db_name,
            'connection' => $connection,
            'group'      => $target_accounting,
        ];
    }

    /**
     * AJAX endpoint: Return COA bank list dari database target
     * URL: request_mutasi/get_coa_by_target
     * Method: POST
     * Input: target_accounting (string)
     * Output: JSON {status: 1|2, data: [{no_perkiraan, nama}], pesan: string}
     */
    public function get_coa_by_target()
    {
        $this->beginAudit(__FUNCTION__, array(), array('target_accounting', 'row_count'));
        $target_accounting = $this->input->post('target_accounting');

        // Validate & resolve target database
        $target = $this->_resolve_target_db($target_accounting);
        if (!$target) {
            $this->completeAudit('Lookup COA mutasi gagal', 0, array('reason' => 'target_unavailable'));
            echo json_encode([
                'status' => 2,
                'pesan'  => 'Target Accounting tidak valid.'
            ]);
            return;
        }

        // Query COA bank list from target database
        $db = $target['connection'];
        $query = $db->query(
            "SELECT no_perkiraan, nama FROM coa_master WHERE no_perkiraan LIKE '1101%' ORDER BY no_perkiraan ASC"
        );

        $error = $db->error();
        if (!$query || !empty($error['code'])) {
            $this->completeAudit('Lookup COA mutasi gagal', 0, array('target_accounting' => $target_accounting, 'reason' => 'query_failure'));
            echo json_encode([
                'status' => 2,
                'pesan'  => 'Database ' . $target['db_name'] . ' tidak dapat diakses.'
            ]);
            return;
        }

        $data = $query->result_array();
        $this->completeAudit('Membaca COA mutasi', 1, array('target_accounting' => $target_accounting, 'row_count' => count($data)));

        echo json_encode([
            'status' => 1,
            'data'   => $data
        ]);
    }

    /**
     * Buat jurnal untuk realisasi mutasi aktual (debit bank tujuan, kredit bank asal)
     * Jurnal ditulis ke database target sesuai target_accounting
     */
    private function _save_jurnal_mutasi_aktual($kode_aktual, $bank_asal, $bank_tujuan, $nilai_idr, $keterangan, $tgl, $mata_uang, $nilai_valas, $target_accounting)
    {
        // Resolve target database
        $target = $this->_resolve_target_db($target_accounting);
        if (!$target) {
            return false;
        }
        $db_name = $target['db_name'];

        $tgl_jurnal = date('Y-m-d', strtotime($tgl));
        $Nomor_JV = $this->auditObserve($this->Jurnal_model->get_Nomor_Jurnal_BUM('101', $tgl_jurnal, $db_name));
        if (!$Nomor_JV || !$this->auditQueriesOk) { return false; }

        // Header jurnal
        $headerOk = $this->db->insert($db_name . '.jarh', [
            'nomor'         => $Nomor_JV,
            'tgl'           => $tgl_jurnal,
            'jml'           => $nilai_idr,
            'kd_pembayaran' => $kode_aktual,
            'kdcab'         => '101',
            'jenis_reff'    => 'BUM',
            'no_reff'       => $kode_aktual,
            'terima_dari'   => $keterangan,
            'jenis_ar'      => 'BUM',
            'note'          => $keterangan,
            'batal'         => '0',
        ]);

        if ($headerOk === false) { return false; }
        $this->auditObserve($headerOk);

        // Detail jurnal: debit bank tujuan, kredit bank asal
        $detailOk = $this->db->insert_batch($db_name . '.jurnal', [
            [
                'nomor'              => $Nomor_JV,
                'tanggal'            => $tgl_jurnal,
                'tipe'               => 'BUM',
                'no_perkiraan'       => $bank_tujuan,
                'keterangan'         => $keterangan,
                'no_reff'            => $kode_aktual,
                'debet'              => $nilai_idr,
                'kredit'             => 0,
                'nilai_valas_debet'  => $nilai_valas,
                'nilai_valas_kredit' => 0,
                'created_on'         => date('Y-m-d H:i:s'),
                'created_by'         => $this->auth->user_name(),
            ],
            [
                'nomor'              => $Nomor_JV,
                'tanggal'            => $tgl_jurnal,
                'tipe'               => 'BUM',
                'no_perkiraan'       => $bank_asal,
                'keterangan'         => $keterangan,
                'no_reff'            => $kode_aktual,
                'debet'              => 0,
                'kredit'             => $nilai_idr,
                'nilai_valas_debet'  => 0,
                'nilai_valas_kredit' => $nilai_valas,
                'created_on'         => date('Y-m-d H:i:s'),
                'created_by'         => $this->auth->user_name(),
            ],
        ]);

        if ($detailOk === false) { return false; }
        $this->auditObserve($detailOk);

        // Update counter BUM di database target dan simpan nomor jurnal ke aktual
        $counterOk = $this->db->query("UPDATE " . $db_name . ".pastibisa_tb_cabang SET nobum = nobum + 1 WHERE nocab = '101'");
        if ($counterOk === false) { return false; }
        $this->auditObserve($counterOk);
        $referenceOk = $this->db->update('tr_request_mutasi_aktual', ['jurnal' => $Nomor_JV], ['kd_mutasi_aktual' => $kode_aktual]);

        $this->auditObserve($referenceOk);
        return $referenceOk !== false && $this->auditQueriesOk && $this->db->trans_status();
    }

    public function approval($id)
    {
        $this->beginAudit(__FUNCTION__, array('request_id' => $id), array('row_count'));
        if (!is_scalar($id) || trim((string) $id) === '') { $this->completeAudit('Request mutasi tidak ditemukan', 0, array('reason' => 'invalid_input')); show_error('Request mutasi tidak ditemukan', 404); return; }
        $data = $this->auditObserve($this->Request_mutasi_model->GetDataApprove($id));
        if (!$data) { $this->completeAudit('Request mutasi tidak ditemukan', 0, array('reason' => 'not_found')); show_error('Request mutasi tidak ditemukan', 404); return; }
        $this->template->set('data', $data);
        $this->template->page_icon('fa fa-check');
        $this->template->title('Approval Mutasi');
        $this->template->render('approval');
        $this->completeAudit('Membuka approval mutasi', $this->auditQueriesOk ? 1 : 0, array('row_count' => count($data)));
    }

    public function save_approval()
    {
        $kd_mutasi = $this->input->post('no_request');
        $this->beginAudit(__FUNCTION__, array('request_id' => $kd_mutasi));
        if (!is_scalar($kd_mutasi) || trim((string) $kd_mutasi) === '') {
            $this->auditFailure('invalid_input', 'Approve Process Failed. Please Try Again...'); return;
        }
        try {
            $source = $this->auditObserve($this->db->get_where('tr_request_mutasi', array('kd_mutasi' => $kd_mutasi)))->row();
            if (!$source) { $this->auditFailure('not_found', 'Data request mutasi tidak ditemukan.'); return; }
            $data = array('status_approve' => '1', 'approved_by' => $this->auth->user_name(), 'approved_on' => date('Y-m-d H:i:s'));
            if (!$this->db->trans_begin()) { $this->auditFailure('begin_failure', 'Approve Process Failed. Please Try Again...'); return; }
            $written = $this->auditObserve($this->db->update('tr_request_mutasi', $data, array('kd_mutasi' => $kd_mutasi)));
            if ($written === false || !$this->auditCommit()) {
                $this->db->trans_rollback(); $this->auditFailure('transaction_failure', 'Approve Process Failed. Please Try Again...'); return;
            }
            $this->completeAudit('Menyetujui request mutasi', 1, array('request_id' => $kd_mutasi, 'outcome' => 'approved'));
            echo json_encode(array('status' => 1, 'nomor' => $kd_mutasi, 'pesan' => 'Approve Process Success. '));
        } catch (Throwable $error) {
            $this->db->trans_rollback(); $this->auditFailure('operation_failure', 'Approve Process Failed. Please Try Again...');
        }
    }

    public function reject_mutasi()
    {
        $kd_mutasi = $this->input->post('no_request');
        $this->beginAudit(__FUNCTION__, array('request_id' => $kd_mutasi));
        if (!is_scalar($kd_mutasi) || trim((string) $kd_mutasi) === '') {
            $this->auditFailure('invalid_input', 'Reject Process Failed. Please Try Again...');
            return;
        }

        try {
            $source = $this->auditObserve($this->db->get_where('tr_request_mutasi', array('kd_mutasi' => $kd_mutasi)))->row();
            if (!$source) {
                $this->auditFailure('not_found', 'Data request mutasi tidak ditemukan.');
                return;
            }

            $data = array(
                'alasan'            => $this->input->post('alasan') ?? '',
                'status_approve'    => '2',
            );

            if (!$this->db->trans_begin()) {
                $this->auditFailure('begin_failure', 'Reject Process Failed. Please Try Again...');
                return;
            }

            $written = $this->auditObserve($this->db->update('tr_request_mutasi', $data, array('kd_mutasi' => $kd_mutasi)));
            if ($written === false || !$this->auditCommit()) {
                $this->db->trans_rollback();
                $this->auditFailure('transaction_failure', 'Reject Process Failed. Please Try Again...');
                return;
            }

            $this->completeAudit('Menolak request mutasi', 1, array(
                'request_id' => $kd_mutasi,
                'outcome'    => 'rejected'
            ));

            $Arr_Return = array(
                'status'    => 1,
                'nomor'     => $kd_mutasi,
                'pesan'     => 'Reject Process Success. '
            );
            echo json_encode($Arr_Return);
        } catch (Throwable $error) {
            $this->db->trans_rollback();
            $this->auditFailure('operation_failure', 'Reject Process Failed. Please Try Again...');
        }
    }

    public function index_transaksi()
    {
        $this->beginAudit(__FUNCTION__, array(), array('row_count'));
        $data = $this->auditObserve($this->Request_mutasi_model->GetListDataTransaksi());
        $this->template->set('data', $data);
        $this->template->title('Data Transaksi Bank');
        $this->template->render('index_transaksi');
        $this->completeAudit('Membuka daftar transaksi mutasi', $this->auditQueriesOk ? 1 : 0, array(
            'row_count' => is_array($data) ? count($data) : 0
        ));
    }

    public function create_transaksi()
    {
        $this->beginAudit(__FUNCTION__, array(), array('row_count'));
        $bankQueriesOk = true;
        $getInv             = $this->auditObserve($this->db->query("SELECT * FROM tr_invoice_header"))->row();
        $Cust               = $this->auditObserve($this->db->query("SELECT a.id_customer,b.nm_customer FROM tr_invoice_header a
											INNER JOIN customer b on a.id_customer=b.id_customer GROUP BY a.id_customer"))->result();
        $bank1              = $this->Jurnal_model->get_Coa_Bank_Aja('101', $bankQueriesOk);
        $this->auditObserve($bank1);
        $pphpenjualan       = $this->Acc_model->combo_pph_penjualan();
        $this->auditObserve($pphpenjualan);
        $datacoa            = $this->Acc_model->GetCoaCombo();
        $this->auditObserve($datacoa);
        $template           = $this->Acc_model->GetTemplate();
        $this->auditObserve($template);
        $data_coa_bank      = $this->All_model->GetCoaCombo('5', " a.no_perkiraan like '1101%'");
        $this->auditObserve($data_coa_bank);
        $matauang           = $this->All_model->GetKursCombo();
        $this->auditObserve($matauang);
        $data = [
            'result'        => $getInv,
            'customer'      => $Cust,
            'bank1'         => $bank1,
            'pphpenjualan'  => $pphpenjualan,
            'datacoa'       => $datacoa,
            'template'      => $template,
            'datbank'       => $data_coa_bank,
            'matauang'      => $matauang,
        ];

        $this->template->title('Form Transaksi Bank');
        $this->template->render('form_transaksi', $data);
        $this->completeAudit('Membuka form transaksi bank', ($this->auditQueriesOk && $bankQueriesOk) ? 1 : 0, array(
            'row_count' => count($data)
        ));
    }

    public function save_transaksi()
    {
        $post   = $this->input->post();
        $this->beginAudit(__FUNCTION__, $this->auditRequestData($post, true), array(
            'request_id', 'date', 'currency', 'amount', 'target_accounting', 'origin_coa', 'destination_coa', 'transaction_type'
        ));

        if (!$this->auditInputValid($post, array('tgl_request', 'dari', 'ke', 'jenis_transaksi', 'matauang', 'nilai', 'transaksi'))) {
            $this->auditFailure('invalid_input', 'Data transaksi mutasi tidak valid.');
            return;
        }

        $tgl    = $post['tgl_request'];
        $dari   = $post['dari'];
        $ke     = $post['ke'];
        $jenis  = $post['jenis_transaksi'];
        $target_accounting = isset($post['target_accounting']) ? $post['target_accounting'] : '';

        try {
            $target = $this->_resolve_target_db($target_accounting);
            if (!$target) {
                $this->auditFailure('target_unavailable', 'Target Accounting tidak valid!');
                return;
            }

            $generatorOk = true;
            if ($jenis == 'keluar') {
                $kode_mutasi = $this->Request_mutasi_model->generate_notr($tgl, $generatorOk);
            } else {
                $kode_mutasi = $this->Request_mutasi_model->generate_nokm($tgl, $generatorOk);
            }
            $this->auditObserve($kode_mutasi);
            if (!$kode_mutasi || !$generatorOk || !$this->auditQueriesOk) {
                $this->auditFailure('generate_failure', 'Save Process Failed. Please Try Again...');
                return;
            }

            // Query COA validation dari target database
            $target_db = $target['connection'];
            $q_bank_asal2   = $target_db->query("SELECT * FROM coa_master WHERE no_perkiraan=?", [$dari]);
            $error = $target_db->error();
            $originOk = $q_bank_asal2 !== false && empty($error['code']);

            $q_bank_tujuan2 = $target_db->query("SELECT * FROM coa_master WHERE no_perkiraan=?", [$ke]);
            $error = $target_db->error();
            if (!$originOk || !$q_bank_tujuan2 || !empty($error['code'])) {
                $this->auditFailure('coa_query_failure', 'Database ' . $target['db_name'] . ' tidak dapat diakses.');
                return;
            }

            $bank_asal   = $q_bank_asal2->row();
            $bank_tujuan = $q_bank_tujuan2->row();

            if (!$bank_asal) {
                $this->auditFailure('origin_coa_not_found', "COA '$dari' tidak ditemukan di database " . $target['db_name'] . ".");
                return;
            }
            if (!$bank_tujuan) {
                $this->auditFailure('destination_coa_not_found', "COA '$ke' tidak ditemukan di database " . $target['db_name'] . ".");
                return;
            }

            if (!$this->db->trans_begin()) {
                $this->auditFailure('begin_failure', 'Save Process Failed. Please Try Again...');
                return;
            }

            $data = array(
                'kd_mutasi'         => $kode_mutasi,
                'tgl_request'       => date('Y-m-d', strtotime($post['tgl_request'])),
                'bank_asal'         => $dari,
                'bank_tujuan'       => $ke,
                'mata_uang'         => $post['matauang'],
                'target_accounting' => $target_accounting,
                'kurs'              => $post['kurs'] ?? 1,
                'nilai'             => str_replace(",", "", (string) $post['nilai']),
                'transaksi'         => str_replace(",", "", (string) $post['transaksi']),
                'keterangan'        => $post['keterangan'] ?? '',
                'terbilang'         => $post['terbilang'] ?? '',
                'nama_bank_asal'    => $bank_asal->nama,
                'nama_bank_tujuan'  => $bank_tujuan->nama,
                'created_by'        => $this->auth->user_name(),
                'created_on'        => date('Y-m-d H:i:s'),
                'jenis_transaksi'   => $jenis,
            );
            $written = $this->auditObserve($this->db->insert('tr_request_mutasi_admin', $data));
            if ($written === false || !$this->db->trans_status() || !$this->auditQueriesOk) {
                $this->db->trans_rollback();
                $this->auditFailure('transaction_failure', 'Save Process Failed. Please Try Again...');
                return;
            }

            if ($jenis == 'keluar') {
                $jurnal_status = $this->save_jurnal_BUK($kode_mutasi);
            } elseif ($jenis == 'terima') {
                $jurnal_status = $this->save_jurnal_BUM($kode_mutasi);
            } else {
                $jurnal_status = true; // jenis lain tidak butuh jurnal
            }

            if (!$jurnal_status) {
                $this->db->trans_rollback();
                $this->auditFailure('journal_failure', 'Jurnal Save Failed. Transaction has been rolled back.');
                return;
            }

            if (!$this->auditCommit()) {
                $this->auditFailure('commit_failure', 'Save Process Failed. Please Try Again...');
                return;
            }

            $this->completeAudit('Menyimpan transaksi mutasi dan jurnal', 1, array(
                'request_id'        => $kode_mutasi,
                'date'              => $data['tgl_request'],
                'currency'          => $post['matauang'],
                'amount'            => $data['transaksi'],
                'target_accounting' => $target_accounting,
                'origin_coa'        => $dari,
                'destination_coa'   => $ke,
                'transaction_type'  => $jenis,
                'outcome'           => 'saved'
            ));

            $Arr_Return = array(
                'status'    => 1,
                'nomor'     => $kode_mutasi,
                'pesan'     => 'Save Process Success.'
            );
            echo json_encode($Arr_Return);
        } catch (Throwable $error) {
            $this->db->trans_rollback();
            $this->auditFailure('operation_failure', 'Save Process Failed. Please Try Again...');
        }
    }

    public function save_jurnal_BUM($kode_mutasi)
    {
        $startedAudit = $this->beginAudit(__FUNCTION__, array('request_id' => $kode_mutasi), array('request_id', 'journal_number', 'target_accounting', 'amount'));
        try {
            $jurnal = $this->auditObserve($this->db->get_where('tr_request_mutasi_admin', array('kd_mutasi' => $kode_mutasi)))->row();
            if (!$jurnal) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUM mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'not_found')); }
                return false;
            }

            // Resolve target database dari record
            $target = $this->_resolve_target_db($jurnal->target_accounting);
            if (!$target) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUM mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'target_unavailable')); }
                return false;
            }
            $db_name = $target['db_name'];

            $Nomor_JV = $this->auditObserve($this->Jurnal_model->get_Nomor_Jurnal_BUM('101', $jurnal->tgl_request, $db_name));
            if (!$Nomor_JV || !$this->auditQueriesOk) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUM mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'journal_number_failure')); }
                return false;
            }

            // Insert ke tabel header jurnal (target database)
            $headerOk = $this->db->insert($db_name . '.jarh', [
                'nomor'         => $Nomor_JV,
                'tgl'           => $jurnal->tgl_request,
                'jml'           => $jurnal->transaksi,
                'kd_pembayaran' => $kode_mutasi,
                'kdcab'         => '101',
                'jenis_reff'    => 'BUM',
                'no_reff'       => $kode_mutasi,
                'terima_dari'   => $jurnal->keterangan,
                'jenis_ar'      => 'BUM',
                'note'          => $jurnal->keterangan,
                'batal'         => '0'
            ]);
            if ($headerOk === false) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUM mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'header_insert_failure')); }
                return false;
            }
            $this->auditObserve($headerOk);

            // Data untuk jurnal debit dan kredit
            $det_Jurnaltes = [
                [
                    'nomor'                 => $Nomor_JV,
                    'tanggal'               => $jurnal->tgl_request,
                    'tipe'                  => 'BUM',
                    'no_perkiraan'          => $jurnal->bank_tujuan,
                    'keterangan'            => $jurnal->keterangan,
                    'no_reff'               => $kode_mutasi,
                    'debet'                 => $jurnal->transaksi,
                    'kredit'                => 0,
                    'nilai_valas_debet'     => $jurnal->nilai,
                    'nilai_valas_kredit'    => 0,
                    'created_on'            => date('Y-m-d H:i:s'),
                    'created_by'            => $this->auth->user_name(),
                ],
                [
                    'nomor'                 => $Nomor_JV,
                    'tanggal'               => $jurnal->tgl_request,
                    'tipe'                  => 'BUM',
                    'no_perkiraan'          => $jurnal->bank_asal,
                    'keterangan'            => $jurnal->keterangan,
                    'no_reff'               => $kode_mutasi,
                    'debet'                 => 0,
                    'kredit'                => $jurnal->transaksi,
                    'nilai_valas_debet'     => 0,
                    'nilai_valas_kredit'    => $jurnal->nilai,
                    'created_on'            => date('Y-m-d H:i:s'),
                    'created_by'            => $this->auth->user_name(),
                ]
            ];

            // Insert batch ke jurnal (target database)
            $detailOk = $this->db->insert_batch($db_name . '.jurnal', $det_Jurnaltes);
            if ($detailOk === false) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUM mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'detail_insert_failure')); }
                return false;
            }
            $this->auditObserve($detailOk);

            // Update nomor BUM di tabel cabang (target database)
            $counterOk = $this->db->query("UPDATE " . $db_name . ".pastibisa_tb_cabang SET nobum = nobum + 1 WHERE nocab = '101'");
            if ($counterOk === false) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUM mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'counter_update_failure')); }
                return false;
            }
            $this->auditObserve($counterOk);

            // Update jurnal1 di tr_request_mutasi_admin
            $refOk = $this->db->update('tr_request_mutasi_admin', array('jurnal1' => $Nomor_JV), array('kd_mutasi' => $kode_mutasi));
            if ($refOk === false) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUM mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'reference_update_failure')); }
                return false;
            }
            $this->auditObserve($refOk);

            $success = $this->auditQueriesOk && $this->db->trans_status();
            if ($startedAudit) {
                if ($success) {
                    $this->completeAudit('Menyimpan jurnal BUM mutasi', 1, array(
                        'request_id'        => $kode_mutasi,
                        'journal_number'    => $Nomor_JV,
                        'target_accounting' => $jurnal->target_accounting,
                        'amount'            => $jurnal->transaksi,
                        'outcome'           => 'saved'
                    ));
                } else {
                    $this->completeAudit('Simpan jurnal BUM mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'query_error'));
                }
            }
            return $success;
        } catch (Throwable $error) {
            if ($startedAudit) {
                $this->completeAudit('Simpan jurnal BUM mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'operation_failure'));
            }
            return false;
        }
    }

    public function save_jurnal_BUK($kode_mutasi)
    {
        $startedAudit = $this->beginAudit(__FUNCTION__, array('request_id' => $kode_mutasi), array('request_id', 'journal_number', 'target_accounting', 'amount'));
        try {
            $jurnal = $this->auditObserve($this->db->get_where('tr_request_mutasi_admin', array('kd_mutasi' => $kode_mutasi)))->row();
            if (!$jurnal) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUK mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'not_found')); }
                return false;
            }

            // Resolve target accounting database
            $target = $this->_resolve_target_db($jurnal->target_accounting);
            if (!$target) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUK mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'target_unavailable')); }
                return false;
            }
            $db_name = $target['db_name'];

            $Nomor_JV = $this->auditObserve($this->Jurnal_model->get_Nomor_Jurnal_BUK2('101', $jurnal->tgl_request, $db_name));
            if (!$Nomor_JV || !$this->auditQueriesOk) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUK mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'journal_number_failure')); }
                return false;
            }

            $nokir_debet = ($jurnal->jenis_transaksi == 'bank') ? '1112-01-01' : $jurnal->bank_asal;

            // Insert ke tabel header jurnal (target database)
            $headerOk = $this->db->insert($db_name . '.japh', [
                'nomor'         => $Nomor_JV,
                'tgl'           => $jurnal->tgl_request,
                'jml'           => $jurnal->transaksi,
                'kdcab'         => '101',
                'jenis_reff'    => 'BUK',
                'no_reff'       => $kode_mutasi,
                'bayar_kepada'  => $jurnal->bank_tujuan,
                'jenis_ap'      => 'BUK',
                'note'          => $jurnal->keterangan,
                'batal'         => '0',
                'user_id'       => method_exists($this->auth, 'user_id') ? $this->auth->user_id() : 1,
            ]);
            if ($headerOk === false) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUK mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'header_insert_failure')); }
                return false;
            }
            $this->auditObserve($headerOk);

            // Data jurnal debit dan kredit
            $det_Jurnaltes = [
                [
                    'nomor'                 => $Nomor_JV,
                    'tanggal'               => $jurnal->tgl_request,
                    'tipe'                  => 'BUK',
                    'no_perkiraan'          => $nokir_debet,
                    'keterangan'            => $jurnal->keterangan,
                    'no_reff'               => $kode_mutasi,
                    'debet'                 => $jurnal->transaksi,
                    'kredit'                => 0,
                    'nilai_valas_debet'     => 0,
                    'nilai_valas_kredit'    => $jurnal->nilai,
                ],
                [
                    'nomor'                 => $Nomor_JV,
                    'tanggal'               => $jurnal->tgl_request,
                    'tipe'                  => 'BUK',
                    'no_perkiraan'          => $jurnal->bank_tujuan,
                    'keterangan'            => $jurnal->keterangan,
                    'no_reff'               => $kode_mutasi,
                    'debet'                 => 0,
                    'kredit'                => $jurnal->transaksi,
                    'nilai_valas_debet'     => $jurnal->nilai,
                    'nilai_valas_kredit'    => 0,
                ]
            ];

            // Insert batch ke jurnal (target database)
            $detailOk = $this->db->insert_batch($db_name . '.jurnal', $det_Jurnaltes);
            if ($detailOk === false) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUK mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'detail_insert_failure')); }
                return false;
            }
            $this->auditObserve($detailOk);

            // Update nomor BUK di tabel cabang (target database) dan jurnal2 di mutasi admin
            $counterOk = $this->db->query("UPDATE " . $db_name . ".pastibisa_tb_cabang SET nobuk = nobuk + 1 WHERE nocab = '101'");
            if ($counterOk === false) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUK mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'counter_update_failure')); }
                return false;
            }
            $this->auditObserve($counterOk);

            $refOk = $this->db->update('tr_request_mutasi_admin', array('jurnal2' => $Nomor_JV), array('kd_mutasi' => $kode_mutasi));
            if ($refOk === false) {
                if ($startedAudit) { $this->completeAudit('Simpan jurnal BUK mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'reference_update_failure')); }
                return false;
            }
            $this->auditObserve($refOk);

            $success = $this->auditQueriesOk && $this->db->trans_status();
            if ($startedAudit) {
                if ($success) {
                    $this->completeAudit('Menyimpan jurnal BUK mutasi', 1, array(
                        'request_id'        => $kode_mutasi,
                        'journal_number'    => $Nomor_JV,
                        'target_accounting' => $jurnal->target_accounting,
                        'amount'            => $jurnal->transaksi,
                        'outcome'           => 'saved'
                    ));
                } else {
                    $this->completeAudit('Simpan jurnal BUK mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'query_error'));
                }
            }
            return $success;
        } catch (Throwable $error) {
            if ($startedAudit) {
                $this->completeAudit('Simpan jurnal BUK mutasi gagal', 0, array('request_id' => $kode_mutasi, 'reason' => 'operation_failure'));
            }
            return false;
        }
    }


    /**
     * Printout untuk request mutasi (sebelum realisasi)
     * URL: request_mutasi/printout/{kd_mutasi}
     */
    public function printout($kd_mutasi)
    {
        $this->beginAudit(__FUNCTION__, array('request_id' => $kd_mutasi));
        if (!is_scalar($kd_mutasi) || trim((string) $kd_mutasi) === '') {
            $this->completeAudit('Cetak request mutasi gagal', 0, array('reason' => 'invalid_input'));
            show_404();
            return;
        }
        $data = $this->auditObserve($this->db->get_where('tr_request_mutasi', ['kd_mutasi' => $kd_mutasi]))->row();
        if (!$data) {
            $this->completeAudit('Cetak request mutasi gagal', 0, array('request_id' => $kd_mutasi, 'reason' => 'not_found'));
            show_404();
            return;
        }

        $this->load->view('printout', ['data' => $data]);
        $this->completeAudit('Mencetak request mutasi', $this->auditQueriesOk ? 1 : 0, array(
            'request_id' => $kd_mutasi,
            'outcome'    => 'rendered'
        ));
    }

    /**
     * Printout untuk realisasi/aktual mutasi
     * URL: request_mutasi/printout_mutasi/{kd_mutasi_aktual}
     */
    public function printout_mutasi($kd_mutasi_aktual)
    {
        $this->beginAudit(__FUNCTION__, array('actual_id' => $kd_mutasi_aktual), array('actual_id', 'request_id'));
        if (!is_scalar($kd_mutasi_aktual) || trim((string) $kd_mutasi_aktual) === '') {
            $this->completeAudit('Cetak mutasi aktual gagal', 0, array('reason' => 'invalid_input'));
            show_404();
            return;
        }
        $data = $this->auditObserve($this->db->get_where('tr_request_mutasi_aktual', ['kd_mutasi_aktual' => $kd_mutasi_aktual]))->row();
        if (!$data) {
            $this->completeAudit('Cetak mutasi aktual gagal', 0, array('actual_id' => $kd_mutasi_aktual, 'reason' => 'not_found'));
            show_404();
            return;
        }

        // Ambil data request asal untuk info tambahan
        $reqId = $data->kd_mutasi_request ?? null;
        $request = null;
        if ($reqId) {
            $request = $this->auditObserve($this->db->get_where('tr_request_mutasi', ['kd_mutasi' => $reqId]))->row();
        }

        $this->load->view('print_mutasi', [
            'data'    => $data,
            'request' => $request,
        ]);
        $this->completeAudit('Mencetak mutasi aktual', $this->auditQueriesOk ? 1 : 0, array(
            'actual_id'  => $kd_mutasi_aktual,
            'request_id' => $reqId,
            'outcome'    => 'rendered'
        ));
    }

    /**
     * Printout untuk transaksi bank (keluar/masuk)
     * URL: request_mutasi/printout_transaksi/{kd_mutasi}
     */
    public function printout_transaksi($kd_mutasi)
    {
        $this->beginAudit(__FUNCTION__, array('request_id' => $kd_mutasi));
        if (!is_scalar($kd_mutasi) || trim((string) $kd_mutasi) === '') {
            $this->completeAudit('Cetak transaksi mutasi gagal', 0, array('reason' => 'invalid_input'));
            show_404();
            return;
        }
        $data = $this->auditObserve($this->db->get_where('tr_request_mutasi_admin', ['kd_mutasi' => $kd_mutasi]))->row();
        if (!$data) {
            $this->completeAudit('Cetak transaksi mutasi gagal', 0, array('request_id' => $kd_mutasi, 'reason' => 'not_found'));
            show_404();
            return;
        }

        $this->load->view('print_transaksi', ['data' => $data]);
        $this->completeAudit('Mencetak transaksi mutasi', $this->auditQueriesOk ? 1 : 0, array(
            'request_id' => $kd_mutasi,
            'outcome'    => 'rendered'
        ));
    }

    // fungsi fungsi yang dipake di View
    public function terbilang()
    {
        $this->beginAudit(__FUNCTION__, array(), array('amount', 'currency'));
        $nilai = $_GET['nilai'] ?? '';
        $kode = $_GET['matauang'] ?? '';
        $terbilang = function_exists('ynz_terbilang') ? ynz_terbilang($nilai) : '';
        $terbilang_mata_uang = $this->getMataUangByKode($kode);
        $mata_uang = strtoupper((string) $terbilang_mata_uang);

        $amount = str_replace(',', '', (string) $nilai);
        $this->completeAudit('Membaca terbilang nominal mutasi', 1, array(
            'amount'   => is_numeric($amount) ? $amount : null,
            'currency' => (is_string($kode) && preg_match('/^[A-Z]{3}$/i', $kode)) ? strtoupper($kode) : null,
            'outcome'  => 'calculated'
        ));

        echo "$terbilang $mata_uang";
    }

    function getMataUangByKode($kode = null)
    {
        $currencyCode = (is_string($kode) && preg_match('/^[A-Z0-9_-]{1,20}$/i', trim($kode))) ? strtoupper(trim($kode)) : null;
        $currency = (is_string($currencyCode) && preg_match('/^[A-Z]{3}$/', $currencyCode)) ? $currencyCode : null;
        $startedAudit = $this->beginAudit(__FUNCTION__, array(
            'currency' => $currency
        ), array('currency', 'outcome'));

        if (empty($kode)) {
            if ($startedAudit) {
                $this->completeAudit('Membaca kode mata uang', 0, array(
                    'currency' => null,
                    'outcome'  => 'empty_code'
                ));
            }
            return "Kode mata uang tidak boleh kosong!";
        }

        $query = $this->db->select('mata_uang')
            ->from('mata_uang')
            ->where('kode', $kode)
            ->get();
        $this->auditObserve($query);

        if (!$this->auditQueriesOk) {
            if ($startedAudit) {
                $this->completeAudit('Membaca kode mata uang', 0, array(
                    'currency' => $currency,
                    'outcome'  => 'query_error'
                ));
            }
            return "Tidak ditemukan";
        }

        if ($query && $query->num_rows() > 0) {
            $row = $query->row();
            $namaMataUang = isset($row->mata_uang) ? $row->mata_uang : "Tidak ditemukan";
            $isFound = ($namaMataUang !== "Tidak ditemukan");
            if ($startedAudit) {
                $this->completeAudit('Membaca kode mata uang', $isFound ? 1 : 0, array(
                    'currency' => $currency,
                    'outcome'  => $isFound ? 'found' : 'not_found'
                ));
            }
            return $namaMataUang;
        } else {
            if ($startedAudit) {
                $this->completeAudit('Membaca kode mata uang', 1, array(
                    'currency' => $currency,
                    'outcome'  => 'not_found'
                ));
            }
            return "Tidak ditemukan";
        }
    }
}
