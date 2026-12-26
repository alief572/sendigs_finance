<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Stok Gudang Barang. Hanya membaca: membuka halaman tidak dicatat, unduhan dicatat sebagai Export. */
return array(
    'writes' => array(),
    'reads' => array('index', 'data_side_stock', 'modal_history'),
    'exports' => array('download_excel', 'download_excel_history'),
);
