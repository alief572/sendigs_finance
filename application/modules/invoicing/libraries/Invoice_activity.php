<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_documents.php';

/**
 * Activity Log untuk Invoicing. Dipanggil dari beginAudit (foto sebelum) dan completeAudit (foto
 * sesudah). Hanya membaca database.
 */
class Invoice_activity
{
    const WRITES = array(
        'save_invoice' => 'Tambah', 'save_invoice_vuca' => 'Tambah', 'save_invoice_non_konsultasi' => 'Tambah',
        'update_invoice' => 'Edit', 'update_invoice_vuca' => 'Edit', 'update_invoice_non_konsultasi' => 'Edit',
        'save_keterangan_print' => 'Edit', 'save_keterangan_print_vuca' => 'Edit', 'save_keterangan_print_non_kons' => 'Edit',
        'save_keterangan_print_kwitansi' => 'Edit', 'save_keterangan_print_kwitansi_vuca' => 'Edit', 'save_coa_mapping' => 'Edit',
        'close_penawaran_non_kons' => 'Tutup',
    );

    const PRINTS = array('print_invoicing', 'print_invoice_non_kons', 'print_invoicing_vuca', 'print_kwitansi', 'print_kwitansi_vuca',
        'print_tanda_terima', 'print_alamat_amplop');
    const EXPORTS = array('download_invoiced', 'download_excel');

    /** Tidak mengubah dokumen. Sukses tidak dicatat. */
    const READS = array('coa_settings', 'index', 'add_invoice', 'add_invoice_non_konsultasi', 'add_invoice_vuca', 'view_invoicing',
        'view_invoicing_vuca', 'edit_invoicing', 'edit_invoicing_vuca', 'get_data_spk', 'invoiced_summary',
        'get_data_quotation_non_konsultasi', 'create_invoice_non_konsultasi', 'edit_invoice_non_kons', 'view_invoicing_non_kons',
        'list_penawaran_non_kons', 'hitung_jurnal', 'change_jurnal_invoice', 'view_invoice_non_kons');

    private $documents;
    private $penawaranTable;
    private $blind;
    private $method;
    private $specs = array();
    private $before = array();

    public function __construct($db, $penawaranTable = 'kons_tr_penawaran_non_konsultasi')
    {
        $this->documents = new Audit_documents($db);
        $this->penawaranTable = $penawaranTable;
    }

    public function begin($method, array $data, array $post = array())
    {
        $this->method = $method;
        $this->specs = $this->before = array();
        $this->blind = false;
        if (!array_key_exists($method, self::WRITES)) { return; }
        // Gagal membaca tidak boleh menghilangkan aksinya; hanya rinciannya.
        try {
            if ($method === 'save_coa_mapping') {
                $this->specs = array($this->mapping($post['source_company_id'] ?? ''));
            } elseif ($method === 'close_penawaran_non_kons') {
                $this->specs = array($this->quotation($post['id_penawaran'] ?? ''));
            } elseif (self::WRITES[$method] === 'Edit') {
                $this->specs = $this->invoice($post['id_invoicing'] ?? $post['id'] ?? '');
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
        if (in_array($this->method, self::PRINTS, true)) { return $this->printed($data); }
        if (in_array($this->method, self::EXPORTS, true)) { return array('action' => 'Export'); }
        if (!array_key_exists($this->method, self::WRITES)) { return array(); }

        $action = self::WRITES[$this->method];
        if (($data['reason'] ?? null) === 'permission_denied') {
            $action = 'Akses ditolak';
            $success = false;
        }
        $after = array();
        try {
            // Invoice baru baru punya id setelah disimpan.
            if ($success && $action === 'Tambah') { $this->specs = $this->invoice($data['id_invoicing'] ?? ''); }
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

    private function printed(array $data)
    {
        $context = array('action' => 'Cetak');
        try {
            $specs = $this->invoice($data['id_invoicing'] ?? $data['id'] ?? '');
            $refs = $this->documents->refs($specs, $this->documents->snapshot(array($specs[0])), array());
        } catch (RuntimeException $error) {
            return $context;
        }
        if ($refs) {
            $context['refs'] = $refs;
            $context['ref_no'] = $refs[0]['ref_no'];
        }
        return $context;
    }

    /** Header (dokumen utama), item non konsultasi, dan jurnal satu invoice. */
    private function invoice($id)
    {
        $f = array('Audit_documents', 'field');
        return array(
            array('table' => 'tr_invoicing', 'column' => 'id', 'values' => array($id), 'name' => 'Invoice', 'title' => 'no_invoice', 'ref' => 'no_invoice',
                'fields' => array('no_invoice' => $f('No. Invoice'), 'tanggal_invoice' => $f('Tanggal Invoice'), 'nm_customer' => $f('Customer'),
                    'address' => $f('Alamat'), 'nm_project' => $f('Project'), 'no_po' => $f('No. PO'), 'no_faktur' => $f('No. Faktur'),
                    'total_nominal' => $f('Nominal', 'number'), 'dpp_nilai_lain' => $f('DPP Nilai Lain', 'number'), 'ppn_persen' => $f('PPN %', 'number'),
                    'ppn_jurnal' => $f('PPN', 'number'), 'pph_jurnal' => $f('PPh', 'number'), 'biaya_kirim' => $f('Biaya Kirim', 'number'),
                    'total_akhir' => $f('Total', 'number'), 'tax_treatment' => $f('Perlakuan Pajak'), 'print_keterangan' => $f('Keterangan Cetak'))),
            array('table' => 'tr_invoice_detail_non_kons', 'column' => 'id_header', 'values' => array($id), 'name' => 'Item', 'title' => 'nm_item', 'ref' => null,
                'fields' => array('nm_item' => $f('Item'), 'qty' => $f('Qty', 'number'), 'harga' => $f('Harga', 'number'), 'total' => $f('Total', 'number'))),
            // Keterangan jurnal memuat teks bebas (dijaga tes audit), jadi tidak direkam.
            array('table' => 'tr_jurnal', 'column' => 'no_transaksi', 'values' => array($id), 'name' => 'Jurnal', 'title' => 'coa', 'ref' => null,
                'fields' => array('coa' => $f('COA'), 'nm_coa' => $f('Nama COA'), 'nm_company' => $f('Company'),
                    'debit' => $f('Debit', 'number'), 'kredit' => $f('Kredit', 'number'))),
        );
    }

    private function mapping($source)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => 'ms_invoice_coa_mapping', 'column' => 'source_company_id', 'values' => array($source), 'name' => 'Mapping COA company', 'title' => 'source_company_id', 'ref' => null,
            'fields' => array('source_company_id' => $f('Company'), 'owner_company_id' => $f('Company Pemilik'), 'accounts' => $f('Akun')));
    }

    private function quotation($id)
    {
        $f = array('Audit_documents', 'field');
        return array('table' => $this->penawaranTable, 'column' => 'id_penawaran', 'values' => array($id), 'name' => 'Penawaran', 'title' => 'id_penawaran', 'ref' => 'id_penawaran',
            'fields' => array('id_penawaran' => $f('Penawaran'), 'sts_close' => $f('Status Tutup', 'text', array('0' => 'Terbuka', '1' => 'Ditutup'))));
    }
}
