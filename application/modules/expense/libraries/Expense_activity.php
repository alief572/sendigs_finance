<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_documents.php';

/**
 * Activity Log untuk modul Expense. Dipanggil dari beginAudit (foto sebelum) dan completeAudit
 * (foto sesudah), sehingga cabang di controller tidak perlu diubah. Hanya membaca database.
 */
class Expense_activity
{
    const PRINTS = array('kasbon_print', 'periodik_print', 'expense_print', 'expense_pettycash_print', 'transport_req_print');

    /** method => (tabel, aksi). Aksi 'save' = Tambah bila id kosong, selain itu Edit. */
    const WRITES = array(
        'kasbon_save' => array('tr_kasbon', 'save'), 'kasbon_approve' => array('tr_kasbon', 'Setujui'),
        'kasbon_approve_manage' => array('tr_kasbon', 'Setujui'), 'kasbon_delete' => array('tr_kasbon', 'Hapus'),
        'save' => array('tr_expense', 'save'), 'approve' => array('tr_expense', 'Setujui'), 'delete' => array('tr_expense', 'Hapus'),
        'return_confirm' => array('tr_expense', 'Setujui'), 'save_pengembalian_dana' => array('tr_expense', 'Tambah'),
        'verifikasi_pengembalian_approve' => array('tr_expense', 'Setujui'), 'verifikasi_pengembalian_reject' => array('tr_expense', 'Tolak'),
        'del_detail' => array('tr_expense', 'Edit'), 'del_detail_kasbon_non_po' => array('tr_expense', 'Edit'),
        'del_detail_kembalian_expense' => array('tr_expense', 'Edit'),
        'transport_req_save' => array('tr_transport_req', 'save'), 'transport_req_approve' => array('tr_transport_req', 'Setujui'),
        'transport_req_delete' => array('tr_transport_req', 'Hapus'), 'transport_save' => array('tr_transport', 'save'),
        'transport_approve' => array('tr_transport', 'Setujui'), 'transport_delete' => array('tr_transport', 'Hapus'),
        'reject' => array(null, 'Tolak'), 'reject_manage' => array(null, 'Tolak'),
        'kasbon_print' => array('tr_kasbon', 'Cetak'), 'periodik_print' => array(null, 'Cetak'),
        'expense_print' => array('tr_expense', 'Cetak'), 'expense_pettycash_print' => array('tr_expense', 'Cetak'),
        'transport_req_print' => array('tr_transport_req', 'Cetak'),
    );

    /** Method yang hanya membaca (tidak mengubah data). Sukses tidak dicatat. */
    const READS = array('kasbon', 'kasbon_list_all', 'kasbon_create', 'get_kasbon', 'kasbon_edit', 'kasbon_edit_manage', 'kasbon_view',
        'kasbon_fin', 'index', 'create', 'create_report', 'edit', 'view', 'list_expense_approval', 'list_expense_approval_manage',
        'expense_list_all', 'approval', 'cekbudget', 'transport_req_mgt', 'transport_req_fin', 'transport_req_all', 'transport_req',
        'transport_req_create', 'transport_req_edit', 'transport_req_view', 'transport', 'transport_create', 'get_list_req_transport',
        'get_transport', 'transport_edit', 'transport_view', 'petty_cash', 'create_pc', 'edit_pc', 'view_pc', 'getcoabudget', 'review',
        'get_pr_non_po', 'add_kasbon_pr', 'refresh_list_kasbon_non_pr', 'refresh_list_expense_kembalian', 'copy_pr_doc',
        'get_data_transport_input', 'get_data_transport_req_fin_list', 'get_data_transport_req', 'get_data_transport_req_all',
        'get_coa_name', 'kasbon_fin_manage', 'get_dat_list_kasbon', 'get_dat_kasbon_list', 'get_dat_app_kasbon',
        'get_dat_app_kasbon_manage', 'get_dat_expense_data', 'get_dat_expense_pc', 'get_dat_approval_expense',
        'get_dat_approval_expense_manage', 'get_expense_app_finance', 'set_jurnal_expense', 'get_dat_pengembalian_kasbon',
        'form_pengembalian', 'get_dat_lebih_expense', 'verifikasi_pengembalian', 'get_dat_verifikasi_pengembalian',
        'verifikasi_pengembalian_detail');

