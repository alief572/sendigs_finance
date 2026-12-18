<?php
defined('BASEPATH') || exit('No direct script access allowed');
require_once dirname(__DIR__, 2) . '/invoicing/libraries/Invoice_calculation.php';
require_once dirname(__DIR__, 2) . '/penerimaan_uang/libraries/Penerimaan_calculation.php';

/**
 * Aturan Bukti Potong PPh (specs/docs/pph-invoice). Satu baris = satu detail penerimaan. Tanpa jurnal.
 * Nominal dalam sen. Tidak menyentuh database kecuali has_dependency().
 */
class Pph_bukti_potong
{
    const UMUR_MERAH = 30;
    /** Kategori dokumen pengembalian di Request Payment (request_payment.tipe, maks. 20 karakter). */
    const TIPE_PENGEMBALIAN = 'pengembalian_pph';
    const COA_PPH = array('23' => '1106-01-02', 'final' => '1106-01-05');
    /** Grup company -> id pemilik jurnal. */
    const OWNER = array('STM' => '7', 'VUCA' => '4', 'SUSTAIN' => '3');

    private static function cents($value)
    {
        return (int) round(((float) $value) * 100);
    }

    private static function snapshot(array $r)
    {
        $snap = (int) ($r['consulting_version'] ?? 0) === 3 ? json_decode((string) ($r['consulting_snapshot'] ?? ''), true) : null;
        return is_array($snap) ? $snap : null;
    }

    public static function treatment(array $r)
    {
        $snap = self::snapshot($r);
        return strtoupper((string) ($snap['tax_treatment'] ?? $r['tax_treatment'] ?? ''));
    }

    /**
     * PPh penerimaan ini dalam sen, null bila tidak bisa dihitung.
     * "Potong": nilai di penerimaan. Selain itu proporsi bagian piutang yang dilunasi penerimaan ini
     * (selisih kumulatif, sehingga jumlah semua cicilan = batas PPh invoice).
     */
    public static function amount(array $r)
    {
        $dipotong = ($r['pph23_dipotong'] ?? '') === 'Y';
        $stored = self::cents($r['pph23'] ?? 0);
        if ($dipotong && $stored > 0) return $stored;

        $snap = self::snapshot($r);
        if ($snap) {
            // Versi baru "potong" tanpa PPh berarti memang tidak ada yang dipotong pada penerimaan ini.
            if ($dipotong) return 0;
            if (!isset($snap['pph_limit'], $snap['sales'], $snap['reduction'], $snap['sisa'])) return null;
            $awal = Penerimaan_calculation::tax_calc((int) $snap['sales'], (string) ($snap['tax_treatment'] ?? 'PKP'))['piutang'];
            if ($awal <= 0) return null;
            $setelah = max(0, min($awal, $awal - (int) $snap['sisa']));
            $sebelum = max(0, $setelah - (int) $snap['reduction']);
            $limit = (int) $snap['pph_limit'];
            return (int) round($limit * $setelah / $awal) - (int) round($limit * $sebelum / $awal);
        }

        $sales = self::cents(($r['total_nominal_jurnal'] ?? 0) ?: (($r['total_nominal'] ?? 0) ?: ($r['dpp'] ?? 0)));
        $limit = self::cents($r['pph_jurnal'] ?? 0);
        if ($limit <= 0) $limit = (int) round($sales * (($r['tipe_invoice'] ?? '') === '1' ? 0.005 : 0.02));
        if ($limit <= 0) return null;
        if ((int) ($r['receipts'] ?? 1) <= 1) return $limit;

        // Data lama dengan cicilan: proporsi hanya bila angkanya tersedia, tidak ditebak.
        $awal = self::cents(($r['total_akhir_jurnal'] ?? 0) ?: ($r['total_akhir'] ?? 0));
        $terima = self::cents($r['penerimaan'] ?? 0);
        return ($awal > 0 && $terima > 0) ? (int) round($limit * min(1, $terima / $awal)) : null;
    }

