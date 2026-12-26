<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Approval PO, termasuk approval planning material. */
require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_specs.php';
require_once dirname(__DIR__, 2) . '/request_pr_stok/libraries/Pr_stock_specs.php';

$posted = function ($action) {
    return function (array $ctx) use ($action) { return $ctx['post'] ? $action : null; };
};

return array(
    'writes' => array(
        'approval_planning' => $posted('Edit'),
        'process_approval_satuan' => function (array $ctx) { return ($ctx['post']['action'] ?? '') === 'reject' ? 'Tolak' : 'Setujui'; },
        'process_approval_all' => 'Setujui',
        'approve_po_process' => 'Setujui',
        'reject_po_process' => 'Tolak',
    ),
    'reads' => array(
        'index', 'data_side_approval_pr_material', 'detail_planning', 'View', 'po_approval',
    ),
    'specs' => function (array $ctx, Activity_labels $labels) {
        if ($ctx['created']) { return array(); }
        if (in_array($ctx['method'], array('approve_po_process', 'reject_po_process'), true)) {
            return Po_specs::document($ctx['post']['no_po'] ?? '', $labels);
        }
        return Pr_stock_specs::document($ctx['post']['so_number'] ?? '', $labels);
    },
);
