<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
require_once dirname(__DIR__, 2).'/monitoring_piutang/libraries/Piutang_aging.php';

/*
 * @author Yunas Handra
 * @copyright Copyright (c) 2018, Yunas Handra
 *
 * This is model class for table "Customer"
 */

class Jurnal_invoicing_model extends BF_Model
{
    protected $viewPermission     = 'Jurnal_Invoicing.View';
    protected $addPermission      = 'Jurnal_Invoicing.Add';
    protected $managePermission = 'Jurnal_Invoicing.Manage';
    protected $deletePermission = 'Jurnal_Invoicing.Delete';

    protected $accounting;
    protected $accounting_vuca;
    protected $accounting_sustain;
    protected $accounting_stm;
    protected $consultant;

    public function __construct()
    {
        $this->accounting = $this->load->database('accounting', true);
        $this->accounting_vuca = $this->load->database('accounting_vuca', true);
        $this->accounting_sustain = $this->load->database('accounting_sustain', true);
        $this->accounting_stm = $this->load->database('accounting_stm', true);
        $this->consultant = $this->load->database('consultant', true);
    }

    public function save_posting_jurnal()
    {
        require_once dirname(__DIR__,2).'/invoicing/libraries/Invoice_consulting_service.php';
        $service=new Invoice_consulting_service($this);
        return $service->serialized(function(){return $this->serialized_save_posting_jurnal();});
    }

