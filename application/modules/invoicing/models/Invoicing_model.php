<?php
require_once dirname(__DIR__, 2) . '/pembatalan_invoice/libraries/Pembatalan_invoice_rules.php';
require_once __DIR__ . '/../libraries/Invoice_consulting.php';

class Invoicing_model extends BF_Model
{
    protected $viewPermission     = 'Invoicing.View';
    protected $addPermission      = 'Invoicing.Add';
    protected $managePermission = 'Invoicing.Manage';
    protected $deletePermission = 'Invoicing.Delete';

    protected $consultant;
    protected $accounting;

    public function __construct()
    {
        $this->consultant = $this->load->database('consultant', true);
        $this->accounting = $this->load->database('accounting', true);
    }

    public function generate_id()
    {
        $Ym             = date('ym');
        $srcMtr            = "SELECT MAX(id) as maxP FROM tr_invoicing WHERE id LIKE '%" . date('-y') . "%' ";
        $resultMtr        = $this->db->query($srcMtr)->result_array();
        $angkaUrut2        = $resultMtr[0]['maxP'] ?? '';
        $urutan2        = (int)substr($angkaUrut2, 0, 5);
        $urutan2++;
        $urut2            = sprintf('%05s', $urutan2);
        $kode_trans        = $urut2 . '-INV-' . int_to_roman(date('m')) . '-' . date('y');

        return $kode_trans;
    }

    public function generate_id_invoice_jurnal($nomor)
    {
        $Ym             = date('ym');
        $srcMtr            = "SELECT MAX(id) as maxP FROM tr_jurnal WHERE no_jurnal LIKE '%" . int_to_roman(date('m')) . "-" . date('-y') . "%' ";
        $resultMtr        = $this->db->query($srcMtr)->result_array();
        $angkaUrut2        = $resultMtr[0]['maxP'] ?? '';
        $urutan2        = (int)substr($angkaUrut2, 0, 5);
        $urutan2 = $urutan2 + $nomor;
        $urut2            = sprintf('%05s', $urutan2);
        $kode_trans        = $urut2 . '-AJV-' . int_to_roman(date('m')) . '-' . date('y');

        return $kode_trans;
    }

    /** Pilihan company tab Invoiced: hanya STM, VUCA, SUSTAIN (INV-R-23); kunci grup dipetakan ke id kons_tr_company. */
    const COMPANY_GROUPS = ['STM' => [7, 6, 1], 'VUCA' => [4], 'SUSTAIN' => [3]];

    /** Id company dari filter: satu atau banyak (string "STM,VUCA"), kunci grup atau id angka; nilai tidak valid diabaikan; digabung ATAU. */
    public static function company_ids($company)
    {
        $ids = [];
        foreach (array_slice(explode(',', is_scalar($company) ? (string)$company : ''), 0, 10) as $item) {
            $item = strtoupper(trim($item));
            if (isset(self::COMPANY_GROUPS[$item])) {
                $ids = array_merge($ids, array_map('intval', self::COMPANY_GROUPS[$item]));
            } elseif (preg_match('/^\d{1,10}$/', $item)) {
                $ids[] = (int)$item;
            }
        }
        return array_values(array_unique($ids));
    }

    /** Filter company (id angka atau kunci grup) dan Perlakuan PPN; nilai tidak valid diabaikan. Dipakai get_data_spk, card, dan ekspor. */
    public function filter_company_ppn($company, $ppn)
    {
        $ids = $this->company_ids($company);
        if ($ids) {
            $this->db->where('COALESCE(e.id, g.id) IN (' . implode(',', $ids) . ')', null, false);
        }
        if (is_scalar($ppn) && in_array((string)$ppn, ['PKP', 'WAPU', 'KB', 'UMKM'], true)) {
            $this->db->where('f.tax_treatment', (string)$ppn);
        }
    }

    /**
     * Satu-satunya sumber tab Invoiced (tabel, card, badge, ekspor), jadi jumlahnya selalu sama.
     * Konsultasi/Vuca dan non konsultasi (INV-R-28), tanggal invoice terbaru dulu.
     * $f: tahun ('all' = semua), bulan, company, ppn, search.
     */
    public function invoiced_rows(array $f)
    {
        $rows = array_merge($this->invoiced_consulting_rows($f), $this->invoiced_non_kons_rows($f));
        usort($rows, function ($a, $b) {
            return strcmp((string)($b->tanggal_invoice ?? ''), (string)($a->tanggal_invoice ?? '')) ?: strnatcmp((string)($b->id ?? ''), (string)($a->id ?? ''));
        });
        return $rows;
    }

    private function invoiced_period($column, array $f)
    {
        $year = $f['tahun'] ?? '';
        if ($year !== 'all') {
            $this->db->where('YEAR(' . $column . ') =', (is_scalar($year) && preg_match('/^\d{4}$/', (string)$year)) ? (int)$year : (int)date('Y'), false);
        }
        if (is_scalar($f['bulan'] ?? null) && preg_match('/^(?:[1-9]|1[0-2])$/', (string)$f['bulan'])) {
            $this->db->where('MONTH(' . $column . ') =', (int)$f['bulan'], false);
        }
    }

