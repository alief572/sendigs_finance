<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Status PO di daftar PO (FR-PO-12): tahap Dibuat, Approval, Receive Invoice DP, Payment DP,
 * Incoming, Receive Invoice, Payment. Tahap DP tidak digambar bila TOP tanpa DP.
 */
class Po_progress
{
    /**
     * $d: dibuat, status, reject, dp => [['ri' => id|null]], incoming => [['no','nilai','ub','ri' => id|null]],
     * dpp, ri_umum => [id => total], paid => [id => true].
     * PO alur lama menambah termin => [perlu, ditagih]: tagihannya per termin TOP, bukan per Incoming.
     */
    public static function steps(array $d)
    {
        $approved = $d['status'] !== '1';
        $rejected = !$approved && (string)$d['reject'] !== '';
        $dp = $d['dp'];
        $dp_ri = array_filter(array_column($dp, 'ri'));
        $dp_billed = $dp && count($dp_ri) === count($dp);
        $dp_paid = $dp_billed && !array_diff_key(array_flip($dp_ri), $d['paid']);
        $incoming = $d['incoming'];
        $received = array_sum(array_column($incoming, 'nilai'));
        $full = $d['dpp'] > 0 && $received >= $d['dpp'] - 0.5;
        $perlu = array_filter($incoming, function ($x) {
            return $x['ub'] > 0.005;
        });
        $ditagih = array_filter($perlu, function ($x) {
            return !empty($x['ri']);
        });
        list($n_perlu, $n_ditagih) = isset($d['termin']) ? $d['termin'] : array(count($perlu), count($ditagih));
        $satuan = isset($d['termin']) ? 'termin' : 'Incoming';
        $billed = $full && $n_perlu === $n_ditagih;
        // RI bernilai 0 (tertutup DP penuh) tidak masuk Request Payment.
        $rp = array_keys(array_filter($d['ri_umum'], function ($total) {
            return $total > 0.005;
        }));
        $dibayar = count(array_intersect_key(array_flip($rp), $d['paid']));
        $persen = $d['dpp'] > 0 ? (int)round($received / $d['dpp'] * 100) : 0;
        $nos = implode(', ', array_column($incoming, 'no'));

        $steps = array(
            array('full' => 'Create PO', 'done' => true, 'badge' => '', 'meta' => '', 'note' => date('d M Y H:i', strtotime($d['dibuat']))),
            array('full' => 'Approval PO', 'done' => $approved, 'bad' => $rejected, 'badge' => 'Menunggu Approval', 'meta' => '',
                'note' => $rejected ? 'Reject: ' . $d['reject'] : ($approved ? 'Approved' : 'Waiting Approval')),
            array('full' => 'Receive Invoice DP', 'skip' => !$dp, 'done' => $dp_billed, 'badge' => 'Menunggu Receive Invoice DP',
                'meta' => count($dp_ri) . ' dari ' . count($dp) . ' termin DP sudah ditagih',
                'note' => count($dp_ri) . ' dari ' . count($dp) . ' termin DP di-Receive Invoice'),
            array('full' => 'Payment DP', 'skip' => !$dp, 'done' => $dp_paid, 'badge' => 'Menunggu Payment DP', 'meta' => implode(', ', $dp_ri),
                'note' => $dp_paid ? 'DP lunas' : 'Menunggu Request Payment / Payment DP'),
            array('full' => 'Incoming barang / jasa', 'done' => $full, 'badge' => $incoming ? 'Incoming Partial' : 'Menunggu Incoming',
                'meta' => $incoming ? 'Diterima ' . $persen . '% · ' . $nos : 'Barang / jasa belum diterima',
                'note' => $incoming ? ($full ? 'Complete' : 'Partial') . ' · ' . $nos : 'Waiting In'),
            array('full' => 'Receive Invoice Umum', 'done' => $billed, 'badge' => 'Menunggu Receive Invoice',
                'meta' => $n_perlu ? $n_ditagih . ' dari ' . $n_perlu . ' ' . $satuan . ' sudah ditagih' : '',
                'note' => $n_perlu ? $n_ditagih . ' dari ' . $n_perlu . ' ' . $satuan . ' ditagih' : ($incoming ? 'Tertutup DP, tidak perlu Receive Invoice' : 'Menunggu Incoming')),
            array('full' => 'Payment pelunasan', 'done' => $billed && $dibayar === count($rp), 'badge' => 'Menunggu Payment',
                'meta' => $rp ? $dibayar . ' dari ' . count($rp) . ' tagihan dibayar' : '',
                'note' => $rp ? $dibayar . ' dari ' . count($rp) . ' RI dibayar' : ($billed ? 'Tidak ada tagihan' : 'Menunggu Receive Invoice Umum')),
        );
        $steps = array_values(array_filter($steps, function ($s) {
            return empty($s['skip']);
        }));
        $current = null;
        foreach ($steps as $i => $s) {
            if (!$s['done']) {
                $current = $i;
                break;
            }
        }
        return array('steps' => $steps, 'current' => $current, 'reject' => $rejected ? (string)$d['reject'] : '',
            'terima' => $incoming ? 'Diterima ' . $persen . '% · ' . $nos : '');
    }