    private function serialized_save_posting_jurnal()
    {
        require_once dirname(__DIR__, 2).'/invoicing/libraries/Consulting_posting.php';
        $consultingAnchor=$this->db->get_where('tr_jurnal',array('id'=>$this->input->post('id')))->row_array();
        if (!$consultingAnchor) { echo json_encode(array('save'=>0,'msg'=>'Jurnal berubah; muat ulang daftar.')); return; }
        if (($consultingAnchor['jenis_transaksi'] ?? '')==='Penghapusan Piutang') { echo json_encode($this->post_penghapusan($consultingAnchor)); return; }
        if (($consultingAnchor['jenis_transaksi'] ?? '')==='Pembatalan Invoice') { echo json_encode($this->post_pembatalan($consultingAnchor)); return; }
        if(($consultingAnchor['jenis_transaksi'] ?? '')==='Payment Hutang Petty Cash'){echo json_encode(['save'=>0,'msg'=>'Gunakan posting hutang gabungan pada Jurnal All.']);return;}
        $consultingInvoice=$this->db->get_where('tr_invoicing',array('id'=>$consultingAnchor['no_transaksi']))->row_array();
        if (Invoice_consulting::is_snapshot_invoice($consultingInvoice)) {
            $posting=new Consulting_posting($this);
            echo json_encode($posting->invoice($consultingAnchor['id']));
            return;
        }

        $post = $this->input->post();

        $get_jurnal        = $this->db->get_where('tr_jurnal', ['id' => $post['id']])->row();

        $get_jurnal_detail = $this->db->get_where('tr_jurnal', [
            'no_transaksi'    => $get_jurnal->no_transaksi,
            'jenis_transaksi' => $get_jurnal->jenis_transaksi,
        ])->result();
        $get_invoicing = $this->db->get_where('tr_invoicing', ['id' => $get_jurnal->no_transaksi])->row();

        $get_coa_piutang = $this->db->select('a.coa, a.nm_coa')
            ->from('tr_jurnal a')
            ->where('a.no_transaksi', $get_jurnal->no_transaksi)
            ->where('a.jenis_transaksi', $get_jurnal->jenis_transaksi)
            ->like('a.nm_coa', 'Piutang', 'both')
            ->get()
            ->row();

        $no_coa_piutang = $get_coa_piutang->coa ?? '';
        $nm_coa_piutang = $get_coa_piutang->nm_coa ?? '';

        // Cek penawaran konsultasi dulu
        $get_penawaran = $this->consultant->get_where('kons_tr_penawaran', ['id_quotation' => $get_invoicing->id_penawaran])->row();
        $id_company = (!empty($get_penawaran->company)) ? $get_penawaran->company : '';



        // Jika tidak ditemukan di penawaran konsultasi, cek penawaran non-konsultasi
        if (empty($id_company)) {
            $get_spk_penawaran = $this->consultant->get_where('kons_tr_spk_penawaran', ['id_spk_penawaran' => $get_invoicing->id_spk_penawaran])->row();

            $id_company = $get_spk_penawaran->id_company ?? '';
        }

        if (empty($id_company)) {
            $get_penawaran_non_kons = $this->consultant->get_where('kons_tr_penawaran_non_konsultasi', ['id_penawaran' => $get_invoicing->id_penawaran])->row();
            $id_company = (!empty($get_penawaran_non_kons->id_company)) ? $get_penawaran_non_kons->id_company : '';
        }

        $get_company = $this->consultant->get_where('kons_tr_company', ['id' => $id_company])->row();

        $nm_company = $get_company->nm_company ?? '';

        $Nomor_JV   = $this->Jurnal_invoicing_nomor_model->get_Nomor_Jurnal_Sales('101', $get_jurnal->tgl_jurnal, $id_company);
        $Bln        = substr($get_jurnal->tgl_jurnal, 5, 2);
        $Thn        = substr($get_jurnal->tgl_jurnal, 0, 4);

        // Pilih koneksi DB accounting berdasarkan id_company
        $acc_db = $this->_get_accounting_db($id_company);

        if ($this->db->trans_begin() === false) { echo json_encode(['save'=>0,'msg'=>'Gagal memulai transaksi jurnal.']); return; }

        try {
            // Insert jurnal header — sekali saja
            $insert_javh = $acc_db->insert('javh', [
                'nomor'          => $Nomor_JV,
                'tgl'            => $get_jurnal->tgl_jurnal,
                'jml'            => $get_invoicing->total_akhir_jurnal,
                'koreksi_no'     => '-',
                'kdcab'          => '101',
                'jenis'          => 'JV',
                'keterangan'     => $get_invoicing->no_invoice . ' - ' . $get_invoicing->nm_customer,
                'bulan'          => $Bln,
                'tahun'          => $Thn,
                'user_id'        => $this->auth->user_id(),
                'memo'           => '',
                'tgl_jvkoreksi'  => $get_jurnal->tgl_jurnal,
                'ho_valid'       => '',
            ]);
            if (!$insert_javh) {
                throw new Exception('Gagal insert jurnal header (javh): ' . $acc_db->error()['message']);
            }

            // Insert jurnal detail — satu baris per item
            foreach ($get_jurnal_detail as $item) {
                $get_invoice = $this->db->get_where('tr_invoicing', array('id' => $item->no_transaksi))->row();
                $no_invoice = $get_invoice->no_invoice ?? $item->no_transaksi;

                $ket = explode(' - ', $item->keterangan);

                $keterangan = $ket[0].' - '.$no_invoice ?? $item->keterangan;

                $insert_jurnal = $acc_db->insert('jurnal', [
                    'tipe'          => 'JV',
                    'nomor'         => $Nomor_JV,
                    'tanggal'       => $item->tgl_jurnal,
                    'no_perkiraan'  => $item->coa,
                    'keterangan'    => $keterangan,
                    'no_reff'       => $no_invoice,
                    'debet'         => $item->debit,
                    'kredit'        => $item->kredit,
                ]);
                if (!$insert_jurnal) {
                    throw new Exception('Gagal insert jurnal detail: ' . $acc_db->error()['message']);
                }

                // Update status posting jurnal detail
                $update_stspos = $acc_db->update('jurnal', ['stspos' => 1], [
                    'tipe'   => 'JV',
                    'nomor'  => $Nomor_JV,
                    'no_reff' => $item->no_transaksi,
                ]);
                if (!$update_stspos) {
                    throw new Exception('Gagal update stspos jurnal: ' . $acc_db->error()['message']);
                }

                // Tandai jurnal awal sudah diposting
                $update_sts = $this->db->update('tr_jurnal', ['sts' => '1'], ['id' => $item->id]);
                if (!$update_sts) {
                    throw new Exception('Gagal update status tr_jurnal: ' . $this->db->error()['message']);
                }
            }

            // Update nomor cabang — sekali saja setelah semua detail selesai
            $update_cabang = $acc_db->query("UPDATE pastibisa_tb_cabang SET nomorJC = nomorJC + 1 WHERE nocab='101'");
            if (!$update_cabang) {
                throw new Exception('Gagal update nomor cabang: ' . $acc_db->error()['message']);
            }

            // Insert kartu piutang — sekali saja per invoice
            $insert_kartu_piutang = $this->db->insert('tr_kartu_piutang', [
                'tipe'           => 'JV',
                'nomor'          => $Nomor_JV,
                'tanggal'        => $get_jurnal->tgl_jurnal,
                'no_perkiraan'   => $no_coa_piutang,
                'keterangan'     => $get_invoicing->no_invoice . ' - ' . $get_invoicing->nm_customer,
                'no_reff'        => $get_invoicing->id,
                'debet'          => $get_invoicing->total_akhir_jurnal,
                'kredit'         => 0,
                'id_supplier'    => $get_invoicing->id_customer,
                'nama_supplier'  => $get_invoicing->nm_customer,
                'id_company'     => $id_company,
                'nm_company'     => $nm_company
            ]);
            if (!$insert_kartu_piutang) {
                throw new Exception('Gagal insert kartu piutang: ' . $this->db->error()['message']);
            }

            if ($this->db->trans_commit() === false) { throw new RuntimeException('Commit jurnal gagal. Periksa status sebelum mencoba kembali.'); }

            echo json_encode(['save' => 1, 'msg' => 'SUKSES, simpan data..!!!', 'accounting_numbers'=>[['company'=>(string)$id_company,'number'=>$Nomor_JV]]]);
        } catch (Exception $e) {
            $this->db->trans_rollback();

            echo json_encode(['save' => 0, 'msg' => $e->getMessage()]);
        }
    }

