<?php defined('BASEPATH') || exit('No direct script access allowed');

/** Peta Activity Log Master Barang Stok. */
require_once dirname(__DIR__, 3) . '/libraries/Master_specs.php';

return array(
    'writes' => array(
        'add' => function (array $ctx) { return $ctx['post'] ? (empty($ctx['post']['id']) ? 'Tambah' : 'Edit') : null; },
        'hapus' => 'Hapus',
    ),
    'reads' => array('index', 'data_side_accessories', 'detail'),
    'exports' => array('download_excel'),
    'specs' => function (array $ctx, Activity_labels $labels) {
        $id = Master_specs::id($ctx['post']['id'] ?? '');
        if ($ctx['created']) {
            // Hanya record baru yang id-nya belum ada di request.
            if ($id !== '') { return array(); }
            $id = Master_specs::id($ctx['result']['id'] ?? '');
        }
        $units = $labels->lookup('ms_satuan', 'id', 'code');
        return array(Master_specs::record('accessories', 'id', $id, 'Barang stok', 'stock_name', array(
            'id_category' => Audit_documents::field('Kategori', 'text', $labels->lookup('accessories_category', 'id', 'nm_category')),
            'stock_name' => Audit_documents::field('Nama'),
            'trade_name' => Audit_documents::field('Nama dagang'),
            'brand' => Audit_documents::field('Merek'),
            'spec' => Audit_documents::field('Spesifikasi'),
            'id_unit' => Audit_documents::field('Satuan', 'text', $units),
            'id_unit_gudang' => Audit_documents::field('Satuan gudang', 'text', $units),
            'konversi' => Audit_documents::field('Konversi', 'number'),
            'min_stok' => Audit_documents::field('Stok minimum', 'number'),
            'max_stok' => Audit_documents::field('Stok maksimum', 'number'),
            'status' => Audit_documents::field('Status', 'text', array('1' => 'Aktif', '0' => 'Nonaktif')),
            'nm_coa' => Audit_documents::field('COA'),
            'deleted_date' => Audit_documents::field('Dihapus pada'),
        )));
    },
);