    public static function cell(array $d)
    {
        $flow = self::steps($d);
        $current = $flow['current'];
        $dots = '';
        foreach ($flow['steps'] as $i => $s) {
            $bad = !empty($s['bad']);
            $class = $bad ? 'reject' : ($s['done'] ? 'done' : ($i === $current ? 'active' : 'pending'));
            $dots .= '<span class="step-dot ' . $class . '" title="' . self::esc('Tahap ' . ($i + 1) . ': ' . $s['full'] . ' · ' . $s['note']) . '"></span>';
            if ($i < count($flow['steps']) - 1) $dots .= '<span class="step-line ' . ($s['done'] && !$bad ? 'done' : '') . '"></span>';
        }
        $made = 'PO dibuat ' . date('d M Y', strtotime($d['dibuat']));
        if ($current === null) {
            $label = 'Selesai';
            $badge = array('st-final', 'Lunas');
            $meta = 'Semua tahap selesai · ' . $made;
        } elseif ($flow['reject'] !== '') {
            $label = $flow['steps'][$current]['full'];
            $badge = array('st-reject', 'Ditolak');
            $meta = 'Alasan: ' . $flow['reject'];
        } else {
            $label = $flow['steps'][$current]['full'];
            $badge = array('st-wait', $flow['steps'][$current]['badge']);
            $meta = ($flow['steps'][$current]['meta'] !== '' ? $flow['steps'][$current]['meta'] . ' · ' : '') . $made;
            // Alur lama boleh menerima barang sebelum DP dibayar; penerimaannya tetap ditampilkan.
            if (isset($d['termin']) && $flow['terima'] !== '' && $flow['terima'] !== $flow['steps'][$current]['meta']) $meta = $flow['terima'] . ' · ' . $meta;
        }
        return '<div class="progress-cell"><div class="steps">' . $dots . '</div><div class="stage-label">' . self::esc($label) . '</div>'
            . '<span class="status-badge ' . $badge[0] . '">' . self::esc($badge[1]) . '</span><div class="doc-meta' . ($flow['reject'] !== '' ? ' text-red' : '') . '">' . self::esc($meta) . '</div></div>';
    }

    /**
     * Data steps() untuk satu PO alur lama. $top = [[id, group_top, progress, nilai]], $invoice = [[id, id_top, total]],
     * $nos = nomor Incoming, $paid = [id invoice => true].
     */
    public static function lama($r, array $top, array $invoice, $qty_in, $qty_po, $nos, array $paid)
    {
        $per_top = $umum = array();
        $tanpa_top = 0.0;
        foreach ($invoice as $i) {
            if ((string)$i['id_top'] !== '') {
                $per_top[$i['id_top']] = $i;
            } else {
                $umum[$i['id']] = (float)$i['total'];
                $tanpa_top += (float)$i['total'];
            }
        }
        $dp = array();
        $perlu = $ditagih = 0;
        $sisa = $persen = 0.0;
        foreach ($top as $t) {
            $i = isset($per_top[$t['id']]) ? $per_top[$t['id']] : null;
            $persen += (float)$t['progress'];
            if ((int)$t['group_top'] === 75) {
                $dp[] = array('ri' => $i ? $i['id'] : null);
                continue;
            }
            $perlu++;
            if ($i) {
                $ditagih++;
                $umum[$i['id']] = (float)$i['total'];
            } else {
                $sisa += (float)$t['nilai'];
            }
        }
        // TOP lama bisa kosong atau kurang dari 100%: sisanya tetap dihitung sebagai satu tagihan.
        if ($persen < 99.99) {
            $perlu++;
            $sisa += (float)$r->subtotal * (100 - $persen) / 100;
        }
        // shortcut: tagihan tanpa termin dicocokkan lewat totalnya; ganti bila satu tagihan memuat beberapa PO.
        if ($perlu > $ditagih && $tanpa_top > 0 && $tanpa_top >= $sisa - 1) $ditagih = $perlu;
        // Penerimaan lama dicatat dalam qty; dikali 1000 supaya toleransi 0,5 di steps() tidak membulatkan qty.
        $terima = min((float)$qty_in, (float)$qty_po) * 1000;
        return array('dibuat' => $r->created_on, 'status' => (string)$r->status, 'reject' => $r->reject_reason, 'dp' => $dp,
            'incoming' => $qty_in > 0 ? array(array('no' => $nos, 'nilai' => $terima, 'ub' => 0, 'ri' => null)) : array(),
            'dpp' => (float)$qty_po * 1000, 'ri_umum' => $umum, 'paid' => $paid, 'termin' => array($perlu, $ditagih), 'qty_in' => (float)$qty_in);
    }