    /**
     * Posting jurnal Penghapusan Piutang: javh + jurnal di buku company, kredit kartu piutang per invoice.
     * Tabel GL dan kartu piutang MyISAM (tanpa rollback), jadi posting ulang dicegah dengan cek keterangan javh.
     */
    private function post_penghapusan($anchor)
    {
        $lines = $this->db->order_by('id')->get_where('tr_jurnal', ['no_transaksi' => $anchor['no_transaksi'], 'jenis_transaksi' => $anchor['jenis_transaksi']])->result_array();
        $header = $this->db->get_where('tr_penghapusan_piutang', ['no_doc' => $anchor['no_transaksi'], 'status' => 'APPROVED'])->row_array();
        if (!$header || !$lines) return ['save' => 0, 'msg' => 'Pengajuan penghapusan tidak ditemukan atau belum disetujui.'];
        $details = $this->db->get_where('tr_penghapusan_piutang_detail', ['id_header' => $header['id']])->result_array();
        $debit = 0; $kredit = 0;
        foreach ($lines as $line) {
            if ((string) $line['sts'] === '1') return ['save' => 0, 'msg' => 'Jurnal sudah diposting.'];
            $debit += (int) round($line['debit'] * 100); $kredit += (int) round($line['kredit'] * 100);
        }
        if (!$details || $debit <= 0 || $debit !== $kredit) return ['save' => 0, 'msg' => 'Jurnal tidak balance.'];

        $id_company = (string) $header['id_company'];
        $acc_db = $this->_get_accounting_db($id_company);
        $keterangan = 'Penghapusan Piutang ' . $header['no_doc'] . ' - ' . $header['nm_customer'];
        if ($acc_db->get_where('javh', ['keterangan' => $keterangan, 'jenis' => 'JV'])->num_rows() > 0) {
            return ['save' => 0, 'msg' => 'Jurnal ' . $header['no_doc'] . ' sudah ada di accounting; hubungi Accounting untuk memeriksa sebelum posting ulang.'];
        }
        $company = $this->consultant->get_where('kons_tr_company', ['id' => $id_company])->row_array();
        $nomor = $this->Jurnal_invoicing_nomor_model->get_Nomor_Jurnal_Sales('101', $anchor['tgl_jurnal'], $id_company);
        if ($this->db->trans_begin() === false) return ['save' => 0, 'msg' => 'Gagal memulai transaksi jurnal.'];
        try {
            $must = function ($ok, $apa) { if (!$ok) throw new RuntimeException('Gagal menyimpan ' . $apa . '.'); };
            $must($acc_db->insert('javh', [
                'nomor' => $nomor, 'tgl' => $anchor['tgl_jurnal'], 'jml' => $header['total'], 'koreksi_no' => '-', 'kdcab' => '101', 'jenis' => 'JV',
                'keterangan' => $keterangan, 'bulan' => substr($anchor['tgl_jurnal'], 5, 2), 'tahun' => substr($anchor['tgl_jurnal'], 0, 4),
                'user_id' => $this->auth->user_id(), 'memo' => '', 'tgl_jvkoreksi' => $anchor['tgl_jurnal'], 'ho_valid' => '',
            ]), 'header jurnal');
            // debet/kredit GL bertipe bigint: bulatkan per baris, debit biaya = jumlah kredit bulat supaya GL tetap balance.
            $totalBulat = 0;
            foreach ($lines as $line) $totalBulat += (int) round($line['kredit']);
            foreach ($lines as $line) {
                $debet = (float) $line['debit'] > 0 ? $totalBulat : 0;
                $must($acc_db->insert('jurnal', ['tipe' => 'JV', 'nomor' => $nomor, 'tanggal' => $line['tgl_jurnal'], 'no_perkiraan' => $line['coa'],
                    'keterangan' => $line['keterangan'], 'no_reff' => $header['no_doc'], 'debet' => $debet, 'kredit' => (int) round($line['kredit']), 'stspos' => 1]), 'detail jurnal');
                $must($this->db->update('tr_jurnal', ['sts' => '1'], ['id' => $line['id']]), 'status jurnal');
            }
            $must($acc_db->query("UPDATE pastibisa_tb_cabang SET nomorJC = nomorJC + 1 WHERE nocab='101'"), 'nomor cabang');
            foreach ($details as $d) {
                $invoice = $this->db->get_where('tr_invoicing', ['id' => $d['id_invoice']])->row_array();
                $must($this->db->insert('tr_kartu_piutang', [
                    'tipe' => 'JV', 'nomor' => $nomor, 'tanggal' => $anchor['tgl_jurnal'], 'no_perkiraan' => '1102-01-01',
                    'keterangan' => substr('Penghapusan ' . $header['no_doc'] . ' - ' . $d['no_invoice'], 0, 150), 'jenis_trans' => 'Penghapusan', 'no_reff' => $d['id_invoice'],
                    'debet' => 0, 'kredit' => $d['saldo_before'], 'id_supplier' => $invoice['id_customer'] ?? '', 'nama_supplier' => $header['nm_customer'],
                    'id_company' => $id_company, 'nm_company' => $company['nm_company'] ?? '',
                ]), 'kartu piutang');
            }
            if (!$this->db->trans_status() || $this->db->trans_commit() === false) throw new RuntimeException('Commit jurnal gagal. Periksa status sebelum mencoba kembali.');
            return ['save' => 1, 'msg' => 'SUKSES, simpan data..!!!', 'accounting_numbers' => [['company' => $id_company, 'number' => $nomor]]];
        } catch (Exception $e) {
            $this->db->trans_rollback();
            return ['save' => 0, 'msg' => $e->getMessage()];
        }
    }

