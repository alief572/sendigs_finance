<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Incoming Departemen. */
require_once dirname(__DIR__, 2) . '/adjustment_stock/libraries/Stock_specs.php';

return array(
    'writes' => array('process_incoming' => 'Tambah', 'process_incoming_asset' => 'Tambah'),
    'reads' => array('index', 'server_side_incoming', 'modal_incoming', 'modal_detail', 'asset', 'server_side_incoming_asset', 'modal_incoming_asset', 'get_list_po_depart'),
    'prints' => array('print_incoming_dept', 'print_incoming_assets'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        if (strpos($ctx['method'], 'print_') === 0) {
            return $ctx['created'] ? array() : Stock_specs::transaction($ctx['args'][0] ?? '', $labels, 'Incoming');
        }
        if ($ctx['created']) { return Stock_specs::transaction($ctx['result']['id'] ?? '', $labels, 'Incoming'); }
        $number = $ctx['post']['no_po'] ?? '';
        return array(array(
            'table' => 'dt_trans_po', 'column' => 'no_po', 'values' => array(is_scalar($number) ? (string) $number : ''),
            'name' => 'Item PO', 'title' => 'namamaterial', 'ref' => null,
            'fields' => array('qty_in' => Audit_documents::field('Qty diterima', 'number')),
        ));
    },
);
