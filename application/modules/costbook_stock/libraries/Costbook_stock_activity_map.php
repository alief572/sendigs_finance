<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Costbook Stock. Hanya membaca: membuka halaman tidak dicatat. */
return array(
    'writes' => array(),
    'reads' => array('per_item', 'neraca_gudang', 'change_warehouse', 'view_per_item', 'get_costbook_data'),
);