    /**
     * Posting jurnal retur Pembatalan Invoice: javh + jurnal di buku company, kredit kartu piutang invoice yang dibatalkan.
     * Sama seperti penghapusan: tabel GL MyISAM, jadi posting ulang dicegah dengan cek keterangan javh.
     */
    private function post_pembatalan($anchor)
    {
        $lines = $this->db->order_by('id')->get_where('tr_jurnal', ['no_transaksi' => $anchor['no_transaksi'], 'jenis_transaksi' => $anchor['jenis_transaksi']])->result_array();
        $header = $this->db->get_where('tr_pembatalan_invoice', ['no_doc' => $anchor['no_transaksi'], 'status' => 'APPROVED'])->row_array();
        if (!$header || !$lines) return ['save' => 0, 'msg' => 'Pengajuan pembatalan tidak ditemukan atau belum disetujui.'];
        $debit = 0; $kredit = 0; $debetBulat = []; $selisih = 0;
        foreach ($lines as $i => $line) {
            if ((string) $line['sts'] === '1') return ['save' => 0, 'msg' => 'Jurnal sudah diposting.'];
            $debit += (int) round($line['debit'] * 100); $kredit += (int) round($line['kredit'] * 100);
            // debet/kredit GL bertipe bigint: dibulatkan per baris.
            $debetBulat[$i] = (int) round($line['debit']);
            $selisih += (int) round($line['kredit']) - $debetBulat[$i];
        }
        if ($debit <= 0 || $debit !== $kredit) return ['save' => 0, 'msg' => 'Jurnal tidak balance.'];
        // Sisa pembulatan ditaruh di baris debit terbesar supaya GL tetap balance.
        $debetBulat[array_search(max($debetBulat), $debetBulat)] += $selisih;

        $id_company = (string) $header['id_company'];
        $acc_db = $this->_get_accounting_db($id_company);
        $keterangan = 'Pembatalan Invoice ' . $header['no_doc'] . ' - ' . $header['nm_customer'];
        if ($acc_db->get_where('javh', ['keterangan' => $keterangan, 'jenis' => 'JV'])->num_rows() > 0) {
            return ['save' => 0, 'msg' => 'Jurnal ' . $header['no_doc'] . ' sudah ada di accounting; hubungi Accounting untuk memeriksa sebelum posting ulang.'];
        }
        $company = $this->consultant->get_where('kons_tr_company', ['id' => $id_company])->row_array();
        $invoice = $this->db->get_where('tr_invoicing', ['id' => $header['id_invoice']])->row_array();
        $nomor = $this->Jurnal_invoicing_nomor_model->get_Nomor_Jurnal_Sales('101', $anchor['tgl_jurnal'], $id_company);
        if ($this->db->trans_begin() === false) return ['save' => 0, 'msg' => 'Gagal memulai transaksi jurnal.'];
        try {
            $must = function ($ok, $apa) { if (!$ok) throw new RuntimeException('Gagal menyimpan ' . $apa . '.'); };
            $must($acc_db->insert('javh', [
                'nomor' => $nomor, 'tgl' => $anchor['tgl_jurnal'], 'jml' => array_sum($debetBulat), 'koreksi_no' => '-', 'kdcab' => '101', 'jenis' => 'JV',
                'keterangan' => $keterangan, 'bulan' => substr($anchor['tgl_jurnal'], 5, 2), 'tahun' => substr($anchor['tgl_jurnal'], 0, 4),
                'user_id' => $this->auth->user_id(), 'memo' => '', 'tgl_jvkoreksi' => $anchor['tgl_jurnal'], 'ho_valid' => '',
            ]), 'header jurnal');
            foreach ($lines as $i => $line) {
                $must($acc_db->insert('jurnal', ['tipe' => 'JV', 'nomor' => $nomor, 'tanggal' => $line['tgl_jurnal'], 'no_perkiraan' => $line['coa'],
                    'keterangan' => $line['keterangan'], 'no_reff' => $header['no_doc'], 'debet' => $debetBulat[$i], 'kredit' => (int) round($line['kredit']), 'stspos' => 1]), 'detail jurnal');
                $must($this->db->update('tr_jurnal', ['sts' => '1'], ['id' => $line['id']]), 'status jurnal');
            }
            $must($acc_db->query("UPDATE pastibisa_tb_cabang SET nomorJC = nomorJC + 1 WHERE nocab='101'"), 'nomor cabang');
            $must($this->db->insert('tr_kartu_piutang', [
                'tipe' => 'JV', 'nomor' => $nomor, 'tanggal' => $anchor['tgl_jurnal'], 'no_perkiraan' => '1102-01-01',
                'keterangan' => substr('Pembatalan ' . $header['no_doc'] . ' - ' . $header['no_invoice'], 0, 150), 'jenis_trans' => 'Pembatalan', 'no_reff' => $header['id_invoice'],
                'debet' => 0, 'kredit' => $header['nilai_piutang'], 'id_supplier' => $invoice['id_customer'] ?? '', 'nama_supplier' => $header['nm_customer'],
                'id_company' => $id_company, 'nm_company' => $company['nm_company'] ?? '',
            ]), 'kartu piutang');
            if (!$this->db->trans_status() || $this->db->trans_commit() === false) throw new RuntimeException('Commit jurnal gagal. Periksa status sebelum mencoba kembali.');
            return ['save' => 1, 'msg' => 'SUKSES, simpan data..!!!', 'accounting_numbers' => [['company' => $id_company, 'number' => $nomor]]];
        } catch (Exception $e) {
            $this->db->trans_rollback();
            return ['save' => 0, 'msg' => $e->getMessage()];
        }
    }

