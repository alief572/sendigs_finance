<?php
defined('BASEPATH') or exit('No direct script access allowed');


class Jurnal extends Admin_Controller
{
    protected $viewPermission     = 'Jurnal.View';
    protected $addPermission      = 'Jurnal.Add';
    protected $managePermission = 'Jurnal.Manage';
    protected $deletePermission = 'Jurnal.Delete';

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
            $this->auditOwned = (bool) $this->module_audit_recorder->begin('jurnal', $method, array(), array('id', 'no_doc', 'action', 'row_count', 'reason', 'outcome'));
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

    public function __construct()
    {
        parent::__construct();
        $this->load->library(array('upload', 'Image_lib'));
        $this->load->model(array(
            'Jurnal/Jurnal_model',
            'Jurnal/Jurnal_nomor_model'
        ));
        $this->template->title('Jurnal');
        $this->template->page_icon('fa fa-building-o');

        date_default_timezone_set('Asia/Bangkok');

        $this->consultant = $this->load->database('consultant', true);
    }

    public function index()
    {
        $this->audited('index', 'Membuka jurnal', 'runIndex');
    }

    private function runIndex()
    {
        $this->template->title('Jurnal');
        $this->template->render('index');
    }

    public function add_jurnal()
    {
        $this->audited('add_jurnal', 'Membuka form posting jurnal', 'runAddJurnal');
    }

    private function runAddJurnal()
    {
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
            $no++;

            $hasil .= '<tr>';

            $hasil .= '<td class="text-center">';
            $hasil .= date('d F Y', strtotime($item->tgl_jurnal));
            $hasil .= '<input type="hidden" name="jurnal[' . $no . '][id]" value="' . $item->id . '">';
            $hasil .= '</td>';
            $hasil .= '<td class="text-center">' . $item->jenis_transaksi . '</td>';
            $hasil .= '<td class="text-center">' . $item->coa . '</td>';
            $hasil .= '<td class="text-center">' . $item->nm_coa . '</td>';
            $hasil .= '<td class="text-center">';
            $hasil .= '<textarea class="form-control form-control-sm" name="jurnal[' . $no . '][keterangan]">' . $item->keterangan . '</textarea>';
            $hasil .= '</td>';
            $hasil .= '<td class="text-center">';
            $hasil .= $item->no_transaksi;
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
        $this->audited('save_posting_jurnal', 'Memposting jurnal', 'runSavePostingJurnal', true);
    }

    private function runSavePostingJurnal()
    {
        $post = $this->input->post();

        try {
            $this->db->trans_begin();

            $get_jurnal = $this->db->get_where('tr_jurnal', ['id' => $post['id']])->row();
            if (!$get_jurnal) {
                throw new Exception('Data Jurnal tidak ditemukan');
            }

            $id_company = $get_jurnal->id_company;
            $acc = $this->_get_acc_db($id_company, $get_jurnal->jenis_transaksi);

            if ($get_jurnal->jenis_transaksi == 'Invoicing') {
                $get_invoicing = $this->db->get_where('tr_invoicing', ['id' => $get_jurnal->no_transaksi])->row();
                if (!$get_invoicing) {
                    throw new Exception('Data Invoicing tidak ditemukan');
                }

                $Nomor_JV = $this->Jurnal_nomor_model->get_Nomor_Jurnal_Sales('101', $get_jurnal->tgl_jurnal, $id_company);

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
                    throw new Exception('Gagal insert jurnal header');
                }

                $get_jurnal_all = $this->db->get_where('tr_jurnal', [
                    'no_transaksi'    => $get_jurnal->no_transaksi,
                    'jenis_transaksi' => $get_jurnal->jenis_transaksi
                ])->result();

                $details = [];
                $ids = [];
                foreach ($get_jurnal_all as $item) {
                    $details[] = [
                        'tipe'         => 'JV',
                        'nomor'        => $Nomor_JV,
                        'tanggal'      => $item->tgl_jurnal,
                        'no_perkiraan' => $item->coa,
                        'keterangan'   => $item->keterangan,
                        'no_reff'      => $item->no_transaksi,
                        'debet'        => $item->debit,
                        'kredit'       => $item->kredit,
                        'stspos'       => 1
                    ];
                    $ids[] = $item->id;
                }

                if (!empty($details)) {
                    if (!$acc->db->insert_batch('jurnal', $details)) {
                        throw new Exception('Gagal insert jurnal detail');
                    }
                    $this->db->where_in('id', $ids)->update('tr_jurnal', ['sts' => '1']);
                }

                $acc->db->set('nomorJC', 'nomorJC + 1', FALSE)->where('nocab', '101')->update('pastibisa_tb_cabang');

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
                    throw new Exception('Gagal insert kartu piutang');
                }
            } else if ($get_jurnal->jenis_transaksi == 'Penerimaan Piutang PPH 23') {
                $this->load->model('Jurnal_penerimaan/Jurnal_penerimaan_nomor_model');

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

                $Nomor_BUM = $this->Jurnal_penerimaan_nomor_model->get_Nomor_Jurnal_BUM('101', $get_inv->tanggal_invoice, $get_inv->id_company ?? '');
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
                    $arr_jurnal[] = [
                        'tipe'          => 'BUM',
                        'nomor'         => $Nomor_BUM,
                        'tanggal'       => $item->tgl_jurnal,
                        'no_perkiraan'  => $item->coa,
                        'keterangan'    => $item->keterangan,
                        'no_reff'       => $get_inv->id,
                        'debet'         => $item->debit,
                        'kredit'        => $item->kredit,
                        'id_perusahaan' => $item->id_company,
                        'nm_perusahaan' => $item->nm_company,
                    ];
                }

