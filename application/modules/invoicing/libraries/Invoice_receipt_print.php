<?php
defined('BASEPATH') || exit('No direct script access allowed');

/** Validasi dan kop cetakan Tanda Terima / Alamat Amplop (INV-R-27). Isian tidak disimpan (INV-R-29). */
class Invoice_receipt_print
{
    const MAX_ROWS = 20;
    const MONTHS = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');

    /** kons_tr_company 3 = Sustain, 4/5 = Vuca, selain itu STM. Kop Vuca final menunggu dari IT. */
    public static function kop($companyId)
    {
        $id = (int) $companyId;
        if ($id === 3) {
            return array('key' => 'sustain', 'nama' => 'PT. Sentral Sustainability Consulting', 'pengirim' => 'PT. SENTRAL SUSTAINABILITY CONSULTING', 'logo' => 'assets/images/sentral_sustain.png');
        }
        if ($id === 4 || $id === 5) {
            return array('key' => 'vuca', 'nama' => 'PT. Vuca Strategi Bisnis', 'pengirim' => 'PT VUCA STRATEGI BISNIS', 'logo' => 'assets/images/logo_vuca.png');
        }
        return array('key' => 'stm', 'nama' => 'PT. Sentral Tehnologi Managemen', 'pengirim' => 'SENTRAL SISTEM CONSULTING', 'logo' => 'assets/images/logo_sentral_tanda_terima.jpg');
    }

    public static function text($value, $label, $max = 200, $required = true)
    {
        if ($value !== null && !is_string($value)) throw new InvalidArgumentException($label . ' tidak valid.');
        $value = trim((string) $value);
        if ($required && $value === '') throw new InvalidArgumentException($label . ' wajib diisi.');
        if (mb_strlen($value, 'UTF-8') > $max) throw new InvalidArgumentException($label . ' terlalu panjang.');
        return $value;
    }

    public static function attachments($names, $quantities)
    {
        if (!is_array($names) || !is_array($quantities) || !$names || count($names) > self::MAX_ROWS || array_keys($names) !== array_keys($quantities)) {
            throw new InvalidArgumentException('List lampiran minimal 1 dan maksimal ' . self::MAX_ROWS . ' baris.');
        }
        $rows = array();
        foreach ($names as $key => $name) {
            $qty = $quantities[$key];
            if (!is_string($qty) || !preg_match('/^[1-9]\d{0,3}$/', $qty)) throw new InvalidArgumentException('Jumlah lampiran harus bilangan bulat minimal 1.');
            $rows[] = array('keterangan' => self::text($name, 'Keterangan lampiran'), 'jumlah' => (int) $qty);
        }
        return $rows;
    }

    /** Tanggal input user (Y-m-d). Kosong -> $default (tanggal invoice). Format salah atau lewat hari ini ditolak. */
    public static function receipt_date($value, $default)
    {
        if ($value !== null && !is_string($value)) throw new InvalidArgumentException('Tanggal tidak valid.');
        $value = trim((string) $value);
        if ($value === '') return $default;
        $d = DateTime::createFromFormat('!Y-m-d', $value);
        if (!$d || $d->format('Y-m-d') !== $value) throw new InvalidArgumentException('Tanggal tidak valid.');
        if ($value > date('Y-m-d')) throw new InvalidArgumentException('Tanggal tidak boleh melewati hari ini.');
        return $value;
    }

    /** "2026-11-05" -> "5 November 2026"; kosong -> "-". */
    public static function date_id($date)
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $date, $m) || !isset(self::MONTHS[(int) $m[2]])) return '-';
        return (int) $m[3] . ' ' . self::MONTHS[(int) $m[2]] . ' ' . $m[1];
    }
}
