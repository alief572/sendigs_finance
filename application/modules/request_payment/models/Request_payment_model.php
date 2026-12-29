<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
require_once dirname(__DIR__, 2).'/monitoring_piutang/libraries/Piutang_aging.php';
require_once dirname(__DIR__, 3).'/helpers/company_override_helper.php';
require_once dirname(__DIR__).'/libraries/Rp_sort.php';

// Define cross-database constants if not already defined
if (!defined('DBCNL')) define('DBCNL', 'db_consultant_new');
if (!defined('DBHRIS')) define('DBHRIS', 'hr_sentral');

/*
 * @author Harboens
 * @copyright Copyright (c) 2022
 *
 * This is Model for Request Payment
 */

class Request_payment_model extends BF_Model
{

    protected $consultant;
    protected $hris;

    /**
     * @var string  User Table Name
     */
    protected $table_name = 'request_payment';
    protected $key        = 'id';

    /**
     * @var string Field name to use for the created time column in the DB table
     * if $set_created is enabled.
     */
    protected $created_field = 'created_on';

    /**
     * @var string Field name to use for the modified time column in the DB
     * table if $set_modified is enabled.
     */
    protected $modified_field = 'modified_on';

    /**
     * @var bool Set the created time automatically on a new record (if true)
     */
    protected $set_created = true;

    /**
     * @var bool Set the modified time automatically on editing a record (if true)
     */
    protected $set_modified = true;
    /**
     * @var string The type of date/time field used for $created_field and $modified_field.
     * Valid values are 'int', 'datetime', 'date'.
     */
    /**
     * @var bool Enable/Disable soft deletes.
     * If false, the delete() method will perform a delete of that row.
     * If true, the value in $deleted_field will be set to 1.
     */
    protected $soft_deletes = true;

    protected $date_format = 'datetime';

    /**
     * @var bool If true, will log user id in $created_by_field, $modified_by_field,
     * and $deleted_by_field.
     */
    protected $log_user = true;

    /**
     * Function construct used to load some library, do some actions, etc.
     */
    public function __construct()
    {
        parent::__construct();

        $this->consultant = $this->load->database('consultant', true);
        $this->hris       = $this->load->database('hris', true);
    }

