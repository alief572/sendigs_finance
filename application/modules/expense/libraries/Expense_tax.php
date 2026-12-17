<?php
defined('BASEPATH') or exit('No direct script access allowed');

/** PPN & PPh pada Expense (ER-R-01..10). tr_expense.jumlah tetap DPP. */
class Expense_tax
{
    const COA_PPN = '1106-01-06';
    const COA_PPH = ['21' => '2104-01-02', '23' => '2104-01-03'];
    // Biaya Pajak: beban untuk PPh yang ditanggung perusahaan. Kosong = opsi dinonaktifkan.
    const COA_BEBAN_PPH = '7201-01-06';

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
            'mode' => ($source['pph_mode'] ?? '') === 'tanggung' ? 'tanggung' : 'potong',
        ];
        if ($tax['mode'] === 'tanggung' && $tax['pph'] > 0 && self::COA_BEBAN_PPH === '') {
            throw new DomainException('PPh ditanggung perusahaan belum bisa dipakai: nomor COA beban PPh belum ditentukan.');
        }
        return $tax;
    }

    /** Uang yang terpakai dari kasbon / diganti ke karyawan. */
    public static function total($dpp, array $tax)
    {
        return round((float) $dpp + $tax['ppn'] + ($tax['mode'] === 'tanggung' ? $tax['pph'] : 0), 2);
    }

    /** Baris jurnal tambahan; selalu seimbang dengan total(). */
    public static function rows(array $tax)
    {
        $rows = [];
        $add = function ($coa, $label, $debit, $kredit) use (&$rows) {
            $rows[] = compact('coa', 'label', 'debit', 'kredit');
        };
        if ($tax['ppn'] > 0) $add(self::COA_PPN, 'PPN', $tax['ppn'], 0);
        if ($tax['pph'] > 0) {
            $coa = self::COA_PPH[$tax['jenis']];
            $name = 'PPh ' . $tax['jenis'];
            if ($tax['mode'] === 'tanggung') $add(self::COA_BEBAN_PPH, 'Beban ' . $name . ' ditanggung perusahaan', $tax['pph'], 0);
            $add($coa, $name . ' (dipotong)', 0, $tax['pph']);
            $add($coa, $name . ' (disetor karyawan)', $tax['pph'], 0);
        }
        return $rows;
    }

    /** Kolom untuk insert/update; kosong bila migration 009 belum jalan dan tidak ada pajak. */
    public static function columns(array $tax, $db)
    {
        if ($tax['ppn'] <= 0 && $tax['pph'] <= 0
            && !(method_exists($db, 'field_exists') && $db->field_exists('nilai_ppn', 'tr_expense'))) {
            return [];
        }
        return ['nilai_ppn' => $tax['ppn'], 'nilai_pph' => $tax['pph'], 'pph_jenis' => $tax['jenis'], 'pph_mode' => $tax['mode']];
    }
}