                $acc->db->insert('jarh', $arr_insert_jarh);
                $acc->db->insert_batch('jurnal', $arr_jurnal);

                $this->db->where([
                    'no_transaksi'    => $get_jurnal->no_transaksi,
                    'jenis_transaksi' => $get_jurnal->jenis_transaksi,
                ])->update('tr_jurnal', ['sts' => '1']);

                $acc->db->set('nobum', 'nobum + 1', FALSE)->where('nocab', '101')->update('pastibisa_tb_cabang');
            } else {
                $get_payment_approve = $this->db->get_where('payment_approve', ['id' => $get_jurnal->no_transaksi])->row();
                if (!$get_payment_approve) {
                    throw new Exception('Data Payment Approve tidak ditemukan');
                }

                $Nomor_JV = $this->Jurnal_nomor_model->get_no_buk('101', $id_company);
                $get_jurnal_all = $this->db->get_where('tr_jurnal', [
                    'no_transaksi'    => $get_jurnal->no_transaksi,
                    'jenis_transaksi' => $get_jurnal->jenis_transaksi
                ])->result();

                $details = [];
                $ids = [];
                foreach ($get_jurnal_all as $item) {
                    $details[] = [
                        'tipe'         => 'BUK',
                        'nomor'        => $Nomor_JV,
                        'tanggal'      => $item->tgl_jurnal,
                        'no_reff'      => $item->no_transaksi,
                        'no_perkiraan' => $item->coa,
                        'keterangan'   => $item->keterangan,
                        'debet'        => $item->debit,
                        'kredit'       => $item->kredit,
                    ];
                    $ids[] = $item->id;
                }

                if (!empty($details)) {
                    if (!$acc->db->insert_batch('jurnal', $details)) {
                        throw new Exception('Gagal insert jurnal detail payment');
                    }
                    $this->db->where_in('id', $ids)->update('tr_jurnal', ['sts' => '1']);
                }

                $dataJVheader = [
                    'nomor'      => $Nomor_JV,
                    'tgl'        => $get_jurnal->tgl_jurnal,
                    'jml'        => $get_payment_approve->jumlah,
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
                    throw new Exception('Gagal insert jurnal header payment');
                }

                $acc->db->set('nobuk', 'nobuk + 1', FALSE)->where('nocab', '101')->update('pastibisa_tb_cabang');
            }

            if ($this->db->trans_status() === FALSE) {
                throw new Exception('Transaksi database gagal');
            }

            $this->db->trans_commit();
            $param = ['save' => 1, 'msg' => "SUKSES, simpan data..!!!"];
        } catch (Exception $e) {
            $this->db->trans_rollback();
            $param = ['save' => 0, 'msg' => "GAGAL, simpan data..!!! (" . $e->getMessage() . ")"];
        }

        echo json_encode($param);
    }

    public function get_data_jurnal()
    {
        $this->audited('get_data_jurnal', 'Data jurnal', 'runGetDataJurnal');
    }

    private function runGetDataJurnal()
    {
        $this->Jurnal_model->get_data_jurnal();
    }
    /**
     * Helper to get accounting database connection and name
     */
    private function _get_acc_db($id_company, $jenis_transaksi)
    {
        $db_key = '';
        $db_name = '';


        if ($jenis_transaksi == 'Invoicing') {
            if ($id_company == '4') {
                $db_key = 'accounting_vuca';
                $db_name = DBACC_VUCA;
            } else if (in_array($id_company, ['1', '6', '7'])) {
                $db_key = 'accounting_stm';
                $db_name = DBACC_STM;
            } else {
                $db_key = 'accounting_sustain';
                $db_name = DBACC_SUST;
            }
        } else {
            // Mapping for other transactions (PPH 23, Payment, etc.)
            if ($id_company == '4') {
                $db_key = 'accounting_vuca';
                $db_name = DBACC_VUCA;
            } else if (in_array($id_company, ['1', '6', '7'])) {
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
}