    // list data request
    public function GetListDataRequest($tab = null, $from_date = null, $to_date = null)
    {
        $where_date1 = '';
        $where_date2 = '';
        $where_date3 = '';
        if ($from_date !== null && $to_date !== null) {
            $from = $this->db->escape((string) $from_date);
            $to = $this->db->escape((string) $to_date);
            $where_date1 = " AND a.tgl_doc BETWEEN " . $from . " AND " . $to;
            $where_date2 = " AND tgl_doc BETWEEN " . $from . " AND " . $to;
            $where_date3 = " AND a.tanggal_doc BETWEEN " . $from . " AND " . $to;
        }

        if ($tab !== null) {
            if ($tab == 'transport') {
                $data = $this->db->query("SELECT a.id as ids,a.no_doc,a.nama,a.tgl_doc,'Transportasi' as keperluan, 'transportasi' as tipe,(SELECT IF(SUM(aa.jumlah_kasbon) IS NULL, 0, SUM(aa.jumlah_kasbon)) FROM tr_transport aa WHERE aa.no_req = a.no_doc AND aa.req_payment = 0) as jumlah,null as tanggal,a.no_doc as id, a.bank_id, a.accnumber, a.accname, a.sts_reject, a.sts_reject_manage, a.reject_reason FROM tr_transport_req a WHERE a.status = 1 " . $where_date1 . " GROUP BY no_doc")->result();
            }
            if ($tab == 'kasbon') {
                $data = $this->db->query("SELECT id as ids,no_doc,nama,tgl_doc,keperluan, 'kasbon' as tipe,jumlah_kasbon as jumlah,null as tanggal,no_doc as id, bank_id, accnumber, accname, sts_reject, sts_reject_manage, reject_reason, status, kurang_bayar FROM tr_kasbon WHERE (status=1 AND (metode_pembayaran = 1 OR metode_pembayaran IS NULL))  " . $where_date2 . " GROUP BY no_doc")->result();
            }
            if ($tab == 'expense' || $tab == 'pembayaran_po') {
                $data = $this->db->query("SELECT a.id as ids,a.no_doc,a.nama,a.tgl_doc,a.informasi as keperluan, 'expense' as tipe, IF(a.kurang_bayar IS NOT NULL AND a.kurang_bayar > 0, a.kurang_bayar, a.jumlah) as jumlah,null as tanggal,a.no_doc as id, bank_id, accnumber, accname, sts_reject, sts_reject_manage, reject_reason, id_kasbon, kurang_bayar FROM tr_expense a left join " . DBACC . ".coa_master as b on a.coa=b.no_perkiraan WHERE ((a.status=1 AND a.jumlah > 0) OR (a.id_kasbon IS NOT NULL AND a.kurang_bayar IS NOT NULL AND a.kurang_bayar > 0 AND a.status=1)) " . $where_date1 . " GROUP BY a.no_doc")->result();
            }
            if ($tab == 'periodik') {
                $data = $this->db->query(" SELECT b.id as ids,a.no_doc,c.nm_lengkap nama,a.tanggal_doc as tgl_doc,b.nama as keperluan, 'periodik' as tipe,b.nilai jumlah,null as tanggal,a.no_doc as id, b.bank_id, b.accnumber, b.accname, b.sts_reject, b.sts_reject_manage, b.reject_reason FROM tr_pengajuan_rutin a join tr_pengajuan_rutin_detail b on a.no_doc=b.no_doc left join users c on a.created_by = c.id_user WHERE ((b.no_item IS NULL AND a.status='1') OR (b.no_item IS NOT NULL AND b.item_status=1)) and (b.id_payment='0' OR b.id_payment IS NULL)" . $where_date3)->result();
            }
            if ($tab == 'direct_payment') {
                $this->db->select('a.ids, a.no_doc, b.nm_lengkap as nama, a.tgl_doc, a.deskripsi as keperluan, "direct_payment" as tipe, a.grand_total as jumlah, "" as tgl, a.no_doc as id, a.bank as bank_id, a.bank_number as accnumber, a.bank_account as accname, a.sts_reject, a.sts_reject_manage, a.reject_reason');
                $this->db->from('tr_direct_payment a');
                $this->db->join('users b', 'b.id_user = a.created_by', 'left');
                $this->db->where('a.sts', 1);
                $this->db->where('a.grand_total >', 0);
                $this->db->group_start();
                $this->db->where('a.metode_pembayaran', 1);
                $this->db->or_where('a.metode_pembayaran IS NULL');
                $this->db->group_end();
                $data = $this->db->get()->result();
            }
        } else {
            $data    = $this->db->query("SELECT a.id as ids,a.no_doc,a.nama,a.tgl_doc,'Transportasi' as keperluan, 'transportasi' as tipe,(SELECT IF(SUM(aa.jumlah_kasbon) IS NULL, 0, SUM(aa.jumlah_kasbon)) FROM tr_transport aa WHERE aa.no_req = a.no_doc AND aa.req_payment = 0) as jumlah,null as tanggal,a.no_doc as id, a.bank_id, a.accnumber, a.accname, a.sts_reject, a.sts_reject_manage, a.reject_reason FROM tr_transport_req a WHERE a.status = 1 " . $where_date1 . "
            GROUP BY no_doc
            union all
            SELECT id as ids,no_doc,nama,tgl_doc,keperluan, 'kasbon' as tipe,jumlah_kasbon as jumlah,null as tanggal,no_doc as id, bank_id, accnumber, accname, sts_reject, sts_reject_manage, reject_reason FROM tr_kasbon WHERE status=1 AND (metode_pembayaran = 1 OR metode_pembayaran IS NULL) " . $where_date1 . "
            GROUP BY no_doc
            union all
            SELECT a.id as ids,a.no_doc,a.nama,a.tgl_doc,a.informasi as keperluan, 'expense' as tipe, IF(a.kurang_bayar IS NOT NULL AND a.kurang_bayar > 0, a.kurang_bayar, a.jumlah) as jumlah,null as tanggal,a.no_doc as id, bank_id, accnumber, accname, sts_reject, sts_reject_manage, reject_reason, id_kasbon, kurang_bayar FROM tr_expense a left join " . DBACC . ".coa_master as b on a.coa=b.no_perkiraan WHERE ((a.status=1 AND a.jumlah > 0) OR (a.id_kasbon IS NOT NULL AND a.kurang_bayar IS NOT NULL AND a.kurang_bayar > 0 AND a.status=1)) " . $where_date1 . "
            GROUP BY a.no_doc
            union all
            SELECT b.id as ids,a.no_doc,c.nm_lengkap nama,a.tanggal_doc as tgl_doc,b.nama as keperluan, 'periodik' as tipe,b.nilai jumlah,null as tanggal,a.no_doc as id, b.bank_id, b.accnumber, b.accname, b.sts_reject, b.sts_reject_manage, b.reject_reason FROM tr_pengajuan_rutin a join tr_pengajuan_rutin_detail b on a.no_doc=b.no_doc left join users c on a.created_by = c.id_user WHERE ((b.no_item IS NULL AND a.status='1') OR (b.no_item IS NOT NULL AND b.item_status=1)) and (b.id_payment='0' OR b.id_payment IS NULL) " . $where_date3 . "
            ")->result();
        }

        return $data;
    }

    public function GetListDataRequestNew()
    {
        $data = $this->db->query("
            SELECT 
                a.id AS ids,
                a.no_doc,
                a.nama,
                a.tgl_doc,
                'Transportasi' AS keperluan,
                'transportasi' AS tipe,
                (
                    SELECT IF(SUM(aa.jumlah_kasbon) IS NULL, 0, SUM(aa.jumlah_kasbon)) 
                    FROM tr_transport aa 
                    WHERE aa.no_req = a.no_doc 
                    AND aa.req_payment = 0
                ) AS jumlah,
                NULL AS tanggal,
                a.no_doc AS id, 
                a.bank_id, 
                a.accnumber, 
                a.accname, 
                a.sts_reject, 
                a.sts_reject_manage, 
                a.reject_reason 
            FROM tr_transport_req a 
            WHERE a.status = 1
            GROUP BY a.no_doc
        ")->result();

        return $data;
    }


    public function GetListDataPaymentList()
    {
        $data = $this->db->query("
        SELECT id as ids, no_doc, nama, tgl_doc, 'Transportasi' as keperluan, 'transportasi' as tipe, jumlah_expense as jumlah, null as tanggal, no_doc as id, bank_id, accnumber, accname, sts_reject, sts_reject_manage, reject_reason, null as kurang_bayar, null as id_kasbon 
        FROM tr_transport_req 
        
        UNION ALL
        
        SELECT id as ids, no_doc, nama, tgl_doc, keperluan, 'kasbon' as tipe, jumlah_kasbon as jumlah, null as tanggal, no_doc as id, bank_id, accnumber, accname, sts_reject, sts_reject_manage, reject_reason, null as kurang_bayar, null as id_kasbon 
        FROM tr_kasbon
        
        UNION ALL
        
        SELECT a.id as ids, a.no_doc, a.nama, a.tgl_doc, a.informasi as keperluan, 'expense' as tipe, a.jumlah, null as tanggal, a.no_doc as id, bank_id, accnumber, accname, a.sts_reject, a.sts_reject_manage, a.reject_reason, a.kurang_bayar, a.id_kasbon 
        FROM tr_expense a 
        LEFT JOIN " . DBACC . ".coa_master as b ON a.coa = b.no_perkiraan 
        WHERE (a.jumlah >= 0 OR (a.id_kasbon IS NOT NULL AND a.kurang_bayar IS NOT NULL AND a.kurang_bayar > 0 AND a.status=2))
        
        UNION ALL
        
        SELECT b.id as ids, a.no_doc, c.nm_lengkap nama, a.tanggal_doc as tgl_doc, b.nama as keperluan, 'periodik' as tipe, b.nilai jumlah, null as tanggal, a.no_doc as id, b.bank_id, b.accnumber, b.accname, b.sts_reject, b.sts_reject_manage, b.reject_reason, null as kurang_bayar, null as id_kasbon 
        FROM tr_pengajuan_rutin a 
        JOIN tr_pengajuan_rutin_detail b ON a.no_doc = b.no_doc 
        JOIN users c ON a.created_by = c.id_user

        UNION ALL

        SELECT a.ids, a.no_doc, b.nm_lengkap as nama, a.tgl_doc, a.deskripsi as keperluan, 'direct_payment' as tipe, a.grand_total as jumlah, null as tanggal, a.no_doc as id, a.bank as bank_id, a.bank_number as accnumber, a.bank_account as accname, a.sts_reject, a.sts_reject_manage, a.reject_reason, null as kurang_bayar, null as id_kasbon
        FROM tr_direct_payment a
        LEFT JOIN users b ON b.id_user = a.created_by

        UNION ALL

        SELECT a.id as ids, a.no_doc, a.pic as nama, a.tanggal_doc as tgl_doc, a.info as keperluan, 'nonpo' as tipe, a.nilai_request as jumlah, null as tanggal, a.no_doc as id, a.bank_id, a.accnumber, a.accname, a.sts_reject, a.sts_reject_manage, null as reject_reason, null as kurang_bayar, null as id_kasbon
        FROM tr_non_po_header a
    ")->result();

        return $data;
    }
    // list data payment
    // public function GetListDataPayment($where = '')
    // {
    //     $data    = $this->db->query("SELECT * FROM request_payment WHERE " . $where . " order by id desc")->result();
    //     return $data;
    // }

    /* EDITED BY HIKMAT A.R [18-08-2022] */
    public function GetListDataApproval($where = '')
    {
        $data    = $this->db->query("SELECT a.* FROM request_payment a WHERE " . $where . " order by tanggal desc, tipe ,id")->result();
        return $data;
    }

    public function GetListDataPayment($where = '')
    {
        $data    = $this->db->query("SELECT * FROM payment_approve WHERE " . $where . " order by status asc ,id desc")->result();
        return $data;
    }

    public function GetListDataJurnal()
    {
        $data    = $this->db->query("SELECT nomor,tanggal,tipe,no_reff,stspos,sum(kredit) as total FROM jurnal group by nomor order by nomor desc")->result();
        return $data;
    }

    function generate_id_detail($no = null)
    {
        $generate_id = $this->db->query("SELECT MAX(id) AS max_id FROM payment_approve_details WHERE id LIKE '%PAY1-" . date('m-y') . "%'")->row();
        $kodeBarang = (string) $generate_id->max_id;

        if ($no !== null) {
            $urutan = (int) substr($kodeBarang, 11, 5);
            $urutan += $no;
        } else {
            $urutan = (int) substr($kodeBarang, 11, 5);
            $urutan++;
        }
        $tahun = date('m-y');
        $huruf = "PAY1-";
        $kodecollect = $huruf . $tahun . sprintf("%05s", $urutan);

        return $kodecollect;
    }
    function generate_id($kode = '')
    {
        $generate_id = $this->db->query("SELECT MAX(id) AS max_id FROM payment_approve WHERE id LIKE '%PAY-" . date('m-y') . "%'")->row();
        $kodeBarang = $generate_id->max_id;
        $urutan = (int) substr($kodeBarang, 10, 5);
        $urutan++;
        $tahun = date('m-y');
        $huruf = "PAY-";
        $kodecollect = $huruf . $tahun . sprintf("%06s", $urutan);

        return $kodecollect;
    }

    public function search_payment_list($tgl_from = '', $tgl_to = '', $bank = '', &$auditSummary = null)
    {
        $auditSummary = array('queries_ok' => true, 'row_count' => 0);
        $filter_tgl1 = '';
        $filter_tgl2 = '';
        $filter_tgl3 = '';
        $filter_tgl4 = '';
        $filter_tgl5 = '';

        $filter_bank1 = '';
        $filter_bank2 = '';

        $from = $this->db->escape((string) $tgl_from);
        $to = $this->db->escape((string) $tgl_to);

        if ($tgl_from !== '' && $tgl_to !== '') {
            $filter_tgl1 = " AND a.tgl_doc BETWEEN " . $from . " AND " . $to;
            $filter_tgl2 = " AND a.tgl_doc BETWEEN " . $from . " AND " . $to;
            $filter_tgl3 = " AND a.tgl_doc BETWEEN " . $from . " AND " . $to;
            $filter_tgl4 = " AND a.tanggal_doc BETWEEN " . $from . " AND " . $to;
            $filter_tgl5 = " AND a.tanggal_doc BETWEEN " . $from . " AND " . $to;
        } else {
            if ($tgl_from !== '' && $tgl_to == '') {
                $filter_tgl1 = " AND a.tgl_doc >= " . $from;
                $filter_tgl2 = " AND a.tgl_doc >= " . $from;
                $filter_tgl3 = " AND a.tgl_doc >= " . $from;
                $filter_tgl4 = " AND a.tanggal_doc >= " . $from;
                $filter_tgl5 = " AND a.tanggal_doc >= " . $from;
            } else if ($tgl_from == '' && $tgl_to !== '') {
                $filter_tgl1 = " AND a.tgl_doc <= " . $to;
                $filter_tgl2 = " AND a.tgl_doc <= " . $to;
                $filter_tgl3 = " AND a.tgl_doc <= " . $to;
                $filter_tgl4 = " AND a.tanggal_doc <= " . $to;
                $filter_tgl5 = " AND a.tanggal_doc <= " . $to;
            }
        }

        if ($bank !== '') {
            $filter_bank1 = " AND b.bank_name LIKE '%" . $this->db->escape_like_str((string) $bank) . "%' ESCAPE '!'";
            $filter_bank2 = " AND d.bank_name LIKE '%" . $this->db->escape_like_str((string) $bank) . "%' ESCAPE '!'";
        }

        $data    = $this->db->query("SELECT a.id as ids,a.no_doc,a.nama,a.tgl_doc,'Transportasi' as keperluan, 'transportasi' as tipe,a.jumlah_expense as jumlah,null as tanggal,a.no_doc as id, a.bank_id, a.accnumber, a.accname, a.sts_reject, a.sts_reject_manage FROM tr_transport_req a LEFT JOIN request_payment b ON b.no_doc = a.no_doc WHERE a.id != '' " . $filter_tgl1 . " " . $filter_bank1 . "
        GROUP BY a.no_doc
		union all
		SELECT a.id as ids,a.no_doc,a.nama,a.tgl_doc,a.keperluan, 'kasbon' as tipe,a.jumlah_kasbon as jumlah,null as tanggal,a.no_doc as id, a.bank_id, a.accnumber, a.accname, a.sts_reject, a.sts_reject_manage FROM tr_kasbon a LEFT JOIN request_payment b ON b.no_doc = a.no_doc WHERE a.id != '' " . $filter_tgl2 . " " . $filter_bank1 . "
        GROUP BY a.no_doc
		union all
		SELECT a.id as ids,a.no_doc,a.nama,a.tgl_doc,a.informasi as keperluan, 'expense' as tipe,a.jumlah,null as tanggal,a.no_doc as id, a.bank_id, a.accnumber, a.accname, a.sts_reject, a.sts_reject_manage FROM tr_expense a LEFT JOIN request_payment b ON b.no_doc = a.no_doc WHERE a.jumlah >= 0 " . $filter_tgl3 . " " . $filter_bank1 . "
        GROUP BY a.no_doc
		union all
		SELECT a.id as ids,a.no_doc,a.pic nama,a.tanggal_doc as tgl_doc,a.info as keperluan, 'nonpo' as tipe,a.nilai_request jumlah,null as tanggal,a.no_doc as id, a.bank_id, a.accnumber, a.accname, a.sts_reject, a.sts_reject_manage FROM tr_non_po_header a LEFT JOIN request_payment b ON b.no_doc = a.no_doc  WHERE a.id != '' " . $filter_tgl4 . " " . $filter_bank1 . "
        GROUP BY a.no_doc
		union all
		SELECT b.id as ids,a.no_doc,c.nm_lengkap nama,a.tanggal_doc as tgl_doc,b.nama as keperluan, 'periodik' as tipe,b.nilai jumlah,null as tanggal,a.no_doc as id, b.bank_id, b.accnumber, b.accname, b.sts_reject, b.sts_reject_manage FROM tr_pengajuan_rutin a join tr_pengajuan_rutin_detail b on a.no_doc=b.no_doc join users c on a.created_by=c.id_user left join request_payment d ON d.no_doc = a.no_doc WHERE b.id != '' " . $filter_tgl5 . " " . $filter_bank2 . "

		")->result();
        $auditError = $this->db->error();
        $auditSummary['queries_ok'] = empty($auditError['code']) && $auditSummary['queries_ok'];

        $auditSummary['row_count'] = count($data);
        $list_tgl_pengajuan_pembayaran = [];
        $get_payment_approve = $this->db->select('no_doc, created_by, pay_by, DATE_FORMAT(created_on, "%d %M %Y") as tgl_pengajuan, IF(pay_on IS NULL, "", DATE_FORMAT(pay_on, "%d %M %Y")) as tgl_pembayaran')->get('payment_approve')->result();
        $auditError = $this->db->error();
        $auditSummary['queries_ok'] = empty($auditError['code']) && $auditSummary['queries_ok'];
        foreach ($get_payment_approve as $item_payment) {
            $list_tgl_pengajuan_pembayaran[$item_payment->no_doc] = [
                'diajukan_oleh' => $item_payment->created_by,
                'dibayar_oleh' => $item_payment->pay_by,
                'tgl_pengajuan' => $item_payment->tgl_pengajuan,
                'tgl_pembayaran' => $item_payment->tgl_pembayaran
            ];
        }

        $this->template->set('data_payment_list', $data);
        $this->template->set('list_tgl_pengajuan_pembayaran', $list_tgl_pengajuan_pembayaran);
        $this->template->render('search_payment_list');
    }

    private $auditQueriesOk = true;

    public function auditQueriesOk()
    {
        return $this->auditQueriesOk;
    }

    public function resetAuditQueriesOk()
    {
        $this->auditQueriesOk = true;
    }

    private function trackAuditDbError($connection = null)
    {
        $conn = $connection ?: $this->db;
        if (is_object($conn)) {
            $err = $conn->error();
            if (!empty($err['code'])) {
                $this->auditQueriesOk = false;
            }
        }
    }

    /**
     * Documents with their own source tables that are not in the 6-table UNION of the Payment List:
     * Refill (RPC-*), Hutang (PHP-*) petty cash and Cash (PCH-*, DPM-* from tr_pr_non_po). Same 12 columns
     * as the base UNION; used by both the screen list and the Excel export so they never differ.
     */
    private function payment_list_extra_union()
    {
        return "
            UNION ALL

            SELECT
                p.id as ids,
                p.no_pelaporan as no_doc,
                u_rpc.nm_lengkap as nama,
                DATE(p.approved_on) as tgl_doc,
                CONCAT('Refill Petty Cash ', p.company, ' ', DATE_FORMAT(p.periode_start, '%d/%m/%Y'), ' s/d ', DATE_FORMAT(p.periode_end, '%d/%m/%Y')) as keperluan,
                'refill_pettycash' as tipe,
                p.grand_total as jumlah,
                null as kurang_bayar,
                null as id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_pelaporan_petty_cash p
            LEFT JOIN users u_rpc ON u_rpc.id_user = p.created_by
            WHERE p.status = 'approved'

            UNION ALL

            SELECT
                v.id as ids,
                v.no_payment_hutang as no_doc,
                v.nama_pembuat as nama,
                DATE(v.created_on) as tgl_doc,
                CONCAT('Payment Hutang Petty Cash ', v.company, ' ', DATE_FORMAT(v.periode_start, '%d/%m/%Y'), ' s/d ', DATE_FORMAT(v.periode_end, '%d/%m/%Y')) as keperluan,
                'petty_cash_hutang' as tipe,
                v.grand_total as jumlah,
                null as kurang_bayar,
                null as id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_petty_cash_vuca_sustain v

            UNION ALL

            SELECT
                c.id as ids,
                c.no_non_po as no_doc,
                c.nm_pic as nama,
                COALESCE((SELECT pa2.tgl_doc FROM payment_approve pa2 WHERE pa2.no_doc = c.no_non_po LIMIT 1), DATE(c.created_date)) as tgl_doc,
                COALESCE((SELECT pa3.keperluan FROM payment_approve pa3 WHERE pa3.no_doc = c.no_non_po LIMIT 1), CONCAT('PR Cash - ', c.no_pr, ' - ', c.jenis_pr)) as keperluan,
                'cash' as tipe,
                c.total_pr as jumlah,
                null as kurang_bayar,
                null as id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_pr_non_po c
            WHERE c.sts IN ('1', '2')
        ";
    }

    public function payment_list_tipe_label($tipe)
    {
        $labels = ['refill_pettycash' => 'Refill Petty Cash', 'petty_cash_hutang' => 'Payment Hutang Petty Cash'];
        return isset($labels[$tipe]) ? $labels[$tipe] : ucfirst($tipe);
    }

    public function excel_payment_list($tgl_from = '', $tgl_to = '', $tipe = '', $status = '', &$auditSummary = null)
    {
        $this->auditQueriesOk = true;
        $auditSummary = array('queries_ok' => true, 'row_count' => 0);
        $tgl_from = trim((string)$tgl_from);
        $tgl_to   = trim((string)$tgl_to);
        $tipe     = trim((string)$tipe);
        $status   = trim((string)$status);

        $subquery = "
            SELECT 
                a.id as ids, 
                a.no_doc, 
                a.nama, 
                a.tgl_doc, 
                'Transportasi' as keperluan, 
                'transportasi' as tipe, 
                a.jumlah_expense as jumlah, 
                null as kurang_bayar, 
                null as id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_transport_req a 
            
            UNION ALL
            
            SELECT 
                k.id as ids, 
                k.no_doc, 
                k.nama, 
                k.tgl_doc, 
                k.keperluan, 
                'kasbon' as tipe, 
                k.jumlah_kasbon as jumlah, 
                k.kurang_bayar, 
                null as id_kasbon,
                k.no_kasbon_consultant,
                k.id_pr,
                k.tipe_pr
            FROM tr_kasbon k
            
            UNION ALL
            
            SELECT 
                e.id as ids, 
                e.no_doc, 
                e.nama, 
                e.tgl_doc, 
                e.informasi as keperluan, 
                'expense' as tipe, 
                e.jumlah, 
                e.kurang_bayar, 
                e.id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_expense e 
            WHERE (e.jumlah >= 0 OR (e.id_kasbon IS NOT NULL AND e.kurang_bayar IS NOT NULL AND e.kurang_bayar > 0 AND e.status = 2))
            
            UNION ALL
            
            SELECT 
                b.id as ids, 
                a.no_doc, 
                c.nm_lengkap as nama, 
                a.tanggal_doc as tgl_doc, 
                b.nama as keperluan, 
                'periodik' as tipe, 
                b.nilai as jumlah, 
                null as kurang_bayar, 
                null as id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_pengajuan_rutin a 
            JOIN tr_pengajuan_rutin_detail b ON a.no_doc = b.no_doc 
            LEFT JOIN users c ON a.created_by = c.id_user

            UNION ALL

            SELECT 
                dp.ids, 
                dp.no_doc, 
                u_dp.nm_lengkap as nama, 
                dp.tgl_doc, 
                dp.deskripsi as keperluan, 
                'direct_payment' as tipe, 
                dp.grand_total as jumlah, 
                null as kurang_bayar, 
                null as id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_direct_payment dp
            LEFT JOIN users u_dp ON u_dp.id_user = dp.created_by

            UNION ALL

            SELECT 
                np.id as ids, 
                np.no_doc, 
                np.pic as nama, 
                np.tanggal_doc as tgl_doc, 
                np.info as keperluan, 
                'nonpo' as tipe, 
                np.nilai_request as jumlah, 
                null as kurang_bayar, 
                null as id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_non_po_header np
        " . $this->payment_list_extra_union();

        $where_clauses = ["1=1"];

        if (!empty($tgl_from) && !empty($tgl_to)) {
            $where_clauses[] = "doc.tgl_doc >= " . $this->db->escape($tgl_from) . " AND doc.tgl_doc <= " . $this->db->escape($tgl_to);
        } elseif (!empty($tgl_from)) {
            $where_clauses[] = "doc.tgl_doc >= " . $this->db->escape($tgl_from);
        } elseif (!empty($tgl_to)) {
            $where_clauses[] = "doc.tgl_doc <= " . $this->db->escape($tgl_to);
        }

        if (!empty($tipe)) {
            $where_clauses[] = "doc.tipe = " . $this->db->escape($tipe);
        }

        if ($status === 'paid') {
            $where_clauses[] = "(pa.tgl_bayar IS NOT NULL OR pa.status = 2 OR (pa.id_payment IS NOT NULL AND pa.id_payment <> ''))";
        } elseif ($status === 'open') {
            $where_clauses[] = "(pa.id IS NULL OR (pa.tgl_bayar IS NULL AND (pa.status IS NULL OR pa.status <> 2) AND (pa.id_payment IS NULL OR pa.id_payment = '')))";
        }

        $final_where = implode(" AND ", $where_clauses);

        $sql_data = "
            SELECT 
                doc.*,
                pa.id as pa_id,
                pa.id_payment as pa_id_payment,
                pa.created_by as pa_diajukan_oleh,
                pa.created_on as pa_tgl_pengajuan,
                pa.tgl_bayar as pa_tgl_bayar,
                u_pay.nm_lengkap as dibayar_oleh_nama,
                pp.created_on as tgl_pembayaran_paid
            FROM ({$subquery}) as doc
            LEFT JOIN payment_approve pa ON pa.no_doc = doc.no_doc
            LEFT JOIN tr_payment_paid pp ON pp.id = pa.id_payment
            LEFT JOIN users u_pay ON u_pay.id_user = pp.created_by
            WHERE {$final_where}
            ORDER BY doc.tgl_doc DESC, doc.ids DESC
        ";

        $query_data = $this->db->query($sql_data)->result();
        $this->trackAuditDbError();
        $auditSummary['queries_ok'] = $this->auditQueriesOk;
        $auditSummary['row_count'] = count($query_data);

        $list_tgl_pengajuan_pembayaran = [];
        foreach ($query_data as $row) {
            $tgl_pengajuan_fmt = !empty($row->pa_tgl_pengajuan) ? date('d F Y', strtotime($row->pa_tgl_pengajuan)) : '-';
            $tgl_bayar_fmt = !empty($row->tgl_pembayaran_paid) ? date('d F Y', strtotime($row->tgl_pembayaran_paid)) : (!empty($row->pa_tgl_bayar) ? date('d F Y', strtotime($row->pa_tgl_bayar)) : '-');
            $no_payment = !empty($row->pa_id_payment) ? $row->pa_id_payment : '-';

            $list_tgl_pengajuan_pembayaran[$row->no_doc] = [
                'no_payment'     => $no_payment,
                'diajukan_oleh'  => !empty($row->pa_diajukan_oleh) ? $row->pa_diajukan_oleh : '-',
                'dibayar_oleh'   => !empty($row->dibayar_oleh_nama) ? $row->dibayar_oleh_nama : '-',
                'tgl_pengajuan'  => $tgl_pengajuan_fmt,
                'tgl_pembayaran' => $tgl_bayar_fmt
            ];
        }

        $dataa = [
            'tgl_from'                      => $tgl_from,
            'tgl_to'                        => $tgl_to,
            'data_payment_list'             => $query_data,
            'list_tgl_pengajuan_pembayaran' => $list_tgl_pengajuan_pembayaran
        ];
        $this->load->view('excel_payment_list', $dataa);
    }

    // public function generate_no_invoice($kode = '')
    // {
    //     $generate_id = $this->db->query("SELECT MAX(id) AS max_id FROM payment_approve WHERE id LIKE '%BK-" . date('Y-m-') . "%'")->row();
    //     $kodeBarang = $generate_id->max_id;
    //     $urutan = (int) substr($kodeBarang, 12, 5);
    //     $urutan++;
    //     $tahun = date('Y-m-');
    //     $huruf = "PI-";
    //     $kodecollect = $huruf . $tahun . sprintf("%06s", $urutan);

    //     return $kodecollect;
    // }

    public function generate_id_payment($kode_bank = null)
    {
        $generate_id = $this->db->query("SELECT MAX(id) AS max_id FROM payment_approve WHERE id LIKE '%BK-" . $kode_bank . "-" . date('my-') . "%'")->row();
        $kodeBarang = $generate_id->max_id;
        if ($kode_bank == null) {
            $urutan = (int) substr($kodeBarang, 9, 4);
        } else {
            $urutan = (int) substr($kodeBarang, 16, 4);
        }
        $urutan++;
        $tahun = date('my-');
        $huruf = "BK-" . $kode_bank . "-";
        $kodecollect = $huruf . $tahun . sprintf("%04s", $urutan);

        return $kodecollect;
    }

    public function generate_id_payment2($kode_bank = null, $no_tambah = 0)
    {
        $generate_id = $this->db->query("SELECT MAX(id) AS max_id FROM payment_approve WHERE id LIKE '%BK-" . $kode_bank . "-" . date('my-') . "%'")->row();
        $kodeBarang = $generate_id->max_id;
        if ($kode_bank == null) {
            $urutan = (int) substr($kodeBarang, 9, 4);
        } else {
            $urutan = (int) substr($kodeBarang, 16, 4);
        }
        $urutan++;

        $urutan = ($urutan + $no_tambah);
        $tahun = date('my-');
        $huruf = "BK-" . $kode_bank . "-";
        $kodecollect = $huruf . $tahun . sprintf("%04s", $urutan);

        return $kodecollect;
    }

    /**
     * Terapkan filter company ke query builder aktif.
     * Mengikuti prioritas:
     * 1. Kasbon dengan no_kasbon_consultant terisi -> DBCNL kons_tr_penawaran -> fallback kons_tr_spk_penawaran
     * 2. Expense dengan no_expense_consultant terisi -> DBCNL kons_tr_penawaran -> fallback kons_tr_spk_penawaran
     * 3. Direct payment di tr_direct_payment -> DBCNL kons_tr_penawaran -> fallback kons_tr_spk_penawaran
     * 4. Dokumen non-consultant -> HRIS (COM003->7, COM006->3, COM012->4) atau Petty Cash tables
     */
    public function _apply_company_filter($company_id)
    {
        // Satu atau banyak company (string "STM,VUCA", digabung ATAU). Grup -> semua id konsultan grup; id utama grup
        // (7/4/3, id pertama aturan alias) dipakai untuk peta hris & nama petty cash. Id numerik lama diterima apa adanya.
        $list = Piutang_aging::company_list($company_id);
        if (!$list) {
            return;
        }

        $consultant_comp_ids = [];
        $primary_ids = [];
        foreach ($list as $item) {
            $group_ids = Piutang_aging::company_ids($item);
            if ($group_ids) {
                $consultant_comp_ids = array_merge($consultant_comp_ids, $group_ids);
                $primary_ids[] = $group_ids[0];
            } else {
                $consultant_comp_ids[] = $this->db->escape_str($item);
                $primary_ids[] = $item;
            }
        }
        $consultant_comp_ids = array_values(array_unique($consultant_comp_ids));
        $primary_ids = array_values(array_unique($primary_ids));
        $in_consultant_ids = "'" . implode("','", $consultant_comp_ids) . "'";

        $sql_kasbon = "SELECT kb.no_doc FROM tr_kasbon kb 
            JOIN " . DBCNL . ".kons_tr_kasbon_project_header kh ON kh.id = kb.no_kasbon_consultant 
            LEFT JOIN " . DBCNL . ".kons_tr_penawaran p ON p.id_quotation = kh.id_penawaran 
            LEFT JOIN " . DBCNL . ".kons_tr_spk_penawaran spk ON spk.id_spk_penawaran = kh.id_spk_penawaran 
            WHERE kb.no_kasbon_consultant IS NOT NULL AND kb.no_kasbon_consultant <> '' 
              AND COALESCE(NULLIF(p.company, ''), spk.id_company) IN ({$in_consultant_ids})";

        $sql_exp = "SELECT exp.no_doc FROM tr_expense exp 
            JOIN " . DBCNL . ".kons_tr_expense_report_project_header eh ON eh.id = exp.no_expense_consultant 
            JOIN " . DBCNL . ".kons_tr_kasbon_project_header kh ON kh.id = eh.id_header 
            LEFT JOIN " . DBCNL . ".kons_tr_penawaran p ON p.id_quotation = kh.id_penawaran 
            LEFT JOIN " . DBCNL . ".kons_tr_spk_penawaran spk ON spk.id_spk_penawaran = kh.id_spk_penawaran 
            WHERE exp.no_expense_consultant IS NOT NULL AND exp.no_expense_consultant <> '' 
              AND COALESCE(NULLIF(p.company, ''), spk.id_company) IN ({$in_consultant_ids})";

        $sql_dp = "SELECT dp.no_doc FROM tr_direct_payment dp 
            LEFT JOIN " . DBCNL . ".kons_tr_penawaran p ON p.id_quotation = dp.id_penawaran 
            LEFT JOIN " . DBCNL . ".kons_tr_spk_penawaran spk ON spk.id_spk_penawaran = dp.id_spk_penawaran 
            WHERE COALESCE(NULLIF(p.company, ''), spk.id_company) IN ({$in_consultant_ids})";

        $reverse_map = ['7' => 'COM003', '3' => 'COM006', '4' => 'COM012'];
        $hris_ids = [];
        foreach ($primary_ids as $pid) {
            if (isset($reverse_map[$pid])) {
                $hris_ids[] = "'" . $reverse_map[$pid] . "'";
            }
        }
        $hris_cond = $hris_ids ? "d.id IN (" . implode(',', $hris_ids) . ")" : "1=0";

        // Check if company name matches petty cash records
        $company_names = $this->get_company_names_lookup();
        $comp_names = [];
        foreach ($primary_ids as $pid) {
            if (!empty($company_names[$pid])) {
                $comp_names[] = $this->db->escape_str($company_names[$pid]);
            }
        }
        $comp_names = array_values(array_unique($comp_names));
        $petty_cond = "";
        if ($comp_names) {
            $in_names = "'" . implode("','", $comp_names) . "'";
            $petty_cond = " OR a.no_dokumen IN (SELECT no_payment_hutang FROM tr_petty_cash_vuca_sustain WHERE company IN ({$in_names}))
                           OR a.no_dokumen IN (SELECT no_pelaporan FROM tr_pelaporan_petty_cash WHERE company IN ({$in_names}))";
            if (in_array('STM', $comp_names, true)) {
                $petty_cond .= " OR (a.no_dokumen LIKE 'RPC-%' AND a.no_dokumen NOT IN (SELECT no_pelaporan FROM tr_pelaporan_petty_cash WHERE company IS NOT NULL AND company <> ''))";
            }
        }

        $cond = "(
            a.no_dokumen IN ({$sql_kasbon})
            OR a.no_dokumen IN ({$sql_exp})
            OR a.no_dokumen IN ({$sql_dp})
            OR (
                a.no_dokumen NOT IN (SELECT kb2.no_doc FROM tr_kasbon kb2 WHERE kb2.no_kasbon_consultant IS NOT NULL AND kb2.no_kasbon_consultant <> '')
                AND a.no_dokumen NOT IN (SELECT exp2.no_doc FROM tr_expense exp2 WHERE exp2.no_expense_consultant IS NOT NULL AND exp2.no_expense_consultant <> '')
                AND a.no_dokumen NOT IN (SELECT dp2.no_doc FROM tr_direct_payment dp2)
                AND ({$hris_cond}{$petty_cond})
            )
        )";

        $this->db->where($cond, null, false);
    }

    /** Keterangan dokumen periodik sebagai daftar bernomor; $fallback dipakai bila detail tidak ditemukan. */
    public function periodik_keperluan_html(array $details, $isItem, $fallback)
    {
        if (!$details) {
            return $fallback;
        }
        $esc = function ($s) {
            return htmlspecialchars(trim((string) $s), ENT_QUOTES, 'UTF-8');
        };
        $html = '<ol class="rp-periodik-items">';
        foreach ($details as $d) {
            $ket = $esc($d->keterangan);
            $html .= '<li>' . $esc($d->nama) . ($ket !== '' ? '<small>' . nl2br($ket) . '</small>' : '') . '</li>';
        }
        $html .= '</ol>';
        // Dokumen per item (PI-...) tetap menyebut batch asalnya.
        return $isItem ? $html . '<small>Batch ' . $esc($details[0]->no_doc) . '</small>' : $html;
    }

    /**
     * Get data for DataTables server-side processing with filters, tab logic, and company derivation.
     *
     * @param string|null $company_id   Company ID from kons_tr_company (7, 3, or 4)
     * @param string|null $date_from    Start date (Y-m-d)
     * @param string|null $date_to      End date (Y-m-d)
     * @param string|null $kategori     Category filter
     * @param string      $tab          Active tab: 'belum_dibayar' or 'sudah_dibayar'
     */
    public function get_data_req_payment($company_id = null, $date_from = null, $date_to = null, $kategori = null, $tab = 'belum_dibayar', &$auditSummary = null)
    {
        $this->auditQueriesOk = true;
        $auditSummary = array('queries_ok' => true, 'row_count' => 0);
        $draw   = $this->input->post('draw');
        $length = $this->input->post('length');
        $start  = $this->input->post('start');
        $search = $this->input->post('search');

        // Default date range: first day of current year to today
        $date_from = !empty($date_from) ? $date_from : date('Y') . '-01-01';
        $date_to   = !empty($date_to) ? $date_to : date('Y-m-d');

        // Hardcode map: hris_companies.id => kons_tr_company.id
        $company_map = ['COM003' => 7, 'COM006' => 3, 'COM012' => 4];

        // Build company names lookup from db_consultant_new.kons_tr_company
        $company_names = $this->get_company_names_lookup();

        // --- Build the main query ---
        $this->db->select('a.*, d.id as id_company, c.id as department_id, pa.tgl_bayar');
        $this->db->from('v_request_payment a');
        $this->db->join('users b', 'b.username = a.request_by', 'left');
        $this->db->join('departments c', 'c.id = b.department_id', 'left');
        $this->db->join('hris_companies d', 'd.id = c.company_id', 'left');

        // JOIN payment_approve to get tgl_bayar (latest record per no_doc)
        $this->db->join('(SELECT no_doc, MAX(tgl_bayar) as tgl_bayar FROM payment_approve GROUP BY no_doc) pa', 'pa.no_doc = a.no_dokumen', 'left');

        // Tab logic
        if ($tab == 'sudah_dibayar') {
            // "Sudah Dibayar": records that have been paid (tgl_bayar IS NOT NULL)
            $this->db->where('pa.tgl_bayar IS NOT NULL');
        } elseif ($tab == 'menunggu_pembayaran') {
            // "Menunggu Pembayaran": status = 2 but not yet paid
            $this->db->where('a.status', '2');
            $this->db->where('pa.tgl_bayar IS NULL');
        } else {
            // "Belum Dibayar": only records with status = 1
            $this->db->where('a.status', '1');
        }

        // Apply date range filter
        $this->db->where('a.tanggal >=', $date_from);
        $this->db->where('a.tanggal <=', $date_to);

        // Apply kategori filter if non-null
        if (!empty($kategori)) {
            if ($kategori === 'Refill Pettycash') {
                $this->db->where('a.kategori', 'refill_pettycash');
            } else {
                $this->db->where('a.kategori', $kategori);
            }
        }

        // Apply company_id filter if non-null
        if (!empty($company_id)) {
            $this->_apply_company_filter($company_id);
        }

        // Count total records (before search filter)
        $count_all = $this->db->count_all_results('', false);
        $this->trackAuditDbError();

        // Apply search filter
        if (!empty($search['value'])) {
            $this->db->group_start();
            $this->db->like('a.no_dokumen', $search['value'], 'both');
            $this->db->or_like('a.request_by', $search['value'], 'both');
            $this->db->or_like('a.keperluan', $search['value'], 'both');
            $this->db->or_like('a.kategori', $search['value'], 'both');
            $this->db->or_like('a.nilai_pengajuan', $search['value'], 'both');
            $this->db->or_like('d.name', $search['value'], 'both');
            $this->db->group_end();
        }

        // Count filtered records
        $count_filter = $this->db->count_all_results('', false);
        $this->trackAuditDbError();

        // Order and paginate
        $this->db->order_by('a.tanggal', 'desc');
        $this->db->limit($length, $start);

        $get_data = $this->db->get();
        $this->trackAuditDbError();


        // print_r($this->db->last_query());
        // exit;

        // Kategori badge color mapping
        $badge_colors = [
            'Petty Cash'       => 'badge-primary',
            'Petty Cash Hutang' => 'badge-primary',
            'Refill Pettycash' => 'badge-primary',
            'Cash'             => 'badge-primary',
            'Kasbon'           => 'badge-warning',
            'Transport'        => 'badge-info',
            'Periodik'         => 'badge-default',
            'Expense'          => 'badge-success',
            'Non-PO'           => 'badge-danger',
            'Purchase Invoice' => 'badge-danger',
            'Direct Payment'   => 'badge-default',
        ];

        $no    = (int) $start;
        $hasil = [];

        // Load checked items from tr_added_req_payment (persisted checkbox state)
        $added_docs = [];
        $added_result = $this->db->select('no_doc')->get('tr_added_req_payment')->result();
        $this->trackAuditDbError();
        foreach ($added_result as $added) {
            $added_docs[] = $added->no_doc;
        }

        foreach ($get_data->result() as $item) {
            $no++;

            $btn_print = '';
            if ($item->kategori == 'Periodik') {
                $btn_print = ' <a href="' . base_url('expense/periodik_print/' . $item->id) . '" target="_blank" class="btn btn-sm btn-info" title="Print"><i class="fa fa-print"></i></a>';
            }
            if ($item->kategori == 'Kasbon') {
                $get_kasbon =  $this->db->get_where('tr_kasbon', ['no_doc' => $item->no_dokumen])->row();
                $this->trackAuditDbError();
                if (!empty($get_kasbon->no_kasbon_consultant)) {
                    $btn_print = ' <a href="' . base_url('request_payment/print_kasbon/' . str_replace('/', '|', $get_kasbon->no_kasbon_consultant)) . '" target="_blank" class="btn btn-sm btn-info" title="Print"><i class="fa fa-print"></i></a>';
                } else {
                    $btn_print = ' <a href="' . base_url('expense/kasbon_print/' . $item->id) . '" target="_blank" class="btn btn-sm btn-info" title="Print"><i class="fa fa-print"></i></a>';
                }
            }
            if ($item->kategori == 'Transport') {
                $btn_print = ' <a href="' . base_url('expense/transport_req_print/' . $item->id) . '" target="_blank" class="btn btn-sm btn-info" title="Print"><i class="fa fa-print"></i></a>';
            }
            if ($item->kategori == 'Expense') {
                $btn_print = ' <a href="' . base_url('expense/expense_print/' . $item->id) . '" target="_blank" class="btn btn-sm btn-info" title="Print"><i class="fa fa-print"></i></a>';
            }
            if ($item->kategori == 'Cash') {
                $get_check_non_po = $this->db->get_where('tr_pr_non_po', ['id' => $item->id])->row();
                $this->trackAuditDbError();
                if (!empty($get_check_non_po) && ($get_check_non_po->jenis_pr == 'pr departemen' || $get_check_non_po->jenis_pr == 'pr asset')) {
                    $btn_print = '<a href="' . base_url('request_payment/print_cash/' . $item->no_dokumen) . '" target="_blank" class="btn btn-sm btn-info" title="Print"><i class="fa fa-print"></i></a>';
                }
            }
            // Print button untuk RPC (Petty Cash - pelaporan)
            if (strpos($item->no_dokumen, 'RPC-') === 0) {
                $get_rpc_data = $this->db->select('id')->get_where('tr_pelaporan_petty_cash', ['no_pelaporan' => $item->no_dokumen])->row();
                $this->trackAuditDbError();
                if ($get_rpc_data) {
                    $btn_print = ' <a href="' . base_url('expense_petty_cash/print_pelaporan/' . $get_rpc_data->id) . '" target="_blank" class="btn btn-sm btn-info" title="Print"><i class="fa fa-print"></i></a>';
                }
            }
            // Print button untuk PHP (Petty Cash Hutang)
            if ($item->kategori == 'Petty Cash Hutang' || strpos($item->no_dokumen, 'PHP-') === 0) {
                $get_php_data = $this->db->select('id')->get_where('tr_petty_cash_vuca_sustain', ['no_payment_hutang' => $item->no_dokumen])->row();
                $this->trackAuditDbError();
                if ($get_php_data) {
                    $btn_print = ' <a href="' . base_url('petty_cash_vuca_sustain/print_pdf/' . $get_php_data->id) . '" target="_blank" class="btn btn-sm btn-info" title="Print"><i class="fa fa-print"></i></a>';
                }
            }

            // Print Button untuk DIRECT PAYMENT
            if (($item->kategori == 'Direct Payment' || $item->kategori == 'direct_payment') || ($item->kategori != 'Cash' && strpos($item->no_dokumen, 'DPM-') === 0)) {
                $get_dp_data = $this->db->select('id, no_doc')->get_where('tr_direct_payment', ['no_doc' => $item->no_dokumen])->row();
                $this->trackAuditDbError();
                $dp_no_doc = $get_dp_data ? $get_dp_data->no_doc : $item->no_dokumen;
                $btn_print = ' <a href="' . base_url('request_payment/print_direct_payment/' . $dp_no_doc) . '" target="_blank" class="btn btn-sm btn-info" title="Print"><i class="fa fa-print"></i></a>';
            }

            // Company display - derive via resolve_row_company
            $res_comp = $this->resolve_row_company($item);
            $company_display = $res_comp['company_nama'];

            // Determine "diminta_oleh" (request_by with Kasbon special logic)
            $nmuser = $item->request_by;
            if ($item->kategori == 'Kasbon') {
                $get_kasbon = $this->db->get_where('tr_kasbon', array('no_doc' => $item->no_dokumen))->row();
                $this->trackAuditDbError();
                if ($get_kasbon) {
                    $check_detail = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $item->no_dokumen])->result();
                    $this->trackAuditDbError();
                    if (count($check_detail)) {
                        if ($get_kasbon->tipe_pr == 'pr departemen') {
                            $this->db->select('b.nm_lengkap');
                            $this->db->from('rutin_non_planning_header a');
                            $this->db->join('users b', 'b.id_user = a.created_by');
                            $this->db->where('a.no_pr', $get_kasbon->id_pr);
                            $get_single_detail = $this->db->get()->row();
                            $this->trackAuditDbError();
                            if ($get_single_detail) {
                                $nmuser = $get_single_detail->nm_lengkap;
                            }
                        }
                        if ($get_kasbon->tipe_pr == 'pr stok') {
                            $this->db->select('b.nm_lengkap');
                            $this->db->from('material_planning_base_on_produksi a');
                            $this->db->join('users b', 'b.id_user = a.created_by');
                            $this->db->where('a.no_pr', $get_kasbon->id_pr);
                            $get_single_detail = $this->db->get()->row();
                            $this->trackAuditDbError();
                            if ($get_single_detail) {
                                $nmuser = $get_single_detail->nm_lengkap;
                            }
                        }
                    }
                    if (!empty($get_kasbon->no_kasbon_consultant)) {
                        $get_kasbon_consultant = $this->consultant->get_where('kons_tr_kasbon_project_header', array('id' => $get_kasbon->no_kasbon_consultant))->row();
                        $this->trackAuditDbError($this->consultant);
                        $created_by = $get_kasbon_consultant->created_by ?? '';

                        if (!empty($created_by)) {
                            $get_user = $this->consultant->get_where('users', array('id_user' => $created_by))->row();
                            $this->trackAuditDbError($this->consultant);
                            if (!empty($get_user) && isset($get_user->nm_lengkap)) {
                                $nmuser = $get_user->nm_lengkap;
                            }
                        }
                    }
                }
            }
            if ($item->kategori == 'Direct Payment') {
                if ($this->consultant) {
                    $get_dp_consultant = $this->consultant->get_where('kons_tr_kasbon_project_header', array('id' => $item->no_dokumen))->row();
                    $this->trackAuditDbError($this->consultant);
                    if (!empty($get_dp_consultant) && !empty($get_dp_consultant->created_by)) {
                        $get_user = $this->consultant->get_where('users', array('id_user' => $get_dp_consultant->created_by))->row();
                        $this->trackAuditDbError($this->consultant);
                        if (!empty($get_user) && !empty($get_user->nm_lengkap)) {
                            $nmuser = $get_user->nm_lengkap;
                        } elseif (!empty($get_user) && !empty($get_user->username)) {
                            $nmuser = $get_user->username;
                        }
                    }
                }
            }
            // Cash: Request By & Company harus mengikuti PEMBUAT PR (bukan pembuat transaksi cash / Finance).
            // Baris Cash selalu terkait tr_pr_non_po via id; ambil pembuat PR sesuai jenis_pr,
            // lalu resolve company dari department pembuat PR (HRIS = source of truth).
            // Fallback: jika PR / pembuat tak ketemu, biarkan nilai lama (request_by & resolve_row_company).
            if ($item->kategori == 'Cash') {
                $get_pr_cash = $this->db->get_where('tr_pr_non_po', ['id' => $item->id])->row();
                $this->trackAuditDbError();
                if (!empty($get_pr_cash) && !empty($get_pr_cash->no_pr)) {
                    $pr_header_table = null;
                    if ($get_pr_cash->jenis_pr == 'pr departemen') {
                        $pr_header_table = 'rutin_non_planning_header';
                    } elseif ($get_pr_cash->jenis_pr == 'pr stok') {
                        $pr_header_table = 'material_planning_base_on_produksi';
                    } elseif ($get_pr_cash->jenis_pr == 'pr asset') {
                        $pr_header_table = 'tran_pr_header';
                    }
                    if ($pr_header_table) {
                        // created_by di ketiga tabel PR = users.id_user
                        $pr_maker = $this->db->select('u.nm_lengkap, u.department_id')
                            ->from($pr_header_table . ' h')
                            ->join('users u', 'u.id_user = h.created_by', 'left')
                            ->where('h.no_pr', $get_pr_cash->no_pr)
                            ->get()->row();
                        $this->trackAuditDbError();
                        if (!empty($pr_maker) && !empty($pr_maker->nm_lengkap)) {
                            $nmuser = $pr_maker->nm_lengkap;
                            // Company mengikuti department pembuat PR (via HRIS dept -> company_map)
                            if (!empty($pr_maker->department_id)) {
                                $pr_comp = $this->resolve_company_via_hris_dept($pr_maker->department_id);
                                if (!empty($pr_comp['company_nama'])) {
                                    $company_display = $pr_comp['company_nama'];
                                }
                            }
                        }
                    }
                }
            }

            // Keperluan handling
            $keperluan = (!empty($item->keperluan)) ? nl2br($item->keperluan) : '';
            if ($item->kategori == 'Non-PO') {
                $get_pr_non_po = $this->db->get_where('tr_pr_non_po', ['id' => $item->id])->row();
                $this->trackAuditDbError();
                if ($get_pr_non_po) {
                    if ($get_pr_non_po->jenis_pr == 'pr stok') {
                        $keperluan = 'PR Stock - ' . $get_pr_non_po->no_pr;
                    } else if ($get_pr_non_po->jenis_pr == 'pr departemen') {
                        $get_pr_dept = $this->db->get_where('rutin_non_planning_header', ['no_pr' => $get_pr_non_po->no_pr])->row();
                        $this->trackAuditDbError();
                        $keperluan = (!empty($get_pr_dept)) ? $get_pr_dept->project_name : '';
                    } else {
                        $get_pr_asset = $this->db->get_where('tran_pr_detail', ['no_pr' => $get_pr_non_po->no_pr])->row();
                        $this->trackAuditDbError();
                        $keperluan = (!empty($get_pr_asset)) ? 'PR Asset - ' . $get_pr_non_po->no_pr . ' - ' . $get_pr_asset->nm_barang : '';
                    }
                }
            }
            if ($item->kategori == 'Periodik') {
                // Daftar bernomor seperti index pengajuan_rutin: nama item + keterangan yang diinput user.
                $key = periodik_doc_key($item->no_dokumen);
                $dtl = $this->db->select('no_doc, nama, keterangan')->order_by('id', 'asc')
                    ->get_where('tr_pengajuan_rutin_detail', [$key['col'] => $key['val']]);
                $this->trackAuditDbError();
                $keperluan = $this->periodik_keperluan_html($dtl ? $dtl->result() : [], $key['col'] === 'no_item', $keperluan);
            }

            // Format tanggal
            $tanggal_formatted = date('d-M-Y', strtotime($item->tanggal));

            // NO. DOKUMEN: display with tanggal below
            $no_dokumen_html = '<span>' . $item->no_dokumen . '</span><br><small class="text-muted">' . $tanggal_formatted . '</small>';

            // Kategori badge
            // Map refill_pettycash to Refill Pettycash for display
            $display_kategori = $item->kategori;
            if ($item->kategori == 'refill_pettycash') {
                $display_kategori = 'Refill Pettycash';
            } elseif ($item->kategori == 'pengembalian_pph') {
                $display_kategori = 'Pengembalian PPh';
            }

            $badge_class = isset($badge_colors[$display_kategori]) ? $badge_colors[$display_kategori] : (isset($badge_colors[$item->kategori]) ? $badge_colors[$item->kategori] : 'badge-default');
            $kategori_html = '<span class="badge ' . $badge_class . '">' . $display_kategori . '</span>';

            // Nilai (right-aligned formatted)
            $nilai = (!empty($item->nilai_pengajuan)) ? number_format($item->nilai_pengajuan, 0, ',', '.') : '0';
            $nilai_html = '<span style="display:block;text-align:right;">' . $nilai . '</span>';

            // Checkbox - only show for "Belum Dibayar" tab
            if ($tab == 'sudah_dibayar' || $tab == 'menunggu_pembayaran') {
                $checkbox_html = '';
            } else {
                $checked = in_array($item->no_dokumen, $added_docs) ? ' checked' : '';
                $checkbox_html = '<input type="checkbox" class="pilih_data" name="pilih[]" value="' . $item->no_dokumen . '" data-kategori="' . $item->kategori . '"' . $checked . '>';
                $checkbox_html .= '<input type="hidden" name="kategori_' . $item->no_dokumen . '" value="' . $item->kategori . '">';
                $checkbox_html .= '<input type="hidden" name="nilai_pengajuan_' . $item->no_dokumen . '" value="' . $item->nilai_pengajuan . '">';
            }

            // TGL PEMBAYARAN
            if ($tab == 'sudah_dibayar' && !empty($item->tgl_bayar)) {
                // Show actual payment date for "Sudah Dibayar"
                $tgl_pembayaran_html = date('d-M-Y', strtotime($item->tgl_bayar));
            } elseif ($tab == 'menunggu_pembayaran' && !empty($item->tanggal)) {
                // Show previously inputted payment date for "Menunggu Pembayaran"
                $tgl_pembayaran_html = date('d/m/Y', strtotime($item->tanggal));
            } else {
                // Date picker input for "Belum Dibayar"
                $tgl_pembayaran_html = '<input type="text" class="form-control form-control-sm datepicker" name="tanggal_pembayaran_' . $item->no_dokumen . '" placeholder="dd/mm/yyyy" autocomplete="off">';
            }

            // TANGGAL APPROVAL - ambil dari tabel asal masing-masing kategori
            $tanggal_approval = '';
            switch ($item->kategori) {
                case 'Kasbon':
                    $row_approval = $this->db->select('approved_on')->get_where('tr_kasbon', ['no_doc' => $item->no_dokumen])->row();
                    $this->trackAuditDbError();
                    if ($row_approval && !empty($row_approval->approved_on)) {
                        $tanggal_approval = date('d-M-Y', strtotime($row_approval->approved_on));
                    }
                    break;
                case 'Transport':
                    $row_approval = $this->db->select('approved_on')->get_where('tr_transport_req', ['no_doc' => $item->no_dokumen])->row();
                    $this->trackAuditDbError();
                    if ($row_approval && !empty($row_approval->approved_on)) {
                        $tanggal_approval = date('d-M-Y', strtotime($row_approval->approved_on));
                    }
                    break;
                case 'Cash':
                case 'Non-PO':
                    $row_approval = $this->db->select('created_date')->get_where('tr_pr_non_po', ['id' => $item->id])->row();
                    $this->trackAuditDbError();
                    if ($row_approval && !empty($row_approval->created_date)) {
                        $tanggal_approval = date('d-M-Y', strtotime($row_approval->created_date));
                    }
                    break;
                case 'Expense':
                    $row_approval = $this->db->select('approved_on')->get_where('tr_expense', ['no_doc' => $item->no_dokumen])->row();
                    $this->trackAuditDbError();
                    if ($row_approval && !empty($row_approval->approved_on)) {
                        $tanggal_approval = date('d-M-Y', strtotime($row_approval->approved_on));
                    }
                    break;
                case 'Periodik':
                    $row_approval = $this->db->select('approved_date')->get_where('tr_pengajuan_rutin', ['no_doc' => $item->no_dokumen])->row();
                    $this->trackAuditDbError();
                    if ($row_approval && !empty($row_approval->approved_date)) {
                        $tanggal_approval = date('d-M-Y', strtotime($row_approval->approved_date));
                    }
                    break;
                case 'Direct Payment':
                    $row_approval = $this->db->select('created_date')->get_where('tr_direct_payment', ['no_doc' => $item->no_dokumen])->row();
                    $this->trackAuditDbError();
                    if ($row_approval && !empty($row_approval->created_date)) {
                        $tanggal_approval = date('d-M-Y', strtotime($row_approval->created_date));
                    }
                    break;
                case 'refill_pettycash':
                case 'Refill Pettycash':
                case 'Petty Cash':
                    $row_approval = $this->db->select('approved_on')->get_where('tr_pelaporan_petty_cash', ['no_pelaporan' => $item->no_dokumen])->row();
                    $this->trackAuditDbError();
                    if ($row_approval && !empty($row_approval->approved_on)) {
                        $tanggal_approval = date('d-M-Y', strtotime($row_approval->approved_on));
                    }
                    break;
                case 'petty_cash_hutang':
                case 'Petty Cash Hutang':
                    $row_approval = $this->db->select('created_on')->get_where('tr_petty_cash_vuca_sustain', ['no_payment_hutang' => $item->no_dokumen])->row();
                    $this->trackAuditDbError();
                    if ($row_approval && !empty($row_approval->created_on)) {
                        $tanggal_approval = date('d-M-Y', strtotime($row_approval->created_on));
                    }
                    break;
                // Purchase Invoice: kosongkan
                default:
                    $tanggal_approval = '';
                    break;
            }

            $hasil[] = [
                'checkbox'       => $checkbox_html,
                'no'             => $no,
                'no_dokumen'     => $no_dokumen_html . ' ' . $btn_print,
                'diminta_oleh'   => $nmuser,
                'company'        => $company_display,
                'tanggal'        => $tanggal_formatted,
                'keperluan'      => $keperluan,
                'kategori'       => $kategori_html,
                'nilai'          => $nilai_html,
                'tgl_pembayaran' => $tgl_pembayaran_html,
                'tanggal_approval' => $tanggal_approval
            ];
        }

        $auditSummary['queries_ok'] = $this->auditQueriesOk;
        $auditSummary['row_count'] = count($hasil);

        echo json_encode([
            'draw'            => intval($draw),
            'recordsFiltered' => $count_filter,
            'recordsTotal'    => $count_all,
            'data'            => $hasil
        ]);
    }

    public function copy_to_payment(&$auditSummary = null)
    {
        $this->auditQueriesOk = true;
        $auditSummary = array(
            'ok' => false,
            'queries_ok' => false,
            'reason' => 'copy_failure',
            'document_ids' => array(),
            'document_count' => 0,
            'payment_ids' => array(),
            'processed_count' => 0,
        );

        $arr_header = [];
        $arr_detail = [];
        $updateDetail = [];
        $updateExpense = [];
        $arr_update_req_payment = [];
        $documentIds = [];

        $this->db->select('a.*');
        $this->db->from('request_payment a');
        $this->db->join('payment_approve b', 'b.no_doc = a.no_doc', 'left');
        $this->db->where('b.no_doc IS NULL');
        // Pengembalian PPh hanya boleh masuk payment lewat approval PGJ (tr_rp_record/payment_approve), bukan salinan massal ini.
        $this->db->where('a.tipe !=', 'pengembalian_pph');
        $get_request_payment = $this->db->get()->result_array();
        $this->trackAuditDbError();
        if (!$this->auditQueriesOk) {
            $auditSummary['reason'] = 'query_failure';
            return false;
        }

        $no = 0;
        $no2 = 1;
        foreach ($get_request_payment as $item) {
            if (empty($item['no_doc'])) {
                $auditSummary['reason'] = 'invalid_item';
                return false;
            }
            $documentIds[] = (string) $item['no_doc'];
            $auditSummary['document_ids'] = $documentIds;

            $no_coa_bank = explode(' - ', (string) ($item['bank_name'] ?? ''));
            $no_coa_bank = $no_coa_bank[0];

            $kode_bank = '';
            if (!empty($no_coa_bank)) {
                $get_kode_bank = $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $no_coa_bank])->row();
                $this->trackAuditDbError();
                if (!empty($get_kode_bank)) {
                    $kode_bank = $get_kode_bank->kode_bank;
                }
            }

            $Id = $this->generate_id_payment2($kode_bank, $no);
            $this->trackAuditDbError();

            $arr_header[] = [
                'id' => $Id,
                'no_doc' => $item['no_doc'],
                'nama' => $item['nama'] ?? null,
                'tgl_doc' => $item['tgl_doc'] ?? null,
                'keperluan' => $item['keperluan'] ?? null,
                'tipe' => $item['tipe'] ?? null,
                'jumlah' => $item['jumlah'] ?? 0,
                'status' => 1,
                'tanggal' => $item['tanggal'] ?? null,
                'bank_coa' => $item['bank_coa'] ?? null,
                'bank_nilai' => $item['bank_nilai'] ?? 0,
                'bank_admin' => $item['bank_admin'] ?? 0,
                'keterangan' => $item['keterangan'] ?? null,
                'created_by' => $item['created_by'] ?? null,
                'created_on' => $item['created_on'] ?? null,
                'approved_by' => $this->auth->user_name(),
                'approved_on' => date('Y-m-d H:i:s'),
                'pay_by' => $item['pay_by'] ?? null,
                'pay_on' => $item['pay_on'] ?? null,
                'doc_file' => $item['doc_file'] ?? null,
                'doc_file_2' => $item['doc_file_2'] ?? null,
                'bank_id' => $item['bank_id'] ?? null,
                'accnumber' => $item['accnumber'] ?? null,
                'accname' => $item['accname'] ?? null,
                'ids' => $item['ids'] ?? null,
                'no_request' => $item['no_request'] ?? null,
                'app_checker' => $item['app_checker'] ?? null,
                'app_checker_by' => $item['app_checker_by'] ?? null,
                'app_checker_date' => $item['app_checker_date'] ?? null,
                'currency' => $item['currency'] ?? 'IDR',
                'bank_name' => $item['bank_name'] ?? null,
                'admin_bank' => $item['admin_bank'] ?? 0,
                'link_doc' => $item['link_doc'] ?? null,
                'tipe_pph' => $item['tipe_pph'] ?? null,
                'total_pph' => $item['total_pph'] ?? 0
            ];

            $arr_update_req_payment[] = [
                'no_doc' => $item['no_doc'],
                'status' => 2
            ];

            if ($item['tipe'] == 'expense') {
                $get_expense_detail = $this->db->get_where('tr_expense_detail', ['no_doc' => $item['no_doc']])->result_array();
                $this->trackAuditDbError();
                $get_expense = $this->db->get_where('tr_expense', ['no_doc' => $item['no_doc']])->row_array();
                $this->trackAuditDbError();
                if (empty($get_expense)) {
                    $auditSummary['reason'] = $this->auditQueriesOk ? 'missing_source' : 'query_failure';
                    return false;
                }
                $updateExpense[] = [
                    'id'             => $get_expense['id'],
                    'status'         => '3',
                    'modified_by'    => $this->auth->user_name(),
                    'modified_on'    => date("Y-m-d H:i:s"),
                ];

                foreach ($get_expense_detail as $item_expense) {
                    $id_detail = $this->generate_id_detail($no2);
                    $this->trackAuditDbError();

                    if (!empty($item_expense['kasbon']) && $item_expense['kasbon'] > 0) {
                        $harga = ($item_expense['kasbon'] * -1);
                        $total = ($item_expense['kasbon'] * -1);
                    } else {
                        $harga = $item_expense['harga'];
                        $total = $item_expense['total_harga'];
                    }

                    $arr_detail[]         = [
                        'id'             => $id_detail,
                        'payment_id'     => $Id,
                        'no_doc'         => $item_expense['no_doc'],
                        'tgl_doc'         => $item_expense['tanggal'],
                        'deskripsi'     => $item_expense['deskripsi'],
                        'qty'             => $item_expense['qty'],
                        'harga'         => $harga,
                        'total'         => $total,
                        'keterangan'     => $item_expense['keterangan'],
                        'doc_file'         => $item_expense['doc_file'],
                        'coa'             => $item_expense['coa'],
                        'created_by'     => $this->auth->user_name(),
                        'created_on'     => date("Y-m-d h:i:s"),
                    ];

                    $updateDetail[] = [
                        'id'             => $item_expense['id'],
                        'status'         => '2',
                        'modified_by'     => $this->auth->user_name(),
                        'modified_on'     => date("Y-m-d h:i:s"),
                    ];

                    $no2++;
                }

                // PPN ikut dirinci agar totalnya sama dengan nominal yang dibayar (Realisasi + PPN, ER-R-11).
                // PPh tidak ikut: dipotong dari vendor dan dibayar perusahaan manual, bukan ke karyawan.
                $extra = [];
                if (!empty($get_expense['nilai_ppn']) && $get_expense['nilai_ppn'] > 0) {
                    $extra['PPN'] = $get_expense['nilai_ppn'];
                }
                foreach ($extra as $label => $amount) {
                    $id_detail = $this->generate_id_detail($no2);
                    $this->trackAuditDbError();
                    $arr_detail[] = [
                        'id'         => $id_detail,
                        'payment_id' => $Id,
                        'no_doc'     => $get_expense['no_doc'],
                        'tgl_doc'    => $get_expense['tgl_doc'],
                        'deskripsi'  => $label,
                        'qty'        => 1,
                        'harga'      => $amount,
                        'total'      => $amount,
                        'keterangan' => $label,
                        'doc_file'   => '',
                        'coa'        => '',
                        'created_by' => $this->auth->user_name(),
                        'created_on' => date("Y-m-d h:i:s"),
                    ];
                    $no2++;
                }
            }

            if ($item['tipe'] == 'kasbon') {
                $Id = $this->generate_id_payment2($kode_bank, $no);
                $this->trackAuditDbError();

                $dtl                 = $this->db->get_where('tr_kasbon', ['no_doc' => $item['no_doc']])->row();
                $this->trackAuditDbError();
                if (empty($dtl)) {
                    $auditSummary['reason'] = $this->auditQueriesOk ? 'missing_source' : 'query_failure';
                    return false;
                }

                if (isset($dtl->kurang_bayar) && $dtl->kurang_bayar != null) {
                    $nilai = $dtl->kurang_bayar;
                } else {
                    $nilai = $dtl->jumlah_kasbon;
                }

                $id_detail = $this->generate_id_detail($no2);
                $this->trackAuditDbError();

                $arr_detail[]         = [
                    'id'             => $id_detail,
                    'payment_id'     => $Id,
                    'no_doc'         => $dtl->no_doc,
                    'tgl_doc'         => $dtl->tgl_doc,
                    'deskripsi'     => $dtl->keperluan,
                    'qty'             => '1',
                    'harga'         => $nilai,
                    'total'         => $nilai,
                    'keterangan'     => $dtl->keperluan,
                    'doc_file'         => $dtl->doc_file,
                    'coa'             => $dtl->coa,
                    'created_by'     => $this->auth->user_name(),
                    'created_on'     => date("Y-m-d h:i:s"),
                ];
                $updateDetail[] = [
                    'id'             => $dtl->id,
                    'status'         => '3',
                    'modified_by'     => $this->auth->user_name(),
                    'modified_on'     => date("Y-m-d h:i:s"),
                ];

                $no2++;
            }

            if ($item['tipe'] == 'transportasi') {
                $id_detail = $this->generate_id_detail($no2);
                $this->trackAuditDbError();

                $dtl                 = $this->db->get_where('tr_transport', ['no_doc' => $item['no_doc']])->row();
                $this->trackAuditDbError();
                if (empty($dtl)) {
                    $auditSummary['reason'] = $this->auditQueriesOk ? 'missing_source' : 'query_failure';
                    return false;
                }

                $arr_keperluan = [];
                $this->db->select('a.keperluan');
                $this->db->from('tr_transport a');
                $this->db->where('a.no_doc', $item['no_doc']);
                $this->db->group_by('a.keperluan');
                $get_keperluan = $this->db->get()->result_array();
                $this->trackAuditDbError();

                foreach ($get_keperluan as $itemm) {
                    $arr_keperluan[] = $itemm['keperluan'];
                }

                $keperluan = implode(', ', $arr_keperluan);

                $arr_detail[]         = [
                    'id'             => $id_detail,
                    'payment_id'     => $Id,
                    'no_doc'         => $dtl->no_req,
                    'tgl_doc'         => $dtl->tgl_doc,
                    'deskripsi'     => $keperluan,
                    'qty'             => '1',
                    'harga'         => $dtl->jumlah_kasbon,
                    'total'         => $dtl->jumlah_kasbon,
                    'keterangan'     => $keperluan,
                    'doc_file'         => $dtl->doc_file,
                    'coa'             => null,
                    'created_by'     => $this->auth->user_name(),
                    'created_on'     => date("Y-m-d h:i:s"),
                ];

                $updateDetail[] = [
                    'id'             => $dtl->id,
                    'status'         => '2',
                    'modified_by'     => $this->auth->user_name(),
                    'modified_on'     => date("Y-m-d h:i:s"),
                ];

                $no2++;
            }

            if ($item['tipe'] == 'nonpo') {
                $dtl_get = $this->db->get_where('tr_non_po_detail', ['no_doc' => $item['no_doc']])->result();
                $this->trackAuditDbError();
                if (empty($dtl_get)) {
                    $auditSummary['reason'] = $this->auditQueriesOk ? 'missing_source' : 'query_failure';
                    return false;
                }

                foreach ($dtl_get as $dtl) {
                    $id_detail = $this->generate_id_detail($no2);
                    $this->trackAuditDbError();
                    $arr_detail[]         = [
                        'id'             => $id_detail,
                        'payment_id'     => $Id,
                        'no_doc'         => $dtl->no_doc,
                        'tgl_doc'         => $dtl->tgl_pr,
                        'deskripsi'     => $dtl->deskripsi,
                        'qty'             => '1',
                        'harga'         => $dtl->nilai_satuan_request,
                        'total'         => $dtl->total_request,
                        'keterangan'     => $dtl->keterangan,
                        'coa'             => null,
                        'created_by'     => $this->auth->user_name(),
                        'created_on'     => date("Y-m-d h:i:s"),
                    ];

                    $updateDetail[] = [
                        'id'             => $dtl->id,
                        'status'         => '1',
                        'modified_by'     => $this->auth->user_name(),
                        'modified_on'     => date("Y-m-d h:i:s"),
                    ];

                    $no2++;
                }
            }

            if ($item['tipe'] == 'periodik') {
                $dtl_get                 = $this->db->get_where('tr_pengajuan_rutin_detail', ['no_doc' => $item['no_doc']])->result_array();
                $this->trackAuditDbError();
                if (empty($dtl_get)) {
                    $auditSummary['reason'] = $this->auditQueriesOk ? 'missing_source' : 'query_failure';
                    return false;
                }

                foreach ($dtl_get as $dtl) {
                    $id_detail = $this->generate_id_detail($no2);
                    $this->trackAuditDbError();
                    $arr_detail[]         = [
                        'id'             => $id_detail,
                        'payment_id'     => $Id,
                        'no_doc'         => $dtl['no_doc'],
                        'tgl_doc'         => $dtl['tanggal'],
                        'deskripsi'     => $dtl['keterangan'],
                        'qty'             => '1',
                        'harga'         => $dtl['nilai'],
                        'total'         => $dtl['nilai'],
                        'keterangan'     => $dtl['keterangan'],
                        'doc_file'         => $dtl['doc_file'],
                        'coa'             => $dtl['coa'],
                        'created_by'     => $this->auth->user_name(),
                        'created_on'     => date("Y-m-d h:i:s"),
                    ];

                    $updateDetail[] = [
                        'id'             => $dtl['id'],
                        'status'         => '1',
                        'modified_by'     => $this->auth->user_name(),
                        'modified_on'     => date("Y-m-d h:i:s"),
                    ];
                    $no2++;
                }
            }

            if ($item['tipe'] == 'direct_payment') {
                $id_detail = $this->generate_id_detail($no2);
                $this->trackAuditDbError();

                $dtl = $this->db->get_where('tr_direct_payment', ['no_doc' => $item['no_doc']])->row();
                $this->trackAuditDbError();
                if (empty($dtl)) {
                    $auditSummary['reason'] = $this->auditQueriesOk ? 'missing_source' : 'query_failure';
                    return false;
                }

                $arr_detail[] = [
                    'id'         => $id_detail,
                    'payment_id' => $Id,
                    'no_doc'     => $dtl->no_doc,
                    'tgl_doc'    => $dtl->tgl_doc,
                    'deskripsi'  => $dtl->deskripsi,
                    'qty'        => '1',
                    'harga'      => $dtl->grand_total,
                    'total'      => $dtl->grand_total,
                    'keterangan' => $dtl->deskripsi,
                    'doc_file'   => '',
                    'coa'        => '',
                    'created_by' => $this->auth->user_name(),
                    'created_on' => date("Y-m-d H:i:s"),
                ];

                $no2++;
            }

            if (!$this->auditQueriesOk) {
                $auditSummary['reason'] = 'query_failure';
                return false;
            }

            $no++;
        }