    /** null = tidak tampil di menu. */
    public static function classify(array $r)
    {
        $pilih = $r['pph23_dipotong'] ?? '';
        if ($pilih !== 'Y' && $pilih !== 'N') return null;
        $treatment = self::treatment($r);
        if ($treatment === 'DEP') return null;
        // Sudah dicatat lewat menu lama: hanya tampil di History.
        if (!empty($r['ada_setor_lama']) || (string) ($r['sts_pph_23'] ?? '') === '1') return null;
        // UMKM tidak potong = PPh Final disetor sendiri, tidak ada yang dikembalikan atau ditagih.
        if ($pilih === 'N' && $treatment === 'UMKM') return null;

        $nilai = self::amount($r);
        if ($pilih === 'Y' && $nilai === 0) return null;

        // Pengembalian yang sudah dibayar: client berikutnya mengirim bukti potong, jadi pindah ke tab Dipotong.
        $diajukan = !empty($r['kpph_no']);
        $dibayar = $diajukan && (string) ($r['pay_status'] ?? '') === '2';
        if ($diajukan && !empty($r['kpph_nominal'])) $nilai = self::cents($r['kpph_nominal']);
        $tab = ($pilih === 'Y' || $dibayar) ? 'dipotong' : 'tidak';
        if (!empty($r['bupot_id'])) {
            $status = 'selesai';
        } elseif (($r['tindak_status'] ?? '') === 'closed') {
            $status = 'closed';
        } elseif ($diajukan && !$dibayar) {
            $status = 'proses';
        } else {
            $status = $tab === 'dipotong' ? 'menunggu' : 'belum';
        }
        return array(
            'tab' => $tab,
            'status' => $status,
            'jenis' => ($treatment === 'UMKM' || ($r['tipe_invoice'] ?? '') === '1') ? 'final' : '23',
            'nilai' => $nilai,
            // Tanpa nominal tidak bisa dicocokkan dengan bukti potong: hanya bisa di-Close.
            'bisa_bukti' => $status === 'menunggu' && $nilai > 0,
            'bisa_close' => $status === 'belum' || ($status === 'menunggu' && !$nilai),
            'bisa_refund' => $status === 'belum' && $nilai > 0,
        );
    }

    /** Tahap dokumen pengembalian yang belum dibayar, dibaca dari data Request Payment. */
    public static function refund_stage(array $r)
    {
        if (empty($r['kpph_no'])) return null;
        if ((string) ($r['pay_status'] ?? '') === '2') return 'Dibayar';
        if (!empty($r['pay_status'])) return 'Menunggu Payment' . (!empty($r['pgj_no']) ? ' (' . $r['pgj_no'] . ')' : '');
        if (!empty($r['pgj_pending'])) return 'Approval ' . $r['pgj_pending'];
        return (string) ($r['rp_status'] ?? '') === '1' || (string) ($r['rp_status'] ?? '') === '2' ? 'Di Request Payment' : 'Perlu dicek di Request Payment';
    }

    public static function validate_refund(array $in, $nilaiSistem)
    {
        if ((int) $nilaiSistem <= 0) throw new InvalidArgumentException('Nominal pengembalian tidak dapat dihitung.');
        $tanggal = self::text($in['tanggal'] ?? null, 'Tanggal Request', 10);
        $parsed = DateTime::createFromFormat('!Y-m-d', $tanggal);
        if (!$parsed || $parsed->format('Y-m-d') !== $tanggal) throw new InvalidArgumentException('Tanggal Request tidak valid.');
        $noRek = self::text($in['no_rekening'] ?? null, 'No. Rekening', 50);
        if (!preg_match('/^\d+$/', $noRek)) throw new InvalidArgumentException('No. Rekening harus angka.');
        return array(
            'tanggal_request' => $tanggal,
            'nominal' => number_format($nilaiSistem / 100, 2, '.', ''),
            'bank' => self::text($in['bank'] ?? null, 'Bank Tujuan', 100),
            'no_rekening' => $noRek,
            'nama_rekening' => self::text($in['nama_rekening'] ?? null, 'Nama Rekening', 150),
            'keterangan' => self::text($in['keterangan'] ?? null, 'Keterangan', 150),
        );
    }

