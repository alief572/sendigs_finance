<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Unlocated_penerimaan_model extends BF_Model
{
    const TABLE = 'tr_unlocated_penerimaan';

    protected $ENABLE_ADD;
    protected $ENABLE_MANAGE;
    protected $ENABLE_VIEW;
    protected $ENABLE_DELETE;

    public function __construct()
    {
        parent::__construct();

        $this->ENABLE_ADD     = has_permission('Unlocated Penerimaan.Add');
        $this->ENABLE_MANAGE  = has_permission('Unlocated Penerimaan.Manage');
        $this->ENABLE_VIEW    = has_permission('Unlocated Penerimaan.View');
        $this->ENABLE_DELETE  = has_permission('Unlocated Penerimaan.Delete');
    }

    private function ready()
    {
        return $this->db->table_exists(self::TABLE);
    }

    private static function esc($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    private static function tanggal($date)
    {
        return ($date === null || $date === '' || $date === '0000-00-00') ? 'PEND' : date('d-F-Y', strtotime($date));
    }

    /** Tab Belum Diproses (default) dan Sudah Diproses (sudah punya nomor UNL, belum dipindahkan). */
    public function get_unlocated_penerimaan()
    {
        $draw = $this->input->post('draw');
        $length = (int)$this->input->post('length');
        $start = (int)$this->input->post('start');
        $search = $this->input->post('search');
        $startDate = $this->input->post('startDate');
        $endDate = $this->input->post('endDate');
        $bank = $this->input->post('bank');
        $tab = $this->input->post('tab') === 'sudah' ? 'sudah' : 'belum';
        $ready = $this->ready();

        $this->db->select('s.id, s.nominal AS nominal_alokasi, a.keterangan, a.tanggal_transaksi, a.nominal_debit, a.nominal_kredit, a.saldo, b.nama_bank, c.rekening, c.nama'
            . ', (SELECT GROUP_CONCAT(x.jenis_alokasi ORDER BY x.id) FROM tr_alokasi_split x WHERE x.id_alokasi_detail = s.id_alokasi_detail) AS jenis_split'
            . ($ready ? ', u.no_unlocated, u.nm_company, (SELECT MIN(j.no_jurnal) FROM tr_jurnal j WHERE j.no_transaksi=u.no_unlocated AND j.jenis_transaksi=\'Unlocated Penerimaan\') AS no_jurnal' : ''), false);
        $this->db->from('tr_alokasi_split s');
        $this->db->join('tr_alokasi_detail a', 'a.id = s.id_alokasi_detail');
        $this->db->join('list_bank b', 'b.id = a.jenis_bank', 'left');
        $this->db->join('ms_bank c', 'c.id = a.tipe_bank', 'left');
        if ($ready) $this->db->join(self::TABLE . ' u', 'u.id_alokasi_split = s.id', 'left');
        $this->db->where('s.jenis_alokasi', 2);
        if ($tab === 'sudah') {
            if ($ready) $this->db->where('u.status', 'processed');
            else $this->db->where('1 = 0', null, false);
        } elseif ($ready) {
            $this->db->where('u.id IS NULL', null, false);
        }
        if (!empty($startDate)) {
            $this->db->where('a.tanggal_transaksi >=', $startDate);
        }
        if (!empty($endDate)) {
            $this->db->where('a.tanggal_transaksi <=', $endDate);
        }
        if (!empty($bank)) {
            $this->db->where('a.tipe_bank', $bank);
        }
        if (!empty($search['value'])) {
            $this->db->group_start();
            $this->db->like('a.tanggal_transaksi', $search['value'], 'both');
            $this->db->or_like('b.nama_bank', $search['value'], 'both');
            $this->db->or_like('c.rekening', $search['value'], 'both');
            $this->db->or_like('c.nama', $search['value'], 'both');
            $this->db->or_like('a.keterangan', $search['value'], 'both');
            $this->db->or_like('s.nominal', $search['value'], 'both');
            $this->db->or_like('a.nominal_debit', $search['value'], 'both');
            $this->db->or_like('a.nominal_kredit', $search['value'], 'both');
            $this->db->or_like('a.saldo', $search['value'], 'both');
            if ($ready) $this->db->or_like('u.no_unlocated', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->group_by('s.id');

        // Baris Total mockup: seluruh hasil filter (bukan hanya halaman ini), dipisah uang masuk / keluar.
        $sum_query = clone $this->db;
        $totals = $this->db->query('SELECT COALESCE(SUM(CASE WHEN t.nominal_debit > 0 THEN t.nominal_alokasi ELSE 0 END), 0) AS masuk,
            COALESCE(SUM(CASE WHEN t.nominal_debit > 0 THEN 0 ELSE t.nominal_alokasi END), 0) AS keluar FROM (' . $sum_query->get_compiled_select() . ') t')->row_array();

        $this->db->order_by('a.tanggal_transaksi', 'desc')->order_by('s.id', 'desc');

        $db_clone = clone $this->db;
        $count_all = $db_clone->count_all_results();

        $this->db->limit($length > 0 ? min($length, 500) : 10, max(0, $start));
        $get_data = $this->db->get()->result_array();

        $labels = ['1' => 'Penerimaan Piutang', '2' => 'Unlocated Penerimaan', '3' => 'Pengembalian Kasbon', '4' => 'Mutasi', '5' => 'Transaksi Bank', '6' => 'Pembayaran', '7' => 'Alokasi Kalibrasi', '8' => 'Deposit'];
        $hasil = [];
        $no = max(0, $start);
        foreach ($get_data as $item) {
            $no++;
            $id = (int)$item['id'];
            // Kolom mengikuti mockup: Status Alokasi (jenis alokasinya), Proses (tombol / nomor UNL), lalu centang.
            $status = '<span class="badge bg-green">Unlocated Penerimaan</span>';
            if ($tab === 'sudah') {
                $proses = '<span class="badge bg-green">' . self::esc($item['no_unlocated']) . '</span>'
                    . '<div class="small text-muted">jurnal ' . self::esc($item['no_jurnal']) . '</div>'
                    . '<a href="javascript:void(0)" class="lihat_jurnal" data-no="' . self::esc($item['no_unlocated']) . '" data-jenis="Unlocated Penerimaan"><i class="fa fa-book"></i> Lihat jurnal</a>'
                    . (function_exists('activity_history_link') ? activity_history_link($item['no_unlocated'], 'btn btn-default btn-xs') : '');
            } else {
                $proses = $this->ENABLE_MANAGE
                    ? '<button type="button" class="btn btn-xs btn-primary btn_proses" data-id="' . $id . '"><i class="fa fa-cogs"></i> Proses</button>'
                    : '<span class="text-muted">Belum diproses</span>';
            }
            $action = '<input type="checkbox" class="check_item" data-id="' . $id . '">';

            $hasil[] = [
                'no' => $no,
                'tanggal_transaksi' => self::tanggal($item['tanggal_transaksi']),
                'bank' => self::esc($item['nama_bank'] . ' - ' . $item['rekening'] . ' - ' . $item['nama']),
                'keterangan' => self::esc($item['keterangan']) . self::dipecah($item['jenis_split'], $labels),
                'debit' => number_format($item['nominal_debit'], 2),
                'kredit' => number_format($item['nominal_kredit'], 2),
                'nominal_alokasi' => '<b>' . number_format($item['nominal_alokasi'], 2) . '</b> ' . ((float)$item['nominal_debit'] > 0 ? '<span class="dir-in">masuk</span>' : '<span class="dir-out">keluar</span>'),
                'saldo' => number_format($item['saldo'], 2),
                'status_alokasi' => $status,
                'proses' => $proses,
                'action' => $action
            ];
        }

        echo json_encode([
            'draw' => intval($draw),
            'recordsTotal' => $count_all,
            'recordsFiltered' => $count_all,
            'totals' => ['masuk' => number_format($totals['masuk'], 2), 'keluar' => number_format($totals['keluar'], 2)],
            'data' => $hasil
        ]);
        return count($hasil);
    }

    private static function dipecah($jenis, $labels)
    {
        $list = array_filter(explode(',', (string)$jenis), 'strlen');
        if (count($list) < 2) return '';
        $names = [];
        foreach ($list as $j) $names[] = isset($labels[$j]) ? $labels[$j] : '-';
        return '<br><small class="text-muted">dipecah: ' . self::esc(implode(' + ', $names)) . '</small>';
    }

    public function tab_counts()
    {
        $counts = ['belum' => 0, 'sudah' => 0, 'daftar' => 0];
        $ready = $this->ready();
        $this->db->from('tr_alokasi_split s')->where('s.jenis_alokasi', 2);
        if ($ready) $this->db->where('NOT EXISTS (SELECT 1 FROM ' . self::TABLE . ' u WHERE u.id_alokasi_split = s.id)', null, false);
        $counts['belum'] = (int)$this->db->count_all_results();
        if ($ready) {
            $counts['sudah'] = (int)$this->db->where('status', 'processed')->count_all_results(self::TABLE);
            $counts['daftar'] = (int)$this->db->count_all_results(self::TABLE);
        }
        return $counts;
    }

    /** Daftar UNL (AP-R-41): semua nomor UNL dari dibuat sampai diterima, dicari dua arah. */
    private function daftar_query($search)
    {
        $this->db->from(self::TABLE . ' u');
        $this->db->join('tr_alokasi_detail a', 'a.id = u.id_alokasi_detail', 'left');
        $this->db->join('list_bank b', 'b.id = a.jenis_bank', 'left');
        $this->db->join('ms_bank c', 'c.id = a.tipe_bank', 'left');
        $this->db->join('tr_penerimaan_piutang p', 'p.id_alokasi = u.id_alokasi_split', 'left');
        if ($search !== '') {
            $like = $this->db->escape_like_str($search);
            $this->db->group_start();
            $this->db->like('u.no_unlocated', $search, 'both');
            $this->db->or_like('b.nama_bank', $search, 'both');
            $this->db->or_like('c.rekening', $search, 'both');
            $this->db->or_like('c.nama', $search, 'both');
            $this->db->or_like('a.keterangan', $search, 'both');
            $this->db->or_like('u.nominal', $search, 'both');
            $this->db->or_like('u.nm_company', $search, 'both');
            $this->db->or_like('p.no_surat', $search, 'both');
            $this->db->or_like('p.nm_customer', $search, 'both');
            $this->db->or_where("EXISTS (SELECT 1 FROM tr_penerimaan_piutang_detail pd JOIN tr_invoicing i ON i.id = pd.id_inv WHERE pd.id_header = p.no_surat AND i.no_invoice LIKE '%" . $like . "%' ESCAPE '!')", null, false);
            $this->db->group_end();
        }
    }

    public function get_daftar_unl()
    {
        $draw = $this->input->post('draw');
        $length = (int)$this->input->post('length');
        $start = (int)$this->input->post('start');
        $search = $this->input->post('search');
        $search = is_array($search) && isset($search['value']) && is_scalar($search['value']) ? trim((string)$search['value']) : '';
        if (!$this->ready()) {
            echo json_encode(['draw' => intval($draw), 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => []]);
            return 0;
        }

        $this->daftar_query($search);
        $count_all = $this->db->count_all_results();

        $this->db->select('u.*, a.tanggal_transaksi, a.keterangan AS keterangan_bank, b.nama_bank, c.rekening, c.nama, p.no_surat, p.nm_customer,
            (SELECT MIN(j.no_jurnal) FROM tr_jurnal j WHERE j.no_transaksi=u.no_unlocated AND j.jenis_transaksi=\'Unlocated Penerimaan\') AS no_jurnal,
            (SELECT GROUP_CONCAT(DISTINCT i.no_invoice ORDER BY i.no_invoice SEPARATOR \', \') FROM tr_penerimaan_piutang_detail pd JOIN tr_invoicing i ON i.id = pd.id_inv WHERE pd.id_header = p.no_surat) AS invoices', false);
        $this->daftar_query($search);
        $this->db->order_by('u.id', 'desc');
        $this->db->limit($length > 0 ? min($length, 500) : 10, max(0, $start));
        $rows = $this->db->get()->result_array();

        $hasil = [];
        $no = max(0, $start);
        foreach ($rows as $row) {
            $no++;
            if (!empty($row['no_surat'])) {
                $status = '<span class="badge bg-green">Sudah diterima</span>';
                $dipakai = self::esc($row['no_surat']) . ($row['invoices'] ? '<div class="small">' . self::esc($row['invoices']) . '</div>' : '')
                    . '<div class="small text-muted">' . self::esc($row['nm_customer']) . '</div>'
                    . '<a href="javascript:void(0)" class="lihat_jurnal" data-no="' . self::esc($row['no_surat']) . '" data-jenis="Penerimaan Piutang">Jurnal Penerimaan</a>';
            } elseif ($row['status'] === 'moved') {
                $status = '<span class="badge bg-blue">Draft di Penerimaan Piutang</span>';
                $dipakai = (string)$row['moved_to_jenis'] === '8' ? 'Tab Kwitansi Deposit' : 'Tab Invoice';
            } else {
                $status = '<span class="badge bg-yellow">Belum dipindahkan</span>';
                $dipakai = '-';
            }
            $hasil[] = [
                'no' => $no,
                'no_unlocated' => '<b>' . self::esc($row['no_unlocated']) . '</b><div class="small text-muted">' . self::esc($row['no_jurnal']) . '</div>'
                    . '<a href="javascript:void(0)" class="lihat_jurnal" data-no="' . self::esc($row['no_unlocated']) . '" data-jenis="Unlocated Penerimaan">Jurnal UNL</a>'
                    . (function_exists('activity_history_link') ? activity_history_link($row['no_unlocated'], 'btn btn-default btn-xs') : ''),
                'tanggal' => self::tanggal($row['tgl_jurnal']),
                'company' => self::esc($row['nm_company']),
                'bank' => self::esc($row['nama_bank'] . ' - ' . $row['rekening']),
                'keterangan' => self::esc($row['keterangan_bank']) . ($row['keterangan'] !== '' && $row['keterangan'] !== null ? '<div class="small text-muted">' . self::esc($row['keterangan']) . '</div>' : ''),
                'nominal' => number_format($row['nominal'], 2),
                'status' => $status,
                'dipakai' => $dipakai
            ];
        }

        echo json_encode(['draw' => intval($draw), 'recordsTotal' => $count_all, 'recordsFiltered' => $count_all, 'data' => $hasil]);
        return count($hasil);
    }

    /** Card "Belum diterima" per company = saldo Penerimaan Belum Teridentifikasi yang harus dicocokkan. */
    public function belum_diterima()
    {
        if (!$this->ready()) return [];
        return $this->db->select('u.nm_company, COUNT(*) AS jumlah, SUM(u.nominal) AS total', false)
            ->from(self::TABLE . ' u')
            ->join('tr_penerimaan_piutang p', 'p.id_alokasi = u.id_alokasi_split', 'left')
            ->where('p.id IS NULL', null, false)
            ->group_by('u.nm_company')->order_by('u.nm_company')
            ->get()->result_array();
    }

    /** Baris tr_jurnal untuk link "Lihat jurnal" (UNL atau penerimaan). */
    public function jurnal($no, $jenis)
    {
        return $this->db->select('tgl_jurnal, no_jurnal, coa, nm_coa, keterangan, debit, kredit, nm_company, sts')
            ->where('no_transaksi', $no)->where('jenis_transaksi', $jenis)
            ->order_by('id')->get('tr_jurnal')->result_array();
    }

    public function update_alokasi_header($id)
    {
        $this->db->select('a.id');
        $this->db->from('tr_alokasi_detail a');
        $this->db->where('a.id_header', $id);
        $this->db->where('a.sts', '0');
        $check_detail = $this->db->get()->result_array();

        if (count($check_detail) < 1) {
            $this->db->update('tr_alokasi', ['status_alokasi' => 2], ['id' => $id]);
        }
    }

    /**
     * Rollback pilihan B (keputusan 17-Nov-2026): hanya split Unlocated terpilih yang dibatalkan. Alokasi lain pada
     * transaksi yang sama tetap; transaksi jadi "Sebagian" dan sisanya bisa dialokasikan ulang di menu Alokasi.
     * Unlocated yang sudah diproses (punya nomor UNL dan jurnal) tidak bisa di-rollback.
     */
    public function rollback_data($ids)
    {
        if (empty($ids) || !is_array($ids)) {
            return false;
        }

        $started = false;
        $ready = $this->ready();
        try {
            if ($this->db->trans_begin() === false) return false;
            $started = true; $processed = 0;

            foreach ($ids as $id) {
                $split = $this->db->query('SELECT * FROM tr_alokasi_split WHERE id = ? FOR UPDATE', [$id])->row_array();
                if (!$split) {
                    continue;
                }
                if ((string)$split['jenis_alokasi'] !== '2') { $this->db->trans_rollback(); return false; }
                if ($ready && $this->db->query('SELECT id FROM ' . self::TABLE . ' WHERE id_alokasi_split = ? FOR UPDATE', [$id])->row_array()) {
                    $this->db->trans_rollback(); return false;
                }

                $processed++;
                $id_alokasi_detail = $split['id_alokasi_detail'];

                $detail = $this->db->query('SELECT * FROM tr_alokasi_detail WHERE id = ? FOR UPDATE', [$id_alokasi_detail])->row_array();
                if (!$detail) {
                    $this->db->trans_rollback();
                    return false;
                }
                $id_header = $detail['id_header'];

                $log_data = [
                    'id_alokasi_detail' => $id_alokasi_detail,
                    'action' => 'ROLLBACK_UNLOCATED',
                    'deskripsi_log' => 'Rollback Unlocated Penerimaan (Rp. ' . number_format($split['nominal'], 2) . '). Alokasi lain pada transaksi ini tetap.',
                    'created_by' => $this->auth->user_id(),
                    'created_date' => date('Y-m-d H:i:s')
                ];
                if ($this->db->insert('log_alokasi_history', $log_data) === false) { $this->db->trans_rollback(); return false; }

                if ($this->db->delete('tr_alokasi_split', ['id' => $split['id']]) === false) { $this->db->trans_rollback(); return false; }

                // Tanpa split tersisa transaksi kembali Open; bila masih ada, sts tetap '8' (Sebagian) dan sisanya dialokasikan di menu Alokasi.
                $remaining = (int)$this->db->query('SELECT COUNT(*) AS n FROM tr_alokasi_split WHERE id_alokasi_detail = ?', [$id_alokasi_detail])->row()->n;
                if ($remaining === 0) {
                    if ($this->db->update('tr_alokasi_detail', ['sts' => '0'], ['id' => $id_alokasi_detail]) === false) { $this->db->trans_rollback(); return false; }
                }

                // Transaksi yang dibuka lagi (penuh atau sebagian) membuat header kembali Open.
                if ($this->db->update('tr_alokasi', ['status_alokasi' => 1], ['id' => $id_header]) === false) { $this->db->trans_rollback(); return false; }
            }

            if (!$processed || $this->db->trans_status() === false || $this->db->trans_commit() === false) {
                $this->db->trans_rollback();
                return false;
            }
            return true;
        } catch (Throwable $e) {
            if ($started) $this->db->trans_rollback();
            return false;
        }
    }
}
