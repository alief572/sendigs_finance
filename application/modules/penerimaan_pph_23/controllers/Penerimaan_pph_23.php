<?php
defined('BASEPATH') or exit('No direct script access allowed');
require_once dirname(__DIR__, 2).'/monitoring_piutang/libraries/Piutang_aging.php';

class Penerimaan_pph_23 extends Admin_Controller
{
    protected $viewPermission = 'Penerimaan_PPH_23.View';
    protected $managePermission = 'Penerimaan_PPH_23.Manage';
    protected $addPermission = 'Penerimaan_PPH_23.Add';
    protected $deletePermission = 'Penerimaan_PPH_23.Delete';

    protected $consultant;
    protected $accounting;

    private function beginAudit($method)
    {
        if (isset($this->load) && method_exists($this->load,'library')) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder,'begin')) {
            return $this->module_audit_recorder->begin('penerimaan_pph_23',$method,array('data'=>array()),
                array('id','id_detail_penerimaan','id_alokasi_detail','selected_count','row_count','receipt_committed','journal_committed','reason','outcome'));
        }
        return false;
    }

    private function completeAudit($message,$status,$data=array())
    {
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder,'complete')) {
            return $this->module_audit_recorder->complete($message,$status,array('data'=>$data,'sql'=>null));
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

        $this->consultant = $this->load->database('consultant', true);
        $this->accounting = $this->load->database('accounting', true);
    }

    public function index()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {

        $list_company = array_map(function ($g) { return (object) ['id' => $g['id'], 'nm_company' => $g['nm_company']]; }, Piutang_aging::company_options());
        $this->template->set('list_company', $list_company);

        $this->template->title('Penerimaan PPH 23');
        $this->template->render('index');
        $this->completeAudit('Membuka penerimaan_pph_23 index',1,array('outcome'=>'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Membuka penerimaan_pph_23 gagal',0,array('reason'=>'query_failed','outcome'=>'failed'));
            throw $e;
        }
    }

    public function add($id_penerimaan_piutang)
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {

        $consultingDetail=$this->db->get_where('tr_penerimaan_piutang_detail',array('id'=>$id_penerimaan_piutang))->row_array();
        if((int)($consultingDetail['consulting_version']??0)===3){$this->completeAudit('PPh sudah dicatat pada penerimaan versi baru',1,array('outcome'=>'already_recognized'));echo '<div class="alert alert-info">PPh aktual invoice ini sudah dicatat pada jurnal penerimaan; tidak memerlukan jurnal pengakuan PPh kedua.</div>';return;}

        $this->db->select('a.*, b.print_keterangan, b.nm_project, b.id_penawaran, b.tipe_invoice, b.total_nominal, b.id_detail_plan_tagih, b.id_spk_penawaran, b.pph_jurnal');
        $this->db->from('tr_penerimaan_piutang_detail a');
        $this->db->join('tr_invoicing b', 'b.id = a.id_inv');
        $this->db->join('tr_penerimaan_piutang c', 'c.no_surat = a.id_header');
        $this->db->where('c.pph23_dipotong', 'Y');
        $this->db->where('a.id', $id_penerimaan_piutang);
        $get_data_penerimaan = $this->db->get()->row_array();

        if (!$get_data_penerimaan) { $this->completeAudit('Penerimaan PPh tidak ditemukan',0,array('reason'=>'not_found','outcome'=>'rejected')); echo '<div class="alert alert-info">Data penerimaan tidak ditemukan.</div>'; return; }

        if (empty($get_data_penerimaan['id_alokasi'])) {
            if (!empty($get_data_penerimaan['id_spk_penawaran'])) {
                $get_plan_tagih_detail = $this->db->get_where('kons_tr_plan_tagih_detail', ['id' => $get_data_penerimaan['id_detail_plan_tagih']])->row();

                $get_spk_penawaran = $this->consultant->select('a.*, b.nm_paket')
                    ->from('kons_tr_spk_penawaran a')
                    ->join('kons_master_konsultasi_header b', 'b.id_konsultasi_h = a.id_project', 'left')
                    ->where('a.id_spk_penawaran', $get_plan_tagih_detail->id_spk_penawaran ?? '')
                    ->get()
                    ->row();

                $get_data_penerimaan['nm_customer'] = $get_spk_penawaran->nm_customer ?? '-';
                $get_data_penerimaan['nm_project'] = $get_spk_penawaran->nm_paket ?? '-';
                $get_data_penerimaan['print_keterangan'] = $get_plan_tagih_detail->desc_payment ?? '-';
            } else {
                $get_penawaran_non_kons = $this->consultant->select('a.*')
                    ->from('kons_tr_penawaran_non_konsultasi a')
                    ->where('a.id_penawaran', $get_data_penerimaan['id_penawaran'])
                    ->get()
                    ->row();

                $get_data_penerimaan['nm_customer'] = $get_penawaran_non_kons->nm_customer ?? '-';
                $get_data_penerimaan['nm_project'] = $get_penawaran_non_kons->keterangan_penawaran ?? '-';
                $get_data_penerimaan['print_keterangan'] = $get_penawaran_non_kons->keterangan_penawaran ?? '-';
            }
        }

        // Selalu prioritaskan nilai PPh dari pph_jurnal di tr_invoicing
        $pph_jurnal = isset($get_data_penerimaan['pph_jurnal']) ? (float) $get_data_penerimaan['pph_jurnal'] : 0;
        if ($pph_jurnal > 0) {
            $get_data_penerimaan['pph23'] = $pph_jurnal;
        } else if ($get_data_penerimaan['pph23'] == 0) {
            // Fallback untuk data lama yang pph_jurnal kosong
            if ($get_data_penerimaan['tipe_invoice'] == '1') {
                $get_data_penerimaan['pph23'] = $get_data_penerimaan['total_nominal'] * 0.5 / 100;
            } else {
                $get_data_penerimaan['pph23'] = $get_data_penerimaan['total_nominal'] * 2 / 100;
            }
        }

        $tipe_invoice = (!empty($get_data_penerimaan['tipe_invoice'])) ? $get_data_penerimaan['tipe_invoice'] : '';
        $coa_pph = ($tipe_invoice == '1') ? '1106-01-05' : '1106-01-02';
        $arr_coa_jurnal = [$coa_pph, '1102-01-01'];

        $this->accounting->select('a.no_perkiraan, a.nama as nm_coa');
        $this->accounting->from('coa_master a');
        $this->accounting->where_in('a.no_perkiraan', $arr_coa_jurnal);
        $get_coa_jurnal = $this->accounting->get()->result_array();

        $this->consultant->select('a.id, a.nm_company');
        $this->consultant->from('kons_tr_company a');
        $this->consultant->join('kons_tr_penawaran b', 'b.company = a.id');
        $this->consultant->where('b.id_quotation', $get_data_penerimaan['id_penawaran']);
        $get_company = $this->consultant->get()->row_array();

        $id_company = (!empty($get_company)) ? $get_company['id'] : '';
        $nm_company = (!empty($get_company)) ? $get_company['nm_company'] : '';

        $data = [
            'id_detail_penerimaan' => $id_penerimaan_piutang,
            'id_company' => $id_company,
            'nm_company' => $nm_company
        ];

        $this->template->set('data_penerimaan', $get_data_penerimaan);
        $this->template->set('data_coa_jurnal', $get_coa_jurnal);
        $this->template->set($data);
        $this->template->title('Penerimaan PPH 23');
        $this->template->render('add');
        $this->completeAudit('Membuka penerimaan_pph_23 add',1,array('outcome'=>'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Membuka penerimaan_pph_23 gagal',0,array('reason'=>'query_failed','outcome'=>'failed'));
            throw $e;
        }
    }

    public function save_penerimaan_pph_23()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->addPermission);
        $receiptCommitted=false; $journalCommitted=false; $started=false; $auditReason='query_failed';
        try {
        $post = $this->input->post();

        require_once dirname(__DIR__,2).'/invoicing/libraries/Invoice_consulting.php';
        $consultingId=$post['id_detail_penerimaan']??null;$invoiceId=$post['no_invoice']??null;
        if(!is_scalar($consultingId)||!is_scalar($invoiceId)||trim((string)$consultingId)===''||trim((string)$invoiceId)===''){$this->completeAudit('Simpan PPh ditolak',0,array('reason'=>'invalid_id','outcome'=>'rejected'));echo json_encode(array('status'=>0,'msg'=>'ID penerimaan tidak valid.'));return;}
        $consultingDetail=$this->db->get_where('tr_penerimaan_piutang_detail',array('id'=>$consultingId))->row_array();
        $consultingInvoice=$this->db->get_where('tr_invoicing',array('id'=>$invoiceId))->row_array();
        if((int)($consultingDetail['consulting_version']??0)===3 || Invoice_consulting::is_snapshot_invoice($consultingInvoice)){
            $this->completeAudit('Simpan PPh ditolak',0,array('reason'=>'already_recognized','outcome'=>'rejected'));
            echo json_encode(array('status'=>0,'msg'=>'PPh aktual sudah dicatat pada jurnal penerimaan; jurnal pengakuan kedua tidak diperbolehkan.'));return;
        }

        if (!$consultingDetail || !$consultingInvoice || (string)($consultingDetail['id_inv']??'')!==(string)$invoiceId) {
            $this->completeAudit('Simpan PPh ditolak',0,array('reason'=>'not_found','outcome'=>'rejected'));
            echo json_encode(array('status'=>0,'msg'=>'Penerimaan atau invoice tidak sesuai.')); return;
        }
        if ((int)($consultingDetail['sts_pph_23']??0)===1) {
            $this->completeAudit('Simpan PPh ditolak',0,array('reason'=>'already_processed','outcome'=>'rejected'));
            echo json_encode(array('status'=>0,'msg'=>'Penerimaan PPh sudah diproses.')); return;
        }
        foreach (array('id_customer','customer','project','keterangan_invoice','nilai_pph','nilai_setor') as $field) {
            if (!isset($post[$field]) || !is_scalar($post[$field])) {
                $this->completeAudit('Simpan PPh ditolak',0,array('reason'=>'invalid_input','outcome'=>'rejected'));
                echo json_encode(array('status'=>0,'msg'=>'Input penerimaan PPh tidak valid.')); return;
            }
        }
        $id = $this->Penerimaan_pph_23_model->generate_id();

        $filename = '';

        $config['upload_path'] = './uploads/penerimaan_pph_23/';
        $config['allowed_types'] = '*';
        $config['remove_spaces'] = TRUE;
        $config['encrypt_name'] = TRUE;

        $filenames = '';
        $auditReason='upload_failed';
        $this->upload->initialize($config);
        if ($this->upload->do_upload('upload_bukti_setor')) {
            $uploadData = $this->upload->data();
            $filenames = $uploadData['file_name'];
        } else {
            $this->completeAudit('Upload bukti PPh gagal',0,array('reason'=>'upload_failed','outcome'=>'failed'));
            print_r($this->upload->display_errors());
            exit;
        }

        $arr_insert = [
            'id' => $id,
            'id_detail_penerimaan' => $post['id_detail_penerimaan'],
            'id_inv' => $post['no_invoice'],
            'id_customer' => $post['id_customer'],
            'nm_customer' => $post['customer'],
            'nm_project' => $post['project'],
            'keterangan_invoice' => $post['keterangan_invoice'],
            'nilai_pph' => str_replace(',', '', $post['nilai_pph']),
            'nilai_setor' => str_replace(',', '', $post['nilai_setor']),
            'upload_bukti_setor' => $filenames,
            'created_by' => $this->auth->user_id(),
            'created_date' => date('Y-m-d H:i:s')
        ];

        $arr_insert_jurnal = [];

        $auditReason='query_failed';
        $get_invoice = $this->db->get_where('tr_invoicing', ['id' => $post['no_invoice']])->row();
        $tipe_invoice = (!empty($get_invoice)) ? $get_invoice->tipe_invoice : '';
        $coa_pph = ($tipe_invoice == '1') ? '1106-01-05' : '1106-01-02';
        $arr_coa_jurnal = [$coa_pph, '1102-01-01'];

        $auditReason='begin_failed';
        if ($this->db->trans_begin()===false) throw new RuntimeException('Transaction unavailable');
        $started=true;

        $auditReason='insert_failed';
        $insert_pph_23 = $this->db->insert('tr_penerimaan_pph_23', $arr_insert);
        if (!$insert_pph_23) {
            $this->db->trans_rollback();

            $this->completeAudit('Simpan PPh gagal',0,array('reason'=>'insert_failed','outcome'=>'failed','receipt_committed'=>false,'journal_committed'=>false));
            print_r($this->db->last_query());
            exit;
        }

        $auditReason='update_failed';
        $update_penerimaan_piutang = $this->db->update('tr_penerimaan_piutang_detail', ['sts_pph_23' => 1], ['id' => $post['id_detail_penerimaan']]);
        if (!$update_penerimaan_piutang) {
            $this->db->trans_rollback();

            $this->completeAudit('Simpan PPh gagal',0,array('reason'=>'update_failed','outcome'=>'failed','receipt_committed'=>false,'journal_committed'=>false));
            print_r($this->db->last_query());
            exit;
        }

        $auditReason='commit_failed';
        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();

            $valid = 0;
            $msg = 'Please try again later !';
            $auditReason='transaction_failed';
        } elseif ($this->db->trans_commit()===false) {
            $this->db->trans_rollback(); $valid=0; $msg='Please try again later !'; $auditReason='commit_failed';
        } else {
            $receiptCommitted=true; $started=false;
            $auditReason='journal_failed';
            $journalCommitted=$this->Penerimaan_pph_23_model->create_jurnal($id)===true;
            $valid=$journalCommitted?1:0;
            $msg=$journalCommitted?'Data has been saved !':'Penerimaan PPh tersimpan, tetapi jurnal gagal. Jangan simpan ulang sebelum diperiksa.';
            if ($journalCommitted) $auditReason=null;
        }

        $response = [
            'status' => $valid,
            'msg' => $msg
        ];

        $this->completeAudit($valid?'Simpan penerimaan PPh berhasil':'Simpan penerimaan PPh gagal',$valid,
            array('id'=>$receiptCommitted?$id:null,'receipt_committed'=>$receiptCommitted,'journal_committed'=>$journalCommitted,
                'reason'=>$auditReason,'outcome'=>$valid?'committed':($receiptCommitted?'partial':'failed')));
        echo json_encode($response);
        } catch (Throwable $e) {
            if ($started && !$receiptCommitted) $this->db->trans_rollback();
            $this->completeAudit('Simpan penerimaan PPh gagal',0,array('receipt_committed'=>$receiptCommitted,'journal_committed'=>false,
                'reason'=>$auditReason,'outcome'=>$receiptCommitted?'partial':'failed'));
            echo json_encode(array('status'=>0,'msg'=>$receiptCommitted?'Penerimaan PPh tersimpan, tetapi jurnal gagal. Jangan simpan ulang sebelum diperiksa.':'Gagal menyimpan penerimaan PPh.'));
        }
    }

    public function get_alokasi_penerimaan_pph23()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $count=$this->Penerimaan_pph_23_model->get_alokasi_penerimaan_pph23();
            $this->completeAudit('Memuat daftar penerimaan_pph_23',1,array('row_count'=>$count,'outcome'=>'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Memuat daftar penerimaan_pph_23 gagal',0,array('reason'=>'query_failed','outcome'=>'failed'));
            throw $e;
        }
    }
}
