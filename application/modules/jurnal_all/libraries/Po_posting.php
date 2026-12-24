<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 2) . '/expense/libraries/Expense_company.php';

/**
 * Posting jurnal PO versi 2 (Receive Invoice PO, Incoming PO) ke accounting. Urutan dan pemulihannya sama dengan
 * posting Jurnal Expense: kunci, cek ulang baris pending, COA di buku tujuan, nomor JV, header, detail, status.
 */
class Po_posting
{
    const TYPES = array('Receive Invoice PO', 'Incoming PO');

    private $ci;

    public function __construct($ci = null)
    {
        $this->ci = $ci ?: get_instance();
    }

    /**
     * No. Reff accounting = nomor PO dari keterangan baris ("akun - no PO - dokumen"), bukan nomor dokumen:
     * pengaman dobel posting Payment menganggap no_reff = nomor RI sebagai tanda Payment sudah dibukukan.
     */
    public static function no_reff($keterangan, $no_transaksi)
    {
        $parts = explode(' - ', (string)$keterangan);
        return count($parts) >= 3 ? trim($parts[count($parts) - 2]) : 'PO ' . explode('#', (string)$no_transaksi)[0];
    }

    private function read($query)
    {
        if ($query === false) throw new RuntimeException('Gagal membaca data accounting.');
        return $query;
    }

    private function write($ok, $message)
    {
        if ($ok === false) throw new RuntimeException($message);
    }

    private function rows($id, $lock = false)
    {
        $db = $this->ci->db;
        $anchor = $this->read($db->get_where('tr_jurnal', array('id' => (int)$id)))->row();
        if (!$anchor || !in_array($anchor->jenis_transaksi, self::TYPES, true)) throw new InvalidArgumentException('Jurnal PO tidak ditemukan.');
        $rows = $this->read($db->query("SELECT * FROM tr_jurnal WHERE no_transaksi = ? AND jenis_transaksi = ? AND COALESCE(sts,'') IN ('','0') ORDER BY id" . ($lock ? ' FOR UPDATE' : ''),
            array($anchor->no_transaksi, $anchor->jenis_transaksi)))->result();
        if (!$rows) throw new InvalidArgumentException('Jurnal sudah diposting. Muat ulang.');
        return $rows;
    }

    /** Schema accounting tujuan; DomainException bila company atau COA belum siap. $rows = baris tr_jurnal (object / array). */
    public function target(array $rows)
    {
        $companies = array_unique(array_map(function ($r) {
            return trim((string)((array)$r)['id_company']);
        }, $rows));
        if (count($companies) !== 1 || reset($companies) === '') throw new DomainException('Company jurnal PO belum terisi atau berbeda antar baris; posting diblokir.');
        $company = reset($companies);
        $schema = Expense_company::schema($company);
        $codes = array();
        foreach ($rows as $r) {
            $r = (array)$r;
            if ((float)$r['debit'] != 0 || (float)$r['kredit'] != 0) $codes[(string)$r['coa']] = true;
        }
        $missing = array();
        foreach (array_keys($codes) as $code) {
            if ($this->read($this->ci->db->get_where($schema . '.coa_master', array('no_perkiraan' => $code)))->num_rows() !== 1) $missing[] = $code;
        }
        if ($missing) throw new DomainException('COA ' . implode(', ', $missing) . ' tidak ada di coa_master tujuan. Tambahkan COA dulu; jurnal belum bisa diposting.');
        return array('company' => $company, 'schema' => $schema);
    }

