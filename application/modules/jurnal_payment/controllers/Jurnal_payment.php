<?php
defined('BASEPATH') or exit('No direct script access allowed');


class Jurnal_payment extends Admin_Controller
{
    protected $viewPermission     = 'Jurnal_Payment.View';
    protected $addPermission      = 'Jurnal_Payment.Add';
    protected $managePermission = 'Jurnal_Payment.Manage';
    protected $deletePermission = 'Jurnal_Payment.Delete';

    protected $consultant;

    //============================================= AUDIT TRAIL =============================================

    private $auditOwned = false;
    private $auditReason = null;
    private $auditData = array();

    private function auditBegin($method)
    {
        $this->auditOwned = false;
        $this->auditReason = null;
        $this->auditData = array();
        if (isset($this->load) && method_exists($this->load, 'library')) $this->load->library('Module_audit_recorder');
        // Saat dipanggil Jurnal All, event sudah dibuka di sana: controller ini tidak membuat atau menutup event.
        if (isset($this->module_audit_recorder)) {
            $this->auditOwned = (bool) $this->module_audit_recorder->begin('jurnal_payment', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'reason', 'outcome'));
        }
    }

    private function completeAudit($message, $status, $data = array())
    {
        if ($this->auditOwned) {
            $this->auditOwned = false;
            $this->module_audit_recorder->complete($message, $status, array('data' => $data + $this->auditData, 'sql' => null));
        }
    }

    private function auditId($value, $key = 'id')
    {
        if (is_scalar($value) && preg_match('/^[A-Za-z0-9.\-\/]{1,50}$/D', (string) $value)) $this->auditData[$key] = (string) $value;
    }

    /** $posting: hasil dibaca dari JSON handler; selain status/save = 1 dicatat gagal. */
    private function audited($method, $label, $run, $posting = false)
    {
        $this->auditBegin($method);
        if ($posting) {
            $this->auditData['action'] = strpos($method, 'revisi') !== false ? 'revise' : 'post';
            $this->auditId($_POST['id'] ?? null);
        }
        ob_start();
        try {
            $this->$run();
        } catch (Throwable $e) {
            ob_end_clean();
            $this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
        $output = (string) ob_get_clean();
        echo $output;
        if ($posting && $this->auditReason === null) {
            $reply = json_decode(trim($output), true);
            $flag = is_array($reply) ? ($reply['save'] ?? $reply['status'] ?? null) : null;
            if ($flag === null) $this->auditReason = 'unknown_result';
            elseif ((string) (int) $flag !== '1') $this->auditReason = 'posting_failed';
        }
        if ($this->auditReason !== null) {
            $this->completeAudit($label . ' gagal', 0, array('reason' => $this->auditReason, 'outcome' => $this->auditReason === 'permission_denied' ? 'denied' : 'failed'));
            return;
        }
        $this->completeAudit($label, 1, array('outcome' => 'success'));
    }

    /** Halaman sudah diganti Jurnal All; percobaan membukanya tetap dicatat. */
    private function auditRetired($method)
    {
        $this->auditBegin($method);
        $this->completeAudit('Percobaan membuka jurnal lama ditolak', 0, array('reason' => 'replaced_by_jurnal_all', 'outcome' => 'denied'));
    }

    public function __construct()
    {
        parent::__construct();
        $this->load->library(array('upload', 'Image_lib'));
        $this->load->model(array(
            'Jurnal_payment/Jurnal_payment_model',
            'Jurnal_payment/Jurnal_payment_nomor_model'
        ));
        $this->template->title('Jurnal_payment');
        $this->template->page_icon('fa fa-building-o');

        date_default_timezone_set('Asia/Bangkok');

        $this->consultant = $this->load->database('consultant', true);
    }

    public function index()
    {
        $this->auditRetired('index');
        show_404(); // diganti Jurnal All

        $get_no_payment_jurnal = $this->Jurnal_payment_model->get_no_payment_jurnal();
        $get_company = $this->Jurnal_payment_model->get_company();

        $data = [
            'list_no_transaksi' => $get_no_payment_jurnal,
            'list_company' => $get_company
        ];

        $this->template->set($data);
        $this->template->title('Jurnal Payment');
        $this->template->render('index');
    }

    public function add_jurnal()
    {
        $this->auditRetired('add_jurnal');
        show_404(); // diganti Jurnal All
        $id = $this->input->post('id');

        $get_jurnal = $this->db->get_where('tr_jurnal', ['id' => $id])->row();

        $this->db->select('a.*');
        $this->db->from('tr_jurnal a');
        $this->db->where('a.no_transaksi', $get_jurnal->no_transaksi);
        $this->db->where('a.jenis_transaksi', $get_jurnal->jenis_transaksi);
        $this->db->where('a.sts <>', '1');
        $get_all_jurnal = $this->db->get()->result();

        $hasil = '<input type="hidden" name="id" value="' . $id . '">';

        $hasil .= '<table class="table table-striped">';
        $hasil .= '<thead>';
        $hasil .= '<tr>';
        $hasil .= '<td class="text-center">Tanggal</td>';
        $hasil .= '<td class="text-center">Tipe</td>';
        $hasil .= '<td class="text-center">No. COA</td>';
        $hasil .= '<td class="text-center">Nama COA</td>';
        $hasil .= '<td class="text-center">Keterangan</td>';
        $hasil .= '<td class="text-center">No. Reff</td>';
        $hasil .= '<td class="text-center">Debit</td>';
        $hasil .= '<td class="text-center">Kredit</td>';
        $hasil .= '</tr>';
        $hasil .= '</thead>';
        $hasil .= '<tbody>';

        $no = 0;
        $ttl_debit = 0;
        $ttl_kredit = 0;
        foreach ($get_all_jurnal as $item) {
            // Skip baris yang debit dan kredit sama-sama 0
            if ($item->debit <= 0 && $item->kredit <= 0) {
                continue;
            }

            $no++;

            $hasil .= '<tr>';

            $hasil .= '<td class="text-center">';
            $hasil .= date('d F Y', strtotime($item->tgl_jurnal));
            $hasil .= '<input type="hidden" name="jurnal[' . $no . '][id]" value="' . $item->id . '">';
            $hasil .= '</td>';
            $hasil .= '<td class="text-center">' . $item->jenis_transaksi . '</td>';
            $hasil .= '<td class="text-center">' . $item->coa . '</td>';
            $hasil .= '<td class="text-center">' . $item->nm_coa . '</td>';
            $no_reff = $item->no_transaksi;
            $keterangan = $item->keterangan;
            if (strpos($keterangan, '{REF:') !== false) {
                preg_match('/\{REF:(.*?)\}/', $keterangan, $matches);
                if (isset($matches[1])) {
                    $no_reff = $matches[1];
                    $keterangan = trim(str_replace($matches[0], '', $keterangan));
                }
            }

            $hasil .= '<td class="text-center">';
            $hasil .= '<textarea class="form-control form-control-sm" name="jurnal[' . $no . '][keterangan]">' . $keterangan . '</textarea>';
            $hasil .= '</td>';
            $hasil .= '<td class="text-center">';
            $hasil .= $no_reff;
            $hasil .= '<input type="hidden" name="jurnal[' . $no . '][no_transaksi]">';
            $hasil .= '</td>';
            $hasil .= '<td class="text-center">';
            $hasil .= '<input type="input" class="form-control form-control-sm text-right" name="jurnal[' . $no . '][debit]" value="' . number_format($item->debit) . '" readonly>';
            $hasil .= '</td>';
            $hasil .= '<td class="text-center">';
            $hasil .= '<input type="input" class="form-control form-control-sm text-right" name="jurnal[' . $no . '][kredit]" value="' . number_format($item->kredit) . '" readonly>';
            $hasil .= '</td>';

            $hasil .= '</tr>';

            $ttl_debit += $item->debit;
            $ttl_kredit += $item->kredit;
        }

        $hasil .= '</tbody>';
        $hasil .= '<tfoot>';
        $hasil .= '<tr>';
        $hasil .= '<th class="text-right" colspan="6">Total</th>';
        $hasil .= '<td class="text-right">';
        $hasil .= '<input type="text" class="form-control form-control-sm text-right" name="ttl_debit" value="' . number_format($ttl_debit) . '" readonly>';
        $hasil .= '</td>';
        $hasil .= '<td class="text-right">';
        $hasil .= '<input type="text" class="form-control form-control-sm text-right" name="ttl_kredit" value="' . number_format($ttl_kredit) . '" readonly>';
        $hasil .= '</td>';
        $hasil .= '</tr>';
        $hasil .= '</tfoot>';
        $hasil .= '</table>';

        echo $hasil;
    }

    public function save_posting_jurnal()
    {
        $this->audited('save_posting_jurnal', 'Memposting jurnal payment', 'runSavePostingJurnal', true);
    }

    private function runSavePostingJurnal()
    {
        if (!$this->allowJournalAction()) { return; }
        $post = $this->input->post();

        try {
            if ($this->db->trans_begin() === false) { throw new RuntimeException('Gagal memulai transaksi jurnal.'); }

            $get_jurnal = $this->db->get_where('tr_jurnal', ['id' => $post['id']])->row();
            if (!$get_jurnal) {
                throw new Exception('Data Jurnal_payment tidak ditemukan');
            }
            if ($get_jurnal->jenis_transaksi === 'Payment') {
                $this->db->trans_rollback();
                require_once dirname(__DIR__, 2).'/jurnal_all/libraries/Payment_posting.php';
                try { $result = (new Payment_posting($this))->execute($post['id'] ?? 0); }
                catch (Throwable $error) { $result = ['save'=>0,'msg'=>$error->getMessage()]; }
                echo json_encode($result);
                return;
            }
            if($get_jurnal->jenis_transaksi==='Payment Hutang Petty Cash'){
                $this->db->trans_rollback();
                require_once dirname(__DIR__,2).'/jurnal_all/libraries/Jurnal_debt_posting.php';
                Jurnal_debt_posting::forwardLegacy($get_jurnal);return;
            }

            $id_company = $get_jurnal->id_company;
            $acc = $this->_get_acc_db($id_company, $get_jurnal->jenis_transaksi);

            if ($get_jurnal->jenis_transaksi == 'Invoicing') {
                $get_invoicing = $this->db->get_where('tr_invoicing', ['id' => $get_jurnal->no_transaksi])->row();
                if (!$get_invoicing) {
                    throw new Exception('Data Invoicing tidak ditemukan');
                }

                $Nomor_JV = $this->Jurnal_payment_nomor_model->get_Nomor_Jurnal_payment_Sales('101', $get_jurnal->tgl_jurnal, $id_company);

                $Bln = substr($get_jurnal->tgl_jurnal, 5, 2);
                $Thn = substr($get_jurnal->tgl_jurnal, 0, 4);

                $dataJVhead = [
                    'nomor'         => $Nomor_JV,
                    'tgl'           => $get_jurnal->tgl_jurnal,
                    'jml'           => $get_invoicing->total_akhir_jurnal,
                    'koreksi_no'    => '-',
                    'kdcab'         => '101',
                    'jenis'         => 'JV',
                    'keterangan'    => $get_jurnal->keterangan,
                    'bulan'         => $Bln,
                    'tahun'         => $Thn,
                    'user_id'       => $this->auth->user_id(),
                    'memo'          => '',
                    'tgl_jvkoreksi' => $get_jurnal->tgl_jurnal,
                    'ho_valid'      => ''
                ];

                if (!$acc->db->insert('javh', $dataJVhead)) {
                    $db_error = $acc->db->error();
                    throw new Exception('Gagal insert jurnal header. ' . ($db_error['message'] ?? ''));
                }

                $get_jurnal_all = $this->db->get_where('tr_jurnal', [
                    'no_transaksi'    => $get_jurnal->no_transaksi,
                    'jenis_transaksi' => $get_jurnal->jenis_transaksi
                ])->result();

                $details = [];
                $ids = [];
                foreach ($get_jurnal_all as $item) {
                    // Hanya insert ke tras jika debit atau kredit > 0
                    if ($item->debit > 0 || $item->kredit > 0) {
                        $no_reff = $item->no_transaksi;
                        $keterangan = $item->keterangan;
                        if (strpos($keterangan, '{REF:') !== false) {
                            preg_match('/\{REF:(.*?)\}/', $keterangan, $matches);
                            if (isset($matches[1])) {
                                $no_reff = $matches[1];
                                $keterangan = trim(str_replace($matches[0], '', $keterangan));
                            }
                        }

                        $details[] = [
                            'tipe'         => 'JV',
                            'nomor'        => $Nomor_JV,
                            'tanggal'      => $item->tgl_jurnal,
                            'no_perkiraan' => $item->coa,
                            'keterangan'   => $keterangan,
                            'no_reff'      => $no_reff,
                            'debet'        => $item->debit,
                            'kredit'       => $item->kredit,
                            'stspos'       => 1
                        ];
                    }
                    // Semua baris tetap di-update sts = 1
                    $ids[] = $item->id;
                }

                if (!empty($details)) {
                    if (!$acc->db->insert_batch('jurnal', $details)) {
                        $db_error = $acc->db->error();
                        throw new Exception('Gagal insert jurnal detail. ' . ($db_error['message'] ?? ''));
                    }
                }
                if (!empty($ids)) {
                    if (!$this->db->where_in('id', $ids)->update('tr_jurnal', ['sts' => '1'])) {
                        $db_error = $this->db->error();
                        throw new Exception('Gagal update status tr_jurnal. ' . ($db_error['message'] ?? ''));
                    }
                }

                if (!$acc->db->set('nomorJC', 'nomorJC + 1', FALSE)->where('nocab', '101')->update('pastibisa_tb_cabang')) {
                    $db_error = $acc->db->error();
                    throw new Exception('Gagal update nomorJC cabang. ' . ($db_error['message'] ?? ''));
                }

                $datapiutang = [
                    'tipe'          => 'JV',
                    'nomor'         => $Nomor_JV,
                    'tanggal'       => $get_jurnal->tgl_jurnal,
                    'no_perkiraan'  => '1104-01-01',
                    'keterangan'    => $get_jurnal->keterangan,
                    'no_reff'       => $get_invoicing->id,
                    'debet'         => $get_invoicing->total_akhir_jurnal,
                    'kredit'        => 0,
                    'id_supplier'   => $get_invoicing->id_customer,
                    'nama_supplier' => $get_invoicing->nm_customer,
                ];

                if (!$this->db->insert('tr_kartu_piutang', $datapiutang)) {
                    $db_error = $this->db->error();
                    throw new Exception('Gagal insert kartu piutang. ' . ($db_error['message'] ?? ''));
                }
            } else if ($get_jurnal->jenis_transaksi == 'Penerimaan Piutang PPH 23') {
                $this->load->model('Jurnal_payment_penerimaan/Jurnal_payment_penerimaan_nomor_model');

                $get_jurnal_detail = $this->db->get_where('tr_jurnal', [
                    'no_transaksi'    => $get_jurnal->no_transaksi,
                    'jenis_transaksi' => $get_jurnal->jenis_transaksi,
                ])->result();

                $get_pen_pph_23 = $this->db->get_where('tr_penerimaan_pph_23', ['id' => $get_jurnal->no_transaksi])->row();
                if (!$get_pen_pph_23) {
                    throw new Exception('Data Penerimaan PPH 23 tidak ditemukan');
                }

                $get_inv = $this->db->select('a.*, COALESCE(b.id_company, c.company) as id_company')
                    ->from('tr_invoicing a')
                    ->join(DBCNL . '.kons_tr_spk_penawaran b', 'b.id_spk_penawaran = a.id_spk_penawaran', 'left')
                    ->join(DBCNL . '.kons_tr_penawaran c', 'c.id_quotation = a.id_penawaran', 'left')
                    ->where('a.id', $get_pen_pph_23->id_inv)
                    ->get()
                    ->row();

                $Nomor_BUM = $this->Jurnal_payment_penerimaan_nomor_model->get_Nomor_Jurnal_payment_BUM('101', $get_inv->tanggal_invoice, $get_inv->id_company ?? '');
                $nilai     = ($get_jurnal->debit > 0) ? $get_jurnal->debit : $get_jurnal->kredit;

                $arr_insert_jarh = [
                    'nomor'       => $Nomor_BUM,
                    'tgl'         => $get_jurnal->tgl_jurnal,
                    'jml'         => $nilai,
                    'kdcab'       => '101',
                    'jenis_reff'  => 'BUM',
                    'no_reff'     => $get_inv->id,
                    'customer'    => $get_inv->nm_customer,
                    'terima_dari' => $this->auth->user_name(),
                    'jenis_ar'    => 'BUM',
                    'note'        => $get_jurnal->keterangan,
                    'user_id'     => $this->auth->user_id(),
                    'tgl_invoice' => $get_inv->tanggal_invoice,
                ];

                $arr_jurnal = [];
                foreach ($get_jurnal_detail as $item) {
                    // Hanya insert ke tras jika debit atau kredit > 0
                    if ($item->debit > 0 || $item->kredit > 0) {
                        $no_reff = $get_inv->id;
                        $keterangan = $item->keterangan;
                        if (strpos($keterangan, '{REF:') !== false) {
                            preg_match('/\{REF:(.*?)\}/', $keterangan, $matches);
                            if (isset($matches[1])) {
                                $no_reff = $matches[1];
                                $keterangan = trim(str_replace($matches[0], '', $keterangan));
                            }
                        }

                        $arr_jurnal[] = [
                            'tipe'          => 'BUM',
                            'nomor'         => $Nomor_BUM,
                            'tanggal'       => $item->tgl_jurnal,
                            'no_perkiraan'  => $item->coa,
                            'keterangan'    => $keterangan,
                            'no_reff'       => $no_reff,
                            'debet'         => $item->debit,
                            'kredit'        => $item->kredit,
                            'id_perusahaan' => $item->id_company,
                            'nm_perusahaan' => $item->nm_company,
                        ];
                    }
                }

                if (!$acc->db->insert('jarh', $arr_insert_jarh)) {
                    $db_error = $acc->db->error();
                    throw new Exception('Gagal insert jurnal header BUM. ' . ($db_error['message'] ?? ''));
                }
                if (!empty($arr_jurnal)) {
                    if (!$acc->db->insert_batch('jurnal', $arr_jurnal)) {
                        $db_error = $acc->db->error();
                        throw new Exception('Gagal insert jurnal detail BUM. ' . ($db_error['message'] ?? ''));
                    }
                }

                // Semua baris tetap di-update sts = 1
                if (!$this->db->where([
                    'no_transaksi'    => $get_jurnal->no_transaksi,
                    'jenis_transaksi' => $get_jurnal->jenis_transaksi,
                ])->update('tr_jurnal', ['sts' => '1'])) {
                    $db_error = $this->db->error();
                    throw new Exception('Gagal update status tr_jurnal PPH 23. ' . ($db_error['message'] ?? ''));
                }

                if (!$acc->db->set('nobum', 'nobum + 1', FALSE)->where('nocab', '101')->update('pastibisa_tb_cabang')) {
                    $db_error = $acc->db->error();
                    throw new Exception('Gagal update nobum cabang. ' . ($db_error['message'] ?? ''));
                }
            } else if ($get_jurnal->jenis_transaksi == 'Expense Report') {
                $get_expense = $this->db->get_where('tr_expense', ['no_doc' => $get_jurnal->no_transaksi])->row();
                if (!$get_expense) {
                    throw new Exception('Data Expense Report tidak ditemukan');
                }

                $Nomor_JV = $this->Jurnal_payment_nomor_model->get_Nomor_Jurnal_Sales('101', $get_jurnal->tgl_jurnal, $id_company);

                $Bln = substr($get_jurnal->tgl_jurnal, 5, 2);
                $Thn = substr($get_jurnal->tgl_jurnal, 0, 4);

                $get_jurnal_all = $this->db->get_where('tr_jurnal', [
                    'no_transaksi'    => $get_jurnal->no_transaksi,
                    'jenis_transaksi' => $get_jurnal->jenis_transaksi
                ])->result();

                $details = [];
                $ids = [];
                $total_debit = 0;
                foreach ($get_jurnal_all as $item) {
                    // Hanya insert ke tras jika debit atau kredit > 0
                    if ($item->debit > 0 || $item->kredit > 0) {
                        $no_reff = $item->no_transaksi;
                        $keterangan = $item->keterangan;
                        if (strpos($keterangan, '{REF:') !== false) {
                            preg_match('/\{REF:(.*?)\}/', $keterangan, $matches);
                            if (isset($matches[1])) {
                                $no_reff = $matches[1];
                                $keterangan = trim(str_replace($matches[0], '', $keterangan));
                            }
                        }

                        $details[] = [
                            'tipe'         => 'JV',
                            'nomor'        => $Nomor_JV,
                            'tanggal'      => $item->tgl_jurnal,
                            'no_perkiraan' => $item->coa,
                            'keterangan'   => $keterangan,
                            'no_reff'      => $no_reff,
                            'debet'        => $item->debit,
                            'kredit'       => $item->kredit,
                            'stspos'       => 1
                        ];

                        $total_debit += $item->debit;
                    }
                    $ids[] = $item->id;
                }

                $dataJVhead = [
                    'nomor'         => $Nomor_JV,
                    'tgl'           => $get_jurnal->tgl_jurnal,
                    'jml'           => $total_debit,
                    'koreksi_no'    => '-',
                    'kdcab'         => '101',
                    'jenis'         => 'JV',
                    'keterangan'    => $get_jurnal->keterangan,
                    'bulan'         => $Bln,
                    'tahun'         => $Thn,
                    'user_id'       => $this->auth->user_id(),
                    'memo'          => '',
                    'tgl_jvkoreksi' => $get_jurnal->tgl_jurnal,
                    'ho_valid'      => ''
                ];

                if (!$acc->db->insert('javh', $dataJVhead)) {
                    $db_error = $acc->db->error();
                    throw new Exception('Gagal insert jurnal header JV. ' . ($db_error['message'] ?? ''));
                }

                if (!empty($details)) {
                    if (!$acc->db->insert_batch('jurnal', $details)) {
                        $db_error = $acc->db->error();
                        throw new Exception('Gagal insert jurnal detail JV. ' . ($db_error['message'] ?? ''));
                    }
                }
                if (!empty($ids)) {
                    if (!$this->db->where_in('id', $ids)->update('tr_jurnal', ['sts' => '1'])) {
                        $db_error = $this->db->error();
                        throw new Exception('Gagal update status tr_jurnal. ' . ($db_error['message'] ?? ''));
                    }
                }

                if (!$acc->db->set('nomorJC', 'nomorJC + 1', FALSE)->where('nocab', '101')->update('pastibisa_tb_cabang')) {
                    $db_error = $acc->db->error();
                    throw new Exception('Gagal update nomorJC cabang. ' . ($db_error['message'] ?? ''));
                }
            } else {
                $arr_no_transaksi = array_map('trim', explode(',', $get_jurnal->no_transaksi));
                $this->db->where_in('id', $arr_no_transaksi);
                $get_payment_approve = $this->db->get('payment_approve')->num_rows();
                if ($get_payment_approve == 0) {
                    throw new Exception('Data Payment Approve tidak ditemukan');
                }

                $Nomor_JV = $this->Jurnal_payment_nomor_model->get_no_buk('101', $id_company);
                $get_jurnal_all = $this->db->get_where('tr_jurnal', [
                    'no_transaksi'    => $get_jurnal->no_transaksi,
                    'jenis_transaksi' => $get_jurnal->jenis_transaksi
                ])->result();

                $details = [];
                $ids = [];

                $total_debit = 0;
                foreach ($get_jurnal_all as $item) {
                    // Hanya insert ke tras jika debit atau kredit > 0
                    if ($item->debit > 0 || $item->kredit > 0) {
                        $no_reff = $item->no_transaksi;
                        $keterangan = $item->keterangan;
                        if (strpos($keterangan, '{REF:') !== false) {
                            preg_match('/\{REF:(.*?)\}/', $keterangan, $matches);
                            if (isset($matches[1])) {
                                $no_reff = $matches[1];
                                $keterangan = trim(str_replace($matches[0], '', $keterangan));
                            }
                        }

                        $details[] = [
                            'tipe'         => 'BUK',
                            'nomor'        => $Nomor_JV,
                            'tanggal'      => $item->tgl_jurnal,
                            'no_reff'      => $no_reff,
                            'no_perkiraan' => $item->coa,
                            'keterangan'   => $keterangan,
                            'debet'        => $item->debit,
                            'kredit'       => $item->kredit,
                        ];

                        $total_debit += $item->debit;
                    }
                    // Semua baris tetap di-update sts = 1
                    $ids[] = $item->id;
                }

                if (!empty($details)) {
                    if (!$acc->db->insert_batch('jurnal', $details)) {
                        $db_error = $acc->db->error();
                        throw new Exception('Gagal insert jurnal detail payment. ' . ($db_error['message'] ?? ''));
                    }
                }
                if (!empty($ids)) {
                    if (!$this->db->where_in('id', $ids)->update('tr_jurnal', ['sts' => '1'])) {
                        $db_error = $this->db->error();
                        throw new Exception('Gagal update status tr_jurnal payment. ' . ($db_error['message'] ?? ''));
                    }
                }

                $dataJVheader = [
                    'nomor'      => $Nomor_JV,
                    'tgl'        => $get_jurnal->tgl_jurnal,
                    'jml'        => $total_debit,
                    'kdcab'      => '101',
                    'jenis_reff' => 'BUK',
                    'no_reff'    => $get_jurnal->no_transaksi,
                    'jenis_ap'   => 'V',
                    'note'       => 'Payment ' . $get_jurnal->no_transaksi,
                    'user_id'    => $this->auth->user_name(),
                    'ho_valid'   => '',
                    'batal'      => '0'
                ];

                if (!$acc->db->insert('japh', $dataJVheader)) {
                    $db_error = $acc->db->error();
                    throw new Exception('Gagal insert jurnal header payment. ' . ($db_error['message'] ?? ''));
                }

                if (!$acc->db->set('nobuk', 'nobuk + 1', FALSE)->where('nocab', '101')->update('pastibisa_tb_cabang')) {
                    $db_error = $acc->db->error();
                    throw new Exception('Gagal update nobuk cabang. ' . ($db_error['message'] ?? ''));
                }
            }

            if ($this->db->trans_status() === FALSE) {
                throw new Exception('Transaksi database gagal');
            }

            if ($this->db->trans_commit() === false) { throw new RuntimeException('Commit jurnal gagal. Periksa status sebelum mencoba kembali.'); }
            $param = ['save' => 1, 'msg' => "SUKSES, simpan data..!!!", 'accounting_numbers'=>[['company'=>(string)($id_company ?? $get_inv->id_company ?? ''),'number'=>$Nomor_JV ?? $Nomor_BUM]]];
        } catch (Exception $e) {
            $this->db->trans_rollback();
            $param = ['save' => 0, 'msg' => "GAGAL, simpan data..!!! (" . $e->getMessage() . ")"];
        }

        echo json_encode($param);
    }

    public function get_data_jurnal()
    {
        $this->auditRetired('get_data_jurnal');
        show_404(); // diganti Jurnal All
        $this->Jurnal_payment_model->get_data_jurnal();
    }
    /**
     * Helper to get accounting database connection and name
     */
    private function _get_acc_db($id_company, $jenis_transaksi)
    {
        $db_key = '';
        $db_name = '';


        if ($jenis_transaksi == 'Invoicing') {
            if (in_array($id_company, ['1', '4'])) {
                $db_key = 'accounting_vuca';
                $db_name = DBACC_VUCA;
            } else if ($id_company == '7') {
                $db_key = 'accounting_stm';
                $db_name = DBACC_STM;
            } else {
                $db_key = 'accounting_sustain';
                $db_name = DBACC_SUST;
            }
        } else {
            // Mapping for other transactions (PPH 23, Payment, etc.)
            if (in_array($id_company, ['1', '4'])) {
                $db_key = 'accounting_vuca';
                $db_name = DBACC_VUCA;
            } else if ($id_company == '7') {
                $db_key = 'accounting_stm';
                $db_name = DBACC_STM;
            } else {
                $db_key = 'accounting_sustain';
                $db_name = DBACC_SUST;
            }
        }

        return (object)[
            'db'   => $this->load->database($db_key, TRUE),
            'name' => $db_name
        ];
    }

    public function export_jurnal()
    {
        $this->auditRetired('export_jurnal');
        show_404(); // diganti Jurnal All
        $tgl_jurnal = $this->input->get('tgl_jurnal');
        $tgl_from = '';
        $tgl_to = '';
        if (!empty($tgl_jurnal)) :
            $exp_tgl_jurnal = explode(' to ', $tgl_jurnal);
            $tgl_from = $exp_tgl_jurnal[0];
            $tgl_to = $exp_tgl_jurnal[1];
        endif;

        $no_transaksi = $this->input->get('no_transaksi');
        $company = $this->input->get('company');

        $filter = [
            'tgl_from' => $tgl_from,
            'tgl_to' => $tgl_to,
            'no_transaksi' => $no_transaksi,
            'company' => $company
        ];

        $get_data = $this->Jurnal_payment_model->get_list_jurnal($filter);

        if (empty($get_data)) {
            echo json_encode([
                'status' => 0,
                'msg' => 'Data tidak ditemukan !'
            ]);
            exit;
        }

        $data = [
            'list_jurnal' => $get_data
        ];

        $this->load->view('export_excel', $data);
    }
    private function allowJournalAction()
    {
        if ($this->input->method(true) === 'POST' && (has_permission($this->managePermission) || has_permission('Jurnal_All.Manage'))) return true;
        $this->output->set_status_header(403);
        $this->auditReason = 'permission_denied';
        echo json_encode(['status'=>0,'save'=>0,'msg'=>'Anda tidak memiliki akses untuk aksi jurnal ini.']);
        return false;
    }
}