    private function invoiced_search(array $columns, array $f)
    {
        $q = is_scalar($f['search'] ?? null) ? trim((string)$f['search']) : '';
        if ($q === '') return;
        $this->db->group_start();
        foreach ($columns as $i => $col) {
            $i === 0 ? $this->db->like($col, $q, 'both') : $this->db->or_like($col, $q, 'both');
        }
        $this->db->group_end();
    }

    public function invoiced_consulting_rows(array $f)
    {
        $this->db->select('a.id, a.sts_invoice, a.id_spk_penawaran, a.term_payment, a.persen_payment, COALESCE(e.id, g.id) AS id_company, COALESCE(e.nm_company, g.nm_company) AS company_name, c.nm_customer, c.address AS spk_address, d.nm_paket AS nm_project, c.nm_project_leader, c.nm_sales, f.nm_customer AS invoice_customer, f.address AS invoice_address, f.no_invoice, f.tanggal_invoice, f.tanggal_invoice AS tgl_invoice_final, f.no_po, f.no_faktur, f.tax_treatment, f.consulting_version, f.total_nominal_jurnal, f.dpp_nilai_lain, f.ppn_jurnal, f.tagihan_ppn_jurnal, f.saldo_piutang');
        $this->db->from('kons_tr_plan_tagih_detail a');
        $this->db->join(DBCNL . '.kons_tr_penawaran b', 'b.id_quotation = a.id_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_spk_penawaran c', 'c.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_master_konsultasi_header d', 'd.id_konsultasi_h = c.id_project', 'left');
        $this->db->join(DBCNL . '.kons_tr_company e', 'e.id = b.company', 'left');
        $this->db->join(DBCNL . '.kons_tr_company g', 'g.id = c.id_company', 'left');
        $this->db->join('tr_invoicing f', 'f.id_detail_plan_tagih = a.id' . Pembatalan_invoice_rules::sql_aktif($this->db, 'f'), 'left');
        $this->db->where('a.status_terakhir', '1');
        $this->db->where('a.sts_invoice', '1');
        $this->invoiced_period('f.tanggal_invoice', $f);
        $this->filter_company_ppn($f['company'] ?? '', $f['ppn'] ?? '');
        $this->invoiced_search(['f.no_invoice', 'a.id_spk_penawaran', 'c.nm_customer', 'd.nm_paket', 'f.no_po', 'f.no_faktur', 'c.nm_project_leader', 'c.nm_sales', 'e.nm_company', 'g.nm_company'], $f);
        $this->db->group_by('a.id');
        $this->db->order_by('f.tanggal_invoice', 'desc');
        $this->db->order_by('a.id', 'desc');
        return $this->db->get()->result();
    }

    /** Invoice non konsultasi dipetakan ke nama kolom konsultasi: penawaran = SPK, keterangan = project, PIC = sales. */
    public function invoiced_non_kons_rows(array $f)
    {
        $this->db->select('a.id, a.id_penawaran AS id_spk_penawaran, a.no_invoice, a.tanggal_invoice, a.tanggal_invoice AS tgl_invoice_final, a.nm_customer, a.address AS invoice_address, b.address AS spk_address, a.no_po, a.no_faktur, a.tax_treatment, a.consulting_version, a.total_nominal_jurnal, a.dpp_nilai_lain, a.ppn_jurnal, a.tagihan_ppn_jurnal, a.saldo_piutang, a.sts_close, b.keterangan_penawaran AS nm_project, b.pic AS nm_sales, c.id AS id_company, c.nm_company AS company_name');
        if ($this->db->field_exists('sts_batal', 'tr_invoicing')) $this->db->select('a.sts_batal');
        $this->db->from('tr_invoicing a');
        $this->db->join(DBCNL . '.kons_tr_penawaran_non_konsultasi b', 'b.id_penawaran = a.id_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_company c', 'c.id = CASE WHEN a.consulting_version=3 THEN a.consulting_company_id ELSE b.id_company END', 'left', false);
        $this->db->where('a.non_kons', '1');
        $this->invoiced_period('a.tanggal_invoice', $f);
        $ids = $this->company_ids($f['company'] ?? '');
        if ($ids) $this->db->where('c.id IN (' . implode(',', $ids) . ')', null, false);
        $ppn = $f['ppn'] ?? '';
        if (is_scalar($ppn) && in_array((string)$ppn, ['PKP', 'WAPU', 'KB', 'UMKM'], true)) $this->db->where('a.tax_treatment', (string)$ppn);
        $this->invoiced_search(['a.no_invoice', 'a.id_penawaran', 'a.nm_customer', 'b.keterangan_penawaran', 'b.pic', 'a.no_po', 'a.no_faktur', 'c.nm_company'], $f);
        $this->db->order_by('a.tanggal_invoice', 'desc');
        $this->db->order_by('a.id', 'desc');
        $rows = $this->db->get()->result();
        foreach ($rows as $row) {
            $row->jenis = 'non_kons';
            $row->nm_project_leader = '';
            $row->term_payment = '';
            $row->persen_payment = '';
        }
        return $rows;
    }

    /** Jumlah card Total Invoiced (sen). Invoice lama tanpa angka v3 dihitung ke jumlah invoice tetapi tidak ke nominal. */
    public static function invoiced_totals(array $items)
    {
        $t = ['count' => count($items), 'gross' => 0, 'sales' => 0, 'ppn' => 0, 'saldo' => 0];
        foreach ($items as $item) {
            $m = self::money_for($item);
            if ($m === null) continue;
            foreach (['gross', 'sales', 'ppn', 'saldo'] as $k) $t[$k] += $m[$k];
        }
        return $t;
    }