    public function post($id, $user)
    {
        $db = $this->ci->db;
        $schema = $number = $lockName = null;
        $headerWritten = $detailsAttempted = $counterWritten = $transaction = false;
        $counter = 0;
        try {
            $target = $this->target($this->rows($id));
            $schema = $target['schema'];
            $lockName = 'jurnal_expense:' . $schema . ':101'; // penghitung JV yang sama dengan Jurnal Expense
            $locked = $this->read($db->query('SELECT GET_LOCK(?, 10) AS acquired', array($lockName)))->row();
            if (!$locked || (int)$locked->acquired !== 1) {
                $lockName = null;
                throw new RuntimeException('Posting lain sedang berjalan. Silakan coba lagi.');
            }
            if ($db->trans_begin() === false) throw new RuntimeException('Gagal memulai transaksi jurnal.');
            $transaction = true;
            $rows = $this->rows($id, true);
            if ($this->target($rows) !== $target) throw new DomainException('Company jurnal berubah. Muat ulang sebelum posting.');

            $first = $rows[0];
            $debit = $credit = 0;
            $details = $ids = array();
            foreach ($rows as $row) {
                $d = (int)round((float)$row->debit * 100);
                $c = (int)round((float)$row->kredit * 100);
                if ($d < 0 || $c < 0) throw new InvalidArgumentException('Nominal jurnal tidak valid.');
                $debit += $d;
                $credit += $c;
                $ids[] = (int)$row->id;
                if ($d === 0 && $c === 0) continue;
                $details[] = array('tipe' => 'JV', 'tanggal' => $row->tgl_jurnal, 'no_perkiraan' => $row->coa, 'keterangan' => $row->keterangan,
                    'no_reff' => self::no_reff($row->keterangan, $row->no_transaksi), 'debet' => $row->debit, 'kredit' => $row->kredit, 'stspos' => 1);
            }
            if ($debit === 0 || $debit !== $credit) throw new InvalidArgumentException('Data jurnal tidak balance untuk diposting.');

            $branch = $this->read($db->get_where($schema . '.pastibisa_tb_cabang', array('nocab' => '101')))->row();
            if (!$branch) throw new RuntimeException('Nomor cabang accounting tidak tersedia.');
            $counter = (int)$branch->nomorJC;
            $this->ci->load->model('jurnal_payment/Jurnal_payment_nomor_model');
            $number = $this->ci->Jurnal_payment_nomor_model->get_Nomor_Jurnal_Sales('101', $first->tgl_jurnal, $target['company']);
            if (!$number || $this->read($db->get_where($schema . '.javh', array('nomor' => $number)))->num_rows()
                || $this->read($db->get_where($schema . '.jurnal', array('nomor' => $number)))->num_rows()) {
                throw new RuntimeException('Nomor jurnal tujuan sudah terpakai. Hubungi administrator.');
            }
            $header = array('nomor' => $number, 'tgl' => $first->tgl_jurnal, 'jml' => $debit / 100, 'koreksi_no' => '-', 'kdcab' => '101', 'jenis' => 'JV',
                'keterangan' => $first->keterangan, 'bulan' => substr($first->tgl_jurnal, 5, 2), 'tahun' => substr($first->tgl_jurnal, 0, 4),
                'user_id' => $user, 'memo' => '', 'tgl_jvkoreksi' => $first->tgl_jurnal, 'ho_valid' => '');
            $this->write($db->insert($schema . '.javh', $header), 'Gagal menyimpan header jurnal.');
            $headerWritten = true;
            foreach ($details as &$detail) $detail['nomor'] = $number;
            unset($detail);
            $detailsAttempted = true;
            $this->write($db->insert_batch($schema . '.jurnal', $details), 'Gagal menyimpan detail jurnal.');
            $this->write($db->where_in('id', $ids)->update('tr_jurnal', array('sts' => '1')), 'Gagal memperbarui status jurnal.');
            if ($db->affected_rows() !== count($ids)) throw new RuntimeException('Status jurnal berubah. Silakan coba lagi.');
            $this->write($db->where(array('nocab' => '101', 'nomorJC' => $counter))->update($schema . '.pastibisa_tb_cabang', array('nomorJC' => $counter + 1)), 'Gagal memperbarui nomor cabang.');
            if ($db->affected_rows() !== 1) throw new RuntimeException('Nomor cabang berubah. Silakan coba lagi.');
            $counterWritten = true;
            if ($db->trans_status() === false || $db->trans_commit() === false) throw new RuntimeException('Gagal commit transaksi jurnal.');
            $transaction = false;
            return array('save' => 1, 'msg' => 'Jurnal PO berhasil diposting.', 'accounting_numbers' => array(array('company' => (string)$target['company'], 'number' => $number)));
        } catch (Throwable $error) {
            $cleanupOk = true;
            if ($transaction) $cleanupOk = $db->trans_rollback() !== false;
            // Accounting memakai MyISAM: hapus hanya JV yang baru dibuat request ini.
            if ($headerWritten) {
                try {
                    if ($detailsAttempted) $cleanupOk = $db->delete($schema . '.jurnal', array('nomor' => $number)) !== false && $cleanupOk;
                    $cleanupOk = $db->delete($schema . '.javh', array('nomor' => $number)) !== false && $cleanupOk;
                    if ($counterWritten && $cleanupOk) $cleanupOk = $db->where(array('nocab' => '101', 'nomorJC' => $counter + 1))->update($schema . '.pastibisa_tb_cabang', array('nomorJC' => $counter)) !== false;
                } catch (Throwable $ignored) {
                    $cleanupOk = false;
                }
            }
            if (!$cleanupOk) log_message('error', 'Jurnal PO: cleanup accounting gagal; periksa JV ' . $number);
            $aman = $error instanceof DomainException || $error instanceof InvalidArgumentException || get_class($error) === 'RuntimeException';
            return array('save' => 0, 'msg' => !$cleanupOk ? 'Posting gagal dan perlu pemeriksaan accounting oleh administrator.' : ($aman ? $error->getMessage() : 'Gagal memproses jurnal. Silakan coba lagi.'));
        } finally {
            if ($lockName !== null) $db->query('SELECT RELEASE_LOCK(?)', array($lockName));
        }
    }
}
