<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_documents.php';

/**
 * Activity Log untuk Request Payment dan Approval Request Payment. Dipanggil dari beginAudit (foto
 * sebelum) dan completeAudit (foto sesudah). Hanya membaca database.
 */
class Rp_activity
{
    const PRINTS = array('print_cash', 'print_direct_payment', 'print_kasbon');
    const EXPORTS = array('export_excel_request', 'excel_payment_list', 'download_excel_request_payment');

    /** method => aksi. null pada save_decision: ditentukan dari hasil keputusan. */
    const WRITES = array(
        'submit_for_approval' => 'Ajukan', 'save_decision' => null, 'save_request' => 'Ajukan', 'save_request_payment' => 'Ajukan',
        'copy_to_payment' => 'Tambah', 'save_approval' => 'Setujui', 'save_approval_cons' => 'Setujui', 'save_approval_consultant' => 'Setujui',
        'save_approval_checker' => 'Setujui', 'save_approval_checker_consultant' => 'Setujui', 'reject_approval' => 'Tolak',
        'reject_req_payment' => 'Tolak', 'save_payment' => 'Bayar', 'jurnal_save' => 'Edit',
        'approve_pengembalian_expense' => 'Setujui', 'reject_pengembalian_expense' => 'Tolak',
    );

    /** Tidak mengubah dokumen (termasuk centang pilihan sementara). Sukses tidak dicatat. */
    const READS = array('index', 'get_data_request', 'get_summary_request', 'reject_history', 'transfer_accounts', 'payment_list',
        'get_data_payment_list', 'list_approve', 'list_approve_checker', 'list_approve_management', 'approval_payment',
        'approval_payment_checker', 'list_payment', 'payment_jurnal_list', 'view_jurnal', 'edit_jurnal', 'list_return',
        'list_return_approval', 'search_payment_list', 'search_req_payment', 'change_tab', 'view_receive_invoice',
        'get_data_req_payment', 'get_summary_cards', 'added_pilih_data', 'reset_choosed_req_payment', 'get_data_pending', 'detail');

    private $documents;
    private $blind;
    private $method;
    private $specs = array();
    private $before = array();

    public function __construct($db)
    {
        $this->documents = new Audit_documents($db);
    }

    public function begin($method, array $data, array $post = array())
    {
        $this->method = $method;
        $this->specs = $this->before = array();
        $this->blind = false;
        if (!array_key_exists($method, self::WRITES)) { return; }
        // Gagal membaca tidak boleh menghilangkan aksinya; hanya rinciannya.
        try {
            $this->specs = $this->specs($method, $data, $post);
            if ($this->specs) { $this->before = $this->documents->snapshot($this->specs); }
            // tr_rp_pengajuan_d.decision sudah 'approved' sebelum diputuskan (default migrasi 010);
            // tanpa ini dokumen yang disetujui tidak tampil, dan yang ditolak terlihat dari Disetujui.
            if ($method === 'save_decision') {
                foreach ($this->before[1] ?? array() as $i => $row) { $this->before[1][$i]['decision'] = ''; }
            }
        } catch (RuntimeException $error) {
            $this->blind = true;
        }
    }