    /**
     * Kembalikan koneksi DB accounting yang sesuai berdasarkan id_company.
     */
    private function _get_accounting_db($id_company)
    {
        if ($id_company == '4') {
            return $this->accounting_vuca;
        } elseif ($id_company == '7' || $id_company == '1' || $id_company == '6') {
            return $this->accounting_stm;
        } else {
            return $this->accounting_sustain;
        }
    }

    public function update_sts_revisi_jurnal()
    {
        $post = $this->input->post();

        $this->db->trans_begin();

        $valid = 1;
        $msg = '';

        $get_jurnal = $this->db->get_where('tr_jurnal', ['id' => $post['id']])->row();

        $arr_update = [
            'sts' => '9',
            'alasan_revisi' => $post['alasan_revisi'],
        ];

        $where_update = [
            'no_transaksi' => $get_jurnal->no_transaksi,
            'jenis_transaksi' => $get_jurnal->jenis_transaksi
        ];

        $update_sts = $this->db->update('tr_jurnal', $arr_update, $where_update);
        if (!$update_sts) {
            $this->db->trans_rollback();

            $valid = 0;
            $msg = $this->db->error()['message'];
        }

        if ($this->db->trans_status() === false || $valid == 0) {
            if ($valid !== 0) {
                $this->db->trans_rollback();

                $valid = 0;
                $msg = 'Please try again later !';
            }
        } else {
            if ($this->db->trans_commit() === false) {
                $this->db->trans_rollback();
                $valid = 0;
                $msg = 'Commit revisi gagal. Periksa status jurnal.';
            } else {
                $valid = 1;
                $msg = 'Status data berhasil di update !';
            }
        }

        $response = [
            'status' => $valid,
            'msg' => $msg
        ];

        echo json_encode($response);
    }

