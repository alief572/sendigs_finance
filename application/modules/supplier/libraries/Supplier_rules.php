<?php
defined('BASEPATH') or exit('No direct script access allowed');

/** Aturan murni Master Supplier (FR-RFQ-05..11). */
class Supplier_rules
{
    const JENIS = ['vendor' => 'Vendor (kirim penawaran)', 'ecom' => 'E-commerce / marketplace'];
    const SKOR = [5 => 'Sangat baik', 4 => 'Baik', 3 => 'Cukup', 2 => 'Kurang', 1 => 'Buruk'];

    /** Kode berikutnya SUP-NNN: angka terbesar pada kode berformat SUP-NNN + 1. Kode lama (SUPyy00000) tidak dihitung. */
    public static function kode_berikutnya(array $kode)
    {
        $max = 0;
        foreach ($kode as $k) {
            if (preg_match('/^SUP-(\d+)$/', (string) $k, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        return 'SUP-' . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Baris rekening dari form: baris kosong dibuang, atas nama default nama supplier, tepat 1 utama.
     * @return array [rows, pesan kesalahan|null]
     */
    public static function rekening(array $rows, $namaSupplier)
    {
        $out = [];
        foreach ($rows as $r) {
            if (!is_array($r)) {
                return [[], 'Data rekening tidak valid.'];
            }
            $v = [];
            foreach (['bank' => 50, 'nomor' => 50, 'atas_nama' => 255] as $k => $max) {
                $v[$k] = isset($r[$k]) && is_scalar($r[$k]) ? trim((string) $r[$k]) : '';
                if (strlen($v[$k]) > $max) {
                    return [[], 'Isian rekening terlalu panjang.'];
                }
            }
            if ($v['bank'] === '' && $v['nomor'] === '' && $v['atas_nama'] === '') {
                continue;
            }
            if ($v['bank'] === '' || $v['nomor'] === '') {
                return [[], 'Lengkapi Bank dan No. Rekening di setiap baris rekening (atau hapus barisnya).'];
            }
            if ($v['atas_nama'] === '') {
                $v['atas_nama'] = trim((string) $namaSupplier);
            }
            $v['utama'] = !empty($r['utama']) ? 1 : 0;
            $out[] = $v;
        }
        $utama = false;
        foreach ($out as &$r) {
            $r['utama'] = $r['utama'] && !$utama ? 1 : 0;
            $utama = $utama || $r['utama'] === 1;
        }
        unset($r);
        if ($out && !$utama) {
            $out[0]['utama'] = 1;
        }
        return [$out, null];
    }

    /** Teks rekening utama untuk kolom lama new_supplier.bank_account (varchar 50). */
    public static function teks_rekening(array $rows)
    {
        foreach ($rows as $r) {
            if ($r['utama']) {
                return substr(trim($r['bank'] . ' ' . $r['nomor']), 0, 50);
            }
        }
        return '';
    }

    /**
     * $d: isian form. $lain: supplier lain yang belum dihapus (baris dengan nama, jenis).
     * @return string|null pesan kesalahan pertama
     */
    public static function periksa(array $d, array $lain)
    {
        $nama = trim((string) ($d['nama'] ?? ''));
        if ($nama === '') {
            return 'Nama supplier wajib diisi.';
        }
        $jenis = (string) ($d['jenis'] ?? '');
        if (!isset(self::JENIS[$jenis])) {
            return 'Pilih jenis supplier.';
        }
        foreach ($lain as $s) {
            if (strcasecmp(trim((string) $s['nama']), $nama) === 0) {
                return 'Nama supplier sudah terdaftar' . (!empty($s['kode_supplier']) ? ' (' . $s['kode_supplier'] . ')' : '') . '.';
            }
            if ($jenis === 'ecom' && ($s['jenis'] ?? '') === 'ecom') {
                return 'Supplier e-commerce sudah ada (' . $s['nama'] . '). Cukup 1; harga dicatat per RFQ.';
            }
        }
        if (!in_array((string) ($d['pkp'] ?? ''), ['0', '1'], true)) {
            return 'Pilih status PKP.';
        }
        if ((string) $d['pkp'] === '1' && trim((string) ($d['tax_number'] ?? '')) === '') {
            return 'NPWP wajib untuk supplier PKP.';
        }
        if ($jenis === 'vendor' && trim((string) ($d['email'] ?? '')) === '') {
            return 'Email 1 wajib (dipakai kirim RFQ / PO).';
        }
        foreach (['email', 'email2', 'email3'] as $k) {
            $mail = trim((string) ($d[$k] ?? ''));
            if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                return 'Format email tidak valid: ' . $mail;
            }
        }
        return null;
    }

    /** Potongan where supplier aktif untuk form pembuatan PO / RFQ baru; kosong bila kolom belum dimigrasi. */
    public static function where_aktif($db)
    {
        return method_exists($db, 'field_exists') && $db->field_exists('aktif', 'new_supplier') ? ['aktif' => 1] : [];
    }
}
