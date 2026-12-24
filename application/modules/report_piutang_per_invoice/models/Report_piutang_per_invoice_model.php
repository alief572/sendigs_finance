<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 2) . '/pembatalan_invoice/libraries/Pembatalan_invoice_rules.php';

/**
 * Report Piutang Per Invoice Model
 *
 * Model untuk mengambil data piutang per invoice dari multiple database.
 * Menggunakan cross-database query antara db_sendigs_ss (DBERP),
 * db_consultant_new (DBCNL), dan finance (default).
 */
class Report_piutang_per_invoice_model extends BF_Model
{
    /**
     * Mapping company codes ke tab perusahaan.
     * STM: company id 1, 6, 7
     * VUCA: company id 4
     * SUSTAIN: company id 3
     */
    const COMPANY_TAB_MAP = [
        'ALL'     => [1, 3, 4, 6, 7],
        'STM'     => [1, 6, 7],
        'VUCA'    => [4],
        'SUSTAIN' => [3],
    ];

    /**
     * Mengambil data report piutang per invoice berdasarkan company codes dan filter tanggal.
     *
     * Query melakukan JOIN antar 3 database:
     * - db_sendigs_ss (DBERP): kons_tr_plan_tagih_header, kons_tr_plan_tagih_detail
     * - db_consultant_new (DBCNL): kons_tr_spk_penawaran, kons_tr_penawaran, kons_tr_company
     * - finance (default): tr_invoicing, tr_penerimaan_piutang_detail
     *
     * @param array  $company_codes Array of company IDs to filter (e.g. [1, 6, 7] for STM)
     * @param string $filter_date   Date in Y-m-d format to filter invoices and payments
     * @return array Raw query results
     */
    public function get_report_data($company_codes, $filter_date)
    {
        // Sanitize company_codes to ensure they are integers
        $company_codes = array_map('intval', $company_codes);

        // Build placeholders for IN clause
        $placeholders = implode(',', array_fill(0, count($company_codes), '?'));

        $invoiceValue = 'inv.total_nominal';
        $newPayment = '';
        if ($this->db->field_exists('consulting_version','tr_invoicing') && $this->db->field_exists('consulting_reduction','tr_penerimaan_piutang_detail')) {
            $invoiceValue = 'CASE WHEN inv.consulting_version=3 THEN inv.total_akhir_jurnal ELSE inv.total_nominal END';
            $newPayment = 'WHEN inv.consulting_version=3 THEN CASE WHEN pph.no_surat IS NOT NULL THEN ppd.consulting_reduction ELSE NULL END';
        }
        $sql = "SELECT
                    pth.nm_customer,
                    pth.id_spk_penawaran,
                    spk.nilai_kontrak AS nominal_project,
                    ptd.id AS id_detail_plan_tagih,
                    ptd.urutan AS top_number,
                    ptd.nominal_payment AS rincian_top,
                    inv.id AS id_invoice,
                    inv.tanggal_invoice,
                    inv.no_invoice,
                    {$invoiceValue} AS nilai_invoice,
                    ppd.id AS id_payment,
                    DATE(pph.created_date) AS tanggal_bayar,
                    CASE 
                        {$newPayment}
                        WHEN (SELECT COUNT(*) FROM tr_penerimaan_piutang_detail sub WHERE sub.id_inv = inv.id) > 1 
                        THEN ppd.penerimaan 
                        ELSE ppd.dpp 
                    END AS nilai_bayar,
                    comp.id AS company_code
                FROM " . DBERP . ".kons_tr_plan_tagih_header pth
                JOIN " . DBERP . ".kons_tr_plan_tagih_detail ptd
                    ON ptd.id_header = pth.id
                JOIN " . DBCNL . ".kons_tr_spk_penawaran spk
                    ON spk.id_spk_penawaran = pth.id_spk_penawaran
                JOIN " . DBCNL . ".kons_tr_penawaran pen
                    ON pen.id_quotation = spk.id_penawaran
                JOIN " . DBCNL . ".kons_tr_company comp
                    ON comp.id = pen.company
                LEFT JOIN tr_invoicing inv
                    ON inv.id_detail_plan_tagih = ptd.id
                    AND inv.tanggal_invoice <= ?
" . ($this->db->table_exists('tr_pembatalan_invoice')
                    ? " AND NOT EXISTS (SELECT 1 FROM tr_pembatalan_invoice pb WHERE pb.id_invoice = inv.id AND pb.status = 'APPROVED' AND pb.tgl_jurnal_retur <= " . $this->db->escape($filter_date) . ")" : '') . "
                LEFT JOIN tr_penerimaan_piutang_detail ppd
                    ON ppd.id_inv = inv.id
                LEFT JOIN tr_penerimaan_piutang pph
                    ON pph.no_surat = ppd.id_header
                    AND DATE(pph.created_date) <= ?
                WHERE spk.input_date <= ?
                AND comp.id IN ({$placeholders})
                ORDER BY pth.nm_customer ASC, pth.id_spk_penawaran ASC,
                         ptd.urutan ASC, inv.tanggal_invoice ASC, pph.created_date ASC";

        // Build bindings array: filter_date (for inv), filter_date (for ppd), filter_date (for spk.input_date), then company_codes
        $bindings = array_merge(
            [$filter_date, $filter_date, $filter_date],
            $company_codes
        );

        $rows = $this->db->query($sql, $bindings)->result_array();

        // Invoice yang piutangnya sudah dihapus per tanggal filter: bukan piutang lagi (Penghapusan Piutang).
        require_once dirname(__DIR__, 2) . '/penghapusan_piutang/libraries/Penghapusan_piutang_rules.php';
        $dihapus = Penghapusan_piutang_rules::invoice_terikat($this->db, ['APPROVED'], $filter_date);
        foreach ($rows as &$row) {
            $row['dihapus'] = $dihapus[(string) $row['id_invoice']] ?? null;
        }
        unset($row);

        return $rows;
    }
}