    public function get_data_jurnal_invoicing()
    {
        $post   = $this->input->post();
        $draw   = isset($post['draw']) ? $post['draw'] : 0;
        $length = isset($post['length']) ? $post['length'] : 10;
        $start  = isset($post['start']) ? $post['start'] : 0;
        $search = isset($post['search']) ? $post['search']['value'] : '';

        $klien = isset($post['klien']) ? $post['klien'] : '';
        $no_invoice = isset($post['no_invoice']) ? $post['no_invoice'] : '';
        $company = isset($post['company']) ? $post['company'] : '';

        $filter = [
            'b.id_customer' => $klien,
            'b.no_invoice' => $no_invoice,
            'company' => $company
        ];

        // 1. Hitung Total Record (Tanpa Filter Search)
        $this->base_query_jurnal($filter);
        $this->db->group_by('a.no_transaksi');
        $sub_query_all = $this->db->get_compiled_select();
        $count_all_res = $this->db->query("SELECT COUNT(*) as total FROM ($sub_query_all) as temp")->row();
        $count_all     = $count_all_res ? (int)$count_all_res->total : 0;

        // 2. Hitung Filtered Record (Dengan Filter Search)
        $this->base_query_jurnal($filter);
        if (!empty($search)) {
            $this->apply_search_jurnal($search);
        }
        $this->db->group_by('a.no_transaksi');
        $sub_query_filtered = $this->db->get_compiled_select();
        $count_filter_res   = $this->db->query("SELECT COUNT(*) as total FROM ($sub_query_filtered) as temp")->row();
        $count_filtered     = $count_filter_res ? (int)$count_filter_res->total : 0;

        // 3. Ambil Data Aktual
        $this->base_query_jurnal($filter);
        if (!empty($search)) {
            $this->apply_search_jurnal($search);
        }
        $this->db->group_by('a.no_transaksi');
        $this->db->order_by('a.tgl_jurnal', 'DESC');
        $this->db->limit($length, $start);
        $rows = $this->db->get()->result();

        // 4. Build Response untuk Datatables
        $hasil = [];
        $no    = (int)$start;

        foreach ($rows as $row) {
            $no++;
            // Logika ambil nilai debit atau kredit (mana yang isi)
            $nilai = ($row->debit > 0) ? $row->debit : $row->kredit;

            $btn_post_jurnal = '<button type="button" class="btn btn-sm btn-primary posting_jurnal" title="Posting Jurnal"'
                . ' data-id="' . $row->id . '"'
                . ' data-no_transaksi="' . $row->no_transaksi . '"'
                . ' data-jenis_transaksi="' . $row->jenis_transaksi . '">'
                . '<i class="fa fa-arrow-up"></i></button>';

            $keterangan = $row->keterangan_penawaran;
            if (empty($keterangan)) {
                $get_keterangan_spk = $this->db->select('a.nm_project, b.nm_paket as keterangan')
                    ->from(DBCNL . '.kons_tr_spk_penawaran a')
                    ->join(DBCNL . '.kons_master_konsultasi_header b', 'b.id_konsultasi_h = a.id_project', 'left')
                    ->where('a.id_spk_penawaran', $row->id_spk_penawaran)
                    ->get()
                    ->row();

                $keterangan = $row->nm_project ?? $get_keterangan_spk->nm_project;
            }

            $hasil[] = [
                'no'                 => $no,
                'tgl'                => date('d F Y', strtotime($row->tgl_jurnal)),
                'klien'              => $row->nm_customer,
                'no_invoice'         => $row->no_invoice,
                'keterangan_tagihan' => (!empty($row->non_kons) && $row->non_kons == '1')
                    ? $row->keterangan_penawaran . ' - <span style="font-weight:bold;">' . $row->id_penawaran_non_kons . '</span>'
                    : $keterangan . ' - <span style="font-weight:bold;">' . $row->id_spk_penawaran . '</span>',
                'company'            => $row->nm_company,
                'nm_divisi'          => $row->nm_divisi,
                'coa'                => $row->coa,
                'perkiraan'          => $row->nm_coa,
                'uraian'             => $row->no_invoice,
                'original'           => number_format($nilai),
                'action'             => $btn_post_jurnal,
            ];
        }

        echo json_encode([
            'draw'            => (int)$draw,
            'recordsTotal'    => $count_all,
            'recordsFiltered' => $count_filtered,
            'data'            => $hasil,
        ]);
    }

