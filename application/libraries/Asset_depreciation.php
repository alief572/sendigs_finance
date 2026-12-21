<?php
class Asset_depreciation
{
    public static function percent($value)
    {
        if (!is_scalar($value)) throw new InvalidArgumentException('Disposal tidak valid.');
        $value = str_replace(',', '.', trim((string)$value));
        if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/D', $value) || $value > 100) {
            throw new InvalidArgumentException('Disposal harus 0 hingga 100% dengan maksimal dua angka desimal.');
        }
        return $value;
    }

    // All postings are in whole rupiah. Round the residual once, per unit.
    public static function residual($cost, $percent)
    {
        $points = (int)round((float)self::percent($percent) * 100);
        return intdiv((int)$cost * $points + 5000, 10000);
    }

    public static function plan($cost, $percent, $years, $posted = 0, $closed = 0)
    {
        if ($cost <= 0 || $cost > 999999999999 || (int)$cost != $cost || $years < 1 || $years > 20 || (int)$years != $years) {
            throw new InvalidArgumentException('Periksa nilai per unit dan masa manfaat (1 sampai 20 tahun).');
        }
        $months = (int)$years * 12 - $closed;
        $remaining = (int)$cost - self::residual($cost, $percent) - $posted;
        if ($remaining < 0 || $months < 0 || (!$months && $remaining)) {
            throw new InvalidArgumentException('Nilai residu tidak sesuai dengan nilai buku atau sisa masa manfaat.');
        }
        $monthly = $months ? (int)round($remaining / $months) : 0;
        $amounts = [];
        // Absorb rounding in the final period without ever posting a negative amount.
        for ($i = 1; $i <= $months; $i++) {
            $amount = $i === $months ? $remaining : min($monthly, $remaining);
            $amounts[] = $amount;
            $remaining -= $amount;
        }
        return ['monthly' => $monthly, 'amounts' => $amounts];
    }
}
