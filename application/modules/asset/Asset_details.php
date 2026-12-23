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

    const PLAN_FIELDS = [
        'perawatan' => ['tahun', 'tanggal', 'jenis', 'biaya'],
        'kalibrasi' => ['tahun', 'tanggal', 'jenis', 'biaya'],
        'bahan' => ['tipe', 'bahan', 'fungsi', 'pemakaian']
    ];

    public static function operationalPlan($json)
    {
        $input = is_string($json) ? json_decode($json, true) : null;
        $result = [];
        foreach (self::PLAN_FIELDS as $section => $keys) {
            if (!isset($input[$section]) || !is_array($input[$section])) {
                throw new InvalidArgumentException('Data ' . $section . ' tidak lengkap.');
            }
            $result[$section] = [];
            foreach ($input[$section] as $i => $row) {
                $clean = [];
                foreach ($keys as $key) {
                    $value = $row[$key] ?? null;
                    if (!is_string($value) || ($key !== 'fungsi' && trim($value) === '') || mb_strlen($value, 'UTF-8') > 150) {
                        throw new InvalidArgumentException("Periksa $key pada tabel $section.");
                    }
                    $clean[$key] = trim($value);
                }
                if ($section === 'bahan') {
                    if (!in_array($clean['tipe'], ['Consumable', 'APD'], true)) {
                        throw new InvalidArgumentException('Tipe bahan tidak valid.');
                    }
                } else {
                    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $clean['tanggal']);
                    if (!$date || $date->format('Y-m-d') !== $clean['tanggal'] || $date->format('Y') !== $clean['tahun']
                        || !preg_match('/^[0-9]{1,12}$/D', $clean['biaya'])) {
                        throw new InvalidArgumentException("Periksa tahun, tanggal, dan biaya $section.");
                    }
                }
                $result[$section][] = $clean;
            }
        }
        return json_encode($result, JSON_UNESCAPED_UNICODE);
    }
}
