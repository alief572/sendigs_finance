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
    function rfq_nilai(array $s)
    {
        if (!$s['jumlah']) return '<small class="text-muted"><i>Belum dinilai</i></small>';
        $bintang = '';
        for ($i = 1; $i <= 5; $i++) $bintang .= '<i class="fa fa-star' . ($s['rata'] >= $i ? '' : ($s['rata'] >= $i - 0.5 ? '-half-o' : '-o')) . '"></i>';
        return '<span class="text-yellow">' . $bintang . '</span> <b>' . number_format($s['rata'], 1) . '</b> <small>(' . (int)$s['jumlah'] . ')</small>';
    }
}