    /**
     * Base Query untuk menghindari penulisan ulang JOIN dan WHERE dasar
     */
    private function base_query_jurnal($filter)
    {
        $select_fields = 'a.no_transaksi, a.id, a.tgl_jurnal, a.coa, a.nm_coa, a.debit, a.kredit, a.jenis_transaksi, a.sts, b.nm_customer, b.nm_project, b.no_invoice, b.id_spk_penawaran, b.non_kons, e.id_penawaran as id_penawaran_non_kons, e.keterangan_penawaran, CASE WHEN b.non_kons=\'1\' AND b.consulting_version=3 THEN b.consulting_company_id ELSE COALESCE(COALESCE(d.id, j.id), f.id) END as id_company, CASE WHEN b.non_kons=\'1\' AND b.consulting_version=3 THEN a.nm_company ELSE COALESCE(COALESCE(d.nm_company, j.nm_company), f.nm_company) END as nm_company, COALESCE(c.id_divisi, e.id_divisi) as id_divisi, COALESCE(g.name, h.name) as nm_divisi';

        $this->db->select($select_fields, FALSE)
            ->from('tr_jurnal a')
            ->join('tr_invoicing b', 'b.id = a.no_transaksi', 'left')
            ->join(DBCNL . '.kons_tr_penawaran c', 'c.id_quotation = b.id_penawaran', 'left')
            ->join(DBCNL . '.kons_tr_spk_penawaran i', 'i.id_spk_penawaran = b.id_spk_penawaran', 'left')
            ->join(DBCNL . '.kons_tr_company d', 'd.id = c.company', 'left')
            ->join(DBCNL . '.kons_tr_penawaran_non_konsultasi e', 'e.id_penawaran = b.id_penawaran', 'left')
            ->join(DBCNL . '.kons_tr_company f', 'f.id = e.id_company', 'left')
            ->join(DBCNL . '.kons_tr_company j', 'j.id = i.id_company', 'left')
            ->join('hris_divisions g', 'g.id = c.id_divisi', 'left')
            ->join(DBHRIS . '.departments h', 'h.id = e.id_divisi', 'left')
            ->where('a.jenis_transaksi', 'Invoicing')
            ->where('b.no_invoice <>', '')
            ->group_start()
            ->where_in('a.sts', ['', '0'])
            ->or_where('a.sts IS NULL')
            ->group_end()
            ->where('(a.debit > 0 OR a.kredit > 0)') // Pindahan dari HAVING
            ->group_start()
            ->where('d.nm_company IS NOT NULL')
            ->or_where('f.nm_company IS NOT NULL')
            ->or_where('j.nm_company IS NOT NULL')
            ->group_end();

        if (!empty($filter['b.id_customer'])) {
            $this->db->where('b.id_customer', $filter['b.id_customer']);
        }
        if (!empty($filter['b.no_invoice'])) {
            $this->db->where('b.no_invoice', $filter['b.no_invoice']);
        }
        if (Piutang_aging::company_list($filter['company'] ?? '')) {
            $this->db->group_start()->group_start()->where("b.non_kons='1' AND b.consulting_version=3",null,false);
            Piutang_aging::apply_company_filter($this->db,'b.consulting_company_id',$filter['company'],null,'exact');
            $this->db->group_end()->or_group_start()->where("(COALESCE(b.non_kons,'0')<>'1' OR COALESCE(b.consulting_version,0)<>3)",null,false);
            Piutang_aging::apply_company_filter($this->db,['d.id','f.id','j.id'],$filter['company'],null,'exact');
            $this->db->group_end()->group_end();
        }
    }