    private $reader;
    private $blind;
    private $method;
    private $table;
    private $action;
    private $id;
    private $noDoc;
    private $before;
    private $departments;

    /** $departments = Closure yang mengembalikan array(id => nama); opsional. */
    public function __construct($db, $departments = null)
    {
        $this->reader = new Audit_documents($db);
        $this->departments = $departments;
    }

    private function departments()
    {
        if ($this->departments instanceof Closure) {
            try {
                $this->departments = (array) call_user_func($this->departments);
            } catch (Throwable $error) {
                $this->departments = array(); // nama hanya pelengkap tampilan
            }
        }
        return (array) $this->departments;
    }

    /** $data = metadata beginAudit, $post = input request. */
    public function begin($method, array $data, array $post = array())
    {
        $this->method = $method;
        $this->table = $this->action = $this->id = $this->noDoc = $this->before = null;
        $this->blind = false;
        if (!isset(self::WRITES[$method])) { return; }
        list($this->table, $this->action) = self::WRITES[$method];
        $id = $data['id'] ?? $post['id'] ?? null;
        if ($method === 'save_pengembalian_dana') { $id = $post['id_expense'] ?? null; }
        if ($method === 'reject' || $method === 'reject_manage') {
            $table = $data['table'] ?? null;
            $this->table = in_array($table, array('tr_expense', 'tr_kasbon', 'tr_transport_req'), true) ? $table : null;
        }
        if ($this->action === 'save') { $this->action = (string) $id === '' ? 'Tambah' : 'Edit'; }
        $this->id = is_scalar($id) && (string) $id !== '' ? (string) $id : null;
        // Gagal membaca tidak boleh menghilangkan aksinya; hanya rinciannya.
        try {
            if (strpos($method, 'del_detail') === 0) {
                $this->id = null;
                $detail = $this->row('tr_expense_detail', array('id' => $data['id_detail'] ?? ''));
                $this->noDoc = $detail['no_doc'] ?? null;
            }
            if ($this->table && $this->action !== 'Tambah' && $this->action !== 'Cetak') {
                $this->before = $this->snapshot();
            }
        } catch (RuntimeException $error) {
            $this->blind = true;
        }
    }

    /** Konteks tambahan untuk Module_audit_recorder::complete(). */
    public function finish($status, array $data)
    {
        if (in_array($this->method, self::READS, true)) {
            return (string) $status === '1' ? array('read' => true) : array();
        }
        if ($this->action === null) { return array(); }
        $action = ($data['outcome'] ?? null) === 'forbidden' ? 'Akses ditolak' : $this->action;
        $success = (string) $status === '1' && $action !== 'Akses ditolak';
        if (!empty($data['no_doc']) && is_scalar($data['no_doc']) && $this->noDoc === null) { $this->noDoc = (string) $data['no_doc']; }
        // Dokumen baru dicari lewat no_doc: id hasil insert() di controller bukan id baris.
        if ($action === 'Tambah' && $this->noDoc !== null) { $this->id = null; }
        $after = $document = null;
        try {
            if ($this->table && $success && $action !== 'Hapus' && $action !== 'Cetak') { $after = $this->snapshot(); }
            $document = $after ?: $this->before ?: ($this->table ? $this->snapshot() : null);
        } catch (RuntimeException $error) {
            $this->blind = true;
            $document = $this->before;
        }
        $context = array('action' => $action);
        $refs = $this->refs($document, $this->before);
        if ($refs) { $context['refs'] = $refs; }
        $number = $document['header']['no_doc'] ?? $this->noDoc;
        if ($number !== null && (string) $number !== '') { $context['ref_no'] = (string) $number; }
        if ($success && $action !== 'Cetak' && $this->table && !$this->blind) {
            $deleted = $action === 'Hapus';
            $changes = ($this->before || $after) ? $this->diff($this->before, $deleted ? null : $after) : array();
            // Snapshot sesudah hilang (tidak terbaca) tidak boleh tampil sebagai "semua dikosongkan".
            if (!$deleted && !$after) { $changes = array(); }
            if ($changes) {
                $context['changes'] = $changes;
            } elseif ($action === 'Edit' && $this->before && $after) {
                $context['read'] = true; // simpan tanpa perubahan (FR-10)
            }
        }
        return $context;
    }