    /** lama() untuk banyak PO sekaligus. $nos = [no_po => nomor Incoming]. */
    public static function load_lama($db, array $rows, array $nos)
    {
        if (!$rows) return array();
        $no_po = array_map(function ($r) { return $r->no_po; }, $rows);
        $kolom = function ($sql, $bind) use ($db) { return array_column($db->query($sql, $bind)->result_array(), 'n', 'no_po'); };
        $qty_po = $kolom('SELECT no_po, SUM(qty) AS n FROM dt_trans_po WHERE no_po IN ? GROUP BY no_po', array($no_po));
        $cek = $kolom('SELECT no_ipp AS no_po, SUM(qty_oke) AS n FROM tr_checked_incoming_detail WHERE no_ipp IN ? GROUP BY no_ipp', array($no_po));
        $gudang = $kolom('SELECT a.no_ipp AS no_po, SUM(b.qty_oke) AS n FROM warehouse_adjustment a JOIN warehouse_adjustment_detail b ON b.kode_trans = a.kode_trans WHERE a.no_ipp IN ? GROUP BY a.no_ipp', array($no_po));
        $top = $invoice = $paid = array();
        foreach ($db->query('SELECT id, no_po, group_top, progress, nilai FROM tr_top_po WHERE no_po IN ? ORDER BY id', array($no_po))->result_array() as $t) $top[$t['no_po']][] = $t;
        foreach ($db->query('SELECT p.no_po, i.id, i.id_top, i.total_invoice AS total FROM tr_purchase_order p JOIN tr_invoice_po i ON FIND_IN_SET(p.no_surat, i.no_po)
             WHERE p.no_po IN ? AND i.jenis IS NULL', array($no_po))->result_array() as $i) $invoice[$i['no_po']][] = $i;
        $ids = array_column(array_merge(array(), ...array_values($invoice)), 'id');
        if ($ids) {
            $paid = array_fill_keys(array_column($db->query("SELECT no_doc FROM payment_approve WHERE no_doc IN ? AND status = 2 AND COALESCE(id_payment, '') <> ''", array($ids))->result_array(), 'no_doc'), true);
        }
        $out = array();
        foreach ($rows as $r) {
            $n = $r->no_po;
            $masuk = isset($cek[$n]) && $cek[$n] >= 1 ? $cek[$n] : (isset($gudang[$n]) ? $gudang[$n] : 0);
            $out[$n] = self::lama($r, isset($top[$n]) ? $top[$n] : array(), isset($invoice[$n]) ? $invoice[$n] : array(), $masuk,
                isset($qty_po[$n]) ? $qty_po[$n] : 0, isset($nos[$n]) ? $nos[$n] : '', $paid);
        }
        return $out;
    }

    private static function esc($v)
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }

    /** Data steps() untuk banyak PO versi 2 sekaligus. $rows = baris tr_purchase_order. Hasil [no_po => data]. */
    public static function load($db, array $rows)
    {
        $out = array();
        foreach ($rows as $r) {
            $out[$r->no_po] = array('dibuat' => $r->created_on, 'status' => (string)$r->status, 'reject' => $r->reject_reason,
                'dp' => array(), 'incoming' => array(), 'dpp' => (float)$r->subtotal - (float)$r->total_ppn, 'ri_umum' => array(), 'paid' => array());
        }
        if (!$out) return $out;
        $nos = array_keys($out);
        $tops = $db->query("SELECT t.no_po, i.id AS ri FROM tr_top_po t LEFT JOIN tr_invoice_po i ON i.id_top = t.id AND i.jenis = 'dp'
             WHERE t.group_top = ? AND t.no_po IN ? ORDER BY t.id", array(Po_journal::GRUP_DP, $nos))->result_array();
        foreach ($tops as $t) {
            $out[$t['no_po']]['dp'][] = array('ri' => $t['ri']);
        }
        $incoming = $db->query("SELECT d.no_po, h.no_incoming, d.nilai, d.nilai - d.potong_dp AS ub, i.id AS ri
              FROM tr_po_incoming_po d JOIN tr_po_incoming h ON h.id = d.id_incoming LEFT JOIN tr_invoice_po i ON i.id_incoming = h.id
             WHERE d.no_po IN ? ORDER BY d.id", array($nos))->result_array();
        foreach ($incoming as $x) {
            $out[$x['no_po']]['incoming'][] = array('no' => $x['no_incoming'], 'nilai' => (float)$x['nilai'], 'ub' => (float)$x['ub'], 'ri' => $x['ri']);
        }
        $umum = $db->query("SELECT d.no_po, d.id_invoice, d.total FROM tr_po_invoice_detail d JOIN tr_invoice_po i ON i.id = d.id_invoice
             WHERE i.jenis = 'umum' AND d.no_po IN ?", array($nos))->result_array();
        foreach ($umum as $u) {
            $out[$u['no_po']]['ri_umum'][$u['id_invoice']] = (float)$u['total'];
        }
        $paid = $db->query("SELECT d.no_po, a.no_doc FROM tr_po_invoice_detail d JOIN payment_approve a ON a.no_doc = d.id_invoice
             WHERE d.no_po IN ? AND a.status = 2 AND COALESCE(a.id_payment, '') <> ''", array($nos))->result_array();
        foreach ($paid as $p) {
            $out[$p['no_po']]['paid'][$p['no_doc']] = true;
        }
        return $out;
    }
}