        if ($this->db->trans_begin() === false) {
            $auditSummary['reason'] = 'trans_begin_failure';
            return false;
        }

        $writeOk = true;
        if (!empty($arr_header)) {
            $writeOk = (bool) $this->db->insert_batch('payment_approve', $arr_header) && $writeOk;
        }

        if (!empty($arr_detail)) {
            $writeOk = (bool) $this->db->insert_batch('payment_approve_details', $arr_detail) && $writeOk;
        }

        if (!empty($updateExpense)) {
            $writeOk = (bool) $this->db->update_batch('tr_expense', $updateExpense, 'id') && $writeOk;
        }

        if (!empty($updateDetail)) {
            $writeOk = (bool) $this->db->update_batch('tr_expense_detail', $updateDetail, 'id') && $writeOk;
        }

        if (!empty($arr_update_req_payment)) {
            $writeOk = (bool) $this->db->update_batch('request_payment', $arr_update_req_payment, 'no_doc') && $writeOk;
        }

        if (!$writeOk || !$this->auditQueriesOk || $this->db->trans_status() === false) {
            $this->db->trans_rollback();
            $auditSummary['reason'] = !$writeOk ? 'write_failure' : 'transaction_failure';
            return false;
        }

        if ($this->db->trans_commit() === false) {
            $this->db->trans_rollback();
            $auditSummary['reason'] = 'trans_commit_failure';
            return false;
        }

