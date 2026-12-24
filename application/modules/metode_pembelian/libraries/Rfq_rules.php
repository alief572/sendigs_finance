<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Aturan RFQ tanpa database (specs/docs/rfq/fr-nfr-rfq.md).
 * Method yang memvalidasi mengembalikan pesan untuk user, atau null bila lolos.
 */
class Rfq_rules
{
    const PPN_PERSEN = 11;

    const STATUS = array(
        'penawaran'    => 'Menunggu Penawaran',
        'perbandingan' => 'Perbandingan',
        'approval'     => 'Menunggu Approval',
        'ditolak'      => 'Ditolak',
        'disetujui'    => 'Disetujui',
        'po'           => 'PO Dibuat',
    );

    public static function status_label($status)
    {
        return isset(self::STATUS[$status]) ? self::STATUS[$status] : (string)$status;
    }

    /** RFQ-YYMM-NNN, urut per bulan. $last = nomor terbesar bulan itu atau null. */
    public static function next_number($last, $tanggal)
    {
        $prefix = 'RFQ-' . date('ym', strtotime($tanggal)) . '-';
        $seq = 0;
        if (is_string($last) && strpos($last, $prefix) === 0) {
            $seq = (int)substr($last, strlen($prefix));
        }
        return $prefix . str_pad($seq + 1, 3, '0', STR_PAD_LEFT);
    }

    public static function sub_number($no_rfq, $sub_no)
    {
        return $no_rfq . '-' . str_pad((int)$sub_no, 3, '0', STR_PAD_LEFT);
    }

    /** $items = item PR terpilih, masing-masing punya kunci 'jenis'. */
    public static function check_items(array $items)
    {
        if (!$items) return 'Pilih minimal 1 item PR.';
        if (count(array_unique(array_column($items, 'jenis'))) > 1) return '1 RFQ hanya boleh 1 jenis PR.';
        return null;
    }

    /** TOP terstruktur: baris {grp: DP|PROGRESS, pct, ket}, total tepat 100%. */
    public static function check_top(array $rows)
    {
        if (!$rows) return 'TOP wajib diisi.';
        $total = 0;
        foreach ($rows as $row) {
            if (!isset($row['grp'], $row['pct']) || !in_array($row['grp'], array('DP', 'PROGRESS'), true)) return 'Group TOP harus DP atau Progress.';
            if (!is_numeric($row['pct']) || $row['pct'] <= 0) return 'Persentase TOP harus lebih dari 0.';
            $total += (float)$row['pct'];
        }
        return abs($total - 100) < 0.001 ? null : 'Total TOP harus 100%.';
    }

    public static function top_text(array $rows)
    {
        $out = array();
        foreach ($rows as $row) {
            $pct = rtrim(rtrim(number_format((float)$row['pct'], 2, '.', ''), '0'), '.');
            $out[] = ($row['grp'] === 'DP' ? 'DP ' : 'Progress ') . $pct . '%';
        }
        return implode(' · ', $out);
    }

    /** Boleh ditutup bila semua supplier sudah berstatus dan minimal 1 harga dicatat. */
    public static function check_close(array $suppliers)
    {
        $statuses = array_column($suppliers, 'status');
        if (!$statuses || in_array('menunggu', $statuses, true)) return 'Semua supplier harus sudah dicatat harganya atau ditandai tidak menawar.';
        return in_array('dicatat', $statuses, true) ? null : 'Minimal 1 harga supplier harus dicatat.';
    }

    /** Subtotal, PPN (ikut PKP; pkp null dianggap PKP), ongkir, total. Ongkir ikut dasar PPN (PO-R-57/81). */
    public static function totals($subtotal, $ongkir, $pkp)
    {
        $ppn = ($pkp === null || (int)$pkp === 1) ? round(($subtotal + $ongkir) * self::PPN_PERSEN / 100) : 0;
        return array('sub' => (float)$subtotal, 'ongkir' => (float)$ongkir, 'ppn' => (float)$ppn, 'total' => (float)($subtotal + $ongkir + $ppn));
    }

    /**
     * Supplier termurah per item (harga sebelum PPN). Seri: sub nomor terkecil (urutan array).
     * $prices[id_supplier_rfq][id_item] = harga. Hasil [id_item => id_supplier_rfq].
     */
    public static function cheapest(array $item_ids, array $prices)
    {
        $out = array();
        foreach ($item_ids as $item) {
            $best = null;
            foreach ($prices as $sup => $per_item) {
                if (!isset($per_item[$item])) continue;
                if ($best === null || $per_item[$item] < $prices[$best][$item]) $best = $sup;
            }
            if ($best !== null) $out[$item] = $best;
        }
        return $out;
    }

    /** Semua item wajib punya pemenang yang memang memberi harga untuk item itu. */
    public static function check_winners(array $item_ids, array $picks, array $prices)
    {
        foreach ($item_ids as $item) {
            if (empty($picks[$item])) return 'Semua item wajib punya pemenang.';
            if (!isset($prices[$picks[$item]][$item])) return 'Pemenang harus supplier yang memberi harga untuk item itu.';
        }
        return null;
    }

    /** Daftar item yang pemenangnya diubah approver: [id_item => [dari, ke]]. */
    public static function changed(array $usul, array $final)
    {
        $out = array();
        foreach ($final as $item => $sup) {
            if (isset($usul[$item]) && (string)$usul[$item] !== (string)$sup) $out[$item] = array($usul[$item], $sup);
        }
        return $out;
    }

    /** NFR-RFQ-01: yang mengajukan tidak boleh memutuskan pemilihan yang sama. */
    public static function check_approver($diajukan_by, $approver)
    {
        return (string)$diajukan_by === (string)$approver ? 'Pengaju tidak bisa memutuskan pemilihan yang diajukannya sendiri.' : null;
    }
}
