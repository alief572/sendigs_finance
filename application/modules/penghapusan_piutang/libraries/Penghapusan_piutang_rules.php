<?php
defined('BASEPATH') or exit('No direct script access allowed');

/** Aturan murni Penghapusan Piutang, dipakai juga oleh Penerimaan Piutang, Jurnal All, dan laporan. */
class Penghapusan_piutang_rules
{
    const JENIS = 'Penghapusan Piutang';
    const COA_PIUTANG = '1102-01-01';
    const NM_COA_PIUTANG = 'Piutang Usaha';
    const STATUS = ['PENDING' => 'Menunggu Approval', 'REVISI' => 'Perlu Revisi', 'APPROVED' => 'Disetujui'];
    const TERBUKA = ['PENDING', 'REVISI'];
    /** Pemilik buku GL => company id (kons_tr_company) yang masuk buku itu. */
    const BUKU = ['7' => ['1', '6', '7'], '4' => ['4'], '3' => ['3', '5']];
    const NAMA_BUKU = ['7' => 'STM', '4' => 'VUCA', '3' => 'Sustain'];

    public static function buku($company)
    {
        foreach (self::BUKU as $owner => $ids) {
            if (in_array((string) $company, $ids, true)) {
                return (string) $owner;
            }
        }
        return null;
    }

    /** Tampilan seperti mockup: tanpa desimal, kecuali nilainya memang bersen. */
    public static function angka($v)
    {
        $c = self::cents($v);
        return number_format($c / 100, $c % 100 === 0 ? 0 : 2);
    }

    public static function cents($v)
    {
        return (int) round((float) $v * 100);
    }

    /** ID customer umum ("Lihat Lampiran SPK ...") dan ID kosong dibedakan per nama, sama dengan Penerimaan Piutang. */
    public static function customer_key($id, $name, array $placeholders)
    {
        $id = (string) $id;
        if ($id === '') {
            return 'nm:' . $name;
        }
        return in_array($id, $placeholders, true) ? $id . '|' . $name : $id;
    }

    /** Alasan invoice tidak boleh dihapus, atau null. $inv['jurnal_debit'] = debit piutang di jurnal invoicing. */
    public static function block_reason(array $inv)
    {
        if (($inv['tax_treatment'] ?? '') === 'DEP' || preg_match('/^KD[-\/]/i', (string) $inv['id'])) {
            return 'Kwitansi deposit bukan piutang tagih.';
        }
        if ((string) ($inv['sts_close'] ?? '') === '1') {
            return 'Invoice sudah close.';
        }
        if (self::cents($inv['saldo_piutang'] ?? 0) <= 0) {
            return 'Tidak ada sisa piutang.';
        }
        if (($inv['jurnal_debit'] ?? null) === null) {
            return 'Jurnal piutang invoice tidak ditemukan; hubungi Accounting.';
        }
        if (abs(self::cents($inv['jurnal_debit']) - self::cents($inv['total_akhir_jurnal'] ?? 0)) > 100) {
            return 'Nilai jurnal piutang berbeda dengan nilai invoice; hubungi Accounting.';
        }
        return null;
    }

    /** Pembuat / perevisi terakhir tidak boleh approve, kecuali username "admin". */
    public static function boleh_review(array $header, $username)
    {
        $u = strtolower(trim((string) $username));
        if ($u === '') {
            return false;
        }
        if ($u === 'admin') {
            return true;
        }
        return $u !== strtolower((string) ($header['created_by'] ?? '')) && $u !== strtolower((string) ($header['updated_by'] ?? ''));
    }

    /** Dr COA biaya (total) / Cr 1102-01-01 per invoice. */
    public static function jurnal_lines(array $header, array $details)
    {
        $total = 0;
        $credits = [];
        foreach ($details as $d) {
            $c = self::cents($d['saldo_before']);
            $total += $c;
            $credits[] = ['coa' => self::COA_PIUTANG, 'nm_coa' => self::NM_COA_PIUTANG, 'debit' => 0, 'kredit' => $c / 100,
                'keterangan' => 'Penghapusan piutang ' . $d['no_invoice'] . ' - ' . $header['nm_customer']];
        }
        array_unshift($credits, ['coa' => $header['coa_biaya'], 'nm_coa' => $header['nm_coa_biaya'], 'debit' => $total / 100, 'kredit' => 0,
            'keterangan' => 'Penghapusan piutang ' . $header['no_doc'] . ' - ' . $header['nm_customer']]);
        return $credits;
    }

    /**
     * id_invoice => no_doc pengajuan yang berstatus $statuses. Kosong bila tabel belum dimigrasi.
     * $sampai (Y-m-d) membatasi tanggal pengajuan.
     */
    public static function invoice_terikat($db, array $statuses, $sampai = null)
    {
        if (!$db->table_exists('tr_penghapusan_piutang')) {
            return [];
        }
        $sql = 'SELECT d.id_invoice, h.no_doc FROM tr_penghapusan_piutang_detail d JOIN tr_penghapusan_piutang h ON h.id = d.id_header'
            . ' WHERE h.status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')';
        $bind = $statuses;
        if ($sampai !== null) {
            $sql .= ' AND h.tgl_pengajuan <= ?';
            $bind[] = $sampai;
        }
        $map = [];
        foreach ($db->query($sql, $bind)->result_array() as $r) {
            $map[(string) $r['id_invoice']] = $r['no_doc'];
        }
        return $map;
    }
}
