<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master Permission. */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

return array(
    'writes' => array(
        'save_data_permissions' => function (array $ctx) { return ($ctx['post']['type'] ?? '') === 'edit' ? 'Edit' : 'Tambah'; },
        'hapus_Permissions' => 'Hapus',
    ),
    'reads' => array('index', 'create', 'edit'),
    'exports' => array('downloadExcel'),
    'prints' => array('print_request'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        if ($ctx['method'] === 'hapus_Permissions') {
            $id = $ctx['args'][0] ?? '';
        } else {
            $id = ($ctx['post']['type'] ?? '') === 'edit' ? ($ctx['post']['id_permission'] ?? '') : '';
        }
        $id = Master_specs::id($id);
        if ($ctx['created']) {
            if ($id !== '') { return array(); }
            $id = Master_specs::id($ctx['result']['id'] ?? '');
        }
        return array(Master_specs::record('permissions', 'id_permission', $id, 'Permission', 'nm_permission', array(
            'nm_permission' => Audit_documents::field('Nama'),
            'nm_menu' => Audit_documents::field('Menu'),
            'ket' => Audit_documents::field('Keterangan'),
        )));
    },
);