    public static function tax_label_for($code)
    {
        $map = ['PKP' => 'PKP', 'WAPU' => 'WAPU', 'KB' => 'Kawasan Berikat', 'UMKM' => 'UMKM Non-PKP'];
        $code = strtoupper(trim((string)$code));
        return $code === '' ? '-' : ($map[$code] ?? $code);
    }

    /** Nilai invoice dalam sen, dari kolom tersimpan di tr_invoicing (semua versi: v3, Vuca, lama). */
    public static function money_for($item)
    {
        $c = function ($v) { return ($v < 0 ? -1 : 1) * Invoice_calculation::cents(number_format(abs((float)$v), 2, '.', '')); }; // saldo bisa negatif (lebih bayar)
        // Invoice non konsultasi lama tidak menyimpan angka jurnal: tampil "-" dan tidak dijumlahkan.
        if (($item->jenis ?? '') === 'non_kons' && (float)($item->total_nominal_jurnal ?? 0) == 0 && (float)($item->tagihan_ppn_jurnal ?? 0) == 0) return null;
        return ['sales' => $c($item->total_nominal_jurnal ?? 0), 'ppn' => $c($item->ppn_jurnal ?? 0), 'gross' => $c($item->tagihan_ppn_jurnal ?? 0), 'saldo' => $c($item->saldo_piutang ?? 0)];
    }

