<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master COA Expense. */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

return array(
    'writes' => array(
        'save' => function (array $ctx) { return $ctx['post'] ? (empty($ctx['post']['id']) ? 'Tambah' : 'Edit') : null; },
        'delete' => 'Hapus',
    ),
    'reads' => array('index', 'create', 'edit'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = Master_specs::id($ctx['method'] === 'delete' ? ($ctx['args'][0] ?? '') : ($ctx['post']['id'] ?? ''));
        if ($ctx['created']) {
            // Hanya record baru yang id-nya belum ada di request.
            if ($id !== '') { return array(); }
            $id = Master_specs::id($ctx['result']['id'] ?? '');
        }
        $names = defined('DBACC') ? $labels->lookup(DBACC . '.coa_master', 'no_perkiraan', 'nama') : array();
        return array(Master_specs::record('coa_expense', 'id', $id, 'COA expense', 'jenis_pengeluaran', array(
            'jenis_pengeluaran' => Audit_documents::field('Jenis pengeluaran'),
            'keterangan' => Audit_documents::field('Keterangan'),
            'coa' => Audit_documents::field('COA'),
        ), function ($row) use ($names) {
            // Beberapa kode COA disimpan dalam satu kolom, dipisah titik koma.
            $row['coa'] = implode(', ', array_map(function ($code) use ($names) { return isset($names[$code]) ? $code . ' - ' . $names[$code] : $code; },
                array_filter(explode(';', (string) $row['coa']), 'strlen')));
            return $row;
        }));
    },
);
