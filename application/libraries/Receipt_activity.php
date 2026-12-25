<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Audit_documents.php';

/**
 * Activity Log untuk Penerimaan: penerimaan_uang, alokasi, unlocated_penerimaan. Foto sebelum di begin,
 * foto sesudah di finish. Hanya membaca database.
 */
class Receipt_activity
{
    const WRITES = array(
        'penerimaan_uang' => array('save_penerimaan_piutang' => 'Tambah', 'save_kwitansi_deposit' => 'Tambah', 'rollback_penerimaan' => 'Rollback'),
        'alokasi' => array('upload_rekening_koran' => 'Tambah', 'save_manual_alokasi' => 'Tambah', 'save_alokasi' => 'Tambah',
            'save_split_alokasi' => 'Tambah', 'approve_data' => 'Setujui', 'update_pending_data' => 'Edit', 'delete_pending_data' => 'Hapus'),
        'unlocated_penerimaan' => array('proses_save' => 'Tambah', 'pindahkan' => 'Edit', 'rollback' => 'Rollback'),
    );

    /** Tidak mengubah dokumen (termasuk preview). Sukses tidak dicatat. */
    const READS = array(
        'penerimaan_uang' => array('index', 'get_report_penerimaan', 'add_penerimaan_uang', 'get_receipt_companies', 'get_customer_deposit',
            'get_customer_deposit_ledger', 'get_inv_by_cust', 'process_alokasi', 'process_kwitansi_deposit', 'detail', 'view', 'view_surat',
            'draft_rows', 'get_alokasi_penerimaan'),
        'alokasi' => array('index', 'get_bank_sesuai_alokasi', 'get_alokasi_detail', 'get_jenis_bank', 'get_alokasi',
            'get_alokasi_split_detail', 'get_open_kwitansi_deposit', 'get_view_split_alokasi', 'review_upload', 'get_pending_alokasi'),
        'unlocated_penerimaan' => array('index', 'get_unlocated_penerimaan', 'get_daftar_unl', 'proses_get', 'get_open_kwitansi_deposit', 'lihat_jurnal'),
    );
    const EXPORTS = array('export_excel');

    /** Sama dengan label jenis alokasi di daftar Alokasi. */
    const JENIS = array(1 => 'Penerimaan Piutang', 2 => 'Unlocated Penerimaan', 3 => 'Pengembalian Kasbon', 4 => 'Mutasi',
        5 => 'Transaksi Bank', 6 => 'Pembayaran', 7 => 'Alokasi Kalibrasi', 8 => 'Deposit');

    private $banks;

    private $documents;
    private $blind;
    private $module;
    private $method;
    private $post = array();
    private $specs = array();
    private $before = array();

    public function __construct($db)
    {
        $this->documents = new Audit_documents($db);
    }

    public function begin($module, $method, array $post = array())
    {
        $this->module = $module;
        $this->method = $method;
        $this->post = $post;
        $this->specs = $this->before = array();
        $this->blind = false;
        if (!isset(self::WRITES[$module][$method])) { return; }
        // Gagal membaca tidak boleh menghilangkan aksinya; hanya rinciannya.
        try {
            $this->specs = $this->specs(array());
            if ($this->specs) { $this->before = $this->documents->snapshot($this->specs); }
        } catch (RuntimeException $error) {
            $this->blind = true;
        }
    }

    /** Konteks tambahan untuk Module_audit_recorder::complete(). $result = data penutup dari controller. */
    public function finish($status, array $result)
    {
        $success = (string) $status === '1';
        if (in_array($this->method, self::READS[$this->module] ?? array(), true)) { return $success ? array('read' => true) : array(); }
        if ($success && ($result['outcome'] ?? null) === 'preview') { return array('read' => true); }
        if (in_array($this->method, self::EXPORTS, true)) { return array('action' => 'Export'); }
        if (!isset(self::WRITES[$this->module][$this->method])) { return array(); }

        $action = self::WRITES[$this->module][$this->method];
        if (($result['reason'] ?? null) === 'permission_denied') {
            $action = 'Akses ditolak';
            $success = false;
        }
        $specs = $this->specs;
        $before = $this->before;
        $after = array();
        if ($success) {
            try {
                // Nomor baru (penerimaan, header alokasi, unlocated) baru ada setelah disimpan; ditaruh di depan.
                $new = $this->specs($result, true);
                $specs = array_merge($new, $specs);
                $before = array_merge(array_fill(0, count($new), array()), $before);
                if ($specs) { $after = $this->documents->snapshot($specs); }
            } catch (RuntimeException $error) {
                $this->blind = true;
            }
        }
        $context = array('action' => $action);
        $refs = $this->documents->refs($specs, $before, $after);
        if ($refs) {
            $context['refs'] = $refs;
            $context['ref_no'] = $refs[0]['ref_no'];
        }
        if ($success && $after && !$this->blind) {
            $changes = $this->documents->changes($specs, $before, $after);
            if ($changes) { $context['changes'] = $changes; }
        }
        return $context;
    }