    private function row($table, array $where)
    {
        $db = $this->reader->db();
        return (array) Audit_documents::result($db->get_where($table, $where))->row_array();
    }

    private function rows($table, array $where)
    {
        $db = $this->reader->db();
        return (array) Audit_documents::result($db->get_where($table, $where))->result_array();
    }

    private function snapshot()
    {
        if ($this->id !== null) {
            $header = $this->row($this->table, array('id' => $this->id));
        } elseif ($this->noDoc !== null) {
            $header = $this->row($this->table, array('no_doc' => $this->noDoc));
        } else {
            return null;
        }
        if (!$header) { return null; }
        $number = $header['no_doc'] ?? '';
        $details = array();
        if ((string) $number !== '') {
            if ($this->table === 'tr_expense') { $details = $this->rows('tr_expense_detail', array('no_doc' => $number)); }
            if ($this->table === 'tr_kasbon') { $details = $this->rows('tr_pr_detail_kasbon', array('id_kasbon' => $number)); }
            if ($this->table === 'tr_transport_req') { $details = $this->rows('tr_transport', array('no_req' => $number)); }
        }
        return array('header' => $header, 'details' => $details);
    }

    /** Dokumen utama di depan, lalu kasbon atau transport yang dimuatnya (Lihat Riwayat lintas dokumen). */
    private function refs($document, $before)
    {
        if (!$document || empty($document['header']['no_doc'])) { return array(); }
        $header = $document['header'];
        $refs = array(array('ref_table' => $this->table, 'ref_id' => (string) ($header['id'] ?? $header['no_doc']), 'ref_no' => (string) $header['no_doc']));
        $details = array_merge($document['details'], $before['details'] ?? array());
        $numbers = array();
        if ($this->table === 'tr_expense') {
            foreach (array_merge(array($header), $details) as $row) {
                foreach (explode(',', (string) ($row['id_kasbon'] ?? '')) as $number) { $numbers[trim($number)] = 'tr_kasbon'; }
            }
        }
        if ($this->table === 'tr_transport_req') {
            foreach ($details as $row) { $numbers[trim((string) ($row['no_doc'] ?? ''))] = 'tr_transport'; }
        }
        unset($numbers['']);
        foreach (array_slice($numbers, 0, 200, true) as $number => $table) {
            $refs[] = array('ref_table' => $table, 'ref_id' => (string) $number, 'ref_no' => (string) $number);
        }
        return $refs;
    }