    public function get_data_spk()
    {
        $draw = $this->input->post('draw');
        $length = $this->input->post('length');
        $start = $this->input->post('start');
        $search = $this->input->post('search');
        $filter_status = $this->input->post('filter_status');
        $filter_tahun = $this->input->post('filter_tahun');
        $filter_bulan = $this->input->post('filter_bulan');
        $filter_company = $this->input->post('filter_company');
        $filter_ppn = $this->input->post('filter_ppn');

        if ($filter_status == 'invoiced') {
            // Paging di PHP karena baris berasal dari dua query (konsultasi + non konsultasi).
            $rows = $this->invoiced_rows(['tahun' => $filter_tahun, 'bulan' => $filter_bulan, 'company' => $filter_company,
                'ppn' => $filter_ppn, 'search' => $search['value'] ?? '']);
            $page = array_slice($rows, max(0, (int)$start), (int)$length > 0 ? (int)$length : null);
            $this->spk_response($draw, count($rows), $page, (int)$start, true);
            return;
        }

        // 'all' hanya berlaku untuk tab Invoiced (UMKM-FR-07 "Semua tahun"); kosong -> tahun berjalan.
        if ($filter_tahun === 'all' || empty($filter_tahun)) {
            $filter_tahun = date('Y');
        }

        $this->db->select('a.*, COALESCE(e.id, g.id) as id_company, COALESCE(e.nm_company, g.nm_company) as company_name, c.nm_customer, d.nm_paket as nm_project, c.nm_project_leader, c.nm_sales, f.no_invoice, f.tanggal_invoice as tgl_invoice_final, f.tax_treatment, f.consulting_version, f.total_nominal_jurnal, f.ppn_jurnal, f.tagihan_ppn_jurnal, f.total_akhir_jurnal, f.saldo_piutang');
        $this->db->from('kons_tr_plan_tagih_detail a');
        $this->db->join(DBCNL . '.kons_tr_penawaran b', 'b.id_quotation = a.id_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_tr_spk_penawaran c', 'c.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->join(DBCNL . '.kons_master_konsultasi_header d', 'd.id_konsultasi_h = c.id_project', 'left');
        $this->db->join(DBCNL . '.kons_tr_company e', 'e.id = b.company', 'left');
        $this->db->join(DBCNL . '.kons_tr_company g', 'g.id = c.id_company', 'left');
        $this->db->join('tr_invoicing f', 'f.id_detail_plan_tagih = a.id' . Pembatalan_invoice_rules::sql_aktif($this->db, 'f'), 'left');
        $this->db->where('a.status_terakhir', '1');
        $this->db->where("(IF(a.sts_invoice = '1', YEAR(f.tanggal_invoice), YEAR(a.tgl_aktual_plan_tagih)) = " . (int)$filter_tahun . ")");

        // Filter status berdasarkan sts_invoice di kons_tr_plan_tagih_detail
        if ($filter_status == 'uninvoiced') {
            $this->db->where('a.sts_invoice !=', '1');
        }

        // Filter tab Invoiced (INV-FR-02): bulan tanggal invoice dan company; nilai tidak valid diabaikan.
        if (is_scalar($filter_bulan) && preg_match('/^(?:[1-9]|1[0-2])$/', (string)$filter_bulan)) {
            $this->db->where('MONTH(f.tanggal_invoice) =', (int)$filter_bulan, false);
        }
        $this->filter_company_ppn($filter_company, $filter_ppn);
        if (!empty($search['value'])) {
            $this->db->group_start();
            $this->db->like('a.id_spk_penawaran', $search['value'], 'both');
            $this->db->or_like('c.nm_customer', $search['value'], 'both');
            $this->db->or_like('d.nm_paket', $search['value'], 'both');
            $this->db->or_like('c.nm_project_leader', $search['value'], 'both');
            $this->db->or_like('c.nm_sales', $search['value'], 'both');
            $this->db->or_like('e.nm_company', $search['value'], 'both');
            $this->db->or_like('g.nm_company', $search['value'], 'both');
            $this->db->or_like('f.no_invoice', $search['value'], 'both');
            $this->db->or_like('f.no_po', $search['value'], 'both');
            $this->db->or_like('f.no_faktur', $search['value'], 'both');
            $this->db->group_end();
        }

        $this->db->group_by('a.id');

        $db_clone = clone $this->db;
        $count_all = $db_clone->count_all_results();

        $this->db->group_by('a.id');
        $this->db->order_by('a.sts_invoice', 'asc');
        $this->db->order_by('a.id', 'desc');
        $this->db->limit($length, $start);

        $this->spk_response($draw, $count_all, $this->db->get()->result(), (int)$start, false);
    }

    private function spk_response($draw, $count_all, array $items, $start, $invoiced)
    {
        $hasil = [];
        $no = $start;

        foreach ($items as $item) {
            $no++;

            if (($item->jenis ?? '') === 'non_kons') {
                $hasil[] = $this->non_kons_invoiced_row($item, $no);
                continue;
            }

            $status = '<span class="badge bg-yellow">Uninvoiced</span>';
            $status2 = '';
            $fuUrl = '';
            if ($item->sts_invoice == '1') {
                $status = '<span class="badge bg-green">Invoiced</span>';
            }

            $option = '';
            $isVuca = ((string)($item->id_company ?? '') === '4' || trim((string)($item->company_name ?? '')) === 'Vuca');
            if ($item->sts_invoice != '1') {
                if ($isVuca) {
                    $option = '<a href="' . base_url('invoicing/add_invoice_vuca/' . $item->id) . '" class="btn btn-sm btn-success" title="Buat Invoice Vuca"><i class="fa fa-plus" aria-hidden="true"></i> Buat Invoice Vuca</a>';
                } else {
                    $option = '<a href="' . base_url('invoicing/add_invoice/' . $item->id) . '" class="btn btn-sm btn-primary" title="Buat Invoice"><i class="fa fa-plus" aria-hidden="true"></i> Buat Invoice</a>';
                }


            } else {
                $get_invoicing = $this->db->get_where('tr_invoicing', ['id_detail_plan_tagih' => $item->id]
                    + ($this->db->field_exists('sts_batal', 'tr_invoicing') ? ['sts_batal' => 0] : []))->row();

                if (!empty($get_invoicing)) {

                    $tipe_invoice = (!empty($get_invoicing)) ? $get_invoicing->tipe_invoice : '0';

                    if ($tipe_invoice == '1') {
                        $option = '<a href="' . base_url('invoicing/view_invoicing_vuca/' . $get_invoicing->id) . '" class="btn btn-sm btn-primary" title="View Invoice Vuca"><i class="fa fa-eye"></i></a>';
                    } else {
                        $option = '<a href="' . base_url('invoicing/view_invoicing/' . $get_invoicing->id) . '" class="btn btn-sm btn-primary" title="View Invoice"><i class="fa fa-eye"></i></a>';
                    }


                    $get_jurnal = $this->db->get_where('tr_jurnal', ['no_transaksi' => $get_invoicing->id, 'sts' => '1'])->result();
                    $get_penerimaan = $this->db->get_where('tr_penerimaan_piutang_detail', ['id_inv' => $get_invoicing->id])->result();
                    // Nomor invoice membuka invoice ini di Follow Up Piutang; invoice yang sudah di-close (di Follow Up) diberi label Close (mockup).
                    $fuUrl = site_url('follow_up_piutang') . '?open=' . rawurlencode((string) $get_invoicing->id);
                    if ((string) ($get_invoicing->sts_close ?? '') === '1') {
                        $status2 .= ' <span class="badge bg-gray">Close</span>';
                    }
                    if (empty($get_jurnal) && empty($get_penerimaan)) {
                        // if ($get_invoicing->tipe_invoice == '1') {
                        //     $option .= ' <a href="' . base_url('invoicing/edit_invoicing_vuca/' . $get_invoicing->id) . '" class="btn btn-sm btn-success" title="Revisi Invoice"><i class="fa fa-pencil"></i></a>';
                        // } else {
                        //     $option .= ' <a href="' . base_url('invoicing/edit_invoicing/' . $get_invoicing->id) . '" class="btn btn-sm btn-success" title="Revisi Invoice"><i class="fa fa-pencil"></i></a>';
                        // }
                    } else {
                        if (!empty($get_jurnal)) {
                            $status2 = '<span class="badge bg-red">Journaled</span>';
                        }
                    }

                    // Cetak invoice: layout Vuca untuk invoice Vuca dan invoice lama milik company Vuca. Kwitansi tetap mengikuti tipe_invoice.
                    if (Invoice_consulting::print_as_vuca($get_invoicing, $isVuca)) {
                        $option .= ' <a href="javascript:void(0);" class="btn btn-sm btn-info pilih_print_inv_vuca" title="Print Invoice" data-toggle="modal" data-target="#modal_print_vuca" data-id_inv="' . $get_invoicing->id . '"><i class="fa fa-print"></i></a>';
                    } else {
                        $option .= ' <a href="javascript:void(0);" class="btn btn-sm btn-info pilih_print_inv" title="Print Invoice" data-toggle="modal" data-target="#modal_print" data-id_inv="' . $get_invoicing->id . '"><i class="fa fa-print"></i></a>';
                    }
                    if ($get_invoicing->tipe_invoice == '1') {
                        $option .= ' <a href="javascript:void(0);" class="btn btn-sm btn-default pilih_print_kwitansi_vuca" title="Print Kwitansi" data-toggle="modal" data-target="#modal_print_kwitansi_vuca" data-id_inv="' . $get_invoicing->id . '"><i class="fa fa-file-pdf-o"></i></a>';
                    } else {
                        $option .= ' <a href="javascript:void(0);" class="btn btn-sm btn-default pilih_print_kwitansi" title="Print Kwitansi" data-toggle="modal" data-target="#modal_print_kwitansi" data-id_inv="' . $get_invoicing->id . '"><i class="fa fa-file-pdf-o"></i></a>';
                    }
                }




                if (!empty($get_invoicing)) {
                    $option .= (function_exists('activity_history_link') ? activity_history_link($get_invoicing->no_invoice, 'btn btn-sm btn-default') : '');
                }

                if ($invoiced && !empty($get_invoicing)) {
                    $option .= $this->receipt_buttons($get_invoicing->id, $item);
                }

                // $option .= ' <a href="' . base_url('invoicing/print_invoicing/' . $get_invoicing->id) . '" class="btn btn-sm btn-info" title="Print Invoice" target="_blank"><i class="fa fa-print"></i></a>';
            }

            $hasil[] = [
                'no' => $no,
                'no_invoice' => $item->no_invoice,
                'tanggal_invoice' => (!empty($item->tgl_invoice_final) && strpos((string)$item->tgl_invoice_final, '0000-00-00') !== 0) ? date('d/m/Y', strtotime($item->tgl_invoice_final)) : '-',
                'company' => $item->company_name,
                'no_spk' => $item->id_spk_penawaran,
                'customer' => $item->nm_customer,
                'project' => $item->nm_project,
                'project_leader' => $item->nm_project_leader,
                'sales' => $item->nm_sales,
                'status' => $status . $status2,
                'option' => $option,
                'fu_url' => $fuUrl
            ];
            if ($invoiced) {
                $last = &$hasil[count($hasil) - 1];
                $last['tax_label'] = self::tax_label_for($item->tax_treatment ?? '');
                $last['nilai'] = self::money_for($item);
                unset($last);
            }
        }

        echo json_encode([
            'draw' => intval($draw),
            'recordsTotal' => $count_all,
            'recordsFiltered' => $count_all,
            'data' => $hasil
        ]);
    }

    /** Customer dan alamat cetakan: isi invoice didahulukan, kosong -> data SPK (sama dengan cetak invoice). */
    public static function receipt_party($item)
    {
        $pick = function ($a, $b) { $a = trim((string)$a); return $a !== '' ? $a : trim((string)$b); };
        return ['customer' => $pick($item->invoice_customer ?? '', $item->nm_customer ?? ''),
            'address' => $pick($item->invoice_address ?? '', $item->spk_address ?? '')];
    }

    private static function invoiced_date($value)
    {
        return (!empty($value) && strpos((string)$value, '0000-00-00') !== 0) ? date('d/m/Y', strtotime($value)) : '-';
    }

    /** Format Y-m-d untuk nilai awal input tanggal; kosong bila tidak ada. */
    private static function invoiced_date_iso($value)
    {
        return (!empty($value) && strpos((string)$value, '0000-00-00') !== 0) ? date('Y-m-d', strtotime($value)) : '';
    }

    /** Aksi Cetak tanda terima dan Cetak alamat amplop (INV-R-27). data-* hanya mengisi modal; cetakan membaca ulang di server. */
    public function receipt_buttons($id_invoicing, $item)
    {
        $esc = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
        $party = self::receipt_party($item);
        $data = ' data-id_inv="' . $esc($id_invoicing) . '" data-company="' . $esc($item->id_company ?? '') . '" data-no="' . $esc($item->no_invoice ?? '')
            . '" data-date="' . $esc(self::invoiced_date($item->tgl_invoice_final ?? '')) . '" data-date-iso="' . $esc(self::invoiced_date_iso($item->tgl_invoice_final ?? '')) . '" data-customer="' . $esc($party['customer']) . '" data-address="' . $esc($party['address']) . '"';
        return ' <a href="javascript:void(0);" class="btn btn-sm btn-default pilih_print_tt" title="Print Tanda Terima"' . $data . '><i class="fa fa-file-text-o"></i></a>'
            . ' <a href="javascript:void(0);" class="btn btn-sm btn-default pilih_print_amplop" title="Print Alamat Amplop"' . $data . '><i class="fa fa-envelope-o"></i></a>';
    }

    /** Baris non konsultasi di tab Invoiced: aksi tab Non Konsultasi tanpa Edit; Closed tanpa Lihat. */
    private function non_kons_invoiced_row($item, $no)
    {
        $id = htmlspecialchars((string)$item->id, ENT_QUOTES, 'UTF-8');
        $closed = (string)($item->sts_close ?? '') === '1';
        $option = '';
        if (!$closed && has_permission($this->viewPermission)) {
            $option = '<a href="' . base_url('invoicing/view_invoice_non_kons/' . $item->id) . '" class="btn btn-sm btn-info" title="View Invoice Non Konsultasi"><i class="fa fa-eye"></i></a>';
        }
        $option .= ' <a href="javascript:void(0);" class="btn btn-sm btn-primary pilih_print_inv_non_kons" title="Print Invoice Non Konsultasi" data-toggle="modal" data-target="#modal_print_non_kons" data-id_inv="' . $id . '"><i class="fa fa-print"></i></a>';
        $option .= ' <a href="javascript:void(0);" class="btn btn-sm btn-default pilih_print_kwitansi" title="Print Kwitansi" data-toggle="modal" data-target="#modal_print_kwitansi" data-id_inv="' . $id . '"><i class="fa fa-file-pdf-o"></i></a>';
        $option .= (function_exists('activity_history_link') ? activity_history_link($item->no_invoice, 'btn btn-sm btn-default') : '');
        $option .= $this->receipt_buttons($item->id, $item);

        return [
            'no' => $no,
            'jenis' => 'non_kons',
            'no_invoice' => $item->no_invoice,
            'tanggal_invoice' => self::invoiced_date($item->tgl_invoice_final ?? ''),
            'company' => $item->company_name,
            'no_spk' => $item->id_spk_penawaran,
            'customer' => $item->nm_customer,
            'project' => $item->nm_project,
            'project_leader' => '',
            'sales' => '',
            'pic' => $item->nm_sales,
            'status' => !empty($item->sts_batal) ? '<span class="badge bg-red">Dibatalkan</span>'
                : '<span class="badge bg-green">Invoiced</span>' . ($closed ? ' <span class="badge bg-gray">Close</span>' : ''),
            'option' => $option,
            'fu_url' => '',
            'tax_label' => self::tax_label_for($item->tax_treatment ?? ''),
            'nilai' => self::money_for($item),
        ];
    }

    public function get_penawaran_non_konsultasi($id_penawaran)
    {
        $this->consultant->select('a.*');
        $this->consultant->from('kons_tr_penawaran_non_konsultasi a');
        $this->consultant->where('a.id_penawaran', $id_penawaran);
        return $this->consultant->get()->row();
    }

    public function get_detail_penawaran_non_konsultasi($id_penawaran)
    {
        $this->consultant->select('a.id, a.id_header, a.nm_item, a.qty, a.harga, a.total');
        $this->consultant->from('kons_tr_detail_penawaran_non_konsultasi a');
        $this->consultant->where('a.id_header', $id_penawaran);
        return $this->consultant->get()->result();
    }

    public function jurnal_invoicing_non_konsultasi($id_penawaran, $tanggal_invoice = null)
    {
        $get_penawaran = $this->get_penawaran_non_konsultasi($id_penawaran);

        $this->consultant->select('COALESCE(SUM(a.total), 0) as subtotal');
        $this->consultant->from('kons_tr_detail_penawaran_non_konsultasi a');
        $this->consultant->where('a.id_header', $id_penawaran);
        $get_subtotal = $this->consultant->get()->row();

        $total_nominal = $get_subtotal->subtotal ?? 0;

        $id_company = '1';
        $nm_company = 'STM-Vuca';

        $arr_coa_jurnal = ['1102-01-01', '2104-01-07', '1106-01-02', '4101-01-01'];

        $hasil_jurnal = '';

        $this->accounting->select('a.no_perkiraan, a.nama as nm_coa');
        $this->accounting->from('coa_master a');
        $this->accounting->where_in('a.no_perkiraan', $arr_coa_jurnal);
        $get_coa_jurnal = $this->accounting->get()->result_array();

        $no_coa_jurnal = 0;

        $total_debit = 0;
        $total_kredit = 0;

        foreach ($get_coa_jurnal as $item_coa_jurnal) {
            $no_coa_jurnal++;

            $debit = 0;
            $kredit = 0;

            if ($item_coa_jurnal['no_perkiraan'] == '1102-01-01') {
                // $total_nominal = (!empty($get_penawaran)) ? $get_penawaran->subtotal : 0;
                $dpp_lain_lain = ($total_nominal * 11 / 12);
                $ppn = ($dpp_lain_lain * 12 / 100);
                $pph = ($total_nominal * 2 / 100);
                $debit = ($total_nominal + $ppn - $pph);
            }

            if ($item_coa_jurnal['no_perkiraan'] == '2104-01-07') {
                // $total_nominal = (!empty($get_penawaran)) ? $get_penawaran->subtotal : 0;
                $dpp_lain_lain = ($total_nominal * 11 / 12);
                $ppn = ($dpp_lain_lain * 12 / 100);

                $kredit = $ppn;
            }

            if ($item_coa_jurnal['no_perkiraan'] == '1106-01-02') {
                // $total_nominal = (!empty($get_penawaran)) ? $get_penawaran->subtotal : 0;
                $pph = ($total_nominal * 2 / 100);
                $debit = $pph;
            }

            if ($item_coa_jurnal['no_perkiraan'] == '4101-01-01') {
                // $total_nominal = (!empty($get_penawaran)) ? $get_penawaran->subtotal : 0;
                $dpp_lain_lain = ($total_nominal * 11 / 12);
                $ppn = ($dpp_lain_lain * 12 / 100);
                $pph = ($total_nominal * 2 / 100);

                $kredit = $total_nominal;
            }

            $hasil_jurnal .= '<tr>';

            $hasil_jurnal .= '<td class="text-center">';
            $tgl_jurnal = !empty($tanggal_invoice) ? $tanggal_invoice : date('Y-m-d');
            $hasil_jurnal .= date('d-F-Y', strtotime($tgl_jurnal));
            $hasil_jurnal .= '<input type="hidden" name="tgl_jurnal_' . $no_coa_jurnal . '" value="' . date('Y-m-d', strtotime($tgl_jurnal)) . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= $item_coa_jurnal['no_perkiraan'];
            $hasil_jurnal .= '<input type="hidden" name="coa_jurnal_' . $no_coa_jurnal . '" value="' . $item_coa_jurnal['no_perkiraan'] . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= $nm_company;
            $hasil_jurnal .= '<input type="hidden" name="id_company_' . $no_coa_jurnal . '" value="' . $id_company . '">';
            $hasil_jurnal .= '<input type="hidden" name="nm_company_' . $no_coa_jurnal . '" value="' . $nm_company . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-center">';
            $hasil_jurnal .= $item_coa_jurnal['nm_coa'];
            $hasil_jurnal .= '<input type="hidden" name="nm_coa_' . $no_coa_jurnal . '" value="' . $item_coa_jurnal['nm_coa'] . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-right">';
            $hasil_jurnal .= number_format($debit);
            $hasil_jurnal .= '<input type="hidden" name="debit_' . $no_coa_jurnal . '" value="' . $debit . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '<td class="text-right">';
            $hasil_jurnal .= number_format($kredit);
            $hasil_jurnal .= '<input type="hidden" name="kredit_' . $no_coa_jurnal . '" value="' . $kredit . '">';
            $hasil_jurnal .= '</td>';

            $hasil_jurnal .= '</tr>';

            $total_debit += $debit;
            $total_kredit += $kredit;
        }

        $response = [
            'total_debit' => $total_debit,
            'total_kredit' => $total_kredit,
            'hasil_jurnal' => $hasil_jurnal
        ];

        return $response;
    }

    public function get_invoice($id)
    {
        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id', $id);
        $get_data = $this->db->get()->row();

        return $get_data;
    }

    public function get_invoice_non_kons($id_penawaran)
    {
        $this->db->select('a.*');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id_penawaran', $id_penawaran);
        $this->db->where('a.non_kons', '1');
        $get_data = $this->db->get()->result();

        return $get_data;
    }

    public function get_invoice_non_kons_detail($id_header)
    {
        $this->db->select('a.*');
        $this->db->from('tr_invoice_detail_non_kons a');
        $this->db->where('a.id_header', $id_header);
        $this->db->order_by('a.input_at', 'asc');
        $get_data = $this->db->get()->result();

        return $get_data;
    }

    public function get_list_penawaran_non_kons()
    {
        $this->consultant->select('a.*, b.nm_company');
        $this->consultant->from('kons_tr_penawaran_non_konsultasi a');
        $this->consultant->join('kons_tr_company b', 'b.id = a.id_company', 'left');
        $this->consultant->where('a.sts_quot', '1');
        $this->consultant->where('a.sts_deal', '1');
        $this->consultant->where('a.sts_close', '0');
        $get_data = $this->consultant->get()->result();

        return $get_data;
    }

    public function get_penawaran_non_kons($id_penawaran)
    {
        $this->consultant->select('a.*');
        $this->consultant->from('kons_tr_penawaran_non_konsultasi a');
        $this->consultant->where('a.id_penawaran', $id_penawaran);
        $get_data = $this->consultant->get()->row();

        return $get_data;
    }

    public function get_view_jurnal_invoice_non_kons($id)
    {
        $this->db->select('a.*');
        $this->db->from('tr_jurnal a');
        $this->db->where('a.no_transaksi', $id);
        $this->db->where('a.jenis_transaksi', 'Invoicing');
        $get_jurnal = $this->db->get()->result();

        $hasil_jurnal = '';
        $total_debit = 0;
        $total_kredit = 0;

        foreach ($get_jurnal as $item) {
            $hasil_jurnal .= '
                <tr>
                    <td class="text-center">' . date('Y-m-d', strtotime($item->tgl_jurnal)) . '</td>
                    <td class="text-center">' . $item->coa . '</td>
                    <td class="text-center">' . $item->nm_company . '</td>
                    <td class="text-center">' . $item->nm_coa . '</td>
                    <td class="text-right">' . number_format($item->debit) . '</td>
                    <td class="text-right">' . number_format($item->kredit) . '</td>
                </tr>
            ';

            $total_debit += $item->debit;
            $total_kredit += $item->kredit;
        }

        $response = [
            'hasil_jurnal' => $hasil_jurnal,
            'total_debit' => $total_debit,
            'total_kredit' => $total_kredit
        ];

        return $response;
    }

    public function total_invoiced_non_kons($id_penawaran)
    {
        $this->db->select('COALESCE(SUM(a.total_nominal), 0) as total');
        $this->db->from('tr_invoicing a');
        $this->db->where('a.id_penawaran', $id_penawaran);
        // Invoice yang dibatalkan tidak dihitung sudah diinvoice (PB-R-05).
        if ($this->db->field_exists('sts_batal', 'tr_invoicing')) $this->db->where('a.sts_batal', 0);
        $get_data = $this->db->get()->row();

        return $get_data->total;
    }

    /**
     * Preview nomor invoice berikutnya (read-only, tidak update sequence)
     *
     * @param string $id_company
     * @param string $tipe_invoice '0' untuk Sentral, '1' untuk VUCA
     * @return string format: XXX/{ENTITY}/{YEAR}
     */
    public function preview_no_invoice($id_company, $tipe_invoice = '0')
    {
        $tahun = date('Y');

        $kode_entitas = 'SSC';
        if (in_array($id_company, [1, 6, 7])) {
            $kode_entitas = 'STM';
        } elseif ($id_company == 4 || $tipe_invoice == '1') {
            $kode_entitas = 'VSB';
        }

        // Cek tabel sequence
        $table_exists = $this->db->query("SHOW TABLES LIKE 'ms_invoice_sequence'")->num_rows() > 0;

        if ($table_exists) {
            $seq_row = $this->db->get_where('ms_invoice_sequence', [
                'kode_entitas' => $kode_entitas,
                'tahun' => $tahun
            ])->row();

            if ($seq_row) {
                $sequence = (int)$seq_row->last_sequence + 1;
            } else {
                $sequence = $this->_get_max_sequence_from_invoicing($kode_entitas, $tahun);
            }
        } else {
            $sequence = $this->_get_max_sequence_from_invoicing($kode_entitas, $tahun);
        }

        return sprintf('%03d/%s/%d', $sequence, $kode_entitas, $tahun);
    }

    public function generate_no_invoice($id_company, $tipe_invoice = '0')
    {
        $tahun = date('Y');

        $kode_entitas = 'SSC';
        if (in_array($id_company, [1, 6, 7])) {
            $kode_entitas = 'STM';
        } elseif ($id_company == 4 || $tipe_invoice == '1') {
            $kode_entitas = 'VSB';
        }

        // Cek apakah tabel sequence exist
        $table_exists = $this->db->query("SHOW TABLES LIKE 'ms_invoice_sequence'")->num_rows() > 0;

        if ($table_exists) {
            // Atomic allocation also covers legacy Vuca/nonconsulting callers.
            $minimum = $this->_get_max_sequence_from_invoicing($kode_entitas, $tahun);
            if ($this->db->query('INSERT IGNORE INTO ms_invoice_sequence (kode_entitas,tahun,last_sequence,updated_at,updated_by) VALUES (?,?,?,?,?)',
                [$kode_entitas,$tahun,$minimum-1,date('Y-m-d H:i:s'),$this->auth->user_id()]) === false) {
                throw new RuntimeException('Gagal menyiapkan nomor invoice.');
            }
            if ($this->db->query('UPDATE ms_invoice_sequence SET last_sequence=LAST_INSERT_ID(GREATEST(last_sequence+1,?)),updated_at=?,updated_by=? WHERE kode_entitas=? AND tahun=?',
                [$minimum,date('Y-m-d H:i:s'),$this->auth->user_id(),$kode_entitas,$tahun]) === false) {
                throw new RuntimeException('Gagal mengalokasikan nomor invoice.');
            }
            $allocated = $this->db->query('SELECT LAST_INSERT_ID() AS sequence')->row();
            $sequence = (int)$allocated->sequence;
        } else {
            $sequence = $this->_get_max_sequence_from_invoicing($kode_entitas, $tahun);
        }

        return sprintf('%03d/%s/%d', $sequence, $kode_entitas, $tahun);
    }

    /**
     * Helper: ambil MAX sequence dari tr_invoicing (fallback logic)
     *
     * @param string $kode_entitas  STM/VSB/SSC
     * @param string $tahun         Year (e.g. 2026)
     * @return int   Next sequence number
     */
    private function _get_max_sequence_from_invoicing($kode_entitas, $tahun)
    {
        $query = "SELECT MAX(CAST(SUBSTRING_INDEX(no_invoice, '/', 1) AS UNSIGNED)) as max_seq 
                  FROM tr_invoicing 
                  WHERE no_invoice LIKE '%/" . $this->db->escape_like_str($kode_entitas) . "/" . $this->db->escape_like_str($tahun) . "'";
        $result = $this->db->query($query)->row();

        $sequence = 1;
        if (!empty($result) && !empty($result->max_seq)) {
            $sequence = (int)$result->max_seq + 1;
        }

        return $sequence;
    }

    /**
     * Cek apakah no_invoice sudah pernah digunakan (per company/tipe_invoice)
     *
     * @param string $no_invoice
     * @param string $tipe_invoice  '1' untuk VUCA, '0' atau null untuk Sentral
     * @return bool  true jika sudah ada (duplikat)
     */
    public function is_no_invoice_exists($no_invoice, $tipe_invoice = '0')
    {
        $this->db->from('tr_invoicing');
        $this->db->where('LOWER(no_invoice)', strtolower(trim($no_invoice)));

        if ($tipe_invoice == '1') {
            $this->db->where('tipe_invoice', '1');
        } else {
            $this->db->group_start();
            $this->db->where('tipe_invoice IS NULL');
            $this->db->or_where('tipe_invoice', '0');
            $this->db->or_where('tipe_invoice', '');
            $this->db->group_end();
        }

        return $this->db->count_all_results() > 0;
    }
}
