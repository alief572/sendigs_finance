<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log approval harga referensi barang stok. Rincian dokumennya sama dengan pengajuannya. */
$submission = require dirname(__DIR__, 2) . '/price_sup_barang_stok/libraries/Price_sup_barang_stok_activity_map.php';

return array(
    'writes' => array(
        'process_approval' => function (array $ctx) { return ($ctx['post']['action'] ?? '') === 'reject' ? 'Tolak' : 'Setujui'; },
    ),
    'reads' => array('index', 'get_data', 'approval', 'view'),
    'specs' => $submission['specs'],
);
