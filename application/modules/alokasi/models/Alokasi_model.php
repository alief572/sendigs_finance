<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Alokasi_model extends BF_Model
{

    protected $ENABLE_ADD;
    protected $ENABLE_MANAGE;
    protected $ENABLE_VIEW;
    protected $ENABLE_DELETE;

    public function __construct()
    {
        parent::__construct();

        $this->ENABLE_ADD     = has_permission('Alokasi.Add');
        $this->ENABLE_MANAGE  = has_permission('Alokasi.Manage');
        $this->ENABLE_VIEW    = has_permission('Alokasi.View');
        $this->ENABLE_DELETE  = has_permission('Alokasi.Delete');
    }

    public function generate_id()
    {
        $Ym             = date('ym');
        $srcMtr            = "SELECT MAX(id) as maxP FROM tr_alokasi WHERE id LIKE '%/" . date('y') . "%' ";
        $resultMtr        = $this->db->query($srcMtr)->result_array();
        $angkaUrut2        = $resultMtr[0]['maxP'];
        $urutan2        = (int)substr($angkaUrut2, 0, 3);
        $urutan2++;
        $urut2            = sprintf('%03s', $urutan2);
        $kode_trans        = $urut2 . '/RKN-KRG/' . int_to_roman(date('m')) . '/' . date('y');

        return $kode_trans;
    }

    public function get_alokasi()
    {
        $draw = $this->input->post('draw');
        $length = $this->input->post('length');
        $start = $this->input->post('start');
        $search = $this->input->post('search');
        $startDate = $this->input->post('startDate');
        $endDate = $this->input->post('endDate');
        $bank = $this->input->post('bank');

        $this->db->select('a.id, a.keterangan, a.tanggal_transaksi, a.nominal_debit, a.nominal_kredit, a.saldo, a.sts, a.id_header, b.nama_bank, c.rekening, c.nama');
        $this->db->from('tr_alokasi_detail a');
        $this->db->join('list_bank b', 'b.id = a.jenis_bank', 'left');
        $this->db->join('ms_bank c', 'c.id = a.tipe_bank', 'left');
        $this->db->where('a.status_approval', 'approved');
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
            $this->db->or_like('a.nominal_debit', $search['value'], 'both');
            $this->db->or_like('a.nominal_kredit', $search['value'], 'both');
            $this->db->or_like('a.saldo', $search['value'], 'both');
            $this->db->or_like('a.keterangan', $search['value'], 'both');
            // Nomor UNL (AP-R-41): cari dari UNL ke baris rekening koran asalnya.
            if ($this->db->table_exists('tr_unlocated_penerimaan')) {
                $this->db->or_where("EXISTS (SELECT 1 FROM tr_unlocated_penerimaan u WHERE u.id_alokasi_detail = a.id AND u.no_unlocated LIKE '%" . $this->db->escape_like_str($search['value']) . "%' ESCAPE '!')", null, false);
            }
            $this->db->group_end();
        }
        $this->db->group_by('a.id');

        $db_clone = clone $this->db;
        $count_all = $db_clone->count_all_results();

        $this->db->limit($length, $start);
        $get_data = $this->db->get()->result_array();

        $hasil = [];
        $unlReady = $this->db->table_exists('tr_unlocated_penerimaan');

        $no = ($start + 0);
        foreach ($get_data as $item) {
            $no++;

            $status = '<span class="badge bg-blue">Open</span>';
            $btn_alokasi = '<button type="button" class="btn btn-sm btn-primary btn_alokasi" title="Alokasi" data-id="' . $item['id'] . '"><i class="fa fa-money"></i></button>';

            // Check if this transaction has split records (beserta nomor UNL bila split berasal dari Unlocated)
            if ($unlReady) {
                $split_data = $this->db->select('s.*, u.no_unlocated')->from('tr_alokasi_split s')
                    ->join('tr_unlocated_penerimaan u', 'u.id_alokasi_split = s.id', 'left')
                    ->where('s.id_alokasi_detail', $item['id'])->order_by('s.id')->get()->result_array();
            } else {
                $split_data = $this->db->get_where('tr_alokasi_split', ['id_alokasi_detail' => $item['id']])->result_array();
            }

            if (!empty($split_data)) {
                // Show all split jenis as badges
                $jenis_labels = [
                    '1' => 'Penerimaan Piutang',
                    '2' => 'Unlocated Penerimaan',
                    '3' => 'Pengembalian Kasbon',
                    '4' => 'Mutasi',
                    '5' => 'Transaksi Bank',
                    '6' => 'Pembayaran',
                    '7' => 'Alokasi Kalibrasi',
            '8' => 'Deposit'
                ];
                $badges = '';
                $allocated = 0;
                foreach ($split_data as $split) {
                    $allocated += round((float)$split['nominal'] * 100);
                    $label = isset($jenis_labels[$split['jenis_alokasi']]) ? $jenis_labels[$split['jenis_alokasi']] : 'Split';
                    if (!empty($split['no_unlocated'])) {
                        $unl = htmlspecialchars($split['no_unlocated'], ENT_QUOTES, 'UTF-8');
                        $label .= ' · <a href="' . base_url('unlocated_penerimaan?unl=' . rawurlencode($split['no_unlocated'])) . '" style="color:#fff;text-decoration:underline" title="Buka Daftar UNL">' . $unl . '</a>';
                    }
                    $badges .= '<span class="badge bg-purple" style="margin-right:2px;">' . $label . '</span>';
                }
                $status = $badges;
                $btn_alokasi = '<button type="button" class="btn btn-sm btn-info btn_view_split" title="View Alokasi" data-id="' . $item['id'] . '"><i class="fa fa-eye"></i></button>';
                // Rollback pilihan B menyisakan transaksi "Sebagian": sisa bisa dialokasikan lagi.
                $total = round((float)($item['nominal_kredit'] > 0 ? $item['nominal_kredit'] : $item['nominal_debit']) * 100);
                if ($total - $allocated > 1) {
                    $status .= '<span class="badge bg-orange">Sebagian · sisa Rp ' . number_format(($total - $allocated) / 100, 2) . '</span>';
                    $btn_alokasi .= ' <button type="button" class="btn btn-sm btn-primary btn_alokasi" title="Alokasi sisa" data-id="' . $item['id'] . '"><i class="fa fa-money"></i></button>';
                }
            } else if ($item['sts'] !== '0') {
                $txt = '';
                if ($item['sts'] == '1') {
                    $txt = 'Penerimaan Piutang';
                } else if ($item['sts'] == '2') {
                    $txt = 'Unlocated Penerimaan';
                } else if ($item['sts'] == '3') {
                    $txt = 'Pengembalian Kasbon';
                } else if ($item['sts'] == '4') {
                    $txt = 'Mutasi';
                } else if ($item['sts'] == '5') {
                    $txt = 'Transaksi Bank';
                } else if ($item['sts'] == '6') {
                    $txt = 'Pembayaran';
                } else if ($item['sts'] == '7') {
                    $txt = 'Alokasi Kalibrasi';
                }
                $status = '<span class="badge bg-green">' . $txt . '</span>';
                $btn_alokasi = '';
            }

            $btn_alokasi .= (function_exists('activity_history_link') ? activity_history_link($item['id_header'] ?? '', 'btn btn-default btn-sm') : '');

            $tanggal_transaksi = date('d-F-Y', strtotime($item['tanggal_transaksi']));
            if ($item['tanggal_transaksi'] == '0000-00-00') {
                $tanggal_transaksi = 'PEND';
            }

            $hasil[] = [
                'no' => $no,
                'tanggal_transaksi' => $tanggal_transaksi,
                'bank' => $item['nama_bank'] . ' - ' . $item['rekening'] . ' - ' . $item['nama'],
                'keterangan' => $item['keterangan'],
                'debit' => number_format($item['nominal_debit'], 2),
                'kredit' => number_format($item['nominal_kredit'], 2),
                'saldo' => number_format($item['saldo'], 2),
                'status_alokasi' => $status,
                'action' => $btn_alokasi
            ];
        }

        $response = [
            'draw' => intval($draw),
            'recordsTotal' => $count_all,
            'recordsFiltered' => $count_all,
            'data' => $hasil
        ];

        echo json_encode($response);
        return count($hasil);
    }

    public function get_transaction_for_split($id)
    {
        $this->db->select('id, tanggal_transaksi, keterangan, nominal_kredit, nominal_debit, saldo, reference_no, id_header, sts, tipe_bank, jenis_bank');
        $this->db->from('tr_alokasi_detail');
        $this->db->where('id', $id);
        $query = $this->db->get();

        if ($query->num_rows() < 1) {
            return false;
        }

        $row = $query->row_array();
        $total = round((float)($row['nominal_kredit'] > 0 ? $row['nominal_kredit'] : $row['nominal_debit']) * 100);
        $row['sisa'] = $total / 100;

        if ($row['sts'] != '0') {
            // Transaksi "Sebagian" (rollback pilihan B dari tampungan): hanya sisanya yang bisa dialokasikan.
            $used = $this->db->select('COALESCE(SUM(nominal),0) AS total, COUNT(*) AS n', false)->where('id_alokasi_detail', $id)->get('tr_alokasi_split')->row_array();
            $sisa = $total - round((float)$used['total'] * 100);
            if ((int)$used['n'] === 0 || $sisa <= 1) {
                return false;
            }
            $row['sisa'] = $sisa / 100;
        }

        return $row;
    }

    public function save_split_alokasi($id_detail, $splits, $user_id)
    {
        // Get transaction to verify it exists and is still open
        $transaction = $this->get_transaction_for_split($id_detail);
        if (!$transaction) {
            return false;
        }

        // Nominal yang harus dialokasikan: seluruh transaksi, atau sisanya bila transaksi berstatus Sebagian
        $nominal_transaksi = $transaction['sisa'];

        // Validate sum of splits equals transaction nominal
        $total_split = 0;
        foreach ($splits as $split) {
            $total_split += (float) $split['nominal'];
        }

        if (abs($total_split - (float) $nominal_transaksi) > 0.01) {
            return false;
        }

        // Begin DB transaction (hasil begin dan commit diperiksa; gagal berarti tidak ada yang tersimpan)
        if ($this->db->trans_begin() === false) {
            return false;
        }

        // Insert each split record into tr_alokasi_split
        foreach ($splits as $split) {
            $data = [
                'id_alokasi_detail' => $id_detail,
                'jenis_alokasi'     => $split['jenis_alokasi'],
                'nominal'           => $split['nominal'],
                'created_by'        => $user_id,
                'created_date'      => date('Y-m-d H:i:s')
            ];
            if (!empty($split['no_kwitansi']) && $this->db->field_exists('no_kwitansi', 'tr_alokasi_split')) {
                $data['no_kwitansi'] = $split['no_kwitansi'];
            }
            $this->db->insert('tr_alokasi_split', $data);
        }

        // Update tr_alokasi_detail.sts = 8 for the original transaction
        $this->db->query("UPDATE tr_alokasi_detail SET sts = '8' WHERE id = ?", array($id_detail));

        // Log SPLIT_ALOKASI
        $jenis_labels = [
            '1' => 'Penerimaan Piutang',
            '2' => 'Unlocated Penerimaan',
            '3' => 'Pengembalian Kasbon',
            '4' => 'Mutasi',
            '5' => 'Transaksi Bank',
            '6' => 'Pembayaran',
            '7' => 'Alokasi Kalibrasi',
            '8' => 'Deposit'
        ];
        $split_details = [];
        foreach ($splits as $split) {
            $label = isset($jenis_labels[$split['jenis_alokasi']]) ? $jenis_labels[$split['jenis_alokasi']] : 'Unknown';
            $split_details[] = $label . ' (Rp. ' . number_format($split['nominal'], 2) . ')';
        }
        $log_desc = 'Split alokasi transaksi menjadi: ' . implode(', ', $split_details);
        $log_data = [
            'id_alokasi_detail' => $id_detail,
            'action' => 'SPLIT_ALOKASI',
            'deskripsi_log' => $log_desc,
            'created_by' => $user_id,
            'created_date' => date('Y-m-d H:i:s')
        ];
        $this->db->insert('log_alokasi_history', $log_data);

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();
            return false;
        }
        if ($this->db->trans_commit() === false) {
            $this->db->trans_rollback();
            return false;
        }

        // Update parent header status
        $this->update_alokasi_header($transaction['id_header']);
        return true;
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
}