    /** Tanpa $created: dokumen yang sudah ada sebelum aksi. Dengan $created: baris yang baru dibuat aksi ini. */
    private function specs(array $result, $created = false)
    {
        $post = $this->post;
        switch ($this->module . '/' . $this->method) {
            case 'penerimaan_uang/save_penerimaan_piutang':
                if ($created) { return $this->receipt('no_surat', $result['no_surat'] ?? ''); }
                $invoices = array();
                for ($i = 1; $i <= min(100, (int) (is_scalar($post['no_inv'] ?? null) ? $post['no_inv'] : 0)); $i++) {
                    $invoices[] = $post['id_inv_' . $i] ?? '';
                }
                return array($this->invoices($invoices));
            case 'penerimaan_uang/save_kwitansi_deposit':
                return $created ? $this->receipt('no_surat', $result['no_surat'] ?? '') : array();
            case 'penerimaan_uang/rollback_penerimaan':
                if ($created) { return array(); }
                $specs = $this->receipt('id', $post['id_penerimaan'] ?? '');
                $rows = $this->documents->snapshot(array($specs[0], $specs[1]));
                // Jurnal terhubung lewat nomor surat, dan saldo invoice ikut kembali.
                $specs[2]['values'] = array_column($rows[0], 'no_surat');
                $specs[1]['column'] = 'id_header';
                $specs[1]['values'] = array_column($rows[0], 'no_surat');
                $raw = $specs[1];
                unset($raw['row']); // pencarian invoice butuh id asli
                $details = $this->documents->snapshot(array($raw));
                $specs[] = $this->invoices(array_column($details[0], 'id_inv'));
                return $specs;
            case 'alokasi/upload_rekening_koran':
                return $created ? array($this->allocation($result['id_header'] ?? '')) : array();
            case 'alokasi/save_manual_alokasi':
                // Upload tidak merinci baris mutasi (bisa ratusan); input manual hanya satu baris.
                return $created ? array($this->allocation($result['id_header'] ?? ''), $this->lines('id_header', $result['id_header'] ?? '')) : array();
            case 'alokasi/save_alokasi':
                return $created ? array() : array($this->allocation($post['id'] ?? ''), $this->lines('id_header', $post['id'] ?? ''));
            case 'alokasi/save_split_alokasi':
                if ($created) { return array(); }
                $line = $this->lines('id', $post['id'] ?? '');
                // Split menulis sts='8' ke enum '0'..'7', sehingga tersimpan '7'. Jenisnya ada di baris Split.
                $line['fields']['sts']['map'] = array('0' => 'Open', '7' => 'Dialokasikan', '8' => 'Dialokasikan');
                return array($this->allocationOf($post['id'] ?? ''), $line, $this->splits('id_alokasi_detail', $post['id'] ?? ''));
            case 'alokasi/approve_data':
            case 'alokasi/delete_pending_data':
                return $created ? array() : array($this->allocation($post['id_header'] ?? ''), $this->lines('id', $post['ids'] ?? array()));
            case 'alokasi/update_pending_data':
                return $created ? array() : array($this->allocationOf($post['id'] ?? ''), $this->lines('id', $post['id'] ?? ''));
            case 'unlocated_penerimaan/proses_save':
                if (!$created) { return array($this->splits('id', $post['id'] ?? '')); }
                $number = $result['no_unlocated'] ?? '';
                return array($this->unlocated('no_unlocated', $number), $this->journal($number));
            case 'unlocated_penerimaan/pindahkan':
            case 'unlocated_penerimaan/rollback':
                $ids = $post['ids'] ?? array();
                return $created ? array() : array($this->unlocated('id_alokasi_split', $ids), $this->splits('id', $ids));
        }
        return array();
    }

    private function receipt($column, $value)
    {
        $f = array('Audit_documents', 'field');
        return array(
            array('table' => 'tr_penerimaan_piutang', 'column' => $column, 'values' => array($value), 'name' => 'Penerimaan', 'title' => 'no_surat', 'ref' => 'no_surat',
                'fields' => array('no_surat' => $f('No. Penerimaan'), 'nm_customer' => $f('Customer'), 'jenis_penerimaan' => $f('Jenis'),
                    'nominal_penerimaan_bank' => $f('Nominal Bank', 'number'))),
            array('table' => 'tr_penerimaan_piutang_detail', 'column' => 'id_header', 'values' => array($value), 'name' => 'Alokasi Invoice', 'title' => 'id_inv', 'ref' => null,
                // id_inv adalah id internal; nomor yang dikenal user ada di snapshot konsultasi.
                'row' => function ($row) {
                    $number = json_decode((string) ($row['consulting_snapshot'] ?? ''), true)['invoice_no'] ?? '';
                    if ($number !== '') { $row['id_inv'] = $number; }
                    return $row;
                },
                'fields' => array('id_inv' => $f('Invoice'), 'penerimaan' => $f('Penerimaan', 'number'), 'pph23' => $f('PPh 23', 'number'),
                    'biaya_admin' => $f('Biaya Admin', 'number'), 'sisa_piutang' => $f('Sisa Piutang', 'number'))),
            $this->journal($value),
        );
    }

