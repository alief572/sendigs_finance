<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Category Stok. */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

return array(
    'writes' => array(
        'add' => function (array $ctx) { return $ctx['post'] ? (empty($ctx['post']['id']) ? 'Tambah' : 'Edit') : null; },
        'delete' => 'Hapus',
    ),
    'reads' => array('index'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = Master_specs::id($ctx['post']['id'] ?? '');
        if ($ctx['created']) {
            // Hanya record baru yang id-nya belum ada di request.
            if ($id !== '') { return array(); }
            $id = Master_specs::id($ctx['result']['id'] ?? '');
        }
        return array(Master_specs::record('accessories_category', 'id', $id, 'Kategori stok', 'nm_category', array(
            'nm_category' => Audit_documents::field('Nama'),
            'description' => Audit_documents::field('Keterangan'),
            'deleted_date' => Audit_documents::field('Dihapus pada'),
        )));
    },
);
