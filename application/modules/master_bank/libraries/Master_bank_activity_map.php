<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master Bank. */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

return array(
    'writes' => array(
        'save_bank' => function (array $ctx) { return $ctx['post'] ? (empty($ctx['post']['id']) ? 'Tambah' : 'Edit') : null; },
        'del_bank' => 'Hapus',
    ),
    'reads' => array('index', 'add', 'get_data_bank', 'EditBank'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = Master_specs::id($ctx['post']['id'] ?? '');
        if ($ctx['created']) {
            // Hanya record baru yang id-nya belum ada di request.
            if ($id !== '') { return array(); }
            $id = Master_specs::id($ctx['result']['id'] ?? '');
        }
        $banks = $labels->banks();
        $coa = array();
        foreach (defined('DBACC') ? $labels->lookup(DBACC . '.coa_master', 'no_perkiraan', 'nama') : array() as $code => $name) { $coa[$code] = $code . ' - ' . $name; }
        return array(Master_specs::record('ms_bank', 'id', $id, 'Rekening bank', 'bank', array(
            'bank' => Audit_documents::field('Bank'),
            'rekening' => Audit_documents::field('Nomor rekening', 'account'),
            'nama' => Audit_documents::field('Nama rekening'),
            'coa_bank' => Audit_documents::field('COA', 'text', $coa),
            'deleted' => Audit_documents::field('Dihapus', 'text', Master_specs::yes()),
        ), function ($row) use ($banks) {
            // Kolom bank menyimpan id dari list_bank.
            $row['bank'] = $banks[$row['bank']] ?? $row['bank'];
            return $row;
        }));
    },
);
