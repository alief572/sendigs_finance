<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Report Actual Plan Tagih. Hanya membaca: membuka halaman tidak dicatat, unduhan dicatat sebagai Export. */
return array(
    'writes' => array(),
    'reads' => array('index', 'get_data_report_apt', 'get_data_report_macet', 'get_detail_termin_macet'),
    'exports' => array('download_excel', 'download_excel_macet'),
);
