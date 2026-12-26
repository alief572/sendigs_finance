<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Outgoing Stok. */
require_once dirname(__DIR__, 2) . '/adjustment_stock/libraries/Stock_specs.php';

$posted = function ($action) {
    return function (array $ctx) use ($action) { return $ctx['post'] ? $action : null; };
};

return array(
    'writes' => array(
        'request' => $posted('Tambah'), 'modal_request_edit' => $posted('Edit'), 'add' => $posted('Tambah'),
        'request_to_subgudang' => 'Kirim ke Subgudang', 'kurang_stock' => 'Kurangi Stok',
    ),
    'reads' => array('index', 'data_side_request_material', 'server_side_request_produksi', 'data_side_spk_material'),
    'exports' => array('export_excel'),
    'prints' => array('print_spk_request', 'print_spk'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $method = $ctx['method'];
        if ($method === 'request') {
            return $ctx['created'] ? Stock_specs::transaction($ctx['result']['id'] ?? '', $labels, 'Outgoing') : array();
        }
        if ($ctx['created'] || !in_array($method, array('modal_request_edit', 'kurang_stock', 'print_spk_request'), true)) { return array(); }
        $code = $method === 'print_spk_request' ? ($ctx['args'][0] ?? '') : ($ctx['post']['kode_trans'] ?? '');
        return Stock_specs::transaction($code, $labels, 'Outgoing');
    },
);
