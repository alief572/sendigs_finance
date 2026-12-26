<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Report Piutang Per Invoice. Hanya membaca: membuka halaman tidak dicatat, unduhan dicatat sebagai Export. */
return array(
    'writes' => array(),
    'reads' => array('index', 'get_report_data'),
    'exports' => array('download_excel'),
);
