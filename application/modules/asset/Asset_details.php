<?php
require_once dirname(__DIR__, 2) . '/libraries/Asset_depreciation.php';
defined('BASEPATH') or exit('No direct script access allowed');

class Asset_details
{
    const TEXT_FIELDS = [
        'merk' => 'Merk', 'no_seri' => 'No. Seri',
        'rentang_ukur' => 'Rentang Ukur', 'resolusi' => 'Resolusi',
        'lokasi_fisik' => 'Lokasi', 'operator_default' => 'Analis Default / Operator',
        'deskripsi_alat' => 'Deskripsi Alat', 'keterangan' => 'Keterangan'
    ];

    public static function limit($key)
    {
        return in_array($key, ['deskripsi_alat', 'keterangan'], true) ? 4000 : 150;
    }

    public static function parse(array $input)
    {
        $fields = [];
        foreach (self::TEXT_FIELDS as $key => $label) {
            if (!isset($input[$key])) continue;
            if (!is_string($input[$key]) || mb_strlen($input[$key], 'UTF-8') > self::limit($key)) {
                throw new InvalidArgumentException($label . ' maksimal ' . self::limit($key) . ' karakter.');
            }
            $fields[$key] = trim($input[$key]);
        }
        foreach (['utilitas_per_hari' => 4294967295, 'hari_per_tahun' => 366] as $key => $max) {
            if (!isset($input[$key])) continue;
            $value = filter_var($input[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $max]]);
            if ($value === false) {
                throw new InvalidArgumentException(ucfirst(str_replace('_', ' ', $key)) . ' harus bilangan bulat antara 0 dan ' . $max . '.');
            }
            $fields[$key] = $value;
        }
        if (isset($input['disposal_persen'])) {
            $fields['disposal_persen'] = Asset_depreciation::percent($input['disposal_persen']);
        }
        return $fields;
    }
}
