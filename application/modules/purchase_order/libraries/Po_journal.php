<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Aturan dan jurnal Jalur PO alur versi 2 (specs/docs/po, prosedur-po.xlsx bagian E). Tanpa database.
 * Nilai rupiah dibulatkan ke satuan. Baris jurnal: array('coa', 'debit', 'kredit').
 */
class Po_journal
{
    const GRUP_DP = 75;
    const GRUP_PROGRESS = 76;

    const COA_UANG_MUKA = '1105-01-07';
    const COA_PPN_MASUKAN = '1106-01-06';
    const COA_HUTANG = '2101-01-01';
    const COA_UNBILL = '2101-01-02';
    const PPN = 0.11;
    /** Nama singkat untuk pratinjau jurnal di layar; nama resmi tetap dari coa_master saat disimpan. */
    const NAMA = array(self::COA_UANG_MUKA => 'Uang Muka (DP) Pembelian', self::COA_PPN_MASUKAN => 'PPN Masukan', self::COA_HUTANG => 'Hutang Usaha', self::COA_UNBILL => 'Hutang Belum Ditagih (Unbill)');

    public static function ppn($dpp, $pkp)
    {
        return $pkp ? (float)round($dpp * self::PPN) : 0.0;
    }

    private static function line($coa, $debit, $kredit)
    {
        return array('coa' => $coa, 'debit' => (float)$debit, 'kredit' => (float)$kredit);
    }

    /** Baris bernilai 0 dibuang; jurnal yang tidak balance dianggap bug. */
    private static function journal(array $lines)
    {
        $lines = array_values(array_filter($lines, function ($l) {
            return $l['debit'] != 0 || $l['kredit'] != 0;
        }));
        if (abs(array_sum(array_column($lines, 'debit')) - array_sum(array_column($lines, 'kredit'))) > 0.001) {
            throw new RuntimeException('Jurnal PO tidak balance.');
        }
        return $lines;
    }

    /** $rows = baris TOP (group_top, progress). Hanya DP / Progress, total tepat 100%. */
    public static function check_top(array $rows)
    {
        if (!$rows) return 'TOP wajib diisi.';
        $total = 0;
        foreach ($rows as $row) {
            if (!in_array((int)$row['group_top'], array(self::GRUP_DP, self::GRUP_PROGRESS), true)) return 'Group TOP hanya DP atau Progress.';
            if (!is_numeric($row['progress']) || $row['progress'] <= 0) return 'Persentase TOP harus lebih dari 0.';
            $total += (float)$row['progress'];
        }
        return abs($total - 100) < 0.001 ? null : 'Total TOP harus 100%.';
    }

    /** Total persentase termin DP. */
    public static function dp_persen(array $rows)
    {
        $total = 0;
        foreach ($rows as $row) {
            if ((int)$row['group_top'] === self::GRUP_DP) $total += (float)$row['progress'];
        }
        return $total;
    }

    /** PO1: satu termin DP ditagih penuh. $dpp = DPP PO, $persen = persentase termin. */
    public static function ri_dp($dpp, $persen, $pkp)
    {
        $nilai = (float)round($dpp * $persen / 100);
        $ppn = self::ppn($nilai, $pkp);
        return array('dpp' => $nilai, 'ppn' => $ppn, 'total' => $nilai + $ppn, 'jurnal' => self::journal(array(
            self::line(self::COA_UANG_MUKA, $nilai, 0),
            self::line(self::COA_PPN_MASUKAN, $ppn, 0),
            self::line(self::COA_HUTANG, 0, $nilai + $ppn),
        )));
    }

    /**
     * PO3: jurnal Incoming sebesar nilai diterima. DP tidak dipotong di sini, kecuali PO DP 100%
     * yang memotong Uang Muka habis (sisanya, bila ada, tetap Unbill). $debit = [coa => nilai diterima].
     */
    public static function incoming(array $debit, $dp_persen, $sisa_dp)
    {
        if (!$debit || isset($debit[''])) throw new InvalidArgumentException('COA debit Incoming belum disetting.');
        $nilai = (float)array_sum($debit);
        $lines = array();
        foreach ($debit as $coa => $n) $lines[] = self::line((string)$coa, $n, 0);
        $potong = abs($dp_persen - 100) < 0.001 ? (float)min($sisa_dp, $nilai) : 0.0;
        return array('potong_dp' => $potong, 'unbill' => $nilai - $potong, 'jurnal' => self::journal(array_merge($lines, array(
            self::line(self::COA_UANG_MUKA, 0, $potong),
            self::line(self::COA_UNBILL, 0, $nilai - $potong),
        ))));
    }

    /** Bagi ongkir ke COA item. $bobot = [coa => DPP item seluruh PO]; dibulatkan ke bawah, sisa ke COA terakhir. */
    public static function bagi_ongkir($nilai, array $bobot)
    {
        $total = array_sum($bobot);
        if ($total <= 0) throw new InvalidArgumentException('Ongkos kirim tidak bisa dibagi: nilai item PO nol.');
        $sisa = (float)$nilai;
        $akhir = array_key_last($bobot);
        $out = array();
        foreach ($bobot as $coa => $b) {
            $out[$coa] = $coa === $akhir ? $sisa : (float)floor($nilai * $b / $total);
            $sisa -= $out[$coa];
        }
        return $out;
    }

    /**
     * Potong DP saat Receive Invoice Umum. $mode: 'proporsional' (% DP x nilai) atau 'full' (seluruh sisa).
     * $terakhir = tagihan terakhir PO, selalu full supaya Uang Muka habis.
     */
    public static function potong_dp($nilai, $dp_persen, $sisa_dp, $mode, $terakhir)
    {
        if (!in_array($mode, array('proporsional', 'full'), true)) throw new InvalidArgumentException('Cara potong DP tidak dikenal.');
        if ($terakhir || $mode === 'full') return (float)min($nilai, $sisa_dp);
        return (float)min($sisa_dp, round($nilai * $dp_persen / 100));
    }

    /** PO4: Receive Invoice Umum untuk satu PO di dalam satu Incoming. */
    public static function ri_umum($nilai, $potong, $pkp)
    {
        $dpp = (float)$nilai - $potong;
        $ppn = self::ppn($dpp, $pkp);
        return array('dpp' => $dpp, 'ppn' => $ppn, 'total' => $dpp + $ppn, 'jurnal' => self::journal(array(
            self::line(self::COA_UNBILL, $nilai, 0),
            self::line(self::COA_PPN_MASUKAN, $ppn, 0),
            self::line(self::COA_UANG_MUKA, 0, $potong),
            self::line(self::COA_HUTANG, 0, $dpp + $ppn),
        )));
    }
}
