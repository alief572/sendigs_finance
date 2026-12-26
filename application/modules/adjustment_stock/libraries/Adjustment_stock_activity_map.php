<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Adjustment Stok. */
require_once __DIR__ . '/Stock_specs.php';

$posted = function ($action) {
    return function (array $ctx) use ($action) { return $ctx['post'] ? $action : null; };
};

return array(
    'writes' => array('add' => $posted('Tambah')),
    'reads' => array('index', 'data_side_adjustment', 'get_stock', 'list_gudang_ke', 'list_material', 'list_material_stock'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        return $ctx['created'] ? Stock_specs::transaction($ctx['result']['id'] ?? '', $labels, 'Adjustment') : array();
    },
);