    /** Konteks tambahan untuk Module_audit_recorder::complete(). */
    public function finish($status, array $data)
    {
        $success = (string) $status === '1';
        if (in_array($this->method, self::READS, true)) { return $success ? array('read' => true) : array(); }
        if (in_array($this->method, self::PRINTS, true)) {
            $number = (string) ($data['document_id'] ?? '');
            $context = array('action' => 'Cetak');
            // print_cash memakai id baris, bukan nomor dokumen.
            if ($number !== '' && !ctype_digit($number)) {
                $context['ref_no'] = $number;
                $context['refs'] = array(array('ref_table' => 'request_payment', 'ref_id' => $number, 'ref_no' => $number));
            }
            return $context;
        }
        if (in_array($this->method, self::EXPORTS, true)) { return array('action' => 'Export'); }
        if (!array_key_exists($this->method, self::WRITES)) { return array(); }

        $action = self::WRITES[$this->method];
        if ($action === null) {
            $action = !empty($data['approved_count']) || empty($data['rejected_count']) ? 'Setujui' : 'Tolak';
        }
        if (($data['outcome'] ?? null) === 'forbidden' || ($data['reason'] ?? null) === 'permission_denied') {
            $action = 'Akses ditolak';
            $success = false;
        }
        // Pengajuan baru baru punya nomor setelah disimpan.
        $after = array();
        try {
            if ($success && $this->method === 'submit_for_approval') { $this->specs = $this->submitted($data); }
            if ($success && $this->method === 'copy_to_payment') { $this->specs = array($this->payment('no_doc', $data['document_ids'] ?? array())); }
            if ($success && $this->specs) { $after = $this->documents->snapshot($this->specs); }
        } catch (RuntimeException $error) {
            $this->blind = true;
        }
        $context = array('action' => $action);
        $refs = $this->documents->refs($this->specs, $this->before, $after);
        if ($refs) {
            $context['refs'] = $refs;
            $context['ref_no'] = $refs[0]['ref_no'];
        }
        if ($success && $after && !$this->blind) {
            $changes = $this->documents->changes($this->specs, $this->before, $after);
            if ($changes) { $context['changes'] = $changes; }
        }
        return $context;
    }

    private function submitted(array $data)
    {
        $header = $this->header('no_pengajuan', array($data['no_pengajuan'] ?? ''));
        $row = array();
        if (!empty($data['no_pengajuan'])) {
            $db = $this->documents->db();
            $row = (array) Audit_documents::result($db->get_where('tr_rp_pengajuan_h', array('no_pengajuan' => $data['no_pengajuan'])))->row_array();
        }
        return array($header, $this->items(isset($row['id']) ? array($row['id']) : array()));
    }

    private function specs($method, array $data, array $post)
    {
        $numbers = array();
        switch ($method) {
            case 'save_decision':
                $id = array($data['id_pengajuan'] ?? $post['id_pengajuan'] ?? '');
                return array($this->header('id', $id), $this->items($id), $this->transfers($id));
            case 'save_request':
                foreach ((array) ($post['status'] ?? array()) as $value) {
                    if (is_scalar($value)) { $numbers[] = $post['no_doc_' . $value] ?? ''; }
                }
                return array($this->request($numbers));
            case 'save_request_payment':
            case 'reject_req_payment':
                $db = $this->documents->db();
                $numbers = array_column(Audit_documents::result($db->get('tr_added_req_payment'))->result_array(), 'no_doc');
                return array($this->request($numbers), $this->payment('no_doc', $numbers));
            case 'save_approval':
            case 'save_approval_checker':
            case 'reject_approval':
                $numbers = array($post['no_doc'] ?? '');
                break;
            case 'save_approval_cons':
                $numbers = array($post['no_doc_sendigs'] ?? '', $post['id_expense'] ?? '');
                break;
            case 'save_approval_consultant':
            case 'save_approval_checker_consultant':
                $numbers = array($post['id'] ?? '');
                break;
            case 'save_payment':
                return array($this->payment('id', $post['status'] ?? array()), $this->request($post['no_doc'] ?? array()));
            case 'jurnal_save':
                $f = array('Audit_documents', 'field');
                return array(array('table' => 'jurnal', 'column' => 'id', 'values' => $post['id'] ?? array(), 'name' => 'Jurnal', 'title' => 'no_reff', 'ref' => 'no_reff',
                    'fields' => array('no_reff' => $f('No. Reff'), 'tanggal' => $f('Tanggal'), 'no_perkiraan' => $f('COA'), 'keterangan' => $f('Keterangan'),
                        'debet' => $f('Debit', 'number'), 'kredit' => $f('Kredit', 'number'))));
            case 'approve_pengembalian_expense':
            case 'reject_pengembalian_expense':
                $f = array('Audit_documents', 'field');
                return array(array('table' => 'tr_pengembalian_expense', 'column' => 'id', 'values' => array($post['id'] ?? $data['return_id'] ?? ''),
                    'name' => 'Pengembalian', 'title' => 'no_doc', 'ref' => 'no_doc',
                    'fields' => array('no_doc' => $f('Dokumen'), 'transfer_tanggal' => $f('Tanggal Transfer'), 'transfer_jumlah' => $f('Jumlah Transfer', 'number'),
                        'transfer_coa_bank' => $f('COA Bank'), 'status' => $f('Status', 'text', array('0' => 'Menunggu', '1' => 'Disetujui', '2' => 'Ditolak')))));
            default:
                return array(); // submit_for_approval dan copy_to_payment: dibaca setelah sukses.
        }
        return array($this->request($numbers), $this->payment('no_doc', $numbers));
    }

