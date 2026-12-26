<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Report Petty Cash. Hanya membaca: membuka halaman tidak dicatat, unduhan dicatat sebagai Export. */
return array(
    'writes' => array(),
    'reads' => array('index', 'get_data'),
    'exports' => array('export_excel'),
);
