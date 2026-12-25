<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';

require_once dirname(__DIR__, 3) . '/libraries/Receipt_activity_hook.php';

class Unlocated_penerimaan extends Admin_Controller
{
    use Receipt_activity_hook;

    use Audit_endpoint;

    protected $viewPermission = 'Unlocated Penerimaan.View';
    protected $managePermission = 'Unlocated Penerimaan.Manage';
    protected $addPermission = 'Unlocated Penerimaan.Add';
    protected $deletePermission = 'Unlocated Penerimaan.Delete';

    private function beginAudit($method)
    {
        if (isset($this->load) && method_exists($this->load,'library')) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder,'begin')) {
            $started = $this->module_audit_recorder->begin('unlocated_penerimaan',$method,array('data'=>array()),
                array('id','id_detail_penerimaan','id_alokasi_detail','selected_count','row_count','receipt_committed','journal_committed','reason','outcome'));
            $this->activity = null;
            if ($started) { $this->startActivity('unlocated_penerimaan', $method); }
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
        if (!has_permission($permission)) $this->completeAudit('Akses unlocated_penerimaan ditolak',0,array('reason'=>'permission_denied','outcome'=>'denied'));
        $this->auth->restrict($permission);
    }

    public function __construct()
    {
        parent::__construct();

        $this->load->model(array('Unlocated_penerimaan/Unlocated_penerimaan_model'));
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
        $data['tab_counts'] = $this->Unlocated_penerimaan_model->tab_counts();
        $data['belum_diterima'] = $this->Unlocated_penerimaan_model->belum_diterima();
        $data['can_manage'] = has_permission($this->managePermission);
        $data['can_delete'] = has_permission($this->deletePermission);
        $this->template->title('Unlocated Penerimaan');
        $this->template->render('index', $data);
        $this->completeAudit('Membuka unlocated_penerimaan index',1,array('outcome'=>'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Membuka unlocated_penerimaan gagal',0,array('reason'=>'query_failed','outcome'=>'failed'));
            throw $e;
        }
    }

    public function get_unlocated_penerimaan()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $count=$this->Unlocated_penerimaan_model->get_unlocated_penerimaan();
            $this->completeAudit('Memuat daftar unlocated_penerimaan',1,array('row_count'=>$count,'outcome'=>'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Memuat daftar unlocated_penerimaan gagal',0,array('reason'=>'query_failed','outcome'=>'failed'));
            throw $e;
        }
    }

    public function rollback()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->deletePermission);
        $ids=$this->input->post('ids');
        $valid=is_array($ids) && !empty($ids);
        if ($valid) foreach ($ids as $id) if (!is_scalar($id) || !preg_match('/^[1-9][0-9]*$/D',(string)$id)) { $valid=false; break; }
        if (!$valid) {
            $this->completeAudit('Rollback unlocated ditolak',0,array('reason'=>'invalid_ids','outcome'=>'rejected'));
            echo json_encode(array('status'=>0,'pesan'=>'Tidak ada data terpilih untuk di-rollback!'));
            return;
        }
        $ids=array_values(array_unique(array_map('strval',$ids)));
        $reason='rollback_failed';
        try { $rollback=$this->Unlocated_penerimaan_model->rollback_data($ids); }
        catch (Throwable $e) { $rollback=false; $reason='rollback_exception'; }
        $this->completeAudit($rollback?'Rollback unlocated berhasil':'Rollback unlocated gagal',$rollback?1:0,
            array('selected_count'=>count($ids),'reason'=>$rollback?null:$reason,'outcome'=>$rollback?'rolled_back':'failed'));
        echo json_encode(array('status'=>$rollback?1:0,'pesan'=>$rollback?'Data terpilih berhasil di-rollback ke Alokasi. Alokasi lain pada transaksi yang sama tetap.':'Gagal me-rollback data! Unlocated yang sudah diproses tidak bisa di-rollback. Seluruh transaksi dibatalkan.'));
    }

    private function journal()
    {
        require_once dirname(__DIR__).'/libraries/Unlocated_journal.php';
        return new Unlocated_journal($this);
    }

    public function get_daftar_unl()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        try {
            $count=$this->Unlocated_penerimaan_model->get_daftar_unl();
            $this->completeAudit('Memuat Daftar UNL',1,array('row_count'=>$count,'outcome'=>'rendered'));
        } catch (Throwable $e) {
            $this->completeAudit('Memuat Daftar UNL gagal',0,array('reason'=>'query_failed','outcome'=>'failed'));
            throw $e;
        }
    }

    /** Data pop-up Proses Unlocated (AP-R-43): Detail Transaksi Bank, Data Unlocated, Jurnal. */
    public function proses_get()
    {
        $this->startActivity('unlocated_penerimaan', 'proses_get');
        return $this->endpointAudit('unlocated_penerimaan', 'proses_get', 'Membuka proses unlocated', 'runProsesGet', array(), 'read');
    }

    private function runProsesGet()
    {
        $this->endpointRestrict($this->managePermission);
        try {
            $ctx=$this->journal()->preview($this->input->post('id'),$this->input->post('keterangan'));
            $bank=$ctx['bank']; $detail=$ctx['detail'];
            $labels=array('1'=>'Penerimaan Piutang','2'=>'Unlocated Penerimaan','3'=>'Pengembalian Kasbon','4'=>'Mutasi','5'=>'Transaksi Bank','6'=>'Pembayaran','7'=>'Alokasi Kalibrasi','8'=>'Deposit');
            $splits=array();
            foreach ($ctx['splits'] as $split) $splits[]=array('id'=>(int)$split['id'],'jenis'=>$labels[(string)$split['jenis_alokasi']] ?? '-','nominal'=>(float)$split['nominal'],'current'=>(string)$split['id']===(string)$ctx['split']['id']);
            $lines=array();
            foreach ($ctx['lines'] as $line) $lines[]=array('tanggal'=>$line['date'],'coa'=>$line['coa'],'nama'=>$line['name'],'keterangan'=>$line['description'],'debit'=>$line['debit']/100,'kredit'=>$line['credit']/100);
            echo json_encode(array('status'=>1,'id'=>(int)$ctx['split']['id'],
                'tanggal'=>$detail['tanggal_transaksi'],'bank'=>trim(($bank['nama_bank'] ?? '').' - '.$bank['rekening'].' - '.$bank['nama']),
                'coa_bank'=>(string)$bank['coa_bank'],'coa_bank_nama'=>$ctx['bank_account_name'],'company'=>$ctx['company'],'keterangan_bank'=>$detail['keterangan'],
                'debit'=>(float)$detail['nominal_debit'],'kredit'=>(float)$detail['nominal_kredit'],'saldo'=>(float)$detail['saldo'],
                'nominal'=>(float)$ctx['split']['nominal'],'splits'=>$splits,'lines'=>$lines,'error'=>$ctx['error'],'warning'=>$ctx['warning']));
        } catch (InvalidArgumentException $e) {
            echo json_encode(array('status'=>0,'msg'=>$e->getMessage()));
        } catch (RuntimeException $e) {
            echo json_encode(array('status'=>0,'msg'=>$e->getMessage()));
        }
    }

    public function proses_save()
    {
        $this->startActivity('unlocated_penerimaan', 'proses_save');
        return $this->endpointAudit('unlocated_penerimaan', 'proses_save', 'Memproses unlocated', 'runProsesSave', array(), 'write');
    }

    private $activityResult = array();

    /** Dipanggil Audit_endpoint saat menutup event. */
    private function endpointContext($status, array $data)
    {
        return $this->activityContext($status, $data + $this->activityResult);
    }

    private function runProsesSave()
    {
        $this->endpointRestrict($this->managePermission);
        $result=$this->journal()->process($this->input->post());
        $this->activityResult=(array)$result;
        if ((int)$result['status']===1) {
            $no=$this->db->select('MIN(no_jurnal) AS no_jurnal',false)->where('no_transaksi',$result['no_unlocated'])->where('jenis_transaksi','Unlocated Penerimaan')->get('tr_jurnal')->row_array();
            $result['msg']='Unlocated '.$result['no_unlocated'].' dibuat, jurnal '.($no['no_jurnal'] ?? '-').' (belum posting, lihat Jurnal All tab Penerimaan).';
        }
        echo json_encode($result);
    }

    public function pindahkan()
    {
        $this->startActivity('unlocated_penerimaan', 'pindahkan');
        return $this->endpointAudit('unlocated_penerimaan', 'pindahkan', 'Memindahkan unlocated', 'runPindahkan', array(), 'write');
    }

    private function runPindahkan()
    {
        $this->endpointRestrict($this->managePermission);
        $result=$this->journal()->move($this->input->post());
        if ((int)$result['status']===1) $result['msg']=implode(', ',$result['numbers']).' dipindahkan ke '.$result['tujuan'].'. Draft siap diproses di menu Penerimaan Piutang.';
        echo json_encode($result);
    }

    public function get_open_kwitansi_deposit()
    {
        $this->startActivity('unlocated_penerimaan', 'get_open_kwitansi_deposit');
        return $this->endpointAudit('unlocated_penerimaan', 'get_open_kwitansi_deposit', 'Memuat kwitansi deposit terbuka', 'runGetOpenKwitansiDeposit', array(), 'read');
    }

    private function runGetOpenKwitansiDeposit()
    {
        $this->endpointRestrict($this->managePermission);
        $list=array();
        if ($this->db->field_exists('no_kwitansi','tr_alokasi_split')) {
            $this->load->model('kwitansi_deposit/Kwitansi_deposit_model');
            $rows=$this->db->select('no_kwitansi, nm_customer, nilai_kwitansi, id_spk_penawaran, po_customer, spk_snapshot')
                ->from('tr_kwitansi_deposit')->where('status','MENUNGGU_PEMBAYARAN')
                ->order_by('tanggal_kwitansi','ASC')->order_by('id','ASC')->get()->result_array();
            foreach ($rows as $row) $list[]=array('no_kwitansi'=>$row['no_kwitansi'],'nm_customer'=>$row['nm_customer'],'no_spk'=>Kwitansi_deposit_model::spk_number($row),'nilai_kwitansi'=>floatval($row['nilai_kwitansi']));
        }
        echo json_encode(array('status'=>1,'data'=>$list));
    }

    /** Link "Lihat jurnal" di tab Sudah Diproses dan Daftar UNL. */
    public function lihat_jurnal()
    {
        $this->startActivity('unlocated_penerimaan', 'lihat_jurnal');
        return $this->endpointAudit('unlocated_penerimaan', 'lihat_jurnal', 'Melihat jurnal unlocated', 'runLihatJurnal', array(), 'read');
    }

    private function runLihatJurnal()
    {
        $this->endpointRestrict($this->viewPermission);
        $no=$this->input->post('no'); $jenis=$this->input->post('jenis');
        if (!is_scalar($no) || trim((string)$no)==='' || !in_array($jenis,array('Unlocated Penerimaan','Penerimaan Piutang'),true)) {
            echo json_encode(array('status'=>0,'msg'=>'Jurnal tidak valid.')); return;
        }
        $rows=$this->Unlocated_penerimaan_model->jurnal(trim((string)$no),$jenis);
        echo json_encode(array('status'=>$rows?1:0,'msg'=>$rows?'':'Jurnal belum terbentuk.','rows'=>$rows));
    }
}
