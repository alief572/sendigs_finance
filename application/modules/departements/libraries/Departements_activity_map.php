<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master Departemen. */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

return array(
    'writes' => array(
        'add' => function (array $ctx) { return $ctx['post'] ? 'Tambah' : null; },
        'delete' => 'Hapus',
    ),
    'reads' => array('index', 'edit', 'getDetail'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = Master_specs::id($ctx['method'] === 'delete' ? ($ctx['args'][0] ?? '') : '');
        if ($ctx['created']) {
            // Hanya record baru yang id-nya belum ada di request.
            if ($id !== '') { return array(); }
            $id = Master_specs::id($ctx['result']['id'] ?? '');
        }
        // Modul ini menulis ke tabel departments di database utama.
        return array(Master_specs::record('departments', 'id', $id, 'Departemen', 'name', array(
            'name' => Audit_documents::field('Nama'),
            'descr' => Audit_documents::field('Keterangan'),
        )));
    },
);
