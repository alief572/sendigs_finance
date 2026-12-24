<?php
defined('BASEPATH') or exit('No direct script access allowed');
if (!function_exists('rfq_badge')) {
    function rfq_badge($status)
    {
        $warna = array('penawaran' => 'warning', 'perbandingan' => 'info', 'approval' => 'primary', 'ditolak' => 'danger', 'disetujui' => 'success', 'po' => 'default');
        return '<span class="label label-' . $warna[$status] . '">' . Rfq_rules::status_label($status) . '</span>';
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
        return $s['jumlah'] ? '<span class="text-yellow"><i class="fa fa-star"></i></span> <b>' . number_format($s['rata'], 1) . '</b> <small>(' . (int)$s['jumlah'] . ')</small>' : '<small class="text-muted">Belum dinilai</small>';
    }
}
