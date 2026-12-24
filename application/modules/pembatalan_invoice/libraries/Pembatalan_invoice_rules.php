<?php
defined('BASEPATH') or exit('No direct script access allowed');

/** Aturan murni Pembatalan Invoice, dipakai juga oleh Penerimaan, Penghapusan Piutang, Invoicing, dan laporan. */
class Pembatalan_invoice_rules
{
    const JENIS = 'Pembatalan Invoice';
    const STATUS = ['PENDING' => 'Menunggu Approval', 'REJECTED' => 'Ditolak', 'APPROVED' => 'Disetujui'];
    /** Invoice dengan pengajuan berstatus ini tidak boleh dibuat pengajuan baru. */
    const TERBUKA = ['PENDING', 'REJECTED'];
    const FILE_JENIS = ['BUKTI_KOMUNIKASI' => 'Bukti komunikasi client', 'FAKTUR_PEMBATALAN' => 'Faktur pajak pembatalan'];
    const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public static function cents($v)
    {
        return (int) round((float) $v * 100);
    }

    public static function angka($v)
    {
        $c = self::cents($v);
        return number_format($c / 100, $c % 100 === 0 ? 0 : 2);
    }

    /** "2027-01" => "Januari 2027". */
    public static function bulan($ym)
    {
        return preg_match('/^(\d{4})-(\d{2})/', (string) $ym, $m) && isset(self::BULAN[(int) $m[2]]) ? self::BULAN[(int) $m[2]] . ' ' . $m[1] : '-';
    }

    public static function nomor($tanggal, $urut)
    {
        return 'PB-' . date('ym', strtotime($tanggal)) . '-' . sprintf('%03d', $urut);
    }

    public static function boleh_review(array $header, $username)
    {
        $u = strtolower(trim((string) $username));
        if ($u === '') {
            return false;
        }
        return $u === 'admin' || ($u !== strtolower((string) ($header['created_by'] ?? '')) && $u !== strtolower((string) ($header['updated_by'] ?? '')));
    }

    /**
     * Alasan invoice tidak boleh dibatalkan, atau null.
     * $inv: baris tr_invoicing + 'penerimaan' (jumlah penerimaan) + 'jurnal_debit' (debit piutang di jurnal invoicing).
     */
    public static function block_reason(array $inv)
    {
        if (($inv['tax_treatment'] ?? '') === 'DEP' || preg_match('/^KD[-\/]/i', (string) $inv['id'])) {
            return 'Kwitansi deposit bukan invoice tagihan.';
        }
        if (!empty($inv['sts_batal'])) {
            return 'Invoice sudah dibatalkan.';
        }
        if ((string) ($inv['sts_close'] ?? '') === '1') {
            return 'Invoice sudah close.';
        }
        if ((int) ($inv['penerimaan'] ?? 0) > 0 || self::cents($inv['saldo_piutang'] ?? 0) !== self::cents($inv['total_akhir_jurnal'] ?? 0)) {
            return 'Invoice sudah ada penerimaan.';
        }
        if (self::cents($inv['saldo_piutang'] ?? 0) <= 0) {
            return 'Tidak ada piutang.';
        }
        if (($inv['jurnal_debit'] ?? null) === null) {
            return 'Jurnal invoice tidak ditemukan; hubungi Accounting.';
        }
        if (abs(self::cents($inv['jurnal_debit']) - self::cents($inv['total_akhir_jurnal'])) > 100) {
            return 'Nilai jurnal piutang berbeda dengan nilai invoice; hubungi Accounting.';
        }
        return null;
    }

    /**
     * Jurnal retur = jurnal invoice asal dibalik; baris kredit akun penjualan (4xxx) diganti Retur Penjualan.
     * $rows: baris tr_jurnal jenis Invoicing milik invoice.
     */
    public static function jurnal_retur(array $rows, $coaRetur, $nmRetur, $noInvoice, $customer)
    {
        $out = [];
        $debit = $kredit = 0;
        $adaPenjualan = false;
        foreach ($rows as $r) {
            $d = self::cents($r['kredit']);
            $k = self::cents($r['debit']);
            if ($d === 0 && $k === 0) {
                continue;
            }
            $penjualan = $d > 0 && strpos((string) $r['coa'], '4') === 0;
            $adaPenjualan = $adaPenjualan || $penjualan;
            $coa = $penjualan ? (string) $coaRetur : (string) $r['coa'];
            $nm = $penjualan ? $nmRetur : $r['nm_coa'];
            $out[] = ['coa' => $coa, 'nm_coa' => $nm, 'debit' => $d / 100, 'kredit' => $k / 100,
                'keterangan' => ($penjualan ? 'Retur penjualan' : 'Pembatalan') . ' invoice ' . $noInvoice . ' - ' . $customer];
            $debit += $d;
            $kredit += $k;
        }
        if (!$adaPenjualan) {
            throw new RuntimeException('Akun penjualan tidak ditemukan di jurnal invoice ' . $noInvoice . '.');
        }
        if ($debit !== $kredit) {
            throw new RuntimeException('Jurnal invoice ' . $noInvoice . ' tidak seimbang.');
        }
        // Debit dulu, urutan asli di dalam kelompoknya.
        return array_merge(array_values(array_filter($out, function ($l) { return $l['debit'] > 0; })),
            array_values(array_filter($out, function ($l) { return $l['debit'] <= 0; })));
    }

    /**
     * id_invoice => no_doc pengajuan berstatus $statuses. Kosong bila tabel belum dimigrasi.
     * Selain modul ini, kunci penerimaan hanya berlaku untuk PENDING (PB-R-04).
     */
    public static function invoice_terikat($db, array $statuses = ['PENDING'], $exceptHeader = 0)
    {
        if (!$db->table_exists('tr_pembatalan_invoice')) {
            return [];
        }
        $sql = 'SELECT id_invoice, no_doc FROM tr_pembatalan_invoice WHERE status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ') AND id <> ?';
        $map = [];
        foreach ($db->query($sql, array_merge($statuses, [(int) $exceptHeader]))->result_array() as $r) {
            $map[(string) $r['id_invoice']] = $r['no_doc'];
        }
        return $map;
    }

    /** Potongan SQL " AND <alias>.sts_batal = 0"; kosong bila kolom belum dimigrasi. */
    public static function sql_aktif($db, $alias = 'tr_invoicing')
    {
        return method_exists($db, 'field_exists') && $db->field_exists('sts_batal', 'tr_invoicing') ? ' AND ' . $alias . '.sts_batal = 0' : '';
    }
}
