<?php

/**
 * Nomor voucher BBK tersimpan: YYYY-COMPANY/BBK/romawi/NN. Bulan/tahun mengikuti tanggal bayar
 * (payment_approve.tgl_bayar); urutan per company per bulan mengikuti urutan pembayaran diproses,
 * sehingga nomor yang sudah terbit tidak bergeser. Berlaku untuk pembayaran yang diproses sejak START;
 * pembayaran sebelumnya tetap memakai nomor hitung lama di Rp_transfer_record::voucherNo, dan
 * nomor tersimpan pada bulan yang sama melanjutkan setelahnya.
 */
final class Bbk_voucher
{
    const START = '2026-12-01 00:00:00';
    const TABLE = 'tr_bbk_voucher';
    const MAX_URUT = 99;
    const COMPANIES = ['7' => 'STM', '3' => 'SUSTAIN', '4' => 'VUCA'];
    const ROMAN = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /** Payment transfer bernomor hitung lama; parameter: company, awal bulan, awal bulan, START. */
    const LEGACY_SQL = "SELECT DISTINCT t.id_payment FROM tr_rp_transfer t JOIN tr_rp_pengajuan_h h ON h.id=t.id_pengajuan
        JOIN tr_rp_pengajuan_d d ON d.id_transfer=t.id AND d.decision='approved'
        JOIN payment_approve pa ON BINARY pa.id=BINARY d.payment_approval_id
        WHERE t.status='paid' AND h.deleted=0 AND h.company_id=? AND pa.tgl_bayar>=? AND pa.tgl_bayar<DATE_ADD(?, INTERVAL 1 MONTH)
        AND NOT EXISTS (SELECT 1 FROM tr_payment_paid pp WHERE BINARY pp.id=BINARY t.id_payment AND pp.created_on>=?)
        ORDER BY t.id_payment";

    public static function applies($processedAt)
    {
        return (string) $processedAt >= self::START;
    }

    /**
     * Beri nomor BBK berikutnya untuk satu pembayaran. Pemanggil wajib sudah memegang lock
     * Payment_reference dan transaksi DB yang sama dengan insert tr_payment_paid.
     * Mengembalikan null untuk pembayaran yang diproses sebelum START.
     */
    public static function assign($db, $idPayment, $companyId, $processedAt, $paidDate)
    {
        $processed = self::datetime($processedAt);
        if (!self::applies($processed)) {
            return null;
        }
        $companyId = (string) $companyId;
        if (!isset(self::COMPANIES[$companyId])) {
            throw new DomainException('Company pembayaran tidak dikenali untuk nomor BBK.');
        }
        if (is_callable([$db, 'table_exists']) && !$db->table_exists(self::TABLE)) {
            throw new DomainException('Tabel nomor BBK belum dibuat. Jalankan migration pembayaran_material 002.');
        }
        $periode = self::periode($paidDate);
        if ($periode === null) {
            throw new DomainException('Tanggal bayar tidak valid untuk nomor BBK.');
        }
        $row = self::result($db, $db->query('SELECT MAX(urut) AS urut FROM ' . self::TABLE . ' WHERE company_id=? AND periode=?', [$companyId, $periode]))->row();
        $urut = max((int) ($row->urut ?? 0), count(self::legacyIds($db, $companyId, $periode))) + 1;
        if ($urut > self::MAX_URUT) {
            throw new DomainException('Nomor BBK ' . self::COMPANIES[$companyId] . ' bulan ' . $periode . ' sudah mencapai ' . self::MAX_URUT . '.');
        }
        $number = self::format(self::COMPANIES[$companyId], $periode, $urut);
        self::result($db, $db->insert(self::TABLE, [
            'id_payment' => (string) $idPayment, 'company_id' => $companyId, 'company_kode' => self::COMPANIES[$companyId],
            'periode' => $periode, 'urut' => $urut, 'no_bbk' => $number, 'processed_at' => $processed, 'created_on' => date('Y-m-d H:i:s'),
        ]));
        return $number;
    }

    /** Id payment pemegang nomor hitung lama pada satu company dan bulan bayar (YYYY-MM), urut nomor BK. */
    public static function legacyIds($db, $companyId, $periode)
    {
        if (is_callable([$db, 'table_exists']) && !$db->table_exists('tr_rp_transfer')) {
            return [];
        }
        $start = $periode . '-01';
        return array_column(self::result($db, $db->query(self::LEGACY_SQL, [(string) $companyId, $start, $start, self::START]))->result_array(), 'id_payment');
    }

