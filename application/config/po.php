<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Jalur PO alur versi 2 (specs/docs/po). Biarkan FALSE sampai Incoming dan Receive Invoice versi 2 selesai diuji:
 * PO yang dibuat saat TRUE tidak diproses lewat menu lama.
 */
$config['po_alur_v2'] = false;

// Kop Print / Email PO versi 2. Isi alamat, NPWP, telepon, dan email perusahaan; yang kosong tidak dicetak.
$config['po_kop'] = array('nama' => 'PT Sentral Tehnologi Managemen', 'alamat' => '', 'npwp' => '', 'telp' => '', 'email' => '');