    /**
     * Helper untuk Apply Search
     */
    private function apply_search_jurnal($search_value)
    {
        $search_terms = [
            'a.tgl_jurnal',
            'b.nm_customer',
            'b.nm_project',
            'b.no_invoice',
            'a.nm_company',
            'g.name',
            'h.name',
            'a.coa',
            'a.nm_coa',
            'b.id_spk_penawaran',
            'a.debit',
            'a.kredit'
        ];

        $this->db->group_start();
        foreach ($search_terms as $key => $field) {
            if ($key === 0) {
                $this->db->like($field, $search_value, 'both');
            } else {
                $this->db->or_like($field, $search_value, 'both');
            }
        }
        $this->db->group_end();
    }

    public function get_cust_jurnal()
    {
        $get_cust_jurnal = $this->consultant->select('a.id_customer, a.nm_customer')
            ->from('customer a')
            ->where('a.sts_aktif', 'Y')
            ->where('a.deleted', 'N')
            ->get()
            ->result_array();

        return $get_cust_jurnal;
    }

    public function get_no_invoice_jurnal()
    {
        $get_no_invoice_jurnal = $this->db->select('a.no_invoice, a.created_date')
            ->from('tr_invoicing a')
            ->join('tr_jurnal b', 'b.no_transaksi = a.id AND b.jenis_transaksi = "Invoicing"')
            ->group_start()
            ->where('b.sts <>', '1')
            ->or_where('b.sts IS NULL')
            ->group_end()
            ->where('b.jenis_transaksi', 'Invoicing')
            ->group_by('a.no_invoice')
            ->order_by('a.created_date', 'desc')
            ->get()
            ->result_array();

        return $get_no_invoice_jurnal;
    }

    public function get_company_jurnal()
    {
        return array_map(function ($g) { return ['id_company' => $g['id'], 'nm_company' => $g['nm_company']]; }, Piutang_aging::company_options());
    }

    public function get_jurnal_invoicing_excel($klien = null, $no_invoice = null, $company = null)
    {
        $filter = [
            'b.id_customer' => $klien,
            'b.no_invoice'  => $no_invoice,
            'company'       => $company
        ];

        $this->base_query_jurnal($filter);
        $this->db->group_by('a.no_transaksi');
        $this->db->order_by('a.tgl_jurnal', 'DESC');

        return $this->db->get()->result();
    }
}
