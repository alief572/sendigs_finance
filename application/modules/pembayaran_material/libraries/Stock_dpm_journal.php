<?php
require_once __DIR__ . '/Payment_journal_validator.php';

class Stock_dpm_journal
{
    /**
     * Satu baris debet per barang PR Stok, COA dari master barang.
     *
     * @param object[] $items     stock_name, propose_purchase, price_ref, no_coa
     * @param array    $coa_names no_coa => nama di coa_master
     * @return array[] coa, nm_coa, keterangan, debit; total debit persis sama dengan $amount
     */
    public static function lines($document, array $items, array $coa_names, $amount)
    {
        $weighted = [];
        $total = 0.0;
        foreach ($items as $item) {
            $weight = (float) $item->propose_purchase * (float) $item->price_ref;
            if ($weight <= 0) continue;

            $name = trim((string) $item->stock_name) ?: 'ID ' . ($item->id_material ?? '?');
            $coa = trim((string) $item->no_coa);
            if ($coa === '') {
                throw new DomainException('COA barang "' . $name . '" (' . $document . ') belum diisi di master barang.');
            }
            if (($coa_names[$coa] ?? '') === '') {
                throw new DomainException('COA ' . $coa . ' barang "' . $name . '" (' . $document . ') tidak terdaftar.');
            }
            $weighted[] = [$weight, ['coa' => $coa, 'nm_coa' => $coa_names[$coa], 'keterangan' => $name]];
            $total += $weight;
        }
        if (!$weighted) {
            throw new DomainException('Barang PR Stok ' . $document . ' tidak ditemukan atau nilainya nol.');
        }

        $cents = Payment_journal_validator::cents(number_format((float) $amount, 2, '.', ''), $document);
        $left = $cents;
        $lines = [];
        foreach ($weighted as $index => list($weight, $line)) {
            // Dibulatkan ke bawah; sisa sen masuk baris terakhir supaya jurnal tetap balance.
            $share = $index === count($weighted) - 1 ? $left : (int) floor($cents * $weight / $total + 1e-6);
            $left -= $share;
            $lines[] = $line + ['debit' => number_format($share / 100, 2, '.', '')];
        }
        return $lines;
    }
}
