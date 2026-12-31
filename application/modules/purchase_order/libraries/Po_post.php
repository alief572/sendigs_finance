<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Po_journal.php';

/**
 * Bantuan database bersama dokumen PO versi 2 (Receive Invoice, Incoming): kunci tulis, data PO, dan
 * posting baris Po_journal ke tr_jurnal (masuk Jurnal All, belum posting).
 */
class Po_post
{
    /** Company HRIS departemen => kons_tr_company. Harus sama dengan Request_payment_model::company_map(). */
    /** No. Payment untuk RI (alias tabel tr_invoice_po = i), NULL bila belum dibayar. tr_expense.status tidak berubah saat Payment. */
    const SQL_PAYMENT = "(SELECT MAX(a.id_payment) FROM payment_approve a WHERE a.no_doc = i.id AND a.status = 2 AND COALESCE(a.id_payment, '') <> '')";

    /** Tahap RI yang belum dibayar (alias tr_invoice_po = i). */
    const SQL_TAHAP = "(CASE WHEN EXISTS (SELECT 1 FROM payment_approve a WHERE a.no_doc = i.id) THEN 'Menunggu Payment'
        WHEN EXISTS (SELECT 1 FROM request_payment q WHERE q.no_doc = i.id) THEN 'Menunggu Approval Request Payment' ELSE 'Di Request Payment' END)";

    const COMPANY = array('COM003' => '7', 'COM006' => '3', 'COM012' => '4');

    private $ci;

    public function __construct()
    {
        $this->ci = &get_instance();
    }

    /** true bila salah satu dokumen (no_po atau no_surat) adalah PO alur baru; menu lama menolaknya. */
    public static function ada_v2($db, array $dokumen)
    {
        if (!$dokumen) return false;
        $q = $db->query('SELECT COUNT(*) AS n FROM tr_purchase_order WHERE alur_versi = 2 AND (no_po IN ? OR no_surat IN ?)', array($dokumen, $dokumen));
        $row = is_object($q) && method_exists($q, 'row') ? $q->row() : null;
        return !empty($row->n);
    }

    /**
     * Tagihan PO versi 2 di Request Payment: DPP = total - PPN, PPN diambil dari Receive Invoice (tidak dihitung ulang).
     * Mengembalikan [no_doc => ['dpp', 'ppn']] hanya untuk dokumen RI versi 2.
     */
    public static function tagihan_rp($db, array $no_docs)
    {
        $ri = array_values(array_filter($no_docs, function ($n) {
            return is_string($n) && strpos($n, 'RI-') === 0;
        }));
        if (!$ri || !method_exists($db, 'query')) return array();
        $q = $db->query('SELECT id, total_invoice, nilai_ppn FROM tr_invoice_po WHERE jenis IS NOT NULL AND id IN ?', array($ri));
        $out = array();
        foreach (is_object($q) && method_exists($q, 'result_array') ? $q->result_array() : array() as $r) {
            if (isset($r['id'])) $out[$r['id']] = array('dpp' => (float)$r['total_invoice'] - (float)$r['nilai_ppn'], 'ppn' => (float)$r['nilai_ppn']);
        }
        return $out;
    }

    /** Bagi $bayar ke PO di dalam satu RI sebanding nilai tagihannya; baris terakhir menerima sisa pembulatan. */
    public static function porsi(array $details, $bayar)
    {
        $total = array_sum(array_column($details, 'total'));
        $sisa = round((float)$bayar, 2);
        $out = array();
        foreach (array_values($details) as $i => $d) {
            $nilai = $i === count($details) - 1 ? $sisa : ($total > 0 ? round($bayar * $d['total'] / $total, 2) : 0);
            $sisa = round($sisa - $nilai, 2);
            $out[] = $d + array('bayar' => $nilai);
        }
        return $out;
    }

    public function must($ok)
    {
        if ($ok === false) throw new RuntimeException('Gagal menyimpan dokumen PO.');
    }

    /** Satu kunci bernama (nomor urut, sisa qty / termin) + satu transaksi. */
    public function write($callback)
    {
        $db = $this->ci->db;
        if ((int)$db->query("SELECT GET_LOCK('po_v2_write', 10) AS ok")->row()->ok !== 1) {
            throw new InvalidArgumentException('Sistem sedang memproses dokumen PO lain, coba lagi.');
        }
        try {
            $this->must($db->trans_begin());
            try {
                $result = $callback();
                if ($db->trans_status() === false || $db->trans_commit() === false) throw new RuntimeException('Transaksi PO gagal.');
                return $result;
            } catch (Throwable $e) {
                $db->trans_rollback();
                throw $e;
            }
        } finally {
            $db->query("SELECT RELEASE_LOCK('po_v2_write')");
        }
    }

    /** PO versi 2 yang sudah Approved dan belum Closed, terkunci sampai transaksi selesai. */
    public function po($no_po)
    {
        $po = $this->ci->db->query('SELECT * FROM tr_purchase_order WHERE no_po = ? FOR UPDATE', array((string)$no_po))->row_array();
        if (!$po || (int)$po['alur_versi'] !== 2) throw new InvalidArgumentException('PO tidak ditemukan.');
        if ((string)$po['status'] !== '2') throw new InvalidArgumentException('PO ' . $po['no_surat'] . ' belum Approved.');
        if (!empty($po['close_po'])) throw new InvalidArgumentException('PO ' . $po['no_surat'] . ' sudah Closed.');
        return $po;
    }

    public function supplier($kode)
    {
        return $this->ci->db->get_where('new_supplier', array('kode_supplier' => $kode))->row_array();
    }

    public function dpp(array $po)
    {
        return (float)$po['subtotal'] - (float)$po['total_ppn'];
    }

    public function top(array $po)
    {
        return $this->ci->db->order_by('id')->get_where('tr_top_po', array('no_po' => $po['no_po']))->result_array();
    }

    /** Sisa Uang Muka = DPP yang sudah di-Receive Invoice DP dikurangi yang sudah dipotong. */
    public function sisa_dp(array $po)
    {
        $db = $this->ci->db;
        $masuk = $db->query("SELECT COALESCE(SUM(d.nilai),0) AS n FROM tr_po_invoice_detail d JOIN tr_invoice_po i ON i.id = d.id_invoice WHERE d.no_po = ? AND i.jenis = 'dp'", array($po['no_po']))->row()->n;
        $ri = $db->query('SELECT COALESCE(SUM(potong_dp),0) AS n FROM tr_po_invoice_detail WHERE no_po = ?', array($po['no_po']))->row()->n;
        $in = $db->query('SELECT COALESCE(SUM(potong_dp),0) AS n FROM tr_po_incoming_po WHERE no_po = ?', array($po['no_po']))->row()->n;
        return (float)$masuk - (float)$ri - (float)$in;
    }

    /** Nomor Incoming PO ini yang masih punya Unbill tetapi belum di-Receive Invoice. */
    public function belum_ditagih($no_po)
    {
        return array_column($this->ci->db->query('SELECT h.no_incoming FROM tr_po_incoming_po d JOIN tr_po_incoming h ON h.id = d.id_incoming
             WHERE d.no_po = ? AND d.nilai > d.potong_dp AND NOT EXISTS (SELECT 1 FROM tr_invoice_po i WHERE i.id_incoming = h.id) ORDER BY h.id', array($no_po))->result_array(), 'no_incoming');
    }

    /** Company dan divisi jurnal dari departemen PO, sama dengan pemetaan jurnal PO sistem sekarang. */
    public function unit(array $po)
    {
        $out = array('id_company' => '', 'nm_company' => '', 'id_divisi' => '', 'nm_divisi' => '');
        $dept = explode(',', (string)$po['id_dept'])[0];
        if ($dept === '') return $out;
        $hris = $this->ci->load->database('hris', true);
        $d = $hris->get_where('departments', array('id' => $dept))->row_array();
        if (!$d) return $out;
        $div = $hris->get_where('divisions', array('id' => $d['division_id']))->row_array();
        if ($div) {
            $out['id_divisi'] = $div['id'];
            $out['nm_divisi'] = $div['name'];
        }
        if (isset(self::COMPANY[$d['company_id']])) {
            $c = $this->ci->load->database('consultant', true)->get_where('kons_tr_company', array('id' => self::COMPANY[$d['company_id']]))->row_array();
            if ($c) {
                $out['id_company'] = $c['id'];
                $out['nm_company'] = $c['nm_company'];
            }
        }
        return $out;
    }

    /** [no_perkiraan => nama] di coa_master utama; kode yang tidak terdaftar tidak ikut. */
    public function nama_coa(array $codes)
    {
        if (!$codes) return array();
        $acc = $this->ci->load->database('accounting', true);
        return array_column($acc->select('no_perkiraan, nama')->where_in('no_perkiraan', $codes)->get('coa_master')->result_array(), 'nama', 'no_perkiraan');
    }

    private function nomor_jurnal()
    {
        $akhir = int_to_roman(date('m')) . '-' . date('y');
        $row = $this->ci->db->query('SELECT MAX(no_jurnal) AS maxno FROM tr_jurnal WHERE no_jurnal LIKE ?', array('%' . $akhir . '%'))->row();
        return sprintf('%05d', (int)substr((string)$row->maxno, 0, 5) + 1) . '-AJV-' . $akhir;
    }

    /** $lines dari Po_journal; $jenis = 'Receive Invoice PO' atau 'Incoming PO' (card PO di Jurnal All). */
    public function jurnal(array $po, array $lines, $no_transaksi, $jenis, $tanggal, $user)
    {
        $unit = $this->unit($po);
        $nama = $this->nama_coa(array_column($lines, 'coa'));
        $no = $this->nomor_jurnal();
        foreach ($lines as $l) {
            $nm = isset($nama[$l['coa']]) ? $nama[$l['coa']] : '';
            $this->must($this->ci->db->insert('tr_jurnal', $unit + array('no_jurnal' => $no, 'tgl_jurnal' => $tanggal, 'coa' => $l['coa'], 'nm_coa' => $nm,
                'debit' => $l['debit'], 'kredit' => $l['kredit'], 'keterangan' => trim(($nm ?: $l['coa']) . ' - ' . $po['no_surat'] . ' - ' . explode('#', $no_transaksi)[0]),
                'no_transaksi' => $no_transaksi, 'jenis_transaksi' => $jenis, 'created_by' => $user, 'created_date' => date('Y-m-d H:i:s'))));
        }
    }
}
