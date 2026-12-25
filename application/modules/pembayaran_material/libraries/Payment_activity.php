<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_documents.php';

/**
 * Activity Log untuk Pembayaran. Dipanggil dari beginAudit (foto sebelum) dan completeAudit (foto
 * sesudah). Hanya membaca database.
 */
class Payment_activity
{
    /**
     * method => aksi. Tiga method alur PO lama (request_payment_save, save_payment_new*) hanya dicatat
     * aksi dan nomornya.
     */
    const WRITES = array('save_payment' => 'Bayar', 'save_transfer_payment' => 'Bayar', 'request_payment_save' => 'Edit',
        'save_payment_new' => 'Bayar', 'save_payment_new_nonmaterial' => 'Bayar');

    /** Tidak mengubah dokumen (termasuk centang pilihan sementara). Sukses tidak dicatat. */
    const READS = array('index', 'payment_list', 'get_data_payment_list_pr', 'get_data_payment_list_non_pr', 'form_payment_new',
        'view_payment_new', 'get_list_rp_transfer', 'list_request_payment', 'transfer_draft', 'transfer_payment',
        'preview_transfer_payment', 'check_payment', 'clear_choosed_payment', 'proses_payment', 'used_choosed_payment',
        'get_list_req_payment', 'set_jurnal', 'set_jurnal_refill');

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
        // Gagal membaca tidak boleh menghilangkan aksinya; hanya rinciannya.
        try {
            if ($method === 'save_payment') {
                $ids = is_string($post['id_payment'] ?? null) ? explode(',', $post['id_payment']) : array();
                $this->specs = array($this->payments($ids));
            } elseif ($method === 'save_transfer_payment') {
                $this->specs = $this->transferSpecs($data['transfer_id'] ?? 0, $post);
            }
            if ($this->specs) { $this->before = $this->documents->snapshot($this->specs); }
        } catch (RuntimeException $error) {
            $this->blind = true;
        }
    }

    /** Konteks tambahan untuk Module_audit_recorder::complete(). */
    public function finish($status, array $data)
    {
        $success = (string) $status === '1';
        if (in_array($this->method, self::READS, true)) { return $success ? array('read' => true) : array(); }
        if (!array_key_exists($this->method, self::WRITES)) { return array(); }

        // Pembayaran tersimpan tetapi unggahan sebagian gagal: status 0, datanya tetap berubah.
        $saved = $success || ($data['outcome'] ?? null) === 'partial_upload_failure';
        $voucher = trim((string) ($data['payment_number'] ?? $data['request_number'] ?? ''));
        $specs = $this->specs;
        $before = $this->before;
        $after = array();
        if ($saved && $voucher !== '' && in_array($this->method, array('save_payment', 'save_transfer_payment'), true)) {
            // Nomor pembayaran baru ada setelah simpan; ditaruh di depan agar menjadi dokumen utama.
            $new = $this->created($voucher);
            $specs = array_merge($new, $specs);
            $before = array_merge(array_fill(0, count($new), array()), $before);
            try {
                $after = $this->documents->snapshot($specs);
            } catch (RuntimeException $error) {
                $this->blind = true;
            }
        }

        $context = array('action' => self::WRITES[$this->method]);
        $refs = $this->documents->refs($specs, $before, $after);
        if (!$refs && $voucher !== '') {
            $refs = array(array('ref_table' => 'tr_payment_paid', 'ref_id' => $voucher, 'ref_no' => $voucher));
        }
        if ($refs) {
            $context['refs'] = $refs;
            $context['ref_no'] = $refs[0]['ref_no'];
        }
        if ($saved && $after && !$this->blind) {
            $changes = $this->documents->changes($specs, $before, $after);
            if ($changes) { $context['changes'] = $changes; }
        }
        return $context;
    }

    /** id 0 = draft dari dokumen jalur lama: baris transfer baru dibuat saat dibayar. */
    private function transferSpecs($id, array $post)
    {
        $db = $this->documents->db();
        if ((int) $id !== 0) {
            $transfer = (array) Audit_documents::result($db->get_where('tr_rp_transfer', array('id' => (int) $id)))->row_array();
            $items = Audit_documents::result($db->get_where('tr_rp_pengajuan_d', array('id_transfer' => (int) $id)))->result_array();
            $ids = array_column($items, 'payment_approval_id');
            $header = $transfer['id_pengajuan'] ?? '';
        } else {
            $draft = $post['draft']['ids'] ?? '';
            $ids = is_string($draft) ? explode(';', $draft) : array();
            $numbers = Audit_documents::values(array_column(Audit_documents::result($db->where_in('id', Audit_documents::values($ids) ?: array(''))->get('payment_approve'))->result_array(), 'no_doc'));
            $items = Audit_documents::result($db->where_in('no_dokumen', $numbers ?: array(''))->get('tr_rp_pengajuan_d'))->result_array();
            $header = $items[0]['id_pengajuan'] ?? '';
        }
        $f = array('Audit_documents', 'field');
        return array($this->payments($ids),
            array('table' => 'tr_rp_pengajuan_h', 'column' => 'id', 'values' => array($header), 'name' => 'Pengajuan', 'title' => 'no_pengajuan', 'ref' => 'no_pengajuan',
                'fields' => array('no_pengajuan' => $f('No. Pengajuan'))));
    }

    private function payments($ids)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'payment_approve', 'column' => 'id', 'values' => $ids, 'name' => 'Payment', 'title' => 'no_doc', 'ref' => 'no_doc',
            'fields' => array('no_doc' => $f('Dokumen'), 'nama' => $f('Nama'), 'jumlah' => $f('Jumlah', 'number'),
                'status' => $f('Status', 'text', array('1' => 'Menunggu Dibayar', '2' => 'Dibayar')), 'id_payment' => $f('No. Pembayaran'),
                'tgl_bayar' => $f('Tanggal Bayar'), 'keterangan_pembayaran' => $f('Keterangan Pembayaran'), 'coa_bank' => $f('COA Bank'),
                'nm_coa_bank' => $f('Bank Pembayar'), 'mata_uang' => $f('Mata Uang'), 'payment_bank' => $f('Payment Bank', 'number'),
                'total_payment' => $f('Total Payment', 'number'), 'selisih' => $f('Selisih', 'number'), 'tipe_pph' => $f('Jenis PPh'),
                'total_pph' => $f('PPh', 'number'), 'total_ppn' => $f('PPN', 'number')));
    }

    /** Baris yang dibuat oleh pembayaran: voucher, nomor BBK, dan jurnal staging. */
    private function created($voucher)
    {
        $f = array('Audit_documents', 'field');
        return array(
            array('table' => 'tr_payment_paid', 'column' => 'id', 'values' => array($voucher), 'name' => 'Pembayaran', 'title' => 'id', 'ref' => 'id',
                'fields' => array('id' => $f('No. Pembayaran'), 'bank_charge' => $f('Biaya Admin', 'number'),
                    'admin_charge_bearer' => $f('Admin Ditanggung', 'text', array('company' => 'Perusahaan', 'recipient' => 'Penerima')))),
            array('table' => 'tr_bbk_voucher', 'column' => 'id_payment', 'values' => array($voucher), 'name' => 'BBK', 'title' => 'no_bbk', 'ref' => 'no_bbk',
                'fields' => array('no_bbk' => $f('No. BBK'))),
            array('table' => 'tr_jurnal', 'column' => 'no_transaksi', 'values' => array($voucher), 'name' => 'Jurnal', 'title' => 'coa', 'ref' => null,
                // Keterangan jurnal memuat teks bebas (dijaga tes audit), jadi tidak direkam.
                'fields' => array('coa' => $f('COA'), 'nm_coa' => $f('Nama COA'),
                    'debit' => $f('Debit', 'number'), 'kredit' => $f('Kredit', 'number'))),
        );
    }
}
