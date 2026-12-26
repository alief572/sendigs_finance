<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Incoming Stok. */
require_once dirname(__DIR__, 2) . '/adjustment_stock/libraries/Stock_specs.php';

$posted = function ($action) {
    return function (array $ctx) use ($action) { return $ctx['post'] ? $action : null; };
};

return array(
    'writes' => array('request_stok' => $posted('Tambah')),
    'reads' => array('index', 'data_side_request_material', 'detail', 'detail_purchasing_order', 'pilih_supplier', 'set_jurnal'),
    'prints' => array('print_incoming_stok'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        if ($ctx['method'] === 'print_incoming_stok') {
            return $ctx['created'] ? array() : Stock_specs::transaction($ctx['args'][0] ?? '', $labels, 'Incoming');
        }
        if ($ctx['created']) { return Stock_specs::transaction($ctx['result']['id'] ?? '', $labels, 'Incoming'); }
        // Jumlah diterima di item PO sebelum penerimaan.
        $items = array();
        foreach ((array) ($ctx['post']['Detail'] ?? array()) as $row) {
            if (is_array($row) && isset($row['id']) && is_scalar($row['id'])) { $items[] = (string) $row['id']; }
        }
        return array(array(
            'table' => 'dt_trans_po', 'column' => 'id', 'values' => $items, 'name' => 'Item PO', 'title' => 'namamaterial', 'ref' => null,
            'fields' => array('qty_in' => Audit_documents::field('Qty diterima', 'number')),
        ));
    },
);
