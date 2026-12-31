<?php
defined('BASEPATH') or exit('No direct script access allowed');
if (!function_exists('rfq_badge')) {
    function rfq_badge($status)
    {
        $warna = array('penawaran' => 'w', 'perbandingan' => 'p', 'approval' => 'p', 'ditolak' => 'r', 'disetujui' => 'o', 'po' => 'o');
        return '<span class="rfq-st rfq-st-' . $warna[$status] . '">' . Rfq_rules::status_label($status) . '</span>';
    }
    function rfq_nf($n)
    {
        return number_format((float)$n, fmod((float)$n, 1) ? 2 : 0);
    }
    function rfq_tgl($d)
    {
        return $d ? date('d-M-Y', strtotime($d)) : '-';
    }
    function rfq_po(array $s)
    {
        return html_escape($s['po_surat'] ?: $s['po_no']);
    }
    /** Status PO, sama dengan daftar Purchase Order. */
    function rfq_po_status(array $s)
    {
        if ($s['po_status'] === null) return '';
        if ($s['po_status'] === '1') return $s['po_reject'] ? 'Reject' : 'Waiting Approval';
        return $s['po_status'] === '2' ? 'Approved' : 'Closed';
    }
    function rfq_nilai(array $s)
    {
        if (!$s['jumlah']) return '<small class="text-muted"><i>Belum dinilai</i></small>';
        $bintang = '';
        for ($i = 1; $i <= 5; $i++) $bintang .= '<i class="fa fa-star' . ($s['rata'] >= $i ? '' : ($s['rata'] >= $i - 0.5 ? '-half-o' : '-o')) . '"></i>';
        return '<span class="text-yellow">' . $bintang . '</span> <b>' . number_format($s['rata'], 1) . '</b> <small>(' . (int)$s['jumlah'] . ')</small>';
    }
}