    private function invoices($ids)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'tr_invoicing', 'column' => 'id', 'values' => $ids, 'name' => 'Invoice', 'title' => 'no_invoice', 'ref' => 'no_invoice',
            'fields' => array('no_invoice' => $f('No. Invoice'), 'saldo_piutang' => $f('Saldo Piutang', 'number')));
    }

    private function journal($number)
    {
        $f = array('Audit_documents', 'field');
        // Keterangan jurnal memuat teks bebas, jadi tidak direkam.
        return array('table' => 'tr_jurnal', 'column' => 'no_transaksi', 'values' => array($number), 'name' => 'Jurnal', 'title' => 'coa', 'ref' => null,
            'fields' => array('coa' => $f('COA'), 'nm_coa' => $f('Nama COA'), 'debit' => $f('Debit', 'number'), 'kredit' => $f('Kredit', 'number')));
    }

    private function allocation($id)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'tr_alokasi', 'column' => 'id', 'values' => array($id), 'name' => 'Alokasi', 'title' => 'id', 'ref' => 'id',
            'fields' => array('id' => $f('No. Alokasi'), 'jenis_bank' => $f('Bank', 'text', $this->banks()), 'tanggal_transaksi_from' => $f('Dari Tanggal'),
                'tanggal_transaksi_to' => $f('Sampai Tanggal'), 'total_debit' => $f('Total Debit', 'number'),
                'total_credit' => $f('Total Kredit', 'number'), 'saldo_akhir' => $f('Saldo Akhir', 'number'), 'status_alokasi' => $f('Status', 'text', array('1' => 'Belum Selesai', '2' => 'Selesai Dialokasikan'))));
    }

    /** Header alokasi dari satu baris mutasi, supaya aksi per baris tetap punya nomor dokumen dan riwayat. */
    private function allocationOf($lineId)
    {
        $rows = $this->documents->snapshot(array($this->lines('id', $lineId)));
        return $this->allocation($rows[0][0]['id_header'] ?? '');
    }

    /** tr_alokasi.jenis_bank = list_bank.id. Gagal dibaca: tampil kodenya. */
    private function banks()
    {
        if ($this->banks === null) {
            $this->banks = array();
            try {
                $query = Audit_documents::result($this->documents->db()->get('list_bank'));
                $this->banks = array_column((array) $query->result_array(), 'nama_bank', 'id');
            } catch (RuntimeException $error) {
                // Nama bank hanya pelengkap tampilan.
            }
        }
        return $this->banks;
    }

    private function lines($column, $values)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'tr_alokasi_detail', 'column' => $column, 'values' => $values, 'name' => 'Mutasi', 'title' => 'reference_no', 'ref' => null,
            'fields' => array('reference_no' => $f('Reference No'), 'tanggal_transaksi' => $f('Tanggal'), 'nominal_debit' => $f('Debit', 'number'),
                'nominal_kredit' => $f('Kredit', 'number'), 'status_approval' => $f('Approval', 'text', array('approved' => 'Disetujui', 'pending' => 'Menunggu Approval')),
                'sts' => $f('Status Alokasi', 'text', array('0' => 'Open') + self::JENIS),
                'nilai_terpakai' => $f('Nilai Terpakai', 'number')));
    }

    private function splits($column, $values)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'tr_alokasi_split', 'column' => $column, 'values' => $values, 'name' => 'Split', 'title' => 'jenis_alokasi', 'ref' => null,
            'fields' => array('jenis_alokasi' => $f('Jenis Alokasi', 'text', self::JENIS), 'nominal' => $f('Nominal', 'number'), 'no_kwitansi' => $f('No. Kwitansi')));
    }

    private function unlocated($column, $values)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'tr_unlocated_penerimaan', 'column' => $column, 'values' => is_array($values) ? $values : array($values),
            'name' => 'Unlocated', 'title' => 'no_unlocated', 'ref' => 'no_unlocated',
            'fields' => array('no_unlocated' => $f('No. Unlocated'), 'nm_company' => $f('Company'), 'tgl_jurnal' => $f('Tanggal Jurnal'),
                'nominal' => $f('Nominal', 'number'),
                'status' => $f('Status', 'text', array('processed' => 'Sudah Diproses', 'moved' => 'Dipindahkan')), 'moved_to_jenis' => $f('Dipindah ke', 'text', self::JENIS)));
    }
}
