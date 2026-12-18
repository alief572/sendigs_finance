<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * PPN & PPh pada Expense (ER-R-01..13).
 * Realisasi (tr_expense.jumlah) = uang yang dibayar ke vendor, sebelum PPN dan sudah dipotong PPh.
 * Biaya = Realisasi + PPh (item Kena PPh). PPh dicatat Cr Hutang PPh dan dibayar perusahaan manual.
 */
class Expense_tax
{
    const COA_PPN = '1106-01-06';
    const COA_PPH = ['21' => '2104-01-02', '23' => '2104-01-03'];

    /** Baca dari POST atau row tr_expense; kolom/field yang tidak ada dianggap 0. */
    public static function read($source)
    {
        $source = (array) $source;
        $amount = function ($key) use ($source) {
            $value = str_replace(',', '', trim((string) ($source[$key] ?? '')));
            if ($value === '') return 0.0;
            if (!is_numeric($value) || (float) $value < 0) throw new DomainException('Nominal PPN/PPh tidak valid.');
            return round((float) $value, 2);
        };
        $tax = [
            'ppn' => $amount('nilai_ppn'),
            'pph' => $amount('nilai_pph'),
            'jenis' => (string) ($source['pph_jenis'] ?? '') === '21' ? '21' : '23',
        ];
        // Perlakuan "ditanggung perusahaan" dihapus (ER-R-11); dokumen lama jenis itu tidak boleh dijurnal ulang diam-diam.
        if (($source['pph_mode'] ?? '') === 'tanggung' && $tax['pph'] > 0) {
            throw new DomainException('PPh ditanggung perusahaan sudah tidak didukung (ER-R-11).');
        }
        return $tax;
    }

    /** Uang yang terpakai dari kasbon / diganti ke karyawan: dibayar ke vendor = Realisasi + PPN. */
    public static function total($realisasi, array $tax)
    {
        return round((float) $realisasi + $tax['ppn'], 2);
    }

    /** Total biaya / DPP = Realisasi + PPh. */
    public static function biaya($realisasi, array $tax)
    {
        return round((float) $realisasi + $tax['pph'], 2);
    }

    /** Bagian lebih kasbon yang berasal dari PPh = min(PPh, lebih kasbon). Jurnalnya ke Hutang PPh, bukan 1103-01-15. */
    public static function pphLebihKasbon($selisih, array $tax)
    {
        return $selisih > 0 ? round(min($tax['pph'], (float) $selisih), 2) : 0.0;
    }

    /**
     * Bagi PPh ke item yang dicentang Kena PPh, proporsional terhadap realisasinya;
     * sisa pembulatan di item terakhir. $expenses dan $flags berindeks sama.
     * Mengembalikan alokasi per indeks (0 untuk item tak dicentang).
     */
    public static function allocate(array $expenses, array $flags, $pph)
    {
        $result = array_fill_keys(array_keys($expenses), 0.0);
        $pph = round((float) $pph, 2);
        if ($pph <= 0) return $result;
        $picked = [];
        foreach ($expenses as $key => $value) {
            if (!empty($flags[$key])) $picked[$key] = (float) $value;
        }
        $base = array_sum($picked);
        if (!$picked || $base <= 0) {
            throw new DomainException('PPh diisi, tetapi belum ada item yang dicentang Kena PPh.');
        }
        $left = $pph;
        $last = array_key_last($picked);
        foreach ($picked as $key => $value) {
            $part = $key === $last ? $left : round($pph * $value / $base, 2);
            $result[$key] = $part;
            $left = round($left - $part, 2);
        }
        return $result;
    }

    /** Baris jurnal pajak: Dr PPN dan Cr Hutang PPh. Biaya item (termasuk PPh) dijurnal terpisah. */
    public static function rows(array $tax)
    {
        $rows = [];
        $add = function ($coa, $label, $debit, $kredit) use (&$rows) {
            $rows[] = compact('coa', 'label', 'debit', 'kredit');
        };
        if ($tax['ppn'] > 0) $add(self::COA_PPN, 'PPN', $tax['ppn'], 0);
        if ($tax['pph'] > 0) $add(self::COA_PPH[$tax['jenis']], 'PPh ' . $tax['jenis'] . ' (dipotong)', 0, $tax['pph']);
        return $rows;
    }

    /** Kolom untuk insert/update; kosong bila migration 009 belum jalan dan tidak ada pajak. */
    public static function columns(array $tax, $db)
    {
        if ($tax['ppn'] <= 0 && $tax['pph'] <= 0
            && !(method_exists($db, 'field_exists') && $db->field_exists('nilai_ppn', 'tr_expense'))) {
            return [];
        }
        return ['nilai_ppn' => $tax['ppn'], 'nilai_pph' => $tax['pph'], 'pph_jenis' => $tax['jenis']];
    }
}
