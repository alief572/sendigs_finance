<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once dirname(__DIR__, 2) . '/request_pr_stok/libraries/Pr_stock_specs.php';

/** Peta Activity Log Approval PR Stok. */
return array(
    'writes' => array(
        // Endpoint yang sama membuka form (GET) dan menyimpan planning (POST).
        'approval_planning' => function (array $ctx) { return $ctx['post'] ? 'Edit' : null; },
        'process_approval_satuan' => function (array $ctx) { return ($ctx['post']['action'] ?? '') === 'reject' ? 'Tolak' : 'Setujui'; },
        'process_approval_all' => 'Setujui',
        'process_reject_all' => 'Tolak',
    ),
    'reads' => array('index', 'approval_head', 'approval_cost_control', 'approval_management', 'data_side_approval_pr_material', 'detail_planning'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        return $ctx['created'] ? array() : Pr_stock_specs::document($ctx['post']['so_number'] ?? '', $labels);
    },
);
