<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Historical Alokasi: seluruh endpoint hanya membaca. */
return array(
    'writes' => array(),
    'reads' => array('index', 'get_historical_alokasi', 'get_timeline'),
);
