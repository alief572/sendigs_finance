<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Monitoring Deposit: hanya baca dan ekspor; mutasi deposit ditulis modul lain. */
return array(
    'writes' => array(),
    'reads' => array('index', 'detail'),
    'exports' => array('export_excel'),
);
