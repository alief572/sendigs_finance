<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
require_once dirname(__DIR__) . '/libraries/Penerimaan_calculation.php';

class Penerimaan_uang_model extends BF_Model
{

    protected $ENABLE_ADD;
    protected $ENABLE_MANAGE;
    protected $ENABLE_VIEW;
    protected $ENABLE_DELETE;

    public function __construct()
    {
        parent::__construct();

        $this->ENABLE_ADD     = has_permission('Penerimaan_Uang.Add');
        $this->ENABLE_MANAGE  = has_permission('Penerimaan_Uang.Manage');
        $this->ENABLE_VIEW    = has_permission('Penerimaan_Uang.View');
        $this->ENABLE_DELETE  = has_permission('Penerimaan_Uang.Delete');
    }

    public function generate_id()
    {
        $Ym             = date('ym');
        $srcMtr            = "SELECT MAX(no_surat) as maxP FROM tr_penerimaan_piutang WHERE no_surat LIKE '%/" . int_to_roman(date('m')) . "/" . date('y') . "%' ";
        $resultMtr        = $this->db->query($srcMtr)->result_array();
        $angkaUrut2        = $resultMtr[0]['maxP'] ?? '';
        $urutan2        = (int)substr($angkaUrut2, 0, 5);
        $urutan2++;
        $urut2            = sprintf('%05s', $urutan2);
        $kode_trans        = $urut2 . '/RKN-KRG/' . int_to_roman(date('m')) . '/' . date('y');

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

    public function get_alokasi_penerimaan()
    {
        $draw = $this->input->post('draw');
        $length = $this->input->post('length');
        $start = $this->input->post('start');
        $search = $this->input->post('search');

        $bank = $this->input->post('bank');

        $this->db->select('s.id as split_id, s.nominal as split_nominal, a.id as detail_id, a.tanggal_transaksi, a.keterangan, a.nominal_debit, a.nominal_kredit, a.saldo, a.reference_no, a.nilai_terpakai, b.nama as nama_bank_acc, b.rekening, c.nama_bank as nm_bank');
        $this->db->from('tr_alokasi_split s');
        $this->db->join('tr_alokasi_detail a', 'a.id = s.id_alokasi_detail');
        $this->db->join('ms_bank b', 'b.id = a.tipe_bank', 'left');
        $this->db->join('list_bank c', 'c.id = a.jenis_bank', 'left');
        $receiptKind = $this->input->post('receipt_kind') === 'deposit' ? 'deposit' : 'invoice';
        $this->db->where('s.jenis_alokasi', $receiptKind === 'deposit' ? 8 : 1);

        // Filter: Hanya memunculkan data untuk tahun 2025 ke atas (2024 ke bawah tidak dimunculkan)
        $this->db->where('YEAR(a.tanggal_transaksi) >=', 2025);

        $tab = $this->input->post('tab');
        if ($tab === 'draft') {
            $this->db->where('NOT EXISTS (SELECT 1 FROM tr_penerimaan_piutang p WHERE p.id_alokasi = s.id)', null, false);
        }

        if (!empty($bank)) {
            $this->db->where('a.tipe_bank', $bank);
        }
        if (!empty($search['value'])) {
            // Seperti mockup (hayOf/matchQ): setiap kata harus cocok di tanggal (beberapa format), keterangan, bank, nominal (dengan/tanpa pemisah) atau status.
            foreach (preg_split('/\s+/', trim((string)$search['value'])) as $word) {
                if ($word === '') continue;
                $digits = preg_replace('/[.,]/', '', $word);
                $this->db->group_start();
                $this->db->like('DATE_FORMAT(a.tanggal_transaksi,"%d-%M-%Y")', $word, 'both');
                $this->db->or_like('a.tanggal_transaksi', $word, 'both');
                $this->db->or_like('DATE_FORMAT(a.tanggal_transaksi,"%d/%m/%Y")', $word, 'both');
                $this->db->or_like('a.reference_no', $word, 'both');
                $this->db->or_like('b.nama', $word, 'both');
                $this->db->or_like('b.rekening', $word, 'both');
                $this->db->or_like('c.nama_bank', $word, 'both');
                $this->db->or_like('a.keterangan', $word, 'both');
                if ($digits !== '') $this->db->or_like("REPLACE(CAST(s.nominal AS CHAR), '.00', '')", $digits, 'both');
                if (stripos('draft', $word) === 0) $this->db->or_where('1 = 1', null, false);
                $this->db->group_end();
            }
        }
        $this->db->group_by('s.id');
        // Urutan mockup: tanggal transaksi naik, lalu id.
        $this->db->order_by('a.tanggal_transaksi', 'ASC');
        $this->db->order_by('s.id', 'ASC');


        $db_clone = clone $this->db;
        $count_all = $db_clone->count_all_results();

        $this->db->limit($length, $start);
        $get_data = $this->db->get()->result_array();

        $hasil = [];

        $no = (0 + $start);
        foreach ($get_data as $item) {
            $no++;

            $tgl_transaksi_bank = '';
            if ($item['tanggal_transaksi'] == '' || $item['tanggal_transaksi'] == '0000-00-00') {
                $tgl_transaksi_bank = 'PEND';
            } else {
                $tgl_transaksi_bank = date('d-F-Y', strtotime($item['tanggal_transaksi']));
            }

            $nominal = $item['split_nominal'];

            $status = '<span class="lbl draft">Draft</span>';

            $action = '<a href="' . base_url('penerimaan_uang/add_penerimaan_uang/' . $item['split_id']) . '" class="btn btn-primary btn-xs">Proses</a>';

            // Cek status berdasarkan apakah split ini sudah punya record penerimaan piutang
            $get_penerimaan = $this->db->get_where('tr_penerimaan_piutang', ['id_alokasi' => $item['split_id']])->row_array();
            if (!empty($get_penerimaan)) {
                $status = '<span class="badge bg-green">Used</span>';
                $action = '<button type="button" class="btn btn-sm btn-info detail" title="View Penerimaan Piutang" data-id="' . $get_penerimaan['id'] . '"><i class="fa fa-eye"></i></button>';
                
                // Check if journal has been posted
                $check_posted = $this->db->get_where('tr_jurnal', ['no_transaksi' => $get_penerimaan['no_surat'], 'sts' => '1'])->num_rows();
                if ($check_posted == 0) {
                    $action .= '&nbsp;<button type="button" class="btn btn-sm btn-danger rollback" title="Rollback Penerimaan Piutang" data-id="' . $get_penerimaan['id'] . '"><i class="fa fa-undo"></i></button>';
                }
            }

            $hasil[] = [
                'no' => $no,
                'tgl_transaksi_bank' => $tgl_transaksi_bank,
                'reference_no' => $item['reference_no'],
                'bank' => htmlspecialchars($item['nm_bank'] . ' - ' . $item['rekening'] . ' - ' . $item['nama_bank_acc'], ENT_QUOTES, 'UTF-8'),
                'keterangan' => htmlspecialchars((string)$item['keterangan'], ENT_QUOTES, 'UTF-8'),
                'nominal' => number_format($nominal),
                'status' => $status,
                'action' => $action
            ];
        }

        $response = [
            'draw' => intval($draw),
            'recordsTotal' => $count_all,
            'recordsFiltered' => $count_all,
            'data' => $hasil
        ];

        echo json_encode($response);
    }

    /** Daftar draft untuk tab (mockup viewPenerimaanList): seluruh baris belum diproses, filter/pencarian/paging dikerjakan di browser. */
    /** Draft penerimaan (alokasi yang belum diproses) untuk DataTables server-side. $kind: 'invoice' | 'deposit'. */
    public function get_draft_serverside($kind, $bank, $search, $start, $length, $orderCol, $orderDir)
    {
        // Draft yang berasal dari Unlocated membawa nomor UNL sebagai referensi (AP-R-35); tabel ada setelah migrasi unlocated_penerimaan/001.
        $unl = $this->db->table_exists('tr_unlocated_penerimaan');
        $from = ' FROM tr_alokasi_split s JOIN tr_alokasi_detail a ON a.id = s.id_alokasi_detail
                  LEFT JOIN ms_bank b ON b.id = a.tipe_bank LEFT JOIN list_bank c ON c.id = a.jenis_bank'
                  . ($unl ? ' LEFT JOIN tr_unlocated_penerimaan u ON u.id_alokasi_split = s.id' : '') . '
                  WHERE s.jenis_alokasi = ? AND YEAR(a.tanggal_transaksi) >= 2025
                  AND NOT EXISTS (SELECT 1 FROM tr_penerimaan_piutang p WHERE p.id_alokasi = s.id)';
        $params = array($kind === 'deposit' ? 8 : 1);
        $total = (int)$this->db->query('SELECT COUNT(*) AS n' . $from, $params)->row()->n;

        $filter = '';
        if ($bank !== '') { $filter .= ' AND b.id = ?'; $params[] = $bank; }
        if ($search !== '') {
            // shortcut: nominal dicari sebagai angka mentah (11305350), bukan teks berpemisah ribuan; ubah bila staf mengetik "11,305,350".
            $filter .= ' AND (a.keterangan LIKE ? OR b.nama LIKE ? OR b.rekening LIKE ? OR c.nama_bank LIKE ? OR a.tanggal_transaksi LIKE ? OR CAST(s.nominal AS CHAR) LIKE ?' . ($unl ? ' OR u.no_unlocated LIKE ?' : '') . ')';
            $like = '%' . $search . '%';
            for ($i = 0; $i < ($unl ? 7 : 6); $i++) $params[] = $like;
        }
        $filtered = (int)$this->db->query('SELECT COUNT(*) AS n' . $from . $filter, $params)->row()->n;

        $columns = array(1 => 'a.tanggal_transaksi', 2 => 'c.nama_bank', 3 => 'a.keterangan', 4 => 's.nominal');
        $orderBy = ($columns[$orderCol] ?? 'a.tanggal_transaksi') . (strtolower($orderDir) === 'desc' ? ' DESC' : ' ASC');
        $page = $this->db->query(
            'SELECT s.id, s.nominal, a.tanggal_transaksi AS tgl, a.keterangan AS ket, b.nama AS bank_acc, b.rekening, c.nama_bank' . ($unl ? ', u.no_unlocated' : ', NULL AS no_unlocated') . $from . $filter . " ORDER BY $orderBy, s.id ASC LIMIT ?, ?",
            array_merge($params, array((int)$start, (int)$length))
        )->result_array();

        $rows = array();
        foreach ($page as $r) {
            $rows[] = array(
                'id' => (int)$r['id'],
                'tgl' => !empty($r['tgl']) && $r['tgl'] !== '0000-00-00' ? substr((string)$r['tgl'], 0, 10) : '',
                'bank' => trim(($r['nama_bank'] ?? '') . ' - ' . ($r['rekening'] ?? '') . ' - ' . ($r['bank_acc'] ?? ''), ' -'),
                'ket' => (string)$r['ket'] . (!empty($r['no_unlocated']) ? ' · Dari Unlocated ' . $r['no_unlocated'] . ' · jurnal penerimaan: Debit Penerimaan Belum Teridentifikasi (bukan Bank)' : ''),
                'unlocated' => $r['no_unlocated'] ?: null,
                'nominal' => (float)$r['nominal']
            );
        }
        return array('rows' => $rows, 'recordsTotal' => $total, 'recordsFiltered' => $filtered);
    }

    /** Angka pada tab (mockup tabs()): draft invoice, draft kwitansi deposit, dan penerimaan yang sudah diproses; tidak terpengaruh filter. */
    public function get_tab_counts()
    {
        $count = function ($jenis) {
            $row = $this->db->query(
                "SELECT COUNT(*) AS n FROM tr_alokasi_split s JOIN tr_alokasi_detail a ON a.id = s.id_alokasi_detail
                 WHERE s.jenis_alokasi = ? AND YEAR(a.tanggal_transaksi) >= 2025
                 AND NOT EXISTS (SELECT 1 FROM tr_penerimaan_piutang p WHERE p.id_alokasi = s.id)", array($jenis))->row_array();
            return (int)($row['n'] ?? 0);
        };
        $used = $this->db->query('SELECT COUNT(*) AS n FROM tr_penerimaan_piutang')->row_array();
        return array('invoice' => $count(1), 'deposit' => $count(8), 'report' => (int)($used['n'] ?? 0));
    }

    public function getListBank()
    {
        $this->db->select('a.id, a.bank, a.rekening, a.nama, a.coa_bank, b.nama_bank');
        $this->db->from('ms_bank a');
        $this->db->join('list_bank b', 'b.id = a.bank', 'left');
        $this->db->where('a.deleted', '0');
        $get_list_bank = $this->db->get()->result_array();

        return $get_list_bank;
    }

    /** Remaining adjustment, based on PPh actually credited in receipt journals. */
    public function remaining_receipt_pph($invoice, $choice)
    {
        if (!in_array($choice, array('Y', 'N'), true)) {
            throw new InvalidArgumentException('Pilihan PPh tidak valid.');
        }
        $total = Penerimaan_calculation::cents($invoice['pph_jurnal']);
        $used = 0;
        $seen = array();
        $credits = array();
        $snapshotCredits = null;
        $coa = (string)$invoice['tipe_invoice'] === '1' ? '1106-01-05' : '1106-01-02';
        $history = $this->db->get_where('tr_penerimaan_piutang_detail', array('id_inv'=>$invoice['id']))->result_array();
        foreach ($history as $receipt) {
            $number = $receipt['id_header'];
            if (isset($seen[$number])) { throw new InvalidArgumentException('Riwayat penerimaan invoice ambigu; perlu rekonsiliasi.'); }
            $seen[$number] = true;
            $headers = $this->db->get_where('tr_penerimaan_piutang', array('no_surat'=>$number))->result_array();
            if (count($headers) !== 1 || $headers[0]['pph23_dipotong'] !== $choice) {
                throw new InvalidArgumentException('Pilihan PPh harus sama dengan riwayat penerimaan invoice.');
            }
            if ($choice === 'Y' || $total === 0) { continue; }
            // Penerimaan basis bruto (mockup): anggaran PPh invoice tidak dihitung dari jurnal, dan tidak ada penyesuaian PPh.
            $mark = json_decode($receipt['consulting_snapshot'] ?? '', true);
            if (is_array($mark) && !empty($mark['gross_basis'])) { continue; }

            $journals = $this->db->get_where('tr_jurnal', array('no_transaksi'=>$number))->result_array();
            $matches = array();
            foreach ($journals as $journal) {
                if ($journal['jenis_transaksi'] === 'Penerimaan Piutang' && $journal['coa'] === $coa
                    && $journal['keterangan'] === $journal['nm_coa'] . ' - ' . $invoice['no_invoice']) {
                    $matches[] = $journal;
                }
            }
            if (empty($journals)) {
                // Legacy receipts can retain their balance snapshots without journal rows.
                // Reconstruct only when the entire invoice balance chain is consistent.
                if ($snapshotCredits === null) {
                    $snapshotCredits = $this->receipt_snapshot_pph($invoice, $history);
                }
                $credit = $snapshotCredits[$number];
            } else {
                if (count($matches) !== 1) { throw new InvalidArgumentException('Jurnal PPh riwayat invoice tidak lengkap atau ambigu; perlu rekonsiliasi.'); }
                $credit = Penerimaan_calculation::cents($matches[0]['kredit']) - Penerimaan_calculation::cents($matches[0]['debit']);
            }
            if ($credit < 0) { throw new InvalidArgumentException('Jurnal PPh riwayat tidak valid.'); }
            $credits[$number] = $credit;
            $used += $credit;
        }
        if ($snapshotCredits !== null && $credits != $snapshotCredits) {
            throw new InvalidArgumentException('Jurnal dan saldo riwayat invoice tidak konsisten; perlu rekonsiliasi.');
        }
        if ($used > $total) { throw new InvalidArgumentException('PPh riwayat melebihi PPh invoice; perlu rekonsiliasi.'); }
        return $choice === 'Y' ? 0 : $total - $used;
    }

    /** PPh 23 default mockup = max(0, 2% x Penjualan - PPh yang sudah terpakai); dibatasi anggaran PPh invoice (sen). */
    public function default_pph($invoice, $budgetCents)
    {
        $sales = Penerimaan_calculation::cents($invoice['total_nominal_jurnal']);
        $used = max(0, Penerimaan_calculation::cents($invoice['pph_jurnal']) - (int)$budgetCents);
        return min((int)$budgetCents, max(0, Invoice_calculation::ratio($sales, 2, 100) - $used));
    }

    /** Invoice lama sudah ber-basis bruto (mockup) bila ada penerimaannya yang bertanda gross_basis; saldo_piutang tidak lagi ditambah anggaran PPh. */
    public function legacy_gross_base($invoice)
    {
        foreach ($this->db->get_where('tr_penerimaan_piutang_detail', array('id_inv' => $invoice['id']))->result_array() as $receipt) {
            $mark = json_decode($receipt['consulting_snapshot'] ?? '', true);
            if (is_array($mark) && !empty($mark['gross_basis'])) { return true; }
        }
        return false;
    }

    /**
     * Anggaran PPh invoice lama pada penerimaan "Dipotong" (Y): PPh invoice dikurangi kredit PPh 23 Disetor dari penerimaan Y sebelumnya.
     * Riwayat Y selama ini tidak pernah diparse (tidak ada kredit PPh), jadi jurnal yang kosong/ambigu dianggap 0 dan tidak melempar.
     * Pilihan Y/N riwayat tetap harus sama dengan pilihan sekarang.
     */
    public function deducted_pph_budget($invoice)
    {
        $total = Penerimaan_calculation::cents($invoice['pph_jurnal']);
        if ($total === 0) { return 0; }
        $coa = (string)$invoice['tipe_invoice'] === '1' ? '1106-01-05' : '1106-01-02';
        $used = 0; $seen = array();
        foreach ($this->db->get_where('tr_penerimaan_piutang_detail', array('id_inv'=>$invoice['id']))->result_array() as $receipt) {
            $number = $receipt['id_header'];
            if (isset($seen[$number])) { throw new InvalidArgumentException('Riwayat penerimaan invoice ambigu; perlu rekonsiliasi.'); }
            $seen[$number] = true;
            $headers = $this->db->get_where('tr_penerimaan_piutang', array('no_surat'=>$number))->result_array();
            if (count($headers) !== 1 || $headers[0]['pph23_dipotong'] !== 'Y') {
                throw new InvalidArgumentException('Pilihan PPh harus sama dengan riwayat penerimaan invoice.');
            }
            $mark = json_decode($receipt['consulting_snapshot'] ?? '', true);
            if (is_array($mark) && !empty($mark['gross_basis'])) { $used += (int)$mark['pph_used']; continue; }
            $matches = array();
            foreach ($this->db->get_where('tr_jurnal', array('no_transaksi'=>$number))->result_array() as $journal) {
                if ($journal['jenis_transaksi'] === 'Penerimaan Piutang' && $journal['coa'] === $coa
                    && $journal['keterangan'] === $journal['nm_coa'] . ' - ' . $invoice['no_invoice']) {
                    $matches[] = $journal;
                }
            }
            if (count($matches) === 1) {
                $credit = Penerimaan_calculation::cents($matches[0]['kredit']) - Penerimaan_calculation::cents($matches[0]['debit']);
                if ($credit > 0) { $used += $credit; }
            }
        }
        return max(0, $total - $used);
    }

    /** Prove prior adjustments from the full chain of saved receipt balances. */
    private function receipt_snapshot_pph($invoice, $history)
    {
        foreach ($history as $receipt) {
            foreach (array('id', 'id_header', 'penerimaan', 'biaya_admin', 'sisa_piutang') as $field) {
                if (!isset($receipt[$field]) || $receipt[$field] === '') {
                    throw new InvalidArgumentException('Rincian saldo penerimaan lama tidak lengkap; perlu rekonsiliasi.');
                }
            }
            if (!ctype_digit((string)$receipt['id']) || (int)$receipt['id'] <= 0) {
                throw new InvalidArgumentException('Urutan penerimaan lama tidak valid; perlu rekonsiliasi.');
            }
        }
        usort($history, function ($a, $b) { return (int)$a['id'] <=> (int)$b['id']; });
        $balance = Penerimaan_calculation::cents($invoice['total_akhir_jurnal']);
        $totalPph = Penerimaan_calculation::cents($invoice['pph_jurnal']);
        $used = 0;
        $credits = array();
        $previousId = null;
        foreach ($history as $receipt) {
            $cash = Penerimaan_calculation::cents($receipt['penerimaan']);
            $admin = Penerimaan_calculation::cents($receipt['biaya_admin']);
            $remaining = Penerimaan_calculation::cents($receipt['sisa_piutang']);
            $adjustment = $cash + $admin - ($balance - $remaining);
            if ($previousId === (int)$receipt['id'] || min($balance, $cash, $admin, $remaining, $adjustment) < 0
                || $remaining > $balance || $adjustment > $cash || $used + $adjustment > $totalPph) {
                throw new InvalidArgumentException('Rantai saldo penerimaan lama tidak konsisten; perlu rekonsiliasi.');
            }
            $previousId = (int)$receipt['id'];
            $credits[$receipt['id_header']] = $adjustment;
            $used += $adjustment;
            $balance = $remaining;
        }
        if ($balance !== Penerimaan_calculation::cents($invoice['saldo_piutang'])) {
            throw new InvalidArgumentException('Saldo invoice berbeda dari rincian penerimaan terakhir; perlu rekonsiliasi.');
        }
        return $credits;
    }

    /**
     * Resolve split allocation first, falling back to a legacy detail allocation.
     * @return array|null ['split' => row|null, 'detail' => row, 'is_legacy' => bool]
     */
    public function resolve_alokasi($id_alokasi)
    {
        if (empty($id_alokasi)) {
            return null;
        }

        // Step 1: Check tr_alokasi_split first
        $split = $this->db->get_where('tr_alokasi_split', ['id' => $id_alokasi])->row_array();

        if (!empty($split)) {
            // Found in split table — join to tr_alokasi_detail via id_alokasi_detail
            $detail = $this->db->get_where('tr_alokasi_detail', ['id' => $split['id_alokasi_detail']])->row_array();

            if (empty($detail)) {
                // Data integrity issue: split references non-existent detail
                log_message('error', 'resolve_alokasi: tr_alokasi_split.id=' . $id_alokasi . ' references non-existent tr_alokasi_detail.id=' . $split['id_alokasi_detail']);
                return null;
            }

            return [
                'split'     => $split,
                'detail'    => $detail,
                'is_legacy' => false
            ];
        }

        // Step 2: Not found in split — try tr_alokasi_detail directly (legacy path)
        $detail = $this->db->get_where('tr_alokasi_detail', ['id' => $id_alokasi])->row_array();

        if (!empty($detail)) {
            return [
                'split'     => null,
                'detail'    => $detail,
                'is_legacy' => true
            ];
        }

        // Step 3: Not found in either table
        log_message('error', 'resolve_alokasi: id_alokasi=' . $id_alokasi . ' not found in tr_alokasi_split or tr_alokasi_detail');
        return null;
    }

    public function getDistinctYears()
    {
        $rows = $this->db->query("SELECT DISTINCT YEAR(COALESCE(a.tanggal_transaksi, p.created_date)) as yr FROM tr_penerimaan_piutang p LEFT JOIN tr_alokasi_split s ON s.id = p.id_alokasi LEFT JOIN tr_alokasi_detail a ON a.id = s.id_alokasi_detail WHERE p.created_date IS NOT NULL ORDER BY yr DESC")->result_array();
        $years = array();
        foreach ($rows as $r) {
            if (!empty($r['yr'])) $years[] = (string)$r['yr'];
        }
        if (empty($years)) {
            $years = array(date('Y'), (string)((int)date('Y') - 1));
        }
        return $years;
    }

    private function receipt_kind_expression()
    {
        $dep = "EXISTS (SELECT 1 FROM tr_penerimaan_piutang_detail dk JOIN tr_invoicing ik ON ik.id=dk.id_inv WHERE dk.id_header=p.no_surat AND ik.tax_treatment='DEP')";
        $ordinary = "EXISTS (SELECT 1 FROM tr_penerimaan_piutang_detail dk LEFT JOIN tr_invoicing ik ON ik.id=dk.id_inv WHERE dk.id_header=p.no_surat AND (ik.tax_treatment IS NULL OR ik.tax_treatment<>'DEP'))";
        return "COALESCE(p.jenis_penerimaan, CASE WHEN $dep AND NOT $ordinary THEN 'deposit' WHEN NOT $dep THEN 'invoice' ELSE 'mixed' END)";
    }

    /** Daftar company (STM/VUCA/SUSTAIN) dari filter: string "STM,VUCA" atau array; unik, tanpa kosong, maksimal 3. */
    private function company_wanted($company)
    {
        $out = array();
        foreach (is_array($company) ? $company : explode(',', is_scalar($company) ? (string)$company : '') as $c) {
            $c = strtoupper(trim((string)$c));
            if (in_array($c, array('STM', 'VUCA', 'SUSTAIN'), true) && !in_array($c, $out, true)) $out[] = $c;
        }
        return $out;
    }

    /** Nama company baris cocok ke salah satu company terpilih (gabungan ATAU). */
    private function company_hit($coName, $company)
    {
        foreach ($this->company_wanted($company) as $c) if (stripos((string)$coName, $c) !== false) return true;
        return false;
    }

    public function get_report_data($year = '', $month = '', $company = '', $search = '', $kind = '', $customer = '')
    {
        $this->db->select('p.id, p.no_surat, p.id_alokasi, p.id_customer, p.nm_customer, p.nominal_penerimaan_bank, p.pph23_dipotong, p.created_date, ' .
            'd.id as detail_id, d.id_inv, d.penerimaan, d.biaya_admin, d.sisa_piutang, d.pph23, d.consulting_snapshot, ' .
            'i.no_invoice, i.tax_treatment, i.total_akhir_jurnal, i.total_nominal_jurnal, i.ppn_jurnal, ' .
            'a.tanggal_transaksi, a.keterangan, ' .
            'b.nama as nama_bank_acc, b.rekening, c.nama_bank as nm_bank');
        $this->db->from('tr_penerimaan_piutang p');
        $this->db->join('tr_penerimaan_piutang_detail d', 'd.id_header = p.no_surat', 'left');
        $this->db->join('tr_invoicing i', 'i.id = d.id_inv', 'left');
        $this->db->join('tr_alokasi_split s', 's.id = p.id_alokasi', 'left');
        $this->db->join('tr_alokasi_detail a', 'a.id = COALESCE(s.id_alokasi_detail, p.id_alokasi)', 'left');
        $this->db->join('ms_bank b', 'b.id = a.tipe_bank', 'left');
        $this->db->join('list_bank c', 'c.id = a.jenis_bank', 'left');
        if (in_array($kind, array('invoice','deposit'), true)) $this->db->where($this->receipt_kind_expression().' = '.$this->db->escape($kind), null, false);
        if (is_scalar($customer) && (string)$customer !== '') $this->db->where('p.id_customer', $customer);

        if (!empty($year)) {
            $this->db->where('(YEAR(a.tanggal_transaksi) = ' . (int)$year . ' OR (a.tanggal_transaksi IS NULL AND YEAR(p.created_date) = ' . (int)$year . '))');
        }
        if (!empty($month)) {
            $this->db->where('(MONTH(a.tanggal_transaksi) = ' . (int)$month . ' OR (a.tanggal_transaksi IS NULL AND MONTH(p.created_date) = ' . (int)$month . '))');
        }
        if (!empty($search)) {
            // Pencarian per kata yang sama dengan get_report_penerimaan_serverside (mockup hayOf/matchQ).
            foreach (preg_split('/\s+/', trim((string)$search)) as $word) {
                if ($word === '') continue;
                $like = '%' . $word . '%';
                $digits = '%' . preg_replace('/[.,]/', '', $word) . '%';
                $this->db->where("(p.no_surat LIKE " . $this->db->escape($like) . " OR p.nm_customer LIKE " . $this->db->escape($like)
                    . " OR i.no_invoice LIKE " . $this->db->escape($like) . " OR a.keterangan LIKE " . $this->db->escape($like)
                    . " OR b.nama LIKE " . $this->db->escape($like) . " OR c.nama_bank LIKE " . $this->db->escape($like)
                    . " OR DATE_FORMAT(COALESCE(a.tanggal_transaksi, p.created_date), '%d-%M-%Y') LIKE " . $this->db->escape($like)
                    . " OR DATE(COALESCE(a.tanggal_transaksi, p.created_date)) LIKE " . $this->db->escape($like)
                    . " OR DATE_FORMAT(COALESCE(a.tanggal_transaksi, p.created_date), '%d/%m/%Y') LIKE " . $this->db->escape($like)
                    . " OR REPLACE(CAST(p.nominal_penerimaan_bank AS CHAR), '.00', '') LIKE " . $this->db->escape($digits)
                    . " OR (CASE p.pph23_dipotong WHEN 'Y' THEN 'Potong PPh 23' ELSE 'Tidak potong PPh 23' END) LIKE " . $this->db->escape($like)
                    . " OR (CASE i.tax_treatment WHEN 'KB' THEN 'Kawasan Berikat' WHEN 'UMKM' THEN 'UMKM Non-PKP' WHEN 'DEP' THEN 'Deposit' ELSE i.tax_treatment END) LIKE " . $this->db->escape($like) . ")", null, false);
            }
        }

        // Urutan mockup (reportData): tanggal naik, lalu id.
        $this->db->order_by('COALESCE(a.tanggal_transaksi, p.created_date) ASC', '', false);
        $this->db->order_by('p.id', 'ASC');
        $this->db->order_by('d.id', 'ASC');

        $rows = $this->db->get()->result_array();

        // Group rows by p.id
        $groups = array();
        foreach ($rows as $r) {
            $r = Penerimaan_calculation::receipt_detail($r);
            $pid = $r['id'];
            $snap = json_decode($r['consulting_snapshot'] ?? '', true);
            $coName = array('7'=>'STM','3'=>'SUSTAIN','4'=>'VUCA')[(string)($snap['owner']['id'] ?? '')] ?? ($snap['owner']['nm_company'] ?? '');
            if (empty($coName)) {
                $bankStr = strtoupper(($r['nm_bank'] ?? '') . ' ' . ($r['nama_bank_acc'] ?? ''));
                if (strpos($bankStr, 'VUCA') !== false) $coName = 'VUCA';
                elseif (strpos($bankStr, 'SUSTAIN') !== false) $coName = 'SUSTAIN';
                else $coName = 'STM';
            }

            if ($this->company_wanted($company) && !$this->company_hit($coName, $company)) {
                continue;
            }

            // Tanpa perlakuan PPN tersimpan (invoice lama) dibiarkan kosong; tidak ditebak dari nilai PPN.
            $taxCode = Penerimaan_calculation::stored_tax_code($snap, $r['tax_treatment'] ?? '');

            if (!isset($groups[$pid])) {
                // Nama bank lengkap seperti mockup (b.name): "Bank - rekening - nama akun".
                $bankName = trim(($r['nm_bank'] ?? '') . ' - ' . ($r['rekening'] ?? '') . ' - ' . ($r['nama_bank_acc'] ?? ''), ' -');
                if (empty($bankName)) $bankName = 'Bank';

                $checkPosted = $this->db->get_where('tr_jurnal', array('no_transaksi' => $r['no_surat'], 'sts' => '1'))->num_rows();

                $groups[$pid] = array(
                    'id' => $r['id'],
                    'no_surat' => $r['no_surat'],
                    'tanggal_transaksi' => (int)($snap['calculation_version'] ?? 0) === 4 ? $snap['date'] : ($r['tanggal_transaksi'] ?: $r['created_date']),
                    'bank_name' => $bankName,
                    'keterangan' => $r['keterangan'] ?: '-',
                    'nm_customer' => $r['nm_customer'],
                    'nominal_penerimaan_bank' => $r['nominal_penerimaan_bank'],
                    'pph23_dipotong' => $r['pph23_dipotong'],
                    'company_main' => $coName,
                    'is_posted' => ($checkPosted > 0),
                    'details' => array()
                );
            }

            $groups[$pid]['details'][] = array(
                'detail_id' => $r['detail_id'],
                'id_inv' => $r['id_inv'],
                'no_invoice' => $r['no_invoice'] ?: '-',
                'company_name' => $coName,
                'tax_treatment' => $taxCode,
                'total_akhir_jurnal' => $r['total_akhir_jurnal'] ?: $r['total_nominal_jurnal'],
                'penerimaan' => $r['penerimaan'],
                'biaya_admin' => $r['biaya_admin'],
                'sisa_piutang' => $r['sisa_piutang'],
                'pph23' => $r['pph23'],
                'dep' => $r['dep'] ?? '0.00',
                'lebih' => $r['lebih'] ?? '0.00'
            );
        }

        return array_values($groups);
    }

    public function get_report_penerimaan_serverside($year = '', $month = '', $company = '', $search = '', $start = 0, $length = 10, $orderCol = 1, $orderDir = 'desc', $kind = '', $customer = '')
    {
        // 1. Total records (unfiltered count)
        $qTotal = $this->db->query("SELECT COUNT(*) as total FROM tr_penerimaan_piutang");
        $rowTotal = $qTotal->row_array();
        $recordsTotal = (int)($rowTotal['total'] ?? 0);

        // 2. Build filter conditions
        $whereClauses = array();
        $params = array();
        if (in_array($kind, array('invoice','deposit'), true)) { $whereClauses[] = $this->receipt_kind_expression().' = ?'; $params[] = $kind; }
        if (is_scalar($customer) && (string)$customer !== '') { $whereClauses[]='p.id_customer = ?'; $params[]=$customer; }

        if (!empty($year)) {
            $whereClauses[] = "(YEAR(a.tanggal_transaksi) = ? OR (a.tanggal_transaksi IS NULL AND YEAR(p.created_date) = ?))";
            $params[] = (int)$year;
            $params[] = (int)$year;
        }
        if (!empty($month)) {
            $whereClauses[] = "(MONTH(a.tanggal_transaksi) = ? OR (a.tanggal_transaksi IS NULL AND MONTH(p.created_date) = ?))";
            $params[] = (int)$month;
            $params[] = (int)$month;
        }
        $wantedCompanies = $this->company_wanted($company);
        if ($wantedCompanies) {
            $ownerIds = array('STM' => '7', 'SUSTAIN' => '3', 'VUCA' => '4');
            $legacyBy = array(
                'VUCA' => "b.nama LIKE '%VUCA%'",
                'SUSTAIN' => "b.nama LIKE '%SUSTAIN%'",
                'STM' => "(b.nama LIKE '%Sentral Tehnologi Managemen%' OR (b.nama NOT LIKE '%VUCA%' AND b.nama NOT LIKE '%SUSTAIN%'))",
            );
            $legacyParts = array(); $owners = array();
            foreach ($wantedCompanies as $c) { $legacyParts[] = $legacyBy[$c]; $owners[] = $ownerIds[$c]; }
            $legacyCompany = '(' . implode(' OR ', $legacyParts) . ')';
            $ph = implode(',', array_fill(0, count($owners), '?'));
            $whereClauses[] = "((p.consulting_batch=3 AND EXISTS (SELECT 1 FROM tr_penerimaan_piutang_detail dc WHERE dc.id_header=p.no_surat AND JSON_VALID(dc.consulting_snapshot) AND JSON_UNQUOTE(JSON_EXTRACT(dc.consulting_snapshot,'$.owner.id')) IN ($ph))) OR (COALESCE(p.consulting_batch,0)<>3 AND $legacyCompany))";
            foreach ($owners as $o) $params[] = $o;
        }
        if (!empty($search)) {
            // Seperti mockup (hayOf/matchQ): setiap kata harus cocok di salah satu kolom: no, tanggal (beberapa format), bank, keterangan, customer,
            // invoice, label TAX, label PPh 23, nominal (dengan/tanpa pemisah).
            foreach (preg_split('/\s+/', trim((string)$search)) as $word) {
                if ($word === '') continue;
                $like = '%' . $word . '%';
                $digits = '%' . preg_replace('/[.,]/', '', $word) . '%';
                $whereClauses[] = "(p.no_surat LIKE ? OR p.nm_customer LIKE ? OR i.no_invoice LIKE ? OR a.keterangan LIKE ? OR b.nama LIKE ? OR c.nama_bank LIKE ?"
                    . " OR DATE_FORMAT(COALESCE(a.tanggal_transaksi, p.created_date), '%d-%M-%Y') LIKE ? OR DATE(COALESCE(a.tanggal_transaksi, p.created_date)) LIKE ?"
                    . " OR DATE_FORMAT(COALESCE(a.tanggal_transaksi, p.created_date), '%d/%m/%Y') LIKE ?"
                    . " OR REPLACE(CAST(p.nominal_penerimaan_bank AS CHAR), '.00', '') LIKE ?"
                    . " OR (CASE p.pph23_dipotong WHEN 'Y' THEN 'Potong PPh 23' ELSE 'Tidak potong PPh 23' END) LIKE ?"
                    . " OR (CASE i.tax_treatment WHEN 'KB' THEN 'Kawasan Berikat' WHEN 'UMKM' THEN 'UMKM Non-PKP' WHEN 'DEP' THEN 'Deposit' ELSE i.tax_treatment END) LIKE ?)";
                $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
                $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $digits; $params[] = $like; $params[] = $like;
            }
        }
        $whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

        // 3. Filtered summary (counts and total nominal)
        $sqlSub = "SELECT p.id, p.nominal_penerimaan_bank, COUNT(d.id) as inv_cnt
                   FROM tr_penerimaan_piutang p
                   LEFT JOIN tr_penerimaan_piutang_detail d ON d.id_header = p.no_surat
                   LEFT JOIN tr_invoicing i ON i.id = d.id_inv
                   LEFT JOIN tr_alokasi_split s ON s.id = p.id_alokasi
                   LEFT JOIN tr_alokasi_detail a ON a.id = COALESCE(s.id_alokasi_detail, p.id_alokasi)
                   LEFT JOIN ms_bank b ON b.id = a.tipe_bank
                   LEFT JOIN list_bank c ON c.id = a.jenis_bank
                   $whereSql
                   GROUP BY p.id";

        $sqlSummary = "SELECT COUNT(*) as filtered_receipts,
                              COALESCE(SUM(t.nominal_penerimaan_bank), 0) as total_nominal,
                              COALESCE(SUM(t.inv_cnt), 0) as total_invoices
                       FROM ($sqlSub) as t";
        $sumRow = $this->db->query($sqlSummary, $params)->row_array();
        $recordsFiltered = (int)($sumRow['filtered_receipts'] ?? 0);
        $totalNominal = (float)($sumRow['total_nominal'] ?? 0);
        $totalInvoices = (int)($sumRow['total_invoices'] ?? 0);

        // 4. Order mapping
        $orderMap = array(
            1 => 'COALESCE(a.tanggal_transaksi, p.created_date)',
            2 => 'b.nama',
            3 => 'a.keterangan',
            4 => 'p.nm_customer',
            8 => 'p.nominal_penerimaan_bank'
        );
        $orderBy = $orderMap[$orderCol] ?? 'COALESCE(a.tanggal_transaksi, p.created_date)';
        $dir = strtolower($orderDir) === 'desc' ? 'DESC' : 'ASC';

        // 5. Paginated page query
        $pageParams = $params;
        $pageParams[] = (int)$length;
        $pageParams[] = (int)$start;

        $sqlPage = "SELECT p.id, p.no_surat, p.id_alokasi, p.id_customer, p.nm_customer, p.nominal_penerimaan_bank, p.pph23_dipotong, p.created_date,
                           a.tanggal_transaksi, a.keterangan,
                           b.nama as nama_bank_acc, b.rekening, c.nama_bank as nm_bank
                    FROM tr_penerimaan_piutang p
                    LEFT JOIN tr_penerimaan_piutang_detail d ON d.id_header = p.no_surat
                    LEFT JOIN tr_invoicing i ON i.id = d.id_inv
                    LEFT JOIN tr_alokasi_split s ON s.id = p.id_alokasi
                    LEFT JOIN tr_alokasi_detail a ON a.id = COALESCE(s.id_alokasi_detail, p.id_alokasi)
                    LEFT JOIN ms_bank b ON b.id = a.tipe_bank
                    LEFT JOIN list_bank c ON c.id = a.jenis_bank
                    $whereSql
                    GROUP BY p.id
                    ORDER BY $orderBy $dir, p.id $dir
                    LIMIT ? OFFSET ?";

        $resPage = $this->db->query($sqlPage, $pageParams)->result_array();

        $receipts = array();
        $suratList = array();
        foreach ($resPage as $r) {
            $pid = $r['id'];
            $receipts[$pid] = $r;
            $receipts[$pid]['details'] = array();
            $receipts[$pid]['is_posted'] = false;
            $suratList[] = $r['no_surat'];
        }

        if (!empty($suratList)) {
            $this->db->select('d.id_header, d.id_inv, d.penerimaan, d.biaya_admin, d.sisa_piutang, d.pph23, d.consulting_snapshot, ' .
                'i.no_invoice, i.id_spk_penawaran, i.tax_treatment, i.total_akhir_jurnal, i.total_nominal_jurnal, i.ppn_jurnal');
            $this->db->from('tr_penerimaan_piutang_detail d');
            $this->db->join('tr_invoicing i', 'i.id = d.id_inv', 'left');
            $this->db->where_in('d.id_header', $suratList);
            $this->db->order_by('d.id', 'ASC');
            $details = $this->db->get()->result_array();

            foreach ($details as $d) {
                $d = Penerimaan_calculation::receipt_detail($d);
                foreach ($receipts as $pid => $rec) {
                    if ($rec['no_surat'] === $d['id_header']) {
                        $snap = json_decode($d['consulting_snapshot'] ?? '', true);
                        if (!empty($snap['owner']['id'])) $receipts[$pid]['company_main'] = array('7'=>'STM','3'=>'SUSTAIN','4'=>'VUCA')[(string)$snap['owner']['id']] ?? $snap['owner']['nm_company'];
                        if ((int)($snap['calculation_version'] ?? 0) === 4) $receipts[$pid]['tanggal_transaksi'] = $snap['date'];
                        $receipts[$pid]['details'][] = $d;
                    }
                }
            }

            // Check posted journals
            $this->db->select('DISTINCT(no_transaksi) as no_transaksi');
            $this->db->from('tr_jurnal');
            $this->db->where_in('no_transaksi', $suratList);
            $this->db->where('sts', '1');
            $posted = $this->db->get()->result_array();

            foreach ($posted as $pst) {
                foreach ($receipts as $pid => $rec) {
                    if ($rec['no_surat'] === $pst['no_transaksi']) {
                        $receipts[$pid]['is_posted'] = true;
                    }
                }
            }
        }

        return array(
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'total_nominal' => $totalNominal,
            'total_invoices' => $totalInvoices,
            'receipts' => array_values($receipts)
        );
    }
}
