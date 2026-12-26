<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master Satuan (unit_packing). */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

return array(
    'writes' => array(
        'add' => function (array $ctx) { return $ctx['post'] ? (empty($ctx['post']['id']) ? 'Tambah' : 'Edit') : null; },
        'hapus' => 'Hapus',
    ),
    'reads' => array('index', 'get_detail'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = Master_specs::id($ctx['post']['id'] ?? '');
        if ($ctx['created']) {
            // Hanya record baru yang id-nya belum ada di request.
            if ($id !== '') { return array(); }
            $id = Master_specs::id($ctx['result']['id'] ?? '');
        }
        return array(Master_specs::record('ms_satuan', 'id', $id, 'Satuan', 'nama', array(
            'code' => Audit_documents::field('Kode'),
            'nama' => Audit_documents::field('Nama'),
            'deleted' => Audit_documents::field('Dihapus', 'text', Master_specs::yes()),
        )));
    },
);