    private function diff($before, $after)
    {
        $f = function ($label, $type = 'text', $map = null) {
            return array('label' => $label, 'type' => $type) + ($map ? array('map' => $map) : array());
        };
        $approve = array('0' => 'Belum', '1' => 'Disetujui');
        $bank = array('bank_id' => $f('Bank'), 'accname' => $f('Nama Rekening'), 'accnumber' => $f('No. Rekening', 'account'));
        $reject = array('reject_reason' => $f('Alasan Tolak'), 'reject_reason_finance' => $f('Alasan Tolak Finance'), 'sts_finance' => $f('Approval Finance', 'text', $approve));
        $base = array('tgl_doc' => $f('Tanggal'), 'nama' => $f('Nama'), 'departement' => $f('Departemen', 'text', $this->departments()));
        $labelOf = function ($prefix, $column) {
            return function ($row) use ($prefix, $column) { return $prefix . ': ' . (trim((string) ($row[$column] ?? '')) ?: '(tanpa nama)'); };
        };
        $detail = null;
        if ($this->table === 'tr_expense') {
            $fields = $base + array('informasi' => $f('Keterangan'), 'coa' => $f('COA'), 'jumlah' => $f('Jumlah', 'number'), 'total_kasbon' => $f('Total Kasbon', 'number'),
                'status' => $f('Status', 'text', array('0' => 'Menunggu Approval Finance', '1' => 'Menunggu Approval Management', '2' => 'Selesai', '3' => 'Menunggu Pengembalian', '4' => 'Menunggu Verifikasi', '9' => 'Ditolak')),
                'approval' => $f('Approver'), 'nilai_ppn' => $f('PPN', 'number'), 'nilai_pph' => $f('PPh', 'number'), 'pph_jenis' => $f('Jenis PPh', 'text', array('21' => 'PPh 21', '23' => 'PPh 23')),
                'pph_mode' => $f('Perlakuan PPh', 'text', array('potong' => 'Dipotong dari pembayaran', 'tanggung' => 'Ditanggung perusahaan')),
                'transfer_tanggal' => $f('Tanggal Transfer'), 'transfer_jumlah' => $f('Jumlah Transfer', 'number'), 'transfer_coa_bank' => $f('COA Bank Transfer'),
                'bukti_pengembalian' => $f('Bukti Pengembalian'), 'verif_reject_reason' => $f('Alasan Tolak Verifikasi')) + $bank + $reject;
            $detail = array('label' => $labelOf('Item', 'deskripsi'), 'fields' => array('tanggal' => $f('Tanggal'), 'deskripsi' => $f('Deskripsi'), 'coa' => $f('COA'),
                'qty' => $f('Qty', 'number'), 'harga' => $f('Harga', 'number'), 'kasbon' => $f('Kasbon', 'number'), 'expense' => $f('Expense', 'number'),
                'keterangan' => $f('Keterangan'), 'nilai_pph' => $f('PPh', 'number'), 'doc_file' => $f('Bon Bukti')));
        } elseif ($this->table === 'tr_kasbon') {
            $fields = $base + array('keperluan' => $f('Keperluan'), 'keterangan' => $f('Keterangan'), 'jumlah_kasbon' => $f('Jumlah Kasbon', 'number'),
                'coa' => $f('COA'), 'no_coa' => $f('COA Finance'), 'project' => $f('Project'), 'id_pr' => $f('No. PR'), 'doc_file' => $f('Lampiran'),
                'status' => $f('Status', 'text', array('0' => 'Menunggu Approval', '1' => 'Disetujui', '9' => 'Ditolak'))) + $bank + $reject;
            $detail = array('label' => $labelOf('Item', 'nm_material'), 'fields' => array('nm_material' => $f('Nama'), 'qty' => $f('Qty', 'number'),
                'unit' => $f('Satuan'), 'harga' => $f('Harga', 'number'), 'total_harga' => $f('Total', 'number')));
        } else {
            $transport = array('keperluan' => $f('Keperluan'), 'rute' => $f('Rute'), 'nopol' => $f('No. Polisi'), 'bensin' => $f('Bensin', 'number'),
                'tol' => $f('Tol', 'number'), 'parkir' => $f('Parkir', 'number'), 'lainnya' => $f('Lainnya', 'number'));
            if ($this->table === 'tr_transport') {
                $fields = $base + $transport + array('km_awal' => $f('KM Awal', 'number'), 'km_akhir' => $f('KM Akhir', 'number'), 'keterangan' => $f('Keterangan'),
                    'doc_file' => $f('Lampiran'), 'status' => $f('Status', 'text', array('0' => 'Menunggu', '1' => 'Disetujui')));
            } else {
                $fields = $base + array('date1' => $f('Periode Dari'), 'date2' => $f('Periode Sampai'), 'jumlah_expense' => $f('Jumlah', 'number'),
                    'status' => $f('Status', 'text', array('0' => 'Menunggu', '1' => 'Dicek Finance', '2' => 'Disetujui', '9' => 'Ditolak'))) + $bank + $reject;
                $detail = array('label' => $labelOf('Transport', 'no_doc'), 'fields' => array('no_doc' => $f('No. Transport'), 'tgl_doc' => $f('Tanggal')) + $transport);
            }
        }
        $details = array();
        if ($detail) {
            $details['baris'] = $detail + array('key' => 'id', 'old' => $before['details'] ?? array(), 'new' => $after['details'] ?? array());
        }
        $changes = new Audit_changes();
        return $changes->diff($before['header'] ?? null, $after['header'] ?? null, $fields, $details);
    }
}