    private function request($numbers)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'request_payment', 'column' => 'no_doc', 'values' => $numbers, 'name' => 'Request', 'title' => 'no_doc', 'ref' => 'no_doc',
            'fields' => array('no_doc' => $f('Dokumen'), 'nama' => $f('Nama'), 'tanggal' => $f('Tanggal Bayar'), 'keperluan' => $f('Keperluan'),
                'jumlah' => $f('Jumlah', 'number'), 'status' => $f('Status'), 'bank_name' => $f('Bank'), 'accname' => $f('Nama Rekening'),
                'accnumber' => $f('No. Rekening', 'account'), 'admin_bank' => $f('Biaya Admin', 'number'), 'tipe_pph' => $f('Jenis PPh'),
                'total_pph' => $f('PPh', 'number')));
    }

    private function payment($column, $values)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'payment_approve', 'column' => $column, 'values' => $values, 'name' => 'Payment', 'title' => 'no_doc', 'ref' => 'no_doc',
            'fields' => array('no_doc' => $f('Dokumen'), 'nama' => $f('Nama'), 'jumlah' => $f('Jumlah', 'number'), 'status' => $f('Status'),
                'tanggal' => $f('Tanggal'), 'bank_coa' => $f('COA Bank'), 'bank_nilai' => $f('Nilai Bank', 'number'), 'bank_admin' => $f('Admin Bank', 'number'),
                'keterangan' => $f('Keterangan'), 'accname' => $f('Nama Rekening'), 'accnumber' => $f('No. Rekening', 'account'),
                'total_pph' => $f('PPh', 'number'), 'total_ppn' => $f('PPN', 'number')));
    }

    private function header($column, $values)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'tr_rp_pengajuan_h', 'column' => $column, 'values' => $values, 'name' => 'Pengajuan', 'title' => 'no_pengajuan', 'ref' => 'no_pengajuan',
            'fields' => array('no_pengajuan' => $f('No. Pengajuan'), 'company_nama' => $f('Company'), 'jumlah_dokumen' => $f('Jumlah Dokumen', 'number'),
                'total_dibayarkan' => $f('Total Dibayarkan', 'number'), 'approver' => $f('Approver'),
                'status' => $f('Status', 'text', array('pending' => 'Menunggu Approval', 'done' => 'Selesai'))));
    }

    private function items($headerIds)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'tr_rp_pengajuan_d', 'column' => 'id_pengajuan', 'values' => $headerIds, 'name' => 'Dokumen', 'title' => 'no_dokumen', 'ref' => 'no_dokumen',
            'fields' => array('no_dokumen' => $f('Dokumen'), 'dpp' => $f('DPP', 'number'), 'nilai_ppn' => $f('PPN', 'number'), 'nilai_pph' => $f('PPh', 'number'),
                'admin' => $f('Admin', 'number'), 'dibayarkan' => $f('Dibayarkan', 'number'), 'keterangan_finance' => $f('Keterangan Finance'),
                'decision' => $f('Keputusan', 'text', array('approved' => 'Disetujui', 'rejected' => 'Ditolak'))));
    }

    private function transfers($headerIds)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'tr_rp_transfer', 'column' => 'id_pengajuan', 'values' => $headerIds, 'name' => 'Transfer', 'title' => 'urutan', 'ref' => null,
            'fields' => array('urutan' => $f('Transfer ke'), 'bank' => $f('Bank'), 'no_rek' => $f('No. Rekening', 'account'), 'nama' => $f('Nama Rekening'),
                'admin' => $f('Admin', 'number'), 'status' => $f('Status', 'text', array('pending' => 'Menunggu', 'approved' => 'Disetujui', 'cancelled' => 'Batal', 'paid' => 'Dibayar'))));
    }
}