    /** YYYY-MM dari tanggal bayar Y-m-d, null bila tidak valid. */
    public static function periode($paidDate)
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $paidDate);
        return $date && $date->format('Y-m-d') === (string) $paidDate ? $date->format('Y-m') : null;
    }

    public static function format($kode, $periode, $urut)
    {
        return substr($periode, 0, 4) . '-' . strtoupper((string) $kode) . '/BBK/' . self::ROMAN[(int) substr($periode, 5, 2) - 1]
            . '/' . str_pad((string) $urut, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Company id (7/3/4) dari id atau nama company jurnal/dokumen. Id 7/3/4 sama di hasil
     * resolve_document_company dan kons_tr_company; selain itu dicocokkan dari nama. Null bila tidak dikenali.
     */
    public static function companyOf($id, $name = '')
    {
        $id = trim((string) $id);
        if (isset(self::COMPANIES[$id])) {
            return $id;
        }
        $name = strtoupper((string) $name);
        foreach (['4' => 'VUCA', '3' => 'SUSTAIN', '7' => 'STM'] as $companyId => $keyword) {
            if (preg_match('/\b' . $keyword . '\b/', $name)) {
                return (string) $companyId;
            }
        }
        return null;
    }

    /**
     * Company dari baris jurnal pembayaran: baris kredit COA bank pembayar bila ada, selain itu semua baris.
     * Null bila tidak ada atau lebih dari satu company.
     */
    public static function companyFromJournal(array $rows, $bankCoa)
    {
        $bankRows = array_filter($rows, static function ($row) use ($bankCoa) {
            return (string) ($row['coa'] ?? '') === (string) $bankCoa && (float) str_replace(',', '', (string) ($row['kredit'] ?? 0)) > 0;
        });
        $companies = [];
        foreach ($bankRows ?: $rows as $row) {
            // Jalur lama mengisi id_company=1 untuk sebagian baris; id itu tidak dikenali sehingga nama yang menentukan.
            $company = self::companyOf($row['id_company'] ?? '', $row['nm_company'] ?? '');
            if ($company !== null) {
                $companies[$company] = true;
            }
        }
        return count($companies) === 1 ? (string) key($companies) : null;
    }

    /**
     * Rencana backfill: $payments = [['id_payment','processed_at','paid_date','company_id'|null], ...].
     * Urut waktu proses lalu id_payment, nomor per company per bulan bayar. $offsets['company|YYYY-MM'] =
     * jumlah nomor hitung lama yang sudah terpakai (default 0).
     * Mengembalikan ['rows' => baris siap insert, 'unresolved' => id tanpa company/tanggal bayar, 'overflow' => company/periode > 99].
     */
    public static function plan(array $payments, array $offsets = [])
    {
        usort($payments, static function ($a, $b) {
            return [(string) $a['processed_at'], (string) $a['id_payment']] <=> [(string) $b['processed_at'], (string) $b['id_payment']];
        });
        $rows = [];
        $unresolved = [];
        $overflow = [];
        $counters = [];
        foreach ($payments as $payment) {
            $processed = self::datetime($payment['processed_at']);
            if (!self::applies($processed)) {
                continue;
            }
            $companyId = (string) ($payment['company_id'] ?? '');
            $periode = self::periode($payment['paid_date'] ?? '');
            if (!isset(self::COMPANIES[$companyId]) || $periode === null) {
                $unresolved[] = (string) $payment['id_payment'];
                continue;
            }
            $urut = $counters[$companyId][$periode] = ($counters[$companyId][$periode] ?? (int) ($offsets[$companyId . '|' . $periode] ?? 0)) + 1;
            if ($urut > self::MAX_URUT) {
                $overflow[self::COMPANIES[$companyId] . ' ' . $periode] = true;
                continue;
            }
            $rows[] = [
                'id_payment' => (string) $payment['id_payment'], 'company_id' => $companyId, 'company_kode' => self::COMPANIES[$companyId],
                'periode' => $periode, 'urut' => $urut, 'no_bbk' => self::format(self::COMPANIES[$companyId], $periode, $urut), 'processed_at' => $processed,
            ];
        }
        return ['rows' => $rows, 'unresolved' => $unresolved, 'overflow' => array_keys($overflow)];
    }

    public static function find($db, $idPayment)
    {
        $found = self::findMany($db, [(string) $idPayment]);
        return $found[(string) $idPayment] ?? null;
    }

    /** Nomor BBK tersimpan per id_payment; tabel belum ada = kosong. */
    public static function findMany($db, array $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids), 'strlen')));
        if (!$ids || (is_callable([$db, 'table_exists']) && !$db->table_exists(self::TABLE))) {
            return [];
        }
        $found = [];
        foreach (array_chunk($ids, 200) as $chunk) {
            $rows = self::result($db, $db->query('SELECT id_payment, no_bbk FROM ' . self::TABLE . ' WHERE id_payment IN ?', [$chunk]))->result_array();
            foreach ($rows as $row) {
                $found[(string) $row['id_payment']] = (string) $row['no_bbk'];
            }
        }
        return $found;
    }

    /** Waktu proses pembayaran (tr_payment_paid.created_on), null bila tidak ada. */
    public static function processedAt($db, $idPayment)
    {
        $row = self::result($db, $db->query('SELECT created_on FROM tr_payment_paid WHERE id=?', [(string) $idPayment]))->row();
        return $row && !empty($row->created_on) ? (string) $row->created_on : null;
    }

    private static function datetime($value)
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) $value);
        if (!$date || $date->format('Y-m-d H:i:s') !== (string) $value) {
            throw new DomainException('Waktu proses pembayaran tidak valid untuk nomor BBK.');
        }
        return (string) $value;
    }

    /** Gagal bila query mengembalikan false atau driver mencatat error (db_debug mati). */
    private static function result($db, $result)
    {
        $error = is_callable([$db, 'error']) ? $db->error() : null;
        $code = is_array($error) ? (string) ($error['code'] ?? '') : '';
        // mysqli: 0 = sukses; PDO: SQLSTATE '00000' = sukses.
        if ($result === false || !in_array($code, ['', '0', '00000'], true)) {
            throw new RuntimeException('Operasi nomor BBK gagal.');
        }
        return $result;
    }
}
