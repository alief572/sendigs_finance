<?php
defined('BASEPATH') or exit('No direct script access allowed');
require_once dirname(__DIR__, 2).'/monitoring_piutang/libraries/Piutang_aging.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';

class Report_actual_plan_tagih extends Admin_Controller
{
    use Document_activity_hook;

    protected $viewPermission     = 'Report_Jurnal_Penerimaan.View';
    protected $addPermission      = 'Report_Jurnal_Penerimaan.Add';
    protected $managePermission = 'Report_Jurnal_Penerimaan.Manage';
    protected $deletePermission = 'Report_Jurnal_Penerimaan.Delete';

    protected $consultant;
    protected $hris;

    public function __construct()
    {
        parent::__construct();
        $this->load->library(array('upload', 'Image_lib'));
        $this->load->model(array(
            'Report_actual_plan_tagih/Report_actual_plan_tagih_model',
        ));
        $this->template->title('Jurnal');
        $this->template->page_icon('fa fa-building-o');

        date_default_timezone_set('Asia/Bangkok');

        $this->consultant = $this->load->database('consultant', true);
        $this->hris = $this->load->database('hris', true);

        $this->_sync_view_schema();
    }

    private function _sync_view_schema()
    {
        $dberp = defined('DBERP') ? DBERP : $this->db->database;
        $dbcnl = defined('DBCNL') ? DBCNL : 'db_consultant_new';

        $sql = "CREATE OR REPLACE VIEW `view_rekap_actual_plan_tagih_dev` AS
        SELECT
            `a`.`id_spk_penawaran` AS `id_spk_penawaran`,
            `a`.`id_customer` AS `id_customer`,
            `a`.`nm_customer` AS `nm_customer`,
            `a`.`nm_konsultan_1` AS `nm_konsultan_1`,
            `a`.`nm_konsultan_2` AS `nm_konsultan_2`,
            `a`.`nm_sales` AS `nm_sales`,
            `a`.`nilai_kontrak` AS `nilai_kontrak`,
            `c`.`id` AS `id_company`,
            `c`.`nm_company` AS `nm_company`,
            `d`.`nm_paket` AS `nm_paket`,
            `a`.`sts_spk` AS `sts_spk`,
            `a`.`input_date` AS `input_date`,
            `b`.`company` AS `id_company_ref`,
            COALESCE(`inv`.`total_invoice`, 0) AS `nominal_invoice`,
            COALESCE(`uninv`.`total_uninvoice`, 0) AS `nominal_uninvoice`,
            COALESCE(`mct`.`total_macet`, 0) AS `macet`,
            `mt`.`thn` AS `tahun_data`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 1 THEN `mt`.`nominal` END), 0) AS `jan`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 2 THEN `mt`.`nominal` END), 0) AS `feb`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 3 THEN `mt`.`nominal` END), 0) AS `mar`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 4 THEN `mt`.`nominal` END), 0) AS `apr`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 5 THEN `mt`.`nominal` END), 0) AS `may`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 6 THEN `mt`.`nominal` END), 0) AS `jun`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 7 THEN `mt`.`nominal` END), 0) AS `jul`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 8 THEN `mt`.`nominal` END), 0) AS `aug`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 9 THEN `mt`.`nominal` END), 0) AS `sep`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 10 THEN `mt`.`nominal` END), 0) AS `oct`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 11 THEN `mt`.`nominal` END), 0) AS `nov`,
            COALESCE(SUM(CASE WHEN `mt`.`bln` = 12 THEN `mt`.`nominal` END), 0) AS `dec`
        FROM `{$dbcnl}`.`kons_tr_spk_penawaran` `a`
        JOIN `{$dberp}`.`kons_tr_plan_tagih_header` `pth`
            ON `pth`.`id_spk_penawaran` = `a`.`id_spk_penawaran`
        LEFT JOIN `{$dbcnl}`.`kons_tr_penawaran` `b`
            ON `b`.`id_quotation` = `a`.`id_penawaran`
        LEFT JOIN `{$dbcnl}`.`kons_tr_company` `c`
            ON `c`.`id` = `b`.`company`
        LEFT JOIN `{$dbcnl}`.`kons_master_konsultasi_header` `d`
            ON `d`.`id_konsultasi_h` = `a`.`id_project`
        LEFT JOIN (
            SELECT
                `kons_tr_plan_tagih_detail`.`id_spk_penawaran` AS `id_spk_penawaran`,
                SUM(`kons_tr_plan_tagih_detail`.`nominal_payment`) AS `total_invoice`
            FROM `{$dberp}`.`kons_tr_plan_tagih_detail`
            WHERE `kons_tr_plan_tagih_detail`.`sts_invoice` = '1'
            GROUP BY `kons_tr_plan_tagih_detail`.`id_spk_penawaran`
        ) `inv` ON `inv`.`id_spk_penawaran` = `a`.`id_spk_penawaran`
        LEFT JOIN (
            SELECT
                `kons_tr_plan_tagih_detail`.`id_spk_penawaran` AS `id_spk_penawaran`,
                SUM(`kons_tr_plan_tagih_detail`.`nominal_payment`) AS `total_uninvoice`
            FROM `{$dberp}`.`kons_tr_plan_tagih_detail`
            WHERE `kons_tr_plan_tagih_detail`.`sts_invoice` <> '1'
              AND `kons_tr_plan_tagih_detail`.`status_terakhir` <> '3'
            GROUP BY `kons_tr_plan_tagih_detail`.`id_spk_penawaran`
        ) `uninv` ON `uninv`.`id_spk_penawaran` = `a`.`id_spk_penawaran`
        LEFT JOIN (
            SELECT
                `kons_tr_plan_tagih_detail`.`id_spk_penawaran` AS `id_spk_penawaran`,
                SUM(`kons_tr_plan_tagih_detail`.`nominal_payment`) AS `total_macet`
            FROM `{$dberp}`.`kons_tr_plan_tagih_detail`
            WHERE `kons_tr_plan_tagih_detail`.`status_terakhir` = '3'
              AND `kons_tr_plan_tagih_detail`.`sts_invoice` <> '1'
            GROUP BY `kons_tr_plan_tagih_detail`.`id_spk_penawaran`
        ) `mct` ON `mct`.`id_spk_penawaran` = `a`.`id_spk_penawaran`
        JOIN (
            SELECT
                `tmp`.`id_spk_penawaran` AS `id_spk_penawaran`,
                YEAR(`tmp`.`tanggal_actual_plan_tagih`) AS `thn`,
                MONTH(`tmp`.`tanggal_actual_plan_tagih`) AS `bln`,
                SUM(`tmp`.`nominal`) AS `nominal`
            FROM (
                SELECT
                    `act`.`id_spk_penawaran` AS `id_spk_penawaran`,
                    `act`.`tanggal_actual_plan_tagih` AS `tanggal_actual_plan_tagih`,
                    `det`.`nominal_payment` AS `nominal`,
                    ROW_NUMBER() OVER (PARTITION BY `act`.`id_detail_plan_tagih` ORDER BY `act`.`created_date` DESC) AS `rn`,
                    `act`.`tagih_mundur` AS `tagih_mundur`
                FROM `{$dberp}`.`kons_tr_actual_plan_tagih` `act`
                JOIN `{$dberp}`.`kons_tr_plan_tagih_detail` `det`
                    ON `act`.`id_detail_plan_tagih` = `det`.`id`
            ) `tmp`
            WHERE `tmp`.`rn` = 1
              AND `tmp`.`tagih_mundur` IN ('1', '2')
            GROUP BY `tmp`.`id_spk_penawaran`, `thn`, `bln`

            UNION ALL

            SELECT
                `p`.`id_spk_penawaran` AS `id_spk_penawaran`,
                YEAR(`p`.`tgl_plan_tagih`) AS `thn`,
                MONTH(`p`.`tgl_plan_tagih`) AS `bln`,
                SUM(`p`.`nominal_payment`) AS `nominal`
            FROM `{$dberp}`.`kons_tr_plan_tagih_detail` `p`
            WHERE EXISTS(
                SELECT 1
                FROM `{$dberp}`.`kons_tr_actual_plan_tagih` `act`
                WHERE `act`.`id_detail_plan_tagih` = `p`.`id`
                  AND `act`.`tagih_mundur` IN ('1', '2', '3')
            ) IS FALSE
            GROUP BY `p`.`id_spk_penawaran`, `thn`, `bln`
        ) `mt` ON `mt`.`id_spk_penawaran` = `a`.`id_spk_penawaran`
        GROUP BY `a`.`id_spk_penawaran`, `tahun_data`";

        try {
            $this->db->query($sql);
        } catch (Exception $e) {
        }
    }


    public function index()
    {
        $this->audited('index', 'Membuka Report Actual Plan Tagih', 'runIndex');
    }

    private function runIndex()
    {
        $list_customer = $this->Report_actual_plan_tagih_model->list_customer();
        $list_company = $this->Report_actual_plan_tagih_model->list_company();
        // $list_report  = $this->Report_actual_plan_tagih_model->get_report_actual_plan_tagih();

        $data = [
            'list_customer' => $list_customer,
            'list_company' => $list_company
        ];

        $this->template->title('Report Actual Plan Tagih');
        $this->template->set($data);
        $this->template->render('index');
    }

    public function download_excel()
    {
        $this->audited('download_excel', 'Mengunduh Report Actual Plan Tagih', 'runDownloadExcel', array(), false);
    }

    private function runDownloadExcel()
    {
        $get = $this->input->get();
        foreach (array('client', 'company', 'tahun') as $key) $this->auditFilter($key, $get[$key] ?? null);

        $data = $this->Report_actual_plan_tagih_model->list_report_filterable($get['client'], $get['company'], $get['tahun']);
        $tahun = $get['tahun'];

        $nm_client = '';
        if (!empty($get['client'])) {
            $get_client = $this->db->get_where('view_rekap_actual_plan_tagih_dev', ['id_customer' => $get['client']])->row();
            $nm_client = (!empty($get_client->nm_customer)) ? $get_client->nm_customer : '';
        }

        $nm_company = '';
        $company_list = Piutang_aging::company_list($get['company'] ?? '');
        if ($company_list) {
            // Satu atau banyak company: grup ditampilkan namanya, id angka dicari namanya di view rekap.
            $names = [];
            foreach ($company_list as $item) {
                if (Piutang_aging::jurnal_group($item)) {
                    $names[] = Piutang_aging::jurnal_group($item);
                    continue;
                }
                $get_company = $this->db->get_where('view_rekap_actual_plan_tagih_dev', ['id_company' => $item])->row();
                if (!empty($get_company->nm_company)) {
                    $names[] = $get_company->nm_company;
                }
            }
            $nm_company = implode(', ', array_unique($names));
        }

        // Load PHPExcel
        set_time_limit(0);
        ini_set('memory_limit', '1024M');
        $this->load->library('PHPExcel');

        $objPHPExcel = new PHPExcel();
        $sheet = $objPHPExcel->getActiveSheet();
        $sheet->setTitle('Report APT');

        // Mapping bulan
        $list_bulan_map = [
            1 => 'jan',
            2 => 'feb',
            3 => 'mar',
            4 => 'apr',
            5 => 'may',
            6 => 'jun',
            7 => 'jul',
            8 => 'aug',
            9 => 'sep',
            10 => 'oct',
            11 => 'nov',
            12 => 'dec'
        ];

        // Title
        $row = 1;
        $sheet->setCellValue('A' . $row, 'Report Actual Plan Tagih (' . $tahun . ')');
        $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(14);
        $row++;

        if (!empty($nm_client)) {
            $sheet->setCellValue('A' . $row, 'Client : ' . $nm_client);
            $sheet->getStyle('A' . $row)->getFont()->setBold(true);
            $row++;
        }
        if (!empty($nm_company)) {
            $sheet->setCellValue('A' . $row, 'Company : ' . $nm_company);
            $sheet->getStyle('A' . $row)->getFont()->setBold(true);
            $row++;
        }
        $row++;

        // Header row
        $headerRow = $row;
        $headers = ['No.', 'Company', 'No. SPK', 'Customer', 'Consultant', 'Sales', 'Project', 'Nominal SPK', 'Nominal Invoice', 'Nominal Un-Invoiced', 'Macet'];
        foreach ($list_bulan_map as $num => $key) {
            $headers[] = date('M', strtotime($tahun . '-' . sprintf('%02d', $num) . '-01'));
        }

        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col . $row, $header);
            $sheet->getColumnDimension($col)->setAutoSize(true);
            $col++;
        }

        // Style header
        $lastCol = chr(ord('A') + count($headers) - 1);
        // Karena kolom lebih dari Z, hitung pakai angka
        $lastColIndex = count($headers) - 1;
        $lastColLetter = PHPExcel_Cell::stringFromColumnIndex($lastColIndex);

        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => ['rgb' => '3C8DBC']],
            'alignment' => ['horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER],
            'borders' => ['allborders' => ['style' => PHPExcel_Style_Border::BORDER_THIN]],
        ];
        $sheet->getStyle('A' . $headerRow . ':' . $lastColLetter . $headerRow)->applyFromArray($headerStyle);

        $row++;

        // Data rows
        $no = 0;
        $ttl_nominal_spk = 0;
        $ttl_invoice     = 0;
        $ttl_uninvoice   = 0;
        $ttl_macet       = 0;
        $total_per_bulan = array_fill(1, 12, 0);

        foreach ($data as $item) {
            $no++;
            $current_invoice   = $item->nominal_invoice ?? 0;
            $current_uninvoice = $item->nominal_uninvoice ?? 0;
            $current_macet     = $item->macet ?? 0;
            $is_same_year      = ($item->tahun_data == $tahun);

            // Consultant
            $arr_konsultan = [];
            if (!empty($item->nm_konsultan_1)) $arr_konsultan[] = $item->nm_konsultan_1;
            if (!empty($item->nm_konsultan_2)) $arr_konsultan[] = $item->nm_konsultan_2;
            $nm_consultant = implode(', ', $arr_konsultan);

            $colIdx = 0;
            $sheet->setCellValue([$colIdx++ + 1, $row], $no);
            $sheet->setCellValue([$colIdx++ + 1, $row], $item->nm_company);
            $sheet->setCellValue([$colIdx++ + 1, $row], $item->id_spk_penawaran);
            $sheet->setCellValue([$colIdx++ + 1, $row], $item->nm_customer);
            $sheet->setCellValue([$colIdx++ + 1, $row], $nm_consultant);
            $sheet->setCellValue([$colIdx++ + 1, $row], $item->nm_sales ?? '');
            $sheet->setCellValue([$colIdx++ + 1, $row], $item->nm_paket);
            $sheet->setCellValue([$colIdx++ + 1, $row], $item->nilai_kontrak);
            $sheet->setCellValue([$colIdx++ + 1, $row], $current_invoice);
            $sheet->setCellValue([$colIdx++ + 1, $row], $current_uninvoice);
            $sheet->setCellValue([$colIdx++ + 1, $row], $current_macet);

            // Bulan
            foreach ($list_bulan_map as $num => $key) {
                $val_bulan = ($is_same_year) ? ($item->$key ?? 0) : 0;
                $sheet->setCellValue([$colIdx++ + 1, $row], $val_bulan);
                $total_per_bulan[$num] += $val_bulan;
            }

            $row++;

            $ttl_nominal_spk += $item->nilai_kontrak;
            $ttl_invoice     += $current_invoice;
            $ttl_uninvoice   += $current_uninvoice;
            $ttl_macet       += $current_macet;
        }

        // Grand Total row
        $colIdx = 0;
        $sheet->setCellValue([$colIdx + 1, $row], 'Grand Total');
        $sheet->mergeCells([1, $row, 7, $row]);
        $colIdx = 7;
        $sheet->setCellValue([$colIdx++ + 1, $row], $ttl_nominal_spk);
        $sheet->setCellValue([$colIdx++ + 1, $row], $ttl_invoice);
        $sheet->setCellValue([$colIdx++ + 1, $row], $ttl_uninvoice);
        $sheet->setCellValue([$colIdx++ + 1, $row], $ttl_macet);

        foreach ($total_per_bulan as $total_bln) {
            $sheet->setCellValue([$colIdx++ + 1, $row], $total_bln);
        }

        // Style grand total
        $totalStyle = [
            'font' => ['bold' => true],
            'fill' => ['type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => ['rgb' => 'F2F2F2']],
            'borders' => ['allborders' => ['style' => PHPExcel_Style_Border::BORDER_THIN]],
        ];
        $sheet->getStyle('A' . $row . ':' . $lastColLetter . $row)->applyFromArray($totalStyle);

        // Output
        $filename = 'Report Actual Plan Tagih (' . $tahun . ') - ' . $nm_client . ' - ' . $nm_company . '.xls';

        $this->completeAudit('Mengunduh Report Actual Plan Tagih', 1, array('outcome' => 'success'));

        // Bersihkan output buffer jika ada
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
        exit;
    }

    public function get_data_report_apt()
    {
        $this->audited('get_data_report_apt', 'Melihat data Report Actual Plan Tagih', 'runGetDataReportApt');
    }

    private function runGetDataReportApt()
    {
        $get = $this->input->get();
        foreach (array('client', 'company', 'tahun') as $key) $this->auditFilter($key, $get[$key] ?? null);

        $draw     = intval($get['draw'] ?? 1);
        $length   = intval($get['length'] ?? 10);
        $start    = intval($get['start'] ?? 0);
        $search   = $get['search']['value'] ?? '';
        $tahun    = !empty($get['tahun']) ? $get['tahun'] : date('Y');
        $client   = $get['client'] ?? '';
        $company  = $get['company'] ?? '';

        // 1. Total records (without search keyword)
        $this->db->select('a.id_spk_penawaran');
        $this->db->from('view_rekap_actual_plan_tagih_dev a');
        $this->db->group_start();
        $this->db->where('a.tahun_data', $tahun);
        $this->db->or_where('a.macet >', 0);
        $this->db->group_end();
        $this->db->where('a.tahun_data >=', 2000);
        if (!empty($client))  $this->db->where('a.id_customer', $client);
        if (!empty($company)) {
            Piutang_aging::apply_company_filter($this->db, 'a.id_company', $company, null, 'exact');
        } else {
            $this->db->where_in('a.id_company', [1, 3, 4, 6, 7]);
        }
        $this->db->group_by('a.id_spk_penawaran');
        $count_all = $this->db->get()->num_rows();

        // 2. Summary query (with all active filters & search) for Grand Totals across entire dataset
        $this->db->select("
            a.id_spk_penawaran,
            a.nilai_kontrak,
            a.nominal_invoice,
            a.nominal_uninvoice,
            a.macet,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`jan` ELSE 0 END) AS `jan`,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`feb` ELSE 0 END) AS `feb`,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`mar` ELSE 0 END) AS `mar`,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`apr` ELSE 0 END) AS `apr`,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`may` ELSE 0 END) AS `may`,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`jun` ELSE 0 END) AS `jun`,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`jul` ELSE 0 END) AS `jul`,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`aug` ELSE 0 END) AS `aug`,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`sep` ELSE 0 END) AS `sep`,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`oct` ELSE 0 END) AS `oct`,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`nov` ELSE 0 END) AS `nov`,
            SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`dec` ELSE 0 END) AS `dec`
        ", FALSE);
        $this->db->from('view_rekap_actual_plan_tagih_dev a');
        $this->db->group_start();
        $this->db->where('a.tahun_data', $tahun);
        $this->db->or_where('a.macet >', 0);
        $this->db->group_end();
        $this->db->where('a.tahun_data >=', 2000);

        if (!empty($client))  $this->db->where('a.id_customer', $client);
        if (!empty($company)) {
            Piutang_aging::apply_company_filter($this->db, 'a.id_company', $company, null, 'exact');
        } else {
            $this->db->where_in('a.id_company', [1, 3, 4, 6, 7]);
        }

        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.nm_company', $search, 'both');
            $this->db->or_like('a.id_spk_penawaran', $search, 'both');
            $this->db->or_like('a.nm_customer', $search, 'both');
            $this->db->or_like('a.nm_paket', $search, 'both');
            $this->db->group_end();
        }
        $this->db->group_by('a.id_spk_penawaran');
        $subquery_sql = $this->db->get_compiled_select();

        $summary_sql = "
            SELECT 
                COUNT(*) AS total_count,
                COALESCE(SUM(sub.nilai_kontrak), 0) AS total_nominal_spk,
                COALESCE(SUM(sub.nominal_invoice), 0) AS total_invoice,
                COALESCE(SUM(sub.nominal_uninvoice), 0) AS total_uninvoice,
                COALESCE(SUM(sub.macet), 0) AS total_macet,
                COALESCE(SUM(sub.jan), 0) AS total_jan,
                COALESCE(SUM(sub.feb), 0) AS total_feb,
                COALESCE(SUM(sub.mar), 0) AS total_mar,
                COALESCE(SUM(sub.apr), 0) AS total_apr,
                COALESCE(SUM(sub.may), 0) AS total_may,
                COALESCE(SUM(sub.jun), 0) AS total_jun,
                COALESCE(SUM(sub.jul), 0) AS total_jul,
                COALESCE(SUM(sub.aug), 0) AS total_aug,
                COALESCE(SUM(sub.sep), 0) AS total_sep,
                COALESCE(SUM(sub.oct), 0) AS total_oct,
                COALESCE(SUM(sub.nov), 0) AS total_nov,
                COALESCE(SUM(sub.dec), 0) AS total_dec
            FROM ({$subquery_sql}) AS sub
        ";
        $summary = $this->db->query($summary_sql)->row();
        $count_filter = !empty($summary->total_count) ? intval($summary->total_count) : 0;

        // 3. Paginated Data
        $list_bulan_select = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

        $this->db->select("a.id_spk_penawaran, a.id_customer, a.nm_customer, a.nm_konsultan_1, a.nm_konsultan_2, a.nm_sales, a.nilai_kontrak, a.id_company, a.nm_company, a.nm_paket, a.sts_spk, a.input_date, a.id_company_ref, a.nominal_invoice, a.nominal_uninvoice, a.macet, MAX(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.tahun_data ELSE a.tahun_data END) AS tahun_data", FALSE);

        foreach ($list_bulan_select as $bln) {
            $this->db->select("SUM(CASE WHEN a.tahun_data = " . $this->db->escape($tahun) . " THEN a.`$bln` ELSE 0 END) AS `$bln`", FALSE);
        }

        $this->db->from('view_rekap_actual_plan_tagih_dev a');

        $this->db->group_start();
        $this->db->where('a.tahun_data', $tahun);
        $this->db->or_where('a.macet >', 0);
        $this->db->group_end();

        $this->db->where('a.tahun_data >=', 2000);

        if (!empty($client))  $this->db->where('a.id_customer', $client);
        if (!empty($company)) {
            Piutang_aging::apply_company_filter($this->db, 'a.id_company', $company, null, 'exact');
        } else {
            $this->db->where_in('a.id_company', [1, 3, 4, 6, 7]);
        }

        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.nm_company', $search, 'both');
            $this->db->or_like('a.id_spk_penawaran', $search, 'both');
            $this->db->or_like('a.nm_customer', $search, 'both');
            $this->db->or_like('a.nm_paket', $search, 'both');
            $this->db->group_end();
        }
        $this->db->group_by('a.id_spk_penawaran');
        $this->db->order_by('a.id_spk_penawaran', 'DESC');
        if ($length > 0) {
            $this->db->limit($length, $start);
        }
        $get_data = $this->db->get()->result();

        // 4. Processing Data for Page
        $no = $start;
        $hasil = [];

        foreach ($get_data as $item) {
            $total_invoice   = $item->nominal_invoice ?? 0;
            $total_uninvoice = $item->nominal_uninvoice ?? 0;
            $total_macet     = $item->macet ?? 0;
            $is_same_year    = ($item->tahun_data == $tahun);

            $arr_nm_konsultan = [];
            if (!empty($item->nm_konsultan_1)) {
                $arr_nm_konsultan[] = $item->nm_konsultan_1;
            }
            if (!empty($item->nm_konsultan_2)) {
                $arr_nm_konsultan[] = $item->nm_konsultan_2;
            }

            $nm_consultant = implode(', ', $arr_nm_konsultan);
            $nm_sales = $item->nm_sales ?? '';

            $row = [
                'no'                => ++$no,
                'company'           => $item->nm_company ?? '',
                'customer'          => $item->nm_customer ?? '',
                'no_spk'            => $item->id_spk_penawaran ?? '',
                'consultant'        => $nm_consultant,
                'sales'             => $nm_sales,
                'project'           => $item->nm_paket ?? '',
                'nominal_spk'       => number_format($item->nilai_kontrak, 0, ',', '.'),
                'nominal_invoice'   => number_format($total_invoice, 0, ',', '.'),
                'nominal_uninvoice' => number_format($total_uninvoice, 0, ',', '.'),
                'macet'             => number_format($total_macet, 0, ',', '.')
            ];

            foreach ($list_bulan_select as $bln) {
                $val = ($is_same_year) ? ($item->$bln ?? 0) : 0;
                $row[$bln] = number_format($val, 0, ',', '.');
            }

            $hasil[] = $row;
        }

        // 5. Final Response with full dataset summary
        $response = [
            'draw'              => $draw,
            'recordsTotal'      => $count_all,
            'recordsFiltered'   => $count_filter,
            'data'              => $hasil,
            'total_nominal_spk' => $summary->total_nominal_spk ?? 0,
            'total_invoice'     => $summary->total_invoice ?? 0,
            'total_uninvoice'   => $summary->total_uninvoice ?? 0,
            'total_macet'       => $summary->total_macet ?? 0,
            'total_jan'         => $summary->total_jan ?? 0,
            'total_feb'         => $summary->total_feb ?? 0,
            'total_mar'         => $summary->total_mar ?? 0,
            'total_apr'         => $summary->total_apr ?? 0,
            'total_may'         => $summary->total_may ?? 0,
            'total_jun'         => $summary->total_jun ?? 0,
            'total_jul'         => $summary->total_jul ?? 0,
            'total_aug'         => $summary->total_aug ?? 0,
            'total_sep'         => $summary->total_sep ?? 0,
            'total_oct'         => $summary->total_oct ?? 0,
            'total_nov'         => $summary->total_nov ?? 0,
            'total_dec'         => $summary->total_dec ?? 0
        ];

        echo json_encode($response);
    }

    /** Versi lama, tidak dipanggil view mana pun: dimatikan. */
    public function get_data_report_apt_backup()
    {
        $this->auditBegin('get_data_report_apt_backup');
        $this->completeAudit('Percobaan membuka data laporan lama ditolak', 0, array('reason' => 'retired', 'outcome' => 'denied'));
        show_404();
    }

    public function get_data_report_macet()
    {
        $this->audited('get_data_report_macet', 'Melihat data tagihan macet', 'runGetDataReportMacet');
    }

    private function runGetDataReportMacet()
    {
        $get = $this->input->get();
        foreach (array('client', 'company') as $key) $this->auditFilter($key, $get[$key] ?? null);

        $draw    = intval($get['draw'] ?? 1);
        $length  = intval($get['length'] ?? 10);
        $start   = intval($get['start'] ?? 0);
        $search  = $get['search']['value'] ?? '';
        $client  = $get['client'] ?? '';
        $company = $get['company'] ?? '';

        $dbcnl = defined('DBCNL') ? DBCNL : 'db_consultant_new';

        // 1. Total records (without search keyword)
        $this->db->select('p.id_spk_penawaran');
        $this->db->from('kons_tr_plan_tagih_detail p');
        $this->db->join("{$dbcnl}.kons_tr_spk_penawaran a", 'a.id_spk_penawaran = p.id_spk_penawaran', 'left');
        $this->db->join("{$dbcnl}.kons_tr_penawaran b", 'b.id_quotation = a.id_penawaran', 'left');
        $this->db->where('p.status_terakhir', '3');
        $this->db->where('p.sts_invoice <>', '1');

        if (!empty($client)) {
            $this->db->where('a.id_customer', $client);
        }
        Piutang_aging::apply_company_filter($this->db, 'b.company', $company, null, 'exact');
        $this->db->group_by('p.id_spk_penawaran');
        $count_all = $this->db->get()->num_rows();

        // 2. Summary query (with active search and filters) for KPI cards & Grand Totals
        $this->db->select("
            p.id_spk_penawaran,
            COALESCE(a.nilai_kontrak, 0) AS nilai_kontrak,
            COALESCE(inv.total_invoice, 0) AS total_invoice,
            SUM(p.nominal_payment) AS nominal_macet
        ", FALSE);
        $this->db->from('kons_tr_plan_tagih_detail p');
        $this->db->join("{$dbcnl}.kons_tr_spk_penawaran a", 'a.id_spk_penawaran = p.id_spk_penawaran', 'left');
        $this->db->join("{$dbcnl}.kons_tr_penawaran b", 'b.id_quotation = a.id_penawaran', 'left');
        $this->db->join("{$dbcnl}.kons_tr_company c", 'c.id = b.company', 'left');
        $this->db->join("{$dbcnl}.kons_master_konsultasi_header d", 'd.id_konsultasi_h = a.id_project', 'left');
        $this->db->join("(
            SELECT id_spk_penawaran, SUM(nominal_payment) AS total_invoice
            FROM kons_tr_plan_tagih_detail
            WHERE sts_invoice = '1'
            GROUP BY id_spk_penawaran
        ) inv", 'inv.id_spk_penawaran = p.id_spk_penawaran', 'left');

        $this->db->where('p.status_terakhir', '3');
        $this->db->where('p.sts_invoice <>', '1');

        if (!empty($client)) {
            $this->db->where('a.id_customer', $client);
        }
        Piutang_aging::apply_company_filter($this->db, 'b.company', $company, null, 'exact');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('p.id_spk_penawaran', $search, 'both');
            $this->db->or_like('a.nm_customer', $search, 'both');
            $this->db->or_like('c.nm_company', $search, 'both');
            $this->db->or_like('d.nm_paket', $search, 'both');
            $this->db->or_like('a.nm_sales', $search, 'both');
            $this->db->or_like('a.nm_konsultan_1', $search, 'both');
            $this->db->or_like('a.nm_konsultan_2', $search, 'both');
            $this->db->group_end();
        }
        $this->db->group_by('p.id_spk_penawaran');
        $subquery_sql = $this->db->get_compiled_select();

        $summary_sql = "
            SELECT 
                COUNT(*) AS total_count,
                COALESCE(SUM(sub.nilai_kontrak), 0) AS total_nilai_spk,
                COALESCE(SUM(sub.total_invoice), 0) AS total_invoice,
                COALESCE(SUM(sub.nominal_macet), 0) AS grand_total_macet
            FROM ({$subquery_sql}) AS sub
        ";
        $summary = $this->db->query($summary_sql)->row();
        $count_filter = !empty($summary->total_count) ? intval($summary->total_count) : 0;

        // 3. Paginated Data
        $this->db->select("
            p.id_spk_penawaran,
            COALESCE(c.nm_company, '-') AS nm_company,
            COALESCE(a.nm_customer, '-') AS nm_customer,
            COALESCE(a.nm_konsultan_1, '') AS nm_konsultan_1,
            COALESCE(a.nm_konsultan_2, '') AS nm_konsultan_2,
            COALESCE(a.nm_sales, '') AS nm_sales,
            COALESCE(d.nm_paket, '-') AS nm_paket,
            COALESCE(a.nilai_kontrak, 0) AS nilai_kontrak,
            COALESCE(inv.total_invoice, 0) AS total_invoice,
            SUM(p.nominal_payment) AS nominal_macet,
            COUNT(p.id) AS jml_termin_macet
        ", FALSE);
        $this->db->from('kons_tr_plan_tagih_detail p');
        $this->db->join("{$dbcnl}.kons_tr_spk_penawaran a", 'a.id_spk_penawaran = p.id_spk_penawaran', 'left');
        $this->db->join("{$dbcnl}.kons_tr_penawaran b", 'b.id_quotation = a.id_penawaran', 'left');
        $this->db->join("{$dbcnl}.kons_tr_company c", 'c.id = b.company', 'left');
        $this->db->join("{$dbcnl}.kons_master_konsultasi_header d", 'd.id_konsultasi_h = a.id_project', 'left');
        $this->db->join("(
            SELECT id_spk_penawaran, SUM(nominal_payment) AS total_invoice
            FROM kons_tr_plan_tagih_detail
            WHERE sts_invoice = '1'
            GROUP BY id_spk_penawaran
        ) inv", 'inv.id_spk_penawaran = p.id_spk_penawaran', 'left');

        $this->db->where('p.status_terakhir', '3');
        $this->db->where('p.sts_invoice <>', '1');

        if (!empty($client)) {
            $this->db->where('a.id_customer', $client);
        }
        Piutang_aging::apply_company_filter($this->db, 'b.company', $company, null, 'exact');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('p.id_spk_penawaran', $search, 'both');
            $this->db->or_like('a.nm_customer', $search, 'both');
            $this->db->or_like('c.nm_company', $search, 'both');
            $this->db->or_like('d.nm_paket', $search, 'both');
            $this->db->or_like('a.nm_sales', $search, 'both');
            $this->db->or_like('a.nm_konsultan_1', $search, 'both');
            $this->db->or_like('a.nm_konsultan_2', $search, 'both');
            $this->db->group_end();
        }
        $this->db->group_by('p.id_spk_penawaran');
        $this->db->order_by('nominal_macet', 'DESC');
        if ($length > 0) {
            $this->db->limit($length, $start);
        }
        $get_data = $this->db->get()->result();

        // 4. Format rows for client
        $no = $start;
        $hasil = [];
        foreach ($get_data as $item) {
            $arr_nm_konsultan = [];
            if (!empty($item->nm_konsultan_1)) {
                $arr_nm_konsultan[] = $item->nm_konsultan_1;
            }
            if (!empty($item->nm_konsultan_2)) {
                $arr_nm_konsultan[] = $item->nm_konsultan_2;
            }
            $nm_consultant = !empty($arr_nm_konsultan) ? implode(', ', $arr_nm_konsultan) : '-';

            $hasil[] = [
                'no'                => ++$no,
                'company'           => $item->nm_company,
                'customer'          => $item->nm_customer,
                'no_spk'            => $item->id_spk_penawaran,
                'consultant'        => $nm_consultant,
                'sales'             => !empty($item->nm_sales) ? $item->nm_sales : '-',
                'project'           => $item->nm_paket,
                'nominal_spk'       => number_format($item->nilai_kontrak, 0, ',', '.'),
                'nominal_invoice'   => number_format($item->total_invoice, 0, ',', '.'),
                'nominal_macet'     => number_format($item->nominal_macet, 0, ',', '.'),
                'jml_termin_macet'  => $item->jml_termin_macet,
                'id_spk_penawaran'  => $item->id_spk_penawaran
            ];
        }

        $response = [
            'draw'            => $draw,
            'recordsTotal'    => $count_all,
            'recordsFiltered' => $count_filter,
            'data'            => $hasil,
            'total_spk_macet' => $count_filter,
            'total_nilai_spk' => $summary->total_nilai_spk ?? 0,
            'total_invoice'   => $summary->total_invoice ?? 0,
            'total_macet'     => $summary->grand_total_macet ?? 0
        ];

        echo json_encode($response);
    }

    public function get_detail_termin_macet()
    {
        $this->audited('get_detail_termin_macet', 'Melihat detail termin macet', 'runGetDetailTerminMacet');
    }

    private function runGetDetailTerminMacet()
    {
        $id_spk_penawaran = $this->input->get('id_spk_penawaran');
        if (empty($id_spk_penawaran)) {
            $this->auditReason = 'missing_id';
            echo json_encode(['status' => 0, 'message' => 'No. SPK tidak boleh kosong!']);
            return;
        }

        $this->auditFilter('id', $id_spk_penawaran);

        $dbcnl = defined('DBCNL') ? DBCNL : 'db_consultant_new';

        $spk = $this->db->select("a.id_spk_penawaran, a.nm_customer, COALESCE(c.nm_company, '-') AS nm_company, COALESCE(d.nm_paket, '-') AS nm_paket, a.nilai_kontrak")
            ->from("{$dbcnl}.kons_tr_spk_penawaran a")
            ->join("{$dbcnl}.kons_tr_penawaran b", 'b.id_quotation = a.id_penawaran', 'left')
            ->join("{$dbcnl}.kons_tr_company c", 'c.id = b.company', 'left')
            ->join("{$dbcnl}.kons_master_konsultasi_header d", 'd.id_konsultasi_h = a.id_project', 'left')
            ->where('a.id_spk_penawaran', $id_spk_penawaran)
            ->get()->row();

        $termin = $this->db->select("
            p.id,
            p.id_spk_penawaran,
            p.urutan,
            p.term_payment,
            p.persen_payment,
            p.nominal_payment,
            p.desc_payment,
            COALESCE(p.tgl_aktual_plan_tagih, p.tgl_plan_tagih) AS tgl_tagih,
            p.status_terakhir
        ")
            ->from('kons_tr_plan_tagih_detail p')
            ->where('p.id_spk_penawaran', $id_spk_penawaran)
            ->where('p.status_terakhir', '3')
            ->where('p.sts_invoice <>', '1')
            ->order_by('p.urutan', 'ASC')
            ->get()->result();

        $rows = [];
        $total_macet_spk = 0;
        foreach ($termin as $t) {
            $total_macet_spk += $t->nominal_payment;
            $rows[] = [
                'urutan'          => $t->urutan,
                'term_payment'    => $t->term_payment ?? ('Termin ' . $t->urutan),
                'persen_payment'  => number_format($t->persen_payment, 2, ',', '.') . '%',
                'nominal_payment' => number_format($t->nominal_payment, 0, ',', '.'),
                'tgl_tagih'       => !empty($t->tgl_tagih) ? date('d-m-Y', strtotime($t->tgl_tagih)) : '-',
                'desc_payment'    => !empty($t->desc_payment) ? $t->desc_payment : '-'
            ];
        }

        echo json_encode([
            'status'          => 1,
            'spk'             => $spk,
            'termin'          => $rows,
            'total_macet_spk' => number_format($total_macet_spk, 0, ',', '.')
        ]);
    }

    public function download_excel_macet()
    {
        $this->audited('download_excel_macet', 'Mengunduh Report Tagihan Macet', 'runDownloadExcelMacet', array(), false);
    }

    private function runDownloadExcelMacet()
    {
        $get = $this->input->get();
        foreach (array('client', 'company') as $key) $this->auditFilter($key, $get[$key] ?? null);
        $client = $get['client'] ?? '';
        $company = $get['company'] ?? '';
        $dbcnl = defined('DBCNL') ? DBCNL : 'db_consultant_new';

        $this->db->select("
            p.id_spk_penawaran,
            COALESCE(c.nm_company, '-') AS nm_company,
            COALESCE(a.nm_customer, '-') AS nm_customer,
            COALESCE(a.nm_konsultan_1, '') AS nm_konsultan_1,
            COALESCE(a.nm_konsultan_2, '') AS nm_konsultan_2,
            COALESCE(a.nm_sales, '') AS nm_sales,
            COALESCE(d.nm_paket, '-') AS nm_paket,
            COALESCE(a.nilai_kontrak, 0) AS nilai_kontrak,
            COALESCE(inv.total_invoice, 0) AS total_invoice,
            SUM(p.nominal_payment) AS nominal_macet,
            COUNT(p.id) AS jml_termin_macet
        ", FALSE);
        $this->db->from('kons_tr_plan_tagih_detail p');
        $this->db->join("{$dbcnl}.kons_tr_spk_penawaran a", 'a.id_spk_penawaran = p.id_spk_penawaran', 'left');
        $this->db->join("{$dbcnl}.kons_tr_penawaran b", 'b.id_quotation = a.id_penawaran', 'left');
        $this->db->join("{$dbcnl}.kons_tr_company c", 'c.id = b.company', 'left');
        $this->db->join("{$dbcnl}.kons_master_konsultasi_header d", 'd.id_konsultasi_h = a.id_project', 'left');
        $this->db->join("(
            SELECT id_spk_penawaran, SUM(nominal_payment) AS total_invoice
            FROM kons_tr_plan_tagih_detail
            WHERE sts_invoice = '1'
            GROUP BY id_spk_penawaran
        ) inv", 'inv.id_spk_penawaran = p.id_spk_penawaran', 'left');

        $this->db->where('p.status_terakhir', '3');
        $this->db->where('p.sts_invoice <>', '1');

        if (!empty($client)) {
            $this->db->where('a.id_customer', $client);
        }
        Piutang_aging::apply_company_filter($this->db, 'b.company', $company, null, 'exact');
        $this->db->group_by('p.id_spk_penawaran');
        $this->db->order_by('nominal_macet', 'DESC');
        $data = $this->db->get()->result();

        set_time_limit(0);
        ini_set('memory_limit', '1024M');
        $this->load->library('PHPExcel');

        $objPHPExcel = new PHPExcel();
        $sheet = $objPHPExcel->getActiveSheet();
        $sheet->setTitle('Laporan Tagihan Macet');

        $row = 1;
        $sheet->setCellValue('A' . $row, 'Laporan Tagihan Macet (All-Time)');
        $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(14);
        $row++;
        $sheet->setCellValue('A' . $row, 'Tanggal Ekspor: ' . date('d-m-Y H:i:s'));
        $row += 2;

        $headers = ['No.', 'Company', 'Customer', 'No. SPK', 'Consultant', 'Sales', 'Project', 'Nilai Kontrak', 'Sudah Terinvoice', 'Nominal Macet', 'Jml Termin Macet'];
        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col . $row, $header);
            $sheet->getColumnDimension($col)->setAutoSize(true);
            $col++;
        }

        $headerRow = $row;
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => ['horizontal' => PHPExcel_Style_Alignment::HORIZONTAL_CENTER, 'vertical' => PHPExcel_Style_Alignment::VERTICAL_CENTER],
            'fill' => [
                'type' => PHPExcel_Style_Fill::FILL_SOLID,
                'startcolor' => ['rgb' => 'C0392B']
            ],
            'borders' => ['allborders' => ['style' => PHPExcel_Style_Border::BORDER_THIN]]
        ];
        $sheet->getStyle('A' . $headerRow . ':K' . $headerRow)->applyFromArray($headerStyle);
        $row++;

        $no = 1;
        $ttl_spk = 0;
        $ttl_inv = 0;
        $ttl_macet = 0;
        foreach ($data as $item) {
            $arr_nm_konsultan = [];
            if (!empty($item->nm_konsultan_1)) $arr_nm_konsultan[] = $item->nm_konsultan_1;
            if (!empty($item->nm_konsultan_2)) $arr_nm_konsultan[] = $item->nm_konsultan_2;
            $nm_consultant = !empty($arr_nm_konsultan) ? implode(', ', $arr_nm_konsultan) : '-';

            $sheet->setCellValue('A' . $row, $no++);
            $sheet->setCellValue('B' . $row, $item->nm_company);
            $sheet->setCellValue('C' . $row, $item->nm_customer);
            $sheet->setCellValue('D' . $row, $item->id_spk_penawaran);
            $sheet->setCellValue('E' . $row, $nm_consultant);
            $sheet->setCellValue('F' . $row, $item->nm_sales ?: '-');
            $sheet->setCellValue('G' . $row, $item->nm_paket);
            $sheet->setCellValue('H' . $row, $item->nilai_kontrak);
            $sheet->setCellValue('I' . $row, $item->total_invoice);
            $sheet->setCellValue('J' . $row, $item->nominal_macet);
            $sheet->setCellValue('K' . $row, $item->jml_termin_macet);

            $sheet->getStyle('H' . $row . ':J' . $row)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('K' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);

            $ttl_spk += $item->nilai_kontrak;
            $ttl_inv += $item->total_invoice;
            $ttl_macet += $item->nominal_macet;
            $row++;
        }

        // Footer / Total
        $sheet->setCellValue('A' . $row, 'Total (' . count($data) . ' SPK)');
        $sheet->mergeCells('A' . $row . ':G' . $row);
        $sheet->setCellValue('H' . $row, $ttl_spk);
        $sheet->setCellValue('I' . $row, $ttl_inv);
        $sheet->setCellValue('J' . $row, $ttl_macet);
        $sheet->getStyle('H' . $row . ':J' . $row)->getNumberFormat()->setFormatCode('#,##0');

        $footerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'type' => PHPExcel_Style_Fill::FILL_SOLID,
                'startcolor' => ['rgb' => '2B3A45']
            ],
            'borders' => ['allborders' => ['style' => PHPExcel_Style_Border::BORDER_THIN]]
        ];
        $sheet->getStyle('A' . $row . ':K' . $row)->applyFromArray($footerStyle);

        $this->completeAudit('Mengunduh Report Tagihan Macet', 1, array('outcome' => 'success'));
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="Report_Tagihan_Macet_' . date('Ymd_His') . '.xls"');
        header('Cache-Control: max-age=0');
        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
        exit;
    }

    // ---- Audit Trail ----

    private $auditReason = null;
    private $auditData = array();

    /** Satu event per request. Metadata hanya filter; isi laporan dan teks pencarian tidak dicatat. */
    private function audited($method, $label, $run, $args = array(), $capture = true)
    {
        $this->auditReason = null;
        $this->auditData = array();
        $this->auditBegin($method);
        if ($capture) ob_start();
        try {
            call_user_func_array(array($this, $run), $args);
        } catch (Throwable $e) {
            if ($capture) ob_end_clean();
            $this->completeAudit($label . ' gagal', 0, array('reason' => 'exception', 'outcome' => 'failed'));
            throw $e;
        }
        echo $capture ? ob_get_clean() : '';
        if ($this->auditReason !== null) {
            $this->completeAudit($label . ' ditolak', 0, array('reason' => $this->auditReason, 'outcome' => 'rejected'));
            return;
        }
        $this->completeAudit($label, 1, array('outcome' => 'success'));
    }

    private function auditBegin($method)
    {
        if (isset($this->load)) $this->load->library('Module_audit_recorder');
        if (isset($this->module_audit_recorder)) {
            if ($this->module_audit_recorder->begin('report_actual_plan_tagih', $method, array(), array('id', 'client', 'company', 'tahun', 'reason', 'outcome'))) {
                $this->startActivity('report_actual_plan_tagih', $method, array());
            }
        }
    }

    /** Pemanggilan kedua diabaikan recorder, jadi export boleh menutup event sebelum exit. */
    private function completeAudit($message, $status, $data)
    {
        if (isset($this->module_audit_recorder)) {
            $this->module_audit_recorder->complete($message, $status, array('data' => array_merge($this->auditData, $data))
                + $this->activityContext($status, array_merge($this->auditData, $data)));
        }
    }

    /** Hanya nilai pendek berbentuk kode/tanggal yang masuk metadata; selain itu diabaikan. */
    private function auditFilter($key, $value)
    {
        $values = array_values(is_array($value) ? $value : array($value));
        if (count($values) > 20) return;
        foreach ($values as $item) {
            if ((!is_string($item) && !is_int($item)) || !preg_match('#^[A-Za-z0-9_,./-]{1,64}$#D', (string) $item)) return;
        }
        $this->auditData[$key] = is_array($value) ? $values : $value;
    }
}
