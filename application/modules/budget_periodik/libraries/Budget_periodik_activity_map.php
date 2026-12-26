<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Budget Pembayaran Periodik. */
require_once dirname(__DIR__, 2) . '/budget_coa/libraries/Budget_specs.php';

return array(
    'writes' => array('save_data' => 'Ajukan', 'proses_budget_periodik' => 'Proses'),
    'reads' => array('index', 'get_data', 'view', 'create', 'edit'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        if ($ctx['method'] === 'save_data') {
            // Nomor pengajuan baru ada setelah disimpan.
            return $ctx['created'] ? Budget_specs::change($ctx['result']['no_doc'] ?? '', $labels) : array();
        }
        return $ctx['created'] ? array() : array(Budget_specs::year(date('Y'), $labels));
    },
);