    public static function age_days($tanggal, $today)
    {
        $a = strtotime(substr((string) $tanggal, 0, 10));
        $b = strtotime($today);
        return $a && $b ? max(0, (int) floor(($b - $a) / 86400)) : null;
    }

    private static function text($value, $label, $max, $required = true)
    {
        if ($value !== null && !is_string($value)) throw new InvalidArgumentException($label . ' tidak valid.');
        $value = trim((string) $value);
        if ($required && $value === '') throw new InvalidArgumentException($label . ' wajib diisi.');
        if (mb_strlen($value, 'UTF-8') > $max) throw new InvalidArgumentException($label . ' maksimal ' . $max . ' karakter.');
        return $value;
    }

    /** $nilaiSistem dalam sen. Mengembalikan isian bersih. */
    public static function validate_bukti(array $in, $nilaiSistem)
    {
        $tanggal = self::text($in['tanggal'] ?? null, 'Tanggal bukti potong', 10);
        $parsed = DateTime::createFromFormat('!Y-m-d', $tanggal);
        if (!$parsed || $parsed->format('Y-m-d') !== $tanggal) throw new InvalidArgumentException('Tanggal bukti potong tidak valid.');
        $raw = str_replace(',', '', self::text($in['nilai'] ?? null, 'Nilai PPh', 32));
        if (!preg_match('/^\d{1,13}(\.\d{1,2})?$/', $raw)) throw new InvalidArgumentException('Nilai PPh tidak valid.');
        if (self::cents($raw) !== (int) $nilaiSistem) {
            throw new InvalidArgumentException('Nilai bukti potong harus sama dengan PPh di sistem (' . number_format($nilaiSistem / 100, 2) . ').');
        }
        return array(
            'no_bukti_potong' => self::text($in['no_bukti_potong'] ?? null, 'No. Bukti Potong', 60),
            'tanggal' => $tanggal,
            'npwp' => self::text($in['npwp'] ?? null, 'NPWP / NITKU', 60, false),
            'nilai_pph' => number_format($nilaiSistem / 100, 2, '.', ''),
        );
    }

    /** Draft: semua isian opsional; hanya tipe, panjang, dan format tanggal yang diperiksa. Nilai disimpan apa adanya. */
    public static function validate_draft(array $in)
    {
        $tanggal = self::text($in['tanggal'] ?? null, 'Tanggal bukti potong', 10, false);
        if ($tanggal !== '') {
            $parsed = DateTime::createFromFormat('!Y-m-d', $tanggal);
            if (!$parsed || $parsed->format('Y-m-d') !== $tanggal) throw new InvalidArgumentException('Tanggal bukti potong tidak valid.');
        }
        return array(
            'no_bukti_potong' => self::text($in['no_bukti_potong'] ?? null, 'No. Bukti Potong', 60, false),
            'tanggal' => $tanggal === '' ? null : $tanggal,
            'npwp' => self::text($in['npwp'] ?? null, 'NPWP / NITKU', 60, false),
            'nilai' => self::text($in['nilai'] ?? null, 'Nilai PPh', 32, false),
        );
    }

    public static function validate_alasan($alasan)
    {
        return self::text($alasan, 'Alasan Close', 500);
    }

    /** True bila penerimaan sudah punya bukti potong atau di-Close; dipakai rollback Penerimaan Piutang. */
    public static function has_dependency($db, array $detailIds)
    {
        $ids = array_values(array_filter(array_map('intval', $detailIds)));
        if (!$ids) return false;
        foreach (array('tr_pph_bukti_potong', 'tr_pph_tindak', 'tr_pph_pengembalian') as $table) {
            // Sebelum migrasi dijalankan tabel belum ada.
            if (!$db->table_exists($table)) continue;
            $query = $db->query('SELECT id FROM ' . $table . ' WHERE id_detail_penerimaan IN (' . implode(',', $ids) . ') LIMIT 1');
            if ($query === false) throw new RuntimeException('Dependensi bukti potong tidak dapat diperiksa.');
            if ($query->row_array()) return true;
        }
        return false;
    }
}
