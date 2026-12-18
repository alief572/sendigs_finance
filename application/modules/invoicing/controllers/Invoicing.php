<?php

class Invoicing extends Admin_Controller
{
    protected $viewPermission = 'Invoicing.View';
    protected $addPermission = 'Invoicing.Add';
    protected $managePermission = 'Invoicing.Manage';
    protected $deletePermission = 'Invoicing.Delete';
    protected $consultant;
    protected $accounting;
    protected $accounting_vuca;
    protected $hris;
    public function __construct()
    {
        parent::__construct();
        $this->consultant = $this->load->database('consultant', true);
        $this->accounting = $this->load->database('accounting', true);
        $this->accounting_vuca = $this->load->database('accounting_vuca', true);
        $this->hris = $this->load->database('hris', true);


        $this->load->models(array(
            'Invoicing/Invoicing_model'
        ));
    }

    // =========================================================================
    // AUDIT TRAIL
    // =========================================================================

    private $auditKeys = array('id', 'id_invoicing', 'id_penawaran', 'invoice_type', 'row_count', 'filter_status', 'reason', 'outcome');

    private function beginAudit($method, $data = array())
    {
        if (isset($this->load) && method_exists($this->load, 'library')) {
            $this->load->library('Module_audit_recorder');
        }
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'begin')) {
            return $this->module_audit_recorder->begin('invoicing', $method,
                array('data' => $this->auditSafeData($data)),
                array_unique(array_merge(array_keys($data), $this->auditKeys)));
        }
        return false;
    }

    private function completeAudit($message, $status, $data = array())
    {
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'complete')) {
            return $this->module_audit_recorder->complete($message, $status,
                array('data' => $this->auditSafeData($data), 'sql' => null));
        }
        return false;
    }

    // Hanya scalar; ID dan filter dibuang bila bentuknya tidak wajar. ID asli berformat 00001-INV-XI-26.
    private function auditSafeData($data)
    {
        $safe = array();
        foreach ($data as $key => $value) {
            if (($key === 'id' || strpos($key, 'id_') === 0) && (!is_scalar($value) || !preg_match('/^[A-Za-z0-9\/_.:-]{1,100}$/', (string) $value))) { continue; }
            if ($key === 'filter_status' && (!is_scalar($value) || !preg_match('/^[A-Za-z0-9_]{1,20}$/', (string) $value))) { continue; }
            if (is_scalar($value) || $value === null) {
                $safe[$key] = is_string($value) ? mb_substr($value, 0, 512, 'UTF-8') : $value;
            }
        }
        return $safe;
    }

    // Catat penolakan akses sebelum restrict() mengalihkan/menghentikan request.
    private function auditRestrict($permission)
    {
        if (!has_permission($permission)) {
            $this->completeAudit('Akses invoicing ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
        }
        $this->auth->restrict($permission);
    }

    // Halaman/unduhan: $ok=false dengan $reason 'not_found' dicatat sebagai not_found, selain itu error.
    private function auditPage($message, $ok, $type = null, $data = array(), $reason = 'load_failed')
    {
        if ($type !== null) { $data['invoice_type'] = $type; }
        $data['reason'] = $ok ? null : $reason;
        $data['outcome'] = $ok ? 'rendered' : ($reason === 'not_found' ? 'not_found' : 'error');
        return $this->completeAudit($ok ? $message : $message . ' gagal', $ok ? 1 : 0, $data);
    }

    // Endpoint tulis yang hasilnya dari service/writer (commit dibaca di sana): status 1 = committed.
    private function auditMutation($message, $result, $type, $data = array())
    {
        $ok = is_array($result) && !empty($result['status']);
        $data['invoice_type'] = $type;
        if (is_array($result) && isset($result['id'])) { $data['id_invoicing'] = $result['id']; }
        $data['reason'] = $ok ? null : 'rejected';
        $data['outcome'] = $ok ? 'committed' : 'rejected';
        return $this->completeAudit($ok ? $message : $message . ' gagal', $ok ? 1 : 0, $data);
    }

    // Wrapper legacy_consulting_boundary menolak/menelan request tanpa menjalankan endpoint: catat sebagai ditolak.
    private function auditFinish($message)
    {
        if (isset($this->module_audit_recorder) && method_exists($this->module_audit_recorder, 'is_active') && $this->module_audit_recorder->is_active()) {
            $this->completeAudit($message, 0, array('reason' => 'rejected', 'outcome' => 'rejected'));
        }
    }

    private function auditConsulting($mode, $data)
    {
        $messages = array('add' => 'Membuka form tambah invoice konsultasi', 'edit' => 'Membuka form edit invoice konsultasi',
            'view' => 'Melihat invoice konsultasi', 'print' => 'Mencetak invoice konsultasi');
        return $this->auditPage($messages[$mode], empty($data['error']), 'consulting');
    }

    private function legacy_consulting_boundary($method,$idField=null)
    {
        require_once __DIR__.'/../libraries/Invoice_consulting_service.php';
        $service=new Invoice_consulting_service($this);
        return $service->serialized(function()use($method,$idField){
            if($idField){
                $id=$this->input->post($idField);
                if(!is_scalar($id)){echo json_encode(array('status'=>0,'msg'=>'ID invoice tidak valid.'));return;}
                $invoice=$this->db->get_where('tr_invoicing',array('id'=>$id))->row_array();
                if(Invoice_consulting::is_snapshot_invoice($invoice)){echo json_encode(array('status'=>0,'msg'=>'Gunakan form invoice versi baru.'));return;}
                $details=$this->db->get_where('tr_penerimaan_piutang_detail',array('id_inv'=>$id))->result_array();
                foreach($details as $detail)if(isset($detail['consulting_reduction'])){echo json_encode(array('status'=>0,'msg'=>'Invoice sudah memiliki penerimaan batch konsultasi.'));return;}
            }
            return $this->$method();
        });
    }

    private function consulting_form($invoice, $planId, $mode)
    {
        $this->auditRestrict($mode==='add' ? $this->addPermission : ($mode==='edit' ? $this->managePermission : $this->viewPermission));
        require_once __DIR__ . '/../libraries/Invoice_consulting_service.php';
        $service = new Invoice_consulting_service($this);
        try {
            $service->schema();
            if ($invoice) {
                $snapshot=Invoice_consulting::snapshot($invoice);
                $source=null;
                $journals=$service->rows("SELECT * FROM tr_jurnal WHERE no_transaksi=? AND jenis_transaksi='Invoicing' ORDER BY id",array($invoice['id']));
                if ($mode==='edit') {
                    foreach ($journals as $journal) if ((string)$journal['sts']==='1') throw new RuntimeException('Jurnal sudah diposting; invoice tidak dapat diedit.');
                    if ($service->one('SELECT id FROM tr_penerimaan_piutang_detail WHERE id_inv=?',array($invoice['id']))) throw new RuntimeException('Invoice sudah memiliki penerimaan.');
                }
            } else {
                $source=$service->source($planId);
                $snapshot=$service->mapping($source['source_company_id']);
                $invoice=$source['spk'] + array('tanggal_invoice'=>date('Y-m-d'),'no_invoice'=>$this->Invoicing_model->preview_no_invoice($snapshot['owner']['id'],'0'),
                    'no_po'=>'','no_faktur'=>'','total_nominal'=>$source['actual']['nominal_payment'],'tax_treatment'=>'','id_detail_plan_tagih'=>$planId);
                $snapshot['top']=array('term_payment'=>$source['actual']['term_payment']??$source['plan']['term_payment']??'',
                    'persen_payment'=>$source['actual']['persen_payment']??$source['plan']['persen_payment']??0,
                    'desc_payment'=>$source['actual']['desc_payment']??$source['plan']['desc_payment']??'');
                $journals=array();
            }
            $data=array('invoice'=>$invoice,'snapshot'=>$snapshot,'mode'=>$mode,'journals'=>$journals,
                'source_fingerprint'=>$source ? Invoice_calculation::fingerprint(array('source'=>$source,'mapping'=>array_diff_key($snapshot,array('top'=>true)))) : '',
                'invoice_fingerprint'=>Invoice_calculation::fingerprint($invoice),'error'=>null);
        } catch (Throwable $error) {
            log_message('error', 'Invoicing consulting_form error: ' . $error->getMessage() . ' in ' . $error->getFile() . ':' . $error->getLine());
            $message = ($error instanceof InvalidArgumentException || $error instanceof RuntimeException || (defined('ENVIRONMENT') && ENVIRONMENT === 'development'))
                ? $error->getMessage()
                : 'Form invoice tidak dapat dimuat.';
            $data = array('error' => $message, 'mode' => $mode);
        }
        if ($mode==='print') { $this->auditConsulting($mode, $data); $this->load->view('consulting_print', $data); return; }
        $this->template->set($data);
        $this->template->title($mode==='add'?'Add Invoicing':'Invoice Konsultasi');
        $this->template->render('consulting_invoice');
        $this->auditConsulting($mode, $data);
    }

    private function non_consulting_form($invoice, $quoteId, $mode, $printCompany=null)
    {
        $this->auditRestrict($mode==='add'?$this->addPermission:($mode==='edit'?$this->managePermission:$this->viewPermission));
        require_once __DIR__.'/../libraries/Invoice_consulting_service.php';
        $s=new Invoice_consulting_service($this);
        try {
            $s->schema(); $source=null; $fingerprint=''; $legacy=false;
            if ($invoice) {
                $legacy=$mode==='edit' && Invoice_consulting::is_legacy_non_consulting($invoice);
                if (!$legacy && !Invoice_consulting::is_non_consulting($invoice)) throw new RuntimeException('Jenis invoice tidak sesuai.');
                // Invoice lama belum punya snapshot: pakai mapping COA company sumber, sama seperti saat membuat invoice baru.
                $snapshot=$legacy ? $s->with_other($s->mapping($s->non_consulting_source($invoice['id_penawaran'])['source_company_id']))
                    : $s->with_other(Invoice_consulting::snapshot($invoice));
                $items=$s->rows('SELECT * FROM tr_invoice_detail_non_kons WHERE id_header=? ORDER BY id',array($invoice['id']));
                $journals=$s->rows("SELECT * FROM tr_jurnal WHERE no_transaksi=? AND jenis_transaksi='Invoicing' ORDER BY id",array($invoice['id']));
                $fingerprint=Invoice_calculation::fingerprint(array('invoice'=>$invoice,'items'=>$items));
                if ($mode==='edit') {
                    if (!$journals || $s->one('SELECT id FROM tr_penerimaan_piutang_detail WHERE id_inv=?',array($invoice['id']))
                        || (string)($invoice['sts_close']??'0')==='1' || Invoice_calculation::cents($invoice['saldo_piutang'])!==Invoice_calculation::cents($invoice['total_akhir_jurnal'])) throw new RuntimeException('Invoice tidak dapat diedit; periksa jurnal, penerimaan, atau saldo.');
                    foreach ($journals as $line) if (!in_array((string)$line['sts'],array('0','9'),true)) throw new RuntimeException('Jurnal sudah diposting; invoice tidak dapat diedit.');
                }
            } else {
                $source=$s->non_consulting_source($quoteId); $quote=$source['quote'];
                $snapshot=$s->with_other($s->mapping($source['source_company_id'])); $items=$source['details']; $journals=array();
                $amount=Invoice_calculation::items(array_map(function($item){return array('nama'=>$item['nm_item'],'qty'=>$item['qty'],'harga'=>$item['harga']);},$items),$quote['biaya_kirim']??'0');
                $invoice=array('id_penawaran'=>$quoteId,'id_spk_penawaran'=>'','id_detail_plan_tagih'=>0,'nm_customer'=>$quote['nm_customer'],'address'=>$quote['address']??'',
                    'tanggal_invoice'=>date('Y-m-d'),'no_invoice'=>$this->Invoicing_model->preview_no_invoice($snapshot['owner']['id'],'0'),
                    'no_po'=>'','no_faktur'=>'','total_nominal'=>Invoice_calculation::decimal($amount['dpp']),'biaya_kirim'=>$quote['biaya_kirim']??'0','tax_treatment'=>'');
            }
            $outstanding=null;
            if ($mode==='add' || $mode==='edit') {
                $quote=$source ? $source['quote'] : $s->non_consulting_source($invoice['id_penawaran'])['quote'];
                $issued=$s->one('SELECT COALESCE(SUM(total_nominal),0) AS total FROM tr_invoicing WHERE id_penawaran=? AND id<>?',array($invoice['id_penawaran'],$invoice['id']??''));
                $outstanding=Invoice_calculation::decimal(Invoice_calculation::cents($quote['grand_total'])-Invoice_calculation::cents($issued['total']));
                if (Invoice_calculation::cents($quote['grand_total'])<=Invoice_calculation::cents($issued['total']) && $mode==='add') throw new RuntimeException('Outstanding penawaran sudah habis.');
            }
            if ($legacy) { $invoice['tax_treatment']=''; $journals=array(); } // user wajib memilih ulang; jurnal lama diganti saat simpan
            $data=array('invoice'=>$invoice,'snapshot'=>$snapshot,'items'=>$items,'mode'=>$mode,'journals'=>$journals,'non_consulting'=>true,'upgrade_legacy'=>$legacy,'outstanding'=>$outstanding,
                'source_fingerprint'=>$source?Invoice_calculation::fingerprint(array('source'=>$source,'mapping'=>$snapshot)):'','invoice_fingerprint'=>$fingerprint,'error'=>null);
        } catch (Throwable $e) {
            $data=array('mode'=>$mode,'error'=>$e instanceof RuntimeException || $e instanceof InvalidArgumentException?$e->getMessage():'Form invoice tidak dapat dimuat.');
        }
        $this->auditPage('Invoice non konsultasi: '.$mode,empty($data['error']),'non_kons',array('id_penawaran'=>$quoteId,'id_invoicing'=>$invoice['id']??null));
        if ($mode==='print') {
            if (!empty($data['error'])) { $this->load->view('non_consulting_print',$data); return; }
            // Pakai template cetak non konsultasi yang sama dengan invoice lama agar format tidak berubah.
            $this->load->view('print_invoice_non_konsultasi',array('id_invoicing'=>$data['invoice']['id'],'data_invoice'=>(object)$data['invoice'],
                'data_invoice_detail'=>array_map(function($row){return (object)$row;},$data['items']),'id_company'=>(string)($printCompany!==null?$printCompany:$data['snapshot']['owner']['id'])));
            return;
        }
        $this->template->set($data); $this->template->title('Invoice Non Konsultasi'); $this->template->render('consulting_invoice');
    }

    private function non_consulting_print_note($post)
    {
        require_once __DIR__.'/../libraries/Invoice_consulting_service.php';
        $s=new Invoice_consulting_service($this);
        if (!is_array($post) || !isset($post['id']) || !is_scalar($post['id'])) return false;
        $invoice=$s->one('SELECT * FROM tr_invoicing WHERE id=?',array($post['id']));
        if (!Invoice_consulting::is_non_consulting($invoice)) return false;
        $result=$s->mutate('non_consulting_print_note',function()use($s,$post){
            if (!has_permission('Invoicing.Manage')) throw new RuntimeException('Tidak memiliki izin mengubah keterangan invoice.');
            $s->transactional(array('tr_invoicing'));
            $invoice=$s->one('SELECT * FROM tr_invoicing WHERE id=? FOR UPDATE',array($post['id']));
            Invoice_consulting::snapshot($invoice);
            $note=$post['keterangan_print']??'';
            if (!is_string($note) || strlen($note)>5000) throw new InvalidArgumentException('Keterangan print tidak valid.');
            $s->checked($s->db->update('tr_invoicing',array('print_keterangan'=>$note),array('id'=>$invoice['id'])));
        });
        echo json_encode($result);$this->auditMutation('Menyimpan keterangan invoice non konsultasi',$result,'non_kons');return true;
    }

    public function coa_settings()
    {
        $this->beginAudit(__FUNCTION__);
        if (!$this->auth->is_admin()) {
            $this->completeAudit('Akses pengaturan COA invoicing ditolak', 0, array('reason' => 'permission_denied', 'outcome' => 'denied'));
            show_error('Pengaturan COA hanya dapat diakses oleh admin.', 403);
            return;
        }
        $this->auditRestrict('Invoicing.Configure');
        require_once __DIR__ . '/../libraries/Invoice_consulting_service.php';
        $service=new Invoice_consulting_service($this);
        try {
            $service->schema();
            $companies=$service->rows('SELECT id,nm_company FROM '.DBCNL.'.kons_tr_company ORDER BY nm_company');
            $source=$this->input->get('source_company_id');
            $mapping=is_scalar($source) && (string)$source!=='' ? $service->one('SELECT * FROM ms_invoice_coa_mapping WHERE source_company_id=?',array($source)) : null;
            $owner=$this->input->get('owner_company_id');
            $ownerWarning=null;
            if ($owner!==null && $owner!=='') $service->journal_owner($owner);
            else {
                $owner=$mapping['owner_company_id']??null;
                if ($owner && !Invoice_consulting_service::is_journal_owner($owner)) {
                    $owner=null;
                    $ownerWarning='Mapping tersimpan memakai company gabungan atau pemilik jurnal yang tidak didukung. Pilih STM, Sustain, atau Vuca lalu simpan ulang mapping.';
                }
            }
            $journalOwners=array_values(array_filter($companies,function($company){return Invoice_consulting_service::is_journal_owner($company['id']);}));
            $data=array('companies'=>$companies,'mapping'=>$mapping,'source_id'=>$source,'owner_id'=>$owner,
                'journal_owners'=>$journalOwners,'owner_warning'=>$ownerWarning,
                'master'=>$owner?$service->master($owner):array(),'roles'=>Invoice_consulting::roles(),
                'mapping_fingerprint'=>Invoice_calculation::fingerprint($mapping?:array()),'error'=>null);
        } catch (Throwable $error) {
            log_message('error', 'Invoicing coa_settings error: ' . $error->getMessage() . ' in ' . $error->getFile() . ':' . $error->getLine());
            $message = ($error instanceof InvalidArgumentException || $error instanceof RuntimeException || (defined('ENVIRONMENT') && ENVIRONMENT === 'development'))
                ? $error->getMessage()
                : 'Pengaturan tidak dapat dimuat.';
            $data = array('error' => $message);
        }
        $this->template->set($data); $this->template->title('Pengaturan COA Invoicing'); $this->template->render('consulting_settings');
        $this->auditPage('Membuka pengaturan COA invoicing', empty($data['error']), 'consulting');
    }

    public function save_coa_mapping()
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__ . '/../libraries/Invoice_consulting_service.php';
        $service=new Invoice_consulting_service($this);
        $result=$service->save_mapping($this->input->post());
        echo json_encode($result);
        $this->auditMutation('Menyimpan mapping COA invoicing', $result, 'consulting');
    }


    public function index()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);

        $this->consultant->select('a.*');
        $this->consultant->from('kons_tr_company a');
        $get_company = $this->consultant->get()->result();

        $this->template->set('data_company', $get_company);
        $this->template->title('Invoicing');
        $this->template->render('index');
        $this->auditPage('Membuka daftar invoicing', true);
    }

    public function add_invoice($id_plan_tagih_detail)
    {
        $this->beginAudit(__FUNCTION__);
        return $this->consulting_form(null, $id_plan_tagih_detail, 'add');
    }

    public function add_invoice_non_konsultasi($id_penawaran)
    {
        $this->beginAudit(__FUNCTION__);
        return $this->create_invoice_non_konsultasi($id_penawaran);
    }

    public function add_invoice_vuca($id_plan_tagih_detail)
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->addPermission);
        require_once __DIR__.'/../libraries/Invoice_vuca.php';
        $dbDebug=$this->db->db_debug; $accountingDebug=$this->accounting_vuca->db_debug;
        $this->db->db_debug=false; $this->accounting_vuca->db_debug=false;
        try {
            // Get plan tagih detail data
            $this->db->select('a.*, c.nm_customer, c.address, COALESCE(d.id, e.id) as id_company, COALESCE(d.nm_company, e.nm_company) as nm_company');
            $this->db->from('kons_tr_plan_tagih_detail a');
            $this->db->join(DBCNL . '.kons_tr_penawaran b', 'b.id_quotation = a.id_penawaran', 'left');
            $this->db->join(DBCNL . '.kons_tr_spk_penawaran c', 'c.id_spk_penawaran = a.id_spk_penawaran', 'left');
            $this->db->join(DBCNL . '.kons_tr_company d', 'd.id = b.company', 'left');
            $this->db->join(DBCNL . '.kons_tr_company e', 'e.id = c.id_company', 'left');
            $this->db->where('a.id', $id_plan_tagih_detail);
            $get_actual_plan_tagih = $this->db->get()->row();

            if (!$get_actual_plan_tagih) throw new RuntimeException('Detail plan tagih tidak ditemukan.');

            // Find related actual_plan_tagih for backward compatibility with save process
            $get_actual = $this->db->get_where('kons_tr_actual_plan_tagih', [
                'id_detail_plan_tagih' => $id_plan_tagih_detail,
                'tagih_mundur' => '1'
            ])->row();

            if (!$get_actual) throw new RuntimeException('Actual plan tagih belum tersedia untuk TOP ini.');
            $get_actual_plan_tagih->id = $get_actual->id;

            // Preview nomor invoice berikutnya (VUCA)
            if (empty($get_actual_plan_tagih->id_company) || trim((string)$get_actual_plan_tagih->nm_company)==='') throw new RuntimeException('Company sumber invoice Vuca tidak ditemukan.');
            $id_company_vuca = $get_actual_plan_tagih->id_company;
            $preview_no_invoice = $this->Invoicing_model->preview_no_invoice($id_company_vuca, '1');

            $accounts=Invoice_vuca::sales_accounts($this->db,$this->accounting_vuca,$id_company_vuca);
            $journals=Invoice_vuca::preview($this->accounting_vuca,(float)$get_actual_plan_tagih->nominal_payment,
                array('id'=>$get_actual_plan_tagih->id_company,'nm_company'=>$get_actual_plan_tagih->nm_company),date('Y-m-d'),
                $preview_no_invoice,$get_actual_plan_tagih->id_spk_penawaran);
            $data=array('data_actual'=>$get_actual_plan_tagih,'accounts'=>$accounts,'journals'=>$journals,
                'preview_no_invoice'=>$preview_no_invoice,'error'=>null);
        } catch (Throwable $error) {
            $data=array('error'=>$error instanceof RuntimeException?$error->getMessage():'Form invoice Vuca tidak dapat dimuat.');
        } finally {
            $this->db->db_debug=$dbDebug; $this->accounting_vuca->db_debug=$accountingDebug;
        }
        $this->template->set($data);
        $this->template->title('Add Invoicing Vuca');
        $this->template->render('add_invoice_vuca');
        $this->auditPage('Membuka form tambah invoice Vuca', empty($data['error']), 'vuca');
    }

    /** Isi nama/alamat customer invoice lama dari SPK-nya (lihat Invoice_calculation::fill_customer). */
    private function with_customer($invoice)
    {
        if (!$invoice || empty($invoice->id_spk_penawaran)) { return $invoice; }
        require_once __DIR__ . '/../libraries/Invoice_calculation.php';
        $spk = $this->db->select('nm_customer, address')->get_where(DBCNL . '.kons_tr_spk_penawaran', array('id_spk_penawaran' => $invoice->id_spk_penawaran))->row();
        return Invoice_calculation::fill_customer($invoice, $spk);
    }

    public function view_invoicing($id_invoicing)
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__ . '/../libraries/Invoice_consulting_service.php';
        require_once __DIR__ . '/../libraries/Invoice_calculation.php';
        $consultingInvoice = $this->db->get_where('tr_invoicing', array('id'=>$id_invoicing))->row_array();
        if (Invoice_consulting::is_new($consultingInvoice)) { return $this->consulting_form($consultingInvoice, null, 'view'); }
        if (Invoice_consulting::is_non_consulting($consultingInvoice)) return $this->non_consulting_form($consultingInvoice,null,'view');

        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id_invoicing);
        $get_invoicing = $this->db->get()->row();
        $get_invoicing = $this->with_customer($get_invoicing);

        $this->db->select('a.*, c.nm_customer, c.address, COALESCE(d.id, e.id) as id_company, COALESCE(d.nm_company, e.nm_company) as nm_company');
        $this->db->from('kons_tr_actual_plan_tagih a');
        $this->db->join(DBCNL . '.kons_tr_penawaran b', 'b.id_quotation = a.id_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_spk_penawaran c', 'c.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_company d', 'd.id = b.company', 'left');
        $this->db->join(DBCNL . '.kons_tr_company e', 'e.id = c.id_company', 'left');
        $this->db->where('a.id', $get_invoicing->id_actual_plan_tagih);
        $get_actual_plan_tagih = $this->db->get()->row();

        $this->auditRestrict($this->viewPermission);

        // Invoice lama tanpa baris plan tagih: tampilan memakai baris pengganti; perhitungan jurnal di bawah tetap memakai $get_actual_plan_tagih apa adanya.
        $plan_view = Invoice_calculation::plan_or_invoice($get_actual_plan_tagih, $get_invoicing);

        $arr_coa_jurnal = ['1102-01-01', '2104-01-07', '1106-01-02', '4101-01-01'];

        $hasil_jurnal = '';

        $this->accounting->select('a.no_perkiraan, a.nama as nm_coa');
        $this->accounting->from('coa_master a');
        $this->accounting->where_in('a.no_perkiraan', $arr_coa_jurnal);
        $get_coa_jurnal = $this->accounting->get()->result_array();

        $no_coa_jurnal = 0;

        $total_debit = 0;
        $total_kredit = 0;
        foreach ($get_coa_jurnal as $item_coa_jurnal) {
            $no_coa_jurnal++;

            $debit = 0;
            $kredit = 0;

            if ($item_coa_jurnal['no_perkiraan'] == '1102-01-01') {
                $total_nominal = (!empty($get_actual_plan_tagih)) ? $get_actual_plan_tagih->nominal_payment : 0;
                $dpp_lain_lain = ($total_nominal * 11 / 12);
                $ppn_persen = isset($get_invoicing->ppn_persen) ? (float)$get_invoicing->ppn_persen : 12;
                $ppn = ($dpp_lain_lain * $ppn_persen / 100);
                $pph = ($total_nominal * 2 / 100);
                $debit = ($total_nominal + $ppn - $pph);
            }

            if ($item_coa_jurnal['no_perkiraan'] == '2104-01-07') {
                $total_nominal = (!empty($get_actual_plan_tagih)) ? $get_actual_plan_tagih->nominal_payment : 0;
                $dpp_lain_lain = ($total_nominal * 11 / 12);
                $ppn_persen = isset($get_invoicing->ppn_persen) ? (float)$get_invoicing->ppn_persen : 12;
                $ppn = ($dpp_lain_lain * $ppn_persen / 100);

                $kredit = $ppn;
            }

            if ($item_coa_jurnal['no_perkiraan'] == '1106-01-02') {
                $total_nominal = (!empty($get_actual_plan_tagih)) ? $get_actual_plan_tagih->nominal_payment : 0;
                $pph = ($total_nominal * 2 / 100);
                $debit = $pph;
            }

            if ($item_coa_jurnal['no_perkiraan'] == '4101-01-01') {
                $total_nominal = (!empty($get_actual_plan_tagih)) ? $get_actual_plan_tagih->nominal_payment : 0;
                $dpp_lain_lain = ($total_nominal * 11 / 12);
                $ppn_persen = isset($get_invoicing->ppn_persen) ? (float)$get_invoicing->ppn_persen : 12;
                $ppn = ($dpp_lain_lain * $ppn_persen / 100);
                $pph = ($total_nominal * 2 / 100);

                $kredit = $total_nominal;
            }

            $hasil_jurnal .= '<tr>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= date('d-F-Y', strtotime($get_invoicing->tanggal_invoice));
            $hasil_jurnal .= '<input type="hidden" name="tgl_jurnal_' . $no_coa_jurnal . '" value="' . date('Y-m-d', strtotime($get_invoicing->tanggal_invoice)) . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= $item_coa_jurnal['no_perkiraan'];
            $hasil_jurnal .= '<input type="hidden" name="coa_jurnal_' . $no_coa_jurnal . '" value="' . $item_coa_jurnal['no_perkiraan'] . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= $plan_view->nm_company;
            $hasil_jurnal .= '<input type="hidden" name="id_company_' . $no_coa_jurnal . '" value="' . $plan_view->id_company . '">';
            $hasil_jurnal .= '<input type="hidden" name="nm_company_' . $no_coa_jurnal . '" value="' . $plan_view->nm_company . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= $item_coa_jurnal['nm_coa'];
            $hasil_jurnal .= '<input type="hidden" name="nm_coa_' . $no_coa_jurnal . '" value="' . $item_coa_jurnal['nm_coa'] . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-right">';
            $hasil_jurnal .= number_format($debit);
            $hasil_jurnal .= '<input type="hidden" name="debit_' . $no_coa_jurnal . '" value="' . $debit . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-right">';
            $hasil_jurnal .= number_format($kredit);
            $hasil_jurnal .= '<input type="hidden" name="kredit_' . $no_coa_jurnal . '" value="' . $kredit . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '</tr>';

            $total_debit += $debit;
            $total_kredit += $kredit;
        }

        $data = [
            'data_invoice' => $get_invoicing,
            'data_actual_plan_tagih' => $plan_view,
            'hasil_jurnal' => $hasil_jurnal,
            'total_debit' => $total_debit,
            'total_kredit' => $total_kredit
        ];

        $this->template->title('View Invoice');
        $this->template->set($data);
        $this->template->render('view_invoice');
        $this->auditPage('Melihat invoice', !empty($get_invoicing), 'legacy', array('id_invoicing' => $id_invoicing), 'not_found');
    }

    public function view_invoicing_vuca($id_invoicing)
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__ . '/../libraries/Invoice_calculation.php';
        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id_invoicing);
        $get_invoicing = $this->db->get()->row();
        $get_invoicing = $this->with_customer($get_invoicing);

        $this->db->select('a.*, c.nm_customer, c.address, d.id as id_company, d.nm_company');
        $this->db->from('kons_tr_plan_tagih_detail a');
        $this->db->join(DBCNL . '.kons_tr_penawaran b', 'b.id_quotation = a.id_penawaran');
        $this->db->join(DBCNL . '.kons_tr_spk_penawaran c', 'c.id_spk_penawaran = a.id_spk_penawaran');
        $this->db->join(DBCNL . '.kons_tr_company d', 'd.id = b.company', 'left');
        $this->db->where('a.id', $get_invoicing->id_detail_plan_tagih);
        $get_plan_tagih = $this->db->get()->row();

        $this->auditRestrict($this->viewPermission);

        require_once __DIR__.'/../libraries/Invoice_vuca.php';
        $journals=$this->db->query("SELECT * FROM tr_jurnal WHERE no_transaksi=? AND jenis_transaksi='Invoicing' ORDER BY id",array($id_invoicing))->result_array();
        $hasil_jurnal=$this->load->view('vuca_journal_rows',array('journals'=>$journals),true);
        $total_debit=array_sum(array_column($journals,'debit'));
        $total_kredit=array_sum(array_column($journals,'kredit'));

        $data = [
            'data_invoice' => $get_invoicing,
            'data_plan_tagih' => Invoice_calculation::plan_or_invoice($get_plan_tagih, $get_invoicing),
            'journals' => $journals,
            'hasil_jurnal' => $hasil_jurnal,
            'total_debit' => $total_debit,
            'total_kredit' => $total_kredit
        ];

        $this->template->title('View Invoice Vuca');
        $this->template->set($data);
        $this->template->render('view_invoice_vuca');
        $this->auditPage('Melihat invoice Vuca', !empty($get_invoicing), 'vuca', array('id_invoicing' => $id_invoicing), 'not_found');
    }

    public function edit_invoicing($id_invoicing)
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__ . '/../libraries/Invoice_consulting_service.php';
        $consultingInvoice = $this->db->get_where('tr_invoicing', array('id'=>$id_invoicing))->row_array();
        if (Invoice_consulting::is_new($consultingInvoice)) { return $this->consulting_form($consultingInvoice, null, 'edit'); }
        if (Invoice_consulting::is_non_consulting($consultingInvoice)) return $this->non_consulting_form($consultingInvoice,null,'edit');

        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id_invoicing);
        $get_invoicing = $this->db->get()->row();

        $this->db->select('a.*, c.nm_customer, c.address, COALESCE(d.id, e.id) as id_company, COALESCE(d.nm_company, e.nm_company) as nm_company');
        $this->db->from('kons_tr_actual_plan_tagih a');
        $this->db->join(DBCNL . '.kons_tr_penawaran b', 'b.id_quotation = a.id_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_spk_penawaran c', 'c.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_company d', 'd.id = b.company', 'left');
        $this->db->join(DBCNL . '.kons_tr_company e', 'e.id = c.id_company', 'left');
        $this->db->where('a.id', $get_invoicing->id_actual_plan_tagih);
        $get_actual_plan_tagih = $this->db->get()->row();

        $this->auditRestrict($this->viewPermission);

        $arr_coa_jurnal = ['1102-01-01', '2104-01-07', '1106-01-02', '4101-01-01'];

        $hasil_jurnal = '';

        $this->accounting->select('a.no_perkiraan, a.nama as nm_coa');
        $this->accounting->from('coa_master a');
        $this->accounting->where_in('a.no_perkiraan', $arr_coa_jurnal);
        $get_coa_jurnal = $this->accounting->get()->result_array();

        $no_coa_jurnal = 0;

        $total_debit = 0;
        $total_kredit = 0;
        foreach ($get_coa_jurnal as $item_coa_jurnal) {
            $no_coa_jurnal++;

            $debit = 0;
            $kredit = 0;

            if ($item_coa_jurnal['no_perkiraan'] == '1102-01-01') {
                $total_nominal = (!empty($get_actual_plan_tagih)) ? $get_actual_plan_tagih->nominal_payment : 0;
                $dpp_lain_lain = ($total_nominal * 11 / 12);
                $ppn_persen = isset($get_invoicing->ppn_persen) ? (float)$get_invoicing->ppn_persen : 12;
                $ppn = ($dpp_lain_lain * $ppn_persen / 100);
                $pph = ($total_nominal * 2 / 100);
                $debit = ($total_nominal + $ppn - $pph);
            }

            if ($item_coa_jurnal['no_perkiraan'] == '2104-01-07') {
                $total_nominal = (!empty($get_actual_plan_tagih)) ? $get_actual_plan_tagih->nominal_payment : 0;
                $dpp_lain_lain = ($total_nominal * 11 / 12);
                $ppn_persen = isset($get_invoicing->ppn_persen) ? (float)$get_invoicing->ppn_persen : 12;
                $ppn = ($dpp_lain_lain * $ppn_persen / 100);

                $kredit = $ppn;
            }

            if ($item_coa_jurnal['no_perkiraan'] == '1106-01-02') {
                $total_nominal = (!empty($get_actual_plan_tagih)) ? $get_actual_plan_tagih->nominal_payment : 0;
                $pph = ($total_nominal * 2 / 100);
                $debit = $pph;
            }

            if ($item_coa_jurnal['no_perkiraan'] == '4101-01-01') {
                $total_nominal = (!empty($get_actual_plan_tagih)) ? $get_actual_plan_tagih->nominal_payment : 0;
                $dpp_lain_lain = ($total_nominal * 11 / 12);
                $ppn_persen = isset($get_invoicing->ppn_persen) ? (float)$get_invoicing->ppn_persen : 12;
                $ppn = ($dpp_lain_lain * $ppn_persen / 100);
                $pph = ($total_nominal * 2 / 100);

                $kredit = $total_nominal;
            }

            $hasil_jurnal .= '<tr>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= date('d-F-Y');
            $hasil_jurnal .= '<input type="hidden" name="tgl_jurnal_' . $no_coa_jurnal . '" value="' . date('Y-m-d') . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= $item_coa_jurnal['no_perkiraan'];
            $hasil_jurnal .= '<input type="hidden" name="coa_jurnal_' . $no_coa_jurnal . '" value="' . $item_coa_jurnal['no_perkiraan'] . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= $get_actual_plan_tagih->nm_company;
            $hasil_jurnal .= '<input type="hidden" name="id_company_' . $no_coa_jurnal . '" value="' . $get_actual_plan_tagih->id_company . '">';
            $hasil_jurnal .= '<input type="hidden" name="nm_company_' . $no_coa_jurnal . '" value="' . $get_actual_plan_tagih->nm_company . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= $item_coa_jurnal['nm_coa'];
            $hasil_jurnal .= '<input type="hidden" name="nm_coa_' . $no_coa_jurnal . '" value="' . $item_coa_jurnal['nm_coa'] . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-right">';
            $hasil_jurnal .= number_format($debit);
            $hasil_jurnal .= '<input type="hidden" name="debit_' . $no_coa_jurnal . '" value="' . $debit . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-right">';
            $hasil_jurnal .= number_format($kredit);
            $hasil_jurnal .= '<input type="hidden" name="kredit_' . $no_coa_jurnal . '" value="' . $kredit . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '</tr>';

            $total_debit += $debit;
            $total_kredit += $kredit;
        }

        $data = [
            'id_invoicing' => $id_invoicing,
            'data_invoice' => $get_invoicing,
            'data_actual_plan_tagih' => $get_actual_plan_tagih,
            'hasil_jurnal' => $hasil_jurnal,
            'total_debit' => $total_debit,
            'total_kredit' => $total_kredit
        ];

        $this->template->title('Edit Invoice');
        $this->template->set($data);
        $this->template->render('edit_invoice');
        $this->auditPage('Membuka form edit invoice', !empty($get_invoicing), 'legacy', array('id_invoicing' => $id_invoicing), 'not_found');
    }

    public function edit_invoicing_vuca($id_invoicing)
    {
        $this->beginAudit(__FUNCTION__);
        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id_invoicing);
        $get_invoicing = $this->db->get()->row();

        $this->db->select('a.*, c.nm_customer, c.address, COALESCE(d.id, e.id) as id_company, COALESCE(d.nm_company, e.nm_company) as nm_company');
        $this->db->from('kons_tr_actual_plan_tagih a');
        $this->db->join(DBCNL . '.kons_tr_penawaran b', 'b.id_quotation = a.id_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_spk_penawaran c', 'c.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_company d', 'd.id = b.company', 'left');
        $this->db->join(DBCNL . '.kons_tr_company e', 'e.id = c.id_company', 'left');
        $this->db->where('a.id', $get_invoicing->id_actual_plan_tagih);
        $get_actual_plan_tagih = $this->db->get()->row();

        $this->auditRestrict($this->viewPermission);

        require_once __DIR__.'/../libraries/Invoice_vuca.php';
        $journals=$this->db->query("SELECT * FROM tr_jurnal WHERE no_transaksi=? AND jenis_transaksi='Invoicing' ORDER BY id",array($id_invoicing))->result_array();
        // Jurnal yang belum posted akan ditulis ulang tanpa PPh saat disimpan; tampilkan hasil itu.
        $draft=!in_array('1',array_map('strval',array_column($journals,'sts')),true);
        if ($draft) {
            $journals=Invoice_vuca::without_pph($journals);
            foreach ($journals as &$line) $line['keterangan']=Invoice_vuca::description($line['nm_coa'],$get_invoicing->no_invoice,$get_invoicing->id_spk_penawaran);
            unset($line);
        }
        $hasil_jurnal=$this->load->view('vuca_journal_rows',array('journals'=>$journals),true);
        $total_debit=array_sum(array_column($journals,'debit'));
        $total_kredit=array_sum(array_column($journals,'kredit'));

        $data = [
            'id_invoicing' => $id_invoicing,
            'data_invoice' => $get_invoicing,
            'pph_removed' => $draft,
            'data_actual_plan_tagih' => $get_actual_plan_tagih,
            'hasil_jurnal' => $hasil_jurnal,
            'total_debit' => $total_debit,
            'total_kredit' => $total_kredit
        ];

        $this->template->title('Edit Invoice');
        $this->template->set($data);
        $this->template->render('edit_invoice_vuca');
        $this->auditPage('Membuka form edit invoice Vuca', !empty($get_invoicing), 'vuca', array('id_invoicing' => $id_invoicing), 'not_found');
    }

    /** Cetak Tanda Terima (INV-R-27). Isian dikirim bersama permintaan cetak dan tidak disimpan. */
    public function print_tanda_terima($id_invoicing = '', $id_company = '')
    {
        $this->beginAudit(__FUNCTION__);
        $this->receipt_print('Mencetak tanda terima', 'print_tanda_terima', $id_invoicing, $id_company, function ($invoice) {
            return array(
                'attn' => Invoice_receipt_print::text($this->input->post('attn'), 'Attn'),
                'ttd' => Invoice_receipt_print::text($this->input->post('ttd'), 'Nama penanda tangan'),
                'lampiran' => Invoice_receipt_print::attachments($this->input->post('lampiran_ket'), $this->input->post('lampiran_qty')),
                'tanggal' => Invoice_receipt_print::date_id(Invoice_receipt_print::receipt_date($this->input->post('tanggal'), $invoice->tanggal_invoice)),
            );
        });
    }

    /**
     * Cetak Alamat Amplop (INV-R-27). Alamat free text dari form; dikosongkan -> alamat data customer.
     * Alamat yang diketik dan berbeda dari tr_invoicing.address disimpan ke kolom itu (menggantikan INV-R-29 untuk alamat),
     * sehingga terisi otomatis di cetakan berikutnya. Berlaku untuk semua user yang boleh mencetak (izin View).
     */
    public function print_alamat_amplop($id_invoicing = '', $id_company = '')
    {
        // amplop_tersimpan: penanda ya/tidak di audit (nama field tanpa kata address/alamat: ditolak recorder); isi alamat tidak dicatat.
        $this->beginAudit(__FUNCTION__, array('amplop_tersimpan' => null));
        $this->receipt_print('Mencetak alamat amplop', 'print_alamat_amplop', $id_invoicing, $id_company, function ($invoice) {
            $alamat = Invoice_receipt_print::text($this->input->post('alamat'), 'Alamat', 500, false);
            return array(
                'attn' => Invoice_receipt_print::text($this->input->post('attn'), 'Up / Attn'),
                'alamat' => $alamat !== '' ? $alamat : trim((string) ($invoice->address ?? '')),
                'simpan_alamat' => $alamat,
            );
        });
    }

    /** True bila alamat tersimpan. Kegagalan tidak membatalkan cetakan: alamat tetap tercetak, hanya tidak tersimpan. */
    private function save_envelope_address($id_invoicing, $address, $stored)
    {
        if ($address === '' || $address === $stored) return false;
        try {
            return $this->db->update('tr_invoicing', array('address' => $address), array('id' => $id_invoicing)) !== false;
        } catch (Throwable $e) {
            return false;
        }
    }

    private function receipt_print($message, $view, $id_invoicing, $id_company, $fields)
    {
        $this->auditRestrict($this->viewPermission);
        require_once __DIR__ . '/../libraries/Invoice_receipt_print.php';
        $audit = array('id_invoicing' => $id_invoicing);
        $invoice = $this->db->get_where('tr_invoicing', array('id' => $id_invoicing))->row();
        if (!$invoice) {
            $this->auditPage($message, false, null, $audit, 'not_found');
            show_error('Invoice tidak ditemukan.', 404);
            return;
        }
        // Nilai tersimpan sebelum dilengkapi dari SPK/penawaran; pembanding untuk penyimpanan alamat amplop.
        $stored = trim((string) ($invoice->address ?? ''));
        try {
            if (!preg_match('/^\d{1,10}$/', (string) $id_company)) throw new InvalidArgumentException('Company wajib dipilih.');
            $invoice = $this->with_customer($invoice);
            // Non konsultasi: alamat kosong di invoice diambil dari penawarannya, sama dengan data tombol di tab Invoiced.
            if ((string) ($invoice->non_kons ?? '') === '1' && trim((string) ($invoice->address ?? '')) === '') {
                $quote = $this->db->get_where(DBCNL . '.kons_tr_penawaran_non_konsultasi', array('id_penawaran' => $invoice->id_penawaran))->row();
                $invoice->address = $quote->address ?? '';
            }
            $data = $fields($invoice) + array('invoice' => $invoice, 'kop' => Invoice_receipt_print::kop($id_company));
        } catch (InvalidArgumentException $e) {
            $this->auditPage($message, false, null, $audit, 'invalid_input');
            show_error($e->getMessage(), 400);
            return;
        }
        if (array_key_exists('simpan_alamat', $data)) {
            $address = $data['simpan_alamat'];
            unset($data['simpan_alamat']);
            $audit['amplop_tersimpan'] = $this->save_envelope_address($id_invoicing, $address, $stored);
        }
        $this->auditPage($message, true, null, $audit);
        $this->load->view($view, $data);
    }

    public function print_invoicing($id_invoicing, $id_company = 1)
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__ . '/../libraries/Invoice_consulting_service.php';
        require_once __DIR__ . '/../libraries/Invoice_calculation.php';
        $consultingInvoice = $this->db->get_where('tr_invoicing', array('id'=>$id_invoicing))->row_array();
        if (Invoice_consulting::is_new($consultingInvoice)) { return $this->consulting_form($consultingInvoice, null, 'print'); }
        if (Invoice_consulting::is_non_consulting($consultingInvoice)) return $this->non_consulting_form($consultingInvoice,null,'print');

        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id_invoicing);
        $get_invoicing = $this->db->get()->row();
        $get_invoicing = $this->with_customer($get_invoicing);

        $this->db->select('a.*');
        $this->db->from('kons_tr_actual_plan_tagih a');
        $this->db->where('a.id', $get_invoicing->id_actual_plan_tagih);
        $get_actual_plan_tagih = Invoice_calculation::plan_or_invoice($this->db->get()->row(), $get_invoicing);

        $this->auditRestrict($this->viewPermission);

        $data = [
            'id_invoicing' => $id_invoicing,
            'data_invoice' => $get_invoicing,
            'data_actual_plan_tagih' => $get_actual_plan_tagih,
            'id_company' => $id_company
        ];


        // $this->template->title('Print Invoice');
        // $this->template->set($data);
        // $this->template->render('edit_invoice');

        $this->auditPage('Mencetak invoice', !empty($get_invoicing), 'legacy', array('id_invoicing' => $id_invoicing), 'not_found');
        $this->load->view('print_invoice', $data);
    }

    public function print_invoice_non_kons($id_invoicing, $id_company = 1)
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__.'/../libraries/Invoice_consulting_service.php';
        $modern=$this->db->get_where('tr_invoicing',array('id'=>$id_invoicing))->row_array();
        if (Invoice_consulting::is_non_consulting($modern)) return $this->non_consulting_form($modern,null,'print',$id_company);
        $this->auditRestrict($this->viewPermission);

        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id_invoicing);
        $get_invoicing = $this->db->get()->row();

        $this->db->select('a.*');
        $this->db->from('tr_invoice_detail_non_kons a');
        $this->db->where('a.id_header', $id_invoicing);
        $get_invoice_detail = $this->db->get()->result();

        $this->db->select('a.*');
        $this->db->from(DBCNL . '.kons_tr_penawaran_non_konsultasi a');
        $this->db->where('a.id_penawaran', $get_invoicing->id_penawaran);
        $get_penawaran = $this->db->get()->row();

        $data = [
            'id_invoicing' => $id_invoicing,
            'data_invoice' => $get_invoicing,
            'data_invoice_detail' => $get_invoice_detail,
            'data_penawaran' => $get_penawaran,
            'id_company' => $id_company
        ];


        // $this->template->title('Print Invoice');
        // $this->template->set($data);
        // $this->template->render('edit_invoice');

        $this->auditPage('Mencetak invoice non konsultasi', !empty($get_invoicing), 'non_kons', array('id_invoicing' => $id_invoicing), 'not_found');
        $this->load->view('print_invoice_non_konsultasi', $data);
    }

    public function print_invoicing_vuca($id_invoicing, $id_company = 1)
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__ . '/../libraries/Invoice_calculation.php';
        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id_invoicing);
        $get_invoicing = $this->db->get()->row();
        $get_invoicing = $this->with_customer($get_invoicing);

        $this->db->select('a.*');
        $this->db->from('kons_tr_actual_plan_tagih a');
        $this->db->where('a.id', $get_invoicing->id_actual_plan_tagih);
        $get_actual_plan_tagih = Invoice_calculation::plan_or_invoice($this->db->get()->row(), $get_invoicing);

        $this->auditRestrict($this->viewPermission);

        $data = [
            'id_invoicing' => $id_invoicing,
            'data_invoice' => $get_invoicing,
            'data_actual_plan_tagih' => $get_actual_plan_tagih,
            'id_company' => $id_company
        ];

        $this->auditPage('Mencetak invoice Vuca', !empty($get_invoicing), 'vuca', array('id_invoicing' => $id_invoicing), 'not_found');
        $this->load->view('print_invoice_vuca', $data);
    }

    public function print_kwitansi($id, $id_company = 1)
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);

        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id);
        $get_invoicing = $this->db->get()->row();

        $data = [
            'data_invoice' => $get_invoicing,
            'id_company' => $id_company
        ];

        $this->auditPage('Mencetak kwitansi', !empty($get_invoicing), 'legacy', array('id_invoicing' => $id), 'not_found');
        $this->load->view('print_kwitansi', $data);
    }

    public function print_kwitansi_vuca($id, $id_company = 4)
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);

        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id);
        $get_invoicing = $this->db->get()->row();

        $data = [
            'data_invoice' => $get_invoicing,
            'id_company' => $id_company
        ];

        $this->auditPage('Mencetak kwitansi Vuca', !empty($get_invoicing), 'vuca', array('id_invoicing' => $id), 'not_found');
        $this->load->view('print_kwitansi_vuca', $data);
    }

    public function save_invoice()
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__ . '/../libraries/Invoice_consulting_service.php';
        $service = new Invoice_consulting_service($this);
        $result = $service->save_invoice($this->input->post());
        echo json_encode($result);
        $this->auditMutation('Menyimpan invoice konsultasi', $result, 'consulting');
    }


    public function save_invoice_vuca()
    {
        return $this->write_vuca(false);
    }

    private function write_vuca($edit)
    {
        require_once __DIR__.'/../libraries/Invoice_writer.php';
        $action=$edit?'update_invoice_vuca':'save_invoice_vuca';
        $recorder=null; $owns=false;
        try {
            $this->load->library('Module_audit_recorder');
            $ci =& get_instance();
            $recorder=$ci->module_audit_recorder;
            $owns=$recorder->begin('invoicing',$action,array('data'=>array('invoice_type'=>'vuca')),array('invoice_type','reason','outcome'));
        } catch (Throwable $error) { log_message('error','Vuca audit unavailable.'); }
        // Penolakan akses dicatat sebelum restrict() mengalihkan/menghentikan request.
        if ($owns && !has_permission($edit?$this->managePermission:$this->addPermission)) {
            $recorder->complete('Akses invoice Vuca ditolak',0,array('data'=>array('invoice_type'=>'vuca','reason'=>'permission_denied','outcome'=>'denied'),'sql'=>null));
        }
        $this->auth->restrict($edit?$this->managePermission:$this->addPermission);
        try {
            $writer=new Invoice_writer($this->db,$this->accounting_vuca,$this->Invoicing_model,$this->auth,DBCNL);
            $result=$writer->save('vuca',$edit,$this->input->post());
        } catch (Throwable $error) {
            $result=array('status'=>0,'msg'=>'Proses invoice Vuca gagal; muat ulang form.');
        }
        try {
            if ($owns) $recorder->complete('Invoice Vuca: '.$action,$result['status'],
                array('data'=>array('outcome'=>$result['status']?'committed':'rejected','reason'=>$result['status']?null:'rejected'),'sql'=>null));
        } catch (Throwable $error) { log_message('error','Vuca audit completion unavailable.'); }
        echo json_encode($result);
    }

    public function update_invoice()
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__ . '/../libraries/Invoice_consulting_service.php';
        $consultingId = $this->input->post('id_invoicing');
        if (!is_scalar($consultingId)) {
            echo json_encode(array('status'=>0,'msg'=>'ID invoice tidak valid.'));
            $this->completeAudit('Update invoice gagal', 0, array('reason' => 'invalid_id', 'outcome' => 'rejected'));
            return;
        }
        $consultingInvoice = $this->db->get_where('tr_invoicing', array('id'=>$consultingId))->row_array();
        if (Invoice_consulting::is_new($consultingInvoice)) {
            $service = new Invoice_consulting_service($this);
            $result = $service->save_invoice($this->input->post(), true);
            echo json_encode($result);
            $this->auditMutation('Menyimpan perubahan invoice konsultasi', $result, 'consulting', array('id_invoicing' => $consultingId));
            return;
        }

        $this->legacy_consulting_boundary('legacy_update_invoice','id_invoicing');
        $this->auditFinish('Update invoice tidak diproses');
    }


    private function legacy_update_invoice()
    {
        $post = $this->input->post();

        $id = $post['id_invoicing'];

        $arr_update = [
            'tanggal_invoice' => $post['tanggal_invoice'],
            'no_invoice' => $post['nomor_invoice'],
            'no_po' => $post['no_po'],
            'no_faktur' => $post['nomor_faktur'],
            'ppn_persen' => $post['ppn_persen'] ?? 12,
            'pajak' => $post['ppn_jurnal'] ?? 0,
            'total_akhir' => $post['tagihan_ppn_jurnal'] ?? 0,
            'ppn_jurnal' => $post['ppn_jurnal'] ?? 0,
            'tagihan_ppn_jurnal' => $post['tagihan_ppn_jurnal'] ?? 0,
            'total_akhir_jurnal' => $post['total_akhir_jurnal'] ?? 0,
            'saldo_piutang' => $post['total_akhir_jurnal'] ?? 0,
            'saldo_piutang_tanpa_pph' => $post['tagihan_ppn_jurnal'] ?? 0
        ];

        $arr_coa_jurnal = ['1102-01-01', '1106-01-02', '2104-01-07', '4101-01-01'];

        $this->accounting->select('a.no_perkiraan, a.nama as nm_coa');
        $this->accounting->from('coa_master a');
        $this->accounting->where_in('a.no_perkiraan', $arr_coa_jurnal);
        $get_coa_jurnal = $this->accounting->get()->result_array();

        $arr_insert_jurnal = [];

        $no_coa_jurnal = 0;
        foreach ($get_coa_jurnal as $item) {
            $no_coa_jurnal++;

            $no_jurnal = $this->Invoicing_model->generate_id_invoice_jurnal($no_coa_jurnal);
            $keterangan = $item['nm_coa'] . ' - ' . $id;
            $tgl_jurnal = $post['tgl_jurnal_' . $no_coa_jurnal];
            $coa_jurnal = $post['coa_jurnal_' . $no_coa_jurnal];
            $id_company = $post['id_company_' . $no_coa_jurnal];
            $nm_company = $post['nm_company_' . $no_coa_jurnal];
            $nm_coa = $post['nm_coa_' . $no_coa_jurnal];
            $debit = $post['debit_' . $no_coa_jurnal];
            $kredit = $post['kredit_' . $no_coa_jurnal];


            $arr_insert_jurnal[] = [
                'no_jurnal' => $no_jurnal,
                'tgl_jurnal' => $tgl_jurnal,
                'coa' => $coa_jurnal,
                'id_company' => $id_company,
                'nm_company' => $nm_company,
                'nm_coa' => $nm_coa,
                'debit' => $debit,
                'kredit' => $kredit,
                'keterangan' => $keterangan,
                'sts' => 0,
                'no_transaksi' => $id,
                'jenis_transaksi' => 'Invoicing',
                'created_by' => $this->auth->user_id(),
                'created_date' => date('Y-m-d H:i:s')
            ];
        }

        $this->db->trans_begin();

        $check_jurnal = $this->db->get_where('tr_jurnal', ['no_transaksi' => $id, 'jenis_transaksi' => 'Invoicing', 'sts' => '1'])->num_rows();
        if ($check_jurnal > 0) {
            $this->db->trans_rollback();
            echo json_encode([
                'status' => 0,
                'msg' => 'Invoice tidak dapat diupdate karena jurnal sudah diposting!'
            ]);
            $this->completeAudit('Update invoice ditolak: jurnal sudah diposting', 0, array('id_invoicing' => $id, 'invoice_type' => 'legacy', 'reason' => 'journal_posted', 'outcome' => 'rejected'));
            return;
        }

        $delete_jurnal = $this->db->delete('tr_jurnal', ['no_transaksi' => $id, 'jenis_transaksi' => 'Invoicing']);

        $valid = 1;
        $msg = '';
        $auditReason = null;
        $update_invoice = $this->db->update('tr_invoicing', $arr_update, ['id' => $post['id_invoicing']]);

        $insert_jurnal = $this->db->insert_batch('tr_jurnal', $arr_insert_jurnal);

        if (!$delete_jurnal) {
            $this->db->trans_rollback();

            $valid = 0;
            $msg = $this->db->error()['message'] ?: 'Gagal menghapus jurnal lama';
            $auditReason = 'delete_failed';
        } else if (!$update_invoice) {
            $this->db->trans_rollback();

            $valid = 0;
            $msg = $this->db->error($update_invoice)['message'];
            $auditReason = 'update_failed';
        } else if (!$insert_jurnal) {
            $this->db->trans_rollback();

            $valid = 0;
            $msg = $this->db->error($insert_jurnal)['message'];
            $auditReason = 'insert_failed';
        } else {
            if ($this->db->trans_status() === false) {
                $this->db->trans_rollback();

                $valid = 0;
                $msg = 'Please try again later !';
                $auditReason = 'transaction_failed';
            } elseif ($this->db->trans_commit() === false) {
                // Sukses ditentukan dari nilai balik commit (CI3), bukan trans_status().
                $this->db->trans_rollback();

                $valid = 0;
                $msg = 'Please try again later !';
                $auditReason = 'commit_failed';
            } else {
                $valid = 1;
                $msg = 'Data has been updated !';
            }
        }

        echo json_encode([
            'status' => $valid,
            'msg' => $msg
        ]);
        $this->completeAudit($valid ? 'Menyimpan perubahan invoice' : 'Menyimpan perubahan invoice gagal', $valid,
            array('id_invoicing' => $id, 'invoice_type' => 'legacy', 'reason' => $valid ? null : $auditReason, 'outcome' => $valid ? 'committed' : 'rejected'));
    }

    public function update_invoice_vuca()
    {
        return $this->write_vuca(true);
    }



    public function save_keterangan_print()
    {
        $this->beginAudit(__FUNCTION__);
        $post = $this->input->post();
        if ($this->non_consulting_print_note($post)) return;

        $this->db->trans_begin();
        $auditReason = 'failed';

        try {
            $get_invoicing = $this->db->get_where('tr_invoicing', ['id' => $post['id']])->row();

            $get_jurnal = $this->db->get_where('tr_jurnal', ['jenis_transaksi' => 'Invoicing', 'no_transaksi' => $post['id']])->result();

            if (!empty($get_jurnal) && $get_jurnal[0]->sts == '0') {
                $get_company = $this->consultant->get_where('kons_tr_company', ['id' => $post['company']])->row();

                $id_company = (!empty($get_company->id)) ? $get_company->id : '';
                $nm_company = (!empty($get_company->nm_company)) ? $get_company->nm_company : '';

                $update_jurnal_company = $this->db->update('tr_jurnal', ['id_company' => $id_company, 'nm_company' => $nm_company], ['jenis_transaksi' => 'Invoicing', 'no_transaksi' => $post['id']]);
                if ($update_jurnal_company === false) {
                    $auditReason = 'update_failed';
                    throw new Exception('Gagal memperbarui jurnal invoice.');
                }
            }

            $update_inv = $this->db->update('tr_invoicing', ['print_keterangan' => $post['keterangan_print']], ['id' => $post['id']]);
            if ($update_inv === false) {
                $auditReason = 'update_failed';
                throw new Exception('Gagal menyimpan keterangan print.');
            }


            // if ($this->db->trans_status() === false) {
            //     $this->db->trans_rollback();

            //     $valid = 0;
            //     $msg = 'Please try again later !';
            // } else {
            //     $this->db->trans_commit();

            //     $valid = 1;
            //     $msg = 'Data has been updated !';
            // }

            // Sukses ditentukan dari nilai balik commit (CI3); sebelumnya tidak diperiksa.
            if ($this->db->trans_commit() === false) {
                $auditReason = 'commit_failed';
                throw new Exception('Gagal menyimpan data, silakan coba lagi.');
            }

            http_response_code(200);

            echo json_encode([
                'status' => 1,
                'msg' => 'Data has been saved !'
            ]);
            $this->completeAudit('Menyimpan keterangan print invoice', 1, array('id_invoicing' => $post['id'], 'invoice_type' => 'legacy', 'outcome' => 'saved'));
        } catch (Exception $e) {
            $this->db->trans_rollback();

            http_response_code(500);

            $response = [
                'status' => 0,
                'msg' => $e->getMessage()
            ];

            echo json_encode($response);
            $this->completeAudit('Menyimpan keterangan print invoice gagal', 0, array('id_invoicing' => isset($post['id']) ? $post['id'] : null, 'invoice_type' => 'legacy', 'reason' => $auditReason, 'outcome' => 'failed'));
        }
    }

    public function save_keterangan_print_vuca()
    {
        $this->beginAudit(__FUNCTION__);
        $post = $this->input->post();
        if ($this->non_consulting_print_note($post)) return;

        $this->db->trans_begin();

        $update_inv = $this->db->update('tr_invoicing', ['print_keterangan' => $post['keterangan_print']], ['id' => $post['id']]);
        if (!$update_inv) {
            $this->db->trans_rollback();

            // Perilaku lama (print_r + exit) dipertahankan; hasil dicatat sebelum keluar.
            $this->completeAudit('Menyimpan keterangan print invoice Vuca gagal', 0, array('id_invoicing' => $post['id'], 'invoice_type' => 'vuca', 'reason' => 'update_failed', 'outcome' => 'failed'));
            print_r($this->db->last_query());
            exit;
        }

        $auditReason = null;
        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();

            $auditReason = 'transaction_failed';
            $valid = 0;
            $msg = 'Please try again later !';
        } elseif ($this->db->trans_commit() === false) {
            // Sukses ditentukan dari nilai balik commit (CI3), bukan trans_status().
            $this->db->trans_rollback();

            $auditReason = 'commit_failed';
            $valid = 0;
            $msg = 'Please try again later !';
        } else {
            $valid = 1;
            $msg = 'Data has been updated !';
        }

        echo json_encode([
            'status' => $valid,
            'msg' => $msg
        ]);
        $this->completeAudit($valid ? 'Menyimpan keterangan print invoice Vuca' : 'Menyimpan keterangan print invoice Vuca gagal', $valid,
            array('id_invoicing' => $post['id'], 'invoice_type' => 'vuca', 'reason' => $valid ? null : $auditReason, 'outcome' => $valid ? 'saved' : 'failed'));
    }

    public function save_keterangan_print_non_kons()
    {
        $this->beginAudit(__FUNCTION__);
        $post = $this->input->post();
        if ($this->non_consulting_print_note($post)) return;

        $this->db->trans_begin();
        $auditReason = 'failed';

        try {
            $get_invoicing = $this->db->get_where('tr_invoicing', ['id' => $post['id']])->row();

            $get_jurnal = $this->db->get_where('tr_jurnal', ['jenis_transaksi' => 'Invoicing', 'no_transaksi' => $post['id']])->result();

            if (!empty($get_jurnal) && $get_jurnal[0]->sts == '0') {
                $get_company = $this->consultant->get_where('kons_tr_company', ['id' => $post['company']])->row();

                $id_company = (!empty($get_company->id)) ? $get_company->id : '';
                $nm_company = (!empty($get_company->nm_company)) ? $get_company->nm_company : '';

                $update_jurnal_company = $this->db->update('tr_jurnal', ['id_company' => $id_company, 'nm_company' => $nm_company], ['jenis_transaksi' => 'Invoicing', 'no_transaksi' => $post['id']]);
                if ($update_jurnal_company === false) {
                    $auditReason = 'update_failed';
                    throw new Exception('Gagal memperbarui jurnal invoice.');
                }
            }

            $update_inv = $this->db->update('tr_invoicing', ['print_keterangan' => $post['keterangan_print']], ['id' => $post['id']]);
            if ($update_inv === false) {
                $auditReason = 'update_failed';
                throw new Exception('Gagal menyimpan keterangan print.');
            }


            // if ($this->db->trans_status() === false) {
            //     $this->db->trans_rollback();

            //     $valid = 0;
            //     $msg = 'Please try again later !';
            // } else {
            //     $this->db->trans_commit();

            //     $valid = 1;
            //     $msg = 'Data has been updated !';
            // }

            // Sukses ditentukan dari nilai balik commit (CI3); sebelumnya tidak diperiksa.
            if ($this->db->trans_commit() === false) {
                $auditReason = 'commit_failed';
                throw new Exception('Gagal menyimpan data, silakan coba lagi.');
            }

            http_response_code(200);

            echo json_encode([
                'status' => 1,
                'msg' => 'Data has been saved !'
            ]);
            $this->completeAudit('Menyimpan keterangan print invoice non konsultasi', 1, array('id_invoicing' => $post['id'], 'invoice_type' => 'non_kons', 'outcome' => 'saved'));
        } catch (Exception $e) {
            $this->db->trans_rollback();

            http_response_code(500);

            $response = [
                'status' => 0,
                'msg' => $e->getMessage()
            ];

            echo json_encode($response);
            $this->completeAudit('Menyimpan keterangan print invoice non konsultasi gagal', 0, array('id_invoicing' => isset($post['id']) ? $post['id'] : null, 'invoice_type' => 'non_kons', 'reason' => $auditReason, 'outcome' => 'failed'));
        }
    }

    public function save_keterangan_print_kwitansi()
    {
        $this->beginAudit(__FUNCTION__);
        $post = $this->input->post();
        if ($this->non_consulting_print_note($post)) return;

        $this->db->trans_begin();
        $auditReason = 'failed';

        try {
            $get_invoicing = $this->db->get_where('tr_invoicing', ['id' => $post['id']])->row();

            $get_jurnal = $this->db->get_where('tr_jurnal', ['jenis_transaksi' => 'Invoicing', 'no_transaksi' => $post['id']])->result();

            if (!empty($get_jurnal) && $get_jurnal[0]->sts == '0') {
                $get_company = $this->consultant->get_where('kons_tr_company', ['id' => $post['company']])->row();

                $id_company = (!empty($get_company->id)) ? $get_company->id : '';
                $nm_company = (!empty($get_company->nm_company)) ? $get_company->nm_company : '';

                $update_jurnal_company = $this->db->update('tr_jurnal', ['id_company' => $id_company, 'nm_company' => $nm_company], ['jenis_transaksi' => 'Invoicing', 'no_transaksi' => $post['id']]);
                if ($update_jurnal_company === false) {
                    $auditReason = 'update_failed';
                    throw new Exception('Gagal memperbarui jurnal invoice.');
                }
            }

            $update_inv = $this->db->update('tr_invoicing', ['print_keterangan' => $post['keterangan_print']], ['id' => $post['id']]);
            if ($update_inv === false) {
                $auditReason = 'update_failed';
                throw new Exception('Gagal menyimpan keterangan print.');
            }

            // Sukses ditentukan dari nilai balik commit (CI3); sebelumnya tidak diperiksa.
            if ($this->db->trans_commit() === false) {
                $auditReason = 'commit_failed';
                throw new Exception('Gagal menyimpan data, silakan coba lagi.');
            }

            http_response_code(200);

            echo json_encode([
                'status' => 1,
                'msg' => 'Data has been saved !'
            ]);
            $this->completeAudit('Menyimpan keterangan print kwitansi', 1, array('id_invoicing' => $post['id'], 'invoice_type' => 'legacy', 'outcome' => 'saved'));
        } catch (Exception $e) {
            $this->db->trans_rollback();

            http_response_code(500);

            $response = [
                'status' => 0,
                'msg' => $e->getMessage()
            ];

            echo json_encode($response);
            $this->completeAudit('Menyimpan keterangan print kwitansi gagal', 0, array('id_invoicing' => isset($post['id']) ? $post['id'] : null, 'invoice_type' => 'legacy', 'reason' => $auditReason, 'outcome' => 'failed'));
        }
    }

    public function save_keterangan_print_kwitansi_vuca()
    {
        $this->beginAudit(__FUNCTION__);
        $post = $this->input->post();
        if ($this->non_consulting_print_note($post)) return;

        $this->db->trans_begin();

        $update_inv = $this->db->update('tr_invoicing', ['print_keterangan' => $post['keterangan_print']], ['id' => $post['id']]);
        if (!$update_inv) {
            $this->db->trans_rollback();

            // Perilaku lama (print_r + exit) dipertahankan; hasil dicatat sebelum keluar.
            $this->completeAudit('Menyimpan keterangan print kwitansi Vuca gagal', 0, array('id_invoicing' => $post['id'], 'invoice_type' => 'vuca', 'reason' => 'update_failed', 'outcome' => 'failed'));
            print_r($this->db->last_query());
            exit;
        }

        $auditReason = null;
        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();

            $auditReason = 'transaction_failed';
            $valid = 0;
            $msg = 'Please try again later !';
        } elseif ($this->db->trans_commit() === false) {
            // Sukses ditentukan dari nilai balik commit (CI3), bukan trans_status().
            $this->db->trans_rollback();

            $auditReason = 'commit_failed';
            $valid = 0;
            $msg = 'Please try again later !';
        } else {
            $valid = 1;
            $msg = 'Data has been updated !';
        }

        echo json_encode([
            'status' => $valid,
            'msg' => $msg
        ]);
        $this->completeAudit($valid ? 'Menyimpan keterangan print kwitansi Vuca' : 'Menyimpan keterangan print kwitansi Vuca gagal', $valid,
            array('id_invoicing' => $post['id'], 'invoice_type' => 'vuca', 'reason' => $valid ? null : $auditReason, 'outcome' => $valid ? 'saved' : 'failed'));
    }

    public function get_data_spk()
    {
        $this->beginAudit(__FUNCTION__);
        $this->Invoicing_model->get_data_spk();
        $this->auditPage('Data SPK invoicing diambil', true);
    }

    private function invoiced_filters($src)
    {
        $pick = function ($k) use ($src) { $v = $src($k); return is_scalar($v) ? trim((string)$v) : ''; };
        return ['tahun' => $pick('filter_tahun'), 'bulan' => $pick('filter_bulan'), 'company' => $pick('filter_company'),
            'ppn' => $pick('filter_ppn'), 'search' => $pick('filter_search')];
    }

    /** Card Total Invoiced (UMKM-FR-07): query yang sama dengan ekspor. */
    public function invoiced_summary()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        $rows = $this->Invoicing_model->invoiced_rows($this->invoiced_filters(function ($k) { return $this->input->post($k); }));
        $t = $this->Invoicing_model->invoiced_totals($rows);
        $this->output->set_content_type('application/json')->set_output(json_encode($t));
        $this->completeAudit('Ringkasan invoiced diambil', 1, array('row_count' => $t['count'], 'outcome' => 'rendered'));
    }

    /** Ekspor .xlsx tab Invoiced; baris Total memakai rumus SUM. Tanpa baris -> ditolak. */
    public function download_invoiced()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);
        $f = $this->invoiced_filters(function ($k) { return $this->input->get($k); });
        $rows = $this->Invoicing_model->invoiced_rows($f);
        if (!$rows) {
            $this->completeAudit('Ekspor invoiced ditolak: tidak ada baris', 0, array('row_count' => 0, 'reason' => 'empty', 'outcome' => 'rejected'));
            show_error('Tidak ada invoice pada filter ini, ekspor dibatalkan.', 404);
            return;
        }
        $out = [];
        foreach ($rows as $item) {
            $m = $this->Invoicing_model->money_for($item);
            $date = (!empty($item->tanggal_invoice) && strpos((string)$item->tanggal_invoice, '0000-00-00') !== 0) ? substr((string)$item->tanggal_invoice, 0, 10) : '';
            $out[] = ['no_invoice' => (string)$item->no_invoice, 'tanggal' => $date, 'no_spk' => (string)$item->id_spk_penawaran, 'no_po' => (string)$item->no_po,
                'no_faktur' => (string)$item->no_faktur, 'customer' => (string)$item->nm_customer, 'project' => (string)$item->nm_project, 'leader' => (string)$item->nm_project_leader,
                'sales_name' => (string)$item->nm_sales, 'company' => (string)$item->company_name, 'top' => (string)$item->term_payment, 'persen_top' => (string)$item->persen_payment,
                'tax_label' => $this->Invoicing_model->tax_label_for($item->tax_treatment ?? ''), 'sales' => $m['sales'] ?? null, 'dpp' => $m === null ? null : Invoice_calculation::cents(number_format((float)$item->dpp_nilai_lain, 2, '.', '')),
                'ppn' => $m['ppn'] ?? null, 'gross' => $m['gross'] ?? null, 'saldo' => $m['saldo'] ?? null,
                'status' => (($item->jenis ?? '') === 'non_kons' && (string)($item->sts_close ?? '') === '1') ? 'Close' : 'Invoiced'];
        }
        $label = function ($v, $all) { return $v === '' ? $all : $v; };
        $bulanNama = Xlsx_export::MONTHS_ID;
        $bulan = ($f['bulan'] !== '' && isset($bulanNama[(int)$f['bulan']])) ? $bulanNama[(int)$f['bulan']] : 'Semua bulan';
        $text = 'Tahun: ' . ($f['tahun'] === 'all' ? 'Semua' : ($f['tahun'] === '' ? date('Y') : $f['tahun'])) . ' | Bulan: ' . $bulan . ' | Company: ' . $label($f['company'], 'Semua')
            . ' | Perlakuan PPN: ' . ($f['ppn'] === '' ? 'Semua' : $this->Invoicing_model->tax_label_for($f['ppn'])) . ($f['search'] !== '' ? ' | Cari: ' . $f['search'] : '');
        $slug = function ($v) { return $v === '' ? 'Semua' : preg_replace('/[^A-Za-z0-9]+/', '', $v); };
        $name = 'Invoiced_' . $slug($f['tahun'] === 'all' ? 'Semua' : $f['tahun']) . '_' . $slug($bulan === 'Semua bulan' ? '' : $bulan) . '_' . $slug($f['company']) . '_' . $slug($f['ppn']) . '.xlsx';
        $this->completeAudit('Mengunduh excel invoiced', 1, array('row_count' => count($out), 'outcome' => 'generated'));
        require_once APPPATH . 'libraries/Xlsx_export.php';
        Xlsx_export::download(Xlsx_export::invoiced_spec($out, $text, $name), $name);
    }

    public function download_excel()
    {
        $this->beginAudit(__FUNCTION__);
        $filter_status = $this->input->get('filter_status');
        $filter_tahun = $this->input->get('filter_tahun');
        $filter_bulan = $this->input->get('filter_bulan');
        $filter_company = $this->input->get('filter_company');

        if ($this->db->field_exists('consulting_version','tr_invoicing')) {
            $this->db->select('f.consulting_version,f.tax_treatment,f.total_nominal,f.dpp_nilai_lain,f.ppn_jurnal,f.tagihan_ppn_jurnal,f.total_akhir_jurnal,f.saldo_piutang');
        }
        // Company mengikuti daftar: kons_tr_penawaran.company, cadangan kons_tr_spk_penawaran.id_company.
        $this->db->select('a.*, COALESCE(e.nm_company, g.nm_company) as nm_company, c.nm_customer, d.nm_paket as nm_project, c.nm_project_leader, c.nm_sales, f.no_invoice, f.tanggal_invoice');
        $this->db->from('kons_tr_plan_tagih_detail a');
        $this->db->join(DBCNL . '.kons_tr_penawaran b', 'b.id_quotation = a.id_penawaran');
        $this->db->join(DBCNL . '.kons_tr_spk_penawaran c', 'c.id_spk_penawaran = a.id_spk_penawaran');
        $this->db->join(DBCNL . '.kons_master_konsultasi_header d', 'd.id_konsultasi_h = c.id_project');
        $this->db->join(DBCNL . '.kons_tr_company e', 'e.id = b.company', 'left');
        $this->db->join(DBCNL . '.kons_tr_company g', 'g.id = c.id_company', 'left');
        $this->db->join('tr_invoicing f', 'f.id_detail_plan_tagih = a.id', 'left');
        $this->db->where('a.status_terakhir', '1');

        if ($filter_status == 'uninvoiced') {
            $this->db->where('a.sts_invoice !=', '1');
        } elseif ($filter_status == 'invoiced') {
            $this->db->where('a.sts_invoice', '1');
        }
        // Filter opsional (UI selalu mengirim tahun); tanpa filter, ekspor lama tidak berubah. Nilai tidak valid diabaikan.
        if (is_scalar($filter_tahun) && preg_match('/^\d{4}$/', (string)$filter_tahun)) {
            $this->db->where("(IF(a.sts_invoice = '1', YEAR(f.tanggal_invoice), YEAR(a.tgl_aktual_plan_tagih)) = " . (int)$filter_tahun . ")", null, false);
        }
        if (is_scalar($filter_bulan) && preg_match('/^(?:[1-9]|1[0-2])$/', (string)$filter_bulan)) {
            $this->db->where('MONTH(f.tanggal_invoice) =', (int)$filter_bulan, false);
        }
        $company_ids = $this->Invoicing_model->company_ids($filter_company);
        if ($company_ids) {
            $this->db->where('COALESCE(e.id, g.id) IN (' . implode(',', $company_ids) . ')', null, false);
        }

        $this->db->group_by('a.id');
        $this->db->order_by('a.id', 'desc');
        $get_data = $this->db->get()->result();

        // Dicatat sebelum view karena view langsung mengirim header dan isi file.
        $this->completeAudit('Mengunduh excel invoicing', 1, array('filter_status' => $filter_status, 'row_count' => is_array($get_data) ? count($get_data) : 0, 'outcome' => 'generated'));
        $this->load->view('download_excel', ['list_data' => $get_data]);
    }

    // public function _render_status_invoice_non_konsultasi($id_penawaran)
    // {
    //     $get_invoice_non_kons = $this->Invoicing_model->get_invoice_non_kons($id_penawaran);

    //     $status = '<span class="badge bg-yellow">Draft</span>';
    //     if (count($get_invoice_non_kons) > 0) {
    //         $status = '<span class="badge bg-green">Invoice Created</span>';
    //     }

    //     return $status;
    // }

    public function _render_status_invoice_non_kons($id)
    {
        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id);
        $data_invoice = $this->db->get()->row();

        $status = '<div class="badge bg-green">Invoice Created</div>';
        if ($data_invoice->sts_close == '1') {
            $status = '<div class="badge bg-red">Closed</div>';
        }

        return $status;
    }

    public function _render_action_invoice_non_kons($id)
    {
        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id);
        $data_invoice = $this->db->get()->row();

        $btn_view = '';
        if (has_permission($this->viewPermission)) {
            $btn_view = '<a href="' . base_url('invoicing/view_invoice_non_kons/' . $id) . '" class="btn btn-sm btn-info" title="View Invoice Non Konsultasi"><i class="fa fa-eye"></i></a>';
        }

        $btn_revisi = '';
        $btn_close = '';
        if (has_permission($this->managePermission)) {
            $btn_revisi = '<a href="' . base_url('invoicing/edit_invoice_non_kons/' . $id) . '" class="btn btn-sm btn-warning" title="Edit Invoice Non KOnsultasi"><i class="fa fa-pencil"></i></a>';

            $btn_close = '<button type="button" class="btn btn-sm btn-danger close_invoice_non_kons" data-id="' . $id . '" title="Close Invoice"><i class="fa fa-close"></i></button>';
        }

        $btn_print = '<a href="javascript:void(0);" class="btn btn-sm btn-primary pilih_print_inv_non_kons" data-id_inv="' . $id . '" title="Print Invoice Non Konsultasi" data-toggle="modal" data-target="#modal_print_non_kons"><i class="fa fa-print"></i></a>';
        if ($data_invoice->sts_close == '1') {
            $btn_print = '<a href="javascript:void(0);" class="btn btn-sm btn-primary pilih_print_inv_non_kons" data-id_inv="' . $id . '" title="Print Invoice Non Konsultasi" data-toggle="modal" data-target="#modal_print_non_kons"><i class="fa fa-print"></i></a>';

            $btn_view = '';
            $btn_revisi = '';
            $btn_close = '';
        }

        $btn_print_kwitansi = '<a href="javascript:void(0);" class="btn btn-sm btn-default pilih_print_kwitansi" data-id_inv="' . $id . '" title="Print Kwitansi" data-toggle="modal" data-target="#modal_print_kwitansi"><i class="fa fa-file-pdf-o"></i></a>';



        $buttons = $btn_view . ' ' . $btn_revisi . ' ' . $btn_print . ' ' . $btn_print_kwitansi;
        return $buttons;
    }


    public function get_data_quotation_non_konsultasi()
    {
        $this->beginAudit(__FUNCTION__);
        $draw = $this->input->post('draw', true);
        $length = $this->input->post('length', true);
        $start = $this->input->post('start', true);
        $search = $this->input->post('search', true);

        // Count all records (tanpa filter search)
        $this->db->from('tr_invoicing a');
        $this->db->join(DBCNL . '.kons_tr_penawaran_non_konsultasi b', 'b.id_penawaran = a.id_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_company c', "c.id = CASE WHEN a.consulting_version=3 THEN a.consulting_company_id ELSE b.id_company END", 'left', false);
        $this->db->where('a.non_kons', '1');
        $count_all = $this->db->count_all_results();

        // Count filtered records (dengan filter search)
        $this->db->from('tr_invoicing a');
        $this->db->join(DBCNL . '.kons_tr_penawaran_non_konsultasi b', 'b.id_penawaran = a.id_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_company c', "c.id = CASE WHEN a.consulting_version=3 THEN a.consulting_company_id ELSE b.id_company END", 'left', false);
        $this->db->where('a.non_kons', '1');
        if (!empty($search['value'])) {
            $this->db->group_start();
            $this->db->like('c.nm_company', $search['value'], 'both');
            $this->db->or_like('a.nm_customer', $search['value'], 'both');
            $this->db->or_like('a.no_invoice', $search['value'], 'both');
            $this->db->or_like('a.id_penawaran', $search['value'], 'both');
            $this->db->or_like('b.keterangan_penawaran', $search['value'], 'both');
            $this->db->or_like('b.pic', $search['value'], 'both');
            $this->db->group_end();
        }
        $count_filtered = $this->db->count_all_results();

        // Query data
        $this->db->select('a.*, a.address AS invoice_address, b.address AS spk_address, a.tanggal_invoice AS tgl_invoice_final, c.id AS id_company, c.nm_company, b.keterangan_penawaran as penjualan, b.pic as pic');
        $this->db->from('tr_invoicing a');
        $this->db->join(DBCNL . '.kons_tr_penawaran_non_konsultasi b', 'b.id_penawaran = a.id_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_company c', "c.id = CASE WHEN a.consulting_version=3 THEN a.consulting_company_id ELSE b.id_company END", 'left', false);
        $this->db->where('a.non_kons', '1');
        if (!empty($search['value'])) {
            $this->db->group_start();
            $this->db->like('c.nm_company', $search['value'], 'both');
            $this->db->or_like('a.nm_customer', $search['value'], 'both');
            $this->db->or_like('a.no_invoice', $search['value'], 'both');
            $this->db->or_like('a.id_penawaran', $search['value'], 'both');
            $this->db->or_like('b.keterangan_penawaran', $search['value'], 'both');
            $this->db->or_like('b.pic', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_date', 'desc');
        $this->db->limit($length, $start);
        $get_data = $this->db->get()->result();

        $no = (0 + $start);
        $hasil = [];

        foreach ($get_data as $item) {
            $no++;

            $status = $this->_render_status_invoice_non_kons($item->id);

            $action = $this->_render_action_invoice_non_kons($item->id);
            $action .= $this->Invoicing_model->receipt_buttons($item->id, $item);

            $hasil[] = [
                'no' => $no,
                'no_invoice' => $item->no_invoice,
                'kepada' => $item->nm_customer,
                'company' => $item->nm_company,
                'no_penawaran' => $item->id_penawaran,
                'penjualan' => $item->penjualan,
                'pic' => $item->pic,
                'revisi' => $item->no_revisi,
                'status' => $status,
                'action' => $action
            ];
        }

        $response = [
            'draw' => intval($draw),
            'recordsTotal' => $count_all,
            'recordsFiltered' => $count_filtered,
            'data' => $hasil
        ];

        echo json_encode($response);
        $this->completeAudit('Data invoice non konsultasi diambil', 1, array('invoice_type' => 'non_kons', 'row_count' => count($hasil), 'outcome' => 'rendered'));
    }

    public function create_invoice_non_konsultasi($id_penawaran)
    {
        $this->beginAudit(__FUNCTION__);
        return $this->non_consulting_form(null,$id_penawaran,'add');
    }

    public function edit_invoice_non_kons($id)
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__.'/../libraries/Invoice_consulting_service.php';
        $modern=$this->db->get_where('tr_invoicing',array('id'=>$id))->row_array();
        if (Invoice_consulting::is_non_consulting($modern)) return $this->non_consulting_form($modern,null,'edit');
        // Invoice format lama yang masih aman diubah dibuka di form v3; disimpan sebagai v3 saat user menyimpan.
        if (Invoice_consulting::is_legacy_non_consulting($modern) && (new Invoice_consulting_service($this))->legacy_upgradable($modern)) return $this->non_consulting_form($modern,null,'edit');
        $this->auditRestrict($this->managePermission);

        $data_invoicing = $this->Invoicing_model->get_invoice($id);

        // IDOR prevention: verify invoice exists and references a valid penawaran
        if (empty($data_invoicing)) {
            $this->session->set_flashdata('error', 'Data invoice tidak ditemukan.');
            $this->auditPage('Membuka form edit invoice non konsultasi', false, 'non_kons', array('id_invoicing' => $id), 'not_found');
            redirect('invoicing');
        }

        $get_penawaran = $this->Invoicing_model->get_penawaran_non_konsultasi($data_invoicing->id_penawaran);
        if (empty($get_penawaran)) {
            $this->session->set_flashdata('error', 'Data penawaran tidak ditemukan.');
            $this->auditPage('Membuka form edit invoice non konsultasi', false, 'non_kons', array('id_invoicing' => $id), 'not_found');
            redirect('invoicing');
        }

        $data_detail_invoice = $this->Invoicing_model->get_invoice_non_kons_detail($id);

        $data = [
            'data_invoicing' => $data_invoicing,
            'data_detail_invoice' => $data_detail_invoice,
            'upgrade_blocked' => Invoice_consulting::is_legacy_non_consulting($modern) ? (new Invoice_consulting_service($this))->legacy_block_reason($modern) : null
        ];

        $this->template->title('Edit Invoice Non Konsultasi');
        $this->template->set($data);
        $this->template->render('edit_invoice_non_konsultasi');
        $this->auditPage('Membuka form edit invoice non konsultasi', true, 'non_kons', array('id_invoicing' => $id));
    }

    public function view_invoicing_non_kons($id_invoicing)
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__.'/../libraries/Invoice_consulting_service.php';
        $modern=$this->db->get_where('tr_invoicing',array('id'=>$id_invoicing))->row_array();
        if (Invoice_consulting::is_non_consulting($modern)) return $this->non_consulting_form($modern,null,'view');
        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id_invoicing);
        $get_invoicing = $this->db->get()->row();

        $id_penawaran = $get_invoicing->id_penawaran ?? '';

        $get_penawaran = $this->Invoicing_model->get_penawaran_non_konsultasi($id_penawaran);
        $get_penawaran_detail = $this->Invoicing_model->get_detail_penawaran_non_konsultasi($id_penawaran);

        $get_jurnal = $this->Invoicing_model->jurnal_invoicing_non_konsultasi($id_penawaran, $get_invoicing->tanggal_invoice);

        $data = [
            'data_invoicing' => $get_invoicing,
            'data_penawaran' => $get_penawaran,
            'data_penawaran_detail' => $get_penawaran_detail,
            'hasil_jurnal' => $get_jurnal['hasil_jurnal'],
            'total_debit' => $get_jurnal['total_debit'],
            'total_kredit' => $get_jurnal['total_kredit']
        ];

        if (empty($get_penawaran) || empty($get_invoicing)) {
            $this->auditPage('Melihat invoice non konsultasi', false, 'non_kons', array('id_invoicing' => $id_invoicing), 'not_found');
            redirect('invoicing');
        } else {
            $this->template->title('View Invoice Non Konsultasi');
            $this->template->set($data);
            $this->template->render('view_invoice_non_konsultasi');
            $this->auditPage('Melihat invoice non konsultasi', true, 'non_kons', array('id_invoicing' => $id_invoicing));
        }
    }


    public function save_invoice_non_konsultasi()
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__.'/../libraries/Invoice_consulting_service.php';
        $result=(new Invoice_consulting_service($this))->save_non_consulting($this->input->post());
        echo json_encode($result);
        $this->auditMutation('Menyimpan invoice non konsultasi',$result,'non_kons');
        $this->auditFinish('Simpan invoice non konsultasi tidak diproses');
    }


    private function legacy_save_invoice_non_konsultasi()
    {
        $this->auditRestrict($this->addPermission);

        $id_penawaran = $this->input->post('id_penawaran', true);

        // Validasi duplikat manual dihapus karena auto-generate

        $this->db->trans_begin();
        $auditReason = 'failed';

        try {
            $get_penawaran = $this->Invoicing_model->get_penawaran_non_konsultasi($id_penawaran);

            $id_company_gen = (!empty($get_penawaran->id_company)) ? $get_penawaran->id_company : '1';
            $no_invoice_baru = $this->Invoicing_model->generate_no_invoice($id_company_gen, '0');
            $id = $this->Invoicing_model->generate_id();

            // Server-side DPP calculation from submitted items
            $item_all = $this->input->post('item', true);
            $biaya_kirim = (float) str_replace(',', '', $this->input->post('biaya_kirim', true));

            $dpp = 0;
            $arr_item_detail = [];
            foreach ($item_all as $item_detail) {
                if (!empty($item_detail['nama'])) {
                    $qty = (float) $item_detail['qty'];
                    $harga = (float) str_replace(',', '', $item_detail['harga']);
                    $item_total = $qty * $harga;

                    $dpp += $item_total;

                    $arr_item_detail[] = [
                        'id_header' => $id,
                        'nm_item' => $item_detail['nama'],
                        'qty' => $qty,
                        'harga' => $harga,
                        'total' => $item_total,
                        'input_by' => $this->auth->user_id(),
                        'input_at' => date('Y-m-d H:i:s')
                    ];
                }
            }

            $dpp += $biaya_kirim;

            // Server-side outstanding validation
            $total_invoiced = $this->Invoicing_model->total_invoiced_non_kons($id_penawaran);
            $grand_total = $get_penawaran->grand_total;
            $outstanding = $grand_total - $total_invoiced;

            if ($dpp > $outstanding) {
                echo json_encode([
                    'status' => 0,
                    'msg' => 'Total DPP melebihi outstanding invoice'
                ]);
                // Transaksi sebelumnya dibiarkan terbuka di jalur ini; tidak ada data yang ditulis.
                $this->db->trans_rollback();
                $this->completeAudit('Simpan invoice non konsultasi ditolak: melebihi outstanding', 0, array('id_penawaran' => $id_penawaran, 'invoice_type' => 'non_kons', 'reason' => 'over_outstanding', 'outcome' => 'rejected'));
                return;
            }

            // Server-side derived financial values
            $ppn_persen = (float) $this->input->post('ppn_persen', true);
            $dpp_lain_lain = $dpp * 11 / 12;
            $ppn = $dpp_lain_lain * $ppn_persen / 100;
            $pph = $dpp * 2 / 100;
            $total_tagihan_ppn = $dpp + $ppn;
            $total_tagihan_all = $dpp + $ppn - $pph;

            $arr_insert = [
                'id' => $id,
                'id_actual_plan_tagih' => '0',
                'id_detail_plan_tagih' => '0',
                'id_penawaran' => $get_penawaran->id_penawaran,
                'id_spk_penawaran' => '',
                'nm_customer' => $this->input->post('nm_customer', true),
                'address' => $this->input->post('address', true),
                'id_project' => '',
                'nm_project' => $get_penawaran->keterangan_penawaran,
                'id_project_leader' => '',
                'nm_project_leader' => '',
                'id_sales' => '',
                'nm_sales' => $get_penawaran->nm_pic_penawaran,
                'tanggal_invoice' => $this->input->post('tanggal_invoice', true),
                'no_invoice' => $no_invoice_baru,
                'no_po' => $this->input->post('nomor_po', true),
                'no_faktur' => $this->input->post('nomor_faktur', true),
                'total_nominal' => $dpp,
                'dpp_nilai_lain' => $dpp_lain_lain,
                'pajak' => $ppn,
                'total_akhir' => $total_tagihan_ppn,
                'total_nominal_jurnal' => $dpp,
                'dpp_lain_lain_jurnal' => $dpp_lain_lain,
                'ppn_jurnal' => $ppn,
                'tagihan_ppn_jurnal' => $total_tagihan_ppn,
                'pph_jurnal' => $pph,
                'total_akhir_jurnal' => $total_tagihan_all,
                'saldo_piutang' => $total_tagihan_all,
                'saldo_piutang_tanpa_pph' => $total_tagihan_ppn,
                'saldo_piutang_tanpa_ppn' => max(0, ($dpp ?? 0) - ($pph ?? 0)),
                'non_kons' => '1',
                'ppn_persen' => $ppn_persen,
                'biaya_kirim' => $biaya_kirim,
                'created_by' => $this->auth->user_id(),
                'created_date' => date('Y-m-d H:i:s')
            ];

            // Server-side journal calculation
            $get_company = $this->db->select('a.id_company, b.nm_company')
                ->from(DBCNL . '.kons_tr_penawaran_non_konsultasi a')
                ->join(DBCNL . '.kons_tr_company b', 'b.id = a.id_company', 'left')
                ->where('a.id_penawaran', $id_penawaran)
                ->get()
                ->row();

            $id_company = (!empty($get_company)) ? $get_company->id_company : '';
            $nm_company = (!empty($get_company)) ? $get_company->nm_company : '';

            $arr_coa_jurnal = ['1102-01-01', '2104-01-07', '1106-01-02', '4101-01-01'];

            $this->accounting->select('a.no_perkiraan, a.nama as nm_coa');
            $this->accounting->from('coa_master a');
            $this->accounting->where_in('a.no_perkiraan', $arr_coa_jurnal);
            $get_coa_jurnal = $this->accounting->get()->result_array();

            // Use revenue COA from POST if provided (user may select different revenue COA)
            $jurnal_invoice_no_coa = $this->input->post('jurnal_invoice_no_coa', true);

            $arr_insert_jurnal = [];

            $no_coa_jurnal = 0;
            foreach ($get_coa_jurnal as $item) {
                $no_coa_jurnal++;

                $no_jurnal = $this->Invoicing_model->generate_id_invoice_jurnal($no_coa_jurnal);
                $keterangan = $item['nm_coa'] . ' - ' . $id;
                $tgl_jurnal = $this->input->post('tanggal_invoice', true);
                $coa_jurnal = $item['no_perkiraan'];

                // Server-side debit/kredit calculation
                $debit = 0;
                $kredit = 0;

                if ($item['no_perkiraan'] == '1102-01-01') {
                    $debit = $total_tagihan_all;
                } else if ($item['no_perkiraan'] == '2104-01-07') {
                    $kredit = $ppn;
                } else if ($item['no_perkiraan'] == '1106-01-02') {
                    $debit = $pph;
                } else {
                    // Revenue COA (4101-01-xx)
                    if (!empty($jurnal_invoice_no_coa)) {
                        $coa_jurnal = $jurnal_invoice_no_coa;
                    }
                    $kredit = $dpp;
                }

                $arr_insert_jurnal[] = [
                    'no_jurnal' => $no_jurnal,
                    'tgl_jurnal' => $tgl_jurnal,
                    'coa' => $coa_jurnal,
                    'id_company' => $id_company,
                    'nm_company' => $nm_company,
                    'nm_coa' => $item['nm_coa'],
                    'debit' => $debit,
                    'kredit' => $kredit,
                    'keterangan' => $keterangan,
                    'sts' => 0,
                    'no_transaksi' => $id,
                    'jenis_transaksi' => 'Invoicing',
                    'created_by' => $this->auth->user_id(),
                    'created_date' => date('Y-m-d H:i:s')
                ];
            }

            $insert_invoicing = $this->db->insert('tr_invoicing', $arr_insert);

            // Cek jika query insert pertama gagal
            if (!$insert_invoicing) {
                $error = $this->db->error();
                throw new Exception('Gagal insert invoicing: ' . $error['message']);
            }

            $insert_detail_item = $this->db->insert_batch('tr_invoice_detail_non_kons', $arr_item_detail);
            if (!$insert_detail_item) {
                $error = $this->db->error();
                throw new Exception('Gagal insert detail item: ' . $error['message']);
            }

            $insert_invoicing_jurnal = $this->db->insert_batch('tr_jurnal', $arr_insert_jurnal);

            // Cek jika batch insert kedua gagal
            if (!$insert_invoicing_jurnal) {
                $error = $this->db->error();
                throw new Exception('Gagal insert batch jurnal: ' . $error['message']);
            }

            // Sukses ditentukan dari nilai balik commit (CI3); sebelumnya tidak diperiksa.
            if ($this->db->trans_commit() === false) {
                $auditReason = 'commit_failed';
                throw new Exception('Gagal menyimpan data, silakan coba lagi.');
            }
            $valid = 1;
            $msg = 'Data has been saved !';

            http_response_code(200);
            echo json_encode([
                'status' => $valid,
                'msg' => $msg
            ]);
            $this->completeAudit('Menyimpan invoice non konsultasi', 1, array('id_invoicing' => $id, 'id_penawaran' => $id_penawaran, 'invoice_type' => 'non_kons', 'outcome' => 'committed'));
        } catch (Exception $e) {
            $this->db->trans_rollback();
            $response = [
                'status' => 0,
                'msg' => $e->getMessage()
            ];

            http_response_code(500);
            echo json_encode($response);
            $this->completeAudit('Menyimpan invoice non konsultasi gagal', 0, array('id_invoicing' => isset($id) ? $id : null, 'id_penawaran' => $id_penawaran, 'invoice_type' => 'non_kons', 'reason' => $auditReason, 'outcome' => 'rejected'));
        }
    }


    public function update_invoice_non_konsultasi()
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__.'/../libraries/Invoice_consulting_service.php';
        $id=$this->input->post('id');
        if (!is_scalar($id)) { echo json_encode(array('status'=>0,'msg'=>'ID invoice tidak valid.')); $this->auditFinish('Update invoice ditolak'); return; }
        $invoice=$this->db->get_where('tr_invoicing',array('id'=>$id))->row_array();
        $service=new Invoice_consulting_service($this);
        if (Invoice_consulting::is_non_consulting($invoice) || $service->legacy_upgradable($invoice)) {
            $result=$service->save_non_consulting($this->input->post(),true);
            echo json_encode($result); $this->auditMutation('Mengubah invoice non konsultasi',$result,'non_kons'); return;
        }
        $this->legacy_consulting_boundary('legacy_update_invoice_non_konsultasi', 'id');
        $this->auditFinish('Update invoice non konsultasi tidak diproses');
    }


    private function legacy_update_invoice_non_konsultasi()
    {
        $this->auditRestrict($this->managePermission);

        $id = $this->input->post('id', true);
        $id_penawaran = $this->input->post('id_penawaran', true);
        $tanggal_invoice = $this->input->post('tanggal_invoice', true);

        $get_invoicing = $this->db->get_where('tr_invoicing', ['id' => $id])->row();

        $this->db->trans_begin();
        $auditReason = 'failed';

        try {
            // Server-side DPP calculation from submitted items
            $data_item = (isset($_POST['item'])) ? $this->input->post('item') : '';
            $biaya_kirim = (float) $get_invoicing->biaya_kirim;

            $dpp = 0;
            $arr_data_detail = [];
            if (!empty($data_item)) {
                foreach ($data_item as $item) {
                    $qty = (float) $item['qty'];
                    $harga = (float) str_replace(',', '', $item['harga']);
                    $item_total = $qty * $harga;

                    $dpp += $item_total;

                    $arr_data_detail[] = [
                        'id_header' => $id,
                        'nm_item' => $item['nama'],
                        'qty' => $qty,
                        'harga' => $harga,
                        'total' => $item_total,
                        'input_by' => $this->auth->user_id(),
                        'input_at' => date('Y-m-d H:i:s')
                    ];
                }
            }

            $dpp += $biaya_kirim;

            // Server-side derived financial values
            $ppn_persen = (float) $this->input->post('ppn_persen', true);
            $dpp_lain_lain = $dpp * 11 / 12;
            $ppn = $dpp_lain_lain * $ppn_persen / 100;
            $pph = $dpp * 2 / 100;
            $total_tagihan_ppn = $dpp + $ppn;
            $total_tagihan_all = $dpp + $ppn - $pph;

            $arr_update = [
                'nm_customer' => $this->input->post('nm_customer', true),
                'address' => $this->input->post('address', true),
                'tanggal_invoice' => $this->input->post('tanggal_invoice', true),
                'no_invoice' => $this->input->post('nomor_invoice', true),
                'no_po' => $this->input->post('nomor_po', true),
                'no_faktur' => $this->input->post('nomor_faktur', true),
                'no_revisi' => ($get_invoicing->no_revisi + 1),
                'total_nominal' => $dpp,
                'dpp_nilai_lain' => $dpp_lain_lain,
                'pajak' => $ppn,
                'total_akhir' => $total_tagihan_ppn,
                'total_nominal_jurnal' => $dpp,
                'dpp_lain_lain_jurnal' => $dpp_lain_lain,
                'ppn_jurnal' => $ppn,
                'tagihan_ppn_jurnal' => $total_tagihan_ppn,
                'pph_jurnal' => $pph,
                'total_akhir_jurnal' => $total_tagihan_all,
                'saldo_piutang' => $total_tagihan_all,
                'saldo_piutang_tanpa_pph' => $total_tagihan_ppn,
                'saldo_piutang_tanpa_ppn' => max(0, ($dpp ?? 0) - ($pph ?? 0)),
                'ppn_persen' => $ppn_persen
            ];

            // Server-side journal calculation
            $get_company = $this->db->select('a.id_company, b.nm_company')
                ->from(DBCNL . '.kons_tr_penawaran_non_konsultasi a')
                ->join(DBCNL . '.kons_tr_company b', 'b.id = a.id_company', 'left')
                ->where('a.id_penawaran', $id_penawaran)
                ->get()
                ->row();

            $id_company = (!empty($get_company)) ? $get_company->id_company : '';
            $nm_company = (!empty($get_company)) ? $get_company->nm_company : '';

            // Determine revenue COA - check existing journal or use POST selection
            $jurnal_invoice_no_coa = $this->input->post('jurnal_invoice_no_coa', true);
            $revenue_coa = '4101-01-03';
            if (!empty($jurnal_invoice_no_coa)) {
                $revenue_coa = $jurnal_invoice_no_coa;
            } else {
                // Check existing journal for the revenue COA
                $this->db->select('a.coa');
                $this->db->from('tr_jurnal a');
                $this->db->where('a.no_transaksi', $id);
                $this->db->where('a.jenis_transaksi', 'Invoicing');
                $this->db->where_not_in('a.coa', ['1102-01-01', '2104-01-07', '1106-01-02']);
                $get_coa_other = $this->db->get()->row();
                if (!empty($get_coa_other)) {
                    $revenue_coa = $get_coa_other->coa;
                }
            }

            $arr_coa_jurnal = ['1102-01-01', '2104-01-07', '1106-01-02', $revenue_coa];

            $this->accounting->select('a.no_perkiraan, a.nama as nm_coa');
            $this->accounting->from('coa_master a');
            $this->accounting->where_in('a.no_perkiraan', $arr_coa_jurnal);
            $get_coa_jurnal = $this->accounting->get()->result_array();

            $arr_insert_jurnal = [];

            $no_coa_jurnal = 0;
            foreach ($get_coa_jurnal as $item) {
                $no_coa_jurnal++;

                $no_jurnal = $this->Invoicing_model->generate_id_invoice_jurnal($no_coa_jurnal);
                $keterangan = $item['nm_coa'] . ' - ' . $id;
                $tgl_jurnal = (!empty($tanggal_invoice)) ? date('Y-m-d', strtotime($tanggal_invoice)) : date('Y-m-d');
                $coa_jurnal = $item['no_perkiraan'];

                // Server-side debit/kredit calculation
                $debit = 0;
                $kredit = 0;

                if ($item['no_perkiraan'] == '1102-01-01') {
                    $debit = $total_tagihan_all;
                } else if ($item['no_perkiraan'] == '2104-01-07') {
                    $kredit = $ppn;
                } else if ($item['no_perkiraan'] == '1106-01-02') {
                    $debit = $pph;
                } else {
                    $kredit = $dpp;
                }

                $arr_insert_jurnal[] = [
                    'no_jurnal' => $no_jurnal,
                    'tgl_jurnal' => $tanggal_invoice,
                    'coa' => $coa_jurnal,
                    'id_company' => $id_company,
                    'nm_company' => $nm_company,
                    'nm_coa' => $item['nm_coa'],
                    'debit' => $debit,
                    'kredit' => $kredit,
                    'keterangan' => $keterangan,
                    'sts' => 0,
                    'no_transaksi' => $id,
                    'jenis_transaksi' => 'Invoicing',
                    'created_by' => $this->auth->user_id(),
                    'created_date' => date('Y-m-d H:i:s')
                ];
            }

            $check_jurnal = $this->db->get_where('tr_jurnal', ['no_transaksi' => $id, 'jenis_transaksi' => 'Invoicing', 'sts' => '1'])->num_rows();
            if ($check_jurnal > 0) {
                $auditReason = 'journal_posted';
                throw new Exception('Invoice tidak dapat diupdate karena jurnal sudah diposting!');
            }

            $delete_jurnal = $this->db->delete('tr_jurnal', ['no_transaksi' => $id, 'jenis_transaksi' => 'Invoicing']);
            $delete_detail = $this->db->delete('tr_invoice_detail_non_kons', ['id_header' => $id]);

            $update_invoice = $this->db->update('tr_invoicing', $arr_update, ['id' => $id]);
            $insert_detail = $this->db->insert_batch('tr_invoice_detail_non_kons', $arr_data_detail);
            $insert_jurnal = $this->db->insert_batch('tr_jurnal', $arr_insert_jurnal);

            if (!$delete_jurnal || !$delete_detail) {
                $error = $this->db->error();
                throw new Exception('Gagal menghapus data lama: ' . $error['message']);
            }

            if (!$update_invoice) {
                $error = $this->db->error();
                throw new Exception('Gagal update invoicing: ' . $error['message']);
            }
            if (!$insert_jurnal) {
                $error = $this->db->error();
                throw new Exception('Gagal insert batch jurnal: ' . $error['message']);
            }
            if ($this->db->trans_status() === FALSE) {
                $auditReason = 'transaction_failed';
                throw new Exception("Transaksi database gagal (status false).");
            }

            // Sukses ditentukan dari nilai balik commit (CI3); sebelumnya tidak diperiksa.
            if ($this->db->trans_commit() === false) {
                $auditReason = 'commit_failed';
                throw new Exception('Gagal menyimpan data, silakan coba lagi.');
            }
            $valid = 1;
            $msg = 'Data has been updated!';

            $response = [
                'status' => $valid,
                'msg' => $msg
            ];
            echo json_encode($response);
            $this->completeAudit('Menyimpan perubahan invoice non konsultasi', 1, array('id_invoicing' => $id, 'id_penawaran' => $id_penawaran, 'invoice_type' => 'non_kons', 'outcome' => 'committed'));
        } catch (Exception $e) {
            $this->db->trans_rollback();
            $response = [
                'status' => 0,
                'msg' => $e->getMessage()
            ];

            http_response_code(500);
            echo json_encode($response);
            $this->completeAudit('Menyimpan perubahan invoice non konsultasi gagal', 0, array('id_invoicing' => $id, 'id_penawaran' => $id_penawaran, 'invoice_type' => 'non_kons', 'reason' => $auditReason, 'outcome' => 'rejected'));
        }
    }

    public function list_penawaran_non_kons()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);

        $list_penawaran_non_kons = $this->Invoicing_model->get_list_penawaran_non_kons();

        // Batch aggregate invoice counts to eliminate N+1 queries in the view
        $penawaran_ids = [];
        if (!empty($list_penawaran_non_kons)) {
            foreach ($list_penawaran_non_kons as $item) {
                if (!empty($item->id_penawaran)) {
                    $penawaran_ids[] = $item->id_penawaran;
                }
            }
        }

        $invoice_counts = [];
        if (!empty($penawaran_ids)) {
            $counts = $this->db->select('id_penawaran, COUNT(id) as total_invoice')
                ->from('tr_invoicing')
                ->where_in('id_penawaran', $penawaran_ids)
                ->group_by('id_penawaran')
                ->get()->result();

            if (!empty($counts)) {
                foreach ($counts as $row) {
                    $invoice_counts[$row->id_penawaran] = (int) $row->total_invoice;
                }
            }
        }

        if (!empty($list_penawaran_non_kons)) {
            foreach ($list_penawaran_non_kons as $item) {
                $item->total_invoice = $invoice_counts[$item->id_penawaran] ?? 0;
            }
        }

        $data = [
            'list_penawaran_non_kons' => $list_penawaran_non_kons
        ];

        $this->template->title('List Penawaran Non Konsultasi');
        $this->template->set($data);
        $this->template->render('list_penawaran_non_kons');
        $this->auditPage('Membuka daftar penawaran non konsultasi', true, 'non_kons', array('row_count' => is_array($list_penawaran_non_kons) ? count($list_penawaran_non_kons) : 0));
    }

    public function hitung_jurnal()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->viewPermission);

        $get = $this->input->get();

        $id_penawaran = $get['id_penawaran'];
        $dpp = (float) $get['dpp'];
        $tanggal_invoice = $get['tanggal_invoice'] ?? date('Y-m-d');

        $id_invoice = (isset($get['id_invoice'])) ? $get['id_invoice'] : '';

        // Use variables passed from frontend instead of recalculating with hardcoded 12%
        $dpp_lain_lain = (float) $get['dpp_lain_lain'];
        $ppn = (float) $get['ppn'];
        $pph = (float) $get['pph'];
        $total_tagihan_all = (float) $get['total_tagihan_all'];

        // $get_penawaran_non_kons = $this->db->get_where(DBCNL . '.kons_tr_penawaran_non_konsultasi', ['id_penawaran' => $id_penawaran])->row();

        $get_company = $this->db->select('a.id_company, b.nm_company')
            ->from(DBCNL . '.kons_tr_penawaran_non_konsultasi a')
            ->join(DBCNL . '.kons_tr_company b', 'b.id = a.id_company', 'left')
            ->where('a.id_penawaran', $id_penawaran)
            ->get()
            ->row();

        $id_company = (!empty($get_company)) ? $get_company->id_company : '';
        $nm_company = (!empty($get_company)) ? $get_company->nm_company : '';

        $arr_coa_jurnal = ['4101-01-03', '1102-01-01', '2104-01-07', '1106-01-02'];
        if (!empty($id_invoice)) {
            $this->db->select('a.coa');
            $this->db->from('tr_jurnal a');
            $this->db->where('a.no_transaksi', $id_invoice);
            $this->db->where('a.jenis_transaksi', 'Invoicing');
            $this->db->where_not_in('a.coa', ['1102-01-01', '2104-01-07', '1106-01-02']);
            $get_coa_other = $this->db->get()->row();

            $arr_coa_jurnal = ['1102-01-01', '2104-01-07', '1106-01-02', $get_coa_other->coa];
        }

        $hasil_jurnal = '';

        $this->accounting->select('a.no_perkiraan, a.nama as nm_coa');
        $this->accounting->from('coa_master a');
        $this->accounting->where_in('a.no_perkiraan', $arr_coa_jurnal);
        $this->accounting->order_by('a.no_perkiraan', 'asc');
        $get_coa_jurnal = $this->accounting->get()->result_array();

        $this->accounting->select('a.no_perkiraan, a.nama as nm_coa');
        $this->accounting->from('coa_master a');
        $this->accounting->where_in('a.no_perkiraan', ['4101-01-03', '4101-01-07']);
        // $this->accounting->where_in('a.no_perkiraan', $arr_coa_jurnal);
        $get_coa_jurnal_all = $this->accounting->get()->result_array();

        $no_coa_jurnal = 0;

        $total_debit = 0;
        $total_kredit = 0;

        foreach ($get_coa_jurnal as $item_coa_jurnal) {
            $no_coa_jurnal++;

            $debit = 0;
            $kredit = 0;

            if ($item_coa_jurnal['no_perkiraan'] == '1102-01-01') {
                $debit = $total_tagihan_all;
            } else if ($item_coa_jurnal['no_perkiraan'] == '2104-01-07') {
                $kredit = $ppn;
            } else if ($item_coa_jurnal['no_perkiraan'] == '1106-01-02') {
                $debit = $pph;
            } else {
                $kredit = $dpp;
            }

            $hasil_jurnal .= '<tr>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= date('d-F-Y', strtotime($tanggal_invoice));
            $hasil_jurnal .= '<input type="hidden" name="tgl_jurnal_' . $no_coa_jurnal . '" value="' . date('Y-m-d', strtotime($tanggal_invoice)) . '">';
            $hasil_jurnal .= '</td>';

            if (
                $item_coa_jurnal['no_perkiraan'] !== '1102-01-01' &&
                $item_coa_jurnal['no_perkiraan'] !== '2104-01-07' &&
                $item_coa_jurnal['no_perkiraan'] !== '1106-01-02'
            ) {
                $hasil_jurnal .= '<td class="text-center">';
                $hasil_jurnal .= '<select class="form-control form-control-sm select2" name="jurnal_invoice_no_coa" data-no="' . $no_coa_jurnal . '">';
                foreach ($get_coa_jurnal_all as $item_coa) {
                    $selected = '';
                    if (
                        $item_coa['no_perkiraan'] !== '1102-01-01' &&
                        $item_coa['no_perkiraan'] !== '2104-01-07' &&
                        $item_coa['no_perkiraan'] !== '1106-01-02' &&
                        $item_coa['no_perkiraan'] == $item_coa_jurnal['no_perkiraan']
                    ) {
                        $selected = 'selected';
                    }
                    $hasil_jurnal .= '<option value="' . $item_coa['no_perkiraan'] . '" ' . $selected . '>' . $item_coa['no_perkiraan'] . ' - ' . $item_coa['nm_coa'] . '</option>';
                }
                $hasil_jurnal .= '</select>';
                $hasil_jurnal .= '</td>';
            } else {
                $hasil_jurnal .= '<td class="text-center">';
                $hasil_jurnal .= $item_coa_jurnal['no_perkiraan'];
                $hasil_jurnal .= '<input type="hidden" name="coa_jurnal_' . $no_coa_jurnal . '" value="' . $item_coa_jurnal['no_perkiraan'] . '">';
                $hasil_jurnal .= '</td>';
            }

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= $nm_company;
            $hasil_jurnal .= '<input type="hidden" name="id_company_' . $no_coa_jurnal . '" value="' . $id_company . '">';
            $hasil_jurnal .= '<input type="hidden" name="nm_company_' . $no_coa_jurnal . '" value="' . $nm_company . '">';
            $hasil_jurnal .= '</td>';

            if ($item_coa_jurnal['no_perkiraan'] == '4101-01-01') {
                $hasil_jurnal .= '<td class="text-center colm_nm_coa">';
                $hasil_jurnal .= $item_coa_jurnal['nm_coa'];
                $hasil_jurnal .= '<input type="hidden" name="nm_coa_' . $no_coa_jurnal . '" value="' . $item_coa_jurnal['nm_coa'] . '">';
                $hasil_jurnal .= '</td>';
            } else {
                $hasil_jurnal .= '<td class="text-center">';
                $hasil_jurnal .= $item_coa_jurnal['nm_coa'];
                $hasil_jurnal .= '<input type="hidden" name="nm_coa_' . $no_coa_jurnal . '" value="' . $item_coa_jurnal['nm_coa'] . '">';
                $hasil_jurnal .= '</td>';
            }

            $hasil_jurnal .= '<td class="text-right">';
            $hasil_jurnal .= number_format($debit);
            $hasil_jurnal .= '<input type="hidden" name="debit_' . $no_coa_jurnal . '" value="' . $debit . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-right">';
            $hasil_jurnal .= number_format($kredit);
            $hasil_jurnal .= '<input type="hidden" name="kredit_' . $no_coa_jurnal . '" value="' . $kredit . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '</tr>';

            $total_debit += $debit;
            $total_kredit += $kredit;
        }

        $response = [
            'hasil_jurnal' => $hasil_jurnal,
            'total_debit' => number_format($total_debit),
            'total_kredit' => number_format($total_kredit)
        ];

        echo json_encode($response);
        $this->auditPage('Menghitung jurnal invoice non konsultasi', true, 'non_kons');
    }

    public function change_jurnal_invoice()
    {
        $this->beginAudit(__FUNCTION__);
        $no = $this->input->get('no', true);
        $no_coa = $this->input->get('no_coa', true);

        try {
            $this->accounting->select('a.no_perkiraan, a.nama as nm_coa');
            $this->accounting->from('coa_master a');
            $this->accounting->where('a.no_perkiraan', $no_coa);
            $this->accounting->order_by('a.no_perkiraan', 'asc');
            $get_coa_jurnal = $this->accounting->get()->row();

            if (!$get_coa_jurnal) {
                throw new Exception('Nomor COA tidak ditemukan !');
            }

            $nm_coa = (!empty($get_coa_jurnal->nm_coa)) ? $get_coa_jurnal->nm_coa : '';

            $hasil_jurnal = $nm_coa;
            $hasil_jurnal .= '<input type="hidden" name="nm_coa_' . $no . '" value="' . $nm_coa . '">';

            http_response_code(200);

            echo json_encode([
                'hasil' => $hasil_jurnal
            ]);
            $this->auditPage('Mengganti COA jurnal invoice', true, 'non_kons');
        } catch (Exception $e) {
            http_response_code(500);

            echo json_encode([
                'msg' => $e->getMessage()
            ]);
            $this->auditPage('Mengganti COA jurnal invoice', false, 'non_kons', array(), 'not_found');
        }
    }

    public function view_invoice_non_kons($id)
    {
        $this->beginAudit(__FUNCTION__);
        require_once __DIR__.'/../libraries/Invoice_consulting_service.php';
        $modern=$this->db->get_where('tr_invoicing',array('id'=>$id))->row_array();
        if (Invoice_consulting::is_non_consulting($modern)) return $this->non_consulting_form($modern,null,'view');
        $this->auditRestrict($this->viewPermission);

        $data_invoice = $this->Invoicing_model->get_invoice($id);

        // IDOR prevention: verify invoice exists and references a valid penawaran
        if (empty($data_invoice)) {
            $this->session->set_flashdata('error', 'Data invoice tidak ditemukan.');
            $this->auditPage('Melihat invoice non konsultasi', false, 'non_kons', array('id_invoicing' => $id), 'not_found');
            redirect('invoicing');
        }

        $get_penawaran = $this->Invoicing_model->get_penawaran_non_konsultasi($data_invoice->id_penawaran);
        if (empty($get_penawaran)) {
            $this->session->set_flashdata('error', 'Data penawaran tidak ditemukan.');
            $this->auditPage('Melihat invoice non konsultasi', false, 'non_kons', array('id_invoicing' => $id), 'not_found');
            redirect('invoicing');
        }

        // Invoice lama: tampil dengan layout yang sama dengan invoice baru (read-only, tanpa snapshot).
        $items = $this->db->order_by('id')->get_where('tr_invoice_detail_non_kons', array('id_header' => $id))->result_array();
        $journals = $this->db->order_by('id')->get_where('tr_jurnal', array('no_transaksi' => $id, 'jenis_transaksi' => 'Invoicing'))->result_array();
        $fixed = array('1102-01-01', '2104-01-07', '1106-01-02');
        $snapshot = array('accounts' => array(), 'owner' => array('nm_company' => ''), 'sales_role' => 'legacy');
        foreach ($journals as $line) {
            if (!in_array($line['coa'], $fixed, true)) $snapshot['accounts']['legacy'] = array('code' => $line['coa'], 'name' => $line['nm_coa']);
            $snapshot['owner']['nm_company'] = $line['nm_company'];
        }

        $this->template->title('Invoice Non Konsultasi');
        $this->template->set(array('invoice' => (array)$data_invoice, 'snapshot' => $snapshot, 'items' => $items, 'mode' => 'view', 'journals' => $journals,
            'non_consulting' => true, 'outstanding' => null, 'source_fingerprint' => '', 'invoice_fingerprint' => '', 'error' => null));
        $this->template->render('consulting_invoice');
        $this->auditPage('Melihat invoice non konsultasi', true, 'non_kons', array('id_invoicing' => $id));
    }

    public function save_close_invoice()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->managePermission);

        $id_invoicing   = $this->input->post('id_invoicing', true);
        $alasan_closing = $this->input->post('alasan_closing', true);

        // Validasi input awal
        if (empty($id_invoicing)) {
            $this->completeAudit('Menutup invoice ditolak', 0, array('reason' => 'invalid_id', 'outcome' => 'rejected'));
            return $this->_send_response(400, 'Data invoice tidak ditemukan. Silakan muat ulang halaman.');
        }

        if (empty($alasan_closing)) {
            $this->completeAudit('Menutup invoice ditolak', 0, array('id_invoicing' => $id_invoicing, 'reason' => 'reason_required', 'outcome' => 'rejected'));
            return $this->_send_response(400, 'Mohon isi alasan penutupan invoice terlebih dahulu.');
        }

        $this->db->trans_begin();
        $auditReason = 'failed';

        try {
            // Close hanya bila lunas: sisa piutang 0 persis (INV-FR-10)
            $inv = $this->db->query('SELECT saldo_piutang FROM tr_invoicing WHERE id = ? FOR UPDATE', [$id_invoicing])->row();
            if ($inv && (int) round($inv->saldo_piutang * 100) !== 0) {
                $auditReason = 'not_settled';
                throw new Exception('Invoice belum lunas, tidak bisa di-close. Selesaikan sisa piutang di Penerimaan Uang dulu.');
            }

            $arr_update = [
                'sts_close'    => '1',
                'close_by'     => $this->auth->user_id(),
                'close_date'   => date('Y-m-d H:i:s'),
                'close_reason' => $alasan_closing
            ];

            // Cek lunas diulang di dalam UPDATE supaya aman dari penerimaan yang masuk bersamaan
            $this->db->where('id', $id_invoicing);
            $this->db->where('ROUND(saldo_piutang * 100) = 0', null, false);
            $this->db->update('tr_invoicing', $arr_update);

            // Cek apakah ada baris yang benar-benar terupdate
            if ($this->db->affected_rows() === 0) {
                $auditReason = 'no_rows_updated';
                throw new Exception('Gagal memperbarui status. Invoice mungkin sudah ditutup atau belum lunas.');
            }

            // Sukses ditentukan dari nilai balik commit (CI3); sebelumnya tidak diperiksa.
            if ($this->db->trans_commit() === false) {
                $auditReason = 'commit_failed';
                throw new Exception('Gagal menyimpan penutupan invoice. Silakan coba lagi.');
            }
            $this->completeAudit('Menutup invoice', 1, array('id_invoicing' => $id_invoicing, 'outcome' => 'closed'));
            return $this->_send_response(200, 'Invoice telah berhasil ditutup dan tersimpan di sistem.');
        } catch (Exception $e) {
            $this->db->trans_rollback();
            // Ambil pesan dari exception atau pakai pesan default jika terjadi error database
            $msg = $e->getMessage() ?: 'Terjadi kendala teknis saat memproses permintaan Anda. Silakan coba beberapa saat lagi.';
            $this->completeAudit('Menutup invoice gagal', 0, array('id_invoicing' => $id_invoicing, 'reason' => $auditReason, 'outcome' => 'rejected'));
            return $this->_send_response(500, $msg);
        }
    }



    public function close_penawaran_non_kons()
    {
        $this->beginAudit(__FUNCTION__);
        $this->auditRestrict($this->managePermission);

        // 1. Ambil data input
        $id_penawaran = $this->input->post('id_penawaran', true);

        // Validasi awal: pastiin ID gak kosong
        if (empty($id_penawaran)) {
            $this->completeAudit('Menutup penawaran non konsultasi ditolak', 0, array('reason' => 'invalid_id', 'outcome' => 'rejected'));
            return $this->_send_response(400, 'ID Penawaran tidak valid atau tidak terbaca.');
        }

        $this->db->trans_begin();
        $auditReason = 'failed';

        try {
            // 2. Data yang mau diupdate
            $arr_update = [
                'sts_close'  => '1',
                'close_by'   => $this->auth->user_id(),
                'close_date' => date('Y-m-d H:i:s')
            ];

            // 3. Eksekusi Update
            $this->db->where('id_penawaran', $id_penawaran);
            $this->db->update(DBCNL . '.kons_tr_penawaran_non_konsultasi', $arr_update);

            // Cek apakah ada perubahan (biar gak update yang sudah diclose)
            if ($this->db->affected_rows() === 0) {
                // Bisa jadi karena ID salah atau status memang sudah '1'
                $auditReason = 'no_rows_updated';
                throw new Exception('Data tidak ditemukan atau penawaran ini sebenarnya sudah ditutup.');
            }

            // 4. Jika lancar, simpan permanen
            // Sukses ditentukan dari nilai balik commit (CI3); sebelumnya tidak diperiksa.
            if ($this->db->trans_commit() === false) {
                $auditReason = 'commit_failed';
                throw new Exception('Gagal menyimpan penutupan penawaran. Silakan coba lagi.');
            }
            $this->completeAudit('Menutup penawaran non konsultasi', 1, array('id_penawaran' => $id_penawaran, 'invoice_type' => 'non_kons', 'outcome' => 'closed'));
            return $this->_send_response(200, 'Penawaran berhasil ditutup dengan sukses.');
        } catch (Exception $e) {
            // 5. Jika ada error, batalin semua perubahan database
            $this->db->trans_rollback();
            $msg = $e->getMessage() ?: 'Terjadi kesalahan sistem saat menutup penawaran.';
            $this->completeAudit('Menutup penawaran non konsultasi gagal', 0, array('id_penawaran' => $id_penawaran, 'invoice_type' => 'non_kons', 'reason' => $auditReason, 'outcome' => 'rejected'));
            return $this->_send_response(500, $msg);
        }
    }

    private function _send_response($code, $message)
    {
        return $this->output
            ->set_content_type('application/json')
            ->set_status_header($code)
            ->set_output(json_encode([
                'status' => $code == 200 ? 'success' : 'error',
                'msg'    => $message
            ]));
    }
}
