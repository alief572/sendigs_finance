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
        $this->auditBegin('index');
        $this->completeAudit('Halaman jurnal lama dialihkan', 1, array('outcome' => 'redirected'));
        redirect('jurnal_all');
    }

    // add_jurnal, save_posting_jurnal, dan get_data_jurnal dulu bisa dipakai tanpa izin apa pun,
    // termasuk memposting ke pembukuan. Tidak ada pemanggilnya; posting dilakukan lewat Jurnal All.
    public function add_jurnal()
    {
        $this->auditRetired('add_jurnal');
        show_404();
    }

    public function save_posting_jurnal()
    {
        $this->auditRetired('save_posting_jurnal');
        show_404();
    }

    public function get_data_jurnal()
    {
        $this->auditRetired('get_data_jurnal');
        show_404();
    }
}
