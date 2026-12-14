<?php

/**
 * Urutan tampilan dokumen Request Payment s/d Record Request Payment:
 * jenis transaksi (sama dengan kartu ringkasan), lalu nomor dokumen terkecil ke terbesar.
 */
class Rp_sort
{
    /** Ejaan kategori/tipe setelah spasi, "_" dan "-" dibuang. Posisi = urutan jenis. */
    const GROUPS = [
        ['cash'],
        ['kasbon'],
        ['expense'],
        ['periodik'],
        ['transport', 'transportasi'],
        ['pettycash', 'pettycashhutang', 'refillpettycash'],
        ['pengembalianpph'],
        ['directpayment'],
    ];

    public static function rank($kategori)
    {
        $value = str_replace([' ', '_', '-'], '', strtolower(trim((string) $kategori)));
        foreach (self::GROUPS as $rank => $names) {
            if (in_array($value, $names, true)) {
                return $rank;
            }
        }
        return count(self::GROUPS);
    }

    /** Kunci pembanding satu dokumen. Nomor berformat lebar tetap, jadi cukup dibandingkan sebagai teks. */
    public static function key($kategori, $number)
    {
        return [self::rank($kategori), strtoupper((string) $number)];
    }

    /** Urutkan baris (array atau object); hasilnya berindeks ulang dari 0. */
    public static function sort(array $rows, $categoryField = 'kategori', $numberField = 'no_dokumen')
    {
        usort($rows, static function ($a, $b) use ($categoryField, $numberField) {
            $a = (array) $a;
            $b = (array) $b;
            $left = self::key($a[$categoryField] ?? '', $a[$numberField] ?? '');
            $right = self::key($b[$categoryField] ?? '', $b[$numberField] ?? '');
            // strcmp, bukan <=>, supaya nomor tidak pernah dibandingkan sebagai angka.
            return ($left[0] <=> $right[0]) ?: strcmp($left[1], $right[1]);
        });
        return $rows;
    }

    /**
     * Sort dari klik header tabel. $rows harus sudah berurutan default: nilai yang sama tetap dalam urutan itu.
     * $field null = kolom No. Dokumen, yang urutannya adalah urutan default itu sendiri (atau kebalikannya).
     */
    public static function byColumn(array $rows, $field, $direction)
    {
        $sign = strtolower((string) $direction) === 'desc' ? -1 : 1;
        if ($field === null) {
            return $sign < 0 ? array_reverse($rows) : $rows;
        }
        usort($rows, static function ($a, $b) use ($field, $sign) {
            $left = $a[$field] ?? '';
            $right = $b[$field] ?? '';
            return $sign * (is_float($left) ? $left <=> $right : strcasecmp((string) $left, (string) $right));
        });
        return $rows;
    }

    /** Ekspresi ORDER BY untuk peringkat jenis, dipakai pada daftar yang dipaginasi di SQL. */
    public static function sql($column)
    {
        $value = "LOWER(REPLACE(REPLACE(REPLACE(TRIM($column),' ',''),'_',''),'-',''))";
        $sql = 'CASE';
        foreach (self::GROUPS as $rank => $names) {
            $sql .= " WHEN $value IN ('" . implode("','", $names) . "') THEN $rank";
        }
        return $sql . ' ELSE ' . count(self::GROUPS) . ' END';
    }
}