        $auditSummary['ok'] = true;
        $auditSummary['queries_ok'] = $this->auditQueriesOk;
        $auditSummary['outcome'] = !empty($get_request_payment) ? 'copied' : 'empty_selection';
        $auditSummary['reason'] = null;
        $auditSummary['document_ids'] = array_slice($documentIds, 0, 100);
        $auditSummary['document_count'] = count($documentIds);
        $auditSummary['payment_ids'] = array_slice(array_values(array_unique(array_column($arr_header, 'id'))), 0, 100);
        $auditSummary['processed_count'] = count($get_request_payment);
        return true;
    }

    public function get_payment_paid()
    {
        $get_payment_approve = $this->db->select('id, id_payment, no_doc, created_by, created_by as by_pay, DATE_FORMAT(created_on, "%d %M %Y") as tgl_pengajuan, IF(created_on IS NULL, "", DATE_FORMAT(tgl_bayar, "%d %M %Y")) as tgl_pembayaran')->get_where('payment_approve', ['tgl_bayar <>' => null])->result();

        $list_tgl_pengajuan_pembayaran = [];
        foreach ($get_payment_approve as $item_payment) {
            $list_tgl_pengajuan_pembayaran[$item_payment->no_doc] = [
                'no_payment' => !empty($item_payment->id_payment) ? $item_payment->id_payment : $item_payment->id,
                'diajukan_oleh' => $item_payment->created_by,
                'dibayar_oleh' => $item_payment->by_pay,
                'tgl_pengajuan' => $item_payment->tgl_pengajuan,
                'tgl_pembayaran' => $item_payment->tgl_pembayaran
            ];
        }

        return $list_tgl_pengajuan_pembayaran;
    }

    public function list_added_req_payment(&$auditSummary = null)
    {
        $this->auditQueriesOk = true;
        $auditSummary = array('queries_ok' => true, 'row_count' => 0);
        $this->db->select('a.*');
        $this->db->from('tr_added_req_payment a');
        $query = $this->db->get();
        $this->trackAuditDbError();
        $get_list = $query ? $query->result() : [];
        $auditSummary['queries_ok'] = $this->auditQueriesOk;
        $auditSummary['row_count'] = count($get_list);

        return $get_list;
    }

    public function list_all_request_payment($filters = [], &$auditSummary = null)
    {
        $this->auditQueriesOk = true;
        $auditSummary = array('queries_ok' => true, 'row_count' => 0);
        $company_id = isset($filters['company_id']) ? $filters['company_id'] : null;
        $date_from  = isset($filters['date_from']) ? $filters['date_from'] : null;
        $date_to    = isset($filters['date_to']) ? $filters['date_to'] : null;
        $kategori   = isset($filters['kategori']) ? $filters['kategori'] : null;

        $this->db->select('a.*, d.id as id_company, c.id as department_id');
        $this->db->from('v_request_payment a');

        // JOIN for company filter
        $this->db->join('users b', 'b.username = a.request_by', 'left');
        $this->db->join('departments c', 'c.id = b.department_id', 'left');
        $this->db->join('hris_companies d', 'd.id = c.company_id', 'left');

        // JOIN payment_approve for tgl_bayar
        $this->db->join('(SELECT no_doc, MAX(tgl_bayar) as tgl_bayar FROM payment_approve GROUP BY no_doc) pa', 'pa.no_doc = a.no_dokumen', 'left');

        // Export only "Belum Dibayar" data (status = 1)
        $this->db->where('a.status', '1');

        // Apply date range filter if provided
        if (!empty($date_from) && !empty($date_to)) {
            $this->db->where('a.tanggal >=', $date_from);
            $this->db->where('a.tanggal <=', $date_to);
        }

        // Apply kategori filter if non-null
        if (!empty($kategori)) {
            $this->db->where('a.kategori', $kategori);
        }

        // Apply company filter if non-null
        if (!empty($company_id)) {
            $this->_apply_company_filter($company_id);
        }

        $this->db->order_by('a.tanggal', 'desc');
        $query = $this->db->get();
        $this->trackAuditDbError();
        $get_data = $query ? $query->result() : [];
        $auditSummary['queries_ok'] = $this->auditQueriesOk;
        $auditSummary['row_count'] = count($get_data);

        return $get_data;
    }

    /**
     * Get summary cards aggregates based on active filters.
     * Queries v_request_payment with LEFT JOIN to request_payment (only "Belum Dibayar" records).
     *
     * @param array $filters Associative array with keys: company_id, date_from, date_to, kategori
     * @return array Associative array with keys: total_pengajuan, total_nilai, total_cash, total_kasbon
     */
    public function get_summary_cards($filters = [], &$auditSummary = null)
    {
        $this->auditQueriesOk = true;
        $auditSummary = array('queries_ok' => true, 'row_count' => 0, 'total_nilai' => 0.0);
        $company_id = isset($filters['company_id']) ? $filters['company_id'] : null;
        $date_from  = isset($filters['date_from']) && !empty($filters['date_from']) ? $filters['date_from'] : date('Y') . '-01-01';
        $date_to    = isset($filters['date_to']) && !empty($filters['date_to']) ? $filters['date_to'] : date('Y-m-d');
        $kategori   = isset($filters['kategori']) ? $filters['kategori'] : null;

        $this->db->select('
            COUNT(*) as total_pengajuan,
            IFNULL(SUM(a.nilai_pengajuan), 0) as total_nilai,
            IFNULL(SUM(CASE WHEN a.kategori = "Cash" THEN a.nilai_pengajuan ELSE 0 END), 0) as total_cash,
            IFNULL(SUM(CASE WHEN a.kategori = "Kasbon" THEN a.nilai_pengajuan ELSE 0 END), 0) as total_kasbon,
            IFNULL(SUM(CASE WHEN a.kategori = "Expense" THEN a.nilai_pengajuan ELSE 0 END), 0) as total_expense,
            IFNULL(SUM(CASE WHEN a.kategori = "Periodik" THEN a.nilai_pengajuan ELSE 0 END), 0) as total_periodik,
            IFNULL(SUM(CASE WHEN a.kategori = "Transport" THEN a.nilai_pengajuan ELSE 0 END), 0) as total_transport,
            IFNULL(SUM(CASE WHEN a.kategori = "Petty Cash Hutang" THEN a.nilai_pengajuan ELSE 0 END), 0) as total_petty_cash
        ');
        $this->db->from('v_request_payment a');

        // JOIN for company filter
        $this->db->join('users b', 'b.username = a.request_by', 'left');
        $this->db->join('departments c', 'c.id = b.department_id', 'left');
        $this->db->join('hris_companies d', 'd.id = c.company_id', 'left');

        // Filter only "Belum Dibayar" records (status = 1)
        $this->db->where('a.status', '1');

        // Apply date range filter
        $this->db->where('a.tanggal >=', $date_from);
        $this->db->where('a.tanggal <=', $date_to);

        // Apply kategori filter if non-null
        if (!empty($kategori)) {
            $this->db->where('a.kategori', $kategori);
        }

        // Apply company filter if non-null
        if (!empty($company_id)) {
            $this->_apply_company_filter($company_id);
        }

        $query = $this->db->get();
        $this->trackAuditDbError();
        $result = $query ? $query->row() : null;
        $auditSummary['queries_ok'] = $this->auditQueriesOk;
        $auditSummary['row_count'] = (int) ($result ? $result->total_pengajuan : 0);
        $auditSummary['total_nilai'] = (float) ($result ? $result->total_nilai : 0);

        return [
            'total_pengajuan' => (int) ($result ? $result->total_pengajuan : 0),
            'total_nilai'     => (float) ($result ? $result->total_nilai : 0),
            'total_cash'      => (float) ($result ? $result->total_cash : 0),
            'total_kasbon'    => (float) ($result ? $result->total_kasbon : 0),
            'total_expense'   => (float) ($result ? $result->total_expense : 0),
            'total_periodik'  => (float) ($result ? $result->total_periodik : 0),
            'total_transport' => (float) ($result ? $result->total_transport : 0),
            'total_petty_cash' => (float) ($result ? $result->total_petty_cash : 0),
        ];
    }

    /**
     * Get payment_approve lookup data keyed by no_doc.
     * Returns the most recent record per no_doc (by approved_on DESC).
     *
     * @return array Associative array keyed by no_doc containing approved_on and tgl_bayar
     */
    public function get_payment_approve_lookup()
    {
        $this->db->select('no_doc, approved_on, tgl_bayar');
        $this->db->from('payment_approve');
        $this->db->order_by('approved_on', 'DESC');
        $results = $this->db->get()->result();

        $lookup = [];
        foreach ($results as $row) {
            // Keep only the first occurrence (most recent) per no_doc
            if (!isset($lookup[$row->no_doc])) {
                $lookup[$row->no_doc] = [
                    'approved_on' => $row->approved_on,
                    'tgl_bayar'   => $row->tgl_bayar
                ];
            }
        }

        return $lookup;
    }

    /**
     * Get list of companies for COMPANY filter dropdown.
     * Queries db_consultant_new.kons_tr_company for mapped companies (IDs 7, 3, 4).
     *
     * @return array Result set with id and nama columns, ordered by nama ASC
     */
    /**
     * Server-side DataTables query for payment_list
     */
    public function get_server_side_payment_list()
    {
        $post = $this->input->post();

        $draw   = isset($post['draw']) ? intval($post['draw']) : 0;
        $length = isset($post['length']) ? intval($post['length']) : 10;
        $start  = isset($post['start']) ? intval($post['start']) : 0;
        $search = isset($post['search']['value']) ? trim($post['search']['value']) : '';
        $order  = isset($post['order']) ? $post['order'] : [];

        $tgl_from = isset($post['tgl_from']) ? trim($post['tgl_from']) : '';
        $tgl_to   = isset($post['tgl_to']) ? trim($post['tgl_to']) : '';
        $tipe     = isset($post['tipe']) ? trim($post['tipe']) : '';
        $status   = isset($post['status']) ? trim($post['status']) : '';

        // Base Union Subquery with all relevant document fields
        $subquery = "
            SELECT 
                a.id as ids, 
                a.no_doc, 
                a.nama, 
                a.tgl_doc, 
                'Transportasi' as keperluan, 
                'transportasi' as tipe, 
                a.jumlah_expense as jumlah, 
                null as kurang_bayar, 
                null as id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_transport_req a 
            
            UNION ALL
            
            SELECT 
                k.id as ids, 
                k.no_doc, 
                k.nama, 
                k.tgl_doc, 
                k.keperluan, 
                'kasbon' as tipe, 
                k.jumlah_kasbon as jumlah, 
                k.kurang_bayar, 
                null as id_kasbon,
                k.no_kasbon_consultant,
                k.id_pr,
                k.tipe_pr
            FROM tr_kasbon k
            
            UNION ALL
            
            SELECT 
                e.id as ids, 
                e.no_doc, 
                e.nama, 
                e.tgl_doc, 
                e.informasi as keperluan, 
                'expense' as tipe, 
                e.jumlah, 
                e.kurang_bayar, 
                e.id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_expense e 
            WHERE (e.jumlah >= 0 OR (e.id_kasbon IS NOT NULL AND e.kurang_bayar IS NOT NULL AND e.kurang_bayar > 0 AND e.status = 2))
            
            UNION ALL
            
            SELECT 
                b.id as ids, 
                a.no_doc, 
                c.nm_lengkap as nama, 
                a.tanggal_doc as tgl_doc, 
                b.nama as keperluan, 
                'periodik' as tipe, 
                b.nilai as jumlah, 
                null as kurang_bayar, 
                null as id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_pengajuan_rutin a 
            JOIN tr_pengajuan_rutin_detail b ON a.no_doc = b.no_doc 
            LEFT JOIN users c ON a.created_by = c.id_user

            UNION ALL

            SELECT 
                dp.ids, 
                dp.no_doc, 
                u_dp.nm_lengkap as nama, 
                dp.tgl_doc, 
                dp.deskripsi as keperluan, 
                'direct_payment' as tipe, 
                dp.grand_total as jumlah, 
                null as kurang_bayar, 
                null as id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_direct_payment dp
            LEFT JOIN users u_dp ON u_dp.id_user = dp.created_by

            UNION ALL

            SELECT 
                np.id as ids, 
                np.no_doc, 
                np.pic as nama, 
                np.tanggal_doc as tgl_doc, 
                np.info as keperluan, 
                'nonpo' as tipe, 
                np.nilai_request as jumlah, 
                null as kurang_bayar, 
                null as id_kasbon,
                null as no_kasbon_consultant,
                null as id_pr,
                null as tipe_pr
            FROM tr_non_po_header np
        " . $this->payment_list_extra_union();

        // Query builder on top of subquery with joins to payment_approve & payment_paid
        $where_clauses = ["1=1"];

        if (!empty($tgl_from) && !empty($tgl_to)) {
            $where_clauses[] = "doc.tgl_doc >= " . $this->db->escape($tgl_from) . " AND doc.tgl_doc <= " . $this->db->escape($tgl_to);
        } elseif (!empty($tgl_from)) {
            $where_clauses[] = "doc.tgl_doc >= " . $this->db->escape($tgl_from);
        } elseif (!empty($tgl_to)) {
            $where_clauses[] = "doc.tgl_doc <= " . $this->db->escape($tgl_to);
        }

        if (!empty($tipe)) {
            $where_clauses[] = "doc.tipe = " . $this->db->escape($tipe);
        }

        if ($status === 'paid') {
            $where_clauses[] = "(pa.tgl_bayar IS NOT NULL OR pa.status = 2 OR (pa.id_payment IS NOT NULL AND pa.id_payment <> ''))";
        } elseif ($status === 'open') {
            $where_clauses[] = "(pa.id IS NULL OR (pa.tgl_bayar IS NULL AND (pa.status IS NULL OR pa.status <> 2) AND (pa.id_payment IS NULL OR pa.id_payment = '')))";
        }

        $base_where = implode(" AND ", $where_clauses);

        // Count Total before search filter
        $sql_total = "SELECT COUNT(*) as total FROM ({$subquery}) as doc LEFT JOIN payment_approve pa ON pa.no_doc = doc.no_doc LEFT JOIN tr_payment_paid pp ON pp.id = pa.id_payment LEFT JOIN users u_pay ON u_pay.id_user = pp.created_by WHERE {$base_where}";
        $recordsTotal = (int) $this->db->query($sql_total)->row()->total;

        // Search Filter
        $search_where = "";
        if (!empty($search)) {
            $escaped_search = $this->db->escape_like_str($search);
            $search_where = " AND (
                doc.no_doc LIKE '%{$escaped_search}%' OR
                doc.no_kasbon_consultant LIKE '%{$escaped_search}%' OR
                pa.id_payment LIKE '%{$escaped_search}%' OR
                doc.nama LIKE '%{$escaped_search}%' OR
                doc.keperluan LIKE '%{$escaped_search}%' OR
                doc.tipe LIKE '%{$escaped_search}%' OR
                pa.created_by LIKE '%{$escaped_search}%' OR
                u_pay.nm_lengkap LIKE '%{$escaped_search}%'
            )";
        }

        $final_where = $base_where . $search_where;

        // Count Filtered
        $sql_filtered = "SELECT COUNT(*) as total FROM ({$subquery}) as doc LEFT JOIN payment_approve pa ON pa.no_doc = doc.no_doc LEFT JOIN tr_payment_paid pp ON pp.id = pa.id_payment LEFT JOIN users u_pay ON u_pay.id_user = pp.created_by WHERE {$final_where}";
        $recordsFiltered = (int) $this->db->query($sql_filtered)->row()->total;

        // Sorting mapping
        $sort_cols = [
            1 => 'doc.no_doc',
            2 => 'pa.id_payment',
            3 => 'doc.nama',
            4 => 'doc.tgl_doc',
            5 => 'doc.keperluan',
            6 => 'doc.tipe',
            7 => 'doc.jumlah',
            8 => 'pa.created_by',
            9 => 'pa.created_on',
            10 => 'u_pay.nm_lengkap',
            11 => 'pp.created_on',
            12 => 'pa.tgl_bayar'
        ];

        $order_by = "ORDER BY doc.tgl_doc DESC, doc.ids DESC";
        if (!empty($order) && isset($sort_cols[$order[0]['column']])) {
            $dir = (strtolower($order[0]['dir']) === 'asc') ? 'ASC' : 'DESC';
            $order_by = "ORDER BY " . $sort_cols[$order[0]['column']] . " " . $dir;
        }

        // Limit & Pagination
        $limit_clause = "";
        if ($length != -1) {
            $limit_clause = "LIMIT " . intval($start) . ", " . intval($length);
        }

        $sql_data = "
            SELECT 
                doc.*,
                pa.id as pa_id,
                pa.id_payment as pa_id_payment,
                pa.created_by as pa_diajukan_oleh,
                pa.created_on as pa_tgl_pengajuan,
                pa.tgl_bayar as pa_tgl_bayar,
                u_pay.nm_lengkap as dibayar_oleh_nama,
                pp.created_on as tgl_pembayaran_paid
            FROM ({$subquery}) as doc
            LEFT JOIN payment_approve pa ON pa.no_doc = doc.no_doc
            LEFT JOIN tr_payment_paid pp ON pp.id = pa.id_payment
            LEFT JOIN users u_pay ON u_pay.id_user = pp.created_by
            WHERE {$final_where}
            {$order_by}
            {$limit_clause}
        ";

        $query_data = $this->db->query($sql_data)->result();

        $hasil = [];
        $no = $start;
        foreach ($query_data as $row) {
            $no++;

            $display_no_doc = $row->no_doc;
            $display_nama   = $row->nama;

            if ($row->tipe == 'kasbon') {
                if (!empty($row->no_kasbon_consultant)) {
                    $display_no_doc = $row->no_kasbon_consultant;
                }

                if (!empty($row->id_pr)) {
                    if ($row->tipe_pr == 'pr departemen') {
                        $pr_creator = $this->db->select('b.nm_lengkap')
                            ->from('rutin_non_planning_header a')
                            ->join('users b', 'b.id_user = a.created_by')
                            ->where('a.no_pr', $row->id_pr)
                            ->get()->row();
                        if (!empty($pr_creator)) $display_nama = $pr_creator->nm_lengkap;
                    } elseif ($row->tipe_pr == 'pr stok') {
                        $pr_creator = $this->db->select('b.nm_lengkap')
                            ->from('material_planning_base_on_produksi a')
                            ->join('users b', 'b.id_user = a.created_by')
                            ->where('a.no_pr', $row->id_pr)
                            ->get()->row();
                        if (!empty($pr_creator)) $display_nama = $pr_creator->nm_lengkap;
                    } elseif ($row->tipe_pr == 'pr asset') {
                        $pr_creator = $this->db->select('b.nm_lengkap')
                            ->from('tran_pr_header a')
                            ->join('users b', 'b.id_user = a.created_by')
                            ->where('a.no_pr', $row->id_pr)
                            ->get()->row();
                        if (!empty($pr_creator)) $display_nama = $pr_creator->nm_lengkap;
                    }
                }
            }

            // Calculation for nilai pengajuan
            $nilai_pengajuan = $row->jumlah;
            if ($row->tipe == 'expense' && !empty($row->id_kasbon) && $row->kurang_bayar > 0) {
                $nilai_pengajuan = $row->kurang_bayar;
            }

            // Payment voucher number
            $no_payment = !empty($row->pa_id_payment) ? $row->pa_id_payment : '-';

            // Status Badge
            $is_paid = (!empty($row->pa_tgl_bayar));
            $status_badge = $is_paid 
                ? '<span class="badge bg-green text-light" style="font-size: 11px; padding: 5px 8px; border-radius: 6px;">Paid</span>' 
                : '<span class="badge bg-blue" style="font-size: 11px; padding: 5px 8px; border-radius: 6px;">Open</span>';

            $tgl_pengajuan_fmt = !empty($row->pa_tgl_pengajuan) ? date('d F Y', strtotime($row->pa_tgl_pengajuan)) : '-';
            $tgl_bayar_fmt = !empty($row->tgl_pembayaran_paid) ? date('d F Y', strtotime($row->tgl_pembayaran_paid)) : (!empty($row->pa_tgl_bayar) ? date('d F Y', strtotime($row->pa_tgl_bayar)) : '-');

            $hasil[] = [
                'no'               => $no,
                'no_doc'           => $display_no_doc,
                'no_payment'       => $no_payment,
                'nama'             => $display_nama,
                'tgl_doc'          => !empty($row->tgl_doc) ? date('d F Y', strtotime($row->tgl_doc)) : '-',
                'keperluan'        => $row->keperluan,
                'tipe'             => $this->payment_list_tipe_label($row->tipe),
                'nilai_pengajuan'  => number_format($nilai_pengajuan, 2),
                'diajukan_oleh'    => !empty($row->pa_diajukan_oleh) ? $row->pa_diajukan_oleh : '-',
                'tgl_pengajuan'    => $tgl_pengajuan_fmt,
                'dibayar_oleh'     => !empty($row->dibayar_oleh_nama) ? $row->dibayar_oleh_nama : '-',
                'tgl_pembayaran'   => $tgl_bayar_fmt,
                'status'           => $status_badge
            ];
        }

        echo json_encode([
            'draw'            => $draw,
            'recordsTotal'    => intval($recordsTotal),
            'recordsFiltered' => intval($recordsFiltered),
            'data'            => $hasil
        ]);
    }

    /**
     * Get list of companies for COMPANY filter dropdown.
     * Queries db_consultant_new.kons_tr_company for mapped companies (IDs 7, 3, 4).
     *
     * @return array Result set with id and nama columns, ordered by nama ASC
     */
    public function get_companies_list()
    {
        return array_map(function ($g) { return (object) ['id' => $g['id'], 'nama' => $g['nm_company']]; }, Piutang_aging::company_options());
    }

    /* =====================================================================
     * ALUR BARU: Request Payment - Approval - Record (FSD 2026-09)
     * Tabel: tr_rp_pengajuan_h / tr_rp_pengajuan_d / tr_rp_record / tr_rp_reject_log
     * ===================================================================== */

    /**
     * Map hris_companies.id -> kons_tr_company.id (sesuai logika index existing).
     */
    public static function company_map()
    {
        return ['COM003' => '7', 'COM006' => '3', 'COM012' => '4'];
    }

    /**
     * Lookup nama company dari kons_tr_company (id 1/3/4/6/7) => nm_company.
     */
    public function get_company_names_lookup()
    {
        $names = [];
        $q = $this->db->query("SELECT id, nm_company as nama FROM " . DBCNL . ".kons_tr_company WHERE id IN ('1','3','4','6','7') ORDER BY nm_company ASC");
        $this->trackAuditDbError();
        if ($q) {
            foreach ($q->result() as $c) {
                $names[$c->id] = $c->nama;
            }
        }
        return $names;
    }

    /**
     * Derive company (kons_tr_company.nm_company) dari daftar no_dokumen v_request_payment.
     * Menggunakan resolve_row_company() sehingga konsisten dengan tampilan index & aturan consultant.
     *
     * @param array $no_dokumen_list
     * @return array assoc [no_dokumen => ['company_id' => kons id|null, 'company_nama' => string|null]]
     */
    public function derive_company_for_docs($no_dokumen_list)
    {
        $out = [];
        if (empty($no_dokumen_list)) {
            return $out;
        }

        $this->db->select('a.no_dokumen, a.kategori, a.request_by, b.department_id, d.id as hris_company_id');
        $this->db->from('v_request_payment a');
        $this->db->join('users b', 'b.username = a.request_by', 'left');
        $this->db->join('departments c', 'c.id = b.department_id', 'left');
        $this->db->join('hris_companies d', 'd.id = c.company_id', 'left');
        $this->db->where_in('a.no_dokumen', $no_dokumen_list);
        $rows = $this->db->get()->result();

        foreach ($rows as $r) {
            $comp = $this->resolve_row_company($r);
            $out[$r->no_dokumen] = [
                'company_id'   => $comp['company_id'],
                'company_nama' => $comp['company_nama'],
            ];
        }
        return $out;
    }

    /**
     * Hitung pajak & nilai dibayarkan (server-side, pembulatan ke atas / ceiling).
     *  PPN   = ceil(DPP * 0.11)  ditambahkan (jika flag_ppn)
     *  PPH23 = ceil(DPP * 0.02)  dipotong    (jika flag_pph23)
     *  PPH21 = ceil(DPP * 0.025) dipotong    (jika flag_pph21)
     *  PPH21 & PPH23 eksklusif (pph21 diprioritaskan bila somehow keduanya true).
     *  Admin  = nominal {0,2500,6500} dipotong.
     *  Dibayarkan = (DPP + PPN) - PPH - Admin.
     *
     * @return array ['nilai_ppn','nilai_pph','admin','dibayarkan']
     */
    public function calc_tax($dpp, $flag_ppn, $flag_pph23, $flag_pph21, $admin)
    {
        $dpp   = (float) $dpp;
        $admin = (int) $admin;
        // whitelist admin fee
        if (!in_array($admin, [0, 2500, 6500], true)) {
            $admin = 0;
        }

        $nilai_ppn = $flag_ppn ? (float) ceil($dpp * 0.11) : 0.0;

        $nilai_pph = 0.0;
        if ($flag_pph21) {
            $nilai_pph = (float) ceil($dpp * 0.025);
        } elseif ($flag_pph23) {
            $nilai_pph = (float) ceil($dpp * 0.02);
        }

        $dibayarkan = ($dpp + $nilai_ppn) - $nilai_pph - $admin;

        return [
            'nilai_ppn'  => $nilai_ppn,
            'nilai_pph'  => $nilai_pph,
            'admin'      => $admin,
            'dibayarkan' => $dibayarkan,
        ];
    }

    /**
     * Daftar no_dokumen yang sedang "terkunci" oleh batch:
     * - batch pending (semua itemnya), ATAU
     * - batch done tapi item-nya di-approve (sudah masuk Record).
     * Dokumen yang di-reject (batch done, decision rejected) TIDAK terkunci -> muncul lagi.
     *
     * @return array daftar no_dokumen (string)
     */
    public function get_locked_docs()
    {
        $sql = "SELECT DISTINCT d.no_dokumen
                FROM tr_rp_pengajuan_d d
                JOIN tr_rp_pengajuan_h h ON h.id = d.id_pengajuan
                WHERE h.deleted = 0
                  AND (h.status = 'pending' OR (h.status = 'done' AND d.decision = 'approved'))";
        $rows = $this->db->query($sql)->result();
        $out = [];
        foreach ($rows as $r) {
            $out[] = $r->no_dokumen;
        }
        return $out;
    }

    /**
     * Peta grup kategori: label yang dipakai di filter/card -> daftar nilai
     * mentah a.kategori pada v_request_payment yang termasuk grup itu.
     * (Transport menampung Transport & Transportasi; Petty Cash menampung
     *  semua varian petty cash.)
     */
    public static function kategori_group_map()
    {
        return [
            'Cash'           => ['Cash'],
            'Kasbon'         => ['Kasbon'],
            'Expense'        => ['Expense'],
            'Periodik'       => ['Periodik'],
            'Transport'      => ['Transport', 'Transportasi'],
            'Petty Cash'     => ['Petty Cash', 'Petty Cash Hutang', 'refill_pettycash', 'Refill Pettycash'],
            'Direct Payment' => ['Direct Payment'],
            'Pengembalian PPh' => ['pengembalian_pph'],
        ];
    }

    /**
     * Terapkan filter kategori (berdasarkan label grup) ke query builder aktif.
     * Nilai kosong / 'Semua' => tidak memfilter.
     */
    private function _apply_kategori_filter($label)
    {
        $label = trim((string) $label);
        if ($label === '' || strtolower($label) === 'semua') {
            return;
        }
        // PO = tagihan Receive Invoice PO (RI-...). Kategori mentahnya tetap Expense; hanya tampil sebagai kelompok sendiri.
        if ($label === 'PO' || $label === 'Expense') {
            $this->db->where('a.kategori', 'Expense');
            $this->db->where('a.no_dokumen ' . ($label === 'PO' ? '' : 'NOT ') . 'LIKE', 'RI-%');
            return;
        }
        $map = self::kategori_group_map();
        if (isset($map[$label])) {
            $this->db->where_in('a.kategori', $map[$label]);
        } else {
            // label tak dikenal: filter apa adanya agar tidak bocor semua data
            $this->db->where('a.kategori', $label);
        }
    }

    /**
     * Company Kasbon dari PR: departemen pembuat PR -> HRIS. Kosong bila kasbon bukan
     * dari PR departemen/stok, detail kasbon kosong, atau pembuat PR tak ditemukan.
     *
     * @return array ['company_id' => string|null, 'company_nama' => string]
     */
    public function resolve_kasbon_pr_company($no_dokumen)
    {
        $empty  = ['company_id' => null, 'company_nama' => ''];
        $kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $no_dokumen])->row();
        $this->trackAuditDbError();
        $tables = [
            'pr departemen' => 'rutin_non_planning_header',
            'pr stok'       => 'material_planning_base_on_produksi',
        ];
        if (empty($kasbon) || !isset($tables[$kasbon->tipe_pr ?? ''])) {
            return $empty;
        }
        $detail = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $no_dokumen])->num_rows();
        $this->trackAuditDbError();
        if ($detail < 1) {
            return $empty;
        }
        $maker = $this->db->select('u.department_id')
            ->from($tables[$kasbon->tipe_pr] . ' h')
            ->join('users u', 'u.id_user = h.created_by')
            ->where('h.no_pr', $kasbon->id_pr)
            ->limit(1)->get()->row();
        $this->trackAuditDbError();
        if (empty($maker) || empty($maker->department_id)) {
            return $empty;
        }
        return $this->resolve_company_via_hris_dept($maker->department_id);
    }

    /**
     * Resolve company (id kons + nama) untuk satu baris v_request_payment,
     * mengikuti 3 jalur: HRIS langsung -> consultant (DBCNL) -> HRIS dept.
     * Baris HARUS punya properti: hris_company_id, department_id, no_dokumen, kategori.
     *
     * @return array ['company_id' => string|null, 'company_nama' => string]
     */
    public function resolve_row_company($r)
    {
        $override = company_override($r->no_dokumen ?? '');
        if ($override) {
            return ['company_id' => $override['id'], 'company_nama' => $override['nama']];
        }

        // Pengembalian PPh (Bukti Potong): company = pemilik jurnal penerimaan, tersimpan di dokumennya.
        if (strpos((string) ($r->no_dokumen ?? ''), 'KPPH/') === 0) {
            $refund = $this->db->get_where('tr_pph_pengembalian', ['no_dokumen' => $r->no_dokumen])->row();
            $this->trackAuditDbError();
            if (!empty($refund)) {
                return ['company_id' => (string) $refund->id_company, 'company_nama' => (string) $refund->nm_company];
            }
        }

        // Tagihan PO versi 2 (RI-): company mengikuti departemen PO, bukan departemen pembuat Receive Invoice.
        if (strpos((string) ($r->no_dokumen ?? ''), 'RI-') === 0) {
            $po = $this->db->query('SELECT p.id_dept FROM tr_po_invoice_detail d JOIN tr_purchase_order p ON p.no_po = d.no_po WHERE d.id_invoice = ? ORDER BY d.id LIMIT 1', [$r->no_dokumen]);
            $po = is_object($po) ? $po->row() : null;
            if (!empty($po->id_dept)) {
                return $this->resolve_company_via_hris_dept(explode(',', $po->id_dept)[0]);
            }
        }

        $company_map   = self::company_map();
        $company_names = $this->get_company_names_lookup();

        $company_id_kons = null;
        $company_nama    = '';

        // Jalur 1: dokumen consultant (Kasbon, Expense, Direct Payment) -> resolve via DBCNL
        // Prioritas: kons_tr_penawaran.company -> fallback kons_tr_spk_penawaran.id_company
        $kons = $this->resolve_consultant_company($r);
        if (!empty($kons['company_nama'])) {
            return $kons;
        }

        // Jalur 1b: Kasbon dari PR (departemen/stok) -> company mengikuti departemen PEMBUAT PR,
        // bukan departemen pembuat dokumen kasbon (Finance). Jika PR/pembuat tak ketemu, lanjut ke jalur berikut.
        if ((isset($r->kategori) ? $r->kategori : '') == 'Kasbon') {
            $pr_comp = $this->resolve_kasbon_pr_company($r->no_dokumen ?? '');
            if (!empty($pr_comp['company_nama'])) {
                return $pr_comp;
            }
        }

        // Jalur 1c: Cash (tr_pr_non_po) -> company mengikuti departemen PEMBUAT PR, bukan Finance pembuat
        // dokumen Cash. Sama dengan Request By di daftar; tanpa ini kartu menampilkan company Finance (STM).
        if ((isset($r->kategori) ? $r->kategori : '') == 'Cash') {
            $cash_comp = $this->resolve_cash_pr_company($r->no_dokumen ?? '');
            if (!empty($cash_comp['company_nama'])) {
                return $cash_comp;
            }
        }

        // Jalur 2: dokumen Petty Cash (PHP / RPC)
        $no_dok   = isset($r->no_dokumen) ? $r->no_dokumen : '';
        $kategori = isset($r->kategori) ? $r->kategori : '';
        if ($kategori == 'Petty Cash Hutang' || $kategori == 'Petty Cash' || strpos($no_dok, 'RPC-') === 0 || strpos($no_dok, 'PHP-') === 0) {
            $get_petty_cash = $this->db->select('company')->get_where('tr_petty_cash_vuca_sustain', ['no_payment_hutang' => $no_dok])->row();
            $this->trackAuditDbError();
            if (!empty($get_petty_cash) && !empty($get_petty_cash->company)) {
                $company_nama = $get_petty_cash->company;
            } elseif (strpos($no_dok, 'RPC-') === 0 || $kategori == 'Petty Cash') {
                $get_rpc = $this->db->select('company')->get_where('tr_pelaporan_petty_cash', ['no_pelaporan' => $no_dok])->row();
                $this->trackAuditDbError();
                if (!empty($get_rpc) && !empty($get_rpc->company)) {
                    $company_nama = $get_rpc->company;
                } else {
                    $company_nama = 'STM';
                }
            }
            if (!empty($company_nama)) {
                // Sumber petty cash simpan 'SUSTAIN'/'VUCA', lookup kons 'Sustain'/'Vuca': cocokkan case-insensitive.
                $comp_id = array_search(strtolower($company_nama), array_map('strtolower', $company_names));
                if ($comp_id !== false) {
                    $company_id_kons = (string) $comp_id;
                    $company_nama    = $company_names[$comp_id];
                }
                return ['company_id' => $company_id_kons, 'company_nama' => $company_nama];
            }
        }

        // Periodik: company mengikuti departemen budget (batch), bukan departemen pembuat.
        // Departemen yang company-nya belum dipetakan tetap kosong, tidak jatuh ke jalur pembuat.
        if ($kategori == 'Periodik') {
            $periodik = $this->_periodik_source($no_dok);
            if ($periodik && !empty($periodik->departement)) {
                return $this->resolve_company_via_hris_dept($periodik->departement);
            }
        }

        // Jalur 3: HRIS langsung (v_request_payment -> users -> departments -> hris_companies)
        $hris_company_id = !empty($r->hris_company_id) ? $r->hris_company_id : (!empty($r->id_company) ? $r->id_company : null);
        if (!empty($hris_company_id) && isset($company_map[$hris_company_id])) {
            $mapped = $company_map[$hris_company_id];
            $company_id_kons = $mapped;
            if (isset($company_names[$mapped])) {
                $company_nama = $company_names[$mapped];
            }
            return ['company_id' => $company_id_kons, 'company_nama' => $company_nama];
        }

        // Jalur 4: department belum tersalin ke db utama -> resolve langsung dari hr_sentral.departments
        $dept_id = !empty($r->department_id) ? $r->department_id : null;
        if (empty($dept_id) && !empty($r->request_by)) {
            $u = $this->db->select('department_id')->get_where('users', ['username' => $r->request_by])->row();
            $this->trackAuditDbError();
            if (!empty($u)) {
                $dept_id = $u->department_id;
            }
        }
        if (!empty($dept_id)) {
            $hd = $this->resolve_company_via_hris_dept($dept_id);
            if (!empty($hd['company_nama'])) {
                return $hd;
            }
        }

        return ['company_id' => $company_id_kons, 'company_nama' => $company_nama];
    }

    /**
     * Departemen dan tanggal approval satu dokumen Periodik. no_dokumen bisa nomor item (PI-)
     * atau nomor batch lama yang belum punya no_item.
     *
     * @return object|null properti: departement, approved_date
     */
    private function _periodik_source($no_dokumen)
    {
        $item = $this->db->select('h.departement, d.item_approved_date as approved_date')
            ->from('tr_pengajuan_rutin_detail d')
            ->join('tr_pengajuan_rutin h', 'h.no_doc = d.no_doc')
            ->where('d.no_item', $no_dokumen)
            ->get()->row();
        $this->trackAuditDbError();
        if ($item) {
            return $item;
        }
        $batch = $this->db->select('departement, approved_date')
            ->get_where('tr_pengajuan_rutin', ['no_doc' => $no_dokumen])->row();
        $this->trackAuditDbError();
        return $batch;
    }

    /**
     * Ambil SEMUA baris dokumen "belum diajukan" (status=1, tidak terkunci)
     * setelah filter periode + kategori + search di SQL, LALU resolve company
     * per baris (3 jalur) dan filter company di PHP.
     *
     * Company TIDAK difilter di SQL karena company bisa berasal dari fallback
     * (consultant / HRIS dept) yang tidak terlihat di join hris_companies.d.id --
     * inilah penyebab user (mis. Sustain) tidak muncul saat filter company.
     *
     * @param array $post payload (company_id, date_from, date_to, kategori, search)
     * @return array daftar assoc row siap pakai (sudah ada company_id/company_nama/dpp)
     */
    /**
     * Tentukan "Tanggal Disetujui" (approval terakhir/Management) untuk satu dokumen,
     * sesuai aturan per tipe:
     *  - Kasbon: consultant (no_kasbon_consultant terisi) -> created_on; selain itu approved_on (Management).
     *  - Expense: consultant (no_expense_consultant terisi) -> created_on; selain itu approved_on (Management).
     *  - Transport: tr_transport_req.management_on (approval Management).
     *  - Periodik: tr_pengajuan_rutin.approved_date.
     *  - Direct Payment: bila ada di tr_direct_payment -> created_date;
     *                    bila TIDAK ada -> lewat tr_pr_non_po -> rutin_non_planning_header.app_3_date
     *                    (fallback app_2_date/app_1_date).
     *  - Cash: lewat tr_pr_non_po -> rutin_non_planning_header.app_3_date (fallback app_2/app_1).
     *
     * @param string $no_dokumen
     * @param string $kategori
     * @return string tanggal (Y-m-d H:i:s) atau '' bila belum ada
     */
    public function resolve_tgl_disetujui($no_dokumen, $kategori)
    {
        $kategori = trim((string) $kategori);
        $no = (string) $no_dokumen;

        switch ($kategori) {
            case 'Kasbon':
                $row = $this->db->select('created_on, approved_on, no_kasbon_consultant')
                    ->get_where('tr_kasbon', ['no_doc' => $no])->row();
                if (!$row) return '';
                if (!empty($row->no_kasbon_consultant)) {
                    return (string) $row->created_on; // consultant: tanggal dibuat
                }
                return (string) $row->approved_on;     // Management

            case 'Expense':
                $row = $this->db->select('created_on, approved_on, no_expense_consultant')
                    ->get_where('tr_expense', ['no_doc' => $no])->row();
                if (!$row) return '';
                if (!empty($row->no_expense_consultant)) {
                    return (string) $row->created_on; // consultant: tanggal dibuat
                }
                return (string) $row->approved_on;     // Management

            case 'Transport':
            case 'Transportasi':
                // Approval terakhir Transport tersimpan di approved_on (management_on tidak dipakai/selalu kosong).
                $row = $this->db->select('approved_on, management_on')
                    ->get_where('tr_transport_req', ['no_doc' => $no])->row();
                if (!$row) return '';
                if (!empty($row->management_on)) return (string) $row->management_on;
                return (string) $row->approved_on;

            case 'Periodik':
                $row = $this->_periodik_source($no);
                return $row ? (string) $row->approved_date : '';

            case 'Direct Payment':
                $dp = $this->db->select('created_date')
                    ->get_where('tr_direct_payment', ['no_doc' => $no])->row();
                if ($dp && !empty($dp->created_date)) {
                    return (string) $dp->created_date; // ada di tr_direct_payment: tanggal dibuat
                }
                // tidak ada -> lewat tr_pr_non_po -> PR approval terakhir
                return $this->_tgl_pr_approval_from_non_po($no);

            case 'Cash':
                return $this->_tgl_pr_approval_from_non_po($no);
        }

        // Petty Cash / lainnya: tidak ada tanggal disetujui yang terdefinisi
        return '';
    }

    /**
     * Ambil tanggal approval PR terakhir untuk dokumen yang bersumber dari tr_pr_non_po.
     * Rantai: tr_pr_non_po.no_pr -> rutin_non_planning_header.no_pr -> app_3_date
     * (fallback app_2_date, lalu app_1_date bila level atas belum terisi).
     */
    private function _tgl_pr_approval_from_non_po($no_dokumen)
    {
        $npo = $this->db->select('no_pr')
            ->get_where('tr_pr_non_po', ['no_non_po' => $no_dokumen])->row();
        if (!$npo || empty($npo->no_pr)) {
            return '';
        }
        $pr = $this->db->select('app_1_date, app_2_date, app_3_date')
            ->get_where('rutin_non_planning_header', ['no_pr' => $npo->no_pr])->row();
        if (!$pr) {
            return '';
        }
        if (!empty($pr->app_3_date)) return (string) $pr->app_3_date;
        if (!empty($pr->app_2_date)) return (string) $pr->app_2_date;
        if (!empty($pr->app_1_date)) return (string) $pr->app_1_date;
        return '';
    }

    public function fetch_request_rows($post)
    {
        $search = '';
        if (isset($post['search'])) {
            $search = is_array($post['search']) ? (isset($post['search']['value']) ? trim($post['search']['value']) : '') : trim($post['search']);
        }
        $company_f  = isset($post['company_id']) ? trim($post['company_id']) : '';
        $date_from  = isset($post['date_from']) ? trim($post['date_from']) : '';
        $date_to    = isset($post['date_to']) ? trim($post['date_to']) : '';
        $kategori_f = isset($post['kategori']) ? trim($post['kategori']) : '';

        $locked = $this->get_locked_docs();

        $this->db->select('a.id, a.no_dokumen, a.request_by, a.tanggal, a.keperluan, a.kategori, a.nilai_pengajuan, d.id as hris_company_id, b.department_id');
        $this->db->from('v_request_payment a');
        $this->db->join('users b', 'b.username = a.request_by', 'left');
        $this->db->join('departments c', 'c.id = b.department_id', 'left');
        $this->db->join('hris_companies d', 'd.id = c.company_id', 'left');
        $this->db->where('a.status', '1');
        if (!empty($locked)) {
            $this->db->where_not_in('a.no_dokumen', $locked);
        }
        if ($date_from !== '') {
            $this->db->where('DATE(a.tanggal) >=', $date_from);
        }
        if ($date_to !== '') {
            $this->db->where('DATE(a.tanggal) <=', $date_to);
        }
        $this->_apply_kategori_filter($kategori_f);
        if ($search !== '') {
            $this->db->group_start();
            $this->db->like('a.no_dokumen', $search, 'both');
            $this->db->or_like('a.request_by', $search, 'both');
            $this->db->or_like('a.keperluan', $search, 'both');
            $this->db->or_like('a.kategori', $search, 'both');
            $this->db->group_end();
        }
        $rows = $this->db->get()->result();

        $out = [];
        foreach ($rows as $r) {
            $comp = $this->resolve_row_company($r);
            // Filter company di PHP (menangkap semua jalur resolusi)
            if ($company_f !== '' && (string) $comp['company_id'] !== (string) $company_f) {
                continue;
            }

            // Request By untuk Direct Payment diambil dari pembuat kasbon consultant
            // (kons_tr_kasbon_project_header.created_by di DBCNL), konsisten dengan
            // kolom "Mengajukan" pada print Direct Payment.
            $request_by = $r->request_by;
            if ($r->kategori == 'Direct Payment') {
                $get_dp_consultant = $this->consultant->get_where('kons_tr_kasbon_project_header', array('id' => $r->no_dokumen))->row();
                if (!empty($get_dp_consultant) && !empty($get_dp_consultant->created_by)) {
                    $get_user = $this->consultant->get_where('users', array('id_user' => $get_dp_consultant->created_by))->row();
                    if (!empty($get_user) && !empty($get_user->nm_lengkap)) {
                        $request_by = $get_user->nm_lengkap;
                    }
                }
            }
            // Cash: request by = pembuat PR asal, bukan pembuat dokumen Cash (Finance)
            if ($r->kategori == 'Cash') {
                $pr_maker = $this->resolve_cash_pr_maker($r->no_dokumen);
                if (!empty($pr_maker)) {
                    $request_by = $pr_maker;
                }
            }
            // Kasbon: request by = pembuat PR asal (atau pembuat kasbon konsultan), bukan pembuat dokumen kasbon (Finance)
            if ($r->kategori == 'Kasbon') {
                $request_by = $this->resolve_request_by($r->no_dokumen, $r->kategori, $request_by);
            }

            $out[] = [
                'id'           => $r->id,
                'no_dokumen'   => $r->no_dokumen,
                'kategori'     => $r->kategori,
                'request_by'   => $request_by,
                'company_id'   => $comp['company_id'],
                'company_nama' => $comp['company_nama'],
                'tanggal_raw'  => $r->tanggal,
                'tgl_disetujui' => $this->resolve_tgl_disetujui($r->no_dokumen, $r->kategori),
                'keperluan'    => $r->keperluan,
                'dpp'          => (float) $r->nilai_pengajuan,
                '_r'           => $r, // untuk build_print_url
            ];
        }
        // Tagihan PO versi 2: DPP tanpa PPN, PPN terkunci dari Receive Invoice.
        require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_post.php';
        $po = Po_post::tagihan_rp($this->db, array_column($out, 'no_dokumen'));
        foreach ($out as &$row) {
            $row['po_ppn'] = null;
            if (!isset($po[$row['no_dokumen']])) continue;
            $row['dpp'] = $po[$row['no_dokumen']]['dpp'];
            $row['po_ppn'] = $po[$row['no_dokumen']]['ppn'];
        }
        unset($row);
        return Rp_sort::sort($out);
    }

    /**
     * Ringkasan kartu untuk modul Request Payment (alur baru).
     * Menghormati filter yang sama dengan get_data_request_baru
     * (company_id, date_from, date_to, kategori) DAN exclude dokumen terkunci.
     * Semua nilai memakai DPP murni (a.nilai_pengajuan), pajak dihitung terpisah.
     *
     * Output (echo JSON):
     *  total_pengajuan  : jumlah dokumen (count)
     *  total_nilai      : SUM DPP semua dokumen (setelah filter)
     *  per_tipe         : { Cash, Kasbon, Expense, Periodik, Transport, 'Petty Cash', 'Direct Payment' } => SUM DPP
     */
    public function get_summary_request()
    {
        $post = $this->input->post();
        $rows = $this->fetch_request_rows($post);

        // reverse lookup: nilai mentah kategori -> label grup card
        $group_map = self::kategori_group_map();
        $raw_to_label = [];
        foreach ($group_map as $label => $raws) {
            foreach ($raws as $raw) {
                $raw_to_label[strtolower($raw)] = $label;
            }
        }

        $per_tipe = [
            'Cash'           => 0.0,
            'Kasbon'         => 0.0,
            'Expense'        => 0.0,
            'Periodik'       => 0.0,
            'Transport'      => 0.0,
            'Petty Cash'     => 0.0,
            'Direct Payment' => 0.0,
            'Pengembalian PPh' => 0.0,
            'PO'             => 0.0,
        ];

        $total_pengajuan = 0;
        $total_nilai     = 0.0;

        foreach ($rows as $r) {
            $dpp = (float) $r['dpp'];
            $total_pengajuan++;
            $total_nilai += $dpp;

            $key = strtolower(trim((string) $r['kategori']));
            if (isset($r['po_ppn'])) {
                $per_tipe['PO'] += $dpp;
            } elseif (isset($raw_to_label[$key])) {
                $per_tipe[$raw_to_label[$key]] += $dpp;
            }
            // kategori di luar grup tetap masuk total_nilai, tapi tidak dipetakan ke card manapun.
        }

        echo json_encode([
            'total_pengajuan' => $total_pengajuan,
            'total_nilai'     => $total_nilai,
            'per_tipe'        => $per_tipe,
        ]);
    }

    /**
     * Server-side DataTables: dokumen status "belum" untuk modul Request Payment baru.
     * Sumber: v_request_payment status=1, exclude yang sedang terkunci di batch.
     * Menyertakan derivasi company + reject note terakhir.
     */
    public function get_data_request_baru()
    {
        $post   = $this->input->post();
        $draw   = isset($post['draw']) ? intval($post['draw']) : 0;
        $length = isset($post['length']) ? intval($post['length']) : 25;
        $start  = isset($post['start']) ? intval($post['start']) : 0;

        // Ambil seluruh baris tersaring (company difilter di PHP -> menangkap semua jalur).
        // recordsTotal & recordsFiltered dari hasil ini agar paging konsisten.
        $all = $this->fetch_request_rows($post);
        $total = count($all);

        // Sort dari header: indeks kolom DataTables => field baris. Tanpa klik header, pakai urutan default.
        $sortable = [2 => null, 3 => 'request_by', 4 => 'tanggal_raw', 5 => 'keperluan', 6 => 'dpp'];
        $column = isset($post['order'][0]['column']) ? (int) $post['order'][0]['column'] : -1;
        if (array_key_exists($column, $sortable)) {
            $all = Rp_sort::byColumn($all, $sortable[$column], $post['order'][0]['dir'] ?? 'asc');
        }

        // Paginasi di PHP
        if ($length < 0) {
            $page = $all; // DataTables kirim -1 untuk "semua"
        } else {
            $page = array_slice($all, $start, $length);
        }

        // reject note terakhir per dokumen (dari batch)
        $reject_last = $this->get_last_reject_map();

        $data = [];
        foreach ($page as $row) {
            $data[] = [
                'id'            => $row['id'],
                'no_dokumen'    => $row['no_dokumen'],
                'kategori'      => $row['kategori'],
                'urut_jenis'    => Rp_sort::rank($row['kategori']),
                'request_by'    => $row['request_by'],
                'company_id'    => $row['company_id'],
                'company_nama'  => $row['company_nama'],
                'tanggal'       => !empty($row['tanggal_raw']) ? date('d-M-Y', strtotime($row['tanggal_raw'])) : '',
                'tanggal_disetujui' => (!empty($row['tgl_disetujui']) && strtotime($row['tgl_disetujui'])) ? date('d-M-Y', strtotime($row['tgl_disetujui'])) : '',
                'keperluan'     => $row['keperluan'],
                'dpp'           => (float) $row['dpp'],
                'po_ppn'        => $row['po_ppn'] ?? null,
                'reject_reason' => isset($reject_last[$row['no_dokumen']]) ? $reject_last[$row['no_dokumen']] : '',
                'print_url'     => $this->build_print_url($row['_r']),
            ];
        }

        echo json_encode([
            'draw'            => $draw,
            'recordsTotal'    => $total,
            'recordsFiltered' => $total,
            'data'            => $data,
        ]);
    }

    /**
     * Tentukan URL print dokumen sumber per baris, sesuai tipe/kategori.
     * Mengikuti pola tombol print pada list lama (get_data_periodik dsb).
     * Return string URL absolut, atau '' bila tipe tidak punya print.
     */
    public function build_print_url($r)
    {
        $kategori = isset($r->kategori) ? $r->kategori : '';
        $no_dok   = isset($r->no_dokumen) ? $r->no_dokumen : '';
        $id       = isset($r->id) ? $r->id : '';

        // Periodik
        if ($kategori == 'Periodik' || strpos($no_dok, 'PERIODIK-') === 0) {
            // Nomor item (PI-): cetak item itu saja. Tanpa fallback ke $id karena $id di sini ID detail, bukan header.
            if (periodik_is_item_no($no_dok)) {
                $item = $this->db->select('h.id, d.id as detail_id')
                    ->from('tr_pengajuan_rutin_detail d')
                    ->join('tr_pengajuan_rutin h', 'h.no_doc = d.no_doc')
                    ->where('d.no_item', $no_dok)
                    ->get()->row();
                return $item ? base_url('expense/periodik_print/' . $item->id . '/' . $item->detail_id) : '';
            }
            if ($no_dok !== '') {
                $get_periodik = $this->db->select('id')->get_where('tr_pengajuan_rutin', ['no_doc' => $no_dok])->row();
                if (!empty($get_periodik)) {
                    return base_url('expense/periodik_print/' . $get_periodik->id);
                }
            }
            return base_url('expense/periodik_print/' . $id);
        }
        // Kasbon: konsultan pakai print_kasbon by no_kasbon_consultant, selain itu kasbon_print by id
        if ($kategori == 'Kasbon' || strpos($no_dok, 'KS-') === 0) {
            if ($no_dok !== '') {
                $get_kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $no_dok])->row();
                if (!empty($get_kasbon)) {
                    if (!empty($get_kasbon->no_kasbon_consultant)) {
                        return base_url('request_payment/print_kasbon/' . str_replace('/', '|', $get_kasbon->no_kasbon_consultant));
                    }
                    return base_url('expense/kasbon_print/' . $get_kasbon->id);
                }
            }
            return base_url('expense/kasbon_print/' . $id);
        }
        // Transport / Transportasi
        if ($kategori == 'Transport' || $kategori == 'Transportasi' || strpos($no_dok, 'RQ-') === 0) {
            if ($no_dok !== '') {
                $get_trans = $this->db->select('id')->get_where('tr_transport_req', ['no_doc' => $no_dok])->row();
                if (!empty($get_trans)) {
                    return base_url('expense/transport_req_print/' . $get_trans->id);
                }
            }
            return base_url('expense/transport_req_print/' . $id);
        }
        // Expense
        if ($kategori == 'Expense' || strpos($no_dok, 'EXP-') === 0) {
            if ($no_dok !== '') {
                $get_exp = $this->db->select('id')->get_where('tr_expense', ['no_doc' => $no_dok])->row();
                if (!empty($get_exp)) {
                    return base_url('expense/expense_print/' . $get_exp->id);
                }
            }
            return base_url('expense/expense_print/' . $id);
        }
        // Refill Petty Cash (RPC)
        if (strpos($no_dok, 'RPC-') === 0 || strtolower($kategori) == 'refill petty cash' || strtolower($kategori) == 'refill_pettycash') {
            if ($no_dok !== '') {
                $get_rpc = $this->db->select('id')->get_where('tr_pelaporan_petty_cash', ['no_pelaporan' => $no_dok])->row();
                if (!empty($get_rpc)) {
                    return base_url('expense_petty_cash/print_pelaporan/' . $get_rpc->id);
                }
            }
        }
        // Pengembalian PPh: dokumen pendukungnya surat permintaan client
        if (strpos($no_dok, 'KPPH/') === 0) {
            $refund = $this->db->get_where('tr_pph_pengembalian', ['no_dokumen' => $no_dok])->row();
            // Folder upload diblokir di .htaccess; surat dibuka lewat controller (izin PPh/Request Payment/Approval/Record).
            return !empty($refund) ? site_url('penerimaan_pph_23/berkas/surat/' . rawurlencode((string) $refund->id_detail_penerimaan)) : '';
        }
        // Petty Cash Hutang (PHP)
        if (strpos($no_dok, 'PHP-') === 0 || $kategori == 'Petty Cash Hutang') {
            if ($no_dok !== '') {
                $get_php = $this->db->select('id')->get_where('tr_petty_cash_vuca_sustain', ['no_payment_hutang' => $no_dok])->row();
                if (!empty($get_php)) {
                    return base_url('petty_cash_vuca_sustain/print_pdf/' . $get_php->id);
                }
            }
        }
        // Cash (PR non-PO departemen/asset) - harus dievaluasi sebelum Direct Payment agar DPM milik Cash tidak tertukar
        if ($kategori == 'Cash') {
            return base_url('request_payment/print_cash/' . $no_dok);
        }
        // Direct Payment (tr_direct_payment) - cetak berdasarkan nomor dokumen (bukan id integer)
        if ($kategori == 'Direct Payment' || $kategori == 'direct_payment') {
            return base_url('request_payment/print_direct_payment/' . $no_dok);
        }
        // Fallback jika kategori tidak spesifik tetapi memiliki kode dokumen DPM-
        if (strpos($no_dok, 'DPM') === 0) {
            $is_cash = $this->db->get_where('tr_pr_non_po', ['no_non_po' => $no_dok])->num_rows() > 0;
            if ($is_cash) {
                return base_url('request_payment/print_cash/' . $no_dok);
            }
            return base_url('request_payment/print_direct_payment/' . $no_dok);
        }
        return '';
    }

    /**
     * Resolve company untuk dokumen consultant lewat DBCNL, dipakai sebagai fallback
     * saat company dari rantai HRIS kosong.
     *
     * Rantai (terverifikasi di DB dev):
     *   Kasbon        : tr_kasbon.no_kasbon_consultant
     *                   -> kons_tr_kasbon_project_header.id_penawaran
     *                   -> kons_tr_penawaran.company
     *   Expense       : tr_expense.no_expense_consultant
     *                   -> kons_tr_expense_report_project_header.id_header
     *                   -> kons_tr_kasbon_project_header.id_penawaran
     *                   -> kons_tr_penawaran.company
     *   Direct Payment: tr_direct_payment.id_penawaran
     *                   -> kons_tr_penawaran.company
     *   company (id 1..7) -> kons_tr_company.nm_company
     *
     * @param object $r baris v_request_payment (punya no_dokumen, kategori)
     * @return array ['company_id' => string|null, 'company_nama' => string]
     */
    public function resolve_consultant_company($r)
    {
        $empty    = ['company_id' => null, 'company_nama' => ''];
        $kategori = isset($r->kategori) ? $r->kategori : '';
        $no_dok   = isset($r->no_dokumen) ? $r->no_dokumen : '';
        if ($no_dok === '') {
            return $empty;
        }

        $id_penawaran     = null;
        $id_spk_penawaran = null;

        if ($kategori == 'Kasbon' || strpos($no_dok, 'KS-') === 0) {
            $kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $no_dok])->row();
            $this->trackAuditDbError();
            if (empty($kasbon) || empty($kasbon->no_kasbon_consultant)) {
                return $empty;
            }
            $head = $this->consultant->get_where('kons_tr_kasbon_project_header', ['id' => $kasbon->no_kasbon_consultant])->row();
            $this->trackAuditDbError($this->consultant);
            if (!empty($head)) {
                $id_penawaran     = !empty($head->id_penawaran) ? $head->id_penawaran : null;
                $id_spk_penawaran = !empty($head->id_spk_penawaran) ? $head->id_spk_penawaran : null;
            }
        } elseif ($kategori == 'Expense' || strpos($no_dok, 'EXP-') === 0 || strpos($no_dok, 'ER-') === 0) {
            $expense = $this->db->get_where('tr_expense', ['no_doc' => $no_dok])->row();
            $this->trackAuditDbError();
            if (empty($expense) || empty($expense->no_expense_consultant)) {
                return $empty;
            }
            $exp_head = $this->consultant->get_where('kons_tr_expense_report_project_header', ['id' => $expense->no_expense_consultant])->row();
            $this->trackAuditDbError($this->consultant);
            if (!empty($exp_head) && !empty($exp_head->id_header)) {
                $head = $this->consultant->get_where('kons_tr_kasbon_project_header', ['id' => $exp_head->id_header])->row();
                $this->trackAuditDbError($this->consultant);
                if (!empty($head)) {
                    $id_penawaran     = !empty($head->id_penawaran) ? $head->id_penawaran : null;
                    $id_spk_penawaran = !empty($head->id_spk_penawaran) ? $head->id_spk_penawaran : null;
                }
            }
        } elseif ($kategori == 'Direct Payment' || strpos($no_dok, 'DPM') === 0 || strpos($no_dok, 'DP-') === 0) {
            $dp = $this->db->get_where('tr_direct_payment', ['no_doc' => $no_dok])->row();
            $this->trackAuditDbError();
            if (empty($dp)) {
                return $empty;
            }
            $id_penawaran     = !empty($dp->id_penawaran) ? $dp->id_penawaran : null;
            $id_spk_penawaran = !empty($dp->id_spk_penawaran) ? $dp->id_spk_penawaran : null;
        } else {
            return $empty;
        }

        $company_id = null;

        // Langkah 1: Cek di kons_tr_penawaran.company
        if (!empty($id_penawaran)) {
            $pen = $this->consultant->select('company')->get_where('kons_tr_penawaran', ['id_quotation' => $id_penawaran])->row();
            $this->trackAuditDbError($this->consultant);
            if (!empty($pen) && $pen->company !== null && $pen->company !== '') {
                $company_id = $pen->company;
            }
        }

        // Langkah 2 (Fallback): Cek di kons_tr_spk_penawaran.id_company
        if (empty($company_id) && !empty($id_spk_penawaran)) {
            $spk = $this->consultant->select('id_company')->get_where('kons_tr_spk_penawaran', ['id_spk_penawaran' => $id_spk_penawaran])->row();
            $this->trackAuditDbError($this->consultant);
            if (!empty($spk) && $spk->id_company !== null && $spk->id_company !== '') {
                $company_id = $spk->id_company;
            }
        }

        if (empty($company_id)) {
            return $empty;
        }

        // Normalisasi entitas khusus 3 jenis data project consultant:
        // 1 (STM-Vuca) -> 4 (Vuca)
        // 6 (STM-Sustain) -> 3 (Sustain)
        $norm_map = [
            '1' => ['id' => '4', 'nama' => 'Vuca'],
            '4' => ['id' => '4', 'nama' => 'Vuca'],
            '6' => ['id' => '3', 'nama' => 'Sustain'],
            '3' => ['id' => '3', 'nama' => 'Sustain'],
            '7' => ['id' => '7', 'nama' => 'STM'],
        ];

        if (isset($norm_map[$company_id])) {
            return [
                'company_id'   => $norm_map[$company_id]['id'],
                'company_nama' => $norm_map[$company_id]['nama']
            ];
        }

        // company id -> nm_company fallback
        $comp = $this->consultant->select('nm_company')->get_where('kons_tr_company', ['id' => $company_id])->row();
        $this->trackAuditDbError($this->consultant);
        $nama = (!empty($comp) && !empty($comp->nm_company)) ? $comp->nm_company : '';

        return ['company_id' => (string) $company_id, 'company_nama' => $nama];
    }

    /**
     * Nama pembuat PR asal dokumen Cash (tr_pr_non_po.no_non_po), atau null bila tidak ketemu.
     * created_by di ketiga tabel PR = users.id_user.
     */
    public function resolve_cash_pr_maker($no_non_po)
    {
        $maker = $this->cash_pr_maker_row($no_non_po);
        return (!empty($maker) && !empty($maker->nm_lengkap)) ? $maker->nm_lengkap : null;
    }

    /**
     * Company dokumen Cash = company departemen pembuat PR asal (bukan departemen Finance
     * pembuat dokumen Cash), sama dengan Request By. Kosong bila PR/pembuat/departemen tak ketemu,
     * sehingga pemanggil jatuh ke jalur resolusi berikutnya.
     *
     * @return array ['company_id' => string|null, 'company_nama' => string]
     */
    public function resolve_cash_pr_company($no_non_po)
    {
        $maker = $this->cash_pr_maker_row($no_non_po);
        if (empty($maker) || empty($maker->department_id)) {
            return ['company_id' => null, 'company_nama' => ''];
        }
        return $this->resolve_company_via_hris_dept($maker->department_id);
    }

    /** Pembuat PR asal satu dokumen Cash (tr_pr_non_po): nm_lengkap + department_id, atau null. */
    private function cash_pr_maker_row($no_non_po)
    {
        $cash = $this->db->get_where('tr_pr_non_po', ['no_non_po' => $no_non_po])->row();
        $this->trackAuditDbError();
        if (empty($cash) || empty($cash->no_pr)) {
            return null;
        }
        $tables = [
            'pr departemen' => 'rutin_non_planning_header',
            'pr stok'       => 'material_planning_base_on_produksi',
            'pr asset'      => 'tran_pr_header',
        ];
        $tbl = isset($tables[$cash->jenis_pr]) ? $tables[$cash->jenis_pr] : null;
        if (!$tbl) {
            return null;
        }
        $maker = $this->db->select('u.nm_lengkap, u.department_id')
            ->from($tbl . ' h')
            ->join('users u', 'u.id_user = h.created_by', 'left')
            ->where('h.no_pr', $cash->no_pr)
            ->limit(1)->get()->row();
        $this->trackAuditDbError();
        return !empty($maker) ? $maker : null;
    }

    /**
     * Nama Request By untuk form Transfer dan Submit, mengikuti aturan list:
     * Cash = pembuat PR; Direct Payment = pembuat di konsultan; Kasbon = pembuat PR,
     * ditimpa pembuat di konsultan bila kasbon berasal dari konsultan.
     * Selain itu, atau bila sumbernya tidak ketemu, $default dipakai.
     */
    public function resolve_request_by($no_dokumen, $kategori, $default)
    {
        $kat = strtolower(trim((string) $kategori));

        if ($kat === 'kasbon') {
            $kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $no_dokumen])->row();
            $this->trackAuditDbError();
            if (empty($kasbon)) {
                return $default;
            }
            $name = null;
            $tables = [
                'pr departemen' => 'rutin_non_planning_header',
                'pr stok'       => 'material_planning_base_on_produksi',
            ];
            if (isset($tables[$kasbon->tipe_pr ?? ''])) {
                $detail = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $no_dokumen])->num_rows();
                $this->trackAuditDbError();
                if ($detail > 0) {
                    $maker = $this->db->select('u.nm_lengkap')
                        ->from($tables[$kasbon->tipe_pr] . ' h')
                        ->join('users u', 'u.id_user = h.created_by')
                        ->where('h.no_pr', $kasbon->id_pr)
                        ->limit(1)->get()->row();
                    $this->trackAuditDbError();
                    $name = $maker->nm_lengkap ?? null;
                }
            }
            if (!empty($kasbon->no_kasbon_consultant)) {
                $name = $this->consultant_maker_name($kasbon->no_kasbon_consultant) ?: $name;
            }
            return $name ?: $default;
        }

        $isDirect = in_array($kat, ['direct payment', 'direct_payment'], true)
            || strpos($no_dokumen, 'DPM') === 0 || strpos($no_dokumen, 'DP-') === 0;
        if ($kat !== 'cash' && !$isDirect) {
            return $default;
        }
        // Nomor DPM juga dipakai dokumen Cash (tr_pr_non_po)
        $isCash = $kat === 'cash' || $this->db->get_where('tr_pr_non_po', ['no_non_po' => $no_dokumen])->num_rows() > 0;
        $this->trackAuditDbError();
        $name = $isCash ? $this->resolve_cash_pr_maker($no_dokumen) : $this->consultant_maker_name($no_dokumen);
        return $name ?: $default;
    }

    private function consultant_maker_name($id)
    {
        if (empty($this->consultant)) {
            return null;
        }
        $header = $this->consultant->select('created_by')->get_where('kons_tr_kasbon_project_header', ['id' => $id])->row();
        $this->trackAuditDbError($this->consultant);
        if (empty($header->created_by)) {
            return null;
        }
        $user = $this->consultant->query('SELECT nm_lengkap, username FROM users WHERE id_user = ? OR username = ?', [$header->created_by, $header->created_by])->row();
        $this->trackAuditDbError($this->consultant);
        return ($user->nm_lengkap ?? '') ?: ($user->username ?? null);
    }

    /**
     * Resolve company dari department_id lewat HRIS, dipakai sebagai fallback saat
     * departemen user belum tersalin ke db_sendigs_ss.departments (salinan lokal
     * bisa ketinggalan dari master di hr_sentral). HRIS = source of truth.
     *
     * Rantai: hr_sentral.departments.company_id (COM003/COM006/COM012)
     *         -> company_map() -> kons id -> kons_tr_company.nm_company
     *
     * @param string $department_id
     * @return array ['company_id' => string|null, 'company_nama' => string]
     */
    public function resolve_company_via_hris_dept($department_id)
    {
        $empty = ['company_id' => null, 'company_nama' => ''];
        if (empty($department_id) || empty($this->hris)) {
            return $empty;
        }

        $dept = $this->hris->select('company_id')->get_where('departments', ['id' => $department_id])->row();
        $this->trackAuditDbError($this->hris);
        if (empty($dept) || empty($dept->company_id)) {
            return $empty;
        }

        $company_map   = self::company_map();
        if (!isset($company_map[$dept->company_id])) {
            return $empty;
        }
        $kons_id = $company_map[$dept->company_id];

        $company_names = $this->get_company_names_lookup();
        $nama = isset($company_names[$kons_id]) ? $company_names[$kons_id] : '';

        return ['company_id' => $kons_id, 'company_nama' => $nama];
    }

    /**
     * Map no_dokumen => alasan reject TERAKHIR (untuk ditampilkan di bawah keperluan).
     */
    public function get_last_reject_map()
    {
        $out = [];
        $rows = $this->db->query("
            SELECT t.no_dokumen, t.alasan
            FROM tr_rp_reject_log t
            JOIN (
                SELECT no_dokumen, MAX(id) AS max_id
                FROM tr_rp_reject_log
                GROUP BY no_dokumen
            ) m ON m.no_dokumen = t.no_dokumen AND m.max_id = t.id
        ")->result();
        foreach ($rows as $r) {
            $out[$r->no_dokumen] = $r->alasan;
        }
        return $out;
    }

    /**
     * Histori lengkap reject satu dokumen (audit trail), terbaru dulu.
     */
    public function get_reject_history($no_dokumen)
    {
        $this->db->select('approver, rejected_at, alasan, no_pengajuan');
        $this->db->from('tr_rp_reject_log');
        $this->db->where('no_dokumen', $no_dokumen);
        $this->db->order_by('id', 'desc');
        return $this->db->get()->result();
    }
}

