<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master Budget, Budget Umum, Expense, dan Non Rutin. */
require_once __DIR__ . '/Budget_specs.php';

return array(
    'writes' => array(
        'save_data' => function (array $ctx) { return ($ctx['post']['type'] ?? '') === 'edit' ? 'Edit' : 'Tambah'; },
        'save_data_umum' => 'Edit', 'save_data_category' => 'Edit',
        'approve_data' => 'Setujui', 'approve_data_umum' => 'Setujui', 'approve_data_category' => 'Setujui',
        'revisi_data_umum' => 'Revisi', 'revisi_data_category' => 'Revisi',
        'hapus_data' => 'Hapus', 'proses_budget_umum' => 'Proses',
    ),
    'reads' => array('index', 'create', 'detail', 'detail_bulan', 'edit', 'search_old', 'search', 'budget_umum', 'create_budget_umum',
        'budget_expense', 'budget_nr', 'create_budget_category'),
    'prints' => array('print_budget_umum', 'print_budget_category'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        if ($ctx['created']) { return array(); }
        $method = $ctx['method'];
        if ($method === 'approve_data' || $method === 'hapus_data') {
            $tahun = $ctx['args'][0] ?? '';
        } elseif ($method === 'proses_budget_umum') {
            $tahun = date('Y');
        } elseif (strpos($method, 'print_') === 0) {
            $tahun = $ctx['post']['ftahun'] ?? '';
        } else {
            $tahun = $ctx['post']['tahun'] ?? '';
        }
        return array(Budget_specs::year($tahun, $labels));
    },
);
